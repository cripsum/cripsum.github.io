<?php
/** Password impostata. Dati in $d (authf_card). */
if (!defined('CRIPSUM_AUTH_FLOW')) {
    http_response_code(404);
    exit;
}
?>
<?= authf_heading(authf_t('setpw_done_h'), authf_h(authf_t('setpw_done_p')), 'fa-solid fa-check', 'ok') ?>
<a class="af-btn af-btn--primary" href="<?= authf_h(authf_url('home')) ?>"><span><?= authf_h(authf_t('go_home')) ?></span></a>
