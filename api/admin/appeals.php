<?php
/**
 * Pannello admin: Ricorsi (gruppo Community).
 *
 * GET  ?action=list&status=pending|accepted|rejected|all&page=N
 * GET  ?action=detail&id=N
 * POST {action: "decide", id, decision: "accept"|"reject", reply}
 *
 * Regole e avvisi stanno in includes/moderation_appeals.php. Qui si
 * controlla chi può decidere: come per ban e unban, un admin decide sui
 * ricorsi degli utenti, l'owner su tutti; nessuno sui propri.
 */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../includes/moderation_appeals.php';

try {
    if (!appeals_ready($mysqli)) {
        admin_ok([
            'ready' => false,
            'migration' => 'migrations/2026_12_05_ricorsi.sql',
            'items' => [],
            'counts' => ['pending' => 0, 'accepted' => 0, 'rejected' => 0],
        ]);
    }

    $canDecide = static function (int $userId) use ($mysqli, $adminUser): bool {
        $target = admin_fetch_user($mysqli, $userId);
        return $target !== null && admin_can_manage_user($adminUser, $target, false);
    };

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $action = (string)($_GET['action'] ?? 'list');

        if ($action === 'detail') {
            $detail = appeal_admin_detail($mysqli, (int)($_GET['id'] ?? 0));
            if (!$detail) {
                admin_fail('Ricorso non trovato.', 404);
            }
            $issuer = $detail['action']['admin_id'] ?? ($detail['snapshot']['admin_id'] ?? null);
            admin_ok([
                'ready' => true,
                'detail' => $detail,
                'can_decide' => $canDecide((int)$detail['appeal']['user_id']),
                'is_issuer' => $issuer !== null && (int)$issuer === (int)$adminUser['id'],
            ]);
        }

        $status = (string)($_GET['status'] ?? 'pending');
        $list = appeal_admin_list($mysqli, $status, (int)($_GET['page'] ?? 1));
        admin_ok(['ready' => true, 'status' => $status] + $list);
    }

    $input = admin_input();
    if (($input['action'] ?? '') !== 'decide') {
        admin_fail('Azione non valida.');
    }

    $appealId = (int)($input['id'] ?? 0);
    $detail = appeal_admin_detail($mysqli, $appealId);
    if (!$detail) {
        admin_fail('Ricorso non trovato.', 404);
    }
    if (!$canDecide((int)$detail['appeal']['user_id'])) {
        admin_fail('Non puoi decidere i ricorsi di questo utente.', 403);
    }

    $decision = (string)($input['decision'] ?? '');
    $result = appeal_decide($mysqli, $appealId, $adminUser, $decision, (string)($input['reply'] ?? ''));
    if (!$result['ok']) {
        admin_fail($result['message']);
    }

    admin_log($mysqli, (int)$adminUser['id'], $decision === 'accept' ? 'appeal_accept' : 'appeal_reject', (int)$detail['appeal']['user_id'], array_filter([
        'ricorso' => $appealId,
        'provvedimento' => $detail['appeal']['action_type'],
        'esito' => $result['outcome'] ?? null,
    ], static fn($v) => $v !== null));

    admin_ok([
        'message' => $result['message'],
        'outcome' => $result['outcome'] ?? null,
        'pending' => appeal_pending_count($mysqli),
    ]);
} catch (Throwable $e) {
    error_log('[admin appeals] ' . $e->getMessage());
    admin_fail('Errore nei ricorsi: ' . $e->getMessage(), 500);
}
