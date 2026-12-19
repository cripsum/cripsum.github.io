<?php

declare(strict_types=1);

/**
 * Cripsum™ — Preferenze notifiche e invii (sito / email / Poppy).
 *
 * Ogni avviso ha un tipo (catalogo qui sotto) e tre canali:
 * - sito: la posta, il toast in tempo reale, la campanella. Lo manda chi
 *   chiama, con la funzione che usava già, se notif_enabled() dice sì;
 * - email e Poppy (DM su Discord): passano tutti da notif_send(), che li
 *   mette in coda (`user_notification_deliveries`) e li manda dopo aver
 *   risposto al browser. Quello che resta in coda (gli invii a tanti, come un
 *   banner nuovo) lo smaltisce il timer del bot a lotti (notif_tick()).
 *
 * I predefiniti stanno nel codice: nel database si salvano solo le scelte
 * diverse. Sicurezza e moderazione non passano di qui: arrivano sempre.
 * L'interruttore generale di Poppy resta `discord_dm_optout`.
 *
 * Tabelle: migrations/2026_12_06_notifiche_preferenze.sql. Senza, notif_ready()
 * è falso, i canali «sito» seguono i predefiniti (cioè il comportamento di
 * prima) e email e Poppy fanno quello che facevano prima: niente.
 */

const NOTIF_CHANNELS = ['site', 'email', 'dm'];
const NOTIF_EMAIL_DAILY_CAP = 10;   // email non di sicurezza al giorno per persona
const NOTIF_TICK_EMAILS = 20;       // email per giro del timer
const NOTIF_TICK_DMS = 5;           // messaggi di Poppy per giro (il bot aspetta al massimo 30 s)
const NOTIF_DAILY_HOUR = 20;        // promemoria daily, ora di Roma
const NOTIF_TICK_SECONDS = 900;     // il bot ripassa al massimo ogni quarto d'ora

function notif_ready(mysqli $mysqli): bool
{
    static $ready = null;
    if ($ready === null) {
        $ready = function_exists('auth_table_exists')
            && auth_table_exists($mysqli, 'user_notification_prefs')
            && auth_table_exists($mysqli, 'user_notification_deliveries');
    }
    return $ready;
}

/**
 * I tipi e i loro predefiniti. true/false = predefinito del canale,
 * 'always' = non si spegne (lo stato vive altrove, es. la posta del
 * ticket), null = il canale non esiste per quel tipo.
 * I predefiniti rifanno quello che il sito faceva prima, più l'email per
 * ogni nuovo banner (scelta dell'owner, 3/12/2026).
 */
function notif_catalog(): array
{
    return [
        'banner_wishlist' => ['group' => 'gacha', 'site' => true, 'email' => false, 'dm' => false],
        'banner_new' => ['group' => 'gacha', 'site' => false, 'email' => true, 'dm' => false],
        'post_reply' => ['group' => 'community', 'site' => true, 'email' => false, 'dm' => false],
        'friend_request' => ['group' => 'community', 'site' => true, 'email' => false, 'dm' => false],
        'daily_reminder' => ['group' => 'daily', 'site' => true, 'email' => false, 'dm' => false],
        'ticket_reply' => ['group' => 'support', 'site' => 'always', 'email' => false, 'dm' => true],
        'inbox_reward' => ['group' => 'support', 'site' => 'always', 'email' => false, 'dm' => true],
    ];
}

/** Titolo e spiegazione di ogni tipo, per la scheda e le email. */
function notif_labels(string $lang): array
{
    $en = $lang === 'en';
    $l = static fn(string $it, string $itHint, string $enText, string $enHint): array => $en ? [$enText, $enHint] : [$it, $itHint];
    return [
        'groups' => $en
            ? ['gacha' => 'Gacha', 'community' => 'Community', 'daily' => 'Daily', 'support' => 'Support and mail']
            : ['gacha' => 'Gacha', 'community' => 'Community', 'daily' => 'Daily', 'support' => 'Supporto e posta'],
        'banner_wishlist' => $l('Wishlist in un banner', 'Un personaggio della tua wishlist arriva in rate-up.', 'Wishlist in a banner', 'A character from your wishlist arrives as a rate-up.'),
        'banner_new' => $l('Nuovi banner', 'Ogni nuovo banner gacha, appena parte.', 'New banners', 'Every new gacha banner, as soon as it starts.'),
        'post_reply' => $l('Risposte e menzioni', 'Commenti ai tuoi post, risposte ai tuoi commenti, menzioni (Shitpost, Top Rimasti).', 'Replies and mentions', 'Comments on your posts, replies to your comments, mentions (Shitpost, Top Rimasti).'),
        'friend_request' => $l('Richieste di amicizia', 'Una nuova richiesta, e quando qualcuno accetta la tua.', 'Friend requests', 'A new request, and when someone accepts yours.'),
        'daily_reminder' => $l('Promemoria daily', 'Alle 20: serie di /daily in scadenza, bonus Premium non riscattato, missioni da riscattare.', 'Daily reminder', 'At 8 pm: /daily streak about to break, Premium bonus not claimed, missions to claim.'),
        'ticket_reply' => $l('Risposte ai ticket', 'Lo staff risponde a un tuo ticket di supporto.', 'Ticket replies', 'The staff answers one of your support tickets.'),
        'inbox_reward' => $l('Premi in posta', 'Un premio da riscattare nella posta del sito.', 'Rewards in your inbox', 'A reward to claim in your site inbox.'),
    ];
}

function notif_default(string $type, string $channel)
{
    return notif_catalog()[$type][$channel] ?? null;
}

/** Le scelte salvate di un utente: [type][channel] => bool. */
function notif_overrides(mysqli $mysqli, int $userId): array
{
    static $cache = [];
    if (isset($cache[$userId])) {
        return $cache[$userId];
    }
    $out = [];
    if ($userId > 0 && notif_ready($mysqli)) {
        $stmt = $mysqli->prepare('SELECT type, channel, enabled FROM user_notification_prefs WHERE user_id = ?');
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $out[(string)$row['type']][(string)$row['channel']] = (int)$row['enabled'] === 1;
            }
            $stmt->close();
        }
    }
    return $cache[$userId] = $out;
}

/** Vero se l'utente riceve quel tipo su quel canale. */
function notif_enabled(mysqli $mysqli, int $userId, string $type, string $channel, bool $fresh = false): bool
{
    $default = notif_default($type, $channel);
    if ($default === null) {
        return false;
    }
    if ($default === 'always') {
        return true;
    }
    $over = $fresh ? notif_overrides_fresh($mysqli, $userId) : notif_overrides($mysqli, $userId);
    return $over[$type][$channel] ?? (bool)$default;
}

/** Come notif_overrides(), ma sempre dal database (dopo un salvataggio, nei giri del timer). */
function notif_overrides_fresh(mysqli $mysqli, int $userId): array
{
    $out = [];
    if ($userId > 0 && notif_ready($mysqli)) {
        $stmt = $mysqli->prepare('SELECT type, channel, enabled FROM user_notification_prefs WHERE user_id = ?');
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $out[(string)$row['type']][(string)$row['channel']] = (int)$row['enabled'] === 1;
            }
            $stmt->close();
        }
    }
    return $out;
}

/** La tabella completa per la scheda: [type][channel] => true|false|'always'|null. */
function notif_matrix(mysqli $mysqli, int $userId): array
{
    $over = notif_overrides_fresh($mysqli, $userId);
    $out = [];
    foreach (notif_catalog() as $type => $def) {
        foreach (NOTIF_CHANNELS as $channel) {
            $d = $def[$channel] ?? null;
            $out[$type][$channel] = ($d === null || $d === 'always') ? $d : ($over[$type][$channel] ?? (bool)$d);
        }
    }
    return $out;
}

/** Salva una scelta: se coincide col predefinito la riga si toglie. */
function notif_set(mysqli $mysqli, int $userId, string $type, string $channel, bool $enabled): bool
{
    $default = notif_default($type, $channel);
    if (!notif_ready($mysqli) || !is_bool($default) || $userId <= 0) {
        return false;
    }
    if ($enabled === $default) {
        $stmt = $mysqli->prepare('DELETE FROM user_notification_prefs WHERE user_id = ? AND type = ? AND channel = ?');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('iss', $userId, $type, $channel);
    } else {
        $value = $enabled ? 1 : 0;
        $stmt = $mysqli->prepare('INSERT INTO user_notification_prefs (user_id, type, channel, enabled) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE enabled = VALUES(enabled)');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('issi', $userId, $type, $channel, $value);
    }
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

/**
 * Il modulo della scheda: notif[type][channel] = 1 per ogni casella accesa.
 * Si salvano solo i canali che si possono cambiare.
 */
function notif_save_form(mysqli $mysqli, int $userId, array $posted): bool
{
    $ok = true;
    foreach (notif_catalog() as $type => $def) {
        foreach (NOTIF_CHANNELS as $channel) {
            if (!is_bool($def[$channel] ?? null)) {
                continue;
            }
            $ok = notif_set($mysqli, $userId, $type, $channel, !empty($posted[$type][$channel])) && $ok;
        }
    }
    return $ok;
}

/** Spegne (o riaccende) tutte le email che si possono spegnere. */
function notif_set_all_email(mysqli $mysqli, int $userId, bool $enabled): void
{
    foreach (notif_catalog() as $type => $def) {
        if (is_bool($def['email'] ?? null)) {
            notif_set($mysqli, $userId, $type, 'email', $enabled);
        }
    }
}

/** Quali canali può davvero ricevere l'utente: email verificata, Discord collegato e Poppy acceso. */
function notif_user_channels(mysqli $mysqli, int $userId): array
{
    $out = ['email' => false, 'dm' => false, 'dm_linked' => false, 'dm_master' => true];
    $verified = function_exists('auth_column_exists') && auth_column_exists($mysqli, 'utenti', 'email_verificata') ? 'email_verificata' : '1';
    $discord = function_exists('cripsum_linked_discord_sql') ? cripsum_linked_discord_sql('u') : 'NULL';
    $stmt = $mysqli->prepare("SELECT u.email, $verified AS verified, $discord AS discord_id FROM utenti u WHERE u.id = ? LIMIT 1");
    if (!$stmt) {
        return $out;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();

    $out['email'] = (int)($row['verified'] ?? 0) === 1 && filter_var((string)($row['email'] ?? ''), FILTER_VALIDATE_EMAIL) !== false;
    $out['dm_linked'] = (bool)preg_match('/^\d{15,25}$/', (string)($row['discord_id'] ?? ''));
    if (!function_exists('cripsum_discord_dm_enabled')) {
        require_once __DIR__ . '/discord_dm.php';
    }
    $out['dm_master'] = cripsum_discord_dm_enabled($mysqli, $userId);
    $out['dm'] = $out['dm_linked'] && $out['dm_master'];
    return $out;
}

// ── Invii ───────────────────────────────────────────────────────────────

/**
 * Email e Poppy per un avviso, secondo le preferenze. Il canale «sito» lo
 * manda chi chiama. $ref identifica l'evento: lo stesso ref non parte due
 * volte. $payload: title_it, title_en, text_it, text_en, path (es. "amici",
 * senza lingua), cta_it, cta_en.
 */
function notif_send(mysqli $mysqli, int $userId, string $type, string $ref, array $payload): void
{
    if ($userId <= 0 || !notif_ready($mysqli)) {
        return;
    }
    foreach (['email', 'dm'] as $channel) {
        if (notif_enabled($mysqli, $userId, $type, $channel)) {
            notif_queue($mysqli, $userId, $type, $channel, $ref, $payload);
        }
    }
}

/** Mette un invio in coda; quelli di questa richiesta partono dopo la risposta. */
function notif_queue(mysqli $mysqli, int $userId, string $type, string $channel, string $ref, array $payload, bool $flushNow = true): ?int
{
    $json = (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $ref = mb_substr($ref, 0, 96, 'UTF-8');
    try {
        $stmt = $mysqli->prepare('INSERT IGNORE INTO user_notification_deliveries (user_id, type, channel, ref, payload) VALUES (?, ?, ?, ?, ?)');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('issss', $userId, $type, $channel, $ref, $json);
        $stmt->execute();
        $id = $stmt->affected_rows === 1 ? (int)$stmt->insert_id : null;
        $stmt->close();
    } catch (Throwable $e) {
        error_log('[notif] queue: ' . $e->getMessage());
        return null;
    }
    if ($id && $flushNow) {
        notif_flush_later($mysqli, $id);
    }
    return $id;
}

/** Gli invii di questa richiesta: partono dopo la risposta al browser. */
function notif_flush_later(mysqli $mysqli, int $deliveryId): void
{
    static $ids = [];
    static $registered = false;
    $ids[] = $deliveryId;
    if ($registered) {
        return;
    }
    $registered = true;
    register_shutdown_function(static function () use ($mysqli, &$ids): void {
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }
        try {
            notif_process($mysqli, $ids);
        } catch (Throwable $e) {
            error_log('[notif] flush: ' . $e->getMessage());
        }
    });
}

/**
 * Manda gli invii in coda: quelli indicati, oppure i primi della coda (al
 * massimo $maxEmails email e $maxDms messaggi). Ogni invio si prende con un
 * UPDATE: parte una volta sola anche se due giri si sovrappongono.
 *
 * @return array{sent: int, failed: int, skipped: int}
 */
function notif_process(mysqli $mysqli, ?array $ids = null, int $maxEmails = NOTIF_TICK_EMAILS, int $maxDms = NOTIF_TICK_DMS): array
{
    $stats = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
    if (!notif_ready($mysqli)) {
        return $stats;
    }

    $rows = [];
    if ($ids !== null) {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return $stats;
        }
        $in = implode(',', $ids);
        $res = $mysqli->query("SELECT * FROM user_notification_deliveries WHERE id IN ($in) AND status = 'queued' ORDER BY id");
        while ($res && ($r = $res->fetch_assoc())) {
            $rows[] = $r;
        }
    } else {
        foreach (['email' => $maxEmails, 'dm' => $maxDms] as $channel => $max) {
            $res = $mysqli->query("SELECT * FROM user_notification_deliveries WHERE status = 'queued' AND channel = '$channel' ORDER BY id LIMIT " . (int)$max);
            while ($res && ($r = $res->fetch_assoc())) {
                $rows[] = $r;
            }
        }
    }

    foreach ($rows as $row) {
        $outcome = notif_deliver($mysqli, $row);
        $stats[$outcome] = ($stats[$outcome] ?? 0) + 1;
    }
    return $stats;
}

/** Un invio. Restituisce sent, failed o skipped. */
function notif_deliver(mysqli $mysqli, array $row): string
{
    $id = (int)$row['id'];
    $claim = $mysqli->prepare("UPDATE user_notification_deliveries SET status = 'sent', sent_at = NOW() WHERE id = ? AND status = 'queued'");
    if (!$claim) {
        return 'failed';
    }
    $claim->bind_param('i', $id);
    $claim->execute();
    $mine = $claim->affected_rows === 1;
    $claim->close();
    if (!$mine) {
        return 'skipped';
    }

    $finish = static function (string $status) use ($mysqli, $id): string {
        $s = $mysqli->prepare('UPDATE user_notification_deliveries SET status = ? WHERE id = ?');
        if ($s) {
            $s->bind_param('si', $status, $id);
            $s->execute();
            $s->close();
        }
        return $status;
    };

    $userId = (int)$row['user_id'];
    $type = (string)$row['type'];
    $channel = (string)$row['channel'];
    $payload = json_decode((string)$row['payload'], true) ?: [];

    // Le preferenze di adesso, non di quando è entrato in coda.
    $overrides = notif_overrides_fresh($mysqli, $userId);
    $default = notif_default($type, $channel);
    $wanted = $default === 'always' ? true : ($overrides[$type][$channel] ?? (bool)$default);
    if (!$wanted) {
        return $finish('skipped');
    }

    $user = notif_user_row($mysqli, $userId);
    if (!$user) {
        return $finish('skipped');
    }

    try {
        if ($channel === 'email') {
            if (!$user['email_ok'] || notif_emails_today($mysqli, $userId) > NOTIF_EMAIL_DAILY_CAP) {
                return $finish('skipped');
            }
            return $finish(notif_send_email($user, $type, $payload) ? 'sent' : 'failed');
        }
        if ($channel === 'dm') {
            if (!function_exists('cripsum_discord_dm')) {
                require_once __DIR__ . '/discord_dm.php';
            }
            $path = ltrim((string)($payload['path'] ?? ''), '/');
            $ok = cripsum_discord_dm($mysqli, $userId, [
                'kind' => in_array($type, ['ticket_reply'], true) ? 'ticket' : ($type === 'inbox_reward' ? 'reward' : 'info'),
                'title' => (string)($payload['title_en'] ?? ''),
                'text' => (string)($payload['text_en'] ?? ''),
                'url' => 'https://cripsum.com/it/' . $path,
            ]);
            return $finish($ok ? 'sent' : 'failed');
        }
    } catch (Throwable $e) {
        error_log('[notif] deliver: ' . $e->getMessage());
        return $finish('failed');
    }
    return $finish('skipped');
}

/** Chi riceve: email valida e verificata, account attivo e non bannato. */
function notif_user_row(mysqli $mysqli, int $userId): ?array
{
    $verified = function_exists('auth_column_exists') && auth_column_exists($mysqli, 'utenti', 'email_verificata') ? 'email_verificata' : '1';
    $deleting = function_exists('auth_column_exists') && auth_column_exists($mysqli, 'utenti', 'deletion_requested_at') ? 'deletion_requested_at' : 'NULL';
    $stmt = $mysqli->prepare("SELECT id, username, email, isBannato, $verified AS verified, $deleting AS deleting FROM utenti WHERE id = ? LIMIT 1");
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row || (int)$row['isBannato'] === 1 || !empty($row['deleting'])) {
        return null;
    }
    $row['email_ok'] = (int)$row['verified'] === 1 && filter_var((string)$row['email'], FILTER_VALIDATE_EMAIL) !== false;
    return $row;
}

function notif_emails_today(mysqli $mysqli, int $userId): int
{
    $stmt = $mysqli->prepare("SELECT COUNT(*) FROM user_notification_deliveries WHERE user_id = ? AND channel = 'email' AND status = 'sent' AND sent_at >= CURDATE()");
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $n = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
    $stmt->close();
    return $n;
}

/** L'email di un avviso, con il link firmato per spegnere quel tipo. */
function notif_send_email(array $user, string $type, array $payload): bool
{
    if (!function_exists('cripsum_send_email')) {
        require_once __DIR__ . '/email_template.php';
    }
    $site = defined('SITE_NAME') ? (string)SITE_NAME : 'Cripsum™';
    $base = rtrim(defined('SITE_URL') ? (string)SITE_URL : 'https://cripsum.com', '/');
    $path = ltrim((string)($payload['path'] ?? ''), '/');
    $labelsIt = notif_labels('it');
    $labelsEn = notif_labels('en');
    $unsubIt = notif_unsub_url((int)$user['id'], $type, 'it');
    $name = (string)$user['username'];

    $block = static function (string $lang) use ($payload, $base, $path, $name): array {
        $en = $lang === 'en';
        $text = (string)($payload[$en ? 'text_en' : 'text_it'] ?? '');
        return array_filter([
            'title' => (string)($payload[$en ? 'title_en' : 'title_it'] ?? ''),
            'intro' => ($en ? 'Hi **' : 'Ciao **') . $name . '**,',
            'body' => $text !== '' ? $text : null,
            'cta' => $path !== '' ? ['label' => (string)($payload[$en ? 'cta_en' : 'cta_it'] ?? ($en ? 'Open on Cripsum' : 'Apri su Cripsum')), 'url' => $base . '/' . $lang . '/' . $path] : null,
        ]);
    };

    return cripsum_send_email((string)$user['email'], (string)($payload['title_it'] ?? $site) . ' - ' . $site, [
        'category' => 'account',
        'lang' => 'it',
        'preheader' => (string)($payload['text_it'] ?? ''),
        'primary' => $block('it'),
        'secondary' => $block('en'),
        'unsubscribe' => [
            'url' => $unsubIt,
            'text' => "Ricevi questa email per «{$labelsIt[$type][0]}» / You get this for \"{$labelsEn[$type][0]}\".",
        ],
    ], null, [
        'List-Unsubscribe: <' . $unsubIt . '>',
        'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
    ]);
}

// ── Disattivazione dal link dell'email ─────────────────────────────────

function notif_unsub_secret(): string
{
    static $secret = null;
    if ($secret !== null) {
        return $secret;
    }
    $db_pass = '';
    $db_name = '';
    $config = dirname(__DIR__) . '/secure/config.php';
    if (is_file($config)) {
        include $config;
    }
    return $secret = hash('sha256', 'cripsum-unsub|' . $db_name . '|' . $db_pass);
}

function notif_unsub_sign(int $userId, string $type): string
{
    return substr(hash_hmac('sha256', 'unsub|' . $userId . '|' . $type . '|email', notif_unsub_secret()), 0, 32);
}

function notif_unsub_url(int $userId, string $type, string $lang = 'it'): string
{
    $base = rtrim(defined('SITE_URL') ? (string)SITE_URL : 'https://cripsum.com', '/');
    return $base . '/' . ($lang === 'en' ? 'en' : 'it') . '/notifiche-disattiva?' . http_build_query(['u' => $userId, 't' => $type, 's' => notif_unsub_sign($userId, $type)]);
}

/** [userId, type] se il link è valido, altrimenti null. */
function notif_unsub_verify(array $q): ?array
{
    $userId = (int)($q['u'] ?? 0);
    $type = (string)($q['t'] ?? '');
    $sig = (string)($q['s'] ?? '');
    if ($userId <= 0 || !is_bool(notif_default($type, 'email')) || !preg_match('/^[a-f0-9]{32}$/', $sig)) {
        return null;
    }
    return hash_equals(notif_unsub_sign($userId, $type), $sig) ? [$userId, $type] : null;
}

// ── Gli invii a tanti ───────────────────────────────────────────────────

/**
 * Condizione SQL «questo utente ha il canale acceso» su utenti `u`, per
 * selezionare i destinatari in una query sola.
 */
function notif_audience_sql(string $type, string $channel): string
{
    $default = notif_default($type, $channel);
    $sub = "SELECT 1 FROM user_notification_prefs p WHERE p.user_id = u.id AND p.type = '$type' AND p.channel = '$channel'";
    return $default === true ? "NOT EXISTS ($sub AND p.enabled = 0)" : "EXISTS ($sub AND p.enabled = 1)";
}

/**
 * Mette in coda un avviso per tutti quelli che lo vogliono su quel canale
 * (email verificata, o Discord collegato e Poppy acceso). Non manda niente
 * subito: lo smaltisce il timer del bot. Restituisce quanti ne ha messi.
 */
function notif_queue_audience(mysqli $mysqli, string $type, string $channel, string $ref, array $payload): int
{
    if (!notif_ready($mysqli) || !in_array($channel, ['email', 'dm'], true) || !is_bool(notif_default($type, $channel))) {
        return 0;
    }
    $where = ['u.isBannato = 0', notif_audience_sql($type, $channel)];
    if (function_exists('auth_column_exists') && auth_column_exists($mysqli, 'utenti', 'deletion_requested_at')) {
        $where[] = 'u.deletion_requested_at IS NULL';
    }
    if ($channel === 'email') {
        $where[] = "u.email LIKE '%@%'";
        if (function_exists('auth_column_exists') && auth_column_exists($mysqli, 'utenti', 'email_verificata')) {
            $where[] = 'u.email_verificata = 1';
        }
    } else {
        if (!function_exists('cripsum_linked_discord_sql')) {
            require_once __DIR__ . '/bot_auth.php';
        }
        $where[] = cripsum_linked_discord_sql('u') . ' IS NOT NULL';
        if (function_exists('auth_table_exists') && auth_table_exists($mysqli, 'discord_dm_optout')) {
            $where[] = 'NOT EXISTS (SELECT 1 FROM discord_dm_optout o WHERE o.user_id = u.id)';
        }
    }

    $json = (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $stmt = $mysqli->prepare('
        INSERT IGNORE INTO user_notification_deliveries (user_id, type, channel, ref, payload)
        SELECT u.id, ?, ?, ?, ? FROM utenti u WHERE ' . implode(' AND ', $where));
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('ssss', $type, $channel, $ref, $json);
    $stmt->execute();
    $n = max(0, (int)$stmt->affected_rows);
    $stmt->close();
    return $n;
}

/** Tra questi utenti, quelli che hanno il canale acceso (per gli invii «sito» a più persone). */
function notif_filter_enabled(mysqli $mysqli, array $userIds, string $type, string $channel): array
{
    $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
    if (!$userIds) {
        return [];
    }
    $default = notif_default($type, $channel);
    if ($default === 'always' || !notif_ready($mysqli)) {
        return $default === false ? [] : $userIds;
    }
    $in = implode(',', $userIds);
    $res = $mysqli->query("SELECT user_id, enabled FROM user_notification_prefs WHERE type = '" . $mysqli->real_escape_string($type) . "' AND channel = '" . $mysqli->real_escape_string($channel) . "' AND user_id IN ($in)");
    $over = [];
    while ($res && ($r = $res->fetch_row())) {
        $over[(int)$r[0]] = (int)$r[1] === 1;
    }
    return array_values(array_filter($userIds, static fn($id) => $over[$id] ?? (bool)$default));
}

// ── Promemoria daily e timer del bot ────────────────────────────────────

/**
 * Chi ha qualcosa che scade a mezzanotte: serie di /daily (2+ giorni)
 * riscattata ieri e non oggi, Premium col bonus di oggi da prendere,
 * missioni giornaliere completate e non riscattate.
 *
 * @return array<int, array{streak: int, premium: bool, missions: int}>
 */
function notif_daily_candidates(mysqli $mysqli): array
{
    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $out = [];
    $add = static function (int $uid, string $key, $value) use (&$out): void {
        $out[$uid] ??= ['streak' => 0, 'premium' => false, 'missions' => 0];
        $out[$uid][$key] = $value;
    };

    if (auth_table_exists($mysqli, 'discord_daily')) {
        $stmt = $mysqli->prepare('SELECT user_id, streak FROM discord_daily WHERE streak >= 2 AND last_claim = ?');
        $stmt->bind_param('s', $yesterday);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_NUM) as [$uid, $streak]) {
            $add((int)$uid, 'streak', (int)$streak);
        }
        $stmt->close();
    }
    if (auth_column_exists($mysqli, 'utenti', 'last_premium_claim') && auth_column_exists($mysqli, 'utenti', 'is_premium')) {
        $stmt = $mysqli->prepare('SELECT id FROM utenti WHERE is_premium = 1 AND isBannato = 0 AND (last_premium_claim IS NULL OR last_premium_claim <> ?)');
        $stmt->bind_param('s', $today);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_NUM) as [$uid]) {
            $add((int)$uid, 'premium', true);
        }
        $stmt->close();
    }
    if (auth_table_exists($mysqli, 'user_missions')) {
        $stmt = $mysqli->prepare("SELECT user_id, COUNT(*) FROM user_missions WHERE tipo = 'daily' AND periodo = ? AND completata = 1 AND riscattata = 0 GROUP BY user_id");
        $stmt->bind_param('s', $today);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_NUM) as [$uid, $n]) {
            $add((int)$uid, 'missions', (int)$n);
        }
        $stmt->close();
    }
    return $out;
}

/** Il testo del promemoria: una riga per cosa che scade. */
function notif_daily_payload(array $c): array
{
    $it = [];
    $en = [];
    if ($c['streak'] > 0) {
        $it[] = "- La tua serie di /daily su Discord ({$c['streak']} giorni) si azzera a mezzanotte.";
        $en[] = "- Your Discord /daily streak ({$c['streak']} days) resets at midnight.";
    }
    if ($c['premium']) {
        $it[] = '- Il bonus Premium di oggi (500 Godos) ti aspetta.';
        $en[] = "- Today's Premium bonus (500 Godos) is waiting for you.";
    }
    if ($c['missions'] > 0) {
        $it[] = $c['missions'] === 1 ? '- Hai 1 missione completata da riscattare.' : "- Hai {$c['missions']} missioni completate da riscattare.";
        $en[] = $c['missions'] === 1 ? '- You have 1 completed mission to claim.' : "- You have {$c['missions']} completed missions to claim.";
    }
    return [
        'title_it' => 'Prima di mezzanotte',
        'title_en' => 'Before midnight',
        'text_it' => implode("\n", $it),
        'text_en' => implode("\n", $en),
        'path' => $c['missions'] > 0 || $c['premium'] ? 'missions' : 'home',
        'cta_it' => 'Vai alle missioni',
        'cta_en' => 'Go to missions',
    ];
}

/**
 * Il giro del timer (api/bot/notifications.php, chiamato dal bot):
 * dalle NOTIF_DAILY_HOUR prepara i promemoria del giorno (una volta per
 * persona, grazie al ref = data), poi smaltisce un lotto della coda.
 */
function notif_tick(mysqli $mysqli, ?int $now = null): array
{
    if (!notif_ready($mysqli)) {
        return ['ok' => true, 'available' => false, 'next_unix' => time() + 3600];
    }

    $reminders = 0;
    // $now si passa solo nelle prove (il promemoria delle 20 alle 16).
    $now ??= time();
    $today = date('Y-m-d', $now);
    if ((int)date('G', $now) >= NOTIF_DAILY_HOUR) {
        foreach (notif_daily_candidates($mysqli) as $uid => $c) {
            $payload = notif_daily_payload($c);
            if (notif_enabled($mysqli, $uid, 'daily_reminder', 'site', true)) {
                // Anche il «sito» passa dalla coda: così il promemoria arriva una volta sola.
                if (notif_queue($mysqli, $uid, 'daily_reminder', 'site', $today, $payload, false) !== null) {
                    if (!function_exists('sendSecurityInboxMessage')) {
                        require_once __DIR__ . '/functions.php';
                    }
                    try {
                        sendSecurityInboxMessage($mysqli, $uid, '⏰ ' . $payload['title_it'], '⏰ ' . $payload['title_en'], $payload['text_it'] . "\n\n/it/" . $payload['path'], $payload['text_en'] . "\n\n/en/" . $payload['path'], 'system');
                    } catch (Throwable $e) {
                        error_log('[notif] daily inbox: ' . $e->getMessage());
                    }
                    $mysqli->query("UPDATE user_notification_deliveries SET status = 'sent', sent_at = NOW() WHERE user_id = " . (int)$uid . " AND type = 'daily_reminder' AND channel = 'site' AND ref = '" . $mysqli->real_escape_string($today) . "'");
                    $reminders++;
                }
            }
            foreach (['email', 'dm'] as $channel) {
                if (notif_enabled($mysqli, $uid, 'daily_reminder', $channel, true)) {
                    if (notif_queue($mysqli, $uid, 'daily_reminder', $channel, $today, $payload, false) !== null) {
                        $reminders++;
                    }
                }
            }
        }
    }

    $stats = notif_process($mysqli, null);
    $left = (int)($mysqli->query("SELECT COUNT(*) FROM user_notification_deliveries WHERE status = 'queued'")->fetch_row()[0] ?? 0);

    // Prossimo giro: subito se la coda non è vuota, altrimenti alle 20 o tra un quarto d'ora.
    $dailyAt = strtotime($today . ' ' . sprintf('%02d:00:00', NOTIF_DAILY_HOUR));
    $next = $left > 0 ? $now + 60 : ($now < $dailyAt ? min($dailyAt + 30, $now + NOTIF_TICK_SECONDS) : $now + NOTIF_TICK_SECONDS);

    return ['ok' => true, 'available' => true, 'reminders' => $reminders, 'stats' => $stats, 'queued' => $left, 'next_unix' => $next];
}
