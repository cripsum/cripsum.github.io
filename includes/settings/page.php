<?php
declare(strict_types=1);

/**
 * La pagina delle impostazioni, in italiano e in inglese.
 *
 * it/impostazioni.php e en/impostazioni.php dicono solo la lingua:
 *
 *   $settingsLanguage = 'it';
 *   require __DIR__ . '/../includes/settings/page.php';
 *
 * Va incluso fuori da ogni funzione: config/database.php deve lasciare $mysqli
 * globale. I testi sono in copy.php, l'elenco delle sezioni in registry.php, le
 * schede in sections.php, i salvataggi in actions.php. Lo stile e' in
 * assets/settings/settings.css, la navigazione in assets/settings/settings.js.
 *
 * Un modulo inviato senza JavaScript torna sempre con un redirect: l'esito
 * aspetta nella sessione e si mostra una volta, quindi aggiornare la pagina
 * non rimanda niente.
 */

require_once __DIR__ . '/../../config/session_init.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/../theme.php';
require_once __DIR__ . '/actions.php';
require_once __DIR__ . '/sections.php';

$settingsLanguage = settings_lang((string)($settingsLanguage ?? 'it'));
header('Cache-Control: no-store, private');

checkBan($mysqli);

if (!isLoggedIn()) {
    header('Location: accedi');
    exit;
}

$userId = (int)$_SESSION['user_id'];
$currentUser = auth_get_user_by_id($mysqli, $userId);
if (!$currentUser) {
    session_destroy();
    header('Location: accedi');
    exit;
}

// ── Invio di un modulo ──────────────────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $settingsAction = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    if (!csrf_validate(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null)) {
        $settingsResult = settings_fail(settings_t('m_csrf'));
    } else {
        $settingsResult = settings_run($mysqli, $currentUser, $settingsAction, $_POST);
    }

    if (isset($settingsResult['redirect'])) {
        header('Location: ' . $settingsResult['redirect'], true, 303);
        exit;
    }
    settings_flash_put($settingsResult + ['action' => $settingsAction]);
    $settingsAnchor = settings_action_anchor($settingsAction);
    header('Location: /' . $settingsLanguage . '/impostazioni' . ($settingsAnchor !== '' ? '#' . $settingsAnchor : ''), true, 303);
    exit;
}

// ── Dati della pagina ───────────────────────────────────────────────────────
if (account_ensure_schema($mysqli)) {
    // L'hosting non ha un cron: gli account arrivati a scadenza si tolgono da qui.
    account_maybe_run_scheduled_purge($mysqli);
    $settingsDeletion = account_deletion_state($mysqli, $userId);
}
$settingsFlash = settings_flash_take();
if (!empty($_SESSION['account_deletion_cancelled'])) {
    unset($_SESSION['account_deletion_cancelled']);
    $settingsFlash = $settingsFlash ?: settings_ok(settings_t('deletion_undone'));
}
$settingsFace = '/includes/get_pfp.php?id=' . $userId;
$settingsValues = settings_nav_values($mysqli, $currentUser);
?>
<!DOCTYPE html>
<html lang="<?= settings_lang() ?>"<?= cripsum_theme_html_attr() ?>>

<head>
    <?php include __DIR__ . '/../head-import.php'; ?>
    <?php cripsum_theme_head(); ?>
    <title>Cripsum™ - <?= settings_e('title') ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <?php foreach (['wallet/wallet', 'settings/settings'] as $settingsSheet): ?>
        <link rel="stylesheet" href="<?= cripsum_theme_asset('/assets/' . $settingsSheet . '.css') ?>">
    <?php endforeach; ?>
    <script src="<?= cripsum_theme_asset('/assets/settings/settings.js') ?>" defer></script>
    <script src="<?= cripsum_theme_asset('/assets/wallet/wallet.js') ?>" defer></script>
</head>

<body>
    <?php include __DIR__ . '/../navbar.php'; ?>

    <main class="st" data-st data-view="list">
        <nav class="st-nav" data-st-nav aria-label="<?= settings_e('title') ?>">
            <h1><?= settings_e('title') ?></h1>

            <div class="st-search" role="search">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search" data-st-search placeholder="<?= settings_e('search') ?>" aria-label="<?= settings_e('search_label') ?>" autocomplete="off" spellcheck="false" maxlength="40">
            </div>

            <div class="st-menu" data-st-menu>
                <?php if (!empty($settingsDeletion)): ?>
                    <p class="st-notice st-notice--bad" data-st-notice="deletion"><?= settings_e('deletion_pending', date('d/m/Y', strtotime((string)$settingsDeletion['scheduled_for']))) ?> <a href="#delete"><?= settings_e('deletion_undo') ?></a></p>
                <?php endif; ?>
                <?php if (empty($currentUser['password'])): ?>
                    <p class="st-notice" data-st-notice="password"><?= settings_e('no_password') ?> <a href="#password"><?= settings_e('no_password_go') ?></a></p>
                <?php endif; ?>

                <a class="st-me st-row" href="edit-profile#profile">
                    <img class="st-row__face" src="<?= auth_h($settingsFace) ?>" alt="" width="48" height="48">
                    <span class="st-row__text"><b>@<?= auth_h((string)$currentUser['username']) ?></b><small><?= settings_e('me_p') ?></small></span>
                    <i class="fa-solid fa-chevron-right st-row__chev" aria-hidden="true"></i>
                </a>

                <span class="st-pill" data-st-pill aria-hidden="true"></span>
                <?php foreach (SETTINGS_GROUPS as $settingsGroup => $settingsIds): ?>
                    <div class="st-group" role="group" aria-labelledby="st-<?= $settingsGroup ?>">
                        <p class="st-group__name" id="st-<?= $settingsGroup ?>"><?= settings_e($settingsGroup) ?></p>
                        <div class="st-group__items">
                            <?php foreach ($settingsIds as $settingsId):
                                [$settingsValue, $settingsDot] = $settingsValues[$settingsId] ?? ['', '']; ?>
                                <a class="st-item" href="#<?= $settingsId ?>" data-st-go="<?= $settingsId ?>"<?= $settingsId === 'account' ? ' aria-current="page"' : '' ?>>
                                    <i class="<?= SETTINGS_SECTIONS[$settingsId]['icon'] ?> st-item__icon" aria-hidden="true"></i>
                                    <span class="st-item__label"><?= settings_e('sec_' . $settingsId) ?></span>
                                    <?php if ($settingsDot !== ''): ?>
                                        <span class="st-item__dot" style="background: <?= auth_h($settingsDot) ?>" title="<?= settings_e('standing_dot') ?>"></span>
                                    <?php endif; ?>
                                    <span class="st-item__value" data-st-value="<?= $settingsId ?>"><?= auth_h($settingsValue) ?></span>
                                    <i class="fa-solid fa-chevron-right st-item__chev" aria-hidden="true"></i>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="st-results" data-st-results aria-live="polite" hidden></div>
        </nav>

        <div class="st-main" data-st-main>
            <?php foreach (SETTINGS_SECTIONS as $settingsId => $settingsInfo): ?>
                <section class="st-sec" data-st-sec="<?= $settingsId ?>" aria-labelledby="st-h-<?= $settingsId ?>"<?= $settingsId === 'account' ? '' : ' hidden' ?>>
                    <header class="st-head">
                        <a class="st-back" href="impostazioni" data-st-back><i class="fa-solid fa-chevron-left" aria-hidden="true"></i><?= settings_e('title') ?></a>
                        <h2 id="st-h-<?= $settingsId ?>" tabindex="-1"><?= settings_e('sec_' . $settingsId) ?></h2>
                    </header>
                    <?php if (!empty($settingsInfo['lazy'])): ?>
                        <div class="st-body" data-st-body data-st-lazy aria-busy="true">
                            <div class="st-card st-skeleton" aria-hidden="true"><i></i><i></i><i></i></div>
                            <span class="visually-hidden"><?= settings_e('loading') ?></span>
                        </div>
                    <?php else: ?>
                        <div class="st-body" data-st-body><?= settings_section_html($mysqli, $currentUser, $settingsId) ?></div>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
    </main>

    <script type="application/json" data-st-config><?= settings_js_config($settingsFlash) ?></script>
    <script>
        // Prima di disegnare: se il link porta a una sezione, sul telefono si parte da li' e non dall'elenco.
        (function () {
            var anchors = JSON.parse(document.querySelector('[data-st-config]').textContent).anchors;
            var hash = location.hash.slice(1);
            var id = anchors.hasOwnProperty(hash) ? anchors[hash][0] : hash;
            var go = id && /^[a-z]+$/.test(id) && document.querySelector('[data-st-sec="' + id + '"]');
            if (!go) return;
            document.querySelectorAll('[data-st-sec]').forEach(function (s) { s.hidden = s !== go; });
            document.querySelector('[data-st]').dataset.view = 'section';
        })();
    </script>

    <?php include __DIR__ . '/../' . (settings_lang() === 'en' ? 'footer-en.php' : 'footer.php'); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>

</html>
