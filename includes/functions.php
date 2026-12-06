<?php

require_once __DIR__ . '/../config/email_config.php';
require_once __DIR__ . '/email_template.php';
require_once __DIR__ . '/user_audit.php';
require_once __DIR__ . '/security_helpers.php';
require_once __DIR__ . '/totp_helpers.php';
require_once __DIR__ . '/discord_notify.php';


/** Il link di verifica per chi si e' appena registrato. $lang e' la lingua della pagina da cui e' partito. */
function sendVerificationEmail($email, $username, $token, $lang = 'it')
{
    $site = defined('SITE_NAME') ? SITE_NAME : 'Cripsum™';
    $en = $lang === 'en';
    $link = rtrim(SITE_URL, '/') . '/' . ($en ? 'en' : 'it') . '/verifica-email?token=' . rawurlencode((string)$token);

    return cripsum_send_email((string)$email, ($en ? 'Verify your email - ' : 'Verifica la tua email - ') . $site, [
        'category' => 'account',
        'lang' => $en ? 'en' : 'it',
        'preheader' => $en ? 'Confirm your email address to activate your account.' : 'Conferma il tuo indirizzo email per attivare il tuo account.',
        'primary' => $en ? [
            'title' => 'Verify your email address',
            'intro' => 'Hi **' . (string)$username . '**, thanks for signing up to **' . $site . '**!',
            'body' => 'One click left: confirm your email address and your account is active.',
            'cta' => [
                'label' => 'Verify your email',
                'url' => $link,
                'show_fallback' => true,
                'fallback_label' => 'If the button does not work, copy this link:',
            ],
            'callout' => [
                'type' => 'info',
                'text' => 'For your safety this link expires in **24 hours**.',
            ],
            'secondary_note' => 'If you did not sign up to ' . $site . ', you can safely ignore this email.',
        ] : [
            'title' => 'Verifica il tuo indirizzo email',
            'intro' => 'Ciao **' . (string)$username . '**, grazie per esserti registrato su **' . $site . '**!',
            'body' => 'Ti manca solo un clic per confermare il tuo indirizzo email e attivare tutte le funzioni del tuo account.',
            'cta' => [
                'label' => 'Verifica la tua email',
                'url' => $link,
                'show_fallback' => true,
                'fallback_label' => 'Se il pulsante non funziona, copia questo link:',
            ],
            'callout' => [
                'type' => 'info',
                'text' => 'Questo link scadrà automaticamente tra **24 ore** per motivi di sicurezza.',
            ],
            'secondary_note' => 'Se non ti sei registrato su ' . $site . ', puoi tranquillamente ignorare questa email.',
        ],
    ]);
}

/** Il link di verifica per chi ha cambiato email dalle Impostazioni. */
function sendVerificationEmailChanged($email, $username, $token, $lang = 'it')
{
    $site = defined('SITE_NAME') ? SITE_NAME : 'Cripsum™';
    $en = $lang === 'en';
    $link = rtrim(SITE_URL, '/') . '/' . ($en ? 'en' : 'it') . '/verifica-email?token=' . rawurlencode((string)$token);

    return cripsum_send_email((string)$email, ($en ? 'Confirm your new email address - ' : 'Conferma il nuovo indirizzo email - ') . $site, [
        'category' => 'security',
        'lang' => $en ? 'en' : 'it',
        'preheader' => $en ? 'Confirm the change of your email address on ' . $site . '.' : 'Conferma la modifica del tuo indirizzo email su ' . $site . '.',
        'primary' => $en ? [
            'title' => 'Confirm your new email address',
            'intro' => 'Hi **' . (string)$username . '**, the email address of your **' . $site . '** account was changed.',
            'body' => 'To complete the change, confirm the new address with the button below.',
            'cta' => [
                'label' => 'Verify the new email',
                'url' => $link,
                'show_fallback' => true,
                'fallback_label' => 'If the button does not work, copy this link:',
            ],
            'callout' => [
                'type' => 'warn',
                'text' => 'This link expires in **24 hours**. If you did not ask for this change, contact us right away at **tos@cripsum.com**.',
            ],
        ] : [
            'title' => 'Conferma il nuovo indirizzo email',
            'intro' => 'Ciao **' . (string)$username . '**, l\'indirizzo email associato al tuo account **' . $site . '** è stato aggiornato.',
            'body' => 'Per completare la modifica, conferma il nuovo indirizzo cliccando sul pulsante qui sotto.',
            'cta' => [
                'label' => 'Verifica la nuova email',
                'url' => $link,
                'show_fallback' => true,
                'fallback_label' => 'Se il pulsante non funziona, copia questo link:',
            ],
            'callout' => [
                'type' => 'warn',
                'text' => 'Questo link scadrà tra **24 ore**. Se non hai richiesto tu questa modifica, contattaci subito a **tos@cripsum.com**.',
            ],
        ],
    ]);
}

function sendWelcomeEmail($email, $username, $lang = 'it')
{
    $site = defined('SITE_NAME') ? SITE_NAME : 'Cripsum™';
    $en = $lang === 'en';

    return cripsum_send_email((string)$email, ($en ? 'Welcome to ' : 'Benvenuto su ') . $site . '!', [
        'category' => 'account',
        'lang' => $en ? 'en' : 'it',
        'preheader' => $en ? 'Your account is active! Discover lootboxes, profiles and the community.' : 'Il tuo account è attivo! Scopri lootbox, profili e community.',
        'primary' => $en ? [
            'title' => 'Welcome to ' . $site . '!',
            'intro' => 'Hi **' . (string)$username . '**, your email address has been verified.',
            'body' => 'You can now sign in and use everything the community has:',
            'bullets' => [
                'Customize your **profile** with avatar, music, badges and bio',
                'Open **Lootboxes** and collect rare and secret characters',
                'Complete **missions and achievements** to earn Godos',
                'Join **chats, duels, Shitpost and Top Rimasti**',
            ],
            'cta' => [
                'label' => 'Sign in',
                'url' => rtrim(SITE_URL, '/') . '/en/accedi',
            ],
        ] : [
            'title' => 'Benvenuto su ' . $site . '!',
            'intro' => 'Ciao **' . (string)$username . '**, il tuo indirizzo email è stato verificato con successo.',
            'body' => 'Ora puoi accedere e usare tutte le funzioni della community:',
            'bullets' => [
                'Personalizza il tuo **profilo** con avatar, musica, badge e bio',
                'Apri le **Lootbox** e colleziona personaggi rari e segreti',
                'Completa **missioni e achievement** per guadagnare Godos',
                'Partecipa a **chat, duelli, Shitpost e Top Rimasti**',
            ],
            'cta' => [
                'label' => 'Accedi ora',
                'url' => rtrim(SITE_URL, '/') . '/it/accedi',
            ],
        ],
    ]);
}

function sendPremiumGiftEmail($email, $recipientUsername, $senderUsername)
{
    $site = defined('SITE_NAME') ? SITE_NAME : 'Cripsum™';
    $subject = (string)$senderUsername . ' ti ha regalato il Premium su ' . $site . '!';
    $url = rtrim(SITE_URL, '/');

    return cripsum_send_email((string)$email, $subject, [
        'category' => 'premium',
        'lang' => 'it',
        'preheader' => $senderUsername . ' ti ha regalato Cripsum™ Premium!',
        'primary' => [
            'title' => 'Hai ricevuto Cripsum™ Premium in regalo!',
            'intro' => 'Ciao **' . (string)$recipientUsername . '**, l\'utente **' . (string)$senderUsername . '** ti ha appena regalato **Cripsum™ Premium**!',
            'body' => 'Tutti i vantaggi sono già attivi sul tuo account:',
            'bullets' => [
                '**Badge Premium** esclusivo sul tuo profilo',
                '**25.000 Godos** bonus aggiunti subito al tuo saldo',
                '**500 Godos al giorno** riscattabili nelle Lootbox + **boost ×2** sulle missioni',
                '**Personalizzazione avanzata**: temi, cursori, musica, sfondi e **Cripsum Rewind** sempre sbloccato',
            ],
            'cta' => [
                'label' => 'Personalizza il tuo profilo',
                'url' => $url . '/it/edit-profile',
            ],
        ],
        'secondary' => [
            'title' => 'You received Cripsum™ Premium as a gift!',
            'intro' => 'Hi **' . (string)$recipientUsername . '**, **' . (string)$senderUsername . '** just gifted you **Cripsum™ Premium**!',
            'body' => 'Your Premium badge, 25,000 bonus Godos, daily lootbox claims, 2× mission rewards and full profile customization are already active.',
            'cta' => [
                'label' => 'Customize your profile',
                'url' => $url . '/en/edit-profile',
            ],
        ],
    ]);
}

function getPremiumGiftEmailTemplate($recipientUsername, $senderUsername)
{
    $url = rtrim(SITE_URL, '/');
    return cripsum_render_email([
        'category' => 'premium',
        'lang' => 'it',
        'primary' => [
            'title' => 'Hai ricevuto Cripsum™ Premium in regalo!',
            'intro' => 'Ciao **' . (string)$recipientUsername . '**, **' . (string)$senderUsername . '** ti ha regalato **Cripsum™ Premium**!',
            'cta' => ['label' => 'Personalizza il tuo profilo', 'url' => $url . '/it/edit-profile'],
        ],
    ])['html'];
}

function loginUser($mysqli, $email_or_username, $password)
{
    $result = auth_start_password_login($mysqli, $email_or_username, $password);

    if (is_array($result) && !empty($result['ok'])) {
        return true;
    }

    if (is_array($result) && !empty($result['twofa_required'])) {
        return '2FA_REQUIRED';
    }

    if (is_array($result) && !empty($result['message'])) {
        return $result['message'];
    }

    return false;
}

function isLoggedIn()
{
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function isAdmin()
{
    return isset($_SESSION['ruolo']) && $_SESSION['ruolo'] === 'admin';
}

function isOwner()
{
    return isset($_SESSION['ruolo']) && $_SESSION['ruolo'] === 'owner';
}

function isPremium()
{
    return isset($_SESSION['is_premium']) && (int)$_SESSION['is_premium'] === 1;
}

/**
 * Indirizzo di un asset con la versione presa dal file stesso.
 *
 * I `?v=1.2` scritti a mano vanno aggiornati a ogni modifica, e prima o poi
 * ci si dimentica: il browser continua a servire il vecchio file e sembra che
 * le modifiche non siano state applicate. Qui la versione è la data di
 * modifica del file, quindi cambia da sola quando il file cambia e resta
 * stabile finché non cambia.
 *
 * @param string $path percorso assoluto dalla radice del sito, es. /assets/x.js
 */
function cripsum_asset(string $path): string
{
    $stamp = @filemtime(__DIR__ . '/..' . $path);

    return $path . '?v=' . ($stamp !== false ? $stamp : '1');
}


function requireLogin()
{
    if (!isLoggedIn()) {
        header('Location: accedi');
        exit();
    }
}

function validateMessage($message)
{
    return strlen($message) <= 30;
}

function getUserRole()
{
    return $_SESSION['ruolo'] ?? 'utente';
}

function canDeleteMessage($messageUserId)
{
    $userRole = getUserRole();
    return $userRole === 'admin' || $userRole === 'owner' || $_SESSION['user_id'] == $messageUserId;
}

function setMessageTimeout()
{
    if (!isset($_SESSION['last_message_time'])) {
        $_SESSION['last_message_time'] = time();
        return true;
    }

    $currentTime = time();
    if (($currentTime - $_SESSION['last_message_time']) >= 5) {
        $_SESSION['last_message_time'] = $currentTime;
        return true;
    }

    return false;
}

function checkBan($mysqli)
{
    $lang = 'it';
    if (isset($_SERVER['REQUEST_URI']) && stripos($_SERVER['REQUEST_URI'], '/en/') !== false) {
        $lang = 'en';
    }

    if (isset($_COOKIE['banned']) && $_COOKIE['banned'] == '1') {
        header('Location: https://cripsum.com/' . $lang . '/banned');
        exit();
    }

    if (!isLoggedIn()) return;

    $user_id = $_SESSION['user_id'];
    $stmt = $mysqli->prepare("SELECT isBannato, banned_until FROM utenti WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        if ($row['isBannato'] == 1) {
            $banned_until = $row['banned_until'] ?? null;
            if ($banned_until !== null && strtotime($banned_until) <= time()) {
                $stmt2 = $mysqli->prepare("UPDATE utenti SET isBannato = 0, banned_until = NULL, motivo_ban = NULL WHERE id = ?");
                $stmt2->bind_param("i", $user_id);
                $stmt2->execute();
                $stmt2->close();
                return;
            }
            header('Location: https://cripsum.com/' . $lang . '/banned');
            exit();
        }
    }
}

function checkPermissions($mysqli, $requiredRole)
{
    $rolesHierarchy = ['utente' => 1, 'admin' => 2, 'owner' => 3];

    if (isLoggedIn()) {
        $stmt = $mysqli->prepare("SELECT ruolo FROM utenti WHERE id = ?");
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        if ($user) {
            $currentUserRole = $user['ruolo'];
            $_SESSION['ruolo'] = $currentUserRole;
        } else {
            $currentUserRole = 'utente';
        }
    } else {
        $currentUserRole = 'utente';
    }

    if ($rolesHierarchy[$currentUserRole] < $rolesHierarchy[$requiredRole]) {
        header('HTTP/1.1 403 Forbidden');
        echo 'Accesso negato. Non hai i permessi necessari per accedere a questa pagina. (skill issue)';
        exit();
    }
}

function logoutUser($database = null)
{
    if ($database === null) {
        global $mysqli;
        $database = $mysqli ?? null;
    }

    if ($database instanceof mysqli) {
        // The device row goes: a bio.cripsum.com session tied to it ends with it.
        auth_revoke_current_device_session($database);
    }

    auth_destroy_local_session();
    cripsum_sso_hint_cookie(false);
    header('Location: https://cripsum.com');
    exit();
}

function getCurrentUser($mysqli)
{
    if (!isLoggedIn()) {
        return null;
    }

    $stmt = $mysqli->prepare("
        SELECT id, username, email, profile_pic, data_creazione, ruolo, soldi, isBannato, nsfw
        FROM utenti 
        WHERE id = ?
    ");
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
    return $user ?: null;
}

function getUserProfile($mysqli, $userId)
{
    $stmt = $mysqli->prepare("
        SELECT id, username, email, profile_pic, data_creazione, ruolo, soldi, isBannato, nsfw
        FROM utenti 
        WHERE id = ?
    ");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
    return $user ?: null;
}

function updateUserProfile($mysqli, $userId, $username, $email, $profilePic)
{
    $stmt = $mysqli->prepare("
        UPDATE utenti 
        SET username = ?, email = ?, profile_pic = ? 
        WHERE id = ? 
    ");
    $stmt->bind_param("sssi", $username, $email, $profilePic, $userId);
    if ($stmt->execute()) {
        $stmt->close();
        return true;
    } else {
        $stmt->close();
        return 'Errore durante l\'aggiornamento del profilo';
    }
}

function deleteUserAccount($mysqli, $userId)
{
    $stmt = $mysqli->prepare("DELETE FROM utenti WHERE id = ?");
    $stmt->bind_param("i", $userId);
    if ($stmt->execute()) {
        auth_remember_cookie_clear();
        session_destroy();
        $stmt->close();
        return true;
    } else {
        $stmt->close();
        return 'Errore durante l\'eliminazione dell\'account';
    }
}

function updateUserSettings($mysqli, $userId, $username, $email, $password, $nsfw, $richpresence)
{
    $stmt = $mysqli->prepare("SELECT id FROM utenti WHERE username = ? AND id != ?");
    $stmt->bind_param("si", $username, $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        return "Il nome utente è già in uso";
    }

    $stmt = $mysqli->prepare("SELECT id FROM utenti WHERE email = ? AND id != ?");
    $stmt->bind_param("si", $email, $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        return "L'email è già in uso";
    }

    $currentEmailStmt = $mysqli->prepare("SELECT username, email, nsfw, richpresence FROM utenti WHERE id = ?");
    $currentEmailStmt->bind_param("i", $userId);
    $currentEmailStmt->execute();
    $currentEmailResult = $currentEmailStmt->get_result();
    $currentUser = $currentEmailResult->fetch_assoc();
    $currentEmailStmt->close();

    $oldUsername = (string)($currentUser['username'] ?? '');
    $oldEmail = (string)($currentUser['email'] ?? '');
    $emailChanged = ($oldEmail !== $email);
    $usernameChanged = (strcasecmp($oldUsername, (string)$username) !== 0);


    if (!empty($password)) {
        $passwordPolicyError = auth_password_policy_error((string)$password, (string)$username, (string)$email);
        if ($passwordPolicyError !== null) {
            return auth_password_policy_message($passwordPolicyError, 'it');
        }
        $hashedPassword = auth_password_hash_secure((string)$password);
        if ($emailChanged) {
            $emailToken = bin2hex(random_bytes(32));
            $stmt = $mysqli->prepare("UPDATE utenti SET username = ?, password = ?, nsfw = ?, richpresence = ?, email_verificata = 0, email_token = ?, email = ? WHERE id = ?");
            $stmt->bind_param("ssiissi", $username, $hashedPassword, $nsfw, $richpresence, $emailToken, $email, $userId);
        } else {
            $stmt = $mysqli->prepare("UPDATE utenti SET username = ?, password = ?, nsfw = ?, richpresence = ? WHERE id = ?");
            $stmt->bind_param("ssiii", $username, $hashedPassword, $nsfw, $richpresence, $userId);
        }
    } else {
        if ($emailChanged) {
            $emailToken = bin2hex(random_bytes(32));
            $stmt = $mysqli->prepare("UPDATE utenti SET username = ?, nsfw = ?, richpresence = ?, email_verificata = 0, email_token = ?, email = ? WHERE id = ?");
            $stmt->bind_param("siissi", $username, $nsfw, $richpresence, $emailToken, $email, $userId);
        } else {
            $stmt = $mysqli->prepare("UPDATE utenti SET username = ?, nsfw = ?, richpresence = ? WHERE id = ?");
            $stmt->bind_param("siii", $username, $nsfw, $richpresence, $userId);
        }
    }

    if ($stmt->execute()) {
        $currentTime = date('d/m/Y H:i:s');
        $currentIp = function_exists('auth_client_ip') ? auth_client_ip() : ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $deviceInfo = function_exists('auth_device_request_info') ? auth_device_request_info() : null;
        $userAgent = !empty($deviceInfo['device_name'])
            ? (string)$deviceInfo['device_name']
            : ($_SERVER['HTTP_USER_AGENT'] ?? 'Dispositivo sconosciuto');
        $locData = (!empty($password) || $emailChanged) && function_exists('auth_device_location_for_ip')
            ? auth_device_location_for_ip($mysqli, (string)$currentIp)
            : null;
        $locationIt = function_exists('auth_device_format_location') ? auth_device_format_location($locData, 'it') : 'Non disponibile';
        $locationEn = function_exists('auth_device_format_location') ? auth_device_format_location($locData, 'en') : 'Unavailable';

        if (!empty($password)) {
            // Una modifica della password invalida tutte le sessioni tranne quella corrente.
            auth_revoke_other_device_sessions($mysqli, (int)$userId);

            $titleIt = "Sicurezza: Password modificata";
            $titleEn = "Security: Password changed";

            $contentIt = "La password del tuo account Cripsum™ è stata modificata con successo.\n\n" .
                "**Dettagli dell'operazione:**\n" .
                "- **Data e ora:** " . $currentTime . "\n" .
                "- **Indirizzo IP:** " . $currentIp . "\n" .
                "- **Posizione approssimativa:** " . $locationIt . "\n" .
                "- **Dispositivo:** " . $userAgent . "\n\n" .
                "Se sei stato tu, puoi ignorare questo messaggio. Se non riconosci questa operazione, ti consigliamo di contattare immediatamente il supporto.";

            $contentEn = "The password for your Cripsum™ account has been successfully changed.\n\n" .
                "**Details of the Operation:**\n" .
                "- **Date and Time:** " . $currentTime . "\n" .
                "- **IP Address:** " . $currentIp . "\n" .
                "- **Approximate location:** " . $locationEn . "\n" .
                "- **Device:** " . $userAgent . "\n\n" .
                "If this was you, you can ignore this message. If you do not recognize this operation, we recommend contacting support immediately.";

            sendSecurityInboxMessage($mysqli, $userId, $titleIt, $titleEn, $contentIt, $contentEn);
        }

        if ($emailChanged) {
            $titleIt = "Sicurezza: Indirizzo email modificato";
            $titleEn = "Security: Email address changed";

            $contentIt = "L'indirizzo email associato al tuo account Cripsum™ è stato modificato.\n\n" .
                "**Dettagli dell'operazione:**\n" .
                "- **Nuovo indirizzo:** " . $email . "\n" .
                "- **Data e ora:** " . $currentTime . "\n" .
                "- **Indirizzo IP:** " . $currentIp . "\n" .
                "- **Posizione approssimativa:** " . $locationIt . "\n" .
                "- **Dispositivo:** " . $userAgent . "\n\n" .
                "Se sei stato tu, ti preghiamo di verificare il nuovo indirizzo tramite il link inviato alla tua casella di posta. Se non riconosci questa operazione, contatta immediatamente il supporto.";

            $contentEn = "The email address associated with your Cripsum™ account has been changed.\n\n" .
                "**Details of the Operation:**\n" .
                "- **New Email:** " . $email . "\n" .
                "- **Date and Time:** " . $currentTime . "\n" .
                "- **IP Address:** " . $currentIp . "\n" .
                "- **Approximate location:** " . $locationEn . "\n" .
                "- **Device:** " . $userAgent . "\n\n" .
                "If this was you, please verify the new address using the link sent to your inbox. If you do not recognize this operation, contact support immediately.";

            sendSecurityInboxMessage($mysqli, $userId, $titleIt, $titleEn, $contentIt, $contentEn);
        }

        if ($usernameChanged && function_exists('cripsum_log_activity')) {
            cripsum_log_activity($mysqli, (int)$userId, 'username_change', "Username cambiato da @{$oldUsername} a @{$username}", ['from' => $oldUsername, 'to' => $username]);
        }
        if ($emailChanged && function_exists('cripsum_log_activity')) {
            cripsum_log_activity($mysqli, (int)$userId, 'email_change', "Indirizzo email modificato", ['from' => $oldEmail, 'to' => $email]);
        }
        if (!empty($password) && function_exists('cripsum_log_activity')) {
            cripsum_log_activity($mysqli, (int)$userId, 'password_change', 'Password modificata dalle impostazioni');
        }
        if (!$usernameChanged && !$emailChanged && empty($password) && function_exists('cripsum_log_activity')) {
            $oldNsfw = (int)($currentUser['nsfw'] ?? 0);
            $oldRp = (int)($currentUser['richpresence'] ?? 0);
            if ($oldNsfw !== (int)$nsfw || $oldRp !== (int)$richpresence) {
                cripsum_log_activity($mysqli, (int)$userId, 'profile_update', 'Preferenze profilo aggiornate', ['nsfw' => (int)$nsfw, 'richpresence' => (int)$richpresence]);
            }
        }

        if ($emailChanged) {
            $_SESSION['username'] = $username;
            $_SESSION['email'] = $email;
            $_SESSION['nsfw'] = $nsfw;
            $_SESSION['richpresence'] = $richpresence;
            return true;
        } else {
            $_SESSION['username'] = $username;
            $_SESSION['nsfw'] = $nsfw;
            $_SESSION['richpresence'] = $richpresence;
            return true;
        }
    } else {
        return "Errore durante l'aggiornamento";
    }
}

/**
 * Quanto puo' essere vecchio `utenti.ultimo_accesso` per dire online un
 * utente. Il battito di attivita' parte ogni 25 secondi da una scheda in uso:
 * 30 secondi reggono un battito in ritardo, non una scheda chiusa.
 *
 * La usano il profilo e il pannello admin, cosi' dicono online le stesse persone.
 */
if (!defined('USER_ONLINE_WINDOW_SECONDS')) {
    define('USER_ONLINE_WINDOW_SECONDS', 30);
}

function isUserOnline($mysqli, $user_id)
{
    $ultimo_accesso = null;

    $time_limit = date('Y-m-d H:i:s', strtotime('-' . USER_ONLINE_WINDOW_SECONDS . ' seconds'));
    $stmt = $mysqli->prepare("SELECT ultimo_accesso FROM utenti WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->bind_result($ultimo_accesso);
    $stmt->fetch();
    $stmt->close();

    if (!$ultimo_accesso) return false;
    return ($ultimo_accesso > $time_limit);
}

function getUltimoAccesso($mysqli, $user_id)
{
    $ultimo_accesso = null;

    $stmt = $mysqli->prepare("SELECT ultimo_accesso FROM utenti WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->bind_result($ultimo_accesso);
    $stmt->fetch();
    $stmt->close();

    return $ultimo_accesso;
}

function getUnreadMessagesCount($mysqli, $userId)
{
    $userId = (int)$userId;

    // 1. Count unread traditional messages
    $stmt = $mysqli->prepare("
        SELECT COUNT(*) AS c 
        FROM site_message_recipients 
        WHERE recipient_id = ? AND is_read = 0 AND is_archived = 0
    ");
    if (!$stmt) return 0;
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    $unreadMessages = (int)($row['c'] ?? 0);

    // 2. Count unread open tickets
    $unreadTickets = 0;
    $isAdmin = false;
    if (isset($_SESSION['ruolo'])) {
        $isAdmin = ($_SESSION['ruolo'] === 'admin' || $_SESSION['ruolo'] === 'owner');
    } else {
        $stmtRole = $mysqli->prepare("SELECT ruolo FROM utenti WHERE id = ?");
        if ($stmtRole) {
            $stmtRole->bind_param("i", $userId);
            $stmtRole->execute();
            $resRole = $stmtRole->get_result();
            if ($rowRole = $resRole->fetch_assoc()) {
                $isAdmin = ($rowRole['ruolo'] === 'admin' || $rowRole['ruolo'] === 'owner');
            }
            $stmtRole->close();
        }
    }

    if ($isAdmin) {
        // Admins see notifications for any open ticket where admin_read = 0
        $stmtTickets = $mysqli->prepare("SELECT COUNT(*) AS c FROM site_tickets WHERE admin_read = 0 AND status = 'open'");
    } else {
        // Regular users see notifications for their own open tickets where user_read = 0
        $stmtTickets = $mysqli->prepare("SELECT COUNT(*) AS c FROM site_tickets WHERE user_id = ? AND user_read = 0 AND status = 'open'");
    }

    if ($stmtTickets) {
        if (!$isAdmin) {
            $stmtTickets->bind_param("i", $userId);
        }
        $stmtTickets->execute();
        $resTickets = $stmtTickets->get_result();
        if ($rowTickets = $resTickets->fetch_assoc()) {
            $unreadTickets = (int)($rowTickets['c'] ?? 0);
        }
        $stmtTickets->close();
    }

    return $unreadMessages + $unreadTickets;
}

/**
 * Numero del badge «Chat» in navbar: quante chat aspettano qualcosa da te.
 *
 * Conta le conversazioni private e i gruppi con messaggi non letti (non i
 * singoli messaggi), più le richieste di messaggio e gli inviti ai gruppi.
 * Il conto vero sta in cc_unread_summary(), lo stesso che usano la pagina
 * delle chat e gli avvisi in tempo reale, così i tre numeri coincidono.
 *
 * La navbar sta su ogni pagina: qualunque errore qui deve valere zero e non
 * interrompere il resto.
 */
function getUnreadPrivateChatsCount($mysqli, $userId)
{
    try {
        require_once __DIR__ . '/chat_groups.php';
        $summary = cc_unread_summary($mysqli, (int)$userId);
        return (int)$summary['chats'] + (int)$summary['requests'] + (int)$summary['invites'];
    } catch (Throwable $e) {
        return 0;
    }
}

function claimMessageRewards($mysqli, $userId, $messageId)
{
    $userId = (int)$userId;
    $messageId = (int)$messageId;

    // Controlla se la riga del destinatario esiste ed i premi non sono ancora stati riscattati
    $stmt = $mysqli->prepare("
        SELECT id, claimed_at 
        FROM site_message_recipients 
        WHERE recipient_id = ? AND message_id = ?
    ");
    if (!$stmt) return ['ok' => false, 'error' => 'Errore nel database.'];

    $stmt->bind_param("ii", $userId, $messageId);
    $stmt->execute();
    $res = $stmt->get_result();
    $recipient = $res->fetch_assoc();
    $stmt->close();

    if (!$recipient) {
        return ['ok' => false, 'error' => 'Messaggio non trovato.'];
    }

    if ($recipient['claimed_at'] !== null) {
        return ['ok' => false, 'error' => 'Premi già riscattati.'];
    }

    // Recupera i premi associati al messaggio
    $stmtRewards = $mysqli->prepare("
        SELECT reward_type, reward_value, quantity 
        FROM site_message_rewards 
        WHERE message_id = ?
    ");
    if (!$stmtRewards) return ['ok' => false, 'error' => 'Errore nel recupero dei premi.'];

    $stmtRewards->bind_param("i", $messageId);
    $stmtRewards->execute();
    $resRewards = $stmtRewards->get_result();
    $rewards = $resRewards->fetch_all(MYSQLI_ASSOC);
    $stmtRewards->close();

    if (empty($rewards)) {
        return ['ok' => false, 'error' => 'Questo messaggio non contiene premi.'];
    }

    $mysqli->begin_transaction();

    $claimedList = [];

    try {
        // Il riscatto si segna PRIMA di consegnare i premi, e solo se non era
        // gia' segnato. Il controllo qui sopra da solo non bastava: due
        // richieste partite insieme lo passavano entrambe e i premi
        // arrivavano due volte. Cosi' la seconda aspetta la prima su questa
        // riga, poi non trova piu' niente da aggiornare. Se una consegna
        // fallisce il rollback toglie anche il segno.
        $stmtClaim = $mysqli->prepare("
            UPDATE site_message_recipients
            SET claimed_at = NOW(), is_read = 1, read_at = COALESCE(read_at, NOW())
            WHERE recipient_id = ? AND message_id = ? AND claimed_at IS NULL
        ");
        $stmtClaim->bind_param("ii", $userId, $messageId);
        $stmtClaim->execute();
        $claimedNow = $stmtClaim->affected_rows > 0;
        $stmtClaim->close();

        if (!$claimedNow) {
            $mysqli->rollback();
            return ['ok' => false, 'error' => 'Premi già riscattati.'];
        }

        foreach ($rewards as $reward) {
            $type = $reward['reward_type'];
            $val = $reward['reward_value'];
            $qty = (int)$reward['quantity'];

            if ($type === 'points') {
                $points = (int)$val * $qty;
                $stmt = $mysqli->prepare("UPDATE utenti SET soldi = soldi + ? WHERE id = ?");
                $stmt->bind_param("ii", $points, $userId);
                $stmt->execute();
                $stmt->close();
                $claimedList[] = [
                    'type' => 'points',
                    'amount' => $points,
                    'label' => $points . ' Godos'
                ];
            } elseif ($type === 'godoshards') {
                $shards = (int)$val * $qty;
                $stmt = $mysqli->prepare("UPDATE utenti SET godoshards_balance = godoshards_balance + ? WHERE id = ?");
                $stmt->bind_param("ii", $shards, $userId);
                $stmt->execute();
                $stmt->close();
                $claimedList[] = [
                    'type' => 'godoshards',
                    'amount' => $shards,
                    'label' => $shards . ' Godo Shards'
                ];
            } elseif ($type === 'character') {
                $charId = (int)$val;

                if (!function_exists('gacha_add_character_to_inventory')) {
                    require_once __DIR__ . '/gacha_helpers.php';
                }

                $charName = "Personaggio #$charId";
                $stmtChar = $mysqli->prepare("SELECT nome FROM personaggi WHERE id = ?");
                if ($stmtChar) {
                    $stmtChar->bind_param("i", $charId);
                    $stmtChar->execute();
                    $stmtChar->bind_result($charName);
                    $stmtChar->fetch();
                    $stmtChar->close();
                }

                gacha_add_character_to_inventory($mysqli, $userId, $charId);

                $claimedList[] = [
                    'type' => 'character',
                    'id' => $charId,
                    'label' => $charName
                ];
            } elseif ($type === 'badge') {
                $badgeId = (int)$val;

                $badgeName = "Badge #$badgeId";
                $stmtBadge = $mysqli->prepare("SELECT name FROM custom_badges WHERE id = ?");
                if ($stmtBadge) {
                    $stmtBadge->bind_param("i", $badgeId);
                    $stmtBadge->execute();
                    $stmtBadge->bind_result($badgeName);
                    $stmtBadge->fetch();
                    $stmtBadge->close();
                }

                $stmtAdd = $mysqli->prepare("
                    INSERT INTO user_custom_badges (utente_id, badge_id, is_visible)
                    SELECT ?, ?, 1
                    FROM DUAL
                    WHERE NOT EXISTS (
                        SELECT 1 FROM user_custom_badges WHERE utente_id = ? AND badge_id = ?
                    )
                ");
                $stmtAdd->bind_param("iiii", $userId, $badgeId, $userId, $badgeId);
                $stmtAdd->execute();
                $stmtAdd->close();

                $claimedList[] = [
                    'type' => 'badge',
                    'id' => $badgeId,
                    'label' => $badgeName
                ];
            } elseif ($type === 'cosmetic') {
                $itemId = (int)$val;
                $cosmRow = null;
                $stmtCosm = $mysqli->prepare("
                    SELECT i.id, i.slot, i.name_it, i.name_en, i.badge_id, si.set_id
                    FROM cosmetic_items i
                    LEFT JOIN cosmetic_set_items si ON si.item_id = i.id
                    WHERE i.id = ?
                    LIMIT 1
                ");
                if ($stmtCosm) {
                    $stmtCosm->bind_param("i", $itemId);
                    $stmtCosm->execute();
                    $cosmRow = $stmtCosm->get_result()->fetch_assoc() ?: null;
                    $stmtCosm->close();
                }

                if ($cosmRow) {
                    $stmtGrant = $mysqli->prepare("
                        INSERT IGNORE INTO user_cosmetics (user_id, item_id, source, price_paid)
                        VALUES (?, ?, 'premio', 0)
                    ");
                    if ($stmtGrant) {
                        $stmtGrant->bind_param("ii", $userId, $itemId);
                        $stmtGrant->execute();
                        $stmtGrant->close();
                    }

                    if ((string)$cosmRow['slot'] === 'badge' && !empty($cosmRow['badge_id'])) {
                        $cosmBadgeId = (int)$cosmRow['badge_id'];
                        $stmtCosmBadge = $mysqli->prepare("
                            INSERT INTO user_custom_badges (utente_id, badge_id, is_visible)
                            SELECT ?, ?, 1
                            FROM DUAL
                            WHERE NOT EXISTS (
                                SELECT 1 FROM user_custom_badges WHERE utente_id = ? AND badge_id = ?
                            )
                        ");
                        if ($stmtCosmBadge) {
                            $stmtCosmBadge->bind_param("iiii", $userId, $cosmBadgeId, $userId, $cosmBadgeId);
                            $stmtCosmBadge->execute();
                            $stmtCosmBadge->close();
                        }
                    }

                    if (!empty($cosmRow['set_id']) && is_file(__DIR__ . '/cosmetics/purchase.php')) {
                        require_once __DIR__ . '/cosmetics/purchase.php';
                        if (function_exists('cosm_set_completion')) {
                            cosm_set_completion($mysqli, $userId, (int)$cosmRow['set_id']);
                        }
                    }
                }

                $isEn = function_exists('rt_lang') && rt_lang() === 'en';
                $cosmLabel = $cosmRow
                    ? ($isEn && trim((string)($cosmRow['name_en'] ?? '')) !== '' ? (string)$cosmRow['name_en'] : (string)$cosmRow['name_it'])
                    : ($isEn ? "Cosmetic #$itemId" : "Cosmetico #$itemId");

                $claimedList[] = [
                    'type' => 'cosmetic',
                    'id' => $itemId,
                    'slot' => (string)($cosmRow['slot'] ?? ''),
                    'label' => $cosmLabel
                ];
            } elseif ($type === 'premium') {
                $stmtPrem = $mysqli->prepare("UPDATE utenti SET is_premium = 1 WHERE id = ?");
                $stmtPrem->bind_param("i", $userId);
                $stmtPrem->execute();
                $stmtPrem->close();

                $stmtBadge = $mysqli->prepare("
                    INSERT INTO user_custom_badges (utente_id, badge_id, is_visible)
                    SELECT ?, 5, 1
                    FROM DUAL
                    WHERE NOT EXISTS (
                        SELECT 1 FROM user_custom_badges WHERE utente_id = ? AND badge_id = 5
                    )
                ");
                $stmtBadge->bind_param("ii", $userId, $userId);
                $stmtBadge->execute();
                $stmtBadge->close();

                if (isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] === $userId) {
                    $_SESSION['is_premium'] = 1;
                }

                $claimedList[] = [
                    'type' => 'premium',
                    'label' => 'Premium'
                ];
            }
        }

        $mysqli->commit();
        if (function_exists('cripsum_log_currency')) {
            foreach ($claimedList as $cl) {
                if (($cl['type'] ?? '') === 'points' && (int)($cl['amount'] ?? 0) > 0) {
                    cripsum_log_currency($mysqli, (int)$userId, 'godos', (int)$cl['amount'], 'inbox_reward', 'msg#' . $messageId, 'Premio riscattato dalla posta (#' . $messageId . ')');
                } elseif (($cl['type'] ?? '') === 'godoshards' && (int)($cl['amount'] ?? 0) > 0) {
                    cripsum_log_currency($mysqli, (int)$userId, 'shards', (int)$cl['amount'], 'inbox_reward', 'msg#' . $messageId, 'Premio riscattato dalla posta (#' . $messageId . ')');
                }
            }
        }
        return ['ok' => true, 'rewards' => $claimedList];
    } catch (Throwable $e) {
        $mysqli->rollback();
        error_log('[inbox claim] utente ' . $userId . ', messaggio ' . $messageId . ': ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Impossibile riscattare i premi. Riprova tra poco.'];
    }
}

function sendSecurityNoticeEmail($email, $username, $subject, $contentIt, $contentEn = '')
{
    $url = rtrim(defined('SITE_URL') ? SITE_URL : 'https://cripsum.com', '/');
    $name = trim((string)$username);

    $parseBodyAndRows = static function (string $text): array {
        $rows = [];
        $paragraphs = [];
        $buf = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $trim = trim($line);
            if (preg_match('/^[-*]\s*\*\*(.+?):?\*\*:?\s*(.+)$/u', $trim, $m)) {
                if ($buf) {
                    $paragraphs[] = implode("\n", $buf);
                    $buf = [];
                }
                $rows[] = [rtrim(trim($m[1]), ':'), trim($m[2])];
                continue;
            }
            if (preg_match('/^\*\*(Dettagli|Login Details|Details of)[^*]*\*\*$/iu', $trim)) {
                continue;
            }
            if ($trim === '') {
                if ($buf) {
                    $paragraphs[] = implode("\n", $buf);
                    $buf = [];
                }
            } else {
                $buf[] = $trim;
            }
        }
        if ($buf) {
            $paragraphs[] = implode("\n", $buf);
        }
        return ['body' => $paragraphs, 'rows' => $rows];
    };

    $parsedIt = $parseBodyAndRows((string)$contentIt);
    $opts = [
        'category' => 'security',
        'lang' => 'it',
        'preheader' => (string)$subject,
        'primary' => [
            'title' => (string)$subject,
            'intro' => $name !== '' ? "Ciao **{$name}**," : '',
            'body' => $parsedIt['body'],
            'rows' => $parsedIt['rows'],
            'cta' => [
                'label' => 'Controlla le impostazioni',
                'url' => $url . '/it/impostazioni',
            ],
        ],
    ];

    if (trim((string)$contentEn) !== '' && trim((string)$contentEn) !== trim((string)$contentIt)) {
        $parsedEn = $parseBodyAndRows((string)$contentEn);
        $opts['secondary'] = [
            'title' => 'Security notice',
            'intro' => $name !== '' ? "Hi **{$name}**," : '',
            'body' => $parsedEn['body'],
            'rows' => $parsedEn['rows'],
            'cta' => [
                'label' => 'Review security settings',
                'url' => $url . '/en/impostazioni',
            ],
        ];
    }

    return cripsum_send_email((string)$email, (string)$subject, $opts);
}

function sendSecurityInboxMessage($mysqli, $recipientId, $titleIt, $titleEn, $contentIt, $contentEn, $category = 'security')
{
    $senderId = null;
    $targetType = 'single';

    $stmt = $mysqli->prepare("
        INSERT INTO site_messages (sender_id, title_it, title_en, content_it, content_en, category, target_type)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    if (!$stmt) return false;

    $stmt->bind_param("issssss", $senderId, $titleIt, $titleEn, $contentIt, $contentEn, $category, $targetType);
    $ok = $stmt->execute();
    $messageId = $mysqli->insert_id;
    $stmt->close();

    if ($ok && $messageId) {
        $stmtRec = $mysqli->prepare("
            INSERT IGNORE INTO site_message_recipients (message_id, recipient_id)
            VALUES (?, ?)
        ");
        if ($stmtRec) {
            $stmtRec->bind_param("ii", $messageId, $recipientId);
            $recOk = $stmtRec->execute();
            $stmtRec->close();

            // Chi ha il sito aperto vede il contatore della posta salire
            // subito. I messaggi «social» hanno già un avviso loro (richiesta
            // di amicizia, invito...), quindi qui aggiornano solo il numero.
            try {
                require_once __DIR__ . '/realtime.php';
                rt_push_user((int)$recipientId, [
                    't' => 'ib',
                    'q' => $category === 'social' ? 1 : 0,
                    'xi' => mb_substr((string)$titleIt, 0, 120, 'UTF-8'),
                    'xe' => mb_substr((string)$titleEn, 0, 120, 'UTF-8'),
                ]);
            } catch (Throwable $e) {
                // Un avviso mancato non deve far fallire il messaggio.
            }

            if ($category === 'security') {
                $userStmt = $mysqli->prepare("SELECT email, username FROM utenti WHERE id = ? LIMIT 1");
                if ($userStmt) {
                    $userStmt->bind_param("i", $recipientId);
                    $userStmt->execute();
                    $uRes = $userStmt->get_result()->fetch_assoc();
                    $userStmt->close();

                    if (!empty($uRes['email'])) {
                        sendSecurityNoticeEmail($uRes['email'], $uRes['username'] ?? '', $titleIt, $contentIt, $contentEn);
                    }
                }
            }

            return $recOk;
        }
    }
    return false;
}

function sendPremiumUpgradeNotification($mysqli, $recipientId, $senderUsername = null)
{
    $isGift = !empty($senderUsername);

    if ($isGift) {
        $titleIt = "Hai ricevuto un regalo: Cripsum Premium!";
        $titleEn = "You received a gift: Cripsum Premium!";

        $contentIt = "![Cripsum Premium Gift](https://cripsum.com/assets/inbox_update_banner.png)\n\n" .
            "Sorpresa! **" . $senderUsername . "** ti ha regalato **Cripsum Premium**! 🎁\n\n" .
            "Tutti i vantaggi premium sono già stati sbloccati ed attivati sul tuo account:\n" .
            "- **Badge Premium (ID 5)**: Un badge esclusivo sul tuo profilo per mostrare a tutti il tuo supporto.\n" .
            "- **Bonus di 25.000 Godos**: Aggiunti direttamente al tuo bilancio per effettuare pull nel gacha.\n" .
            "- **Riscatto Lootbox**: Riscatta 500 Godos extra bonus ogni giorno nelle Lootbox.\n" .
            "- **Boost Missioni**: Guadagni raddoppiati (x2) su tutti i Godos delle missioni Giornaliere e Settimanali (Daily & Weekly).\n" .
            "- **Cripsum Rewind**: Apri il racconto del tuo anno quando vuoi, non solo nella settimana in cui è libero per tutti.\n" .
            "- **Effetti e Cursori Personalizzati**: Personalizza il cursore del mouse nel tuo profilo.\n" .
            "- **Layout Snap & Background Grain**: Nuovi stili grafici e grana di sfondo avanzata per il tuo profilo.\n" .
            "- **Temi Musicali Personalizzati**: Aggiungi colonne sonore personalizzate alla tua pagina profilo.\n" .
            "- **Icone Social Personalizzate**: Mostra i tuoi link social con icone premium stilizzate.\n" .
            "- **Tag sulle Card dei Progetti**: Evidenzia i tuoi progetti con tag dedicati.\n" .
            "- **Blocchi Profilo Personalizzati**: Personalizza il tuo profilo con codice HTML e Markdown personalizzato.\n\n" .
            "Corri a personalizzare il tuo account nella sezione **Impostazioni Profilo**! Ringrazia **" . $senderUsername . "** appena puoi!";

        $contentEn = "![Cripsum Premium Gift](https://cripsum.com/assets/inbox_update_banner.png)\n\n" .
            "Surprise! **" . $senderUsername . "** has gifted you **Cripsum Premium**! 🎁\n\n" .
            "All premium perks have already been unlocked and activated on your account:\n" .
            "- **Premium Badge (ID 5)**: An exclusive badge on your profile to showcase your support.\n" .
            "- **25.000 Godos Bonus**: Added directly to your balance to pull in the gacha.\n" .
            "- **Lootbox Daily Claim**: Redeem 500 extra bonus Godos every day in your Lootbox.\n" .
            "- **Mission Boost**: Double Godos (x2) earned on all Daily & Weekly missions.\n" .
            "- **Cripsum Rewind**: Open the story of your year any day you like, not just during the one week it is free for everyone.\n" .
            "- **Custom Mouse Cursors & Effects**: Customize the cursor on your profile page.\n" .
            "- **Layout Snap & Background Grain**: New advanced styling grids and background effects.\n" .
            "- **Custom Music Themes**: Add background soundtracks to your profile page.\n" .
            "- **Custom Social Icons**: Display your social media links with styled premium icons.\n" .
            "- **Project Card Tags**: Highlight your projects with dedicated tags.\n" .
            "- **Custom Profile Blocks**: Design your profile page with custom HTML/Markdown blocks.\n\n" .
            "Go customize your account right away in your **Profile Settings**! Don't forget to thank **" . $senderUsername . "**!";
    } else {
        $titleIt = "Cripsum Premium Attivato!";
        $titleEn = "Cripsum Premium Activated!";

        $contentIt = "![Cripsum Premium](https://cripsum.com/assets/inbox_update_banner.png)\n\n" .
            "Grazie mille per aver acquistato **Cripsum Premium**! Il tuo supporto ci aiuta a mantenere il sito attivo e a sviluppare nuove funzionalità.\n\n" .
            "Tutti i vantaggi premium sono già stati attivati sul tuo account:\n" .
            "- **Badge Premium (ID 5)**: Un badge esclusivo sul tuo profilo per mostrare a tutti il tuo supporto.\n" .
            "- **Bonus di 25.000 Godos**: Aggiunti direttamente al tuo bilancio per effettuare pull nel gacha.\n" .
            "- **Riscatto Lootbox**: Riscatta 500 Godos extra bonus ogni giorno nelle Lootbox.\n" .
            "- **Boost Missioni**: Guadagni raddoppiati (x2) su tutti i Godos delle missioni Giornaliere e Settimanali (Daily & Weekly).\n" .
            "- **Cripsum Rewind**: Apri il racconto del tuo anno quando vuoi, non solo nella settimana in cui è libero per tutti.\n" .
            "- **Effetti e Cursori Personalizzati**: Personalizza il cursore del mouse nel tuo profilo.\n" .
            "- **Layout Snap & Background Grain**: Nuovi stili grafici e grana di sfondo avanzata per il tuo profilo.\n" .
            "- **Temi Musicali Personalizzati**: Aggiungi colonne sonore personalizzate alla tua pagina profilo.\n" .
            "- **Icone Social Personalizzate**: Mostra i tuoi link social con icone premium stilizzate.\n" .
            "- **Tag sulle Card dei Progetti**: Evidenzia i tuoi progetti con tag dedicati.\n" .
            "- **Blocchi Profilo Personalizzati**: Personalizza il tuo profilo con codice HTML e Markdown personalizzato.\n\n" .
            "Puoi configurare tutte le tue nuove impostazioni premium direttamente nella sezione **Impostazioni Profilo**. Grazie ancora per far parte della community!";

        $contentEn = "![Cripsum Premium](https://cripsum.com/assets/inbox_update_banner.png)\n\n" .
            "Thank you so much for purchasing **Cripsum Premium**! Your support helps us keep the site running and develop new features.\n\n" .
            "All premium perks have already been activated on your account:\n" .
            "- **Premium Badge (ID 5)**: An exclusive badge on your profile to showcase your support.\n" .
            "- **25.000 Godos Bonus**: Added directly to your balance to pull in the gacha.\n" .
            "- **Lootbox Daily Claim**: Redeem 500 extra bonus Godos every day in your Lootbox.\n" .
            "- **Mission Boost**: Double Godos (x2) earned on all Daily & Weekly missions.\n" .
            "- **Cripsum Rewind**: Open the story of your year any day you like, not just during the one week it is free for everyone.\n" .
            "- **Custom Mouse Cursors & Effects**: Customize the cursor on your profile page.\n" .
            "- **Layout Snap & Background Grain**: New advanced styling grids and background effects.\n" .
            "- **Custom Music Themes**: Add background soundtracks to your profile page.\n" .
            "- **Custom Social Icons**: Display your social media links with styled premium icons.\n" .
            "- **Project Card Tags**: Highlight your projects with dedicated tags.\n" .
            "- **Custom Profile Blocks**: Design your profile page with custom HTML/Markdown blocks.\n\n" .
            "You can configure all of your new premium settings directly in your **Profile Settings**. Thank you again for being part of the community!";
    }

    return sendSecurityInboxMessage($mysqli, $recipientId, $titleIt, $titleEn, $contentIt, $contentEn, 'special');
}
