<?php

/** I link grandi: righe, tessere (colori del sito o del profilo) o copertine. */
function profile_section_links(array $links, array $ctx): string
{
    if (!$links) return '';
    $html = '<ul class="pf-links" data-section-items>';
    foreach ($links as $link) {
        $brand = profile_site_brand($link['url']);
        $host = profile_site_host($link['url']);
        $icon = trim((string)($link['icon'] ?? ''));
        // L'icona generica lascia il posto a quella del sito, se si conosce.
        if ($icon === '' || $icon === 'fa-solid fa-link') $icon = $brand[2] ?? 'fa-solid fa-link';
        $under = trim((string)($link['description'] ?? '')) ?: $host;
        $image = trim((string)($link['image_url'] ?? ''));

        $html .= '<li class="pf-link' . ($image === '' ? ' has-no-image' : '') . '"' . ($brand ? ' style="--b:' . $brand[1] . ';--on-b:#fff"' : '') . '>'
            . '<a href="' . profile_h($link['url']) . '" target="_blank" rel="noopener noreferrer">'
            . ($image !== '' ? '<span class="pf-link__img"><img src="' . profile_h($image) . '" alt="" loading="lazy" decoding="async" style="' . profile_h(profile_item_focus_css($link['image_focus'] ?? null)) . '" onerror="this.closest(\'li\').classList.add(\'has-no-image\')"></span>' : '')
            . '<span class="pf-link__ic">' . profile_render_icon($icon, 'fa-solid fa-link') . '</span>'
            . '<span class="pf-link__tx"><span class="pf-n">' . profile_h($link['title']) . profile_section_tag($link, $ctx) . '</span><span class="pf-s">' . profile_h($under) . '</span></span>'
            . '<i class="pf-go fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a></li>';
    }
    return profile_section_card('links', $html . '</ul>', $ctx);
}
