<?php
/**
 * Come stanno i badge sulla card: dove, che aspetto hanno, quanto sono grandi.
 * Sta fra i cosmetici quando c'e' lo Shop, altrimenti nella sezione Badge.
 */
$cardBadgesPosition = (string)($profile['profile_badges_position'] ?? 'below_bio');
$cardBadgesIf = isset($cardBadgesShowIf) ? ['show_if' => $cardBadgesShowIf] : [];
$cardBadgesPlaces = [['value' => 'right_of_name', 'label' => $tt('Accanto al nome', 'Next to name')]];
if ($cardReady) {
    // Il posto preciso lo decide l'ordine dei pezzi («Cosa mostra la card»).
    $cardBadgesPosition = $cardBadgesPosition === 'right_of_name' ? 'right_of_name' : 'below_bio';
    $cardBadgesPlaces[] = ['value' => 'below_bio', 'label' => $tt('Su una riga loro', 'On their own row')];
} else {
    $cardBadgesPlaces[] = ['value' => 'below_username', 'label' => $tt('Sotto lo username', 'Under username')];
    $cardBadgesPlaces[] = ['value' => 'below_bio', 'label' => $tt('Sotto la bio', 'Under bio')];
}
pe_choice('profile_badges_position', $cardBadgesPosition, $cardBadgesPlaces, ['label' => $tt('Dove, sulla card', 'Where, on the card'), 'keywords' => 'badge posizione'] + $cardBadgesIf);
if ($cardReady) {
    pe_choice('card_badges', $card['badges'], [
        ['value' => 'strip', 'label' => $tt('Striscia', 'Strip'), 'art' => '<span class="art-badges art-badges--strip"><i></i><i></i><i></i></span>'],
        ['value' => 'ring', 'label' => $tt('Cerchi', 'Circles'), 'art' => '<span class="art-badges art-badges--ring"><i></i><i></i><i></i></span>'],
        ['value' => 'bare', 'label' => $tt('Liberi', 'Bare'), 'art' => '<span class="art-badges art-badges--bare"><i></i><i></i><i></i></span>'],
    ], ['label' => $tt('Aspetto', 'Look'), 'variant' => 'tiles', 'columns' => 3, 'keywords' => 'badge aspetto cerchi striscia'] + $cardBadgesIf);
}
pe_slider('profile_badge_size', $style['badge_size'], ['label' => $tt('Dimensione', 'Size'), 'min' => 16, 'max' => 60, 'format' => 'px', 'default' => 24] + $cardBadgesIf);
