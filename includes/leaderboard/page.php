<?php
/**
 * Cripsum™ — Classifica Unificata (Leaderboard), una sola pagina per IT ed EN.
 *
 * it/classifica.php ed en/classifica.php (e en/leaderboard.php) impostano
 * $lbLang e includono questo file. La pagina è pubblica: gli ospiti vedono
 * tutte le classifiche globali, chi è loggato ha anche il filtro «Solo Amici»
 * e il dock sticky «La tua posizione» con il distacco da chi lo precede.
 *
 * Attenzione ai nomi: head-import.php e la navbar usano $t e $lang, qui
 * tutte le variabili cominciano per $lb.
 */

require_once __DIR__ . '/../../config/session_init.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/../theme.php';
require_once __DIR__ . '/../cosmetics/public.php';

$lbLang = ($lbLang ?? 'it') === 'en' ? 'en' : 'it';
$lbEn = $lbLang === 'en';

if (isset($mysqli) && $mysqli instanceof mysqli) {
    @$mysqli->set_charset('utf8mb4');
    if (isLoggedIn()) {
        checkBan($mysqli);
    }
}

$lbLoggedIn = isLoggedIn();
$lbUserId = $lbLoggedIn ? (int)($_SESSION['user_id'] ?? 0) : 0;

$lbH = static fn ($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$lbS = $lbEn ? [
    'title'         => 'Leaderboard',
    'subtitle'      => 'The top players on Cripsum across every mode, collection, and challenge.',
    'scope_global'  => 'Global',
    'scope_friends' => 'Friends',
    'search_ph'     => 'Search player…',
    'search_clear'  => 'Clear search',
    'tab_collection'=> 'Collection',
    'tab_tower'     => 'Tower',
    'tab_duels'     => 'Duels',
    'tab_godo'      => 'GODO!',
    'tab_achv'      => 'Achievements',
    'tab_minigames' => 'Minigames',
    'tab_economy'   => 'Economy',
    'tab_community' => 'Community',
    'login_hint'    => 'Log in to see your rank, gap to the next player, and Friends leaderboard.',
    'login_cta'     => 'Log in',
    'load_more'     => 'Show more (up to 100)',
    'jump_me'       => 'Go to my row',
    'noscript'      => 'This page requires JavaScript to load the leaderboards.',
] : [
    'title'         => 'Classifica',
    'subtitle'      => 'I migliori giocatori di Cripsum in ogni modalità, collezione e sfida.',
    'scope_global'  => 'Globale',
    'scope_friends' => 'Amici',
    'search_ph'     => 'Cerca giocatore…',
    'search_clear'  => 'Cancella ricerca',
    'tab_collection'=> 'Collezione',
    'tab_tower'     => 'Torre',
    'tab_duels'     => 'Duelli',
    'tab_godo'      => 'GODO!',
    'tab_achv'      => 'Achievement',
    'tab_minigames' => 'Minigiochi',
    'tab_economy'   => 'Economia',
    'tab_community' => 'Community',
    'login_hint'    => 'Accedi per vedere la tua posizione, il distacco da chi ti precede e la classifica tra amici.',
    'login_cta'     => 'Accedi',
    'load_more'     => 'Mostra altri (fino a 100)',
    'jump_me'       => 'Vai alla mia riga',
    'noscript'      => 'Questa pagina richiede JavaScript per mostrare le classifiche.',
];

$lbCssUrl = function_exists('cripsum_asset')
    ? cripsum_asset('/assets/leaderboard/leaderboard.css')
    : '/assets/leaderboard/leaderboard.css?v=' . (@filemtime(__DIR__ . '/../../assets/leaderboard/leaderboard.css') ?: 1);

$lbJsUrl = function_exists('cripsum_asset')
    ? cripsum_asset('/assets/leaderboard/leaderboard.js')
    : '/assets/leaderboard/leaderboard.js?v=' . (@filemtime(__DIR__ . '/../../assets/leaderboard/leaderboard.js') ?: 1);

// GODO!: la scheda c'e' solo quando il gioco e' aperto a chi guarda (in beta, solo lo staff).
$lbGodo = false;
if (isset($mysqli) && $mysqli instanceof mysqli && is_file(__DIR__ . '/../godo/db.php')) {
    try {
        require_once __DIR__ . '/../godo/db.php';
        $lbGodo = godo_db_ready($mysqli) && godo_open_for($mysqli);
    } catch (Throwable $e) {
        $lbGodo = false;
    }
}

$lbTabs = [
    ['id' => 'collection',   'icon' => 'fa-solid fa-layer-group', 'label' => $lbS['tab_collection']],
    ['id' => 'tower',        'icon' => 'fa-solid fa-chess-rook',  'label' => $lbS['tab_tower']],
    ['id' => 'duels',        'icon' => 'fa-solid fa-trophy',      'label' => $lbS['tab_duels']],
    ...($lbGodo ? [['id' => 'godo', 'icon' => 'fa-solid fa-clone', 'label' => $lbS['tab_godo']]] : []),
    ['id' => 'achievements', 'icon' => 'fa-solid fa-medal',       'label' => $lbS['tab_achv']],
    ['id' => 'minigames',    'icon' => 'fa-solid fa-gamepad',     'label' => $lbS['tab_minigames']],
    ['id' => 'economy',      'icon' => 'fa-solid fa-coins',       'label' => $lbS['tab_economy']],
    ['id' => 'community',    'icon' => 'fa-solid fa-users',       'label' => $lbS['tab_community']],
];
?>
<!DOCTYPE html>
<html lang="<?= $lbLang ?>"<?= cripsum_theme_html_attr() ?>>

<head>
    <?php include __DIR__ . '/../head-import.php'; ?>
    <title>Cripsum™ - <?= $lbH($lbS['title']) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

    <link rel="stylesheet" href="<?= $lbH(cosm_asset_url('cosmetics.css')) ?>">
    <link rel="stylesheet" href="<?= $lbH(cosm_asset_url('cosmetics-profile.css')) ?>">
    <link rel="stylesheet" href="<?= $lbH(cosm_asset_url('board-cosm.css')) ?>">
    <link rel="stylesheet" href="<?= $lbH($lbCssUrl) ?>">
    <?php cripsum_theme_head(); ?>
    <script src="<?= $lbH(cosm_asset_url('cosmetics.js')) ?>" defer></script>
    <script src="<?= $lbH($lbJsUrl) ?>" defer></script>
</head>

<body class="lb-body"
      data-lb-lang="<?= $lbLang ?>"
      data-lb-logged="<?= $lbLoggedIn ? '1' : '0' ?>"
      data-lb-uid="<?= $lbUserId ?>">

    <?php include __DIR__ . '/../navbar.php'; ?>
    <?php include __DIR__ . '/../impostazioni.php'; ?>

    <main class="lb-page" id="lbApp">
        <header class="lb-hero">
            <div class="lb-hero__text">
                <h1><?= $lbH($lbS['title']) ?></h1>
                <p><?= $lbH($lbS['subtitle']) ?></p>
            </div>

            <div class="lb-hero__controls">
                <?php if ($lbLoggedIn): ?>
                    <div class="lb-scope" id="lbScope" role="group" aria-label="Scope">
                        <span class="lb-scope__glider" aria-hidden="true"></span>
                        <button type="button" class="lb-scope__btn is-active" data-lb-scope="global" aria-pressed="true">
                            <i class="fa-solid fa-globe" aria-hidden="true"></i>
                            <span><?= $lbH($lbS['scope_global']) ?></span>
                        </button>
                        <button type="button" class="lb-scope__btn" data-lb-scope="friends" aria-pressed="false">
                            <i class="fa-solid fa-user-group" aria-hidden="true"></i>
                            <span><?= $lbH($lbS['scope_friends']) ?></span>
                        </button>
                    </div>
                <?php endif; ?>

                <label class="lb-search">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <input type="search" id="lbSearch" placeholder="<?= $lbH($lbS['search_ph']) ?>" autocomplete="off" spellcheck="false">
                    <button type="button" class="lb-search__clear" id="lbSearchClear" aria-label="<?= $lbH($lbS['search_clear']) ?>" hidden>
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </label>
            </div>
        </header>

        <nav class="lb-tabs-wrap" aria-label="<?= $lbH($lbS['title']) ?>">
            <div class="lb-tabs" id="lbTabs" role="tablist">
                <span class="lb-tabs__glider" id="lbTabsGlider" aria-hidden="true"></span>
                <?php foreach ($lbTabs as $idx => $tab): ?>
                    <button type="button"
                            class="lb-tab<?= $idx === 0 ? ' is-active' : '' ?>"
                            role="tab"
                            aria-selected="<?= $idx === 0 ? 'true' : 'false' ?>"
                            data-lb-tab="<?= $lbH($tab['id']) ?>">
                        <i class="<?= $lbH($tab['icon']) ?>" aria-hidden="true"></i>
                        <span><?= $lbH($tab['label']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </nav>

        <div class="lb-subbar" id="lbSubbar" hidden>
            <div class="lb-subtabs" id="lbSubtabs" role="tablist"></div>
            <div class="lb-subbar__right" id="lbSubRight"></div>
        </div>

        <?php if (!$lbLoggedIn): ?>
            <div class="lb-guest-banner">
                <i class="fa-solid fa-ranking-star" aria-hidden="true"></i>
                <span><?= $lbH($lbS['login_hint']) ?></span>
                <a class="lb-guest-cta" href="/<?= $lbLang ?>/accedi"><?= $lbH($lbS['login_cta']) ?></a>
            </div>
        <?php endif; ?>

        <section class="lb-stage" id="lbStage" aria-live="polite">
            <div class="lb-podium" id="lbPodium"></div>
            <div class="lb-list-card" id="lbListCard">
                <div class="lb-list-head" id="lbListHead" hidden></div>
                <div class="lb-rows" id="lbRows"></div>
                <div class="lb-more-wrap" id="lbMoreWrap" hidden>
                    <button type="button" class="lb-more-btn" id="lbMoreBtn">
                        <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                        <span><?= $lbH($lbS['load_more']) ?></span>
                    </button>
                </div>
            </div>
        </section>

        <noscript>
            <div class="lb-empty">
                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                <strong><?= $lbH($lbS['noscript']) ?></strong>
            </div>
        </noscript>
    </main>

    <?php if ($lbLoggedIn): ?>
        <aside class="lb-dock" id="lbDock" aria-label="<?= $lbEn ? 'Your rank' : 'La tua posizione' ?>" hidden></aside>
    <?php endif; ?>

    <?php include __DIR__ . '/../scroll_indicator.php'; ?>
    <?php include __DIR__ . '/../' . ($lbEn ? 'footer-en.php' : 'footer.php'); ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>

</html>
