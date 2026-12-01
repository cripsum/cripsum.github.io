<?php
declare(strict_types=1);

/**
 * API pubbliche v1 — l'indice e la specifica OpenAPI 3.1, ricavati da
 * routes.php. Le forme delle risposte vengono da schemas.json (si rifa' con lo
 * strumento di prova, dalle risposte vere). Qui non serve il database.
 */

require_once __DIR__ . '/core.php';
require_once __DIR__ . '/routes.php';

/** Un JSON della cartella (esempi, forme), o vuoto. */
function api_data_file(string $name): array
{
    static $files = [];
    if (!isset($files[$name])) {
        // Oggetti, non array: un {} vuoto deve restare {}.
        $data = json_decode((string)@file_get_contents(__DIR__ . '/' . $name . '.json'));
        $files[$name] = is_object($data) ? (array)$data : [];
    }

    return $files[$name];
}

/** L'esempio della risposta di una rotta, nella lingua in uso. */
function api_example(string $id): ?object
{
    return api_data_file('examples.' . api_lang())[$id] ?? null;
}

/** Gli errori che una rotta puo' dare, per OpenAPI e documentazione. */
function api_route_errors(array $route): array
{
    $errors = [];
    if ($route['params']) {
        $errors[] = 'INVALID_PARAMETER';
    }
    if ($route['scope']) {
        array_push($errors, 'UNAUTHORIZED', 'INVALID_TOKEN', 'INSUFFICIENT_SCOPE');
    }
    if ($route['group'] === 'users') {
        array_push($errors, 'PROFILE_PRIVATE', 'USER_NOT_FOUND');
        if (!in_array($route['id'], ['users.profile', 'users.presence'], true)) {
            $errors[] = 'STATS_HIDDEN';
        }
    } elseif (str_contains($route['path'], '{')) {
        $errors[] = 'NOT_FOUND';
    }
    if ($route['id'] === 'users.presence') {
        array_push($errors, 'NOT_FOUND', 'UPSTREAM');
    }
    $errors[] = 'RATE_LIMITED';

    return $errors;
}

function api_openapi_param(string $name, array $p, int $i): array
{
    $schema = match ($p['type']) {
        'int' => ['type' => 'integer'] + (isset($p['min']) ? ['minimum' => $p['min']] : []) + (isset($p['max']) ? ['maximum' => $p['max']] : []),
        'enum' => ['type' => 'string', 'enum' => $p['values']],
        'bool' => ['type' => 'boolean'],
        'date' => ['type' => 'string', 'format' => 'date'],
        default => ['type' => 'string', 'maxLength' => $p['max'] ?? 80],
    };
    if (array_key_exists('default', $p)) {
        $schema['default'] = $p['default'];
    }

    return ['name' => $name, 'in' => $p['in'] ?? 'query', 'required' => !empty($p['required']), 'description' => $p['text'][$i], 'schema' => $schema]
        + (isset($p['example']) ? ['example' => $p['type'] === 'int' ? (int)$p['example'] : $p['example']] : []);
}

function api_openapi(): array
{
    $en = api_lang() === 'en';
    $i = $en ? 1 : 0;
    $schemas = api_data_file('schemas');

    $paths = [];
    foreach (api_routes() as $route) {
        if ($route['hidden']) {
            continue;
        }
        $params = [];
        foreach ($route['params'] as $name => $p) {
            $params[] = api_openapi_param($name, $p, $i);
        }
        $params[] = ['$ref' => '#/components/parameters/lang'];

        $content = ['schema' => [
            'type' => 'object',
            'required' => ['success', 'data', 'meta', 'error'],
            'properties' => [
                'success' => ['const' => true],
                'data' => $schemas[$route['id']] ?? (object)[],
                'meta' => ['$ref' => '#/components/schemas/' . (isset($route['params']['page']) ? 'MetaPaged' : 'Meta')],
                'error' => ['type' => 'null'],
            ],
        ]];
        $example = api_example($route['id']);
        if ($example !== null) {
            $content['example'] = $example;
        }

        $codes = [];
        foreach (api_route_errors($route) as $key) {
            $codes[API_ERRORS[$key][0]][] = $key;
        }
        ksort($codes);
        $responses = ['200' => ['description' => 'OK', 'content' => ['application/json' => $content]]];
        if ($route['ttl'] > 0) {
            $responses['304'] = ['description' => $en ? 'Not modified.' : 'Non modificato.'];
        }
        foreach ($codes as $code => $keys) {
            $responses[(string)$code] = [
                'description' => implode(' · ', array_map(static fn(string $k): string => $k . ': ' . API_ERRORS[$k][$i + 1], $keys)),
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
            ];
        }

        $paths[$route['path']] = ['get' => [
            'operationId' => str_replace('.', '_', $route['id']),
            'tags' => [API_GROUPS[$route['group']][$i]],
            'summary' => $route['title'][$i],
            'description' => $route['text'][$i],
            'parameters' => $params,
            'responses' => (object)$responses,
            'security' => $route['scope'] ? [['apiKey' => []], ['oauth' => [$route['scope']]]] : [(object)[], ['apiKey' => []]],
        ]];
    }

    $scopes = [];
    foreach (API_SCOPES as $key => $s) {
        $scopes[$key] = $s[2 + $i];
    }

    return [
        'openapi' => '3.1.0',
        'info' => [
            'title' => 'Cripsum API',
            'version' => API_VERSION,
            'summary' => $en ? 'Public, read only API of cripsum.com' : 'API pubbliche in sola lettura di cripsum.com',
            'description' => $en
                ? 'Profiles, stats, characters, duels, leaderboards and community of cripsum.com.'
                : 'Profili, statistiche, personaggi, duelli, classifiche e community di cripsum.com.',
            'termsOfService' => API_SITE . ($en ? '/en/tos' : '/it/tos'),
        ],
        'servers' => [['url' => API_BASE]],
        'externalDocs' => ['url' => API_SITE . ($en ? '/en' : '/it') . '/api-docs'],
        'tags' => array_map(static fn(array $g): array => ['name' => $g[$i], 'description' => $g[2 + $i]], array_values(API_GROUPS)),
        'paths' => $paths,
        'components' => [
            'securitySchemes' => [
                'apiKey' => ['type' => 'http', 'scheme' => 'bearer', 'description' => $en ? 'Personal key, created in Settings.' : 'Chiave personale, creata nelle Impostazioni.'],
                'oauth' => ['type' => 'oauth2', 'flows' => ['authorizationCode' => [
                    'authorizationUrl' => API_SITE . '/oauth/authorize', 'tokenUrl' => API_SITE . '/oauth/token', 'refreshUrl' => API_SITE . '/oauth/token', 'scopes' => $scopes,
                ]]],
            ],
            'parameters' => [
                'lang' => ['name' => 'lang', 'in' => 'query', 'required' => false, 'description' => $en ? 'Language of the texts.' : 'Lingua dei testi.', 'schema' => ['type' => 'string', 'enum' => ['it', 'en'], 'default' => 'it']],
            ],
            'schemas' => [
                'Meta' => ['type' => 'object', 'required' => ['timestamp', 'cached', 'version'], 'properties' => [
                    'timestamp' => ['type' => 'string', 'format' => 'date-time'], 'cached' => ['type' => 'boolean'], 'version' => ['type' => 'string'],
                ]],
                'MetaPaged' => ['allOf' => [['$ref' => '#/components/schemas/Meta'], ['type' => 'object', 'required' => ['pagination'], 'properties' => [
                    'pagination' => ['type' => 'object', 'required' => ['page', 'limit', 'total', 'pages'], 'properties' => [
                        'page' => ['type' => 'integer'], 'limit' => ['type' => 'integer'], 'total' => ['type' => 'integer'], 'pages' => ['type' => 'integer'],
                    ]],
                ]]]],
                'Error' => ['type' => 'object', 'required' => ['success', 'data', 'meta', 'error'], 'properties' => [
                    'success' => ['const' => false], 'data' => ['type' => 'null'], 'meta' => ['$ref' => '#/components/schemas/Meta'],
                    'error' => ['type' => 'object', 'required' => ['code', 'message'], 'properties' => [
                        'code' => ['type' => 'string', 'enum' => array_keys(API_ERRORS)], 'message' => ['type' => 'string'], 'details' => ['type' => 'object'],
                    ]],
                ]],
            ],
        ],
    ];
}

/** L'indice e openapi.json. */
function api_meta_route(string $path): never
{
    try {
        api_lang(is_string($_GET['lang'] ?? null) ? $_GET['lang'] : 'it');
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'OPTIONS') {
            api_headers();
            http_response_code(204);
            exit;
        }
        api_require_limit(api_ip_key(), API_LIMIT_IP);
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            throw new ApiError('METHOD_NOT_ALLOWED', [], ['Allow' => 'GET, HEAD, OPTIONS']);
        }

        if ($path === '/openapi.json') {
            $json = api_json(api_openapi());
            $etag = 'W/"' . substr(sha1($json), 0, 24) . '"';
            api_headers();
            api_limit_headers();
            header('Cache-Control: public, max-age=300');
            header('ETag: ' . $etag);
            if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
                http_response_code(304);
            } elseif ($method !== 'HEAD') {
                echo $json;
            }
            exit;
        }

        $i = api_lang() === 'en' ? 1 : 0;
        $groups = [];
        foreach (API_GROUPS as $key => $g) {
            $groups[] = ['group' => $g[$i], 'endpoints' => array_values(array_map(static fn(array $r): array => [
                'path' => $r['path'], 'title' => $r['title'][$i], 'scope' => $r['scope'],
            ], api_routes_in($key)))];
        }
        api_send(api_json([
            'name' => 'Cripsum API',
            'documentation' => API_SITE . '/' . api_lang() . '/api-docs',
            'openapi' => API_BASE . '/openapi.json',
            'groups' => $groups,
        ]), null, 300, time(), false);
    } catch (ApiError $e) {
        api_fail($e);
    }
}
