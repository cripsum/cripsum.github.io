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

/** Varianti di colore: [' data-tint', '--tint:…'] per un pezzo con la tinta (h), ['', ''] senza. */
function cosm_tint_bits(?array $piece): array
{
    $css = cosm_tint_css($piece['h'] ?? null);
    return $css === '' ? ['', ''] : [' data-tint', '--tint:' . $css];
}

/** Le dichiarazioni di stile non vuote, unite. */
function cosm_style_join(string ...$parts): string
{
    return implode(';', array_filter($parts, static fn(string $p): bool => $p !== ''));
}

/** Il pezzo di render da una riga di cosmetic_items. */
function cosm_piece_from_item(array $item): array
{
    $piece = ['t' => (string)$item['template'], 'r' => (string)$item['rarity']];
    if (!empty($item['palette'])) {
        $piece['p'] = (string)$item['palette'];
    }
    if ((string)$item['template'] !== COSM_DESIGN_TEMPLATE && ($tint = cosm_tint_clean($item['tint'] ?? null)) !== null) {
        $piece['h'] = $tint;
    }
    if ((string)$item['template'] === COSM_DESIGN_TEMPLATE && ($d = cosm_design_clean((string)($item['slot'] ?? ''), $item['params'] ?? null)) !== null) {
        $piece['d'] = $d;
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
    if ($piece['t'] === COSM_DESIGN_TEMPLATE) {
        if (empty($piece['d'])) {
            return '';
        }
        [$attrs, $style, $inner] = cosm_design_frame_parts($piece['d'], $lod);
        return '<span class="cosm-f" data-cf="su_misura" data-lod="' . cosm_token($lod) . '"' . $attrs . cosm_rarity_attr($piece['r'] ?? null)
            . ' style="' . cosm_h($style) . '" aria-hidden="true">' . $inner . '</span>';
    }
    [$tintAttr, $tintStyle] = cosm_tint_bits($piece);
    return '<span class="cosm-f" data-cf="' . cosm_token($piece['t']) . '" data-lod="' . cosm_token($lod) . '"'
        . cosm_rarity_attr($piece['r'] ?? null) . $tintAttr . ' style="' . cosm_h(cosm_style_join(cosm_palette_vars($piece['p'] ?? ''), $tintStyle)) . '" aria-hidden="true">'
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
/** Il testo di un nome, con le emoji in .name-emoji: come profile_name_html() e nameText() di cosmetics.js. */
function cosm_name_text(string $text): string
{
    if (!preg_match('/[\x{1F000}-\x{1FAFF}\x{FE0F}]/u', $text) || !preg_match_all('/\X/u', $text, $m)) {
        return cosm_h($text);
    }

    return implode('', array_map(static fn(string $c): string => preg_match('/[\x{1F000}-\x{1FAFF}\x{FE0F}]/u', $c)
        ? '<span class="name-emoji">' . cosm_h($c) . '</span>' : cosm_h($c), $m[0]));
}

function cosm_html_name(string $text, ?array $piece, bool $lite = false, string $extraClass = ''): string
{
    $class = trim('cosm-n ' . $extraClass);
    if (empty($piece['t'])) {
        return '<span class="' . cosm_h($class) . '">' . cosm_name_text($text) . '</span>';
    }
    if ($piece['t'] === COSM_DESIGN_TEMPLATE) {
        if (empty($piece['d'])) {
            return '<span class="' . cosm_h($class) . '">' . cosm_name_text($text) . '</span>';
        }
        [$attrs, $style] = cosm_design_name_parts($piece['d'], $lite);
        return '<span class="' . cosm_h($class) . '" data-cn="su_misura" data-text="' . cosm_h($text) . '"' . $attrs . ($lite ? ' data-lite' : '')
            . ' style="' . cosm_h($style) . '">' . cosm_name_text($text) . '</span>';
    }
    $html = '<span class="' . cosm_h($class) . '" data-cn="' . cosm_token($piece['t']) . '" data-text="' . cosm_h($text) . '"'
        . ($lite ? ' data-lite' : '') . ' style="' . cosm_h(cosm_palette_vars($piece['p'] ?? '')) . '">' . cosm_name_text($text) . '</span>';
    // La tinta su un contenitore: molti stili del nome hanno gia' il loro filter (i bagliori).
    [, $tintStyle] = cosm_tint_bits($piece);
    return $tintStyle === '' ? $html : '<span class="cosm-tint" style="' . cosm_h($tintStyle) . '">' . $html . '</span>';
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
    if ($tpl === COSM_DESIGN_TEMPLATE && !empty($title['d'])) {
        [$attrs, $style, $icon] = cosm_design_title_parts($title['d']);
        return '<span class="cosm-t' . ($small ? ' is-sm' : '') . '" data-ct="su_misura"' . $attrs . cosm_rarity_attr($title['r'] ?? null)
            . ' style="' . cosm_h($style) . '">' . $icon . cosm_h($text) . '</span>';
    }
    [$tintAttr, $tintStyle] = cosm_tint_bits($title);
    return '<span class="cosm-t' . ($small ? ' is-sm' : '') . '"' . ($tpl !== 'semplice' ? ' data-ct="' . $tpl . '"' : '')
        . cosm_rarity_attr($title['r'] ?? null) . $tintAttr . ($tintStyle !== '' ? ' style="' . cosm_h($tintStyle) . '"' : '') . '>' . cosm_h($text) . '</span>';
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
    if ($piece['t'] === COSM_DESIGN_TEMPLATE) {
        if (empty($piece['d'])) {
            return '';
        }
        [$attrs, $style] = cosm_design_flair_parts($piece['d']);
        return ' data-cfl="su_misura"' . $attrs . ' style="' . cosm_h($style) . '"';
    }
    [$tintAttr, $tintStyle] = cosm_tint_bits($piece);
    return ' data-cfl="' . cosm_token($piece['t']) . '"' . $tintAttr . ' style="' . cosm_h(cosm_style_join(cosm_palette_vars($piece['p'] ?? ''), $tintStyle)) . '"';
}

/** Attributi del tema della card: ' data-ck="…" style="…"' (la classe cosm-k e il figlio .cosm-k-l li mette chi chiama). */
function cosm_html_card_attrs(?array $piece, bool $base = false): string
{
    if (empty($piece['t'])) {
        return '';
    }
    if ($piece['t'] === COSM_DESIGN_TEMPLATE) {
        if (empty($piece['d'])) {
            return '';
        }
        [$attrs, $style] = cosm_design_card_parts($piece['d']);
        return ' data-ck="su_misura"' . $attrs . ($base ? ' data-ck-base' : '') . ' style="' . cosm_h($style) . '"';
    }
    [$tintAttr, $tintStyle] = cosm_tint_bits($piece);
    return ' data-ck="' . cosm_token($piece['t']) . '"' . ($base ? ' data-ck-base' : '') . $tintAttr . ' style="' . cosm_h(cosm_style_join(cosm_palette_vars($piece['p'] ?? ''), $tintStyle)) . '"';
}

/** Il livello del tema della card (R8: il video della trama su misura, solo dove si muove). */
function cosm_html_card_layer(?array $piece, bool $motion = true): string
{
    $inner = '';
    if (!empty($piece['t']) && $piece['t'] === COSM_DESIGN_TEMPLATE && !empty($piece['d'])) {
        $inner = cosm_design_card_parts($piece['d'], $motion)[2];
    }
    return '<i class="cosm-k-l" aria-hidden="true">' . $inner . '</i>';
}

/**
 * GODO! — una sleeve (il retro delle carte): va dentro un contenitore con le misure della carta
 * (il retro .gc-b al tavolo, .cosm-sl-card nello shop e nell'editor). Gemella in cosmetics.js (sleeve).
 */
function cosm_html_sleeve(?array $piece): string
{
    $d = cosm_sleeve_design($piece);
    if ($d === null) {
        return '';
    }
    $tpl = cosm_token((string)$piece['t']);
    [$attrs, $style, $inner] = cosm_design_sleeve_parts($d);
    [$ta, $ts] = $tpl !== COSM_DESIGN_TEMPLATE ? cosm_tint_bits($piece) : ['', ''];
    return '<span class="cosm-sl" data-sl="' . $tpl . '"' . cosm_rarity_attr($piece['r'] ?? null) . $attrs . $ta
        . ' style="' . cosm_h(cosm_style_join($style, $ts)) . '" aria-hidden="true">' . $inner . '</span>';
}
