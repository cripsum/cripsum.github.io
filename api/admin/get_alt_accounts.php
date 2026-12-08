<?php
require_once __DIR__ . '/bootstrap.php';

/*
 * Rilevatore passivo globale di possibili alt / multi-account.
 * Aggrega gli IP condivisi da 2+ account negli ultimi N giorni incrociando
 * user_sessions e login_attempts (accessi riusciti). Nessuna tabella extra.
 */

$fetchAll = static function (mysqli $mysqli, string $sql, string $types = '', array $params = []): array {
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) return [];
    if ($types !== '') $stmt->bind_param($types, ...$params);
    if (!$stmt->execute()) {
        $stmt->close();
        return [];
    }
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
};

try {
    $days = (int)($_GET['days'] ?? 60);
    if ($days < 1) $days = 60;
    if ($days > 365) $days = 365;

    $source = strtolower(trim((string)($_GET['source'] ?? 'all')));
    if (!in_array($source, ['all', 'sessions', 'logins'], true)) {
        $source = 'all';
    }

    $onlyBanned = !empty($_GET['only_banned']) && $_GET['only_banned'] !== '0';
    $q = trim((string)($_GET['q'] ?? ''));

    $hasSessions = admin_table_exists($mysqli, 'user_sessions');
    $hasLogins = admin_table_exists($mysqli, 'login_attempts');

    $useSessions = $hasSessions && $source !== 'logins';
    $useLogins = $hasLogins && $source !== 'sessions';

    if (!$useSessions && !$useLogins) {
        admin_ok([
            'available' => false,
            'window_days' => $days,
            'stats' => [
                'clusters_total' => 0,
                'unique_accounts' => 0,
                'ban_evasion_clusters' => 0,
            ],
            'clusters' => [],
        ]);
    }

    $cutoff = date('Y-m-d H:i:s', time() - ($days * 86400));

    $unionParts = [];
    $unionTypes = '';
    $unionParams = [];

    if ($useSessions) {
        $unionParts[] = "SELECT ip_address, user_id, COALESCE(last_seen_at, created_at) AS seen_at
            FROM user_sessions
            WHERE user_id IS NOT NULL
              AND ip_address IS NOT NULL AND ip_address <> ''
              AND ip_address NOT IN ('127.0.0.1', '::1', '0.0.0.0', 'unknown')
              AND COALESCE(last_seen_at, created_at) >= ?";
        $unionTypes .= 's';
        $unionParams[] = $cutoff;
    }

    if ($useLogins) {
        $unionParts[] = "SELECT ip_address, user_id, created_at AS seen_at
            FROM login_attempts
            WHERE success = 1 AND user_id IS NOT NULL
              AND ip_address IS NOT NULL AND ip_address <> ''
              AND ip_address NOT IN ('127.0.0.1', '::1', '0.0.0.0', 'unknown')
              AND created_at >= ?";
        $unionTypes .= 's';
        $unionParams[] = $cutoff;
    }

    $sharedSql = "SELECT ip_address, COUNT(DISTINCT user_id) AS account_count, MAX(seen_at) AS last_seen_at
        FROM (" . implode(' UNION ALL ', $unionParts) . ") AS combined
        GROUP BY ip_address
        HAVING COUNT(DISTINCT user_id) >= 2
        ORDER BY account_count DESC, last_seen_at DESC
        LIMIT 150";

    $ipRows = $fetchAll($mysqli, $sharedSql, $unionTypes, $unionParams);

    if (!$ipRows) {
        admin_ok([
            'available' => true,
            'window_days' => $days,
            'stats' => [
                'clusters_total' => 0,
                'unique_accounts' => 0,
                'ban_evasion_clusters' => 0,
            ],
            'clusters' => [],
        ]);
    }

    $ips = array_values(array_unique(array_filter(array_map(static fn ($r) => (string)($r['ip_address'] ?? ''), $ipRows))));
    $ph = implode(',', array_fill(0, count($ips), '?'));
    $ipTypes = str_repeat('s', count($ips));

    $detailMap = []; // ip => [user_id => accountEntry]

    $mergeRows = static function (array $rows, string $srcKey) use (&$detailMap): void {
        foreach ($rows as $row) {
            $ip = (string)($row['ip_address'] ?? '');
            $uid = (int)($row['user_id'] ?? 0);
            if ($ip === '' || $uid <= 0) continue;

            if (!isset($detailMap[$ip][$uid])) {
                $detailMap[$ip][$uid] = [
                    'id' => $uid,
                    'username' => (string)$row['username'],
                    'email' => (string)($row['email'] ?? ''),
                    'ruolo' => (string)($row['ruolo'] ?? 'utente'),
                    'isBannato' => (int)($row['isBannato'] ?? 0),
                    'banned_until' => $row['banned_until'] ?? null,
                    'data_creazione' => $row['data_creazione'] ?? null,
                    'ultimo_accesso' => $row['ultimo_accesso'] ?? null,
                    'avatar_url' => admin_avatar_url($uid),
                    'sources' => [],
                    'last_seen_at' => (string)($row['last_seen'] ?? ''),
                    'hits' => 0,
                ];
            }
            if (!in_array($srcKey, $detailMap[$ip][$uid]['sources'], true)) {
                $detailMap[$ip][$uid]['sources'][] = $srcKey;
            }
            $detailMap[$ip][$uid]['hits'] += (int)($row['hits'] ?? 0);
            $ts = (string)($row['last_seen'] ?? '');
            if ($ts !== '' && ($detailMap[$ip][$uid]['last_seen_at'] === '' || $ts > $detailMap[$ip][$uid]['last_seen_at'])) {
                $detailMap[$ip][$uid]['last_seen_at'] = $ts;
            }
        }
    };

    if ($useSessions) {
        $rows = $fetchAll(
            $mysqli,
            "SELECT s.ip_address, s.user_id,
                    MAX(COALESCE(s.last_seen_at, s.created_at)) AS last_seen,
                    COUNT(*) AS hits,
                    MAX(u.username) AS username,
                    MAX(u.email) AS email,
                    MAX(u.ruolo) AS ruolo,
                    MAX(u.isBannato) AS isBannato,
                    MAX(u.banned_until) AS banned_until,
                    MAX(u.data_creazione) AS data_creazione,
                    MAX(u.ultimo_accesso) AS ultimo_accesso
             FROM user_sessions s
             INNER JOIN utenti u ON u.id = s.user_id
             WHERE s.ip_address IN ($ph)
               AND COALESCE(s.last_seen_at, s.created_at) >= ?
             GROUP BY s.ip_address, s.user_id",
            $ipTypes . 's',
            array_merge($ips, [$cutoff])
        );
        $mergeRows($rows, 'session');
    }

    if ($useLogins) {
        $rows = $fetchAll(
            $mysqli,
            "SELECT l.ip_address, l.user_id,
                    MAX(l.created_at) AS last_seen,
                    COUNT(*) AS hits,
                    MAX(u.username) AS username,
                    MAX(u.email) AS email,
                    MAX(u.ruolo) AS ruolo,
                    MAX(u.isBannato) AS isBannato,
                    MAX(u.banned_until) AS banned_until,
                    MAX(u.data_creazione) AS data_creazione,
                    MAX(u.ultimo_accesso) AS ultimo_accesso
             FROM login_attempts l
             INNER JOIN utenti u ON u.id = l.user_id
             WHERE l.success = 1
               AND l.ip_address IN ($ph)
               AND l.created_at >= ?
             GROUP BY l.ip_address, l.user_id",
            $ipTypes . 's',
            array_merge($ips, [$cutoff])
        );
        $mergeRows($rows, 'login');
    }

    $qLower = strtolower($q);
    $qId = (preg_match('/^#?(\d+)$/', $q, $m)) ? (int)$m[1] : 0;

    $clusters = [];
    $allAccountIds = [];
    $banEvasionTotal = 0;

    foreach ($detailMap as $ip => $accountsMap) {
        if (count($accountsMap) < 2) continue;

        $accounts = array_values($accountsMap);
        usort($accounts, static function (array $a, array $b): int {
            if ((int)$b['isBannato'] !== (int)$a['isBannato']) {
                return (int)$b['isBannato'] <=> (int)$a['isBannato'];
            }
            return strcmp((string)$b['last_seen_at'], (string)$a['last_seen_at']);
        });

        $bannedCount = 0;
        $sources = [];
        $lastSeenAt = '';

        foreach ($accounts as $acc) {
            if ((int)$acc['isBannato'] === 1) $bannedCount++;
            foreach ($acc['sources'] as $src) {
                if (!in_array($src, $sources, true)) $sources[] = $src;
            }
            if ((string)$acc['last_seen_at'] > $lastSeenAt) {
                $lastSeenAt = (string)$acc['last_seen_at'];
            }
        }

        $hasBanEvasion = ($bannedCount > 0 && $bannedCount < count($accounts));

        if ($onlyBanned && $bannedCount === 0) {
            continue;
        }

        if ($qLower !== '') {
            $matched = (stripos($ip, $qLower) !== false);
            if (!$matched) {
                foreach ($accounts as $acc) {
                    if (
                        ($qId > 0 && (int)$acc['id'] === $qId)
                        || stripos((string)$acc['username'], $qLower) !== false
                        || stripos((string)$acc['email'], $qLower) !== false
                    ) {
                        $matched = true;
                        break;
                    }
                }
            }
            if (!$matched) continue;
        }

        foreach ($accounts as $acc) {
            $allAccountIds[(int)$acc['id']] = true;
        }
        if ($hasBanEvasion) $banEvasionTotal++;

        $clusters[] = [
            'ip_address' => $ip,
            'account_count' => count($accounts),
            'banned_count' => $bannedCount,
            'ban_evasion' => $hasBanEvasion,
            'sources' => $sources,
            'last_seen_at' => $lastSeenAt,
            'accounts' => $accounts,
        ];
    }

    usort($clusters, static function (array $a, array $b): int {
        if ($a['ban_evasion'] !== $b['ban_evasion']) {
            return $b['ban_evasion'] <=> $a['ban_evasion'];
        }
        if ($a['banned_count'] !== $b['banned_count']) {
            return $b['banned_count'] <=> $a['banned_count'];
        }
        if ($a['account_count'] !== $b['account_count']) {
            return $b['account_count'] <=> $a['account_count'];
        }
        return strcmp((string)$b['last_seen_at'], (string)$a['last_seen_at']);
    });

    admin_ok([
        'available' => true,
        'window_days' => $days,
        'stats' => [
            'clusters_total' => count($clusters),
            'unique_accounts' => count($allAccountIds),
            'ban_evasion_clusters' => $banEvasionTotal,
        ],
        'clusters' => $clusters,
    ]);
} catch (Throwable $e) {
    admin_fail('Errore durante il controllo degli alt account: ' . $e->getMessage(), 500);
}
