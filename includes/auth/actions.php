<?php
declare(strict_types=1);

/**
 * Cosa succede quando si invia un modulo delle pagine d'accesso.
 *
 * Ogni azione restituisce un risultato, e page.php lo manda come JSON a
 * flow.js o lo stampa nella pagina per chi non ha JavaScript:
 *
 *   ok        e' andata
 *   code      cosa e' successo, in una parola
 *   fields    [nome del campo => messaggio] da segnare ('' = solo segnato)
 *   notice    avviso sopra il modulo: tone, title, html, resend, google
 *   redirect  pagina in cui andare
 *   screen    [schermata, dati] da mettere al posto di questa
 *   url       l'indirizzo di quella schermata
 *   wait      secondi prima di poter reinviare
 *   note      riga sotto il pulsante di reinvio
 */

// ── Utilita' ────────────────────────────────────────────────────────────────

/** Durata in parole, arrotondata ai minuti. */
function authf_minutes(int $seconds): string
{
    $minutes = max(1, (int)ceil($seconds / 60));

    return $minutes === 1 ? authf_t('minutes_one') : authf_t('minutes', $minutes);
}

function authf_notice(string $tone, string $key, string $html = ''): array
{
    return ['tone' => $tone, 'title' => authf_t('n_' . $key . '_t'), 'html' => $html !== '' ? $html : authf_t('n_' . $key)];
}

function authf_rate_notice(int $seconds): array
{
    return authf_notice('warn', 'rate', authf_h(authf_t('n_rate', authf_minutes($seconds))));
}

function authf_fail(string $code, array $fields = [], ?array $notice = null): array
{
    return ['ok' => false, 'code' => $code, 'fields' => $fields, 'notice' => $notice];
}

/** L'email come la si salva e la si cerca: senza spazi, in minuscolo. */
function authf_post_email(): string
{
    return mb_strtolower(trim((string)($_POST['email'] ?? '')), 'UTF-8');
}

function authf_email_ok(string $email): bool
{
    return strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/** Gli errori di una password nuova e della sua ripetizione. */
function authf_password_errors(string $password, string $repeat, string $field, string $repeatField): array
{
    $errors = [];
    $policy = auth_password_policy_error($password);
    if ($password === '') {
        $errors[$field] = authf_t('f_required');
    } elseif ($policy !== null) {
        $errors[$field] = authf_t($policy === 'max_length' ? 'f_pw_max' : 'f_pw_min');
    }
    if ($repeat === '') {
        $errors[$repeatField] = authf_t('f_required');
    } elseif (!isset($errors[$field]) && !hash_equals($password, $repeat)) {
        $errors[$repeatField] = authf_t('f_pw_nomatch');
    }

    return $errors;
}

/** m•••@gmail.com: si vede quale casella guardare, non l'indirizzo intero. */
function authf_mask_email(string $email): string
{
    [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

    return mb_substr($name, 0, 1, 'UTF-8') . '•••@' . $domain;
}

// ── reCAPTCHA ───────────────────────────────────────────────────────────────

const AUTHF_CAPTCHA_PASS = 600; // dieci minuti, un account

/** Il controllo e' gia' stato superato in questa sessione e non e' stato ancora speso. */
function authf_captcha_passed(): bool
{
    return (int)($_SESSION['auth_captcha_ok'] ?? 0) > time();
}

function authf_captcha_verify(string $response): bool
{
    $secret = defined('RECAPTCHA_SECRET') ? (string)RECAPTCHA_SECRET : (string)(getenv('RECAPTCHA_SECRET') ?: '');
    if ($secret === '' || $response === '' || strlen($response) > 8192) {
        return false;
    }

    $curl = curl_init('https://www.google.com/recaptcha/api/siteverify');
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['secret' => $secret, 'response' => $response, 'remoteip' => auth_client_ip()]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
    ]);
    $body = curl_exec($curl);
    curl_close($curl);
    $data = is_string($body) ? json_decode($body, true) : null;

    return is_array($data) && !empty($data['success']);
}

// ── Accedi ──────────────────────────────────────────────────────────────────

function authf_action_login(mysqli $mysqli): array
{
    $identifier = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $_SESSION['auth_remember_choice'] = isset($_POST['remember']) ? 1 : 0;

    $missing = array_filter([
        'email' => $identifier === '' ? authf_t('f_required') : null,
        'password' => $password === '' ? authf_t('f_required') : null,
    ]);
    if ($missing) {
        return authf_fail('fields', $missing);
    }

    $result = auth_start_password_login($mysqli, $identifier, $password);

    if (!empty($result['ok'])) {
        auth_pending_clear();

        return ['ok' => true, 'redirect' => authf_take_redirect()];
    }
    if (!empty($result['twofa_required'])) {
        return ['ok' => true, 'screen' => ['twofa', []], 'url' => authf_url('verifica-2fa')];
    }

    $forgot = authf_h(authf_url('password-dimenticata'));
    switch ($result['code'] ?? '') {
        case 'unverified':
            $user = $result['user'];
            auth_pending_set((int)$user['id'], false);
            $notice = authf_notice('warn', 'unverified', authf_t('n_unverified', '<b>' . authf_h(authf_mask_email((string)$user['email'])) . '</b>'));
            $notice['resend'] = auth_verify_wait($mysqli, (int)$user['id']);

            return authf_fail('unverified', [], $notice);

        case 'google_only':
            return authf_fail('google_only', [], authf_notice('warn', 'google') + ['google' => true]);

        case 'rate':
            $html = authf_t('n_rate_login', authf_h(authf_minutes((int)($result['retry_after'] ?? 900))), $forgot);

            return authf_fail('rate', [], authf_notice('warn', 'rate', $html));

        case 'banned':
            // Password giusta su un account bannato: si va alla pagina della
            // sospensione, che col gettone mostra il motivo e il ricorso.
            if (!empty($result['user_id'])) {
                require_once __DIR__ . '/../appeal_access.php';
                appeal_access_grant((int)$result['user_id']);
                if (function_exists('auth_mark_banned_browser')) {
                    auth_mark_banned_browser((int)$result['user_id']);
                }

                return ['ok' => true, 'redirect' => authf_url('banned')];
            }

            return authf_fail('banned', [], authf_notice('error', 'banned', authf_t('n_banned', authf_h(authf_url('supporto')))));

        case 'credentials':
            return authf_fail('credentials', ['password' => ''], authf_notice('error', 'credentials', authf_t('n_credentials', $forgot)));
    }

    return authf_fail('error', [], authf_notice('error', 'error'));
}

// ── Registrati ──────────────────────────────────────────────────────────────

/**
 * L'ordine conta. Gli errori di compilazione si dicono senza contare niente;
 * il limite, il reCAPTCHA e i nomi gia' presi vengono dopo. Cosi' chi sbaglia
 * a scrivere non si blocca, e sapere se un'email ha un account costa un
 * reCAPTCHA e un tentativo su cinque.
 */
function authf_action_register(mysqli $mysqli): array
{
    $username = strtolower(trim((string)($_POST['username'] ?? '')));
    $email = authf_post_email();
    $password = (string)($_POST['password'] ?? '');

    $fields = [];
    if ($username === '') {
        $fields['username'] = authf_t('f_required');
    } elseif (!auth_is_valid_username($username)) {
        $fields['username'] = authf_t('f_username_invalid');
    } elseif (cripsum_is_reserved_name($username)) {
        $fields['username'] = authf_t('f_username_reserved');
    }
    if ($email === '') {
        $fields['email'] = authf_t('f_required');
    } elseif (!authf_email_ok($email)) {
        $fields['email'] = authf_t('f_email_invalid');
    }
    $fields += authf_password_errors($password, (string)($_POST['repeatPassword'] ?? ''), 'password', 'repeatPassword');
    if (!isset($_POST['acceptTerms'])) {
        $fields['acceptTerms'] = authf_t('f_terms');
    }
    $captcha = (string)($_POST['g-recaptcha-response'] ?? '');
    if ($captcha === '' && !authf_captcha_passed()) {
        $fields['captcha'] = authf_t('f_captcha');
    }
    if ($fields) {
        return authf_fail('fields', $fields);
    }

    if (auth_rate_limited($mysqli, $email, 'register_attempt', 5, 30)) {
        return authf_fail('rate', [], authf_rate_notice(auth_rate_retry_after($mysqli, $email, 'register_attempt', 5, 30)));
    }
    // Da qui ogni invio conta.
    auth_record_rate_failure($mysqli, null, $email, 'register_attempt');

    if (!authf_captcha_passed()) {
        if (!authf_captcha_verify($captcha)) {
            return authf_fail('captcha', ['captcha' => authf_t('f_captcha_failed')]);
        }
        $_SESSION['auth_captcha_ok'] = time() + AUTHF_CAPTCHA_PASS;
    }

    $result = auth_register_account($mysqli, $username, $email, $password, authf_lang());
    if (!$result['ok']) {
        switch ($result['code']) {
            case 'email_taken':
                return authf_fail('email_taken', ['email' => authf_t('f_email_taken')]);
            case 'username_taken':
                return authf_fail('username_taken', ['username' => authf_t('f_username_taken')]);
            case 'username_reserved':
                return authf_fail('username_reserved', ['username' => authf_t('f_username_reserved')]);
            case 'username_invalid':
                return authf_fail('username_invalid', ['username' => authf_t('f_username_invalid')]);
        }

        return authf_fail('error', [], authf_notice('error', 'error'));
    }

    unset($_SESSION['auth_captcha_ok'], $_SESSION['auth_inbox']);
    auth_pending_set((int)$result['user']['id'], true);
    $_SESSION['auth_inbox_failed'] = empty($result['sent']);

    return ['ok' => true, 'screen' => authf_inbox_screen($mysqli), 'url' => authf_url('verifica-email')];
}

// ── Verifica dell'email ─────────────────────────────────────────────────────

/** La schermata «Controlla la tua casella», o quella per chiedere il link se non si sa a chi. */
function authf_inbox_screen(mysqli $mysqli): array
{
    $user = auth_pending_user($mysqli);
    if ($user) {
        return ['inbox', [
            'email' => (string)$user['email'],
            'own' => true,
            'signup' => $user['signup'],
            'failed' => !empty($_SESSION['auth_inbox_failed']),
            'wait' => auth_verify_wait($mysqli, (int)$user['id']),
        ]];
    }

    $inbox = $_SESSION['auth_inbox'] ?? null;
    if (is_array($inbox) && time() - (int)$inbox['at'] < AUTH_PENDING_TTL) {
        return ['inbox', [
            'email' => (string)$inbox['email'],
            'own' => false,
            'signup' => false,
            'failed' => false,
            'wait' => max(0, AUTH_MAIL_COOLDOWN - (time() - (int)$inbox['at'])),
        ]];
    }

    return ['resend', []];
}

function authf_action_verify(mysqli $mysqli): array
{
    switch ((string)($_POST['action'] ?? '')) {
        case 'check':
            return authf_action_verify_check($mysqli);
        case 'change_email':
            return authf_action_verify_change($mysqli);
        case 'resend':
            return authf_action_verify_resend($mysqli);
    }

    return authf_action_verify_by_email($mysqli);
}

/** «Reinvia email» dell'account che questo browser ha in attesa (o dell'indirizzo scritto prima). */
function authf_action_verify_resend(mysqli $mysqli): array
{
    $user = auth_pending_user($mysqli);
    if (!$user) {
        $email = (string)($_SESSION['auth_inbox']['email'] ?? '');
        if ($email === '') {
            return ['ok' => false, 'code' => 'gone', 'screen' => ['resend', []], 'url' => authf_url('verifica-email')];
        }

        return authf_resend_to($mysqli, $email);
    }

    $result = auth_verify_resend($mysqli, $user, authf_lang());
    $_SESSION['auth_inbox_failed'] = $result['code'] === 'failed';
    $out = ['ok' => $result['ok'], 'code' => $result['code'], 'wait' => $result['wait'], 'url' => authf_url('verifica-email')];

    switch ($result['code']) {
        case 'sent':
            return $out + ['note' => authf_t('resend_sent')];
        case 'wait':
            return $out + ['note' => authf_t('resend_wait')];
        case 'rate':
            return $out + ['note' => authf_t('n_rate', authf_minutes($result['wait']))];
        case 'verified':
            return $out + ['note' => authf_t('resend_verified')];
    }

    return $out + ['note' => authf_t('resend_failed')];
}

/** Il link chiesto scrivendo un'email: la risposta e' la stessa che l'account ci sia o no. */
function authf_action_verify_by_email(mysqli $mysqli): array
{
    $email = authf_post_email();
    if ($email === '') {
        return authf_fail('fields', ['email' => authf_t('f_required')]);
    }
    if (!authf_email_ok($email)) {
        return authf_fail('fields', ['email' => authf_t('f_email_invalid')]);
    }

    return authf_resend_to($mysqli, $email);
}

function authf_resend_to(mysqli $mysqli, string $email): array
{
    $inbox = $_SESSION['auth_inbox'] ?? null;
    $wait = is_array($inbox) && $inbox['email'] === $email ? AUTH_MAIL_COOLDOWN - (time() - (int)$inbox['at']) : 0;
    if ($wait > 0) {
        return ['ok' => false, 'code' => 'wait', 'wait' => $wait, 'note' => authf_t('resend_wait'), 'screen' => authf_inbox_screen($mysqli), 'url' => authf_url('verifica-email')];
    }
    if (auth_rate_limited($mysqli, $email, 'verify_resend', 5, 60)) {
        return authf_fail('rate', [], authf_rate_notice(auth_rate_retry_after($mysqli, $email, 'verify_resend', 5, 60)));
    }
    auth_record_rate_failure($mysqli, null, $email, 'verify_resend');

    $user = auth_get_user_by_identifier($mysqli, $email);
    if ($user && (int)$user['email_verificata'] === 0 && auth_verify_wait($mysqli, (int)$user['id']) === 0) {
        auth_verify_send($mysqli, $user, authf_lang());
    }

    auth_pending_clear();
    $_SESSION['auth_inbox'] = ['email' => $email, 'at' => time()];

    return ['ok' => true, 'code' => 'sent', 'wait' => AUTH_MAIL_COOLDOWN, 'note' => authf_t('resend_sent'), 'screen' => authf_inbox_screen($mysqli), 'url' => authf_url('verifica-email')];
}

/** «Ho già verificato»: se e' vero si entra, perche' il browser e' quello della registrazione. */
function authf_action_verify_check(mysqli $mysqli): array
{
    $user = auth_pending_user($mysqli);
    if ($user && (int)$user['email_verificata'] === 1) {
        $name = (string)$user['username'];
        if (auth_pending_login($mysqli, (int)$user['id'])) {
            return ['ok' => true, 'screen' => authf_welcome_screen('welcome_verified', $name), 'url' => authf_url('verifica-email?esito=1')];
        }
        auth_pending_clear();

        return ['ok' => true, 'screen' => ['verified', ['already' => true]], 'url' => authf_url('verifica-email?esito=1')];
    }
    if (!$user) {
        return ['ok' => true, 'redirect' => authf_url('accedi')];
    }

    return ['ok' => false, 'code' => 'not_yet', 'note' => authf_t('inbox_not_yet'), 'url' => authf_url('verifica-email')];
}

/** Indirizzo sbagliato: si cambia solo da dove si e' creato l'account, e solo finche' non e' verificato. */
function authf_action_verify_change(mysqli $mysqli): array
{
    $user = auth_pending_user($mysqli);
    if (!$user || !$user['signup'] || (int)$user['email_verificata'] === 1) {
        return ['ok' => true, 'screen' => authf_inbox_screen($mysqli), 'url' => authf_url('verifica-email')];
    }

    $userId = (int)$user['id'];
    $email = authf_post_email();
    if ($email === '' || !authf_email_ok($email)) {
        return authf_fail('fields', ['email' => authf_t($email === '' ? 'f_required' : 'f_email_invalid')]);
    }
    if ($email === mb_strtolower((string)$user['email'], 'UTF-8')) {
        return authf_fail('fields', ['email' => authf_t('f_email_same')]);
    }

    $identifier = 'user:' . $userId;
    if (auth_rate_limited($mysqli, $identifier, 'signup_email_change', 5, 60)) {
        return authf_fail('rate', [], authf_rate_notice(auth_rate_retry_after($mysqli, $identifier, 'signup_email_change', 5, 60)));
    }
    auth_record_rate_failure($mysqli, $userId, $identifier, 'signup_email_change');

    if (auth_email_taken($mysqli, $email, $userId)) {
        return authf_fail('email_taken', ['email' => authf_t('f_email_taken')]);
    }

    // Il link mandato all'indirizzo di prima non deve attivare quello nuovo.
    $stmt = $mysqli->prepare('UPDATE utenti SET email = ?, email_token = NULL WHERE id = ? AND email_verificata = 0 LIMIT 1');
    if (!$stmt) {
        return authf_fail('error', [], authf_notice('error', 'error'));
    }
    $stmt->bind_param('si', $email, $userId);
    try {
        $ok = $stmt->execute() && $stmt->affected_rows === 1;
    } catch (mysqli_sql_exception $e) {
        $ok = false; // presa da un altro nello stesso istante
    }
    $stmt->close();
    if (!$ok) {
        return authf_fail('error', [], authf_notice('error', 'error'));
    }

    $_SESSION['auth_inbox_failed'] = !auth_verify_send($mysqli, ['id' => $userId, 'username' => $user['username'], 'email' => $email], authf_lang());

    return ['ok' => true, 'screen' => authf_inbox_screen($mysqli), 'url' => authf_url('verifica-email')];
}

/** Il link nell'email. Va bene se lo si apre due volte e se lo apre prima l'antivirus. */
function authf_open_verify_link(mysqli $mysqli, string $token): array
{
    $result = auth_verify_consume($mysqli, $token);
    $user = $result['user'];

    if ($result['state'] === 'invalid' || $result['state'] === 'expired') {
        return ['screen' => ['link_bad', ['email' => $user ? (string)$user['email'] : '']]];
    }
    if ($result['state'] === 'verified') {
        sendWelcomeEmail((string)$user['email'], (string)$user['username'], authf_lang());
    }

    if (auth_pending_login($mysqli, (int)$user['id'])) {
        authf_welcome_screen('welcome_verified', (string)$user['username']);
    } else {
        auth_pending_clear();
        $_SESSION['auth_verified'] = ['already' => $result['state'] === 'already', 'at' => time()];
    }

    // Via il token dall'indirizzo.
    return ['redirect' => authf_url('verifica-email?esito=1')];
}

/** «Sei dentro»: resta in sessione, cosi' ricaricare non la perde. */
function authf_welcome_screen(string $textKey, string $username): array
{
    $_SESSION['auth_welcome'] = [
        'text' => $textKey,
        'username' => $username,
        'back' => (string)($_SESSION['redirect_after_login'] ?? ''),
        'at' => time(),
    ];
    unset($_SESSION['redirect_after_login'], $_SESSION['auth_inbox'], $_SESSION['auth_inbox_failed']);

    return ['welcome', $_SESSION['auth_welcome']];
}

// ── Google ──────────────────────────────────────────────────────────────────

const AUTHF_GOOGLE_TTL = 900;

/** La registrazione con Google in corso, o null se e' scaduta. */
function authf_google_pending(): ?array
{
    $pending = $_SESSION['pending_google_signup'] ?? null;
    if (!is_array($pending) || empty($pending['email']) || empty($pending['google_id']) || time() - (int)($pending['started_at'] ?? 0) > AUTHF_GOOGLE_TTL) {
        unset($_SESSION['pending_google_signup']);

        return null;
    }

    return $pending;
}

function authf_action_google(mysqli $mysqli): array
{
    $pending = authf_google_pending();
    if (($_POST['action'] ?? '') === 'cancel') {
        unset($_SESSION['pending_google_signup']);

        return ['ok' => true, 'redirect' => authf_url('accedi')];
    }
    if (!$pending) {
        $_SESSION['login_message'] = authf_t('google_expired');

        return ['ok' => false, 'code' => 'expired', 'redirect' => authf_url('accedi')];
    }

    $username = strtolower(trim((string)($_POST['username'] ?? '')));
    $fields = [];
    $state = $username === '' ? 'empty' : auth_username_state($mysqli, $username);
    if ($state !== 'free') {
        $fields['username'] = authf_t($state === 'empty' ? 'f_required' : 'f_username_' . $state);
    }
    if (!isset($_POST['acceptTerms'])) {
        $fields['acceptTerms'] = authf_t('f_terms');
    }
    if ($fields) {
        return authf_fail('fields', $fields);
    }

    $email = (string)$pending['email'];
    if (auth_email_taken($mysqli, $email)) {
        unset($_SESSION['pending_google_signup']);
        $_SESSION['login_message'] = authf_t('google_exists');

        return ['ok' => false, 'code' => 'exists', 'redirect' => authf_url('accedi')];
    }

    $user = auth_google_create_account($mysqli, $email, (string)$pending['google_id'], $username);
    if ($user === null) {
        return authf_fail('error', [], authf_notice('error', 'error'));
    }

    unset($_SESSION['pending_google_signup']);
    auth_complete_login($user, $mysqli);
    auth_record_login_attempt($mysqli, (int)$user['id'], $email, true, 'google_register_ok');

    if (function_exists('notifyDiscordSiteLogs')) {
        notifyDiscordSiteLogs('register', 'Nuova Registrazione Utente', "Un nuovo utente **{$user['username']}** si è registrato sul sito!", [
            ['name' => 'Email', 'value' => $email, 'inline' => true],
            ['name' => 'Metodo', 'value' => 'Google', 'inline' => true],
        ], (int)$user['id']);
    }

    return ['ok' => true, 'screen' => authf_welcome_screen('welcome_google', $username), 'url' => authf_url('conferma-registrazione')];
}

/** L'accesso con Google in attesa della password dell'account: [dati, utente] o null. */
function authf_gconfirm_pending(mysqli $mysqli): ?array
{
    $pending = $_SESSION['pending_google_confirm'] ?? null;
    if (!is_array($pending) || empty($pending['user_id']) || time() - (int)($pending['started_at'] ?? 0) > 600) {
        unset($_SESSION['pending_google_confirm']);

        return null;
    }
    $user = auth_get_user_by_id($mysqli, (int)$pending['user_id']);

    return $user ? [$pending, $user] : null;
}

function authf_action_gconfirm(mysqli $mysqli): array
{
    $found = authf_gconfirm_pending($mysqli);
    if (!$found) {
        $_SESSION['login_message'] = authf_t('gconfirm_expired');

        return ['ok' => false, 'code' => 'expired', 'redirect' => authf_url('accedi')];
    }
    [$pending, $user] = $found;
    $userId = (int)$user['id'];
    $email = (string)$pending['email'];
    $password = (string)($_POST['password'] ?? '');

    if ($password === '') {
        return authf_fail('fields', ['password' => authf_t('f_required')]);
    }
    if (auth_rate_limited($mysqli, $email, 'google_password_confirm_failed', 6, 10)) {
        return authf_fail('rate', [], authf_rate_notice(auth_rate_retry_after($mysqli, $email, 'google_password_confirm_failed', 6, 10)));
    }
    if (!auth_verify_user_password($mysqli, $userId, $password)) {
        auth_record_rate_failure($mysqli, $userId, $email, 'google_password_confirm_failed');

        return authf_fail('credentials', ['password' => authf_t('f_pw_wrong')]);
    }

    $googleId = (string)($pending['google_id'] ?? '');
    if ($googleId !== '') {
        $stmt = $mysqli->prepare("UPDATE utenti SET google_id = ? WHERE id = ? AND (google_id IS NULL OR google_id = '') LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('si', $googleId, $userId);
            $stmt->execute();
            $stmt->close();
        }
    }

    $redirect = (string)($pending['redirect'] ?? 'home');
    unset($_SESSION['pending_google_confirm']);

    if ((int)($user['twofa_enabled'] ?? 0) === 1 && !empty($user['twofa_secret'])) {
        $_SESSION['pending_2fa_user_id'] = $userId;
        $_SESSION['pending_2fa_started_at'] = time();
        $_SESSION['pending_2fa_identifier'] = $email;
        $_SESSION['pending_2fa_redirect'] = $redirect;
        auth_record_login_attempt($mysqli, $userId, $email, true, 'google_password_ok_2fa_pending');

        return ['ok' => true, 'screen' => ['twofa', []], 'url' => authf_url('verifica-2fa')];
    }

    auth_complete_login($user, $mysqli);
    auth_record_login_attempt($mysqli, $userId, $email, true, 'google_password_confirmed_ok');
    unset($_SESSION['redirect_after_login']);

    return ['ok' => true, 'redirect' => authf_redirect_url($redirect)];
}

// ── 2FA ─────────────────────────────────────────────────────────────────────

/** C'e' un login che aspetta il codice, da non piu' di dieci minuti? */
function authf_twofa_pending(): bool
{
    if (empty($_SESSION['pending_2fa_user_id'])) {
        return false;
    }
    if (time() - (int)($_SESSION['pending_2fa_started_at'] ?? 0) <= 600) {
        return true;
    }
    unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_started_at'], $_SESSION['pending_2fa_identifier'], $_SESSION['pending_2fa_redirect']);

    return false;
}

function authf_action_twofa(mysqli $mysqli): array
{
    $backup = ($_POST['mode'] ?? '') === 'backup';
    $code = trim((string)($_POST['twofa_code'] ?? ''));

    if (!authf_twofa_pending()) {
        $_SESSION['login_message'] = authf_t('twofa_expired');

        return ['ok' => false, 'code' => 'expired', 'redirect' => authf_url('accedi')];
    }
    if ($code === '') {
        return authf_fail('fields', ['twofa_code' => authf_t('f_required')]);
    }

    $result = auth_verify_2fa_login($mysqli, $code);
    if (!empty($result['ok'])) {
        if (!empty($result['used_backup'])) {
            $_SESSION['login_message'] = authf_t('twofa_backup_used');
        }

        return ['ok' => true, 'redirect' => authf_redirect_url((string)($result['redirect'] ?? 'home'))];
    }

    switch ($result['code'] ?? '') {
        case 'rate':
            return authf_fail('rate', [], authf_rate_notice((int)($result['retry_after'] ?? 600)));
        case 'expired':
            $_SESSION['login_message'] = authf_t('twofa_expired');

            return ['ok' => false, 'code' => 'expired', 'redirect' => authf_url('accedi')];
    }

    return authf_fail('invalid', ['twofa_code' => authf_t($backup ? 'twofa_backup_invalid' : 'twofa_invalid')]);
}

// ── Recupero password ───────────────────────────────────────────────────────

function authf_forgot_screen(): ?array
{
    $sent = $_SESSION['auth_forgot'] ?? null;
    if (!is_array($sent) || time() - (int)$sent['at'] > 900) {
        return null;
    }

    return ['forgot_sent', ['email' => (string)$sent['email'], 'wait' => max(0, AUTH_MAIL_COOLDOWN - (time() - (int)$sent['at']))]];
}

function authf_action_forgot(mysqli $mysqli): array
{
    $email = authf_post_email();
    $url = authf_url('password-dimenticata');
    if ($email === '') {
        return authf_fail('fields', ['email' => authf_t('f_required')]);
    }
    if (!authf_email_ok($email)) {
        return authf_fail('fields', ['email' => authf_t('f_email_invalid')]);
    }

    $sent = $_SESSION['auth_forgot'] ?? null;
    $wait = is_array($sent) && $sent['email'] === $email ? AUTH_MAIL_COOLDOWN - (time() - (int)$sent['at']) : 0;
    if ($wait > 0) {
        return ['ok' => false, 'code' => 'wait', 'wait' => $wait, 'note' => authf_t('resend_wait'), 'screen' => authf_forgot_screen(), 'url' => $url];
    }
    // Il limite vale per qualsiasi indirizzo scritto, esista o no: non rivela niente.
    if (auth_rate_limited($mysqli, $email, 'password_reset_request', 3, 30)) {
        return authf_fail('rate', [], authf_rate_notice(auth_rate_retry_after($mysqli, $email, 'password_reset_request', 3, 30)));
    }

    $stmt = $mysqli->prepare('SELECT id, username FROM utenti WHERE email = ? LIMIT 1');
    $user = null;
    if ($stmt) {
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    if ($user) {
        $userId = (int)$user['id'];
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
        $stmt = $mysqli->prepare('UPDATE utenti SET reset_token = ?, token_scadenza = ? WHERE id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('ssi', $tokenHash, $expires, $userId);
            $stmt->execute();
            $stmt->close();

            $lang = authf_lang();
            $link = rtrim(defined('SITE_URL') ? (string)SITE_URL : 'https://cripsum.com', '/') . '/' . $lang . '/reset_password.php?token=' . rawurlencode($token);
            cripsum_send_password_reset_email($email, (string)$user['username'], $link, $lang);
            if (function_exists('cripsum_log_activity')) {
                cripsum_log_activity($mysqli, $userId, 'password_reset_request', 'Richiesto link di reset password');
            }
        }
    }

    auth_record_rate_failure($mysqli, $user ? (int)$user['id'] : null, $email, 'password_reset_request');
    $_SESSION['auth_forgot'] = ['email' => $email, 'at' => time()];

    return ['ok' => true, 'code' => 'sent', 'wait' => AUTH_MAIL_COOLDOWN, 'note' => authf_t('resend_sent'), 'screen' => authf_forgot_screen(), 'url' => $url];
}

/** L'account a cui appartiene un link di recupero ancora valido. */
function authf_reset_user(mysqli $mysqli, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
        return null;
    }
    $hash = hash('sha256', $token);
    $stmt = $mysqli->prepare('SELECT id, username, email FROM utenti WHERE reset_token = ? AND token_scadenza > NOW() LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $hash);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $user ?: null;
}

function authf_action_reset(mysqli $mysqli): array
{
    $token = (string)($_POST['token'] ?? '');
    $password = (string)($_POST['nuova_password'] ?? '');
    $identifier = 'reset:' . substr(hash('sha256', $token), 0, 32);

    if (auth_rate_limited($mysqli, $identifier, 'password_reset_submit_failed', 5, 30)) {
        return authf_fail('rate', [], authf_rate_notice(auth_rate_retry_after($mysqli, $identifier, 'password_reset_submit_failed', 5, 30)));
    }

    $user = authf_reset_user($mysqli, $token);
    if (!$user) {
        auth_record_rate_failure($mysqli, null, $identifier, 'password_reset_submit_failed');

        return ['ok' => false, 'code' => 'link', 'screen' => ['reset_bad', []], 'url' => authf_url('reset_password')];
    }

    // Una password scritta male non e' un tentativo di abuso.
    $fields = authf_password_errors($password, (string)($_POST['ripeti_password'] ?? ''), 'nuova_password', 'ripeti_password');
    if ($fields) {
        return authf_fail('fields', $fields);
    }

    $userId = (int)$user['id'];
    $hash = auth_password_hash_secure($password);
    $tokenHash = hash('sha256', $token);
    $stmt = $mysqli->prepare('UPDATE utenti SET password = ?, reset_token = NULL, token_scadenza = NULL WHERE id = ? AND reset_token = ? AND token_scadenza > NOW() LIMIT 1');
    $updated = false;
    if ($stmt) {
        $stmt->bind_param('sis', $hash, $userId, $tokenHash);
        $updated = $stmt->execute() && $stmt->affected_rows === 1;
        $stmt->close();
    }
    if (!$updated) {
        return authf_fail('error', [], authf_notice('error', 'error'));
    }

    auth_revoke_all_device_sessions($mysqli, $userId);
    // Chi reimposta la password puo' averla persa: via anche chiavi e app collegate.
    require_once __DIR__ . '/../api/revoke.php';
    api_revoke_all($mysqli, $userId);
    auth_record_login_attempt($mysqli, $userId, $identifier, true, 'password_reset_submit_ok');
    unset($_SESSION['auth_forgot']);
    $_SESSION['auth_reset_done'] = time();

    return ['ok' => true, 'screen' => ['reset_done', []], 'url' => authf_url('reset_password')];
}

// ── Imposta password (account Google) ───────────────────────────────────────

function authf_action_setpw(mysqli $mysqli): array
{
    $userId = (int)($_SESSION['user_id'] ?? 0);
    $password = (string)($_POST['password'] ?? '');
    $identifier = 'user:' . $userId;

    if (auth_rate_limited($mysqli, $identifier, 'password_set_failed', 5, 30)) {
        return authf_fail('rate', [], authf_rate_notice(auth_rate_retry_after($mysqli, $identifier, 'password_set_failed', 5, 30)));
    }
    $fields = authf_password_errors($password, (string)($_POST['repeatPassword'] ?? ''), 'password', 'repeatPassword');
    if ($fields) {
        return authf_fail('fields', $fields);
    }

    // Solo se una password non c'e' ancora: per cambiarla ci sono le Impostazioni.
    $hash = auth_password_hash_secure($password);
    $stmt = $mysqli->prepare("UPDATE utenti SET password = ? WHERE id = ? AND (password IS NULL OR password = '') LIMIT 1");
    $updated = false;
    if ($stmt) {
        $stmt->bind_param('si', $hash, $userId);
        $updated = $stmt->execute() && $stmt->affected_rows === 1;
        $stmt->close();
    }
    if (!$updated) {
        return authf_fail('error', [], authf_notice('error', 'error'));
    }

    auth_record_login_attempt($mysqli, $userId, $identifier, true, 'password_set_ok');
    auth_revoke_other_device_sessions($mysqli, $userId);
    unset($_SESSION['needs_password']);
    $_SESSION['auth_setpw_done'] = time();

    return ['ok' => true, 'screen' => ['setpw_done', []], 'url' => authf_url('imposta_password')];
}
