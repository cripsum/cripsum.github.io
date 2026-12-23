<?php
declare(strict_types=1);

/**
 * Le statistiche di «La tua pagina» su bio.cripsum.com (bio/index.php).
 *
 * Le visite giorno per giorno stanno in user_daily_stats, che le ha da prima;
 * provenienza, dispositivi, paesi e clic in profile_stats_daily, dalla
 * migration 2026_12_28 (includes/profile_views.php). Una lettura sola per i
 * tre periodi: la pagina li stampa tutti e assets/bio/dash.js mostra quello
 * scelto, senza chiedere altro al server.
 */

require_once __DIR__ . '/bio_pages.php';
require_once __DIR__ . '/profile_views.php';

/** I periodi fra cui si sceglie; il primo che si vede e' BIO_STATS_START. */
const BIO_STATS_RANGES = [7, 30, 90];
const BIO_STATS_START = 30;
/** Righe per elenco: il resto si somma in «Altro». */
const BIO_STATS_ROWS = 6;

/** I siti da cui arriva la gente, col loro nome e la loro icona. */
const BIO_STATS_SITES = [
    'instagram.com' => ['Instagram', 'fa-brands fa-instagram'],
    'tiktok.com' => ['TikTok', 'fa-brands fa-tiktok'],
    'youtube.com' => ['YouTube', 'fa-brands fa-youtube'],
    'discord.com' => ['Discord', 'fa-brands fa-discord'],
    'x.com' => ['X', 'fa-brands fa-x-twitter'],
    'twitch.tv' => ['Twitch', 'fa-brands fa-twitch'],
    'telegram.org' => ['Telegram', 'fa-brands fa-telegram'],
    'facebook.com' => ['Facebook', 'fa-brands fa-facebook'],
    'snapchat.com' => ['Snapchat', 'fa-brands fa-snapchat'],
    'reddit.com' => ['Reddit', 'fa-brands fa-reddit-alien'],
    'pinterest.com' => ['Pinterest', 'fa-brands fa-pinterest'],
    'linkedin.com' => ['LinkedIn', 'fa-brands fa-linkedin'],
    'google.com' => ['Google', 'fa-brands fa-google'],
    'github.com' => ['GitHub', 'fa-brands fa-github'],
    'steamcommunity.com' => ['Steam', 'fa-brands fa-steam'],
    'open.spotify.com' => ['Spotify', 'fa-brands fa-spotify'],
    'spotify.com' => ['Spotify', 'fa-brands fa-spotify'],
    'whatsapp.com' => ['WhatsApp', 'fa-brands fa-whatsapp'],
    'wa.me' => ['WhatsApp', 'fa-brands fa-whatsapp'],
    'threads.net' => ['Threads', 'fa-brands fa-threads'],
    'bsky.app' => ['Bluesky', 'fa-brands fa-bluesky'],
    'soundcloud.com' => ['SoundCloud', 'fa-brands fa-soundcloud'],
    'gmail.com' => ['Gmail', 'fa-solid fa-envelope'],
    'cripsum.com' => ['Cripsum', 'fa-solid fa-house'],
    'bio.cripsum.com' => ['Esplora', 'fa-solid fa-compass'],
];

/** Un numero come si scrive nella lingua della pagina. */
function bio_num(float $value, string $lang, int $decimals = 0): string
{
    return $lang === 'it' ? number_format($value, $decimals, ',', '.') : number_format($value, $decimals, '.', ',');
}

/**
 * Tutto quello che serve ai tre periodi.
 *
 * @return array{state:string, days?:array<string,int>, rows?:list<array>, detail?:bool, since?:?string, links?:array<string,string>}
 */
function bio_stats_load(mysqli $mysqli, int $userId): array
{
    $longest = max(BIO_STATS_RANGES);
    // Il doppio dei giorni: serve anche il periodo di prima.
    $views = bio_owner_daily_views($mysqli, $userId, $longest * 2);
    if ($views['state'] !== 'ok') {
        return $views;
    }

    $data = $views + ['rows' => [], 'detail' => false, 'detail_since' => null, 'links' => []];
    try {
        if (!profile_views_ready($mysqli)) {
            return $data;
        }
        $from = array_key_first($views['days']);
        $stmt = $mysqli->prepare("SELECT day, kind, item, hits FROM profile_stats_daily WHERE profile_id = ? AND day >= ? AND kind <> 'view'");
        $stmt->bind_param('is', $userId, $from);
        $stmt->execute();
        $data['rows'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $stmt = $mysqli->prepare('SELECT MIN(day) FROM profile_stats_daily WHERE profile_id = ?');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $data['detail_since'] = $stmt->get_result()->fetch_row()[0] ?? null;
        $stmt->close();

        $data['detail'] = true;
        $data['links'] = profile_views_links($mysqli, $userId);
    } catch (Throwable $e) {
        error_log('[Bio] statistiche: ' . $e->getMessage());
    }

    return $data;
}

/** I numeri di un periodo: i suoi giorni, quelli di prima e gli elenchi. */
function bio_stats_range(array $data, int $days): array
{
    $now = array_slice($data['days'], -$days, null, true);
    $before = array_slice($data['days'], -$days * 2, $days, true);
    $first = array_key_first($now);
    $firstBefore = array_key_first($before);

    $lists = ['source' => [], 'device' => [], 'country' => [], 'link' => []];
    $clicksBefore = 0;
    foreach ($data['rows'] as $row) {
        $day = substr((string)$row['day'], 0, 10);
        $kind = (string)$row['kind'];
        $hits = (int)$row['hits'];
        if ($day >= $first && isset($lists[$kind])) {
            $item = (string)$row['item'];
            $lists[$kind][$item] = ($lists[$kind][$item] ?? 0) + $hits;
        } elseif ($kind === 'link' && $day >= $firstBefore && $day < $first) {
            $clicksBefore += $hits;
        }
    }
    foreach ($lists as &$list) {
        arsort($list);
    }
    unset($list);

    // Quanto si passa in media ogni giorno della settimana (1 = lunedi').
    $week = array_fill(1, 7, [0, 0]);
    foreach ($now as $day => $count) {
        $n = (int)date('N', (int)strtotime($day));
        $week[$n][0] += $count;
        $week[$n][1]++;
    }

    return [
        'days' => $now,
        'before' => $before,
        'views' => array_sum($now),
        'views_before' => array_sum($before),
        'clicks' => array_sum($lists['link']),
        'clicks_before' => $clicksBefore,
        'lists' => $lists,
        'week' => array_map(static fn(array $d): float => $d[1] > 0 ? $d[0] / $d[1] : 0.0, $week),
    ];
}

/** La cima della scala: un numero tondo e pari, cosi' anche la riga in mezzo e' intera. */
function bio_stats_top(int $max): int
{
    for ($power = 1; ; $power *= 10) {
        foreach ([1, 1.2, 1.6, 2, 3, 4, 5, 6, 8] as $step) {
            $top = $step * $power;
            if ($top >= $max && $top >= 4 && fmod($top, 2) === 0.0) {
                return (int)$top;
            }
        }
    }
}

/** «+12%» su quello di prima, o niente se prima non c'era nulla con cui confrontare. */
function bio_stats_delta(int $now, int $before, string $lang): string
{
    if ($before <= 0) {
        return '';
    }
    $pct = (int)round(($now - $before) / $before * 100);
    $class = $pct > 0 ? ' is-up' : ($pct < 0 ? ' is-down' : '');
    $icon = $pct > 0 ? 'fa-arrow-up' : ($pct < 0 ? 'fa-arrow-down' : 'fa-minus');

    return '<span class="bd-delta' . $class . '"><i class="fa-solid ' . $icon . '" aria-hidden="true"></i>' . bio_num(abs($pct), $lang) . '%</span>';
}

/** Il nome di un paese nella lingua della pagina; senza intl lo scrive dash.js. */
function bio_country_name(string $code, string $lang): string
{
    if (class_exists('Locale')) {
        $name = (string)Locale::getDisplayRegion('-' . $code, $lang);
        if ($name !== '' && $name !== $code) {
            return $name;
        }
    }

    return $code;
}

/** Nome, icona (o sigla) e riga piccola di una voce degli elenchi. */
function bio_stats_item(string $kind, string $item, array $links, string $lang): array
{
    $it = $lang === 'it';
    if ($item === 'other' || $item === '') {
        return ['name' => $it ? 'Altro' : 'Other', 'icon' => 'fa-solid fa-ellipsis'];
    }

    switch ($kind) {
        case 'source':
            if ($item === 'direct') {
                return ['name' => $it ? 'Diretto' : 'Direct', 'icon' => 'fa-solid fa-link'];
            }
            $site = BIO_STATS_SITES[$item] ?? null;

            return ['name' => $site[0] ?? $item, 'icon' => $site[1] ?? 'fa-solid fa-globe'];
        case 'device':
            return match ($item) {
                'phone' => ['name' => $it ? 'Telefono' : 'Phone', 'icon' => 'fa-solid fa-mobile-screen'],
                'tablet' => ['name' => 'Tablet', 'icon' => 'fa-solid fa-tablet-screen-button'],
                default => ['name' => 'Computer', 'icon' => 'fa-solid fa-desktop'],
            };
        case 'country':
            return ['name' => bio_country_name($item, $lang), 'code' => $item];
        default:
            $host = (string)strtok($item, '/');
            $name = $links[$item] ?? $item;

            return ['name' => $name, 'icon' => BIO_STATS_SITES[$host][1] ?? 'fa-solid fa-link', 'sub' => $name === $item ? '' : $host];
    }
}

/** Un elenco dal piu' grande: icona, nome, quanti, barra. */
function bio_render_stats_list(string $kind, array $list, array $links, string $lang, string $empty): void
{
    if (!$list) {
        ?><p class="bd-empty"><?= bio_h($empty) ?></p><?php
        return;
    }

    if (count($list) > BIO_STATS_ROWS) {
        $rest = ($list['other'] ?? 0);
        unset($list['other']);
        $shown = array_slice($list, 0, BIO_STATS_ROWS - 1, true);
        $list = $shown + ['other' => $rest + array_sum(array_slice($list, BIO_STATS_ROWS - 1))];
    }
    $total = array_sum($list);
    $max = max($list);
    ?>
    <ul class="bd-list">
        <?php foreach ($list as $item => $hits): ?>
            <?php $row = bio_stats_item($kind, (string)$item, $links, $lang); ?>
            <li>
                <span class="bd-list__ico" aria-hidden="true"><?php if (isset($row['code'])): ?><?= bio_h($row['code']) ?><?php else: ?><i class="<?= bio_h($row['icon']) ?>"></i><?php endif; ?></span>
                <span class="bd-list__name"><span<?= isset($row['code']) ? ' data-bd-country="' . bio_h($row['code']) . '"' : '' ?>><?= bio_h($row['name']) ?></span><?php if (!empty($row['sub'])): ?><small><?= bio_h($row['sub']) ?></small><?php endif; ?></span>
                <span class="bd-list__n"><?= bio_num($hits, $lang) ?><small><?= bio_num($hits / $total * 100, $lang) ?>%</small></span>
                <span class="bd-list__bar" aria-hidden="true"><span style="--w:<?= round($hits / $max * 100, 1) ?>%"></span></span>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php
}

/**
 * Le visite nel tempo: il periodo di adesso in chiaro, quello di prima in
 * grigio, sulla stessa scala. Il disegno e' un SVG tirato a misura; scale,
 * date e fumetto sono testo vero sopra. dash.js segue il puntatore e le frecce.
 */
function bio_render_stats_chart(array $range, int $days, string $lang): void
{
    $it = $lang === 'it';
    $now = array_values($range['days']);
    $before = array_values($range['before']);
    $dates = array_keys($range['days']);
    $datesBefore = array_keys($range['before']);
    $top = bio_stats_top(max(max($now), max($before)));
    $last = $days - 1;
    $hasBefore = $range['views_before'] > 0;

    $line = static function (array $values) use ($last, $top): string {
        $points = [];
        foreach ($values as $i => $n) {
            $points[] = round($i / $last * 1000, 2) . ',' . round(200 - $n / $top * 200, 2);
        }

        return implode(' ', $points);
    };
    $names = $it ? ['lun', 'mar', 'mer', 'gio', 'ven', 'sab', 'dom'] : ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $label = static function (string $day) use ($names, $lang): string {
        return $names[(int)date('N', (int)strtotime($day)) - 1] . ' ' . bio_short_date($day, $lang);
    };
    // Le date sotto: sei al massimo, l'ultima e' oggi.
    $step = $days <= 7 ? 1 : (int)ceil($last / 5);
    $ticks = [];
    for ($i = $last; $i >= 0; $i -= $step) {
        $ticks[] = $i;
    }
    $peak = (int)array_search(max($now), $now, true);
    $points = [];
    foreach ($now as $i => $n) {
        $points[] = [$n, $label($dates[$i]), $before[$i], $label($datesBefore[$i])];
    }
    $aria = $it
        ? sprintf('Visite al giorno negli ultimi %d giorni: %d in tutto, al massimo %d, %s.', $days, $range['views'], max($now), $label($dates[$peak]))
        : sprintf('Views per day in the last %d days: %d in total, at most %d, %s.', $days, $range['views'], max($now), $label($dates[$peak]));
    ?>
    <div class="bd-chart" tabindex="0" role="img" aria-label="<?= bio_h($aria) ?>" data-bd-chart="<?= bio_h((string)json_encode(['top' => $top, 'points' => $points, 'before' => $hasBefore], JSON_UNESCAPED_UNICODE)) ?>">
        <div class="bd-chart__scale" aria-hidden="true"><span><?= bio_num($top, $lang) ?></span><span><?= bio_num($top / 2, $lang) ?></span><span>0</span></div>
        <div class="bd-chart__plot">
            <svg viewBox="0 0 1000 200" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                <polygon class="bd-area" points="0,200 <?= $line($now) ?> 1000,200"/>
                <?php if ($hasBefore): ?><polyline class="bd-line bd-line--before" points="<?= $line($before) ?>"/><?php endif; ?>
                <polyline class="bd-line" points="<?= $line($now) ?>"/>
            </svg>
            <?php if ($range['views'] > 0): ?>
                <span class="bd-chart__peak" style="left:<?= round($peak / $last * 100, 2) ?>%;top:<?= round(100 - $now[$peak] / $top * 100, 2) ?>%" aria-hidden="true"><b><?= bio_num($now[$peak], $lang) ?></b></span>
            <?php else: ?>
                <p class="bd-chart__none"><?= bio_h($it ? 'Ancora nessuna visita in questi giorni.' : 'No views in these days yet.') ?></p>
            <?php endif; ?>
            <span class="bd-chart__cross" hidden></span><span class="bd-chart__dot" hidden></span>
            <div class="bd-tip" hidden><strong></strong><span></span><small></small></div>
        </div>
        <div class="bd-chart__days" aria-hidden="true">
            <?php foreach ($ticks as $i): ?>
                <span style="left:<?= round($i / $last * 100, 2) ?>%"><?= bio_h($i === $last ? bio_t('today', $lang) : ($days <= 7 ? $names[(int)date('N', (int)strtotime($dates[$i])) - 1] : bio_short_date($dates[$i], $lang))) ?></span>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
}

/** I giorni della settimana: quante visite in media. */
function bio_render_stats_week(array $week, string $lang): void
{
    $it = $lang === 'it';
    $short = $it ? ['L', 'M', 'M', 'G', 'V', 'S', 'D'] : ['M', 'T', 'W', 'T', 'F', 'S', 'S'];
    $long = $it ? ['Lunedì', 'Martedì', 'Mercoledì', 'Giovedì', 'Venerdì', 'Sabato', 'Domenica'] : ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    $max = max($week);
    if ($max <= 0) {
        ?><p class="bd-empty"><?= bio_h($it ? 'Ancora nessuna visita.' : 'No views yet.') ?></p><?php
        return;
    }
    $best = (int)array_search($max, $week, true);
    ?>
    <ol class="bd-week">
        <?php foreach ($week as $n => $mean): ?>
            <li class="<?= $n === $best ? 'is-best' : '' ?>" tabindex="0" aria-label="<?= bio_h($long[$n - 1] . ': ' . bio_num($mean, $lang, $mean < 10 ? 1 : 0)) ?>">
                <span class="bd-week__n" aria-hidden="true"><?= bio_num($mean, $lang, $mean < 10 ? 1 : 0) ?></span>
                <span class="bd-week__bar" aria-hidden="true"><span style="--h:<?= round($mean / $max * 100, 1) ?>%"></span></span>
                <span class="bd-week__d" aria-hidden="true"><?= $short[$n - 1] ?></span>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php
}

/** Un link per ogni social, con la provenienza dentro (?ref=, assets/js/profile-views.js). */
function bio_render_stats_share(string $pageUrl, string $lang): void
{
    $it = $lang === 'it';
    ?>
    <section class="bh-panel bd-share">
        <h3><?= bio_h($it ? 'Un link per ogni posto' : 'One link per place') ?></h3>
        <ul>
            <?php foreach ([['instagram', 'instagram.com'], ['tiktok', 'tiktok.com'], ['youtube', 'youtube.com'], ['discord', 'discord.com'], ['x', 'x.com'], ['twitch', 'twitch.tv']] as [$tag, $site]): ?>
                <li><button type="button" data-bh-copy="<?= bio_h($pageUrl . '?ref=' . $tag) ?>" aria-label="<?= bio_h(($it ? 'Copia il link per ' : 'Copy the link for ') . BIO_STATS_SITES[$site][0]) ?>">
                    <i class="<?= BIO_STATS_SITES[$site][1] ?>" aria-hidden="true"></i><span><?= bio_h(BIO_STATS_SITES[$site][0]) ?></span><i class="fa-regular fa-copy" aria-hidden="true"></i>
                </button></li>
            <?php endforeach; ?>
        </ul>
        <p class="bh-small"><?= bio_h($it ? 'Le app spesso non dicono da dove arriva chi apre un link. Con questi lo sai sempre.' : 'Apps often hide where a visit comes from. With these you always know.') ?></p>
    </section>
    <?php
}

/** Un periodo intero: numeri in alto, grafico, elenchi. */
function bio_render_stats_range(array $data, int $days, string $pageUrl, string $lang): void
{
    $it = $lang === 'it';
    $range = bio_stats_range($data, $days);
    // Provenienza e dispositivi si contano da quando c'e' il contatore nuovo: le visite di prima non li hanno.
    $none = $range['views'] > 0 ? ($it ? 'Si conta dalle prossime visite.' : 'Counted from the next views on.') : ($it ? 'Ancora nessuna visita.' : 'No views yet.');
    $mean = $range['views'] / $days;
    $rate = $range['views'] > 0 ? $range['clicks'] / $range['views'] * 100 : 0.0;
    $first = array_key_first($range['days']);
    $vs = $it ? sprintf('sui %d giorni prima', $days) : sprintf('on the %d days before', $days);
    ?>
    <dl class="bd-kpis<?= $data['detail'] ? '' : ' is-two' ?>">
        <div class="bd-kpi"><dt><?= bio_h($it ? 'Visite' : 'Views') ?></dt><dd><b data-bd-count="<?= $range['views'] ?>"><?= bio_num($range['views'], $lang) ?></b><?php if ($delta = bio_stats_delta($range['views'], $range['views_before'], $lang)): ?><span class="bd-kpi__vs" title="<?= bio_h($vs) ?>"><?= $delta ?><span class="bh-sr"> <?= bio_h($vs) ?></span></span><?php endif; ?></dd></div>
        <div class="bd-kpi"><dt><?= bio_h($it ? 'Visite al giorno' : 'Views per day') ?></dt><dd><b><?= bio_num($mean, $lang, $mean < 10 ? 1 : 0) ?></b></dd></div>
        <?php if ($data['detail']): ?>
            <div class="bd-kpi"><dt><?= bio_h($it ? 'Clic sui link' : 'Link clicks') ?></dt><dd><b data-bd-count="<?= $range['clicks'] ?>"><?= bio_num($range['clicks'], $lang) ?></b><?php if ($delta = bio_stats_delta($range['clicks'], $range['clicks_before'], $lang)): ?><span class="bd-kpi__vs" title="<?= bio_h($vs) ?>"><?= $delta ?><span class="bh-sr"> <?= bio_h($vs) ?></span></span><?php endif; ?></dd></div>
            <div class="bd-kpi"><dt><?= bio_h($it ? 'Clic ogni 100 visite' : 'Clicks per 100 views') ?></dt><dd><b><?= bio_num($rate, $lang, $rate > 0 && $rate < 10 ? 1 : 0) ?></b></dd></div>
        <?php endif; ?>
    </dl>

    <figure class="bh-panel bd-main">
        <figcaption class="bd-head">
            <h3><?= bio_h($it ? 'Visite al giorno' : 'Views per day') ?></h3>
            <?php if ($range['views_before'] > 0): ?>
                <span class="bd-key"><i></i><?= bio_h($it ? 'Adesso' : 'Now') ?></span>
                <span class="bd-key bd-key--before"><i></i><?= bio_h($it ? sprintf('%d giorni prima', $days) : sprintf('%d days before', $days)) ?></span>
            <?php endif; ?>
        </figcaption>
        <?php bio_render_stats_chart($range, $days, $lang); ?>
        <details class="bd-table">
            <summary><?= bio_h(bio_t('v_table', $lang)) ?></summary>
            <div><table class="nx-table">
                <thead><tr><th scope="col"><?= bio_h(bio_t('v_day', $lang)) ?></th><th scope="col"><?= bio_h($it ? 'Visite' : 'Views') ?></th></tr></thead>
                <tbody>
                    <?php foreach (array_reverse($range['days'], true) as $day => $count): ?>
                        <tr><td><?= bio_h(bio_short_date($day, $lang)) ?></td><td><?= bio_num($count, $lang) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table></div>
        </details>
    </figure>

    <?php if ($data['detail']): ?>
        <?php /* Due colonne indipendenti: gli elenchi hanno lunghezze diverse e non devono lasciare buchi. */ ?>
        <div class="bd-grid">
            <div>
                <section class="bh-panel">
                    <h3><?= bio_h($it ? 'Da dove arrivano' : 'Where they come from') ?></h3>
                    <?php bio_render_stats_list('source', $range['lists']['source'], [], $lang, $none); ?>
                </section>
                <section class="bh-panel">
                    <h3><?= bio_h($it ? 'Con cosa guardano' : 'What they use') ?></h3>
                    <?php bio_render_stats_list('device', $range['lists']['device'], [], $lang, $none); ?>
                </section>
                <?php if ($days > 7): ?>
                <section class="bh-panel">
                    <h3><?= bio_h($it ? 'Media per giorno della settimana' : 'Average by weekday') ?></h3>
                    <?php bio_render_stats_week($range['week'], $lang); ?>
                </section>
                <?php endif; ?>
            </div>
            <div>
                <section class="bh-panel">
                    <h3><?= bio_h($it ? 'Cosa cliccano' : 'What they click') ?></h3>
                    <?php bio_render_stats_list('link', $range['lists']['link'], $data['links'], $lang, $it ? 'Ancora nessun clic sui tuoi link.' : 'No clicks on your links yet.'); ?>
                </section>
                <section class="bh-panel">
                    <h3><?= bio_h($it ? 'Da che paese' : 'Countries') ?></h3>
                    <?php bio_render_stats_list('country', $range['lists']['country'], [], $lang, $it ? 'Ancora nessun paese.' : 'No countries yet.'); ?>
                </section>
                <?php if ($days > 7): ?>
                    <?php bio_render_stats_share($pageUrl, $lang); ?>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($days <= 7) { bio_render_stats_share($pageUrl, $lang); } ?>
    <?php elseif ($days > 7): ?>
        <section class="bh-panel">
            <h3><?= bio_h($it ? 'Media per giorno della settimana' : 'Average by weekday') ?></h3>
            <?php bio_render_stats_week($range['week'], $lang); ?>
        </section>
    <?php endif; ?>

    <?php if ($data['detail'] && $data['detail_since'] !== null && $data['detail_since'] > $first): ?>
        <p class="bh-small"><?= bio_h(sprintf($it ? 'Provenienza, dispositivi, paesi e clic si contano dal %s.' : 'Sources, devices, countries and clicks are counted since %s.', bio_short_date((string)$data['detail_since'], $lang))) ?></p>
    <?php elseif (!empty($data['since']) && $data['since'] > $first): ?>
        <p class="bh-small"><?= bio_h(sprintf(bio_t('v_since', $lang), bio_short_date((string)$data['since'], $lang))) ?></p>
    <?php endif;
}

/** Le statistiche: la scelta del periodo e i tre periodi. */
function bio_render_stats(array $data, string $pageUrl, string $lang): void
{
    if ($data['state'] === 'none') {
        return;
    }
    $it = $lang === 'it';
    ?>
    <section class="bd-stats" data-bd-stats>
        <header class="bd-stats__head">
            <h2><?= bio_h($it ? 'Statistiche' : 'Statistics') ?></h2>
            <?php if ($data['state'] === 'ok'): ?>
                <div class="nx-tabs" role="tablist" aria-label="<?= bio_h($it ? 'Periodo' : 'Period') ?>">
                    <?php foreach (BIO_STATS_RANGES as $days): ?>
                        <button type="button" class="nx-tab<?= $days === BIO_STATS_START ? ' is-active' : '' ?>" role="tab" id="bd-tab-<?= $days ?>" aria-controls="bd-range-<?= $days ?>" aria-selected="<?= $days === BIO_STATS_START ? 'true' : 'false' ?>"<?= $days === BIO_STATS_START ? '' : ' tabindex="-1"' ?> data-bd-range="<?= $days ?>"><?= bio_h(sprintf($it ? '%d giorni' : '%d days', $days)) ?></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </header>
        <?php if ($data['state'] === 'off'): ?>
            <div class="bh-panel"><p class="bh-small bd-off"><?= sprintf(bio_h(bio_t('v_off', $lang)), '<a href="' . bio_h(cripsum_main_url($lang . '/impostazioni')) . '">' . bio_h(bio_t('v_off_link', $lang)) . '</a>') ?></p></div>
        <?php else: ?>
            <?php foreach (BIO_STATS_RANGES as $days): ?>
                <div class="bd-range" role="tabpanel" id="bd-range-<?= $days ?>" aria-labelledby="bd-tab-<?= $days ?>"<?= $days === BIO_STATS_START ? '' : ' hidden' ?>>
                    <?php bio_render_stats_range($data, $days, $pageUrl, $lang); ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
    <?php
}
