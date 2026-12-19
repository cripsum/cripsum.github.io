<?php
declare(strict_types=1);

/**
 * Il bot si presenta e dice quale canale è collegato alla chat globale.
 *
 * POST { guild_id, channel_id, channel_name }
 * → { paused, last_discord_id, queued }: se fermarsi, da dove riprendere e
 *   quanti messaggi del sito aspettano (il campanello può essersi perso).
 */

require_once __DIR__ . '/_bridge.php';

$guildId = bot_snowflake('guild_id');
$channelId = bot_snowflake('channel_id');
$channelName = bot_text('channel_name', 100);

try {
    bot_json(['ok' => true, 'available' => true, 'queued' => dcb_queued($mysqli)] + dcb_hello($mysqli, $guildId, $channelId, $channelName));
} catch (Throwable $e) {
    error_log('[chat discord] hello: ' . $e->getMessage());
    bot_fail('Hello failed.', 500);
}
