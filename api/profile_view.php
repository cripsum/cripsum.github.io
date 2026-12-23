<?php
declare(strict_types=1);

/**
 * Una visita a un profilo, o un clic su un suo link. La manda
 * assets/js/profile-views.js con il biglietto stampato in profile.php; come si
 * conta sta in includes/profile_views.php.
 *
 * POST: p (id), t (biglietto), r (pagina da cui si arriva), f (?ref= o
 * utm_source), l (il link cliccato, al posto di r e f).
 */

require_once __DIR__ . '/../config/session_init.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/profile_helpers.php';
require_once __DIR__ . '/../includes/profile_views.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$reply = static function (array $data, int $status = 200): never {
    http_response_code($status);
    echo json_encode($data);
    exit;
};
$field = static fn(string $name, int $max): string => is_string($_POST[$name] ?? null) ? mb_strcut($_POST[$name], 0, $max, 'UTF-8') : '';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    $reply(['ok' => false], 405);
}
if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') === 'cross-site') {
    $reply(['ok' => false], 403);
}

$profileId = (int)$field('p', 12);
if ($profileId <= 0 || !profile_views_ready($mysqli) || !profile_views_token_ok($mysqli, $profileId, $field('t', 64))) {
    $reply(['ok' => false], 400);
}

$viewerId = profile_current_user_id();
$ua = mb_strcut((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 400, 'UTF-8');
$link = $field('l', 2000);

try {
    if ($link !== '') {
        $reply(['ok' => true, 'counted' => profile_views_click($mysqli, $profileId, $viewerId, $ua, $link)]);
    }

    cripsum_release_session();
    if (!profile_views_record($mysqli, $profileId, $viewerId, $ua, ['referrer' => $field('r', 500), 'tag' => $field('f', 40)])) {
        $reply(['ok' => true, 'counted' => false]);
    }

    $stmt = $mysqli->prepare('SELECT profile_views FROM utenti WHERE id = ?');
    $stmt->bind_param('i', $profileId);
    $stmt->execute();
    $views = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
    $stmt->close();
    $reply(['ok' => true, 'counted' => true, 'views' => profile_compact_number($views)]);
} catch (mysqli_sql_exception $e) {
    error_log('[Visite profilo] ' . $e->getMessage());
    $reply(['ok' => false], 500);
}
