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
 * Badge accanto al nome: fino a COSM_NAME_BADGES_MAX badge scelti fra quelli
 * che la persona ha (badge personalizzati e achievement sbloccati). Si
 * vedono accanto al nome in chat, classifiche e scheda utente; sul profilo
 * stanno nella riga del nome. Riferimenti: 'c:<id custom_badges>' e
 * 'a:<id achievement>'. Senza scelta resta tutto come oggi.
 */

require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/purchase.php';

const COSM_PRESETS_MAX = 10;
const COSM_NAME_BADGES_MAX = 3;

/** Cosa ha addosso: slots [slot => item_id|null], badges, set_id e render. */
function cosm_loadout(mysqli $mysqli, int $userId): array
{
    $slots = array_fill_keys(array_keys(COSM_RENDER_KEYS), null);
    $row = cosm_row($mysqli, 'SELECT * FROM user_cosmetic_loadout WHERE user_id = ? LIMIT 1', 'i', [$userId]);
    if ($row) {
        foreach (COSM_SLOTS as $slot => $column) {
            if ($column !== null) {
                $slots[$slot] = $row[$column] !== null ? (int)$row[$column] : null;
            }
        }
    }
    $badges = $row && !empty($row['name_badges']) ? json_decode((string)$row['name_badges'], true) : [];
    return [
        'slots' => $slots,
        'badges' => is_array($badges) ? cosm_badge_refs_clean($badges, false) : [],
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
        $all = true;
        foreach ($set['pieces'] as $id) {
            $slot = $items[$id]['slot'] ?? null;
            if ($slot === null || !cosm_slot_equippable($slot) || ($worn[$slot] ?? null) !== $id) {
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
 * Riferimenti ripuliti: formato giusto, senza doppioni, al massimo tre.
 * Con $strict lancia se ce ne sono troppi o malformati.
 */
function cosm_badge_refs_clean(array $refs, bool $strict = true): array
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
    if (count($out) > COSM_NAME_BADGES_MAX) {
        if ($strict) {
            throw new CosmError('badge_troppi', 400, ['n' => COSM_NAME_BADGES_MAX]);
        }
        $out = array_slice($out, 0, COSM_NAME_BADGES_MAX);
    }
    return $out;
}

/** L'indirizzo di un'immagine di badge come la usa il profilo (sotto /img/ o assoluto). */
function cosm_badge_image(?string $url): ?string
{
    $url = trim((string)$url);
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
        foreach (cosm_rows($mysqli, "SELECT cb.id, cb.name, cb.name_en, cb.image_url, cb.color, $icon AS icon
            FROM user_custom_badges ub JOIN custom_badges cb ON cb.id = ub.badge_id
            WHERE ub.utente_id = ? ORDER BY ub.badge_id ASC", 'i', [$userId]) as $row) {
            $ref = 'c:' . (int)$row['id'];
            $out[$ref] = [
                'ref' => $ref, 'kind' => 'custom', 'id' => (int)$row['id'],
                'name_it' => (string)$row['name'], 'name_en' => trim((string)$row['name_en']) !== '' ? (string)$row['name_en'] : (string)$row['name'],
                'img' => cosm_badge_image($row['image_url']), 'color' => $row['color'] ?: null, 'icon' => $row['icon'] ?: null,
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

/** Sceglie i badge accanto al nome (lista vuota = come oggi). */
function cosm_equip_badges(mysqli $mysqli, int $userId, array $refs): array
{
    $refs = cosm_badge_refs_clean($refs);
    $owned = cosm_badges_owned($mysqli, $userId);
    foreach ($refs as $ref) {
        if (!isset($owned[$ref])) {
            throw new CosmError('badge_non_tuo', 403);
        }
    }
    $current = cosm_loadout($mysqli, $userId);
    return cosm_loadout_save($mysqli, $userId, $current['slots'], $refs, $owned);
}

/* ── Render ───────────────────────────────────────────────────────────── */

/**
 * Il render di un look: null se non c'e' niente. Forma (piano § 8):
 * {"v":1,"s":"eclissi","m":"eclissi",
 *  "f":{"i":12,"t":"eclissi","p":"#0b0b0c,#ffd98a","r":"mitico"},
 *  "ti":{"i":15,"t":"corona","r":"epico","it":"Ombra del Sole","en":"Shadow of the Sun"},
 *  "b":[{"k":"c","i":4,"it":"…","en":"…","img":"/img/…","c":"#ffd98a"}], …}
 */
function cosm_render_build(array $slots, array $items, array $sets, ?int $setId, array $badgeInfo = []): ?array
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
        $palette = cosm_palette_clean($it['palette']);
        if ($palette !== null) {
            $piece['p'] = $palette;
        }
        if ($slot === 'title') {
            $piece['it'] = (string)$it['name_it'];
            $piece['en'] = trim((string)$it['name_en']) !== '' ? (string)$it['name_en'] : (string)$it['name_it'];
        }
        $render[$key] = $piece;
        $any = true;
    }
    if ($badgeInfo) {
        $render['b'] = [];
        foreach ($badgeInfo as $b) {
            $entry = ['k' => $b['kind'] === 'custom' ? 'c' : 'a', 'i' => (int)$b['id'], 'it' => $b['name_it'], 'en' => $b['name_en']];
            if (!empty($b['img'])) {
                $entry['img'] = $b['img'];
            } elseif (!empty($b['icon'])) {
                $entry['ic'] = preg_replace('/[^a-z0-9 -]/i', '', (string)$b['icon']);
            }
            if (!empty($b['color']) && preg_match('/^#[0-9a-f]{6}$/i', (string)$b['color'])) {
                $entry['c'] = strtolower((string)$b['color']);
            }
            $render['b'][] = $entry;
        }
        $any = true;
    }
    if (!$any) {
        return null;
    }
    if ($setId !== null && isset($sets[$setId])) {
        $render['s'] = (string)$sets[$setId]['slug'];
        $render['m'] = (string)($sets[$setId]['emblem'] ?: $sets[$setId]['slug']);
    }
    return $render;
}

/**
 * Salva un look (gia' controllato) con Set e render ricalcolati.
 * $badges null = tiene quelli di adesso. $ownedBadges evita di rileggerli.
 */
function cosm_loadout_save(mysqli $mysqli, int $userId, array $slots, ?array $badges = null, ?array $ownedBadges = null): array
{
    $items = cosm_items($mysqli);
    $sets = cosm_sets($mysqli);
    if ($badges === null) {
        $badges = cosm_loadout($mysqli, $userId)['badges'];
    }

    // Il render dei badge si fa solo con quelli che la persona ha davvero:
    // uno tolto dallo staff sparisce al primo salvataggio.
    $badgeInfo = [];
    if ($badges) {
        $ownedBadges ??= cosm_badges_owned($mysqli, $userId);
        $badges = array_values(array_filter($badges, static fn(string $ref): bool => isset($ownedBadges[$ref])));
        foreach ($badges as $ref) {
            $badgeInfo[] = $ownedBadges[$ref];
        }
    }

    $setId = cosm_loadout_set($slots, $items, $sets);
    $render = cosm_render_build($slots, $items, $sets, $setId, $badgeInfo);
    $json = $render !== null ? json_encode($render, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
    $badgesJson = $badges ? json_encode(array_values($badges)) : null;

    $cols = [];
    $values = [];
    foreach (COSM_SLOTS as $slot => $column) {
        if ($column !== null) {
            $cols[] = $column;
            $values[] = $slots[$slot] ?? null;
        }
    }
    $all = array_merge($cols, ['set_id', 'name_badges', 'render']);
    $sql = 'INSERT INTO user_cosmetic_loadout (user_id, ' . implode(', ', $all) . ') VALUES (?' . str_repeat(', ?', count($all)) . ')
        ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(static fn(string $c): string => "$c = VALUES($c)", $all));
    cosm_exec($mysqli, $sql, 'i' . str_repeat('i', count($cols)) . 'iss', array_merge([$userId], $values, [$setId, $badgesJson, $json]));

    return ['slots' => $slots, 'badges' => $badges, 'set_id' => $setId, 'render' => $render];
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
    foreach ($sets[$setId]['pieces'] as $id) {
        if (empty($owned[$id])) {
            throw new CosmError('set_incompleto', 409);
        }
        $slot = $items[$id]['slot'] ?? null;
        if ($slot !== null && cosm_slot_equippable($slot)) {
            $current[$slot] = $id;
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

/** Il contenuto di un preset salvato: ['slots' => [...], 'badges' => [...]]. */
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
    $badges = is_array($data['badges'] ?? null) ? cosm_badge_refs_clean($data['badges'], false) : [];
    return ['slots' => $out, 'badges' => $badges];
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
    cosm_exec($mysqli, 'INSERT INTO user_cosmetic_presets (user_id, name, loadout, position) VALUES (?, ?, ?, ?)', 'issi',
        [$userId, $name, json_encode($data), $position]);
    return ['id' => (int)$mysqli->insert_id, 'name' => $name] + $data;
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
    $badges = [];
    foreach ($wanted['badges'] as $ref) {
        if (isset($ownedBadges[$ref])) {
            $badges[] = $ref;
        } else {
            $skipped[] = $ref;
        }
    }
    return cosm_loadout_save($mysqli, $userId, $slots, $badges, $ownedBadges) + ['skipped' => $skipped];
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
