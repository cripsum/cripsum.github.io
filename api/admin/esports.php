<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../includes/admin/admin_shop_helpers.php';
require_once __DIR__ . '/../../includes/esports/esports.php';

/**
 * Team OHPY 2.0 dal pannello admin (Esports › Team OHPY).
 *
 * GET  ?action=list          team, divisioni, player, match e liste form
 * GET  ?action=music_kits    catalogo dei music kit di CS2 (cache 7 giorni)
 * POST action =
 *   save_team
 *   save_division | set_division_state | reorder_divisions | delete_division
 *   save_player   | set_state          | reorder           | delete_player
 *   save_match    | delete_match
 *   import_cover
 */

const ESPORTS_KITS_URL = 'https://raw.githubusercontent.com/ByMykel/CSGO-API/main/public/api/en/music_kits.json';
const ESPORTS_KITS_CACHE = __DIR__ . '/../../scratch/esports/music_kits.json';
const ESPORTS_KITS_TTL = 7 * 86400;

$action = admin_shop_action();
$adminId = (int)$adminUser['id'];

if (!admin_table_exists($mysqli, 'esports_team') || !admin_table_exists($mysqli, 'esports_giocatori')) {
    if ($action === 'list') {
        admin_ok(['ready' => false, 'message' => 'Tabelle del team mancanti: applica migrations/2026_09_27_esports_ohpy.sql e 2026_12_14_ohpy_multigame.sql, poi ricarica.']);
    }
    admin_fail('Tabelle del team mancanti: applica le migrazioni esports.', 409);
}

/* ── Conversioni testo <-> JSON ─────────────────────────────────────── */

function esports_admin_optional_int(array $input, string $key, string $label, int $min, int $max): ?int
{
    $raw = trim(str_replace(['.', ',', ' ', "'"], '', (string)($input[$key] ?? '')));

    if ($raw === '') {
        return null;
    }

    if (!preg_match('/^\d{1,9}$/', $raw)) {
        admin_fail($label . ': serve un numero intero.');
    }

    $value = (int)$raw;
    if ($value < $min || $value > $max) {
        admin_fail($label . ': deve stare tra ' . number_format($min, 0, ',', '.') . ' e ' . number_format($max, 0, ',', '.') . '.');
    }

    return $value;
}

function esports_admin_socials(array $input, array $keys): ?string
{
    $networks = esports_social_networks();
    $links = [];

    foreach ($keys as $key) {
        $value = trim((string)($input['social_' . $key] ?? ''));
        if ($value === '') {
            continue;
        }

        if (!preg_match('~^[a-z][a-z0-9+.-]*://~i', $value)) {
            $value = 'https://' . ltrim($value, '/');
        }

        if (mb_strlen($value) > 255 || !preg_match('~^https://[^\s]+$~i', $value) || !filter_var($value, FILTER_VALIDATE_URL)) {
            admin_fail($networks[$key]['label'] . ': serve un link https completo.');
        }

        $links[$key] = $value;
    }

    return $links ? json_encode($links, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
}

function esports_admin_socials_fields(?string $json): array
{
    $fields = [];
    foreach (esports_json($json) as $key => $url) {
        if (is_string($key) && is_string($url)) {
            $fields['social_' . $key] = $url;
        }
    }

    return $fields;
}

function esports_admin_facts(?string $text, string $label): array
{
    $facts = [];

    foreach (preg_split('/\R/', (string)$text) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }

        if (preg_match('/^[-*•]\s*(.+)$/u', $line, $m)) {
            $facts[] = mb_substr(trim($m[1]), 0, 200);
            continue;
        }

        if (preg_match('/^([^:]{1,40}):(?!\/\/)\s*(.+)$/u', $line, $m) && trim($m[1]) !== '' && trim($m[2]) !== '') {
            $facts[] = [trim($m[1]), mb_substr(trim($m[2]), 0, 200)];
            continue;
        }

        $facts[] = mb_substr($line, 0, 200);
    }

    if (count($facts) > 20) {
        admin_fail($label . ': al massimo 20 righe.');
    }

    return $facts;
}

function esports_admin_facts_text(?string $json, string $lang): string
{
    $lines = [];
    foreach ((esports_json($json)[$lang] ?? []) as $item) {
        if (is_string($item)) {
            $lines[] = '- ' . $item;
        } elseif (is_array($item) && count($item) >= 2) {
            $item = array_values($item);
            $lines[] = $item[0] . ': ' . $item[1];
        }
    }

    return implode("\n", $lines);
}

function esports_admin_palmares(?string $text): ?string
{
    $entries = [];

    foreach (preg_split('/\R/', (string)$text) as $number => $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }

        $parts = array_map('trim', explode('|', $line));
        $row = 'Palmarès, riga ' . ($number + 1);

        $date = '';
        $first = $parts[0] ?? '';
        if (preg_match('/^(\d{4})(-\d{2}){0,2}$/', $first)) {
            $date = $first;
            array_shift($parts);
        } elseif (preg_match('~^(\d{1,2})/(\d{1,2})/(\d{4})$~', $first, $m)) {
            $date = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
            array_shift($parts);
        } elseif (preg_match('~^(\d{1,2})/(\d{4})$~', $first, $m)) {
            $date = sprintf('%04d-%02d', $m[2], $m[1]);
            array_shift($parts);
        }

        if ($date !== '' && strlen($date) === 10 && !checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)substr($date, 0, 4))) {
            admin_fail($row . ': la data ' . $date . ' non esiste.');
        }

        $tournament = $parts[0] ?? '';
        if ($tournament === '') {
            admin_fail($row . ': manca il nome del torneo. Scrivi «data | torneo | piazzamento | link».');
        }

        $placement = '';
        $link = '';
        foreach (array_slice($parts, 1) as $part) {
            if ($part === '') {
                continue;
            }
            if (preg_match('~^https?://~i', $part)) {
                if (!preg_match('~^https://~i', $part) || !filter_var($part, FILTER_VALIDATE_URL) || strlen($part) > 255) {
                    admin_fail($row . ': il link deve essere un indirizzo https completo.');
                }
                $link = $part;
            } elseif ($placement === '') {
                $placement = mb_substr($part, 0, 40);
            }
        }

        $entries[] = [
            'data' => $date,
            'torneo' => mb_substr($tournament, 0, 120),
            'piazzamento' => $placement,
            'link' => $link,
        ];
    }

    if (count($entries) > 40) {
        admin_fail('Palmarès: al massimo 40 risultati.');
    }

    return $entries ? json_encode($entries, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
}

function esports_admin_palmares_text(?string $json): string
{
    $lines = [];
    foreach (esports_json($json) as $item) {
        if (!is_array($item)) {
            continue;
        }
        $parts = array_filter([
            (string)($item['data'] ?? ''),
            (string)($item['torneo'] ?? ''),
            (string)($item['piazzamento'] ?? ''),
            (string)($item['link'] ?? ''),
        ], static fn(string $part): bool => $part !== '');
        $lines[] = implode(' | ', $parts);
    }

    return implode("\n", $lines);
}

function esports_admin_audio(array $input): ?string
{
    $value = trim((string)($input['musica_audio'] ?? ''));

    if ($value === '') {
        return null;
    }

    if (mb_strlen($value) > 255) {
        admin_fail('File audio: percorso troppo lungo.');
    }

    if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $value)) {
        if (!preg_match('~^https://~i', $value) || !filter_var($value, FILTER_VALIDATE_URL)) {
            admin_fail('File audio: un link deve essere https.');
        }
        return $value;
    }

    $path = '/' . ltrim(rawurldecode($value), '/');
    if (!str_starts_with($path, '/audio/') || str_contains($path, '..') || str_contains($path, "\0")) {
        admin_fail('File audio: caricalo dal pannello oppure usa un percorso /audio/... o un link https.');
    }

    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if (!in_array($ext, ESPORTS_AUDIO_EXTENSIONS, true)) {
        admin_fail('File audio: formato non supportato (' . implode(', ', ESPORTS_AUDIO_EXTENSIONS) . ').');
    }

    $root = realpath(__DIR__ . '/../../audio');
    $real = $root !== false ? realpath(__DIR__ . '/../..' . $path) : false;
    $rootNorm = $root !== false ? rtrim(str_replace('\\', '/', $root), '/') . '/' : '';
    if ($real === false || !is_file($real) || !str_starts_with(str_replace('\\', '/', $real), $rootNorm)) {
        admin_fail('File audio: ' . $path . ' non esiste sul sito.');
    }

    return $path;
}

function esports_admin_clips(array $input): ?string
{
    $clips = [];

    for ($i = 1; $i <= ESPORTS_MAX_CLIPS; $i++) {
        $label = 'Highlight ' . $i;
        $video = trim((string)($input["clip{$i}_video"] ?? ''));
        $hasOther = trim((string)($input["clip{$i}_copertina"] ?? '')) !== ''
            || trim((string)($input["clip{$i}_titolo"] ?? '')) !== '';

        if ($video === '') {
            if ($hasOther) {
                admin_fail($label . ': manca il video (o togli anche titolo e copertina).');
            }
            continue;
        }

        $path = '/' . ltrim(rawurldecode($video), '/');
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!str_starts_with($path, '/vid/') || str_contains($path, '..') || str_contains($path, "\0") || mb_strlen($path) > 255) {
            admin_fail($label . ': carica il video dal pannello.');
        }
        if (!in_array($ext, ESPORTS_VIDEO_EXTENSIONS, true)) {
            admin_fail($label . ': formato non supportato (' . implode(', ', ESPORTS_VIDEO_EXTENSIONS) . ').');
        }

        $root = realpath(__DIR__ . '/../../vid');
        $real = $root !== false ? realpath(__DIR__ . '/../..' . $path) : false;
        $rootNorm = $root !== false ? rtrim(str_replace('\\', '/', $root), '/') . '/' : '';
        if ($real === false || !is_file($real) || !str_starts_with(str_replace('\\', '/', $real), $rootNorm)) {
            admin_fail($label . ': il video ' . $path . ' non esiste sul sito.');
        }

        $clips[] = [
            'video' => $path,
            'copertina' => admin_shop_image($input, "clip{$i}_copertina", $label . ': copertina'),
            'titolo' => admin_shop_text($input, "clip{$i}_titolo", $label . ': titolo (IT)', 80),
            'titolo_en' => admin_shop_text($input, "clip{$i}_titolo_en", $label . ': titolo (EN)', 80),
            'larghezza' => admin_shop_int($input, "clip{$i}_larghezza", $label . ': larghezza', 0, 10000, 0),
            'altezza' => admin_shop_int($input, "clip{$i}_altezza", $label . ': altezza', 0, 10000, 0),
        ];
    }

    return $clips ? json_encode($clips, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
}

function esports_admin_clip_files(?string $json): array
{
    $files = [];
    foreach (esports_json($json) as $clip) {
        if (is_array($clip)) {
            $files[] = $clip['video'] ?? null;
            $files[] = $clip['copertina'] ?? null;
        }
    }

    return array_values(array_filter($files, 'is_string'));
}

/* ── Catalogo dei music kit ─────────────────────────────────────────── */

function esports_admin_http_get(string $url, int $maxBytes): ?string
{
    if (!function_exists('curl_init')) {
        $context = stream_context_create(['http' => ['timeout' => 12, 'user_agent' => 'Cripsum-Esports/1.0 (+https://cripsum.com)']]);
        $raw = @file_get_contents($url, false, $context, 0, $maxBytes + 1);
        return is_string($raw) && $raw !== '' && strlen($raw) <= $maxBytes ? $raw : null;
    }

    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_USERAGENT => 'Cripsum-Esports/1.0 (+https://cripsum.com)',
        CURLOPT_NOPROGRESS => false,
        CURLOPT_PROGRESSFUNCTION => static fn($handle, $total, $downloaded): int => $downloaded > $maxBytes ? 1 : 0,
    ]);

    $body = curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);

    return is_string($body) && $body !== '' && $status === 200 && strlen($body) <= $maxBytes ? $body : null;
}

function esports_admin_kit_image_ok(string $url): bool
{
    $parts = parse_url($url);
    $host = strtolower((string)($parts['host'] ?? ''));

    return ($parts['scheme'] ?? '') === 'https'
        && ($host === 'cdn.steamstatic.com' || str_ends_with($host, '.steamstatic.com') || $host === 'steamcdn-a.akamaihd.net')
        && filter_var($url, FILTER_VALIDATE_URL) !== false;
}

function esports_admin_parse_kits(string $raw): array
{
    $items = json_decode($raw, true);
    if (!is_array($items)) {
        return [];
    }

    $kits = [];
    $seen = [];

    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $name = trim((string)($item['name'] ?? ''));
        if ($name === '' || stripos($name, 'StatTrak') !== false) {
            continue;
        }
        $name = preg_replace('/^Music Kit\s*\|\s*/i', '', $name) ?? $name;
        [$artist, $title] = array_pad(explode(', ', $name, 2), 2, '');
        if ($title === '') {
            [$title, $artist] = [$artist, ''];
        }

        $key = strtolower((string)($item['original']['name'] ?? $name));
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;

        $image = (string)($item['image'] ?? '');
        $rarity = (string)($item['rarity']['color'] ?? '');

        $kits[] = [
            'id' => preg_replace('/[^a-z0-9_-]/', '', $key) ?: md5($key),
            'artist' => $artist,
            'title' => $title,
            'image' => esports_admin_kit_image_ok($image) ? $image : '',
            'color' => preg_match('/^#[0-9a-f]{6}$/i', $rarity) ? strtolower($rarity) : '',
        ];
    }

    return $kits;
}

function esports_admin_music_kits(): array
{
    $cache = ESPORTS_KITS_CACHE;
    $read = static function () use ($cache): array {
        $data = is_file($cache) ? json_decode((string)@file_get_contents($cache), true) : null;
        return is_array($data) ? $data : [];
    };

    if (is_file($cache) && filemtime($cache) > time() - ESPORTS_KITS_TTL) {
        $kits = $read();
        if ($kits) {
            return $kits;
        }
    }

    $raw = esports_admin_http_get(ESPORTS_KITS_URL, 4 * 1024 * 1024);
    $kits = $raw !== null ? esports_admin_parse_kits($raw) : [];

    if ($kits) {
        if (!is_dir(dirname($cache))) {
            @mkdir(dirname($cache), 0755, true);
        }
        @file_put_contents($cache, json_encode($kits, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return $kits;
    }

    return $read();
}

/* ── Team & Feature flags migrazione ────────────────────────────────── */

$team = admin_shop_row($mysqli, 'SELECT * FROM esports_team WHERE slug = ? LIMIT 1', 's', [ESPORTS_TEAM_SLUG]);
if (!$team) {
    admin_shop_exec($mysqli, 'INSERT INTO esports_team (slug, nome) VALUES (?, ?)', 'ss', [ESPORTS_TEAM_SLUG, 'OHPY'], 'Non riesco a creare il team.')->close();
    $team = admin_shop_row($mysqli, 'SELECT * FROM esports_team WHERE slug = ? LIMIT 1', 's', [ESPORTS_TEAM_SLUG]);
}
$teamId = (int)$team['id'];

$clipsReady = admin_column_exists($mysqli, 'esports_giocatori', 'clips');
$divisionsReady = admin_table_exists($mysqli, 'esports_divisioni') && admin_column_exists($mysqli, 'esports_giocatori', 'divisione_id');
$matchesReady = $divisionsReady && admin_table_exists($mysqli, 'esports_match');
$rankColsReady = admin_column_exists($mysqli, 'esports_giocatori', 'rank_etichetta');
$teamVisibilityReady = admin_column_exists($mysqli, 'esports_team', 'mostra_match');

try {
    if ($action === 'list') {
        $divisions = [];
        if ($divisionsReady) {
            $divisions = admin_shop_rows(
                $mysqli,
                'SELECT * FROM esports_divisioni WHERE team_id = ? ORDER BY posizione ASC, id ASC',
                'i',
                [$teamId]
            );
            foreach ($divisions as &$div) {
                $div['palmares_testo'] = esports_admin_palmares_text($div['palmares'] ?? null);
            }
            unset($div);
        }

        $players = admin_shop_rows(
            $mysqli,
            'SELECT g.*, u.username AS utente
             FROM esports_giocatori g
             LEFT JOIN utenti u ON u.id = g.utente_id
             WHERE g.team_id = ?
             ORDER BY g.posizione ASC, g.id ASC',
            'i',
            [$teamId]
        );

        foreach ($players as &$player) {
            $player['statistiche_testo'] = implode("\n", array_map(
                static fn(array $s): string => $s['label'] . ': ' . $s['value'],
                esports_stats($player['statistiche'])
            ));
            $player['setup_it'] = admin_shop_pairs_text($player['setup'], 'it');
            $player['setup_en'] = admin_shop_pairs_text($player['setup'], 'en');
            $player['curiosita_it'] = esports_admin_facts_text($player['curiosita'], 'it');
            $player['curiosita_en'] = esports_admin_facts_text($player['curiosita'], 'en');
            $player['colore_proprio'] = $player['colore_accento'] ? 1 : 0;
            $player += esports_admin_socials_fields($player['social']);
            $player['audio_url'] = esports_audio_url($player['musica_audio']);

            $clipList = array_values(array_filter(esports_json($player['clips'] ?? null), 'is_array'));
            $player['clip_count'] = count($clipList);
            for ($i = 1; $i <= ESPORTS_MAX_CLIPS; $i++) {
                $clip = $clipList[$i - 1] ?? [];
                foreach (['video', 'copertina', 'titolo', 'titolo_en', 'larghezza', 'altezza'] as $key) {
                    $player["clip{$i}_{$key}"] = $clip[$key] ?? '';
                }
            }
        }
        unset($player);

        $matches = [];
        if ($matchesReady) {
            $matches = admin_shop_rows(
                $mysqli,
                'SELECT m.*, d.nome AS divisione_nome, d.slug AS divisione_slug, d.colore_accento AS divisione_colore
                 FROM esports_match m
                 INNER JOIN esports_divisioni d ON d.id = m.divisione_id
                 WHERE m.team_id = ?
                 ORDER BY (m.esito = \'upcoming\') DESC, COALESCE(m.data_match, m.created_at) DESC, m.id DESC
                 LIMIT 80',
                'i',
                [$teamId]
            );
            foreach ($matches as &$m) {
                $m['data_input'] = !empty($m['data_match']) ? date('Y-m-d\TH:i', strtotime((string)$m['data_match'])) : '';
            }
            unset($m);
        }

        $team['palmares_testo'] = esports_admin_palmares_text($team['palmares']);
        $team += esports_admin_socials_fields($team['social']);

        $networks = esports_social_networks();
        $roles = [];
        foreach (esports_roles() as $key => $role) {
            $roles[] = ['key' => $key, 'label' => $role['it'], 'icon' => $role['icon']];
        }
        $countries = [];
        foreach (esports_countries() as $code => $names) {
            $countries[] = [$code, $names[0]];
        }

        admin_ok([
            'ready' => true,
            'divisions_ready' => $divisionsReady,
            'matches_ready' => $matchesReady,
            'rank_cols_ready' => $rankColsReady,
            'team' => $team,
            'divisions' => $divisions,
            'players' => $players,
            'matches' => $matches,
            'game_presets' => esports_game_presets(),
            'roles' => $roles,
            'countries' => $countries,
            'team_socials' => array_map(static fn(string $k): array => ['key' => $k] + $networks[$k], ESPORTS_TEAM_SOCIALS),
            'player_socials' => array_map(static fn(string $k): array => ['key' => $k] + $networks[$k], ESPORTS_PLAYER_SOCIALS),
            'audio_extensions' => ESPORTS_AUDIO_EXTENSIONS,
            'clips_ready' => $clipsReady,
            'max_clips' => ESPORTS_MAX_CLIPS,
        ]);
    }

    if ($action === 'music_kits') {
        $kits = esports_admin_music_kits();
        if (!$kits) {
            admin_fail('Il catalogo dei music kit non risponde: compila titolo, artista e copertina a mano.', 503);
        }
        admin_ok(['kits' => $kits]);
    }

    admin_shop_require_post();
    $input = admin_input();

    switch ($action) {
        case 'save_team':
            $fields = [
                'nome' => admin_shop_text($input, 'nome', 'Nome del team', 80, true),
                'gioco' => admin_shop_text($input, 'gioco', 'Sottotitolo / ambito', 60) ?? 'Esports',
                'frase' => admin_shop_text($input, 'frase', 'Frase (IT)', 200),
                'frase_en' => admin_shop_text($input, 'frase_en', 'Frase (EN)', 200),
                'descrizione' => admin_shop_text($input, 'descrizione', 'Descrizione (IT)', 3000),
                'descrizione_en' => admin_shop_text($input, 'descrizione_en', 'Descrizione (EN)', 3000),
                'logo' => admin_shop_image($input, 'logo', 'Logo'),
                'copertina' => admin_shop_image($input, 'copertina', 'Copertina'),
                'colore_accento' => admin_shop_color($input, 'colore_accento', 'Colore principale', '#f5a524'),
                'colore_sfondo' => admin_shop_color($input, 'colore_sfondo', 'Sfondo 1', '#0a0a0b'),
                'colore_sfondo_2' => admin_shop_color($input, 'colore_sfondo_2', 'Sfondo 2', '#161617'),
                'social' => esports_admin_socials($input, ESPORTS_TEAM_SOCIALS),
                'link_testo' => admin_shop_text($input, 'link_testo', 'Testo del bottone (IT)', 60),
                'link_testo_en' => admin_shop_text($input, 'link_testo_en', 'Testo del bottone (EN)', 60),
                'link_url' => admin_shop_link($input, 'link_url', 'Link del bottone'),
                'palmares' => esports_admin_palmares($input['palmares'] ?? ''),
                'mostra_ex' => admin_shop_bool($input, 'mostra_ex'),
            ];
            if ($teamVisibilityReady) {
                $fields['mostra_match'] = admin_shop_bool($input, 'mostra_match');
                $fields['mostra_palmares'] = admin_shop_bool($input, 'mostra_palmares');
            }

            if (($fields['link_testo'] === null) !== ($fields['link_url'] === null)) {
                admin_fail('Bottone della testata: servono sia il testo sia il link (o nessuno dei due).');
            }

            $set = implode(', ', array_map(static fn(string $c): string => "`$c` = ?", array_keys($fields)));
            $types = implode('', array_map(static fn($v): string => is_int($v) ? 'i' : 's', $fields)) . 'i';
            admin_shop_exec($mysqli, "UPDATE esports_team SET $set WHERE id = ? LIMIT 1", $types, array_merge(array_values($fields), [$teamId]), 'Non sono riuscito a salvare l\'organizzazione.')->close();

            admin_media_cleanup($mysqli, [$team['logo'] ?? null, $team['copertina'] ?? null], $adminId);
            admin_log($mysqli, $adminId, 'esports_update_team', null, ['team' => ESPORTS_TEAM_SLUG]);
            admin_ok(['message' => 'Organizzazione salvata.']);

        /* ── Divisioni / Giochi ──────────────────────────────────────── */

        case 'save_division':
            if (!$divisionsReady) {
                admin_fail('Applica prima la migrazione migrations/2026_12_14_ohpy_multigame.sql.', 409);
            }
            $id = (int)($input['id'] ?? 0);
            $existing = $id > 0
                ? admin_shop_row($mysqli, 'SELECT * FROM esports_divisioni WHERE id = ? AND team_id = ? LIMIT 1', 'ii', [$id, $teamId])
                : null;
            if ($id > 0 && !$existing) {
                admin_fail('Divisione non trovata.', 404);
            }

            $presets = esports_game_presets();
            $gameType = admin_shop_enum($input, 'gioco_tipo', 'Tipo gioco', array_keys($presets), 'custom');
            $preset = $presets[$gameType];

            $nome = admin_shop_text($input, 'nome', 'Nome del gioco', 80, true);
            $slug = admin_shop_slug($input, 'slug', $nome, 40);
            $iconRaw = trim((string)($input['icona'] ?? ''));
            if ($iconRaw !== '' && !preg_match('/^fa-(?:solid|regular|brands)\s+fa-[a-z0-9-]+$/i', $iconRaw)) {
                admin_fail('Icona: usa una classe FontAwesome valida (es. fa-solid fa-crosshairs).');
            }

            $fields = [
                'slug' => $slug,
                'nome' => $nome,
                'nome_corto' => admin_shop_text($input, 'nome_corto', 'Sigla breve', 20) ?? $preset['short'],
                'gioco_tipo' => $gameType,
                'stato' => admin_shop_enum($input, 'stato', 'Stato', ESPORTS_DIVISION_STATES, 'attiva'),
                'frase' => admin_shop_text($input, 'frase', 'Frase (IT)', 200),
                'frase_en' => admin_shop_text($input, 'frase_en', 'Frase (EN)', 200),
                'descrizione' => admin_shop_text($input, 'descrizione', 'Descrizione (IT)', 3000),
                'descrizione_en' => admin_shop_text($input, 'descrizione_en', 'Descrizione (EN)', 3000),
                'icona' => $iconRaw !== '' ? $iconRaw : $preset['icon'],
                'logo_gioco' => admin_shop_image($input, 'logo_gioco', 'Logo gioco'),
                'copertina' => admin_shop_image($input, 'copertina', 'Copertina divisione'),
                'colore_accento' => admin_shop_color($input, 'colore_accento', 'Colore principale', $preset['accent']),
                'colore_sfondo' => admin_shop_color($input, 'colore_sfondo', 'Sfondo 1', '#0a0a0b'),
                'colore_sfondo_2' => admin_shop_color($input, 'colore_sfondo_2', 'Sfondo 2', '#161617'),
                'palmares' => esports_admin_palmares($input['palmares'] ?? ''),
                'mostra_ex' => admin_shop_bool($input, 'mostra_ex'),
            ];

            $columns = array_keys($fields);
            $values = array_values($fields);
            $types = implode('', array_map(static fn($v): string => is_int($v) ? 'i' : 's', $values));

            if ($existing) {
                $set = implode(', ', array_map(static fn(string $c): string => "`$c` = ?", $columns));
                admin_shop_exec($mysqli, "UPDATE esports_divisioni SET $set WHERE id = ? LIMIT 1", $types . 'i', array_merge($values, [$id]), 'Non sono riuscito a salvare la divisione (slug forse già usato).')->close();
                admin_media_cleanup($mysqli, [$existing['logo_gioco'] ?? null, $existing['copertina'] ?? null], $adminId);
                admin_log($mysqli, $adminId, 'esports_update_division', null, ['division_id' => $id, 'slug' => $slug]);
                admin_ok(['message' => 'Divisione salvata.', 'id' => $id, 'slug' => $slug]);
            }

            $columns[] = 'team_id';
            $values[] = $teamId;
            $columns[] = 'posizione';
            $values[] = admin_shop_next_position($mysqli, 'SELECT COALESCE(MAX(posizione), 0) FROM esports_divisioni WHERE team_id = ?', 'i', [$teamId]);
            $types .= 'ii';

            $stmt = admin_shop_exec(
                $mysqli,
                'INSERT INTO esports_divisioni (`' . implode('`, `', $columns) . '`) VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')',
                $types,
                $values,
                'Non sono riuscito a creare la divisione (slug forse già usato).'
            );
            $newId = (int)$stmt->insert_id;
            $stmt->close();

            admin_log($mysqli, $adminId, 'esports_create_division', null, ['division_id' => $newId, 'slug' => $slug]);
            admin_ok(['message' => 'Divisione creata.', 'id' => $newId, 'slug' => $slug]);

        case 'set_division_state':
            if (!$divisionsReady) {
                admin_fail('Migrazione divisioni non applicata.', 409);
            }
            $id = (int)($input['id'] ?? 0);
            $stato = admin_shop_enum($input, 'stato', 'Stato', ESPORTS_DIVISION_STATES, 'attiva');
            $div = admin_shop_row($mysqli, 'SELECT id FROM esports_divisioni WHERE id = ? AND team_id = ? LIMIT 1', 'ii', [$id, $teamId]);
            if (!$div) {
                admin_fail('Divisione non trovata.', 404);
            }
            admin_shop_exec($mysqli, 'UPDATE esports_divisioni SET stato = ? WHERE id = ? LIMIT 1', 'si', [$stato, $id], 'Aggiornamento non riuscito.')->close();
            admin_log($mysqli, $adminId, 'esports_state_division', null, ['division_id' => $id, 'stato' => $stato]);
            admin_ok(['message' => 'Stato divisione aggiornato.']);

        case 'reorder_divisions':
            if (!$divisionsReady) {
                admin_fail('Migrazione divisioni non applicata.', 409);
            }
            $ids = admin_shop_ids($input);
            $own = array_map('intval', array_column(
                admin_shop_rows($mysqli, 'SELECT id FROM esports_divisioni WHERE team_id = ?', 'i', [$teamId]),
                'id'
            ));
            if (array_diff($ids, $own)) {
                admin_fail('Ordine non valido: ricarica la pagina.');
            }
            admin_shop_reorder($mysqli, 'esports_divisioni', 'posizione', $ids);
            admin_log($mysqli, $adminId, 'esports_reorder_divisions');
            admin_ok(['message' => 'Ordine divisioni aggiornato.']);

        case 'delete_division':
            if (!$divisionsReady) {
                admin_fail('Migrazione divisioni non applicata.', 409);
            }
            $id = (int)($input['id'] ?? 0);
            $div = admin_shop_row($mysqli, 'SELECT * FROM esports_divisioni WHERE id = ? AND team_id = ? LIMIT 1', 'ii', [$id, $teamId]);
            if (!$div) {
                admin_fail('Divisione non trovata.', 404);
            }
            $pRows = admin_shop_rows($mysqli, 'SELECT foto, sfondo, musica_cover, musica_audio, clips FROM esports_giocatori WHERE divisione_id = ?', 'i', [$id]);
            admin_shop_exec($mysqli, 'DELETE FROM esports_giocatori WHERE divisione_id = ?', 'i', [$id], 'Rimozione roster non riuscita.')->close();
            admin_shop_exec($mysqli, 'DELETE FROM esports_divisioni WHERE id = ? LIMIT 1', 'i', [$id], 'Eliminazione non riuscita.')->close();

            $mediaToClean = [$div['logo_gioco'] ?? null, $div['copertina'] ?? null];
            foreach ($pRows as $pr) {
                $mediaToClean = array_merge($mediaToClean, [$pr['foto'], $pr['sfondo'], $pr['musica_cover'], $pr['musica_audio']], esports_admin_clip_files($pr['clips'] ?? null));
            }
            admin_media_cleanup($mysqli, $mediaToClean, $adminId);
            admin_log($mysqli, $adminId, 'esports_delete_division', null, ['slug' => $div['slug'], 'nome' => $div['nome']]);
            admin_ok(['message' => 'Divisione eliminata.']);

        /* ── Player ─────────────────────────────────────────────────── */

        case 'save_player':
            $id = (int)($input['id'] ?? 0);
            $existing = $id > 0
                ? admin_shop_row($mysqli, 'SELECT * FROM esports_giocatori WHERE id = ? AND team_id = ? LIMIT 1', 'ii', [$id, $teamId])
                : null;
            if ($id > 0 && !$existing) {
                admin_fail('Player non trovato.', 404);
            }

            $divisionId = null;
            $gameType = 'cs2';
            if ($divisionsReady) {
                $reqDiv = (int)($input['divisione_id'] ?? ($existing['divisione_id'] ?? 0));
                $divRow = $reqDiv > 0
                    ? admin_shop_row($mysqli, 'SELECT id, gioco_tipo FROM esports_divisioni WHERE id = ? AND team_id = ? LIMIT 1', 'ii', [$reqDiv, $teamId])
                    : admin_shop_row($mysqli, 'SELECT id, gioco_tipo FROM esports_divisioni WHERE team_id = ? ORDER BY posizione ASC, id ASC LIMIT 1', 'i', [$teamId]);
                if (!$divRow) {
                    admin_fail('Crea prima almeno una divisione.');
                }
                $divisionId = (int)$divRow['id'];
                $gameType = (string)($divRow['gioco_tipo'] ?? 'cs2');
            }

            $nickname = admin_shop_text($input, 'nickname', 'Nickname', 40, true);
            $country = strtoupper(trim((string)($input['nazionalita'] ?? '')));
            if ($country !== '' && !preg_match('/^[A-Z]{2}$/', $country)) {
                admin_fail('Nazionalità: usa il codice di due lettere (IT, FR, DE...).');
            }

            $crosshair = trim((string)($input['crosshair'] ?? ''));
            if ($crosshair !== '') {
                if ($gameType === 'cs2') {
                    $crosshair = preg_replace('/^csgo-/i', 'CSGO-', $crosshair) ?? $crosshair;
                    if (!preg_match(ESPORTS_CROSSHAIR_PATTERN, $crosshair)) {
                        admin_fail('Codice mirino CS2: deve essere come CSGO-xxxxx-xxxxx-xxxxx-xxxxx-xxxxx.');
                    }
                } elseif (mb_strlen($crosshair) > 64) {
                    admin_fail('Codice mirino: massimo 64 caratteri.');
                }
            }

            $utenteId = null;
            $username = ltrim(trim((string)($input['utente'] ?? '')), '@');
            if ($username !== '') {
                if (!admin_validate_username($username)) {
                    admin_fail('Profilo Cripsum: username non valido.');
                }
                $user = admin_shop_row($mysqli, 'SELECT id FROM utenti WHERE LOWER(username) = LOWER(?) LIMIT 1', 's', [$username]);
                if (!$user) {
                    admin_fail('Profilo Cripsum: nessun utente si chiama «' . $username . '».');
                }
                $utenteId = (int)$user['id'];
            }

            $stats = admin_shop_pairs($input['statistiche'] ?? '', 'Statistiche', 16);
            $setup = [
                'it' => admin_shop_pairs($input['setup_it'] ?? '', 'Setup (IT)', 16),
                'en' => admin_shop_pairs($input['setup_en'] ?? '', 'Setup (EN)', 16),
            ];
            $facts = [
                'it' => esports_admin_facts($input['curiosita_it'] ?? '', 'Curiosità (IT)'),
                'en' => esports_admin_facts($input['curiosita_en'] ?? '', 'Curiosità (EN)'),
            ];

            $fields = [
                'slug' => admin_shop_slug($input, 'slug', $nickname, 60),
                'nickname' => $nickname,
                'nome_reale' => admin_shop_text($input, 'nome_reale', 'Nome reale', 80),
                'ruolo' => admin_shop_enum($input, 'ruolo', 'Ruolo', array_keys(esports_roles()), 'rifler'),
                'ruolo_label' => admin_shop_text($input, 'ruolo_label', 'Ruolo personalizzato (IT)', 60),
                'ruolo_label_en' => admin_shop_text($input, 'ruolo_label_en', 'Ruolo personalizzato (EN)', 60),
                'stato' => admin_shop_enum($input, 'stato', 'Stato', ESPORTS_STATES, 'nascosto'),
                'nazionalita' => $country !== '' ? $country : null,
                'foto' => admin_shop_image($input, 'foto', 'Foto'),
                'sfondo' => admin_shop_image($input, 'sfondo', 'Sfondo della pagina'),
                'colore_accento' => admin_shop_bool($input, 'colore_proprio')
                    ? admin_shop_color($input, 'colore_accento', 'Colore del player', '#f5a524')
                    : null,
                'frase' => admin_shop_text($input, 'frase', 'Frase (IT)', 200),
                'frase_en' => admin_shop_text($input, 'frase_en', 'Frase (EN)', 200),
                'bio' => admin_shop_text($input, 'bio', 'Bio (IT)', 3000),
                'bio_en' => admin_shop_text($input, 'bio_en', 'Bio (EN)', 3000),
                'utente_id' => $utenteId,
                'premier_rating' => $gameType === 'cs2' ? esports_admin_optional_int($input, 'premier_rating', 'Premier rating', 1, 50000) : null,
                'faceit_livello' => $gameType === 'cs2' ? esports_admin_optional_int($input, 'faceit_livello', 'Livello FACEIT', 1, 10) : null,
                'faceit_elo' => $gameType === 'cs2' ? esports_admin_optional_int($input, 'faceit_elo', 'ELO FACEIT', 100, 6000) : null,
                'statistiche' => $stats ? json_encode($stats, JSON_UNESCAPED_UNICODE) : null,
                'setup' => ($setup['it'] || $setup['en']) ? json_encode($setup, JSON_UNESCAPED_UNICODE) : null,
                'crosshair' => $crosshair !== '' ? $crosshair : null,
                'curiosita' => ($facts['it'] || $facts['en']) ? json_encode($facts, JSON_UNESCAPED_UNICODE) : null,
                'social' => esports_admin_socials($input, ESPORTS_PLAYER_SOCIALS),
                'musica_titolo' => admin_shop_text($input, 'musica_titolo', 'Titolo del brano', 120),
                'musica_artista' => admin_shop_text($input, 'musica_artista', 'Artista', 120),
                'musica_cover' => admin_shop_image($input, 'musica_cover', 'Copertina del kit'),
                'musica_audio' => esports_admin_audio($input),
                'musica_inizio' => admin_shop_int($input, 'musica_inizio', 'Parti da (secondi)', 0, 3600, 0),
                'musica_volume' => admin_shop_int($input, 'musica_volume', 'Volume', 0, 100, 60),
            ];
            if ($divisionsReady) {
                $fields['divisione_id'] = $divisionId;
            }
            if ($rankColsReady) {
                $rankLabel = admin_shop_text($input, 'rank_etichetta', 'Rank (titolo)', 48);
                $rankVal = admin_shop_text($input, 'rank_valore', 'Rank (punti / dettagli)', 48);
                $fields['rank_etichetta'] = $rankLabel;
                $fields['rank_valore'] = $rankVal;
                $fields['rank_colore'] = ($rankLabel !== null || $rankVal !== null)
                    ? admin_shop_color($input, 'rank_colore', 'Colore rank', '#f5a524')
                    : null;
            }
            if ($clipsReady) {
                $fields['clips'] = esports_admin_clips($input);
            }

            $columns = array_keys($fields);
            $values = array_values($fields);
            $types = implode('', array_map(static fn($v): string => is_int($v) ? 'i' : 's', $values));
            $media = ['foto', 'sfondo', 'musica_cover', 'musica_audio'];

            if ($existing) {
                $set = implode(', ', array_map(static fn(string $c): string => "`$c` = ?", $columns));
                admin_shop_exec($mysqli, "UPDATE esports_giocatori SET $set WHERE id = ? LIMIT 1", $types . 'i', array_merge($values, [$id]), 'Non sono riuscito a salvare il player (slug già presente in questa divisione?).')->close();
                admin_media_cleanup($mysqli, array_merge(
                    array_map(static fn(string $c) => $existing[$c] ?? null, $media),
                    $clipsReady ? esports_admin_clip_files($existing['clips'] ?? null) : []
                ), $adminId);
                admin_log($mysqli, $adminId, 'esports_update_player', null, ['player_id' => $id, 'slug' => $fields['slug']]);
                admin_ok(['message' => 'Player salvato.', 'id' => $id, 'slug' => $fields['slug']]);
            }

            $columns[] = 'team_id';
            $values[] = $teamId;
            $columns[] = 'posizione';
            $values[] = $divisionsReady
                ? admin_shop_next_position($mysqli, 'SELECT COALESCE(MAX(posizione), 0) FROM esports_giocatori WHERE divisione_id = ?', 'i', [$divisionId])
                : admin_shop_next_position($mysqli, 'SELECT COALESCE(MAX(posizione), 0) FROM esports_giocatori WHERE team_id = ?', 'i', [$teamId]);
            $types .= 'ii';

            $stmt = admin_shop_exec(
                $mysqli,
                'INSERT INTO esports_giocatori (`' . implode('`, `', $columns) . '`) VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')',
                $types,
                $values,
                'Non sono riuscito a creare il player (slug già usato in questa divisione?).'
            );
            $newId = (int)$stmt->insert_id;
            $stmt->close();

            admin_log($mysqli, $adminId, 'esports_create_player', null, ['player_id' => $newId, 'slug' => $fields['slug']]);
            admin_ok(['message' => 'Player creato.', 'id' => $newId, 'slug' => $fields['slug']]);

        case 'set_state':
            $id = (int)($input['id'] ?? 0);
            $stato = admin_shop_enum($input, 'stato', 'Stato', ESPORTS_STATES, 'nascosto');
            $player = admin_shop_row($mysqli, 'SELECT id FROM esports_giocatori WHERE id = ? AND team_id = ? LIMIT 1', 'ii', [$id, $teamId]);
            if (!$player) {
                admin_fail('Player non trovato.', 404);
            }
            admin_shop_exec($mysqli, 'UPDATE esports_giocatori SET stato = ? WHERE id = ? LIMIT 1', 'si', [$stato, $id], 'Aggiornamento non riuscito.')->close();
            admin_log($mysqli, $adminId, 'esports_state_player', null, ['player_id' => $id, 'stato' => $stato]);
            admin_ok(['message' => 'Stato aggiornato.']);

        case 'reorder':
            $ids = admin_shop_ids($input);
            $own = array_map('intval', array_column(
                admin_shop_rows($mysqli, 'SELECT id FROM esports_giocatori WHERE team_id = ?', 'i', [$teamId]),
                'id'
            ));
            if (array_diff($ids, $own)) {
                admin_fail('Ordine non valido: ricarica la pagina.');
            }
            admin_shop_reorder($mysqli, 'esports_giocatori', 'posizione', $ids);
            admin_log($mysqli, $adminId, 'esports_reorder_players');
            admin_ok(['message' => 'Ordine aggiornato.']);

        case 'delete_player':
            $id = (int)($input['id'] ?? 0);
            $player = admin_shop_row($mysqli, 'SELECT * FROM esports_giocatori WHERE id = ? AND team_id = ? LIMIT 1', 'ii', [$id, $teamId]);
            if (!$player) {
                admin_fail('Player non trovato.', 404);
            }
            admin_shop_exec($mysqli, 'DELETE FROM esports_giocatori WHERE id = ? LIMIT 1', 'i', [$id], 'Eliminazione non riuscita.')->close();
            admin_media_cleanup($mysqli, array_merge(
                [$player['foto'], $player['sfondo'], $player['musica_cover'], $player['musica_audio']],
                esports_admin_clip_files($player['clips'] ?? null)
            ), $adminId);
            admin_log($mysqli, $adminId, 'esports_delete_player', null, ['slug' => $player['slug'], 'nickname' => $player['nickname']]);
            admin_ok(['message' => 'Player eliminato.']);

        /* ── Match & Risultati ──────────────────────────────────────── */

        case 'save_match':
            if (!$matchesReady) {
                admin_fail('Applica prima la migrazione migrations/2026_12_14_ohpy_multigame.sql.', 409);
            }
            $id = (int)($input['id'] ?? 0);
            $existing = $id > 0
                ? admin_shop_row($mysqli, 'SELECT id FROM esports_match WHERE id = ? AND team_id = ? LIMIT 1', 'ii', [$id, $teamId])
                : null;
            if ($id > 0 && !$existing) {
                admin_fail('Match non trovato.', 404);
            }

            $divId = (int)($input['divisione_id'] ?? 0);
            $divRow = admin_shop_row($mysqli, 'SELECT id FROM esports_divisioni WHERE id = ? AND team_id = ? LIMIT 1', 'ii', [$divId, $teamId]);
            if (!$divRow) {
                admin_fail('Seleziona una divisione valida.');
            }

            $dateRaw = trim((string)($input['data_match'] ?? ''));
            $dateSql = null;
            if ($dateRaw !== '') {
                $ts = strtotime(str_replace('T', ' ', $dateRaw));
                if ($ts === false) {
                    admin_fail('Data match non valida.');
                }
                $dateSql = date('Y-m-d H:i:s', $ts);
            }

            $link = trim((string)($input['link_url'] ?? ''));
            if ($link !== '') {
                if (!preg_match('~^[a-z][a-z0-9+.-]*://~i', $link)) {
                    $link = 'https://' . ltrim($link, '/');
                }
                if (!preg_match('~^https://~i', $link) || !filter_var($link, FILTER_VALIDATE_URL) || strlen($link) > 255) {
                    admin_fail('Link VOD/Torneo: inserisci un indirizzo https valido.');
                }
            }

            $esito = admin_shop_enum($input, 'esito', 'Esito', ESPORTS_MATCH_OUTCOMES, 'upcoming');
            $pUs = esports_admin_optional_int($input, 'punti_noi', 'Punteggio OHPY', 0, 999);
            $pThem = esports_admin_optional_int($input, 'punti_loro', 'Punteggio avversario', 0, 999);

            $fields = [
                'divisione_id' => $divId,
                'torneo' => admin_shop_text($input, 'torneo', 'Torneo / Evento', 120, true),
                'avversario' => admin_shop_text($input, 'avversario', 'Avversario', 80, true),
                'formato' => admin_shop_text($input, 'formato', 'Formato / Mappa', 40),
                'punti_noi' => $esito === 'upcoming' ? null : $pUs,
                'punti_loro' => $esito === 'upcoming' ? null : $pThem,
                'esito' => $esito,
                'data_match' => $dateSql,
                'link_url' => $link !== '' ? $link : null,
            ];

            $columns = array_keys($fields);
            $values = array_values($fields);
            $types = implode('', array_map(static fn($v): string => is_int($v) ? 'i' : 's', $values));

            if ($existing) {
                $set = implode(', ', array_map(static fn(string $c): string => "`$c` = ?", $columns));
                admin_shop_exec($mysqli, "UPDATE esports_match SET $set WHERE id = ? LIMIT 1", $types . 'i', array_merge($values, [$id]), 'Salvataggio match non riuscito.')->close();
                admin_log($mysqli, $adminId, 'esports_update_match', null, ['match_id' => $id]);
                admin_ok(['message' => 'Match aggiornato.', 'id' => $id]);
            }

            $columns[] = 'team_id';
            $values[] = $teamId;
            $types .= 'i';
            $stmt = admin_shop_exec(
                $mysqli,
                'INSERT INTO esports_match (`' . implode('`, `', $columns) . '`) VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')',
                $types,
                $values,
                'Creazione match non riuscita.'
            );
            $newId = (int)$stmt->insert_id;
            $stmt->close();

            admin_log($mysqli, $adminId, 'esports_create_match', null, ['match_id' => $newId]);
            admin_ok(['message' => 'Match aggiunto.', 'id' => $newId]);

        case 'delete_match':
            if (!$matchesReady) {
                admin_fail('Migrazione match non applicata.', 409);
            }
            $id = (int)($input['id'] ?? 0);
            admin_shop_exec($mysqli, 'DELETE FROM esports_match WHERE id = ? AND team_id = ? LIMIT 1', 'ii', [$id, $teamId], 'Eliminazione non riuscita.')->close();
            admin_log($mysqli, $adminId, 'esports_delete_match', null, ['match_id' => $id]);
            admin_ok(['message' => 'Match eliminato.']);

        case 'import_cover':
            $url = trim((string)($input['image'] ?? ''));
            if (!esports_admin_kit_image_ok($url)) {
                admin_fail('Copertina: indirizzo non valido.');
            }
            $kit = strtolower(trim((string)($input['kit'] ?? '')));
            $base = preg_match('/^[a-z0-9_-]{1,60}$/', $kit) ? $kit : 'kit-' . substr(sha1($url), 0, 12);

            $dir = __DIR__ . '/../../img/esports/kits';
            foreach (['png', 'jpg', 'webp'] as $ext) {
                if (is_file($dir . '/' . $base . '.' . $ext)) {
                    admin_ok(['url' => '/img/esports/kits/' . $base . '.' . $ext, 'reused' => true]);
                }
            }

            $raw = esports_admin_http_get($url, 3 * 1024 * 1024);
            $info = $raw !== null ? @getimagesizefromstring($raw) : false;
            $ext = match ($info['mime'] ?? '') {
                'image/png' => 'png',
                'image/jpeg' => 'jpg',
                'image/webp' => 'webp',
                default => null,
            };
            if ($raw === null || $ext === null) {
                admin_fail('Non sono riuscito a scaricare la copertina da Steam: caricala a mano.', 502);
            }

            if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
                admin_fail('Non riesco a creare la cartella img/esports/kits sul server.', 500);
            }
            if (file_put_contents($dir . '/' . $base . '.' . $ext, $raw, LOCK_EX) === false) {
                admin_fail('Non sono riuscito a salvare la copertina sul server.', 500);
            }

            admin_log($mysqli, $adminId, 'upload_media', null, ['filename' => 'esports/kits/' . $base . '.' . $ext, 'type' => 'image', 'from' => 'music_kit']);
            admin_ok(['url' => '/img/esports/kits/' . $base . '.' . $ext, 'reused' => false]);
    }

    admin_fail('Azione non riconosciuta.', 400);
} catch (Throwable $e) {
    error_log('[admin esports] ' . $e->getMessage());
    admin_fail('Errore del server sul team.', 500);
}
