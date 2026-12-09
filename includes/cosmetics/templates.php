<?php

declare(strict_types=1);

/**
 * Shop Godos — i tipi di cosmetico, le rarita', i gruppi e i modelli grafici.
 *
 * Un cosmetico e' un modello disegnato nel codice (CSS/SVG/canvas, vedi
 * assets/cosmetics/) piu' una tavolozza di 2-3 colori, oppure (R8) il modello
 * «su_misura» fatto dal pannello con la sua descrizione (design.php). Qui sta l'elenco chiuso
 * dei modelli: il catalogo, il pannello e il salvataggio accettano solo questi,
 * cosi' nessuno puo' scrivere CSS o nomi inventati.
 */

/** I tipi, con la colonna del guardaroba che li tiene addosso (null = non si equipaggia). */
const COSM_SLOTS = [
    'frame' => 'frame_id',
    'profile_fx' => 'profile_fx_id',
    'name_style' => 'name_style_id',
    'title' => 'title_id',
    'card_theme' => 'card_theme_id',
    'chat_flair' => 'chat_flair_id',
    'entrance' => 'entrance_id',
    // GODO!: il retro delle carte (migrazione 2026_12_17_cosmetics_sleeves.sql; prima la colonna non c'e' e lo slot resta spento).
    'card_sleeve' => 'card_sleeve_id',
    'badge' => null,
];

/** Le chiavi corte del render salvato nel guardaroba (user_cosmetic_loadout.render). */
const COSM_RENDER_KEYS = [
    'frame' => 'f',
    'profile_fx' => 'x',
    'name_style' => 'n',
    'title' => 'ti',
    'card_theme' => 'k',
    'chat_flair' => 'c',
    'entrance' => 'e',
    'card_sleeve' => 'sl',
];

const COSM_RARITIES = ['comune', 'raro', 'epico', 'leggendario', 'mitico'];

/** Pezzi in un Set (o bundle): da 2 a questo, di qualunque tipo, anche piu' dello stesso tipo. */
const COSM_SET_PIECES_MAX = 24;
const COSM_POOLS = ['permanente', 'rotazione', 'limitato', 'esclusivo'];
const COSM_SET_POOLS = ['permanente', 'rotazione', 'limitato'];

/**
 * Prezzi di riferimento per tipo e rarita': li suggerisce il pannello e li usa il catalogo di partenza.
 * Bilanciati su una multi della lootbox a 1000 Godos e ~300-500 Godos/giorno per un utente attivo
 * (migrazione SQL: migrations/2026_12_10_bilancia_prezzi_cosmetici.sql).
 */
const COSM_PRICES = [
    'frame' => ['comune' => 500, 'raro' => 900, 'epico' => 1600, 'leggendario' => 2800, 'mitico' => 4500],
    'profile_fx' => ['raro' => 900, 'epico' => 1600, 'leggendario' => 3000, 'mitico' => 5000],
    'name_style' => ['comune' => 400, 'raro' => 700, 'epico' => 1400, 'leggendario' => 2400, 'mitico' => 4000],
    'title' => ['comune' => 300, 'raro' => 500, 'epico' => 1000, 'leggendario' => 1800],
    'card_theme' => ['raro' => 800, 'epico' => 1500, 'leggendario' => 2600, 'mitico' => 4200],
    'chat_flair' => ['comune' => 300, 'raro' => 600, 'epico' => 1200, 'leggendario' => 2000],
    'entrance' => ['raro' => 700, 'epico' => 1400, 'leggendario' => 2400, 'mitico' => 4000],
    'badge' => ['comune' => 300, 'raro' => 600, 'epico' => 1200, 'leggendario' => 2000],
    'card_sleeve' => ['comune' => 300, 'raro' => 600, 'epico' => 1100, 'leggendario' => 2000, 'mitico' => 3600],
];

/**
 * I modelli grafici per tipo. Il nome e' quello di data-cf / data-cn / ...
 * nei fogli di assets/cosmetics/.
 */
function cosm_templates(): array
{
    return [
        'frame' => [
            'eclissi', 'prisma', 'alloro', 'sakura', 'hud', 'lente', 'caos', 'cristalli', 'godos',
            'filo', 'doppio', 'orbita', 'radar', 'vinile', 'pixel', 'neon',
            'giroscopio', 'catene', 'fiamma', 'aurora', 'tempesta', 'fenice', 'buconero', 'supernova', 'su_misura',
        ],
        'profile_fx' => [
            'eclissi', 'caustiche', 'foglia', 'petali', 'segnale', 'nebbia', 'braci', 'neve', 'jackpot',
            'lucciole', 'neveleggera', 'stellecadenti', 'pioggianeon', 'foglie', 'coriandoli', 'fulmini', 'pixelrain', 'aurora', 'stormo', 'hanami', 'su_misura',
        ],
        'name_style' => [
            'luce', 'holo', 'oro', 'sakura', 'glitch', 'stelle', 'rovente', 'brina', 'conio',
            'argento', 'rame', 'ossidiana', 'tramonto', 'mare', 'marmo', 'neonrosso', 'lava', 'inchiostro', 'glitchlieve', 'brace', 'orosa', 'aurora', 'su_misura',
        ],
        'title' => ['semplice', 'corona', 'foil', 'oro', 'inchiostro', 'glitch', 'abisso', 'brace', 'gelo', 'conio', 'hanami', 'torre', 'theone', 'stagione', 'collezione', 'su_misura'],
        'card_theme' => ['totalita', 'holo', 'hud', 'brina', 'carbonio', 'cartariso', 'lineasottile', 'marmo', 'circuito', 'iride', 'velluto', 'filigrana', 'lacca', 'hanami', 'abisso', 'cremisi', 'forziere', 'su_misura'],
        'chat_flair' => ['accento', 'sigillo', 'petalo', 'orbita', 'squarcio', 'godo', 'scintilla', 'stella', 'cuorepixel', 'fulmine', 'firma', 'onda', 'cometa', 'corona', 'prisma', 'terminale', 'brina', 'su_misura'],
        'entrance' => ['dissolvenza', 'sipario', 'avvio', 'petali', 'cristallo', 'fulmine', 'eclissi', 'oro', 'portale', 'rifrazione', 'proclama', 'lacerazione', 'hanami', 'su_misura'],
        // GODO!: i retro delle carte. Quelli del negozio sono preset dei parametri «su misura» (design.php,
        // cosm_sleeve_preset); eclissi...fornace hanno in piu' l'arte di assets/cosmetics/sleeves.css (blocco ARTE, generato da
        // proposte-home/strumenti/godo/genera-sleeve-arte.js con i disegni in assets/cosmetics/sleeves/).
        'card_sleeve' => ['tinta', 'righe', 'pois', 'griglia', 'onde', 'stellato', 'carbonio', 'filigrana', 'neon',
            'eclissi', 'prisma', 'lacca', 'hanami', 'hud', 'abisso', 'cremisi', 'gelo', 'tesoro', 'aura', 'fornace', 'impresa', 'su_misura'],
        'badge' => ['badge'],
    ];
}

function cosm_slot_valid(string $slot): bool
{
    return array_key_exists($slot, COSM_SLOTS);
}

function cosm_slot_equippable(string $slot): bool
{
    return (COSM_SLOTS[$slot] ?? null) !== null;
}

function cosm_template_valid(string $slot, string $template): bool
{
    return in_array($template, cosm_templates()[$slot] ?? [], true);
}

/** Prezzo suggerito per tipo e rarita', 0 se la combinazione non ha senso. */
function cosm_suggested_price(string $slot, string $rarity): int
{
    return (int)(COSM_PRICES[$slot][$rarity] ?? 0);
}

/**
 * La tavolozza ripulita: fino a tre colori #rrggbb separati da virgola, o
 * null. Qualunque altra cosa viene scartata.
 */
function cosm_palette_clean(?string $palette): ?string
{
    if ($palette === null || trim($palette) === '') {
        return null;
    }
    $out = [];
    foreach (explode(',', $palette) as $color) {
        $color = strtolower(trim($color));
        if (preg_match('/^#[0-9a-f]{6}$/', $color)) {
            $out[] = $color;
        }
        if (count($out) === 3) {
            break;
        }
    }
    return $out ? implode(',', $out) : null;
}

/**
 * Varianti di colore: la tinta di un pezzo con i colori fissi nel disegno, «gradi,saturazione» (es. «-40,120»):
 * hue-rotate da -180 a 180 gradi e saturate dal 20 al 300 per cento, sullo strato del cosmetico. null = nessuna
 * tinta (anche «0,100», che non cambierebbe niente). Gemella in assets/cosmetics/cosmetics.js (tint).
 */
function cosm_tint_clean($tint): ?string
{
    if (!is_string($tint) || !preg_match('/^\s*(-?\d{1,3})\s*,\s*(\d{1,3})\s*$/', $tint, $m)) {
        return null;
    }
    $h = max(-180, min(180, (int)$m[1]));
    $s = max(20, min(300, (int)$m[2]));
    return $h === 0 && $s === 100 ? null : $h . ',' . $s;
}

/** La tinta come filtro CSS («hue-rotate(-40deg) saturate(120%)»), o '' senza tinta. */
function cosm_tint_css($tint): string
{
    $clean = cosm_tint_clean($tint);
    if ($clean === null) {
        return '';
    }
    [$h, $s] = array_map('intval', explode(',', $clean));
    return 'hue-rotate(' . $h . 'deg) saturate(' . $s . '%)';
}

/** Arrotonda per difetto ai 50 Godos (prezzi scontati e Set). */
function cosm_floor50(int|float $value): int
{
    $value = (int)floor($value);
    return max(0, intdiv($value, 50) * 50);
}

// R8: i pezzi su misura (descrizione controllata e markup).
require_once __DIR__ . '/design.php';
