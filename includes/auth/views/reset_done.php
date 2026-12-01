<?php
/** La password e' cambiata. Dati in $d (authf_card). */
if (!defined('CRIPSUM_AUTH_FLOW')) {
    http_response_code(404);
    exit;
}
?>
<?= authf_heading(authf_t('reset_done_h'), authf_h(authf_t('reset_done_p')), 'fa-solid fa-check', 'ok') ?>
<a class="af-btn af-btn--primary" href="<?= authf_h(authf_url('accedi')) ?>"><span><?= authf_h(authf_t('login_btn')) ?></span></a>
