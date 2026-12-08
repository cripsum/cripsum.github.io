<?php
/**
 * Cripsum™ — GoonLand 2.0: Goon Generator (unico per IT ed EN).
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../providers.php';
require_once __DIR__ . '/../../goonland_board.php';
require_once __DIR__ . '/../../cosmetics/public.php';

$glLang = gl_lang($glLang ?? null);
$glEn = $glLang === 'en';
$glUserId = gl_require_access($mysqli, false, $glLang);

$topGooners = goon_top_gooners($mysqli, 10);
$cats = gl_generator_categories();

$myClicks = 0;
if ($st = $mysqli->prepare('SELECT COALESCE(clickgoon, 0) FROM utenti WHERE id = ? LIMIT 1')) {
    $st->bind_param('i', $glUserId);
    $st->execute();
    $myClicks = (int)($st->get_result()->fetch_row()[0] ?? 0);
    $st->close();
}
?>
<!DOCTYPE html>
<html lang="<?= $glLang ?>"<?= cripsum_theme_html_attr() ?>>
<head>
    <?php include __DIR__ . '/../../head-import.php'; ?>
    <title>GoonLand™ - Goon Generator</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <link rel="stylesheet" href="<?= gl_h(cosm_asset_url('cosmetics.css')) ?>">
    <link rel="stylesheet" href="<?= gl_h(cosm_asset_url('board-cosm.css')) ?>">
    <link rel="stylesheet" href="<?= gl_h(gl_asset('/assets/goonland/goonland.css')) ?>">
    <?php cripsum_theme_head(); ?>
    <script src="<?= gl_h(cosm_asset_url('cosmetics.js')) ?>" defer></script>
    <script src="<?= gl_h(gl_asset('/assets/goonland/generator.js')) ?>" defer></script>
</head>
<body class="gl2-body" data-gl-lang="<?= $glLang ?>">
    <?php include __DIR__ . '/../../navbar-goonland.php'; ?>

    <main class="gl2-page">
        <header class="gl2-hero">
            <div>
                <span class="gl2-kicker"><i class="fa-solid fa-wand-magic-sparkles"></i> Goon Generator 2.0</span>
                <h1>Goon Generator</h1>
                <p><?= $glEn
                    ? 'Multi-source SFW & NSFW anime artwork with instant pre-fetching, session history and direct download.'
                    : 'Artwork anime SFW e NSFW da più fonti live affidabili, pre-caricamento istantaneo, cronologia e download diretto.' ?></p>
            </div>
            <span class="gl2-stat-chip"><i class="fa-solid fa-fire"></i> <b id="glMyClicks"><?= number_format($myClicks, 0, ',', '.') ?></b> <?= $glEn ? 'your clicks' : 'tuoi click' ?></span>
        </header>

        <div class="gl2-gen-layout">
            <section class="gl2-card gl2-gen-main">
                <div class="gl2-gen-cats" id="glCatBar" role="radiogroup" aria-label="Category">
                    <?php $first = true; foreach ($cats as $cid => $cdef): ?>
                        <button type="button" class="gl2-chip<?= $first ? ' is-active' : '' ?>" data-gl-cat="<?= gl_h($cid) ?>" aria-checked="<?= $first ? 'true' : 'false' ?>">
                            <?php if ($cdef['nsfw']): ?><i class="fa-solid fa-fire"></i><?php else: ?><i class="fa-solid fa-sparkles"></i><?php endif; ?>
                            <?= gl_h($glEn ? $cdef['en'] : $cdef['it']) ?>
                        </button>
                    <?php $first = false; endforeach; ?>
                </div>

                <div class="gl2-stage" id="glStage">
                    <div class="gl2-stage__ph" id="glPlaceholder">
                        <i class="fa-solid fa-wand-magic-sparkles"></i>
                        <strong><?= $glEn ? 'Ready to generate' : 'Pronto a generare' ?></strong>
                        <span><?= $glEn ? 'Pick a category and press Generate.' : 'Scegli una categoria e premi Genera.' ?></span>
                    </div>
                    <img id="glGenImg" alt="" hidden>
                    <span class="gl2-stage__badge" id="glSourceBadge" hidden></span>
                </div>

                <div class="gl2-gen-controls">
                    <button type="button" class="gl2-btn gl2-btn--pink" id="glGenBtn">
                        <i class="fa-solid fa-shuffle"></i>
                        <span><?= $glEn ? 'Generate image' : 'Genera immagine' ?></span>
                    </button>
                    <div class="gl2-actions" style="margin-top:0;">
                        <button type="button" class="gl2-btn gl2-btn--sm" id="glDownloadBtn" hidden>
                            <i class="fa-solid fa-download"></i> Download
                        </button>
                        <button type="button" class="gl2-btn gl2-btn--sm" id="glCopyBtn" hidden>
                            <i class="fa-regular fa-copy"></i> <?= $glEn ? 'Copy link' : 'Copia link' ?>
                        </button>
                        <a class="gl2-btn gl2-btn--sm gl2-btn--ghost" id="glPostBtn" href="#" target="_blank" rel="noopener noreferrer" hidden>
                            <i class="fa-solid fa-up-right-from-square"></i> <?= $glEn ? 'Source' : 'Fonte' ?>
                        </a>
                    </div>
                </div>

                <div class="gl2-filmstrip" id="glFilmstrip" hidden></div>
            </section>

            <aside class="gl2-card">
                <div class="gl2-rank-head">
                    <h2><i class="fa-solid fa-crown" style="color:var(--gl-gold);margin-right:6px;"></i>Top Gooners</h2>
                    <a href="/<?= $glLang ?>/classifica?tab=minigames&sub=goon"><?= $glEn ? 'Full board →' : 'Classifica →' ?></a>
                </div>
                <div class="gl2-rank-list" id="glTopList" data-initial-top="<?= gl_h(json_encode(array_map(static fn (array $r): array => [
                    'id' => (int)$r['id'],
                    'username' => (string)$r['username'],
                    'clicks' => (int)$r['clickgoon'],
                    'avatar' => '/includes/get_pfp.php?id=' . (int)$r['id'] . '&size=96',
                    'cosm' => $r['cosm'] ?? null,
                ], $topGooners), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"></div>
            </aside>
        </div>
    </main>

    <div class="gl2-lightbox" id="glLightbox" hidden><img id="glLightboxImg" alt=""></div>
    <div class="gl2-toast" id="glToast" role="status" aria-live="polite"></div>

    <?php include __DIR__ . '/../../' . ($glEn ? 'footer-en.php' : 'footer.php'); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>
</html>
