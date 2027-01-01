<?php
declare(strict_types=1);

/**
 * Pubblicazione del messaggio di verifica.
 *
 * GET  ?guild=…                  dove sta adesso
 * POST {guild, channel_id}       lo pubblica, o lo riscrive sul posto se e'
 *                                gia' in quel canale
 *
 * Quali ruoli da' e toglie il pulsante non passa di qui: il bot li legge dalle
 * impostazioni salvate nel momento in cui qualcuno preme.
 */

require_once __DIR__ . '/bootstrap.php';

$user = botpanel_require_user($mysqli);
$guildId = botpanel_request_guild();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    ['access' => $access, 'input' => $input] = botpanel_begin_action($user, $guildId, 'send', 15);

    $saved = botpanel_settings($mysqli, $guildId)['verify'] ?? null;
    if ($saved === null || !$saved['enabled']) {
        botpanel_fail('not_saved', 'Salva e accendi il modulo prima di pubblicare.', 409);
    }

    $ctx = botpanel_validation_context(botpanel_meta($guildId), $access, true);
    $channelId = is_string($input['channel_id'] ?? null) ? $input['channel_id'] : '';
    $channel = $ctx['channels'][$channelId] ?? null;

    if (!$channel || !in_array($channel['kind'] ?? '', ['text', 'announcement'], true) || empty($channel['bot']['view']) || empty($channel['bot']['send']) || empty($channel['bot']['embed'])) {
        botpanel_fail('invalid', 'Scegli un canale in cui Poppy può scrivere.', 422, ['errors' => ['channel_id' => 'channel']]);
    }

    // Lo stesso canale di prima: si riscrive il messaggio che c'e' gia'.
    $previous = botpanel_posts($mysqli, $guildId)['verify'] ?? null;
    $sameChannel = $previous !== null && $previous['channel_id'] === $channelId;

    $response = botpanel_bot_action('/v1/panel/verify/publish', $user, $guildId, [
        'channel_id' => $channelId,
        'message_id' => $sameChannel ? $previous['message_id'] : '',
    ]);

    botpanel_post_save($mysqli, $guildId, 'verify', (string)($response['channel_id'] ?? ''), (string)($response['message_id'] ?? ''));
    botpanel_audit($mysqli, $guildId, $user, 'verify', !empty($response['updated']) ? 'verify_update' : 'verify_publish', null, [
        'channel_id' => $channelId,
    ]);

    botpanel_json(['ok' => true, 'updated' => !empty($response['updated']), 'url' => botpanel_discord_url($response['url'] ?? '')]);
}

botpanel_access($user, $guildId);
cripsum_release_session();

$post = botpanel_posts($mysqli, $guildId)['verify'] ?? null;

botpanel_json([
    'ok' => true,
    'post' => $post === null ? null : $post + [
        'url' => 'https://discord.com/channels/' . $guildId . '/' . $post['channel_id'] . '/' . $post['message_id'],
    ],
]);
