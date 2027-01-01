<?php
declare(strict_types=1);

/**
 * Gli account seguiti dagli avvisi social, e i post gia' visti.
 *
 * POST {action: list}                                      tutti, all'avvio
 * POST {action: save, sources: [{platform, account, state}]}   c'e' un post nuovo
 * POST {action: remove, sources: [{platform, account}]}    non li segue piu' nessuno
 *
 * Un account e' uno solo anche se lo seguono dieci server. Quali server lo
 * seguono, e in che canale, sta nelle impostazioni del modulo.
 */

require_once __DIR__ . '/../bootstrap.php';

bot_require_key();
bot_require_method('POST');

if (!auth_table_exists($mysqli, 'discord_social_sources')) {
    bot_json(['ok' => true, 'available' => false, 'sources' => []]);
}

const SOCIAL_STATE_MAX = 32768;

$action = bot_text('action', 10, true);
$body = bot_input();

if ($action === 'list') {
    $rows = $mysqli->query('SELECT platform, account, state FROM discord_social_sources LIMIT 2000');
    bot_json(['ok' => true, 'available' => true, 'sources' => $rows ? $rows->fetch_all(MYSQLI_ASSOC) : []]);
}

$sources = [];
foreach (is_array($body['sources'] ?? null) ? array_slice($body['sources'], 0, 100) : [] as $source) {
    $platform = is_array($source) ? ($source['platform'] ?? null) : null;
    $account = is_array($source) ? ($source['account'] ?? null) : null;

    if (is_string($platform) && preg_match('/^[a-z]{1,20}$/', $platform) && is_string($account) && $account !== '' && mb_strlen($account) <= 300) {
        $sources[hash('sha256', $platform . '|' . $account)] = $source;
    }
}

switch ($action) {
    case 'save': {
        $stmt = $mysqli->prepare(
            'INSERT INTO discord_social_sources (source_key, platform, account, state) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE state = VALUES(state)'
        );

        foreach ($sources as $key => $source) {
            $state = $source['state'] ?? null;
            if (!is_string($state) || strlen($state) > SOCIAL_STATE_MAX || !str_starts_with($state, '{') || !is_array(json_decode($state, true))) {
                continue;
            }
            $stmt->bind_param('ssss', $key, $source['platform'], $source['account'], $state);
            $stmt->execute();
        }

        $stmt->close();
        bot_json(['ok' => true, 'available' => true]);
    }

    case 'remove': {
        $stmt = $mysqli->prepare('DELETE FROM discord_social_sources WHERE source_key = ?');

        foreach (array_keys($sources) as $key) {
            $key = (string)$key;
            $stmt->bind_param('s', $key);
            $stmt->execute();
        }

        $stmt->close();
        bot_json(['ok' => true, 'available' => true]);
    }

    default:
        bot_fail('Unknown action.', 400);
}
