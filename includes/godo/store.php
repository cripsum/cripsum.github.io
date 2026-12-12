<?php

declare(strict_types=1);

/**
 * GODO! — stanze e mani nel database.
 *
 * Una stanza (godo_rooms) ha da 2 a 8 posti (godo_room_players.seat) per
 * persone e bot, piu' gli spettatori (seat NULL). Quando l'host avvia, nasce
 * una mano (godo_matches) con lo stato completo del motore in state_json; i
 * posti del motore sono quelli occupati della stanza, in ordine (0..n-1).
 *
 * Ogni mossa: transazione, SELECT ... FOR UPDATE sulla mano, controllo della
 * versione, motore, salvataggio di stato ed eventi, poi (a commit fatto) il
 * timbro del tempo reale g:<stanza>. Chi aspetta lo legge da api/godo/rt.php
 * senza toccare MySQL e chiede api/godo/state.php solo quando cambia.
 *
 * Timeout, bot e autopilota non hanno un cron: la mossa la fa la prima
 * richiesta di stato che arriva dopo la scadenza (godo_room_tick).
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/engine.php';
require_once __DIR__ . '/bot.php';

const GODO_CODE_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
const GODO_GRACE = 45;            // secondi di assenza prima che subentri l'autopilota
const GODO_LOBBY_IDLE = 1800;     // una stanza ferma in attesa si chiude dopo mezz'ora
const GODO_NEXT_ROUND = 9;        // secondi tra una mano e l'altra di una serie
const GODO_EVENTS_MAX = 160;      // oltre questo ritardo il browser riceve la fotografia intera
const GODO_BOT_NAMES = ['Asso', 'Briscola', 'Fante', 'Settebello', 'Mazzetto', 'Scopa', 'Re Nero', 'Cavallo'];

// ─────────────────────────────────────────────────────────────────────────
// Stanze: lettura
// ─────────────────────────────────────────────────────────────────────────

function godo_room_row(mysqli $m, int $roomId, bool $lock = false): ?array
{
    return godo_row($m, 'SELECT * FROM godo_rooms WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), 'i', [$roomId]);
}

function godo_room_rules(array $room): array
{
    return godo_rules_clean(json_decode((string)$room['rules_json'], true), (string)$room['visibility'] === 'private');
}

/** Il codice come si mostra: GODO-ABCD. */
function godo_code_display(string $code): string
{
    return 'GODO-' . strtoupper($code);
}

/** Il codice da quello che scrive la persona («godo-abcd», «ABCD», un link). */
function godo_code_parse(string $in): string
{
    $in = strtoupper(trim($in));
    if (preg_match('/([A-Z0-9]{4})$/', preg_replace('/[^A-Z0-9]/', '', $in), $mt)) {
        $code = $mt[1];
        return strspn($code, GODO_CODE_CHARS) === 4 ? $code : '';
    }
    return '';
}

function godo_room_code(): string
{
    $out = '';
    for ($i = 0; $i < 4; $i++) {
        $out .= GODO_CODE_CHARS[random_int(0, strlen(GODO_CODE_CHARS) - 1)];
    }
    return $out;
}

/** Chi c'e' in una stanza (posti per numero, poi gli spettatori). */
function godo_room_members(mysqli $m, int $roomId, bool $lock = false): array
{
    return godo_rows($m, 'SELECT * FROM godo_room_players WHERE room_id = ? ORDER BY seat IS NULL, seat, id' . ($lock ? ' FOR UPDATE' : ''), 'i', [$roomId]);
}

function godo_member_of(array $members, int $userId): ?array
{
    foreach ($members as $mb) {
        if ((int)$mb['user_id'] === $userId) {
            return $mb;
        }
    }
    return null;
}

/** La stanza aperta in cui si trova una persona (come giocatore o spettatore). */
function godo_room_of(mysqli $m, int $userId): ?array
{
    return godo_row($m, "SELECT r.*, p.seat AS my_seat FROM godo_room_players p JOIN godo_rooms r ON r.id = p.room_id
        WHERE p.user_id = ? AND r.status <> 'closed' ORDER BY r.id DESC LIMIT 1", 'i', [$userId]);
}

function godo_seats_taken(array $members): array
{
    $out = [];
    foreach ($members as $mb) {
        if ($mb['seat'] !== null) {
            $out[(int)$mb['seat']] = $mb;
        }
    }
    ksort($out);
    return $out;
}

function godo_seat_free(array $members, int $max): ?int
{
    $taken = godo_seats_taken($members);
    for ($s = 0; $s < $max; $s++) {
        if (!isset($taken[$s])) {
            return $s;
        }
    }
    return null;
}

function godo_humans(array $members, bool $seatedOnly = true): array
{
    return array_values(array_filter($members, static fn($mb) => $mb['user_id'] !== null && (!$seatedOnly || $mb['seat'] !== null)));
}

/**
 * Qualcosa e' cambiato nella stanza (persone, regole, stato): sale la sua
 * versione e, a commit fatto, il timbro. $list: cambia anche la lista pubblica.
 */
function godo_room_changed(mysqli $m, int $roomId, bool $list = false, array $stamp = []): void
{
    godo_exec($m, 'UPDATE godo_rooms SET version = version + 1, updated_at = NOW() WHERE id = ?', 'i', [$roomId]);
    $row = godo_row($m, 'SELECT version, status, (SELECT COUNT(*) FROM godo_room_players WHERE room_id = ? AND seat IS NOT NULL) AS oc FROM godo_rooms WHERE id = ?', 'ii', [$roomId, $roomId]);
    $values = ['rv' => (int)$row['version'], 'st' => (string)$row['status'], 'oc' => (int)$row['oc']] + $stamp;
    godo_after_commit(static function () use ($roomId, $values, $list): void {
        godo_stamp($roomId, $values);
        if ($list) {
            godo_stamp_list();
        }
    });
}

// ─────────────────────────────────────────────────────────────────────────
// Stanze: creare, entrare, uscire
// ─────────────────────────────────────────────────────────────────────────

/** Una persona puo' stare in una stanza alla volta: chi apre o entra altrove lascia quella di prima. */
function godo_leave_others(mysqli $m, int $userId, int $exceptRoom = 0): void
{
    foreach (godo_rows($m, "SELECT p.room_id FROM godo_room_players p JOIN godo_rooms r ON r.id = p.room_id
        WHERE p.user_id = ? AND r.status <> 'closed' AND p.room_id <> ?", 'ii', [$userId, $exceptRoom]) as $r) {
        godo_room_leave($m, $userId, (int)$r['room_id']);
    }
}

function godo_room_create(mysqli $m, int $userId, array $in): array
{
    $visibility = in_array($in['visibility'] ?? '', ['public', 'friends', 'private'], true) ? (string)$in['visibility'] : 'public';
    $max = max(2, min(8, (int)($in['max'] ?? 6)));
    $rules = godo_rules_for_input($in, $visibility === 'private');
    godo_leave_others($m, $userId);
    return godo_tx($m, static function () use ($m, $userId, $visibility, $max, $rules, $in): array {
        $code = '';
        for ($try = 0; $try < 20; $try++) {
            $code = godo_room_code();
            if (!godo_row($m, 'SELECT 1 FROM godo_rooms WHERE code = ?', 's', [$code])) {
                break;
            }
        }
        $quick = !empty($in['quick']) ? 1 : 0;
        $roomId = godo_insert($m, 'INSERT INTO godo_rooms (code, host_id, visibility, quick, max_players, rules_json) VALUES (?, ?, ?, ?, ?, ?)',
            'sisiis', [$code, $userId, $visibility, $quick, $max, json_encode($rules)]);
        godo_exec($m, 'INSERT INTO godo_room_players (room_id, user_id, seat, ready) VALUES (?, ?, 0, 1)', 'ii', [$roomId, $userId]);
        godo_room_changed($m, $roomId, $visibility !== 'private');
        return ['room' => $roomId, 'code' => godo_code_display($code)];
    });
}

/** Le regole da quello che manda la lobby: un preset, oppure le regole una per una. */
function godo_rules_for_input(array $in, bool $private): array
{
    $preset = (string)($in['preset'] ?? '');
    if ($preset !== '' && $preset !== 'custom' && ($rules = godo_preset_rules($preset)) !== null) {
        // Dal preset si possono cambiare formato, fine mano, timer e la stanza del tavolo.
        foreach (['format', 'end', 'timer', 'scene'] as $k) {
            if (isset($in['rules'][$k])) {
                $rules[$k] = $in['rules'][$k];
            }
        }
        if (isset($in['rules']['chaos']) && is_array($in['rules']['chaos'])) {
            $rules['chaos'] = $in['rules']['chaos'];
        }
        return godo_rules_clean($rules, $private);
    }
    return godo_rules_clean(is_array($in['rules'] ?? null) ? $in['rules'] : [], $private);
}

/** Chi puo' entrare: pubblica tutti, solo amici gli amici dell'host (o chi ha il codice), privata chi ha il codice. */
function godo_can_enter(mysqli $m, array $room, int $userId, bool $withCode): bool
{
    if ($withCode || (string)$room['visibility'] === 'public' || (int)$room['host_id'] === $userId) {
        return true;
    }
    if ((string)$room['visibility'] === 'friends') {
        require_once __DIR__ . '/../social_core.php';
        return function_exists('sc_are_friends') && sc_are_friends($m, (int)$room['host_id'], $userId);
    }
    return false;
}

/**
 * Entrare in una stanza: con il codice o con l'id (lista pubblica, amici).
 * $spectate: per guardare. A mano in corso, o a stanza piena, si guarda.
 */
function godo_room_join(mysqli $m, int $userId, int $roomId, string $code = '', bool $spectate = false): array
{
    if ($code !== '') {
        $found = godo_row($m, "SELECT id FROM godo_rooms WHERE code = ? AND status <> 'closed'", 's', [$code]);
        if (!$found) {
            throw godo_user_error('Nessuna stanza con questo codice.', 'No room with this code.', 404, 'NO_ROOM');
        }
        $roomId = (int)$found['id'];
    }
    $room = godo_room_row($m, $roomId);
    if (!$room || (string)$room['status'] === 'closed') {
        throw godo_user_error('Questa stanza non c\'è più.', 'This room no longer exists.', 404, 'NO_ROOM');
    }
    if (!godo_can_enter($m, $room, $userId, $code !== '')) {
        throw godo_user_error('In questa stanza si entra solo su invito.', 'This room is invite-only.', 403, 'PRIVATE');
    }
    require_once __DIR__ . '/../social_core.php';
    if (function_exists('sc_is_blocked') && rt_has_table($m, 'blocked_users') && sc_is_blocked($m, (int)$room['host_id'], $userId)) {
        throw godo_user_error('Non puoi entrare in questa stanza.', 'You can\'t join this room.', 403, 'BLOCKED');
    }
    godo_leave_others($m, $userId, $roomId);
    return godo_tx($m, static function () use ($m, $userId, $roomId, $spectate): array {
        $room = godo_room_row($m, $roomId, true);
        $members = godo_room_members($m, $roomId, true);
        $mine = godo_member_of($members, $userId);
        if ($mine) {
            // Gia' dentro: uno spettatore puo' sedersi se c'e' posto e non si sta giocando.
            if ($mine['seat'] === null && !$spectate && (string)$room['status'] === 'lobby') {
                $seat = godo_seat_free($members, (int)$room['max_players']);
                if ($seat !== null) {
                    godo_exec($m, 'UPDATE godo_room_players SET seat = ?, ready = 0, last_seen_at = NOW() WHERE id = ?', 'ii', [$seat, (int)$mine['id']]);
                    godo_room_changed($m, $roomId, true);
                }
            }
            return ['room' => $roomId];
        }
        $seat = null;
        if (!$spectate && (string)$room['status'] === 'lobby') {
            $seat = godo_seat_free($members, (int)$room['max_players']);
        }
        if (count($members) >= 40) {
            throw godo_user_error('La stanza è piena.', 'The room is full.', 409, 'FULL');
        }
        godo_exec($m, 'INSERT INTO godo_room_players (room_id, user_id, seat) VALUES (?, ?, ?)', 'iii', [$roomId, $userId, $seat]);
        godo_room_changed($m, $roomId, $seat !== null);
        return ['room' => $roomId, 'seat' => $seat];
    });
}

/** Uscire. In lobby si libera il posto; a mano in corso subentra l'autopilota. L'host passa al primo arrivato. */
function godo_room_leave(mysqli $m, int $userId, int $roomId): array
{
    return godo_tx($m, static function () use ($m, $userId, $roomId): array {
        $room = godo_room_row($m, $roomId, true);
        if (!$room) {
            return ['left' => true];
        }
        $members = godo_room_members($m, $roomId, true);
        $mine = godo_member_of($members, $userId);
        if (!$mine) {
            return ['left' => true];
        }
        godo_exec($m, 'DELETE FROM godo_room_players WHERE id = ?', 'i', [(int)$mine['id']]);
        $now = time();
        if ((string)$room['status'] === 'playing' && $mine['seat'] !== null && !empty($room['match_id'])) {
            $match = godo_match_row($m, (int)$room['match_id'], true);
            if ($match && (string)$match['status'] === 'active') {
                $st = godo_match_state($match);
                $seat = godo_engine_seat($st, $userId);
                if ($seat !== null) {
                    $events = godo_leave($st, $seat, $now);
                    godo_match_save($m, $match, $st, $events);
                }
            }
        }
        $rest = array_values(array_filter($members, static fn($mb) => (int)$mb['id'] !== (int)$mine['id']));
        $humans = godo_humans($rest, false);
        if (!$humans) {
            godo_room_close($m, $room);
            return ['left' => true, 'closed' => true];
        }
        if ((int)$room['host_id'] === $userId) {
            // L'host nuovo: chi e' entrato per primo dopo di lui (seduto o a guardare).
            $next = godo_next_host($humans);
            godo_exec($m, 'UPDATE godo_rooms SET host_id = ? WHERE id = ?', 'ii', [(int)$next['user_id'], $roomId]);
        }
        // A mano in corso senza piu' persone sedute: la mano si chiude.
        if ((string)$room['status'] === 'playing' && !godo_humans($rest, true)) {
            godo_room_abort($m, $room, 'abandoned');
        }
        godo_room_changed($m, $roomId, true);
        return ['left' => true];
    });
}

/** Fra le persone rimaste, chi e' entrato per primo (l'ordine d'arrivo nella stanza: id della riga). */
function godo_next_host(array $humans): array
{
    usort($humans, static fn($a, $b) => (int)$a['id'] <=> (int)$b['id']);
    return $humans[0];
}

/** L'host passa il ruolo a un'altra persona della stanza (seduta o a guardare). */
function godo_room_give_host(mysqli $m, int $userId, int $roomId, int $toUid): array
{
    return godo_tx($m, static function () use ($m, $userId, $roomId, $toUid): array {
        $room = godo_room_row($m, $roomId, true);
        if (!$room || (string)$room['status'] === 'closed') {
            throw godo_user_error('Stanza non trovata.', 'Room not found.', 404, 'NO_ROOM');
        }
        godo_host_guard($room, $userId, false);
        $to = godo_member_of(godo_room_members($m, $roomId, true), $toUid);
        if ($toUid === $userId || !$to || $to['user_id'] === null) {
            throw godo_user_error('Scegli una persona che e\' nella stanza.', 'Pick someone who is in the room.', 404, 'NOT_MEMBER');
        }
        godo_exec($m, 'UPDATE godo_rooms SET host_id = ? WHERE id = ?', 'ii', [$toUid, $roomId]);
        // Il nuovo host non deve essere «pronto» (non serve a lui), e il vecchio torna un giocatore come gli altri.
        godo_exec($m, 'UPDATE godo_room_players SET ready = 0 WHERE room_id = ? AND user_id = ?', 'ii', [$roomId, $userId]);
        godo_room_changed($m, $roomId, true);
        return ['ok' => true, 'host' => $toUid];
    });
}

/** L'host chiude la stanza prima di cominciare: escono tutti (invece di uscire lui e lasciarla aperta). */
function godo_room_shut(mysqli $m, int $userId, int $roomId): array
{
    return godo_tx($m, static function () use ($m, $userId, $roomId): array {
        $room = godo_room_row($m, $roomId, true);
        if (!$room || (string)$room['status'] === 'closed') {
            return ['closed' => true];
        }
        godo_host_guard($room, $userId);
        godo_room_close($m, $room);
        return ['closed' => true];
    });
}

function godo_room_close(mysqli $m, array $room): void
{
    $roomId = (int)$room['id'];
    if (!empty($room['match_id'])) {
        godo_exec($m, "UPDATE godo_matches SET status = 'cancelled', end_reason = 'closed', finished_at = NOW() WHERE id = ? AND status = 'active'", 'i', [(int)$room['match_id']]);
    }
    godo_exec($m, 'DELETE FROM godo_room_players WHERE room_id = ?', 'i', [$roomId]);
    godo_exec($m, "UPDATE godo_rooms SET status = 'closed', closed_at = NOW(), version = version + 1 WHERE id = ?", 'i', [$roomId]);
    godo_after_commit(static function () use ($roomId): void {
        godo_stamp($roomId, ['st' => 'closed', 'oc' => 0]);
        godo_stamp_list();
    });
}

/** Una mano che non puo' continuare: annullata, la stanza torna in attesa. */
function godo_room_abort(mysqli $m, array $room, string $reason): void
{
    if (!empty($room['match_id'])) {
        godo_exec($m, "UPDATE godo_matches SET status = 'cancelled', end_reason = ?, finished_at = NOW() WHERE id = ? AND status = 'active'", 'si', [$reason, (int)$room['match_id']]);
    }
    godo_exec($m, "UPDATE godo_rooms SET status = 'lobby', series_json = NULL, round_no = 0 WHERE id = ?", 'i', [(int)$room['id']]);
    godo_exec($m, 'UPDATE godo_room_players SET ready = 0, rematch = 0 WHERE room_id = ?', 'i', [(int)$room['id']]);
}

// ─────────────────────────────────────────────────────────────────────────
// Stanze: l'host
// ─────────────────────────────────────────────────────────────────────────

function godo_host_guard(array $room, int $userId, bool $lobby = true): void
{
    if ((int)$room['host_id'] !== $userId) {
        throw godo_user_error('Solo chi ha aperto la stanza può farlo.', 'Only the host can do that.', 403, 'NOT_HOST');
    }
    if ($lobby && (string)$room['status'] !== 'lobby') {
        throw godo_user_error('Non mentre si gioca.', 'Not while a game is on.', 409, 'PLAYING');
    }
}

/** Cambiare regole, visibilita', posti. */
function godo_room_settings(mysqli $m, int $userId, int $roomId, array $in): array
{
    return godo_tx($m, static function () use ($m, $userId, $roomId, $in): array {
        $room = godo_room_row($m, $roomId, true);
        if (!$room) {
            throw godo_user_error('Stanza non trovata.', 'Room not found.', 404, 'NO_ROOM');
        }
        godo_host_guard($room, $userId);
        $visibility = in_array($in['visibility'] ?? '', ['public', 'friends', 'private'], true) ? (string)$in['visibility'] : (string)$room['visibility'];
        $members = godo_room_members($m, $roomId, true);
        $seated = count(godo_seats_taken($members));
        $max = isset($in['max']) ? max(2, min(8, (int)$in['max'])) : (int)$room['max_players'];
        if ($max < $seated) {
            throw godo_user_error('Ci sono già più giocatori seduti.', 'More players are already seated.', 409, 'MAX');
        }
        // I posti oltre il nuovo massimo devono essere liberi (si stringono in avanti).
        $taken = godo_seats_taken($members);
        $free = [];
        for ($s = 0; $s < $max; $s++) {
            if (!isset($taken[$s])) {
                $free[] = $s;
            }
        }
        foreach ($taken as $s => $mb) {
            if ($s >= $max) {
                godo_exec($m, 'UPDATE godo_room_players SET seat = ? WHERE id = ?', 'ii', [array_shift($free), (int)$mb['id']]);
            }
        }
        $rules = array_key_exists('rules', $in) || array_key_exists('preset', $in) ? godo_rules_for_input($in, $visibility === 'private') : godo_room_rules($room);
        godo_exec($m, 'UPDATE godo_rooms SET visibility = ?, max_players = ?, rules_json = ? WHERE id = ?', 'sisi', [$visibility, $max, json_encode($rules), $roomId]);
        // Cambiate le regole, chi era pronto deve riconfermare.
        godo_exec($m, 'UPDATE godo_room_players SET ready = 0 WHERE room_id = ? AND user_id IS NOT NULL AND user_id <> ?', 'ii', [$roomId, $userId]);
        godo_room_changed($m, $roomId, true);
        return ['ok' => true];
    });
}

function godo_room_bot_add(mysqli $m, int $userId, int $roomId, string $level): array
{
    $level = in_array($level, GODO_BOT_LEVELS, true) ? $level : 'tattico';
    return godo_tx($m, static function () use ($m, $userId, $roomId, $level): array {
        $room = godo_room_row($m, $roomId, true);
        if (!$room) {
            throw godo_user_error('Stanza non trovata.', 'Room not found.', 404, 'NO_ROOM');
        }
        godo_host_guard($room, $userId);
        $members = godo_room_members($m, $roomId, true);
        $seat = godo_seat_free($members, (int)$room['max_players']);
        if ($seat === null) {
            throw godo_user_error('Non ci sono posti liberi.', 'No free seats.', 409, 'FULL');
        }
        $used = array_map(static fn($mb) => (string)$mb['bot_name'], $members);
        $names = array_values(array_diff(GODO_BOT_NAMES, $used));
        $name = $names ? $names[random_int(0, count($names) - 1)] : 'Bot ' . ($seat + 1);
        godo_exec($m, 'INSERT INTO godo_room_players (room_id, user_id, seat, bot_level, bot_name, ready) VALUES (?, NULL, ?, ?, ?, 1)', 'iiss', [$roomId, $seat, $level, $name]);
        godo_room_changed($m, $roomId, true);
        return ['seat' => $seat];
    });
}

/**
 * Togliere un bot o allontanare una persona da un posto (torna spettatore). $seat: il posto della stanza, oppure
 * $uid: la persona (al tavolo il browser conosce le persone, non i posti della stanza). Anche a mano in corso,
 * per chi e' AFK o disturba: da li' al suo posto gioca l'autopilota (mano persa) e lei guarda da spettatrice. I bot
 * a mano in corso restano fino alla fine della mano.
 */
function godo_room_kick(mysqli $m, int $userId, int $roomId, int $seat, int $uid = 0): array
{
    return godo_tx($m, static function () use ($m, $userId, $roomId, $seat, $uid): array {
        $room = godo_room_row($m, $roomId, true);
        if (!$room) {
            throw godo_user_error('Stanza non trovata.', 'Room not found.', 404, 'NO_ROOM');
        }
        godo_host_guard($room, $userId, false);
        $playing = (string)$room['status'] === 'playing';
        $members = godo_room_members($m, $roomId, true);
        $mb = null;
        if ($uid > 0) {
            foreach ($members as $x) {
                if ((int)$x['user_id'] === $uid && $x['seat'] !== null) {
                    $mb = $x;
                }
            }
        } else {
            $mb = godo_seats_taken($members)[$seat] ?? null;
        }
        if (!$mb || (int)$mb['user_id'] === $userId) {
            throw godo_user_error('Quel posto è libero.', 'That seat is empty.', 404, 'SEAT');
        }
        if ($mb['user_id'] === null) {
            if ($playing) {
                throw godo_user_error('Il bot si toglie a fine mano.', 'The bot can be removed when the hand ends.', 409, 'PLAYING');
            }
            godo_exec($m, 'DELETE FROM godo_room_players WHERE id = ?', 'i', [(int)$mb['id']]);
        } else {
            if ($playing && !empty($room['match_id'])) {
                $match = godo_match_row($m, (int)$room['match_id'], true);
                if ($match && (string)$match['status'] === 'active') {
                    $st = godo_match_state($match);
                    $eseat = godo_engine_seat($st, (int)$mb['user_id']);
                    if ($eseat !== null) {
                        $events = godo_kick($st, $eseat, time());
                        if ($events) {
                            godo_match_save($m, $match, $st, $events);
                        }
                    }
                }
            }
            godo_exec($m, 'UPDATE godo_room_players SET seat = NULL, ready = 0 WHERE id = ?', 'i', [(int)$mb['id']]);
            // Come quando l'ultima persona se ne va: senza piu' persone sedute la mano non continua da sola.
            if ($playing && !godo_humans(godo_room_members($m, $roomId, true), true)) {
                godo_room_abort($m, godo_room_row($m, $roomId, true) ?: $room, 'abandoned');
            }
        }
        godo_room_changed($m, $roomId, true);
        return ['ok' => true];
    });
}

/** Alzarsi (diventare spettatore) o sedersi su un posto libero preciso. */
function godo_room_seat(mysqli $m, int $userId, int $roomId, ?int $seat): array
{
    return godo_tx($m, static function () use ($m, $userId, $roomId, $seat): array {
        $room = godo_room_row($m, $roomId, true);
        if (!$room || (string)$room['status'] !== 'lobby') {
            throw godo_user_error('Non mentre si gioca.', 'Not while a game is on.', 409, 'PLAYING');
        }
        $members = godo_room_members($m, $roomId, true);
        $mine = godo_member_of($members, $userId);
        if (!$mine) {
            throw godo_user_error('Non sei nella stanza.', 'You are not in the room.', 403, 'NOT_MEMBER');
        }
        if ($seat !== null) {
            $taken = godo_seats_taken($members);
            if ($seat < 0 || $seat >= (int)$room['max_players'] || isset($taken[$seat])) {
                throw godo_user_error('Quel posto è occupato.', 'That seat is taken.', 409, 'SEAT');
            }
        }
        godo_exec($m, 'UPDATE godo_room_players SET seat = ?, ready = 0 WHERE id = ?', 'ii', [$seat, (int)$mine['id']]);
        godo_room_changed($m, $roomId, true);
        return ['ok' => true];
    });
}

function godo_room_ready(mysqli $m, int $userId, int $roomId, bool $ready): array
{
    return godo_tx($m, static function () use ($m, $userId, $roomId, $ready): array {
        $n = godo_exec($m, 'UPDATE godo_room_players SET ready = ? WHERE room_id = ? AND user_id = ? AND seat IS NOT NULL', 'iii', [$ready ? 1 : 0, $roomId, $userId]);
        if ($n > 0) {
            godo_room_changed($m, $roomId);
        }
        return ['ready' => $ready];
    });
}

/**
 * Avviare la mano. Lo fa l'host (servono almeno 2 posti occupati); la
 * rivincita parte da sola quando tutte le persone sedute l'hanno chiesta.
 */
function godo_room_start(mysqli $m, int $userId, int $roomId, bool $byHost = true): array
{
    return godo_tx($m, static function () use ($m, $userId, $roomId, $byHost): array {
        $room = godo_room_row($m, $roomId, true);
        if (!$room) {
            throw godo_user_error('Stanza non trovata.', 'Room not found.', 404, 'NO_ROOM');
        }
        if ($byHost) {
            godo_host_guard($room, $userId);
        } elseif ((string)$room['status'] !== 'lobby') {
            return ['match' => (int)$room['match_id']];
        }
        $members = godo_room_members($m, $roomId, true);
        $seats = godo_seats_taken($members);
        if (count($seats) < 2) {
            throw godo_user_error('Servono almeno 2 giocatori (aggiungi un bot).', 'You need at least 2 players (add a bot).', 409, 'FEW');
        }
        $matchId = godo_match_start($m, $room, $seats, 1, null);
        return ['match' => $matchId];
    });
}

/** Rivincita: chi la chiede la segna; quando l'hanno chiesta tutte le persone sedute, parte. */
function godo_room_rematch(mysqli $m, int $userId, int $roomId): array
{
    $start = godo_tx($m, static function () use ($m, $userId, $roomId): bool {
        $room = godo_room_row($m, $roomId, true);
        if (!$room || (string)$room['status'] !== 'lobby') {
            return false;
        }
        godo_exec($m, 'UPDATE godo_room_players SET rematch = 1, ready = 1 WHERE room_id = ? AND user_id = ? AND seat IS NOT NULL', 'ii', [$roomId, $userId]);
        $humans = godo_humans(godo_room_members($m, $roomId, true));
        $all = $humans && count(array_filter($humans, static fn($mb) => (int)$mb['rematch'] === 1)) === count($humans);
        godo_room_changed($m, $roomId);
        return $all && count(godo_seats_taken(godo_room_members($m, $roomId))) >= 2;
    });
    if ($start) {
        return godo_room_start($m, $userId, $roomId, false) + ['started' => true];
    }
    return ['started' => false];
}

/** Quick Play: la stanza pubblica in attesa con piu' gente e un posto libero, o una nuova. */
function godo_quick(mysqli $m, int $userId, string $mode = ''): array
{
    $mode = in_array($mode, GODO_MODES, true) ? $mode : '';
    $rows = godo_rows($m, "SELECT r.id, r.rules_json, r.max_players,
            (SELECT COUNT(*) FROM godo_room_players p WHERE p.room_id = r.id AND p.seat IS NOT NULL) AS seated,
            (SELECT COUNT(*) FROM godo_room_players p WHERE p.room_id = r.id AND p.seat IS NOT NULL AND p.user_id IS NOT NULL) AS humans
        FROM godo_rooms r WHERE r.status = 'lobby' AND r.visibility = 'public' AND r.updated_at >= NOW() - INTERVAL 20 MINUTE
        ORDER BY humans DESC, r.id DESC LIMIT 30");
    foreach ($rows as $r) {
        $rules = godo_rules_clean(json_decode((string)$r['rules_json'], true), false);
        if ((int)$r['seated'] < (int)$r['max_players'] && (int)$r['humans'] > 0 && ($mode === '' || $rules['mode'] === $mode)) {
            try {
                return godo_room_join($m, $userId, (int)$r['id']) + ['joined' => true];
            } catch (GodoUserError $e) {
                continue;
            }
        }
    }
    return godo_room_create($m, $userId, ['visibility' => 'public', 'max' => 6, 'quick' => 1,
        'preset' => $mode === 'ruthless' ? 'spietata' : 'pura']) + ['joined' => false];
}

/** Invitare un amico: un messaggio in Posta con il link della stanza. */
function godo_room_invite(mysqli $m, int $userId, int $roomId, int $friendId): array
{
    require_once __DIR__ . '/../social_core.php';
    $room = godo_room_row($m, $roomId);
    if (!$room || (string)$room['status'] === 'closed' || !godo_member_of(godo_room_members($m, $roomId), $userId)) {
        throw godo_user_error('Stanza non trovata.', 'Room not found.', 404, 'NO_ROOM');
    }
    if (!function_exists('sc_are_friends') || !sc_are_friends($m, $userId, $friendId)) {
        throw godo_user_error('Puoi invitare solo i tuoi amici.', 'You can only invite your friends.', 403, 'NOT_FRIEND');
    }
    $name = godo_username($m, $userId);
    $code = godo_code_display((string)$room['code']);
    $ok = false;
    try {
        require_once __DIR__ . '/../community/community.php';
        if (function_exists('cm_notify')) {
            $ok = cm_notify($m, $friendId,
                $name . ' ti invita a GODO!', $name . ' invites you to GODO!',
                'Entra nella stanza ' . $code . ': https://cripsum.com/it/godo/stanza/' . $room['code'],
                'Join room ' . $code . ': https://cripsum.com/en/godo/room/' . $room['code'], 'system', 1);
        }
    } catch (Throwable $e) {
        error_log('[godo] invito: ' . $e->getMessage());
    }
    rt_push_user($friendId, ['t' => 'godo_inv', 'r' => $roomId, 'f' => $userId]);
    return ['sent' => $ok];
}

/** Gli amici da invitare: chi e' online da poco prima, con lo stato. */
function godo_friends(mysqli $m, int $userId): array
{
    if (!rt_has_table($m, 'friendships')) {
        return [];
    }
    $last = rt_has_col($m, 'utenti', 'ultimo_accesso') ? 'u.ultimo_accesso' : 'NULL';
    $rows = godo_rows($m, "SELECT u.id, u.username, $last AS seen FROM friendships f
        JOIN utenti u ON u.id = IF(f.user_one_id = ?, f.user_two_id, f.user_one_id)
        WHERE f.user_one_id = ? OR f.user_two_id = ? ORDER BY seen DESC LIMIT 60", 'iii', [$userId, $userId, $userId]);
    $now = time();
    return array_map(static fn($r) => ['id' => (int)$r['id'], 'name' => (string)$r['username'], 'avatar' => godo_avatar((int)$r['id'], 64),
        'online' => $r['seen'] !== null && $now - strtotime((string)$r['seen']) < 300], $rows);
}

/**
 * Le stanze da mostrare: pubbliche in attesa (o in gioco, per guardare) e
 * quelle «solo amici» dei propri amici. Filtri: mode, space (con posto libero).
 */
function godo_room_list(mysqli $m, int $userId, array $filters = []): array
{
    $friendIds = [];
    if (rt_has_table($m, 'friendships')) {
        foreach (godo_rows($m, 'SELECT IF(user_one_id = ?, user_two_id, user_one_id) AS f FROM friendships WHERE user_one_id = ? OR user_two_id = ?', 'iii', [$userId, $userId, $userId]) as $r) {
            $friendIds[] = (int)$r['f'];
        }
    }
    $friendSql = $friendIds ? ' OR (r.visibility = \'friends\' AND r.host_id IN (' . implode(',', $friendIds) . '))' : '';
    $rows = godo_rows($m, "SELECT r.id, r.code, r.host_id, r.visibility, r.status, r.max_players, r.rules_json, r.quick, u.username AS host_name,
            (SELECT COUNT(*) FROM godo_room_players p WHERE p.room_id = r.id AND p.seat IS NOT NULL) AS seated,
            (SELECT COUNT(*) FROM godo_room_players p WHERE p.room_id = r.id AND p.seat IS NOT NULL AND p.user_id IS NOT NULL) AS humans,
            (SELECT COUNT(*) FROM godo_room_players p WHERE p.room_id = r.id AND p.seat IS NULL) AS watching
        FROM godo_rooms r LEFT JOIN utenti u ON u.id = r.host_id
        WHERE r.status <> 'closed' AND r.updated_at >= NOW() - INTERVAL 40 MINUTE AND (r.visibility = 'public'$friendSql)
        ORDER BY r.status = 'lobby' DESC, humans DESC, r.id DESC LIMIT 60");
    $lang = rt_lang();
    $out = [];
    foreach ($rows as $r) {
        $rules = godo_rules_clean(json_decode((string)$r['rules_json'], true), false);
        if (!empty($filters['mode']) && $rules['mode'] !== $filters['mode']) {
            continue;
        }
        $space = (string)$r['status'] === 'lobby' && (int)$r['seated'] < (int)$r['max_players'];
        if (!empty($filters['space']) && !$space) {
            continue;
        }
        if ((int)$r['humans'] === 0) {
            continue;
        }
        $out[] = [
            'id' => (int)$r['id'],
            'host' => ['id' => (int)$r['host_id'], 'name' => (string)$r['host_name'], 'avatar' => godo_avatar((int)$r['host_id'], 64)],
            'visibility' => (string)$r['visibility'],
            'status' => (string)$r['status'],
            'max' => (int)$r['max_players'],
            'seated' => (int)$r['seated'],
            'humans' => (int)$r['humans'],
            'watching' => (int)$r['watching'],
            'mode' => $rules['mode'],
            'preset' => godo_rules_preset($rules),
            'summary' => godo_rules_summary($rules, $lang),
            'chaos' => count(godo_rules_chaos_on($rules)),
            'space' => $space,
        ];
    }
    return $out;
}

/** Le statistiche di una persona (lobby, profilo). */
function godo_stats_of(mysqli $m, int $userId): array
{
    $row = godo_row($m, 'SELECT games, wins, games_classic, wins_classic, games_ruthless, wins_ruthless, catches, max_chain, best_streak, cur_streak
        FROM godo_player_stats WHERE user_id = ?', 'i', [$userId]) ?? [];
    return array_map('intval', $row + ['games' => 0, 'wins' => 0, 'games_classic' => 0, 'wins_classic' => 0, 'games_ruthless' => 0, 'wins_ruthless' => 0,
        'catches' => 0, 'max_chain' => 0, 'best_streak' => 0, 'cur_streak' => 0]);
}

// ─────────────────────────────────────────────────────────────────────────
// Mani
// ─────────────────────────────────────────────────────────────────────────

function godo_match_row(mysqli $m, int $matchId, bool $lock = false): ?array
{
    return godo_row($m, 'SELECT * FROM godo_matches WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), 'i', [$matchId]);
}

function godo_match_state(array $row): array
{
    $st = json_decode((string)$row['state_json'], true);
    if (!is_array($st)) {
        throw new RuntimeException('stato della mano illeggibile: ' . $row['id']);
    }
    return $st;
}

/** Il posto nel motore di una persona (null se non gioca in questa mano). */
function godo_engine_seat(array $st, int $userId): ?int
{
    foreach ($st['seats'] as $i => $seat) {
        // Chi l'host ha tolto dal tavolo a mano in corso guarda da spettatore: niente carte, niente mosse.
        if ((int)$seat['uid'] === $userId && $userId > 0 && empty($seat['bot']) && empty($seat['kicked'])) {
            return (int)$i;
        }
    }
    return null;
}

/**
 * Una mano nuova in una stanza (dentro una transazione con la stanza bloccata).
 * $seats: [posto della stanza => riga del giocatore]. $series: lo stato della serie.
 */
function godo_match_start(mysqli $m, array $room, array $seats, int $round, ?array $series): int
{
    $rules = godo_room_rules($room);
    $players = [];
    $humans = 0;
    $bots = 0;
    $names = [];
    $ids = array_values(array_filter(array_map(static fn($mb) => (int)$mb['user_id'], $seats)));
    if ($ids) {
        foreach (godo_rows($m, 'SELECT id, username FROM utenti WHERE id IN (' . implode(',', $ids) . ')') as $u) {
            $names[(int)$u['id']] = (string)$u['username'];
        }
    }
    foreach ($seats as $mb) {
        if ($mb['user_id'] === null) {
            $players[] = ['uid' => 0, 'name' => (string)$mb['bot_name'], 'bot' => (string)$mb['bot_level']];
            $bots++;
        } else {
            $players[] = ['uid' => (int)$mb['user_id'], 'name' => $names[(int)$mb['user_id']] ?? 'Utente', 'bot' => null];
            $humans++;
        }
    }
    $now = time();
    // Il mazziere gira di mano in mano.
    $dealer = ($round - 1) % count($players);
    [$st, $events] = godo_new_round($players, $rules, $now, $dealer, $round);
    $practice = $humans < 2 ? 1 : 0;
    $matchId = godo_insert($m, 'INSERT INTO godo_matches (room_id, round_no, mode, rules_json, version, state_json, deadline, humans, bots, practice)
        VALUES (?, ?, ?, ?, 0, ?, ?, ?, ?, ?)', 'iisssiiii',
        [(int)$room['id'], $round, $rules['mode'], json_encode($rules), json_encode($st), (int)$st['deadline'], $humans, $bots, $practice]);
    $row = godo_match_row($m, $matchId, true);
    godo_match_save($m, $row, $st, $events, false);
    if ($series === null) {
        $series = ['round' => $round, 'wins' => [], 'points' => [], 'started' => $now];
    }
    $series['round'] = $round;
    unset($series['next_at']);
    godo_exec($m, "UPDATE godo_rooms SET status = 'playing', match_id = ?, round_no = ?, series_json = ? WHERE id = ?", 'iisi',
        [$matchId, $round, json_encode($series), (int)$room['id']]);
    godo_exec($m, 'UPDATE godo_room_players SET ready = 0, rematch = 0 WHERE room_id = ?', 'i', [(int)$room['id']]);
    godo_room_changed($m, (int)$room['id'], true, ['m' => $matchId]);
    return $matchId;
}

/**
 * Salva lo stato e gli eventi della mano. $bump: la versione sale (sempre,
 * tranne l'inserimento della mano nuova che parte da 0).
 */
function godo_match_save(mysqli $m, array &$row, array $st, array $events, bool $bump = true): void
{
    $matchId = (int)$row['id'];
    $version = (int)$row['version'] + ($bump ? 1 : 0);
    $seq = (int)$row['event_seq'];
    $now = time();
    foreach ($events as $event) {
        $seq++;
        $event['at'] = $now;
        $event['seq'] = $seq;
        godo_exec($m, 'INSERT INTO godo_match_events (match_id, seq, v, payload) VALUES (?, ?, ?, ?)', 'iiis',
            [$matchId, $seq, $version, json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    }
    $status = $st['phase'] === 'over' ? 'finished' : 'active';
    godo_exec($m, 'UPDATE godo_matches SET version = ?, event_seq = ?, state_json = ?, deadline = ?, moves = ?, status = ? WHERE id = ?', 'iisiisi',
        [$version, $seq, json_encode($st, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int)$st['deadline'], (int)$st['moves'], $status, $matchId]);
    $row['version'] = $version;
    $row['event_seq'] = $seq;
    $row['state_json'] = json_encode($st);
    $row['status'] = $status;
    $roomId = (int)$row['room_id'];
    $deadline = (int)$st['deadline'];
    godo_after_commit(static function () use ($roomId, $seq, $deadline, $matchId): void {
        godo_stamp($roomId, ['ev' => $seq, 'dl' => $deadline, 'm' => $matchId]);
    });
    if ($status === 'finished' && $bump) {
        require_once __DIR__ . '/finish.php';
        godo_match_finish($m, $row, $st);
    }
}

/** Le mosse che devono avere la versione giusta (le altre sono veloci per natura). */
const GODO_VERSIONED = ['play', 'draw', 'pass', 'challenge'];

/**
 * Una mossa di una persona. $version: la versione della mano che il browser
 * aveva quando ha deciso (le mosse di turno su uno stato vecchio si rifiutano).
 */
function godo_match_act(mysqli $m, int $userId, int $roomId, int $version, array $action): array
{
    $room = godo_room_row($m, $roomId);
    if (!$room || empty($room['match_id'])) {
        throw godo_user_error('Nessuna mano in corso.', 'No hand in progress.', 404, 'NO_MATCH');
    }
    $matchId = (int)$room['match_id'];
    return godo_tx($m, static function () use ($m, $userId, $matchId, $version, $action, $roomId): array {
        godo_room_row($m, $roomId, true); // prima la stanza, poi la mano: lo stesso ordine di godo_room_leave
        $row = godo_match_row($m, $matchId, true);
        if (!$row || (string)$row['status'] !== 'active') {
            throw godo_user_error('La mano è finita.', 'The hand is over.', 409, 'OVER');
        }
        $st = godo_match_state($row);
        $seat = godo_engine_seat($st, $userId);
        if ($seat === null) {
            throw godo_user_error('Stai guardando: non puoi giocare questa mano.', 'You are watching: you can\'t play this hand.', 403, 'NOT_PLAYER');
        }
        if (($st['seats'][$seat]['auto'] ?? '') === 'left') {
            throw godo_user_error('Hai lasciato questa mano.', 'You left this hand.', 403, 'LEFT');
        }
        if (in_array($action['a'] ?? '', GODO_VERSIONED, true) && $version >= 0 && $version !== (int)$row['version']) {
            throw godo_user_error('Il tavolo è cambiato: guarda di nuovo.', 'The table changed: take another look.', 409, 'STALE', ['v' => (int)$row['version']]);
        }
        try {
            $events = godo_act($st, $seat, $action, time());
        } catch (GodoMoveError $e) {
            throw new GodoUserError(rt_t($e->it, $e->en), 409, $e->key, ['v' => (int)$row['version']]);
        }
        if (!$events) {
            return ['v' => (int)$row['version']];
        }
        godo_match_save($m, $row, $st, $events);
        return ['v' => (int)$row['version']];
    });
}

/**
 * La stanza va avanti da sola: timeout e bot (scadenza passata), assenze
 * (autopilota), la mano dopo di una serie, chi in lobby non si vede piu'.
 * Vero se ha cambiato qualcosa.
 */
function godo_room_tick(mysqli $m, array $room): bool
{
    $now = time();
    $roomId = (int)$room['id'];
    $presence = godo_presence($roomId);
    $changed = false;

    if ((string)$room['status'] === 'playing' && !empty($room['match_id'])) {
        $match = godo_match_row($m, (int)$room['match_id']);
        if ($match && (string)$match['status'] === 'active') {
            $st = godo_match_state($match);
            $due = (int)$match['deadline'] > 0 && $now >= (int)$match['deadline'];
            $awayChange = godo_presence_changes($st, $presence, $now, strtotime((string)$match['started_at']) ?: $now);
            if ($due || $awayChange) {
                $changed = godo_tx($m, static function () use ($m, $match, $now, $presence, $roomId): bool {
                    godo_room_row($m, $roomId, true);
                    $row = godo_match_row($m, (int)$match['id'], true);
                    if (!$row || (string)$row['status'] !== 'active') {
                        return false;
                    }
                    $st = godo_match_state($row);
                    $events = [];
                    foreach (godo_presence_changes($st, $presence, $now, strtotime((string)$row['started_at']) ?: $now) as $seat => $away) {
                        $events = array_merge($events, godo_set_away($st, $seat, $away, $now));
                    }
                    $events = array_merge($events, godo_tick($st, $now));
                    if (!$events) {
                        return false;
                    }
                    godo_match_save($m, $row, $st, $events);
                    return true;
                }) || $changed;
            }
        } elseif ($match && (string)$match['status'] === 'finished') {
            // Serie: la mano dopo parte da sola.
            $series = json_decode((string)$room['series_json'], true) ?: [];
            if (!empty($series['next_at']) && $now >= (int)$series['next_at']) {
                $changed = godo_tx($m, static function () use ($m, $roomId): bool {
                    $room = godo_room_row($m, $roomId, true);
                    $series = json_decode((string)$room['series_json'], true) ?: [];
                    if ((string)$room['status'] !== 'playing' || empty($series['next_at']) || time() < (int)$series['next_at']) {
                        return false;
                    }
                    $seats = godo_seats_taken(godo_room_members($m, $roomId, true));
                    if (count($seats) < 2 || !godo_humans($seats)) {
                        godo_room_abort($m, $room, 'abandoned');
                        godo_room_changed($m, $roomId, true);
                        return true;
                    }
                    godo_match_start($m, $room, $seats, (int)$room['round_no'] + 1, $series);
                    return true;
                }) || $changed;
            }
        }
    } elseif ((string)$room['status'] === 'lobby') {
        // In attesa: chi non si vede da troppo lascia il posto (non l'host, che chiude la stanza).
        $members = godo_room_members($m, $roomId);
        foreach (godo_humans($members, false) as $mb) {
            $uid = (int)$mb['user_id'];
            $seen = max($presence[$uid] ?? 0, strtotime((string)$mb['joined_at']) ?: 0);
            if ($now - $seen > GODO_GRACE * 2) {
                godo_room_leave($m, $uid, $roomId);
                $changed = true;
            }
        }
    }
    return $changed;
}

/** Chi va messo in assenza (true) o tolto (false): [posto => bool]. */
function godo_presence_changes(array $st, array $presence, int $now, int $startedAt): array
{
    $out = [];
    foreach ($st['seats'] as $i => $seat) {
        if (!empty($seat['bot']) || !empty($seat['out']) || (int)$seat['uid'] <= 0) {
            continue;
        }
        $seen = max($presence[(int)$seat['uid']] ?? 0, $startedAt);
        $away = $now - $seen > GODO_GRACE;
        $auto = (string)($seat['auto'] ?? '');
        if ($away && $auto === '') {
            $out[$i] = true;
        } elseif (!$away && $auto === 'away') {
            $out[$i] = false;
        }
    }
    return $out;
}

// ─────────────────────────────────────────────────────────────────────────
// Quello che arriva al browser
// ─────────────────────────────────────────────────────────────────────────

/** Le persone e i bot della stanza, con foto, look e presenza. */
function godo_members_view(mysqli $m, array $room, array $members): array
{
    require_once __DIR__ . '/../cosmetics/public.php';
    $ids = array_values(array_filter(array_map(static fn($mb) => (int)$mb['user_id'], $members)));
    $names = [];
    if ($ids) {
        foreach (godo_rows($m, 'SELECT id, username FROM utenti WHERE id IN (' . implode(',', $ids) . ')') as $u) {
            $names[(int)$u['id']] = (string)$u['username'];
        }
    }
    $cosm = cosm_public_renders($m, $ids, godo_cosm_keys());
    $wins = [];
    if ($ids && rt_has_table($m, 'godo_player_stats')) {
        foreach (godo_rows($m, 'SELECT user_id, wins FROM godo_player_stats WHERE user_id IN (' . implode(',', $ids) . ')') as $w) {
            $wins[(int)$w['user_id']] = (int)$w['wins'];
        }
    }
    $presence = godo_presence((int)$room['id']);
    $now = time();
    $out = [];
    foreach ($members as $mb) {
        $uid = (int)$mb['user_id'];
        $entry = [
            'seat' => $mb['seat'] === null ? null : (int)$mb['seat'],
            'uid' => $uid,
            'bot' => $mb['bot_level'] ? (string)$mb['bot_level'] : null,
            'name' => $uid > 0 ? ($names[$uid] ?? 'Utente') : (string)$mb['bot_name'],
            'avatar' => $uid > 0 ? godo_avatar($uid, 128) : null,
            'ready' => (int)$mb['ready'],
            'rematch' => (int)$mb['rematch'],
            'host' => $uid > 0 && $uid === (int)$room['host_id'],
            'wins' => $uid > 0 ? ($wins[$uid] ?? 0) : null,
            'online' => $uid <= 0 || ($now - ($presence[$uid] ?? 0)) <= GODO_GRACE || ($now - (strtotime((string)$mb['joined_at']) ?: 0)) < 20,
        ];
        if ($uid > 0 && isset($cosm[$uid])) {
            $entry['cosm'] = $cosm[$uid];
        }
        $out[] = $entry;
    }
    return $out;
}

/** Le parti del look che servono al tavolo (cornice, nome, titolo, badge, tema scheda, chat, sleeve). */
function godo_cosm_keys(): array
{
    $keys = ['f', 'n', 'ti', 'm', 'b', 'k', 'c']; // m: l'emblema del Set accanto al titolo (Risonanza)
    if (defined('COSM_KEYS_SLEEVE')) {
        $keys = array_merge($keys, COSM_KEYS_SLEEVE);
    }
    return $keys;
}

/** La stanza vista da chi chiede: dati della stanza sempre leggeri, persone solo se cambiate. */
function godo_room_view(mysqli $m, array $room, int $userId, int $knownRv): array
{
    $rules = godo_room_rules($room);
    $members = godo_room_members($m, (int)$room['id']);
    $mine = godo_member_of($members, $userId);
    $series = json_decode((string)$room['series_json'], true) ?: null;
    $out = [
        'id' => (int)$room['id'],
        'rv' => (int)$room['version'],
        'status' => (string)$room['status'],
        'visibility' => (string)$room['visibility'],
        'host' => (int)$room['host_id'],
        'max' => (int)$room['max_players'],
        'rules' => $rules,
        'preset' => godo_rules_preset($rules),
        'summary' => godo_rules_summary($rules, rt_lang()),
        'match' => $room['match_id'] !== null ? (int)$room['match_id'] : null,
        'round' => (int)$room['round_no'],
        'series' => $series,
        'me' => ['seat' => $mine && $mine['seat'] !== null ? (int)$mine['seat'] : null, 'member' => $mine !== null, 'host' => (int)$room['host_id'] === $userId],
    ];
    // Il codice lo vede chi e' dentro (per condividerlo), o chiunque se la stanza e' pubblica.
    if ($mine || (string)$room['visibility'] === 'public') {
        $out['code'] = godo_code_display((string)$room['code']);
    }
    if ($knownRv !== (int)$room['version']) {
        $out['members'] = godo_members_view($m, $room, $members);
    }
    return $out;
}

/**
 * Lo stato per il tavolo: stanza, mano (vista personale + eventi dopo
 * `since`), chat e reazioni dopo `c` e `r`.
 */
function godo_state_payload(mysqli $m, int $userId, int $roomId, int $since, int $knownRv = -1, int $chatSince = -1, int $reactSince = -1): array
{
    $room = godo_room_row($m, $roomId);
    if (!$room) {
        throw godo_user_error('Stanza non trovata.', 'Room not found.', 404, 'NO_ROOM');
    }
    if ((string)$room['status'] !== 'closed' && godo_room_tick($m, $room)) {
        $room = godo_room_row($m, $roomId);
    }
    $members = null;
    $isMember = (bool)godo_row($m, 'SELECT 1 FROM godo_room_players WHERE room_id = ? AND user_id = ?', 'ii', [$roomId, $userId]);
    if (!$isMember && (string)$room['status'] !== 'closed' && !godo_can_enter($m, $room, $userId, false)) {
        throw godo_user_error('Non puoi guardare questa stanza.', 'You can\'t watch this room.', 403, 'PRIVATE');
    }
    $out = ['now' => time(), 'room' => godo_room_view($m, $room, $userId, $knownRv)];
    if ((string)$room['status'] === 'closed') {
        return $out;
    }
    if (!empty($room['match_id'])) {
        $out['match'] = godo_match_payload($m, (int)$room['match_id'], $userId, $since);
    }
    if (rt_has_table($m, 'godo_room_messages') && $chatSince !== -2) {
        $out['chat'] = godo_messages_since($m, $roomId, $chatSince, false);
        $out['reactions'] = godo_messages_since($m, $roomId, $reactSince, true);
    }
    return $out;
}

function godo_match_payload(mysqli $m, int $matchId, int $userId, int $since): array
{
    $row = godo_match_row($m, $matchId);
    if (!$row) {
        return [];
    }
    $st = godo_match_state($row);
    $seat = godo_engine_seat($st, $userId);
    $now = time();
    $seq = (int)$row['event_seq'];
    $out = ['id' => $matchId, 'v' => (int)$row['version'], 'seq' => $seq, 'status' => (string)$row['status'],
        'practice' => (int)$row['practice'], 'round' => (int)$row['round_no'], 'view' => godo_view($st, $seat, $now),
        'players' => array_map(static fn($s) => ['uid' => (int)$s['uid'], 'name' => (string)$s['name'], 'bot' => $s['bot'] ? (string)$s['bot'] : null], $st['seats'])];
    if ($since < 0 || $since > $seq || $seq - $since > GODO_EVENTS_MAX) {
        $out['full'] = true;
        $out['events'] = [];
    } else {
        $out['events'] = [];
        foreach (godo_rows($m, 'SELECT payload FROM godo_match_events WHERE match_id = ? AND seq > ? ORDER BY seq LIMIT ' . GODO_EVENTS_MAX, 'ii', [$matchId, $since]) as $r) {
            $event = json_decode((string)$r['payload'], true);
            if (is_array($event) && ($view = godo_event_view($event, $seat, $now)) !== null) {
                $out['events'][] = $view;
            }
        }
    }
    if ((string)$row['status'] === 'finished') {
        require_once __DIR__ . '/finish.php';
        $out['result'] = godo_match_result($m, $row, $st, $userId);
    }
    return $out;
}

// ─────────────────────────────────────────────────────────────────────────
// Chat del tavolo e reazioni
// ─────────────────────────────────────────────────────────────────────────

function godo_messages_since(mysqli $m, int $roomId, int $since, bool $reactions): array
{
    $kind = $reactions ? "m.kind = 'reaction'" : "m.kind <> 'reaction'";
    $rows = $since < 0
        ? array_reverse(godo_rows($m, "SELECT m.id, m.user_id, m.kind, m.body, m.created_at, u.username FROM godo_room_messages m LEFT JOIN utenti u ON u.id = m.user_id
            WHERE m.room_id = ? AND $kind ORDER BY m.id DESC LIMIT " . ($reactions ? 1 : 40), 'i', [$roomId]))
        : godo_rows($m, "SELECT m.id, m.user_id, m.kind, m.body, m.created_at, u.username FROM godo_room_messages m LEFT JOIN utenti u ON u.id = m.user_id
            WHERE m.room_id = ? AND m.id > ? AND $kind ORDER BY m.id LIMIT 60", 'ii', [$roomId, $since]);
    // Le frasi rapide viaggiano col loro testo: chi ha la pagina aperta da prima non conosce quelle aggiunte dopo.
    $phrase = static function (array $r) use ($m): array {
        $body = (string)$r['body'];
        $key = (string)$r['kind'] === 'quick' ? $body : ((string)$r['kind'] === 'reaction' && str_starts_with($body, 'q:') ? substr($body, 2) : '');
        $text = $key !== '' ? godo_phrase_text($m, $key) : null;
        return $text !== null ? ['txt' => $text] : [];
    };
    if ($reactions && $since < 0) {
        // Al primo caricamento solo l'id dell'ultima, niente nuvolette vecchie.
        return array_map(static fn($r) => ['id' => (int)$r['id'], 'old' => 1], $rows);
    }
    $cosm = [];
    if (!$reactions && $rows) {
        require_once __DIR__ . '/../cosmetics/public.php';
        $cosm = cosm_public_renders($m, array_map(static fn($r) => (int)$r['user_id'], $rows), ['n', 'c', 'b']);
    }
    return array_map(static function ($r) use ($cosm, $phrase) {
        $out = ['id' => (int)$r['id'], 'uid' => (int)$r['user_id'], 'name' => (string)($r['username'] ?? ''), 'kind' => (string)$r['kind'],
            'body' => (string)$r['body'], 'at' => strtotime((string)$r['created_at'])] + $phrase($r);
        if (isset($cosm[(int)$r['user_id']])) {
            $out['cosm'] = $cosm[(int)$r['user_id']];
        }
        return $out;
    }, $rows);
}

/**
 * Le frasi della chat rapida. Stanno nella tabella godo_phrases (Pannello › GODO! › «Frasi della chat rapida», o un INSERT):
 * si salva la chiave p<id> e chi legge vede il testo nella sua lingua. Queste sono quelle di partenza: valgono finche'
 * la migrazione 2026_12_18_godo_frasi.sql non c'e', e per i messaggi mandati prima.
 */
const GODO_QUICK = [
    'gg' => ['GG!', 'GG!'],
    'nice' => ['Bella mossa!', 'Nice move!'],
    'oops' => ['Ops…', 'Oops…'],
    'hurry' => ['Dai, muoviti!', 'Come on, hurry!'],
    'revenge' => ['Me la lego al dito', 'I\'ll remember this'],
    'nooo' => ['Nooo!', 'Nooo!'],
    'wow' => ['Wow!', 'Wow!'],
    'sorry' => ['Scusa!', 'Sorry!'],
];
/** Quante frasi ci stanno e quanto puo' essere lunga una (le controlla il pannello). */
const GODO_PHRASES_MAX = 40;
const GODO_PHRASE_LEN = 60;

/** Le frasi che si possono mandare, in ordine: [chiave => [italiano, inglese]]. */
function godo_phrases(mysqli $m, bool $fresh = false): array
{
    static $list = null;
    if ($list !== null && !$fresh) {
        return $list;
    }
    if (!rt_has_table($m, 'godo_phrases')) {
        return $list = GODO_QUICK;
    }
    $list = [];
    foreach (godo_rows($m, 'SELECT id, text_it, text_en FROM godo_phrases ORDER BY sort_order, id LIMIT ' . GODO_PHRASES_MAX) as $r) {
        $it = trim((string)$r['text_it']);
        $en = trim((string)$r['text_en']);
        if ($it !== '' || $en !== '') {
            $list['p' . (int)$r['id']] = [$it !== '' ? $it : $en, $en !== '' ? $en : $it]; // una lingua sola: vale per tutt'e due
        }
    }
    return $list;
}

/** Le frasi per il pannello della pagina: [{k, t}] nella lingua data. */
function godo_phrases_view(mysqli $m, string $lang): array
{
    $i = $lang === 'en' ? 1 : 0;
    $out = [];
    foreach (godo_phrases($m) as $key => $pair) {
        $out[] = ['k' => (string)$key, 't' => $pair[$i]];
    }
    return $out;
}

/** Il testo di una frase mandata, nella lingua di chi chiama (null se non c'e' piu'). */
function godo_phrase_text(mysqli $m, string $key): ?string
{
    $pair = godo_phrases($m)[$key] ?? GODO_QUICK[$key] ?? null;
    return $pair ? rt_t($pair[0], $pair[1]) : null;
}

/**
 * Un messaggio di chat o una reazione. kind: text (220 caratteri), emoji
 * (una sola, o :codice: di una emoji del sito), sticker (codice di chat_stickers), quick (frase rapida),
 * reaction (emoji, sticker o frase nella nuvoletta: body = tipo:valore;
 * tipo o = un oggetto del tavolo toccato, che vedono e sentono tutti:
 * o:bell, o:cat, o:glass<posto>, con *N se toccato N volte di fila).
 */
/** Quanti messaggi di chat, reazioni e tocchi agli oggetti una persona puo' mandare in 10 secondi. */
const GODO_CHAT_BURST = 5;
const GODO_REACT_BURST = 8;
const GODO_POKE_BURST = 12;

function godo_message_send(mysqli $m, int $userId, int $roomId, string $kind, string $body): array
{
    if (!in_array($kind, ['text', 'emoji', 'sticker', 'quick', 'reaction'], true)) {
        throw godo_user_error('Messaggio non valido.', 'Invalid message.', 400, 'BAD_KIND');
    }
    if (!godo_row($m, 'SELECT 1 FROM godo_room_players WHERE room_id = ? AND user_id = ?', 'ii', [$roomId, $userId])) {
        throw godo_user_error('Entra nella stanza per scrivere.', 'Join the room to write.', 403, 'NOT_MEMBER');
    }
    $body = trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[\p{C}]+/u', ' ', $body)));
    $clean = godo_message_clean($m, $kind, $body);
    if ($clean === null) {
        throw godo_user_error('Messaggio non valido.', 'Invalid message.', 400, 'BAD_BODY');
    }
    // Anti-spam a finestra: in 10 secondi al massimo GODO_CHAT_BURST messaggi di chat e GODO_REACT_BURST reazioni,
    // contati a parte (una reazione non blocca la chat e viceversa). Prima era «uno al secondo» su created_at, che
    // ha i secondi interi: due messaggi a 1,1 secondi di distanza potevano finire nello stesso secondo ed essere
    // respinti, e una reazione subito dopo un messaggio spariva.
    // I tocchi agli oggetti (campanello, Poppy, bicchieri) hanno un conto loro: suonare il campanello non toglie reazioni.
    $isReaction = $kind === 'reaction';
    $isPoke = $isReaction && str_starts_with($clean, 'o:');
    $which = $isPoke ? "kind = 'reaction' AND body LIKE 'o:%'" : ($isReaction ? "kind = 'reaction' AND body NOT LIKE 'o:%'" : "kind <> 'reaction'");
    $recent = (int)(godo_row($m, 'SELECT COUNT(*) AS n FROM godo_room_messages WHERE user_id = ? AND room_id = ? AND created_at >= NOW() - INTERVAL 10 SECOND AND '
        . $which, 'ii', [$userId, $roomId])['n'] ?? 0);
    if ($recent >= ($isPoke ? GODO_POKE_BURST : ($isReaction ? GODO_REACT_BURST : GODO_CHAT_BURST))) {
        throw godo_user_error('Piano: aspetta qualche secondo.', 'Slow down: wait a few seconds.', 429, 'RATE');
    }
    $id = godo_insert($m, 'INSERT INTO godo_room_messages (room_id, user_id, kind, body) VALUES (?, ?, ?, ?)', 'iiss', [$roomId, $userId, $kind, $clean]);
    godo_stamp($roomId, $kind === 'reaction' ? ['r' => $id] : ['ch' => $id]);
    return ['id' => $id];
}

function godo_message_clean(mysqli $m, string $kind, string $body): ?string
{
    if ($kind === 'reaction') {
        [$type, $value] = array_pad(explode(':', $body, 2), 2, '');
        if ($type === 'o') {
            return preg_match('/^(?:bell|cat|glass[0-7])(?:\*[1-5])?$/', $value) ? 'o:' . $value : null;
        }
        $inner = godo_message_clean($m, $type === 'q' ? 'quick' : ($type === 's' ? 'sticker' : 'emoji'), $value);
        return $inner !== null && in_array($type, ['e', 's', 'q'], true) ? $type . ':' . $inner : null;
    }
    if ($kind === 'quick') {
        return preg_match('/^[a-z0-9]{1,16}$/', $body) && godo_phrase_text($m, $body) !== null ? $body : null;
    }
    if ($kind === 'sticker') {
        if (!preg_match('/^[a-z0-9_-]{1,64}$/i', $body) || !rt_has_table($m, 'chat_stickers')) {
            return null;
        }
        return godo_row($m, 'SELECT 1 FROM chat_stickers WHERE code = ? LIMIT 1', 's', [$body]) ? $body : null;
    }
    if ($kind === 'emoji') {
        // Una emoji del sito (tabella game_emojis, quella delle chat): viaggia come :codice:.
        if (preg_match('/^:([A-Za-z0-9_-]{1,40}):$/', $body, $hit)) {
            $row = rt_has_table($m, 'game_emojis') ? godo_row($m, 'SELECT code FROM game_emojis WHERE code = ? LIMIT 1', 's', [$hit[1]]) : null;
            return $row ? ':' . $row['code'] . ':' : null;
        }
        // Un emoji (con modificatori e unioni), niente testo.
        return $body !== '' && mb_strlen($body) <= 12 && !preg_match('/[\p{L}\p{N}<>]/u', $body) ? $body : null;
    }
    if ($body === '' || mb_strlen($body) > 220) {
        return null;
    }
    return $body;
}

// ─────────────────────────────────────────────────────────────────────────
// Pulizia (una volta ogni due minuti, dopo una risposta)
// ─────────────────────────────────────────────────────────────────────────

function godo_maintenance(mysqli $m): void
{
    $settings = godo_settings($m);
    if (time() - (int)($settings['cleanup_at'] ?? 0) < 120) {
        return;
    }
    godo_setting_set($m, 'cleanup_at', (string)time());
    // Stanze in attesa ferme da mezz'ora, mani ferme da 20 minuti (nessuno ha piu' chiesto lo stato).
    foreach (godo_rows($m, "SELECT * FROM godo_rooms WHERE status <> 'closed' AND updated_at < NOW() - INTERVAL " . (int)(GODO_LOBBY_IDLE / 60) . ' MINUTE LIMIT 50') as $room) {
        godo_tx($m, static function () use ($m, $room): void {
            godo_room_close($m, $room);
        });
    }
    foreach (godo_rows($m, "SELECT r.* FROM godo_rooms r JOIN godo_matches g ON g.id = r.match_id
        WHERE r.status = 'playing' AND g.status = 'active' AND g.deadline > 0 AND g.deadline < UNIX_TIMESTAMP() - 1200 LIMIT 50") as $room) {
        godo_tx($m, static function () use ($m, $room): void {
            godo_room_abort($m, $room, 'stale');
            godo_room_changed($m, (int)$room['id'], true);
        });
    }
}
