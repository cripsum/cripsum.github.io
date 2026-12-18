<?php

declare(strict_types=1);

/**
 * Cripsum™ — API GoonLand 2.0: Goon Generator
 *  GET  ?action=batch&category=sfw_waifu&count=5  -> batch immagini multi-provider
 *  POST ?action=click                             -> incremento rate-limited clickgoon + Top 10
 *  GET  ?action=download&url=...                  -> download proxy sicuro via cURL
 */

require_once __DIR__ . '/../../includes/goonland/bootstrap.php';
require_once __DIR__ . '/../../includes/goonland/providers.php';
require_once __DIR__ . '/../../includes/goonland_board.php';

$lang = gl_lang();
$isEn = $lang === 'en';
$userId = gl_require_access($mysqli, true, $lang);

$action = strtolower(trim((string)($_GET['action'] ?? 'batch')));

if ($action === 'download') {
    if (function_exists('cripsum_release_session')) {
        cripsum_release_session();
    }
    $url = trim((string)($_GET['url'] ?? ''));
    if (preg_match('#^/api/goonland/img\.php\?u=([A-Za-z0-9_-]+)$#', $url, $m)) {
        $b64 = strtr($m[1], '-_', '+/');
        $pad = strlen($b64) % 4;
        if ($pad > 0) {
            $b64 .= str_repeat('=', 4 - $pad);
        }
        $dec = base64_decode($b64, true);
        if (is_string($dec)) {
            $url = trim($dec);
        }
    }
    if ($url === '' || !gl_host_allowed($url)) {
        http_response_code(403);
        exit('Invalid image host');
    }

    $dlHost = strtolower((string)(parse_url($url, PHP_URL_HOST) ?: ''));
    $dlHeaders = ['Accept: image/*,*/*;q=0.8'];
    if (str_contains($dlHost, 'yande.re')) {
        $dlHeaders[] = 'Referer: https://yande.re/';
    } elseif (str_contains($dlHost, 'konachan.')) {
        $dlHeaders[] = 'Referer: https://konachan.com/';
    } elseif (str_contains($dlHost, 'donmai.us')) {
        $dlHeaders[] = 'Referer: https://danbooru.donmai.us/';
    }

    $res = gl_http_request($url, [
        'timeout' => 14,
        'headers' => $dlHeaders,
    ]);
    if (!$res['ok'] || $res['body'] === '' || strlen($res['body']) > 16 * 1024 * 1024) {
        http_response_code(404);
        exit('Image unavailable');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->buffer($res['body']);
    $extMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
    ];
    if (!isset($extMap[$mime])) {
        http_response_code(415);
        exit('Unsupported format');
    }

    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="goonland_' . substr(md5($url), 0, 8) . '.' . $extMap[$mime] . '"');
    header('Content-Length: ' . strlen($res['body']));
    header('X-Content-Type-Options: nosniff');
    echo $res['body'];
    exit;
}

if ($action === 'click') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        gl_json(['ok' => false, 'error' => 'Method not allowed'], 405);
    }

    // Rate-limit anti-cheat in sessione: max 1 click ogni 1.2s
    $now = microtime(true);
    $last = (float)($_SESSION['gl_last_click_at'] ?? 0.0);
    if (($now - $last) >= 1.15) {
        $_SESSION['gl_last_click_at'] = $now;
        $up = $mysqli->prepare('UPDATE utenti SET clickgoon = COALESCE(clickgoon, 0) + 1 WHERE id = ?');
        if ($up) {
            $up->bind_param('i', $userId);
            $up->execute();
            $up->close();
        }
        // anche giorno per giorno, per il Rewind (il totale qui sopra non ha date)
        require_once __DIR__ . '/../../includes/stats_tracker.php';
        stats_track($mysqli, $userId, 'goon_clicks');
    }

    $myClicks = 0;
    $st = $mysqli->prepare('SELECT COALESCE(clickgoon, 0) FROM utenti WHERE id = ? LIMIT 1');
    if ($st) {
        $st->bind_param('i', $userId);
        $st->execute();
        $myClicks = (int)($st->get_result()->fetch_row()[0] ?? 0);
        $st->close();
    }

    $top = goon_top_gooners($mysqli, 10);
    gl_json([
        'ok' => true,
        'my_clicks' => $myClicks,
        'top' => array_map(static fn (array $r): array => [
            'id' => (int)$r['id'],
            'username' => (string)$r['username'],
            'clicks' => (int)$r['clickgoon'],
            'avatar' => '/includes/get_pfp.php?id=' . (int)$r['id'] . '&size=96',
            'cosm' => $r['cosm'] ?? null,
        ], $top),
    ]);
}

// Default: batch di immagini
if (function_exists('cripsum_release_session')) {
    cripsum_release_session();
}

$category = strtolower(trim((string)($_GET['category'] ?? 'sfw_waifu')));
$count = max(1, min(10, (int)($_GET['count'] ?? 5)));

$cats = gl_generator_categories();
if (!isset($cats[$category])) {
    gl_json(['ok' => false, 'error' => $isEn ? 'Invalid category.' : 'Categoria non valida.'], 400);
}

$items = gl_generate_batch($category, $count);
if (!$items) {
    gl_json([
        'ok' => false,
        'error' => $isEn ? 'No image providers responded right now. Try again.' : 'Nessuna fonte immagini ha risposto ora. Riprova tra un attimo.',
    ], 502);
}

gl_json([
    'ok' => true,
    'category' => $category,
    'items' => $items,
]);
