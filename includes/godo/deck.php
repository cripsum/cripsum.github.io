<?php

declare(strict_types=1);

/**
 * GODO! — le carte e il mazzo.
 *
 * Una carta e' un array ['id' => int, 'c' => colore, 'v' => valore]:
 *   c  r b g y (colori) oppure k (le nere: jolly, speciali della Spietata, Caos);
 *   v  '0'..'9', skip, rev, d2, d4 (colorate); wild, wd4, wrd4, wd6, wd10, roul
 *      (nere); swap, vortex, shuffle, reflect, steal, xray, gift, bomb (Caos).
 * Il disegno di ogni carta e' assets/godo/cards/<c>-<v>.svg.
 *
 * Gli id si danno DOPO aver mescolato: dal numero di una carta non si ricava
 * niente su cos'e'. Al browser arrivano solo gli id delle carte che puo' vedere.
 *
 * Mazzo Classico: 108 carte. Mazzo Spietato: 168 carte (numeri doppi, piu'
 * azioni, colorate +4, Scarta Tutti, Salta Tutti e le quattro nere della
 * modalita'). Le Caos si aggiungono a entrambi, una o due copie per tipo,
 * come le sceglie l'host.
 */

const GODO_COLORS = ['r', 'b', 'g', 'y'];
const GODO_CHAOS = ['swap', 'vortex', 'shuffle', 'reflect', 'steal', 'xray', 'gift', 'bomb'];
const GODO_MODES = ['classic', 'ruthless'];

/** Quante carte pesca chi riceve questa carta (0 = non e' una carta pesca). */
function godo_draw_value(array $card): int
{
    return match ($card['v']) {
        'd2' => 2,
        'd4', 'wd4', 'wrd4' => 4,
        'wd6' => 6,
        'wd10' => 10,
        default => 0,
    };
}

function godo_is_wild(array $card): bool
{
    return ($card['c'] ?? '') === 'k';
}

function godo_is_number(array $card): bool
{
    return strlen((string)$card['v']) === 1 && ctype_digit((string)$card['v']);
}

function godo_is_chaos(array $card): bool
{
    return in_array($card['v'], GODO_CHAOS, true);
}

/** Speciale = tutto cio' che non e' un numero (vale per «Chiusura con Speciale»). */
function godo_is_special(array $card): bool
{
    return !godo_is_number($card);
}

/** Punti a fine mano (formato «Corsa ai 500»). */
function godo_card_points(array $card): int
{
    if (godo_is_number($card)) {
        return (int)$card['v'];
    }
    return godo_is_wild($card) ? 50 : 20;
}

/** Il nome del file del disegno (assets/godo/cards/<codice>.svg). */
function godo_card_code(array $card): string
{
    return $card['c'] . '-' . $card['v'];
}

/** Mescola alla Fisher-Yates con random_int (casualita' crittografica). */
function godo_shuffle(array $cards): array
{
    $cards = array_values($cards);
    for ($i = count($cards) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        if ($j !== $i) {
            [$cards[$i], $cards[$j]] = [$cards[$j], $cards[$i]];
        }
    }
    return $cards;
}

/**
 * La composizione del mazzo, senza id: [[c, v, copie], ...].
 * $chaos: [tipo => copie 0|1|2].
 */
function godo_deck_recipe(string $mode, array $chaos = []): array
{
    $out = [];
    $ruthless = $mode === 'ruthless';
    foreach (GODO_COLORS as $c) {
        if ($ruthless) {
            for ($n = 0; $n <= 9; $n++) {
                $out[] = [$c, (string)$n, 2];
            }
            $out[] = [$c, 'skip', 3];
            $out[] = [$c, 'rev', 3];
            $out[] = [$c, 'd2', 3];
            $out[] = [$c, 'd4', 2];
            $out[] = [$c, 'disc', 3];
            $out[] = [$c, 'skipall', 2];
        } else {
            $out[] = [$c, '0', 1];
            for ($n = 1; $n <= 9; $n++) {
                $out[] = [$c, (string)$n, 2];
            }
            $out[] = [$c, 'skip', 2];
            $out[] = [$c, 'rev', 2];
            $out[] = [$c, 'd2', 2];
        }
    }
    if ($ruthless) {
        $out[] = ['k', 'wrd4', 8];
        $out[] = ['k', 'wd6', 4];
        $out[] = ['k', 'wd10', 4];
        $out[] = ['k', 'roul', 8];
    } else {
        $out[] = ['k', 'wild', 4];
        $out[] = ['k', 'wd4', 4];
    }
    foreach (GODO_CHAOS as $kind) {
        $copies = max(0, min(2, (int)($chaos[$kind] ?? 0)));
        if ($copies > 0) {
            $out[] = ['k', $kind, $copies];
        }
    }
    return $out;
}

/** Il mazzo mescolato, con gli id assegnati dopo aver mescolato. */
function godo_deck_build(string $mode, array $chaos = []): array
{
    $cards = [];
    foreach (godo_deck_recipe($mode, $chaos) as [$c, $v, $copies]) {
        for ($i = 0; $i < $copies; $i++) {
            $cards[] = ['c' => $c, 'v' => $v];
        }
    }
    $cards = godo_shuffle($cards);
    foreach ($cards as $i => &$card) {
        $card = ['id' => $i + 1, 'c' => $card['c'], 'v' => $card['v']];
    }
    unset($card);
    return $cards;
}

/** Quante carte ha un mazzo con questa ricetta. */
function godo_deck_size(string $mode, array $chaos = []): int
{
    return array_sum(array_map(static fn($r) => $r[2], godo_deck_recipe($mode, $chaos)));
}

/** Nome leggibile di una carta (log, testi dei premi). */
function godo_card_label(array $card, string $lang = 'it'): string
{
    $en = $lang === 'en';
    $colors = $en ? ['r' => 'Red', 'b' => 'Blue', 'g' => 'Green', 'y' => 'Yellow'] : ['r' => 'Rosso', 'b' => 'Blu', 'g' => 'Verde', 'y' => 'Giallo'];
    $names = $en
        ? ['skip' => 'Skip', 'rev' => 'Reverse', 'd2' => '+2', 'd4' => '+4', 'disc' => 'Discard All', 'skipall' => 'Skip Everyone',
            'wild' => 'Wild', 'wd4' => 'Wild +4', 'wrd4' => 'Wild Reverse +4', 'wd6' => 'Wild +6', 'wd10' => 'Wild +10', 'roul' => 'Color Roulette']
        : ['skip' => 'Stop', 'rev' => 'Cambio Giro', 'd2' => '+2', 'd4' => '+4', 'disc' => 'Scarta Tutti', 'skipall' => 'Salta Tutti',
            'wild' => 'Jolly', 'wd4' => 'Jolly +4', 'wrd4' => 'Jolly Inverti +4', 'wd6' => 'Jolly +6', 'wd10' => 'Jolly +10', 'roul' => 'Jolly Roulette'];
    if (godo_is_chaos($card)) {
        require_once __DIR__ . '/chaos.php';
        return godo_chaos_info()[$card['v']][$en ? 'name_en' : 'name_it'];
    }
    $value = $names[$card['v']] ?? (string)$card['v'];
    return godo_is_wild($card) ? $value : ($colors[$card['c']] ?? '') . ' ' . $value;
}
