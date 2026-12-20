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
        'key_reads' => ['Cosa può leggere', 'What it can read'],
        'key_expiry' => ['Scade', 'Expires'],
        'exp_30d' => ['Tra 30 giorni', 'In 30 days'],
        'exp_1y' => ['Tra un anno', 'In a year'],
        'exp_never' => ['Mai', 'Never'],
        'key_create' => ['Crea chiave', 'Create key'],
        'revoke' => ['Revoca', 'Revoke'],
        'revoke_q' => ['Revocare questa chiave? Chi la usa smette subito di leggere i tuoi dati.', 'Revoke this key? Whoever uses it stops reading your data right away.'],
        'key_revoked' => ['Chiave revocata.', 'Key revoked.'],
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

        'grants_h' => ['App collegate', 'Connected apps'],
        'grants_p' => ['Siti che hai collegato con «Collega con Cripsum».', 'Sites you connected with "Connect with Cripsum".'],
        'grants_empty' => ['Nessuna app collegata.', 'No connected apps.'],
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
    ];

    return $copy[$key][$lang === 'en' ? 1 : 0] ?? $key;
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

/** I nomi dei permessi, separati da virgole. */
function dev_scope_names(string $stored, string $lang): string
{
    return implode(', ', array_map(static fn(string $scope): string => API_SCOPES[$scope][$lang === 'en' ? 1 : 0], api_scopes_list($stored)));
}

/** Vero se le statistiche dell'utente escono nelle API (null: manca la migration). */
function dev_stats_public(mysqli $mysqli, int $userId): ?bool
{
    if (!auth_column_exists($mysqli, 'utenti', 'api_stats_public')) {
        return null;
    }

    return api_value('SELECT api_stats_public FROM utenti WHERE id = ?', 'i', [$userId]) === 1;
}

/**
 * La scheda Sviluppatori, finestre comprese. La mostrano le Impostazioni e la
 * rimanda api/developers.php dopo ogni modifica. Righe e finestre sono quelle
 * di includes/settings/rows.php; le azioni vanno ad api/developers.php.
 */
function dev_panel_html(mysqli $mysqli, array $user): string
{
    require_once __DIR__ . '/settings/core.php';
    require_once __DIR__ . '/settings/rows.php';

    $lang = settings_lang();
    $userId = (int)$user['id'];
    $t = static fn(string $key, string|int ...$args): string => $args ? vsprintf(dev_t($key, $lang), $args) : dev_t($key, $lang);
    $url = '/api/developers.php';
    $used = static fn(?string $when): string => $when ? $t('used', dev_ago($when, $lang)) : $t('used_never');
    $button = static fn(string $label, array $do, string $ask, string $class = 'nx-btn--danger'): string
        => '<button class="nx-btn ' . $class . ' nx-btn--sm" type="button" data-st-url="' . $url . '"' . st_attrs(st_do($do, ['title' => $ask, 'ok' => $label, 'danger' => true])) . '>' . auth_h($label) . '</button>';

    $public = dev_stats_public($mysqli, $userId);
    $visibility = api_row('SELECT profile_visibility FROM utenti WHERE id = ?', 'i', [$userId])['profile_visibility'] ?? 'public';
    $html = st_block('', [st_switch_row([
        'title' => $t('privacy_h'),
        'note' => $t('privacy_p') . ($visibility !== 'public' ? ' ' . $t('privacy_private') : ''),
        'on' => (bool)$public,
        'save' => ['action' => 'privacy'],
        'attrs' => ['data-st-url' => $url, 'disabled' => $public === null],
    ])]);

    $docs = st_block('', [st_row(['title' => $t('docs'), 'icon' => 'fa-solid fa-book', 'href' => '/' . $lang . '/api-docs'])]);
    if (!api_tokens_ready()) {
        return $html . '<p class="st-empty">' . auth_h($t('not_ready')) . '</p>' . $docs;
    }

    // ── Chiavi personali ────────────────────────────────────────────────
    $rows = [];
    foreach (api_keys_list($userId) as $key) {
        $facts = [$used($key['last_used_at']), $key['expires_at'] ? $t('expires', dev_date($key['expires_at'], $lang)) : '', dev_scope_names((string)$key['scopes'], $lang)];
        $rows[] = st_row([
            'title' => (string)$key['name'],
            'note' => 'csk_' . $key['prefix'] . '…, ' . implode(', ', array_filter($facts)),
            'end' => $button($t('revoke'), ['action' => 'key_revoke', 'id' => (int)$key['id']], $t('revoke_q')),
        ]);
    }
    $rows[] = st_row(['title' => $t('key_new'), 'icon' => 'fa-solid fa-plus', 'open' => 'key']);
    $html .= st_block($t('keys_h'), $rows, $t('keys_p'));

    $scopes = [];
    foreach (API_SCOPES as $scope => $info) {
        $first = $scope === 'profile:read';
        $scopes[] = st_check('scopes[]', $info[$lang === 'en' ? 1 : 0], ['value' => $scope, 'note' => $info[$lang === 'en' ? 3 : 2], 'checked' => $first, 'disabled' => $first]);
    }
    $html .= st_dialog('key', [
        'title' => $t('key_new'),
        'action' => 'key_create',
        'url' => $url,
        'ok' => $t('key_create'),
        'fields' => st_field('name', $t('key_name_l'), ['attrs' => ['maxlength' => 40, 'placeholder' => $t('key_name_ph'), 'autocomplete' => 'off']])
            . st_checks($t('key_reads'), $scopes)
            . st_select('expiry', $t('key_expiry'), ['30d' => $t('exp_30d'), '1y' => $t('exp_1y'), 'never' => $t('exp_never')], '1y')
            . st_reauth_fields($user),
    ]);

    // ── App collegate ───────────────────────────────────────────────────
    $rows = [];
    foreach (api_grants_list($userId) as $grant) {
        $uris = (array)json_decode((string)$grant['redirect_uris'], true);
        $host = api_host((string)($grant['homepage'] ?: ($uris[0] ?? '')));
        $rows[] = st_row([
            'title' => (string)$grant['name'],
            'note' => implode(', ', array_filter([$host, $used($grant['last_used_at']), $grant['status'] === 'suspended' ? $t('suspended') : '', dev_scope_names((string)$grant['scopes'], $lang)])),
            'end' => $button($t('grant_off'), ['action' => 'grant_revoke', 'id' => (int)$grant['id']], $t('grant_q')),
        ]);
    }
    $html .= st_block($t('grants_h'), $rows ?: [st_row(['title' => $t('grants_empty'), 'quiet' => true])], $t('grants_p'));

    // ── Le app create dall'utente ───────────────────────────────────────
    $fields = static fn(array $app = []): string => st_field('name', $t('app_name_l'), ['attrs' => ['maxlength' => 40, 'autocomplete' => 'off', 'value' => $app['name'] ?? null]])
        . st_field('description', $t('app_desc_l'), ['required' => false, 'attrs' => ['maxlength' => 300, 'autocomplete' => 'off', 'value' => $app['description'] ?? null]])
        . st_field('homepage', $t('app_home_l'), ['type' => 'url', 'required' => false, 'attrs' => ['maxlength' => 255, 'autocomplete' => 'off', 'placeholder' => 'https://', 'value' => $app['homepage'] ?? null]])
        . st_textarea('redirect_uris', $t('app_uris_l'), implode("\n", $app['redirect_uris'] ?? []), ['rows' => 3, 'hint' => $t('app_uris_h'), 'attrs' => ['spellcheck' => 'false', 'placeholder' => 'https://…/callback', 'class' => 'is-code']]);

    $rows = [];
    $dialogs = st_dialog('app', [
        'title' => $t('app_new'),
        'action' => 'app_create',
        'url' => $url,
        'ok' => $t('app_create'),
        'fields' => $fields() . st_checks($t('app_type_l'), [
            st_check('type', $t('app_public'), ['type' => 'radio', 'value' => 'public', 'note' => $t('app_public_p'), 'checked' => true]),
            st_check('type', $t('app_conf'), ['type' => 'radio', 'value' => 'confidential', 'note' => $t('app_conf_p')]),
        ]),
    ]);
    foreach (api_apps_list($userId) as $app) {
        $id = (int)$app['id'];
        $people = (int)$app['users'];
        $facts = [
            mb_strtolower($t($app['type'] === 'confidential' ? 'app_conf' : 'app_public')),
            $t((int)$app['verified'] === 1 ? 'app_verified' : 'app_unverified'),
            $app['status'] === 'suspended' ? $t('suspended') : '',
            $people === 0 ? $t('app_users_0') : ($people === 1 ? $t('app_users_1') : $t('app_users_n', $people)),
        ];
        $rows[] = st_row(['title' => (string)$app['name'], 'note' => implode(', ', array_filter($facts)), 'value' => $t('edit'), 'open' => 'app-' . $id]);
        $tools = '<div class="st-tools">'
            . ($app['type'] === 'confidential' ? $button($t('app_secret_new'), ['action' => 'app_secret', 'id' => $id], $t('app_secret_q'), 'nx-btn--outline') : '')
            . $button($t('app_delete'), ['action' => 'app_delete', 'id' => $id], $t('app_delete_q')) . '</div>';
        $dialogs .= st_dialog('app-' . $id, [
            'title' => $t('app_edit'),
            'action' => 'app_update',
            'url' => $url,
            'ok' => $t('app_save'),
            'fields' => '<input type="hidden" name="id" value="' . $id . '">'
                . st_copybox('', $t('client_id'), (string)$app['client_id'])
                . $fields($app) . $tools,
        ]);
    }
    $rows[] = st_row(['title' => $t('app_new'), 'icon' => 'fa-solid fa-plus', 'open' => 'app']);
    $html .= st_block($t('apps_h'), $rows, $t('apps_p')) . $docs . $dialogs;

    // ── Si vedono una volta sola (settings.js le apre e le riempie) ─────
    $id = st_copybox('client_id', $t('client_id'));
    $note = static fn(string $key): string => '<p>' . auth_h($t($key)) . '</p>';

    return $html
        . st_dialog('once-key', ['title' => $t('once_h'), 'text' => $t('once_p'), 'body' => st_copybox('key') . $note('once_key'), 'close' => $t('done')])
        . st_dialog('once-secret', ['title' => $t('once_h_app'), 'text' => $t('once_p_app'), 'body' => $id . st_copybox('secret', $t('secret')) . $note('once_secret'), 'close' => $t('done')])
        . st_dialog('once-client', ['title' => $t('once_h_public'), 'text' => $t('once_public'), 'body' => $id, 'close' => $t('done')]);
}
