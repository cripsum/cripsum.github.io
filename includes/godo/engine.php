<?php

declare(strict_types=1);

/**
 * GODO! — il motore di una mano, senza database.
 *
 * Tutto lo stato sta in un array ($st) che store.php salva in
 * godo_matches.state_json; il browser non lo vede mai intero (godo_view()
 * gli da' solo la sua mano e i conteggi degli altri). Ogni mossa passa da
 * godo_act() e restituisce gli eventi da animare: quelli con dati privati
 * (le carte pescate, le mani scambiate, la Sbirciata) li tengono in `_p`,
 * indicizzati per posto, e godo_event_view() li consegna solo al loro posto.
 *
 * I posti sono numerati da 0 in senso orario attorno al tavolo; dir = 1 gira
 * in avanti, -1 all'indietro. Fasi del turno:
 *   play   chi ha il turno gioca o pesca
 *   stack  chi ha il turno ha addosso un cumulo di carte pesca: rilancia,
 *          rimbalza con lo Specchio, sfida il Jolly +4 o pesca
 *   drawn  ha appena pescato una carta giocabile: la gioca o passa
 *   over   mano finita
 *
 * Azioni (godo_act):
 *   play      cards [id...] (piu' di una = Multi-Drop), color, target, godo
 *   jump      cards [id] fuori turno, la carta identica a quella in cima
 *   draw      pesca (nella fase stack: accetta il cumulo)
 *   pass      tiene la carta pescata
 *   challenge sfida il Jolly +4
 *   godo      chiama GODO! (con 1 o 2 carte in mano)
 *   catch     target: becca chi e' rimasto con 1 carta senza chiamarlo
 *   back      torna dall'AFK
 */

require_once __DIR__ . '/deck.php';
require_once __DIR__ . '/rules.php';
require_once __DIR__ . '/chaos.php';

const GODO_ENGINE_VERSION = 1;
const GODO_BOT_DELAY = 1;       // secondi «di pensiero» di un bot (piu' l'animazione)
const GODO_TURN_SLACK = 2;      // secondi in piu' sul timer per le animazioni
const GODO_PEEK_SECONDS = 5;
/** In piu' prima che le carte si vedano: la lente che passa sulla mano (table.js: animPeek). */
const GODO_PEEK_LEAD = 2;
const GODO_TIMEOUTS_AFK = 2;    // timeout di fila prima che subentri l'autopilota

final class GodoMoveError extends RuntimeException
{
    public function __construct(public readonly string $key, public readonly string $it, public readonly string $en)
    {
        parent::__construct($it);
    }
}

function godo_err(string $key, string $it, string $en): GodoMoveError
{
    return new GodoMoveError($key, $it, $en);
}

// ─────────────────────────────────────────────────────────────────────────
// Posti e giro
// ─────────────────────────────────────────────────────────────────────────

/** I posti ancora in gioco (non eliminati dalla Mercy). */
function godo_active(array $st): array
{
    $out = [];
    foreach ($st['seats'] as $i => $seat) {
        if (empty($seat['out'])) {
            $out[] = $i;
        }
    }
    return $out;
}

/** Il posto dopo $from nel verso del giro, saltando gli eliminati. */
function godo_next(array $st, int $from, int $steps = 1, ?int $dir = null): int
{
    $n = count($st['seats']);
    $dir = $dir ?? (int)$st['dir'];
    if ($n === 0 || !godo_active($st)) {
        return $from;
    }
    $s = $from;
    $guard = $n * ($steps + 1) + 2;
    while ($steps > 0 && $guard-- > 0) {
        $s = (($s + $dir) % $n + $n) % $n;
        if (empty($st['seats'][$s]['out'])) {
            $steps--;
        }
    }
    return $s;
}

function godo_top(array $st): ?array
{
    $n = count($st['discard']);
    return $n > 0 ? $st['discard'][$n - 1] : null;
}

function godo_find(array $hand, int $id): ?int
{
    foreach ($hand as $i => $card) {
        if ((int)$card['id'] === $id) {
            return $i;
        }
    }
    return null;
}

function godo_is_auto(array $st, int $seat): bool
{
    $s = $st['seats'][$seat] ?? [];
    return !empty($s['bot']) || !empty($s['auto']);
}

// ─────────────────────────────────────────────────────────────────────────
// Inizio della mano
// ─────────────────────────────────────────────────────────────────────────

/**
 * Una mano nuova. $players: [['uid' => int, 'name' => string, 'bot' => livello|null]]
 * nell'ordine dei posti. $dealer: chi distribuisce (comincia quello dopo).
 * Restituisce [$st, $events].
 */
function godo_new_round(array $players, array $rules, int $now, int $dealer = 0, int $round = 1): array
{
    $rules = godo_rules_clean($rules);
    $n = count($players);
    if ($n < 2 || $n > 8) {
        throw godo_err('PLAYERS', 'Servono da 2 a 8 giocatori.', 'You need 2 to 8 players.');
    }
    $deck = godo_deck_build($rules['mode'], $rules['chaos']);
    $st = [
        'ev' => GODO_ENGINE_VERSION,
        'rules' => $rules,
        'round' => $round,
        'dealer' => $dealer,
        'seats' => [],
        'hands' => [],
        'deck' => $deck,
        'discard' => [],
        'color' => 'r',
        'dir' => 1,
        'turn' => 0,
        'phase' => 'play',
        'pending' => null,
        'drawnId' => null,
        'topBy' => null,
        'godo' => [],
        'deadline' => 0,
        'moves' => 0,
        'winner' => null,
        'ranking' => [],
        'koOrder' => [],
        'finOrder' => [],   // chi ha finito le carte, in ordine (regola «Fino all'ultimo»)
        'peek' => null,
        'stats' => [],
    ];
    foreach (array_values($players) as $i => $p) {
        $st['seats'][$i] = ['uid' => (int)($p['uid'] ?? 0), 'name' => (string)($p['name'] ?? ''), 'bot' => $p['bot'] ?? null,
            'out' => 0, 'auto' => '', 'to' => 0];
        $st['hands'][$i] = [];
        $st['godo'][$i] = null;
        $st['stats'][$i] = godo_stats_blank();
    }

    // Distribuzione: una carta a testa, giro dopo giro.
    for ($k = 0; $k < $rules['hand']; $k++) {
        for ($i = 0; $i < $n; $i++) {
            $st['hands'][$i][] = array_pop($st['deck']);
        }
    }
    $events = [];
    $deal = ['t' => 'deal', 'n' => array_fill(0, $n, $rules['hand']), 'dealer' => $dealer, '_p' => []];
    foreach ($st['hands'] as $i => $hand) {
        $deal['_p'][$i] = $hand;
        $st['stats'][$i]['maxHand'] = count($hand);
    }
    $events[] = $deal;

    // La prima carta scoperta e' sempre un numero: le altre tornano nel mazzo.
    while (true) {
        $card = array_pop($st['deck']);
        if (godo_is_number($card)) {
            $st['discard'][] = $card;
            break;
        }
        array_unshift($st['deck'], $card);
        $st['deck'] = godo_shuffle($st['deck']);
    }
    $top = godo_top($st);
    $st['color'] = $top['c'];
    $st['turn'] = godo_next($st, $dealer);
    $events[] = ['t' => 'start', 'top' => $top, 'color' => $st['color'], 'dir' => 1, 'turn' => $st['turn'], 'round' => $round];
    godo_set_deadline($st, $now, $events);
    return [$st, $events];
}

function godo_stats_blank(): array
{
    return ['played' => 0, 'drawn' => 0, 'hit' => 0, 'sent' => 0, 'stacks' => 0, 'maxChain' => 0, 'maxHand' => 0,
        'catches' => 0, 'caught' => 0, 'penalties' => 0, 'jumps' => 0, 'specials' => 0, 'kos' => 0, 'calls' => 0];
}

// ─────────────────────────────────────────────────────────────────────────
// Pescare, rimescolare, Mercy
// ─────────────────────────────────────────────────────────────────────────

/** Una carta dal mazzo; se e' finito si rimescolano gli scarti (tranne la cima). */
function godo_take(array &$st, array &$events): ?array
{
    if (!$st['deck']) {
        $keep = array_pop($st['discard']);
        if ($st['discard']) {
            $st['deck'] = godo_shuffle($st['discard']);
            $events[] = ['t' => 'reshuffle', 'n' => count($st['deck'])];
        }
        $st['discard'] = $keep ? [$keep] : [];
    }
    return $st['deck'] ? array_pop($st['deck']) : null;
}

/**
 * $seat pesca $n carte. reason: draw (normale), stack, penalty, challenge,
 * gift, bomb, roulette. $by: chi l'ha fatto pescare (statistiche e premi).
 * Restituisce le carte pescate. Dopo, il controllo della Mercy.
 */
function godo_draw(array &$st, int $seat, int $n, string $reason, array &$events, ?int $by = null): array
{
    $got = [];
    for ($i = 0; $i < $n; $i++) {
        $card = godo_take($st, $events);
        if ($card === null) {
            break;
        }
        $got[] = $card;
        $st['hands'][$seat][] = $card;
    }
    if ($got) {
        $events[] = ['t' => 'draw', 's' => $seat, 'n' => count($got), 'why' => $reason, 'by' => $by, '_p' => [$seat => $got]];
        godo_after_draw($st, $seat, count($got), $reason, $events, $by);
    }
    return $got;
}

function godo_after_draw(array &$st, int $seat, int $count, string $reason, array &$events, ?int $by): void
{
    $stats = &$st['stats'][$seat];
    $stats['drawn'] += $count;
    if (in_array($reason, ['stack', 'penalty', 'challenge', 'gift', 'bomb', 'roulette'], true)) {
        $stats['hit'] += $count;
    }
    if ($reason === 'penalty') {
        $stats['penalties']++;
    }
    $stats['maxHand'] = max($stats['maxHand'], count($st['hands'][$seat]));
    unset($stats);
    if ($by !== null && $by !== $seat && isset($st['stats'][$by])) {
        $st['stats'][$by]['sent'] += $count;
    }
    godo_mercy_check($st, $seat, $events, $by);
}

/** Mercy Rule: con troppe carte in mano si e' fuori; le carte tornano nel mazzo. */
function godo_mercy_check(array &$st, int $seat, array &$events, ?int $by = null): void
{
    $limit = (int)$st['rules']['mercy'];
    if ($limit <= 0 || !empty($st['seats'][$seat]['out']) || count($st['hands'][$seat]) < $limit) {
        return;
    }
    $cards = $st['hands'][$seat];
    $st['hands'][$seat] = [];
    $st['deck'] = godo_shuffle(array_merge($st['deck'], $cards));
    $st['seats'][$seat]['out'] = 1;
    $st['koOrder'][] = $seat;
    $st['godo'][$seat] = null;
    if ($by !== null && isset($st['stats'][$by])) {
        $st['stats'][$by]['kos']++;
    }
    $events[] = ['t' => 'ko', 's' => $seat, 'n' => count($cards), 'by' => $by];
    if (($st['pending']['from'] ?? null) === $seat) {
        $st['pending']['from'] = null;
    }
}

// ─────────────────────────────────────────────────────────────────────────
// Cosa si puo' giocare
// ─────────────────────────────────────────────────────────────────────────

/** La carta si appoggia sulla cima (colore attivo o stesso valore). */
function godo_matches(array $st, array $card): bool
{
    if (godo_is_wild($card)) {
        return true;
    }
    if ($card['c'] === $st['color']) {
        return true;
    }
    $top = godo_top($st);
    return $top !== null && !godo_is_wild($top) && $card['v'] === $top['v'];
}

/** Si puo' rispondere al cumulo con questa carta? (Specchio sempre.) */
function godo_stack_ok(array $st, array $card): bool
{
    $p = $st['pending'];
    if (!$p) {
        return false;
    }
    if ($card['v'] === 'reflect') {
        return true;
    }
    $value = godo_draw_value($card);
    if ($value === 0) {
        return false;
    }
    return match ($st['rules']['stack']) {
        'same' => $value === (int)$p['last'],
        'prog' => $value >= (int)$p['last'],
        'free' => true,
        default => false,
    };
}

/** La sfida al Jolly +4 e' possibile adesso per chi ha il turno. */
function godo_can_challenge(array $st): bool
{
    $p = $st['pending'];
    return $st['phase'] === 'stack' && $p && !empty($p['wd4']) && (int)$p['n'] === 4 && !empty($st['rules']['challenge'])
        && $p['from'] !== null && empty($st['seats'][$p['from']]['out']);
}

/**
 * Quante carte resterebbero in mano dopo aver giocato queste (contando le
 * carte dello stesso colore che Scarta Tutti si porta via).
 */
function godo_left_after(array $hand, array $cards): int
{
    $ids = array_map(static fn($c) => (int)$c['id'], $cards);
    $left = array_values(array_filter($hand, static fn($c) => !in_array((int)$c['id'], $ids, true)));
    $discColors = [];
    foreach ($cards as $c) {
        if ($c['v'] === 'disc') {
            $discColors[$c['c']] = true;
        }
    }
    if ($discColors) {
        $left = array_filter($left, static fn($c) => !isset($discColors[$c['c']]));
    }
    return count($left);
}

/** «Chiusura con Speciale: Vietata»: queste carte non possono chiudere la mano. */
function godo_finish_blocked(array $st, int $seat, array $cards): bool
{
    if (!empty($st['rules']['finish'])) {
        return false;
    }
    if (godo_left_after($st['hands'][$seat], $cards) > 0) {
        return false;
    }
    foreach ($cards as $c) {
        if (godo_is_special($c)) {
            return true;
        }
    }
    return false;
}

/**
 * Gli id delle carte che $seat puo' giocare adesso come prima carta (nel suo
 * turno), o con cui rispondere al cumulo.
 */
function godo_playable(array $st, int $seat): array
{
    if ($st['phase'] === 'over' || (int)$st['turn'] !== $seat || !empty($st['seats'][$seat]['out'])) {
        return [];
    }
    $hand = $st['hands'][$seat];
    $out = [];
    foreach ($hand as $card) {
        $ok = match ($st['phase']) {
            'play' => godo_matches($st, $card),
            'drawn' => (int)$card['id'] === (int)$st['drawnId'] && godo_matches($st, $card),
            'stack' => godo_stack_ok($st, $card),
            default => false,
        };
        if ($ok && !godo_finish_blocked($st, $seat, [$card])) {
            $out[] = (int)$card['id'];
        }
    }
    return $out;
}

/** Carte con cui $seat puo' intromettersi (Jump-In) adesso. */
function godo_jumpable(array $st, int $seat): array
{
    if (empty($st['rules']['jumpIn']) || $st['phase'] !== 'play' || !empty($st['seats'][$seat]['out'])
        || (int)$st['turn'] === $seat || $st['topBy'] === $seat) {
        return [];
    }
    $top = godo_top($st);
    if (!$top || godo_is_wild($top)) {
        return [];
    }
    $out = [];
    foreach ($st['hands'][$seat] as $card) {
        if ($card['c'] === $top['c'] && $card['v'] === $top['v'] && !godo_finish_blocked($st, $seat, [$card])) {
            $out[] = (int)$card['id'];
        }
    }
    return $out;
}

// ─────────────────────────────────────────────────────────────────────────
// La mossa
// ─────────────────────────────────────────────────────────────────────────

/**
 * Applica un'azione di $seat. Restituisce gli eventi; lancia GodoMoveError
 * se la mossa non e' valida (lo stato resta com'era: si lavora su una copia).
 */
function godo_act(array &$st, int $seat, array $action, int $now): array
{
    if (!isset($st['seats'][$seat])) {
        throw godo_err('SEAT', 'Non sei seduto a questo tavolo.', 'You are not seated at this table.');
    }
    if ($st['phase'] === 'over') {
        throw godo_err('OVER', 'La mano è finita.', 'The hand is over.');
    }
    $a = (string)($action['a'] ?? '');
    $work = $st;
    $events = [];
    // Chi muove in prima persona non e' piu' in AFK ne' a rischio timeout.
    if (!in_array($a, ['catch', 'godo'], true) || $a === 'back') {
        $work['seats'][$seat]['to'] = 0;
        if (($work['seats'][$seat]['auto'] ?? '') === 'afk' || ($work['seats'][$seat]['auto'] ?? '') === 'away') {
            $work['seats'][$seat]['auto'] = '';
            $events[] = ['t' => 'afk', 's' => $seat, 'on' => 0];
        }
    }
    switch ($a) {
        case 'godo':
            godo_call($work, $seat, $events);
            break;
        case 'catch':
            godo_catch($work, $seat, (int)($action['target'] ?? -1), $events);
            break;
        case 'back':
            if (!$events) {
                return [];
            }
            break;
        case 'play':
        case 'jump':
            godo_close_windows($work, $seat);
            godo_play($work, $seat, $action, $now, $events, $a === 'jump' || ((int)$work['turn'] !== $seat && !empty($work['rules']['jumpIn'])));
            break;
        case 'draw':
            godo_close_windows($work, $seat);
            godo_turn_guard($work, $seat);
            if ($work['phase'] === 'stack') {
                godo_accept($work, $seat, $events);
            } elseif ($work['phase'] === 'play') {
                godo_draw_turn($work, $seat, $events);
            } else {
                throw godo_err('PHASE', 'Hai già pescato: gioca la carta o passa.', 'You already drew: play the card or pass.');
            }
            break;
        case 'pass':
            godo_close_windows($work, $seat);
            godo_turn_guard($work, $seat);
            if ($work['phase'] !== 'drawn') {
                throw godo_err('PHASE', 'Puoi passare solo dopo aver pescato.', 'You can only pass after drawing.');
            }
            $events[] = ['t' => 'pass', 's' => $seat];
            godo_advance($work, $seat);
            break;
        case 'challenge':
            godo_close_windows($work, $seat);
            godo_turn_guard($work, $seat);
            godo_challenge($work, $seat, $events);
            break;
        default:
            throw godo_err('ACTION', 'Azione non valida.', 'Invalid action.');
    }
    godo_godo_states($work, $events);
    godo_check_end($work, $events);
    $work['moves']++;
    godo_set_deadline($work, $now, $events);
    $st = $work;
    return $events;
}

function godo_turn_guard(array $st, int $seat): void
{
    if ((int)$st['turn'] !== $seat) {
        throw godo_err('TURN', 'Non è il tuo turno.', 'It\'s not your turn.');
    }
    if (!empty($st['seats'][$seat]['out'])) {
        throw godo_err('OUT', 'Sei fuori da questa mano.', 'You are out of this hand.');
    }
}

/** Il turno passa a chi viene dopo $from. */
function godo_advance(array &$st, int $from, int $steps = 1): void
{
    $st['turn'] = godo_next($st, $from, $steps);
    $st['phase'] = 'play';
    $st['drawnId'] = null;
}

/** Pescare nel proprio turno, secondo la «Regola Pesca». */
function godo_draw_turn(array &$st, int $seat, array &$events): void
{
    $rule = $st['rules']['draw'];
    $max = $rule === 'one' ? 1 : ($rule === 'max5' ? 5 : 999);
    $last = null;
    for ($i = 0; $i < $max; $i++) {
        $got = godo_draw($st, $seat, 1, 'draw', $events);
        if (!$got || !empty($st['seats'][$seat]['out'])) {
            $last = null;
            break;
        }
        $last = $got[0];
        if (godo_matches($st, $last) && !godo_finish_blocked($st, $seat, [$last])) {
            break;
        }
        $last = null;
    }
    if (!empty($st['seats'][$seat]['out'])) {
        godo_advance($st, $seat);
        return;
    }
    if ($last !== null) {
        $st['phase'] = 'drawn';
        $st['drawnId'] = (int)$last['id'];
        return;
    }
    godo_advance($st, $seat);
}

/** Accettare il cumulo: si pesca tutto e si perde il turno. */
function godo_accept(array &$st, int $seat, array &$events): void
{
    $p = $st['pending'];
    if (!$p) {
        throw godo_err('PHASE', 'Non c\'è niente da pescare.', 'There is nothing to draw.');
    }
    $st['pending'] = null;
    godo_draw($st, $seat, (int)$p['n'], 'stack', $events, $p['from']);
    godo_advance($st, $seat);
}

/** La sfida sul Jolly +4. */
function godo_challenge(array &$st, int $seat, array &$events): void
{
    if (!godo_can_challenge($st)) {
        throw godo_err('CHALLENGE', 'Qui non si può sfidare.', 'You can\'t challenge now.');
    }
    $p = $st['pending'];
    $st['pending'] = null;
    $guilty = !empty($p['bluff']);
    $events[] = ['t' => 'challenge', 's' => $seat, 'target' => $p['from'], 'guilty' => $guilty ? 1 : 0];
    if ($guilty) {
        // Chi ha bluffato pesca 4; chi ha sfidato gioca il suo turno.
        godo_draw($st, (int)$p['from'], 4, 'challenge', $events, $seat);
        $st['phase'] = 'play';
        $st['turn'] = $seat;
        if (!empty($st['seats'][$seat]['out'])) {
            godo_advance($st, $seat);
        }
        return;
    }
    godo_draw($st, $seat, 6, 'challenge', $events, $p['from']);
    godo_advance($st, $seat);
}

/** Dopo un +N: il bersaglio risponde o, se non puo' fare niente, pesca subito. */
function godo_pending_to(array &$st, int $target, array &$events): void
{
    $st['turn'] = $target;
    $st['drawnId'] = null;
    $st['phase'] = 'stack';
    $events[] = ['t' => 'stack', 'n' => (int)$st['pending']['n'], 'to' => $target, 'from' => $st['pending']['from']];
    if (godo_can_challenge($st) || godo_playable($st, $target)) {
        return;
    }
    godo_accept($st, $target, $events);
}

/**
 * Giocare una o piu' carte. $jump: intromissione fuori turno.
 */
function godo_play(array &$st, int $seat, array $action, int $now, array &$events, bool $jump): void
{
    if (!empty($st['seats'][$seat]['out'])) {
        throw godo_err('OUT', 'Sei fuori da questa mano.', 'You are out of this hand.');
    }
    $ids = array_values(array_unique(array_map('intval', is_array($action['cards'] ?? null) ? $action['cards'] : [])));
    if (!$ids || count($ids) > 12) {
        throw godo_err('CARDS', 'Scegli una carta.', 'Pick a card.');
    }
    $hand = $st['hands'][$seat];
    $cards = [];
    foreach ($ids as $id) {
        $at = godo_find($hand, $id);
        if ($at === null) {
            throw godo_err('CARDS', 'Quella carta non è nella tua mano.', 'That card is not in your hand.');
        }
        $cards[] = $hand[$at];
    }
    $first = $cards[0];
    $isTurn = (int)$st['turn'] === $seat;

    if ($jump && !$isTurn) {
        if (count($cards) !== 1 || !in_array((int)$first['id'], godo_jumpable($st, $seat), true)) {
            throw godo_err('JUMP', 'Puoi intrometterti solo con la carta identica a quella in cima.', 'You can only jump in with the exact same card as the top one.');
        }
    } else {
        if (!$isTurn) {
            throw godo_err('TURN', 'Non è il tuo turno.', 'It\'s not your turn.');
        }
        $jump = false;
        if (!in_array((int)$first['id'], godo_playable($st, $seat), true)) {
            throw $st['phase'] === 'stack'
                ? godo_err('STACK', 'Con quella carta non puoi rispondere al cumulo.', 'You can\'t answer the stack with that card.')
                : godo_err('ILLEGAL', 'Quella carta non si può giocare adesso.', 'That card can\'t be played now.');
        }
        if (count($cards) > 1) {
            if (empty($st['rules']['multi']) || $st['phase'] !== 'play') {
                throw godo_err('MULTI', 'Una carta alla volta.', 'One card at a time.');
            }
            foreach ($cards as $c) {
                if (godo_is_wild($c) || $c['v'] !== $first['v']) {
                    throw godo_err('MULTI', 'Nel Multi-Drop le carte devono avere lo stesso numero o simbolo.', 'Multi-Drop cards must share the same number or symbol.');
                }
            }
        }
    }
    if (godo_finish_blocked($st, $seat, $cards)) {
        throw godo_err('FINISH', 'In questa stanza non si chiude con una carta speciale.', 'In this room you can\'t go out on a special card.');
    }

    $last = $cards[count($cards) - 1];
    $wild = godo_is_wild($last);
    $color = $wild ? (string)($action['color'] ?? '') : $last['c'];
    if ($wild && !in_array($color, GODO_COLORS, true)) {
        throw godo_err('COLOR', 'Scegli un colore.', 'Choose a color.');
    }

    // Bersagli richiesti (7, Scambia Mano, Furto, Sbirciata, Regalo).
    $after = godo_left_after($hand, $cards);
    $target = isset($action['target']) && is_numeric($action['target']) ? (int)$action['target'] : -1;
    $needs = godo_target_kind($st, $last);
    if ($needs !== null && $after > 0) {
        godo_target_check($st, $seat, $target, $needs, $last);
    }

    // Per la sfida: aveva una carta del colore attivo prima del Jolly +4?
    $prevColor = $st['color'];
    $bluff = false;
    if ($last['v'] === 'wd4') {
        foreach ($hand as $c) {
            if ((int)$c['id'] !== (int)$last['id'] && !godo_is_wild($c) && $c['c'] === $prevColor) {
                $bluff = true;
                break;
            }
        }
    }

    // Le carte lasciano la mano e vanno in cima agli scarti.
    $st['hands'][$seat] = array_values(array_filter($hand, static fn($c) => !in_array((int)$c['id'], $ids, true)));
    foreach ($cards as $c) {
        $st['discard'][] = $c;
    }
    $st['topBy'] = $seat;
    $st['drawnId'] = null;
    $st['color'] = $color;
    $stats = &$st['stats'][$seat];
    $stats['played'] += count($cards);
    if ($jump) {
        $stats['jumps']++;
    }
    foreach ($cards as $c) {
        if (godo_is_special($c)) {
            $stats['specials']++;
        }
    }
    unset($stats);
    $playEvent = ['t' => 'play', 's' => $seat, 'cards' => $cards, 'color' => $color];
    if ($jump) {
        $playEvent['jump'] = 1;
    }
    if ($target >= 0 && $needs !== null) {
        $playEvent['target'] = $target;
    }
    $events[] = $playEvent;
    // GODO! chiamato insieme alla giocata (il bottone premuto prima di calare la penultima).
    if (!empty($action['godo']) && count($st['hands'][$seat]) === 1 && ($st['godo'][$seat] ?? null) !== 'called') {
        if (($st['godo'][$seat] ?? null) !== 'pre') {
            $events[] = ['t' => 'godo', 's' => $seat];
            $st['stats'][$seat]['calls']++;
        }
        $st['godo'][$seat] = 'pre';
    }
    if ($jump) {
        $st['turn'] = $seat; // chi si intromette prende il turno da li'
    }

    $v = $last['v'];
    $k = count($cards);
    $stackPhase = $st['phase'] === 'stack';

    // Scarta Tutti: le altre carte di quel colore se ne vanno subito.
    if ($v === 'disc') {
        $colors = array_unique(array_map(static fn($c) => $c['c'], $cards));
        $gone = array_values(array_filter($st['hands'][$seat], static fn($c) => !godo_is_wild($c) && in_array($c['c'], $colors, true)));
        if ($gone) {
            $goneIds = array_map(static fn($c) => (int)$c['id'], $gone);
            $st['hands'][$seat] = array_values(array_filter($st['hands'][$seat], static fn($c) => !in_array((int)$c['id'], $goneIds, true)));
            $top = array_pop($st['discard']);
            foreach ($gone as $c) {
                $st['discard'][] = $c;
            }
            $st['discard'][] = $top; // la Scarta Tutti resta in cima
            $events[] = ['t' => 'discardAll', 's' => $seat, 'cards' => $gone];
        }
    }

    // Ha finito le carte e si gioca fino all'ultimo: prende il suo posto in classifica, esce dal giro e la
    // carta fa comunque il suo effetto (sotto, con lui gia' fuori: il turno passa a chi viene dopo).
    $fin = false;
    if (!$st['hands'][$seat] && godo_keeps_going($st, $seat)) {
        godo_finish_seat($st, $seat, $events);
        $fin = true;
    }

    // Ha finito le carte: la mano e' sua (un +N in chiusura si paga comunque).
    if (!$st['hands'][$seat] && !$fin) {
        $draw = 0;
        foreach ($cards as $c) {
            $draw += godo_draw_value($c);
        }
        if ($stackPhase && $draw > 0) {
            $draw += (int)$st['pending']['n'];
        }
        // Chiudere con lo Specchio: il cumulo torna comunque a chi l'ha mandato.
        if ($stackPhase && $v === 'reflect' && $st['pending'] && $st['pending']['from'] !== null
            && empty($st['seats'][$st['pending']['from']]['out']) && $st['pending']['from'] !== $seat) {
            $events[] = ['t' => 'reflect', 's' => $seat, 'to' => $st['pending']['from'], 'n' => (int)$st['pending']['n']];
            godo_draw($st, (int)$st['pending']['from'], (int)$st['pending']['n'], 'stack', $events, $seat);
        }
        $st['pending'] = null;
        if ($draw > 0 && count(godo_active($st)) > 1) {
            $victim = $v === 'wrd4' && count(godo_active($st)) === 2 ? godo_next($st, $seat) : godo_next($st, $seat, 1, $v === 'wrd4' ? -(int)$st['dir'] : null);
            godo_draw($st, $victim, $draw, 'stack', $events, $seat);
        }
        godo_win($st, $seat, $events);
        return;
    }

    $active = count(godo_active($st));
    switch ($v) {
        case 'skip':
            $k = min($k, $active - 1); // in due, o con piu' Stop che avversari, si rigioca
            $skipped = [];
            $s = $seat;
            for ($i = 0; $i < $k; $i++) {
                $s = godo_next($st, $s);
                if ($s !== $seat) {
                    $skipped[] = $s;
                }
            }
            $events[] = ['t' => 'skip', 's' => $seat, 'skipped' => $skipped];
            godo_advance($st, $seat, $k + 1);
            break;

        case 'rev':
            for ($i = 0; $i < $k; $i++) {
                $st['dir'] = -(int)$st['dir'];
            }
            $events[] = ['t' => 'reverse', 'dir' => $st['dir'], 'n' => $k];
            if ($active === 2 && !$fin) {
                // In due il Cambio Giro vale come Stop: si rigioca subito.
                $events[] = ['t' => 'skip', 's' => $seat, 'skipped' => [godo_next($st, $seat)]];
                godo_advance($st, $seat, 2);
            } else {
                godo_advance($st, $seat);
            }
            break;

        case 'skipall':
            $events[] = ['t' => 'skipall', 's' => $seat];
            if ($fin) {
                godo_advance($st, $seat); // ha chiuso: tocca a chi viene dopo
                break;
            }
            $st['turn'] = $seat;
            $st['phase'] = 'play';
            break;

        case 'd2':
        case 'd4':
        case 'wd4':
        case 'wd6':
        case 'wd10':
        case 'wrd4':
            $sum = 0;
            foreach ($cards as $c) {
                $sum += godo_draw_value($c);
            }
            $fresh = !$stackPhase || !$st['pending'];
            $st['pending'] = [
                'n' => ($fresh ? 0 : (int)$st['pending']['n']) + $sum,
                'last' => godo_draw_value($last),
                'from' => $seat,
                'wd4' => $fresh && $v === 'wd4' ? 1 : 0,
                'bluff' => $bluff ? 1 : 0,
            ];
            if (!$fresh) {
                $st['stats'][$seat]['stacks']++;
            }
            $st['stats'][$seat]['maxChain'] = max($st['stats'][$seat]['maxChain'], (int)$st['pending']['n']);
            if ($v === 'wrd4') {
                $st['dir'] = -(int)$st['dir'];
                $events[] = ['t' => 'reverse', 'dir' => $st['dir'], 'n' => 1];
                // In due il Jolly Inverti +4 torna su chi l'ha giocato (se ha chiuso, va all'altro).
                $to = $active === 2 && !$fin ? $seat : godo_next($st, $seat);
            } else {
                $to = godo_next($st, $seat);
            }
            godo_pending_to($st, $to, $events);
            break;

        case 'roul':
            $to = godo_next($st, $seat);
            $flipped = [];
            while (true) {
                $card = godo_take($st, $events);
                if ($card === null) {
                    break;
                }
                $flipped[] = $card;
                $st['hands'][$to][] = $card;
                if (!godo_is_wild($card) && $card['c'] === $color) {
                    break;
                }
                if (count($flipped) >= 60) {
                    break;
                }
            }
            $events[] = ['t' => 'roulette', 's' => $to, 'by' => $seat, 'color' => $color, 'cards' => $flipped];
            godo_after_draw($st, $to, count($flipped), 'roulette', $events, $seat);
            godo_advance($st, $to);
            break;

        case 'reflect':
            if ($stackPhase && $st['pending']) {
                $sender = $st['pending']['from'];
                if ($sender === null || !empty($st['seats'][$sender]['out']) || $sender === $seat) {
                    $sender = godo_next($st, $seat);
                }
                $st['pending']['from'] = $seat;
                $st['pending']['wd4'] = 0;
                $st['stats'][$seat]['stacks']++;
                $events[] = ['t' => 'reflect', 's' => $seat, 'to' => $sender, 'n' => (int)$st['pending']['n']];
                godo_pending_to($st, $sender, $events);
                break;
            }
            godo_advance($st, $seat);
            break;

        case '7':
            // Chi chiude con un 7 non scambia: non ha piu' una mano da dare.
            if (!$fin && in_array($st['rules']['sevenZero'], ['seven', 'full'], true)) {
                godo_swap_hands($st, $seat, $target, $events, 'seven');
            }
            godo_advance($st, $seat);
            break;

        case '0':
            if (in_array($st['rules']['sevenZero'], ['zero', 'full'], true)) {
                godo_rotate_hands($st, $events, 'zero');
            }
            godo_advance($st, $seat);
            break;

        default:
            // Le carte Caos con un bersaglio non fanno niente se chiudono la mano (il bersaglio non si sceglie).
            if (godo_is_chaos($last) && !($fin && $needs !== null)) {
                godo_chaos_effect($st, $seat, $last['v'], $target, $color, $now, $events);
            }
            godo_advance($st, $seat);
    }
}

/** Che bersaglio chiede questa carta: 'opponent', 'any' o null. */
function godo_target_kind(array $st, array $card): ?string
{
    if ($card['v'] === '7' && in_array($st['rules']['sevenZero'], ['seven', 'full'], true)) {
        return 'opponent';
    }
    if (godo_is_chaos($card)) {
        return godo_chaos_info()[$card['v']]['target'];
    }
    return null;
}

function godo_target_check(array $st, int $seat, int $target, string $kind, array $card): void
{
    if (!isset($st['seats'][$target]) || $target === $seat || !empty($st['seats'][$target]['out'])) {
        throw godo_err('TARGET', 'Scegli un giocatore ancora in gioco.', 'Pick a player who is still in the game.');
    }
    if ($card['v'] === 'steal' && count($st['hands'][$target]) < 2) {
        throw godo_err('TARGET', 'Puoi rubare solo a chi ha almeno 2 carte.', 'You can only steal from someone with at least 2 cards.');
    }
}

/** Scambio di mani tra due posti (7, Scambia Mano). */
function godo_swap_hands(array &$st, int $a, int $b, array &$events, string $why): void
{
    if ($a === $b || !isset($st['hands'][$b]) || !empty($st['seats'][$b]['out'])) {
        return;
    }
    [$st['hands'][$a], $st['hands'][$b]] = [$st['hands'][$b], $st['hands'][$a]];
    [$st['godo'][$a], $st['godo'][$b]] = [null, null];
    $events[] = ['t' => 'swap', 'a' => $a, 'b' => $b, 'why' => $why, 'na' => count($st['hands'][$a]), 'nb' => count($st['hands'][$b]),
        '_p' => [$a => $st['hands'][$a], $b => $st['hands'][$b]]];
    foreach ([$a, $b] as $s) {
        $st['stats'][$s]['maxHand'] = max($st['stats'][$s]['maxHand'], count($st['hands'][$s]));
    }
}

/** Tutte le mani passano al giocatore successivo nel verso del giro (0, Vortice). */
function godo_rotate_hands(array &$st, array &$events, string $why): void
{
    $active = godo_active($st);
    if (count($active) < 2) {
        return;
    }
    $old = $st['hands'];
    foreach ($active as $s) {
        $st['hands'][godo_next($st, $s)] = $old[$s];
    }
    $priv = [];
    $counts = [];
    foreach ($active as $s) {
        $st['godo'][$s] = null;
        $priv[$s] = $st['hands'][$s];
        $counts[$s] = count($st['hands'][$s]);
        $st['stats'][$s]['maxHand'] = max($st['stats'][$s]['maxHand'], $counts[$s]);
    }
    $events[] = ['t' => 'rotate', 'dir' => $st['dir'], 'why' => $why, 'counts' => $counts, '_p' => $priv];
}

/** Gli effetti delle carte Caos (lo Specchio sta in godo_play). */
function godo_chaos_effect(array &$st, int $seat, string $kind, int $target, string $color, int $now, array &$events): void
{
    switch ($kind) {
        case 'swap':
            godo_swap_hands($st, $seat, $target, $events, 'swap');
            return;
        case 'vortex':
            godo_rotate_hands($st, $events, 'vortex');
            return;
        case 'shuffle':
            $active = godo_active($st);
            $all = [];
            foreach ($active as $s) {
                $all = array_merge($all, $st['hands'][$s]);
                $st['hands'][$s] = [];
                $st['godo'][$s] = null;
            }
            $all = godo_shuffle($all);
            // Ridistribuzione in parti uguali, cominciando da chi viene dopo.
            $order = [];
            $s = $seat;
            foreach ($active as $_) {
                $s = godo_next($st, $s);
                $order[] = $s;
            }
            foreach ($all as $i => $card) {
                $st['hands'][$order[$i % count($order)]][] = $card;
            }
            $priv = [];
            $counts = [];
            foreach ($active as $s) {
                $priv[$s] = $st['hands'][$s];
                $counts[$s] = count($st['hands'][$s]);
                $st['stats'][$s]['maxHand'] = max($st['stats'][$s]['maxHand'], $counts[$s]);
            }
            $events[] = ['t' => 'shuffleAll', 's' => $seat, 'counts' => $counts, '_p' => $priv];
            return;
        case 'steal':
            $hand = $st['hands'][$target];
            $at = random_int(0, count($hand) - 1);
            $card = $hand[$at];
            array_splice($st['hands'][$target], $at, 1);
            $st['hands'][$seat][] = $card;
            $events[] = ['t' => 'steal', 's' => $seat, 'target' => $target, '_p' => [$seat => [$card], $target => [$card]]];
            return;
        case 'xray':
            $until = $now + GODO_PEEK_LEAD + GODO_PEEK_SECONDS;
            $st['peek'] = ['by' => $seat, 'target' => $target, 'until' => $until];
            $events[] = ['t' => 'peek', 's' => $seat, 'target' => $target, 'until' => $until, '_p' => [$seat => $st['hands'][$target]]];
            return;
        case 'gift':
            $events[] = ['t' => 'gift', 's' => $seat, 'target' => $target];
            godo_draw($st, $target, 2, 'gift', $events, $seat);
            return;
        case 'bomb':
            $hit = [];
            foreach (godo_active($st) as $s) {
                if ($s === $seat) {
                    continue;
                }
                $has = false;
                foreach ($st['hands'][$s] as $c) {
                    if (!godo_is_wild($c) && $c['c'] === $color) {
                        $has = true;
                        break;
                    }
                }
                if (!$has) {
                    $hit[] = $s;
                }
            }
            $events[] = ['t' => 'bomb', 's' => $seat, 'color' => $color, 'hit' => $hit];
            foreach ($hit as $s) {
                if (empty($st['seats'][$s]['out'])) {
                    godo_draw($st, $s, 1, 'bomb', $events, $seat);
                }
            }
            return;
    }
}

// ─────────────────────────────────────────────────────────────────────────
// GODO! e BECCATO!
// ─────────────────────────────────────────────────────────────────────────

/** Chiamare GODO! (con 1 carta, o con 2 subito prima di giocare la penultima). */
function godo_call(array &$st, int $seat, array &$events): void
{
    $n = count($st['hands'][$seat]);
    if (!empty($st['seats'][$seat]['out']) || $n > 2 || $n === 0) {
        throw godo_err('GODO', 'GODO! si chiama quando ti resta una carta.', 'Call GODO! when you are down to one card.');
    }
    $state = $st['godo'][$seat] ?? null;
    if ($state === 'called' || ($state === 'pre' && $n === 2)) {
        return;
    }
    $st['godo'][$seat] = $n === 1 ? 'called' : 'pre';
    $st['stats'][$seat]['calls']++;
    $events[] = ['t' => 'godo', 's' => $seat];
}

/** BECCATO!: chi e' rimasto con 1 carta senza chiamare GODO! pesca 2. */
function godo_catch(array &$st, int $seat, int $target, array &$events): void
{
    if (!empty($st['seats'][$seat]['out']) || $seat === $target || !isset($st['seats'][$target])) {
        throw godo_err('CATCH', 'Non puoi beccare questo giocatore.', 'You can\'t catch this player.');
    }
    if (($st['godo'][$target] ?? null) !== 'vuln' || count($st['hands'][$target]) !== 1) {
        throw godo_err('CATCH', 'Troppo tardi: ha chiamato GODO! o la finestra è chiusa.', 'Too late: they called GODO! or the window closed.');
    }
    $st['godo'][$target] = null;
    $st['stats'][$seat]['catches']++;
    $st['stats'][$target]['caught']++;
    $events[] = ['t' => 'caught', 's' => $target, 'by' => $seat];
    godo_draw($st, $target, 2, 'penalty', $events, $seat);
}

/** La finestra per beccare qualcuno si chiude alla mossa successiva di un altro. */
function godo_close_windows(array &$st, int $actor): void
{
    foreach ($st['godo'] as $s => $state) {
        if ($state === 'vuln' && $s !== $actor) {
            $st['godo'][$s] = 'safe';
        }
    }
}

/** Dopo ogni mossa: chi e' rimasto con una carta e chi non piu'. */
function godo_godo_states(array &$st, array &$events): void
{
    $auto = ($st['rules']['call'] ?? 'manual') === 'auto';
    foreach ($st['hands'] as $s => $hand) {
        $n = count($hand);
        $state = $st['godo'][$s] ?? null;
        if (!empty($st['seats'][$s]['out']) || $n === 0) {
            $st['godo'][$s] = null;
            continue;
        }
        if ($n === 1) {
            if ($state === null || $state === 'pre') {
                if ($state === 'pre') {
                    $st['godo'][$s] = 'called'; // l'aveva gia' chiamato: niente di nuovo da mostrare
                } elseif ($auto) {
                    $st['godo'][$s] = 'called';
                    $events[] = ['t' => 'godo', 's' => $s, 'auto' => 1];
                } else {
                    $st['godo'][$s] = 'vuln';
                    $events[] = ['t' => 'vuln', 's' => $s];
                }
            }
        } elseif ($n === 2) {
            if ($state !== null && $state !== 'pre') {
                $st['godo'][$s] = null;
            }
        } else {
            $st['godo'][$s] = null;
        }
    }
}

function godo_event_has(array $events, string $type, int $seat): bool
{
    foreach ($events as $e) {
        if ($e['t'] === $type && (int)($e['s'] ?? -1) === $seat) {
            return true;
        }
    }
    return false;
}

// ─────────────────────────────────────────────────────────────────────────
// Fine della mano
// ─────────────────────────────────────────────────────────────────────────

function godo_hand_points(array $hand): int
{
    $sum = 0;
    foreach ($hand as $card) {
        $sum += godo_card_points($card);
    }
    return $sum;
}

/** Regola «Fine mano: Fino all'ultimo»: chi finisce le carte prende il suo posto e gli altri continuano. */
function godo_plays_on(array $st): bool
{
    // Le mani cominciate prima della regola non ce l'hanno: finiscono al primo, come allora.
    return ($st['rules']['end'] ?? 'first') === 'all';
}

/** Fra questi posti c'e' ancora una persona che gioca davvero (non un bot, non chi ha lasciato il tavolo)? */
function godo_humans_in(array $st, array $seats): bool
{
    foreach ($seats as $s) {
        if (empty($st['seats'][$s]['bot']) && ($st['seats'][$s]['auto'] ?? '') !== 'left') {
            return true;
        }
    }
    return false;
}

/**
 * $seat ha appena finito le carte: la mano va avanti senza di lui? Si', se si gioca fino all'ultimo, dopo di
 * lui restano almeno due giocatori e fra loro almeno una persona (a guardare i bot finire la mano non si diverte
 * nessuno: in quel caso si chiude subito e i bot si mettono in fila per punti).
 */
function godo_keeps_going(array $st, int $seat): bool
{
    if (!godo_plays_on($st)) {
        return false;
    }
    $rest = array_values(array_filter(godo_active($st), static fn($s) => $s !== $seat));
    return count($rest) >= 2 && godo_humans_in($st, $rest);
}

/** $seat ha finito le carte e la mano continua: prende il suo posto in classifica ed esce dal giro. */
function godo_finish_seat(array &$st, int $seat, array &$events): void
{
    $st['finOrder'] = $st['finOrder'] ?? [];
    if (in_array($seat, $st['finOrder'], true)) {
        return;
    }
    if (!$st['finOrder']) {
        // Corsa ai 500: chi chiude per primo prende i punti delle carte che gli altri hanno in mano in quel momento.
        $pts = 0;
        foreach ($st['hands'] as $s => $hand) {
            if ($s !== $seat) {
                $pts += godo_hand_points($hand);
            }
        }
        $st['firstPts'] = $pts;
    }
    $st['finOrder'][] = $seat;
    $st['seats'][$seat]['out'] = 1;
    $st['seats'][$seat]['fin'] = count($st['finOrder']);
    $st['godo'][$seat] = null;
    if (($st['peek']['target'] ?? null) === $seat) {
        $st['peek'] = null;
    }
    $events[] = ['t' => 'done', 's' => $seat, 'place' => count($st['finOrder'])];
}

/**
 * Chiude la mano se qualcuno e' rimasto senza carte o e' l'ultimo sopravvissuto. Con «Fino all'ultimo» chi
 * resta senza carte prende il suo posto e si va avanti finche' non resta un giocatore solo.
 */
function godo_check_end(array &$st, array &$events): void
{
    if ($st['phase'] === 'over') {
        return;
    }
    foreach (godo_active($st) as $s) {
        if (!$st['hands'][$s]) {
            if (godo_keeps_going($st, $s)) {
                godo_finish_seat($st, $s, $events);
                continue;
            }
            godo_win($st, $s, $events);
            return;
        }
    }
    $active = godo_active($st);
    if (count($active) === 1) {
        godo_win($st, $active[0], $events, 'last');
        return;
    }
    if (!empty($st['finOrder']) && (!$active || !godo_humans_in($st, $active))) {
        // Restano solo bot o chi ha lasciato il tavolo: la mano si chiude qui, gli altri in fila per punti.
        godo_win($st, (int)($active[0] ?? $st['finOrder'][0]), $events, 'rest');
        return;
    }
    // Il turno non resta mai a chi ha gia' finito.
    $turn = (int)$st['turn'];
    if (!empty($st['seats'][$turn]['fin'])) {
        godo_advance($st, $turn);
    }
}

/**
 * La mano e' finita. $seat: chi l'ha chiusa (ha finito le carte, o e' rimasto l'unico in gioco). Con «Fino
 * all'ultimo» vince il primo che ha finito le carte e la classifica segue l'ordine di chiusura.
 */
function godo_win(array &$st, int $seat, array &$events, string $how = 'empty'): void
{
    if ($st['phase'] === 'over') {
        return;
    }
    $fin = array_values($st['finOrder'] ?? []);
    if ($how === 'empty' && !in_array($seat, $fin, true)) {
        $fin[] = $seat;
    }
    $winner = $fin ? (int)$fin[0] : $seat;
    $st['finOrder'] = $fin;
    foreach ($fin as $k => $s) {
        $st['seats'][$s]['fin'] = $k + 1; // anche chi chiude la mano adesso ha il suo posto
    }
    $st['phase'] = 'over';
    $st['winner'] = $winner;
    $st['pending'] = null;
    $st['drawnId'] = null;
    $st['peek'] = null;
    $points = [];
    $total = 0;
    foreach ($st['hands'] as $s => $hand) {
        $points[$s] = godo_hand_points($hand);
        if ($s !== $winner) {
            $total += $points[$s];
        }
    }
    if (isset($st['firstPts'])) {
        $total = (int)$st['firstPts']; // i punti di chi ha chiuso per primo, contati quando ha chiuso
    }
    // Classifica: chi ha finito le carte (in ordine), poi chi ha meno punti in mano, poi gli eliminati
    // (l'ultimo eliminato prima).
    $alive = array_values(array_filter(godo_active($st), static fn($s) => !in_array($s, $fin, true)));
    usort($alive, static fn($a, $b) => [$points[$a], count($st['hands'][$a])] <=> [$points[$b], count($st['hands'][$b])]);
    $ranking = $fin
        ? array_merge($fin, $alive, array_reverse($st['koOrder']))
        : array_merge([$seat], array_values(array_diff($alive, [$seat])), array_reverse($st['koOrder']));
    foreach (array_keys($st['seats']) as $s) {
        if (!in_array($s, $ranking, true)) {
            $ranking[] = $s;
        }
    }
    $st['ranking'] = $ranking;
    $st['points'] = $total;
    $events[] = ['t' => 'win', 's' => $winner, 'by' => $seat, 'how' => $how, 'points' => $total, 'ranking' => $ranking,
        'hands' => array_map(static fn($h) => count($h), $st['hands']), 'awards' => godo_awards($st)];
}

/**
 * Premi simpatici di fine mano: [chiave => posto]. Il browser li traduce.
 *   stack_king   Re dello Stacking (piu' rilanci)
 *   target       Bersaglio Preferito (piu' carte pescate per colpa degli altri)
 *   miracle      Miracolato (vince o arriva sul podio dopo aver avuto molte carte)
 *   merciless    Senza Pieta' (piu' carte fatte pescare)
 *   hawk         Occhio di Falco (piu' BECCATO!)
 */
function godo_awards(array $st): array
{
    $best = static function (string $key, int $min) use ($st): ?int {
        $top = null;
        $value = $min - 1;
        foreach ($st['stats'] as $s => $stats) {
            if ((int)$stats[$key] > $value) {
                $value = (int)$stats[$key];
                $top = $s;
            }
        }
        return $top;
    };
    $out = [];
    if (($s = $best('stacks', 1)) !== null) {
        $out['stack_king'] = $s;
    }
    if (($s = $best('hit', 4)) !== null) {
        $out['target'] = $s;
    }
    if (($s = $best('sent', 6)) !== null) {
        $out['merciless'] = $s;
    }
    if (($s = $best('catches', 1)) !== null) {
        $out['hawk'] = $s;
    }
    $podium = array_slice($st['ranking'] ?? [], 0, 3);
    $miracle = null;
    $peak = 11;
    foreach ($podium as $s) {
        if ((int)$st['stats'][$s]['maxHand'] > $peak) {
            $peak = (int)$st['stats'][$s]['maxHand'];
            $miracle = $s;
        }
    }
    if ($miracle !== null) {
        $out['miracle'] = $miracle;
    }
    return $out;
}

// ─────────────────────────────────────────────────────────────────────────
// Tempo: scadenze, timeout, autopilota
// ─────────────────────────────────────────────────────────────────────────

/** Secondi di animazione da lasciare dopo questi eventi. */
function godo_anim_seconds(array $events): int
{
    $t = 0.0;
    foreach ($events as $e) {
        $t += match ($e['t']) {
            'deal' => 3.0,
            'swap', 'rotate' => 2.5,        // i mazzetti che viaggiano (table.js: animSwap, animRotate)
            'shuffleAll' => 4.5,            // tutto al centro, si mescola, si ridistribuisce (animShuffle)
            'roulette' => 2.0 + min(2.8, 0.28 * count($e['cards'] ?? [])),
            'steal', 'gift', 'bomb' => 2.5,  // la calamita, il pacco, la miccia e le gocce (table.js)
            'reflect', 'peek' => 2.0,        // lo specchio, la lente
            'ko', 'win' => 1.5,
            'draw' => min(2.0, 0.15 * (int)($e['n'] ?? 1)),
            'reshuffle', 'challenge' => 1.0,
            default => 0.25,
        };
    }
    return (int)ceil(min(8.0, $t));
}

function godo_set_deadline(array &$st, int $now, array $events): void
{
    if ($st['phase'] === 'over') {
        $st['deadline'] = 0;
        return;
    }
    $anim = godo_anim_seconds($events);
    $turn = (int)$st['turn'];
    if (godo_is_auto($st, $turn)) {
        $st['deadline'] = $now + GODO_BOT_DELAY + $anim;
        return;
    }
    $timer = (int)$st['rules']['timer'];
    if ($timer <= 0) {
        $st['deadline'] = 0;
        return;
    }
    // Dopo aver pescato restano almeno 6 secondi per decidere.
    if ($st['phase'] === 'drawn' && $st['deadline'] > 0) {
        $st['deadline'] = max((int)$st['deadline'], $now + 6 + $anim);
        return;
    }
    $st['deadline'] = $now + $timer + GODO_TURN_SLACK + $anim;
}

/**
 * Il tempo del turno e' scaduto (o tocca a un bot / all'autopilota):
 * la mossa la fa il server. Restituisce gli eventi ([] se non era ora).
 */
function godo_tick(array &$st, int $now): array
{
    if ($st['phase'] === 'over' || (int)$st['deadline'] <= 0 || $now < (int)$st['deadline']) {
        return [];
    }
    $seat = (int)$st['turn'];
    if (godo_is_auto($st, $seat)) {
        require_once __DIR__ . '/bot.php';
        $level = (string)($st['seats'][$seat]['bot'] ?: 'tattico');
        $events = [];
        foreach (godo_bot_catches($st, $seat, $level) as $victim) {
            try {
                $events = array_merge($events, godo_act_system($st, $seat, ['a' => 'catch', 'target' => $victim], $now));
            } catch (GodoMoveError $e) {
                // finestra gia' chiusa: niente
            }
        }
        $action = godo_bot_action($st, $seat, $level);
        try {
            return array_merge($events, godo_act_system($st, $seat, $action, $now));
        } catch (GodoMoveError $e) {
            // Non dovrebbe succedere: in ogni caso pesca e passa.
            return array_merge($events, godo_timeout_move($st, $seat, $now));
        }
    }
    // Un umano non ha mosso in tempo.
    $events = [['t' => 'timeout', 's' => $seat]];
    $st['seats'][$seat]['to'] = (int)($st['seats'][$seat]['to'] ?? 0) + 1;
    if ($st['seats'][$seat]['to'] >= GODO_TIMEOUTS_AFK && ($st['seats'][$seat]['auto'] ?? '') === '') {
        $st['seats'][$seat]['auto'] = 'afk';
        $events[] = ['t' => 'afk', 's' => $seat, 'on' => 1];
    }
    return array_merge($events, godo_timeout_move($st, $seat, $now));
}

/** La mossa di chi e' andato in timeout: accetta il cumulo, o pesca e tiene. */
function godo_timeout_move(array &$st, int $seat, int $now): array
{
    if ($st['phase'] === 'drawn') {
        return godo_act_system($st, $seat, ['a' => 'pass'], $now);
    }
    $events = godo_act_system($st, $seat, ['a' => 'draw'], $now);
    if ($st['phase'] === 'drawn' && (int)$st['turn'] === $seat) {
        $events = array_merge($events, godo_act_system($st, $seat, ['a' => 'pass'], $now));
    }
    return $events;
}

/** Una mossa fatta dal server per conto di un posto: non toglie l'AFK. */
function godo_act_system(array &$st, int $seat, array $action, int $now): array
{
    $keep = [$st['seats'][$seat]['to'] ?? 0, $st['seats'][$seat]['auto'] ?? ''];
    $events = godo_act($st, $seat, $action, $now);
    $st['seats'][$seat]['to'] = $keep[0];
    $st['seats'][$seat]['auto'] = $keep[1];
    // godo_act aveva gia' fissato la scadenza con l'AFK tolto: si rifa'.
    godo_set_deadline($st, $now, $events);
    return array_values(array_filter($events, static fn($e) => !($e['t'] === 'afk' && empty($e['on']))));
}

/** Un giocatore lascia la mano: lo sostituisce l'autopilota fino alla fine. */
function godo_leave(array &$st, int $seat, int $now): array
{
    if (!isset($st['seats'][$seat]) || $st['phase'] === 'over') {
        return [];
    }
    // Chi ha gia' finito le carte puo' andarsene: il suo posto in classifica resta (e la vittoria, se e' primo).
    if (!empty($st['seats'][$seat]['fin'])) {
        return [];
    }
    $st['seats'][$seat]['auto'] = 'left';
    $events = [['t' => 'left', 's' => $seat]];
    // Se ha finito qualcuno e a giocare restano solo bot e autopilota, la mano si chiude qui.
    godo_check_end($st, $events);
    if ($st['phase'] !== 'over' && (int)$st['turn'] === $seat) {
        godo_set_deadline($st, $now, $events);
    }
    return $events;
}

/**
 * L'host toglie un giocatore dal tavolo a mano in corso (per esempio e' AFK): come se avesse lasciato il tavolo
 * (gioca l'autopilota e la mano e' persa), e in piu' non e' piu' seduto: non vede le sue carte e non muove
 * (godo_engine_seat salta i posti 'kicked'). Se aveva gia' finito le carte, il suo posto in classifica resta.
 */
function godo_kick(array &$st, int $seat, int $now): array
{
    if (!isset($st['seats'][$seat]) || $st['phase'] === 'over' || !empty($st['seats'][$seat]['kicked'])) {
        return [];
    }
    $st['seats'][$seat]['kicked'] = 1;
    if (!empty($st['seats'][$seat]['fin'])) {
        return [['t' => 'left', 's' => $seat, 'kick' => 1]];
    }
    $events = godo_leave($st, $seat, $now);
    foreach ($events as &$e) {
        if ($e['t'] === 'left' && (int)$e['s'] === $seat) {
            $e['kick'] = 1;
        }
    }
    unset($e);
    return $events;
}

/** Presenza: chi non si vede da troppo passa all'autopilota ('away'), chi torna lo riprende. */
function godo_set_away(array &$st, int $seat, bool $away, int $now): array
{
    $auto = (string)($st['seats'][$seat]['auto'] ?? '');
    if ($away && $auto === '' && empty($st['seats'][$seat]['bot'])) {
        $st['seats'][$seat]['auto'] = 'away';
        $events = [['t' => 'afk', 's' => $seat, 'on' => 1, 'away' => 1]];
        if ((int)$st['turn'] === $seat) {
            godo_set_deadline($st, $now, $events);
        }
        return $events;
    }
    if (!$away && $auto === 'away') {
        $st['seats'][$seat]['auto'] = '';
        $events = [['t' => 'afk', 's' => $seat, 'on' => 0]];
        if ((int)$st['turn'] === $seat) {
            godo_set_deadline($st, $now, $events);
        }
        return $events;
    }
    return [];
}

// ─────────────────────────────────────────────────────────────────────────
// Quello che vede il browser
// ─────────────────────────────────────────────────────────────────────────

/** Lo stato per chi guarda: la sua mano, i conteggi degli altri, mai il mazzo. */
function godo_view(array $st, ?int $viewer, int $now): array
{
    $seats = [];
    foreach ($st['seats'] as $s => $seat) {
        $seats[] = [
            'seat' => $s,
            'n' => count($st['hands'][$s]),
            'out' => (int)$seat['out'],
            'fin' => (int)($seat['fin'] ?? 0), // ha finito le carte: il suo posto (out vale 1 anche per lui)
            'auto' => (string)($seat['auto'] ?? ''),
            'bot' => $seat['bot'] ? (string)$seat['bot'] : null,
            'godo' => in_array($st['godo'][$s] ?? null, ['called', 'vuln'], true) ? $st['godo'][$s] : null,
        ];
    }
    $top = array_slice($st['discard'], -5);
    $view = [
        'phase' => $st['phase'],
        'turn' => (int)$st['turn'],
        'dir' => (int)$st['dir'],
        'color' => $st['color'],
        'top' => $top,
        'deck' => count($st['deck']),
        'pile' => count($st['discard']),
        'pending' => $st['pending'] ? ['n' => (int)$st['pending']['n'], 'last' => (int)$st['pending']['last'], 'from' => $st['pending']['from']] : null,
        'seats' => $seats,
        'deadline' => (int)$st['deadline'],
        'round' => (int)$st['round'],
        'moves' => (int)$st['moves'],
        'winner' => $st['winner'],
        'ranking' => $st['ranking'],
    ];
    if ($viewer !== null && isset($st['seats'][$viewer])) {
        $view['me'] = $viewer;
        $view['hand'] = $st['hands'][$viewer];
        $view['playable'] = godo_playable($st, $viewer);
        $view['jump'] = godo_jumpable($st, $viewer);
        $view['drawn'] = (int)$st['turn'] === $viewer ? $st['drawnId'] : null;
        $view['canChallenge'] = (int)$st['turn'] === $viewer && godo_can_challenge($st);
        $view['myGodo'] = $st['godo'][$viewer] ?? null;
        $peek = $st['peek'];
        if ($peek && (int)$peek['by'] === $viewer && $now < (int)$peek['until'] && isset($st['hands'][$peek['target']])) {
            $view['peek'] = ['target' => (int)$peek['target'], 'until' => (int)$peek['until'], 'cards' => $st['hands'][$peek['target']]];
        }
        // Chi e' osservato lo sa: chi gli guarda le carte e fino a quando (l'avviso sopra alla sua mano).
        if ($peek && (int)$peek['target'] === $viewer && $now < (int)$peek['until']) {
            $view['watched'] = ['by' => (int)$peek['by'], 'until' => (int)$peek['until']];
        }
    }
    if ($st['phase'] === 'over') {
        $view['points'] = (int)($st['points'] ?? 0);
        $view['awards'] = godo_awards($st);
        // A mano finita le carte rimaste si scoprono.
        $view['hands'] = $st['hands'];
    }
    return $view;
}

/** Un evento salvato come lo deve vedere $viewer: senza i dati privati degli altri. */
function godo_event_view(array $event, ?int $viewer, int $now): ?array
{
    $private = $event['_p'] ?? null;
    unset($event['_p']);
    if ($event['t'] === 'peek' && ($now >= (int)($event['until'] ?? 0))) {
        return $event; // la Sbirciata e' scaduta: resta solo che c'e' stata
    }
    if (is_array($private) && $viewer !== null && array_key_exists($viewer, $private)) {
        $event['mine'] = $private[$viewer];
    } elseif (is_array($private) && $viewer !== null && array_key_exists((string)$viewer, $private)) {
        $event['mine'] = $private[(string)$viewer];
    }
    return $event;
}
