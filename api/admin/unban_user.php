<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../includes/moderation.php';

try {
    $input = admin_input();
    $userId = (int)($input['id'] ?? 0);
    if ($userId <= 0) admin_fail('ID utente non valido.');

    $target = admin_fetch_user($mysqli, $userId);
    if (!$target) admin_fail('Utente non trovato.', 404);
    if (!admin_can_manage_user($adminUser, $target, true)) admin_fail('Non puoi sbannare questo utente.', 403);

    // La stessa funzione di un ricorso accolto (includes/moderation.php).
    if (!mod_lift_ban($mysqli, $userId)) admin_fail('Non sono riuscito a sbannare l’utente.', 500);

    mod_on_unban($mysqli, $target, (int)$adminUser['id'], (string)$adminUser['username']);
    admin_log($mysqli, (int)$adminUser['id'], 'unban_user', $userId);
    admin_ok(['message' => 'Utente sbannato.']);
} catch (Throwable $e) {
    admin_fail('Errore unban utente.', 500);
}
