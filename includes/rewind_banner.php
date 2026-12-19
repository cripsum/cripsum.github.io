<?php

/**
 * Cripsum™ — Rewind: il banner della homepage
 *
 * Compare solo mentre l'edizione e' aperta a tutti (rewind_free_window), tra
 * le tre foto e «Cosa puoi fare». Si adatta da solo a chi guarda, senza
 * salvare niente di nuovo:
 *
 *   ospite              → «Accedi per guardarlo»
 *   non l'ha ancora aperto → «Guarda il tuo Rewind 2026»
 *   l'ha gia' visto     → «Rivedilo o condividi la card»
 *     (user_rewind.seen_at, scritto da api/rewind/get.php)
 *
 * Negli ultimi due giorni (quello prima della chiusura e l'ultimo) l'etichetta
 * diventa «Ultimi giorni».
 *
 * Lo staff lo vede anche a finestra chiusa aprendo la home con
 * ?rewind_banner=1 (anteprima dal pannello admin, Sito > Rewind); con
 * &stato=ospite|nuovo|visto e &giorni=N (giorni alla chiusura, 0 = ultimo)
 * si provano gli altri casi.
 *
 * Stile in assets/home/home.css (sezione «Rewind»), timecode in home.js.
 */

require_once __DIR__ . '/stats_tracker.php';

/**
 * Cosa mostra il banner a chi guarda, o null se non va mostrato. La home lo
 * chiede prima della <head>: se c'e', carica anche il peso 800 di Poppins.
 */
function rewind_home_banner_data(?mysqli $mysqli, string $lang = 'it'): ?array
{
    $isEn = $lang === 'en';
    $window = rewind_free_window();
    $now = time();

    $role = (string)($_SESSION['ruolo'] ?? '');
    $preview = !empty($_GET['rewind_banner']) && ($role === 'admin' || $role === 'owner');
    if (empty($window['active']) && !$preview) {
        return null;
    }

    $logged = !empty($_SESSION['user_id']);
    $seen = $logged && rewind_seen_this_edition($mysqli);
    $state = !$logged ? 'ospite' : ($seen ? 'visto' : 'nuovo');
    $end = !empty($window['end']) ? (int)$window['end'] : $now + 12 * 86400;
    // giorni di calendario fino alla chiusura: 0 l'ultimo giorno, 1 il giorno prima
    $daysLeft = (new DateTime(date('Y-m-d', $now)))->diff(new DateTime(date('Y-m-d', max($now, $end))))->days;

    if ($preview) {
        $state = in_array($_GET['stato'] ?? '', ['ospite', 'nuovo', 'visto'], true) ? (string)$_GET['stato'] : $state;
        if (isset($_GET['giorni']) && is_numeric($_GET['giorni'])) {
            $daysLeft = max(0, (int)$_GET['giorni']);
        }
    }

    $year = (int)($window['year'] ?? date('Y'));
    $last = $daysLeft <= 1;
    $t = static fn(string $it, string $en): string => $isEn ? $en : $it;
    $h = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $tag = $last ? $t('Ultimi giorni', 'Last days') : $t('Nuovo', 'New');
    $closes = $daysLeft === 0
        ? $t('Chiude stanotte', 'Closes tonight')
        : ($daysLeft === 1 ? $t('Chiude domani', 'Closes tomorrow') : $t('Chiude tra ' . $daysLeft . ' giorni', 'Closes in ' . $daysLeft . ' days'));
    $dates = rewind_free_window_label($lang);

    $copy = [
        'ospite' => [
            $t('Il Rewind ' . $year . ' è pronto.', 'Rewind ' . $year . ' is ready.'),
            $t('Gli ultimi 365 giorni di ognuno su cripsum.com, in una storia da guardare e una card da condividere.', 'Everyone’s last 365 days on cripsum.com, as a story to watch and a card to share.'),
            $t('Accedi per guardarlo', 'Log in to watch it'),
        ],
        'nuovo' => [
            $t('Il tuo Rewind ' . $year . ' è pronto.', 'Your Rewind ' . $year . ' is ready.'),
            $t('I tuoi ultimi 365 giorni su cripsum.com: ore, pull, partite, il tuo archetipo e una card da condividere.', 'Your last 365 days on cripsum.com: hours, pulls, games, your archetype and a card to share.'),
            $t('Guarda il tuo Rewind ' . $year, 'Watch your Rewind ' . $year),
        ],
        'visto' => [
            $t('Il tuo ' . $year . ', riavvolto.', 'Your ' . $year . ', rewound.'),
            $t('L’hai già visto. Puoi riguardarlo, cambiare card o mandare il link a chi vuoi.', 'You’ve watched it. Watch it again, pick another card or send the link to anyone.'),
            $t('Rivedilo o condividi la card', 'Rewatch or share your card'),
        ],
    ][$state];

    return [
        'state' => $state, 'last' => $last, 'tag' => $tag, 'closes' => $closes,
        'open' => $dates !== '' ? $t('Aperto a tutti dal ' . $dates, 'Open to everyone, ' . $dates) : '',
        'title' => $copy[0], 'lead' => $copy[1], 'cta' => $copy[2],
        // chi non ha fatto l'accesso passa dalla pagina del Rewind: lo rimanda
        // al login e poi di nuovo li'
        'href' => '/' . $lang . '/rewind',
    ];
}

/** Stampa il banner preparato da rewind_home_banner_data(). */
function rewind_home_banner(array $b): void
{
    $h = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $arrow = '<svg class="home-btn__chev" viewBox="0 0 8 14" aria-hidden="true"><path d="M1.5 1.5 7 7l-5.5 5.5" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    ?>
        <section class="home-rw home-wrap home-reveal<?= $b['last'] ? ' is-last' : '' ?>" aria-labelledby="homeRewindTitle" data-home-rw>
            <div class="home-rw__copy">
                <p class="home-rw__top">
                    <span class="home-rw__tag"><?= $h($b['tag']) ?></span>
                    <span class="home-rw__tc" aria-hidden="true"><i></i><span data-home-rw-tc>00:00:00:00</span></span>
                </p>
                <h2 class="home-rw__title" id="homeRewindTitle"><?= $h($b['title']) ?></h2>
                <p class="home-rw__lead"><?= $h($b['lead']) ?></p>
                <div class="home-rw__actions">
                    <a class="home-btn home-rw__cta" href="<?= $h($b['href']) ?>"><span><?= $h($b['cta']) ?></span><?= $arrow ?></a>
                    <p class="home-rw__when"><strong><?= $h($b['closes']) ?></strong><?php if ($b['open'] !== ''): ?><span><?= $h($b['open']) ?></span><?php endif; ?></p>
                </div>
            </div>

            <?php /* Quattro card finte, a forme: ricordano i modelli della card
                     finale senza dati veri. Solo decorazione. */ ?>
            <div class="home-rw__deck" aria-hidden="true">
                <span class="home-rw__card home-rw__card--mf" style="--i: 0"><b></b><i></i><i></i><em></em><em></em><em></em></span>
                <span class="home-rw__card home-rw__card--tk" style="--i: 1"><b></b><i></i><i></i><s></s><u></u></span>
                <span class="home-rw__card home-rw__card--rc" style="--i: 2"><b></b><i></i><i></i><i></i><i></i><i></i><u></u></span>
                <span class="home-rw__card home-rw__card--t5" style="--i: 3"><b></b><i></i><i></i><i></i><i></i><i></i></span>
            </div>
        </section>
    <?php
}
