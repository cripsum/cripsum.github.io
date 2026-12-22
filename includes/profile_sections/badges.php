<?php

/** L'immagine di un badge: quelle del sito stanno in /img. */
function profile_badge_image(array $badge): string
{
    $image = trim((string)($badge['img_url'] ?? ''));
    if ($image === '') return '';
    return preg_match('#^(?:https?://|/)#i', $image) ? $image : '/img/' . $image;
}

/** I badge: medaglie in fila, oppure elenco con la descrizione. */
function profile_section_badges(array $badges, array $ctx): string
{
    if (!$badges) return '';
    $lang = $ctx['lang'];
    $en = $lang === 'en';
    $kinds = [
        'staff' => 'Staff', 'verified' => $en ? 'Verified' : 'Verificato', 'developer' => $en ? 'Developer' : 'Sviluppatore', 'artist' => $en ? 'Artist' : 'Artista',
        'rare' => $en ? 'Rare' : 'Raro', 'custom' => $en ? 'Special' : 'Speciale', 'duelli' => $en ? 'Duel season' : 'Stagione dei duelli',
    ];
    $pick = static fn(array $badge, string $it, string $other): string => trim((string)($en ? ($badge[$other] ?: $badge[$it]) : ($badge[$it] ?: $badge[$other])));

    $html = '<ul class="pf-badges">';
    foreach ($badges as $badge) {
        $own = ($badge['badge_source'] ?? '') === 'custom';
        $name = $pick($badge, 'nome', 'nome_en');
        $text = $pick($badge, 'descrizione', 'descrizione_en');
        $image = profile_badge_image($badge);
        $icon = $own && preg_match('/^[a-z0-9 -]+$/', (string)($badge['icon'] ?? '')) && trim((string)$badge['icon']) !== '' ? (string)$badge['icon'] : 'fa-solid fa-medal';
        $color = profile_style_hex($badge['color'] ?? null);
        $points = (int)($badge['punti'] ?? 0);

        // I badge dati a mano tengono colore, luce e animazione scelti nel pannello admin.
        $class = 'pf-medal';
        if ($own && in_array($badge['animation'] ?? '', ['pulse', 'float', 'shine', 'glitch'], true)) $class .= ' is-' . $badge['animation'];
        if ($own && !empty($badge['glow'])) $class .= ' has-glow';

        $data = profile_panel_data([
            'type' => 'badge', 'name' => $name, 'review' => $text, 'image' => $image, 'icon' => $icon, 'color' => $color ?? '',
            'info' => $own ? [[$en ? 'Type' : 'Tipo', $kinds[$badge['badge_type'] ?? 'custom'] ?? $kinds['custom']]] : ($points > 0 ? [[$en ? 'Points' : 'Punti', (string)$points]] : []),
        ]);
        $html .= '<li' . ($color !== null ? ' style="--bc:' . $color . '"' : '') . '><button type="button"' . $data . '>'
            . '<span class="' . $class . '"><span class="pf-medal__in">' . ($image !== '' ? '<img src="' . profile_h($image) . '" alt="" loading="lazy" onerror="this.remove()">' : '') . '<i class="' . profile_h($icon) . '" aria-hidden="true"></i></span></span>'
            . '<span class="pf-badges__tx"><span class="pf-n">' . profile_h($name) . '</span>' . ($text !== '' ? '<span class="pf-s">' . profile_h($text) . '</span>' : '') . '</span></button></li>';
    }
    return profile_section_card('badges', $html . '</ul>', $ctx);
}
