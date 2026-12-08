<?php

declare(strict_types=1);

/**
 * Cripsum™ — API Cripsumdle: stato della partita
 * GET /api/cripsumdle/state.php?mode=classic|zoom&daily=1|0[&new=1][&chars=1][&lang=it|en]
 */

require_once __DIR__ . '/../../config/session_init.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/cripsumdle_helpers.php';

mysqli_report(MYSQLI_REPORT_OFF);
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, private');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'code' => 'UNAUTHENTICATED', 'error' => 'Login required']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$userId = (int)$_SESSION['user_id'];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    @$mysqli->set_charset('utf8mb4');
}
checkBan($mysqli);

$lang = strtolower(trim((string)($_GET['lang'] ?? 'it'))) === 'en' ? 'en' : 'it';
$mode = strtolower(trim((string)($_GET['mode'] ?? 'classic'))) === 'zoom' ? 'zoom' : 'classic';
$isDaily = ($_GET['daily'] ?? '1') !== '0';
$forceNew = !$isDaily && !empty($_GET['new']);
$withChars = !empty($_GET['chars']);

try {
    $game = cd_bootstrap_game($mysqli, $userId, $mode, $isDaily, $forceNew);
    if ($game === null) {
        http_response_code(503);
        echo json_encode(['ok' => false, 'error' => $lang === 'en' ? 'No characters available.' : 'Nessun personaggio disponibile.']);
        exit;
    }

    $stats = cd_user_stats($mysqli, $userId);
    $today = cd_today();
    $todayBoard = $isDaily ? cd_today_board($mysqli, $today, $mode, 15) : ['count' => 0, 'rows' => []];

    $payload = [
        'ok' => true,
        'game' => cd_public_state($mysqli, $game, $lang, $stats),
        'stats' => $stats,
        'today_board' => $todayBoard,
    ];
    if ($withChars) {
        $payload['characters'] = cd_public_characters($mysqli, $lang);
    }

    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $lang === 'en' ? 'Unable to load Cripsumdle.' : 'Impossibile caricare Cripsumdle.']);
}
