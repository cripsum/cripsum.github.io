<?php

/**
 * Consenso ai cookie: cosa ha scelto chi visita e i lettori esterni bloccati.
 *
 * Tre gruppi, e solo due si possono spegnere:
 * - necessari: sessione, accesso, lingua, sicurezza, pagamenti. Sempre attivi;
 * - statistiche: Google Analytics. Spento finche' non dici di si';
 * - contenuti esterni: i lettori di YouTube, Spotify, Streamable e gli altri
 *   embed dei profili. Spenti finche' non dici di si': al loro posto c'e' un
 *   riquadro con «Carica».
 *
 * La scelta sta nel cookie cripsum_consent, scritto da assets/global/consent.js
 * (che disegna anche il banner) e valido su cripsum.com e bio.cripsum.com:
 *
 *   <versione>.<statistiche 0|1>.<contenuti esterni 0|1>.<quando, in secondi>
 *
 * Chi e' connesso ha la scelta anche nell'account (tabella
 * utenti_consenso_cookie, migrations/2026_12_25_consenso_cookie.sql), cosi'
 * la ritrova su ogni browser e dispositivo. Tra cookie e account vince la
 * scelta piu' recente:
 * - account piu' recente (scelto su un altro dispositivo): la pagina lo usa
 *   subito e consent.js lo riscrive nel cookie (cripsum_consent_head());
 * - cookie piu' recente (scelto prima di entrare): va nell'account.
 * Ogni nuova scelta da connesso la salva api/cookie_consent.php.
 *
 * Una scelta vale 6 mesi (CRIPSUM_CONSENT_MAX_AGE), poi il banner la richiede.
 *
 * Se cambia quello che il sito chiede, si alza CRIPSUM_CONSENT_VERSION qui e
 * VERSION in consent.js: il banner torna a tutti.
 */

const CRIPSUM_CONSENT_VERSION = 1;
const CRIPSUM_CONSENT_MAX_AGE = 182 * 24 * 60 * 60; // uguale a MAX_AGE in consent.js

/**
 * La scelta che vale per questa pagina: la piu' recente tra cookie e account.
 *
 * @return array{decided: bool, analytics: bool, media: bool, time: int}
 */
function cripsum_consent(): array
{
    static $state = null;
    if ($state !== null) return $state;

    $none = ['decided' => false, 'analytics' => false, 'media' => false, 'time' => 0];
    $cookie = cripsum_consent_parse((string)($_COOKIE['cripsum_consent'] ?? '')) ?? $none;

    $userId = (int)($_SESSION['user_id'] ?? 0);
    $mysqli = $GLOBALS['mysqli'] ?? null;
    if ($userId <= 0 || !$mysqli instanceof mysqli) return $state = $cookie;

    $account = cripsum_consent_account($mysqli, $userId);
    if ($account !== null && $account['time'] >= $cookie['time']) return $state = $account;

    // Scelta fatta in questo browser e non ancora nell'account (per esempio
    // prima di entrare): la porta nell'account.
    if ($cookie['decided']) {
        cripsum_consent_save($mysqli, $userId, $cookie['analytics'], $cookie['media'], $cookie['time']);
    }
    return $state = $cookie;
}

/** Il cookie letto, o null se manca, e' di un'altra versione o e' scaduto. */
function cripsum_consent_parse(string $raw): ?array
{
    $parts = explode('.', $raw);
    if (count($parts) < 4 || (int)$parts[0] !== CRIPSUM_CONSENT_VERSION) return null;
    $time = (int)$parts[3];
    if ($time <= 0 || $time < time() - CRIPSUM_CONSENT_MAX_AGE) return null;
    return ['decided' => true, 'analytics' => $parts[1] === '1', 'media' => $parts[2] === '1', 'time' => $time];
}

/** La scelta salvata nell'account, o null (nessuna, scaduta, tabella assente). */
function cripsum_consent_account(mysqli $mysqli, int $userId): ?array
{
    try {
        $stmt = $mysqli->prepare('SELECT versione, statistiche, contenuti_esterni, scelto_il FROM utenti_consenso_cookie WHERE utente_id = ?');
        if (!$stmt) return null;
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    } catch (Throwable $e) {
        return null; // migration non ancora eseguita
    }
    if (!$row || (int)$row['versione'] !== CRIPSUM_CONSENT_VERSION) return null;
    $time = (int)$row['scelto_il'];
    if ($time < time() - CRIPSUM_CONSENT_MAX_AGE) return null;
    return ['decided' => true, 'analytics' => (int)$row['statistiche'] === 1, 'media' => (int)$row['contenuti_esterni'] === 1, 'time' => $time];
}

/**
 * Salva una scelta nell'account. Una scelta piu' vecchia di quella gia'
 * salvata non la sovrascrive (due dispositivi che scrivono insieme).
 */
function cripsum_consent_save(mysqli $mysqli, int $userId, bool $analytics, bool $media, int $time): bool
{
    try {
        $version = CRIPSUM_CONSENT_VERSION;
        $a = $analytics ? 1 : 0;
        $m = $media ? 1 : 0;
        $stmt = $mysqli->prepare(
            'INSERT INTO utenti_consenso_cookie (utente_id, versione, statistiche, contenuti_esterni, scelto_il) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                statistiche = IF(VALUES(scelto_il) >= scelto_il OR versione <> VALUES(versione), VALUES(statistiche), statistiche),
                contenuti_esterni = IF(VALUES(scelto_il) >= scelto_il OR versione <> VALUES(versione), VALUES(contenuti_esterni), contenuti_esterni),
                scelto_il = IF(VALUES(scelto_il) >= scelto_il OR versione <> VALUES(versione), VALUES(scelto_il), scelto_il),
                versione = VALUES(versione)'
        );
        if (!$stmt) return false;
        $stmt->bind_param('iiiii', $userId, $version, $a, $m, $time);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Per head-import.php: dice a consent.js se chi guarda e' connesso e, se
 * l'account ha una scelta piu' recente del cookie, quale (da riscrivere nel
 * cookie di questo browser).
 */
function cripsum_consent_head(): string
{
    if ((int)($_SESSION['user_id'] ?? 0) <= 0) return '';
    $state = cripsum_consent();
    $data = ['account' => true, 'state' => $state['decided'] ? [
        'analytics' => $state['analytics'],
        'media' => $state['media'],
        'time' => $state['time'],
    ] : null];
    return '<script>window.cripsumConsentAccount = ' . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>';
}

/**
 * Un iframe di un servizio esterno, che parte solo con il permesso.
 *
 * Con il permesso esce l'iframe com'e'. Senza, esce il riquadro «Carica» della
 * stessa altezza, con l'iframe chiuso in un <template>: il browser non lo
 * apre e non contatta il servizio finche' consent.js non lo tira fuori.
 *
 * $attrs sono gli attributi dell'iframe (src compreso); $service e' youtube,
 * spotify, streamable oppure un altro nome (embed personalizzati).
 */
function cripsum_consent_iframe(array $attrs, string $service, string $lang = 'it'): string
{
    $h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    $service = strtolower(trim($service));
    $attrs['data-consent'] = 'media';
    $attrs['data-consent-service'] = $service;

    $iframe = '<iframe';
    foreach ($attrs as $name => $value) {
        if ($value === null || $value === false) continue;
        $iframe .= ' ' . $h($name) . ($value === true ? '' : '="' . $h($value) . '"');
    }
    $iframe .= '></iframe>';

    if (cripsum_consent()['media']) return $iframe;
    return cripsum_consent_gate($iframe, (string)($attrs['src'] ?? ''), (int)($attrs['height'] ?? 0), $service, $lang);
}

/**
 * Per l'HTML gia' pronto (le voci di Cripsumpedia, salvate nel database):
 * ogni <iframe data-consent="media"> diventa il riquadro «Carica», se manca
 * il permesso. Con il permesso l'HTML resta com'e'.
 */
function cripsum_consent_gate_html(string $html, string $lang = 'it'): string
{
    if (cripsum_consent()['media'] || stripos($html, 'data-consent="media"') === false) return $html;

    return (string)preg_replace_callback('~<iframe\b[^>]*\bdata-consent="media"[^>]*>\s*</iframe>~i', static function (array $m) use ($lang): string {
        $attr = static function (string $name) use ($m): string {
            return preg_match('~\s' . $name . '="([^"]*)"~i', $m[0], $a) ? html_entity_decode($a[1], ENT_QUOTES, 'UTF-8') : '';
        };
        return cripsum_consent_gate($m[0], $attr('src'), (int)$attr('height'), strtolower($attr('data-consent-service')), $lang);
    }, $html);
}

/** Il riquadro «Carica», con l'iframe chiuso nel <template>. Uguale a makeGate() in consent.js. */
function cripsum_consent_gate(string $iframe, string $src, int $height, string $service, string $lang): string
{
    $h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    $en = $lang === 'en';
    $info = cripsum_consent_service($service, $src, $en);
    $style = $height > 0 ? ' style="height:' . $height . 'px"' : '';

    return '<div class="cookie-gate" data-consent-gate' . $style . '>'
        . '<template>' . $iframe . '</template>'
        . '<div class="cookie-gate__in">'
        . '<i class="' . $h($info['icon']) . ' cookie-gate__icon" aria-hidden="true"></i>'
        . '<p class="cookie-gate__name">' . $h($info['label']) . '</p>'
        . '<p class="cookie-gate__note">' . $h($en ? $info['name'] . ' may save its own cookies.' : $info['name'] . ' può salvare i suoi cookie.') . '</p>'
        . '<div class="cookie-gate__actions">'
        . '<button type="button" class="cookie-gate__btn" data-consent-load>' . ($en ? 'Load' : 'Carica') . '</button>'
        . '<button type="button" class="cookie-gate__btn cookie-gate__btn--quiet" data-consent-always>' . ($en ? 'Always load' : 'Carica sempre') . '</button>'
        . '</div>'
        . '</div>'
        . '</div>';
}

/**
 * Nome, icona e titolo del riquadro di un servizio. Tenuti uguali a SERVICES
 * in consent.js, che disegna lo stesso riquadro per i lettori aperti da JS.
 *
 * @return array{name: string, label: string, icon: string}
 */
function cripsum_consent_service(string $service, string $src, bool $en): array
{
    return match ($service) {
        'youtube' => ['name' => 'YouTube', 'label' => $en ? 'YouTube video' : 'Video di YouTube', 'icon' => 'fa-brands fa-youtube'],
        'spotify' => ['name' => 'Spotify', 'label' => $en ? 'Spotify player' : 'Lettore di Spotify', 'icon' => 'fa-brands fa-spotify'],
        'streamable' => ['name' => 'Streamable', 'label' => $en ? 'Streamable video' : 'Video di Streamable', 'icon' => 'fa-solid fa-film'],
        default => (static function () use ($src, $en): array {
            $host = preg_replace('/^www\./i', '', (string)parse_url($src, PHP_URL_HOST)) ?: ($en ? 'This site' : 'Questo sito');
            return ['name' => $host, 'label' => $en ? 'External content' : 'Contenuto esterno', 'icon' => 'fa-solid fa-up-right-from-square'];
        })(),
    };
}
