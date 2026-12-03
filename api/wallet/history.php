<?php
/**
 * Storico dei movimenti di Godos, Godo Shards e Frammenti di chi e' collegato.
 *
 * GET  ?currency=godos|shards|frammenti   (facoltativo)
 *      &direction=in|out                  (facoltativo)
 *      &before=<id>                       pagina successiva (next_cursor)
 *      &limit=1..50                       (25 se manca)
 *      &summary=1                         aggiunge saldi e ultimi 30 giorni
 *      &lang=it|en
 *
 * Mostra solo i movimenti dell'account della sessione: nessun id utente si
 * legge dalla richiesta. Le regole su cosa si vede stanno in
 * includes/wallet_history.php.
 */
require_once __DIR__ . '/../../config/session_init.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/wallet_history.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$reply = static function (array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit();
};

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    $reply(['ok' => false, 'error' => 'Metodo non consentito.'], 405);
}

if (!isLoggedIn()) {
    $reply(['ok' => false, 'error' => 'Non autenticato.'], 401);
}

$userId = (int)$_SESSION['user_id'];
cripsum_release_session();

$lang = ($_GET['lang'] ?? 'it') === 'en' ? 'en' : 'it';

if (isset($mysqli) && $mysqli instanceof mysqli) {
    @$mysqli->set_charset('utf8mb4');
}

try {
    $page = wallet_history_page($mysqli, $userId, [
        'currency' => (string)($_GET['currency'] ?? ''),
        'direction' => (string)($_GET['direction'] ?? ''),
        'before' => (int)($_GET['before'] ?? 0),
        'limit' => (int)($_GET['limit'] ?? 25),
    ], $lang);

    $payload = [
        'ok' => true,
        'available' => wallet_history_ready($mysqli),
        'today' => date('Y-m-d'),
        'yesterday' => date('Y-m-d', strtotime('-1 day')),
        'items' => $page['items'],
        'next_cursor' => $page['next_cursor'],
    ];

    if (!empty($_GET['summary'])) {
        $payload['summary'] = wallet_summary($mysqli, $userId);
    }

    $reply($payload);
} catch (Throwable $e) {
    error_log('[api/wallet/history] ' . $e->getMessage());
    $reply(['ok' => false, 'error' => 'Qualcosa è andato storto.'], 500);
}
