<?php

declare(strict_types=1);

/**
 * GODO! — le otto carte Caos: nomi, descrizioni (i tooltip della lobby e del
 * tavolo) e cosa chiedono a chi le gioca.
 *
 *   target  'opponent' = un avversario ancora in gioco; 'any' = chiunque tranne
 *           chi gioca; null = nessuno
 *   color   true = chi la gioca sceglie il colore (tutte sono nere)
 *   steal   il bersaglio deve avere almeno 2 carte (rubare l'ultima carta
 *           farebbe vincere chi la perde)
 *
 * Gli effetti stanno nel motore (engine.php, godo_chaos_effect()).
 */

function godo_chaos_info(): array
{
    return [
        'swap' => [
            'name_it' => 'Scambia Mano', 'name_en' => 'Swap Hands', 'target' => 'opponent', 'color' => true,
            'desc_it' => 'Jolly: scegli un avversario e scambiate le mani. Poi scegli il colore.',
            'desc_en' => 'Wild: pick an opponent and swap hands with them. Then choose the color.',
        ],
        'vortex' => [
            'name_it' => 'Vortice', 'name_en' => 'Vortex', 'target' => null, 'color' => true,
            'desc_it' => 'Jolly: tutti passano la mano al giocatore successivo nel senso del giro.',
            'desc_en' => 'Wild: everyone passes their hand to the next player in the direction of play.',
        ],
        'shuffle' => [
            'name_it' => 'Rimescola Tutto', 'name_en' => 'Shuffle All', 'target' => null, 'color' => true,
            'desc_it' => 'Jolly: tutte le mani vengono raccolte, mescolate e ridistribuite in parti uguali.',
            'desc_en' => 'Wild: all hands are collected, shuffled and dealt back out evenly.',
        ],
        'reflect' => [
            'name_it' => 'Specchio', 'name_en' => 'Reflect', 'target' => null, 'color' => true,
            'desc_it' => 'Jolly: giocalo contro un +2/+4/+6/+10 e l\'intero cumulo torna a chi l\'ha mandato.',
            'desc_en' => 'Wild: play it against a +2/+4/+6/+10 and the whole stack bounces back to the sender.',
        ],
        'steal' => [
            'name_it' => 'Furto', 'name_en' => 'Steal', 'target' => 'opponent', 'color' => true, 'steal' => true,
            'desc_it' => 'Jolly: rubi una carta a caso a un avversario (che ne abbia almeno 2).',
            'desc_en' => 'Wild: steal a random card from an opponent (who has at least 2).',
        ],
        'xray' => [
            'name_it' => 'Sbirciata', 'name_en' => 'X-Ray', 'target' => 'opponent', 'color' => true,
            'desc_it' => 'Jolly: vedi la mano di un avversario per 5 secondi. Solo tu.',
            'desc_en' => 'Wild: see an opponent\'s hand for 5 seconds. Only you.',
        ],
        'gift' => [
            'name_it' => 'Regalo', 'name_en' => 'Gift', 'target' => 'any', 'color' => true,
            'desc_it' => 'Jolly: fai pescare 2 carte a un giocatore qualsiasi del tavolo.',
            'desc_en' => 'Wild: make any player at the table draw 2 cards.',
        ],
        'bomb' => [
            'name_it' => 'Bomba Silenziosa', 'name_en' => 'Color Bomb', 'target' => null, 'color' => true,
            'desc_it' => 'Jolly: scegli un colore. Chi non ha quel colore in mano pesca 1 carta.',
            'desc_en' => 'Wild: pick a color. Every opponent without that color in hand draws 1 card.',
        ],
    ];
}

/** Le carte nere e speciali che non sono Caos, per i tooltip del tavolo. */
function godo_special_info(): array
{
    return [
        'skip' => ['Stop: il prossimo salta il turno.', 'Skip: the next player loses their turn.'],
        'rev' => ['Cambio Giro: si gira dall\'altra parte. In due vale come Stop.', 'Reverse: play changes direction. With two players it works like Skip.'],
        'd2' => ['+2: il prossimo pesca 2 carte.', '+2: the next player draws 2 cards.'],
        'd4' => ['+4 colorato: il prossimo pesca 4 carte.', 'Colored +4: the next player draws 4 cards.'],
        'disc' => ['Scarta Tutti: scarti tutte le carte di quel colore che hai in mano.', 'Discard All: discard every card of that color in your hand.'],
        'skipall' => ['Salta Tutti: tutti saltano, giochi di nuovo.', 'Skip Everyone: everyone is skipped, you play again.'],
        'wild' => ['Jolly: scegli il colore.', 'Wild: choose the color.'],
        'wd4' => ['Jolly +4: scegli il colore, il prossimo pesca 4. Si può sfidare.', 'Wild +4: choose the color, the next player draws 4. It can be challenged.'],
        'wrd4' => ['Jolly Inverti +4: cambia il giro e chi viene dopo pesca 4. In due torna a te!', 'Wild Reverse +4: reverses play and the next player draws 4. With two players it comes back at you!'],
        'wd6' => ['Jolly +6: scegli il colore, il prossimo pesca 6.', 'Wild +6: choose the color, the next player draws 6.'],
        'wd10' => ['Jolly +10: scegli il colore, il prossimo pesca 10.', 'Wild +10: choose the color, the next player draws 10.'],
        'roul' => ['Jolly Roulette: scegli un colore; il prossimo gira carte finché non esce e le tiene tutte.', 'Color Roulette: pick a color; the next player flips cards until it shows up and keeps them all.'],
    ];
}
