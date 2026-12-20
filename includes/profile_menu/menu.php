<?php
/**
 * Il menu dei profili: un pulsante tondo fisso, gemello di quello del volume, e
 * il pannello che apre. Fogli in assets/profile-menu/.
 *
 * Sta in basso a destra; se li' c'e' gia' il volume passa a sinistra. Il lato lo
 * decide il PHP all'apertura e menu.js lo tiene aggiornato (nell'anteprima
 * dell'editor il volume si sposta dal vivo, e li' il pulsante si vede soltanto).
 *
 * Usa le variabili di profile.php.
 */

require_once __DIR__ . '/copy.php';

$pm_t = profile_menu_copy($profileLang);
$pm_h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$pm_preview = isset($_GET['preview_mode']);
// La stessa condizione con cui profile.php mostra il pulsante del volume.
$pm_volume = $hasMusic && !$showAudioPlayer && ($showAudioBtn || ($bgUseVideoAudio && $isBgVideo));
$pm_side = $pm_volume && $audioBtnPosition === 'bottom-right' ? 'left' : 'right';

$pm_name = (string)$profile['username'];
// Su bio l'accesso passa da bio/accedi.php, che riporta a questa pagina.
$pm_login = cripsum_site() === 'bio'
    ? '/accedi?' . http_build_query(['return' => cripsum_safe_return_path((string)($_SERVER['REQUEST_URI'] ?? '/'))])
    : '/' . $profileLang . '/accedi';
$pm_people = CRIPSUM_BIO_PROFILES || cripsum_site() === 'bio' ? cripsum_bio_url() : cripsum_main_url('u/');

/** Una riga del menu: un link se c'e' $href, altrimenti apre la vista $view. */
$pm_row = static function (string $icon, string $label, ?string $href, string $view = '') use ($pm_h): void {
    echo $href !== null ? '<a class="pm-row" href="' . $pm_h($href) . '">' : '<button class="pm-row" type="button" data-pm-go="' . $view . '">';
    echo '<i class="fa-solid ' . $icon . '" aria-hidden="true"></i><span>' . $pm_h($label) . '</span>';
    echo $href !== null ? '</a>' : '<i class="fa-solid fa-chevron-right pm-chevron" aria-hidden="true"></i></button>';
};
/** La testa di una vista: indietro e titolo. */
$pm_head = static function (string $title) use ($pm_h, $pm_t): void {
    echo '<div class="pm-head"><button class="pm-icon" type="button" data-pm-back aria-label="' . $pm_h($pm_t['back']) . '"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></button><h2 tabindex="-1">' . $pm_h($title) . '</h2></div>';
};
?>
<?php /* position nello style: profile.css mette in colonna ogni figlio del body che non la dichiara. */ ?>
<div class="pm" data-side="<?php echo $pm_side; ?>" data-profile-menu style="position: fixed">
    <button class="pm-button" id="profileMenuButton" type="button" aria-label="<?php echo $pm_h($pm_t['menu']); ?>"<?php echo $pm_preview ? ' tabindex="-1"' : ' aria-haspopup="dialog" aria-expanded="false" aria-controls="profileMenu"'; ?>>
        <span class="pm-lines" aria-hidden="true"><b></b><b></b><b></b></span>
    </button>
<?php if (!$pm_preview): ?>
    <dialog class="pm-panel" id="profileMenu" aria-label="<?php echo $pm_h($pm_t['menu']); ?>" tabindex="-1">
        <div class="pm-grip" aria-hidden="true"></div>
        <div class="pm-body">
            <div class="pm-view" data-pm-view="menu">
                <?php
                $pm_row('fa-house', $pm_t['home'], cripsum_main_url($profileLang . '/home'));
                $pm_row('fa-magnifying-glass', $pm_t['search'], null, 'search');
                echo '<hr>';
                if ($canEdit) {
                    $pm_row('fa-pen', $pm_t['edit'], cripsum_editor_url($profileLang, $isOwnProfile ? 0 : (int)$profile['id']));
                }
                ?>
                <button class="pm-row" type="button" data-pm-copy="<?php echo $pm_h($profileUrl); ?>" data-done="<?php echo $pm_h($pm_t['copied']); ?>" data-failed="<?php echo $pm_h($pm_t['copy_failed']); ?>">
                    <i class="fa-solid fa-link" aria-hidden="true"></i><span aria-live="polite"><?php echo $pm_h($pm_t['copy']); ?></span><i class="fa-solid fa-check pm-done" aria-hidden="true"></i>
                </button>
                <?php
                $pm_row('fa-share-nodes', $pm_t['share'], null, 'share');
                if (!$isPremium && !$isOwnProfile) {
                    $pm_row('fa-gift', $pm_t['gift'], cripsum_main_url($profileLang . '/checkout-premium.php?gift_to=' . rawurlencode($pm_name)));
                }
                if (!$isOwnProfile) {
                    echo '<hr>';
                    $pm_row('fa-flag', $pm_t['report'], null, $isLoggedIn ? 'report' : 'login');
                }
                ?>
            </div>

            <div class="pm-view" data-pm-view="share" data-url="<?php echo $pm_h($profileUrl); ?>" data-title="<?php echo $pm_h($displayName); ?>" data-file="<?php echo $pm_h('cripsum-' . $pm_name . '.png'); ?>" hidden>
                <?php $pm_head($pm_t['share']); ?>
                <div class="pm-pad">
                    <svg class="pm-qr" role="img" aria-label="<?php echo $pm_h($pm_t['qr']); ?>"></svg>
                    <div class="pm-field">
                        <span class="pm-link"><?php echo $pm_h((string)preg_replace('~^https?://~', '', $profileUrl)); ?></span>
                        <button class="pm-icon" type="button" data-pm-copy="<?php echo $pm_h($profileUrl); ?>" aria-label="<?php echo $pm_h($pm_t['copy']); ?>" data-done="<?php echo $pm_h($pm_t['copied']); ?>" data-failed="<?php echo $pm_h($pm_t['copy_failed']); ?>"><i class="fa-regular fa-copy" aria-hidden="true"></i></button>
                    </div>
                    <div class="pm-two">
                        <button class="pm-btn" type="button" data-pm-save-qr><i class="fa-solid fa-download" aria-hidden="true"></i><?php echo $pm_h($pm_t['save_qr']); ?></button>
                        <button class="pm-btn pm-btn--full" type="button" data-pm-send hidden><i class="fa-solid fa-arrow-up-from-bracket" aria-hidden="true"></i><?php echo $pm_h($pm_t['send']); ?></button>
                    </div>
                </div>
            </div>

            <div class="pm-view" data-pm-view="search" data-people="<?php echo $pm_h($pm_people); ?>" data-none="<?php echo $pm_h($pm_t['none']); ?>" data-failed="<?php echo $pm_h($pm_t['search_failed']); ?>" data-busy="<?php echo $pm_h($pm_t['too_many']); ?>" data-retry="<?php echo $pm_h($pm_t['retry']); ?>" hidden>
                <?php $pm_head($pm_t['search']); ?>
                <div class="pm-pad">
                    <div class="pm-field">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <input type="search" maxlength="30" autocomplete="off" autocapitalize="none" spellcheck="false" enterkeyhint="search" role="combobox" aria-expanded="false" aria-controls="profileMenuFound" aria-label="<?php echo $pm_h($pm_t['search']); ?>" placeholder="<?php echo $pm_h($pm_t['search_hint']); ?>">
                        <button class="pm-icon" type="button" data-pm-clear aria-label="<?php echo $pm_h($pm_t['clear']); ?>" hidden><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                    </div>
                    <div class="pm-found" id="profileMenuFound" role="listbox" aria-label="<?php echo $pm_h($pm_t['search']); ?>"></div>
                    <div class="pm-note-center" role="status"></div>
                </div>
            </div>
<?php if (!$isOwnProfile): ?>

            <div class="pm-view" data-pm-view="login" hidden>
                <?php $pm_head(sprintf($pm_t['report_who'], $pm_name)); ?>
                <div class="pm-pad">
                    <p class="pm-text"><?php echo $pm_h($pm_t['login_text']); ?></p>
                    <a class="pm-btn pm-btn--full" href="<?php echo $pm_h($pm_login); ?>"><?php echo $pm_h($pm_t['login']); ?></a>
                </div>
            </div>
<?php if ($isLoggedIn): ?>

            <div class="pm-view" data-pm-view="report" hidden>
                <?php $pm_head(sprintf($pm_t['report_who'], $pm_name)); ?>
                <form class="pm-pad" data-user-id="<?php echo (int)$profile['id']; ?>" data-sending="<?php echo $pm_h($pm_t['submitting']); ?>" data-failed="<?php echo $pm_h($pm_t['submit_failed']); ?>" novalidate>
                    <div class="pm-reasons" role="radiogroup" aria-label="<?php echo $pm_h($pm_t['reason']); ?>">
                        <?php /* Gli stessi valori accettati da api/report_profile.php. */ ?>
                        <?php foreach ($pm_t['reasons'] as $pm_value => $pm_label): ?>
                            <label class="pm-reason"><input type="radio" name="reason" value="<?php echo $pm_value; ?>"><?php echo $pm_h($pm_label); ?></label>
                        <?php endforeach; ?>
                    </div>
                    <div class="pm-more"><div><textarea name="detail" maxlength="500" placeholder="<?php echo $pm_h($pm_t['detail']); ?>" aria-label="<?php echo $pm_h($pm_t['detail']); ?>"></textarea></div></div>
                    <p class="pm-small"><?php echo $pm_h(sprintf($pm_t['private'], $pm_name)); ?></p>
                    <p class="pm-error" role="alert" hidden></p>
                    <button class="pm-btn pm-btn--full" type="submit" disabled><?php echo $pm_h($pm_t['submit']); ?></button>
                </form>
            </div>

            <div class="pm-view" data-pm-view="sent" hidden>
                <div class="pm-end">
                    <svg class="pm-tick" viewBox="0 0 54 54" aria-hidden="true"><circle cx="27" cy="27" r="27"/><path d="M16 28l7 7 15-16"/></svg>
                    <h2 tabindex="-1"><?php echo $pm_h($pm_t['sent']); ?></h2>
                    <p><?php echo $pm_h($pm_t['sent_text']); ?></p>
                    <button class="pm-btn" type="button" data-pm-close><?php echo $pm_h($pm_t['close']); ?></button>
                </div>
            </div>
<?php endif; ?>
<?php endif; ?>
        </div>
    </dialog>
<?php endif; ?>
</div>
