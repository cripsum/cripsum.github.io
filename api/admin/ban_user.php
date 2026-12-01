<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../includes/moderation.php';

try {
    $input = admin_input();
    $userId = (int)($input['id'] ?? 0);
    $reason = trim((string)($input['reason'] ?? ''));
    $duration = trim((string)($input['duration'] ?? 'permanent'));
    $customDate = trim((string)($input['customDate'] ?? ''));

    if ($userId <= 0) admin_fail('ID utente non valido.');
    if ($reason !== '' && mb_strlen($reason) > 255) admin_fail('Motivo troppo lungo.');

    $target = admin_fetch_user($mysqli, $userId);
    if (!$target) admin_fail('Utente non trovato.', 404);
    if ((int)$adminUser['id'] === $userId) admin_fail('Non puoi bannare te stesso.', 403);
    if (!admin_can_manage_user($adminUser, $target, false)) admin_fail('Non puoi bannare questo utente.', 403);

    $bannedUntil = null;
    if ($duration === '1h') {
        $bannedUntil = date('Y-m-d H:i:s', strtotime('+1 hour'));
    } elseif ($duration === '1d') {
        $bannedUntil = date('Y-m-d H:i:s', strtotime('+1 day'));
    } elseif ($duration === '3d') {
        $bannedUntil = date('Y-m-d H:i:s', strtotime('+3 days'));
    } elseif ($duration === '7d') {
        $bannedUntil = date('Y-m-d H:i:s', strtotime('+7 days'));
    } elseif ($duration === '30d') {
        $bannedUntil = date('Y-m-d H:i:s', strtotime('+30 days'));
    } elseif ($duration === 'custom') {
        if ($customDate === '') {
            admin_fail('Inserisci una data di fine ban per l’opzione personalizzata.');
        }
        $parsedTime = strtotime($customDate);
        if ($parsedTime === false) {
            admin_fail('La data di fine ban non è in un formato valido.');
        }
        if ($parsedTime <= time()) {
            admin_fail('La data di fine ban deve essere nel futuro.');
        }
        $bannedUntil = date('Y-m-d H:i:s', $parsedTime);
    }

    $sets = ['isBannato = 1'];
    $types = '';
    $params = [];
    if (admin_column_exists($mysqli, 'utenti', 'motivo_ban')) { $sets[] = 'motivo_ban = ?'; $params[] = $reason ?: null; $types .= 's'; }
    if (admin_column_exists($mysqli, 'utenti', 'banned_until')) { $sets[] = 'banned_until = ?'; $params[] = $bannedUntil; $types .= 's'; }
    if (admin_column_exists($mysqli, 'utenti', 'banned_at')) $sets[] = 'banned_at = NOW()';
    if (admin_column_exists($mysqli, 'utenti', 'banned_by')) { $sets[] = 'banned_by = ?'; $params[] = (int)$adminUser['id']; $types .= 'i'; }
    if (admin_column_exists($mysqli, 'utenti', 'updated_at')) $sets[] = 'updated_at = NOW()';

    $sql = 'UPDATE utenti SET ' . implode(', ', $sets) . ' WHERE id = ? LIMIT 1';
    $params[] = $userId; $types .= 'i';
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) admin_fail('Query ban non valida.', 500);
    $stmt->bind_param($types, ...$params);
    if (!$stmt->execute()) admin_fail('Non sono riuscito a bannare l’utente.', 500);
    $stmt->close();

    // Fuori subito da tutti i dispositivi; al ritorno vedono la pagina del ban.
    auth_revoke_all_device_sessions($mysqli, $userId);
    // E con lui chiavi delle API e app collegate.
    require_once __DIR__ . '/../../includes/api/revoke.php';
    api_revoke_all($mysqli, $userId);

    mod_on_ban($mysqli, $target, (int)$adminUser['id'], (string)$adminUser['username'], $reason, $duration, $bannedUntil);
    admin_log($mysqli, (int)$adminUser['id'], 'ban_user', $userId, ['reason' => $reason, 'duration' => $duration, 'banned_until' => $bannedUntil]);
    admin_ok(['message' => $bannedUntil ? 'Utente bannato fino al ' . date('d/m/Y H:i', strtotime($bannedUntil)) . '.' : 'Utente bannato per sempre.', 'banned_until' => $bannedUntil]);
} catch (Throwable $e) {
    admin_fail($e->getMessage(), 500);
}
