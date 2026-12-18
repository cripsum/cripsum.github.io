<?php

/**
 * Cripsum™ — Rewind 2026
 * Pagina a sé, raggiungibile su /it/rewind e /en/rewind (stesso file).
 *
 * Una storia a tutto schermo: niente navbar, niente footer. Sul computer la
 * storia sta al centro in formato telefono e ai lati ci sono i capitoli e i
 * comandi. Tutto il racconto lo costruisce assets/rewind/ a partire da
 * /api/rewind/get.php.
 */

require_once '../config/session_init.php';
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/rewind_helpers.php';
require_once '../includes/theme.php';

$lang = str_contains((string)($_SERVER['REQUEST_URI'] ?? ''), '/en/') ? 'en' : 'it';
$isEn = $lang === 'en';

if (!isLoggedIn()) {
    $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
    $_SESSION['login_message'] = $isEn
        ? 'You need to be logged in to see your Rewind.'
        : 'Per vedere il tuo Rewind devi essere loggato.';
    header('Location: accedi');
    exit();
}

if (isset($mysqli) && $mysqli instanceof mysqli) {
    @$mysqli->set_charset('utf8mb4');
}

checkBan($mysqli);

// Premium e staff sempre; tutti gli altri solo nelle due settimane
// dell'edizione. Chi non puo' entrare vede la schermata che spiega quando.
if (!rewind_user_can_view($mysqli)) {
    require_once '../includes/rewind_locked.php';
    rewind_render_locked_page($lang); // stampa la pagina e termina
}

function rw_h(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$rwT = static fn(string $it, string $en): string => rw_h($isEn ? $en : $it);
$rwEdition = (int)(rewind_free_window()['year'] ?? date('Y'));
?>
<!DOCTYPE html>
<html lang="<?php echo $lang; ?>"<?php echo cripsum_theme_html_attr(); ?>>

<head>
    <?php include '../includes/head-import.php'; ?>
    <title>Cripsum™ — Rewind <?php echo $rwEdition; ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, user-scalable=no">
    <meta name="theme-color" content="#0d0d0e">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&amp;display=block">
    <?php cripsum_theme_head(); ?>
    <!-- dopo il tema: a parita' di forza vincono le regole del Rewind -->
    <link rel="stylesheet" href="<?php echo rewind_asset('/assets/rewind/rewind.css'); ?>">
    <script>
        window.CRIPSUM_LANG = '<?php echo $lang; ?>';
        window.CRIPSUM_CSRF = '<?php echo rw_h(function_exists('csrf_token') ? csrf_token() : ''); ?>';
    </script>
    <script src="<?php echo rewind_asset('/assets/rewind/rewind-engine.js'); ?>" defer></script>
    <script src="<?php echo rewind_asset('/assets/rewind/rewind-data.js'); ?>" defer></script>
    <script src="<?php echo rewind_asset('/assets/rewind/rewind-cards.js'); ?>" defer></script>
    <script src="<?php echo rewind_asset('/assets/rewind/rewind-export.js'); ?>" defer></script>
    <script src="<?php echo rewind_asset('/assets/rewind/rewind-slides.js'); ?>" defer></script>
    <script src="<?php echo rewind_asset('/assets/rewind/rewind-slides-2.js'); ?>" defer></script>
    <script src="<?php echo rewind_asset('/assets/rewind/rewind.js'); ?>" defer></script>
</head>

<body class="rw-body">
    <div class="rw-boot" data-boot><div class="rw-boot__reel"></div></div>

    <div class="rw-shell" data-shell>
        <aside class="rw-side rw-side--l" aria-hidden="true">
            <div class="rw-side__brand">
                <span class="rw-side__mark">cripsum.com</span>
                <span class="rw-side__mark rw-side__mark--b">Rewind <?php echo $rwEdition; ?></span>
            </div>
            <ol class="rw-side__chapters" data-side-chapters></ol>
            <p class="rw-side__period" data-side-period></p>
        </aside>

        <main class="rw-frame" data-frame>
            <div class="rw-slides" data-slides></div>
            <div class="rw-fx" data-fx></div>
            <div class="rw-grain" aria-hidden="true"></div>

            <header class="rw-hud" data-hud>
                <div class="rw-bars" data-bars></div>
                <div class="rw-hud__row">
                    <span class="rw-tc" data-tc><i class="rw-tc__icon" data-tc-icon></i><span data-tc-text>00:00:00:00</span></span>
                    <span class="rw-hud__actions">
                        <button type="button" class="rw-ib" data-mute aria-label="<?php echo $rwT('Audio', 'Sound'); ?>">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9.5h3.5L12 5.5v13l-4.5-4H4z" fill="currentColor"/><path class="rw-ib__wave" d="M15.5 9a4 4 0 0 1 0 6M18 6.5a7.5 7.5 0 0 1 0 11" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path class="rw-ib__x" d="M16 9.5l5 5M21 9.5l-5 5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                        </button>
                        <button type="button" class="rw-ib" data-pause aria-label="<?php echo $rwT('Pausa', 'Pause'); ?>">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path class="rw-ib__pause" d="M7 5h3.4v14H7zM13.6 5H17v14h-3.4z" fill="currentColor"/><path class="rw-ib__play" d="M7.5 5.2v13.6L18.5 12z" fill="currentColor"/></svg>
                        </button>
                        <a class="rw-ib" href="/<?php echo $lang; ?>/home" aria-label="<?php echo $rwT('Chiudi', 'Close'); ?>">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                        </a>
                    </span>
                </div>
            </header>

            <button type="button" class="rw-tap rw-tap--prev" data-tap="prev" aria-label="<?php echo $rwT('Precedente', 'Previous'); ?>"></button>
            <button type="button" class="rw-tap rw-tap--next" data-tap="next" aria-label="<?php echo $rwT('Successiva', 'Next'); ?>"></button>
        </main>

        <aside class="rw-side rw-side--r" aria-hidden="true">
            <div class="rw-side__nav">
                <button type="button" class="rw-round" data-nav="prev" tabindex="-1" aria-label="<?php echo $rwT('Precedente', 'Previous'); ?>"><svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                <button type="button" class="rw-round" data-nav="next" tabindex="-1" aria-label="<?php echo $rwT('Successiva', 'Next'); ?>"><svg viewBox="0 0 24 24"><path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
            </div>
            <p class="rw-side__keys"><kbd>←</kbd> <kbd>→</kbd> <?php echo $rwT('per spostarti', 'to move'); ?><br><kbd><?php echo $rwT('Spazio', 'Space'); ?></kbd> <?php echo $rwT('pausa · tieni premuto per fermare', 'pause · press and hold to stop'); ?><br><kbd>Esc</kbd> <?php echo $rwT('chiudi', 'close'); ?></p>
            <p class="rw-side__tc" data-side-tc>00:00</p>
        </aside>
    </div>
</body>

</html>
