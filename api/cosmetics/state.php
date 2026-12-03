<?php
/**
 * Shop Godos — tutto quello che serve alla pagina in una richiesta.
 *
 * GET ?lang=it|en
 *   week      lunedi' della vetrina, fine (timestamp e ISO), secondi rimasti
 *   balance   Godos e Shards
 *   rotation  Set e pezzi in vetrina (con lo sconto dell'affare)
 *   items     catalogo pubblico con l'offerta di adesso per ogni pezzo
 *   sets      i Set con il prezzo che scala sui pezzi mancanti
 *   loadout   cosa hai addosso (pezzi e badge accanto al nome), presets
 *   badges    i badge che puoi mettere accanto al nome
 *
 * Solo per chi e' collegato; finche' lo shop e' chiuso, solo lo staff.
 */
require_once __DIR__ . '/../../includes/cosmetics/api.php';

[$mysqli, $user, , $lang] = cosm_api_begin('GET');

cosm_api_run($lang, static function () use ($mysqli, $user, $lang): array {
    $now = time();
    $rotation = cosm_rotation_current($mysqli, $now);
    $items = cosm_items($mysqli);
    $sets = cosm_sets($mysqli);
    $owned = cosm_owned($mysqli, $user['id']);
    $lastItems = cosm_rotation_last_seen($mysqli, 'item', $rotation['week']);
    $lastSets = cosm_rotation_last_seen($mysqli, 'set', $rotation['week']);
    $settings = cosm_settings($mysqli);

    $publicItems = [];
    foreach ($items as $item) {
        // Gli archiviati si vedono solo se sono tuoi (guardaroba).
        if ($item['archived_at'] !== null && empty($owned[$item['id']])) {
            continue;
        }
        $publicItems[] = cosm_item_public($item, $sets, $owned, $rotation, $lang, $lastItems, $now);
    }
    $publicSets = [];
    foreach ($sets as $set) {
        if ($set['archived_at'] !== null) {
            continue;
        }
        $publicSets[] = cosm_set_public($set, $items, $owned, $rotation, $lang, $lastSets, $now);
    }

    $loadout = cosm_loadout($mysqli, $user['id']);

    return [
        'open' => cosm_shop_open($mysqli),
        'staff' => $user['staff'],
        'week' => [
            'start' => $rotation['week'],
            'ends_at' => (int)$rotation['ends_at'],
            'ends_at_iso' => date('c', (int)$rotation['ends_at']),
            'seconds_left' => max(0, (int)$rotation['ends_at'] - $now),
            'mode' => $rotation['mode'],
        ],
        'balance' => ['godos' => $user['soldi'], 'shards' => $user['shards']],
        'rotation' => [
            'sets' => array_map(static fn(int $id, array $e): array => ['id' => $id, 'discount' => $e['discount']], array_keys($rotation['sets']), $rotation['sets']),
            'items' => array_map(static fn(int $id, array $e): array => ['id' => $id, 'discount' => $e['discount']], array_keys($rotation['items']), $rotation['items']),
        ],
        'deal_pct' => (int)$settings['affare_sconto'],
        'items' => $publicItems,
        'sets' => $publicSets,
        'loadout' => cosm_api_loadout_view($loadout),
        'presets' => cosm_presets($mysqli, $user['id']),
        'badges' => array_values(array_map(static fn(array $b): array => [
            'ref' => $b['ref'], 'kind' => $b['kind'], 'name' => $lang === 'en' ? $b['name_en'] : $b['name_it'],
            'img' => $b['img'], 'icon' => $b['icon'], 'color' => $b['color'],
        ], cosm_badges_owned($mysqli, $user['id']))),
        'badges_max' => COSM_NAME_BADGES_MAX,
        'presets_max' => COSM_PRESETS_MAX,
    ];
});
