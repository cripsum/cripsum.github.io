<?php
/**
 * Cripsum™ — GoonLand 2.0: Waifu Quiz (unico per IT ed EN, con OG preview dinamico).
 */

require_once __DIR__ . '/../bootstrap.php';

$glLang = gl_lang($glLang ?? null);
$glEn = $glLang === 'en';

// OpenGraph preview per link condivisi (prima del redirect login, solo per preview bot)
$sharedKey = preg_replace('/[^a-z_]/', '', strtolower((string)($_GET['result'] ?? ''))) ?: '';
$sharedMatch = isset($_GET['match']) ? max(50, min(99, (int)$_GET['match'])) : 0;
if ($sharedKey !== '' && !isLoggedIn() && file_exists(__DIR__ . '/../../cripsum_og.php')) {
    require_once __DIR__ . '/../../cripsum_og.php';
    if (function_exists('cripsum_og_is_preview_bot') && cripsum_og_is_preview_bot()) {
        $label = ucwords(str_replace('_', ' ', $sharedKey));
        cripsum_og_preview_page([
            'title' => $glEn ? "GoonLand Waifu Quiz: {$label}" : "Waifu Quiz GoonLand: {$label}",
            'description' => $sharedMatch > 0 ? "Match {$sharedMatch}% — Cripsum™ GoonLand" : 'Cripsum™ GoonLand Waifu Quiz',
            'url' => "https://cripsum.com/{$glLang}/goonland/anime-girl-quiz?result={$sharedKey}" . ($sharedMatch > 0 ? "&match={$sharedMatch}" : ''),
        ]);
    }
}

$glUserId = gl_require_access($mysqli, false, $glLang);
?>
<!DOCTYPE html>
<html lang="<?= $glLang ?>"<?= cripsum_theme_html_attr() ?>>
<head>
    <?php include __DIR__ . '/../../head-import.php'; ?>
    <title>GoonLand™ - Waifu Quiz</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <link rel="stylesheet" href="<?= gl_h(gl_asset('/assets/goonland/goonland.css')) ?>">
    <?php cripsum_theme_head(); ?>
    <script src="<?= gl_h(gl_asset('/assets/goonland/quiz.js')) ?>" defer></script>
</head>
<body class="gl2-body" data-gl-lang="<?= $glLang ?>">
    <?php include __DIR__ . '/../../navbar-goonland.php'; ?>

    <main class="gl2-page">
        <div class="gl2-quiz-shell">
            <header class="gl2-hero">
                <div>
                    <h1 style="margin-top:0;">Waifu Quiz</h1>
                    <p><?= $glEn
                        ? 'Customize target, traits, chemistry sliders, hair & eye palette, outfit and scenario to unlock your exact match.'
                        : 'Personalizza target, tratti, slider di chimica, palette capelli e occhi, outfit e scenario per trovare il tuo match ideale.' ?></p>
                </div>
            </header>

            <section class="gl2-card" id="glQuizStage">
                <div class="gl2-q-step">
                    <span id="glStepLabel">1 / 10</span>
                    <span id="glStepPct">10%</span>
                </div>
                <div class="gl2-progress" style="margin:.55rem 0 1.25rem;"><i id="glProgressBar" style="width:10%"></i></div>
                <div id="glQuestionBox"></div>
                <div class="gl2-actions" style="justify-content:space-between;margin-top:1.25rem;">
                    <button type="button" class="gl2-btn gl2-btn--ghost" id="glPrevBtn" disabled>
                        <i class="fa-solid fa-arrow-left"></i> <?= $glEn ? 'Back' : 'Indietro' ?>
                    </button>
                    <button type="button" class="gl2-btn gl2-btn--pink" id="glNextBtn" disabled>
                        <span><?= $glEn ? 'Next' : 'Avanti' ?></span> <i class="fa-solid fa-arrow-right"></i>
                    </button>
                </div>
            </section>

            <section class="gl2-card" id="glQuizResult" hidden></section>
        </div>
    </main>

    <div class="gl2-lightbox" id="glLightbox" hidden><img id="glLightboxImg" alt="" referrerpolicy="no-referrer"></div>
    <div class="gl2-toast" id="glToast" role="status" aria-live="polite"></div>
    <?php include __DIR__ . '/../../' . ($glEn ? 'footer-en.php' : 'footer.php'); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>
</html>
