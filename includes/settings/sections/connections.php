<?php
/** Scheda Connessioni: Discord. Incluso da sections.php, che prepara le variabili. */
if (!isset($currentUser, $userId, $discordConnected)) {
    exit;
}

if (!$discordConnected) {
    ?>
    <div class="st-block" id="settings-discord">
        <div class="st-card st-hero">
            <span class="st-row__icon st-row__icon--discord"><i class="fa-brands fa-discord" aria-hidden="true"></i></span>
            <h3>Discord</h3>
            <p><?= settings_e('discord_why') ?></p>
            <a class="nx-btn nx-btn--primary" href="<?= auth_h($connectDiscordUrl) ?>"><?= settings_e('discord_link') ?></a>
        </div>
    </div>
    <?php
    return;
}

$discordNote = '@' . $discordUsername . ($discordConnectedAt ? ', ' . settings_t('discord_since', date(settings_lang() === 'en' ? 'M j, Y' : 'd/m/Y', strtotime((string)$discordConnectedAt))) : '');
$discordLead = $discordAvatarUrl ? ['face' => $discordAvatarUrl] : ['icon' => 'fa-brands fa-discord'];

echo st_block('Discord', [
    st_row($discordLead + [
        'title' => $discordDisplayName,
        'note' => $discordNote,
        'end' => '<button class="nx-btn nx-btn--danger nx-btn--sm" type="button"' . st_attrs([
            'data-st-do' => json_encode(['action' => 'unlink_discord']),
            'data-st-ask' => settings_t('discord_stop_ask'),
            'data-st-ask-text' => settings_t('discord_stop_p'),
            'data-st-ask-ok' => settings_t('discord_stop'),
            'data-st-ask-danger' => true,
        ]) . '>' . settings_e('discord_stop') . '</button>',
    ]),
    st_switch_row(['title' => settings_t('discord_name'), 'note' => settings_t('discord_name_p'), 'on' => (bool)$discordUseDisplayName, 'save' => ['action' => 'set_discord', 'key' => 'name']]),
    st_switch_row(['title' => settings_t('discord_avatar'), 'note' => settings_t('discord_avatar_p'), 'on' => (bool)$discordUseAvatar, 'save' => ['action' => 'set_discord', 'key' => 'avatar']]),
], '', 'settings-discord');

echo st_block('', [
    // Senza le preferenze delle notifiche l'interruttore di Poppy sta qui.
    !$notifReady && $discordDmAvailable
        ? st_switch_row(['title' => settings_t('nt_poppy'), 'note' => settings_t('nt_poppy_p'), 'on' => $discordDmNotices, 'save' => ['action' => 'set_poppy']])
        : st_row(['title' => settings_t('nt_poppy'), 'note' => settings_t('discord_poppy_where'), 'href' => '#notifications']),
    st_row(['title' => settings_t('discord_again'), 'note' => settings_t('discord_again_p'), 'href' => $connectDiscordUrl]),
]);
