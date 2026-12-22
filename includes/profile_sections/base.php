<?php

/**
 * Le sezioni del profilo: il riquadro, il titolo e i pezzi che hanno in comune.
 *
 * Ogni sezione ha il suo file qui accanto e restituisce il suo HTML; una sezione
 * vuota restituisce ''. L'aspetto (`data-look`) cambia solo con il CSS: nel
 * layout a schermate e' assets/js/profile.js a dividere gli elementi di
 * [data-section-items] fra le copie, contandoli per posizione, e ogni copia puo'
 * avere il suo. Fanno eccezione personaggi, badge, statistiche e attivita', che
 * si mostrano una volta sola.
 *
 * $ctx, uguale per tutte (profile_sections_context):
 *   lang, premium, config   lingua, Premium del proprietario, profile_sections_config
 *   tilt, cosm              attributi dell'inclinazione e tema card dello Shop Godos
 *   block                   font, tema e variabili per i blocchi HTML
 */

require_once __DIR__ . '/../profile_items.php';

/** Icona e titolo di partenza. I blocchi liberi non ne hanno finche' non si scelgono. */
function profile_section_defaults(string $lang): array
{
    $t = static fn(string $it, string $en): string => $lang === 'en' ? $en : $it;
    return [
        'links' => ['fa-solid fa-link', $t('Link', 'Links')],
        'embeds' => ['fa-solid fa-circle-play', 'Embed'],
        'stats' => ['fa-solid fa-chart-simple', $t('Statistiche', 'Stats')],
        'projects' => ['fa-solid fa-cubes', $t('Progetti', 'Projects')],
        'blocks' => ['', ''],
        'contents' => ['fa-solid fa-film', $t('Contenuti', 'Content')],
        'fav_games' => ['fa-solid fa-gamepad', $t('Giochi preferiti', 'Favourite games')],
        'fav_watch' => ['fa-solid fa-clapperboard', $t('Anime, serie e film', 'Anime, series and films')],
        'fav_music' => ['fa-solid fa-headphones', $t('Canzoni preferite', 'Favourite songs')],
        'fav_read' => ['fa-solid fa-book-open', $t('Libri, manga e light novel', 'Books, manga and light novels')],
        'characters' => ['fa-solid fa-user-astronaut', $t('Personaggi', 'Characters')],
        'badges' => ['fa-solid fa-award', $t('Badge', 'Badges')],
        'activity' => ['fa-solid fa-bolt', $t('Attività', 'Activity')],
    ];
}

/**
 * L'aspetto scelto per una sezione. I link che non ne hanno ancora uno lo
 * prendono dal vecchio «Stile dei pulsanti link».
 */
function profile_section_look(string $key, array $config, ?string $oldLinkStyle = null): string
{
    $looks = PROFILE_SECTION_LOOKS[$key] ?? [''];
    $look = $config[$key]['look'] ?? null;
    if (is_string($look) && in_array($look, $looks, true)) return $look;
    if ($key === 'links') {
        return ['solid' => 'tiles', 'neon' => 'mono'][$oldLinkStyle] ?? 'rows';
    }
    return $looks[0];
}

/** Quello che serve a tutte le sezioni. $cosm: cardClass, cardAttrs, cardLayer di profile.php. */
function profile_sections_context(array $profile, string $lang, string $tiltAttrs, array $cosm, array $style, string $font): array
{
    $config = json_decode((string)($profile['profile_sections_config'] ?? ''), true);
    $vars = profile_style_css_vars($style);
    return [
        'lang' => $lang === 'en' ? 'en' : 'it',
        'premium' => (int)($profile['is_premium'] ?? 0) === 1,
        'config' => is_array($config) ? $config : [],
        'link_style' => (string)($profile['profile_link_style'] ?? ''),
        'tilt' => $tiltAttrs,
        'cosm' => $cosm,
        'block' => [
            'lang' => $lang === 'en' ? 'en' : 'it',
            'font' => $font,
            'theme' => $style['theme'],
            'vars' => profile_sections_frame_vars($style, $vars),
        ],
    ];
}

/** I colori del profilo per una cornice HTML, che non vede quelli della pagina. */
function profile_sections_frame_vars(array $style, array $vars): string
{
    $light = $style['theme'] === 'light';
    $text = $style['text_color'] ?? ($light ? '#111827' : '#f7f8ff');
    $dark = $style['theme'] === 'dark' && isset($vars['--c-accent-text']);
    return implode(';', [
        '--text:' . $text, '--muted:color-mix(in srgb,' . $text . ' 72%,transparent)',
        '--accent:' . $vars['--accent'], '--accent-rgb:' . $vars['--accent-rgb'], '--accent-2:' . $vars['--accent-2'],
        '--link:' . ($dark ? $text : $vars['--accent']), '--radius:' . $vars['--p-radius-item'],
    ]);
}

/** Il titolo scelto o quello di partenza (titoli e icone propri sono dei Premium). */
function profile_section_title(string $key, array $ctx): string
{
    $title = $ctx['premium'] ? trim((string)($ctx['config'][$key]['title'] ?? '')) : '';
    return $title !== '' ? $title : profile_section_defaults($ctx['lang'])[$key][1];
}

function profile_section_heading(string $key, array $ctx): string
{
    $own = $ctx['premium'] && is_array($ctx['config'][$key] ?? null) ? $ctx['config'][$key] : [];
    if (!empty($own['hidden'])) return '';
    $title = profile_section_title($key, $ctx);
    $icon = trim((string)($own['icon'] ?? '')) ?: profile_section_defaults($ctx['lang'])[$key][0];
    if ($title === '' && $icon === '') return '';
    return '<h2 class="pf-head">' . ($icon !== '' ? '<span class="pf-head__i">' . profile_render_icon($icon, '') . '</span>' : '') . '<span class="pf-head__t">' . profile_h($title) . '</span></h2>';
}

/** Il riquadro di una sezione attorno al suo contenuto. */
function profile_section_card(string $key, string $body, array $ctx, string $class = ''): string
{
    if ($body === '') return '';
    $look = isset(PROFILE_SECTION_LOOKS[$key]) ? ' data-look="' . profile_section_look($key, $ctx['config'], $ctx['link_style']) . '"' : '';
    return '<section class="bio-card pf-sec pf-sec--' . profile_h(str_replace('_', '-', $key)) . ($class !== '' ? ' ' . $class : '') . ' js-reveal js-tilt-card' . $ctx['cosm']['cardClass'] . '" ' . $ctx['tilt'] . $ctx['cosm']['cardAttrs']
        . ' data-section-type="' . profile_h($key) . '" data-section-title="' . profile_h(profile_section_title($key, $ctx)) . '"' . $look . '>'
        . $ctx['cosm']['cardLayer'] . '<div class="pf-in">' . profile_section_heading($key, $ctx) . $body . '</div></section>';
}

/** Un'immagine nella sua cornice; se non si carica resta l'icona. */
function profile_section_image(?string $url, string $icon, string $class = '', string $style = '', string $alt = ''): string
{
    $url = trim((string)$url);
    // Oltre agli indirizzi del proprietario, le immagini del sito: personaggi, badge, copertine e post.
    if ($url !== '' && !profile_is_safe_url($url, true) && !preg_match('~^/(?:img/|uploads/|api/content/media\.php\?)(?!.*\.\.)~', $url)) $url = '';
    return '<span class="pf-im' . ($class !== '' ? ' ' . $class : '') . '">'
        . ($url !== '' ? '<img src="' . profile_h($url) . '" alt="' . profile_h($alt) . '" loading="lazy" decoding="async"' . ($style !== '' ? ' style="' . profile_h($style) . '"' : '') . ' onerror="this.remove()">' : '')
        . '<i class="' . profile_h($icon) . ' pf-im__no" aria-hidden="true"></i></span>';
}

/** L'etichetta di un elemento («Nuovo»), dei Premium. */
function profile_section_tag(array $item, array $ctx): string
{
    if (!$ctx['premium'] || trim((string)($item['card_tag_text'] ?? '')) === '') return '';
    $bg = profile_style_hex($item['card_tag_bg'] ?? null);
    $fg = profile_style_hex($item['card_tag_color'] ?? null);
    $style = ($bg !== null ? '--tag-bg:' . $bg . ';' : '') . ($fg !== null ? '--tag-fg:' . $fg . ';' : ($bg !== null ? '--tag-fg:' . profile_style_contrast_text($bg) . ';' : ''));
    return ' <span class="pf-tag"' . ($style !== '' ? ' style="' . $style . '"' : '') . '>' . profile_h($item['card_tag_text']) . '</span>';
}

/** Nome, colore e icona dei siti conosciuti; null per gli altri. */
function profile_site_brand(?string $url): ?array
{
    static $sites = [
        'youtube.com' => ['YouTube', '#e0002d', 'fa-brands fa-youtube'], 'youtu.be' => ['YouTube', '#e0002d', 'fa-brands fa-youtube'],
        'tiktok.com' => ['TikTok', '#1c1c20', 'fa-brands fa-tiktok'], 'twitch.tv' => ['Twitch', '#7c3aed', 'fa-brands fa-twitch'],
        'instagram.com' => ['Instagram', '#d62976', 'fa-brands fa-instagram'], 'discord.gg' => ['Discord', '#5865f2', 'fa-brands fa-discord'],
        'discord.com' => ['Discord', '#5865f2', 'fa-brands fa-discord'], 'steamcommunity.com' => ['Steam', '#1f4e79', 'fa-brands fa-steam'],
        'steampowered.com' => ['Steam', '#1f4e79', 'fa-brands fa-steam'], 'github.com' => ['GitHub', '#30363d', 'fa-brands fa-github'],
        'gitlab.com' => ['GitLab', '#e24329', 'fa-brands fa-gitlab'], 'x.com' => ['X', '#16181c', 'fa-brands fa-x-twitter'],
        'twitter.com' => ['X', '#16181c', 'fa-brands fa-x-twitter'], 'bsky.app' => ['Bluesky', '#1185fe', 'fa-brands fa-bluesky'],
        'threads.net' => ['Threads', '#18181b', 'fa-brands fa-threads'], 'facebook.com' => ['Facebook', '#1877f2', 'fa-brands fa-facebook-f'],
        't.me' => ['Telegram', '#229ed9', 'fa-brands fa-telegram'], 'telegram.me' => ['Telegram', '#229ed9', 'fa-brands fa-telegram'],
        'wa.me' => ['WhatsApp', '#128c4b', 'fa-brands fa-whatsapp'], 'reddit.com' => ['Reddit', '#e03d00', 'fa-brands fa-reddit-alien'],
        'spotify.com' => ['Spotify', '#168d43', 'fa-brands fa-spotify'], 'soundcloud.com' => ['SoundCloud', '#e64a00', 'fa-brands fa-soundcloud'],
        'music.apple.com' => ['Apple Music', '#e11d48', 'fa-brands fa-apple'], 'bandcamp.com' => ['Bandcamp', '#1f7f96', 'fa-brands fa-bandcamp'],
        'pinterest.com' => ['Pinterest', '#c8001f', 'fa-brands fa-pinterest-p'], 'snapchat.com' => ['Snapchat', '#8a7f00', 'fa-brands fa-snapchat'],
        'linkedin.com' => ['LinkedIn', '#0a66c2', 'fa-brands fa-linkedin-in'], 'patreon.com' => ['Patreon', '#c73b2b', 'fa-brands fa-patreon'],
        'ko-fi.com' => ['Ko-fi', '#c94a47', 'fa-solid fa-mug-hot'], 'paypal.com' => ['PayPal', '#003087', 'fa-brands fa-paypal'],
        'paypal.me' => ['PayPal', '#003087', 'fa-brands fa-paypal'], 'kick.com' => ['Kick', '#1d7a10', 'fa-solid fa-video'],
        'behance.net' => ['Behance', '#0a4ecb', 'fa-brands fa-behance'], 'dribbble.com' => ['Dribbble', '#c32361', 'fa-brands fa-dribbble'],
        'deviantart.com' => ['DeviantArt', '#0a7f3f', 'fa-brands fa-deviantart'], 'itch.io' => ['itch.io', '#c9372c', 'fa-brands fa-itch-io'],
        'anilist.co' => ['AniList', '#2b5fa5', 'fa-solid fa-tv'], 'myanimelist.net' => ['MyAnimeList', '#2e51a2', 'fa-solid fa-tv'],
        'imdb.com' => ['IMDb', '#8a6d00', 'fa-solid fa-film'], 'themoviedb.org' => ['TMDB', '#0b5c7d', 'fa-solid fa-film'], 'letterboxd.com' => ['Letterboxd', '#35424d', 'fa-brands fa-letterboxd'],
        'wikipedia.org' => ['Wikipedia', '#3a3d42', 'fa-brands fa-wikipedia-w'], 'openlibrary.org' => ['Open Library', '#0f6b8f', 'fa-solid fa-book'],
        'books.google.com' => ['Google Libri', '#1a66c9', 'fa-solid fa-book'], 'deezer.com' => ['Deezer', '#7a24c9', 'fa-brands fa-deezer'],
        'last.fm' => ['Last.fm', '#b90000', 'fa-brands fa-lastfm'], 'osu.ppy.sh' => ['osu!', '#c93a78', 'fa-solid fa-circle'],
        'roblox.com' => ['Roblox', '#27292e', 'fa-solid fa-cube'], 'epicgames.com' => ['Epic Games', '#26262a', 'fa-solid fa-gamepad'],
        'chess.com' => ['Chess.com', '#4c7a2c', 'fa-solid fa-chess-pawn'], 'cripsum.com' => ['Cripsum', '#1d1d1f', 'fa-solid fa-star'],
    ];
    $host = strtolower((string)(parse_url((string)$url, PHP_URL_HOST) ?: ''));
    while ($host !== '') {
        if (isset($sites[$host])) return $sites[$host];
        $dot = strpos($host, '.');
        if ($dot === false) break;
        $host = substr($host, $dot + 1);
    }
    return null;
}

/** «youtube.com» di un indirizzo, senza www. */
function profile_site_host(?string $url): string
{
    return preg_replace('/^www\./i', '', strtolower((string)(parse_url((string)$url, PHP_URL_HOST) ?: ''))) ?? '';
}

/** I dati che il pannello di dettaglio legge al tocco (assets/profile-sections/sections.js). */
function profile_panel_data(array $data): string
{
    $data = array_filter($data, static fn($v): bool => $v !== null && $v !== '' && $v !== []);
    return ' data-pf-open="' . profile_h((string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '"';
}
