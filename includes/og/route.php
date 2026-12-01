<?php
declare(strict_types=1);

/**
 * Dalla richiesta alla riga del registro (includes/og/registry.php): che
 * pagina e', in che lingua, e qual e' il suo indirizzo vero.
 *
 * Si guarda il file che gira, non l'indirizzo chiesto: /it/ohpy, /it/ohpy.php
 * e /it/ohpy/<player> sono la stessa pagina.
 */

function cripsum_og_registry(): array
{
    static $registry = null;

    return $registry ??= require __DIR__ . '/registry.php';
}

/** Il file che gira, dalla radice del sito e senza barra davanti: 'it/ohpy.php'. */
function cripsum_og_script(): string
{
    $root = str_replace('\\', '/', (string)realpath(dirname(__DIR__, 2)));
    $script = str_replace('\\', '/', (string)realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')));

    if ($root !== '' && str_starts_with($script, $root . '/')) {
        return substr($script, strlen($root) + 1);
    }

    return ltrim((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/');
}

/**
 * La pagina di questa richiesta.
 *
 * @return array{key: string, lang: string, row: ?array} row e' null quando la pagina non e' nel registro
 */
function cripsum_og_route(): array
{
    $script = (string)preg_replace('/\.php$/', '', cripsum_og_script());
    $key = (string)preg_replace('~^(?:it|en)/~', '', $script);
    $row = cripsum_og_registry()[$key] ?? null;

    return ['key' => $key, 'lang' => cripsum_og_lang($script, $row), 'row' => $row];
}

/** La lingua della pagina: dal file, dalla Cripsumpedia, dall'indirizzo, dal visitatore. */
function cripsum_og_lang(string $script = '', ?array $row = null): string
{
    $first = static fn(string $path): string => explode('/', trim($path, '/'))[0];
    $candidates = [$first($script)];

    if (str_starts_with($script, 'cripsumpedia/')) {
        // La stessa regola di cp_detect_lang().
        $candidates[] = is_string($_GET['lang'] ?? null) ? $_GET['lang'] : '';
        $candidates[] = $first(cripsum_og_request_path());
        $candidates[] = 'it';
    }

    $candidates[] = $first(cripsum_og_request_path());
    $candidates[] = function_exists('cripsum_preferred_lang') ? cripsum_preferred_lang() : 'it';

    $lang = 'it';
    foreach ($candidates as $candidate) {
        if (in_array($candidate, ['it', 'en'], true)) {
            $lang = $candidate;
            break;
        }
    }

    // Una pagina che esiste in una lingua sola parla quella.
    if ($row !== null && !isset($row[$lang])) {
        $lang = isset($row['it']) ? 'it' : 'en';
    }

    return $lang;
}

/** Il percorso chiesto, senza query: '/it/tos'. */
function cripsum_og_request_path(): string
{
    $path = explode('#', explode('?', (string)($_SERVER['REQUEST_URI'] ?? '/'), 2)[0], 2)[0];

    return '/' . ltrim($path, '/');
}

/**
 * L'indirizzo vero della pagina in ogni lingua in cui esiste:
 * ['it' => '/it/tos', 'en' => '/en/tos']. Vuoto se lo sa solo la pagina.
 * La query cade tutta, tranne quella che cambia contenuto.
 */
function cripsum_og_paths(array $route): array
{
    $row = $route['row'];
    if ($row === null || !empty($row['global']) || (array_key_exists('path', $row) && $row['path'] === null)) {
        return [];
    }

    $path = $row['path'] ?? $route['key'];

    foreach ($row['sub'] ?? [] as $param) {
        $value = $_GET[$param] ?? '';
        if (!is_string($value) || !preg_match('/^[A-Za-z0-9_-]{1,80}$/D', $value)) {
            break;
        }
        $path .= '/' . $value;
    }

    $query = [];
    foreach ($row['query'] ?? [] as $param) {
        $value = is_string($_GET[$param] ?? null) ? (int)$_GET[$param] : 0;
        if ($value > 0) {
            $query[$param] = $value;
        }
    }
    $path .= $query ? '?' . http_build_query($query) : '';

    $paths = [];
    foreach (['it', 'en'] as $lang) {
        if (isset($row[$lang])) {
            $paths[$lang] = '/' . $lang . '/' . $path;
        }
    }

    return $paths;
}

/** Cosa dire ai motori di ricerca: '' quando la pagina e' pubblica. */
function cripsum_og_robots(?array $row): string
{
    foreach ($row['noindex_if'] ?? [] as $param) {
        if (!empty($_GET[$param])) {
            return 'noindex, nofollow';
        }
    }

    return (string)($row['robots'] ?? '');
}
