<?php

/**
 * search_users.php
 * Endpoint AJAX per la ricerca utenti in tempo reale.
 * Posizionarlo in: /includes/search_users.php
 *
 * Risponde a GET ?q=<query>
 * Restituisce un JSON array di utenti corrispondenti (max 6).
 */

require_once __DIR__ . '/../config/session_init.php';
require_once __DIR__ . '/../config/database.php'; // Adatta il path alla tua connessione $mysqli

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// — Sicurezza: solo richieste AJAX —
if (
    empty($_SERVER['HTTP_X_REQUESTED_WITH']) ||
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) !== 'xmlhttprequest'
) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

// — Validazione input —
$q = trim($_GET['q'] ?? '');

if (mb_strlen($q) < 2) {
    echo json_encode([]);
    exit;
}

if (mb_strlen($q) > 30) {
    echo json_encode(['error' => 'Query troppo lunga']);
    exit;
}

// — Rate limiting base: max 30 richieste/minuto per IP —
$ip  = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$key = 'search_rl_' . md5($ip);

if (!isset($_SESSION[$key])) {
    $_SESSION[$key] = ['count' => 0, 'start' => time()];
}

if (time() - $_SESSION[$key]['start'] > 60) {
    $_SESSION[$key] = ['count' => 0, 'start' => time()];
}

$_SESSION[$key]['count']++;

if ($_SESSION[$key]['count'] > 30) {
    http_response_code(429);
    echo json_encode(['error' => 'Troppe richieste, riprova tra poco']);
    exit;
}

// — Query al DB —
$search = '%' . $q . '%';
$startsWith = $q . '%';

// Accounts pending deletion are deactivated and must not surface in search.
require_once __DIR__ . '/account_data_helpers.php';
$activeFilter = account_active_sql($mysqli);
$activeClause = $activeFilter !== '' ? ' AND ' . $activeFilter : '';

$stmt = $mysqli->prepare("
    SELECT id, username, display_name, ruolo, is_premium
    FROM utenti
    WHERE (username LIKE ? OR display_name LIKE ?)
      AND isBannato = 0
      $activeClause
    ORDER BY 
        CASE 
            WHEN username LIKE ? THEN 0 
            WHEN display_name LIKE ? THEN 1
            ELSE 2 
        END,
        username ASC
    LIMIT 6
");

$stmt->bind_param('ssss', $search, $search, $startsWith, $startsWith);
$stmt->execute();
$result = $stmt->get_result();

$users = [];
while ($row = $result->fetch_assoc()) {
    $users[] = [
        'id'           => (int) $row['id'],
        'username'     => $row['username'],
        'display_name' => $row['display_name'],
        'ruolo'        => $row['ruolo'],
        'is_premium'   => (int)($row['is_premium'] ?? 0) === 1,
        'pfp'          => '/includes/get_pfp.php?id=' . (int) $row['id'],
    ];
}

$stmt->close();

// Shop Godos: il look (cornice, nome, badge) di chi ne ha uno, con i fogli che servono per disegnarlo. Chi non ha
// cosmetici resta com'era (nessuna chiave in piu').
require_once __DIR__ . '/cosmetics/public.php';
$cosm = cosm_public_renders($mysqli, array_column($users, 'id'), COSM_KEYS_ROW);
if ($cosm) {
    $assets = cosm_public_assets();
    foreach ($users as &$user) {
        if (isset($cosm[$user['id']])) {
            $user['cosm'] = $cosm[$user['id']];
            $user['cosm_assets'] = $assets;
        }
    }
    unset($user);
}

echo json_encode($users, JSON_UNESCAPED_UNICODE);
exit;
