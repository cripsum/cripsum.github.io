<?php

declare(strict_types=1);

/**
 * Cripsum™ — API Cripsumdle: proxy immagine zoomata lato server (anti-cheat).
 * GET /api/cripsumdle/zoom.php?daily=1|0
 *
 * Ritaglia l'immagine con PHP GD in base al numero di tentativi effettuati:
 * il browser non riceve mai né l'URL né l'immagine intera prima della fine.
 */

require_once __DIR__ . '/../../config/session_init.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/cripsumdle_helpers.php';

mysqli_report(MYSQLI_REPORT_OFF);

if (!isLoggedIn()) {
    http_response_code(401);
    exit;
}

$userId = (int)$_SESSION['user_id'];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    @$mysqli->set_charset('utf8mb4');
}
checkBan($mysqli);

$isDaily = ($_GET['daily'] ?? '1') !== '0';

$game = cd_bootstrap_game($mysqli, $userId, 'zoom', $isDaily, false);
if (function_exists('cripsum_release_session')) {
    cripsum_release_session();
}

if (!$game) {
    http_response_code(404);
    exit;
}

$catalog = cd_catalog($mysqli);
$target = $catalog[(int)$game['target_id']] ?? null;
if (!$target || empty($target['local_img'])) {
    http_response_code(404);
    exit;
}

$bytes = @file_get_contents($target['local_img']);
if ($bytes === false || !function_exists('imagecreatefromstring')) {
    http_response_code(500);
    exit;
}

$src = @imagecreatefromstring($bytes);
if (!$src) {
    http_response_code(500);
    exit;
}

$w = imagesx($src);
$h = imagesy($src);
$finished = ($game['status'] ?? 'playing') !== 'playing';
$step = count($game['guesses'] ?? []);
$zoom = $finished
    ? 1.0
    : (CD_ZOOM_LEVELS[min($step, count(CD_ZOOM_LEVELS) - 1)] ?? 1.05);

$minSide = min($w, $h);
$cropSide = max(24, (int)round($minSide / $zoom));

$cx = (int)round(($w * max(15, min(85, (int)($game['crop_x'] ?? 50)))) / 100);
$cy = (int)round(($h * max(15, min(85, (int)($game['crop_y'] ?? 35)))) / 100);

$sx = max(0, min($w - $cropSide, $cx - intdiv($cropSide, 2)));
$sy = max(0, min($h - $cropSide, $cy - intdiv($cropSide, 2)));

$outSize = 420;
$dst = imagecreatetruecolor($outSize, $outSize);
$bg = imagecolorallocate($dst, 14, 14, 16);
imagefill($dst, 0, 0, $bg);
imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $outSize, $outSize, $cropSide, $cropSide);

// Primo tentativo in scala di grigi leggera per rendere lo Zoom più avvincente!
if (!$finished && $step === 0 && function_exists('imagefilter')) {
    @imagefilter($dst, IMG_FILTER_GRAYSCALE);
}

header('Content-Type: image/jpeg');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');

imagejpeg($dst, null, 88);
imagedestroy($dst);
imagedestroy($src);
