<?php
/**
 * Homepage Organizzazione Team OHPY (/it/ohpy):
 * Testata pulita in linea con il tema Cripsum™, griglia delle divisioni/giochi,
 * ultimi risultati e palmarès globale. Zero card o pill superflue.
 *
 * Variabili: $esTeam, $esHubDivisions, $esHubStats, $esMatches, $esGlobalPalmares, $S.
 */

$esStateLabel = static fn(string $st) => match ($st) {
    'in_arrivo' => $S['division_soon'],
    'archiviata' => $S['division_archived'],
    'nascosta' => $S['division_hidden'],
    default => '',
};
?>
<main class="es-shell es-hub" id="es-main" data-es-page="hub">
    <section class="es-hero<?php echo $esTeam['cover'] !== '' ? ' has-cover' : ''; ?>" aria-labelledby="es-team-title">
        <?php if ($esTeam['cover'] !== ''): ?>
            <img class="es-hero__cover" src="<?php echo shop_h($esTeam['cover']); ?>" alt="" fetchpriority="high" decoding="async">
        <?php endif; ?>

        <div class="es-hero__content">
            <?php if ($esTeam['logo'] !== ''): ?>
                <img class="es-hero__logo" src="<?php echo shop_h($esTeam['logo']); ?>" alt="<?php echo shop_h('Logo ' . $esTeam['name']); ?>" width="96" height="96" decoding="async">
            <?php endif; ?>
            <h1 class="es-hero__title" id="es-team-title" tabindex="-1"><?php echo shop_h($esTeam['label']); ?></h1>
            <?php if ($esTeam['tagline'] !== ''): ?>
                <p class="es-hero__lead"><?php echo shop_h($esTeam['tagline']); ?></p>
            <?php endif; ?>
            <?php if ($esTeam['description'] !== ''): ?>
                <p class="es-hero__text"><?php echo shop_linkify($esTeam['description']); ?></p>
            <?php endif; ?>

            <?php if (($esTeam['link_url'] !== '' && $esTeam['link_text'] !== '') || $esTeam['socials']): ?>
                <div class="es-hero__actions">
                    <?php if ($esTeam['link_url'] !== '' && $esTeam['link_text'] !== ''): ?>
                        <?php $esExternal = (bool)preg_match('~^https?://~i', $esTeam['link_url']); ?>
                        <a class="es-btn es-btn--primary" href="<?php echo shop_h($esTeam['link_url']); ?>" <?php echo $esExternal ? 'target="_blank" rel="noopener"' : ''; ?>>
                            <?php if (stripos($esTeam['link_url'], 'discord') !== false): ?><i class="fa-brands fa-discord" aria-hidden="true"></i><?php endif; ?>
                            <?php echo shop_h($esTeam['link_text']); ?>
                        </a>
                    <?php endif; ?>
                    <?php foreach ($esTeam['socials'] as $esSocial): ?>
                        <a class="es-icon-btn" href="<?php echo shop_h($esSocial['url']); ?>" target="_blank" rel="noopener" title="<?php echo shop_h($esSocial['label']); ?>">
                            <i class="<?php echo shop_h($esSocial['icon']); ?>" aria-hidden="true"></i>
                            <span class="visually-hidden"><?php echo shop_h($esSocial['label']); ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($esHubStats['divisions'] > 0 || $esHubStats['players'] > 0): ?>
                <dl class="es-hub-kpis">
                    <div>
                        <dt><?php echo shop_h($S['kpi_divisions']); ?></dt>
                        <dd><?php echo (int)$esHubStats['divisions']; ?></dd>
                    </div>
                    <div>
                        <dt><?php echo shop_h($S['kpi_players']); ?></dt>
                        <dd><?php echo (int)$esHubStats['players']; ?></dd>
                    </div>
                    <?php if ($esHubStats['trophies'] > 0): ?>
                        <div>
                            <dt><?php echo shop_h($S['kpi_trophies']); ?></dt>
                            <dd><?php echo (int)$esHubStats['trophies']; ?></dd>
                        </div>
                    <?php endif; ?>
                </dl>
            <?php endif; ?>
        </div>
    </section>

    <section class="es-section" aria-labelledby="es-divisions-title">
        <div class="es-sec-row">
            <h2 class="es-section__title" id="es-divisions-title"><?php echo shop_h($S['divisions']); ?></h2>
            <span class="es-sec-sub"><?php echo shop_h($S['divisions_hint']); ?></span>
        </div>

        <?php if ($esHubDivisions): ?>
            <ul class="es-div-grid" role="list">
                <?php foreach ($esHubDivisions as $esIdx => $d): ?>
                    <?php $stNote = $esStateLabel($d['state']); ?>
                    <li style="--i: <?php echo (int)$esIdx; ?>">
                        <a class="es-div-card<?php echo $d['state'] === 'nascosta' ? ' is-hidden-div' : ''; ?>"
                           href="<?php echo shop_h($d['url']); ?>"
                           data-es-link
                           style="--d-accent: <?php echo shop_h($d['accent']); ?>">
                            <span class="es-div-card__media<?php echo $d['cover'] !== '' ? ' has-cover' : ''; ?>">
                                <?php if ($d['cover'] !== ''): ?>
                                    <img class="es-div-card__cover" src="<?php echo shop_h($d['cover']); ?>" alt="" loading="lazy" decoding="async">
                                <?php endif; ?>
                                <span class="es-div-card__top">
                                    <?php if ($d['logo'] !== ''): ?>
                                        <img class="es-div-card__logo" src="<?php echo shop_h($d['logo']); ?>" alt="" width="36" height="36" decoding="async">
                                    <?php else: ?>
                                        <span class="es-div-card__ico"><i class="<?php echo shop_h($d['icon']); ?>" aria-hidden="true"></i></span>
                                    <?php endif; ?>
                                    <?php if ($stNote !== ''): ?>
                                        <span class="es-div-card__status"><?php echo shop_h($stNote); ?></span>
                                    <?php endif; ?>
                                </span>
                                <span class="es-div-card__head">
                                    <strong><?php echo shop_h($d['name']); ?></strong>
                                    <?php if ($d['tagline'] !== ''): ?>
                                        <small><?php echo shop_h($d['tagline']); ?></small>
                                    <?php endif; ?>
                                </span>
                            </span>

                            <span class="es-div-card__foot">
                                <?php if ($d['lineup_preview']): ?>
                                    <span class="es-div-avas" aria-hidden="true">
                                        <?php foreach ($d['lineup_preview'] as $lp): ?>
                                            <span class="es-div-ava" title="<?php echo shop_h($lp['nickname']); ?>">
                                                <?php if ($lp['photo'] !== ''): ?>
                                                    <img src="<?php echo shop_h($lp['photo']); ?>" alt="" loading="lazy" decoding="async">
                                                <?php else: ?>
                                                    <?php echo shop_h(mb_strtoupper(mb_substr($lp['nickname'], 0, 1, 'UTF-8'), 'UTF-8')); ?>
                                                <?php endif; ?>
                                            </span>
                                        <?php endforeach; ?>
                                        <span class="es-div-count"><?php echo shop_h(sprintf($S['players_count'], $d['player_count'])); ?></span>
                                    </span>
                                <?php else: ?>
                                    <span class="es-div-count"><?php echo shop_h($S['empty_title']); ?></span>
                                <?php endif; ?>
                                <span class="es-div-go"><?php echo shop_h($S['open_division']); ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
                            </span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <div class="es-panel es-empty">
                <i class="fa-solid fa-gamepad" aria-hidden="true"></i>
                <h2><?php echo shop_h($S['division_empty_title']); ?></h2>
                <p><?php echo shop_h($S['division_empty_text']); ?></p>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($esMatches || ($esTeam['show_palmares'] && $esGlobalPalmares)): ?>
        <div class="es-hub-split<?php echo ($esMatches && $esTeam['show_palmares'] && $esGlobalPalmares) ? '' : ' is-single'; ?>">
            <?php if ($esMatches): ?>
                <section class="es-section" aria-labelledby="es-matches-title">
                    <h2 class="es-section__title" id="es-matches-title"><?php echo shop_h($S['matches']); ?></h2>
                    <?php $esMatchList = $esMatches; $esShowMatchDiv = true; include __DIR__ . '/matches.php'; ?>
                </section>
            <?php endif; ?>

            <?php if ($esTeam['show_palmares'] && $esGlobalPalmares): ?>
                <section class="es-section" aria-labelledby="es-palmares-title">
                    <h2 class="es-section__title" id="es-palmares-title"><?php echo shop_h($S['palmares']); ?></h2>
                    <ol class="es-palmares" role="list">
                        <?php foreach ($esGlobalPalmares as $esEntry): ?>
                            <li class="es-palmares__item<?php echo $esEntry['medal'] ? ' is-' . $esEntry['medal'] : ''; ?>">
                                <span class="es-palmares__medal" aria-hidden="true"><i class="fa-solid <?php echo $esEntry['medal'] ? 'fa-trophy' : 'fa-flag-checkered'; ?>"></i></span>
                                <span class="es-palmares__body">
                                    <?php if ($esEntry['link'] !== ''): ?>
                                        <a class="es-palmares__name" href="<?php echo shop_h($esEntry['link']); ?>" target="_blank" rel="noopener"><?php echo shop_h($esEntry['tournament']); ?> <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                                    <?php else: ?>
                                        <strong class="es-palmares__name"><?php echo shop_h($esEntry['tournament']); ?></strong>
                                    <?php endif; ?>
                                    <?php $subParts = array_filter([$esEntry['division_name'], $esEntry['date']]); ?>
                                    <?php if ($subParts): ?>
                                        <span><?php echo shop_h(implode(' · ', $subParts)); ?></span>
                                    <?php endif; ?>
                                </span>
                                <?php if ($esEntry['placement'] !== ''): ?>
                                    <span class="es-palmares__place"><?php echo shop_h($esEntry['placement']); ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </section>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</main>
