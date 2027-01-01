<?php
declare(strict_types=1);

/**
 * Gli account seguiti dagli avvisi social.
 *
 * GET  ?guild=…               come va ognuno: trovato o no, ultimo post
 * POST {guild, feed_id}       manda l'ultimo post nel suo canale, per prova
 */

require_once __DIR__ . '/bootstrap.php';

$user = botpanel_require_user($mysqli);
$guildId = botpanel_request_guild();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    ['input' => $input] = botpanel_begin_action($user, $guildId, 'send', 10);

    $feedId = is_string($input['feed_id'] ?? null) && preg_match('/^[a-z0-9]{6,12}$/', $input['feed_id']) ? $input['feed_id'] : '';
    if ($feedId === '') {
        botpanel_fail('bad_request', 'Account non valido.', 400);
    }

    // Un account appena aggiunto il bot lo cerca adesso: puo' volerci un po'.
    $response = botpanel_bot_action('/v1/panel/social/test', $user, $guildId, ['feed_id' => $feedId], 40);
    botpanel_json(['ok' => true, 'url' => botpanel_discord_url($response['url'] ?? '')]);
}

botpanel_access($user, $guildId);
botpanel_rate('social', 30, 60);
cripsum_release_session();

$saved = botpanel_settings($mysqli, $guildId)['social'] ?? null;
if ($saved === null || !$saved['enabled']) {
    botpanel_json(['ok' => true, 'feeds' => []]);
}

/** Gli indirizzi arrivano da altri siti: nella pagina diventano link. */
$link = static fn($url): string => is_string($url) && preg_match('#^https?://#i', $url) ? $url : '';

$feeds = [];
foreach (botpanel_bot_action('/v1/panel/social/status', $user, $guildId, [], 6)['feeds'] ?? [] as $feed) {
    if (!is_array($feed)) {
        continue;
    }
    $feeds[] = [
        'id' => (string)($feed['id'] ?? ''),
        'platform' => (string)($feed['platform'] ?? ''),
        'account' => (string)($feed['account'] ?? ''),
        'name' => (string)($feed['name'] ?? ''),
        'url' => $link($feed['url'] ?? ''),
        'last_at' => (int)floor((float)($feed['last_at'] ?? 0) / 1000),
        'last_url' => $link($feed['last_url'] ?? ''),
        'checked' => !empty($feed['checked']),
        'error' => (string)($feed['error'] ?? ''),
    ];
}

botpanel_json(['ok' => true, 'feeds' => $feeds]);
