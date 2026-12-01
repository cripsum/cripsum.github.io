<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../includes/api/tokens.php';

/**
 * App di «Collega con Cripsum» (pannello: Sito > App).
 *
 * GET   l'elenco, con chi le ha fatte e quanti le usano.
 * POST  verify, unverify, suspend, restore. Sospendere chiude subito tutti i
 *       collegamenti: i token smettono di funzionare alla richiesta dopo.
 */

try {
    if (!api_tokens_ready()) {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            admin_ok(['ready' => false, 'apps' => [], 'keys' => 0]);
        }
        admin_fail('Manca la migrazione 2026_12_03_api_v1.sql.', 409);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = admin_input();
        $id = (int)($input['id'] ?? 0);
        $action = (string)($input['action'] ?? '');
        $app = api_row('SELECT a.id, a.name, a.user_id, a.status, a.verified FROM oauth_apps a WHERE a.id = ?', 'i', [$id]);
        if (!$app) {
            admin_fail('App non trovata.', 404);
        }
        switch ($action) {
            case 'verify':
            case 'unverify':
                api_exec('UPDATE oauth_apps SET verified = ? WHERE id = ?', 'ii', [$action === 'verify' ? 1 : 0, $id]);
                break;
            case 'suspend':
                api_exec("UPDATE oauth_apps SET status = 'suspended', verified = 0 WHERE id = ?", 'i', [$id]);
                api_exec('UPDATE oauth_tokens SET revoked_at = NOW() WHERE app_id = ? AND revoked_at IS NULL', 'i', [$id]);
                api_exec('DELETE FROM oauth_codes WHERE app_id = ?', 'i', [$id]);
                break;
            case 'restore':
                api_exec("UPDATE oauth_apps SET status = 'active' WHERE id = ?", 'i', [$id]);
                break;
            default:
                admin_fail('Azione non valida.');
        }
        admin_log($mysqli, (int)$adminUser['id'], 'api_app_' . $action, (int)$app['user_id'], ['app' => (string)$app['name'], 'app_id' => $id]);
    }

    $apps = array_map(static function (array $a): array {
        $a = api_app_row($a);

        return [
            'id' => (int)$a['id'],
            'name' => (string)$a['name'],
            'description' => (string)$a['description'],
            'homepage' => (string)$a['homepage'],
            'redirect_uris' => $a['redirect_uris'],
            'type' => (string)$a['type'],
            'status' => (string)$a['status'],
            'verified' => (int)$a['verified'] === 1,
            'created_at' => (string)$a['created_at'],
            'owner' => ['id' => (int)$a['user_id'], 'username' => (string)($a['username'] ?? '')],
            'users' => (int)$a['users'],
            'last_used_at' => $a['last_used_at'],
        ];
    }, api_rows('SELECT a.*, u.username, (SELECT COUNT(*) FROM oauth_grants g WHERE g.app_id = a.id AND g.revoked_at IS NULL) AS users,
            (SELECT MAX(g.last_used_at) FROM oauth_grants g WHERE g.app_id = a.id) AS last_used_at
        FROM oauth_apps a LEFT JOIN utenti u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 300'));

    admin_ok(['ready' => true, 'apps' => $apps, 'keys' => api_value('SELECT COUNT(*) FROM api_keys WHERE revoked_at IS NULL AND (expires_at IS NULL OR expires_at > NOW())')]);
} catch (Throwable $e) {
    error_log('[admin/api_apps] ' . $e->getMessage());
    admin_fail('Errore nel caricamento delle app.', 500);
}
