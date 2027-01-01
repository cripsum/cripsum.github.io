<?php
/**
 * Avvisi di LiveKit, dal server della voce: chi è entrato, chi è uscito, stanza chiusa.
 *
 * Nessuna sessione: a garantire è la firma, fatta con la stessa chiave dei
 * permessi e calcolata anche sul contenuto (voice_hook_valid). Se qualcosa va
 * storto si risponde 500 e LiveKit riprova da solo.
 */
require_once __DIR__ . '/../../config/session_init.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/chat_config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/chat_v2_helpers.php';
require_once __DIR__ . '/../../includes/voice.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$body = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string)file_get_contents('php://input', false, null, 0, 200000) : '';
$header = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
if ($header === '' && function_exists('getallheaders')) {
    foreach (getallheaders() as $name => $value) {
        if (strcasecmp((string)$name, 'Authorization') === 0) {
            $header = (string)$value;
        }
    }
}
if ($body === '' || !voice_hook_valid($header, $body)) {
    http_response_code(401);
    echo '{"ok":false}';
    exit();
}

try {
    $data = json_decode($body, true);
    if (is_array($data) && voice_ready($mysqli)) {
        voice_hook($mysqli, $data);
    }
    echo '{"ok":true}';
} catch (Throwable $e) {
    error_log('[api/voice/hook] ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    http_response_code(500);
    echo '{"ok":false}';
}
