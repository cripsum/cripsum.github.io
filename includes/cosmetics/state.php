<?php

declare(strict_types=1);

/**
 * Shop Godos — lo stato completo per la pagina, uguale per l'API
 * (api/cosmetics/state.php) e per la pagina /it/shop, che lo mette gia'
 * nell'HTML: cosi' la pagina si apre senza una seconda richiesta e le due
 * strade non possono dire cose diverse.
 */

require_once __DIR__ . '/loadout.php';
require_once __DIR__ . '/rewards.php';

/** Il guardaroba come lo vede la pagina. */
function cosm_api_loadout_view(array $loadout): array
{
    return [
        'slots' => $loadout['slots'],
        'badges' => $loadout['badges'] ?? [],
        'badges_set' => (bool)($loadout['badges_set'] ?? !empty($loadout['badges'])),
        'site_badges' => $loadout['site_badges'] ?? null,
        'card_all' => (bool)($loadout['card_all'] ?? false),
        'set_id' => $loadout['set_id'],
        'render' => $loadout['render'],
    ];
}

/**
 * Immagine e colore dei badge che si vendono come pezzi (badge_id di
 * cosmetic_items): [badge_id => ['img' => …, 'color' => …]].
 */
function cosm_badge_art(mysqli $mysqli, array $items): array
{
    $ids = [];
    foreach ($items as $item) {
        if ($item['slot'] === 'badge' && $item['badge_id'] !== null) {
            $ids[(int)$item['badge_id']] = true;
        }
    }
    if (!$ids || !auth_table_exists($mysqli, 'custom_badges')) {
        return [];
    }
    $out = [];
    $list = implode(',', array_map('intval', array_keys($ids)));
    $icon = auth_column_exists($mysqli, 'custom_badges', 'icon') ? 'icon' : 'NULL';
    $res = $mysqli->query("SELECT id, image_url, color, badge_type, $icon AS icon FROM custom_badges WHERE id IN ($list)");
    while ($res && ($row = $res->fetch_assoc())) {
        $color = preg_match('/^#[0-9a-f]{6}$/i', (string)$row['color']) ? strtolower((string)$row['color']) : null;
        $out[(int)$row['id']] = ['img' => cosm_badge_image($row['image_url'], (int)$row['id'], $row['icon'], $row['badge_type']), 'color' => $color];
    }
    return $out;
}

/**
 * Tutto quello che serve alla pagina. $user: id, soldi, shards, staff.
 *   week      lunedi' della vetrina, fine (timestamp e ISO), secondi rimasti
 *   balance   Godos e Shards
 *   rotation  Set e pezzi in vetrina (con lo sconto dell'affare), in ordine
 *   items     catalogo pubblico con l'offerta di adesso per ogni pezzo
 *   sets      i Set con il prezzo che scala sui pezzi mancanti
 *   loadout   cosa hai addosso, presets, badge che puoi mettere accanto al nome
 */
function cosm_state_payload(mysqli $mysqli, array $user, string $lang): array
{
    $now = time();
    $rotation = cosm_rotation_current($mysqli, $now);
    $items = cosm_items($mysqli);
    $sets = cosm_sets($mysqli);
    // I titoli-impresa gia' meritati arrivano qui, prima di leggere cosa si possiede.
    cosm_rewards_sync($mysqli, (int)$user['id']);
    $owned = cosm_owned($mysqli, (int)$user['id']);
    $lastItems = cosm_rotation_last_seen($mysqli, 'item', $rotation['week']);
    $lastSets = cosm_rotation_last_seen($mysqli, 'set', $rotation['week']);
    $settings = cosm_settings($mysqli);
    // Premium: lo sconto in piu' su ogni prezzo (impostazioni, sconto_premium).
    $isPremium = cosm_user_premium($mysqli, (int)$user['id']);
    $premiumPct = cosm_premium_setting($mysqli);
    $myPremium = $isPremium ? $premiumPct : 0;

    $visibleItems = [];
    $publicItems = [];
    foreach ($items as $item) {
        // I nascosti (active = 0) e gli archiviati arrivano solo se sono tuoi (guardaroba/editor).
        if (((int)$item['active'] !== 1 || $item['archived_at'] !== null) && empty($owned[$item['id']])) {
            continue;
        }
        $visibleItems[$item['id']] = $item;
        $publicItems[] = cosm_item_public($item, $sets, $owned, $rotation, $lang, $lastItems, $now, $myPremium);
    }
    $publicSets = [];
    foreach ($sets as $set) {
        if ((int)$set['active'] !== 1 || $set['archived_at'] !== null) {
            continue;
        }
        $publicSets[] = cosm_set_public($set, $items, $owned, $rotation, $lang, $lastSets, $now, $myPremium);
    }

    $loadout = cosm_loadout($mysqli, (int)$user['id']);

    return [
        'open' => cosm_shop_open($mysqli),
        'staff' => (bool)$user['staff'],
        'now' => $now,
        'week' => [
            'start' => $rotation['week'],
            'ends_at' => (int)$rotation['ends_at'],
            'ends_at_iso' => date('c', (int)$rotation['ends_at']),
            'seconds_left' => max(0, (int)$rotation['ends_at'] - $now),
            'mode' => $rotation['mode'],
        ],
        'balance' => ['godos' => (int)$user['soldi'], 'shards' => (int)$user['shards']],
        'rotation' => [
            'sets' => array_map(static fn(int $id, array $e): array => ['id' => $id, 'discount' => $e['discount']], array_keys($rotation['sets']), $rotation['sets']),
            'items' => array_map(static fn(int $id, array $e): array => ['id' => $id, 'discount' => $e['discount']], array_keys($rotation['items']), $rotation['items']),
        ],
        'deal_pct' => (int)$settings['affare_sconto'],
        // Premium: on = lo sconto e' gia' nei prezzi; altrimenti pct serve per dire quanto si risparmierebbe.
        'premium' => ['on' => $isPremium && $premiumPct > 0, 'pct' => $premiumPct],
        'items' => $publicItems,
        'sets' => $publicSets,
        'badge_art' => (object)cosm_badge_art($mysqli, $visibleItems),
        // Titoli-impresa: come si ottengono e quanto ti manca (includes/cosmetics/rewards.php).
        'earn' => (object)cosm_reward_cards($mysqli, $visibleItems, (int)$user['id'], $lang),
        // Musica dello shop (pannello › Impostazioni): null se spenta o senza brano.
        'music' => cosm_music_public($settings),
        'loadout' => cosm_api_loadout_view($loadout),
        'presets' => cosm_presets($mysqli, (int)$user['id']),
        'badges' => array_values(array_map(static fn(array $b): array => [
            'ref' => $b['ref'], 'kind' => $b['kind'], 'name' => $lang === 'en' ? $b['name_en'] : $b['name_it'],
            'it' => $b['name_it'], 'en' => $b['name_en'],
            'img' => $b['img'], 'icon' => $b['icon'], 'color' => $b['color'],
        ], cosm_badges_owned($mysqli, (int)$user['id']))),
        'badges_max' => COSM_NAME_BADGES_MAX,
        'site_badges_max' => COSM_SITE_BADGES_MAX,
        'presets_max' => COSM_PRESETS_MAX,
    ];
}

/** La musica dello shop per la pagina: indirizzo (con la data del file), titolo, volume di partenza. */
function cosm_music_public(array $settings): ?array
{
    $url = (string)($settings['musica_url'] ?? '');
    if ((string)($settings['musica_attiva'] ?? '0') !== '1' || !cosm_music_url_ok($url)) {
        return null;
    }
    return [
        'url' => $url . '?v=' . (int)@filemtime(__DIR__ . '/../..' . $url),
        'title' => (string)($settings['musica_titolo'] ?? ''),
        'volume' => max(0, min(100, (int)($settings['musica_volume'] ?? 30))),
    ];
}
