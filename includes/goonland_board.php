<?php

declare(strict_types=1);

/**
 * GoonLand — la classifica «Top 10» del Generator, una sola per
 * it/goonland/goon-generator.php ed en/goonland/goon-generator.php.
 *
 * Shop Godos: chi ha un look lo porta anche qui, come nelle altre classifiche
 * (cornice sulla foto, stile leggero del nome, badge accanto; il titolo nella
 * colonna stretta non ci sta, come nei Duelli). I fogli dei cosmetici si
 * caricano solo se qualcuno in classifica ne ha uno.
 */

require_once __DIR__ . '/cosmetics/public.php';

/** I primi per click, con il look di chi ce l'ha ('cosm', altrimenti null). */
function goon_top_gooners(mysqli $mysqli, int $limit = 10): array
{
    $rows = [];
    $limit = max(1, min(50, $limit));
    $stmt = $mysqli->prepare('SELECT id, username, clickgoon FROM utenti WHERE clickgoon > 0 ORDER BY clickgoon DESC LIMIT ' . $limit);
    if (!$stmt) {
        error_log('Error preparing gooners leaderboard: ' . $mysqli->error);
        return [];
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();

    $cosm = cosm_public_renders($mysqli, array_column($rows, 'id'), COSM_KEYS_ROW);
    foreach ($rows as &$row) {
        $row['cosm'] = $cosm[(int)$row['id']] ?? null;
    }
    unset($row);
    return $rows;
}

function goon_board_has_cosm(array $rows): bool
{
    foreach ($rows as $row) {
        if (!empty($row['cosm'])) {
            return true;
        }
    }
    return false;
}

/** I fogli per il <head> (vuoto se nessuno ha un look). */
function goon_board_head(array $rows): string
{
    if (!goon_board_has_cosm($rows)) {
        return '';
    }
    return '<link rel="stylesheet" href="' . cosm_h(cosm_asset_url('cosmetics.css')) . '">'
        . '<link rel="stylesheet" href="' . cosm_h(cosm_asset_url('board-cosm.css')) . '">';
}

/** Lo script per la fine del <body> (vuoto se nessuno ha un look). */
function goon_board_foot(array $rows): string
{
    return goon_board_has_cosm($rows) ? '<script src="' . cosm_h(cosm_asset_url('cosmetics.js')) . '" defer></script>' : '';
}

/** La foto e il nome di una riga, con il look di chi ce l'ha. */
function goon_board_user(array $row, string $lang): string
{
    $id = (int)$row['id'];
    $name = (string)$row['username'];
    $c = $row['cosm'] ?? null;
    $frame = $c['f'] ?? null;
    $photo = '<span class="gl-rank-ava' . ($frame ? ' cosm-host' : '') . '" aria-hidden="true">'
        . '<img src="/includes/get_pfp.php?id=' . $id . '&amp;size=64" alt="" loading="lazy" decoding="async" onerror="this.style.visibility=\'hidden\'">'
        . ($frame ? cosm_html_frame($frame, 's') : '') . '</span>';
    if (!$c) {
        return $photo . '<span class="gl-rank-name">' . cosm_h($name) . '</span>';
    }
    return $photo . '<span class="gl-rank-name">' . (!empty($c['n']) ? cosm_html_name($name, $c['n'], true) : cosm_h($name)) . '</span>'
        . cosm_html_badges($c['b'] ?? null, $lang);
}
