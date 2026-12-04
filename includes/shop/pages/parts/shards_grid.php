<?php
/**
 * I pacchetti di Shards in vendita (stessi data-attributi che usa assets/shop/shards-shop.js).
 * Variabili da includes/shop/shards_data.php.
 */
?>
            <?php if ($anyBonus && $packages): ?>
                <p class="shop-bonus-strip"><span class="shop-badge badge-x2"><?php echo shop_h($G['bonus_badge']); ?></span> <?php echo shop_h($G['bonus_strip']); ?></p>
            <?php endif; ?>

            <main class="shop-grid">
                <?php if (!$packages): ?>
                    <p class="shop-grid-empty"><?php echo shop_h($G['no_packages']); ?></p>
                <?php endif; ?>

                <?php foreach ($packages as $pid => $pkg):
                    $price = $pkg['price'];
                    $shards = $pkg['shards'];
                    $isBonusAvailable = !in_array($pid, $usedBonuses, true);

                    // Valore rispetto al pacchetto base, 10 Shards a 0,99 €.
                    $savingsPercent = (int)round(($shards / $price / $baseRate - 1) * 100);

                    // Il numero grande e' quello che si riceve davvero, bonus compreso.
                    $displayShards = $isBonusAvailable ? $shards * 2 : $shards;
                    $perShard = $price / $displayShards;

                    $specialClass = $pkg['highlight'] === 'pity' ? 'is-pity' : ($pkg['highlight'] === 'best' ? 'is-best' : '');
                ?>
                    <div class="shop-card <?php echo $specialClass; ?>">
                        <div class="card-badges">
                            <?php if ($isBonusAvailable): ?>
                                <span class="shop-badge badge-x2" title="<?php echo shop_h($G['bonus_title']); ?>"><?php echo shop_h($G['bonus_badge']); ?></span>
                            <?php endif; ?>

                            <?php if ($pkg['highlight'] === 'pity'): ?>
                                <span class="shop-badge badge-pity"><?php echo shop_h($G['pity']); ?></span>
                            <?php elseif ($pkg['highlight'] === 'best'): ?>
                                <span class="shop-badge badge-best"><?php echo shop_h($G['best']); ?></span>
                            <?php endif; ?>

                            <?php if ($savingsPercent > 0): ?>
                                <span class="shop-badge badge-value"><?php echo shop_h(sprintf($G['value'], $savingsPercent)); ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="card-shards-icon"><img src="/img/godoshards.png" alt="" width="60" height="60" class="card-shards-img"></div>

                        <div class="card-amount-wrap">
                            <?php if ($isBonusAvailable): ?>
                                <span class="card-amount-original"><?php echo $shards; ?></span>
                            <?php endif; ?>
                            <span class="card-amount"><?php echo $displayShards; ?></span>
                            <?php if ($isBonusAvailable): ?>
                                <small class="card-amount-bonus-note"><?php echo shop_h(sprintf($G['bonus_note'], $shards)); ?></small>
                            <?php endif; ?>
                        </div>

                        <div class="card-equivalence"><?php echo shop_h($formatPulls($displayShards)); ?></div>

                        <div class="card-price">
                            <?php echo shop_h($money($price)); ?>
                            <small class="card-per-shard"><?php echo shop_h(sprintf($G['per_shard'], $en ? '€' . number_format($perShard, 3, '.', ',') : '€' . number_format($perShard, 3, ',', '.'))); ?></small>
                        </div>

                        <a class="card-btn js-buy-shards" data-shop-buy
                            href="/api/create_shard_checkout_session.php?package_id=<?php echo rawurlencode($pid); ?>"
                            data-package-id="<?php echo shop_h($pid); ?>"
                            data-package-name="<?php echo shop_h($pkg['name']); ?>"
                            data-package-price="<?php echo shop_h((string)$price); ?>">
                            <?php echo shop_h($G['buy']); ?>
                        </a>
                    </div>
                <?php endforeach; ?>
            </main>
