<?php
require_once __DIR__ . '/bootstrap.php';

try {
    $q = mb_strtolower(trim((string)($_GET['q'] ?? '')), 'UTF-8');
    $source = (string)($_GET['source'] ?? 'all');
    $status = (string)($_GET['status'] ?? 'open');
    $page = max(1, (int)($_GET['page'] ?? 1));
    $limit = min(80, max(10, (int)($_GET['limit'] ?? 30)));

    $reports = [];

    if (($source === 'all' || $source === 'content') && admin_table_exists($mysqli, 'content_reports')) {
        $sql = "
            SELECT
                cr.id,
                'content' AS report_source,
                cr.content_type,
                cr.post_id,
                cr.user_id AS reporter_id,
                cr.reason,
                cr.status,
                cr.created_at,
                cr.reviewed_at,
                cr.reviewed_by,
                ru.username AS reporter_username,
                COALESCE(sp.titolo, rp.titolo, CONCAT('Post #', cr.post_id)) AS target_title,
                COALESCE(su.username, ru2.username) AS target_username,
                COALESCE(su.id, ru2.id, 0) AS target_user_id
            FROM content_reports cr
            LEFT JOIN utenti ru ON ru.id = cr.user_id
            LEFT JOIN shitposts sp ON cr.content_type = 'shitpost' AND sp.id = cr.post_id
            LEFT JOIN utenti su ON su.id = sp.id_utente
            LEFT JOIN toprimasti rp ON cr.content_type = 'rimasto' AND rp.id = cr.post_id
            LEFT JOIN utenti ru2 ON ru2.id = rp.id_utente
            ORDER BY cr.created_at DESC
            LIMIT 500
        ";
        $result = $mysqli->query($sql);
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $row['report_source_label'] = $row['content_type'] === 'rimasto' ? 'Top Rimasti' : 'Shitpost';
                $row['target_url'] = $row['content_type'] === 'rimasto'
                    ? '/it/rimasti?post=' . (int)$row['post_id']
                    : '/it/shitpost?post=' . (int)$row['post_id'];
                $reports[] = $row;
            }
        }
    }

    if (($source === 'all' || $source === 'chat') && admin_table_exists($mysqli, 'chat_reports')) {
        $hasDeletedAt = admin_column_exists($mysqli, 'messages', 'deleted_at');
        $deletedSelect = $hasDeletedAt ? 'm.deleted_at' : 'NULL AS deleted_at';
        // Una foto senza testo si riconosce dal nome dei suoi file.
        $filesSelect = admin_table_exists($mysqli, 'global_message_attachments')
            ? "(SELECT GROUP_CONCAT(a.file_name ORDER BY a.sort_order SEPARATOR ', ') FROM global_message_attachments a WHERE a.message_id = m.id)"
            : 'NULL';
        // Chi scrive da Discord senza account collegato.
        $guests = admin_table_exists($mysqli, 'discord_chat_guests') && admin_column_exists($mysqli, 'messages', 'discord_guest_id');
        $guestName = $guests ? "COALESCE(tu.username, CONCAT(dg.display_name, ' (Discord)'))" : 'tu.username';
        $guestJoin = $guests ? 'LEFT JOIN discord_chat_guests dg ON dg.id = m.discord_guest_id' : '';

        $sql = "
            SELECT
                cr.id,
                'chat' AS report_source,
                'chat' AS content_type,
                cr.message_id AS post_id,
                cr.reporter_id,
                cr.reason,
                cr.status,
                cr.created_at,
                NULL AS reviewed_at,
                NULL AS reviewed_by,
                ru.username AS reporter_username,
                LEFT(COALESCE(NULLIF(m.message, ''), $filesSelect, CONCAT('Messaggio #', cr.message_id)), 120) AS target_title,
                $guestName AS target_username,
                COALESCE(m.user_id, 0) AS target_user_id,
                $deletedSelect
            FROM chat_reports cr
            LEFT JOIN utenti ru ON ru.id = cr.reporter_id
            LEFT JOIN messages m ON m.id = cr.message_id
            LEFT JOIN utenti tu ON tu.id = m.user_id
            $guestJoin
            ORDER BY cr.created_at DESC
            LIMIT 500
        ";
        $result = $mysqli->query($sql);
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $row['report_source_label'] = 'Chat';
                $row['target_url'] = '/it/global-chat?message=' . (int)$row['post_id'];
                $reports[] = $row;
            }
        }
    }

    if (($source === 'all' || $source === 'profile') && admin_table_exists($mysqli, 'profile_reports')) {
        $sql = "
            SELECT
                pr.id,
                'profile' AS report_source,
                'profile' AS content_type,
                pr.reported_user_id AS post_id,
                pr.reporter_user_id AS reporter_id,
                CONCAT(pr.reason, COALESCE(CONCAT(' - ', pr.detail), '')) AS reason,
                pr.status,
                pr.created_at,
                pr.reviewed_at,
                pr.reviewed_by,
                ru.username AS reporter_username,
                CONCAT('Profilo di ', tu.username) AS target_title,
                tu.username AS target_username,
                pr.reported_user_id AS target_user_id
            FROM profile_reports pr
            LEFT JOIN utenti ru ON ru.id = pr.reporter_user_id
            LEFT JOIN utenti tu ON tu.id = pr.reported_user_id
            ORDER BY pr.created_at DESC
            LIMIT 500
        ";
        $result = $mysqli->query($sql);
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $row['report_source_label'] = 'Profilo';
                $row['target_url'] = '/u/' . rawurlencode(strtolower($row['target_username'] ?? ''));
                $reports[] = $row;
            }
        }
    }

    if (($source === 'all' || $source === 'anticheat') && admin_table_exists($mysqli, 'anticheat_reports')) {
        $sql = "
            SELECT
                ar.id,
                'anticheat' AS report_source,
                ar.source AS content_type,
                ar.user_id AS post_id,
                0 AS reporter_id,
                ar.reasons AS reason,
                ar.severity,
                ar.score,
                ar.strikes,
                ar.details,
                ar.ip_address,
                ar.user_agent,
                ar.status,
                ar.created_at,
                ar.reviewed_at,
                ar.reviewed_by,
                'Sistema Anti-Cheat' AS reporter_username,
                CONCAT('Anti-Cheat Lootbox · ', COALESCE(tu.username, CONCAT('Utente #', ar.user_id))) AS target_title,
                tu.username AS target_username,
                ar.user_id AS target_user_id,
                tu.isBannato AS target_banned,
                tu.ruolo AS target_role
            FROM anticheat_reports ar
            LEFT JOIN utenti tu ON tu.id = ar.user_id
            ORDER BY ar.created_at DESC
            LIMIT 500
        ";
        $result = $mysqli->query($sql);
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $row['report_source_label'] = 'Anti-Cheat';
                $row['score'] = (int)($row['score'] ?? 0);
                $row['strikes'] = (int)($row['strikes'] ?? 1);
                $row['details_parsed'] = !empty($row['details']) ? json_decode((string)$row['details'], true) : null;
                $row['target_url'] = !empty($row['target_username'])
                    ? '/u/' . rawurlencode(strtolower((string)$row['target_username']))
                    : '';
                $reports[] = $row;
            }
        }
    }

    $reports = array_values(array_filter($reports, function ($row) use ($q, $status) {
        if ($status !== 'all' && ($row['status'] ?? '') !== $status) return false;
        if ($q === '') return true;

        $haystack = mb_strtolower(implode(' ', [
            $row['reason'] ?? '',
            $row['reporter_username'] ?? '',
            $row['target_username'] ?? '',
            $row['target_title'] ?? '',
            $row['report_source_label'] ?? '',
            $row['ip_address'] ?? '',
            $row['user_agent'] ?? '',
            $row['severity'] ?? '',
        ]), 'UTF-8');

        return str_contains($haystack, $q);
    }));

    usort($reports, fn($a, $b) => strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? '')));

    $total = count($reports);
    $offset = ($page - 1) * $limit;
    $reports = array_slice($reports, $offset, $limit);

    admin_ok([
        'reports' => $reports,
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'pages' => max(1, (int)ceil($total / $limit)),
        ],
    ]);
} catch (Throwable $e) {
    admin_fail('Errore caricamento segnalazioni. Dettaglio: ' . $e->getMessage(), 500);
}
