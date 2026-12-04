<?php
/**
 * Ultimi movimenti del portafoglio (assets/wallet/wallet.js).
 * Variabili da includes/shop/shards_data.php.
 */
?>
    <!-- Ultimi movimenti del portafoglio (assets/wallet/wallet.js) -->
    <div class="shop-action-modal wallet-modal" id="walletHistoryModal" aria-hidden="true" data-wallet-modal>
        <a class="shop-action-modal__backdrop" href="#" data-wallet-close aria-label="<?php echo shop_h($G['close']); ?>"></a>
        <section class="shop-action-modal__panel" role="dialog" aria-modal="true" aria-labelledby="walletHistoryTitle" tabindex="-1">
            <header class="shop-action-modal__header">
                <div><span class="shop-action-modal__kicker"><?php echo shop_h($G['history_kicker']); ?></span><h2 id="walletHistoryTitle"><?php echo shop_h($G['history_title']); ?></h2></div>
                <a class="shop-action-modal__close" href="#" data-wallet-close aria-label="<?php echo shop_h($G['close']); ?>"><i class="fa-solid fa-xmark"></i></a>
            </header>
            <div class="shop-action-modal__body">
                <div class="wallet-history" data-wallet data-wallet-mode="compact" data-wallet-lang="<?php echo $en ? 'en' : 'it'; ?>">
                    <div class="wallet-list" data-wallet-list aria-live="polite" aria-busy="true">
                        <p class="wallet-empty"><?php echo shop_h($G['history_loading']); ?></p>
                    </div>
                </div>
                <a class="wallet-modal__all" href="impostazioni#wallet"><?php echo shop_h($G['history_all']); ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            </div>
        </section>
    </div>
