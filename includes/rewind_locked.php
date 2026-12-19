<?php

/**
 * Cripsum™ — Rewind: schermata di blocco
 *
 * Mostrata a chi apre /it/rewind o /en/rewind senza poterlo vedere (non
 * Premium, fuori dalle due settimane in cui e' aperto a tutti). Tre casi:
 *
 *   - l'edizione deve ancora aprirsi: conto alla rovescia a timecode, come
 *     il contatore della storia, e alla fine la pagina si ricarica da sola;
 *   - l'edizione si e' chiusa: «torna a dicembre, o con Premium lo rivedi
 *     quando vuoi, anche da sempre»;
 *   - nessuna edizione accesa dal pannello: funzione Premium e basta.
 *
 * Stessa identita' della storia (assets/rewind/rewind.css, sezione «Schermata
 * di blocco»): fondo inchiostro, carta, rosso; niente navbar.
 *
 * @package Cripsum\Rewind
 */

require_once __DIR__ . '/rewind_helpers.php';

/**
 * Stampa la pagina di blocco e non torna indietro: chiama exit().
 */
function rewind_render_locked_page(string $lang = 'it'): void
{
    $isEn   = $lang === 'en';
    $window = rewind_free_window();
    $dates  = rewind_free_window_label($lang);
    $now    = time();
    $year   = (int)($window['year'] ?? date('Y'));
    $state  = empty($window['start']) ? 'premium' : (!empty($window['closed']) || $now > (int)$window['end'] ? 'chiuso' : 'presto');
    $openAt = $state === 'presto' ? (int)$window['start'] : 0;

    $h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $t = static fn(string $it, string $en): string => $isEn ? $en : $it;

    $copy = [
        'presto' => [
            'kick'  => $t('Si apre a tutti tra', 'Opens to everyone in'),
            'title' => $t('Il tuo anno è già scritto.', 'Your year is already written.'),
            'lead'  => $t('Dal ' . $dates . ' il Rewind ' . $year . ' è aperto a tutti: i tuoi ultimi 365 giorni su cripsum.com, in una storia da guardare e una card da condividere.',
                'Rewind ' . $year . ' is open to everyone ' . $dates . ': your last 365 days on cripsum.com, as a story to watch and a card to share.'),
            'cta'   => $t('Con Premium lo guardi subito', 'Watch it now with Premium'),
        ],
        'chiuso' => [
            'kick'  => 'Rewind ' . $year,
            'title' => $t('Il Rewind ' . $year . ' si è chiuso.', 'Rewind ' . $year . ' is over.'),
            'lead'  => $t('Torna a dicembre per il prossimo. Con Premium lo rivedi quando vuoi, anche da sempre.', 'Come back in December for the next one. With Premium you can watch it any time, all time too.'),
            'cta'   => $t('Passa a Premium', 'Get Premium'),
        ],
        'premium' => [
            'kick'  => 'cripsum.com Rewind',
            'title' => $t('Il tuo anno è già scritto.', 'Your year is already written.'),
            'lead'  => $t('Ogni pull, ogni messaggio, ogni sera passata qui: il Rewind li trasforma in una storia. Con Premium lo guardi quando vuoi.', 'Every pull, every message, every night spent here: Rewind turns them into one story. With Premium you can watch it any time.'),
            'cta'   => $t('Passa a Premium', 'Get Premium'),
        ],
    ][$state];

    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, private');
    ?>
<!DOCTYPE html>
<html lang="<?php echo $h($lang); ?>" class="rp-html">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0d0d0e">
    <meta name="robots" content="noindex">
    <title><?php echo $h('Rewind ' . $year . ' · cripsum.com'); ?></title>
    <link rel="icon" href="/img/Susremaster.png" type="image/png">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&amp;display=swap">
    <link rel="stylesheet" href="<?php echo $h(rewind_asset('/assets/rewind/rewind.css')); ?>">
</head>

<body class="rp-body rl-body">
    <header class="rp-top">
        <a class="rp-brand" href="/<?php echo $h($lang); ?>/home"><b>cripsum.com</b> <span>Rewind <?php echo $year; ?></span></a>
        <a class="rp-btn rp-btn--ghost" href="/<?php echo $h($lang); ?>/home"><?php echo $h($t('Torna alla home', 'Back to home')); ?></a>
    </header>

    <main class="rl rl--<?php echo $h($state); ?>">
        <p class="rp-kick"><?php echo $h($copy['kick']); ?></p>

        <?php if ($openAt > 0): ?>
            <?php /* I numeri veri li mette lo script; senza script restano i giorni calcolati qui. */ ?>
            <div class="rl-cd" data-rl-countdown data-open-at="<?php echo $openAt; ?>" role="timer" aria-live="off">
                <?php
                $left = max(0, $openAt - $now);
                $parts = [intdiv($left, 86400), intdiv($left % 86400, 3600), intdiv($left % 3600, 60), $left % 60];
                $labels = [$t('giorni', 'days'), $t('ore', 'hours'), 'min', 'sec'];
                foreach ($parts as $i => $value): ?>
                    <?php if ($i > 0): ?><span class="rl-cd__sep" aria-hidden="true">:</span><?php endif; ?>
                    <span class="rl-cd__part"><b data-rl-part="<?php echo $i; ?>"><?php echo str_pad((string)$value, 2, '0', STR_PAD_LEFT); ?></b><small><?php echo $h($labels[$i]); ?></small></span>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="rl-year" aria-hidden="true"><?php echo $year; ?></p>
        <?php endif; ?>

        <h1 class="rl-title"><?php echo $h($copy['title']); ?></h1>
        <p class="rl-lead"><?php echo $h($copy['lead']); ?></p>

        <div class="rl-actions">
            <a class="rp-btn" href="/<?php echo $h($lang); ?>/checkout-premium">
                <img src="/img/premium.svg" alt="" width="18" height="18">
                <?php echo $h($copy['cta']); ?>
            </a>
        </div>

        <p class="rl-note"><?php echo $h($t('Intanto le tue statistiche continuano a essere raccolte: aspettare non ti fa perdere niente.', 'Your stats keep being collected in the meantime, so waiting costs you nothing.')); ?></p>
    </main>

    <?php if ($openAt > 0): ?>
        <script>
            // Conto alla rovescia: quando arriva a zero la pagina si ricarica e
            // il server, che decide chi entra, apre la storia.
            (() => {
                'use strict';
                const box = document.querySelector('[data-rl-countdown]');
                const openAt = Number(box.dataset.openAt) * 1000;
                const parts = [...box.querySelectorAll('[data-rl-part]')];
                const pad = (n) => String(n).padStart(2, '0');
                const tick = () => {
                    const left = openAt - Date.now();
                    if (left <= 0) { location.reload(); return; }
                    const s = Math.floor(left / 1000);
                    [Math.floor(s / 86400), Math.floor(s / 3600) % 24, Math.floor(s / 60) % 60, s % 60]
                        .forEach((v, i) => { if (parts[i].textContent !== pad(v)) parts[i].textContent = pad(v); });
                };
                tick();
                setInterval(tick, 1000);
            })();
        </script>
    <?php endif; ?>
</body>

</html>
    <?php
    exit;
}
