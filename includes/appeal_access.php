<?php

declare(strict_types=1);

/**
 * Chi è bannato non ha una sessione: il ban la chiude. Per fargli vedere
 * il proprio provvedimento e chiedere un ricorso serve un'altra prova di chi
 * è, e non può essere il cookie `user_id` della pagina del ban (lo può
 * scrivere chiunque).
 *
 * La prova è un gettone firmato dal server, in un cookie HttpOnly, che si
 * rilascia solo quando l'identità è già stata dimostrata:
 * - una sessione vera che scopre il ban (banned.php, checkBan);
 * - la sessione o il «Resta connesso» che il ban ha appena revocato
 *   (auth_mark_banned_browser);
 * - un accesso con la password giusta, o con Google, su un account bannato
 *   (con la 2FA accesa, solo dopo il codice).
 *
 * Il gettone dice solo «questo browser è dell'utente N fino a T». Cosa si
 * può fare con esso lo decide includes/moderation_appeals.php, che
 * controlla ogni volta che l'utente sia ancora bannato.
 */

const APPEAL_ACCESS_TTL = 7 * 24 * 3600;

/** Il nome del cookie: con HTTPS ha il prefisso __Host- come quello del login. */
function appeal_access_cookie_name(): string
{
    return !empty(session_get_cookie_params()['secure']) ? '__Host-cripsum_appeal' : 'cripsum_appeal_dev';
}

/** Chiave della firma, ricavata dalle credenziali già sul server come rt_secret(). */
function appeal_access_secret(): string
{
    static $secret = null;
    if ($secret !== null) {
        return $secret;
    }

    $db_pass = '';
    $db_name = '';
    $config = dirname(__DIR__) . '/secure/config.php';
    if (is_file($config)) {
        // Non _once: le variabili servono qui anche se il file è già incluso.
        include $config;
    }

    return $secret = hash('sha256', 'cripsum-appeal|' . $db_name . '|' . $db_pass);
}

function appeal_access_sign(int $userId, int $expires): string
{
    return hash_hmac('sha256', 'appeal|' . $userId . '|' . $expires, appeal_access_secret());
}

/** Rilascia il gettone. Da chiamare solo dopo aver dimostrato chi è l'utente. */
function appeal_access_grant(int $userId): void
{
    if ($userId <= 0 || headers_sent()) {
        return;
    }

    $expires = time() + APPEAL_ACCESS_TTL;
    $value = $userId . '.' . $expires . '.' . appeal_access_sign($userId, $expires);

    setcookie(appeal_access_cookie_name(), $value, [
        'expires' => $expires,
        'path' => '/',
        'domain' => '',
        'secure' => !empty(session_get_cookie_params()['secure']),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[appeal_access_cookie_name()] = $value;
}

/** L'utente del gettone, se c'è ed è valido; altrimenti 0. */
function appeal_access_user(): int
{
    $raw = (string)($_COOKIE[appeal_access_cookie_name()] ?? '');
    if (!preg_match('/^(\d{1,10})\.(\d{10})\.([a-f0-9]{64})$/', $raw, $m)) {
        return 0;
    }

    $userId = (int)$m[1];
    $expires = (int)$m[2];
    if ($userId <= 0 || $expires < time()) {
        return 0;
    }

    return hash_equals(appeal_access_sign($userId, $expires), $m[3]) ? $userId : 0;
}

/** Toglie il gettone (ban finito, account di nuovo libero). */
function appeal_access_clear(): void
{
    unset($_COOKIE[appeal_access_cookie_name()]);
    if (headers_sent()) {
        return;
    }
    setcookie(appeal_access_cookie_name(), '', [
        'expires' => time() - 3600,
        'path' => '/',
        'domain' => '',
        'secure' => !empty(session_get_cookie_params()['secure']),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}
