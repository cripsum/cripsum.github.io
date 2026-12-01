<?php
declare(strict_types=1);

/**
 * API pubbliche v1 — i numeri del sito. Solo totali: nessuno si riconosce.
 */

require_once __DIR__ . '/users.php';

function api_site_stats(ApiRequest $r): array
{
    $db = api_db();
    $has = static fn(string $table): bool => auth_table_exists($db, $table);
    $count = static fn(string $table, string $sql): ?int => $has($table) ? api_value($sql) : null;
    $boxes = cripsum_boxes_sql($db);

    return api_result([
        'users' => [
            'total' => api_value('SELECT COUNT(*) FROM utenti WHERE COALESCE(isBannato, 0) = 0 AND deletion_requested_at IS NULL'),
            'online' => api_value('SELECT COUNT(*) FROM utenti WHERE ultimo_accesso >= DATE_SUB(NOW(), INTERVAL ' . USER_ONLINE_WINDOW_SECONDS . ' SECOND)'),
            'premium' => api_value('SELECT COUNT(*) FROM utenti WHERE is_premium = 1 AND COALESCE(isBannato, 0) = 0 AND deletion_requested_at IS NULL'),
            'new_last_30_days' => api_value('SELECT COUNT(*) FROM utenti WHERE data_creazione >= DATE_SUB(NOW(), INTERVAL 30 DAY)'),
        ],
        'gacha' => [
            'pulls' => api_value("SELECT COALESCE(SUM({$boxes}), 0) FROM utenti_personaggi"),
            'pulls_last_24h' => $count('gacha_pull_history', 'SELECT COUNT(*) FROM gacha_pull_history WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)'),
            'characters' => count(api_catalog()),
        ],
        'duels' => [
            'matches' => $count('game_matches', "SELECT COUNT(*) FROM game_matches WHERE status = 'finished' AND engine_version IS NOT NULL"),
            'matches_last_7_days' => $count('game_matches', "SELECT COUNT(*) FROM game_matches WHERE status = 'finished' AND engine_version IS NOT NULL AND finished_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"),
            'in_progress' => $count('game_matches', "SELECT COUNT(*) FROM game_matches WHERE status = 'active' AND engine_version IS NOT NULL"),
        ],
        'community' => [
            'shitposts' => $count('shitposts', 'SELECT COUNT(*) FROM shitposts WHERE approvato = 1'),
            'toprimasti' => $count('toprimasti', 'SELECT COUNT(*) FROM toprimasti WHERE approvato = 1'),
            'cripsumpedia_entries' => $count('cripsumpedia_entries', "SELECT COUNT(*) FROM cripsumpedia_entries WHERE status = 'published'"
                . (auth_column_exists($db, 'cripsumpedia_entries', 'deleted_at') ? ' AND deleted_at IS NULL' : '')),
        ],
        'achievements_unlocked' => $count('utenti_achievement', 'SELECT COUNT(*) FROM utenti_achievement'),
    ]);
}
