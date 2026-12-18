<?php

declare(strict_types=1);

/**
 * Cripsum™ — API GoonLand 2.0: Waifu Quiz (Matching Multi-Tag Personalizzato + Proxy + Share)
 *  POST { answers: {...}, exclude: [...], lang: 'it'|'en' }
 *  POST ?action=share { title, match, archetype, lang }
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

$target = strtolower((string)($answers['target'] ?? 'waifu'));
if (!in_array($target, ['waifu', 'husbando', 'any'], true)) {
    $target = 'waifu';
}
if ($target === 'any') {
    $target = random_int(0, 1) === 0 ? 'waifu' : 'husbando';
}
$isMale = $target === 'husbando';

$intensity = strtolower((string)($answers['intensity'] ?? 'safe'));
$moeRating = match ($intensity) {
    'suggestive', 'nsfw_soft' => 'rating:q',
    'explicit' => 'rating:e',
    default => 'rating:s',
};
$danRating = match ($intensity) {
    'suggestive', 'nsfw_soft' => 'rating:q',
    'explicit' => 'rating:e',
    default => 'rating:g',
};
$isNsfw = $moeRating !== 'rating:s';

/* ── Mappatura completa tag di personalizzazione ──────────────────────── */
$hairMap = [
    'black_hair'  => ['black_hair'],
    'blonde_hair' => ['blonde_hair'],
    'white_hair'  => ['white_hair', 'silver_hair'],
    'pink_hair'   => ['pink_hair'],
    'red_hair'    => ['red_hair'],
    'blue_hair'   => ['blue_hair'],
    'purple_hair' => ['purple_hair'],
    'brown_hair'  => ['brown_hair'],
];
$eyeMap = [
    'red_eyes'    => ['red_eyes'],
    'blue_eyes'   => ['blue_eyes'],
    'green_eyes'  => ['green_eyes'],
    'yellow_eyes' => ['yellow_eyes', 'amber_eyes'],
    'purple_eyes' => ['purple_eyes'],
    'heterochromia' => ['heterochromia', 'glowing_eyes'],
];
$hairstyleMap = [
    'long_hair'  => ['long_hair'],
    'short_hair' => ['short_hair'],
    'twintails'  => ['twintails'],
    'ponytail'   => ['ponytail'],
    'braid'      => ['braid', 'wavy_hair'],
    'any'        => [],
];
$traitMap = [
    'tsundere'   => ['blush', 'twintails', 'looking_away'],
    'yandere'    => ['crazy_eyes', 'red_eyes', 'yandere', 'dark'],
    'kuudere'    => ['expressionless', 'white_hair', 'blue_eyes'],
    'oneesan'    => ['long_hair', 'mature_female', 'smile'],
    'tomboy'     => ['short_hair', 'tomboy', 'athletic'],
    'goth'       => ['gothic', 'gothic_lolita', 'black_dress'],
    'maid'       => ['maid', 'maid_headdress', 'apron'],
    'kemonomimi' => ['animal_ears', 'cat_ears', 'fox_ears', 'tail'],
    'demon'      => ['horns', 'demon_girl', 'wings', 'tail'],
    'elf'        => ['pointy_ears', 'elf', 'magic'],
    'gyaru'      => ['gyaru', 'tan', 'blonde_hair'],
    'vampire'    => ['fang', 'red_eyes', 'vampire', 'gothic'],
];
$outfitMap = [
    'uniform'     => ['school_uniform', 'uniform', 'suit', 'necktie'],
    'dress'       => ['dress', 'evening_gown', 'ribbon'],
    'dark_outfit' => ['black_dress', 'gothic', 'thighhighs', 'choker'],
    'maid_outfit' => ['maid', 'apron', 'frills'],
    'streetwear'  => ['hoodie', 'jacket', 'casual', 'jeans'],
    'provocative' => ['lingerie', 'bikini', 'swimsuit', 'bunny_girl', 'cleavage'],
];
$settingMap = [
    'neon_city'   => ['city', 'night', 'neon'],
    'gothic_hall' => ['night', 'moon', 'castle', 'dark'],
    'rain_cafe'   => ['indoors', 'window', 'rain'],
    'festival'    => ['kimono', 'yukata', 'fireworks', 'lantern'],
    'academy'     => ['library', 'books', 'classroom'],
    'beach'       => ['beach', 'ocean', 'sunset', 'swimsuit'],
];

$hairTags = $hairMap[(string)($answers['hair'] ?? '')] ?? [];
$eyeTags = $eyeMap[(string)($answers['eyes'] ?? '')] ?? [];
$styleTags = $hairstyleMap[(string)($answers['hairstyle'] ?? '')] ?? [];
$outfitTags = $outfitMap[(string)($answers['outfit'] ?? '')] ?? [];
$settingTags = $settingMap[(string)($answers['setting'] ?? '')] ?? [];

$pickedTraits = is_array($answers['traits'] ?? null) ? array_slice(array_map('strval', $answers['traits']), 0, 3) : [];
$traitTags = [];
foreach ($pickedTraits as $tr) {
    if (isset($traitMap[$tr])) {
        $traitTags = array_merge($traitTags, $traitMap[$tr]);
    }
}
$traitTags = array_values(array_unique($traitTags));

$pHair = $hairTags[0] ?? '';
$pTrait = $traitTags[0] ?? '';
$pOutfit = $outfitTags[0] ?? '';

/* ── Fetch multi-provider (Danbooru 2-tag + Konachan + Yande.re + fallback) */
$candidates = [];

if ($isMale) {
    $danQueries = [];
    if ($pHair !== '') {
        $danQueries[] = "1boy {$pHair}";
    }
    $danQueries[] = "1boy {$danRating}";
    if ($isNsfw) {
        $danQueries[] = '1boy shirtless';
    }
    foreach ($danQueries as $dq) {
        $pg = random_int(1, 4);
        $batch = gl_fetch_danbooru($dq, 60, $pg, 480);
        if (!$batch && $pg > 1) {
            $batch = gl_fetch_danbooru($dq, 60, 1, 480);
        }
        foreach ($batch as $b) {
            if (!$isNsfw || $b['rating'] !== 's') {
                $candidates[] = $b;
            }
        }
        if (count($candidates) >= 24) {
            break;
        }
    }
    if (count($candidates) < 8) {
        $candidates = array_merge(
            $candidates,
            gl_fetch_moebooru('yande.re', "{$moeRating} male", 50, 1, 480)
        );
    }
    if (count($candidates) < 4 && !$isNsfw) {
        $candidates = array_merge($candidates, gl_fetch_nekos_best('husbando', 10));
    }
} else {
    // Waifu: query gerarchiche su Moebooru (supporta 3 tag!) + Danbooru (2 tag!)
    $moeQueries = [];
    if ($pTrait !== '' && $pHair !== '') {
        $moeQueries[] = "{$moeRating} {$pTrait} {$pHair}";
    }
    if ($pOutfit !== '' && $pHair !== '') {
        $moeQueries[] = "{$moeRating} {$pOutfit} {$pHair}";
    }
    if ($pTrait !== '') {
        $moeQueries[] = "{$moeRating} {$pTrait}";
    }
    if ($pHair !== '') {
        $moeQueries[] = "{$moeRating} {$pHair}";
    }
    $moeQueries[] = "{$moeRating} solo";

    foreach ($moeQueries as $idx => $mq) {
        $pg = $idx === 0 ? random_int(1, 2) : random_int(1, 5);
        foreach (['konachan.com', 'yande.re'] as $host) {
            $batch = gl_fetch_moebooru($host, $mq, 45, $pg, 480);
            if (!$batch && $pg > 1) {
                $batch = gl_fetch_moebooru($host, $mq, 45, 1, 480);
            }
            if ($batch) {
                $candidates = array_merge($candidates, $batch);
            }
        }
        if (count($candidates) >= 22) {
            break;
        }
    }

    // Supplemento Danbooru (strettamente 2 tag)
    if (count($candidates) < 12) {
        $dq = $pHair !== '' ? "{$pHair} {$danRating}" : "1girl {$danRating}";
        $candidates = array_merge($candidates, gl_fetch_danbooru($dq, 50, random_int(1, 4), 480));
    }

    // Fallback SFW / NSFW
    if (count($candidates) < 4 && !$isNsfw) {
        $candidates = array_merge($candidates, gl_fetch_safebooru(trim("1girl {$pHair}"), 30, 0));
        if (count($candidates) < 4) {
            $candidates = array_merge($candidates, gl_fetch_nekos_best('waifu', 10));
        }
    }
    if (count($candidates) < 2 && $isNsfw) {
        $nb = gl_fetch_nekobot('hentai');
        if ($nb) {
            $candidates[] = $nb;
        }
    }
}

if (!$candidates) {
    gl_json([
        'ok' => false,
        'error' => $isEn ? 'Could not fetch a matching artwork right now. Try again.' : 'Impossibile trovare un\'immagine ora. Riprova tra un attimo.',
    ], 502);
}

/* ── Scoring reale su tutti i tratti personalizzati ────────────────────── */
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
    $matched = [];

    foreach ($hairTags as $ht) {
        if (isset($tMap[$ht])) { $score += 8; $matched[] = $ht; break; }
    }
    foreach ($eyeTags as $et) {
        if (isset($tMap[$et])) { $score += 5; $matched[] = $et; break; }
    }
    foreach ($styleTags as $st) {
        if (isset($tMap[$st])) { $score += 4; $matched[] = $st; break; }
    }
    $traitHits = 0;
    foreach ($traitTags as $tt) {
        if (isset($tMap[$tt])) {
            $score += 6;
            $matched[] = $tt;
            $traitHits++;
            if ($traitHits >= 2) break;
        }
    }
    foreach ($outfitTags as $ot) {
        if (isset($tMap[$ot])) { $score += 5; $matched[] = $ot; break; }
    }
    foreach ($settingTags as $sg) {
        if (isset($tMap[$sg])) { $score += 3; $matched[] = $sg; break; }
    }
    if ($isMale && (isset($tMap['1boy']) || isset($tMap['male']) || isset($tMap['solo_male']))) {
        $score += 5;
    } elseif (!$isMale && (isset($tMap['1girl']) || isset($tMap['solo']))) {
        $score += 3;
    }
    $score += min(3, (int)floor(((int)($cand['score'] ?? 0)) / 40));

    $cand['_match_score'] = $score;
    $cand['_matched_traits'] = array_values(array_unique($matched));
    $scored[] = $cand;
}

if (!$scored) {
    $scored = $candidates;
}

usort($scored, static fn (array $a, array $b): int => ($b['_match_score'] ?? 0) <=> ($a['_match_score'] ?? 0));
$topSlice = array_slice($scored, 0, min(6, count($scored)));
$pick = $topSlice[array_rand($topSlice)];

// un quiz completato, per il Rewind
require_once __DIR__ . '/../../includes/stats_tracker.php';
stats_track($mysqli, $userId, 'goon_quiz');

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
        'matched_tags' => array_slice($pick['_matched_traits'] ?? [], 0, 6),
    ],
]);
