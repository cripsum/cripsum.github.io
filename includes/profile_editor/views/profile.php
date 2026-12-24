<?php
/** Area "Profilo": la parte alta del profilo, quella che si vede per prima. */
?>
<div class="pe-checklist" id="peChecklist" hidden></div>

<?php pe_group('grp-avatar', $tt('Foto profilo', 'Profile photo'), null, ['keywords' => 'avatar pfp immagine picture']); ?>
<div class="pe-avatar-editor" data-avatar-shape="<?php echo pe_h($style['avatar_shape']); ?>">
    <div class="pe-avatar-preview">
        <img src="<?php echo pe_h($avatarUrl); ?>" alt="" id="peAvatarPreview">
    </div>
    <div class="pe-avatar-actions">
        <label class="pe-btn pe-btn-secondary" for="peAvatarInput">
            <i class="fa-solid fa-camera" aria-hidden="true"></i><span><?php echo pe_h($tt('Cambia foto', 'Change photo')); ?></span>
        </label>
        <input type="file" name="avatar" id="peAvatarInput" accept="image/jpeg,image/png,image/webp,image/gif" hidden>
        <p class="pe-help"><?php echo pe_h($tt('JPG, PNG, WEBP o GIF, fino a ', 'JPG, PNG, WEBP or GIF, up to ') . profile_format_bytes($uploadLimits['avatar'])); ?>. <?php echo pe_h($tt('Potrai ritagliarla prima di usarla.', 'You can crop it before using it.')); ?></p>
    </div>
</div>
<?php pe_toggle('discord_use_avatar', $pflag('discord_use_avatar', 0), [
    'label' => $tt('Usa la foto di Discord', 'Use your Discord photo'),
    'description' => $discordConnected
        ? $tt('Si aggiorna da sola quando la cambi su Discord.', 'Updates by itself when you change it on Discord.')
        : $tt('Collega Discord in Impostazioni per usarla.', 'Connect Discord in Settings to use it.'),
    'disabled' => !$discordConnected,
    'keywords' => 'discord avatar',
]); ?>
<?php pe_group_end(); ?>

<?php pe_group('grp-identity', $tt('Nome e bio', 'Name and bio'), null, ['keywords' => 'nome username bio stato']); ?>
<?php pe_text('display_name', $pv('display_name'), [
    'label' => $tt('Nome visualizzato', 'Display name'),
    'maxlength' => 40,
    'placeholder' => $profile['username'],
    'counter' => true,
    'input_id' => 'peDisplayName',
    'help' => pe_h($tt('Lascia vuoto per mostrare lo username. Colore ed effetti del nome sono in Effetti.', 'Leave empty to show your username. Name color and effects are in Effects.')),
]); ?>
<?php pe_toggle('discord_use_display_name', $pflag('discord_use_display_name', 0), [
    'label' => $tt('Usa il nome di Discord', 'Use your Discord name'),
    'disabled' => !$discordConnected,
    'keywords' => 'discord nome',
]); ?>
<?php pe_text('username', $pv('username'), [
    'label' => 'Username',
    'maxlength' => 20,
    'required' => true,
    'prefix' => cripsum_profile_url_prefix(),
    'input_id' => 'peUsername',
    'help' => pe_h($tt('Da 3 a 20 caratteri: lettere, numeri e trattino basso.', '3 to 20 characters: letters, numbers and underscore.')),
]); ?>
<?php pe_textarea('bio', $pv('bio'), [
    'label' => 'Bio',
    'maxlength' => 280,
    'rows' => 4,
    'input_id' => 'peBio',
    'placeholder' => $tt('Racconta qualcosa di te…', 'Tell people something about you…'),
]); ?>
<?php if ($cardReady): ?>
<?php pe_choice('card_bio', $card['bio'], [
    ['value' => 'still', 'label' => $tt('Ferma', 'Still'), 'icon' => 'fa-solid fa-align-left'],
    ['value' => 'type', 'label' => $tt('Scritta a macchina', 'Typewriter'), 'icon' => 'fa-solid fa-i-cursor'],
    ['value' => 'lines', 'label' => $tt('Una riga alla volta', 'Line by line'), 'icon' => 'fa-solid fa-bars-staggered'],
], ['label' => $tt('Bio animata', 'Animated bio'), 'keywords' => 'typewriter macchina da scrivere animazione bio']); ?>
<?php pe_text('card_thought', $card['thought'], [
    'label' => $tt('Pensiero', 'Thought'),
    'maxlength' => PROFILE_CARD_THOUGHT_MAX,
    'placeholder' => $tt('Il fumetto accanto alla foto', 'The bubble next to your photo'),
    'counter' => true,
    'keywords' => 'fumetto nuvoletta nota pensiero',
]); ?>
<?php endif; ?>
<?php pe_text('profile_status', $pv('profile_status'), [
    'label' => $tt('Stato', 'Status'),
    'maxlength' => 60,
    'placeholder' => $tt('Es. sto editando, in pausa…', 'E.g. editing, taking a break…'),
    'counter' => true,
    'help' => pe_h($tt('Compare in fondo alla card al posto di "offline" quando non sei online.', 'Shown at the bottom of your card instead of "offline" when you are not online.')),
]); ?>
<?php pe_toggle('profile_hide_meta', $pflag('profile_hide_meta', 0), [
    'label' => $tt('Nascondi stato, iscrizione e ultimo accesso', 'Hide status, join date and last seen'),
    'description' => $tt('La riga di informazioni in fondo alla card del profilo.', 'The row of details at the bottom of your profile card.'),
    'premium' => true,
    'keywords' => 'meta data iscrizione',
]); ?>
<?php pe_group_end(); ?>

<?php if ($cardReady): ?>
<?php pe_group('grp-card', 'Card', null, ['keywords' => 'card formato copertina banner header sinistra affiancata']); ?>
<?php pe_choice('card_format', $card['format'], [
    ['value' => 'center', 'label' => $tt('Al centro', 'Centered'), 'art' => '<span class="art-card art-card--center"><i></i><b></b><b></b></span>'],
    ['value' => 'left', 'label' => $tt('A sinistra', 'Left'), 'art' => '<span class="art-card art-card--left"><i></i><b></b><b></b></span>'],
    ['value' => 'wide', 'label' => $tt('Affiancata', 'Side by side'), 'art' => '<span class="art-card art-card--wide"><i></i><b></b><b></b></span>'],
], ['label' => $tt('Formato', 'Format'), 'variant' => 'tiles', 'columns' => 3]); ?>
<input type="hidden" name="card_cover_pos" value="<?php echo pe_h($card['cover_pos']); ?>">
<?php pe_media('card_cover', $card['cover'], [
    'place' => 'card_cover_pos',
    'label' => $tt('Copertina', 'Cover'),
    'premium' => true,
    'keywords' => 'copertina banner header immagine',
]); ?>
<?php pe_choice('card_cover_h', $card['cover_h'], [
    ['value' => 'low', 'label' => $tt('Bassa', 'Low')],
    ['value' => 'mid', 'label' => $tt('Media', 'Medium')],
    ['value' => 'high', 'label' => $tt('Alta', 'Tall')],
], ['label' => $tt('Altezza della copertina', 'Cover height'), 'show_if' => 'card_cover']); ?>
<?php pe_group_end(); ?>

<?php
$badgesGroup = !empty($cosmEditor) ? 'grp-cosm-badges' : 'sec-badges';
// L'ultimo e' il nome corto, per la card in piccolo.
$cardRows = array_map(static fn(array $r): array => ['key' => $r[0], 'label' => $r[1], 'icon' => $r[2], 'go' => $r[3], 'short' => $r[4] ?? $r[1], 'fixed' => in_array($r[0], PROFILE_CARD_FIXED, true)], [
    ['cover', $tt('Copertina', 'Cover'), 'fa-solid fa-image', 'grp-card'],
    ['views', $tt('Visite', 'Views'), 'fa-solid fa-eye', 'grp-views'],
    ['thought', $tt('Pensiero', 'Thought'), 'fa-solid fa-comment', pe_id('card_thought')],
    ['pronouns', $tt('Pronomi', 'Pronouns'), 'fa-solid fa-user', 'grp-facts'],
    ['title', $tt('Titolo', 'Title'), 'fa-solid fa-tag', empty($cosmShop) ? '' : 'grp-cosm-title'],
    ['bio', 'Bio', 'fa-solid fa-align-left', 'peBio'],
    ['facts', $tt('Luogo, ora e compleanno', 'Place, time and birthday'), 'fa-solid fa-location-dot', 'grp-facts', $tt('Info rapide', 'Quick facts')],
    ['badges', 'Badge', 'fa-solid fa-medal', $badgesGroup],
    ['tags', $tt('Tag', 'Tags'), 'fa-solid fa-tags', 'grp-tags'],
    ['socials', 'Social', 'fa-solid fa-share-nodes', 'grp-socials'],
    ['player', $tt('Musica', 'Music'), 'fa-solid fa-music', 'grp-song'],
    ['discord', $tt('Attività su Discord', 'Discord activity'), 'fa-brands fa-discord', 'grp-discord', $tt('Attività', 'Activity')],
    ['server', $tt('Server Discord', 'Discord server'), 'fa-solid fa-people-group', 'grp-discord', 'Server'],
    ['meta', $tt('Stato, iscrizione e ultimo accesso', 'Status, join date and last seen'), 'fa-solid fa-signal', pe_id('profile_status'), $tt('Stato e iscrizione', 'Status and join date')],
]);
// Il titolo viene dallo Shop: quando e' chiuso si sposta solo quello gia' indossato.
if (empty($cosmShop) && empty($cosmInitial['slots']['title'])) $cardRows = array_values(array_filter($cardRows, static fn(array $row): bool => $row['key'] !== 'title'));
$cardRules = ['slots' => PROFILE_CARD_SLOTS, 'nearest' => PROFILE_CARD_NEAREST, 'crowd' => PROFILE_CARD_CROWD, 'align' => PROFILE_CARD_ALIGN_PARTS, 'order' => PROFILE_CARD_PARTS];
?>
<?php pe_group('grp-parts', $tt('Disposizione', 'Arrangement'), null, ['keywords' => 'layout ordine posizione sposta nascondi togli mostra elementi pezzi badge titolo angolo metà larghezza allineamento foto spazio composizione order hide remove corner position align width']); ?>
<input type="hidden" name="profile_badges_position" value="<?php echo pe_h($profile['profile_badges_position'] ?? 'below_bio'); // dove partono i badge finche' non si spostano ?>">
<input type="hidden" name="card_order" value="<?php echo pe_h(implode(',', profile_card_order($card, (string)($profile['profile_badges_position'] ?? 'below_bio')))); ?>">
<input type="hidden" name="card_off" value="<?php echo pe_h($card['off']); ?>">
<?php foreach (['slots', 'align', 'half', 'gap', 'av', 'flip'] as $cardKey): // la disposizione: si legge in profile_card_from_input() ?>
<input type="hidden" name="card_<?php echo $cardKey; ?>" value="<?php echo pe_h($card[$cardKey]); ?>">
<?php endforeach; ?>
<div class="pe-lay" id="peCardParts" data-rows="<?php echo pe_h(json_encode($cardRows, JSON_UNESCAPED_UNICODE)); ?>" data-rules="<?php echo pe_h(json_encode($cardRules)); ?>"></div>
<?php pe_group_end(); ?>

<?php pe_group('grp-facts', $tt('Info rapide', 'Quick facts'), null, ['keywords' => 'pronomi citta luogo ora locale fuso orario compleanno']); ?>
<div class="pe-row-2">
    <?php pe_text('card_pronouns', $card['pronouns'], ['label' => $tt('Pronomi', 'Pronouns'), 'maxlength' => PROFILE_CARD_PRONOUNS_MAX, 'placeholder' => $tt('Es. they/them', 'E.g. they/them')]); ?>
    <?php pe_text('card_place', $card['place'], ['label' => $tt('Luogo', 'Place'), 'maxlength' => PROFILE_CARD_PLACE_MAX, 'placeholder' => $tt('Es. Bologna', 'E.g. London')]); ?>
</div>
<?php
$cardZones = [['value' => '', 'label' => $tt('Non mostrare', 'Don\'t show')]];
foreach (array_keys(PROFILE_CARD_TIMEZONES) as $zone) $cardZones[] = ['value' => $zone, 'label' => profile_card_city($zone, $editorLang)];
[$cardMonth, $cardDay] = $card['birth'] !== '' ? array_map('intval', explode('-', $card['birth'])) : [0, 0];
$cardDays = [['value' => '0', 'label' => $tt('Giorno', 'Day')]];
for ($i = 1; $i <= 31; $i++) $cardDays[] = ['value' => (string)$i, 'label' => (string)$i];
$cardMonths = [['value' => '0', 'label' => $tt('Mese', 'Month')]];
for ($i = 1; $i <= 12; $i++) $cardMonths[] = ['value' => (string)$i, 'label' => ucfirst(preg_replace('/^1 | 1$/', '', profile_card_birthday(sprintf('%02d-01', $i), $editorLang)[0]))];
?>
<?php pe_select('card_tz', $card['tz'], $cardZones, ['label' => $tt('Ora locale', 'Local time'), 'searchable' => true, 'keywords' => 'orologio fuso orario ora']); ?>
<div class="pe-row-2">
    <?php pe_select('card_birth_day', (string)$cardDay, $cardDays, ['label' => $tt('Compleanno', 'Birthday')]); ?>
    <?php pe_select('card_birth_month', (string)$cardMonth, $cardMonths, ['label' => $tt('Mese', 'Month')]); ?>
</div>
<?php pe_group_end(); ?>
<?php endif; ?>

<?php pe_group('grp-views', $tt('Contatore delle visite', 'Views counter'), null, ['keywords' => 'visite views contatore pillola numero']); ?>
<div class="pe-views-preview" aria-hidden="true">
    <span class="bio-pill bio-pill--views" id="peViewsPreview">
        <i class="fa-solid fa-eye"></i><span class="profile-views-count">1.2K</span><span class="profile-views-label"><?php echo pe_h($tt('visite', 'views')); ?></span>
    </span>
</div>
<?php pe_toggle('profile_views_label', $pflag('profile_views_label'), [
    'label' => $tt('Mostra la scritta «visite»', 'Show the word “views”'),
    'description' => $tt('Senza, resta solo il numero.', 'Without it, only the number stays.'),
]); ?>
<?php pe_toggle('profile_views_pill', $pflag('profile_views_pill'), [
    'label' => $tt('Mostra la pillola attorno', 'Show the pill around it'),
    'description' => $tt('Senza, restano icona e numero appoggiati sulla card.', 'Without it, the icon and number sit straight on the card.'),
]); ?>
<?php pe_group_end(); ?>

<?php pe_group('grp-tags', $tt('Tag', 'Tags'), $tt('Etichette colorate, fino a 10.', 'Colored labels, up to 10.'), [
    'keywords' => 'pill pillole etichette tag',
    'action' => '<button type="button" class="pe-btn pe-btn-secondary pe-btn-sm" data-add-item="tags"><i class="fa-solid fa-plus" aria-hidden="true"></i><span>' . pe_h($tt('Aggiungi', 'Add')) . '</span></button>',
]); ?>
<div class="pe-items" data-items="tags"></div>
<?php pe_group_end(); ?>

<?php pe_group('grp-socials', 'Social', $tt('Le icone dei tuoi profili sugli altri siti.', 'Icons linking to your profiles on other sites.'), [
    'keywords' => 'instagram tiktok youtube link social',
    'action' => '<button type="button" class="pe-btn pe-btn-secondary pe-btn-sm" data-add-item="socials"><i class="fa-solid fa-plus" aria-hidden="true"></i><span>' . pe_h($tt('Aggiungi', 'Add')) . '</span></button>',
]); ?>
<div class="pe-items" data-items="socials"></div>
<button type="button" class="pe-goto" data-goto="grp-buttons">
    <i class="fa-solid fa-palette" aria-hidden="true"></i><?php echo pe_h($tt('Card o icone? Cambia l\'aspetto dei social', 'Cards or icons? Change how socials look')); ?><i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
</button>
<?php pe_group_end(); ?>
