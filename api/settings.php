<?php
declare(strict_types=1);

/**
 * I salvataggi e le schede delle impostazioni senza ricaricare la pagina.
 *
 * POST con la sessione, il gettone CSRF, `action` e i campi di quell'azione
 * (gli stessi del modulo in pagina), piu' `lang`. Risponde in JSON:
 * { ok, message, field?, codes?, setup?, redirect? }. Le azioni sono in
 * includes/settings/actions.php.
 * Con `section` la risposta porta anche quella scheda aggiornata (html) e
 * quello che il menu scrive accanto alle voci (values).
 *
 * GET ?section=devices&lang=it risponde { ok, html } con una scheda: la pagina
 * chiede cosi' quelle che non prepara subito (registry.php, `lazy`).
 */

require_once __DIR__ . '/../config/session_init.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/settings/actions.php';
require_once __DIR__ . '/../includes/settings/sections.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
settings_lang((($method === 'POST' ? $_POST : $_GET)['lang'] ?? '') === 'en' ? 'en' : 'it');

$reply = static function (array $result, int $status = 200): never {
    http_response_code($status);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};

if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    $reply(settings_fail(settings_t('m_unknown')), 405);
}

$user = isLoggedIn() ? auth_get_user_by_id($mysqli, (int)$_SESSION['user_id']) : null;
if (!$user) {
    $reply(settings_fail(settings_t('m_login')), 401);
}
if (settings_is_banned($user)) {
    $reply(settings_fail(settings_t('m_banned')), 403);
}

if ($method === 'GET') {
    $section = is_string($_GET['section'] ?? null) ? $_GET['section'] : '';
    if (!isset(SETTINGS_SECTIONS[$section])) {
        $reply(settings_fail(settings_t('m_unknown')), 404);
    }
    csrf_token();
    // La posizione dei dispositivi puo' aspettare un servizio esterno: intanto
    // le altre richieste dell'utente non devono restare in coda.
    cripsum_release_session();
    try {
        $reply(['ok' => true, 'html' => settings_section_html($mysqli, $user, $section)]);
    } catch (Throwable $e) {
        error_log('[api/settings] scheda ' . $section . ': ' . $e->getMessage());
        $reply(settings_fail(settings_t('load_error')), 500);
    }
}

if (!csrf_validate(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null)) {
    $reply(settings_fail(settings_t('m_csrf')), 403);
}

$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
if (settings_action_anchor($action) === '') {
    $reply(settings_fail(settings_t('m_unknown')), 400);
}

try {
    $result = settings_run($mysqli, $user, $action, $_POST);
    $section = is_string($_POST['section'] ?? null) ? $_POST['section'] : '';
    if ($result['ok'] && !isset($result['redirect']) && isset(SETTINGS_SECTIONS[$section])) {
        $user = auth_get_user_by_id($mysqli, (int)$user['id']) ?? $user;
        $result['html'] = settings_section_html($mysqli, $user, $section);
        $result['values'] = array_map(static fn(array $value): string => $value[0], settings_nav_values($mysqli, $user));
    }
} catch (Throwable $e) {
    error_log('[api/settings] ' . $action . ': ' . $e->getMessage());
    $reply(settings_fail(settings_t('m_error')), 500);
}

$reply($result, $result['ok'] ? 200 : 422);
