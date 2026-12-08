<?php

declare(strict_types=1);

/**
 * Cripsum™ — Proxy Immagini Inline GoonLand 2.0
 * Risolve i blocchi hotlink/Referer (es. files.yande.re, konachan, danbooru, safebooru)
 * servendo solo immagini da host whitelisted, con cache su disco in /tmp e rilascio sessione immediato.
 */

require_once __DIR__ . '/../../includes/goonland/bootstrap.php';
require_once __DIR__ . '/../../includes/goonland/providers.php';

gl_require_access($mysqli, true, gl_lang());

// Rilascia subito la sessione per consentire caricamenti paralleli di più immagini senza lock!
if (function_exists('cripsum_release_session')) {
    cripsum_release_session();
} else {
    @session_write_close();
}

$rawParam = trim((string)($_GET['u'] ?? ''));
$url = '';
if ($rawParam !== '') {
    $b64 = strtr($rawParam, '-_', '+/');
    $pad = strlen($b64) % 4;
    if ($pad > 0) {
        $b64 .= str_repeat('=', 4 - $pad);
    }
    $decoded = base64_decode($b64, true);
    if (is_string($decoded)) {
        $url = trim($decoded);
    }
} elseif (!empty($_GET['url'])) {
    $url = trim((string)$_GET['url']);
}

if ($url === '' || !gl_host_allowed($url)) {
    http_response_code(403);
    exit('Forbidden');
}

$cacheDir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'cripsum_gl2_img';
if (!is_dir($cacheDir)) {
    @mkdir($cacheDir, 0775, true);
}

$hash = md5($url);
$cacheFile = $cacheDir . DIRECTORY_SEPARATOR . $hash . '.bin';
$metaFile = $cacheDir . DIRECTORY_SEPARATOR . $hash . '.mime';

$allowedMimes = [
    'image/jpeg' => true,
    'image/png'  => true,
    'image/webp' => true,
    'image/gif'  => true,
];

if (is_file($cacheFile) && is_file($metaFile)) {
    $mtime = @filemtime($cacheFile);
    if ($mtime && (time() - $mtime) < 21600) {
        $mime = trim((string)@file_get_contents($metaFile));
        if (isset($allowedMimes[$mime])) {
            $size = @filesize($cacheFile);
            if ($size && $size > 200) {
                header('Content-Type: ' . $mime);
                header('Content-Length: ' . $size);
                header('Cache-Control: private, max-age=86400');
                header('X-Content-Type-Options: nosniff');
                readfile($cacheFile);
                exit;
            }
        }
    }
}

$host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?: ''));
$referer = '';
if (str_contains($host, 'yande.re')) {
    $referer = 'https://yande.re/';
} elseif (str_contains($host, 'konachan.')) {
    $referer = 'https://konachan.com/';
} elseif (str_contains($host, 'donmai.us')) {
    $referer = 'https://danbooru.donmai.us/';
} elseif (str_contains($host, 'safebooru.org')) {
    $referer = 'https://safebooru.org/';
}

$headers = ['Accept: image/avif,image/webp,image/apng,image/*,*/*;q=0.8'];
if ($referer !== '') {
    $headers[] = 'Referer: ' . $referer;
}

$res = gl_http_request($url, [
    'timeout' => 12,
    'headers' => $headers,
]);

if (!$res['ok'] || $res['body'] === '' || strlen($res['body']) > 12 * 1024 * 1024) {
    http_response_code(404);
    exit('Not found');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = (string)$finfo->buffer($res['body']);
if (!isset($allowedMimes[$mime])) {
    http_response_code(415);
    exit('Unsupported media type');
}

@file_put_contents($cacheFile, $res['body'], LOCK_EX);
@file_put_contents($metaFile, $mime, LOCK_EX);

header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($res['body']));
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');
echo $res['body'];
exit;
