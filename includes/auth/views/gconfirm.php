<?php
/** Accesso con Google di un account che ha anche una password. Dati in $d (authf_card). */
if (!defined('CRIPSUM_AUTH_FLOW')) {
    http_response_code(404);
    exit;
}
?>
<?= authf_heading(authf_t('gconfirm_h'), authf_h(authf_t('gconfirm_p'))) ?>
<?= authf_notice_slot($d['notice']) ?>
<form class="af-form" method="post" action="<?= authf_h(authf_url('confirm-google-password')) ?>" data-af-form>
    <?= csrf_field() ?>
    <div class="af-who"><b><?= authf_h($d['user']['username'] ?? '') ?></b><span><?= authf_h($d['user']['email'] ?? '') ?></span></div>
    <input class="af-hide" type="text" name="account" value="<?= authf_h($d['user']['email'] ?? '') ?>" autocomplete="username" readonly tabindex="-1" aria-hidden="true">
    <?= authf_field([
        'name' => 'password', 'label' => authf_t('password'), 'type' => 'password', 'auto' => 'current-password', 'error' => $d['fields']['password'] ?? null,
        'attrs' => ['required' => true, 'data-no-strength' => true, 'data-af-focus' => true],
        'top' => '<a href="' . authf_h(authf_url('password-dimenticata')) . '">' . authf_h(authf_t('forgot_link')) . '</a>',
    ]) ?>
    <?= authf_submit(authf_t('gconfirm_btn')) ?>
</form>
<p class="af-foot af-foot--center"><a href="<?= authf_h(authf_url('accedi')) ?>"><?= authf_h(authf_t('back_login')) ?></a></p>
