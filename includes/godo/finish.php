<?php

declare(strict_types=1);

/**
 * GODO! — la fine di una mano: piazzamenti, serie (Best of 3, Corsa ai 500),
 * statistiche, premi in Godos, agganci a missioni, achievement e sleeve.
 *
 * Si chiama dentro la transazione della mossa che ha chiuso la mano (la
 * stanza e la mano sono gia' bloccate); quello che parla con altri sistemi
 * (achievement, missioni, Posta) parte dopo il commit.
 *
 * Regole anti-farm dei premi:
 *  - niente Godos, statistiche ne' classifica per le partite con meno di due
 *    persone (solo bot = allenamento);
 *  - paga solo chi ha davvero giocato (almeno 3 carte calate in una mano da
 *    almeno godo_settings.min_moves mosse) e non ha lasciato il tavolo;
 *  - tetto giornaliero (godo_settings.daily_cap) contato su godo_rewards;
 *  - un premio per persona, mano e tipo (chiave unica): mai pagato due volte.
 */

require_once __DIR__ . '/store.php';

/** Chiave di un posto nella serie: le persone per id, i bot per nome. */
function godo_series_key(array $seat): string
{
    return (int)$seat['uid'] > 0 && empty($seat['bot']) ? 'u' . (int)$seat['uid'] : 'b' . (string)$seat['name'];
}

/** La serie e' finita con questa mano? */
function godo_series_over(array $rules, array $series, string $winnerKey): bool
{
    return match ($rules['format']) {
        'bo3' => (int)($series['wins'][$winnerKey] ?? 0) >= 2,
        'p500' => (int)($series['points'][$winnerKey] ?? 0) >= 500,
        default => true,
    };
}

function godo_match_finish(mysqli $m, array $row, array $st): void
{
    $matchId = (int)$row['id'];
    $roomId = (int)$row['room_id'];
    $room = godo_room_row($m, $roomId, true);
    if (!$room) {
        return;
    }
    $rules = $st['rules'];
    $winner = (int)$st['winner'];
    $winSeat = $st['seats'][$winner];
    $winnerUid = empty($winSeat['bot']) ? (int)$winSeat['uid'] : 0;
    $practice = (int)$row['practice'] === 1;
    $humans = (int)$row['humans'];

    // Serie.
    $series = json_decode((string)$room['series_json'], true) ?: ['wins' => [], 'points' => []];
    $key = godo_series_key($winSeat);
    $series['wins'][$key] = (int)($series['wins'][$key] ?? 0) + 1;
    $series['points'][$key] = (int)($series['points'][$key] ?? 0) + (int)($st['points'] ?? 0);
    $series['names'] = $series['names'] ?? [];
    foreach ($st['seats'] as $seat) {
        $series['names'][godo_series_key($seat)] = (string)$seat['name'];
    }
    $seriesEnd = godo_series_over($rules, $series, $key);
    $series['last'] = ['match' => $matchId, 'winner' => $key];
    if ($seriesEnd) {
        $series['done'] = 1;
        $series['champion'] = $key;
        unset($series['next_at']);
    } else {
        $series['next_at'] = time() + GODO_NEXT_ROUND;
    }

    // Piazzamenti di ogni posto.
    $place = array_flip($st['ranking']);
    foreach ($st['seats'] as $i => $seat) {
        $uid = empty($seat['bot']) && (int)$seat['uid'] > 0 ? (int)$seat['uid'] : null;
        godo_exec($m, 'INSERT IGNORE INTO godo_match_players (match_id, seat, user_id, place, cards_left, points, is_winner, stats_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            'iiiiiiis', [$matchId, $i, $uid, ($place[$i] ?? $i) + 1, count($st['hands'][$i]), godo_hand_points($st['hands'][$i]), $i === $winner ? 1 : 0,
                json_encode($st['stats'][$i] + ['out' => (int)$seat['out'] && empty($seat['fin']) ? 1 : 0, 'fin' => (int)($seat['fin'] ?? 0), 'auto' => (string)($seat['auto'] ?? '')])]);
    }

    godo_exec($m, "UPDATE godo_matches SET winner_user_id = ?, winner_seat = ?, finished_at = NOW(), series_end = ?, end_reason = 'win' WHERE id = ?", 'iiii',
        [$winnerUid ?: null, $winner, $seriesEnd ? 1 : 0, $matchId]);

    // Statistiche delle persone.
    $now = date('Y-m-d H:i:s');
    $people = [];
    foreach ($st['seats'] as $i => $seat) {
        if (!empty($seat['bot']) || (int)$seat['uid'] <= 0) {
            continue;
        }
        $uid = (int)$seat['uid'];
        $s = $st['stats'][$i];
        $people[$i] = $uid;
        godo_exec($m, 'INSERT IGNORE INTO godo_player_stats (user_id) VALUES (?)', 'i', [$uid]);
        if ($practice) {
            godo_exec($m, 'UPDATE godo_player_stats SET practice_games = practice_games + 1, last_played_at = ? WHERE user_id = ?', 'si', [$now, $uid]);
            continue;
        }
        godo_exec($m, 'UPDATE godo_player_stats SET cards_played = cards_played + ?, godo_calls = godo_calls + ?, catches = catches + ?, caught = caught + ?,
            kos = kos + ?, max_chain = GREATEST(max_chain, ?), max_hand = GREATEST(max_hand, ?), last_played_at = ? WHERE user_id = ?', 'iiiiiiisi',
            [(int)$s['played'], (int)$s['calls'], (int)$s['catches'], (int)$s['caught'], (int)$s['kos'], (int)$s['maxChain'], (int)$s['maxHand'], $now, $uid]);
        if (!$seriesEnd) {
            continue;
        }
        $mode = $rules['mode'] === 'ruthless' ? 'ruthless' : 'classic';
        // Chi ha lasciato il tavolo ha perso, anche se poi l'autopilota ha chiuso la mano per lui.
        $won = $i === $winner && ($series['champion'] ?? '') === 'u' . $uid && ($seat['auto'] ?? '') !== 'left';
        if ($won) {
            $survivor = $mode === 'ruthless' && (int)$s['maxHand'] >= 20 ? 1 : 0;
            $big = $humans >= 6 ? 1 : 0;
            $clean = (int)$s['hit'] === 0 ? 1 : 0;
            godo_exec($m, "UPDATE godo_player_stats SET games = games + 1, wins = wins + 1, games_$mode = games_$mode + 1, wins_$mode = wins_$mode + 1,
                survivor_wins = survivor_wins + ?, big_table_wins = big_table_wins + ?, clean_wins = clean_wins + ?,
                cur_streak = cur_streak + 1, best_streak = GREATEST(best_streak, cur_streak), last_win_at = ? WHERE user_id = ?", 'iiisi',
                [$survivor, $big, $clean, $now, $uid]);
        } else {
            godo_exec($m, "UPDATE godo_player_stats SET games = games + 1, games_$mode = games_$mode + 1, cur_streak = 0 WHERE user_id = ?", 'i', [$uid]);
        }
    }

    // Premi (a serie finita, mai per l'allenamento).
    $rewards = $seriesEnd && !$practice ? godo_rewards_grant($m, $row, $st, $series, $people) : [];

    // La stanza: in attesa della rivincita, o la mano dopo tra qualche secondo.
    if ($seriesEnd) {
        godo_exec($m, "UPDATE godo_rooms SET status = 'lobby', series_json = ? WHERE id = ?", 'si', [json_encode($series), $roomId]);
        godo_exec($m, 'UPDATE godo_room_players SET ready = 0, rematch = 0 WHERE room_id = ?', 'i', [$roomId]);
    } else {
        godo_exec($m, 'UPDATE godo_rooms SET series_json = ? WHERE id = ?', 'si', [json_encode($series), $roomId]);
    }
    godo_room_changed($m, $roomId, true);

    if (!$practice) {
        // Le missioni «gioca» e «vinci» con le stesse regole dei premi: niente a chi ha lasciato il tavolo o non ha giocato davvero.
        $minMoves = max(0, (int)godo_settings($m)['min_moves']);
        $active = [];
        foreach ($people as $i => $uid) {
            $active[$i] = ($st['seats'][$i]['auto'] ?? '') !== 'left' && (int)$st['stats'][$i]['played'] >= 3 && (int)$st['moves'] >= $minMoves;
        }
        $info = ['mode' => $rules['mode'], 'winner' => $winnerUid, 'seriesEnd' => $seriesEnd, 'humans' => $humans, 'stats' => $st['stats'], 'people' => $people,
            'active' => $active, 'champion' => $seriesEnd ? ($series['champion'] ?? '') : ''];
        godo_after_commit(static function () use ($m, $info): void {
            godo_finish_hooks($m, $info);
        });
    }
}

/**
 * I Godos di fine serie: chi ha giocato e chi ha vinto. Restituisce
 * [user_id => [[kind, amount]]].
 */
function godo_rewards_grant(mysqli $m, array $row, array $st, array $series, array $people): array
{
    if (!rt_has_table($m, 'godo_rewards')) {
        return [];
    }
    $set = godo_settings($m);
    $cap = max(0, (int)$set['daily_cap']);
    $minMoves = max(0, (int)$set['min_moves']);
    $humans = count($people);
    $out = [];
    foreach ($people as $seat => $uid) {
        $s = $st['stats'][$seat];
        if (($st['seats'][$seat]['auto'] ?? '') === 'left' || (int)$s['played'] < 3 || (int)$st['moves'] < $minMoves) {
            continue;
        }
        $champion = ($series['champion'] ?? '') === 'u' . $uid;
        $grants = [['play', (int)$set['reward_play']]];
        if ($champion) {
            $grants[] = ['win', (int)$set['reward_win'] + (int)$set['reward_per_human'] * max(0, $humans - 1)];
        }
        foreach ($grants as [$kind, $amount]) {
            $today = (int)(godo_row($m, 'SELECT COALESCE(SUM(amount), 0) AS t FROM godo_rewards WHERE user_id = ? AND created_at >= CURDATE()', 'i', [$uid])['t'] ?? 0);
            $amount = min($amount, max(0, $cap - $today));
            if ($amount <= 0) {
                continue;
            }
            if (godo_exec($m, 'INSERT IGNORE INTO godo_rewards (user_id, match_id, kind, amount) VALUES (?, ?, ?, ?)', 'iisi', [$uid, (int)$row['id'], $kind, $amount]) !== 1) {
                continue;
            }
            godo_exec($m, 'UPDATE utenti SET soldi = soldi + ? WHERE id = ?', 'ii', [$amount, $uid]);
            if (!function_exists('cripsum_log_currency')) {
                require_once __DIR__ . '/../user_audit.php';
            }
            if (function_exists('cripsum_log_currency')) {
                cripsum_log_currency($m, $uid, 'godos', $amount, 'godo_game', $kind . ':' . (int)$row['id'], 'GODO! (' . ($kind === 'win' ? 'vittoria' : 'partita') . ')');
            }
            $out[$uid][] = ['kind' => $kind, 'amount' => $amount];
        }
    }
    return $out;
}

/** Dopo il commit: missioni, statistiche del Rewind, achievement, sleeve esclusive. Non fa mai fallire la mossa. */
function godo_finish_hooks(mysqli $m, array $info): void
{
    foreach ($info['people'] as $seat => $uid) {
        try {
            $won = $info['champion'] === 'u' . $uid;
            $s = $info['stats'][$seat] ?? [];
            require_once __DIR__ . '/../mission_tracker.php';
            if (function_exists('mission_event_exists') && function_exists('trackMissionProgress')) {
                $events = [];
                if ($info['seriesEnd'] && !empty($info['active'][$seat])) {
                    $events[] = ['play_godo', 1];
                    if ($won) {
                        $events[] = ['win_godo', 1];
                    }
                }
                if ((int)($s['catches'] ?? 0) > 0) {
                    $events[] = ['godo_catch', (int)$s['catches']];
                }
                if ((int)($s['stacks'] ?? 0) > 0) {
                    $events[] = ['godo_stack', (int)$s['stacks']];
                }
                foreach ($events as [$event, $times]) {
                    if (mission_event_exists($event)) {
                        trackMissionProgress($m, $uid, $event, $times);
                    }
                }
            }
            require_once __DIR__ . '/../achievements.php';
            if (function_exists('ach_sync') && isset(ach_metric_defs()['godo_wins'])) {
                ach_sync($m, $uid, ['godo']);
            }
            if (is_file(__DIR__ . '/../cosmetics/rewards.php')) {
                require_once __DIR__ . '/../cosmetics/rewards.php';
                if (function_exists('cosm_rewards_sync')) {
                    // Solo le regole di GODO!: le altre (Torre, collezione) non le muove una mano a carte.
                    cosm_rewards_sync($m, $uid, defined('COSM_GODO_RULES') ? array_keys(COSM_GODO_RULES) : null);
                }
            }
        } catch (Throwable $e) {
            error_log('[godo] agganci di fine mano: ' . $e->getMessage());
        }
    }
}

/** Il riepilogo di una mano finita per chi guarda: podio, premi, serie, i suoi Godos. */
function godo_match_result(mysqli $m, array $row, array $st, int $userId): array
{
    $room = godo_room_row($m, (int)$row['room_id']);
    $series = json_decode((string)($room['series_json'] ?? ''), true) ?: null;
    $mine = [];
    if (rt_has_table($m, 'godo_rewards')) {
        foreach (godo_rows($m, 'SELECT kind, amount FROM godo_rewards WHERE user_id = ? AND match_id = ?', 'ii', [$userId, (int)$row['id']]) as $r) {
            $mine[] = ['kind' => (string)$r['kind'], 'amount' => (int)$r['amount']];
        }
    }
    return [
        'winner' => (int)$st['winner'],
        'ranking' => $st['ranking'],
        'points' => (int)($st['points'] ?? 0),
        'awards' => godo_awards($st),
        'seriesEnd' => (int)$row['series_end'] === 1,
        'series' => $series ? ['wins' => $series['wins'] ?? [], 'points' => $series['points'] ?? [], 'names' => $series['names'] ?? [],
            'champion' => $series['champion'] ?? null, 'next_at' => $series['next_at'] ?? null, 'format' => $st['rules']['format']] : null,
        'rewards' => $mine,
        'practice' => (int)$row['practice'] === 1,
        'keys' => array_map('godo_series_key', $st['seats']),
    ];
}
