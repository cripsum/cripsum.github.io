<?php
require_once '../config/session_init.php';
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/stats_tracker.php';
require_once '../includes/mission_tracker.php';
require_once '../includes/shop/gacha_catalog.php';

$contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
$accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
$isJsonRequest = strpos($contentType, 'application/json') !== false || strpos($accept, 'application/json') !== false;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

$defaultReturn = (isset($_SESSION['lang']) && $_SESSION['lang'] === 'en') ? '/en/shop.php' : '/it/shop.php';
$requestedReturn = (string)($_POST['return_to'] ?? $defaultReturn);
$allowedReturns = ['/it/shop.php', '/en/shop.php'];
$returnTo = in_array($requestedReturn, $allowedReturns, true) ? $requestedReturn : $defaultReturn;
$lang = strpos($returnTo, '/en/') === 0 ? 'en' : 'it';

if ($isJsonRequest) {
    header('Content-Type: application/json; charset=utf-8');
}

if (!isset($_SESSION['user_id'])) {
    if ($isJsonRequest) {
        http_response_code(401);
        echo json_encode(['status' => 'error', 'message' => $lang === 'en' ? 'Authentication required.' : 'Utente non autenticato.']);
    } else {
        header('Location: /' . $lang . '/accedi');
    }
    exit;
}

$userId = (int)$_SESSION['user_id'];

// Supporta sia il controller JavaScript (JSON) sia il form HTML di fallback.
$input = $isJsonRequest ? json_decode(file_get_contents('php://input'), true) : $_POST;
$input = is_array($input) ? $input : [];
$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? null);
if (!csrf_validate(is_string($csrf) ? $csrf : null)) {
    if ($isJsonRequest) {
        http_response_code(419);
        echo json_encode(['status' => 'error', 'message' => $lang === 'en' ? 'Session expired. Reload the page.' : 'Sessione scaduta. Ricarica la pagina.']);
    } else {
        header('Location: ' . $returnTo . '?conversion=expired');
    }
    exit;
}
$shardsToBuy = isset($input['shards']) ? (int)$input['shards'] : 0;

// Il tetto evita che una quantita' enorme faccia traboccare il costo.
if ($shardsToBuy <= 0 || $shardsToBuy > 1000000) {
    if ($isJsonRequest) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => $lang === 'en' ? 'Invalid Shard quantity.' : 'Quantità di shards non valida.']);
    } else {
        header('Location: ' . $returnTo . '?conversion=error');
    }
    exit;
}

// Il cambio si decide dal pannello admin (100 finche' non viene cambiato).
$costoGodos = $shardsToBuy * gacha_godos_per_shard($mysqli);

try {
    $mysqli->begin_transaction();

    // Lock riga utente per consistenza concorrenza
    $stmtUser = $mysqli->prepare('SELECT soldi, godoshards_balance FROM utenti WHERE id = ? FOR UPDATE');
    if (!$stmtUser) throw new Exception('Prepare select user fallito.');
    $stmtUser->bind_param('i', $userId);
    $stmtUser->execute();
    $user = $stmtUser->get_result()->fetch_assoc();
    $stmtUser->close();

    if (!$user) {
        throw new DomainException('Utente non trovato.');
    }

    $currentSoldi = (int)$user['soldi'];
    $currentShards = (int)$user['godoshards_balance'];

    if ($currentSoldi < $costoGodos) {
        throw new DomainException('Godos (punti) insufficienti per effettuare questa conversione.');
    }

    // Esegui conversione
    $nuoviSoldi = $currentSoldi - $costoGodos;
    $nuoveShards = $currentShards + $shardsToBuy;

    $stmtUpdate = $mysqli->prepare('UPDATE utenti SET soldi = ?, godoshards_balance = ? WHERE id = ?');
    if (!$stmtUpdate) throw new Exception('Prepare update balance fallito.');
    $stmtUpdate->bind_param('iii', $nuoviSoldi, $nuoveShards, $userId);
    $stmtUpdate->execute();
    $stmtUpdate->close();

    $mysqli->commit();

    if (!function_exists('cripsum_log_currency')) {
        require_once __DIR__ . '/../includes/user_audit.php';
    }
    cripsum_log_currency($mysqli, $userId, 'godos', -$costoGodos, 'currency_convert', null, "Conversione in {$shardsToBuy} Godo Shards", $currentSoldi, $nuoviSoldi);
    cripsum_log_currency($mysqli, $userId, 'shards', $shardsToBuy, 'currency_convert', null, "Convertiti da {$costoGodos} Godos", $currentShards, $nuoveShards);

    // ── Missioni e statistiche ───────────────────────────────────────────
    // Gli Shards guadagnati qui non passavano da nessuna parte: nel Rewind
    // `shards_earned` restava a zero anche per chi convertiva ogni giorno.
    try {
        stats_track($mysqli, $userId, 'shards_earned', $shardsToBuy);
        trackMissionProgress($mysqli, $userId, 'convert_shards');
    } catch (Throwable $trackErr) {
        error_log('[Tracking convert_godos_to_shards] ' . $trackErr->getMessage());
    }

    $payload = [
        'status' => 'success',
        'message' => $lang === 'en' ? 'Conversion completed successfully!' : 'Conversione completata con successo!',
        'soldi_rimasti' => $nuoviSoldi,
        'shards_rimaste' => $nuoveShards,
        'shards_acquistate' => $shardsToBuy,
        'costo_punti' => $costoGodos
    ];

    if ($isJsonRequest) {
        echo json_encode($payload);
    } else {
        header('Location: ' . $returnTo . '?conversion=success&shards=' . $shardsToBuy);
    }

} catch (Throwable $e) {
    $mysqli->rollback();

    // All'utente arrivano solo i due messaggi scritti qui sopra: un errore
    // del database prima finiva pari pari nella risposta.
    $message = $e->getMessage();
    if (!($e instanceof DomainException)) {
        error_log('[convert_godos_to_shards] utente ' . $userId . ': ' . $e->getMessage());
        $message = $lang === 'en' ? 'Conversion failed. Try again shortly.' : 'Conversione non riuscita. Riprova tra poco.';
    }

    if ($isJsonRequest) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => $message]);
    } else {
        header('Location: ' . $returnTo . '?conversion=error');
    }
}
