<?php

declare(strict_types=1);

/**
 * Cripsum™ — API Cripsumdle: condivisione verificata in Chat Globale.
 * POST /api/cripsumdle/share.php  { mode, daily, lang }
 *
 * Genera il testo lato server (impossibile falsificare il risultato) e usa
 * gc_send() con client_nonce univoco così non si può spammare lo stesso risultato.
 */

require_once __DIR__ . '/../../config/session_init.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/cripsumdle_helpers.php';
require_once __DIR__ . '/../../includes/chat_global.php';

mysqli_report(MYSQLI_REPORT_OFF);
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, private');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Login required']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$userId = (int)$_SESSION['user_id'];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    @$mysqli->set_charset('utf8mb4');
}
checkBan($mysqli);

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    $input = [];
}

$lang = strtolower(trim((string)($input['lang'] ?? 'it'))) === 'en' ? 'en' : 'it';
$isEn = $lang === 'en';
$mode = strtolower(trim((string)($input['mode'] ?? 'classic'))) === 'zoom' ? 'zoom' : 'classic';
$isDaily = !isset($input['daily']) || (bool)$input['daily'];

try {
    $game = cd_bootstrap_game($mysqli, $userId, $mode, $isDaily, false);
    if (!$game || ($game['status'] ?? 'playing') === 'playing') {
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => $isEn ? 'Finish the round before sharing.' : 'Completa prima la partita per condividere.']);
        exit;
    }

    $stats = cd_user_stats($mysqli, $userId);
    $catalog = cd_catalog($mysqli);
    $text = cd_share_text($game, $catalog, $lang, (int)($stats['daily_streak'] ?? 0));
    if ($text === '') {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Empty share text']);
        exit;
    }

    // Recupera il profilo chat dell'utente per gc_send()
    $stmt = $mysqli->prepare('SELECT id, username, ruolo, chat_timeout_until FROM utenti WHERE id = ? LIMIT 1');
    if (!$stmt) {
        throw new RuntimeException('User query failed');
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$u) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'User not found']);
        exit;
    }

    $ruolo = strtolower((string)($u['ruolo'] ?? 'utente'));
    $chatUser = [
        'id' => (int)$u['id'],
        'username' => (string)$u['username'],
        'ruolo' => $ruolo,
        'is_mod' => in_array($ruolo, ['admin', 'owner'], true),
        'chat_timeout_until' => $u['chat_timeout_until'] ?? null,
    ];

    $nonce = $isDaily
        ? 'cd:' . ($game['day'] ?: cd_today()) . ':' . $mode . ':' . $userId
        : 'cd:inf:' . $mode . ':' . $userId . ':' . (int)$game['target_id'] . ':' . count($game['guesses'] ?? []);

    gc_send($mysqli, $chatUser, [
        'message' => $text,
        'type' => 'text',
        'client_nonce' => $nonce,
    ]);

    echo json_encode([
        'ok' => true,
        'message' => $isEn ? 'Shared in Global Chat!' : 'Risultato condiviso in Chat Globale!',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    $code = ($e instanceof ChatError && $e->getCode() >= 400 && $e->getCode() < 600) ? $e->getCode() : 500;
    http_response_code($code);
    echo json_encode([
        'ok' => false,
        'error' => $e->getMessage() ?: ($isEn ? 'Unable to share in Global Chat.' : 'Impossibile condividere in Chat Globale.'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
