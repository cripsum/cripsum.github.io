<?php

/**
 * Eventi live delle lootbox: il timbro del tempo reale (`ge`).
 *
 * Sta in un file a parte perche' lo legge api/rt/poll.php, che gira senza
 * database a ogni giro di controllo di ogni pagina aperta. Qui niente
 * MySQL: solo il file di includes/realtime.php.
 *
 * Cosa c'e' nel timbro:
 *   v     versione: cambia a ogni evento lanciato, fermato o annunciato;
 *   ev    gli eventi per tutti o per un banner, in corso o programmati
 *         (id, nome, immagine, tema, inizio, fine, banner). Le Benedizioni
 *         per un utente solo non ci sono: arrivano nel suo timbro personale;
 *   next  quando parte il prossimo evento non ancora annunciato (0 = nessuno);
 *   claim chi sta annunciando (orario): una richiesta sola apre il database.
 */

require_once __DIR__ . '/../realtime.php';

const GACHA_EVENTS_STAMP = 'ge';
const GACHA_EVENTS_CLAIM_S = 20;

/** Il timbro com'e' adesso (vuoto se non c'e' o se i timbri sono spenti). */
function gacha_events_stamp(): array
{
    return function_exists('rt_read') && rt_dir() !== '' ? rt_read(GACHA_EVENTS_STAMP) : [];
}

/** Quello che serve al browser: versione ed eventi. */
function gacha_events_stamp_public(array $stamp): array
{
    return [
        'v' => (int)($stamp['v'] ?? 0),
        'ev' => is_array($stamp['ev'] ?? null) ? array_values($stamp['ev']) : [],
    ];
}

/**
 * Un evento programmato e' partito e nessuno l'ha annunciato: prenota
 * l'annuncio per questa richiesta. Vero solo per chi vince la prenotazione;
 * se l'annuncio non va a buon fine, dopo GACHA_EVENTS_CLAIM_S secondi ci
 * riprova qualcun altro.
 */
function gacha_events_stamp_claim(array $stamp): bool
{
    $now = time();
    $next = (int)($stamp['next'] ?? 0);
    if ($next <= 0 || $next > $now || (int)($stamp['claim'] ?? 0) > $now - GACHA_EVENTS_CLAIM_S) {
        return false;
    }

    $won = false;
    rt_update(GACHA_EVENTS_STAMP, static function (array $data) use ($now, &$won): ?array {
        $next = (int)($data['next'] ?? 0);
        if ($next <= 0 || $next > $now || (int)($data['claim'] ?? 0) > $now - GACHA_EVENTS_CLAIM_S) {
            return null;
        }
        $data['claim'] = $now;
        $won = true;
        return $data;
    });
    return $won;
}

/** Riscrive il timbro con gli eventi attuali e una versione nuova. */
function gacha_events_stamp_write(array $items, int $next): void
{
    if (!function_exists('rt_update') || rt_dir() === '') {
        return;
    }
    rt_update(GACHA_EVENTS_STAMP, static function (array $data) use ($items, $next): array {
        // Parte dall'orologio, come i numeri degli altri timbri: se il file
        // sparisce, la versione nuova non coincide con quella che i browser
        // ricordano.
        $data['v'] = max((int)($data['v'] ?? 0) + 1, (int)floor(microtime(true) * 1000));
        $data['ev'] = array_values($items);
        $data['next'] = $next;
        $data['claim'] = 0;
        return $data;
    });
}
