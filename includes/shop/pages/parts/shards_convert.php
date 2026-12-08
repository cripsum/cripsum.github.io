<?php
/**
 * Le due tessere di conversione bidirezionale (aprono #godosConversionModal):
 *  1. Godos -> Godo Shards
 *  2. Godo Shards -> Godos (stesso tasso inverso)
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

                    <a class="card-btn card-btn--convert" id="open-godos-converter" data-shop-convert="godos_to_shards" href="#converti">
                        <?php echo shop_h($G['convert_btn']); ?>
                    </a>
                </div>

                <div class="shop-card is-pity is-reverse-convert">
                    <div class="card-badges">
                        <span class="shop-badge badge-value"><?php echo shop_h(sprintf($G['reverse_rate_badge'], $num($rate))); ?></span>
                    </div>

                    <div class="card-shards-icon"><img src="/img/godos.png" alt="" width="60" height="60" class="card-shards-img"></div>

                    <div class="card-amount-wrap">
                        <span class="card-amount">Godos</span>
                        <small class="card-amount-bonus-note card-note-muted"><?php echo shop_h($G['reverse_convert_title']); ?></small>
                    </div>

                    <div class="card-equivalence"><?php echo shop_h($G['reverse_convert_sub']); ?></div>

                    <div class="card-price card-price--godos"><?php echo shop_h(sprintf($G['reverse_convert_yield'], $num($rate))); ?></div>

                    <a class="card-btn card-btn--convert" id="open-shards-converter" data-shop-convert="shards_to_godos" href="#converti-shards">
                        <?php echo shop_h($G['reverse_convert_btn']); ?>
                    </a>
                </div>
