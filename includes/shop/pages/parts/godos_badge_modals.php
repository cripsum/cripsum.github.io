<?php
/**
 * Conferma e riuscita dell'acquisto di un badge del vecchio negozio Godos (pages/gacha.php).
 * Con lo Shop Godos aperto i badge si comprano li'.
 */
?>
    <!-- Conferma acquisto con Godos -->
    <div class="shop-action-modal" id="godosPurchaseConfirmModal" aria-hidden="true">
        <a class="shop-action-modal__backdrop" href="#" data-shop-close aria-label="<?php echo shop_h($G['close']); ?>"></a>
        <section class="shop-action-modal__panel" role="dialog" aria-modal="true" aria-labelledby="confirmModalTitle" tabindex="-1">
            <header class="shop-action-modal__header">
                <div><span class="shop-action-modal__kicker"><?php echo shop_h($G['confirm_kicker']); ?></span><h2 id="confirmModalTitle"><?php echo shop_h($G['confirm_title']); ?></h2></div>
                <a class="shop-action-modal__close" href="#" data-shop-close aria-label="<?php echo shop_h($G['close']); ?>"><i class="fa-solid fa-xmark"></i></a>
            </header>
            <div class="shop-action-modal__body shop-reveal-body">
                <p class="shop-reveal-text"><?php echo shop_h($G['confirm_text']); ?></p>
                <div class="reveal-card-wrap reveal-card-wrap--plain">
                    <div class="reveal-badge-box reveal-badge-box--plain" id="confirm-reveal-badge-box"></div>
                    <div class="reveal-badge-name" id="confirm-reveal-badge-name"></div>
                    <div class="reveal-badge-desc" id="confirm-reveal-badge-desc"></div>
                    <div class="reveal-badge-price"><?php echo shop_h($G['price']); ?> <span id="confirm-reveal-badge-price"></span> Godos</div>
                </div>
                <div class="shop-action-modal__actions">
                    <a class="shop-action-secondary" href="#" data-shop-close><?php echo shop_h($G['cancel']); ?></a>
                    <button type="button" class="shop-action-primary" id="btn-confirm-godos-purchase"><?php echo shop_h($G['confirm_buy']); ?></button>
                </div>
            </div>
        </section>
    </div>

    <!-- Acquisto con Godos riuscito -->
    <div class="shop-action-modal" id="purchaseSuccessModal" aria-hidden="true">
        <a class="shop-action-modal__backdrop" href="#" data-shop-close aria-label="<?php echo shop_h($G['close']); ?>"></a>
        <section class="shop-action-modal__panel" role="dialog" aria-modal="true" aria-labelledby="successModalTitle" tabindex="-1">
            <header class="shop-action-modal__header">
                <div><span class="shop-action-modal__kicker" id="success-modal-title"><?php echo shop_h($G['unlocked']); ?></span><h2 id="successModalTitle"><?php echo shop_h($G['completed']); ?></h2></div>
                <a class="shop-action-modal__close" href="#" data-shop-close aria-label="<?php echo shop_h($G['close']); ?>"><i class="fa-solid fa-xmark"></i></a>
            </header>
            <div class="shop-action-modal__body shop-reveal-body">
                <div class="success-glow-ring"><i class="fa-solid fa-circle-check"></i></div>
                <p class="shop-reveal-text" id="success-modal-subtitle"><?php echo shop_h($G['bought_badge']); ?></p>
                <div class="reveal-card-wrap">
                    <div class="reveal-light-rays"></div>
                    <div class="reveal-badge-box" id="success-reveal-badge-box"></div>
                    <div class="reveal-badge-name" id="success-reveal-badge-name"></div>
                    <div class="reveal-badge-desc" id="success-reveal-badge-desc"></div>
                </div>
                <div class="shop-action-modal__actions shop-action-modal__actions--center">
                    <button type="button" class="card-btn card-btn--gold" data-shop-close><?php echo shop_h($G['awesome']); ?></button>
                </div>
            </div>
        </section>
    </div>
