<?php
if (!defined('CRIPSUM_OG_LOADED')) {
    define('CRIPSUM_OG_LOADED', true);
}

/**
 * Anteprime dei link, Twitter Card e tag per i motori di ricerca.
 *
 * I testi di ogni pagina stanno in includes/og/registry.php; qui si mettono
 * insieme con quello che la pagina dice di suo e si stampano. A chiamare
 * tutto e' includes/head-import.php.
 */
require_once __DIR__ . '/og/route.php';
require_once __DIR__ . '/og/crawler.php';

/**
 * L'immagine che esce quando una pagina non ne ha una sua.
 *
 * Discord, WhatsApp e gli altri tengono in memoria l'anteprima per indirizzo:
 * ogni volta che si cambia il file va alzato il numero in coda, altrimenti
 * continuano a mostrare quella vecchia. Lo stesso indirizzo e' scritto a mano
 * in index.html, che e' una pagina ferma: va alzato anche li'.
 */
const CRIPSUM_OG_DEFAULT_IMAGE = '/img/og-default.jpg?v=2';

function cripsum_og_h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function cripsum_og_site_url(): string
{
    return 'https://cripsum.com';
}

function cripsum_og_abs(?string $url): string
{
    $url = trim((string)$url);
    if ($url === '') {
        return cripsum_og_site_url() . CRIPSUM_OG_DEFAULT_IMAGE;
    }

    if (preg_match('/^https?:\/\//i', $url)) {
        return $url;
    }

    if (str_starts_with($url, '//')) {
        return 'https:' . $url;
    }

    if (str_starts_with($url, '/')) {
        return cripsum_og_site_url() . $url;
    }

    return cripsum_og_site_url() . '/' . ltrim($url, '/');
}

/** L'indirizzo chiesto, senza query: li' dentro possono esserci token (verifica email, nuova password). */
function cripsum_og_current_url(): string
{
    $path = cripsum_og_request_path();
    if (function_exists('cripsum_site') && cripsum_site() === 'bio') {
        return cripsum_bio_url($path);
    }

    return cripsum_og_site_url() . $path;
}

function cripsum_og_trim(string $text, int $max = 180): string
{
    $text = trim(preg_replace('/\s+/u', ' ', $text));
    if ($text === '') return '';

    if (mb_strlen($text, 'UTF-8') <= $max) {
        return $text;
    }

    return rtrim(mb_substr($text, 0, $max - 1, 'UTF-8')) . '…';
}

/** Titolo e descrizione di una riga del registro, nella lingua chiesta. */
function cripsum_og_texts(array $row, string $lang): array
{
    [$title, $description] = $row[$lang] ?? $row['it'] ?? $row['en'];

    return [empty($row['raw']) ? $title . ' - Cripsum™' : $title, $description];
}

function cripsum_og_default(string $kind = 'site', ?string $lang = null): array
{
    $lang ??= cripsum_og_route()['lang'];
    $registry = cripsum_og_registry();
    $rows = ['shitpost' => 'shitpost', 'rimasto' => 'rimasti', 'profile' => 'profile'];

    // La descrizione del sito e' quella che finisce sotto al titolo quando si
    // incolla un link: deve dire cos'e' Cripsum, non ripetere il nome.
    [$title, $description] = isset($rows[$kind])
        ? cripsum_og_texts($registry[$rows[$kind]], $lang)
        : ['Cripsum™', $registry['home'][$lang][1]];

    return [
        'lang' => $lang,
        'title' => $title,
        'description' => $description,
        'image' => cripsum_og_abs(CRIPSUM_OG_DEFAULT_IMAGE),
        'url' => cripsum_og_current_url(),
        'type' => 'website',
        'image_type' => 'image/jpeg',
        'image_width' => '1200',
        'image_height' => '630',
    ];
}

function cripsum_og_table_exists(mysqli $mysqli, string $table): bool
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) return false;

    try {
        $stmt = $mysqli->prepare("
            SELECT 1
            FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE()
              AND BINARY TABLE_NAME = ?
            LIMIT 1
        ");
        if (!$stmt) return false;

        $stmt->bind_param('s', $table);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        return $exists;
    } catch (Throwable $e) {
        return false;
    }
}

function cripsum_og_column_exists(mysqli $mysqli, string $table, string $column): bool
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table) || !preg_match('/^[\p{L}\p{N}_]+$/u', $column)) {
        return false;
    }

    try {
        $stmt = $mysqli->prepare("
            SELECT 1
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
              AND BINARY COLUMN_NAME = ?
            LIMIT 1
        ");
        if (!$stmt) return false;

        $stmt->bind_param('ss', $table, $column);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        return $exists;
    } catch (Throwable $e) {
        return false;
    }
}

function cripsum_og_content(mysqli $mysqli, string $type): array
{
    $type = in_array($type, ['rimasto', 'toprimasti', 'rimasti'], true) ? 'rimasto' : 'shitpost';
    $postId = isset($_GET['post']) ? (int)$_GET['post'] : 0;

    $default = cripsum_og_default($type === 'rimasto' ? 'rimasto' : 'shitpost');

    // Un post che non c'e' o non e' approvato ha l'indirizzo della sezione.
    $section = $type === 'rimasto' ? 'rimasti' : 'shitpost';
    $default['paths'] = ['it' => '/it/' . $section, 'en' => '/en/' . $section];
    $default['url'] = cripsum_og_abs($default['paths'][$default['lang']]);

    if ($postId <= 0) {
        return $default;
    }

    if ($type === 'rimasto') {
        if (!cripsum_og_table_exists($mysqli, 'toprimasti')) return $default;

        $stmt = $mysqli->prepare("
            SELECT
                t.id,
                t.titolo,
                t.descrizione,
                t.motivazione,
                t.tipo_foto_rimasto AS media_mime,
                t.approvato,
                u.username
            FROM toprimasti t
            LEFT JOIN utenti u ON u.id = t.id_utente
            WHERE t.id = ?
            LIMIT 1
        ");
    } else {
        if (!cripsum_og_table_exists($mysqli, 'shitposts')) return $default;

        $stmt = $mysqli->prepare("
            SELECT
                s.id,
                s.titolo,
                s.descrizione,
                NULL AS motivazione,
                s.tipo_foto_shitpost AS media_mime,
                s.approvato,
                u.username
            FROM shitposts s
            LEFT JOIN utenti u ON u.id = s.id_utente
            WHERE s.id = ?
            LIMIT 1
        ");
    }

    if (!$stmt) return $default;

    $stmt->bind_param('i', $postId);
    $stmt->execute();
    $post = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$post || (int)($post['approvato'] ?? 0) !== 1) {
        return $default;
    }

    $title = trim((string)($post['titolo'] ?? ''));
    $description = trim((string)($post['descrizione'] ?? ''));

    if ($description === '' && $type === 'rimasto') {
        $description = trim((string)($post['motivazione'] ?? ''));
    }

    if ($description === '') {
        $description = $default['description'];
    }

    $username = trim((string)($post['username'] ?? ''));
    $suffix = $type === 'rimasto' ? 'Top Rimasti' : 'Shitpost';

    $mime = (string)($post['media_mime'] ?? '');
    $isVideo = str_starts_with($mime, 'video/');

    // Di un video si mostra la copertina, se chi l'ha caricato ne ha mandata una.
    $image = cripsum_og_abs('/api/content/media.php?type=' . $type . '&id=' . $postId);
    if ($isVideo) {
        $image = cripsum_og_abs(CRIPSUM_OG_DEFAULT_IMAGE);
        $table = $type === 'rimasto' ? 'toprimasti' : 'shitposts';
        if (cripsum_og_column_exists($mysqli, $table, 'anteprima')) {
            $check = $mysqli->query("SELECT 1 FROM `$table` WHERE id = " . (int)$postId . ' AND anteprima IS NOT NULL');
            if ($check && $check->num_rows > 0) {
                $image = cripsum_og_abs('/api/content/get_media.php?type=' . $type . '&id=' . $postId . '&v=poster');
            }
        }
    }

    return [
        'title' => ($title !== '' ? $title : $suffix) . ' - Cripsum™',
        'description' => cripsum_og_trim(($username !== '' ? '@' . $username . ' · ' : '') . $description, 180),
        'image' => $image,
        'url' => $default['url'] . '?post=' . $postId,
        'paths' => array_map(static fn(string $path): string => $path . '?post=' . $postId, $default['paths']),
        'type' => 'article',
        'image_type' => $isVideo ? 'image/jpeg' : ($mime ?: 'image/jpeg'),
        'image_width' => '1200',
        'image_height' => '630',
    ];
}

function cripsum_og_profile(mysqli $mysqli, ?array $profile = null, ?string $identifier = null): array
{
    $default = cripsum_og_default('profile');

    if (!$profile && $identifier) {
        if (!cripsum_og_table_exists($mysqli, 'utenti')) return $default;

        $hasDisplayName = cripsum_og_column_exists($mysqli, 'utenti', 'display_name');
        $hasBio = cripsum_og_column_exists($mysqli, 'utenti', 'bio');
        $hasVisibility = cripsum_og_column_exists($mysqli, 'utenti', 'profile_visibility');

        $select = 'id, username';
        $select .= $hasDisplayName ? ', display_name' : ", NULL AS display_name";
        $select .= $hasBio ? ', bio' : ", NULL AS bio";
        $select .= $hasVisibility ? ', profile_visibility' : ", 'public' AS profile_visibility";

        $stmt = $mysqli->prepare("SELECT $select FROM utenti WHERE username = ? LIMIT 1");
        if (!$stmt) return $default;

        $stmt->bind_param('s', $identifier);
        $stmt->execute();
        $profile = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
    }

    if (!$profile) return $default;

    $visibility = (string)($profile['profile_visibility'] ?? 'public');
    if ($visibility === 'private' || $visibility === 'logged_in') {
        return [
            'title' => 'Profilo privato - Cripsum™',
            'description' => 'Questo profilo non è pubblico.',
            'image' => cripsum_og_abs(CRIPSUM_OG_DEFAULT_IMAGE),
            'url' => cripsum_og_current_url(),
            'type' => 'profile',
            'image_type' => 'image/jpeg',
            'image_width' => '1200',
            'image_height' => '630',
        ];
    }

    $id = (int)($profile['id'] ?? 0);
    $username = trim((string)($profile['username'] ?? ''));
    $displayName = trim((string)($profile['display_name'] ?? ''));

    if ($displayName === '') {
        $displayName = $username !== '' ? $username : 'Profilo';
    }

    $bio = trim((string)($profile['bio'] ?? ''));
    if ($bio === '') {
        $bio = $username !== '' ? '@' . $username . ' su Cripsum™' : 'Profilo pubblico su Cripsum™.';
    }

    // L'indirizzo vero del profilo: bio, quando i profili vivono li' (includes/bio.php).
    $url = $username === ''
        ? cripsum_og_current_url()
        : (function_exists('cripsum_profile_url')
            ? cripsum_profile_url($profile)
            : cripsum_og_abs('/u/' . rawurlencode(strtolower($username))));

    return [
        'title' => $displayName . ' - Cripsum™',
        'description' => cripsum_og_trim($bio, 180),
        'image' => $id > 0 ? cripsum_og_abs('/includes/get_pfp.php?id=' . $id) : cripsum_og_abs(CRIPSUM_OG_DEFAULT_IMAGE),
        'url' => $url,
        'type' => 'profile',
        'image_type' => 'image/jpeg',
        'image_width' => '1200',
        'image_height' => '630',
    ];
}

/**
 * I valori finali dei tag di questa pagina, campo per campo. Dal piu' forte:
 * $ogMeta, poi $ogTitle e gli altri, poi la riga del registro, poi il
 * predefinito del sito. $page ha le chiavi meta, title, description, image,
 * url, type e paths (gli indirizzi per lingua, quando li sa solo la pagina).
 */
function cripsum_og_resolve(array $page = []): array
{
    $route = cripsum_og_route();
    $row = $route['row'];
    $meta = is_array($page['meta'] ?? null) ? $page['meta'] : [];
    $paths = $page['paths'] ?? $meta['paths'] ?? cripsum_og_paths($route);

    $og = cripsum_og_default('site', $route['lang']);
    if ($row !== null) {
        [$og['title'], $og['description']] = cripsum_og_texts($row, $route['lang']);
        $og['image'] = $row['image'] ?? $og['image'];
    }
    if (isset($paths[$route['lang']])) {
        $og['url'] = cripsum_og_abs($paths[$route['lang']]);
    }

    foreach (['title', 'description', 'image', 'url', 'type'] as $field) {
        if (!empty($page[$field])) {
            $og[$field] = (string)$page[$field];
        }
    }
    $og = array_merge($og, $meta);
    $og['description'] = cripsum_og_trim((string)$og['description']);

    $og['paths'] = $paths;
    $og['robots'] = cripsum_og_robots($row);
    $og['theme'] = ($row['theme'] ?? true) !== false;
    // Pagine fuori dal registro, private o in errore: nessun indirizzo da indicare a un motore di ricerca.
    $og['canonical'] = $row !== null && ($row['canonical'] ?? true) !== false
        && $og['robots'] === '' && (int)http_response_code() < 400;

    return $og;
}

/** Tutti i tag di una pagina: anteprima, theme-color, robots, canonical e hreflang. */
function cripsum_og_head(array $og): void
{
    cripsum_og_print($og);

    // Su Discord il theme-color e' la riga accanto all'anteprima; nel browser
    // colora la barra in alto, che deve restare del colore del fondo.
    if ($og['theme'] ?? true) {
        echo '    <meta name="theme-color" content="' . (cripsum_og_is_preview_bot() ? '#f5f5f7' : '#0a0a0b') . '">' . "\n";
    }
    if (($og['robots'] ?? '') !== '') {
        echo '    <meta name="robots" content="' . cripsum_og_h($og['robots']) . '">' . "\n";
    }
    if (empty($og['canonical'])) {
        return;
    }

    echo '    <link rel="canonical" href="' . cripsum_og_h($og['url']) . '">' . "\n";
    $paths = $og['paths'] ?? [];
    if (count($paths) > 1) {
        foreach ($paths + ['x-default' => $paths['it']] as $hreflang => $path) {
            echo '    <link rel="alternate" hreflang="' . $hreflang . '" href="' . cripsum_og_h(cripsum_og_abs($path)) . '">' . "\n";
        }
    }
}

/** Solo i tag dell'anteprima: basta a chi non passa da head-import (gli avvisi e le 404). */
function cripsum_og_print(array $og): void
{
    $og = array_merge(cripsum_og_default(), $og);
    $lang = $og['lang'] === 'en' ? 'en' : 'it';
    $locales = ['it' => 'it_IT', 'en' => 'en_US'];

    $title = cripsum_og_h($og['title']);
    $description = cripsum_og_h($og['description']);
    $image = cripsum_og_h(cripsum_og_abs($og['image']));
    $url = cripsum_og_h($og['url']);
    $type = cripsum_og_h($og['type']);
    $imageType = cripsum_og_h($og['image_type'] ?? 'image/jpeg');
    $imageWidth = cripsum_og_h($og['image_width'] ?? '1200');
    $imageHeight = cripsum_og_h($og['image_height'] ?? '630');

    echo "\n";
    echo '    <meta name="description" content="' . $description . '">' . "\n";
    echo '    <meta property="og:site_name" content="Cripsum™">' . "\n";
    echo '    <meta property="og:type" content="' . $type . '">' . "\n";
    echo '    <meta property="og:locale" content="' . $locales[$lang] . '">' . "\n";
    foreach (array_diff_key($og['paths'] ?? [], [$lang => '']) as $other => $path) {
        echo '    <meta property="og:locale:alternate" content="' . $locales[$other] . '">' . "\n";
    }
    echo '    <meta property="og:title" content="' . $title . '">' . "\n";
    echo '    <meta property="og:description" content="' . $description . '">' . "\n";
    echo '    <meta property="og:url" content="' . $url . '">' . "\n";
    echo '    <meta property="og:image" content="' . $image . '">' . "\n";
    echo '    <meta property="og:image:secure_url" content="' . $image . '">' . "\n";
    echo '    <meta property="og:image:type" content="' . $imageType . '">' . "\n";
    echo '    <meta property="og:image:width" content="' . $imageWidth . '">' . "\n";
    echo '    <meta property="og:image:height" content="' . $imageHeight . '">' . "\n";
    echo '    <meta property="og:image:alt" content="' . $title . '">' . "\n";
    echo '    <meta name="twitter:card" content="summary_large_image">' . "\n";
    echo '    <meta name="twitter:title" content="' . $title . '">' . "\n";
    echo '    <meta name="twitter:description" content="' . $description . '">' . "\n";
    echo '    <meta name="twitter:image" content="' . $image . '">' . "\n";
    echo '    <meta name="twitter:image:alt" content="' . $title . '">' . "\n";
}
