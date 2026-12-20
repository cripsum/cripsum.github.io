<?php
/**
 * Scheda Stato dell'account: livello, avvisi attivi con il loro ricorso,
 * provvedimenti passati. Incluso da sections.php, che prepara le variabili.
 * I provvedimenti vengono da includes/moderation.php, i ricorsi da
 * includes/moderation_appeals.php.
 */
if (!isset($currentUser, $userId, $standingSummary)) {
    exit;
}

require_once __DIR__ . '/../../moderation_appeals.php';

$stLevel = max(0, min(4, (int)($standingSummary['standing']['level'] ?? 0)));
$stColor = (string)($standingSummary['standing']['color'] ?? '#30d158');
$stActive = $standingSummary['active_warnings'] ?? [];
$stPast = array_values(array_filter($standingSummary['history'] ?? [], static fn(array $item): bool => empty($item['is_active'])));
$stMuted = !empty($standingSummary['is_muted']);
$stPoints = (int)($standingSummary['active_points'] ?? 0);

$stDate = static fn(?string $value): string => $value ? date(settings_lang() === 'en' ? 'M j, Y' : 'd/m/Y', strtotime($value)) : '';
$stTypes = ['warn' => 'sd_warn', 'mute' => 'sd_mute_t', 'unmute' => 'sd_unmute', 'ban' => 'sd_ban', 'unban' => 'sd_unban'];

$stAppealsOn = appeals_ready($mysqli);
$stTargets = $stAppealsOn ? appeal_targets($mysqli, $userId) : [];
$stAppeals = $stAppealsOn ? appeal_user_appeals($mysqli, $userId) : [];
$stText = appeal_copy(settings_lang());
$stDialogs = '';

/** Il ricorso di un provvedimento: gia' inviato, da inviare (apre una finestra) o fuori tempo. */
$stAppeal = static function (int $actionId) use ($stAppealsOn, $stTargets, $stAppeals, $stText, $stDate, &$stDialogs): string {
    $key = 'action:' . $actionId;
    if (isset($stAppeals[$key])) {
        $appeal = $stAppeals[$key];
        $status = isset($stText[$appeal['status']]) ? (string)$appeal['status'] : 'pending';
        $when = $stDate($status === 'pending' ? $appeal['created_at'] : ($appeal['decided_at'] ?? $appeal['created_at']));
        $icon = ['pending' => 'fa-hourglass-half', 'accepted' => 'fa-circle-check', 'rejected' => 'fa-circle-xmark'][$status] ?? 'fa-hourglass-half';

        return '<div class="st-case__appeal is-' . auth_h($status) . '"><p><i class="fa-solid ' . $icon . '" aria-hidden="true"></i> ' . auth_h(sprintf($stText[$status], $when)) . '</p>'
            . (!empty($appeal['staff_reply']) ? '<p class="st-case__reply"><b>' . auth_h($stText['reply']) . '</b><br>' . nl2br(auth_h((string)$appeal['staff_reply'])) . '</p>' : '')
            . '<button class="st-toggle" type="button" data-st-expand aria-expanded="false" aria-controls="st-appeal-' . $actionId . '">' . auth_h($stText['yours']) . '<i class="fa-solid fa-chevron-down st-row__chev" aria-hidden="true"></i></button>'
            . '<div class="st-more" id="st-appeal-' . $actionId . '" inert><div><p>' . nl2br(auth_h((string)$appeal['message'])) . '</p></div></div></div>';
    }
    if (!$stAppealsOn || !isset($stTargets[$key])) {
        return '';
    }
    if (empty($stTargets[$key]['within_window'])) {
        return '<p class="st-case__meta">' . auth_h($stText['window']) . '</p>';
    }

    $stDialogs .= st_dialog('appeal-' . $actionId, [
        'title' => $stText['open'],
        'text' => $stText['intro'],
        'action' => 'submit_appeal',
        'ok' => $stText['send'],
        'fields' => '<input type="hidden" name="appeal_target" value="' . auth_h($key) . '">'
            . st_textarea('appeal_message', $stText['label'], '', [
                'rows' => 6,
                'hint' => sprintf($stText['counter'], APPEAL_MIN_LENGTH, APPEAL_MAX_LENGTH),
                'attrs' => ['maxlength' => APPEAL_MAX_LENGTH, 'placeholder' => $stText['placeholder']],
            ])
            . st_check('appeal_confirm', $stText['confirm'], ['required' => true]),
    ]);

    return '<button class="nx-btn nx-btn--outline nx-btn--sm" type="button" data-st-open="appeal-' . $actionId . '" aria-haspopup="dialog">' . auth_h($stText['open']) . '</button>';
};

/** Un provvedimento: titolo, motivo, date, ricorso. */
$stCase = static fn(string $title, string $reason, array $meta, string $icon, string $tone, string $extra = ''): string
    => '<div class="st-case"><span class="st-row__icon' . ($tone !== '' ? ' is-' . $tone : '') . '"><i class="fa-solid ' . $icon . '" aria-hidden="true"></i></span><div class="st-case__text">'
        . '<b>' . auth_h($title) . '</b>' . ($reason !== '' ? '<p>' . auth_h($reason) . '</p>' : '')
        . '<p class="st-case__meta">' . auth_h(implode(', ', array_filter($meta))) . '</p>' . $extra . '</div></div>';
?>
<div class="st-state" style="--st-level: <?= auth_h($stColor) ?>">
    <div class="st-state__top">
        <span class="st-state__mark"><i class="fa-solid <?= $stLevel === 0 && !$stMuted ? 'fa-check' : ($stLevel === 4 ? 'fa-ban' : 'fa-exclamation') ?>" aria-hidden="true"></i></span>
        <p><b><?= settings_e('sd_h' . $stLevel) ?></b><span><?= $stPoints > 0 ? ($stPoints === 1 ? settings_e('sd_point') : settings_e('sd_points', $stPoints)) : settings_e($stMuted || $stLevel > 0 ? 'sd_issue' : 'sd_ok') ?></span></p>
    </div>
    <ol class="st-scale" aria-label="<?= settings_e('sd_scale') ?>">
        <?php for ($step = 0; $step < 5; $step++): ?>
            <li class="<?= $step === $stLevel ? 'is-now' : ($step < $stLevel ? 'is-past' : '') ?>"<?= $step === $stLevel ? ' aria-current="step"' : '' ?>><?= settings_e('sd_step' . $step) ?></li>
        <?php endfor; ?>
    </ol>
</div>
<?php
if ($stMuted || $stActive) {
    $cases = '';
    if ($stMuted) {
        $until = $standingSummary['muted_until'] ?? null;
        $cases .= $stCase(settings_t('sd_mute'), (string)($standingSummary['mute_info']['reason'] ?? ''), [$until ? settings_t('sd_until', $stDate($until)) : settings_t('sd_forever')], 'fa-comment-slash', 'medium', '<p class="st-case__meta">' . settings_e('sd_mute_p') . '</p>');
    }
    foreach ($stActive as $warn) {
        $cases .= $stCase(
            settings_t('sd_warn'),
            (string)$warn['reason'],
            [$stDate($warn['created_at']), settings_t('sd_severity', mb_strtolower(mod_severity_label((string)$warn['severity'], settings_lang()))), $warn['expires_at'] ? settings_t('sd_expires', $stDate($warn['expires_at'])) : settings_t('sd_forever')],
            'fa-triangle-exclamation',
            in_array($warn['severity'], ['high', 'medium'], true) ? (string)$warn['severity'] : 'low',
            $stAppeal((int)$warn['id'])
        );
    }
    echo '<div class="st-block" id="settings-warnings"><h3>' . settings_e('sd_active') . '</h3><div class="st-card">' . $cases . '</div></div>';
}

if ($stPast) {
    $cases = '';
    foreach ($stPast as $past) {
        $state = !empty($past['is_revoked']) ? settings_t('sd_revoked') : (!empty($past['is_expired']) ? settings_t('sd_expired') : '');
        $cases .= $stCase(
            isset($stTypes[$past['action_type']]) ? settings_t($stTypes[$past['action_type']]) : ucfirst((string)$past['action_type']),
            (string)$past['reason'],
            [$stDate($past['created_at']), $state, (string)($past['revoke_reason'] ?? '')],
            'fa-clock-rotate-left',
            '',
            isset($stAppeals['action:' . (int)$past['id']]) ? $stAppeal((int)$past['id']) : ''
        );
    }
    ?>
    <div class="st-block">
        <div class="st-card">
            <button class="st-row" type="button" data-st-expand aria-expanded="false" aria-controls="st-past">
                <span class="st-row__text"><b><?= settings_e('sd_past') ?></b></span>
                <span class="st-row__value"><?= count($stPast) ?></span>
                <i class="fa-solid fa-chevron-down st-row__chev" aria-hidden="true"></i>
            </button>
            <div class="st-more" id="st-past" inert><div><?= $cases ?></div></div>
        </div>
    </div>
    <?php
}

echo st_block(settings_t('sd_rules'), [
    st_row(['title' => settings_t('sd_tos'), 'href' => 'tos']),
    st_row(['title' => settings_t('sd_chat'), 'href' => 'chat-policy']),
    st_row(['title' => settings_t('sd_help'), 'note' => settings_t($stActive ? 'sd_help_appeal' : 'sd_help_p'), 'href' => 'supporto']),
]);
echo $stDialogs;
