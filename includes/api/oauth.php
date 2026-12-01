<?php
declare(strict_types=1);

/**
 * «Collega con Cripsum»: OAuth 2 con codice di autorizzazione e PKCE.
 *
 * Regole che valgono sempre: state e PKCE (S256) obbligatori, indirizzo di
 * ritorno uguale a uno registrato carattere per carattere, codice di 60
 * secondi usato una volta, token di un'ora, rinnovo che cambia a ogni uso.
 * Se un codice o un rinnovo torna una seconda volta qualcuno lo ha copiato: si
 * chiude tutta la catena.
 *
 * Il rinnovo contiene il nome della sua catena (crt_<catena>_<segreto>): cosi'
 * si riconosce anche uno vecchio di molti giri fa.
 */

require_once __DIR__ . '/tokens.php';

const OAUTH_CODE_TTL = 60;
const OAUTH_ACCESS_TTL = 3600;
const OAUTH_REFRESH_DAYS = 30;
/** Due richieste partite insieme con lo stesso rinnovo: la seconda non chiude la catena. */
const OAUTH_ROTATE_GRACE = 10;
/** Quante catene vive per collegamento (un utente su piu' dispositivi). */
const OAUTH_FAMILIES_MAX = 20;

/** L'app, se si puo' usare: attiva, e di qualcuno che c'e' ancora. */
function oauth_app(string $clientId): ?array
{
    if (!preg_match('/^cri_[A-Za-z0-9]{24}$/', $clientId)) {
        return null;
    }
    $app = api_row("SELECT a.*, o.username AS owner_username FROM oauth_apps a JOIN utenti o ON o.id = a.user_id
        WHERE a.client_id = ? AND a.status = 'active' AND " . api_active_sql('o'), 's', [$clientId]);

    return $app ? api_app_row($app) : null;
}

/**
 * La richiesta di un'app, controllata. `fatal`: si mostra un errore qui e non
 * si rimanda da nessuna parte, perche' non si sa chi sta chiedendo.
 *
 * @return array{fatal:?string, error:?string, app:?array, redirect_uri:string, state:string, scopes:string[], challenge:string}
 */
function oauth_check_request(array $q): array
{
    $get = static fn(string $k): string => is_string($q[$k] ?? null) ? $q[$k] : '';
    $out = ['fatal' => null, 'error' => null, 'app' => null, 'redirect_uri' => '', 'state' => '', 'scopes' => [], 'challenge' => '', 'force' => false];

    $app = oauth_app($get('client_id'));
    if (!$app) {
        return ['fatal' => 'client'] + $out;
    }
    $out['app'] = $app;
    $redirect = $get('redirect_uri');
    if ($redirect === '' || !in_array($redirect, $app['redirect_uris'], true) || !api_redirect_ok($redirect)) {
        return ['fatal' => 'redirect'] + $out;
    }
    $out['redirect_uri'] = $redirect;
    $state = $get('state');
    if ($state !== '' && strlen($state) <= 500 && !preg_match('/[\x00-\x1F\x7F]/', $state)) {
        $out['state'] = $state;
    }
    $out['force'] = $get('prompt') === 'consent';

    if ($get('response_type') !== 'code') {
        return ['error' => 'unsupported_response_type'] + $out;
    }
    if ($out['state'] === '' || strlen($out['state']) < 8) {
        return ['error' => 'invalid_request'] + $out;
    }
    if ($get('code_challenge_method') !== 'S256' || !preg_match('/^[A-Za-z0-9_-]{43}$/', $get('code_challenge'))) {
        return ['error' => 'invalid_request'] + $out;
    }
    $out['challenge'] = $get('code_challenge');
    $scopes = api_scopes_clean(preg_split('/\s+/', trim($get('scope'))) ?: []);
    if ($scopes === null) {
        return ['error' => 'invalid_scope'] + $out;
    }
    $out['scopes'] = $scopes;

    return $out;
}

/** L'indirizzo a cui rimandare il browser. */
function oauth_redirect(string $uri, array $params): string
{
    return $uri . (str_contains($uri, '?') ? '&' : '?') . http_build_query(array_filter($params, static fn($v): bool => $v !== ''), '', '&', PHP_QUERY_RFC3986);
}

/** Il consenso che c'e' gia', se copre tutto quello che si chiede. */
function oauth_has_consent(int $appId, int $userId, array $scopes): bool
{
    $g = api_row('SELECT scopes FROM oauth_grants WHERE app_id = ? AND user_id = ? AND revoked_at IS NULL', 'ii', [$appId, $userId]);

    return $g !== null && !array_diff($scopes, api_scopes_list((string)$g['scopes']));
}

/** Scrive il consenso e da' il codice. */
function oauth_grant(array $app, int $userId, array $scopes, string $redirect, string $challenge): string
{
    $appId = (int)$app['id'];
    $old = api_row('SELECT id, scopes, revoked_at FROM oauth_grants WHERE app_id = ? AND user_id = ?', 'ii', [$appId, $userId]);
    $all = $old && $old['revoked_at'] === null ? api_scopes_clean(array_merge(api_scopes_list((string)$old['scopes']), $scopes)) : $scopes;
    api_exec('INSERT INTO oauth_grants (app_id, user_id, scopes, created_at) VALUES (?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE scopes = VALUES(scopes), created_at = IF(revoked_at IS NULL, created_at, NOW()), revoked_at = NULL', 'iis', [$appId, $userId, implode(' ', $all)]);
    $grantId = api_value('SELECT id FROM oauth_grants WHERE app_id = ? AND user_id = ?', 'ii', [$appId, $userId]);

    $code = 'cac_' . api_secret();
    api_exec('INSERT INTO oauth_codes (code_token_hash, app_id, grant_id, user_id, redirect_uri, scopes, code_challenge, family, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . OAUTH_CODE_TTL . ' SECOND))',
        'siiissss', [api_hash($code), $appId, $grantId, $userId, $redirect, implode(' ', $scopes), $challenge, api_random_id(16)]);
    if (random_int(1, 20) === 1) {
        api_exec('DELETE FROM oauth_codes WHERE expires_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
        // Chi ha fatto l'app ha cancellato l'account: restano i collegamenti degli altri.
        api_exec('DELETE g FROM oauth_grants g LEFT JOIN oauth_apps a ON a.id = g.app_id WHERE a.id IS NULL');
        api_exec('DELETE FROM oauth_tokens WHERE refresh_expires_at < DATE_SUB(NOW(), INTERVAL 30 DAY) OR revoked_at < DATE_SUB(NOW(), INTERVAL 30 DAY)');
    }

    return $code;
}

function oauth_revoke_family(string $family): void
{
    api_exec('UPDATE oauth_tokens SET revoked_at = NOW() WHERE family = ? AND revoked_at IS NULL', 's', [$family]);
}

// ── /oauth/token ────────────────────────────────────────────────────────────

/** Un errore di OAuth, nella forma della RFC 6749. */
final class OAuthError extends RuntimeException
{
    public function __construct(public readonly string $error, public readonly string $description = '', public readonly int $status = 400)
    {
        parent::__construct($error);
    }
}

/** L'app che chiama, col suo segreto se e' riservata (intestazione Basic o corpo). */
function oauth_client(array $post): array
{
    $id = is_string($post['client_id'] ?? null) ? $post['client_id'] : '';
    $secret = is_string($post['client_secret'] ?? null) ? $post['client_secret'] : '';
    $header = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
    if (preg_match('/^Basic\s+([A-Za-z0-9+\/=]{1,400})$/i', trim($header), $m)) {
        [$id, $secret] = array_map('rawurldecode', array_pad(explode(':', (string)base64_decode($m[1], true), 2), 2, ''));
    } elseif (isset($_SERVER['PHP_AUTH_USER'])) {
        [$id, $secret] = [rawurldecode((string)$_SERVER['PHP_AUTH_USER']), rawurldecode((string)($_SERVER['PHP_AUTH_PW'] ?? ''))];
    }
    $app = oauth_app($id);
    $ok = $app && ($app['type'] === 'public'
        ? $secret === ''
        : $secret !== '' && hash_equals((string)$app['client_secret_token_hash'], api_hash($secret)));
    if (!$ok) {
        api_limit('bad:' . api_ip_key(), API_LIMIT_BAD_TOKEN);
        throw new OAuthError('invalid_client', 'Unknown client or wrong secret.', 401);
    }

    return $app;
}

/** Token nuovi per una catena. @return array la risposta di /oauth/token */
function oauth_issue(array $set): array
{
    return [
        'access_token' => $set['access'],
        'token_type' => 'Bearer',
        'expires_in' => OAUTH_ACCESS_TTL,
        'refresh_token' => $set['refresh'],
        'scope' => $set['scopes'],
    ];
}

function oauth_new_pair(string $family): array
{
    return ['access' => 'cat_' . api_secret(), 'refresh' => 'crt_' . $family . '_' . api_secret()];
}

function oauth_exchange_code(array $app, array $post): array
{
    $code = is_string($post['code'] ?? null) ? $post['code'] : '';
    $redirect = is_string($post['redirect_uri'] ?? null) ? $post['redirect_uri'] : '';
    $verifier = is_string($post['code_verifier'] ?? null) ? $post['code_verifier'] : '';
    if ($code === '' || $redirect === '' || $verifier === '') {
        throw new OAuthError('invalid_request', 'code, redirect_uri and code_verifier are required.');
    }
    if (!preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier)) {
        throw new OAuthError('invalid_request', 'Malformed code_verifier.');
    }

    $db = api_db();
    $db->begin_transaction();
    try {
        $c = api_row('SELECT c.*, (c.expires_at < NOW()) AS expired FROM oauth_codes c WHERE c.code_token_hash = ? FOR UPDATE', 's', [api_hash($code)]);
        if (!$c || (int)$c['app_id'] !== (int)$app['id']) {
            throw new OAuthError('invalid_grant', 'Unknown code.');
        }
        if ($c['used_at'] !== null) {
            // Il codice e' girato due volte: chi lo ha usato prima perde i token.
            oauth_revoke_family((string)$c['family']);
            $db->commit();
            throw new OAuthError('invalid_grant', 'Code already used.');
        }
        if ((int)$c['expired'] === 1 || !hash_equals((string)$c['redirect_uri'], $redirect)) {
            throw new OAuthError('invalid_grant', 'Expired code or different redirect_uri.');
        }
        if (!hash_equals((string)$c['code_challenge'], rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='))) {
            throw new OAuthError('invalid_grant', 'Wrong code_verifier.');
        }
        $grant = api_row('SELECT g.id FROM oauth_grants g JOIN utenti u ON u.id = g.user_id WHERE g.id = ? AND g.revoked_at IS NULL AND ' . api_active_sql('u'), 'i', [(int)$c['grant_id']]);
        if (!$grant) {
            throw new OAuthError('invalid_grant', 'The user is no longer connected.');
        }

        api_exec('UPDATE oauth_codes SET used_at = NOW() WHERE code_token_hash = ?', 's', [api_hash($code)]);
        oauth_trim_families((int)$c['grant_id']);
        $pair = oauth_new_pair((string)$c['family']);
        api_exec('INSERT INTO oauth_tokens (grant_id, app_id, user_id, family, access_token_hash, access_expires_at, refresh_token_hash, refresh_expires_at, scopes, created_at)
            VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . OAUTH_ACCESS_TTL . ' SECOND), ?, DATE_ADD(NOW(), INTERVAL ' . OAUTH_REFRESH_DAYS . ' DAY), ?, NOW())',
            'iiissss', [(int)$c['grant_id'], (int)$app['id'], (int)$c['user_id'], (string)$c['family'], api_hash($pair['access']), api_hash($pair['refresh']), (string)$c['scopes']]);
        api_exec('UPDATE oauth_grants SET last_used_at = NOW() WHERE id = ?', 'i', [(int)$c['grant_id']]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }

    return oauth_issue($pair + ['scopes' => (string)$c['scopes']]);
}

/** Troppe catene per lo stesso collegamento: si chiudono le piu' vecchie. */
function oauth_trim_families(int $grantId): void
{
    $rows = api_rows('SELECT id FROM oauth_tokens WHERE grant_id = ? AND revoked_at IS NULL ORDER BY COALESCE(rotated_at, created_at) DESC, id DESC LIMIT 100 OFFSET ' . (OAUTH_FAMILIES_MAX - 1), 'i', [$grantId]);
    foreach ($rows as $row) {
        api_exec('UPDATE oauth_tokens SET revoked_at = NOW() WHERE id = ?', 'i', [(int)$row['id']]);
    }
}

function oauth_refresh(array $app, array $post): array
{
    $refresh = is_string($post['refresh_token'] ?? null) ? $post['refresh_token'] : '';
    if (!preg_match('/^crt_([A-Za-z0-9]{16})_[A-Za-z0-9_-]{43}$/', $refresh, $m)) {
        throw new OAuthError($refresh === '' ? 'invalid_request' : 'invalid_grant', 'Missing or malformed refresh_token.');
    }

    $db = api_db();
    $db->begin_transaction();
    try {
        $t = api_row('SELECT t.*, (t.refresh_expires_at < NOW()) AS expired, TIMESTAMPDIFF(SECOND, t.rotated_at, NOW()) AS rotated_ago FROM oauth_tokens t WHERE t.family = ? FOR UPDATE', 's', [$m[1]]);
        if (!$t || (int)$t['app_id'] !== (int)$app['id']) {
            throw new OAuthError('invalid_grant', 'Unknown refresh_token.');
        }
        $hash = api_hash($refresh);
        if (!hash_equals((string)$t['refresh_token_hash'], $hash)) {
            $parallel = $t['refresh_prev_token_hash'] !== null && hash_equals((string)$t['refresh_prev_token_hash'], $hash)
                && $t['rotated_ago'] !== null && (int)$t['rotated_ago'] <= OAUTH_ROTATE_GRACE;
            if (!$parallel) {
                // Un rinnovo gia' usato, o inventato per questa catena: si chiude.
                oauth_revoke_family($m[1]);
                $db->commit();
            }
            throw new OAuthError('invalid_grant', 'Refresh token already used.');
        }
        $alive = api_row('SELECT g.id FROM oauth_grants g JOIN utenti u ON u.id = g.user_id WHERE g.id = ? AND g.revoked_at IS NULL AND ' . api_active_sql('u'), 'i', [(int)$t['grant_id']]);
        if ($t['revoked_at'] !== null || (int)$t['expired'] === 1 || !$alive) {
            throw new OAuthError('invalid_grant', 'Expired or revoked.');
        }
        if (is_string($post['scope'] ?? null) && trim($post['scope']) !== '') {
            $asked = api_scopes_clean(preg_split('/\s+/', trim($post['scope'])) ?: []);
            if ($asked === null || array_diff($asked, api_scopes_list((string)$t['scopes']))) {
                throw new OAuthError('invalid_scope', 'Scope not granted.');
            }
        }

        $pair = oauth_new_pair($m[1]);
        api_exec('UPDATE oauth_tokens SET access_token_hash = ?, access_expires_at = DATE_ADD(NOW(), INTERVAL ' . OAUTH_ACCESS_TTL . ' SECOND), refresh_prev_token_hash = refresh_token_hash, refresh_token_hash = ?,
            refresh_expires_at = DATE_ADD(NOW(), INTERVAL ' . OAUTH_REFRESH_DAYS . ' DAY), rotated_at = NOW() WHERE id = ?', 'ssi', [api_hash($pair['access']), api_hash($pair['refresh']), (int)$t['id']]);
        api_exec('UPDATE oauth_grants SET last_used_at = NOW() WHERE id = ?', 'i', [(int)$t['grant_id']]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }

    return oauth_issue($pair + ['scopes' => (string)$t['scopes']]);
}

/** RFC 7009: chiude la catena del token, se e' di quest'app. Risponde sempre bene. */
function oauth_revoke(array $app, array $post): void
{
    $token = is_string($post['token'] ?? null) ? $post['token'] : '';
    if (preg_match('/^cat_[A-Za-z0-9_-]{43}$/', $token)) {
        api_exec('UPDATE oauth_tokens SET revoked_at = NOW() WHERE access_token_hash = ? AND app_id = ? AND revoked_at IS NULL', 'si', [api_hash($token), (int)$app['id']]);
    } elseif (preg_match('/^crt_([A-Za-z0-9]{16})_[A-Za-z0-9_-]{43}$/', $token)) {
        api_exec('UPDATE oauth_tokens SET revoked_at = NOW() WHERE (refresh_token_hash = ? OR refresh_prev_token_hash = ?) AND app_id = ? AND revoked_at IS NULL', 'ssi', [api_hash($token), api_hash($token), (int)$app['id']]);
    }
}

// ── Risposte ────────────────────────────────────────────────────────────────

function oauth_headers(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Authorization, Content-Type');
    header('Access-Control-Max-Age: 86400');
    header_remove('X-Powered-By');
}

/** Esegue un indirizzo POST di OAuth: metodo, limite, app, errori. */
function oauth_endpoint(callable $run): never
{
    ini_set('display_errors', '0');
    date_default_timezone_set('Europe/Rome');
    oauth_headers();
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method === 'OPTIONS') {
        http_response_code(204);
        exit;
    }

    $fail = static function (string $error, string $description, int $status): never {
        http_response_code($status);
        if ($status === 401) {
            header('WWW-Authenticate: Basic realm="cripsum"');
        }
        echo api_json(['error' => $error] + ($description !== '' ? ['error_description' => $description] : []));
        exit;
    };

    try {
        if ($method !== 'POST') {
            header('Allow: POST, OPTIONS');
            throw new OAuthError('invalid_request', 'Use POST.', 405);
        }
        $limit = api_limit('oauth:' . api_ip_key(), 60);
        $bad = api_limit_peek('bad:' . api_ip_key(), API_LIMIT_BAD_TOKEN);
        if (!$limit['ok'] || !$bad) {
            header('Retry-After: 60');
            throw new OAuthError('temporarily_unavailable', 'Too many requests.', 429);
        }
        // Mai i segreti nell'indirizzo: finirebbero nei log.
        foreach (['client_secret', 'code', 'code_verifier', 'refresh_token', 'token'] as $secret) {
            if (isset($_GET[$secret])) {
                throw new OAuthError('invalid_request', 'Parameters go in the body.');
            }
        }
        api_db();
        if (!api_tokens_ready()) {
            throw new OAuthError('temporarily_unavailable', 'Not active yet.', 503);
        }
        $body = $run(oauth_client($_POST), $_POST);
        http_response_code(200);
        echo $body === null ? '{}' : api_json($body);
        exit;
    } catch (OAuthError $e) {
        $fail($e->error, $e->description, $e->status);
    } catch (ApiError $e) {
        $fail('temporarily_unavailable', API_ERRORS[$e->key][2] ?? '', $e->status());
    } catch (Throwable $e) {
        error_log('[oauth] ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
        $fail('server_error', '', 500);
    }
}
