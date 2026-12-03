<?php

declare(strict_types=1);

/**
 * Shop Godos — pezzi comuni degli endpoint di api/cosmetics/.
 *
 * Ogni endpoint: cosm_api_begin('GET'|'POST') → utente controllato (login,
 * ban, shop aperto o staff), CSRF per le POST, sessione rilasciata, corpo
 * JSON letto. Le risposte sono sempre JSON {ok, ...} o {ok: false, error,
 * code}.
 */

require_once __DIR__ . '/../../config/session_init.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/loadout.php';

function cosm_api_reply(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit();
}

function cosm_api_fail(string $key, int $status, string $lang, array $vars = [], array $extra = []): never
{
    cosm_api_reply(['ok' => false, 'code' => $key, 'error' => cosm_t($key, $lang, $vars)] + $extra, $status);
}

/**
 * Prepara la richiesta e restituisce [mysqli, utente, input, lingua].
 * L'utente ha: id, soldi, godoshards_balance, ruolo, staff.
 */
function cosm_api_begin(string $method): array
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');

    global $mysqli;

    $raw = $method === 'POST' ? (string)file_get_contents('php://input') : '';
    $input = $raw !== '' ? json_decode($raw, true) : [];
    $input = is_array($input) ? $input : [];
    $lang = (($input['lang'] ?? $_GET['lang'] ?? 'it') === 'en') ? 'en' : 'it';

    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        cosm_api_fail('metodo', 405, $lang);
    }
    if (!isLoggedIn()) {
        cosm_api_fail('login', 401, $lang);
    }
    if ($method === 'POST') {
        $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? null);
        if (!csrf_validate(is_string($csrf) ? $csrf : null)) {
            cosm_api_fail('sessione', 419, $lang);
        }
    }

    $userId = (int)$_SESSION['user_id'];
    if (function_exists('cripsum_release_session')) {
        cripsum_release_session();
    }
    if (!$mysqli instanceof mysqli) {
        cosm_api_fail('errore', 503, $lang);
    }
    @$mysqli->set_charset('utf8mb4');

    $user = cosm_row($mysqli, 'SELECT id, soldi, godoshards_balance, ruolo, isBannato, banned_until FROM utenti WHERE id = ? LIMIT 1', 'i', [$userId]);
    if (!$user) {
        cosm_api_fail('login', 401, $lang);
    }
    if ((int)$user['isBannato'] === 1 && ($user['banned_until'] === null || strtotime((string)$user['banned_until']) > time())) {
        cosm_api_fail('bannato', 403, $lang);
    }
    if (!cosm_ready($mysqli)) {
        cosm_api_fail('preparazione', 503, $lang);
    }
    $user = [
        'id' => (int)$user['id'],
        'soldi' => (int)$user['soldi'],
        'shards' => (int)($user['godoshards_balance'] ?? 0),
        'ruolo' => (string)$user['ruolo'],
        'staff' => cosm_is_staff((string)$user['ruolo']),
    ];
    if (!cosm_can_use($mysqli, $user['ruolo'])) {
        cosm_api_fail('chiuso', 403, $lang);
    }

    return [$mysqli, $user, $input, $lang];
}

/** Esegue $fn e trasforma i rifiuti (CosmError) e gli errori in risposte. */
function cosm_api_run(string $lang, callable $fn): never
{
    try {
        cosm_api_reply(['ok' => true] + $fn());
    } catch (CosmError $e) {
        cosm_api_fail($e->key, $e->http, $lang, array_map(
            static fn($v) => is_int($v) ? cosm_num($v, $lang) : $v,
            $e->vars
        ), $e->extra);
    } catch (Throwable $e) {
        error_log('[cosm api] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        cosm_api_fail('errore', 500, $lang);
    }
}

/** Il guardaroba come lo vede la pagina. */
function cosm_api_loadout_view(array $loadout): array
{
    return [
        'slots' => $loadout['slots'],
        'badges' => $loadout['badges'] ?? [],
        'set_id' => $loadout['set_id'],
        'render' => $loadout['render'],
    ];
}
