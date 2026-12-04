<?php

declare(strict_types=1);

/**
 * Shop Godos — il markup dei cosmetici disegnati dal server (profilo,
 * classifiche, laboratorio). Fa esattamente quello che fa
 * assets/cosmetics/cosmetics.js: le due vanno cambiate insieme.
 *
 * Un «pezzo» e' quello del render del guardaroba: ['t' => modello,
 * 'p' => '#aaa,#bbb', 'r' => rarita'] (vedi cosm_render_build()).
 * cosm_piece_from_item() lo ricava da una riga di cosmetic_items.
 */

require_once __DIR__ . '/templates.php';

function cosm_h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Solo lettere, cifre, trattini: per modelli e slug nei data-attributi. */
function cosm_token(?string $value): string
{
    return (string)preg_replace('/[^a-z0-9_-]/i', '', (string)$value);
}

/** "--p1:#aaa;--p2:#bbb" dalla tavolozza (solo colori #rrggbb). */
function cosm_palette_vars($palette): string
{
    $list = is_array($palette) ? $palette : explode(',', (string)$palette);
    $out = [];
    foreach ($list as $color) {
        $color = strtolower(trim((string)$color));
        if (preg_match('/^#[0-9a-f]{6}$/', $color)) {
            $out[] = '--p' . (count($out) + 1) . ':' . $color;
        }
        if (count($out) === 3) {
            break;
        }
    }
    return implode(';', $out);
}

function cosm_lod_for(int $size): string
{
    return $size <= 40 ? 's' : ($size <= 96 ? 'm' : 'l');
}

/** Il pezzo di render da una riga di cosmetic_items. */
function cosm_piece_from_item(array $item): array
{
    $piece = ['t' => (string)$item['template'], 'r' => (string)$item['rarity']];
    if (!empty($item['palette'])) {
        $piece['p'] = (string)$item['palette'];
    }
    if (($item['slot'] ?? '') === 'title') {
        $piece['it'] = (string)$item['name_it'];
        $piece['en'] = trim((string)($item['name_en'] ?? '')) !== '' ? (string)$item['name_en'] : (string)$item['name_it'];
    }
    return $piece;
}

function cosm_rarity_attr(?string $rarity): string
{
    return in_array($rarity, COSM_RARITIES, true) ? ' data-r="' . $rarity . '"' : '';
}

/** La cornice (va dentro un contenitore .cosm-av o .cosm-host). */
function cosm_html_frame(?array $piece, string $lod = 'l'): string
{
    if (empty($piece['t'])) {
        return '';
    }
    return '<span class="cosm-f" data-cf="' . cosm_token($piece['t']) . '" data-lod="' . cosm_token($lod) . '"'
        . cosm_rarity_attr($piece['r'] ?? null) . ' style="' . cosm_h(cosm_palette_vars($piece['p'] ?? '')) . '" aria-hidden="true">'
        . '<i></i><i></i><i></i><i></i></span>';
}

/** Foto rotonda con l'eventuale cornice. */
function cosm_html_avatar(string $url, int $size, ?array $frame, string $alt = '', ?string $lod = null): string
{
    $size = max(12, $size);
    return '<span class="cosm-av" style="--s:' . $size . 'px"><img src="' . cosm_h($url) . '" alt="' . cosm_h($alt) . '" loading="lazy" decoding="async">'
        . cosm_html_frame($frame, $lod ?? cosm_lod_for($size)) . '</span>';
}

/** Il nome con l'eventuale stile. $lite: versione leggera (chat, righe). */
function cosm_html_name(string $text, ?array $piece, bool $lite = false, string $extraClass = ''): string
{
    $class = trim('cosm-n ' . $extraClass);
    if (empty($piece['t'])) {
        return '<span class="' . cosm_h($class) . '">' . cosm_h($text) . '</span>';
    }
    return '<span class="' . cosm_h($class) . '" data-cn="' . cosm_token($piece['t']) . '" data-text="' . cosm_h($text) . '"'
        . ($lite ? ' data-lite' : '') . ' style="' . cosm_h(cosm_palette_vars($piece['p'] ?? '')) . '">' . cosm_h($text) . '</span>';
}

/** Il titolo (pill) nella lingua giusta. */
function cosm_html_title(?array $title, string $lang = 'it', bool $small = false): string
{
    if (empty($title)) {
        return '';
    }
    $text = $lang === 'en' ? ($title['en'] ?? $title['it'] ?? '') : ($title['it'] ?? $title['en'] ?? '');
    if (trim((string)$text) === '') {
        return '';
    }
    $tpl = cosm_token($title['t'] ?? 'semplice') ?: 'semplice';
    return '<span class="cosm-t' . ($small ? ' is-sm' : '') . '"' . ($tpl !== 'semplice' ? ' data-ct="' . $tpl . '"' : '')
        . cosm_rarity_attr($title['r'] ?? null) . '>' . cosm_h($text) . '</span>';
}

/** I badge accanto al nome (render 'b'). */
function cosm_html_badges(?array $badges, string $lang = 'it'): string
{
    if (empty($badges)) {
        return '';
    }
    $out = '';
    foreach ($badges as $b) {
        $label = cosm_h($lang === 'en' ? ($b['en'] ?? $b['it'] ?? '') : ($b['it'] ?? $b['en'] ?? ''));
        $color = !empty($b['c']) && preg_match('/^#[0-9a-f]{6}$/i', (string)$b['c']) ? ' style="--bc:' . strtolower((string)$b['c']) . '"' : '';
        if (!empty($b['img'])) {
            $out .= '<span class="cosm-b" title="' . $label . '"' . $color . '><img src="' . cosm_h($b['img']) . '" alt="' . $label . '" loading="lazy"></span>';
        } else {
            $icon = preg_replace('/[^a-z0-9 -]/i', '', (string)($b['ic'] ?? 'fa-solid fa-certificate'));
            $out .= '<span class="cosm-b is-icon" title="' . $label . '"' . $color . '><i class="' . cosm_h($icon) . '" aria-hidden="true"></i></span>';
        }
    }
    return '<span class="cosm-bs">' . $out . '</span>';
}

/** L'emblema del Set (Risonanza). */
function cosm_html_emblem(?string $setSlug): string
{
    $slug = cosm_token($setSlug);
    return $slug === '' ? '' : '<span class="cosm-emb" style="background-image:url(/img/shopgodos/set-' . $slug . '.svg)" aria-hidden="true"></span>';
}

/** Attributi di un messaggio con effetto chat: ' data-cfl="…" style="…"'. */
function cosm_html_flair_attrs(?array $piece): string
{
    if (empty($piece['t'])) {
        return '';
    }
    return ' data-cfl="' . cosm_token($piece['t']) . '" style="' . cosm_h(cosm_palette_vars($piece['p'] ?? '')) . '"';
}

/** Attributi del tema della card: ' data-ck="…" style="…"' (la classe cosm-k e il figlio .cosm-k-l li mette chi chiama). */
function cosm_html_card_attrs(?array $piece, bool $base = false): string
{
    if (empty($piece['t'])) {
        return '';
    }
    return ' data-ck="' . cosm_token($piece['t']) . '"' . ($base ? ' data-ck-base' : '') . ' style="' . cosm_h(cosm_palette_vars($piece['p'] ?? '')) . '"';
}
