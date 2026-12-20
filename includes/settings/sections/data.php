<?php
/**
 * Scheda Dati ed eliminazione: copia dei dati e chiusura dell'account. Incluso
 * da sections.php, che prepara le variabili. Le regole sono in
 * includes/account_data_helpers.php.
 */
if (!isset($currentUser, $userId, $accountFeaturesReady)) {
    exit;
}

if (!$accountFeaturesReady) {
    echo '<p class="st-empty">' . settings_e('m_unavailable') . '</p>';

    return;
}

$daDate = static fn(?string $value): string => date(settings_lang() === 'en' ? 'M j, Y' : 'd/m/Y', strtotime((string)$value));

// ── Copia dei dati ──────────────────────────────────────────────────────────
$daRows = [];
if ($latestExport) {
    $size = number_format((int)$latestExport['file_size'] / 1048576, 2, settings_lang() === 'en' ? '.' : ',', '');
    $format = account_export_format_of((string)$latestExport['file_name']) === 'json' ? 'JSON' : mb_strtolower(settings_t('da_txt'));
    $daRows[] = st_row([
        'title' => settings_t('da_ready'),
        'note' => settings_t('da_ready_p', $size, $format, $daDate($latestExport['expires_at'])),
        'icon' => 'fa-solid fa-file-zipper',
        'end' => '<a class="nx-btn nx-btn--primary nx-btn--sm" href="/api/download_data_export.php">' . settings_e('download') . '</a>',
    ]);
}
$daAsk = ['id' => 'settings-data', 'title' => settings_t($latestExport ? 'da_again' : 'da_new')];
$daRows[] = $exportCooldown > 0
    ? st_row($daAsk + ['note' => settings_t('da_wait', account_format_duration($exportCooldown, settings_lang()))])
    : st_row($daAsk + ['note' => settings_t('da_new_p'), 'open' => 'export']);
echo st_block(settings_t('da_h'), $daRows);

if ($exportCooldown <= 0) {
    echo st_dialog('export', [
        'title' => settings_t('da_new'),
        'text' => settings_t('da_new_p'),
        'action' => 'request_data_export',
        'ok' => settings_t('da_btn'),
        'fields' => st_checks(settings_t('da_format'), [
            st_check('export_format', settings_t('da_txt'), ['type' => 'radio', 'value' => 'txt', 'note' => settings_t('da_txt_p'), 'checked' => true]),
            st_check('export_format', 'JSON', ['type' => 'radio', 'value' => 'json', 'note' => settings_t('da_json_p')]),
        ]) . st_reauth_fields($currentUser),
    ]);
}

// ── Eliminazione ────────────────────────────────────────────────────────────
if (!empty($deletionState)) {
    echo st_block(settings_t('de_h'), [st_row([
        'id' => 'settings-delete',
        'title' => settings_t('de_pending'),
        'note' => settings_t('de_pending_p', $daDate($deletionState['scheduled_for'])),
        'icon' => 'fa-solid fa-hourglass-half',
        'end' => '<button class="nx-btn nx-btn--primary nx-btn--sm" type="button"' . st_attrs(st_do(['action' => 'cancel_account_deletion'])) . '>' . settings_e('de_keep') . '</button>',
    ])]);

    return;
}

echo st_block(settings_t('de_h'), [st_row([
    'id' => 'settings-delete',
    'title' => settings_t('de_row'),
    'note' => settings_t('de_row_p', ACCOUNT_DELETION_GRACE_DAYS),
    'danger' => true,
    'open' => 'delete',
])]);

echo st_dialog('delete', [
    'title' => settings_t('de_ask'),
    'text' => settings_t('de_first'),
    'action' => 'request_account_deletion',
    'ok' => settings_t('de_btn'),
    'danger' => true,
    'fields' => '<ol class="st-steps"><li>' . settings_e('de_1') . '</li><li>' . settings_e('de_2', ACCOUNT_DELETION_GRACE_DAYS) . '</li><li>' . settings_e('de_3') . '</li></ol>'
        . st_reauth_fields($currentUser)
        . st_check('confirm_understand', settings_t('de_ack'), ['required' => true]),
]);
