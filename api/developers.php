<?php
declare(strict_types=1);

/**
 * Impostazioni, Sviluppatori: privacy, chiavi personali, app e collegamenti.
 * POST con la sessione e il CSRF. Agisce solo sull'utente della sessione.
 */

require_once __DIR__ . '/../config/session_init.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/developers.php';
require_once __DIR__ . '/../includes/settings/actions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$lang = settings_lang(($_POST['lang'] ?? '') === 'en' ? 'en' : 'it');
$reply = static function (array $body, int $status = 200): never {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};
// Il campo da correggere, per gli errori che ne hanno uno.
$fields = ['key_name' => 'name', 'app_name' => 'name', 'app_name_cripsum' => 'name', 'app_name_taken' => 'name', 'app_description' => 'description', 'app_homepage' => 'homepage', 'app_redirect' => 'redirect_uris'];
$fail = static fn(string $key, int $status = 400): never => $reply(['ok' => false, 'message' => dev_t('e_' . $key, $lang)] + (isset($fields[$key]) ? ['field' => $fields[$key]] : []), $status);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    $fail('invalid', 405);
}
if (!isLoggedIn()) {
    $fail('csrf', 401);
}
if (!csrf_validate(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null)) {
    $fail('csrf', 403);
}

$userId = (int)$_SESSION['user_id'];
$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$id = (int)(is_string($_POST['id'] ?? null) ? $_POST['id'] : 0);

if (!api_limit('dev:' . $userId, 40, 60)['ok']) {
    $fail('rate', 429);
}

try {
    if (!api_row('SELECT u.id FROM utenti u WHERE u.id = ? AND ' . api_active_sql('u'), 'i', [$userId])) {
        $fail('invalid', 403);
    }

    $done = static function (string $message, array $extra = []) use ($reply, $mysqli, $userId, $lang): never {
        $reply(['ok' => true, 'message' => $message, 'html' => dev_panel_html($mysqli, auth_get_user_by_id($mysqli, $userId) ?? [])] + $extra);
    };

    if ($action === 'privacy') {
        if (dev_stats_public($mysqli, $userId) === null) {
            $fail('invalid');
        }
        $on = ($_POST['on'] ?? '') === '1' ? 1 : 0;
        api_exec('UPDATE utenti SET api_stats_public = ? WHERE id = ?', 'ii', [$on, $userId]);
        $done(dev_t($on ? 'privacy_on' : 'privacy_off', $lang));
    }

    if (!api_tokens_ready()) {
        $fail('invalid', 503);
    }

    switch ($action) {
        case 'key_create':
            $name = is_string($_POST['name'] ?? null) ? $_POST['name'] : '';
            $scopes = is_array($_POST['scopes'] ?? null) ? array_filter($_POST['scopes'], 'is_string') : [];
            $expiry = is_string($_POST['expiry'] ?? null) ? $_POST['expiry'] : '';
            // Prima i controlli che non costano un tentativo di password.
            if (trim($name) === '' || mb_strlen(trim($name), 'UTF-8') > 40) {
                $fail('key_name');
            }
            if (count(api_keys_list($userId)) >= API_KEYS_MAX) {
                $fail('key_max');
            }
            $refused = settings_reauth($mysqli, $userId, $_POST);
            if ($refused !== null) {
                $reply($refused, 403);
            }
            $result = api_key_create($userId, $name, $scopes, $expiry);
            if (!$result['ok']) {
                $fail($result['error']);
            }
            $shown = str_replace(['*', '_', '[', ']', '`'], '', trim($name));
            sendSecurityInboxMessage($mysqli, $userId, 'Nuova chiave API', 'New API key',
                "Hai creato la chiave **{$shown}** per leggere i tuoi dati dalle API.\n\nSe non sei stato tu, revocala da Impostazioni, Sviluppatori e cambia la password.",
                "You created the key **{$shown}** to read your data through the API.\n\nIf this was not you, revoke it in Settings, Developers and change your password.");
            $done('', ['key' => $result['key']]);

        case 'key_revoke':
            api_key_revoke($userId, $id) ? $done(dev_t('key_revoked', $lang)) : $fail('invalid');

        case 'grant_revoke':
            api_grant_revoke($userId, $id) ? $done(dev_t('grant_gone', $lang)) : $fail('invalid');

        case 'app_create':
            $result = api_app_create($userId, $_POST);
            if (!$result['ok']) {
                $fail((string)$result['error']);
            }
            $done('', ['client_id' => $result['client_id'], 'secret' => $result['secret']]);

        case 'app_update':
            $result = api_app_update($userId, $id, $_POST);
            $result['ok'] ? $done(dev_t('app_saved', $lang)) : $fail((string)$result['error']);

        case 'app_secret':
            $secret = api_app_new_secret($userId, $id);
            $app = api_row('SELECT client_id FROM oauth_apps WHERE id = ? AND user_id = ?', 'ii', [$id, $userId]);
            $secret !== null && $app ? $done('', ['client_id' => (string)$app['client_id'], 'secret' => $secret]) : $fail('invalid');

        case 'app_delete':
            api_app_delete($userId, $id) ? $done(dev_t('app_deleted', $lang)) : $fail('invalid');

        default:
            $fail('invalid');
    }
} catch (Throwable $e) {
    error_log('[developers] ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
    $fail('error', 500);
}
