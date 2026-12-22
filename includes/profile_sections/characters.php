<?php

require_once __DIR__ . '/../gacha/config.php';

/** «POPPY (CESTINO)» diventa ['Poppy', 'Cestino']; un nome gia' scritto bene resta com'e'. */
function profile_character_name(string $name): array
{
    $name = trim($name);
    $calm = static fn(string $s): string => preg_match('/\p{Ll}/u', $s) || mb_strlen($s, 'UTF-8') <= 3 ? $s : mb_convert_case($s, MB_CASE_TITLE, 'UTF-8');
    if (preg_match('/^(.+?)\s*\(([^)]+)\)$/u', $name, $m)) {
        $more = mb_strtolower($m[2], 'UTF-8');
        return [$calm($m[1]), mb_strtoupper(mb_substr($more, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($more, 1, null, 'UTF-8')];
    }
    return [$calm($name), ''];
}

/** I personaggi scelti: carte in griglia, oppure una figura grande e gli altri da toccare. */
function profile_section_characters(array $characters, array $ctx): string
{
    if (!$characters) return '';
    $lang = $ctx['lang'];
    $en = $lang === 'en';
    $rarities = gacha_rarity_defs();
    $select = profile_section_look('characters', $ctx['config']) === 'select';

    $cards = [];
    foreach ($characters as $character) {
        [$name, $more] = profile_character_name((string)$character['nome']);
        $rarity = $rarities[gacha_rarity_key((string)($character['rarità'] ?? ''))] ?? $rarities['comune'];
        $count = max(1, (int)($character['quantità'] ?? 1));
        $image = profile_character_img_url($character);
        $found = !empty($character['data']) ? strtotime((string)$character['data']) : false;
        $under = ($more !== '' ? profile_h($more) . ', ' : '') . '<b>' . profile_h($more !== '' ? mb_strtolower($rarity[$lang], 'UTF-8') : $rarity[$lang]) . '</b>';
        $cards[] = [
            'color' => $rarity['color'],
            'name' => $name,
            'under' => $under,
            'count' => $count,
            'image' => $image,
            'data' => profile_panel_data([
                'type' => 'character', 'name' => $name, 'more' => $more, 'image' => $image, 'icon' => 'fa-solid fa-user-astronaut',
                'rarity' => $rarity[$lang], 'color' => $rarity['color'],
                'info' => array_values(array_filter([
                    [$en ? 'Copies' : 'Copie', (string)$count],
                    $found ? [$en ? 'Found on' : 'Trovato il', profile_section_date($found, $lang)] : null,
                ])),
            ]),
        ];
    }

    if (!$select) {
        $html = '<ul class="pf-chars">';
        foreach ($cards as $card) {
            $html .= '<li style="--rc:' . $card['color'] . '"><button type="button"' . $card['data'] . '>' . profile_section_image($card['image'], 'fa-solid fa-user-astronaut', 'pf-veil')
                . ($card['count'] > 1 ? '<span class="pf-chars__n">×' . $card['count'] . '</span>' : '')
                . '<span class="pf-chars__tx"><span class="pf-n">' . profile_h($card['name']) . '</span><span class="pf-s">' . $card['under'] . '</span></span></button></li>';
        }
        return profile_section_card('characters', $html . '</ul>', $ctx);
    }

    // Tutte le figure sono gia' nella pagina: toccarne una cambia solo quale si vede.
    $stage = $names = $picks = '';
    foreach ($cards as $i => $card) {
        $off = $i === 0 ? '' : ' hidden';
        $stage .= '<button type="button" class="pf-pick__big" style="--rc:' . $card['color'] . '" data-pf-pick-view="' . $i . '"' . $off . $card['data'] . ' aria-label="' . profile_h($card['name']) . '">' . profile_section_image($card['image'], 'fa-solid fa-user-astronaut') . '</button>';
        $names .= '<div style="--rc:' . $card['color'] . '" data-pf-pick-view="' . $i . '"' . $off . '><span class="pf-n">' . profile_h($card['name']) . '</span><span class="pf-s">' . $card['under'] . '</span><span class="pf-s">'
            . ($card['count'] > 1 ? ($en ? 'Owns ' . $card['count'] : 'Ne ha ' . $card['count']) : ($en ? 'Owns one' : 'Ne ha uno')) . '</span></div>';
        $picks .= '<li><button type="button" style="--rc:' . $card['color'] . '" data-pf-pick="' . $i . '" aria-pressed="' . ($i === 0 ? 'true' : 'false') . '" aria-label="' . profile_h($card['name']) . '">' . profile_section_image($card['image'], 'fa-solid fa-user-astronaut') . '</button></li>';
    }
    return profile_section_card('characters', '<div class="pf-pick" data-pf-picker><div class="pf-pick__stage">' . $stage . '</div><div class="pf-pick__side"><div class="pf-pick__names" aria-live="polite">' . $names . '</div><ul>' . $picks . '</ul></div></div>', $ctx);
}

/** «14 marzo 2026». */
function profile_section_date(int $time, string $lang, bool $year = true): string
{
    static $months = ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];
    $date = (new DateTimeImmutable('@' . $time))->setTimezone(new DateTimeZone('Europe/Rome'));
    if ($lang === 'en') return $date->format($year ? 'j F Y' : 'j F');
    return $date->format('j') . ' ' . $months[(int)$date->format('n') - 1] . ($year ? ' ' . $date->format('Y') : '');
}
