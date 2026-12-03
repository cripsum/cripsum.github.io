<?php
/**
 * Pagina della sospensione: /it/banned e /en/banned ($bannedLang).
 *
 * Chi è bannato non ha più una sessione, quindi qui si sa chi è solo col
 * gettone firmato di includes/appeal_access.php, che si ottiene:
 * - arrivando con una sessione vera (ramo 1 qui sotto: si rilascia il
 *   gettone, si chiude la sessione e si ricarica la pagina);
 * - accedendo con la password giusta o con Google su un account bannato.
 *
 * Con il gettone la pagina mostra motivo, durata e il ricorso. Senza, non
 * mostra niente dell'account: il vecchio cookie `user_id` lo può scrivere
 * chiunque e serve solo a capire se il ban è finito, per spegnere il cookie
 * `banned` che checkBan() usa per portare qui.
 */

require_once __DIR__ . '/../config/session_init.php';
require_once __DIR__ . '/theme.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/appeal_access.php';

$bpEn = ($bannedLang ?? 'it') === 'en';
$bpLang = $bpEn ? 'en' : 'it';
$bpForever = time() + 10 * 365 * 24 * 60 * 60;

/** La riga del ban di un utente, o null. */
$bpRead = static function (int $uid) use ($mysqli): ?array {
    if ($uid <= 0) {
        return null;
    }
    $stmt = $mysqli->prepare('SELECT isBannato, motivo_ban, banned_until FROM utenti WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
    return $row;
};

/**
 * Vero se l'utente è ancora bannato. Un ban a tempo già finito si toglie
 * qui (come prima), così la persona torna libera alla prima visita.
 */
$bpStillBanned = static function (int $uid, ?array $row) use ($mysqli): bool {
    if (!$row || (int)$row['isBannato'] !== 1) {
        return false;
    }
    if ($row['banned_until'] !== null && strtotime((string)$row['banned_until']) <= time()) {
        $stmt = $mysqli->prepare('UPDATE utenti SET isBannato = 0, banned_until = NULL, motivo_ban = NULL WHERE id = ?');
        if ($stmt) {
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $stmt->close();
        }
        return false;
    }
    return true;
};

$bpLeave = static function () use ($bpForever): void {
    setcookie('banned', '0', $bpForever, '/');
    appeal_access_clear();
    header('Location: home');
    exit();
};

// ── 1. Una sessione vera scopre il ban ─────────────────────────────────
if (isLoggedIn()) {
    $sessionUid = (int)$_SESSION['user_id'];
    if (!$bpStillBanned($sessionUid, $bpRead($sessionUid))) {
        // Non (più) bannato: via il cookie, altrimenti checkBan() lo
        // riporterebbe qui all'infinito.
        $bpLeave();
    }

    setcookie('banned', '1', $bpForever, '/');
    setcookie('user_id', (string)$sessionUid, $bpForever, '/');
    appeal_access_grant($sessionUid);
    auth_revoke_all_device_sessions($mysqli, $sessionUid);
    auth_remember_cookie_clear();
    session_destroy();
    // Si ricarica senza sessione: la pagina riparte dal ramo 2 col gettone
    // e una sessione nuova (anonima) per il modulo.
    header('Location: banned');
    exit();
}

// ── 2. Senza sessione: il gettone dice chi è ───────────────────────────
$bpUid = appeal_access_user();
$bpRow = null;

if ($bpUid > 0) {
    $bpRow = $bpRead($bpUid);
    if (!$bpStillBanned($bpUid, $bpRow)) {
        $bpLeave();
    }
} else {
    if (($_COOKIE['banned'] ?? '0') !== '1') {
        header('Location: home');
        exit();
    }
    $cookieUid = (int)($_COOKIE['user_id'] ?? 0);
    if (!$bpStillBanned($cookieUid, $bpRead($cookieUid))) {
        $bpLeave();
    }
}

// ── Ricorso ────────────────────────────────────────────────────────────
$bpAppealsOn = false;
$bpTarget = null;
$bpAppeal = null;
$bpResult = null;
$bpFlash = '';

if ($bpUid > 0) {
    require_once __DIR__ . '/moderation_appeals.php';
    $bpAppealsOn = appeals_ready($mysqli);

    if ($bpAppealsOn && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_appeal') {
        $bpResult = appeal_handle_post($mysqli, $bpUid, $bpLang);
        if ($bpResult['ok']) {
            $_SESSION['banned_flash'] = $bpResult['message'];
            header('Location: banned');
            exit();
        }
    }

    if (!empty($_SESSION['banned_flash'])) {
        $bpFlash = (string)$_SESSION['banned_flash'];
        unset($_SESSION['banned_flash']);
    }

    if ($bpAppealsOn) {
        $bpTarget = appeal_ban_target($mysqli, $bpUid);
        if ($bpTarget) {
            $bpAppeal = appeal_user_appeals($mysqli, $bpUid)[$bpTarget['key']] ?? null;
        }
    }
}

$bpReason = $bpRow ? trim((string)($bpRow['motivo_ban'] ?? '')) : '';
$bpUntil = $bpRow['banned_until'] ?? null;

$C = $bpEn ? [
    'title' => 'Account banned',
    'lead' => 'Your account has been banned for violating the terms or rules of the site.',
    'details' => 'Suspension details',
    'reason' => 'Reason',
    'reason_none' => 'Breach of the Terms of Service',
    'duration' => 'Duration',
    'permanent' => 'Permanent',
    'until' => 'Until %s',
    'until_fmt' => 'M j, Y \a\t H:i',
    'appeal_title' => 'Appeal',
    'appeal_lead' => 'If you think the suspension is wrong, you can ask the staff to review it. You will get the answer by email and on this page.',
    'login_lead' => 'To see why your account was suspended and to request an appeal, sign in with your account: you will be brought back here.',
    'login' => 'Sign in',
    'contacts' => 'For anything else you can write to %s or on %s.',
    'alt' => 'Banned',
] : [
    'title' => 'Account sospeso',
    'lead' => 'Il tuo account è stato sospeso per violazione dei termini o delle regole del sito.',
    'details' => 'Dettagli della sospensione',
    'reason' => 'Motivo',
    'reason_none' => 'Violazione dei Termini di servizio',
    'duration' => 'Durata',
    'permanent' => 'Permanente',
    'until' => 'Fino al %s',
    'until_fmt' => 'd/m/Y \a\l\l\e H:i',
    'appeal_title' => 'Ricorso',
    'appeal_lead' => 'Se pensi che la sospensione sia sbagliata puoi chiedere allo staff di rivederla. La risposta ti arriva per email e la trovi anche in questa pagina.',
    'login_lead' => 'Per vedere perché il tuo account è stato sospeso e chiedere un ricorso, accedi con il tuo account: ti riportiamo qui.',
    'login' => 'Accedi',
    'contacts' => 'Per tutto il resto puoi scrivere a %s oppure su %s.',
    'alt' => 'Bannato',
];
$bpH = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$bpLink = 'style="color: inherit; text-decoration: underline; text-underline-offset: 2px;"';
$bpMail = '<a href="mailto:dio.covid@mail.com" ' . $bpLink . '>dio.covid@mail.com</a>';
$bpDiscord = '<a href="https://discord.com/users/963536045180350474" target="_blank" rel="noopener" ' . $bpLink . '>Discord</a>';
?>
<!DOCTYPE html>
<html lang="<?= $bpLang ?>"<?= cripsum_theme_html_attr() ?>>
<head>
    <?php include __DIR__ . '/head-import.php'; ?>
    <?php cripsum_theme_head(); ?>
    <title>Cripsum™ - <?= $bpH($C['title']) ?></title>

    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <link rel="stylesheet" href="<?= cripsum_theme_asset('/assets/static/static.css') ?>">
    <link rel="stylesheet" href="<?= cripsum_theme_asset('/assets/appeals/appeals.css') ?>">
    <script src="/assets/static/static.js?v=1.0-static" defer></script>
</head>

<body class="static-page">
    <div class="static-bg" aria-hidden="true"></div>

    <main class="static-shell static-shell--narrow">
        <section class="static-ban-card static-reveal">
            <div class="static-ban-icon-img" style="margin-bottom: 1rem;">
                <img src="/img/bannatogodo.png" alt="<?= $bpH($C['alt']) ?>" style="width: 15rem; height: 15rem; object-fit: contain;">
            </div>

            <h1><?= $bpH($C['title']) ?></h1>
            <p><?= $bpH($C['lead']) ?></p>

            <?php if ($bpFlash !== ''): ?>
                <div class="static-alert static-alert--success" role="status" style="margin-top: 1rem; text-align: left;">
                    <i class="fa-solid fa-circle-check"></i>
                    <p><?= $bpH($bpFlash) ?></p>
                </div>
            <?php endif; ?>

            <?php if ($bpUid > 0): ?>
                <div class="static-alert" style="margin-top: 1rem; text-align: left;">
                    <i class="fa-solid fa-gavel" style="color: var(--static-red);"></i>
                    <div style="flex: 1;">
                        <strong style="font-size: 0.9rem; display: block;"><?= $bpH($C['details']) ?></strong>
                        <p style="margin: 0.35rem 0 0; font-size: 0.85rem;">
                            <strong><?= $bpH($C['reason']) ?>:</strong> <?= $bpH($bpReason !== '' ? $bpReason : $C['reason_none']) ?>
                        </p>
                        <p style="margin: 0.35rem 0 0; font-size: 0.85rem;">
                            <strong><?= $bpH($C['duration']) ?>:</strong>
                            <?= $bpH(empty($bpUntil) ? $C['permanent'] : sprintf($C['until'], date($C['until_fmt'], strtotime((string)$bpUntil)))) ?>
                        </p>
                    </div>
                </div>

                <?php if ($bpAppealsOn && $bpTarget): ?>
                    <div class="static-alert banned-appeal" style="margin-top: 1rem; text-align: left;">
                        <div style="flex: 1; min-width: 0;">
                            <strong style="font-size: 0.9rem; display: block;"><?= $bpH($C['appeal_title']) ?></strong>
                            <?php if (!$bpAppeal): ?>
                                <p style="margin: 0.35rem 0 0; font-size: 0.85rem;"><?= $bpH($C['appeal_lead']) ?></p>
                            <?php endif; ?>
                            <?php if ($bpResult && !$bpResult['ok']): ?>
                                <p class="banned-appeal__error" role="alert" style="margin: 0.6rem 0 0; font-size: 0.85rem; color: var(--static-red);"><?= $bpH($bpResult['message']) ?></p>
                            <?php endif; ?>
                            <?= appeal_box_html($bpTarget, $bpAppeal, $bpLang, 'banned', $bpResult ? (string)$bpResult['draft'] : '', $bpResult !== null) ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="static-alert" style="margin-top: 1rem; text-align: left;">
                    <i class="fa-solid fa-right-to-bracket"></i>
                    <p><?= $bpH($C['login_lead']) ?></p>
                </div>
                <div class="static-actions" style="justify-content: center;">
                    <a href="accedi" class="static-btn static-btn--primary">
                        <i class="fa-solid fa-right-to-bracket"></i>
                        <span><?= $bpH($C['login']) ?></span>
                    </a>
                </div>
            <?php endif; ?>

            <p style="margin-top: 1.25rem; font-size: 0.82rem;"><?= sprintf($bpH($C['contacts']), $bpMail, $bpDiscord) ?></p>
        </section>
    </main>
</body>
</html>
