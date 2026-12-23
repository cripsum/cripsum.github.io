<?php
/**
 * Checkout di Cripsum™ Premium: la pagina intera, una per le due lingue.
 * it/checkout-premium.php e en/checkout-premium.php impostano solo
 * $checkoutLang e includono questo file.
 *
 * A sinistra cosa si compra, con la scheda di chi lo riceve; a destra
 * l'ordine. Chi torna da un pagamento (?payment=success) trova la schermata di
 * conferma al posto dell'ordine. Il prezzo vero e i controlli stanno nel
 * server: api/create_checkout_session.php (carta, Stripe),
 * api/create_paypal_order.php e api/capture_paypal_order.php (PayPal).
 *
 * Testi e vantaggi: includes/premium_copy.php. Stile e comandi:
 * assets/checkout/checkout.css e checkout.js.
 */

require_once __DIR__ . '/../config/session_init.php';
require_once __DIR__ . '/theme.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../config/paypal_config.php';
require_once __DIR__ . '/profile_helpers.php';
require_once __DIR__ . '/premium_copy.php';
require_once __DIR__ . '/premium_order.php';

checkBan($mysqli);
requireLogin();

$ckLang = ($checkoutLang ?? 'it') === 'en' ? 'en' : 'it';
$ckIt = $ckLang === 'it';
$tt = static fn(string $it, string $en): string => $ckIt ? $it : $en;
$ckH = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$ckCopy = cripsum_premium_copy($ckLang);
$ckPrice = $ckCopy['price'];

$ckColumns = 'id, username, is_premium, isBannato, display_name, discord_use_display_name, discord_global_name, discord_username, profile_updated_at';
$ckFind = static function (string $where, string $type, $value) use ($mysqli, $ckColumns): ?array {
    $stmt = $mysqli->prepare("SELECT $ckColumns FROM utenti WHERE $where LIMIT 1");
    $stmt->bind_param($type, $value);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
};
$ckPerson = static fn(array $row): array => [
    'id' => (int)$row['id'],
    'username' => (string)$row['username'],
    'name' => profile_display_name($row),
    'avatar' => profile_avatar_url($row, 256),
];

$ckRow = $ckFind('id = ?', 'i', (int)$_SESSION['user_id']);
if (!$ckRow) {
    header('Location: accedi');
    exit;
}
$ckMe = $ckPerson($ckRow);
$ckOwned = (int)$ckRow['is_premium'] === 1;
$ckQuery = static fn(string $key): string => is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
$ckGiftTo = ltrim($ckQuery('gift_to'), '@');
if (strcasecmp($ckGiftTo, $ckMe['username']) === 0) {
    $ckGiftTo = '';
}
$ckGift = $ckOwned || $ckGiftTo !== '';
$ckDone = $ckQuery('payment') === 'success';
$ckActive = $ckDone && cripsum_premium_order_done($mysqli, $ckMe['id'], $ckGiftTo);
$ckGiftRow = $ckGiftTo !== '' ? $ckFind('username = ?', 's', $ckGiftTo) : null;
$ckGiftPerson = $ckGiftRow ? $ckPerson($ckGiftRow) : null;
$ckShown = $ckDone && $ckGiftPerson ? $ckGiftPerson : $ckMe;

// Gli amici senza Premium, chi si e' visto da poco per primo: si regala con un clic.
$ckFriends = [];
if (!$ckDone) {
    try {
        $stmt = $mysqli->prepare("SELECT $ckColumns FROM utenti
            WHERE is_premium = 0 AND isBannato = 0
              AND id IN (SELECT IF(user_one_id = ?, user_two_id, user_one_id) FROM friendships WHERE user_one_id = ? OR user_two_id = ?)
            ORDER BY ultimo_accesso DESC LIMIT 6");
        $stmt->bind_param('iii', $ckMe['id'], $ckMe['id'], $ckMe['id']);
        $stmt->execute();
        $ckFriends = array_map($ckPerson, $stmt->get_result()->fetch_all(MYSQLI_ASSOC));
        $stmt->close();
    } catch (Throwable $e) {
        $ckFriends = [];
    }
}

// Quello che e' andato storto si dice accanto al punto giusto.
$ckError = $ckQuery('error');
$ckNote = match (true) {
    $ckQuery('payment') === 'cancel' => $tt('Pagamento annullato. Non hai pagato niente.', 'Payment cancelled. You were not charged.'),
    in_array($ckError, ['payment', 'unavailable'], true) => $tt('Il pagamento con la carta non si è aperto e non hai pagato niente. Riprova tra poco o usa PayPal.', 'The card payment did not open and you were not charged. Try again shortly or use PayPal.'),
    $ckError === 'expired' => $tt('La pagina era aperta da troppo tempo. Adesso puoi riprovare.', 'The page had been open for too long. You can try again now.'),
    $ckError === 'user_not_found' && $ckGiftTo === '' => $tt('Non esiste nessuno con quel nome.', 'Nobody has that name.'),
    $ckError === 'already_premium' && $ckGiftTo === '' => $tt('Quella persona ha già Premium.', 'That person already has Premium.'),
    default => '',
};

$ckData = [
    'lang' => $ckLang,
    'me' => $ckMe,
    'owned' => $ckOwned,
    'price' => $ckPrice,
    'csrf' => csrf_token(),
    'paypal' => 'https://www.paypal.com/sdk/js?' . http_build_query(['client-id' => PAYPAL_CLIENT_ID, 'currency' => 'EUR', 'locale' => $tt('it_IT', 'en_US')]),
    'missing' => $ckError === 'waiver',
    'text' => [
        'pay' => $tt('Paga %s', 'Pay %s'),
        'give' => $tt('Regala a %1$s · %2$s', 'Gift to %1$s · %2$s'),
        'giveNone' => $tt('Regala · %s', 'Gift · %s'),
        'opening' => $tt('Apro il pagamento…', 'Opening payment…'),
        'who' => $tt('A chi?', 'For whom?'),
        'needName' => $tt('Scrivi il nome di chi lo riceve.', 'Enter the name of the person receiving it.'),
        'checking' => $tt('Controllo…', 'Checking…'),
        'ready' => $tt('%s può riceverlo.', '%s can receive it.'),
        'none' => $tt('Non esiste nessuno con quel nome.', 'Nobody has that name.'),
        'already' => $tt('%s ha già Premium.', '%s already has Premium.'),
        'self' => $tt('Questo sei tu: per te scegli «Per me».', 'That is you: choose “For me” instead.'),
        'banned' => $tt('Questo account è sospeso.', 'This account is suspended.'),
        'offline' => $tt('Non riesco a controllare il nome. Riprova.', 'Could not check the name. Try again.'),
        'waiver' => $tt('Spunta la casella per continuare.', 'Tick the box to continue.'),
        'paypalFail' => $tt('PayPal non si è caricato.', 'PayPal did not load.'),
        'paypalError' => $tt('PayPal ha avuto un problema e l\'ordine non è partito.', 'PayPal had a problem and the order did not start.'),
        'paypalUnsure' => $tt('Non ho ricevuto la conferma da PayPal. Prima di riprovare controlla se ti è arrivata l\'email; se hai pagato, scrivi al supporto.', 'PayPal did not confirm the payment. Before trying again, check whether you got the email; if you paid, contact support.'),
        'order' => $tt('Ordine %s', 'Order %s'),
        'retry' => $tt('Riprova', 'Try again'),
        'slow' => $tt('Ci vuole più del solito. Appena è attivo ti arriva un\'email; se non la vedi, scrivi al supporto.', 'This is taking longer than usual. You will get an email as soon as it is active; if you do not see it, contact support.'),
    ],
];
if ($ckDone) {
    $ckData['wait'] = $ckActive ? null : '/api/premium_status.php' . ($ckGiftTo !== '' ? '?gift_to=' . rawurlencode($ckGiftTo) : '');
}

/** La scheda di chi riceve il Premium, con la gemma accanto al nome. */
$ckCard = static function (array $who, bool $gift) use ($ckH, $tt, $ckMe): void { ?>
    <div class="ck-card<?= $gift ? ' is-gift' : '' ?>" data-ck-card>
        <span class="ck-card__cover"><img src="<?= $ckH($who['avatar']) ?>" alt="" data-ck-pic></span>
        <span class="ck-card__pfp"><img src="<?= $ckH($who['avatar']) ?>" alt="" width="96" height="96" data-ck-pic><i class="fa-solid fa-gift" aria-hidden="true"></i></span>
        <p class="ck-card__name"><span data-ck-name><?= $ckH($who['name']) ?></span><img class="ck-gem" src="/img/premium.svg" alt="Premium" width="26" height="26"></p>
        <p class="ck-card__url"><?= $ckH(parse_url(cripsum_bio_url(), PHP_URL_HOST)) ?>/<b data-ck-user><?= $ckH($who['username']) ?></b></p>
        <ul class="ck-card__gets">
            <li><img src="/img/godos-icon.png" alt="" width="20" height="20"><span><b data-ck-count="25000">+<?= $tt('25.000', '25,000') ?></b> Godos</span></li>
            <li data-ck-from><i class="fa-solid fa-gift" aria-hidden="true"></i><span><?= $ckH(sprintf($tt('Da %s', 'From %s'), $ckMe['username'])) ?></span></li>
        </ul>
    </div>
<?php };

$ckEditor = '/' . $ckLang . '/edit-profile';
?>
<!DOCTYPE html>
<html lang="<?= $ckLang ?>"<?= cripsum_theme_html_attr() ?>>
<head>
    <?php include __DIR__ . '/head-import.php'; ?>
    <?php cripsum_theme_head(); ?>
    <title>Cripsum™ Premium</title>
    <link rel="stylesheet" href="<?= $ckH(cripsum_theme_asset('/assets/checkout/checkout.css')) ?>">
</head>
<body class="ck-body">
    <?php include __DIR__ . '/navbar.php'; ?>

<?php if ($ckDone): ?>
    <main class="ck ck-done<?= $ckActive ? ' is-active' : ' is-waiting' ?>" data-ck-done>
        <div class="ck-done__card">
            <span class="ck-burst" aria-hidden="true"><?php for ($i = 0; $i < 16; $i++): ?><i style="--i:<?= $i ?>"></i><?php endfor; ?></span>
            <?php $ckCard($ckShown, $ckGiftTo !== ''); ?>
        </div>
        <div class="ck-done__text" data-ck-when="waiting" role="status">
            <span class="ck-spin" aria-hidden="true"></span>
            <h1><?= $tt('Attivo Premium…', 'Activating Premium…') ?></h1>
            <p data-ck-wait><?= $tt('Aspetto la conferma del pagamento. Puoi restare qui.', 'Waiting for the payment confirmation. You can stay here.') ?></p>
            <a class="nx-btn nx-btn--soft" href="/<?= $ckLang ?>/supporto" hidden data-ck-help><?= $tt('Scrivi al supporto', 'Contact support') ?></a>
        </div>
        <div class="ck-done__text" data-ck-when="active">
            <?php if ($ckGiftTo !== ''): ?>
                <h1><?= sprintf($tt('Regalo consegnato a %s.', 'Gift delivered to %s.'), $ckH($ckShown['name'])) ?></h1>
                <p><?= $tt('Ha già Premium e 25.000 Godos, e gli abbiamo scritto che glieli hai regalati tu.', 'They already have Premium and 25,000 Godos, and we told them it came from you.') ?></p>
                <div class="ck-done__go">
                    <a class="nx-btn nx-btn--primary" href="<?= $ckH(cripsum_bio_url(rawurlencode($ckShown['username']))) ?>"><?= $tt('Guarda la sua pagina', 'See their page') ?></a>
                    <a class="nx-btn nx-btn--soft" href="/<?= $ckLang ?>/checkout-premium"><?= $tt('Fai un altro regalo', 'Send another gift') ?></a>
                </div>
            <?php else: ?>
                <h1><?= $tt('Sei Premium.', 'You are Premium.') ?></h1>
                <p><?= $tt('I 25.000 Godos sono già tuoi e la ricevuta ti arriva via email.', 'The 25,000 Godos are already yours and the receipt is on its way by email.') ?></p>
                <div class="ck-done__go">
                    <a class="nx-btn nx-btn--primary" href="<?= $ckEditor ?>"><?= $tt('Personalizza la tua pagina', 'Customise your page') ?></a>
                    <a class="nx-btn nx-btn--soft" href="/<?= $ckLang ?>/lootbox"><?= $tt('Spendi i Godos', 'Spend your Godos') ?></a>
                </div>
            <?php endif; ?>
        </div>
    </main>
<?php else: ?>
    <main class="ck">
        <div class="ck-top">
            <header class="ck-head">
                <h1><img src="/img/premium.svg" alt="" width="52" height="52">Cripsum™ Premium</h1>
                <p class="ck-price"><strong><?= $ckH($ckPrice) ?></strong><span><?= $ckH($ckCopy['terms']) ?></span></p>
            </header>

            <div class="ck-show">
                <div class="ck-stage" data-ck-stage>
                    <?php $ckCard($ckMe, false); ?>
                </div>
                <dl class="ck-figures">
                    <?php foreach ($ckCopy['figures'] as [$number, $label]): ?>
                        <div><dt><?= $ckH($label) ?></dt><dd><?= $ckH($number) ?></dd></div>
                    <?php endforeach; ?>
                </dl>
                <ul class="ck-extras">
                    <?php foreach ($ckCopy['extras'] as [$icon, $text]): ?>
                        <li><i class="fa-solid <?= $ckH($icon) ?>" aria-hidden="true"></i><?= $ckH($text) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <form class="ck-order" id="premiumCheckoutForm" action="/api/create_checkout_session.php" method="POST" novalidate data-ck-form aria-label="<?= $tt('Il tuo ordine', 'Your order') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="lang" value="<?= $ckLang ?>">

                <p class="nx-note ck-note<?= $ckError !== '' ? ' nx-note--danger' : '' ?>" role="alert" data-ck-note<?= $ckNote === '' ? ' hidden' : '' ?>><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span><?= $ckH($ckNote) ?></span></p>

                <fieldset class="ck-step">
                    <legend><?= $tt('Per chi è', 'Who is it for') ?></legend>
                    <div class="ck-choices">
                        <label class="ck-choice<?= $ckOwned ? ' is-off' : '' ?>">
                            <input type="radio" name="purchase_type" value="self"<?= $ckGift ? '' : ' checked' ?><?= $ckOwned ? ' disabled' : '' ?>>
                            <img src="<?= $ckH(profile_avatar_url($ckRow, 96)) ?>" alt="" width="40" height="40">
                            <span><b><?= $tt('Per me', 'For me') ?></b><small><?= $ckOwned ? $tt('Ce l\'hai già', 'You already have it') : '@' . $ckH($ckMe['username']) ?></small></span>
                        </label>
                        <label class="ck-choice">
                            <input type="radio" name="purchase_type" value="gift"<?= $ckGift ? ' checked' : '' ?>>
                            <span class="ck-choice__icon"><i class="fa-solid fa-gift" aria-hidden="true"></i></span>
                            <span><b><?= $tt('Un regalo', 'A gift') ?></b><small data-ck-giftee><?= $tt('A chi vuoi tu', 'For anyone') ?></small></span>
                        </label>
                    </div>

                    <?php /* Senza JavaScript resta aperto: il nome si puo' scrivere lo stesso. */ ?>
                    <div class="ck-gift" data-ck-gift>
                        <div>
                            <?php if ($ckFriends): ?>
                                <div class="ck-friends" role="group" aria-label="<?= $tt('I tuoi amici senza Premium', 'Your friends without Premium') ?>">
                                    <?php foreach ($ckFriends as $friend): ?>
                                        <button type="button" data-ck-friend="<?= $ckH($friend['username']) ?>" aria-pressed="false"><img src="<?= $ckH($friend['avatar']) ?>" alt="" width="44" height="44" loading="lazy"><span><?= $ckH($friend['username']) ?></span></button>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <label class="ck-name">
                                <span class="ck-sr"><?= $tt('Nome utente di chi lo riceve', 'Username of the person receiving it') ?></span>
                                <i aria-hidden="true">@</i>
                                <input class="nx-input" type="text" name="gift_to" id="giftUsernameInput" placeholder="<?= $tt('nome utente', 'username') ?>" value="<?= $ckH($ckGiftTo) ?>" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="60" aria-describedby="ck-name-state" data-ck-input>
                                <span class="ck-name__mark" aria-hidden="true"></span>
                            </label>
                            <p class="ck-name__state" id="ck-name-state" role="status" data-ck-state></p>
                        </div>
                    </div>
                </fieldset>

                <fieldset class="ck-step">
                    <legend><?= $tt('Come paghi', 'How you pay') ?></legend>
                    <div class="ck-choices">
                        <label class="ck-choice">
                            <input type="radio" name="payment_method" value="stripe" checked>
                            <span class="ck-choice__icon"><i class="fa-solid fa-credit-card" aria-hidden="true"></i></span>
                            <span><b><?= $tt('Carta', 'Card') ?></b><small class="ck-brands" role="img" aria-label="Visa, Mastercard, American Express"><i class="fa-brands fa-cc-visa"></i><i class="fa-brands fa-cc-mastercard"></i><i class="fa-brands fa-cc-amex"></i></small></span>
                        </label>
                        <label class="ck-choice">
                            <input type="radio" name="payment_method" value="paypal">
                            <span class="ck-choice__icon"><i class="fa-brands fa-paypal" aria-hidden="true"></i></span>
                            <span><b>PayPal</b><small><?= $tt('Col tuo conto', 'Your account') ?></small></span>
                        </label>
                    </div>
                </fieldset>

                <div class="ck-step ck-pay">
                    <p class="ck-total"><span><?= $tt('Totale', 'Total') ?></span><strong><?= $ckH($ckPrice) ?></strong></p>

                    <label class="nx-check ck-waiver" data-ck-waiver>
                        <input type="checkbox" name="waiver" value="1" id="waiverCheck" aria-describedby="ck-waiver-state">
                        <span><?= $tt(
                            'Voglio ricevere subito Cripsum™ Premium e prendo atto che, iniziando subito la fornitura, perdo il diritto di recesso di 14 giorni (art. 59, lett. o, Codice del Consumo). Ho letto i <a href="tos" target="_blank" rel="noopener">Termini di servizio</a>.',
                            'I want to receive Cripsum™ Premium right away and I acknowledge that, because delivery starts immediately, I lose my 14-day right of withdrawal. I have read the <a href="tos" target="_blank" rel="noopener">Terms of Service</a>.'
                        ) ?></span>
                    </label>
                    <p class="ck-waiver__state" id="ck-waiver-state" role="status" data-ck-waiver-state></p>

                    <div class="ck-go">
                        <button type="submit" class="nx-btn nx-btn--primary" id="stripe-submit-btn" data-ck-pay><i class="fa-solid fa-lock" aria-hidden="true"></i><span><?= $ckH(sprintf($ckData['text']['pay'], $ckPrice)) ?></span></button>
                        <div class="ck-paypal" data-ck-paypal hidden>
                            <div id="paypal-button-container"></div>
                            <p class="ck-paypal__wait" aria-hidden="true"><span></span><span></span></p>
                            <p class="nx-note nx-note--danger" role="alert" data-ck-paypal-fail hidden><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span></span><button type="button" class="nx-btn nx-btn--soft nx-btn--sm"><?= $tt('Riprova', 'Try again') ?></button></p>
                        </div>
                    </div>

                    <p class="ck-small"><?= $tt(
                        'I dati della carta li chiede Stripe, sul suo sito: noi non li vediamo. Se sei minorenne, chiedi il permesso a un genitore prima di comprare. Dopo il pagamento ti arriva una email di conferma.',
                        'Card details are entered on Stripe\'s own site: we never see them. If you are under 18, ask a parent for permission before buying. You will get a confirmation email after paying.'
                    ) ?></p>
                </div>
            </form>
        </div>

        <div class="ck-below">
            <section>
                <h2><?= $tt('Gratis o Premium', 'Free or Premium') ?></h2>
                <table class="ck-table">
                    <thead><tr><td></td><th scope="col"><?= $tt('Gratis', 'Free') ?></th><th scope="col"><img src="/img/premium.svg" alt="" width="16" height="16">Premium</th></tr></thead>
                    <tbody>
                    <?php foreach (cripsum_premium_compare($ckLang) as [$label, $free, $prem]): ?>
                        <tr>
                            <th scope="row"><?= $ckH($label) ?></th>
                            <?php foreach ([$free, $prem] as $value): ?>
                                <td><?php if ($value === true): ?><i class="fa-solid fa-check" role="img" aria-label="<?= $tt('Sì', 'Yes') ?>"></i><?php elseif ($value === false): ?><i class="fa-solid fa-minus" role="img" aria-label="No"></i><?php else: ?><?= $ckH($value) ?><?php endif; ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

            <section class="ck-faq">
                <h2><?= $tt('Domande', 'Questions') ?></h2>
                <?php foreach ([
                    [$tt('È un abbonamento?', 'Is it a subscription?'), $tt('No. Paghi una volta e il Premium resta sul tuo account finché l\'account e il sito esistono.', 'No. You pay once and Premium stays on your account for as long as your account and the site exist.')],
                    [$tt('Quando si attiva?', 'When does it start?'), $tt('Subito dopo il pagamento, di solito in pochi secondi. I 25.000 Godos arrivano nello stesso momento.', 'Right after the payment, usually within seconds. The 25,000 Godos arrive at the same time.')],
                    [$tt('Come funziona il regalo?', 'How does a gift work?'), $tt('Chi lo riceve ha Premium e i 25.000 Godos sul suo account, con un\'email che dice da chi arriva. A te resta il badge di chi ha fatto un regalo.', 'They get Premium and the 25,000 Godos on their account, with an email saying who it came from. You keep the badge for people who gave a gift.')],
                    [$tt('Posso regalarlo a chi ce l\'ha già?', 'Can I gift it to someone who has it?'), $tt('No, e non rischi di pagare per niente: il nome si controlla prima del pagamento.', 'No, and you cannot pay for nothing by mistake: the name is checked before payment.')],
                ] as $i => [$question, $answer]): ?>
                    <details name="ck-faq"<?= $i === 0 ? ' open' : '' ?>><summary><?= $ckH($question) ?><i class="fa-solid fa-plus" aria-hidden="true"></i></summary><p><?= $ckH($answer) ?></p></details>
                <?php endforeach; ?>
            </section>
        </div>

        <div class="ck-bar" data-ck-bar hidden>
            <span><strong><?= $ckH($ckPrice) ?></strong><small><?= $tt('una volta sola', 'one-time') ?></small></span>
            <a class="nx-btn nx-btn--primary" href="#premiumCheckoutForm"><?= $tt('Vai al pagamento', 'Go to payment') ?></a>
        </div>
    </main>
<?php endif; ?>

    <?php include __DIR__ . '/footer.php'; ?>
    <script type="application/json" id="ck-data"><?= json_encode($ckData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <script src="<?= $ckH(cripsum_asset('/assets/checkout/checkout.js')) ?>" defer></script>
</body>
</html>
