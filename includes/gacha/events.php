<?php

/**
 * Eventi live delle lootbox («admin abuse»).
 *
 * Un evento e' una finestra di tempo con dei buff, lanciata dal pannello
 * (subito o a un'ora): probabilita' per rarita', rarita' basse tolte,
 * rate-up su un personaggio o una categoria, sconto o costo fisso, pull
 * gratis a testa, pity piu' veloce, 50/50 sempre vinto, frammenti bonus sui
 * doppioni, cashback in Godos. Vale per tutti, per un banner o per un
 * utente solo (la «Benedizione»).
 *
 * Il motore (engine.php) chiede qui i buff del banner che sta pullando e li
 * applica in tre punti: pesi delle rarita', pesi dentro la rarita', costo.
 * Senza eventi le funzioni restituiscono quello che ricevono: il gacha va
 * esattamente come prima.
 *
 * Le tabelle si creano da sole al primo uso (CREATE TABLE IF NOT EXISTS);
 * la stessa SQL sta in migrations/2026_12_04_gacha_eventi_live.sql. Se il
 * database non lascia crearle, gli eventi restano spenti e basta.
 *
 * Le date si scrivono e si confrontano con l'orologio di PHP, come quelle
 * dei banner.
 */

require_once __DIR__ . '/banners.php';
require_once __DIR__ . '/events_rt.php';

const GACHA_EVENT_MIN_SECONDS = 60;
const GACHA_EVENT_MAX_SECONDS = 1209600;   // 14 giorni
const GACHA_EVENT_MULT_CAP = 100.0;        // tetto dei moltiplicatori, anche sommando eventi
const GACHA_EVENT_RATEUP_CAP = 20.0;
const GACHA_EVENT_RARE_TIER = 6;           // Segreto e The One: i «drop rari» dello storico

/* ── Temi e preset ────────────────────────────────────────────────────── */

function gacha_event_themes(): array
{
    return [
        'chaos_red' => ['label' => 'Chaos red', 'color' => '#ff3b30', 'ink' => '#ffffff'],
        'glitch_purple' => ['label' => 'Glitch purple', 'color' => '#b26bff', 'ink' => '#14061f'],
        'gold_fever' => ['label' => 'Gold fever', 'color' => '#ffc53d', 'ink' => '#1d1400'],
        'neon_cyan' => ['label' => 'Neon cyan', 'color' => '#22e5ff', 'ink' => '#00262c'],
    ];
}

/** I lanci rapidi del pannello. */
function gacha_event_presets(): array
{
    return [
        'pioggia_segreti' => [
            'name' => 'Pioggia di Segreti', 'name_en' => 'Secret Rain',
            'message' => 'Per un quarto d\'ora i Segreti escono tre volte più spesso.',
            'message_en' => 'For fifteen minutes Secrets drop three times as often.',
            'theme' => 'glitch_purple', 'minutes' => 15,
            'buffs' => ['rarita' => ['segreto' => 3, 'theone' => 2]],
        ],
        'happy_hour' => [
            'name' => 'Happy Hour -50%', 'name_en' => 'Happy Hour -50%',
            'message' => 'Mezz\'ora a metà prezzo su ogni pull.',
            'message_en' => 'Half price on every pull for thirty minutes.',
            'theme' => 'gold_fever', 'minutes' => 30,
            'buffs' => ['costo' => ['sconto' => 50]],
        ],
        'the_one_fever' => [
            'name' => 'The One Fever', 'name_en' => 'The One Fever',
            'message' => 'Dieci minuti per trovarlo. Se esce, è il rate-up.',
            'message_en' => 'Ten minutes to find it. If it drops, it\'s the rate-up.',
            'theme' => 'neon_cyan', 'minutes' => 10,
            'buffs' => ['rarita' => ['theone' => 50], 'pity' => ['garantito_5050' => true]],
        ],
        'caos_totale' => [
            'name' => 'Caos Totale', 'name_en' => 'Total Chaos',
            'message' => 'Cinque minuti di follia: niente Comuni, Segreti ×3 e pity doppio.',
            'message_en' => 'Five minutes of madness: no Commons, Secrets ×3 and double pity.',
            'theme' => 'chaos_red', 'minutes' => 5,
            'buffs' => [
                'rarita' => ['leggendario' => 2, 'segreto' => 3, 'theone' => 5],
                'escludi' => ['comune'],
                'pity' => ['passo' => 2, 'garantito_5050' => true],
                'frammenti' => 2,
                'costo' => ['sconto' => 25],
            ],
        ],
    ];
}

/* ── Tabelle ──────────────────────────────────────────────────────────── */

/** La stessa SQL della migration. */
function gacha_events_tables_sql(): array
{
    return [
        "CREATE TABLE IF NOT EXISTS `gacha_live_events` (
            `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
            `name` varchar(80) NOT NULL,
            `name_en` varchar(80) DEFAULT NULL,
            `message` varchar(280) DEFAULT NULL,
            `message_en` varchar(280) DEFAULT NULL,
            `image` varchar(255) DEFAULT NULL,
            `theme` enum('chaos_red','glitch_purple','gold_fever','neon_cyan') NOT NULL DEFAULT 'chaos_red',
            `scope` enum('all','banner','user') NOT NULL DEFAULT 'all',
            `target_banner` varchar(20) DEFAULT NULL,
            `target_user_id` int(11) DEFAULT NULL,
            `buffs` longtext NOT NULL,
            `preset` varchar(40) DEFAULT NULL,
            `starts_at` datetime NOT NULL,
            `ends_at` datetime NOT NULL,
            `active` tinyint(1) NOT NULL DEFAULT 1,
            `discord` tinyint(1) NOT NULL DEFAULT 0,
            `announced_at` datetime DEFAULT NULL,
            `stopped_at` datetime DEFAULT NULL,
            `stopped_by` int(11) DEFAULT NULL,
            `created_by` int(11) DEFAULT NULL,
            `created_at` datetime NOT NULL DEFAULT current_timestamp(),
            `pulls_count` int(10) unsigned NOT NULL DEFAULT 0,
            `rare_drops_count` int(10) unsigned NOT NULL DEFAULT 0,
            `godos_spent` int(10) unsigned NOT NULL DEFAULT 0,
            `godos_saved` int(10) unsigned NOT NULL DEFAULT 0,
            `free_pulls_used` int(10) unsigned NOT NULL DEFAULT 0,
            `players_count` int(10) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY (`id`),
            KEY `idx_gle_live` (`active`, `starts_at`, `ends_at`),
            KEY `idx_gle_user` (`scope`, `target_user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `gacha_live_event_users` (
            `event_id` int(10) unsigned NOT NULL,
            `utente_id` int(11) NOT NULL,
            `pulls` int(10) unsigned NOT NULL DEFAULT 0,
            `free_used` int(10) unsigned NOT NULL DEFAULT 0,
            `rare_drops` int(10) unsigned NOT NULL DEFAULT 0,
            `godos_saved` int(10) unsigned NOT NULL DEFAULT 0,
            `cashback` int(10) unsigned NOT NULL DEFAULT 0,
            `frammenti_bonus` int(10) unsigned NOT NULL DEFAULT 0,
            `first_pull_at` datetime DEFAULT NULL,
            `last_pull_at` datetime DEFAULT NULL,
            PRIMARY KEY (`event_id`, `utente_id`),
            KEY `idx_gleu_user` (`utente_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
}

/** Le tabelle ci sono (o sono appena state create)? */
function gacha_events_ready(mysqli $mysqli): bool
{
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }
    if (gacha_has_table($mysqli, 'gacha_live_events') && gacha_has_table($mysqli, 'gacha_live_event_users')) {
        return $ready = true;
    }
    try {
        foreach (gacha_events_tables_sql() as $sql) {
            if (!$mysqli->query($sql)) {
                error_log('[gacha eventi] tabella non creata: ' . $mysqli->error);
                return $ready = false;
            }
        }
        return $ready = true;
    } catch (Throwable $e) {
        error_log('[gacha eventi] tabella non creata: ' . $e->getMessage());
        return $ready = false;
    }
}

/* ── Buff: forma, validazione, somma ──────────────────────────────────── */

function gacha_event_empty_buffs(): array
{
    return [
        'rarita' => [],
        'escludi' => [],
        'rateup' => ['personaggi' => [], 'categoria' => null],
        'costo' => ['sconto' => 0, 'fisso' => null, 'gratis' => 0],
        'pity' => ['passo' => 1, 'garantito_5050' => false],
        'frammenti' => 1,
        'cashback' => 0,
    ];
}

/** Numero tra due limiti; null se non e' un numero. */
function gacha_event_clamp($value, float $min, float $max): ?float
{
    if (is_bool($value) || !is_numeric($value)) {
        return null;
    }
    return max($min, min($max, (float)$value));
}

/**
 * Porta i buff (dal form o dal database) nella forma unica, dentro i
 * limiti. Quello che non si capisce si scarta: il risultato e' sempre
 * applicabile.
 */
function gacha_event_normalize_buffs($raw): array
{
    if (is_string($raw)) {
        $raw = json_decode($raw, true);
    }
    $raw = is_array($raw) ? $raw : [];
    $out = gacha_event_empty_buffs();

    foreach ((array)($raw['rarita'] ?? []) as $key => $x) {
        $key = gacha_rarity_key((string)$key);
        $x = gacha_event_clamp($x, 0.1, GACHA_EVENT_MULT_CAP);
        if ($key === '' || $x === null || abs($x - 1.0) < 0.0001) {
            continue;
        }
        $out['rarita'][$key] = round($x, 3);
    }

    foreach ((array)($raw['escludi'] ?? []) as $key) {
        $key = gacha_rarity_key(is_scalar($key) ? (string)$key : '');
        if (in_array($key, ['comune', 'raro'], true) && !in_array($key, $out['escludi'], true)) {
            $out['escludi'][] = $key;
        }
    }

    $rateup = (array)($raw['rateup'] ?? []);
    $seen = [];
    foreach ((array)($rateup['personaggi'] ?? []) as $entry) {
        $id = (int)($entry['id'] ?? 0);
        $x = gacha_event_clamp($entry['x'] ?? null, 1.0, GACHA_EVENT_RATEUP_CAP);
        if ($id <= 0 || $x === null || $x <= 1.0 || isset($seen[$id]) || count($seen) >= 10) {
            continue;
        }
        $seen[$id] = true;
        $out['rateup']['personaggi'][] = ['id' => $id, 'x' => round($x, 2)];
    }
    $cat = (array)($rateup['categoria'] ?? []);
    $catName = trim((string)($cat['nome'] ?? ''));
    $catX = gacha_event_clamp($cat['x'] ?? null, 1.0, GACHA_EVENT_RATEUP_CAP);
    if ($catName !== '' && $catX !== null && $catX > 1.0) {
        $out['rateup']['categoria'] = ['nome' => mb_substr($catName, 0, 100, 'UTF-8'), 'x' => round($catX, 2)];
    }

    $cost = (array)($raw['costo'] ?? []);
    $out['costo']['sconto'] = (int)round(gacha_event_clamp($cost['sconto'] ?? 0, 0, 100) ?? 0);
    $fixed = $cost['fisso'] ?? null;
    $out['costo']['fisso'] = ($fixed === null || $fixed === '') ? null : (int)round(gacha_event_clamp($fixed, 0, 100000) ?? 0);
    $out['costo']['gratis'] = (int)round(gacha_event_clamp($cost['gratis'] ?? 0, 0, 100) ?? 0);

    $pity = (array)($raw['pity'] ?? []);
    $out['pity']['passo'] = (int)round(gacha_event_clamp($pity['passo'] ?? 1, 1, 5) ?? 1);
    $out['pity']['garantito_5050'] = filter_var($pity['garantito_5050'] ?? false, FILTER_VALIDATE_BOOLEAN);

    $out['frammenti'] = (int)round(gacha_event_clamp($raw['frammenti'] ?? 1, 1, 10) ?? 1);
    $out['cashback'] = (int)round(gacha_event_clamp($raw['cashback'] ?? 0, 0, 100) ?? 0);

    return $out;
}

/** L'evento cambia qualcosa? (Un evento senza buff non si lancia.) */
function gacha_event_has_buffs(array $b): bool
{
    return $b['rarita'] || $b['escludi'] || $b['rateup']['personaggi'] || $b['rateup']['categoria']
        || $b['costo']['sconto'] > 0 || $b['costo']['fisso'] !== null || $b['costo']['gratis'] > 0
        || $b['pity']['passo'] > 1 || $b['pity']['garantito_5050'] || $b['frammenti'] > 1 || $b['cashback'] > 0;
}

/** Nessun evento: il motore non cambia niente. */
function gacha_event_none(): array
{
    return [
        'active' => false, 'ids' => [], 'names' => [],
        'rarita' => [], 'escludi' => [], 'rateup_char' => [], 'rateup_cat' => [],
        'sconto' => 0, 'fisso' => null, 'gratis' => [],
        'passo' => 1, 'garantito_5050' => false, 'frammenti' => 1, 'cashback' => 0,
        'cost_ids' => [], 'cashback_ids' => [], 'frammenti_ids' => [],
    ];
}

/**
 * Somma i buff di piu' eventi in corso sullo stesso banner. I moltiplicatori
 * si moltiplicano (con il tetto), le esclusioni si sommano; per sconto,
 * costo fisso, passo del pity, frammenti e cashback vince il piu' generoso;
 * il 50/50 garantito vale se c'e' in uno; le pull gratis restano per evento.
 */
function gacha_event_combine(array $events): array
{
    $out = gacha_event_none();
    foreach ($events as $event) {
        $b = $event['buffs'] ?? gacha_event_empty_buffs();
        $id = (int)($event['id'] ?? 0);
        $out['active'] = true;
        $out['ids'][] = $id;
        $out['names'][$id] = (string)($event['name'] ?? '');

        foreach ($b['rarita'] as $key => $x) {
            $out['rarita'][$key] = min(GACHA_EVENT_MULT_CAP, ($out['rarita'][$key] ?? 1.0) * (float)$x);
        }
        foreach ($b['escludi'] as $key) {
            if (!in_array($key, $out['escludi'], true)) {
                $out['escludi'][] = $key;
            }
        }
        foreach ($b['rateup']['personaggi'] as $entry) {
            $out['rateup_char'][$entry['id']] = min(GACHA_EVENT_MULT_CAP, ($out['rateup_char'][$entry['id']] ?? 1.0) * (float)$entry['x']);
        }
        if ($b['rateup']['categoria']) {
            $cat = mb_strtolower($b['rateup']['categoria']['nome'], 'UTF-8');
            $out['rateup_cat'][$cat] = min(GACHA_EVENT_MULT_CAP, ($out['rateup_cat'][$cat] ?? 1.0) * (float)$b['rateup']['categoria']['x']);
        }

        $c = $b['costo'];
        $out['sconto'] = max($out['sconto'], (int)$c['sconto']);
        if ($c['fisso'] !== null) {
            $out['fisso'] = $out['fisso'] === null ? (int)$c['fisso'] : min($out['fisso'], (int)$c['fisso']);
        }
        if ($c['gratis'] > 0) {
            $out['gratis'][$id] = (int)$c['gratis'];
        }
        if ($c['sconto'] > 0 || $c['fisso'] !== null || $c['gratis'] > 0) {
            $out['cost_ids'][] = $id;
        }

        $out['passo'] = max($out['passo'], (int)$b['pity']['passo']);
        $out['garantito_5050'] = $out['garantito_5050'] || $b['pity']['garantito_5050'];
        $out['frammenti'] = max($out['frammenti'], (int)$b['frammenti']);
        if ($b['frammenti'] > 1) {
            $out['frammenti_ids'][] = $id;
        }
        $out['cashback'] = max($out['cashback'], (int)$b['cashback']);
        if ($b['cashback'] > 0) {
            $out['cashback_ids'][] = $id;
        }
    }
    return $out;
}

/* ── I tre punti in cui l'evento tocca il motore ──────────────────────── */

/**
 * Pesi delle rarita' con l'evento: moltiplicatori, poi esclusioni. Le
 * rarita' che restano si ridividono il 100% da sole, perche' l'estrazione e'
 * proporzionale ai pesi. Se l'esclusione togliesse tutto, non si esclude.
 */
function gacha_event_apply_weights(array $weights, array $buff): array
{
    if (empty($buff['active'])) {
        return $weights;
    }
    foreach ($buff['rarita'] as $key => $x) {
        if (isset($weights[$key])) {
            $weights[$key] *= (float)$x;
        }
    }
    $kept = $weights;
    foreach ($buff['escludi'] as $key) {
        if (isset($kept[$key])) {
            $kept[$key] = 0.0;
        }
    }
    return array_sum($kept) > 0 ? $kept : $weights;
}

/**
 * Pesi dei personaggi dentro la loro rarita': rate-up su un personaggio o
 * su una categoria. Vale solo per chi e' gia' nel pool del banner.
 */
function gacha_event_apply_pool(array $pool, array $buff, array $chars): array
{
    if (empty($buff['active']) || (!$buff['rateup_char'] && !$buff['rateup_cat'])) {
        return $pool;
    }
    foreach ($pool as $rarity => $entries) {
        foreach ($entries as $i => $entry) {
            $x = (float)($buff['rateup_char'][$entry['id']] ?? 1.0);
            $cat = $chars[$entry['id']]['categoria'] ?? null;
            if ($cat !== null && $buff['rateup_cat']) {
                $x *= (float)($buff['rateup_cat'][mb_strtolower((string)$cat, 'UTF-8')] ?? 1.0);
            }
            if (abs($x - 1.0) > 0.0001) {
                $pool[$rarity][$i]['peso'] = (float)$entry['peso'] * $x;
                $pool[$rarity][$i]['evento'] = $x;
            }
        }
    }
    return $pool;
}

/** Costo di una pull con l'evento: sconto, o costo fisso se e' piu' basso. */
function gacha_event_unit_cost(int $base, array $buff): int
{
    if (empty($buff['active']) || $base <= 0) {
        return $base;
    }
    $cost = $base;
    if ($buff['sconto'] > 0) {
        $cost = (int)round($base * (100 - $buff['sconto']) / 100);
    }
    if ($buff['fisso'] !== null) {
        $cost = min($cost, (int)$buff['fisso']);
    }
    return max(0, $cost);
}

/**
 * Il contatore del pity dopo una pull che non ha preso la soglia. Con il
 * passo normale e' +1 come sempre; con un passo piu' lungo non scavalca
 * l'hard pity: si ferma alla pull prima, cosi' la prossima e' garantita.
 */
function gacha_event_pity_after(int $counter, int $step, int $hard): int
{
    if ($step <= 1) {
        return $counter + 1;
    }
    return max($counter + 1, min($hard - 1, $counter + $step));
}

/**
 * Il numero della pull garantita dall'hard pity, partendo da zero, con il
 * passo dell'evento (80 con passo 2: la 41ª).
 */
function gacha_event_hard_pulls(int $hard, int $step): int
{
    if ($step <= 1) {
        return $hard;
    }
    return (int)ceil(($hard - 1) / $step) + 1;
}

/** I frammenti bonus di un doppione pescato durante l'evento. */
function gacha_event_fragment_bonus(string $rarity, array $buff): int
{
    if (empty($buff['active']) || $buff['frammenti'] <= 1) {
        return 0;
    }
    return (int)(gacha_frammenti_valori()[$rarity] ?? 0) * ($buff['frammenti'] - 1);
}

/** Cashback in Godos (solo sui Godos spesi: sulle Shards sarebbe un cambio). */
function gacha_event_cashback(int $godosSpent, array $buff): int
{
    if (empty($buff['active']) || $buff['cashback'] <= 0 || $godosSpent <= 0) {
        return 0;
    }
    return (int)floor($godosSpent * $buff['cashback'] / 100);
}

/* ── Lettura ──────────────────────────────────────────────────────────── */

function gacha_event_row(array $row): array
{
    $text = static fn($v) => ($v === null || trim((string)$v) === '') ? null : trim((string)$v);
    $themes = gacha_event_themes();
    return [
        'id' => (int)$row['id'],
        'name' => (string)$row['name'],
        'name_en' => $text($row['name_en'] ?? null),
        'message' => $text($row['message'] ?? null),
        'message_en' => $text($row['message_en'] ?? null),
        'image' => $text($row['image'] ?? null),
        'theme' => isset($themes[$row['theme'] ?? '']) ? $row['theme'] : 'chaos_red',
        'scope' => in_array($row['scope'] ?? '', ['all', 'banner', 'user'], true) ? $row['scope'] : 'all',
        'target_banner' => $text($row['target_banner'] ?? null),
        'target_user_id' => isset($row['target_user_id']) && (int)$row['target_user_id'] > 0 ? (int)$row['target_user_id'] : null,
        'buffs' => gacha_event_normalize_buffs($row['buffs'] ?? []),
        'preset' => $text($row['preset'] ?? null),
        'starts_at' => (string)$row['starts_at'],
        'ends_at' => (string)$row['ends_at'],
        'start_ts' => (int)strtotime((string)$row['starts_at']),
        'end_ts' => (int)strtotime((string)$row['ends_at']),
        'active' => (int)($row['active'] ?? 0) === 1,
        'discord' => (int)($row['discord'] ?? 0) === 1,
        'announced_at' => $text($row['announced_at'] ?? null),
        'stopped_at' => $text($row['stopped_at'] ?? null),
        'stopped_by' => isset($row['stopped_by']) ? (int)$row['stopped_by'] ?: null : null,
        'created_by' => isset($row['created_by']) ? (int)$row['created_by'] ?: null : null,
        'created_at' => (string)($row['created_at'] ?? ''),
        'pulls_count' => (int)($row['pulls_count'] ?? 0),
        'rare_drops_count' => (int)($row['rare_drops_count'] ?? 0),
        'godos_spent' => (int)($row['godos_spent'] ?? 0),
        'godos_saved' => (int)($row['godos_saved'] ?? 0),
        'free_pulls_used' => (int)($row['free_pulls_used'] ?? 0),
        'players_count' => (int)($row['players_count'] ?? 0),
    ];
}

/** Stato di un evento: programmato | in_corso | concluso | fermato. */
function gacha_event_status(array $event, ?int $now = null): string
{
    $now ??= time();
    if (!$event['active']) {
        return $event['stopped_at'] !== null && strtotime($event['stopped_at']) >= $event['start_ts'] ? 'fermato' : 'annullato';
    }
    if ($event['start_ts'] > $now) {
        return 'programmato';
    }
    return $event['end_ts'] > $now ? 'in_corso' : 'concluso';
}

/** Gli eventi in corso adesso (una query, una volta per richiesta). */
function gacha_events_live(mysqli $mysqli, bool $refresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$refresh) {
        return $cache;
    }
    if (!gacha_events_ready($mysqli)) {
        return $cache = [];
    }

    $out = [];
    try {
        $now = date('Y-m-d H:i:s');
        $stmt = $mysqli->prepare('SELECT * FROM gacha_live_events WHERE active = 1 AND starts_at <= ? AND ends_at > ? ORDER BY starts_at ASC, id ASC LIMIT 50');
        $stmt->bind_param('ss', $now, $now);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $out[] = gacha_event_row($row);
        }
        $stmt->close();
    } catch (Throwable $e) {
        error_log('[gacha eventi] lettura: ' . $e->getMessage());
        $out = [];
    }
    return $cache = $out;
}

/** L'evento vale per questo banner e questo utente? (banner null = qualsiasi) */
function gacha_event_applies(array $event, ?array $banner, int $userId): bool
{
    $matchesBanner = static function () use ($event, $banner): bool {
        if ($event['target_banner'] === null || $banner === null) {
            return true;
        }
        return $event['target_banner'] === (string)$banner['key']
            || ($banner['id'] !== null && $event['target_banner'] === (string)$banner['id']);
    };

    switch ($event['scope']) {
        case 'banner':
            return $event['target_banner'] !== null && $matchesBanner();
        case 'user':
            return $userId > 0 && $event['target_user_id'] === $userId && $matchesBanner();
        default:
            return true;
    }
}

/** Gli eventi in corso che valgono per una pull di questo utente su questo banner. */
function gacha_events_for(mysqli $mysqli, array $banner, int $userId): array
{
    return array_values(array_filter(gacha_events_live($mysqli), static fn($e) => gacha_event_applies($e, $banner, $userId)));
}

/** Le righe personali di un utente per alcuni eventi (pull gratis usate...). */
function gacha_event_user_rows(mysqli $mysqli, int $userId, array $eventIds, bool $forUpdate = false): array
{
    $eventIds = array_values(array_unique(array_filter(array_map('intval', $eventIds))));
    if (!$eventIds || $userId <= 0 || !gacha_events_ready($mysqli)) {
        return [];
    }
    $place = implode(',', array_fill(0, count($eventIds), '?'));
    $stmt = $mysqli->prepare("SELECT * FROM gacha_live_event_users WHERE utente_id = ? AND event_id IN ($place)" . ($forUpdate ? ' FOR UPDATE' : ''));
    $types = 'i' . str_repeat('i', count($eventIds));
    $params = array_merge([$userId], $eventIds);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $out = [];
    while ($row = $res->fetch_assoc()) {
        $out[(int)$row['event_id']] = $row;
    }
    $stmt->close();
    return $out;
}

/** Pull gratis dell'evento che restano all'utente, per evento. */
function gacha_event_free_left(array $buff, array $userRows): array
{
    $left = [];
    foreach ($buff['gratis'] ?? [] as $eventId => $max) {
        $used = (int)($userRows[$eventId]['free_used'] ?? 0);
        $left[$eventId] = max(0, (int)$max - $used);
    }
    return $left;
}

/** Ripartisce N pull gratis fra gli eventi, nell'ordine in cui sono partiti. */
function gacha_event_free_allocate(array $left, int $count): array
{
    $alloc = [];
    foreach ($left as $eventId => $n) {
        if ($count <= 0) {
            break;
        }
        $take = min($count, (int)$n);
        if ($take > 0) {
            $alloc[$eventId] = $take;
            $count -= $take;
        }
    }
    return $alloc;
}

/* ── Scrittura dopo una pull ──────────────────────────────────────────── */

/**
 * Righe personali dell'utente per gli eventi della pull. Va chiamata dentro
 * la transazione della pull (dopo il lock su `utenti`): le pull gratis usate
 * si contano qui, quindi due richieste insieme non ne regalano una in piu'.
 * Restituisce gli id degli eventi in cui l'utente entra per la prima volta.
 */
function gacha_event_record_user(mysqli $mysqli, int $userId, array $buff, array $stats): array
{
    if (empty($buff['active']) || !gacha_events_ready($mysqli)) {
        return [];
    }
    $now = date('Y-m-d H:i:s');
    $stmt = $mysqli->prepare(
        'INSERT INTO gacha_live_event_users (event_id, utente_id, pulls, free_used, rare_drops, godos_saved, cashback, frammenti_bonus, first_pull_at, last_pull_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE pulls = pulls + VALUES(pulls), free_used = free_used + VALUES(free_used),
            rare_drops = rare_drops + VALUES(rare_drops), godos_saved = godos_saved + VALUES(godos_saved),
            cashback = cashback + VALUES(cashback), frammenti_bonus = frammenti_bonus + VALUES(frammenti_bonus),
            last_pull_at = VALUES(last_pull_at)'
    );
    $new = [];
    foreach ($buff['ids'] as $eventId) {
        $pulls = (int)$stats['pulls'];
        $free = (int)($stats['free'][$eventId] ?? 0);
        $rare = (int)$stats['rare'];
        $saved = in_array($eventId, $buff['cost_ids'], true) ? (int)$stats['saved'] : 0;
        $cashback = in_array($eventId, $buff['cashback_ids'], true) ? (int)$stats['cashback'] : 0;
        $frags = in_array($eventId, $buff['frammenti_ids'], true) ? (int)$stats['frammenti'] : 0;
        $stmt->bind_param('iiiiiiiiss', $eventId, $userId, $pulls, $free, $rare, $saved, $cashback, $frags, $now, $now);
        if (!$stmt->execute()) {
            throw new RuntimeException('Query evento utente fallita: ' . $stmt->error);
        }
        if ($stmt->affected_rows === 1) {
            $new[] = $eventId;
        }
    }
    $stmt->close();
    return $new;
}

/** Totali dello storico, dopo il commit (non blocca mai la pull). */
function gacha_event_record_totals(mysqli $mysqli, array $buff, array $stats, array $newPlayers): void
{
    if (empty($buff['active'])) {
        return;
    }
    try {
        $stmt = $mysqli->prepare(
            'UPDATE gacha_live_events SET pulls_count = pulls_count + ?, rare_drops_count = rare_drops_count + ?,
                godos_spent = godos_spent + ?, godos_saved = godos_saved + ?, free_pulls_used = free_pulls_used + ?,
                players_count = players_count + ?
             WHERE id = ?'
        );
        foreach ($buff['ids'] as $eventId) {
            $pulls = (int)$stats['pulls'];
            $rare = (int)$stats['rare'];
            $spent = (int)$stats['spent'];
            $saved = in_array($eventId, $buff['cost_ids'], true) ? (int)$stats['saved'] : 0;
            $free = (int)($stats['free'][$eventId] ?? 0);
            $player = in_array($eventId, $newPlayers, true) ? 1 : 0;
            $stmt->bind_param('iiiiiii', $pulls, $rare, $spent, $saved, $free, $player, $eventId);
            $stmt->execute();
        }
        $stmt->close();
    } catch (Throwable $e) {
        error_log('[gacha eventi] totali: ' . $e->getMessage());
    }
}

/* ── Testi per la lootbox ─────────────────────────────────────────────── */

function gacha_event_t(string $lang): array
{
    return $lang === 'en' ? [
        'no' => ['comune' => 'No Commons', 'raro' => 'No Rares'],
        'category' => '%s category', 'off' => 'Godos', 'fixed' => 'Pulls at %s Godos',
        'free' => 'free pulls', 'free_one' => 'free pull', 'pity' => 'Pity', 'fifty' => 'Guaranteed 50/50',
        'frags' => 'Fragments', 'cashback' => 'Cashback', 'only' => 'Only on %s',
    ] : [
        'no' => ['comune' => 'No Comuni', 'raro' => 'No Rari'],
        'category' => 'Categoria %s', 'off' => 'Godos', 'fixed' => 'Pull a %s Godos',
        'free' => 'pull gratis', 'free_one' => 'pull gratis', 'pity' => 'Pity', 'fifty' => '50/50 garantito',
        'frags' => 'Frammenti', 'cashback' => 'Cashback', 'only' => 'Solo su %s',
    ];
}

function gacha_event_mult(float $x): string
{
    $s = rtrim(rtrim(number_format($x, 2, ',', ''), '0'), ',');
    return '×' . $s;
}

/**
 * Le pillole dei buff, gia' tradotte. Ogni pillola: icona (Font Awesome) o
 * pallino del colore della rarita' o immagine, testo, valore in evidenza
 * (prima o dopo il testo).
 */
function gacha_event_pills(array $buffs, string $lang, array $chars = [], ?string $bannerName = null): array
{
    $t = gacha_event_t($lang);
    $defs = gacha_rarity_defs();
    $pills = [];

    if ($bannerName !== null) {
        $pills[] = ['icon' => 'fa-crosshairs', 'text' => sprintf($t['only'], $bannerName)];
    }
    foreach ($buffs['escludi'] as $key) {
        $pills[] = ['icon' => 'fa-ban', 'text' => $t['no'][$key] ?? $key];
    }
    foreach (array_reverse(gacha_rarity_keys()) as $key) {
        if (isset($buffs['rarita'][$key])) {
            $pills[] = ['dot' => $defs[$key]['color'], 'text' => gacha_rarity_label($key, $lang), 'em' => gacha_event_mult((float)$buffs['rarita'][$key])];
        }
    }
    foreach ($buffs['rateup']['personaggi'] as $entry) {
        $c = $chars[$entry['id']] ?? null;
        if (!$c) {
            continue;
        }
        $pills[] = ['img' => gacha_media($c['img_url']), 'text' => $c['nome'], 'em' => gacha_event_mult((float)$entry['x'])];
    }
    if ($buffs['rateup']['categoria']) {
        $pills[] = ['icon' => 'fa-tags', 'text' => sprintf($t['category'], $buffs['rateup']['categoria']['nome']), 'em' => gacha_event_mult((float)$buffs['rateup']['categoria']['x'])];
    }
    if ($buffs['costo']['sconto'] > 0) {
        $pills[] = ['icon' => 'fa-tag', 'text' => $t['off'], 'em' => '−' . $buffs['costo']['sconto'] . '%', 'first' => true];
    }
    if ($buffs['costo']['fisso'] !== null) {
        $pills[] = ['icon' => 'fa-tag', 'text' => sprintf($t['fixed'], number_format($buffs['costo']['fisso'], 0, ',', '.'))];
    }
    if ($buffs['costo']['gratis'] > 0) {
        $pills[] = ['icon' => 'fa-gift', 'text' => $buffs['costo']['gratis'] === 1 ? $t['free_one'] : $t['free'], 'em' => (string)$buffs['costo']['gratis'], 'first' => true];
    }
    if ($buffs['pity']['passo'] > 1) {
        $pills[] = ['icon' => 'fa-forward-fast', 'text' => $t['pity'], 'em' => '×' . $buffs['pity']['passo']];
    }
    if ($buffs['pity']['garantito_5050']) {
        $pills[] = ['icon' => 'fa-shield-halved', 'text' => $t['fifty']];
    }
    if ($buffs['frammenti'] > 1) {
        $pills[] = ['icon' => 'fa-puzzle-piece', 'text' => $t['frags'], 'em' => '×' . $buffs['frammenti']];
    }
    if ($buffs['cashback'] > 0) {
        $pills[] = ['icon' => 'fa-rotate-left', 'text' => $t['cashback'], 'em' => $buffs['cashback'] . '%'];
    }
    return $pills;
}

/** Le pillole in una riga di testo (Discord, avvisi). */
function gacha_event_pills_text(array $pills): string
{
    return implode(' · ', array_map(static function ($p) {
        if (!isset($p['em'])) {
            return $p['text'];
        }
        return !empty($p['first']) ? $p['em'] . ' ' . $p['text'] : $p['text'] . ' ' . $p['em'];
    }, $pills));
}

function gacha_event_iso(int $ts): string
{
    return date('c', $ts);
}

/** Un evento come lo vede la lootbox. */
function gacha_event_public(mysqli $mysqli, array $event, string $lang, ?array $userRow = null): array
{
    $themes = gacha_event_themes();
    $theme = $themes[$event['theme']];
    $bannerName = null;
    if ($event['target_banner'] !== null) {
        $b = gacha_banner_get($mysqli, $event['target_banner']);
        if ($b) {
            $bannerName = ($lang === 'en' && $b['nome_en']) ? $b['nome_en'] : $b['nome'];
        }
    }
    $free = (int)$event['buffs']['costo']['gratis'];
    return [
        'id' => $event['id'],
        'nome' => ($lang === 'en' && $event['name_en']) ? $event['name_en'] : $event['name'],
        'messaggio' => ($lang === 'en' && $event['message_en']) ? $event['message_en'] : ($event['message'] ?? ''),
        'img' => $event['image'] ? gacha_media($event['image']) : null,
        'tema' => $event['theme'],
        'colore' => $theme['color'],
        'inchiostro' => $theme['ink'],
        'scope' => $event['scope'],
        'banner' => $event['target_banner'],
        'banner_nome' => $bannerName,
        'per_te' => $event['scope'] === 'user',
        'inizio' => gacha_event_iso($event['start_ts']),
        'fine' => gacha_event_iso($event['end_ts']),
        'fine_ts' => $event['end_ts'],
        'durata' => max(1, $event['end_ts'] - $event['start_ts']),
        'pills' => gacha_event_pills($event['buffs'], $lang, gacha_characters($mysqli), $bannerName),
        'gratis' => $free,
        'gratis_rimaste' => $free > 0 ? max(0, $free - (int)($userRow['free_used'] ?? 0)) : 0,
        'regole' => [
            'sconto' => $event['buffs']['costo']['sconto'],
            'fisso' => $event['buffs']['costo']['fisso'],
            'passo' => $event['buffs']['pity']['passo'],
            'garantito_5050' => $event['buffs']['pity']['garantito_5050'],
            'frammenti' => $event['buffs']['frammenti'],
            'cashback' => $event['buffs']['cashback'],
        ],
    ];
}

/**
 * Tutto quello che serve alla lootbox: gli eventi che l'utente vede (per
 * tutti, per un banner, per lui) e, per ogni banner, il prezzo con l'evento
 * e le pull gratis dell'evento che gli restano.
 */
function gacha_events_client(mysqli $mysqli, int $userId, string $lang): array
{
    $out = ['eventi' => [], 'prezzi' => [], 'ora' => time()];
    $live = array_values(array_filter(gacha_events_live($mysqli), static fn($e) => gacha_event_applies($e, null, $userId)));
    if (!$live) {
        return $out;
    }

    try {
        $rows = gacha_event_user_rows($mysqli, $userId, array_column($live, 'id'));
    } catch (Throwable $e) {
        $rows = [];
    }
    foreach ($live as $event) {
        $out['eventi'][] = gacha_event_public($mysqli, $event, $lang, $rows[$event['id']] ?? null);
    }

    $gps = max(1, gacha_godos_per_shard($mysqli));
    foreach (gacha_banners($mysqli) as $banner) {
        if (gacha_banner_status($banner) !== 'attivo') {
            continue;
        }
        $events = array_values(array_filter($live, static fn($e) => gacha_event_applies($e, $banner, $userId)));
        if (!$events) {
            continue;
        }
        $buff = gacha_event_combine($events);
        $cost = gacha_event_unit_cost($banner['costo'], $buff);
        $out['prezzi'][$banner['key']] = [
            'base' => $banner['costo'],
            'costo' => $cost,
            'shards' => $cost > 0 ? (int)ceil($cost / $gps) : 0,
            'shards10' => $cost > 0 ? (int)ceil($cost * 10 / $gps) : 0,
            'sconto' => $banner['costo'] > 0 && $cost < $banner['costo'] ? (int)round(100 - $cost / $banner['costo'] * 100) : 0,
            'gratis' => array_sum(gacha_event_free_left($buff, $rows)),
            'passo' => $buff['passo'],
            'eventi' => $buff['ids'],
            'colore' => gacha_event_themes()[$events[0]['theme']]['color'],
            'inchiostro' => gacha_event_themes()[$events[0]['theme']]['ink'],
        ];
    }
    return $out;
}

/* ── Tempo reale, Posta e Discord ─────────────────────────────────────── */

/** Riscrive il timbro `ge` dal database (dopo un lancio, uno stop, un annuncio). */
function gacha_events_publish(mysqli $mysqli): void
{
    if (!gacha_events_ready($mysqli) || !function_exists('rt_dir') || rt_dir() === '') {
        return;
    }
    $items = [];
    $next = 0;
    try {
        $now = date('Y-m-d H:i:s');
        $stmt = $mysqli->prepare('SELECT * FROM gacha_live_events WHERE active = 1 AND ends_at > ? ORDER BY starts_at ASC, id ASC LIMIT 40');
        $stmt->bind_param('s', $now);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $e = gacha_event_row($row);
            if ($e['announced_at'] === null) {
                $next = $next === 0 ? $e['start_ts'] : min($next, $e['start_ts']);
            }
            if ($e['scope'] === 'user') {
                continue;
            }
            $items[] = [
                'id' => $e['id'],
                'n' => $e['name'],
                'ne' => $e['name_en'],
                'i' => $e['image'] ? gacha_media($e['image']) : null,
                't' => $e['theme'],
                'c' => gacha_event_themes()[$e['theme']]['color'],
                's' => $e['start_ts'],
                'e' => $e['end_ts'],
                'b' => $e['target_banner'],
                'p' => gacha_event_pills_text(gacha_event_pills($e['buffs'], 'it')),
                'pe' => gacha_event_pills_text(gacha_event_pills($e['buffs'], 'en')),
            ];
        }
        $stmt->close();
    } catch (Throwable $e) {
        error_log('[gacha eventi] timbro: ' . $e->getMessage());
        return;
    }
    gacha_events_stamp_write($items, $next);
}

/**
 * Annuncia gli eventi partiti e non ancora annunciati (lanciati adesso o
 * arrivati alla loro ora). L'UPDATE con `announced_at IS NULL` fa si' che
 * ogni evento si annunci una volta sola anche con richieste in parallelo.
 *
 * $republish: riscrive comunque il timbro (lo chiede poll.php, che arriva
 * qui perche' il timbro dice che c'e' da annunciare: se qualcun altro l'ha
 * gia' fatto, il timbro va solo rimesso in pari).
 */
function gacha_events_tick(mysqli $mysqli, bool $republish = false): void
{
    if (!gacha_events_ready($mysqli)) {
        return;
    }
    try {
        $now = date('Y-m-d H:i:s');
        $stmt = $mysqli->prepare('SELECT * FROM gacha_live_events WHERE active = 1 AND announced_at IS NULL AND starts_at <= ? ORDER BY starts_at ASC LIMIT 10');
        $stmt->bind_param('s', $now);
        $stmt->execute();
        $res = $stmt->get_result();
        $due = [];
        while ($row = $res->fetch_assoc()) {
            $due[] = gacha_event_row($row);
        }
        $stmt->close();
        if (!$due) {
            if ($republish) {
                gacha_events_publish($mysqli);
            }
            return;
        }

        $mark = $mysqli->prepare('UPDATE gacha_live_events SET announced_at = ? WHERE id = ? AND announced_at IS NULL');
        foreach ($due as $event) {
            $id = $event['id'];
            $mark->bind_param('si', $now, $id);
            $mark->execute();
            if ($mark->affected_rows === 1 && $event['end_ts'] > time()) {
                gacha_event_announce($mysqli, $event);
            }
        }
        $mark->close();
        gacha_events_publish($mysqli);
    } catch (Throwable $e) {
        error_log('[gacha eventi] annuncio: ' . $e->getMessage());
    }
}

/** Avvisi di un evento appena partito. */
function gacha_event_announce(mysqli $mysqli, array $event): void
{
    if ($event['scope'] === 'user') {
        $target = (int)$event['target_user_id'];
        if ($target <= 0) {
            return;
        }
        // La Benedizione la vede solo lui: timbro personale e Posta.
        rt_push_user($target, ['t' => 'gev', 'id' => $event['id']]);
        if (!function_exists('sendSecurityInboxMessage')) {
            require_once __DIR__ . '/../functions.php';
        }
        $pillsIt = gacha_event_pills_text(gacha_event_pills($event['buffs'], 'it'));
        $pillsEn = gacha_event_pills_text(gacha_event_pills($event['buffs'], 'en'));
        $until = date('d/m H:i', $event['end_ts']);
        $nameEn = $event['name_en'] ?? $event['name'];
        try {
            sendSecurityInboxMessage(
                $mysqli,
                $target,
                '✨ ' . $event['name'],
                '✨ ' . $nameEn,
                trim(($event['message'] ? $event['message'] . "\n\n" : '') . "Solo per te, fino alle $until: $pillsIt.\nLa trovi nella Lootbox: /it/lootbox"),
                trim(($event['message_en'] ? $event['message_en'] . "\n\n" : ($event['message'] ? $event['message'] . "\n\n" : '')) . "Just for you, until $until: $pillsEn.\nFind it in the Lootbox: /en/lootbox"),
                'system'
            );
        } catch (Throwable $e) {
            error_log('[gacha eventi] posta: ' . $e->getMessage());
        }
        return;
    }

    if ($event['discord']) {
        gacha_event_queue_discord($event);
    }
}

/** Mette in coda l'embed Discord: parte dopo aver risposto al browser. */
function gacha_event_queue_discord(array $event): void
{
    $theme = gacha_event_themes()[$event['theme']];
    $lines = [];
    if ($event['message']) {
        $lines[] = $event['message'];
        $lines[] = '';
    }
    $lines[] = '**Buff:** ' . gacha_event_pills_text(gacha_event_pills($event['buffs'], 'it'));
    $lines[] = '**Finisce:** <t:' . $event['end_ts'] . ':R>';
    if ($event['target_banner'] !== null) {
        $lines[] = '**Banner:** ' . $event['target_banner'];
    }

    $payload = [
        'target' => 'gacha',
        'title' => '🔴 EVENTO LIVE — ' . $event['name'],
        'description' => implode("\n", $lines),
        'url' => 'https://cripsum.com/it/lootbox' . ($event['target_banner'] !== null ? '?banner=' . rawurlencode($event['target_banner']) : ''),
        'color' => $theme['color'],
        'image' => $event['image'] ? 'https://cripsum.com' . gacha_media($event['image']) : null,
        'footer_text' => 'Cripsum Lootbox • ' . date('d/m/Y H:i'),
    ];

    if (empty($GLOBALS['__gacha_event_discord'])) {
        $GLOBALS['__gacha_event_discord'] = [];
        register_shutdown_function('gacha_events_flush_discord');
    }
    $GLOBALS['__gacha_event_discord'][] = $payload;
}

/** Manda gli embed in coda. Prima chiude la risposta, se il server lo permette. */
function gacha_events_flush_discord(): void
{
    $queue = $GLOBALS['__gacha_event_discord'] ?? [];
    $GLOBALS['__gacha_event_discord'] = [];
    if (!$queue || !function_exists('curl_init')) {
        return;
    }
    if (function_exists('fastcgi_finish_request')) {
        @fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
        @litespeed_finish_request();
    }
    require_once __DIR__ . '/../bot_client.php';

    foreach (array_slice($queue, 0, 3) as $payload) {
        $body = (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ch = curl_init(cripsum_bot_endpoint('/v1/announce'));
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => cripsum_bot_headers([], '/v1/announce', $body),
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
        ]);
        $response = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($status < 200 || $status >= 300) {
            error_log('[gacha eventi] Discord non pubblicato (' . $status . '): ' . (is_string($response) ? substr($response, 0, 200) : 'nessuna risposta'));
        }
    }
}
