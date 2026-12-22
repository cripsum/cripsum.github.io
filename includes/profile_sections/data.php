<?php

/** Statistiche, embed e blocchi liberi. */

/** Il primo rank dei duelli scelto va in grande a sinistra; gli altri numeri accanto. */
function profile_section_stats(array $stats, array $ctx): string
{
    if (!$stats) return '';
    $hero = null;
    foreach ($stats as $i => $stat) {
        if (in_array($stat['key'], ['duel_rank', 'duel_rank_best'], true) && !empty($stat['image'])) {
            $hero = $stat;
            unset($stats[$i]);
            break;
        }
    }

    $html = '';
    if ($hero) {
        $html .= '<div class="pf-stats__rank"><img src="' . profile_h($hero['image']) . '" alt="" loading="lazy"><span><span class="pf-n">' . profile_h($hero['value']) . '</span>'
            . '<span class="pf-s">' . profile_h($hero['label']) . '</span>' . ($hero['note'] !== '' ? '<span class="pf-s">' . profile_h($hero['note']) . '</span>' : '') . '</span></div>';
    }
    if ($stats) {
        $html .= '<dl class="pf-stats__list" data-count="' . count($stats) . '">';
        foreach ($stats as $stat) {
            $html .= '<div data-stat="' . profile_h($stat['key']) . '"' . ($stat['format'] === 'text' ? ' class="is-text"' : '') . '><dt>' . profile_h($stat['label'] . ($stat['note'] !== '' ? ', ' . $stat['note'] : '')) . '</dt><dd>' . profile_h($stat['value']) . ($stat['unit'] !== '' ? '<small>' . profile_h($stat['unit']) . '</small>' : '') . '</dd></div>';
        }
        $html .= '</dl>';
    }
    return profile_section_card('stats', '<div class="pf-stats' . ($hero ? ' has-rank' : '') . '">' . $html . '</div>', $ctx);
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
