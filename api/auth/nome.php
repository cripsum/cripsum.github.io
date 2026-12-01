<?php
declare(strict_types=1);

/**
 * GET ?nome=... — questo username si puo' prendere? Lo chiede il campo della
 * registrazione mentre si scrive (assets/auth/flow.js).
 *
 * Vale per gli ospiti: dice solo libero / preso / riservato / non valido, cose
 * che si vedono gia' aprendo il profilo. Delle email non dice niente: quelle si
 * controllano all'invio, dopo il reCAPTCHA.
 *
 * Limite: 40 controlli al minuto per sessione.
 */

require_once __DIR__ . '/../../config/session_init.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$now = time();
$checks = array_values(array_filter((array)($_SESSION['auth_name_checks'] ?? []), static fn($ts): bool => is_int($ts) && $ts > $now - 60));
if (count($checks) >= 40) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'state' => 'slow']);
    exit;
}
$checks[] = $now;
$_SESSION['auth_name_checks'] = $checks;
cripsum_release_session();

$name = $_GET['nome'] ?? '';
echo json_encode(['ok' => true, 'state' => auth_username_state($mysqli, is_string($name) ? $name : '')]);
