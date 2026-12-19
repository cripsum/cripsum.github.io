<?php

/**
 * Cripsum™ — API Rewind: GET
 *
 * Restituisce il Rewind dell'utente autenticato, generandolo se la copia in
 * cache è scaduta.
 *
 * Endpoint : GET /api/rewind/get.php[?period=r365|all][&refresh=1]
 * Auth     : sessione PHP
 * Response : JSON
 */

require_once __DIR__ . '/../../config/session_init.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/rewind_helpers.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, private');

// Gli errori di questo endpoint finiscono a schermo cosi come sono:
// vanno risolti nella lingua di chi guarda.
$lang = rewind_request_lang();

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => rewind_msg('unauthenticated', $lang), 'code' => 'UNAUTHENTICATED']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => rewind_msg('method', $lang)]);
    exit;
}

$userId = (int)$_SESSION['user_id'];
checkBan($mysqli);

// Stessa porta della pagina: senza questo controllo il payload sarebbe
// raggiungibile lo stesso chiamando l'endpoint a mano.
$access = rewind_access($mysqli);
if (!$access['can_view']) {
    http_response_code(403);
    echo json_encode([
        'error'        => rewind_locked_message($lang),
        'code'         => 'PREMIUM_ONLY',
        // Il front-end disegna la schermata di blocco con questi: senza,
        // dovrebbe conoscere le date della finestra libera per conto suo.
        'window'       => [
            'label'    => rewind_free_window_label($lang),
            'opens_at' => (int)($access['window']['start'] ?? 0),
            'ends_at'  => (int)($access['window']['end'] ?? 0),
        ],
        'checkout_url' => '/' . $lang . '/checkout-premium',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!rewind_available($mysqli)) {
    http_response_code(503);
    echo json_encode([
        'error' => rewind_msg('schema_missing', $lang),
        'code'  => 'SCHEMA_MISSING',
    ]);
    exit;
}

// Il periodo: chi non e' Premium ha solo quello dell'edizione (gli ultimi
// 365 giorni); i Premium e lo staff scelgono anche «da sempre».
$periodKey = rewind_pick_period($access, isset($_GET['period']) ? (string)$_GET['period'] : null);

// Una rigenerazione forzata è cara: la concediamo al massimo ogni cinque
// minuti per sessione, così un pulsante premuto a ripetizione non diventa
// un modo per far lavorare il database a vuoto.
$refresh = !empty($_GET['refresh']);
if ($refresh) {
    $lastRefresh = (int)($_SESSION['rewind_last_refresh'] ?? 0);
    if ((time() - $lastRefresh) < 300) {
        $refresh = false;
    } else {
        $_SESSION['rewind_last_refresh'] = time();
    }
}

// La sessione non serve più da qui in avanti.
cripsum_release_session();

try {
    $payload = rewind_get_or_build($mysqli, $userId, $periodKey, $refresh);
} catch (Throwable $e) {
    error_log('[api/rewind/get] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => rewind_msg('internal', $lang)]);
    exit;
}

if ($payload === null) {
    http_response_code(500);
    echo json_encode(['error' => rewind_msg('build_failed', $lang)]);
    exit;
}

// L'ha aperto: il banner in home passa a «Rivedilo», il menu toglie «Nuovo».
rewind_mark_seen($mysqli, $userId, $periodKey);

// Occasione buona per far avanzare il lavoro schedulato: la richiesta è già
// asincrona e l'utente non aspetta questa parte.
rewind_maybe_precompute($mysqli);

$window = $access['window'] ?? [];
echo json_encode([
    'ok'     => true,
    'rewind' => $payload,
    // la card scelta l'ultima volta (rewind-cards.js, RW.cardStyle)
    'card_style' => rewind_card_style_get($mysqli, $userId, $periodKey),
    // cosa puo' scegliere chi guarda, e fino a quando e' aperto a tutti
    'access' => [
        'period'     => $periodKey,
        'periods'    => $access['periods'],
        'can_choose' => $access['can_choose'],
        'reason'     => $access['reason'],
        'edition'    => (int)($window['year'] ?? date('Y')),
        'window'     => [
            'active'  => !empty($window['active']),
            'ends_at' => (int)($window['end'] ?? 0),
            'label'   => rewind_free_window_label($lang),
        ],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
