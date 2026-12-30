<?php

declare(strict_types=1);

/**
 * Cripsum™ — Motore di Moderazione unificato (Warn, Mute, Ban, Unban, Note staff,
 * Stato dell'account in stile Discord "Account Standing").
 *
 * Ogni provvedimento:
 *  - viene registrato in `user_moderation_actions` (storico completo con revoche/scadenze)
 *  - aggiorna `user_activity_log` (audit account)
 *  - invia notifica coerente in posta del sito (`category = 'moderation'`) + realtime/push
 *  - invia email formattata col design system Cripsum™ (Warn, Ban, Unban)
 *  - invia log allo staff su Discord (`#site-logs`)
 */

require_once __DIR__ . '/email_template.php';
require_once __DIR__ . '/user_audit.php';

function mod_ensure_table(mysqli $mysqli): bool
{
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }

    if (function_exists('auth_table_exists') && auth_table_exists($mysqli, 'user_moderation_actions')) {
        return $ready = true;
    }

    try {
        return $ready = (bool)$mysqli->query("
            CREATE TABLE IF NOT EXISTS `user_moderation_actions` (
              `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
              `user_id` int(11) NOT NULL,
              `admin_id` int(11) DEFAULT NULL,
              `action_type` enum('warn','mute','unmute','ban','unban','note') NOT NULL DEFAULT 'warn',
              `severity` enum('low','medium','high') NOT NULL DEFAULT 'low',
              `points` tinyint(3) unsigned NOT NULL DEFAULT 1,
              `reason` varchar(500) NOT NULL DEFAULT '',
              `private_note` varchar(500) DEFAULT NULL,
              `related_report_source` varchar(32) DEFAULT NULL,
              `related_report_id` int(10) unsigned DEFAULT NULL,
              `expires_at` datetime DEFAULT NULL,
              `revoked_at` datetime DEFAULT NULL,
              `revoked_by` int(11) DEFAULT NULL,
              `revoke_reason` varchar(255) DEFAULT NULL,
              `created_at` datetime NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id`),
              KEY `idx_mod_user_created` (`user_id`, `created_at`),
              KEY `idx_mod_user_active` (`user_id`, `action_type`, `revoked_at`, `expires_at`),
              KEY `idx_mod_admin` (`admin_id`, `created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Throwable $e) {
        error_log('[moderation] ensure table: ' . $e->getMessage());
        return $ready = false;
    }
}

function mod_severity_points(string $severity): int
{
    return match ($severity) {
        'high' => 3,
        'medium' => 2,
        default => 1,
    };
}

function mod_severity_label(string $severity, string $lang = 'it'): string
{
    $en = $lang === 'en';
    return match ($severity) {
        'high'   => $en ? 'High (3 pts)' : 'Grave (3 punti)',
        'medium' => $en ? 'Medium (2 pts)' : 'Media (2 punti)',
        default  => $en ? 'Low (1 pt)' : 'Lieve (1 punto)',
    };
}

/**
 * Calcola lo stato dell'account stile Discord (5 livelli: 0..4).
 *   0 = all_good      (In regola)
 *   1 = limited       (Avvisato — 1-2 punti attivi)
 *   2 = very_limited  (Limitato — 3-4 punti attivi o mute attivo)
 *   3 = at_risk       (A rischio — 5+ punti o 3+ warn attivi)
 *   4 = suspended     (Sospeso — ban attivo)
 */
function mod_compute_standing(bool $isBanned, int $activeWarns, int $activePoints, bool $isMuted = false): array
{
    if ($isBanned) {
        return [
            'level' => 4,
            'key' => 'suspended',
            'color' => '#ef4444',
            'label_it' => 'sospeso',
            'label_en' => 'suspended',
            'escalation' => true,
        ];
    }
    if ($activeWarns >= 3 || $activePoints >= 5) {
        return [
            'level' => 3,
            'key' => 'at_risk',
            'color' => '#f97316',
            'label_it' => 'a rischio',
            'label_en' => 'at risk',
            'escalation' => true,
        ];
    }
    if ($activePoints >= 3 || $isMuted) {
        return [
            'level' => 2,
            'key' => 'very_limited',
            'color' => '#f59e0b',
            'label_it' => 'limitato',
            'label_en' => 'very limited',
            'escalation' => false,
        ];
    }
    if ($activeWarns >= 1 || $activePoints >= 1) {
        return [
            'level' => 1,
            'key' => 'limited',
            'color' => '#eab308',
            'label_it' => 'con avvisi',
            'label_en' => 'limited',
            'escalation' => false,
        ];
    }
    return [
        'level' => 0,
        'key' => 'all_good',
        'color' => '#22c55e',
        'label_it' => 'in regola',
        'label_en' => 'all good',
        'escalation' => false,
    ];
}

/** Riepilogo completo di moderazione e stato account per un utente (usato da Admin e Impostazioni). */
function mod_user_summary(mysqli $mysqli, int $userId, bool $includeStaffNotes = false): array
{
    $isBanned = false;
    $banInfo = null;
    try {
        $hasUntil = function_exists('auth_column_exists') && auth_column_exists($mysqli, 'utenti', 'banned_until');
        $hasReason = function_exists('auth_column_exists') && auth_column_exists($mysqli, 'utenti', 'motivo_ban');
        $cols = 'isBannato' . ($hasUntil ? ', banned_until' : ', NULL AS banned_until') . ($hasReason ? ', motivo_ban' : ', NULL AS motivo_ban');
        $stmt = $mysqli->prepare("SELECT {$cols} FROM utenti WHERE id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $u = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($u && (int)$u['isBannato'] === 1) {
                $until = $u['banned_until'] ?? null;
                if ($until === null || $until === '' || strtotime((string)$until) > time()) {
                    $isBanned = true;
                    $banInfo = [
                        'reason' => (string)($u['motivo_ban'] ?? ''),
                        'banned_until' => $until,
                    ];
                }
            }
        }
    } catch (Throwable $e) {
    }

    // Mute in corso nella chat globale.
    $mutedUntil = mod_muted_until($mysqli, $userId);
    $isMuted = $mutedUntil !== null;
    $muteInfo = null;

    $history = [];
    $activeWarnings = [];
    $activePoints = 0;

    if (mod_ensure_table($mysqli)) {
        try {
            $whereNote = $includeStaffNotes ? '' : "AND a.action_type <> 'note'";
            $stmt = $mysqli->prepare("
                SELECT a.id, a.user_id, a.admin_id, a.action_type, a.severity, a.points,
                       a.reason, a.private_note, a.related_report_source, a.related_report_id,
                       a.expires_at, a.revoked_at, a.revoked_by, a.revoke_reason, a.created_at,
                       ad.username AS admin_username, rv.username AS revoked_by_username
                FROM user_moderation_actions a
                LEFT JOIN utenti ad ON ad.id = a.admin_id
                LEFT JOIN utenti rv ON rv.id = a.revoked_by
                WHERE a.user_id = ? {$whereNote}
                ORDER BY a.created_at DESC, a.id DESC
                LIMIT 80
            ");
            if ($stmt) {
                $stmt->bind_param('i', $userId);
                $stmt->execute();
                $res = $stmt->get_result();
                $now = time();
                while ($row = $res->fetch_assoc()) {
                    $isRevoked = !empty($row['revoked_at']);
                    $isExpired = !empty($row['expires_at']) && strtotime((string)$row['expires_at']) <= $now;
                    $isActive = ($row['action_type'] === 'warn') && !$isRevoked && !$isExpired;
                    // Un mute è attivo solo se l'utente è mutato davvero: chi è
                    // stato perdonato prima del tempo non deve risultare punito.
                    $isCurrentMute = $row['action_type'] === 'mute' && !$isRevoked && !$isExpired && $isMuted;

                    $item = [
                        'id' => (int)$row['id'],
                        'action_type' => (string)$row['action_type'],
                        'severity' => (string)$row['severity'],
                        'points' => (int)$row['points'],
                        'reason' => (string)$row['reason'],
                        'expires_at' => $row['expires_at'],
                        'revoked_at' => $row['revoked_at'],
                        'revoke_reason' => $row['revoke_reason'],
                        'created_at' => $row['created_at'],
                        'is_active' => $isActive || $isCurrentMute,
                        'is_expired' => $isExpired,
                        'is_revoked' => $isRevoked,
                    ];
                    if ($includeStaffNotes) {
                        $item['private_note'] = $row['private_note'];
                        $item['admin_id'] = $row['admin_id'] !== null ? (int)$row['admin_id'] : null;
                        $item['admin_username'] = $row['admin_username'];
                        $item['revoked_by_username'] = $row['revoked_by_username'];
                        $item['related_report_source'] = $row['related_report_source'];
                        $item['related_report_id'] = $row['related_report_id'] !== null ? (int)$row['related_report_id'] : null;
                    }
                    $history[] = $item;
                    if ($isCurrentMute && $muteInfo === null) {
                        $muteInfo = ['id' => $item['id'], 'reason' => $item['reason'], 'created_at' => $item['created_at']];
                    }
                    if ($isActive) {
                        $activeWarnings[] = $item;
                        $activePoints += (int)$row['points'];
                    }
                }
                $stmt->close();
            }
        } catch (Throwable $e) {
            error_log('[moderation] summary: ' . $e->getMessage());
        }
    }

    $standing = mod_compute_standing($isBanned, count($activeWarnings), $activePoints, $isMuted);

    return [
        'standing' => $standing,
        'is_banned' => $isBanned,
        'ban_info' => $banInfo,
        'is_muted' => $isMuted,
        'muted_until' => $mutedUntil,
        'mute_info' => $muteInfo,
        'active_warnings_count' => count($activeWarnings),
        'active_points' => $activePoints,
        'active_warnings' => $activeWarnings,
        'history' => $history,
    ];
}

/** Emette un Warn su un utente e invia posta + realtime + email (opzionale) + log Discord. */
function mod_issue_warn(
    mysqli $mysqli,
    int $userId,
    int $adminId,
    string $adminUsername,
    string $reason,
    string $severity = 'low',
    ?int $expiresDays = 90,
    string $privateNote = '',
    bool $sendEmail = true,
    ?string $reportSource = null,
    ?int $reportId = null
): array {
    if (!mod_ensure_table($mysqli)) {
        return ['ok' => false, 'error' => 'Tabella moderazione non disponibile.'];
    }

    $reason = trim($reason);
    if ($reason === '') {
        return ['ok' => false, 'error' => 'Inserisci il motivo del warn.'];
    }
    if (!in_array($severity, ['low', 'medium', 'high'], true)) {
        $severity = 'low';
    }
    $points = mod_severity_points($severity);
    $expiresAt = ($expiresDays !== null && $expiresDays > 0)
        ? date('Y-m-d H:i:s', time() + $expiresDays * 86400)
        : null;
    $priv = trim($privateNote) !== '' ? mb_substr(trim($privateNote), 0, 500, 'UTF-8') : null;
    $reasonClean = mb_substr($reason, 0, 500, 'UTF-8');

    $stmt = $mysqli->prepare("
        INSERT INTO user_moderation_actions
            (user_id, admin_id, action_type, severity, points, reason, private_note, related_report_source, related_report_id, expires_at, created_at)
        VALUES (?, ?, 'warn', ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Impossibile salvare il warn.'];
    }
    $stmt->bind_param('iisisssis', $userId, $adminId, $severity, $points, $reasonClean, $priv, $reportSource, $reportId, $expiresAt);
    $ok = $stmt->execute();
    $warnId = (int)$stmt->insert_id;
    $stmt->close();

    if (!$ok) {
        return ['ok' => false, 'error' => 'Salvataggio warn fallito.'];
    }

    // Rilegge riepilogo aggiornato + dati destinatario.
    $summary = mod_user_summary($mysqli, $userId, false);
    $user = null;
    $uStmt = $mysqli->prepare('SELECT username, email FROM utenti WHERE id = ? LIMIT 1');
    if ($uStmt) {
        $uStmt->bind_param('i', $userId);
        $uStmt->execute();
        $user = $uStmt->get_result()->fetch_assoc() ?: null;
        $uStmt->close();
    }
    $targetUsername = (string)($user['username'] ?? ('Utente #' . $userId));
    $targetEmail = trim((string)($user['email'] ?? ''));

    $sevIt = mod_severity_label($severity, 'it');
    $sevEn = mod_severity_label($severity, 'en');
    $expIt = $expiresAt ? date('d/m/Y', strtotime($expiresAt)) : 'Nessuna scadenza';
    $expEn = $expiresAt ? date('M j, Y', strtotime($expiresAt)) : 'No expiry';
    $activeCount = $summary['active_warnings_count'];
    $activePts = $summary['active_points'];

    // Dove si contesta: il modulo dei ricorsi se c'è, altrimenti l'email.
    $appeals = mod_appeals_enabled($mysqli);
    $appealIt = $appeals
        ? 'Se ritieni si tratti di un errore, puoi chiedere un ricorso da **Impostazioni → Stato dell\'account**, sotto l\'avviso (uno per provvedimento, entro 6 mesi).'
        : 'Se ritieni si tratti di un errore, puoi scrivere a **tos@cripsum.com**.';
    $appealEn = $appeals
        ? 'If you believe this is a mistake, you can request an appeal under **Settings → Account standing**, below the warning (one per action, within 6 months).'
        : 'If you believe this is a mistake, you can appeal by writing to **tos@cripsum.com**.';

    // 1. Messaggio in Posta del sito (categoria moderation) + notifica realtime/push
    $titleIt = 'Avviso di moderazione (Warn)';
    $titleEn = 'Moderation warning';
    $bodyIt = "Ciao **{$targetUsername}**,\n\n"
        . "Lo staff di Cripsum™ ha emesso un avviso disciplinare sul tuo account.\n\n"
        . "- **Gravità:** {$sevIt}\n"
        . "- **Motivo:** {$reasonClean}\n"
        . "- **Scadenza avviso:** {$expIt}\n"
        . "- **Avvisi attivi totali:** {$activeCount} ({$activePts} punti)\n\n"
        . "Puoi controllare lo stato completo del tuo account in **Impostazioni → Stato dell'account**.\n"
        . "Ulteriori violazioni dei Termini di servizio possono comportare la sospensione o il ban definitivo. " . $appealIt;
    $bodyEn = "Hi **{$targetUsername}**,\n\n"
        . "The Cripsum™ staff issued a warning on your account.\n\n"
        . "- **Severity:** {$sevEn}\n"
        . "- **Reason:** {$reasonClean}\n"
        . "- **Expires:** {$expEn}\n"
        . "- **Total active warnings:** {$activeCount} ({$activePts} pts)\n\n"
        . "You can check your account standing anytime under **Settings → Account standing**.\n"
        . "Further breaches of our Terms of Service may lead to suspension or a permanent ban. " . $appealEn;

    if (function_exists('sendSecurityInboxMessage')) {
        try {
            sendSecurityInboxMessage($mysqli, $userId, $titleIt, $titleEn, $bodyIt, $bodyEn, 'moderation');
        } catch (Throwable $e) {
            error_log('[moderation] warn inbox: ' . $e->getMessage());
        }
    }

    // 2. Email formattata col design system Cripsum™
    if ($sendEmail && $targetEmail !== '' && filter_var($targetEmail, FILTER_VALIDATE_EMAIL)) {
        $site = defined('SITE_NAME') ? (string)SITE_NAME : 'Cripsum™';
        $url = rtrim(defined('SITE_URL') ? (string)SITE_URL : 'https://cripsum.com', '/');
        cripsum_send_email($targetEmail, "Avviso di moderazione / Moderation warning - {$site}", [
            'category' => 'warn',
            'lang' => 'it',
            'preheader' => "Hai ricevuto un avviso sul tuo account {$site}: {$reasonClean}",
            'primary' => [
                'title' => 'Hai ricevuto un avviso (Warn)',
                'intro' => "Ciao **{$targetUsername}**, lo staff ha registrato un avviso disciplinare sul tuo account per violazione dei Termini di servizio.",
                'rows' => [
                    ['Gravità', $sevIt],
                    ['Motivo', $reasonClean],
                    ['Scadenza avviso', $expIt],
                    ['Avvisi attivi totali', "{$activeCount} ({$activePts} punti)"],
                ],
                'cta' => ['label' => 'Controlla lo stato dell\'account', 'url' => $url . '/it/impostazioni#stato-account'],
                'callout' => [
                    'type' => 'warn',
                    'text' => 'Ulteriori violazioni possono comportare la sospensione o il ban definitivo. ' . $appealIt,
                ],
            ],
            'secondary' => [
                'title' => 'You received a moderation warning',
                'intro' => "Hi **{$targetUsername}**, staff issued a warning on your account for breaching our Terms of Service.",
                'rows' => [
                    ['Severity', $sevEn],
                    ['Reason', $reasonClean],
                    ['Expires', $expEn],
                    ['Total active warnings', "{$activeCount} ({$activePts} pts)"],
                ],
                'cta' => ['label' => 'View account standing', 'url' => $url . '/en/impostazioni#stato-account'],
                'callout' => [
                    'type' => 'warn',
                    'text' => 'Further violations may lead to suspension or a permanent ban. ' . $appealEn,
                ],
            ],
        ], 'tos@cripsum.com');
    }

    // 3. Audit utente + Log Discord #site-logs
    cripsum_log_activity($mysqli, $userId, 'warn_received', "Warn ({$sevIt}): {$reasonClean}", [
        'warn_id' => $warnId,
        'severity' => $severity,
        'points' => $points,
        'admin_id' => $adminId,
        'admin_username' => $adminUsername,
        'expires_at' => $expiresAt,
    ]);

    if (function_exists('notifyDiscordSiteLogs')) {
        try {
            notifyDiscordSiteLogs(
                'moderation',
                '⚠️ Nuovo Warn emesso',
                "Lo staff (**{$adminUsername}**) ha assegnato un warn a **{$targetUsername}**.",
                [
                    ['name' => 'Utente', 'value' => "@{$targetUsername} (#{$userId})", 'inline' => true],
                    ['name' => 'Gravità', 'value' => $sevIt, 'inline' => true],
                    ['name' => 'Warn attivi', 'value' => "{$activeCount} ({$activePts} pt)", 'inline' => true],
                    ['name' => 'Motivo', 'value' => $reasonClean, 'inline' => false],
                ],
                $userId
            );
        } catch (Throwable $e) {
            error_log('[moderation] discord warn log: ' . $e->getMessage());
        }
    }

    return [
        'ok' => true,
        'warn_id' => $warnId,
        'summary' => $summary,
    ];
}

// ── Mute dalla chat globale ─────────────────────────────────────────────

/** Durata massima di un mute, in minuti (un anno). */
const MOD_MUTE_MAX_MINUTES = 525600;

/**
 * Fino a quando l'utente è mutato nella chat globale, o null se non lo è.
 *
 * Vale la colonna `utenti.chat_timeout_until`, la stessa che la chat guarda a
 * ogni invio. (`chat_mutes` è un'altra cosa: chi ha nascosto chi.)
 */
function mod_muted_until(mysqli $mysqli, int $userId): ?string
{
    if ($userId <= 0 || !function_exists('auth_column_exists') || !auth_column_exists($mysqli, 'utenti', 'chat_timeout_until')) {
        return null;
    }
    $stmt = $mysqli->prepare('SELECT chat_timeout_until FROM utenti WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $until = (string)($stmt->get_result()->fetch_row()[0] ?? '');
    $stmt->close();

    return $until !== '' && strtotime($until) > time() ? $until : null;
}

/** «10 minuti», «1 giorno e 12 ore», nelle due lingue. */
function mod_duration_label(int $minutes, string $lang = 'it'): string
{
    $en = $lang === 'en';
    $parts = [];
    foreach ([
        [1440, $en ? 'day' : 'giorno', $en ? 'days' : 'giorni'],
        [60, $en ? 'hour' : 'ora', $en ? 'hours' : 'ore'],
        [1, $en ? 'minute' : 'minuto', $en ? 'minutes' : 'minuti'],
    ] as [$size, $one, $many]) {
        $count = intdiv($minutes, $size);
        if ($count > 0) {
            $parts[] = $count . ' ' . ($count === 1 ? $one : $many);
            $minutes -= $count * $size;
        }
    }

    return implode($en ? ' and ' : ' e ', array_slice($parts, 0, 2)) ?: ($en ? '1 minute' : '1 minuto');
}

/** Scrive la scadenza sull'utente e la fa sapere alle pagine che ha aperte. */
function mod_set_muted_until(mysqli $mysqli, int $userId, ?string $until): bool
{
    $stmt = $mysqli->prepare('UPDATE utenti SET chat_timeout_until = ? WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('si', $until, $userId);
    $ok = $stmt->execute();
    $stmt->close();

    if ($ok) {
        require_once __DIR__ . '/realtime.php';
        rt_push_user($userId, ['t' => 'cm', 'until' => $until !== null ? (int)strtotime($until) : 0]);
        if ($until !== null) {
            require_once __DIR__ . '/voice.php';
            voice_drop($userId, VOICE_GLOBAL_ROOM); // mutato in chat globale: fuori anche dalla voce
        }
    }
    return $ok;
}

/** Chiude nel registro i mute ancora aperti di un utente. Dice quanti erano. */
function mod_close_mutes(mysqli $mysqli, int $userId, int $adminId, string $why): int
{
    if (!mod_ensure_table($mysqli)) {
        return 0;
    }
    $now = date('Y-m-d H:i:s');
    $stmt = $mysqli->prepare("UPDATE user_moderation_actions SET revoked_at = ?, revoked_by = ?, revoke_reason = ? WHERE user_id = ? AND action_type = 'mute' AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > ?)");
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('sisis', $now, $adminId, $why, $userId, $now);
    $stmt->execute();
    $count = max(0, (int)$stmt->affected_rows);
    $stmt->close();
    return $count;
}

/**
 * Muta un utente nella chat globale per un po': legge ma non scrive.
 *
 * Resta nella cronologia come warn e ban, l'utente lo vede nello stato
 * dell'account e riceve un messaggio in posta (più un'email, se richiesta).
 * Un mute nuovo sostituisce quello in corso. I permessi li controlla chi
 * chiama.
 *
 * @return array{ok: bool, error?: string, mute_id?: int, until?: string, summary?: array}
 */
function mod_issue_mute(
    mysqli $mysqli,
    int $userId,
    int $adminId,
    string $adminUsername,
    string $reason,
    int $minutes,
    string $privateNote = '',
    bool $sendEmail = false,
    ?string $reportSource = null,
    ?int $reportId = null
): array {
    if (!mod_ensure_table($mysqli)) {
        return ['ok' => false, 'error' => 'Tabella moderazione non disponibile.'];
    }
    if (!function_exists('auth_column_exists') || !auth_column_exists($mysqli, 'utenti', 'chat_timeout_until')) {
        return ['ok' => false, 'error' => 'Il mute non è ancora attivo: esegui migrations/2026_10_01_chat_amici.sql.'];
    }
    if ($minutes < 1 || $minutes > MOD_MUTE_MAX_MINUTES) {
        return ['ok' => false, 'error' => 'Durata del mute non valida (da 1 minuto a un anno).'];
    }
    $reason = mb_substr(trim($reason), 0, 500, 'UTF-8');
    if ($reason === '') {
        return ['ok' => false, 'error' => 'Inserisci il motivo del mute.'];
    }

    $uStmt = $mysqli->prepare('SELECT username, email FROM utenti WHERE id = ? LIMIT 1');
    if (!$uStmt) {
        return ['ok' => false, 'error' => 'Query non valida.'];
    }
    $uStmt->bind_param('i', $userId);
    $uStmt->execute();
    $user = $uStmt->get_result()->fetch_assoc();
    $uStmt->close();
    if (!$user) {
        return ['ok' => false, 'error' => 'Utente non trovato.'];
    }
    $username = (string)$user['username'];
    $email = trim((string)($user['email'] ?? ''));

    $until = date('Y-m-d H:i:s', time() + $minutes * 60);
    $note = trim($privateNote) !== '' ? mb_substr(trim($privateNote), 0, 500, 'UTF-8') : null;

    mod_close_mutes($mysqli, $userId, $adminId, 'Sostituito da un nuovo mute');

    $stmt = $mysqli->prepare("
        INSERT INTO user_moderation_actions
            (user_id, admin_id, action_type, severity, points, reason, private_note, related_report_source, related_report_id, expires_at, created_at)
        VALUES (?, ?, 'mute', 'medium', 0, ?, ?, ?, ?, ?, NOW())
    ");
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Impossibile salvare il mute.'];
    }
    $stmt->bind_param('iisssis', $userId, $adminId, $reason, $note, $reportSource, $reportId, $until);
    $ok = $stmt->execute();
    $muteId = (int)$stmt->insert_id;
    $stmt->close();

    if (!$ok || !mod_set_muted_until($mysqli, $userId, $until)) {
        return ['ok' => false, 'error' => 'Salvataggio del mute fallito.'];
    }

    $durIt = mod_duration_label($minutes, 'it');
    $durEn = mod_duration_label($minutes, 'en');
    $untilIt = date('d/m/Y H:i', strtotime($until));
    $untilEn = date('M j, Y H:i', strtotime($until));
    $plain = str_replace(['*', '[', ']', '`'], '', $reason);

    if (function_exists('sendSecurityInboxMessage')) {
        try {
            sendSecurityInboxMessage(
                $mysqli,
                $userId,
                'Sei stato mutato nella Chat Globale',
                'You have been muted in the Global Chat',
                "Lo staff ti ha mutato nella Chat Globale: puoi leggere, ma non scrivere.\n\n- **Durata:** {$durIt} (fino al {$untilIt})\n- **Motivo:** {$plain}\n\nChat private, gruppi e il resto del sito funzionano come prima. Rileggi le [linee guida](/it/chat-policy); se pensi che sia un errore, apri un ticket in [Supporto](/it/supporto).",
                "The staff muted you in the Global Chat: you can read, but not write.\n\n- **Duration:** {$durEn} (until {$untilEn})\n- **Reason:** {$plain}\n\nPrivate chats, groups and the rest of the site work as before. Please read the [guidelines](/en/chat-policy) again; if you think this is a mistake, open a ticket in [Support](/en/supporto).",
                'moderation'
            );
        } catch (Throwable $e) {
            error_log('[moderation] mute inbox: ' . $e->getMessage());
        }
    }

    if ($sendEmail && $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $site = defined('SITE_NAME') ? (string)SITE_NAME : 'Cripsum™';
        $url = rtrim(defined('SITE_URL') ? (string)SITE_URL : 'https://cripsum.com', '/');
        cripsum_send_email($email, "Mute nella Chat Globale / Global Chat mute - {$site}", [
            'category' => 'warn',
            'lang' => 'it',
            'preheader' => "Sei stato mutato nella Chat Globale per {$durIt}.",
            'primary' => [
                'title' => 'Sei stato mutato nella Chat Globale',
                'intro' => "Ciao **{$username}**, lo staff ti ha mutato nella Chat Globale: puoi leggere, ma non scrivere.",
                'rows' => [['Durata', $durIt], ['Fino al', $untilIt], ['Motivo', $reason]],
                'cta' => ['label' => 'Controlla lo stato dell\'account', 'url' => $url . '/it/impostazioni#stato-account'],
            ],
            'secondary' => [
                'title' => 'You have been muted in the Global Chat',
                'intro' => "Hi **{$username}**, the staff muted you in the Global Chat: you can read, but not write.",
                'rows' => [['Duration', $durEn], ['Until', $untilEn], ['Reason', $reason]],
                'cta' => ['label' => 'View account standing', 'url' => $url . '/en/impostazioni#stato-account'],
            ],
        ], 'tos@cripsum.com');
    }

    cripsum_log_activity($mysqli, $userId, 'mute_applied', "Mute in chat globale per {$durIt}: {$reason}", [
        'mute_id' => $muteId,
        'minutes' => $minutes,
        'until' => $until,
        'admin_id' => $adminId,
        'admin_username' => $adminUsername,
    ]);

    if (function_exists('notifyDiscordSiteLogs')) {
        try {
            notifyDiscordSiteLogs(
                'moderation',
                '🔇 Utente mutato',
                "**{$adminUsername}** ha mutato **{$username}** nella chat globale.",
                [
                    ['name' => 'Utente', 'value' => "@{$username} (#{$userId})", 'inline' => true],
                    ['name' => 'Durata', 'value' => "{$durIt} (fino al {$untilIt})", 'inline' => true],
                    ['name' => 'Motivo', 'value' => $reason, 'inline' => false],
                ],
                $userId
            );
        } catch (Throwable $e) {
            error_log('[moderation] discord mute log: ' . $e->getMessage());
        }
    }

    return [
        'ok' => true,
        'mute_id' => $muteId,
        'until' => $until,
        'summary' => mod_user_summary($mysqli, $userId, true),
    ];
}

/** Toglie il mute prima della scadenza. Il provvedimento resta nella cronologia come revocato. */
function mod_lift_mute(mysqli $mysqli, int $userId, int $adminId, string $adminUsername, string $why = ''): array
{
    if (mod_muted_until($mysqli, $userId) === null) {
        return ['ok' => false, 'error' => 'Questo utente non è mutato.'];
    }
    $why = mb_substr(trim($why), 0, 255, 'UTF-8');
    $closed = mod_close_mutes($mysqli, $userId, $adminId, $why !== '' ? $why : 'Tolto dallo staff');
    if (!mod_set_muted_until($mysqli, $userId, null)) {
        return ['ok' => false, 'error' => 'Impossibile togliere il mute.'];
    }

    // Una sospensione messa prima di questo registro non ha una riga da
    // chiudere: si lascia almeno traccia di chi l'ha tolta.
    if ($closed === 0 && mod_ensure_table($mysqli)) {
        $stmt = $mysqli->prepare("INSERT INTO user_moderation_actions (user_id, admin_id, action_type, severity, points, reason, created_at) VALUES (?, ?, 'unmute', 'low', 0, 'Mute tolto dallo staff', NOW())");
        if ($stmt) {
            $stmt->bind_param('ii', $userId, $adminId);
            $stmt->execute();
            $stmt->close();
        }
    }

    cripsum_log_activity($mysqli, $userId, 'mute_lifted', "Mute in chat globale tolto da {$adminUsername}", [
        'admin_id' => $adminId,
        'admin_username' => $adminUsername,
        'reason' => $why ?: null,
    ]);

    if (function_exists('sendSecurityInboxMessage')) {
        try {
            sendSecurityInboxMessage(
                $mysqli,
                $userId,
                'Mute rimosso',
                'Mute lifted',
                'Lo staff ha tolto il tuo mute: puoi di nuovo scrivere nella [Chat Globale](/it/global-chat).',
                'The staff lifted your mute: you can write in the [Global Chat](/en/global-chat) again.',
                'moderation'
            );
        } catch (Throwable $e) {
            error_log('[moderation] unmute inbox: ' . $e->getMessage());
        }
    }

    return ['ok' => true, 'summary' => mod_user_summary($mysqli, $userId, true)];
}

/**
 * Vero se i ricorsi sono attivi (migrations/2026_12_05_ricorsi.sql): i testi
 * di warn e ban indicano il modulo invece dell'email.
 */
function mod_appeals_enabled(mysqli $mysqli): bool
{
    static $on = null;
    if ($on === null) {
        $on = function_exists('auth_table_exists') && auth_table_exists($mysqli, 'moderation_appeals');
    }
    return $on;
}

/**
 * Toglie il ban dalla riga dell'utente (stesse colonne di sempre, se ci
 * sono). Lo usano lo sblocco dal pannello e un ricorso accolto; avvisi e
 * cronologia li fa mod_on_unban().
 */
function mod_lift_ban(mysqli $mysqli, int $userId): bool
{
    $sets = ['isBannato = 0'];
    foreach (['motivo_ban', 'banned_until', 'banned_at', 'banned_by'] as $column) {
        if (!function_exists('auth_column_exists') || auth_column_exists($mysqli, 'utenti', $column)) {
            $sets[] = "`$column` = NULL";
        }
    }
    if (function_exists('auth_column_exists') && auth_column_exists($mysqli, 'utenti', 'updated_at')) {
        $sets[] = 'updated_at = NOW()';
    }

    $stmt = $mysqli->prepare('UPDATE utenti SET ' . implode(', ', $sets) . ' WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $userId);
    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
}

/**
 * Revoca un warn esistente mantenendolo nello storico. Con $notify falso
 * l'utente non riceve il messaggio «avviso revocato»: lo usa un ricorso
 * accolto, che manda il suo.
 */
function mod_revoke_warn(mysqli $mysqli, int $warnId, int $adminId, string $adminUsername, string $revokeReason = '', bool $notify = true): array
{
    if (!mod_ensure_table($mysqli)) {
        return ['ok' => false, 'error' => 'Tabella moderazione non disponibile.'];
    }

    $sel = $mysqli->prepare("SELECT id, user_id, reason, revoked_at FROM user_moderation_actions WHERE id = ? AND action_type = 'warn' LIMIT 1");
    if (!$sel) return ['ok' => false, 'error' => 'Query non valida.'];
    $sel->bind_param('i', $warnId);
    $sel->execute();
    $row = $sel->get_result()->fetch_assoc();
    $sel->close();

    if (!$row) return ['ok' => false, 'error' => 'Warn non trovato.'];
    if (!empty($row['revoked_at'])) return ['ok' => false, 'error' => 'Questo warn è già stato revocato.'];

    $cleanReason = trim($revokeReason) !== '' ? mb_substr(trim($revokeReason), 0, 255, 'UTF-8') : null;
    $upd = $mysqli->prepare("UPDATE user_moderation_actions SET revoked_at = NOW(), revoked_by = ?, revoke_reason = ? WHERE id = ? LIMIT 1");
    if (!$upd) return ['ok' => false, 'error' => 'Aggiornamento non valido.'];
    $upd->bind_param('isi', $adminId, $cleanReason, $warnId);
    $ok = $upd->execute();
    $upd->close();

    if (!$ok) return ['ok' => false, 'error' => 'Impossibile revocare il warn.'];

    $userId = (int)$row['user_id'];
    cripsum_log_activity($mysqli, $userId, 'warn_revoked', "Warn #{$warnId} revocato da {$adminUsername}", [
        'warn_id' => $warnId,
        'revoke_reason' => $cleanReason,
    ]);

    if ($notify && function_exists('sendSecurityInboxMessage')) {
        try {
            $bodyIt = "Un avviso di moderazione sul tuo account (#{$warnId}) è stato revocato dallo staff." . ($cleanReason ? "\n\n**Nota:** {$cleanReason}" : '');
            $bodyEn = "A moderation warning on your account (#{$warnId}) has been revoked by staff." . ($cleanReason ? "\n\n**Note:** {$cleanReason}" : '');
            sendSecurityInboxMessage($mysqli, $userId, 'Avviso di moderazione revocato', 'Moderation warning revoked', $bodyIt, $bodyEn, 'moderation');
        } catch (Throwable $e) {
        }
    }

    return ['ok' => true, 'user_id' => $userId];
}

/** Aggiunge una nota interna visibile solo allo staff. */
function mod_add_staff_note(mysqli $mysqli, int $userId, int $adminId, string $note): array
{
    if (!mod_ensure_table($mysqli)) {
        return ['ok' => false, 'error' => 'Tabella moderazione non disponibile.'];
    }
    $clean = trim($note);
    if ($clean === '') return ['ok' => false, 'error' => 'Scrivi una nota.'];
    $clean = mb_substr($clean, 0, 500, 'UTF-8');

    $stmt = $mysqli->prepare("INSERT INTO user_moderation_actions (user_id, admin_id, action_type, severity, points, reason, private_note, created_at) VALUES (?, ?, 'note', 'low', 0, '', ?, NOW())");
    if (!$stmt) return ['ok' => false, 'error' => 'Query non valida.'];
    $stmt->bind_param('iis', $userId, $adminId, $clean);
    $ok = $stmt->execute();
    $id = (int)$stmt->insert_id;
    $stmt->close();

    return $ok ? ['ok' => true, 'note_id' => $id] : ['ok' => false, 'error' => 'Salvataggio nota fallito.'];
}

/** Registra un ban nella cronologia + invia email coerente + audit + Discord #site-logs. */
function mod_on_ban(mysqli $mysqli, array $target, int $adminId, string $adminUsername, string $reason, string $duration, ?string $bannedUntil): void
{
    $userId = (int)$target['id'];
    $username = (string)($target['username'] ?? ('Utente #' . $userId));
    $email = trim((string)($target['email'] ?? ''));

    require_once __DIR__ . '/voice.php';
    voice_drop($userId); // fuori da qualunque chiamata

    if (mod_ensure_table($mysqli)) {
        try {
            $reasonClean = mb_substr(trim($reason), 0, 500, 'UTF-8');
            $stmt = $mysqli->prepare("INSERT INTO user_moderation_actions (user_id, admin_id, action_type, severity, points, reason, expires_at, created_at) VALUES (?, ?, 'ban', 'high', 0, ?, ?, NOW())");
            if ($stmt) {
                $stmt->bind_param('iiss', $userId, $adminId, $reasonClean, $bannedUntil);
                $stmt->execute();
                $stmt->close();
            }
        } catch (Throwable $e) {
            error_log('[moderation] on_ban insert: ' . $e->getMessage());
        }
    }

    cripsum_log_activity($mysqli, $userId, 'ban_applied', $bannedUntil ? "Account sospeso fino al " . date('d/m/Y H:i', strtotime($bannedUntil)) : 'Account bannato permanentemente', [
        'reason' => $reason,
        'duration' => $duration,
        'banned_until' => $bannedUntil,
        'admin_id' => $adminId,
        'admin_username' => $adminUsername,
    ]);

    $durIt = $bannedUntil ? 'Sospensione temporanea (fino al ' . date('d/m/Y H:i', strtotime($bannedUntil)) . ')' : 'Ban permanente';
    $durEn = $bannedUntil ? 'Temporary suspension (until ' . date('M j, Y H:i', strtotime($bannedUntil)) . ')' : 'Permanent ban';
    $reasonShowIt = trim($reason) !== '' ? trim($reason) : 'Violazione dei Termini di servizio';
    $reasonShowEn = trim($reason) !== '' ? trim($reason) : 'Breach of the Terms of Service';

    // Chi è bannato non entra più: accedendo arriva alla pagina del ban, che
    // ha il modulo del ricorso. Senza la tabella dei ricorsi resta l'email.
    if (mod_appeals_enabled($mysqli)) {
        $siteUrl = rtrim(defined('SITE_URL') ? (string)SITE_URL : 'https://cripsum.com', '/');
        $banAppealIt = "Se ritieni che la decisione sia errata, puoi chiedere un ricorso entro 6 mesi: accedi da {$siteUrl}/it/accedi con il tuo account e trovi il modulo nella pagina della sospensione (un ricorso per provvedimento).";
        $banAppealEn = "If you disagree, you can request an appeal within 6 months: sign in at {$siteUrl}/en/accedi with your account and you will find the form on the suspension page (one appeal per action).";
    } else {
        $banAppealIt = 'Se ritieni che questa decisione sia errata, puoi chiedere un riesame entro 6 mesi scrivendo a **tos@cripsum.com**.';
        $banAppealEn = 'If you disagree, you can request a review within 6 months by emailing **tos@cripsum.com**.';
    }

    if (function_exists('sendSecurityInboxMessage')) {
        try {
            sendSecurityInboxMessage(
                $mysqli,
                $userId,
                'Account sospeso',
                'Account suspended',
                "Il tuo account è stato sospeso.\n\n- **Provvedimento:** {$durIt}\n- **Motivo:** {$reasonShowIt}\n\n" . $banAppealIt,
                "Your account has been suspended.\n\n- **Action:** {$durEn}\n- **Reason:** {$reasonShowEn}\n\n" . $banAppealEn,
                'moderation'
            );
        } catch (Throwable $e) {
        }
    }

    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $site = defined('SITE_NAME') ? (string)SITE_NAME : 'Cripsum™';
        cripsum_send_email($email, "Account sospeso / Account suspended - {$site}", [
            'category' => 'ban',
            'lang' => 'it',
            'preheader' => "Il tuo account {$site} è stato sospeso.",
            'primary' => [
                'title' => 'Il tuo account è stato sospeso',
                'intro' => "Ciao **{$username}**, il tuo account su **{$site}** è stato sospeso dallo staff.",
                'rows' => [
                    ['Provvedimento', $durIt],
                    ['Motivo', $reasonShowIt],
                ],
                'callout' => [
                    'type' => 'danger',
                    'text' => 'Non è consentito creare altri account per aggirare il ban. ' . $banAppealIt,
                ],
            ],
            'secondary' => [
                'title' => 'Your account has been suspended',
                'intro' => "Hi **{$username}**, your **{$site}** account has been suspended by staff.",
                'rows' => [
                    ['Action', $durEn],
                    ['Reason', $reasonShowEn],
                ],
                'callout' => [
                    'type' => 'danger',
                    'text' => 'Creating another account to evade a ban is not allowed. ' . $banAppealEn,
                ],
            ],
        ], 'tos@cripsum.com');
    }

    if (function_exists('notifyDiscordSiteLogs')) {
        try {
            notifyDiscordSiteLogs(
                'moderation',
                '🔨 Utente bannato',
                "**{$adminUsername}** ha bannato **{$username}**.",
                [
                    ['name' => 'Utente', 'value' => "@{$username} (#{$userId})", 'inline' => true],
                    ['name' => 'Durata', 'value' => $durIt, 'inline' => true],
                    ['name' => 'Motivo', 'value' => $reasonShowIt, 'inline' => false],
                ],
                $userId
            );
        } catch (Throwable $e) {
        }
    }
}

/**
 * Registra un unban nella cronologia + invia posta, email e log Discord.
 * Con $notify falso niente posta ed email: un ricorso accolto manda le sue.
 */
function mod_on_unban(mysqli $mysqli, array $target, int $adminId, string $adminUsername, bool $notify = true): void
{
    $userId = (int)$target['id'];
    $username = (string)($target['username'] ?? ('Utente #' . $userId));
    $email = trim((string)($target['email'] ?? ''));

    if (mod_ensure_table($mysqli)) {
        try {
            $stmt = $mysqli->prepare("INSERT INTO user_moderation_actions (user_id, admin_id, action_type, severity, points, reason, created_at) VALUES (?, ?, 'unban', 'low', 0, 'Sospensione rimossa dallo staff', NOW())");
            if ($stmt) {
                $stmt->bind_param('ii', $userId, $adminId);
                $stmt->execute();
                $stmt->close();
            }
        } catch (Throwable $e) {
        }
    }

    cripsum_log_activity($mysqli, $userId, 'unban_applied', "Sospensione rimossa da {$adminUsername}", [
        'admin_id' => $adminId,
        'admin_username' => $adminUsername,
    ]);

    if ($notify && function_exists('sendSecurityInboxMessage')) {
        try {
            sendSecurityInboxMessage(
                $mysqli,
                $userId,
                'Sospensione rimossa',
                'Suspension lifted',
                "La sospensione sul tuo account è stata rimossa dallo staff. Ora puoi tornare a usare Cripsum™ normalmente.",
                "The suspension on your account has been lifted by staff. You can now use Cripsum™ normally again.",
                'moderation'
            );
        } catch (Throwable $e) {
        }
    }

    if ($notify && $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $site = defined('SITE_NAME') ? (string)SITE_NAME : 'Cripsum™';
        $url = rtrim(defined('SITE_URL') ? (string)SITE_URL : 'https://cripsum.com', '/');
        cripsum_send_email($email, "Sospensione rimossa / Suspension lifted - {$site}", [
            'category' => 'unban',
            'lang' => 'it',
            'preheader' => "La sospensione sul tuo account {$site} è stata rimossa.",
            'primary' => [
                'title' => 'Sospensione rimossa',
                'intro' => "Ciao **{$username}**, il ban sul tuo account **{$site}** è stato rimosso dallo staff.",
                'body' => 'Ora puoi tornare ad accedere normalmente al sito.',
                'cta' => ['label' => 'Accedi a ' . $site, 'url' => $url . '/it/accedi'],
                'callout' => ['type' => 'success', 'text' => 'Ti invitiamo a rispettare i Termini di servizio per mantenere il tuo account in regola.'],
            ],
            'secondary' => [
                'title' => 'Suspension lifted',
                'intro' => "Hi **{$username}**, the ban on your **{$site}** account has been lifted by staff.",
                'body' => 'You can now sign in normally again.',
                'cta' => ['label' => 'Sign in to ' . $site, 'url' => $url . '/en/accedi'],
            ],
        ], 'tos@cripsum.com');
    }

    if (function_exists('notifyDiscordSiteLogs')) {
        try {
            notifyDiscordSiteLogs(
                'moderation',
                '🔓 Utente sbannato',
                "**{$adminUsername}** ha rimosso il ban da **{$username}**.",
                [['name' => 'Utente', 'value' => "@{$username} (#{$userId})", 'inline' => true]],
                $userId
            );
        } catch (Throwable $e) {
        }
    }
}
