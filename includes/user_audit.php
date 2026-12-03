<?php

declare(strict_types=1);

/**
 * Cripsum™ — Audit centralizzato utenti:
 *  1) `user_currency_log` (accrediti e spese di Godos, Godo Shards, Frammenti)
 *  2) `user_activity_log` (modifiche profilo/account, sicurezza, moderazione)
 *
 * Tutte le funzioni sono fail-safe (catturano ogni eccezione) per non
 * interrompere mai pull, acquisti, missioni o login.
 */

function cripsum_audit_ensure_tables(mysqli $mysqli): array
{
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }

    $currOk = false;
    $actOk = false;

    try {
        if (function_exists('auth_table_exists') && auth_table_exists($mysqli, 'user_currency_log')) {
            $currOk = true;
        } else {
            $currOk = (bool)$mysqli->query("
                CREATE TABLE IF NOT EXISTS `user_currency_log` (
                  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                  `user_id` int(11) NOT NULL,
                  `currency` enum('godos','shards','frammenti') NOT NULL DEFAULT 'godos',
                  `delta` bigint(20) NOT NULL,
                  `balance_before` bigint(20) DEFAULT NULL,
                  `balance_after` bigint(20) DEFAULT NULL,
                  `source` varchar(40) NOT NULL,
                  `source_ref` varchar(100) DEFAULT NULL,
                  `note` varchar(255) DEFAULT NULL,
                  `actor_user_id` int(11) DEFAULT NULL,
                  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
                  PRIMARY KEY (`id`),
                  KEY `idx_curr_user_created` (`user_id`, `created_at`),
                  KEY `idx_curr_user_currency` (`user_id`, `currency`, `created_at`),
                  KEY `idx_curr_user_source` (`user_id`, `source`, `created_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        }
    } catch (Throwable $e) {
        error_log('[user_audit] ensure currency table: ' . $e->getMessage());
    }

    try {
        if (function_exists('auth_table_exists') && auth_table_exists($mysqli, 'user_activity_log')) {
            $actOk = true;
        } else {
            $actOk = (bool)$mysqli->query("
                CREATE TABLE IF NOT EXISTS `user_activity_log` (
                  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                  `user_id` int(11) NOT NULL,
                  `event_type` varchar(48) NOT NULL,
                  `summary` varchar(255) NOT NULL,
                  `details` text DEFAULT NULL,
                  `ip_address` varchar(45) DEFAULT NULL,
                  `user_agent` varchar(255) DEFAULT NULL,
                  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
                  PRIMARY KEY (`id`),
                  KEY `idx_uact_user_created` (`user_id`, `created_at`),
                  KEY `idx_uact_user_event` (`user_id`, `event_type`, `created_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        }
    } catch (Throwable $e) {
        error_log('[user_audit] ensure activity table: ' . $e->getMessage());
    }

    return $ready = ['currency' => $currOk, 'activity' => $actOk];
}

/** Normalizza la chiave valuta (soldi -> godos, godoshards_balance -> shards). */
function cripsum_audit_normalize_currency(string $currency): string
{
    $c = strtolower(trim($currency));
    return match ($c) {
        'soldi', 'godos', 'points', 'punti' => 'godos',
        'godoshards_balance', 'godoshards', 'shards' => 'shards',
        'frammenti', 'fragments' => 'frammenti',
        default => 'godos',
    };
}

/** Etichette leggibili delle sorgenti valuta per il pannello admin. */
function cripsum_currency_source_labels(): array
{
    return [
        'mission_claim'    => ['label' => 'Missione',          'icon' => 'fa-solid fa-bullseye',          'color' => '#38bdf8'],
        'achievement'      => ['label' => 'Achievement',       'icon' => 'fa-solid fa-trophy',            'color' => '#fbbf24'],
        'redeem_code'      => ['label' => 'Codice riscattato', 'icon' => 'fa-solid fa-ticket',            'color' => '#a855f7'],
        'premium_daily'    => ['label' => 'Daily Premium',     'icon' => 'fa-solid fa-gem',               'color' => '#f59e0b'],
        'bot_daily'        => ['label' => 'Daily Discord',     'icon' => 'fa-brands fa-discord',          'color' => '#5865f2'],
        'bot_activity'     => ['label' => 'Attività Discord',  'icon' => 'fa-brands fa-discord',          'color' => '#818cf8'],
        'shop_purchase'    => ['label' => 'Acquisto Shop',     'icon' => 'fa-solid fa-cart-shopping',     'color' => '#22c55e'],
        'premium_bonus'    => ['label' => 'Bonus Premium',     'icon' => 'fa-solid fa-crown',             'color' => '#f59e0b'],
        'shop_godos_item'  => ['label' => 'Negozio Godos',     'icon' => 'fa-solid fa-bag-shopping',      'color' => '#f97316'],
        'shop_cosmetic'    => ['label' => 'Shop Godos',        'icon' => 'fa-solid fa-wand-magic-sparkles', 'color' => '#f5f5f7'],
        'shop_cosmetic_set' => ['label' => 'Set Shop Godos',   'icon' => 'fa-solid fa-layer-group',       'color' => '#f5f5f7'],
        'shop_cosmetic_refund' => ['label' => 'Rimborso Shop Godos', 'icon' => 'fa-solid fa-rotate-left', 'color' => '#94a3b8'],
        'currency_convert' => ['label' => 'Conversione',       'icon' => 'fa-solid fa-arrows-rotate',     'color' => '#06b6d4'],
        'gacha_pull'       => ['label' => 'Pull 1×',           'icon' => 'fa-solid fa-dice',              'color' => '#ec4899'],
        'gacha_multi'      => ['label' => 'Pull 10×',          'icon' => 'fa-solid fa-boxes-stacked',     'color' => '#d946ef'],
        'gacha_event_cashback' => ['label' => 'Cashback evento', 'icon' => 'fa-solid fa-rotate-left',     'color' => '#ff3b30'],
        'gacha_event_bonus' => ['label' => 'Frammenti evento', 'icon' => 'fa-solid fa-puzzle-piece',      'color' => '#b26bff'],
        'gacha_collection' => ['label' => 'Premio Collezione', 'icon' => 'fa-solid fa-layer-group',       'color' => '#14b8a6'],
        'duel_season'      => ['label' => 'Premio Duelli',     'icon' => 'fa-solid fa-swords',            'color' => '#ef4444'],
        'inbox_reward'     => ['label' => 'Premio Posta',      'icon' => 'fa-solid fa-gift',              'color' => '#c084fc'],
        'admin_adjust'     => ['label' => 'Modifica Admin',    'icon' => 'fa-solid fa-user-shield',       'color' => '#94a3b8'],
    ];
}

/**
 * Registra un movimento di valuta (positivo = accredito, negativo = spesa).
 * Se $balanceAfter e' null, legge il saldo attuale per completezza.
 */
function cripsum_log_currency(
    mysqli $mysqli,
    int $userId,
    string $currency,
    int $delta,
    string $source,
    ?string $sourceRef = null,
    ?string $note = null,
    ?int $balanceBefore = null,
    ?int $balanceAfter = null,
    ?int $actorUserId = null
): void {
    if ($userId <= 0 || $delta === 0) {
        return;
    }

    try {
        if (!cripsum_audit_ensure_tables($mysqli)['currency']) {
            return;
        }

        $curr = cripsum_audit_normalize_currency($currency);
        $source = substr(preg_replace('/[^a-z0-9_]/i', '_', strtolower(trim($source))) ?: 'other', 0, 40);
        $ref = $sourceRef !== null && $sourceRef !== '' ? mb_substr(trim($sourceRef), 0, 100, 'UTF-8') : null;
        $cleanNote = $note !== null && $note !== '' ? mb_substr(trim($note), 0, 250, 'UTF-8') : null;

        if ($balanceAfter === null) {
            $col = match ($curr) {
                'shards' => 'godoshards_balance',
                'frammenti' => 'frammenti',
                default => 'soldi',
            };
            if (!function_exists('auth_column_exists') || auth_column_exists($mysqli, 'utenti', $col)) {
                $q = $mysqli->prepare("SELECT COALESCE(`$col`, 0) AS bal FROM utenti WHERE id = ? LIMIT 1");
                if ($q) {
                    $q->bind_param('i', $userId);
                    if ($q->execute()) {
                        $r = $q->get_result()->fetch_assoc();
                        if ($r) {
                            $balanceAfter = (int)$r['bal'];
                            if ($balanceBefore === null) {
                                $balanceBefore = $balanceAfter - $delta;
                            }
                        }
                    }
                    $q->close();
                }
            }
        } elseif ($balanceBefore === null) {
            $balanceBefore = $balanceAfter - $delta;
        }

        $stmt = $mysqli->prepare("
            INSERT INTO user_currency_log
                (user_id, currency, delta, balance_before, balance_after, source, source_ref, note, actor_user_id, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('isiiisssi', $userId, $curr, $delta, $balanceBefore, $balanceAfter, $source, $ref, $cleanNote, $actorUserId);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('[user_audit] log_currency: ' . $e->getMessage());
    }
}

/**
 * Registra un evento o una modifica sull'account utente (username, email,
 * password, 2FA, Discord, cancellazione, moderazione, sicurezza).
 */
function cripsum_log_activity(
    mysqli $mysqli,
    int $userId,
    string $eventType,
    string $summary,
    array $details = [],
    ?string $ip = null
): void {
    if ($userId <= 0) {
        return;
    }

    try {
        if (!cripsum_audit_ensure_tables($mysqli)['activity']) {
            return;
        }

        $eventType = substr(preg_replace('/[^a-z0-9_]/i', '_', strtolower(trim($eventType))) ?: 'event', 0, 48);
        $summary = mb_substr(trim($summary), 0, 250, 'UTF-8');
        $detailsJson = $details ? (string)json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        $clientIp = $ip ?? (function_exists('auth_client_ip') ? auth_client_ip() : substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45));
        $uaRaw = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        $ua = $uaRaw !== '' ? (function_exists('mb_substr') ? mb_substr($uaRaw, 0, 250, 'UTF-8') : substr($uaRaw, 0, 250)) : null;

        $stmt = $mysqli->prepare("
            INSERT INTO user_activity_log (user_id, event_type, summary, details, ip_address, user_agent, created_at)
            VALUES (?, ?, ?, ?, ?, ?, NOW())
        ");
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('isssss', $userId, $eventType, $summary, $detailsJson, $clientIp, $ua);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('[user_audit] log_activity: ' . $e->getMessage());
    }
}
