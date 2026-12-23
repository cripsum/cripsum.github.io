<?php

/**
 * L'aspetto di una sezione nell'editor: un riquadro per scelta, con il disegno
 * di come si dispongono gli elementi. Le scelte stanno in catalog.php
 * (section_looks), l'effetto in assets/profile-sections/sections.css.
 */

/** Il disegno di un aspetto. `a` = nel colore dell'editor, `s` = scritte. */
function pe_look_art(string $section, string $look): string
{
    $r = static fn(float $x, float $y, float $w, float $h, string $class = '', float $rx = 2): string
        => '<rect' . ($class !== '' ? ' class="' . $class . '"' : '') . " x=\"$x\" y=\"$y\" width=\"$w\" height=\"$h\" rx=\"$rx\"/>";
    $c = static fn(float $x, float $y, float $radius, string $class = ''): string
        => '<circle' . ($class !== '' ? ' class="' . $class . '"' : '') . " cx=\"$x\" cy=\"$y\" r=\"$radius\"/>";
    $hex = static fn(float $x, float $y, string $class = ''): string
        => '<path' . ($class !== '' ? ' class="' . $class . '"' : '') . ' d="M' . $x . ' ' . ($y - 8) . 'l7 4v8l-7 4-7-4v-8z"/>';
    // Tre righe: a sinistra un riquadro, poi nome e sotto.
    $rows = static fn(float $w, float $h, string $end = ''): string => implode('', array_map(
        static fn(int $i): string => $r(4, 4 + $i * 13, $w, $h, $i ? '' : 'a') . $r(8 + $w, 5.5 + $i * 13, 24, 2.6, 's', 1) . $r(8 + $w, 10 + $i * 13, 15, 2, 's', 1) . ($end !== '' ? $r(54, 6 + $i * 13, 6, 5, 'a', 1) : ''),
        [0, 1, 2]
    ));
    $favs = [
        'covers' => $r(4, 6, 12, 18, 'a') . $r(18.7, 6, 12, 18) . $r(33.3, 6, 12, 18) . $r(48, 6, 12, 18) . $r(4, 27, 9, 2, 's', 1) . $r(18.7, 27, 9, 2, 's', 1) . $r(33.3, 27, 9, 2, 's', 1) . $r(48, 27, 9, 2, 's', 1),
        'feature' => $r(4, 4, 56, 19, 'a') . $r(4, 26, 12, 14) . $r(18.7, 26, 12, 14) . $r(33.3, 26, 12, 14) . $r(48, 26, 12, 14),
        'list' => $rows(7, 10, 'vote'),
    ];
    $art = [
        'links' => [
            'rows' => $rows(9, 9),
            'tiles' => $r(4, 4, 27, 17, 'a') . $r(33, 4, 27, 17) . $r(4, 23, 27, 17) . $r(33, 23, 27, 17),
            'mono' => $r(4, 4, 27, 17, 'l') . $r(33, 4, 27, 17, 'l') . $r(4, 23, 27, 17, 'l') . $r(33, 23, 27, 17, 'l') . $c(25, 12, 3, 'a') . $c(54, 12, 3, 'a') . $c(25, 31, 3, 'a') . $c(54, 31, 3, 'a'),
            'covers' => $r(4, 4, 56, 19, 'a') . $r(4, 25, 27, 15) . $r(33, 25, 27, 15),
        ],
        'stats' => [
            'tiles' => implode('', array_map(static fn(int $i): string => $r(4 + ($i % 2) * 29, 7 + intdiv($i, 2) * 17, 11, 11, $i ? '' : 'a', 3) . $r(18 + ($i % 2) * 29, 9 + intdiv($i, 2) * 17, 12, 3, 's', 1) . $r(18 + ($i % 2) * 29, 14 + intdiv($i, 2) * 17, 9, 2, 's', 1), [0, 1, 2, 3])),
            'big' => $r(4, 6, 20, 20, 'a', 4) . $r(4, 30, 20, 3.4, 's', 1) . $r(4, 35.5, 13, 2, 's', 1) . implode('', array_map(static fn(int $i): string => $r(31, 6 + $i * 11.5, 8, 8, '', 2) . $r(42, 7.5 + $i * 11.5, 17, 2.6, 's', 1) . $r(42, 11.6 + $i * 11.5, 11, 1.8, 's', 1), [0, 1, 2])),
            'plain' => implode('', array_map(static fn(int $i): string => $r(5 + ($i % 3) * 19, 9 + intdiv($i, 3) * 15, 12, 5, $i ? 's' : 'a', 1.5) . $r(5 + ($i % 3) * 19, 16 + intdiv($i, 3) * 15, 14, 2, 's', 1), range(0, 5))),
        ],
        'projects' => [
            'cards' => $r(4, 4, 56, 17, 'a') . $r(4, 25, 27, 10) . $r(33, 25, 27, 10) . $r(4, 37, 17, 2, 's', 1) . $r(33, 37, 17, 2, 's', 1),
            'list' => $rows(15, 10),
        ],
        'contents' => [
            'grid' => $r(4, 8, 27, 17, 'a') . $r(33, 8, 27, 17) . $r(4, 28, 19, 2.4, 's', 1) . $r(33, 28, 19, 2.4, 's', 1),
            'tall' => $r(4, 4, 17, 30, 'a') . $r(23.5, 4, 17, 30) . $r(43, 4, 17, 30) . $r(4, 36.5, 12, 2.4, 's', 1) . $r(23.5, 36.5, 12, 2.4, 's', 1) . $r(43, 36.5, 12, 2.4, 's', 1),
        ],
        'fav_games' => $favs, 'fav_watch' => $favs, 'fav_read' => $favs,
        'fav_music' => [
            'tracks' => $rows(10, 10, 'play'),
            'vinyl' => $c(31, 15, 11, 'l') . $c(31, 15, 3, 'a') . $r(4, 4, 23, 23, 'a') . $r(46, 9, 14, 2.6, 's', 1) . $r(46, 14, 10, 2, 's', 1) . $r(4, 31, 9, 9) . $r(16, 34, 40, 2.6, 's', 1),
        ],
        'characters' => [
            'cards' => implode('', array_map(static fn(int $i): string => $r(4 + $i * 14.7, 7, 12, 27, $i ? '' : 'a') . $r(4 + $i * 14.7, 36, 12, 1.6, 's', .8), [0, 1, 2, 3])),
            'select' => $r(4, 4, 24, 36, 'a') . implode('', array_map(static fn(int $i): string => $r(32 + ($i % 3) * 10, 4 + intdiv($i, 3) * 12.5, 8, 10.5), range(0, 8))),
        ],
        'badges' => [
            'medals' => $hex(14, 13, 'a') . $hex(32, 13) . $hex(50, 13) . $hex(14, 32) . $hex(32, 32) . $hex(50, 32),
            'list' => implode('', array_map(static fn(int $i): string => $c(8.5, 8.5 + $i * 13.5, 4.5, $i ? '' : 'a') . $r(17, 5.5 + $i * 13.5, 24, 2.6, 's', 1) . $r(17, 10 + $i * 13.5, 36, 2, 's', 1), [0, 1, 2])),
        ],
    ];
    return '<svg class="pe-look-art" viewBox="0 0 64 44" aria-hidden="true">' . ($art[$section][$look] ?? '') . '</svg>';
}

/** Il lato di una sezione nel layout centrato; lo legge PE.sections.config() (data-config="side"). */
function pe_side_choice(string $section, string $current): void
{
    $sides = ['' => ['fa-solid fa-scale-balanced', pe_t('Automatico', 'Automatic')], 'left' => ['fa-solid fa-arrow-left', pe_t('Sinistra', 'Left')], 'right' => ['fa-solid fa-arrow-right', pe_t('Destra', 'Right')]];
    $label = pe_t('Colonna', 'Column');
    echo '<div class="pe-field" data-show-if="profile_layout_choice=compact"><div class="pe-field-label"><span class="pe-field-title">' . pe_h($label) . '</span></div>'
        . '<div class="pe-seg" role="radiogroup" aria-label="' . pe_h($label) . '">';
    foreach ($sides as $value => [$icon, $name]) {
        echo '<label class="pe-choice"><input type="radio" name="pe-local-side-' . pe_h($section) . '" data-config="side" value="' . $value . '"' . ($value === $current ? ' checked' : '') . '>'
            . '<span class="pe-choice-body"><i class="' . $icon . '" aria-hidden="true"></i><span class="pe-choice-label">' . pe_h($name) . '</span></span></label>';
    }
    echo '</div></div>';
}

/** La scelta dell'aspetto; il valore lo legge PE.sections.config() (data-config="look"). */
function pe_look_choice(string $section, string $current, array $looks): void
{
    $label = pe_t('Aspetto', 'Look');
    echo '<div class="pe-field pe-looks"><div class="pe-field-label"><span class="pe-field-title">' . pe_h($label) . '</span></div>'
        . '<div class="pe-tiles" role="radiogroup" aria-label="' . pe_h($label) . '" style="--pe-cols: ' . max(3, count($looks)) . '">';
    foreach ($looks as $look) {
        echo '<label class="pe-choice"><input type="radio" name="pe-local-look-' . pe_h($section) . '" data-config="look" value="' . pe_h($look['value']) . '"' . ($look['value'] === $current ? ' checked' : '') . '>'
            . '<span class="pe-choice-body">' . pe_look_art($section, $look['value']) . '<span class="pe-choice-label">' . pe_h($look['label']) . '</span></span></label>';
    }
    echo '</div></div>';
}
