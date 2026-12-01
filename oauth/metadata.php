<?php
declare(strict_types=1);

/** /.well-known/oauth-authorization-server (RFC 8414): come e' fatto «Collega con Cripsum». */

require_once __DIR__ . '/../includes/api/routes.php';
require_once __DIR__ . '/../includes/api/core.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: public, max-age=3600');
header('X-Content-Type-Options: nosniff');

echo api_json([
    'issuer' => API_SITE,
    'authorization_endpoint' => API_SITE . '/oauth/authorize',
    'token_endpoint' => API_SITE . '/oauth/token',
    'revocation_endpoint' => API_SITE . '/oauth/revoke',
    'scopes_supported' => array_keys(API_SCOPES),
    'response_types_supported' => ['code'],
    'response_modes_supported' => ['query'],
    'grant_types_supported' => ['authorization_code', 'refresh_token'],
    'token_endpoint_auth_methods_supported' => ['none', 'client_secret_basic', 'client_secret_post'],
    'revocation_endpoint_auth_methods_supported' => ['none', 'client_secret_basic', 'client_secret_post'],
    'code_challenge_methods_supported' => ['S256'],
    'service_documentation' => API_SITE . '/it/api-docs',
    'ui_locales_supported' => ['it', 'en'],
]);
