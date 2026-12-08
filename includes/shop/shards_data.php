<?php
/**
 * Shop Godo Shards: testi, saldo, pacchetti, cambio e ritorno dai pagamenti.
 * Lo usano la pagina di sempre (pages/gacha.php) e lo Shop Godos
 * (includes/cosmetics/pages/shop.php), che ha la stessa scheda Godo Shards.
 * Si include con $shopLang impostata, $mysqli aperta e login gia' verificato.
 */

require_once __DIR__ . '/shop_common.php';
require_once __DIR__ . '/gacha_catalog.php';

$en = $shopLang === 'en';

$G = $en ? [
    'title' => 'Godo Shards Shop',
    'godos_hint' => 'Free currency obtained by using the website.',
    'shards_hint' => 'Premium currency used to pull.',
    'back' => 'Back to Gacha',
    'tab_buy' => 'Buy Shards',
    'tab_godos' => 'Godos Shop',
    'bonus_strip' => 'The first purchase of each pack is doubled: the big number already includes your free Shards.',
    'bonus_badge' => 'x2 Bonus',
    'bonus_title' => 'The first purchase of this package doubles the shards!',
    'bonus_note' => '+%d Shards Free!',
    'pity' => '⭐ Full pity',
    'best' => 'Best offer',
    'value' => '+%d%% value',
    'per_shard' => '%s per Shard',
    'buy' => 'Buy',
    'no_packages' => 'No packs on sale right now. Come back soon.',
    'pulls' => '%d Pulls',
    'pulls_multi' => '%d Pulls (%d Multi)',
    'pulls_mixed' => '%d Pulls (%d Multi + %d Pulls)',
    'rate_badge' => '%s Godos = 1 Shard',
    'convert_title' => 'Convert Godos to Shards',
    'convert_cost' => 'Cost: %s Godos / each',
    'convert_btn' => 'Convert Godos',
    'reverse_rate_badge' => '1 Shard = %s Godos',
    'reverse_convert_title' => 'Convert Shards to Godos',
    'reverse_convert_sub' => 'Cosmetics & Shop',
    'reverse_convert_yield' => 'Yield: %s Godos / Shard',
    'reverse_convert_btn' => 'Convert Shards',
    'gacha_pulls' => 'Gacha Pulls',
    'left' => 'Only %d left!',
    'sold_out' => 'Sold out',
    'unlimited' => 'Unlimited availability',
    'ends_in' => 'Ends in',
    'starts_on' => 'From %s',
    'coming' => 'Coming soon',
    'exclusive' => 'Exclusive Badge',
    'cost' => 'Cost: %s Godos',
    'owned' => 'Owned',
    'missing' => 'You need %s more Godos',
    'no_items' => 'Nothing to buy with Godos right now.',
    'pay_success' => 'Payment completed! Your Shards have been credited.',
    'pay_pending' => 'Payment received: crediting your Shards…',
    'pay_cancel' => 'Payment cancelled.',
    'pay_invalid' => 'That pack is no longer on sale.',
    'pay_waiver' => 'To buy Shards, first confirm that you want them right away and that you give up your right of withdrawal.',
    'waiver' => 'I want to receive the Shards right away and I acknowledge that, because delivery starts immediately, I lose my 14-day right of withdrawal. I have read the <a href="tos" target="_blank" rel="noopener">Terms of Service</a>.',
    'waiver_note' => 'If you are under 18, ask a parent for permission before buying. You will get a confirmation email after paying.',
    'conv_success' => 'Conversion completed',
    'conv_error' => 'Conversion failed. Check your balance and try again.',
    'close' => 'Close',
    'history' => 'Movements',
    'history_kicker' => 'Wallet',
    'history_title' => 'Latest movements',
    'history_loading' => 'Loading…',
    'history_all' => 'See full history',
    'secure' => 'Secure checkout',
    'choose_pay' => 'Choose how to pay',
    'buying' => 'You are purchasing <strong id="modal-pkg-name"></strong> for <strong id="modal-pkg-price"></strong>.',
    'card' => 'Pay by card',
    'or' => 'or',
    'paypal_loading' => 'Loading PayPal…',
    'convert_kicker' => '%s Godos = 1 Shard',
    'convert_modal' => 'Convert Godos',
    'reverse_convert_kicker' => '1 Shard = %s Godos',
    'reverse_convert_modal' => 'Convert Shards',
    'total_cost' => 'Total cost',
    'total_shards_used' => 'Shards used',
    'dir_g2s' => 'Godos → Shards',
    'dir_s2g' => 'Shards → Godos',
    'cancel' => 'Cancel',
    'confirm_conversion' => 'Confirm conversion',
    'confirm_kicker' => 'Confirm Purchase',
    'confirm_title' => 'Are you sure?',
    'confirm_text' => 'Do you want to purchase this item for your profile?',
    'price' => 'Price:',
    'confirm_buy' => 'Confirm Purchase',
    'unlocked' => 'Unlocked!',
    'completed' => 'Purchase Completed',
    'bought_badge' => 'You have successfully purchased this badge.',
    'awesome' => 'Awesome!',
    'max' => 'Max',
    'quantity' => 'Shards to buy',
] : [
    'title' => 'Shop Godo Shards',
    'godos_hint' => 'Valuta gratuita ottenibile usando il sito.',
    'shards_hint' => 'Valuta premium usata per pullare.',
    'back' => 'Torna al Gacha',
    'tab_buy' => 'Acquista Shards',
    'tab_godos' => 'Negozio Godos',
    'bonus_strip' => 'Il primo acquisto di ogni pacchetto vale doppio: il numero grande comprende già le Shards in regalo.',
    'bonus_badge' => 'x2 Bonus',
    'bonus_title' => 'Il primo acquisto di questo pacchetto raddoppia le shards!',
    'bonus_note' => '+%d Shards Gratis!',
    'pity' => '⭐ Pity completo',
    'best' => 'Miglior offerta',
    'value' => '+%d%% valore',
    'per_shard' => '%s a Shard',
    'buy' => 'Acquista',
    'no_packages' => 'Nessun pacchetto in vendita al momento. Torna presto.',
    'pulls' => '%d Pull',
    'pulls_multi' => '%d Pull (%d Multi)',
    'pulls_mixed' => '%d Pull (%d Multi + %d Pull)',
    'rate_badge' => '%s Godos = 1 Shard',
    'convert_title' => 'Converti Godos in Shards',
    'convert_cost' => 'Costo: %s Godos / cad',
    'convert_btn' => 'Converti Godos',
    'reverse_rate_badge' => '1 Shard = %s Godos',
    'reverse_convert_title' => 'Converti Shards in Godos',
    'reverse_convert_sub' => 'Cosmetici e Shop',
    'reverse_convert_yield' => 'Ricevi: %s Godos / Shard',
    'reverse_convert_btn' => 'Converti Shards',
    'gacha_pulls' => 'Gacha Pulls',
    'left' => 'Solo %d rimasti!',
    'sold_out' => 'Esaurito',
    'unlimited' => 'Disponibilità illimitata',
    'ends_in' => 'Termina tra',
    'starts_on' => 'Dal %s',
    'coming' => 'In arrivo',
    'exclusive' => 'Badge Esclusivo',
    'cost' => 'Costo: %s Godos',
    'owned' => 'Posseduto',
    'missing' => 'Ti mancano %s Godos',
    'no_items' => 'Niente da comprare con i Godos, per ora.',
    'pay_success' => 'Pagamento completato! Le tue Shards sono state accreditate.',
    'pay_pending' => 'Pagamento ricevuto: accredito delle Shards in corso…',
    'pay_cancel' => 'Pagamento annullato.',
    'pay_invalid' => 'Questo pacchetto non è più in vendita.',
    'pay_waiver' => 'Per comprare le Shards conferma prima di volerle ricevere subito e di rinunciare al diritto di recesso.',
    'waiver' => 'Voglio ricevere subito le Shards e prendo atto che, iniziando subito la fornitura, perdo il diritto di recesso di 14 giorni (art. 59, lett. o, Codice del Consumo). Ho letto i <a href="tos" target="_blank" rel="noopener">Termini di servizio</a>.',
    'waiver_note' => 'Se sei minorenne, chiedi il permesso a un genitore prima di comprare. Dopo il pagamento ti arriva una email di conferma.',
    'conv_success' => 'Conversione completata',
    'conv_error' => 'Conversione non riuscita. Controlla il saldo e riprova.',
    'close' => 'Chiudi',
    'history' => 'Movimenti',
    'history_kicker' => 'Portafoglio',
    'history_title' => 'Ultimi movimenti',
    'history_loading' => 'Carico…',
    'history_all' => 'Vedi tutto lo storico',
    'secure' => 'Checkout sicuro',
    'choose_pay' => 'Scegli come pagare',
    'buying' => 'Stai acquistando <strong id="modal-pkg-name"></strong> per <strong id="modal-pkg-price"></strong>.',
    'card' => 'Paga con carta',
    'or' => 'oppure',
    'paypal_loading' => 'Caricamento PayPal…',
    'convert_kicker' => '%s Godos = 1 Shard',
    'convert_modal' => 'Converti Godos',
    'reverse_convert_kicker' => '1 Shard = %s Godos',
    'reverse_convert_modal' => 'Converti Shards',
    'total_cost' => 'Costo totale',
    'total_shards_used' => 'Shards convertite',
    'dir_g2s' => 'Godos → Shards',
    'dir_s2g' => 'Shards → Godos',
    'cancel' => 'Annulla',
    'confirm_conversion' => 'Conferma conversione',
    'confirm_kicker' => 'Conferma Acquisto',
    'confirm_title' => 'Sei sicuro?',
    'confirm_text' => 'Vuoi acquistare questo oggetto per il tuo profilo?',
    'price' => 'Prezzo:',
    'confirm_buy' => 'Conferma Acquisto',
    'unlocked' => 'Oggetto Sbloccato!',
    'completed' => 'Acquisto Completato',
    'bought_badge' => 'Hai acquistato correttamente il badge.',
    'awesome' => 'Fantastico!',
    'max' => 'Max',
    'quantity' => 'Shards da comprare',
];

$num = static fn($value): string => $en ? number_format((float)$value, 0, '.', ',') : number_format((float)$value, 0, ',', '.');
$money = static fn(float $value): string => $en ? '€' . number_format($value, 2, '.', ',') : '€' . number_format($value, 2, ',', '.');

$userId = (int)$_SESSION['user_id'];

/* ── Saldo ───────────────────────────────────────────────────────────── */

$stmtUser = $mysqli->prepare('SELECT soldi, godoshards_balance FROM utenti WHERE id = ? LIMIT 1');
$stmtUser->bind_param('i', $userId);
$stmtUser->execute();
$resUser = $stmtUser->get_result()->fetch_assoc();
$stmtUser->close();

$soldi = (int)($resUser['soldi'] ?? 0);
$godoshards = (int)($resUser['godoshards_balance'] ?? 0);

/* ── Pacchetti di Shards ─────────────────────────────────────────────── */

$usedBonuses = [];
$stmtB = $mysqli->prepare('SELECT package_id FROM first_purchase_bonuses WHERE user_id = ? AND first_purchase_bonus_used = 1');
if ($stmtB) {
    $stmtB->bind_param('i', $userId);
    $stmtB->execute();
    $resB = $stmtB->get_result();
    while ($row = $resB->fetch_assoc()) {
        $usedBonuses[] = $row['package_id'];
    }
    $stmtB->close();
}

// Pacchetti, prezzi ed evidenza si gestiscono dal pannello admin.
$packages = gacha_packages_for_sale($mysqli);
$anyBonus = false;
foreach (array_keys($packages) as $pid) {
    if (!in_array($pid, $usedBonuses, true)) {
        $anyBonus = true;
        break;
    }
}

// Il "+X% valore" si misura rispetto a 10 Shards a 0,99 €, come sempre.
$baseRate = 10 / 0.99;

$formatPulls = static function (int $shards) use ($G): string {
    $multi = intdiv($shards, 10);
    $single = $shards % 10;
    if ($multi > 0 && $single > 0) {
        return sprintf($G['pulls_mixed'], $shards, $multi, $single);
    }
    if ($multi > 0) {
        return sprintf($G['pulls_multi'], $shards, $multi);
    }
    return sprintf($G['pulls'], $shards);
};

$rate = gacha_godos_per_shard($mysqli);

/* ── Ritorno da un pagamento o da una conversione ────────────────────── */

$paymentStatus = (string)($_GET['payment'] ?? '');
$conversionStatus = (string)($_GET['conversion'] ?? '');
$convertedShards = max(0, (int)($_GET['shards'] ?? 0));
$convertedGodos = max(0, (int)($_GET['godos'] ?? 0));
$invalidPackage = ($_GET['error'] ?? '') === 'invalid_package';
$waiverMissing = ($_GET['error'] ?? '') === 'waiver';

// Dopo Stripe le Shards arrivano con il webhook, che puo' metterci qualche
// secondo: se c'e' lo storico ordini la pagina aspetta quello invece di
// annunciare un accredito che magari non c'e' ancora.
$stripeSession = (string)($_GET['session_id'] ?? '');
$pendingSession = ($paymentStatus === 'success' && preg_match('/^cs_[A-Za-z0-9_]{8,250}$/', $stripeSession) && gacha_orders_ready($mysqli))
    ? $stripeSession
    : '';
