<?php

declare(strict_types=1);

/**
 * Compatibilità legacy: delega con sicurezza (POST + login + NSFW + rate-limit).
 */

require_once __DIR__ . '/../includes/goonland/bootstrap.php';

$userId = gl_require_access($mysqli, true, 'it');

$now = microtime(true);
$last = (float)($_SESSION['gl_last_click_at'] ?? 0.0);
if (($now - $last) >= 1.15) {
    $_SESSION['gl_last_click_at'] = $now;
    $stmt = $mysqli->prepare('UPDATE utenti SET clickgoon = COALESCE(clickgoon, 0) + 1 WHERE id = ?');
    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $stmt->close();
    }
}

gl_json(['ok' => true]);
