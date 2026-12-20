<?php
declare(strict_types=1);

/**
 * Le impostazioni: cose comuni alla pagina (page.php) e all'endpoint
 * (api/settings.php). I testi sono in copy.php, i salvataggi in actions.php.
 * Chi lo include ha gia' caricato sessione, database e functions.php.
 */

require_once __DIR__ . '/../account_data_helpers.php';
require_once __DIR__ . '/../discord_dm.php';

/** La lingua della richiesta; con un argomento la imposta. */
function settings_lang(?string $set = null): string
{
    static $lang = 'it';
    if ($set !== null) {
        $lang = $set === 'en' ? 'en' : 'it';
    }

    return $lang;
}

/** @return array<string, array{0: string, 1: string}> */
function settings_copy(): array
{
    static $copy = null;

    return $copy ??= require __DIR__ . '/copy.php';
}

/** Un testo nella lingua della richiesta. */
function settings_t(string $key, string|int ...$args): string
{
    $text = settings_copy()[$key][settings_lang() === 'en' ? 1 : 0] ?? $key;

    return $args ? vsprintf($text, $args) : $text;
}

/** Come settings_t(), pronto da stampare nell'HTML. */
function settings_e(string $key, string|int ...$args): string
{
    return auth_h(settings_t($key, ...$args));
}

/**
 * La chiave del messaggio di un helper comune (account_reauthenticate,
 * updateUserSettings…): rispondono con una frase in italiano e basta.
 */
function settings_helper_key(string $message): ?string
{
    foreach (settings_copy() as $key => $pair) {
        if ($pair[0] === $message) {
            return $key;
        }
    }

    return null;
}

/** Sospeso adesso? checkBan() risponde con un redirect, che a una richiesta JSON non serve. */
function settings_is_banned(array $user): bool
{
    $until = $user['banned_until'] ?? null;

    return (int)($user['isBannato'] ?? 0) === 1 && ($until === null || strtotime((string)$until) > time());
}

/** Un salvataggio riuscito. $extra: redirect, codes, setup. */
function settings_ok(string $message = '', array $extra = []): array
{
    return ['ok' => true, 'message' => $message] + $extra;
}

/** Un salvataggio non riuscito. $field e' il nome del campo da correggere. */
function settings_fail(string $message, ?string $field = null, array $extra = []): array
{
    return ['ok' => false, 'message' => $message] + ($field !== null ? ['field' => $field] : []) + $extra;
}

/**
 * Mette da parte l'esito di un modulo per la pagina che si apre dopo il
 * redirect: cosi' aggiornare la pagina non rimanda il modulo. I codici di
 * riserva ci passano una volta sola, perche' dopo non si possono rileggere.
 */
function settings_flash_put(array $result): void
{
    $_SESSION['settings_flash'] = array_intersect_key($result, ['ok' => 1, 'message' => 1, 'action' => 1, 'codes' => 1]);
}

function settings_flash_take(): array
{
    $flash = $_SESSION['settings_flash'] ?? null;
    unset($_SESSION['settings_flash']);
    if (is_array($flash)) {
        return $flash;
    }

    // Li lasciano le pagine che tornano qui: collegamento di Discord, editor.
    foreach (['profile_flash_error' => false, 'profile_flash_success' => true] as $key => $ok) {
        if (!empty($_SESSION[$key])) {
            $message = (string)$_SESSION[$key];
            unset($_SESSION['profile_flash_error'], $_SESSION['profile_flash_success']);

            return ['ok' => $ok, 'message' => $message];
        }
    }

    return [];
}
