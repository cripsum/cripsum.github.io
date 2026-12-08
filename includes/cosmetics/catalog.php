<?php

declare(strict_types=1);

/**
 * Shop Godos — il catalogo: pezzi, Set, cosa si puo' comprare adesso e a
 * che prezzo. Le regole stanno tutte qui; acquisto, pagina e pannello le
 * leggono da qui, cosi' non possono dire cose diverse.
 *
 * Regole (piano § 3):
 * - pool permanente: sempre in vendita a prezzo pieno;
 * - pool rotazione: solo nella settimana in cui e' in vetrina (con l'eventuale
 *   sconto dell'affare); un pezzo che sta in un Set si compra quando il Set e'
 *   in vetrina, a prezzo pieno;
 * - pool limitato: dentro la finestra di date e finche' ci sono pezzi;
 * - pool esclusivo: non si compra, si ottiene.
 * - Set: somma dei pezzi che mancano, scontata, arrotondata per difetto ai 50.
 * - Premium: sopra tutto il resto, lo sconto Premium delle impostazioni
 *   (cosm_offer_premium), arrotondato anche lui per difetto ai 50.
 */

require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/rotation.php';
require_once __DIR__ . '/strings.php';

function cosm_is_staff(?string $role): bool
{
    return in_array((string)$role, ['admin', 'owner'], true);
}

/** Lo shop e' aperto a tutti (impostazione «aperto» del pannello). */
function cosm_shop_open(mysqli $mysqli): bool
{
    return cosm_ready($mysqli) && (string)(cosm_settings($mysqli)['aperto'] ?? '0') === '1';
}

/** Chi puo' usarlo adesso: tutti se e' aperto, altrimenti solo lo staff. */
function cosm_can_use(mysqli $mysqli, ?string $role): bool
{
    return cosm_ready($mysqli) && (cosm_shop_open($mysqli) || cosm_is_staff($role));
}

/**
 * Tutti i pezzi (archiviati compresi: chi li ha li usa ancora), per id.
 * In memoria per la richiesta; $fresh rilegge.
 */
function cosm_items(mysqli $mysqli, bool $fresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$fresh) {
        return $cache;
    }
    $out = [];
    $res = $mysqli->query('SELECT i.*, si.set_id FROM cosmetic_items i LEFT JOIN cosmetic_set_items si ON si.item_id = i.id ORDER BY i.position ASC, i.id ASC');
    while ($res && ($row = $res->fetch_assoc())) {
        $row['id'] = (int)$row['id'];
        $row['set_id'] = $row['set_id'] !== null ? (int)$row['set_id'] : null;
        $out[$row['id']] = $row;
    }
    return $cache = $out;
}

/** Tutti i Set, per id, con 'pieces' = id dei pezzi in ordine. */
function cosm_sets(mysqli $mysqli, bool $fresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$fresh) {
        return $cache;
    }
    $out = [];
    $res = $mysqli->query('SELECT * FROM cosmetic_sets ORDER BY position ASC, id ASC');
    while ($res && ($row = $res->fetch_assoc())) {
        $row['id'] = (int)$row['id'];
        $row['pieces'] = [];
        $out[$row['id']] = $row;
    }
    $res = $mysqli->query('SELECT set_id, item_id FROM cosmetic_set_items ORDER BY set_id ASC, position ASC, item_id ASC');
    while ($res && ($row = $res->fetch_assoc())) {
        if (isset($out[(int)$row['set_id']])) {
            $out[(int)$row['set_id']]['pieces'][] = (int)$row['item_id'];
        }
    }
    return $cache = $out;
}

/** Svuota le copie in memoria (dopo scritture dal pannello o nei test). */
function cosm_catalog_refresh(mysqli $mysqli): void
{
    cosm_items($mysqli, true);
    cosm_sets($mysqli, true);
}

/**
 * I pezzi di un utente: [item_id => true]. Per i badge conta anche averli
 * gia' (user_custom_badges), da qualunque parte arrivino.
 */
function cosm_owned(mysqli $mysqli, int $userId): array
{
    $owned = [];
    if ($userId <= 0) {
        return $owned;
    }
    $stmt = $mysqli->prepare('SELECT item_id FROM user_cosmetics WHERE user_id = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_row()) {
        $owned[(int)$row[0]] = true;
    }
    $stmt->close();

    if (auth_table_exists($mysqli, 'user_custom_badges')) {
        $stmt = $mysqli->prepare('SELECT c.id FROM cosmetic_items c JOIN user_custom_badges b ON b.badge_id = c.badge_id AND b.utente_id = ? WHERE c.slot = \'badge\'');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_row()) {
            $owned[(int)$row[0]] = true;
        }
        $stmt->close();
    }
    return $owned;
}

/** Chi ha Premium (utenti.is_premium). */
function cosm_user_premium(mysqli $mysqli, int $userId): bool
{
    if ($userId <= 0 || !auth_column_exists($mysqli, 'utenti', 'is_premium')) {
        return false;
    }
    $stmt = $mysqli->prepare('SELECT COALESCE(is_premium, 0) FROM utenti WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_row();
    $stmt->close();
    return (int)($row[0] ?? 0) === 1;
}

/** Lo sconto Premium delle impostazioni (0-30). */
function cosm_premium_setting(mysqli $mysqli): int
{
    return max(0, min(30, (int)(cosm_settings($mysqli)['sconto_premium'] ?? 0)));
}

/**
 * L'offerta con lo sconto Premium sopra quello dello shop (affare, Set):
 * 'premium' = percentuale applicata (0 per chi non ha Premium), 'before' =
 * il prezzo senza. Il prezzo che si paga resta 'price'.
 */
function cosm_offer_premium(array $offer, int $pct): array
{
    $offer['before'] = (int)$offer['price'];
    $offer['premium'] = 0;
    if ($pct > 0 && (int)$offer['price'] > 0) {
        $offer['premium'] = $pct;
        $offer['price'] = cosm_floor50((int)$offer['price'] * (100 - $pct) / 100);
    }
    return $offer;
}

/** 'presto', 'finito' o null (dentro la finestra). */
function cosm_window_state(array $row, ?int $now = null): ?string
{
    $now = $now ?? time();
    $from = !empty($row['available_from']) ? strtotime((string)$row['available_from']) : false;
    $until = !empty($row['available_until']) ? strtotime((string)$row['available_until']) : false;
    if ($from !== false && $from > $now) {
        return 'presto';
    }
    if ($until !== false && $until <= $now) {
        return 'finito';
    }
    return null;
}

/**
 * L'offerta di un Set adesso, anche se e' gia' tuo.
 * ['buyable', 'reason', 'price', 'list' (somma dei pezzi mancanti), 'full' (somma di tutti), 'discount', 'missing' => [id], 'in_vetrina', 'ends_at']
 */
function cosm_set_offer(array $set, array $items, array $owned, array $rotation, ?int $now = null): array
{
    $now = $now ?? time();
    $pieces = array_values(array_filter($set['pieces'], static fn(int $id): bool => isset($items[$id])
        && (int)$items[$id]['active'] === 1 && $items[$id]['archived_at'] === null));
    $missing = array_values(array_filter($pieces, static fn(int $id): bool => empty($owned[$id])));
    $full = array_sum(array_map(static fn(int $id): int => (int)$items[$id]['price_godos'], $pieces));
    $list = array_sum(array_map(static fn(int $id): int => (int)$items[$id]['price_godos'], $missing));
    $discount = max(0, min(90, (int)$set['discount_pct']));
    // Varianti di colore: le versioni di un Set seguono la vetrina del Set principale.
    $inVetrina = isset($rotation['sets'][cosm_variant_lead($set)]);

    $offer = [
        'buyable' => false, 'reason' => null, 'price' => cosm_floor50($list * (100 - $discount) / 100),
        'list' => $list, 'full' => $full, 'discount' => $discount, 'missing' => $missing,
        'in_vetrina' => $inVetrina, 'ends_at' => null,
    ];

    if ((int)$set['active'] !== 1 || $set['archived_at'] !== null || !$pieces) {
        $offer['reason'] = 'inattivo';
    } elseif (($window = cosm_window_state($set, $now)) !== null) {
        $offer['reason'] = $window;
    } elseif ($set['pool'] === 'rotazione' && !$inVetrina) {
        $offer['reason'] = 'fuori_vetrina';
    } elseif (!$missing) {
        $offer['reason'] = 'set_completo';
    } else {
        $offer['buyable'] = true;
    }

    if ($set['pool'] === 'rotazione' && $inVetrina) {
        $offer['ends_at'] = (int)$rotation['ends_at'];
    } elseif (!empty($set['available_until'])) {
        $offer['ends_at'] = strtotime((string)$set['available_until']) ?: null;
    }
    return $offer;
}

/**
 * L'offerta di un pezzo singolo adesso.
 * ['buyable', 'reason', 'price', 'list', 'discount', 'via', 'ends_at']
 */
function cosm_item_offer(array $item, array $sets, array $owned, array $rotation, ?int $now = null): array
{
    $now = $now ?? time();
    $id = (int)$item['id'];
    $list = (int)$item['price_godos'];
    $offer = ['buyable' => false, 'reason' => null, 'price' => $list, 'list' => $list, 'discount' => 0, 'via' => null, 'ends_at' => null];

    $set = $item['set_id'] !== null ? ($sets[$item['set_id']] ?? null) : null;

    if ((int)$item['active'] !== 1 || $item['archived_at'] !== null) {
        $offer['reason'] = 'inattivo';
        return $offer;
    }
    if ($item['pool'] === 'esclusivo') {
        $offer['reason'] = 'esclusivo';
        return $offer;
    }
    if (($window = cosm_window_state($item, $now)) !== null) {
        $offer['reason'] = $window;
        return $offer;
    }
    if ($item['stock_total'] !== null && (int)$item['stock_left'] <= 0) {
        $offer['reason'] = 'esaurito';
        return $offer;
    }

    if ($set !== null) {
        // Un pezzo di un Set segue il Set: si compra quando il Set si compra.
        if ((int)$set['active'] !== 1 || $set['archived_at'] !== null) {
            $offer['reason'] = 'inattivo';
            return $offer;
        }
        if (($window = cosm_window_state($set, $now)) !== null) {
            $offer['reason'] = $window;
            return $offer;
        }
        if ($set['pool'] === 'rotazione' && !isset($rotation['sets'][cosm_variant_lead($set)])) {
            $offer['reason'] = 'fuori_vetrina';
            return $offer;
        }
        $offer['via'] = 'set';
        $offer['ends_at'] = $set['pool'] === 'rotazione' ? (int)$rotation['ends_at'] : null;
    } elseif ($item['pool'] === 'rotazione') {
        $lead = cosm_variant_lead($item); // i colori seguono la vetrina del pezzo principale, con il suo sconto
        if (!isset($rotation['items'][$lead])) {
            $offer['reason'] = 'fuori_vetrina';
            return $offer;
        }
        $offer['discount'] = (int)$rotation['items'][$lead]['discount'];
        $offer['price'] = $offer['discount'] > 0 ? cosm_floor50($list * (100 - $offer['discount']) / 100) : $list;
        $offer['via'] = 'vetrina';
        $offer['ends_at'] = (int)$rotation['ends_at'];
    } else {
        $offer['via'] = $item['pool'];
        if (!empty($item['available_until'])) {
            $offer['ends_at'] = strtotime((string)$item['available_until']) ?: null;
        }
    }

    if (!empty($owned[$id])) {
        $offer['reason'] = 'posseduto';
        return $offer;
    }
    $offer['buyable'] = true;
    return $offer;
}

/** Varianti di colore: l'id del pezzo (o Set) principale del gruppo; per il principale, il suo. */
function cosm_variant_lead(array $row): int
{
    return !empty($row['variant_of']) ? (int)$row['variant_of'] : (int)$row['id'];
}

/** La tavolozza come elenco di colori. */
function cosm_palette_list(?string $palette): array
{
    $clean = cosm_palette_clean($palette);
    return $clean === null ? [] : explode(',', $clean);
}

/** Un pezzo come lo vede la pagina (niente colonne interne). */
function cosm_item_public(array $item, array $sets, array $owned, array $rotation, string $lang, array $lastSeen = [], ?int $now = null, int $premiumPct = 0): array
{
    $en = $lang === 'en';
    $offer = cosm_offer_premium(cosm_item_offer($item, $sets, $owned, $rotation, $now), $premiumPct);
    $set = $item['set_id'] !== null ? ($sets[$item['set_id']] ?? null) : null;

    return [
        'id' => (int)$item['id'],
        'slug' => (string)$item['slug'],
        'slot' => (string)$item['slot'],
        'template' => (string)$item['template'],
        // R8: la descrizione dei pezzi su misura (ripulita); null per quelli del codice.
        'design' => (string)$item['template'] === COSM_DESIGN_TEMPLATE ? cosm_design_clean((string)$item['slot'], $item['params'] ?? null) : null,
        'palette' => cosm_palette_list($item['palette']),
        'rarity' => (string)$item['rarity'],
        'name' => $en && trim((string)$item['name_en']) !== '' ? (string)$item['name_en'] : (string)$item['name_it'],
        'desc' => $en && trim((string)$item['desc_en']) !== '' ? (string)$item['desc_en'] : (string)$item['desc_it'],
        'pool' => (string)$item['pool'],
        'set' => $set ? (string)$set['slug'] : null,
        'badge_id' => $item['badge_id'] !== null ? (int)$item['badge_id'] : null,
        'owned' => !empty($owned[(int)$item['id']]),
        'stock' => $item['stock_total'] !== null ? ['left' => (int)$item['stock_left'], 'total' => (int)$item['stock_total']] : null,
        'last_seen' => $lastSeen[cosm_variant_lead($item)] ?? null,
        // Varianti di colore: il gruppo (id del principale) e la tinta per i modelli con i colori fissi.
        'group' => cosm_variant_lead($item),
        'tint' => (string)$item['template'] !== COSM_DESIGN_TEMPLATE ? cosm_tint_clean($item['tint'] ?? null) : null,
        'created_at' => !empty($item['created_at']) ? (strtotime((string)$item['created_at']) ?: 0) : 0,
        'offer' => $offer,
    ];
}

/** Un Set come lo vede la pagina. */
function cosm_set_public(array $set, array $items, array $owned, array $rotation, string $lang, array $lastSeen = [], ?int $now = null, int $premiumPct = 0): array
{
    $en = $lang === 'en';
    $offer = cosm_offer_premium(cosm_set_offer($set, $items, $owned, $rotation, $now), $premiumPct);
    return [
        'id' => (int)$set['id'],
        'slug' => (string)$set['slug'],
        'name' => $en && trim((string)$set['name_en']) !== '' ? (string)$set['name_en'] : (string)$set['name_it'],
        'desc' => $en && trim((string)$set['desc_en']) !== '' ? (string)$set['desc_en'] : (string)$set['desc_it'],
        'rarity' => (string)$set['rarity'],
        'palette' => cosm_palette_list($set['palette']),
        'emblem' => (string)($set['emblem'] ?? $set['slug']),
        'discount_pct' => (int)$set['discount_pct'],
        'pool' => (string)$set['pool'],
        'pieces' => array_map('intval', $set['pieces']),
        'owned_count' => count(array_filter($set['pieces'], static fn(int $id): bool => !empty($owned[$id]))),
        'last_seen' => $lastSeen[cosm_variant_lead($set)] ?? null,
        'group' => cosm_variant_lead($set), // varianti di colore: l'id del Set principale
        'offer' => $offer,
    ];
}
