<?php

declare(strict_types=1);

/**
 * POST /api/admin/moderation.php
 *   action = 'warn'        { user_id, reason, severity, expires_days, private_note?, send_email?, report_source?, report_id? }
 *   action = 'revoke_warn' { warn_id, reason? }
 *   action = 'mute'        { user_id, reason, minutes, private_note?, send_email?, report_source?, report_id?, close_report? }
 *   action = 'unmute'      { user_id, reason? }
 *   action = 'add_note'    { user_id, note }
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../includes/moderation.php';
require_once __DIR__ . '/../../includes/content_moderation.php';

try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        admin_fail('Metodo non consentito.', 405);
    }

    $input = admin_input();
    $action = trim((string)($input['action'] ?? ''));

    if ($action === 'warn') {
        $userId = (int)($input['user_id'] ?? 0);
        $reason = trim((string)($input['reason'] ?? ''));
        $severity = trim((string)($input['severity'] ?? 'low'));
        $expiresRaw = $input['expires_days'] ?? 90;
        $expiresDays = ($expiresRaw === '' || $expiresRaw === null || (int)$expiresRaw <= 0) ? null : min(3650, (int)$expiresRaw);
        $privateNote = trim((string)($input['private_note'] ?? $input['staff_note'] ?? ''));
        $sendEmail = !array_key_exists('send_email', $input) || filter_var($input['send_email'], FILTER_VALIDATE_BOOLEAN);
        $closeRaw = $input['close_report'] ?? false;
        $reportSource = is_string($input['report_source'] ?? null) && $input['report_source'] !== ''
            ? trim($input['report_source'])
            : (is_array($closeRaw) && !empty($closeRaw['source']) ? trim((string)$closeRaw['source']) : null);
        $reportId = !empty($input['report_id'])
            ? (int)$input['report_id']
            : (is_array($closeRaw) && !empty($closeRaw['id']) ? (int)$closeRaw['id'] : null);
        $closeReport = is_array($closeRaw) ? ($reportSource !== null && $reportId !== null) : !empty($closeRaw);

        if ($userId <= 0) admin_fail('ID utente non valido.');
        if ($reason === '') admin_fail('Inserisci il motivo del warn.');

        $target = admin_fetch_user($mysqli, $userId);
        if (!$target) admin_fail('Utente non trovato.', 404);
        if ((int)$adminUser['id'] === $userId) admin_fail('Non puoi warnare te stesso.', 403);
        if (!admin_can_manage_user($adminUser, $target, false)) admin_fail('Non hai i permessi per moderare questo utente.', 403);

        $res = mod_issue_warn(
            $mysqli,
            $userId,
            (int)$adminUser['id'],
            (string)$adminUser['username'],
            $reason,
            $severity,
            $expiresDays,
            $privateNote,
            $sendEmail,
            $reportSource,
            $reportId
        );
        if (!$res['ok']) {
            admin_fail($res['error'] ?? 'Errore durante l\'emissione del warn.', 500);
        }

        if ($closeReport && $reportSource && $reportId) {
            cripsum_set_report_status($mysqli, $reportSource, $reportId, 'reviewed', (int)$adminUser['id']);
        }

        admin_log($mysqli, (int)$adminUser['id'], 'warn_user', $userId, [
            'warn_id' => $res['warn_id'],
            'severity' => $severity,
            'reason' => $reason,
            'expires_days' => $expiresDays,
            'send_email' => $sendEmail,
        ]);

        admin_ok([
            'message' => 'Warn emesso e notificato all\'utente.',
            'warn_id' => $res['warn_id'],
            'moderation' => $res['summary'],
        ]);
    }

    if ($action === 'revoke_warn') {
        $warnId = (int)($input['warn_id'] ?? 0);
        $reason = trim((string)($input['reason'] ?? $input['revoke_reason'] ?? ''));
        if ($warnId <= 0) admin_fail('ID warn non valido.');

        $res = mod_revoke_warn($mysqli, $warnId, (int)$adminUser['id'], (string)$adminUser['username'], $reason);
        if (!$res['ok']) {
            admin_fail($res['error'] ?? 'Impossibile revocare il warn.', 400);
        }

        admin_log($mysqli, (int)$adminUser['id'], 'revoke_warn', (int)$res['user_id'], [
            'warn_id' => $warnId,
            'reason' => $reason ?: null,
        ]);

        admin_ok(['message' => 'Warn revocato.']);
    }

    // Mute: l'utente legge la chat globale ma non ci scrive, fino alla scadenza.
    if ($action === 'mute') {
        $userId = (int)($input['user_id'] ?? 0);
        $minutes = (int)($input['minutes'] ?? 0);
        $reason = trim((string)($input['reason'] ?? ''));
        $sendEmail = filter_var($input['send_email'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($userId <= 0) admin_fail('ID utente non valido.');
        if ($reason === '') admin_fail('Inserisci il motivo del mute.');

        $target = admin_fetch_user($mysqli, $userId);
        if (!$target) admin_fail('Utente non trovato.', 404);
        if ((int)$adminUser['id'] === $userId) admin_fail('Non puoi mutare te stesso.', 403);
        if (!admin_can_manage_user($adminUser, $target, false)) admin_fail('Non hai i permessi per moderare questo utente.', 403);

        $closeRaw = $input['close_report'] ?? null;
        $reportSource = is_array($closeRaw) && !empty($closeRaw['source']) ? trim((string)$closeRaw['source']) : null;
        $reportId = is_array($closeRaw) && !empty($closeRaw['id']) ? (int)$closeRaw['id'] : null;

        $res = mod_issue_mute(
            $mysqli,
            $userId,
            (int)$adminUser['id'],
            (string)$adminUser['username'],
            $reason,
            $minutes,
            trim((string)($input['private_note'] ?? $input['staff_note'] ?? '')),
            $sendEmail,
            $reportSource,
            $reportId
        );
        if (!$res['ok']) {
            admin_fail($res['error'] ?? 'Errore durante il mute.', 400);
        }

        if ($reportSource && $reportId) {
            cripsum_set_report_status($mysqli, $reportSource, $reportId, 'reviewed', (int)$adminUser['id']);
        }

        admin_log($mysqli, (int)$adminUser['id'], 'mute_user', $userId, [
            'mute_id' => $res['mute_id'],
            'minutes' => $minutes,
            'until' => $res['until'],
            'reason' => $reason,
        ]);

        admin_ok([
            'message' => 'Utente mutato nella chat globale per ' . mod_duration_label($minutes) . '.',
            'mute_id' => $res['mute_id'],
            'until' => $res['until'],
            'moderation' => $res['summary'],
        ]);
    }

    if ($action === 'unmute') {
        $userId = (int)($input['user_id'] ?? 0);
        if ($userId <= 0) admin_fail('ID utente non valido.');

        $target = admin_fetch_user($mysqli, $userId);
        if (!$target) admin_fail('Utente non trovato.', 404);
        if (!admin_can_manage_user($adminUser, $target, false)) admin_fail('Non hai i permessi per moderare questo utente.', 403);

        $res = mod_lift_mute($mysqli, $userId, (int)$adminUser['id'], (string)$adminUser['username'], trim((string)($input['reason'] ?? '')));
        if (!$res['ok']) {
            admin_fail($res['error'] ?? 'Impossibile togliere il mute.', 400);
        }

        admin_log($mysqli, (int)$adminUser['id'], 'unmute_user', $userId, []);
        admin_ok(['message' => 'Mute tolto.', 'moderation' => $res['summary']]);
    }

    if ($action === 'add_note') {
        $userId = (int)($input['user_id'] ?? 0);
        $note = trim((string)($input['note'] ?? ''));
        if ($userId <= 0) admin_fail('ID utente non valido.');
        if ($note === '') admin_fail('Scrivi una nota.');

        $target = admin_fetch_user($mysqli, $userId);
        if (!$target) admin_fail('Utente non trovato.', 404);

        $res = mod_add_staff_note($mysqli, $userId, (int)$adminUser['id'], $note);
        if (!$res['ok']) {
            admin_fail($res['error'] ?? 'Errore salvataggio nota.', 500);
        }

        admin_log($mysqli, (int)$adminUser['id'], 'add_staff_note', $userId, ['note_id' => $res['note_id']]);
        admin_ok(['message' => 'Nota interna salvata.', 'note_id' => $res['note_id']]);
    }

    admin_fail('Azione non valida.');
} catch (Throwable $e) {
    admin_fail($e->getMessage(), 500);
}
