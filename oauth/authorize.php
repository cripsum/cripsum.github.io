<?php
declare(strict_types=1);

/**
 * «Collega con Cripsum»: la pagina di consenso. E' l'unico posto dove un utente
 * da' accesso a un sito esterno, quindi dice chi chiede, cosa vede e dove torna.
 *
 * Se non si sa chi chiede (app o indirizzo di ritorno sbagliati) si mostra un
 * errore qui e non si rimanda mai altrove.
 */

require_once __DIR__ . '/../config/session_init.php';
require_once __DIR__ . '/../includes/theme.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/bio.php';
require_once __DIR__ . '/../includes/api/oauth.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: frame-ancestors 'none'");
header('X-Robots-Tag: noindex');

if (cripsum_site() !== 'main') {
    include __DIR__ . '/../404.php';
    exit;
}

checkBan($mysqli);

$oaLang = in_array($_GET['lang'] ?? '', ['it', 'en'], true) ? (string)$_GET['lang'] : cripsum_preferred_lang();
api_lang($oaLang);
$oaH = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$oaRequest = ['fatal' => 'notready', 'error' => null, 'app' => null];
if (api_tokens_ready()) {
    $oaRequest = oauth_check_request($_GET);
}

// Un errore che si puo' dire all'app: si torna da lei.
if ($oaRequest['fatal'] === null && $oaRequest['error'] !== null) {
    header('Location: ' . oauth_redirect($oaRequest['redirect_uri'], ['error' => $oaRequest['error'], 'state' => $oaRequest['state'], 'iss' => API_SITE]), true, 302);
    exit;
}

if ($oaRequest['fatal'] === null && !isLoggedIn()) {
    // Il login di sempre (password, Google, 2FA), poi si torna qui.
    $_SESSION['redirect_after_login'] = '/oauth/authorize?' . http_build_query(array_intersect_key(
        array_filter($_GET, 'is_string'),
        array_flip(['response_type', 'client_id', 'redirect_uri', 'scope', 'state', 'code_challenge', 'code_challenge_method', 'prompt', 'lang'])
    ));
    header('Location: /' . $oaLang . '/accedi');
    exit;
}

$oaUserId = (int)($_SESSION['user_id'] ?? 0);

if ($oaRequest['fatal'] === null) {
    $oaBack = static function (array $params) use ($oaRequest): never {
        header('Location: ' . oauth_redirect($oaRequest['redirect_uri'], $params + ['state' => $oaRequest['state'], 'iss' => API_SITE]), true, 303);
        exit;
    };
    // Un account bannato o in cancellazione non si collega da nessuna parte.
    if (!api_row('SELECT u.id FROM utenti u WHERE u.id = ? AND ' . api_active_sql('u'), 'i', [$oaUserId])) {
        $oaBack(['error' => 'access_denied']);
    }

    $oaApp = $oaRequest['app'];
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (!csrf_validate(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null)) {
            // Pagina vecchia: si richiede, senza dare niente.
            header('Location: /oauth/authorize?' . (string)($_SERVER['QUERY_STRING'] ?? ''), true, 303);
            exit;
        }
        if (($_POST['decision'] ?? '') !== 'allow') {
            $oaBack(['error' => 'access_denied']);
        }
        if (!api_limit('consent:' . $oaUserId, 20, 600)['ok']) {
            $oaBack(['error' => 'temporarily_unavailable']);
        }
        $oaFirst = api_row('SELECT id FROM oauth_grants WHERE app_id = ? AND user_id = ? AND revoked_at IS NULL', 'ii', [(int)$oaApp['id'], $oaUserId]) === null;
        $oaCode = oauth_grant($oaApp, $oaUserId, $oaRequest['scopes'], $oaRequest['redirect_uri'], $oaRequest['challenge']);
        if ($oaFirst) {
            $oaName = str_replace(['*', '_', '[', ']', '`'], '', (string)$oaApp['name']);
            sendSecurityInboxMessage($mysqli, $oaUserId, 'App collegata', 'App connected',
                "Hai collegato **{$oaName}** al tuo account.\n\nSe non sei stato tu, scollegala da Impostazioni, Sviluppatori e cambia la password.",
                "You connected **{$oaName}** to your account.\n\nIf this was not you, disconnect it in Settings, Developers and change your password.");
        }
        $oaBack(['code' => $oaCode]);
    }

    // Consenso gia' dato: si salta solo per le app riservate, che hanno un
    // segreto. Di una pubblica chiunque puo' copiare il client_id.
    if ($oaApp['type'] === 'confidential' && !$oaRequest['force'] && oauth_has_consent((int)$oaApp['id'], $oaUserId, $oaRequest['scopes'])) {
        $oaBack(['code' => oauth_grant($oaApp, $oaUserId, $oaRequest['scopes'], $oaRequest['redirect_uri'], $oaRequest['challenge'])]);
    }
}

$oaFatal = [
    'client' => [api_t('Questa app non esiste o è stata sospesa', 'This app does not exist or is suspended'), api_t('Il sito da cui arrivi ha mandato un client id che non conosciamo.', 'The site you come from sent a client id we do not know.')],
    'redirect' => [api_t('Indirizzo di ritorno non valido', 'Invalid return address'), api_t('L\'app ha chiesto di tornare a un indirizzo che non ha registrato. Per sicurezza ti fermiamo qui.', 'The app asked to return to an address it did not register. For your safety we stop here.')],
    'notready' => [api_t('Non ancora attivo', 'Not active yet'), api_t('«Collega con Cripsum» non è ancora disponibile.', '"Connect with Cripsum" is not available yet.')],
];
if ($oaRequest['fatal'] !== null) {
    http_response_code($oaRequest['fatal'] === 'notready' ? 503 : 400);
}
$oaTitle = $oaRequest['fatal'] !== null ? $oaFatal[$oaRequest['fatal']][0] : api_t('Collega ' . $oaApp['name'], 'Connect ' . $oaApp['name']);
$oaSees = [
    'profile:read' => [api_t('Vedere il tuo profilo', 'See your profile'), api_t('Nome, avatar, badge, anche se non è visibile a tutti', 'Name, avatar, badges, even if it is not public')],
    'games:read' => [api_t('Vedere le tue statistiche di gioco', 'See your game stats'), api_t('Duelli, Torre, minigiochi, achievement', 'Duels, Tower, minigames, achievements')],
    'inventory:read' => [api_t('Vedere il tuo inventario', 'See your inventory'), api_t('Personaggi e cronologia delle Lootbox', 'Characters and Lootbox history')],
    'economy:read' => [api_t('Vedere il tuo saldo', 'See your balance'), api_t('Godos, Godoshards, Frammenti, pity, missioni', 'Godos, Godoshards, Frammenti, pity, missions')],
];
?>
<!DOCTYPE html>
<html lang="<?= $oaLang ?>"<?= cripsum_theme_html_attr() ?>>

<head>
    <?php include __DIR__ . '/../includes/head-import.php'; ?>
    <?php cripsum_theme_head(); ?>
    <title><?= $oaH($oaTitle) ?> - Cripsum™</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <link rel="stylesheet" href="<?= cripsum_theme_asset('/assets/auth/flow.css') ?>">
    <link rel="stylesheet" href="<?= cripsum_theme_asset('/assets/oauth/oauth.css') ?>">
</head>

<body class="af-page">
    <?php include __DIR__ . '/../includes/navbar-morta.php'; ?>

    <main class="af-shell">
        <section class="af-card oa-card">
            <?php if ($oaRequest['fatal'] !== null): ?>
                <div class="af-icon af-icon--bad"><i class="fa-solid fa-link-slash" aria-hidden="true"></i></div>
                <h1 class="af-title"><?= $oaH($oaFatal[$oaRequest['fatal']][0]) ?></h1>
                <p class="af-sub"><?= $oaH($oaFatal[$oaRequest['fatal']][1]) ?></p>
                <div class="oa-actions"><a class="af-btn af-btn--primary" href="/<?= $oaLang ?>/home"><span><?= $oaH(api_t('Vai alla home', 'Go home')) ?></span></a></div>
            <?php else: ?>
                <div class="oa-pair" aria-hidden="true">
                    <span class="oa-mark"><?= $oaH(mb_strtoupper(mb_substr((string)$oaApp['name'], 0, 1, 'UTF-8'), 'UTF-8')) ?></span>
                    <i class="fa-solid fa-right-left"></i>
                    <img class="oa-mark oa-mark--user" src="/includes/get_pfp.php?id=<?= $oaUserId ?>" alt="">
                </div>
                <h1 class="af-title"><?= $oaH(api_t($oaApp['name'] . ' vuole collegarsi al tuo account', $oaApp['name'] . ' wants to connect to your account')) ?></h1>
                <p class="af-sub">
                    <?= $oaH(api_t('Entri come', 'You are')) ?> <b><?= $oaH($_SESSION['username'] ?? '') ?></b>.
                    <?= $oaH(api_t('App di', 'App by')) ?> <b><?= $oaH($oaApp['owner_username']) ?></b>, <?= $oaH((int)$oaApp['verified'] === 1 ? api_t('verificata da Cripsum™.', 'verified by Cripsum™.') : api_t('non verificata da Cripsum™.', 'not verified by Cripsum™.')) ?>
                </p>

                <ul class="oa-scopes">
                    <?php foreach ($oaRequest['scopes'] as $oaScope): ?>
                        <li><i class="fa-solid fa-check oa-yes" aria-hidden="true"></i><span><?= $oaH($oaSees[$oaScope][0]) ?><small><?= $oaH($oaSees[$oaScope][1]) ?></small></span></li>
                    <?php endforeach; ?>
                    <li><i class="fa-solid fa-xmark oa-no" aria-hidden="true"></i><span><?= $oaH(api_t('Non può vedere email, messaggi o password, né cambiare niente', 'It cannot see your email, messages or password, nor change anything')) ?></span></li>
                </ul>

                <form class="oa-actions" method="post" action="/oauth/authorize?<?= $oaH((string)($_SERVER['QUERY_STRING'] ?? '')) ?>">
                    <?= csrf_field() ?>
                    <button class="af-btn oa-deny" type="submit" name="decision" value="deny"><span><?= $oaH(api_t('Annulla', 'Cancel')) ?></span></button>
                    <button class="af-btn af-btn--primary" type="submit" name="decision" value="allow"><span><?= $oaH(api_t('Collega', 'Connect')) ?></span></button>
                </form>
                <p class="af-small oa-back">
                    <?= $oaH(api_t('Tornerai su', 'You will return to')) ?> <b><?= $oaH(api_host($oaRequest['redirect_uri'])) ?></b>.
                    <?= $oaH(api_t('Puoi scollegarla quando vuoi da Impostazioni, Sviluppatori.', 'You can disconnect it any time in Settings, Developers.')) ?>
                    <a href="/<?= $oaLang ?>/impostazioni#developers" target="_blank" rel="noopener"><?= $oaH(api_t('Apri', 'Open')) ?></a>
                </p>
            <?php endif; ?>
        </section>
    </main>
</body>

</html>
