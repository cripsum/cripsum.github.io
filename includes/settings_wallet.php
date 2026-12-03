<?php

/**
 * Pannello impostazioni: Portafoglio (storico di Godos, Shards e Frammenti).
 *
 * Incluso da it/impostazioni.php e en/impostazioni.php, che preparano
 * $settingsLanguage e $userId. In pagina si scrivono subito i saldi e il
 * riepilogo degli ultimi 30 giorni; l'elenco dei movimenti lo carica
 * assets/wallet/wallet.js da api/wallet/history.php solo quando la scheda
 * si apre, cosi' le impostazioni non leggono il registro a ogni visita.
 */

require_once __DIR__ . '/wallet_history.php';

$wlLang = ($settingsLanguage ?? 'it') === 'en' ? 'en' : 'it';
$wlEn = $wlLang === 'en';
$wlUid = (int)($userId ?? ($_SESSION['user_id'] ?? 0));
$wlReady = isset($mysqli) && $mysqli instanceof mysqli && wallet_history_ready($mysqli);
$wlSummary = isset($mysqli) && $mysqli instanceof mysqli ? wallet_summary($mysqli, $wlUid) : null;

$wlCopy = $wlEn ? [
    'title' => 'Wallet',
    'desc' => 'Every Godo, Shard and Fragment that comes in or goes out of your account.',
    'last30' => 'Last 30 days',
    'none30' => 'No movements in the last 30 days',
    'filter_currency' => 'Currency',
    'filter_direction' => 'Direction',
    'all' => 'All',
    'in' => 'Income',
    'out' => 'Spending',
    'loading' => 'Loading your movements…',
    'more' => 'Load more',
    'unavailable' => 'The history is not available yet.',
    'since' => 'The history starts on %s: earlier movements were not recorded.',
    'since_none' => 'Movements are recorded from now on.',
    'doubt' => 'Something doesn\'t add up? Use the flag next to the movement to open a ticket with it already attached.',
] : [
    'title' => 'Portafoglio',
    'desc' => 'Ogni Godo, Shard e Frammento che entra o esce dal tuo account.',
    'last30' => 'Ultimi 30 giorni',
    'none30' => 'Nessun movimento negli ultimi 30 giorni',
    'filter_currency' => 'Valuta',
    'filter_direction' => 'Tipo',
    'all' => 'Tutte',
    'in' => 'Entrate',
    'out' => 'Uscite',
    'loading' => 'Carico i tuoi movimenti…',
    'more' => 'Carica altri',
    'unavailable' => 'Lo storico non è ancora disponibile.',
    'since' => 'Lo storico parte dal %s: i movimenti precedenti non sono registrati.',
    'since_none' => 'I movimenti si registrano da adesso in poi.',
    'doubt' => 'Qualcosa non torna? Con la bandierina accanto al movimento apri un ticket che lo cita già.',
];

$wlCurrencies = [
    'godos' => ['label' => 'Godos', 'icon' => '/img/godos.png'],
    'shards' => ['label' => 'Godo Shards', 'icon' => '/img/godoshards.png'],
    'frammenti' => ['label' => $wlEn ? 'Fragments' : 'Frammenti', 'icon' => '/img/frammento.svg'],
];

$wlH = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$wlNum = static fn(int $v): string => wallet_format_number($v, $wlLang);
$wlDate = static function (?string $day) use ($wlEn): string {
    if (!$day) {
        return '';
    }
    $ts = strtotime($day);
    if ($wlEn) {
        return date('F j, Y', $ts);
    }
    $months = ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];
    return (int)date('j', $ts) . ' ' . $months[(int)date('n', $ts) - 1] . ' ' . date('Y', $ts);
};
?>

<!-- Tab: Portafoglio -->
<div class="settings-tab-content" id="tab-wallet">
    <article class="settings-panel auth-reveal">
        <div class="settings-panel__head">
            <h2><?= $wlH($wlCopy['title']) ?></h2>
            <p><?= $wlH($wlCopy['desc']) ?></p>
        </div>

        <div class="wallet-balances">
            <?php foreach ($wlCurrencies as $key => $cur):
                $balance = $wlSummary['balances'][$key] ?? null;
                if ($balance === null) {
                    continue;
                }
                $flow = $wlSummary['last30'][$key] ?? ['in' => 0, 'out' => 0];
            ?>
                <div class="wallet-balance">
                    <span class="wallet-balance__name"><img src="<?= $wlH($cur['icon']) ?>" alt="" width="18" height="18"><?= $wlH($cur['label']) ?></span>
                    <strong class="wallet-balance__value"><?= $wlH($wlNum((int)$balance)) ?></strong>
                    <span class="wallet-balance__flow">
                        <?php if ($flow['in'] > 0 || $flow['out'] > 0): ?>
                            <span class="visually-hidden"><?= $wlH($wlCopy['last30']) ?>:</span>
                            <?php if ($flow['in'] > 0): ?>
                                <span class="is-in">+<?= $wlH($wlNum((int)$flow['in'])) ?></span>
                            <?php endif; ?>
                            <?php if ($flow['out'] > 0): ?>
                                <span class="is-out">&minus;<?= $wlH($wlNum((int)$flow['out'])) ?></span>
                            <?php endif; ?>
                            <span class="wallet-balance__period"><?= $wlH($wlEn ? '30 days' : '30 giorni') ?></span>
                        <?php else: ?>
                            <span class="wallet-balance__period"><?= $wlH($wlCopy['none30']) ?></span>
                        <?php endif; ?>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (!$wlReady): ?>
            <div class="auth-alert auth-alert--info">
                <i class="fa-solid fa-database"></i>
                <span><?= $wlH($wlCopy['unavailable']) ?></span>
            </div>
        <?php else: ?>
            <div class="wallet-history" data-wallet data-wallet-mode="full" data-wallet-lang="<?= $wlH($wlLang) ?>" data-wallet-tab="wallet">
                <div class="wallet-filters">
                    <div class="wallet-seg" role="group" aria-label="<?= $wlH($wlCopy['filter_currency']) ?>">
                        <button type="button" class="is-active" data-wallet-currency="" aria-pressed="true"><?= $wlH($wlCopy['all']) ?></button>
                        <?php foreach ($wlCurrencies as $key => $cur):
                            if (($wlSummary['balances'][$key] ?? null) === null) {
                                continue;
                            }
                        ?>
                            <button type="button" data-wallet-currency="<?= $wlH($key) ?>" aria-pressed="false"><img src="<?= $wlH($cur['icon']) ?>" alt="" width="14" height="14"><?= $wlH($cur['label']) ?></button>
                        <?php endforeach; ?>
                    </div>
                    <div class="wallet-seg" role="group" aria-label="<?= $wlH($wlCopy['filter_direction']) ?>">
                        <button type="button" class="is-active" data-wallet-direction="" aria-pressed="true"><?= $wlH($wlEn ? 'All' : 'Tutto') ?></button>
                        <button type="button" data-wallet-direction="in" aria-pressed="false"><?= $wlH($wlCopy['in']) ?></button>
                        <button type="button" data-wallet-direction="out" aria-pressed="false"><?= $wlH($wlCopy['out']) ?></button>
                    </div>
                </div>

                <div class="wallet-list" data-wallet-list aria-live="polite" aria-busy="true">
                    <p class="wallet-empty" data-wallet-placeholder><?= $wlH($wlCopy['loading']) ?></p>
                </div>

                <button type="button" class="auth-btn auth-btn--soft wallet-more" data-wallet-more hidden>
                    <span><?= $wlH($wlCopy['more']) ?></span>
                </button>
            </div>
        <?php endif; ?>

        <p class="wallet-foot">
            <?= $wlH(!empty($wlSummary['since']) ? sprintf($wlCopy['since'], $wlDate($wlSummary['since'])) : $wlCopy['since_none']) ?>
            <?= $wlH($wlCopy['doubt']) ?>
        </p>
    </article>
</div>
