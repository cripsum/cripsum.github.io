<?php

/**
 * Cripsum™ — Immagine di anteprima del Rewind
 *
 * La card 1200x630 che Discord, WhatsApp e i social mostrano quando qualcuno
 * incolla il link di un Rewind condiviso. E' la card «Manifesto» della storia
 * in orizzontale: il numero piu' grande enorme, l'archetipo, due righe di dati.
 * Usa le statistiche e il colore che la persona ha scelto per la sua card.
 *
 * Endpoint : GET /api/rewind/card.php?token=<22 caratteri>&lang=it|en
 * Auth     : nessuna — il token è l'autorizzazione, come per la pagina
 *            pubblica. Vale solo per i Rewind con is_public = 1.
 *
 * Disegna con le funzioni delle anteprime del sito (includes/og/draw.php):
 * al doppio, poi rimpicciolito, in JPEG sotto i 300 KB (WhatsApp). Senza GD o
 * senza i caratteri si rimanda all'immagine statica del sito.
 */

// Risposta da cache pubblica: mai cookie d'accesso qui (auth_cookies_allowed).
define('CRIPSUM_NO_AUTH_COOKIES', true);
require_once __DIR__ . '/../../config/session_init.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/rewind_helpers.php';
require_once __DIR__ . '/../../includes/cripsum_og.php';
require_once __DIR__ . '/../../includes/og/draw.php';

/** Ripiego: l'immagine statica del sito. */
function rewind_card_fallback(): void
{
    header('Location: /img/og-default.jpg', true, 302);
    exit;
}

if (!cripsum_og_cards_ready()) {
    rewind_card_fallback();
}

$token = (string)($_GET['token'] ?? '');
if (!preg_match('/^[A-Za-z0-9_-]{22}$/', $token)) {
    rewind_card_fallback();
}

// Lettura diretta: rewind_load_shared() incrementerebbe il contatore delle
// visite, e un'anteprima generata da un bot non è una visita.
$row = rewind_row(
    $mysqli,
    'SELECT payload FROM user_rewind WHERE share_token = ? AND is_public = 1 LIMIT 1',
    's',
    [$token]
);
$styleRow = $row !== null
    ? rewind_row($mysqli, 'SELECT card_style FROM user_rewind WHERE share_token = ? LIMIT 1', 's', [$token])
    : null;

cripsum_release_session();

$data = $row !== null ? json_decode((string)$row['payload'], true) : null;
if (!is_array($data)) {
    rewind_card_fallback();
}
// solo quello che puo' stare in pubblico, come sulla pagina del link
$data = rewind_public_payload($data);

// ─────────────────────────────────────────────────────────────
//  COSA C'E' SCRITTO
// ─────────────────────────────────────────────────────────────

$lang = (($_GET['lang'] ?? '') === 'en') ? 'en' : 'it';
$isEn = $lang === 'en';
$tr = static fn(string $it, string $en): string => $isEn ? $en : $it;
$n = static fn($v): string => number_format((int)$v, 0, ',', '.');

$style = rewind_card_style_clean((string)($styleRow['card_style'] ?? '')) ?? '';
$parts = $style !== '' ? explode(',', $style) : [];
$chosen = isset($parts[3]) ? explode('.', $parts[3]) : [];
// il colore scelto vale se la card scelta e' proprio il Manifesto
$palette = ($parts[0] ?? '') === 'manifesto' ? (int)($parts[1] ?? 0) : 0;

$window = rewind_free_window();
$edition = (int)($window['year'] ?? date('Y'));
$username = (string)($data['user']['username'] ?? '');
$persona = (string)($data['persona'][$isEn ? 'name_en' : 'name_it'] ?? '');
// «Il Collezionista» → «COLLEZIONISTA», come sulla card
$personaWord = preg_replace($isEn ? '/^The\s+/u' : "/^(Il|Lo|La|L')\\s?/u", '', $persona);
$allTime = ($data['period']['key'] ?? '') === 'all';

// le statistiche della card (assets/rewind/rewind-cards.js, RW.cardStats)
$hasHours = !empty($data['hours']['has_data']);
$all = [
    'ore'    => [(int)($data['time']['hours'] ?? 0), fn($v) => $n($v), $tr('Ore su cripsum.com', 'Hours on cripsum.com')],
    'pull'   => [(int)($data['gacha']['pulls'] ?? 0), fn($v) => $n($v), $tr('Pull aperte', 'Pulls opened')],
    'torre'  => [(int)($data['tower']['best'] ?? 0), fn($v) => $v . '°', $tr('Piano della Torre', 'Tower floor')],
    'godo'   => [(int)($data['godo']['won'] ?? 0), fn($v) => $n($v), $tr('Mani di GODO! vinte', 'GODO! hands won')],
    'msg'    => [(int)($data['social']['msg_total'] ?? 0), fn($v) => $n($v), $tr('Messaggi scritti', 'Messages sent')],
    'giorni' => [(int)($data['time']['days_active'] ?? 0), fn($v) => $n($v), $tr('Giorni attivi', 'Active days')],
    'dle'    => [(int)($data['cripsumdle']['streak'] ?? 0), fn($v) => $n($v), $tr('Cripsumdle di fila', 'Cripsumdle streak')],
    'ach'    => [(int)($data['achievements']['unlocked_in_period'] ?? 0), fn($v) => $n($v), $tr('Achievement sbloccati', 'Achievements unlocked')],
    'nuovi'  => [(int)($data['gacha']['new_chars'] ?? 0), fn($v) => $n($v), $tr('Personaggi nuovi', 'New characters')],
    'ora'    => [$hasHours ? 1 : 0, fn($v) => (int)($data['hours']['peak_hour'] ?? 0) . ':00', $tr('Ora di punta', 'Peak hour')],
];
$stats = [];
foreach (array_unique(array_merge($chosen, array_keys($all))) as $key) {
    if (isset($all[$key]) && $all[$key][0] > 0) {
        $stats[] = [($all[$key][1])($all[$key][0]), $all[$key][2]];
    }
}
if ($stats === []) {
    $stats[] = ['0', $all['ore'][2]];
}
$hero = array_shift($stats);
$rows = array_slice($stats, 0, 2);

// ─────────────────────────────────────────────────────────────
//  DISEGNO
// ─────────────────────────────────────────────────────────────

const RW_OG_PALETTES = [
    [[242, 237, 227], [13, 13, 14], [255, 59, 43]],   // carta, inchiostro, rosso
    [[255, 59, 43], [242, 237, 227], [13, 13, 14]],   // rosso, carta, inchiostro
    [[13, 13, 14], [242, 237, 227], [214, 244, 66]],  // inchiostro, carta, lime
];

$s = 2;
$W = CRIPSUM_OG_W;
$H = CRIPSUM_OG_H;
$img = @imagecreatetruecolor($W * $s, $H * $s);
if ($img === false) {
    rewind_card_fallback();
}
imagealphablending($img, true);

[$bgRgb, $fgRgb, $acRgb] = RW_OG_PALETTES[$palette] ?? RW_OG_PALETTES[0];
$mix = static fn(array $a, array $b, float $t): array => [
    (int)round($a[0] + ($b[0] - $a[0]) * $t),
    (int)round($a[1] + ($b[1] - $a[1]) * $t),
    (int)round($a[2] + ($b[2] - $a[2]) * $t),
];
$bg = imagecolorallocate($img, ...$bgRgb);
$fg = imagecolorallocate($img, ...$fgRgb);
$ac = imagecolorallocate($img, ...$acRgb);
$dim = imagecolorallocate($img, ...$mix($fgRgb, $bgRgb, .38));
$line = imagecolorallocate($img, ...$mix($fgRgb, $bgRgb, .78));
imagefilledrectangle($img, 0, 0, $W * $s, $H * $s, $bg);

$rect = static function (float $x1, float $y1, float $x2, float $y2, int $color) use ($img, $s): void {
    imagefilledrectangle($img, (int)round($x1 * $s), (int)round($y1 * $s), (int)round($x2 * $s) - 1, (int)round($y2 * $s) - 1, $color);
};

/**
 * Poppins SemiBold reso piu' pieno: la stessa scritta ripetuta in un piccolo
 * cerchio. Sul server c'e' solo il SemiBold; la card della storia e' in Black.
 */
$heavy = static function (string $text, float $size, float $x, float $y, int $color, float $spacing = 0.0) use ($img, $s): float {
    $r = $size * 0.028;
    // due cerchi fitti di copie (al doppio della misura, mezzo pixel alla volta):
    // il bordo resta tondo, senza gradini
    $steps = max(12, (int)ceil($r * $s * 2.4));
    $offsets = [[0.0, 0.0]];
    foreach ([$r * 0.5, $r] as $radius) {
        for ($i = 0; $i < $steps; $i++) {
            $a = 2 * M_PI * $i / $steps;
            $offsets[] = [cos($a) * $radius, sin($a) * $radius];
        }
    }
    foreach ($offsets as [$dx, $dy]) {
        cripsum_og_text($img, $s, $text, 'SemiBold', $size, $x + $dx, $y + $dy, $color, $spacing);
    }

    return $x + cripsum_og_text_width($text, 'SemiBold', $size, $spacing) + $r;
};
$heavyWidth = static fn(string $text, float $size, float $spacing = 0.0): float => cripsum_og_text_width($text, 'SemiBold', $size, $spacing) + $size * 0.056;

$side = 64;
$right = $W - $side;
$upper = static fn(string $t): string => mb_strtoupper($t, 'UTF-8');

// In alto: testata e riga piena, come il Manifesto
cripsum_og_text($img, $s, 'CRIPSUM.COM REWIND', 'SemiBold', 21, $side, 86, $fg, 0.14);
$year = (string)$edition;
cripsum_og_text($img, $s, $year, 'SemiBold', 21, $right - cripsum_og_text_width($year, 'SemiBold', 21, 0.14), 86, $fg, 0.14);
$rect($side, 104, $right, 112, $fg);

// A sinistra: il numero enorme e cosa e'
$leftRoom = 620;
$heroSize = 260;
while ($heroSize > 90 && $heavyWidth($hero[0], $heroSize, -0.04) > $leftRoom) {
    $heroSize -= 6;
}
$heavy($hero[0], $heroSize, $side - $heroSize * 0.02, 382, $ac, -0.04);
$label = cripsum_og_limit([$hero[1]], 1, 'SemiBold', 32, $leftRoom, -0.01);
cripsum_og_text($img, $s, $label[0], 'SemiBold', 32, $side, 438, $fg, -0.01);

// A destra: l'archetipo e due righe di dati
$colX = 748;
$colRoom = $right - $colX;
$word = $upper($personaWord !== '' ? $personaWord : 'Rewind');
// la piu' grande che sta in due righe senza spezzare una parola
foreach ([66, 62, 58, 54, 50, 46, 42, 38, 34, 30] as $size) {
    $room = $colRoom - $size * 0.06;
    $whole = max(array_map(static fn(string $w): float => cripsum_og_text_width($w, 'SemiBold', $size, -0.03), explode(' ', $word))) <= $room;
    $lines = cripsum_og_wrap($word, 'SemiBold', $size, $room, -0.03);
    if ($whole && count($lines) <= 2) {
        break;
    }
}
$lines = cripsum_og_limit($lines, 2, 'SemiBold', $size, $colRoom - $size * 0.06, -0.03);
// la colonna finisce sulla stessa riga della scritta sotto il numero (y 438)
$tall = 16 + $size * 0.78 + (count($lines) - 1) * $size * 0.98 + 30 + max(0, count($rows) - 1) * 58 + ($rows ? 42 : -30);
$top = max(160, 438 - $tall);
cripsum_og_text($img, $s, $upper($tr('Il mio archetipo', 'My archetype')), 'SemiBold', 17, $colX, $top, $dim, 0.16);
$baseline = $top + 16 + $size * 0.78;
foreach ($lines as $i => $text) {
    $heavy($text, $size, $colX, $baseline, $fg, -0.03);
    if ($i < count($lines) - 1) {
        $baseline += $size * 0.98;
    }
}
$y = $baseline + 30;
foreach ($rows as [$value, $what]) {
    $rect($colX, $y, $right, $y + 3, $fg);
    $vSize = 34;
    $vw = $heavyWidth($value, $vSize, -0.02);
    $labelRoom = $colRoom - $vw - 20;
    $lab = cripsum_og_limit([$upper($what)], 1, 'SemiBold', 15, max(60, $labelRoom), 0.08);
    cripsum_og_text($img, $s, $lab[0], 'SemiBold', 15, $colX, $y + 37, $fg, 0.08);
    $heavy($value, $vSize, $right - $vw, $y + 42, $fg, -0.02);
    $y += 58;
}

// In fondo: chi e', da quando, dove
$rect($side, 512, $right, 514, $line);
$who = cripsum_og_limit(['@' . $username], 1, 'SemiBold', 32, 640, -0.01);
cripsum_og_text($img, $s, $who[0], 'SemiBold', 32, $side, 562, $fg, -0.01);
$period = $allTime
    ? $tr('Da sempre su cripsum.com', 'All time on cripsum.com')
    : $tr('Ultimi 365 giorni su cripsum.com', 'Last 365 days on cripsum.com');
cripsum_og_text($img, $s, $period, 'Regular', 20, $side, 594, $dim);
$url = 'cripsum.com/rewind';
cripsum_og_text($img, $s, $url, 'SemiBold', 24, $right - cripsum_og_text_width($url, 'SemiBold', 24, 0.0), 576, $fg);

// Rimpicciolita: lettere e bordi puliti
$out = imagecreatetruecolor($W, $H);
imagecopyresampled($out, $img, 0, 0, 0, 0, $W, $H, $W * $s, $H * $s);
imagedestroy($img);

$jpeg = '';
foreach ([90, 82, 72, 60] as $quality) {
    ob_start();
    $ok = imagejpeg($out, null, $quality);
    $jpeg = (string)ob_get_clean();
    if (!$ok) {
        $jpeg = '';
        break;
    }
    if (strlen($jpeg) <= CRIPSUM_OG_MAX_BYTES) {
        break;
    }
}
imagedestroy($out);

if ($jpeg === '') {
    rewind_card_fallback();
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . strlen($jpeg));
// Le anteprime vengono richieste da molti servizi: un giorno di cache basta,
// e il link della pagina cambia (v=) quando cambia il disegno.
header('Cache-Control: public, max-age=86400');
echo $jpeg;
