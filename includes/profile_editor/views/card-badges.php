<?php
/**
 * Che aspetto hanno i badge sulla card e quanto sono grandi. Il posto si sceglie
 * in «Disposizione» (views/profile.php). Sta fra i cosmetici quando c'e' lo Shop,
 * altrimenti nella sezione Badge.
 */
$cardBadgesIf = isset($cardBadgesShowIf) ? ['show_if' => $cardBadgesShowIf] : [];
if (!$cardReady) {
    pe_choice('profile_badges_position', (string)($profile['profile_badges_position'] ?? 'below_bio'), [
        ['value' => 'right_of_name', 'label' => $tt('Accanto al nome', 'Next to name')],
        ['value' => 'below_username', 'label' => $tt('Sotto lo username', 'Under username')],
        ['value' => 'below_bio', 'label' => $tt('Sotto la bio', 'Under bio')],
    ], ['label' => $tt('Dove, sulla card', 'Where, on the card'), 'keywords' => 'badge posizione'] + $cardBadgesIf);
} else {
    pe_choice('card_badges', $card['badges'], [
        ['value' => 'strip', 'label' => $tt('Striscia', 'Strip'), 'art' => '<span class="art-badges art-badges--strip"><i></i><i></i><i></i></span>'],
        ['value' => 'ring', 'label' => $tt('Cerchi', 'Circles'), 'art' => '<span class="art-badges art-badges--ring"><i></i><i></i><i></i></span>'],
        ['value' => 'bare', 'label' => $tt('Liberi', 'Bare'), 'art' => '<span class="art-badges art-badges--bare"><i></i><i></i><i></i></span>'],
    ], ['label' => $tt('Aspetto', 'Look'), 'variant' => 'tiles', 'columns' => 3, 'keywords' => 'badge aspetto cerchi striscia'] + $cardBadgesIf);
}
pe_slider('profile_badge_size', $style['badge_size'], ['label' => $tt('Dimensione', 'Size'), 'min' => 16, 'max' => 60, 'format' => 'px', 'default' => 24] + $cardBadgesIf);
if ($cardReady): ?>
<button type="button" class="pe-goto" data-goto="grp-parts"<?php if ($cardBadgesIf) echo ' data-show-if="', pe_h($cardBadgesShowIf), '"'; ?>>
    <i class="fa-solid fa-table-cells-large" aria-hidden="true"></i><?php echo pe_h($tt('Dove vanno sulla card', 'Where they go on the card')); ?><i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
</button>
<?php endif;
