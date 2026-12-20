<?php
/**
 * Scheda Statistiche e Rewind. Incluso da sections.php.
 *
 * Le due scelte sono separate di proposito: non farsi contare e non comparire
 * nel Rewind degli altri sono cose diverse, e nessuna deve costringere a
 * rinunciare all'altra.
 */
if (!isset($currentUser, $userId)) {
    exit;
}

if (!rewind_available($mysqli)) {
    echo '<p class="st-empty">' . settings_e('rw_off') . '</p>';

    return;
}

$rwPrefs = rewind_get_prefs($mysqli, $userId);
$rwWindow = rewind_free_window_label(settings_lang());

echo st_block('', [
    rewind_user_can_view($mysqli)
        ? st_row(['title' => settings_t('rw_open'), 'icon' => 'fa-solid fa-play', 'href' => '/' . settings_lang() . '/rewind'])
        : st_row([
            'title' => settings_t('rw_locked'),
            'note' => $rwWindow !== '' ? settings_t('rw_window', $rwWindow) : settings_t('rw_locked_p'),
            'icon' => 'fa-solid fa-lock',
            'end' => '<a class="nx-btn nx-btn--primary nx-btn--sm" href="/' . settings_lang() . '/checkout-premium"><img src="/img/premium.svg" alt="" width="14" height="14">' . settings_e('rw_premium') . '</a>',
        ]),
]);

echo st_block(settings_t('rw_collect'), [
    st_switch_row(['title' => settings_t('rw_tracking'), 'note' => settings_t('rw_tracking_p'), 'on' => $rwPrefs['tracking_enabled'], 'save' => ['action' => 'set_rewind', 'key' => 'tracking']]),
    st_switch_row(['title' => settings_t('rw_friends'), 'note' => settings_t('rw_friends_p'), 'on' => $rwPrefs['share_top_friend'], 'save' => ['action' => 'set_rewind', 'key' => 'friends']]),
]);

echo st_block('', [
    st_row([
        'id' => 'settings-purge',
        'title' => settings_t('rw_purge'),
        'note' => settings_t('rw_purge_p'),
        'danger' => true,
        'do' => ['action' => 'purge_rewind_stats', 'rewind_purge_ack' => '1'],
        'ask' => ['title' => settings_t('rw_purge_ask'), 'text' => settings_t('rw_purge_text'), 'ok' => settings_t('rw_purge_ok'), 'danger' => true],
    ]),
]);
