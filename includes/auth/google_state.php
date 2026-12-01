<?php
declare(strict_types=1);

/**
 * Lo state del login con Google: un valore casuale che parte con chi clicca
 * «Continua con Google» e deve tornare nello stesso browser. Senza, un link
 * preparato col codice di un altro account farebbe entrare li' chi lo apre.
 *
 * In sessione sta solo l'hash, vale dieci minuti e una volta sola. Se ne
 * tengono alcuni insieme: chi apre il login in due schede puo' finire con
 * quella che vuole.
 */

const AUTH_GOOGLE_STATE_TTL = 600;
const AUTH_GOOGLE_STATE_MAX = 5;

/** Gli state ancora validi della sessione: [hash => quando e' partito]. */
function auth_google_states(): array
{
    $states = is_array($_SESSION['google_oauth_states'] ?? null) ? $_SESSION['google_oauth_states'] : [];

    return array_filter($states, static fn($at): bool => is_int($at) && time() - $at <= AUTH_GOOGLE_STATE_TTL);
}

/** Uno state nuovo da mandare a Google. */
function auth_google_state_issue(): string
{
    $state = bin2hex(random_bytes(32));
    $states = auth_google_states();
    $states[hash('sha256', $state)] = time();
    $_SESSION['google_oauth_states'] = array_slice($states, -AUTH_GOOGLE_STATE_MAX, null, true);

    return $state;
}

/** Lo state tornato da Google e' di questo browser? In ogni caso non vale piu'. */
function auth_google_state_take($state): bool
{
    $states = auth_google_states();
    $hash = is_string($state) && preg_match('/^[a-f0-9]{64}$/D', $state) ? hash('sha256', $state) : '';
    $ok = $hash !== '' && isset($states[$hash]);
    unset($states[$hash]);
    $_SESSION['google_oauth_states'] = $states;

    return $ok;
}
