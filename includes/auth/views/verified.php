<?php
/** Email verificata da un browser che non aspettava nessun account: si passa dal login. Dati in $d (authf_card). */
if (!defined('CRIPSUM_AUTH_FLOW')) {
    http_response_code(404);
    exit;
}
?>
<?= authf_heading(authf_t('verified_h'), authf_h(authf_t(!empty($d['already']) ? 'already_p' : 'verified_p')), 'fa-solid fa-check', 'ok') ?>
<a class="af-btn af-btn--primary" href="<?= authf_h(authf_url('accedi')) ?>"><span><?= authf_h(authf_t('login_btn')) ?></span></a>
