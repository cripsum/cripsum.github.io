<?php
/** Il link di recupero e' stato chiesto. Lo stesso testo che l'account ci sia o no. Dati in $d (authf_card). */
if (!defined('CRIPSUM_AUTH_FLOW')) {
    http_response_code(404);
    exit;
}
?>
<?php $mail = authf_mail_providers((string)$d['email']); ?>
<?= authf_heading(authf_t('inbox_h'), authf_th('forgot_sent', (string)$d['email']), 'fa-regular fa-envelope') ?>
<?= authf_notice_slot($d['notice']) ?>
<?php if ($mail['main']): ?>
    <a class="af-btn af-btn--primary" href="<?= authf_h($mail['main'][1]) ?>" target="_blank" rel="noopener"><span><?= authf_h(authf_t('inbox_open', $mail['main'][0])) ?></span></a>
<?php endif; ?>
<p class="af-small"><?= authf_h(authf_t('inbox_spam')) ?></p>
<?= authf_resend_form('password-dimenticata', authf_t('forgot_again'), (int)($d['wait'] ?? 0), ['email' => (string)$d['email']], (string)$d['note']) ?>
<p class="af-foot"><a href="<?= authf_h(authf_url('password-dimenticata?nuova=1')) ?>"><?= authf_h(authf_t('inbox_other')) ?></a><a href="<?= authf_h(authf_url('accedi')) ?>"><?= authf_h(authf_t('back_login')) ?></a></p>
