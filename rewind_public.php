<?php

/**
 * Cripsum™ — Rewind pubblico
 *
 * Serve un Rewind condiviso tramite il suo token: cripsum.com/rewind/<token>
 * (anche /it/rewind/<token> e /en/rewind/<token>, dalla lingua di chi l'ha
 * condiviso).
 *
 * La pagina mostra la card che la persona ha scelto nella storia, in grande,
 * con i momenti salienti del suo anno e l'invito a fare il proprio. La card e
 * i momenti li disegna assets/rewind/rewind-public.js con lo stesso codice
 * della storia (rewind-data.js e rewind-cards.js).
 *
 * Il payload passa da rewind_public_payload(), che toglie tutto ciò che non
 * riguarda solo chi condivide — il nome dell'amico più chattato, il rivale, il
 * saldo Godos, il calendario giorno per giorno, GoonLand. Chi apre il link
 * vede il riepilogo, non la vita di qualcun altro.
 *
 * La pagina non richiede una sessione: il token è l'unica autorizzazione, ed
 * è revocabile in qualsiasi momento dal proprietario.
 */

require_once __DIR__ . '/config/session_init.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/rewind_helpers.php';
require_once __DIR__ . '/includes/cripsum_og.php';

$token = (string)($_GET['token'] ?? '');
// Un link condiviso porta gia' il prefisso di lingua di chi lo ha creato
// (/it/rewind/... oppure /en/rewind/...). Per i link vecchi o accorciati
// che ne sono privi si ricade sulla preferenza del browser di chi apre,
// che e' comunque meglio dell'italiano d'ufficio.
$lang = rewind_request_lang();
$isEn = $lang === 'en';

$payload = null;
if ($token !== '') {
    $payload = rewind_load_shared($mysqli, $token);
}

// La sessione non serve a questa pagina: liberiamo subito il lock.
cripsum_release_session();

if ($payload === null) {
    http_response_code(404);
}

function rwp_h(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$t = static fn(string $it, string $en): string => $isEn ? $en : $it;

$window = rewind_free_window();
$edition = (int)($window['year'] ?? date('Y'));
$displayName = (string)($payload['user']['display_name'] ?? ($payload['user']['username'] ?? ''));
$username = (string)($payload['user']['username'] ?? '');
$personaName = (string)($payload['persona'][$isEn ? 'name_en' : 'name_it'] ?? '');
$hours = (int)($payload['time']['hours'] ?? 0);
$allTime = ($payload['period']['key'] ?? '') === 'all';

$ogTitle = $payload
    ? $t('Il Rewind ' . $edition . ' di ' . $displayName, $displayName . '’s Rewind ' . $edition)
    : 'Rewind ' . $edition . ' · cripsum.com';

$ogDescription = $payload
    ? ($personaName !== '' ? $personaName . ' · ' : '') . ($allTime
        ? $t($hours . ' ore su cripsum.com, da sempre.', $hours . ' hours on cripsum.com, all time.')
        : $t($hours . ' ore su cripsum.com negli ultimi 365 giorni.', $hours . ' hours on cripsum.com in the last 365 days.'))
    : $t('Questo Rewind non è disponibile.', 'This Rewind is not available.');

// Sotto il pulsante: aperto a tutti adesso, oppure solo con Premium.
if (!empty($window['active'])) {
    $ctaNote = $t('Il Rewind ' . $edition . ' è aperto a tutti dal ' . rewind_free_window_label('it') . '.', 'Rewind ' . $edition . ' is open to everyone, ' . rewind_free_window_label('en') . '.');
} else {
    $ctaNote = $t('Con Premium lo rivedi quando vuoi, anche da sempre.', 'With Premium you can watch it any time, all time too.');
}
?>
<!DOCTYPE html>
<html lang="<?php echo $lang; ?>" class="rp-html">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?php echo rwp_h($ogTitle); ?></title>
    <meta name="description" content="<?php echo rwp_h($ogDescription); ?>">
    <meta name="theme-color" content="#0d0d0e">

    <meta property="og:site_name" content="Cripsum™">
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?php echo rwp_h($ogTitle); ?>">
    <meta property="og:description" content="<?php echo rwp_h($ogDescription); ?>">
    <meta property="og:url" content="<?php echo rwp_h(cripsum_og_current_url()); ?>">
    <meta name="twitter:card" content="summary_large_image">
    <?php if ($payload !== null): ?>
        <?php
        // L'anteprima la disegna api/rewind/card.php (senza GD rimanda da
        // sola all'immagine del sito). v= cambia quando cambia il disegno:
        // Discord e WhatsApp tengono le anteprime per indirizzo.
        $cardUrl = 'https://cripsum.com/api/rewind/card.php?token=' . rawurlencode($token) . '&lang=' . $lang . '&v=' . REWIND_OG_VERSION;
        ?>
        <meta property="og:image" content="<?php echo rwp_h($cardUrl); ?>">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta property="og:image:alt" content="<?php echo rwp_h($ogTitle); ?>">
        <meta name="twitter:image" content="<?php echo rwp_h($cardUrl); ?>">
    <?php endif; ?>

    <!-- Un Rewind condiviso è personale: non deve finire nei motori di ricerca. -->
    <meta name="robots" content="noindex, nofollow">

    <link rel="icon" href="/img/Susremaster.png" type="image/png">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&amp;display=block">
    <link rel="stylesheet" href="<?php echo rewind_asset('/assets/rewind/rewind.css'); ?>">

    <?php if ($payload !== null): ?>
        <script>
            window.CRIPSUM_LANG = '<?php echo $lang; ?>';
            window.CRIPSUM_REWIND_EDITION = <?php echo $edition; ?>;
            window.CRIPSUM_REWIND_DATA = <?php
                // JSON_HEX_* impedisce che una stringa nel payload chiuda il tag
                // <script> o apra markup, anche se un nome contenesse "</script>".
                echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            ?>;
        </script>
        <script src="<?php echo rewind_asset('/assets/rewind/rewind-engine.js'); ?>" defer></script>
        <script src="<?php echo rewind_asset('/assets/rewind/rewind-data.js'); ?>" defer></script>
        <script src="<?php echo rewind_asset('/assets/rewind/rewind-cards.js'); ?>" defer></script>
        <script src="<?php echo rewind_asset('/assets/rewind/rewind-public.js'); ?>" defer></script>
    <?php endif; ?>
</head>

<body class="rp-body">

    <header class="rp-top">
        <a class="rp-brand" href="/<?php echo $lang; ?>/home"><b>cripsum.com</b> <span>Rewind <?php echo $edition; ?></span></a>
        <a class="rp-btn rp-btn--ghost" href="/<?php echo $lang; ?>/rewind"><?php echo rwp_h($t('Fai il tuo Rewind', 'Make your Rewind')); ?></a>
    </header>

<?php if ($payload === null): ?>

    <main class="rp rp--empty">
        <p class="rp-kick"><?php echo rwp_h('Rewind ' . $edition); ?></p>
        <h1 class="rp-title"><?php echo rwp_h($t('Questo Rewind non c’è più.', 'This Rewind is gone.')); ?></h1>
        <p class="rp-lead"><?php echo rwp_h($t('Chi l’ha condiviso potrebbe aver tolto il link. Il tuo, invece, ti aspetta.', 'Whoever shared it may have removed the link. Yours is waiting for you, though.')); ?></p>
        <div class="rp-actions">
            <a class="rp-btn" href="/<?php echo $lang; ?>/rewind"><?php echo rwp_h($t('Fai il tuo Rewind', 'Make your Rewind')); ?></a>
            <p class="rp-note"><?php echo rwp_h($ctaNote); ?></p>
        </div>
    </main>

<?php else: ?>

    <main class="rp" data-rp>
        <div class="rp-text">
            <p class="rp-kick" data-rp-kick></p>
            <h1 class="rp-title"><?php echo rwp_h($t('Il Rewind di', 'The Rewind of')); ?> <span>@<?php echo rwp_h($username); ?></span></h1>
            <p class="rp-lead" data-rp-lead></p>
        </div>
        <div class="rp-stage" data-rp-stage></div>
        <div class="rp-side">
            <div class="rp-actions">
                <a class="rp-btn" href="/<?php echo $lang; ?>/rewind"><?php echo rwp_h($t('Fai il tuo Rewind', 'Make your Rewind')); ?>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h13M13 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
                <p class="rp-note"><?php echo rwp_h($ctaNote); ?></p>
            </div>
            <ol class="rp-moments" data-rp-moments></ol>
        </div>
    </main>

<?php endif; ?>

</body>

</html>
