<?php
declare(strict_types=1);

/**
 * L'elenco delle sezioni delle impostazioni: da qui nascono il menu, la
 * ricerca e le ancore. Le schede sono in sections.php.
 */

/** I gruppi del menu, nell'ordine in cui si vedono. */
const SETTINGS_GROUPS = [
    'g_account' => ['account', 'devices', 'standing'],
    'g_preferences' => ['notifications', 'privacy', 'connections'],
    'g_activity' => ['wallet', 'rewind'],
    'g_advanced' => ['developers', 'data'],
];

/**
 * Icona di ogni sezione; il titolo e' la chiave sec_<id> di copy.php. `lazy`: la scheda si chiede ad api/settings.php la
 * prima volta che si apre, perche' legge parecchio (i dispositivi cercano
 * anche la posizione degli indirizzi IP).
 */
const SETTINGS_SECTIONS = [
    'account' => ['icon' => 'fa-solid fa-user-shield'],
    'devices' => ['icon' => 'fa-solid fa-laptop', 'lazy' => true],
    'standing' => ['icon' => 'fa-solid fa-heart-pulse'],
    'notifications' => ['icon' => 'fa-solid fa-bell'],
    'privacy' => ['icon' => 'fa-solid fa-user-lock'],
    'connections' => ['icon' => 'fa-solid fa-link'],
    'wallet' => ['icon' => 'fa-solid fa-coins', 'lazy' => true],
    'rewind' => ['icon' => 'fa-solid fa-clock-rotate-left'],
    'developers' => ['icon' => 'fa-solid fa-code', 'lazy' => true],
    'data' => ['icon' => 'fa-solid fa-box-archive'],
];

/**
 * Le ancore che aprono un punto preciso: [sezione, riquadro #settings-<…>].
 * Comprendono quelle di prima del rifacimento, che stanno nelle email gia'
 * inviate, nei messaggi di Poppy, nello shop e nelle pagine delle API: non
 * vanno tolte.
 */
const SETTINGS_ANCHORS = [
    'profile' => ['account', 'profile'],
    'email' => ['account', 'email'],
    'password' => ['account', 'password'],
    'twofa' => ['account', 'twofa'],
    'security' => ['account', 'twofa'],
    'codes' => ['account', 'codes'],
    'blocked' => ['privacy', 'blocked'],
    'messages' => ['privacy', 'messages'],
    'adult' => ['privacy', 'adult'],
    'nsfw' => ['privacy', 'adult'],
    'stato-account' => ['standing', ''],
    'account-standing' => ['standing', ''],
    'portafoglio' => ['wallet', ''],
    'movimenti' => ['wallet', ''],
    'export' => ['data', 'data'],
    'delete' => ['data', 'delete'],
    'purge' => ['rewind', 'purge'],
];

/** Le voci della ricerca: testo (copy.php) => [ancora, altre parole con cui cercarla]. */
const SETTINGS_SEARCH = [
    'f_profile' => ['profile', 'foto avatar nome bio immagine photo picture name'],
    'f_email' => ['email', 'posta indirizzo mail address'],
    'f_password' => ['password', 'cambia accesso login change'],
    'f_twofa' => ['twofa', '2fa due fattori authenticator codice sicurezza two factor security'],
    'f_codes' => ['twofa', 'backup codici riserva recupero recovery'],
    'f_devices' => ['devices', 'sessioni computer telefono esci ovunque ip posizione sessions phone logout sign out'],
    'f_standing' => ['standing', 'ban warn mute avvisi ricorso sospensione appeal warning'],
    'f_notif' => ['notifications', 'avvisi campanella banner wishlist promemoria alerts reminder'],
    'f_notif_mail' => ['notifications', 'newsletter disiscriviti spegni mail unsubscribe'],
    'f_poppy' => ['notifications', 'discord bot messaggi privati dm'],
    'f_privacy' => ['messages', 'amici scrivere richieste conferme lettura spunte sta scrivendo friends receipts typing'],
    'pv_calls' => ['messages', 'chiamate chiamare telefono voce vocale squillo call calls phone voice ring'],
    'f_blocked' => ['blocked', 'blocca sblocca block unblock'],
    'f_adult' => ['adult', 'nsfw goonland 18 maggiorenne porno adult'],
    'f_discord' => ['connections', 'collega scollega nome avatar link unlink'],
    'f_wallet' => ['wallet', 'godos shards frammenti soldi movimenti saldo storico money balance history'],
    'f_rewind' => ['rewind', 'statistiche tempo tracciamento stats tracking'],
    'f_purge' => ['purge', 'cancella azzera statistiche rewind delete reset stats'],
    'f_api' => ['developers', 'chiavi token app oauth keys sviluppatori'],
    'f_export' => ['export', 'scarica copia gdpr archivio download'],
    'f_delete' => ['delete', 'cancella chiudi rimuovi close remove'],
];

/** Dove porta un'ancora: [sezione, riquadro], o null se non esiste. */
function settings_anchor_target(string $anchor): ?array
{
    return isset(SETTINGS_SECTIONS[$anchor]) ? [$anchor, ''] : (SETTINGS_ANCHORS[$anchor] ?? null);
}

/** Quello che serve a settings.js: ancore, ricerca e testi. */
function settings_js_config(array $flash): string
{
    $search = [];
    foreach (array_keys(SETTINGS_SECTIONS) as $id) {
        $search[] = ['label' => settings_t('sec_' . $id), 'in' => '', 'to' => $id, 'words' => ''];
    }
    foreach (SETTINGS_SEARCH as $key => [$anchor, $words]) {
        $section = settings_anchor_target($anchor)[0];
        $search[] = ['label' => settings_t($key), 'in' => settings_t('sec_' . $section), 'to' => $anchor, 'words' => $words];
    }
    foreach ($search as &$item) {
        $item['icon'] = SETTINGS_SECTIONS[settings_anchor_target($item['to'])[0]]['icon'];
    }
    unset($item);

    $text = [];
    foreach (['no_results', 'load_error', 'retry', 'cancel', 'confirm', 'close', 'password_show', 'password_hide', 'm_network', 'required', 'required_check', 'm_email_invalid', 'm_pw_match', 'password_hint', 'copy', 'copied', 'copy_failed', 'download', 'codes_show', 'codes_show_p', 'codes_done', 'codes_file'] as $key) {
        $text[$key] = settings_t($key);
    }

    return (string)json_encode([
        'lang' => settings_lang(),
        'title' => settings_t('title_page'),
        'anchors' => SETTINGS_ANCHORS,
        'search' => $search,
        'text' => $text,
        'flash' => $flash ? array_intersect_key($flash, ['ok' => 1, 'message' => 1, 'action' => 1, 'codes' => 1]) : null,
        'csrf' => csrf_token(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE);
}
