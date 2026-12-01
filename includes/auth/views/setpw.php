<?php
/** Una password per chi entra solo con Google. Dati in $d (authf_card). */
if (!defined('CRIPSUM_AUTH_FLOW')) {
    http_response_code(404);
    exit;
}
?>
<?= authf_heading(authf_t('setpw_h'), authf_h(authf_t('setpw_p'))) ?>
<?= authf_notice_slot($d['notice']) ?>
<form class="af-form" method="post" action="<?= authf_h(authf_url('imposta_password')) ?>" data-af-form>
    <?= csrf_field() ?>
    <input class="af-hide" type="text" name="account" value="<?= authf_h($d['user']['email'] ?? '') ?>" autocomplete="username" readonly tabindex="-1" aria-hidden="true">
    <?= authf_new_password($d, 'password', 'repeatPassword', authf_t('reset_new')) ?>
    <?= authf_submit(authf_t('reset_btn')) ?>
</form>
