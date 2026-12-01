<?php
/** Il codice della 2FA: sei caselle, o uno dei codici di backup. Dati in $d (authf_card). */
if (!defined('CRIPSUM_AUTH_FLOW')) {
    http_response_code(404);
    exit;
}
?>
<?php $backup = !empty($d['backup']); ?>
<div class="af-panel" data-af-pane="app"<?= $backup ? ' hidden' : '' ?>>
    <?= authf_heading(authf_t('twofa_h'), authf_h(authf_t('twofa_p'))) ?>
    <?= authf_notice_slot($backup ? null : $d['notice']) ?>
    <form class="af-form" method="post" action="<?= authf_h(authf_url('verifica-2fa')) ?>" data-af-form>
        <?= csrf_field() ?>
        <input type="hidden" name="mode" value="app">
        <div class="af-field af-field--otp<?= !$backup && isset($d['fields']['twofa_code']) ? ' is-bad' : '' ?>" data-field="twofa_code">
            <label class="af-hide" for="af-otp"><?= authf_h(authf_t('twofa_code')) ?></label>
            <div class="af-otp" data-af-otp-box>
                <input class="af-control af-otp__input" id="af-otp" name="twofa_code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" required aria-describedby="af-otp-msg" data-af-otp data-af-focus="always"<?= !$backup && isset($d['fields']['twofa_code']) ? ' aria-invalid="true"' : '' ?>>
                <span class="af-otp__cells" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></span>
            </div>
            <p class="af-msg" id="af-otp-msg" data-af-msg aria-live="polite"><?= authf_h($backup ? '' : ($d['fields']['twofa_code'] ?? '')) ?></p>
        </div>
        <?= authf_submit(authf_t('twofa_btn')) ?>
    </form>
    <p class="af-foot"><a href="<?= authf_h(authf_url('verifica-2fa?backup=1')) ?>" data-af-pane-to="backup"><?= authf_h(authf_t('twofa_to_backup')) ?></a><a href="<?= authf_h(authf_url('accedi')) ?>"><?= authf_h(authf_t('back_login')) ?></a></p>
</div>
<div class="af-panel" data-af-pane="backup"<?= $backup ? '' : ' hidden' ?>>
    <?= authf_heading(authf_t('twofa_backup_h'), authf_h(authf_t('twofa_backup_p'))) ?>
    <?= authf_notice_slot($backup ? $d['notice'] : null) ?>
    <form class="af-form" method="post" action="<?= authf_h(authf_url('verifica-2fa')) ?>" data-af-form>
        <?= csrf_field() ?>
        <input type="hidden" name="mode" value="backup">
        <?= authf_field([
            'name' => 'twofa_code', 'id' => 'backup', 'label' => authf_t('twofa_backup'), 'auto' => 'off', 'error' => $backup ? ($d['fields']['twofa_code'] ?? null) : null,
            'attrs' => ['required' => true, 'maxlength' => '20', 'autocapitalize' => 'characters', 'spellcheck' => 'false', 'placeholder' => 'XXXX-XXXX-XXXX', 'data-af-focus' => 'always', 'data-af-backup' => true],
        ]) ?>
        <?= authf_submit(authf_t('twofa_btn')) ?>
    </form>
    <p class="af-foot"><a href="<?= authf_h(authf_url('verifica-2fa')) ?>" data-af-pane-to="app"><?= authf_h(authf_t('twofa_to_app')) ?></a><a href="<?= authf_h(authf_url('accedi')) ?>"><?= authf_h(authf_t('back_login')) ?></a></p>
</div>
