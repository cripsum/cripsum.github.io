<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/discord_oauth.php';
require_once __DIR__ . '/../../includes/bot_auth.php';

header('Content-Type: application/json; charset=utf-8');

// 1. Authenticate Request
if (!cripsum_bot_request_authentic()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Access denied. Invalid or missing X-Cripsum-Bot-Key.']);
    exit;
}

// 2. Parse Input
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$discordId = isset($input['discord_id']) ? trim((string)$input['discord_id']) : '';

if (empty($discordId)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing discord_id in request body.']);
    exit;
}

// 3. Find Linked User
$stmt = $mysqli->prepare("SELECT id, username, soldi, last_discord_activity FROM utenti WHERE discord_id = ? AND COALESCE(LENGTH(discord_username), 0) > 0 ORDER BY id ASC LIMIT 1");
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database query preparation failed.']);
    exit;
}

$stmt->bind_param('s', $discordId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    // Return successfully but indicate that the user is not linked on the website
    echo json_encode(['ok' => true, 'linked' => false, 'message' => 'User not linked on Cripsum.com.']);
    exit;
}

// 4. Verify Activity Cooldown (max 1 coin per 60 seconds)
$userId = (int)$user['id'];

// I messaggi scritti dall'ultima chiamata: il bot li conta e li manda insieme
// (al massimo dieci per volta, una volta al minuto), e fanno avanzare le
// missioni di Discord anche quando la moneta e' in pausa.
$messages = max(0, min(10, (int)($input['messages'] ?? 1)));
if ($messages > 0) {
    try {
        require_once __DIR__ . '/../../includes/mission_tracker.php';
        trackMissionProgress($mysqli, $userId, 'discord_message', $messages);
    } catch (Throwable $error) {
        error_log('[activity] missione: ' . $error->getMessage());
    }
}

$lastActivity = $user['last_discord_activity'] ? strtotime($user['last_discord_activity']) : 0;
$timeNow = time();
$cooldownSeconds = 60;

if (($timeNow - $lastActivity) < $cooldownSeconds) {
    echo json_encode([
        'ok' => true,
        'linked' => true,
        'cooldown' => true,
        // Quanto manca: il bot lo ricorda e non richiama prima di allora.
        'retry_after' => max(1, $cooldownSeconds - ($timeNow - $lastActivity)),
        'username' => $user['username'],
        'soldi' => (int)$user['soldi'],
        'message' => 'Message registered, but activity is on cooldown.'
    ]);
    exit;
}

// 5. Add 1 Coin & Update Activity Timestamp
$newSoldi = (int)$user['soldi'] + 1;
$stmtUpdate = $mysqli->prepare("
    UPDATE utenti 
    SET soldi = ?, last_discord_activity = NOW() 
    WHERE id = ? 
    LIMIT 1
");

if ($stmtUpdate) {
    $stmtUpdate->bind_param('ii', $newSoldi, $userId);
    $stmtUpdate->execute();
    $stmtUpdate->close();

    if (!function_exists('cripsum_log_currency')) {
        require_once __DIR__ . '/../../includes/user_audit.php';
    }
    cripsum_log_currency($mysqli, $userId, 'godos', 1, 'bot_activity', null, 'Messaggio attivo su Discord', (int)$user['soldi'], $newSoldi);

    echo json_encode([
        'ok' => true,
        'linked' => true,
        'cooldown' => false,
        'username' => $user['username'],
        'soldi' => $newSoldi,
        'message' => '1 Coin added successfully.'
    ]);
} else {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Failed to update user balance.']);
}
exit;
