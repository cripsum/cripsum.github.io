<?php
/**
 * Cripsum™ — Cripsumdle (Classico + Zoom, Giornaliero + Infinito)
 * Pagina unica per IT ed EN (inclusa da it/cripsumdle.php ed en/cripsumdle.php).
 */

require_once __DIR__ . '/../../config/session_init.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/../theme.php';
require_once __DIR__ . '/../cosmetics/public.php';
require_once __DIR__ . '/../cripsumdle_helpers.php';

$cdLang = ($cdLang ?? 'it') === 'en' ? 'en' : 'it';
$cdEn = $cdLang === 'en';

if (!isLoggedIn()) {
    $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
    $_SESSION['login_message'] = $cdEn
        ? 'You must be logged in to play Cripsumdle.'
        : 'Per giocare a Cripsumdle devi prima accedere.';
    header('Location: accedi');
    exit();
}

if (isset($mysqli) && $mysqli instanceof mysqli) {
    @$mysqli->set_charset('utf8mb4');
}

checkBan($mysqli);

$cdUserId = (int)$_SESSION['user_id'];
$cdUsername = (string)($_SESSION['username'] ?? '');
$cdH = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

// Cosmetico del giocatore per il badge avatar nell'header
$cdMyCosmMap = cosm_public_renders($mysqli, [$cdUserId], COSM_KEYS_ROW);
$cdMyCosm = $cdMyCosmMap[$cdUserId] ?? null;

$cdCssUrl = function_exists('cripsum_asset')
    ? cripsum_asset('/assets/cripsumdle/cripsumdle.css')
    : '/assets/cripsumdle/cripsumdle.css?v=' . (@filemtime(__DIR__ . '/../../assets/cripsumdle/cripsumdle.css') ?: 1);

$cdJsUrl = function_exists('cripsum_asset')
    ? cripsum_asset('/assets/cripsumdle/cripsumdle.js')
    : '/assets/cripsumdle/cripsumdle.js?v=' . (@filemtime(__DIR__ . '/../../assets/cripsumdle/cripsumdle.js') ?: 1);

$cdS = $cdEn ? [
    'title'       => 'Cripsumdle',
    'subtitle'    => 'Deduce today’s Cripsum character from clues or a zoomed crop.',
    'daily'       => 'Daily',
    'infinite'    => 'Infinite',
    'classic'     => 'Classic',
    'zoom'        => 'Zoom',
    'stats'       => 'Stats',
    'board'       => 'Leaderboard',
    'next_in'     => 'Next daily in',
    'search_ph'   => 'Type a character name…',
    'guess_btn'   => 'Guess',
    'noscript'    => 'Cripsumdle requires JavaScript to play.',
] : [
    'title'       => 'Cripsumdle',
    'subtitle'    => 'Indovina il personaggio di Cripsum dagli indizi o dallo zoom progressivo.',
    'daily'       => 'Giornaliero',
    'infinite'    => 'Infinito',
    'classic'     => 'Classico',
    'zoom'        => 'Zoom',
    'stats'       => 'Statistiche',
    'board'       => 'Classifica',
    'next_in'     => 'Prossima sfida tra',
    'search_ph'   => 'Scrivi il nome di un personaggio…',
    'guess_btn'   => 'Prova',
    'noscript'    => 'Cripsumdle richiede JavaScript per funzionare.',
];
?>
<!DOCTYPE html>
<html lang="<?= $cdLang ?>"<?= cripsum_theme_html_attr() ?>>

<head>
    <?php include __DIR__ . '/../head-import.php'; ?>
    <title>Cripsum™ - <?= $cdH($cdS['title']) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

    <link rel="stylesheet" href="<?= $cdH(cosm_asset_url('cosmetics.css')) ?>">
    <link rel="stylesheet" href="<?= $cdH(cosm_asset_url('board-cosm.css')) ?>">
    <link rel="stylesheet" href="<?= $cdH($cdCssUrl) ?>">
    <?php cripsum_theme_head(); ?>
    <script src="<?= $cdH(cosm_asset_url('cosmetics.js')) ?>" defer></script>
    <script src="<?= $cdH($cdJsUrl) ?>" defer></script>
</head>

<body class="cd-body"
      data-cd-lang="<?= $cdLang ?>"
      data-cd-uid="<?= $cdUserId ?>"
      data-cd-username="<?= $cdH($cdUsername) ?>">

    <?php include __DIR__ . '/../navbar.php'; ?>
    <?php include __DIR__ . '/../impostazioni.php'; ?>

    <main class="cd-page" id="cdApp">
        <header class="cd-hero">
            <div class="cd-hero__left">
                <div class="cd-title-row">
                    <h1><?= $cdH($cdS['title']) ?></h1>
                    <span class="cd-day-badge" id="cdDayBadge" hidden>#1</span>
                </div>
                <p><?= $cdH($cdS['subtitle']) ?></p>
            </div>

            <div class="cd-hero__right">
                <div class="cd-me-pill" id="cdMePill" data-my-cosm="<?= $cdH(json_encode($cdMyCosm, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
                    <span class="cd-me-ava" id="cdMeAva">
                        <img src="/includes/get_pfp.php?id=<?= $cdUserId ?>&size=96" alt="<?= $cdH($cdUsername) ?>">
                    </span>
                    <span class="cd-streak-val" id="cdStreakBadge" title="<?= $cdEn ? 'Daily streak' : 'Serie giornaliera' ?>">
                        <i class="fa-solid fa-fire" aria-hidden="true"></i>
                        <b>0</b>
                    </span>
                </div>

                <button type="button" class="cd-icon-btn" id="cdStatsBtn" title="<?= $cdH($cdS['stats']) ?>" aria-label="<?= $cdH($cdS['stats']) ?>">
                    <i class="fa-solid fa-chart-simple" aria-hidden="true"></i>
                </button>
                <a class="cd-icon-btn" href="/<?= $cdLang ?>/classifica?tab=minigames&sub=cripsumdle" title="<?= $cdH($cdS['board']) ?>" aria-label="<?= $cdH($cdS['board']) ?>">
                    <i class="fa-solid fa-trophy" aria-hidden="true"></i>
                </a>
            </div>
        </header>

        <section class="cd-bar">
            <div class="cd-seg cd-seg--mode" id="cdModeSeg" role="tablist" aria-label="Mode">
                <span class="cd-glider" aria-hidden="true"></span>
                <button type="button" class="cd-seg-btn is-active" data-cd-mode="classic" role="tab" aria-selected="true">
                    <i class="fa-solid fa-table-cells" aria-hidden="true"></i>
                    <span><?= $cdH($cdS['classic']) ?></span>
                    <i class="fa-solid fa-circle-check cd-done-mark" data-done-mark="classic" hidden aria-hidden="true"></i>
                </button>
                <button type="button" class="cd-seg-btn" data-cd-mode="zoom" role="tab" aria-selected="false">
                    <i class="fa-solid fa-magnifying-glass-plus" aria-hidden="true"></i>
                    <span><?= $cdH($cdS['zoom']) ?></span>
                    <i class="fa-solid fa-circle-check cd-done-mark" data-done-mark="zoom" hidden aria-hidden="true"></i>
                </button>
            </div>

            <div class="cd-bar__right">
                <div class="cd-seg cd-seg--rhythm" id="cdRhythmSeg" role="group" aria-label="Rhythm">
                    <span class="cd-glider" aria-hidden="true"></span>
                    <button type="button" class="cd-seg-btn is-active" data-cd-daily="1" aria-pressed="true">
                        <i class="fa-solid fa-calendar-day" aria-hidden="true"></i>
                        <span><?= $cdH($cdS['daily']) ?></span>
                    </button>
                    <button type="button" class="cd-seg-btn" data-cd-daily="0" aria-pressed="false">
                        <i class="fa-solid fa-infinity" aria-hidden="true"></i>
                        <span><?= $cdH($cdS['infinite']) ?></span>
                    </button>
                </div>

                <div class="cd-timer" id="cdTimerWrap">
                    <i class="fa-regular fa-clock" aria-hidden="true"></i>
                    <span><?= $cdH($cdS['next_in']) ?></span>
                    <b id="cdTimer">—</b>
                </div>
            </div>
        </section>

        <!-- Stage Zoom (visibile solo in modalità Zoom) -->
        <section class="cd-zoom-wrap" id="cdZoomWrap" hidden>
            <div class="cd-zoom-card">
                <div class="cd-zoom-frame" id="cdZoomFrame">
                    <img id="cdZoomImg" alt="" draggable="false">
                    <span class="cd-zoom-badge" id="cdZoomBadge">400%</span>
                </div>
                <p class="cd-zoom-caption" id="cdZoomCaption"></p>
            </div>
        </section>

        <!-- Combobox Custom (zero <select> o <datalist> nativi) -->
        <section class="cd-input-area" id="cdInputArea">
            <div class="cd-combo" id="cdCombo">
                <div class="cd-combo-bar" id="cdComboBar">
                    <i class="fa-solid fa-magnifying-glass cd-combo-ico" aria-hidden="true"></i>
                    <input type="text"
                           id="cdSearchInput"
                           placeholder="<?= $cdH($cdS['search_ph']) ?>"
                           autocomplete="off"
                           spellcheck="false"
                           role="combobox"
                           aria-expanded="false"
                           aria-controls="cdComboMenu"
                           aria-autocomplete="list">
                    <kbd class="cd-hotkey">/</kbd>
                    <button type="button" class="cd-submit-btn" id="cdSubmitBtn" disabled>
                        <span><?= $cdH($cdS['guess_btn']) ?></span>
                        <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="cd-combo-menu" id="cdComboMenu" role="listbox" hidden></div>
            </div>

            <div class="cd-meta-row">
                <div class="cd-pips" id="cdPips" aria-label="Attempts"></div>
                <div class="cd-hints-actions" id="cdHintsActions"></div>
            </div>

            <div class="cd-hints-box" id="cdHintsBox" hidden></div>
        </section>

        <!-- Scheda Risultato (Vittoria / Sconfitta) -->
        <section class="cd-result" id="cdResult" hidden></section>

        <!-- Griglia Indizi (Classico) o Cronologia Tentativi (Zoom) -->
        <section class="cd-board-card" id="cdBoardCard" hidden></section>

        <!-- Pannello «Chi l'ha risolto oggi» con Cosmetici Shop Godos -->
        <section class="cd-today" id="cdToday" hidden></section>

        <noscript>
            <div class="cd-empty">
                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                <strong><?= $cdH($cdS['noscript']) ?></strong>
            </div>
        </noscript>
    </main>

    <!-- Modale Statistiche Custom -->
    <div class="cd-modal-bg" id="cdStatsModal" hidden>
        <div class="cd-modal" role="dialog" aria-modal="true" aria-labelledby="cdStatsTitle">
            <div class="cd-modal__head">
                <h2 id="cdStatsTitle"><?= $cdH($cdS['stats']) ?></h2>
                <button type="button" class="cd-icon-btn" id="cdStatsClose" aria-label="<?= $cdEn ? 'Close' : 'Chiudi' ?>">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
            <div class="cd-modal__body" id="cdStatsBody"></div>
        </div>
    </div>

    <div class="cd-toast" id="cdToast" role="status" aria-live="polite"></div>

    <?php include __DIR__ . '/../scroll_indicator.php'; ?>
    <?php include __DIR__ . '/../' . ($cdEn ? 'footer-en.php' : 'footer.php'); ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>

</html>
