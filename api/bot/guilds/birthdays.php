<?php
declare(strict_types=1);

/**
 * I compleanni dei membri, server per server.
 *
 * GET  ?guild_id=…                                         tutti
 * POST {action: set, guild_id, discord_id, day, month}     scrive il proprio
 * POST {action: remove, guild_id, discord_id}              lo cancella davvero
 * POST {action: celebrated, guild_id, year, discord_ids, role_ids_given}
 * POST {action: role_over, guild_id, discord_ids}          ruolo tolto
 *
 * L'anno di nascita non arriva e non si salva. Ognuno puo' scrivere solo il
 * suo: l'ID e' quello di chi ha usato il comando, e lo mette il bot.
 */

require_once __DIR__ . '/../bootstrap.php';

bot_require_key();

if (!auth_table_exists($mysqli, 'discord_birthdays')) {
    bot_json(['ok' => true, 'available' => false, 'people' => []]);
}

const BIRTHDAYS_MAX = 10000;

$guildId = bot_snowflake('guild_id');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $limit = BIRTHDAYS_MAX;
    $stmt = $mysqli->prepare('SELECT discord_user_id, day, month, last_year, role_given FROM discord_birthdays WHERE guild_id = ? LIMIT ?');
    $stmt->bind_param('si', $guildId, $limit);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    bot_json([
        'ok' => true,
        'available' => true,
        'people' => array_map(static fn(array $row): array => [
            (string)$row['discord_user_id'],
            (int)$row['day'],
            (int)$row['month'],
            (int)$row['last_year'],
            (int)$row['role_given'],
        ], $rows),
    ]);
}

bot_require_method('POST');

$action = bot_text('action', 15, true);
$body = bot_input();

/** @return list<string> gli ID validi di un elenco, al massimo cento */
$idsOf = static fn(string $field): array => array_values(array_filter(
    array_map('strval', array_filter(is_array($body[$field] ?? null) ? array_slice($body[$field], 0, 100) : [], 'is_scalar')),
    static fn(string $id): bool => preg_match('/^\d{15,25}$/', $id) === 1
));

switch ($action) {
    case 'set': {
        $memberId = bot_discord_id('discord_id');
        $day = (int)($body['day'] ?? 0);
        $month = (int)($body['month'] ?? 0);

        // Il 2024 e' bisestile: il 29 febbraio e' un compleanno valido.
        if (!checkdate($month, $day, 2024)) {
            bot_fail('Invalid date.', 400);
        }

        $stmt = $mysqli->prepare(
            'INSERT INTO discord_birthdays (guild_id, discord_user_id, day, month) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE day = VALUES(day), month = VALUES(month)'
        );
        $stmt->bind_param('ssii', $guildId, $memberId, $day, $month);
        $ok = $stmt->execute();
        $stmt->close();

        bot_json(['ok' => $ok, 'available' => true]);
    }

    case 'remove': {
        $memberId = bot_discord_id('discord_id');

        $stmt = $mysqli->prepare('DELETE FROM discord_birthdays WHERE guild_id = ? AND discord_user_id = ?');
        $stmt->bind_param('ss', $guildId, $memberId);
        $ok = $stmt->execute();
        $stmt->close();

        bot_json(['ok' => $ok, 'available' => true]);
    }

    case 'celebrated': {
        $year = (int)($body['year'] ?? 0);
        if ($year < 2025 || $year > 2200) {
            bot_fail('Invalid year.', 400);
        }

        $given = array_flip($idsOf('role_ids_given'));
        $stmt = $mysqli->prepare('UPDATE discord_birthdays SET last_year = ?, role_given = ? WHERE guild_id = ? AND discord_user_id = ?');

        foreach ($idsOf('discord_ids') as $memberId) {
            $role = isset($given[$memberId]) ? 1 : 0;
            $stmt->bind_param('iiss', $year, $role, $guildId, $memberId);
            $stmt->execute();
        }

        $stmt->close();
        bot_json(['ok' => true, 'available' => true]);
    }

    case 'role_over': {
        $stmt = $mysqli->prepare('UPDATE discord_birthdays SET role_given = 0 WHERE guild_id = ? AND discord_user_id = ?');

        foreach ($idsOf('discord_ids') as $memberId) {
            $stmt->bind_param('ss', $guildId, $memberId);
            $stmt->execute();
        }

        $stmt->close();
        bot_json(['ok' => true, 'available' => true]);
    }

    default:
        bot_fail('Unknown action.', 400);
}
