<?php
declare(strict_types=1);

/**
 * API pubbliche v1 — trova la rotta, controlla i parametri, i limiti e il
 * token, risponde dalla cache o chiama chi ha i dati. Le rotte sono tutte in
 * routes.php, da cui nascono anche OpenAPI e documentazione.
 */

require_once __DIR__ . '/core.php';
require_once __DIR__ . '/routes.php';

/** Quello che una rotta riceve. */
final class ApiRequest
{
    public ?array $auth = null;

    public function __construct(
        public readonly array $route,
        public readonly array $params
    ) {
    }

    public function get(string $name): mixed
    {
        return $this->params[$name] ?? null;
    }

    /** L'utente del token (rotte /me). */
    public function userId(): int
    {
        return (int)($this->auth['user_id'] ?? 0);
    }

    public function page(): int
    {
        return (int)($this->params['page'] ?? 1);
    }

    public function limit(): int
    {
        return (int)($this->params['limit'] ?? 20);
    }

    public function offset(): int
    {
        return ($this->page() - 1) * $this->limit();
    }
}

/** La rotta di un percorso: [rotta, valori presi dal percorso] o null. */
function api_match(string $path): ?array
{
    $parts = array_values(array_filter(explode('/', $path), static fn(string $p): bool => $p !== ''));
    foreach (api_routes() as $route) {
        $want = array_values(array_filter(explode('/', $route['path']), static fn(string $p): bool => $p !== ''));
        if (count($want) !== count($parts)) {
            continue;
        }
        $values = [];
        foreach ($want as $i => $segment) {
            if ($segment[0] === '{') {
                $values[trim($segment, '{}')] = rawurldecode($parts[$i]);
            } elseif ($segment !== $parts[$i]) {
                continue 2;
            }
        }

        return [$route, $values];
    }

    return null;
}

/** Controlla e normalizza i parametri. Quelli sconosciuti si ignorano. */
function api_params(array $route, array $path): array
{
    $out = [];
    foreach ($route['params'] as $name => $p) {
        $raw = array_key_exists($name, $path) ? $path[$name] : ($_GET[$name] ?? null);
        if (is_string($raw)) {
            $raw = trim($raw);
        }
        if ($raw === null || $raw === '') {
            if (!empty($p['required'])) {
                throw new ApiError('INVALID_PARAMETER', ['parameter' => $name, 'reason' => 'missing']);
            }
            $out[$name] = $p['default'] ?? null;
            continue;
        }
        $bad = static fn(string $reason) => new ApiError('INVALID_PARAMETER', ['parameter' => $name, 'reason' => $reason]);
        if (!is_string($raw) || strlen($raw) > 200 || !mb_check_encoding($raw, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $raw)) {
            throw $bad('malformed');
        }
        switch ($p['type']) {
            case 'int':
                if (!preg_match('/^-?\d{1,9}$/', $raw)) {
                    throw $bad('not_a_number');
                }
                $value = (int)$raw;
                if ($value < ($p['min'] ?? PHP_INT_MIN) || $value > ($p['max'] ?? PHP_INT_MAX)) {
                    throw $bad('out_of_range');
                }
                $out[$name] = $value;
                break;
            case 'enum':
                $value = strtolower($raw);
                if (!in_array($value, $p['values'], true)) {
                    throw new ApiError('INVALID_PARAMETER', ['parameter' => $name, 'reason' => 'not_allowed', 'allowed' => $p['values']]);
                }
                $out[$name] = $value;
                break;
            case 'bool':
                if (!in_array(strtolower($raw), ['1', '0', 'true', 'false'], true)) {
                    throw $bad('not_a_boolean');
                }
                $out[$name] = in_array(strtolower($raw), ['1', 'true'], true);
                break;
            case 'date':
                $time = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
                if (!$time || $time->format('Y-m-d') !== $raw) {
                    throw $bad('not_a_date');
                }
                $out[$name] = $raw;
                break;
            default:
                if (mb_strlen($raw, 'UTF-8') > ($p['max'] ?? 80) || (isset($p['pattern']) && !preg_match($p['pattern'], $raw))) {
                    throw $bad('malformed');
                }
                $out[$name] = $raw;
        }
    }

    return $out;
}

/** Il token della richiesta, solo dall'intestazione: negli indirizzi finirebbe nei log. */
function api_bearer(): ?string
{
    $header = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
    if ($header === '' && function_exists('apache_request_headers')) {
        foreach (apache_request_headers() as $name => $value) {
            if (strcasecmp($name, 'Authorization') === 0) {
                $header = (string)$value;
            }
        }
    }
    if ($header === '') {
        return null;
    }
    if (!preg_match('/^Bearer\s+(\S{1,200})$/i', trim($header), $m)) {
        throw new ApiError('INVALID_TOKEN');
    }

    return $m[1];
}

function api_run(string $path): never
{
    try {
        api_lang(is_string($_GET['lang'] ?? null) ? $_GET['lang'] : 'it');

        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'OPTIONS') {
            api_headers();
            http_response_code(204);
            exit;
        }

        // Prima di tutto il limite dell'indirizzo: vale anche per rotte e token inventati.
        $bearer = api_bearer();
        if ($bearer === null) {
            api_require_limit(api_ip_key(), API_LIMIT_IP);
        } elseif (!api_limit_peek('bad:' . api_ip_key(), API_LIMIT_BAD_TOKEN)) {
            throw new ApiError('RATE_LIMITED', ['retry_after' => 60], ['Retry-After' => '60']);
        }

        $found = api_match($path);
        if (!$found) {
            throw new ApiError('NOT_FOUND');
        }
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            throw new ApiError('METHOD_NOT_ALLOWED', [], ['Allow' => 'GET, HEAD, OPTIONS']);
        }

        [$route, $values] = $found;
        $request = new ApiRequest($route, api_params($route, $values));

        if ($bearer !== null) {
            require_once __DIR__ . '/auth.php';
            $request->auth = api_authenticate($bearer);
            api_require_limit('tok:' . $request->auth['key'], API_LIMIT_TOKEN);
            api_require_limit('usr:' . $request->auth['user_id'], API_LIMIT_USER);
        }
        if (!empty($route['search'])) {
            api_require_limit('search:' . api_ip_key(), API_LIMIT_SEARCH);
        }
        if (!empty($route['scope'])) {
            if (!$request->auth) {
                throw new ApiError('UNAUTHORIZED');
            }
            if (!in_array($route['scope'], $request->auth['scopes'], true)) {
                throw new ApiError('INSUFFICIENT_SCOPE', ['required' => $route['scope']]);
            }
        }

        $ttl = empty($route['scope']) ? (int)$route['ttl'] : 0;
        $key = $ttl > 0 ? 'v1|' . $route['id'] . '|' . api_lang() . '|' . json_encode($request->params) : '';
        if ($key !== '' && ($hit = api_cache_get($key)) !== null) {
            if (isset($hit['error'])) {
                throw new ApiError((string)$hit['error'], (array)($hit['details'] ?? []));
            }
            api_send($hit['data'], $hit['pagination'] ?? null, $ttl, (int)$hit['at'], true);
        }

        try {
            require_once __DIR__ . '/' . $route['file'] . '.php';
            $result = ($route['handler'])($request);
        } catch (ApiError $e) {
            // Chi non c'e' o non e' pubblico: si ricorda per poco, senza tornare al database.
            if ($key !== '' && in_array($e->key, ['USER_NOT_FOUND', 'PROFILE_PRIVATE', 'STATS_HIDDEN', 'NOT_FOUND'], true)) {
                api_cache_set($key, ['error' => $e->key, 'details' => $e->details], API_ERROR_TTL);
            }
            throw $e;
        }

        $data = api_json($result['data']);
        if ($key !== '') {
            api_cache_set($key, ['data' => $data, 'pagination' => $result['pagination']], $ttl);
        }
        api_send($data, $result['pagination'], $ttl, time(), false);
    } catch (ApiError $e) {
        api_fail($e);
    } catch (Throwable $e) {
        error_log('[api v1] ' . $path . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
        api_fail(new ApiError('INTERNAL'));
    }
}
