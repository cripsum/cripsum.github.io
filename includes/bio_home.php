<?php
declare(strict_types=1);

/**
 * bio.cripsum.com per chi non e' dentro (bio/index.php): il nome da prendere,
 * le pagine vere della community sul computer e sul telefono, una scheda da
 * provare, cosa ci si puo' mettere, gratis e Premium, le domande.
 *
 * Le pagine mostrate sono quelle della vetrina dello staff, completate dalle
 * piu' viste; i numeri vengono dal database. Stile in assets/bio/home.css,
 * comportamenti in assets/bio/home.js; il nome lo controlla assets/bio/bio.js.
 */

require_once __DIR__ . '/bio_pages.php';
require_once __DIR__ . '/premium_copy.php';

/** Quante pagine si scelgono sotto lo schermo grande. */
const BIO_HOME_STAGE = 5;
/** Quante schede nella sezione della community. */
const BIO_HOME_CARDS = 4;

/** Pagine pubbliche, visite contate, link pubblicati, pagine con la musica: i numeri veri di oggi. */
function bio_home_numbers(mysqli $mysqli): array
{
    $one = static function (string $sql) use ($mysqli): int {
        try {
            $result = $mysqli->query($sql);

            return (int)($result ? ($result->fetch_row()[0] ?? 0) : 0);
        } catch (Throwable $e) {
            return 0;
        }
    };

    return [
        'pages' => $one("SELECT COUNT(*) FROM utenti WHERE isBannato = 0 AND profile_visibility = 'public'"),
        'views' => $one('SELECT COALESCE(SUM(profile_views), 0) FROM utenti WHERE isBannato = 0'),
        'links' => $one('SELECT COUNT(*) FROM utenti_links') + $one('SELECT COUNT(*) FROM utenti_social'),
        'songs' => $one("SELECT COUNT(*) FROM utenti WHERE isBannato = 0 AND (profile_music_url <> '' OR profile_music_mime <> '')"),
    ];
}

/** Il campo del nome, in alto e in fondo. Senza JavaScript controlla bio/prendi.php. */
function bio_render_claim(string $lang, string $typed, ?array $typedState): void
{
    $t = static fn(string $key): string => bio_t($key, $lang);
    $host = (string)parse_url(cripsum_bio_url(), PHP_URL_HOST);
    ?>
    <div class="bh-claim-box" data-bh-claim-box>
        <form class="bh-claim" action="/prendi" method="get" data-bh-claim>
            <label class="bh-claim__field">
                <span><?= bio_h($host) ?>/</span>
                <input type="text" name="nome" value="<?= bio_h($typed) ?>" placeholder="<?= bio_h($t('claim_ph')) ?>" aria-label="<?= bio_h($t('claim_label')) ?>"
                    maxlength="20" spellcheck="false" autocomplete="off" autocapitalize="off" required data-bh-claim-input>
            </label>
            <button type="submit" class="nx-btn nx-btn--primary" data-bh-claim-submit><?= bio_h($t('claim_btn')) ?></button>
        </form>
        <p class="bh-claim__state" data-bh-claim-state aria-live="polite">
            <?php if ($typedState): ?>
                <?php $ok = $typedState['state'] === 'free'; ?>
                <i class="bh-dot<?= $ok ? '' : ' bh-dot--no' ?>" aria-hidden="true"></i>
                <span>
                    <?php if ($typedState['state'] === 'invalid'): ?>
                        <?= bio_h($t('name_invalid')) ?>
                    <?php else: ?>
                        <?= sprintf(bio_h($t('name_' . $typedState['state'])), '<b>' . bio_h($typed) . '</b>') ?>
                        <?php if ($typedState['state'] === 'taken'): ?>
                            <a href="<?= bio_h($typedState['url']) ?>"><?= bio_h($t('name_taken_link')) ?></a>
                        <?php endif; ?>
                    <?php endif; ?>
                </span>
            <?php endif; ?>
        </p>
    </div>
    <?php
}

function bio_render_home(mysqli $mysqli, string $lang): void
{
    $it = $lang === 'it';
    $t = static fn(string $key): string => bio_t($key, $lang);
    $tt = static fn(string $itText, string $enText): string => bio_h($it ? $itText : $enText);
    $host = (string)parse_url(cripsum_bio_url(), PHP_URL_HOST);

    // La vetrina dello staff nel suo ordine, poi le piu' viste.
    $vetrina = bio_showcase($mysqli);
    $pages = $vetrina['picks'];
    $fromStaff = $pages !== [];
    if (count($pages) < BIO_HOME_STAGE) {
        [$popular] = bio_explore_cards($mysqli, 'viste', '', 0, 1, BIO_HOME_STAGE + count($pages));
        $shown = array_map(static fn(array $row): int => (int)$row['id'], $pages);
        foreach ($popular as $row) {
            if (count($pages) < BIO_HOME_STAGE && !in_array((int)$row['id'], $shown, true)) {
                $pages[] = $row;
            }
        }
    }
    $cards = array_slice($pages, 0, BIO_HOME_CARDS);
    // Sullo schermo grande parte la pagina scelta dallo staff.
    $stage = array_slice($pages, 0, BIO_HOME_STAGE);
    usort($stage, static fn(array $a, array $b): int => ((int)$b['id'] === $vetrina['hero_id']) <=> ((int)$a['id'] === $vetrina['hero_id']));

    // Senza JavaScript il nome si controlla qui (bio/prendi.php rimanda con ?nome=).
    $typed = trim((string)($_GET['nome'] ?? ''));
    $typedState = $typed !== '' ? bio_name_state($mysqli, $typed) : null;
    $numbers = bio_home_numbers($mysqli);
    $premium = cripsum_premium_copy($lang);
    $num = static fn(int $n): string => $it ? number_format($n, 0, ',', '.') : number_format($n);
    ?>
    <section class="bo-hero">
        <h1><?= bio_h($t('hero_1')) ?> <span><?= bio_h($t('hero_2')) ?></span></h1>
        <?php bio_render_claim($lang, $typed, $typedState); ?>
        <p class="bo-hero__alt">
            <?php if (count($stage) >= 3): ?>
                <span class="bo-faces" aria-hidden="true"><?php foreach (array_slice($stage, 0, 4) as $row): ?><img src="<?= bio_h(profile_avatar_url($row, 64)) ?>" alt="" width="28" height="28"><?php endforeach; ?></span>
                <span><?= sprintf($tt('%s pagine già aperte', '%s pages already open'), '<b>' . $num($numbers['pages']) . '</b>') ?></span>
            <?php endif; ?>
            <span><?= bio_h($t('have_account')) ?> <a href="/accedi?return=%2F"><?= bio_h($t('sign_in')) ?></a></span>
        </p>
    </section>

    <?php if ($stage): ?>
        <?php $first = rawurlencode(cripsum_bio_profile_name($stage[0])); ?>
        <section class="bo-stage" data-bo-stage aria-label="<?= $tt('Pagine vere della community', 'Real pages from the community') ?>">
            <div class="bo-stage__view">
                <div class="bo-window">
                    <div class="bo-window__bar" aria-hidden="true"><i></i><i></i><i></i><span data-bo-url><?= bio_h($host) ?>/<b data-bo-word><?= bio_h(rawurldecode($first)) ?></b></span></div>
                    <div class="bo-window__screen" data-bo-screen="1280">
                        <iframe class="is-front" title="<?= $tt('La pagina su un computer', 'The page on a computer') ?>" tabindex="-1" aria-hidden="true" allow="autoplay 'none'"></iframe>
                    </div>
                </div>
                <div class="bh-phone"><div class="bh-phone__screen" data-bh-screen>
                    <iframe class="is-front" src="/<?= bio_h($first) ?>?preview_mode=1" title="<?= $tt('La pagina sul telefono', 'The page on a phone') ?>" tabindex="-1" aria-hidden="true" allow="autoplay 'none'"></iframe>
                </div></div>
            </div>
            <div class="bo-stage__pick">
                <?php foreach ($stage as $i => $row): ?>
                    <?php $name = cripsum_bio_profile_name($row); $acc = bio_color($row['accent_color'] ?? null); ?>
                    <button type="button" class="bo-face<?= $i === 0 ? ' is-on' : '' ?>"<?= $acc ? ' style="--acc:' . bio_h($acc) . '"' : '' ?> aria-pressed="<?= $i === 0 ? 'true' : 'false' ?>" data-bo-page="<?= bio_h(rawurlencode($name)) ?>">
                        <img src="<?= bio_h(profile_avatar_url($row, 128)) ?>" alt="" width="40" height="40"><span><?= bio_h($name) ?></span>
                    </button>
                <?php endforeach; ?>
                <?php if (count($stage) > 1): ?>
                    <button type="button" class="bo-auto" hidden data-bo-auto data-stop="<?= $tt('Ferma il giro delle pagine', 'Stop cycling through pages') ?>" data-go="<?= $tt('Fai girare le pagine', 'Cycle through pages') ?>"><i class="fa-solid fa-pause" aria-hidden="true"></i></button>
                <?php endif; ?>
                <a class="bh-more" href="/<?= bio_h($first) ?>" data-bo-open><?= $tt('Aprila', 'Open it') ?><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            </div>
        </section>
    <?php endif; ?>

    <dl class="bo-numbers" data-bo-reveal>
        <?php foreach ([['views', $tt('visite contate', 'views counted')], ['links', $tt('link pubblicati', 'links published')], ['songs', $tt('pagine con una canzone', 'pages with a song')]] as [$key, $label]): ?>
            <?php if ($numbers[$key] > 0): ?>
                <div><dt><?= $label ?></dt><dd data-bo-count="<?= $numbers[$key] ?>"><?= $num($numbers[$key]) ?></dd></div>
            <?php endif; ?>
        <?php endforeach; ?>
    </dl>

    <section class="bo-sec bo-try" data-bo-try>
        <div class="bo-try__side" data-bo-reveal>
            <h2><?= $tt('Provala adesso', 'Try it now') ?></h2>
            <div class="bo-field">
                <label for="bo-name"><?= $tt('Il tuo nome', 'Your name') ?></label>
                <input class="nx-input" id="bo-name" type="text" maxlength="20" autocomplete="off" spellcheck="false" placeholder="<?= bio_h($t('claim_ph')) ?>" data-bo-name>
            </div>
            <div class="bo-field" role="group" aria-labelledby="bo-l-color">
                <span id="bo-l-color"><?= $tt('Colore', 'Colour') ?></span>
                <div class="bo-colors">
                    <?php foreach (['#ff5ca8' => $tt('Rosa', 'Pink'), '#ff7a45' => $tt('Arancio', 'Orange'), '#ffd24a' => $tt('Giallo', 'Yellow'), '#3ddc84' => $tt('Verde', 'Green'), '#38bdf8' => $tt('Azzurro', 'Sky blue'), '#f5f5f7' => $tt('Bianco', 'White')] as $hex => $label): ?>
                        <button type="button" style="--c:<?= $hex ?>" aria-label="<?= $label ?>" aria-pressed="<?= $hex === '#ff5ca8' ? 'true' : 'false' ?>" data-bo-set="color" data-value="<?= $hex ?>"></button>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php foreach ([
                ['bg', $tt('Sfondo', 'Background'), ['neve' => $tt('Neve', 'Snow'), 'stelle' => $tt('Stelle', 'Stars'), 'pioggia' => $tt('Pioggia', 'Rain'), 'niente' => $tt('Niente', 'None')]],
                ['name', $tt('Nome', 'Name'), ['sfumato' => $tt('Sfumato', 'Gradient'), 'acceso' => $tt('Acceso', 'Lit'), 'macchina' => $tt('Scritto', 'Typed'), 'normale' => $tt('Normale', 'Plain')]],
                ['shape', $tt('Foto', 'Photo'), ['tonda' => $tt('Tonda', 'Round'), 'esagono' => $tt('Esagono', 'Hexagon'), 'quadra' => $tt('Quadrata', 'Square')]],
            ] as [$key, $label, $options]): ?>
                <div class="bo-field" role="group" aria-label="<?= $label ?>">
                    <span><?= $label ?></span>
                    <div class="bo-opts">
                        <?php foreach ($options as $value => $text): ?>
                            <button type="button" class="nx-tab<?= $value === array_key_first($options) ? ' is-active' : '' ?>" aria-pressed="<?= $value === array_key_first($options) ? 'true' : 'false' ?>" data-bo-set="<?= $key ?>" data-value="<?= $value ?>"><?= $text ?></button>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="bo-demo" data-bo-demo data-bg="neve" data-name="sfumato" data-shape="tonda" data-bo-reveal>
            <canvas aria-hidden="true"></canvas>
            <div class="bo-demo__card">
                <span class="bo-demo__cover" aria-hidden="true"></span>
                <span class="bo-demo__pfp"><img src="/img/bocchi.jpg" alt="" loading="lazy"></span>
                <strong class="bo-demo__name" data-bo-out="name"><?= bio_h($t('claim_ph')) ?></strong>
                <span class="bo-demo__url"><?= bio_h($host) ?>/<b data-bo-out="url"><?= bio_h($t('claim_ph')) ?></b></span>
                <span class="bo-demo__socials" aria-hidden="true"><i class="fa-brands fa-tiktok"></i><i class="fa-brands fa-instagram"></i><i class="fa-brands fa-youtube"></i><i class="fa-brands fa-discord"></i></span>
                <button type="button" class="bo-demo__player" data-bo-play aria-pressed="false" aria-label="<?= $tt('Prova il player', 'Try the player') ?>">
                    <span class="bo-demo__disc" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
                    <span class="bo-demo__song"><b><?= $tt('La tua canzone', 'Your song') ?></b><span class="bo-demo__bar"><i></i></span></span>
                    <i class="fa-solid fa-play" aria-hidden="true"></i>
                </button>
                <span class="bo-demo__link" aria-hidden="true"><i class="fa-solid fa-link"></i><?= $tt('Un tuo link', 'One of your links') ?><i class="fa-solid fa-arrow-right"></i></span>
            </div>
            <a class="nx-btn nx-btn--primary" href="/prendi" data-bo-take data-host="<?= bio_h($host) ?>" hidden><?= $tt('Prendi', 'Take') ?> <b></b></a>
        </div>
    </section>

    <section class="bo-sec">
        <h2 data-bo-reveal><?= bio_h($t('features')) ?></h2>
        <ul class="bo-bento">
            <li class="bo-tile bo-tile--wide" data-bo-reveal>
                <div class="bo-art bo-art--discord" aria-hidden="true">
                    <img src="/img/bocchi.jpg" alt="" loading="lazy"><i></i>
                    <div><b>bocchi</b><span><?= $tt('Ascolta Spotify', 'Listening to Spotify') ?></span><em><u></u></em></div>
                </div>
                <h3>Discord</h3><p><?= $tt('Stato, gioco e canzone di adesso, e il tuo server col tasto per entrare.', 'Your status, game and song right now, and your server with a join button.') ?></p>
            </li>
            <li class="bo-tile" data-bo-reveal>
                <div class="bo-art bo-art--badges" aria-hidden="true">
                    <?php foreach (['primo-pull', 'fenice', 'quadrifoglio', 'mecenate', 'cometa', 'fortuna'] as $badge): ?><img src="/img/shopgodos/badge-<?= $badge ?>.svg" alt="" loading="lazy"><?php endforeach; ?>
                </div>
                <h3><?= $tt('Badge', 'Badges') ?></h3><p><?= $tt('Quelli che hai preso su Cripsum, nell\'ordine che vuoi.', 'The ones you earned on Cripsum, in the order you want.') ?></p>
            </li>
            <li class="bo-tile" data-bo-reveal>
                <div class="bo-art bo-art--fav" aria-hidden="true">
                    <img src="/img/bocchi.jpg" alt="" loading="lazy"><img src="/img/Marin_Kitagawa.jpg" alt="" loading="lazy"><img src="/img/anime.jpg" alt="" loading="lazy">
                </div>
                <h3><?= $tt('Anime, giochi, musica', 'Anime, games, music') ?></h3><p><?= $tt('Li cerchi per nome: copertina e informazioni arrivano da sole.', 'Search by name: cover and details fill in by themselves.') ?></p>
            </li>
            <li class="bo-tile bo-tile--wide" data-bo-reveal>
                <div class="bo-art bo-art--stats" aria-hidden="true">
                    <svg viewBox="0 0 400 110" preserveAspectRatio="none"><polygon points="0,110 0,84 45,76 90,82 135,58 180,64 225,40 270,48 315,22 360,30 400,12 400,110"/><polyline points="0,84 45,76 90,82 135,58 180,64 225,40 270,48 315,22 360,30 400,12"/></svg>
                    <span><?= $tt('esempio', 'example') ?></span>
                </div>
                <h3><?= $tt('Statistiche', 'Statistics') ?></h3><p><?= $tt('Quante persone passano, da dove arrivano e quali link cliccano.', 'How many people come by, where from, and which links they click.') ?></p>
            </li>
            <li class="bo-tile bo-tile--wide" data-bo-reveal>
                <div class="bo-art bo-art--blocks" aria-hidden="true">
                    <b><?= $tt('IN ARRIVO', 'COMING UP') ?></b>
                    <div data-bo-clock><span><u>12</u><?= $tt('giorni', 'days') ?></span><span><u>07</u><?= $tt('ore', 'hours') ?></span><span><u>45</u>min</span><span><u>20</u>sec</span></div>
                    <i><?= $tt('Avvisami', 'Remind me') ?></i>
                </div>
                <h3><?= $tt('Blocchi su misura', 'Custom blocks') ?></h3><p><?= $tt('Testi, immagini, contatori e pulsanti, messi dove vuoi.', 'Text, images, countdowns and buttons, wherever you want.') ?></p>
            </li>
            <li class="bo-tile" data-bo-reveal>
                <div class="bo-art bo-art--links" aria-hidden="true">
                    <span><i class="fa-brands fa-tiktok"></i>TikTok</span><span><i class="fa-brands fa-twitch"></i>Twitch</span><span><i class="fa-brands fa-steam"></i>Steam</span>
                </div>
                <h3><?= $tt('Link e social', 'Links and socials') ?></h3><p><?= $tt('Tutti i tuoi posti dietro un indirizzo solo.', 'All your places behind a single address.') ?></p>
            </li>
        </ul>
    </section>

    <?php if ($cards): ?>
        <section class="bo-sec">
            <header class="bh-sec__head" data-bo-reveal>
                <h2><?= bio_h($t($fromStaff ? 'showcase' : 'from_community')) ?></h2>
                <a class="bh-more" href="/esplora"><?= bio_h($t('explore_all')) ?><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            </header>
            <ul class="bh-cards" data-bo-reveal>
                <?php foreach ($cards as $row) { bio_render_card($row, false, $lang); } ?>
            </ul>
        </section>
    <?php endif; ?>

    <section class="bo-sec bo-plans" data-bo-reveal>
        <h2><?= $tt('Gratis o Premium', 'Free or Premium') ?></h2>
        <table>
            <thead><tr>
                <td></td>
                <th scope="col"><?= $tt('Gratis', 'Free') ?><small>€0</small></th>
                <th scope="col"><span><img src="/img/premium.svg" alt="" width="18" height="18">Premium</span><small><?= bio_h($premium['price']) ?></small></th>
            </tr></thead>
            <tbody>
                <?php foreach (cripsum_premium_compare($lang) as [$label, $free, $prem]): ?>
                    <tr>
                        <th scope="row"><?= bio_h($label) ?></th>
                        <?php foreach ([$free, $prem] as $value): ?>
                            <td><?php if ($value === true): ?><i class="fa-solid fa-check" role="img" aria-label="<?= $tt('Sì', 'Yes') ?>"></i><?php elseif ($value === false): ?><i class="fa-solid fa-minus" role="img" aria-label="No"></i><?php else: ?><?= bio_h($value) ?><?php endif; ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <div class="bo-plans__go">
            <a class="nx-btn nx-btn--soft" href="#bo-take" data-bo-focus><?= $tt('Comincia', 'Start') ?></a>
            <a class="nx-btn nx-btn--primary" href="<?= bio_h(cripsum_main_url($lang . '/checkout-premium')) ?>"><?= $tt('Passa a Premium', 'Go Premium') ?></a>
        </div>
    </section>

    <section class="bo-sec bo-faq" data-bo-reveal>
        <h2><?= $tt('Domande', 'Questions') ?></h2>
        <div>
            <?php foreach ([
                [$tt('Quanto costa?', 'How much is it?'), $tt('Niente: la pagina è gratis e resta gratis. Premium alza i limiti e si paga una volta sola, senza abbonamento.', 'Nothing: the page is free and stays free. Premium raises the limits and is paid once, no subscription.')],
                [$tt('Posso cambiare indirizzo?', 'Can I change my address?'), $tt('Sì, quando vuoi, dalle impostazioni dell\'editor. Il nome nuovo deve essere libero.', 'Yes, whenever you want, from the editor settings. The new name has to be free.')],
                [$tt('Chi può vedere la mia pagina?', 'Who can see my page?'), $tt('Decidi tu: tutti, solo chi è registrato, solo i tuoi amici, o nessuno finché non è pronta.', 'You decide: everyone, members only, friends only, or nobody until it is ready.')],
                [$tt('Come si contano le visite?', 'How are views counted?'), $tt('Una persona vale una visita al giorno, anche se ricarica. Le tue non si contano, e non salviamo l\'indirizzo IP di nessuno.', 'One person is one view a day, even if they reload. Yours are not counted, and we never store anyone\'s IP address.')],
                [$tt('Posso farla dal telefono?', 'Can I make it on my phone?'), $tt('Sì, l\'editor funziona anche dal telefono, con la stessa anteprima dal vivo.', 'Yes, the editor works on phones too, with the same live preview.')],
            ] as [$question, $answer]): ?>
                <details name="bo-faq"><summary><?= $question ?><i class="fa-solid fa-plus" aria-hidden="true"></i></summary><p><?= $answer ?></p></details>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="bo-sec bo-end" id="bo-take" data-bo-reveal>
        <h2><?= $tt('Prendi il tuo nome prima di qualcun altro.', 'Take your name before someone else does.') ?></h2>
        <?php bio_render_claim($lang, '', null); ?>
    </section>
    <?php
}
