<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../includes/admin/admin_shop_helpers.php';
require_once __DIR__ . '/../../includes/gacha/public.php';

/**
 * Eventi live delle lootbox dal pannello («admin abuse»).
 *
 *   GET  ?action=list                 in corso, programmati, storico, preset, banner
 *   GET  ?action=get&id=3             un evento (per «Rilancia»)
 *   GET  ?action=users&q=lol          ricerca utenti per la Benedizione
 *   POST {action: preview, ...}       probabilita' prima/dopo su un banner, senza salvare
 *   POST {action: create, ...}        lancia (subito o a un'ora)
 *   POST {action: stop, id}           «Ferma subito» (in corso)
 *   POST {action: cancel, id}         annulla un programmato
 *   POST {action: start_now, id}      un programmato parte adesso, con la sua durata
 *
 * Ogni scrittura finisce in admin_logs. Le probabilita' dell'anteprima
 * vengono dalle stesse funzioni della pull (gacha_banner_rates con i buff).
 */

$action = admin_shop_action();
$adminId = (int)$adminUser['id'];

if (!gacha_events_ready($mysqli)) {
    admin_ok([
        'ready' => false,
        'message' => 'Le tabelle degli eventi non esistono e il database non mi lascia crearle: esegui migrations/2026_12_04_gacha_eventi_live.sql in phpMyAdmin.',
    ]);
}

/* ── Lettura e validazione ────────────────────────────────────────────── */

function ge_admin_text(array $input, string $key, string $label, int $max, bool $required = false): ?string
{
    $value = trim((string)($input[$key] ?? ''));
    $value = preg_replace('/\s+/u', ' ', $value) ?? '';
    if ($value === '') {
        if ($required) {
            admin_fail($label . ': campo obbligatorio.');
        }
        return null;
    }
    if (mb_strlen($value, 'UTF-8') > $max) {
        admin_fail("$label: al massimo $max caratteri.");
    }
    return $value;
}

/** Immagine dell'evento: nome dentro img/ (come i banner), percorso del sito o https. */
function ge_admin_image(array $input): ?string
{
    $value = trim((string)($input['image'] ?? ''));
    if ($value === '') {
        return null;
    }
    if (mb_strlen($value) > 255) {
        admin_fail('Immagine: percorso troppo lungo.');
    }
    if (preg_match('~^https://~i', $value)) {
        if (!filter_var($value, FILTER_VALIDATE_URL)) {
            admin_fail('Immagine: indirizzo non valido.');
        }
        return $value;
    }
    if (str_contains($value, '..') || str_contains($value, "\0") || str_starts_with($value, '//') || preg_match('~^[a-z][a-z0-9+.-]*:~i', $value)) {
        admin_fail('Immagine: caricala qui o usa un percorso del sito.');
    }
    if (str_starts_with($value, '/img/')) {
        $value = substr($value, 5);
    }
    if (!preg_match('~^/?[a-zA-Z0-9_\-./ ()%]+$~', $value)) {
        admin_fail('Immagine: il percorso contiene caratteri non validi.');
    }
    return $value;
}

function ge_admin_datetime(string $raw, string $label): int
{
    $time = strtotime(str_replace('T', ' ', trim($raw)));
    if ($time === false) {
        admin_fail($label . ': data non valida.');
    }
    return $time;
}

/** Chi e' l'utente di una Benedizione (id o username). */
function ge_admin_user(mysqli $mysqli, $value): array
{
    $value = trim((string)$value);
    if ($value === '') {
        admin_fail('Benedizione: scegli l\'utente.');
    }
    $byId = ctype_digit(ltrim($value, '#'));
    $stmt = $mysqli->prepare($byId ? 'SELECT id, username FROM utenti WHERE id = ? LIMIT 1' : 'SELECT id, username FROM utenti WHERE username = ? LIMIT 1');
    if ($byId) {
        $id = (int)ltrim($value, '#');
        $stmt->bind_param('i', $id);
    } else {
        $name = ltrim($value, '@');
        $stmt->bind_param('s', $name);
    }
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        admin_fail('Benedizione: utente non trovato.');
    }
    return ['id' => (int)$row['id'], 'username' => (string)$row['username']];
}

/**
 * Legge l'evento dal form: testi, tema, per chi, quando, buff. Non salva.
 * Restituisce le colonne da scrivere e qualche dato per il registro.
 */
function ge_admin_read(mysqli $mysqli, array $input): array
{
    $themes = gacha_event_themes();
    $theme = (string)($input['theme'] ?? '');
    if (!isset($themes[$theme])) {
        admin_fail('Tema non valido.');
    }

    $scope = (string)($input['scope'] ?? 'all');
    if (!in_array($scope, ['all', 'banner', 'user'], true)) {
        admin_fail('Per chi vale l\'evento: scelta non valida.');
    }
    $targetBanner = null;
    $bannerName = null;
    $bannerRaw = trim((string)($input['target_banner'] ?? ''));
    if ($scope === 'banner' || ($scope === 'user' && $bannerRaw !== '')) {
        $banner = $bannerRaw !== '' ? gacha_banner_get($mysqli, $bannerRaw) : null;
        if (!$banner) {
            admin_fail('Scegli il banner dell\'evento.');
        }
        $targetBanner = (string)$banner['key'];
        $bannerName = $banner['nome'];
    }
    $targetUser = null;
    if ($scope === 'user') {
        $targetUser = ge_admin_user($mysqli, $input['target_user'] ?? '');
    }

    // Quando: subito o a un'ora; quanto dura: minuti o una fine scelta.
    $now = time();
    $start = ($input['start_mode'] ?? 'now') === 'at' ? ge_admin_datetime((string)($input['starts_at'] ?? ''), 'Inizio') : $now;
    if ($start < $now - 60) {
        admin_fail('Inizio: la data è già passata. Per partire adesso scegli «Ora».');
    }
    if ($start > $now + 60 * 86400) {
        admin_fail('Inizio: al massimo fra 60 giorni.');
    }
    $start = max($start, $now);
    if (($input['end_mode'] ?? 'minutes') === 'at') {
        $end = ge_admin_datetime((string)($input['ends_at'] ?? ''), 'Fine');
    } else {
        $minutes = (int)($input['minutes'] ?? 0);
        $end = $start + $minutes * 60;
    }
    $duration = $end - $start;
    if ($duration < GACHA_EVENT_MIN_SECONDS) {
        admin_fail('Durata: almeno un minuto.');
    }
    if ($duration > GACHA_EVENT_MAX_SECONDS) {
        admin_fail('Durata: al massimo 14 giorni.');
    }

    $buffs = gacha_event_normalize_buffs($input['buffs'] ?? []);
    if (!gacha_event_has_buffs($buffs)) {
        admin_fail('L\'evento non cambia niente: accendi almeno un buff.');
    }
    $chars = gacha_characters($mysqli);
    foreach ($buffs['rateup']['personaggi'] as $entry) {
        if (!isset($chars[$entry['id']])) {
            admin_fail('Rate-up: personaggio #' . $entry['id'] . ' non trovato.');
        }
    }

    $preset = trim((string)($input['preset'] ?? ''));
    $preset = isset(gacha_event_presets()[$preset]) ? $preset : null;

    return [
        'db' => [
            'name' => ge_admin_text($input, 'name', 'Nome', 80, true),
            'name_en' => ge_admin_text($input, 'name_en', 'Nome (EN)', 80),
            'message' => ge_admin_text($input, 'message', 'Messaggio', 280),
            'message_en' => ge_admin_text($input, 'message_en', 'Messaggio (EN)', 280),
            'image' => ge_admin_image($input),
            'theme' => $theme,
            'scope' => $scope,
            'target_banner' => $targetBanner,
            'target_user_id' => $targetUser['id'] ?? null,
            'buffs' => json_encode($buffs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'preset' => $preset,
            'starts_at' => date('Y-m-d H:i:s', $start),
            'ends_at' => date('Y-m-d H:i:s', $end),
            'discord' => $scope !== 'user' && admin_shop_bool($input, 'discord') ? 1 : 0,
        ],
        'buffs' => $buffs,
        'banner_name' => $bannerName,
        'user' => $targetUser,
        'start' => $start,
        'end' => $end,
    ];
}

function ge_admin_event(mysqli $mysqli, int $id): array
{
    $stmt = $mysqli->prepare('SELECT * FROM gacha_live_events WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        admin_fail('Evento non trovato.', 404);
    }
    return gacha_event_row($row);
}

/** Un evento per il pannello. */
function ge_admin_public(mysqli $mysqli, array $e, array $users): array
{
    $theme = gacha_event_themes()[$e['theme']];
    $banner = $e['target_banner'] !== null ? gacha_banner_get($mysqli, $e['target_banner']) : null;
    return [
        'id' => $e['id'],
        'name' => $e['name'],
        'name_en' => $e['name_en'],
        'message' => $e['message'],
        'message_en' => $e['message_en'],
        'image' => $e['image'],
        'img' => $e['image'] ? gacha_media($e['image']) : null,
        'theme' => $e['theme'],
        'color' => $theme['color'],
        'ink' => $theme['ink'],
        'scope' => $e['scope'],
        'target_banner' => $e['target_banner'],
        'banner_name' => $banner['nome'] ?? $e['target_banner'],
        'target_user_id' => $e['target_user_id'],
        'target_username' => $e['target_user_id'] ? ($users[$e['target_user_id']] ?? ('#' . $e['target_user_id'])) : null,
        'buffs' => $e['buffs'],
        'pills' => gacha_event_pills($e['buffs'], 'it', gacha_characters($mysqli)),
        'preset' => $e['preset'],
        'starts_at' => date('c', $e['start_ts']),
        'ends_at' => date('c', $e['end_ts']),
        'duration' => max(0, $e['end_ts'] - $e['start_ts']),
        'status' => gacha_event_status($e),
        'discord' => $e['discord'],
        'announced' => $e['announced_at'] !== null,
        'created_by' => $e['created_by'] ? ($users[$e['created_by']] ?? ('#' . $e['created_by'])) : null,
        'stopped_by' => $e['stopped_by'] ? ($users[$e['stopped_by']] ?? ('#' . $e['stopped_by'])) : null,
        'stopped_at' => $e['stopped_at'] ? date('c', strtotime($e['stopped_at'])) : null,
        'stats' => [
            'pulls' => $e['pulls_count'],
            'rare' => $e['rare_drops_count'],
            'players' => $e['players_count'],
            'spent' => $e['godos_spent'],
            'saved' => $e['godos_saved'],
            'free' => $e['free_pulls_used'],
        ],
    ];
}

/** Nomi degli utenti citati dagli eventi (chi li ha lanciati, fermati, benedetti). */
function ge_admin_usernames(mysqli $mysqli, array $events): array
{
    $ids = [];
    foreach ($events as $e) {
        foreach (['created_by', 'stopped_by', 'target_user_id'] as $k) {
            if (!empty($e[$k])) {
                $ids[(int)$e[$k]] = true;
            }
        }
    }
    if (!$ids) {
        return [];
    }
    $list = implode(',', array_map('intval', array_keys($ids)));
    $out = [];
    $res = $mysqli->query("SELECT id, username FROM utenti WHERE id IN ($list)");
    while ($res && ($row = $res->fetch_assoc())) {
        $out[(int)$row['id']] = (string)$row['username'];
    }
    return $out;
}

/** Riassunto per il registro: niente JSON enormi in admin_logs. */
function ge_admin_log_details(array $e, array $extra = []): array
{
    return array_merge([
        'event_id' => $e['id'],
        'nome' => $e['name'],
        'scope' => $e['scope'],
        'banner' => $e['target_banner'],
        'utente_id' => $e['target_user_id'],
        'inizio' => $e['starts_at'],
        'fine' => $e['ends_at'],
        'buff' => gacha_event_pills_text(gacha_event_pills($e['buffs'], 'it')),
    ], $extra);
}

try {
    // Un programmato arrivato alla sua ora si annuncia anche da qui.
    gacha_events_tick($mysqli);

    if ($action === 'list') {
        $rows = [];
        $res = $mysqli->query('SELECT * FROM gacha_live_events ORDER BY starts_at DESC, id DESC LIMIT 120');
        while ($res && ($row = $res->fetch_assoc())) {
            $rows[] = gacha_event_row($row);
        }
        $users = ge_admin_usernames($mysqli, $rows);

        $live = [];
        $scheduled = [];
        $history = [];
        foreach ($rows as $e) {
            $status = gacha_event_status($e);
            $pub = ge_admin_public($mysqli, $e, $users);
            if ($status === 'in_corso') {
                $live[] = $pub;
            } elseif ($status === 'programmato') {
                $scheduled[] = $pub;
            } elseif (count($history) < 60) {
                $history[] = $pub;
            }
        }
        usort($live, static fn($a, $b) => strcmp($a['ends_at'], $b['ends_at']));
        usort($scheduled, static fn($a, $b) => strcmp($a['starts_at'], $b['starts_at']));

        $presets = [];
        foreach (gacha_event_presets() as $key => $p) {
            $buffs = gacha_event_normalize_buffs($p['buffs']);
            $presets[] = $p + [
                'key' => $key,
                'color' => gacha_event_themes()[$p['theme']]['color'],
                'ink' => gacha_event_themes()[$p['theme']]['ink'],
                'buffs' => $buffs,
                'summary' => gacha_event_pills_text(gacha_event_pills($buffs, 'it')),
            ];
        }

        $banners = [];
        foreach (gacha_banners($mysqli) as $b) {
            $status = gacha_banner_status($b);
            if (in_array($status, ['attivo', 'prossimamente', 'programmato'], true)) {
                $banners[] = ['key' => $b['key'], 'nome' => $b['nome'], 'stato' => $status, 'costo' => $b['costo']];
            }
        }

        admin_ok([
            'ready' => true,
            'now' => date('c'),
            'live' => $live,
            'scheduled' => $scheduled,
            'history' => $history,
            'presets' => $presets,
            'themes' => gacha_event_themes(),
            'banners' => $banners,
        ]);
    }

    if ($action === 'get') {
        $e = ge_admin_event($mysqli, (int)($_GET['id'] ?? 0));
        admin_ok(['event' => ge_admin_public($mysqli, $e, ge_admin_usernames($mysqli, [$e]))]);
    }

    if ($action === 'users') {
        $q = trim((string)($_GET['q'] ?? ''));
        if (mb_strlen($q) < 2) {
            admin_ok(['users' => []]);
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $stmt = $mysqli->prepare('SELECT id, username FROM utenti WHERE username LIKE ? ORDER BY username = ? DESC, username ASC LIMIT 8');
        $stmt->bind_param('ss', $like, $q);
        $stmt->execute();
        $res = $stmt->get_result();
        $out = [];
        while ($row = $res->fetch_assoc()) {
            $out[] = ['id' => (int)$row['id'], 'username' => (string)$row['username']];
        }
        $stmt->close();
        admin_ok(['users' => $out]);
    }

    admin_shop_require_post();
    $input = admin_input();

    if ($action === 'preview') {
        $banner = gacha_banner_get($mysqli, (string)($input['banner'] ?? 'standard')) ?? gacha_banner_get($mysqli, 'standard');
        $buffs = gacha_event_normalize_buffs($input['buffs'] ?? []);
        $buff = gacha_event_combine([['id' => 0, 'name' => 'anteprima', 'buffs' => $buffs]]);
        $before = gacha_banner_rates($mysqli, $banner);
        $after = gacha_banner_rates($mysqli, $banner, $buff);
        $rows = [];
        foreach (array_reverse(gacha_rarity_keys()) as $key) {
            $was = (float)($before['rarita'][$key] ?? 0);
            $now = (float)($after['rarita'][$key] ?? 0);
            if ($was <= 0 && $now <= 0) {
                continue;
            }
            $rows[] = ['rarita' => $key, 'prima' => round($was, 4), 'dopo' => round($now, 4), 'escluso' => in_array($key, $buffs['escludi'], true)];
        }
        $cost = gacha_event_unit_cost($banner['costo'], $buff);
        // Un Segreto o meglio: ogni quante pull, prima e dopo (senza pity).
        $top = static fn($r) => (float)($r['rarita']['segreto'] ?? 0) + (float)($r['rarita']['theone'] ?? 0);
        admin_ok(['preview' => [
            'banner' => ['key' => $banner['key'], 'nome' => $banner['nome']],
            'rarita' => $rows,
            'costo' => ['prima' => $banner['costo'], 'dopo' => $cost],
            'segreto_ogni' => [
                'prima' => $top($before) > 0 ? (int)round(100 / $top($before)) : null,
                'dopo' => $top($after) > 0 ? (int)round(100 / $top($after)) : null,
            ],
            'hard' => ['prima' => (int)$before['pity']['hard'], 'dopo' => (int)$after['pity']['hard_pull']],
            'pills' => gacha_event_pills($buffs, 'it', gacha_characters($mysqli)),
            'vuoto' => !gacha_event_has_buffs($buffs),
        ]]);
    }

    if ($action === 'create') {
        $read = ge_admin_read($mysqli, $input);
        $db = $read['db'];
        $db['created_by'] = $adminId;
        $db['active'] = 1;

        $cols = array_keys($db);
        $types = '';
        $params = [];
        foreach ($db as $value) {
            $types .= is_int($value) ? 'i' : 's';
            $params[] = $value;
        }
        $place = implode(', ', array_fill(0, count($cols), '?'));
        $stmt = admin_shop_exec($mysqli, 'INSERT INTO gacha_live_events (`' . implode('`, `', $cols) . "`) VALUES ($place)", $types, $params, 'Non sono riuscito a creare l\'evento.');
        $id = (int)$mysqli->insert_id;
        $stmt->close();

        $event = ge_admin_event($mysqli, $id);
        admin_log($mysqli, $adminId, 'gacha_event_create', $event['target_user_id'], ge_admin_log_details($event, ['preset' => $event['preset'], 'discord' => $event['discord']]));

        // Partito adesso: si annuncia subito (tempo reale, Posta o Discord;
        // l'embed parte dopo la risposta, da gacha_events_flush_discord).
        gacha_events_tick($mysqli);
        gacha_events_publish($mysqli);
        $started = $read['start'] <= time();

        admin_ok([
            'message' => $started ? 'Evento lanciato: è già live.' : 'Evento programmato per ' . date('d/m H:i', $read['start']) . '.',
            'id' => $id,
        ]);
    }

    if ($action === 'stop') {
        $event = ge_admin_event($mysqli, (int)($input['id'] ?? 0));
        if (gacha_event_status($event) !== 'in_corso') {
            admin_fail('Questo evento non è in corso.');
        }
        $now = date('Y-m-d H:i:s');
        admin_shop_exec($mysqli, 'UPDATE gacha_live_events SET active = 0, stopped_at = ?, stopped_by = ?, ends_at = LEAST(ends_at, ?) WHERE id = ? AND active = 1', 'sisi', [$now, $adminId, $now, $event['id']], 'Non sono riuscito a fermare l\'evento.')->close();
        admin_log($mysqli, $adminId, 'gacha_event_stop', $event['target_user_id'], ge_admin_log_details($event, ['fermato_alle' => $now, 'pull' => $event['pulls_count'], 'drop_rari' => $event['rare_drops_count']]));
        gacha_events_publish($mysqli);
        admin_ok(['message' => 'Evento fermato. Le lootbox aperte tolgono la striscia al prossimo giro di controllo.']);
    }

    if ($action === 'cancel') {
        $event = ge_admin_event($mysqli, (int)($input['id'] ?? 0));
        if (gacha_event_status($event) !== 'programmato') {
            admin_fail('Si annulla solo un evento che non è ancora partito.');
        }
        $now = date('Y-m-d H:i:s');
        admin_shop_exec($mysqli, 'UPDATE gacha_live_events SET active = 0, stopped_at = ?, stopped_by = ? WHERE id = ? AND active = 1', 'sii', [$now, $adminId, $event['id']], 'Non sono riuscito ad annullare l\'evento.')->close();
        admin_log($mysqli, $adminId, 'gacha_event_cancel', $event['target_user_id'], ge_admin_log_details($event));
        gacha_events_publish($mysqli);
        admin_ok(['message' => 'Evento annullato.']);
    }

    if ($action === 'start_now') {
        $event = ge_admin_event($mysqli, (int)($input['id'] ?? 0));
        if (gacha_event_status($event) !== 'programmato') {
            admin_fail('Questo evento non è programmato.');
        }
        $duration = max(GACHA_EVENT_MIN_SECONDS, $event['end_ts'] - $event['start_ts']);
        $start = date('Y-m-d H:i:s');
        $end = date('Y-m-d H:i:s', time() + $duration);
        admin_shop_exec($mysqli, 'UPDATE gacha_live_events SET starts_at = ?, ends_at = ? WHERE id = ? AND active = 1', 'ssi', [$start, $end, $event['id']], 'Non sono riuscito ad avviare l\'evento.')->close();
        admin_log($mysqli, $adminId, 'gacha_event_start_now', $event['target_user_id'], ge_admin_log_details($event, ['inizio' => $start, 'fine' => $end]));
        gacha_events_tick($mysqli);
        gacha_events_publish($mysqli);
        admin_ok(['message' => 'Evento avviato: è già live.']);
    }

    admin_fail('Azione non valida.');
} catch (Throwable $e) {
    error_log('[admin gacha_events] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    admin_fail('Errore negli eventi live.', 500);
}
