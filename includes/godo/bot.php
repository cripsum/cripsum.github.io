<?php

declare(strict_types=1);

/**
 * GODO! — i bot (e l'autopilota di chi e' in AFK o se n'e' andato).
 *
 * Tre livelli:
 *   relax     gioca una carta qualsiasi tra quelle buone, tiene poco conto
 *             degli altri, a volte si scorda di chiamare GODO!;
 *   tattico   tiene i jolly per dopo, sceglie il colore che ha di piu',
 *             colpisce chi sta per chiudere, rilancia i cumuli;
 *   spietato  come il tattico, ma punta sempre chi e' in testa (scambi,
 *             furti, regali), conserva lo Specchio per i cumuli grossi e
 *             becca ogni GODO! mancato.
 *
 * Il bot vede solo quello che vedrebbe una persona al suo posto: la sua mano,
 * quante carte hanno gli altri, la cima degli scarti. Mai il mazzo.
 */

require_once __DIR__ . '/engine.php';

const GODO_BOT_LEVELS = ['relax', 'tattico', 'spietato'];

function godo_bot_chance(float $p): bool
{
    return random_int(0, 9999) < (int)round($p * 10000);
}

/** Chi beccare prima di muovere (i GODO! mancati degli altri). */
function godo_bot_catches(array $st, int $seat, string $level): array
{
    $chance = ['relax' => 0.25, 'tattico' => 0.6, 'spietato' => 1.0][$level] ?? 0.6;
    $out = [];
    foreach ($st['godo'] as $s => $state) {
        if ($state === 'vuln' && $s !== $seat && count($st['hands'][$s]) === 1 && godo_bot_chance($chance)) {
            $out[] = $s;
        }
    }
    return $out;
}

/** Il colore che il bot ha di piu' in mano (escluse le carte in $skip). */
function godo_bot_best_color(array $hand, array $skip = [], string $fallback = 'r'): string
{
    $count = array_fill_keys(GODO_COLORS, 0);
    foreach ($hand as $c) {
        if (!godo_is_wild($c) && !in_array((int)$c['id'], $skip, true)) {
            $count[$c['c']] += 1 + (godo_is_number($c) ? 0 : 0.5);
        }
    }
    arsort($count);
    $best = array_key_first($count);
    return $count[$best] > 0 ? $best : $fallback;
}

/** L'avversario piu' pericoloso: meno carte in mano (a parita', il prossimo di turno). */
function godo_bot_leader(array $st, int $seat, bool $needTwo = false): ?int
{
    $best = null;
    foreach (godo_active($st) as $s) {
        if ($s === $seat || ($needTwo && count($st['hands'][$s]) < 2)) {
            continue;
        }
        if ($best === null || count($st['hands'][$s]) < count($st['hands'][$best])) {
            $best = $s;
        }
    }
    return $best;
}

function godo_bot_random_target(array $st, int $seat, bool $needTwo = false): ?int
{
    $list = [];
    foreach (godo_active($st) as $s) {
        if ($s !== $seat && (!$needTwo || count($st['hands'][$s]) >= 2)) {
            $list[] = $s;
        }
    }
    return $list ? $list[random_int(0, count($list) - 1)] : null;
}

/** Il bersaglio per una carta che lo chiede (7, Caos). */
function godo_bot_target(array $st, int $seat, array $card, string $level): ?int
{
    $kind = godo_target_kind($st, $card);
    if ($kind === null) {
        return null;
    }
    $needTwo = $card['v'] === 'steal';
    if ($level === 'relax') {
        return godo_bot_random_target($st, $seat, $needTwo);
    }
    if ($card['v'] === 'gift') {
        return godo_bot_leader($st, $seat) ?? godo_bot_random_target($st, $seat);
    }
    return godo_bot_leader($st, $seat, $needTwo) ?? godo_bot_random_target($st, $seat, $needTwo);
}

/** Punteggio di una giocata (piu' alto = meglio) per tattico e spietato. */
function godo_bot_score(array $st, int $seat, array $card, string $level): float
{
    $hand = $st['hands'][$seat];
    $next = godo_next($st, $seat);
    $nextCards = count($st['hands'][$next]);
    $mine = count($hand);
    $score = 10.0;
    $v = $card['v'];
    $mean = $level === 'spietato';

    if (godo_is_number($card)) {
        $score += (int)$v * 0.3; // via prima i numeri alti (valgono di piu' a fine mano)
        // Il 7 scambia: conviene solo se qualcuno ha meno carte di noi.
        if ($v === '7' && in_array($st['rules']['sevenZero'], ['seven', 'full'], true)) {
            $leader = godo_bot_leader($st, $seat);
            $score += ($leader !== null && count($st['hands'][$leader]) < $mine - 1) ? 8 : -6;
        }
        if ($v === '0' && in_array($st['rules']['sevenZero'], ['zero', 'full'], true)) {
            $prev = godo_next($st, $seat, 1, -(int)$st['dir']);
            $score += count($st['hands'][$prev]) < $mine ? 5 : -4;
        }
    } elseif (godo_is_wild($card)) {
        // I jolly si tengono per quando servono.
        $score -= 6;
        $draw = godo_draw_value($card);
        if ($draw > 0) {
            $score += $nextCards <= 3 ? 10 : ($mean ? 4 : 0);
        }
        if ($v === 'reflect') {
            $score -= 10; // lo Specchio si tiene per i cumuli
        }
        if (in_array($v, ['swap', 'steal', 'xray', 'gift', 'bomb'], true)) {
            $leader = godo_bot_leader($st, $seat);
            $score += ($leader !== null && count($st['hands'][$leader]) <= 2) ? 9 : ($mean ? 2 : -2);
            if ($v === 'swap' && $leader !== null && count($st['hands'][$leader]) >= $mine) {
                $score -= 12;
            }
        }
        if ($v === 'shuffle') {
            $score += $mine > 8 ? 8 : -5;
        }
        if ($v === 'vortex') {
            $prev = godo_next($st, $seat, 1, -(int)$st['dir']);
            $score += count($st['hands'][$prev]) < $mine ? 4 : -4;
        }
    } else {
        // Azioni colorate: piu' utili quando il prossimo sta per chiudere.
        $score += $nextCards <= 2 ? 8 : 2;
        if ($v === 'disc') {
            $same = count(array_filter($hand, static fn($c) => $c['c'] === $card['c']));
            $score += $same * 2;
        }
        if ($v === 'skipall') {
            $score += 3;
        }
        if (godo_draw_value($card) > 0 && $mean) {
            $score += 3;
        }
    }
    // Restare sul colore che abbiamo di piu'.
    if (!godo_is_wild($card) && $card['c'] === godo_bot_best_color($hand, [(int)$card['id']], $card['c'])) {
        $score += 2;
    }
    return $score + random_int(0, 100) / 100;
}

/** L'azione del bot nel suo turno (o nella fase in cui si trova). */
function godo_bot_action(array $st, int $seat, string $level = 'tattico'): array
{
    $level = in_array($level, GODO_BOT_LEVELS, true) ? $level : 'tattico';
    $hand = $st['hands'][$seat];
    $byId = [];
    foreach ($hand as $c) {
        $byId[(int)$c['id']] = $c;
    }
    $callChance = ['relax' => 0.8, 'tattico' => 0.95, 'spietato' => 1.0][$level];

    if ($st['phase'] === 'stack') {
        $options = array_map(static fn($id) => $byId[$id], godo_playable($st, $seat));
        $p = $st['pending'];
        $reflect = array_values(array_filter($options, static fn($c) => $c['v'] === 'reflect'));
        $stack = array_values(array_filter($options, static fn($c) => $c['v'] !== 'reflect'));
        if ($reflect && ($level !== 'relax' || godo_bot_chance(0.5)) && ($p['n'] >= ($level === 'spietato' ? 4 : 6) || !$stack)) {
            return godo_bot_play_action($st, $seat, [$reflect[0]], $level, $callChance);
        }
        if ($stack && ($level !== 'relax' || godo_bot_chance(0.6))) {
            usort($stack, static fn($a, $b) => godo_draw_value($level === 'spietato' ? $b : $a) <=> godo_draw_value($level === 'spietato' ? $a : $b));
            return godo_bot_play_action($st, $seat, [$stack[0]], $level, $callChance);
        }
        if (godo_can_challenge($st)) {
            $chance = ['relax' => 0.1, 'tattico' => 0.3, 'spietato' => 0.45][$level];
            if (godo_bot_chance($chance)) {
                return ['a' => 'challenge'];
            }
        }
        return ['a' => 'draw'];
    }

    if ($st['phase'] === 'drawn') {
        $id = (int)$st['drawnId'];
        if (in_array($id, godo_playable($st, $seat), true) && isset($byId[$id])) {
            $card = $byId[$id];
            $keep = godo_is_wild($card) && $level !== 'relax' && count($hand) > 3 && !godo_draw_value($card);
            if (!$keep || godo_bot_chance(0.3)) {
                return godo_bot_play_action($st, $seat, [$card], $level, $callChance);
            }
        }
        return ['a' => 'pass'];
    }

    $playable = array_map(static fn($id) => $byId[$id], godo_playable($st, $seat));
    if (!$playable) {
        return ['a' => 'draw'];
    }
    if ($level === 'relax') {
        // Preferisce i numeri, per il resto a caso.
        $numbers = array_values(array_filter($playable, 'godo_is_number'));
        $pool = $numbers && godo_bot_chance(0.7) ? $numbers : $playable;
        $card = $pool[random_int(0, count($pool) - 1)];
    } else {
        usort($playable, static fn($a, $b) => godo_bot_score($st, $seat, $b, $level) <=> godo_bot_score($st, $seat, $a, $level));
        $card = $playable[0];
    }
    $cards = [$card];
    // Multi-Drop: insieme le altre carte con lo stesso numero o simbolo.
    if (!empty($st['rules']['multi']) && !godo_is_wild($card) && $level !== 'relax') {
        foreach ($hand as $c) {
            if ((int)$c['id'] !== (int)$card['id'] && !godo_is_wild($c) && $c['v'] === $card['v'] && !in_array($c['v'], ['7', '0'], true)) {
                $cards[] = $c;
            }
        }
        // Il colore che resta attivo e' quello dell'ultima: meglio il colore che abbiamo di piu'.
        if (count($cards) > 1) {
            $best = godo_bot_best_color($hand, array_map(static fn($c) => (int)$c['id'], $cards), $card['c']);
            usort($cards, static fn($a, $b) => ($a['c'] === $best) <=> ($b['c'] === $best));
            // la prima deve restare giocabile
            $firstOk = array_values(array_filter($cards, static fn($c) => godo_matches($st, $c)));
            if ($firstOk) {
                $cards = array_values(array_merge([$firstOk[0]], array_filter($cards, static fn($c) => (int)$c['id'] !== (int)$firstOk[0]['id'])));
            }
            if (godo_finish_blocked($st, $seat, $cards)) {
                $cards = [$card];
            }
        }
    }
    return godo_bot_play_action($st, $seat, $cards, $level, $callChance);
}

/** Costruisce l'azione play: colore, bersaglio, chiamata GODO!. */
function godo_bot_play_action(array $st, int $seat, array $cards, string $level, float $callChance): array
{
    $ids = array_map(static fn($c) => (int)$c['id'], $cards);
    $last = $cards[count($cards) - 1];
    $action = ['a' => 'play', 'cards' => $ids];
    if (godo_is_wild($last)) {
        $hand = $st['hands'][$seat];
        $color = godo_bot_best_color($hand, $ids, GODO_COLORS[random_int(0, 3)]);
        if ($level === 'relax' && godo_bot_chance(0.4)) {
            $color = GODO_COLORS[random_int(0, 3)];
        }
        if ($last['v'] === 'bomb' && $level !== 'relax') {
            // La bomba colpisce chi non ha il colore: meglio uno che abbiamo noi.
            $color = godo_bot_best_color($hand, $ids, $color);
        }
        $action['color'] = $color;
    }
    $target = godo_bot_target($st, $seat, $last, $level);
    if ($target !== null) {
        $action['target'] = $target;
    }
    $left = godo_left_after($st['hands'][$seat], $cards);
    if ($left === 1 && godo_bot_chance($callChance)) {
        $action['godo'] = 1;
    }
    return $action;
}
