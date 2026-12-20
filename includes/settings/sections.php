<?php
declare(strict_types=1);

/**
 * Le schede delle impostazioni: settings_section_html() legge i dati di una
 * scheda e ne restituisce l'HTML. La usano page.php, per quelle pronte subito,
 * e api/settings.php, per quelle che si caricano alla prima apertura.
 */

require_once __DIR__ . '/core.php';
require_once __DIR__ . '/registry.php';
require_once __DIR__ . '/rows.php';
require_once __DIR__ . '/../rewind_helpers.php';
require_once __DIR__ . '/../moderation.php';
require_once __DIR__ . '/../notification_prefs.php';
require_once __DIR__ . '/../social_core.php';

function settings_section_html(mysqli $mysqli, array $currentUser, string $section): string
{
    if (!isset(SETTINGS_SECTIONS[$section])) {
        return '';
    }

    $userId = (int)$currentUser['id'];
    $username = (string)$currentUser['username'];

    ob_start();
    switch ($section) {
        case 'account':
            $email = (string)$currentUser['email'];
            $profilePic = '/includes/get_pfp.php?id=' . $userId;
            $twofaStatus = auth_twofa_status($mysqli, $userId);
            require __DIR__ . '/sections/account.php';
            break;

        case 'devices':
            $deviceSessionsAvailable = auth_device_sessions_available($mysqli);
            $deviceSessions = $deviceSessionsAvailable ? auth_get_device_sessions($mysqli, $userId) : [];
            require __DIR__ . '/sections/devices.php';
            break;

        case 'standing':
            $standingSummary = settings_standing($mysqli, $userId);
            require __DIR__ . '/sections/standing.php';
            break;

        case 'notifications':
            require __DIR__ . '/sections/notifications.php';
            break;

        case 'privacy':
            $nsfw = (int)$currentUser['nsfw'];
            require __DIR__ . '/sections/privacy.php';
            break;

        case 'connections':
            $discordId = (string)($currentUser['discord_id'] ?? '');
            $discordUsername = (string)($currentUser['discord_username'] ?? '');
            $discordAvatar = (string)($currentUser['discord_avatar'] ?? '');
            $discordConnected = $discordId !== '' && $discordUsername !== '';
            $discordConnectedAt = $currentUser['discord_connected_at'] ?? null;
            $discordUseAvatar = (int)($currentUser['discord_use_avatar'] ?? 0);
            $discordUseDisplayName = (int)($currentUser['discord_use_display_name'] ?? 0);
            $discordDisplayName = trim((string)($currentUser['discord_global_name'] ?? '')) ?: trim($discordUsername);
            $discordDmAvailable = auth_table_exists($mysqli, 'discord_dm_optout');
            $discordDmNotices = $discordDmAvailable && cripsum_discord_dm_enabled($mysqli, $userId);
            $notifReady = notif_ready($mysqli);
            $discordAvatarUrl = $discordConnected && $discordAvatar !== ''
                ? "https://cdn.discordapp.com/avatars/{$discordId}/{$discordAvatar}." . (str_starts_with($discordAvatar, 'a_') ? 'gif' : 'png') . '?size=128'
                : null;
            $connectDiscordUrl = '/auth/discord_connect.php?return_url=' . urlencode('/' . settings_lang() . '/impostazioni#connections');
            require __DIR__ . '/sections/connections.php';
            break;

        case 'wallet':
            require __DIR__ . '/sections/wallet.php';
            break;

        case 'rewind':
            require __DIR__ . '/sections/rewind.php';
            break;

        case 'developers':
            require_once __DIR__ . '/../developers.php';
            echo dev_panel_html($mysqli, $currentUser);
            break;

        case 'data':
            $accountFeaturesReady = account_ensure_schema($mysqli);
            $latestExport = $accountFeaturesReady ? account_latest_export($mysqli, $userId) : null;
            $exportCooldown = $accountFeaturesReady ? account_export_cooldown($mysqli, $userId) : 0;
            $deletionState = $accountFeaturesReady ? account_deletion_state($mysqli, $userId) : null;
            require __DIR__ . '/sections/data.php';
            break;
    }

    return (string)ob_get_clean();
}

/** Lo stato dell'account, letto una volta sola: serve al menu e alla sua scheda. */
function settings_standing(mysqli $mysqli, int $userId): array
{
    static $cache = [];

    return $cache[$userId] ??= mod_user_summary($mysqli, $userId, false) ?? [];
}

/** Quello che il menu dice gia' a destra di una voce: [testo, colore del pallino]. */
function settings_nav_values(mysqli $mysqli, array $user): array
{
    $userId = (int)$user['id'];
    $values = [];

    $number = static function (string $sql) use ($mysqli, $userId): ?int {
        $stmt = $mysqli->prepare($sql);
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_row();
        $stmt->close();

        return $row ? (int)$row[0] : null;
    };

    if (auth_device_sessions_available($mysqli)) {
        $devices = $number('SELECT COUNT(*) FROM user_sessions WHERE user_id = ? AND revoked_at IS NULL AND expires_at > NOW()');
        $values['devices'] = [$devices ? (string)$devices : '', ''];
    }

    $standing = settings_standing($mysqli, $userId);
    $level = (int)($standing['standing']['level'] ?? 0);
    $issues = $level > 0 || !empty($standing['is_muted']) || (int)($standing['active_warnings_count'] ?? 0) > 0;
    $label = (string)($standing['standing'][settings_lang() === 'en' ? 'label_en' : 'label_it'] ?? '');
    $values['standing'] = [mb_strtoupper(mb_substr($label, 0, 1)) . mb_substr($label, 1), $issues ? (string)($standing['standing']['color'] ?? '#f59e0b') : ''];

    $values['connections'] = [!empty($user['discord_id']) && !empty($user['discord_username']) ? 'Discord' : '', ''];

    $godos = $number('SELECT COALESCE(soldi, 0) FROM utenti WHERE id = ?');
    $values['wallet'] = [$godos === null ? '' : number_format($godos, 0, ',', settings_lang() === 'en' ? ',' : '.'), ''];

    return $values;
}
