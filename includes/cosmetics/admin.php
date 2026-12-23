<?php

declare(strict_types=1);

/**
 * Shop Godos — il pannello admin (piano § 11): catalogo, Set, calendario
 * della vetrina, vendite e rimborsi, impostazioni.
 *
 * L'endpoint e' api/admin/cosmetics.php; qui la logica, che lancia
 * CosmAdminError con un messaggio da mostrare.
 *
 * Permessi (decisione D13): cio' che cambia quanto si paga o cosa si puo'
 * comprare (prezzi, sconti, pezzi dei Set, attivo, archivio, date e pezzi
 * contati, rimborsi, impostazioni) e' solo dell'owner. Gli admin vedono
 * tutto, cambiano testi e aspetto, creano pezzi come bozze (spenti) e
 * preparano la vetrina delle prossime settimane.
 */

require_once __DIR__ . '/rewards.php';
require_once __DIR__ . '/loadout.php';
require_once __DIR__ . '/render.php';
require_once __DIR__ . '/state.php'; // cosm_badge_art()

class CosmAdminError extends RuntimeException
{
}

const COSM_ADMIN_SLOT_LABELS = [
    'frame' => 'Cornice', 'profile_fx' => 'Effetto profilo', 'name_style' => 'Stile nome', 'title' => 'Titolo',
    'card_theme' => 'Tema card', 'chat_flair' => 'Effetto chat', 'entrance' => 'Ingresso', 'card_sleeve' => 'Sleeve GODO!', 'badge' => 'Badge',
];

/* ── Lettura ──────────────────────────────────────────────────────────── */

/** Quello che serve alla pagina: tipi, modelli, rarita', gruppi, prezzi, regole, impostazioni. */
function cosm_admin_meta(mysqli $mysqli, array $actor): array
{
    $settings = cosm_settings($mysqli, true);
    $rules = [];
    foreach (COSM_REWARD_RULES as $rule) {
        $rules[] = ['key' => $rule, 'how' => cosm_reward_how($rule, 'it')['how'] ?? $rule];
    }
    $emblems = [];
    foreach (glob(__DIR__ . '/../../img/shopgodos/set-*.svg') ?: [] as $file) {
        $emblems[] = substr(basename($file, '.svg'), 4);
    }
    sort($emblems);
    $week = cosm_week_start();
    [, $ends] = cosm_week_bounds($week);
    return [
        'owner' => admin_is_owner_role((string)($actor['ruolo'] ?? '')),
        'slots' => COSM_ADMIN_SLOT_LABELS,
        'templates' => cosm_templates(),
        'rarities' => COSM_RARITIES,
        'pools' => COSM_POOLS,
        'set_pools' => COSM_SET_POOLS,
        'prices' => COSM_PRICES,
        // GODO!: le sleeve si creano solo dopo la loro migrazione (2026_12_17_cosmetics_sleeves.sql).
        'sleeve_ready' => function_exists('cosm_sleeve_ready') && cosm_sleeve_ready($mysqli),
        'rules' => $rules,
        'emblems' => $emblems,
        'badge_art' => badge_art_map(),
        'settings' => [
            'aperto' => (int)$settings['aperto'] === 1,
            'vetrina_set' => (int)$settings['vetrina_set'],
            'vetrina_pezzi' => (int)$settings['vetrina_pezzi'],
            'pausa_set' => (int)$settings['pausa_set'],
            'pausa_pezzi' => (int)$settings['pausa_pezzi'],
            'affare_sconto' => (int)$settings['affare_sconto'],
            'mitici_set' => (int)$settings['mitici_set'],
            'sconto_premium' => (int)($settings['sconto_premium'] ?? 0),
            'musica_attiva' => (int)($settings['musica_attiva'] ?? 0) === 1,
            'musica_url' => (string)($settings['musica_url'] ?? ''),
            'musica_titolo' => (string)($settings['musica_titolo'] ?? ''),
            'musica_volume' => (int)($settings['musica_volume'] ?? 30),
            'musica_ok' => cosm_music_url_ok((string)($settings['musica_url'] ?? '')),
        ],
        'week' => ['start' => $week, 'ends_at' => $ends],
        'me' => ['id' => (int)$actor['id'], 'username' => (string)$actor['username'], 'avatar' => '/includes/get_pfp.php?id=' . (int)$actor['id'] . '&size=256',
            'avatar_s' => '/includes/get_pfp.php?id=' . (int)$actor['id'] . '&size=96', 'name' => (string)$actor['username']],
    ];
}

/** Il catalogo per la tabella: tutti i pezzi con quanti li hanno e quanto hanno reso. */
function cosm_admin_items(mysqli $mysqli): array
{
    $items = cosm_items($mysqli, true);
    $sets = cosm_sets($mysqli, true);
    $owners = [];
    foreach (cosm_rows($mysqli, 'SELECT item_id, COUNT(*) AS n FROM user_cosmetics GROUP BY item_id') as $r) {
        $owners[(int)$r['item_id']] = (int)$r['n'];
    }
    $sold = [];
    foreach (cosm_rows($mysqli, "SELECT ref_id, COUNT(*) AS n, SUM(price_godos) AS g FROM cosmetic_purchases
        WHERE kind = 'item' AND refunded_at IS NULL GROUP BY ref_id") as $r) {
        $sold[(int)$r['ref_id']] = ['n' => (int)$r['n'], 'godos' => (int)$r['g']];
    }
    $art = cosm_badge_art($mysqli, $items);
    $out = [];
    foreach ($items as $it) {
        $set = $it['set_id'] !== null ? ($sets[$it['set_id']] ?? null) : null;
        $out[] = [
            'id' => (int)$it['id'], 'slug' => (string)$it['slug'], 'slot' => (string)$it['slot'], 'template' => (string)$it['template'],
            'design' => (string)$it['template'] === COSM_DESIGN_TEMPLATE ? cosm_design_clean((string)$it['slot'], $it['params'] ?? null) : null,
            'palette' => cosm_palette_list($it['palette']), 'rarity' => (string)$it['rarity'], 'price' => (int)$it['price_godos'],
            'pool' => (string)$it['pool'], 'unlock_rule' => $it['unlock_rule'], 'name_it' => (string)$it['name_it'], 'name_en' => (string)$it['name_en'],
            'desc_it' => (string)$it['desc_it'], 'desc_en' => (string)$it['desc_en'],
            'set' => $set ? ['id' => (int)$set['id'], 'slug' => (string)$set['slug'], 'name' => (string)$set['name_it']] : null,
            'badge_id' => $it['badge_id'] !== null ? (int)$it['badge_id'] : null,
            'badge_img' => $art[$it['badge_id'] ?? 0]['img'] ?? null,
            'stock_total' => $it['stock_total'] !== null ? (int)$it['stock_total'] : null,
            'stock_left' => $it['stock_left'] !== null ? (int)$it['stock_left'] : null,
            'available_from' => $it['available_from'], 'available_until' => $it['available_until'],
            'active' => (int)$it['active'] === 1, 'archived' => $it['archived_at'] !== null,
            'owners' => $owners[(int)$it['id']] ?? 0, 'sold' => $sold[(int)$it['id']] ?? ['n' => 0, 'godos' => 0],
            // Varianti di colore: id del principale del gruppo (null = principale o da solo) e la tinta.
            'variant_of' => !empty($it['variant_of']) ? (int)$it['variant_of'] : null, 'tint' => cosm_tint_clean($it['tint'] ?? null),
        ];
    }
    return $out;
}

/** I Set con i pezzi, chi li ha completi e quanto hanno reso. */
function cosm_admin_sets(mysqli $mysqli): array
{
    $sets = cosm_sets($mysqli, true);
    $sold = [];
    foreach (cosm_rows($mysqli, "SELECT ref_id, COUNT(*) AS n, SUM(price_godos) AS g FROM cosmetic_purchases
        WHERE kind = 'set' AND refunded_at IS NULL GROUP BY ref_id") as $r) {
        $sold[(int)$r['ref_id']] = ['n' => (int)$r['n'], 'godos' => (int)$r['g']];
    }
    $out = [];
    foreach ($sets as $set) {
        $complete = 0;
        if ($set['pieces']) {
            $marks = implode(',', array_fill(0, count($set['pieces']), '?'));
            $complete = (int)(cosm_row($mysqli, "SELECT COUNT(*) AS n FROM (SELECT user_id FROM user_cosmetics WHERE item_id IN ($marks)
                GROUP BY user_id HAVING COUNT(*) = ?) t", str_repeat('i', count($set['pieces'])) . 'i', [...$set['pieces'], count($set['pieces'])])['n'] ?? 0);
        }
        $out[] = [
            'id' => (int)$set['id'], 'slug' => (string)$set['slug'], 'name_it' => (string)$set['name_it'], 'name_en' => (string)$set['name_en'],
            'desc_it' => (string)$set['desc_it'], 'desc_en' => (string)$set['desc_en'], 'rarity' => (string)$set['rarity'],
            'palette' => cosm_palette_list($set['palette']), 'discount_pct' => (int)$set['discount_pct'], 'pool' => (string)$set['pool'],
            'emblem' => (string)($set['emblem'] ?: $set['slug']), 'badge_id' => $set['badge_id'] !== null ? (int)$set['badge_id'] : null,
            'available_from' => $set['available_from'], 'available_until' => $set['available_until'],
            'active' => (int)$set['active'] === 1, 'archived' => $set['archived_at'] !== null,
            'pieces' => array_map('intval', $set['pieces']), 'complete' => $complete, 'sold' => $sold[(int)$set['id']] ?? ['n' => 0, 'godos' => 0],
            'variant_of' => !empty($set['variant_of']) ? (int)$set['variant_of'] : null, // versione di colore di un altro Set
        ];
    }
    return $out;
}

/** I badge personalizzati (per i pezzi di tipo badge). */
function cosm_admin_badges(mysqli $mysqli): array
{
    if (!auth_table_exists($mysqli, 'custom_badges')) {
        return [];
    }
    return array_map(static fn(array $b): array => [
        'id' => (int)$b['id'], 'name' => (string)$b['name'], 'img' => cosm_badge_image($b['image_url'] ?? null, (int)$b['id'], $b['icon'], $b['badge_type']), 'color' => (string)($b['color'] ?? ''),
    ], cosm_rows($mysqli, 'SELECT id, name, image_url, color, badge_type, ' . (auth_column_exists($mysqli, 'custom_badges', 'icon') ? 'icon' : 'NULL AS icon') . ' FROM custom_badges ORDER BY name ASC LIMIT 500'));
}

/* ── Catalogo: scrittura ──────────────────────────────────────────────── */

function cosm_admin_text($value, string $label, int $max, bool $required = false): string
{
    $value = trim((string)preg_replace('/\s+/u', ' ', (string)$value));
    if ($value === '' && $required) {
        throw new CosmAdminError("$label: campo obbligatorio.");
    }
    if (mb_strlen($value, 'UTF-8') > $max) {
        throw new CosmAdminError("$label: al massimo $max caratteri.");
    }
    return $value;
}

/** 'YYYY-MM-DDTHH:MM' o vuoto → 'YYYY-MM-DD HH:MM:00' o null. */
function cosm_admin_datetime($value, string $label): ?string
{
    $value = trim((string)$value);
    if ($value === '') {
        return null;
    }
    $ts = strtotime($value);
    if ($ts === false) {
        throw new CosmAdminError("$label: data non valida.");
    }
    return date('Y-m-d H:i:s', $ts);
}

function cosm_admin_palette($value): ?string
{
    if (is_array($value)) {
        $value = implode(',', array_map('strval', $value));
    }
    return cosm_palette_clean((string)$value);
}

/** Uno slug libero dal nome: minuscole, trattini, unico. */
function cosm_admin_slug(mysqli $mysqli, string $table, string $base): string
{
    $base = strtolower((string)iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $base));
    $base = trim((string)preg_replace('/[^a-z0-9]+/', '-', $base), '-');
    $base = substr($base !== '' ? $base : 'pezzo', 0, 56);
    $slug = $base;
    for ($n = 2; cosm_row($mysqli, "SELECT 1 AS x FROM `$table` WHERE slug = ? LIMIT 1", 's', [$slug]); $n++) {
        $slug = $base . '-' . $n;
    }
    return $slug;
}

/**
 * Crea ($in['id'] vuoto) o modifica un pezzo. Restituisce l'id.
 * Il tipo non cambia dopo la creazione (romperebbe i look di chi lo ha).
 */
function cosm_admin_item_save(mysqli $mysqli, array $in, array $actor): int
{
    $owner = admin_is_owner_role((string)($actor['ruolo'] ?? ''));
    $id = (int)($in['id'] ?? 0);
    $cur = $id > 0 ? cosm_row($mysqli, 'SELECT * FROM cosmetic_items WHERE id = ? LIMIT 1', 'i', [$id]) : null;
    if ($id > 0 && !$cur) {
        throw new CosmAdminError('Pezzo non trovato.');
    }

    $slot = $cur ? (string)$cur['slot'] : (string)($in['slot'] ?? '');
    if (!cosm_slot_valid($slot)) {
        throw new CosmAdminError('Tipo non valido.');
    }
    if ($slot === 'card_sleeve' && !cosm_sleeve_ready($mysqli)) {
        throw new CosmAdminError('Le sleeve di GODO! arrivano con la migrazione migrations/2026_12_17_cosmetics_sleeves.sql: applicala prima.');
    }
    $template = (string)($in['template'] ?? ($cur['template'] ?? ''));
    if (!cosm_template_valid($slot, $template)) {
        throw new CosmAdminError('Modello non valido per questo tipo.');
    }
    $rarity = (string)($in['rarity'] ?? ($cur['rarity'] ?? 'comune'));
    if (!in_array($rarity, COSM_RARITIES, true)) {
        throw new CosmAdminError('Rarità non valida.');
    }
    $nameIt = cosm_admin_text($in['name_it'] ?? ($cur['name_it'] ?? ''), 'Nome IT', 80, true);
    $nameEn = cosm_admin_text($in['name_en'] ?? ($cur['name_en'] ?? ''), 'Nome EN', 80);
    $descIt = cosm_admin_text($in['desc_it'] ?? ($cur['desc_it'] ?? ''), 'Descrizione IT', 240);
    $descEn = cosm_admin_text($in['desc_en'] ?? ($cur['desc_en'] ?? ''), 'Descrizione EN', 240);
    $palette = array_key_exists('palette', $in) ? cosm_admin_palette($in['palette']) : ($cur['palette'] ?? null);
    // Varianti di colore: la tinta (solo i modelli del codice; quelli su misura hanno i loro colori).
    $tint = array_key_exists('tint', $in) ? cosm_tint_clean((string)$in['tint']) : cosm_tint_clean($cur['tint'] ?? null);
    $hasTint = cosm_variants_ready($mysqli);

    // R8: l'aspetto su misura, controllato qui e salvato in params (JSON con le
    // barre non scappate: la pulizia dei file cerca /img/cosmetici/… come testo).
    $params = $cur['params'] ?? null;
    $wasDesign = $cur && (string)$cur['template'] === COSM_DESIGN_TEMPLATE;
    if ($template === COSM_DESIGN_TEMPLATE) {
        if (array_key_exists('design', $in) || !$wasDesign) {
            try {
                $design = cosm_design_clean($slot, $in['design'] ?? null, true);
            } catch (CosmDesignError $e) {
                throw new CosmAdminError($e->getMessage());
            }
            $params = json_encode($design, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        // La tavolozza dei pezzi su misura sono i loro colori principali (tessere, versioni leggere).
        $palette = cosm_palette_clean(cosm_design_palette(cosm_design_clean($slot, $params) ?? []));
    } elseif ($wasDesign) {
        $params = null;
    }

    // Solo owner: prezzo, gruppo, regola, attivo, date, pezzi contati, badge collegato.
    $price = $cur ? (int)$cur['price_godos'] : cosm_suggested_price($slot, $rarity);
    $pool = $cur ? (string)$cur['pool'] : (in_array($rarity, ['comune', 'raro'], true) ? 'permanente' : 'rotazione');
    $rule = $cur['unlock_rule'] ?? null;
    $active = $cur ? (int)$cur['active'] : 0;
    $from = $cur['available_from'] ?? null;
    $until = $cur['available_until'] ?? null;
    $stockTotal = $cur && $cur['stock_total'] !== null ? (int)$cur['stock_total'] : null;
    $stockLeft = $cur && $cur['stock_left'] !== null ? (int)$cur['stock_left'] : null;
    $badgeId = $cur && $cur['badge_id'] !== null ? (int)$cur['badge_id'] : null;
    if ($owner) {
        if (array_key_exists('price', $in)) {
            $price = (int)$in['price'];
            if ($price < 0 || $price > 1000000) {
                throw new CosmAdminError('Prezzo: da 0 a 1.000.000 Godos.');
            }
        }
        if (array_key_exists('pool', $in)) {
            $pool = (string)$in['pool'];
            if (!in_array($pool, COSM_POOLS, true)) {
                throw new CosmAdminError('Gruppo non valido.');
            }
        }
        if (array_key_exists('unlock_rule', $in)) {
            $rule = trim((string)$in['unlock_rule']) !== '' ? (string)$in['unlock_rule'] : null;
        }
        if (array_key_exists('active', $in)) {
            $active = !empty($in['active']) ? 1 : 0;
        }
        if (array_key_exists('available_from', $in)) {
            $from = cosm_admin_datetime($in['available_from'], 'Disponibile dal');
        }
        if (array_key_exists('available_until', $in)) {
            $until = cosm_admin_datetime($in['available_until'], 'Disponibile fino al');
        }
        if (array_key_exists('stock_total', $in)) {
            $newTotal = trim((string)$in['stock_total']) === '' ? null : (int)$in['stock_total'];
            if ($newTotal !== null && ($newTotal < 1 || $newTotal > 1000000)) {
                throw new CosmAdminError('Pezzi contati: da 1 a 1.000.000, o vuoto per nessun limite.');
            }
            if ($newTotal !== $stockTotal) {
                // Quelli gia' venduti restano venduti.
                $soldOut = $stockTotal !== null ? max(0, $stockTotal - (int)$stockLeft) : 0;
                $stockLeft = $newTotal === null ? null : max(0, $newTotal - $soldOut);
                $stockTotal = $newTotal;
            }
        }
        if (array_key_exists('badge_id', $in) && $slot === 'badge') {
            $badgeId = (int)$in['badge_id'] ?: null;
        }
    } elseif (!$cur) {
        $badgeId = $slot === 'badge' ? ((int)($in['badge_id'] ?? 0) ?: null) : null;
    }
    if ($pool === 'esclusivo') {
        if ($rule !== null && !in_array($rule, COSM_REWARD_RULES, true)) {
            throw new CosmAdminError('Regola non valida per il pezzo esclusivo.');
        }
        $price = 0;
    } else {
        $rule = null;
    }
    if ($from !== null && $until !== null && strtotime($until) <= strtotime($from)) {
        throw new CosmAdminError('La fine deve venire dopo l\'inizio.');
    }
    // R8: un badge fatto (o ritoccato) insieme al pezzo: prima il badge, poi il pezzo che lo vende.
    if ($slot === 'badge' && is_array($in['badge'] ?? null)) {
        // Il badge prende il nome del pezzo se non ne ha uno suo.
        $badgeId = cosm_admin_badge_save($mysqli, ['id' => $badgeId ?? 0] + $in['badge'] + ['name' => $nameIt, 'name_en' => $nameEn], $actor);
    }
    if ($slot === 'badge') {
        if ($badgeId === null || !cosm_row($mysqli, 'SELECT id FROM custom_badges WHERE id = ? LIMIT 1', 'i', [$badgeId])) {
            throw new CosmAdminError('Un pezzo di tipo badge va collegato a un badge esistente.');
        }
    }

    if ($cur) {
        cosm_exec($mysqli, 'UPDATE cosmetic_items SET template = ?, palette = ?, params = ?, rarity = ?, name_it = ?, name_en = ?, desc_it = ?, desc_en = ?,
            price_godos = ?, pool = ?, unlock_rule = ?, active = ?, available_from = ?, available_until = ?, stock_total = ?, stock_left = ?, badge_id = ?
            WHERE id = ?', 'ssssssssississiiii',
            [$template, $palette, $params, $rarity, $nameIt, $nameEn, $descIt, $descEn, $price, $pool, $rule, $active, $from, $until, $stockTotal, $stockLeft, $badgeId, $id]);
        if ($hasTint) {
            cosm_exec($mysqli, 'UPDATE cosmetic_items SET tint = ? WHERE id = ?', 'si', [$template === COSM_DESIGN_TEMPLATE ? null : $tint, $id]);
        }
        cosm_catalog_refresh($mysqli);
        $changed = (string)$cur['template'] !== $template || (string)$cur['palette'] !== (string)$palette || (string)$cur['rarity'] !== $rarity
            || (string)($cur['tint'] ?? '') !== (string)($template === COSM_DESIGN_TEMPLATE ? '' : ($tint ?? ''))
            || (string)$cur['name_it'] !== $nameIt || (string)$cur['name_en'] !== $nameEn || (string)($cur['params'] ?? '') !== (string)$params;
        if ($changed) {
            // Chi lo indossa vede subito il pezzo nuovo (chat, classifiche, profilo).
            cosm_render_rebuild_item($mysqli, $id);
        }
        if ($wasDesign && (string)($cur['params'] ?? '') !== (string)$params) {
            cosm_admin_media_cleanup($mysqli, cosm_design_media(cosm_design_clean($slot, $cur['params']) ?? []), (int)$actor['id']);
        }
        return $id;
    }

    $slug = cosm_admin_slug($mysqli, 'cosmetic_items', ($slot === 'frame' ? 'cornice-' : ($slot === 'title' ? 'titolo-' : $slot . '-')) . $nameIt);
    $position = (int)(cosm_row($mysqli, 'SELECT COALESCE(MAX(position), 0) + 10 AS p FROM cosmetic_items')['p'] ?? 10);
    cosm_exec($mysqli, 'INSERT INTO cosmetic_items (slug, slot, template, palette, params, name_it, name_en, desc_it, desc_en, rarity, price_godos, pool, unlock_rule,
        active, available_from, available_until, stock_total, stock_left, badge_id, position) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        'ssssssssssississiiii',
        [$slug, $slot, $template, $palette, $params, $nameIt, $nameEn, $descIt, $descEn, $rarity, $price, $pool, $rule, $owner ? $active : 0, $from, $until, $stockTotal, $stockTotal, $badgeId, $position]);
    $newId = (int)$mysqli->insert_id;
    cosm_catalog_refresh($mysqli);
    return $newId;
}

/** «Duplica come variante»: una copia spenta, fuori dai Set, con lo slug nuovo. */
function cosm_admin_item_duplicate(mysqli $mysqli, int $id): int
{
    $cur = cosm_row($mysqli, 'SELECT * FROM cosmetic_items WHERE id = ? LIMIT 1', 'i', [$id]);
    if (!$cur) {
        throw new CosmAdminError('Pezzo non trovato.');
    }
    $slug = cosm_admin_slug($mysqli, 'cosmetic_items', (string)$cur['slug'] . '-variante');
    $name = mb_substr((string)$cur['name_it'] . ' (variante)', 0, 80, 'UTF-8');
    $nameEn = trim((string)$cur['name_en']) !== '' ? mb_substr((string)$cur['name_en'] . ' (variant)', 0, 80, 'UTF-8') : '';
    $position = (int)(cosm_row($mysqli, 'SELECT COALESCE(MAX(position), 0) + 10 AS p FROM cosmetic_items')['p'] ?? 10);
    $pool = (string)$cur['pool'] === 'esclusivo' && !empty($cur['unlock_rule']) ? 'rotazione' : (string)$cur['pool'];
    cosm_exec($mysqli, 'INSERT INTO cosmetic_items (slug, slot, template, palette, params, name_it, name_en, desc_it, desc_en, rarity, price_godos, pool,
        active, stock_total, stock_left, badge_id, position) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)', 'ssssssssssisiiii',
        [$slug, $cur['slot'], $cur['template'], $cur['palette'], $cur['params'] ?? null, $name, $nameEn, $cur['desc_it'], $cur['desc_en'], $cur['rarity'], (int)$cur['price_godos'], $pool,
            $cur['stock_total'] !== null ? (int)$cur['stock_total'] : null, $cur['stock_total'] !== null ? (int)$cur['stock_total'] : null,
            $cur['badge_id'] !== null ? (int)$cur['badge_id'] : null, $position]);
    $newId = (int)$mysqli->insert_id;
    cosm_catalog_refresh($mysqli);
    return $newId;
}

/* ── Varianti di colore ──────────────────────────────────────────────── */

/** Il principale del gruppo di un pezzo (o di un Set): la riga, o null. */
function cosm_admin_variant_lead_row(mysqli $mysqli, string $table, int $id): ?array
{
    $row = cosm_row($mysqli, "SELECT * FROM `$table` WHERE id = ? LIMIT 1", 'i', [$id]);
    if ($row && !empty($row['variant_of'])) {
        $row = cosm_row($mysqli, "SELECT * FROM `$table` WHERE id = ? LIMIT 1", 'i', [(int)$row['variant_of']]) ?? $row;
    }
    return $row;
}

/**
 * «Aggiungi colore»: una copia del pezzo ($in['id']) con il nome, la tavolozza e la tinta nuovi, nello stesso gruppo
 * (variant_of = il principale). Fuori dai Set; spenta se non la accende l'owner. Restituisce l'id.
 */
function cosm_admin_variant_add(mysqli $mysqli, array $in, array $actor): int
{
    if (!cosm_variants_ready($mysqli)) {
        throw new CosmAdminError('Le varianti di colore non sono pronte: lancia la migrazione 2026_12_09_varianti_colore.sql.');
    }
    $owner = admin_is_owner_role((string)($actor['ruolo'] ?? ''));
    $src = cosm_row($mysqli, 'SELECT i.*, si.set_id FROM cosmetic_items i LEFT JOIN cosmetic_set_items si ON si.item_id = i.id WHERE i.id = ? LIMIT 1', 'i', [(int)($in['id'] ?? 0)]);
    if (!$src) {
        throw new CosmAdminError('Pezzo non trovato.');
    }
    if ($src['set_id'] !== null) {
        throw new CosmAdminError('Questo pezzo fa parte di un Set: per un altro colore fai una versione di colore del Set intero.');
    }
    if ((string)$src['slot'] === 'badge') {
        throw new CosmAdminError('I badge non hanno varianti di colore.');
    }
    $lead = !empty($src['variant_of']) ? (int)$src['variant_of'] : (int)$src['id'];
    $nameIt = cosm_admin_text($in['name_it'] ?? '', 'Nome IT', 80, true);
    $nameEn = cosm_admin_text($in['name_en'] ?? '', 'Nome EN', 80);
    $palette = array_key_exists('palette', $in) ? cosm_admin_palette($in['palette']) : ($src['palette'] ?? null);
    $isDesign = (string)$src['template'] === COSM_DESIGN_TEMPLATE;
    $tint = $isDesign ? null : cosm_tint_clean((string)($in['tint'] ?? ''));
    $price = (int)$src['price_godos'];
    if ($owner && array_key_exists('price', $in)) {
        $price = (int)$in['price'];
        if ($price < 0 || $price > 1000000) {
            throw new CosmAdminError('Prezzo: da 0 a 1.000.000 Godos.');
        }
    }
    $active = $owner && !empty($in['active']) ? 1 : 0;
    $slug = cosm_admin_slug($mysqli, 'cosmetic_items', (string)$src['slug'] . '-' . $nameIt);
    $position = (int)$src['position'] + 1;
    $pool = (string)$src['pool'] === 'esclusivo' && !empty($src['unlock_rule']) ? 'rotazione' : (string)$src['pool'];
    if ($pool === 'esclusivo') {
        $price = 0;
    }
    cosm_exec($mysqli, 'INSERT INTO cosmetic_items (slug, slot, template, palette, params, name_it, name_en, desc_it, desc_en, rarity, price_godos, pool,
        active, available_from, available_until, stock_total, stock_left, position, variant_of, tint) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        'ssssssssssisissiiiis',
        [$slug, $src['slot'], $src['template'], $palette, $src['params'] ?? null, $nameIt, $nameEn, $src['desc_it'], $src['desc_en'], $src['rarity'], $price, $pool,
            $active, $src['available_from'], $src['available_until'], $src['stock_total'] !== null ? (int)$src['stock_total'] : null,
            $src['stock_total'] !== null ? (int)$src['stock_total'] : null, $position, $lead, $tint]);
    $newId = (int)$mysqli->insert_id;
    cosm_catalog_refresh($mysqli);
    return $newId;
}

/**
 * Collega un pezzo al gruppo di un altro ($lead > 0) o lo toglie dal suo gruppo ($lead = 0). Se si toglie il
 * principale, il primo degli altri colori diventa il principale. Stesso tipo, niente pezzi dei Set.
 */
function cosm_admin_variant_link(mysqli $mysqli, int $id, int $leadId): void
{
    if (!cosm_variants_ready($mysqli)) {
        throw new CosmAdminError('Le varianti di colore non sono pronte: lancia la migrazione 2026_12_09_varianti_colore.sql.');
    }
    $it = cosm_row($mysqli, 'SELECT i.*, si.set_id FROM cosmetic_items i LEFT JOIN cosmetic_set_items si ON si.item_id = i.id WHERE i.id = ? LIMIT 1', 'i', [$id]);
    if (!$it) {
        throw new CosmAdminError('Pezzo non trovato.');
    }
    $others = cosm_rows($mysqli, 'SELECT id FROM cosmetic_items WHERE variant_of = ? ORDER BY position ASC, id ASC', 'i', [$id]);
    if ($leadId === 0) {
        if (!empty($it['variant_of'])) {
            cosm_exec($mysqli, 'UPDATE cosmetic_items SET variant_of = NULL WHERE id = ?', 'i', [$id]);
        } elseif ($others) {
            $newLead = (int)$others[0]['id'];
            cosm_exec($mysqli, 'UPDATE cosmetic_items SET variant_of = NULL WHERE id = ?', 'i', [$newLead]);
            cosm_exec($mysqli, 'UPDATE cosmetic_items SET variant_of = ? WHERE variant_of = ?', 'ii', [$newLead, $id]);
        }
        cosm_catalog_refresh($mysqli);
        return;
    }
    $lead = cosm_row($mysqli, 'SELECT i.*, si.set_id FROM cosmetic_items i LEFT JOIN cosmetic_set_items si ON si.item_id = i.id WHERE i.id = ? LIMIT 1', 'i', [$leadId]);
    if (!$lead) {
        throw new CosmAdminError('Pezzo principale non trovato.');
    }
    if (!empty($lead['variant_of'])) {
        $leadId = (int)$lead['variant_of'];
        $lead = cosm_row($mysqli, 'SELECT i.*, si.set_id FROM cosmetic_items i LEFT JOIN cosmetic_set_items si ON si.item_id = i.id WHERE i.id = ? LIMIT 1', 'i', [$leadId]);
    }
    if (!$lead || $leadId === $id) {
        throw new CosmAdminError('Scegli un altro pezzo.');
    }
    if ((string)$lead['slot'] !== (string)$it['slot']) {
        throw new CosmAdminError('I colori di un pezzo devono essere dello stesso tipo.');
    }
    if ($it['set_id'] !== null || $lead['set_id'] !== null) {
        throw new CosmAdminError('I pezzi dei Set cambiano colore con le versioni di colore del Set.');
    }
    // Il pezzo e i suoi eventuali colori passano tutti nel gruppo nuovo.
    cosm_exec($mysqli, 'UPDATE cosmetic_items SET variant_of = ? WHERE id = ? OR variant_of = ?', 'iii', [$leadId, $id, $id]);
    cosm_catalog_refresh($mysqli);
}

/**
 * «Nuova versione di colore» di un Set: un Set nuovo (spento, stesso emblema e badge) con una copia di ogni pezzo,
 * ognuna nel gruppo di colore del pezzo di partenza, con la tinta scelta. I nomi dei pezzi prendono il nome del colore
 * (i titoli no: il nome di un titolo e' quello che si legge). Solo owner. Restituisce l'id del Set nuovo.
 */
function cosm_admin_set_variant_add(mysqli $mysqli, array $in, array $actor): int
{
    if (!admin_is_owner_role((string)($actor['ruolo'] ?? ''))) {
        throw new CosmAdminError('Solo l\'owner crea i Set.');
    }
    if (!cosm_variants_ready($mysqli)) {
        throw new CosmAdminError('Le varianti di colore non sono pronte: lancia la migrazione 2026_12_09_varianti_colore.sql.');
    }
    $src = cosm_row($mysqli, 'SELECT * FROM cosmetic_sets WHERE id = ? LIMIT 1', 'i', [(int)($in['id'] ?? 0)]);
    if (!$src) {
        throw new CosmAdminError('Set non trovato.');
    }
    $lead = !empty($src['variant_of']) ? (int)$src['variant_of'] : (int)$src['id'];
    $nameIt = cosm_admin_text($in['name_it'] ?? '', 'Nome IT', 80, true);
    $nameEn = cosm_admin_text($in['name_en'] ?? '', 'Nome EN', 80);
    $labelIt = cosm_admin_text($in['label_it'] ?? '', 'Colore IT', 24, true);
    $labelEn = cosm_admin_text($in['label_en'] ?? '', 'Colore EN', 24) ?: $labelIt;
    $tint = cosm_tint_clean((string)($in['tint'] ?? ''));
    $swatch = cosm_admin_palette($in['swatch'] ?? '');
    if ($tint === null) {
        throw new CosmAdminError('Scegli la tinta: senza, il Set sarebbe uguale a quello di partenza.');
    }
    $palette = $swatch !== null ? implode(',', array_slice(array_merge(explode(',', $swatch), array_slice(cosm_palette_list($src['palette']), 1)), 0, 3)) : $src['palette'];
    $emblem = (string)($src['emblem'] ?: (cosm_row($mysqli, 'SELECT slug FROM cosmetic_sets WHERE id = ?', 'i', [$lead])['slug'] ?? 'generico'));

    $mysqli->begin_transaction();
    try {
        $slug = cosm_admin_slug($mysqli, 'cosmetic_sets', (string)$src['slug'] . '-' . $labelIt);
        cosm_exec($mysqli, 'INSERT INTO cosmetic_sets (slug, name_it, name_en, desc_it, desc_en, rarity, palette, discount_pct, pool, badge_id, emblem,
            available_from, available_until, active, position, variant_of) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)', 'sssssssisisssii',
            [$slug, $nameIt, $nameEn, $src['desc_it'], $src['desc_en'], $src['rarity'], $palette, (int)$src['discount_pct'], $src['pool'],
                $src['badge_id'] !== null ? (int)$src['badge_id'] : null, $emblem, $src['available_from'], $src['available_until'], (int)$src['position'] + 1, $lead]);
        $setId = (int)$mysqli->insert_id;
        $pieces = cosm_rows($mysqli, 'SELECT i.*, si.position AS set_pos FROM cosmetic_set_items si JOIN cosmetic_items i ON i.id = si.item_id
            WHERE si.set_id = ? ORDER BY si.position ASC, i.id ASC', 'i', [(int)$src['id']]);
        foreach ($pieces as $p) {
            if ((string)$p['slot'] === 'badge') {
                continue; // un badge non cambia colore: resta solo nel Set di partenza
            }
            $isDesign = (string)$p['template'] === COSM_DESIGN_TEMPLATE;
            $pName = (string)$p['slot'] === 'title' ? (string)$p['name_it'] : mb_substr(trim((string)$p['name_it'] . ' ' . $labelIt), 0, 80, 'UTF-8');
            $pNameEn = (string)$p['slot'] === 'title' ? (string)$p['name_en'] : (trim((string)$p['name_en']) !== '' ? mb_substr(trim((string)$p['name_en'] . ' ' . $labelEn), 0, 80, 'UTF-8') : '');
            $pSlug = cosm_admin_slug($mysqli, 'cosmetic_items', (string)$p['slug'] . '-' . $labelIt);
            $pLead = !empty($p['variant_of']) ? (int)$p['variant_of'] : (int)$p['id'];
            cosm_exec($mysqli, 'INSERT INTO cosmetic_items (slug, slot, template, palette, params, name_it, name_en, desc_it, desc_en, rarity, price_godos, pool,
                active, position, variant_of, tint) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?)', 'ssssssssssisiis',
                [$pSlug, $p['slot'], $p['template'], $p['palette'], $p['params'] ?? null, $pName, $pNameEn, $p['desc_it'], $p['desc_en'], $p['rarity'],
                    (int)$p['price_godos'], $p['pool'], (int)$p['position'] + 1, $pLead, $isDesign ? null : $tint]);
            $newItem = (int)$mysqli->insert_id;
            cosm_exec($mysqli, 'INSERT INTO cosmetic_set_items (set_id, item_id, position) VALUES (?, ?, ?)', 'iii', [$setId, $newItem, (int)$p['set_pos']]);
        }
        $mysqli->commit();
    } catch (Throwable $e) {
        $mysqli->rollback();
        throw $e instanceof CosmAdminError ? $e : new CosmAdminError('Versione di colore non creata: ' . $e->getMessage());
    }
    cosm_catalog_refresh($mysqli);
    return $setId;
}

/** Archivia (o ripristina): non si vende piu', chi lo ha lo tiene e lo usa. */
function cosm_admin_item_archive(mysqli $mysqli, int $id, bool $archived): void
{
    if (!cosm_row($mysqli, 'SELECT id FROM cosmetic_items WHERE id = ? LIMIT 1', 'i', [$id])) {
        throw new CosmAdminError('Pezzo non trovato.');
    }
    cosm_exec($mysqli, 'UPDATE cosmetic_items SET archived_at = ' . ($archived ? 'COALESCE(archived_at, NOW())' : 'NULL') . ' WHERE id = ?', 'i', [$id]);
    cosm_catalog_refresh($mysqli);
}

/** Cancella i file del pannello che un pezzo non usa piu' (se nessun altro li usa). */
function cosm_admin_media_cleanup(mysqli $mysqli, array $files, int $actorId): void
{
    if ($files && function_exists('admin_media_cleanup')) {
        admin_media_cleanup($mysqli, $files, $actorId);
    }
}

/* ── Badge (R8) ───────────────────────────────────────────────────────── */

const COSM_ADMIN_BADGE_ANIMS = ['none', 'pulse', 'shine', 'float', 'glitch'];

/**
 * Che badge e'. Gli speciali (premium, duelli, staff) si modificano con un
 * avviso; premium, duelli e Set non si mettono in vendita (si ottengono altrove).
 */
function cosm_admin_badge_kind(array $b, array $setBadges, array $itemBadges): string
{
    $slug = strtolower((string)$b['slug']);
    if (str_contains($slug . ' ' . strtolower((string)$b['name']), 'premium')) {
        return 'premium';
    }
    if (isset($setBadges[(int)$b['id']])) {
        return 'set';
    }
    if (in_array((string)($b['badge_type'] ?? ''), ['duelli', 'rare'], true) || str_starts_with($slug, 'duelli-')) {
        return 'duelli';
    }
    if (isset($itemBadges[(int)$b['id']]) || str_starts_with($slug, 'shopgodos-') || str_starts_with($slug, 'badge-')) {
        return 'shop';
    }
    return 'staff';
}

/** Tutti i badge del sito per la scheda Badge: aspetto, chi li ha, se sono in vendita. */
function cosm_admin_badges_full(mysqli $mysqli): array
{
    if (!auth_table_exists($mysqli, 'custom_badges')) {
        return [];
    }
    $holders = [];
    if (auth_table_exists($mysqli, 'user_custom_badges')) {
        foreach (cosm_rows($mysqli, 'SELECT badge_id, COUNT(*) AS n FROM user_custom_badges GROUP BY badge_id') as $r) {
            $holders[(int)$r['badge_id']] = (int)$r['n'];
        }
    }
    // Il pezzo che vende il badge: quello attivo prima, poi le bozze, gli archiviati per ultimi.
    $itemBadges = [];
    foreach (cosm_items($mysqli, true) as $it) {
        if ((string)$it['slot'] !== 'badge' || $it['badge_id'] === null) {
            continue;
        }
        $rank = $it['archived_at'] !== null ? 0 : ((int)$it['active'] === 1 ? 2 : 1);
        $prev = $itemBadges[(int)$it['badge_id']] ?? null;
        if ($prev === null || $rank > $prev['rank']) {
            $itemBadges[(int)$it['badge_id']] = ['rank' => $rank, 'id' => (int)$it['id'], 'name' => (string)$it['name_it'], 'price' => (int)$it['price_godos'],
                'pool' => (string)$it['pool'], 'active' => (int)$it['active'] === 1, 'archived' => $it['archived_at'] !== null];
        }
    }
    $setBadges = [];
    foreach (cosm_sets($mysqli, true) as $set) {
        if ($set['badge_id'] !== null) {
            $setBadges[(int)$set['badge_id']] = (string)$set['name_it'];
        }
    }
    $icon = auth_column_exists($mysqli, 'custom_badges', 'icon') ? 'icon' : 'NULL AS icon';
    $out = [];
    foreach (cosm_rows($mysqli, "SELECT id, slug, name, name_en, tooltip, tooltip_en, descrizione, descrizione_en, $icon, image_url, color, glow, animation, badge_type
        FROM custom_badges ORDER BY id ASC LIMIT 2000") as $b) {
        $id = (int)$b['id'];
        $item = $itemBadges[$id] ?? null;
        unset($item['rank']);
        $out[] = [
            'id' => $id, 'slug' => (string)$b['slug'], 'name' => (string)$b['name'], 'name_en' => (string)($b['name_en'] ?? ''),
            'tooltip' => (string)($b['tooltip'] ?? ''), 'tooltip_en' => (string)($b['tooltip_en'] ?? ''),
            'desc' => (string)($b['descrizione'] ?? ''), 'desc_en' => (string)($b['descrizione_en'] ?? ''),
            'image_url' => (string)($b['image_url'] ?? ''), 'img' => cosm_badge_image($b['image_url'] ?? null, (int)$b['id'], $b['icon'] ?? null, $b['badge_type'] ?? null), 'icon' => (string)($b['icon'] ?? ''),
            'color' => (string)($b['color'] ?? ''), 'glow' => (int)($b['glow'] ?? 0) === 1, 'animation' => (string)($b['animation'] ?? 'none'),
            'kind' => cosm_admin_badge_kind($b, $setBadges, $itemBadges), 'set' => $setBadges[$id] ?? null,
            'holders' => $holders[$id] ?? 0, 'item' => $item,
        ];
    }
    return $out;
}

/**
 * Crea ($in['id'] vuoto) o modifica un badge del sito: nomi, tooltip e
 * descrizioni IT/EN, immagine (caricata nei cosmetici) o icona, colore,
 * bagliore, animazione. Chi lo ha accanto al nome lo vede subito cambiato.
 */
function cosm_admin_badge_save(mysqli $mysqli, array $in, array $actor): int
{
    if (!auth_table_exists($mysqli, 'custom_badges')) {
        throw new CosmAdminError('I badge non ci sono su questo database.');
    }
    $id = (int)($in['id'] ?? 0);
    $cur = $id > 0 ? cosm_row($mysqli, 'SELECT * FROM custom_badges WHERE id = ? LIMIT 1', 'i', [$id]) : null;
    if ($id > 0 && !$cur) {
        throw new CosmAdminError('Badge non trovato.');
    }
    $hasIcon = auth_column_exists($mysqli, 'custom_badges', 'icon');
    $name = cosm_admin_text($in['name'] ?? ($cur['name'] ?? ''), 'Nome IT', 80, true);
    $nameEn = cosm_admin_text($in['name_en'] ?? ($cur['name_en'] ?? ''), 'Nome EN', 80);
    $tip = cosm_admin_text($in['tooltip'] ?? ($cur['tooltip'] ?? ''), 'Tooltip IT', 160);
    $tipEn = cosm_admin_text($in['tooltip_en'] ?? ($cur['tooltip_en'] ?? ''), 'Tooltip EN', 160);
    $desc = cosm_admin_text($in['desc'] ?? ($cur['descrizione'] ?? ''), 'Descrizione IT', 500);
    $descEn = cosm_admin_text($in['desc_en'] ?? ($cur['descrizione_en'] ?? ''), 'Descrizione EN', 500);

    $image = $cur['image_url'] ?? null;
    $icon = $cur['icon'] ?? null;
    $look = (string)($in['look'] ?? ($image ? 'img' : 'icon'));
    if ($look === 'img') {
        $src = trim((string)($in['image_url'] ?? ''));
        if ($src !== '' && $src !== (string)$image) {
            // Un'immagine nuova arriva solo dai caricamenti dei cosmetici.
            $ok = cosm_design_url($src, 'img');
            if ($ok === null) {
                throw new CosmAdminError('Immagine del badge: caricala dal pannello (PNG, GIF, WebP, SVG o JPG).');
            }
            $image = substr($ok, 5); // come gli altri badge: il percorso dentro img/
        } elseif ($src === '' && !$image) {
            throw new CosmAdminError('Carica un\'immagine o scegli un\'icona.');
        }
        $icon = null;
    } elseif ($look === 'icon') {
        if (!$hasIcon) {
            throw new CosmAdminError('Questo database non ha le icone dei badge: usa un\'immagine.');
        }
        $icon = trim((string)($in['icon'] ?? ''));
        if (!preg_match('/^fa-(solid|regular|brands) fa-[a-z0-9-]{1,40}$/', $icon)) {
            throw new CosmAdminError('Icona: scrivi un nome come «fa-solid fa-crown».');
        }
        $image = null;
    } else {
        throw new CosmAdminError('Aspetto del badge non valido.');
    }
    $color = cosm_design_hex($in['color'] ?? ($cur['color'] ?? '')) ?? '#f5f5f7';
    $glow = array_key_exists('glow', $in) ? (!empty($in['glow']) ? 1 : 0) : (int)($cur['glow'] ?? 0);
    $anim = (string)($in['animation'] ?? ($cur['animation'] ?? 'none'));
    if (!in_array($anim, COSM_ADMIN_BADGE_ANIMS, true)) {
        throw new CosmAdminError('Animazione non valida.');
    }

    $iconSql = $hasIcon ? ', icon = ?' : '';
    if ($cur) {
        $values = [$name, $nameEn ?: null, $tip ?: null, $tipEn ?: null, $desc ?: null, $descEn ?: null, $image, $color, $glow, $anim];
        if ($hasIcon) {
            $values[] = $icon;
        }
        $values[] = $id;
        cosm_exec($mysqli, "UPDATE custom_badges SET name = ?, name_en = ?, tooltip = ?, tooltip_en = ?, descrizione = ?, descrizione_en = ?, image_url = ?, color = ?,
            glow = ?, animation = ?$iconSql WHERE id = ?", 'ssssssssis' . ($hasIcon ? 's' : '') . 'i', $values);
        if ((string)($cur['image_url'] ?? '') !== (string)$image) {
            cosm_admin_media_cleanup($mysqli, [(string)($cur['image_url'] ?? '')], (int)$actor['id']);
        }
        cosm_admin_badge_sync_names($mysqli, $cur, $name, $nameEn, $desc, $descEn);
        cosm_render_rebuild_badge($mysqli, $id);
        return $id;
    }

    $slug = cosm_admin_slug($mysqli, 'custom_badges', 'badge-' . $name);
    $cols = 'slug, name, name_en, tooltip, tooltip_en, descrizione, descrizione_en, image_url, color, glow, animation, badge_type' . ($hasIcon ? ', icon' : '');
    $values = [$slug, $name, $nameEn ?: null, $tip ?: null, $tipEn ?: null, $desc ?: null, $descEn ?: null, $image, $color, $glow, $anim, 'custom'];
    $types = 'sssssssssiss';
    if ($hasIcon) {
        $values[] = $icon;
        $types .= 's';
    }
    if (auth_column_exists($mysqli, 'custom_badges', 'created_by')) {
        $cols .= ', created_by';
        $values[] = (int)$actor['id'];
        $types .= 'i';
    }
    cosm_exec($mysqli, "INSERT INTO custom_badges ($cols) VALUES (" . implode(', ', array_fill(0, count($values), '?')) . ')', $types, $values);
    return (int)$mysqli->insert_id;
}

/** Chi ha il badge accanto al nome lo vede subito nuovo (chat, classifiche, profilo). */
/**
 * Il badge e' stato modificato: i nomi nuovi arrivano dove ce n'e' una copia.
 * - i pezzi dello Shop Godos che lo vendono (slot badge): il pezzo E' il badge,
 *   quindi stesso nome sempre; la descrizione solo se era quella del badge
 *   (o vuota), cosi' un testo scritto apposta per lo shop resta;
 * - gli oggetti del vecchio negozio Godos (godos_shop_items) che avevano
 *   proprio il nome del badge: chi li aveva chiamati in un altro modo li tiene.
 */
function cosm_admin_badge_sync_names(mysqli $mysqli, array $cur, string $name, string $nameEn, string $desc, string $descEn): void
{
    $id = (int)$cur['id'];
    $oldName = (string)($cur['name'] ?? '');
    $oldEn = (string)($cur['name_en'] ?? '');
    $oldDesc = (string)($cur['descrizione'] ?? '');
    $oldDescEn = (string)($cur['descrizione_en'] ?? '');
    $cut = static fn(string $s): string => mb_substr($s, 0, 240, 'UTF-8');
    $items = cosm_rows($mysqli, "SELECT id, name_it, name_en, desc_it, desc_en FROM cosmetic_items WHERE slot = 'badge' AND badge_id = ?", 'i', [$id]);
    foreach ($items as $it) {
        $descIt = (string)$it['desc_it'];
        $descEnItem = (string)$it['desc_en'];
        $newDesc = ($descIt === '' || $descIt === $cut($oldDesc)) ? $cut($desc) : $descIt;
        $newDescEn = ($descEnItem === '' || $descEnItem === $cut($oldDescEn)) ? $cut($descEn) : $descEnItem;
        if ((string)$it['name_it'] !== $name || (string)$it['name_en'] !== $nameEn || $newDesc !== $descIt || $newDescEn !== $descEnItem) {
            cosm_exec($mysqli, 'UPDATE cosmetic_items SET name_it = ?, name_en = ?, desc_it = ?, desc_en = ? WHERE id = ?', 'ssssi',
                [$name, $nameEn, $newDesc, $newDescEn, (int)$it['id']]);
        }
    }
    if ($items) {
        cosm_catalog_refresh($mysqli);
    }
    if (($oldName !== $name || $oldEn !== $nameEn) && auth_table_exists($mysqli, 'godos_shop_items')) {
        $legacy = cosm_rows($mysqli, "SELECT id, name_it, name_en FROM godos_shop_items WHERE item_type = 'badge' AND item_value = ?", 's', [(string)$id]);
        foreach ($legacy as $g) {
            $it = (string)$g['name_it'] === $oldName ? $name : (string)$g['name_it'];
            $en = (string)($g['name_en'] ?? '') === $oldEn || ((string)($g['name_en'] ?? '') === $oldName && $oldEn === '') ? ($nameEn !== '' ? $nameEn : $name) : (string)($g['name_en'] ?? '');
            if ($it !== (string)$g['name_it'] || $en !== (string)($g['name_en'] ?? '')) {
                cosm_exec($mysqli, 'UPDATE godos_shop_items SET name_it = ?, name_en = ? WHERE id = ?', 'ssi', [$it, $en, (int)$g['id']]);
            }
        }
    }
}

/**
 * Un Set cambiato (emblema, pezzi, attivo): chi ne indossa un pezzo o lo porta
 * completo ha il look ricalcolato (Risonanza ed emblema nel render).
 */
function cosm_render_rebuild_set(mysqli $mysqli, int $setId, array $pieceIds): int
{
    cosm_catalog_refresh($mysqli);
    $where = ['set_id = ?'];
    $types = 'i';
    $params = [$setId];
    $ids = array_values(array_unique(array_filter(array_map('intval', $pieceIds))));
    if ($ids) {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        foreach (COSM_SLOTS as $column) {
            if ($column !== null && cosm_loadout_col_ok($mysqli, $column)) {
                $where[] = "`$column` IN ($marks)";
                $types .= str_repeat('i', count($ids));
                array_push($params, ...$ids);
            }
        }
    }
    $users = cosm_rows($mysqli, 'SELECT user_id FROM user_cosmetic_loadout WHERE ' . implode(' OR ', $where), $types, $params);
    foreach ($users as $u) {
        cosm_loadout_save($mysqli, (int)$u['user_id'], cosm_loadout($mysqli, (int)$u['user_id'])['slots']);
    }
    return count($users);
}

function cosm_render_rebuild_badge(mysqli $mysqli, int $badgeId): int
{
    $like = '%"c:' . $badgeId . '"%';
    $users = cosm_rows($mysqli, 'SELECT user_id FROM user_cosmetic_loadout WHERE name_badges LIKE ?', 's', [$like]);
    foreach ($users as $u) {
        cosm_loadout_save($mysqli, (int)$u['user_id'], cosm_loadout($mysqli, (int)$u['user_id'])['slots']);
    }
    return count($users);
}

/* ── Set ──────────────────────────────────────────────────────────────── */

/**
 * Crea o modifica un Set. Testi, rarita', tavolozza ed emblema: admin.
 * Sconto, gruppo, attivo, date e pezzi (owner): un pezzo sta in un Set solo, da 2 a 24 pezzi di qualunque tipo
 * (6 dicembre: anche piu' dello stesso tipo e badge, per i bundle; i 9 Set del catalogo restano uno per tipo).
 */
function cosm_admin_set_save(mysqli $mysqli, array $in, array $actor): int
{
    $owner = admin_is_owner_role((string)($actor['ruolo'] ?? ''));
    $id = (int)($in['id'] ?? 0);
    $cur = $id > 0 ? cosm_row($mysqli, 'SELECT * FROM cosmetic_sets WHERE id = ? LIMIT 1', 'i', [$id]) : null;
    if ($id > 0 && !$cur) {
        throw new CosmAdminError('Set non trovato.');
    }
    if (!$cur && !$owner) {
        throw new CosmAdminError('Solo l\'owner crea i Set.');
    }
    $nameIt = cosm_admin_text($in['name_it'] ?? ($cur['name_it'] ?? ''), 'Nome IT', 80, true);
    $nameEn = cosm_admin_text($in['name_en'] ?? ($cur['name_en'] ?? ''), 'Nome EN', 80);
    $descIt = cosm_admin_text($in['desc_it'] ?? ($cur['desc_it'] ?? ''), 'Descrizione IT', 240);
    $descEn = cosm_admin_text($in['desc_en'] ?? ($cur['desc_en'] ?? ''), 'Descrizione EN', 240);
    $rarity = (string)($in['rarity'] ?? ($cur['rarity'] ?? 'epico'));
    if (!in_array($rarity, COSM_RARITIES, true)) {
        throw new CosmAdminError('Rarità non valida.');
    }
    $palette = array_key_exists('palette', $in) ? cosm_admin_palette($in['palette']) : ($cur['palette'] ?? null);
    $emblem = (string)($in['emblem'] ?? ($cur['emblem'] ?? 'generico'));
    if (!is_file(__DIR__ . '/../../img/shopgodos/set-' . cosm_token($emblem) . '.svg')) {
        throw new CosmAdminError('Emblema non trovato.');
    }
    $emblem = cosm_token($emblem);

    $discount = $cur ? (int)$cur['discount_pct'] : 20;
    $pool = $cur ? (string)$cur['pool'] : 'rotazione';
    $active = $cur ? (int)$cur['active'] : 0;
    $from = $cur['available_from'] ?? null;
    $until = $cur['available_until'] ?? null;
    $pieces = null;
    if ($owner) {
        if (array_key_exists('discount_pct', $in)) {
            $discount = (int)$in['discount_pct'];
            if ($discount < 0 || $discount > 60) {
                throw new CosmAdminError('Sconto del Set: da 0 a 60%.');
            }
        }
        if (array_key_exists('pool', $in)) {
            $pool = (string)$in['pool'];
            if (!in_array($pool, COSM_SET_POOLS, true)) {
                throw new CosmAdminError('Gruppo non valido.');
            }
        }
        if (array_key_exists('active', $in)) {
            $active = !empty($in['active']) ? 1 : 0;
        }
        if (array_key_exists('available_from', $in)) {
            $from = cosm_admin_datetime($in['available_from'], 'Disponibile dal');
        }
        if (array_key_exists('available_until', $in)) {
            $until = cosm_admin_datetime($in['available_until'], 'Disponibile fino al');
        }
        if (array_key_exists('pieces', $in)) {
            $pieces = array_values(array_unique(array_map('intval', (array)$in['pieces'])));
            if (count($pieces) < 2 || count($pieces) > COSM_SET_PIECES_MAX) {
                throw new CosmAdminError('Un Set ha da 2 a ' . COSM_SET_PIECES_MAX . ' pezzi.');
            }
            $items = cosm_items($mysqli, true);
            foreach ($pieces as $pid) {
                $it = $items[$pid] ?? null;
                if (!$it || $it['archived_at'] !== null) {
                    throw new CosmAdminError('Pezzo #' . $pid . ' non trovato o archiviato.');
                }
                if ($it['set_id'] !== null && $it['set_id'] !== $id) {
                    throw new CosmAdminError('«' . $it['name_it'] . '» sta già in un altro Set.');
                }
            }
        }
    }
    if ($from !== null && $until !== null && strtotime($until) <= strtotime($from)) {
        throw new CosmAdminError('La fine deve venire dopo l\'inizio.');
    }

    $oldPieces = $cur ? array_map('intval', array_column(cosm_rows($mysqli, 'SELECT item_id FROM cosmetic_set_items WHERE set_id = ?', 'i', [$id]), 'item_id')) : [];
    $mysqli->begin_transaction();
    try {
        if ($cur) {
            cosm_exec($mysqli, 'UPDATE cosmetic_sets SET name_it = ?, name_en = ?, desc_it = ?, desc_en = ?, rarity = ?, palette = ?, discount_pct = ?, pool = ?,
                emblem = ?, active = ?, available_from = ?, available_until = ? WHERE id = ?', 'ssssssississi',
                [$nameIt, $nameEn, $descIt, $descEn, $rarity, $palette, $discount, $pool, $emblem, $active, $from, $until, $id]);
        } else {
            $slug = cosm_admin_slug($mysqli, 'cosmetic_sets', $nameIt);
            $position = (int)(cosm_row($mysqli, 'SELECT COALESCE(MAX(position), 0) + 10 AS p FROM cosmetic_sets')['p'] ?? 10);
            cosm_exec($mysqli, 'INSERT INTO cosmetic_sets (slug, name_it, name_en, desc_it, desc_en, rarity, palette, discount_pct, pool, emblem, active,
                available_from, available_until, position) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', 'sssssssississi',
                [$slug, $nameIt, $nameEn, $descIt, $descEn, $rarity, $palette, $discount, $pool, $emblem, $active, $from, $until, $position]);
            $id = (int)$mysqli->insert_id;
            if ($pieces === null) {
                throw new CosmAdminError('Scegli i pezzi del Set.');
            }
        }
        if ($pieces !== null) {
            cosm_exec($mysqli, 'DELETE FROM cosmetic_set_items WHERE set_id = ?', 'i', [$id]);
            foreach ($pieces as $k => $pid) {
                cosm_exec($mysqli, 'INSERT INTO cosmetic_set_items (set_id, item_id, position) VALUES (?, ?, ?)', 'iii', [$id, $pid, $k + 1]);
            }
        }
        $mysqli->commit();
    } catch (Throwable $e) {
        $mysqli->rollback();
        throw $e;
    }
    cosm_catalog_refresh($mysqli);
    // Chi indossa il Set (o un suo pezzo) vede subito emblema e Risonanza giusti.
    if ($cur && ((string)($cur['emblem'] ?? '') !== $emblem || ($pieces !== null && $pieces !== $oldPieces) || (int)$cur['active'] !== (int)$active)) {
        cosm_render_rebuild_set($mysqli, $id, array_merge($oldPieces, $pieces ?? []));
    }
    return $id;
}

/* ── Vetrina ──────────────────────────────────────────────────────────── */

/** Le voci di una vetrina come le disegna il calendario. */
function cosm_admin_week_view(array $rotation, array $items, array $sets): array
{
    $warnings = [];
    $setsOut = [];
    foreach ($rotation['sets'] as $sid => $e) {
        $set = $sets[$sid] ?? null;
        if (!$set) {
            continue;
        }
        if ((int)$set['active'] !== 1 || $set['archived_at'] !== null) {
            $warnings[] = 'Il Set «' . $set['name_it'] . '» è spento o archiviato.';
        }
        $setsOut[] = ['id' => (int)$sid, 'name' => (string)$set['name_it'], 'rarity' => (string)$set['rarity'], 'emblem' => (string)($set['emblem'] ?: $set['slug']),
            'pieces' => array_map('intval', $set['pieces'])];
    }
    $itemsOut = [];
    foreach ($rotation['items'] as $iid => $e) {
        $it = $items[$iid] ?? null;
        if (!$it) {
            continue;
        }
        if ((int)$it['active'] !== 1 || $it['archived_at'] !== null) {
            $warnings[] = '«' . $it['name_it'] . '» è spento o archiviato.';
        }
        $itemsOut[] = ['id' => (int)$iid, 'name' => (string)$it['name_it'], 'slot' => (string)$it['slot'], 'rarity' => (string)$it['rarity'],
            'template' => (string)$it['template'], 'palette' => cosm_palette_list($it['palette']), 'discount' => (int)$e['discount']];
    }
    return ['sets' => $setsOut, 'items' => $itemsOut, 'warnings' => $warnings];
}

/**
 * Il calendario: da $back settimane fa a $ahead settimane avanti.
 * Passate: lo storico salvato. In corso: quella vera. Future: fissate a mano
 * se lo sono, altrimenti l'anteprima di quello che uscira' (stesso seme,
 * calcolata una dopo l'altra come se le precedenti fossero gia' uscite,
 * dentro una transazione annullata alla fine: non resta scritto niente).
 */
function cosm_admin_calendar(mysqli $mysqli, int $back = 8, int $ahead = 8): array
{
    $current = cosm_week_start();
    cosm_rotation_current($mysqli); // la settimana in corso esiste sempre
    $items = cosm_items($mysqli, true);
    $sets = cosm_sets($mysqli, true);
    $weeks = [];

    for ($i = -$back; $i <= 0; $i++) {
        $w = cosm_week_shift($current, $i);
        $rot = cosm_rotation_get($mysqli, $w);
        $weeks[] = ['week' => $w, 'state' => $i === 0 ? 'current' : 'past', 'mode' => $rot['mode'] ?? null, 'note' => $rot['note'] ?? null,
            'stored' => $rot !== null] + ($rot ? cosm_admin_week_view($rot, $items, $sets) : ['sets' => [], 'items' => [], 'warnings' => []]);
    }

    $mysqli->begin_transaction();
    try {
        for ($i = 1; $i <= $ahead; $i++) {
            $w = cosm_week_shift($current, $i);
            $rot = cosm_rotation_get($mysqli, $w);
            $stored = $rot !== null;
            if (!$stored) {
                // L'anteprima: la scrivo solo dentro questa transazione, cosi' la settimana dopo la vede nello storico.
                $plan = cosm_rotation_plan($mysqli, $w);
                cosm_exec($mysqli, 'INSERT INTO cosmetic_rotations (week_start, mode, seed) VALUES (?, ?, ?)', 'ssi', [$w, 'auto', (int)$plan['seed']]);
                $pos = 0;
                foreach (['set' => $plan['sets'], 'item' => $plan['items']] as $kind => $entries) {
                    foreach ($entries as [$rid, $disc]) {
                        $pos += 10;
                        cosm_exec($mysqli, 'INSERT INTO cosmetic_rotation_entries (week_start, kind, ref_id, position, discount_pct) VALUES (?, ?, ?, ?, ?)',
                            'ssiii', [$w, $kind, (int)$rid, $pos, (int)$disc]);
                    }
                }
                $rot = cosm_rotation_get($mysqli, $w);
            }
            $weeks[] = ['week' => $w, 'state' => 'future', 'mode' => $stored ? $rot['mode'] : 'anteprima', 'note' => $rot['note'] ?? null,
                'stored' => $stored] + cosm_admin_week_view($rot, $items, $sets);
        }
    } finally {
        $mysqli->rollback();
    }
    return $weeks;
}

/**
 * «Fissa a mano» una settimana futura: i Set, i pezzi singoli con lo sconto
 * (l'affare) e una nota. Non tocca la settimana in corso ne' le passate.
 */
function cosm_admin_week_fix(mysqli $mysqli, string $week, array $in, int $actorId): void
{
    $week = cosm_admin_future_week($week);
    $items = cosm_items($mysqli, true);
    $sets = cosm_sets($mysqli, true);
    $planSets = [];
    foreach (array_values(array_unique(array_map('intval', (array)($in['sets'] ?? [])))) as $sid) {
        $set = $sets[$sid] ?? null;
        if (!$set || $set['archived_at'] !== null || (int)$set['active'] !== 1 || !$set['pieces']) {
            throw new CosmAdminError('Set #' . $sid . ' non trovato, spento o senza pezzi.');
        }
        $planSets[] = [$sid, 0];
    }
    $planItems = [];
    $seen = [];
    foreach ((array)($in['items'] ?? []) as $entry) {
        $iid = (int)(is_array($entry) ? ($entry['id'] ?? 0) : $entry);
        $disc = is_array($entry) ? (int)($entry['discount'] ?? 0) : 0;
        if (isset($seen[$iid])) {
            continue;
        }
        $seen[$iid] = true;
        $it = $items[$iid] ?? null;
        if (!$it || $it['archived_at'] !== null || (int)$it['active'] !== 1) {
            throw new CosmAdminError('Pezzo #' . $iid . ' non trovato o spento.');
        }
        if ($it['set_id'] !== null) {
            throw new CosmAdminError('«' . $it['name_it'] . '» sta in un Set: si mette in vetrina con il suo Set.');
        }
        if ((string)$it['pool'] === 'esclusivo') {
            throw new CosmAdminError('«' . $it['name_it'] . '» è esclusivo e non si mette in vetrina.');
        }
        if ($disc < 0 || $disc > 90) {
            throw new CosmAdminError('Sconto: da 0 a 90%.');
        }
        $planItems[] = [$iid, $disc];
    }
    if (count($planSets) > 6 || count($planItems) > 24) {
        throw new CosmAdminError('Al massimo 6 Set e 24 pezzi in una settimana.');
    }
    if (!$planSets && !$planItems) {
        throw new CosmAdminError('Una vetrina vuota: usa «Torna automatica» invece.');
    }
    $note = cosm_admin_text($in['note'] ?? '', 'Nota', 200);
    cosm_rotation_store($mysqli, $week, ['seed' => cosm_week_seed($week), 'sets' => $planSets, 'items' => $planItems], 'manuale', $actorId, $note !== '' ? $note : null, true);
}

/** «Torna automatica»: la settimana futura si sceglie da sola quando arriva. */
function cosm_admin_week_auto(mysqli $mysqli, string $week): void
{
    $week = cosm_admin_future_week($week);
    $mysqli->begin_transaction();
    try {
        cosm_exec($mysqli, 'DELETE FROM cosmetic_rotation_entries WHERE week_start = ?', 's', [$week]);
        cosm_exec($mysqli, 'DELETE FROM cosmetic_rotations WHERE week_start = ?', 's', [$week]);
        $mysqli->commit();
    } catch (Throwable $e) {
        $mysqli->rollback();
        throw $e;
    }
}

function cosm_admin_future_week(string $week): string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $week) || cosm_week_start(strtotime($week . ' 12:00:00')) !== $week) {
        throw new CosmAdminError('Settimana non valida.');
    }
    if ($week <= cosm_week_start()) {
        throw new CosmAdminError('Si cambiano solo le settimane future: quella in corso e le passate restano come sono.');
    }
    if ($week > cosm_week_shift(cosm_week_start(), 26)) {
        throw new CosmAdminError('Al massimo 26 settimane avanti.');
    }
    return $week;
}

/* ── Vendite e rimborsi ───────────────────────────────────────────────── */

function cosm_admin_sales(mysqli $mysqli, string $q = ''): array
{
    $items = cosm_items($mysqli, true);
    $sets = cosm_sets($mysqli, true);
    $nameOf = static fn(string $kind, int $id): string => $kind === 'set' ? 'Set ' . (string)($sets[$id]['name_it'] ?? '#' . $id) : (string)($items[$id]['name_it'] ?? '#' . $id);

    $total = cosm_row($mysqli, 'SELECT COUNT(*) AS n, COALESCE(SUM(price_godos), 0) AS g, COUNT(DISTINCT user_id) AS u FROM cosmetic_purchases WHERE refunded_at IS NULL') ?? [];
    $refunded = cosm_row($mysqli, 'SELECT COUNT(*) AS n, COALESCE(SUM(price_godos), 0) AS g FROM cosmetic_purchases WHERE refunded_at IS NOT NULL') ?? [];
    $weeks = [];
    foreach (cosm_rows($mysqli, 'SELECT week_start, COUNT(*) AS n, SUM(price_godos) AS g FROM cosmetic_purchases WHERE refunded_at IS NULL AND week_start IS NOT NULL
        GROUP BY week_start ORDER BY week_start DESC LIMIT 12') as $r) {
        $weeks[] = ['week' => (string)$r['week_start'], 'n' => (int)$r['n'], 'godos' => (int)$r['g']];
    }
    $top = [];
    foreach (cosm_rows($mysqli, 'SELECT kind, ref_id, COUNT(*) AS n, SUM(price_godos) AS g FROM cosmetic_purchases WHERE refunded_at IS NULL
        GROUP BY kind, ref_id ORDER BY g DESC LIMIT 10') as $r) {
        $top[] = ['kind' => (string)$r['kind'], 'id' => (int)$r['ref_id'], 'name' => $nameOf((string)$r['kind'], (int)$r['ref_id']), 'n' => (int)$r['n'], 'godos' => (int)$r['g']];
    }
    $where = '';
    $types = '';
    $params = [];
    if ($q !== '') {
        $where = 'WHERE u.username LIKE ?';
        $types = 's';
        $params[] = '%' . addcslashes($q, '\\%_') . '%';
    }
    $recent = [];
    foreach (cosm_rows($mysqli, "SELECT p.id, p.user_id, u.username, p.kind, p.ref_id, p.price_godos, p.list_price, p.discount_pct, p.week_start, p.created_at,
        p.refunded_at, r.username AS refunded_by_name
        FROM cosmetic_purchases p LEFT JOIN utenti u ON u.id = p.user_id LEFT JOIN utenti r ON r.id = p.refunded_by
        $where ORDER BY p.id DESC LIMIT 60", $types, $params) as $r) {
        $recent[] = [
            'id' => (int)$r['id'], 'user_id' => (int)$r['user_id'], 'username' => (string)($r['username'] ?? '?'), 'kind' => (string)$r['kind'],
            'ref_id' => (int)$r['ref_id'], 'name' => $nameOf((string)$r['kind'], (int)$r['ref_id']), 'price' => (int)$r['price_godos'],
            'list' => (int)$r['list_price'], 'discount' => (int)$r['discount_pct'], 'created_at' => (string)$r['created_at'],
            'refunded_at' => $r['refunded_at'], 'refunded_by' => $r['refunded_by_name'],
        ];
    }
    return [
        'total' => ['n' => (int)($total['n'] ?? 0), 'godos' => (int)($total['g'] ?? 0), 'buyers' => (int)($total['u'] ?? 0)],
        'refunded' => ['n' => (int)($refunded['n'] ?? 0), 'godos' => (int)($refunded['g'] ?? 0)],
        'weeks' => $weeks, 'top' => $top, 'recent' => $recent,
    ];
}

/**
 * Rimborso (solo owner): toglie i pezzi di quell'acquisto, restituisce i
 * Godos, riga nel registro valute nella stessa transazione. Il badge del
 * pezzo e quello del Set (se il Set non e' piu' completo) si tolgono; i
 * pezzi contati tornano disponibili; chi li indossava li vede tolti dal look.
 */
function cosm_admin_refund(mysqli $mysqli, int $purchaseId, int $actorId): array
{
    cripsum_audit_ensure_tables($mysqli);
    $mysqli->begin_transaction();
    try {
        $p = cosm_row($mysqli, 'SELECT * FROM cosmetic_purchases WHERE id = ? FOR UPDATE', 'i', [$purchaseId]);
        if (!$p) {
            throw new CosmAdminError('Acquisto non trovato.');
        }
        if ($p['refunded_at'] !== null) {
            throw new CosmAdminError('Questo acquisto è già stato rimborsato.');
        }
        $userId = (int)$p['user_id'];
        $price = (int)$p['price_godos'];
        $itemIds = array_values(array_filter(array_map('intval', json_decode((string)$p['items'], true) ?: [])));
        $user = cosm_row($mysqli, 'SELECT soldi FROM utenti WHERE id = ? FOR UPDATE', 'i', [$userId]);
        if (!$user) {
            throw new CosmAdminError('L\'utente non esiste più.');
        }
        $before = (int)$user['soldi'];
        if ($price > 0) {
            cosm_exec($mysqli, 'UPDATE utenti SET soldi = soldi + ? WHERE id = ?', 'ii', [$price, $userId]);
        }
        cosm_exec($mysqli, 'DELETE FROM user_cosmetics WHERE user_id = ? AND purchase_id = ?', 'ii', [$userId, $purchaseId]);
        $items = cosm_items($mysqli, true);
        $setIds = [];
        foreach ($itemIds as $iid) {
            $it = $items[$iid] ?? null;
            if (!$it) {
                continue;
            }
            if ($it['stock_total'] !== null) {
                cosm_exec($mysqli, 'UPDATE cosmetic_items SET stock_left = LEAST(stock_total, stock_left + 1) WHERE id = ?', 'i', [$iid]);
            }
            if ((string)$it['slot'] === 'badge' && !empty($it['badge_id'])) {
                cosm_exec($mysqli, 'DELETE FROM user_custom_badges WHERE utente_id = ? AND badge_id = ?', 'ii', [$userId, (int)$it['badge_id']]);
            }
            if ($it['set_id'] !== null) {
                $setIds[(int)$it['set_id']] = true;
            }
        }
        if ((string)$p['kind'] === 'set') {
            $setIds[(int)$p['ref_id']] = true;
        }
        foreach (array_keys($setIds) as $sid) {
            $set = cosm_row($mysqli, 'SELECT badge_id FROM cosmetic_sets WHERE id = ?', 'i', [$sid]);
            $missing = cosm_row($mysqli, 'SELECT COUNT(*) AS n FROM cosmetic_set_items si LEFT JOIN user_cosmetics uc ON uc.item_id = si.item_id AND uc.user_id = ?
                WHERE si.set_id = ? AND uc.item_id IS NULL', 'ii', [$userId, $sid]);
            if (!empty($set['badge_id']) && (int)($missing['n'] ?? 0) > 0) {
                cosm_exec($mysqli, 'DELETE FROM user_custom_badges WHERE utente_id = ? AND badge_id = ?', 'ii', [$userId, (int)$set['badge_id']]);
            }
        }
        cosm_exec($mysqli, 'UPDATE cosmetic_purchases SET refunded_at = NOW(), refunded_by = ? WHERE id = ?', 'ii', [$actorId, $purchaseId]);
        $ref = ((string)$p['kind'] === 'set' ? 'set#' : 'cosm#') . (int)$p['ref_id'];
        cripsum_log_currency($mysqli, $userId, 'godos', $price, 'shop_cosmetic_refund', $ref, 'Rimborso Shop Godos (acquisto #' . $purchaseId . ')', $before, $before + $price);
        $mysqli->commit();
    } catch (Throwable $e) {
        $mysqli->rollback();
        throw $e;
    }
    // Fuori dalla transazione: il look si rifa' senza i pezzi tolti.
    foreach ($itemIds as $iid) {
        cosm_loadout_drop_item($mysqli, $userId, $iid);
    }
    // I badge accanto al nome che non ha piu' spariscono al primo salvataggio: lo facciamo adesso.
    cosm_loadout_save($mysqli, $userId, cosm_loadout($mysqli, $userId)['slots']);
    return ['user_id' => $userId, 'godos' => $price, 'items' => $itemIds];
}

/* ── Impostazioni ─────────────────────────────────────────────────────── */

/**
 * Salva le impostazioni (solo owner). Restituisce ['opened' => bool, 'granted' => n]:
 * quando lo shop si apre a tutti, i titoli-impresa arrivano a chi li ha meritati.
 */
function cosm_admin_settings_save(mysqli $mysqli, array $in): array
{
    $limits = ['vetrina_set' => [0, 6], 'vetrina_pezzi' => [0, 24], 'pausa_set' => [0, 26], 'pausa_pezzi' => [0, 26], 'affare_sconto' => [0, 90], 'mitici_set' => [0, 6], 'sconto_premium' => [0, 30]];
    $labels = ['vetrina_set' => 'Set in vetrina', 'vetrina_pezzi' => 'Pezzi in vetrina', 'pausa_set' => 'Pausa dei Set', 'pausa_pezzi' => 'Pausa dei pezzi',
        'affare_sconto' => 'Sconto dell\'affare', 'mitici_set' => 'Set Mitici a settimana', 'sconto_premium' => 'Sconto Premium'];
    $was = (int)cosm_settings($mysqli, true)['aperto'] === 1;
    foreach ($limits as $key => [$min, $max]) {
        if (!array_key_exists($key, $in)) {
            continue;
        }
        $v = (int)$in[$key];
        if ($v < $min || $v > $max) {
            throw new CosmAdminError($labels[$key] . ": da $min a $max.");
        }
        cosm_setting_write($mysqli, $key, (string)$v);
    }
    $open = $was;
    if (array_key_exists('aperto', $in)) {
        $open = !empty($in['aperto']);
        cosm_setting_write($mysqli, 'aperto', $open ? '1' : '0');
    }
    // Musica dello shop: un file caricato dal pannello in /audio/shop/ (upload_media.php).
    if (array_key_exists('musica_url', $in)) {
        $url = trim((string)$in['musica_url']);
        if ($url !== '' && !cosm_music_url_ok($url)) {
            throw new CosmAdminError('Musica: carica un file audio dal pannello (mp3, ogg, m4a).');
        }
        cosm_setting_write($mysqli, 'musica_url', $url);
    }
    if (array_key_exists('musica_titolo', $in)) {
        $title = trim(preg_replace('/\s+/u', ' ', strip_tags((string)$in['musica_titolo'])) ?? '');
        if (mb_strlen($title) > 80) {
            throw new CosmAdminError('Musica: il titolo arriva a 80 caratteri.');
        }
        cosm_setting_write($mysqli, 'musica_titolo', $title);
    }
    if (array_key_exists('musica_volume', $in)) {
        $vol = (int)$in['musica_volume'];
        if ($vol < 0 || $vol > 100) {
            throw new CosmAdminError('Musica: volume da 0 a 100.');
        }
        cosm_setting_write($mysqli, 'musica_volume', (string)$vol);
    }
    if (array_key_exists('musica_attiva', $in)) {
        $on = !empty($in['musica_attiva']);
        if ($on && !cosm_music_url_ok((string)($in['musica_url'] ?? cosm_settings($mysqli, true)['musica_url'] ?? ''))) {
            throw new CosmAdminError('Musica: prima carica un brano.');
        }
        cosm_setting_write($mysqli, 'musica_attiva', $on ? '1' : '0');
    }
    cosm_settings($mysqli, true);
    $granted = 0;
    if ($open && !$was) {
        $granted = count(cosm_rewards_sync($mysqli));
    }
    return ['opened' => $open && !$was, 'granted' => $granted];
}

/** «Ricostruisci la cache dei profili»: il render di tutti, dal catalogo di adesso. */
function cosm_admin_rebuild_renders(mysqli $mysqli): int
{
    cosm_catalog_refresh($mysqli);
    $n = 0;
    foreach (cosm_rows($mysqli, 'SELECT user_id FROM user_cosmetic_loadout') as $r) {
        cosm_loadout_save($mysqli, (int)$r['user_id'], cosm_loadout($mysqli, (int)$r['user_id'])['slots']);
        $n++;
    }
    return $n;
}
