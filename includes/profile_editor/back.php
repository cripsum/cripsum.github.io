<?php

/**
 * Dove porta la freccia «Indietro» dell'editor: alla pagina da cui si e' arrivati
 * (impostazioni, shop, bio.cripsum.com, il proprio profilo...).
 *
 * La provenienza viene dal Referer. Da cripsum.com a bio il browser ne manda
 * solo l'host, quindi cripsum.com aggiunge la pagina in ?from= quando rimanda
 * all'editor su bio. Valgono solo pagine dei nostri due siti. La pagina resta
 * nella sessione: cambio lingua, accesso e collegamento di Discord ripassano
 * dall'editor senza farla perdere.
 */

/** Passaggi dell'editor stesso, dell'accesso e del pagamento: non sono «la pagina di prima». */
const PE_BACK_SKIP = '#^/(?:(?:it|en)/)?(?:editor|edit-profile|accedi|registrati|checkout[\w-]*|api|auth)(?:\.php)?(?:[/?]|$)#i';

/** [sito, percorso] della pagina di provenienza, o null se non e' una delle nostre. */
function pe_back_referer(): ?array
{
    $url = parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''));
    if (!is_array($url) || empty($url['host'])) {
        return null;
    }
    $origin = ($url['scheme'] ?? '') . '://' . preg_replace('/^www\./', '', strtolower($url['host'])) . (isset($url['port']) ? ':' . $url['port'] : '');
    foreach (['main', 'bio'] as $site) {
        if ($origin === cripsum_site_origin($site)) {
            $path = cripsum_safe_return_path(($url['path'] ?? '/') . (isset($url['query']) ? '?' . $url['query'] : ''));

            return preg_match(PE_BACK_SKIP, $path) ? null : [$site, $path];
        }
    }

    return null;
}

/** L'indirizzo della freccia «Indietro»; $fallback se non si sa da dove si viene. */
function pe_back_url(string $fallback): string
{
    $from = cripsum_safe_return_path(is_string($_GET['from'] ?? null) ? $_GET['from'] : '', '');
    $back = $from !== '' && !preg_match(PE_BACK_SKIP, $from) ? ['main', $from] : pe_back_referer();

    if ($back !== null) {
        $_SESSION['editor_back'] = $back;
    } else {
        $back = $_SESSION['editor_back'] ?? null;
    }
    if (!is_array($back)) {
        return $fallback;
    }

    return $back[0] === 'bio' ? cripsum_bio_url($back[1]) : cripsum_main_url($back[1]);
}
