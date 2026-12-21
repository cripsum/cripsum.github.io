<?php
$discord_id = $discordProfileId ?? ($_GET['discordId'] ?? '');
$discord_id = trim((string) $discord_id);

function ds_e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function ds_starts_with(string $value, string $prefix): bool
{
    return substr($value, 0, strlen($prefix)) === $prefix;
}

function getDiscordPresence(string $discord_id): ?array
{
    if (!preg_match('/^\d{15,25}$/', $discord_id)) {
        return null;
    }

    if (!function_exists('curl_init')) {
        return null;
    }

    // 1. Prova con il bot personalizzato su Render.
    // Usiamo un timeout basso (2s) così se il bot è in sleep su Render il sito non si blocca e passa subito al fallback.
    $customUrl = 'https://api.cripsum.com/v1/users/' . rawurlencode($discord_id);
    $ch = curl_init($customUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT => 3,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_USERAGENT => 'CripsumBio/2.0',
    ]);

    $response = curl_exec($ch);
    $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response && $statusCode === 200) {
        $decoded = json_decode($response, true);
        if (is_array($decoded) && !empty($decoded['success'])) {
            $decoded['source'] = 'custom_bot';
            return $decoded;
        }
    }

    // 2. Fallback su Lanyard ufficiale se il bot personalizzato fallisce o va in timeout
    $lanyardUrl = 'https://api.lanyard.rest/v1/users/' . rawurlencode($discord_id);
    $ch = curl_init($lanyardUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_USERAGENT => 'CripsumBio/2.0',
    ]);

    $response = curl_exec($ch);
    $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response && $statusCode === 200) {
        $decoded = json_decode($response, true);
        if (is_array($decoded)) {
            $decoded['source'] = 'lanyard';
            return $decoded;
        }
    }

    return null;
}

function discordStatusLabel(string $status): string
{
    return match ($status) {
        'online' => 'Online',
        'idle' => 'Away',
        'dnd' => 'Do Not Disturb',
        'offline' => 'Offline',
        default => 'Unknown',
    };
}

function discordActivityVerb(array $activity): string
{
    return match ((int) ($activity['type'] ?? 0)) {
        0 => 'Playing',
        1 => 'Streaming',
        2 => 'Listening to',
        3 => 'Watching',
        5 => 'Competing in',
        default => 'Playing',
    };
}

function discordAvatarUrl(array $user): string
{
    $id = (string) ($user['id'] ?? '0');
    $avatar = $user['avatar'] ?? null;

    if ($avatar) {
        $extension = ds_starts_with((string) $avatar, 'a_') ? 'gif' : 'png';
        return "https://cdn.discordapp.com/avatars/{$id}/{$avatar}.{$extension}?size=128";
    }

    $fallbackIndex = ((int) substr($id, -1)) % 5;
    return "https://cdn.discordapp.com/embed/avatars/{$fallbackIndex}.png";
}

function discordActivityIcon(array $activity): ?string
{
    $assets = $activity['assets'] ?? [];
    $largeImage = $assets['large_image'] ?? null;

    if (!$largeImage) {
        return null;
    }

    $largeImage = (string) $largeImage;

    // Se l'immagine è già un URL completo (HTTP/HTTPS), la restituiamo direttamente
    if (ds_starts_with($largeImage, 'http://') || ds_starts_with($largeImage, 'https://')) {
        return $largeImage;
    }

    if (($activity['name'] ?? '') === 'Spotify' && ds_starts_with($largeImage, 'spotify:')) {
        return 'https://i.scdn.co/image/' . rawurlencode(str_replace('spotify:', '', $largeImage));
    }

    if (ds_starts_with($largeImage, 'mp:external/')) {
        return str_replace('mp:', 'https://media.discordapp.net/', $largeImage);
    }

    $applicationId = $activity['application_id'] ?? null;
    if (!$applicationId) {
        return null;
    }

    return 'https://cdn.discordapp.com/app-assets/' . rawurlencode((string) $applicationId) . '/' . rawurlencode($largeImage) . '.png';
}

function renderTimestampText(array $timestamps): string
{
    if (isset($timestamps['start'])) {
        $elapsed = time() - ((int) $timestamps['start'] / 1000);
        $elapsed = max(0, (int) $elapsed);
        $hours = floor($elapsed / 3600);
        $minutes = floor(($elapsed % 3600) / 60);
        $seconds = $elapsed % 60;

        return $hours > 0
            ? sprintf('%02d:%02d:%02d elapsed', $hours, $minutes, $seconds)
            : sprintf('%02d:%02d elapsed', $minutes, $seconds);
    }

    if (isset($timestamps['end'])) {
        $remaining = ((int) $timestamps['end'] / 1000) - time();
        $remaining = max(0, (int) $remaining);
        $hours = floor($remaining / 3600);
        $minutes = floor(($remaining % 3600) / 60);
        $seconds = $remaining % 60;

        return $hours > 0
            ? sprintf('%02d:%02d:%02d left', $hours, $minutes, $seconds)
            : sprintf('%02d:%02d left', $minutes, $seconds);
    }

    return '';
}

$data = getDiscordPresence($discord_id);
$payload = $data['data'] ?? null;
$hasLanyardUser = $payload && !empty($payload['discord_user']);
$dataSource = $data['source'] ?? 'unknown';

if (!$hasLanyardUser) {
    ?>
    <div class="ds-card ds-error" data-source="<?= ds_e($dataSource); ?>">
        <i class="fa-solid fa-triangle-exclamation"></i>
        <span>Stato Discord non disponibile.</span>
    </div>
    <?php
    return;
}

$user = $payload['discord_user'];
$status = (string) ($payload['discord_status'] ?? 'offline');
$activities = is_array($payload['activities'] ?? null) ? $payload['activities'] : [];

$customStatus = null;
$visibleActivities = [];

foreach ($activities as $activity) {
    if (!is_array($activity)) {
        continue;
    }

    if ((int) ($activity['type'] ?? -1) === 4) {
        $customStatus = $activity;
        continue;
    }

    $visibleActivities[] = $activity;
}

$statusLine = discordStatusLabel($status);

if ($customStatus && !empty($customStatus['state'])) {
    $statusLine = (string) $customStatus['state'];
} elseif (!empty($visibleActivities)) {
    $firstActivity = $visibleActivities[0];
    if (!empty($firstActivity['name'])) {
        $statusLine = discordActivityVerb($firstActivity) . ' ' . $firstActivity['name'];
    }
}

$avatarUrl = discordAvatarUrl($user);
$discordUsername = $user['username'] ?? 'discord';
$discordUserId = $user['id'] ?? $discord_id;
?>
<div class="ds-card" data-source="<?= ds_e($dataSource); ?>">
    <!-- Sourced from: <?= ds_e($dataSource); ?> -->
    <div class="ds-profile">
        <div class="ds-avatar-wrap">
            <img class="ds-avatar" src="<?= ds_e($avatarUrl); ?>" alt="Avatar Discord" loading="lazy">
            <span class="ds-status-dot ds-status-<?= ds_e($status); ?>" title="<?= ds_e(discordStatusLabel($status)); ?>"></span>
        </div>

        <div class="ds-main">
            <div class="ds-name">
                <span>@<?= ds_e($discordUsername); ?></span>
            </div>
            <div class="ds-status-text"><?= ds_e($statusLine); ?></div>
        </div>

        <a class="ds-open" href="https://discord.com/users/<?= ds_e($discordUserId); ?>" target="_blank" rel="noopener noreferrer" aria-label="Apri profilo Discord">
            <i class="fa-solid fa-arrow-up-right-from-square"></i>
        </a>
    </div>

    <?php if (!empty($visibleActivities)): ?>
        <div class="ds-activities">
            <?php foreach ($visibleActivities as $index => $activity): ?>
                <?php $icon = discordActivityIcon($activity); ?>
                <div class="ds-activity js-activity-item <?= $index === 0 ? 'is-active' : ''; ?>">
                    <?php if ($icon): ?>
                        <img class="ds-activity-icon" src="<?= ds_e($icon); ?>" alt="" loading="lazy">
                    <?php else: ?>
                        <span class="ds-activity-icon-fallback"><i class="fa-solid fa-gamepad"></i></span>
                    <?php endif; ?>

                    <div class="ds-activity-content">
                        <div class="ds-activity-name"><?= ds_e($activity['name'] ?? 'Attività'); ?></div>
                        <?php if (!empty($activity['details'])): ?>
                            <div class="ds-activity-details"><?= ds_e($activity['details']); ?></div>
                        <?php endif; ?>
                        <?php if (!empty($activity['state'])): ?>
                            <div class="ds-activity-state"><?= ds_e($activity['state']); ?></div>
                        <?php endif; ?>
                        <?php if (!empty($activity['timestamps']) && is_array($activity['timestamps'])): ?>
                            <div
                                class="ds-activity-time js-activity-timestamp"
                                data-start="<?= ds_e($activity['timestamps']['start'] ?? ''); ?>"
                                data-end="<?= ds_e($activity['timestamps']['end'] ?? ''); ?>"
                            ><?= ds_e(renderTimestampText($activity['timestamps'])); ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

