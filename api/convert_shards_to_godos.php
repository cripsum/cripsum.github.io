<?php
require_once '../config/session_init.php';
require_once '../config/database.php';
require_once '../includes/functions.php';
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

$shardsToConvert = isset($input['shards']) ? (int)$input['shards'] : 0;

if ($shardsToConvert <= 0 || $shardsToConvert > 1000000) {
    if ($isJsonRequest) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => $lang === 'en' ? 'Invalid Shard quantity.' : 'Quantità di shards non valida.']);
    } else {
        header('Location: ' . $returnTo . '?conversion=error');
    }
    exit;
}

// Stesso tasso di conversione inverso deciso dal pannello admin (es. 1 Shard = 100 Godos).
$rate = max(1, gacha_godos_per_shard($mysqli));
$godosRicevuti = $shardsToConvert * $rate;

try {
    $mysqli->begin_transaction();

    $stmtUser = $mysqli->prepare('SELECT soldi, godoshards_balance FROM utenti WHERE id = ? FOR UPDATE');
    if (!$stmtUser) {
        throw new Exception('Prepare select user fallito.');
    }
    $stmtUser->bind_param('i', $userId);
    $stmtUser->execute();
    $user = $stmtUser->get_result()->fetch_assoc();
    $stmtUser->close();

    if (!$user) {
        throw new DomainException($lang === 'en' ? 'User not found.' : 'Utente non trovato.');
    }

    $currentSoldi = (int)$user['soldi'];
    $currentShards = (int)$user['godoshards_balance'];

    if ($currentShards < $shardsToConvert) {
        throw new DomainException(
            $lang === 'en'
                ? 'Insufficient Godo Shards for this conversion.'
                : 'Godo Shards insufficienti per effettuare questa conversione.'
        );
    }

    $nuoviSoldi = $currentSoldi + $godosRicevuti;
    $nuoveShards = $currentShards - $shardsToConvert;

    $stmtUpdate = $mysqli->prepare('UPDATE utenti SET soldi = ?, godoshards_balance = ? WHERE id = ?');
    if (!$stmtUpdate) {
        throw new Exception('Prepare update balance fallito.');
    }
    $stmtUpdate->bind_param('iii', $nuoviSoldi, $nuoveShards, $userId);
    $stmtUpdate->execute();
    $stmtUpdate->close();

    $mysqli->commit();

    if (!function_exists('cripsum_log_currency')) {
        require_once __DIR__ . '/../includes/user_audit.php';
    }
    cripsum_log_currency($mysqli, $userId, 'shards', -$shardsToConvert, 'currency_convert', null, "Conversione in {$godosRicevuti} Godos", $currentShards, $nuoveShards);
    cripsum_log_currency($mysqli, $userId, 'godos', $godosRicevuti, 'currency_convert', null, "Convertiti da {$shardsToConvert} Godo Shards", $currentSoldi, $nuoviSoldi);

    $payload = [
        'status' => 'success',
        'message' => $lang === 'en' ? 'Conversion completed successfully!' : 'Conversione completata con successo!',
        'soldi_rimasti' => $nuoviSoldi,
        'shards_rimaste' => $nuoveShards,
        'shards_convertite' => $shardsToConvert,
        'godos_ricevuti' => $godosRicevuti,
    ];

    if ($isJsonRequest) {
        echo json_encode($payload);
    } else {
        header('Location: ' . $returnTo . '?conversion=success&godos=' . $godosRicevuti);
    }
} catch (Throwable $e) {
    $mysqli->rollback();

    $message = $e->getMessage();
    if (!($e instanceof DomainException)) {
        error_log('[convert_shards_to_godos] utente ' . $userId . ': ' . $e->getMessage());
        $message = $lang === 'en' ? 'Conversion failed. Try again shortly.' : 'Conversione non riuscita. Riprova tra poco.';
    }

    if ($isJsonRequest) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => $message]);
    } else {
        header('Location: ' . $returnTo . '?conversion=error');
    }
}
