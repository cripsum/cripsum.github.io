<?php
/**
 * La tessera «Converti Godos in Shards» (apre #godosConversionModal).
 * Variabili da includes/shop/shards_data.php.
 */
?>
                <div class="shop-card is-pity">
                    <div class="card-badges">
                        <span class="shop-badge badge-value"><?php echo shop_h(sprintf($G['rate_badge'], $num($rate))); ?></span>
                    </div>

                    <div class="card-shards-icon"><img src="/img/godoshards.png" alt="" width="60" height="60" class="card-shards-img"></div>

                    <div class="card-amount-wrap">
                        <span class="card-amount">Godo Shards</span>
                        <small class="card-amount-bonus-note card-note-muted"><?php echo shop_h($G['convert_title']); ?></small>
                    </div>

                    <div class="card-equivalence"><?php echo shop_h($G['gacha_pulls']); ?></div>

                    <div class="card-price card-price--godos"><?php echo shop_h(sprintf($G['convert_cost'], $num($rate))); ?></div>

                    <a class="card-btn card-btn--convert" id="open-godos-converter" data-shop-convert href="#converti">
                        <?php echo shop_h($G['convert_btn']); ?>
                    </a>
                </div>
