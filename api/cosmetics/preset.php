<?php
/**
 * Shop Godos — i look salvati (preset), al massimo 10 a persona.
 *
 * POST JSON (token CSRF in X-CSRF-Token):
 *   {action: "create", name}            salva il look di adesso
 *   {action: "rename", id, name}
 *   {action: "delete", id}
 *   {action: "order", ids: [3, 1, 2]}
 * Per indossarne uno: api/cosmetics/equip.php con preset_id.
 */
require_once __DIR__ . '/../../includes/cosmetics/api.php';

[$mysqli, $user, $input, $lang] = cosm_api_begin('POST');

cosm_api_run($lang, static function () use ($mysqli, $user, $input): array {
    $id = (int)($input['id'] ?? 0);
    switch ((string)($input['action'] ?? '')) {
        case 'create':
            $preset = cosm_preset_create($mysqli, $user['id'], (string)($input['name'] ?? ''));
            break;
        case 'rename':
            cosm_preset_rename($mysqli, $user['id'], $id, (string)($input['name'] ?? ''));
            break;
        case 'delete':
            cosm_preset_delete($mysqli, $user['id'], $id);
            break;
        case 'order':
            cosm_preset_order($mysqli, $user['id'], is_array($input['ids'] ?? null) ? $input['ids'] : []);
            break;
        default:
            throw new CosmError('richiesta', 400);
    }
    return ['presets' => cosm_presets($mysqli, $user['id'])] + (isset($preset) ? ['created' => $preset] : []);
});
