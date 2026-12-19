<?php
/**
 * Silenziare.
 *
 *   con `chat_id`  → le notifiche di un gruppo, per `duration` secondi
 *                    (-1 = finché non le riattivi);
 *   con `user_id`  → un utente nella chat globale (non vedrai i suoi
 *                    messaggi), `muted: false` per togliere il muto;
 *   GET            → elenco di chi hai mutato nella chat globale.
 */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../includes/chat_global.php';

chat_run(static function () use ($mysqli, $userId): void {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $list = [];
        if (rt_has_table($mysqli, 'chat_mutes')) {
            $stmt = $mysqli->prepare('
                SELECT u.id, u.username, u.display_name, u.is_premium
                FROM chat_mutes cm INNER JOIN utenti u ON u.id = cm.muted_id
                WHERE cm.muter_id = ? ORDER BY cm.created_at DESC LIMIT 200
            ');
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $list[] = [
                    'id' => (int)$row['id'],
                    'username' => (string)$row['username'],
                    'display_name' => (string)($row['display_name'] ?: $row['username']),
                    'is_premium' => (int)$row['is_premium'] === 1,
                ];
            }
            $stmt->close();
        }
        // Gli ospiti Discord, con l'id negativo che hanno nella chat globale.
        if (rt_has_table($mysqli, 'discord_chat_guest_mutes')) {
            $stmt = $mysqli->prepare('
                SELECT g.id, g.display_name, g.discord_id, g.avatar_hash
                FROM discord_chat_guest_mutes gm INNER JOIN discord_chat_guests g ON g.id = gm.discord_guest_id
                WHERE gm.muter_id = ? ORDER BY gm.created_at DESC LIMIT 200
            ');
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
                $list[] = [
                    'id' => -(int)$row['id'],
                    'username' => 'Discord',
                    'display_name' => (string)$row['display_name'],
                    'is_premium' => false,
                    'guest' => true,
                    'avatar_url' => gc_guest_avatar((string)$row['discord_id'], $row['avatar_hash']),
                ];
            }
            $stmt->close();
        }
        send_success(['muted' => $list]);
    }

    $input = get_json_input();

    if (isset($input['chat_id'])) {
        $until = cg_mute($mysqli, $userId, (int)$input['chat_id'], (int)($input['duration'] ?? -1));
        send_success(['muted_until_ts' => $until, 'muted' => $until !== null]);
    }

    $targetId = (int)($input['user_id'] ?? 0);
    $muted = !empty($input['muted']);

    if ($targetId < 0 && rt_has_table($mysqli, 'discord_chat_guest_mutes')) {
        $guestId = -$targetId;
        // L'INSERT passa dalla tabella degli ospiti: un id inventato non scrive niente.
        $stmt = $mysqli->prepare($muted
            ? 'INSERT IGNORE INTO discord_chat_guest_mutes (muter_id, discord_guest_id) SELECT ?, id FROM discord_chat_guests WHERE id = ?'
            : 'DELETE FROM discord_chat_guest_mutes WHERE muter_id = ? AND discord_guest_id = ?');
        $stmt->bind_param('ii', $userId, $guestId);
        $stmt->execute();
        $stmt->close();
        sc_refresh_hidden($mysqli, $userId);
        send_success(['muted' => $muted]);
    }

    if ($targetId <= 0 || $targetId === $userId || !rt_has_table($mysqli, 'chat_mutes')) {
        throw new ChatError(rt_t('Utente non valido.', 'Invalid user.'), 422);
    }

    if ($muted) {
        $stmt = $mysqli->prepare('SELECT COUNT(*) FROM chat_mutes WHERE muter_id = ?');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $count = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
        $stmt->close();
        if ($count >= 200) {
            throw new ChatError(rt_t('Hai già mutato troppe persone.', 'You already muted too many people.'), 422);
        }
        $stmt = $mysqli->prepare('INSERT IGNORE INTO chat_mutes (muter_id, muted_id, created_at) VALUES (?, ?, NOW())');
    } else {
        $stmt = $mysqli->prepare('DELETE FROM chat_mutes WHERE muter_id = ? AND muted_id = ?');
    }
    $stmt->bind_param('ii', $userId, $targetId);
    $stmt->execute();
    $stmt->close();

    sc_refresh_hidden($mysqli, $userId);
    send_success(['muted' => $muted]);
});
