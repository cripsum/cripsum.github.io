<?php
/**
 * Avvisi del ritorno da un pagamento o da una conversione (Shop Godo Shards).
 * Variabili da includes/shop/shards_data.php.
 */
?>
    <?php if ($paymentStatus === 'success' && $pendingSession !== ''): ?>
        <div class="shop-toast is-pending" id="payment-toast" role="status" data-toast-persist>
            <span class="shop-toast-spinner" aria-hidden="true"></span>
            <span><?php echo shop_h($G['pay_pending']); ?></span>
        </div>
    <?php elseif ($paymentStatus === 'success'): ?>
        <div class="shop-toast" id="payment-toast" role="status">
            <i class="fa-solid fa-circle-check"></i>
            <span><?php echo shop_h($G['pay_success']); ?></span>
        </div>
    <?php elseif ($paymentStatus === 'cancel'): ?>
        <div class="shop-toast is-error" id="payment-toast" role="status">
            <i class="fa-solid fa-circle-xmark"></i>
            <span><?php echo shop_h($G['pay_cancel']); ?></span>
        </div>
    <?php elseif ($invalidPackage): ?>
        <div class="shop-toast is-error" id="payment-toast" role="status">
            <i class="fa-solid fa-circle-xmark"></i>
            <span><?php echo shop_h($G['pay_invalid']); ?></span>
        </div>
    <?php elseif ($waiverMissing): ?>
        <div class="shop-toast is-error" id="payment-toast" role="status">
            <i class="fa-solid fa-circle-xmark"></i>
            <span><?php echo shop_h($G['pay_waiver']); ?></span>
        </div>
    <?php endif; ?>

    <?php if ($conversionStatus === 'success'): ?>
        <div class="shop-toast" id="conversion-toast" role="status">
            <i class="fa-solid fa-circle-check"></i>
            <span><?php echo shop_h($G['conv_success'] . ($convertedShards > 0 ? ': +' . $num($convertedShards) . ' Godo Shards' : ($convertedGodos > 0 ? ': +' . $num($convertedGodos) . ' Godos' : '')) . '.'); ?></span>
        </div>
    <?php elseif ($conversionStatus === 'error'): ?>
        <div class="shop-toast is-error" id="conversion-toast" role="status">
            <i class="fa-solid fa-circle-xmark"></i>
            <span><?php echo shop_h($G['conv_error']); ?></span>
        </div>
    <?php endif; ?>
