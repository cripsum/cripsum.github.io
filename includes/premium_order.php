<?php
declare(strict_types=1);

/**
 * L'acquisto di Cripsum™ Premium visto dalla pagina: dove si torna dopo aver
 * pagato e se l'attivazione e' gia' arrivata.
 *
 * Con PayPal il Premium si attiva mentre la pagina aspetta
 * (api/capture_paypal_order.php). Con Stripe lo attiva il webhook
 * (api/stripe_webhook.php), che puo' arrivare qualche secondo dopo il ritorno
 * sul sito: per questo il checkout chiede ad api/premium_status.php.
 */

/** Vero quando l'acquisto e' attivo: il Premium di chi paga, o il regalo che ha fatto a $giftTo. */
function cripsum_premium_order_done(mysqli $mysqli, int $userId, string $giftTo = ''): bool
{
    if ($giftTo === '') {
        $stmt = $mysqli->prepare('SELECT 1 FROM utenti WHERE id = ? AND is_premium = 1 LIMIT 1');
        $stmt->bind_param('i', $userId);
    } else {
        $stmt = $mysqli->prepare('SELECT 1 FROM premium_gifts g JOIN utenti u ON u.id = g.recipient_id WHERE g.sender_id = ? AND u.username = ? LIMIT 1');
        $stmt->bind_param('is', $userId, $giftTo);
    }
    $stmt->execute();
    $done = (bool)$stmt->get_result()->fetch_row();
    $stmt->close();

    // Il webhook non conosce la sessione di chi ha pagato: si aggiorna qui.
    if ($done && $giftTo === '') {
        $_SESSION['is_premium'] = 1;
    }
    return $done;
}

/**
 * Dove Stripe riporta chi ha pagato ($state 'success') o ci ha ripensato
 * ('cancel'). Gli indirizzi in config/stripe_config.php puntano all'editor,
 * che non dice niente a chi torna: si usa il checkout, che ha le sue schermate.
 * Un indirizzo diverso messo apposta nella configurazione resta com'e'.
 */
function cripsum_premium_return_url(string $configured, string $lang, string $state, string $giftTo = ''): string
{
    $parts = parse_url($configured);
    if (!is_array($parts) || empty($parts['host']) || !preg_match('#/(edit-profile|checkout-premium)(\.php)?$#', $parts['path'] ?? '')) {
        return str_replace('/it/', '/' . $lang . '/', $configured);
    }
    $query = ['payment' => $state] + ($giftTo !== '' ? ['gift_to' => $giftTo] : []);
    $port = isset($parts['port']) ? ':' . $parts['port'] : '';
    return ($parts['scheme'] ?? 'https') . '://' . $parts['host'] . $port . '/' . $lang . '/checkout-premium?' . http_build_query($query);
}
