<?php
declare(strict_types=1);

/**
 * /sitemap.xml (la regola e' nel .htaccess). Senza sessione e, quando c'e' una
 * copia buona, senza database: vedi includes/sitemap.php.
 */

date_default_timezone_set('Europe/Rome');
ini_set('display_errors', '0');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}

// La sitemap e' una per tutti: niente di quello che c'e' nell'indirizzo conta.
$_GET = [];

require_once __DIR__ . '/includes/sitemap.php';

$sitemap = sitemap_get();
$etag = '"' . md5($sitemap['xml']) . '"';

header('Content-Type: application/xml; charset=UTF-8');
header('Cache-Control: public, max-age=3600');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $sitemap['time']) . ' GMT');
header('ETag: ' . $etag);
// Il file serve a chi indicizza, non va indicizzato lui.
header('X-Robots-Tag: noindex');

if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}

header('Content-Length: ' . strlen($sitemap['xml']));
if ($method !== 'HEAD') {
    echo $sitemap['xml'];
}
