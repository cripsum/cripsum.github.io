<?php

/**
 * Pannello impostazioni: Notifiche (cosa ricevere su sito, email e Poppy).
 *
 * Incluso da it/impostazioni.php e en/impostazioni.php, che preparano
 * $settingsLanguage e $userId e gestiscono il POST (action
 * update_notifications). Regole e predefiniti in includes/notification_prefs.php.
 *
 * Un canale che l'utente non può ricevere (email non verificata, Discord non
 * collegato, Poppy spento) si vede spento e non si tocca: il suo valore
 * viaggia in un campo nascosto, così salvare non cancella le scelte.
 */

require_once __DIR__ . '/notification_prefs.php';

$ntLang = ($settingsLanguage ?? 'it') === 'en' ? 'en' : 'it';
$ntEn = $ntLang === 'en';
$ntUid = (int)($userId ?? ($_SESSION['user_id'] ?? 0));
$ntReady = isset($mysqli) && $mysqli instanceof mysqli && notif_ready($mysqli);
$ntMatrix = $ntReady ? notif_matrix($mysqli, $ntUid) : [];
$ntAvail = $ntReady ? notif_user_channels($mysqli, $ntUid) : ['email' => false, 'dm' => false, 'dm_linked' => false, 'dm_master' => true];
$ntLabels = notif_labels($ntLang);
$ntDmTable = isset($mysqli) && $mysqli instanceof mysqli && auth_table_exists($mysqli, 'discord_dm_optout');

$ntCopy = $ntEn ? [
    'title' => 'Notifications',
    'desc' => 'Choose what reaches you on the site, by email and from Poppy on Discord.',
    'unavailable' => 'Notification settings are not available yet.',
    'site' => 'Site', 'email' => 'Email', 'dm' => 'Poppy',
    'always' => 'Always',
    'poppy' => 'Poppy can message me on Discord',
    'poppy_hint' => 'The main switch: off, Poppy sends you nothing, whatever the table says.',
    'no_discord' => 'Poppy messages need a linked Discord account.',
    'link_discord' => 'Link Discord',
    'no_email' => 'Emails need a verified address: check it under Email.',
    'locked_title' => 'Security and moderation',
    'locked_text' => 'Sign-ins, password, 2FA, warnings and suspensions always arrive, on the site and by email: they protect your account.',
    'save' => 'Save preferences',
    'all_off' => 'Turn off all emails',
    'site_hint' => 'Site = your inbox, the bell and the pop-ups while you are on the site.',
] : [
    'title' => 'Notifiche',
    'desc' => 'Scegli cosa ti arriva sul sito, per email e da Poppy su Discord.',
    'unavailable' => 'Le preferenze delle notifiche non sono ancora disponibili.',
    'site' => 'Sito', 'email' => 'Email', 'dm' => 'Poppy',
    'always' => 'Sempre',
    'poppy' => 'Poppy può scrivermi su Discord',
    'poppy_hint' => 'L\'interruttore generale: spento, Poppy non ti scrive niente, qualunque cosa dica la tabella.',
    'no_discord' => 'Per i messaggi di Poppy serve un account Discord collegato.',
    'link_discord' => 'Collega Discord',
    'no_email' => 'Per le email serve un indirizzo verificato: controllalo in Email.',
    'locked_title' => 'Sicurezza e moderazione',
    'locked_text' => 'Accessi, password, 2FA, avvisi e sospensioni arrivano sempre, sul sito e per email: proteggono il tuo account.',
    'save' => 'Salva preferenze',
    'all_off' => 'Spegni tutte le email',
    'site_hint' => 'Sito = la posta, la campanella e gli avvisi a comparsa mentre sei sul sito.',
];

$ntH = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$ntCanUse = static fn(string $channel): bool => $channel === 'site' || !empty($ntAvail[$channel]);
?>

<!-- Tab: Notifiche -->
<div class="settings-tab-content" id="tab-notifications">
    <article class="settings-panel auth-reveal">
        <div class="settings-panel__head">
            <h2><?= $ntH($ntCopy['title']) ?></h2>
            <p><?= $ntH($ntCopy['desc']) ?></p>
        </div>

        <?php if (!$ntReady): ?>
            <div class="auth-alert auth-alert--info">
                <i class="fa-solid fa-database"></i>
                <span><?= $ntH($ntCopy['unavailable']) ?></span>
            </div>
        <?php else: ?>
            <form method="POST" action="#notifications" class="notif-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_notifications">

                <?php if ($ntAvail['dm_linked'] && $ntDmTable): ?>
                    <input type="hidden" name="discord_dm_master_field" value="1">
                    <label class="notif-master">
                        <input type="checkbox" class="notif-switch" name="discord_dm_master" value="1" <?= $ntAvail['dm_master'] ? 'checked' : '' ?>>
                        <span>
                            <strong><i class="fa-brands fa-discord" aria-hidden="true"></i> <?= $ntH($ntCopy['poppy']) ?></strong>
                            <small><?= $ntH($ntCopy['poppy_hint']) ?></small>
                        </span>
                    </label>
                <?php elseif (!$ntAvail['dm_linked']): ?>
                    <p class="notif-note"><i class="fa-brands fa-discord" aria-hidden="true"></i> <?= $ntH($ntCopy['no_discord']) ?> <a href="#connections"><?= $ntH($ntCopy['link_discord']) ?></a></p>
                <?php endif; ?>
                <?php if (!$ntAvail['email']): ?>
                    <p class="notif-note"><i class="fa-regular fa-envelope" aria-hidden="true"></i> <?= $ntH($ntCopy['no_email']) ?></p>
                <?php endif; ?>

                <div class="notif-table" role="table" aria-label="<?= $ntH($ntCopy['title']) ?>">
                    <div class="notif-row notif-row--head" role="row">
                        <span role="columnheader"></span>
                        <?php foreach (NOTIF_CHANNELS as $channel): ?>
                            <span class="notif-row__cell" role="columnheader"><?= $ntH($ntCopy[$channel]) ?></span>
                        <?php endforeach; ?>
                    </div>

                    <?php $ntGroup = null; foreach (notif_catalog() as $type => $def):
                        if ($def['group'] !== $ntGroup):
                            $ntGroup = $def['group']; ?>
                            <p class="notif-group" role="row"><span role="rowheader"><?= $ntH($ntLabels['groups'][$ntGroup] ?? $ntGroup) ?></span></p>
                        <?php endif; ?>
                        <div class="notif-row" role="row">
                            <div class="notif-row__info" role="rowheader">
                                <strong><?= $ntH($ntLabels[$type][0]) ?></strong>
                                <small><?= $ntH($ntLabels[$type][1]) ?></small>
                            </div>
                            <?php foreach (NOTIF_CHANNELS as $channel):
                                $value = $ntMatrix[$type][$channel] ?? null;
                                $name = 'notif[' . $type . '][' . $channel . ']'; ?>
                                <div class="notif-row__cell" role="cell">
                                    <span class="notif-row__channel" aria-hidden="true"><?= $ntH($ntCopy[$channel]) ?></span>
                                    <?php if ($value === 'always'): ?>
                                        <span class="notif-always"><?= $ntH($ntCopy['always']) ?></span>
                                    <?php elseif ($value === null): ?>
                                        <span class="notif-none" aria-label="—">—</span>
                                    <?php elseif ($ntCanUse($channel)): ?>
                                        <input type="checkbox" class="notif-switch" name="<?= $ntH($name) ?>" value="1" <?= $value ? 'checked' : '' ?> aria-label="<?= $ntH($ntLabels[$type][0] . ' · ' . $ntCopy[$channel]) ?>">
                                    <?php else: ?>
                                        <?php if ($value): ?><input type="hidden" name="<?= $ntH($name) ?>" value="1"><?php endif; ?>
                                        <input type="checkbox" class="notif-switch" <?= $value ? 'checked' : '' ?> disabled aria-label="<?= $ntH($ntLabels[$type][0] . ' · ' . $ntCopy[$channel]) ?>">
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>

                    <div class="notif-row notif-row--locked" role="row">
                        <div class="notif-row__info" role="rowheader">
                            <strong><i class="fa-solid fa-lock" aria-hidden="true"></i> <?= $ntH($ntCopy['locked_title']) ?></strong>
                            <small><?= $ntH($ntCopy['locked_text']) ?></small>
                        </div>
                        <div class="notif-row__cell" role="cell"><span class="notif-row__channel" aria-hidden="true"><?= $ntH($ntCopy['site']) ?></span><span class="notif-always"><?= $ntH($ntCopy['always']) ?></span></div>
                        <div class="notif-row__cell" role="cell"><span class="notif-row__channel" aria-hidden="true"><?= $ntH($ntCopy['email']) ?></span><span class="notif-always"><?= $ntH($ntCopy['always']) ?></span></div>
                        <div class="notif-row__cell" role="cell"><span class="notif-row__channel" aria-hidden="true"><?= $ntH($ntCopy['dm']) ?></span><span class="notif-none">—</span></div>
                    </div>
                </div>

                <p class="notif-hint"><?= $ntH($ntCopy['site_hint']) ?></p>

                <div class="notif-actions">
                    <button class="auth-btn auth-btn--primary" type="submit"><span><?= $ntH($ntCopy['save']) ?></span></button>
                    <?php if ($ntAvail['email']): ?>
                        <button class="auth-btn auth-btn--soft" type="submit" name="all_email_off" value="1"><span><?= $ntH($ntCopy['all_off']) ?></span></button>
                    <?php endif; ?>
                </div>
            </form>
        <?php endif; ?>
    </article>
</div>
