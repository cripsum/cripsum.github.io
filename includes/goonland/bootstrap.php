<?php

declare(strict_types=1);

/**
 * Cripsum™ — GoonLand 2.0: bootstrap comune (auth, ban, gate 18+ NSFW, lingua, JSON).
 */

require_once __DIR__ . '/../../config/session_init.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/../theme.php';

mysqli_report(MYSQLI_REPORT_OFF);
if (isset($mysqli) && $mysqli instanceof mysqli) {
    @$mysqli->set_charset('utf8mb4');
}

function gl_lang(?string $explicit = null): string
{
    if ($explicit === 'en' || $explicit === 'it') {
        return $explicit;
    }
    $q = strtolower(trim((string)($_GET['lang'] ?? '')));
    if ($q === 'en' || $q === 'it') {
        return $q;
    }
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    if (str_starts_with($uri, '/en/')) {
        return 'en';
    }
    return 'it';
}

function gl_h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function gl_json(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, no-cache, must-revalidate, private');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function gl_require_access(mysqli $mysqli, bool $json = false, string $lang = 'it'): int
{
    $isEn = $lang === 'en';
    checkBan($mysqli);

    if (!isLoggedIn()) {
        if ($json) {
            gl_json([
                'ok' => false,
                'code' => 'UNAUTHENTICATED',
                'error' => $isEn ? 'You must be logged in to access GoonLand.' : 'Per accedere a GoonLand devi essere loggato.',
            ], 401);
        }
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? "/{$lang}/goonland/home";
        $_SESSION['login_message'] = $isEn
            ? 'You must be logged in to access GoonLand.'
            : 'Per accedere a GoonLand devi essere loggato.';
        header("Location: /{$lang}/accedi");
        exit;
    }

    if ((int)($_SESSION['nsfw'] ?? 0) !== 1) {
        if ($json) {
            gl_json([
                'ok' => false,
                'code' => 'NSFW_DISABLED',
                'error' => $isEn
                    ? 'GoonLand is 18+ only. Enable it in your account settings if you are 18 or older.'
                    : 'GoonLand è riservata ai maggiorenni. Attivala dalle impostazioni del tuo account se hai almeno 18 anni.',
            ], 403);
        }
        $_SESSION['error_message'] = $isEn
            ? 'GoonLand is 18+ only. Enable it in your account settings if you are 18 or older.'
            : 'GoonLand è riservata ai maggiorenni. Se hai almeno 18 anni puoi attivarla dalle impostazioni del tuo account.';
        header("Location: /{$lang}/home");
        exit;
    }

    return (int)$_SESSION['user_id'];
}

function gl_table_exists(mysqli $m, string $table): bool
{
    static $cache = [];
    if (array_key_exists($table, $cache)) {
        return $cache[$table];
    }
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        return $cache[$table] = false;
    }
    $stmt = $m->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1');
    if (!$stmt) {
        return $cache[$table] = false;
    }
    $stmt->bind_param('s', $table);
    $stmt->execute();
    $res = $stmt->get_result();
    $ok = (bool)($res && $res->fetch_row());
    $stmt->close();
    return $cache[$table] = $ok;
}

function gl_asset(string $path): string
{
    if (function_exists('cripsum_asset')) {
        return cripsum_asset($path);
    }
    $full = __DIR__ . '/../..' . $path;
    $v = @filemtime($full) ?: 1;
    return $path . '?v=' . $v;
}
