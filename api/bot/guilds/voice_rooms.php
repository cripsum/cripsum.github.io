<?php
declare(strict_types=1);

/**
 * Le stanze vocali create dal bot, e come ognuno vuole la sua.
 *
 * POST {action: list}                                        tutto, all'avvio
 * POST {action: add, channel_id, guild_id, owner_discord_id, state}
 * POST {action: save, rooms: […], prefs: […]}                quello che e' cambiato
 * POST {action: remove, channel_id}
 *
 * Dopo un riavvio il bot deve sapere quali canali vocali ha creato lui, per
 * cancellare quelli rimasti vuoti senza toccare i canali veri del server, e
 * com'erano: chiusi, aperti a chi, vietati a chi.
 */

require_once __DIR__ . '/../bootstrap.php';

bot_require_key();
bot_require_method('POST');

if (!auth_table_exists($mysqli, 'discord_voice_rooms')) {
    bot_json(['ok' => true, 'available' => false, 'rooms' => []]);
}

const VOICE_STATE_MAX = 32768;

// Senza la migrazione del 2027 si va avanti come prima: le stanze si
// registrano, le scelte no.
$hasState = auth_column_exists($mysqli, 'discord_voice_rooms', 'state');
$hasPrefs = auth_table_exists($mysqli, 'discord_voice_prefs');

$action = bot_text('action', 10, true);
$body = bot_input();

/** Un oggetto JSON scritto dal bot, se e' davvero tale e di una misura sensata. */
$json = static function ($value): ?string {
    return is_string($value) && strlen($value) <= VOICE_STATE_MAX && str_starts_with($value, '{') && is_array(json_decode($value, true))
        ? $value
        : null;
};
$isId = static fn($value): bool => is_string($value) && preg_match('/^\d{15,25}$/', $value) === 1;
$list = static fn(string $field): array => is_array($body[$field] ?? null) ? array_filter(array_slice($body[$field], 0, 500), 'is_array') : [];

switch ($action) {
    case 'list': {
        $rooms = $mysqli->query('SELECT channel_id, guild_id, owner_discord_id' . ($hasState ? ', state' : '') . ' FROM discord_voice_rooms LIMIT 2000');
        $prefs = $hasPrefs ? $mysqli->query('SELECT guild_id, discord_user_id, prefs FROM discord_voice_prefs ORDER BY updated_at DESC LIMIT 20000') : false;

        bot_json([
            'ok' => true,
            'available' => true,
            'rooms' => $rooms ? $rooms->fetch_all(MYSQLI_ASSOC) : [],
            'prefs' => $prefs ? $prefs->fetch_all(MYSQLI_NUM) : [],
        ]);
    }

    case 'add': {
        $channelId = bot_snowflake('channel_id');
        $guildId = bot_snowflake('guild_id');
        $ownerId = bot_discord_id('owner_discord_id');
        $state = $json($body['state'] ?? null);

        if ($hasState) {
            $stmt = $mysqli->prepare('INSERT IGNORE INTO discord_voice_rooms (channel_id, guild_id, owner_discord_id, state) VALUES (?, ?, ?, ?)');
            $stmt->bind_param('ssss', $channelId, $guildId, $ownerId, $state);
        } else {
            $stmt = $mysqli->prepare('INSERT IGNORE INTO discord_voice_rooms (channel_id, guild_id, owner_discord_id) VALUES (?, ?, ?)');
            $stmt->bind_param('sss', $channelId, $guildId, $ownerId);
        }
        $stmt->execute();
        $stmt->close();

        bot_json(['ok' => true]);
    }

    case 'save': {
        // Solo stanze gia' registrate: una sparita nel frattempo non torna.
        $stmt = $hasState ? $mysqli->prepare('UPDATE discord_voice_rooms SET owner_discord_id = ?, state = ? WHERE channel_id = ?') : null;
        foreach ($stmt ? $list('rooms') : [] as $room) {
            $state = $json($room['state'] ?? null);
            if ($state === null || !$isId($room['channel_id'] ?? null) || !$isId($room['owner_discord_id'] ?? null)) {
                continue;
            }
            $stmt->bind_param('sss', $room['owner_discord_id'], $state, $room['channel_id']);
            $stmt->execute();
        }
        $stmt?->close();

        if ($hasPrefs) {
            $write = $mysqli->prepare(
                'INSERT INTO discord_voice_prefs (guild_id, discord_user_id, prefs) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE prefs = VALUES(prefs)'
            );
            $forget = $mysqli->prepare('DELETE FROM discord_voice_prefs WHERE guild_id = ? AND discord_user_id = ?');

            foreach ($list('prefs') as $entry) {
                if (!$isId($entry['guild_id'] ?? null) || !$isId($entry['discord_id'] ?? null)) {
                    continue;
                }

                // Vuote: la persona ha chiesto di dimenticarle.
                if (($entry['prefs'] ?? null) === '') {
                    $forget->bind_param('ss', $entry['guild_id'], $entry['discord_id']);
                    $forget->execute();
                    continue;
                }

                $prefs = $json($entry['prefs'] ?? null);
                if ($prefs !== null) {
                    $write->bind_param('sss', $entry['guild_id'], $entry['discord_id'], $prefs);
                    $write->execute();
                }
            }

            $write->close();
            $forget->close();
        }

        bot_json(['ok' => true, 'available' => $hasState && $hasPrefs]);
    }

    case 'remove': {
        $channelId = bot_snowflake('channel_id');

        $stmt = $mysqli->prepare('DELETE FROM discord_voice_rooms WHERE channel_id = ?');
        $stmt->bind_param('s', $channelId);
        $stmt->execute();
        $stmt->close();

        bot_json(['ok' => true]);
    }

    default:
        bot_fail('Unknown action.', 400);
}
