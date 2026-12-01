<?php
declare(strict_types=1);

/**
 * API pubbliche v1 — utenti: chi si puo' vedere, e le loro pagine.
 *
 * La regola e' una sola, api_user(): la usano tutte le rotte. Le classifiche
 * usano la stessa in SQL, api_visible_sql().
 */

require_once __DIR__ . '/characters.php';

/** Senza la migration 2026_12_03_api_v1.sql le statistiche per utente restano spente. */
function api_stats_ready(): bool
{
    return auth_column_exists(api_db(), 'utenti', 'api_stats_public');
}

/**
 * Chi puo' stare nelle classifiche e nelle liste. $u e' l'alias di utenti;
 * $stats: serve anche che mostri le statistiche, qui e nel profilo.
 */
function api_visible_sql(string $u = 'u', bool $stats = true): string
{
    $sql = "{$u}.profile_visibility = 'public'"
        . " AND (COALESCE({$u}.isBannato, 0) = 0 OR ({$u}.banned_until IS NOT NULL AND {$u}.banned_until <= NOW()))"
        . " AND {$u}.deletion_requested_at IS NULL";

    if (!$stats) {
        return $sql;
    }

    return $sql . " AND {$u}.profile_show_stats = 1" . (api_stats_ready() ? " AND {$u}.api_stats_public = 1" : '');
}

/**
 * Un utente da come lo si e' scritto: username o alias, @username, id:42,
 * discord:123… Le sole cifre sono un ID Discord (15 o piu') o un id di Cripsum:
 * uno username di sole cifre si chiede con la chiocciola, altrimenti chiunque
 * potrebbe chiamarsi come l'id di un altro.
 */
function api_find_user(string $identifier): ?array
{
    $id = trim($identifier);
    $type = 'name';
    if (preg_match('/^id:(\d{1,10})$/', $id, $m)) {
        [$type, $id] = ['id', $m[1]];
    } elseif (preg_match('/^discord:(\d{15,25})$/', $id, $m)) {
        [$type, $id] = ['discord', $m[1]];
    } elseif (ctype_digit($id)) {
        $type = strlen($id) >= 15 ? 'discord' : 'id';
    } elseif (str_starts_with($id, '@')) {
        $id = substr($id, 1);
    }
    if ($type === 'name' && !preg_match('/^[a-zA-Z0-9_-]{2,30}$/', $id)) {
        throw new ApiError('INVALID_PARAMETER', ['parameter' => 'user', 'reason' => 'malformed']);
    }
    if ($type === 'id' && (strlen($id) > 10 || (int)$id <= 0)) {
        return null;
    }

    $linked = cripsum_linked_discord_sql('u');
    $stats = api_stats_ready() ? 'u.api_stats_public' : 'NULL AS api_stats_public';
    $select = "SELECT u.id, u.username, u.custom_alias, u.display_name, u.bio, u.ruolo, u.is_premium, u.accent_color, u.data_creazione,
            u.profile_visibility, u.profile_views, u.profile_banner_type, u.profile_updated_at, u.isBannato, u.banned_until, u.deletion_requested_at,
            u.profile_show_stats, u.profile_show_socials, u.profile_show_links, u.profile_show_badges, u.profile_show_discord, u.profile_show_characters,
            u.profile_hide_meta, u.profile_status, u.discord_global_name, u.discord_username, {$linked} AS linked_discord_id, {$stats},
            (u.ultimo_accesso >= DATE_SUB(NOW(), INTERVAL " . USER_ONLINE_WINDOW_SECONDS . ' SECOND)) AS online
        FROM utenti u WHERE ';

    if ($type === 'id') {
        return api_row($select . 'u.id = ? LIMIT 1', 'i', [(int)$id]);
    }
    if ($type === 'discord') {
        return api_row($select . "u.discord_id = ? AND {$linked} = ? LIMIT 1", 'ss', [$id, $id]);
    }

    return api_row($select . 'LOWER(u.username) = LOWER(?) LIMIT 1', 's', [$id])
        ?? api_row($select . 'LOWER(u.custom_alias) = LOWER(?) LIMIT 1', 's', [$id]);
}

/**
 * L'utente, se chi chiama lo puo' vedere. $stats: serve anche che mostri le
 * statistiche. Chi non esiste, e' bannato o si sta cancellando e' lo stesso caso.
 */
function api_user(string $identifier, bool $stats = false): array
{
    $user = api_find_user($identifier);
    $banned = $user && (int)$user['isBannato'] === 1 && ($user['banned_until'] === null || strtotime((string)$user['banned_until']) > time());
    if (!$user || $banned || $user['deletion_requested_at'] !== null) {
        throw new ApiError('USER_NOT_FOUND');
    }
    if ($user['profile_visibility'] !== 'public') {
        throw new ApiError('PROFILE_PRIVATE');
    }
    if ($stats) {
        if ($user['api_stats_public'] === null) {
            throw new ApiError('NOT_READY');
        }
        if ((int)$user['api_stats_public'] !== 1 || (int)$user['profile_show_stats'] !== 1) {
            throw new ApiError('STATS_HIDDEN');
        }
    }

    return $user;
}

/** L'utente del token: i suoi dati li vede sempre, anche col profilo privato. */
function api_me(ApiRequest $r): array
{
    $user = api_find_user('id:' . $r->userId());
    if (!$user) {
        throw new ApiError('INVALID_TOKEN');
    }

    return $user;
}

/** Il minimo per riconoscere qualcuno in una lista. */
function api_user_brief(array $row): array
{
    $id = (int)$row['id'];

    return [
        'id' => $id,
        'username' => (string)$row['username'],
        'display_name' => trim((string)($row['display_name'] ?? '')) ?: (string)$row['username'],
        'avatar_url' => api_url('/includes/get_pfp.php?id=' . $id),
        'premium' => (int)($row['is_premium'] ?? 0) === 1,
    ];
}

function api_user_profile(array $u, bool $owner = false): array
{
    $db = api_db();
    $id = (int)$u['id'];
    require_once __DIR__ . '/../profile_helpers.php';
    require_once __DIR__ . '/../bio.php';

    $show = static fn(string $key): bool => $owner || (int)($u[$key] ?? 1) === 1;
    // «Nascondi meta» e' una scelta del profilo Premium: data e visite.
    $meta = $owner || !((int)$u['is_premium'] === 1 && (int)($u['profile_hide_meta'] ?? 0) === 1);
    $stamp = !empty($u['profile_updated_at']) ? '&t=' . strtotime((string)$u['profile_updated_at']) : '';

    $badges = [];
    if ($show('profile_show_badges')) {
        foreach (profile_list_visible_badges($db, $id) as $b) {
            $badges[] = [
                'type' => $b['badge_source'] === 'achievement' ? 'achievement' : 'badge',
                'name' => api_lang() === 'en' && !empty($b['nome_en']) ? (string)$b['nome_en'] : (string)$b['nome'],
                'description' => (string)((api_lang() === 'en' && !empty($b['descrizione_en']) ? $b['descrizione_en'] : $b['descrizione']) ?? ''),
                'image_url' => !empty($b['img_url']) ? api_url(api_badge_image((string)$b['img_url'])) : null,
                'color' => $b['color'] ?: null,
            ];
        }
    }

    $socials = [];
    if ($show('profile_show_socials')) {
        foreach (profile_list_socials($db, $id, true) as $s) {
            $socials[] = ['platform' => (string)$s['platform'], 'label' => (string)($s['display_username'] ?: $s['label'] ?: ''), 'url' => (string)$s['url']];
        }
    }
    $links = [];
    if ($show('profile_show_links')) {
        foreach (profile_list_links($db, $id, true) as $l) {
            $links[] = ['title' => (string)$l['title'], 'description' => (string)($l['description'] ?? ''), 'url' => (string)$l['url']];
        }
    }

    $discordId = (string)($u['linked_discord_id'] ?? '');

    return api_user_brief($u) + [
        'alias' => $u['custom_alias'] ?: null,
        'bio' => (string)($u['bio'] ?? ''),
        'status' => trim((string)($u['profile_status'] ?? '')) ?: null,
        'role' => in_array($u['ruolo'], ['admin', 'owner'], true) ? 'staff' : 'user',
        'accent_color' => (string)($u['accent_color'] ?? '') ?: null,
        'banner_url' => !empty($u['profile_banner_type']) ? api_url('/includes/get_profile_banner.php?id=' . $id . $stamp) : null,
        'profile_url' => cripsum_profile_url(['username' => $u['username'], 'custom_alias' => $u['custom_alias']]),
        'online' => (int)$u['online'] === 1,
        'joined_at' => $meta ? api_date($u['data_creazione']) : null,
        'profile_views' => $meta ? (int)$u['profile_views'] : null,
        'discord' => $discordId !== '' && $show('profile_show_discord')
            ? ['id' => $discordId, 'username' => (string)$u['discord_username'], 'display_name' => (string)($u['discord_global_name'] ?: $u['discord_username'])]
            : null,
        'badges' => $badges,
        'socials' => $socials,
        'links' => $links,
    ];
}

/** Le icone dei badge: quelle degli achievement hanno le loro regole. */
function api_badge_image(string $raw): string
{
    if (preg_match('#^https?://#i', $raw) || $raw[0] === '/') {
        return $raw;
    }

    return '/img/' . ltrim((string)preg_replace('#^(\.\./)+#', '', $raw), '/');
}

// ── Rotte ───────────────────────────────────────────────────────────────────

function api_users_profile(ApiRequest $r): array
{
    return api_result(api_user_profile(api_user($r->get('user'))));
}

function api_users_summary(ApiRequest $r): array
{
    return api_result(api_user_summary(api_user($r->get('user'), true)));
}

function api_users_gacha(ApiRequest $r): array
{
    $u = api_user($r->get('user'), true);

    return api_result(api_gacha_stats((int)$u['id'], false, (int)$u['profile_show_characters'] === 1));
}

function api_users_inventory(ApiRequest $r): array
{
    $u = api_user($r->get('user'), true);
    // Chi non mostra i personaggi nel profilo non mostra nemmeno l'inventario.
    if ((int)$u['profile_show_characters'] !== 1) {
        throw new ApiError('STATS_HIDDEN');
    }

    return api_inventory($r, (int)$u['id'], false);
}

function api_users_duels(ApiRequest $r): array
{
    require_once __DIR__ . '/duels.php';

    return api_result(api_duel_stats((int)api_user($r->get('user'), true)['id'], (int)$r->get('matches'), false));
}

function api_users_games(ApiRequest $r): array
{
    require_once __DIR__ . '/games.php';

    return api_result(api_games_stats((int)api_user($r->get('user'), true)['id'], false));
}

function api_users_achievements(ApiRequest $r): array
{
    require_once __DIR__ . '/achievements.php';

    return api_user_achievements($r, (int)api_user($r->get('user'), true)['id'], false);
}

/** Stato e attivita' su Discord, dal bot. Solo con l'account collegato davvero e il widget acceso nel profilo. */
function api_users_presence(ApiRequest $r): array
{
    return api_result(api_presence(api_user($r->get('user'))));
}

function api_presence(array $u, bool $owner = false): array
{
    $discordId = (string)($u['linked_discord_id'] ?? '');
    if ($discordId === '' || (!$owner && (int)$u['profile_show_discord'] !== 1)) {
        throw new ApiError('NOT_FOUND', ['reason' => 'discord_not_linked']);
    }

    $base = defined('CRIPSUM_API_PRESENCE_URL') ? (string)CRIPSUM_API_PRESENCE_URL : 'https://api.cripsum.com/v1/users/';
    $curl = curl_init($base . rawurlencode($discordId));
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 4, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => ['Accept: application/json'], CURLOPT_USERAGENT => 'CripsumAPI/1.0',
    ]);
    $body = curl_exec($curl);
    $code = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    $data = is_string($body) && strlen($body) < 262144 ? json_decode($body, true) : null;
    if ($code !== 200 || empty($data['success']) || !is_array($data['data'] ?? null)) {
        throw new ApiError('UPSTREAM');
    }
    $p = $data['data'];

    return [
        'discord_id' => $discordId,
        'status' => (string)($p['discord_status'] ?? 'offline'),
        'activities' => array_values(array_map(static fn(array $a): array => [
            'type' => (int)($a['type'] ?? 0),
            'name' => (string)($a['name'] ?? ''),
            'details' => isset($a['details']) ? (string)$a['details'] : null,
            'state' => isset($a['state']) ? (string)$a['state'] : null,
        ], array_filter((array)($p['activities'] ?? []), 'is_array'))),
        'listening_to_spotify' => !empty($p['listening_to_spotify']),
    ];
}

// ── Riassunto ───────────────────────────────────────────────────────────────

/** Tutto in uno, per card e widget: poche cifre per ogni gioco. */
function api_user_summary(array $u, bool $owner = false): array
{
    require_once __DIR__ . '/duels.php';
    require_once __DIR__ . '/games.php';
    require_once __DIR__ . '/achievements.php';

    $id = (int)$u['id'];
    $gacha = api_gacha_stats($id, $owner, true);
    $duels = api_duel_stats($id, 0, $owner);
    $games = api_games_stats($id, $owner);
    $ach = api_achievement_totals($id);

    return [
        'user' => api_user_brief($u) + ['bio' => (string)($u['bio'] ?? ''), 'online' => (int)$u['online'] === 1,
            'profile_url' => cripsum_profile_url(['username' => $u['username'], 'custom_alias' => $u['custom_alias']])],
        'gacha' => ['pulls' => $gacha['pulls'], 'unique' => $gacha['unique'], 'available' => $gacha['available'], 'completion' => $gacha['completion']],
        'duels' => ['rating' => $duels['rating'], 'rank' => $duels['rank'], 'wins' => $duels['record']['wins'], 'losses' => $duels['record']['losses'],
            'winrate' => $duels['record']['winrate'], 'position' => $duels['position']],
        'tower' => ['best_floor' => $duels['tower']['best_floor'], 'position' => $duels['tower']['position']],
        'games' => [
            'subway_best_ms' => $games['subway']['best_ms'],
            'animespot_won' => $games['animespot']['won'],
            'animespot_points' => $games['animespot']['points'],
            'pullspot_won' => $games['pullspot']['won'],
            'discord_streak' => $games['discord_daily']['streak'],
        ],
        'achievements' => $ach,
    ];
}

// ── /me ─────────────────────────────────────────────────────────────────────

function api_me_profile(ApiRequest $r): array
{
    $u = api_me($r);

    return api_result(api_user_profile($u, true) + [
        'visibility' => (string)$u['profile_visibility'],
        'stats_public' => $u['api_stats_public'] === null ? null : (int)$u['api_stats_public'] === 1,
        'token' => ['type' => $r->auth['type'], 'app' => $r->auth['app'], 'scopes' => $r->auth['scopes'], 'expires_at' => api_date($r->auth['expires_at'])],
    ]);
}

function api_me_summary(ApiRequest $r): array
{
    return api_result(api_user_summary(api_me($r), true));
}

function api_me_gacha(ApiRequest $r): array
{
    return api_result(api_gacha_stats($r->userId(), true, true));
}

function api_me_inventory(ApiRequest $r): array
{
    return api_inventory($r, $r->userId(), true);
}

function api_me_duels(ApiRequest $r): array
{
    require_once __DIR__ . '/duels.php';

    return api_result(api_duel_stats($r->userId(), (int)$r->get('matches'), true));
}

function api_me_games(ApiRequest $r): array
{
    require_once __DIR__ . '/games.php';

    return api_result(api_games_stats($r->userId(), true));
}

function api_me_achievements(ApiRequest $r): array
{
    require_once __DIR__ . '/achievements.php';

    return api_user_achievements($r, $r->userId(), true);
}

/** Le pull, dalla piu' recente. */
function api_me_pulls(ApiRequest $r): array
{
    $chars = gacha_characters(api_db());
    $total = api_value('SELECT COUNT(*) FROM gacha_pull_history WHERE utente_id = ?', 'i', [$r->userId()]);
    $rows = api_rows('SELECT id, banner_id, personaggio_id, `rarità` AS rarita, pity_al_momento, esito_50_50, featured, is_new, gratuita, costo, created_at
        FROM gacha_pull_history WHERE utente_id = ? ORDER BY id DESC LIMIT ? OFFSET ?', 'iii', [$r->userId(), $r->limit(), $r->offset()]);

    return api_result(array_map(static fn(array $p): array => [
        'id' => (int)$p['id'],
        'at' => api_date($p['created_at']),
        'banner' => (string)$p['banner_id'],
        'character' => isset($chars[(int)$p['personaggio_id']]) ? api_character($chars[(int)$p['personaggio_id']], true) : null,
        'rarity' => api_rarity((string)$p['rarita']),
        'pity' => (int)$p['pity_al_momento'],
        'won_5050' => $p['esito_50_50'] === null ? null : (int)$p['esito_50_50'] === 1,
        'featured' => (int)($p['featured'] ?? 0) === 1,
        'new' => (int)$p['is_new'] === 1,
        'free' => (int)$p['gratuita'] === 1,
        'cost' => (int)$p['costo'],
    ], $rows), api_pagination($r->page(), $r->limit(), $total));
}

/** Saldi, pity e missioni: solo col token dell'utente e lo scope economy:read. */
function api_me_economy(ApiRequest $r): array
{
    $id = $r->userId();
    $row = api_row('SELECT soldi, godoshards_balance, frammenti FROM utenti WHERE id = ?', 'i', [$id]) ?? [];
    $en = api_lang() === 'en';

    $pity = array_map(static fn(array $p): array => ['group' => (string)$p['gruppo'], 'counter' => (int)$p['contatore'], 'guaranteed' => (int)$p['garantito'] === 1],
        api_rows('SELECT gruppo, contatore, garantito FROM gacha_pity WHERE utente_id = ? ORDER BY gruppo', 'i', [$id]));

    $missions = ['daily' => [], 'weekly' => []];
    foreach (api_rows("SELECT um.tipo, um.progresso, um.completata, um.riscattata, m.slug, m.titolo, m.titolo_en, m.obiettivo, m.punti_reward
            FROM user_missions um JOIN missions m ON m.id = um.mission_id
            WHERE um.user_id = ? AND um.periodo >= IF(um.tipo = 'daily', CURDATE(), DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY))
            ORDER BY um.tipo, um.id", 'i', [$id]) as $m) {
        $missions[(string)$m['tipo']][] = [
            'key' => (string)$m['slug'],
            'title' => $en && $m['titolo_en'] !== '' ? (string)$m['titolo_en'] : (string)$m['titolo'],
            'progress' => min((int)$m['progresso'], (int)$m['obiettivo']),
            'target' => (int)$m['obiettivo'],
            'reward' => (int)$m['punti_reward'],
            'completed' => (int)$m['completata'] === 1,
            'claimed' => (int)$m['riscattata'] === 1,
        ];
    }

    return api_result([
        'godos' => (int)($row['soldi'] ?? 0),
        'shards' => (int)($row['godoshards_balance'] ?? 0),
        'frammenti' => (int)($row['frammenti'] ?? 0),
        'pity' => $pity,
        'missions' => $missions,
    ]);
}
