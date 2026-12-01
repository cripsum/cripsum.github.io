<?php
declare(strict_types=1);

/**
 * L'ossatura delle pagine d'accesso (vedi page.php): lingua e testi, quale
 * schermata mostrare, i pezzi di markup comuni, la risposta JSON.
 */

require_once __DIR__ . '/actions.php';

const CRIPSUM_AUTH_FLOW = true;

// ── Lingua e testi ──────────────────────────────────────────────────────────

/** La lingua della pagina; con un argomento la imposta. */
function authf_lang(?string $set = null): string
{
    static $lang = 'it';
    if ($set !== null) {
        $lang = $set === 'en' ? 'en' : 'it';
    }

    return $lang;
}

function authf_t(string $key, ...$args): string
{
    static $copy = null;
    $copy ??= require __DIR__ . '/copy.php';

    $text = (string)($copy[$key][authf_lang() === 'en' ? 1 : 0] ?? $key);

    return $args ? vsprintf($text, $args) : $text;
}

function authf_h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Testo con un'email (o un nome) in evidenza: il testo e' nostro, il valore si scappa. */
function authf_th(string $key, string $value): string
{
    return authf_t($key, '<b>' . authf_h($value) . '</b>');
}

function authf_url(string $path): string
{
    return '/' . authf_lang() . '/' . ltrim($path, '/');
}

/** La pagina che sta girando (accedi, registrati, ...); con un argomento la imposta. */
function authf_page(?string $set = null): string
{
    static $page = '';
    if ($set !== null) {
        $page = $set;
    }

    return $page;
}

/** Un ritorno salvato in sessione: assoluto com'e', altrimenti dentro la cartella della lingua. */
function authf_redirect_url(string $target): string
{
    if ($target === '') {
        return authf_url('home');
    }

    return $target[0] === '/' || preg_match('#^https?://#', $target) ? $target : authf_url($target);
}

function authf_take_redirect(): string
{
    $target = (string)($_SESSION['redirect_after_login'] ?? 'home');
    unset($_SESSION['redirect_after_login']);

    return authf_redirect_url($target);
}

// ── Quale schermata ─────────────────────────────────────────────────────────

/**
 * Cosa mostrare aprendo $page: ['screen' => [nome, dati]] oppure ['redirect'].
 * $result e' l'esito di un invio non riuscito, da ristampare nel modulo.
 */
function authf_start(mysqli $mysqli, string $page, ?array $result = null): array
{
    $logged = isLoggedIn();
    $home = ['redirect' => authf_url('home')];
    $data = [
        'fields' => $result['fields'] ?? [],
        'notice' => $result['notice'] ?? null,
        'old' => $result !== null ? $_POST : [],
        'note' => authf_take_note(),
    ];

    switch ($page) {
        case 'accedi':
        case 'registrati':
            if ($logged) {
                return $home;
            }
            // Da bio.cripsum.com («Prendilo»): dopo il primo accesso si torna li'.
            if (($_GET['da'] ?? '') === 'bio') {
                $_SESSION['redirect_after_login'] = cripsum_bio_url_on(is_string($_GET['host'] ?? null) ? $_GET['host'] : '', '/');
            }

            return ['screen' => ['entry', $data + ['tab' => $page === 'registrati' ? 'register' : 'login', 'message' => authf_take_login_message()]]];

        case 'verifica-email':
            return authf_start_verify($mysqli, $data, $logged);

        case 'conferma-registrazione':
            if ($logged) {
                return authf_welcome_or($home);
            }
            $pending = authf_google_pending();
            if (!$pending) {
                $_SESSION['login_message'] = authf_t('google_expired');

                return ['redirect' => authf_url('accedi'), 'allow_post' => true];
            }
            $suggested = $result === null ? auth_google_suggest_username($mysqli, (string)($pending['name'] ?? '')) : '';

            return ['screen' => ['google', $data + ['email' => (string)$pending['email'], 'suggested' => $suggested]]];

        case 'verifica-2fa':
            if ($logged) {
                return $home;
            }
            if (!authf_twofa_pending()) {
                return ['redirect' => authf_url('accedi'), 'allow_post' => true];
            }

            return ['screen' => ['twofa', $data + ['backup' => isset($_GET['backup']) || (($_POST['mode'] ?? '') === 'backup')]]];

        case 'confirm-google-password':
            if ($logged) {
                return $home;
            }
            $found = authf_gconfirm_pending($mysqli);
            if (!$found) {
                return ['redirect' => authf_url('accedi'), 'allow_post' => true];
            }

            return ['screen' => ['gconfirm', $data + ['user' => $found[1]]]];

        case 'password-dimenticata':
            if (isset($_GET['nuova'])) {
                unset($_SESSION['auth_forgot']);
            }
            $sent = $result === null ? authf_forgot_screen() : null;

            return ['screen' => $sent ? [$sent[0], $sent[1] + $data] : ['forgot', $data]];

        case 'reset_password':
            if ($result === null && time() - (int)($_SESSION['auth_reset_done'] ?? 0) < 600 && !isset($_GET['token'])) {
                return ['screen' => ['reset_done', []]];
            }
            $token = $_GET['token'] ?? ($_POST['token'] ?? '');
            $token = is_string($token) ? $token : '';
            $user = authf_reset_user($mysqli, $token);

            return ['screen' => $user ? ['reset', $data + ['token' => $token, 'user' => $user]] : ['reset_bad', $data]];

        case 'imposta_password':
            if (!$logged) {
                return ['redirect' => authf_url('accedi')];
            }
            if ($result === null && time() - (int)($_SESSION['auth_setpw_done'] ?? 0) < 600) {
                return ['screen' => ['setpw_done', []]];
            }
            $user = auth_get_user_by_id($mysqli, (int)$_SESSION['user_id']);
            if (!$user || !empty($user['password'])) {
                return ['redirect' => authf_url('impostazioni')];
            }

            return ['screen' => ['setpw', $data + ['user' => $user]]];
    }

    return $home;
}

function authf_start_verify(mysqli $mysqli, array $data, bool $logged): array
{
    if (is_string($_GET['token'] ?? null) && $_GET['token'] !== '' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        $opened = authf_open_verify_link($mysqli, trim($_GET['token']));

        return isset($opened['redirect']) ? $opened : ['screen' => [$opened['screen'][0], $opened['screen'][1] + $data]];
    }
    if ($logged) {
        return authf_welcome_or(['redirect' => authf_url('home')]);
    }

    $verified = $_SESSION['auth_verified'] ?? null;
    if (isset($_GET['esito']) && is_array($verified) && time() - (int)$verified['at'] < 600) {
        return ['screen' => ['verified', ['already' => !empty($verified['already'])]]];
    }

    if (isset($_GET['nuova'])) {
        auth_pending_clear();
        unset($_SESSION['auth_inbox'], $_SESSION['auth_inbox_failed']);
    }
    [$name, $screen] = authf_inbox_screen($mysqli);

    return ['screen' => [$name, $screen + $data]];
}

/** «Sei dentro» per mezz'ora dopo l'ingresso, poi la pagina porta altrove. */
function authf_welcome_or(array $else): array
{
    $welcome = $_SESSION['auth_welcome'] ?? null;

    return is_array($welcome) && time() - (int)$welcome['at'] < 1800 ? ['screen' => ['welcome', $welcome]] : $else;
}

function authf_take_login_message(): string
{
    $message = (string)($_SESSION['login_message'] ?? '');
    unset($_SESSION['login_message']);

    return $message;
}

function authf_take_note(): string
{
    $note = (string)($_SESSION['auth_note'] ?? '');
    unset($_SESSION['auth_note']);

    return $note;
}

/** L'azione di una pagina. */
function authf_run(mysqli $mysqli, string $page): array
{
    switch ($page) {
        case 'accedi':
            return authf_action_login($mysqli);
        case 'registrati':
            return authf_action_register($mysqli);
        case 'verifica-email':
            return authf_action_verify($mysqli);
        case 'conferma-registrazione':
            return authf_action_google($mysqli);
        case 'verifica-2fa':
            return authf_action_twofa($mysqli);
        case 'confirm-google-password':
            return authf_action_gconfirm($mysqli);
        case 'password-dimenticata':
            return authf_action_forgot($mysqli);
        case 'reset_password':
            return authf_action_reset($mysqli);
        case 'imposta_password':
            return authf_action_setpw($mysqli);
    }

    return authf_fail('error', [], authf_notice('error', 'error'));
}

// ── Risposta JSON ───────────────────────────────────────────────────────────

function authf_wants_json(): bool
{
    return str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
}

function authf_send_json(array $result): never
{
    $out = [
        'ok' => (bool)$result['ok'],
        'code' => (string)($result['code'] ?? ''),
        'fields' => (object)($result['fields'] ?? []),
        'notice' => isset($result['notice']) ? authf_notice_html($result['notice']) : '',
        'csrf' => csrf_token(),
        'captcha' => authf_captcha_passed(),
    ];
    foreach (['redirect', 'url', 'wait', 'note'] as $key) {
        if (isset($result[$key])) {
            $out[$key] = $result[$key];
        }
    }
    if (isset($result['screen'])) {
        [$screen, $data] = $result['screen'];
        $out['screen'] = $screen;
        $out['html'] = authf_card($screen, $data);
        $out['title'] = authf_title($screen);
    }

    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** Quello che serve a flow.js: testi e indirizzi. */
function authf_js_config(): string
{
    $keys = [
        'f_required', 'f_username_free', 'f_username_taken', 'f_username_reserved', 'f_username_invalid', 'f_email_invalid', 'f_email_typo',
        'f_pw_min', 'f_pw_max', 'f_pw_match', 'f_pw_nomatch', 'f_pw_notyet', 'f_terms', 'f_captcha', 'f_captcha_blocked',
        'strength', 'show_password', 'hide_password', 'wait_label', 'n_network_t', 'n_network', 'n_error_t', 'n_error', 'sending', 'username_hint',
        'title_login', 'title_register',
    ];
    $config = [
        'lang' => authf_lang(),
        't' => array_combine($keys, array_map('authf_t', $keys)),
        'nameCheck' => '/api/auth/nome.php',
        'titles' => ['login' => authf_title('entry', 'login'), 'register' => authf_title('entry', 'register')],
    ];

    return (string)json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
}

// ── Markup ──────────────────────────────────────────────────────────────────

function authf_title(string $screen, string $tab = ''): string
{
    $keys = [
        'inbox' => 'inbox', 'resend' => 'verify', 'link_bad' => 'verify', 'verified' => 'verify', 'welcome' => 'welcome', 'google' => 'google',
        'twofa' => 'twofa', 'gconfirm' => 'gconfirm', 'forgot' => 'forgot', 'forgot_sent' => 'inbox', 'reset' => 'reset', 'reset_bad' => 'reset',
        'reset_done' => 'reset', 'setpw' => 'setpw', 'setpw_done' => 'setpw',
    ];
    if ($screen === 'entry') {
        $key = $tab !== '' ? $tab : (authf_page() === 'registrati' ? 'register' : 'login');
    } else {
        $key = $keys[$screen] ?? 'login';
    }

    return 'Cripsum™ - ' . authf_t('title_' . $key);
}

/** L'interno della card per una schermata. $d sono i suoi dati. */
function authf_card(string $screen, array $d): string
{
    $file = __DIR__ . '/views/' . preg_replace('/[^a-z_]/', '', $screen) . '.php';
    $d += ['fields' => [], 'notice' => null, 'old' => [], 'note' => ''];
    ob_start();
    require $file;

    return (string)ob_get_clean();
}

function authf_notice_html(array $notice): string
{
    $icons = ['error' => 'fa-circle-xmark', 'warn' => 'fa-circle-exclamation', 'ok' => 'fa-circle-check', 'info' => 'fa-circle-info'];
    $tone = isset($icons[$notice['tone']]) ? $notice['tone'] : 'info';

    $html = '<div class="af-notice af-notice--' . $tone . '">'
        . '<i class="fa-solid ' . $icons[$tone] . '" aria-hidden="true"></i><div class="af-notice__body">';
    if ((string)($notice['title'] ?? '') !== '') {
        $html .= '<strong>' . authf_h($notice['title']) . '</strong>';
    }
    if ((string)($notice['html'] ?? '') !== '') {
        $html .= '<p>' . $notice['html'] . '</p>';
    }
    if (isset($notice['resend'])) {
        $html .= authf_resend_form('verifica-email', authf_t('inbox_resend_login'), (int)$notice['resend'], ['action' => 'resend']);
    }
    if (!empty($notice['google'])) {
        $html .= authf_google_button('google_login', true);
    }

    return $html . '</div></div>';
}

/** Lo spazio degli avvisi sopra un modulo: c'e' sempre, cosi' chi usa un lettore di schermo li sente arrivare. */
function authf_notice_slot(?array $notice): string
{
    return '<div class="af-notices" data-af-notice role="alert">' . ($notice ? authf_notice_html($notice) : '') . '</div>';
}

/**
 * Un campo. Opzioni: name, label, type, value, error, hint, auto, attrs
 * (altri attributi), top (html a destra dell'etichetta), after (html sotto).
 */
function authf_field(array $o): string
{
    $name = (string)$o['name'];
    $id = 'af-' . ($o['id'] ?? $name);
    $type = (string)($o['type'] ?? 'text');
    $error = $o['error'] ?? null;
    $bad = $error !== null;
    $text = $bad ? (string)$error : (string)($o['hint'] ?? '');

    $attrs = '';
    foreach (($o['attrs'] ?? []) + ['autocomplete' => (string)($o['auto'] ?? 'off')] as $key => $value) {
        if ($value !== false) {
            $attrs .= ' ' . $key . ($value === true ? '' : '="' . authf_h($value) . '"');
        }
    }

    $input = '<input class="af-control" id="' . $id . '" name="' . authf_h($name) . '" type="' . $type . '"'
        . ' value="' . authf_h($o['value'] ?? '') . '" aria-describedby="' . $id . '-msg"' . ($bad ? ' aria-invalid="true"' : '') . $attrs . '>';

    if ($type === 'password') {
        $side = '<button type="button" class="af-eye" data-af-eye aria-pressed="false" aria-label="' . authf_h(authf_t('show_password')) . '"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>';
    } else {
        $side = !empty($o['mark']) ? '<span class="af-mark" data-af-mark aria-hidden="true"></span>' : '';
    }

    return '<div class="af-field' . ($bad ? ' is-bad' : '') . '" data-field="' . authf_h($name) . '">'
        . '<div class="af-field__top"><label for="' . $id . '">' . authf_h($o['label']) . '</label>' . ($o['top'] ?? '') . '</div>'
        . '<div class="af-input">' . $input . $side . '</div>'
        . '<p class="af-msg" id="' . $id . '-msg" data-af-msg data-hint="' . authf_h($o['hint'] ?? '') . '" aria-live="polite">' . authf_h($text) . '</p>'
        . ($o['after'] ?? '')
        . '</div>';
}

/** Password nuova e ripetizione, con la lista dei requisiti e la robustezza. */
function authf_new_password(array $d, string $name, string $repeatName, string $label, string $idPrefix = ''): string
{
    $rules = '<ul class="af-rules" data-af-rules>'
        . '<li data-rule="min"><i class="fa-regular fa-circle" aria-hidden="true"></i>' . authf_h(authf_t('rule_length')) . '</li>'
        . '<li data-rule="max" hidden><i class="fa-regular fa-circle" aria-hidden="true"></i>' . authf_h(authf_t('rule_max')) . '</li>'
        . '</ul>'
        . '<div class="af-strength" data-af-strength hidden><span class="af-strength__bar" aria-hidden="true"><i></i><i></i><i></i><i></i></span><span class="af-strength__text" data-af-strength-text aria-live="polite"></span></div>';

    return authf_field([
        'name' => $name, 'id' => $idPrefix . $name, 'label' => $label, 'type' => 'password', 'auto' => 'new-password',
        'error' => $d['fields'][$name] ?? null, 'after' => $rules,
        'attrs' => ['required' => true, 'minlength' => '8', 'maxlength' => '200', 'data-af-new' => true, 'data-no-strength' => true],
    ]) . authf_field([
        'name' => $repeatName, 'id' => $idPrefix . $repeatName, 'label' => authf_t('repeat'), 'type' => 'password', 'auto' => 'new-password',
        'error' => $d['fields'][$repeatName] ?? null,
        'attrs' => ['required' => true, 'maxlength' => '200', 'data-af-repeat' => $name, 'data-no-strength' => true],
    ]);
}

/** Lo username, con il controllo mentre si scrive e l'anteprima dell'indirizzo. */
function authf_username_field(array $d, string $value, string $id = 'username'): string
{
    return authf_field([
        'name' => 'username', 'id' => $id, 'label' => authf_t('username'), 'value' => $value, 'auto' => 'username', 'mark' => true,
        'error' => $d['fields']['username'] ?? null, 'hint' => authf_t('username_hint'),
        'attrs' => ['required' => true, 'minlength' => '3', 'maxlength' => '20', 'pattern' => '[A-Za-z0-9_]{3,20}', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'data-af-username' => true],
        'after' => '<p class="af-preview" data-af-preview hidden>cripsum.com/u/<b></b></p>',
    ]);
}

function authf_terms(array $d, string $id): string
{
    $bad = isset($d['fields']['acceptTerms']);

    return '<div class="af-field af-field--check' . ($bad ? ' is-bad' : '') . '" data-field="acceptTerms">'
        . '<label class="af-check"><input type="checkbox" id="' . $id . '" name="acceptTerms" value="1" required aria-describedby="' . $id . '-msg"' . (isset($d['old']['acceptTerms']) ? ' checked' : '') . ($bad ? ' aria-invalid="true"' : '') . '>'
        . '<span>' . authf_t('terms_html', authf_h(authf_url('tos')), authf_h(authf_url('privacy'))) . '</span></label>'
        . '<p class="af-msg" id="' . $id . '-msg" data-af-msg aria-live="polite">' . authf_h($d['fields']['acceptTerms'] ?? '') . '</p></div>';
}

function authf_submit(string $label): string
{
    return '<button class="af-btn af-btn--primary" type="submit" data-af-submit><span>' . authf_h($label) . '</span></button>';
}

function authf_google_button(string $textKey = 'google', bool $small = false): string
{
    return '<a class="af-btn af-btn--outline' . ($small ? ' af-btn--sm' : '') . '" href="' . authf_h(authf_url('google_login')) . '" data-af-google>'
        . '<svg class="af-g" viewBox="0 0 48 48" width="18" height="18" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9 3.6l6.8-6.8C35.6 2.4 30.2 0 24 0 14.6 0 6.5 5.4 2.6 13.2l7.9 6.2C12.4 13.7 17.7 9.5 24 9.5z"/><path fill="#4285F4" d="M47 24.6c0-1.6-.1-3.1-.4-4.6H24v9h12.9a11 11 0 0 1-4.8 7.2l7.7 6c4.5-4.2 7.2-10.3 7.2-17.6z"/><path fill="#FBBC05" d="M10.5 28.6a14.5 14.5 0 0 1 0-9.2l-7.9-6.2a24 24 0 0 0 0 21.6z"/><path fill="#34A853" d="M24 48c6.5 0 11.9-2.1 15.9-5.8l-7.7-6c-2.2 1.5-4.9 2.3-8.2 2.3-6.3 0-11.6-4.2-13.5-9.9l-7.9 6.2C6.5 42.6 14.6 48 24 48z"/></svg>'
        . '<span>' . authf_h(authf_t($textKey)) . '</span></a>';
}

/** Un pulsante che manda un'email, con l'attesa prima di poterlo ripremere. */
function authf_resend_form(string $path, string $label, int $wait, array $hidden, string $note = ''): string
{
    $html = '<form class="af-resend" method="post" action="' . authf_h(authf_url($path)) . '" data-af-resend>' . csrf_field();
    foreach ($hidden as $key => $value) {
        $html .= '<input type="hidden" name="' . authf_h($key) . '" value="' . authf_h($value) . '">';
    }

    return $html . '<button class="af-btn af-btn--soft" type="submit" data-af-wait="' . max(0, $wait) . '" data-label="' . authf_h($label) . '"><span>' . authf_h($label) . '</span></button>'
        . '<p class="af-msg" data-af-msg aria-live="polite">' . authf_h($note) . '</p></form>';
}

function authf_heading(string $title, string $html = '', string $icon = '', string $tone = ''): string
{
    return ($icon !== '' ? '<span class="af-icon' . ($tone !== '' ? ' af-icon--' . $tone : '') . '" aria-hidden="true"><i class="' . $icon . '"></i></span>' : '')
        . '<h1 class="af-title" tabindex="-1" data-af-title>' . authf_h($title) . '</h1>'
        . ($html !== '' ? '<p class="af-sub">' . $html . '</p>' : '');
}

/** Le caselle di posta piu' comuni: [nome, indirizzo]. Prima quella dell'email, se si riconosce. */
function authf_mail_providers(string $email): array
{
    $providers = [
        'gmail' => ['Gmail', 'https://mail.google.com/mail/'],
        'outlook' => ['Outlook', 'https://outlook.live.com/mail/'],
        'yahoo' => ['Yahoo', 'https://mail.yahoo.com/'],
        'icloud' => ['iCloud', 'https://www.icloud.com/mail'],
    ];
    $domain = mb_strtolower((string)substr((string)strrchr($email, '@'), 1), 'UTF-8');
    $mine = null;
    if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
        $mine = 'gmail';
    } elseif (preg_match('/^(outlook|hotmail|live|msn)\.[a-z.]+$/', $domain)) {
        $mine = 'outlook';
    } elseif (preg_match('/^(yahoo|ymail)\.[a-z.]+$/', $domain)) {
        $mine = 'yahoo';
    } elseif (in_array($domain, ['icloud.com', 'me.com', 'mac.com'], true)) {
        $mine = 'icloud';
    }

    $extra = [
        'libero.it' => ['Libero Mail', 'https://login.libero.it/'],
        'virgilio.it' => ['Virgilio Mail', 'https://login.virgilio.it/'],
        'tiscali.it' => ['Tiscali Mail', 'https://mail.tiscali.it/'],
        'proton.me' => ['Proton Mail', 'https://mail.proton.me/'],
        'protonmail.com' => ['Proton Mail', 'https://mail.proton.me/'],
    ];
    $main = $mine !== null ? $providers[$mine] : ($extra[$domain] ?? null);
    if ($mine !== null) {
        unset($providers[$mine]);
    }

    return ['main' => $main, 'others' => array_values($providers)];
}
