<?php
declare(strict_types=1);

/** «Collega con Cripsum»: scambia un codice, o un rinnovo, con un token. */

require_once __DIR__ . '/../includes/api/oauth.php';

oauth_endpoint(static function (array $app, array $post): array {
    return match (is_string($post['grant_type'] ?? null) ? $post['grant_type'] : '') {
        'authorization_code' => oauth_exchange_code($app, $post),
        'refresh_token' => oauth_refresh($app, $post),
        default => throw new OAuthError('unsupported_grant_type', 'Use authorization_code or refresh_token.'),
    };
});
