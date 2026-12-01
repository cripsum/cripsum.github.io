<?php
date_default_timezone_set('Europe/Rome');
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// Quanto vive una sessione senza richieste. Scorre: ogni richiesta la rinnova,
// e il cookie lo rinnova una volta al giorno includes/persistent_login.php.
const CRIPSUM_SESSION_LIFETIME = 2592000; // 30 giorni

ini_set('session.gc_maxlifetime', (string)CRIPSUM_SESSION_LIFETIME);
ini_set('session.cookie_lifetime', (string)CRIPSUM_SESSION_LIFETIME);
ini_set('session.gc_probability', '1');
ini_set('session.gc_divisor', '1000');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');

$hostHeader = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
$host = trim((string)preg_replace('/:\d+$/', '', $hostHeader), '[]');
$isLocalHost = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
$isHttps = !$isLocalHost && (
    (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
    || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
);

$sessionName = $isHttps ? '__Host-cripsum_session' : 'cripsum_session_dev';
session_name($sessionName);
session_set_cookie_params([
    'lifetime' => CRIPSUM_SESSION_LIFETIME,
    'path' => '/',
    'domain' => '',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);

if ($isHttps && isset($_COOKIE['cripsum_session'])) {
    foreach (['', '.cripsum.com'] as $legacyDomain) {
        setcookie('cripsum_session', '', [
            'expires' => time() - 3600,
            'path' => '/',
            'domain' => $legacyDomain,
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    unset($_COOKIE['cripsum_session']);
}

if (!function_exists('cripsum_auth_cookie_name')) {
    /** Il cookie di «Resta connesso» (includes/persistent_login.php). */
    function cripsum_auth_cookie_name(): string
    {
        return !empty(session_get_cookie_params()['secure']) ? '__Host-cripsum_auth' : 'cripsum_auth_dev';
    }
}

if (!function_exists('cripsum_session_can_restore')) {
    /**
     * Qui non c'e' nessuno dentro, ma il browser ha il cookie di «Resta
     * connesso»: includendo config/database.php la sessione torna. Serve agli
     * endpoint che rispondono 401 prima di aprire il database.
     */
    function cripsum_session_can_restore(): bool
    {
        return empty($_SESSION['user_id']) && isset($_COOKIE[cripsum_auth_cookie_name()]);
    }
}

if (!function_exists('cripsum_session_private_dir')) {
    /**
     * La cartella delle sessioni del sito, o '' se non si puo' usare. In quella
     * di sistema, condivisa, l'hosting cancella i file dopo 24 minuti qualunque
     * sia gc_maxlifetime. Sta in secure/, gia' chiusa dal .htaccess del sito, e
     * ha il suo .htaccess: senza non la si usa.
     */
    function cripsum_session_private_dir(): string
    {
        if (ini_get('session.save_handler') !== 'files') {
            return '';
        }

        $dir = dirname(__DIR__) . '/secure/sessions';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            return '';
        }
        if (!is_writable($dir)) {
            return '';
        }

        $htaccess = $dir . '/.htaccess';
        if (!is_file($htaccess)) {
            $rules = "# Sessioni PHP: niente da servire via web.\n"
                . "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
                . "<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n";
            if (@file_put_contents($htaccess, $rules) === false) {
                return '';
            }
        }

        return $dir;
    }

    /**
     * Le sessioni di chi era gia' dentro quando il sito e' passato alla sua
     * cartella: il file si sposta alla prima richiesta, cosi' nessuno viene
     * scollegato dal cambio.
     */
    function cripsum_session_adopt_file(string $oldPath, string $dir, string $sessionName): void
    {
        $sid = $_COOKIE[$sessionName] ?? '';
        if (!is_string($sid) || !preg_match('/^[A-Za-z0-9,-]{22,256}$/D', $sid) || is_file($dir . '/sess_' . $sid)) {
            return;
        }

        // Il percorso puo' avere davanti "livelli;" o "livelli;permessi;".
        $old = substr((string)strrchr(';' . $oldPath, ';'), 1);
        $old = rtrim($old !== '' ? $old : sys_get_temp_dir(), '/\\');
        if ($old !== $dir && @is_file($old . '/sess_' . $sid)) {
            @rename($old . '/sess_' . $sid, $dir . '/sess_' . $sid);
        }
    }

    /**
     * Ogni tanto toglie le sessioni degli ospiti ferme da un giorno. Chi non
     * tiene i cookie (i bot) ne apre una a ogni richiesta, e con 30 giorni di
     * vita si accumulerebbero a decine di migliaia. Quelle di chi e' dentro
     * restano: le toglie PHP dopo gc_maxlifetime.
     */
    function cripsum_session_sweep(string $dir): void
    {
        $limit = time() - 86400;
        $removed = 0;
        $handle = @opendir($dir);
        if (!$handle) {
            return;
        }
        while ($removed < 3000 && ($name = readdir($handle)) !== false) {
            $file = $dir . '/' . $name;
            if (!str_starts_with($name, 'sess_') || (int)@filemtime($file) > $limit) {
                continue;
            }
            $data = @file_get_contents($file);
            if (is_string($data) && !preg_match('/(?:^|[;}])user_id\|/', $data) && @unlink($file)) {
                $removed++;
            }
        }
        closedir($handle);
    }
}

/*
 * Un bot delle anteprime (Discord, WhatsApp...) su una pagina che vuole il
 * login: gli risponde config/database.php coi soli testi pubblici della
 * pagina. La sessione non si apre, non avrebbe niente da metterci.
 */
require_once __DIR__ . '/../includes/og/crawler.php';
if (cripsum_og_is_preview_request()) {
    define('CRIPSUM_PREVIEW_REQUEST', true);
}

/*
 * Le chiamate da server a server (il Presence Bot, api/bot/bootstrap.php) non
 * mandano cookie: aprire la sessione creava un file nuovo a ogni richiesta,
 * lasciato su disco due settimane. Con il bot che chiama piu' volte al minuto
 * erano migliaia di file al giorno per l'hosting, senza alcun uso. Le letture
 * di $_SESSION piu' sotto trovano semplicemente niente.
 */
if (session_status() === PHP_SESSION_NONE && !defined('CRIPSUM_STATELESS_REQUEST') && !defined('CRIPSUM_PREVIEW_REQUEST')) {
    $sessionSystemPath = (string)session_save_path();
    $sessionDir = cripsum_session_private_dir();
    if ($sessionDir !== '') {
        // L'hosting puo' bloccare save_path (php_admin_value): allora si resta
        // dove si e', senza spostare niente.
        session_save_path($sessionDir);
        if (session_save_path() === $sessionDir) {
            cripsum_session_adopt_file($sessionSystemPath, $sessionDir, $sessionName);
        } else {
            $sessionDir = '';
        }
    }

    if (!@session_start() && $sessionDir !== '') {
        // La cartella c'e' ma il file non si apre (disco pieno, permessi): si
        // torna a quella di sistema invece di lasciare il sito senza sessioni.
        error_log('[session_init] cartella privata delle sessioni non utilizzabile, uso quella di sistema');
        session_save_path($sessionSystemPath);
        session_start();
        $sessionDir = '';
    }

    if ($sessionDir !== '' && random_int(1, 200) === 1) {
        register_shutdown_function('cripsum_session_sweep', $sessionDir);
    }
    unset($sessionSystemPath, $sessionDir);
}

// Nessun limite fisso: chi usa il sito resta dentro. La scadenza vera e' quella
// scorrevole della riga di user_sessions (includes/device_session_helpers.php).
$sessionNow = time();
$_SESSION['session_created_at'] = (int)($_SESSION['session_created_at'] ?? $sessionNow);
$_SESSION['session_last_activity'] = $sessionNow;

if (!defined('CRIPSUM_SKIP_SPECIAL_SESSION_REDIRECT') && isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] === 77) {
    header('Location: uwu');
    exit();
}

/*
 * Lingua del sito. Le pagine /it/ e /en/ la portano nell'URL, i profili
 * (/u/nome) e le API no: senza ricordarla, dal profilo l'editor si apriva
 * sempre in italiano anche a chi stava navigando in inglese. Il cookie viene
 * riscritto solo quando cambia, cosi' le pagine normali non mandano un
 * Set-Cookie a ogni richiesta.
 */
$cripsumRequestLang = explode('/', trim((string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? ''), '/'))[0] ?? '';
if (in_array($cripsumRequestLang, ['it', 'en'], true)
    && ($_COOKIE['cripsum_lang'] ?? '') !== $cripsumRequestLang
    && !headers_sent()
) {
    setcookie('cripsum_lang', $cripsumRequestLang, [
        'expires' => time() + 31536000,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => false,
        'samesite' => 'Lax',
    ]);
    $_COOKIE['cripsum_lang'] = $cripsumRequestLang;
}
unset($cripsumRequestLang);

if (!function_exists('cripsum_preferred_lang')) {
    /**
     * La lingua in cui mostrare una pagina che non la dichiara nell'URL:
     * quella dell'ultima pagina visitata, poi quella del browser.
     */
    function cripsum_preferred_lang(): string
    {
        $cookie = (string)($_COOKIE['cripsum_lang'] ?? '');
        if (in_array($cookie, ['it', 'en'], true)) {
            return $cookie;
        }

        $accept = strtolower((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
        if ($accept !== '' && !str_contains($accept, 'it')) {
            return 'en';
        }

        return 'it';
    }
}

/**
 * Releases the exclusive lock PHP holds on the session file.
 *
 * While a request keeps the session open, EVERY other request from the same
 * visitor blocks on session_start(). A profile page with 20 avatars, or the
 * editor saving a draft while the preview reloads and a file uploads, then
 * serializes into one long queue and looks like it hangs.
 *
 * Call this as soon as a script no longer needs to WRITE to $_SESSION. Reads
 * still work afterwards ($_SESSION keeps its values), writes just stop being
 * persisted.
 */
if (!function_exists('cripsum_release_session')) {
    function cripsum_release_session(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }
}
