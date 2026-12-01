<?php
declare(strict_types=1);

/** «Collega con Cripsum»: l'app restituisce un token che non le serve piu' (RFC 7009). */

require_once __DIR__ . '/../includes/api/oauth.php';

oauth_endpoint(static function (array $app, array $post): ?array {
    oauth_revoke($app, $post);

    return null;
});
