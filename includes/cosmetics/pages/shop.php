<?php
/**
 * Shop Godos — la pagina /it/shop e /en/shop (piano § 7): Vetrina, Catalogo,
 * Set e Godo Shards. (6 dicembre: il Guardaroba non sta piu' qui: i look si cambiano nell'editor del profilo, Cosmetici.)
 *
 * Si include da includes/shop/pages/gacha.php (con $shopLang, $mysqli aperta
 * e login gia' controllato) e restituisce true quando ha scritto la pagina.
 * Restituisce false PRIMA di scrivere qualunque cosa se lo shop non e' pronto
 * o non e' per questa persona (chiuso e non staff): allora gacha.php va
 * avanti con la pagina di sempre.
 *
 * La scheda Godo Shards e' quella di sempre: stessi pezzi
 * (includes/shop/pages/parts/), stessi id, stesso assets/shop/shards-shop.js.
 * Il resto lo disegna assets/cosmetics/shopgodos.js dallo stato che la
 * pagina mette nell'HTML (lo stesso di api/cosmetics/state.php).
 */

require_once __DIR__ . '/../state.php';
require_once __DIR__ . '/../render.php';
require_once __DIR__ . '/../../theme.php';

$cosmUid = (int)($_SESSION['user_id'] ?? 0);
if ($cosmUid <= 0 || !cosm_ready($mysqli)) {
    return false;
}
$cosmNameCol = auth_column_exists($mysqli, 'utenti', 'display_name') ? 'display_name' : 'NULL';
$cosmAliasCol = auth_column_exists($mysqli, 'utenti', 'custom_alias') ? 'custom_alias' : 'NULL';
$cosmMe = cosm_row($mysqli, "SELECT id, username, ruolo, $cosmNameCol AS display_name, $cosmAliasCol AS custom_alias FROM utenti WHERE id = ? LIMIT 1", 'i', [$cosmUid]);
if (!$cosmMe || !cosm_can_use($mysqli, (string)$cosmMe['ruolo'])) {
    return false;
}

require __DIR__ . '/../../shop/shards_data.php';

$cosmLang = $en ? 'en' : 'it';
$cosmState = cosm_state_payload($mysqli, [
    'id' => $cosmUid,
    'soldi' => $soldi,
    'shards' => $godoshards,
    'staff' => cosm_is_staff((string)$cosmMe['ruolo']),
], $cosmLang);
$cosmUsername = (string)$cosmMe['username'];
$cosmState['me'] = [
    'id' => $cosmUid,
    'username' => $cosmUsername,
    'name' => trim((string)($cosmMe['display_name'] ?? '')) !== '' ? trim((string)$cosmMe['display_name']) : $cosmUsername,
    'avatar' => '/includes/get_pfp.php?id=' . $cosmUid . '&size=256',
    'avatar_s' => '/includes/get_pfp.php?id=' . $cosmUid . '&size=96',
    // «Vedilo sul mio profilo vero» (fase B4): il proprio profilo con ?cosm_try=…, con la barra in fondo
    // come i 301 di cripsum.com (includes/bio.php).
    'profile' => function_exists('cripsum_profile_redirect_url')
        ? cripsum_profile_redirect_url(['username' => $cosmUsername, 'custom_alias' => (string)($cosmMe['custom_alias'] ?? '')])
        : '/u/' . rawurlencode(strtolower($cosmUsername)),
];

// Si apre sulla scheda Godo Shards quando si torna da un pagamento o da una conversione.
$cosmStartTab = ($paymentStatus !== '' || $conversionStatus !== '' || $invalidPackage || $waiverMissing) ? 'shards' : '';

$T = $en ? [
    'title' => 'Godos Shop',
    'sub' => 'Cosmetics, Sets and Godo Shards',
    'staff_note' => 'Only staff can see this: the Godos Shop is still closed. Everyone else gets the old shop.',
    'shards' => 'Shards',
    'history' => 'Movements',
    'sound' => 'Unlock sound',
    'sound_hint' => 'The sound when you unlock a piece',
    'sound_short' => 'Sound',
    'music' => 'Music',
    'music_hint' => 'The Godos Shop music: only you hear it, click to turn on or off',
    'tabs' => 'Shop sections',
    'tab' => ['vetrina' => ['Showcase', 'Showcase'], 'catalogo' => ['Catalogue', 'Catalogue'], 'set' => ['Sets', 'Sets'], 'shards' => ['Godo Shards', 'Shards']],
    'clock' => 'New showcase in',
    'loading' => 'Loading the shop…',
    'shards_title' => 'Godo Shards',
    'shards_sub' => 'Buy packs or convert between Godos and Godo Shards at the same rate.',
    'convert_title' => 'Currency exchange',
    'nojs' => 'The Godos Shop needs JavaScript.',
] : [
    'title' => 'Shop Godos',
    'sub' => 'Cosmetici, Set e Godo Shards',
    'staff_note' => 'Lo vede solo lo staff: lo Shop Godos è ancora chiuso. Gli altri vedono il negozio di sempre.',
    'shards' => 'Shards',
    'history' => 'Movimenti',
    'sound' => 'Suono sblocco',
    'sound_hint' => 'Il suono quando sblocchi un pezzo',
    'sound_short' => 'Suono',
    'music' => 'Musica',
    'music_hint' => 'La musica dello Shop Godos: la senti solo tu, clicca per accenderla o spegnerla',
    'tabs' => 'Sezioni dello shop',
    'tab' => ['vetrina' => ['Vetrina', 'Vetrina'], 'catalogo' => ['Catalogo', 'Catalogo'], 'set' => ['Set', 'Set'], 'shards' => ['Godo Shards', 'Shards']],
    'clock' => 'Nuova vetrina tra',
    'loading' => 'Carico lo shop…',
    'shards_title' => 'Godo Shards',
    'shards_sub' => 'Compra pacchetti oppure converti tra Godos e Godo Shards allo stesso tasso.',
    'convert_title' => 'Conversione valute',
    'nojs' => 'Lo Shop Godos ha bisogno di JavaScript.',
];
$cosmTabIcons = ['vetrina' => 'fa-store', 'catalogo' => 'fa-table-cells-large', 'set' => 'fa-layer-group', 'shards' => 'fa-gem'];
$cosmJson = json_encode($cosmState, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
?>
<!DOCTYPE html>
<html lang="<?php echo $cosmLang; ?>"<?php echo cripsum_theme_html_attr(); ?>>

<head>
    <?php include __DIR__ . '/../../head-import.php'; ?>
    <meta charset="UTF-8">
    <title><?php echo cosm_h($T['title']); ?> - Cripsum™</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <link rel="stylesheet" href="<?php echo cosm_h(cripsum_asset('/css/shop.css')); ?>">
    <link rel="stylesheet" href="<?php echo cosm_h(cripsum_asset('/assets/wallet/wallet.css')); ?>">
    <?php cripsum_theme_head(); ?>
    <link rel="stylesheet" href="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/cosmetics.css')); ?>">
    <?php /* La «Prova» (anteprima del profilo, chat, classifica: .ct-*) sta in wardrobe.css: serve anche senza la scheda Guardaroba. */ ?>
    <link rel="stylesheet" href="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/wardrobe.css')); ?>">
    <link rel="stylesheet" href="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/cosmetics-profile.css')); ?>">
    <link rel="stylesheet" href="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/sleeves.css')); ?>">
    <link rel="stylesheet" href="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/shopgodos.css')); ?>">
    <script src="https://www.paypal.com/sdk/js?client-id=<?php echo urlencode(PAYPAL_CLIENT_ID); ?>&currency=EUR&locale=<?php echo $en ? 'en_US' : 'it_IT'; ?>"></script>
</head>

<body class="shop-shards-body sg-body" data-shards-shop
    data-lang="<?php echo $cosmLang; ?>"
    data-user-godos="<?php echo $soldi; ?>"
    data-user-shards="<?php echo $godoshards; ?>"
    data-godos-per-shard="<?php echo $rate; ?>"
    data-pending-session="<?php echo shop_h($pendingSession); ?>"
    data-sg-start="<?php echo cosm_h($cosmStartTab); ?>">
    <?php include __DIR__ . '/../../navbar.php'; ?>

<?php require __DIR__ . '/../../shop/pages/parts/shards_toasts.php'; ?>

    <div class="sg" id="sg">
        <?php if (!$cosmState['open']): ?>
            <p class="sg-staffnote"><i class="fa-solid fa-lock" aria-hidden="true"></i> <?php echo cosm_h($T['staff_note']); ?></p>
        <?php endif; ?>

        <header class="sg-head">
            <div class="sg-head-title">
                <h1><?php echo cosm_h($T['title']); ?></h1>
                <p><?php echo cosm_h($T['sub']); ?></p>
            </div>
            <div class="sg-wallet">
                <div class="sg-godos"><img src="/img/godos.png" alt="Godos" width="30" height="30"><strong data-shop-balance="godos"><?php echo $num($soldi); ?></strong></div>
                <div class="sg-wallet-sub">
                    <span><img src="/img/godoshards.png" alt="" width="14" height="14"> <b data-shop-balance="shards"><?php echo $num($godoshards); ?></b> <?php echo cosm_h($T['shards']); ?></span>
                    <a href="impostazioni#wallet" data-wallet-open aria-haspopup="dialog" aria-controls="walletHistoryModal" title="<?php echo cosm_h($T['history']); ?>"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> <span class="sg-hist"><?php echo cosm_h($T['history']); ?></span></a>
                </div>
            </div>
            <div class="sg-audio">
                <button type="button" class="sg-pill sg-sound" id="sgSound" aria-pressed="true" title="<?php echo cosm_h($T['sound_hint']); ?>"><i class="fa-solid fa-volume-low" aria-hidden="true"></i><span class="sg-pill-l" data-short="<?php echo cosm_h($T['sound_short']); ?>"><?php echo cosm_h($T['sound']); ?></span></button>
                <button type="button" class="sg-pill sg-music" id="sgMusic" aria-pressed="false" title="<?php echo cosm_h($T['music_hint']); ?>" hidden><i class="fa-solid fa-music" aria-hidden="true"></i><span class="sg-pill-l"><?php echo cosm_h($T['music']); ?></span></button>
            </div>
        </header>

        <div class="sg-tabbar">
            <nav class="sg-tabs" role="tablist" aria-label="<?php echo cosm_h($T['tabs']); ?>">
                <?php foreach ($T['tab'] as $id => [$long, $short]): ?>
                    <button type="button" class="sg-tab" role="tab" id="sgTab-<?php echo $id; ?>" data-sg-tab="<?php echo $id; ?>" aria-controls="sg-<?php echo $id; ?>" aria-selected="false" tabindex="-1">
                        <i class="fa-solid <?php echo $cosmTabIcons[$id]; ?>" aria-hidden="true"></i><span class="sg-tab-long"><?php echo cosm_h($long); ?></span><span class="sg-tab-short" aria-hidden="true"><?php echo cosm_h($short); ?></span>
                    </button>
                <?php endforeach; ?>
            </nav>
            <a class="sg-editlook" href="/<?php echo $cosmLang; ?>/edit-profile#cosmetics"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i><?php echo cosm_h($cosmLang === 'en' ? 'Change your look' : 'Cambia il tuo look'); ?></a>
            <p class="sg-clock" id="sgClockWrap"><i class="fa-regular fa-clock" aria-hidden="true"></i> <?php echo cosm_h($T['clock']); ?> <b id="sgClock">—</b></p>
        </div>

        <section class="sg-panel" id="sg-vetrina" role="tabpanel" aria-labelledby="sgTab-vetrina" tabindex="-1"><p class="sg-loading"><?php echo cosm_h($T['loading']); ?></p><noscript><p class="sg-loading"><?php echo cosm_h($T['nojs']); ?></p></noscript></section>
        <section class="sg-panel" id="sg-catalogo" role="tabpanel" aria-labelledby="sgTab-catalogo" tabindex="-1" hidden></section>
        <section class="sg-panel" id="sg-set" role="tabpanel" aria-labelledby="sgTab-set" tabindex="-1" hidden></section>
        <section class="sg-panel sg-shards" id="sg-shards" role="tabpanel" aria-labelledby="sgTab-shards" tabindex="-1" hidden>
            <div class="sg-shards-head">
                <h2><?php echo cosm_h($T['shards_title']); ?></h2>
                <p><?php echo cosm_h($T['shards_sub']); ?></p>
            </div>
<?php require __DIR__ . '/../../shop/pages/parts/shards_grid.php'; ?>
            <h3 class="sg-shards-sub"><?php echo cosm_h($T['convert_title']); ?></h3>
            <div class="shop-grid sg-convert">
<?php require __DIR__ . '/../../shop/pages/parts/shards_convert.php'; ?>
            </div>
        </section>
    </div>

    <div class="sg-dialog" id="sgDialog" hidden>
        <div class="sg-dialog-backdrop" data-sg-close></div>
        <section class="sg-dialog-panel" role="dialog" aria-modal="true" aria-labelledby="sgDialogTitle" tabindex="-1"></section>
    </div>
    <div class="sg-toast" id="sgToast" role="status" aria-live="polite" hidden></div>

<?php require __DIR__ . '/../../shop/pages/parts/shards_modals.php'; ?>

<?php require __DIR__ . '/../../shop/pages/parts/wallet_modal.php'; ?>

    <script type="application/json" id="sgState"><?php echo $cosmJson; ?></script>

    <?php include __DIR__ . '/../../' . ($en ? 'footer-en.php' : 'footer.php'); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <script src="<?php echo shop_h(cripsum_asset('/assets/shop/shards-shop.js')); ?>" defer></script>
    <script src="<?php echo shop_h(cripsum_asset('/assets/wallet/wallet.js')); ?>" defer></script>
    <script src="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/cosmetics.js')); ?>" defer></script>
    <script src="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/fx.js')); ?>" defer></script>
    <script src="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/entrance.js')); ?>" defer></script>
    <script src="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/reveal.js')); ?>" defer></script>
    <script src="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/tryon.js')); ?>" defer></script>
    <script src="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/shopgodos.js')); ?>" defer></script>
</body>

</html>
<?php
return true;
