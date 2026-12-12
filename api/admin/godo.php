<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../includes/godo/store.php';

/**
 * GODO! nel pannello admin (gruppo «GODO!»).
 *
 * GET                          lo stato: beta o aperto, premi e regole anti-farm,
 *                              i numeri di oggi e della settimana, le stanze aperte.
 * POST {action: 'switch', on}  apre GODO! a tutti o lo rimette in beta (solo staff).
 * POST {action: 'save', ...}   salva premi e regole anti-farm (godo_settings).
 * POST {action: 'close', id}   chiude una stanza: la mano in corso si annulla,
 *                              senza premi ne' statistiche.
 * POST {action: 'music', room, url}  la musica di una stanza del tavolo (bar, club,
 *                              salotto): un file gia' caricato in /audio/godo/ (upload_media.php,
 *                              folder «godo»), oppure url vuoto per toglierla.
 *
 * POST {action: 'phrases', items}  le frasi della chat rapida, tutta la lista in ordine: [{id?, it, en}].
 *                              Chi non c'e' piu' nella lista si cancella (tabella godo_phrases).
 *
 * Il resto sta in godo_settings, letta da includes/godo/db.php: il gioco vede
 * le modifiche alla richiesta dopo, senza cache da svuotare.
 */

/** I campi dei premi: [minimo, massimo, etichetta per gli errori]. */
const GODO_ADMIN_FIELDS = [
    'reward_win' => [0, 1000, 'Il premio per la vittoria'],
    'reward_per_human' => [0, 200, 'Il bonus per ogni persona al tavolo'],
    'reward_play' => [0, 500, 'Il premio per aver giocato'],
    'daily_cap' => [0, 10000, 'Il tetto giornaliero'],
    'min_moves' => [0, 60, 'Le mosse minime della mano'],
];

/** Le stanze del tavolo 2.5D che possono avere una musica. */
const GODO_ADMIN_ROOMS = ['bar' => 'Bar', 'club' => 'Club', 'salotto' => 'Salotto'];

/** Il primo numero di una query di conteggio (colonna n). */
function godo_admin_count(mysqli $m, string $sql, string $types = '', array $params = []): int
{
    return (int)(godo_row($m, $sql, $types, $params)['n'] ?? 0);
}

/** Quello che il pannello mostra. */
function godo_admin_view(mysqli $m): array
{
    if (!godo_db_ready($m)) {
        return ['ready' => false];
    }
    $set = godo_settings($m, true);
    $settings = [];
    foreach (GODO_ADMIN_FIELDS as $key => [$min, $max]) {
        $settings[$key] = (int)$set[$key];
    }

    // Numeri: solo le mani con persone (l'allenamento coi bot a parte).
    $today = date('Y-m-d 00:00:00');
    $week = date('Y-m-d 00:00:00', strtotime('-6 days'));
    $numbers = [
        'today_matches' => godo_admin_count($m, "SELECT COUNT(*) AS n FROM godo_matches WHERE status = 'finished' AND practice = 0 AND finished_at >= ?", 's', [$today]),
        'today_practice' => godo_admin_count($m, "SELECT COUNT(*) AS n FROM godo_matches WHERE status = 'finished' AND practice = 1 AND finished_at >= ?", 's', [$today]),
        'week_players' => godo_admin_count($m, 'SELECT COUNT(DISTINCT p.user_id) AS n FROM godo_match_players p JOIN godo_matches g ON g.id = p.match_id
            WHERE p.user_id IS NOT NULL AND g.practice = 0 AND g.finished_at >= ?', 's', [$week]),
        'today_godos' => rt_has_table($m, 'godo_rewards') ? godo_admin_count($m, 'SELECT COALESCE(SUM(amount), 0) AS n FROM godo_rewards WHERE created_at >= ?', 's', [$today]) : 0,
        'week_godos' => rt_has_table($m, 'godo_rewards') ? godo_admin_count($m, 'SELECT COALESCE(SUM(amount), 0) AS n FROM godo_rewards WHERE created_at >= ?', 's', [$week]) : 0,
        'capped_today' => rt_has_table($m, 'godo_rewards') ? godo_admin_count($m, 'SELECT COUNT(*) AS n FROM (SELECT user_id FROM godo_rewards WHERE created_at >= ? GROUP BY user_id HAVING SUM(amount) >= ?) t',
            'si', [$today, max(1, (int)$set['daily_cap'])]) : 0,
    ];

    // Le stanze aperte, quelle in partita per prime.
    $rooms = [];
    foreach (godo_rows($m, "SELECT r.id, r.code, r.status, r.visibility, r.quick, r.max_players, r.match_id, r.created_at, r.updated_at, u.username AS host,
            (SELECT COUNT(*) FROM godo_room_players p WHERE p.room_id = r.id AND p.seat IS NOT NULL AND p.bot_level IS NULL) AS humans,
            (SELECT COUNT(*) FROM godo_room_players p WHERE p.room_id = r.id AND p.seat IS NOT NULL AND p.bot_level IS NOT NULL) AS bots,
            (SELECT COUNT(*) FROM godo_room_players p WHERE p.room_id = r.id AND p.seat IS NULL) AS watching
        FROM godo_rooms r LEFT JOIN utenti u ON u.id = r.host_id
        WHERE r.status <> 'closed' ORDER BY r.status = 'playing' DESC, r.updated_at DESC LIMIT 60") as $r) {
        $rooms[] = [
            'id' => (int)$r['id'],
            'code' => godo_code_display((string)$r['code']),
            'status' => (string)$r['status'],
            'visibility' => (string)$r['visibility'],
            'quick' => (int)$r['quick'] === 1,
            'host' => (string)($r['host'] ?? ''),
            'humans' => (int)$r['humans'],
            'bots' => (int)$r['bots'],
            'watching' => (int)$r['watching'],
            'max' => (int)$r['max_players'],
            'since' => strtotime((string)$r['created_at']) ?: 0,
            'updated' => strtotime((string)$r['updated_at']) ?: 0,
        ];
    }

    // Le frasi della chat rapida: null finche' la tabella non c'e' (il tavolo usa quelle di partenza).
    $phrases = null;
    if (rt_has_table($m, 'godo_phrases')) {
        $phrases = array_map(static fn($r) => ['id' => (int)$r['id'], 'it' => (string)$r['text_it'], 'en' => (string)$r['text_en']],
            godo_rows($m, 'SELECT id, text_it, text_en FROM godo_phrases ORDER BY sort_order, id'));
    }

    $music = [];
    foreach (GODO_ADMIN_ROOMS as $room => $label) {
        $url = (string)($set['music_' . $room] ?? '');
        $music[$room] = ['label' => $label, 'url' => $url, 'missing' => $url !== '' && !is_file(__DIR__ . '/../..' . $url)];
    }

    return [
        'ready' => true,
        'public' => $set['public'] === '1',
        'music' => $music,
        'phrases' => $phrases,
        'phrase_limits' => ['count' => GODO_PHRASES_MAX, 'length' => GODO_PHRASE_LEN],
        'settings' => $settings,
        'limits' => array_map(static fn(array $f): array => ['min' => $f[0], 'max' => $f[1]], GODO_ADMIN_FIELDS),
        'numbers' => $numbers,
        'rooms' => $rooms,
        'top' => godo_top_winners($m, 5),
    ];
}

$godoAdminId = (int)($adminUser['id'] ?? 0);

try {
    require_once __DIR__ . '/../../includes/godo/texts.php';

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        admin_ok(godo_admin_view($mysqli));
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        admin_fail('Metodo non valido.', 405);
    }
    if (!godo_db_ready($mysqli)) {
        admin_fail('Mancano le tabelle di GODO!: applica la migrazione 2026_12_16_godo_game.sql.', 409);
    }

    $input = admin_input();
    switch ((string)($input['action'] ?? '')) {
        case 'switch':
            $on = !empty($input['on']);
            godo_setting_set($mysqli, 'public', $on ? '1' : '0');
            admin_log($mysqli, $godoAdminId, 'godo_switch', null, ['aperto' => $on ? 'sì' : 'no']);
            // La lista delle stanze e le pagine aperte si accorgono subito del cambio.
            godo_stamp_list();
            admin_ok(godo_admin_view($mysqli) + ['message' => $on ? 'GODO! è aperto a tutti.' : 'GODO! è di nuovo solo per lo staff.']);
            break;

        case 'save':
            $changes = [];
            foreach (GODO_ADMIN_FIELDS as $key => [$min, $max, $label]) {
                if (!array_key_exists($key, $input)) {
                    continue;
                }
                $raw = $input[$key];
                if (!is_numeric($raw) || (int)$raw != $raw) {
                    admin_fail($label . ' deve essere un numero intero.', 422, ['field' => $key]);
                }
                $value = (int)$raw;
                if ($value < $min || $value > $max) {
                    admin_fail($label . " va da $min a $max.", 422, ['field' => $key]);
                }
                $changes[$key] = $value;
            }
            $before = godo_settings($mysqli, true);
            foreach ($changes as $key => $value) {
                if ((string)$value !== (string)$before[$key]) {
                    godo_setting_set($mysqli, $key, (string)$value);
                } else {
                    unset($changes[$key]);
                }
            }
            if ($changes) {
                admin_log($mysqli, $godoAdminId, 'godo_settings', null, $changes);
            }
            admin_ok(godo_admin_view($mysqli) + ['message' => $changes ? 'Premi di GODO! salvati.' : 'Nessuna modifica da salvare.']);
            break;

        case 'music':
            $room = (string)($input['room'] ?? '');
            if (!isset(GODO_ADMIN_ROOMS[$room])) {
                admin_fail('Stanza non valida.', 422);
            }
            $url = trim((string)($input['url'] ?? ''));
            if ($url !== '') {
                // Solo un file caricato dal pannello nella cartella della musica di GODO!.
                if (!preg_match('~^/audio/godo/[A-Za-z0-9_.-]{1,160}\.(?:mp3|ogg|m4a)$~', $url) || str_contains($url, '..')) {
                    admin_fail('Musica: carica un file mp3, ogg o m4a dal pannello.', 422);
                }
                if (!is_file(__DIR__ . '/../..' . $url)) {
                    admin_fail('Il file di musica non c\'è sul server: caricalo di nuovo.', 404);
                }
            }
            godo_setting_set($mysqli, 'music_' . $room, $url);
            admin_log($mysqli, $godoAdminId, 'godo_music', null, ['stanza' => $room, 'file' => $url !== '' ? $url : '(nessuna)']);
            $label = GODO_ADMIN_ROOMS[$room];
            admin_ok(godo_admin_view($mysqli) + ['message' => $url !== '' ? "Musica del $label salvata." : "Musica del $label tolta."]);
            break;

        case 'phrases':
            if (!rt_has_table($mysqli, 'godo_phrases')) {
                admin_fail('Manca la tabella delle frasi: applica la migrazione 2026_12_18_godo_frasi.sql.', 409);
            }
            $items = $input['items'] ?? null;
            if (!is_array($items)) {
                admin_fail('Lista delle frasi non valida.', 422);
            }
            if (count($items) > GODO_PHRASES_MAX) {
                admin_fail('Al massimo ' . GODO_PHRASES_MAX . ' frasi.', 422);
            }
            $clean = static fn($v): string => trim((string)preg_replace('/[\p{Cc}\s]+/u', ' ', is_string($v) ? $v : ''));
            $list = [];
            foreach (array_values($items) as $i => $item) {
                $it = $clean($item['it'] ?? '');
                $en = $clean($item['en'] ?? '');
                if ($it === '') {
                    admin_fail('Frase ' . ($i + 1) . ': manca il testo in italiano.', 422, ['row' => $i]);
                }
                if (mb_strlen($it) > GODO_PHRASE_LEN || mb_strlen($en) > GODO_PHRASE_LEN) {
                    admin_fail('Frase ' . ($i + 1) . ': al massimo ' . GODO_PHRASE_LEN . ' caratteri.', 422, ['row' => $i]);
                }
                $list[] = [max(0, (int)($item['id'] ?? 0)), $it, $en];
            }
            godo_tx($mysqli, static function () use ($mysqli, $list): void {
                $have = array_map(static fn($r) => (int)$r['id'], godo_rows($mysqli, 'SELECT id FROM godo_phrases FOR UPDATE'));
                $keep = [];
                foreach ($list as $i => [$id, $it, $en]) {
                    $order = ($i + 1) * 10;
                    if ($id > 0 && in_array($id, $have, true) && !in_array($id, $keep, true)) {
                        godo_exec($mysqli, 'UPDATE godo_phrases SET text_it = ?, text_en = ?, sort_order = ? WHERE id = ?', 'ssii', [$it, $en, $order, $id]);
                        $keep[] = $id;
                    } else {
                        $keep[] = godo_insert($mysqli, 'INSERT INTO godo_phrases (text_it, text_en, sort_order) VALUES (?, ?, ?)', 'ssi', [$it, $en, $order]);
                    }
                }
                foreach (array_diff($have, $keep) as $id) {
                    godo_exec($mysqli, 'DELETE FROM godo_phrases WHERE id = ?', 'i', [$id]);
                }
            });
            admin_log($mysqli, $godoAdminId, 'godo_phrases', null, ['frasi' => count($list)]);
            admin_ok(godo_admin_view($mysqli) + ['message' => 'Frasi della chat rapida salvate.']);
            break;

        case 'close':
            $roomId = (int)($input['id'] ?? 0);
            $closed = godo_tx($mysqli, static function () use ($mysqli, $roomId): ?array {
                $room = godo_room_row($mysqli, $roomId, true);
                if (!$room || (string)$room['status'] === 'closed') {
                    return null;
                }
                if (!empty($room['match_id'])) {
                    godo_match_row($mysqli, (int)$room['match_id'], true);
                }
                godo_room_close($mysqli, $room);
                return $room;
            });
            if ($closed === null) {
                admin_fail('La stanza non c\'è più o è già chiusa.', 404);
            }
            admin_log($mysqli, $godoAdminId, 'godo_room_close', (int)$closed['host_id'], ['stanza' => godo_code_display((string)$closed['code']), 'stato' => (string)$closed['status']]);
            admin_ok(godo_admin_view($mysqli) + ['message' => 'Stanza ' . godo_code_display((string)$closed['code']) . ' chiusa.']);
            break;

        default:
            admin_fail('Azione non valida.', 400);
    }
} catch (GodoUserError $e) {
    admin_fail($e->getMessage(), $e->status);
} catch (Throwable $e) {
    error_log('[admin/godo] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    admin_fail('Errore di GODO!: ' . $e->getMessage(), 500);
}
