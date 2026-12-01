<?php
declare(strict_types=1);

/**
 * API pubbliche v1 — di chi e' un token: una chiave personale (csk_) o il
 * token di un'app (cat_).
 */

require_once __DIR__ . '/tokens.php';

/** @return array{key:string, user_id:int, type:string, app:?string, scopes:string[], expires_at:?string} */
function api_authenticate(string $bearer): array
{
    $auth = null;
    if (preg_match('/^csk_[A-Za-z0-9]{8}_[A-Za-z0-9_-]{43}$/', $bearer)) {
        api_tokens_required();
        $auth = api_authenticate_key($bearer);
    } elseif (preg_match('/^cat_[A-Za-z0-9_-]{43}$/', $bearer)) {
        api_tokens_required();
        $auth = api_authenticate_app($bearer);
    }
    if ($auth === null) {
        // Si conta solo chi sbaglia: oltre il limite risponde 429 (router.php).
        api_limit('bad:' . api_ip_key(), API_LIMIT_BAD_TOKEN);
        throw new ApiError('INVALID_TOKEN');
    }

    return $auth;
}

function api_tokens_required(): void
{
    if (!api_tokens_ready()) {
        throw new ApiError('NOT_READY');
    }
}

function api_authenticate_key(string $bearer): ?array
{
    $k = api_row('SELECT k.id, k.user_id, k.name, k.scopes, k.expires_at, k.last_used_at FROM api_keys k JOIN utenti u ON u.id = k.user_id
        WHERE k.key_token_hash = ? AND k.revoked_at IS NULL AND (k.expires_at IS NULL OR k.expires_at > NOW()) AND ' . api_active_sql('u'), 's', [api_hash($bearer)]);
    if (!$k) {
        return null;
    }
    // L'ultimo utilizzo, al massimo una scrittura al minuto.
    if ($k['last_used_at'] === null || strtotime((string)$k['last_used_at']) < time() - 60) {
        api_exec('UPDATE api_keys SET last_used_at = NOW() WHERE id = ?', 'i', [(int)$k['id']]);
    }

    return ['key' => 'k' . $k['id'], 'user_id' => (int)$k['user_id'], 'type' => 'key', 'app' => null, 'scopes' => api_scopes_list((string)$k['scopes']), 'expires_at' => $k['expires_at']];
}

function api_authenticate_app(string $bearer): ?array
{
    $t = api_row("SELECT t.id, t.user_id, t.scopes, t.access_expires_at, g.id AS grant_id, g.last_used_at, a.name FROM oauth_tokens t
        JOIN oauth_grants g ON g.id = t.grant_id AND g.revoked_at IS NULL
        JOIN oauth_apps a ON a.id = t.app_id AND a.status = 'active'
        JOIN utenti u ON u.id = t.user_id JOIN utenti o ON o.id = a.user_id
        WHERE t.access_token_hash = ? AND t.revoked_at IS NULL AND t.access_expires_at > NOW() AND " . api_active_sql('u') . ' AND ' . api_active_sql('o'), 's', [api_hash($bearer)]);
    if (!$t) {
        return null;
    }
    if ($t['last_used_at'] === null || strtotime((string)$t['last_used_at']) < time() - 60) {
        api_exec('UPDATE oauth_grants SET last_used_at = NOW() WHERE id = ?', 'i', [(int)$t['grant_id']]);
    }

    return ['key' => 't' . $t['id'], 'user_id' => (int)$t['user_id'], 'type' => 'oauth', 'app' => (string)$t['name'], 'scopes' => api_scopes_list((string)$t['scopes']), 'expires_at' => $t['access_expires_at']];
}
