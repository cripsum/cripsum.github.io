<?php
/**
 * Cripsum™ — GoonLand 2.0: Smash or Pass (unico per IT ed EN).
 */

require_once __DIR__ . '/../bootstrap.php';

$glLang = gl_lang($glLang ?? null);
$glEn = $glLang === 'en';
$glUserId = gl_require_access($mysqli, false, $glLang);

$modes = [
    ['id' => 'waifu_sfw',     'icon' => 'fa-heart',      'label' => 'Waifu Anime'],
    ['id' => 'husbando_sfw',  'icon' => 'fa-bolt',       'label' => 'Husbando Anime'],
    ['id' => 'cripsum',       'icon' => 'fa-star',       'label' => $glEn ? 'Cripsum Cast' : 'Personaggi Cripsum'],
    ['id' => 'waifu_nsfw',    'icon' => 'fa-fire',       'label' => 'Waifu NSFW'],
    ['id' => 'husbando_nsfw', 'icon' => 'fa-fire-flame-curved', 'label' => 'Husbando NSFW'],
];
?>
<!DOCTYPE html>
<html lang="<?= $glLang ?>"<?= cripsum_theme_html_attr() ?>>
<head>
    <?php include __DIR__ . '/../../head-import.php'; ?>
    <title>GoonLand™ - Smash or Pass</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <link rel="stylesheet" href="<?= gl_h(gl_asset('/assets/goonland/goonland.css')) ?>">
    <?php cripsum_theme_head(); ?>
    <script src="<?= gl_h(gl_asset('/assets/goonland/smashpass.js')) ?>" defer></script>
</head>
<body class="gl2-body" data-gl-lang="<?= $glLang ?>">
    <?php include __DIR__ . '/../../navbar-goonland.php'; ?>

    <main class="gl2-page">
        <header class="gl2-hero">
            <div>
                <span class="gl2-kicker"><i class="fa-solid fa-fire"></i> Smash or Pass 2.0</span>
                <h1>Smash or Pass</h1>
                <p><?= $glEn
                    ? 'Swipe right for Smash, left for Pass (or use ← / → keys). Pre-loaded queue for zero-wait swiping.'
                    : 'Trascina a destra per Smash, a sinistra per Pass (o usa ← / →). Carte pre-caricate per swipe istantanei.' ?></p>
            </div>
        </header>

        <div class="gl2-seg" id="glSpModes" role="tablist">
            <span class="gl2-glider" aria-hidden="true"></span>
            <?php foreach ($modes as $i => $m): ?>
                <button type="button" class="gl2-seg-btn<?= $i === 0 ? ' is-active' : '' ?>" data-sp-mode="<?= gl_h($m['id']) ?>" role="tab" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>">
                    <i class="fa-solid <?= gl_h($m['icon']) ?>"></i>
                    <span><?= gl_h($m['label']) ?></span>
                </button>
            <?php endforeach; ?>
        </div>

        <div class="gl2-sp-layout">
            <section class="gl2-sp-stage">
                <div class="gl2-deck" id="glSpDeck"></div>
                <div class="gl2-sp-comm" id="glSpComm"></div>
                <div class="gl2-sp-btns">
                    <button type="button" class="gl2-sp-circle gl2-sp-circle--pass" id="glSpPass" title="Pass (←)" aria-label="Pass">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                    <button type="button" class="gl2-sp-circle gl2-sp-circle--undo" id="glSpUndo" title="<?= $glEn ? 'Undo (Z)' : 'Annulla (Z)' ?>" aria-label="Undo" disabled>
                        <i class="fa-solid fa-rotate-left"></i>
                    </button>
                    <button type="button" class="gl2-sp-circle gl2-sp-circle--smash" id="glSpSmash" title="Smash (→)" aria-label="Smash">
                        <i class="fa-solid fa-heart"></i>
                    </button>
                </div>
            </section>

            <aside class="gl2-card" style="display:grid;gap:1.1rem;">
                <div>
                    <div class="gl2-rank-head">
                        <h2><?= $glEn ? 'Your session' : 'La tua sessione' ?></h2>
                    </div>
                    <div class="gl2-home-stats" style="margin-top:0;">
                        <span class="gl2-stat-chip"><i class="fa-solid fa-heart"></i> <b id="glSpSmashCnt">0</b> Smash</span>
                        <span class="gl2-stat-chip"><i class="fa-solid fa-xmark"></i> <b id="glSpPassCnt">0</b> Pass</span>
                        <span class="gl2-stat-chip"><b id="glSpRate">0%</b></span>
                    </div>
                </div>
                <div>
                    <div class="gl2-rank-head">
                        <h2><i class="fa-solid fa-fire" style="color:var(--gl-pink-hi);margin-right:6px;"></i><?= $glEn ? 'Most Smashed' : 'Più Smashati' ?></h2>
                    </div>
                    <div class="gl2-rank-list" id="glSpTop"></div>
                </div>
            </aside>
        </div>
    </main>

    <div class="gl2-toast" id="glToast" role="status" aria-live="polite"></div>
    <?php include __DIR__ . '/../../' . ($glEn ? 'footer-en.php' : 'footer.php'); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>
</html>
