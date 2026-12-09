<?php

declare(strict_types=1);

/**
 * Cripsum™ — Classifica Unificata (API)
 *
 * GET /api/leaderboard.php
 *   ?tab=collection|tower|duels|godo|achievements|minigames|economy|community
 *   &sub=...
 *   &period=sempre|mese|settimana   (solo per minigames:animespot)
 *   &scope=global|friends
 *   &limit=50|100
 *   &q=...
 *   &lang=it|en
 *
 * Restituisce:
 *   - podium: Top 3 con cosmetici COSM_KEYS_CARD (cornice, nome, titolo, badge, tema card)
 *   - rows:   righe #4..limit (o risultati filtrati da q mantenendo la posizione reale) con COSM_KEYS_ROW
 *   - me:     la riga dell'utente loggato (posizione reale, valore, distacco da chi lo precede o segue)
 *   - meta:   totale catalogo/achievement, stagione attiva, stato disponibilita'
 *   - cosm_assets: fogli/script cosmetici solo se almeno un giocatore esposto ha un look
 */

require_once __DIR__ . '/../config/session_init.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/cosmetics/public.php';

mysqli_report(MYSQLI_REPORT_OFF);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, private');

$userId = isLoggedIn() ? (int)($_SESSION['user_id'] ?? 0) : 0;

// Solo lettura: libera subito il lock di sessione per non rallentare altre tab.
if (function_exists('cripsum_release_session')) {
    cripsum_release_session();
}

$lang = strtolower(trim((string)($_GET['lang'] ?? 'it'))) === 'en' ? 'en' : 'it';
$isEn = $lang === 'en';

$tab = strtolower(trim((string)($_GET['tab'] ?? 'collection')));
$allowedTabs = ['collection', 'tower', 'duels', 'godo', 'achievements', 'minigames', 'economy', 'community'];
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'collection';
}

$sub = strtolower(trim((string)($_GET['sub'] ?? '')));
$period = strtolower(trim((string)($_GET['period'] ?? 'sempre')));
if (!in_array($period, ['sempre', 'mese', 'settimana'], true)) {
    $period = 'sempre';
}

$scope = strtolower(trim((string)($_GET['scope'] ?? 'global')));
if ($scope !== 'friends' || $userId <= 0) {
    $scope = 'global';
}

$limit = (int)($_GET['limit'] ?? 50);
$limit = $limit > 50 ? 100 : max(10, min(50, $limit));
$q = trim((string)($_GET['q'] ?? ''));

/* ── Helpers DB sicuri ─────────────────────────────────────────────────── */

$tableCache = [];
$hasTable = static function (mysqli $m, string $table) use (&$tableCache): bool {
    if (array_key_exists($table, $tableCache)) {
        return $tableCache[$table];
    }
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        return $tableCache[$table] = false;
    }
    try {
        $stmt = $m->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1');
        if (!$stmt) {
            return $tableCache[$table] = false;
        }
        $stmt->bind_param('s', $table);
        $stmt->execute();
        $res = $stmt->get_result();
        $ok = (bool)($res && $res->fetch_row());
        $stmt->close();
        return $tableCache[$table] = $ok;
    } catch (Throwable $e) {
        return $tableCache[$table] = false;
    }
};

$colCache = [];
$hasCol = static function (mysqli $m, string $table, string $col) use (&$colCache): bool {
    $k = $table . '.' . $col;
    if (array_key_exists($k, $colCache)) {
        return $colCache[$k];
    }
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table) || !preg_match('/^[a-zA-Z0-9_]+$/', $col)) {
        return $colCache[$k] = false;
    }
    try {
        $stmt = $m->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1');
        if (!$stmt) {
            return $colCache[$k] = false;
        }
        $stmt->bind_param('ss', $table, $col);
        $stmt->execute();
        $res = $stmt->get_result();
        $ok = (bool)($res && $res->fetch_row());
        $stmt->close();
        return $colCache[$k] = $ok;
    } catch (Throwable $e) {
        return $colCache[$k] = false;
    }
};

$fetchAll = static function (mysqli $m, string $sql, string $types = '', array $params = []): array {
    $stmt = $m->prepare($sql);
    if (!$stmt) {
        return [];
    }
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    if (!$stmt->execute()) {
        $stmt->close();
        return [];
    }
    $res = $stmt->get_result();
    $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();
    return $rows;
};

$fetchOne = static function (mysqli $m, string $sql, string $types = '', array $params = []) use ($fetchAll): ?array {
    $rows = $fetchAll($m, $sql, $types, $params);
    return $rows[0] ?? null;
};

$duelRank = static function (int $rating) use ($isEn): array {
    $tiers = [
        [1900, 'leggenda', 'Leggenda', 'Legend'],
        [1600, 'campione', 'Campione', 'Champion'],
        [1400, 'diamante', 'Diamante', 'Diamond'],
        [1200, 'oro',      'Oro',      'Gold'],
        [1000, 'argento',  'Argento',  'Silver'],
        [0,    'bronzo',   'Bronzo',   'Bronze'],
    ];
    foreach ($tiers as [$min, $key, $it, $en]) {
        if ($rating >= $min) {
            return ['key' => $key, 'label' => $isEn ? $en : $it];
        }
    }
    return ['key' => 'bronzo', 'label' => $isEn ? 'Bronze' : 'Bronzo'];
};

$normalizeEntry = static function (array $r, int $position, string $displayVal, array $extra = []): array {
    $uid = (int)$r['id'];
    $uname = (string)$r['username'];
    $dname = trim((string)($r['display_name'] ?? ''));
    return [
        'position' => $position,
        'id' => $uid,
        'username' => $uname,
        'display_name' => $dname !== '' ? $dname : $uname,
        'avatar' => '/includes/get_pfp.php?id=' . $uid . '&size=128',
        'is_premium' => (int)($r['is_premium'] ?? 0) === 1,
        'value' => $r['value'] ?? 0,
        'display_value' => $displayVal,
        'extra' => $extra,
    ];
};

$fmtNum = static fn (int $n): string => number_format($n, 0, $isEn ? '.' : ',', $isEn ? ',' : '.');
$fmtTimeMs = static function (int $ms): string {
    if ($ms <= 0) {
        return '00:00.00';
    }
    $totalSec = intdiv($ms, 1000);
    $centis = intdiv($ms % 1000, 10);
    $mins = intdiv($totalSec, 60);
    $secs = $totalSec % 60;
    return sprintf('%02d:%02d.%02d', $mins, $secs, $centis);
};

try {
    if (!isset($mysqli) || !($mysqli instanceof mysqli)) {
        throw new RuntimeException('Database unavailable');
    }
    @$mysqli->set_charset('utf8mb4');

    $friendIds = null;
    if ($scope === 'friends' && $userId > 0) {
        $ids = [$userId];
        if ($hasTable($mysqli, 'friendships')) {
            foreach ($fetchAll(
                $mysqli,
                'SELECT IF(user_one_id = ?, user_two_id, user_one_id) AS fid FROM friendships WHERE user_one_id = ? OR user_two_id = ? LIMIT 400',
                'iii',
                [$userId, $userId, $userId]
            ) as $fr) {
                $fid = (int)($fr['fid'] ?? 0);
                if ($fid > 0) {
                    $ids[] = $fid;
                }
            }
        }
        $friendIds = array_values(array_unique($ids));
    }

    $scopeClause = static function (string $alias = 'u') use ($friendIds): array {
        if ($friendIds === null) {
            return ['', '', []];
        }
        $ph = implode(',', array_fill(0, count($friendIds), '?'));
        return [" AND {$alias}.id IN ($ph)", str_repeat('i', count($friendIds)), $friendIds];
    };

    $hasDisplayName = $hasCol($mysqli, 'utenti', 'display_name');
    $displaySelect = $hasDisplayName ? 'MAX(u.display_name) AS display_name' : 'NULL AS display_name';
    $displaySelectFlat = $hasDisplayName ? 'u.display_name' : 'NULL AS display_name';

    $allRows = [];
    $meta = [
        'tab' => $tab,
        'sub' => $sub,
        'scope' => $scope,
        'available' => true,
        'lower_is_better' => false,
        'total_players' => 0,
    ];

    [$scSql, $scTypes, $scParams] = $scopeClause('u');
    $notBanned = 'COALESCE(u.isBannato, 0) = 0';

    /* ── 1. COLLEZIONE (Personaggi unici / Casse aperte) ──────────────── */
    if ($tab === 'collection') {
        $sub = $sub === 'boxes' ? 'boxes' : 'unique';
        $meta['sub'] = $sub;

        if ($sub === 'boxes') {
            $boxesExpr = function_exists('cripsum_boxes_sql') ? cripsum_boxes_sql($mysqli, 'up') : 'up.`quantità`';
            $rows = $fetchAll(
                $mysqli,
                "SELECT u.id, MAX(u.username) AS username, $displaySelect, MAX(COALESCE(u.is_premium, 0)) AS is_premium,
                        SUM($boxesExpr) AS value, COUNT(DISTINCT up.personaggio_id) AS unique_chars
                 FROM utenti u
                 JOIN utenti_personaggi up ON up.utente_id = u.id
                 WHERE $notBanned $scSql
                 GROUP BY u.id
                 HAVING value > 0
                 ORDER BY value DESC, u.id ASC
                 LIMIT 1500",
                $scTypes,
                $scParams
            );
            $meta['unit'] = $isEn ? 'boxes' : 'casse';
            foreach ($rows as $idx => $r) {
                $val = (int)$r['value'];
                $allRows[] = $normalizeEntry($r, $idx + 1, $fmtNum($val), [
                    'sub_text' => $fmtNum((int)$r['unique_chars']) . ($isEn ? ' unique characters' : ' personaggi unici'),
                ]);
            }
        } else {
            $catWhere = '';
            if ($hasCol($mysqli, 'personaggi', 'catalogo')) {
                $catWhere = "WHERE catalogo <> 'nascosto'";
            }
            $totalCatalog = (int)(($fetchOne($mysqli, "SELECT COUNT(*) AS c FROM personaggi $catWhere")['c'] ?? 0));
            $meta['catalog_total'] = $totalCatalog;
            $meta['unit'] = $isEn ? 'characters' : 'personaggi';

            $rows = $fetchAll(
                $mysqli,
                "SELECT u.id, MAX(u.username) AS username, $displaySelect, MAX(COALESCE(u.is_premium, 0)) AS is_premium,
                        COUNT(DISTINCT up.personaggio_id) AS value
                 FROM utenti u
                 JOIN utenti_personaggi up ON up.utente_id = u.id
                 WHERE $notBanned $scSql
                 GROUP BY u.id
                 HAVING value > 0
                 ORDER BY value DESC, u.id ASC
                 LIMIT 1500",
                $scTypes,
                $scParams
            );
            foreach ($rows as $idx => $r) {
                $val = (int)$r['value'];
                $pct = $totalCatalog > 0 ? min(100, round(($val / $totalCatalog) * 100, 1)) : 0;
                $allRows[] = $normalizeEntry($r, $idx + 1, $totalCatalog > 0 ? "{$val} / {$totalCatalog}" : $fmtNum($val), [
                    'pct' => $pct,
                    'sub_text' => $totalCatalog > 0 ? ($pct . '% ' . ($isEn ? 'catalog' : 'catalogo')) : '',
                ]);
            }
        }
    }

    /* ── 2. TORRE DEI DUELLI ──────────────────────────────────────────── */
    elseif ($tab === 'tower') {
        $meta['sub'] = 'floors';
        $meta['tower_max'] = 100;
        $meta['unit'] = $isEn ? 'floors' : 'piani';

        if (!$hasTable($mysqli, 'game_tower_progress')) {
            $meta['available'] = false;
        } else {
            $rows = $fetchAll(
                $mysqli,
                "SELECT u.id, u.username, $displaySelectFlat, COALESCE(u.is_premium, 0) AS is_premium,
                        p.best_floor AS value, p.wins, p.attempts, p.best_at
                 FROM game_tower_progress p
                 JOIN utenti u ON u.id = p.user_id
                 WHERE p.best_floor > 0 AND $notBanned $scSql
                 ORDER BY p.best_floor DESC, p.best_at ASC, u.id ASC
                 LIMIT 1500",
                $scTypes,
                $scParams
            );
            foreach ($rows as $idx => $r) {
                $floor = (int)$r['value'];
                $wins = (int)($r['wins'] ?? 0);
                $topped = $floor >= 100;
                $allRows[] = $normalizeEntry($r, $idx + 1, ($isEn ? 'Floor ' : 'Piano ') . $floor, [
                    'pct' => min(100, $floor),
                    'topped' => $topped,
                    'pill' => $topped ? ($isEn ? 'Top of the Tower' : 'In cima alla Torre') : null,
                    'pill_tone' => $topped ? 'gold' : null,
                    'sub_text' => $wins > 0 ? ($fmtNum($wins) . ($isEn ? ' tower wins' : ' vittorie in Torre')) : '',
                ]);
            }
        }
    }

    /* ── 3. DUELLI (Generale / Stagione / Sfida del giorno) ───────────── */
    elseif ($tab === 'duels') {
        if (!in_array($sub, ['overall', 'season', 'daily'], true)) {
            $sub = 'overall';
        }
        $meta['sub'] = $sub;

        // Verifica se c'e' una stagione aperta (cosi' la UI puo' mostrarne nome e scadenza).
        $openSeason = null;
        if ($hasTable($mysqli, 'game_seasons')) {
            $openSeason = $fetchOne($mysqli, "SELECT id, number, name, ends_at FROM game_seasons WHERE status = 'open' ORDER BY number DESC LIMIT 1");
        }
        $meta['active_season'] = $openSeason ? [
            'number' => (int)$openSeason['number'],
            'name' => (string)($openSeason['name'] ?? ''),
            'ends_at' => (string)($openSeason['ends_at'] ?? ''),
        ] : null;

        if ($sub === 'season') {
            $meta['unit'] = 'pt';
            if (!$openSeason || !$hasTable($mysqli, 'game_season_ratings')) {
                $meta['available'] = false;
            } else {
                $sid = (int)$openSeason['id'];
                $rows = $fetchAll(
                    $mysqli,
                    "SELECT u.id, u.username, $displaySelectFlat, COALESCE(u.is_premium, 0) AS is_premium,
                            r.rating AS value, r.peak, r.games, r.wins, r.losses
                     FROM game_season_ratings r
                     JOIN utenti u ON u.id = r.user_id
                     WHERE r.season_id = ? AND r.games > 0 AND $notBanned $scSql
                     ORDER BY r.rating DESC, r.peak DESC, r.wins DESC, u.id ASC
                     LIMIT 1500",
                    'i' . $scTypes,
                    array_merge([$sid], $scParams)
                );
                foreach ($rows as $idx => $r) {
                    $rating = (int)$r['value'];
                    $rk = $duelRank($rating);
                    $w = (int)($r['wins'] ?? 0);
                    $l = (int)($r['losses'] ?? 0);
                    $wr = ($w + $l) > 0 ? round(($w / ($w + $l)) * 100) : 0;
                    $allRows[] = $normalizeEntry($r, $idx + 1, $fmtNum($rating) . ' pt', [
                        'rank_key' => $rk['key'],
                        'pill' => $rk['label'],
                        'pill_tone' => 'tier-' . $rk['key'],
                        'sub_text' => "{$w}W – {$l}L ({$wr}%)",
                    ]);
                }
            }
        } elseif ($sub === 'daily') {
            $meta['unit'] = $isEn ? 'turns' : 'turni';
            $meta['lower_is_better'] = true;
            if (!$hasTable($mysqli, 'game_daily') || !$hasTable($mysqli, 'game_daily_results')) {
                $meta['available'] = false;
            } else {
                $today = date('Y-m-d');
                $dailyRow = $fetchOne($mysqli, 'SELECT id, day, title_it, title_en FROM game_daily WHERE day = ? ORDER BY id DESC LIMIT 1', 's', [$today]);
                if (!$dailyRow) {
                    $dailyRow = $fetchOne($mysqli, 'SELECT id, day, title_it, title_en FROM game_daily ORDER BY day DESC, id DESC LIMIT 1');
                }
                if ($dailyRow) {
                    $did = (int)$dailyRow['id'];
                    $meta['daily_day'] = (string)$dailyRow['day'];
                    $meta['daily_title'] = (string)($isEn ? ($dailyRow['title_en'] ?: $dailyRow['title_it']) : ($dailyRow['title_it'] ?: $dailyRow['title_en']));

                    $rows = $fetchAll(
                        $mysqli,
                        "SELECT u.id, u.username, $displaySelectFlat, COALESCE(u.is_premium, 0) AS is_premium,
                                r.best_turns AS value, r.completed, r.attempts
                         FROM game_daily_results r
                         JOIN utenti u ON u.id = r.user_id
                         WHERE r.daily_id = ? AND r.best_turns IS NOT NULL AND $notBanned $scSql
                         ORDER BY r.completed DESC, r.best_turns ASC, COALESCE(r.best_at, r.updated_at) ASC, u.id ASC
                         LIMIT 1500",
                        'i' . $scTypes,
                        array_merge([$did], $scParams)
                    );
                    foreach ($rows as $idx => $r) {
                        $turns = (int)$r['value'];
                        $done = (int)($r['completed'] ?? 0) === 1;
                        $att = (int)($r['attempts'] ?? 1);
                        $allRows[] = $normalizeEntry($r, $idx + 1, $turns . ' ' . ($turns === 1 ? ($isEn ? 'turn' : 'turno') : ($isEn ? 'turns' : 'turni')), [
                            'pill' => $done ? ($isEn ? 'Goal cleared' : 'Obiettivo centrato') : ($isEn ? 'Victory' : 'Vittoria'),
                            'pill_tone' => $done ? 'ok' : null,
                            'sub_text' => $att . ' ' . ($att === 1 ? ($isEn ? 'attempt' : 'tentativo') : ($isEn ? 'attempts' : 'tentativi')),
                        ]);
                    }
                }
            }
        } else {
            $meta['unit'] = 'pt';
            if (!$hasTable($mysqli, 'game_player_stats')) {
                $meta['available'] = false;
            } else {
                $hasWL = $hasCol($mysqli, 'game_player_stats', 'wins') && $hasCol($mysqli, 'game_player_stats', 'losses');
                $wlCols = $hasWL ? ', s.wins, s.losses' : ', 0 AS wins, 0 AS losses';
                $rows = $fetchAll(
                    $mysqli,
                    "SELECT u.id, u.username, $displaySelectFlat, COALESCE(u.is_premium, 0) AS is_premium,
                            s.rating AS value, s.games_played $wlCols
                     FROM game_player_stats s
                     JOIN utenti u ON u.id = s.user_id
                     WHERE s.games_played > 0 AND $notBanned $scSql
                     ORDER BY s.rating DESC, wins DESC, u.id ASC
                     LIMIT 1500",
                    $scTypes,
                    $scParams
                );
                foreach ($rows as $idx => $r) {
                    $rating = (int)$r['value'];
                    $rk = $duelRank($rating);
                    $w = (int)($r['wins'] ?? 0);
                    $l = (int)($r['losses'] ?? 0);
                    $g = (int)($r['games_played'] ?? 0);
                    $subText = $hasWL && ($w + $l) > 0
                        ? "{$w}W – {$l}L (" . round(($w / ($w + $l)) * 100) . '%)'
                        : $fmtNum($g) . ($isEn ? ' matches' : ' partite');
                    $allRows[] = $normalizeEntry($r, $idx + 1, $fmtNum($rating) . ' pt', [
                        'rank_key' => $rk['key'],
                        'pill' => $rk['label'],
                        'pill_tone' => 'tier-' . $rk['key'],
                        'sub_text' => $subText,
                    ]);
                }
            }
        }
    }

    /* ── 3b. GODO! (Vittorie: Totale / Classica / Spietata) ───────────── */
    // Contano solo le mani con almeno due persone al tavolo: l'allenamento
    // coi bot finisce in practice_games (includes/godo/finish.php). Finche'
    // GODO! e' in beta per lo staff la classifica la vede solo lo staff.
    elseif ($tab === 'godo') {
        $sub = in_array($sub, ['classic', 'ruthless'], true) ? $sub : 'total';
        $meta['sub'] = $sub;
        $meta['unit'] = $isEn ? 'wins' : 'vittorie';

        require_once __DIR__ . '/../includes/godo/db.php';
        if (!$hasTable($mysqli, 'godo_player_stats') || !godo_open_for($mysqli)) {
            $meta['available'] = false;
        } else {
            [$winCol, $gameCol] = [
                'total' => ['wins', 'games'],
                'classic' => ['wins_classic', 'games_classic'],
                'ruthless' => ['wins_ruthless', 'games_ruthless'],
            ][$sub];
            $rows = $fetchAll(
                $mysqli,
                "SELECT u.id, u.username, $displaySelectFlat, COALESCE(u.is_premium, 0) AS is_premium,
                        s.$winCol AS value, s.$gameCol AS games, s.cur_streak
                 FROM godo_player_stats s
                 JOIN utenti u ON u.id = s.user_id
                 WHERE s.$winCol > 0 AND $notBanned $scSql
                 ORDER BY s.$winCol DESC, s.$gameCol ASC, u.id ASC
                 LIMIT 1500",
                $scTypes,
                $scParams
            );
            foreach ($rows as $idx => $r) {
                $wins = (int)$r['value'];
                $games = max($wins, (int)($r['games'] ?? 0));
                $streak = (int)($r['cur_streak'] ?? 0);
                $rate = $games > 0 ? (int)round($wins / $games * 100) : 0;
                $allRows[] = $normalizeEntry($r, $idx + 1, $fmtNum($wins) . ' ' . ($wins === 1 ? ($isEn ? 'win' : 'vittoria') : ($isEn ? 'wins' : 'vittorie')), [
                    // Niente barra: la percentuale di vittorie non e' un traguardo da riempire.
                    // La serie in corso conta su tutte le modalita': la pillola solo nel Totale.
                    'pill' => $sub === 'total' && $streak >= 3 ? ($isEn ? $streak . ' in a row' : $streak . ' di fila') : null,
                    'pill_tone' => $sub === 'total' && $streak >= 3 ? 'gold' : null,
                    'sub_text' => $fmtNum($games) . ' ' . ($games === 1 ? ($isEn ? 'game' : 'partita') : ($isEn ? 'games' : 'partite')) . ' · ' . $rate . '% ' . ($isEn ? 'won' : 'vinte'),
                ]);
            }
        }
    }

    /* ── 4. ACHIEVEMENT (Punti Tier / Sbloccati) ──────────────────────── */
    elseif ($tab === 'achievements') {
        $sub = $sub === 'count' ? 'count' : 'points';
        $meta['sub'] = $sub;

        if (!$hasTable($mysqli, 'utenti_achievement') || !$hasTable($mysqli, 'achievement')) {
            $meta['available'] = false;
        } else {
            $hasPunti = $hasCol($mysqli, 'achievement', 'punti');
            $hasLivello = $hasCol($mysqli, 'achievement', 'livello');

            $totRow = $fetchOne(
                $mysqli,
                $hasPunti
                    ? 'SELECT COUNT(*) AS cnt, COALESCE(SUM(GREATEST(punti, 0)), 0) AS pts FROM achievement'
                    : 'SELECT COUNT(*) AS cnt, COUNT(*) * 100 AS pts FROM achievement'
            );
            $totalAch = (int)($totRow['cnt'] ?? 0);
            $totalPts = (int)($totRow['pts'] ?? 0);
            $meta['achievements_total'] = $totalAch;
            $meta['points_total'] = $totalPts;
            $meta['unit'] = $sub === 'points' ? 'pt' : ($isEn ? 'unlocked' : 'sbloccati');

            $ptsExpr = $hasPunti ? 'COALESCE(SUM(GREATEST(a.punti, 0)), 0)' : 'COUNT(DISTINCT ua.achievement_id) * 100';
            $highExpr = $hasLivello ? "SUM(a.livello IN ('platino', 'diamante'))" : '0';
            $orderExpr = $sub === 'points'
                ? 'points DESC, unlocked DESC, u.id ASC'
                : 'unlocked DESC, points DESC, u.id ASC';

            $rows = $fetchAll(
                $mysqli,
                "SELECT u.id, MAX(u.username) AS username, $displaySelect, MAX(COALESCE(u.is_premium, 0)) AS is_premium,
                        COUNT(DISTINCT ua.achievement_id) AS unlocked,
                        $ptsExpr AS points,
                        $highExpr AS high_tier
                 FROM utenti u
                 JOIN utenti_achievement ua ON ua.utente_id = u.id
                 JOIN achievement a ON a.id = ua.achievement_id
                 WHERE $notBanned $scSql
                 GROUP BY u.id
                 HAVING unlocked > 0
                 ORDER BY $orderExpr
                 LIMIT 1500",
                $scTypes,
                $scParams
            );

            foreach ($rows as $idx => $r) {
                $unlocked = (int)$r['unlocked'];
                $pts = (int)$r['points'];
                $pct = $totalAch > 0 ? min(100, round(($unlocked / $totalAch) * 100, 1)) : 0;
                $r['value'] = $sub === 'points' ? $pts : $unlocked;

                $displayVal = $sub === 'points'
                    ? $fmtNum($pts) . ' pt'
                    : ($totalAch > 0 ? "{$unlocked} / {$totalAch}" : $fmtNum($unlocked));

                $subText = $sub === 'points'
                    ? ($totalAch > 0 ? "{$unlocked} / {$totalAch} ({$pct}%)" : $fmtNum($unlocked) . ($isEn ? ' unlocked' : ' sbloccati'))
                    : ($fmtNum($pts) . ' pt · ' . $pct . '%');

                $allRows[] = $normalizeEntry($r, $idx + 1, $displayVal, [
                    'pct' => $pct,
                    'sub_text' => $subText,
                ]);
            }
        }
    }

    /* ── 5. MINIGIOCHI (Pullspot / Cripsumdle / Animespot / Goon) ─────── */
    elseif ($tab === 'minigames') {
        if (!in_array($sub, ['pullspot', 'cripsumdle', 'animespot', 'goon'], true)) {
            $sub = 'pullspot';
        }
        $meta['sub'] = $sub;

        if ($sub === 'pullspot') {
            $meta['period'] = $period;
            $meta['unit'] = $isEn ? 'guessed' : 'indovinati';
            $table = 'pullspot_partite';

            if (!$hasTable($mysqli, $table)) {
                $meta['available'] = false;
            } else {
                $tsCol = $hasCol($mysqli, $table, 'creato_il')
                    ? 'creato_il'
                    : ($hasCol($mysqli, $table, 'created_at') ? 'created_at' : null);

                $wherePeriod = '';
                $pTypes = '';
                $pParams = [];
                if ($tsCol !== null && $period !== 'sempre') {
                    $since = $period === 'settimana'
                        ? date('Y-m-d H:i:s', time() - 7 * 86400)
                        : date('Y-m-d H:i:s', time() - 30 * 86400);
                    $wherePeriod = "p.`$tsCol` >= ? AND ";
                    $pTypes = 's';
                    $pParams[] = $since;
                }

                $rows = $fetchAll(
                    $mysqli,
                    "SELECT u.id, MAX(u.username) AS username, $displaySelect, MAX(COALESCE(u.is_premium, 0)) AS is_premium,
                            SUM(p.esito = 'vinto') AS value,
                            COUNT(*) AS giocate,
                            AVG(CASE WHEN p.esito = 'vinto' THEN p.tentativi_usati END) AS avg_att
                     FROM `$table` p
                     JOIN utenti u ON u.id = p.utente_id
                     WHERE {$wherePeriod}{$notBanned} $scSql
                     GROUP BY u.id
                     HAVING value > 0
                     ORDER BY value DESC, avg_att ASC, u.id ASC
                     LIMIT 1500",
                    $pTypes . $scTypes,
                    array_merge($pParams, $scParams)
                );
                foreach ($rows as $idx => $r) {
                    $val = (int)$r['value'];
                    $played = max(1, (int)$r['giocate']);
                    $wr = (int)round(($val / $played) * 100);
                    $avg = $r['avg_att'] !== null ? number_format((float)$r['avg_att'], 1, $isEn ? '.' : ',', '') : '';
                    $subParts = [
                        "{$wr}%",
                        $fmtNum($played) . ($isEn ? ' games' : ' partite'),
                    ];
                    if ($avg !== '') {
                        $subParts[] = ($isEn ? 'avg ' : 'media ') . $avg . ($isEn ? ' tries' : ' tent.');
                    }
                    $allRows[] = $normalizeEntry($r, $idx + 1, $fmtNum($val) . ' ' . ($isEn ? 'wins' : 'vinte'), [
                        'sub_text' => implode(' · ', $subParts),
                    ]);
                }
            }
        } elseif ($sub === 'cripsumdle') {
            $meta['period'] = $period;
            $meta['unit'] = $isEn ? 'wins' : 'vinte';
            $table = 'cripsumdle_partite';

            if (!$hasTable($mysqli, $table)) {
                $meta['available'] = false;
            } else {
                $wherePeriod = '';
                $pTypes = '';
                $pParams = [];
                if ($period !== 'sempre') {
                    $since = $period === 'settimana'
                        ? date('Y-m-d H:i:s', time() - 7 * 86400)
                        : date('Y-m-d H:i:s', time() - 30 * 86400);
                    $wherePeriod = 'p.creato_il >= ? AND ';
                    $pTypes = 's';
                    $pParams[] = $since;
                }

                $rows = $fetchAll(
                    $mysqli,
                    "SELECT u.id, MAX(u.username) AS username, $displaySelect, MAX(COALESCE(u.is_premium, 0)) AS is_premium,
                            SUM(p.esito = 'vinto') AS value,
                            COUNT(*) AS giocate,
                            AVG(CASE WHEN p.esito = 'vinto' THEN p.tentativi_usati END) AS avg_att,
                            SUM(p.esito = 'vinto' AND p.is_daily = 1) AS daily_wins
                     FROM `$table` p
                     JOIN utenti u ON u.id = p.utente_id
                     WHERE {$wherePeriod}{$notBanned} $scSql
                     GROUP BY u.id
                     HAVING value > 0
                     ORDER BY value DESC, avg_att ASC, u.id ASC
                     LIMIT 1500",
                    $pTypes . $scTypes,
                    array_merge($pParams, $scParams)
                );
                foreach ($rows as $idx => $r) {
                    $val = (int)$r['value'];
                    $played = max(1, (int)$r['giocate']);
                    $wr = (int)round(($val / $played) * 100);
                    $avg = $r['avg_att'] !== null ? number_format((float)$r['avg_att'], 1, $isEn ? '.' : ',', '') : '';
                    $subParts = [
                        "{$wr}%",
                        $fmtNum($played) . ($isEn ? ' games' : ' partite'),
                    ];
                    if ($avg !== '') {
                        $subParts[] = ($isEn ? 'avg ' : 'media ') . $avg . ($isEn ? ' tries' : ' tent.');
                    }
                    $allRows[] = $normalizeEntry($r, $idx + 1, $fmtNum($val) . ' ' . ($isEn ? 'wins' : 'vinte'), [
                        'sub_text' => implode(' · ', $subParts),
                    ]);
                }
            }
        } elseif ($sub === 'animespot') {
            $meta['period'] = $period;
            $meta['unit'] = $isEn ? 'guessed' : 'indovinate';

            $table = 'animespot_partite';
            if (file_exists(__DIR__ . '/../includes/animespot_helpers.php')) {
                require_once __DIR__ . '/../includes/animespot_helpers.php';
                if (defined('ANIMESPOT_TABLE_GAMES')) {
                    $table = (string)ANIMESPOT_TABLE_GAMES;
                }
            }

            if (!$hasTable($mysqli, $table)) {
                $meta['available'] = false;
            } else {
                $since = '1970-01-01 00:00:00';
                if ($period === 'settimana') {
                    $since = date('Y-m-d H:i:s', time() - 7 * 86400);
                } elseif ($period === 'mese') {
                    $since = date('Y-m-d H:i:s', time() - 30 * 86400);
                }
                $rows = $fetchAll(
                    $mysqli,
                    "SELECT u.id, MAX(u.username) AS username, $displaySelect, MAX(COALESCE(u.is_premium, 0)) AS is_premium,
                            SUM(p.esito = 'vinto') AS value,
                            COALESCE(SUM(p.punti), 0) AS punti,
                            COUNT(*) AS giocate,
                            MAX(p.creato_il) AS ultima
                     FROM `$table` p
                     JOIN utenti u ON u.id = p.utente_id
                     WHERE p.creato_il >= ? AND $notBanned $scSql
                     GROUP BY u.id
                     HAVING value > 0
                     ORDER BY value DESC, punti DESC, ultima ASC, u.id ASC
                     LIMIT 1500",
                    's' . $scTypes,
                    array_merge([$since], $scParams)
                );
                foreach ($rows as $idx => $r) {
                    $val = (int)$r['value'];
                    $pts = (int)$r['punti'];
                    $allRows[] = $normalizeEntry($r, $idx + 1, $fmtNum($val) . ' ' . ($isEn ? 'songs' : 'sigle'), [
                        'sub_text' => $fmtNum($pts) . ' pt · ' . $fmtNum((int)$r['giocate']) . ($isEn ? ' games' : ' partite'),
                    ]);
                }
            }
        } else {
            $meta['unit'] = 'click';
            if (!$hasCol($mysqli, 'utenti', 'clickgoon')) {
                $meta['available'] = false;
            } else {
                $rows = $fetchAll(
                    $mysqli,
                    "SELECT u.id, u.username, $displaySelectFlat, COALESCE(u.is_premium, 0) AS is_premium,
                            u.clickgoon AS value
                     FROM utenti u
                     WHERE u.clickgoon > 0 AND $notBanned $scSql
                     ORDER BY u.clickgoon DESC, u.id ASC
                     LIMIT 1500",
                    $scTypes,
                    $scParams
                );
                foreach ($rows as $idx => $r) {
                    $val = (int)$r['value'];
                    $allRows[] = $normalizeEntry($r, $idx + 1, $fmtNum($val) . ' click');
                }
            }
        }
    }

    /* ── 6. ECONOMIA (Godos / Godo Shards) ────────────────────────────── */
    elseif ($tab === 'economy') {
        $sub = $sub === 'shards' ? 'shards' : 'godos';
        $meta['sub'] = $sub;
        $col = $sub === 'shards' ? 'godoshards_balance' : 'soldi';
        $meta['unit'] = $sub === 'shards' ? 'Godo Shards' : 'Godos';
        $meta['currency_icon'] = $sub === 'shards' ? '/img/godoshards.png' : '/img/godos.png';

        if (!$hasCol($mysqli, 'utenti', $col)) {
            $meta['available'] = false;
        } else {
            $rows = $fetchAll(
                $mysqli,
                "SELECT u.id, u.username, $displaySelectFlat, COALESCE(u.is_premium, 0) AS is_premium,
                        u.`$col` AS value
                 FROM utenti u
                 WHERE u.`$col` > 0 AND $notBanned $scSql
                 ORDER BY u.`$col` DESC, u.id ASC
                 LIMIT 1500",
                $scTypes,
                $scParams
            );
            foreach ($rows as $idx => $r) {
                $val = (int)$r['value'];
                $allRows[] = $normalizeEntry($r, $idx + 1, $fmtNum($val), [
                    'currency_icon' => $meta['currency_icon'],
                ]);
            }
        }
    }

    /* ── 7. COMMUNITY (Missioni / Visite profilo) ─────────────────────── */
    elseif ($tab === 'community') {
        $sub = $sub === 'views' ? 'views' : 'missions';
        $meta['sub'] = $sub;

        if ($sub === 'views') {
            $meta['unit'] = $isEn ? 'views' : 'visite';
            if (!$hasCol($mysqli, 'utenti', 'profile_views')) {
                $meta['available'] = false;
            } else {
                $rows = $fetchAll(
                    $mysqli,
                    "SELECT u.id, u.username, $displaySelectFlat, COALESCE(u.is_premium, 0) AS is_premium,
                            u.profile_views AS value
                     FROM utenti u
                     WHERE u.profile_views > 0 AND $notBanned $scSql
                     ORDER BY u.profile_views DESC, u.id ASC
                     LIMIT 1500",
                    $scTypes,
                    $scParams
                );
                foreach ($rows as $idx => $r) {
                    $val = (int)$r['value'];
                    $allRows[] = $normalizeEntry($r, $idx + 1, $fmtNum($val) . ' ' . ($isEn ? 'views' : 'visite'));
                }
            }
        } else {
            $meta['unit'] = $isEn ? 'missions' : 'missioni';
            $mUser = $hasCol($mysqli, 'user_missions', 'user_id') ? 'user_id' : ($hasCol($mysqli, 'user_missions', 'utente_id') ? 'utente_id' : null);
            $mDone = $hasCol($mysqli, 'user_missions', 'completata') ? 'completata' : ($hasCol($mysqli, 'user_missions', 'completed') ? 'completed' : null);

            if ($mUser === null || $mDone === null) {
                $meta['available'] = false;
            } else {
                $rows = $fetchAll(
                    $mysqli,
                    "SELECT u.id, MAX(u.username) AS username, $displaySelect, MAX(COALESCE(u.is_premium, 0)) AS is_premium,
                            SUM(m.`$mDone` = 1) AS value
                     FROM utenti u
                     JOIN user_missions m ON m.`$mUser` = u.id
                     WHERE $notBanned $scSql
                     GROUP BY u.id
                     HAVING value > 0
                     ORDER BY value DESC, u.id ASC
                     LIMIT 1500",
                    $scTypes,
                    $scParams
                );
                foreach ($rows as $idx => $r) {
                    $val = (int)$r['value'];
                    $allRows[] = $normalizeEntry($r, $idx + 1, $fmtNum($val));
                }
            }
        }
    }

    /* ── Calcolo posizione utente loggato + distacco ──────────────────── */
    $meta['total_players'] = count($allRows);
    $me = null;
    $meIdx = null;
    if ($userId > 0) {
        foreach ($allRows as $idx => $entry) {
            if ($entry['id'] === $userId) {
                $meIdx = $idx;
                $me = $entry;
                break;
            }
        }
        if ($me !== null && $meIdx !== null) {
            $lowerBetter = !empty($meta['lower_is_better']);
            if ($meIdx > 0) {
                $prev = $allRows[$meIdx - 1];
                $diff = $lowerBetter
                    ? max(0, (int)$me['value'] - (int)$prev['value'])
                    : max(0, (int)$prev['value'] - (int)$me['value']);
                $me['gap'] = [
                    'kind' => 'behind',
                    'target_position' => $prev['position'],
                    'target_username' => $prev['display_name'],
                    'diff' => $diff,
                    'diff_display' => $fmtNum($diff),
                ];
            } elseif (count($allRows) > 1) {
                $next = $allRows[1];
                $lead = $lowerBetter
                    ? max(0, (int)$next['value'] - (int)$me['value'])
                    : max(0, (int)$me['value'] - (int)$next['value']);
                $me['gap'] = [
                    'kind' => 'leader',
                    'target_position' => 2,
                    'target_username' => $next['display_name'],
                    'diff' => $lead,
                    'diff_display' => $fmtNum($lead),
                ];
            }
        }
    }

    /* ── Filtro ricerca (mantiene le posizioni reali!) ────────────────── */
    $isSearch = $q !== '';
    if ($isSearch) {
        $qLower = strtolower($q);
        $filtered = array_values(array_filter($allRows, static function (array $e) use ($qLower): bool {
            return stripos($e['username'], $qLower) !== false
                || stripos($e['display_name'], $qLower) !== false
                || ('#' . $e['id']) === $qLower;
        }));
        $podium = [];
        $rowsOut = array_slice($filtered, 0, $limit);
        $meta['has_more'] = count($filtered) > $limit;
        $meta['filtered_total'] = count($filtered);
    } else {
        $podium = array_slice($allRows, 0, 3);
        $rowsOut = array_slice($allRows, 3, max(0, $limit - 3));
        $meta['has_more'] = count($allRows) > $limit;
    }

    /* ── Cosmetici Shop Godos: Podio (CARD con k) + Righe & Me (ROW) ──── */
    $podiumIds = array_column($podium, 'id');
    $rowIds = array_merge(array_column($rowsOut, 'id'), $me ? [$me['id']] : []);

    $cosmCard = $podiumIds ? cosm_public_renders($mysqli, $podiumIds, COSM_KEYS_CARD) : [];
    $cosmRow = $rowIds ? cosm_public_renders($mysqli, $rowIds, COSM_KEYS_ROW) : [];

    foreach ($podium as &$entry) {
        if (isset($cosmCard[$entry['id']])) {
            $entry['cosm'] = $cosmCard[$entry['id']];
        }
    }
    unset($entry);

    foreach ($rowsOut as &$entry) {
        if (isset($cosmRow[$entry['id']])) {
            $entry['cosm'] = $cosmRow[$entry['id']];
        }
    }
    unset($entry);

    if ($me !== null) {
        if (isset($cosmRow[$me['id']])) {
            $me['cosm'] = $cosmRow[$me['id']];
        } elseif (isset($cosmCard[$me['id']])) {
            $me['cosm'] = $cosmCard[$me['id']];
        }
    }

    $hasAnyCosm = !empty($cosmCard) || !empty($cosmRow);

    echo json_encode([
        'ok' => true,
        'meta' => $meta,
        'is_search' => $isSearch,
        'podium' => $podium,
        'rows' => $rowsOut,
        'me' => $me,
        'logged_in' => $userId > 0,
    ] + ($hasAnyCosm ? ['cosm_assets' => cosm_public_assets(['board-cosm.css'])] : []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => $isEn ? 'Unable to load leaderboard.' : 'Impossibile caricare la classifica.',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
