<?php
declare(strict_types=1);

/**
 * API pubbliche v1 — la parte comune: errori, rete, limiti, cache, risposta.
 *
 * Qui non si apre ne' la sessione ne' il database: una risposta in cache non
 * costa una connessione MySQL (l'hosting ne regge una ventina). Le rotte sono
 * in routes.php, chi le esegue in router.php.
 */

const API_VERSION = '1.0';
const API_SITE = 'https://cripsum.com';
const API_BASE = API_SITE . '/api/v1';

/** Richieste al minuto: per IP senza token, per token, per utente su tutti i suoi token. */
const API_LIMIT_IP = 60;
const API_LIMIT_TOKEN = 120;
const API_LIMIT_USER = 240;
/** Le ricerche costano di piu': quante al minuto per IP. */
const API_LIMIT_SEARCH = 20;
/** Token sbagliati al minuto per IP, poi 429: non si prova a indovinarli. */
const API_LIMIT_BAD_TOKEN = 15;

/** Quanto si ricorda che un utente non c'e' o non e' pubblico. */
const API_ERROR_TTL = 20;

/** Gli errori: stato HTTP e messaggio nelle due lingue. La documentazione legge da qui. */
const API_ERRORS = [
    'INVALID_PARAMETER' => [400, 'Parametro mancante o non valido.', 'Missing or invalid parameter.'],
    'UNAUTHORIZED' => [401, 'Serve un token valido.', 'A valid token is required.'],
    'INVALID_TOKEN' => [401, 'Il token non è valido, è scaduto o è stato revocato.', 'The token is invalid, expired or revoked.'],
    'INSUFFICIENT_SCOPE' => [403, 'Il token non ha lo scope richiesto.', 'The token does not have the required scope.'],
    'PROFILE_PRIVATE' => [403, 'Questo profilo non è visibile a tutti.', 'This profile is not public.'],
    'STATS_HIDDEN' => [403, 'Questo utente non mostra le statistiche nelle API.', 'This user does not share stats through the API.'],
    'NOT_FOUND' => [404, 'Risorsa non trovata.', 'Resource not found.'],
    'USER_NOT_FOUND' => [404, 'Utente non trovato.', 'User not found.'],
    'METHOD_NOT_ALLOWED' => [405, 'Metodo non consentito.', 'Method not allowed.'],
    'RATE_LIMITED' => [429, 'Troppe richieste. Riprova tra poco.', 'Too many requests. Try again shortly.'],
    'INTERNAL' => [500, 'Errore interno.', 'Internal error.'],
    'UPSTREAM' => [502, 'Il servizio collegato non ha risposto.', 'The upstream service did not respond.'],
    'BUSY' => [503, 'Server occupato, riprova tra un attimo.', 'Server busy, try again in a moment.'],
    'MAINTENANCE' => [503, 'Il sito è in manutenzione.', 'The site is under maintenance.'],
    'NOT_READY' => [503, 'Questa parte delle API non è ancora attiva.', 'This part of the API is not active yet.'],
];

/** Un errore da restituire a chi chiama. */
final class ApiError extends RuntimeException
{
    public function __construct(
        public readonly string $key,
        public readonly array $details = [],
        public readonly array $headers = []
    ) {
        parent::__construct($key);
    }

    public function status(): int
    {
        return API_ERRORS[$this->key][0] ?? 500;
    }
}

/** La lingua della richiesta; con un argomento la imposta. */
function api_lang(?string $set = null): string
{
    static $lang = 'it';
    if ($set !== null) {
        $lang = $set === 'en' ? 'en' : 'it';
        // I testi dei giochi (rt_t) seguono questa intestazione.
        $_SERVER['HTTP_X_CRIPSUM_LANG'] = $lang;
    }

    return $lang;
}

function api_t(string $it, string $en): string
{
    return api_lang() === 'en' ? $en : $it;
}

/** Un percorso del sito come indirizzo intero. */
function api_url(?string $path): ?string
{
    $path = trim((string)$path);
    if ($path === '') {
        return null;
    }

    return preg_match('#^https?://#i', $path) ? $path : API_SITE . '/' . ltrim($path, '/');
}

/** Una data del database (ora di Roma) come ISO 8601. */
function api_date($value): ?string
{
    if ($value === null || $value === '' || str_starts_with((string)$value, '0000')) {
        return null;
    }
    $ts = is_int($value) ? $value : strtotime((string)$value);

    return $ts ? date('c', $ts) : null;
}

// ── Chi chiama ──────────────────────────────────────────────────────────────

/** Le reti di Cloudflare, che sta davanti al sito (cloudflare.com/ips). */
const API_CLOUDFLARE = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20',
    '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
];

function api_ip_in(string $ip, string $cidr): bool
{
    [$net, $bits] = explode('/', $cidr);
    $a = @inet_pton($ip);
    $b = @inet_pton($net);
    if ($a === false || $b === false || strlen($a) !== strlen($b)) {
        return false;
    }
    $bits = (int)$bits;
    $bytes = intdiv($bits, 8);
    if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) {
        return false;
    }
    $rest = $bits % 8;

    return $rest === 0 || (ord($a[$bytes]) >> (8 - $rest)) === (ord($b[$bytes]) >> (8 - $rest));
}

/**
 * L'indirizzo di chi chiama. L'intestazione di Cloudflare vale solo se la
 * richiesta arriva davvero da Cloudflare: altrimenti chiunque se la scriverebbe.
 */
function api_client_ip(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    $forwarded = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
    if ($forwarded !== '' && filter_var($forwarded, FILTER_VALIDATE_IP)) {
        foreach (API_CLOUDFLARE as $cidr) {
            if (api_ip_in($ip, $cidr)) {
                return $forwarded;
            }
        }
    }

    return $ip;
}

/** Con cosa si conta un indirizzo: in IPv6 una persona ha un'intera rete /64. */
function api_ip_key(): string
{
    $ip = api_client_ip();
    $packed = @inet_pton($ip);
    if ($packed !== false && strlen($packed) === 16) {
        $ip = bin2hex(substr($packed, 0, 8));
    }

    return 'ip:' . $ip;
}

// ── Cartella privata ────────────────────────────────────────────────────────

/**
 * La cartella dei conteggi e della cache, o '' se non si puo' usare: allora
 * l'API funziona senza. Sta in secure/, gia' chiusa al web, col suo .htaccess.
 * Non contiene stato: cancellarla non perde niente.
 */
function api_dir(string $sub): string
{
    static $ok = [];
    if (isset($ok[$sub])) {
        return $ok[$sub];
    }

    $base = dirname(__DIR__, 2) . '/secure/api';
    $dir = $base . '/' . $sub;
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        return $ok[$sub] = '';
    }
    $guard = $base . '/.htaccess';
    if (!is_file($guard)) {
        $rules = "# Cache e conteggi delle API: niente da servire via web.\n"
            . "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n";
        if (@file_put_contents($guard, $rules) === false) {
            return $ok[$sub] = '';
        }
    }

    return $ok[$sub] = is_writable($dir) ? $dir : '';
}

// ── Limiti ──────────────────────────────────────────────────────────────────

/**
 * Conta una richiesta. I conteggi stanno in 64 file fissi: ogni chiave ne ha
 * uno, e nel file ci sono solo impronte, non indirizzi.
 *
 * @return array{ok:bool, limit:int, remaining:int, reset:int}
 */
function api_limit(string $key, int $max, int $window = 60): array
{
    $now = time();
    $reset = $now - ($now % $window) + $window;
    $free = ['ok' => true, 'limit' => $max, 'remaining' => $max, 'reset' => $reset];
    $dir = api_dir('limit');
    if ($dir === '') {
        return $free;
    }

    $hash = substr(hash('sha256', $key), 0, 24);
    $file = $dir . '/' . (hexdec(substr($hash, 0, 2)) % 64) . '.json';
    $handle = @fopen($file, 'c+');
    if (!$handle || !flock($handle, LOCK_EX)) {
        return $free;
    }

    $data = json_decode((string)stream_get_contents($handle), true);
    $data = is_array($data) ? $data : [];
    foreach ($data as $k => $v) {
        if (!is_array($v) || (int)($v[1] ?? 0) <= $now) {
            unset($data[$k]);
        }
    }
    $count = (int)($data[$hash][0] ?? 0) + 1;
    $data[$hash] = [min($count, $max + 1), $reset];

    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, (string)json_encode($data));
    flock($handle, LOCK_UN);
    fclose($handle);

    return ['ok' => $count <= $max, 'limit' => $max, 'remaining' => max(0, $max - $count), 'reset' => $reset];
}

/** Vero se una chiave non ha superato il suo limite. Non conta niente. */
function api_limit_peek(string $key, int $max): bool
{
    $dir = api_dir('limit');
    if ($dir === '') {
        return true;
    }
    $hash = substr(hash('sha256', $key), 0, 24);
    $data = json_decode((string)@file_get_contents($dir . '/' . (hexdec(substr($hash, 0, 2)) % 64) . '.json'), true);
    $row = is_array($data) ? ($data[$hash] ?? null) : null;

    return !is_array($row) || (int)$row[1] <= time() || (int)$row[0] <= $max;
}

/** Le intestazioni del limite piu' vicino a finire, mandate con la risposta. */
function api_limit_note(?array $set = null): ?array
{
    static $note = null;
    if ($set !== null && ($note === null || $set['remaining'] < $note['remaining'])) {
        $note = $set;
    }

    return $note;
}

/** Conta e, se il limite e' superato, ferma con 429. */
function api_require_limit(string $key, int $max): void
{
    $result = api_limit($key, $max);
    api_limit_note($result);
    if (!$result['ok']) {
        throw new ApiError('RATE_LIMITED', ['retry_after' => max(1, $result['reset'] - time())], ['Retry-After' => (string)max(1, $result['reset'] - time())]);
    }
}

// ── Cache ───────────────────────────────────────────────────────────────────

function api_cache_file(string $key): string
{
    $dir = api_dir('cache');

    return $dir === '' ? '' : $dir . '/' . sha1($key) . '.json';
}

function api_cache_get(string $key): ?array
{
    $file = api_cache_file($key);
    if ($file === '' || !is_file($file)) {
        return null;
    }
    $data = json_decode((string)@file_get_contents($file), true);
    if (!is_array($data) || ($data['key'] ?? '') !== $key || (int)($data['until'] ?? 0) <= time()) {
        return null;
    }

    return $data;
}

function api_cache_set(string $key, array $data, int $ttl): void
{
    $file = api_cache_file($key);
    if ($file === '' || $ttl <= 0) {
        return;
    }
    $json = api_json(['key' => $key, 'until' => time() + $ttl, 'at' => time()] + $data);
    if ($json === '' || strlen($json) > 2000000) {
        return;
    }
    // Prima su un file a parte: chi legge non trova mai una risposta a meta'.
    $tmp = $file . '.' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $json) === false || !@rename($tmp, $file)) {
        @unlink($tmp);
        return;
    }
    if (random_int(1, 100) === 1) {
        api_cache_sweep(dirname($file));
    }
}

/** Toglie i file scaduti, e i piu' vecchi se sono troppi. */
function api_cache_sweep(string $dir, int $keep = 3000): void
{
    $files = [];
    $handle = @opendir($dir);
    if (!$handle) {
        return;
    }
    while (($name = readdir($handle)) !== false) {
        $path = $dir . '/' . $name;
        $at = (int)@filemtime($path);
        if (str_ends_with($name, '.json') || str_contains($name, '.json.')) {
            if ($at < time() - 900) {
                @unlink($path);
            } else {
                $files[$path] = $at;
            }
        }
    }
    closedir($handle);
    if (count($files) > $keep) {
        asort($files);
        foreach (array_slice(array_keys($files), 0, count($files) - $keep) as $path) {
            @unlink($path);
        }
    }
}

// ── Risposta ────────────────────────────────────────────────────────────────

/** Le intestazioni di ogni risposta, anche degli errori. */
function api_headers(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    // Lettura da qualsiasi sito, ma senza cookie: l'API non li guarda mai.
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, HEAD, OPTIONS');
    header('Access-Control-Allow-Headers: Authorization, Content-Type, If-None-Match');
    header('Access-Control-Expose-Headers: ETag, Retry-After, X-RateLimit-Limit, X-RateLimit-Remaining, X-RateLimit-Reset');
    header('Access-Control-Max-Age: 86400');
    header('Cross-Origin-Resource-Policy: cross-origin');
    header('Vary: Authorization');
    header_remove('X-Powered-By');
}

function api_limit_headers(): void
{
    $note = api_limit_note();
    if ($note) {
        header('X-RateLimit-Limit: ' . $note['limit']);
        header('X-RateLimit-Remaining: ' . $note['remaining']);
        header('X-RateLimit-Reset: ' . $note['reset']);
    }
}

function api_json(mixed $body): string
{
    return (string)json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION);
}

/**
 * Una risposta riuscita. $data e' gia' JSON: dalla cache o appena fatta, esce
 * identica. $ttl 0 = mai in cache (dati personali).
 */
function api_send(string $data, ?array $pagination, int $ttl, int $at, bool $cached): never
{
    $meta = ['timestamp' => date('c', $at), 'cached' => $cached, 'version' => API_VERSION];
    if ($pagination !== null) {
        $meta['pagination'] = $pagination;
    }

    api_headers();
    api_limit_headers();

    if ($ttl > 0) {
        $left = max(1, $ttl - (time() - $at));
        // L'impronta e' dei dati, non dell'ora: se non e' cambiato niente resta la stessa.
        $etag = 'W/"' . substr(sha1($data . api_json((array)$pagination)), 0, 24) . '"';
        header('Cache-Control: public, max-age=' . $left);
        header('ETag: ' . $etag);
        $sent = array_map('trim', explode(',', (string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')));
        if (in_array($etag, $sent, true) || in_array(substr($etag, 2), $sent, true)) {
            http_response_code(304);
            exit;
        }
    } else {
        header('Cache-Control: private, no-store');
    }

    http_response_code(200);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
        echo '{"success":true,"data":' . $data . ',"meta":' . api_json($meta) . ',"error":null}';
    }
    exit;
}

function api_fail(ApiError $e): never
{
    api_headers();
    api_limit_headers();
    header('Cache-Control: no-store');
    if ($e->status() === 401) {
        header('WWW-Authenticate: Bearer realm="cripsum"' . ($e->key === 'INVALID_TOKEN' ? ', error="invalid_token"' : ''));
    } elseif ($e->key === 'INSUFFICIENT_SCOPE') {
        header('WWW-Authenticate: Bearer realm="cripsum", error="insufficient_scope", scope="' . ($e->details['required'] ?? '') . '"');
    }
    foreach ($e->headers as $name => $value) {
        header($name . ': ' . $value);
    }
    // Per ultimo: con WWW-Authenticate PHP rimette 401 da solo.
    http_response_code($e->status());

    $row = API_ERRORS[$e->key] ?? API_ERRORS['INTERNAL'];
    $error = ['code' => $e->key, 'message' => api_t($row[1], $row[2])];
    if ($e->details) {
        $error['details'] = $e->details;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
        echo api_json(['success' => false, 'data' => null, 'meta' => ['timestamp' => date('c'), 'cached' => false, 'version' => API_VERSION], 'error' => $error]);
    }
    exit;
}

// ── Database, solo quando serve ─────────────────────────────────────────────

/** La connessione del sito. Il sito in manutenzione chiude anche le API. */
function api_db(): mysqli
{
    static $db = null;
    if ($db instanceof mysqli) {
        return $db;
    }

    // Una pagina del sito (Impostazioni, consenso) ha gia' la sua connessione,
    // con la sua sessione e la sua manutenzione: si usa quella.
    if (($GLOBALS['mysqli'] ?? null) instanceof mysqli) {
        return $db = $GLOBALS['mysqli'];
    }

    if (!defined('CRIPSUM_STATELESS_REQUEST')) {
        define('CRIPSUM_STATELESS_REQUEST', true);
    }
    require_once __DIR__ . '/../../config/database.php';
    /** @var mysqli $mysqli */
    $db = $mysqli ?? ($GLOBALS['mysqli'] ?? null);
    if (!$db instanceof mysqli) {
        throw new ApiError('BUSY');
    }
    $GLOBALS['mysqli'] = $db;
    require_once __DIR__ . '/../functions.php';

    if (!empty(cripsum_maintenance_state($db)['enabled'])) {
        throw new ApiError('MAINTENANCE', [], ['Retry-After' => '600']);
    }

    return $db;
}

/** Righe di una SELECT; un errore diventa 500 senza dettagli fuori. */
function api_rows(string $sql, string $types = '', array $params = []): array
{
    $stmt = api_db()->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('prepare: ' . api_db()->error . ' | ' . substr($sql, 0, 160));
    }
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    if (!$stmt->execute()) {
        throw new RuntimeException('execute: ' . $stmt->error . ' | ' . substr($sql, 0, 160));
    }
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

function api_row(string $sql, string $types = '', array $params = []): ?array
{
    return api_rows($sql, $types, $params)[0] ?? null;
}

function api_value(string $sql, string $types = '', array $params = []): int
{
    $row = api_row($sql, $types, $params);

    return $row ? (int)array_values($row)[0] : 0;
}

/** Scrive e dice quante righe sono cambiate. */
function api_exec(string $sql, string $types = '', array $params = []): int
{
    $stmt = api_db()->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('prepare: ' . api_db()->error . ' | ' . substr($sql, 0, 160));
    }
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    if (!$stmt->execute()) {
        throw new RuntimeException('execute: ' . $stmt->error . ' | ' . substr($sql, 0, 160));
    }
    $count = $stmt->affected_rows;
    $stmt->close();

    return $count;
}

/** @return array{page:int, limit:int, total:int, pages:int} */
function api_pagination(int $page, int $limit, int $total): array
{
    return ['page' => $page, 'limit' => $limit, 'total' => $total, 'pages' => max(1, (int)ceil($total / max(1, $limit)))];
}

/** Quello che restituisce una rotta. */
function api_result(mixed $data, ?array $pagination = null): array
{
    return ['data' => $data, 'pagination' => $pagination];
}
