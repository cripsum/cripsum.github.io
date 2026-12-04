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
