<?php

declare(strict_types=1);

/**
 * Shop Godos — la vetrina della settimana (piano § 3.5).
 *
 * - Cambia lunedi' alle 00:00 Europe/Rome. Non c'e' un cron: la prima
 *   richiesta che ne ha bisogno la genera con GET_LOCK('cosm_vetrina'); la
 *   chiave primaria su week_start garantisce comunque una vetrina sola anche
 *   se il lock non arriva.
 * - La scelta e' ripetibile: stesso seme per settimana (crc32 del lunedi'),
 *   stesso catalogo e stesso storico danno la stessa vetrina. Per questo
 *   l'anteprima delle prossime settimane nel pannello e' quella che uscira'.
 * - Una settimana fissata a mano (mode = manuale) non si rigenera mai.
 */

require_once __DIR__ . '/schema.php';

const COSM_TZ = 'Europe/Rome';

/** Il lunedi' (Y-m-d, ora di Roma) della settimana che contiene $ts. */
function cosm_week_start(?int $ts = null): string
{
    $tz = new DateTimeZone(COSM_TZ);
    $d = (new DateTimeImmutable('@' . ($ts ?? time())))->setTimezone($tz);
    return $d->setISODate((int)$d->format('o'), (int)$d->format('W'), 1)->setTime(0, 0)->format('Y-m-d');
}

/** [inizio, fine) della settimana in timestamp: dal lunedi' 00:00 al lunedi' dopo 00:00, ora di Roma. */
function cosm_week_bounds(string $week): array
{
    $tz = new DateTimeZone(COSM_TZ);
    $start = new DateTimeImmutable($week . ' 00:00:00', $tz);
    return [$start->getTimestamp(), $start->modify('+7 days')->getTimestamp()];
}

/** Il lunedi' $n settimane dopo (o prima, se negativo). */
function cosm_week_shift(string $week, int $n): string
{
    $start = new DateTimeImmutable($week . ' 12:00:00', new DateTimeZone(COSM_TZ));
    return $start->modify(($n >= 0 ? '+' : '') . ($n * 7) . ' days')->format('Y-m-d');
}

/** Settimane intere fra due lunedi' (b - a). */
function cosm_weeks_between(string $a, string $b): int
{
    return (int)round((strtotime($b . ' 12:00:00') - strtotime($a . ' 12:00:00')) / 604800);
}

function cosm_week_seed(string $week): int
{
    return (int)sprintf('%u', crc32('cripsum-shopgodos:' . $week));
}

/** La vetrina salvata di una settimana, o null se non c'e' ancora. */
function cosm_rotation_get(mysqli $mysqli, string $week): ?array
{
    $stmt = $mysqli->prepare('SELECT week_start, mode, seed, note FROM cosmetic_rotations WHERE week_start = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $week);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }

    $rotation = ['week' => $week, 'mode' => (string)$row['mode'], 'seed' => (int)$row['seed'], 'note' => $row['note'], 'sets' => [], 'items' => []];
    $stmt = $mysqli->prepare('SELECT kind, ref_id, position, discount_pct FROM cosmetic_rotation_entries WHERE week_start = ? ORDER BY position ASC, id ASC');
    $stmt->bind_param('s', $week);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($e = $res->fetch_assoc()) {
        $bucket = $e['kind'] === 'set' ? 'sets' : 'items';
        $rotation[$bucket][(int)$e['ref_id']] = ['discount' => (int)$e['discount_pct'], 'position' => (int)$e['position']];
    }
    $stmt->close();
    [$from, $to] = cosm_week_bounds($week);
    $rotation['starts_at'] = $from;
    $rotation['ends_at'] = $to;
    return $rotation;
}

/**
 * La vetrina della settimana in corso, generata se manca. Se non si riesce a
 * generarla (tabelle, errore) restituisce una vetrina vuota: i pezzi
 * permanenti si comprano comunque.
 */
function cosm_rotation_current(mysqli $mysqli, ?int $now = null): array
{
    $week = cosm_week_start($now);
    $rotation = cosm_rotation_get($mysqli, $week);
    if ($rotation === null) {
        try {
            cosm_rotation_ensure($mysqli, $week);
        } catch (Throwable $e) {
            error_log('[cosm] vetrina ' . $week . ': ' . $e->getMessage());
        }
        $rotation = cosm_rotation_get($mysqli, $week);
    }
    if ($rotation === null) {
        [$from, $to] = cosm_week_bounds($week);
        $rotation = ['week' => $week, 'mode' => 'auto', 'seed' => 0, 'note' => null, 'sets' => [], 'items' => [], 'starts_at' => $from, 'ends_at' => $to];
    }
    return $rotation;
}

/**
 * Genera e salva la vetrina di una settimana se non c'e'. Vero se alla fine
 * esiste (generata qui o da un'altra richiesta).
 */
function cosm_rotation_ensure(mysqli $mysqli, string $week, ?int $createdBy = null): bool
{
    if (cosm_rotation_get($mysqli, $week) !== null) {
        return true;
    }

    $got = false;
    $res = $mysqli->query("SELECT GET_LOCK('cosm_vetrina', 5)");
    if ($res) {
        $got = (int)($res->fetch_row()[0] ?? 0) === 1;
        $res->free();
    }

    try {
        if (cosm_rotation_get($mysqli, $week) !== null) {
            return true;
        }
        $plan = cosm_rotation_plan($mysqli, $week);
        return cosm_rotation_store($mysqli, $week, $plan, 'auto', $createdBy, null);
    } finally {
        if ($got) {
            $mysqli->query("SELECT RELEASE_LOCK('cosm_vetrina')");
        }
    }
}

/**
 * Scrive una vetrina in una transazione. Con $replace = false non tocca una
 * settimana gia' salvata (INSERT IGNORE sulla chiave primaria).
 *
 * $plan: ['seed' => int, 'sets' => [[id, discount]...], 'items' => [[id, discount]...]]
 */
function cosm_rotation_store(mysqli $mysqli, string $week, array $plan, string $mode, ?int $createdBy, ?string $note, bool $replace = false): bool
{
    $mysqli->begin_transaction();
    try {
        if ($replace) {
            $del = $mysqli->prepare('DELETE FROM cosmetic_rotation_entries WHERE week_start = ?');
            $del->bind_param('s', $week);
            $del->execute();
            $del->close();
            $stmt = $mysqli->prepare('INSERT INTO cosmetic_rotations (week_start, mode, seed, note, created_by) VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE mode = VALUES(mode), seed = VALUES(seed), note = VALUES(note), created_by = VALUES(created_by)');
        } else {
            $stmt = $mysqli->prepare('INSERT IGNORE INTO cosmetic_rotations (week_start, mode, seed, note, created_by) VALUES (?, ?, ?, ?, ?)');
        }
        $seed = (int)($plan['seed'] ?? 0);
        $stmt->bind_param('ssisi', $week, $mode, $seed, $note, $createdBy);
        $stmt->execute();
        $inserted = $stmt->affected_rows > 0;
        $stmt->close();
        if (!$inserted && !$replace) {
            // Un'altra richiesta l'ha appena salvata.
            $mysqli->rollback();
            return true;
        }

        $ins = $mysqli->prepare('INSERT INTO cosmetic_rotation_entries (week_start, kind, ref_id, position, discount_pct) VALUES (?, ?, ?, ?, ?)');
        $pos = 0;
        foreach (['set' => $plan['sets'] ?? [], 'item' => $plan['items'] ?? []] as $kind => $entries) {
            foreach ($entries as [$id, $discount]) {
                $pos += 10;
                $id = (int)$id;
                $discount = max(0, min(90, (int)$discount));
                $ins->bind_param('ssiii', $week, $kind, $id, $pos, $discount);
                if (!$ins->execute()) {
                    throw new RuntimeException('voce ' . $kind . '#' . $id . ': ' . $ins->error);
                }
            }
        }
        $ins->close();
        $mysqli->commit();
        return true;
    } catch (Throwable $e) {
        $mysqli->rollback();
        throw $e;
    }
}

/** L'ultima settimana (prima di $beforeWeek) in cui ogni pezzo/Set era in vetrina. */
function cosm_rotation_last_seen(mysqli $mysqli, string $kind, string $beforeWeek): array
{
    $out = [];
    $stmt = $mysqli->prepare('SELECT ref_id, MAX(week_start) AS w FROM cosmetic_rotation_entries WHERE kind = ? AND week_start < ? GROUP BY ref_id');
    if (!$stmt) {
        return $out;
    }
    $stmt->bind_param('ss', $kind, $beforeWeek);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $out[(int)$row['ref_id']] = (string)$row['w'];
    }
    $stmt->close();
    return $out;
}

/** Vero se la finestra di date di una riga tocca la settimana [from, to). */
function cosm_window_overlaps(array $row, int $from, int $to): bool
{
    $start = !empty($row['available_from']) ? strtotime((string)$row['available_from']) : false;
    $end = !empty($row['available_until']) ? strtotime((string)$row['available_until']) : false;
    if ($start !== false && $start >= $to) {
        return false;
    }
    if ($end !== false && $end <= $from) {
        return false;
    }
    return true;
}

/**
 * Sceglie a pesi senza ripetizioni. $cands: [id => peso], in ordine di id.
 * $accept($id) puo' scartare un candidato (vincoli). Restituisce gli id scelti.
 */
function cosm_pick_weighted(Random\Randomizer $rng, array $cands, int $n, ?callable $accept = null): array
{
    ksort($cands);
    $picked = [];
    while (count($picked) < $n) {
        $pool = [];
        foreach ($cands as $id => $w) {
            if (!isset($picked[$id]) && $w > 0 && ($accept === null || $accept($id, array_keys($picked)))) {
                $pool[$id] = $w;
            }
        }
        if (!$pool) {
            break;
        }
        $total = array_sum($pool);
        $target = $rng->getInt(1, 1000000) / 1000000 * $total;
        $acc = 0.0;
        $choice = array_key_last($pool);
        foreach ($pool as $id => $w) {
            $acc += $w;
            if ($target <= $acc) {
                $choice = $id;
                break;
            }
        }
        $picked[$choice] = true;
    }
    return array_keys($picked);
}

/**
 * La vetrina che uscirebbe per $week con il catalogo e lo storico di adesso.
 * Non scrive niente. ['seed', 'sets' => [[id, 0]...], 'items' => [[id, sconto]...]]
 */
function cosm_rotation_plan(mysqli $mysqli, string $week): array
{
    $settings = cosm_settings($mysqli);
    $nSets = max(0, min(6, (int)$settings['vetrina_set']));
    $nItems = max(0, min(24, (int)$settings['vetrina_pezzi']));
    $pauseSets = max(0, min(26, (int)$settings['pausa_set']));
    $pauseItems = max(0, min(26, (int)$settings['pausa_pezzi']));
    $deal = max(0, min(90, (int)$settings['affare_sconto']));
    $maxMythicSets = max(0, (int)$settings['mitici_set']);

    $seed = cosm_week_seed($week);
    $rng = new Random\Randomizer(new Random\Engine\Mt19937($seed));
    [$from, $to] = cosm_week_bounds($week);

    $weeksSince = static function (?string $last) use ($week): int {
        return $last === null ? 12 : max(0, min(12, cosm_weeks_between($last, $week)));
    };

    /* ── Set ── */
    $sets = [];
    $res = $mysqli->query("SELECT s.id, s.rarity, s.available_from, s.available_until,
            (SELECT COUNT(*) FROM cosmetic_set_items si JOIN cosmetic_items i ON i.id = si.item_id
             WHERE si.set_id = s.id AND i.active = 1 AND i.archived_at IS NULL) AS pezzi
        FROM cosmetic_sets s
        WHERE s.active = 1 AND s.archived_at IS NULL AND s.pool = 'rotazione'" . (cosm_variants_ready($mysqli) ? ' AND s.variant_of IS NULL' : '') . "
        ORDER BY s.id ASC");
    while ($res && ($row = $res->fetch_assoc())) {
        if ((int)$row['pezzi'] > 0 && cosm_window_overlaps($row, $from, $to)) {
            $sets[(int)$row['id']] = $row;
        }
    }
    $lastSets = cosm_rotation_last_seen($mysqli, 'set', $week);

    $chosenSets = [];
    for ($pause = $pauseSets; $pause >= 0 && count($chosenSets) < $nSets; $pause--) {
        $cands = [];
        foreach ($sets as $id => $row) {
            $since = $weeksSince($lastSets[$id] ?? null);
            if (!isset($lastSets[$id]) || $since >= $pause) {
                $base = $row['rarity'] === 'mitico' ? 0.8 : 1.0;
                $cands[$id] = $base * (1 + $since / 6);
            }
        }
        $chosenSets = array_merge($chosenSets, cosm_pick_weighted($rng, array_diff_key($cands, array_flip($chosenSets)), $nSets - count($chosenSets),
            static function (int $id, array $already) use ($sets, $chosenSets, $maxMythicSets): bool {
                if ($sets[$id]['rarity'] !== 'mitico') {
                    return true;
                }
                $mythic = 0;
                foreach (array_merge($chosenSets, $already) as $other) {
                    $mythic += $sets[$other]['rarity'] === 'mitico' ? 1 : 0;
                }
                return $mythic < $maxMythicSets;
            }));
    }

    /* ── Pezzi singoli (fuori dai Set) ── */
    $items = [];
    $res = $mysqli->query("SELECT i.id, i.slot, i.rarity, i.available_from, i.available_until, i.stock_left, i.stock_total
        FROM cosmetic_items i
        LEFT JOIN cosmetic_set_items si ON si.item_id = i.id
        WHERE si.item_id IS NULL AND i.active = 1 AND i.archived_at IS NULL AND i.pool = 'rotazione'" . (cosm_variants_ready($mysqli) ? ' AND i.variant_of IS NULL' : '') . "
        ORDER BY i.id ASC"); // i colori di un pezzo seguono il principale (cosm_item_offer)
    while ($res && ($row = $res->fetch_assoc())) {
        $soldOut = $row['stock_total'] !== null && (int)$row['stock_left'] <= 0;
        if (!$soldOut && cosm_window_overlaps($row, $from, $to)) {
            $items[(int)$row['id']] = $row;
        }
    }
    $lastItems = cosm_rotation_last_seen($mysqli, 'item', $week);

    // Quanti per rarita': 1 Mitico, 3 Leggendari, il resto Epici (con 8: 4).
    $targets = ['mitico' => min(1, $nItems), 'leggendario' => min(3, max(0, $nItems - 1))];
    $targets['epico'] = max(0, $nItems - $targets['mitico'] - $targets['leggendario']);
    $perSlot = 2;

    $chosen = [];
    $slotCount = static function (array $ids) use ($items): array {
        $c = [];
        foreach ($ids as $id) {
            $c[$items[$id]['slot']] = ($c[$items[$id]['slot']] ?? 0) + 1;
        }
        return $c;
    };
    $accept = static function (int $id, array $already) use (&$chosen, $items, $slotCount, $perSlot): bool {
        $counts = $slotCount(array_merge($chosen, $already));
        return ($counts[$items[$id]['slot']] ?? 0) < $perSlot;
    };
    $candsFor = static function (int $pause, ?string $rarity) use ($items, $lastItems, $weeksSince, &$chosen): array {
        $cands = [];
        foreach ($items as $id => $row) {
            if (in_array($id, $chosen, true) || ($rarity !== null && $row['rarity'] !== $rarity)) {
                continue;
            }
            $since = $weeksSince($lastItems[$id] ?? null);
            if (!isset($lastItems[$id]) || $since >= $pause) {
                $cands[$id] = 1 + $since / 6;
            }
        }
        return $cands;
    };

    foreach (['mitico', 'leggendario', 'epico'] as $rarity) {
        $want = $targets[$rarity];
        for ($pause = $pauseItems; $pause >= 0 && $want > 0; $pause--) {
            $got = cosm_pick_weighted($rng, $candsFor($pause, $rarity), $want, $accept);
            $chosen = array_merge($chosen, $got);
            $want -= count($got);
        }
    }
    // Se una rarita' non bastava, si riempie con quello che c'e'.
    for ($pause = $pauseItems; $pause >= 0 && count($chosen) < $nItems; $pause--) {
        $chosen = array_merge($chosen, cosm_pick_weighted($rng, $candsFor($pause, null), $nItems - count($chosen), $accept));
    }
    if (count($chosen) < $nItems) {
        // Ultima risorsa: anche oltre il limite per tipo.
        $chosen = array_merge($chosen, cosm_pick_weighted($rng, $candsFor(0, null), $nItems - count($chosen)));
    }

    // L'affare: uno fra gli Epici e i Leggendari scelti.
    $dealId = null;
    if ($deal > 0) {
        $dealCands = [];
        foreach ($chosen as $id) {
            if (in_array($items[$id]['rarity'], ['epico', 'leggendario'], true)) {
                $dealCands[$id] = 1.0;
            }
        }
        $dealId = cosm_pick_weighted($rng, $dealCands, 1)[0] ?? null;
    }

    $rank = ['mitico' => 0, 'leggendario' => 1, 'epico' => 2, 'raro' => 3, 'comune' => 4];
    $order = array_flip($chosen);
    usort($chosen, static fn(int $a, int $b): int => [$rank[$items[$a]['rarity']], $order[$a]] <=> [$rank[$items[$b]['rarity']], $order[$b]]);

    return [
        'seed' => $seed,
        'sets' => array_map(static fn(int $id): array => [$id, 0], $chosenSets),
        'items' => array_map(static fn(int $id): array => [$id, $id === $dealId ? $deal : 0], $chosen),
    ];
}
