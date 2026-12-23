<?php
/**
 * L'attivita' di Discord sulla card del profilo: qui si disegna, i dati li
 * prende includes/discord_status.php. Il server ha il suo riquadro in
 * includes/profile_card.php, con le stesse righe.
 *
 * Quattro aspetti (`dc` in profile_card_json):
 *   turn  una alla volta: scorrono da sole, il filo sotto il nome fa da segnatempo
 *   list  tutte in elenco
 *   hero  una grande, le altre in piccolo da toccare
 *   mini  una riga sola
 *
 * Gli stili sono in assets/css/profile-parts.css (`.dw`); scorrimento, tocchi e
 * tempi in assets/js/profile.js. Le scritte dei tempi le fanno in due,
 * discord_time() qui e discordTime() la': devono dire le stesse cose.
 */

require_once __DIR__ . '/profile_card.php';

/** Quante attivita' mostra ogni aspetto. */
const DISCORD_WIDGET_MAX = ['turn' => 5, 'list' => 3, 'hero' => 4, 'mini' => 3];

/** App che Discord segna come giochi ma non lo sono. */
const DISCORD_APPS = [
    'tool' => '~^(adobe |photoshop|premiere|after effects|illustrator|lightroom|visual studio|vs ?code|vscodium|code$|cursor$|windsurf$|zed$|neovim|vim$|sublime text|notepad\+\+|jetbrains|intellij|pycharm|webstorm|phpstorm|clion|rider$|android studio|xcode|figma|blender|davinci resolve|capcut|unity$|unity editor|unreal editor|godot|obs studio|fl studio|ableton|cinema 4d|clip studio|krita|aseprite|notion|obsidian$|microsoft (word|excel|powerpoint))~iu',
    'music' => '~^(youtube music|apple music|cider|tidal|deezer|soundcloud|amazon music|foobar2000|musicbee)~iu',
    'watch' => '~^(netflix|crunchyroll|youtube$|prime video|disney\+|disney plus|twitch$|plex|stremio|jellyfin|vlc|animeunity|aniworld)~iu',
];

const DISCORD_ICONS = [
    'game' => 'gamepad', 'tool' => 'code', 'site' => 'globe', 'music' => 'music',
    'watch' => 'tv', 'live' => 'tower-broadcast', 'race' => 'trophy',
];

/** I simboli dello stato, in un riquadro di 12: la forma dice la stessa cosa del colore. */
const DISCORD_DOTS = [
    'online' => 'M6 0a6 6 0 1 0 0 12A6 6 0 0 0 6 0Z',
    'dnd' => 'M6 0a6 6 0 1 0 0 12A6 6 0 0 0 6 0ZM3.1 4.7h5.8a1.3 1.3 0 0 1 0 2.6H3.1a1.3 1.3 0 0 1 0-2.6Z',
    'offline' => 'M6 0a6 6 0 1 0 0 12A6 6 0 0 0 6 0ZM6 3a3 3 0 1 1 0 6 3 3 0 0 1 0-6Z',
    'idle' => 'M6.364.011A6 6 0 1 1 .011 6.364 4.5 4.5 0 0 0 6.364.011Z',
    'mobile' => 'M3.4 0h5.2C9.4 0 10 .6 10 1.4v9.2c0 .8-.6 1.4-1.4 1.4H3.4C2.6 12 2 11.4 2 10.6V1.4C2 .6 2.6 0 3.4 0Zm.3 1.8v6.6h4.6V1.8H3.7ZM6 9.3a.9.9 0 1 0 0 1.8.9.9 0 0 0 0-1.8Z',
    'live' => 'M6 0a6 6 0 1 0 0 12A6 6 0 0 0 6 0ZM4.6 3.5v5L8.8 6 4.6 3.5Z',
];

function discord_h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/** [it, en] => la voce nella lingua di chi guarda. */
function discord_label(array $pair, bool $en): string
{
    return $pair[$en ? 1 : 0];
}

function discord_status_label(string $status, bool $en): string
{
    return discord_label([
        'online' => ['Online', 'Online'],
        'mobile' => ['Online dal telefono', 'Online on mobile'],
        'live' => ['In diretta', 'Live'],
        'idle' => ['Assente', 'Away'],
        'dnd' => ['Non disturbare', 'Do Not Disturb'],
    ][$status] ?? ['Offline', 'Offline'], $en);
}

/** «Sta giocando», «Ascolta su Spotify». */
function discord_verb(string $kind, string $on, bool $en): string
{
    if ($on !== '') {
        $verb = ['music' => ['Ascolta su', 'Listening on'], 'watch' => ['Guarda su', 'Watching on'], 'live' => ['In diretta su', 'Live on']][$kind] ?? null;
        if ($verb) {
            return discord_label($verb, $en) . ' ' . $on;
        }
    }
    return discord_label([
        'tool' => ['Sta usando', 'Using'],
        'site' => ['Sta visitando', 'Browsing'],
        'music' => ['Sta ascoltando', 'Listening'],
        'watch' => ['Sta guardando', 'Watching'],
        'live' => ['In diretta', 'Live'],
        'race' => ['In gara', 'Competing'],
    ][$kind] ?? ['Sta giocando', 'Playing'], $en);
}

/** Un tempo in secondi come lo scrive un orologio: 3:07, 1:02:45. */
function discord_clock(int $seconds): string
{
    $seconds = max(0, $seconds);
    return $seconds >= 3600
        ? sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60)
        : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
}

/**
 * Il tempo di un'attivita', come lo direbbe una persona.
 *   at     a che punto e' il brano: 1:23
 *   short  4 min, 10 h
 *   since  da 4 min, da 1 h 12 min
 *   brief  da 4 min, da 1 h
 * Senza un inizio ma con una fine dice quanto manca.
 */
function discord_time(string $mode, int $start, int $end, bool $en, ?int $now = null): string
{
    $now ??= time();
    if ($mode === 'at') {
        return discord_clock(min(max(0, $now - $start), $end - $start));
    }
    $left = !$start && $end;
    if (!$start && $end <= $now) {
        return '';
    }
    $minutes = intdiv(max(0, $left ? $end - $now : $now - $start), 60);
    if ($minutes < 1) {
        return $left
            ? ($en ? 'ending now' : 'sta per finire')
            : ($mode === 'short' ? ($en ? 'now' : 'ora') : ($en ? 'just now' : 'da poco'));
    }
    $hours = intdiv($minutes, 60);
    if ($hours >= 48) {
        $days = intdiv($hours, 24);
        $text = $mode === 'short' ? $days . ($en ? ' d' : ' g') : $days . ($en ? ' days' : ' giorni');
    } elseif ($hours) {
        $text = $hours . ' h' . ($mode === 'since' && $minutes % 60 ? ' ' . $minutes % 60 . ' min' : '');
    } else {
        $text = $minutes . ' min';
    }
    if ($left) {
        return $en ? $text . ' left' : 'ancora ' . $text;
    }
    return $mode === 'short' ? $text : ($en ? 'for ' : 'da ') . $text;
}

function discord_avatar_url(array $user): string
{
    $id = (string)($user['id'] ?? '0');
    $avatar = (string)($user['avatar'] ?? '');
    if ($avatar !== '') {
        return 'https://cdn.discordapp.com/avatars/' . rawurlencode($id) . '/' . rawurlencode($avatar) . (str_starts_with($avatar, 'a_') ? '.gif' : '.png') . '?size=128';
    }
    return 'https://cdn.discordapp.com/embed/avatars/' . ((int)substr($id, -1) % 5) . '.png';
}

/** L'immagine di un'attivita', '' se non c'e' o se non si sa dove sta. */
function discord_image_url(string $image, string $appId): string
{
    if (preg_match('~^https?://~i', $image)) {
        return $image;
    }
    if (str_starts_with($image, 'spotify:')) {
        return 'https://i.scdn.co/image/' . rawurlencode(substr($image, 8));
    }
    if (str_starts_with($image, 'mp:')) {
        return 'https://media.discordapp.net/' . substr($image, 3);
    }
    if ($image === '' || $appId === '' || str_contains($image, ':')) {
        return '';
    }
    return 'https://cdn.discordapp.com/app-assets/' . rawurlencode($appId) . '/' . rawurlencode($image) . '.png';
}

/** Un'attivita' come arriva da Discord, ridotta a quello che si mostra. */
function discord_activity(array $raw): array
{
    $text = static fn($value): string => trim((string)(is_scalar($value) ? $value : ''));
    $assets = is_array($raw['assets'] ?? null) ? $raw['assets'] : [];
    $times = is_array($raw['timestamps'] ?? null) ? $raw['timestamps'] : [];
    $name = $text($raw['name'] ?? '');
    $details = $text($raw['details'] ?? '');
    $state = $text($raw['state'] ?? '');
    $large = $text($assets['large_image'] ?? '');

    $kind = [1 => 'live', 2 => 'music', 3 => 'watch', 5 => 'race'][(int)($raw['type'] ?? 0)] ?? '';
    if ($kind === '') {
        // Un sito lo racconta PreMiD, l'estensione del browser.
        $kind = str_starts_with($text($assets['large_text'] ?? ''), 'PreMiD') || str_contains($large, 'PreMiD') ? 'site' : 'game';
        foreach (DISCORD_APPS as $what => $names) {
            if (preg_match($names, $name)) {
                $kind = $what;
                break;
            }
        }
    }

    // Di un brano, di un video e di una diretta conta il titolo; dei giochi il gioco.
    $on = '';
    $title = $name;
    if ($details !== '' && in_array($kind, ['music', 'watch', 'live'], true)) {
        [$on, $title, $details] = [$name, $details, ''];
    }

    $seconds = static fn(string $key): int => (int)((float)(is_scalar($times[$key] ?? null) ? $times[$key] : 0) / 1000);
    $app = $text($raw['application_id'] ?? '');
    return [
        'kind' => $kind,
        'title' => $title !== '' ? $title : 'Discord',
        'on' => $on,
        'details' => $details,
        'state' => $state,
        'img' => discord_image_url($large, $app),
        'mini' => discord_image_url($text($assets['small_image'] ?? ''), $app),
        'start' => $seconds('start'),
        'end' => $seconds('end'),
    ];
}

/** Ha un inizio e una fine: si sa a che punto e'. */
function discord_has_bar(array $a): bool
{
    return $a['start'] > 0 && $a['end'] > $a['start'];
}

function discord_when(array $a): string
{
    return ' data-start="' . $a['start'] . '" data-end="' . $a['end'] . '"';
}

function discord_time_html(string $mode, array $a, bool $en, string $tag = 'span', string $class = ''): string
{
    if (!$a['start'] && !$a['end']) {
        return '';
    }
    $text = discord_time($mode, $a['start'], $a['end'], $en);
    return "<{$tag}" . ($class !== '' ? ' class="' . $class . '"' : '') . ' data-dw-time="' . $mode . '">' . discord_h($text) . "</{$tag}>";
}

function discord_bar_html(array $a): string
{
    $part = min(1, max(0, (time() - $a['start']) / ($a['end'] - $a['start'])));
    return '<span class="dw-bar" aria-hidden="true"><span style="--p: ' . number_format($part, 4, '.', '') . '"></span></span>';
}

function discord_art_html(array $a, string $class = '', bool $mini = false): string
{
    $icon = DISCORD_ICONS[$a['kind']];
    return '<span class="dw-art' . $class . '" data-icon="' . $icon . '">'
        . ($a['img'] !== '' ? '<img src="' . discord_h($a['img']) . '" alt="" loading="lazy">' : '<i class="fa-solid fa-' . $icon . '" aria-hidden="true"></i>')
        . ($mini && $a['mini'] !== '' && $a['img'] !== '' ? '<img class="dw-mini" src="' . discord_h($a['mini']) . '" alt="" loading="lazy">' : '')
        . '</span>';
}

/** Chi e': foto con lo stato, e i testi accanto. */
function discord_face_html(array $u, bool $en): string
{
    return '<span class="dw-face"><img src="' . discord_h($u['avatar']) . '" alt="" loading="lazy">'
        . '<svg class="dw-dot is-' . $u['status'] . '" viewBox="0 0 12 12" role="img" aria-label="' . discord_h(discord_status_label($u['status'], $en)) . '"><path fill-rule="evenodd" d="' . DISCORD_DOTS[$u['status']] . '"/></svg></span>';
}

function discord_text_html(string $title, string $small, string $class = ''): string
{
    return '<span class="dw-text"><b>' . discord_h($title) . '</b><small' . ($class !== '' ? ' class="' . $class . '"' : '') . '>' . $small . '</small></span>';
}

function discord_link_attrs(array $u, string $class): string
{
    return ' class="' . $class . '" href="https://discord.com/users/' . rawurlencode($u['id']) . '" target="_blank" rel="noopener noreferrer"';
}

/** La riga con la persona: tutta quanta porta al suo profilo Discord. */
function discord_who_html(array $u, bool $en): string
{
    return '<a' . discord_link_attrs($u, 'dw-row') . '>' . discord_face_html($u, $en) . discord_text_html($u['name'], discord_h($u['note'])) . '<i class="fa-brands fa-discord dw-logo" aria-hidden="true"></i></a>';
}

/** Una riga dell'elenco. */
function discord_row_html(array $a, bool $en, string $attrs = '', string $class = ''): string
{
    $lines = implode(' · ', array_filter([$a['details'], $a['state']], 'strlen'));
    $bar = discord_has_bar($a);
    return '<li class="dw-row' . $class . '"' . $attrs . discord_when($a) . '>'
        . discord_art_html($a)
        . discord_text_html($a['title'], discord_h($lines !== '' ? $lines : discord_verb($a['kind'], $a['on'], $en)))
        . discord_time_html($bar ? 'at' : 'short', $a, $en, 'span', 'dw-side')
        . ($bar ? discord_bar_html($a) : '')
        . '</li>';
}

/** L'attivita' grande. */
function discord_hero_html(array $a, bool $en, string $attrs, string $class): string
{
    $small = static fn(string $line): string => $line !== '' ? '<small>' . discord_h($line) . '</small>' : '';
    return '<div class="dw-hero' . $class . '"' . $attrs . discord_when($a) . '>' . discord_art_html($a, '', true)
        . '<div class="dw-text"><small class="dw-verb">' . discord_h(discord_verb($a['kind'], $a['on'], $en)) . '</small><b>' . discord_h($a['title']) . '</b>'
        . $small($a['details']) . $small($a['state'])
        . (discord_has_bar($a)
            ? discord_bar_html($a) . '<span class="dw-times">' . discord_time_html('at', $a, $en) . '<span>' . discord_clock($a['end'] - $a['start']) . '</span></span>'
            : discord_time_html('since', $a, $en, 'small'))
        . '</div></div>';
}

/** Il riquadro intero, o '' se di quella persona non si sa niente. */
function discord_widget_html(?array $payload, string $look, bool $en): string
{
    $user = is_array($payload['discord_user'] ?? null) ? $payload['discord_user'] : [];
    if (empty($user['id'])) {
        return '';
    }

    $note = '';
    $acts = [];
    foreach (is_array($payload['activities'] ?? null) ? $payload['activities'] : [] as $raw) {
        if (!is_array($raw)) {
            continue;
        }
        if ((int)($raw['type'] ?? 0) === 4) {
            $note = trim((string)($raw['state'] ?? ''));
        } else {
            $acts[] = discord_activity($raw);
        }
    }

    $status = (string)($payload['discord_status'] ?? '');
    $status = in_array($status, ['online', 'idle', 'dnd'], true) ? $status : 'offline';
    if (in_array('live', array_column($acts, 'kind'), true)) {
        $status = 'live';
    } elseif ($status === 'online' && !empty($payload['active_on_discord_mobile']) && empty($payload['active_on_discord_desktop']) && empty($payload['active_on_discord_web'])) {
        $status = 'mobile';
    }

    $u = [
        'id' => (string)$user['id'],
        'name' => trim((string)($user['global_name'] ?? '')) ?: (string)($user['username'] ?? 'Discord'),
        'avatar' => discord_avatar_url($user),
        'status' => $status,
        'note' => $note !== '' ? $note : discord_status_label($status, $en),
    ];

    $acts = array_slice($acts, 0, DISCORD_WIDGET_MAX[$look]);
    // Una cosa sola non ha niente da scorrere: e' un elenco.
    $shape = !$acts ? 'who' : ($look === 'turn' && count($acts) < 2 ? 'list' : $look);
    $key = static fn(array $a): string => ' data-dw-item="' . substr(md5($a['kind'] . $a['title'] . $a['on']), 0, 8) . '"';

    switch ($shape) {
        case 'who':
            $html = discord_who_html($u, $en);
            break;

        case 'turn':
            $ticks = $rows = '';
            foreach ($acts as $i => $a) {
                $ticks .= '<button type="button"' . ($i ? '' : ' class="is-on"') . ' data-dw-go="' . $i . '" aria-label="' . discord_h($a['title']) . '"><span></span></button>';
                $rows .= discord_row_html($a, $en, $key($a), $i ? '' : ' is-on');
            }
            $html = discord_who_html($u, $en) . '<div class="dw-ticks">' . $ticks . '</div><ul class="dw-stage">' . $rows . '</ul>';
            break;

        case 'hero':
            $heroes = $more = '';
            foreach ($acts as $i => $a) {
                $heroes .= discord_hero_html($a, $en, $key($a), $i ? '' : ' is-on');
                $more .= '<button type="button" data-dw-go="' . $i . '" title="' . discord_h($a['title']) . '" aria-label="' . discord_h($a['title']) . '"' . ($i ? '' : ' hidden') . '>' . discord_art_html($a) . '</button>';
            }
            $html = '<div class="dw-stage">' . $heroes . '</div><div class="dw-row"><a' . discord_link_attrs($u, 'dw-link') . '>' . discord_face_html($u, $en) . discord_text_html($u['name'], discord_h($u['note'])) . '</a>'
                . (count($acts) > 1 ? '<span class="dw-more">' . $more . '</span>' : '<i class="fa-brands fa-discord dw-logo" aria-hidden="true"></i>') . '</div>';
            break;

        case 'mini':
            $a = $acts[0];
            $lines = implode(' · ', array_filter([$a['details'], $a['state']], 'strlen'));
            $song = $a['kind'] === 'music' && $lines !== '';
            $small = $song ? discord_h($lines) : '<span>' . discord_h(discord_verb($a['kind'], '', $en)) . '</span> ' . (discord_has_bar($a) ? '' : discord_time_html('brief', $a, $en));
            $stack = '';
            foreach ($acts as $i => $x) {
                $stack .= discord_art_html($x, $i ? '' : ' is-main');
            }
            $html = '<a' . discord_link_attrs($u, 'dw-row') . discord_when($a) . ' title="' . discord_h($u['name']) . '">' . discord_face_html($u, $en) . discord_text_html($a['title'], $small, $song ? '' : 'dw-fit') . '<span class="dw-stack">' . $stack . '</span></a>';
            break;

        default:
            $rows = '';
            foreach ($acts as $a) {
                $rows .= discord_row_html($a, $en);
            }
            $html = discord_who_html($u, $en) . '<ul class="dw-list">' . $rows . '</ul>';
    }

    // I tempi cambiano sempre: la firma dice se e' cambiato altro (profile.js).
    $sign = md5(json_encode([$look, $u, array_map(static fn(array $a): array => array_diff_key($a, ['start' => 0, 'end' => 0]) + ['bar' => discord_has_bar($a), 'timed' => $a['start'] || $a['end']], $acts)], JSON_PARTIAL_OUTPUT_ON_ERROR));
    return '<div class="dw dw--' . $shape . '" data-sign="' . $sign . '">' . $html . '</div>';
}
