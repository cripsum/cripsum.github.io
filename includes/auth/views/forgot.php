<?php
/** Password dimenticata: si chiede il link. Dati in $d (authf_card). */
if (!defined('CRIPSUM_AUTH_FLOW')) {
    http_response_code(404);
    exit;
}
?>
<?= authf_heading(authf_t('forgot_h'), authf_h(authf_t('forgot_p'))) ?>
<?= authf_notice_slot($d['notice']) ?>
<form class="af-form" method="post" action="<?= authf_h(authf_url('password-dimenticata')) ?>" data-af-form>
    <?= csrf_field() ?>
    <?= authf_field([
        'name' => 'email', 'label' => authf_t('email'), 'type' => 'email', 'auto' => 'email',
        'value' => is_string($d['old']['email'] ?? null) ? $d['old']['email'] : '', 'error' => $d['fields']['email'] ?? null,
        'attrs' => ['required' => true, 'maxlength' => '190', 'data-af-email' => true, 'data-af-focus' => true],
    ]) ?>
    <?= authf_submit(authf_t('forgot_btn')) ?>
</form>
<p class="af-foot af-foot--center"><a href="<?= authf_h(authf_url('accedi')) ?>"><?= authf_h(authf_t('back_login')) ?></a></p>
