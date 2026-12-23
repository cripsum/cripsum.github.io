<?php

/**
 * Il layout centrato: quali sezioni a sinistra della card e quali a destra.
 *
 * Una alla volta, nell'ordine scelto, ogni sezione va nella colonna che in quel
 * momento e' piu' corta: cosi' le due finiscono circa insieme. Nell'editor una
 * sezione puo' anche scegliere il lato (`side` in profile_sections_config).
 */

/** Quanto sara' alta una sezione in una colonna di circa 500px. Una stima: basta per dividerle bene. */
function profile_section_height(string $key, string $html): int
{
    $look = preg_match('/ data-look="([a-z]+)"/', $html, $m) ? $m[1] : '';
    $n = max(1, substr_count($html, '<li'));
    $rows = static fn(int $columns, int $count): int => (int)ceil($count / $columns);
    $head = str_contains($html, 'class="pf-head"') ? 90 : 44;
    $favourites = static fn(): int => match ($look) {
        'feature' => 230 + 175 * $rows(4, $n - 1),
        'list' => 84 * $n,
        default => 205 * $rows(4, $n),
    };

    return $head + match ($key) {
        'links' => match ($look) { 'rows' => 79 * $n, 'covers' => 150 * $rows(2, $n), default => 104 * $rows(2, $n) },
        'embeds' => (static function () use ($html): int {
            preg_match_all('/<iframe[^>]*? height="(\d+)"/', $html, $m);
            $sum = array_sum(array_map(static fn(string $h): int => (int)$h + 14, $m[1]));
            return $sum + 290 * substr_count($html, 'pf-embed--youtube') + 260 * substr_count($html, 'is-tall') + 28 * substr_count($html, '<h3>');
        })(),
        'stats' => $look === 'big' ? 100 + 62 * $rows(2, $n) : 62 * $rows(2, $n),
        'projects' => $look === 'list' ? 86 * $n : 280 + 190 * $rows(2, $n - 1),
        'contents' => $look === 'tall' ? 270 * $rows(3, $n) : 185 * $rows(2, $n),
        'fav_games', 'fav_watch', 'fav_read' => $favourites(),
        'fav_music' => $look === 'vinyl' ? 190 + 64 * ($n - 1) : 64 * $n,
        'characters' => $look === 'select' ? 380 : 230 * $rows(3, $n),
        'badges' => $look === 'list' ? 70 * $n : 118 * $rows(3, $n),
        'activity' => 66 * $n,
        'blocks' => 130 * substr_count($html, '<img') + 300 * substr_count($html, '<iframe') + (int)(mb_strlen(strip_tags($html)) / 48 * 25),
        default => 200,
    };
}

/**
 * @param array<string,string> $sections  HTML per tipo, gia' in ordine e senza vuote
 * @return array{left: array<int,string>, right: array<int,string>}  posizione => HTML
 */
function profile_sections_split(array $sections, array $config): array
{
    $columns = ['left' => [], 'right' => []];
    $heights = ['left' => 0, 'right' => 0];
    $index = 0;
    foreach ($sections as $key => $html) {
        $side = $config[$key]['side'] ?? '';
        if ($side !== 'left' && $side !== 'right') {
            // Una sezione sola sta a destra della card.
            $side = count($sections) === 1 || $heights['right'] < $heights['left'] ? 'right' : 'left';
        }
        $columns[$side][$index++] = $html;
        $heights[$side] += profile_section_height($key, $html) + 14;
    }
    return $columns;
}
