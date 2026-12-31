<?php
if (!defined('CRIPSUM_SECURITY_HELPERS')) {
    define('CRIPSUM_SECURITY_HELPERS', true);
}

function auth_h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function auth_client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return substr($ip, 0, 45);
}

function auth_table_exists(mysqli $mysqli, string $table): bool
{
    static $cache = [];

    if (isset($cache[$table])) {
        return $cache[$table];
    }

    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        return $cache[$table] = false;
    }

    try {
        $stmt = $mysqli->prepare("
            SELECT 1
            FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE()
              AND BINARY TABLE_NAME = ?
            LIMIT 1
        ");
        if (!$stmt) return $cache[$table] = false;

        $stmt->bind_param('s', $table);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        return $cache[$table] = $exists;
    } catch (Throwable $e) {
        return $cache[$table] = false;
    }
}

function auth_column_exists(mysqli $mysqli, string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;

    if (isset($cache[$key])) {
        return $cache[$key];
    }

    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table) || !preg_match('/^[a-zA-Z0-9_]+$/', $column)) {
        return $cache[$key] = false;
    }

    try {
        $stmt = $mysqli->prepare("
            SELECT 1
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
              AND BINARY COLUMN_NAME = ?
            LIMIT 1
        ");
        if (!$stmt) return $cache[$key] = false;

        $stmt->bind_param('ss', $table, $column);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        return $cache[$key] = $exists;
    } catch (Throwable $e) {
        return $cache[$key] = false;
    }
}

/**
 * SQL delle "casse aperte" di una riga di utenti_personaggi: le copie che
 * possiedi piu' quelle usate per potenziamenti e frammenti. Prima era la sola
 * quantita', e ogni potenziamento faceva scendere la classifica. Senza la
 * colonna (migration non applicata) resta la quantita'.
 *
 * $alias e' l'alias della tabella nella query ('up'), vuoto se non c'e'.
 */
function cripsum_boxes_sql(mysqli $mysqli, string $alias = ''): string
{
    $prefix = $alias !== '' ? '`' . preg_replace('/[^a-z0-9_]/i', '', $alias) . '`.' : '';

    return auth_column_exists($mysqli, 'utenti_personaggi', 'copie_usate')
        ? "({$prefix}`quantità` + {$prefix}`copie_usate`)"
        : "{$prefix}`quantità`";
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . auth_h(csrf_token()) . '">';
}

function csrf_validate(?string $token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function auth_is_valid_username(string $username): bool
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) return false;
    if (preg_match('/^_/', $username)) return false;
    if (preg_match('/_$/', $username)) return false;
    if (strlen($username) < 3 || strlen($username) > 20) return false;
    if (preg_match('/\s/', $username)) return false;

    return true;
}

/**
 * Parole che non possono diventare un alias o uno username nuovo: sono
 * indirizzi del sito (cripsum.com/<parola>) o di bio.cripsum.com, dove alias e
 * username stanno nello stesso posto (bio.cripsum.com/<nome>).
 *
 * Prima l'elenco era scritto due volte, in api/check_alias.php e in
 * api/update_profile.php, e valeva solo per gli alias. Chi ha gia' un nome che
 * e' finito qui lo tiene: alias e username si ricontrollano solo quando
 * cambiano.
 */
function cripsum_reserved_names(): array
{
    return [
        // Cartelle e file del sito
        'api', 'assets', 'audio', 'auth', 'config', 'css', 'data', 'db', 'en', 'fonts', 'img', 'includes', 'it', 'js',
        'mc', 'migrations', 'scripts', 'secure', 'uploads', 'user', 'vid', 'presence-bot',
        'deliverit', 'deliverit-src', 'ohpygames',
        'index', '404', 'aura', 'discord', 'logout', 'maintenance', 'manifest', 'robots',
        'sitemap', 'favicon', 'sw', 'status', 'uwu', 'www', 'oauth', 'developers',
        // Pagine del sito
        'u', 'admin', 'profile', 'profilo', 'bio', 'gaming', 'game', 'negozio', 'shop', 'privacy', 'tos', 'terms',
        'about', 'chisiamo', 'merch', 'checkout', 'lootbox', 'shitpost', 'missions', 'register', 'registrati',
        'login', 'accedi', 'settings', 'impostazioni', 'dashboard', 'help', 'support', 'search', 'ohpy', 'esports',
        'cripsumpedia', 'rewind', 'bot', 'edits',
        // Pagine di bio.cripsum.com
        'esplora', 'explore', 'editor', 'esci', 'callback', 'vetrina', 'cerca', 'home', 'prendi',
    ];
}

function cripsum_is_reserved_name(string $name): bool
{
    return in_array(strtolower(trim($name)), cripsum_reserved_names(), true);
}

function auth_password_policy_error(string $password, string $username = '', string $email = ''): ?string
{
    $length = mb_strlen($password, 'UTF-8');
    if ($length < 8) return 'min_length';
    if ($length > 128) return 'max_length';

    return null;
}

function auth_password_policy_message(?string $error, string $lang = 'it'): string
{
    $messages = [
        'it' => [
            'min_length' => 'Usa almeno 8 caratteri.',
            'max_length' => 'La password non può superare 128 caratteri.',
        ],
        'en' => [
            'min_length' => 'Use at least 8 characters.',
            'max_length' => 'The password cannot exceed 128 characters.',
        ],
    ];
    $language = $lang === 'en' ? 'en' : 'it';
    return $messages[$language][$error ?? ''] ?? ($language === 'en'
        ? 'Choose a stronger password.'
        : 'Scegli una password più sicura.');
}

function auth_password_hash_secure(string $password): string
{
    if (defined('PASSWORD_ARGON2ID')) {
        return password_hash($password, PASSWORD_ARGON2ID);
    }

    // bcrypt considers only the first 72 bytes. Pre-hashing avoids silently
    // truncating long UTF-8 passwords on hosts where Argon2id is unavailable.
    $preHash = base64_encode(hash('sha384', $password, true));
    return '$cripsum-sha384$' . password_hash($preHash, PASSWORD_DEFAULT);
}

function auth_password_verify_secure(string $password, string $hash): bool
{
    $prefix = '$cripsum-sha384$';
    if (str_starts_with($hash, $prefix)) {
        $preHash = base64_encode(hash('sha384', $password, true));
        return password_verify($preHash, substr($hash, strlen($prefix)));
    }

    return password_verify($password, $hash);
}

function auth_password_needs_rehash_secure(string $hash): bool
{
    if (defined('PASSWORD_ARGON2ID')) {
        return password_needs_rehash($hash, PASSWORD_ARGON2ID);
    }

    $prefix = '$cripsum-sha384$';
    if (!str_starts_with($hash, $prefix)) {
        return true;
    }

    return password_needs_rehash(substr($hash, strlen($prefix)), PASSWORD_DEFAULT);
}

function auth_password_policy_hint(string $lang = 'it'): string
{
    return $lang === 'en'
        ? 'Minimum 8 characters. The strength indicator is advisory and does not block your choice.'
        : 'Minimo 8 caratteri. L’indicatore di sicurezza è solo informativo e non blocca la tua scelta.';
}

function auth_normalize_backup_code(string $code): string
{
    // Prima le maiuscole: al contrario i codici scritti in minuscolo sparivano.
    return (string)preg_replace('/[^A-Z0-9]/', '', strtoupper($code));
}

function auth_generate_backup_code(): string
{
    $raw = strtoupper(bin2hex(random_bytes(6)));
    return substr($raw, 0, 4) . '-' . substr($raw, 4, 4) . '-' . substr($raw, 8, 4);
}

function auth_generate_backup_codes(int $count = 8): array
{
    $codes = [];
    while (count($codes) < $count) {
        $code = auth_generate_backup_code();
        $codes[$code] = true;
    }
    return array_keys($codes);
}

function auth_store_backup_codes(mysqli $mysqli, int $userId, array $codes): bool
{
    if (!auth_table_exists($mysqli, 'utenti_2fa_backup_codes')) {
        return false;
    }

    $mysqli->begin_transaction();

    try {
        $delete = $mysqli->prepare("DELETE FROM utenti_2fa_backup_codes WHERE user_id = ?");
        if (!$delete) throw new RuntimeException('backup_delete_prepare_failed');
        $delete->bind_param('i', $userId);
        $delete->execute();
        $delete->close();

        $insert = $mysqli->prepare("INSERT INTO utenti_2fa_backup_codes (user_id, code_hash, created_at) VALUES (?, ?, NOW())");
        if (!$insert) throw new RuntimeException('backup_insert_prepare_failed');

        foreach ($codes as $code) {
            $normalized = auth_normalize_backup_code($code);
            $hash = password_hash($normalized, PASSWORD_DEFAULT);
            $insert->bind_param('is', $userId, $hash);
            $insert->execute();
        }

        $insert->close();
        $mysqli->commit();
        return true;
    } catch (Throwable $e) {
        $mysqli->rollback();
        return false;
    }
}

function auth_verify_backup_code(mysqli $mysqli, int $userId, string $code, bool $markUsed = true): bool
{
    if (!auth_table_exists($mysqli, 'utenti_2fa_backup_codes')) {
        return false;
    }

    $normalized = auth_normalize_backup_code($code);
    if (strlen($normalized) < 8) {
        return false;
    }

    $stmt = $mysqli->prepare("
        SELECT id, code_hash
        FROM utenti_2fa_backup_codes
        WHERE user_id = ?
          AND used_at IS NULL
        ORDER BY id ASC
    ");
    if (!$stmt) return false;

    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $matchedId = null;

    while ($row = $result->fetch_assoc()) {
        if (password_verify($normalized, $row['code_hash'])) {
            $matchedId = (int)$row['id'];
            break;
        }
    }

    $stmt->close();

    if (!$matchedId) {
        return false;
    }

    if ($markUsed) {
        $update = $mysqli->prepare("UPDATE utenti_2fa_backup_codes SET used_at = NOW() WHERE id = ? AND user_id = ?");
        if ($update) {
            $update->bind_param('ii', $matchedId, $userId);
            $update->execute();
            $update->close();
        }
    }

    return true;
}

function auth_record_login_attempt(mysqli $mysqli, ?int $userId, string $identifier, bool $success, string $reason = ''): void
{
    if (!auth_table_exists($mysqli, 'login_attempts')) {
        return;
    }

    $ip = auth_client_ip();
    $identifier = mb_substr($identifier, 0, 190);
    $reason = mb_substr($reason, 0, 80);
    $successInt = $success ? 1 : 0;

    $stmt = $mysqli->prepare("
        INSERT INTO login_attempts (user_id, ip_address, email_or_username, success, reason, created_at)
        VALUES (?, ?, ?, ?, ?, NOW())
    ");

    if (!$stmt) {
        return;
    }

    $stmt->bind_param('issis', $userId, $ip, $identifier, $successInt, $reason);
    $stmt->execute();
    $stmt->close();
}

function auth_rate_limited(mysqli $mysqli, string $identifier, string $reason, int $max = 8, int $minutes = 15): bool
{
    $ip = auth_client_ip();
    $identifier = mb_substr($identifier, 0, 190);

    if (!auth_table_exists($mysqli, 'login_attempts')) {
        $key = 'rate_' . sha1($ip . '|' . $identifier . '|' . $reason);
        $now = time();

        $_SESSION[$key] = array_values(array_filter($_SESSION[$key] ?? [], fn($t) => ($now - (int)$t) < ($minutes * 60)));

        return count($_SESSION[$key]) >= $max;
    }

    $stmt = $mysqli->prepare("
        SELECT COUNT(*) AS total
        FROM login_attempts
        WHERE success = 0
          AND reason = ?
          AND created_at >= DATE_SUB(NOW(), INTERVAL ? MINUTE)
          AND (ip_address = ? OR email_or_username = ?)
    ");

    if (!$stmt) {
        return false;
    }

    $stmt->bind_param('siss', $reason, $minutes, $ip, $identifier);
    $stmt->execute();
    $total = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
    $stmt->close();

    return $total >= $max;
}

/** Tra quanti secondi si libera un posto, quando auth_rate_limited() dice basta. */
function auth_rate_retry_after(mysqli $mysqli, string $identifier, string $reason, int $max, int $minutes): int
{
    $window = $minutes * 60;
    if (!auth_table_exists($mysqli, 'login_attempts')) {
        return $window;
    }

    $ip = auth_client_ip();
    $identifier = mb_substr($identifier, 0, 190);
    $offset = max(0, $max - 1);
    $stmt = $mysqli->prepare("
        SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age
        FROM login_attempts
        WHERE success = 0
          AND reason = ?
          AND created_at >= DATE_SUB(NOW(), INTERVAL ? MINUTE)
          AND (ip_address = ? OR email_or_username = ?)
        ORDER BY created_at DESC
        LIMIT 1 OFFSET ?
    ");
    if (!$stmt) {
        return $window;
    }
    $stmt->bind_param('sissi', $reason, $minutes, $ip, $identifier, $offset);
    $stmt->execute();
    $age = $stmt->get_result()->fetch_assoc()['age'] ?? 0;
    $stmt->close();

    return max(1, $window - (int)$age);
}

function auth_session_rate_fail(string $identifier, string $reason): void
{
    $key = 'rate_' . sha1(auth_client_ip() . '|' . $identifier . '|' . $reason);
    $_SESSION[$key][] = time();
}

function auth_record_rate_failure(mysqli $mysqli, ?int $userId, string $identifier, string $reason): void
{
    auth_record_login_attempt($mysqli, $userId, $identifier, false, $reason);
    auth_session_rate_fail($identifier, $reason);
}

function auth_select_user_columns(mysqli $mysqli): string
{
    $columns = [
        'id',
        'username',
        'email',
        'password',
        'profile_pic',
        'ruolo',
        'email_verificata',
        'isBannato',
    ];

    $columns[] = auth_column_exists($mysqli, 'utenti', 'nsfw') ? 'nsfw' : '0 AS nsfw';
    $columns[] = auth_column_exists($mysqli, 'utenti', 'richpresence') ? 'richpresence' : '0 AS richpresence';
    $columns[] = auth_column_exists($mysqli, 'utenti', 'twofa_enabled') ? 'twofa_enabled' : '0 AS twofa_enabled';
    $columns[] = auth_column_exists($mysqli, 'utenti', 'twofa_secret') ? 'twofa_secret' : 'NULL AS twofa_secret';
    $columns[] = auth_column_exists($mysqli, 'utenti', 'twofa_enabled_at') ? 'twofa_enabled_at' : 'NULL AS twofa_enabled_at';
    $columns[] = auth_column_exists($mysqli, 'utenti', 'is_premium') ? 'is_premium' : '0 AS is_premium';
    $columns[] = auth_column_exists($mysqli, 'utenti', 'banned_until') ? 'banned_until' : 'NULL AS banned_until';
    $columns[] = auth_column_exists($mysqli, 'utenti', 'discord_id') ? 'discord_id' : 'NULL AS discord_id';
    $columns[] = auth_column_exists($mysqli, 'utenti', 'discord_username') ? 'discord_username' : 'NULL AS discord_username';
    $columns[] = auth_column_exists($mysqli, 'utenti', 'discord_global_name') ? 'discord_global_name' : 'NULL AS discord_global_name';
    $columns[] = auth_column_exists($mysqli, 'utenti', 'discord_avatar') ? 'discord_avatar' : 'NULL AS discord_avatar';
    $columns[] = auth_column_exists($mysqli, 'utenti', 'discord_use_avatar') ? 'discord_use_avatar' : '0 AS discord_use_avatar';
    $columns[] = auth_column_exists($mysqli, 'utenti', 'discord_use_display_name') ? 'discord_use_display_name' : '0 AS discord_use_display_name';
    $columns[] = auth_column_exists($mysqli, 'utenti', 'discord_connected_at') ? 'discord_connected_at' : 'NULL AS discord_connected_at';

    return implode(', ', $columns);
}

function auth_get_user_by_identifier(mysqli $mysqli, string $identifier): ?array
{
    $identifier = trim($identifier);
    $columns = auth_select_user_columns($mysqli);
    $isEmail = filter_var($identifier, FILTER_VALIDATE_EMAIL);

    $sql = $isEmail
        ? "SELECT {$columns} FROM utenti WHERE email = ? LIMIT 1"
        : "SELECT {$columns} FROM utenti WHERE username = ? LIMIT 1";

    $stmt = $mysqli->prepare($sql);
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('s', $identifier);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();

    return $user;
}

function auth_get_user_by_id(mysqli $mysqli, int $userId): ?array
{
    $columns = auth_select_user_columns($mysqli);
    $stmt = $mysqli->prepare("SELECT {$columns} FROM utenti WHERE id = ? LIMIT 1");

    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();

    return $user;
}

function auth_complete_login(array $user, $mysqli = null)
{
    if ($mysqli === null) {
        global $mysqli;
    }

    if (isset($mysqli) && auth_table_exists($mysqli, 'login_attempts')) {
        $currentIp = auth_client_ip();
        $userId = (int)$user['id'];

        $stmt = $mysqli->prepare("
            SELECT ip_address 
            FROM login_attempts 
            WHERE user_id = ? AND success = 1 AND reason IN ('login_ok', '2fa_ok', '2fa_backup_ok', 'google_login_ok', 'google_register_ok')
            ORDER BY created_at DESC 
            LIMIT 1
        ");
        if ($stmt) {
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $res = $stmt->get_result();
            $lastLogin = $res->fetch_assoc();
            $stmt->close();

            if ($lastLogin && $lastLogin['ip_address'] !== $currentIp) {
                $currentTime = date('d/m/Y H:i:s');
                $deviceInfo = function_exists('auth_device_request_info') ? auth_device_request_info() : null;
                $deviceLabel = !empty($deviceInfo['device_name'])
                    ? (string)$deviceInfo['device_name']
                    : ($_SERVER['HTTP_USER_AGENT'] ?? 'Dispositivo sconosciuto');

                $locData = function_exists('auth_device_location_for_ip')
                    ? auth_device_location_for_ip($mysqli, (string)$currentIp)
                    : null;
                $locationIt = function_exists('auth_device_format_location')
                    ? auth_device_format_location($locData, 'it')
                    : 'Non disponibile';
                $locationEn = function_exists('auth_device_format_location')
                    ? auth_device_format_location($locData, 'en')
                    : 'Unavailable';

                $titleIt = "Sicurezza: Nuovo accesso rilevato";
                $titleEn = "Security: New login detected";

                $contentIt = "Abbiamo rilevato un nuovo accesso al tuo account Cripsum™ da un dispositivo o indirizzo IP differente rispetto all'ultimo accesso.\n\n" .
                             "**Dettagli dell'accesso:**\n" .
                             "- **Data e ora:** " . $currentTime . "\n" .
                             "- **Indirizzo IP:** " . $currentIp . "\n" .
                             "- **Posizione approssimativa:** " . $locationIt . "\n" .
                             "- **Dispositivo:** " . $deviceLabel . "\n\n" .
                             "Se sei stato tu, puoi ignorare questo messaggio. Se non riconosci questa attività, ti consigliamo di cambiare immediatamente la tua password nella sezione impostazioni.";

                $contentEn = "We detected a new login to your Cripsum™ account from a device or IP address different from your last session.\n\n" .
                             "**Login Details:**\n" .
                             "- **Date and Time:** " . $currentTime . "\n" .
                             "- **IP Address:** " . $currentIp . "\n" .
                             "- **Approximate location:** " . $locationEn . "\n" .
                             "- **Device:** " . $deviceLabel . "\n\n" .
                             "If this was you, you can ignore this message. If you do not recognize this activity, we recommend changing your password immediately in your settings.";

                if (function_exists('sendSecurityInboxMessage')) {
                    sendSecurityInboxMessage($mysqli, $userId, $titleIt, $titleEn, $contentIt, $contentEn);
                }
            }
        }
    }

    // «Resta connesso», scelto nel login: passa anche attraverso Google e la 2FA.
    $remember = auth_take_remember_choice();

    auth_establish_session($user);

    if (isset($mysqli) && $mysqli instanceof mysqli && function_exists('auth_register_device_session')) {
        auth_register_device_session($mysqli, (int)$user['id'], $remember);
        auth_apply_remember_choice($mysqli, $remember);
    }

    // Signing in cancels a pending account deletion: this is the single choke
    // point every login path goes through, so the account is restored whether
    // the user came back through password, 2FA or Google.
    if (isset($mysqli) && $mysqli instanceof mysqli) {
        require_once __DIR__ . '/account_data_helpers.php';
        if (account_cancel_deletion($mysqli, (int)$user['id'])) {
            $_SESSION['account_deletion_cancelled'] = true;
        }
    }

    // The hint that lets bio.cripsum.com sign this browser in by itself
    // (includes/bio_sso.php). It carries no secret.
    cripsum_sso_hint_cookie(true);
}

/**
 * Opens $user's session in this browser: a new session id and the fields the
 * site reads. Used by a real login (auth_complete_login above), by
 * bio/callback.php and by the «Resta connesso» cookie
 * (includes/persistent_login.php). The last two are not new logins: no
 * new-login message, no new device row, no hint cookie.
 */
function auth_establish_session(array $user): void
{
    session_regenerate_id(true);

    $sessionNow = time();
    $_SESSION['session_created_at'] = $sessionNow;
    $_SESSION['session_last_activity'] = $sessionNow;
    $_SESSION['session_last_rotation'] = $sessionNow;

    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['profile_pic'] = $user['profile_pic'] ?? '../img/abdul.jpg';
    $_SESSION['ruolo'] = $user['ruolo'] ?? 'utente';
    $_SESSION['nsfw'] = (int)($user['nsfw'] ?? 0);
    $_SESSION['richpresence'] = (int)($user['richpresence'] ?? 0);
    $_SESSION['is_premium'] = (int)($user['is_premium'] ?? 0);

    if (empty($user['password'])) {
        $_SESSION['needs_password'] = true;
    }
}

/**
 * Crea l'account di chi si registra con Google.
 *
 * Si chiama solo da conferma-registrazione, dopo la spunta su eta' minima e
 * Termini: google_callback non crea piu' account da solo. Lo username lo
 * sceglie li' chi si registra ed e' gia' controllato.
 *
 * Restituisce la riga da passare ad auth_complete_login, oppure null.
 */
function auth_google_create_account(mysqli $mysqli, string $email, string $googleId, string $username): ?array
{
    try {
        $insert = $mysqli->prepare("INSERT INTO utenti (username, email, google_id, data_creazione, email_verificata, ruolo) VALUES (?, ?, ?, NOW(), 1, 'utente')");
        if (!$insert) {
            return null;
        }
        $insert->bind_param("sss", $username, $email, $googleId);
        $ok = $insert->execute();
        $newUserId = (int)$insert->insert_id;
        $insert->close();
    } catch (mysqli_sql_exception $e) {
        error_log('[auth_google_create_account] ' . $e->getMessage());
        return null;
    }
    if (!$ok) {
        return null;
    }

    return [
        'id' => $newUserId,
        'username' => $username,
        'email' => $email,
        'profile_pic' => '../img/abdul.jpg',
        'ruolo' => 'utente',
        'nsfw' => 0,
        'richpresence' => 0,
        'password' => ''
    ];
}

/** Uno username libero da proporre a chi si registra con Google, dal suo nome. */
function auth_google_suggest_username(mysqli $mysqli, string $name): string
{
    $base = strtolower((string)preg_replace('/[^a-zA-Z0-9_]/', '', $name));
    $base = trim(substr($base, 0, 16), '_');
    if (strlen($base) < 3) {
        $base = 'utente';
    }

    $username = $base;
    for ($i = 1; $i <= 200; $i++) {
        if (auth_username_state($mysqli, $username) === 'free') {
            return $username;
        }
        $username = $base . $i;
    }

    return '';
}

/**
 * Il primo passo del login. Se non va, 'code' dice perche' (empty, rate,
 * google_only, credentials, unverified, banned): le pagine scelgono loro le
 * parole, 'message' resta per chi le usa ancora.
 */
function auth_start_password_login(mysqli $mysqli, string $identifier, string $password): array
{
    $identifier = trim($identifier);

    if ($identifier === '' || $password === '') {
        return ['ok' => false, 'code' => 'empty', 'message' => 'Inserisci email/username e password.'];
    }

    if (auth_rate_limited($mysqli, $identifier, 'login_failed', 5, 15)) {
        return [
            'ok' => false,
            'code' => 'rate',
            'retry_after' => auth_rate_retry_after($mysqli, $identifier, 'login_failed', 5, 15),
            'message' => 'Troppi tentativi. Riprova tra qualche minuto.',
        ];
    }

    $user = auth_get_user_by_identifier($mysqli, $identifier);

    if ($user && empty($user['password'])) {
        auth_record_login_attempt($mysqli, $user['id'] ?? null, $identifier, false, 'login_failed_google_only');
        auth_session_rate_fail($identifier, 'login_failed');

        return [
            'ok' => false,
            'code' => 'google_only',
            'message' => 'Questo account è stato creato tramite Google e non ha una password. Utilizza "Accedi con Google" per continuare.'
        ];
    }

    if (!$user || !auth_password_verify_secure($password, (string)$user['password'])) {
        auth_record_login_attempt($mysqli, $user['id'] ?? null, $identifier, false, 'login_failed');
        auth_session_rate_fail($identifier, 'login_failed');
        return ['ok' => false, 'code' => 'credentials', 'message' => 'Credenziali non valide.'];
    }

    if (auth_password_needs_rehash_secure((string)$user['password'])) {
        $newHash = auth_password_hash_secure($password);
        $rehash = $mysqli->prepare('UPDATE utenti SET password = ? WHERE id = ? LIMIT 1');
        if ($rehash) {
            $rehashUserId = (int)$user['id'];
            $rehash->bind_param('si', $newHash, $rehashUserId);
            $rehash->execute();
            $rehash->close();
        }
    }

    if ((int)($user['email_verificata'] ?? 1) === 0) {
        auth_record_login_attempt($mysqli, (int)$user['id'], $identifier, false, 'email_not_verified');
        return ['ok' => false, 'code' => 'unverified', 'user' => $user, 'message' => 'Devi verificare la tua email prima di accedere.'];
    }

    if ((int)($user['isBannato'] ?? 0) === 1) {
        $banned_until = $user['banned_until'] ?? null;
        if ($banned_until !== null && strtotime($banned_until) <= time()) {
            $stmt = $mysqli->prepare("UPDATE utenti SET isBannato = 0, banned_until = NULL, motivo_ban = NULL WHERE id = ?");
            $stmt->bind_param("i", $user['id']);
            $stmt->execute();
            $stmt->close();
            $user['isBannato'] = 0;
            $user['banned_until'] = null;
        } else {
            auth_record_login_attempt($mysqli, (int)$user['id'], $identifier, false, 'banned');
            // La password è giusta: chi la conosce può vedere il proprio
            // provvedimento e chiedere un ricorso (gettone di
            // includes/appeal_access.php, rilasciato da chi chiama). Con la
            // 2FA accesa si passa prima dal codice, come per entrare: chi
            // conosce solo la password non deve poter usare l'unico ricorso.
            if ((int)($user['twofa_enabled'] ?? 0) === 1 && !empty($user['twofa_secret'])) {
                $_SESSION['pending_2fa_user_id'] = (int)$user['id'];
                $_SESSION['pending_2fa_started_at'] = time();
                $_SESSION['pending_2fa_identifier'] = $identifier;
                $_SESSION['pending_2fa_redirect'] = 'banned';

                return ['ok' => false, 'twofa_required' => true, 'redirect' => 'verifica-2fa'];
            }

            return ['ok' => false, 'code' => 'banned', 'user_id' => (int)$user['id'], 'message' => 'Account bannato. Contatta il supporto.'];
        }
    }

    if ((int)($user['twofa_enabled'] ?? 0) === 1 && !empty($user['twofa_secret'])) {
        $_SESSION['pending_2fa_user_id'] = (int)$user['id'];
        $_SESSION['pending_2fa_started_at'] = time();
        $_SESSION['pending_2fa_identifier'] = $identifier;
        $_SESSION['pending_2fa_redirect'] = $_SESSION['redirect_after_login'] ?? 'home';

        auth_record_login_attempt($mysqli, (int)$user['id'], $identifier, true, 'password_ok_2fa_pending');

        return ['ok' => false, 'twofa_required' => true, 'redirect' => 'verifica-2fa'];
    }

    auth_complete_login($user, $mysqli);
    auth_record_login_attempt($mysqli, (int)$user['id'], $identifier, true, 'login_ok');

    return ['ok' => true];
}

function auth_verify_2fa_login(mysqli $mysqli, string $code): array
{
    if (empty($_SESSION['pending_2fa_user_id'])) {
        return ['ok' => false, 'code' => 'expired', 'message' => 'Sessione 2FA scaduta. Accedi di nuovo.'];
    }

    $userId = (int)$_SESSION['pending_2fa_user_id'];
    $identifier = (string)($_SESSION['pending_2fa_identifier'] ?? ('user:' . $userId));

    if (!empty($_SESSION['pending_2fa_started_at']) && time() - (int)$_SESSION['pending_2fa_started_at'] > 600) {
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_started_at'], $_SESSION['pending_2fa_identifier'], $_SESSION['pending_2fa_redirect']);
        return ['ok' => false, 'code' => 'expired', 'message' => 'Codice scaduto. Accedi di nuovo.'];
    }

    if (auth_rate_limited($mysqli, $identifier, '2fa_failed', 6, 10)) {
        return [
            'ok' => false,
            'code' => 'rate',
            'retry_after' => auth_rate_retry_after($mysqli, $identifier, '2fa_failed', 6, 10),
            'message' => 'Troppi tentativi 2FA. Riprova tra qualche minuto.',
        ];
    }

    $user = auth_get_user_by_id($mysqli, $userId);

    if (!$user || (int)($user['twofa_enabled'] ?? 0) !== 1 || empty($user['twofa_secret'])) {
        return ['ok' => false, 'code' => 'expired', 'message' => '2FA non disponibile. Accedi di nuovo.'];
    }

    $valid = false;
    $usedBackup = false;

    if (function_exists('totp_verify') && totp_verify((string)$user['twofa_secret'], $code)) {
        $valid = true;
    } elseif (auth_verify_backup_code($mysqli, $userId, $code, true)) {
        $valid = true;
        $usedBackup = true;
    }

    if (!$valid) {
        auth_record_login_attempt($mysqli, $userId, $identifier, false, '2fa_failed');
        auth_session_rate_fail($identifier, '2fa_failed');
        return ['ok' => false, 'code' => 'invalid', 'message' => 'Codice non valido.'];
    }

    // Account bannato con la 2FA: il codice giusto non apre la sessione ma
    // la pagina della sospensione, col gettone per vederla e fare ricorso.
    $bannedUntil = $user['banned_until'] ?? null;
    if ((int)($user['isBannato'] ?? 0) === 1 && ($bannedUntil === null || strtotime((string)$bannedUntil) > time())) {
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_started_at'], $_SESSION['pending_2fa_identifier'], $_SESSION['pending_2fa_redirect'], $_SESSION['redirect_after_login']);
        auth_record_login_attempt($mysqli, $userId, $identifier, false, $usedBackup ? '2fa_backup_ok_banned' : '2fa_ok_banned');
        require_once __DIR__ . '/appeal_access.php';
        appeal_access_grant($userId);
        if (function_exists('auth_mark_banned_browser')) {
            auth_mark_banned_browser($userId);
        }

        return ['ok' => true, 'redirect' => 'banned', 'used_backup' => $usedBackup, 'banned' => true];
    }

    auth_complete_login($user, $mysqli);

    $redirect = $_SESSION['pending_2fa_redirect'] ?? 'home';
    unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_started_at'], $_SESSION['pending_2fa_identifier'], $_SESSION['pending_2fa_redirect'], $_SESSION['redirect_after_login']);

    auth_record_login_attempt($mysqli, $userId, $identifier, true, $usedBackup ? '2fa_backup_ok' : '2fa_ok');

    return ['ok' => true, 'redirect' => $redirect, 'used_backup' => $usedBackup];
}

function auth_verify_user_password(mysqli $mysqli, int $userId, string $password): bool
{
    $stmt = $mysqli->prepare("SELECT password FROM utenti WHERE id = ? LIMIT 1");
    if (!$stmt) return false;

    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $hash = $stmt->get_result()->fetch_assoc()['password'] ?? '';
    $stmt->close();

    return is_string($hash) && $hash !== '' && auth_password_verify_secure($password, $hash);
}

function auth_twofa_status(mysqli $mysqli, int $userId): array
{
    $user = auth_get_user_by_id($mysqli, $userId);

    return [
        'enabled' => (int)($user['twofa_enabled'] ?? 0) === 1,
        'enabled_at' => $user['twofa_enabled_at'] ?? null,
        'has_columns' => auth_column_exists($mysqli, 'utenti', 'twofa_enabled') && auth_column_exists($mysqli, 'utenti', 'twofa_secret'),
    ];
}

function auth_verify_2fa_or_backup(mysqli $mysqli, int $userId, string $code): bool
{
    $user = auth_get_user_by_id($mysqli, $userId);

    if (!$user || empty($user['twofa_secret'])) {
        return false;
    }

    if (function_exists('totp_verify') && totp_verify((string)$user['twofa_secret'], $code)) {
        return true;
    }

    return auth_verify_backup_code($mysqli, $userId, $code, true);
}

function auth_enable_2fa(mysqli $mysqli, int $userId, string $secret): array
{
    if (!auth_column_exists($mysqli, 'utenti', 'twofa_enabled') || !auth_column_exists($mysqli, 'utenti', 'twofa_secret')) {
        return ['ok' => false, 'message' => 'Campi 2FA mancanti nel database.'];
    }

    $stmt = $mysqli->prepare("UPDATE utenti SET twofa_enabled = 1, twofa_secret = ?, twofa_enabled_at = NOW() WHERE id = ? LIMIT 1");
    if (!$stmt) {
        return ['ok' => false, 'message' => 'Errore database.'];
    }

    $stmt->bind_param('si', $secret, $userId);
    $ok = $stmt->execute();
    $stmt->close();

    if (!$ok) {
        return ['ok' => false, 'message' => 'Non sono riuscito ad attivare la 2FA.'];
    }

    $codes = auth_generate_backup_codes(8);
    auth_store_backup_codes($mysqli, $userId, $codes);

    if (function_exists('cripsum_log_activity')) {
        cripsum_log_activity($mysqli, $userId, 'twofa_change', 'Autenticazione a due fattori (2FA) attivata', ['enabled' => true]);
    }

    return ['ok' => true, 'backup_codes' => $codes];
}

function auth_disable_2fa(mysqli $mysqli, int $userId): bool
{
    if (!auth_column_exists($mysqli, 'utenti', 'twofa_enabled') || !auth_column_exists($mysqli, 'utenti', 'twofa_secret')) {
        return false;
    }

    $stmt = $mysqli->prepare("UPDATE utenti SET twofa_enabled = 0, twofa_secret = NULL, twofa_enabled_at = NULL WHERE id = ? LIMIT 1");
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param('i', $userId);
    $ok = $stmt->execute();
    $stmt->close();

    if (auth_table_exists($mysqli, 'utenti_2fa_backup_codes')) {
        $delete = $mysqli->prepare("DELETE FROM utenti_2fa_backup_codes WHERE user_id = ?");
        if ($delete) {
            $delete->bind_param('i', $userId);
            $delete->execute();
            $delete->close();
        }
    }

    if ($ok && function_exists('cripsum_log_activity')) {
        cripsum_log_activity($mysqli, $userId, 'twofa_change', 'Autenticazione a due fattori (2FA) disattivata', ['enabled' => false]);
    }

    return $ok;
}

require_once __DIR__ . '/device_session_helpers.php';
require_once __DIR__ . '/auth/accounts.php';
