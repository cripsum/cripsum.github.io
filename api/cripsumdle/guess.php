<?php

declare(strict_types=1);

/**
 * Cripsum™ — API Cripsumdle: invio di un tentativo
 * POST /api/cripsumdle/guess.php  { mode, daily, character_id, lang }
 */

require_once __DIR__ . '/../../config/session_init.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/cripsumdle_helpers.php';
require_once __DIR__ . '/../../includes/stats_tracker.php';
require_once __DIR__ . '/../../includes/mission_tracker.php';
require_once __DIR__ . '/../../includes/achievements.php';

mysqli_report(MYSQLI_REPORT_OFF);
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, private');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'code' => 'UNAUTHENTICATED', 'error' => 'Login required']);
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

$raw = file_get_contents('php://input');
$input = json_decode($raw ?: '{}', true);
if (!is_array($input)) {
    $input = [];
}

$lang = strtolower(trim((string)($input['lang'] ?? 'it'))) === 'en' ? 'en' : 'it';
$isEn = $lang === 'en';
$mode = strtolower(trim((string)($input['mode'] ?? 'classic'))) === 'zoom' ? 'zoom' : 'classic';
$isDaily = !isset($input['daily']) || (bool)$input['daily'];
$charId = (int)($input['character_id'] ?? 0);

try {
    $catalog = cd_catalog($mysqli);
    if ($charId <= 0 || !isset($catalog[$charId])) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => $isEn ? 'Choose a valid character.' : 'Scegli un personaggio valido.']);
        exit;
    }

    $game = cd_bootstrap_game($mysqli, $userId, $mode, $isDaily, false);
    if ($game === null) {
        http_response_code(503);
        echo json_encode(['ok' => false, 'error' => $isEn ? 'No characters available.' : 'Nessun personaggio disponibile.']);
        exit;
    }

    if (($game['status'] ?? 'playing') !== 'playing') {
        http_response_code(409);
        echo json_encode(['ok' => false, 'code' => 'FINISHED', 'error' => $isEn ? 'This round is already finished.' : 'Questa partita è già terminata.']);
        exit;
    }

    $guesses = array_values(array_map('intval', $game['guesses'] ?? []));
    if (in_array($charId, $guesses, true)) {
        http_response_code(409);
        echo json_encode(['ok' => false, 'code' => 'REPEAT', 'error' => $isEn ? 'You already tried this character.' : 'Hai già provato questo personaggio.']);
        exit;
    }

    $guesses[] = $charId;
    $game['guesses'] = $guesses;

    $isWin = $charId === (int)$game['target_id'];
    if ($isWin) {
        $game['status'] = 'won';
    } elseif (count($guesses) >= CD_MAX_GUESSES) {
        $game['status'] = 'lost';
    }

    $finishedNow = $game['status'] !== 'playing';
    $godosAwarded = 0;
    $unlockedAch = [];

    if ($finishedNow) {
        $godosAwarded = cd_record_finish($mysqli, $userId, $game);

        // Statistiche / Rewind
        $tracked = ['cripsumdle_rounds' => 1];
        if ($isWin) {
            $tracked['cripsumdle_won'] = 1;
            if (count($guesses) === 1) {
                $tracked['cripsumdle_first_try'] = 1;
            }
            if ($isDaily) {
                $tracked['cripsumdle_daily_won'] = 1;
            }
            if ($mode === 'zoom') {
                $tracked['cripsumdle_zoom_won'] = 1;
            }
            if ($godosAwarded > 0) {
                $tracked['godos_earned'] = $godosAwarded;
            }
        }
        try {
            stats_track_many($mysqli, $userId, $tracked);
        } catch (Throwable $e) {
            error_log('[Cripsumdle stats] ' . $e->getMessage());
        }

        // Missioni giornaliere & settimanali
        try {
            trackMissionProgress($mysqli, $userId, 'play_cripsumdle');
            if ($isWin) {
                trackMissionProgress($mysqli, $userId, 'win_cripsumdle');
                if ($isDaily) {
                    trackMissionProgress($mysqli, $userId, 'cripsumdle_daily');
                }
            }
        } catch (Throwable $e) {
            error_log('[Cripsumdle missions] ' . $e->getMessage());
        }

        // Achievement automatici (sblocca subito e restituisce per toast)
        try {
            if (function_exists('ach_on_event') && $isWin) {
                $unlockedAch = ach_on_event($mysqli, $userId, 'win_cripsumdle') ?: [];
            }
        } catch (Throwable $e) {
            error_log('[Cripsumdle ach] ' . $e->getMessage());
        }
    }

    cd_save_session_game($game);

    $stats = cd_user_stats($mysqli, $userId);
    $todayBoard = $isDaily ? cd_today_board($mysqli, cd_today(), $mode, 15) : ['count' => 0, 'rows' => []];

    echo json_encode([
        'ok' => true,
        'game' => cd_public_state($mysqli, $game, $lang, $stats),
        'stats' => $stats,
        'today_board' => $todayBoard,
        'unlocked_achievements' => $unlockedAch,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $isEn ? 'Unable to submit guess.' : 'Impossibile inviare il tentativo.']);
}
