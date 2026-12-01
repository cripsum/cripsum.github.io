<?php
declare(strict_types=1);

/**
 * API pubbliche v1 — chiude tutto quello che apre l'account dall'esterno:
 * chiavi, collegamenti e token. Si chiama con un ban, una richiesta di
 * cancellazione o un reset della password. Non fa mai fallire chi la chiama e
 * non ha bisogno del resto delle API.
 */
function api_revoke_all(mysqli $mysqli, int $userId): void
{
    if ($userId <= 0) {
        return;
    }
    try {
        foreach ([
            'api_keys' => 'UPDATE api_keys SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL',
            'oauth_grants' => 'UPDATE oauth_grants SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL',
            'oauth_tokens' => 'UPDATE oauth_tokens SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL',
            'oauth_codes' => 'DELETE FROM oauth_codes WHERE user_id = ?',
        ] as $table => $sql) {
            if (!auth_table_exists($mysqli, $table)) {
                continue;
            }
            $stmt = $mysqli->prepare($sql);
            if ($stmt) {
                $stmt->bind_param('i', $userId);
                $stmt->execute();
                $stmt->close();
            }
        }
    } catch (Throwable $e) {
        error_log('[api revoke] ' . $e->getMessage());
    }
}
