<?php
declare(strict_types=1);

/**
 * API pubbliche v1 — personaggi, Lootbox e inventari.
 *
 * Un personaggio «visibile» esce intero, di uno «segreto» si sanno solo
 * rarita' e categoria, uno «nascosto» non esiste. Vale per il catalogo e per
 * gli inventari degli altri; i propri (token) si vedono tutti.
 */

require_once __DIR__ . '/core.php';
api_db();
require_once __DIR__ . '/../gacha/banners.php';
require_once __DIR__ . '/../gacha/public.php';

function api_rarity(?string $value): array
{
    $key = gacha_rarity_key($value) ?: 'comune';

    return ['key' => $key, 'label' => gacha_rarity_label($key, api_lang()), 'color' => gacha_rarity_defs()[$key]['color']];
}

function api_category(?string $name): ?array
{
    if ($name === null || trim($name) === '') {
        return null;
    }
    foreach (gacha_categories(api_db()) as $c) {
        if (mb_strtolower((string)$c['nome'], 'UTF-8') === mb_strtolower($name, 'UTF-8')) {
            return ['key' => (string)$c['slug'], 'name' => api_lang() === 'en' && !empty($c['nome_en']) ? (string)$c['nome_en'] : (string)$c['nome']];
        }
    }

    return ['key' => gacha_slugify($name), 'name' => $name];
}

/** Un personaggio come si puo' mostrare. $full: lo vede chi lo possiede. */
function api_character(array $c, bool $full = false): ?array
{
    if (!$full && $c['catalogo'] === 'nascosto') {
        return null;
    }
    $hidden = !$full && $c['catalogo'] === 'segreto';

    return [
        'id' => (int)$c['id'],
        'name' => $hidden ? null : $c['nome'],
        'rarity' => api_rarity($c['rarita']),
        'category' => api_category($c['categoria']),
        'limited' => $c['limitato'],
        'secret' => $hidden,
        'image_url' => $hidden ? null : api_url(gacha_media($c['img_url'])),
    ];
}

/** La scheda intera di un personaggio del catalogo. */
function api_character_sheet(array $c): ?array
{
    $base = api_character($c);
    if ($base === null) {
        return null;
    }
    $hidden = $base['secret'];
    $en = api_lang() === 'en';

    return $base + [
        'description' => $hidden ? null : (gacha_text($c, 'descrizione', api_lang()) ?? ''),
        'traits_text' => $hidden ? null : (gacha_text($c, 'caratteristiche', api_lang()) ?? ''),
        'role' => $hidden ? null : ($c['ruolo'] ?: null),
        'in_standard_pool' => $c['in_pool_standard'],
        'added_at' => $hidden ? null : api_date($c['aggiunto_il']),
    ];
}

/** I personaggi che il catalogo mostra (interi o come «???»). */
function api_catalog(): array
{
    return array_filter(gacha_characters(api_db()), static fn(array $c): bool => $c['catalogo'] !== 'nascosto');
}

// ── Lootbox di un utente ────────────────────────────────────────────────────

function api_gacha_stats(int $userId, bool $owner, bool $showcase): array
{
    require_once __DIR__ . '/../profile_helpers.php';

    $chars = gacha_characters(api_db());
    $catalog = api_catalog();
    $boxes = cripsum_boxes_sql(api_db());
    $rows = api_rows("SELECT personaggio_id, `quantità` AS copie, livello, preferito, {$boxes} AS aperte FROM utenti_personaggi WHERE utente_id = ?", 'i', [$userId]);

    $rarities = [];
    foreach (gacha_rarity_keys() as $key) {
        $rarities[$key] = ['rarity' => api_rarity($key), 'unique' => 0, 'available' => 0, 'copies' => 0];
    }
    foreach ($catalog as $c) {
        $rarities[$c['rarita']]['available']++;
    }

    $pulls = 0;
    $unique = 0;
    $favorites = [];
    foreach ($rows as $row) {
        $pulls += (int)$row['aperte'];
        $c = $chars[(int)$row['personaggio_id']] ?? null;
        if (!$c || (!$owner && $c['catalogo'] === 'nascosto')) {
            continue;
        }
        if ($c['catalogo'] !== 'nascosto') {
            $unique++;
            $rarities[$c['rarita']]['unique']++;
            $rarities[$c['rarita']]['copies'] += (int)$row['copie'];
        }
        if ((int)$row['preferito'] === 1) {
            $view = api_character($c, $owner);
            if ($view) {
                $favorites[] = $view + ['level' => (int)$row['livello']];
            }
        }
    }

    $shown = [];
    if ($showcase) {
        foreach (profile_list_displayed_characters(api_db(), $userId) as $p) {
            $c = $chars[(int)$p['id']] ?? null;
            $view = $c ? api_character($c, $owner) : null;
            if ($view) {
                $shown[] = $view;
            }
        }
    }

    $fifty = api_row('SELECT SUM(esito_50_50 = 1) AS won, SUM(esito_50_50 = 0) AS lost FROM gacha_pull_history WHERE utente_id = ? AND esito_50_50 IS NOT NULL', 'i', [$userId]);
    $won = (int)($fifty['won'] ?? 0);
    $lost = (int)($fifty['lost'] ?? 0);
    $available = count($catalog);

    return [
        'pulls' => $pulls,
        'unique' => $unique,
        'available' => $available,
        'completion' => $available > 0 ? round($unique / $available * 100, 1) : 0.0,
        'by_rarity' => array_values(array_reverse($rarities)),
        'fifty_fifty' => ['won' => $won, 'lost' => $lost, 'winrate' => $won + $lost > 0 ? round($won / ($won + $lost) * 100, 1) : null],
        'favorites' => array_slice($favorites, 0, 24),
        'showcase' => $shown,
    ];
}

function api_inventory(ApiRequest $r, int $userId, bool $owner): array
{
    $chars = gacha_characters(api_db());
    $boxes = cripsum_boxes_sql(api_db());
    $items = [];
    foreach (api_rows("SELECT personaggio_id, `quantità` AS copie, livello, preferito, data, {$boxes} AS aperte FROM utenti_personaggi WHERE utente_id = ?", 'i', [$userId]) as $row) {
        $c = $chars[(int)$row['personaggio_id']] ?? null;
        $view = $c ? api_character($c, $owner) : null;
        if (!$view) {
            continue;
        }
        if ($r->get('rarity') !== null && $view['rarity']['key'] !== $r->get('rarity')) {
            continue;
        }
        if ($r->get('category') !== null && ($view['category']['key'] ?? '') !== $r->get('category')) {
            continue;
        }
        $items[] = [
            'character' => $view,
            'copies' => (int)$row['copie'],
            'opened' => (int)$row['aperte'],
            'level' => (int)$row['livello'],
            'favorite' => (int)$row['preferito'] === 1,
            'obtained_at' => api_date($row['data']),
        ];
    }

    $rank = array_flip(gacha_rarity_keys());
    $by = [
        'rarity' => static fn($a, $b) => [$rank[$b['character']['rarity']['key']], (string)$a['character']['name'], $a['character']['id']] <=> [$rank[$a['character']['rarity']['key']], (string)$b['character']['name'], $b['character']['id']],
        'recent' => static fn($a, $b) => [(string)$b['obtained_at'], $b['character']['id']] <=> [(string)$a['obtained_at'], $a['character']['id']],
        'name' => static fn($a, $b) => [mb_strtolower((string)($a['character']['name'] ?? '~')), $a['character']['id']] <=> [mb_strtolower((string)($b['character']['name'] ?? '~')), $b['character']['id']],
        'level' => static fn($a, $b) => [$b['level'], $a['character']['id']] <=> [$a['level'], $b['character']['id']],
        'copies' => static fn($a, $b) => [$b['copies'], $a['character']['id']] <=> [$a['copies'], $b['character']['id']],
    ];
    usort($items, $by[(string)$r->get('sort')]);

    return api_result(array_slice($items, $r->offset(), $r->limit()), api_pagination($r->page(), $r->limit(), count($items)));
}

// ── Catalogo ────────────────────────────────────────────────────────────────

function api_characters_list(ApiRequest $r): array
{
    $q = mb_strtolower((string)$r->get('q'), 'UTF-8');
    $items = [];
    foreach (api_catalog() as $c) {
        $view = api_character($c);
        if ($r->get('rarity') !== null && $view['rarity']['key'] !== $r->get('rarity')) {
            continue;
        }
        if ($r->get('category') !== null && ($view['category']['key'] ?? '') !== $r->get('category')) {
            continue;
        }
        if ($r->get('limited') !== null && $view['limited'] !== $r->get('limited')) {
            continue;
        }
        if ($q !== '' && ($view['secret'] || !str_contains(mb_strtolower((string)$view['name'], 'UTF-8'), $q))) {
            continue;
        }
        $items[] = $view;
    }

    return api_result(array_slice($items, $r->offset(), $r->limit()), api_pagination($r->page(), $r->limit(), count($items)));
}

function api_characters_get(ApiRequest $r): array
{
    $c = gacha_characters(api_db())[(int)$r->get('id')] ?? null;
    $sheet = $c ? api_character_sheet($c) : null;
    if (!$sheet) {
        throw new ApiError('NOT_FOUND');
    }
    $owners = api_value('SELECT COUNT(*) FROM utenti_personaggi WHERE personaggio_id = ?', 'i', [(int)$c['id']]);
    $players = api_value('SELECT COUNT(DISTINCT utente_id) FROM utenti_personaggi');

    return api_result($sheet + [
        'owners' => $owners,
        // Sotto i dieci giocatori una percentuale non dice niente.
        'owned_by' => $players >= 10 ? round($owners / $players * 100, 1) : null,
    ]);
}

function api_characters_categories(ApiRequest $r): array
{
    $count = [];
    foreach (api_catalog() as $c) {
        $key = api_category($c['categoria'])['key'] ?? '';
        $count[$key] = ($count[$key] ?? 0) + 1;
    }
    $out = [];
    foreach (gacha_categories(api_db()) as $c) {
        $key = (string)$c['slug'];
        if (($count[$key] ?? 0) > 0) {
            $out[] = ['key' => $key, 'name' => api_lang() === 'en' && !empty($c['nome_en']) ? (string)$c['nome_en'] : (string)$c['nome'], 'color' => $c['colore'] ?: null, 'characters' => $count[$key]];
        }
    }

    return api_result($out);
}

function api_characters_rarities(ApiRequest $r): array
{
    $count = array_count_values(array_column(api_catalog(), 'rarita'));
    $out = [];
    foreach (array_reverse(gacha_rarity_defs(), true) as $key => $def) {
        $out[] = api_rarity($key) + ['weight' => (float)$def['peso'], 'tier' => (int)$def['fascia'], 'characters' => (int)($count[$key] ?? 0)];
    }

    return api_result($out);
}

// ── Banner ──────────────────────────────────────────────────────────────────

const API_BANNER_STATUS = ['attivo' => 'active', 'prossimamente' => 'upcoming', 'scaduto' => 'ended'];

/** I banner che il sito annuncia. Bozze e programmati non annunciati non escono mai. */
function api_banners(): array
{
    $out = [];
    foreach (gacha_banners(api_db()) as $banner) {
        $status = API_BANNER_STATUS[gacha_banner_status($banner)] ?? null;
        if ($status !== null) {
            $out[] = [$banner, $status];
        }
    }

    return $out;
}

function api_banner_view(array $banner, string $status): array
{
    $p = gacha_banner_public(api_db(), $banner, api_lang(), []);
    $chars = gacha_characters(api_db());

    return [
        'key' => (string)$p['key'],
        'type' => (string)$p['tipo'],
        'status' => $status,
        'name' => (string)$p['nome'],
        'description' => (string)$p['descrizione'],
        'cost' => ['godos' => (int)$p['costo'], 'shards' => (int)$p['costo_shards']],
        'premium_only' => (bool)$p['solo_premium'],
        // I featured sono annunciati: si vedono anche se nel catalogo sono segreti.
        'featured' => array_values(array_map(static fn(array $f): array => [
            'id' => (int)$f['id'], 'name' => (string)$f['nome'], 'rarity' => api_rarity($f['rarita']), 'limited' => (bool)$f['limitato'],
            'category' => api_category($chars[(int)$f['id']]['categoria'] ?? null), 'image_url' => api_url($f['img']),
        ], $p['featured'])),
        'pool_size' => (int)$p['pool_count'],
        'pity' => ['group' => (string)$p['pity_gruppo'], 'soft' => $p['pity']['soft'], 'hard' => $p['pity']['hard'], 'threshold' => api_rarity($p['pity']['soglia']), 'shared' => (bool)$p['pity']['condiviso']],
        'multi_guarantee' => (bool)$p['garanzia_multi'],
        'image_url' => api_url($p['arte']),
        'color' => $p['colore'] ?: null,
        'starts_at' => $p['data_inizio'],
        'ends_at' => $p['data_fine'],
    ];
}

function api_banners_list(ApiRequest $r): array
{
    $want = (string)$r->get('status');
    $out = [];
    foreach (api_banners() as [$banner, $status]) {
        if ($want === $status || ($want === 'current' && $status !== 'ended') || $want === 'all') {
            $out[] = api_banner_view($banner, $status);
        }
    }

    return api_result($out);
}

/** Un banner con le probabilita' vere, le stesse della modale della Lootbox. */
function api_banners_get(ApiRequest $r): array
{
    foreach (api_banners() as [$banner, $status]) {
        if ((string)$banner['key'] !== (string)$r->get('key')) {
            continue;
        }
        $d = gacha_banner_details(api_db(), $banner, 0, api_lang());

        return api_result(api_banner_view($banner, $status) + [
            'rates' => array_map(static fn(array $x): array => ['rarity' => api_rarity($x['rarita']), 'chance' => (float)$x['prob'], 'characters' => (int)$x['count']], $d['rarita']),
            'featured_share' => $d['pity']['quota'] === null ? null : (float)$d['pity']['quota'],
            'featured_within' => $d['pity']['featured_entro'] === null ? null : (int)$d['pity']['featured_entro'],
            'pool' => array_map(static fn(array $x): array => [
                'id' => $x['id'] === null ? null : (int)$x['id'],
                'name' => $x['id'] === null ? null : (string)$x['nome'],
                'rarity' => api_rarity($x['rarita']),
                'featured' => (bool)$x['featured'],
                'chance' => (float)$x['prob'],
            ], $d['pool']),
        ]);
    }

    throw new ApiError('NOT_FOUND');
}

/** Cosa c'e' in corso adesso, tutto insieme. */
function api_gacha_events(ApiRequest $r): array
{
    require_once __DIR__ . '/duels.php';

    $active = [];
    $upcoming = [];
    foreach (api_banners() as [$banner, $status]) {
        if ($banner['tipo'] === 'standard' || $status === 'ended') {
            continue;
        }
        $view = api_banner_view($banner, $status);
        $short = ['key' => $view['key'], 'name' => $view['name'], 'starts_at' => $view['starts_at'], 'ends_at' => $view['ends_at'], 'featured' => $view['featured'], 'image_url' => $view['image_url']];
        if ($status === 'active') {
            $active[] = $short;
        } else {
            $upcoming[] = $short;
        }
    }

    return api_result([
        'active_banners' => $active,
        'upcoming_banners' => $upcoming,
        'duel_season' => api_season_view(),
        'daily_challenge' => api_daily_brief(),
    ]);
}
