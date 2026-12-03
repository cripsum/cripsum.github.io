<?php
/**
 * Shop Godos — cambia cosa hai addosso.
 *
 * POST JSON (token CSRF in X-CSRF-Token):
 *   {slot: "frame", item_id: 12}     mette un pezzo
 *   {slot: "frame", item_id: null}   svuota la casella
 *   {set_id: 3}                      mette tutto il Set (devi averlo intero)
 *   {preset_id: 7}                   indossa un look salvato
 *   {badges: ["c:4", "a:12"]}        i badge accanto al nome (al massimo 3;
 *                                    c = badge personalizzato, a = achievement)
 *
 * Risponde con il guardaroba aggiornato (slots, set_id della Risonanza, render).
 */
require_once __DIR__ . '/../../includes/cosmetics/api.php';

[$mysqli, $user, $input, $lang] = cosm_api_begin('POST');

cosm_api_run($lang, static function () use ($mysqli, $user, $input): array {
    if (!empty($input['preset_id'])) {
        $result = cosm_preset_apply($mysqli, $user['id'], (int)$input['preset_id']);
        return ['loadout' => cosm_api_loadout_view($result), 'skipped' => $result['skipped']];
    }
    if (array_key_exists('badges', $input)) {
        return ['loadout' => cosm_api_loadout_view(cosm_equip_badges($mysqli, $user['id'], is_array($input['badges']) ? $input['badges'] : []))];
    }
    if (!empty($input['set_id'])) {
        return ['loadout' => cosm_api_loadout_view(cosm_equip_set($mysqli, $user['id'], (int)$input['set_id']))];
    }
    if (!array_key_exists('slot', $input)) {
        throw new CosmError('richiesta', 400);
    }
    $itemId = isset($input['item_id']) && $input['item_id'] !== null ? (int)$input['item_id'] : null;
    return ['loadout' => cosm_api_loadout_view(cosm_equip($mysqli, $user['id'], (string)$input['slot'], $itemId ?: null))];
});
