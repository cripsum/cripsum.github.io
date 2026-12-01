<?php
// google_login.php
require_once '../config/session_init.php';
require_once '../auth/google_config.php';

// «Resta connesso» della pagina di login: ci si ritrova in auth_complete_login,
// dopo Google e l'eventuale conferma con password o 2FA.
$_SESSION['auth_remember_choice'] = ($_GET['resta'] ?? '1') === '0' ? 0 : 1;

$oauthUrl = "https://accounts.google.com/o/oauth2/auth?" . http_build_query([
    'client_id' => GOOGLE_CLIENT_ID,
    'redirect_uri' => GOOGLE_REDIRECT_URI,
    'response_type' => 'code',
    'scope' => 'email profile',
    'access_type' => 'online',
    'prompt' => 'select_account'
]);

header("Location: $oauthUrl");
exit();
