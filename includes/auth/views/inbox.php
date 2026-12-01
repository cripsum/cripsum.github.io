<?php
/** «Controlla la tua casella»: dopo la registrazione, o dopo aver chiesto un nuovo link. Dati in $d (authf_card). */
if (!defined('CRIPSUM_AUTH_FLOW')) {
    http_response_code(404);
    exit;
}
?>
<?php
$email = (string)$d['email'];
$own = !empty($d['own']);
$failed = !empty($d['failed']);
$mail = authf_mail_providers($email);
?>
<?= authf_heading(authf_t('inbox_h'), authf_th($failed ? 'inbox_failed' : ($own ? 'inbox_own' : 'inbox_generic'), $email), $failed ? 'fa-solid fa-triangle-exclamation' : 'fa-regular fa-envelope', $failed ? 'bad' : '') ?>
<?= authf_notice_slot($d['notice']) ?>
<?php if ($mail['main']): ?>
    <a class="af-btn af-btn--primary" href="<?= authf_h($mail['main'][1]) ?>" target="_blank" rel="noopener"><span><?= authf_h(authf_t('inbox_open', $mail['main'][0])) ?></span></a>
<?php endif; ?>
<div class="af-mails">
    <?php foreach ($mail['others'] as [$label, $href]): ?>
        <a href="<?= authf_h($href) ?>" target="_blank" rel="noopener"><?= authf_h($label) ?></a>
    <?php endforeach; ?>
</div>
<p class="af-small"><?= authf_h(authf_t('inbox_spam')) ?></p>
<?= authf_resend_form('verifica-email', authf_t('inbox_resend'), (int)($d['wait'] ?? 0), ['action' => 'resend'], (string)$d['note']) ?>
<?php if ($own): ?>
    <form class="af-inline" method="post" action="<?= authf_h(authf_url('verifica-email')) ?>" data-af-form data-af-check>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="check">
        <button class="af-link" type="submit"><?= authf_h(authf_t('inbox_check')) ?></button>
        <a href="<?= authf_h(authf_url('accedi')) ?>"><?= authf_h(authf_t('back_login')) ?></a>
        <p class="af-msg" data-af-msg aria-live="polite"></p>
    </form>
<?php else: ?>
    <p class="af-foot"><a href="<?= authf_h(authf_url('verifica-email?nuova=1')) ?>"><?= authf_h(authf_t('inbox_other')) ?></a><a href="<?= authf_h(authf_url('accedi')) ?>"><?= authf_h(authf_t('back_login')) ?></a></p>
<?php endif; ?>
<?php if (!empty($d['signup'])): ?>
    <details class="af-more"<?= $d['fields'] ? ' open' : '' ?>>
        <summary><?= authf_h(authf_t('inbox_wrong')) ?></summary>
        <form class="af-form" method="post" action="<?= authf_h(authf_url('verifica-email')) ?>" data-af-form>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="change_email">
            <?= authf_field([
                'name' => 'email', 'id' => 'change-email', 'label' => authf_t('email'), 'type' => 'email', 'auto' => 'email',
                'value' => is_string($d['old']['email'] ?? null) ? $d['old']['email'] : $email, 'error' => $d['fields']['email'] ?? null,
                'attrs' => ['required' => true, 'maxlength' => '190', 'data-af-email' => true],
            ]) ?>
            <button class="af-btn af-btn--soft" type="submit" data-af-submit><span><?= authf_h(authf_t('inbox_change')) ?></span></button>
        </form>
    </details>
<?php endif; ?>
