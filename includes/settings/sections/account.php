<?php
/** Scheda Account e sicurezza: profilo, email, password, 2FA. Incluso da sections.php, che prepara le variabili. */
if (!isset($currentUser, $userId)) {
    exit;
}

$hasPassword = !empty($currentUser['password']);
$code6 = ['inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'maxlength' => 32, 'spellcheck' => 'false'];

echo st_block('', [
    st_row(['id' => 'settings-profile', 'title' => '@' . $username, 'note' => settings_t('me_p'), 'face' => $profilePic, 'value' => settings_t('profile_go'), 'href' => 'edit-profile#profile']),
]);

echo st_block(settings_t('access_h'), [
    st_row(['id' => 'settings-email', 'title' => 'Email', 'value' => $email, 'open' => 'email']),
    st_row(['id' => 'settings-password', 'title' => 'Password', 'value' => $hasPassword ? '••••••••' : settings_t('password_none'), 'open' => 'password']),
]);

if (!$twofaStatus['has_columns']) {
    echo st_block(settings_t('twofa_h'), [st_row(['id' => 'settings-twofa', 'title' => settings_t('twofa_row'), 'note' => settings_t('twofa_missing')])]);
} else {
    $twofaRows = [st_row([
        'id' => 'settings-twofa',
        'title' => settings_t('twofa_row'),
        'note' => settings_t($twofaStatus['enabled'] ? 'twofa_on_p' : 'twofa_off_p'),
        'value' => settings_t($twofaStatus['enabled'] ? 'twofa_on' : 'twofa_off'),
        'tone' => $twofaStatus['enabled'] ? 'ok' : '',
        'open' => $twofaStatus['enabled'] ? 'twofa-off' : 'twofa-on',
    ])];
    if ($twofaStatus['enabled']) {
        $twofaRows[] = st_row(['id' => 'settings-codes', 'title' => settings_t('codes_h'), 'note' => settings_t('codes_p'), 'open' => 'codes']);
    }
    echo st_block(settings_t('twofa_h'), $twofaRows);
}

// ── Finestre ────────────────────────────────────────────────────────────────
echo st_dialog('email', [
    'title' => settings_t('email_h'),
    'text' => settings_t('email_p'),
    'action' => 'update_email',
    'ok' => settings_t('email_btn'),
    'fields' => st_field('email', settings_t('email_new'), ['type' => 'email', 'attrs' => ['autocomplete' => 'email', 'maxlength' => 190, 'placeholder' => settings_t('email_ph')]])
        . ($hasPassword ? st_password_now($username) : ''),
]);

echo st_dialog('password', [
    'title' => settings_t($hasPassword ? 'password_btn' : 'password_btn_none'),
    'text' => settings_t($hasPassword ? 'password_p' : 'password_p_none'),
    'action' => 'update_password',
    'ok' => settings_t($hasPassword ? 'password_btn' : 'password_btn_none'),
    'fields' => ($hasPassword ? st_password_now($username) : '')
        . st_field('password', settings_t('password_new'), ['type' => 'password', 'strength' => true, 'hint' => settings_t('password_hint'), 'attrs' => ['autocomplete' => 'new-password', 'maxlength' => 128]])
        . st_field('confirm_password', settings_t('password_again'), ['type' => 'password', 'attrs' => ['autocomplete' => 'new-password', 'maxlength' => 128]]),
]);

if ($twofaStatus['enabled'] && $hasPassword) {
    $proof = st_password_now($username) . st_field('twofa_code', settings_t('twofa_code_any'), ['attrs' => ['inputmode' => 'text'] + $code6]);
    echo st_dialog('twofa-off', [
        'title' => settings_t('twofa_stop_ask'),
        'text' => settings_t('twofa_stop_p'),
        'action' => 'disable_2fa',
        'ok' => settings_t('twofa_stop'),
        'danger' => true,
        'fields' => $proof,
    ]);
    echo st_dialog('codes', [
        'title' => settings_t('codes_new'),
        'text' => settings_t('codes_new_p'),
        'action' => 'regenerate_backup_codes',
        'ok' => settings_t('codes_btn'),
        'fields' => $proof,
    ]);
} elseif ($twofaStatus['enabled']) {
    // Chi entra con Google e non ha una password non puo' dimostrare chi e'.
    foreach (['twofa-off' => 'twofa_row', 'codes' => 'codes_h'] as $name => $title) {
        echo st_dialog($name, ['title' => settings_t($title), 'text' => settings_t('need_password')]);
    }
} else {
    echo st_dialog('twofa-code', [
        'title' => settings_t('twofa_scan'),
        'text' => settings_t('twofa_scan_p'),
        'action' => 'enable_2fa',
        'ok' => settings_t('twofa_confirm'),
        'fields' => '<div class="st-qr"><img data-st-qr alt="' . settings_e('twofa_qr') . '" width="180" height="180"><div><span class="st-field__label">' . settings_e('twofa_secret') . '</span>'
            . '<code data-st-secret></code><div class="st-qr__tools"><a class="nx-btn nx-btn--soft nx-btn--sm" data-st-otp>' . settings_e('twofa_open') . '</a><button class="nx-btn nx-btn--outline nx-btn--sm" type="button" data-st-copy>' . settings_e('copy') . '</button></div></div></div>'
            . st_field('twofa_code', settings_t('twofa_code6'), ['attrs' => $code6 + ['placeholder' => '123456']]),
    ]);
}
