<?php
declare(strict_types=1);

/**
 * Il disegno di una card 1200×630: nome e testo a sinistra, riquadro a destra,
 * come img/og-default.jpg. Si disegna al doppio e si rimpicciolisce: cosi'
 * lettere e angoli escono puliti.
 *
 * Tutte le misure qui sotto sono quelle della card finita.
 */

const CRIPSUM_OG_W = 1200;
const CRIPSUM_OG_H = 630;
const CRIPSUM_OG_SIDE = 84;
/** Sopra i 300 KB WhatsApp non mostra l'anteprima grande. */
const CRIPSUM_OG_MAX_BYTES = 290000;

/** Il JPEG della scheda (gia' pulita da cripsum_og_card_clean), o null. */
function cripsum_og_draw(array $spec): ?string
{
    if (!cripsum_og_cards_ready()) {
        return null;
    }

    $s = 2;
    $img = @imagecreatetruecolor(CRIPSUM_OG_W * $s, CRIPSUM_OG_H * $s);
    if ($img === false) {
        return null;
    }
    $bg = imagecolorallocate($img, 10, 10, 11);
    imagefilledrectangle($img, 0, 0, CRIPSUM_OG_W * $s, CRIPSUM_OG_H * $s, $bg);

    $left = cripsum_og_draw_tile($img, $s, (string)$spec['tile']);

    $white = imagecolorallocate($img, 245, 245, 247);
    $soft = imagecolorallocate($img, 161, 161, 166);
    $dim = imagecolorallocate($img, 110, 110, 115);
    $x = CRIPSUM_OG_SIDE;
    $room = $left - 40 - $x;

    // «Cripsum» col ™ piccolo in alto.
    $end = cripsum_og_text($img, $s, 'Cripsum', 'SemiBold', 30, $x, 102, $white, -0.02);
    cripsum_og_text($img, $s, '™', 'SemiBold', 13, $end + 2, 90, $white);

    // Il titolo rimpicciolisce finche' sta in due o tre righe senza spezzare parole.
    foreach ([74, 66, 58, 50, 42] as $size) {
        $title = cripsum_og_wrap($spec['title'], 'SemiBold', $size, $room, -0.035);
        $longest = max(array_map(static fn(string $w): float => cripsum_og_text_width($w, 'SemiBold', $size, -0.035), explode(' ', $spec['title'])));
        if (count($title) <= ($size >= 66 ? 2 : 3) && $longest <= $room) {
            break;
        }
    }
    $title = cripsum_og_limit($title, 3, 'SemiBold', $size, $room, -0.035);
    $sub = $spec['sub'] === '' ? [] : cripsum_og_limit(cripsum_og_wrap($spec['sub'], 'Regular', 29, $room, -0.01), count($title) > 2 ? 3 : 4, 'Regular', 29, $room, -0.01);

    $titleLine = $size * 1.08;
    $subLine = 29 * 1.34;
    $height = count($title) * $titleLine + ($sub ? 20 + count($sub) * $subLine : 0);
    $y = (CRIPSUM_OG_H - $height) / 2;
    foreach ($title as $text) {
        cripsum_og_text($img, $s, $text, 'SemiBold', $size, $x, $y + $titleLine / 2 + $size * 0.35, $white, -0.035);
        $y += $titleLine;
    }
    $y += 20;
    foreach ($sub as $text) {
        cripsum_og_text($img, $s, $text, 'Regular', 29, $x, $y + $subLine / 2 + 29 * 0.35, $soft, -0.01);
        $y += $subLine;
    }
    if ($spec['meta'] !== '') {
        $meta = cripsum_og_limit([$spec['meta']], 1, 'Regular', 26, $room, 0.0);
        cripsum_og_text($img, $s, $meta[0], 'Regular', 26, $x, 554, $dim);
    }

    $out = imagecreatetruecolor(CRIPSUM_OG_W, CRIPSUM_OG_H);
    imagecopyresampled($out, $img, 0, 0, 0, 0, CRIPSUM_OG_W, CRIPSUM_OG_H, CRIPSUM_OG_W * $s, CRIPSUM_OG_H * $s);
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

    return $jpeg !== '' ? $jpeg : null;
}

// ── Riquadro ─────────────────────────────────────────────────────────────────

/** Disegna il riquadro e torna dove comincia, da sinistra. */
function cripsum_og_draw_tile(GdImage $img, int $s, string $tile): float
{
    $photo = cripsum_og_load($tile);
    if ($photo === null && $tile !== CRIPSUM_OG_CARD_TILE) {
        $tile = CRIPSUM_OG_CARD_TILE;
        $photo = cripsum_og_load($tile);
    }
    if ($photo === null) {
        return CRIPSUM_OG_W - CRIPSUM_OG_SIDE;
    }

    $w = imagesx($photo);
    $h = imagesy($photo);
    // La foto di Cripsum ha il riquadro di og-default, con le sue proporzioni.
    [$tw, $th] = $tile === CRIPSUM_OG_CARD_TILE ? [528, 352] : [480, 400];
    $fit = cripsum_og_transparent($photo);

    if (!$fit) {
        // Non si ingrandisce oltre una volta e mezza: se e' piccola si stringe il riquadro.
        $zoom = max($tw / $w, $th / $h);
        if ($zoom > 1.5) {
            $tw = max(160, (int)round($tw * 1.5 / $zoom));
            $th = max(133, (int)round($th * 1.5 / $zoom));
        }
    }
    $x = CRIPSUM_OG_W - CRIPSUM_OG_SIDE - $tw;
    $y = (int)round((CRIPSUM_OG_H - $th) / 2);

    imagefilledrectangle($img, $x * $s, $y * $s, ($x + $tw) * $s - 1, ($y + $th) * $s - 1, imagecolorallocate($img, 22, 22, 23));
    imagealphablending($img, true);
    if ($fit) {
        // Un'immagine trasparente si vede intera.
        $k = min(($tw - 88) / $w, ($th - 88) / $h, 1.5);
        $dw = (int)round($w * $k);
        $dh = (int)round($h * $k);
        imagecopyresampled($img, $photo, (int)(($x + ($tw - $dw) / 2) * $s), (int)(($y + ($th - $dh) / 2) * $s), 0, 0, $dw * $s, $dh * $s, $w, $h);
    } else {
        $k = max($tw / $w, $th / $h);
        $sw = max(1, min($w, (int)round($tw / $k)));
        $sh = max(1, min($h, (int)round($th / $k)));
        // La foto di Cripsum ha una riga piu' chiara sul bordo alto: resta fuori.
        // Le altre si tagliano piu' in basso che in alto, dove di solito c'e' una testa.
        $top = $tile === CRIPSUM_OG_CARD_TILE ? $h - $sh : (int)(($h - $sh) * 0.25);
        imagecopyresampled($img, $photo, $x * $s, $y * $s, (int)(($w - $sw) / 2), $top, $tw * $s, $th * $s, $sw, $sh);
    }
    imagedestroy($photo);
    cripsum_og_round($img, $x * $s, $y * $s, $tw * $s, $th * $s, 28 * $s);

    return $x;
}

/** Arrotonda gli angoli di un riquadro riempiendoli col fondo. */
function cripsum_og_round(GdImage $img, int $x, int $y, int $w, int $h, int $r): void
{
    $bg = imagecolorallocate($img, 10, 10, 11);
    for ($i = 0; $i < $r; $i++) {
        for ($j = 0; $j < $r; $j++) {
            $dx = $r - $i - 0.5;
            $dy = $r - $j - 0.5;
            if ($dx * $dx + $dy * $dy > $r * $r) {
                imagesetpixel($img, $x + $i, $y + $j, $bg);
                imagesetpixel($img, $x + $w - 1 - $i, $y + $j, $bg);
                imagesetpixel($img, $x + $i, $y + $h - 1 - $j, $bg);
                imagesetpixel($img, $x + $w - 1 - $i, $y + $h - 1 - $j, $bg);
            }
        }
    }
}

/** Un'immagine del sito, letta solo dal disco e solo se e' ragionevole aprirla. */
function cripsum_og_load(string $url): ?GdImage
{
    $file = cripsum_og_local_file($url);
    if ($file === null || (int)@filesize($file) > 10 * 1024 * 1024) {
        return null;
    }
    $size = @getimagesize($file);
    // 12 milioni di punti sono una cinquantina di MB aperti.
    if (!$size || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > 12000000) {
        return null;
    }

    $photo = @imagecreatefromstring((string)@file_get_contents($file));
    if (!$photo instanceof GdImage) {
        return null;
    }
    imagepalettetotruecolor($photo);

    return $photo;
}

/** Vero se gli angoli sono trasparenti: un oggetto ritagliato, non una foto. */
function cripsum_og_transparent(GdImage $photo): bool
{
    $w = imagesx($photo) - 1;
    $h = imagesy($photo) - 1;
    $clear = 0;
    foreach ([[0, 0], [$w, 0], [0, $h], [$w, $h]] as [$x, $y]) {
        $clear += ((imagecolorat($photo, $x, $y) >> 24) & 0x7F) > 100 ? 1 : 0;
    }

    return $clear >= 3;
}

// ── Testo ────────────────────────────────────────────────────────────────────

/** Quanto avanza la penna scrivendo un testo, in pixel. */
function cripsum_og_advance(string $text, string $weight, float $size): float
{
    static $bars = [];
    if ($text === '') {
        return 0.0;
    }
    $font = cripsum_og_font($weight);
    // Misurato grande e riportato in scala: le misure di GD sono intere. La
    // sbarra in fondo fa contare anche lo spazio dopo l'ultima lettera.
    $bars[$weight] ??= imagettfbbox(300, 0, $font, '|')[2];
    $box = imagettfbbox(300, 0, $font, $text . '|');

    return ($box[2] - $bars[$weight]) * $size / 400;
}

function cripsum_og_text_width(string $text, string $weight, float $size, float $spacing = 0.0): float
{
    return cripsum_og_advance($text, $weight, $size) + mb_strlen($text, 'UTF-8') * $spacing * $size;
}

/** Scrive una riga (y e' la linea di base) e torna dove finisce. */
function cripsum_og_text(GdImage $img, int $s, string $text, string $weight, float $size, float $x, float $y, int $color, float $spacing = 0.0): float
{
    $font = cripsum_og_font($weight);
    // GD vuole i punti: tre quarti dei pixel.
    $points = $size * $s * 0.75;
    $done = '';
    foreach (mb_str_split($text, 1, 'UTF-8') as $i => $char) {
        if ($char !== ' ') {
            $at = $x + cripsum_og_advance($done, $weight, $size) + $i * $spacing * $size;
            imagettftext($img, $points, 0, (int)round($at * $s), (int)round($y * $s), $color, $font, $char);
        }
        $done .= $char;
    }

    return $x + cripsum_og_text_width($text, $weight, $size, $spacing);
}

/** Va a capo tra le parole; una parola piu' lunga della riga si spezza. */
function cripsum_og_wrap(string $text, string $weight, float $size, float $room, float $spacing): array
{
    $fits = static fn(string $t): bool => cripsum_og_text_width($t, $weight, $size, $spacing) <= $room;
    $lines = [];
    $line = '';
    foreach (explode(' ', $text) as $word) {
        $try = $line === '' ? $word : $line . ' ' . $word;
        if ($fits($try)) {
            $line = $try;
            continue;
        }
        if ($line !== '') {
            $lines[] = $line;
            $line = '';
        }
        while (!$fits($word) && mb_strlen($word, 'UTF-8') > 1) {
            $n = mb_strlen($word, 'UTF-8') - 1;
            while ($n > 1 && !$fits(mb_substr($word, 0, $n, 'UTF-8'))) {
                $n--;
            }
            $lines[] = mb_substr($word, 0, $n, 'UTF-8');
            $word = mb_substr($word, $n, null, 'UTF-8');
        }
        $line = $word;
    }
    if ($line !== '') {
        $lines[] = $line;
    }

    return $lines ?: [''];
}

/** Al massimo $max righe, ognuna dentro lo spazio: l'ultima finisce coi puntini se ne manca. */
function cripsum_og_limit(array $lines, int $max, string $weight, float $size, float $room, float $spacing): array
{
    $cut = count($lines) > $max;
    $lines = array_slice($lines, 0, $max);
    foreach ($lines as $i => $line) {
        $last = $cut && $i === $max - 1;
        $shown = $last ? rtrim($line, " .,;:…") . '…' : $line;
        while (cripsum_og_text_width($shown, $weight, $size, $spacing) > $room && mb_strlen($line, 'UTF-8') > 1) {
            // Via una parola intera; se e' rimasta una parola sola, una lettera.
            $space = mb_strrpos($line, ' ', 0, 'UTF-8');
            $line = mb_substr($line, 0, $space !== false && $space > 0 ? $space : -1, 'UTF-8');
            $shown = rtrim($line, " .,;:…") . '…';
        }
        $lines[$i] = $shown;
    }

    return $lines;
}
