<?php
/**
 * Cripsum™ — Email di conferma degli acquisti (Premium e Godo Shards).
 *
 * Il Codice del Consumo (art. 51, comma 7) chiede di confermare su un
 * "supporto durevole" un acquisto di contenuti digitali e, quando la
 * fornitura parte subito, anche la rinuncia al recesso data nel checkout.
 * Questa email e' quella conferma: cosa, quanto, quando, con quale ID
 * ordine, e la frase della spunta.
 *
 * Parte dopo che il pagamento e' gia' registrato: se l'invio fallisce si
 * scrive nel log e basta, l'acquisto resta valido. Il testo e' in italiano e
 * in inglese insieme, perche' nel webhook non si sa in che lingua stava
 * navigando chi ha pagato.
 *
 * @package Cripsum\Shop
 */

require_once __DIR__ . '/../config/email_config.php';
require_once __DIR__ . '/email_template.php';

/**
 * Invia la conferma a chi ha pagato (Design System Email unificato Cripsum™).
 */
function cripsum_send_purchase_receipt(mysqli $mysqli, int $buyerId, array $order): bool
{
    try {
        if ($buyerId <= 0) {
            return false;
        }

        $stmt = $mysqli->prepare("SELECT username, email FROM utenti WHERE id = ? LIMIT 1");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $buyerId);
        $stmt->execute();
        $buyer = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();

        $email = trim((string)($buyer['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $subject = 'Conferma acquisto / Purchase confirmation - ' . SITE_NAME;
        $opts = cripsum_purchase_receipt_opts((string)($buyer['username'] ?? ''), $order);

        if (!cripsum_send_email($email, $subject, $opts, 'tos@cripsum.com')) {
            error_log('[purchase_receipt] invio non riuscito per l\'utente ' . $buyerId);
            return false;
        }

        return true;
    } catch (Throwable $e) {
        error_log('[purchase_receipt] ' . $e->getMessage());
        return false;
    }
}

/** Intestazione MIME in UTF-8 (compatibilita' con chiamanti storici). */
function cripsum_mime_header(string $text): string
{
    return cripsum_email_mime($text);
}

function cripsum_purchase_receipt_opts(string $username, array $order): array
{
    $cents = (int)($order['amount_cents'] ?? 0);
    $currency = strtoupper((string)($order['currency'] ?? 'EUR'));
    $amountIt = number_format($cents / 100, 2, ',', '.') . ' ' . $currency;
    $amountEn = number_format($cents / 100, 2, '.', ',') . ' ' . $currency;
    $date = date('d/m/Y H:i');

    $productIt = (string)($order['product_it'] ?? '');
    $productEn = (string)($order['product_en'] ?? $productIt);
    $detailIt = trim((string)($order['detail_it'] ?? ''));
    $detailEn = trim((string)($order['detail_en'] ?? ''));
    $gateway = (string)($order['gateway'] ?? '');
    $orderId = (string)($order['order_id'] ?? '');
    $siteName = defined('SITE_NAME') ? (string)SITE_NAME : 'Cripsum™';
    $siteUrl = rtrim(defined('SITE_URL') ? (string)SITE_URL : 'https://cripsum.com', '/');

    $rowsIt = [['Prodotto', $productIt]];
    if ($detailIt !== '') $rowsIt[] = ['Dettagli', $detailIt];
    $rowsIt[] = ['Importo', $amountIt];
    $rowsIt[] = ['Data', $date];
    $rowsIt[] = ['Pagamento', $gateway];
    $rowsIt[] = ['ID ordine', $orderId];

    $rowsEn = [['Product', $productEn]];
    if ($detailEn !== '') $rowsEn[] = ['Details', $detailEn];
    $rowsEn[] = ['Amount', $amountEn];
    $rowsEn[] = ['Date', $date];
    $rowsEn[] = ['Payment', $gateway];
    $rowsEn[] = ['Order ID', $orderId];

    return [
        'category' => 'commerce',
        'lang' => 'it',
        'preheader' => "Ricevuta ordine {$productIt} ({$amountIt}) - {$siteName}",
        'primary' => [
            'title' => 'Conferma del tuo acquisto',
            'intro' => "Ciao **{$username}**, abbiamo ricevuto il tuo pagamento e accreditato il contenuto sul tuo account. Ecco il riepilogo.",
            'rows' => $rowsIt,
            'callout' => [
                'type' => 'info',
                'text' => 'Al momento dell\'acquisto hai chiesto di ricevere subito il contenuto digitale e hai preso atto che, per questo, perdi il diritto di recesso di 14 giorni (art. 59, lett. o, Codice del Consumo). Restano validi i tuoi diritti se il contenuto non arriva o non funziona: in quel caso scrivici a **tos@cripsum.com**.',
            ],
            'secondary_note' => "Venditore: il team di {$siteName} ({$siteUrl}) · Assistenza: tos@cripsum.com",
        ],
        'secondary' => [
            'title' => 'Purchase confirmation',
            'intro' => "Hi **{$username}**, we received your payment and credited the content to your account. Here is the summary.",
            'rows' => $rowsEn,
            'callout' => [
                'type' => 'info',
                'text' => 'When you bought it, you asked to receive the digital content right away and acknowledged that you therefore lose your 14-day right of withdrawal. Your statutory rights still apply if the content is not delivered or does not work: write to **tos@cripsum.com**.',
            ],
            'secondary_note' => "Seller: the {$siteName} team ({$siteUrl}) · Support: tos@cripsum.com",
        ],
    ];
}

function cripsum_purchase_receipt_html(string $username, array $order): string
{
    return cripsum_render_email(cripsum_purchase_receipt_opts($username, $order))['html'];
}
