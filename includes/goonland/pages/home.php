<?php
/**
 * Cripsum™ — GoonLand 2.0: Home (unica per IT ed EN).
 */

require_once __DIR__ . '/../bootstrap.php';

$glLang = gl_lang($glLang ?? null);
$glEn = $glLang === 'en';
$glUserId = gl_require_access($mysqli, false, $glLang);

$myClicks = 0;
$myArenaRuns = 0;
if ($st = $mysqli->prepare('SELECT COALESCE(clickgoon, 0) FROM utenti WHERE id = ? LIMIT 1')) {
    $st->bind_param('i', $glUserId);
    $st->execute();
    $myClicks = (int)($st->get_result()->fetch_row()[0] ?? 0);
    $st->close();
}
if (gl_table_exists($mysqli, 'goonland_arena_runs') && ($st2 = $mysqli->prepare('SELECT COUNT(*) FROM goonland_arena_runs WHERE utente_id = ?'))) {
    $st2->bind_param('i', $glUserId);
    $st2->execute();
    $myArenaRuns = (int)($st2->get_result()->fetch_row()[0] ?? 0);
    $st2->close();
}

$S = $glEn ? [
    'title' => 'GoonLand',
    'hero_p' => 'Created by Zakator and Cripsum: a playful, bold and visually curated 18+ playground with fast multi-source generators, real character brackets and interactive quizzes.',
    'back' => 'Back to Cripsum',
    'clicks_lbl' => 'Generator clicks',
    'arena_lbl' => 'Arena tournaments',
    'new_badge' => 'NEW',
    'cards' => [
        ['href' => 'goon-generator', 'icon' => 'fa-wand-magic-sparkles', 'title' => 'Goon Generator', 'desc' => 'Instant SFW & NSFW anime artwork from multiple live sources, session filmstrip history, direct download and Top Gooners.', 'cta' => 'Open Generator', 'badge' => ''],
        ['href' => 'anime-girl-quiz', 'icon' => 'fa-heart-pulse', 'title' => 'Waifu Quiz', 'desc' => '10-question personality & aesthetic test with 5-axis compatibility breakdown and accurate multi-tag artwork matching.', 'cta' => 'Take the Quiz', 'badge' => ''],
        ['href' => 'smash-or-pass', 'icon' => 'fa-fire', 'title' => 'Smash or Pass', 'desc' => 'Zero-lag swipe stack with verified Anime characters, Cripsum’s 263 characters, NSFW modes, Undo and live community percentages.', 'cta' => 'Start Swiping', 'badge' => ''],
        ['href' => 'waifu-arena', 'icon' => 'fa-trophy', 'title' => 'Waifu Arena', 'desc' => '8 or 16-contestant 1v1 elimination bracket across Anime, Cripsum characters or NSFW, with a live community Champions leaderboard.', 'cta' => 'Enter the Arena', 'badge' => 'NEW'],
    ],
    'lore1_k' => 'What is GoonLand?',
    'lore1_h' => 'A small digital universe.',
    'lore1_p' => 'GoonLand is a side-project by Zakator and Cripsum built to entertain, poke fun at internet culture and deliver smooth, curated interactive experiences without clutter.',
    'lore2_k' => 'GoonLand 2.0',
    'lore2_h' => 'Rebuilt for speed and accuracy.',
    'lore2_p' => 'Every section now runs on a resilient multi-provider engine with instant card pre-fetching, accurate multi-tag quiz matching, Cripsum character pools and full Shop Godos cosmetics support.',
] : [
    'title' => 'GoonLand',
    'hero_p' => 'Ideato da Zakator e Cripsum: uno spazio 18+ giocoso, provocatorio e curato nei dettagli con generatore multi-fonte, quiz di compatibilità, swipe istantaneo e tornei 1v1.',
    'back' => 'Torna al sito',
    'clicks_lbl' => 'Click Generator',
    'arena_lbl' => 'Tornei Arena',
    'new_badge' => 'NOVITÀ',
    'cards' => [
        ['href' => 'goon-generator', 'icon' => 'fa-wand-magic-sparkles', 'title' => 'Goon Generator', 'desc' => 'Generazione istantanea SFW e NSFW da più fonti live affidabili, cronologia sessione, download diretto e Top Gooners con cosmetici.', 'cta' => 'Apri il Generator', 'badge' => ''],
        ['href' => 'anime-girl-quiz', 'icon' => 'fa-heart-pulse', 'title' => 'Waifu Quiz', 'desc' => 'Test a 10 domande con analisi su 5 tratti, matching multi-tag preciso, cambio posa istantaneo e condivisione in Chat Globale.', 'cta' => 'Fai il Quiz', 'badge' => ''],
        ['href' => 'smash-or-pass', 'icon' => 'fa-fire', 'title' => 'Smash or Pass', 'desc' => 'Swipe a 60fps senza attese con personaggi Anime verificati, i 263 personaggi di Cripsum, modalità NSFW, Annulla e percentuali community.', 'cta' => 'Inizia a swipare', 'badge' => ''],
        ['href' => 'waifu-arena', 'icon' => 'fa-trophy', 'title' => 'Waifu Arena', 'desc' => 'Torneo 1v1 a eliminazione diretta da 8 o 16 sfidanti (Anime, Cripsum o NSFW) con incoronazione e classifica community.', 'cta' => 'Entra nell\'Arena', 'badge' => 'NOVITÀ'],
    ],
    'lore1_k' => 'Cos’è GoonLand?',
    'lore1_h' => 'Un piccolo universo digitale.',
    'lore1_p' => 'GoonLand nasce dalla volontà di Zakator e Cripsum di creare un angolo provocatorio, ironico e visivamente curato dedicato ai giochi interattivi e alla cultura anime/web.',
    'lore2_k' => 'GoonLand 2.0',
    'lore2_h' => 'Rifatto da zero per velocità e precisione.',
    'lore2_p' => 'Tutte le sezioni usano ora un motore multi-provider affidabile con pre-caricamento istantaneo, matching multi-tag reale nel Quiz, modalità Personaggi Cripsum e cosmetici Shop Godos.',
];
?>
<!DOCTYPE html>
<html lang="<?= $glLang ?>"<?= cripsum_theme_html_attr() ?>>
<head>
    <?php include __DIR__ . '/../../head-import.php'; ?>
    <title>GoonLand™ - Home</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <link rel="stylesheet" href="<?= gl_h(gl_asset('/assets/goonland/goonland.css')) ?>">
    <?php cripsum_theme_head(); ?>
</head>
<body class="gl2-body" data-gl-lang="<?= $glLang ?>">
    <?php include __DIR__ . '/../../navbar-goonland.php'; ?>

    <main class="gl2-page">
        <section class="gl2-hero-card">
            <div>
                <span class="gl2-kicker"><i class="fa-solid fa-heart"></i> GoonLand 2.0</span>
                <div class="gl2-hero">
                    <div>
                        <h1><?= gl_h($S['title']) ?></h1>
                        <p><?= gl_h($S['hero_p']) ?></p>
                    </div>
                </div>
                <div class="gl2-home-stats">
                    <span class="gl2-stat-chip"><i class="fa-solid fa-wand-magic-sparkles"></i> <b><?= number_format($myClicks, 0, ',', '.') ?></b> <?= gl_h($S['clicks_lbl']) ?></span>
                    <span class="gl2-stat-chip"><i class="fa-solid fa-trophy"></i> <b><?= $myArenaRuns ?></b> <?= gl_h($S['arena_lbl']) ?></span>
                </div>
                <div class="gl2-actions">
                    <a class="gl2-btn gl2-btn--pink" href="/<?= $glLang ?>/goonland/waifu-arena"><i class="fa-solid fa-trophy"></i> Waifu Arena</a>
                    <a class="gl2-btn" href="/<?= $glLang ?>/goonland/smash-or-pass"><i class="fa-solid fa-fire"></i> Smash or Pass</a>
                    <a class="gl2-btn gl2-btn--ghost" href="/<?= $glLang ?>/home"><i class="fa-solid fa-arrow-left"></i> <?= gl_h($S['back']) ?></a>
                </div>
            </div>
            <div class="gl2-hero-art">
                <img src="/img/raspberry-chan16gb.png" alt="GoonLand" onerror="this.src='/img/Susremaster.png'">
            </div>
        </section>

        <section class="gl2-hub-grid">
            <?php foreach ($S['cards'] as $card): ?>
                <a class="gl2-hub-card" href="/<?= $glLang ?>/goonland/<?= gl_h($card['href']) ?>">
                    <div class="gl2-hub-card__top">
                        <span class="gl2-hub-ico"><i class="fa-solid <?= gl_h($card['icon']) ?>"></i></span>
                        <?php if ($card['badge'] !== ''): ?>
                            <span class="gl2-hub-badge"><?= gl_h($card['badge']) ?></span>
                        <?php endif; ?>
                    </div>
                    <h2><?= gl_h($card['title']) ?></h2>
                    <p><?= gl_h($card['desc']) ?></p>
                    <span class="gl2-hub-go"><?= gl_h($card['cta']) ?> <i class="fa-solid fa-arrow-right"></i></span>
                </a>
            <?php endforeach; ?>
        </section>

        <section class="gl2-lore-grid">
            <article class="gl2-card">
                <span class="gl2-kicker"><?= gl_h($S['lore1_k']) ?></span>
                <h3><?= gl_h($S['lore1_h']) ?></h3>
                <p><?= gl_h($S['lore1_p']) ?></p>
            </article>
            <article class="gl2-card">
                <span class="gl2-kicker"><?= gl_h($S['lore2_k']) ?></span>
                <h3><?= gl_h($S['lore2_h']) ?></h3>
                <p><?= gl_h($S['lore2_p']) ?></p>
            </article>
        </section>
    </main>

    <?php include __DIR__ . '/../../' . ($glEn ? 'footer-en.php' : 'footer.php'); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <script>
        if (typeof window.unlockAchievement === 'function') {
            try { window.unlockAchievement(15); } catch {}
        }
    </script>
</body>
</html>
