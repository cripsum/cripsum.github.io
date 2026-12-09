<?php
/**
 * GODO! — «è cambiato qualcosa al tavolo?» senza database.
 *
 * Il tavolo lo chiede circa una volta al secondo, la lobby ogni pochi
 * secondi: si legge solo il timbro della stanza (includes/realtime.php,
 * chiave g:<stanza>) o quello della lista delle stanze (gl). MySQL non si
 * tocca mai; quando la versione cambia, o il tempo del turno e' scaduto, il
 * browser chiede api/godo/state.php.
 *
 * GET r=<stanza> → {ok, now, v, rv, st, dl, ev, ch, rr, oc, m}
 *   v   versione del timbro (sale a ogni cambiamento; -1 = non ancora scritto)
 *   rv  versione della stanza (persone, regole)   st  stato (lobby, playing, closed)
 *   dl  scadenza del turno (unix, 0 = nessuna)     ev  ultimo evento della mano
 *   ch  ultimo messaggio di chat   rr  ultima reazione   oc  posti occupati   m  mano in corso
 * GET l=1 → {ok, now, v} della lista delle stanze pubbliche.
 *
 * Presenza: chi chiede per una stanza vi lascia l'ora (al massimo ogni 10
 * secondi): se un giocatore sparisce per 45 secondi al suo posto gioca
 * l'autopilota. Nel timbro non c'e' niente di privato: le carte le decide
 * state.php.
 */
require_once __DIR__ . '/../rt/_light.php';

$user = rt_light_user();
cripsum_release_session();

if (rt_dir() === '') {
    rt_json(['ok' => true, 'off' => true, 'now' => time()]);
}
$now = time();

if (!empty($_GET['l'])) {
    $list = rt_read('gl');
    rt_json(['ok' => true, 'now' => $now, 'v' => isset($list['v']) ? (int)$list['v'] : -1]);
}

$roomId = (int)($_GET['r'] ?? 0);
if ($roomId <= 0) {
    rt_json(['ok' => false, 'error' => 'room'], 400);
}
$key = 'g:' . $roomId;
$stamp = rt_read($key);
$uid = (int)$user['id'];

// La presenza si scrive solo su un timbro che esiste (una stanza vera) e solo ogni 10 secondi.
if ($stamp && ($now - (int)($stamp['p'][$uid] ?? 0)) >= 10) {
    rt_update($key, static function (array $data) use ($uid, $now): array {
        $p = is_array($data['p'] ?? null) ? $data['p'] : [];
        $p[$uid] = $now;
        // Chi non si vede da dieci minuti esce dall'elenco.
        foreach ($p as $id => $at) {
            if ($now - (int)$at > 600) {
                unset($p[$id]);
            }
        }
        $data['p'] = $p;
        return $data;
    });
}

rt_json([
    'ok' => true,
    'now' => $now,
    'v' => isset($stamp['v']) ? (int)$stamp['v'] : -1,
    'rv' => (int)($stamp['rv'] ?? 0),
    'st' => (string)($stamp['st'] ?? ''),
    'dl' => (int)($stamp['dl'] ?? 0),
    'ev' => (int)($stamp['ev'] ?? 0),
    'ch' => (int)($stamp['ch'] ?? 0),
    'rr' => (int)($stamp['r'] ?? 0),
    'oc' => (int)($stamp['oc'] ?? 0),
    'm' => (int)($stamp['m'] ?? 0),
]);
