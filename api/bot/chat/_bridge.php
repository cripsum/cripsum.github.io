<?php
declare(strict_types=1);

/** Ingresso comune degli endpoint della chat globale chiamati dal bot. Da solo non fa niente. */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../../../config/chat_config.php';
require_once __DIR__ . '/../../../includes/functions.php';
require_once __DIR__ . '/../../../includes/chat_v2_helpers.php';
require_once __DIR__ . '/../../../includes/chat_bridge.php';

bot_require_key();
bot_require_method('POST');

if (!dcb_ready($mysqli)) {
    bot_json(['ok' => true, 'available' => false, 'error' => 'Missing migration 2026_12_21_chat_discord.sql.']);
}
