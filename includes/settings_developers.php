<?php
/**
 * Impostazioni: la scheda Sviluppatori. Dalla pagina arrivano $mysqli,
 * $userId, $settingsLanguage e $reauthMethod. Le azioni passano da
 * api/developers.php (assets/developers/developers.js).
 */
require_once __DIR__ . '/developers.php';

$devLang = ($settingsLanguage ?? 'it') === 'en' ? 'en' : 'it';
$devT = static fn(string $k): string => auth_h(dev_t($k, $devLang));
?>
<!-- Tab: Sviluppatori -->
<div class="settings-tab-content" id="tab-developers" data-dev data-csrf="<?= auth_h(csrf_token()) ?>" data-lang="<?= $devLang ?>"
    data-copied="<?= $devT('copied') ?>" data-error="<?= $devT('e_error') ?>" data-cancel="<?= $devT('cancel') ?>">
    <div class="dev-msg" data-dev-msg role="status" aria-live="polite" hidden></div>
    <div data-dev-panel><?= dev_panel_html($mysqli, (int)$userId, $devLang) ?></div>

    <dialog class="dev-dialog" data-dev-dialog="key" aria-labelledby="devKeyTitle">
        <form method="dialog" data-dev-form="key_create">
            <h2 id="devKeyTitle"><?= $devT('key_new') ?></h2>
            <p class="dev-form-error" data-dev-error role="alert" hidden></p>
            <label class="dev-field"><span><?= $devT('key_name_l') ?></span><input type="text" name="name" maxlength="40" placeholder="<?= $devT('key_name_ph') ?>" autocomplete="off" required></label>
            <fieldset class="dev-scopes">
                <?php foreach (API_SCOPES as $devScope => $devInfo): ?>
                    <label class="auth-check">
                        <input type="checkbox" name="scopes[]" value="<?= $devScope ?>"<?= $devScope === 'profile:read' ? ' checked disabled' : '' ?>>
                        <span><?= auth_h($devInfo[$devLang === 'en' ? 1 : 0]) ?><small><?= auth_h($devInfo[$devLang === 'en' ? 3 : 2]) ?></small></span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <label class="dev-field"><span><?= $devT('key_expiry') ?></span>
                <select name="expiry">
                    <option value="30d"><?= $devT('exp_30d') ?></option>
                    <option value="1y" selected><?= $devT('exp_1y') ?></option>
                    <option value="never"><?= $devT('exp_never') ?></option>
                </select>
            </label>
            <?php if (in_array($reauthMethod, ['password', 'password_2fa'], true)): ?>
                <label class="dev-field"><span><?= $devT('l_password') ?></span><input type="password" name="confirm_password" autocomplete="current-password" data-no-strength required></label>
            <?php endif; ?>
            <?php if (in_array($reauthMethod, ['2fa', 'password_2fa'], true)): ?>
                <label class="dev-field"><span><?= $devT('l_code') ?></span><input type="text" name="confirm_code" autocomplete="one-time-code" maxlength="32" required></label>
            <?php endif; ?>
            <?php if ($reauthMethod === 'username'): ?>
                <label class="dev-field"><span><?= $devT('l_username') ?></span><input type="text" name="confirm_username" autocomplete="off" maxlength="20" required></label>
            <?php endif; ?>
            <div class="dev-actions">
                <button class="auth-btn" type="button" data-dev-close><?= $devT('cancel') ?></button>
                <button class="auth-btn auth-btn--primary" type="submit"><?= $devT('key_create') ?></button>
            </div>
        </form>
    </dialog>

    <dialog class="dev-dialog" data-dev-dialog="app" aria-labelledby="devAppTitle">
        <form method="dialog" data-dev-form="app_create">
            <h2 id="devAppTitle" data-new="<?= $devT('app_new') ?>" data-edit="<?= $devT('app_edit') ?>"><?= $devT('app_new') ?></h2>
            <p class="dev-form-error" data-dev-error role="alert" hidden></p>
            <input type="hidden" name="id" value="">
            <label class="dev-field"><span><?= $devT('app_name_l') ?></span><input type="text" name="name" maxlength="40" autocomplete="off" required></label>
            <label class="dev-field"><span><?= $devT('app_desc_l') ?></span><input type="text" name="description" maxlength="300" autocomplete="off"></label>
            <label class="dev-field"><span><?= $devT('app_home_l') ?></span><input type="url" name="homepage" maxlength="255" placeholder="https://" autocomplete="off"></label>
            <label class="dev-field"><span><?= $devT('app_uris_l') ?></span><textarea name="redirect_uris" rows="3" spellcheck="false" placeholder="https://…/callback" required></textarea><small><?= $devT('app_uris_h') ?></small></label>
            <fieldset class="dev-scopes" data-dev-type>
                <legend><?= $devT('app_type_l') ?></legend>
                <label class="auth-check"><input type="radio" name="type" value="public" checked><span><?= $devT('app_public') ?><small><?= $devT('app_public_p') ?></small></span></label>
                <label class="auth-check"><input type="radio" name="type" value="confidential"><span><?= $devT('app_conf') ?><small><?= $devT('app_conf_p') ?></small></span></label>
            </fieldset>
            <div class="dev-more" data-dev-more hidden>
                <button class="auth-btn auth-btn--soft" type="button" data-dev-app="app_secret" data-ask="<?= $devT('app_secret_q') ?>"><?= $devT('app_secret_new') ?></button>
                <button class="auth-btn auth-btn--danger" type="button" data-dev-app="app_delete" data-ask="<?= $devT('app_delete_q') ?>"><?= $devT('app_delete') ?></button>
            </div>
            <div class="dev-actions">
                <button class="auth-btn" type="button" data-dev-close><?= $devT('cancel') ?></button>
                <button class="auth-btn auth-btn--primary" type="submit" data-new="<?= $devT('app_create') ?>" data-edit="<?= $devT('app_save') ?>"><?= $devT('app_create') ?></button>
            </div>
        </form>
    </dialog>

    <dialog class="dev-dialog" data-dev-dialog="once" aria-labelledby="devOnceTitle">
        <h2 id="devOnceTitle" data-dev-text data-key="<?= $devT('once_h') ?>" data-secret="<?= $devT('once_h_app') ?>" data-client="<?= $devT('once_h_public') ?>"><?= $devT('once_h') ?></h2>
        <p class="dev-sub" data-dev-text data-key="<?= $devT('once_p') ?>" data-secret="<?= $devT('once_p_app') ?>" data-client=""></p>
        <div data-dev-values data-client="<?= $devT('client_id') ?>" data-secret="<?= $devT('secret') ?>" data-copy="<?= $devT('copy') ?>"></div>
        <p class="dev-note" data-dev-text data-key="<?= $devT('once_key') ?>" data-secret="<?= $devT('once_secret') ?>" data-client="<?= $devT('once_public') ?>" data-dev-note></p>
        <div class="dev-actions"><button class="auth-btn auth-btn--primary" type="button" data-dev-close><?= $devT('done') ?></button></div>
    </dialog>
</div>
