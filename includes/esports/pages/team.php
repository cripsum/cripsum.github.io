<?php
/**
 * Router Team OHPY 2.0:
 *  - /it/ohpy                      -> Homepage Organizzazione (hub.php)
 *  - /it/ohpy/{divisione}          -> Pagina Divisione / Gioco (roster.php)
 *  - /it/ohpy/{divisione}/{player} -> Scheda Player nella divisione (player.php)
 *  - /it/ohpy/{vecchio_player}     -> Redirect 301 automatico a /it/ohpy/{div}/{player}
 *
 * Retrocompatibile al 100%: se la migrazione multi-gioco non e' ancora
 * stata applicata, serve la vista singola CS2 senza errori.
 *
 * Variabili attese: $esLang ('it' | 'en'), $mysqli.
 */

require_once __DIR__ . '/../esports.php';
require_once __DIR__ . '/../strings.php';
require_once __DIR__ . '/../../cripsum_og.php';
require_once __DIR__ . '/../../edits/strings.php';

$S = esports_strings($esLang);
$esIsStaff = shop_is_staff();
$esDivisionSlug = strtolower(trim((string)($_GET['division'] ?? '')));
$esPlayerSlug = strtolower(trim((string)($_GET['player'] ?? '')));

$esTeam = null;
if (esports_ready($mysqli)) {
    $esTeamRow = esports_team_row($mysqli);
    $esTeam = $esTeamRow ? esports_team_view($esTeamRow, $esLang) : null;
}

if (!$esTeam) {
    $pageTitle = 'Team OHPY';
    include __DIR__ . '/../partials/top.php';
    $stateIcon = 'fa-solid fa-crosshairs';
    $stateTitle = $S['soon_title'];
    $stateText = $S['soon_text'];
    $stateLink = ['href' => '/' . $esLang . '/home', 'label' => $S['go_home']];
    include __DIR__ . '/../partials/state.php';
    include __DIR__ . '/../partials/bottom.php';
    return;
}

$esTeamTitle = $esTeam['label'];

$bodyData = [
    'es-base' => $esTeam['url'],
    'es-copied' => $S['copied'],
    'es-copy-failed' => $S['copy_failed'],
    'es-tap' => $S['music_tap'],
    'es-player-strings' => (string)json_encode(edits_strings($esLang)['player'] ?? [], JSON_UNESCAPED_UNICODE),
];

/* ── Modalità Multi-Gioco (dopo migrazione 2026_12_14) ──────────────── */

if (esports_divisions_ready($mysqli)) {
    $allDivRows = esports_division_rows($mysqli, $esTeam['id']);
    $allDivisions = array_map(static fn(array $r): array => esports_division_view($r, $esLang), $allDivRows);
    $visibleDivisions = array_values(array_filter(
        $allDivisions,
        static fn(array $d): bool => $d['state'] !== 'nascosta' || $esIsStaff
    ));

    // Carica tutti i player per conteggi/anteprime nella Homepage e per fallback 301
    $allPlayerRows = esports_player_rows($mysqli, $esTeam['id']);
    $divById = [];
    foreach ($allDivisions as $d) {
        $divById[$d['id']] = $d;
    }

    /* ── 1. Homepage Organizzazione (/it/ohpy) ─────────────────────── */
    if ($esDivisionSlug === '' && $esPlayerSlug === '') {
        $esHubDivisions = [];
        $activeDivCount = 0;
        $uniqueUsers = [];
        $totalActivePlayers = 0;
        $globalPalmares = $esTeam['palmares'];

        foreach ($visibleDivisions as $div) {
            if ($div['state'] === 'attiva') {
                $activeDivCount++;
            }
            $divPlayers = [];
            foreach ($allPlayerRows as $pr) {
                if ((int)($pr['divisione_id'] ?? 0) !== $div['id']) {
                    continue;
                }
                $pv = esports_player_view($pr, $esLang, $div['slug'], $div['game_type']);
                if (in_array($pv['state'], ['titolare', 'riserva', 'staff'], true)) {
                    $divPlayers[] = $pv;
                    $k = $pv['user_id'] > 0 ? ('u:' . $pv['user_id']) : ('n:' . strtolower($pv['nickname']));
                    $uniqueUsers[$k] = true;
                }
            }
            $lineup = array_values(array_filter($divPlayers, static fn(array $p): bool => $p['state'] === 'titolare'));
            $div['lineup_preview'] = array_slice($lineup ?: $divPlayers, 0, 5);
            $div['player_count'] = count($divPlayers);
            $div['lineup_count'] = count($lineup);
            $esHubDivisions[] = $div;

            if ($div['state'] !== 'nascosta' && $div['palmares']) {
                $globalPalmares = array_merge($globalPalmares, $div['palmares']);
            }
        }
        $totalActivePlayers = count($uniqueUsers);

        usort($globalPalmares, static fn(array $a, array $b): int => strcmp($b['sort_key'] ?? '0000', $a['sort_key'] ?? '0000'));
        $esGlobalPalmares = array_slice($globalPalmares, 0, 12);

        $esMatches = $esTeam['show_matches']
            ? array_map(static fn(array $r): array => esports_match_view($r, $esLang), esports_match_rows($mysqli, $esTeam['id'], null, 6))
            : [];

        $esHubStats = [
            'divisions' => $activeDivCount,
            'players' => $totalActivePlayers,
            'trophies' => count($globalPalmares),
            'matches' => count($esMatches),
        ];

        $pageTitle = $esTeamTitle . ' · Esports';
        $pageDescription = $esTeam['tagline'] !== '' ? $esTeam['tagline'] : $esTeam['description'];
        $pageImage = $esTeam['cover'] ?: $esTeam['logo'];
        $bodyStyle = $esTeam['style'];

        include __DIR__ . '/../partials/top.php';
        include __DIR__ . '/../partials/hub.php';
        include __DIR__ . '/../partials/bottom.php';
        return;
    }

    /* ── 2. Ricerca divisione (con redirect 301 per vecchi link /ohpy/{player}) */
    $esDivision = null;
    foreach ($visibleDivisions as $cand) {
        if ($cand['slug'] === $esDivisionSlug) {
            $esDivision = $cand;
            break;
        }
    }

    if (!$esDivision && $esPlayerSlug === '' && $esDivisionSlug !== '') {
        // Controlla se è un vecchio link diretto a un player (/it/ohpy/{player})
        foreach ($allPlayerRows as $pr) {
            if (strtolower((string)$pr['slug']) === $esDivisionSlug) {
                $dId = (int)($pr['divisione_id'] ?? 0);
                if (isset($divById[$dId])) {
                    $target = '/' . $esLang . '/ohpy/' . rawurlencode($divById[$dId]['slug']) . '/' . rawurlencode((string)$pr['slug']);
                    header('Location: ' . $target, true, 301);
                    exit;
                }
            }
        }
    }

    if (!$esDivision) {
        http_response_code(404);
        $pageTitle = $S['not_found_title'];
        $bodyStyle = $esTeam['style'];
        include __DIR__ . '/../partials/top.php';
        $stateIcon = 'fa-solid fa-gamepad';
        $stateTitle = $S['not_found_title'];
        $stateText = $S['not_found_text'];
        $stateLink = ['href' => $esTeam['url'], 'label' => $S['back_to_team']];
        include __DIR__ . '/../partials/state.php';
        include __DIR__ . '/../partials/bottom.php';
        return;
    }

    // Roster e match della divisione selezionata
    $divPlayerRows = array_values(array_filter(
        $allPlayerRows,
        static fn(array $pr): bool => (int)($pr['divisione_id'] ?? 0) === $esDivision['id']
    ));
    $esPlayers = array_map(
        static fn(array $row): array => esports_player_view($row, $esLang, $esDivision['slug'], $esDivision['game_type']),
        $divPlayerRows
    );
    $esGroups = esports_group_players($esPlayers, $esDivision['show_ex'], $esIsStaff);
    $esOrdered = array_merge($esGroups['lineup'], $esGroups['bench'], $esGroups['former'], $esGroups['hidden']);
    $esVisibleDivisions = $visibleDivisions;

    /* ── 2A. Pagina del Player nella divisione (/it/ohpy/{div}/{player}) */
    if ($esPlayerSlug !== '') {
        $esPlayer = null;
        $esPosition = 0;
        foreach ($esOrdered as $esPosition => $candidate) {
            if ($candidate['slug'] === $esPlayerSlug) {
                $esPlayer = $candidate;
                break;
            }
        }

        if (!$esPlayer) {
            http_response_code(404);
            $pageTitle = $S['not_found_title'];
            $bodyStyle = $esDivision['style'];
            include __DIR__ . '/../partials/top.php';
            $stateIcon = 'fa-solid fa-user-slash';
            $stateTitle = $S['not_found_title'];
            $stateText = $S['not_found_text'];
            $stateLink = ['href' => $esDivision['url'], 'label' => $esDivision['name']];
            include __DIR__ . '/../partials/state.php';
            include __DIR__ . '/../partials/bottom.php';
            return;
        }

        $esCount = count($esOrdered);
        $esPrev = $esCount > 1 ? $esOrdered[($esPosition - 1 + $esCount) % $esCount] : null;
        $esNext = $esCount > 1 ? $esOrdered[($esPosition + 1) % $esCount] : null;
        $esOtherDivisions = esports_player_other_divisions($mysqli, $esTeam['id'], $esDivision['id'], $esPlayer['user_id'], $esLang, $esIsStaff);

        $pageTitle = $esPlayer['nickname'] . ' · ' . $esDivision['name'] . ' · ' . $esTeam['name'];
        $pageDescription = $esPlayer['tagline'] !== '' ? $esPlayer['tagline']
            : ($esPlayer['bio'] !== '' ? $esPlayer['bio'] : sprintf($S['player_fallback_desc'], $esPlayer['nickname'], $esPlayer['role_label'], $esTeam['label']));
        $pageImage = $esPlayer['photo'] !== '' ? $esPlayer['photo'] : ($esDivision['cover'] ?: ($esTeam['cover'] ?: $esTeam['logo']));
        if ($esPlayer['photo'] === '' || cripsum_og_local_file($esPlayer['photo']) !== null) {
            $pageImage = cripsum_og_card_entity_url($mysqli, 'ohpy', $esPlayer['id'], $esLang) ?: $pageImage;
        }
        $ogType = 'profile';
        $ogThemeColor = $esPlayer['accent_vars']['--es-accent'] ?? $esDivision['accent'];
        $bodyStyle = esports_style(array_merge($esDivision['vars'], $esPlayer['accent_vars']));

        include __DIR__ . '/../partials/top.php';
        include __DIR__ . '/../partials/player.php';
        include __DIR__ . '/../partials/bottom.php';
        return;
    }

    /* ── 2B. Pagina della Divisione (/it/ohpy/{div}) ────────────────── */
    $esDivisionMatches = array_map(
        static fn(array $r): array => esports_match_view($r, $esLang),
        esports_match_rows($mysqli, $esTeam['id'], $esDivision['id'], 8)
    );

    $pageTitle = $esDivision['name'] . ' · ' . $esTeamTitle;
    $pageDescription = $esDivision['tagline'] !== '' ? $esDivision['tagline'] : ($esDivision['description'] ?: $esTeam['tagline']);
    $pageImage = $esDivision['cover'] ?: ($esDivision['logo'] ?: ($esTeam['cover'] ?: $esTeam['logo']));
    $bodyStyle = $esDivision['style'];

    include __DIR__ . '/../partials/top.php';
    include __DIR__ . '/../partials/roster.php';
    include __DIR__ . '/../partials/bottom.php';
    return;
}

/* ── Fallback Legacy (prima della migrazione multi-gioco) ───────────── */

$esDivision = null;
$esVisibleDivisions = [];
$esDivisionMatches = [];
$esOtherDivisions = [];
$legacyPlayerSlug = $esPlayerSlug !== '' ? $esPlayerSlug : $esDivisionSlug;

$esPlayers = array_map(
    static fn(array $row): array => esports_player_view($row, $esLang),
    esports_player_rows($mysqli, $esTeam['id'])
);
$esGroups = esports_group_players($esPlayers, $esTeam['show_ex'], $esIsStaff);
$esOrdered = array_merge($esGroups['lineup'], $esGroups['bench'], $esGroups['former'], $esGroups['hidden']);

if ($legacyPlayerSlug !== '') {
    $esPlayer = null;
    $esPosition = 0;
    foreach ($esOrdered as $esPosition => $candidate) {
        if ($candidate['slug'] === $legacyPlayerSlug) {
            $esPlayer = $candidate;
            break;
        }
    }

    if (!$esPlayer) {
        http_response_code(404);
        $pageTitle = $S['not_found_title'];
        $bodyStyle = $esTeam['style'];
        include __DIR__ . '/../partials/top.php';
        $stateIcon = 'fa-solid fa-user-slash';
        $stateTitle = $S['not_found_title'];
        $stateText = $S['not_found_text'];
        $stateLink = ['href' => $esTeam['url'], 'label' => $S['back_to_team']];
        include __DIR__ . '/../partials/state.php';
        include __DIR__ . '/../partials/bottom.php';
        return;
    }

    $esCount = count($esOrdered);
    $esPrev = $esCount > 1 ? $esOrdered[($esPosition - 1 + $esCount) % $esCount] : null;
    $esNext = $esCount > 1 ? $esOrdered[($esPosition + 1) % $esCount] : null;

    $pageTitle = $esPlayer['nickname'] . ' · ' . $esTeam['name'];
    $pageDescription = $esPlayer['tagline'] !== '' ? $esPlayer['tagline']
        : ($esPlayer['bio'] !== '' ? $esPlayer['bio'] : sprintf($S['player_fallback_desc'], $esPlayer['nickname'], $esPlayer['role_label'], $esTeam['label']));
    $pageImage = $esPlayer['photo'] !== '' ? $esPlayer['photo'] : ($esTeam['cover'] ?: $esTeam['logo']);
    if ($esPlayer['photo'] === '' || cripsum_og_local_file($esPlayer['photo']) !== null) {
        $pageImage = cripsum_og_card_entity_url($mysqli, 'ohpy', $esPlayer['id'], $esLang) ?: $pageImage;
    }
    $ogType = 'profile';
    $ogThemeColor = $esPlayer['accent_vars']['--es-accent'] ?? null;
    $bodyStyle = esports_style(array_merge($esTeam['vars'], $esPlayer['accent_vars']));

    include __DIR__ . '/../partials/top.php';
    include __DIR__ . '/../partials/player.php';
    include __DIR__ . '/../partials/bottom.php';
    return;
}

$pageTitle = $esTeamTitle . ' · ' . $esTeam['game'];
$pageDescription = $esTeam['tagline'] !== '' ? $esTeam['tagline'] : $esTeam['description'];
$pageImage = $esTeam['cover'] ?: $esTeam['logo'];
$bodyStyle = $esTeam['style'];

include __DIR__ . '/../partials/top.php';
include __DIR__ . '/../partials/roster.php';
include __DIR__ . '/../partials/bottom.php';
