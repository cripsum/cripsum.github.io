<?php
/**
 * Scheda Notifiche: cosa arriva sul sito, per email e da Poppy. Incluso da
 * sections.php. Tipi e predefiniti in includes/notification_prefs.php.
 *
 * Ogni interruttore si salva da solo. Un canale che l'utente non puo'
 * ricevere (email da verificare, Discord non collegato, Poppy spento) si vede
 * fermo con la scelta che aveva.
 */
if (!isset($currentUser, $userId)) {
    exit;
}

if (!notif_ready($mysqli)) {
    echo '<p class="st-empty">' . settings_e('m_notif_off') . '</p>';

    return;
}

$ntMatrix = notif_matrix($mysqli, $userId);
$ntAvail = notif_user_channels($mysqli, $userId);
$ntLabels = notif_labels(settings_lang());
$ntNames = ['site' => settings_t('nt_site'), 'email' => 'Email', 'dm' => 'Poppy'];
$ntCan = ['site' => true, 'email' => $ntAvail['email'], 'dm' => $ntAvail['dm']];

$ntPoppy = $ntAvail['dm_linked']
    ? (auth_table_exists($mysqli, 'discord_dm_optout') ? [st_switch_row([
        'title' => settings_t('nt_poppy'),
        'note' => settings_t('nt_poppy_p'),
        'icon' => 'fa-brands fa-discord',
        'on' => $ntAvail['dm_master'],
        'save' => ['action' => 'set_poppy'],
        'attrs' => ['data-st-master' => 'dm'],
    ])] : [])
    : [st_row(['title' => settings_t('nt_no_discord'), 'icon' => 'fa-brands fa-discord', 'value' => settings_t('nt_link'), 'href' => '#connections'])];
if (!$ntAvail['email']) {
    $ntPoppy[] = st_row(['title' => settings_t('nt_no_email'), 'icon' => 'fa-regular fa-envelope']);
}
if ($ntPoppy) {
    echo st_block('', $ntPoppy);
}

$ntGroups = [];
foreach (notif_catalog() as $type => $def) {
    $ntGroups[$def['group']][] = $type;
}
foreach ($ntGroups as $group => $types): ?>
    <div class="st-block">
        <div class="st-notif st-notif--head">
            <h3><?= auth_h($ntLabels['groups'][$group] ?? $group) ?></h3>
            <?php foreach ($ntNames as $name): ?><span aria-hidden="true"><?= auth_h($name) ?></span><?php endforeach; ?>
        </div>
        <div class="st-card">
            <?php foreach ($types as $type): ?>
                <div class="st-notif" role="group" aria-label="<?= auth_h($ntLabels[$type][0]) ?>">
                    <div class="st-row__text"><b><?= auth_h($ntLabels[$type][0]) ?></b><small><?= auth_h($ntLabels[$type][1]) ?></small></div>
                    <?php foreach ($ntNames as $channel => $name):
                        $value = $ntMatrix[$type][$channel] ?? null;
                        if (!is_bool($value)): ?>
                            <span class="st-notif__cell is-fixed"><span class="st-notif__name"><?= auth_h($name) ?>: </span><span class="st-notif__fixed"><?= settings_e($value === 'always' ? 'nt_always' : 'nt_never') ?></span></span>
                        <?php else: ?>
                            <label class="st-notif__cell"><span class="st-notif__name"><?= auth_h($name) ?></span><?= st_switch($value, ['action' => 'set_notification', 'type' => $type, 'channel' => $channel], 'on', ['data-st-channel' => $channel, 'disabled' => !$ntCan[$channel]]) ?></label>
                        <?php endif;
                    endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endforeach; ?>

<p class="st-foot"><?= settings_e('nt_locked') ?></p>

<?php if ($ntAvail['email']): ?>
    <button class="nx-btn nx-btn--outline" type="button"<?= st_attrs([
        'data-st-do' => json_encode(['action' => 'update_notifications', 'all_email_off' => '1']),
        'data-st-ask' => settings_t('nt_all_ask'),
        'data-st-ask-text' => settings_t('nt_all_p'),
        'data-st-ask-ok' => settings_t('nt_all_ok'),
    ]) ?>><?= settings_e('nt_all') ?></button>
<?php endif; ?>
