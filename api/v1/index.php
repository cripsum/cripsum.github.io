<?php
declare(strict_types=1);

/**
 * API pubbliche v1: l'unica porta. Documentazione: /it/api-docs, /en/api-docs.
 */

ini_set('display_errors', '0');
date_default_timezone_set('Europe/Rome');

require_once __DIR__ . '/../../includes/api/router.php';

// Dal percorso chiesto, non da un parametro: cosi' nessuno puo' falsarlo.
// Non con parse_url: in /users/id:42 vedrebbe una porta.
$path = explode('?', (string)($_SERVER['REQUEST_URI'] ?? '/'), 2)[0];
$path = (string)preg_replace('#^/api/v1(?:/index\.php)?(?=/|$)#', '', $path);
$path = '/' . trim($path, '/');

if ($path === '/' || $path === '/openapi.json') {
    require_once __DIR__ . '/../../includes/api/openapi.php';
    api_meta_route($path);
}

api_run($path);
