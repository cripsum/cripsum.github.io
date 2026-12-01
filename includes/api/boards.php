<?php
declare(strict_types=1);

/**
 * API pubbliche v1 — le classifiche.
 *
 * Una regola per tutte: dentro ci sta chi ha il profilo visibile a tutti e le
 * statistiche accese (api_visible_sql), i pari merito hanno lo stesso posto e
 * chi ha zero non c'e'.
 */

require_once __DIR__ . '/users.php';

/** Da quando conta un periodo, o null per sempre. */
function api_board_since(string $period): ?string
{
    return match ($period) {
        'week' => date('Y-m-d H:i:s', strtotime('-7 days')),
        'month' => date('Y-m-d H:i:s', strtotime('-30 days')),
        default => null,
    };
}

/**
 * Le classifiche. `sql` da' uid, v (il valore) e, se serve, x (il secondo
 * numero) e o (a parita' di v); `{since}` diventa la data del periodo.
 */
function api_boards(): array
{
    static $boards = null;
    if ($boards !== null) {
        return $boards;
    }

    $boxes = cripsum_boxes_sql(api_db(), 'up');
    $periods = ['all', 'week', 'month'];
    $animespot = 'SELECT p.utente_id AS uid, SUM(p.esito = \'vinto\') AS v, COALESCE(SUM(p.punti), 0) AS x, COALESCE(SUM(p.punti), 0) AS o FROM animespot_partite p {since} GROUP BY p.utente_id';

    return $boards = [
        'pulls' => [
            'name' => ['Lootbox aperte', 'Lootboxes opened'], 'value' => ['Lootbox aperte', 'Lootboxes opened'], 'periods' => $periods, 'table' => 'utenti_personaggi',
            'sql' => "SELECT up.utente_id AS uid, SUM({$boxes}) AS v FROM utenti_personaggi up GROUP BY up.utente_id",
            'sql_period' => 'SELECT h.utente_id AS uid, COUNT(*) AS v FROM gacha_pull_history h {since} GROUP BY h.utente_id', 'date' => 'h.created_at',
        ],
        'collection' => [
            'name' => ['Collezione', 'Collection'], 'value' => ['Personaggi trovati', 'Characters found'], 'table' => 'utenti_personaggi',
            'sql' => "SELECT up.utente_id AS uid, COUNT(DISTINCT up.personaggio_id) AS v FROM utenti_personaggi up JOIN personaggi p ON p.id = up.personaggio_id WHERE p.catalogo <> 'nascosto' GROUP BY up.utente_id",
        ],
        'achievements' => [
            'name' => ['Achievement', 'Achievements'], 'value' => ['Punti', 'Points'], 'extra' => ['unlocked', 'Achievement sbloccati', 'Achievements unlocked'], 'table' => 'utenti_achievement',
            'sql' => 'SELECT ua.utente_id AS uid, SUM(a.punti) AS v, COUNT(*) AS x, COUNT(*) AS o FROM utenti_achievement ua JOIN achievement a ON a.id = ua.achievement_id GROUP BY ua.utente_id',
        ],
        'missions' => [
            'name' => ['Missioni', 'Missions'], 'value' => ['Missioni completate', 'Missions completed'], 'periods' => $periods, 'table' => 'user_missions',
            'sql' => 'SELECT um.user_id AS uid, COUNT(*) AS v FROM user_missions um {since} GROUP BY um.user_id', 'date' => 'um.completed_at', 'where' => 'um.completata = 1',
        ],
        'views' => [
            'name' => ['Visite al profilo', 'Profile views'], 'value' => ['Visite', 'Views'],
            // «Nascondi meta» del profilo Premium nasconde anche le visite.
            'sql' => 'SELECT x.id AS uid, x.profile_views AS v FROM utenti x WHERE NOT (COALESCE(x.is_premium, 0) = 1 AND COALESCE(x.profile_hide_meta, 0) = 1)',
        ],
        'duels' => [
            'name' => ['Duelli, rating', 'Duels, rating'], 'value' => ['Rating', 'Rating'], 'extra' => ['wins', 'Vittorie', 'Wins'], 'table' => 'game_player_stats',
            'sql' => 'SELECT s.user_id AS uid, s.rating AS v, s.wins AS x FROM game_player_stats s WHERE s.games_played > 0',
        ],
        'tower' => [
            'name' => ['La Torre', 'The Tower'], 'value' => ['Piano più alto', 'Highest floor'], 'table' => 'game_tower_progress',
            'sql' => 'SELECT t.user_id AS uid, t.best_floor AS v, -UNIX_TIMESTAMP(COALESCE(t.best_at, t.updated_at)) AS o FROM game_tower_progress t',
        ],
        'daily' => [
            'name' => ['Sfide del giorno', 'Daily challenges'], 'value' => ['Sfide completate', 'Challenges completed'], 'periods' => $periods, 'table' => 'game_daily_results',
            'sql' => 'SELECT d.user_id AS uid, COUNT(*) AS v FROM game_daily_results d {since} GROUP BY d.user_id', 'date' => 'd.completed_at', 'where' => 'd.completed = 1',
        ],
        'subway' => [
            'name' => ['Subway Runner', 'Subway Runner'], 'value' => ['Tempo in millisecondi', 'Time in milliseconds'], 'table' => 'subway_leaderboard',
            'sql' => 'SELECT l.utente_id AS uid, MAX(l.best_time_ms) AS v FROM subway_leaderboard l GROUP BY l.utente_id',
        ],
        'animespot' => [
            'name' => ['AnimeSpot', 'AnimeSpot'], 'value' => ['Sigle indovinate', 'Openings guessed'], 'extra' => ['points', 'Punti', 'Points'], 'periods' => $periods, 'table' => 'animespot_partite',
            'sql' => $animespot, 'date' => 'p.creato_il',
        ],
        'pullspot' => [
            'name' => ['PullSpot', 'PullSpot'], 'value' => ['Personaggi indovinati', 'Characters guessed'], 'periods' => $periods, 'table' => 'pullspot_partite',
            'sql' => "SELECT p.utente_id AS uid, COUNT(*) AS v FROM pullspot_partite p {since} GROUP BY p.utente_id", 'date' => 'p.creato_il', 'where' => "p.esito = 'vinto'",
        ],
        'godos' => [
            'name' => ['Godos', 'Godos'], 'value' => ['Godos', 'Godos'],
            'sql' => 'SELECT x.id AS uid, x.soldi AS v FROM utenti x',
        ],
        'shards' => [
            'name' => ['Godoshards', 'Godoshards'], 'value' => ['Godoshards', 'Godoshards'],
            'sql' => 'SELECT x.id AS uid, x.godoshards_balance AS v FROM utenti x',
        ],
    ];
}

/** I tipi, per i parametri e la documentazione: senza aprire il database. */
const API_BOARD_TYPES = ['pulls', 'collection', 'achievements', 'missions', 'views', 'duels', 'tower', 'daily', 'subway', 'animespot', 'pullspot', 'godos', 'shards'];

/** La query di una classifica (uid, v, x, o), o null se la sua tabella non c'e'. */
function api_board_sql(array $board, string $period = 'all'): ?string
{
    if (isset($board['table']) && !auth_table_exists(api_db(), $board['table'])) {
        return null;
    }
    $since = api_board_since($period);
    $sql = $since !== null && isset($board['sql_period']) ? $board['sql_period'] : $board['sql'];
    $where = array_filter([$board['where'] ?? '', $since !== null ? $board['date'] . " >= '" . $since . "'" : '']);

    return str_replace('{since}', $where ? 'WHERE ' . implode(' AND ', $where) : '', $sql);
}

/** Il posto di un utente, o null se non e' in classifica. */
function api_board_position(string $type, int $userId): ?int
{
    $board = api_boards()[$type];
    $sql = api_board_sql($board);
    if ($sql === null) {
        return null;
    }
    $tie = str_contains($sql, ' AS o') ? ', b.o DESC' : '';
    $row = api_row("SELECT r.pos FROM (SELECT b.uid, RANK() OVER (ORDER BY b.v DESC{$tie}) AS pos FROM ({$sql}) b JOIN utenti u ON u.id = b.uid
        WHERE b.v > 0 AND " . api_visible_sql('u') . ') r WHERE r.uid = ?', 'i', [$userId]);

    return $row ? (int)$row['pos'] : null;
}

function api_board_brief(string $type, array $board): array
{
    return [
        'type' => $type,
        'name' => api_t(...$board['name']),
        'value_label' => api_t(...$board['value']),
        'periods' => $board['periods'] ?? ['all'],
    ];
}

function api_leaderboards_list(ApiRequest $r): array
{
    $out = [];
    foreach (api_boards() as $type => $board) {
        if (api_board_sql($board) !== null) {
            $out[] = api_board_brief($type, $board) + ['url' => API_BASE . '/leaderboards/' . $type];
        }
    }

    return api_result($out);
}

function api_leaderboards_get(ApiRequest $r): array
{
    $type = (string)$r->get('type');
    $period = (string)$r->get('period');
    $board = api_boards()[$type];
    if (!in_array($period, $board['periods'] ?? ['all'], true)) {
        throw new ApiError('INVALID_PARAMETER', ['parameter' => 'period', 'reason' => 'not_allowed', 'allowed' => $board['periods'] ?? ['all']]);
    }
    $sql = api_board_sql($board, $period);
    if ($sql === null) {
        throw new ApiError('NOT_READY');
    }

    $from = "FROM ({$sql}) b JOIN utenti u ON u.id = b.uid WHERE b.v > 0 AND " . api_visible_sql('u');
    $tie = str_contains($sql, ' AS o') ? ', b.o DESC' : '';
    $extra = isset($board['extra']) ? ', b.x' : '';
    $total = api_value("SELECT COUNT(*) {$from}");
    $rows = api_rows("SELECT RANK() OVER (ORDER BY b.v DESC{$tie}) AS pos, b.v{$extra}, u.id, u.username, u.display_name, u.is_premium {$from}
        ORDER BY pos, u.id LIMIT ? OFFSET ?", 'ii', [$r->limit(), $r->offset()]);

    return api_result([
        'leaderboard' => api_board_brief($type, $board) + ['period' => $period],
        'entries' => array_map(static function (array $x) use ($board): array {
            $entry = ['position' => (int)$x['pos'], 'user' => api_user_brief($x), 'value' => (int)$x['v']];
            if (isset($board['extra'])) {
                $entry[$board['extra'][0]] = (int)$x['x'];
            }

            return $entry;
        }, $rows),
    ], api_pagination($r->page(), $r->limit(), $total));
}
