<?php
declare(strict_types=1);

/**
 * Le reazioni messe o tolte su Discord ai messaggi della chat globale.
 *
 * POST { action: "add" | "remove", channel_id, message_id, user: { id, username, name, avatar }, emoji }
 * POST { action: "clear", channel_id, message_id, emoji? }   tutte, o tutte quelle di un'emoji
 *
 * `emoji` è l'emoji vera, oppure il nome di una personalizzata.
 */

require_once __DIR__ . '/_bridge.php';

$input = bot_input();
$action = (string)($input['action'] ?? '');
$channelId = bot_snowflake('channel_id');
$discordMessageId = bot_snowflake('message_id');

if ((dcb_state($mysqli)['channel_id'] ?? null) !== $channelId) {
    bot_json(['ok' => true, 'available' => true, 'stored' => false, 'reason' => 'channel']);
}
if (!dcb_reactions_ready($mysqli)) {
    bot_json(['ok' => true, 'available' => true, 'stored' => false, 'reason' => 'migration']);
}

$emoji = mb_substr(mb_scrub((string)($input['emoji'] ?? ''), 'UTF-8'), 0, 50, 'UTF-8');

try {
    if ($action === 'clear') {
        bot_json(['ok' => true, 'available' => true, 'stored' => dcb_clear_reactions($mysqli, $discordMessageId, $emoji)]);
    }
    $user = is_array($input['user'] ?? null) ? $input['user'] : [];
    if (!in_array($action, ['add', 'remove'], true) || !preg_match('/^\d{15,25}$/', (string)($user['id'] ?? ''))) {
        bot_fail('Invalid reaction.', 400);
    }
    bot_json(['ok' => true, 'available' => true] + dcb_reaction($mysqli, $discordMessageId, $user, $emoji, $action === 'add'));
} catch (Throwable $e) {
    error_log('[chat discord] reazione: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    bot_fail('Could not store the reaction.', 500);
}
