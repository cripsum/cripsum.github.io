<?php
/**
 * Cripsum™ — GoonLand 2.0: Waifu Arena (Nuova 4ª Pagina — Torneo 1v1 Bracket 8/16).
 */

require_once __DIR__ . '/../bootstrap.php';

$glLang = gl_lang($glLang ?? null);
$glEn = $glLang === 'en';
$glUserId = gl_require_access($mysqli, false, $glLang);

$pools = [
    ['id' => 'waifu_sfw',    'icon' => 'fa-heart', 'label' => 'Waifu Anime'],
    ['id' => 'husbando_sfw', 'icon' => 'fa-bolt',  'label' => 'Husbando Anime'],
    ['id' => 'cripsum',      'icon' => 'fa-star',  'label' => $glEn ? 'Cripsum Cast' : 'Personaggi Cripsum'],
    ['id' => 'waifu_nsfw',   'icon' => 'fa-fire',  'label' => 'Waifu NSFW'],
];
?>
<!DOCTYPE html>
<html lang="<?= $glLang ?>"<?= cripsum_theme_html_attr() ?>>
<head>
    <?php include __DIR__ . '/../../head-import.php'; ?>
    <title>GoonLand™ - Waifu Arena</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <link rel="stylesheet" href="<?= gl_h(gl_asset('/assets/goonland/goonland.css')) ?>">
    <?php cripsum_theme_head(); ?>
    <script src="<?= gl_h(gl_asset('/assets/goonland/arena.js')) ?>" defer></script>
</head>
<body class="gl2-body" data-gl-lang="<?= $glLang ?>">
    <?php include __DIR__ . '/../../navbar-goonland.php'; ?>

    <main class="gl2-page">
        <header class="gl2-hero">
            <div>
                <span class="gl2-kicker"><i class="fa-solid fa-trophy"></i> Waifu Arena</span>
                <h1>Waifu Arena</h1>
                <p><?= $glEn
                    ? '1v1 knockout tournament: pick your favorite in every matchup until only one champion remains.'
                    : 'Torneo 1v1 a eliminazione diretta: scegli la tua preferita in ogni scontro fino a incoronare la campionessa.' ?></p>
            </div>
        </header>

        <section class="gl2-arena-bar">
            <div class="gl2-seg" id="glArenaPool" role="tablist">
                <span class="gl2-glider" aria-hidden="true"></span>
                <?php foreach ($pools as $i => $p): ?>
                    <button type="button" class="gl2-seg-btn<?= $i === 0 ? ' is-active' : '' ?>" data-arena-pool="<?= gl_h($p['id']) ?>" role="tab" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>">
                        <i class="fa-solid <?= gl_h($p['icon']) ?>"></i>
                        <span><?= gl_h($p['label']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="gl2-actions" style="margin-top:0;">
                <div class="gl2-seg gl2-seg--pill" id="glArenaSize" role="group">
                    <span class="gl2-glider" aria-hidden="true"></span>
                    <button type="button" class="gl2-seg-btn is-active" data-arena-size="8">8</button>
                    <button type="button" class="gl2-seg-btn" data-arena-size="16">16</button>
                </div>
                <button type="button" class="gl2-btn gl2-btn--pink" id="glArenaStart">
                    <i class="fa-solid fa-play"></i>
                    <span><?= $glEn ? 'New Bracket' : 'Nuovo Torneo' ?></span>
                </button>
            </div>
        </section>

        <section id="glArenaStage"></section>

        <section class="gl2-card" id="glArenaTopCard">
            <div class="gl2-rank-head">
                <h2><i class="fa-solid fa-crown" style="color:var(--gl-gold);margin-right:6px;"></i><?= $glEn ? 'Community Arena Champions' : 'Campioni della Community' ?></h2>
            </div>
            <div class="gl2-arena-top-grid" id="glArenaTop"></div>
        </section>
    </main>

    <div class="gl2-toast" id="glToast" role="status" aria-live="polite"></div>
    <?php include __DIR__ . '/../../' . ($glEn ? 'footer-en.php' : 'footer.php'); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>
</html>
