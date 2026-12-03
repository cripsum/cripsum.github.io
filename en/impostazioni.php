<?php
require_once '../config/session_init.php';
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/account_data_helpers.php';
require_once '../includes/rewind_helpers.php';
require_once '../includes/theme.php';
require_once '../includes/discord_dm.php';
require_once '../includes/moderation.php';

if (function_exists('checkBan')) {
    checkBan($mysqli);
}

if (!isLoggedIn()) {
    header('Location: accedi');
    exit();
}

$userId = (int)$_SESSION['user_id'];
$success = '';
$error = '';
$backupCodesNew = [];
$appealResult = null;

$currentUser = auth_get_user_by_id($mysqli, $userId);

if (!$currentUser) {
    session_destroy();
    header('Location: accedi');
    exit();
}

$username = (string)($currentUser['username'] ?? ($_SESSION['username'] ?? ''));
$email = (string)($currentUser['email'] ?? ($_SESSION['email'] ?? ''));
$nsfw = (int)($currentUser['nsfw'] ?? ($_SESSION['nsfw'] ?? 0));
$richpresence = (int)($currentUser['richpresence'] ?? ($_SESSION['richpresence'] ?? 0));
$twofaStatus = auth_twofa_status($mysqli, $userId);
$twofaSetupSecret = $_SESSION['twofa_setup_secret'] ?? null;

if (!empty($_SESSION['profile_flash_success'])) {
    $success = $_SESSION['profile_flash_success'];
    unset($_SESSION['profile_flash_success']);
}
if (!empty($_SESSION['profile_flash_error'])) {
    $error = $_SESSION['profile_flash_error'];
    unset($_SESSION['profile_flash_error']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    // Le due azioni del pannello Rewind sono gestite dal loro modulo.
    $rewindOutcome = null;
    if (csrf_validate($_POST['csrf_token'] ?? null)) {
        $rewindOutcome = rewind_settings_handle_post($mysqli, $userId, $action, true);
    }

    if ($rewindOutcome !== null) {
        if ($rewindOutcome['ok']) { $success = $rewindOutcome['message']; }
        else { $error = $rewindOutcome['message']; }
    } elseif (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Session expired. Please try again.';
    } elseif ($action === 'update_notifications') {
        // Impostazioni → Notifiche (includes/notification_prefs.php).
        require_once '../includes/notification_prefs.php';
        if (!notif_ready($mysqli)) {
            $error = 'Notification settings are not available yet.';
        } elseif (!empty($_POST['all_email_off'])) {
            notif_set_all_email($mysqli, $userId, false);
            $success = 'All emails are off. Security and moderation emails still arrive.';
        } else {
            $posted = is_array($_POST['notif'] ?? null) ? $_POST['notif'] : [];
            notif_save_form($mysqli, $userId, $posted);
            if (isset($_POST['discord_dm_master_field']) && auth_table_exists($mysqli, 'discord_dm_optout')) {
                cripsum_discord_dm_set($mysqli, (int)$userId, !empty($_POST['discord_dm_master']));
            }
            $success = 'Notification preferences saved.';
        }
    } elseif ($action === 'submit_appeal') {
        // Ricorso su un warn (Stato dell'account): regole e controlli in
        // includes/moderation_appeals.php. Riuscito: si torna alla scheda.
        require_once '../includes/moderation_appeals.php';
        $appealResult = appeal_handle_post($mysqli, $userId, 'en');
        if ($appealResult['ok']) {
            $_SESSION['profile_flash_success'] = $appealResult['message'];
            header('Location: impostazioni#standing');
            exit();
        }
        $error = $appealResult['message'];
    } elseif ($action === 'revoke_device') {
        $deviceSessionId = filter_input(INPUT_POST, 'device_session_id', FILTER_VALIDATE_INT);

        if (!$deviceSessionId || !auth_revoke_device_session($mysqli, $userId, (int)$deviceSessionId)) {
            $error = 'The device could not be disconnected. Refresh the page and try again.';
        } else {
            $success = 'Device disconnected successfully.';
        }
    } elseif ($action === 'revoke_other_devices') {
        if (!auth_device_sessions_available($mysqli)) {
            $error = 'Device management is not available yet.';
        } else {
            $revokedCount = auth_revoke_other_device_sessions($mysqli, $userId);
            $success = $revokedCount === 0
                ? 'There are no other devices to disconnect.'
                : ($revokedCount === 1
                    ? 'One device was disconnected.'
                    : $revokedCount . ' devices were disconnected.');
        }
    } elseif ($action === 'update_discord_settings') {
        $useAvatar = isset($_POST['discord_use_avatar']) ? 1 : 0;
        $useDisplayName = isset($_POST['discord_use_display_name']) ? 1 : 0;
        // Gli avvisi di Poppy stanno in una tabella a parte: finche' non c'e',
        // la casella non compare e non c'e' niente da salvare.
        // Solo se la casella era nel modulo: con le preferenze delle
        // notifiche l'interruttore di Poppy sta nella scheda Notifiche.
        if (auth_table_exists($mysqli, 'discord_dm_optout') && isset($_POST['discord_dm_notices_field'])) {
            cripsum_discord_dm_set($mysqli, (int)$userId, isset($_POST['discord_dm_notices']));
        }
        $stmt = $mysqli->prepare("UPDATE utenti SET discord_use_avatar = ?, discord_use_display_name = ?, profile_updated_at = NOW() WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param('iii', $useAvatar, $useDisplayName, $userId);
            if ($stmt->execute()) {
                // Passare dalla foto del sito a quella di Discord (o viceversa)
                // cambia l'avatar: get_pfp.php deve dimenticare il vecchio.
                require_once __DIR__ . '/../includes/avatar_fastcache.php';
                avatar_fastcache_bump((int)$userId);
                $success = 'Discord settings updated successfully.';
            } else {
                $error = 'Error saving settings.';
            }
            $stmt->close();
        }
    } elseif ($action === 'update_profile') {
        $newUsername = strtolower(trim($_POST['username'] ?? ''));
        $newNsfw = isset($_POST['nsfw']) ? 1 : 0;
        $newRichpresence = isset($_POST['richpresence']) ? 1 : 0;

        if ($newUsername === '') {
            $error = 'Username is required.';
        } elseif (!auth_is_valid_username($newUsername)) {
            $error = 'Invalid username.';
        } elseif ($newUsername !== strtolower($username) && cripsum_is_reserved_name($newUsername)) {
            $error = 'This username is a word the site uses, pick another one.';
        } else {
            $result = updateUserSettings($mysqli, $userId, $newUsername, $email, '', $newNsfw, $newRichpresence);

            if ($result === true) {
                $success = 'Profile updated successfully.';
                $username = $newUsername;
                $nsfw = $newNsfw;
                $richpresence = $newRichpresence;
            } else {
                $error = is_string($result) ? $result : 'Error saving settings.';
            }
        }
    } elseif ($action === 'update_email') {
        $newEmail = trim($_POST['email'] ?? '');
        $currentPassword = $_POST['current_password'] ?? '';
        $hasPassword = !empty($currentUser['password']);
        $securityIdentifier = 'user:' . $userId;

        if (auth_rate_limited($mysqli, $securityIdentifier, 'email_change_failed', 5, 30)) {
            $error = 'Too many attempts. Please try again later.';
        } elseif ($newEmail === '') {
            $error = 'Email is required.';
        } elseif (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            $error = 'Invalid email.';
        } elseif (strcasecmp($newEmail, $email) === 0) {
            $error = 'The new email is the same as the current email.';
        } elseif ($hasPassword && !auth_verify_user_password($mysqli, $userId, $currentPassword)) {
            $error = 'Invalid current password.';
            auth_record_rate_failure($mysqli, $userId, $securityIdentifier, 'email_change_failed');
        } else {
            $result = updateUserSettings($mysqli, $userId, $username, $newEmail, '', $nsfw, $richpresence);

            if ($result === true) {
                auth_record_login_attempt($mysqli, $userId, $securityIdentifier, true, 'email_change_ok');
                $emailSent = auth_verify_send($mysqli, ['id' => $userId, 'username' => $username, 'email' => $newEmail], 'en', true);
                auth_revoke_current_device_session($mysqli);
                // La sessione resta, vuota: ricorda solo quale account aspetta la verifica.
                $_SESSION = [];
                session_regenerate_id(true);
                auth_pending_set($userId, false);
                $_SESSION['auth_inbox_failed'] = !$emailSent;
                header('Location: verifica-email');
                exit();
            } else {
                $error = is_string($result) ? $result : 'Error saving settings.';
            }
        }
    } elseif ($action === 'update_password') {
        $newPassword = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        $currentPassword = $_POST['current_password'] ?? '';
        $hasPassword = !empty($currentUser['password']);
        $securityIdentifier = 'user:' . $userId;
        $passwordPolicyError = auth_password_policy_error($newPassword, $username, $email);

        if (auth_rate_limited($mysqli, $securityIdentifier, 'password_change_failed', 5, 30)) {
            $error = 'Too many password change attempts. Please try again later.';
        } elseif ($newPassword === '') {
            $error = 'New password is required.';
            auth_record_rate_failure($mysqli, $userId, $securityIdentifier, 'password_change_failed');
        } elseif ($passwordPolicyError !== null) {
            $error = auth_password_policy_message($passwordPolicyError, 'en');
            auth_record_rate_failure($mysqli, $userId, $securityIdentifier, 'password_change_failed');
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'The passwords do not match.';
            auth_record_rate_failure($mysqli, $userId, $securityIdentifier, 'password_change_failed');
        } elseif ($hasPassword && !auth_verify_user_password($mysqli, $userId, $currentPassword)) {
            $error = 'Invalid current password.';
            auth_record_rate_failure($mysqli, $userId, $securityIdentifier, 'password_change_failed');
        } else {
            $result = updateUserSettings($mysqli, $userId, $username, $email, $newPassword, $nsfw, $richpresence);

            if ($result === true) {
                auth_record_login_attempt($mysqli, $userId, $securityIdentifier, true, 'password_change_ok');
                $success = 'Password successfully updated. All other devices have been disconnected.';
            } else {
                $error = is_string($result) ? $result : 'Error saving settings.';
            }
        }
    } elseif ($action === 'start_2fa_setup') {
        if (!$twofaStatus['has_columns']) {
            $error = 'First, run the SQL queries to add 2FA.';
        } elseif ($twofaStatus['enabled']) {
            $error = '2FA is already enabled.';
        } else {
            $_SESSION['twofa_setup_secret'] = totp_generate_secret();
            $twofaSetupSecret = $_SESSION['twofa_setup_secret'];
            $success = 'Scan the QR code and confirm the code.';
        }
    } elseif ($action === 'enable_2fa') {
        $code = trim($_POST['twofa_code'] ?? '');
        $twofaSetupSecret = $_SESSION['twofa_setup_secret'] ?? null;
        $securityIdentifier = 'user:' . $userId;

        if (auth_rate_limited($mysqli, $securityIdentifier, 'enable_2fa_failed', 5, 30)) {
            $error = 'Too many 2FA activation attempts. Try again later.';
        } elseif (!$twofaStatus['has_columns']) {
            $error = 'Missing 2FA fields in the database.';
        } elseif (!$twofaSetupSecret) {
            $error = '2FA setup not started.';
        } elseif (!totp_verify($twofaSetupSecret, $code)) {
            $error = 'Invalid code.';
            auth_record_rate_failure($mysqli, $userId, $securityIdentifier, 'enable_2fa_failed');
        } else {
            $result = auth_enable_2fa($mysqli, $userId, $twofaSetupSecret);

            if (!empty($result['ok'])) {
                unset($_SESSION['twofa_setup_secret']);
                $twofaSetupSecret = null;
                $twofaStatus = auth_twofa_status($mysqli, $userId);
                $backupCodesNew = $result['backup_codes'] ?? [];
                $success = '2FA enabled. Save the backup codes.';
            } else {
                $error = $result['message'] ?? 'Failed to enable 2FA.';
            }
        }
    } elseif ($action === 'disable_2fa') {
        $currentPassword = $_POST['current_password'] ?? '';
        $code = trim($_POST['twofa_code'] ?? '');
        $securityIdentifier = 'user:' . $userId;

        if (auth_rate_limited($mysqli, $securityIdentifier, 'disable_2fa_failed', 5, 30)) {
            $error = 'Too many 2FA deactivation attempts. Try again later.';
        } elseif (!$twofaStatus['enabled']) {
            $error = '2FA is not enabled.';
        } elseif (!auth_verify_user_password($mysqli, $userId, $currentPassword)) {
            $error = 'Invalid current password.';
            auth_record_rate_failure($mysqli, $userId, $securityIdentifier, 'disable_2fa_failed');
        } elseif (!auth_verify_2fa_or_backup($mysqli, $userId, $code)) {
            $error = 'Invalid 2FA code.';
            auth_record_rate_failure($mysqli, $userId, $securityIdentifier, 'disable_2fa_failed');
        } elseif (auth_disable_2fa($mysqli, $userId)) {
            unset($_SESSION['twofa_setup_secret']);
            $twofaStatus = auth_twofa_status($mysqli, $userId);
            $success = '2FA disabled.';
        } else {
            $error = 'Failed to disable 2FA.';
        }
    } elseif ($action === 'regenerate_backup_codes') {
        $currentPassword = $_POST['current_password'] ?? '';
        $code = trim($_POST['twofa_code'] ?? '');
        $securityIdentifier = 'user:' . $userId;

        if (auth_rate_limited($mysqli, $securityIdentifier, 'backup_codes_failed', 5, 30)) {
            $error = 'Too many regeneration attempts. Try again later.';
        } elseif (!$twofaStatus['enabled']) {
            $error = 'First, enable 2FA.';
        } elseif (!auth_verify_user_password($mysqli, $userId, $currentPassword)) {
            $error = 'Invalid current password.';
            auth_record_rate_failure($mysqli, $userId, $securityIdentifier, 'backup_codes_failed');
        } elseif (!auth_verify_2fa_or_backup($mysqli, $userId, $code)) {
            $error = 'Invalid 2FA code.';
            auth_record_rate_failure($mysqli, $userId, $securityIdentifier, 'backup_codes_failed');
        } else {
            $backupCodesNew = auth_generate_backup_codes(8);
            if (auth_store_backup_codes($mysqli, $userId, $backupCodesNew)) {
                $success = 'Backup codes regenerated. Save them now.';
            } else {
                $error = 'Missing backup codes table or save error.';
            }
        }
    } elseif ($action === 'request_data_export') {
        // Acts on the session user only: no id is read from the request.
        if (!account_ensure_schema($mysqli)) {
            $error = 'This feature is temporarily unavailable. Please try again later.';
        } else {
            $reauth = account_reauthenticate($mysqli, $userId, $_POST);
            $cooldown = account_export_cooldown($mysqli, $userId);

            if (!$reauth['ok']) {
                $error = $reauth['message'];
            } elseif ($cooldown > 0) {
                $error = sprintf('You can request a new export in %s.', account_format_duration($cooldown, 'en'));
            } else {
                // Validated inside account_build_export(); anything
                // unrecognised falls back to the readable text format.
                $result = account_build_export($mysqli, $userId, (string)($_POST['export_format'] ?? 'txt'), 'en');
                if ($result['ok']) {
                    $_SESSION['profile_flash_success'] = sprintf('Your export is ready. The download stays available below for %d days.', ACCOUNT_EXPORT_TTL_DAYS);
                    header('Location: impostazioni#data');
                    exit();
                }
                $error = $result['message'];
            }
        }
    } elseif ($action === 'request_account_deletion') {
        if (!account_ensure_schema($mysqli)) {
            $error = 'This feature is temporarily unavailable. Please try again later.';
        } else {
            $reauth = account_reauthenticate($mysqli, $userId, $_POST);
            $acknowledged = !empty($_POST['confirm_understand']);

            if (!$reauth['ok']) {
                $error = $reauth['message'];
            } elseif (!$acknowledged) {
                $error = 'You must confirm you understand this is permanent.';
            } else {
                $result = account_request_deletion($mysqli, $userId);
                if (!$result['ok']) {
                    $error = $result['message'];
                } else {
                    account_notify_deletion_scheduled($mysqli, $userId, $result['scheduled_for'] ?? null, 'en');
                    // Sign the account out everywhere; coming back in cancels it.
                    auth_revoke_other_device_sessions($mysqli, $userId);
                    auth_revoke_current_device_session($mysqli);
                    $_SESSION = [];
                    session_destroy();
                    require_once __DIR__ . '/../config/session_init.php';
                    $_SESSION['login_message'] = sprintf('Deletion scheduled for %s. Sign in again before that date to cancel it.', date('d/m/Y', strtotime((string)($result['scheduled_for'] ?? 'now'))));
                    header('Location: accedi');
                    exit();
                }
            }
        }
    } elseif ($action === 'cancel_account_deletion') {
        if (account_cancel_deletion($mysqli, $userId)) {
            $success = 'Deletion cancelled. Your account is active again.';
        } else {
            $error = 'There is no deletion to cancel.';
        }
    }

    if ($error === '') {
        $currentUser = auth_get_user_by_id($mysqli, $userId);
        $twofaStatus = auth_twofa_status($mysqli, $userId);
    }
}

$profilePic = "/includes/get_pfp.php?id=" . $userId;
$otpauthUri = '';

if ($twofaSetupSecret) {
    $otpauthUri = totp_otpauth_uri('Cripsum', $username ?: $email, $twofaSetupSecret);
}

$discordConnected = !empty($currentUser['discord_id']) && !empty($currentUser['discord_username']);
$discordId = (string)($currentUser['discord_id'] ?? '');
$discordUsername = (string)($currentUser['discord_username'] ?? '');
$discordGlobalName = (string)($currentUser['discord_global_name'] ?? '');
$discordAvatar = (string)($currentUser['discord_avatar'] ?? '');
$discordConnectedAt = $currentUser['discord_connected_at'] ?? null;
$discordUseAvatar = (int)($currentUser['discord_use_avatar'] ?? 0);
$discordUseDisplayName = (int)($currentUser['discord_use_display_name'] ?? 0);
$discordDmAvailable = auth_table_exists($mysqli, 'discord_dm_optout');
require_once '../includes/notification_prefs.php';
$notifReady = notif_ready($mysqli);
$discordDmNotices = $discordDmAvailable && cripsum_discord_dm_enabled($mysqli, (int)$userId);

$discordAvatarUrl = null;
if ($discordConnected && !empty($discordAvatar)) {
    if (function_exists('profile_discord_avatar_url')) {
        $discordAvatarUrl = profile_discord_avatar_url($discordId, $discordAvatar, 128);
    } else {
        $ext = (strpos($discordAvatar, 'a_') === 0) ? 'gif' : 'png';
        $discordAvatarUrl = "https://cdn.discordapp.com/avatars/{$discordId}/{$discordAvatar}.{$ext}?size=128";
    }
}
$discordDisplayName = trim($discordGlobalName) ?: trim($discordUsername);
$connectDiscordUrl = '/auth/discord_connect.php?return_url=' . urlencode('/en/impostazioni#connections');
$deviceSessionsAvailable = auth_device_sessions_available($mysqli);
$deviceSessions = $deviceSessionsAvailable ? auth_get_device_sessions($mysqli, $userId) : [];
$settingsLanguage = 'en';
$standingSummary = mod_user_summary($mysqli, $userId, false);
$standingHasIssues = ((int)($standingSummary['active_warnings_count'] ?? 0) > 0) || !empty($standingSummary['is_muted']) || ((int)($standingSummary['standing']['level'] ?? 0) > 0);

// Data & deletion section state (see includes/account_data_helpers.php).
$accountFeaturesReady = account_ensure_schema($mysqli);
if ($accountFeaturesReady) {
    // No cron on this host: the grace periods that expired are collected here.
    account_maybe_run_scheduled_purge($mysqli);
}
$latestExport = $accountFeaturesReady ? account_latest_export($mysqli, $userId) : null;
$exportCooldown = $accountFeaturesReady ? account_export_cooldown($mysqli, $userId) : 0;
$deletionState = $accountFeaturesReady ? account_deletion_state($mysqli, $userId) : null;
$reauthMethod = account_reauth_method($currentUser);
$deletionCancelledNotice = !empty($_SESSION['account_deletion_cancelled']);
unset($_SESSION['account_deletion_cancelled']);
?>
<!DOCTYPE html>
<html lang="en"<?= cripsum_theme_html_attr() ?>>

<head>
    <?php include '../includes/head-import.php'; ?>
    <?php cripsum_theme_head(); ?>
    <title>Cripsum™ - Account settings</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <link rel="stylesheet" href="<?= cripsum_theme_asset('/assets/auth/auth.css') ?>">
    <link rel="stylesheet" href="<?= cripsum_theme_asset('/assets/developers/developers.css') ?>">
    <link rel="stylesheet" href="<?= cripsum_theme_asset('/assets/wallet/wallet.css') ?>">
    <link rel="stylesheet" href="<?= cripsum_theme_asset('/assets/appeals/appeals.css') ?>">
    <link rel="stylesheet" href="<?= cripsum_theme_asset('/assets/notifications/notifications.css') ?>">
    <?php if ($otpauthUri !== ''): ?>
        <!-- QR della 2FA disegnato nel browser: il segreto non esce dal sito. -->
        <script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js" integrity="sha384-8FWZA6BGMXhsfO+BLtrJK0We6gg5o1JyO8xQm6peWDEUs17ACA5ziE/NIAkl9z2k" crossorigin="anonymous" defer></script>
    <?php endif; ?>
    <script src="/assets/auth/auth.js?v=1.8" defer></script>
    <script src="<?= cripsum_theme_asset('/assets/developers/developers.js') ?>" defer></script>
    <script src="<?= cripsum_theme_asset('/assets/wallet/wallet.js') ?>" defer></script>
</head>

<body class="auth-page settings-page">
    <?php include '../includes/navbar.php'; ?>


    <main class="settings-shell">
        <header class="settings-hero auth-reveal">
            <img src="<?php echo auth_h($profilePic); ?>" alt="">
            <div>
                <h1>Account settings</h1>
                <p>Manage your profile, preferences, and security.</p>
            </div>
        </header>

        <?php if ($error): ?>
            <div class="auth-alert auth-alert--error">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <span><?php echo auth_h($error); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="auth-alert auth-alert--success">
                <i class="fa-solid fa-circle-check"></i>
                <span><?php echo auth_h($success); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($deletionCancelledNotice): ?>
            <div class="auth-alert auth-alert--success auth-reveal">
                <i class="fa-solid fa-circle-check"></i>
                <span>Welcome back &mdash; the scheduled deletion of your account has been cancelled.</span>
            </div>
        <?php endif; ?>

        <?php if (!empty($deletionState)): ?>
            <div class="auth-alert auth-alert--error auth-reveal">
                <i class="fa-solid fa-hourglass-half"></i>
                <span>Your account is scheduled for deletion on <?php echo auth_h(date('d/m/Y', strtotime((string)$deletionState['scheduled_for']))); ?>.
                    <a href="#delete" onclick="document.querySelector('.settings-tab-btn[data-tab='delete']').click();">Cancel the deletion</a>.</span>
            </div>
        <?php endif; ?>
        <?php if (empty($currentUser['password'])): ?>
            <div class="auth-alert auth-reveal" style="background: rgba(255, 193, 7, 0.15); border: 1px solid #ffc107; color: #ffc107; padding: 1rem; border-radius: 20px; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 15px;">
                <i class="fa-solid fa-key"></i>
                <span style="flex-grow: 1;">Set a password to access without Google.</span>
                <a href="#password" class="auth-btn" style="background: #ffc107; color: #000; width: auto; padding: 5px 15px;" onclick="document.querySelector('.settings-tab-btn[data-tab=\'password\']').click();">Configure</a>
            </div>
        <?php endif; ?>

        <div class="settings-container">
            <aside class="settings-sidebar auth-reveal">
                <button class="settings-tab-btn active" data-tab="profile">
                    <i class="fa-solid fa-user-circle"></i>
                    <span>Profile</span>
                </button>
                <button class="settings-tab-btn" data-tab="email">
                    <i class="fa-solid fa-envelope"></i>
                    <span>Email</span>
                </button>
                <button class="settings-tab-btn" data-tab="password">
                    <i class="fa-solid fa-key"></i>
                    <span>Password</span>
                </button>
                <button class="settings-tab-btn" data-tab="twofa">
                    <i class="fa-solid fa-shield-halved"></i>
                    <span>2FA Security</span>
                </button>
                <button class="settings-tab-btn" data-tab="standing">
                    <i class="fa-solid fa-heart-pulse"></i>
                    <span>Account standing</span>
                    <?php if (!empty($standingHasIssues)): ?>
                        <span class="standing-nav-dot" style="background: <?= auth_h($standingSummary['standing']['color'] ?? '#f59e0b') ?>;" title="You have active moderation actions"></span>
                    <?php endif; ?>
                </button>
                <button class="settings-tab-btn" data-tab="wallet">
                    <i class="fa-solid fa-coins"></i>
                    <span>Wallet</span>
                </button>
                <button class="settings-tab-btn" data-tab="devices">
                    <i class="fa-solid fa-laptop"></i>
                    <span>Devices</span>
                </button>
                <button class="settings-tab-btn" data-tab="notifications">
                    <i class="fa-solid fa-bell"></i>
                    <span>Notifications</span>
                </button>
                <button class="settings-tab-btn" data-tab="connections">
                    <i class="fa-brands fa-discord"></i>
                    <span>Connections</span>
                </button>
                <button class="settings-tab-btn" data-tab="rewind">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span>Rewind</span>
                </button>
                <button class="settings-tab-btn" data-tab="developers">
                    <i class="fa-solid fa-code"></i>
                    <span>Developers</span>
                </button>
                <button class="settings-tab-btn" data-tab="data">
                    <i class="fa-solid fa-box-archive"></i>
                    <span>Your data</span>
                </button>
                <button class="settings-tab-btn settings-tab-btn--danger" data-tab="delete">
                    <i class="fa-solid fa-user-slash"></i>
                    <span>Delete account</span>
                </button>
            </aside>

            <div class="settings-main">
                <!-- Tab: Profile -->
                <div class="settings-tab-content active" id="tab-profile">
                    <article class="settings-panel auth-reveal">
                        <div class="settings-panel__head">
                            <h2>Profile Information</h2>
                            <p>Manage your public details and viewing preferences.</p>
                        </div>

                        <form method="POST" action="#profile" class="auth-form" data-auth-form>
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="update_profile">

                            <label class="auth-field">
                                <span>Username</span>
                                <input type="text" name="username" value="<?php echo auth_h($username); ?>" required maxlength="20">
                            </label>

                            <div class="settings-checks">
                                <label class="auth-check auth-check--legal">
                                    <input type="checkbox" name="nsfw" <?php echo $nsfw ? 'checked' : ''; ?> data-confirm-on-check="Do you confirm you are at least 18? GoonLand and the NSFW modes contain adult material.">
                                    <span>I am at least 18 and I want to see adult content (GoonLand and NSFW modes)</span>
                                </label>
                            </div>

                            <button class="auth-btn auth-btn--primary" type="submit" data-submit-text="Save">
                                <span>Save Changes</span>
                            </button>
                        </form>
                    </article>
                </div>

                <!-- Tab: Email -->
                <div class="settings-tab-content" id="tab-email">
                    <article class="settings-panel auth-reveal">
                        <div class="settings-panel__head">
                            <h2>Email Address</h2>
                            <p>Modify the email address associated with your account.</p>
                        </div>

                        <form method="POST" action="#email" class="auth-form" data-auth-form>
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="update_email">

                            <label class="auth-field">
                                <span>Current Email</span>
                                <input type="email" value="<?php echo auth_h($email); ?>" disabled style="opacity: 0.6; cursor: not-allowed;">
                            </label>

                            <label class="auth-field">
                                <span>New Email</span>
                                <input type="email" name="email" required placeholder="new.email@example.com">
                            </label>

                            <?php if (!empty($currentUser['password'])): ?>
                                <label class="auth-field">
                                    <span>Current password</span>
                                    <div class="auth-password">
                                        <input type="password" name="current_password" autocomplete="current-password" required data-password-input>
                                        <button type="button" data-toggle-password aria-label="Show password" style="margin-top: -18px;">
                                            <i class="fa-solid fa-eye"></i>
                                        </button>
                                    </div>
                                    <small>Required to confirm email changes.</small>
                                </label>
                            <?php endif; ?>

                            <button class="auth-btn auth-btn--primary" type="submit" data-submit-text="Save">
                                <span>Update Email</span>
                            </button>
                        </form>
                    </article>
                </div>

                <!-- Tab: Password -->
                <div class="settings-tab-content" id="tab-password">
                    <article class="settings-panel auth-reveal">
                        <div class="settings-panel__head">
                            <h2>Password</h2>
                            <p><?php echo empty($currentUser['password']) ? 'Set a password for your account.' : 'Update your login password.'; ?></p>
                        </div>

                        <form method="POST" action="#password" class="auth-form" data-auth-form>
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="update_password">

                            <?php if (!empty($currentUser['password'])): ?>
                                <label class="auth-field">
                                    <span>Current password</span>
                                    <div class="auth-password">
                                        <input type="password" name="current_password" autocomplete="current-password" required data-password-input>
                                        <button type="button" data-toggle-password aria-label="Show password" style="margin-top: -18px;">
                                            <i class="fa-solid fa-eye"></i>
                                        </button>
                                    </div>
                                </label>
                            <?php endif; ?>

                            <label class="auth-field">
                                <span>New password</span>
                                <div class="auth-password">
                                    <input type="password" name="password" autocomplete="new-password" minlength="8" maxlength="128" required data-password-input>
                                    <button type="button" data-toggle-password aria-label="Show password" style="margin-top: -18px;">
                                        <i class="fa-solid fa-eye"></i>
                                    </button>
                                </div>
                                <small><?php echo auth_h(auth_password_policy_hint('en')); ?></small>
                            </label>

                            <label class="auth-field">
                                <span>Confirm new password</span>
                                <div class="auth-password">
                                    <input type="password" name="confirm_password" autocomplete="new-password" minlength="8" maxlength="128" required data-password-input>
                                    <button type="button" data-toggle-password aria-label="Show password" style="margin-top: -18px;">
                                        <i class="fa-solid fa-eye"></i>
                                    </button>
                                </div>
                            </label>

                            <button class="auth-btn auth-btn--primary" type="submit" data-submit-text="Save">
                                <span><?php echo empty($currentUser['password']) ? 'Set Password' : 'Change Password'; ?></span>
                            </button>
                        </form>
                    </article>
                </div>

                <!-- Tab: 2FA -->
                <div class="settings-tab-content" id="tab-twofa">
                    <article class="settings-panel auth-reveal">
                        <div class="settings-panel__head">
                            <h2>Two-Factor Authentication</h2>
                            <p>Protect your account by requiring an additional security code.</p>
                        </div>

                        <?php if (!$twofaStatus['has_columns']): ?>
                            <div class="auth-alert auth-alert--info">
                                <i class="fa-solid fa-database"></i>
                                <span>2FA not installed in the database. Run the included SQL file.</span>
                            </div>
                        <?php else: ?>
                            <div class="twofa-status <?php echo $twofaStatus['enabled'] ? 'is-enabled' : ''; ?>">
                                <i class="fa-solid <?php echo $twofaStatus['enabled'] ? 'fa-shield-halved' : 'fa-shield'; ?>"></i>
                                <div>
                                    <strong><?php echo $twofaStatus['enabled'] ? '2FA enabled' : '2FA disabled'; ?></strong>
                                    <span><?php echo $twofaStatus['enabled'] ? 'Login requires a code.' : 'Recommended to protect your account.'; ?></span>
                                </div>
                            </div>

                            <?php if (!$twofaStatus['enabled'] && !$twofaSetupSecret): ?>
                                <form method="POST" action="#twofa" class="auth-form">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="start_2fa_setup">
                                    <button class="auth-btn auth-btn--primary" type="submit">
                                        <i class="fa-solid fa-qrcode"></i>
                                        <span>Enable 2FA</span>
                                    </button>
                                </form>
                            <?php endif; ?>

                            <?php if (!$twofaStatus['enabled'] && $twofaSetupSecret): ?>
                                <div class="twofa-setup">
                                    <img data-totp-qr="<?php echo auth_h($otpauthUri); ?>" alt="QR code 2FA" width="220" height="220">
                                    <div>
                                        <strong>Scan the QR code</strong>
                                        <p>Use Google Authenticator, Authy, Microsoft Authenticator, or something similar.</p>
                                        <code><?php echo auth_h($twofaSetupSecret); ?></code>
                                    </div>
                                </div>

                                <form method="POST" action="#twofa" class="auth-form" data-auth-form>
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="enable_2fa">

                                    <label class="auth-field">
                                        <span>6-digit code</span>
                                        <input type="text" name="twofa_code" inputmode="numeric" autocomplete="one-time-code" placeholder="123456" required>
                                    </label>

                                    <button class="auth-btn auth-btn--primary" type="submit" data-submit-text="Confirm 2FA">
                                        <span>Confirm 2FA</span>
                                    </button>
                                </form>
                            <?php endif; ?>

                            <?php if ($backupCodesNew): ?>
                                <div class="backup-codes">
                                    <strong>Backup codes</strong>
                                    <p>Save them now. They will not be shown again.</p>
                                    <div class="backup-codes__grid">
                                        <?php foreach ($backupCodesNew as $code): ?>
                                            <code><?php echo auth_h($code); ?></code>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if ($twofaStatus['enabled']): ?>
                                <details class="security-details">
                                    <summary>Regenerate backup codes</summary>
                                    <form method="POST" action="#twofa" class="auth-form" data-auth-form>
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="regenerate_backup_codes">

                                        <label class="auth-field">
                                            <span>Current password</span>
                                            <input type="password" name="current_password" autocomplete="current-password" required>
                                        </label>

                                        <label class="auth-field">
                                            <span>6-digit code</span>
                                            <input type="text" name="twofa_code" required>
                                        </label>

                                        <button class="auth-btn auth-btn--soft" type="submit" data-submit-text="Regenerate">
                                            <span>Regenerate</span>
                                        </button>
                                    </form>
                                </details>

                                <details class="security-details security-details--danger">
                                    <summary>Disable 2FA</summary>
                                    <form method="POST" action="#twofa" class="auth-form" data-auth-form>
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="disable_2fa">

                                        <label class="auth-field">
                                            <span>Current password</span>
                                            <input type="password" name="current_password" autocomplete="current-password" required>
                                        </label>

                                        <label class="auth-field">
                                            <span>6-digit code or backup code</span>
                                            <input type="text" name="twofa_code" required>
                                        </label>

                                        <button class="auth-btn auth-btn--danger" type="submit" data-submit-text="Disable">
                                            <span>Disable 2FA</span>
                                        </button>
                                    </form>
                                </details>
                            <?php endif; ?>
                        <?php endif; ?>
                    </article>
                </div>

                <!-- Tab: Devices -->
                <div class="settings-tab-content" id="tab-devices">
                    <?php include '../includes/settings_devices.php'; ?>
                </div>

                <!-- Tab: Connections -->
                <div class="settings-tab-content" id="tab-connections">
                    <article class="settings-panel auth-reveal">
                        <div class="settings-panel__head">
                            <h2>Connected Accounts</h2>
                            <p>Connect and manage integrations with third-party social accounts and platforms.</p>
                        </div>

                        <div class="connections-list" style="display: flex; flex-direction: column; gap: 1.5rem;">
                            <!-- Discord Connection Card -->
                            <div class="connection-card" style="background: rgba(255, 255, 255, 0.03); border: 1px solid rgba(255, 255, 255, 0.08); border-radius: 16px; padding: 1.5rem; display: flex; flex-direction: column; gap: 1.25rem;">
                                <div class="connection-card__header" style="display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap;">
                                    <div style="display: flex; align-items: center; gap: 1rem;">
                                        <div style="width: 48px; height: 48px; border-radius: 12px; background: #5865F2; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; color: #fff;">
                                            <i class="fa-brands fa-discord"></i>
                                        </div>
                                        <div>
                                            <h3 style="margin: 0; font-size: 1.1rem; font-weight: 600;">Discord</h3>
                                            <p style="margin: 2px 0 0 0; font-size: 0.85rem; opacity: 0.7;">Sync status, avatar and profile data with your Cripsum account.</p>
                                        </div>
                                    </div>
                                    <div>
                                        <span class="auth-badge <?php echo $discordConnected ? 'auth-badge--success' : 'auth-badge--muted'; ?>" style="padding: 6px 14px; border-radius: 20px; font-size: 0.85rem; font-weight: 500; display: inline-flex; align-items: center; gap: 6px; background: <?php echo $discordConnected ? 'rgba(34, 197, 94, 0.15)' : 'rgba(255, 255, 255, 0.08)'; ?>; color: <?php echo $discordConnected ? '#4ade80' : 'rgba(255, 255, 255, 0.6)'; ?>; border: 1px solid <?php echo $discordConnected ? 'rgba(34, 197, 94, 0.3)' : 'rgba(255, 255, 255, 0.12)'; ?>;">
                                            <i class="fa-solid <?php echo $discordConnected ? 'fa-circle-check' : 'fa-circle'; ?>"></i>
                                            <?php echo $discordConnected ? 'Connected' : 'Not connected'; ?>
                                        </span>
                                    </div>
                                </div>

                                <?php if ($discordConnected): ?>
                                    <div class="connection-card__body" style="background: rgba(0, 0, 0, 0.2); border: 1px solid rgba(255, 255, 255, 0.05); border-radius: 12px; padding: 1rem; display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap;">
                                        <div style="display: flex; align-items: center; gap: 1rem;">
                                            <?php if ($discordAvatarUrl): ?>
                                                <img src="<?php echo auth_h($discordAvatarUrl); ?>" alt="Discord Avatar" style="width: 48px; height: 48px; border-radius: 50%; object-fit: cover;">
                                            <?php else: ?>
                                                <div style="width: 48px; height: 48px; border-radius: 50%; background: #5865F2; display: flex; align-items: center; justify-content: center; color: #fff;">
                                                    <i class="fa-brands fa-discord"></i>
                                                </div>
                                            <?php endif; ?>
                                            <div>
                                                <strong style="display: block; font-size: 1rem;"><?php echo auth_h($discordDisplayName); ?></strong>
                                                <small style="display: block; opacity: 0.7; font-size: 0.85rem;">@<?php echo auth_h($discordUsername); ?> &bull; ID: <?php echo auth_h($discordId); ?></small>
                                                <?php if ($discordConnectedAt): ?>
                                                    <small style="display: block; opacity: 0.5; font-size: 0.78rem;">Connected on <?php echo date('Y-m-d H:i', strtotime($discordConnectedAt)); ?></small>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <div style="display: flex; align-items: center; gap: 8px;">
                                            <a href="<?php echo auth_h($connectDiscordUrl); ?>" class="auth-btn auth-btn--soft" style="width: auto; padding: 8px 16px; font-size: 0.85rem;">
                                                <i class="fa-solid fa-arrows-rotate me-1"></i> Reconnect
                                            </a>
                                            <form method="POST" action="../auth/discord_disconnect.php" style="margin: 0;" data-discord-disconnect-form data-confirm="Are you sure you want to disconnect your Discord account?" data-error="Discord could not be disconnected. Please try again.">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="return_url" value="/en/impostazioni#connections">
                                                <button type="submit" class="auth-btn auth-btn--danger" style="width: auto; padding: 8px 16px; font-size: 0.85rem;">
                                                    <i class="fa-solid fa-link-slash me-1"></i> Disconnect
                                                </button>
                                            </form>
                                        </div>
                                    </div>

                                    <form method="POST" action="#connections" class="auth-form" style="margin-top: 0.5rem;">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="update_discord_settings">

                                        <div class="settings-checks" style="display: flex; flex-direction: column; gap: 0.75rem;">
                                            <label class="auth-check">
                                                <input type="checkbox" name="discord_use_display_name" <?php echo $discordUseDisplayName ? 'checked' : ''; ?>>
                                                <span>Use Discord name as profile display name</span>
                                            </label>
                                            <label class="auth-check">
                                                <input type="checkbox" name="discord_use_avatar" <?php echo $discordUseAvatar ? 'checked' : ''; ?>>
                                                <span>Use Discord avatar on your profile</span>
                                            </label>
                                            <?php if ($discordDmAvailable && $notifReady): ?>
                                            <p style="margin: 0; font-size: 0.85rem; opacity: 0.75;">Poppy's notices are chosen under <a href="#notifications">Notifications</a>.</p>
                                            <?php elseif ($discordDmAvailable): ?>
                                            <input type="hidden" name="discord_dm_notices_field" value="1">
                                            <label class="auth-check">
                                                <input type="checkbox" name="discord_dm_notices" <?php echo $discordDmNotices ? 'checked' : ''; ?>>
                                                <span>Get Poppy's notices on Discord<br><small style="opacity: 0.7;">A private message when the staff answers one of your tickets or you have a reward to claim in your inbox.</small></span>
                                            </label>
                                            <?php endif; ?>
                                        </div>

                                        <button class="auth-btn auth-btn--primary" type="submit" style="margin-top: 1rem; width: auto; padding: 8px 20px;">
                                            <span>Save Discord Preferences</span>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <div style="display: flex; flex-direction: column; gap: 1rem; align-items: flex-start;">
                                        <p style="margin: 0; font-size: 0.9rem; opacity: 0.8;">Connecting your Discord account allows you to sync your avatar, username, and show your Discord presence directly on your Cripsum™ profile.</p>
                                        <a href="<?php echo auth_h($connectDiscordUrl); ?>" class="auth-btn auth-btn--primary" style="width: auto; padding: 10px 24px; background: #5865F2; border: none; display: inline-flex; align-items: center; gap: 10px;">
                                            <i class="fa-brands fa-discord" style="font-size: 1.2rem;"></i>
                                            <span>Connect Discord Account</span>
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                </div>

                <?php include '../includes/settings_standing.php'; ?>

                <?php include '../includes/settings_wallet.php'; ?>

                <?php include '../includes/settings_notifications.php'; ?>

                <?php include '../includes/settings_rewind.php'; ?>

                <?php include '../includes/settings_developers.php'; ?>

                <?php include '../includes/settings_account_data.php'; ?>
            </div>
        </div>
    </main>

    <?php include '../includes/footer-en.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>

</html>
