<?php
declare(strict_types=1);

/**
 * API pubbliche v1 — i minigiochi di un utente.
 */

require_once __DIR__ . '/boards.php';
require_once __DIR__ . '/../animespot_helpers.php';
require_once __DIR__ . '/../pullspot_helpers.php';

function api_games_stats(int $userId, bool $owner): array
{
    $db = api_db();
    $has = static fn(string $table): bool => auth_table_exists($db, $table);

    $subway = $has('subway_leaderboard') ? api_row('SELECT MAX(best_time_ms) AS ms, MAX(updated_at) AS at FROM subway_leaderboard WHERE utente_id = ?', 'i', [$userId]) : null;
    $best = (int)($subway['ms'] ?? 0);

    $anime = animespot_stats($db, $userId);
    $levels = [];
    foreach ((array)$anime['by_level'] as $level => $x) {
        $levels[] = ['level' => (int)$level, 'played' => (int)$x['played'], 'won' => (int)$x['won']];
    }
    $pull = pullspot_stats($db, $userId);

    $daily = $has('discord_daily') ? api_row('SELECT streak, best_streak, total_claims, last_claim FROM discord_daily WHERE user_id = ?', 'i', [$userId]) : null;
    // Chi ha saltato un giorno riparte: la serie scritta vale fino a ieri.
    $alive = $daily && (string)$daily['last_claim'] >= date('Y-m-d', strtotime('-1 day'));

    $out = [
        'subway' => [
            'best_ms' => $best > 0 ? $best : null,
            'position' => $best > 0 ? api_board_position('subway', $userId) : null,
            'set_at' => $best > 0 ? api_date($subway['at'] ?? null) : null,
        ],
        'animespot' => [
            'played' => (int)$anime['played'], 'won' => (int)$anime['won'], 'winrate' => $anime['played'] > 0 ? (int)$anime['win_rate'] : null,
            'points' => (int)$anime['points'], 'best_points' => (int)$anime['best_points'],
            'streak' => (int)$anime['streak'], 'best_streak' => (int)$anime['best_streak'],
            'by_level' => $levels,
            'position' => $anime['won'] > 0 ? api_board_position('animespot', $userId) : null,
        ],
        'pullspot' => [
            'played' => (int)$pull['played'], 'won' => (int)$pull['won'], 'winrate' => $pull['played'] > 0 ? (int)$pull['win_rate'] : null,
            'streak' => (int)$pull['streak'], 'best_streak' => (int)$pull['best_streak'],
            'position' => $pull['won'] > 0 ? api_board_position('pullspot', $userId) : null,
        ],
        'discord_daily' => [
            'streak' => $alive ? (int)$daily['streak'] : 0,
            'best_streak' => (int)($daily['best_streak'] ?? 0),
            'claims' => (int)($daily['total_claims'] ?? 0),
        ],
    ];

    // GoonLand e' 18+: i suoi numeri li vede solo chi ha il token dell'utente.
    if ($owner) {
        $click = auth_column_exists($db, 'utenti', 'clickgoon') ? api_value('SELECT clickgoon FROM utenti WHERE id = ?', 'i', [$userId]) : 0;
        $out['clickgoon'] = ['clicks' => $click];
    }

    return $out;
}
