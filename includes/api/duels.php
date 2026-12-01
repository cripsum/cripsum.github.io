<?php
declare(strict_types=1);

/**
 * API pubbliche v1 — Duelli 2.0 e Torre.
 */

require_once __DIR__ . '/users.php';
require_once __DIR__ . '/../duel/season.php';
require_once __DIR__ . '/../duel/daily.php';
require_once __DIR__ . '/../duel/tower.php';
require_once __DIR__ . '/../duel/text.php';

function api_duels_ready(): void
{
    if (!duel_db_ready(api_db())) {
        throw new ApiError('NOT_READY');
    }
    duel_use_current_values(api_db());
}

function api_rank(int $rating): array
{
    $rank = duel_rank($rating);

    return ['key' => (string)$rank['key'], 'label' => duel_rank_label((string)$rank['key'], api_lang()), 'min' => (int)$rank['min'], 'next' => $rank['next'] === null ? null : (int)$rank['next']];
}

/** Una carta di una squadra: quelle segrete degli altri restano coperte. */
function api_duel_card(int $characterId, bool $owner): ?array
{
    $c = gacha_characters(api_db())[$characterId] ?? null;

    return $c ? api_character($c, $owner) : null;
}

// ── Statistiche di un utente ────────────────────────────────────────────────

function api_duel_stats(int $userId, int $matches, bool $owner): array
{
    api_duels_ready();
    $db = api_db();

    $s = api_row('SELECT rating, wins, losses, games_played, current_streak, best_streak FROM game_player_stats WHERE user_id = ?', 'i', [$userId]);
    $rating = (int)($s['rating'] ?? 1000);
    $wins = (int)($s['wins'] ?? 0);
    $losses = (int)($s['losses'] ?? 0);
    $games = (int)($s['games_played'] ?? 0);

    $season = duel_season_current($db);
    $mine = $season ? duel_season_me($db, $userId, $season) : null;

    $team = null;
    $saved = api_row('SELECT slot, name, c1, c2, c3 FROM game_teams WHERE user_id = ? ORDER BY slot LIMIT 1', 'i', [$userId]);
    if ($saved) {
        $team = ['name' => (string)$saved['name'], 'characters' => array_values(array_filter(array_map(static fn($id) => api_duel_card((int)$id, $owner), [$saved['c1'], $saved['c2'], $saved['c3']])))];
    }

    require_once __DIR__ . '/boards.php';
    $tower = api_row('SELECT best_floor, best_at, attempts, wins FROM game_tower_progress WHERE user_id = ?', 'i', [$userId]);
    $daily = api_row('SELECT COUNT(*) AS played, SUM(completed = 1) AS completed FROM game_daily_results WHERE user_id = ?', 'i', [$userId]);

    return [
        'season' => api_season_view($season),
        'rating' => $rating,
        'rank' => api_rank($rating),
        'position' => $games > 0 ? api_board_position('duels', $userId) : null,
        'record' => [
            'games' => $games, 'wins' => $wins, 'losses' => $losses,
            'winrate' => $wins + $losses > 0 ? round($wins / ($wins + $losses) * 100, 1) : null,
            'streak' => (int)($s['current_streak'] ?? 0), 'best_streak' => (int)($s['best_streak'] ?? 0),
        ],
        'season_record' => $mine ? ['games' => $mine['games'], 'wins' => $mine['wins'], 'losses' => $mine['losses'], 'peak' => $mine['peak'], 'placement_left' => $mine['placement']] : null,
        'team' => $team,
        'tower' => [
            'best_floor' => (int)($tower['best_floor'] ?? 0),
            'floors' => DUEL_TOWER_FLOORS,
            'reached_at' => api_date($tower['best_at'] ?? null),
            'attempts' => (int)($tower['attempts'] ?? 0),
            'wins' => (int)($tower['wins'] ?? 0),
            'position' => (int)($tower['best_floor'] ?? 0) > 0 ? api_board_position('tower', $userId) : null,
        ],
        'daily' => ['played' => (int)($daily['played'] ?? 0), 'completed' => (int)($daily['completed'] ?? 0)],
        'recent_matches' => $matches > 0 ? api_recent_matches($userId, $matches) : [],
    ];
}

/**
 * Le ultime partite contro persone, classificate o libere e aperte agli
 * spettatori. Le stanze private e quelle contro il bot non escono. Il nome
 * dell'avversario si vede solo se anche lui si fa vedere.
 */
function api_recent_matches(int $userId, int $limit): array
{
    $visible = api_visible_sql('o');
    $rows = api_rows("SELECT m.id, m.mode, m.winner_id, m.end_reason, m.finished_at, m.turn_number, m.winner_rating_delta, m.loser_rating_delta,
            IF({$visible}, o.id, NULL) AS oid, o.username, o.display_name, o.is_premium
        FROM game_matches m LEFT JOIN utenti o ON o.id = IF(m.player1_id = ?, m.player2_id, m.player1_id)
        WHERE m.engine_version IS NOT NULL AND m.status = 'finished' AND m.mode IN ('ranked', 'casual') AND m.spectator_allowed = 1
          AND (m.player1_id = ? OR m.player2_id = ?)
        ORDER BY m.finished_at DESC, m.id DESC LIMIT ?", 'iiii', [$userId, $userId, $userId, $limit]);

    return array_map(static function (array $m) use ($userId): array {
        $won = $m['winner_id'] !== null && (int)$m['winner_id'] === $userId;
        $draw = $m['winner_id'] === null;

        return [
            'id' => (int)$m['id'],
            'mode' => (string)$m['mode'],
            'result' => $draw ? 'draw' : ($won ? 'win' : 'loss'),
            'opponent' => $m['oid'] !== null ? api_user_brief(['id' => $m['oid']] + $m) : null,
            'rating_change' => $draw || $m['mode'] !== 'ranked' ? null : ($won ? (int)$m['winner_rating_delta'] : -abs((int)$m['loser_rating_delta'])),
            'turns' => (int)$m['turn_number'],
            'end_reason' => (string)($m['end_reason'] ?? ''),
            'finished_at' => api_date($m['finished_at']),
        ];
    }, $rows);
}

// ── Stagioni ────────────────────────────────────────────────────────────────

function api_season_view(?array $season = null): ?array
{
    $season ??= duel_db_ready(api_db()) ? duel_season_current(api_db()) : null;
    if (!$season) {
        return null;
    }

    return [
        'number' => $season['number'],
        'name' => $season['name'] !== '' ? $season['name'] : null,
        'status' => $season['status'] === 'active' ? 'active' : 'closed',
        'starts_at' => api_date($season['starts']),
        'ends_at' => api_date($season['ends']),
        'days_left' => $season['status'] === 'active' ? $season['days_left'] : 0,
    ];
}

function api_duels_season(ApiRequest $r): array
{
    api_duels_ready();
    $season = duel_season_current(api_db());
    $rewards = [];
    foreach (duel_season_rewards(api_db()) as $tier => $godos) {
        $rewards[] = ['rank' => ['key' => $tier, 'label' => duel_rank_label($tier, api_lang())], 'godos' => (int)$godos];
    }
    $players = $season
        ? api_value('SELECT COUNT(*) FROM game_season_ratings WHERE season_id = ?', 'i', [$season['id']])
        : api_value('SELECT COUNT(*) FROM game_player_stats WHERE games_played > 0');

    return api_result(['season' => api_season_view($season), 'players' => $players, 'placement_games' => DUEL_SEASON_PLACEMENT, 'rewards' => $rewards]);
}

/** Una stagione chiusa, con la sua classifica finale. */
function api_duels_season_get(ApiRequest $r): array
{
    api_duels_ready();
    if (!duel_phase6_ready(api_db())) {
        throw new ApiError('NOT_FOUND');
    }
    $row = api_row('SELECT * FROM game_seasons WHERE number = ?', 'i', [(int)$r->get('number')]);
    if (!$row) {
        throw new ApiError('NOT_FOUND');
    }
    $season = duel_season_view($row);
    $order = $season['status'] === 'active' ? 'COALESCE(s.rating, r.peak)' : 'COALESCE(r.rating_end, r.peak)';
    $visible = api_visible_sql('u');
    $total = api_value("SELECT COUNT(*) FROM game_season_ratings r JOIN utenti u ON u.id = r.user_id WHERE r.season_id = ? AND {$visible}", 'i', [$season['id']]);
    $rows = api_rows("SELECT RANK() OVER (ORDER BY {$order} DESC) AS pos, {$order} AS points, r.games, r.wins, r.losses, r.peak, r.tier, u.id, u.username, u.display_name, u.is_premium
        FROM game_season_ratings r JOIN utenti u ON u.id = r.user_id LEFT JOIN game_player_stats s ON s.user_id = r.user_id
        WHERE r.season_id = ? AND {$visible} ORDER BY points DESC, u.id LIMIT ? OFFSET ?", 'iii', [$season['id'], $r->limit(), $r->offset()]);

    return api_result([
        'season' => api_season_view($season),
        'ranking' => array_map(static fn(array $x): array => [
            'position' => (int)$x['pos'], 'user' => api_user_brief($x), 'rating' => (int)$x['points'], 'peak' => (int)$x['peak'],
            'games' => (int)$x['games'], 'wins' => (int)$x['wins'], 'losses' => (int)$x['losses'],
            'rank' => $x['tier'] !== null ? ['key' => (string)$x['tier'], 'label' => duel_rank_label((string)$x['tier'], api_lang())] : null,
        ], $rows),
    ], api_pagination($r->page(), $r->limit(), $total));
}

// ── Sfida del giorno ────────────────────────────────────────────────────────

function api_daily_brief(): ?array
{
    if (!duel_db_ready(api_db()) || !duel_daily_ready(api_db())) {
        return null;
    }
    // In sola lettura: lo scenario automatico lo crea il sito, non chi legge.
    $sc = duel_daily_get(api_db(), duel_daily_today());

    return $sc ? ['day' => $sc['day'], 'title' => $sc['title'][api_lang()], 'goal_turns' => $sc['goal'], 'reward' => $sc['reward']] : null;
}

function api_duels_daily(ApiRequest $r): array
{
    api_duels_ready();
    $today = duel_daily_today();
    $day = (string)($r->get('date') ?? $today);
    // Le sfide future sono gia' scritte dallo staff: non si anticipano.
    if ($day > $today || !duel_daily_ready(api_db())) {
        throw new ApiError('NOT_FOUND');
    }
    $sc = duel_daily_get(api_db(), $day);
    if (!$sc) {
        throw new ApiError('NOT_FOUND');
    }

    $lang = api_lang();
    $visible = api_visible_sql('u');
    $board = api_rows("SELECT RANK() OVER (ORDER BY r.completed DESC, r.best_turns IS NULL, r.best_turns) AS pos, r.best_turns, r.completed, r.attempts, u.id, u.username, u.display_name, u.is_premium
        FROM game_daily_results r JOIN utenti u ON u.id = r.user_id WHERE r.daily_id = ? AND {$visible}
        ORDER BY r.completed DESC, r.best_turns IS NULL, r.best_turns, COALESCE(r.best_at, r.updated_at) LIMIT 20", 'i', [$sc['id']]);

    return api_result([
        'day' => $sc['day'],
        'title' => $sc['title'][$lang],
        'rules' => ['rarities' => $sc['rules']['rarities'], 'cost_max' => $sc['rules']['cost_max'] ?: null, 'level' => $sc['rules']['level'], 'text' => duel_daily_rules_text($sc, $lang)],
        'goal' => ['turns' => $sc['goal'] ?: null, 'text' => duel_daily_goal_text($sc, $lang)],
        'reward' => $sc['reward'],
        'bot_level' => $sc['bot'],
        // Le carte che il catalogo non mostra restano coperte anche qui.
        'enemy' => array_map(static function (array $e): array {
            $card = api_duel_card((int)$e['id'], false);
            $shown = $card !== null && !$card['secret'];

            return [
                'id' => $shown ? (int)$e['id'] : null, 'name' => $shown ? (string)$e['name'] : null, 'rarity' => (string)$e['rarity'],
                'role' => $shown ? (string)$e['role'] : null, 'level' => (int)$e['level'], 'image_url' => $shown ? api_url($e['img']) : null,
            ];
        }, duel_daily_enemy(api_db(), $sc)),
        'players' => api_value('SELECT COUNT(*) FROM game_daily_results WHERE daily_id = ?', 'i', [$sc['id']]),
        'ranking' => array_map(static fn(array $x): array => [
            'position' => (int)$x['pos'], 'user' => api_user_brief($x), 'best_turns' => $x['best_turns'] === null ? null : (int)$x['best_turns'],
            'completed' => (int)$x['completed'] === 1, 'attempts' => (int)$x['attempts'],
        ], $board),
    ]);
}

// ── Kit, legami, regole, terreni ────────────────────────────────────────────

/** I personaggi giocabili che il catalogo mostra interi, con il loro kit. */
function api_duel_kits(): array
{
    static $out = null;
    if ($out !== null) {
        return $out;
    }
    $out = [];
    $max = (int)duel_rules()['level_max'];
    $catalog = gacha_characters(api_db());
    foreach (duel_db_all_characters(api_db()) as $id => $char) {
        $c = $catalog[$id] ?? null;
        if ($c && $c['catalogo'] === 'visibile') {
            $out[$id] = [$c, duel_character_kit($char, $max), $char];
        }
    }

    return $out;
}

function api_kit_brief(array $c, array $kit): array
{
    $traits = duel_traits();

    return api_character($c) + [
        'role' => (string)$kit['role'],
        'duel_rarity' => (string)$kit['rarity'],
        'cost' => (int)duel_rarity((string)$kit['rarity'])['cost'],
        'traits' => array_values(array_map(static fn(string $t): array => ['key' => $t, 'name' => (string)($traits[$t][api_lang()] ?? $t)], $kit['traits'] ?? [])),
        'unique_kit' => !empty($kit['unique']),
    ];
}

function api_duels_characters(ApiRequest $r): array
{
    api_duels_ready();
    $items = [];
    foreach (api_duel_kits() as [$c, $kit]) {
        $view = api_kit_brief($c, $kit);
        if (($r->get('role') !== null && strtolower($view['role']) !== $r->get('role')) || ($r->get('trait') !== null && !in_array($r->get('trait'), array_column($view['traits'], 'key'), true))) {
            continue;
        }
        $items[] = $view;
    }
    usort($items, static fn($a, $b) => [$b['cost'], $a['name']] <=> [$a['cost'], $b['name']]);

    return api_result(array_slice($items, $r->offset(), $r->limit()), api_pagination($r->page(), $r->limit(), count($items)));
}

function api_duels_character(ApiRequest $r): array
{
    api_duels_ready();
    $found = api_duel_kits()[(int)$r->get('id')] ?? null;
    if (!$found) {
        throw new ApiError('NOT_FOUND');
    }
    [$c, $kit, $char] = $found;
    $text = duel_kit_text($kit, api_lang());
    $moves = [];
    foreach (['attack', 'skill', 'ultimate', 'passive'] as $move) {
        if (isset($text[$move])) {
            $moves[$move] = ['name' => (string)$text[$move]['name'], 'cost' => $text[$move]['meta'] !== '' ? (string)$text[$move]['meta'] : null, 'text' => (string)$text[$move]['text']];
        }
    }
    $stats = static fn(array $s): array => array_map(static fn($v) => is_numeric($v) ? $v + 0 : $v, $s);

    return api_result(api_kit_brief($c, $kit) + [
        'stats' => ['level_1' => $stats(duel_character_kit($char, 1)['stats']), 'level_max' => $stats($kit['stats'])],
        'moves' => $moves,
    ]);
}

function api_duels_traits(ApiRequest $r): array
{
    api_duels_ready();
    $members = [];
    foreach (api_duel_kits() as $id => [$c, $kit]) {
        foreach ($kit['traits'] ?? [] as $t) {
            $members[$t][] = ['id' => (int)$id, 'name' => (string)$c['nome']];
        }
    }
    $out = [];
    foreach (duel_traits() as $key => $t) {
        $tiers = [];
        foreach ($t['tiers'] as $need => $bonus) {
            $tiers[] = ['members' => (int)$need, 'bonus' => (object)array_map(static fn($v) => $v + 0, $bonus)];
        }
        $out[] = ['key' => (string)$key, 'name' => (string)$t[api_lang()], 'tiers' => $tiers, 'characters' => $members[$key] ?? []];
    }

    return api_result($out);
}

function api_duels_rules(ApiRequest $r): array
{
    api_duels_ready();
    $roles = [];
    foreach (duel_role_stats() as $role => $stats) {
        $roles[] = ['key' => (string)$role, 'stats' => (object)array_map(static fn($v) => is_numeric($v) ? $v + 0 : $v, $stats)];
    }
    $rarities = [];
    foreach (duel_rarities() as $key => $x) {
        $rarities[] = ['key' => (string)$key, 'cost' => (int)$x['cost']];
    }

    return api_result(['rules' => (object)duel_rules(), 'roles' => $roles, 'rarities' => $rarities]);
}

function api_duels_terrains(ApiRequest $r): array
{
    api_duels_ready();
    $en = api_lang() === 'en';
    $out = [];
    foreach (duel_terrains() as $key => $t) {
        $out[] = ['key' => (string)$key, 'name' => (string)($t[$en ? 'en' : 'it'] ?? $key), 'text' => (string)$t[$en ? 'd_en' : 'd_it']];
    }

    return api_result($out);
}

// ── Torre ───────────────────────────────────────────────────────────────────

function api_tower(ApiRequest $r): array
{
    api_duels_ready();
    if (!duel_tower_ready(api_db())) {
        throw new ApiError('NOT_READY');
    }
    $sectors = [];
    foreach (duel_tower_sectors(api_db()) as $n => $s) {
        $sectors[] = ['number' => (int)$n, 'name' => (string)$s[api_lang()], 'floors' => [($n - 1) * 10 + 1, $n * 10]];
    }
    $rules = [];
    foreach (duel_tower_floors(api_db()) as $n => $floor) {
        if (!empty($floor['rule'])) {
            $rules[] = ['floor' => (int)$n, 'text' => duel_tower_rule_text($floor['rule'], api_lang())];
        }
    }
    $visible = api_visible_sql('u');
    $best = api_row("SELECT p.best_floor, u.id, u.username, u.display_name, u.is_premium FROM game_tower_progress p JOIN utenti u ON u.id = p.user_id
        WHERE p.best_floor > 0 AND {$visible} ORDER BY p.best_floor DESC, p.best_at LIMIT 1");

    return api_result([
        'floors' => DUEL_TOWER_FLOORS,
        'sectors' => $sectors,
        'special_rules' => $rules,
        'climbers' => api_value('SELECT COUNT(*) FROM game_tower_progress WHERE best_floor > 0'),
        'highest' => $best ? ['floor' => (int)$best['best_floor'], 'user' => api_user_brief($best)] : null,
    ]);
}
