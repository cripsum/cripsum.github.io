<?php

declare(strict_types=1);

/**
 * Shop Godos — controllo presenza tabelle, impostazioni e badge di supporto.
 *
 * Le tabelle e le modifiche di schema vengono gestite tramite le migrazioni SQL
 * in migrations/ (nessuna CREATE TABLE / ALTER TABLE o seed automatico a runtime).
 */

require_once __DIR__ . '/../security_helpers.php';
require_once __DIR__ . '/templates.php';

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

/** Vero se ci sono le colonne delle varianti di colore (migrazione 2026_12_09_varianti_colore.sql). */
function cosm_variants_ready(mysqli $mysqli): bool
{
    static $ready = null;
    return $ready ??= auth_column_exists($mysqli, 'cosmetic_items', 'variant_of') && auth_column_exists($mysqli, 'cosmetic_sets', 'variant_of');
}

/** Un brano della musica dello shop: un file vero in /audio/shop/ (mp3, ogg, m4a). */
function cosm_music_url_ok(string $url): bool
{
    if (!preg_match('~^/audio/shop/[A-Za-z0-9_.-]{1,160}\.(?:mp3|ogg|m4a)$~i', $url) || str_contains($url, '..')) {
        return false;
    }
    return is_file(__DIR__ . '/../..' . $url);
}

/**
 * Vero se le tabelle dello shop sono presenti nel database.
 * Il risultato resta valido per tutta la richiesta.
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
    return $ready = auth_table_exists($mysqli, 'user_cosmetic_loadout');
}

/**
 * Lo shop nuovo e' aperto a tutti? Controllo leggero per il vecchio endpoint
 * degli oggetti Godos e le altre pagine: se la tabella non c'e', no.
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
 * Tutte le impostazioni con i valori di partenza per quelle mai scritte.
 * Una query sola, poi resta in memoria per la richiesta.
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

/* ── Badge di supporto ────────────────────────────────────────────────── */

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
