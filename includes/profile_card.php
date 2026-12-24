<?php
/**
 * Le opzioni della card principale del profilo.
 *
 * Stanno in una colonna sola, `utenti.profile_card_json` (migration
 * 2026_12_28), e nel form dell'editor sono campi separati `card_*`: qui si
 * passa dagli uni all'altra. Una chiave assente vale il suo valore di base,
 * quindi un profilo che non ha mai toccato niente ha la colonna vuota e la
 * card di sempre.
 *
 *   cover     immagine in cima alla card (Premium, come tutti i file caricati)
 *   cover_h   low | mid | high
 *   cover_pos dove sta l'immagine: "x,y,zoom" (0-100, 0-100, 1-4); vuoto = al centro.
 *             L'originale non si taglia: vale per ogni altezza e per le GIF
 *   format    center | left | wide
 *   thought   il pensiero accanto alla foto, al massimo 60 caratteri
 *   pronouns, place, tz, birth (MM-GG)
 *   bio       still | type | lines
 *   socials   theme | brand
 *   badges    strip | ring | bare
 *   dc        l'attivita' di Discord: turn | list | hero | mini
 *   sv        il server di Discord: row | cover
 *   order     i pezzi della card dall'alto in basso, separati da virgole
 *   off       i pezzi spenti: quello che c'e' scritto resta salvato
 *   slots     i pezzi fuori dal loro posto di base: "badges:tr,views:end"
 *             (PROFILE_CARD_SLOTS); chi sta dove lo decide profile_card_layout()
 *   align     "bio:left,socials:right", solo per chi sta nella colonna
 *   half      i pezzi a meta' larghezza: due di fila dividono la riga
 *   gap, av   lo spazio tra i pezzi e la foto: m | s | l
 *   flip      1 = foto a destra, nel formato affiancato
 *
 * I pezzi li disegna profile.php, le misure stanno in
 * assets/css/profile-card.css, l'orologio e la bio in assets/js/profile-card.js.
 */

const PROFILE_CARD_FORMATS = ['center', 'left', 'wide'];
const PROFILE_CARD_COVER_HEIGHTS = ['low', 'mid', 'high'];
const PROFILE_CARD_BIO = ['still', 'type', 'lines'];
const PROFILE_CARD_SOCIALS = ['theme', 'brand'];
const PROFILE_CARD_BADGES = ['strip', 'ring', 'bare'];
/** Come si vedono l'attivita' (includes/discord_widget.php) e il server di Discord. */
const PROFILE_CARD_DISCORD = ['turn', 'list', 'hero', 'mini'];
const PROFILE_CARD_SERVER = ['row', 'cover'];
/** I pezzi che si spostano, nel loro ordine di base, e quelli col posto fisso. */
const PROFILE_CARD_PARTS = ['title', 'bio', 'facts', 'badges', 'tags', 'socials', 'player', 'discord', 'server', 'meta'];
const PROFILE_CARD_FIXED = ['cover', 'views', 'thought', 'pronouns'];
/**
 * Dove puo' andare ogni pezzo; il primo posto e' quello di base.
 *   col    nella colonna, all'altezza scelta con l'ordine
 *   tl tr  negli angoli in alto, uno per angolo
 *   side   a destra del nome (affiancata) o della foto (a sinistra), uno solo
 *   under  sotto il nome; nell'affiancata, quindi, accanto alla foto
 *   name   accanto al nome, uno solo
 *   end    nella riga in fondo          auto  nell'angolo libero
 *   user   accanto allo username        facts tra le info rapide
 */
const PROFILE_CARD_SLOTS = [
    'badges' => ['col', 'under', 'name', 'side', 'tl', 'tr'],
    'socials' => ['col', 'side', 'tl', 'tr'],
    'title' => ['under', 'name', 'side', 'tl', 'tr', 'col'],
    'meta' => ['col', 'tl', 'tr'],
    'views' => ['auto', 'tl', 'tr', 'end'],
    'bio' => ['col', 'under'],
    'facts' => ['col', 'under'],
    'tags' => ['col', 'under'],
    'pronouns' => ['user', 'facts'],
];
/** Se il posto scelto non c'e' in quel formato, o e' occupato: i piu' vicini, in ordine. */
const PROFILE_CARD_NEAREST = [
    'badges' => ['tl' => ['tr', 'side', 'under'], 'tr' => ['tl', 'side', 'under'], 'side' => ['tr', 'tl', 'under']],
    'socials' => ['tl' => ['tr', 'side'], 'tr' => ['tl', 'side'], 'side' => []],
    'title' => ['tl' => ['tr', 'side'], 'tr' => ['tl', 'side'], 'side' => ['tr', 'tl']],
    'meta' => ['tl' => ['tr'], 'tr' => ['tl']],
    'views' => ['tl' => ['tr'], 'tr' => ['tl']],
];
/** Quanti ne stanno in un posto. Con di piu' si resta in colonna. */
const PROFILE_CARD_CROWD = [
    'badges' => ['side' => 12, 'corner' => 12],
    'socials' => ['side' => 8, 'corner' => 8],
];
const PROFILE_CARD_ALIGN = ['left', 'center', 'right'];
const PROFILE_CARD_ALIGN_PARTS = ['title', 'bio', 'facts', 'badges', 'tags', 'socials', 'meta'];
const PROFILE_CARD_SIZES = ['m', 's', 'l'];
const PROFILE_CARD_THOUGHT_MAX = 60;
const PROFILE_CARD_PRONOUNS_MAX = 24;
const PROFILE_CARD_PLACE_MAX = 40;

const PROFILE_CARD_DEFAULTS = [
    'cover' => '', 'cover_h' => 'mid', 'cover_pos' => '', 'format' => 'center', 'thought' => '',
    'pronouns' => '', 'place' => '', 'tz' => '', 'birth' => '',
    'bio' => 'still', 'socials' => 'theme', 'badges' => 'strip', 'dc' => 'turn', 'sv' => 'row',
    'order' => '', 'off' => '',
    'slots' => '', 'align' => '', 'half' => '', 'gap' => 'm', 'av' => 'm', 'flip' => '',
];

/** Le citta' offerte per l'ora locale, da ovest a est. */
const PROFILE_CARD_TIMEZONES = [
    'Pacific/Honolulu' => 'Honolulu',
    'America/Los_Angeles' => 'Los Angeles',
    'America/Denver' => 'Denver',
    'America/Mexico_City' => ['Città del Messico', 'Mexico City'],
    'America/Chicago' => 'Chicago',
    'America/New_York' => 'New York',
    'America/Toronto' => 'Toronto',
    'America/Bogota' => ['Bogotá', 'Bogotá'],
    'America/Argentina/Buenos_Aires' => 'Buenos Aires',
    'America/Sao_Paulo' => ['San Paolo', 'São Paulo'],
    'Atlantic/Azores' => ['Azzorre', 'Azores'],
    'Europe/London' => ['Londra', 'London'],
    'Europe/Lisbon' => ['Lisbona', 'Lisbon'],
    'Europe/Rome' => ['Roma', 'Rome'],
    'Europe/Paris' => ['Parigi', 'Paris'],
    'Europe/Madrid' => 'Madrid',
    'Europe/Berlin' => ['Berlino', 'Berlin'],
    'Europe/Zurich' => ['Zurigo', 'Zurich'],
    'Europe/Warsaw' => ['Varsavia', 'Warsaw'],
    'Europe/Athens' => ['Atene', 'Athens'],
    'Europe/Bucharest' => ['Bucarest', 'Bucharest'],
    'Europe/Kyiv' => ['Kiev', 'Kyiv'],
    'Africa/Cairo' => ['Il Cairo', 'Cairo'],
    'Africa/Casablanca' => 'Casablanca',
    'Africa/Lagos' => 'Lagos',
    'Europe/Istanbul' => 'Istanbul',
    'Europe/Moscow' => ['Mosca', 'Moscow'],
    'Asia/Dubai' => 'Dubai',
    'Asia/Karachi' => 'Karachi',
    'Asia/Kolkata' => ['Nuova Delhi', 'New Delhi'],
    'Asia/Dhaka' => ['Dacca', 'Dhaka'],
    'Asia/Bangkok' => 'Bangkok',
    'Asia/Shanghai' => 'Shanghai',
    'Asia/Singapore' => 'Singapore',
    'Asia/Manila' => 'Manila',
    'Asia/Seoul' => ['Seul', 'Seoul'],
    'Asia/Tokyo' => 'Tokyo',
    'Australia/Sydney' => 'Sydney',
    'Pacific/Auckland' => 'Auckland',
];

/** La colonna esiste? Senza, l'editor non offre le opzioni nuove. */
function profile_card_available(mysqli $mysqli): bool
{
    return profile_v7_column_available($mysqli, 'profile_card_json');
}

/** Il nome di una citta' nella lingua della pagina. */
function profile_card_city(string $tz, string $lang): string
{
    $name = PROFILE_CARD_TIMEZONES[$tz] ?? '';
    return is_array($name) ? $name[$lang === 'en' ? 1 : 0] : $name;
}

/** Tutte le chiavi, con valori validi. Le immagini solo a chi ha Premium. */
function profile_card_clean($raw, bool $isPremium): array
{
    if (is_string($raw)) {
        $raw = json_decode($raw, true);
    }
    $raw = is_array($raw) ? array_filter($raw, 'is_scalar') : [];
    $text = static fn(string $key, int $max): string => profile_clean_text((string)($raw[$key] ?? ''), $max);
    $pick = static fn(string $key, array $allowed): string => profile_allowed_value((string)($raw[$key] ?? ''), $allowed, PROFILE_CARD_DEFAULTS[$key]);

    $cover = trim((string)($raw['cover'] ?? ''));
    if (!$isPremium || strlen($cover) > 500 || !profile_is_safe_url($cover, false)) {
        $cover = '';
    }

    $pos = '';
    if ($cover !== '' && preg_match('/^(\d{1,3}(?:\.\d)?),(\d{1,3}(?:\.\d)?),(\d(?:\.\d{1,2})?)$/', (string)($raw['cover_pos'] ?? ''), $m)) {
        $pos = min(100, (float)$m[1]) . ',' . min(100, (float)$m[2]) . ',' . max(1, min(4, (float)$m[3]));
        $pos = $pos === '50,50,1' ? '' : $pos;
    }

    $birth = '';
    if (preg_match('/^(\d{1,2})-(\d{1,2})$/', (string)($raw['birth'] ?? ''), $m) && checkdate((int)$m[1], (int)$m[2], 2000)) {
        $birth = sprintf('%02d-%02d', $m[1], $m[2]);
    }

    $tz = (string)($raw['tz'] ?? '');
    $list = static fn(string $key): array => array_map('trim', explode(',', (string)($raw[$key] ?? '')));

    // L'ordine e' sempre completo: un pezzo che manca (aggiunto dopo) va in coda, il titolo in testa.
    $order = array_values(array_unique(array_intersect($list('order'), PROFILE_CARD_PARTS)));
    if ($order && !in_array('title', $order, true)) {
        array_unshift($order, 'title');
    }
    $order = $order ? implode(',', array_merge($order, array_diff(PROFILE_CARD_PARTS, $order))) : '';

    // Angoli, fianco e nome tengono un pezzo solo: vince il primo.
    $slots = [];
    foreach (profile_card_pairs((string)($raw['slots'] ?? ''), PROFILE_CARD_SLOTS) as $part => $slot) {
        $single = in_array($slot, ['tl', 'tr', 'side', 'name'], true);
        // I badge «nella colonna» si scrivono: chi li aveva accanto al nome li ha spostati apposta.
        if (($slot !== PROFILE_CARD_SLOTS[$part][0] || $part === 'badges') && !($single && in_array($slot, $slots, true))) {
            $slots[$part] = $slot;
        }
    }
    $align = profile_card_pairs((string)($raw['align'] ?? ''), array_fill_keys(PROFILE_CARD_ALIGN_PARTS, PROFILE_CARD_ALIGN));
    $join = static fn(array $map): string => implode(',', array_map(static fn($part, $value): string => $part . ':' . $value, array_keys($map), $map));

    return [
        'cover' => $cover,
        'cover_h' => $pick('cover_h', PROFILE_CARD_COVER_HEIGHTS),
        'cover_pos' => $pos,
        'format' => $pick('format', PROFILE_CARD_FORMATS),
        'thought' => $text('thought', PROFILE_CARD_THOUGHT_MAX),
        'pronouns' => $text('pronouns', PROFILE_CARD_PRONOUNS_MAX),
        'place' => $text('place', PROFILE_CARD_PLACE_MAX),
        'tz' => isset(PROFILE_CARD_TIMEZONES[$tz]) ? $tz : '',
        'birth' => $birth,
        'bio' => $pick('bio', PROFILE_CARD_BIO),
        'socials' => $pick('socials', PROFILE_CARD_SOCIALS),
        'badges' => $pick('badges', PROFILE_CARD_BADGES),
        'dc' => $pick('dc', PROFILE_CARD_DISCORD),
        'sv' => $pick('sv', PROFILE_CARD_SERVER),
        'order' => $order,
        // Player e riga in fondo hanno gia' un interruttore loro (il secondo e' Premium).
        'off' => implode(',', array_diff(array_intersect(array_merge(PROFILE_CARD_FIXED, PROFILE_CARD_PARTS), $list('off')), ['player', 'meta'])),
        'slots' => $join($slots),
        'align' => $join($align),
        'half' => implode(',', array_diff(array_intersect(PROFILE_CARD_PARTS, $list('half')), ['meta'])),
        'gap' => $pick('gap', PROFILE_CARD_SIZES),
        'av' => $pick('av', PROFILE_CARD_SIZES),
        'flip' => ($raw['flip'] ?? '') === '1' ? '1' : '',
    ];
}

/** "bio:left,meta:tr" → ['bio' => 'left', ...]: solo pezzi e valori permessi, nell'ordine di $allowed. */
function profile_card_pairs(string $text, array $allowed): array
{
    $found = [];
    foreach (explode(',', $text) as $pair) {
        [$part, $value] = array_pad(explode(':', trim($pair), 2), 2, '');
        if (!isset($found[$part]) && in_array($value, $allowed[$part] ?? [], true)) {
            $found[$part] = $value;
        }
    }
    return array_intersect_key(array_replace($allowed, $found), $found);
}

/**
 * L'ordine dei pezzi. Chi non l'ha mai scelto ha quello di base, con i badge
 * davanti alla bio se li aveva messi «sotto lo username».
 */
function profile_card_order(array $card, string $badgesPosition): array
{
    if ($card['order'] !== '') {
        return explode(',', $card['order']);
    }
    $order = PROFILE_CARD_PARTS;
    if ($badgesPosition === 'below_username') {
        $order = array_merge(['badges'], array_diff($order, ['badges']));
    }
    return array_values($order);
}

/** Il posto scelto per ogni pezzo. I badge partono dalla scelta di prima, «accanto al nome» compreso. */
function profile_card_slots(array $card, string $badgesPosition): array
{
    $slots = array_map(static fn(array $allowed): string => $allowed[0], PROFILE_CARD_SLOTS);
    if ($badgesPosition === 'right_of_name') {
        $slots['badges'] = 'name';
    }
    return array_replace($slots, profile_card_pairs($card['slots'], PROFILE_CARD_SLOTS));
}

/**
 * Dove finisce davvero ogni pezzo: due non si sovrappongono mai, qualunque cosa
 * sia stata scelta. $there: quanti elementi ha ogni pezzo che si vede
 * (['badges' => 5, 'views' => 1, ...]).
 *
 *   corners   ['tl' => 'views', 'tr' => 'badges']
 *   side      il pezzo di fianco            name   il pezzo accanto al nome
 *   under     i pezzi sotto il nome         rows   la colonna: righe da uno o due pezzi
 *   views     auto (dov'e' sempre stato) | corner | end | ''
 *   bar       gli angoli occupano una riga loro, sopra la foto (sulla copertina, se c'e')
 *   beside    il pezzo che in quella riga puo' stare accanto al pensiero, se la card e' larga
 *   thought   left se il pensiero sta a sinistra della foto
 */
function profile_card_layout(array $card, array $there, string $badgesPosition): array
{
    $format = $card['format'];
    $cover = $card['cover'] !== '';
    $thought = $card['thought'] !== '';
    $flip = $format === 'wide' && $card['flip'] === '1';
    $want = array_intersect_key(profile_card_slots($card, $badgesPosition), $there);
    $taken = [];

    // L'angolo sopra la foto; al centro la foto sta in mezzo ai due.
    $photo = $format === 'center' ? '' : ($flip ? 'tr' : 'tl');
    // Dove stanno le visite se nessuno le sposta: nella larga, dal lato opposto al pensiero.
    $home = $format === 'center' || ($format === 'wide' && $thought !== $flip) ? 'tl' : 'tr';
    $fits = static function (string $part, string $slot) use ($format, $cover, $thought, $photo, $there, &$taken): bool {
        $max = PROFILE_CARD_CROWD[$part] ?? [];
        if ($slot === 'side' && $there[$part] > ($max['side'] ?? 99)) {
            return false;
        }
        if ($slot === 'side') {
            // A sinistra il pensiero sta proprio li'.
            return !isset($taken['side']) && ($format === 'wide' || ($format === 'left' && !$thought));
        }
        if ($slot === 'under') {
            return $part !== 'bio' || $format === 'wide';
        }
        if ($slot !== 'tl' && $slot !== 'tr') {
            return $slot !== 'name' || !isset($taken['name']);
        }
        if (isset($taken[$slot]) || $there[$part] > ($max['corner'] ?? 99)) {
            return false;
        }
        // Visite, badge, social e titolo sono una riga sola: stanno in tutti e due gli angoli.
        if ($part !== 'meta' || $format === 'center') {
            return true;
        }
        // Lo stato e' alto tre righe: non entra sopra la foto, ne' dove c'e' il pensiero.
        return $thought ? $format === 'left' && !$cover : !$cover || $slot !== $photo;
    };

    // Prima chi ha scelto un posto che c'e', poi gli altri nel posto piu' vicino.
    $place = [];
    foreach ($want as $part => $slot) {
        if ($slot !== 'auto' && $fits($part, $slot)) {
            $place[$part] = $slot;
            $taken[$slot] = $part;
        }
    }
    foreach (array_diff_key($want, $place) as $part => $slot) {
        $near = PROFILE_CARD_NEAREST[$part][$slot] ?? [];
        if ($slot === 'auto') {
            // A sinistra l'altro angolo e' sopra la foto: senza copertina, meglio la riga in fondo che spingerla giu'.
            $near = $format === 'left' && !$cover ? ['tr'] : [$home, $home === 'tl' ? 'tr' : 'tl'];
        }
        $near[] = $part === 'views' ? 'end' : PROFILE_CARD_SLOTS[$part][0];
        foreach ($near as $try) {
            if ($fits($part, $try)) {
                $place[$part] = $try;
                $taken[$try] = $part;
                break;
            }
        }
    }

    $corners = array_intersect_key($taken, ['tl' => 1, 'tr' => 1]);
    $views = $place['views'] ?? '';
    if ($views === 'tl' || $views === 'tr') {
        // Da sole e dove sono sempre state: la card resta quella di sempre.
        $views = count($corners) === 1 && ($want['views'] === 'auto' || $views === $home) ? 'auto' : 'corner';
    }

    $rows = [];
    $under = [];
    $half = explode(',', $card['half']);
    foreach (profile_card_order($card, $badgesPosition) as $part) {
        $slot = $place[$part] ?? (isset($there[$part]) ? 'col' : ($part === 'meta' && $views === 'end' ? 'col' : ''));
        if ($slot === 'under') {
            $under[] = $part;
        } elseif ($slot === 'col') {
            $last = count($rows) - 1;
            if ($last >= 0 && count($rows[$last]) === 1 && in_array($part, $half, true) && in_array($rows[$last][0], $half, true)) {
                $rows[$last][] = $part;
            } else {
                $rows[] = [$part];
            }
        }
    }

    $side = $taken['side'] ?? '';
    // Badge, social e titolo stanno su una riga: se arriva sopra la foto, le serve posto.
    $strip = array_intersect(['badges', 'socials', 'title'], $corners) !== [];
    $over = isset($corners[$photo]);
    // Il pensiero va dove non c'e' lo stato; se puo', sotto le visite, che sono piu' basse.
    $tl = $corners['tl'] ?? '';
    $tr = $corners['tr'] ?? '';
    $left = $tr === 'meta' || ($tr !== '' && $tl !== 'meta' && !($tr === 'views' && $tl !== ''));
    return [
        'corners' => $views === 'auto' ? [] : $corners,
        'side' => $side,
        'name' => $taken['name'] ?? '',
        'under' => $under,
        'rows' => $rows,
        'views' => $views,
        'bar' => $cover
            ? ($format === 'center' ? $strip || ($thought && count($corners) === 2) : $over && $views !== 'auto') || ($thought && $format === 'wide' && isset($corners[$flip ? 'tl' : 'tr']))
            : $views !== 'auto' && $corners && ($format === 'wide' || ($format === 'center' ? $strip || ($thought && count($corners) === 2) : $over || $thought || $side !== '')),
        'beside' => $thought && !$cover && $format === 'wide' && in_array($corners[$photo] ?? '', ['', 'views'], true) ? $corners[$flip ? 'tl' : 'tr'] ?? '' : '',
        'thought' => $thought && ($flip || ($format === 'center' && $left)) ? 'left' : '',
        'flip' => $flip,
    ];
}

/** Aggiunge attributi al primo tag di un pezzo. */
function profile_card_mark(string $html, string $attributes): string
{
    return (string)preg_replace('/^(\s*<[a-z0-9]+)/i', '$1 ' . $attributes, $html, 1);
}

/**
 * Quanto sono larghi i pezzi di un angolo, per farli stare su una riga: --badges
 * quanti sono, --title le lettere del titolo, --strip i pixel che vorrebbero.
 */
function profile_card_strip_style(array $corners, array $parts): string
{
    $style = '';
    $width = 0;
    if (in_array('badges', $corners, true)) {
        $count = substr_count($parts['badges'], 'class="profile-mini-badge"');
        $style .= '--badges: ' . $count . '; ';
        $width += $count * 34 + 12;
    }
    if (in_array('title', $corners, true)) {
        $letters = profile_card_letters($parts['title']);
        $style .= '--title: ' . $letters . '; ';
        $width += (int)round($letters * 8 + 45);
    }
    if (in_array('socials', $corners, true)) {
        $width += substr_count($parts['socials'], 'class="bio-social-icon') * 42;
    }
    if (in_array('views', $corners, true)) {
        $width += 110;
    }
    return $width ? $style . '--strip: ' . $width . 'px' : '';
}

/** Le lettere che si leggono in un pezzo di HTML. */
function profile_card_letters(string $html): int
{
    return mb_strlen(trim(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')), 'UTF-8');
}

/** Gli angoli in alto. */
function profile_card_corners_html(array $corners, array $parts, string $thought = ''): string
{
    if (!$corners) {
        return '';
    }
    $size = profile_card_strip_style($corners, $parts);
    if ($thought !== '') {
        $size .= ($size !== '' ? '; ' : '') . '--say: ' . mb_strlen($thought, 'UTF-8');
    }
    $html = '<div class="pc-top"' . ($size !== '' ? ' style="' . $size . '"' : '') . '>';
    foreach (['tl' => 'is-left', 'tr' => 'is-right'] as $slot => $class) {
        if (isset($corners[$slot])) {
            $html .= '<div class="pc-corner ' . $class . '">' . $parts[$corners[$slot]] . '</div>';
        }
    }
    return $html . '</div>';
}

/** La colonna sotto il nome: un pezzo per riga, o due che la dividono. */
function profile_card_rows_html(array $rows, array $parts, array $card): string
{
    $align = profile_card_pairs($card['align'], array_fill_keys(PROFILE_CARD_ALIGN_PARTS, PROFILE_CARD_ALIGN));
    $html = '';
    foreach ($rows as $row) {
        $cells = '';
        foreach ($row as $part) {
            // Le card dei social riempiono la riga: non c'e' niente da allineare.
            $cells .= (isset($align[$part]) && !str_contains(substr($parts[$part], 0, 60), 'bio-social-grid')
                ? profile_card_mark($parts[$part], 'data-align="' . $align[$part] . '"')
                : $parts[$part]) . "\n";
        }
        $html .= count($row) > 1 ? '<div class="pc-pair">' . $cells . "</div>\n" : $cells;
    }
    return $html;
}

/** Un pezzo e' acceso? */
function profile_card_shows(array $card, string $part): bool
{
    return !in_array($part, explode(',', $card['off']), true);
}

/** La card come la vede chi visita: i pezzi fissi spenti restano vuoti. */
function profile_card_public(array $card): array
{
    foreach (['cover', 'thought', 'pronouns'] as $part) {
        if (!profile_card_shows($card, $part)) {
            $card[$part] = '';
        }
    }
    return $card;
}

/** Dai campi `card_*` del form alla colonna; null se il form non li manda. */
function profile_card_from_input(array $input, bool $isPremium): ?string
{
    if (!isset($input['card_format'])) {
        return null;
    }
    $raw = [];
    foreach (array_keys(PROFILE_CARD_DEFAULTS) as $key) {
        $raw[$key] = $input['card_' . $key] ?? '';
    }
    $day = (int)($input['card_birth_day'] ?? 0);
    $month = (int)($input['card_birth_month'] ?? 0);
    $raw['birth'] = $day && $month ? $month . '-' . $day : '';

    return profile_card_encode(profile_card_clean($raw, $isPremium));
}

/** Solo cio' che cambia rispetto alla base; stringa vuota se non cambia niente. */
function profile_card_encode(array $card): string
{
    $changed = array_filter(
        $card,
        static fn($value, $key): bool => $value !== (PROFILE_CARD_DEFAULTS[$key] ?? null),
        ARRAY_FILTER_USE_BOTH
    );
    return $changed ? (string)json_encode($changed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
}

/** La copertina, al punto e all'ingrandimento scelti. */
function profile_card_cover_html(array $card): string
{
    if ($card['cover'] === '') {
        return '';
    }
    $style = '';
    if ($card['cover_pos'] !== '') {
        [$x, $y, $zoom] = explode(',', $card['cover_pos']);
        $style = ' style="--cx: ' . $x . '%; --cy: ' . $y . '%; --cz: ' . $zoom . '"';
    }
    return '<div class="profile-cover"><img src="' . profile_h($card['cover']) . '" alt="" decoding="async"' . $style . '></div>';
}

/**
 * Il testo della bio in HTML: a capo e indirizzi cliccabili. Gli indirizzi
 * portano `nofollow`: la bio la scrive chiunque.
 */
function profile_card_bio_html(string $bio): string
{
    $parts = preg_split('~(https?://[^\s<>"\']+)~iu', $bio, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$bio];
    $html = '';
    foreach ($parts as $i => $part) {
        if ($i % 2 === 0) {
            $html .= nl2br(profile_h($part), false);
            continue;
        }
        // La punteggiatura in fondo appartiene alla frase, non all'indirizzo.
        $url = rtrim($part, '.,;:!?)');
        $rest = substr($part, strlen($url));
        if (!profile_is_safe_url($url, true)) {
            $html .= profile_h($part);
            continue;
        }
        $label = preg_replace('~^https?://(www\.)?~i', '', $url);
        $label = mb_strimwidth(rtrim((string)$label, '/'), 0, 38, '…', 'UTF-8');
        $html .= '<a href="' . profile_h($url) . '" target="_blank" rel="noopener noreferrer nofollow ugc">' . profile_h($label) . '</a>' . profile_h($rest);
    }
    return $html;
}

/** Le righe della bio, per le due animazioni. */
function profile_card_bio_lines(string $bio): array
{
    return array_slice(array_values(array_filter(array_map('trim', explode("\n", str_replace("\r", '', $bio))), 'strlen')), 0, 12);
}

/** La bio, ferma o animata. */
function profile_card_bio_part(string $bio, array $card): string
{
    if (trim($bio) === '') {
        return '';
    }
    $lines = $card['bio'] !== 'still' ? profile_card_bio_lines($bio) : [];
    if (!$lines) {
        return '<p class="bio-tagline" data-part="bio">' . profile_card_bio_html($bio) . '</p>';
    }
    $html = '<div class="bio-tagline" data-part="bio" data-bio-anim="' . $card['bio'] . '"><p class="profile-sr">' . profile_h(implode(' ', $lines)) . '</p>';
    foreach ($lines as $i => $line) {
        $html .= '<span class="bio-line' . ($i === 0 ? ' is-on' : '') . '" aria-hidden="true">' . profile_card_bio_html($line) . '</span>';
    }
    return $html . '</div>';
}

/** I badge piccoli: un pezzo della card, o accanto al nome (`$inName`). */
function profile_card_badges_html(array $badges, string $lang, bool $inName): string
{
    if (!$badges) {
        return '';
    }
    $html = '<div class="profile-mini-badges"' . ($inName ? '' : ' data-part="badges"') . ' style="--n: ' . count($badges) . '" role="group" aria-label="Badge">';
    foreach ($badges as $badge) {
        $it = (string)($badge['nome'] ?? '');
        $name = $lang === 'it' && $it !== '' ? $it : ((string)($badge['nome_en'] ?? '') ?: $it);
        $image = (string)($badge['img_url'] ?? '');
        if ($image !== '' && !preg_match('~^https?://~i', $image)) {
            $image = '/img/' . ltrim($image, '/');
        }
        $custom = ($badge['badge_source'] ?? '') === 'custom';
        $color = $custom && preg_match('/^#[0-9a-f]{6}$/i', (string)($badge['color'] ?? '')) ? $badge['color'] : '';
        $html .= '<span class="profile-mini-badge"' . ($color !== '' ? ' style="--badge-color: ' . $color . '"' : '') . ' title="' . profile_h($name) . '" role="img" aria-label="' . profile_h($name) . '">'
            . ($image !== ''
                ? '<img src="' . profile_h($image) . '" alt="" loading="lazy">'
                : '<i class="' . profile_h($custom && !empty($badge['icon']) ? $badge['icon'] : 'fa-solid fa-medal') . '" aria-hidden="true"></i>')
            . '</span>';
    }
    return $html . '</div>';
}

/** Le etichette colorate. */
function profile_card_tags_html($tags): string
{
    $html = '';
    foreach (is_array($tags) ? $tags : [] as $tag) {
        $text = trim((string)($tag['text'] ?? ''));
        if ($text === '') {
            continue;
        }
        $view = profile_tag_view($tag);
        $icon = (string)($tag['icon'] ?? '');
        $html .= '<span class="' . profile_h($view['class']) . '"' . ($view['style'] !== '' ? ' style="' . profile_h($view['style']) . '"' : '') . '>'
            . ($icon !== '' ? profile_render_icon($icon, '', 'profile-tag-pill__icon') : '')
            . '<span>' . profile_h($text) . '</span></span>';
    }
    return $html === '' ? '' : '<div class="profile-tags-container" data-part="tags">' . $html . '</div>';
}

/** I social: solo icone, oppure card con nome e indirizzo. */
function profile_card_socials_html(array $socials, string $style, bool $isPremium): string
{
    if (!$socials) {
        return '';
    }
    $icons = $style === 'icons';
    $html = $icons
        ? '<div class="bio-social-icons-row" data-part="socials" aria-label="Social">'
        : '<div class="bio-social-grid" data-part="socials" aria-label="Social">';
    foreach ($socials as $social) {
        $platform = (string)$social['platform'];
        $label = (string)($social['label'] ?? '') ?: ucfirst($platform);
        $icon = profile_render_icon($isPremium && !empty($social['icon']) ? $social['icon'] : profile_social_icon_class($platform), 'fa-solid fa-link');
        $link = ' href="' . profile_h($social['url']) . '" target="_blank" rel="noopener noreferrer"';
        $html .= $icons
            ? '<a class="bio-social-icon bio-social-icon--' . profile_h($platform) . '"' . $link . ' title="' . profile_h($label) . '" aria-label="' . profile_h($label) . '">' . $icon . '</a>'
            : '<a class="bio-social bio-social--' . profile_h($platform) . '"' . $link . '><span class="bio-social__icon">' . $icon . '</span><span><strong>' . profile_h($label) . '</strong><small>'
                . profile_h(($social['display_username'] ?? '') ?: profile_short_url_label($social['url'])) . '</small></span><i class="fa-solid fa-arrow-up-right-from-square bio-social__arrow" aria-hidden="true"></i></a>';
    }
    return $html . '</div>';
}

/** Quante persone: 1.203, 611k, 4,5 mln. */
function profile_card_count(int $n, bool $en): string
{
    if ($n >= 1000000) {
        $text = rtrim(rtrim(number_format($n / 1000000, 1, $en ? '.' : ',', ''), '0'), '.,');
        return $text . ($en ? 'M' : ' mln');
    }
    return $n >= 100000 ? intdiv($n, 1000) . 'k' : number_format($n, 0, '', $en ? ',' : '.');
}

/**
 * Il server Discord: nome, quante persone, il pulsante per entrare. Con `cover`
 * sopra c'e' l'immagine del server; se non ne ha una resta la riga.
 */
function profile_card_server_html(array $server, string $lang, string $look = 'row'): string
{
    $en = $lang === 'en';
    $name = trim((string)($server['server_name'] ?? ''));
    $code = (string)($server['code'] ?? '');
    if ($name === '' || $code === '') {
        return '';
    }
    $guild = (string)($server['guild_id'] ?? '');
    $image = static fn(string $folder, $hash, string $type, int $size): string => $guild !== '' && (string)$hash !== ''
        ? profile_h("https://cdn.discordapp.com/{$folder}/" . rawurlencode($guild) . '/' . rawurlencode((string)$hash) . ".{$type}?size={$size}") : '';

    $hash = (string)($server['icon_hash'] ?? '');
    $icon = $image('icons', $hash, str_starts_with($hash, 'a_') ? 'gif' : 'png', 128);
    if ($icon !== '') {
        $icon = '<img class="dw-guild" src="' . $icon . '" alt="" loading="lazy">';
    } else {
        // Senza immagine le iniziali, come fa Discord.
        $words = array_slice(preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 2);
        $icon = '<span class="dw-guild" aria-hidden="true">' . profile_h(implode('', array_map(static fn(string $w): string => mb_substr($w, 0, 1), $words))) . '</span>';
    }

    $banner = $look === 'cover' ? $image('banners', $server['banner_hash'] ?? '', 'webp', 1024) : '';
    $about = $banner !== '' ? trim((string)($server['about'] ?? '')) : '';
    $mark = !empty($server['verified']) ? ['', $en ? 'Verified' : 'Verificato'] : (!empty($server['partner']) ? [' is-partner', 'Partner'] : null);
    $mark = $mark ? '<svg class="dw-tick' . $mark[0] . '" viewBox="0 0 16 16" role="img" aria-label="' . $mark[1] . '"><path fill-rule="evenodd" d="M8 0l1.9 1.6 2.5-.2.6 2.4 2.1 1.3L14.2 8l.9 2.9-2.1 1.3-.6 2.4-2.5-.2L8 16l-1.9-1.6-2.5.2-.6-2.4L.9 10.9 1.8 8 .9 5.1 3 3.8l.6-2.4 2.5.2L8 0Zm3.6 5.7-1.1-1.1L7 8.1 5.5 6.6 4.4 7.7 7 10.3l4.6-4.6Z"/></svg>' : '';

    return '<div class="profile-discord-left" data-part="server" data-look="' . ($banner !== '' ? 'cover' : 'row') . '" aria-label="' . ($en ? 'Discord server' : 'Server Discord') . '"><div class="dw">'
        . ($banner !== '' ? '<div class="dw-banner"><img src="' . $banner . '" alt="" loading="lazy"></div>' : '')
        . '<div class="dw-row">' . $icon
        . '<div class="dw-text"><b>' . profile_h($name) . $mark . '</b><small class="dw-counts"><span>'
        . profile_card_count((int)($server['online_members'] ?? 0), $en) . ' online</span><span>'
        . profile_card_count((int)($server['total_members'] ?? 0), $en) . ($en ? ' members' : ' membri') . '</span></small></div>'
        . '<a class="dw-join" href="https://discord.gg/' . rawurlencode($code) . '" target="_blank" rel="noopener noreferrer">' . ($en ? 'Join' : 'Entra') . '</a>'
        . ($about !== '' ? '<p class="dw-about">' . profile_h($about) . '</p>' : '')
        . '</div></div></div>';
}

/** «Oggi», «15 marzo»: il giorno del compleanno, senza l'anno. */
function profile_card_birthday(string $birth, string $lang): array
{
    if ($birth === '') {
        return ['', false];
    }
    [$month, $day] = array_map('intval', explode('-', $birth));
    $months = $lang === 'en'
        ? ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']
        : ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];
    $label = $lang === 'en' ? $months[$month - 1] . ' ' . $day : $day . ' ' . $months[$month - 1];
    $today = (new DateTime('now', new DateTimeZone('Europe/Rome')))->format('m-d') === $birth;
    return [$label, $today];
}

/** La riga con luogo, ora locale e compleanno (e i pronomi, se stanno qui); stringa vuota se non c'e' niente. */
function profile_card_facts_html(array $card, string $lang, bool $pronouns = false): string
{
    $en = $lang === 'en';
    $html = $pronouns && $card['pronouns'] !== ''
        ? '<span class="profile-fact profile-fact--pronouns"><i class="fa-solid fa-user" aria-hidden="true"></i><span>' . profile_h($card['pronouns']) . '</span></span>' : '';
    if ($card['place'] !== '') {
        $html .= '<span class="profile-fact"><i class="fa-solid fa-location-dot" aria-hidden="true"></i><span>' . profile_h($card['place']) . '</span></span>';
    }
    if ($card['tz'] !== '') {
        $now = new DateTime('now', new DateTimeZone($card['tz']));
        $hour = (int)$now->format('G');
        $city = profile_card_city($card['tz'], $lang);
        $html .= '<span class="profile-fact profile-fact--time" data-local-time="' . profile_h($card['tz']) . '" data-city="' . profile_h($city) . '" title="' . profile_h(($en ? 'Local time in ' : 'Ora locale di ') . $city) . '">'
            . '<i class="fa-solid ' . ($hour >= 7 && $hour < 19 ? 'fa-sun' : 'fa-moon') . '" aria-hidden="true"></i>'
            . '<time>' . $now->format('H:i') . '</time></span>';
    }
    [$birthday, $today] = profile_card_birthday($card['birth'], $lang);
    if ($birthday !== '') {
        $html .= '<span class="profile-fact' . ($today ? ' is-today' : '') . '"><i class="fa-solid fa-cake-candles" aria-hidden="true"></i><span>'
            . profile_h($today ? ($en ? 'Birthday today' : 'Oggi compie gli anni') : $birthday) . '</span></span>';
    }
    return $html === '' ? '' : '<div class="profile-facts" data-part="facts">' . $html . '</div>';
}

/** Il pensiero accanto alla foto. */
function profile_card_thought_html(array $card, string $size = ''): string
{
    if ($card['thought'] === '') {
        return '';
    }
    return '<div class="profile-thought" role="note"' . ($size !== '' ? ' style="' . $size . '"' : '') . '><span>' . profile_h($card['thought']) . '</span></div>';
}

/**
 * Quanto tempo fa, nella lingua della pagina. profile_time_ago() scrive in
 * inglese e la usano anche altre pagine: qui serve solo alla card.
 */
function profile_card_ago(?string $datetime, string $lang): string
{
    if (!$datetime) {
        return '';
    }
    try {
        $date = new DateTime($datetime, new DateTimeZone('UTC'));
    } catch (Throwable $e) {
        return '';
    }
    $en = $lang === 'en';
    $diff = max(0, time() - $date->getTimestamp());
    $unit = static function (int $n, array $it, array $enNames) use ($en): string {
        $name = ($en ? $enNames : $it)[$n === 1 ? 0 : 1];
        return $en ? $n . ' ' . $name . ' ago' : $n . ' ' . $name . ' fa';
    };
    if ($diff < 60) return $en ? 'just now' : 'poco fa';
    if ($diff < 3600) return $unit((int)floor($diff / 60), ['minuto', 'minuti'], ['minute', 'minutes']);
    if ($diff < 86400) return $unit((int)floor($diff / 3600), ['ora', 'ore'], ['hour', 'hours']);
    if ($diff < 172800) return $en ? 'yesterday' : 'ieri';
    if ($diff < 604800) return $unit((int)floor($diff / 86400), ['giorno', 'giorni'], ['day', 'days']);
    if ($diff < 2592000) return $unit((int)floor($diff / 604800), ['settimana', 'settimane'], ['week', 'weeks']);
    return profile_card_month($datetime, $lang);
}

/** «gen 2024»: il giorno preciso va nel suggerimento. */
function profile_card_month(?string $datetime, string $lang): string
{
    $time = $datetime ? strtotime($datetime) : false;
    if (!$time) {
        return '';
    }
    $months = $lang === 'en'
        ? ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
        : ['gen', 'feb', 'mar', 'apr', 'mag', 'giu', 'lug', 'ago', 'set', 'ott', 'nov', 'dic'];
    return $months[(int)date('n', $time) - 1] . ' ' . date('Y', $time);
}
