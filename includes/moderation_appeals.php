<?php

declare(strict_types=1);

/**
 * Cripsum™ — Ricorsi (appeal) su warn e ban.
 *
 * Regole:
 * - si fa ricorso solo su un provvedimento attivo (warn non scaduto e non
 *   revocato, ban in corso) e al massimo entro APPEAL_WINDOW_DAYS dal giorno
 *   in cui è stato emesso;
 * - un ricorso per provvedimento: lo garantisce il database (UNIQUE su
 *   `target_key`), anche con due invii nello stesso istante; non si ritira;
 * - chi è bannato arriva qui col gettone di includes/appeal_access.php, mai
 *   col cookie `user_id` della pagina del ban.
 *
 * Lo staff decide dal pannello (api/admin/appeals.php): accolto vuol dire
 * warn revocato o ban tolto, respinto vuol dire una risposta obbligatoria.
 * In tutti e due i casi l'utente riceve posta, email e, se ha Discord
 * collegato, un messaggio di Poppy.
 *
 * Tabella: migrations/2026_12_05_ricorsi.sql. Finché manca, appeals_ready()
 * è falso e il sito si comporta come prima.
 */

require_once __DIR__ . '/moderation.php';
require_once __DIR__ . '/appeal_access.php';

const APPEAL_WINDOW_DAYS = 180;
const APPEAL_MIN_LENGTH = 30;
const APPEAL_MAX_LENGTH = 2000;
const APPEAL_REPLY_MAX = 2000;

function appeals_ready(mysqli $mysqli): bool
{
    static $ready = null;
    if ($ready === null) {
        $ready = function_exists('auth_table_exists') && auth_table_exists($mysqli, 'moderation_appeals')
            && auth_table_exists($mysqli, 'user_moderation_actions');
    }
    return $ready;
}

// ── Cosa si può impugnare ───────────────────────────────────────────────

/**
 * I provvedimenti attivi di un utente, con la chiave del ricorso:
 * "action:<id>" per un warn o un ban del registro, "ban:legacy:…" per un
 * ban più vecchio del registro. Ogni voce dice anche se si è ancora in tempo.
 *
 * @return array<string, array>
 */
function appeal_targets(mysqli $mysqli, int $userId): array
{
    $out = [];
    if ($userId <= 0 || !mod_ensure_table($mysqli)) {
        return $out;
    }

    $summary = mod_user_summary($mysqli, $userId, false);
    $now = time();

    foreach ($summary['active_warnings'] ?? [] as $warn) {
        $created = strtotime((string)$warn['created_at']) ?: $now;
        $key = 'action:' . (int)$warn['id'];
        $out[$key] = [
            'key' => $key,
            'type' => 'warn',
            'action_id' => (int)$warn['id'],
            'severity' => (string)$warn['severity'],
            'points' => (int)$warn['points'],
            'reason' => (string)$warn['reason'],
            'created_at' => (string)$warn['created_at'],
            'expires_at' => $warn['expires_at'],
            'within_window' => $now - $created <= APPEAL_WINDOW_DAYS * 86400,
        ];
    }

    $ban = appeal_ban_target($mysqli, $userId, $summary);
    if ($ban) {
        $out[$ban['key']] = $ban;
    }

    return $out;
}

/** Il ban in corso come voce impugnabile, o null se l'utente non è bannato. */
function appeal_ban_target(mysqli $mysqli, int $userId, ?array $summary = null): ?array
{
    $summary ??= mod_user_summary($mysqli, $userId, false);
    if (empty($summary['is_banned'])) {
        return null;
    }

    $info = $summary['ban_info'] ?? [];
    $until = !empty($info['banned_until']) ? (string)$info['banned_until'] : null;

    // Il ban del registro vale se è più recente dell'ultimo unban: prima del
    // 1/12/2026 i ban non si registravano, e quei ban hanno una chiave loro.
    $row = null;
    $lastUnban = 0;
    try {
        $stmt = $mysqli->prepare("SELECT id, reason, created_at FROM user_moderation_actions WHERE user_id = ? AND action_type = 'ban' AND revoked_at IS NULL ORDER BY id DESC LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc() ?: null;
            $stmt->close();
        }
        $stmt = $mysqli->prepare("SELECT COALESCE(MAX(id), 0) FROM user_moderation_actions WHERE user_id = ? AND action_type = 'unban'");
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $lastUnban = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
            $stmt->close();
        }
    } catch (Throwable $e) {
        error_log('[appeals] ban target: ' . $e->getMessage());
    }

    $reason = trim((string)($info['reason'] ?? ''));
    if ($row && (int)$row['id'] > $lastUnban) {
        $created = strtotime((string)$row['created_at']) ?: time();
        return [
            'key' => 'action:' . (int)$row['id'],
            'type' => 'ban',
            'action_id' => (int)$row['id'],
            'severity' => 'high',
            'points' => 0,
            'reason' => $reason !== '' ? $reason : (string)$row['reason'],
            'created_at' => (string)$row['created_at'],
            'expires_at' => $until,
            'within_window' => time() - $created <= APPEAL_WINDOW_DAYS * 86400,
        ];
    }

    return [
        'key' => 'ban:legacy:' . $userId . ':' . ($until ? date('YmdHi', strtotime($until)) : 'perm'),
        'type' => 'ban',
        'action_id' => null,
        'severity' => 'high',
        'points' => 0,
        'reason' => $reason,
        'created_at' => null,
        'expires_at' => $until,
        'within_window' => true,
    ];
}

/** I ricorsi di un utente, per chiave. Solo i campi che l'utente può vedere. */
function appeal_user_appeals(mysqli $mysqli, int $userId): array
{
    $out = [];
    if ($userId <= 0 || !appeals_ready($mysqli)) {
        return $out;
    }

    try {
        $stmt = $mysqli->prepare('SELECT id, target_key, action_id, action_type, status, message, staff_reply, outcome, created_at, decided_at FROM moderation_appeals WHERE user_id = ? ORDER BY id DESC LIMIT 100');
        if (!$stmt) {
            return $out;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $out[(string)$row['target_key']] = $row;
        }
        $stmt->close();
    } catch (Throwable $e) {
        error_log('[appeals] user appeals: ' . $e->getMessage());
    }

    return $out;
}

// ── Invio ───────────────────────────────────────────────────────────────

/**
 * Registra un ricorso. $userId arriva sempre dalla sessione o dal gettone,
 * mai dalla richiesta.
 *
 * @return array{ok: bool, message: string, code?: string}
 */
function appeal_submit(mysqli $mysqli, int $userId, string $targetKey, string $message, bool $confirmed, string $lang = 'it'): array
{
    $en = $lang === 'en';
    $t = static fn(string $it, string $enText): string => $en ? $enText : $it;
    $fail = static fn(string $code, string $text): array => ['ok' => false, 'code' => $code, 'message' => $text];

    if (!appeals_ready($mysqli)) {
        return $fail('unavailable', $t('I ricorsi non sono ancora disponibili.', 'Appeals are not available yet.'));
    }

    $targets = appeal_targets($mysqli, $userId);
    $target = $targets[$targetKey] ?? null;
    if (!$target) {
        return $fail('target', $t('Questo provvedimento non è più attivo.', 'This action is no longer active.'));
    }
    if (isset(appeal_user_appeals($mysqli, $userId)[$targetKey])) {
        return $fail('exists', $t('Hai già inviato un ricorso per questo provvedimento.', 'You already appealed this action.'));
    }
    if (empty($target['within_window'])) {
        return $fail('window', $t('Sono passati più di 6 mesi: per questo provvedimento non si può più fare ricorso.', 'More than 6 months have passed: this action can no longer be appealed.'));
    }

    $message = trim(str_replace("\r\n", "\n", mb_scrub($message, 'UTF-8')));
    $length = mb_strlen($message, 'UTF-8');
    if ($length < APPEAL_MIN_LENGTH) {
        return $fail('short', $t('Spiega meglio: servono almeno ' . APPEAL_MIN_LENGTH . ' caratteri.', 'Please explain more: at least ' . APPEAL_MIN_LENGTH . ' characters.'));
    }
    if ($length > APPEAL_MAX_LENGTH) {
        return $fail('long', $t('Il ricorso può essere lungo al massimo ' . APPEAL_MAX_LENGTH . ' caratteri.', 'The appeal can be at most ' . APPEAL_MAX_LENGTH . ' characters long.'));
    }
    if (!$confirmed) {
        return $fail('confirm', $t('Conferma che quello che hai scritto è vero.', 'Please confirm that what you wrote is true.'));
    }

    $rateId = 'user:' . $userId;
    if (function_exists('auth_rate_limited') && auth_rate_limited($mysqli, $rateId, 'appeal_submit', 5, 60)) {
        return $fail('rate', $t('Troppi tentativi. Riprova tra un po\'.', 'Too many attempts. Try again later.'));
    }
    if (function_exists('auth_record_login_attempt')) {
        auth_record_login_attempt($mysqli, $userId, $rateId, false, 'appeal_submit');
    }

    $snapshot = appeal_snapshot($mysqli, $target);
    $snapshotJson = (string)json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $actionId = $target['action_id'] !== null ? (int)$target['action_id'] : null;
    $type = (string)$target['type'];
    $ip = function_exists('auth_client_ip') ? auth_client_ip() : substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $ua = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250, 'UTF-8');

    try {
        $stmt = $mysqli->prepare('
            INSERT INTO moderation_appeals (user_id, action_id, target_key, action_type, action_snapshot, message, ip_address, user_agent, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ');
        if (!$stmt) {
            return $fail('error', $t('Non sono riuscito a salvare il ricorso. Riprova.', 'Could not save the appeal. Try again.'));
        }
        $stmt->bind_param('iissssss', $userId, $actionId, $targetKey, $type, $snapshotJson, $message, $ip, $ua);
        $ok = $stmt->execute();
        $errno = $stmt->errno;
        $appealId = (int)$stmt->insert_id;
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        $ok = false;
        $errno = (int)$e->getCode();
        $appealId = 0;
    }

    if (!$ok) {
        if ($errno === 1062) {
            return $fail('exists', $t('Hai già inviato un ricorso per questo provvedimento.', 'You already appealed this action.'));
        }
        return $fail('error', $t('Non sono riuscito a salvare il ricorso. Riprova.', 'Could not save the appeal. Try again.'));
    }

    $typeIt = $type === 'ban' ? 'sospensione' : 'warn';
    cripsum_log_activity($mysqli, $userId, 'appeal_submitted', "Ricorso #{$appealId} sul {$typeIt}", [
        'appeal_id' => $appealId,
        'target' => $targetKey,
    ]);

    if (function_exists('notifyDiscordSiteLogs')) {
        try {
            $username = appeal_username($mysqli, $userId);
            notifyDiscordSiteLogs(
                'moderation',
                '📨 Nuovo ricorso',
                "**{$username}** chiede di rivedere un " . ($type === 'ban' ? 'ban' : 'warn') . '. Lo trovi nel pannello admin, sezione «Ricorsi».',
                [
                    ['name' => 'Utente', 'value' => "@{$username} (#{$userId})", 'inline' => true],
                    ['name' => 'Provvedimento', 'value' => $type === 'ban' ? 'Ban' : 'Warn (' . mod_severity_label((string)$target['severity']) . ')', 'inline' => true],
                    ['name' => 'Motivo del provvedimento', 'value' => mb_substr((string)$target['reason'] ?: '—', 0, 300, 'UTF-8'), 'inline' => false],
                    ['name' => 'Ricorso', 'value' => mb_substr($message, 0, 500, 'UTF-8'), 'inline' => false],
                ],
                $userId
            );
        } catch (Throwable $e) {
            error_log('[appeals] discord log: ' . $e->getMessage());
        }
    }

    // Chi è bannato non apre la posta del sito: la risposta la trova qui.
    return ['ok' => true, 'code' => 'sent', 'message' => $type === 'ban'
        ? $t('Ricorso inviato. Lo staff lo esamina e ti risponde per email e in questa pagina.', 'Appeal sent. The staff will review it and answer by email and on this page.')
        : $t('Ricorso inviato. Lo staff lo esamina e ti risponde per email e nella posta del sito.', 'Appeal sent. The staff will review it and answer by email and in your site inbox.')];
}

/** Il provvedimento com'è adesso, da conservare insieme al ricorso. */
function appeal_snapshot(mysqli $mysqli, array $target): array
{
    $snap = [
        'type' => $target['type'],
        'severity' => $target['severity'],
        'points' => $target['points'],
        'reason' => $target['reason'],
        'created_at' => $target['created_at'],
        'expires_at' => $target['expires_at'],
        'admin_id' => null,
        'admin_username' => null,
    ];

    if (!empty($target['action_id'])) {
        $row = appeal_action_row($mysqli, (int)$target['action_id']);
        if ($row) {
            $snap['admin_id'] = $row['admin_id'] !== null ? (int)$row['admin_id'] : null;
            $snap['admin_username'] = $row['admin_username'];
            $snap['related_report'] = $row['related_report_source'] ? $row['related_report_source'] . '#' . $row['related_report_id'] : null;
        }
    }

    return $snap;
}

/** Una riga del registro dei provvedimenti, con chi l'ha emessa e chi l'ha revocata. */
function appeal_action_row(mysqli $mysqli, int $actionId): ?array
{
    try {
        $stmt = $mysqli->prepare('
            SELECT a.*, ad.username AS admin_username, rv.username AS revoked_by_username
            FROM user_moderation_actions a
            LEFT JOIN utenti ad ON ad.id = a.admin_id
            LEFT JOIN utenti rv ON rv.id = a.revoked_by
            WHERE a.id = ? LIMIT 1
        ');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $actionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $row;
    } catch (Throwable $e) {
        return null;
    }
}

function appeal_username(mysqli $mysqli, int $userId): string
{
    try {
        $stmt = $mysqli->prepare('SELECT username FROM utenti WHERE id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $name = (string)($stmt->get_result()->fetch_row()[0] ?? '');
            $stmt->close();
            if ($name !== '') {
                return $name;
            }
        }
    } catch (Throwable $e) {
    }
    return 'Utente #' . $userId;
}

// ── Staff ───────────────────────────────────────────────────────────────

function appeal_pending_count(mysqli $mysqli): int
{
    if (!appeals_ready($mysqli)) {
        return 0;
    }
    try {
        $res = $mysqli->query("SELECT COUNT(*) FROM moderation_appeals WHERE status = 'pending'");
        return $res ? (int)($res->fetch_row()[0] ?? 0) : 0;
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Elenco per il pannello. In attesa: dal più vecchio (è una coda); gli
 * altri: dal più recente.
 */
function appeal_admin_list(mysqli $mysqli, string $status, int $page = 1, int $limit = 20): array
{
    $out = ['items' => [], 'counts' => ['pending' => 0, 'accepted' => 0, 'rejected' => 0], 'pagination' => ['page' => 1, 'pages' => 1, 'total' => 0]];
    if (!appeals_ready($mysqli)) {
        return $out;
    }

    $res = $mysqli->query('SELECT status, COUNT(*) FROM moderation_appeals GROUP BY status');
    while ($res && ($r = $res->fetch_row())) {
        $out['counts'][(string)$r[0]] = (int)$r[1];
    }

    $filter = in_array($status, ['pending', 'accepted', 'rejected'], true) ? $status : '';
    $total = $filter !== '' ? $out['counts'][$filter] : array_sum($out['counts']);
    $limit = max(5, min(50, $limit));
    $pages = max(1, (int)ceil($total / $limit));
    $page = max(1, min($pages, $page));
    $offset = ($page - 1) * $limit;
    $out['pagination'] = ['page' => $page, 'pages' => $pages, 'total' => $total];

    $where = $filter !== '' ? 'WHERE a.status = ?' : '';
    $order = $filter === 'pending' ? 'a.created_at ASC, a.id ASC' : 'a.created_at DESC, a.id DESC';
    $stmt = $mysqli->prepare("
        SELECT a.id, a.user_id, a.action_type, a.status, a.message, a.action_snapshot, a.outcome, a.created_at, a.decided_at,
               u.username, d.username AS decided_by_username
        FROM moderation_appeals a
        LEFT JOIN utenti u ON u.id = a.user_id
        LEFT JOIN utenti d ON d.id = a.decided_by
        $where
        ORDER BY $order
        LIMIT ? OFFSET ?
    ");
    if (!$stmt) {
        return $out;
    }
    if ($filter !== '') {
        $stmt->bind_param('sii', $filter, $limit, $offset);
    } else {
        $stmt->bind_param('ii', $limit, $offset);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $snap = json_decode((string)$row['action_snapshot'], true) ?: [];
        $out['items'][] = [
            'id' => (int)$row['id'],
            'user_id' => (int)$row['user_id'],
            'username' => (string)($row['username'] ?? ('#' . $row['user_id'])),
            'action_type' => (string)$row['action_type'],
            'severity' => (string)($snap['severity'] ?? ''),
            'reason' => (string)($snap['reason'] ?? ''),
            'excerpt' => mb_substr(preg_replace('/\s+/u', ' ', (string)$row['message']) ?? '', 0, 160, 'UTF-8'),
            'status' => (string)$row['status'],
            'outcome' => $row['outcome'],
            'created_at' => (string)$row['created_at'],
            'decided_at' => $row['decided_at'],
            'decided_by' => $row['decided_by_username'],
        ];
    }
    $stmt->close();

    return $out;
}

/** Tutto quello che serve per decidere un ricorso. */
function appeal_admin_detail(mysqli $mysqli, int $appealId): ?array
{
    if (!appeals_ready($mysqli) || $appealId <= 0) {
        return null;
    }

    $stmt = $mysqli->prepare('
        SELECT a.*, u.username, u.ruolo, d.username AS decided_by_username
        FROM moderation_appeals a
        LEFT JOIN utenti u ON u.id = a.user_id
        LEFT JOIN utenti d ON d.id = a.decided_by
        WHERE a.id = ? LIMIT 1
    ');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $appealId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }

    $userId = (int)$row['user_id'];
    $snap = json_decode((string)$row['action_snapshot'], true) ?: [];
    $summary = mod_user_summary($mysqli, $userId, true);

    // Il provvedimento adesso: ancora attivo, scaduto, revocato, ban tolto.
    $action = null;
    $current = 'unknown';
    if (!empty($row['action_id'])) {
        $action = appeal_action_row($mysqli, (int)$row['action_id']);
    }
    if ($row['action_type'] === 'warn') {
        if (!$action) {
            $current = 'missing';
        } elseif (!empty($action['revoked_at'])) {
            $current = 'revoked';
        } elseif (!empty($action['expires_at']) && strtotime((string)$action['expires_at']) <= time()) {
            $current = 'expired';
        } else {
            $current = 'active';
        }
    } else {
        $ban = appeal_ban_target($mysqli, $userId, $summary);
        $current = $ban && $ban['key'] === $row['target_key'] ? 'active' : ($ban ? 'replaced' : 'lifted');
    }

    $previous = [];
    $p = $mysqli->prepare('SELECT id, action_type, status, created_at FROM moderation_appeals WHERE user_id = ? AND id <> ? ORDER BY id DESC LIMIT 10');
    if ($p) {
        $p->bind_param('ii', $userId, $appealId);
        $p->execute();
        $previous = $p->get_result()->fetch_all(MYSQLI_ASSOC);
        $p->close();
    }

    return [
        'appeal' => [
            'id' => (int)$row['id'],
            'user_id' => $userId,
            'username' => (string)($row['username'] ?? ('#' . $userId)),
            'user_role' => (string)($row['ruolo'] ?? 'utente'),
            'action_id' => $row['action_id'] !== null ? (int)$row['action_id'] : null,
            'action_type' => (string)$row['action_type'],
            'target_key' => (string)$row['target_key'],
            'message' => (string)$row['message'],
            'status' => (string)$row['status'],
            'staff_reply' => $row['staff_reply'],
            'outcome' => $row['outcome'],
            'created_at' => (string)$row['created_at'],
            'decided_at' => $row['decided_at'],
            'decided_by' => $row['decided_by_username'],
        ],
        'snapshot' => $snap,
        'action' => $action ? [
            'id' => (int)$action['id'],
            'reason' => (string)$action['reason'],
            'severity' => (string)$action['severity'],
            'points' => (int)$action['points'],
            'private_note' => $action['private_note'],
            'admin_id' => $action['admin_id'] !== null ? (int)$action['admin_id'] : null,
            'admin_username' => $action['admin_username'],
            'created_at' => (string)$action['created_at'],
            'expires_at' => $action['expires_at'],
            'revoked_at' => $action['revoked_at'],
            'revoked_by' => $action['revoked_by_username'],
            'revoke_reason' => $action['revoke_reason'],
            'related_report' => $action['related_report_source'] ? $action['related_report_source'] . '#' . $action['related_report_id'] : null,
        ] : null,
        'current' => $current,
        'standing' => [
            'label' => (string)($summary['standing']['label_it'] ?? ''),
            'color' => (string)($summary['standing']['color'] ?? ''),
            'active_warnings' => (int)($summary['active_warnings_count'] ?? 0),
            'active_points' => (int)($summary['active_points'] ?? 0),
            'is_banned' => !empty($summary['is_banned']),
        ],
        'history' => array_slice($summary['history'] ?? [], 0, 8),
        'previous' => $previous,
    ];
}

/**
 * Decide un ricorso. $admin = ['id', 'username'] di chi decide; i permessi
 * (admin_can_manage_user) li controlla api/admin/appeals.php.
 *
 * @return array{ok: bool, message: string, outcome?: string}
 */
function appeal_decide(mysqli $mysqli, int $appealId, array $admin, string $decision, string $reply): array
{
    if (!appeals_ready($mysqli)) {
        return ['ok' => false, 'message' => 'Esegui migrations/2026_12_05_ricorsi.sql.'];
    }
    if (!in_array($decision, ['accept', 'reject'], true)) {
        return ['ok' => false, 'message' => 'Decisione non valida.'];
    }

    $reply = trim(str_replace("\r\n", "\n", mb_scrub($reply, 'UTF-8')));
    if (mb_strlen($reply, 'UTF-8') > APPEAL_REPLY_MAX) {
        return ['ok' => false, 'message' => 'La risposta è troppo lunga (massimo ' . APPEAL_REPLY_MAX . ' caratteri).'];
    }
    if ($decision === 'reject' && mb_strlen($reply, 'UTF-8') < 10) {
        return ['ok' => false, 'message' => 'Per respingere un ricorso scrivi all\'utente il perché (almeno 10 caratteri).'];
    }

    $detail = appeal_admin_detail($mysqli, $appealId);
    if (!$detail) {
        return ['ok' => false, 'message' => 'Ricorso non trovato.'];
    }
    if ($detail['appeal']['status'] !== 'pending') {
        return ['ok' => false, 'message' => 'Questo ricorso è già stato deciso.'];
    }

    $adminId = (int)$admin['id'];
    $adminName = (string)$admin['username'];
    $status = $decision === 'accept' ? 'accepted' : 'rejected';
    $replyOrNull = $reply !== '' ? $reply : null;

    // Prima si prende il ricorso (una sola decisione anche con due admin
    // insieme), poi si revoca o si sbanna.
    $claim = $mysqli->prepare("UPDATE moderation_appeals SET status = ?, staff_reply = ?, decided_by = ?, decided_at = NOW() WHERE id = ? AND status = 'pending'");
    if (!$claim) {
        return ['ok' => false, 'message' => 'Query non valida.'];
    }
    $claim->bind_param('ssii', $status, $replyOrNull, $adminId, $appealId);
    $claim->execute();
    $mine = $claim->affected_rows === 1;
    $claim->close();
    if (!$mine) {
        return ['ok' => false, 'message' => 'Questo ricorso è già stato deciso.'];
    }

    $appeal = $detail['appeal'];
    $userId = (int)$appeal['user_id'];
    $outcome = null;

    if ($decision === 'accept') {
        $outcome = 'already_inactive';
        if ($appeal['action_type'] === 'warn' && $detail['current'] === 'active' && $appeal['action_id']) {
            $revoke = mod_revoke_warn($mysqli, (int)$appeal['action_id'], $adminId, $adminName, 'Ricorso accolto', false);
            if (!empty($revoke['ok'])) {
                $outcome = 'warn_revoked';
            }
        } elseif ($appeal['action_type'] === 'ban' && $detail['current'] === 'active') {
            if (mod_lift_ban($mysqli, $userId)) {
                $target = ['id' => $userId, 'username' => $appeal['username'], 'email' => appeal_user_email($mysqli, $userId)];
                mod_on_unban($mysqli, $target, $adminId, $adminName, false);
                $outcome = 'unbanned';
            }
        }

        $o = $mysqli->prepare('UPDATE moderation_appeals SET outcome = ? WHERE id = ?');
        if ($o) {
            $o->bind_param('si', $outcome, $appealId);
            $o->execute();
            $o->close();
        }
    }

    cripsum_log_activity($mysqli, $userId, $decision === 'accept' ? 'appeal_accepted' : 'appeal_rejected', "Ricorso #{$appealId} " . ($decision === 'accept' ? 'accolto' : 'respinto') . " da {$adminName}", [
        'appeal_id' => $appealId,
        'outcome' => $outcome,
        'admin_id' => $adminId,
    ]);

    appeal_notify_decision($mysqli, $detail, $decision === 'accept', $outcome, $reply);

    if (function_exists('notifyDiscordSiteLogs')) {
        try {
            notifyDiscordSiteLogs(
                'moderation',
                $decision === 'accept' ? '✅ Ricorso accolto' : '❌ Ricorso respinto',
                "**{$adminName}** ha " . ($decision === 'accept' ? 'accolto' : 'respinto') . " il ricorso di **{$appeal['username']}**.",
                array_values(array_filter([
                    ['name' => 'Provvedimento', 'value' => $appeal['action_type'] === 'ban' ? 'Ban' : 'Warn', 'inline' => true],
                    $outcome ? ['name' => 'Esito', 'value' => appeal_outcome_label($outcome), 'inline' => true] : null,
                    $reply !== '' ? ['name' => 'Risposta', 'value' => mb_substr($reply, 0, 500, 'UTF-8'), 'inline' => false] : null,
                ])),
                $userId
            );
        } catch (Throwable $e) {
            error_log('[appeals] discord decision: ' . $e->getMessage());
        }
    }

    return [
        'ok' => true,
        'outcome' => $outcome,
        'message' => $decision === 'accept'
            ? 'Ricorso accolto. ' . appeal_outcome_label((string)$outcome) . '.'
            : 'Ricorso respinto. L\'utente riceve la tua risposta.',
    ];
}

function appeal_outcome_label(string $outcome): string
{
    return match ($outcome) {
        'warn_revoked' => 'Warn revocato',
        'unbanned' => 'Ban tolto',
        'already_inactive' => 'Il provvedimento non era più attivo',
        default => '—',
    };
}

function appeal_user_email(mysqli $mysqli, int $userId): string
{
    $stmt = $mysqli->prepare('SELECT email FROM utenti WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return '';
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $email = (string)($stmt->get_result()->fetch_row()[0] ?? '');
    $stmt->close();
    return trim($email);
}

/** Posta, email e messaggio di Poppy con la decisione. */
function appeal_notify_decision(mysqli $mysqli, array $detail, bool $accepted, ?string $outcome, string $reply): void
{
    $appeal = $detail['appeal'];
    $snap = $detail['snapshot'];
    $userId = (int)$appeal['user_id'];
    $username = (string)$appeal['username'];
    $isBan = $appeal['action_type'] === 'ban';
    $site = defined('SITE_NAME') ? (string)SITE_NAME : 'Cripsum™';
    $url = rtrim(defined('SITE_URL') ? (string)SITE_URL : 'https://cripsum.com', '/');
    $reason = trim((string)($snap['reason'] ?? ''));
    $when = !empty($snap['created_at']) ? strtotime((string)$snap['created_at']) : null;

    $whatIt = $isBan ? 'la sospensione del tuo account' : 'l\'avviso (warn)' . ($when ? ' del ' . date('d/m/Y', $when) : '');
    $whatEn = $isBan ? 'the suspension of your account' : 'the warning' . ($when ? ' of ' . date('M j, Y', $when) : '');

    if ($accepted) {
        [$resultIt, $resultEn] = match ($outcome) {
            'warn_revoked' => ['L\'avviso è stato revocato e non conta più nello stato del tuo account.', 'The warning has been revoked and no longer counts towards your account standing.'],
            'unbanned' => ['La sospensione è stata tolta: puoi accedere di nuovo.', 'The suspension has been lifted: you can sign in again.'],
            default => ['Il provvedimento nel frattempo era già scaduto o era stato tolto.', 'In the meantime the action had already expired or been removed.'],
        };
        $titleIt = 'Ricorso accolto';
        $titleEn = 'Appeal accepted';
        $leadIt = "Lo staff ha accolto il tuo ricorso contro {$whatIt}. {$resultIt}";
        $leadEn = "The staff accepted your appeal against {$whatEn}. {$resultEn}";
    } else {
        $titleIt = 'Ricorso respinto';
        $titleEn = 'Appeal rejected';
        $leadIt = "Lo staff ha esaminato il tuo ricorso contro {$whatIt} e l'ha respinto: il provvedimento resta valido. Era l'unico ricorso possibile per questo provvedimento.";
        $leadEn = "The staff reviewed your appeal against {$whatEn} and rejected it: the action stands. It was the only appeal available for this action.";
    }

    $quote = static fn(string $text): string => str_replace(['*', '[', ']', '`'], '', $text);
    $bodyIt = $leadIt . ($reason !== '' ? "\n\n- **Motivo del provvedimento:** " . $quote($reason) : '') . ($reply !== '' ? "\n\n**Risposta dello staff:** " . $quote($reply) : '');
    $bodyEn = $leadEn . ($reason !== '' ? "\n\n- **Reason for the action:** " . $quote($reason) : '') . ($reply !== '' ? "\n\n**Staff reply:** " . $quote($reply) : '');

    if (function_exists('sendSecurityInboxMessage')) {
        try {
            sendSecurityInboxMessage($mysqli, $userId, $titleIt, $titleEn, $bodyIt, $bodyEn, 'moderation');
        } catch (Throwable $e) {
            error_log('[appeals] inbox: ' . $e->getMessage());
        }
    }

    // Chi resta bannato non legge la posta del sito: per lui contano email,
    // pagina del ban e Discord.
    $stillBanned = $isBan && !($accepted && $outcome === 'unbanned');
    $ctaIt = $stillBanned
        ? ['label' => 'Vedi la pagina della sospensione', 'url' => $url . '/it/accedi']
        : ($isBan ? ['label' => 'Accedi a ' . $site, 'url' => $url . '/it/accedi'] : ['label' => 'Stato dell\'account', 'url' => $url . '/it/impostazioni#stato-account']);
    $ctaEn = $stillBanned
        ? ['label' => 'See the suspension page', 'url' => $url . '/en/accedi']
        : ($isBan ? ['label' => 'Sign in to ' . $site, 'url' => $url . '/en/accedi'] : ['label' => 'Account standing', 'url' => $url . '/en/impostazioni#stato-account']);

    $email = appeal_user_email($mysqli, $userId);
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $rowsIt = [['Provvedimento', $isBan ? 'Sospensione dell\'account' : 'Avviso (warn)']];
        $rowsEn = [['Action', $isBan ? 'Account suspension' : 'Warning']];
        if ($reason !== '') {
            $rowsIt[] = ['Motivo', $reason];
            $rowsEn[] = ['Reason', $reason];
        }
        $rowsIt[] = ['Esito', $accepted ? 'Accolto' : 'Respinto'];
        $rowsEn[] = ['Outcome', $accepted ? 'Accepted' : 'Rejected'];

        cripsum_send_email($email, "{$titleIt} / {$titleEn} - {$site}", [
            'category' => $accepted ? 'unban' : ($isBan ? 'ban' : 'warn'),
            'lang' => 'it',
            'preheader' => $leadIt,
            'primary' => array_filter([
                'title' => $titleIt,
                'intro' => "Ciao **{$username}**, {$leadIt}",
                'rows' => $rowsIt,
                'callout' => $reply !== '' ? ['type' => $accepted ? 'success' : 'info', 'text' => 'Risposta dello staff: ' . $reply] : null,
                'cta' => $ctaIt,
            ]),
            'secondary' => array_filter([
                'title' => $titleEn,
                'intro' => "Hi **{$username}**, {$leadEn}",
                'rows' => $rowsEn,
                'callout' => $reply !== '' ? ['type' => $accepted ? 'success' : 'info', 'text' => 'Staff reply: ' . $reply] : null,
                'cta' => $ctaEn,
            ]),
        ], 'tos@cripsum.com');
    }

    if (!function_exists('cripsum_discord_dm')) {
        require_once __DIR__ . '/discord_dm.php';
    }
    try {
        cripsum_discord_dm($mysqli, $userId, [
            'kind' => 'appeal',
            'title' => $accepted ? 'Your appeal was accepted' : 'Your appeal was reviewed',
            'text' => $leadEn,
            'url' => $stillBanned || $isBan ? 'https://cripsum.com/en/accedi' : 'https://cripsum.com/en/impostazioni#stato-account',
        ]);
    } catch (Throwable $e) {
        error_log('[appeals] dm: ' . $e->getMessage());
    }
}

// ── Modulo per l'utente ─────────────────────────────────────────────────

/** Testi del modulo e degli stati, nelle due lingue. */
function appeal_copy(string $lang): array
{
    return $lang === 'en' ? [
        'open' => 'Request an appeal',
        'intro' => 'Explain why you think this action is wrong or too harsh. Include everything that can help the staff: you can send only one appeal for each action, and it cannot be withdrawn.',
        'label' => 'Your appeal',
        'placeholder' => 'What happened, and why should the staff review it?',
        'confirm' => 'I confirm that what I wrote is true.',
        'send' => 'Send appeal',
        'counter' => '%d–%d characters',
        'pending' => 'Appeal sent on %s: the staff is reviewing it.',
        'accepted' => 'Appeal accepted on %s.',
        'rejected' => 'Appeal rejected on %s. You have used the appeal for this action.',
        'reply' => 'Staff reply',
        'yours' => 'Your appeal',
        'window' => 'More than 6 months have passed: this action can no longer be appealed.',
    ] : [
        'open' => 'Richiedi ricorso',
        'intro' => 'Spiega perché pensi che questo provvedimento sia sbagliato o troppo severo. Scrivi tutto quello che può aiutare lo staff: per ogni provvedimento si può inviare un solo ricorso, e non si può ritirare.',
        'label' => 'Il tuo ricorso',
        'placeholder' => 'Cosa è successo, e perché lo staff dovrebbe rivederlo?',
        'confirm' => 'Confermo che quello che ho scritto è vero.',
        'send' => 'Invia ricorso',
        'counter' => 'da %d a %d caratteri',
        'pending' => 'Ricorso inviato il %s: lo staff lo sta esaminando.',
        'accepted' => 'Ricorso accolto il %s.',
        'rejected' => 'Ricorso respinto il %s. Hai usato il ricorso per questo provvedimento.',
        'reply' => 'Risposta dello staff',
        'yours' => 'Il tuo ricorso',
        'window' => 'Sono passati più di 6 mesi: per questo provvedimento non si può più fare ricorso.',
    ];
}

/**
 * Il riquadro del ricorso sotto un provvedimento: il modulo, oppure lo stato
 * del ricorso già inviato. $formAction è la pagina che riceve il POST
 * (impostazioni o banned), $draft il testo da rimettere dopo un errore.
 */
function appeal_box_html(array $target, ?array $appeal, string $lang, string $formAction, string $draft = '', bool $open = false): string
{
    $c = appeal_copy($lang);
    $h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $date = static fn(?string $d): string => $d ? date($lang === 'en' ? 'M j, Y' : 'd/m/Y', strtotime($d)) : '';

    if ($appeal) {
        $status = (string)$appeal['status'];
        $line = sprintf($c[$status] ?? $c['pending'], $date($status === 'pending' ? $appeal['created_at'] : ($appeal['decided_at'] ?? $appeal['created_at'])));
        $icon = ['pending' => 'fa-hourglass-half', 'accepted' => 'fa-circle-check', 'rejected' => 'fa-circle-xmark'][$status] ?? 'fa-hourglass-half';
        $html = '<div class="appeal-status appeal-status--' . $h($status) . '">'
            . '<p class="appeal-status__line"><i class="fa-solid ' . $icon . '" aria-hidden="true"></i> ' . $h($line) . '</p>';
        if (!empty($appeal['staff_reply'])) {
            $html .= '<div class="appeal-status__reply"><strong>' . $h($c['reply']) . '</strong><p>' . nl2br($h($appeal['staff_reply'])) . '</p></div>';
        }
        $html .= '<details class="appeal-status__mine"><summary>' . $h($c['yours']) . '</summary><p>' . nl2br($h($appeal['message'])) . '</p></details>';
        return $html . '</div>';
    }

    if (empty($target['within_window'])) {
        return '<p class="appeal-closed"><i class="fa-regular fa-clock" aria-hidden="true"></i> ' . $h($c['window']) . '</p>';
    }

    $id = 'appeal-' . substr(md5((string)$target['key']), 0, 8);
    $csrf = function_exists('csrf_field') ? csrf_field() : '';

    return '<details class="appeal-box"' . ($open ? ' open' : '') . '>'
        . '<summary class="appeal-box__toggle"><i class="fa-solid fa-scale-balanced" aria-hidden="true"></i> ' . $h($c['open']) . '</summary>'
        . '<form method="POST" action="' . $h($formAction) . '" class="appeal-form">'
        . $csrf
        . '<input type="hidden" name="action" value="submit_appeal">'
        . '<input type="hidden" name="appeal_target" value="' . $h($target['key']) . '">'
        . '<p class="appeal-form__intro">' . $h($c['intro']) . '</p>'
        . '<label class="appeal-form__label" for="' . $id . '">' . $h($c['label']) . '</label>'
        . '<textarea id="' . $id . '" name="appeal_message" rows="5" minlength="' . APPEAL_MIN_LENGTH . '" maxlength="' . APPEAL_MAX_LENGTH . '" required placeholder="' . $h($c['placeholder']) . '" aria-describedby="' . $id . '-hint">' . $h($draft) . '</textarea>'
        . '<small class="appeal-form__hint" id="' . $id . '-hint">' . $h(sprintf($c['counter'], APPEAL_MIN_LENGTH, APPEAL_MAX_LENGTH)) . '</small>'
        . '<label class="appeal-form__check"><input type="checkbox" name="appeal_confirm" value="1" required> <span>' . $h($c['confirm']) . '</span></label>'
        . '<button type="submit" class="appeal-form__send">' . $h($c['send']) . '</button>'
        . '</form></details>';
}

/**
 * Il POST del modulo, uguale per impostazioni e pagina del ban: chi è
 * l'utente lo decide la pagina (sessione o gettone).
 *
 * @return array{ok: bool, message: string, target: string, draft: string}
 */
function appeal_handle_post(mysqli $mysqli, int $userId, string $lang): array
{
    $target = substr((string)($_POST['appeal_target'] ?? ''), 0, 64);
    $draft = mb_substr((string)($_POST['appeal_message'] ?? ''), 0, APPEAL_MAX_LENGTH + 200, 'UTF-8');

    if (!function_exists('csrf_validate') || !csrf_validate($_POST['csrf_token'] ?? null)) {
        return ['ok' => false, 'message' => $lang === 'en' ? 'Session expired. Reload the page and try again.' : 'Sessione scaduta. Ricarica la pagina e riprova.', 'target' => $target, 'draft' => $draft];
    }

    $result = appeal_submit($mysqli, $userId, $target, $draft, !empty($_POST['appeal_confirm']), $lang);

    return ['ok' => $result['ok'], 'message' => $result['message'], 'target' => $target, 'draft' => $result['ok'] ? '' : $draft];
}
