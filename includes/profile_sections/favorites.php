<?php

/** Giochi, anime/serie/film, canzoni e libri. Il voto e le info stanno nel pannello. */

/** I nomi degli stati, diversi per quello che si gioca, si guarda o si legge. */
function profile_favorite_states(string $kind, string $lang): array
{
    $en = $lang === 'en';
    [$now, $done, $full, $want] = match ($kind) {
        'watch' => $en ? ['Watching', 'Watched', 'Rewatched', 'Want to watch'] : ['Lo sto guardando', 'Visto', 'Rivisto', 'Da vedere'],
        'read' => $en ? ['Reading', 'Read', 'Reread', 'Want to read'] : ['Lo sto leggendo', 'Letto', 'Riletto', 'Da leggere'],
        default => $en ? ['Playing', 'Finished', '100% completed', 'Want to play'] : ['Ci sto giocando', 'Finito', 'Completato al 100%', 'Da giocare'],
    };
    return ['now' => $now, 'done' => $done, 'full' => $full, 'paused' => $en ? 'On hold' : 'In pausa', 'dropped' => $en ? 'Dropped' : 'Abbandonato', 'want' => $want];
}

/** I nomi delle info che la ricerca riempie; quelli scritti a mano restano come sono. */
function profile_favorite_info_labels(string $lang): array
{
    $en = $lang === 'en';
    return [
        'year' => $en ? 'Year' : 'Anno', 'format' => $en ? 'Format' : 'Formato', 'episodes' => $en ? 'Episodes' : 'Episodi', 'length' => $en ? 'Length' : 'Durata',
        'studio' => 'Studio', 'developer' => $en ? 'Developer' : 'Sviluppatore', 'publisher' => $en ? 'Publisher' : 'Editore', 'genres' => $en ? 'Genres' : 'Generi',
        'platforms' => $en ? 'Platforms' : 'Piattaforme', 'author' => $en ? 'Author' : 'Autore', 'chapters' => $en ? 'Chapters' : 'Capitoli', 'pages' => $en ? 'Pages' : 'Pagine', 'director' => $en ? 'Director' : 'Regia',
    ];
}

/** «8» o «7,5». */
function profile_favorite_rating($rating, string $lang): string
{
    if ($rating === null || $rating === '' || (float)$rating <= 0) return '';
    return str_replace('.', $lang === 'en' ? '.' : ',', rtrim(rtrim(number_format((float)$rating, 1, '.', ''), '0'), '.'));
}

function profile_section_favorites(string $kind, array $items, array $ctx): string
{
    $key = array_search($kind, PROFILE_FAVORITE_KINDS, true);
    if (!$items || $key === false) return '';
    if ($kind === 'music') return profile_section_songs($items, $ctx);

    $lang = $ctx['lang'];
    $icon = profile_section_defaults($lang)[$key][0];
    $states = profile_favorite_states($kind, $lang);
    $labels = profile_favorite_info_labels($lang);
    $html = '<ul class="pf-favs" data-section-items>';
    foreach ($items as $item) {
        $url = trim((string)($item['url'] ?? ''));
        $image = trim((string)($item['image_url'] ?? ''));
        $wide = trim((string)($item['image_wide'] ?? ''));
        $rating = profile_favorite_rating($item['rating'] ?? null, $lang);
        $review = trim((string)($item['review'] ?? ''));
        $brand = profile_site_brand($url);
        $data = profile_panel_data([
            'type' => 'fav',
            'name' => $item['title'],
            'sub' => $kind === 'read' ? (string)($item['subtitle'] ?? '') : '',
            'image' => $image,
            'wide' => $wide,
            'icon' => $icon,
            'state' => $states[$item['state'] ?? ''] ?? '',
            'rating' => $rating,
            'review' => $review,
            'info' => array_map(static fn(array $row): array => [$labels[$row[0]] ?? $row[0], $row[1]], profile_favorite_info_clean($item['info'] ?? null)),
            'url' => $url,
            'open' => $url !== '' ? ($lang === 'en' ? 'Open on ' : 'Apri su ') . ($brand[0] ?? profile_site_host($url)) : '',
            'openIcon' => $brand[2] ?? '',
        ]);
        // Un link vero, cosi' si apre anche in un'altra scheda; al tocco sale il pannello.
        $tag = $url !== '' ? 'a href="' . profile_h($url) . '" target="_blank" rel="noopener noreferrer"' : 'button type="button"';
        $html .= '<li class="pf-fav"><' . $tag . $data . '>'
            . '<span class="pf-fav__wide">' . profile_section_image($wide !== '' ? $wide : $image, $icon) . '</span>'
            . profile_section_image($image, $icon, 'pf-fav__im')
            . '<span class="pf-fav__tx"><span class="pf-n">' . profile_h($item['title']) . '</span>'
            . ($review !== '' ? '<span class="pf-s pf-fav__rev">' . profile_h(mb_strimwidth(preg_replace('/\s+/u', ' ', $review) ?? '', 0, 220, '…', 'UTF-8')) . '</span>' : '') . '</span>'
            . ($rating !== '' ? '<span class="pf-fav__vote">' . $rating . '</span>' : '')
            . '</' . ($url !== '' ? 'a' : 'button') . '></li>';
    }
    return profile_section_card($key, $html . '</ul>', $ctx, 'pf-sec--favs');
}

function profile_section_songs(array $items, array $ctx): string
{
    $html = '<ul class="pf-songs" data-section-items>';
    foreach ($items as $item) {
        $url = trim((string)($item['url'] ?? ''));
        $image = trim((string)($item['image_url'] ?? ''));
        // Il simbolo dice dove porta il link. Quello di Apple no: la ricerca da' quasi solo link suoi.
        $icon = $url !== '' ? profile_site_brand($url)[2] ?? 'fa-solid fa-arrow-up-right-from-square' : '';
        if ($icon === 'fa-brands fa-apple') $icon = '';
        $title = '<span class="pf-n">' . profile_h($item['title']) . '</span>';
        $artist = trim((string)($item['subtitle'] ?? ''));
        $html .= '<li class="pf-song">'
            . '<span class="pf-song__art">' . profile_section_image($image, 'fa-solid fa-music') . '<span class="pf-song__disc" aria-hidden="true">' . ($image !== '' ? '<img src="' . profile_h($image) . '" alt="" loading="lazy">' : '') . '</span></span>'
            . '<span class="pf-song__tx">' . ($url !== '' ? '<a href="' . profile_h($url) . '" target="_blank" rel="noopener noreferrer">' . $title . '</a>' : $title)
            . ($artist !== '' ? '<span class="pf-s">' . profile_h($artist) . '</span>' : '') . '</span>'
            . ($icon !== '' ? '<i class="pf-go ' . profile_h($icon) . '" aria-hidden="true"></i>' : '')
            . '</li>';
    }
    return profile_section_card('fav_music', $html . '</ul>', $ctx);
}
