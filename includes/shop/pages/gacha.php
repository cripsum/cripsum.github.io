<?php
/**
 * Shop Gacha: /it/shop e /en/shop.
 *
 * Una pagina sola per le due lingue (prima erano due file quasi identici da
 * 770 righe). Si include da it/shop.php con $shopLang impostata, $mysqli
 * aperta, login gia' verificato e paypal_config.php caricato.
 *
 * I pagamenti non passano di qui: la pagina apre il checkout Stripe
 * (/api/create_shard_checkout_session.php) o i bottoni PayPal
 * (/api/create_paypal_shard_order.php e /api/capture_paypal_shard_order.php)
 * esattamente come prima, con gli stessi id e gli stessi parametri.
 */

require_once __DIR__ . '/../shop_common.php';
require_once __DIR__ . '/../gacha_catalog.php';
require_once __DIR__ . '/../../theme.php';
require_once __DIR__ . '/../../cosmetics/schema.php';
require_once __DIR__ . '/../../badge_art.php';

// Lo Shop Godos (includes/cosmetics/pages/shop.php) prende il posto di
// questa pagina: per tutti quando e' aperto, per lo staff anche prima.
// Se non e' pronto (tabelle, permessi) restituisce false e si resta qui.
if (cosm_shop_open_light($mysqli) || in_array((string)($_SESSION['ruolo'] ?? ''), ['admin', 'owner'], true)) {
    if ((require __DIR__ . '/../../cosmetics/pages/shop.php') === true) {
        return;
    }
}

require __DIR__ . '/../shards_data.php';

/* ── Oggetti Godos ───────────────────────────────────────────────────── */

// Ordine, archivio e date arrivano con la migrazione dello shop: prima di
// applicarla gli oggetti restano ordinati per prezzo, come sempre.
$godosHasPosition = auth_column_exists($mysqli, 'godos_shop_items', 'posizione');
$godosArchiveFilter = auth_column_exists($mysqli, 'godos_shop_items', 'archiviato_at') ? ' AND gsi.archiviato_at IS NULL' : '';
$godosOrder = $godosHasPosition ? 'gsi.posizione ASC, gsi.price_godos ASC' : 'gsi.price_godos ASC';

$godosItems = [];
$resItems = $mysqli->query("
    SELECT gsi.*, cb.color, cb.glow, cb.animation, cb.badge_type, cb.name AS badge_name, cb.name_en AS badge_name_en, cb.image_url AS badge_image, cb.icon AS badge_icon
    FROM godos_shop_items gsi
    LEFT JOIN custom_badges cb ON cb.id = CAST(gsi.item_value AS UNSIGNED) AND gsi.item_type = 'badge'
    WHERE gsi.active = 1{$godosArchiveFilter}
    ORDER BY {$godosOrder}
");
if ($resItems) {
    foreach ($resItems->fetch_all(MYSQLI_ASSOC) as $item) {
        if ($item['item_type'] === 'badge' && trim((string)$item['image_url']) === '') {
            $item['image_url'] = badge_art_image((int)$item['item_value'], $item['badge_image'], $item['badge_icon'], $item['badge_type']);
        }
        // Un oggetto a tempo scaduto sparisce da solo; uno non ancora
        // iniziato si vede, ma non si compra.
        $item['window'] = gacha_item_window($item);
        if ($item['window'] !== 'finito') {
            $godosItems[] = $item;
        }
    }
}

// Quanti ne sono gia' stati comprati: serve alla barra dei pezzi rimasti.
$soldCounts = [];
if (auth_table_exists($mysqli, 'user_godos_shop_purchases')) {
    $resSold = $mysqli->query('SELECT item_id, COUNT(*) AS n FROM user_godos_shop_purchases GROUP BY item_id');
    if ($resSold) {
        while ($row = $resSold->fetch_assoc()) {
            $soldCounts[(int)$row['item_id']] = (int)$row['n'];
        }
    }
}

$ownedBadges = [];
$stmtOwned = $mysqli->prepare('SELECT badge_id FROM user_custom_badges WHERE utente_id = ?');
if ($stmtOwned) {
    $stmtOwned->bind_param('i', $userId);
    $stmtOwned->execute();
    $resOwned = $stmtOwned->get_result();
    while ($row = $resOwned->fetch_assoc()) {
        $ownedBadges[] = (int)$row['badge_id'];
    }
    $stmtOwned->close();
}
?>
<!DOCTYPE html>
<html lang="<?php echo $en ? 'en' : 'it'; ?>"<?php echo cripsum_theme_html_attr(); ?>>

<head>
    <?php include __DIR__ . '/../../head-import.php'; ?>
    <meta charset="UTF-8">
    <title><?php echo shop_h($G['title']); ?> - Cripsum™</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <link rel="stylesheet" href="<?php echo shop_h(cripsum_asset('/css/shop.css')); ?>">
    <link rel="stylesheet" href="<?php echo shop_h(cripsum_asset('/assets/wallet/wallet.css')); ?>">
    <?php cripsum_theme_head(); ?>
    <script src="https://www.paypal.com/sdk/js?client-id=<?php echo urlencode(PAYPAL_CLIENT_ID); ?>&currency=EUR&locale=<?php echo $en ? 'en_US' : 'it_IT'; ?>"></script>
</head>

<body class="shop-shards-body" data-shards-shop
    data-lang="<?php echo $en ? 'en' : 'it'; ?>"
    data-user-godos="<?php echo $soldi; ?>"
    data-user-shards="<?php echo $godoshards; ?>"
    data-godos-per-shard="<?php echo $rate; ?>"
    data-pending-session="<?php echo shop_h($pendingSession); ?>">
    <?php include __DIR__ . '/../../navbar.php'; ?>

<?php require __DIR__ . '/parts/shards_toasts.php'; ?>

    <div class="shop-container">
        <header class="shop-header">
            <h1 class="shop-title"><img src="/img/godoshards.png" alt="" class="shop-title-logo"> <?php echo shop_h($G['title']); ?> <img src="/img/godoshards.png" alt="" class="shop-title-logo"></h1>

            <div class="shop-balance-bar">
                <div class="shop-balance-item" title="<?php echo shop_h($G['godos_hint']); ?>" data-bs-toggle="tooltip">
                    <span class="shop-balance-icon"><img src="/img/godos.png" alt="" class="currency-icon-img"></span>
                    <span class="shop-balance-label">Godos:</span>
                    <span class="shop-balance-val" data-shop-balance="godos"><?php echo $num($soldi); ?></span>
                </div>
                <div class="shop-balance-item" title="<?php echo shop_h($G['shards_hint']); ?>" data-bs-toggle="tooltip">
                    <span class="shop-balance-icon"><img src="/img/godoshards.png" alt="" class="currency-icon-img"></span>
                    <span class="shop-balance-label">Godo Shards:</span>
                    <span class="shop-balance-val" data-shop-balance="shards"><?php echo $num($godoshards); ?></span>
                </div>
                <a href="impostazioni#wallet" class="shop-balance-history" data-wallet-open aria-haspopup="dialog" aria-controls="walletHistoryModal">
                    <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>
                    <span><?php echo shop_h($G['history']); ?></span>
                </a>
            </div>
            <div>
                <a href="lootbox" class="back-to-lootbox-btn">
                    <i class="fa-solid fa-arrow-left"></i> <?php echo shop_h($G['back']); ?>
                </a>
            </div>
        </header>

        <div class="shop-tabs" role="tablist">
            <button type="button" class="shop-tab-btn active" data-tab="tab-premium" data-tab-hash="shards" role="tab" aria-selected="true" aria-controls="tab-premium">
                <img src="/img/godoshards.png" alt="" class="tab-icon-img"> <?php echo shop_h($G['tab_buy']); ?>
            </button>
            <button type="button" class="shop-tab-btn" data-tab="tab-godos" data-tab-hash="godos" role="tab" aria-selected="false" aria-controls="tab-godos">
                <img src="/img/godos.png" alt="" class="tab-icon-img"> <?php echo shop_h($G['tab_godos']); ?>
            </button>
        </div>

        <div id="tab-premium" class="shop-tab-content active" role="tabpanel">
<?php require __DIR__ . '/parts/shards_grid.php'; ?>
        </div>

        <div id="tab-godos" class="shop-tab-content" role="tabpanel">
            <main class="shop-grid">
<?php require __DIR__ . '/parts/shards_convert.php'; ?>

                <?php foreach ($godosItems as $item):
                    $itemId = (int)$item['id'];
                    $availability = $item['availability'] !== null ? (int)$item['availability'] : null;
                    $sold = $soldCounts[$itemId] ?? 0;
                    $owned = in_array((int)$item['item_value'], $ownedBadges, true);
                    $soon = $item['window'] === 'presto';
                    $soldOut = $availability !== null && $availability <= 0;
                    $price = (int)$item['price_godos'];
                    $short = !$owned && !$soon && !$soldOut && $price > $soldi;
                    $name = $en ? (string)$item['name_en'] : (string)$item['name_it'];
                    $desc = $en ? (string)$item['description_en'] : (string)$item['description_it'];
                    $color = shop_hex($item['color'] ?? null, '#7c3aed');
                    $rgb = shop_hex_rgb($color);
                    $endsAt = !$soon && !empty($item['disponibile_fino']) ? strtotime((string)$item['disponibile_fino']) : false;
                    $startsAt = $soon && !empty($item['disponibile_dal']) ? strtotime((string)$item['disponibile_dal']) : false;

                    if ($owned) {
                        $state = 'owned';
                        $label = $G['owned'];
                    } elseif ($soon) {
                        $state = 'soon';
                        $label = $startsAt ? sprintf($G['starts_on'], date($en ? 'M j, H:i' : 'd/m H:i', $startsAt)) : $G['coming'];
                    } elseif ($soldOut) {
                        $state = 'soldout';
                        $label = $G['sold_out'];
                    } elseif ($short) {
                        $state = 'short';
                        $label = sprintf($G['missing'], $num($price - $soldi));
                    } else {
                        $state = 'buy';
                        $label = $G['buy'];
                    }
                ?>
                    <div class="shop-card <?php echo $owned ? 'is-owned' : ''; ?> <?php echo $availability !== null ? 'is-limited' : ''; ?> <?php echo $soon ? 'is-soon' : ''; ?>">
                        <div class="card-badges">
                            <?php if ($soon): ?>
                                <span class="shop-badge badge-time"><i class="fa-solid fa-hourglass-half"></i>&nbsp;<?php echo shop_h($G['coming']); ?></span>
                            <?php elseif ($availability !== null): ?>
                                <span class="shop-badge badge-value" data-item-availability="<?php echo $itemId; ?>">
                                    <?php echo shop_h($soldOut ? $G['sold_out'] : sprintf($G['left'], $availability)); ?>
                                </span>
                            <?php else: ?>
                                <span class="shop-badge badge-value"><?php echo shop_h($G['unlimited']); ?></span>
                            <?php endif; ?>

                            <?php if ($endsAt): ?>
                                <span class="shop-badge badge-time" data-countdown="<?php echo shop_h(date('c', $endsAt)); ?>">
                                    <?php echo shop_h($G['ends_in']); ?>&nbsp;<span data-countdown-output>…</span>
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="shop-badge-preview <?php echo (int)($item['glow'] ?? 0) === 1 ? 'badge-glow' : ''; ?> badge-anim-<?php echo shop_h($item['animation'] ?: 'none'); ?>"
                            style="--badge-color: <?php echo shop_h($color); ?>; --badge-color-glow-alpha: rgba(<?php echo $rgb; ?>, 0.15); --badge-color-bg-alpha: rgba(<?php echo $rgb; ?>, 0.08); --badge-color-border-alpha: rgba(<?php echo $rgb; ?>, 0.25);">
                            <div class="profile-badge-art">
                                <img src="<?php echo shop_h(shop_asset_url($item['image_url'] ?? '')); ?>" alt="<?php echo shop_h($name); ?>">
                            </div>
                        </div>

                        <div class="card-amount-wrap">
                            <span class="card-amount card-amount--item"><?php echo shop_h($name); ?></span>
                            <small class="card-amount-bonus-note card-note-muted"><?php echo shop_h($desc); ?></small>
                        </div>

                        <?php if ($availability !== null && !$soon): ?>
                            <?php $total = max(1, $availability + $sold); ?>
                            <div class="shop-stock" role="img" aria-label="<?php echo shop_h(sprintf($G['left'], max(0, $availability))); ?>">
                                <span data-item-stock="<?php echo $itemId; ?>" data-stock-total="<?php echo $total; ?>" style="width: <?php echo round(max(0, $availability) / $total * 100, 1); ?>%"></span>
                            </div>
                        <?php endif; ?>

                        <div class="card-equivalence"><?php echo shop_h($G['exclusive']); ?></div>

                        <div class="card-price card-price--godos"><?php echo shop_h(sprintf($G['cost'], $num($price))); ?></div>

                        <button type="button" class="card-btn js-buy-item <?php echo $state !== 'buy' ? 'is-' . $state : ''; ?>"
                            data-shop-buy-item="<?php echo $itemId; ?>"
                            data-item-price="<?php echo $price; ?>"
                            data-item-type="<?php echo shop_h($item['item_type']); ?>"
                            data-item-name="<?php echo shop_h($name); ?>"
                            data-item-state="<?php echo $state; ?>"
                            <?php echo $state !== 'buy' ? 'disabled' : ''; ?>>
                            <?php echo shop_h($label); ?>
                        </button>
                    </div>
                <?php endforeach; ?>

                <?php if (!$godosItems): ?>
                    <p class="shop-grid-empty"><?php echo shop_h($G['no_items']); ?></p>
                <?php endif; ?>
            </main>
        </div>
    </div>

<?php require __DIR__ . '/parts/shards_modals.php'; ?>

<?php require __DIR__ . '/parts/godos_badge_modals.php'; ?>

<?php require __DIR__ . '/parts/wallet_modal.php'; ?>

    <?php include __DIR__ . '/../../' . ($en ? 'footer-en.php' : 'footer.php'); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <script src="<?php echo shop_h(cripsum_asset('/assets/shop/shards-shop.js')); ?>" defer></script>
    <script src="<?php echo shop_h(cripsum_asset('/assets/wallet/wallet.js')); ?>" defer></script>
</body>

</html>
