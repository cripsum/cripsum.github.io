<?php

declare(strict_types=1);

/**
 * Shop Godos — tabelle, creazione automatica e catalogo iniziale.
 *
 * La migrazione vera e' migrations/2026_12_07_shop_godos_cosmetici.sql. Se
 * non e' ancora stata applicata, cosm_ready() crea le tabelle da sola (CREATE
 * TABLE IF NOT EXISTS, mai dentro una transazione d'acquisto), le riempie con
 * il catalogo di seed.php e copia i badge del vecchio negozio Godos. Se non ci
 * riesce risponde false: lo shop dice «in preparazione» e profili e chat non
 * disegnano niente di nuovo.
 */

require_once __DIR__ . '/../security_helpers.php';
require_once __DIR__ . '/templates.php';
require_once __DIR__ . '/seed.php';

/** Le tabelle, nell'ordine in cui si creano. L'ultima dice che c'e' tutto. */
function cosm_schema_sql(): array
{
    $enum = static fn(array $values): string => "ENUM('" . implode("','", $values) . "')";
    $slots = $enum(array_keys(COSM_SLOTS));
    $rarities = $enum(COSM_RARITIES);
    $tail = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    return [
        'cosmetic_settings' => "CREATE TABLE IF NOT EXISTS `cosmetic_settings` (
  `chiave` VARCHAR(40) NOT NULL,
  `valore` VARCHAR(255) NOT NULL DEFAULT '',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`chiave`)
)" . $tail,
        'cosmetic_items' => "CREATE TABLE IF NOT EXISTS `cosmetic_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(64) NOT NULL,
  `slot` $slots NOT NULL,
  `template` VARCHAR(40) NOT NULL,
  `palette` VARCHAR(64) NULL DEFAULT NULL,
  `params` TEXT NULL,
  `name_it` VARCHAR(80) NOT NULL,
  `name_en` VARCHAR(80) NOT NULL DEFAULT '',
  `desc_it` VARCHAR(240) NOT NULL DEFAULT '',
  `desc_en` VARCHAR(240) NOT NULL DEFAULT '',
  `rarity` $rarities NOT NULL DEFAULT 'comune',
  `price_godos` INT UNSIGNED NOT NULL DEFAULT 0,
  `pool` " . $enum(COSM_POOLS) . " NOT NULL DEFAULT 'permanente',
  `badge_id` INT NULL DEFAULT NULL,
  `unlock_rule` VARCHAR(40) NULL DEFAULT NULL,
  `stock_total` INT UNSIGNED NULL DEFAULT NULL,
  `stock_left` INT UNSIGNED NULL DEFAULT NULL,
  `available_from` DATETIME NULL DEFAULT NULL,
  `available_until` DATETIME NULL DEFAULT NULL,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `position` INT NOT NULL DEFAULT 0,
  `legacy_item_id` INT NULL DEFAULT NULL,
  `variant_of` INT UNSIGNED NULL DEFAULT NULL,
  `tint` VARCHAR(16) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `archived_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cosm_slug` (`slug`),
  UNIQUE KEY `uq_cosm_legacy` (`legacy_item_id`),
  KEY `idx_cosm_slot` (`slot`, `active`),
  KEY `idx_cosm_pool` (`pool`, `active`),
  KEY `idx_cosm_variant` (`variant_of`)
)" . $tail,
        'cosmetic_sets' => "CREATE TABLE IF NOT EXISTS `cosmetic_sets` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(64) NOT NULL,
  `name_it` VARCHAR(80) NOT NULL,
  `name_en` VARCHAR(80) NOT NULL DEFAULT '',
  `desc_it` VARCHAR(240) NOT NULL DEFAULT '',
  `desc_en` VARCHAR(240) NOT NULL DEFAULT '',
  `rarity` $rarities NOT NULL DEFAULT 'epico',
  `palette` VARCHAR(64) NULL DEFAULT NULL,
  `discount_pct` TINYINT UNSIGNED NOT NULL DEFAULT 20,
  `pool` " . $enum(COSM_SET_POOLS) . " NOT NULL DEFAULT 'rotazione',
  `badge_id` INT NULL DEFAULT NULL,
  `emblem` VARCHAR(40) NULL DEFAULT NULL,
  `available_from` DATETIME NULL DEFAULT NULL,
  `available_until` DATETIME NULL DEFAULT NULL,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `position` INT NOT NULL DEFAULT 0,
  `variant_of` INT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `archived_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cosm_set_slug` (`slug`),
  KEY `idx_cosm_set_variant` (`variant_of`)
)" . $tail,
        'cosmetic_set_items' => "CREATE TABLE IF NOT EXISTS `cosmetic_set_items` (
  `set_id` INT UNSIGNED NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `position` SMALLINT NOT NULL DEFAULT 0,
  PRIMARY KEY (`set_id`, `item_id`),
  UNIQUE KEY `uq_cosm_set_item` (`item_id`)
)" . $tail,
        'cosmetic_rotations' => "CREATE TABLE IF NOT EXISTS `cosmetic_rotations` (
  `week_start` DATE NOT NULL,
  `mode` ENUM('auto','manuale') NOT NULL DEFAULT 'auto',
  `seed` INT UNSIGNED NOT NULL DEFAULT 0,
  `note` VARCHAR(200) NULL DEFAULT NULL,
  `created_by` INT NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`week_start`)
)" . $tail,
        'cosmetic_rotation_entries' => "CREATE TABLE IF NOT EXISTS `cosmetic_rotation_entries` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `week_start` DATE NOT NULL,
  `kind` ENUM('set','item') NOT NULL,
  `ref_id` INT UNSIGNED NOT NULL,
  `position` SMALLINT NOT NULL DEFAULT 0,
  `discount_pct` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cosm_rot_entry` (`week_start`, `kind`, `ref_id`),
  KEY `idx_cosm_rot_last` (`kind`, `ref_id`, `week_start`)
)" . $tail,
        'cosmetic_purchases' => "CREATE TABLE IF NOT EXISTS `cosmetic_purchases` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `kind` ENUM('item','set') NOT NULL,
  `ref_id` INT UNSIGNED NOT NULL,
  `price_godos` INT UNSIGNED NOT NULL DEFAULT 0,
  `list_price` INT UNSIGNED NOT NULL DEFAULT 0,
  `discount_pct` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `week_start` DATE NULL DEFAULT NULL,
  `items` TEXT NULL,
  `nonce` CHAR(32) NOT NULL,
  `balance_after` INT NULL DEFAULT NULL,
  `refunded_at` DATETIME NULL DEFAULT NULL,
  `refunded_by` INT NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cosm_nonce` (`user_id`, `nonce`),
  KEY `idx_cosm_buy_created` (`created_at`),
  KEY `idx_cosm_buy_ref` (`kind`, `ref_id`)
)" . $tail,
        'user_cosmetics' => "CREATE TABLE IF NOT EXISTS `user_cosmetics` (
  `user_id` INT NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `source` ENUM('acquisto','set','admin','premio','migrazione') NOT NULL DEFAULT 'acquisto',
  `price_paid` INT UNSIGNED NOT NULL DEFAULT 0,
  `purchase_id` INT UNSIGNED NULL DEFAULT NULL,
  `acquired_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`, `item_id`),
  KEY `idx_cosm_owner_item` (`item_id`)
)" . $tail,
        'user_cosmetic_presets' => "CREATE TABLE IF NOT EXISTS `user_cosmetic_presets` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `name` VARCHAR(40) NOT NULL,
  `loadout` TEXT NOT NULL,
  `position` SMALLINT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cosm_preset_user` (`user_id`)
)" . $tail,
        'user_cosmetic_loadout' => "CREATE TABLE IF NOT EXISTS `user_cosmetic_loadout` (
  `user_id` INT NOT NULL,
  `frame_id` INT UNSIGNED NULL DEFAULT NULL,
  `profile_fx_id` INT UNSIGNED NULL DEFAULT NULL,
  `name_style_id` INT UNSIGNED NULL DEFAULT NULL,
  `title_id` INT UNSIGNED NULL DEFAULT NULL,
  `card_theme_id` INT UNSIGNED NULL DEFAULT NULL,
  `chat_flair_id` INT UNSIGNED NULL DEFAULT NULL,
  `entrance_id` INT UNSIGNED NULL DEFAULT NULL,
  `set_id` INT UNSIGNED NULL DEFAULT NULL,
  `name_badges` VARCHAR(255) NULL DEFAULT NULL,
  `site_badges` VARCHAR(64) NULL DEFAULT NULL,
  `render` TEXT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`)
)" . $tail,
    ];
}

/** Versione delle colonne (cosm_schema_upgrade): 2 = site_badges (R9), 3 = le righe delle impostazioni nuove (sconto_premium),
 *  4 = varianti di colore (variant_of e tint dei pezzi, variant_of dei Set). */
const COSM_SCHEMA_VERSION = 4;

/**
 * Varianti di colore del catalogo di partenza: [slug del principale => slug degli altri colori]. Ogni colore resta un
 * pezzo suo (prezzo, chi lo possiede); nello shop si vedono insieme, con la scelta del colore.
 */
const COSM_SEED_VARIANTS = [
    'chat-accento-rosso' => ['chat-accento-bianco', 'chat-accento-giallo', 'chat-accento-ambra', 'chat-accento-lime', 'chat-accento-verde',
        'chat-accento-turchese', 'chat-accento-ciano', 'chat-accento-blu', 'chat-accento-viola', 'chat-accento-rosa', 'chat-accento-grigio'],
    'filo-argento' => ['filo-rame', 'filo-ossidiana'],
];

/** Vero se ci sono le colonne delle varianti (dopo la migrazione o cosm_schema_upgrade 4). */
function cosm_variants_ready(mysqli $mysqli): bool
{
    static $ready = null;
    return $ready ??= auth_column_exists($mysqli, 'cosmetic_items', 'variant_of') && auth_column_exists($mysqli, 'cosmetic_sets', 'variant_of');
}

/** Mette insieme i colori del catalogo di partenza. Solo dove il pannello non ha gia' deciso (variant_of vuoto). */
function cosm_variants_seed(mysqli $mysqli): void
{
    if (!cosm_variants_ready($mysqli)) {
        return;
    }
    $stmt = $mysqli->prepare('UPDATE cosmetic_items v JOIN cosmetic_items l ON l.slug = ?
        SET v.variant_of = l.id WHERE v.slug = ? AND v.variant_of IS NULL AND v.id <> l.id AND l.variant_of IS NULL');
    if (!$stmt) {
        return;
    }
    foreach (COSM_SEED_VARIANTS as $lead => $others) {
        foreach ($others as $slug) {
            $stmt->bind_param('ss', $lead, $slug);
            $stmt->execute();
        }
    }
    $stmt->close();
}

/** Le impostazioni dello shop e i valori di partenza. */
const COSM_SETTINGS_DEFAULTS = [
    'aperto' => '0',          // 1 = lo vede chiunque; 0 = solo lo staff
    'vetrina_set' => '2',     // Set in vetrina ogni settimana
    'vetrina_pezzi' => '8',   // pezzi singoli in vetrina
    'pausa_set' => '4',       // settimane prima che un Set possa tornare
    'pausa_pezzi' => '3',     // settimane prima che un pezzo possa tornare
    'affare_sconto' => '25',  // sconto dell'affare della settimana (0 = niente affare)
    'mitici_set' => '1',      // al massimo quanti Set Mitici a settimana
    'sconto_premium' => '10', // sconto in piu' per chi ha Premium, sopra quelli dello shop (0 = niente)
    // Musica dello shop (pannello › Impostazioni, solo owner): un brano in /audio/shop/ che
    // ognuno accende e spegne per se'; non parte mai da sola.
    'musica_attiva' => '0',
    'musica_url' => '',
    'musica_titolo' => '',
    'musica_volume' => '30',  // volume di partenza, 0-100
];

/** Un brano della musica dello shop: un file vero in /audio/shop/ (mp3, ogg, m4a). */
function cosm_music_url_ok(string $url): bool
{
    if (!preg_match('~^/audio/shop/[A-Za-z0-9_.-]{1,160}\.(?:mp3|ogg|m4a)$~i', $url) || str_contains($url, '..')) {
        return false;
    }
    return is_file(__DIR__ . '/../..' . $url);
}

/**
 * Vero se lo shop puo' lavorare. Al primo uso senza tabelle prova a crearle e
 * a riempirle; il risultato resta valido per tutta la richiesta.
 */
function cosm_ready(?mysqli $mysqli): bool
{
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }
    if (!$mysqli instanceof mysqli) {
        return false;
    }
    if (auth_table_exists($mysqli, 'user_cosmetic_loadout')) {
        cosm_after_ready($mysqli);
        return $ready = true;
    }
    try {
        $ready = cosm_install($mysqli);
    } catch (Throwable $e) {
        error_log('[cosm] creazione tabelle: ' . $e->getMessage());
        $ready = false;
    }
    if ($ready) {
        cosm_after_ready($mysqli);
    }
    return $ready;
}

/** Crea tutte le tabelle e le riempie. Vero se alla fine ci sono. */
function cosm_install(mysqli $mysqli): bool
{
    foreach (cosm_schema_sql() as $table => $sql) {
        if (!$mysqli->query($sql)) {
            error_log('[cosm] ' . $table . ': ' . $mysqli->error);
            return false;
        }
    }
    cosm_seed_catalog($mysqli);
    return true;
}

/** Cose da fare una volta sola anche quando le tabelle c'erano gia' (migrazione applicata). */
function cosm_after_ready(mysqli $mysqli): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $settings = cosm_settings($mysqli);
        $catalogOld = !isset($settings['catalogo']) || (int)($settings['catalogo_v'] ?? 1) < COSM_CATALOG_VERSION;
        if ($catalogOld) {
            cosm_seed_catalog($mysqli);
        }
        if (!isset($settings['legacy_import'])) {
            cosm_import_legacy($mysqli);
        }
        // R9: la colonna dei badge «nel resto del sito» (fino a 3). Una volta sola, segnata in schema_v.
        $schemaOld = (int)($settings['schema_v'] ?? 1) < COSM_SCHEMA_VERSION;
        if ($schemaOld) {
            cosm_schema_upgrade($mysqli);
        }
        if ($catalogOld || $schemaOld || !isset($settings['legacy_import'])) {
            cosm_settings($mysqli, true);
        }
    } catch (Throwable $e) {
        error_log('[cosm] preparazione: ' . $e->getMessage());
    }
}

/**
 * Le colonne aggiunte dopo B1 su un database che aveva gia' le tabelle (la
 * migrazione 2026_12_08_badge_accanto_al_nome.sql fa la stessa cosa).
 * 2 = user_cosmetic_loadout.site_badges (R9).
 * 3 = le impostazioni arrivate dopo (sconto_premium): la riga c'e' sempre, cosi'
 *     si cambia anche a mano; quelle che ci sono gia' non si toccano.
 */
function cosm_schema_upgrade(mysqli $mysqli): void
{
    if (!auth_column_exists($mysqli, 'user_cosmetic_loadout', 'site_badges')
        && !$mysqli->query('ALTER TABLE user_cosmetic_loadout ADD COLUMN site_badges VARCHAR(64) NULL DEFAULT NULL AFTER name_badges')) {
        error_log('[cosm] site_badges: ' . $mysqli->error);
        return;
    }
    // 4: varianti di colore (la migrazione 2026_12_09_varianti_colore.sql fa la stessa cosa).
    foreach ([
        ['cosmetic_items', 'variant_of', 'ALTER TABLE cosmetic_items ADD COLUMN variant_of INT UNSIGNED NULL DEFAULT NULL AFTER legacy_item_id, ADD KEY idx_cosm_variant (variant_of)'],
        ['cosmetic_items', 'tint', 'ALTER TABLE cosmetic_items ADD COLUMN tint VARCHAR(16) NULL DEFAULT NULL AFTER variant_of'],
        ['cosmetic_sets', 'variant_of', 'ALTER TABLE cosmetic_sets ADD COLUMN variant_of INT UNSIGNED NULL DEFAULT NULL AFTER position, ADD KEY idx_cosm_set_variant (variant_of)'],
    ] as [$table, $column, $sql]) {
        if (!auth_column_exists($mysqli, $table, $column) && !$mysqli->query($sql)) {
            error_log('[cosm] ' . $table . '.' . $column . ': ' . $mysqli->error);
            return;
        }
    }
    cosm_variants_seed($mysqli);
    $fill = $mysqli->prepare('INSERT IGNORE INTO cosmetic_settings (chiave, valore) VALUES (?, ?)');
    if ($fill) {
        foreach (COSM_SETTINGS_DEFAULTS as $key => $value) {
            $fill->bind_param('ss', $key, $value);
            $fill->execute();
        }
        $fill->close();
    }
    $v = (string)COSM_SCHEMA_VERSION;
    $stmt = $mysqli->prepare("INSERT INTO cosmetic_settings (chiave, valore) VALUES ('schema_v', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)");
    if ($stmt) {
        $stmt->bind_param('s', $v);
        $stmt->execute();
        $stmt->close();
    }
}

/**
 * Lo shop nuovo e' aperto a tutti? Controllo leggero per chi non deve creare
 * niente (il vecchio endpoint degli oggetti Godos): se la tabella non c'e', no.
 */
function cosm_shop_open_light(?mysqli $mysqli): bool
{
    return $mysqli instanceof mysqli
        && auth_table_exists($mysqli, 'cosmetic_settings')
        && cosm_setting_raw($mysqli, 'aperto') === '1';
}

/* ── Impostazioni ─────────────────────────────────────────────────────── */

function cosm_setting_raw(mysqli $mysqli, string $key): ?string
{
    $stmt = $mysqli->prepare('SELECT valore FROM cosmetic_settings WHERE chiave = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_row();
    $stmt->close();
    return $row ? (string)$row[0] : null;
}

function cosm_setting_write(mysqli $mysqli, string $key, string $value): bool
{
    $stmt = $mysqli->prepare('INSERT INTO cosmetic_settings (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ss', $key, $value);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

/**
 * Tutte le impostazioni con i valori di partenza per quelle mai scritte, piu'
 * le chiavi di servizio (catalogo, legacy_import) se ci sono. Una query sola,
 * poi resta in memoria per la richiesta.
 */
function cosm_settings(mysqli $mysqli, bool $fresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$fresh) {
        return $cache;
    }
    $out = COSM_SETTINGS_DEFAULTS;
    try {
        $res = $mysqli->query('SELECT chiave, valore FROM cosmetic_settings');
        while ($res && ($row = $res->fetch_assoc())) {
            $out[(string)$row['chiave']] = (string)$row['valore'];
        }
    } catch (Throwable $e) {
        error_log('[cosm] impostazioni: ' . $e->getMessage());
    }
    return $cache = $out;
}

/* ── Catalogo iniziale ────────────────────────────────────────────────── */

/**
 * L'id di un badge con questo slug, creato se manca (come i badge dei
 * Duelli). Null se le tabelle dei badge non ci sono.
 */
function cosm_badge_ensure(mysqli $mysqli, array $def): ?int
{
    if (!auth_table_exists($mysqli, 'custom_badges')) {
        return null;
    }
    $stmt = $mysqli->prepare('SELECT id FROM custom_badges WHERE slug = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $def['slug']);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_row();
    $stmt->close();
    if ($row) {
        return (int)$row[0];
    }

    $glow = (int)($def['glow'] ?? 0);
    $type = (string)($def['badge_type'] ?? 'custom');
    $stmt = $mysqli->prepare('INSERT INTO custom_badges (slug, name, name_en, tooltip, tooltip_en, descrizione, descrizione_en, image_url, color, glow, animation, badge_type)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    if (!$stmt) {
        error_log('[cosm] badge ' . $def['slug'] . ': ' . $mysqli->error);
        return null;
    }
    $stmt->bind_param('sssssssssiss', $def['slug'], $def['name'], $def['name_en'], $def['descrizione'], $def['descrizione_en'],
        $def['descrizione'], $def['descrizione_en'], $def['image_url'], $def['color'], $glow, $def['animation'], $type);
    $ok = $stmt->execute();
    $id = (int)$stmt->insert_id;
    $stmt->close();
    return $ok && $id > 0 ? $id : null;
}

/**
 * Inserisce il catalogo di seed.php senza toccare cio' che c'e' gia' (per
 * slug). Si puo' rilanciare: aggiunge solo i pezzi nuovi.
 */
function cosm_seed_catalog(mysqli $mysqli): void
{
    // Le impostazioni di partenza come righe vere, come fa la migrazione:
    // cosi' si possono anche cambiare da phpMyAdmin con un UPDATE.
    $insSetting = $mysqli->prepare('INSERT IGNORE INTO cosmetic_settings (chiave, valore) VALUES (?, ?)');
    if ($insSetting) {
        foreach (COSM_SETTINGS_DEFAULTS as $key => $value) {
            $insSetting->bind_param('ss', $key, $value);
            $insSetting->execute();
        }
        $insSetting->close();
    }

    $insItem = $mysqli->prepare('INSERT IGNORE INTO cosmetic_items
        (slug, slot, template, palette, name_it, name_en, desc_it, desc_en, rarity, price_godos, pool, unlock_rule, position)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    if (!$insItem) {
        throw new RuntimeException('seed: ' . $mysqli->error);
    }
    foreach (cosm_seed_all_items() as $it) {
        $insItem->bind_param('sssssssssissi', $it['slug'], $it['slot'], $it['template'], $it['palette'], $it['name_it'], $it['name_en'],
            $it['desc_it'], $it['desc_en'], $it['rarity'], $it['price_godos'], $it['pool'], $it['unlock_rule'], $it['position']);
        $insItem->execute();
        if (!empty($it['badge'])) {
            $badgeId = cosm_badge_ensure($mysqli, $it['badge'] + [
                'name' => $it['name_it'], 'name_en' => $it['name_en'],
                'descrizione' => $it['desc_it'], 'descrizione_en' => $it['desc_en'], 'badge_type' => 'custom',
            ]);
            if ($badgeId) {
                $up = $mysqli->prepare('UPDATE cosmetic_items SET badge_id = ? WHERE slug = ? AND badge_id IS NULL');
                $up->bind_param('is', $badgeId, $it['slug']);
                $up->execute();
                $up->close();
            }
        }
    }
    $insItem->close();

    $insSet = $mysqli->prepare('INSERT IGNORE INTO cosmetic_sets (slug, name_it, name_en, desc_it, desc_en, rarity, palette, discount_pct, pool, emblem, position)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $pos = 0;
    foreach (cosm_seed_sets() as $set) {
        $pos += 10;
        $insSet->bind_param('sssssssissi', $set['slug'], $set['name_it'], $set['name_en'], $set['desc_it'], $set['desc_en'],
            $set['rarity'], $set['palette'], $set['discount_pct'], $set['pool'], $set['emblem'], $pos);
        $insSet->execute();

        $badgeId = cosm_badge_ensure($mysqli, cosm_seed_set_badge($set));
        if ($badgeId) {
            $up = $mysqli->prepare('UPDATE cosmetic_sets SET badge_id = ? WHERE slug = ? AND badge_id IS NULL');
            $up->bind_param('is', $badgeId, $set['slug']);
            $up->execute();
            $up->close();
        }

        $k = 0;
        foreach ($set['pieces'] as $piece) {
            $k++;
            $link = $mysqli->prepare('INSERT IGNORE INTO cosmetic_set_items (set_id, item_id, position)
                SELECT s.id, i.id, ? FROM cosmetic_sets s JOIN cosmetic_items i ON i.slug = ? WHERE s.slug = ?');
            $link->bind_param('iss', $k, $piece['slug'], $set['slug']);
            $link->execute();
            $link->close();
        }
    }
    $insSet->close();

    cosm_seed_apply_revisions($mysqli);
    cosm_variants_seed($mysqli); // i colori dello stesso pezzo insieme (se le colonne ci sono gia')

    $mysqli->query("INSERT IGNORE INTO cosmetic_settings (chiave, valore) VALUES ('catalogo', '" . date('Y-m-d H:i:s') . "')");
    $mysqli->query("INSERT INTO cosmetic_settings (chiave, valore) VALUES ('catalogo_v', '" . (int)COSM_CATALOG_VERSION . "') ON DUPLICATE KEY UPDATE valore = VALUES(valore)");
}

/**
 * Ritocchi del catalogo per i database gia' riempiti (includes/cosmetics/revisions.php): il
 * riempimento usa INSERT IGNORE e non cambierebbe le righe che ci sono. Un campo cambia solo se ha
 * ancora il valore di prima del seed (quello cambiato dal pannello resta); se cambiano colori,
 * modello o nome, il look di chi indossa il pezzo si rifa'. Restituisce gli slug toccati.
 */
function cosm_seed_apply_revisions(mysqli $mysqli): array
{
    $file = __DIR__ . '/revisions.php';
    if (!is_file($file)) {
        return [];
    }
    $allowed = ['template', 'palette', 'name_it', 'name_en', 'desc_it', 'desc_en'];
    $touched = [];
    $looks = [];
    foreach ((array)require $file as $items) {
        foreach ((array)$items as $slug => $fields) {
            foreach ((array)$fields as $field => $pair) {
                if (!in_array($field, $allowed, true) || !is_array($pair) || count($pair) !== 2) {
                    continue;
                }
                [$old, $new] = array_values($pair);
                $slug = (string)$slug;
                // R10: le righe 'set:<slug>' sono i testi di un Set (cosmetic_sets), solo nomi e descrizioni
                $isSet = str_starts_with($slug, 'set:');
                if ($isSet && !in_array($field, ['name_it', 'name_en', 'desc_it', 'desc_en'], true)) {
                    continue;
                }
                $table = $isSet ? 'cosmetic_sets' : 'cosmetic_items';
                $key = $isSet ? substr($slug, 4) : $slug;
                $st = $old === null
                    ? $mysqli->prepare("UPDATE `$table` SET `$field` = ? WHERE slug = ? AND `$field` IS NULL")
                    : $mysqli->prepare("UPDATE `$table` SET `$field` = ? WHERE slug = ? AND BINARY `$field` = ?");
                if (!$st) {
                    continue;
                }
                if ($old === null) {
                    $st->bind_param('ss', $new, $key);
                } else {
                    $old = (string)$old;
                    $st->bind_param('sss', $new, $key, $old);
                }
                $st->execute();
                if ($st->affected_rows > 0) {
                    $touched[$slug] = true;
                    if (!$isSet && ($field === 'palette' || $field === 'template' || str_starts_with($field, 'name_'))) {
                        $looks[$slug] = true;
                    }
                }
                $st->close();
            }
        }
    }
    if ($looks) {
        require_once __DIR__ . '/loadout.php';
        foreach (array_keys($looks) as $slug) {
            $row = cosm_rows($mysqli, 'SELECT id FROM cosmetic_items WHERE slug = ?', 's', [$slug]);
            if ($row) {
                cosm_render_rebuild_item($mysqli, (int)$row[0]['id']);
            }
        }
    }
    return array_keys($touched);
}

/**
 * Copia i badge del vecchio negozio Godos (godos_shop_items) nel catalogo,
 * come pezzi di tipo badge, e segna come posseduti quelli gia' comprati. Le
 * colonne aggiunte dalla migrazione dello shop (date, archivio, posizione) si
 * usano solo se ci sono. Si fa una volta: lo ricorda l'impostazione
 * legacy_import.
 */
function cosm_import_legacy(mysqli $mysqli): void
{
    if (!auth_table_exists($mysqli, 'godos_shop_items')) {
        cosm_setting_write($mysqli, 'legacy_import', 'nessuna tabella');
        return;
    }

    $has = static fn(string $col): bool => auth_column_exists($mysqli, 'godos_shop_items', $col);
    $archived = $has('archiviato_at') ? 'archiviato_at' : 'NULL';
    $from = $has('disponibile_dal') ? 'disponibile_dal' : 'NULL';
    $until = $has('disponibile_fino') ? 'disponibile_fino' : 'NULL';
    $position = $has('posizione') ? 'posizione' : 'id';

    $sold = [];
    if (auth_table_exists($mysqli, 'user_godos_shop_purchases')) {
        $res = $mysqli->query('SELECT item_id, COUNT(*) AS n FROM user_godos_shop_purchases GROUP BY item_id');
        while ($res && ($row = $res->fetch_assoc())) {
            $sold[(int)$row['item_id']] = (int)$row['n'];
        }
    }

    $res = $mysqli->query("SELECT id, name_it, name_en, description_it, description_en, price_godos, item_value, availability, active,
        $archived AS archived_at, $from AS dal, $until AS fino, $position AS pos
        FROM godos_shop_items WHERE item_type = 'badge'");
    $copied = 0;
    while ($res && ($row = $res->fetch_assoc())) {
        $price = max(0, (int)$row['price_godos']);
        $rarity = $price <= 2500 ? 'comune' : ($price <= 5000 ? 'raro' : ($price <= 9000 ? 'epico' : ($price <= 18000 ? 'leggendario' : 'mitico')));
        $left = $row['availability'] !== null ? max(0, (int)$row['availability']) : null;
        $total = $left !== null ? $left + ($sold[(int)$row['id']] ?? 0) : null;
        $pool = ($left !== null || $row['dal'] !== null || $row['fino'] !== null) ? 'limitato' : 'permanente';
        $slug = 'legacy-badge-' . (int)$row['id'];
        $nameIt = mb_substr(trim((string)$row['name_it']) ?: 'Badge', 0, 80);
        $nameEn = mb_substr(trim((string)$row['name_en']), 0, 80);
        $descIt = mb_substr(trim((string)$row['description_it']), 0, 240);
        $descEn = mb_substr(trim((string)$row['description_en']), 0, 240);
        $badgeId = (int)$row['item_value'] ?: null;
        $active = (int)$row['active'] === 1 ? 1 : 0;
        $legacyId = (int)$row['id'];
        $posValue = 10000 + (int)$row['pos'];

        $stmt = $mysqli->prepare("INSERT IGNORE INTO cosmetic_items
            (slug, slot, template, name_it, name_en, desc_it, desc_en, rarity, price_godos, pool, badge_id, stock_total, stock_left,
             available_from, available_until, active, position, legacy_item_id, archived_at)
            VALUES (?, 'badge', 'badge', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('ssssssisiiissiiis', $slug, $nameIt, $nameEn, $descIt, $descEn, $rarity, $price, $pool, $badgeId,
            $total, $left, $row['dal'], $row['fino'], $active, $posValue, $legacyId, $row['archived_at']);
        $stmt->execute();
        $copied += $stmt->affected_rows > 0 ? 1 : 0;
        $stmt->close();
    }

    if (auth_table_exists($mysqli, 'user_godos_shop_purchases')) {
        $when = auth_column_exists($mysqli, 'user_godos_shop_purchases', 'created_at') ? 'MIN(p.created_at)' : 'NOW()';
        $mysqli->query("INSERT IGNORE INTO user_cosmetics (user_id, item_id, source, price_paid, acquired_at)
            SELECT p.user_id, c.id, 'migrazione', c.price_godos, $when
            FROM user_godos_shop_purchases p
            JOIN cosmetic_items c ON c.legacy_item_id = p.item_id
            GROUP BY p.user_id, c.id, c.price_godos");
    }

    cosm_setting_write($mysqli, 'legacy_import', date('Y-m-d H:i:s') . ' · ' . $copied . ' badge');
}
