<?php

declare(strict_types=1);

/**
 * Cripsum™ — API GoonLand 2.0: Waifu Arena (Torneo 1v1 Bracket da 8 / 16 / 32 / 64 / 128)
 *  GET  ?action=bracket&pool=...&size=8|16|32|64|128
 *  POST ?action=finish  { pool, size, winner: {...}, matches: [{ winner, loser }] }
 *  GET  ?action=top&pool=...
 *  POST ?action=share   { pool, size, winner_name, winner_series, lang }
 */

require_once __DIR__ . '/../../includes/goonland/bootstrap.php';
require_once __DIR__ . '/../../includes/goonland/providers.php';

$lang = gl_lang();
$isEn = $lang === 'en';
$userId = gl_require_access($mysqli, true, $lang);

$allowedPools = ['waifu_sfw', 'husbando_sfw', 'cripsum', 'waifu_nsfw', 'husbando_nsfw'];
$allowedSizes = [8, 16, 32, 64, 128];
$action = strtolower(trim((string)($_GET['action'] ?? 'bracket')));

$normalizeSize = static function (int $raw) use ($allowedSizes): int {
    return in_array($raw, $allowedSizes, true) ? $raw : 16;
};

$fetchTop = static function (mysqli $m, string $pool): array {
    $rows = [];
    if (!gl_table_exists($m, 'goonland_arena_stats')) {
        return $rows;
    }
    $st = $m->prepare(
        'SELECT item_key, name, series, image_url, wins, matches, tournaments_won
         FROM goonland_arena_stats
         WHERE pool = ? AND matches > 0
         ORDER BY tournaments_won DESC, wins DESC, (wins / GREATEST(1, matches)) DESC
         LIMIT 12'
    );
    if ($st) {
        $st->bind_param('s', $pool);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) {
            $mat = max(1, (int)$r['matches']);
            $rows[] = [
                'item_key' => $r['item_key'],
                'name' => $r['name'],
                'series' => $r['series'],
                'image' => $r['image_url'],
                'wins' => (int)$r['wins'],
                'matches' => (int)$r['matches'],
                'tournaments_won' => (int)$r['tournaments_won'],
                'win_rate' => (int)round(((int)$r['wins'] / $mat) * 100),
            ];
        }
        $st->close();
    }
    return $rows;
};

if ($action === 'share') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        gl_json(['ok' => false, 'error' => 'Method not allowed'], 405);
    }
    require_once __DIR__ . '/../../includes/chat_global.php';
    $in = json_decode(file_get_contents('php://input') ?: '{}', true);
    if (!is_array($in)) {
        $in = [];
    }
    $wName = trim((string)($in['winner_name'] ?? ''));
    $wSeries = trim((string)($in['winner_series'] ?? ''));
    $size = $normalizeSize((int)($in['size'] ?? 16));
    if ($wName === '') {
        gl_json(['ok' => false, 'error' => 'Missing champion'], 422);
    }

    $stmt = $mysqli->prepare('SELECT id, username, ruolo, chat_timeout_until FROM utenti WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$u) {
        gl_json(['ok' => false, 'error' => 'User not found'], 404);
    }

    $ruolo = strtolower((string)($u['ruolo'] ?? 'utente'));
    $chatUser = [
        'id' => (int)$u['id'],
        'username' => (string)$u['username'],
        'ruolo' => $ruolo,
        'is_mod' => in_array($ruolo, ['admin', 'owner'], true),
        'chat_timeout_until' => $u['chat_timeout_until'] ?? null,
    ];

    $labelSeries = $wSeries !== '' ? " ({$wSeries})" : '';
    $msg = $isEn
        ? "🏆 GoonLand Waifu Arena ({$size}-bracket): my champion is {$wName}{$labelSeries}!\nhttps://cripsum.com/en/goonland/waifu-arena"
        : "🏆 GoonLand Waifu Arena (torneo da {$size}): ha vinto {$wName}{$labelSeries}!\nhttps://cripsum.com/it/goonland/waifu-arena";

    try {
        gc_send($mysqli, $chatUser, [
            'message' => $msg,
            'type' => 'text',
            'client_nonce' => 'gla:' . date('Y-m-d-H') . ':' . substr(md5($wName . $size), 0, 8) . ':' . $userId,
        ]);
        gl_json(['ok' => true, 'message' => $isEn ? 'Shared in Global Chat!' : 'Risultato condiviso in Chat Globale!']);
    } catch (Throwable $e) {
        gl_json(['ok' => false, 'error' => $e->getMessage() ?: 'Error'], 429);
    }
}

if (function_exists('cripsum_release_session')) {
    cripsum_release_session();
}

if ($action === 'top') {
    $pool = strtolower(trim((string)($_GET['pool'] ?? 'waifu_sfw')));
    if (!in_array($pool, $allowedPools, true)) {
        $pool = 'waifu_sfw';
    }
    gl_json(['ok' => true, 'pool' => $pool, 'rows' => $fetchTop($mysqli, $pool)]);
}

if ($action === 'finish') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        gl_json(['ok' => false, 'error' => 'Method not allowed'], 405);
    }
    $in = json_decode(file_get_contents('php://input') ?: '{}', true);
    if (!is_array($in)) {
        $in = [];
    }
    $pool = strtolower(trim((string)($in['pool'] ?? 'waifu_sfw')));
    $size = $normalizeSize((int)($in['size'] ?? 16));
    $winner = is_array($in['winner'] ?? null) ? $in['winner'] : null;
    $matches = is_array($in['matches'] ?? null) ? array_slice($in['matches'], 0, 130) : [];

    if (!in_array($pool, $allowedPools, true) || !$winner || empty($winner['item_key'])) {
        gl_json(['ok' => false, 'error' => 'Invalid tournament data'], 422);
    }

    if (gl_table_exists($mysqli, 'goonland_arena_stats')) {
        $upsert = $mysqli->prepare(
            'INSERT INTO goonland_arena_stats (item_key, pool, name, series, image_url, wins, matches, tournaments_won)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?)
             ON DUPLICATE KEY UPDATE
                name = IF(VALUES(name) <> "", VALUES(name), name),
                series = IF(VALUES(series) <> "", VALUES(series), series),
                image_url = IF(VALUES(image_url) <> "", VALUES(image_url), image_url),
                wins = wins + VALUES(wins),
                matches = matches + 1,
                tournaments_won = tournaments_won + VALUES(tournaments_won)'
        );
        if ($upsert) {
            foreach ($matches as $m) {
                $w = is_array($m['winner'] ?? null) ? $m['winner'] : null;
                $l = is_array($m['loser'] ?? null) ? $m['loser'] : null;
                if ($w && !empty($w['item_key'])) {
                    $k = substr((string)$w['item_key'], 0, 96);
                    $n = substr((string)($w['name'] ?? ''), 0, 160);
                    $s = substr((string)($w['series'] ?? ''), 0, 160);
                    $im = substr((string)($w['image'] ?? ''), 0, 512);
                    $one = 1;
                    $zero = 0;
                    $upsert->bind_param('sssssii', $k, $pool, $n, $s, $im, $one, $zero);
                    $upsert->execute();
                }
                if ($l && !empty($l['item_key'])) {
                    $k = substr((string)$l['item_key'], 0, 96);
                    $n = substr((string)($l['name'] ?? ''), 0, 160);
                    $s = substr((string)($l['series'] ?? ''), 0, 160);
                    $im = substr((string)($l['image'] ?? ''), 0, 512);
                    $zero = 0;
                    $upsert->bind_param('sssssii', $k, $pool, $n, $s, $im, $zero, $zero);
                    $upsert->execute();
                }
            }
            $wk = substr((string)$winner['item_key'], 0, 96);
            $wn = substr((string)($winner['name'] ?? ''), 0, 160);
            $ws = substr((string)($winner['series'] ?? ''), 0, 160);
            $wim = substr((string)($winner['image'] ?? ''), 0, 512);
            $champ = $mysqli->prepare(
                'INSERT INTO goonland_arena_stats (item_key, pool, name, series, image_url, wins, matches, tournaments_won)
                 VALUES (?, ?, ?, ?, ?, 0, 0, 1)
                 ON DUPLICATE KEY UPDATE tournaments_won = tournaments_won + 1'
            );
            if ($champ) {
                $champ->bind_param('sssss', $wk, $pool, $wn, $ws, $wim);
                $champ->execute();
                $champ->close();
            }
            $upsert->close();
        }
    }

    if (gl_table_exists($mysqli, 'goonland_arena_runs')) {
        $wk = substr((string)$winner['item_key'], 0, 96);
        $wn = substr((string)($winner['name'] ?? ''), 0, 160);
        $ins = $mysqli->prepare('INSERT INTO goonland_arena_runs (utente_id, pool, bracket_size, winner_key, winner_name) VALUES (?, ?, ?, ?, ?)');
        if ($ins) {
            $ins->bind_param('isiss', $userId, $pool, $size, $wk, $wn);
            $ins->execute();
            $ins->close();
        }
    }

    gl_json([
        'ok' => true,
        'top' => $fetchTop($mysqli, $pool),
    ]);
}

// Default: genera bracket da 8, 16, 32, 64 o 128 sfidanti
$pool = strtolower(trim((string)($_GET['pool'] ?? 'waifu_sfw')));
if (!in_array($pool, $allowedPools, true)) {
    gl_json(['ok' => false, 'error' => $isEn ? 'Invalid pool.' : 'Pool non valido.'], 400);
}
$size = $normalizeSize((int)($_GET['size'] ?? 16));

$contestants = gl_pool_cards($mysqli, $pool, $size);
if (count($contestants) < 4) {
    gl_json([
        'ok' => false,
        'error' => $isEn ? 'Not enough characters available right now. Try again.' : 'Non ci sono abbastanza personaggi disponibili ora. Riprova.',
    ], 502);
}

// Scala alla massima potenza di 2 realmente disponibile (128 -> 64 -> 32 -> 16 -> 8 -> 4)
$actualSize = 4;
foreach ([128, 64, 32, 16, 8, 4] as $pow) {
    if ($pow <= $size && count($contestants) >= $pow) {
        $actualSize = $pow;
        break;
    }
}
$contestants = array_slice($contestants, 0, $actualSize);

gl_json([
    'ok' => true,
    'pool' => $pool,
    'size' => $actualSize,
    'requested_size' => $size,
    'contestants' => $contestants,
    'top' => $fetchTop($mysqli, $pool),
]);
