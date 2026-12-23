<?php
require_once __DIR__ . '/../config/session_init.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/stripe_config.php';
require_once __DIR__ . '/../includes/premium_order.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metodo non consentito.');
}

// La lingua e' quella della pagina da cui si paga; senza, quella della sessione.
$lang = in_array($_POST['lang'] ?? '', ['it', 'en'], true) ? $_POST['lang'] : (($_SESSION['lang'] ?? '') === 'en' ? 'en' : 'it');
$giftTo = is_string($_POST['gift_to'] ?? null) ? ltrim(trim($_POST['gift_to']), '@') : '';
// Il nome scritto per un regalo non conta se poi si e' scelto «Per me».
if (($_POST['purchase_type'] ?? '') === 'self') {
    $giftTo = '';
}

/** Torna al checkout, che dice cos'e' successo accanto al punto giusto. */
$back = static function (string $error) use ($lang, &$giftTo): never {
    $query = ['error' => $error] + ($giftTo !== '' ? ['gift_to' => $giftTo] : []);
    header("Location: /{$lang}/checkout-premium?" . http_build_query($query));
    exit;
};

if (!isLoggedIn()) {
    header("Location: /{$lang}/accedi");
    exit;
}

if (!csrf_validate($_POST['csrf_token'] ?? null)) {
    $back('expired');
}

if (STRIPE_SECRET_KEY === '' || STRIPE_PRICE_ID === '') {
    error_log('Stripe checkout disabled: missing runtime credentials.');
    $back('unavailable');
}

// Senza la spunta del checkout (esecuzione immediata e rinuncia al recesso,
// art. 59 lett. o Codice del Consumo) non si apre nessun pagamento.
if (empty($_POST['waiver'])) {
    $back('waiver');
}

// Un regalo senza nome non deve diventare un acquisto per se'.
if (($_POST['purchase_type'] ?? '') === 'gift' && $giftTo === '') {
    $back('user_not_found');
}

$userId = (int)$_SESSION['user_id'];
$recipientId = $userId;
$isGift = false;

if ($giftTo !== '') {
    $stmt = $mysqli->prepare("SELECT id, is_premium FROM utenti WHERE username = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("s", $giftTo);
        $stmt->execute();
        $res = $stmt->get_result();
        $recipient = $res->fetch_assoc();
        $stmt->close();
        
        if (!$recipient) {
            $back('user_not_found');
        }
        
        if ((int)($recipient['is_premium'] ?? 0) === 1) {
            $back('already_premium');
        }
        
        $recipientId = (int)$recipient['id'];
        $isGift = true;
    }
} else {
    // Se acquista per sé, verifica che non sia già premium
    $stmt = $mysqli->prepare("SELECT is_premium FROM utenti WHERE id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $currUser = $res->fetch_assoc();
        $stmt->close();
        
        if ($currUser && (int)($currUser['is_premium'] ?? 0) === 1) {
            header("Location: /{$lang}/checkout-premium");
            exit;
        }
    }
}

$successUrl = cripsum_premium_return_url(STRIPE_SUCCESS_URL, $lang, 'success', $giftTo);
$cancelUrl = cripsum_premium_return_url(STRIPE_CANCEL_URL, $lang, 'cancel', $giftTo);

// Prep Stripe session parameters
$postData = http_build_query([
    'line_items[0][price]' => STRIPE_PRICE_ID,
    'line_items[0][quantity]' => 1,
    'mode' => 'payment',
    'client_reference_id' => $recipientId,
    'success_url' => $successUrl,
    'cancel_url' => $cancelUrl,
    'metadata[is_gift]' => $isGift ? '1' : '0',
    'metadata[buyer_id]' => $userId,
]);

// Call Stripe API using standard PHP cURL
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, 'https://api.stripe.com/v1/checkout/sessions');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
curl_setopt($ch, CURLOPT_USERPWD, STRIPE_SECRET_KEY . ':');
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/x-www-form-urlencoded'
]);

$response = curl_exec($ch);
$httpStatus = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpStatus === 200) {
    $session = json_decode($response, true);
    if (!empty($session['url'])) {
        header('Location: ' . $session['url']);
        exit;
    }
}

// Il motivo resta nel registro del server; chi compra torna al checkout.
$problem = is_string($response) ? (json_decode($response, true)['error']['message'] ?? '') : '';
error_log('Stripe checkout session failed with HTTP ' . $httpStatus . ($problem !== '' ? ': ' . $problem : ''));
$back('payment');
