<?php
declare(strict_types=1);

/**
 * Account nuovi e verifica dell'email: le regole, senza pagine. Le pagine
 * stanno in includes/auth/page.php.
 *
 * Il link di verifica vale AUTH_VERIFY_TTL dalla sua ultima email. Reinviarla
 * non cambia il link finche' e' valido: chi apre l'email vecchia entra lo
 * stesso. Il token resta nella riga anche dopo la verifica, per rispondere
 * «gia' verificata» a chi riapre il link (alcuni antivirus lo aprono prima).
 *
 * Senza la migration 2026_12_02_verifica_email.sql il link non scade, come
 * prima, e l'attesa tra due email la ricorda solo la sessione.
 */

/** Quanto vale il link di verifica. */
const AUTH_VERIFY_TTL = 86400; // 24 ore

/** Quanto si aspetta tra un'email e l'altra. */
const AUTH_MAIL_COOLDOWN = 60;

/** Per quanto un browser ricorda l'account che deve ancora verificare. */
const AUTH_PENDING_TTL = 86400;

function auth_verify_dates_supported(mysqli $mysqli): bool
{
    return auth_column_exists($mysqli, 'utenti', 'email_token_expires_at')
        && auth_column_exists($mysqli, 'utenti', 'email_last_sent_at');
}

/**
 * Un nome per l'account: 'free', 'taken', 'reserved', 'invalid' o 'yours'.
 * Guarda anche gli alias: username e alias stanno nello stesso posto
 * (bio.cripsum.com/<nome>).
 */
function auth_username_state(mysqli $mysqli, string $name, int $viewerId = 0): string
{
    $name = trim($name);
    if (!auth_is_valid_username($name)) {
        return 'invalid';
    }
    if (cripsum_is_reserved_name($name)) {
        return 'reserved';
    }

    $alias = auth_column_exists($mysqli, 'utenti', 'custom_alias');
    $stmt = $mysqli->prepare('SELECT id FROM utenti WHERE LOWER(username) = LOWER(?)' . ($alias ? ' OR LOWER(custom_alias) = LOWER(?)' : '') . ' LIMIT 1');
    if (!$stmt) {
        return 'invalid';
    }
    if ($alias) {
        $stmt->bind_param('ss', $name, $name);
    } else {
        $stmt->bind_param('s', $name);
    }
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return 'free';
    }

    return $viewerId > 0 && (int)$row['id'] === $viewerId ? 'yours' : 'taken';
}

function auth_email_taken(mysqli $mysqli, string $email, int $exceptUserId = 0): bool
{
    $stmt = $mysqli->prepare('SELECT id FROM utenti WHERE email = ? AND id <> ? LIMIT 1');
    if (!$stmt) {
        return true;
    }
    $stmt->bind_param('si', $email, $exceptUserId);
    $stmt->execute();
    $taken = (bool)$stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $taken;
}

/**
 * Crea un account con la password e manda l'email di verifica.
 *
 * @return array{ok:bool, code?:string, user?:array, sent?:bool} code: username_taken, email_taken, error
 */
function auth_register_account(mysqli $mysqli, string $username, string $email, string $password, string $lang): array
{
    $state = auth_username_state($mysqli, $username);
    if ($state !== 'free') {
        return ['ok' => false, 'code' => 'username_' . $state];
    }
    if (auth_email_taken($mysqli, $email)) {
        return ['ok' => false, 'code' => 'email_taken'];
    }

    $hash = auth_password_hash_secure($password);
    $token = bin2hex(random_bytes(32));

    try {
        $stmt = $mysqli->prepare("INSERT INTO utenti (username, email, password, data_creazione, ruolo, email_verificata, email_token) VALUES (?, ?, ?, NOW(), 'utente', 0, ?)");
        if (!$stmt) {
            return ['ok' => false, 'code' => 'error'];
        }
        $stmt->bind_param('ssss', $username, $email, $hash, $token);
        $ok = $stmt->execute();
        $errno = $stmt->errno;
        $userId = (int)$stmt->insert_id;
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        $ok = false;
        $errno = (int)$e->getCode();
        $userId = 0;
    }

    if (!$ok) {
        // Due invii nello stesso istante: il secondo trova la chiave doppia.
        if ($errno === 1062) {
            return ['ok' => false, 'code' => auth_email_taken($mysqli, $email) ? 'email_taken' : 'username_taken'];
        }
        error_log('[auth_register_account] errore ' . $errno);
        return ['ok' => false, 'code' => 'error'];
    }

    if (function_exists('notifyDiscordSiteLogs')) {
        notifyDiscordSiteLogs('register', 'Nuova Registrazione Utente', "Un nuovo utente **{$username}** si è registrato sul sito!", [['name' => 'Email', 'value' => $email, 'inline' => true]], $userId);
    }

    $user = ['id' => $userId, 'username' => $username, 'email' => $email];

    // Se l'email non parte l'account c'e' lo stesso: la pagina dopo permette di riprovare.
    return ['ok' => true, 'user' => $user, 'sent' => auth_verify_send($mysqli, $user, $lang)];
}

// ── Email di verifica ───────────────────────────────────────────────────────

/** Manda (o rimanda) il link di verifica. $changed: e' l'indirizzo nuovo di un account gia' attivo. */
function auth_verify_send(mysqli $mysqli, array $user, string $lang, bool $changed = false): bool
{
    $userId = (int)$user['id'];
    $dates = auth_verify_dates_supported($mysqli);

    $stmt = $mysqli->prepare('SELECT email_token, ' . ($dates ? '(email_token_expires_at IS NULL OR email_token_expires_at > NOW())' : '1') . ' AS valid FROM utenti WHERE id = ? AND email_verificata = 0 LIMIT 1');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return false;
    }

    $token = (string)($row['email_token'] ?? '');
    if ((int)$row['valid'] !== 1 || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
        $token = bin2hex(random_bytes(32));
    }

    $ttl = AUTH_VERIFY_TTL;
    $stmt = $mysqli->prepare('UPDATE utenti SET email_token = ?' . ($dates ? ', email_token_expires_at = DATE_ADD(NOW(), INTERVAL ? SECOND), email_last_sent_at = NOW()' : '') . ' WHERE id = ? AND email_verificata = 0 LIMIT 1');
    if (!$stmt) {
        return false;
    }
    if ($dates) {
        $stmt->bind_param('sii', $token, $ttl, $userId);
    } else {
        $stmt->bind_param('si', $token, $userId);
    }
    $stmt->execute();
    $stmt->close();

    $send = $changed ? 'sendVerificationEmailChanged' : 'sendVerificationEmail';
    $sent = (bool)$send((string)$user['email'], (string)$user['username'], $token, $lang);

    if ($sent) {
        $_SESSION['auth_mail_sent'][$userId] = time();
    } elseif ($dates) {
        // Non e' partita: si puo' riprovare subito.
        $stmt = $mysqli->prepare('UPDATE utenti SET email_last_sent_at = NULL WHERE id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $stmt->close();
        }
    }

    return $sent;
}

/** Secondi da aspettare prima di un'altra email a questo account. */
function auth_verify_wait(mysqli $mysqli, int $userId): int
{
    $wait = AUTH_MAIL_COOLDOWN - (time() - (int)($_SESSION['auth_mail_sent'][$userId] ?? 0));

    if (auth_verify_dates_supported($mysqli)) {
        $stmt = $mysqli->prepare('SELECT TIMESTAMPDIFF(SECOND, email_last_sent_at, NOW()) AS since FROM utenti WHERE id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $since = $stmt->get_result()->fetch_assoc()['since'] ?? null;
            $stmt->close();
            $wait = max($wait, $since === null ? 0 : AUTH_MAIL_COOLDOWN - (int)$since);
        }
    }

    return max(0, min(AUTH_MAIL_COOLDOWN, $wait));
}

/**
 * Rimanda l'email di verifica a un account, coi suoi limiti.
 *
 * @return array{ok:bool, code:string, wait:int} code: sent, wait, rate, verified, failed
 */
function auth_verify_resend(mysqli $mysqli, array $user, string $lang): array
{
    $userId = (int)$user['id'];
    if ((int)($user['email_verificata'] ?? 0) === 1) {
        return ['ok' => false, 'code' => 'verified', 'wait' => 0];
    }

    $wait = auth_verify_wait($mysqli, $userId);
    if ($wait > 0) {
        return ['ok' => false, 'code' => 'wait', 'wait' => $wait];
    }

    $identifier = 'user:' . $userId;
    if (auth_rate_limited($mysqli, $identifier, 'verify_resend', 5, 60)) {
        return ['ok' => false, 'code' => 'rate', 'wait' => auth_rate_retry_after($mysqli, $identifier, 'verify_resend', 5, 60)];
    }
    auth_record_rate_failure($mysqli, $userId, $identifier, 'verify_resend');

    return auth_verify_send($mysqli, $user, $lang)
        ? ['ok' => true, 'code' => 'sent', 'wait' => AUTH_MAIL_COOLDOWN]
        : ['ok' => false, 'code' => 'failed', 'wait' => 0];
}

/**
 * Usa un link di verifica.
 *
 * @return array{state:string, user:?array} state: verified, already, expired, invalid
 */
function auth_verify_consume(mysqli $mysqli, string $token): array
{
    if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
        return ['state' => 'invalid', 'user' => null];
    }

    $expired = auth_verify_dates_supported($mysqli)
        ? '(email_token_expires_at IS NOT NULL AND email_token_expires_at <= NOW())'
        : '0';
    $stmt = $mysqli->prepare("SELECT id, username, email, email_verificata, {$expired} AS expired FROM utenti WHERE email_token = ? LIMIT 1");
    if (!$stmt) {
        return ['state' => 'invalid', 'user' => null];
    }
    $stmt->bind_param('s', $token);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user) {
        return ['state' => 'invalid', 'user' => null];
    }
    if ((int)$user['email_verificata'] === 1) {
        return ['state' => 'already', 'user' => $user];
    }
    if ((int)$user['expired'] === 1) {
        return ['state' => 'expired', 'user' => $user];
    }

    $userId = (int)$user['id'];
    $stmt = $mysqli->prepare('UPDATE utenti SET email_verificata = 1 WHERE id = ? AND email_token = ? AND email_verificata = 0 LIMIT 1');
    if (!$stmt) {
        return ['state' => 'invalid', 'user' => null];
    }
    $stmt->bind_param('is', $userId, $token);
    $stmt->execute();
    $first = $stmt->affected_rows === 1;
    $stmt->close();

    return ['state' => $first ? 'verified' : 'already', 'user' => $user];
}

// ── L'account che questo browser deve ancora verificare ─────────────────────

/**
 * Ricorda che da questo browser si e' creato l'account, o si e' scritta la sua
 * password giusta, ma l'email e' da verificare. Basta a reinviare il link e,
 * quando l'email e' verificata, a entrare senza riscrivere tutto.
 */
function auth_pending_set(int $userId, bool $signup): void
{
    $_SESSION['auth_pending_verify'] = ['user_id' => $userId, 'signup' => $signup, 'at' => time()];
}

function auth_pending_clear(): void
{
    unset($_SESSION['auth_pending_verify']);
}

/** L'account da verificare di questo browser, o null. */
function auth_pending_user(mysqli $mysqli): ?array
{
    $pending = $_SESSION['auth_pending_verify'] ?? null;
    if (!is_array($pending) || time() - (int)($pending['at'] ?? 0) > AUTH_PENDING_TTL) {
        auth_pending_clear();
        return null;
    }

    $user = auth_get_user_by_id($mysqli, (int)($pending['user_id'] ?? 0));
    if (!$user) {
        auth_pending_clear();
        return null;
    }

    return $user + ['signup' => !empty($pending['signup'])];
}

/**
 * Fa entrare l'account appena verificato, solo nel browser che lo ha in
 * attesa. Con la 2FA accesa, o un account sospeso, si passa dal login.
 */
function auth_pending_login(mysqli $mysqli, int $userId): bool
{
    $user = auth_pending_user($mysqli);
    if (!$user || (int)$user['id'] !== $userId || (int)$user['email_verificata'] !== 1) {
        return false;
    }
    if ((int)$user['twofa_enabled'] === 1 || auth_account_state($mysqli, $userId) !== 'ok') {
        return false;
    }

    auth_pending_clear();
    auth_complete_login($user, $mysqli);
    auth_record_login_attempt($mysqli, $userId, (string)$user['email'], true, 'email_verified_login');

    return true;
}
