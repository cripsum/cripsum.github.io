<?php
declare(strict_types=1);

/**
 * I livelli dei server.
 *
 * GET  ?guild_id=…                          tutti i punti di un server
 * POST {action: add, guild_id, people}      somma i punti guadagnati
 * POST {action: set, guild_id, discord_id, xp}   lo staff decide un totale
 *
 * Il bot tiene i punti in memoria: legge una volta all'avvio e scrive a gruppi
 * ogni dieci minuti. Qui si somma e basta; quale livello sia lo sa il bot.
 */

require_once __DIR__ . '/../bootstrap.php';

bot_require_key();

if (!auth_table_exists($mysqli, 'discord_levels')) {
    bot_json(['ok' => true, 'available' => false, 'people' => []]);
}

const LEVELS_MAX_PEOPLE = 20000;
const LEVELS_MAX_BATCH = 200;
// Dieci minuti di chat alla velocita' piu' alta stanno sotto i 500 punti: oltre
// questo non sono messaggi, e' un errore.
const LEVELS_MAX_GAIN = 5000;
const LEVELS_MAX_XP = 2000000000;

$guildId = bot_snowflake('guild_id');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $limit = LEVELS_MAX_PEOPLE;
    $stmt = $mysqli->prepare('SELECT discord_user_id, xp, messages FROM discord_levels WHERE guild_id = ? ORDER BY xp DESC LIMIT ?');
    $stmt->bind_param('si', $guildId, $limit);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    bot_json([
        'ok' => true,
        'available' => true,
        'people' => array_map(static fn(array $row): array => [(string)$row['discord_user_id'], (int)$row['xp'], (int)$row['messages']], $rows),
    ]);
}

bot_require_method('POST');

$action = bot_text('action', 10, true);
$body = bot_input();

if ($action === 'set') {
    $memberId = bot_discord_id('discord_id');
    $xp = max(0, min(LEVELS_MAX_XP, (int)($body['xp'] ?? 0)));

    $stmt = $mysqli->prepare(
        'INSERT INTO discord_levels (guild_id, discord_user_id, xp) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE xp = VALUES(xp)'
    );
    $stmt->bind_param('ssi', $guildId, $memberId, $xp);
    $ok = $stmt->execute();
    $stmt->close();

    bot_json(['ok' => $ok, 'available' => true]);
}

if ($action !== 'add') {
    bot_fail('Unknown action.', 400);
}

$people = is_array($body['people'] ?? null) ? array_slice($body['people'], 0, LEVELS_MAX_BATCH) : [];
$saved = 0;

$stmt = $mysqli->prepare(
    'INSERT INTO discord_levels (guild_id, discord_user_id, xp, messages) VALUES (?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE xp = xp + VALUES(xp), messages = messages + VALUES(messages)'
);

foreach ($people as $person) {
    $memberId = is_array($person) ? (string)($person['discord_id'] ?? '') : '';
    $xp = is_array($person) ? max(0, min(LEVELS_MAX_GAIN, (int)($person['xp'] ?? 0))) : 0;
    $messages = is_array($person) ? max(0, min(LEVELS_MAX_GAIN, (int)($person['messages'] ?? 0))) : 0;

    if (!preg_match('/^\d{15,25}$/', $memberId) || $xp === 0) {
        continue;
    }

    $stmt->bind_param('ssii', $guildId, $memberId, $xp, $messages);
    $saved += $stmt->execute() ? 1 : 0;
}

$stmt->close();

bot_json(['ok' => true, 'available' => true, 'saved' => $saved]);
