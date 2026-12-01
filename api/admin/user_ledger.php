<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../includes/user_audit.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        admin_fail('Metodo non consentito.', 405);
    }

    $userId = (int)($_GET['user_id'] ?? 0);
    if ($userId <= 0) {
        admin_fail('ID utente non valido.');
    }

    $type = strtolower(trim((string)($_GET['type'] ?? 'currency')));
    $page = max(1, (int)($_GET['page'] ?? 1));
    $limit = max(10, min(100, (int)($_GET['limit'] ?? 30)));
    $offset = ($page - 1) * $limit;

    $tables = cripsum_audit_ensure_tables($mysqli);

    if ($type === 'activity') {
        $items = [];
        $total = 0;

        if (!empty($tables['activity'])) {
            $eventType = trim((string)($_GET['event_type'] ?? ''));
            $where = 'user_id = ?';
            $types = 'i';
            $params = [$userId];

            if ($eventType !== '') {
                $where .= ' AND event_type = ?';
                $types .= 's';
                $params[] = $eventType;
            }

            $cStmt = $mysqli->prepare("SELECT COUNT(*) AS cnt FROM user_activity_log WHERE $where");
            if ($cStmt) {
                $cStmt->bind_param($types, ...$params);
                $cStmt->execute();
                $total = (int)($cStmt->get_result()->fetch_assoc()['cnt'] ?? 0);
                $cStmt->close();
            }

            $stmt = $mysqli->prepare("
                SELECT id, event_type, summary, details, ip_address, user_agent, created_at
                FROM user_activity_log
                WHERE $where
                ORDER BY id DESC
                LIMIT ? OFFSET ?
            ");
            if ($stmt) {
                $qTypes = $types . 'ii';
                $qParams = array_merge($params, [$limit, $offset]);
                $stmt->bind_param($qTypes, ...$qParams);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $decoded = null;
                    if (!empty($row['details'])) {
                        $tmp = json_decode((string)$row['details'], true);
                        if (is_array($tmp)) {
                            $decoded = $tmp;
                        }
                    }
                    $items[] = [
                        'id' => (int)$row['id'],
                        'event_type' => (string)$row['event_type'],
                        'summary' => (string)$row['summary'],
                        'details' => $decoded,
                        'ip_address' => $row['ip_address'],
                        'user_agent' => $row['user_agent'],
                        'created_at' => (string)$row['created_at'],
                    ];
                }
                $stmt->close();
            }
        }

        // Accessi recenti dalla tabella login_attempts (se presente)
        $logins = [];
        if (function_exists('auth_table_exists') && auth_table_exists($mysqli, 'login_attempts')) {
            $cols = [];
            $cr = $mysqli->query("SHOW COLUMNS FROM login_attempts");
            while ($cr && ($cRow = $cr->fetch_assoc())) {
                $cols[strtolower((string)$cRow['Field'])] = true;
            }
            if (isset($cols['user_id'])) {
                $sel = ['ip_address', 'created_at'];
                if (isset($cols['success'])) $sel[] = 'success';
                if (isset($cols['reason'])) $sel[] = 'reason';
                if (isset($cols['user_agent'])) $sel[] = 'user_agent';
                $lStmt = $mysqli->prepare('SELECT ' . implode(', ', $sel) . ' FROM login_attempts WHERE user_id = ? ORDER BY created_at DESC LIMIT 25');
                if ($lStmt) {
                    $lStmt->bind_param('i', $userId);
                    $lStmt->execute();
                    $lRes = $lStmt->get_result();
                    while ($lr = $lRes->fetch_assoc()) {
                        $ipAddr = (string)($lr['ip_address'] ?? '');
                        $locLabel = '';
                        if ($ipAddr !== '' && function_exists('auth_device_location_for_ip') && function_exists('auth_device_format_location')) {
                            $locData = auth_device_location_for_ip($mysqli, $ipAddr);
                            $locLabel = $locData ? auth_device_format_location($locData, 'it') : '';
                        }
                        $logins[] = [
                            'ip_address' => $ipAddr,
                            'location' => $locLabel,
                            'success' => isset($lr['success']) ? ((int)$lr['success'] === 1) : true,
                            'reason' => (string)($lr['reason'] ?? ''),
                            'user_agent' => (string)($lr['user_agent'] ?? ''),
                            'created_at' => (string)($lr['created_at'] ?? ''),
                        ];
                    }
                    $lStmt->close();
                }
            }
        }

        admin_ok([
            'type' => 'activity',
            'items' => $items,
            'logins' => $logins,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => max(1, (int)ceil($total / $limit)),
            ],
        ]);
    }

    // Default: currency ledger
    $sources = cripsum_currency_source_labels();
    $currency = strtolower(trim((string)($_GET['currency'] ?? '')));
    $direction = strtolower(trim((string)($_GET['direction'] ?? '')));
    $source = strtolower(trim((string)($_GET['source'] ?? '')));

    $items = [];
    $total = 0;
    $totals = ['total_in' => 0, 'total_out' => 0, 'net' => 0, 'count' => 0];

    if (!empty($tables['currency'])) {
        $where = 'l.user_id = ?';
        $types = 'i';
        $params = [$userId];

        if (in_array($currency, ['godos', 'shards', 'frammenti'], true)) {
            $where .= ' AND l.currency = ?';
            $types .= 's';
            $params[] = $currency;
        }
        if ($direction === 'in') {
            $where .= ' AND l.delta > 0';
        } elseif ($direction === 'out') {
            $where .= ' AND l.delta < 0';
        }
        if ($source !== '') {
            $where .= ' AND l.source = ?';
            $types .= 's';
            $params[] = $source;
        }

        $sumStmt = $mysqli->prepare("
            SELECT
                COUNT(*) AS cnt,
                COALESCE(SUM(CASE WHEN l.delta > 0 THEN l.delta ELSE 0 END), 0) AS total_in,
                COALESCE(SUM(CASE WHEN l.delta < 0 THEN ABS(l.delta) ELSE 0 END), 0) AS total_out,
                COALESCE(SUM(l.delta), 0) AS net
            FROM user_currency_log l
            WHERE $where
        ");
        if ($sumStmt) {
            $sumStmt->bind_param($types, ...$params);
            $sumStmt->execute();
            $sRow = $sumStmt->get_result()->fetch_assoc();
            if ($sRow) {
                $total = (int)$sRow['cnt'];
                $totals = [
                    'total_in' => (int)$sRow['total_in'],
                    'total_out' => (int)$sRow['total_out'],
                    'net' => (int)$sRow['net'],
                    'count' => $total,
                ];
            }
            $sumStmt->close();
        }

        $stmt = $mysqli->prepare("
            SELECT l.id, l.currency, l.delta, l.balance_before, l.balance_after,
                   l.source, l.source_ref, l.note, l.actor_user_id, l.created_at,
                   a.username AS actor_username
            FROM user_currency_log l
            LEFT JOIN utenti a ON a.id = l.actor_user_id
            WHERE $where
            ORDER BY l.id DESC
            LIMIT ? OFFSET ?
        ");
        if ($stmt) {
            $qTypes = $types . 'ii';
            $qParams = array_merge($params, [$limit, $offset]);
            $stmt->bind_param($qTypes, ...$qParams);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $srcKey = (string)$row['source'];
                $meta = $sources[$srcKey] ?? ['label' => $srcKey, 'icon' => 'fa-solid fa-coins', 'color' => '#94a3b8'];
                $items[] = [
                    'id' => (int)$row['id'],
                    'currency' => (string)$row['currency'],
                    'delta' => (int)$row['delta'],
                    'balance_before' => $row['balance_before'] !== null ? (int)$row['balance_before'] : null,
                    'balance_after' => $row['balance_after'] !== null ? (int)$row['balance_after'] : null,
                    'source' => $srcKey,
                    'source_label' => $meta['label'],
                    'source_icon' => $meta['icon'],
                    'source_color' => $meta['color'],
                    'source_ref' => $row['source_ref'],
                    'note' => $row['note'],
                    'actor_user_id' => $row['actor_user_id'] !== null ? (int)$row['actor_user_id'] : null,
                    'actor_username' => $row['actor_username'] ?: null,
                    'created_at' => (string)$row['created_at'],
                ];
            }
            $stmt->close();
        }
    }

    admin_ok([
        'type' => 'currency',
        'items' => $items,
        'totals' => $totals,
        'sources' => $sources,
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'pages' => max(1, (int)ceil($total / $limit)),
        ],
    ]);
} catch (Throwable $e) {
    admin_fail('Errore lettura registro utente: ' . $e->getMessage(), 500);
}
