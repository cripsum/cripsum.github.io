<?php
// Cripsum™ Profile System V2 helpers
// Richiede: config/session_init.php, config/database.php, includes/functions.php

require_once __DIR__ . '/stats_tracker.php';
require_once __DIR__ . '/profile_style.php';
require_once __DIR__ . '/profile_stats.php';

if (!function_exists('profile_h')) {
    function profile_h($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

function profile_current_user_id(): ?int
{
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

function profile_is_staff(): bool
{
    $role = $_SESSION['ruolo'] ?? 'utente';
    return in_array($role, ['admin', 'owner'], true);
}

function profile_can_edit(int $profileUserId): bool
{
    $currentUserId = profile_current_user_id();
    return ($currentUserId && $currentUserId === $profileUserId) || profile_is_staff();
}

function profile_csrf_token(): string
{
    if (empty($_SESSION['profile_csrf_token'])) {
        $_SESSION['profile_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['profile_csrf_token'];
}

function profile_validate_csrf(?string $token): bool
{
    return is_string($token)
        && isset($_SESSION['profile_csrf_token'])
        && hash_equals($_SESSION['profile_csrf_token'], $token);
}

function profile_json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function profile_is_valid_username(string $username): bool
{
    return (bool)preg_match('/^(?!_)(?!.*_$)[a-zA-Z0-9_]{3,20}$/', $username);
}

function profile_normalize_hex_color(?string $color): string
{
    $color = trim((string)$color);
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
        return strtolower($color);
    }
    return PROFILE_SITE_LOOK['dark']['accent_color'];
}

function profile_optional_hex_color(?string $color): ?string
{
    $color = trim((string)$color);
    if ($color === '') return null;
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
        return strtolower($color);
    }
    return null;
}



function profile_is_valid_discord_id(?string $discordId): bool
{
    $discordId = trim((string)$discordId);
    return $discordId === '' || (bool)preg_match('/^\d{15,25}$/', $discordId);
}


function profile_discord_avatar_url(string $discordId, ?string $avatarHash, int $size = 256): ?string
{
    $discordId = trim($discordId);
    $avatarHash = trim((string)$avatarHash);
    if (!profile_is_valid_discord_id($discordId) || $discordId === '') return null;

    $size = in_array($size, [64, 128, 256, 512, 1024], true) ? $size : 256;
    if ($avatarHash === '') {
        $fallbackIndex = abs(((int)$discordId >> 22) % 6);
        return 'https://cdn.discordapp.com/embed/avatars/' . $fallbackIndex . '.png';
    }

    $ext = str_starts_with($avatarHash, 'a_') ? 'gif' : 'png';
    return 'https://cdn.discordapp.com/avatars/' . rawurlencode($discordId) . '/' . rawurlencode($avatarHash) . '.' . $ext . '?size=' . $size;
}

function profile_avatar_url(array $profile, int $size = 256): string
{
    // Always routed through get_pfp.php, including for Discord avatars: that
    // endpoint refreshes a stale avatar hash before redirecting to the CDN and
    // guarantees an image response, so no page needs a client-side fallback.
    $stamp = !empty($profile['profile_updated_at']) ? (int)strtotime((string)$profile['profile_updated_at']) : time();
    return '/includes/get_pfp.php?id=' . (int)$profile['id'] . '&t=' . $stamp . '&size=' . max(32, min(1024, $size));
}

function profile_display_name(array $profile): string
{
    $useDiscordName = (int)($profile['discord_use_display_name'] ?? 0) === 1;
    $discordName = trim((string)($profile['discord_global_name'] ?? '')) ?: trim((string)($profile['discord_username'] ?? ''));

    if ($useDiscordName && $discordName !== '') return $discordName;

    return trim((string)($profile['display_name'] ?? '')) ?: (string)($profile['username'] ?? 'Profilo');
}

function profile_short_url_label(?string $url): string
{
    $url = trim((string)$url);
    if ($url === '') return 'link';
    $host = parse_url($url, PHP_URL_HOST) ?: $url;
    $path = trim((string)(parse_url($url, PHP_URL_PATH) ?: ''), '/');
    $host = preg_replace('/^www\./i', '', $host) ?: $host;
    if ($path !== '') {
        $parts = explode('/', $path);
        $last = end($parts);
        if ($last) return '@' . mb_substr($last, 0, 26, 'UTF-8');
    }
    return mb_substr($host, 0, 30, 'UTF-8');
}

function profile_compact_number($number): string
{
    $number = (int)$number;
    if ($number >= 1000000) return rtrim(rtrim(number_format($number / 1000000, 1), '0'), '.') . 'M';
    if ($number >= 1000) return rtrim(rtrim(number_format($number / 1000, 1), '0'), '.') . 'K';
    return (string)$number;
}

function profile_allowed_value(string $value, array $allowed, string $fallback): string
{
    return in_array($value, $allowed, true) ? $value : $fallback;
}

function profile_is_safe_url(?string $url, bool $required = false): bool
{
    $url = trim((string)$url);
    if ($url === '') return !$required;

    // Reject characters that never belong in an un-encoded URL and that would
    // let a stored value break out of the HTML attribute or CSS string it is
    // later interpolated into.
    if (preg_match('/[\x00-\x20\x7F"\'\\\\<>`]/', $url)) return false;

    if (strpos($url, '/uploads/profile_media/') === 0) {
        return strpos($url, '..') === false;
    }
    if (!filter_var($url, FILTER_VALIDATE_URL)) return false;
    $scheme = strtolower(parse_url($url, PHP_URL_SCHEME) ?? '');
    return in_array($scheme, ['http', 'https'], true);
}

/**
 * Returns a URL that is safe to drop inside a CSS `url('...')` token of an
 * inline style attribute, or an empty string when the value is not usable.
 *
 * htmlspecialchars() is not enough there: the HTML parser decodes the entities
 * before the CSS parser sees the value, so an escaped quote would still close
 * the CSS string.
 */
function profile_css_url_value(?string $url): string
{
    $url = trim((string)$url);
    if ($url === '' || !profile_is_safe_url($url, true)) {
        return '';
    }

    return str_replace(
        ['\\', "'", '"', '(', ')', ' ', "\t", "\r", "\n", '<', '>'],
        ['%5C', '%27', '%22', '%28', '%29', '%20', '%09', '%0D', '%0A', '%3C', '%3E'],
        $url
    );
}

/*
 * Cursore personalizzato. La misura e' il lato lungo dell'immagine in pixel;
 * la punta e' "x,y" in percentuale dell'immagine (0,0 = angolo in alto a
 * sinistra), cosi' resta giusta a qualsiasi misura.
 */
const PROFILE_CURSOR_SIZE_MIN = 16;
const PROFILE_CURSOR_SIZE_MAX = 128;
const PROFILE_CURSOR_SIZE_DEFAULT = 32;

function profile_cursor_size_clean($value): int
{
    $size = is_numeric($value) ? (int)round((float)$value) : PROFILE_CURSOR_SIZE_DEFAULT;
    return max(PROFILE_CURSOR_SIZE_MIN, min(PROFILE_CURSOR_SIZE_MAX, $size));
}

/** La punta come "x,y" con al massimo un decimale, oppure null se non e' valida. */
function profile_cursor_hotspot_clean($value): ?string
{
    if (!is_string($value) || !preg_match('/^\s*(\d{1,3}(?:\.\d+)?)\s*,\s*(\d{1,3}(?:\.\d+)?)\s*$/', $value, $m)) {
        return null;
    }
    $format = static fn(string $n): string => rtrim(rtrim(number_format(min(100.0, (float)$n), 1, '.', ''), '0'), '.');
    return $format($m[1]) . ',' . $format($m[2]);
}

/**
 * La punta salvata; prima della migration del cursore esisteva solo
 * l'interruttore "dal centro".
 */
function profile_cursor_hotspot_for(array $profile, string $hotspotKey, string $centerKey): string
{
    return profile_cursor_hotspot_clean($profile[$hotspotKey] ?? null)
        ?? ((int)($profile[$centerKey] ?? 0) === 1 ? '50,50' : '0,0');
}

/**
 * Il cursore personalizzato come lo vuole assets/js/profile-cursor.js, oppure
 * null se il profilo non ne ha uno. Solo Premium.
 */
function profile_cursor_config(array $profile): ?array
{
    if ((int)($profile['is_premium'] ?? 0) !== 1) {
        return null;
    }

    $slot = static function (string $urlKey, string $hotspotKey, string $centerKey) use ($profile): ?array {
        $url = profile_css_url_value($profile[$urlKey] ?? '');
        if ($url === '') {
            return null;
        }
        [$x, $y] = array_map('floatval', explode(',', profile_cursor_hotspot_for($profile, $hotspotKey, $centerKey)));
        return ['url' => $url, 'x' => $x, 'y' => $y];
    };

    $base = $slot('profile_cursor_custom_url', 'profile_cursor_hotspot', 'profile_cursor_custom_center');
    $hover = $slot('profile_cursor_custom_hover_url', 'profile_cursor_hover_hotspot', 'profile_cursor_custom_hover_center');
    if (!$base && !$hover) {
        return null;
    }

    return [
        'size' => profile_cursor_size_clean($profile['profile_cursor_size'] ?? null),
        'base' => $base,
        'hover' => $hover,
    ];
}

function profile_clean_text(?string $value, int $max): string
{
    $value = trim((string)$value);
    $value = preg_replace('/\s+/u', ' ', $value) ?? '';
    return mb_substr($value, 0, $max, 'UTF-8');
}

function profile_time_ago(?string $datetime): string
{
    if (!$datetime) return 'unknown';
    try {
        $date = new DateTime($datetime, new DateTimeZone('UTC'));
        $date->setTimezone(new DateTimeZone('Europe/Rome'));
        $now = new DateTime('now', new DateTimeZone('Europe/Rome'));
        $diff = $now->getTimestamp() - $date->getTimestamp();
        if ($diff < 60) return 'now';
        if ($diff < 3600) return floor($diff / 60) . ' min ago';
        if ($diff < 86400) return floor($diff / 3600) . ' hours ago';
        if ($diff < 604800) return floor($diff / 86400) . ' days ago';
        return $date->format('d/m/Y');
    } catch (Throwable $e) {
        return 'unknown';
    }
}

function profile_get_identifier(): ?string
{
    $identifier = $_GET['username'] ?? $_GET['u'] ?? $_GET['id'] ?? null;
    if ($identifier === null) return null;
    $identifier = trim((string)$identifier);
    return $identifier !== '' ? $identifier : null;
}

/**
 * SELECT fragment exposing the pending-deletion flag.
 *
 * The column is added lazily by account_ensure_schema(), so databases that have
 * not been through it yet still get a usable (always NULL) key instead of a
 * broken query.
 */
function profile_deletion_select_sql(mysqli $mysqli): string
{
    static $available = null;
    if ($available === null) {
        $available = function_exists('auth_column_exists')
            && auth_column_exists($mysqli, 'utenti', 'deletion_requested_at');
    }

    return $available ? 'u.deletion_requested_at,' : 'NULL AS deletion_requested_at,';
}

/**
 * Le colonne di `utenti` aggiunte dalla migration del profilo v7 e da quella
 * del cursore, con il valore da usare al loro posto finche' la migration non
 * e' stata eseguita.
 *
 * @return array<string,string> colonna => valore di ripiego in SQL
 */
function profile_v7_columns(): array
{
    return [
        'profile_music_cover' => 'NULL',
        'profile_views_label' => '1',
        'profile_views_pill' => '1',
        'profile_show_fav_games' => '1',
        'profile_show_fav_watch' => '1',
        'profile_show_fav_music' => '1',
        'profile_show_fav_read' => '1',
        // Migration del cursore (migrations/2026-09-22_profile_cursor.sql):
        // misura e punta. Senza, vale "dal centro" delle colonne vecchie.
        'profile_cursor_size' => '32',
        'profile_cursor_hotspot' => 'NULL',
        'profile_cursor_hover_hotspot' => 'NULL',
        // Migration dei colori (migrations/2026_12_24_profilo_colori.sql).
        // Senza, valgono le stesse conversioni che fa lei.
        'profile_icon_color' => "'mix'",
        'profile_pill_color' => 'profile_text_color',
        'profile_button_color' => 'NULL',
        'profile_bg_color' => 'NULL',
        'profile_bg_opacity' => "IF(profile_theme = 'light', NULL, ROUND(67 + 20 * LEAST(1, GREATEST(0, COALESCE(profile_bg_overlay_opacity, 1)))))",
    ];
}

/** Le opzioni dei colori si offrono solo se si possono salvare. */
function profile_colors_available(mysqli $mysqli): bool
{
    return profile_v7_column_available($mysqli, 'profile_bg_opacity');
}

/**
 * Le colonne di `utenti` aggiunte dalla migration del profilo v7 (copertina
 * del brano, aspetto delle visite, interruttori dei preferiti).
 *
 * Come profile_deletion_select_sql(): se la migration non e' ancora stata
 * eseguita, al posto della colonna si mette il valore di prima. Cosi' il
 * profilo continua a funzionare come ha sempre fatto, senza query rotte.
 */
function profile_v7_select_sql(mysqli $mysqli, string $prefix = ''): string
{
    static $cache = [];
    if (isset($cache[$prefix])) {
        return $cache[$prefix];
    }

    $columns = profile_v7_columns();

    $parts = [];
    foreach ($columns as $column => $fallback) {
        $exists = function_exists('auth_column_exists') && auth_column_exists($mysqli, 'utenti', $column);
        $parts[] = $exists ? ($prefix . $column) : ($fallback . ' AS ' . $column);
    }

    return $cache[$prefix] = implode(",\n            ", $parts) . ',';
}

/** Una singola colonna della migration v7 esiste? (per le UPDATE) */
function profile_v7_column_available(mysqli $mysqli, string $column): bool
{
    return function_exists('auth_column_exists') && auth_column_exists($mysqli, 'utenti', $column);
}

/** Le quattro sezioni dei preferiti esistono solo dopo la migration v7. */
function profile_favorites_available(mysqli $mysqli): bool
{
    static $available = null;
    if ($available === null) {
        $available = function_exists('auth_table_exists')
            && auth_table_exists($mysqli, 'utenti_profile_favorites');
    }
    return $available;
}

/**
 * $allowId = false: l'identificatore e' sempre uno username, anche se e' fatto
 * solo di cifre (bio.cripsum.com/<nome> non deve aprire un profilo per id).
 */
function profile_get_public_profile(mysqli $mysqli, string $identifier, bool $allowId = true): ?array
{
    $byId = $allowId && ctype_digit($identifier);
    $sql = "
        SELECT
            u.id,
            u.username,
            u.is_premium,
            u.profile_layout_snap,
            u.profile_music_theme,
            u.profile_cursor_effect,
            u.profile_cursor_custom_url,
            u.profile_bg_grain,
            u.display_name,
            u.bio,
            u.data_creazione,
            u.soldi,
            u.ruolo,
            u.profile_banner_type,
            u.accent_color,
            u.profile_secondary_color,
            u.profile_card_color,
            u.profile_text_color,
            u.profile_link_style,
            u.profile_button_shape,
            u.profile_theme,
            u.profile_layout,
            u.profile_visibility,
            u.discord_id,
            u.discord_username,
            u.discord_global_name,
            u.discord_avatar,
            u.discord_use_avatar,
            u.discord_use_display_name,
            u.discord_connected_at,
            u.profile_status,
            u.profile_show_stats,
            u.profile_show_socials,
            u.profile_show_links,
            u.profile_show_projects,
            u.profile_show_contents,
            u.profile_show_blocks,
            u.profile_show_badges,
            u.profile_show_activity,
            u.profile_show_discord,
            u.profile_music_url,
            u.profile_music_mime,
            u.profile_music_title,
            u.profile_music_artist,
            u.profile_show_audio_player,
            u.profile_effect,
            u.profile_show_characters,
            u.avatar_ring_enabled,
            u.avatar_ring_style,
            u.avatar_ring_color,
            u.profile_views,
            u.featured_badge_id,
            u.featured_project_id,
            u.featured_content_id,
            u.profile_updated_at,
            u.ultimo_accesso,
            u.profile_enter_text,
            u.profile_click_to_enter,
            u.profile_socials_style,
            u.profile_show_embeds,
            u.profile_sections_order,
            u.profile_badges_display,
            u.profile_badges_position,
            u.discord_server_invite,
            u.discord_server_cache,
            u.discord_server_cache_time,
            u.profile_font,
            u.profile_border_radius,
            u.profile_card_opacity,
            u.profile_card_blur,
            u.profile_border_opacity,
            u.profile_border_color,
            u.profile_border_width,
            u.profile_name_style,
            u.profile_ui_shape,
            u.profile_avatar_shape,
            u.profile_social_size,
            u.profile_icon_spacing,
            u.profile_badge_size,
            u.profile_button_size,
            u.profile_avatar_border,
            u.custom_alias,
            u.tilt_enabled,
            u.tilt_max,
            u.tilt_glare,
            u.tilt_zoom,
            u.tilt_speed,
            u.profile_tags_json,
            u.profile_tab_title,
            u.profile_tab_animation,
            u.profile_tab_animation_speed,
            u.profile_tab_animation_text,
            u.profile_corner_style,
            u.profile_corner_style_custom,
            u.profile_border_style,
            u.profile_sections_config,
            u.profile_cursor_custom_center,
            u.profile_cursor_custom_hover_url,
            u.profile_cursor_custom_hover_center,
            u.profile_hide_meta,
            u.profile_show_audio_btn,
            u.profile_audio_btn_position,
            u.profile_audio_default_volume,
            u.profile_bg_overlay_opacity,
            u.profile_bg_blur,
            u.profile_bg_orbs_opacity,
            u.profile_bg_use_video_audio,
            " . profile_deletion_select_sql($mysqli) . "
            " . profile_v7_select_sql($mysqli, 'u.') . "
            COALESCE(ach.num_achievement, 0) AS num_achievement,
            COALESCE(inv.num_personaggi, 0) AS num_personaggi,
            COALESCE(inv.total_personaggi, 0) AS total_personaggi
        FROM utenti u
        LEFT JOIN (
            SELECT utente_id, COUNT(DISTINCT achievement_id) AS num_achievement
            FROM utenti_achievement
            GROUP BY utente_id
        ) ach ON ach.utente_id = u.id
        LEFT JOIN (
            SELECT utente_id, COUNT(DISTINCT personaggio_id) AS num_personaggi, COALESCE(SUM(" . cripsum_boxes_sql($mysqli) . "), 0) AS total_personaggi
            FROM utenti_personaggi
            GROUP BY utente_id
        ) inv ON inv.utente_id = u.id
        WHERE " . ($byId ? "u.id = ?" : "LOWER(u.username) = LOWER(?)") . "
        LIMIT 1
    ";

    $stmt = $mysqli->prepare($sql);
    if (!$stmt) return null;
    if ($byId) {
        $id = (int)$identifier;
        $stmt->bind_param('i', $id);
    } else {
        $stmt->bind_param('s', $identifier);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $profile = $result->fetch_assoc();
    $stmt->close();
    if ($profile) {
        $isPremVal = $profile['is_premium'] ?? 0;
        $profile['is_premium'] = ($isPremVal === 1 || $isPremVal === '1' || $isPremVal === true || strtolower((string)$isPremVal) === 'true') ? 1 : 0;
    }
    return $profile ?: null;
}

function profile_get_public_profile_by_alias(mysqli $mysqli, string $alias): ?array
{
    $sql = "
        SELECT
            u.id,
            u.username,
            u.is_premium,
            u.profile_layout_snap,
            u.profile_music_theme,
            u.profile_cursor_effect,
            u.profile_cursor_custom_url,
            u.profile_bg_grain,
            u.display_name,
            u.bio,
            u.data_creazione,
            u.soldi,
            u.ruolo,
            u.profile_banner_type,
            u.accent_color,
            u.profile_secondary_color,
            u.profile_card_color,
            u.profile_text_color,
            u.profile_link_style,
            u.profile_button_shape,
            u.profile_theme,
            u.profile_layout,
            u.profile_visibility,
            u.discord_id,
            u.discord_username,
            u.discord_global_name,
            u.discord_avatar,
            u.discord_use_avatar,
            u.discord_use_display_name,
            u.discord_connected_at,
            u.profile_status,
            u.profile_show_stats,
            u.profile_show_socials,
            u.profile_show_links,
            u.profile_show_projects,
            u.profile_show_contents,
            u.profile_show_blocks,
            u.profile_show_badges,
            u.profile_show_activity,
            u.profile_show_discord,
            u.profile_music_url,
            u.profile_music_mime,
            u.profile_music_title,
            u.profile_music_artist,
            u.profile_show_audio_player,
            u.profile_effect,
            u.profile_show_characters,
            u.avatar_ring_enabled,
            u.avatar_ring_style,
            u.avatar_ring_color,
            u.profile_views,
            u.featured_badge_id,
            u.featured_project_id,
            u.featured_content_id,
            u.profile_updated_at,
            u.ultimo_accesso,
            u.profile_enter_text,
            u.profile_click_to_enter,
            u.profile_socials_style,
            u.profile_show_embeds,
            u.profile_sections_order,
            u.profile_badges_display,
            u.profile_badges_position,
            u.discord_server_invite,
            u.discord_server_cache,
            u.discord_server_cache_time,
            u.profile_font,
            u.profile_border_radius,
            u.profile_card_opacity,
            u.profile_card_blur,
            u.profile_border_opacity,
            u.profile_border_color,
            u.profile_border_width,
            u.profile_name_style,
            u.profile_ui_shape,
            u.profile_avatar_shape,
            u.profile_social_size,
            u.profile_icon_spacing,
            u.profile_badge_size,
            u.profile_button_size,
            u.profile_avatar_border,
            u.custom_alias,
            u.tilt_enabled,
            u.tilt_max,
            u.tilt_glare,
            u.tilt_zoom,
            u.tilt_speed,
            u.profile_tags_json,
            u.profile_tab_title,
            u.profile_tab_animation,
            u.profile_tab_animation_speed,
            u.profile_tab_animation_text,
            u.profile_corner_style,
            u.profile_corner_style_custom,
            u.profile_border_style,
            u.profile_sections_config,
            u.profile_cursor_custom_center,
            u.profile_cursor_custom_hover_url,
            u.profile_cursor_custom_hover_center,
            u.profile_hide_meta,
            u.profile_show_audio_btn,
            u.profile_audio_btn_position,
            u.profile_audio_default_volume,
            u.profile_bg_overlay_opacity,
            u.profile_bg_blur,
            u.profile_bg_orbs_opacity,
            u.profile_bg_use_video_audio,
            " . profile_deletion_select_sql($mysqli) . "
            " . profile_v7_select_sql($mysqli, 'u.') . "
            COALESCE(ach.num_achievement, 0) AS num_achievement,
            COALESCE(inv.num_personaggi, 0) AS num_personaggi,
            COALESCE(inv.total_personaggi, 0) AS total_personaggi
        FROM utenti u
        LEFT JOIN (
            SELECT utente_id, COUNT(DISTINCT achievement_id) AS num_achievement
            FROM utenti_achievement
            GROUP BY utente_id
        ) ach ON ach.utente_id = u.id
        LEFT JOIN (
            SELECT utente_id, COUNT(DISTINCT personaggio_id) AS num_personaggi, COALESCE(SUM(" . cripsum_boxes_sql($mysqli) . "), 0) AS total_personaggi
            FROM utenti_personaggi
            GROUP BY utente_id
        ) inv ON inv.utente_id = u.id
        WHERE LOWER(u.custom_alias) = LOWER(?)
        LIMIT 1
    ";

    $stmt = $mysqli->prepare($sql);
    if (!$stmt) return null;
    $stmt->bind_param('s', $alias);
    $stmt->execute();
    $result = $stmt->get_result();
    $profile = $result->fetch_assoc();
    $stmt->close();
    if ($profile) {
        $isPremVal = $profile['is_premium'] ?? 0;
        $profile['is_premium'] = ($isPremVal === 1 || $isPremVal === '1' || $isPremVal === true || strtolower((string)$isPremVal) === 'true') ? 1 : 0;
    }
    return $profile ?: null;
}

function profile_get_edit_profile(mysqli $mysqli, int $userId): ?array
{
    $stmt = $mysqli->prepare("SELECT " . profile_v7_select_sql($mysqli) . " id, username, is_premium, profile_layout_snap, profile_music_theme, profile_cursor_effect, profile_cursor_custom_url, profile_cursor_custom_center, profile_cursor_custom_hover_url, profile_cursor_custom_hover_center, profile_bg_grain, display_name, bio, data_creazione, ruolo, profile_banner_type, accent_color, profile_secondary_color, profile_card_color, profile_text_color, profile_link_style, profile_button_shape, profile_theme, profile_layout, profile_visibility, discord_id, discord_username, discord_global_name, discord_avatar, discord_use_avatar, discord_use_display_name, discord_connected_at, profile_status, profile_show_stats, profile_show_socials, profile_show_links, profile_show_projects, profile_show_contents, profile_show_blocks, profile_show_badges, profile_show_activity, profile_show_discord, profile_music_url, profile_music_mime, profile_music_title, profile_music_artist, profile_show_audio_player, profile_effect, avatar_ring_enabled, avatar_ring_style, avatar_ring_color, profile_views, featured_badge_id, featured_project_id, featured_content_id, profile_show_characters, profile_updated_at, profile_enter_text, profile_click_to_enter, profile_socials_style, profile_show_embeds, profile_sections_order, profile_badges_display, profile_badges_position, discord_server_invite, discord_server_cache, discord_server_cache_time, profile_font, profile_border_radius, profile_card_opacity, profile_card_blur, profile_border_opacity, profile_border_color, profile_border_width, profile_name_style, profile_ui_shape, profile_avatar_shape, profile_social_size, profile_icon_spacing, profile_badge_size, profile_button_size, profile_avatar_border, custom_alias, tilt_enabled, tilt_max, tilt_glare, tilt_zoom, tilt_speed, profile_tags_json, profile_tab_title, profile_tab_animation, profile_tab_animation_speed, profile_tab_animation_text, profile_corner_style, profile_corner_style_custom, profile_border_style, profile_sections_config, profile_cursor_custom_center, profile_cursor_custom_hover_url, profile_cursor_custom_hover_center, profile_hide_meta, profile_show_audio_btn, profile_audio_btn_position, profile_audio_default_volume, profile_bg_overlay_opacity, profile_bg_blur, profile_bg_orbs_opacity, profile_bg_use_video_audio FROM utenti WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $profile = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($profile) {
        $isPremVal = $profile['is_premium'] ?? 0;
        $profile['is_premium'] = ($isPremVal === 1 || $isPremVal === '1' || $isPremVal === true || strtolower((string)$isPremVal) === 'true') ? 1 : 0;
    }
    return $profile ?: null;
}

function profile_increment_views(mysqli $mysqli, int $profileId): void
{
    $viewerId = profile_current_user_id();
    if ($viewerId === $profileId) return;

    if (!isset($_SESSION['viewed_profiles_v2']) || !is_array($_SESSION['viewed_profiles_v2'])) {
        $_SESSION['viewed_profiles_v2'] = [];
    }
    if (in_array($profileId, $_SESSION['viewed_profiles_v2'], true)) return;

    $stmt = $mysqli->prepare("UPDATE utenti SET profile_views = profile_views + 1 WHERE id = ?");
    $stmt->bind_param('i', $profileId);
    $stmt->execute();
    $stmt->close();
    $_SESSION['viewed_profiles_v2'][] = $profileId;

    // Statistiche Rewind: `utenti.profile_views` è un contatore senza storia,
    // qui teniamo anche la data così il Rewind può mostrare l'andamento.
    try {
        stats_track($mysqli, $profileId, 'profile_views_received');
    } catch (Throwable $trackErr) {
        error_log('[Stats profile_register_view] ' . $trackErr->getMessage());
    }
}

function profile_list_socials(mysqli $mysqli, int $userId, bool $onlyVisible = true): array
{
    $sql = "SELECT id, platform, label, display_username, url, sort_order, is_visible, icon FROM utenti_social WHERE utente_id = ?" . ($onlyVisible ? " AND is_visible = 1" : "") . " ORDER BY sort_order ASC, id ASC";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows ?: [];
}

function profile_list_links(mysqli $mysqli, int $userId, bool $onlyVisible = true): array
{
    $sql = "SELECT id, title, description, url, icon, button_style, sort_order, is_visible, card_tag_text, card_tag_bg, card_tag_color FROM utenti_links WHERE utente_id = ?" . ($onlyVisible ? " AND is_visible = 1" : "") . " ORDER BY sort_order ASC, id ASC";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows ?: [];
}

/**
 * Le card di progetti e contenuti hanno una colonna `icon` solo dopo
 * migrations/2026-09-13_profile_item_icons.sql. Finche' manca, l'icona non si
 * salva e il profilo usa quelle di sempre.
 */
function profile_item_icons_available(mysqli $mysqli): bool
{
    static $available = null;
    if ($available === null) {
        $available = function_exists('auth_column_exists')
            && auth_column_exists($mysqli, 'utenti_projects', 'icon')
            && auth_column_exists($mysqli, 'utenti_contents', 'icon');
    }
    return $available;
}

/** L'icona di una card da salvare: classe Font Awesome o, solo per i Premium, un'immagine. */
function profile_item_icon_value($raw, bool $isPremium): ?string
{
    $icon = profile_clean_text(is_string($raw) ? $raw : '', 255);
    if (!$isPremium && (preg_match('/^https?:\/\//i', $icon) || str_starts_with($icon, '/uploads/') || str_contains($icon, '.'))) {
        $icon = '';
    }
    if ($icon !== '' && (str_starts_with($icon, '/') || preg_match('/^https?:/i', $icon)) && !profile_is_safe_url($icon, true)) {
        $icon = '';
    }
    return $icon !== '' ? $icon : null;
}

function profile_list_projects(mysqli $mysqli, int $userId, bool $onlyVisible = true): array
{
    $iconCol = profile_item_icons_available($mysqli) ? 'icon' : 'NULL AS icon';
    $sql = "SELECT id, title, description, url, image_url, $iconCol, tech_stack, status, sort_order, is_visible, card_tag_text, card_tag_bg, card_tag_color FROM utenti_projects WHERE utente_id = ?" . ($onlyVisible ? " AND is_visible = 1" : "") . " ORDER BY sort_order ASC, id ASC";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows ?: [];
}

function profile_list_contents(mysqli $mysqli, int $userId, bool $onlyVisible = true): array
{
    $iconCol = profile_item_icons_available($mysqli) ? 'icon' : 'NULL AS icon';
    $sql = "SELECT id, content_type, title, description, url, thumbnail_url, $iconCol, sort_order, is_visible, card_tag_text, card_tag_bg, card_tag_color FROM utenti_contents WHERE utente_id = ?" . ($onlyVisible ? " AND is_visible = 1" : "") . " ORDER BY sort_order ASC, id ASC";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows ?: [];
}


function profile_list_blocks(mysqli $mysqli, int $userId, bool $onlyVisible = true): array
{
    $sql = "SELECT id, block_type, title, body, media_url, media_type, sort_order, is_visible, card_tag_text, card_tag_bg, card_tag_color, no_card_style, media_position, text_align, media_align, media_fit FROM utenti_profile_blocks WHERE utente_id = ?" . ($onlyVisible ? " AND is_visible = 1" : "") . " ORDER BY sort_order ASC, id ASC";
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) return [];
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows ?: [];
}

/** Le sezioni del profilo, nell'ordine predefinito. */
const PROFILE_SECTION_KEYS = [
    'links', 'embeds', 'stats', 'projects', 'blocks', 'contents',
    'fav_games', 'fav_watch', 'fav_music', 'fav_read',
    'characters', 'badges', 'activity',
];

/**
 * Dove vive la composizione delle schermate dentro `profile_sections_config`.
 * Le sezioni hanno tutte chiavi semplici: due trattini bassi non collidono.
 */
const PROFILE_SCREENS_KEY = '__screens';

/**
 * Le sezioni che si possono aggiungere piu' volte, su schermate diverse.
 *
 * Hanno elementi propri (link, blocchi, preferiti...): ogni copia porta i
 * suoi. Statistiche, badge, personaggi e attivita' mostrano sempre gli stessi
 * dati, quindi una seconda copia sarebbe identica alla prima: quelle stanno in
 * una schermata sola.
 */
const PROFILE_REPEATABLE_SECTIONS = [
    'links', 'embeds', 'projects', 'contents', 'blocks',
    'fav_games', 'fav_watch', 'fav_music', 'fav_read',
];

/**
 * Le schermate del layout "A schermate".
 *
 * Una schermata e' una lista di sezioni. Ogni voce e' una sezione a se':
 *
 *   s  il tipo (links, blocks, stats...)
 *   id identificativo stabile, lo usa l'editor per sapere di chi e' cosa
 *   i  gli elementi che porta, come posizioni nell'elenco di quel tipo
 *   t  titolo proprio (vuoto: quello della sezione)
 *   c  icona propria (vuota: quella della sezione)
 *   h  1 = nasconde l'intestazione
 *   v  0 = nascosta sul profilo
 *
 * Le sezioni ripetibili possono comparire piu' volte, ognuna con i suoi
 * elementi: due "Blocchi liberi" su due schermate lontane sono due sezioni
 * indipendenti. Le altre compaiono una volta sola.
 *
 * Quello che non e' nominato finisce in fondo, una sezione per schermata, e
 * gli elementi che nessuna voce rivendica tornano nella prima del loro tipo:
 * nessun contenuto sparisce perche' la configurazione e' rimasta indietro.
 *
 * @return array<int,array<int,array<string,mixed>>>
 */
function profile_screens_resolve(array $profile): array
{
    $config = json_decode((string)($profile['profile_sections_config'] ?? ''), true);
    $config = is_array($config) ? $config : [];

    $order = array_values(array_filter(
        array_map('trim', explode(',', (string)($profile['profile_sections_order'] ?? ''))),
        static fn(string $key): bool => in_array($key, PROFILE_SECTION_KEYS, true)
    ));
    foreach (PROFILE_SECTION_KEYS as $key) {
        if (!in_array($key, $order, true)) {
            $order[] = $key;
        }
    }

    $screens = profile_screens_sanitize($config[PROFILE_SCREENS_KEY] ?? null);

    // Niente schermate salvate: si ricava dal vecchio interruttore `join`,
    // cosi' chi lo aveva gia' usato non si ritrova il profilo rimescolato.
    if (!$screens) {
        foreach ($order as $key) {
            if (!$screens || empty($config[$key]['join'])) {
                $screens[] = [['s' => $key]];
            } else {
                $screens[count($screens) - 1][] = ['s' => $key];
            }
        }
        return $screens;
    }

    // Una sezione mai nominata (nuova, o aggiunta dopo) prende una schermata
    // in fondo invece di sparire dal profilo.
    $placed = [];
    foreach ($screens as $slots) {
        foreach ($slots as $slot) {
            $placed[$slot['s']] = true;
        }
    }
    foreach ($order as $key) {
        if (!isset($placed[$key])) {
            $screens[] = [['s' => $key]];
        }
    }

    return $screens;
}

/**
 * Ripulisce la struttura delle schermate come arriva dal database o dal form.
 *
 * @return array<int,array<int,array{s:string,i?:array<int,int>}>>
 */
function profile_screens_sanitize($raw): array
{
    if (is_string($raw)) {
        $raw = json_decode($raw, true);
    }
    if (!is_array($raw)) {
        return [];
    }

    $screens = [];
    $seen = [];
    foreach (array_slice($raw, 0, 40) as $slots) {
        if (!is_array($slots)) continue;
        $clean = [];
        foreach (array_slice($slots, 0, 40) as $slot) {
            if (!is_array($slot)) continue;
            $key = is_string($slot['s'] ?? null) ? trim($slot['s']) : '';
            if (!in_array($key, PROFILE_SECTION_KEYS, true)) continue;

            $part = ['s' => $key];
            $repeatable = in_array($key, PROFILE_REPEATABLE_SECTIONS, true);

            // Le sezioni con dati sempre uguali compaiono una volta sola:
            // una seconda copia sarebbe identica alla prima.
            if (!$repeatable) {
                if (isset($seen[$key])) continue;
                $seen[$key] = true;
                $clean[] = $part;
                continue;
            }

            if (isset($slot['id']) && is_string($slot['id']) && preg_match('/^[A-Za-z0-9_-]{1,24}$/', $slot['id'])) {
                $part['id'] = $slot['id'];
            }

            // Quali elementi di quel tipo porta questa sezione.
            if (isset($slot['i']) && is_array($slot['i'])) {
                $indexes = [];
                foreach (array_slice($slot['i'], 0, 200) as $index) {
                    if (!is_int($index) && !ctype_digit((string)$index)) continue;
                    $index = (int)$index;
                    if ($index >= 0 && !in_array($index, $indexes, true)) {
                        $indexes[] = $index;
                    }
                }
                $part['i'] = $indexes;
            }

            $title = isset($slot['t']) && is_string($slot['t']) ? profile_clean_text($slot['t'], 80) : '';
            if ($title !== '') {
                $part['t'] = $title;
            }
            $icon = isset($slot['c']) && is_string($slot['c']) ? profile_clean_text($slot['c'], 255) : '';
            // Classe Font Awesome o immagine: cio' che non e' ne' l'uno ne'
            // l'altro non entra, come per le icone delle sezioni.
            if ($icon !== '' && (preg_match('/^[a-z0-9 -]{1,120}$/', $icon) || profile_is_safe_url($icon, true))) {
                $part['c'] = $icon;
            }
            if (!empty($slot['h'])) {
                $part['h'] = 1;
            }
            if (array_key_exists('v', $slot) && empty($slot['v'])) {
                $part['v'] = 0;
            }

            $clean[] = $part;
        }
        if ($clean) {
            $screens[] = $clean;
        }
    }

    return $screens;
}

/**
 * Le schermate pronte per l'attributo del <body>, che legge profile.js.
 *
 * Il markup delle sezioni non cambia: e' il JS a ricomporle, perche' lo
 * scorrimento a schermate vive comunque solo li'.
 */
function profile_snap_screens_attr(array $profile): string
{
    if ((int)($profile['is_premium'] ?? 0) !== 1 || (int)($profile['profile_layout_snap'] ?? 0) !== 1) {
        return '';
    }
    $screens = profile_screens_resolve($profile);
    return $screens ? (string)json_encode($screens, JSON_UNESCAPED_SLASHES) : '';
}

/** I quattro tipi di preferiti e la sezione del profilo a cui appartengono. */
const PROFILE_FAVORITE_KINDS = [
    'fav_games' => 'game',
    'fav_watch' => 'watch',
    'fav_music' => 'music',
    'fav_read' => 'read',
];

/** Quanti preferiti per sezione: quattro, otto con il Premium. */
function profile_favorites_limit(bool $isPremium): int
{
    return $isPremium ? 8 : 4;
}

/**
 * I preferiti di un utente, divisi per tipo.
 *
 * Senza la migration v7 la tabella non esiste: si restituiscono liste vuote e
 * le quattro sezioni non compaiono nemmeno, invece di far saltare la query.
 *
 * @return array<string,array<int,array<string,mixed>>> tipo => righe
 */
function profile_list_favorites(mysqli $mysqli, int $userId, bool $onlyVisible = true): array
{
    $empty = array_fill_keys(array_values(PROFILE_FAVORITE_KINDS), []);
    if (!profile_favorites_available($mysqli)) {
        return $empty;
    }

    $sql = 'SELECT id, kind, title, subtitle, image_url, url, meta, source, sort_order, is_visible
            FROM utenti_profile_favorites
            WHERE utente_id = ?' . ($onlyVisible ? ' AND is_visible = 1' : '') . '
            ORDER BY sort_order ASC, id ASC';

    $stmt = $mysqli->prepare($sql);
    if (!$stmt) {
        return $empty;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $byKind = $empty;
    foreach ($rows as $row) {
        $kind = (string)($row['kind'] ?? '');
        if (!isset($byKind[$kind])) continue;
        $byKind[$kind][] = $row;
    }
    return $byKind;
}

function profile_media_type_from_url(?string $url, string $fallback = 'image'): string
{
    $path = strtolower((string)(parse_url((string)$url, PHP_URL_PATH) ?: ''));
    if (preg_match('/\.(mp4|webm)$/', $path)) return 'video';
    if (preg_match('/\.gif$/', $path)) return 'gif';
    if (preg_match('/\.(jpg|jpeg|png|webp|avif)$/', $path)) return 'image';
    return profile_allowed_value($fallback, ['image', 'gif', 'video'], 'image');
}

function profile_content_type_label(string $type): string
{
    return match ($type) {
        'edit' => 'Edit',
        'video' => 'Video',
        'game' => 'Gioco',
        'post' => 'Post',
        'text' => 'Testo',
        'image' => 'Immagine',
        'gif' => 'GIF',
        default => 'Contenuto',
    };
}

function profile_activity_icon(string $type): string
{
    return match ($type) {
        'project' => 'fa-solid fa-cubes',
        'content' => 'fa-solid fa-play',
        'badge' => 'fa-solid fa-trophy',
        'link' => 'fa-solid fa-link',
        'social' => 'fa-solid fa-share-nodes',
        'media' => 'fa-solid fa-image',
        'music' => 'fa-solid fa-music',
        'discord' => 'fa-brands fa-discord',
        'status' => 'fa-solid fa-signal',
        'theme' => 'fa-solid fa-palette',
        default => 'fa-solid fa-clock',
    };
}

function profile_hex_to_rgb(string $hex): ?array
{
    $hex = ltrim($hex, '#');
    if (strlen($hex) === 3) {
        $r = hexdec(substr($hex, 0, 1) . substr($hex, 0, 1));
        $g = hexdec(substr($hex, 1, 1) . substr($hex, 1, 1));
        $b = hexdec(substr($hex, 2, 1) . substr($hex, 2, 1));
    } elseif (strlen($hex) === 6) {
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
    } else {
        return null;
    }
    return [$r, $g, $b];
}

function profile_list_visible_badges(mysqli $mysqli, int $userId): array
{
    $isPremium = false;
    $stmtPrem = $mysqli->prepare("SELECT is_premium FROM utenti WHERE id = ? LIMIT 1");
    if ($stmtPrem) {
        $stmtPrem->bind_param("i", $userId);
        $stmtPrem->execute();
        $resPrem = $stmtPrem->get_result()->fetch_assoc();
        $isPremium = (int)($resPrem['is_premium'] ?? 0) === 1;
        $stmtPrem->close();
    }

    $limitClause = $isPremium ? "" : "LIMIT 8";

    $stmt = $mysqli->prepare("
        (SELECT 'achievement' AS badge_source,
                a.id,
                a.nome,
                a.nome_en,
                COALESCE(NULLIF(upb.custom_description, ''), a.descrizione) AS descrizione,
                COALESCE(NULLIF(upb.custom_description, ''), a.descrizione_en) AS descrizione_en,
                a.img_url,
                a.punti,
                upb.sort_order,
                NULL AS color,
                0 AS glow,
                'none' AS animation,
                'custom' AS badge_type,
                NULL AS icon
         FROM utenti_profile_badges upb
         INNER JOIN achievement a ON a.id = upb.achievement_id
         INNER JOIN utenti_achievement ua ON ua.achievement_id = a.id AND ua.utente_id = upb.utente_id
         WHERE upb.utente_id = ? AND upb.is_visible = 1)
        UNION ALL
        (SELECT 'custom' AS badge_source,
                cb.id,
                cb.name AS nome,
                cb.name_en AS nome_en,
                cb.descrizione,
                cb.descrizione_en,
                cb.image_url AS img_url,
                0 AS punti,
                ucb.sort_order,
                cb.color,
                cb.glow,
                cb.animation,
                cb.badge_type,
                cb.icon
         FROM user_custom_badges ucb
         INNER JOIN custom_badges cb ON cb.id = ucb.badge_id
         WHERE ucb.utente_id = ? AND ucb.is_visible = 1)
        ORDER BY sort_order ASC, id ASC
        $limitClause
    ");
    if (!$stmt) {
        return [];
    }
    $stmt->bind_param('ii', $userId, $userId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows ?: [];
}

function profile_list_unlocked_badges(mysqli $mysqli, int $userId): array
{
    $stmt = $mysqli->prepare("
        SELECT a.id, a.nome, a.nome_en, a.descrizione_en, a.img_url, a.punti,
               CASE WHEN upb.id IS NULL THEN 0 ELSE 1 END AS selected
        FROM utenti_achievement ua
        INNER JOIN achievement a ON a.id = ua.achievement_id
        LEFT JOIN utenti_profile_badges upb ON upb.utente_id = ua.utente_id AND upb.achievement_id = a.id AND upb.is_visible = 1
        WHERE ua.utente_id = ?
        ORDER BY selected DESC, ua.data DESC
    ");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows ?: [];
}

function profile_list_all_user_badges(mysqli $mysqli, int $userId): array
{
    $stmt = $mysqli->prepare("
        (SELECT 'achievement' AS badge_source,
                a.id,
                a.nome,
                a.nome_en,
                a.img_url,
                NULL AS icon,
                NULL AS color,
                0 AS glow,
                'none' AS animation,
                'custom' AS badge_type,
                CASE WHEN upb.id IS NULL THEN 0 ELSE 1 END AS selected,
                COALESCE(upb.sort_order, 999) AS sort_order
         FROM utenti_achievement ua
         INNER JOIN achievement a ON a.id = ua.achievement_id
         LEFT JOIN utenti_profile_badges upb ON upb.utente_id = ua.utente_id AND upb.achievement_id = a.id
         WHERE ua.utente_id = ?)
        UNION ALL
        (SELECT 'custom' AS badge_source,
                cb.id,
                cb.name AS nome,
                cb.name_en AS nome_en,
                cb.image_url AS img_url,
                cb.icon,
                cb.color,
                cb.glow,
                cb.animation,
                cb.badge_type,
                COALESCE(ucb.is_visible, 0) AS selected,
                COALESCE(ucb.sort_order, 999) AS sort_order
         FROM user_custom_badges ucb
         INNER JOIN custom_badges cb ON cb.id = ucb.badge_id
         WHERE ucb.utente_id = ?)
        ORDER BY selected DESC, sort_order ASC, id ASC
    ");
    if (!$stmt) {
        return [];
    }
    $stmt->bind_param('ii', $userId, $userId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows ?: [];
}

function profile_fetch_discord_server_data(?string $inviteCode): ?array
{
    if (empty($inviteCode)) {
        return null;
    }
    $url = "https://discord.com/api/v10/invites/" . urlencode($inviteCode) . "?with_counts=true";
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_USERAGENT, 'CripsumProfileWidget/1.0 (PHP)');
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 200 && $response) {
        $data = json_decode($response, true);
        if (is_array($data) && isset($data['guild'])) {
            return [
                'code' => $data['code'] ?? $inviteCode,
                'server_name' => $data['guild']['name'] ?? '',
                'guild_id' => $data['guild']['id'] ?? '',
                'icon_hash' => $data['guild']['icon'] ?? null,
                'online_members' => $data['approximate_presence_count'] ?? 0,
                'total_members' => $data['approximate_member_count'] ?? 0,
                'fetched_at' => time()
            ];
        }
    }
    return null;
}



function profile_unlock_achievement(mysqli $mysqli, int $userId, int $achievementId): bool
{
    // Passa dal motore unico: così lo sblocco arriva anche al Rewind, alle
    // missioni e al popup in pagina, come tutti gli altri.
    require_once __DIR__ . '/achievements.php';
    return ach_grant($mysqli, $userId, $achievementId);
}

function profile_recent_activity(mysqli $mysqli, int $userId): array
{
    $items = [];

    $stmt = $mysqli->prepare("SELECT activity_type, label, url, created_at FROM utenti_profile_activity WHERE utente_id = ? AND is_public = 1 ORDER BY created_at DESC LIMIT 8");
    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: [];
        $stmt->close();
    }

    $stmt = $mysqli->prepare("SELECT 'badge' AS activity_type, CONCAT('Badge: ', a.nome_en) AS label, NULL AS url, ua.data AS created_at FROM utenti_achievement ua INNER JOIN achievement a ON a.id = ua.achievement_id WHERE ua.utente_id = ? ORDER BY ua.data DESC LIMIT 4");
    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $items = array_merge($items, $stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: []);
        $stmt->close();
    }

    $stmt = $mysqli->prepare("SELECT 'project' AS activity_type, CONCAT('Project: ', title) AS label, url, COALESCE(updated_at, created_at) AS created_at FROM utenti_projects WHERE utente_id = ? AND is_visible = 1 ORDER BY COALESCE(updated_at, created_at) DESC LIMIT 3");
    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $items = array_merge($items, $stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: []);
        $stmt->close();
    }

    $stmt = $mysqli->prepare("SELECT 'content' AS activity_type, CONCAT('Content: ', title) AS label, url, COALESCE(updated_at, created_at) AS created_at FROM utenti_contents WHERE utente_id = ? AND is_visible = 1 ORDER BY COALESCE(updated_at, created_at) DESC LIMIT 3");
    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $items = array_merge($items, $stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: []);
        $stmt->close();
    }

    if ($stmt = $mysqli->prepare("SELECT 'media' AS activity_type, CONCAT(block_type, ' section') AS label, NULL AS url, created_at FROM utenti_profile_blocks WHERE utente_id = ? AND is_visible = 1 ORDER BY created_at DESC LIMIT 3")) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $items = array_merge($items, $stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: []);
        $stmt->close();
    }

    usort($items, function ($a, $b) {
        return strtotime((string)($b['created_at'] ?? '1970-01-01')) <=> strtotime((string)($a['created_at'] ?? '1970-01-01'));
    });

    $seen = [];
    $deduped = [];
    foreach ($items as $item) {
        $key = ($item['activity_type'] ?? '') . '|' . ($item['label'] ?? '') . '|' . ($item['created_at'] ?? '');
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $deduped[] = $item;
        if (count($deduped) >= 6) break;
    }

    return $deduped;
}

/** Toglie Discord dal profilo. La usano auth/discord_disconnect.php e le impostazioni. */
function profile_unlink_discord(mysqli $mysqli, int $userId): bool
{
    $stmt = $mysqli->prepare('
        UPDATE utenti
        SET discord_id = NULL, discord_username = NULL, discord_global_name = NULL, discord_avatar = NULL,
            discord_use_avatar = 0, discord_use_display_name = 0, discord_connected_at = NULL, profile_updated_at = NOW()
        WHERE id = ?
    ');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $userId);
    $done = $stmt->execute();
    $stmt->close();

    // Senza Discord l'avatar torna quello del sito: get_pfp.php deve
    // dimenticare il reindirizzamento che ricordava.
    require_once __DIR__ . '/avatar_fastcache.php';
    avatar_fastcache_bump($userId);
    if (!$done) {
        return false;
    }

    profile_record_activity($mysqli, $userId, 'discord', 'Discord disconnected');
    require_once __DIR__ . '/discord_notify.php';
    notifyDiscordSiteLogs('discord_disconnect', 'Account Discord Scollegato', "L'utente ha scollegato il proprio account Discord.", [], $userId);

    return true;
}

function profile_record_activity(mysqli $mysqli, int $userId, string $type, string $label, ?string $url = null): void
{
    $type = profile_allowed_value($type, ['profile_update', 'project', 'content', 'badge', 'link', 'social', 'media', 'music', 'discord', 'status', 'theme'], 'profile_update');
    $label = profile_clean_text($label, 120);
    if ($label === '') return;
    $url = profile_is_safe_url($url) ? trim((string)$url) : null;
    $stmt = $mysqli->prepare("INSERT INTO utenti_profile_activity (utente_id, activity_type, label, url, is_public) VALUES (?, ?, ?, ?, 1)");
    $stmt->bind_param('isss', $userId, $type, $label, $url);
    $stmt->execute();
    $stmt->close();
}

function profile_handle_image_upload(array $file, int $maxBytes): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['has_file' => false];
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['has_file' => true, 'error' => 'Upload failed.'];
    }

    if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
        return ['has_file' => true, 'error' => 'The file is too large.'];
    }

    $tmp = $file['tmp_name'] ?? '';
    if (!is_uploaded_file($tmp)) {
        return ['has_file' => true, 'error' => 'Invalid file.'];
    }

    $info = @getimagesize($tmp);
    if (!$info || empty($info['mime'])) {
        return ['has_file' => true, 'error' => 'The file is not a valid image.'];
    }

    $allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    $mime = $info['mime'];
    if (!in_array($mime, $allowed, true)) {
        return ['has_file' => true, 'error' => 'Unsupported format. Use JPG, PNG, WEBP, or GIF.'];
    }

    $ext = 'png';
    if ($mime === 'image/jpeg' || $mime === 'image/jpg') {
        $ext = 'jpg';
    } elseif ($mime === 'image/webp') {
        $ext = 'webp';
    } elseif ($mime === 'image/gif') {
        $ext = 'gif';
    }

    return [
        'has_file' => true,
        'tmp_path' => $tmp,
        'mime' => $mime,
        'ext' => $ext
    ];
}


function profile_handle_background_upload(array $file, int $maxBytes): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['has_file' => false];
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['has_file' => true, 'error' => 'Upload non riuscito.'];
    }

    if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
        return ['has_file' => true, 'error' => 'File troppo pesante.'];
    }

    $tmp = $file['tmp_name'] ?? '';
    if (!is_uploaded_file($tmp)) {
        return ['has_file' => true, 'error' => 'File non valido.'];
    }

    $originalName = strtolower((string)($file['name'] ?? ''));
    $extension = pathinfo($originalName, PATHINFO_EXTENSION);
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp) ?: '';

    $imageInfo = @getimagesize($tmp);
    if ($imageInfo && !empty($imageInfo['mime'])) {
        $mime = $imageInfo['mime'];
    }

    $allowedImages = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    $allowedVideos = ['video/mp4', 'video/webm'];

    $isImage = in_array($mime, $allowedImages, true);
    $isVideo = in_array($mime, $allowedVideos, true) && in_array($extension, ['mp4', 'webm'], true);

    if (!$isImage && !$isVideo) {
        return ['has_file' => true, 'error' => 'Formato non supportato. Usa JPG, PNG, WEBP, GIF, MP4 o WEBM.'];
    }

    $exts = [
        'image/jpeg' => 'jpg',
        'image/jpg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'video/mp4' => 'mp4',
        'video/webm' => 'webm'
    ];
    $ext = $exts[$mime] ?? $extension;

    return [
        'has_file' => true,
        'tmp_path' => $tmp,
        'mime' => $mime,
        'ext' => $ext
    ];
}


function profile_handle_audio_upload(array $file, int $maxBytes): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['has_file' => false];
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['has_file' => true, 'error' => 'Upload audio non riuscito.'];
    }

    if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
        return ['has_file' => true, 'error' => 'MP3 troppo pesante.'];
    }

    $tmp = $file['tmp_name'] ?? '';
    if (!is_uploaded_file($tmp)) {
        return ['has_file' => true, 'error' => 'File audio non valido.'];
    }

    $originalName = strtolower((string)($file['name'] ?? ''));
    $extension = pathinfo($originalName, PATHINFO_EXTENSION);
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp) ?: '';

    $allowedMimes = ['audio/mpeg', 'audio/mp3', 'audio/x-mpeg', 'audio/x-mp3', 'audio/mpeg3', 'application/octet-stream'];
    if ($extension !== 'mp3' || !in_array($mime, $allowedMimes, true)) {
        return ['has_file' => true, 'error' => 'Formato audio non supportato. Usa solo MP3.'];
    }

    return [
        'has_file' => true,
        'blob' => file_get_contents($tmp),
        'mime' => 'audio/mpeg',
    ];
}

function profile_social_icon_class(string $platform): string
{
    $map = [
        'tiktok' => 'fa-brands fa-tiktok',
        'instagram' => 'fa-brands fa-instagram',
        'youtube' => 'fa-brands fa-youtube',
        'twitch' => 'fa-brands fa-twitch',
        'github' => 'fa-brands fa-github',
        'discord' => 'fa-brands fa-discord',
        'telegram' => 'fa-brands fa-telegram',
        'x' => 'fa-brands fa-x-twitter',
        'twitter' => 'fa-brands fa-x-twitter',
        'spotify' => 'fa-brands fa-spotify',
        'soundcloud' => 'fa-brands fa-soundcloud',
        'steam' => 'fa-brands fa-steam',
        'reddit' => 'fa-brands fa-reddit-alien',
        'pinterest' => 'fa-brands fa-pinterest',
        'snapchat' => 'fa-brands fa-snapchat',
        'facebook' => 'fa-brands fa-facebook',
        'linkedin' => 'fa-brands fa-linkedin',
        'paypal' => 'fa-brands fa-paypal',
        'patreon' => 'fa-brands fa-patreon',
        'kick' => 'fa-solid fa-k',
        'bluesky' => 'fa-solid fa-cloud',
        'threads' => 'fa-brands fa-threads',
        'behance' => 'fa-brands fa-behance',
        'dribbble' => 'fa-brands fa-dribbble',
        'website' => 'fa-solid fa-globe',
        'email' => 'fa-solid fa-envelope',
        'other' => 'fa-solid fa-link',
    ];
    return $map[strtolower($platform)] ?? 'fa-solid fa-link';
}

function profile_status_label(string $status): string
{
    return match ($status) {
        'active' => 'Attivo',
        'paused' => 'In pausa',
        'finished' => 'Finito',
        'idea' => 'Idea',
        default => 'Attivo',
    };
}

/** I tag del profilo ripuliti (al massimo 10), per il salvataggio e per i preset. $raw: il JSON dell'editor. */
function profile_tags_clean($raw, bool $isPremium): array
{
    $decoded = json_decode(is_string($raw) ? $raw : '', true);
    $tags = [];
    foreach (array_slice(is_array($decoded) ? $decoded : [], 0, 10) as $tag) {
        if (!is_array($tag)) continue;
        $text = profile_clean_text($tag['text'] ?? '', 40);
        if ($text === '') continue;
        // 255 come le icone dei link: un file caricato supera di molto i 40
        // caratteri di una classe Font Awesome e veniva troncato.
        $icon = profile_clean_text($tag['icon'] ?? '', 255);
        if (!$isPremium && (preg_match('/^https?:\/\//i', $icon) || str_starts_with($icon, '/uploads/') || str_contains($icon, '.'))) {
            $icon = '';
        }
        $tags[] = [
            'text' => $text,
            'icon' => $icon,
            'color' => profile_optional_hex_color($tag['color'] ?? ''),
            'gradient' => profile_optional_hex_color($tag['gradient'] ?? ''),
        ];
    }
    return $tags;
}

function profile_bool_from_post(string $key, bool $default = true): int
{
    if (!array_key_exists($key, $_POST)) {
        return $default ? 1 : 0;
    }
    $value = $_POST[$key];
    if (is_array($value)) return 0;
    return in_array((string)$value, ['1', 'true', 'on', 'yes'], true) ? 1 : 0;
}

function profile_badge_rarity(int $points): array
{
    if ($points >= 100) return ['label' => 'Legendary', 'class' => 'legendary'];
    if ($points >= 50) return ['label' => 'Epic', 'class' => 'epic'];
    if ($points >= 20) return ['label' => 'Rare', 'class' => 'rare'];
    return ['label' => 'Common', 'class' => 'common'];
}

function profile_list_inventory_characters(mysqli $mysqli, int $userId): array
{
    $stmt = $mysqli->prepare("
        SELECT
            p.id,
            p.nome,
            COALESCE(p.img_url, '')  AS img_url,
            COALESCE(p.rarità, '')   AS rarità,
            up.quantità,
            CASE WHEN upc.id IS NULL THEN 0 ELSE 1 END AS selected
        FROM utenti_personaggi up
        INNER JOIN personaggi p
               ON p.id = up.personaggio_id
        LEFT JOIN utenti_profile_characters upc
               ON upc.utente_id = up.utente_id
              AND upc.personaggio_id = p.id
        WHERE up.utente_id = ?
        ORDER BY selected DESC, p.rarità DESC, p.nome ASC
    ");
    if (!$stmt) return [];
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows ?: [];
}

/**
 * Personaggi visibili sul profilo pubblico (max 12).
 */
function profile_list_displayed_characters(mysqli $mysqli, int $userId): array
{
    $stmt = $mysqli->prepare("
        SELECT
            p.id,
            p.nome,
            COALESCE(p.img_url, '') AS img_url,
            COALESCE(p.rarità, '')  AS rarità,
            up.quantità
        FROM utenti_profile_characters upc
        INNER JOIN personaggi p
               ON p.id = upc.personaggio_id
        INNER JOIN utenti_personaggi up
               ON up.utente_id = upc.utente_id
              AND up.personaggio_id = p.id
        WHERE upc.utente_id = ?
          AND upc.is_visible = 1
        ORDER BY upc.sort_order ASC, upc.id ASC
        LIMIT 12
    ");
    if (!$stmt) return [];
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows ?: [];
}

/**
 * Risolve l'URL immagine di un personaggio.
 * Se img_url è un URL assoluto lo usa direttamente, altrimenti prepende /img/.
 */
function profile_character_img_url(array $character): string
{
    $img = trim((string)($character['img_url'] ?? ''));
    if ($img === '') return '';
    if (profile_is_safe_url($img)) return $img;
    return '/img/' . ltrim($img, '/');
}

/**
 * Mappa la rarità al CSS class name (allineato a .rarity-* dei badge).
 * Aggiungi qui altri alias se il tuo sistema usa nomi diversi.
 */
function profile_character_rarity_class(string $rarity): string
{
    return match (strtolower(trim($rarity))) {
        'leggendario', 'legendary', '5', '5★', 'ur'  => 'legendary',
        'epico',       'epic',      '4', '4★', 'ssr' => 'epic',
        'raro',        'rare',      '3', '3★', 'sr'  => 'rare',
        default                                       => 'common',
    };
}

/**
 * Recupera l'elenco degli embed configurati dall'utente.
 */
function profile_list_embeds(mysqli $mysqli, int $userId, bool $onlyVisible = true): array
{
    $sql = "SELECT id, type, title, url, sort_order, is_visible FROM utenti_embeds WHERE utente_id = ?" . ($onlyVisible ? " AND is_visible = 1" : "") . " ORDER BY sort_order ASC, id ASC";
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) return [];
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows ?: [];
}

/**
 * Converte un URL di Spotify nel rispettivo link di embed sicuro.
 */
function profile_get_spotify_embed_url(string $url): ?string
{
    if (preg_match('#spotify\.com/(playlist|track|album|artist)/([a-zA-Z0-9]+)#i', $url, $matches)) {
        return 'https://open.spotify.com/embed/' . $matches[1] . '/' . $matches[2];
    }
    return null;
}

/**
 * Converte un URL di YouTube (watch, shorts, playlist o share) nel rispettivo link di embed sicuro.
 */
function profile_get_youtube_embed_url(string $url): ?string
{
    // Watch URL, shorts, share o embed
    if (preg_match('#(?:youtube\.com/watch\?v=|youtu\.be/|youtube\.com/embed/|youtube\.com/shorts/)([a-zA-Z0-9_-]+)#i', $url, $matches)) {
        $id = $matches[1];
        $embed = 'https://www.youtube.com/embed/' . $id;
        if (preg_match('#[?&]list=([a-zA-Z0-9_-]+)#i', $url, $listMatches)) {
            $embed .= '?list=' . $listMatches[1];
        }
        return $embed;
    }
    // Solo playlist
    if (preg_match('#youtube\.com/playlist\?list=([a-zA-Z0-9_-]+)#i', $url, $matches)) {
        return 'https://www.youtube.com/embed/videoseries?list=' . $matches[1];
    }
    return null;
}

/** I colori di un'etichetta («Nuovo») se scelti; senza, quelli delle pillole (profile-colors.css). */
function profile_card_tag_style(array $item): string
{
    $bg = profile_style_hex($item['card_tag_bg'] ?? null);
    $color = profile_style_hex($item['card_tag_color'] ?? null);

    return ($bg !== null ? 'background-color: ' . $bg . ';' : '') . ($color !== null ? 'color: ' . $color . ';' : '');
}

/**
 * Il testo di un nome con emoji e bandiere dentro <span class="name-emoji">,
 * che le tiene colorate anche negli effetti sfumati. \X divide per quello che
 * si vede (una bandiera sono due caratteri). Senza emoji torna il testo e
 * basta. Gemelle: assets/js/profile-name-effects.js e cosmetics.js.
 */
function profile_name_html(string $text): string
{
    $html = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    if (!preg_match('/[\x{1F000}-\x{1FAFF}\x{FE0F}]/u', $text) || !preg_match_all('/\X/u', $text, $m)) {
        return $html($text);
    }

    return implode('', array_map(static fn(string $c): string => preg_match('/[\x{1F000}-\x{1FAFF}\x{FE0F}]/u', $c)
        ? '<span class="name-emoji">' . $html($c) . '</span>' : $html($c), $m[0]));
}

function profile_format_name(string $displayName, array $styleConfig): string
{
    $effect = $styleConfig['effect'] ?? $styleConfig['animation'] ?? 'none';
    if ($effect === 'bounce') {
        $chars = preg_match_all('/\X/u', $displayName, $m) ? $m[0] : mb_str_split($displayName);
        $output = '';
        foreach ($chars as $i => $char) {
            if ($char === ' ') {
                $output .= '<span class="name-char space-char" style="--char-index: ' . $i . ';">&nbsp;</span>';
            } else {
                $output .= '<span class="name-char" style="--char-index: ' . $i . ';">' . profile_name_html($char) . '</span>';
            }
        }
        return $output;
    }
    return profile_name_html($displayName);
}

function profile_markdown_to_html(?string $markdown): string
{
    if ($markdown === null || $markdown === '') {
        return '';
    }

    $markdown = str_replace(["\r\n", "\r"], "\n", $markdown);

    $tokens = [];
    $tokenPrefix = 'CRIPSUMMDTOKEN';
    while (str_contains($markdown, $tokenPrefix)) {
        $tokenPrefix .= 'X';
    }
    $storeToken = static function (string $safeHtml) use (&$tokens, $tokenPrefix): string {
        $token = '@@' . $tokenPrefix . count($tokens) . '@@';
        $tokens[$token] = $safeHtml;
        return $token;
    };

    // Protect fenced code before applying any inline formatting.
    $markdown = preg_replace_callback(
        '/(^|\n)```[^\n]*\n(.*?)\n```(?=\n|$)/s',
        static function (array $matches) use ($storeToken): string {
            return $matches[1] . $storeToken('<pre><code>' . profile_h($matches[2]) . '</code></pre>');
        },
        $markdown
    ) ?? $markdown;

    $html = profile_h($markdown);

    // Inline code must stay literal, including underscores and asterisks.
    $html = preg_replace_callback('/`([^`\n]+)`/', static function (array $matches) use ($storeToken): string {
        return $storeToken('<code>' . $matches[1] . '</code>');
    }, $html) ?? $html;

    $sanitizeDestination = static function (string $destination, bool $image = false): ?string {
        $destination = html_entity_decode(trim($destination), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($destination === '' || preg_match('/[\x00-\x1F\x7F<>"\']/', $destination)) {
            return null;
        }

        if (str_starts_with($destination, '/')) {
            if (str_starts_with($destination, '//') || str_contains($destination, '\\')) return null;
            $path = (string)(parse_url($destination, PHP_URL_PATH) ?? '');
            if (preg_match('#(?:^|/)\.\.(?:/|$)#', $path)) return null;
            return $destination;
        }

        if (!filter_var($destination, FILTER_VALIDATE_URL)) return null;
        $scheme = strtolower((string)(parse_url($destination, PHP_URL_SCHEME) ?? ''));
        $allowedSchemes = $image ? ['http', 'https'] : ['http', 'https', 'mailto'];
        return in_array($scheme, $allowedSchemes, true) ? $destination : null;
    };

    // Extract media and links before emphasis so underscores in URLs stay literal.
    $html = preg_replace_callback('/!\[([^\]\n]*)\]\(([^)\n]+)\)/', static function (array $matches) use ($sanitizeDestination, $storeToken): string {
        $url = $sanitizeDestination($matches[2], true);
        if ($url === null) return $matches[0];
        return $storeToken('<img src="' . profile_h($url) . '" alt="' . $matches[1] . '" loading="lazy">');
    }, $html) ?? $html;

    $html = preg_replace_callback('/\[([^\]\n]+)\]\(([^)\n]+)\)/', static function (array $matches) use ($sanitizeDestination, $storeToken): string {
        $url = $sanitizeDestination($matches[2], false);
        if ($url === null) return $matches[0];
        return $storeToken('<a href="' . profile_h($url) . '" target="_blank" rel="noopener noreferrer">' . $matches[1] . '</a>');
    }, $html) ?? $html;

    // Underscores are intentionally plain text. Emphasis only uses asterisks.
    $html = preg_replace('/~~([^~\n]+)~~/', '<del>$1</del>', $html) ?? $html;
    $html = preg_replace('/(?<!\*)\*\*([^*\n]+)\*\*(?!\*)/', '<strong>$1</strong>', $html) ?? $html;
    $html = preg_replace('/(?<!\*)\*([^*\n]+)\*(?!\*)/', '<em>$1</em>', $html) ?? $html;

    $html = preg_replace('/^######\s+(.*?)$/m', '<h6>$1</h6>', $html);
    $html = preg_replace('/^#####\s+(.*?)$/m', '<h5>$1</h5>', $html);
    $html = preg_replace('/^####\s+(.*?)$/m', '<h4>$1</h4>', $html);
    $html = preg_replace('/^###\s+(.*?)$/m', '<h3>$1</h3>', $html);
    $html = preg_replace('/^##\s+(.*?)$/m', '<h2>$1</h2>', $html);
    $html = preg_replace('/^#\s+(.*?)$/m', '<h1>$1</h1>', $html);

    $html = preg_replace('/^\s*(?:\*{3,}|-{3,})\s*$/m', '<hr>', $html);

    $lines = explode("\n", $html);
    $inList = false;
    $inBlockquote = false;
    $inTable = false;
    $tableRows = [];

    $renderTable = function(array $rows): string {
        if (count($rows) === 0) return '';
        $htmlTable = '<div style="overflow-x: auto; margin: 1rem 0;"><table class="profile-markdown-table" style="width: 100%; border-collapse: collapse; border: 1px solid rgba(var(--t-ink, 255, 255, 255), 0.1);">';
        
        $hasHeader = false;
        if (count($rows) > 1) {
            $separator = trim($rows[1]);
            $separator = str_replace(['-', ':', ' ', '|'], '', $separator);
            if ($separator === '') {
                $hasHeader = true;
            }
        }
        
        if ($hasHeader) {
            $htmlTable .= '<thead><tr>';
            $cols = explode('|', $rows[0]);
            foreach ($cols as $col) {
                $htmlTable .= '<th style="border: 1px solid rgba(var(--t-ink, 255, 255, 255), 0.1); padding: 8px 12px; font-weight: 600; text-align: left;">' . trim($col) . '</th>';
            }
            $htmlTable .= '</tr></thead>';
            
            $htmlTable .= '<tbody>';
            for ($r = 2; $r < count($rows); $r++) {
                $htmlTable .= '<tr>';
                $cols = explode('|', $rows[$r]);
                foreach ($cols as $col) {
                    $htmlTable .= '<td style="border: 1px solid rgba(var(--t-ink, 255, 255, 255), 0.1); padding: 8px 12px;">' . trim($col) . '</td>';
                }
                $htmlTable .= '</tr>';
            }
            $htmlTable .= '</tbody>';
        } else {
            $htmlTable .= '<tbody>';
            foreach ($rows as $row) {
                $htmlTable .= '<tr>';
                $cols = explode('|', $row);
                foreach ($cols as $col) {
                    $htmlTable .= '<td style="border: 1px solid rgba(var(--t-ink, 255, 255, 255), 0.1); padding: 8px 12px;">' . trim($col) . '</td>';
                }
                $htmlTable .= '</tr>';
            }
            $htmlTable .= '</tbody>';
        }
        $htmlTable .= '</table></div>';
        return $htmlTable;
    };

    foreach ($lines as $i => $line) {
        $trimmed = trim($line);

        if (preg_match('/^\|(.*)\|$/', $trimmed, $matches)) {
            if ($inList) {
                $lines[$i - 1] .= '</' . $inList . '>';
                $inList = false;
            }
            if ($inBlockquote) {
                $lines[$i - 1] .= '</blockquote>';
                $inBlockquote = false;
            }

            if (!$inTable) {
                $inTable = true;
                $tableRows = [];
            }
            $tableRows[] = $matches[1];
            $lines[$i] = '__MARKDOWN_TABLE_ROW_PLACEHOLDER__'; 
            continue;
        } else {
            if ($inTable) {
                $tableHtml = $renderTable($tableRows);
                for ($k = $i - 1; $k >= 0; $k--) {
                    if ($lines[$k] === '__MARKDOWN_TABLE_ROW_PLACEHOLDER__') {
                        $lines[$k] = $tableHtml;
                        break;
                    }
                }
                $inTable = false;
            }
        }

        if (preg_match('/^&gt;\s?(.*)$/', $trimmed, $matches)) {
            if ($inList) {
                $lines[$i] = '</' . $inList . '>' . $lines[$i];
                $inList = false;
            }
            $bqContent = $matches[1];
            if (!$inBlockquote) {
                $lines[$i] = '<blockquote>' . $bqContent;
                $inBlockquote = true;
            } else {
                $lines[$i] = $bqContent;
            }
            continue;
        } else {
            if ($inBlockquote) {
                $lines[$i] = '</blockquote>' . $line;
                $inBlockquote = false;
            }
        }

        if (preg_match('/^[\*\-]\s+(.*)$/', $trimmed, $matches)) {
            $li = $matches[1];
            if ($inList !== 'ul') {
                $prefix = $inList ? '</' . $inList . '>' : '';
                $lines[$i] = $prefix . '<ul><li>' . $li . '</li>';
                $inList = 'ul';
            } else {
                $lines[$i] = '<li>' . $li . '</li>';
            }
        } else if (preg_match('/^\d+\.\s+(.*)$/', $trimmed, $matches)) {
            $li = $matches[1];
            if ($inList !== 'ol') {
                $prefix = $inList ? '</' . $inList . '>' : '';
                $lines[$i] = $prefix . '<ol><li>' . $li . '</li>';
                $inList = 'ol';
            } else {
                $lines[$i] = '<li>' . $li . '</li>';
            }
        } else {
            if ($inList) {
                $lines[$i] = '</' . $inList . '>' . $line;
                $inList = false;
            }
        }
    }

    if ($inTable) {
        $tableHtml = $renderTable($tableRows);
        for ($k = count($lines) - 1; $k >= 0; $k--) {
            if ($lines[$k] === '__MARKDOWN_TABLE_ROW_PLACEHOLDER__') {
                $lines[$k] = $tableHtml;
                break;
            }
        }
    }
    if ($inBlockquote) {
        $lines[] = '</blockquote>';
    }
    if ($inList) {
        $lines[] = '</' . $inList . '>';
    }

    $lines = array_filter($lines, function($l) { return $l !== '__MARKDOWN_TABLE_ROW_PLACEHOLDER__'; });
    $html = implode("\n", $lines);

    $html = nl2br($html);

    if ($tokens) {
        $html = strtr($html, $tokens);
    }

    $html = preg_replace('/(<h[1-6]>.*?<\/h[1-6]>)<br\s*\/?>/', '$1', $html);
    $html = preg_replace('/(<\/?(?:ul|ol)>)<br\s*\/?>/', '$1', $html);
    $html = preg_replace('/(<li>.*?<\/li>)<br\s*\/?>/', '$1', $html);
    $html = preg_replace('/(<\/blockquote>)<br\s*\/?>/', '$1', $html);
    $html = preg_replace('/(<hr>)<br\s*\/?>/', '$1', $html);
    $html = preg_replace('/(<\/table>|<\/tr>|<\/thead>|<\/tbody>|<div style="overflow-x: auto; margin: 1rem 0;">)<br\s*\/?>/', '$1', $html);
    $html = preg_replace('/(<\/pre>)<br\s*\/?>/', '$1', $html);

    return $html;
}

function profile_render_icon(?string $icon, string $default = 'fa-solid fa-link', string $class = ''): string
{
    $icon = trim((string)$icon);
    if ($icon === '') {
        $icon = $default;
    }
    if ($icon === '') {
        return '';
    }

    if (str_starts_with($icon, 'uploads/profile_media/')) {
        $icon = '/' . $icon;
    }

    // Older section configs truncated uploaded paths to 50 characters. Resolve
    // a unique matching file so existing custom icons keep working.
    if (preg_match('#^/uploads/profile_media/user_\d+/(?:media|cursor)_[a-f0-9]+$#i', $icon)) {
        $root = realpath(__DIR__ . '/..');
        if ($root !== false) {
            $matches = glob($root . str_replace('/', DIRECTORY_SEPARATOR, $icon) . '*') ?: [];
            $matches = array_values(array_filter($matches, static function ($path) {
                return is_file($path) && preg_match('/\.(?:png|jpe?g|gif|webp|svg)$/i', $path);
            }));
            if (count($matches) === 1) {
                $relative = str_replace('\\', '/', substr($matches[0], strlen($root)));
                $icon = '/' . ltrim($relative, '/');
            }
        }
    }

    $isRemoteImage = preg_match('/^https?:\/\//i', $icon) === 1 && profile_is_safe_url($icon, true);
    $isUploadedImage = str_starts_with($icon, '/uploads/profile_media/') && profile_is_safe_url($icon, true);

    if ($isRemoteImage || $isUploadedImage) {
        $fallbackClass = trim($default) !== '' ? trim($default) : 'fa-solid fa-image';
        return '<span class="profile-custom-icon-wrap ' . profile_h($class) . '">' .
            '<img src="' . profile_h($icon) . '" class="profile-custom-icon" alt="" onerror="this.parentElement.classList.add(\'is-broken\')">' .
            '<i class="profile-custom-icon-fallback ' . profile_h($fallbackClass) . '" aria-hidden="true"></i>' .
            '</span>';
    }

    // Tutto cio' che non e' un'immagine valida deve essere una classe Font Awesome:
    // un percorso o un URL non accettato torna all'icona di default.
    if (!preg_match('/^[a-z0-9 _-]+$/i', $icon)) {
        if (!preg_match('/^[a-z0-9 _-]+$/i', trim($default))) {
            return '';
        }
        $icon = trim($default);
    }

    return '<i class="' . profile_h($icon) . ' ' . profile_h($class) . '"></i>';
}

/**
 * Collects every `/uploads/profile_media/user_<id>/...` filename referenced by
 * a blob of text and records it in $referencedFiles.
 *
 * Values arrive from very different places: plain columns, JSON columns encoded
 * with `json_encode()` (which escapes `/` as `\/` unless JSON_UNESCAPED_SLASHES
 * is used), HTML/markdown block bodies, and even HTML-escaped attributes. All of
 * those are normalised before matching, otherwise perfectly referenced files
 * look orphaned and get deleted.
 */
function profile_collect_media_references(?string $text, int $userId, array &$referencedFiles): void
{
    $text = (string)$text;
    // Cheap reject first: most values (and every binary blob) never mention the
    // media folder, and this runs over every column of every profile row.
    if ($text === '' || stripos($text, 'profile_media') === false) {
        return;
    }

    // Undo JSON slash escaping, HTML entity escaping and URL encoding so every
    // storage format collapses to the same plain path form. JSON lists stored
    // inside another JSON document (presets hold `links_json` & friends as
    // strings) end up double or triple escaped, so every backslash is dropped
    // last instead of matching a fixed `\/` sequence.
    $normalized = str_ireplace(['\\u002f', '%2f', '&#47;', '&#x2f;', '&sol;'], '/', $text);
    $normalized = str_replace('\\', '', $normalized);

    $pattern = '#/uploads/profile_media/user_' . $userId . '/([A-Za-z0-9_.-]+)#i';
    if (!preg_match_all($pattern, $normalized, $matches) || empty($matches[1])) {
        return;
    }

    foreach ($matches[1] as $filename) {
        $filename = strtolower($filename);
        if ($filename === '') {
            continue;
        }
        $referencedFiles[$filename] = true;

        // Older section configs truncated uploaded paths to 50 characters, so
        // the stored value can be a prefix of the real filename. Keep the
        // prefix around and match it later.
        $referencedFiles['prefix:' . $filename] = true;
    }
}

/**
 * Removes files in the user's upload folder that nothing references any more.
 *
 * A file is kept when it is referenced by the live profile OR by any saved
 * preset: presets are restorable configurations, so their media has to survive
 * even while another preset is active.
 */
function profile_cleanup_unused_media(mysqli $mysqli, int $userId): void
{
    if ($userId <= 0) {
        return;
    }

    $uploadDir = __DIR__ . '/../uploads/profile_media/user_' . $userId;
    if (!is_dir($uploadDir)) {
        return;
    }

    // Files uploaded very recently may not be referenced yet: the user picked
    // them in the editor but has not saved the profile. Never collect those.
    $graceSeconds = 6 * 3600;
    $now = time();

    $filesOnDisk = [];
    try {
        $dirIter = new DirectoryIterator($uploadDir);
        foreach ($dirIter as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }
            $mtime = $fileInfo->getMTime();
            if ($mtime !== false && ($now - $mtime) < $graceSeconds) {
                continue;
            }
            $filesOnDisk[] = $fileInfo->getFilename();
        }
    } catch (Throwable $e) {
        error_log('[profile_cleanup_unused_media] ' . $e->getMessage());
        return;
    }

    if (empty($filesOnDisk)) {
        return;
    }

    $referencedFiles = [];
    $addRef = static function (?string $value) use (&$referencedFiles, $userId): void {
        profile_collect_media_references($value, $userId, $referencedFiles);
    };

    // Every query below is best-effort: a missing table must never turn into a
    // deletion spree, so a failure aborts the whole cleanup.
    $collect = static function (string $sql) use ($mysqli, $userId, $addRef): bool {
        $stmt = $mysqli->prepare($sql);
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $userId);
        if (!$stmt->execute()) {
            $stmt->close();
            return false;
        }
        $res = $stmt->get_result();
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                foreach ($row as $value) {
                    if (is_string($value)) {
                        $addRef($value);
                    }
                }
            }
        }
        $stmt->close();
        return true;
    };

    $sources = [
        // Active profile columns, including the JSON ones that can embed
        // uploaded icons (sections config, tags, name style, ...).
        "SELECT profile_pic, profile_banner, profile_cursor_custom_url, profile_cursor_custom_hover_url,
                profile_sections_config, profile_tags_json, profile_music_url, profile_name_style"
            . (profile_v7_column_available($mysqli, 'profile_music_cover') ? ', profile_music_cover' : '') . "
         FROM utenti WHERE id = ?",
        "SELECT title, body, media_url FROM utenti_profile_blocks WHERE utente_id = ?",
        "SELECT title, description, url, icon FROM utenti_links WHERE utente_id = ?",
        "SELECT title, description, url, image_url" . (profile_item_icons_available($mysqli) ? ', icon' : '') . " FROM utenti_projects WHERE utente_id = ?",
        "SELECT title, description, url, thumbnail_url" . (profile_item_icons_available($mysqli) ? ', icon' : '') . " FROM utenti_contents WHERE utente_id = ?",
        "SELECT label, url, icon FROM utenti_social WHERE utente_id = ?",
        "SELECT title, url FROM utenti_embeds WHERE utente_id = ?",
        // Saved presets keep their own copy of every media reference.
        "SELECT preset_data FROM utenti_presets WHERE utente_id = ?",
    ];

    if (profile_favorites_available($mysqli)) {
        $sources[] = "SELECT image_url, url FROM utenti_profile_favorites WHERE utente_id = ?";
    }

    foreach ($sources as $sql) {
        if (!$collect($sql)) {
            // Something is off with the schema; keeping the files is always the
            // safe outcome.
            error_log('[profile_cleanup_unused_media] query failed, cleanup aborted for user ' . $userId);
            return;
        }
    }

    $prefixes = [];
    foreach (array_keys($referencedFiles) as $key) {
        if (str_starts_with($key, 'prefix:')) {
            $prefixes[] = substr($key, 7);
        }
    }

    foreach ($filesOnDisk as $file) {
        $lowerFile = strtolower($file);
        if (isset($referencedFiles[$lowerFile])) {
            continue;
        }

        // Keep files whose name merely got truncated by an old column limit.
        $keep = false;
        foreach ($prefixes as $prefix) {
            if ($prefix !== '' && str_starts_with($lowerFile, $prefix)) {
                $keep = true;
                break;
            }
        }
        if ($keep) {
            continue;
        }

        @unlink($uploadDir . '/' . $file);
    }
}

/**
 * Quanti byte il **server** accetta davvero in un caricamento.
 *
 * Non basta il limite che decide il sito: se il corpo della richiesta supera
 * `post_max_size`, PHP scarta tutto il `$_POST` prima ancora di eseguire una
 * riga. Il token CSRF sparisce insieme al resto, il controllo fallisce e
 * l'utente si vede un 403 "sessione scaduta" mentre il vero problema e' che il
 * file era troppo grande per la configurazione del server.
 *
 * Vale il piu' piccolo fra i due limiti, perche' basta uno dei due a fermare
 * il caricamento.
 *
 * @return int byte, o 0 se il server non dichiara limiti
 */
function profile_server_upload_limit(): int
{
    $leggi = static function (string $chiave): int {
        $valore = trim((string)ini_get($chiave));
        if ($valore === '' || $valore === '-1') {
            return 0; // nessun limite dichiarato
        }

        $numero = (float)$valore;
        switch (strtolower(substr($valore, -1))) {
            case 'g': $numero *= 1024 * 1024 * 1024; break;
            case 'm': $numero *= 1024 * 1024; break;
            case 'k': $numero *= 1024; break;
        }

        return (int)$numero;
    };

    $limiti = array_filter([$leggi('post_max_size'), $leggi('upload_max_filesize')]);

    return $limiti ? (int)min($limiti) : 0;
}

/**
 * Il limite buono per un campo: il piu' basso fra quello del sito e quello del
 * server. Inutile promettere 50 MB se poi il server ne accetta 8.
 */
function profile_effective_upload_limit(int $limiteSito): int
{
    $server = profile_server_upload_limit();

    // Il corpo della richiesta porta anche gli altri campi del form: si lascia
    // un margine, altrimenti un file esattamente al limite lo sfora lo stesso.
    $server = $server > 0 ? max(0, $server - 256 * 1024) : 0;

    return $server > 0 ? (int)min($limiteSito, $server) : $limiteSito;
}

/** Byte in una misura leggibile, per i messaggi d'errore. */
function profile_format_bytes(int $bytes): string
{
    if ($bytes >= 1024 * 1024) {
        $mb = $bytes / (1024 * 1024);
        return rtrim(rtrim(number_format($mb, 1, ',', ''), '0'), ',') . ' MB';
    }

    if ($bytes >= 1024) {
        return round($bytes / 1024) . ' KB';
    }

    return $bytes . ' byte';
}
