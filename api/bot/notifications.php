<?php
declare(strict_types=1);

/**
 * Il timer degli avvisi: lo chiama Poppy (presence-bot/src/notifications/tick.js)
 * ogni pochi minuti, perché il sito non ha un cron.
 *
 * POST {action: "tick"}
 *   dalle 20 prepara i promemoria daily del giorno (una volta per persona),
 *   poi manda un lotto di email e messaggi di Poppy in coda (gli invii a
 *   tanti, come un banner nuovo). Risponde con next_unix: quando ripassare.
 *
 * Tutto in includes/notification_prefs.php (notif_tick).
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/notification_prefs.php';

bot_require_key();
bot_require_method('POST');

if ((string)(bot_input()['action'] ?? '') !== 'tick') {
    bot_fail('Unknown action.');
}

// Gli invii durano: il bot aspetta la risposta, il sito non deve fermarsi a metà.
@set_time_limit(120);

try {
    bot_json(notif_tick($mysqli));
} catch (Throwable $e) {
    error_log('[bot notifications] ' . $e->getMessage());
    bot_fail('Tick failed.', 500);
}
