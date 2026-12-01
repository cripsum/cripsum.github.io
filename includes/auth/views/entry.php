<?php
/** Accedi e Registrati, nella stessa card: si passa dall'una all'altra senza ricaricare. Dati in $d (authf_card). */
if (!defined('CRIPSUM_AUTH_FLOW')) {
    http_response_code(404);
    exit;
}
?>
<?php
$isRegister = ($d['tab'] ?? 'login') === 'register';
$login = $isRegister ? ['fields' => [], 'notice' => null, 'old' => []] : $d;
$register = $isRegister ? $d : ['fields' => [], 'notice' => null, 'old' => []];
$message = (string)($d['message'] ?? '');
$loginNotice = $login['notice'] ?? ($message !== '' ? ['tone' => 'info', 'title' => '', 'html' => authf_h($message)] : null);
$prefill = is_string($_GET['username'] ?? null) ? $_GET['username'] : '';
?>
<nav class="af-switch" data-af-switch data-tab="<?= $isRegister ? 'register' : 'login' ?>">
    <a href="<?= authf_h(authf_url('accedi')) ?>" data-af-tab="login"<?= $isRegister ? '' : ' aria-current="page"' ?>><?= authf_h(authf_t('tab_login')) ?></a>
    <a href="<?= authf_h(authf_url('registrati')) ?>" data-af-tab="register"<?= $isRegister ? ' aria-current="page"' : '' ?>><?= authf_h(authf_t('tab_register')) ?></a>
</nav>

<div class="af-panel" data-af-panel="login"<?= $isRegister ? ' hidden' : '' ?>>
    <?= authf_heading(authf_t('login_h')) ?>
    <?= authf_notice_slot($loginNotice) ?>
    <form class="af-form" method="post" action="<?= authf_h(authf_url('accedi')) ?>" data-af-form>
        <?= csrf_field() ?>
        <?= authf_field([
            'name' => 'email', 'id' => 'login-id', 'label' => authf_t('login_id'), 'auto' => 'username',
            'value' => is_string($login['old']['email'] ?? null) ? $login['old']['email'] : '', 'error' => $login['fields']['email'] ?? null,
            'attrs' => ['required' => true, 'maxlength' => '190', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'data-af-focus' => true],
        ]) ?>
        <?= authf_field([
            'name' => 'password', 'id' => 'login-password', 'label' => authf_t('password'), 'type' => 'password', 'auto' => 'current-password',
            'error' => $login['fields']['password'] ?? null,
            'attrs' => ['required' => true, 'data-no-strength' => true],
            'top' => '<a href="' . authf_h(authf_url('password-dimenticata')) . '">' . authf_h(authf_t('forgot_link')) . '</a>',
        ]) ?>
        <label class="af-check">
            <input type="checkbox" name="remember" value="1" data-af-remember<?= !$login['old'] || isset($login['old']['remember']) ? ' checked' : '' ?>>
            <span><?= authf_h(authf_t('remember')) ?></span>
        </label>
        <?= authf_submit(authf_t('login_btn')) ?>
    </form>
    <div class="af-or"><span><?= authf_h(authf_t('or')) ?></span></div>
    <?= authf_google_button() ?>
</div>

<div class="af-panel" data-af-panel="register"<?= $isRegister ? '' : ' hidden' ?>>
    <?= authf_heading(authf_t('register_h')) ?>
    <?= authf_notice_slot($register['notice'] ?? null) ?>
    <form class="af-form" method="post" action="<?= authf_h(authf_url('registrati')) ?>" data-af-form>
        <?= csrf_field() ?>
        <?= authf_username_field($register, is_string($register['old']['username'] ?? null) ? $register['old']['username'] : $prefill) ?>
        <?php $taken = ($register['fields']['email'] ?? '') === authf_t('f_email_taken'); ?>
        <?= authf_field([
            'name' => 'email', 'id' => 'email', 'label' => authf_t('email'), 'type' => 'email', 'auto' => 'email',
            'value' => is_string($register['old']['email'] ?? null) ? $register['old']['email'] : '', 'error' => $register['fields']['email'] ?? null,
            'attrs' => ['required' => true, 'maxlength' => '190', 'data-af-email' => true],
            'after' => '<p class="af-links" data-af-taken' . ($taken ? '' : ' hidden') . '><a href="' . authf_h(authf_url('accedi')) . '" data-af-tab="login">' . authf_h(authf_t('link_login')) . '</a><a href="' . authf_h(authf_url('password-dimenticata')) . '">' . authf_h(authf_t('link_recover')) . '</a></p>',
        ]) ?>
        <?= authf_new_password($register, 'password', 'repeatPassword', authf_t('password')) ?>
        <?= authf_terms($register, 'af-terms') ?>
        <?php if (!authf_captcha_passed()): ?>
            <div class="af-field af-field--captcha<?= isset($register['fields']['captcha']) ? ' is-bad' : '' ?>" data-field="captcha" data-af-captcha-field>
                <div class="af-captcha" data-af-captcha data-sitekey="<?= authf_h(defined('RECAPTCHA_SITE_KEY') ? RECAPTCHA_SITE_KEY : '') ?>"></div>
                <p class="af-msg" data-af-msg aria-live="polite"><?= authf_h($register['fields']['captcha'] ?? '') ?></p>
            </div>
        <?php endif; ?>
        <?= authf_submit(authf_t('register_btn')) ?>
    </form>
    <div class="af-or"><span><?= authf_h(authf_t('or')) ?></span></div>
    <?= authf_google_button() ?>
</div>
