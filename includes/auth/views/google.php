<?php
/** Ultimo passaggio di chi si registra con Google: username, eta' e Termini. Dati in $d (authf_card). */
if (!defined('CRIPSUM_AUTH_FLOW')) {
    http_response_code(404);
    exit;
}
?>
<?= authf_heading(authf_t('google_h'), authf_th('google_p', (string)$d['email'])) ?>
<?= authf_notice_slot($d['notice']) ?>
<form class="af-form" method="post" action="<?= authf_h(authf_url('conferma-registrazione')) ?>" data-af-form>
    <?= csrf_field() ?>
    <?= authf_username_field($d, is_string($d['old']['username'] ?? null) ? $d['old']['username'] : (string)($d['suggested'] ?? '')) ?>
    <?= authf_terms($d, 'af-terms') ?>
    <?= authf_submit(authf_t('register_btn')) ?>
</form>
<form class="af-inline af-inline--center" method="post" action="<?= authf_h(authf_url('conferma-registrazione')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="cancel">
    <button class="af-link" type="submit"><?= authf_h(authf_t('cancel')) ?></button>
</form>
