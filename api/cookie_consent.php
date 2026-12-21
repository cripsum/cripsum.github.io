<?php
/**
 * Consenso ai cookie: salva nell'account la scelta appena fatta nel banner,
 * cosi' vale anche sugli altri browser e dispositivi (includes/consent.php).
 *
 * Endpoint : POST /api/cookie_consent.php
 * Auth     : sessione PHP + token CSRF (header X-CSRF-Token)
 * Body     : JSON { "analytics": bool, "media": bool }
 * Risposta : { ok, time } — time e' l'ora del server, che consent.js rimette
 *            nel cookie: cosi' tutti i dispositivi confrontano lo stesso orologio.
 *
 * Chi non e' connesso non ha niente da salvare qui: la sua scelta sta solo
 * nel cookie.
 */
require_once __DIR__ . '/../config/session_init.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/consent.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$reply = static function (int $status, array $body): void {
    http_response_code($status);
    echo json_encode($body);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $reply(405, ['ok' => false, 'code' => 'METHOD_NOT_ALLOWED']);
}

if (!isLoggedIn()) {
    $reply(401, ['ok' => false, 'code' => 'UNAUTHENTICATED']);
}

$payload = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($payload)) {
    $reply(400, ['ok' => false, 'code' => 'BAD_REQUEST']);
}

if (!csrf_validate($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    $reply(419, ['ok' => false, 'code' => 'CSRF']);
}

$time = time();
$saved = cripsum_consent_save(
    $mysqli,
    (int)$_SESSION['user_id'],
    ($payload['analytics'] ?? false) === true,
    ($payload['media'] ?? false) === true,
    $time
);

// Senza tabella (migration non eseguita) la scelta resta nel cookie: non e' un errore da mostrare.
$reply(200, ['ok' => $saved, 'time' => $time]);
