<?php

declare(strict_types=1);

/**
 * Cripsum™ — GoonLand 2.0: Motore Multi-Provider affidabile (SFW + NSFW + Personaggi).
 *
 * ZERO dipendenza da waifu.im o waifu.pics (morte/instabili).
 * Provider attivi e verificati:
 *  1. AniList GraphQL (graphql.anilist.co)  -> Personaggi anime nominati HD (Waifu / Husbando)
 *  2. Catalogo Cripsum (DB locale)          -> I 263 personaggi del sito (0ms, sempre vivo)
 *  3. Yande.re (yande.re/post.json)         -> Artwork multi-tag HD SFW & NSFW (rating:s/q/e)
 *  4. Konachan (konachan.com/post.json)     -> Artwork multi-tag HD SFW & NSFW (rating:s/q/e)
 *  5. Danbooru (danbooru.donmai.us)         -> Artwork multi-tag HD (strettamente max 2 tag!)
 *  6. Nekos.best (nekos.best/api/v2)        -> Fallback SFW ultra-rapido
 *  7. Safebooru (safebooru.org)             -> Fallback SFW multi-tag
 *  8. NekoBot (nekobot.xyz/api/image)       -> Fallback NSFW dedicato
 *
 * Include proxy inline (/api/goonland/img.php) per gli host con blocco hotlink/Referer,
 * cache su disco (/tmp) e filtro sicurezza/blocklist severo lato server.
 */

const GL_BLOCKED_TAGS = [
    'loli', 'shota', 'child', 'children', 'toddler', 'baby', 'young', 'younger',
    'underage', 'preteen', 'kindergarten', 'elementary_schooler', 'middle_schooler',
    'aged_down', 'age_regression', 'cub', 'feral', 'bestiality', 'zoophilia',
    'guro', 'gore', 'vore', 'scat', 'urine', 'snuff', 'blood', 'amputee',
    'comic', '4koma', 'manga', 'monochrome', 'sketch', 'lineart', 'animated', 'video',
];

const GL_ALLOWED_DOWNLOAD_HOSTS = [
    'yande.re',
    'konachan.com',
    'konachan.net',
    'nekos.best',
    'nekobot.xyz',
    'anilist.co',
    'myanimelist.net',
    'safebooru.org',
    'donmai.us',
];

const GL_PROXY_HOSTS = [
    'yande.re',
    'konachan.com',
    'konachan.net',
    'safebooru.org',
    'donmai.us',
];

/* ── HTTP, Proxy URL & Cache ───────────────────────────────────────────── */

function gl_proxy_url(string $url): string
{
    if ($url === '' || !str_starts_with($url, 'https://')) {
        return $url;
    }
    $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?: ''));
    foreach (GL_PROXY_HOSTS as $ph) {
        if ($host === $ph || str_ends_with($host, '.' . $ph)) {
            $b64 = rtrim(strtr(base64_encode($url), '+/', '-_'), '=');
            return '/api/goonland/img.php?u=' . $b64;
        }
    }
    return $url;
}

function gl_http_request(string $url, array $opts = []): array
{
    $method = strtoupper((string)($opts['method'] ?? 'GET'));
    $timeout = max(2, min(15, (int)($opts['timeout'] ?? 7)));
    $headers = $opts['headers'] ?? [];
    $body = $opts['body'] ?? null;

    $defaultHeaders = [
        'Accept: application/json',
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 CripsumGoonLand/2.1',
    ];
    $allHeaders = array_merge($defaultHeaders, $headers);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $curlOpts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 4,
            CURLOPT_CONNECTTIMEOUT => min(4, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => $allHeaders,
            CURLOPT_ENCODING => '',
        ];
        if ($method === 'POST') {
            $curlOpts[CURLOPT_POST] = true;
            if ($body !== null) {
                $curlOpts[CURLOPT_POSTFIELDS] = $body;
            }
        }
        curl_setopt_array($ch, $curlOpts);
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        return [
            'ok' => $raw !== false && $status >= 200 && $status < 300,
            'status' => $status,
            'body' => $raw === false ? '' : (string)$raw,
            'error' => $err,
        ];
    }

    $ctxOpts = [
        'http' => [
            'method' => $method,
            'timeout' => $timeout,
            'ignore_errors' => true,
            'header' => implode("\r\n", $allHeaders) . "\r\n",
        ],
    ];
    if ($body !== null) {
        $ctxOpts['http']['content'] = $body;
    }
    $raw = @file_get_contents($url, false, stream_context_create($ctxOpts));
    $status = 0;
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $h) {
            if (preg_match('/^HTTP\/\S+\s+(\d+)/', $h, $m)) {
                $status = (int)$m[1];
                break;
            }
        }
    }
    return [
        'ok' => $raw !== false && $status >= 200 && $status < 300,
        'status' => $status,
        'body' => $raw === false ? '' : (string)$raw,
        'error' => $raw === false ? 'stream_failed' : '',
    ];
}

function gl_cache_dir(): string
{
    $dir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'cripsum_gl2_cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function gl_cache_get(string $key, int $ttl): ?array
{
    $file = gl_cache_dir() . DIRECTORY_SEPARATOR . md5($key) . '.json';
    if (!is_file($file)) {
        return null;
    }
    $mtime = @filemtime($file);
    if (!$mtime || (time() - $mtime) > $ttl) {
        return null;
    }
    $raw = @file_get_contents($file);
    if ($raw === false) {
        return null;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

function gl_cache_set(string $key, array $data): void
{
    $file = gl_cache_dir() . DIRECTORY_SEPARATOR . md5($key) . '.json';
    @file_put_contents($file, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

/* ── Filtro Sicurezza Tag ──────────────────────────────────────────────── */

function gl_has_blocked_tag(string $tagString): bool
{
    $hay = ' ' . strtolower($tagString) . ' ';
    foreach (GL_BLOCKED_TAGS as $bad) {
        if (str_contains($hay, ' ' . $bad . ' ') || str_contains($hay, '_' . $bad) || str_contains($hay, $bad . '_')) {
            return true;
        }
    }
    return false;
}

function gl_is_valid_image_url(string $url): bool
{
    if (!str_starts_with($url, 'https://')) {
        return false;
    }
    $path = strtolower((string)(parse_url($url, PHP_URL_PATH) ?: ''));
    return (bool)preg_match('/\.(jpe?g|png|webp|gif)$/i', $path);
}

function gl_host_allowed(string $url): bool
{
    $parsed = parse_url($url);
    $scheme = strtolower((string)($parsed['scheme'] ?? ''));
    $host = strtolower((string)($parsed['host'] ?? ''));
    if ($scheme !== 'https' || $host === '') {
        return false;
    }
    foreach (GL_ALLOWED_DOWNLOAD_HOSTS as $allowed) {
        if ($host === $allowed || str_ends_with($host, '.' . $allowed)) {
            return true;
        }
    }
    return false;
}

/* ── Provider 1: Moebooru (Yande.re + Konachan) — SFW & NSFW Multi-Tag ─── */

function gl_fetch_moebooru(string $baseHost, string $tags, int $limit = 60, int $page = 1, int $cacheTtl = 600): array
{
    $cacheKey = "moe2:{$baseHost}:{$tags}:{$page}:{$limit}";
    $cached = gl_cache_get($cacheKey, $cacheTtl);
    if ($cached !== null) {
        return $cached;
    }

    $url = 'https://' . $baseHost . '/post.json?' . http_build_query([
        'tags' => $tags,
        'limit' => max(10, min(100, $limit)),
        'page' => max(1, $page),
    ]);

    $res = gl_http_request($url, ['timeout' => 7]);
    if (!$res['ok']) {
        error_log("[GoonLand2] {$baseHost} HTTP {$res['status']} {$res['error']}");
        return [];
    }

    $posts = json_decode($res['body'], true);
    if (!is_array($posts)) {
        return [];
    }

    $clean = [];
    foreach ($posts as $p) {
        if (!is_array($p)) {
            continue;
        }
        $tagStr = trim((string)($p['tags'] ?? ''));
        if ($tagStr !== '' && gl_has_blocked_tag($tagStr)) {
            continue;
        }
        $rawImg = (string)($p['sample_url'] ?? $p['file_url'] ?? '');
        $rawFull = (string)($p['file_url'] ?? $rawImg);
        if ($rawImg === '' || !gl_is_valid_image_url($rawImg)) {
            continue;
        }
        $w = (int)($p['sample_width'] ?? $p['width'] ?? 0);
        $h = (int)($p['sample_height'] ?? $p['height'] ?? 0);
        if ($w > 0 && $h > 0 && ($w < 260 || $h < 260)) {
            continue;
        }

        $id = (int)($p['id'] ?? 0);
        $rating = strtolower((string)($p['rating'] ?? 's'));
        $validFull = gl_is_valid_image_url($rawFull) ? $rawFull : $rawImg;
        $clean[] = [
            'item_key' => $baseHost . ':' . $id,
            'id' => $id,
            'image' => gl_proxy_url($rawImg),
            'full_image' => $validFull,
            'raw_image' => $rawImg,
            'tags' => $tagStr,
            'tag_list' => $tagStr !== '' ? preg_split('/\s+/', strtolower($tagStr)) : [],
            'rating' => $rating,
            'score' => (int)($p['score'] ?? 0),
            'author' => (string)($p['author'] ?? ''),
            'source' => (string)($p['source'] ?? ''),
            'post_url' => 'https://' . $baseHost . '/post/show/' . $id,
            'provider' => $baseHost,
        ];
    }

    if ($clean) {
        gl_cache_set($cacheKey, $clean);
    }
    return $clean;
}

/* ── Provider 2: Danbooru (Strettamente max 2 tag! Ottimo per Husbando & NSFW) */

function gl_fetch_danbooru(string $tags, int $limit = 60, int $page = 1, int $cacheTtl = 600): array
{
    // Danbooru anonimo accetta al massimo 2 tag per query!
    $parts = preg_split('/\s+/', trim($tags)) ?: [];
    $parts = array_slice(array_filter($parts), 0, 2);
    $safeTags = implode(' ', $parts);
    if ($safeTags === '') {
        return [];
    }

    $cacheKey = "dan2:{$safeTags}:{$page}:{$limit}";
    $cached = gl_cache_get($cacheKey, $cacheTtl);
    if ($cached !== null) {
        return $cached;
    }

    $url = 'https://danbooru.donmai.us/posts.json?' . http_build_query([
        'tags' => $safeTags,
        'limit' => max(10, min(100, $limit)),
        'page' => max(1, min(20, $page)),
    ]);

    $res = gl_http_request($url, ['timeout' => 7]);
    if (!$res['ok']) {
        error_log("[GoonLand2] danbooru HTTP {$res['status']} {$res['error']}");
        return [];
    }

    $posts = json_decode($res['body'], true);
    if (!is_array($posts)) {
        return [];
    }

    $clean = [];
    foreach ($posts as $p) {
        if (!is_array($p) || empty($p['id'])) {
            continue;
        }
        $tagStr = trim((string)($p['tag_string'] ?? ''));
        if ($tagStr !== '' && gl_has_blocked_tag($tagStr)) {
            continue;
        }
        $rawImg = (string)($p['large_file_url'] ?? $p['file_url'] ?? '');
        $rawFull = (string)($p['file_url'] ?? $rawImg);
        if ($rawImg === '' || !gl_is_valid_image_url($rawImg)) {
            continue;
        }
        $w = (int)($p['image_width'] ?? 0);
        $h = (int)($p['image_height'] ?? 0);
        if ($w > 0 && $h > 0 && ($w < 260 || $h < 260)) {
            continue;
        }

        $id = (int)$p['id'];
        $rRaw = strtolower((string)($p['rating'] ?? 'g'));
        $rating = match ($rRaw) {
            'e' => 'e',
            'q' => 'q',
            default => 's',
        };
        $charTag = trim((string)($p['tag_string_character'] ?? ''));
        $copyTag = trim((string)($p['tag_string_copyright'] ?? ''));
        $artistTag = trim((string)($p['tag_string_artist'] ?? ''));
        $validFull = gl_is_valid_image_url($rawFull) ? $rawFull : $rawImg;

        $clean[] = [
            'item_key' => 'danbooru:' . $id,
            'id' => $id,
            'image' => gl_proxy_url($rawImg),
            'full_image' => $validFull,
            'raw_image' => $rawImg,
            'tags' => $tagStr,
            'tag_list' => $tagStr !== '' ? preg_split('/\s+/', strtolower($tagStr)) : [],
            'character_tag' => $charTag,
            'copyright_tag' => $copyTag,
            'rating' => $rating,
            'score' => (int)($p['score'] ?? 0),
            'author' => $artistTag,
            'source' => (string)($p['source'] ?? ''),
            'post_url' => 'https://danbooru.donmai.us/posts/' . $id,
            'provider' => 'danbooru',
        ];
    }

    if ($clean) {
        gl_cache_set($cacheKey, $clean);
    }
    return $clean;
}

/* ── Provider 3: Safebooru (SFW Multi-Tag Fallback) ────────────────────── */

function gl_fetch_safebooru(string $tags, int $limit = 40, int $pid = 0): array
{
    $cacheKey = "safebooru2:{$tags}:{$pid}:{$limit}";
    $cached = gl_cache_get($cacheKey, 900);
    if ($cached !== null) {
        return $cached;
    }

    $url = 'https://safebooru.org/index.php?' . http_build_query([
        'page' => 'dapi',
        's' => 'post',
        'q' => 'index',
        'json' => 1,
        'limit' => max(10, min(80, $limit)),
        'pid' => max(0, $pid),
        'tags' => $tags,
    ]);

    $res = gl_http_request($url, ['timeout' => 7]);
    if (!$res['ok']) {
        return [];
    }

    $posts = json_decode($res['body'], true);
    if (!is_array($posts)) {
        return [];
    }

    $clean = [];
    foreach ($posts as $p) {
        if (!is_array($p)) {
            continue;
        }
        $tagStr = trim((string)($p['tags'] ?? ''));
        if ($tagStr !== '' && gl_has_blocked_tag($tagStr)) {
            continue;
        }
        $dir = (string)($p['directory'] ?? '');
        $imgName = (string)($p['image'] ?? '');
        if ($dir === '' || $imgName === '') {
            continue;
        }
        $rawImg = 'https://safebooru.org/images/' . rawurlencode($dir) . '/' . rawurlencode($imgName);
        if (!gl_is_valid_image_url($rawImg)) {
            continue;
        }
        $id = (int)($p['id'] ?? 0);
        $clean[] = [
            'item_key' => 'safebooru:' . $id,
            'id' => $id,
            'image' => gl_proxy_url($rawImg),
            'full_image' => $rawImg,
            'raw_image' => $rawImg,
            'tags' => $tagStr,
            'tag_list' => $tagStr !== '' ? preg_split('/\s+/', strtolower($tagStr)) : [],
            'rating' => 's',
            'score' => (int)($p['score'] ?? 0),
            'author' => '',
            'source' => '',
            'post_url' => 'https://safebooru.org/index.php?page=post&s=view&id=' . $id,
            'provider' => 'safebooru.org',
        ];
    }

    if ($clean) {
        gl_cache_set($cacheKey, $clean);
    }
    return $clean;
}

/* ── Provider 4: Nekos.best (SFW veloce) ───────────────────────────────── */

function gl_fetch_nekos_best(string $category = 'waifu', int $amount = 10): array
{
    $allowed = ['waifu', 'neko', 'kitsune', 'husbando'];
    if (!in_array($category, $allowed, true)) {
        $category = 'waifu';
    }
    $url = 'https://nekos.best/api/v2/' . $category . '?amount=' . max(1, min(20, $amount));
    $res = gl_http_request($url, ['timeout' => 6]);
    if (!$res['ok']) {
        return [];
    }
    $data = json_decode($res['body'], true);
    $results = is_array($data['results'] ?? null) ? $data['results'] : [];
    $out = [];
    foreach ($results as $r) {
        $img = (string)($r['url'] ?? '');
        if (!gl_is_valid_image_url($img)) {
            continue;
        }
        $out[] = [
            'item_key' => 'nekos:' . substr(md5($img), 0, 12),
            'image' => $img,
            'full_image' => $img,
            'raw_image' => $img,
            'tags' => $category,
            'tag_list' => [$category],
            'rating' => 's',
            'author' => (string)($r['artist_name'] ?? ''),
            'source' => (string)($r['source_url'] ?? ''),
            'post_url' => (string)($r['source_url'] ?? ''),
            'provider' => 'nekos.best',
        ];
    }
    return $out;
}

/* ── Provider 5: NekoBot (NSFW dedicato fallback) ──────────────────────── */

function gl_fetch_nekobot(string $type = 'hentai'): ?array
{
    $allowed = ['hentai', 'hneko', 'hthigh', 'hkitsune', 'boobs', 'ass', 'hass', 'hmidriff'];
    if (!in_array($type, $allowed, true)) {
        $type = 'hentai';
    }
    $res = gl_http_request('https://nekobot.xyz/api/image?type=' . rawurlencode($type), ['timeout' => 6]);
    if (!$res['ok']) {
        return null;
    }
    $data = json_decode($res['body'], true);
    $img = (string)($data['message'] ?? '');
    if (empty($data['success']) || !gl_is_valid_image_url($img)) {
        return null;
    }
    return [
        'item_key' => 'nekobot:' . substr(md5($img), 0, 12),
        'image' => $img,
        'full_image' => $img,
        'raw_image' => $img,
        'tags' => $type,
        'tag_list' => [$type],
        'rating' => 'e',
        'author' => '',
        'source' => '',
        'post_url' => '',
        'provider' => 'nekobot.xyz',
    ];
}

/* ── Provider 6: AniList GraphQL (Personaggi Nominati HD SFW) ──────────── */

function gl_fetch_anilist_characters(string $gender = 'Female', int $page = 1): array
{
    $gender = $gender === 'Male' ? 'Male' : 'Female';
    $cacheKey = "anilist:chars:{$gender}:p{$page}";
    $cached = gl_cache_get($cacheKey, 3600);
    if ($cached !== null) {
        return $cached;
    }

    $gql = 'query ($page: Int, $perPage: Int) {
        Page(page: $page, perPage: $perPage) {
            characters(sort: FAVOURITES_DESC) {
                id
                name { full }
                gender
                age
                favourites
                siteUrl
                image { large }
                media(perPage: 1, sort: POPULARITY_DESC) {
                    nodes { title { romaji english } }
                }
            }
        }
    }';

    $res = gl_http_request('https://graphql.anilist.co', [
        'method' => 'POST',
        'timeout' => 8,
        'headers' => ['Content-Type: application/json'],
        'body' => json_encode([
            'query' => $gql,
            'variables' => ['page' => max(1, min(40, $page)), 'perPage' => 50],
        ]),
    ]);

    if (!$res['ok']) {
        error_log("[GoonLand2] AniList HTTP {$res['status']} {$res['error']}");
        return [];
    }

    $json = json_decode($res['body'], true);
    $nodes = $json['data']['Page']['characters'] ?? [];
    if (!is_array($nodes)) {
        return [];
    }

    $out = [];
    foreach ($nodes as $ch) {
        if (!is_array($ch)) {
            continue;
        }
        $g = (string)($ch['gender'] ?? '');
        if (strcasecmp($g, $gender) !== 0) {
            continue;
        }
        $ageStr = trim((string)($ch['age'] ?? ''));
        if (preg_match('/^(\d{1,2})\b/', $ageStr, $am) && (int)$am[1] < 16) {
            continue;
        }
        $img = (string)($ch['image']['large'] ?? '');
        if ($img === '' || str_contains($img, 'default.jpg')) {
            continue;
        }
        $name = trim((string)($ch['name']['full'] ?? ''));
        if ($name === '') {
            continue;
        }
        $mediaNode = $ch['media']['nodes'][0]['title'] ?? [];
        $series = trim((string)($mediaNode['english'] ?: ($mediaNode['romaji'] ?? '')));

        $out[] = [
            'item_key' => 'anilist:' . (int)$ch['id'],
            'name' => $name,
            'series' => $series,
            'image' => $img,
            'full_image' => $img,
            'rating' => 'SFW',
            'favourites' => (int)($ch['favourites'] ?? 0),
            'post_url' => (string)($ch['siteUrl'] ?? ''),
            'provider' => 'AniList',
            'tags' => [],
        ];
    }

    if ($out) {
        gl_cache_set($cacheKey, $out);
    }
    return $out;
}

/* ── Provider 7: Personaggi Cripsum (DB locale, 0ms!) ──────────────────── */

function gl_fetch_cripsum_characters(mysqli $m): array
{
    $colsRes = @$m->query('SHOW COLUMNS FROM `personaggi`');
    if (!$colsRes) {
        return [];
    }
    $cols = [];
    while ($c = $colsRes->fetch_assoc()) {
        $cols[(string)$c['Field']] = true;
    }
    $colsRes->free();

    $rarCol = isset($cols['rarità']) ? 'rarità' : (isset($cols['rarita']) ? 'rarita' : null);
    $imgCol = isset($cols['img_url']) ? 'img_url' : (isset($cols['image_url']) ? 'image_url' : null);
    $catCol = isset($cols['categoria']) ? 'categoria' : null;
    $visCol = isset($cols['catalogo']) ? 'catalogo' : null;

    if (!$imgCol) {
        return [];
    }

    $sel = [
        '`id`',
        '`nome`',
        "`$imgCol` AS img_url",
        $rarCol ? "`$rarCol` AS rarita" : "'' AS rarita",
        $catCol ? "`$catCol` AS categoria" : "'' AS categoria",
    ];
    $where = $visCol ? "WHERE COALESCE(`$visCol`, 'visibile') <> 'nascosto'" : '';
    $res = @$m->query('SELECT ' . implode(', ', $sel) . " FROM `personaggi` $where ORDER BY id DESC LIMIT 350");
    if (!$res) {
        return [];
    }

    $out = [];
    while ($r = $res->fetch_assoc()) {
        $img = trim((string)($r['img_url'] ?? ''));
        if ($img === '') {
            continue;
        }
        if (!preg_match('#^(https?:)?//#i', $img) && !str_starts_with($img, '/')) {
            $img = '/img/' . ltrim($img, '/');
        }
        $rar = trim((string)($r['rarita'] ?? ''));
        $cat = trim((string)($r['categoria'] ?? ''));
        $series = implode(' · ', array_filter([$cat, $rar !== '' ? ucfirst($rar) : '']));
        $out[] = [
            'item_key' => 'cripsum:' . (int)$r['id'],
            'name' => trim((string)$r['nome']),
            'series' => $series !== '' ? $series : 'Cripsum™',
            'image' => $img,
            'full_image' => $img,
            'rating' => $rar !== '' ? strtoupper($rar) : 'CRIPSUM',
            'post_url' => '',
            'provider' => 'Cripsum™',
            'tags' => array_values(array_filter([$cat, $rar])),
        ];
    }
    $res->free();
    return $out;
}

/* ── Generatore Multi-Categoria (per Goon Generator v2) ────────────────── */

function gl_generator_categories(): array
{
    return [
        // SFW
        'sfw_waifu'     => ['it' => 'Waifu',            'en' => 'Waifu',            'desc_it' => 'Artwork anime puliti HD',     'desc_en' => 'Clean HD anime artwork',      'icon' => 'fa-heart',          'nsfw' => false, 'moe' => 'rating:s solo',            'dan' => '1girl rating:g',     'nekos' => 'waifu',    'nb' => null],
        'sfw_neko'      => ['it' => 'Neko',             'en' => 'Neko',             'desc_it' => 'Orecchie da gatto SFW',       'desc_en' => 'Catgirl anime SFW',           'icon' => 'fa-cat',            'nsfw' => false, 'moe' => 'rating:s animal_ears',     'dan' => 'cat_ears rating:g',  'nekos' => 'neko',     'nb' => null],
        'sfw_kitsune'   => ['it' => 'Kitsune / Fantasy','en' => 'Kitsune / Fantasy','desc_it' => 'Volpi, elfi e magia',         'desc_en' => 'Foxes, elves & magic',        'icon' => 'fa-wand-sparkles',  'nsfw' => false, 'moe' => 'rating:s fox_ears',        'dan' => 'fox_ears rating:g',  'nekos' => 'kitsune',  'nb' => null],
        'sfw_husbando'  => ['it' => 'Husbando',         'en' => 'Husbando',         'desc_it' => 'Personaggi maschili SFW',     'desc_en' => 'Male anime characters SFW',   'icon' => 'fa-bolt',           'nsfw' => false, 'moe' => 'rating:s male',            'dan' => '1boy rating:g',      'nekos' => 'husbando', 'nb' => null],
        // NSFW
        'nsfw_waifu'    => ['it' => 'Waifu NSFW',       'en' => 'Waifu NSFW',       'desc_it' => 'Explicit 18+ senza filtri',   'desc_en' => 'Unfiltered 18+ explicit',     'icon' => 'fa-fire',           'nsfw' => true,  'moe' => 'rating:e solo',            'dan' => '1girl rating:e',     'nekos' => null,       'nb' => 'hentai'],
        'nsfw_ecchi'    => ['it' => 'Ecchi / Soft',     'en' => 'Ecchi / Soft',     'desc_it' => 'Sensuale e provocante',       'desc_en' => 'Suggestive & spicy',          'icon' => 'fa-pepper-hot',     'nsfw' => true,  'moe' => 'rating:q solo',            'dan' => '1girl rating:q',     'nekos' => null,       'nb' => 'hthigh'],
        'nsfw_neko'     => ['it' => 'Neko NSFW',        'en' => 'Neko NSFW',        'desc_it' => 'Catgirl 18+',                 'desc_en' => 'Catgirl 18+',                 'icon' => 'fa-cat',            'nsfw' => true,  'moe' => 'rating:e animal_ears',     'dan' => 'cat_ears rating:e',  'nekos' => null,       'nb' => 'hneko'],
        'nsfw_maid'     => ['it' => 'Maid NSFW',        'en' => 'Maid NSFW',        'desc_it' => 'Maid & uniformi spicy',       'desc_en' => 'Spicy maid & uniforms',       'icon' => 'fa-mug-hot',        'nsfw' => true,  'moe' => 'rating:q maid',            'dan' => 'maid rating:q',      'nekos' => null,       'nb' => 'hentai'],
        'nsfw_goth'     => ['it' => 'Goth / Dark',      'en' => 'Goth / Dark',      'desc_it' => 'Pizzi neri e mood dark',      'desc_en' => 'Dark gothic allure',          'icon' => 'fa-moon',           'nsfw' => true,  'moe' => 'rating:q gothic',          'dan' => 'gothic rating:q',    'nekos' => null,       'nb' => 'hmidriff'],
        'nsfw_lingerie' => ['it' => 'Lingerie / Bikini','en' => 'Lingerie / Bikini','desc_it' => 'Lingerie, bikini & swimsuit', 'desc_en' => 'Lingerie & swimwear',         'icon' => 'fa-sparkles',       'nsfw' => true,  'moe' => 'rating:q lingerie',        'dan' => 'lingerie rating:q',  'nekos' => null,       'nb' => 'boobs'],
        'nsfw_husbando' => ['it' => 'Husbando NSFW',    'en' => 'Husbando NSFW',    'desc_it' => 'Artwork maschili 18+/ecchi',  'desc_en' => 'Male 18+/ecchi artwork',      'icon' => 'fa-bolt',           'nsfw' => true,  'moe' => 'rating:q male',            'dan' => '1boy rating:q',      'nekos' => null,       'nb' => null],
    ];
}

function gl_generate_batch(string $category, int $count = 6): array
{
    $cats = gl_generator_categories();
    if (!isset($cats[$category])) {
        $category = 'sfw_waifu';
    }
    $cfg = $cats[$category];
    $pool = [];

    // 1. Danbooru (veloce e super ricco, strettamente 2 tag) + Moebooru (Konachan / Yande.re)
    $page = random_int(1, 8);
    if (!empty($cfg['dan'])) {
        $danRows = gl_fetch_danbooru($cfg['dan'], 50, $page, 480);
        if (!$danRows && $page > 1) {
            $danRows = gl_fetch_danbooru($cfg['dan'], 50, 1, 480);
        }
        if ($danRows) {
            $pool = array_merge($pool, $danRows);
        }
    }

    if (count($pool) < $count * 2) {
        $hosts = random_int(0, 1) === 0 ? ['konachan.com', 'yande.re'] : ['yande.re', 'konachan.com'];
        foreach ($hosts as $host) {
            $rows = gl_fetch_moebooru($host, $cfg['moe'], 60, $page, 480);
            if (!$rows && $page > 1) {
                $rows = gl_fetch_moebooru($host, $cfg['moe'], 60, 1, 480);
            }
            if ($rows) {
                $pool = array_merge($pool, $rows);
                if (count($pool) >= $count * 3) {
                    break;
                }
            }
        }
    }

    // 2. Fallback SFW: Nekos.best + Safebooru
    if (count($pool) < $count && !$cfg['nsfw']) {
        if (!empty($cfg['nekos'])) {
            $pool = array_merge($pool, gl_fetch_nekos_best($cfg['nekos'], 14));
        }
        if (count($pool) < $count) {
            $pool = array_merge($pool, gl_fetch_safebooru('1girl solo', 30, random_int(0, 5)));
        }
    }

    // 3. Fallback NSFW: NekoBot + Danbooru/Yande.re broad
    if (count($pool) < $count && $cfg['nsfw']) {
        if ($category === 'nsfw_husbando') {
            $pool = array_merge($pool, gl_fetch_danbooru('1boy shirtless', 50, random_int(1, 5), 480));
            $pool = array_merge($pool, gl_fetch_danbooru('1boy rating:e', 50, random_int(1, 4), 480));
        } else {
            if (!empty($cfg['nb'])) {
                for ($i = 0; $i < min(4, $count); $i++) {
                    $nb = gl_fetch_nekobot($cfg['nb']);
                    if ($nb) {
                        $pool[] = $nb;
                    }
                }
            }
            if (count($pool) < $count) {
                $pool = array_merge($pool, gl_fetch_moebooru('yande.re', 'rating:q', 50, random_int(1, 5), 480));
            }
        }
    }

    if (!$pool) {
        return [];
    }

    shuffle($pool);
    $seen = [];
    $out = [];
    foreach ($pool as $item) {
        $img = (string)($item['image'] ?? '');
        if ($img === '' || isset($seen[$img])) {
            continue;
        }
        $seen[$img] = true;
        $full = (string)($item['full_image'] ?? $item['raw_image'] ?? $img);
        $prov = (string)($item['provider'] ?? 'GoonLand');
        $out[] = [
            'item_key' => $item['item_key'],
            'image' => $img,
            'full_image' => $full,
            'url' => $img,
            'full_url' => $full,
            'provider' => $prov,
            'source' => $prov,
            'post_url' => $item['post_url'] ?? '',
            'author' => $item['author'] ?? '',
            'rating' => strtoupper((string)($item['rating'] ?? 's')),
        ];
        if (count($out) >= $count) {
            break;
        }
    }
    return $out;
}

/* ── Batch Carte per Smash or Pass & Waifu Arena (fino a 128 sfidanti!) ── */

function gl_format_booru_card(array $p, string $fallbackTitle): array
{
    $tList = $p['tag_list'] ?? [];
    $charTag = trim((string)($p['character_tag'] ?? ''));
    $copyTag = trim((string)($p['copyright_tag'] ?? ''));

    $niceName = '';
    if ($charTag !== '') {
        $firstChar = explode(' ', $charTag)[0] ?? '';
        $clean = preg_replace('/_\([^)]+\)$/', '', $firstChar);
        $niceName = ucwords(str_replace('_', ' ', (string)$clean));
    }
    if (strlen($niceName) < 2) {
        $niceName = gl_extract_title_from_tags($tList, $fallbackTitle);
    }

    $series = '';
    if ($copyTag !== '') {
        $firstCopy = explode(' ', $copyTag)[0] ?? '';
        $series = ucwords(str_replace('_', ' ', $firstCopy));
    } elseif (!empty($p['author'])) {
        $series = ucwords(str_replace('_', ' ', explode(' ', (string)$p['author'])[0]));
    } else {
        $series = (string)($p['provider'] ?? '');
    }

    return [
        'item_key' => $p['item_key'],
        'name' => $niceName,
        'series' => $series,
        'image' => $p['image'],
        'full_image' => $p['full_image'],
        'rating' => strtoupper(($p['rating'] ?? 'q') === 'e' ? 'NSFW' : 'ECCHI'),
        'post_url' => $p['post_url'] ?? '',
        'provider' => $p['provider'] ?? '',
        'tags' => array_slice($tList, 0, 8),
    ];
}

function gl_pool_cards(mysqli $m, string $mode, int $count = 8, array $excludeKeys = []): array
{
    $exclude = array_fill_keys($excludeKeys, true);
    $pool = [];

    if ($mode === 'cripsum') {
        $pool = gl_fetch_cripsum_characters($m);
    } elseif ($mode === 'waifu_sfw' || $mode === 'husbando_sfw') {
        $gender = $mode === 'husbando_sfw' ? 'Male' : 'Female';
        // Quante pagine AniList servono? Ogni pagina ha ~20-25 personaggi del genere richiesto
        $pagesNeeded = $count >= 96 ? 9 : ($count >= 48 ? 6 : ($count >= 24 ? 4 : 2));
        $pageCandidates = range(1, 22);
        shuffle($pageCandidates);
        // Per bracket piccoli privilegia le prime pagine più iconiche
        if ($count <= 16) {
            $pages = [random_int(1, 5), random_int(6, 13)];
        } else {
            $pages = array_slice($pageCandidates, 0, $pagesNeeded);
        }
        foreach ($pages as $pg) {
            $pool = array_merge($pool, gl_fetch_anilist_characters($gender, $pg));
            if (count($pool) >= $count + 24) {
                break;
            }
        }
        // Extra pages se il pool non raggiunge ancora $count (es. bracket 128)
        if (count($pool) < $count) {
            for ($pg = 1; $pg <= 26 && count($pool) < $count + 16; $pg++) {
                if (in_array($pg, $pages, true)) {
                    continue;
                }
                $pool = array_merge($pool, gl_fetch_anilist_characters($gender, $pg));
            }
        }
        // Fallback Nekos.best se AniList fosse momentaneamente lento
        if (count($pool) < $count) {
            $cat = $gender === 'Male' ? 'husbando' : 'waifu';
            $loops = min(4, (int)ceil(($count - count($pool)) / 15));
            for ($l = 0; $l < $loops; $l++) {
                foreach (gl_fetch_nekos_best($cat, 20) as $nb) {
                    $pool[] = [
                        'item_key' => $nb['item_key'],
                        'name' => $nb['author'] ? 'Art by ' . $nb['author'] : ($gender === 'Male' ? 'Anime Husbando' : 'Anime Waifu'),
                        'series' => 'Anime Art',
                        'image' => $nb['image'],
                        'full_image' => $nb['full_image'],
                        'rating' => 'SFW',
                        'post_url' => $nb['post_url'],
                        'provider' => 'nekos.best',
                        'tags' => [$cat],
                    ];
                }
            }
        }
    } elseif ($mode === 'husbando_nsfw') {
        // Danbooru (2 tag max!) è la fonte #1 più affidabile per Husbando NSFW/Ecchi
        $danQueries = [
            '1boy rating:q',
            '1boy rating:e',
            '1boy shirtless',
            'muscular_male rating:q',
        ];
        shuffle($danQueries);
        $raw = [];
        $rounds = $count >= 64 ? 3 : ($count >= 24 ? 2 : 1);
        for ($r = 0; $r < $rounds; $r++) {
            foreach ($danQueries as $dq) {
                $pg = random_int(1, 8);
                $batch = gl_fetch_danbooru($dq, 75, $pg, 480);
                if (!$batch && $pg > 1) {
                    $batch = gl_fetch_danbooru($dq, 75, 1, 480);
                }
                $raw = array_merge($raw, $batch);
                if (count($raw) >= $count + 20) {
                    break 2;
                }
            }
        }
        // Supplemento Yande.re (pagina 1-2 su tag realmente popolati)
        if (count($raw) < $count) {
            $raw = array_merge(
                $raw,
                gl_fetch_moebooru('yande.re', 'rating:q male', 60, 1, 480),
                gl_fetch_moebooru('yande.re', 'rating:e yaoi', 60, 1, 480)
            );
        }
        foreach ($raw as $p) {
            $pool[] = gl_format_booru_card($p, 'Anime Husbando');
        }
    } else {
        // waifu_nsfw
        $raw = [];
        $rounds = $count >= 64 ? 3 : ($count >= 24 ? 2 : 1);
        for ($r = 0; $r < $rounds; $r++) {
            $rating = ($r % 2 === 0) ? 'rating:e' : 'rating:q';
            $pg = random_int(1, 10);
            $raw = array_merge(
                $raw,
                gl_fetch_danbooru("1girl {$rating}", 75, $pg, 480),
                gl_fetch_moebooru('konachan.com', "{$rating} solo", 75, $pg, 480),
                gl_fetch_moebooru('yande.re', "{$rating} solo", 75, $pg, 480)
            );
            if (count($raw) >= $count + 24) {
                break;
            }
        }
        foreach ($raw as $p) {
            $pool[] = gl_format_booru_card($p, 'Anime Waifu');
        }
        if (count($pool) < $count) {
            for ($i = 0; $i < 6; $i++) {
                $nb = gl_fetch_nekobot('hentai');
                if ($nb) {
                    $pool[] = [
                        'item_key' => $nb['item_key'],
                        'name' => 'NSFW Waifu',
                        'series' => 'NekoBot',
                        'image' => $nb['image'],
                        'full_image' => $nb['full_image'],
                        'rating' => 'NSFW',
                        'post_url' => '',
                        'provider' => 'nekobot.xyz',
                        'tags' => ['nsfw'],
                    ];
                }
            }
        }
    }

    shuffle($pool);
    $out = [];
    $seen = [];
    foreach ($pool as $c) {
        $k = (string)($c['item_key'] ?? '');
        if ($k === '' || isset($exclude[$k]) || isset($seen[$k])) {
            continue;
        }
        $seen[$k] = true;
        $out[] = $c;
        if (count($out) >= $count) {
            break;
        }
    }
    return $out;
}

function gl_extract_title_from_tags(array $tags, string $fallback): string
{
    $skip = array_flip([
        '1girl', '1boy', 'solo', 'breasts', 'cleavage', 'blush', 'thighhighs', 'long_hair',
        'short_hair', 'blonde_hair', 'black_hair', 'blue_hair', 'pink_hair', 'white_hair',
        'red_hair', 'brown_hair', 'purple_hair', 'silver_hair', 'green_hair', 'dress',
        'swimsuit', 'bikini', 'lingerie', 'underwear', 'panties', 'bra', 'nipples', 'nude',
        'naked', 'pussy', 'ass', 'thighs', 'skirt', 'uniform', 'school_uniform', 'maid',
        'animal_ears', 'cat_ears', 'tail', 'wings', 'horns', 'gloves', 'stockings',
        'no_bra', 'uncensored', 'censored', 'open_mouth', 'smile', 'looking_at_viewer',
        'lying', 'sitting', 'standing', 'bed', 'wet', 'sweat', 'male', 'female', 'ecchi',
        'tagme', 'highres', 'absurdres', 'commentary', 'watermark', 'translated', 'shirtless',
        'muscular', 'muscular_male', 'bare_chested', 'yaoi', 'abs', 'pectorals',
    ]);
    foreach ($tags as $t) {
        if (isset($skip[$t]) || strlen($t) < 4 || str_contains($t, ':')) {
            continue;
        }
        if (str_contains($t, '_(') || str_contains($t, '_')) {
            $clean = preg_replace('/_\([^)]+\)$/', '', $t);
            $clean = ucwords(str_replace('_', ' ', (string)$clean));
            if (strlen($clean) >= 3) {
                return $clean;
            }
        }
    }
    return $fallback;
}
