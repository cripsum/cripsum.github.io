<?php

declare(strict_types=1);

/**
 * Shop Godos — il guardaroba: cosa ha addosso ogni utente, i preset e il
 * «render», cioe' la descrizione corta del look che chat, classifiche,
 * scheda utente e profilo disegnano senza altre query.
 *
 * Equipaggiare non passa da «Pubblica» dell'editor: vale subito (piano D7).
 * Si possono equipaggiare solo pezzi propri (user_cosmetics); un pezzo
 * archiviato o tolto dalla vendita resta usabile da chi lo ha.
 *
 * Badge accanto al nome (R9): fino a COSM_NAME_BADGES_MAX badge scelti fra
 * quelli che la persona ha (badge personalizzati e achievement sbloccati),
 * sul profilo nel posto scelto nell'editor (accanto al nome, sotto lo
 * username o sotto la bio). Fra questi, fino a COSM_SITE_BADGES_MAX scelti a
 * parte si vedono anche nel resto del sito (chat, classifiche, scheda utente).
 * Riferimenti: 'c:<id custom_badges>' e 'a:<id achievement>'.
 * name_badges NULL = mai scelti: il profilo mostra i badge della card come
 * prima di R9 e il resto del sito niente. site_badges NULL = i primi 3 dei
 * badge accanto al nome (com'era quando erano al massimo 3).
 *
 * Tema della card (card_theme_all): 0 = solo sulla card principale del
 * profilo, 1 = anche sulle altre (statistiche e sezioni). Riguarda solo il
 * profilo; la scelta resta salvata anche quando non c'e' un tema addosso.
 */

require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/purchase.php';
require_once __DIR__ . '/../badge_art.php';

const COSM_PRESETS_MAX = 10;
const COSM_NAME_BADGES_MAX = 8;
const COSM_SITE_BADGES_MAX = 3;

/** Cosa ha addosso: slots [slot => item_id|null], badges, set_id e render. */
function cosm_loadout(mysqli $mysqli, int $userId): array
{
    $slots = array_fill_keys(array_keys(COSM_RENDER_KEYS), null);
    $row = cosm_row($mysqli, 'SELECT * FROM user_cosmetic_loadout WHERE user_id = ? LIMIT 1', 'i', [$userId]);
    if ($row) {
        foreach (COSM_SLOTS as $slot => $column) {
            if ($column !== null && array_key_exists($column, $row)) {
                $slots[$slot] = $row[$column] !== null ? (int)$row[$column] : null;
            }
        }
    }
    $badges = $row && !empty($row['name_badges']) ? json_decode((string)$row['name_badges'], true) : [];
    $site = $row && isset($row['site_badges']) ? json_decode((string)$row['site_badges'], true) : null;
    return [
        'slots' => $slots,
        'badges' => is_array($badges) ? cosm_badge_refs_clean($badges, false) : [],
        'badges_set' => $row !== null && $row['name_badges'] !== null,
        'site_badges' => is_array($site) ? cosm_badge_refs_clean($site, false, COSM_SITE_BADGES_MAX) : null,
        'card_all' => $row !== null && !empty($row['card_theme_all']),
        'set_id' => $row && $row['set_id'] !== null ? (int)$row['set_id'] : null,
        'render' => $row && $row['render'] !== null ? json_decode((string)$row['render'], true) : null,
    ];
}

/** Il Set i cui pezzi sono tutti addosso (la Risonanza), o null. */
function cosm_loadout_set(array $slots, array $items, array $sets): ?int
{
    $worn = array_filter($slots);
    foreach ($sets as $set) {
        if (!$set['pieces']) {
            continue;
        }
        // Per ogni tipo che il Set ha, quello che indossi in quel tipo e' uno dei suoi pezzi (un bundle puo' avere piu'
        // pezzi dello stesso tipo e badge: i badge non si indossano e non contano). La sleeve di GODO! nemmeno:
        // si vede solo al tavolo, e la Risonanza e' il look del profilo.
        $bySlot = [];
        foreach ($set['pieces'] as $id) {
            $slot = $items[$id]['slot'] ?? null;
            if ($slot !== null && $slot !== 'card_sleeve' && cosm_slot_equippable($slot)) {
                $bySlot[$slot][] = (int)$id;
            }
        }
        $all = (bool)$bySlot;
        foreach ($bySlot as $slot => $ids) {
            if (!in_array((int)($worn[$slot] ?? 0), $ids, true)) {
                $all = false;
                break;
            }
        }
        if ($all) {
            return (int)$set['id'];
        }
    }
    return null;
}

/* ── Badge accanto al nome ────────────────────────────────────────────── */

/**
 * Riferimenti ripuliti: formato giusto, senza doppioni, al massimo $max.
 * Con $strict lancia se ce ne sono troppi o malformati.
 */
function cosm_badge_refs_clean(array $refs, bool $strict = true, int $max = COSM_NAME_BADGES_MAX): array
{
    $out = [];
    foreach ($refs as $ref) {
        $ref = strtolower(trim((string)$ref));
        if (!preg_match('/^[ca]:[1-9][0-9]{0,9}$/', $ref)) {
            if ($strict) {
                throw new CosmError('richiesta', 400);
            }
            continue;
        }
        $out[$ref] = true;
    }
    $out = array_keys($out);
    if (count($out) > $max) {
        if ($strict) {
            throw new CosmError('badge_troppi', 400, ['n' => $max]);
        }
        $out = array_slice($out, 0, $max);
    }
    return $out;
}

/** L'indirizzo di un'immagine di badge come la usa il profilo (sotto /img/ o assoluto). */
function cosm_badge_image(?string $url, int $customId = 0, ?string $icon = null, ?string $type = null): ?string
{
    $url = badge_art_image($customId, $url, $icon, $type);
    if ($url === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $url)) {
        return $url;
    }
    return '/img/' . ltrim($url, '/');
}

/**
 * I badge che una persona puo' mettere accanto al nome: i badge
 * personalizzati che ha e gli achievement che ha sbloccato.
 * [ref => ['ref','kind','id','name_it','name_en','img','color','icon']]
 */
function cosm_badges_owned(mysqli $mysqli, int $userId): array
{
    $out = [];
    if (auth_table_exists($mysqli, 'user_custom_badges') && auth_table_exists($mysqli, 'custom_badges')) {
        $icon = auth_column_exists($mysqli, 'custom_badges', 'icon') ? 'cb.icon' : 'NULL';
        foreach (cosm_rows($mysqli, "SELECT cb.id, cb.name, cb.name_en, cb.image_url, cb.color, cb.badge_type, $icon AS icon
            FROM user_custom_badges ub JOIN custom_badges cb ON cb.id = ub.badge_id
            WHERE ub.utente_id = ? ORDER BY ub.badge_id ASC", 'i', [$userId]) as $row) {
            $ref = 'c:' . (int)$row['id'];
            $out[$ref] = [
                'ref' => $ref, 'kind' => 'custom', 'id' => (int)$row['id'],
                'name_it' => (string)$row['name'], 'name_en' => trim((string)$row['name_en']) !== '' ? (string)$row['name_en'] : (string)$row['name'],
                'img' => cosm_badge_image($row['image_url'], (int)$row['id'], $row['icon'], $row['badge_type']), 'color' => $row['color'] ?: null, 'icon' => $row['icon'] ?: null,
            ];
        }
    }
    if (auth_table_exists($mysqli, 'utenti_achievement') && auth_table_exists($mysqli, 'achievement')) {
        foreach (cosm_rows($mysqli, 'SELECT a.id, a.nome, a.nome_en, a.img_url
            FROM utenti_achievement ua JOIN achievement a ON a.id = ua.achievement_id
            WHERE ua.utente_id = ? ORDER BY a.id ASC', 'i', [$userId]) as $row) {
            $ref = 'a:' . (int)$row['id'];
            $out[$ref] = [
                'ref' => $ref, 'kind' => 'achievement', 'id' => (int)$row['id'],
                'name_it' => (string)$row['nome'], 'name_en' => trim((string)$row['nome_en']) !== '' ? (string)$row['nome_en'] : (string)$row['nome'],
                'img' => cosm_badge_image($row['img_url']), 'color' => null, 'icon' => null,
            ];
        }
    }
    return $out;
}

/**
 * Sceglie i badge accanto al nome (fino a 8) e, se $siteRefs non e' null,
 * quali di questi si vedono nel resto del sito (fino a 3). Con $siteRefs null
 * quelli del resto del sito restano, tolti quelli che non sono piu' accanto al nome.
 */
function cosm_equip_badges(mysqli $mysqli, int $userId, array $refs, ?array $siteRefs = null): array
{
    $refs = cosm_badge_refs_clean($refs);
    $owned = cosm_badges_owned($mysqli, $userId);
    foreach ($refs as $ref) {
        if (!isset($owned[$ref])) {
            throw new CosmError('badge_non_tuo', 403);
        }
    }
    if ($siteRefs !== null) {
        $siteRefs = cosm_badge_refs_clean($siteRefs, true, COSM_SITE_BADGES_MAX);
        foreach ($siteRefs as $ref) {
            if (!in_array($ref, $refs, true)) {
                throw new CosmError('richiesta', 400);
            }
        }
    }
    $current = cosm_loadout($mysqli, $userId);
    return cosm_loadout_save($mysqli, $userId, $current['slots'], $refs, $owned, $siteRefs);
}

/** Una voce di badge del render (la stessa forma per «b» e «pb»). */
function cosm_render_badge(array $b): array
{
    $entry = ['k' => $b['kind'] === 'custom' ? 'c' : 'a', 'i' => (int)$b['id'], 'it' => $b['name_it'], 'en' => $b['name_en']];
    if (!empty($b['img'])) {
        $entry['img'] = $b['img'];
    } elseif (!empty($b['icon'])) {
        $entry['ic'] = preg_replace('/[^a-z0-9 -]/i', '', (string)$b['icon']);
    }
    if (!empty($b['color']) && preg_match('/^#[0-9a-f]{6}$/i', (string)$b['color'])) {
        $entry['c'] = strtolower((string)$b['color']);
    }
    return $entry;
}

/* ── Render ───────────────────────────────────────────────────────────── */

/**
 * Il render di un look: null se non c'e' niente. «b» = i badge del resto del
 * sito (fino a 3); con $badgesChosen anche «pc» (badge accanto al nome scelti)
 * e «pb» (quelli del profilo, fino a 8). $siteInfo null = i primi 3 di $badgeInfo.
 * $cardAll: «ka» = il tema della card va su tutte le card del profilo.
 * Forma (piano § 8):
 * {"v":1,"s":"eclissi","m":"eclissi",
 *  "f":{"i":12,"t":"eclissi","p":"#0b0b0c,#ffd98a","r":"mitico"},
 *  "ti":{"i":15,"t":"corona","r":"epico","it":"Ombra del Sole","en":"Shadow of the Sun"},
 *  "b":[{"k":"c","i":4,"it":"…","en":"…","img":"/img/…","c":"#ffd98a"}], …}
 */
function cosm_render_build(array $slots, array $items, array $sets, ?int $setId, array $badgeInfo = [], ?array $siteInfo = null, bool $badgesChosen = false, bool $cardAll = false): ?array
{
    $render = ['v' => 1];
    $any = false;
    foreach (COSM_RENDER_KEYS as $slot => $key) {
        $id = $slots[$slot] ?? null;
        if ($id === null || !isset($items[$id])) {
            continue;
        }
        $it = $items[$id];
        $piece = ['i' => (int)$id, 't' => (string)$it['template'], 'r' => (string)$it['rarity']];
        if ($piece['t'] === COSM_DESIGN_TEMPLATE) {
            // R8: la descrizione del pezzo su misura; se non e' valida il pezzo non si disegna.
            $d = cosm_design_clean($slot, $it['params'] ?? null);
            if ($d === null) {
                continue;
            }
            $piece['d'] = $d;
        }
        $palette = cosm_palette_clean($it['palette']);
        if ($palette !== null) {
            $piece['p'] = $palette;
        }
        if ($piece['t'] !== COSM_DESIGN_TEMPLATE && ($tint = cosm_tint_clean($it['tint'] ?? null)) !== null) {
            $piece['h'] = $tint; // varianti di colore
        }
        if ($slot === 'title') {
            $piece['it'] = (string)$it['name_it'];
            $piece['en'] = trim((string)$it['name_en']) !== '' ? (string)$it['name_en'] : (string)$it['name_it'];
        }
        $render[$key] = $piece;
        $any = true;
    }
    if ($cardAll && isset($render['k'])) {
        $render['ka'] = 1;
    }
    $site = $siteInfo ?? array_slice($badgeInfo, 0, COSM_SITE_BADGES_MAX);
    if ($site) {
        $render['b'] = array_map('cosm_render_badge', array_slice($site, 0, COSM_SITE_BADGES_MAX));
        $any = true;
    }
    if ($badgesChosen) {
        $render['pc'] = 1;
        if ($badgeInfo) {
            $render['pb'] = array_map('cosm_render_badge', array_slice($badgeInfo, 0, COSM_NAME_BADGES_MAX));
        }
        $any = true;
    }
    if (!$any) {
        return null;
    }
    if ($setId !== null && isset($sets[$setId])) {
        // Una versione di colore di un Set ha gli stili della Risonanza del Set principale.
        $lead = !empty($sets[$setId]['variant_of']) && isset($sets[(int)$sets[$setId]['variant_of']]) ? $sets[(int)$sets[$setId]['variant_of']] : $sets[$setId];
        $render['s'] = (string)$lead['slug'];
        $render['m'] = (string)($sets[$setId]['emblem'] ?: $lead['emblem'] ?: $lead['slug']);
    }
    return $render;
}

/**
 * Salva un look (gia' controllato) con Set e render ricalcolati.
 * $badges null = tiene i badge accanto al nome di adesso (anche il «mai
 * scelti»); $siteBadges null = tiene quelli del resto del sito che sono ancora
 * accanto al nome. $ownedBadges evita di rileggerli. $cardAll null = tiene la
 * scelta di adesso su dove va il tema della card.
 */
function cosm_loadout_save(mysqli $mysqli, int $userId, array $slots, ?array $badges = null, ?array $ownedBadges = null, ?array $siteBadges = null, ?bool $cardAll = null): array
{
    $items = cosm_items($mysqli);
    $sets = cosm_sets($mysqli);
    $current = null;
    $chosen = true;
    if ($badges === null) {
        $current = cosm_loadout($mysqli, $userId);
        $badges = $current['badges'];
        $chosen = $current['badges_set'];
    }
    if ($siteBadges === null) {
        $current ??= cosm_loadout($mysqli, $userId);
        $siteBadges = $current['site_badges'];
    }
    $hasCardAll = cosm_loadout_has_card_all($mysqli);
    if (!$hasCardAll) {
        $cardAll = false;
    } elseif ($cardAll === null) {
        $current ??= cosm_loadout($mysqli, $userId);
        $cardAll = $current['card_all'];
    }

    // Il render dei badge si fa solo con quelli che la persona ha davvero:
    // uno tolto dallo staff sparisce al primo salvataggio.
    $badgeInfo = [];
    $siteInfo = null;
    if ($badges) {
        $ownedBadges ??= cosm_badges_owned($mysqli, $userId);
        $badges = array_values(array_filter($badges, static fn(string $ref): bool => isset($ownedBadges[$ref])));
        foreach ($badges as $ref) {
            $badgeInfo[] = $ownedBadges[$ref];
        }
    }
    if ($siteBadges !== null) {
        $siteBadges = array_values(array_slice(array_filter($siteBadges, static fn(string $ref): bool => in_array($ref, $badges, true)), 0, COSM_SITE_BADGES_MAX));
        $siteInfo = [];
        foreach ($siteBadges as $ref) {
            $siteInfo[] = $ownedBadges[$ref];
        }
    }

    $setId = cosm_loadout_set($slots, $items, $sets);
    $render = cosm_render_build($slots, $items, $sets, $setId, $badgeInfo, $siteInfo, $chosen, $cardAll);
    $json = $render !== null ? json_encode($render, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
    // Scelti e vuoti = "[]" (niente badge); mai scelti = NULL (i badge della card di prima).
    $badgesJson = $chosen ? json_encode(array_values($badges)) : null;
    $siteJson = $siteBadges !== null ? json_encode($siteBadges) : null;

    $cols = [];
    $values = [];
    foreach (COSM_SLOTS as $slot => $column) {
        if ($column !== null && cosm_loadout_col_ok($mysqli, $column)) {
            $cols[] = $column;
            $values[] = $slots[$slot] ?? null;
        }
    }
    if ($hasCardAll) {
        $cols[] = 'card_theme_all';
        $values[] = $cardAll ? 1 : 0;
    }
    $hasSite = cosm_loadout_has_site($mysqli);
    $all = array_merge($cols, $hasSite ? ['set_id', 'name_badges', 'site_badges', 'render'] : ['set_id', 'name_badges', 'render']);
    $sql = 'INSERT INTO user_cosmetic_loadout (user_id, ' . implode(', ', $all) . ') VALUES (?' . str_repeat(', ?', count($all)) . ')
        ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(static fn(string $c): string => "$c = VALUES($c)", $all));
    cosm_exec($mysqli, $sql, 'i' . str_repeat('i', count($cols)) . ($hasSite ? 'isss' : 'iss'),
        array_merge([$userId], $values, $hasSite ? [$setId, $badgesJson, $siteJson, $json] : [$setId, $badgesJson, $json]));

    return ['slots' => $slots, 'badges' => $badges, 'badges_set' => $chosen, 'site_badges' => $siteBadges, 'card_all' => $cardAll, 'set_id' => $setId, 'render' => $render];
}

/**
 * La colonna del guardaroba c'e'? Tutte quelle di B1 si', card_sleeve_id solo dopo
 * migrations/2026_12_17_cosmetics_sleeves.sql (GODO!): prima si salta e lo slot resta vuoto.
 */
function cosm_loadout_col_ok(mysqli $mysqli, string $column): bool
{
    return $column !== 'card_sleeve_id' || cosm_sleeve_ready($mysqli);
}

/** Lo slot delle sleeve di GODO! e' pronto (colonna del guardaroba e valore dell'ENUM). */
function cosm_sleeve_ready(?mysqli $mysqli): bool
{
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }
    if (!$mysqli instanceof mysqli) {
        return false;
    }
    return $ready = auth_column_exists($mysqli, 'user_cosmetic_loadout', 'card_sleeve_id');
}

/** C'e' la colonna dei badge del resto del sito? (prima dell'aggiornamento di R9 no). */
function cosm_loadout_has_site(mysqli $mysqli): bool
{
    static $has = null;
    return $has ??= auth_column_exists($mysqli, 'user_cosmetic_loadout', 'site_badges');
}

/** C'e' la colonna «tema su tutte le card»? (migrations/2026_12_23_card_su_tutte.sql; prima, solo la principale). */
function cosm_loadout_has_card_all(mysqli $mysqli): bool
{
    static $has = null;
    return $has ??= auth_column_exists($mysqli, 'user_cosmetic_loadout', 'card_theme_all');
}

/**
 * Mette (o toglie, con $itemId null) un pezzo in una casella.
 * Lancia CosmError se il pezzo non e' suo o non va in quella casella.
 */
function cosm_equip(mysqli $mysqli, int $userId, string $slot, ?int $itemId): array
{
    if (!cosm_slot_valid($slot) || !cosm_slot_equippable($slot)) {
        throw new CosmError('tipo_sbagliato', 400);
    }
    $current = cosm_loadout($mysqli, $userId)['slots'];
    if ($itemId === null) {
        $current[$slot] = null;
        return cosm_loadout_save($mysqli, $userId, $current);
    }

    $items = cosm_items($mysqli);
    if (!isset($items[$itemId])) {
        throw new CosmError('non_trovato', 404);
    }
    if ($items[$itemId]['slot'] !== $slot) {
        throw new CosmError('tipo_sbagliato', 400);
    }
    if (!cosm_owns_item($mysqli, $userId, $itemId)) {
        throw new CosmError('non_tuo', 403);
    }
    $current[$slot] = $itemId;
    return cosm_loadout_save($mysqli, $userId, $current);
}

function cosm_owns_item(mysqli $mysqli, int $userId, int $itemId): bool
{
    return cosm_row($mysqli, 'SELECT 1 AS ok FROM user_cosmetics WHERE user_id = ? AND item_id = ? LIMIT 1', 'ii', [$userId, $itemId]) !== null;
}

/** Mette tutti i pezzi di un Set (che deve possedere per intero). */
function cosm_equip_set(mysqli $mysqli, int $userId, int $setId): array
{
    $sets = cosm_sets($mysqli);
    $items = cosm_items($mysqli);
    if (!isset($sets[$setId]) || !$sets[$setId]['pieces']) {
        throw new CosmError('set_non_trovato', 404);
    }
    $owned = cosm_owned($mysqli, $userId);
    $current = cosm_loadout($mysqli, $userId)['slots'];
    $done = [];
    foreach ($sets[$setId]['pieces'] as $id) {
        if (empty($owned[$id])) {
            throw new CosmError('set_incompleto', 409);
        }
        $slot = $items[$id]['slot'] ?? null;
        if ($slot !== null && cosm_slot_equippable($slot) && !isset($done[$slot])) {
            $current[$slot] = $id; // in un bundle con piu' pezzi dello stesso tipo, il primo
            $done[$slot] = true;
        }
    }
    return cosm_loadout_save($mysqli, $userId, $current);
}

/**
 * Ricalcola il render di chi ha addosso un pezzo (dopo che il pannello ne ha
 * cambiato nome, colori o modello). Restituisce quanti look ha riscritto.
 */
function cosm_render_rebuild_item(mysqli $mysqli, int $itemId): int
{
    $item = cosm_items($mysqli, true)[$itemId] ?? null;
    cosm_sets($mysqli, true);
    if ($item === null || !cosm_slot_equippable((string)$item['slot'])) {
        return 0;
    }
    $column = COSM_SLOTS[$item['slot']];
    if (!cosm_loadout_col_ok($mysqli, $column)) {
        return 0;
    }
    $users = cosm_rows($mysqli, "SELECT user_id FROM user_cosmetic_loadout WHERE `$column` = ?", 'i', [$itemId]);
    foreach ($users as $u) {
        cosm_loadout_save($mysqli, (int)$u['user_id'], cosm_loadout($mysqli, (int)$u['user_id'])['slots']);
    }
    return count($users);
}

/** Toglie un pezzo dal look di chi lo indossa (rimborso, pezzo ritirato). */
function cosm_loadout_drop_item(mysqli $mysqli, int $userId, int $itemId): void
{
    $loadout = cosm_loadout($mysqli, $userId)['slots'];
    $changed = false;
    foreach ($loadout as $slot => $id) {
        if ($id === $itemId) {
            $loadout[$slot] = null;
            $changed = true;
        }
    }
    if ($changed) {
        cosm_loadout_save($mysqli, $userId, $loadout);
    }
}

/* ── Preset ───────────────────────────────────────────────────────────── */

function cosm_preset_name(string $name): string
{
    $name = trim(preg_replace('/\s+/u', ' ', strip_tags($name)) ?? '');
    if ($name === '' || mb_strlen($name) > 40) {
        throw new CosmError('preset_nome', 400);
    }
    return $name;
}

/** Il contenuto di un preset salvato: ['slots' => [...], 'badges' => [...], ...]. card_all null = look salvato senza quella scelta: non la tocca. */
function cosm_preset_decode(?string $json): array
{
    $data = json_decode((string)$json, true);
    $data = is_array($data) ? $data : [];
    $slots = is_array($data['slots'] ?? null) ? $data['slots'] : [];
    $out = [];
    foreach ($slots as $slot => $id) {
        if (array_key_exists($slot, COSM_RENDER_KEYS) && (int)$id > 0) {
            $out[$slot] = (int)$id;
        }
    }
    // Un look salvato quando i badge accanto al nome non erano mai stati scelti non li tocca (badges_set falso).
    $badgesSet = is_array($data['badges'] ?? null) && (!empty($data['badges']) || !empty($data['bset']));
    $badges = $badgesSet ? cosm_badge_refs_clean($data['badges'], false) : [];
    $site = is_array($data['site'] ?? null) ? cosm_badge_refs_clean($data['site'], false, COSM_SITE_BADGES_MAX) : null;
    return ['slots' => $out, 'badges' => $badges, 'badges_set' => $badgesSet, 'site' => $site,
        'card_all' => isset($data['card_all']) ? (bool)$data['card_all'] : null];
}

/** I preset di un utente, nell'ordine scelto. */
function cosm_presets(mysqli $mysqli, int $userId): array
{
    $out = [];
    foreach (cosm_rows($mysqli, 'SELECT id, name, loadout, position FROM user_cosmetic_presets WHERE user_id = ? ORDER BY position ASC, id ASC', 'i', [$userId]) as $row) {
        $out[] = ['id' => (int)$row['id'], 'name' => (string)$row['name']] + cosm_preset_decode($row['loadout']);
    }
    return $out;
}

/** Salva il look di adesso (pezzi e badge accanto al nome) come preset. */
function cosm_preset_create(mysqli $mysqli, int $userId, string $name): array
{
    $name = cosm_preset_name($name);
    $loadout = cosm_loadout($mysqli, $userId);
    $slots = array_filter($loadout['slots']);
    if (!$slots && !$loadout['badges']) {
        throw new CosmError('preset_vuoto', 400);
    }
    $count = cosm_row($mysqli, 'SELECT COUNT(*) AS n, COALESCE(MAX(position), 0) AS p FROM user_cosmetic_presets WHERE user_id = ?', 'i', [$userId]);
    if ((int)$count['n'] >= COSM_PRESETS_MAX) {
        throw new CosmError('preset_troppi', 409, ['n' => COSM_PRESETS_MAX]);
    }
    $position = (int)$count['p'] + 10;
    $data = ['slots' => $slots, 'badges' => $loadout['badges']];
    if ($loadout['badges_set']) {
        $data['bset'] = 1;
        $data['site'] = $loadout['site_badges'] ?? array_slice($loadout['badges'], 0, COSM_SITE_BADGES_MAX);
    }
    if (!empty($slots['card_theme']) && cosm_loadout_has_card_all($mysqli)) {
        $data['card_all'] = $loadout['card_all'] ? 1 : 0; // solo se il look ha un tema della card
    }
    cosm_exec($mysqli, 'INSERT INTO user_cosmetic_presets (user_id, name, loadout, position) VALUES (?, ?, ?, ?)', 'issi',
        [$userId, $name, json_encode($data), $position]);
    return ['id' => (int)$mysqli->insert_id, 'name' => $name] + cosm_preset_decode(json_encode($data));
}

function cosm_preset_get(mysqli $mysqli, int $userId, int $presetId): array
{
    $row = cosm_row($mysqli, 'SELECT * FROM user_cosmetic_presets WHERE id = ? AND user_id = ? LIMIT 1', 'ii', [$presetId, $userId]);
    if (!$row) {
        throw new CosmError('preset_non_trovato', 404);
    }
    return $row;
}

/**
 * Indossa un preset. I pezzi e i badge che non ha piu' (rimborsati, tolti)
 * si saltano e tornano in 'skipped'. Le caselle che il preset non nomina
 * restano vuote.
 */
function cosm_preset_apply(mysqli $mysqli, int $userId, int $presetId): array
{
    $wanted = cosm_preset_decode(cosm_preset_get($mysqli, $userId, $presetId)['loadout']);
    $items = cosm_items($mysqli);
    $owned = cosm_owned($mysqli, $userId);
    $ownedBadges = cosm_badges_owned($mysqli, $userId);

    $slots = array_fill_keys(array_keys(COSM_RENDER_KEYS), null);
    $skipped = [];
    foreach ($wanted['slots'] as $slot => $id) {
        if (empty($owned[$id]) || ($items[$id]['slot'] ?? null) !== $slot) {
            $skipped[] = $id;
            continue;
        }
        $slots[$slot] = $id;
    }
    $badges = null; // look senza scelta dei badge: restano quelli di adesso
    if ($wanted['badges_set']) {
        $badges = [];
        foreach ($wanted['badges'] as $ref) {
            if (isset($ownedBadges[$ref])) {
                $badges[] = $ref;
            } else {
                $skipped[] = $ref;
            }
        }
    }
    $site = $badges !== null && $wanted['site'] !== null ? array_values(array_intersect($wanted['site'], $badges)) : null;
    return cosm_loadout_save($mysqli, $userId, $slots, $badges, $ownedBadges, $site, $wanted['card_all']) + ['skipped' => $skipped];
}

/* ── I cosmetici dentro i preset del profilo (api/manage_presets.php) ──── */

/**
 * Quello che un preset del profilo ricorda dei cosmetici, nella forma dei look
 * salvati piu' le caselle vuote (null = li' non c'era niente).
 * $post: i campi dell'area «Cosmetici» dell'editor, anche non ancora salvati;
 * null (staff sul profilo di un altro) = quello che la persona ha addosso.
 */
function cosm_profile_preset_data(mysqli $mysqli, int $userId, ?array $post): array
{
    $loadout = cosm_loadout($mysqli, $userId);
    $slots = $loadout['slots'];
    $badges = $loadout['badges'];
    $badgesSet = $loadout['badges_set'];
    $site = $loadout['site_badges'] ?? array_slice($badges, 0, COSM_SITE_BADGES_MAX);
    $cardAll = $loadout['card_all'];

    if ($post !== null) {
        require_once __DIR__ . '/editor.php';
        $wanted = cosm_editor_parse($post, false);
        if ($wanted !== null) {
            [$slots, $badges, $site] = cosm_editor_checked($mysqli, $userId, $wanted, false);
            $badgesSet = true;
            $cardAll = $wanted['card_all'] ?? $cardAll;
        }
    }

    $data = ['slots' => [], 'badges' => $badges];
    foreach (COSM_SLOTS as $slot => $column) {
        if ($column !== null && cosm_loadout_col_ok($mysqli, $column)) {
            $data['slots'][$slot] = $slots[$slot] ?? null;
        }
    }
    if ($badgesSet) {
        $data['bset'] = 1;
        $data['site'] = $site;
    }
    if (cosm_loadout_has_card_all($mysqli)) {
        $data['card_all'] = $cardAll ? 1 : 0;
    }
    return $data;
}

/**
 * Rimette i cosmetici di un preset del profilo. Una casella che il preset non
 * conosce (un tipo arrivato dopo) resta com'e'; un pezzo o un badge che la
 * persona non ha piu' si salta. Restituisce i saltati: [['it' => , 'en' => ], ...].
 */
function cosm_profile_preset_apply(mysqli $mysqli, int $userId, array $data): array
{
    $wanted = cosm_preset_decode(json_encode($data));
    $items = cosm_items($mysqli);
    $owned = cosm_owned($mysqli, $userId);
    $ownedBadges = cosm_badges_owned($mysqli, $userId);
    $slots = cosm_loadout($mysqli, $userId)['slots'];
    $skipped = [];

    foreach (array_keys(is_array($data['slots'] ?? null) ? $data['slots'] : []) as $slot) {
        if (!array_key_exists($slot, $slots)) {
            continue;
        }
        $id = $wanted['slots'][$slot] ?? null;
        if ($id !== null && (empty($owned[$id]) || ($items[$id]['slot'] ?? null) !== $slot)) {
            $skipped[] = ['it' => (string)($items[$id]['name_it'] ?? ''), 'en' => (string)($items[$id]['name_en'] ?? '')];
            $id = null;
        }
        $slots[$slot] = $id;
    }

    $badges = null;
    if ($wanted['badges_set']) {
        $badges = array_values(array_filter($wanted['badges'], static fn(string $ref): bool => isset($ownedBadges[$ref])));
        for ($i = count($wanted['badges']) - count($badges); $i > 0; $i--) {
            $skipped[] = ['it' => '', 'en' => ''];
        }
    }
    $site = $badges !== null && $wanted['site'] !== null ? array_values(array_intersect($wanted['site'], $badges)) : null;
    cosm_loadout_save($mysqli, $userId, $slots, $badges, $ownedBadges, $site, $wanted['card_all']);
    return $skipped;
}

function cosm_preset_rename(mysqli $mysqli, int $userId, int $presetId, string $name): void
{
    cosm_preset_get($mysqli, $userId, $presetId);
    cosm_exec($mysqli, 'UPDATE user_cosmetic_presets SET name = ? WHERE id = ? AND user_id = ?', 'sii', [cosm_preset_name($name), $presetId, $userId]);
}

function cosm_preset_delete(mysqli $mysqli, int $userId, int $presetId): void
{
    cosm_preset_get($mysqli, $userId, $presetId);
    cosm_exec($mysqli, 'DELETE FROM user_cosmetic_presets WHERE id = ? AND user_id = ?', 'ii', [$presetId, $userId]);
}

/** Nuovo ordine: gli id nell'ordine voluto (quelli non suoi si ignorano). */
function cosm_preset_order(mysqli $mysqli, int $userId, array $ids): void
{
    $pos = 0;
    foreach ($ids as $id) {
        $pos += 10;
        cosm_exec($mysqli, 'UPDATE user_cosmetic_presets SET position = ? WHERE id = ? AND user_id = ?', 'iii', [$pos, (int)$id, $userId]);
    }
}
