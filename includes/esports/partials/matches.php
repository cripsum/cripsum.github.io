<?php
/**
 * Lista pulita di match / risultati (riutilizzata sia in Homepage sia nella pagina divisione).
 * Variabili: $esMatchList, $esShowMatchDiv (bool), $S.
 */
$esOutcomeMap = [
    'win' => ['label' => $S['match_win'], 'cls' => 'is-win'],
    'loss' => ['label' => $S['match_loss'], 'cls' => 'is-loss'],
    'draw' => ['label' => $S['match_draw'], 'cls' => 'is-draw'],
    'upcoming' => ['label' => $S['match_upcoming'], 'cls' => 'is-upcoming'],
];
?>
<ul class="es-matches" role="list">
    <?php foreach ($esMatchList as $m): ?>
        <?php $om = $esOutcomeMap[$m['outcome']] ?? $esOutcomeMap['upcoming']; ?>
        <li class="es-match <?php echo $om['cls']; ?>">
            <span class="es-match__status"><?php echo shop_h($om['label']); ?></span>
            <span class="es-match__body">
                <?php if ($m['link'] !== ''): ?>
                    <a class="es-match__title" href="<?php echo shop_h($m['link']); ?>" target="_blank" rel="noopener">
                        OHPY vs <?php echo shop_h($m['opponent']); ?> <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                    </a>
                <?php else: ?>
                    <strong class="es-match__title">OHPY vs <?php echo shop_h($m['opponent']); ?></strong>
                <?php endif; ?>
                <span class="es-match__meta">
                    <?php
                    $meta = array_filter([
                        !empty($esShowMatchDiv) ? $m['division_name'] : '',
                        $m['tournament'],
                        $m['format'],
                        $m['date'],
                    ]);
                    echo shop_h(implode(' · ', $meta));
                    ?>
                </span>
            </span>
            <span class="es-match__score">
                <?php if ($m['has_score']): ?>
                    <?php echo (int)$m['score_us']; ?> – <?php echo (int)$m['score_them']; ?>
                <?php elseif ($m['format'] !== ''): ?>
                    <?php echo shop_h($m['format']); ?>
                <?php else: ?>
                    —
                <?php endif; ?>
            </span>
        </li>
    <?php endforeach; ?>
</ul>
