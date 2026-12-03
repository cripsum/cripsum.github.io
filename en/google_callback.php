<?php
require_once '../config/session_init.php';
require_once '../config/database.php';
require_once '../auth/google_config.php';
require_once '../includes/functions.php';
require_once '../includes/auth/google_state.php';

// Google torna sempre allo stesso indirizzo: la lingua e' quella da cui si e' partiti.
$authLang = in_array($_SESSION['auth_lang'] ?? '', ['it', 'en'], true) ? $_SESSION['auth_lang'] : 'en';
$authText = static fn(string $it, string $en): string => $authLang === 'en' ? $en : $it;
$authStop = static function (string $message) use ($authLang): void {
    $_SESSION['login_message'] = $message;
    header('Location: /' . $authLang . '/accedi');
    exit();
};

$authState = auth_google_state_take($_GET['state'] ?? null);

if (!isset($_GET['code']) || !is_string($_GET['code'])) {
    $authStop($authText('Accesso con Google annullato.', 'Google sign in cancelled.'));
}

// Il giro deve essere partito da questo browser (includes/auth/google_state.php).
if (!$authState) {
    $authStop($authText('Accesso con Google scaduto. Riprova.', 'Google sign in expired. Please try again.'));
}

$ch = curl_init('https://oauth2.googleapis.com/token');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
    'client_id' => GOOGLE_CLIENT_ID,
    'client_secret' => GOOGLE_CLIENT_SECRET,
    'redirect_uri' => GOOGLE_REDIRECT_URI,
    'grant_type' => 'authorization_code',
    'code' => $_GET['code']
]));
$response = curl_exec($ch);
curl_close($ch);

$tokenData = json_decode($response, true);
if (!isset($tokenData['access_token'])) {
    $authStop($authText('Accesso con Google non riuscito. Riprova.', 'Google sign in failed. Please try again.'));
}

$ch = curl_init("https://www.googleapis.com/oauth2/v2/userinfo?access_token=" . $tokenData['access_token']);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$userInfoResponse = curl_exec($ch);
curl_close($ch);

$googleUser = json_decode($userInfoResponse, true);
if (!isset($googleUser['email'])) {
    $authStop($authText('Accesso con Google non riuscito. Riprova.', 'Google sign in failed. Please try again.'));
}

$google_id = $googleUser['id'];
$email = strtolower(trim($googleUser['email']));
$name = $googleUser['name'] ?? explode('@', $email)[0];

$stmt = $mysqli->prepare("SELECT id, username, email, password, google_id, profile_pic, ruolo, nsfw, richpresence, twofa_enabled, twofa_secret, isBannato, is_premium, banned_until FROM utenti WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    if ((int)($row['isBannato'] ?? 0) === 1) {
        $banned_until = $row['banned_until'] ?? null;
        if ($banned_until !== null && strtotime($banned_until) <= time()) {
            $stmt_unban = $mysqli->prepare("UPDATE utenti SET isBannato = 0, banned_until = NULL, motivo_ban = NULL WHERE id = ?");
            $stmt_unban->bind_param("i", $row['id']);
            $stmt_unban->execute();
            $stmt_unban->close();
            $row['isBannato'] = 0;
            $row['banned_until'] = null;
        } else {
            auth_record_login_attempt($mysqli, (int)$row['id'], $email, false, 'google_login_banned');
            // Google ha confermato l'email dell'account: basta per vedere il
            // provvedimento e chiedere un ricorso (includes/appeal_access.php).
            // Con la 2FA accesa si passa prima dal codice, come per entrare.
            if ((int)($row['twofa_enabled'] ?? 0) === 1 && !empty($row['twofa_secret'])) {
                $_SESSION['pending_2fa_user_id'] = (int)$row['id'];
                $_SESSION['pending_2fa_started_at'] = time();
                $_SESSION['pending_2fa_identifier'] = $email;
                $_SESSION['pending_2fa_redirect'] = 'banned';
                header('Location: /' . $authLang . '/verifica-2fa');
                exit();
            }
            require_once '../includes/appeal_access.php';
            appeal_access_grant((int)$row['id']);
            if (function_exists('auth_mark_banned_browser')) {
                auth_mark_banned_browser((int)$row['id']);
            }
            header('Location: /' . $authLang . '/banned');
            exit();
        }
    }

    if (!empty($row['password'])) {
        $_SESSION['pending_google_confirm'] = [
            'user_id' => (int)$row['id'],
            'email' => $email,
            'google_id' => $google_id,
            'started_at' => time(),
            'redirect' => $_SESSION['redirect_after_login'] ?? 'home'
        ];
        auth_record_login_attempt($mysqli, (int)$row['id'], $email, true, 'google_ok_password_pending');
        header('Location: /' . $authLang . '/confirm-google-password');
        exit();
    }

    if (empty($row['google_id'])) {
        $update = $mysqli->prepare("UPDATE utenti SET google_id = ? WHERE id = ?");
        $update->bind_param("si", $google_id, $row['id']);
        $update->execute();
    }

    if ((int)($row['twofa_enabled'] ?? 0) === 1 && !empty($row['twofa_secret'])) {
        $_SESSION['pending_2fa_user_id'] = (int)$row['id'];
        $_SESSION['pending_2fa_started_at'] = time();
        $_SESSION['pending_2fa_identifier'] = $email;
        $_SESSION['pending_2fa_redirect'] = $_SESSION['redirect_after_login'] ?? 'home';

        auth_record_login_attempt($mysqli, (int)$row['id'], $email, true, 'google_ok_2fa_pending');

        header('Location: /' . $authLang . '/verifica-2fa');
        exit();
    }

    auth_complete_login($row, $mysqli);
    auth_record_login_attempt($mysqli, (int)$row['id'], $email, true, 'google_login_ok');
} else {
    // Account nuovo: prima di crearlo serve la stessa spunta della
    // registrazione normale (eta' minima e Termini). I dati di Google restano
    // in sessione per un quarto d'ora e l'account nasce in
    // conferma-registrazione.
    $_SESSION['pending_google_signup'] = [
        'email' => $email,
        'google_id' => (string)$google_id,
        'name' => (string)$name,
        'started_at' => time(),
    ];
    header('Location: /' . $authLang . '/conferma-registrazione');
    exit();
}

$redirect = (string)($_SESSION['redirect_after_login'] ?? 'home');
unset($_SESSION['redirect_after_login']);
header('Location: ' . (preg_match('#^(/|https?://)#', $redirect) ? $redirect : '/' . $authLang . '/' . $redirect));
exit();
