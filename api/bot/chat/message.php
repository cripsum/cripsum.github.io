<?php
declare(strict_types=1);

/**
 * Quello che succede nel canale Discord collegato alla chat globale.
 *
 * POST { action: "create" | "update", channel_id, message: { id, ts,
 *        author: { id, username, name, avatar }, content, mentions: { id: nome },
 *        reply_to, gif: { url, preview, title },
 *        attachments: [{ id, url, name, size, spoiler, poster }], catch_up } }
 * POST { action: "delete", channel_id, ids: [...] }
 *
 * Una richiesta ripetuta non scrive due volte. Le regole stanno in
 * includes/chat_bridge.php.
 */

require_once __DIR__ . '/_bridge.php';

// I file si scaricano qui dentro: se il bot si stanca di aspettare si finisce
// lo stesso, e il suo nuovo tentativo trova il messaggio già scritto.
@set_time_limit(180);
ignore_user_abort(true);

$input = bot_input();
$action = (string)($input['action'] ?? '');
$channelId = bot_snowflake('channel_id');

$state = dcb_state($mysqli);
if (($state['channel_id'] ?? null) !== $channelId) {
    bot_json(['ok' => true, 'available' => true, 'stored' => false, 'reason' => 'channel']);
}
// In pausa non entra niente di nuovo; modifiche ed eliminazioni valgono sempre.
if ((int)$state['paused'] === 1 && $action === 'create') {
    // Segnato come visto: riaccendendo non devono entrare i messaggi della pausa.
    $pausedId = (string)(is_array($input['message'] ?? null) ? ($input['message']['id'] ?? '') : '');
    if (preg_match('/^\d{15,25}$/', $pausedId)) {
        dcb_seen($mysqli, $pausedId);
    }
    bot_json(['ok' => true, 'available' => true, 'stored' => false, 'reason' => 'paused']);
}

$isId = static fn($value): bool => is_string($value) && preg_match('/^\d{15,25}$/', $value) === 1;

try {
    if ($action === 'delete') {
        $ids = array_values(array_filter((array)($input['ids'] ?? []), $isId));
        bot_json(['ok' => true, 'available' => true, 'deleted' => dcb_delete($mysqli, $ids)]);
    }

    $message = is_array($input['message'] ?? null) ? $input['message'] : [];
    $author = is_array($message['author'] ?? null) ? $message['author'] : [];
    if (!in_array($action, ['create', 'update'], true) || !$isId($message['id'] ?? null) || !$isId($author['id'] ?? null)) {
        bot_fail('Invalid message.', 400);
    }
    if (!$isId($message['reply_to'] ?? null)) {
        unset($message['reply_to']);
    }
    $message['channel_id'] = $channelId;

    $result = $action === 'create' ? dcb_receive($mysqli, $message) : dcb_update($mysqli, $message);
    bot_json(['ok' => true, 'available' => true] + $result);
} catch (Throwable $e) {
    error_log('[chat discord] ' . $action . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    bot_fail('Could not store the message.', 500);
}
