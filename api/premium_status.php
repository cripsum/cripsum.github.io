<?php
/**
 * L'acquisto Premium e' gia' attivo? Lo chiede il checkout quando si torna da
 * Stripe, finche' non arriva il webhook. Con ?gift_to= risponde per il regalo
 * fatto da chi e' dentro a quella persona.
 */
require_once __DIR__ . '/../config/session_init.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/premium_order.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['ok' => false]);
    exit;
}

$giftTo = is_string($_GET['gift_to'] ?? null) ? trim($_GET['gift_to']) : '';
echo json_encode(['ok' => true, 'active' => cripsum_premium_order_done($mysqli, (int)$_SESSION['user_id'], $giftTo)]);
