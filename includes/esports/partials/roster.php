<?php
/**
 * Pagina di una divisione / gioco (/it/ohpy/{divisione}) o fallback legacy.
 * Mantiene il design pulito di Cripsum™ e lo switcher rapido tra le divisioni.
 *
 * Variabili: $esTeam, $esDivision (?array), $esVisibleDivisions, $esDivisionMatches,
 *            $esGroups, $esOrdered, $S.
 */

$esIsDiv = is_array($esDivision);
$esHeadTitle = $esIsDiv ? $esDivision['name'] : $esTeam['name'];
$esHeadTagline = $esIsDiv ? $esDivision['tagline'] : $esTeam['tagline'];
$esHeadDesc = $esIsDiv ? $esDivision['description'] : $esTeam['description'];
$esHeadCover = $esIsDiv ? ($esDivision['cover'] ?: $esTeam['cover']) : $esTeam['cover'];
$esHeadLogo = $esIsDiv ? $esDivision['logo'] : $esTeam['logo'];
$esPalmares = $esIsDiv ? $esDivision['palmares'] : $esTeam['palmares'];
?>
<main class="es-shell" id="es-main" data-es-page="team">
    <?php if ($esIsDiv): ?>
        <div class="es-div-bar">
            <a class="es-back" href="<?php echo shop_h($esTeam['url']); ?>" data-es-link>
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> <?php echo shop_h($esTeam['label']); ?>
            </a>
            <?php if (count($esVisibleDivisions) > 1): ?>
                <nav class="es-div-tabs" aria-label="<?php echo shop_h($S['divisions']); ?>">
                    <?php foreach ($esVisibleDivisions as $vd): ?>
                        <a class="es-div-tab<?php echo $vd['id'] === $esDivision['id'] ? ' is-active' : ''; ?>"
                           href="<?php echo shop_h($vd['url']); ?>"
                           data-es-link
                           aria-current="<?php echo $vd['id'] === $esDivision['id'] ? 'page' : 'false'; ?>">
                            <?php echo shop_h($vd['name']); ?>
                        </a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
        </div>

        <?php if ($esDivision['state'] === 'nascosta'): ?>
            <p class="es-preview"><i class="fa-solid fa-eye-slash" aria-hidden="true"></i> <?php echo shop_h($S['division_preview_banner']); ?></p>
        <?php endif; ?>
    <?php endif; ?>

    <section class="es-hero<?php echo $esHeadCover !== '' ? ' has-cover' : ''; ?>" aria-labelledby="es-team-title">
        <?php if ($esHeadCover !== ''): ?>
            <img class="es-hero__cover" src="<?php echo shop_h($esHeadCover); ?>" alt="" fetchpriority="high" decoding="async">
        <?php endif; ?>
        <div class="es-hero__grid" aria-hidden="true"></div>

        <div class="es-hero__content">
            <?php if ($esHeadLogo !== ''): ?>
                <img class="es-hero__logo" src="<?php echo shop_h($esHeadLogo); ?>" alt="<?php echo shop_h($esHeadTitle); ?>" width="84" height="84" decoding="async">
            <?php endif; ?>
            <h1 class="es-hero__title" id="es-team-title" tabindex="-1"><?php echo shop_h($esHeadTitle); ?></h1>
            <?php if ($esHeadTagline !== ''): ?>
                <p class="es-hero__lead"><?php echo shop_h($esHeadTagline); ?></p>
            <?php endif; ?>
            <?php if ($esHeadDesc !== ''): ?>
                <p class="es-hero__text"><?php echo shop_linkify($esHeadDesc); ?></p>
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
        </div>
    </section>

    <?php if (!$esOrdered): ?>
        <section class="es-panel es-empty">
            <i class="<?php echo shop_h($esIsDiv ? $esDivision['icon'] : 'fa-solid fa-crosshairs'); ?>" aria-hidden="true"></i>
            <h2><?php echo shop_h($S['empty_title']); ?></h2>
            <p><?php echo shop_h($S['empty_text']); ?></p>
        </section>
    <?php endif; ?>

    <?php if ($esGroups['lineup']): ?>
        <section class="es-section" aria-labelledby="es-lineup-title">
            <h2 class="es-section__title" id="es-lineup-title"><?php echo shop_h($S['lineup']); ?></h2>
            <ul class="es-grid es-grid--lineup" role="list">
                <?php foreach ($esGroups['lineup'] as $esIndex => $p): ?>
                    <li style="--i: <?php echo (int)$esIndex; ?>"><?php $esCardSize = 'big'; include __DIR__ . '/card.php'; ?></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if ($esGroups['bench']): ?>
        <section class="es-section" aria-labelledby="es-bench-title">
            <h2 class="es-section__title" id="es-bench-title"><?php echo shop_h($S['bench']); ?></h2>
            <ul class="es-grid es-grid--small" role="list">
                <?php foreach ($esGroups['bench'] as $esIndex => $p): ?>
                    <li style="--i: <?php echo (int)$esIndex; ?>"><?php $esCardSize = 'small'; include __DIR__ . '/card.php'; ?></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if (!empty($esDivisionMatches)): ?>
        <section class="es-section" aria-labelledby="es-div-matches-title">
            <h2 class="es-section__title" id="es-div-matches-title"><?php echo shop_h($S['matches']); ?></h2>
            <?php $esMatchList = $esDivisionMatches; $esShowMatchDiv = false; include __DIR__ . '/matches.php'; ?>
        </section>
    <?php endif; ?>

    <?php if ($esPalmares): ?>
        <section class="es-section" aria-labelledby="es-palmares-title">
            <h2 class="es-section__title" id="es-palmares-title"><?php echo shop_h($S['palmares']); ?></h2>
            <ol class="es-palmares" role="list">
                <?php foreach ($esPalmares as $esEntry): ?>
                    <li class="es-palmares__item<?php echo $esEntry['medal'] ? ' is-' . $esEntry['medal'] : ''; ?>">
                        <span class="es-palmares__medal" aria-hidden="true"><i class="fa-solid <?php echo $esEntry['medal'] ? 'fa-trophy' : 'fa-flag-checkered'; ?>"></i></span>
                        <span class="es-palmares__body">
                            <?php if ($esEntry['link'] !== ''): ?>
                                <a class="es-palmares__name" href="<?php echo shop_h($esEntry['link']); ?>" target="_blank" rel="noopener"><?php echo shop_h($esEntry['tournament']); ?> <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                            <?php else: ?>
                                <strong class="es-palmares__name"><?php echo shop_h($esEntry['tournament']); ?></strong>
                            <?php endif; ?>
                            <?php if ($esEntry['date'] !== ''): ?>
                                <?php if ($esEntry['date_iso'] !== ''): ?>
                                    <time datetime="<?php echo shop_h($esEntry['date_iso']); ?>"><?php echo shop_h($esEntry['date']); ?></time>
                                <?php else: ?>
                                    <span><?php echo shop_h($esEntry['date']); ?></span>
                                <?php endif; ?>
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

    <?php if ($esGroups['former']): ?>
        <details class="es-section es-former">
            <summary class="es-section__title">
                <?php echo shop_h($S['former']); ?> <span class="es-former__count"><?php echo count($esGroups['former']); ?></span>
                <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
            </summary>
            <ul class="es-grid es-grid--small" role="list">
                <?php foreach ($esGroups['former'] as $esIndex => $p): ?>
                    <li style="--i: <?php echo (int)$esIndex; ?>"><?php $esCardSize = 'small'; include __DIR__ . '/card.php'; ?></li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>

    <?php if ($esGroups['hidden']): ?>
        <section class="es-section es-section--staff" aria-labelledby="es-hidden-title">
            <h2 class="es-section__title" id="es-hidden-title"><i class="fa-solid fa-eye-slash" aria-hidden="true"></i> <?php echo shop_h($S['hidden_group']); ?></h2>
            <ul class="es-grid es-grid--small" role="list">
                <?php foreach ($esGroups['hidden'] as $esIndex => $p): ?>
                    <li style="--i: <?php echo (int)$esIndex; ?>"><?php $esCardSize = 'small'; include __DIR__ . '/card.php'; ?></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
</main>
