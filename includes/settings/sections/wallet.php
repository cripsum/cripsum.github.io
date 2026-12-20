<?php
/**
 * Scheda Portafoglio: saldi e movimenti di Godos, Shards e Frammenti. Incluso
 * da sections.php. I saldi si scrivono subito; l'elenco lo chiede
 * assets/wallet/wallet.js ad api/wallet/history.php, a pagine di 25.
 */
if (!isset($currentUser, $userId)) {
    exit;
}

require_once __DIR__ . '/../../wallet_history.php';

$wlSummary = wallet_summary($mysqli, $userId);
$wlCoins = array_filter([
    'godos' => ['Godos', '/img/godos.png'],
    'shards' => ['Godo Shards', '/img/godoshards.png'],
    'frammenti' => [settings_t('wl_frag'), '/img/frammento.svg'],
], static fn(string $key): bool => ($wlSummary['balances'][$key] ?? null) !== null, ARRAY_FILTER_USE_KEY);
$wlNumber = static fn(int $value): string => wallet_format_number($value, settings_lang());

$wlSince = '';
if (!empty($wlSummary['since'])) {
    $time = strtotime((string)$wlSummary['since']);
    $months = ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];
    $wlSince = settings_lang() === 'en' ? date('F j, Y', $time) : (int)date('j', $time) . ' ' . $months[(int)date('n', $time) - 1] . ' ' . date('Y', $time);
}
?>
<div class="st-coins">
    <?php foreach ($wlCoins as $key => [$name, $icon]):
        $flow = $wlSummary['last30'][$key] ?? ['in' => 0, 'out' => 0];
        $moves = array_filter([$flow['in'] > 0 ? '+' . $wlNumber((int)$flow['in']) : '', $flow['out'] > 0 ? '−' . $wlNumber((int)$flow['out']) : '']); ?>
        <div>
            <span><img src="<?= auth_h($icon) ?>" alt="" width="17" height="17"><?= auth_h($name) ?></span>
            <strong><?= auth_h($wlNumber((int)$wlSummary['balances'][$key])) ?></strong>
            <small><?= $moves ? auth_h(implode(', ', $moves)) . ' ' . settings_e('wl_30') : settings_e('wl_still') ?></small>
        </div>
    <?php endforeach; ?>
</div>

<?php if (!wallet_history_ready($mysqli)): ?>
    <p class="st-empty"><?= settings_e('wl_off') ?></p>
<?php else: ?>
    <div data-wallet data-wallet-mode="full" data-wallet-lang="<?= settings_lang() ?>">
        <div class="wallet-filters">
            <div class="wallet-seg" role="group" aria-label="<?= settings_e('wl_currency') ?>">
                <button type="button" class="is-active" data-wallet-currency="" aria-pressed="true"><?= settings_e('wl_all') ?></button>
                <?php foreach ($wlCoins as $key => [$name, $icon]): ?>
                    <button type="button" data-wallet-currency="<?= auth_h($key) ?>" aria-pressed="false"><img src="<?= auth_h($icon) ?>" alt="" width="14" height="14"><?= auth_h($name) ?></button>
                <?php endforeach; ?>
            </div>
            <div class="wallet-seg" role="group" aria-label="<?= settings_e('wl_direction') ?>">
                <button type="button" class="is-active" data-wallet-direction="" aria-pressed="true"><?= settings_e('wl_both') ?></button>
                <button type="button" data-wallet-direction="in" aria-pressed="false"><?= settings_e('wl_in') ?></button>
                <button type="button" data-wallet-direction="out" aria-pressed="false"><?= settings_e('wl_out') ?></button>
            </div>
        </div>

        <div class="wallet-list" data-wallet-list aria-live="polite" aria-busy="true">
            <div class="st-card st-skeleton" aria-hidden="true"><i></i><i></i><i></i></div>
            <span class="visually-hidden"><?= settings_e('loading') ?></span>
        </div>

        <button type="button" class="nx-btn nx-btn--outline st-center" data-wallet-more hidden><?= settings_e('wl_more') ?></button>
    </div>
<?php endif; ?>

<p class="st-foot"><?= $wlSince !== '' ? settings_e('wl_since', $wlSince) : settings_e('wl_since_none') ?> <?= settings_e('wl_doubt') ?></p>
