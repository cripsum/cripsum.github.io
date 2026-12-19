<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/discord_oauth.php';
require_once __DIR__ . '/../../includes/bot_auth.php';

header('Content-Type: application/json; charset=utf-8');

// 1. Authenticate Request
if (!cripsum_bot_request_authentic()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Access denied. Invalid or missing X-Cripsum-Bot-Key.']);
    exit;
}

/** Una moneta al minuto per chi scrive in chat. */
const ACTIVITY_COOLDOWN_SECONDS = 60;
/** Quante persone in una richiesta, e quante monete a testa al massimo. */
const ACTIVITY_MAX_ENTRIES = 100;
const ACTIVITY_MAX_COINS = 10;

/**
 * Messaggi e monete di una persona. `coins` sono i minuti in cui ha scritto,
 * contati dal bot: qui si controlla che dall'ultima volta ne siano passati
 * davvero altrettanti.
 *
 * @return array<string, mixed>|null null = scrittura non riuscita
 */
function activity_reward(mysqli $mysqli, string $discordId, int $messages, int $coins, int $tolerance = 0): ?array
{
    $stmt = $mysqli->prepare("SELECT id, username, soldi, last_discord_activity FROM utenti WHERE discord_id = ? AND COALESCE(LENGTH(discord_username), 0) > 0 ORDER BY id ASC LIMIT 1");
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('s', $discordId);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user) {
        return ['linked' => false, 'coins' => 0];
    }

    $userId = (int)$user['id'];

    // I messaggi fanno avanzare le missioni di Discord anche quando la moneta
    // e' in pausa.
    if ($messages > 0) {
        try {
            require_once __DIR__ . '/../../includes/mission_tracker.php';
            trackMissionProgress($mysqli, $userId, 'discord_message', $messages);
        } catch (Throwable $error) {
            error_log('[activity] missione: ' . $error->getMessage());
        }
    }

    $lastActivity = $user['last_discord_activity'] ? strtotime($user['last_discord_activity']) : 0;
    $elapsed = max(0, time() - $lastActivity);
    $coins = min($coins, ACTIVITY_MAX_COINS, intdiv($elapsed + $tolerance, ACTIVITY_COOLDOWN_SECONDS));
    $balance = (int)$user['soldi'];

    if ($coins <= 0) {
        return [
            'linked' => true,
            'coins' => 0,
            'retry_after' => max(1, ACTIVITY_COOLDOWN_SECONDS - $elapsed),
            'username' => $user['username'],
            'soldi' => $balance,
        ];
    }

    $stmt = $mysqli->prepare('UPDATE utenti SET soldi = soldi + ?, last_discord_activity = NOW() WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('ii', $coins, $userId);
    $stmt->execute();
    $stmt->close();

    if (!function_exists('cripsum_log_currency')) {
        require_once __DIR__ . '/../../includes/user_audit.php';
    }
    cripsum_log_currency($mysqli, $userId, 'godos', $coins, 'bot_activity', null, 'Messaggio attivo su Discord', $balance, $balance + $coins);

    return ['linked' => true, 'coins' => $coins, 'username' => $user['username'], 'soldi' => $balance + $coins];
}

// 2. Parse Input
$input = json_decode(file_get_contents('php://input'), true) ?? [];

// 3. Tutti insieme: il bot manda una richiesta ogni cinque minuti con chi ha
// scritto nel frattempo, invece di una per persona al minuto.
if (is_array($input['entries'] ?? null)) {
    $coinsTotal = 0;
    $rewarded = 0;

    foreach (array_slice($input['entries'], 0, ACTIVITY_MAX_ENTRIES) as $entry) {
        $discordId = trim((string)($entry['discord_id'] ?? ''));
        if (!preg_match('/^\d{15,25}$/', $discordId)) {
            continue;
        }

        $coins = max(0, min(ACTIVITY_MAX_COINS, (int)($entry['coins'] ?? 0)));
        // Al massimo dieci messaggi per ogni minuto in cui ha scritto.
        $messages = max(0, min(10 * max(1, $coins), (int)($entry['messages'] ?? 0)));

        // Qualche secondo di tolleranza: il timer del bot non e' un orologio.
        $result = activity_reward($mysqli, $discordId, $messages, $coins, 10);
        if ($result !== null && $result['coins'] > 0) {
            $coinsTotal += $result['coins'];
            $rewarded++;
        }
    }

    echo json_encode(['ok' => true, 'batch' => true, 'coins' => $coinsTotal, 'rewarded' => $rewarded]);
    exit;
}

// 4. Una persona sola, come la mandava il bot fino a dicembre 2026: resta per
// il tempo che passa fra l'aggiornamento del sito e quello del bot.
$discordId = isset($input['discord_id']) ? trim((string)$input['discord_id']) : '';

if (empty($discordId)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing discord_id in request body.']);
    exit;
}

$result = activity_reward($mysqli, $discordId, max(0, min(10, (int)($input['messages'] ?? 1))), 1);

if ($result === null) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Failed to update user balance.']);
    exit;
}

if (!$result['linked']) {
    // Return successfully but indicate that the user is not linked on the website
    echo json_encode(['ok' => true, 'linked' => false, 'message' => 'User not linked on Cripsum.com.']);
    exit;
}

$cooldown = $result['coins'] === 0;
echo json_encode([
    'ok' => true,
    'linked' => true,
    'cooldown' => $cooldown,
    'username' => $result['username'],
    'soldi' => $result['soldi'],
    'message' => $cooldown ? 'Message registered, but activity is on cooldown.' : '1 Coin added successfully.',
] + ($cooldown ? ['retry_after' => $result['retry_after']] : []));
exit;
