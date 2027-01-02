<?php

/**
 * La schermata della chiamata: /it/chiamata e /en/chiamata.
 *
 *   ?c=<conversazione>[&k=<chiamata>]   privata; con k risponde a quella
 *   ?g=<gruppo>                         di gruppo
 *   ?globale=1                          la voce globale
 *
 *   &dock=1                             la stessa chiamata, solo audio
 *   &dock=2                             la stessa chiamata dentro a una chat
 *
 * Di solito sta dentro alla chat, in un riquadro (dock=2, assets/voice/stage.js);
 * «Apri in una scheda» la porta in una scheda sua. Nelle altre pagine del sito
 * la chiamata continua in un riquadro invisibile (dock=1): niente da vedere,
 * solo l'audio (assets/voice/voice.js). Qui si preparano solo nomi e foto: a
 * decidere chi può entrare è api/voice/call.php, quando la pagina lo chiede.
 *
 * Si aspetta $lang già impostata da chi include.
 */

require_once __DIR__ . '/../config/session_init.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/chat_config.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/theme.php';
require_once __DIR__ . '/chat_v2_helpers.php';
require_once __DIR__ . '/chat_global.php';
require_once __DIR__ . '/voice.php';

$lang = (isset($lang) && $lang === 'en') ? 'en' : 'it';

checkBan($mysqli);

$dock = max(0, min(2, (int)($_GET['dock'] ?? 0)));
$blind = $dock === 1;
if (!isLoggedIn() && !$dock) {
    $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
    header('Location: accedi');
    exit();
}

$userId = (int)($_SESSION['user_id'] ?? 0);
$say = static fn(string $it, string $en): string => $lang === 'en' ? $en : $it;
$conversationId = (int)($_GET['c'] ?? 0);
$groupId = (int)($_GET['g'] ?? 0);

$config = ['kind' => '', 'id' => 0, 'call' => (int)($_GET['k'] ?? 0), 'title' => '', 'back' => "/$lang/chat", 'dock' => $dock, 'error' => ''];

try {
    if ($userId <= 0 || !voice_ready($mysqli)) {
        throw new ChatError($say('Voce non disponibile.', 'Voice is not available.'), 503);
    }
    $people = [];
    if ($conversationId > 0) {
        $pair = cc_pm_require($mysqli, $conversationId, $userId);
        $otherId = (int)$pair['other']['user_id'];
        $people = voice_people($mysqli, [$userId, $otherId], VOICE_CARD_KEYS);
        $other = $people[$otherId] ?? ['n' => '', 'u' => '', 'c' => null];
        $other['n'] = (string)(($pair['other']['nickname'] ?? '') ?: $other['n']);
        $config = ['kind' => 'private', 'id' => $conversationId, 'title' => $other['n'], 'peer' => ['id' => $otherId] + $other, 'back' => "/$lang/chat?c=$conversationId"] + $config;
    } elseif ($groupId > 0) {
        cg_require($mysqli, $groupId, $userId);
        $stmt = $mysqli->prepare('SELECT name, avatar_url FROM chats WHERE id = ?');
        $stmt->bind_param('i', $groupId);
        $stmt->execute();
        $group = $stmt->get_result()->fetch_assoc() ?: ['name' => '', 'avatar_url' => null];
        $stmt->close();
        $config = ['kind' => 'group', 'id' => $groupId, 'title' => (string)$group['name'], 'avatar' => cg_safe_avatar($group['avatar_url']), 'back' => "/$lang/chat?g=$groupId"] + $config;
    } elseif (!empty($_GET['globale'])) {
        $config = ['kind' => 'global', 'title' => $say('Voce globale', 'Global voice'), 'back' => "/$lang/global-chat"] + $config;
    } else {
        throw new ChatError($say('Questa chiamata non esiste.', 'This call does not exist.'), 404);
    }
    $me = $people[$userId] ?? (voice_people($mysqli, [$userId], VOICE_CARD_KEYS)[$userId] ?? ['n' => '', 'u' => '', 'c' => null]);
    $config['me'] = ['id' => $userId] + $me + ['staff' => chat_is_mod(), 'owner' => chat_current_role() === 'owner'];
} catch (ChatError $e) {
    http_response_code($e->status);
    $config['error'] = $e->getMessage();
}

$e = static fn(?string $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$title = $config['title'] !== '' ? $config['title'] : $say('Chiamata', 'Call');
$config['mic'] = ['worklet' => cripsum_asset('/assets/voice/mic-worklet.js'), 'wasm' => cripsum_asset('/assets/voice/vendor/rnnoise.wasm')];
header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>"<?= cripsum_theme_html_attr() ?>>

<head>
    <meta charset="UTF-8">
    <title><?= $e($title) ?> - Cripsum&trade;</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0a0a0b">
    <meta name="csrf-token" content="<?= $e(csrf_token()) ?>">
    <?php if (!$blind): ?>
    <link rel="icon" href="/img/Susremaster.png" type="image/png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@7.2.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css?family=Poppins" rel="stylesheet">
    <link rel="stylesheet" href="<?= $e(cripsum_asset('/assets/chat/kit.css')) ?>">
    <link rel="stylesheet" href="<?= $e(cripsum_asset('/assets/cosmetics/cosmetics.css')) ?>">
    <link rel="stylesheet" href="<?= $e(cripsum_asset('/assets/cosmetics/cosmetics-profile.css')) ?>">
    <?php cripsum_theme_head(); ?>
    <link rel="stylesheet" href="<?= $e(cripsum_asset('/assets/voice/call.css')) ?>">
    <?php endif; ?>
</head>

<body class="vw-page">
    <div class="vw" id="vw"></div>
    <script>window.VOICE_CALL = <?= json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
    <?php if ($config['error'] === ''): ?>
        <script src="<?= $e(cripsum_asset('/assets/voice/vendor/livekit-client.umd.js')) ?>"></script>
    <?php endif; ?>
    <?php if (!$blind): ?><script src="<?= $e(cripsum_asset('/assets/cosmetics/cosmetics.js')) ?>"></script><?php endif; ?>
    <script src="<?= $e(cripsum_asset('/assets/chat/kit.js')) ?>"></script>
    <?php if ($config['error'] === ''): ?>
        <script src="<?= $e(cripsum_asset('/assets/voice/mic.js')) ?>"></script>
        <?php if (!$blind): ?><script src="<?= $e(cripsum_asset('/assets/voice/video.js')) ?>"></script><?php endif; ?>
    <?php endif; ?>
    <script src="<?= $e(cripsum_asset('/assets/voice/sounds.js')) ?>"></script>
    <script src="<?= $e(cripsum_asset('/assets/voice/call.js')) ?>"></script>
</body>

</html>
