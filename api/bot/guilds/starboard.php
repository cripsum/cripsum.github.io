<?php
declare(strict_types=1);

/**
 * Quali messaggi sono gia' in bacheca.
 *
 * GET  ?guild_id=…                                              i piu' recenti
 * POST {action: add, guild_id, message_id, star_message_id}
 * POST {action: remove, guild_id, message_id}
 *
 * Solo gli ID: il testo del messaggio resta su Discord.
 */

require_once __DIR__ . '/../bootstrap.php';

bot_require_key();

if (!auth_table_exists($mysqli, 'discord_starboard')) {
    bot_json(['ok' => true, 'available' => false, 'entries' => []]);
}

const STARBOARD_MAX = 5000;

$guildId = bot_snowflake('guild_id');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $limit = STARBOARD_MAX;
    $stmt = $mysqli->prepare('SELECT message_id, star_message_id FROM discord_starboard WHERE guild_id = ? ORDER BY created_at DESC LIMIT ?');
    $stmt->bind_param('si', $guildId, $limit);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    bot_json([
        'ok' => true,
        'available' => true,
        'entries' => array_map(static fn(array $row): array => [(string)$row['message_id'], (string)$row['star_message_id']], $rows),
    ]);
}

bot_require_method('POST');

$action = bot_text('action', 10, true);
$messageId = bot_snowflake('message_id');

if ($action === 'add') {
    $starMessageId = bot_snowflake('star_message_id');

    $stmt = $mysqli->prepare(
        'INSERT INTO discord_starboard (guild_id, message_id, star_message_id) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE star_message_id = VALUES(star_message_id)'
    );
    $stmt->bind_param('sss', $guildId, $messageId, $starMessageId);
    $ok = $stmt->execute();
    $stmt->close();

    bot_json(['ok' => $ok, 'available' => true]);
}

if ($action === 'remove') {
    $stmt = $mysqli->prepare('DELETE FROM discord_starboard WHERE guild_id = ? AND message_id = ?');
    $stmt->bind_param('ss', $guildId, $messageId);
    $ok = $stmt->execute();
    $stmt->close();

    bot_json(['ok' => $ok, 'available' => true]);
}

bot_fail('Unknown action.', 400);
