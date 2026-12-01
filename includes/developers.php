<?php
declare(strict_types=1);

/**
 * Impostazioni, Sviluppatori: i testi, i dati e l'HTML della scheda. La
 * disegnano le Impostazioni e, dopo ogni modifica, api/developers.php.
 */

require_once __DIR__ . '/api/tokens.php';
require_once __DIR__ . '/account_data_helpers.php';

/** I testi della scheda. */
function dev_t(string $key, string $lang): string
{
    static $copy = null;
    $copy ??= [
        'tab' => ['Sviluppatori', 'Developers'],
        'docs' => ['Documentazione delle API', 'API documentation'],
        'not_ready' => ['Chiavi e app non sono ancora attive su questo sito.', 'Keys and apps are not active on this site yet.'],

        'privacy_h' => ['Statistiche nelle API pubbliche', 'Stats in the public API'],
        'privacy_p' => ['Siti e bot possono leggere le tue statistiche di gioco, se il profilo è visibile a tutti. Il tuo saldo resta tuo: esce solo nelle classifiche, se ci sei.', 'Sites and bots can read your game stats, if your profile is public. Your balance stays yours: it only shows in leaderboards, if you are in them.'],
        'privacy_private' => ['Il tuo profilo non è visibile a tutti, quindi adesso non esce niente comunque.', 'Your profile is not public, so nothing is shared right now anyway.'],
        'privacy_on' => ['Ora siti e bot possono leggere le tue statistiche. Ci vuole fino a un minuto.', 'Sites and bots can now read your stats. It takes up to a minute.'],
        'privacy_off' => ['Le tue statistiche non escono più dalle API. Ci vuole fino a un minuto.', 'Your stats no longer leave through the API. It takes up to a minute.'],

        'keys_h' => ['Chiavi personali', 'Personal keys'],
        'keys_p' => ['Per collegare il tuo account al tuo sito, a un portfolio o a un overlay.', 'To connect your account to your site, a portfolio or an overlay.'],
        'key_new' => ['Nuova chiave', 'New key'],
        'key_name_l' => ['Nome', 'Name'],
        'key_name_ph' => ['Overlay di Twitch', 'Twitch overlay'],
        'key_expiry' => ['Scade', 'Expires'],
        'exp_30d' => ['Tra 30 giorni', 'In 30 days'],
        'exp_1y' => ['Tra un anno', 'In a year'],
        'exp_never' => ['Mai', 'Never'],
        'key_create' => ['Crea chiave', 'Create key'],
        'revoke' => ['Revoca', 'Revoke'],
        'revoke_q' => ['Revocare questa chiave? Chi la usa smette subito di leggere i tuoi dati.', 'Revoke this key? Whoever uses it stops reading your data right away.'],
        'key_revoked' => ['Chiave revocata.', 'Key revoked.'],
        'created' => ['Creata il %s', 'Created on %s'],
        'used_never' => ['mai usata', 'never used'],
        'used' => ['usata %s', 'used %s'],
        'expires' => ['scade il %s', 'expires on %s'],

        'once_h' => ['Copiala adesso', 'Copy it now'],
        'once_h_app' => ['Copiali adesso', 'Copy them now'],
        'once_p_app' => ['Il segreto dopo non si può più vedere. Sul database c\'è solo la sua impronta.', 'You cannot see the secret again. The database only keeps its fingerprint.'],
        'once_h_public' => ['App creata', 'App created'],
        'once_public' => ['Il client id non è un segreto: lo ritrovi sempre in questa scheda.', 'The client id is not a secret: you always find it in this tab.'],
        'once_p' => ['Dopo non si può più vedere. Sul database c\'è solo la sua impronta.', 'You cannot see it again. The database only keeps its fingerprint.'],
        'once_key' => ['Chi ha questa chiave legge i dati che hai scelto. Non metterla nel codice di una pagina pubblica: per quello usa «Collega con Cripsum».', 'Whoever has this key reads the data you chose. Do not put it in the code of a public page: use "Connect with Cripsum" for that.'],
        'once_secret' => ['Il segreto va solo sul tuo server, mai nel codice di una pagina.', 'The secret belongs on your server only, never in page code.'],
        'client_id' => ['Client id', 'Client id'],
        'secret' => ['Segreto', 'Secret'],
        'done' => ['Fatto', 'Done'],
        'copy' => ['Copia', 'Copy'],
        'copied' => ['Copiato', 'Copied'],
        'cancel' => ['Annulla', 'Cancel'],
        'close' => ['Chiudi', 'Close'],

        'grants_h' => ['App collegate', 'Connected apps'],
        'grants_p' => ['Siti che hai collegato con «Collega con Cripsum».', 'Sites you connected with "Connect with Cripsum".'],
        'grants_empty' => ['Nessuna app collegata.', 'No connected apps.'],
        'grant_at' => ['Collegata il %s', 'Connected on %s'],
        'grant_off' => ['Scollega', 'Disconnect'],
        'grant_q' => ['Scollegare questa app? Non potrà più leggere i tuoi dati.', 'Disconnect this app? It will no longer read your data.'],
        'grant_gone' => ['App scollegata.', 'App disconnected.'],
        'suspended' => ['sospesa', 'suspended'],

        'apps_h' => ['Le tue app', 'Your apps'],
        'apps_p' => ['Crea un\'app per mettere «Collega con Cripsum» sul tuo sito.', 'Create an app to put "Connect with Cripsum" on your site.'],
        'app_new' => ['Nuova app', 'New app'],
        'app_edit' => ['Modifica app', 'Edit app'],
        'edit' => ['Modifica', 'Edit'],
        'app_name_l' => ['Nome', 'Name'],
        'app_desc_l' => ['Descrizione (facoltativa)', 'Description (optional)'],
        'app_home_l' => ['Sito (facoltativo)', 'Website (optional)'],
        'app_uris_l' => ['Indirizzi di ritorno, uno per riga', 'Return addresses, one per line'],
        'app_uris_h' => ['Devono essere identici a quelli che manda il tuo sito. https, oppure http su localhost.', 'They must be identical to the ones your site sends. https, or http on localhost.'],
        'app_type_l' => ['Che app è', 'What kind of app'],
        'app_public' => ['Pubblica', 'Public'],
        'app_public_p' => ['Pagina o app senza server. Niente segreto.', 'Page or app without a server. No secret.'],
        'app_conf' => ['Riservata', 'Confidential'],
        'app_conf_p' => ['Hai un server che tiene un segreto.', 'You have a server that keeps a secret.'],
        'app_create' => ['Crea app', 'Create app'],
        'app_save' => ['Salva', 'Save'],
        'app_saved' => ['App salvata.', 'App saved.'],
        'app_delete' => ['Elimina app', 'Delete app'],
        'app_delete_q' => ['Eliminare questa app? Si scollega da tutti e non si può annullare.', 'Delete this app? It disconnects from everyone and cannot be undone.'],
        'app_deleted' => ['App eliminata.', 'App deleted.'],
        'app_secret_new' => ['Nuovo segreto', 'New secret'],
        'app_secret_q' => ['Fare un segreto nuovo? Quello di adesso smette subito di funzionare.', 'Create a new secret? The current one stops working right away.'],
        'app_users_0' => ['nessuno collegato', 'nobody connected'],
        'app_users_1' => ['1 persona collegata', '1 person connected'],
        'app_users_n' => ['%d persone collegate', '%d people connected'],
        'app_verified' => ['verificata', 'verified'],
        'app_unverified' => ['non verificata', 'not verified'],

        'confirm_h' => ['Conferma che sei tu', 'Confirm it is you'],
        'l_password' => ['La tua password', 'Your password'],
        'l_code' => ['Codice 2FA', '2FA code'],
        'l_username' => ['Scrivi il tuo username', 'Type your username'],

        'e_csrf' => ['Sessione scaduta. Aggiorna la pagina.', 'Session expired. Refresh the page.'],
        'e_rate' => ['Troppe richieste. Riprova tra poco.', 'Too many requests. Try again shortly.'],
        'e_invalid' => ['Qualcosa non torna. Aggiorna la pagina e riprova.', 'Something is off. Refresh the page and try again.'],
        'e_error' => ['Non è andata. Riprova.', 'That did not work. Try again.'],
        'e_key_name' => ['Dai un nome alla chiave, al massimo 40 caratteri.', 'Give the key a name, up to 40 characters.'],
        'e_key_max' => ['Hai già 10 chiavi. Revocane una.', 'You already have 10 keys. Revoke one.'],
        'e_app_name' => ['Il nome deve avere da 3 a 40 caratteri.', 'The name needs 3 to 40 characters.'],
        'e_app_name_cripsum' => ['Il nome non può contenere «Cripsum».', 'The name cannot contain "Cripsum".'],
        'e_app_name_taken' => ['C\'è già un\'app con un nome così.', 'There is already an app with a name like this.'],
        'e_app_description' => ['Descrizione troppo lunga: al massimo 300 caratteri.', 'Description too long: up to 300 characters.'],
        'e_app_homepage' => ['Il sito deve essere un indirizzo https, e non di Cripsum.', 'The website must be an https address, and not a Cripsum one.'],
        'e_app_redirect' => ['Controlla gli indirizzi di ritorno: da 1 a 10, https (o http su localhost), senza # e senza jolly.', 'Check the return addresses: 1 to 10, https (or http on localhost), without # and wildcards.'],
        'e_app_max' => ['Hai già 5 app.', 'You already have 5 apps.'],
        'e_app_email' => ['Per creare un\'app devi prima verificare l\'email.', 'Verify your email first to create an app.'],
        'e_app_age' => ['Il tuo account deve avere almeno 7 giorni.', 'Your account must be at least 7 days old.'],
        'e_app_standing' => ['Con un provvedimento attivo non puoi creare app.', 'You cannot create apps while a moderation action is active.'],

        'r_none' => ['Account non trovato.', 'Account not found.'],
    ];

    return $copy[$key][$lang === 'en' ? 1 : 0] ?? $key;
}

/** I messaggi di account_reauthenticate, che sono solo in italiano. */
function dev_reauth_message(string $message, string $lang): string
{
    if ($lang !== 'en') {
        return $message;
    }

    return [
        'Account non trovato.' => 'Account not found.',
        'Troppi tentativi. Riprova tra qualche minuto.' => 'Too many attempts. Try again in a few minutes.',
        'Inserisci la tua password per continuare.' => 'Enter your password to continue.',
        'Password non corretta.' => 'Wrong password.',
        'Inserisci anche il codice 2FA.' => 'Enter your 2FA code too.',
        'Codice 2FA non valido.' => 'Invalid 2FA code.',
        'Inserisci il codice 2FA per continuare.' => 'Enter your 2FA code to continue.',
        'Scrivi esattamente il tuo username per confermare.' => 'Type your exact username to confirm.',
    ][$message] ?? $message;
}

function dev_date(?string $value, string $lang): string
{
    $ts = $value ? strtotime($value) : false;
    if (!$ts) {
        return '';
    }
    $months = $lang === 'en'
        ? ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
        : ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];
    $month = $months[(int)date('n', $ts) - 1];
    $year = date('Y', $ts) === date('Y') ? '' : ($lang === 'en' ? ', ' : ' ') . date('Y', $ts);

    return $lang === 'en' ? $month . ' ' . date('j', $ts) . $year : date('j', $ts) . ' ' . $month . $year;
}

/** «5 minuti fa», «ieri», una data. */
function dev_ago(?string $value, string $lang): string
{
    $ts = $value ? strtotime($value) : false;
    if (!$ts) {
        return '';
    }
    $en = $lang === 'en';
    $s = max(0, time() - $ts);
    if ($s < 120) {
        return $en ? 'just now' : 'adesso';
    }
    if ($s < 3600) {
        return $en ? intdiv($s, 60) . ' minutes ago' : intdiv($s, 60) . ' minuti fa';
    }
    if ($s < 86400) {
        $h = intdiv($s, 3600);

        return $en ? $h . ($h === 1 ? ' hour ago' : ' hours ago') : ($h === 1 ? 'un\'ora fa' : $h . ' ore fa');
    }
    if ($s < 172800) {
        return $en ? 'yesterday' : 'ieri';
    }

    return ($en ? 'on ' : 'il ') . dev_date($value, $lang);
}

function dev_scope_tags(string $stored, string $lang): string
{
    $out = '';
    foreach (api_scopes_list($stored) as $scope) {
        $out .= '<span class="dev-tag">' . auth_h(API_SCOPES[$scope][$lang === 'en' ? 1 : 0]) . '</span>';
    }

    return '<div class="dev-tags">' . $out . '</div>';
}

/** Vero se le statistiche dell'utente escono nelle API (null: manca la migration). */
function dev_stats_public(mysqli $mysqli, int $userId): ?bool
{
    if (!auth_column_exists($mysqli, 'utenti', 'api_stats_public')) {
        return null;
    }

    return api_value('SELECT api_stats_public FROM utenti WHERE id = ?', 'i', [$userId]) === 1;
}

/** Tutta la scheda, senza le finestre. */
function dev_panel_html(mysqli $mysqli, int $userId, string $lang): string
{
    $t = static fn(string $k): string => auth_h(dev_t($k, $lang));
    $ready = api_tokens_ready();
    $stats = dev_stats_public($mysqli, $userId);
    $user = api_row('SELECT profile_visibility FROM utenti WHERE id = ?', 'i', [$userId]) ?? [];
    ob_start();
    ?>
    <article class="settings-panel auth-reveal is-visible">
        <label class="dev-switch">
            <span class="dev-switch__text">
                <strong><?= $t('privacy_h') ?></strong>
                <span><?= $t('privacy_p') ?><?php if (($user['profile_visibility'] ?? 'public') !== 'public'): ?> <?= $t('privacy_private') ?><?php endif; ?></span>
            </span>
            <input type="checkbox" role="switch" data-dev-privacy<?= $stats ? ' checked' : '' ?><?= $stats === null ? ' disabled' : '' ?>>
        </label>
    </article>

    <?php if (!$ready): ?>
        <article class="settings-panel auth-reveal is-visible"><p class="dev-empty"><?= $t('not_ready') ?></p></article>
    <?php else: ?>
        <?php $keys = api_keys_list($userId); ?>
        <article class="settings-panel auth-reveal is-visible">
            <div class="dev-head">
                <div><h2><?= $t('keys_h') ?></h2><p><?= $t('keys_p') ?></p></div>
                <button class="auth-btn auth-btn--soft" type="button" data-dev-open="key"><?= $t('key_new') ?></button>
            </div>
            <?php foreach ($keys as $k): ?>
                <div class="dev-row">
                    <div class="dev-row__main">
                        <p class="dev-row__title"><strong><?= auth_h($k['name']) ?></strong> <code>csk_<?= auth_h($k['prefix']) ?>…</code></p>
                        <p class="dev-row__meta"><?= auth_h(sprintf(dev_t('created', $lang), dev_date($k['created_at'], $lang))) ?>, <?= auth_h($k['last_used_at'] ? sprintf(dev_t('used', $lang), dev_ago($k['last_used_at'], $lang)) : dev_t('used_never', $lang)) ?><?= $k['expires_at'] ? ', ' . auth_h(sprintf(dev_t('expires', $lang), dev_date($k['expires_at'], $lang))) : '' ?></p>
                        <?= dev_scope_tags((string)$k['scopes'], $lang) ?>
                    </div>
                    <button class="auth-btn auth-btn--danger" type="button" data-dev-act="key_revoke" data-id="<?= (int)$k['id'] ?>" data-ask="<?= $t('revoke_q') ?>"><?= $t('revoke') ?></button>
                </div>
            <?php endforeach; ?>
        </article>

        <?php $grants = api_grants_list($userId); ?>
        <article class="settings-panel auth-reveal is-visible">
            <div class="dev-head"><div><h2><?= $t('grants_h') ?></h2><p><?= $t('grants_p') ?></p></div></div>
            <?php if (!$grants): ?><p class="dev-empty"><?= $t('grants_empty') ?></p><?php endif; ?>
            <?php foreach ($grants as $g): ?>
                <?php $uris = (array)json_decode((string)$g['redirect_uris'], true); ?>
                <div class="dev-row">
                    <div class="dev-row__main">
                        <p class="dev-row__title"><strong><?= auth_h($g['name']) ?></strong> <code><?= auth_h(api_host((string)($g['homepage'] ?: ($uris[0] ?? '')))) ?></code></p>
                        <p class="dev-row__meta"><?= auth_h(sprintf(dev_t('grant_at', $lang), dev_date($g['created_at'], $lang))) ?>, <?= auth_h($g['last_used_at'] ? sprintf(dev_t('used', $lang), dev_ago($g['last_used_at'], $lang)) : dev_t('used_never', $lang)) ?><?= $g['status'] === 'suspended' ? ', ' . $t('suspended') : '' ?></p>
                        <?= dev_scope_tags((string)$g['scopes'], $lang) ?>
                    </div>
                    <button class="auth-btn auth-btn--danger" type="button" data-dev-act="grant_revoke" data-id="<?= (int)$g['id'] ?>" data-ask="<?= $t('grant_q') ?>"><?= $t('grant_off') ?></button>
                </div>
            <?php endforeach; ?>
        </article>

        <?php $apps = api_apps_list($userId); ?>
        <article class="settings-panel auth-reveal is-visible">
            <div class="dev-head">
                <div><h2><?= $t('apps_h') ?></h2><p><?= $t('apps_p') ?></p></div>
                <button class="auth-btn auth-btn--soft" type="button" data-dev-open="app"><?= $t('app_new') ?></button>
            </div>
            <?php foreach ($apps as $a): ?>
                <?php $n = (int)$a['users']; ?>
                <div class="dev-row">
                    <div class="dev-row__main">
                        <p class="dev-row__title"><strong><?= auth_h($a['name']) ?></strong> <code><?= auth_h($a['client_id']) ?></code></p>
                        <p class="dev-row__meta"><?= $a['type'] === 'confidential' ? $t('app_conf') : $t('app_public') ?>, <?= (int)$a['verified'] === 1 ? $t('app_verified') : $t('app_unverified') ?><?= $a['status'] === 'suspended' ? ', ' . $t('suspended') : '' ?>, <?= auth_h($n === 0 ? dev_t('app_users_0', $lang) : ($n === 1 ? dev_t('app_users_1', $lang) : sprintf(dev_t('app_users_n', $lang), $n))) ?></p>
                    </div>
                    <button class="auth-btn" type="button" data-dev-open="app" data-app="<?= auth_h((string)json_encode(['id' => (int)$a['id'], 'name' => $a['name'], 'description' => $a['description'], 'homepage' => $a['homepage'], 'redirect_uris' => implode("\n", $a['redirect_uris']), 'type' => $a['type']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"><?= $t('edit') ?></button>
                </div>
            <?php endforeach; ?>
        </article>
        <p class="dev-foot"><a href="/<?= $lang === 'en' ? 'en' : 'it' ?>/api-docs"><?= $t('docs') ?></a></p>
    <?php endif; ?>
    <?php

    return (string)ob_get_clean();
}
