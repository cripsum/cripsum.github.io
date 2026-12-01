<?php
/** Il link di verifica e' scaduto o non c'e'. Dati in $d (authf_card). */
if (!defined('CRIPSUM_AUTH_FLOW')) {
    http_response_code(404);
    exit;
}
?>
<?= authf_heading(authf_t('link_bad_h'), authf_h(authf_t('link_bad_p')), 'fa-solid fa-link-slash', 'bad') ?>
<?= authf_notice_slot($d['notice']) ?>
<form class="af-form" method="post" action="<?= authf_h(authf_url('verifica-email')) ?>" data-af-form>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="resend_email">
    <?= authf_field([
        'name' => 'email', 'label' => authf_t('email'), 'type' => 'email', 'auto' => 'email',
        'value' => is_string($d['old']['email'] ?? null) ? $d['old']['email'] : (string)($d['email'] ?? ''), 'error' => $d['fields']['email'] ?? null,
        'attrs' => ['required' => true, 'maxlength' => '190', 'data-af-email' => true, 'data-af-focus' => true],
    ]) ?>
    <?= authf_submit(authf_t('resend_btn')) ?>
</form>
<p class="af-foot"><a href="<?= authf_h(authf_url('accedi')) ?>"><?= authf_h(authf_t('back_login')) ?></a></p>
