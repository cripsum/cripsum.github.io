<?php
declare(strict_types=1);

/**
 * L'immagine di un'anteprima, 1200×630 (includes/og/card.php).
 *
 *   GET /api/og/card.php?p=<pagina del registro>&l=it|en&v=<impronta>
 *   GET /api/og/card.php?t=<tipo>&id=<numero>&l=it|en&v=<impronta>
 *
 * Nessun testo libero: si disegna solo quello che sta nel registro o nel
 * database. v serve ai social, che tengono le anteprime per indirizzo: cambia
 * quando cambia la card. Il server la usa solo per sapere se l'indirizzo e'
 * aggiornato. Quando qualcosa non va, l'immagine del sito.
 */

require_once __DIR__ . '/../../includes/cripsum_og.php';

function og_card_fallback(): never
{
    header('Cache-Control: public, max-age=300');
    header('Location: ' . CRIPSUM_OG_DEFAULT_IMAGE, true, 302);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}

$param = static fn(string $name): string => is_string($_GET[$name] ?? null) ? $_GET[$name] : '';
$cardLang = $param('l') === 'en' ? 'en' : 'it';
$cardSpec = null;

if (!cripsum_og_cards_ready()) {
    og_card_fallback();
}

if ($param('p') !== '') {
    // Una pagina: basta il registro, niente sessione e niente database.
    $cardSpec = cripsum_og_card_route($param('p'), $cardLang);
} elseif (in_array($param('t'), CRIPSUM_OG_CARD_TYPES, true) && preg_match('/^[1-9][0-9]{0,9}$/D', $param('id'))) {
    // Risposta pubblica: nessuna sessione e mai cookie d'accesso.
    define('CRIPSUM_NO_AUTH_COOKIES', true);
    define('CRIPSUM_STATELESS_REQUEST', true);
    require_once __DIR__ . '/../../config/database.php';
    // Senza sessione la guardia non ferma nessuno: a sito chiuso si chiude qui.
    if (!empty(cripsum_maintenance_state($mysqli)['enabled'])) {
        og_card_fallback();
    }
    $cardSpec = cripsum_og_card_entity($mysqli, $param('t'), (int)$param('id'), $cardLang);
}

if ($cardSpec === null) {
    og_card_fallback();
}

try {
    $cardJpeg = cripsum_og_card_jpeg($cardSpec);
} catch (Throwable $e) {
    error_log('[og] card: ' . $e->getMessage());
    $cardJpeg = null;
}
if ($cardJpeg === null) {
    og_card_fallback();
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . strlen($cardJpeg));
// Un indirizzo aggiornato non cambia piu'; uno vecchio o scritto a mano scade presto.
$cardFresh = hash_equals(cripsum_og_card_hash(cripsum_og_card_clean($cardSpec)), $param('v'));
header('Cache-Control: public, max-age=' . ($cardFresh ? 86400 : 300));
if ($method !== 'HEAD') {
    echo $cardJpeg;
}
