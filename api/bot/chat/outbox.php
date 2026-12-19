<?php
declare(strict_types=1);

/**
 * La coda dal sito verso Discord: il bot dice com'è andato il lavoro di prima
 * e riceve il prossimo, uno alla volta.
 *
 * POST { channel_id, done?: { id, result: "done" | "partial" | "retry" | "failed",
 *        sent?: [{ id, via: "webhook" | "bot" }], error? } }
 * → { job: null | { id, op, attempts, message | ids, sent } }
 *
 * Con result "partial" non si riceve un lavoro nuovo: quello in corso continua.
 * Le regole stanno in includes/chat_bridge.php.
 */

require_once __DIR__ . '/_bridge.php';

$channelId = bot_snowflake('channel_id');

// Un bot collegato a un altro canale non deve svuotare la coda di questo.
if (!dcb_outbox_ready($mysqli) || (dcb_state($mysqli)['channel_id'] ?? null) !== $channelId) {
    bot_json(['ok' => true, 'available' => true, 'job' => null, 'reason' => 'channel']);
}

try {
    $done = bot_input()['done'] ?? null;
    if (is_array($done)) {
        dcb_job_result($mysqli, $done);
        if (($done['result'] ?? '') === 'partial') {
            bot_json(['ok' => true, 'available' => true, 'job' => null]);
        }
    }
    bot_json(['ok' => true, 'available' => true, 'job' => dcb_next_job($mysqli)]);
} catch (Throwable $e) {
    error_log('[chat discord] outbox: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    bot_fail('Outbox failed.', 500);
}
