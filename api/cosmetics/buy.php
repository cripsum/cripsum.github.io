<?php
/**
 * Shop Godos — compra un pezzo o un Set.
 *
 * POST JSON {kind: "item"|"set", id, expected_price, nonce, lang}
 *      con il token CSRF in X-CSRF-Token (o csrf_token nel corpo).
 *
 * expected_price e' il prezzo che la pagina ha mostrato: se nel frattempo e'
 * cambiato (vetrina nuova, pezzo comprato da un'altra scheda) risponde 409
 * prezzo_cambiato con il prezzo nuovo, senza spendere niente.
 * nonce: 32 caratteri esadecimali nuovi a ogni conferma; la stessa richiesta
 * ripetuta restituisce lo stesso acquisto (replay: true) senza spendere.
 *
 * Le regole stanno in includes/cosmetics/purchase.php.
 */
require_once __DIR__ . '/../../includes/cosmetics/api.php';
require_once __DIR__ . '/../../includes/stats_tracker.php';
require_once __DIR__ . '/../../includes/mission_tracker.php';

[$mysqli, $user, $input, $lang] = cosm_api_begin('POST');

cosm_api_run($lang, static function () use ($mysqli, $user, $input): array {
    $result = cosm_buy(
        $mysqli,
        $user['id'],
        (string)($input['kind'] ?? ''),
        (int)($input['id'] ?? 0),
        (int)($input['expected_price'] ?? -1),
        strtolower((string)($input['nonce'] ?? ''))
    );

    $owned = cosm_owned($mysqli, $user['id']);
    return $result + [
        'owned' => array_keys($owned),
        'loadout' => cosm_api_loadout_view(cosm_loadout($mysqli, $user['id'])),
    ];
});
