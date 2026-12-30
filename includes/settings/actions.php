<?php
declare(strict_types=1);

/**
 * I salvataggi delle impostazioni: una funzione per azione.
 *
 * settings_run() riceve i campi del modulo e risponde sempre allo stesso modo:
 *
 *   ok        riuscito o no
 *   message   la frase per l'utente, nella lingua della richiesta
 *   field     il campo da correggere, quando ce n'e' uno
 *   codes     i codici di riserva appena creati
 *   setup     segreto e indirizzo del QR quando si avvia la 2FA
 *   redirect  la pagina da aprire: l'azione ha chiuso la sessione
 *
 * Agisce solo sull'utente della sessione, mai su un id che arriva dal modulo.
 * Il gettone CSRF, il login e il ban li controlla chi chiama.
 */

require_once __DIR__ . '/core.php';

/** Azione => [funzione, ancora della pagina dove si torna]. */
const SETTINGS_ACTIONS = [
    'update_email' => ['settings_action_email', 'email'],
    'update_password' => ['settings_action_password', 'password'],
    'start_2fa_setup' => ['settings_action_twofa_start', 'twofa'],
    'enable_2fa' => ['settings_action_twofa_enable', 'twofa'],
    'disable_2fa' => ['settings_action_twofa_disable', 'twofa'],
    'regenerate_backup_codes' => ['settings_action_twofa_codes', 'twofa'],
    'update_nsfw' => ['settings_action_adult', 'adult'],
    'set_privacy' => ['settings_action_privacy', 'privacy'],
    'unblock_user' => ['settings_action_unblock', 'privacy'],
    'revoke_device' => ['settings_action_device', 'devices'],
    'revoke_other_devices' => ['settings_action_devices', 'devices'],
    'update_discord_settings' => ['settings_action_discord', 'connections'],
    'set_discord' => ['settings_action_discord_option', 'connections'],
    'unlink_discord' => ['settings_action_discord_unlink', 'connections'],
    'update_notifications' => ['settings_action_notifications', 'notifications'],
    'set_notification' => ['settings_action_notification', 'notifications'],
    'set_poppy' => ['settings_action_poppy', 'notifications'],
    'submit_appeal' => ['settings_action_appeal', 'standing'],
    'set_rewind' => ['settings_action_rewind_option', 'rewind'],
    'update_rewind_prefs' => ['settings_action_rewind', 'rewind'],
    'purge_rewind_stats' => ['settings_action_rewind', 'rewind'],
    'request_data_export' => ['settings_action_export', 'data'],
    'request_account_deletion' => ['settings_action_delete', 'delete'],
    'cancel_account_deletion' => ['settings_action_delete_undo', 'delete'],
];

/** L'ancora dove tornare dopo un'azione; vuota se l'azione non esiste. */
function settings_action_anchor(string $action): string
{
    return SETTINGS_ACTIONS[$action][1] ?? '';
}

function settings_run(mysqli $mysqli, array $user, string $action, array $post): array
{
    $handler = SETTINGS_ACTIONS[$action][0] ?? null;

    return $handler === null ? settings_fail(settings_t('m_unknown')) : $handler($mysqli, $user, $post);
}

/** Un campo di testo. Chi manda una lista al posto di un testo ottiene un campo vuoto. */
function settings_text(array $post, string $key): string
{
    return is_string($post[$key] ?? null) ? $post[$key] : '';
}

/** La frase di un helper comune, tradotta se serve. */
function settings_helper_fail(mixed $message, array $fields = []): array
{
    $key = is_string($message) ? settings_helper_key($message) : null;

    return settings_fail($key !== null ? settings_t($key) : (is_string($message) && $message !== '' ? $message : settings_t('m_error')), $fields[$key] ?? null);
}

/** Password, codice 2FA o username, secondo l'account. Null se l'identita' e' confermata. */
function settings_reauth(mysqli $mysqli, int $userId, array $post): ?array
{
    $result = account_reauthenticate($mysqli, $userId, array_filter($post, 'is_string'));

    return $result['ok'] ? null : settings_helper_fail($result['message'], [
        'h_password' => 'confirm_password',
        'h_password_wrong' => 'confirm_password',
        'h_code' => 'confirm_code',
        'h_code_too' => 'confirm_code',
        'm_2fa_code_any' => 'confirm_code',
        'h_username' => 'confirm_username',
    ]);
}

// ── Accesso ─────────────────────────────────────────────────────────────────

function settings_action_email(mysqli $mysqli, array $user, array $post): array
{
    $userId = (int)$user['id'];
    $identifier = 'user:' . $userId;
    $newEmail = trim(settings_text($post, 'email'));

    if (auth_rate_limited($mysqli, $identifier, 'email_change_failed', 5, 30)) {
        return settings_fail(settings_t('m_rate'));
    }
    if ($newEmail === '') {
        return settings_fail(settings_t('m_email_required'), 'email');
    }
    if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
        return settings_fail(settings_t('m_email_invalid'), 'email');
    }
    if (strcasecmp($newEmail, (string)$user['email']) === 0) {
        return settings_fail(settings_t('m_email_same'), 'email');
    }
    if (!empty($user['password']) && !auth_verify_user_password($mysqli, $userId, settings_text($post, 'current_password'))) {
        auth_record_rate_failure($mysqli, $userId, $identifier, 'email_change_failed');

        return settings_fail(settings_t('m_password_wrong'), 'current_password');
    }

    $saved = updateUserSettings($mysqli, $userId, (string)$user['username'], $newEmail, '', (int)($user['nsfw'] ?? 0), (int)($user['richpresence'] ?? 0));
    if ($saved !== true) {
        return settings_helper_fail($saved, ['m_email_taken' => 'email']);
    }

    auth_record_login_attempt($mysqli, $userId, $identifier, true, 'email_change_ok');
    $sent = auth_verify_send($mysqli, ['id' => $userId, 'username' => (string)$user['username'], 'email' => $newEmail], settings_lang(), true);
    auth_revoke_current_device_session($mysqli);
    // La sessione resta, vuota: ricorda solo quale account aspetta la verifica.
    $_SESSION = [];
    session_regenerate_id(true);
    auth_pending_set($userId, false);
    $_SESSION['auth_inbox_failed'] = !$sent;

    return settings_ok('', ['redirect' => '/' . settings_lang() . '/verifica-email']);
}

function settings_action_password(mysqli $mysqli, array $user, array $post): array
{
    $userId = (int)$user['id'];
    $identifier = 'user:' . $userId;
    $new = settings_text($post, 'password');

    if (auth_rate_limited($mysqli, $identifier, 'password_change_failed', 5, 30)) {
        return settings_fail(settings_t('m_pw_rate'));
    }

    $policy = auth_password_policy_error($new, (string)$user['username'], (string)$user['email']);
    $fail = null;
    if ($new === '') {
        $fail = settings_fail(settings_t('m_pw_required'), 'password');
    } elseif ($policy !== null) {
        $fail = settings_fail(auth_password_policy_message($policy, settings_lang()), 'password');
    } elseif ($new !== settings_text($post, 'confirm_password')) {
        $fail = settings_fail(settings_t('m_pw_match'), 'confirm_password');
    } elseif (!empty($user['password']) && !auth_verify_user_password($mysqli, $userId, settings_text($post, 'current_password'))) {
        $fail = settings_fail(settings_t('m_password_wrong'), 'current_password');
    }
    if ($fail !== null) {
        auth_record_rate_failure($mysqli, $userId, $identifier, 'password_change_failed');

        return $fail;
    }

    // Scollega anche gli altri dispositivi e avvisa nella posta.
    $saved = updateUserSettings($mysqli, $userId, (string)$user['username'], (string)$user['email'], $new, (int)($user['nsfw'] ?? 0), (int)($user['richpresence'] ?? 0));
    if ($saved !== true) {
        return settings_helper_fail($saved);
    }
    auth_record_login_attempt($mysqli, $userId, $identifier, true, 'password_change_ok');

    return settings_ok(settings_t('m_pw_ok'));
}

// ── Verifica in due passaggi ────────────────────────────────────────────────

function settings_action_twofa_start(mysqli $mysqli, array $user, array $post): array
{
    $status = auth_twofa_status($mysqli, (int)$user['id']);
    if (!$status['has_columns']) {
        return settings_fail(settings_t('twofa_missing'));
    }
    if ($status['enabled']) {
        return settings_fail(settings_t('m_2fa_already'));
    }
    $secret = totp_generate_secret();
    $_SESSION['twofa_setup_secret'] = $secret;

    return settings_ok(settings_t('m_2fa_scan'), ['setup' => [
        'secret' => $secret,
        'uri' => totp_otpauth_uri('Cripsum', (string)$user['username'] ?: (string)$user['email'], $secret),
    ]]);
}

function settings_action_twofa_enable(mysqli $mysqli, array $user, array $post): array
{
    $userId = (int)$user['id'];
    $identifier = 'user:' . $userId;
    $secret = $_SESSION['twofa_setup_secret'] ?? null;

    if (auth_rate_limited($mysqli, $identifier, 'enable_2fa_failed', 5, 30)) {
        return settings_fail(settings_t('m_2fa_on_rate'));
    }
    if (!auth_twofa_status($mysqli, $userId)['has_columns']) {
        return settings_fail(settings_t('twofa_missing'));
    }
    if (!$secret) {
        return settings_fail(settings_t('m_2fa_no_setup'));
    }
    if (!totp_verify($secret, trim(settings_text($post, 'twofa_code')))) {
        auth_record_rate_failure($mysqli, $userId, $identifier, 'enable_2fa_failed');

        return settings_fail(settings_t('m_2fa_code'), 'twofa_code');
    }

    $result = auth_enable_2fa($mysqli, $userId, $secret);
    if (empty($result['ok'])) {
        return settings_fail(settings_t('m_2fa_on_err'));
    }
    unset($_SESSION['twofa_setup_secret']);

    return settings_ok(settings_t('m_2fa_on'), ['codes' => $result['backup_codes'] ?? []]);
}

/** Password attuale e codice, con i tentativi contati: serve a spegnere la 2FA e a rifare i codici. */
function settings_twofa_guard(mysqli $mysqli, int $userId, array $post, string $reason, string $rateKey, string $offKey): ?array
{
    $identifier = 'user:' . $userId;
    if (auth_rate_limited($mysqli, $identifier, $reason, 5, 30)) {
        return settings_fail(settings_t($rateKey));
    }
    if (!auth_twofa_status($mysqli, $userId)['enabled']) {
        return settings_fail(settings_t($offKey));
    }
    if (!auth_verify_user_password($mysqli, $userId, settings_text($post, 'current_password'))) {
        auth_record_rate_failure($mysqli, $userId, $identifier, $reason);

        return settings_fail(settings_t('m_password_wrong'), 'current_password');
    }
    if (!auth_verify_2fa_or_backup($mysqli, $userId, trim(settings_text($post, 'twofa_code')))) {
        auth_record_rate_failure($mysqli, $userId, $identifier, $reason);

        return settings_fail(settings_t('m_2fa_code_any'), 'twofa_code');
    }

    return null;
}

function settings_action_twofa_disable(mysqli $mysqli, array $user, array $post): array
{
    $userId = (int)$user['id'];
    $refused = settings_twofa_guard($mysqli, $userId, $post, 'disable_2fa_failed', 'm_2fa_off_rate', 'm_2fa_not_on');
    if ($refused !== null) {
        return $refused;
    }
    if (!auth_disable_2fa($mysqli, $userId)) {
        return settings_fail(settings_t('m_2fa_off_err'));
    }
    unset($_SESSION['twofa_setup_secret']);

    return settings_ok(settings_t('m_2fa_off'));
}

function settings_action_twofa_codes(mysqli $mysqli, array $user, array $post): array
{
    $userId = (int)$user['id'];
    $refused = settings_twofa_guard($mysqli, $userId, $post, 'backup_codes_failed', 'm_codes_rate', 'm_codes_need');
    if ($refused !== null) {
        return $refused;
    }
    $codes = auth_generate_backup_codes(8);

    return auth_store_backup_codes($mysqli, $userId, $codes)
        ? settings_ok(settings_t('m_codes_ok'), ['codes' => $codes])
        : settings_fail(settings_t('m_codes_err'));
}

// ── Preferenze ──────────────────────────────────────────────────────────────

/** Solo la dichiarazione dei 18 anni. Username e foto si cambiano nell'editor del profilo. */
function settings_action_adult(mysqli $mysqli, array $user, array $post): array
{
    $on = isset($post['nsfw']) ? 1 : 0;
    $saved = updateUserSettings($mysqli, (int)$user['id'], (string)$user['username'], (string)$user['email'], '', $on, (int)($user['richpresence'] ?? 0));

    return $saved === true ? settings_ok(settings_t($on ? 'm_adult_on' : 'm_adult_off')) : settings_helper_fail($saved);
}

/** Una voce della privacy. Stesse regole e stessa tabella della finestra in Amici (includes/social_core.php). */
function settings_action_privacy(mysqli $mysqli, array $user, array $post): array
{
    require_once __DIR__ . '/../social_core.php';
    $on = !empty($post['on']);
    $change = [
        'friends_only' => ['dm_from' => $on ? 'friends' : 'all'],
        'requests' => ['requests_from' => $on ? 'all' : 'none'],
        'receipts' => ['read_receipts' => $on],
        'typing' => ['typing' => $on],
        'calls' => ['calls_from' => settings_text($post, 'value')],
    ][settings_text($post, 'key')] ?? null;
    if ($change === null) {
        return settings_fail(settings_t('m_unknown'));
    }
    try {
        sc_save_settings($mysqli, (int)$user['id'], $change);
    } catch (SocialError) {
        return settings_fail(settings_t('m_unavailable'));
    }

    return settings_ok(settings_t('m_saved'));
}

function settings_action_unblock(mysqli $mysqli, array $user, array $post): array
{
    require_once __DIR__ . '/../social_core.php';
    $blockedId = filter_var($post['user_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$blockedId || $blockedId < 1 || !rt_has_table($mysqli, 'blocked_users')) {
        return settings_fail(settings_t('m_unknown'));
    }
    sc_unblock($mysqli, (int)$user['id'], (int)$blockedId);

    return settings_ok(settings_t('m_unblocked'));
}

/** Nome o foto di Discord sul profilo, uno alla volta. */
function settings_action_discord_option(mysqli $mysqli, array $user, array $post): array
{
    $column = ['avatar' => 'discord_use_avatar', 'name' => 'discord_use_display_name'][settings_text($post, 'key')] ?? null;
    if ($column === null) {
        return settings_fail(settings_t('m_unknown'));
    }
    $userId = (int)$user['id'];
    $on = !empty($post['on']) ? 1 : 0;
    $stmt = $mysqli->prepare("UPDATE utenti SET $column = ?, profile_updated_at = NOW() WHERE id = ?");
    if (!$stmt) {
        return settings_fail(settings_t('m_error'));
    }
    $stmt->bind_param('ii', $on, $userId);
    $saved = $stmt->execute();
    $stmt->close();
    if (!$saved) {
        return settings_fail(settings_t('m_error'));
    }
    if ($column === 'discord_use_avatar') {
        require_once __DIR__ . '/../avatar_fastcache.php';
        avatar_fastcache_bump($userId);
    }

    return settings_ok(settings_t('m_saved'));
}

function settings_action_discord_unlink(mysqli $mysqli, array $user, array $post): array
{
    require_once __DIR__ . '/../profile_helpers.php';

    return profile_unlink_discord($mysqli, (int)$user['id'])
        ? settings_ok(settings_t('m_discord_off'))
        : settings_fail(settings_t('discord_stop_err'));
}

/** Nome e foto insieme: il modulo di prima, per le schede rimaste aperte. */
function settings_action_discord(mysqli $mysqli, array $user, array $post): array
{
    $userId = (int)$user['id'];
    // La casella di Poppy c'e' solo dove mancano le preferenze delle notifiche:
    // altrimenti il suo interruttore sta in Notifiche.
    if (isset($post['discord_dm_notices_field']) && auth_table_exists($mysqli, 'discord_dm_optout')) {
        cripsum_discord_dm_set($mysqli, $userId, isset($post['discord_dm_notices']));
    }

    $avatar = isset($post['discord_use_avatar']) ? 1 : 0;
    $name = isset($post['discord_use_display_name']) ? 1 : 0;
    $stmt = $mysqli->prepare('UPDATE utenti SET discord_use_avatar = ?, discord_use_display_name = ?, profile_updated_at = NOW() WHERE id = ?');
    if (!$stmt) {
        return settings_fail(settings_t('m_error'));
    }
    $stmt->bind_param('iii', $avatar, $name, $userId);
    $saved = $stmt->execute();
    $stmt->close();
    if (!$saved) {
        return settings_fail(settings_t('m_error'));
    }

    // Passare dalla foto del sito a quella di Discord (o viceversa) cambia
    // l'avatar: get_pfp.php deve dimenticare il vecchio.
    require_once __DIR__ . '/../avatar_fastcache.php';
    avatar_fastcache_bump($userId);

    return settings_ok(settings_t('m_discord_ok'));
}

/** Tutta la tabella delle notifiche, oppure «Spegni tutte le email». */
function settings_action_notifications(mysqli $mysqli, array $user, array $post): array
{
    require_once __DIR__ . '/../notification_prefs.php';
    $userId = (int)$user['id'];
    if (!notif_ready($mysqli)) {
        return settings_fail(settings_t('m_notif_off'));
    }
    if (!empty($post['all_email_off'])) {
        notif_set_all_email($mysqli, $userId, false);

        return settings_ok(settings_t('m_notif_no_email'));
    }
    $saved = notif_save_form($mysqli, $userId, is_array($post['notif'] ?? null) ? $post['notif'] : []);
    if (isset($post['discord_dm_master_field']) && auth_table_exists($mysqli, 'discord_dm_optout')) {
        cripsum_discord_dm_set($mysqli, $userId, !empty($post['discord_dm_master']));
    }

    return $saved ? settings_ok(settings_t('m_notif_ok')) : settings_fail(settings_t('m_error'));
}

/** Un solo interruttore della tabella: due schede aperte non si cancellano le scelte a vicenda. */
function settings_action_notification(mysqli $mysqli, array $user, array $post): array
{
    require_once __DIR__ . '/../notification_prefs.php';
    if (!notif_ready($mysqli)) {
        return settings_fail(settings_t('m_notif_off'));
    }
    $type = settings_text($post, 'type');
    $channel = settings_text($post, 'channel');
    if (!is_bool(notif_default($type, $channel))) {
        return settings_fail(settings_t('m_unknown'));
    }

    return notif_set($mysqli, (int)$user['id'], $type, $channel, !empty($post['on']))
        ? settings_ok(settings_t('m_saved'))
        : settings_fail(settings_t('m_error'));
}

/** L'interruttore generale dei messaggi di Poppy su Discord. */
function settings_action_poppy(mysqli $mysqli, array $user, array $post): array
{
    if (!auth_table_exists($mysqli, 'discord_dm_optout')) {
        return settings_fail(settings_t('m_notif_off'));
    }
    $on = !empty($post['on']);
    cripsum_discord_dm_set($mysqli, (int)$user['id'], $on);

    return settings_ok(settings_t($on ? 'm_poppy_on' : 'm_poppy_off'));
}

/** Una delle due scelte del Rewind; l'altra resta com'e'. */
function settings_action_rewind_option(mysqli $mysqli, array $user, array $post): array
{
    require_once __DIR__ . '/../rewind_helpers.php';
    $column = ['tracking' => 'tracking_enabled', 'friends' => 'share_top_friend'][settings_text($post, 'key')] ?? null;
    if ($column === null) {
        return settings_fail(settings_t('m_unknown'));
    }
    if (!rewind_available($mysqli)) {
        return settings_fail(settings_t('rw_off'));
    }
    $userId = (int)$user['id'];
    $prefs = rewind_get_prefs($mysqli, $userId);
    $prefs[$column] = !empty($post['on']);

    return rewind_save_prefs($mysqli, $userId, $prefs['tracking_enabled'], $prefs['share_top_friend'])
        ? settings_ok(settings_t('m_saved'))
        : settings_fail(settings_t('m_error'));
}

/** Le due azioni del Rewind: i controlli stanno nel loro modulo, che legge $_POST. */
function settings_action_rewind(mysqli $mysqli, array $user, array $post): array
{
    require_once __DIR__ . '/../rewind_helpers.php';
    $result = rewind_settings_handle_post($mysqli, (int)$user['id'], settings_text($post, 'action'), settings_lang() === 'en');

    return empty($result['ok'])
        ? settings_fail($result['message'] ?? settings_t('m_error'))
        : settings_ok($result['message']);
}

// ── Dispositivi e stato dell'account ────────────────────────────────────────

function settings_action_device(mysqli $mysqli, array $user, array $post): array
{
    $sessionId = filter_var($post['device_session_id'] ?? null, FILTER_VALIDATE_INT);

    return $sessionId && auth_revoke_device_session($mysqli, (int)$user['id'], (int)$sessionId)
        ? settings_ok(settings_t('m_device_ok'))
        : settings_fail(settings_t('m_device_err'));
}

function settings_action_devices(mysqli $mysqli, array $user, array $post): array
{
    if (!auth_device_sessions_available($mysqli)) {
        return settings_fail(settings_t('m_devices_off'));
    }
    $count = auth_revoke_other_device_sessions($mysqli, (int)$user['id']);

    return settings_ok($count > 1 ? settings_t('m_devices_n', $count) : settings_t($count === 1 ? 'm_devices_1' : 'm_devices_0'));
}

/** Ricorso su un warn: regole e controlli in includes/moderation_appeals.php, che legge $_POST. */
function settings_action_appeal(mysqli $mysqli, array $user, array $post): array
{
    require_once __DIR__ . '/../moderation_appeals.php';
    $result = appeal_handle_post($mysqli, (int)$user['id'], settings_lang());

    return $result['ok'] ? settings_ok($result['message']) : settings_fail($result['message'], 'appeal_message');
}

// ── Dati ed eliminazione ────────────────────────────────────────────────────

function settings_action_export(mysqli $mysqli, array $user, array $post): array
{
    $userId = (int)$user['id'];
    if (!account_ensure_schema($mysqli)) {
        return settings_fail(settings_t('m_unavailable'));
    }
    $refused = settings_reauth($mysqli, $userId, $post);
    if ($refused !== null) {
        return $refused;
    }
    $cooldown = account_export_cooldown($mysqli, $userId);
    if ($cooldown > 0) {
        return settings_fail(settings_t('m_export_wait', account_format_duration($cooldown, settings_lang())));
    }

    // Un formato sconosciuto diventa testo: lo decide account_build_export().
    $result = account_build_export($mysqli, $userId, settings_text($post, 'export_format') ?: 'txt', settings_lang());

    return $result['ok'] ? settings_ok(settings_t('m_export_ok', ACCOUNT_EXPORT_TTL_DAYS)) : settings_helper_fail($result['message']);
}

function settings_action_delete(mysqli $mysqli, array $user, array $post): array
{
    $userId = (int)$user['id'];
    if (!account_ensure_schema($mysqli)) {
        return settings_fail(settings_t('m_unavailable'));
    }
    $refused = settings_reauth($mysqli, $userId, $post);
    if ($refused !== null) {
        return $refused;
    }
    if (empty($post['confirm_understand'])) {
        return settings_fail(settings_t('m_delete_ack'), 'confirm_understand');
    }
    $result = account_request_deletion($mysqli, $userId);
    if (!$result['ok']) {
        return settings_helper_fail($result['message']);
    }

    account_notify_deletion_scheduled($mysqli, $userId, $result['scheduled_for'] ?? null, settings_lang());
    // Fuori da tutti i dispositivi: rientrare annulla la cancellazione.
    auth_revoke_other_device_sessions($mysqli, $userId);
    auth_revoke_current_device_session($mysqli);
    // La sessione si svuota ma resta aperta, altrimenti il messaggio per la
    // pagina di accesso andrebbe perso.
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['login_message'] = settings_t('m_delete_ok', date('d/m/Y', strtotime((string)($result['scheduled_for'] ?? 'now'))));

    return settings_ok('', ['redirect' => '/' . settings_lang() . '/accedi']);
}

function settings_action_delete_undo(mysqli $mysqli, array $user, array $post): array
{
    return account_cancel_deletion($mysqli, (int)$user['id'])
        ? settings_ok(settings_t('m_undo_ok'))
        : settings_fail(settings_t('m_undo_none'));
}
