<?php
$discord_id = $discordProfileId ?? ($_GET['discordId'] ?? '');
$discord_id = trim((string) $discord_id);
// Il profilo passa la sua lingua; quando il riquadro si aggiorna la manda profile.js.
$discordEn = ($discordLang ?? ($_GET['lang'] ?? 'it')) === 'en';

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

function discordStatusLabel(string $status, bool $en): string
{
    return match ($status) {
        'online' => 'Online',
        'idle' => $en ? 'Away' : 'Assente',
        'dnd' => $en ? 'Do Not Disturb' : 'Non disturbare',
        default => 'Offline',
    };
}

/** «Gioca a», «Ascolta»: cosa sta facendo, sopra il nome dell'attivita'. */
function discordActivityVerb(array $activity, bool $en): string
{
    return match ((int) ($activity['type'] ?? 0)) {
        1 => $en ? 'Streaming' : 'In diretta su',
        2 => $en ? 'Listening to' : 'Ascolta',
        3 => $en ? 'Watching' : 'Guarda',
        5 => $en ? 'Competing in' : 'In gara su',
        default => $en ? 'Playing' : 'Gioca a',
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

/** Un tempo in secondi come lo scrive un orologio: 3:07, 1:02:45. */
function ds_clock(int $seconds): string
{
    $seconds = max(0, $seconds);
    return $seconds >= 3600
        ? sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60)
        : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
}

/**
 * Il tempo di un'attivita' e, se ha un inizio e una fine (un brano), a che
 * punto e' da 0 a 1. Lo tiene aggiornato profile.js: stesse scritte.
 */
function discordActivityTime(array $times, bool $en): array
{
    $start = (int) ((float) ($times['start'] ?? 0) / 1000);
    $end = (int) ((float) ($times['end'] ?? 0) / 1000);
    if ($start && $end > $start) {
        $at = min(max(0, time() - $start), $end - $start);
        return [ds_clock($at) . ' / ' . ds_clock($end - $start), $at / ($end - $start)];
    }
    if ($start) {
        return [($en ? 'for ' : 'da ') . ds_clock(time() - $start), null];
    }
    if ($end) {
        return [$en ? ds_clock($end - time()) . ' left' : 'ancora ' . ds_clock($end - time()), null];
    }
    return ['', null];
}

$data = getDiscordPresence($discord_id);
$payload = $data['data'] ?? null;
$hasLanyardUser = $payload && !empty($payload['discord_user']);
$dataSource = $data['source'] ?? 'unknown';

if (!$hasLanyardUser) {
    ?>
    <div class="ds-card ds-error" data-source="<?= ds_e($dataSource); ?>">
        <i class="fa-brands fa-discord" aria-hidden="true"></i>
        <span><?= $discordEn ? 'Discord status not available.' : 'Stato Discord non disponibile.'; ?></span>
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

$statusLabel = discordStatusLabel($status, $discordEn);
$statusLine = $statusLabel;

if ($customStatus && !empty($customStatus['state'])) {
    $statusLine = (string) $customStatus['state'];
}

$avatarUrl = discordAvatarUrl($user);
$discordUsername = $user['username'] ?? 'discord';
$discordName = trim((string) ($user['global_name'] ?? '')) ?: $discordUsername;
$discordUserId = $user['id'] ?? $discord_id;
?>
<div class="ds-card" data-source="<?= ds_e($dataSource); ?>">
    <a class="ds-profile" href="https://discord.com/users/<?= ds_e($discordUserId); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= ds_e(($discordEn ? 'Open on Discord: ' : 'Apri su Discord: ') . $discordUsername); ?>">
        <span class="ds-avatar-wrap">
            <img class="ds-avatar" src="<?= ds_e($avatarUrl); ?>" alt="" loading="lazy">
            <span class="ds-status-dot ds-status-<?= ds_e($status); ?>" title="<?= ds_e($statusLabel); ?>"></span>
        </span>
        <span class="ds-main">
            <span class="ds-name"><?= ds_e($discordName); ?></span>
            <span class="ds-status-text"><span><?= ds_e($statusLine); ?></span></span>
        </span>
        <i class="fa-brands fa-discord ds-logo" aria-hidden="true"></i>
    </a>

    <?php if ($visibleActivities): ?>
        <div class="ds-activities">
            <?php foreach ($visibleActivities as $index => $activity): ?>
                <?php
                $icon = discordActivityIcon($activity);
                $times = is_array($activity['timestamps'] ?? null) ? $activity['timestamps'] : [];
                [$timeText, $timePart] = discordActivityTime($times, $discordEn);
                $fallbackIcon = match ((int) ($activity['type'] ?? 0)) {
                    1 => 'fa-tower-broadcast', 2 => 'fa-music', 3 => 'fa-tv', 5 => 'fa-trophy', default => 'fa-gamepad',
                };
                // Della musica conta il brano, dei giochi il gioco.
                $verb = discordActivityVerb($activity, $discordEn);
                $title = (string) ($activity['name'] ?? ($discordEn ? 'Activity' : 'Attività'));
                $lines = [$activity['details'] ?? '', $activity['state'] ?? ''];
                if ((int) ($activity['type'] ?? 0) === 2 && !empty($activity['details'])) {
                    $verb .= ' ' . $title;
                    $title = (string) $activity['details'];
                    $lines = [$activity['state'] ?? ''];
                }
                $lines = implode(' · ', array_filter(array_map(static fn($line): string => trim((string) $line), $lines), 'strlen'));
                ?>
                <div class="ds-activity js-activity-item <?= $index === 0 ? 'is-active' : ''; ?>">
                    <?php if ($icon): ?>
                        <img class="ds-activity-icon" src="<?= ds_e($icon); ?>" alt="" loading="lazy">
                    <?php else: ?>
                        <span class="ds-activity-icon-fallback"><i class="fa-solid <?= $fallbackIcon; ?>" aria-hidden="true"></i></span>
                    <?php endif; ?>
                    <div class="ds-activity-content">
                        <div class="ds-activity-verb"><?= ds_e($verb); ?></div>
                        <div class="ds-activity-name"><?= ds_e($title); ?></div>
                        <?php if ($lines !== ''): ?>
                            <div class="ds-activity-details"><?= ds_e($lines); ?></div>
                        <?php endif; ?>
                        <?php if ($timeText !== ''): ?>
                            <div class="js-activity-timestamp" data-start="<?= ds_e($times['start'] ?? ''); ?>" data-end="<?= ds_e($times['end'] ?? ''); ?>">
                                <?php if ($timePart !== null): ?><div class="ds-activity-bar"><span style="--p: <?= number_format($timePart, 4, '.', ''); ?>"></span></div><?php endif; ?>
                                <div class="ds-activity-time"><?= ds_e($timeText); ?></div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
