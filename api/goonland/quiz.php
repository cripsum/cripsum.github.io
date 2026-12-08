<?php

declare(strict_types=1);

/**
 * Cripsum™ — API GoonLand 2.0: Waifu Quiz (Matching Multi-Tag Preciso + Share)
 *  POST { answers: {...}, lang: 'it'|'en' }
 *  POST ?action=share { title, match, lang }
 */

require_once __DIR__ . '/../../includes/goonland/bootstrap.php';
require_once __DIR__ . '/../../includes/goonland/providers.php';

$lang = gl_lang();
$isEn = $lang === 'en';
$userId = gl_require_access($mysqli, true, $lang);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    gl_json(['ok' => false, 'error' => 'Method not allowed'], 405);
}

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    $input = [];
}
if (($input['lang'] ?? '') === 'en' || ($input['lang'] ?? '') === 'it') {
    $lang = (string)$input['lang'];
    $isEn = $lang === 'en';
}

$action = strtolower(trim((string)($_GET['action'] ?? 'match')));

if ($action === 'share') {
    require_once __DIR__ . '/../../includes/chat_global.php';
    $title = trim((string)($input['title'] ?? ''));
    $match = max(50, min(99, (int)($input['match'] ?? 90)));
    $archetype = preg_replace('/[^a-z_]/', '', strtolower((string)($input['archetype'] ?? ''))) ?: 'sweet';
    if ($title === '') {
        gl_json(['ok' => false, 'error' => 'Missing result'], 422);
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

    $url = 'https://cripsum.com/' . $lang . '/goonland/anime-girl-quiz?result=' . rawurlencode($archetype) . '&match=' . $match;
    $msg = $isEn
        ? "💖 GoonLand Waifu Quiz: {$title} ({$match}% match)\n{$url}"
        : "💖 GoonLand Waifu Quiz: {$title} (compatibilità {$match}%)\n{$url}";

    try {
        gc_send($mysqli, $chatUser, [
            'message' => $msg,
            'type' => 'text',
            'client_nonce' => 'glq:' . date('Y-m-d-H') . ':' . $archetype . ':' . $userId,
        ]);
        gl_json(['ok' => true, 'message' => $isEn ? 'Shared in Global Chat!' : 'Risultato condiviso in Chat Globale!']);
    } catch (Throwable $e) {
        gl_json(['ok' => false, 'error' => $e->getMessage() ?: 'Error'], 429);
    }
}

if (function_exists('cripsum_release_session')) {
    cripsum_release_session();
}

$answers = is_array($input['answers'] ?? null) ? $input['answers'] : [];
$excludeKeys = is_array($input['exclude'] ?? null) ? array_map('strval', $input['exclude']) : [];

$required = ['type', 'control', 'personality', 'vibe', 'relationship', 'style', 'body', 'hair', 'outfit', 'intensity'];
foreach ($required as $rk) {
    if (empty($answers[$rk]) || !is_string($answers[$rk])) {
        gl_json(['ok' => false, 'error' => $isEn ? 'Please answer all 10 questions.' : 'Rispondi a tutte le 10 domande.'], 422);
    }
}

/* ── 1. Mappatura precisa tag per rating + capelli + stile + outfit ────── */
$ratingMap = [
    'safe'       => 'rating:s',
    'suggestive' => 'rating:q',
    'nsfw_soft'  => 'rating:q',
    'explicit'   => 'rating:e',
];
$ratingTag = $ratingMap[$answers['intensity']] ?? 'rating:s';
$isNsfw = $ratingTag !== 'rating:s';

$hairTags = [
    'black_hair'   => ['black_hair'],
    'blonde_hair'  => ['blonde_hair'],
    'white_hair'   => ['white_hair', 'silver_hair'],
    'colored_hair' => ['pink_hair', 'blue_hair', 'purple_hair', 'red_hair'],
][$answers['hair']] ?? [];

$styleTags = [
    'maid'    => ['maid', 'apron', 'headdress'],
    'goth'    => ['gothic', 'gothic_lolita', 'black_dress', 'dark'],
    'gyaru'   => ['gyaru', 'tan', 'blonde_hair'],
    'fantasy' => ['horns', 'wings', 'elf', 'demon', 'magic', 'animal_ears'],
][$answers['style']] ?? [];

$outfitTags = [
    'uniform'     => ['school_uniform', 'uniform', 'sailor_uniform', 'suit'],
    'dress'       => ['dress', 'evening_gown', 'ribbon'],
    'dark_outfit' => ['black_dress', 'gothic', 'thighhighs'],
    'provocative' => ['cleavage', 'lingerie', 'bikini', 'swimsuit', 'bunny_girl'],
][$answers['outfit']] ?? [];

$bodyTags = [
    'tall'        => ['long_hair', 'thighhighs'],
    'short_adult' => ['short_hair', 'blush'],
    'curvy'       => ['breasts', 'cleavage', 'thighs'],
    'athletic'    => ['midriff', 'ponytail'],
][$answers['body']] ?? [];

$vibeTags = [
    'cute'    => ['blush', 'smile', 'ribbon'],
    'dark'    => ['gothic', 'red_eyes', 'black_hair'],
    'elegant' => ['dress', 'long_hair', 'gloves'],
    'chaotic' => ['wink', 'open_mouth', 'fang'],
][$answers['vibe']] ?? [];

// Costruisci query multi-tag gerarchiche (da più specifica a più ampia, sempre coerente!)
$primaryHair = $hairTags[0] ?? '';
$primaryStyle = $styleTags[0] ?? '';
$primaryOutfit = $outfitTags[0] ?? '';

$queries = [];
if ($primaryStyle !== '' && $primaryHair !== '') {
    $queries[] = trim("{$ratingTag} {$primaryStyle} {$primaryHair}");
}
if ($primaryStyle !== '') {
    $queries[] = trim("{$ratingTag} {$primaryStyle}");
}
if ($primaryHair !== '' && $primaryOutfit !== '') {
    $queries[] = trim("{$ratingTag} {$primaryHair} {$primaryOutfit}");
}
if ($primaryHair !== '') {
    $queries[] = trim("{$ratingTag} {$primaryHair} solo");
}
$queries[] = trim("{$ratingTag} solo");

$candidates = [];
$hosts = ['konachan.com', 'yande.re'];
foreach ($queries as $idx => $qTags) {
    $page = $idx === 0 ? random_int(1, 2) : random_int(1, 5);
    foreach ($hosts as $host) {
        $batch = gl_fetch_moebooru($host, $qTags, 45, $page, 600);
        if (!$batch && $page > 1) {
            $batch = gl_fetch_moebooru($host, $qTags, 45, 1, 600);
        }
        if ($batch) {
            $candidates = array_merge($candidates, $batch);
        }
    }
    if (count($candidates) >= 18) {
        break;
    }
}

// Fallback SFW: Safebooru + Nekos.best
if (count($candidates) < 4 && !$isNsfw) {
    $sbTags = trim('1girl ' . $primaryHair . ' ' . $primaryStyle);
    $candidates = array_merge($candidates, gl_fetch_safebooru($sbTags, 30, 0));
    if (count($candidates) < 4) {
        $candidates = array_merge($candidates, gl_fetch_nekos_best('waifu', 8));
    }
}
// Fallback NSFW: NekoBot
if (count($candidates) < 2 && $isNsfw) {
    $nbType = $answers['style'] === 'fantasy' ? 'hkitsune' : 'hentai';
    $nb = gl_fetch_nekobot($nbType);
    if ($nb) {
        $candidates[] = $nb;
    }
}

if (!$candidates) {
    gl_json(['ok' => false, 'error' => $isEn ? 'Could not fetch a matching image right now.' : 'Impossibile trovare un\'immagine ora. Riprova tra un attimo.'], 502);
}

/* ── 2. Scoring reale di ogni candidato rispetto a TUTTE le risposte ───── */
$excludeSet = array_fill_keys($excludeKeys, true);
$scored = [];
$seenImg = [];

foreach ($candidates as $cand) {
    $img = (string)($cand['image'] ?? '');
    if ($img === '' || isset($seenImg[$img]) || isset($excludeSet[$cand['item_key'] ?? ''])) {
        continue;
    }
    $seenImg[$img] = true;

    $tMap = array_fill_keys($cand['tag_list'] ?? [], true);
    $score = 0;
    $matchedTraits = [];

    foreach ($hairTags as $ht) {
        if (isset($tMap[$ht])) { $score += 6; $matchedTraits[] = $ht; break; }
    }
    foreach ($styleTags as $st) {
        if (isset($tMap[$st])) { $score += 6; $matchedTraits[] = $st; break; }
    }
    foreach ($outfitTags as $ot) {
        if (isset($tMap[$ot])) { $score += 4; $matchedTraits[] = $ot; break; }
    }
    foreach ($bodyTags as $bt) {
        if (isset($tMap[$bt])) { $score += 2; $matchedTraits[] = $bt; break; }
    }
    foreach ($vibeTags as $vt) {
        if (isset($tMap[$vt])) { $score += 2; $matchedTraits[] = $vt; break; }
    }
    if (isset($tMap['solo']) || isset($tMap['1girl'])) {
        $score += 2;
    }
    $score += min(3, (int)floor(((int)($cand['score'] ?? 0)) / 40));

    $cand['_match_score'] = $score;
    $cand['_matched_traits'] = array_values(array_unique($matchedTraits));
    $scored[] = $cand;
}

if (!$scored) {
    $scored = $candidates;
}

usort($scored, static fn (array $a, array $b): int => ($b['_match_score'] ?? 0) <=> ($a['_match_score'] ?? 0));
// Scegli casualmente tra i migliori 5 candidati (così il reroll cambia posa restando sempre pertinente!)
$topSlice = array_slice($scored, 0, min(5, count($scored)));
$pick = $topSlice[array_rand($topSlice)];

gl_json([
    'ok' => true,
    'result' => [
        'item_key' => $pick['item_key'],
        'image' => $pick['image'],
        'full_image' => $pick['full_image'],
        'author' => $pick['author'] ?: null,
        'provider' => $pick['provider'],
        'post_url' => $pick['post_url'] ?: null,
        'source' => $pick['source'] ?: null,
        'rating' => strtoupper((string)($pick['rating'] ?? 's')),
        'matched_tags' => array_slice($pick['_matched_traits'] ?? [], 0, 5),
    ],
]);
