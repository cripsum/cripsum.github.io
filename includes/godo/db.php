<?php

declare(strict_types=1);

/**
 * GODO! — il database, la parte comune: query che diventano eccezioni,
 * transazioni con la coda «dopo il commit», gli interruttori di
 * godo_settings, la migrazione applicata o no.
 *
 * Lo schema si legge dalla cache del tempo reale (includes/realtime.php):
 * nessuna query in piu' per sapere se una tabella c'e'.
 */

require_once __DIR__ . '/../realtime.php';

/** Errore da mostrare a chi gioca, con lo stato HTTP e un codice per il browser. */
final class GodoUserError extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 400, public readonly string $key = 'ERROR', public readonly array $extra = [])
    {
        parent::__construct($message);
    }
}

function godo_user_error(string $it, string $en, int $status = 400, string $key = 'ERROR', array $extra = []): GodoUserError
{
    return new GodoUserError(rt_t($it, $en), $status, $key, $extra);
}

// Il sito spegne le eccezioni di mysqli: qui ogni query che non riesce lo
// diventa, cosi' una transazione a meta' torna sempre indietro.
function godo_q(mysqli $m, string $sql, string $types = '', array $params = []): mysqli_stmt
{
    $st = $m->prepare($sql);
    if (!$st) {
        throw new RuntimeException('prepare: ' . $m->error . ' | ' . substr($sql, 0, 120));
    }
    if ($types !== '') {
        $st->bind_param($types, ...$params);
    }
    if (!$st->execute()) {
        $error = $st->error;
        $st->close();
        throw new RuntimeException('execute: ' . $error . ' | ' . substr($sql, 0, 120));
    }
    return $st;
}

function godo_rows(mysqli $m, string $sql, string $types = '', array $params = []): array
{
    $st = godo_q($m, $sql, $types, $params);
    $res = $st->get_result();
    $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    $st->close();
    return $rows;
}

function godo_row(mysqli $m, string $sql, string $types = '', array $params = []): ?array
{
    return godo_rows($m, $sql, $types, $params)[0] ?? null;
}

function godo_exec(mysqli $m, string $sql, string $types = '', array $params = []): int
{
    $st = godo_q($m, $sql, $types, $params);
    $n = $st->affected_rows;
    $st->close();
    return (int)$n;
}

function godo_insert(mysqli $m, string $sql, string $types = '', array $params = []): int
{
    $st = godo_q($m, $sql, $types, $params);
    $id = (int)$st->insert_id;
    $st->close();
    return $id;
}

/** Una transazione; quello che va fatto solo a commit riuscito si mette con godo_after_commit(). */
function godo_tx(mysqli $m, callable $fn): mixed
{
    $m->begin_transaction();
    try {
        $result = $fn();
        if (!$m->commit()) {
            throw new RuntimeException('commit: ' . $m->error);
        }
    } catch (Throwable $e) {
        $m->rollback();
        godo_after_commit(null, true);
        throw $e;
    }
    godo_after_commit(null);
    return $result;
}

function godo_after_commit(?callable $fn, bool $drop = false): void
{
    static $queue = [];
    if ($fn !== null) {
        $queue[] = $fn;
        return;
    }
    $run = $queue;
    $queue = [];
    if ($drop) {
        return;
    }
    foreach ($run as $job) {
        try {
            $job();
        } catch (Throwable $e) {
            error_log('[godo] dopo il commit: ' . $e->getMessage());
        }
    }
}

/** La migrazione 2026_12_16_godo_game.sql e' stata applicata. */
function godo_db_ready(mysqli $m): bool
{
    static $ready = null;
    if ($ready === null) {
        $ready = rt_has_table($m, 'godo_rooms') && rt_has_table($m, 'godo_room_players') && rt_has_table($m, 'godo_matches')
            && rt_has_table($m, 'godo_match_events') && rt_has_table($m, 'godo_settings') && rt_has_table($m, 'godo_player_stats');
    }
    return $ready;
}

const GODO_SETTINGS_DEFAULTS = [
    'public' => '0',
    'reward_win' => '60',
    'reward_play' => '15',
    'reward_per_human' => '10',
    'daily_cap' => '400',
    'min_moves' => '8',
    'cleanup_at' => '0',
    // La musica di ogni stanza del tavolo 2.5D: /audio/godo/<file> caricato dal pannello, vuoto = nessuna.
    'music_bar' => '',
    'music_club' => '',
    'music_salotto' => '',
];

/** Le musiche delle stanze che ci sono davvero: [stanza => url]. */
function godo_music_urls(mysqli $m): array
{
    $out = [];
    $set = godo_settings($m);
    foreach (['bar', 'club', 'salotto'] as $room) {
        $url = (string)($set['music_' . $room] ?? '');
        if ($url !== '' && preg_match('~^/audio/godo/[A-Za-z0-9_.-]{1,160}\.(?:mp3|ogg|m4a)$~', $url) && !str_contains($url, '..')
            && is_file(__DIR__ . '/../..' . $url)) {
            $out[$room] = $url;
        }
    }
    return $out;
}

function godo_settings(mysqli $m, bool $fresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$fresh) {
        return $cache;
    }
    $out = GODO_SETTINGS_DEFAULTS;
    if (rt_has_table($m, 'godo_settings')) {
        $res = $m->query('SELECT k, v FROM godo_settings');
        while ($res && ($row = $res->fetch_assoc())) {
            $out[(string)$row['k']] = (string)$row['v'];
        }
    }
    return $cache = $out;
}

function godo_setting_set(mysqli $m, string $key, string $value): void
{
    godo_exec($m, 'INSERT INTO godo_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', 'ss', [$key, $value]);
    godo_settings($m, true);
}

function godo_is_staff(): bool
{
    return in_array((string)($_SESSION['ruolo'] ?? ''), ['admin', 'owner'], true);
}

/** Finche' GODO! non e' aperto a tutti lo usa solo lo staff (beta). */
function godo_open_for(mysqli $m): bool
{
    return godo_settings($m)['public'] === '1' || godo_is_staff();
}

/** Il nome di un utente (o '' se non c'e'). */
function godo_username(mysqli $m, int $userId): string
{
    return (string)(godo_row($m, 'SELECT username FROM utenti WHERE id = ?', 'i', [$userId])['username'] ?? '');
}

/** La foto profilo come la serve il sito (get_pfp.php risponde sempre con un'immagine). */
function godo_avatar(int $userId, int $size = 96): string
{
    return '/includes/get_pfp.php?id=' . $userId . '&size=' . $size;
}

/** Il timbro del tempo reale di una stanza (g:<id>): la versione sale, i valori si fondono. */
function godo_stamp(int $roomId, array $values = []): void
{
    rt_update('g:' . $roomId, static function (array $data) use ($values): array {
        $data['v'] = (int)($data['v'] ?? 0) + 1;
        foreach ($values as $k => $v) {
            $data[$k] = $v;
        }
        return $data;
    });
}

/** Il timbro della lista delle stanze pubbliche (gl): cambia quando cambia la lista. */
function godo_stamp_list(): void
{
    rt_update('gl', static function (array $data): array {
        $data['v'] = (int)($data['v'] ?? 0) + 1;
        $data['at'] = time();
        return $data;
    });
}

/** Chi si e' visto di recente in una stanza (lo scrive api/godo/rt.php): [user_id => unix]. */
function godo_presence(int $roomId): array
{
    $stamp = rt_read('g:' . $roomId);
    $out = [];
    foreach ((array)($stamp['p'] ?? []) as $uid => $at) {
        $out[(int)$uid] = (int)$at;
    }
    return $out;
}
