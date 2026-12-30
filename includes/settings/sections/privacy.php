<?php
/**
 * Scheda Privacy: chi puo' scrivere, conferme di lettura, bloccati, contenuti
 * per adulti. Incluso da sections.php, che prepara le variabili. Le voci dei
 * messaggi sono le stesse della finestra in Amici (includes/social_core.php).
 */
if (!isset($currentUser, $userId)) {
    exit;
}

if (rt_has_table($mysqli, 'private_user_settings')) {
    $social = sc_settings($mysqli, $userId);
    $save = static fn(string $key): array => ['action' => 'set_privacy', 'key' => $key];
    $rows = [
        st_switch_row(['title' => settings_t('pv_friends'), 'note' => settings_t('pv_friends_p'), 'on' => $social['dm_from'] === 'friends', 'save' => $save('friends_only')]),
    ];
    if (rt_has_col($mysqli, 'private_user_settings', 'friend_requests_from')) {
        $rows[] = st_switch_row(['title' => settings_t('pv_requests'), 'note' => settings_t('pv_requests_p'), 'on' => $social['requests_from'] === 'all', 'save' => $save('requests')]);
    }
    $rows[] = st_switch_row(['title' => settings_t('pv_receipts'), 'note' => settings_t('pv_receipts_p'), 'on' => $social['read_receipts'], 'save' => $save('receipts')]);
    $rows[] = st_switch_row(['title' => settings_t('pv_typing'), 'note' => settings_t('pv_typing_p'), 'on' => $social['typing'], 'save' => $save('typing')]);
    // Le chiamate ci sono solo dove sono attive (includes/voice.php).
    require_once __DIR__ . '/../../voice.php';
    $calls = rt_has_col($mysqli, 'private_user_settings', 'calls_from') && voice_ready($mysqli)
        ? ['friends' => settings_t('pv_calls_friends'), 'all' => settings_t('pv_calls_all'), 'none' => settings_t('pv_calls_none')] : [];
    if ($calls) {
        $rows[] = st_row(['title' => settings_t('pv_calls'), 'value' => $calls[$social['calls_from']] ?? '', 'open' => 'calls']);
    }
    echo st_block(settings_t('pv_messages'), $rows, '', 'settings-messages');
    if ($calls) {
        echo st_dialog('calls', [
            'title' => settings_t('pv_calls_title'),
            'action' => 'set_privacy',
            'fields' => '<input type="hidden" name="key" value="calls">' . st_select('value', settings_t('pv_calls'), $calls, $social['calls_from']),
            'ok' => settings_t('pv_calls_btn'),
        ]);
    }
}

if (rt_has_table($mysqli, 'blocked_users')) {
    $blocked = sc_blocked($mysqli, $userId);
    echo st_block(settings_t('pv_people'), [
        st_row(['title' => settings_t('pv_blocked'), 'value' => (string)count($blocked), 'open' => 'blocked', 'attrs' => ['data-st-count' => 'blocked']]),
    ], '', 'settings-blocked');

    $list = '';
    foreach ($blocked as $person) {
        $list .= '<div class="st-fold" data-st-item><div>' . st_row([
            'title' => $person['display_name'],
            'note' => '@' . $person['username'],
            'face' => '/includes/get_pfp.php?id=' . $person['id'],
            'end' => '<button class="nx-btn nx-btn--outline nx-btn--sm" type="button"' . st_attrs([
                'data-st-do' => json_encode(['action' => 'unblock_user', 'user_id' => (string)$person['id']]),
                'data-st-remove' => 'blocked',
                'aria-label' => settings_t('pv_unblock') . ' @' . $person['username'],
            ]) . '>' . settings_e('pv_unblock') . '</button>',
        ]) . '</div></div>';
    }
    echo st_dialog('blocked', [
        'title' => settings_t('pv_blocked'),
        'text' => settings_t($blocked ? 'pv_blocked_p' : 'pv_blocked_none'),
        'body' => $list !== '' ? '<div class="st-card st-card--raised st-scroll">' . $list . '</div>' : '',
    ]);
}

echo st_block(settings_t('adult_group'), [
    st_switch_row([
        'id' => 'settings-adult',
        'title' => settings_t('adult_h'),
        'note' => settings_t('adult_p'),
        'on' => (bool)$nsfw,
        'name' => 'nsfw',
        'save' => ['action' => 'update_nsfw'],
        'attrs' => [
            'data-st-ask' => settings_t('adult_ask'),
            'data-st-ask-text' => settings_t('adult_ask_p'),
            'data-st-ask-ok' => settings_t('adult_ask_ok'),
        ],
    ]),
]);
