<?php

declare(strict_types=1);

/**
 * GODO! — le regole della stanza: valori di partenza, preset e controllo di
 * quello che manda l'host («House Rules Builder»).
 *
 * Le chiavi (salvate in godo_rooms.rules_json e copiate in ogni mano):
 *   mode      classic | ruthless (Spietata)
 *   stack     off | same (stesso tipo) | prog (progressivo) | free (libero)
 *   draw      one (1 carta) | until (fino a giocabile) | max5
 *   sevenZero off | seven | zero | full
 *   jumpIn    0|1  intromissione con la carta identica
 *   multi     0|1  calare doppioni/tris
 *   challenge 0|1  sfida sul Jolly +4 (solo mazzo Classico)
 *   mercy     0 | 20 | 25 | 30  eliminazione a quante carte
 *   finish    1 consentita | 0 vietata  (chiudere con una speciale)
 *   call      manual | auto  (chiamata GODO!)
 *   hand      5 | 7 | 10
 *   format    single | bo3 | p500
 *   end       all (si gioca fino all'ultimo: chi finisce le carte prende il suo posto e gli altri continuano)
 *             | first (la mano finisce al primo che chiude); come il formato, non cambia il nome del preset
 *   timer     8 | 15 | 30 | 0 (nessuno: solo stanze private)
 *   chaos     [tipo => 0|1|2]
 *   scene     auto | bar | club | salotto  la stanza del tavolo 2.5D, uguale per tutti (auto = a caso a ogni
 *             mano); non e' una regola di gioco: non cambia il nome del preset
 */

require_once __DIR__ . '/deck.php';

const GODO_RULE_CHOICES = [
    'mode' => ['classic', 'ruthless'],
    'stack' => ['off', 'same', 'prog', 'free'],
    'draw' => ['one', 'until', 'max5'],
    'sevenZero' => ['off', 'seven', 'zero', 'full'],
    'mercy' => [0, 20, 25, 30],
    'call' => ['manual', 'auto'],
    'hand' => [5, 7, 10],
    'format' => ['single', 'bo3', 'p500'],
    'end' => ['all', 'first'],
    'timer' => [8, 15, 30, 0],
    'scene' => ['auto', 'bar', 'club', 'salotto'],
];

const GODO_PRESETS = ['pura', 'bar', 'spietata', 'blitz', 'custom'];

/** Le regole di partenza di una modalita'. */
function godo_rules_defaults(string $mode = 'classic'): array
{
    $chaos = array_fill_keys(GODO_CHAOS, 0);
    if ($mode === 'ruthless') {
        return ['mode' => 'ruthless', 'stack' => 'prog', 'draw' => 'until', 'sevenZero' => 'full', 'jumpIn' => 0, 'multi' => 0,
            'challenge' => 0, 'mercy' => 25, 'finish' => 1, 'call' => 'manual', 'hand' => 7, 'format' => 'single', 'end' => 'all', 'timer' => 15, 'scene' => 'auto', 'chaos' => $chaos];
    }
    return ['mode' => 'classic', 'stack' => 'off', 'draw' => 'one', 'sevenZero' => 'off', 'jumpIn' => 0, 'multi' => 0,
        'challenge' => 1, 'mercy' => 0, 'finish' => 1, 'call' => 'manual', 'hand' => 7, 'format' => 'single', 'end' => 'all', 'timer' => 15, 'scene' => 'auto', 'chaos' => $chaos];
}

/** I preset: regole complete (Personalizzata = quelle che manda l'host). */
function godo_preset_rules(string $preset): ?array
{
    $all = array_fill_keys(GODO_CHAOS, 1);
    switch ($preset) {
        case 'pura':
            return godo_rules_defaults('classic');
        case 'bar':
            return ['stack' => 'free', 'sevenZero' => 'full', 'jumpIn' => 1, 'multi' => 1, 'challenge' => 0, 'chaos' => $all] + godo_rules_defaults('classic');
        case 'spietata':
            return godo_rules_defaults('ruthless');
        case 'blitz':
            return ['stack' => 'same', 'jumpIn' => 1, 'multi' => 1, 'challenge' => 0, 'hand' => 5, 'timer' => 8] + godo_rules_defaults('classic');
    }
    return null;
}

/**
 * Le regole ripulite: ogni chiave sconosciuta o valore fuori elenco torna a
 * quello di partenza della modalita'. $private: il timer «nessuno» vale solo
 * nelle stanze private.
 */
function godo_rules_clean($in, bool $private = true): array
{
    $in = is_array($in) ? $in : [];
    $mode = in_array($in['mode'] ?? null, GODO_MODES, true) ? (string)$in['mode'] : 'classic';
    $out = godo_rules_defaults($mode);
    foreach (GODO_RULE_CHOICES as $key => $choices) {
        if ($key === 'mode' || !array_key_exists($key, $in)) {
            continue;
        }
        $value = $in[$key];
        if (is_int($choices[0])) {
            $value = is_numeric($value) ? (int)$value : null;
        }
        if (in_array($value, $choices, true)) {
            $out[$key] = $value;
        }
    }
    foreach (['jumpIn', 'multi', 'challenge', 'finish'] as $flag) {
        if (array_key_exists($flag, $in)) {
            $out[$flag] = !empty($in[$flag]) && $in[$flag] !== '0' ? 1 : 0;
        }
    }
    if (isset($in['chaos']) && is_array($in['chaos'])) {
        foreach (GODO_CHAOS as $kind) {
            $out['chaos'][$kind] = max(0, min(2, (int)($in['chaos'][$kind] ?? 0)));
        }
    }
    // La sfida riguarda il Jolly +4, che c'e' solo nel mazzo Classico.
    if ($out['mode'] === 'ruthless') {
        $out['challenge'] = 0;
    }
    if ($out['timer'] === 0 && !$private) {
        $out['timer'] = 15;
    }
    return $out;
}

/** Quale preset corrisponde a queste regole ('custom' se nessuno). */
function godo_rules_preset(array $rules): string
{
    foreach (['pura', 'bar', 'spietata', 'blitz'] as $preset) {
        $p = godo_preset_rules($preset);
        $same = true;
        foreach ($p as $k => $v) {
            if (in_array($k, ['format', 'end', 'timer', 'scene'], true)) {
                continue; // formato, fine mano, timer e stanza non cambiano il nome del preset
            }
            if (($rules[$k] ?? null) !== $v) {
                $same = false;
                break;
            }
        }
        if ($same) {
            return $preset;
        }
    }
    return 'custom';
}

/** Le carte Caos attive (copie > 0). */
function godo_rules_chaos_on(array $rules): array
{
    return array_keys(array_filter($rules['chaos'] ?? [], static fn($n) => (int)$n > 0));
}

/** Etichette leggibili per la lobby e il tavolo. */
function godo_rule_labels(string $lang = 'it'): array
{
    $en = $lang === 'en';
    return [
        'mode' => ['classic' => $en ? 'Classic' : 'Classica', 'ruthless' => $en ? 'Ruthless' : 'Spietata'],
        'stack' => ['off' => 'Off', 'same' => $en ? 'Same type' : 'Stesso tipo', 'prog' => $en ? 'Progressive' : 'Progressivo', 'free' => $en ? 'Free' : 'Libero'],
        'draw' => ['one' => $en ? '1 card' : '1 carta', 'until' => $en ? 'Until playable' : 'Fino a giocabile', 'max5' => $en ? 'Max 5 cards' : 'Max 5 carte'],
        'sevenZero' => ['off' => 'Off', 'seven' => $en ? '7 only' : 'Solo 7', 'zero' => $en ? '0 only' : 'Solo 0', 'full' => $en ? 'Full 7-0' : '7-0 completo'],
        'mercy' => [0 => 'Off', 20 => '20', 25 => '25', 30 => '30'],
        'call' => ['manual' => $en ? 'Manual (+2)' : 'Manuale (+2)', 'auto' => $en ? 'Automatic' : 'Automatica'],
        'hand' => [5 => '5', 7 => '7', 10 => '10'],
        'format' => ['single' => $en ? 'Single game' : 'Partita secca', 'bo3' => 'Best of 3', 'p500' => $en ? 'Race to 500' : 'Corsa ai 500'],
        'end' => ['all' => $en ? 'Play to the last' : "Fino all'ultimo", 'first' => $en ? 'First one out' : 'Al primo che chiude'],
        'timer' => [8 => '8s', 15 => '15s', 30 => '30s', 0 => $en ? 'None' : 'Nessuno'],
        'scene' => ['auto' => $en ? 'Random' : 'A caso', 'bar' => 'Bar', 'club' => 'Club', 'salotto' => $en ? 'Living room' : 'Salotto'],
        'preset' => [
            'pura' => $en ? 'Pure Classic' : 'Classica Pura',
            'bar' => $en ? 'Bar Chaos' : 'Caos da Bar',
            'spietata' => $en ? 'Ruthless' : 'Spietata',
            'blitz' => 'Turbo Blitz',
            'custom' => $en ? 'Custom' : 'Personalizzata',
        ],
    ];
}

/** Una riga breve delle regole (lista delle stanze). */
function godo_rules_summary(array $rules, string $lang = 'it'): string
{
    $l = godo_rule_labels($lang);
    $parts = [$l['preset'][godo_rules_preset($rules)], $l['mode'][$rules['mode']]];
    if ($rules['stack'] !== 'off') {
        $parts[] = 'Stack ' . strtolower($l['stack'][$rules['stack']]);
    }
    if ($rules['mercy'] > 0) {
        $parts[] = 'Mercy ' . $rules['mercy'];
    }
    $chaos = count(godo_rules_chaos_on($rules));
    if ($chaos > 0) {
        $parts[] = ($lang === 'en' ? 'Chaos ×' : 'Caos ×') . $chaos;
    }
    if (($rules['end'] ?? 'all') === 'first') {
        $parts[] = $l['end']['first'];
    }
    $parts[] = $l['timer'][$rules['timer']];
    $scene = (string)($rules['scene'] ?? 'auto');
    if ($scene !== 'auto' && isset($l['scene'][$scene])) {
        $parts[] = $l['scene'][$scene];
    }
    return implode(' · ', array_unique($parts));
}
