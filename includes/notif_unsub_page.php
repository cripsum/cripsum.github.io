<?php
/**
 * /it/notifiche-disattiva e /en/notifiche-disattiva ($unsubLang): il link in
 * fondo alle email degli avvisi (includes/notification_prefs.php).
 *
 * Il link porta utente, tipo e una firma del server: basta quello, senza
 * login. Aprirlo mostra un pulsante; si spegne solo col POST, così i filtri
 * antispam che aprono i link non disattivano niente da soli. Il POST arriva
 * anche dai programmi di posta («Annulla iscrizione», List-Unsubscribe-Post).
 */

require_once __DIR__ . '/../config/session_init.php';
require_once __DIR__ . '/theme.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/notification_prefs.php';

$nuEn = ($unsubLang ?? 'it') === 'en';
$nuLang = $nuEn ? 'en' : 'it';
$nuQuery = $_SERVER['REQUEST_METHOD'] === 'POST' ? array_merge($_GET, $_POST) : $_GET;
$nuTarget = notif_ready($mysqli) ? notif_unsub_verify($nuQuery) : null;
$nuDone = false;

if ($nuTarget && $_SERVER['REQUEST_METHOD'] === 'POST') {
    [$nuUser, $nuType] = $nuTarget;
    $nuDone = notif_set($mysqli, $nuUser, $nuType, 'email', false);
    if (isset($_POST['List-Unsubscribe'])) {
        // Il programma di posta non legge la pagina: basta la risposta.
        http_response_code($nuDone ? 200 : 500);
        exit();
    }
}

$nuLabel = $nuTarget ? notif_labels($nuLang)[$nuTarget[1]][0] : '';
$C = $nuEn ? [
    'title' => 'Email notifications',
    'ask' => 'Stop receiving emails for «%s»?',
    'ask_hint' => 'You will still see these notices on the site and from Poppy, if they are on. Security and moderation emails always arrive.',
    'button' => 'Turn off these emails',
    'done' => 'Done: no more emails for «%s».',
    'done_hint' => 'You can turn them back on whenever you like under Settings → Notifications.',
    'bad' => 'This link is not valid any more.',
    'bad_hint' => 'You can choose your emails under Settings → Notifications.',
    'settings' => 'Open the settings',
] : [
    'title' => 'Email degli avvisi',
    'ask' => 'Non ricevere più email per «%s»?',
    'ask_hint' => 'Questi avvisi restano sul sito e da Poppy, se li hai accesi. Le email di sicurezza e moderazione arrivano sempre.',
    'button' => 'Spegni queste email',
    'done' => 'Fatto: niente più email per «%s».',
    'done_hint' => 'Puoi riaccenderle quando vuoi da Impostazioni → Notifiche.',
    'bad' => 'Questo link non è più valido.',
    'bad_hint' => 'Puoi scegliere le tue email da Impostazioni → Notifiche.',
    'settings' => 'Apri le impostazioni',
];
$nuH = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="<?= $nuLang ?>"<?= cripsum_theme_html_attr() ?>>
<head>
    <?php include __DIR__ . '/head-import.php'; ?>
    <?php cripsum_theme_head(); ?>
    <title>Cripsum™ - <?= $nuH($C['title']) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <link rel="stylesheet" href="<?= cripsum_theme_asset('/assets/static/static.css') ?>">
</head>
<body class="static-page">
    <div class="static-bg" aria-hidden="true"></div>
    <main class="static-shell static-shell--narrow">
        <section class="static-ban-card" style="text-align: center;">
            <?php if (!$nuTarget): ?>
                <h1 style="font-size: clamp(1.8rem, 5vw, 2.6rem);"><?= $nuH($C['bad']) ?></h1>
                <p><?= $nuH($C['bad_hint']) ?></p>
            <?php elseif ($nuDone): ?>
                <h1 style="font-size: clamp(1.8rem, 5vw, 2.6rem);"><?= $nuH(sprintf($C['done'], $nuLabel)) ?></h1>
                <p><?= $nuH($C['done_hint']) ?></p>
            <?php else: ?>
                <h1 style="font-size: clamp(1.8rem, 5vw, 2.6rem);"><?= $nuH(sprintf($C['ask'], $nuLabel)) ?></h1>
                <p><?= $nuH($C['ask_hint']) ?></p>
                <form method="POST" class="static-actions" style="justify-content: center;">
                    <input type="hidden" name="u" value="<?= (int)$nuTarget[0] ?>">
                    <input type="hidden" name="t" value="<?= $nuH($nuTarget[1]) ?>">
                    <input type="hidden" name="s" value="<?= $nuH($nuQuery['s'] ?? '') ?>">
                    <button type="submit" class="static-btn static-btn--primary"><?= $nuH($C['button']) ?></button>
                </form>
            <?php endif; ?>
            <div class="static-actions" style="justify-content: center;">
                <a href="impostazioni#notifications" class="static-btn"><?= $nuH($C['settings']) ?></a>
            </div>
        </section>
    </main>
</body>
</html>
