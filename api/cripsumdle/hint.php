<?php

declare(strict_types=1);

/**
 * Cripsum™ — API Cripsumdle: sblocco indizio opzionale (dopo 3 o 5 errori)
 * POST /api/cripsumdle/hint.php  { mode, daily, level: 1|2, lang }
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
$mode = strtolower(trim((string)($input['mode'] ?? 'classic'))) === 'zoom' ? 'zoom' : 'classic';
$isDaily = !isset($input['daily']) || (bool)$input['daily'];
$level = (int)($input['level'] ?? 1);

try {
    $game = cd_bootstrap_game($mysqli, $userId, $mode, $isDaily, false);
    if ($game === null || ($game['status'] ?? 'playing') !== 'playing') {
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => $lang === 'en' ? 'Hint not available.' : 'Indizio non disponibile.']);
        exit;
    }

    $step = count($game['guesses'] ?? []);
    if ($level === 1 && $step < 3) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => $lang === 'en' ? 'Unlocks after 3 guesses.' : 'Si sblocca dopo 3 tentativi.']);
        exit;
    }
    if ($level === 2 && $step < 5) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => $lang === 'en' ? 'Unlocks after 5 guesses.' : 'Si sblocca dopo 5 tentativi.']);
        exit;
    }

    $game['hint_level'] = max((int)($game['hint_level'] ?? 0), min(2, max(1, $level)));
    cd_save_session_game($game);

    $stats = cd_user_stats($mysqli, $userId);
    echo json_encode([
        'ok' => true,
        'game' => cd_public_state($mysqli, $game, $lang, $stats),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $lang === 'en' ? 'Unable to unlock hint.' : 'Impossibile sbloccare l\'indizio.']);
}
