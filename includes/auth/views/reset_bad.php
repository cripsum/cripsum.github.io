<?php
/** Il link di recupero e' scaduto o gia' usato. Dati in $d (authf_card). */
if (!defined('CRIPSUM_AUTH_FLOW')) {
    http_response_code(404);
    exit;
}
?>
<?= authf_heading(authf_t('reset_bad_h'), authf_h(authf_t('reset_bad_p')), 'fa-solid fa-link-slash', 'bad') ?>
<?= authf_notice_slot($d['notice']) ?>
<a class="af-btn af-btn--primary" href="<?= authf_h(authf_url('password-dimenticata?nuova=1')) ?>"><span><?= authf_h(authf_t('reset_bad_btn')) ?></span></a>
<p class="af-foot af-foot--center"><a href="<?= authf_h(authf_url('accedi')) ?>"><?= authf_h(authf_t('back_login')) ?></a></p>
