<?php
/** Scheda Dispositivi: le sessioni attive. Incluso da sections.php, che prepara le variabili. */
if (!isset($currentUser, $userId, $deviceSessions)) {
    exit;
}

$deviceEn = settings_lang() === 'en';
$deviceDate = static fn(?string $value): string => $value && strtotime($value) ? date($deviceEn ? 'M j, Y, H:i' : 'd/m/Y, H:i', strtotime($value)) : '—';

$deviceSeen = static function (?string $value) use ($deviceDate): string {
    $time = $value ? strtotime($value) : false;
    if ($time === false) {
        return '—';
    }
    $ago = max(0, time() - $time);

    return match (true) {
        $ago < 120 => settings_t('dev_now'),
        $ago < 3600 => settings_t('dev_min', intdiv($ago, 60)),
        $ago < 7200 => settings_t('dev_hour'),
        $ago < 86400 => settings_t('dev_hours', intdiv($ago, 3600)),
        $ago < 172800 => settings_t('dev_day'),
        $ago < 604800 => settings_t('dev_days', intdiv($ago, 86400)),
        default => $deviceDate($value),
    };
};

/** Citta', regione e paese, senza ripetizioni (Roma, Roma). */
$devicePlace = static function (?array $location, bool $short = false): string {
    if (!$location) {
        return '';
    }
    if (!empty($location['is_local'])) {
        return settings_t('dev_local');
    }
    $parts = [];
    foreach ($short ? ['city', 'country'] : ['city', 'region', 'country'] as $key) {
        $part = trim((string)($location[$key] ?? ''));
        if ($part !== '' && !in_array(mb_strtolower($part), array_map('mb_strtolower', $parts), true)) {
            $parts[] = $part;
        }
    }

    return implode(', ', $parts);
};

if (!$deviceSessionsAvailable || !$deviceSessions) {
    echo '<p class="st-empty">' . settings_e($deviceSessionsAvailable ? 'dev_none' : 'm_devices_off') . '</p>';

    return;
}

$deviceOthers = 0;
?>
<div class="st-block">
    <div class="st-card">
        <?php foreach ($deviceSessions as $device):
            $deviceCurrent = !empty($device['is_current']);
            $deviceOthers += $deviceCurrent ? 0 : 1;
            $deviceIcon = ['mobile' => 'fa-mobile-screen-button', 'tablet' => 'fa-tablet-screen-button'][$device['device_type'] ?? ''] ?? 'fa-display';
            $deviceLocation = is_array($device['location'] ?? null) ? $device['location'] : null;
            $deviceName = (string)($device['device_name'] ?? '') ?: settings_t('dev_unknown');
            $deviceWhere = $devicePlace($deviceLocation, true);
            $devicePanel = 'st-device-' . (int)$device['id'];
            $deviceFacts = array_filter([
                'Browser' => (string)($device['browser'] ?? ''),
                settings_t('dev_system') => (string)($device['os'] ?? ''),
                settings_t('dev_ip') => (string)($device['ip_address'] ?? ''),
                settings_t('dev_place') => $devicePlace($deviceLocation),
                settings_t('dev_network') => trim((string)($deviceLocation['network'] ?? '')),
                settings_t('dev_first') => $deviceDate($device['created_at'] ?? null),
            ], static fn(string $value): bool => $value !== ''); ?>
            <div class="st-fold" data-st-item>
                <div>
                    <button class="st-row" type="button" data-st-expand aria-expanded="false" aria-controls="<?= $devicePanel ?>">
                        <span class="st-row__icon"><i class="fa-solid <?= $deviceIcon ?>" aria-hidden="true"></i></span>
                        <span class="st-row__text"><b><?= auth_h($deviceName) ?></b><small><?php if ($deviceCurrent): ?><span class="is-ok"><?= settings_e('dev_this') ?></span><?php else: ?><?= auth_h($deviceSeen($device['last_seen_at'] ?? null)) ?><?php endif; ?><?= $deviceWhere !== '' ? ', ' . auth_h($deviceWhere) : '' ?></small></span>
                        <i class="fa-solid fa-chevron-down st-row__chev" aria-hidden="true"></i>
                    </button>
                    <div class="st-more" id="<?= $devicePanel ?>" inert>
                        <div>
                            <dl class="st-facts">
                                <?php foreach ($deviceFacts as $label => $value): ?>
                                    <div><dt><?= auth_h($label) ?></dt><dd><?= auth_h($value) ?></dd></div>
                                <?php endforeach; ?>
                            </dl>
                            <?php if (!$deviceCurrent): ?>
                                <button class="nx-btn nx-btn--danger nx-btn--sm st-more__act" type="button"<?= st_attrs([
                                    'data-st-do' => json_encode(['action' => 'revoke_device', 'device_session_id' => (string)(int)$device['id']]),
                                    'data-st-remove' => true,
                                    'data-st-ask' => settings_t('dev_stop_ask'),
                                    'data-st-ask-text' => $deviceName . ($deviceWhere !== '' ? ', ' . $deviceWhere : ''),
                                    'data-st-ask-ok' => settings_t('dev_stop'),
                                    'data-st-ask-danger' => true,
                                ]) ?>><?= settings_e('dev_stop') ?></button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <p class="st-foot"><?= settings_e('dev_foot') ?></p>
</div>

<?php if ($deviceOthers > 0): ?>
    <button class="nx-btn nx-btn--danger" type="button" data-st-others<?= st_attrs([
        'data-st-do' => json_encode(['action' => 'revoke_other_devices']),
        'data-st-ask' => settings_t('dev_all_ask'),
        'data-st-ask-text' => settings_t('dev_all_p'),
        'data-st-ask-ok' => settings_t('dev_all'),
        'data-st-ask-danger' => true,
    ]) ?>><?= settings_e('dev_all') ?></button>
<?php endif; ?>
