<?php

/** Statistiche, embed e blocchi liberi. */

/**
 * Le statistiche scelte, ognuna con la sua icona. Quella con la stellina
 * nell'editor (`hero`, altrimenti la prima) porta `is-hero`: si vede in grande
 * solo con l'aspetto «Una in grande», gli altri aspetti sono tutti nel CSS.
 */
function profile_section_stats(array $stats, array $ctx): string
{
    if (!$stats) return '';
    $chosen = (string)($ctx['config']['stats']['hero'] ?? '');
    $hero = in_array($chosen, array_column($stats, 'key'), true) ? $chosen : $stats[array_key_first($stats)]['key'];
    $count = count($stats);

    $html = '<ul class="pf-stats" data-count="' . $count . '" style="--rest: ' . max(1, $count - 1) . '; --half: ' . max(1, (int)ceil(($count - 1) / 2)) . '">';
    foreach ($stats as $stat) {
        $class = 'pf-stat' . ($stat['key'] === $hero ? ' is-hero' : '') . ($stat['format'] === 'text' ? ' is-text' : '') . (!empty($stat['image']) ? ' has-image' : '');
        $html .= '<li class="' . $class . '" data-stat="' . profile_h($stat['key']) . '"><span class="pf-stat__i" aria-hidden="true">'
            . (!empty($stat['image']) ? '<img src="' . profile_h($stat['image']) . '" alt="" loading="lazy">' : '<i class="' . profile_h($stat['icon']) . '"></i>') . '</span>'
            . '<span class="pf-stat__v">' . profile_h($stat['value']) . ($stat['unit'] !== '' ? '<small>' . profile_h($stat['unit']) . '</small>' : '') . '</span>'
            . '<span class="pf-stat__l">' . profile_h($stat['label'] . ($stat['note'] !== '' ? ', ' . $stat['note'] : '')) . '</span></li>';
    }
    return profile_section_card('stats', $html . '</ul>', $ctx);
}

/** Il lettore e basta: il titolo, se c'e', e' una riga sopra. */
function profile_section_embeds(array $embeds, array $ctx): string
{
    if (!$embeds) return '';
    $names = ['spotify' => 'Spotify', 'youtube' => 'YouTube', 'custom' => $ctx['lang'] === 'en' ? 'External content' : 'Contenuto esterno'];
    $html = '<ul class="pf-embeds" data-section-items>';
    foreach ($embeds as $embed) {
        $type = isset($names[$embed['type']]) ? $embed['type'] : 'custom';
        $size = (string)($embed['size'] ?? '');
        $height = match ($type) {
            'spotify' => $size === 'compact' ? 152 : 352,
            'youtube' => null,
            default => ctype_digit($size) ? (int)$size : 315,
        };
        $title = trim((string)($embed['title'] ?? ''));
        $html .= '<li class="pf-embed pf-embed--' . $type . ($type === 'youtube' && $size === 'short' ? ' is-tall' : '') . '">' . ($title !== '' ? '<h3>' . profile_h($title) . '</h3>' : '')
            . '<div class="pf-embed__box" data-pf-embed>' . cripsum_consent_iframe([
                'title' => $title !== '' ? $title : $names[$type],
                'src' => $embed['url'],
                'height' => $height,
                'allowfullscreen' => true,
                'allow' => 'autoplay; clipboard-write; encrypted-media; fullscreen; picture-in-picture',
                'loading' => 'lazy',
                // Un sito qualsiasi non puo' portare via chi guarda il profilo.
                'sandbox' => $type === 'custom' ? 'allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-forms allow-presentation' : null,
            ], $type, $ctx['lang']) . '</div></li>';
    }
    return profile_section_card('embeds', $html . '</ul>', $ctx);
}

/** I blocchi liberi. Un blocco che non si puo' mostrare tiene il posto, per le schermate. */
function profile_section_blocks(array $blocks, array $ctx): string
{
    $html = '';
    $some = false;
    foreach ($blocks as $block) {
        $one = profile_block_html(profile_block_allowed($block['design'], $ctx['premium']), $ctx['block']);
        $some = $some || $one !== '';
        $html .= $one !== '' ? $one : '<article hidden></article>';
    }
    return $some ? profile_section_card('blocks', '<div class="pf-blocks" data-section-items>' . $html . '</div>', $ctx) : '';
}
