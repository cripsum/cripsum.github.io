<?php

declare(strict_types=1);

/**
 * Cripsum™ — API GoonLand 2.0: Smash or Pass
 *  GET  ?action=batch&mode=waifu_sfw|husbando_sfw|cripsum|waifu_nsfw|husbando_nsfw&count=6
 *  POST ?action=vote   { item_key, mode, name, series, image, decision: 'smash'|'pass' }
 *  GET  ?action=top&mode=...
 */

require_once __DIR__ . '/../../includes/goonland/bootstrap.php';
require_once __DIR__ . '/../../includes/goonland/providers.php';

$lang = gl_lang();
$isEn = $lang === 'en';
$userId = gl_require_access($mysqli, true, $lang);

if (function_exists('cripsum_release_session')) {
    cripsum_release_session();
}

$allowedModes = ['waifu_sfw', 'husbando_sfw', 'cripsum', 'waifu_nsfw', 'husbando_nsfw'];
$action = strtolower(trim((string)($_GET['action'] ?? 'batch')));

if ($action === 'vote') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        gl_json(['ok' => false, 'error' => 'Method not allowed'], 405);
    }
    $in = json_decode(file_get_contents('php://input') ?: '{}', true);
    if (!is_array($in)) {
        $in = [];
    }
    $mode = strtolower(trim((string)($in['mode'] ?? 'waifu_sfw')));
    $decision = strtolower(trim((string)($in['decision'] ?? '')));
    $itemKey = substr(trim((string)($in['item_key'] ?? '')), 0, 96);
    $name = substr(trim((string)($in['name'] ?? '')), 0, 160);
    $series = substr(trim((string)($in['series'] ?? '')), 0, 160);
    $image = substr(trim((string)($in['image'] ?? '')), 0, 512);

    if (!in_array($mode, $allowedModes, true) || !in_array($decision, ['smash', 'pass'], true) || $itemKey === '') {
        gl_json(['ok' => false, 'error' => 'Invalid vote'], 422);
    }

    $smashPct = null;
    $totalVotes = 0;

    // il voto personale, per il Rewind: la tabella qui sotto tiene solo i totali
    require_once __DIR__ . '/../../includes/stats_tracker.php';
    stats_track($mysqli, $userId, $decision === 'smash' ? 'goon_smash' : 'goon_pass');

    if (gl_table_exists($mysqli, 'goonland_votes')) {
        $isSmash = $decision === 'smash' ? 1 : 0;
        $isPass = $decision === 'pass' ? 1 : 0;
        $st = $mysqli->prepare(
            'INSERT INTO goonland_votes (item_key, mode, name, series, image_url, smash_count, pass_count)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                name = IF(VALUES(name) <> "", VALUES(name), name),
                series = IF(VALUES(series) <> "", VALUES(series), series),
                image_url = IF(VALUES(image_url) <> "", VALUES(image_url), image_url),
                smash_count = smash_count + VALUES(smash_count),
                pass_count = pass_count + VALUES(pass_count)'
        );
        if ($st) {
            $st->bind_param('sssssii', $itemKey, $mode, $name, $series, $image, $isSmash, $isPass);
            $st->execute();
            $st->close();
        }

        $q = $mysqli->prepare('SELECT smash_count, pass_count FROM goonland_votes WHERE item_key = ? AND mode = ? LIMIT 1');
        if ($q) {
            $q->bind_param('ss', $itemKey, $mode);
            $q->execute();
            $row = $q->get_result()->fetch_assoc();
            $q->close();
            if ($row) {
                $sc = (int)$row['smash_count'];
                $pc = (int)$row['pass_count'];
                $totalVotes = $sc + $pc;
                $smashPct = $totalVotes > 0 ? (int)round(($sc / $totalVotes) * 100) : 0;
            }
        }
    }

    gl_json([
        'ok' => true,
        'community' => [
            'smash_pct' => $smashPct,
            'total_votes' => $totalVotes,
        ],
    ]);
}

if ($action === 'top') {
    $mode = strtolower(trim((string)($_GET['mode'] ?? 'waifu_sfw')));
    if (!in_array($mode, $allowedModes, true)) {
        $mode = 'waifu_sfw';
    }
    $rows = [];
    if (gl_table_exists($mysqli, 'goonland_votes')) {
        $st = $mysqli->prepare(
            'SELECT item_key, name, series, image_url, smash_count, pass_count
             FROM goonland_votes
             WHERE mode = ? AND smash_count > 0
             ORDER BY smash_count DESC, (smash_count / GREATEST(1, smash_count + pass_count)) DESC
             LIMIT 10'
        );
        if ($st) {
            $st->bind_param('s', $mode);
            $st->execute();
            $res = $st->get_result();
            while ($r = $res->fetch_assoc()) {
                $tot = (int)$r['smash_count'] + (int)$r['pass_count'];
                $rows[] = [
                    'item_key' => $r['item_key'],
                    'name' => $r['name'],
                    'series' => $r['series'],
                    'image' => $r['image_url'],
                    'smash' => (int)$r['smash_count'],
                    'pass' => (int)$r['pass_count'],
                    'pct' => $tot > 0 ? (int)round(((int)$r['smash_count'] / $tot) * 100) : 0,
                ];
            }
            $st->close();
        }
    }
    gl_json(['ok' => true, 'mode' => $mode, 'rows' => $rows]);
}

// Default: batch di 6 carte pre-caricate per swipe 0ms
$mode = strtolower(trim((string)($_GET['mode'] ?? 'waifu_sfw')));
if (!in_array($mode, $allowedModes, true)) {
    gl_json(['ok' => false, 'error' => $isEn ? 'Invalid mode.' : 'Modalità non valida.'], 400);
}
$count = max(1, min(10, (int)($_GET['count'] ?? 6)));
$excludeRaw = trim((string)($_GET['exclude'] ?? ''));
$exclude = $excludeRaw !== '' ? array_slice(array_filter(explode(',', $excludeRaw)), 0, 80) : [];

$cards = gl_pool_cards($mysqli, $mode, $count, $exclude);
if (!$cards) {
    gl_json([
        'ok' => false,
        'error' => $isEn ? 'Unable to load characters right now. Try again.' : 'Impossibile caricare nuovi personaggi ora. Riprova.',
    ], 502);
}

gl_json([
    'ok' => true,
    'mode' => $mode,
    'cards' => $cards,
]);
