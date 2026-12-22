<?php

/** Progetti e contenuti. */

function profile_section_projects(array $projects, array $ctx): string
{
    if (!$projects) return '';
    $en = $ctx['lang'] === 'en';
    // «Attivo» e' la regola e non si scrive; gli altri stati dicono qualcosa.
    $states = ['paused' => $en ? 'On hold' : 'In pausa', 'finished' => $en ? 'Finished' : 'Finito', 'idea' => $en ? 'Just an idea' : 'Solo un\'idea'];
    $html = '<ul class="pf-projects" data-section-items>';
    foreach ($projects as $project) {
        $url = trim((string)($project['url'] ?? ''));
        $url2 = trim((string)($project['url2'] ?? ''));
        $image = trim((string)($project['image_url'] ?? ''));
        $icon = trim((string)($project['icon'] ?? '')) ?: 'fa-solid fa-layer-group';
        $foot = array_filter([$states[$project['status'] ?? ''] ?? '', trim((string)($project['tech_stack'] ?? ''))]);
        $title = profile_h($project['title']) . profile_section_tag($project, $ctx);

        // Il link del titolo copre tutta la scheda; il secondo gli sta sopra.
        $html .= '<li class="pf-project' . ($image === '' ? ' has-no-image' : '') . '">'
            . ($image !== ''
                ? profile_section_image($image, 'fa-solid fa-layer-group', ($project['image_fit'] ?? '') === 'contain' ? 'is-whole' : '', profile_item_focus_css($project['image_focus'] ?? null))
                : '<span class="pf-im"><span class="pf-im__no">' . profile_render_icon($icon, 'fa-solid fa-layer-group') . '</span></span>')
            . '<span class="pf-project__tx"><span class="pf-n">' . ($url !== '' ? '<a class="pf-all" href="' . profile_h($url) . '" target="_blank" rel="noopener noreferrer">' . $title . '</a>' : $title) . '</span>'
            . (!empty($project['description']) ? '<span class="pf-s">' . profile_h($project['description']) . '</span>' : '')
            . ($foot ? '<span class="pf-s pf-project__tech">' . profile_h(implode(' — ', $foot)) . '</span>' : '')
            . ($url2 !== '' ? '<a class="pf-project__more" href="' . profile_h($url2) . '" target="_blank" rel="noopener noreferrer">' . profile_h(trim((string)($project['url2_label'] ?? '')) ?: profile_site_brand($url2)[0] ?? profile_site_host($url2)) . '</a>' : '')
            . '</span>' . ($url !== '' ? '<i class="pf-go fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>' : '') . '</li>';
    }
    return profile_section_card('projects', $html . '</ul>', $ctx);
}

function profile_section_contents(array $contents, array $ctx): string
{
    if (!$contents) return '';
    $kinds = ['edit' => 'fa-solid fa-scissors', 'video' => 'fa-solid fa-play', 'game' => 'fa-solid fa-gamepad', 'post' => 'fa-solid fa-image', 'other' => 'fa-solid fa-star'];
    $html = '<ul class="pf-contents" data-section-items>';
    foreach ($contents as $content) {
        $url = trim((string)($content['url'] ?? ''));
        $image = trim((string)($content['thumbnail_url'] ?? ''));
        $icon = trim((string)($content['icon'] ?? '')) ?: (profile_site_brand($url)[2] ?? $kinds[$content['content_type'] ?? 'other'] ?? $kinds['other']);
        // I video di YouTube si guardano qui, con il permesso dei cookie di sempre.
        $video = profile_site_brand($url)[0] ?? '' ? (string)profile_get_youtube_embed_url($url) : '';
        $inner = '<span class="pf-content__im">' . profile_section_image($image, preg_match('/^[a-z0-9 _-]+$/i', $icon) ? $icon : $kinds['other'], '', profile_item_focus_css($content['image_focus'] ?? null))
            . '<span class="pf-content__ic">' . profile_render_icon($icon, $kinds['other']) . '</span></span>'
            . '<span class="pf-content__tx"><span class="pf-n">' . profile_h($content['title']) . profile_section_tag($content, $ctx) . '</span>'
            . (!empty($content['description']) ? '<span class="pf-s">' . profile_h($content['description']) . '</span>' : '') . '</span>';
        $html .= '<li class="pf-content">' . ($url !== ''
            ? '<a href="' . profile_h($url) . '" target="_blank" rel="noopener noreferrer"' . ($video !== '' ? ' data-pf-video="' . profile_h($video) . '"' . (preg_match('#/shorts/#i', $url) ? ' data-pf-tall' : '') : '') . '>' . $inner . '</a>'
            : '<div>' . $inner . '</div>') . '</li>';
    }
    return profile_section_card('contents', $html . '</ul>', $ctx);
}
