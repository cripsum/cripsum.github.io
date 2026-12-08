<?php
/**
 * Modali del pagamento e della conversione: stessi id di sempre, li usa assets/shop/shards-shop.js.
 * Variabili da includes/shop/shards_data.php.
 */
?>
    <!-- Pagamento: stessi id di sempre, li usa shards-shop.js -->
    <div class="shop-action-modal" id="paymentModal" aria-hidden="true">
        <a class="shop-action-modal__backdrop" href="#" data-shop-close aria-label="<?php echo shop_h($G['close']); ?>"></a>
        <section class="shop-action-modal__panel" role="dialog" aria-modal="true" aria-labelledby="paymentModalLabel" tabindex="-1">
            <header class="shop-action-modal__header">
                <div><span class="shop-action-modal__kicker"><?php echo shop_h($G['secure']); ?></span><h2 id="paymentModalLabel"><?php echo shop_h($G['choose_pay']); ?></h2></div>
                <a class="shop-action-modal__close" href="#" data-shop-close aria-label="<?php echo shop_h($G['close']); ?>"><i class="fa-solid fa-xmark"></i></a>
            </header>
            <div class="shop-action-modal__body">
                <p class="shop-action-modal__summary"><?php echo $G['buying']; ?></p>
                <label class="shop-waiver" id="waiverBox">
                    <input type="checkbox" id="waiverCheck">
                    <span><?php echo $G['waiver']; ?></span>
                </label>
                <p class="shop-waiver-note"><?php echo shop_h($G['waiver_note']); ?></p>
                <div class="payment-options-grid">
                    <a class="payment-stripe-btn" id="stripe-checkout-btn" href="/api/create_shard_checkout_session.php"><i class="fa-solid fa-credit-card"></i><span><?php echo shop_h($G['card']); ?></span></a>
                    <div class="shop-payment-separator"><span><?php echo shop_h($G['or']); ?></span></div>
                    <div id="paypal-button-container" class="payment-paypal-container"><p class="shop-payment-status"><?php echo shop_h($G['paypal_loading']); ?></p></div>
                </div>
            </div>
        </section>
    </div>

    <!-- Conversione bidirezionale Godos <-> Shards -->
    <div class="shop-action-modal" id="godosConversionModal" aria-hidden="true">
        <a class="shop-action-modal__backdrop" href="#" data-shop-close aria-label="<?php echo shop_h($G['close']); ?>"></a>
        <section class="shop-action-modal__panel" role="dialog" aria-modal="true" aria-labelledby="godosConversionTitle" tabindex="-1">
            <header class="shop-action-modal__header">
                <div>
                    <span class="shop-action-modal__kicker" id="godosConversionKicker"><?php echo shop_h(sprintf($G['convert_kicker'], $num($rate))); ?></span>
                    <h2 id="godosConversionTitle"><?php echo shop_h($G['convert_modal']); ?></h2>
                </div>
                <a class="shop-action-modal__close" href="#" data-shop-close aria-label="<?php echo shop_h($G['close']); ?>"><i class="fa-solid fa-xmark"></i></a>
            </header>
            <form class="shop-conversion-form" id="godos-conversion-form" action="/api/convert_godos_to_shards.php" method="post">
                <input type="hidden" name="return_to" value="/<?php echo $en ? 'en' : 'it'; ?>/shop.php">
                <?php echo csrf_field(); ?>
                <div class="shop-conversion-switch" role="tablist" aria-label="<?php echo shop_h($G['convert_modal']); ?>">
                    <button type="button" class="is-active" role="tab" aria-selected="true" data-conv-dir="godos_to_shards"><?php echo shop_h($G['dir_g2s']); ?></button>
                    <button type="button" role="tab" aria-selected="false" data-conv-dir="shards_to_godos"><?php echo shop_h($G['dir_s2g']); ?></button>
                </div>
                <div class="shop-conversion-amount">
                    <img id="slider-target-icon" src="/img/godoshards.png" alt="">
                    <strong id="slider-shards-val">10</strong>
                    <span id="slider-target-unit">Godo Shards</span>
                </div>
                <p class="shop-conversion-pulls" id="slider-pulls-val"></p>
                <div class="shop-conversion-slider">
                    <input type="range" class="form-range" id="godos-slider" name="shards" min="1" max="100" value="10" aria-label="<?php echo shop_h($G['quantity']); ?>">
                    <div><span>Min: 1</span><span id="slider-max-label">Max: 100</span></div>
                </div>
                <div class="shop-conversion-quick">
                    <button type="button" data-conv-step="-10">−10</button>
                    <button type="button" data-conv-step="-1">−1</button>
                    <input type="number" id="godos-qty" min="1" step="1" value="10" inputmode="numeric" aria-label="<?php echo shop_h($G['quantity']); ?>">
                    <button type="button" data-conv-step="1">+1</button>
                    <button type="button" data-conv-step="10">+10</button>
                    <button type="button" data-conv-max><?php echo shop_h($G['max']); ?></button>
                </div>
                <div class="shop-conversion-total">
                    <span id="slider-total-label"><?php echo shop_h($G['total_cost']); ?></span>
                    <strong><span id="slider-godos-cost"><?php echo $num(10 * $rate); ?></span> <span id="slider-cost-unit">Godos</span></strong>
                </div>
                <p class="shop-form-error" data-shop-form-error hidden></p>
                <div class="shop-action-modal__actions">
                    <a class="shop-action-secondary" href="#" data-shop-close><?php echo shop_h($G['cancel']); ?></a>
                    <button type="submit" class="shop-action-primary" id="btn-confirm-godos-buy"><?php echo shop_h($G['confirm_conversion']); ?></button>
                </div>
            </form>
        </section>
    </div>
