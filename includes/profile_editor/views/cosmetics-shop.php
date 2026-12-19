<?php
/**
 * R9, dentro l'area «Cosmetici» (incluso da views/effects.php dopo
 * l'effetto della pagina): i posti che esistono solo nello Shop Godos
 * (titolo, card, chat, ingresso) e i badge accanto al nome. Le griglie le
 * disegna assets/cosmetics/editor-cosm.js; dove e dimensione dei badge sono
 * le colonne di prima (profile_badges_position, profile_badge_size), che ora
 * valgono per i badge accanto al nome.
 */
$cosmBadgesPosition = (string)($profile['profile_badges_position'] ?? 'below_bio');
?>
<?php if (!empty($cosmShop)): ?>
<?php pe_group('grp-cosm-title', $tt('Titolo', 'Title'), $tt('Sotto il nome, sul profilo e nella scheda utente.', 'Under your name, on your profile and on your user card.'), ['keywords' => 'titolo title shop']); ?>
<div class="pe-cosm-grid" data-cosm-grid="title" hidden></div>
<p class="pe-note"><i class="fa-solid fa-trophy" aria-hidden="true"></i><?php echo pe_h($tt(
    'I titoli-impresa (Re della Torre, Ha Visto The One, Campione di Stagione, Collezione Completa) non si comprano: quando li ottieni compaiono qui, e nello Shop ognuno dice come si ottiene.',
    'Achievement titles (King of the Tower, Saw The One, Season Champion, Complete Collection) can\'t be bought: once you earn one it shows up here, and the Shop says how to get each.'
)); ?></p>
<?php pe_group_end(); ?>

<?php pe_group('grp-cosm-card', $tt('Card', 'Card'), $tt('La trama e il bordo della card. Colori e trasparenza restano quelli di Aspetto.', 'The texture and border of your card. Colors and transparency stay as set in Style.'), ['keywords' => 'card tema bordo trama shop']); ?>
<div class="pe-cosm-grid" data-cosm-grid="card_theme" hidden></div>
<?php if (function_exists('cosm_loadout_has_card_all') && cosm_loadout_has_card_all($mysqli)): /* prima della migrazione l'interruttore non c'e' */ ?>
<div class="pe-cosm-scope" id="peCosmCardScope" hidden>
<?php pe_toggle('cosm_card_all', !empty($cosmEditor['loadout']['card_all']), [
    'label' => $tt('Su tutte le card', 'On every card'),
    'description' => $tt('Spento, il tema sta solo sulla card principale, quella con foto e nome. Acceso, anche su statistiche e altre sezioni.', 'Off, the theme stays on the main card only, the one with your photo and name. On, it also covers stats and the other sections.'),
    'keywords' => 'card tema tutte principale sezioni',
]); ?>
</div>
<?php endif; ?>
<?php pe_group_end(); ?>

<?php pe_group('grp-cosm-chat', $tt('Chat', 'Chat'), $tt('La veste dei tuoi messaggi in chat.', 'How your messages look in chat.'), ['keywords' => 'chat messaggi bolla effetto shop']); ?>
<div class="pe-cosm-grid" data-cosm-grid="chat_flair" hidden></div>
<?php pe_group_end(); ?>

<?php if (isset($mysqli) && function_exists('cosm_sleeve_ready') && cosm_sleeve_ready($mysqli)): ?>
<?php pe_group('grp-cosm-sleeve', $tt('Sleeve GODO!', 'GODO! sleeve'), $tt('Il retro delle tue carte al tavolo di GODO!: lo vedono tutti nel tuo ventaglio.', 'The back of your cards at the GODO! table: everyone sees it in your fan.'), ['keywords' => 'sleeve retro carte godo gioco shop']); ?>
<div class="pe-cosm-grid" data-cosm-grid="card_sleeve" hidden></div>
<?php pe_group_end(); ?>
<?php endif; ?>

<?php pe_group('grp-cosm-entrance', $tt('Ingresso', 'Entrance'), $tt('Parte quando qualcuno apre il tuo profilo.', 'It plays when someone opens your profile.'), [
    'keywords' => 'ingresso entrata animazione shop',
    'action' => '<button type="button" class="pe-btn pe-btn-ghost" id="peCosmReplay" hidden><i class="fa-solid fa-play" aria-hidden="true"></i><span>' . pe_h($tt('Riproduci', 'Play')) . '</span></button>',
]); ?>
<div class="pe-cosm-grid" data-cosm-grid="entrance" hidden></div>
<?php pe_group_end(); ?>
<?php endif; ?>

<?php pe_group('grp-cosm-badges', $tt('Badge accanto al nome', 'Badges next to your name'), $tt(
    'Fino a 8, nell\'ordine che vuoi: si trascinano. Si vedono sul profilo; con il globo scegli fino a 3 che si vedono anche nel resto del sito (chat, classifiche, scheda utente).',
    'Up to 8, in the order you like: drag them. They show on your profile; with the globe pick up to 3 that also show across the site (chat, leaderboards, user card).'
), ['keywords' => 'badge nome accanto globo chat classifica posizione']); ?>
<div class="pe-cosm-badges" id="peCosmBadges"></div>
<?php pe_choice('profile_badges_position', $cosmBadgesPosition, [
    ['value' => 'right_of_name', 'label' => $tt('Accanto al nome', 'Next to name')],
    ['value' => 'below_username', 'label' => $tt('Sotto lo username', 'Under username')],
    ['value' => 'below_bio', 'label' => $tt('Sotto la bio', 'Under bio')],
], ['label' => $tt('Dove, sul profilo', 'Where, on your profile'), 'keywords' => 'badge posizione']); ?>
<?php pe_slider('profile_badge_size', $style['badge_size'], ['label' => $tt('Dimensione', 'Size'), 'min' => 16, 'max' => 60, 'format' => 'px', 'default' => 24]); ?>
<p class="pe-note"><i class="fa-solid fa-layer-group" aria-hidden="true"></i><?php echo pe_h($tt(
    'La sezione Badge, con i badge come card, ha la sua scelta in Sezioni.',
    'The Badges section, with badges as cards, has its own choice in Sections.'
)); ?></p>
<?php pe_group_end(); ?>
