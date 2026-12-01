<?php
require_once __DIR__ . '/bootstrap.php';

try {
    $stats = [
        'users' => admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM utenti"),
        'banned' => admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM utenti WHERE isBannato = 1"),
        'admins' => admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM utenti WHERE ruolo IN ('admin', 'owner')"),
        'characters' => admin_table_exists($mysqli, 'personaggi') ? admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM personaggi") : 0,
        'achievements' => admin_table_exists($mysqli, 'achievement') ? admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM achievement") : 0,
        'inventory_rows' => admin_table_exists($mysqli, 'utenti_personaggi') ? admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM utenti_personaggi") : 0,
        'unlocked_achievements' => admin_table_exists($mysqli, 'utenti_achievement') ? admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM utenti_achievement") : 0,
        'shitposts' => admin_table_exists($mysqli, 'shitposts') ? admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM shitposts") : 0,
        'shitposts_pending' => admin_table_exists($mysqli, 'shitposts') ? admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM shitposts WHERE approvato = 0") : 0,
        'toprimasti' => admin_table_exists($mysqli, 'toprimasti') ? admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM toprimasti") : 0,
        'toprimasti_pending' => admin_table_exists($mysqli, 'toprimasti') ? admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM toprimasti WHERE approvato = 0") : 0,
        'content_reports_open' => admin_table_exists($mysqli, 'content_reports') ? admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM content_reports WHERE status = 'open'") : 0,
        'content_reports_total' => admin_table_exists($mysqli, 'content_reports') ? admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM content_reports") : 0,
        'chat_reports_open' => admin_table_exists($mysqli, 'chat_reports') ? admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM chat_reports WHERE status = 'open'") : 0,
        'chat_reports_total' => admin_table_exists($mysqli, 'chat_reports') ? admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM chat_reports") : 0,
        'anticheat_reports_open' => admin_table_exists($mysqli, 'anticheat_reports') ? admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM anticheat_reports WHERE status = 'open'") : 0,
        'anticheat_reports_total' => admin_table_exists($mysqli, 'anticheat_reports') ? admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM anticheat_reports") : 0,
        'profile_reports_open' => admin_table_exists($mysqli, 'profile_reports') ? admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM profile_reports WHERE status = 'open'") : 0,
        'active_warns' => admin_table_exists($mysqli, 'user_moderation_actions') ? admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM user_moderation_actions WHERE action_type = 'warn' AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > NOW())") : 0,
        'tickets_open' => admin_table_exists($mysqli, 'support_tickets') ? admin_safe_count($mysqli, "SELECT COUNT(*) AS total FROM support_tickets WHERE status = 'open'") : 0,
    ];

    $latestUsers = [];
    $select = "id, username, ruolo, isBannato, data_creazione";
    if (admin_column_exists($mysqli, 'utenti', 'is_premium')) {
        $select .= ", is_premium";
    }
    $stmt = $mysqli->prepare("SELECT $select FROM utenti ORDER BY data_creazione DESC LIMIT 6");
    if ($stmt && $stmt->execute()) {
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) $latestUsers[] = $row;
        $stmt->close();
    }

    admin_ok(['stats' => $stats, 'latest_users' => $latestUsers]);
} catch (Throwable $e) {
    admin_fail('Errore caricamento statistiche.', 500);
}
