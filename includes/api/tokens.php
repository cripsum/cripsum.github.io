<?php
declare(strict_types=1);

/**
 * API pubbliche v1 — chiavi personali, app e collegamenti.
 *
 * Nel database stanno solo le impronte SHA-256: i segreti hanno 256 bit di
 * caso, quindi basta (non sono password). Lo usano le Impostazioni, il
 * pannello admin, le pagine di /oauth e le API stesse.
 */

require_once __DIR__ . '/core.php';
require_once __DIR__ . '/routes.php';

const API_KEYS_MAX = 10;
const API_APPS_MAX = 5;
/** Quanti giorni deve avere un account per creare un'app. */
const API_APP_MIN_AGE_DAYS = 7;
const API_REDIRECTS_MAX = 10;

/** Le scadenze che si possono scegliere per una chiave: nome => giorni (null = mai). */
const API_KEY_EXPIRY = ['30d' => 30, '1y' => 365, 'never' => null];

function api_tokens_ready(): bool
{
    $db = api_db();

    return auth_table_exists($db, 'api_keys') && auth_table_exists($db, 'oauth_apps') && auth_table_exists($db, 'oauth_tokens');
}

/** Un segreto nuovo, in base64url: 32 byte, 43 caratteri. */
function api_secret(): string
{
    return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
}

/** Lettere e cifre a caso, per gli id che si vedono. */
function api_random_id(int $length): string
{
    $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, 61)];
    }

    return $out;
}

function api_hash(string $secret): string
{
    return hash('sha256', $secret);
}

/** Gli scope chiesti, puliti e in ordine; profile:read c'e' sempre. Null se uno non esiste. */
function api_scopes_clean(array $scopes): ?array
{
    $scopes = array_values(array_unique(array_filter(array_map('strval', $scopes), static fn(string $s): bool => $s !== '')));
    if (array_diff($scopes, array_keys(API_SCOPES))) {
        return null;
    }
    $scopes[] = 'profile:read';

    return array_values(array_intersect(array_keys(API_SCOPES), $scopes));
}

function api_scopes_list(string $stored): array
{
    return array_values(array_intersect(array_keys(API_SCOPES), explode(' ', $stored)));
}

/** In SQL: l'account c'e', non e' bannato e non si sta cancellando. */
function api_active_sql(string $u = 'u'): string
{
    return "(COALESCE({$u}.isBannato, 0) = 0 OR ({$u}.banned_until IS NOT NULL AND {$u}.banned_until <= NOW())) AND {$u}.deletion_requested_at IS NULL";
}

// ── Chiavi personali ────────────────────────────────────────────────────────

function api_keys_list(int $userId): array
{
    return api_rows('SELECT id, name, prefix, scopes, created_at, expires_at, last_used_at FROM api_keys
        WHERE user_id = ? AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > NOW()) ORDER BY id DESC', 'i', [$userId]);
}

/** @return array{ok:bool, error?:string, key?:string} la chiave intera si vede solo qui */
function api_key_create(int $userId, string $name, array $scopes, string $expiry): array
{
    $name = trim((string)preg_replace('/\s+/u', ' ', $name));
    if ($name === '' || mb_strlen($name, 'UTF-8') > 40 || preg_match('/[\x00-\x1F\x7F<>]/', $name)) {
        return ['ok' => false, 'error' => 'key_name'];
    }
    $scopes = api_scopes_clean($scopes);
    if ($scopes === null || !array_key_exists($expiry, API_KEY_EXPIRY)) {
        return ['ok' => false, 'error' => 'invalid'];
    }
    if (count(api_keys_list($userId)) >= API_KEYS_MAX) {
        return ['ok' => false, 'error' => 'key_max'];
    }

    $prefix = api_random_id(8);
    $key = 'csk_' . $prefix . '_' . api_secret();
    $days = API_KEY_EXPIRY[$expiry];
    api_exec('INSERT INTO api_keys (user_id, name, prefix, key_token_hash, scopes, created_at, expires_at) VALUES (?, ?, ?, ?, ?, NOW(), ' . ($days ? 'DATE_ADD(NOW(), INTERVAL ' . $days . ' DAY)' : 'NULL') . ')',
        'issss', [$userId, $name, $prefix, api_hash($key), implode(' ', $scopes)]);

    return ['ok' => true, 'key' => $key];
}

function api_key_revoke(int $userId, int $keyId): bool
{
    return api_exec('UPDATE api_keys SET revoked_at = NOW() WHERE id = ? AND user_id = ? AND revoked_at IS NULL', 'ii', [$keyId, $userId]) > 0;
}

// ── App ─────────────────────────────────────────────────────────────────────

/** Il nome ridotto all'osso, per riconoscere «Cr1psum» e i doppioni. */
function api_app_name_key(string $name): string
{
    $name = mb_strtolower($name, 'UTF-8');
    // Cirillico e greco che sembrano lettere latine, e le cifre usate come lettere.
    $name = strtr($name, ['а' => 'a', 'с' => 'c', 'е' => 'e', 'і' => 'i', 'о' => 'o', 'р' => 'p', 'ѕ' => 's', 'у' => 'y', 'х' => 'x', 'м' => 'm', 'υ' => 'u', 'ρ' => 'p', 'ο' => 'o', 'ι' => 'i',
        'à' => 'a', 'á' => 'a', 'è' => 'e', 'é' => 'e', 'ì' => 'i', 'í' => 'i', 'ò' => 'o', 'ó' => 'o', 'ù' => 'u', 'ú' => 'u',
        '1' => 'i', '!' => 'i', '|' => 'i', 'l' => 'i', '0' => 'o', '3' => 'e', '5' => 's', '$' => 's', '4' => 'a', '@' => 'a']);

    return (string)preg_replace('/[^\p{L}\p{N}]+/u', '', $name);
}

/**
 * Un indirizzo di ritorno accettabile: https, oppure http su questo computer
 * per sviluppare. Niente frammenti, credenziali, jolly, ne' cripsum.com (la
 * pagina di consenso direbbe «torni su cripsum.com»).
 */
function api_redirect_ok(string $uri): bool
{
    if ($uri === '' || strlen($uri) > 500 || preg_match('/[\s\x00-\x1F\x7F*\\\\<>"\']/', $uri) || str_contains($uri, '#')) {
        return false;
    }
    $p = parse_url($uri);
    if (!is_array($p) || empty($p['host']) || isset($p['user']) || isset($p['pass']) || isset($p['fragment'])) {
        return false;
    }
    $host = strtolower(trim($p['host'], '[]'));
    $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    if (($p['scheme'] ?? '') !== 'https' && !(($p['scheme'] ?? '') === 'http' && $local)) {
        return false;
    }
    if (!$local && !preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{1,62}$/', $host)) {
        return false;
    }

    return $host !== 'cripsum.com' && !str_ends_with($host, '.cripsum.com');
}

/** Chi puo' creare app: '' se va bene, altrimenti il motivo. */
function api_app_blocked(int $userId): string
{
    $u = api_row('SELECT email_verificata, data_creazione FROM utenti u WHERE u.id = ? AND ' . api_active_sql('u'), 'i', [$userId]);
    if (!$u || (int)$u['email_verificata'] !== 1) {
        return 'app_email';
    }
    if (strtotime((string)$u['data_creazione']) > time() - API_APP_MIN_AGE_DAYS * 86400) {
        return 'app_age';
    }
    require_once __DIR__ . '/../moderation.php';
    try {
        $summary = mod_user_summary(api_db(), $userId, false);
        if ((int)($summary['standing']['level'] ?? 0) > 0) {
            return 'app_standing';
        }
    } catch (Throwable $e) {
        error_log('[api app] ' . $e->getMessage());
    }

    return '';
}

function api_apps_list(int $userId): array
{
    return array_map('api_app_row', api_rows('SELECT a.*, (SELECT COUNT(*) FROM oauth_grants g WHERE g.app_id = a.id AND g.revoked_at IS NULL) AS users
        FROM oauth_apps a WHERE a.user_id = ? ORDER BY a.id DESC', 'i', [$userId]));
}

function api_app_row(array $a): array
{
    $uris = json_decode((string)$a['redirect_uris'], true);
    $a['redirect_uris'] = is_array($uris) ? array_values(array_filter($uris, 'is_string')) : [];

    return $a;
}

/** I campi di un'app, controllati: ['ok' => false, 'error'] o i valori puliti. */
function api_app_fields(array $in, int $exceptId = 0): array
{
    $clean = static fn(string $k, bool $lines = false): string => trim((string)preg_replace($lines ? '/[^\S\n]+/u' : '/\s+/u', ' ', is_string($in[$k] ?? null) ? $in[$k] : ''));
    $name = $clean('name');
    $key = api_app_name_key($name);
    if (mb_strlen($name, 'UTF-8') < 3 || mb_strlen($name, 'UTF-8') > 40 || preg_match('/[\x00-\x1F\x7F<>]/', $name) || !preg_match('/\p{L}.*\p{L}/u', $name) || mb_strlen($key, 'UTF-8') < 3) {
        return ['ok' => false, 'error' => 'app_name'];
    }
    if (str_contains($key, api_app_name_key('cripsum'))) {
        return ['ok' => false, 'error' => 'app_name_cripsum'];
    }
    foreach (api_rows('SELECT name FROM oauth_apps WHERE id <> ?', 'i', [$exceptId]) as $other) {
        if (api_app_name_key((string)$other['name']) === $key) {
            return ['ok' => false, 'error' => 'app_name_taken'];
        }
    }
    $description = $clean('description');
    if (mb_strlen($description, 'UTF-8') > 300) {
        return ['ok' => false, 'error' => 'app_description'];
    }
    $homepage = $clean('homepage');
    if ($homepage !== '' && (strlen($homepage) > 255 || !api_redirect_ok($homepage) || !str_starts_with($homepage, 'https://'))) {
        return ['ok' => false, 'error' => 'app_homepage'];
    }
    $uris = array_values(array_unique(array_filter(array_map('trim', explode("\n", str_replace("\r", "\n", is_string($in['redirect_uris'] ?? null) ? $in['redirect_uris'] : ''))), static fn(string $u): bool => $u !== '')));
    if (!$uris || count($uris) > API_REDIRECTS_MAX || array_filter($uris, static fn(string $u): bool => !api_redirect_ok($u))) {
        return ['ok' => false, 'error' => 'app_redirect'];
    }

    return ['ok' => true, 'name' => $name, 'description' => $description, 'homepage' => $homepage, 'redirect_uris' => $uris];
}

/** @return array{ok:bool, error?:string, client_id?:string, secret?:?string} */
function api_app_create(int $userId, array $in): array
{
    $blocked = api_app_blocked($userId);
    if ($blocked !== '') {
        return ['ok' => false, 'error' => $blocked];
    }
    if (count(api_apps_list($userId)) >= API_APPS_MAX) {
        return ['ok' => false, 'error' => 'app_max'];
    }
    $f = api_app_fields($in);
    if (!$f['ok']) {
        return $f;
    }
    $type = ($in['type'] ?? '') === 'confidential' ? 'confidential' : 'public';
    $secret = $type === 'confidential' ? 'ccs_' . api_secret() : null;
    $clientId = 'cri_' . api_random_id(24);
    api_exec('INSERT INTO oauth_apps (user_id, client_id, client_secret_token_hash, type, name, description, homepage, redirect_uris) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        'isssssss', [$userId, $clientId, $secret === null ? null : api_hash($secret), $type, $f['name'], $f['description'], $f['homepage'], json_encode($f['redirect_uris'], JSON_UNESCAPED_SLASHES)]);

    return ['ok' => true, 'client_id' => $clientId, 'secret' => $secret];
}

function api_app_update(int $userId, int $appId, array $in): array
{
    $app = api_row('SELECT * FROM oauth_apps WHERE id = ? AND user_id = ?', 'ii', [$appId, $userId]);
    if (!$app) {
        return ['ok' => false, 'error' => 'invalid'];
    }
    $f = api_app_fields($in, $appId);
    if (!$f['ok']) {
        return $f;
    }
    // Un'app verificata che cambia nome o indirizzi va riguardata dallo staff.
    $same = $f['name'] === (string)$app['name'] && json_encode($f['redirect_uris'], JSON_UNESCAPED_SLASHES) === (string)$app['redirect_uris'] && $f['homepage'] === (string)$app['homepage'];
    api_exec('UPDATE oauth_apps SET name = ?, description = ?, homepage = ?, redirect_uris = ?, verified = ? WHERE id = ?',
        'ssssii', [$f['name'], $f['description'], $f['homepage'], json_encode($f['redirect_uris'], JSON_UNESCAPED_SLASHES), $same ? (int)$app['verified'] : 0, $appId]);

    return ['ok' => true];
}

/** Un segreto nuovo per un'app riservata: quello di prima non vale piu'. */
function api_app_new_secret(int $userId, int $appId): ?string
{
    $secret = 'ccs_' . api_secret();
    $done = api_exec("UPDATE oauth_apps SET client_secret_token_hash = ? WHERE id = ? AND user_id = ? AND type = 'confidential'", 'sii', [api_hash($secret), $appId, $userId]);

    return $done > 0 ? $secret : null;
}

function api_app_delete(int $userId, int $appId): bool
{
    if (!api_row('SELECT id FROM oauth_apps WHERE id = ? AND user_id = ?', 'ii', [$appId, $userId])) {
        return false;
    }
    foreach (['oauth_tokens', 'oauth_codes', 'oauth_grants'] as $table) {
        api_exec("DELETE FROM {$table} WHERE app_id = ?", 'i', [$appId]);
    }

    return api_exec('DELETE FROM oauth_apps WHERE id = ? AND user_id = ?', 'ii', [$appId, $userId]) > 0;
}

// ── Collegamenti ────────────────────────────────────────────────────────────

function api_grants_list(int $userId): array
{
    return api_rows("SELECT g.id, g.scopes, g.created_at, g.last_used_at, a.name, a.homepage, a.redirect_uris, a.verified, a.status FROM oauth_grants g JOIN oauth_apps a ON a.id = g.app_id
        WHERE g.user_id = ? AND g.revoked_at IS NULL ORDER BY g.id DESC", 'i', [$userId]);
}

function api_grant_revoke(int $userId, int $grantId): bool
{
    $done = api_exec('UPDATE oauth_grants SET revoked_at = NOW() WHERE id = ? AND user_id = ? AND revoked_at IS NULL', 'ii', [$grantId, $userId]) > 0;
    api_exec('UPDATE oauth_tokens SET revoked_at = NOW() WHERE grant_id = ? AND user_id = ? AND revoked_at IS NULL', 'ii', [$grantId, $userId]);
    api_exec('DELETE FROM oauth_codes WHERE grant_id = ? AND user_id = ?', 'ii', [$grantId, $userId]);

    return $done;
}

/** Il dominio di un indirizzo, da mostrare. */
function api_host(string $uri): string
{
    $p = parse_url($uri);

    return strtolower((string)($p['host'] ?? '')) . (isset($p['port']) ? ':' . $p['port'] : '');
}
