<?php

declare(strict_types=1);

/**
 * Shop Godos — i cosmetici visti dagli altri (fase B4): profilo, chat
 * globale, scheda utente, classifiche.
 *
 * Si legge solo il «render» salvato nel guardaroba
 * (user_cosmetic_loadout.render, vedi loadout.php): una query per pagina o
 * per gruppo di righe, nessuna tabella creata. Se le tabelle non ci sono
 * ancora o la lettura non riesce, niente cosmetici: la pagina resta quella
 * di sempre. Chi non ha niente addosso non ha una riga con il render, quindi
 * nel suo markup e nei suoi dati non cambia niente.
 *
 * Il disegno sta in render.php (PHP) e in assets/cosmetics/cosmetics.js (JS).
 */

require_once __DIR__ . '/render.php';
require_once __DIR__ . '/../badge_art.php';

/** Le parti del look che servono in ogni posto (piano § 5). */
const COSM_KEYS_PROFILE = ['f', 'x', 'n', 'ti', 'k', 'ka', 'e', 'b', 's', 'm', 'pb', 'pc'];
const COSM_KEYS_CHAT = ['f', 'n', 'ti', 'b', 'c'];
const COSM_KEYS_CARD = ['f', 'n', 'ti', 'b', 'k'];
const COSM_KEYS_ROW = ['f', 'n', 'ti', 'b'];
/** GODO!: il retro delle carte (al tavolo, nello shop, nell'editor). I profili non lo chiedono. */
const COSM_KEYS_SLEEVE = ['sl'];

/** Un pezzo del render ripulito: modello, tavolozza, rarita' (e i nomi per il titolo). $slot: per i pezzi su misura (R8). */
function cosm_public_piece($piece, bool $title = false, string $slot = ''): ?array
{
    if (!is_array($piece) || cosm_token($piece['t'] ?? '') === '') {
        return null;
    }
    $out = ['t' => cosm_token((string)$piece['t'])];
    if ($out['t'] === COSM_DESIGN_TEMPLATE) {
        $d = $slot !== '' ? cosm_design_clean($slot, $piece['d'] ?? null) : null;
        if ($d === null) {
            return null;
        }
        $out['d'] = $d;
    }
    if (!empty($piece['p']) && is_string($piece['p'])) {
        $palette = cosm_palette_list_clean($piece['p']);
        if ($palette !== '') {
            $out['p'] = $palette;
        }
    }
    if (in_array($piece['r'] ?? null, COSM_RARITIES, true)) {
        $out['r'] = $piece['r'];
    }
    if ($out['t'] !== COSM_DESIGN_TEMPLATE && ($tint = cosm_tint_clean($piece['h'] ?? null)) !== null) {
        $out['h'] = $tint; // varianti di colore
    }
    if ($title) {
        $out['it'] = trim((string)($piece['it'] ?? ''));
        $out['en'] = trim((string)($piece['en'] ?? '')) ?: $out['it'];
        if ($out['it'] === '' && $out['en'] === '') {
            return null;
        }
    }
    return $out;
}

/** «#aaa,#bbb» con soli colori #rrggbb (al massimo tre). */
function cosm_palette_list_clean(string $palette): string
{
    $ok = [];
    foreach (explode(',', $palette) as $color) {
        $color = strtolower(trim($color));
        if (preg_match('/^#[0-9a-f]{6}$/', $color)) {
            $ok[] = $color;
        }
    }
    return implode(',', array_slice($ok, 0, 3));
}

/** Il render ripulito con le sole chiavi chieste, o null se non resta niente. */
function cosm_public_clean($render, array $keys = COSM_KEYS_PROFILE): ?array
{
    if (!is_array($render)) {
        return null;
    }
    $out = [];
    $slotOf = ['f' => 'frame', 'x' => 'profile_fx', 'n' => 'name_style', 'k' => 'card_theme', 'c' => 'chat_flair', 'e' => 'entrance', 'sl' => 'card_sleeve'];
    foreach ($slotOf as $key => $slot) {
        if (in_array($key, $keys, true) && ($piece = cosm_public_piece($render[$key] ?? null, false, $slot)) !== null) {
            $out[$key] = $piece;
        }
    }
    // ka: il tema della card va su tutte le card del profilo, non solo sulla principale.
    if (in_array('ka', $keys, true) && !empty($render['ka']) && isset($out['k'])) {
        $out['ka'] = 1;
    }
    if (in_array('ti', $keys, true) && ($title = cosm_public_piece($render['ti'] ?? null, true, 'title')) !== null) {
        $out['ti'] = $title;
    }
    foreach (['b' => 3, 'pb' => 8] as $bKey => $bMax) {
    if (in_array($bKey, $keys, true) && !empty($render[$bKey]) && is_array($render[$bKey])) {
        $badges = [];
        foreach (array_slice($render[$bKey], 0, $bMax) as $b) {
            if (!is_array($b)) {
                continue;
            }
            $entry = ['it' => trim((string)($b['it'] ?? '')), 'en' => trim((string)($b['en'] ?? ''))];
            $entry['en'] = $entry['en'] ?: $entry['it'];
            // Solo indirizzi del sito (/img/…, non //altro-host) o https.
            if (!empty($b['img']) && is_string($b['img']) && preg_match('~^(/(?![/\\\\])|https://)[^\s"\'<>]*$~', $b['img'])) {
                // I disegni nostri si salvano con la versione di quel giorno: qui vale quella di oggi.
                $entry['img'] = preg_replace('~^(/img/badges/[a-z-]+\.svg)(\?.*)?$~', '$1?v=' . BADGE_ART_VERSION, $b['img']);
            } elseif (($b['k'] ?? '') === 'c' && ($art = badge_art_image((int)($b['i'] ?? 0), '', (string)($b['ic'] ?? ''))) !== '') {
                $entry['img'] = '/img/' . $art; // i look salvati prima avevano l'icona generica
            } elseif (!empty($b['ic'])) {
                $entry['ic'] = (string)preg_replace('/[^a-z0-9 -]/i', '', (string)$b['ic']);
            }
            if (!empty($b['c']) && preg_match('/^#[0-9a-f]{6}$/i', (string)$b['c'])) {
                $entry['c'] = strtolower((string)$b['c']);
            }
            if (in_array($b['k'] ?? null, ['c', 'a'], true) && (int)($b['i'] ?? 0) > 0) {
                $entry['k'] = $b['k'];
                $entry['i'] = (int)$b['i'];
            }
            $badges[] = $entry;
        }
        if ($badges) {
            $out[$bKey] = $badges;
        }
    }
    }
    // pc: i badge accanto al nome sono stati scelti (anche se nessuno).
    if (in_array('pc', $keys, true) && !empty($render['pc'])) {
        $out['pc'] = 1;
    }
    if (in_array('s', $keys, true) && cosm_token($render['s'] ?? '') !== '') {
        $out['s'] = cosm_token((string)$render['s']);
        $out['m'] = cosm_token((string)($render['m'] ?? '')) ?: $out['s'];
    }
    return $out ? $out : null;
}

/**
 * I render di piu' persone insieme: [user_id => render]. Chi non ha niente
 * addosso non compare. Non lancia mai.
 */
function cosm_public_renders(?mysqli $mysqli, array $userIds, array $keys = COSM_KEYS_ROW): array
{
    if (!$mysqli instanceof mysqli) {
        return [];
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn(int $id): bool => $id > 0)));
    if (!$ids) {
        return [];
    }
    $out = [];
    try {
        foreach (array_chunk($ids, 200) as $chunk) {
            $stmt = $mysqli->prepare('SELECT user_id, render FROM user_cosmetic_loadout WHERE render IS NOT NULL AND user_id IN ('
                . implode(',', array_fill(0, count($chunk), '?')) . ')');
            if (!$stmt) {
                return [];
            }
            $stmt->bind_param(str_repeat('i', count($chunk)), ...$chunk);
            if (!$stmt->execute()) {
                $stmt->close();
                return [];
            }
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $render = cosm_public_clean(json_decode((string)$row['render'], true), $keys);
                if ($render !== null) {
                    $out[(int)$row['user_id']] = $render;
                }
            }
            $stmt->close();
        }
    } catch (Throwable $e) {
        return [];
    }
    return $out;
}

function cosm_public_render(?mysqli $mysqli, int $userId, array $keys = COSM_KEYS_PROFILE): ?array
{
    return cosm_public_renders($mysqli, [$userId], $keys)[$userId] ?? null;
}

/**
 * La «Prova» sul proprio profilo (link «Vedilo sul mio profilo vero» dello
 * Shop Godos): il look di adesso con quei pezzi addosso, senza salvare
 * niente. Vale solo per chi guarda il proprio profilo e puo' usare lo shop.
 * $raw: id dei pezzi separati da virgole. null se non c'e' niente da provare.
 */
function cosm_profile_try(mysqli $mysqli, int $userId, ?string $role, string $raw): ?array
{
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', $raw)), static fn(int $id): bool => $id > 0))), 0, 8);
    if (!$ids) {
        return null;
    }
    try {
        require_once __DIR__ . '/schema.php';
        require_once __DIR__ . '/loadout.php';
        if (!cosm_ready($mysqli) || !cosm_can_use($mysqli, $role)) {
            return null;
        }
        $items = cosm_items($mysqli);
        $sets = cosm_sets($mysqli);
        $loadout = cosm_loadout($mysqli, $userId);
        $slots = $loadout['slots'];
        $staff = cosm_is_staff($role);
        $owned = null;
        $tried = 0;
        foreach ($ids as $id) {
            $item = $items[$id] ?? null;
            if (!$item) {
                continue;
            }
            if (((int)$item['active'] !== 1 || $item['archived_at'] !== null) && !$staff) {
                $owned ??= cosm_owned($mysqli, $userId);
                if (empty($owned[$id])) {
                    continue;
                }
            }
            $slot = $item['slot'] ?? null;
            if ($slot !== null && cosm_slot_equippable($slot)) {
                $slots[$slot] = $id;
                $tried++;
            }
        }
        if ($tried === 0) {
            return null;
        }
        $render = cosm_render_build($slots, $items, $sets, cosm_loadout_set($slots, $items, $sets), [], null, false, $loadout['card_all']) ?? [];
        foreach (['b', 'pb', 'pc'] as $bKey) { // i badge restano quelli salvati
            if (!empty($loadout['render'][$bKey])) {
                $render[$bKey] = $loadout['render'][$bKey];
            }
        }
        return cosm_public_clean($render);
    } catch (Throwable $e) {
        error_log('[cosm] prova sul profilo: ' . $e->getMessage());
        return null;
    }
}

/** Indirizzo di un file di assets/cosmetics con la data del file come versione. */
function cosm_asset_url(string $file): string
{
    $path = '/assets/cosmetics/' . ltrim($file, '/');
    if (function_exists('cripsum_asset')) {
        return cripsum_asset($path);
    }
    $stamp = @filemtime(__DIR__ . '/../..' . $path);
    return $path . '?v=' . ($stamp !== false ? $stamp : '1');
}

/**
 * Fogli e script per chi li carica a richiesta (scheda utente, classifiche
 * della Lootbox): arrivano nella risposta solo quando servono. $sheets: i
 * fogli in piu' dopo cosmetics.css (es. cosmetics-profile.css per i temi della card).
 */
function cosm_public_assets(array $sheets = []): array
{
    return [
        'css' => array_map('cosm_asset_url', array_merge(['cosmetics.css'], $sheets)),
        'js' => [cosm_asset_url('cosmetics.js')],
    ];
}
