<?php

/**
 * Il footer del sito, in italiano e in inglese.
 *
 * Lo includono tutte le pagine; quelle inglesi passano da footer-en.php, che
 * sceglie i testi. La lingua dei link resta quella della pagina ($lang).
 */
$footerEn = ($footerTexts ?? 'it') === 'en';
unset($footerTexts);
$footerLang = isset($lang) && in_array($lang, ['it', 'en'], true) ? $lang : 'it';
$footerT = static fn(string $it, string $en): string => $footerEn ? $en : $it;
$footerV = static fn(string $file): string => $file . '?v=' . (@filemtime(__DIR__ . '/..' . $file) ?: 1);
$footerBase = '/' . $footerLang . '/';

$footerColumns = [
    $footerT('Sito', 'Site') => [
        [($footerEn ? '/en/' : '/it/') . 'lore', $footerT('Lore di Cripsum', 'Cripsum lore')],
        [$footerBase . 'supporto', $footerT('Supporto', 'Support')],
        ['/status.php', $footerT('Stato dei servizi', 'Service status')],
        [$footerBase . 'api-docs', 'API Docs'],
    ],
    $footerT('Regole', 'Rules') => [
        [$footerBase . 'tos', $footerT('Termini di servizio', 'Terms of Service')],
        [$footerBase . 'privacy', $footerT('Privacy policy', 'Privacy Policy')],
        [$footerBase . 'cookie', $footerT('Cookie policy', 'Cookie Policy')],
        [$footerBase . 'chat-policy', $footerT('Linee guida chat', 'Chat Policy')],
    ],
];
$footerSocial = [
    ['https://www.tiktok.com/@cripsum', 'TikTok', 'fa-tiktok'],
    ['https://www.instagram.com/cripsum/', 'Instagram', 'fa-instagram'],
    ['https://discord.gg/XdheJHVURw', 'Discord', 'fa-discord'],
    ['https://t.me/cripsum', 'Telegram', 'fa-telegram'],
];
?>

<link rel="stylesheet" href="<?= $footerV('/assets/global/footer.css') ?>">

<footer class="modern-footer fadeup" id="siteFooter">
    <div class="ft-main">
        <div class="ft-intro">
            <a href="<?= $footerBase ?>home" class="ft-brand" aria-label="Cripsum home">
                <img src="/img/amongus-logo.jpg" alt="" class="ft-brand__logo" width="52" height="52" loading="lazy">
                <span>
                    <strong>Cripsum™</strong>
                    <small><?= $footerT('Il sito da fichi', 'The best site ever') ?></small>
                </span>
            </a>
            <p class="ft-text"><?= $footerT('Profili, chat, lootbox, meme e minchiate. Tutto nello stesso sito.', 'Profiles, chat, lootboxes, memes, and nonsense. Everything on the same site.') ?></p>
            <div class="ft-social">
                <?php foreach ($footerSocial as [$footerUrl, $footerName, $footerIcon]): ?>
                    <a href="<?= $footerUrl ?>" title="<?= $footerName ?>" aria-label="<?= $footerName ?>" target="_blank" rel="noopener"><i class="fa-brands <?= $footerIcon ?>" aria-hidden="true"></i></a>
                <?php endforeach; ?>
            </div>
        </div>

        <?php foreach ($footerColumns as $footerTitle => $footerLinks): ?>
            <nav class="ft-col" aria-label="<?= $footerTitle ?>">
                <p class="ft-col__title"><?= $footerTitle ?></p>
                <ul>
                    <?php foreach ($footerLinks as [$footerUrl, $footerName]): ?>
                        <li><a class="ft-link" href="<?= $footerUrl ?>"><?= $footerName ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </nav>
        <?php endforeach; ?>
    </div>

    <div class="ft-tools">
        <?php /* Lo scherzo che prima scorreva in fondo alla home. Vale l'achievement 10. */ ?>
        <a class="ft-btn" href="https://youtu.be/xvFZjo5PgG0?si=uPsap7ILF_8aYheh" target="_blank" rel="noopener" data-footer-joke><i class="fa-solid fa-gift" aria-hidden="true"></i><?= $footerT('V-bucks gratis', 'Free V-bucks') ?></a>
        <?php /* Nascosto finche' footer.js non trova window.cripsumAnalytics. */ ?>
        <button type="button" class="ga-switch" role="switch" aria-checked="true" data-analytics-toggle data-label-on="<?= $footerT('Attivi', 'On') ?>" data-label-off="<?= $footerT('Spenti', 'Off') ?>" hidden>
            <span class="ga-switch__name"><?= $footerT('Cookie di Google Analytics', 'Google Analytics cookies') ?></span>
            <span class="ga-switch__state" data-analytics-label aria-hidden="true"><?= $footerT('Attivi', 'On') ?></span>
            <span class="ga-switch__track" aria-hidden="true"></span>
        </button>
    </div>

    <div class="ft-end">
        <p>© 2021-<?= date('Y') ?> Cripsum™. <?= $footerT('Tutti i diritti riservati.', 'All rights reserved.') ?></p>
        <button type="button" class="ft-top" data-footer-back-top><i class="fa-solid fa-arrow-up" aria-hidden="true"></i><?= $footerT('Torna su', 'Back to top') ?></button>
    </div>
</footer>

<script src="<?= $footerV('/assets/global/footer.js') ?>" defer></script>
