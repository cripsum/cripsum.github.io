<?php
declare(strict_types=1);

/**
 * «Resta connesso»: l'accesso che sopravvive alla sessione PHP.
 *
 * La sessione PHP e' un file sul server e puo' sparire in ogni momento
 * (pulizia dell'hosting, browser chiuso). La riga di user_sessions invece
 * resta: chi ha spuntato «Resta connesso» riceve un cookie legato a quella
 * riga, e quando la sessione manca auth_restore_session_from_cookie() la
 * ricostruisce senza chiedere niente.
 *
 *   cookie   __Host-cripsum_auth = <selector>:<validator>, 30 giorni scorrevoli
 *   database remember_token_selector (per trovare la riga) e l'hash SHA-256 del
 *            validator; il validator in chiaro esiste solo nel browser
 *
 * A ogni ripristino il validator cambia. Quello di prima vale ancora per
 * AUTH_REMEMBER_GRACE secondi: le fetch() partite insieme arrivano tutte col
 * cookie vecchio. Dopo, un validator superato vuol dire che il cookie e' stato
 * copiato: la riga viene revocata e finiscono tutte le sue sessioni.
 *
 * token_hash della riga non cambia con i ripristini: e' quello a cui sono
 * legate le sessioni PHP e quelle di bio.cripsum.com (auth_linked). Cambia solo
 * a un login nuovo e quando si scollegano gli altri dispositivi.
 *
 * Senza la migration 2026_12_01_resta_connesso.sql il cookie non viene dato e
 * l'accesso dura quanto la sessione PHP, come prima.
 */

/** Durata scorrevole di un accesso con «Resta connesso». */
const AUTH_REMEMBER_LIFETIME = 2592000; // 30 giorni

/**
 * Durata scorrevole della riga di chi non l'ha spuntato: il cookie finisce col
 * browser, questo e' il limite per un browser lasciato aperto.
 */
const AUTH_TEMPORARY_LIFETIME = 259200; // 3 giorni

/** Ogni quanto si spostano in avanti le scadenze (riga e cookie). */
const AUTH_RENEW_INTERVAL = 86400; // 24 ore

/** Per quanti secondi vale ancora il validator appena ruotato. */
const AUTH_REMEMBER_GRACE = 60;

function auth_remember_supported(mysqli $mysqli): bool
{
    return auth_table_exists($mysqli, 'user_sessions')
        && auth_column_exists($mysqli, 'user_sessions', 'remember_token_rotated_at');
}

/** Le colonne di «Resta connesso» da aggiungere a una SELECT su user_sessions. */
function auth_remember_select(mysqli $mysqli): string
{
    return auth_remember_supported($mysqli)
        ? 'remember, remember_token_selector, remember_token_hash, remember_token_prev_hash,
           COALESCE(remember_token_rotated_at >= DATE_SUB(NOW(), INTERVAL ' . AUTH_REMEMBER_GRACE . ' SECOND), 0) AS remember_in_grace'
        : 'NULL AS remember, NULL AS remember_token_selector, NULL AS remember_token_hash, NULL AS remember_token_prev_hash, 0 AS remember_in_grace';
}

/** La riga e' di un accesso con «Resta connesso»? Senza migration lo sa solo la sessione. */
function auth_remember_enabled(array $row): bool
{
    return ($row['remember'] ?? null) === null
        ? empty($_SESSION['auth_temporary'])
        : (int)$row['remember'] === 1;
}

function auth_session_lifetime(bool $remember): int
{
    return $remember ? AUTH_REMEMBER_LIFETIME : AUTH_TEMPORARY_LIFETIME;
}

/** La scelta fatta nel login (accedi, google_login), passata fin qui attraverso Google e la 2FA. */
function auth_take_remember_choice(): bool
{
    $choice = (int)($_SESSION['auth_remember_choice'] ?? 1) === 1;
    unset($_SESSION['auth_remember_choice']);

    return $choice;
}

// ── Cookie ──────────────────────────────────────────────────────────────────

/**
 * Si possono mandare cookie d'accesso con questa risposta? Mai con immagini,
 * audio e video: alcune vanno in cache pubbliche, e un cookie finito li'
 * sarebbe l'accesso di qualcuno dato a tutti.
 */
function auth_cookies_allowed(): bool
{
    return !headers_sent()
        && !defined('CRIPSUM_NO_AUTH_COOKIES')
        && !in_array((string)($_SERVER['HTTP_SEC_FETCH_DEST'] ?? ''), ['image', 'audio', 'video', 'track', 'font', 'style', 'script'], true);
}

function auth_cookie_params(int $expires): array
{
    return [
        'expires' => $expires,
        'path' => '/',
        'domain' => '',
        'secure' => !empty(session_get_cookie_params()['secure']),
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

/** @return array{0:string,1:string}|null selector e validator del browser */
function auth_remember_cookie_read(): ?array
{
    $raw = $_COOKIE[cripsum_auth_cookie_name()] ?? '';

    return is_string($raw) && preg_match('/^([a-f0-9]{32}):([a-f0-9]{64})$/D', $raw, $m) ? [$m[1], $m[2]] : null;
}

function auth_remember_cookie_send(string $selector, string $validator): void
{
    $value = $selector . ':' . $validator;
    setcookie(cripsum_auth_cookie_name(), $value, auth_cookie_params(time() + AUTH_REMEMBER_LIFETIME));
    $_COOKIE[cripsum_auth_cookie_name()] = $value;
    $_SESSION['auth_remember_cookie_at'] = time();
}

function auth_remember_cookie_clear(): void
{
    if (!isset($_COOKIE[cripsum_auth_cookie_name()])) {
        return;
    }
    if (!headers_sent()) {
        setcookie(cripsum_auth_cookie_name(), '', auth_cookie_params(time() - 3600));
    }
    unset($_COOKIE[cripsum_auth_cookie_name()]);
}

/**
 * Rimanda il cookie della sessione PHP: con la scadenza spostata in avanti, o
 * senza scadenza (finisce col browser). PHP da solo lo manda solo quando la
 * sessione nasce, e sempre con la durata di session_init.php.
 */
function auth_session_cookie_send(bool $remember): void
{
    if (headers_sent() || session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }

    // Un solo Set-Cookie per nome: si toglie quello di session_regenerate_id().
    $prefix = 'set-cookie: ' . strtolower((string)session_name()) . '=';
    $others = array_filter(
        headers_list(),
        static fn(string $h): bool => stripos($h, 'set-cookie:') === 0 && !str_starts_with(strtolower($h), $prefix)
    );
    header_remove('Set-Cookie');
    foreach ($others as $header) {
        header($header, false);
    }

    setcookie((string)session_name(), (string)session_id(), auth_cookie_params($remember ? time() + AUTH_REMEMBER_LIFETIME : 0));
    $_SESSION['auth_session_cookie_at'] = time();
}

// ── Emissione e rinnovo ─────────────────────────────────────────────────────

/**
 * Da' al browser un cookie nuovo per la riga $sessionId. Con $keepPrevious il
 * validator di prima resta buono per la finestra di grazia.
 */
function auth_remember_issue(mysqli $mysqli, int $userId, int $sessionId, bool $keepPrevious): bool
{
    if (!auth_remember_supported($mysqli) || headers_sent()) {
        return false;
    }

    $selector = bin2hex(random_bytes(16));
    $validator = bin2hex(random_bytes(32));
    $hash = hash('sha256', $validator);
    // In MySQL le assegnazioni vanno in ordine: prev prende l'hash di prima.
    $stmt = $mysqli->prepare('
        UPDATE user_sessions
        SET remember = 1,
            remember_token_prev_hash = ' . ($keepPrevious ? 'remember_token_hash' : 'NULL') . ',
            remember_token_hash = ?,
            remember_token_selector = ' . ($keepPrevious ? 'COALESCE(remember_token_selector, ?)' : '?') . ',
            remember_token_rotated_at = NOW()
        WHERE id = ? AND user_id = ? AND revoked_at IS NULL
        LIMIT 1
    ');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ssii', $hash, $selector, $sessionId, $userId);
    $ok = $stmt->execute() && $stmt->affected_rows === 1;
    $stmt->close();
    if (!$ok) {
        return false;
    }

    if ($keepPrevious) {
        $stmt = $mysqli->prepare('SELECT remember_token_selector FROM user_sessions WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $sessionId);
        $stmt->execute();
        $selector = (string)($stmt->get_result()->fetch_assoc()['remember_token_selector'] ?? '');
        $stmt->close();
    }

    auth_remember_cookie_send($selector, $validator);
    $_SESSION['auth_remember_issued_at'] = time();

    return true;
}

/** Toglie alla riga il suo token: nessun cookie la puo' piu' riaprire. */
function auth_remember_forget(mysqli $mysqli, int $userId, int $sessionId, bool $remember): void
{
    if (!auth_remember_supported($mysqli)) {
        return;
    }
    $flag = $remember ? 1 : 0;
    $stmt = $mysqli->prepare('
        UPDATE user_sessions
        SET remember = ?, remember_token_selector = NULL, remember_token_hash = NULL,
            remember_token_prev_hash = NULL, remember_token_rotated_at = NULL
        WHERE id = ? AND user_id = ?
        LIMIT 1
    ');
    if ($stmt) {
        $stmt->bind_param('iii', $flag, $sessionId, $userId);
        $stmt->execute();
        $stmt->close();
    }
}

/** Alla fine di un login: il cookie di «Resta connesso», o una sessione che finisce col browser. */
function auth_apply_remember_choice(mysqli $mysqli, bool $remember): void
{
    if ($remember) {
        unset($_SESSION['auth_temporary']);
    } else {
        $_SESSION['auth_temporary'] = true;
    }

    $row = auth_current_device_session($mysqli);
    if ($row) {
        $userId = (int)$_SESSION['user_id'];
        auth_remember_forget($mysqli, $userId, (int)$row['id'], $remember);
        if ($remember) {
            auth_remember_issue($mysqli, $userId, (int)$row['id'], false);
        }
        auth_seed_csrf_tokens($row);
    }
    if (!$remember) {
        auth_remember_cookie_clear();
    }

    auth_session_cookie_send($remember);
}

/**
 * I token CSRF di un accesso (sito, chat, amici, profilo, pannello), uguali in
 * tutte le sessioni PHP della stessa riga: una scheda rimasta aperta continua a
 * funzionare dopo un ripristino, e le sessioni nate da fetch() parallele non si
 * smentiscono tra loro.
 */
function auth_seed_csrf_tokens(array $row): void
{
    foreach (['csrf_token', 'chat_csrf', 'social_csrf', 'profile_csrf_token', 'admin_csrf_token'] as $key) {
        $_SESSION[$key] = hash_hmac('sha256', $key . ':' . (int)$row['id'], (string)$row['token_hash']);
    }
}

/**
 * Il giro dei rinnovi, a ogni richiesta con la sessione viva. Scrive solo una
 * volta al giorno, o quando il cookie del browser manca o e' superato.
 */
function auth_remember_keep_alive(mysqli $mysqli, int $userId, array $row): void
{
    if (!auth_cookies_allowed()) {
        return;
    }

    $now = time();
    if (!auth_remember_enabled($row)) {
        auth_remember_cookie_clear();
        return;
    }

    if ($now - (int)($_SESSION['auth_session_cookie_at'] ?? 0) >= AUTH_RENEW_INTERVAL) {
        auth_session_cookie_send(true);
        if (cripsum_site() === 'main') {
            cripsum_sso_hint_cookie(true);
        }
    }

    // bio non ha un cookie suo: la sessione di li' dipende da quella di cripsum.com.
    if (cripsum_site() !== 'main' || !auth_remember_supported($mysqli)) {
        return;
    }

    $cookie = auth_remember_cookie_read();
    if ($cookie && $row['remember_token_selector'] !== null && hash_equals((string)$row['remember_token_selector'], $cookie[0])) {
        $hash = hash('sha256', $cookie[1]);
        if (hash_equals((string)$row['remember_token_hash'], $hash)) {
            if ($now - (int)($_SESSION['auth_remember_cookie_at'] ?? 0) >= AUTH_RENEW_INTERVAL) {
                auth_remember_cookie_send($cookie[0], $cookie[1]);
            }
            return;
        }
        if (auth_remember_is_previous($row, $hash)) {
            return; // il cookie nuovo sta arrivando con un'altra risposta
        }
    }

    // Manca (chi era dentro prima di «Resta connesso») o e' superato (la
    // risposta col cookie nuovo si e' persa): se ne da' uno, ma non due di
    // fila alle richieste partite insieme.
    if ($now - (int)($_SESSION['auth_remember_issued_at'] ?? 0) >= AUTH_REMEMBER_GRACE) {
        auth_remember_issue($mysqli, $userId, (int)$row['id'], true);
    }
}

// ── Ripristino ──────────────────────────────────────────────────────────────

/** Lo stato dell'account: 'ok', 'gone', 'banned' o 'deleting'. */
function auth_account_state(mysqli $mysqli, int $userId): string
{
    $until = auth_column_exists($mysqli, 'utenti', 'banned_until') ? 'banned_until' : 'NULL AS banned_until';
    $deletion = auth_column_exists($mysqli, 'utenti', 'deletion_requested_at') ? 'deletion_requested_at' : 'NULL AS deletion_requested_at';
    $stmt = $mysqli->prepare("SELECT isBannato, {$until}, {$deletion} FROM utenti WHERE id = ? LIMIT 1");
    if (!$stmt) {
        throw new RuntimeException('stato account: ' . $mysqli->error);
    }
    $stmt->bind_param('i', $userId);
    if (!$stmt->execute()) {
        throw new RuntimeException('stato account: ' . $stmt->error);
    }
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return 'gone';
    }
    // Un ban a tempo gia' finito non conta: lo toglie checkBan().
    if ((int)$row['isBannato'] === 1 && ($row['banned_until'] === null || strtotime((string)$row['banned_until']) > time())) {
        return 'banned';
    }

    return !empty($row['deletion_requested_at']) ? 'deleting' : 'ok';
}

/**
 * Il ban revoca le sessioni, quindi alla richiesta dopo non si saprebbe piu'
 * chi e' stato bannato. Sono gli stessi due cookie che mette la pagina
 * «banned»: checkBan() li vede e ci porta il browser, col motivo.
 */
function auth_mark_banned_browser(int $userId): void
{
    // Solo su cripsum.com: e' li' che la pagina «banned» li spegne quando il ban
    // finisce. Da bio si arriva qui con l'accesso automatico.
    if (headers_sent() || cripsum_site() !== 'main') {
        return;
    }
    $expires = time() + 10 * 365 * 24 * 60 * 60;
    setcookie('banned', '1', $expires, '/');
    setcookie('user_id', (string)$userId, $expires, '/');
    $_COOKIE['banned'] = '1';
    $_COOKIE['user_id'] = (string)$userId;

    // Chi arriva qui aveva una sessione o un «Resta connesso» validi: è
    // davvero lui, quindi può vedere il provvedimento e fare ricorso
    // (includes/appeal_access.php). Il cookie `user_id` non prova niente.
    require_once __DIR__ . '/appeal_access.php';
    appeal_access_grant($userId);
}

/** Dopo una sessione finita: se anche la riga del cookie e' chiusa, il cookie se ne va subito. */
function auth_remember_drop_dead_cookie(mysqli $mysqli): void
{
    $cookie = auth_remember_cookie_read();
    if (!$cookie || !auth_remember_supported($mysqli)) {
        return;
    }
    $row = auth_remember_row($mysqli, $cookie[0]);
    if (!$row || (int)$row['alive'] !== 1) {
        auth_remember_cookie_clear();
    }
}

/**
 * Ricostruisce la sessione dal cookie, se qui non c'e' nessuno dentro. Si
 * chiama da config/database.php, prima che la pagina guardi chi e' collegato.
 * Un problema del database non toglie mai il cookie: si riprova alla
 * richiesta dopo.
 */
function auth_restore_session_from_cookie(mysqli $mysqli): bool
{
    if (!empty($_SESSION['user_id'])
        || session_status() !== PHP_SESSION_ACTIVE
        || cripsum_site() !== 'main'
        || !auth_cookies_allowed()
        || !isset($_COOKIE[cripsum_auth_cookie_name()])
    ) {
        return false;
    }

    $cookie = auth_remember_cookie_read();
    if (!$cookie) {
        auth_remember_cookie_clear();
        return false;
    }

    try {
        return auth_remember_supported($mysqli) && auth_restore_session_from_token($mysqli, $cookie[0], $cookie[1]);
    } catch (Throwable $e) {
        error_log('[persistent_login] ripristino non riuscito: ' . $e->getMessage());
        return false;
    }
}

function auth_restore_session_from_token(mysqli $mysqli, string $selector, string $validator): bool
{
    $row = auth_remember_row($mysqli, $selector);
    $hash = hash('sha256', $validator);
    $isCurrent = $row && hash_equals((string)$row['remember_token_hash'], $hash);
    $isPrevious = $row && auth_remember_is_previous($row, $hash);

    if (!$row || (int)$row['remember'] !== 1 || (int)$row['alive'] !== 1) {
        // Revocata da un ban mentre questo browser era chiuso: si porta alla
        // pagina «banned», ma solo chi ha davvero il cookie di quella riga.
        if ($isCurrent && auth_account_state($mysqli, (int)$row['user_id']) === 'banned') {
            auth_mark_banned_browser((int)$row['user_id']);
        }
        auth_remember_cookie_clear();
        return false;
    }

    $rowId = (int)$row['id'];
    $userId = (int)$row['user_id'];

    if (!$isCurrent && !$isPrevious) {
        // Un validator superato: qualcuno ha usato una copia di questo cookie,
        // noi o lui. Nel dubbio si chiude l'accesso e si rientra col login.
        auth_revoke_session_row($mysqli, $userId, $rowId);
        auth_remember_cookie_clear();
        error_log('[persistent_login] cookie superato, riga ' . $rowId . ' revocata');
        return false;
    }

    $state = auth_account_state($mysqli, $userId);
    if ($state !== 'ok') {
        auth_revoke_session_row($mysqli, $userId, $rowId);
        auth_remember_cookie_clear();
        if ($state === 'banned') {
            auth_mark_banned_browser($userId);
        }
        return false;
    }
    $user = auth_get_user_by_id($mysqli, $userId);
    if (!$user) {
        return false;
    }

    $newValidator = null;
    if ($isCurrent) {
        // Di tante richieste arrivate insieme ruota solo la prima: le altre
        // non trovano piu' l'hash di prima e restano nella finestra di grazia.
        $candidate = bin2hex(random_bytes(32));
        $candidateHash = hash('sha256', $candidate);
        $expiresAt = date('Y-m-d H:i:s', time() + AUTH_REMEMBER_LIFETIME);
        $stmt = $mysqli->prepare('
            UPDATE user_sessions
            SET remember_token_prev_hash = remember_token_hash,
                remember_token_hash = ?,
                remember_token_rotated_at = NOW(),
                last_seen_at = NOW(),
                expires_at = ?
            WHERE id = ? AND remember_token_hash = ? AND revoked_at IS NULL
            LIMIT 1
        ');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ssis', $candidateHash, $expiresAt, $rowId, $hash);
        $rotated = $stmt->execute() && $stmt->affected_rows === 1;
        $stmt->close();

        if ($rotated) {
            $newValidator = $candidate;
        } else {
            $row = auth_remember_row($mysqli, $selector);
            if (!$row || (int)$row['alive'] !== 1 || !auth_remember_is_previous($row, $hash)) {
                return false;
            }
        }
    }

    auth_establish_session($user);
    unset($_SESSION['auth_device_token'], $_SESSION['auth_temporary']);
    $_SESSION['auth_device_token_hash'] = (string)$row['token_hash'];
    $_SESSION['auth_device_last_sync'] = 0; // la prossima richiesta aggiorna IP e browser della riga
    auth_seed_csrf_tokens($row);
    $_SESSION['auth_session_cookie_at'] = time(); // quello di session_regenerate_id dura gia' 30 giorni

    if ($newValidator !== null) {
        auth_remember_cookie_send($selector, $newValidator);
    }

    return true;
}

function auth_remember_row(mysqli $mysqli, string $selector): ?array
{
    $columns = auth_remember_select($mysqli);
    $stmt = $mysqli->prepare("
        SELECT id, user_id, token_hash, (revoked_at IS NULL AND expires_at > NOW()) AS alive, {$columns}
        FROM user_sessions
        WHERE remember_token_selector = ?
        LIMIT 1
    ");
    if (!$stmt) {
        throw new RuntimeException('riga del cookie: ' . $mysqli->error);
    }
    $stmt->bind_param('s', $selector);
    if (!$stmt->execute()) {
        throw new RuntimeException('riga del cookie: ' . $stmt->error);
    }
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ?: null;
}

function auth_remember_is_previous(array $row, string $hash): bool
{
    return (int)$row['remember_in_grace'] === 1
        && (string)$row['remember_token_prev_hash'] !== ''
        && hash_equals((string)$row['remember_token_prev_hash'], $hash);
}

function auth_revoke_session_row(mysqli $mysqli, int $userId, int $sessionId): void
{
    $stmt = $mysqli->prepare('UPDATE user_sessions SET revoked_at = NOW() WHERE id = ? AND user_id = ? AND revoked_at IS NULL LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('ii', $sessionId, $userId);
        $stmt->execute();
        $stmt->close();
    }
}
