<?php

/**
 * GODO! — la lobby (una pagina sola per IT ed EN).
 *
 * Si include da it/godo/index.php ed en/godo/index.php con $godoLang.
 * Partita veloce, codice stanza, «Crea una stanza» con preset, regole della
 * casa e carte Caos una per una, la lista delle stanze aperte (si aggiorna
 * dal timbro gl senza database), le proprie statistiche e i primi della
 * classifica. assets/godo/lobby.js disegna e gestisce tutto.
 *
 * /it/godo/stanza/ABCD (e /en/godo/room/ABCD) arriva qui con ?code=ABCD:
 * la pagina entra nella stanza e porta al tavolo.
 */

require __DIR__ . '/_start.php';

$gData = null;
if ($gOpen) {
    try {
        $mine = godo_room_of($mysqli, $gUserId);
        $gData = [
            'room' => $mine ? ['id' => (int)$mine['id'], 'status' => (string)$mine['status'], 'code' => godo_code_display((string)$mine['code'])] : null,
            'rooms' => godo_room_list($mysqli, $gUserId),
            'stats' => godo_stats_of($mysqli, $gUserId),
            'top' => godo_top_winners($mysqli, 5),
            'code' => godo_code_parse((string)($_GET['code'] ?? '')),
            'staff' => godo_is_staff(),
            'public' => godo_settings($mysqli)['public'] === '1',
        ];
    } catch (Throwable $e) {
        error_log('[godo lobby] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    }
}
$gConfig = godo_page_config($gLang, $gUserId);
$gCosm = $gData && array_filter(array_column($gData['top'] ?? [], 'cosm'));
$gFan = ['r-7', 'b-skip', 'k-wild', 'g-d2', 'y-0'];
?>
<!DOCTYPE html>
<html lang="<?= $gLang ?>"<?= cripsum_theme_html_attr() ?>>
<head>
    <?php include __DIR__ . '/../../head-import.php'; ?>
    <title><?= $h($gT('GODO! · Cripsum™', 'GODO! · Cripsum™')) ?></title>
    <meta name="description" content="<?= $h($gT('GODO!: il gioco di carte multigiocatore di Cripsum™. Da 2 a 8 giocatori, modalità Classica e Spietata, carte Caos e regole della casa.', 'GODO!: the Cripsum™ multiplayer card game. 2 to 8 players, Classic and Ruthless modes, Chaos cards and house rules.')) ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <link rel="stylesheet" href="<?= $h(cripsum_asset('/assets/godo/lobby.css')) ?>">
<?php if ($gCosm): ?>
    <link rel="stylesheet" href="<?= $h(cripsum_asset('/assets/cosmetics/cosmetics.css')) ?>">
    <link rel="stylesheet" href="<?= $h(cripsum_asset('/assets/cosmetics/board-cosm.css')) ?>">
<?php endif; ?>
    <?php cripsum_theme_head(); ?>
</head>
<body class="gdp gdp-lobby">
    <?php include __DIR__ . '/../../navbar.php'; ?>

<?php if (!$gReady || !$gOpen || !$gData): ?>
    <main class="gdp-closed">
        <div class="gdp-fan gdp-fan-closed" aria-hidden="true">
            <?php foreach ($gFan as $i => $card): ?><img src="/assets/godo/cards/<?= $i === 2 ? 'back' : $card ?>.svg" alt="" style="--i:<?= $i - 2 ?>"><?php endforeach; ?>
        </div>
        <h1><?= $h(!$gReady ? $gT('GODO! non è ancora pronto', 'GODO! is not ready yet') : $gT('GODO! arriva presto', 'GODO! is coming soon')) ?></h1>
        <p><?= $h(!$gReady ? $gT('Il tavolo sta per essere apparecchiato. Riprova tra poco.', 'The table is being set. Try again soon.') : $gT('Il tavolo è ancora in prova con lo staff.', 'The table is still being tested by the staff.')) ?></p>
    </main>
<?php else: ?>
    <main class="gdp-wrap" id="gdp-main">
        <header class="gdp-head">
            <div class="gdp-head-text">
                <span class="gdp-kick">Cripsum™ Cards<?php if (!$gData['public']): ?> <span class="gdp-tag"><?= $h($gT('Beta staff', 'Staff beta')) ?></span><?php endif; ?></span>
                <h1 class="gdp-h1">GODO!</h1>
                <p class="gdp-lead"><?= $h($gT('Da 2 a 8 giocatori. Resta senza carte per primo, e quando te ne rimane una chiama GODO! prima che ti becchino.', '2 to 8 players. Be the first to run out of cards, and when you are down to one, call GODO! before someone catches you.')) ?></p>
            </div>
            <div class="gdp-fan" aria-hidden="true">
                <?php foreach ($gFan as $i => $card): ?><img src="/assets/godo/cards/<?= $card ?>.svg" alt="" style="--i:<?= $i - 2 ?>"><?php endforeach; ?>
            </div>
        </header>

        <div class="gdp-grid">
            <section class="gdp-col" aria-label="<?= $h($gT('Gioca', 'Play')) ?>">
                <div id="gdp-mine" hidden></div>
                <div class="gdp-play">
                    <div class="gdp-seg" id="gdp-quick-mode" role="radiogroup" aria-label="<?= $h($gT('Modalità', 'Mode')) ?>"></div>
                    <button type="button" class="gdp-btn gdp-btn-w gdp-btn-big" id="gdp-quick"><?= $h($gT('Partita veloce', 'Quick Play')) ?></button>
                    <p class="gdp-mut"><?= $h($gT('Entri nella prima stanza pubblica con un posto libero, o ne apri una.', 'Join the first public room with a free seat, or open one.')) ?></p>
                </div>
                <form class="gdp-code" id="gdp-code" autocomplete="off">
                    <label class="gdp-lab" for="gdp-code-in"><?= $h($gT('Codice stanza', 'Room code')) ?></label>
                    <div class="gdp-code-row">
                        <input id="gdp-code-in" class="gdp-input" maxlength="12" placeholder="GODO-XXXX" spellcheck="false" autocapitalize="characters" inputmode="text">
                        <button type="submit" class="gdp-btn"><?= $h($gT('Entra', 'Join')) ?></button>
                    </div>
                </form>
                <div class="gdp-block" id="gdp-create"></div>
            </section>

            <aside class="gdp-side">
                <div class="gdp-block" id="gdp-rooms"></div>
                <div class="gdp-block" id="gdp-stats"></div>
                <div class="gdp-block" id="gdp-top"></div>
                <details class="gdp-block gdp-how">
                    <summary class="gdp-h2"><?= $h($gT('Come si gioca', 'How to play')) ?></summary>
                    <ul>
                        <li><?= $h($gT('Cala una carta dello stesso colore o dello stesso numero/simbolo di quella in cima. I jolly vanno su tutto e scegli tu il colore.', 'Play a card matching the top card\'s color or number/symbol. Wilds go on anything and you pick the color.')) ?></li>
                        <li><?= $h($gT('Se non puoi giocare peschi (una carta, o fino a trovarne una buona, secondo le regole della stanza).', 'If you can\'t play you draw (one card, or until you find a good one, depending on the room rules).')) ?></li>
                        <li><?= $h($gT('Quando ti resta una carta premi GODO!. Se qualcuno preme BECCATO! prima di te, peschi 2 carte.', 'When you have one card left, press GODO!. If someone presses CAUGHT! before you do, you draw 2 cards.')) ?></li>
                        <li><?= $h($gT('Spietata: 168 carte, +6 e +10, Roulette, Salta Tutti, Scarta Tutti, cumuli progressivi e a 25 carte sei fuori.', 'Ruthless: 168 cards, +6 and +10, Roulette, Skip Everyone, Discard All, progressive stacking and at 25 cards you are out.')) ?></li>
                        <li><?= $h($gT('In due, Stop e Cambio Giro ti fanno rigiocare subito.', 'With two players, Skip and Reverse let you play again right away.')) ?></li>
                    </ul>
                </details>
            </aside>
        </div>
    </main>
    <div class="gdp-sr" id="gdp-say" aria-live="polite"></div>
    <div class="gdp-tip" id="gdp-tip" role="tooltip" hidden></div>

    <script id="gdp-config" type="application/json"><?= json_encode($gConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    <script id="gdp-data" type="application/json"><?= json_encode($gData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php if ($gCosm): ?>
    <script src="<?= $h(cripsum_asset('/assets/cosmetics/cosmetics.js')) ?>"></script>
<?php endif; ?>
    <script src="<?= $h(cripsum_asset('/assets/godo/common.js')) ?>"></script>
    <script src="<?= $h(cripsum_asset('/assets/godo/lobby.js')) ?>"></script>
<?php endif; ?>

    <?php include __DIR__ . '/../../scroll_indicator.php'; ?>
    <?php include __DIR__ . '/../../' . ($gEn ? 'footer-en.php' : 'footer.php'); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>
</html>
