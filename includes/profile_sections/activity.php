<?php

/**
 * L'attivita' del profilo, presa dai fatti: achievement, personaggi rari,
 * post, edit, duelli vinti, progetti e contenuti nuovi. Prima mostrava le
 * righe di utenti_profile_activity («Updated profile»), che restano solo per
 * il Rewind.
 *
 * Il proprietario puo' nascondere un tipo dall'editor
 * (profile_sections_config, activity.hide). I pagamenti non ci sono mai.
 */

require_once __DIR__ . '/../gacha/config.php';

const PROFILE_ACTIVITY_TYPES = ['achievement', 'character', 'post', 'edit', 'duel', 'project', 'content'];
const PROFILE_ACTIVITY_ROWS = 8;

/** I nomi per l'editor. */
function profile_activity_labels(string $lang): array
{
    $en = $lang === 'en';
    return [
        'achievement' => $en ? 'Achievements unlocked' : 'Achievement sbloccati',
        'character' => $en ? 'Rare characters found' : 'Personaggi rari trovati',
        'post' => $en ? 'Posts published' : 'Post pubblicati',
        'edit' => $en ? 'Edits published' : 'Edit pubblicati',
        'duel' => $en ? 'Duels won' : 'Duelli vinti',
        'project' => $en ? 'New projects' : 'Progetti nuovi',
        'content' => $en ? 'New content' : 'Contenuti nuovi',
    ];
}

/** I tipi nascosti dal proprietario. */
function profile_activity_hidden(array $config): array
{
    $hide = $config['activity']['hide'] ?? [];
    return is_array($hide) ? array_values(array_intersect(PROFILE_ACTIVITY_TYPES, $hide)) : [];
}

/**
 * Le righe grezze di un tipo, dalla piu' recente: at (secondi), name, image, url, more.
 * Una tabella che manca spegne quel tipo e basta.
 */
function profile_activity_rows(mysqli $mysqli, string $type, int $userId, string $lang): array
{
    $en = $lang === 'en';
    $sql = match ($type) {
        'achievement' => "SELECT UNIX_TIMESTAMP(ua.data) AS at, a.nome, a.nome_en, a.img_url FROM utenti_achievement ua INNER JOIN achievement a ON a.id = ua.achievement_id WHERE ua.utente_id = ? AND ua.data IS NOT NULL ORDER BY ua.data DESC LIMIT 40",
        'character' => "SELECT UNIX_TIMESTAMP(up.data) AS at, p.nome, p.img_url, p.rarità AS rarita FROM utenti_personaggi up INNER JOIN personaggi p ON p.id = up.personaggio_id WHERE up.utente_id = ? AND up.data IS NOT NULL AND LOWER(REPLACE(p.rarità, ' ', '')) IN ('leggendario','speciale','segreto','theone') ORDER BY up.data DESC LIMIT 20",
        'post' => "(SELECT UNIX_TIMESTAMP(COALESCE(approvato_il, data_creazione)) AS at, id, titolo AS nome, is_spoiler, 'shitpost' AS dove FROM shitposts WHERE id_utente = ? AND approvato = 1 ORDER BY id DESC LIMIT 12)
            UNION ALL (SELECT UNIX_TIMESTAMP(COALESCE(approvato_il, data_creazione)) AS at, id, titolo AS nome, is_spoiler, 'rimasto' AS dove FROM toprimasti WHERE id_utente = ? AND approvato = 1 ORDER BY id DESC LIMIT 12)",
        'edit' => "SELECT UNIX_TIMESTAMP(e.pubblicato_at) AS at, e.titolo AS nome, e.titolo_en AS nome_en, e.copertina FROM edits e WHERE e.stato = 'pubblicato' AND e.pubblicato_at IS NOT NULL AND e.pubblicato_at <= NOW() AND EXISTS (SELECT 1 FROM utenti u WHERE u.id = ? AND u.ruolo = 'owner') ORDER BY e.pubblicato_at DESC LIMIT 12",
        'duel' => "SELECT UNIX_TIMESTAMP(finished_at) AS at FROM game_matches WHERE winner_id = ? AND status = 'finished' AND mode <> 'bot' AND finished_at IS NOT NULL ORDER BY finished_at DESC LIMIT 100",
        'project' => 'SELECT UNIX_TIMESTAMP(created_at) AS at, title AS nome, image_url, url FROM utenti_projects WHERE utente_id = ? AND is_visible = 1 ORDER BY created_at DESC LIMIT 12',
        'content' => 'SELECT UNIX_TIMESTAMP(created_at) AS at, title AS nome, thumbnail_url AS image_url, url FROM utenti_contents WHERE utente_id = ? AND is_visible = 1 ORDER BY created_at DESC LIMIT 12',
        default => null,
    };
    if ($sql === null) return [];

    try {
        $stmt = $mysqli->prepare($sql);
        if (!$stmt) return [];
        $type === 'post' ? $stmt->bind_param('ii', $userId, $userId) : $stmt->bind_param('i', $userId);
        $stmt->execute();
        $found = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    } catch (Throwable $e) {
        return [];
    }

    $rows = [];
    foreach ($found as $row) {
        $name = trim((string)($en && !empty($row['nome_en']) ? $row['nome_en'] : ($row['nome'] ?? '')));
        $item = ['at' => (int)$row['at'], 'name' => $name, 'image' => '', 'url' => '', 'more' => ''];
        if ($type === 'achievement') {
            $item['image'] = profile_badge_image($row);
        } elseif ($type === 'character') {
            $rarity = gacha_rarity_defs()[gacha_rarity_key((string)$row['rarita'])] ?? null;
            $item['name'] = implode(' ', array_filter([profile_character_name($name)[0], profile_character_name($name)[1] !== '' ? '(' . profile_character_name($name)[1] . ')' : '']));
            $item['image'] = profile_character_img_url($row);
            if ($rarity) $item['more'] = ', <span class="pf-act__rare" style="--rc:' . $rarity['color'] . '">' . profile_h($rarity[$lang]) . '</span>';
        } elseif ($type === 'post') {
            require_once __DIR__ . '/../community/community.php';
            $item['url'] = cm_post_url($row['dove'], (int)$row['id'], $lang);
            // Uno spoiler resta coperto anche qui.
            $item['image'] = (int)$row['is_spoiler'] === 1 ? '' : cm_media_url($row['dove'], (int)$row['id'], 0, 'thumb');
        } elseif ($type === 'edit') {
            $item['url'] = '/' . $lang . '/edits';
            require_once __DIR__ . '/../shop/shop_common.php';
            $item['image'] = shop_asset_url($row['copertina'] ?? '');
        } elseif ($type === 'project' || $type === 'content') {
            $item['image'] = (string)($row['image_url'] ?? '');
            $item['url'] = (string)($row['url'] ?? '');
        }
        $rows[] = $item;
    }
    return $rows;
}

/** La frase di una riga, gia' HTML. $n fatti dello stesso tipo nello stesso giorno. */
function profile_activity_sentence(string $type, int $n, array $first, string $lang): string
{
    $en = $lang === 'en';
    $one = '<b>' . profile_h($first['name'] !== '' ? $first['name'] : ($en ? 'untitled' : 'senza titolo')) . '</b>' . $first['more'];
    $many = static fn(string $it, string $other): string => '<b>' . $n . ' ' . ($en ? $other : $it) . '</b>';
    return match ($type) {
        'achievement' => $en ? 'Unlocked ' . ($n > 1 ? $many('', 'achievements') : $one) : 'Ha sbloccato ' . ($n > 1 ? $many('achievement', '') : $one),
        'character' => $en ? 'Found ' . ($n > 1 ? $many('', 'rare characters') : $one) : 'Ha trovato ' . ($n > 1 ? $many('personaggi rari', '') : $one),
        'post' => $en ? 'Posted ' . ($n > 1 ? $many('', 'posts') : $one) : 'Ha pubblicato ' . ($n > 1 ? $many('post', '') : $one),
        'edit' => $en ? 'Published ' . ($n > 1 ? $many('', 'edits') : 'the edit ' . $one) : 'Ha pubblicato ' . ($n > 1 ? $many('edit', '') : 'l\'edit ' . $one),
        'duel' => $en ? 'Won ' . ($n > 1 ? $many('', 'duels') : '<b>a duel</b>') : 'Ha vinto ' . ($n > 1 ? $many('duelli', '') : '<b>un duello</b>'),
        'project' => $en ? 'Added ' . ($n > 1 ? $many('', 'projects') : 'the project ' . $one) : 'Ha aggiunto ' . ($n > 1 ? $many('progetti', '') : 'il progetto ' . $one),
        default => $en ? 'Added ' . ($n > 1 ? $many('', 'pieces of content') : $one) : 'Ha aggiunto ' . ($n > 1 ? $many('contenuti', '') : $one),
    };
}

/**
 * I giorni con i loro fatti, gia' raggruppati: [['label' => 'Oggi', 'items' => [...]], ...].
 */
function profile_activity_days(mysqli $mysqli, int $userId, array $config, string $lang): array
{
    $zone = new DateTimeZone('Europe/Rome');
    $day = static fn(int $at): string => (new DateTimeImmutable('@' . $at))->setTimezone($zone)->format('Y-m-d');
    $groups = [];
    foreach (array_diff(PROFILE_ACTIVITY_TYPES, profile_activity_hidden($config)) as $type) {
        foreach (profile_activity_rows($mysqli, $type, $userId, $lang) as $row) {
            if ($row['at'] <= 0) continue;
            $key = $day($row['at']) . '|' . $type;
            $groups[$key] ??= ['type' => $type, 'at' => 0, 'rows' => []];
            $groups[$key]['at'] = max($groups[$key]['at'], $row['at']);
            $groups[$key]['rows'][] = $row;
        }
    }
    usort($groups, static fn(array $a, array $b): int => $b['at'] <=> $a['at']);

    $now = new DateTimeImmutable('now', $zone);
    $today = $now->format('Y-m-d');
    $yesterday = $now->modify('-1 day')->format('Y-m-d');
    $days = [];
    foreach (array_slice($groups, 0, PROFILE_ACTIVITY_ROWS) as $group) {
        $key = $day($group['at']);
        $days[$key] ??= [
            'label' => match ($key) {
                $today => $lang === 'en' ? 'Today' : 'Oggi',
                $yesterday => $lang === 'en' ? 'Yesterday' : 'Ieri',
                default => profile_section_date($group['at'], $lang, substr($key, 0, 4) !== substr($today, 0, 4)),
            },
            'items' => [],
        ];
        usort($group['rows'], static fn(array $a, array $b): int => $b['at'] <=> $a['at']);
        $first = $group['rows'][0];
        $n = count($group['rows']);
        $days[$key]['items'][] = [
            'type' => $group['type'],
            'html' => profile_activity_sentence($group['type'], $n, $first, $lang),
            'images' => array_slice(array_values(array_filter(array_column($group['rows'], 'image'))), 0, $n > 1 ? 2 : 1),
            'url' => $n === 1 ? $first['url'] : '',
            'time' => (new DateTimeImmutable('@' . $group['at']))->setTimezone($zone)->format('H:i'),
        ];
    }
    return array_values($days);
}

function profile_section_activity(array $days, array $ctx): string
{
    if (!$days) return '';
    $icons = ['achievement' => 'fa-solid fa-trophy', 'character' => 'fa-solid fa-user-astronaut', 'post' => 'fa-solid fa-image', 'edit' => 'fa-solid fa-scissors', 'duel' => 'fa-solid fa-shield-halved', 'project' => 'fa-solid fa-cubes', 'content' => 'fa-solid fa-film'];
    $html = '<ol class="pf-act">';
    foreach ($days as $day) {
        $html .= '<li><h3>' . profile_h($day['label']) . '</h3><ul>';
        foreach ($day['items'] as $item) {
            $icon = $icons[$item['type']];
            $art = count($item['images']) > 1
                ? '<span class="pf-act__two">' . profile_section_image($item['images'][0], $icon) . profile_section_image($item['images'][1], $icon) . '</span>'
                : profile_section_image($item['images'][0] ?? '', $icon, $item['type'] === 'achievement' ? 'is-whole' : '');
            $text = '<span class="pf-act__tx">' . $item['html'] . '</span><time>' . $item['time'] . '</time>';
            $local = str_starts_with($item['url'], '/');
            $html .= '<li class="is-' . $item['type'] . '">' . ($item['url'] !== '' && ($local || profile_is_safe_url($item['url'], true))
                ? '<a href="' . profile_h(($local ? profile_activity_site() : '') . $item['url']) . '"' . ($local ? '' : ' target="_blank" rel="noopener noreferrer"') . '>' . $art . $text . '</a>'
                : '<div>' . $art . $text . '</div>') . '</li>';
        }
        $html .= '</ul></li>';
    }
    return profile_section_card('activity', $html . '</ol>', $ctx);
}

/** I profili stanno su bio.cripsum.com: post ed edit sono sul sito principale. */
function profile_activity_site(): string
{
    return cripsum_site() === "bio" ? rtrim(cripsum_main_url(), "/") : "";
}
