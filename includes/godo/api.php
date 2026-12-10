<?php

declare(strict_types=1);

/**
 * GODO! — gli endpoint (api/godo/*.php, ognuno chiama godo_api_main()).
 *
 * Regole comuni (come i Duelli):
 * - serve l'accesso; finche' GODO! non e' aperto a tutti (godo_settings
 *   public = 1) entra solo lo staff;
 * - le azioni che cambiano qualcosa sono solo POST con JSON e il token
 *   X-CSRF-Token della pagina; le letture solo GET;
 * - la sessione si chiude subito dopo i controlli, cosi' le richieste del
 *   tavolo non si mettono in fila tra loro;
 * - al browser vanno messaggi semplici con un codice (`code`); i dettagli
 *   degli errori restano nel log con un riferimento (`ref`).
 *
 * Il polling a riposo NON passa da qui: api/godo/rt.php legge solo il timbro.
 */

// Fuori da ogni funzione: config/database.php crea $mysqli nello spazio in cui viene incluso.
require_once __DIR__ . '/../../config/session_init.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/store.php';

function godo_api_routes(): array
{
    return [
        'hub' => ['GET', 'godo_ep_hub'],
        'room' => ['POST', 'godo_ep_room'],
        'state' => ['GET', 'godo_ep_state'],
        'act' => ['POST', 'godo_ep_act'],
        'chat' => ['POST', 'godo_ep_chat'],
        'friends' => ['GET', 'godo_ep_friends'],
    ];
}

function godo_api_main(string $endpoint): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');

    global $mysqli;
    $m = $mysqli;
    $route = godo_api_routes()[$endpoint] ?? null;
    if ($route === null) {
        godo_api_send(['ok' => false, 'error' => 'Not found', 'code' => 'NOT_FOUND'], 404);
    }
    $userId = (int)($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        godo_api_send(['ok' => false, 'error' => rt_t('Devi accedere.', 'You need to log in.'), 'code' => 'AUTH'], 401);
    }
    if (function_exists('checkBan')) {
        checkBan($m);
    }
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method !== $route[0]) {
        header('Allow: ' . $route[0]);
        godo_api_send(['ok' => false, 'error' => 'Method not allowed', 'code' => 'METHOD'], 405);
    }
    $in = $_GET;
    if ($method === 'POST') {
        $in = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($in)) {
            godo_api_send(['ok' => false, 'error' => rt_t('Richiesta non valida.', 'Invalid request.'), 'code' => 'BAD_JSON'], 400);
        }
        $token = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!function_exists('csrf_validate') || !csrf_validate($token)) {
            godo_api_send(['ok' => false, 'error' => rt_t('Sessione scaduta. Ricarica la pagina.', 'Session expired. Reload the page.'), 'code' => 'CSRF'], 419);
        }
    }
    $staff = godo_is_staff();
    if (function_exists('cripsum_release_session')) {
        cripsum_release_session();
    }
    if (!godo_db_ready($m)) {
        godo_api_send(['ok' => false, 'error' => rt_t('GODO! non è ancora pronto.', 'GODO! is not ready yet.'), 'code' => 'NOT_READY'], 503);
    }
    if (godo_settings($m)['public'] !== '1' && !$staff) {
        godo_api_send(['ok' => false, 'error' => rt_t('GODO! arriva presto.', 'GODO! is coming soon.'), 'code' => 'CLOSED'], 403);
    }
    try {
        $out = ($route[1])($m, $userId, $in);
        godo_api_send(['ok' => true] + $out, 200, $m);
    } catch (GodoUserError $e) {
        godo_api_send(['ok' => false, 'error' => $e->getMessage(), 'code' => $e->key] + $e->extra, $e->status, $m);
    } catch (Throwable $e) {
        $ref = bin2hex(random_bytes(4));
        error_log("[godo $ref] $endpoint: " . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
        godo_api_send(['ok' => false, 'error' => rt_t('Qualcosa è andato storto. Riprova.', 'Something went wrong. Try again.'), 'code' => 'SERVER', 'ref' => $ref], 500, $m);
    }
}

/** Risponde e chiude la connessione col browser; poi, col database ancora aperto, la pulizia. */
function godo_api_send(array $payload, int $status = 200, ?mysqli $m = null): never
{
    http_response_code($status);
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($m === null) {
        echo $body;
        exit;
    }
    ignore_user_abort(true);
    header('Content-Length: ' . strlen((string)$body));
    header('Connection: close');
    echo $body;
    while (ob_get_level() > 0) {
        @ob_end_flush();
    }
    @flush();
    if (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    } elseif (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    try {
        godo_maintenance($m);
        if (function_exists('ach_run_deferred')) {
            ach_run_deferred($m);
        }
    } catch (Throwable $e) {
        error_log('[godo] dopo la risposta: ' . $e->getMessage());
    }
    exit;
}

function godo_in_int(array $in, string $key, int $default = 0): int
{
    return isset($in[$key]) && is_numeric($in[$key]) ? (int)$in[$key] : $default;
}

function godo_in_str(array $in, string $key, int $max = 64): string
{
    return isset($in[$key]) && is_scalar($in[$key]) ? mb_substr(trim((string)$in[$key]), 0, $max) : '';
}

// ─────────────────────────────────────────────────────────────────────────

/** La lobby: la stanza in cui sei, le stanze aperte (filtri mode, space), le tue statistiche. */
function godo_ep_hub(mysqli $m, int $userId, array $in): array
{
    $mine = godo_room_of($m, $userId);
    $filters = ['mode' => in_array($in['mode'] ?? '', GODO_MODES, true) ? (string)$in['mode'] : '', 'space' => !empty($in['space'])];
    return [
        'room' => $mine ? ['id' => (int)$mine['id'], 'status' => (string)$mine['status'], 'code' => godo_code_display((string)$mine['code'])] : null,
        'rooms' => godo_room_list($m, $userId, $filters),
        'stats' => godo_stats_of($m, $userId),
    ];
}

/** Tutte le azioni sulla stanza (action = ...). */
function godo_ep_room(mysqli $m, int $userId, array $in): array
{
    $action = godo_in_str($in, 'action', 16);
    $roomId = godo_in_int($in, 'r');
    switch ($action) {
        case 'create':
            return godo_room_create($m, $userId, is_array($in['room'] ?? null) ? $in['room'] : $in);
        case 'join':
            $code = godo_code_parse(godo_in_str($in, 'code', 40));
            if ($roomId <= 0 && $code === '') {
                throw godo_user_error('Scrivi il codice della stanza.', 'Type the room code.', 400, 'NO_CODE');
            }
            return godo_room_join($m, $userId, $roomId, $code, !empty($in['spectate']));
        case 'quick':
            return godo_quick($m, $userId, godo_in_str($in, 'mode', 12));
        case 'leave':
            return godo_room_leave($m, $userId, $roomId);
        case 'settings':
            return godo_room_settings($m, $userId, $roomId, $in);
        case 'bot':
            return godo_room_bot_add($m, $userId, $roomId, godo_in_str($in, 'level', 12));
        case 'host':
            return godo_room_give_host($m, $userId, $roomId, godo_in_int($in, 'uid', 0));
        case 'close':
            return godo_room_shut($m, $userId, $roomId);
        case 'kick':
            return godo_room_kick($m, $userId, $roomId, godo_in_int($in, 'seat', -1), godo_in_int($in, 'uid', 0));
        case 'seat':
            return godo_room_seat($m, $userId, $roomId, isset($in['seat']) && $in['seat'] !== null ? godo_in_int($in, 'seat', -1) : null);
        case 'ready':
            return godo_room_ready($m, $userId, $roomId, !empty($in['ready']));
        case 'start':
            return godo_room_start($m, $userId, $roomId);
        case 'rematch':
            return godo_room_rematch($m, $userId, $roomId);
        case 'invite':
            return godo_room_invite($m, $userId, $roomId, godo_in_int($in, 'friend'));
    }
    throw godo_user_error('Azione non valida.', 'Invalid action.', 400, 'BAD_ACTION');
}

/** Lo stato del tavolo: r, since (ultimo evento visto), rv (versione stanza), c, rr (chat e reazioni). */
function godo_ep_state(mysqli $m, int $userId, array $in): array
{
    return godo_state_payload($m, $userId, godo_in_int($in, 'r'), godo_in_int($in, 'since', -1), godo_in_int($in, 'rv', -1),
        godo_in_int($in, 'c', -1), godo_in_int($in, 'rr', -1));
}

/** Una mossa; risponde con lo stato aggiornato (eventi dopo `since`). */
function godo_ep_act(mysqli $m, int $userId, array $in): array
{
    $roomId = godo_in_int($in, 'r');
    $a = godo_in_str($in, 'a', 12);
    $action = ['a' => $a];
    if (isset($in['cards']) && is_array($in['cards'])) {
        $action['cards'] = array_slice(array_map('intval', $in['cards']), 0, 12);
    }
    if (isset($in['color']) && is_string($in['color'])) {
        $action['color'] = substr($in['color'], 0, 1);
    }
    if (isset($in['target']) && is_numeric($in['target'])) {
        $action['target'] = (int)$in['target'];
    }
    if (!empty($in['godo'])) {
        $action['godo'] = 1;
    }
    godo_match_act($m, $userId, $roomId, godo_in_int($in, 'v', -1), $action);
    return godo_state_payload($m, $userId, $roomId, godo_in_int($in, 'since', -1), godo_in_int($in, 'rv', -1), -2, -2);
}

function godo_ep_chat(mysqli $m, int $userId, array $in): array
{
    if (!rt_has_table($m, 'godo_room_messages')) {
        throw godo_user_error('Chat non disponibile.', 'Chat not available.', 503, 'NO_CHAT');
    }
    return godo_message_send($m, $userId, godo_in_int($in, 'r'), godo_in_str($in, 'kind', 10), godo_in_str($in, 'body', 300));
}

function godo_ep_friends(mysqli $m, int $userId): array
{
    return ['friends' => godo_friends($m, $userId)];
}
