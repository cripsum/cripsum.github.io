<?php

/**
 * Le pagine d'accesso: accedi, registrati, verifica-email,
 * conferma-registrazione, verifica-2fa, password-dimenticata, reset_password,
 * confirm-google-password e imposta_password, in italiano e in inglese.
 *
 * Ogni file di it/ e en/ dice solo lingua e pagina:
 *
 *   $authLang = 'it';
 *   $authPage = 'accedi';
 *   require __DIR__ . '/../includes/auth/page.php';
 *
 * Va incluso fuori da ogni funzione: config/database.php deve lasciare $mysqli
 * globale. I testi sono in copy.php, le azioni in actions.php, le schermate in
 * views/. Lo stile e' assets/auth/flow.css, il comportamento
 * assets/auth/flow.js.
 *
 * Un modulo si invia alla sua stessa pagina. flow.js chiede JSON (intestazione
 * Accept) e riceve l'esito senza ricaricare; senza JavaScript la stessa
 * richiesta risponde con la pagina. Le schermate che seguono un invio si
 * ricostruiscono dalla sessione, quindi ricaricare non le perde.
 */

require_once __DIR__ . '/../../config/session_init.php';
require_once __DIR__ . '/../theme.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/flow.php';

authf_lang($authLang ?? 'it');
$authPage = authf_page((string)($authPage ?? 'accedi'));

header('Cache-Control: no-store, private');
header('Vary: Accept');
if (in_array($authPage, ['verifica-email', 'reset_password'], true)) {
    // Il link nell'email porta un token: non deve finire in nessun Referer.
    header('Referrer-Policy: no-referrer');
}

// ── Prima di tutto: la pagina serve a chi la sta aprendo? ───────────────────
$authStart = authf_start($mysqli, $authPage);

// ── Invio di un modulo ──────────────────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (isset($authStart['redirect']) && empty($authStart['allow_post'])) {
        $authResult = ['ok' => true, 'redirect' => $authStart['redirect']];
    } elseif (!csrf_validate(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null)) {
        $authResult = authf_fail('csrf', [], authf_notice('warn', 'csrf'));
    } else {
        $authResult = authf_run($mysqli, $authPage);
    }

    if (authf_wants_json()) {
        authf_send_json($authResult);
    }
    if (isset($authResult['redirect'])) {
        header('Location: ' . $authResult['redirect']);
        exit;
    }
    if (isset($authResult['url']) && (isset($authResult['screen']) || isset($authResult['note']))) {
        if (isset($authResult['note'])) {
            $_SESSION['auth_note'] = $authResult['note'];
        }
        header('Location: ' . $authResult['url'], true, 303);
        exit;
    }
    $authStart = authf_start($mysqli, $authPage, $authResult);
}

if (isset($authStart['redirect'])) {
    header('Location: ' . $authStart['redirect']);
    exit;
}

[$authScreen, $authData] = $authStart['screen'];
$authMinimal = in_array($authPage, ['password-dimenticata', 'reset_password'], true);
$authCard = authf_card($authScreen, $authData);
?>
<!DOCTYPE html>
<html lang="<?= authf_lang() ?>"<?= cripsum_theme_html_attr() ?>>

<head>
    <?php include __DIR__ . '/../head-import.php'; ?>
    <?php cripsum_theme_head(); ?>
    <title><?= authf_h(authf_title($authScreen)) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <?php if (!in_array($authPage, ['accedi', 'registrati'], true)): ?>
        <meta name="robots" content="noindex">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= cripsum_theme_asset('/assets/auth/flow.css') ?>">
    <script src="<?= cripsum_theme_asset('/assets/auth/flow.js') ?>" defer></script>
</head>

<body class="af-page">
    <?php include __DIR__ . '/../' . ($authMinimal ? 'navbar-morta.php' : 'navbar.php'); ?>

    <main class="af-shell" data-af>
        <section class="af-card" data-af-card data-screen="<?= authf_h($authScreen) ?>">
            <?= $authCard ?>
        </section>
        <script type="application/json" data-af-copy><?= authf_js_config() ?></script>
    </main>

    <?php if (!$authMinimal): ?>
        <?php include __DIR__ . '/../' . (authf_lang() === 'en' ? 'footer-en.php' : 'footer.php'); ?>
    <?php endif; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>

</html>
