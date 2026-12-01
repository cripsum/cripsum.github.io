<?php
/** La nuova password, da un link di recupero valido. Dati in $d (authf_card). */
if (!defined('CRIPSUM_AUTH_FLOW')) {
    http_response_code(404);
    exit;
}
?>
<?= authf_heading(authf_t('reset_h'), authf_h(authf_t('reset_p'))) ?>
<?= authf_notice_slot($d['notice']) ?>
<form class="af-form" method="post" action="<?= authf_h(authf_url('reset_password')) ?>" data-af-form>
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= authf_h($d['token'] ?? '') ?>">
    <input class="af-hide" type="text" name="account" value="<?= authf_h($d['user']['email'] ?? '') ?>" autocomplete="username" readonly tabindex="-1" aria-hidden="true">
    <?= authf_new_password($d, 'nuova_password', 'ripeti_password', authf_t('reset_new')) ?>
    <?= authf_submit(authf_t('reset_btn')) ?>
</form>
<p class="af-foot af-foot--center"><a href="<?= authf_h(authf_url('accedi')) ?>"><?= authf_h(authf_t('back_login')) ?></a></p>
