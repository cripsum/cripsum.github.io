<?php
declare(strict_types=1);

/**
 * Le visite ai profili (api/profile_view.php, assets/js/profile-views.js).
 *
 * Una visita si conta quando qualcuno guarda davvero la pagina: la manda il
 * browser dopo un paio di secondi in cui il profilo e' in vista, non il server
 * mentre la disegna. Restano fuori motori di ricerca, anteprime dei link di
 * Discord e simili, precaricamenti del browser, schede aperte e mai guardate.
 *
 * Ogni persona conta una volta al giorno per profilo, con o senza accesso. Chi
 * e' passato si riconosce da un codice fatto con la chiave del giorno
 * (`profile_views_salt`): la chiave si butta dopo due giorni e il codice non
 * porta piu' a nessuno. L'indirizzo IP non si salva mai.
 *
 * Senza migrations/2026_12_28_profilo_card_visite.sql si conta come prima,
 * dentro profile.php (profile_increment_views).
 */

require_once __DIR__ . '/api/core.php';

/** Persone diverse al giorno per profilo dalla stessa rete: oltre, qualcuno sta giocando. */
const PROFILE_VIEWS_NET_MAX = 12;
/** Provenienze diverse al giorno per profilo: le altre finiscono in «altro». */
const PROFILE_VIEWS_ITEMS_MAX = 60;
/** Quanto restano i totali per giorno. */
const PROFILE_VIEWS_KEEP_DAYS = 400;

function profile_views_ready(mysqli $mysqli): bool
{
    static $ready = null;
    if ($ready === null) {
        $ready = auth_table_exists($mysqli, 'profile_views_salt')
            && auth_table_exists($mysqli, 'profile_views_seen')
            && auth_table_exists($mysqli, 'profile_stats_daily');
    }

    return $ready;
}

/** La chiave di un giorno. Quella di oggi si crea al primo bisogno, e con lei si fa pulizia. */
function profile_views_salt(mysqli $mysqli, string $day): string
{
    static $salts = [];
    if (isset($salts[$day])) {
        return $salts[$day];
    }

    $read = static function () use ($mysqli, $day): string {
        $stmt = $mysqli->prepare('SELECT salt FROM profile_views_salt WHERE day = ?');
        $stmt->bind_param('s', $day);
        $stmt->execute();
        $salt = (string)($stmt->get_result()->fetch_row()[0] ?? '');
        $stmt->close();

        return $salt;
    };

    $salt = $read();
    if ($salt === '' && $day === date('Y-m-d')) {
        $fresh = random_bytes(32);
        $stmt = $mysqli->prepare('INSERT IGNORE INTO profile_views_salt (day, salt) VALUES (?, ?)');
        $stmt->bind_param('ss', $day, $fresh);
        $stmt->execute();
        $first = $stmt->affected_rows === 1;
        $stmt->close();
        // Due persone insieme a mezzanotte: vale la chiave scritta per prima.
        $salt = $read();
        if ($first) {
            profile_views_clean($mysqli);
        }
    }

    return $salts[$day] = $salt;
}

/** Una volta al giorno: via chiavi e codici di ieri l'altro, e i totali troppo vecchi. */
function profile_views_clean(mysqli $mysqli): void
{
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $old = date('Y-m-d', strtotime('-' . PROFILE_VIEWS_KEEP_DAYS . ' days'));
    foreach ([
        ['DELETE FROM profile_views_salt WHERE day < ?', $yesterday],
        ['DELETE FROM profile_views_seen WHERE day < ?', $yesterday],
        ['DELETE FROM profile_stats_daily WHERE day < ?', $old],
    ] as [$sql, $day]) {
        $stmt = $mysqli->prepare($sql);
        $stmt->bind_param('s', $day);
        $stmt->execute();
        $stmt->close();
    }
}

/** Il biglietto stampato nella pagina: senza, api/profile_view.php non conta niente. */
function profile_views_token(mysqli $mysqli, int $profileId, ?string $day = null): string
{
    $salt = profile_views_salt($mysqli, $day ?? date('Y-m-d'));

    return $salt === '' ? '' : substr(hash_hmac('sha256', 'pagina|' . $profileId, $salt), 0, 32);
}

/** Vale oggi, e ieri per chi ha la pagina aperta a mezzanotte. */
function profile_views_token_ok(mysqli $mysqli, int $profileId, string $token): bool
{
    if (!preg_match('/^[0-9a-f]{32}$/', $token)) {
        return false;
    }
    foreach (['today', 'yesterday'] as $when) {
        $good = profile_views_token($mysqli, $profileId, date('Y-m-d', strtotime($when)));
        if ($good !== '' && hash_equals($good, $token)) {
            return true;
        }
    }

    return false;
}

function profile_views_is_bot(string $ua): bool
{
    return $ua === '' || strlen($ua) < 20
        || (bool)preg_match('~(?<!cu)bot\b|crawl|spider|slurp|preview|facebookexternalhit|embedly|whatsapp/|curl|wget|python|headless|lighthouse|phantom|scrapy|okhttp|go-http|java/|libwww|axios|node-fetch|monitor|uptime~i', $ua);
}

function profile_views_device(string $ua): string
{
    if (preg_match('/iPad|Tablet|PlayBook|Silk(?!.*Mobile)|Android(?!.*Mobile)/i', $ua)) {
        return 'tablet';
    }

    return preg_match('/Mobi|iPhone|iPod|Android/i', $ua) ? 'phone' : 'desktop';
}

/** Lo stato lo scrive Cloudflare; vuoto quando non lo sa. */
function profile_views_country(): string
{
    $code = strtoupper(trim((string)($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')));

    return preg_match('/^[A-Z]{2}$/', $code) && $code !== 'XX' ? $code : '';
}

/**
 * Da dove arriva: il sito del link, o l'app che ha aperto la pagina (le app
 * dei social spesso non lo dicono, ma si riconoscono dal browser interno).
 */
function profile_views_source(string $referrer, string $tag, string $ua): string
{
    $tag = strtolower(trim($tag));
    if (preg_match('/^[a-z0-9][a-z0-9._-]{0,39}$/', $tag)) {
        $names = ['ig' => 'instagram.com', 'yt' => 'youtube.com', 'tt' => 'tiktok.com', 'twitter' => 'x.com', 'x' => 'x.com', 'telegram' => 'telegram.org', 'twitch' => 'twitch.tv'];
        $known = ['instagram', 'tiktok', 'discord', 'facebook', 'youtube', 'snapchat', 'reddit', 'pinterest', 'linkedin'];

        return $names[$tag] ?? (in_array($tag, $known, true) ? $tag . '.com' : $tag);
    }

    $host = strtolower((string)(parse_url($referrer, PHP_URL_HOST) ?: ''));
    if ($host === '' && preg_match('~^android-app://([a-z0-9._]+)~i', $referrer, $m)) {
        $host = strtolower($m[1]);
    }
    if ($host === '') {
        foreach ([
            'Instagram' => 'instagram.com', 'musical_ly|BytedanceWebview|TikTok' => 'tiktok.com', 'Discord' => 'discord.com',
            'FBAN|FBAV' => 'facebook.com', 'Snapchat' => 'snapchat.com', 'Telegram' => 'telegram.org', 'Twitter' => 'x.com', 'Pinterest' => 'pinterest.com',
        ] as $app => $name) {
            if (preg_match('~' . $app . '~i', $ua)) {
                return $name;
            }
        }

        return 'direct';
    }

    $host = (string)preg_replace('/^(www\d?|m|l|lm|mobile|out|old|amp|web|vm)\./', '', $host);
    $same = [
        't.co' => 'x.com', 'twitter.com' => 'x.com', 'youtu.be' => 'youtube.com', 'discord.gg' => 'discord.com', 'discordapp.com' => 'discord.com',
        't.me' => 'telegram.org', 'org.telegram.messenger' => 'telegram.org', 'telegram.me' => 'telegram.org', 'com.google.android.gm' => 'gmail.com',
        'com.google.android.googlequicksearchbox' => 'google.com', 'lnkd.in' => 'linkedin.com', 'redd.it' => 'reddit.com', 'fb.com' => 'facebook.com',
    ];
    if (isset($same[$host])) {
        return $same[$host];
    }
    if (preg_match('/^google\.[a-z.]{2,6}$/', $host)) {
        return 'google.com';
    }

    return preg_match('/^[a-z0-9.-]{3,80}$/', $host) ? $host : 'direct';
}

/** +1 a un totale del giorno. */
function profile_views_bump(mysqli $mysqli, int $profileId, string $day, string $kind, string $item = ''): void
{
    if (in_array($kind, ['source', 'link'], true)) {
        $stmt = $mysqli->prepare('SELECT COUNT(*), COALESCE(SUM(item = ?), 0) FROM profile_stats_daily WHERE profile_id = ? AND day = ? AND kind = ?');
        $stmt->bind_param('siss', $item, $profileId, $day, $kind);
        $stmt->execute();
        [$rows, $known] = $stmt->get_result()->fetch_row();
        $stmt->close();
        if (!(int)$known && (int)$rows >= PROFILE_VIEWS_ITEMS_MAX) {
            $item = 'other';
        }
    }

    $stmt = $mysqli->prepare('INSERT INTO profile_stats_daily (profile_id, day, kind, item, hits) VALUES (?, ?, ?, ?, 1) ON DUPLICATE KEY UPDATE hits = hits + 1');
    $stmt->bind_param('isss', $profileId, $day, $kind, $item);
    $stmt->execute();
    $stmt->close();
}

/** Il codice di chi guarda e quello della sua rete, validi solo oggi. */
function profile_views_codes(string $salt, ?int $viewerId, string $ua): array
{
    $net = api_ip_key();

    return [
        'guest' => substr(hash_hmac('sha256', 'ospite|' . $net . '|' . $ua, $salt, true), 0, 16),
        'user' => $viewerId ? substr(hash_hmac('sha256', 'utente|' . $viewerId, $salt, true), 0, 16) : null,
        'net' => substr(hash_hmac('sha256', 'rete|' . $net, $salt, true), 0, 8),
    ];
}

/**
 * Conta una visita. Restituisce true se e' la prima di oggi per questa persona.
 *
 * @param array{referrer?:string,tag?:string} $from
 */
function profile_views_record(mysqli $mysqli, int $profileId, ?int $viewerId, string $ua, array $from = []): bool
{
    if ($viewerId === $profileId || profile_views_is_bot($ua)) {
        return false;
    }

    $day = date('Y-m-d');
    $salt = profile_views_salt($mysqli, $day);
    if ($salt === '') {
        return false;
    }
    $codes = profile_views_codes($salt, $viewerId, $ua);
    $me = $codes['user'] ?? $codes['guest'];

    // Passato prima senza accesso e adesso con l'accesso: e' la stessa persona.
    $stmt = $mysqli->prepare('SELECT COALESCE(SUM(visitor IN (?, ?)), 0), COALESCE(SUM(net = ?), 0) FROM profile_views_seen WHERE profile_id = ? AND day = ? AND (visitor IN (?, ?) OR net = ?)');
    $stmt->bind_param('sssissss', $me, $codes['guest'], $codes['net'], $profileId, $day, $me, $codes['guest'], $codes['net']);
    $stmt->execute();
    [$seen, $nearby] = $stmt->get_result()->fetch_row();
    $stmt->close();
    if ((int)$seen > 0 || (int)$nearby >= PROFILE_VIEWS_NET_MAX) {
        return false;
    }

    // Due schede insieme: la chiave della tabella fa passare una sola riga.
    $stmt = $mysqli->prepare('INSERT IGNORE INTO profile_views_seen (profile_id, day, visitor, net) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('isss', $profileId, $day, $me, $codes['net']);
    $stmt->execute();
    $first = $stmt->affected_rows === 1;
    $stmt->close();
    if (!$first) {
        return false;
    }

    $stmt = $mysqli->prepare('UPDATE utenti SET profile_views = profile_views + 1 WHERE id = ?');
    $stmt->bind_param('i', $profileId);
    $stmt->execute();
    $stmt->close();

    try {
        stats_track($mysqli, $profileId, 'profile_views_received');
        // Chi ha spento le statistiche (Impostazioni, Rewind) tiene solo il totale.
        if (stats_tracking_allowed($mysqli, $profileId)) {
            profile_views_bump($mysqli, $profileId, $day, 'view');
            profile_views_bump($mysqli, $profileId, $day, 'source', profile_views_source((string)($from['referrer'] ?? ''), (string)($from['tag'] ?? ''), $ua));
            profile_views_bump($mysqli, $profileId, $day, 'device', profile_views_device($ua));
            $country = profile_views_country();
            if ($country !== '') {
                profile_views_bump($mysqli, $profileId, $day, 'country', $country);
            }
        }
    } catch (Throwable $e) {
        error_log('[Visite profilo] ' . $e->getMessage());
    }

    return true;
}

/** Un indirizzo com'e' scritto nelle statistiche: senza protocollo, www, parametri e barra finale. */
function profile_views_link_key(string $url): string
{
    $parts = parse_url(trim($url));
    $host = strtolower((string)($parts['host'] ?? ''));
    if ($host === '' || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)) {
        return '';
    }
    $host = (string)preg_replace('/^www\./', '', $host);

    return mb_strcut($host . rtrim((string)($parts['path'] ?? ''), '/'), 0, 120, 'UTF-8');
}

/**
 * I link del profilo, chiave → nome da mostrare. Servono a contare solo clic
 * su link veri e, nella bacheca, a scriverli col loro titolo.
 *
 * @return array<string,string>
 */
function profile_views_links(mysqli $mysqli, int $profileId): array
{
    $links = [];
    $add = static function ($url, $label) use (&$links): void {
        $key = profile_views_link_key((string)$url);
        if ($key !== '' && !isset($links[$key])) {
            $links[$key] = trim((string)$label) !== '' ? trim((string)$label) : $key;
        }
    };

    foreach ([
        "SELECT url, title AS label FROM utenti_links WHERE utente_id = ?",
        "SELECT url, COALESCE(NULLIF(label, ''), CONCAT(UPPER(LEFT(platform, 1)), SUBSTRING(platform, 2))) AS label FROM utenti_social WHERE utente_id = ?",
        "SELECT url, title AS label FROM utenti_projects WHERE utente_id = ?",
        "SELECT url2 AS url, COALESCE(NULLIF(url2_label, ''), title) AS label FROM utenti_projects WHERE utente_id = ?",
        "SELECT url, title AS label FROM utenti_contents WHERE utente_id = ?",
        "SELECT url, title AS label FROM utenti_profile_favorites WHERE utente_id = ?",
    ] as $sql) {
        try {
            $stmt = $mysqli->prepare($sql);
            $stmt->bind_param('i', $profileId);
            $stmt->execute();
            foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
                $add($row['url'], $row['label']);
            }
            $stmt->close();
        } catch (Throwable $e) {
            // Una tabella o una colonna che non c'e' ancora: si va avanti con le altre.
        }
    }

    try {
        $stmt = $mysqli->prepare('SELECT title, design FROM utenti_profile_blocks WHERE utente_id = ?');
        $stmt->bind_param('i', $profileId);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            if (preg_match_all('~https?:\\\\?/\\\\?/[^\s"\'<>)\]]+~i', (string)$row['design'], $found)) {
                foreach ($found[0] as $url) {
                    $add(str_replace('\\/', '/', $url), $row['title']);
                }
            }
        }
        $stmt->close();
    } catch (Throwable $e) {
        // Come sopra.
    }

    return $links;
}

/** Un clic su un link del profilo: conta una volta per link, persona e sessione. */
function profile_views_click(mysqli $mysqli, int $profileId, ?int $viewerId, string $ua, string $url): bool
{
    if ($viewerId === $profileId || profile_views_is_bot($ua) || !stats_tracking_allowed($mysqli, $profileId)) {
        return false;
    }
    $key = profile_views_link_key($url);
    if ($key === '') {
        return false;
    }
    $day = date('Y-m-d');
    $mark = $profileId . '|' . $day . '|' . $key;
    $done = is_array($_SESSION['profile_clicks'] ?? null) ? $_SESSION['profile_clicks'] : [];
    if (in_array($mark, $done, true) || !isset(profile_views_links($mysqli, $profileId)[$key])) {
        return false;
    }
    $_SESSION['profile_clicks'] = array_slice([...$done, $mark], -60);
    profile_views_bump($mysqli, $profileId, $day, 'link', $key);

    return true;
}
