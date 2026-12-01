<?php
require_once '../config/session_init.php';
require_once '../includes/theme.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

if (function_exists('isLoggedIn') && isLoggedIn()) {
    header('Location: home');
    exit();
}

$error = '';
$success = '';
// «Resta connesso» e' spuntato in partenza; dopo un errore resta come l'ha lasciato l'utente.
$remember = $_SERVER['REQUEST_METHOD'] !== 'POST' || isset($_POST['remember']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Sessione scaduta. Riprova.';
    } else {
        $emailOrUsername = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $_SESSION['auth_remember_choice'] = $remember ? 1 : 0;

        $result = auth_start_password_login($mysqli, $emailOrUsername, $password);

        if (!empty($result['ok'])) {
            $redirect = $_SESSION['redirect_after_login'] ?? 'home';
            unset($_SESSION['redirect_after_login']);
            header('Location: ' . $redirect);
            exit();
        }

        if (!empty($result['twofa_required'])) {
            header('Location: verifica-2fa');
            exit();
        }

        $error = $result['message'] ?? 'Accesso non riuscito.';
    }
}
?>
<!DOCTYPE html>
<html lang="it"<?= cripsum_theme_html_attr() ?>>

<head>
    <?php include '../includes/head-import.php'; ?>
    <?php cripsum_theme_head(); ?>
    <title>Cripsum™ - Accedi</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <link rel="stylesheet" href="<?= cripsum_theme_asset('/assets/auth/auth.css') ?>">
    <script src="/assets/auth/auth.js?v=1.8" defer></script>
</head>

<body class="auth-page">
    <?php include '../includes/navbar.php'; ?>


    <main class="auth-shell">
        <section class="auth-card auth-reveal">
            <div class="auth-card__side">
                <h1>Accedi</h1>
                <p>Entra nel tuo account e torna alle tue robe.</p>
            </div>

            <div class="auth-card__form">
                <?php if ($error): ?>
                    <div class="auth-alert auth-alert--error">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        <span><?php echo auth_h($error); ?></span>

                        <?php if (stripos($error, 'verificare') !== false): ?>
                            <a href="verifica-email">Reinvia email</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['login_message'])): ?>
                    <div class="auth-alert auth-alert--info">
                        <i class="fa-solid fa-circle-info"></i>
                        <span><?php echo auth_h($_SESSION['login_message']); ?></span>
                    </div>
                    <?php unset($_SESSION['login_message']); ?>
                <?php endif; ?>

                <form method="POST" class="auth-form" data-auth-form>
                    <?php echo csrf_field(); ?>

                    <label class="auth-field">
                        <span>Email o username</span>
                        <input type="text" name="email" autocomplete="username" required value="<?php echo auth_h($_POST['email'] ?? ''); ?>">
                    </label>

                    <label class="auth-field">
                        <span>Password</span>
                        <div class="auth-password">
                            <input type="password" name="password" autocomplete="current-password" required data-password-input data-no-strength>
                            <button type="button" data-toggle-password aria-label="Mostra password" style="margin-top: -18px;">
                                <i class="fa-solid fa-eye"></i>
                            </button>
                        </div>
                    </label>

                    <label class="auth-check">
                        <input type="checkbox" name="remember" value="1" data-remember<?php echo $remember ? ' checked' : ''; ?>>
                        <span>Resta connesso</span>
                    </label>

                    <button class="auth-btn auth-btn--primary" type="submit" data-submit-text="Accedi">
                        <span>Accedi</span>
                    </button>
                    <div style="text-align: center; margin: 15px 0; color: var(--auth-muted);">oppure</div>
                    <a href="google_login" data-google-login class="auth-btn" style="background-color: white; color: black; text-decoration: none; text-align: center; display: flex; justify-content: center; align-items: center; gap: 10px;">
                        <img src="https://developers.google.com/identity/images/g-logo.png" alt="Google" width="20" height="20">
                        <span>Accedi con Google</span>
                    </a>



                    <div class="auth-links">
                        <a href="password-dimenticata">Password dimenticata?</a>
                        <a href="registrati">Crea account</a>
                    </div>
                </form>
            </div>
        </section>
    </main>

    <?php include '../includes/footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>

</html>