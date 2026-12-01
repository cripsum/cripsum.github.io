<?php
declare(strict_types=1);

/**
 * La sitemap del sito (sitemap.php, /sitemap.xml).
 *
 * Le pagine ferme sono le righe di includes/og/registry.php che hanno
 * 'sitemap'; il resto si legge dal database, con le stesse regole delle
 * pagine: quello che un ospite non vede qui non c'e'.
 *
 * Ogni sezione e' per conto suo. Una tabella che manca vuol dire niente righe;
 * una query che non riesce lascia fuori solo la sua sezione, e il risultato
 * incompleto si tiene per pochi minuti invece che per ore.
 */

require_once __DIR__ . '/bio.php';
require_once __DIR__ . '/cripsum_og.php';

/** Quanto vale una copia completa, e dopo quanto si riprova se manca qualcosa. */
const SITEMAP_TTL = 21600;
const SITEMAP_RETRY = 600;
/** Se il database non risponde, una copia completa si usa ancora fino a qui. */
const SITEMAP_KEEP = 604800;

/** Il limite di Google e' 50.000 indirizzi per file: i tetti lasciano margine. */
const SITEMAP_MAX_URLS = 45000;
const SITEMAP_MAX_PEDIA = 4000;
const SITEMAP_MAX_POSTS = 4000;
const SITEMAP_MAX_PROFILES = 15000;

// ── Database ─────────────────────────────────────────────────────────────────

/**
 * Una connessione sua, o null: config/database.php apre la sessione e, se il
 * database non risponde, chiude con un 503. Qui la sitemap deve uscire lo
 * stesso.
 */
function sitemap_connect(): ?mysqli
{
    try {
        require __DIR__ . '/../secure/config.php';
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $mysqli = mysqli_init();
        $mysqli->options(MYSQLI_OPT_CONNECT_TIMEOUT, 3);
        $mysqli->real_connect($db_host, $db_user, $db_pass, $db_name);
        $mysqli->set_charset('utf8mb4');
        $mysqli->query("SET time_zone = '" . date('P') . "'");

        return $mysqli;
    } catch (Throwable $e) {
        error_log('[sitemap] database: ' . $e->getMessage());

        return null;
    }
}

/** Le colonne di una tabella, vuoto se non c'e'. Gli errori salgono: non sono «non c'e'». */
function sitemap_columns(mysqli $mysqli, string $table): array
{
    $stmt = $mysqli->prepare('SELECT COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $stmt->bind_param('s', $table);
    $stmt->execute();
    $columns = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'c');
    $stmt->close();

    return $columns;
}

function sitemap_rows(mysqli $mysqli, string $sql): array
{
    $result = $mysqli->query($sql);
    if (!$result instanceof mysqli_result) {
        throw new RuntimeException('query non riuscita');
    }

    return $result->fetch_all(MYSQLI_ASSOC);
}

// ── Voci ─────────────────────────────────────────────────────────────────────

/**
 * Una pagina: i suoi indirizzi per lingua (o uno solo, pieno, senza lingua) e
 * il resto. Diventa una <url> per lingua, e ognuna elenca tutte le altre.
 */
function sitemap_entry(array $locs, ?string $lastmod, string $changefreq, string $priority): array
{
    return ['locs' => $locs, 'lastmod' => sitemap_date($lastmod), 'changefreq' => $changefreq, 'priority' => $priority];
}

/** Una data del database in W3C, o null se manca, non vale o e' nel futuro. */
function sitemap_date(?string $date): ?string
{
    $date = trim((string)$date);
    if ($date === '' || str_starts_with($date, '0000')) {
        return null;
    }
    $time = strtotime($date);

    return $time === false || $time <= 0 || $time > time() ? null : date('c', $time);
}

/** Le pagine ferme. $lastmods: la data del contenuto piu' nuovo di alcune. */
function sitemap_pages(array $lastmods = []): array
{
    $entries = [];
    foreach (cripsum_og_registry() as $key => $row) {
        if (empty($row['sitemap']) || cripsum_og_robots($row) !== '') {
            continue;
        }
        [$changefreq, $priority] = $row['sitemap'];
        $paths = cripsum_og_paths(['key' => $key, 'lang' => 'it', 'row' => $row]);
        $entries[] = sitemap_entry(array_map('cripsum_og_abs', $paths), $lastmods[$key] ?? null, $changefreq, $priority);
    }

    return $entries;
}

/** La data dell'ultimo contenuto delle pagine che ne hanno. */
function sitemap_lastmods(mysqli $mysqli): array
{
    $out = [];
    foreach ([
        'edits' => ['edits', 'updated_at', "stato = 'pubblicato'"],
        'ohpy' => ['esports_giocatori', 'updated_at', "stato IN ('titolare', 'riserva', 'staff')"],
        'cripsumpedia/index' => ['cripsumpedia_entries', 'updated_at', "status = 'published'"],
        'shitpost' => ['shitposts', 'data_creazione', 'approvato = 1'],
        'rimasti' => ['toprimasti', 'data_creazione', 'approvato = 1'],
    ] as $key => [$table, $column, $where]) {
        if (in_array($column, sitemap_columns($mysqli, $table), true)) {
            $out[$key] = sitemap_rows($mysqli, "SELECT MAX($column) AS d FROM $table WHERE $where")[0]['d'] ?? null;
        }
    }

    return $out;
}

/** Le voci pubblicate della Cripsumpedia; in inglese solo quelle tradotte. */
function sitemap_pedia(mysqli $mysqli): array
{
    $columns = sitemap_columns($mysqli, 'cripsumpedia_entries');
    if (!$columns) {
        return [];
    }
    $has = static fn(string $c): bool => in_array($c, $columns, true);
    $english = array_filter(['title_en', 'subtitle_en', 'description_en', 'content_md_en', 'content_html_en'], $has);
    $translated = $english ? implode(' OR ', array_map(static fn(string $c): string => "TRIM(COALESCE($c, '')) <> ''", $english)) : '1 = 0';

    $rows = sitemap_rows($mysqli, "SELECT entry_type, slug, updated_at, CASE WHEN $translated THEN 1 ELSE 0 END AS translated
        FROM cripsumpedia_entries
        WHERE status = 'published'" . ($has('deleted_at') ? ' AND deleted_at IS NULL' : '') . "
        ORDER BY updated_at DESC, id DESC LIMIT " . SITEMAP_MAX_PEDIA);

    // Gli stessi nomi di cp_category_slug().
    $names = ['person' => ['persone', 'people'], 'event' => ['eventi', 'events'], 'meme' => ['meme', 'memes']];
    $entries = [];
    foreach ($rows as $row) {
        $slug = (string)$row['slug'];
        if (!isset($names[$row['entry_type']]) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $slug)) {
            continue;
        }
        $locs = ['it' => cripsum_og_abs('/it/cripsumpedia/' . $names[$row['entry_type']][0] . '/' . $slug)];
        if ((int)$row['translated'] === 1) {
            $locs['en'] = cripsum_og_abs('/en/cripsumpedia/' . $names[$row['entry_type']][1] . '/' . $slug);
        }
        $entries[] = sitemap_entry($locs, $row['updated_at'], 'weekly', '0.6');
    }

    return $entries;
}

/** I player del Team OHPY che un ospite vede. */
function sitemap_players(mysqli $mysqli): array
{
    $team = sitemap_columns($mysqli, 'esports_team');
    $player = sitemap_columns($mysqli, 'esports_giocatori');
    if (!$team || !$player) {
        return [];
    }
    $ex = in_array('mostra_ex', $team, true) ? "(g.stato = 'ex' AND t.mostra_ex = 1)" : "g.stato = 'ex'";

    $rows = sitemap_rows($mysqli, "SELECT g.slug, g.updated_at FROM esports_giocatori g
        INNER JOIN esports_team t ON t.id = g.team_id
        WHERE t.slug = 'ohpy' AND (g.stato IN ('titolare', 'riserva', 'staff') OR $ex)
        ORDER BY g.posizione ASC, g.id ASC LIMIT 200");

    $entries = [];
    foreach ($rows as $row) {
        if (preg_match('/^[a-z0-9-]{1,60}$/D', (string)$row['slug'])) {
            $path = '/ohpy/' . $row['slug'];
            $entries[] = sitemap_entry(['it' => cripsum_og_abs('/it' . $path), 'en' => cripsum_og_abs('/en' . $path)], $row['updated_at'], 'monthly', '0.5');
        }
    }

    return $entries;
}

/** Condizione su chi ha scritto o e' un account: non bannato e non in cancellazione. */
function sitemap_active_user(array $columns): string
{
    $where = ['COALESCE(u.isBannato, 0) = 0'];
    foreach (['deletion_requested_at', 'deletion_scheduled_for'] as $column) {
        if (in_array($column, $columns, true)) {
            $where[] = "u.$column IS NULL";
        }
    }

    return implode(' AND ', $where);
}

/** I post approvati. Uno spoiler e' la cosa piu' vicina al «non per tutti» che il sito conosce: resta fuori. */
function sitemap_posts(mysqli $mysqli, string $table, string $section): array
{
    $columns = sitemap_columns($mysqli, $table);
    $users = sitemap_columns($mysqli, 'utenti');
    if (!$columns || !$users) {
        return [];
    }
    $has = static fn(string $c): bool => in_array($c, $columns, true);
    $dates = array_filter(['updated_at', 'approvato_il', 'data_creazione'], $has);

    $rows = sitemap_rows($mysqli, 'SELECT p.id, COALESCE(' . implode(', ', array_map(static fn(string $c): string => "p.$c", $dates)) . ", NULL) AS d
        FROM $table p INNER JOIN utenti u ON u.id = p.id_utente
        WHERE p.approvato = 1" . ($has('is_spoiler') ? ' AND COALESCE(p.is_spoiler, 0) = 0' : '') . ($has('is_nsfw') ? ' AND COALESCE(p.is_nsfw, 0) = 0' : '') . '
            AND ' . sitemap_active_user($users) . '
        ORDER BY p.id DESC LIMIT ' . SITEMAP_MAX_POSTS);

    $entries = [];
    foreach ($rows as $row) {
        $path = '/' . $section . '?post=' . (int)$row['id'];
        $entries[] = sitemap_entry(['it' => cripsum_og_abs('/it' . $path), 'en' => cripsum_og_abs('/en' . $path)], $row['d'], 'monthly', '0.4');
    }

    return $entries;
}

/**
 * I profili che vedono tutti, all'indirizzo vero: /u/<nome> di cripsum.com e'
 * un redirect 301 (CRIPSUM_BIO_PROFILES), e in una sitemap i redirect non
 * vanno. Fuori chi ha spento «Mostrami in Esplora»: non vuole stare in un
 * elenco. Fuori anche i profili mai toccati.
 */
function sitemap_profiles(mysqli $mysqli): array
{
    $columns = sitemap_columns($mysqli, 'utenti');
    if (!$columns) {
        return [];
    }
    $has = static fn(string $c): bool => in_array($c, $columns, true);
    $where = [sitemap_active_user($columns), 'u.email_verificata = 1'];
    if ($has('profile_visibility')) {
        $where[] = "u.profile_visibility = 'public'";
    }
    if ($has('profile_discoverable')) {
        $where[] = 'u.profile_discoverable = 1';
    }
    $filled = array_filter(['bio', 'display_name', 'profile_pic', 'custom_alias', 'profile_updated_at'], $has);
    if ($filled) {
        $where[] = '(' . implode(' OR ', array_map(static fn(string $c): string => "COALESCE(u.$c, '') <> ''", $filled)) . ')';
    }

    $rows = sitemap_rows($mysqli, 'SELECT u.username, ' . ($has('custom_alias') ? 'u.custom_alias' : "'' AS custom_alias") . ', ' . ($has('profile_updated_at') ? 'u.profile_updated_at' : 'NULL') . ' AS d
        FROM utenti u WHERE ' . implode(' AND ', $where) . '
        ORDER BY u.id ASC LIMIT ' . SITEMAP_MAX_PROFILES);

    $entries = [];
    foreach ($rows as $row) {
        $name = CRIPSUM_BIO_PROFILES ? cripsum_bio_profile_name($row) : strtolower((string)$row['username']);
        // Lo stesso formato che accetta l'.htaccess.
        if (preg_match(CRIPSUM_BIO_PROFILES ? '/^[a-zA-Z0-9_-]{3,30}$/D' : '/^[a-zA-Z0-9_]{3,20}$/D', $name)) {
            // Host scritto qui: quello della richiesta non deve finire in una copia che leggono tutti.
            $entries[] = sitemap_entry([(CRIPSUM_BIO_PROFILES ? 'https://bio.cripsum.com/' : cripsum_og_site_url() . '/u/') . $name], $row['d'], 'weekly', '0.5');
        }
    }

    return $entries;
}

// ── XML ──────────────────────────────────────────────────────────────────────

/** @return array{0: string, 1: bool} l'XML, e se c'e' tutto */
function sitemap_build(?mysqli $mysqli): array
{
    $complete = $mysqli !== null;
    $section = static function (callable $read) use ($mysqli, &$complete): array {
        if ($mysqli === null) {
            return [];
        }
        try {
            return $read($mysqli);
        } catch (Throwable $e) {
            $complete = false;
            error_log('[sitemap] ' . $e->getMessage());

            return [];
        }
    };

    $entries = array_merge(
        sitemap_pages($section('sitemap_lastmods')),
        $section('sitemap_players'),
        $section('sitemap_pedia'),
        $section('sitemap_profiles'),
        $section(static fn(mysqli $db): array => sitemap_posts($db, 'shitposts', 'shitpost')),
        $section(static fn(mysqli $db): array => sitemap_posts($db, 'toprimasti', 'rimasti'))
    );

    return [sitemap_xml($entries), $complete];
}

function sitemap_xml(array $entries): string
{
    $h = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE | ENT_XML1, 'UTF-8');
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
    $seen = [];

    foreach ($entries as $entry) {
        $links = '';
        if (isset($entry['locs']['it'], $entry['locs']['en'])) {
            foreach ($entry['locs'] + ['x-default' => $entry['locs']['it']] as $lang => $loc) {
                $links .= '    <xhtml:link rel="alternate" hreflang="' . $lang . '" href="' . $h($loc) . '"/>' . "\n";
            }
        }
        foreach ($entry['locs'] as $loc) {
            if (isset($seen[$loc]) || count($seen) >= SITEMAP_MAX_URLS) {
                continue;
            }
            $seen[$loc] = true;
            $xml .= "  <url>\n    <loc>" . $h($loc) . "</loc>\n" . $links
                . ($entry['lastmod'] !== null ? '    <lastmod>' . $entry['lastmod'] . "</lastmod>\n" : '')
                . '    <changefreq>' . $entry['changefreq'] . "</changefreq>\n    <priority>" . $entry['priority'] . "</priority>\n  </url>\n";
        }
    }

    return $xml . "</urlset>\n";
}

// ── Copie su disco ───────────────────────────────────────────────────────────

/** La cartella privata delle copie, o '' se non si puo' usare (allora si rifa' ogni volta). */
function sitemap_dir(): string
{
    $dir = dirname(__DIR__) . '/secure/sitemap';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        return '';
    }
    $guard = $dir . '/.htaccess';
    if (!is_file($guard) && @file_put_contents($guard, "# Copia della sitemap: esce solo da sitemap.php.\n"
        . "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
        . "<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n") === false) {
        return '';
    }

    return is_writable($dir) ? $dir : '';
}

/** Il contenuto di una copia non piu' vecchia di $age secondi, o null. */
function sitemap_read(string $file, int $age): ?array
{
    $time = is_file($file) ? (int)@filemtime($file) : 0;
    if ($time === 0 || time() - $time > $age) {
        return null;
    }
    $xml = (string)@file_get_contents($file);

    return str_starts_with($xml, '<?xml') && str_ends_with(rtrim($xml), '</urlset>') ? ['xml' => $xml, 'time' => $time] : null;
}

function sitemap_write(string $file, string $xml): void
{
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $xml) !== strlen($xml) || !@rename($tmp, $file)) {
        @unlink($tmp);
    }
}

/**
 * La sitemap da mandare: la copia, o una nuova quando e' scaduta. La rifa' una
 * richiesta sola; le altre intanto ricevono quella vecchia.
 *
 * @return array{xml: string, time: int}
 */
function sitemap_get(): array
{
    $dir = sitemap_dir();
    if ($dir === '') {
        $mysqli = sitemap_connect();

        return ['xml' => sitemap_build($mysqli)[0], 'time' => time()];
    }

    $full = $dir . '/sitemap.xml';
    $partial = $dir . '/incompleta.xml';

    if ($fresh = sitemap_read($full, SITEMAP_TTL)) {
        return $fresh;
    }
    // Da poco non e' riuscita: non si riprova a ogni richiesta.
    if ($recent = sitemap_read($partial, SITEMAP_RETRY)) {
        return sitemap_read($full, SITEMAP_KEEP) ?? $recent;
    }

    $lock = @fopen($dir . '/lock', 'c');
    $mine = $lock !== false && flock($lock, LOCK_EX | LOCK_NB);
    if (!$mine && ($old = sitemap_read($full, SITEMAP_KEEP))) {
        return $old;
    }

    try {
        [$xml, $complete] = sitemap_build(sitemap_connect());
        sitemap_write($complete ? $full : $partial, $xml);
        if ($complete) {
            @unlink($partial);
        }
    } finally {
        if ($lock !== false) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    return (!$complete ? sitemap_read($full, SITEMAP_KEEP) : null) ?? ['xml' => $xml, 'time' => time()];
}
