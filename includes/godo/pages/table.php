<?php

/**
 * GODO! — il tavolo (una pagina sola per IT ed EN), a schermo intero.
 *
 * Si include da it/godo/tavolo.php ed en/godo/table.php con $godoLang.
 * /it/godo/tavolo?r=<stanza>. La stessa pagina e' anche la sala d'attesa
 * (posti, bot, regole, avvio), il tavolo della mano, la fine con il podio e
 * la rivincita: assets/godo/table.js passa dall'una all'altra leggendo lo
 * stato della stanza.
 *
 * Grafica: DOM + CSS 3D + SVG per carte e posti (cosi' i cosmetici del sito
 * entrano tali e quali), GSAP con Flip, Draggable e MotionPath per i
 * movimenti, un <canvas> 2D sopra a tutto solo per particelle e onde.
 * Il tavolo e' un mondo 2.5D (world.js, arte in world-art.js): una stanza
 * (Bar, Club o Salotto), il tavolo in prospettiva con mazzo, scarti e
 * ventagli, gli oggetti da toccare; #gdt-center e #gdt-light ci vengono
 * spostati dentro. Caveat (Google Fonts) serve solo alla scrittura a mano.
 * GSAP sta in locale (assets/godo/vendor/, 3.13.0); se non si carica si
 * prende dalla CDN.
 */

require __DIR__ . '/_start.php';

$roomId = (int)($_GET['r'] ?? 0);
$gState = null;
$gError = null;
if ($gOpen && $roomId <= 0) {
    $mine = godo_room_of($mysqli, $gUserId);
    header('Location: ' . ($mine ? $gUrls['table'] . '?r=' . (int)$mine['id'] : $gUrls['lobby']));
    exit();
}
if ($gOpen) {
    try {
        $gState = godo_state_payload($mysqli, $gUserId, $roomId, -1, -1, -1, -1);
    } catch (GodoUserError $e) {
        $gError = $e->getMessage();
    } catch (Throwable $e) {
        error_log('[godo tavolo] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        $gError = $gT('Il tavolo non si e\' caricato. Riprova tra poco.', 'The table failed to load. Try again in a moment.');
    }
}
$gConfig = godo_page_config($gLang, $gUserId);
if ($gState) {
    require_once __DIR__ . '/../../chat_core.php';
    $gConfig['room'] = $roomId;
    $gConfig['me_name'] = (string)($_SESSION['username'] ?? '');
    $gConfig['stickers'] = function_exists('cc_custom_stickers') ? array_slice(cc_custom_stickers($mysqli), 0, 120) : [];
    $gConfig['emojis'] = ['🔥', '😂', '😭', '😱', '👏', '💀', '😎', '🤡', '😈', '🙏', '❤️', '🎉', '👀', '🤯', '😤', '🥶', '🫡', '🤝'];
    // Le emoji del sito (Pannello › Community › Emoji custom), le stesse delle chat, e le frasi rapide dal database.
    $gConfig['siteEmojis'] = function_exists('cc_custom_emojis') ? array_map(static fn($e) => ['code' => (string)$e['code'], 'url' => (string)$e['url']], cc_custom_emojis($mysqli)) : [];
    $gConfig['quick'] = godo_phrases_view($mysqli, $gLang);
    $gConfig['gsapCdn'] = 'https://cdn.jsdelivr.net/npm/gsap@3.13.0/dist/';
    $gConfig['music'] = godo_music_urls($mysqli); // la musica di ogni stanza, se lo staff l'ha caricata
}
$gVendor = static fn(string $f) => cripsum_asset('/assets/godo/vendor/' . $f);
?>
<!DOCTYPE html>
<html lang="<?= $gLang ?>"<?= cripsum_theme_html_attr() ?>>
<head>
    <?php include __DIR__ . '/../../head-import.php'; ?>
    <title><?= $h($gT('Tavolo · GODO! · Cripsum™', 'Table · GODO! · Cripsum™')) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, user-scalable=no">
    <meta name="robots" content="noindex">
    <link rel="preload" href="/assets/godo/cards/back.svg" as="image">
    <link rel="stylesheet" href="<?= $h(cripsum_asset('/assets/cosmetics/cosmetics.css')) ?>">
    <link rel="stylesheet" href="<?= $h(cripsum_asset('/assets/cosmetics/cosmetics-profile.css')) ?>">
    <link rel="stylesheet" href="<?= $h(cripsum_asset('/assets/cosmetics/sleeves.css')) ?>">
    <link rel="stylesheet" href="<?= $h(cripsum_asset('/assets/godo/lobby.css')) ?>">
    <link rel="stylesheet" href="<?= $h(cripsum_asset('/assets/godo/table.css')) ?>">
    <link rel="stylesheet" href="<?= $h(cripsum_asset('/assets/godo/world.css')) ?>">
    <?php if ($gOpen && $gState): ?>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Caveat:wght@500;700&display=swap">
    <?php endif; ?>
    <?php cripsum_theme_head(); ?>
</head>
<body class="gdt">
<?php if (!$gOpen || !$gState): ?>
    <main class="gdt-msg">
        <img src="/assets/godo/cards/back.svg" alt="" width="120">
        <h1><?= $h(!$gReady ? $gT('GODO! non e\' ancora pronto', 'GODO! is not ready yet') : (!$gOpen ? $gT('GODO! arriva presto', 'GODO! is coming soon') : $gT('Niente tavolo', 'No table'))) ?></h1>
        <p><?= $h($gError ?? $gT('Il tavolo e\' ancora in prova con lo staff.', 'The table is still being tested by the staff.')) ?></p>
        <a class="gdt-btn gdt-btn-w" href="<?= $h($gUrls['lobby']) ?>"><?= $h($gT('Torna alla lobby', 'Back to the lobby')) ?></a>
    </main>
<?php else: ?>
    <div class="gdt-app" id="gdt-app">
        <header class="gdt-top">
            <a class="gdt-ibtn" id="gdt-back" href="<?= $h($gUrls['lobby']) ?>" aria-label="<?= $h($gT('Torna alla lobby', 'Back to the lobby')) ?>">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <div class="gdt-roominfo">
                <strong id="gdt-code">GODO!</strong>
                <span id="gdt-rules" class="gdt-sub"></span>
            </div>
            <div class="gdt-top-r">
                <span class="gdt-pill" id="gdt-spect" hidden></span>
                <button type="button" class="gdt-ibtn" id="gdt-btn-react" aria-label="<?= $h($gT('Reagisci', 'React')) ?>" aria-haspopup="dialog" hidden>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.6" fill="none" stroke="currentColor" stroke-width="2"/><path d="M8.5 14.2c.9 1.3 2.1 2 3.5 2s2.6-.7 3.5-2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="9.2" cy="10" r="1.25" fill="currentColor"/><circle cx="14.8" cy="10" r="1.25" fill="currentColor"/></svg>
                </button>
                <button type="button" class="gdt-ibtn" id="gdt-btn-settings" aria-label="<?= $h($gT('Impostazioni', 'Settings')) ?>" aria-haspopup="dialog">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h10M18 7h2M4 17h4M12 17h8" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/><circle cx="16" cy="7" r="2.2" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="10" cy="17" r="2.2" fill="none" stroke="currentColor" stroke-width="2"/></svg>
                </button>
                <button type="button" class="gdt-ibtn" id="gdt-btn-chat" aria-label="<?= $h($gT('Chat', 'Chat')) ?>" aria-expanded="false" aria-controls="gdt-chat">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5h14a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1h-7l-5 4v-4H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
                    <i class="gdt-unread" id="gdt-unread" hidden></i>
                </button>
            </div>
        </header>

        <main class="gdt-table" id="gdt-table" aria-label="<?= $h($gT('Tavolo da gioco', 'Game table')) ?>">
            <div class="gdt-light" id="gdt-light" aria-hidden="true"></div>
            <div class="gdt-center" id="gdt-center">
                <svg class="gdt-ring" id="gdt-ring" viewBox="0 0 200 200" aria-hidden="true">
                    <circle class="gdt-ring-base" cx="100" cy="100" r="92"/>
                    <g class="gdt-ring-rot" id="gdt-ring-rot">
                        <circle class="gdt-ring-arc" cx="100" cy="100" r="92" pathLength="100"/>
                        <path class="gdt-ring-arrow" d="M100 4 l9 4 -9 4z"/>
                        <path class="gdt-ring-arrow" d="M100 196 l-9 -4 9 -4z"/>
                    </g>
                </svg>
                <button type="button" class="gdt-deck" id="gdt-deck" aria-label="<?= $h($gT('Mazzo: pesca', 'Deck: draw')) ?>"><span class="gdt-deck-n" id="gdt-deck-n"></span></button>
                <div class="gdt-pile" id="gdt-pile" aria-live="polite"></div>
                <div class="gdt-colorchip" id="gdt-colorchip" aria-live="polite"></div>
                <div class="gdt-stack" id="gdt-stack" hidden></div>
            </div>
            <div class="gdt-seats" id="gdt-seats"></div>
            <div class="gdt-me" id="gdt-me"></div>
            <div class="gdt-handzone" id="gdt-handzone">
                <div class="gdt-hand" id="gdt-hand" role="listbox" aria-label="<?= $h($gT('La tua mano', 'Your hand')) ?>" aria-multiselectable="true"></div>
            </div>
            <div class="gdt-actions" id="gdt-actions"></div>
            <div class="gdt-banner" id="gdt-banner" aria-live="assertive"></div>
            <div class="gdt-peek" id="gdt-peek" hidden></div>
            <div class="gdt-watched" id="gdt-watched" role="status" hidden></div>
            <div class="gdt-wait" id="gdt-wait" hidden></div>
            <div class="gdt-end" id="gdt-end" hidden></div>
            <canvas class="gdt-fx" id="gdt-fx" aria-hidden="true"></canvas>
        </main>

        <aside class="gdt-chat" id="gdt-chat" aria-label="<?= $h($gT('Chat del tavolo', 'Table chat')) ?>" hidden>
            <div class="gdt-chat-head"><strong><?= $h($gT('Chat', 'Chat')) ?></strong>
                <button type="button" class="gdt-ibtn gdt-ibtn-sm" id="gdt-chat-close" aria-label="<?= $h($gT('Chiudi', 'Close')) ?>">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg></button></div>
            <ol class="gdt-chat-list" id="gdt-chat-list"></ol>
            <form class="gdt-chat-form" id="gdt-chat-form" autocomplete="off">
                <button type="button" class="gdt-ibtn gdt-ibtn-sm" id="gdt-chat-pick" aria-label="<?= $h($gT('Emoji e sticker', 'Emoji and stickers')) ?>" aria-haspopup="dialog">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/><path d="M8.5 14.5c1 1.4 2.2 2 3.5 2s2.5-.6 3.5-2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="9" cy="10" r="1.2" fill="currentColor"/><circle cx="15" cy="10" r="1.2" fill="currentColor"/></svg></button>
                <input id="gdt-chat-in" maxlength="220" placeholder="<?= $h($gT('Scrivi al tavolo…', 'Message the table…')) ?>">
                <button type="submit" class="gdt-ibtn gdt-ibtn-sm" aria-label="<?= $h($gT('Invia', 'Send')) ?>">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12l16-8-6 16-3-7z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg></button>
            </form>
        </aside>
        <div class="gdt-layer" id="gdt-layer"></div>
        <div class="gdp-tip" id="gdt-tip" role="tooltip" hidden></div>
        <div class="gdt-sr" id="gdt-say" aria-live="polite"></div>
    </div>

    <script id="gdt-config" type="application/json"><?= json_encode($gConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    <script id="gdt-state" type="application/json"><?= json_encode($gState, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    <script src="<?= $h($gVendor('gsap.min.js')) ?>"></script>
    <script src="<?= $h($gVendor('Flip.min.js')) ?>"></script>
    <script src="<?= $h($gVendor('Draggable.min.js')) ?>"></script>
    <script src="<?= $h($gVendor('MotionPathPlugin.min.js')) ?>"></script>
    <script>
        // Ripiego: se la copia locale di GSAP non c'e', la CDN (stessa versione).
        if (!window.gsap) {
            ['gsap.min.js', 'Flip.min.js', 'Draggable.min.js', 'MotionPathPlugin.min.js'].forEach(function (f) {
                document.write('<script src="https://cdn.jsdelivr.net/npm/gsap@3.13.0/dist/' + f + '"><\/script>');
            });
        }
    </script>
    <script src="<?= $h(cripsum_asset('/assets/cosmetics/cosmetics.js')) ?>"></script>
    <script src="<?= $h(cripsum_asset('/assets/godo/common.js')) ?>"></script>
    <script src="<?= $h(cripsum_asset('/assets/godo/audio.js')) ?>"></script>
    <script src="<?= $h(cripsum_asset('/assets/godo/fx.js')) ?>"></script>
    <script src="<?= $h(cripsum_asset('/assets/godo/world-art.js')) ?>"></script>
    <script src="<?= $h(cripsum_asset('/assets/godo/world.js')) ?>"></script>
    <script src="<?= $h(cripsum_asset('/assets/godo/props.js')) ?>"></script>
    <script src="<?= $h(cripsum_asset('/assets/godo/table.js')) ?>"></script>
<?php endif; ?>
</body>
</html>
