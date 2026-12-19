<?php

/**
 * Cripsum™ — Rewind 2026: le sezioni nuove
 *
 * Tutto quello che il Rewind racconta dei giochi e delle funzioni arrivati
 * dopo la prima versione: GODO!, la Torre, i Duelli 2.0 divisi per modalita',
 * Cripsumdle, il rivale, lo Shop Godos, gli eventi live del gacha, la
 * collezione per rarita', GoonLand, la community, i mesi e la serie record.
 *
 * Stesse regole del resto del generatore (includes/rewind_helpers.php): ogni
 * query passa da rewind_rows/rewind_row/rewind_count, che su una tabella o una
 * colonna mancante restituiscono vuoto invece di fermare tutto. Una sezione
 * senza dati torna con has_data = false e la sua slide salta.
 *
 * @package Cripsum\Rewind
 */

// ── Mesi e serie record (dal calendario gia' calcolato) ─────

/**
 * Ore mese per mese e la serie piu' lunga di giorni consecutivi, tutte e due
 * dentro il periodo: cosi' «23 giorni di fila» e il calendario dicono la
 * stessa cosa.
 */
function rewind_section_months(array $calendar): array
{
    $days = $calendar['days'] ?? [];
    $months = [];
    $streak = 0;
    $best = 0;
    $bestEnd = null;
    $prev = null;

    foreach ($days as $day => $info) {
        $ym = substr((string)$day, 0, 7);
        $months[$ym] = ($months[$ym] ?? 0) + (int)($info['seconds'] ?? 0);

        $ts = strtotime((string)$day);
        $streak = ($prev !== null && $ts - $prev <= 90000) ? $streak + 1 : 1;
        if ($streak > $best) {
            $best = $streak;
            $bestEnd = (string)$day;
        }
        $prev = $ts;
    }

    ksort($months);
    $list = [];
    $bestMonth = null;
    foreach ($months as $ym => $seconds) {
        $list[] = ['month' => $ym, 'seconds' => $seconds, 'hours' => (int)round($seconds / 3600)];
        if ($bestMonth === null || $seconds > $bestMonth['seconds']) {
            $bestMonth = ['month' => $ym, 'seconds' => $seconds, 'hours' => (int)round($seconds / 3600)];
        }
    }

    return [
        'list'           => $list,
        'best'           => $bestMonth,
        'longest_streak' => $best,
        'streak_end'     => $bestEnd,
        'streak_start'   => $bestEnd ? date('Y-m-d', strtotime($bestEnd . ' -' . max(0, $best - 1) . ' days')) : null,
        'has_data'       => count($list) >= 2 && $bestMonth && $bestMonth['seconds'] > 0,
    ];
}

// ── Collezione per rarita' ───────────────────────────────────

/**
 * Quanti personaggi hai per «scaffale», su quanti ne esistono: le stesse
 * fasce dell'inventario, cioe' ogni rarita' seguita dalla sua versione
 * limitata (Segreto → Segreto limitato → The One).
 *
 * Il limitato e' un flag (personaggi.limitato); sui database piu' vecchi
 * c'e' solo la categoria «limited»: si prova prima l'uno, poi l'altra.
 */
function rewind_section_rarities(mysqli $mysqli, int $userId): array
{
    $queries = [
        'COALESCE(p.limitato, 0)',
        "(LOWER(COALESCE(p.categoria, '')) IN ('limited', 'limitato'))",
        '0',
    ];

    $rows = [];
    foreach ($queries as $limited) {
        $rows = rewind_rows(
            $mysqli,
            "SELECT p.`rarità` AS rarita, $limited AS lim, COUNT(*) AS total, SUM(up.personaggio_id IS NOT NULL) AS owned
             FROM personaggi p
             LEFT JOIN utenti_personaggi up ON up.personaggio_id = p.id AND up.utente_id = ?
             GROUP BY p.`rarità`, lim",
            'i',
            [$userId]
        );
        if ($rows !== []) {
            break;
        }
    }

    $order = ['comune', 'raro', 'epico', 'leggendario', 'speciale', 'segreto', 'theone'];
    $rank = static function (string $rarity, bool $limited) use ($order): int {
        $i = array_search($rarity, $order, true);
        return ($i === false ? 50 : $i) * 2 + ($limited ? 1 : 0);
    };

    $out = [];
    foreach ($rows as $row) {
        // «Leggendario », «THE ONE»…: la stessa rarita' scritta in modi diversi va nello stesso scaffale
        $rarity = function_exists('rewind_rarity_key') ? rewind_rarity_key($row['rarita']) : (string)$row['rarita'];
        $limited = (int)$row['lim'] === 1;
        $key = $limited ? $rarity . '_limited' : $rarity;
        $out[$key] ??= ['key' => $key, 'rarity' => $rarity, 'limited' => $limited, 'owned' => 0, 'total' => 0, 'rank' => $rank($rarity, $limited)];
        $out[$key]['owned'] += (int)$row['owned'];
        $out[$key]['total'] += (int)$row['total'];
    }
    uasort($out, static fn($a, $b) => $a['rank'] <=> $b['rank']);

    return array_values($out);
}

// ── Eventi live del gacha ────────────────────────────────────

function rewind_section_events(mysqli $mysqli, int $userId, array $period): array
{
    [$from, $to] = rewind_bounds($period);

    $rows = rewind_rows(
        $mysqli,
        'SELECT e.name, e.name_en, e.starts_at, u.pulls, u.free_used, u.rare_drops, u.godos_saved
         FROM gacha_live_event_users u
         INNER JOIN gacha_live_events e ON e.id = u.event_id
         WHERE u.utente_id = ? AND u.last_pull_at BETWEEN ? AND ?
         ORDER BY e.starts_at ASC
         LIMIT 12',
        'iss',
        [$userId, $from, $to]
    );

    $held = rewind_count(
        $mysqli,
        "SELECT COUNT(*) FROM gacha_live_events WHERE scope <> 'user' AND starts_at BETWEEN ? AND ?",
        'ss',
        [$from, $to]
    );

    $sum = static fn(string $k) => array_sum(array_map(static fn($r) => (int)$r[$k], $rows));
    $list = array_map(static fn($r) => [
        'name'    => (string)$r['name'],
        'name_en' => (string)($r['name_en'] ?: $r['name']),
        'date'    => substr((string)$r['starts_at'], 0, 10),
        'pulls'   => (int)$r['pulls'],
    ], $rows);

    return [
        'joined'   => count($rows),
        'held'     => max($held, count($rows)),
        'pulls'    => $sum('pulls'),
        'free'     => $sum('free_used'),
        'rare'     => $sum('rare_drops'),
        'saved'    => $sum('godos_saved'),
        'list'     => $list,
        'has_data' => $rows !== [],
    ];
}

// ── GODO! ────────────────────────────────────────────────────

/**
 * Le mani con almeno due persone (quelle coi soli bot sono allenamento).
 * Le statistiche di ogni mano stanno in un JSON: si sommano qui in PHP,
 * cosi' non serve che il database sappia leggere il JSON.
 */
function rewind_section_godo(mysqli $mysqli, int $userId, array $period): array
{
    [$from, $to] = rewind_bounds($period);

    $rows = rewind_rows(
        $mysqli,
        "SELECT gmp.place, gmp.is_winner, gmp.stats_json, gm.mode
         FROM godo_match_players gmp
         INNER JOIN godo_matches gm ON gm.id = gmp.match_id
         WHERE gmp.user_id = ? AND gm.status = 'finished' AND gm.practice = 0
           AND gm.finished_at BETWEEN ? AND ?
         LIMIT 5000",
        'iss',
        [$userId, $from, $to]
    );

    $out = ['hands' => 0, 'won' => 0, 'podiums' => 0, 'classic' => 0, 'ruthless' => 0, 'cards' => 0,
        'calls' => 0, 'catches' => 0, 'caught' => 0, 'kos' => 0, 'chain' => 0, 'big_hand' => 0];

    foreach ($rows as $row) {
        $out['hands']++;
        $out['won'] += (int)$row['is_winner'] === 1 ? 1 : 0;
        $out['podiums'] += (int)$row['place'] > 0 && (int)$row['place'] <= 3 ? 1 : 0;
        $out[$row['mode'] === 'ruthless' ? 'ruthless' : 'classic']++;
        $s = json_decode((string)$row['stats_json'], true);
        if (!is_array($s)) {
            continue;
        }
        $out['cards'] += (int)($s['played'] ?? 0);
        $out['calls'] += (int)($s['calls'] ?? 0);
        $out['catches'] += (int)($s['catches'] ?? 0);
        $out['caught'] += (int)($s['caught'] ?? 0);
        $out['kos'] += (int)($s['kos'] ?? 0);
        $out['chain'] = max($out['chain'], (int)($s['maxChain'] ?? 0));
        $out['big_hand'] = max($out['big_hand'], (int)($s['maxHand'] ?? 0));
    }

    $out['rate'] = $out['hands'] > 0 ? (int)round($out['won'] / $out['hands'] * 100) : 0;
    $out['has_data'] = $out['hands'] > 0;

    return $out;
}

// ── La Torre ─────────────────────────────────────────────────

function rewind_section_tower(mysqli $mysqli, int $userId, array $period): array
{
    [$from, $to] = rewind_bounds($period);

    $sum = rewind_row(
        $mysqli,
        'SELECT COUNT(*) AS cleared, COALESCE(MAX(floor), 0) AS best, COALESCE(SUM(floor % 10 = 0), 0) AS bosses
         FROM game_tower_clears
         WHERE user_id = ? AND cleared_at BETWEEN ? AND ?',
        'iss',
        [$userId, $from, $to]
    ) ?? [];

    $fastest = rewind_row(
        $mysqli,
        'SELECT floor, turns FROM game_tower_clears
         WHERE user_id = ? AND cleared_at BETWEEN ? AND ? AND turns > 0 AND floor >= 10
         ORDER BY turns ASC, floor DESC LIMIT 1',
        'iss',
        [$userId, $from, $to]
    );

    $cleared = (int)($sum['cleared'] ?? 0);

    return [
        'cleared'  => $cleared,
        'best'     => (int)($sum['best'] ?? 0),
        'bosses'   => (int)($sum['bosses'] ?? 0),
        'fastest'  => $fastest ? ['floor' => (int)$fastest['floor'], 'turns' => (int)$fastest['turns']] : null,
        'has_data' => $cleared > 0,
    ];
}

// ── Duelli 2.0 ───────────────────────────────────────────────

/**
 * Le partite per modalita' (classificate, contro i bot, private), il picco in
 * classificata con la curva del punteggio e la serie di vittorie piu' lunga.
 */
function rewind_section_duels(mysqli $mysqli, int $userId, array $period): array
{
    [$from, $to] = rewind_bounds($period);

    $modes = [];
    foreach (rewind_rows(
        $mysqli,
        "SELECT COALESCE(mode, 'altro') AS mode, COUNT(*) AS played, SUM(winner_id = ?) AS won
         FROM game_matches
         WHERE (player1_id = ? OR player2_id = ?) AND status = 'finished' AND finished_at BETWEEN ? AND ?
         GROUP BY COALESCE(mode, 'altro')",
        'iiiss',
        [$userId, $userId, $userId, $from, $to]
    ) as $row) {
        $modes[(string)$row['mode']] = ['played' => (int)$row['played'], 'won' => (int)$row['won']];
    }

    // la curva: il punteggio dopo ogni classificata, in ordine
    $ranked = rewind_rows(
        $mysqli,
        "SELECT winner_id, winner_rating_after, loser_rating_after, winner_rating_delta, loser_rating_delta
         FROM game_matches
         WHERE mode = 'ranked' AND status = 'finished' AND (winner_id = ? OR loser_id = ?)
           AND finished_at BETWEEN ? AND ?
         ORDER BY finished_at ASC, id ASC
         LIMIT 2000",
        'iiss',
        [$userId, $userId, $from, $to]
    );

    $series = [];
    $start = null;
    $streak = 0;
    $bestStreak = 0;
    foreach ($ranked as $row) {
        $won = (int)$row['winner_id'] === $userId;
        $after = $won ? $row['winner_rating_after'] : $row['loser_rating_after'];
        $delta = $won ? $row['winner_rating_delta'] : $row['loser_rating_delta'];
        if ($after !== null) {
            if ($start === null) {
                $start = (int)$after - (int)$delta;
            }
            $series[] = (int)$after;
        }
        $streak = $won ? $streak + 1 : 0;
        $bestStreak = max($bestStreak, $streak);
    }

    // al massimo 40 punti per la curva: bastano a disegnarla e non pesano
    if (count($series) > 40) {
        $step = (count($series) - 1) / 39;
        $sampled = [];
        for ($i = 0; $i < 40; $i++) {
            $sampled[] = $series[(int)round($i * $step)];
        }
        $peakValue = max($series);
        if (!in_array($peakValue, $sampled, true)) {
            $sampled[array_search(max($sampled), $sampled, true)] = $peakValue;
        }
        $series = $sampled;
    }

    $total = array_sum(array_column($modes, 'played'));
    $rk = $modes['ranked'] ?? ['played' => 0, 'won' => 0];

    return [
        'played'      => $total,
        'won'         => array_sum(array_column($modes, 'won')),
        'ranked'      => $rk['played'],
        'ranked_won'  => $rk['won'],
        'bot'         => ($modes['bot']['played'] ?? 0),
        'private'     => ($modes['private']['played'] ?? 0),
        'tower'       => ($modes['tower']['played'] ?? 0),
        'peak'        => $series !== [] ? max($series) : null,
        'start'       => $start,
        'rating'      => $series,
        'best_streak' => $bestStreak,
        'has_data'    => $total > 0,
        'has_ranked'  => count($series) >= 3,
    ];
}

// ── Cripsumdle ───────────────────────────────────────────────

function rewind_section_cripsumdle(mysqli $mysqli, int $userId, array $period): array
{
    [$from, $to] = rewind_bounds($period);

    $rows = rewind_rows(
        $mysqli,
        "SELECT esito, tentativi_usati, is_daily
         FROM cripsumdle_partite
         WHERE utente_id = ? AND creato_il BETWEEN ? AND ?
         ORDER BY creato_il ASC, id ASC
         LIMIT 3000",
        'iss',
        [$userId, $from, $to]
    );

    $grid = '';
    $won = 0;
    $first = 0;
    $daily = 0;
    $streak = 0;
    $best = 0;
    foreach ($rows as $row) {
        $win = $row['esito'] === 'vinto';
        $isFirst = $win && (int)$row['tentativi_usati'] === 1;
        $grid .= $win ? ($isFirst ? 'f' : 'w') : 'l';
        $won += $win ? 1 : 0;
        $first += $isFirst ? 1 : 0;
        $daily += $win && (int)$row['is_daily'] === 1 ? 1 : 0;
        $streak = $win ? $streak + 1 : 0;
        $best = max($best, $streak);
    }

    $played = count($rows);

    return [
        'played'   => $played,
        'won'      => $won,
        'first'    => $first,
        'daily'    => $daily,
        'streak'   => $best,
        // la griglia ne disegna al massimo le ultime 154 (14 x 11)
        'grid'     => substr($grid, -154),
        'has_data' => $played > 0,
    ];
}

// ── Il rivale ────────────────────────────────────────────────

/**
 * Chi ti ha battuto piu' volte, fra Duelli (classificate e private) e GODO!.
 *
 * Parla di un'altra persona, quindi le stesse regole dell'amico piu'
 * chattato (rewind_top_partner): amicizia reciproca registrata, l'altra
 * persona non ha tolto il consenso, mai sul link pubblico.
 */
function rewind_section_rival(mysqli $mysqli, int $userId, array $period): ?array
{
    [$from, $to] = rewind_bounds($period);
    $tally = [];
    $add = static function (int $other, int $beatYou, int $youBeat) use (&$tally, $userId) {
        if ($other <= 0 || $other === $userId) return;
        $tally[$other] = $tally[$other] ?? ['beat_you' => 0, 'you_beat' => 0];
        $tally[$other]['beat_you'] += $beatYou;
        $tally[$other]['you_beat'] += $youBeat;
    };

    foreach (rewind_rows(
        $mysqli,
        "SELECT IF(player1_id = ?, player2_id, player1_id) AS other,
                SUM(winner_id <> ?) AS beat_you, SUM(winner_id = ?) AS you_beat
         FROM game_matches
         WHERE (player1_id = ? OR player2_id = ?) AND player2_id IS NOT NULL
           AND mode IN ('ranked', 'private') AND status = 'finished' AND winner_id IS NOT NULL
           AND finished_at BETWEEN ? AND ?
         GROUP BY other",
        'iiiiiss',
        [$userId, $userId, $userId, $userId, $userId, $from, $to]
    ) as $row) {
        $add((int)$row['other'], (int)$row['beat_you'], (int)$row['you_beat']);
    }

    foreach (rewind_rows(
        $mysqli,
        "SELECT gm.winner_user_id AS other, COUNT(*) AS n
         FROM godo_matches gm
         INNER JOIN godo_match_players me ON me.match_id = gm.id AND me.user_id = ?
         WHERE gm.status = 'finished' AND gm.practice = 0 AND gm.winner_user_id IS NOT NULL
           AND gm.winner_user_id <> ? AND gm.finished_at BETWEEN ? AND ?
         GROUP BY gm.winner_user_id",
        'iiss',
        [$userId, $userId, $from, $to]
    ) as $row) {
        $add((int)$row['other'], (int)$row['n'], 0);
    }

    foreach (rewind_rows(
        $mysqli,
        "SELECT other.user_id AS other, COUNT(*) AS n
         FROM godo_matches gm
         INNER JOIN godo_match_players me ON me.match_id = gm.id AND me.user_id = ? AND me.is_winner = 1
         INNER JOIN godo_match_players other ON other.match_id = gm.id AND other.user_id IS NOT NULL AND other.user_id <> ?
         WHERE gm.status = 'finished' AND gm.practice = 0 AND gm.finished_at BETWEEN ? AND ?
         GROUP BY other.user_id",
        'iiss',
        [$userId, $userId, $from, $to]
    ) as $row) {
        if (isset($tally[(int)$row['other']])) {
            $tally[(int)$row['other']]['you_beat'] += (int)$row['n'];
        }
    }

    // chi ti ha battuto di piu'; a parita', chi hai sfidato di piu'
    uasort($tally, static fn($a, $b) => [$b['beat_you'], $b['beat_you'] + $b['you_beat']] <=> [$a['beat_you'], $a['beat_you'] + $a['you_beat']]);

    foreach (array_slice($tally, 0, 5, true) as $otherId => $score) {
        if ($score['beat_you'] < 2) {
            break;
        }
        $ok = rewind_row(
            $mysqli,
            'SELECT u.username, u.display_name, COALESCE(p.share_top_friend, 1) AS consent
             FROM utenti u
             INNER JOIN friendships f ON f.user_one_id = LEAST(?, u.id) AND f.user_two_id = GREATEST(?, u.id)
             LEFT JOIN user_stats_prefs p ON p.utente_id = u.id
             WHERE u.id = ? LIMIT 1',
            'iii',
            [$userId, $userId, $otherId]
        );
        if ($ok === null || (int)$ok['consent'] !== 1) {
            continue;
        }

        return [
            'id'           => (int)$otherId,
            'username'     => (string)$ok['username'],
            'display_name' => (string)($ok['display_name'] ?: $ok['username']),
            'avatar'       => rewind_avatar_url((int)$otherId, 256),
            'beat_you'     => $score['beat_you'],
            'you_beat'     => $score['you_beat'],
        ];
    }

    return null;
}

// ── Shop Godos ───────────────────────────────────────────────

function rewind_section_shop(mysqli $mysqli, int $userId, array $period): array
{
    [$from, $to] = rewind_bounds($period);

    $sum = rewind_row(
        $mysqli,
        'SELECT COUNT(*) AS n, COALESCE(SUM(price_godos), 0) AS spent
         FROM cosmetic_purchases
         WHERE user_id = ? AND refunded_at IS NULL AND created_at BETWEEN ? AND ?',
        'iss',
        [$userId, $from, $to]
    ) ?? [];

    $items = rewind_rows(
        $mysqli,
        "SELECT cp.price_godos AS price,
                COALESCE(ci.name_it, cs.name_it) AS name,
                COALESCE(NULLIF(ci.name_en, ''), NULLIF(cs.name_en, ''), ci.name_it, cs.name_it) AS name_en,
                COALESCE(ci.rarity, cs.rarity, 'comune') AS rarity
         FROM cosmetic_purchases cp
         LEFT JOIN cosmetic_items ci ON cp.kind = 'item' AND ci.id = cp.ref_id
         LEFT JOIN cosmetic_sets cs ON cp.kind = 'set' AND cs.id = cp.ref_id
         WHERE cp.user_id = ? AND cp.refunded_at IS NULL AND cp.created_at BETWEEN ? AND ?
         ORDER BY cp.price_godos DESC, cp.id ASC
         LIMIT 4",
        'iss',
        [$userId, $from, $to]
    );

    $n = (int)($sum['n'] ?? 0);

    return [
        'purchases' => $n,
        'spent'     => (int)($sum['spent'] ?? 0),
        'items'     => array_map(static fn($r) => [
            'name'    => (string)($r['name'] ?? ''),
            'name_en' => (string)($r['name_en'] ?? ''),
            'price'   => (int)$r['price'],
            'rarity'  => (string)$r['rarity'],
        ], array_values(array_filter($items, static fn($r) => ($r['name'] ?? '') !== ''))),
        'has_data'  => $n > 0,
    ];
}

// ── GoonLand ─────────────────────────────────────────────────

/**
 * Solo per chi ha attivato la modalita' maggiorenni (utenti.nsfw = 1): per
 * gli altri la sezione non viene nemmeno calcolata.
 *
 * I click per giorno esistono da migrations/2026_12_19_rewind_2026.sql:
 * finche' il periodo non ne contiene, si usa il totale di sempre e lo si
 * dice (all_time) al front-end.
 */
function rewind_section_goon(mysqli $mysqli, int $userId, array $period, bool $adult): array
{
    if (!$adult) {
        return ['has_data' => false];
    }

    [$from, $to] = rewind_bounds($period);

    $daily = rewind_row(
        $mysqli,
        'SELECT COALESCE(SUM(goon_clicks), 0) AS clicks, COALESCE(SUM(goon_smash), 0) AS smash,
                COALESCE(SUM(goon_pass), 0) AS pass, COALESCE(SUM(goon_quiz), 0) AS quiz
         FROM user_daily_stats WHERE utente_id = ? AND `day` BETWEEN ? AND ?',
        'iss',
        [$userId, $period['start'], $period['end']]
    ) ?? [];

    $clicks = (int)($daily['clicks'] ?? 0);
    $allTime = false;
    if ($clicks === 0) {
        $clicks = rewind_count($mysqli, 'SELECT COALESCE(clickgoon, 0) FROM utenti WHERE id = ?', 'i', [$userId]);
        $allTime = $clicks > 0;
    }

    $arena = rewind_row(
        $mysqli,
        'SELECT COUNT(*) AS runs FROM goonland_arena_runs WHERE utente_id = ? AND creato_il BETWEEN ? AND ?',
        'iss',
        [$userId, $from, $to]
    ) ?? [];

    $champion = rewind_row(
        $mysqli,
        'SELECT winner_name, COUNT(*) AS wins FROM goonland_arena_runs
         WHERE utente_id = ? AND creato_il BETWEEN ? AND ?
         GROUP BY winner_key, winner_name ORDER BY wins DESC, MAX(creato_il) DESC LIMIT 1',
        'iss',
        [$userId, $from, $to]
    );

    $smash = (int)($daily['smash'] ?? 0);
    $pass = (int)($daily['pass'] ?? 0);
    $votes = $smash + $pass;
    $runs = (int)($arena['runs'] ?? 0);

    return [
        'clicks'    => $clicks,
        'all_time'  => $allTime,
        'smash'     => $smash,
        'pass'      => $pass,
        'votes'     => $votes,
        'smash_pct' => $votes > 0 ? (int)round($smash / $votes * 100) : null,
        'quiz'      => (int)($daily['quiz'] ?? 0),
        'arena'     => $runs > 0 ? ['runs' => $runs, 'champion' => (string)($champion['winner_name'] ?? ''), 'wins' => (int)($champion['wins'] ?? 0)] : null,
        'has_data'  => $clicks > 0 || $votes > 0 || $runs > 0,
    ];
}

// ── La community ─────────────────────────────────────────────

/**
 * Quanto ha fatto tutto il sito nello stesso periodo, e la tua parte.
 * Sono poche COUNT su un periodo: a questa scala costano pochi millesimi.
 */
function rewind_section_community(mysqli $mysqli, int $userId, array $period, array $payload): array
{
    [$from, $to] = rewind_bounds($period);

    $pulls = rewind_count($mysqli, 'SELECT COUNT(*) FROM gacha_pull_history WHERE created_at BETWEEN ? AND ?', 'ss', [$from, $to]);
    $messages = rewind_count($mysqli, 'SELECT COUNT(*) FROM messages WHERE created_at BETWEEN ? AND ?', 'ss', [$from, $to])
        + rewind_count($mysqli, 'SELECT COUNT(*) FROM private_messages WHERE created_at BETWEEN ? AND ?', 'ss', [$from, $to])
        + rewind_count($mysqli, 'SELECT COUNT(*) FROM chat_messages WHERE created_at BETWEEN ? AND ?', 'ss', [$from, $to]);
    $games = rewind_count($mysqli, "SELECT COUNT(*) FROM game_matches WHERE status = 'finished' AND finished_at BETWEEN ? AND ?", 'ss', [$from, $to])
        + rewind_count($mysqli, "SELECT COUNT(*) FROM godo_matches WHERE status = 'finished' AND practice = 0 AND finished_at BETWEEN ? AND ?", 'ss', [$from, $to])
        + rewind_count($mysqli, 'SELECT COUNT(*) FROM cripsumdle_partite WHERE creato_il BETWEEN ? AND ?', 'ss', [$from, $to])
        + rewind_count($mysqli, 'SELECT COUNT(*) FROM pullspot_partite WHERE creato_il BETWEEN ? AND ?', 'ss', [$from, $to])
        + rewind_count($mysqli, 'SELECT COUNT(*) FROM animespot_partite WHERE creato_il BETWEEN ? AND ?', 'ss', [$from, $to]);
    $people = rewind_count($mysqli, 'SELECT COUNT(DISTINCT utente_id) FROM user_daily_stats WHERE `day` BETWEEN ? AND ?', 'ss', [$period['start'], $period['end']]);

    $g = $payload['games'] ?? [];
    $mine = (int)($payload['gacha']['pulls'] ?? 0)
        + (int)($payload['social']['msg_total'] ?? 0)
        + (int)($payload['duels']['played'] ?? 0)
        + (int)($payload['godo']['hands'] ?? 0)
        + (int)($payload['cripsumdle']['played'] ?? 0)
        + (int)($g['pullspot_played'] ?? 0)
        + (int)($g['animespot_played'] ?? 0);
    $all = $pulls + $messages + $games;

    return [
        'pulls'    => $pulls,
        'messages' => $messages,
        'games'    => $games,
        'people'   => $people,
        'share'    => $all > 0 ? round($mine / $all * 100, 1) : 0,
        'has_data' => $all > 0 && $people >= 3,
    ];
}

// ── Domande «indovina» ───────────────────────────────────────

/**
 * Le tre risposte alla domanda sulle ore: quella vera, una piu' bassa e una
 * piu' alta, in un ordine che non dice quale sia giusta.
 */
function rewind_hour_guesses(int $hours, int $userId): array
{
    if ($hours <= 0) {
        return [];
    }
    $low = max(1, (int)round($hours * 0.3));
    $high = max($hours + 3, (int)round($hours * 2.4));
    if ($low === $hours) {
        $low = max(0, $hours - 2);
    }
    $list = [$low, $hours, $high];
    // ordine stabile per utente, ma non sempre la vera al centro
    $shift = $userId % 3;
    return array_merge(array_slice($list, $shift), array_slice($list, 0, $shift));
}

/** Tre giochi fra cui indovinare quello piu' giocato. */
function rewind_game_choices(array $payload): array
{
    $g = $payload['games'] ?? [];
    $plays = [
        'godo'       => (int)($payload['godo']['hands'] ?? 0),
        'duelli'     => (int)($payload['duels']['played'] ?? 0),
        'cripsumdle' => (int)($payload['cripsumdle']['played'] ?? 0),
        'pullspot'   => (int)($g['pullspot_played'] ?? 0),
        'animespot'  => (int)($g['animespot_played'] ?? 0),
        'torre'      => (int)($payload['tower']['cleared'] ?? 0),
    ];
    arsort($plays);
    $played = array_filter($plays, static fn($n) => $n > 0);
    if (count($played) < 2) {
        return [];
    }

    $top = array_slice(array_keys($plays), 0, 3);
    $most = array_key_first($played);
    // la risposta giusta non sta sempre in cima
    sort($top);

    return ['most' => $most, 'options' => $top, 'plays' => $plays];
}

/** Il personaggio piu' uscito e altri due fra cui sceglierlo. */
function rewind_character_choices(mysqli $mysqli, int $userId, array $period): array
{
    [$from, $to] = rewind_bounds($period);

    $rows = rewind_rows(
        $mysqli,
        'SELECT p.id, p.nome, p.img_url, COUNT(*) AS n
         FROM gacha_pull_history gph
         INNER JOIN personaggi p ON p.id = gph.personaggio_id
         WHERE gph.utente_id = ? AND gph.created_at BETWEEN ? AND ?
         GROUP BY p.id, p.nome, p.img_url
         ORDER BY n DESC, p.id ASC
         LIMIT 5',
        'iss',
        [$userId, $from, $to]
    );

    if (count($rows) < 3 || (int)$rows[0]['n'] === (int)$rows[1]['n']) {
        return ['top' => array_map(static fn($r) => ['name' => $r['nome'], 'img_url' => rewind_media_url($r['img_url']), 'n' => (int)$r['n']], $rows), 'choices' => []];
    }

    $pick = [$rows[0], $rows[1], $rows[2]];
    $choices = array_map(static fn($r, $i) => [
        'name'    => (string)$r['nome'],
        'img_url' => rewind_media_url($r['img_url']),
        'right'   => $i === 0,
    ], $pick, array_keys($pick));
    // il giusto in mezzo o in fondo, mai sempre primo
    $order = $userId % 2 ? [1, 0, 2] : [2, 1, 0];
    $choices = array_map(static fn($k) => $choices[$k], $order);

    return [
        'top'     => array_map(static fn($r) => ['name' => $r['nome'], 'img_url' => rewind_media_url($r['img_url']), 'n' => (int)$r['n']], $rows),
        'choices' => $choices,
    ];
}

/** Le icone degli achievement sbloccati nel periodo, i piu' pesanti prima. */
function rewind_achievement_icons(mysqli $mysqli, int $userId, array $period): array
{
    [$from, $to] = rewind_bounds($period);

    return array_map(static fn($r) => [
        'name'    => (string)$r['nome'],
        'name_en' => (string)($r['nome_en'] ?: $r['nome']),
        'img_url' => rewind_media_url($r['img_url']),
    ], rewind_rows(
        $mysqli,
        'SELECT a.nome, a.nome_en, a.img_url
         FROM utenti_achievement ua
         INNER JOIN achievement a ON a.id = ua.achievement_id
         WHERE ua.utente_id = ? AND ua.`data` BETWEEN ? AND ?
         ORDER BY a.punti DESC, ua.`data` ASC
         LIMIT 6',
        'iss',
        [$userId, $from, $to]
    ));
}
