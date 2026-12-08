<?php

declare(strict_types=1);

/**
 * Cripsum™ — Cripsumdle: motore unico (Classico + Zoom, Giornaliero + Infinito).
 *
 * - Riusa i dati reali di `personaggi`, `personaggi_categorie` e i kit Duelli.
 * - La risposta non lascia mai il server finché la partita non è finita.
 * - Per Zoom, il ritaglio avviene lato server via PHP GD (anti-cheat reale).
 * - I premi Godos giornalieri sono protetti da UNIQUE KEY (utente_id, is_daily, mode, day).
 */

require_once __DIR__ . '/gacha/config.php';
require_once __DIR__ . '/cosmetics/public.php';

const CD_MAX_GUESSES = 6;
const CD_EPOCH_DAY = '2026-12-07';
const CD_TABLE_DAILY = 'cripsumdle_daily';
const CD_TABLE_GAMES = 'cripsumdle_partite';
const CD_ZOOM_LEVELS = [4.0, 2.8, 2.0, 1.5, 1.2, 1.05];

function cd_today(): string
{
    $tz = new DateTimeZone('Europe/Rome');
    return (new DateTimeImmutable('now', $tz))->format('Y-m-d');
}

function cd_day_number(?string $day = null): int
{
    $tz = new DateTimeZone('Europe/Rome');
    $d = new DateTimeImmutable(($day ?: cd_today()) . ' 12:00:00', $tz);
    $epoch = new DateTimeImmutable(CD_EPOCH_DAY . ' 12:00:00', $tz);
    $diff = (int)$epoch->diff($d)->format('%r%a');
    return max(1, $diff);
}

function cd_next_reset_ts(): int
{
    $tz = new DateTimeZone('Europe/Rome');
    $tomorrow = (new DateTimeImmutable('tomorrow 00:00:00', $tz));
    return $tomorrow->getTimestamp();
}

function cd_table_exists(mysqli $m, string $table): bool
{
    static $cache = [];
    if (array_key_exists($table, $cache)) {
        return $cache[$table];
    }
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        return $cache[$table] = false;
    }
    $stmt = $m->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1');
    if (!$stmt) {
        return $cache[$table] = false;
    }
    $stmt->bind_param('s', $table);
    $stmt->execute();
    $res = $stmt->get_result();
    $ok = (bool)($res && $res->fetch_row());
    $stmt->close();
    return $cache[$table] = $ok;
}

function cd_columns(mysqli $m, string $table): array
{
    static $cache = [];
    if (isset($cache[$table])) {
        return $cache[$table];
    }
    if (!cd_table_exists($m, $table)) {
        return $cache[$table] = [];
    }
    $res = @$m->query("SHOW COLUMNS FROM `$table`");
    if (!$res) {
        return $cache[$table] = [];
    }
    $cols = [];
    while ($row = $res->fetch_assoc()) {
        if (!empty($row['Field'])) {
            $cols[(string)$row['Field']] = true;
        }
    }
    $res->free();
    return $cache[$table] = $cols;
}

function cd_ready(mysqli $m): bool
{
    return cd_table_exists($m, CD_TABLE_DAILY) && cd_table_exists($m, CD_TABLE_GAMES);
}

function cd_unique_kit_ids(): array
{
    static $ids = null;
    if ($ids !== null) {
        return $ids;
    }
    $ids = [];
    try {
        if (!function_exists('duel_unique_kits') && file_exists(__DIR__ . '/duel/kits.php')) {
            require_once __DIR__ . '/duel/kits.php';
        }
        if (function_exists('duel_unique_kits')) {
            foreach (array_keys(duel_unique_kits()) as $k) {
                $ids[(int)$k] = true;
            }
        }
        if (function_exists('duel_overrides')) {
            $ov = duel_overrides();
            if (!empty($ov['kits']) && is_array($ov['kits'])) {
                foreach (array_keys($ov['kits']) as $k) {
                    $ids[(int)$k] = true;
                }
            }
        }
    } catch (Throwable $e) {
        // opzionale
    }
    return $ids;
}

function cd_resolve_local_image(?string $url): ?string
{
    $u = trim((string)$url);
    if ($u === '' || preg_match('#^https?://#i', $u)) {
        return null;
    }
    $clean = ltrim(parse_url($u, PHP_URL_PATH) ?: $u, '/');
    if ($clean === '' || str_contains($clean, '..')) {
        return null;
    }
    $root = realpath(__DIR__ . '/..');
    if (!$root) {
        return null;
    }
    $candidates = [
        $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean),
        $root . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean),
    ];
    foreach ($candidates as $path) {
        $real = realpath($path);
        if ($real && str_starts_with($real, $root) && is_file($real) && is_readable($real)) {
            return $real;
        }
    }
    return null;
}

function cd_normalize_asset(?string $url, string $defaultPrefix = '/img/'): string
{
    $u = trim((string)$url);
    if ($u === '') {
        return '';
    }
    if (preg_match('#^(https?:)?//#i', $u) || str_starts_with($u, '/')) {
        return $u;
    }
    return $defaultPrefix . ltrim($u, '/');
}

/**
 * Carica il catalogo completo dei personaggi visibili (cached per richiesta).
 */
function cd_catalog(mysqli $m): array
{
    static $catalog = null;
    if ($catalog !== null) {
        return $catalog;
    }
    $catalog = [];
    $cols = cd_columns($m, 'personaggi');
    if (!$cols) {
        return $catalog;
    }

    $rarityCol = isset($cols['rarità']) ? 'rarità' : (isset($cols['rarita']) ? 'rarita' : null);
    $imgCol = isset($cols['img_url']) ? 'img_url' : (isset($cols['image_url']) ? 'image_url' : null);
    $audioCol = isset($cols['audio_url']) ? 'audio_url' : null;
    $catCol = isset($cols['categoria']) ? 'categoria' : null;
    $roleCol = isset($cols['ruolo']) ? 'ruolo' : null;
    $limCol = isset($cols['limitato']) ? 'limitato' : null;
    $visCol = isset($cols['catalogo']) ? 'catalogo' : null;
    $featItCol = isset($cols['caratteristiche']) ? 'caratteristiche' : null;
    $featEnCol = isset($cols['caratteristiche_en']) ? 'caratteristiche_en' : null;

    // Categorie con colore e icona
    $catMeta = [];
    if (cd_table_exists($m, 'personaggi_categorie')) {
        $resC = @$m->query('SELECT nome, colore, icona FROM personaggi_categorie');
        if ($resC) {
            while ($c = $resC->fetch_assoc()) {
                $k = mb_strtolower(trim((string)($c['nome'] ?? '')), 'UTF-8');
                if ($k !== '') {
                    $catMeta[$k] = [
                        'name' => trim((string)$c['nome']),
                        'color' => (string)($c['colore'] ?? '#a1a1a6'),
                        'icon' => (string)($c['icona'] ?? ''),
                    ];
                }
            }
            $resC->free();
        }
    }

    $select = ['`id`', '`nome`'];
    $select[] = $rarityCol ? "`$rarityCol` AS rarita" : "'comune' AS rarita";
    $select[] = $imgCol ? "`$imgCol` AS img_url" : "'' AS img_url";
    $select[] = $audioCol ? "`$audioCol` AS audio_url" : "'' AS audio_url";
    $select[] = $catCol ? "`$catCol` AS categoria" : "'' AS categoria";
    $select[] = $roleCol ? "`$roleCol` AS ruolo" : "'DPS' AS ruolo";
    $select[] = $limCol ? "COALESCE(`$limCol`, 0) AS limitato" : '0 AS limitato';
    $select[] = $featItCol ? "`$featItCol` AS feat_it" : "'' AS feat_it";
    $select[] = $featEnCol ? "`$featEnCol` AS feat_en" : "'' AS feat_en";

    $where = $visCol ? "WHERE COALESCE(`$visCol`, 'visibile') <> 'nascosto'" : '';
    $res = @$m->query('SELECT ' . implode(', ', $select) . " FROM `personaggi` $where ORDER BY id ASC");
    if (!$res) {
        return $catalog;
    }

    $rarDefs = gacha_rarity_defs();
    $uniqueKits = cd_unique_kit_ids();

    while ($row = $res->fetch_assoc()) {
        $id = (int)$row['id'];
        $rarKey = gacha_rarity_key((string)$row['rarita']);
        if ($rarKey === '') {
            $rarKey = 'comune';
        }
        $rarDef = $rarDefs[$rarKey] ?? $rarDefs['comune'];
        $catRaw = trim((string)($row['categoria'] ?? ''));
        $catKey = mb_strtolower($catRaw, 'UTF-8');
        $cm = $catMeta[$catKey] ?? null;

        $role = trim((string)($row['ruolo'] ?? ''));
        if ($role === '') {
            $role = 'DPS';
        }

        $imgRaw = trim((string)($row['img_url'] ?? ''));
        $localImg = cd_resolve_local_image($imgRaw);

        $parseTraits = static function (string $s): array {
            return array_values(array_filter(array_map('trim', preg_split('/[;\r\n]+/', $s) ?: [])));
        };

        $catalog[$id] = [
            'id' => $id,
            'name' => trim((string)$row['nome']),
            'rarity' => $rarKey,
            'rarity_rank' => gacha_rarity_rank($rarKey),
            'rarity_it' => $rarDef['it'],
            'rarity_en' => $rarDef['en'],
            'rarity_color' => $rarDef['color'],
            'category' => $cm ? $cm['name'] : ($catRaw !== '' ? $catRaw : 'Generale'),
            'category_color' => $cm ? $cm['color'] : '#a1a1a6',
            'category_icon' => $cm ? $cm['icon'] : '',
            'role' => $role,
            'limited' => (int)$row['limitato'] === 1,
            'unique_kit' => !empty($uniqueKits[$id]),
            'img_url' => cd_normalize_asset($imgRaw, '/img/'),
            'local_img' => $localImg,
            'audio_url' => cd_normalize_asset((string)($row['audio_url'] ?? ''), '/audio/'),
            'traits_it' => $parseTraits((string)($row['feat_it'] ?? '')),
            'traits_en' => $parseTraits((string)($row['feat_en'] ?? '')),
        ];
    }
    $res->free();

    return $catalog;
}

/** Lista leggera per il combobox di ricerca (zero info segrete). */
function cd_public_characters(mysqli $m, string $lang): array
{
    $isEn = $lang === 'en';
    $out = [];
    foreach (cd_catalog($m) as $c) {
        $out[] = [
            'id' => $c['id'],
            'name' => $c['name'],
            'img' => $c['img_url'],
            'rarity' => $c['rarity'],
            'rarity_label' => $isEn ? $c['rarity_en'] : $c['rarity_it'],
            'rarity_color' => $c['rarity_color'],
            'category' => $c['category'],
            'category_color' => $c['category_color'],
        ];
    }
    usort($out, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
    return $out;
}

/**
 * Ottiene (o genera in modo atomico) il personaggio del giorno per classic o zoom.
 */
function cd_daily_target(mysqli $m, string $day, string $mode): ?array
{
    $catalog = cd_catalog($m);
    if (!$catalog) {
        return null;
    }

    $eligible = array_values(array_filter($catalog, static function (array $c) use ($mode): bool {
        if ($mode === 'zoom') {
            return $c['local_img'] !== null;
        }
        return true;
    }));
    if (!$eligible) {
        $eligible = array_values($catalog);
    }

    if (cd_table_exists($m, CD_TABLE_DAILY)) {
        $stmt = $m->prepare('SELECT personaggio_id, crop_x, crop_y FROM `' . CD_TABLE_DAILY . '` WHERE day = ? AND mode = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('ss', $day, $mode);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row && isset($catalog[(int)$row['personaggio_id']])) {
                return [
                    'character' => $catalog[(int)$row['personaggio_id']],
                    'crop_x' => (int)$row['crop_x'],
                    'crop_y' => (int)$row['crop_y'],
                ];
            }
        }

        // Escludi ultimi 45 giorni + eventuale altra modalità di oggi
        $exclude = [];
        $stmtEx = $m->prepare('SELECT personaggio_id FROM `' . CD_TABLE_DAILY . '` WHERE day >= DATE_SUB(?, INTERVAL 45 DAY)');
        if ($stmtEx) {
            $stmtEx->bind_param('s', $day);
            $stmtEx->execute();
            $resEx = $stmtEx->get_result();
            while ($r = $resEx->fetch_row()) {
                $exclude[(int)$r[0]] = true;
            }
            $stmtEx->close();
        }

        $pool = array_values(array_filter($eligible, static fn (array $c): bool => empty($exclude[$c['id']])));
        if (!$pool) {
            $pool = $eligible;
        }

        $pick = $pool[random_int(0, count($pool) - 1)];
        $cropX = random_int(32, 68);
        $cropY = random_int(22, 54);

        $ins = $m->prepare('INSERT IGNORE INTO `' . CD_TABLE_DAILY . '` (day, mode, personaggio_id, crop_x, crop_y) VALUES (?, ?, ?, ?, ?)');
        if ($ins) {
            $pid = (int)$pick['id'];
            $ins->bind_param('ssiii', $day, $mode, $pid, $cropX, $cropY);
            $ins->execute();
            $ins->close();
        }

        // Rileggi per coerenza in caso di race condition
        $stmt2 = $m->prepare('SELECT personaggio_id, crop_x, crop_y FROM `' . CD_TABLE_DAILY . '` WHERE day = ? AND mode = ? LIMIT 1');
        if ($stmt2) {
            $stmt2->bind_param('ss', $day, $mode);
            $stmt2->execute();
            $row2 = $stmt2->get_result()->fetch_assoc();
            $stmt2->close();
            if ($row2 && isset($catalog[(int)$row2['personaggio_id']])) {
                return [
                    'character' => $catalog[(int)$row2['personaggio_id']],
                    'crop_x' => (int)$row2['crop_x'],
                    'crop_y' => (int)$row2['crop_y'],
                ];
            }
        }
    }

    // Fallback deterministico in memoria (se migrazione non ancora applicata)
    $seed = crc32("cripsumdle:{$day}:{$mode}");
    $pick = $eligible[abs($seed) % count($eligible)];
    return [
        'character' => $pick,
        'crop_x' => 35 + (abs($seed >> 3) % 30),
        'crop_y' => 25 + (abs($seed >> 7) % 28),
    ];
}

/**
 * Confronta un tentativo contro il bersaglio (5 colonne indizio).
 */
function cd_compare_guess(array $guess, array $target, string $lang): array
{
    $isEn = $lang === 'en';

    // 1. Rarità
    $rDiff = $target['rarity_rank'] - $guess['rarity_rank'];
    $rStatus = $rDiff === 0 ? 'exact' : (abs($rDiff) === 1 ? 'close' : 'wrong');
    $rDir = $rDiff === 0 ? null : ($rDiff > 0 ? 'up' : 'down');

    // 2. Categoria
    $catSame = mb_strtolower($guess['category'], 'UTF-8') === mb_strtolower($target['category'], 'UTF-8');

    // 3. Ruolo Duelli
    $roleSame = mb_strtolower($guess['role'], 'UTF-8') === mb_strtolower($target['role'], 'UTF-8');

    // 4. Origine & Kit (Limited + Unique Kit)
    $limSame = $guess['limited'] === $target['limited'];
    $kitSame = $guess['unique_kit'] === $target['unique_kit'];
    $origStatus = ($limSame && $kitSame) ? 'exact' : (($limSame || $kitSame) ? 'close' : 'wrong');
    $origMain = $guess['limited']
        ? ($isEn ? 'Limited' : 'Limitato')
        : 'Standard';
    $origSub = $guess['unique_kit']
        ? ($isEn ? 'Unique kit' : 'Kit unico')
        : ($isEn ? 'Role kit' : 'Kit ruolo');

    // 5. Catalogo #ID
    $idDiff = $target['id'] - $guess['id'];
    $idStatus = $idDiff === 0 ? 'exact' : (abs($idDiff) <= 15 ? 'close' : 'wrong');
    $idDir = $idDiff === 0 ? null : ($idDiff > 0 ? 'up' : 'down');

    return [
        'id' => $guess['id'],
        'name' => $guess['name'],
        'img' => $guess['img_url'],
        'is_target' => $guess['id'] === $target['id'],
        'clues' => [
            'rarity' => [
                'status' => $rStatus,
                'dir' => $rDir,
                'label' => $isEn ? $guess['rarity_en'] : $guess['rarity_it'],
                'color' => $guess['rarity_color'],
                'key' => $guess['rarity'],
            ],
            'category' => [
                'status' => $catSame ? 'exact' : 'wrong',
                'label' => $guess['category'],
                'color' => $guess['category_color'],
                'icon' => $guess['category_icon'],
            ],
            'role' => [
                'status' => $roleSame ? 'exact' : 'wrong',
                'label' => $guess['role'],
            ],
            'origin' => [
                'status' => $origStatus,
                'label' => $origMain,
                'sub' => $origSub,
            ],
            'catalog_id' => [
                'status' => $idStatus,
                'dir' => $idDir,
                'label' => '#' . $guess['id'],
                'value' => $guess['id'],
            ],
        ],
    ];
}

function cd_hint_payload(array $target, int $level, string $lang): array
{
    $isEn = $lang === 'en';
    $out = [];
    if ($level >= 1) {
        $traits = $isEn ? ($target['traits_en'] ?: $target['traits_it']) : ($target['traits_it'] ?: $target['traits_en']);
        if ($traits) {
            $out['trait'] = $traits[0];
        } else {
            $out['trait'] = ($isEn ? 'Category: ' : 'Categoria: ') . $target['category'] . ' · ' . ($isEn ? 'Role: ' : 'Ruolo: ') . $target['role'];
        }
    }
    if ($level >= 2) {
        $words = preg_split('/\s+/', trim($target['name'])) ?: [];
        $masked = array_map(static function (string $w): string {
            $len = mb_strlen($w, 'UTF-8');
            if ($len <= 1) {
                return $w;
            }
            $first = mb_substr($w, 0, 1, 'UTF-8');
            return $first . str_repeat('•', min(6, $len - 1));
        }, $words);
        $out['initials'] = implode(' ', $masked);
    }
    return $out;
}

function cd_session_key(string $mode, bool $isDaily, string $day): string
{
    return $isDaily ? "daily:{$day}:{$mode}" : "inf:{$mode}";
}

/**
 * Ripristina o inizializza la partita corrente per (user, mode, isDaily).
 */
function cd_bootstrap_game(mysqli $m, int $userId, string $mode, bool $isDaily, bool $forceNew = false): ?array
{
    $mode = $mode === 'zoom' ? 'zoom' : 'classic';
    $day = cd_today();
    $catalog = cd_catalog($m);
    if (!$catalog) {
        return null;
    }

    // 1. Se Giornaliero, controlla prima se già completato oggi su DB
    if ($isDaily && cd_table_exists($m, CD_TABLE_GAMES)) {
        $stmt = $m->prepare(
            'SELECT personaggio_id, esito, tentativi_usati, used_hint, godos_awarded, guesses_json
             FROM `' . CD_TABLE_GAMES . '`
             WHERE utente_id = ? AND is_daily = 1 AND mode = ? AND day = ?
             LIMIT 1'
        );
        if ($stmt) {
            $stmt->bind_param('iss', $userId, $mode, $day);
            $stmt->execute();
            $done = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($done) {
                $daily = cd_daily_target($m, $day, $mode);
                $pid = (int)$done['personaggio_id'];
                $target = $catalog[$pid] ?? ($daily['character'] ?? reset($catalog));
                $guesses = json_decode((string)($done['guesses_json'] ?? '[]'), true);
                if (!is_array($guesses)) {
                    $guesses = [];
                }
                return [
                    'mode' => $mode,
                    'is_daily' => true,
                    'day' => $day,
                    'day_number' => cd_day_number($day),
                    'target_id' => $target['id'],
                    'crop_x' => $daily['crop_x'] ?? 50,
                    'crop_y' => $daily['crop_y'] ?? 35,
                    'guesses' => array_values(array_map('intval', $guesses)),
                    'hint_level' => (int)$done['used_hint'] > 0 ? 1 : 0,
                    'status' => $done['esito'] === 'vinto' ? 'won' : 'lost',
                    'godos_awarded' => (int)$done['godos_awarded'],
                    'persisted_done' => true,
                ];
            }
        }
    }

    // 2. Sessione in corso
    $sKey = cd_session_key($mode, $isDaily, $day);
    if (!isset($_SESSION['cripsumdle']) || !is_array($_SESSION['cripsumdle'])) {
        $_SESSION['cripsumdle'] = [];
    }

    $existing = $_SESSION['cripsumdle'][$sKey] ?? null;
    if (is_array($existing) && !$forceNew && isset($catalog[(int)($existing['target_id'] ?? 0)])) {
        return $existing;
    }

    // 3. Nuova partita
    if ($isDaily) {
        $daily = cd_daily_target($m, $day, $mode);
        if (!$daily) {
            return null;
        }
        $game = [
            'mode' => $mode,
            'is_daily' => true,
            'day' => $day,
            'day_number' => cd_day_number($day),
            'target_id' => $daily['character']['id'],
            'crop_x' => $daily['crop_x'],
            'crop_y' => $daily['crop_y'],
            'guesses' => [],
            'hint_level' => 0,
            'status' => 'playing',
            'godos_awarded' => 0,
            'persisted_done' => false,
        ];
    } else {
        $eligible = array_values(array_filter($catalog, static function (array $c) use ($mode): bool {
            return $mode === 'zoom' ? $c['local_img'] !== null : true;
        }));
        if (!$eligible) {
            $eligible = array_values($catalog);
        }
        $lastId = (int)($existing['target_id'] ?? 0);
        if (count($eligible) > 1 && $lastId > 0) {
            $eligible = array_values(array_filter($eligible, static fn (array $c): bool => $c['id'] !== $lastId));
        }
        $pick = $eligible[random_int(0, count($eligible) - 1)];
        $game = [
            'mode' => $mode,
            'is_daily' => false,
            'day' => null,
            'day_number' => null,
            'target_id' => $pick['id'],
            'crop_x' => random_int(32, 68),
            'crop_y' => random_int(22, 54),
            'guesses' => [],
            'hint_level' => 0,
            'status' => 'playing',
            'godos_awarded' => 0,
            'persisted_done' => false,
        ];
    }

    $_SESSION['cripsumdle'][$sKey] = $game;
    return $game;
}

function cd_save_session_game(array $game): void
{
    $day = (string)($game['day'] ?: cd_today());
    $sKey = cd_session_key((string)$game['mode'], (bool)$game['is_daily'], $day);
    if (!isset($_SESSION['cripsumdle']) || !is_array($_SESSION['cripsumdle'])) {
        $_SESSION['cripsumdle'] = [];
    }
    $_SESSION['cripsumdle'][$sKey] = $game;
}

function cd_compute_reward(array $game): int
{
    if (empty($game['is_daily']) || ($game['status'] ?? '') !== 'won') {
        return 0;
    }
    $tries = max(1, count($game['guesses'] ?? []));
    $usedHint = (int)($game['hint_level'] ?? 0) > 0;
    if (($game['mode'] ?? 'classic') === 'zoom') {
        $base = $tries <= 2 ? 40 : 25;
        return max(15, $base - ($usedHint ? 5 : 0));
    }
    $base = $tries <= 2 ? 60 : ($tries <= 4 ? 40 : 25);
    return max(15, $base - ($usedHint ? 10 : 0));
}

/**
 * Registra la partita finita su DB e accredita i Godos (atomico, zero doppi premi).
 */
function cd_record_finish(mysqli $m, int $userId, array &$game): int
{
    if (!cd_table_exists($m, CD_TABLE_GAMES)) {
        return 0;
    }
    if (!empty($game['persisted_done'])) {
        return (int)($game['godos_awarded'] ?? 0);
    }

    $reward = cd_compute_reward($game);
    $mode = (string)$game['mode'];
    $isDaily = !empty($game['is_daily']) ? 1 : 0;
    $day = $isDaily ? (string)$game['day'] : null;
    $pid = (int)$game['target_id'];
    $esito = ($game['status'] ?? '') === 'won' ? 'vinto' : 'perso';
    $tries = max(1, min(CD_MAX_GUESSES, count($game['guesses'] ?? [])));
    $usedHint = (int)($game['hint_level'] ?? 0) > 0 ? 1 : 0;
    $json = json_encode(array_values($game['guesses'] ?? []));

    $stmt = $m->prepare(
        'INSERT IGNORE INTO `' . CD_TABLE_GAMES . '`
         (utente_id, mode, is_daily, day, personaggio_id, esito, tentativi_usati, used_hint, godos_awarded, guesses_json)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('isisisiiis', $userId, $mode, $isDaily, $day, $pid, $esito, $tries, $usedHint, $reward, $json);
    $stmt->execute();
    $inserted = $stmt->affected_rows === 1;
    $stmt->close();

    $awarded = 0;
    if ($inserted && $reward > 0) {
        $up = $m->prepare('UPDATE utenti SET soldi = soldi + ? WHERE id = ?');
        if ($up) {
            $up->bind_param('ii', $reward, $userId);
            $up->execute();
            $up->close();
            $awarded = $reward;
        }
    }

    $game['godos_awarded'] = $awarded;
    $game['persisted_done'] = true;
    return $awarded;
}

/**
 * Calcola le statistiche utente + serie giornaliera attuale e migliore.
 */
function cd_user_stats(mysqli $m, int $userId): array
{
    $out = [
        'played' => 0,
        'won' => 0,
        'win_rate' => 0,
        'daily_streak' => 0,
        'best_daily_streak' => 0,
        'inf_streak' => 0,
        'distribution' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0],
        'today_done' => ['classic' => false, 'zoom' => false],
        'persisted' => cd_ready($m),
    ];

    if (!cd_table_exists($m, CD_TABLE_GAMES)) {
        return $out;
    }

    $today = cd_today();

    // Aggregati totali e distribuzione tentativi
    $stmt = $m->prepare(
        'SELECT mode, is_daily, day, esito, tentativi_usati
         FROM `' . CD_TABLE_GAMES . '`
         WHERE utente_id = ?
         ORDER BY id DESC
         LIMIT 1000'
    );
    if (!$stmt) {
        return $out;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result();

    $dailyWonDays = [];
    $infStreakDone = false;

    while ($r = $res->fetch_assoc()) {
        $out['played']++;
        $won = $r['esito'] === 'vinto';
        if ($won) {
            $out['won']++;
            $t = max(1, min(6, (int)$r['tentativi_usati']));
            $out['distribution'][$t]++;
        }
        if ((int)$r['is_daily'] === 1 && (string)$r['day'] === $today) {
            $mKey = $r['mode'] === 'zoom' ? 'zoom' : 'classic';
            $out['today_done'][$mKey] = true;
        }
        if ((int)$r['is_daily'] === 1 && $won && !empty($r['day'])) {
            $dailyWonDays[(string)$r['day']] = true;
        }
        if ((int)$r['is_daily'] === 0 && !$infStreakDone) {
            if ($won) {
                $out['inf_streak']++;
            } else {
                $infStreakDone = true;
            }
        }
    }
    $stmt->close();

    if ($out['played'] > 0) {
        $out['win_rate'] = (int)round(($out['won'] / $out['played']) * 100);
    }

    // Calcolo streak giornaliera (giorni consecutivi con almeno 1 sfida giornaliera vinta)
    if ($dailyWonDays) {
        $days = array_keys($dailyWonDays);
        sort($days); // ASC

        $best = 0;
        $run = 0;
        $prevTs = null;
        foreach ($days as $dStr) {
            $ts = strtotime($dStr . ' 12:00:00');
            if ($prevTs !== null && (int)round(($ts - $prevTs) / 86400) === 1) {
                $run++;
            } else {
                $run = 1;
            }
            if ($run > $best) {
                $best = $run;
            }
            $prevTs = $ts;
        }
        $out['best_daily_streak'] = $best;

        // Streak attuale: conta indietro da oggi (o da ieri se oggi non ha ancora giocato)
        $tz = new DateTimeZone('Europe/Rome');
        $cursor = new DateTimeImmutable($today . ' 12:00:00', $tz);
        if (!isset($dailyWonDays[$today])) {
            $cursor = $cursor->modify('-1 day');
        }
        $cur = 0;
        while (isset($dailyWonDays[$cursor->format('Y-m-d')])) {
            $cur++;
            $cursor = $cursor->modify('-1 day');
        }
        $out['daily_streak'] = $cur;
    }

    return $out;
}

/**
 * Classifica «Chi l'ha risolto oggi» con cosmetici Shop Godos.
 */
function cd_today_board(mysqli $m, string $day, string $mode, int $limit = 15): array
{
    if (!cd_table_exists($m, CD_TABLE_GAMES)) {
        return ['count' => 0, 'rows' => []];
    }

    $cntStmt = $m->prepare(
        "SELECT COUNT(*) FROM `" . CD_TABLE_GAMES . "` g
         JOIN utenti u ON u.id = g.utente_id
         WHERE g.is_daily = 1 AND g.day = ? AND g.mode = ? AND g.esito = 'vinto'
           AND COALESCE(u.isBannato, 0) = 0"
    );
    $total = 0;
    if ($cntStmt) {
        $cntStmt->bind_param('ss', $day, $mode);
        $cntStmt->execute();
        $total = (int)($cntStmt->get_result()->fetch_row()[0] ?? 0);
        $cntStmt->close();
    }

    $stmt = $m->prepare(
        "SELECT g.utente_id AS id, u.username, COALESCE(u.is_premium, 0) AS is_premium,
                g.tentativi_usati AS tries, g.used_hint, g.creato_il
         FROM `" . CD_TABLE_GAMES . "` g
         JOIN utenti u ON u.id = g.utente_id
         WHERE g.is_daily = 1 AND g.day = ? AND g.mode = ? AND g.esito = 'vinto'
           AND COALESCE(u.isBannato, 0) = 0
         ORDER BY g.tentativi_usati ASC, g.used_hint ASC, g.creato_il ASC
         LIMIT ?"
    );
    if (!$stmt) {
        return ['count' => $total, 'rows' => []];
    }
    $stmt->bind_param('ssi', $day, $mode, $limit);
    $stmt->execute();
    $res = $stmt->get_result();

    $rows = [];
    $pos = 1;
    while ($r = $res->fetch_assoc()) {
        $uid = (int)$r['id'];
        $rows[] = [
            'position' => $pos++,
            'id' => $uid,
            'username' => (string)$r['username'],
            'avatar' => '/includes/get_pfp.php?id=' . $uid . '&size=96',
            'is_premium' => (int)$r['is_premium'] === 1,
            'tries' => (int)$r['tries'],
            'pure' => (int)$r['used_hint'] === 0,
        ];
    }
    $stmt->close();

    if ($rows) {
        $cosm = cosm_public_renders($m, array_column($rows, 'id'), COSM_KEYS_ROW);
        foreach ($rows as &$row) {
            if (isset($cosm[$row['id']])) {
                $row['cosm'] = $cosm[$row['id']];
            }
        }
        unset($row);
    }

    return ['count' => $total, 'rows' => $rows];
}

/**
 * Costruisce il testo emoji condivisibile (server-verified!).
 */
function cd_share_text(array $game, array $catalog, string $lang, int $streak = 0): string
{
    $isEn = $lang === 'en';
    $target = $catalog[(int)$game['target_id']] ?? null;
    if (!$target) {
        return '';
    }
    $modeLabel = ($game['mode'] ?? 'classic') === 'zoom' ? 'Zoom' : ($isEn ? 'Classic' : 'Classico');
    $tries = count($game['guesses'] ?? []);
    $score = ($game['status'] ?? '') === 'won' ? "{$tries}/" . CD_MAX_GUESSES : 'X/' . CD_MAX_GUESSES;
    $header = !empty($game['is_daily'])
        ? "Cripsumdle #{$game['day_number']} ({$modeLabel}) — {$score}"
        : "Cripsumdle {$modeLabel} — {$score}";
    if ($streak >= 2 && !empty($game['is_daily'])) {
        $header .= $isEn ? " · 🔥 {$streak}d" : " · 🔥 Serie {$streak}";
    }
    if (($game['status'] ?? '') === 'won' && (int)($game['hint_level'] ?? 0) === 0) {
        $header .= $isEn ? ' · Pure' : ' · Puro';
    }

    $lines = [$header];
    if (($game['mode'] ?? 'classic') === 'zoom') {
        $squares = [];
        foreach ($game['guesses'] ?? [] as $gid) {
            $squares[] = ((int)$gid === $target['id']) ? '🟩' : '🟥';
        }
        $lines[] = implode('', $squares);
    } else {
        $emojiOf = static fn (string $st): string => $st === 'exact' ? '🟩' : ($st === 'close' ? '🟨' : '🟥');
        foreach ($game['guesses'] ?? [] as $gid) {
            $g = $catalog[(int)$gid] ?? null;
            if (!$g) {
                continue;
            }
            $cmp = cd_compare_guess($g, $target, $lang);
            $c = $cmp['clues'];
            $lines[] = $emojiOf($c['rarity']['status'])
                . $emojiOf($c['category']['status'])
                . $emojiOf($c['role']['status'])
                . $emojiOf($c['origin']['status'])
                . $emojiOf($c['catalog_id']['status']);
        }
    }
    $lines[] = 'https://cripsum.com/' . ($isEn ? 'en' : 'it') . '/cripsumdle';
    return implode("\n", $lines);
}

/**
 * Payload pubblico sicuro dello stato di gioco (rivela target SOLO a partita finita!).
 */
function cd_public_state(mysqli $m, array $game, string $lang, array $stats): array
{
    $catalog = cd_catalog($m);
    $target = $catalog[(int)$game['target_id']] ?? null;
    $finished = ($game['status'] ?? 'playing') !== 'playing';
    $isEn = $lang === 'en';

    $guessRows = [];
    if ($target) {
        foreach ($game['guesses'] ?? [] as $gid) {
            $g = $catalog[(int)$gid] ?? null;
            if ($g) {
                $guessRows[] = cd_compare_guess($g, $target, $lang);
            }
        }
    }

    $step = count($game['guesses'] ?? []);
    $zoomLevel = $finished
        ? 1.0
        : (CD_ZOOM_LEVELS[min($step, count(CD_ZOOM_LEVELS) - 1)] ?? 1.05);

    $out = [
        'mode' => $game['mode'],
        'is_daily' => (bool)$game['is_daily'],
        'day' => $game['day'],
        'day_number' => $game['day_number'],
        'next_reset_ts' => cd_next_reset_ts(),
        'status' => $game['status'],
        'max_guesses' => CD_MAX_GUESSES,
        'guesses' => $guessRows,
        'guessed_ids' => array_values(array_map('intval', $game['guesses'] ?? [])),
        'hint_level' => (int)($game['hint_level'] ?? 0),
        'hints' => $target ? cd_hint_payload($target, (int)($game['hint_level'] ?? 0), $lang) : [],
        'can_hint_1' => !$finished && $step >= 3 && (int)($game['hint_level'] ?? 0) < 1,
        'can_hint_2' => !$finished && $step >= 5 && (int)($game['hint_level'] ?? 0) < 2,
        'zoom_url' => $game['mode'] === 'zoom'
            ? '/api/cripsumdle/zoom.php?daily=' . ($game['is_daily'] ? '1' : '0') . '&step=' . $step . '&fin=' . ($finished ? '1' : '0') . '&v=' . md5($game['target_id'] . ':' . $step . ':' . ($finished ? 1 : 0))
            : null,
        'zoom_pct' => (int)round($zoomLevel * 100),
        'godos_awarded' => (int)($game['godos_awarded'] ?? 0),
        'share_text' => $finished ? cd_share_text($game, $catalog, $lang, (int)($stats['daily_streak'] ?? 0)) : '',
        'answer' => ($finished && $target) ? [
            'id' => $target['id'],
            'name' => $target['name'],
            'img' => $target['img_url'],
            'audio' => $target['audio_url'],
            'rarity' => $target['rarity'],
            'rarity_label' => $isEn ? $target['rarity_en'] : $target['rarity_it'],
            'rarity_color' => $target['rarity_color'],
            'category' => $target['category'],
            'category_color' => $target['category_color'],
            'role' => $target['role'],
            'limited' => $target['limited'],
            'unique_kit' => $target['unique_kit'],
            'traits' => $isEn ? ($target['traits_en'] ?: $target['traits_it']) : ($target['traits_it'] ?: $target['traits_en']),
        ] : null,
    ];

    return $out;
}
