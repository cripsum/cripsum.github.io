<?php

declare(strict_types=1);

/**
 * POST /api/gacha/anticheat_verify.php
 *
 * Verifica il mini-challenge interattivo dell'anti-cheat lootbox (3 bersagli
 * numerati in ordine casuale) e, se corretto, sblocca le pull della sessione
 * restituendo un nuovo token anti-cheat.
 */

require_once __DIR__ . '/../../config/session_init.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/gacha/anticheat.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function gacha_ac_verify_out(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit();
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    gacha_ac_verify_out(405, ['ok' => false, 'status' => 'error', 'message' => 'Method not allowed']);
}

if (!isLoggedIn()) {
    gacha_ac_verify_out(401, ['ok' => false, 'status' => 'error', 'code' => 'NOT_LOGGED_IN', 'message' => 'Non autenticato']);
}

$raw = file_get_contents('php://input');
$input = $raw ? (json_decode($raw, true) ?? []) : [];
if (!is_array($input) || !$input) {
    $input = $_POST;
}

$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? null);
if (!csrf_validate(is_string($csrf) ? $csrf : null)) {
    gacha_ac_verify_out(419, ['ok' => false, 'status' => 'error', 'code' => 'CSRF_FAILED', 'message' => 'Sessione scaduta. Ricarica la pagina.']);
}

$userId = (int)$_SESSION['user_id'];
$banErr = gacha_ac_check_banned($mysqli, $userId);
if ($banErr !== null) {
    gacha_ac_verify_out(403, ['ok' => false] + $banErr);
}

$lang = (($input['lang'] ?? 'it') === 'en') ? 'en' : 'it';
$action = (string)($input['action'] ?? 'verify');

if ($action === 'refresh') {
    $st = &gacha_ac_state();
    gacha_ac_verify_out(200, [
        'ok' => true,
        'locked' => !empty($st['locked']),
        'wait_s' => max(0, (int)($st['lock_until'] ?? 0) - time()),
        'challenge' => !empty($st['locked']) ? gacha_ac_ensure_challenge($st, true) : null,
        'ac_token' => empty($st['locked']) ? gacha_ac_current_token() : null,
        'ac_salt' => empty($st['locked']) ? (string)($st['salt'] ?? '') : null,
        'ac_seq' => empty($st['locked']) ? (int)($st['seq'] ?? 0) : null,
    ]);
}

$res = gacha_ac_verify_challenge($input, $lang);
$http = (int)($res['http'] ?? 200);
unset($res['http']);

gacha_ac_verify_out($http, $res);
