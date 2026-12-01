<?php
declare(strict_types=1);

/**
 * API pubbliche v1 — Cripsumpedia, Shitpost, Top Rimasti, Team Ohpy, novita'.
 *
 * Solo quello che sul sito vede chi non e' entrato: voci pubblicate, post
 * approvati, novita' visibili. I post segnati spoiler si chiedono apposta.
 */

require_once __DIR__ . '/users.php';

// ── Cripsumpedia ────────────────────────────────────────────────────────────

const API_PEDIA_TYPES = ['person', 'event', 'meme'];

/** Come si chiamano le tre sezioni negli indirizzi del sito. */
const API_PEDIA_PATHS = [
    'person' => ['it' => 'persone', 'en' => 'people'],
    'event' => ['it' => 'eventi', 'en' => 'events'],
    'meme' => ['it' => 'meme', 'en' => 'memes'],
];

function api_pedia_ready(): void
{
    if (!auth_table_exists(api_db(), 'cripsumpedia_entries')) {
        throw new ApiError('NOT_READY');
    }
}

function api_pedia_where(string $e = 'e'): string
{
    return "{$e}.status = 'published'" . (auth_column_exists(api_db(), 'cripsumpedia_entries', 'deleted_at') ? " AND {$e}.deleted_at IS NULL" : '');
}

function api_pedia_text(array $row, string $field): string
{
    return (string)(api_lang() === 'en' && trim((string)($row[$field . '_en'] ?? '')) !== '' ? $row[$field . '_en'] : ($row[$field] ?? ''));
}

function api_pedia_brief(array $e): array
{
    return [
        'id' => (int)$e['id'],
        'type' => (string)$e['entry_type'],
        'slug' => (string)$e['slug'],
        'title' => api_pedia_text($e, 'title'),
        'subtitle' => api_pedia_text($e, 'subtitle') ?: null,
        'description' => api_pedia_text($e, 'description'),
        'rarity' => (string)$e['rarity'],
        'canon' => (string)$e['canonical_status'],
        'lore_date' => $e['lore_date'] ?: null,
        'real_date' => $e['real_date'] ?: null,
        'image_url' => api_url($e['image_url']),
        'accent_color' => $e['accent_color'] ?: null,
        'views' => (int)$e['views_count'],
        'updated_at' => api_date($e['updated_at']),
        'url' => API_SITE . '/' . api_lang() . '/cripsumpedia/' . API_PEDIA_PATHS[(string)$e['entry_type']][api_lang()] . '/' . rawurlencode((string)$e['slug']),
    ];
}

/** I tag di piu' voci: [id voce => [tag…]]. */
function api_pedia_tags(array $ids): array
{
    if (!$ids) {
        return [];
    }
    $out = [];
    foreach (api_rows('SELECT et.entry_id, t.slug, t.name, t.name_en FROM cripsumpedia_entry_tags et JOIN cripsumpedia_tags t ON t.id = et.tag_id
        WHERE et.entry_id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY t.name') as $t) {
        $out[(int)$t['entry_id']][] = ['slug' => (string)$t['slug'], 'name' => api_pedia_text($t, 'name')];
    }

    return $out;
}

function api_pedia_list(ApiRequest $r): array
{
    api_pedia_ready();
    $where = [api_pedia_where()];
    $types = '';
    $params = [];
    if ($r->get('type') !== null) {
        $where[] = 'e.entry_type = ?';
        $types .= 's';
        $params[] = $r->get('type');
    }
    if ($r->get('tag') !== null) {
        $where[] = 'EXISTS (SELECT 1 FROM cripsumpedia_entry_tags et JOIN cripsumpedia_tags t ON t.id = et.tag_id WHERE et.entry_id = e.id AND t.slug = ?)';
        $types .= 's';
        $params[] = $r->get('tag');
    }
    if ($r->get('q') !== null) {
        $like = '%' . addcslashes((string)$r->get('q'), '\\%_') . '%';
        $where[] = '(e.title LIKE ? OR e.title_en LIKE ? OR e.description LIKE ? OR e.description_en LIKE ?)';
        $types .= 'ssss';
        array_push($params, $like, $like, $like, $like);
    }
    $where = implode(' AND ', $where);
    $order = ['recent' => 'e.updated_at DESC, e.id DESC', 'title' => 'e.title, e.id', 'popular' => 'e.views_count DESC, e.id DESC'][(string)$r->get('sort')];
    $total = api_value("SELECT COUNT(*) FROM cripsumpedia_entries e WHERE {$where}", $types, $params);
    $rows = api_rows("SELECT e.* FROM cripsumpedia_entries e WHERE {$where} ORDER BY {$order} LIMIT ? OFFSET ?", $types . 'ii', [...$params, $r->limit(), $r->offset()]);
    $tags = api_pedia_tags(array_column($rows, 'id'));

    return api_result(array_map(static fn(array $e): array => api_pedia_brief($e) + ['tags' => $tags[(int)$e['id']] ?? []], $rows), api_pagination($r->page(), $r->limit(), $total));
}

function api_pedia_get(ApiRequest $r): array
{
    api_pedia_ready();
    $type = (string)$r->get('type');
    $slug = (string)$r->get('slug');
    $e = api_row('SELECT e.* FROM cripsumpedia_entries e WHERE e.entry_type = ? AND e.slug = ? AND ' . api_pedia_where(), 'ss', [$type, $slug]);
    if (!$e && auth_table_exists(api_db(), 'cripsumpedia_slug_redirects')) {
        // Un indirizzo vecchio porta alla voce di oggi, come sul sito.
        $e = api_row('SELECT e.* FROM cripsumpedia_slug_redirects s JOIN cripsumpedia_entries e ON e.id = s.entry_id WHERE s.entry_type = ? AND s.old_slug = ? AND ' . api_pedia_where(), 'ss', [$type, $slug]);
    }
    if (!$e) {
        throw new ApiError('NOT_FOUND');
    }
    $id = (int)$e['id'];

    $relations = array_map(static fn(array $x): array => [
        'relation' => api_pedia_text($x, 'relation_label') ?: (string)$x['relation_type'],
        'type' => (string)$x['entry_type'], 'slug' => (string)$x['slug'], 'title' => api_pedia_text($x, 'title'),
    ], api_rows('SELECT r.relation_type, r.relation_label, r.relation_label_en, e.entry_type, e.slug, e.title, e.title_en
        FROM cripsumpedia_relations r JOIN cripsumpedia_entries e ON e.id = IF(r.source_entry_id = ?, r.target_entry_id, r.source_entry_id)
        WHERE (r.source_entry_id = ? OR (r.target_entry_id = ? AND r.is_bidirectional = 1)) AND ' . api_pedia_where() . ' ORDER BY r.weight DESC, e.title LIMIT 60', 'iii', [$id, $id, $id]));

    $user = null;
    if (!empty($e['profile_user_id'])) {
        $row = api_row('SELECT u.id, u.username, u.display_name, u.is_premium FROM utenti u WHERE u.id = ? AND ' . api_visible_sql('u', false), 'i', [(int)$e['profile_user_id']]);
        $user = $row ? api_user_brief($row) : null;
    }

    return api_result(api_pedia_brief($e) + [
        'tags' => api_pedia_tags([$id])[$id] ?? [],
        'aliases' => array_map(static fn(array $a): string => api_pedia_text($a, 'alias'), api_rows('SELECT alias, alias_en FROM cripsumpedia_aliases WHERE entry_id = ? ORDER BY id', 'i', [$id])),
        'quotes' => array_map(static fn(array $q): array => ['text' => api_pedia_text($q, 'quote_text'), 'speaker' => api_pedia_text($q, 'speaker') ?: null],
            api_rows('SELECT quote_text, quote_text_en, speaker, speaker_en FROM cripsumpedia_quotes WHERE entry_id = ? ORDER BY is_featured DESC, id', 'i', [$id])),
        'relations' => $relations,
        'user' => $user,
        'content_md' => api_pedia_text($e, 'content_md'),
        'banner_url' => api_url($e['banner_url']),
        'created_at' => api_date($e['created_at']),
    ]);
}

// ── Shitpost e Top Rimasti ──────────────────────────────────────────────────

/** I post approvati di chi non e' bannato e non si sta cancellando. */
function api_posts_query(string $type, array $where, string $types, array $params, string $order, int $limit, int $offset): array
{
    require_once __DIR__ . '/../community/community.php';
    cm_lang(api_lang());
    $db = api_db();
    $schema = cm_schema($db, $type);
    if (!$schema['ready']) {
        throw new ApiError('NOT_READY');
    }
    $meta = cv2_meta($type);
    $active = "(COALESCE(u.isBannato, 0) = 0 OR (u.banned_until IS NOT NULL AND u.banned_until <= NOW())) AND u.deletion_requested_at IS NULL";
    $where = implode(' AND ', array_merge(['p.approvato = 1', $active], $where));
    $score = $type === 'rimasto' ? 'COALESCE(p.reazioni, 0)' : ($schema['likes'] ? '(SELECT COUNT(*) FROM shitpost_likes sl WHERE sl.id_shitpost = p.id)' : '0');
    $comment = cm_comment_meta($type);
    $comments = $schema['comments'] ? "(SELECT COUNT(*) FROM `{$comment['table']}` c WHERE c.`{$comment['post']}` = p.id{$comment['scope']})" : '0';
    $col = static fn(bool $has, string $sql, string $else = 'NULL'): string => $has ? $sql : $else;

    $from = "FROM `{$meta['table']}` p JOIN utenti u ON u.id = p.id_utente WHERE {$where}";
    $total = api_value("SELECT COUNT(*) {$from}", $types, $params);
    $rows = api_rows("SELECT p.id, p.id_utente, p.titolo, p.descrizione, " . ($type === 'rimasto' ? 'p.motivazione' : 'NULL') . " AS extra_text, p.data_creazione, UNIX_TIMESTAMP(p.data_creazione) AS ts,
            p.approvato, p.`{$meta['mime']}` AS media_mime, (p.`{$meta['blob']}` IS NOT NULL) AS has_media,
            " . $col($schema['dims'], 'p.media_w, p.media_h, p.media_durata', 'NULL AS media_w, NULL AS media_h, NULL AS media_durata') . ',
            ' . $col($schema['poster'], '(p.anteprima IS NOT NULL)', '0') . ' AS has_poster, ' . $col($schema['extra'], 'p.media_extra', '0') . ' AS media_extra,
            ' . $col($schema['tag'], 'p.`tag`') . ' AS tag, ' . $col($schema['spoiler'], 'COALESCE(p.is_spoiler, 0)', '0') . " AS is_spoiler, 0 AS views,
            {$score} AS score, 0 AS trend, {$comments} AS comments_count, 0 AS user_liked, 0 AS user_saved,
            u.username, u.display_name, 'utente' AS ruolo, COALESCE(u.is_premium, 0) AS is_premium, (" . api_visible_sql('u', false) . ") AS author_visible
        {$from} ORDER BY {$order} LIMIT ? OFFSET ?", $types . 'ii', [...$params, $limit, $offset]);

    $posts = cm_shape_posts($db, $type, $rows, null);

    return [$total, array_map(static fn(array $p, array $row): array => api_post_view($type, $p, $row), $posts, $rows)];
}

function api_post_view(string $type, array $p, array $row): array
{
    return [
        'id' => (int)$p['id'],
        'type' => $type === 'rimasto' ? 'toprimasti' : 'shitpost',
        'title' => (string)$p['title'],
        'description' => (string)$p['description'],
        'reason' => $type === 'rimasto' ? (string)$p['extra'] : null,
        // Chi non mostra il profilo a tutti non esce nemmeno da qui.
        'author' => (int)$row['author_visible'] === 1 ? api_user_brief(['id' => $row['id_utente']] + $row) : null,
        'tags' => array_values($p['tags']),
        'spoiler' => (bool)$p['spoiler'],
        'score' => (int)$p['score'],
        'reactions' => $type === 'shitpost' ? (object)array_map('intval', (array)$p['reactions']) : (object)[],
        'comments' => (int)$p['comments'],
        'media' => array_map(static fn(array $m): array => [
            'kind' => (string)$m['kind'], 'width' => $m['w'], 'height' => $m['h'], 'duration' => $m['duration'], 'url' => api_url($m['url']), 'thumb_url' => api_url($m['thumb']),
        ], $p['media']),
        'created_at' => api_date($p['created']),
        'url' => api_url($p['url']),
    ];
}

function api_posts_type(string $type): string
{
    return $type === 'toprimasti' ? 'rimasto' : 'shitpost';
}

function api_posts_list(ApiRequest $r): array
{
    require_once __DIR__ . '/../community/community.php';
    $type = api_posts_type((string)$r->get('type'));
    $schema = cm_schema(api_db(), $type);
    $where = [];
    $types = '';
    $params = [];
    if ($schema['spoiler'] && $r->get('spoiler') !== true) {
        $where[] = 'COALESCE(p.is_spoiler, 0) = 0';
    }
    if ($r->get('tag') !== null && $schema['tag']) {
        $where[] = "FIND_IN_SET(?, REPLACE(LOWER(COALESCE(p.`tag`, '')), ', ', ','))";
        $types .= 's';
        $params[] = cm_tag_clean((string)$r->get('tag'));
    }
    if ($r->get('q') !== null) {
        $like = '%' . addcslashes((string)$r->get('q'), '\\%_') . '%';
        $where[] = '(p.titolo LIKE ? OR p.descrizione LIKE ?)';
        $types .= 'ss';
        array_push($params, $like, $like);
    }
    $order = $r->get('sort') === 'top' ? 'score DESC, p.data_creazione DESC, p.id DESC' : 'p.data_creazione DESC, p.id DESC';
    [$total, $posts] = api_posts_query($type, $where, $types, $params, $order, $r->limit(), $r->offset());

    return api_result($posts, api_pagination($r->page(), $r->limit(), $total));
}

function api_posts_get(ApiRequest $r): array
{
    [, $posts] = api_posts_query(api_posts_type((string)$r->get('type')), ['p.id = ?'], 'i', [(int)$r->get('id')], 'p.id', 1, 0);
    if (!$posts) {
        throw new ApiError('NOT_FOUND');
    }

    return api_result($posts[0]);
}

// ── Team Ohpy ───────────────────────────────────────────────────────────────

/** La squadra come si presenta sul sito, senza i nomi veri e senza chi e' nascosto. */
function api_esports_ohpy(ApiRequest $r): array
{
    require_once __DIR__ . '/../esports/esports.php';
    $db = api_db();
    $row = esports_ready($db) ? esports_team_row($db) : null;
    if (!$row) {
        throw new ApiError('NOT_READY');
    }
    $lang = api_lang();
    $team = esports_team_view($row, $lang);
    $states = $team['show_ex'] ? ['titolare', 'riserva', 'staff', 'ex'] : ['titolare', 'riserva', 'staff'];
    $label = ['titolare' => 'starter', 'riserva' => 'sub', 'staff' => 'staff', 'ex' => 'former'];

    $players = [];
    foreach (esports_player_rows($db, $team['id']) as $x) {
        $p = esports_player_view($x, $lang);
        if (!in_array($p['state'], $states, true)) {
            continue;
        }
        $players[] = [
            'slug' => $p['slug'], 'nickname' => $p['nickname'], 'status' => $label[$p['state']], 'role' => ['key' => $p['role_key'], 'name' => $p['role_label']],
            'country' => $p['country'] ?: null, 'photo_url' => api_url($p['photo']), 'tagline' => $p['tagline'] ?: null,
            'premier' => $p['premier']['value'] ?? null,
            'faceit' => $p['faceit'] ? ['level' => $p['faceit']['level'], 'elo' => $p['faceit']['elo']] : null,
            'stats' => array_map(static fn(array $s): array => ['label' => $s['label'], 'value' => $s['value']], $p['stats']),
            'url' => api_url($p['url']),
        ];
    }

    return api_result([
        'name' => $team['name'], 'game' => $team['game'], 'tagline' => $team['tagline'] ?: null, 'description' => $team['description'] ?: null,
        'logo_url' => api_url($team['logo']), 'cover_url' => api_url($team['cover']), 'accent_color' => $team['accent'],
        'socials' => array_map(static fn(array $s): array => ['network' => (string)$s['key'], 'url' => (string)$s['url']], $team['socials']),
        'palmares' => array_values(array_map(static fn(array $x): array => [
            'tournament' => (string)$x['tournament'], 'placement' => (string)$x['placement'] ?: null, 'date' => (string)$x['date_iso'] ?: null, 'url' => (string)$x['link'] ?: null,
        ], $team['palmares'])),
        'players' => $players,
        'url' => api_url($team['url']),
    ]);
}

// ── Novita' ─────────────────────────────────────────────────────────────────

function api_news_list(ApiRequest $r): array
{
    require_once __DIR__ . '/../news.php';
    if (!auth_table_exists(api_db(), 'cripsum_news')) {
        throw new ApiError('NOT_READY');
    }
    $where = 'visibile = 1';
    $total = api_value("SELECT COUNT(*) FROM cripsum_news WHERE {$where}");
    $rows = api_rows("SELECT * FROM cripsum_news WHERE {$where} ORDER BY data_news DESC, id DESC LIMIT ? OFFSET ?", 'ii', [$r->limit(), $r->offset()]);
    $text = static fn(array $n, string $f): string => (string)(api_lang() === 'en' && trim((string)($n[$f . '_en'] ?? '')) !== '' ? $n[$f . '_en'] : ($n[$f] ?? ''));

    return api_result(array_map(static fn(array $n): array => [
        'id' => (int)$n['id'],
        'version' => $n['versione'] ?: null,
        'title' => $text($n, 'titolo'),
        'tag' => $text($n, 'tag') ?: null,
        // Lo stesso filtro della pagina: HTML di pochi tag, mai script.
        'content_html' => cripsum_news_clean_html($text($n, 'contenuto')),
        'image_url' => !empty($n['immagine']) && ($img = cripsum_news_image((string)$n['immagine'])) !== null ? api_url($img) : null,
        'pinned' => (int)$n['pinned'] === 1,
        'date' => (string)$n['data_news'],
    ], $rows), api_pagination($r->page(), $r->limit(), $total));
}
