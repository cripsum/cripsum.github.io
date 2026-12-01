<?php
declare(strict_types=1);

/**
 * I programmi che leggono una pagina per farne l'anteprima in una chat.
 *
 * Non ci sono i motori di ricerca (a loro il sito risponde come a chiunque), e
 * nemmeno i browser dentro le app: quelli hanno un altro User-Agent
 * («Telegram-Android», «FBAN») e dietro c'e' una persona.
 *
 * Lo carica config/session_init.php a ogni richiesta: il resto di includes/og
 * si apre solo quando serve.
 */
const CRIPSUM_PREVIEW_BOTS = '~Discordbot|WhatsApp/|TelegramBot|Twitterbot|facebookexternalhit|Facebot|Slackbot|LinkedInBot|redditbot|SkypeUriPreview|Mastodon/|Bluesky Cardyb|Iframely|Embedly~i';

function cripsum_og_is_preview_bot(?string $agent = null): bool
{
    return preg_match(CRIPSUM_PREVIEW_BOTS, $agent ?? (string)($_SERVER['HTTP_USER_AGENT'] ?? '')) === 1;
}

/**
 * Vero se a chiedere e' uno di quei bot e la pagina si apre solo da collegati.
 * Con un cookie di sessione o di «Resta connesso» c'e' una persona, qualunque
 * User-Agent dichiari. Va chiamata dopo session_name().
 */
function cripsum_og_is_preview_request(): bool
{
    if (!cripsum_og_is_preview_bot()
        || !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)
        || isset($_COOKIE[session_name()]) || isset($_COOKIE[cripsum_auth_cookie_name()])) {
        return false;
    }

    require_once __DIR__ . '/route.php';

    return !empty(cripsum_og_route()['row']['login']);
}

/**
 * La risposta ai bot: i tag della pagina e nient'altro. Non legge la sessione
 * e non stampa dati di nessuno, quindi chi si finge un bot vede solo questo.
 * $page come in cripsum_og_resolve(). Col database, una pagina che ha un
 * contenuto pubblico del momento (il banner della Lootbox) mostra quello.
 */
function cripsum_og_preview_page(array $page = [], ?mysqli $mysqli = null): never
{
    require_once __DIR__ . '/../cripsum_og.php';

    $route = cripsum_og_route();
    $content = $route['row']['content'] ?? null;
    if ($mysqli !== null && $content !== null) {
        try {
            $page['meta'] = $content($mysqli, $route['lang']);
        } catch (Throwable $e) {
            // Restano i testi del registro.
            error_log('[og] ' . $route['key'] . ': ' . $e->getMessage());
        }
    }

    $og = cripsum_og_resolve($page);
    $lang = $og['lang'];

    http_response_code(200);
    header('Content-Type: text/html; charset=utf-8');
    // Nessuna cache puo' tenerla: a una persona va servito il login.
    header('Cache-Control: no-store, private');
    header('Vary: User-Agent');
    ?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= cripsum_og_h($og['title']) ?></title>
<?php cripsum_og_head($og); ?>
</head>

<body>
    <h1><?= cripsum_og_h($og['title']) ?></h1>
    <p><?= cripsum_og_h($og['description']) ?></p>
    <p><a href="https://cripsum.com/<?= $lang ?>/accedi"><?= $lang === 'en' ? 'Log in' : 'Accedi' ?></a></p>
</body>

</html>
<?php
    exit;
}
