<?php

declare(strict_types=1);

/**
 * Shop Godos — l'area «Cosmetici» dell'editor profilo e le note «un posto,
 * un effetto» nelle aree Aspetto ed Effetti (fase B4, piano § 5.2 e § 7.4).
 *
 * includes/profile_editor/page.php chiama cosm_editor_state(): se restituisce
 * null (shop chiuso e non staff, tabelle non pronte, staff che modifica il
 * profilo di un altro) l'editor resta esattamente quello di prima.
 * Il guardaroba e' assets/cosmetics/wardrobe.js (lo stesso dello shop),
 * il collegamento con l'editor assets/cosmetics/editor-cosm.js.
 */

require_once __DIR__ . '/state.php';
require_once __DIR__ . '/render.php';
require_once __DIR__ . '/public.php';

/** Lo stato del guardaroba per l'editor, o null se l'area non va mostrata. */
function cosm_editor_state(mysqli $mysqli, int $userId, string $lang): ?array
{
    $role = (string)($_SESSION['ruolo'] ?? '');
    // Prima il controllo leggero (come la pagina dello shop): chi non e' staff
    // a shop chiuso non tocca nemmeno le tabelle.
    if ($userId <= 0 || (!cosm_shop_open_light($mysqli) && !cosm_is_staff($role))) {
        return null;
    }
    try {
        if (!cosm_ready($mysqli)) {
            return null;
        }
        $nameCol = auth_column_exists($mysqli, 'utenti', 'display_name') ? 'display_name' : 'NULL';
        $shardsCol = auth_column_exists($mysqli, 'utenti', 'godoshards_balance') ? 'godoshards_balance' : '0';
        $me = cosm_row($mysqli, "SELECT id, username, ruolo, soldi, $shardsCol AS shards, $nameCol AS display_name FROM utenti WHERE id = ? LIMIT 1", 'i', [$userId]);
        if (!$me || !cosm_can_use($mysqli, (string)$me['ruolo'])) {
            return null;
        }
        $state = cosm_state_payload($mysqli, [
            'id' => $userId,
            'soldi' => (int)($me['soldi'] ?? 0),
            'shards' => (int)($me['shards'] ?? 0),
            'staff' => cosm_is_staff((string)$me['ruolo']),
        ], $lang);
        $username = (string)$me['username'];
        $state['me'] = [
            'id' => $userId,
            'username' => $username,
            'name' => trim((string)($me['display_name'] ?? '')) !== '' ? trim((string)$me['display_name']) : $username,
            'avatar' => '/includes/get_pfp.php?id=' . $userId . '&size=256',
            'avatar_s' => '/includes/get_pfp.php?id=' . $userId . '&size=96',
        ];
        return $state;
    } catch (Throwable $e) {
        error_log('[cosm] editor: ' . $e->getMessage());
        return null;
    }
}

/** Quali caselle occupa il look di adesso: ['frame' => true, ...]. */
function cosm_editor_worn(array $state): array
{
    $slots = $state['loadout']['slots'] ?? [];
    $worn = [];
    foreach (['frame', 'profile_fx', 'name_style', 'card_theme', 'entrance'] as $slot) {
        $worn[$slot] = !empty($slots[$slot]);
    }
    return $worn;
}

/**
 * Una nota «un posto, un effetto» dentro un gruppo dell'editor: si vede solo
 * quando la casella dello shop e' occupata (editor-cosm.js la tiene
 * aggiornata dopo ogni cambio nel guardaroba) e ha il pulsante per togliere il pezzo.
 */
function pe_cosm_note(array $state, string $slot, string $text, string $button): void
{
    $worn = cosm_editor_worn($state);
    echo '<div class="pe-cosm-note" data-cosm-note="' . cosm_h($slot) . '"' . (empty($worn[$slot]) ? ' hidden' : '') . '>'
        . '<i class="fa-solid fa-store" aria-hidden="true"></i>'
        . '<p>' . cosm_h($text) . '</p>'
        . '<button type="button" class="pe-link" data-cosm-off="' . cosm_h($slot) . '">' . cosm_h($button) . '</button>'
        . '</div>';
}

/* ── R9: l'area «Cosmetici» unita e i badge accanto al nome ─────────────
 * Nell'editor le scelte dello Shop non si salvano piu' subito: stanno in tre
 * campi nascosti del form (cosm_slots, cosm_name_badges, cosm_site_badges) e
 * nell'interruttore cosm_card_all (il tema della card su tutte le card),
 * viaggiano con la bozza (l'anteprima le disegna con cosm_draft_render) e si
 * salvano con «Salva» (api/update_profile.php chiama cosm_editor_apply). */

/**
 * I badge accanto al nome di chi non li ha mai scelti: quelli che il profilo
 * mostra oggi nella card (stessa scelta e ordine della sezione Badge, i
 * primi 4 per chi non e' Premium), o nessuno se la card non li mostrava.
 * $badges: profile_list_all_user_badges() (badge_source, id, selected, sort_order).
 */
function cosm_legacy_name_badges(array $profile, array $badges, bool $isPremium): array
{
    $display = (string)($profile['profile_badges_display'] ?? 'both');
    $shown = (int)($profile['profile_show_badges'] ?? 1) === 1;
    if (!$shown || !in_array($display, ['both', 'card_only'], true)) {
        return [];
    }
    $selected = array_values(array_filter($badges, static fn(array $b): bool => (int)($b['selected'] ?? 0) === 1));
    usort($selected, static fn(array $a, array $b): int => (int)($a['sort_order'] ?? 999) <=> (int)($b['sort_order'] ?? 999));
    $refs = array_map(static fn(array $b): string => (($b['badge_source'] ?? '') === 'custom' ? 'c:' : 'a:') . (int)$b['id'], $selected);
    return array_slice($refs, 0, $isPremium ? COSM_NAME_BADGES_MAX : 4);
}

/** I valori di partenza dei tre campi nascosti: il look salvato (con i badge di prima se mai scelti). */
function cosm_editor_initial(array $loadout, array $legacyNames): array
{
    $slots = [];
    foreach (COSM_SLOTS as $slot => $column) {
        if ($column !== null) {
            $slots[$slot] = $loadout['slots'][$slot] ?? null;
        }
    }
    $names = !empty($loadout['badges_set']) ? array_values($loadout['badges'] ?? []) : $legacyNames;
    if (isset($loadout['site_badges'])) {
        $site = array_values(array_intersect($loadout['site_badges'], $names));
    } else {
        $site = !empty($loadout['badges_set']) ? array_slice($names, 0, COSM_SITE_BADGES_MAX) : [];
    }
    return ['slots' => $slots, 'names' => $names, 'site' => $site];
}

/**
 * Legge i campi dal form o dalla bozza. null se non ci sono (editor senza
 * area, staff sul profilo di un altro). card_all null = l'interruttore non c'era
 * (migrazione da lanciare, shop chiuso): resta la scelta salvata. Con $strict lancia CosmError sui valori sbagliati.
 */
function cosm_editor_parse(array $input, bool $strict): ?array
{
    if (!isset($input['cosm_slots'], $input['cosm_name_badges'], $input['cosm_site_badges'])) {
        return null;
    }
    $decode = static function ($raw) use ($strict): array {
        $v = json_decode(is_string($raw) ? $raw : '', true);
        if (!is_array($v)) {
            if ($strict) {
                throw new CosmError('richiesta', 400);
            }
            return [];
        }
        return $v;
    };
    $slots = [];
    foreach ($decode($input['cosm_slots']) as $slot => $id) {
        if (!is_string($slot) || !cosm_slot_valid($slot) || !cosm_slot_equippable($slot)) {
            if ($strict) {
                throw new CosmError('tipo_sbagliato', 400);
            }
            continue;
        }
        $slots[$slot] = $id === null || (int)$id <= 0 ? null : (int)$id;
    }
    $names = cosm_badge_refs_clean($decode($input['cosm_name_badges']), $strict);
    $site = cosm_badge_refs_clean($decode($input['cosm_site_badges']), $strict, COSM_SITE_BADGES_MAX);
    if ($strict && array_diff($site, $names)) {
        throw new CosmError('richiesta', 400);
    }
    return ['slots' => $slots, 'names' => $names, 'site' => array_values(array_intersect($site, $names)),
        'card_all' => isset($input['cosm_card_all']) ? (string)$input['cosm_card_all'] === '1' : null];
}

/**
 * Il look della bozza controllato: solo pezzi propri nel posto giusto, solo
 * badge propri. Con $strict un valore sbagliato lancia, senza lo scarta.
 * [slots, names, site, owned badges]
 */
function cosm_editor_checked(mysqli $mysqli, int $userId, array $wanted, bool $strict): array
{
    $items = cosm_items($mysqli);
    $owned = cosm_owned($mysqli, $userId);
    $current = cosm_loadout($mysqli, $userId)['slots'];
    $slots = $current;
    foreach ($wanted['slots'] as $slot => $id) {
        if ($id === null) {
            $slots[$slot] = null;
            continue;
        }
        $ok = isset($items[$id]) && $items[$id]['slot'] === $slot && !empty($owned[$id]);
        if (!$ok && $strict) {
            throw new CosmError(isset($items[$id]) && $items[$id]['slot'] === $slot ? 'non_tuo' : 'tipo_sbagliato', 403);
        }
        $slots[$slot] = $ok ? $id : ($current[$slot] ?? null);
    }
    $ownedBadges = cosm_badges_owned($mysqli, $userId);
    $names = [];
    foreach ($wanted['names'] as $ref) {
        if (isset($ownedBadges[$ref])) {
            $names[] = $ref;
        } elseif ($strict) {
            throw new CosmError('badge_non_tuo', 403);
        }
    }
    $site = array_values(array_intersect($wanted['site'], $names));
    return [$slots, $names, $site, $ownedBadges];
}

/** «Salva» dell'editor: mette il look della bozza. Il loadout salvato, o null se nel form non c'era. */
function cosm_editor_apply(mysqli $mysqli, int $userId, array $post): ?array
{
    $wanted = cosm_editor_parse($post, true);
    if ($wanted === null || !cosm_ready($mysqli)) {
        return null;
    }
    [$slots, $names, $site, $ownedBadges] = cosm_editor_checked($mysqli, $userId, $wanted, true);
    return cosm_loadout_save($mysqli, $userId, $slots, $names, $ownedBadges, $site, $wanted['card_all']);
}

/** Il render della bozza per l'anteprima (chiavi del profilo), senza salvare niente. null = usa quello salvato. */
function cosm_draft_render(mysqli $mysqli, int $userId, array $draft): ?array
{
    try {
        $wanted = cosm_editor_parse($draft, false);
        if ($wanted === null || !cosm_ready($mysqli)) {
            return null;
        }
        [$slots, $names, $site, $ownedBadges] = cosm_editor_checked($mysqli, $userId, $wanted, false);
        $items = cosm_items($mysqli);
        $sets = cosm_sets($mysqli);
        $nameInfo = array_map(static fn(string $ref): array => $ownedBadges[$ref], $names);
        $siteInfo = array_map(static fn(string $ref): array => $ownedBadges[$ref], $site);
        $cardAll = cosm_loadout_has_card_all($mysqli) && ($wanted['card_all'] ?? cosm_loadout($mysqli, $userId)['card_all']);
        $render = cosm_render_build($slots, $items, $sets, cosm_loadout_set($slots, $items, $sets), $nameInfo, $siteInfo, true, $cardAll);
        return ['render' => cosm_public_clean($render, COSM_KEYS_PROFILE)];
    } catch (Throwable $e) {
        error_log('[cosm] bozza: ' . $e->getMessage());
        return null;
    }
}
