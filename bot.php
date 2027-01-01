<?php
/**
 * cripsum.com/bot: l'indirizzo corto del pannello di Poppy, quello scritto
 * nella sua attivita' su Discord. Porta a /it/bot o /en/bot.
 *
 * Prima la lingua gia' scelta sul sito (il cookie cripsum_lang, scritto da
 * config/session_init.php quando si apre una pagina /it/ o /en/), poi quella
 * del browser, e inglese in tutti gli altri casi. Non apre la sessione: per
 * decidere basta la richiesta.
 */

/** La lingua preferita fra italiano e inglese secondo il browser, o ''. */
function bot_browser_lang(string $header): string
{
    $best = '';
    $bestWeight = 0.0;

    foreach (explode(',', strtolower(substr($header, 0, 500))) as $entry) {
        $parts = explode(';', trim($entry));
        $lang = explode('-', trim($parts[0]))[0];
        if ($lang !== 'it' && $lang !== 'en') {
            continue;
        }

        $weight = 1.0;
        foreach (array_slice($parts, 1) as $option) {
            if (preg_match('/^\s*q\s*=\s*([01](?:\.\d{1,3})?)\s*$/', $option, $match)) {
                $weight = (float)$match[1];
            }
        }

        // A parita' di peso vince la prima scritta.
        if ($weight > $bestWeight) {
            $best = $lang;
            $bestWeight = $weight;
        }
    }

    return $best;
}

$lang = $_COOKIE['cripsum_lang'] ?? '';
if ($lang !== 'it' && $lang !== 'en') {
    $lang = bot_browser_lang((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) ?: 'en';
}

// Temporaneo e mai in cache: la risposta cambia da persona a persona.
header('Cache-Control: no-store');
header('Vary: Accept-Language, Cookie');
header('Location: /' . $lang . '/bot', true, 302);
