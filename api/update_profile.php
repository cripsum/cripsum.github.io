<?php
require_once __DIR__ . '/../config/session_init.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/profile_helpers.php';
require_once __DIR__ . '/../includes/mission_tracker.php';

checkBan($mysqli);

if (!isLoggedIn()) {
    profile_json_response(['ok' => false, 'message' => 'You must be logged in.'], 401);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    profile_json_response(['ok' => false, 'message' => 'Invalid method.'], 405);
}

/**
 * Caricamento piu' grande di quanto il server accetti.
 *
 * Quando il corpo della richiesta supera `post_max_size`, PHP scarta **tutto**
 * il `$_POST` e il `$_FILES` prima che questo file venga eseguito: restano
 * vuoti anche se il browser ha spedito megabyte. Il token CSRF sparisce con il
 * resto, il controllo qui sotto fallisce, e all'utente arrivava un 403
 * "sessione scaduta" mentre il problema vero era il file troppo pesante.
 *
 * Si riconosce dal fatto che il browser dichiara un corpo lungo ma a noi non
 * e' arrivato niente.
 */
$lunghezzaInviata = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);

if ($lunghezzaInviata > 0 && !$_POST && !$_FILES) {
    $limite = profile_server_upload_limit();

    profile_json_response([
        'ok' => false,
        'message' => $limite > 0
            ? sprintf(
                'File troppo pesante per il server: il massimo per un invio è %s. Prova con un file più leggero.',
                profile_format_bytes($limite)
            )
            : 'File troppo pesante: il server ha rifiutato l\'invio.',
        'server_limit' => $limite,
    ], 413);
}

if (!profile_validate_csrf($_POST['csrf_token'] ?? null)) {
    // Il codice serve a distinguere questo 403 dall'altro (profilo non tuo):
    // dal browser erano identici, e capire quale dei due fosse scattato
    // richiedeva di indovinare.
    profile_json_response([
        'ok' => false,
        'message' => 'Sessione scaduta. Ricarica la pagina e riprova.',
        'code' => 'csrf',
    ], 403);
}

$currentUserId = (int)$_SESSION['user_id'];
$targetUserId = isset($_POST['target_user_id']) && profile_is_staff() ? (int)$_POST['target_user_id'] : $currentUserId;

if (!profile_can_edit($targetUserId)) {
    profile_json_response([
        'ok' => false,
        'message' => 'Non puoi modificare questo profilo.',
        'code' => 'not_owner',
    ], 403);
}

$profile = profile_get_edit_profile($mysqli, $targetUserId);
if (!$profile) {
    profile_json_response(['ok' => false, 'message' => 'Profile not found.'], 404);
}
$isPremium = (int)($profile['is_premium'] ?? 0) === 1;

$username = trim((string)($_POST['username'] ?? ''));
$displayName = profile_clean_text($_POST['display_name'] ?? '', 40);
$displayNameDb = $displayName !== '' ? $displayName : null;

$bio = trim((string)($_POST['bio'] ?? ''));
$bio = mb_substr($bio, 0, 280, 'UTF-8');
$bioDb = $bio !== '' ? $bio : null;
$accentColor = profile_normalize_hex_color($_POST['accent_color'] ?? '');
$secondaryColor = profile_normalize_hex_color($_POST['profile_secondary_color'] ?? PROFILE_SITE_LOOK['dark']['profile_secondary_color']);
$cardColorDb = profile_optional_hex_color($_POST['profile_card_color'] ?? '');
$textColorDb = profile_optional_hex_color($_POST['profile_text_color'] ?? '');
// Forme, bordo e nome passano da profile_style.php, come la lettura.
$styleColumns = profile_style_columns_from_input($_POST, $profile);
$buttonShape = $styleColumns['profile_button_shape'];
// La lista dei font sta in profile_font_catalog() (includes/profile_style.php),
// insieme a quali sono Premium: qui non si duplica piu' niente.
$font = profile_font_normalize($_POST['profile_font'] ?? 'Poppins', $isPremium);
$borderRadius = (int)($_POST['profile_border_radius'] ?? 30);
if ($borderRadius < 0 || $borderRadius > 40) $borderRadius = 30;
$cardOpacity = (int)($_POST['profile_card_opacity'] ?? 68);
if ($cardOpacity < 0 || $cardOpacity > 100) $cardOpacity = 68;
$cardBlur = (int)($_POST['profile_card_blur'] ?? 20);
if ($cardBlur < 0 || $cardBlur > 40) $cardBlur = 20;
$borderColorDb = profile_optional_hex_color($_POST['profile_border_color'] ?? '');
$borderWidth = $styleColumns['profile_border_width'];
$borderOpacity = (int)($_POST['profile_border_opacity'] ?? 100);
if ($borderOpacity < 0 || $borderOpacity > 100) $borderOpacity = 100;

$uiShape = $styleColumns['profile_ui_shape'];
$avatarShape = profile_allowed_value((string)($_POST['profile_avatar_shape'] ?? 'circle'), ['circle', 'squircle', 'square', 'hexagon', 'octagon', 'badge'], 'circle');
$socialSize = (int)($_POST['profile_social_size'] ?? 42);
if ($socialSize < 32 || $socialSize > 72) $socialSize = 42;
$iconSpacing = (int)($_POST['profile_icon_spacing'] ?? 8);
if ($iconSpacing < 0 || $iconSpacing > 24) $iconSpacing = 8;
$badgeSize = (int)($_POST['profile_badge_size'] ?? 24);
if ($badgeSize < 16 || $badgeSize > 60) $badgeSize = 24;

$theme = profile_allowed_value((string)($_POST['profile_theme'] ?? 'dark'), ['dark', 'light'], 'dark');
// L'editor sceglie uno fra cinque layout; "a schermate" e' standard + snap.
[$layout, $layoutSnapChoice] = profile_layout_from_input($_POST, $isPremium);
$visibility = profile_allowed_value((string)($_POST['profile_visibility'] ?? 'public'), ['public', 'logged_in', 'friends', 'private'], 'public');
$discordId = trim((string)($_POST['discord_id'] ?? ''));
$discordIdDb = $discordId !== '' ? $discordId : null;
$discordUseAvatar = profile_bool_from_post('discord_use_avatar', false);
$discordUseDisplayName = profile_bool_from_post('discord_use_display_name', false);
$profileStatus = profile_clean_text($_POST['profile_status'] ?? '', 60);
$profileStatusDb = $profileStatus !== '' ? $profileStatus : null;
$musicUrl = trim((string)($_POST['profile_music_url'] ?? ''));
$musicUrlDb = $musicUrl !== '' ? $musicUrl : null;
$musicTitle = profile_clean_text($_POST['profile_music_title'] ?? '', 80);
$musicTitleDb = $musicTitle !== '' ? $musicTitle : null;
$musicArtist = profile_clean_text($_POST['profile_music_artist'] ?? '', 80);
$musicArtistDb = $musicArtist !== '' ? $musicArtist : null;
$showAudioPlayer = profile_bool_from_post('profile_show_audio_player', true);
$showAudioBtn = profile_bool_from_post('profile_show_audio_btn', true);
$audioBtnPosition = profile_allowed_value((string)($_POST['profile_audio_btn_position'] ?? 'bottom-right'), ['top-left', 'top-right', 'bottom-left', 'bottom-right'], 'bottom-right');
$audioDefaultVolume = min(max((float)($_POST['profile_audio_default_volume'] ?? 0.18), 0.0), 1.0);
// Fino alla migration dei colori l'editor manda ancora il vecchio «Scurisci lo
// sfondo»; dopo non arriva piu' e la colonna resta com'e'.
$bgOverlayOpacity = isset($_POST['profile_bg_overlay_opacity']) ? min(max((float)$_POST['profile_bg_overlay_opacity'], 0.0), 1.0) : null;
$bgBlur = min(max((int)($_POST['profile_bg_blur'] ?? 0), 0), 40);
$bgOrbsOpacity = min(max((float)($_POST['profile_bg_orbs_opacity'] ?? 0), 0.0), 1.0);
$profileEffect = profile_allowed_value((string)($_POST['profile_effect'] ?? 'none'), ['none', 'cursor_glow', 'soft_particles', 'scanlines', 'ambient', 'aurora', 'gradient_waves', 'stars', 'spotlight', 'digital_noise', 'glass_rain', 'sakura_falling', 'cyber_grid', 'bg_grain'], 'none');
$allowedFreeEffects = ['none', 'cursor_glow', 'stars', 'soft_particles', 'scanlines', 'ambient', 'aurora', 'gradient_waves', 'cyber_grid'];
if (!$isPremium && !in_array($profileEffect, $allowedFreeEffects, true)) {
    $profileEffect = 'none';
}
$avatarRingEnabled = profile_bool_from_post('avatar_ring_enabled', true);
$avatarRingStyle = profile_ring_normalize($_POST['avatar_ring_style'] ?? 'spin');
$avatarRingColor = profile_normalize_hex_color($_POST['avatar_ring_color'] ?? $accentColor);
$avatarBorder = profile_bool_from_post('profile_avatar_border', true);

$profileNameStyleJson = $styleColumns['profile_name_style'];
$showStats = profile_bool_from_post('profile_show_stats', true);
$showSocials = profile_bool_from_post('profile_show_socials', true);
$showLinks = profile_bool_from_post('profile_show_links', true);
$showProjects = profile_bool_from_post('profile_show_projects', true);
$showContents = profile_bool_from_post('profile_show_contents', true);
$showBlocks = profile_bool_from_post('profile_show_blocks', true);
$showBadges = profile_bool_from_post('profile_show_badges', true);
$showActivity = profile_bool_from_post('profile_show_activity', true);
$showDiscord = profile_bool_from_post('profile_show_discord', true);
$showCharacters = profile_bool_from_post('profile_show_characters', true);
$clickToEnter = profile_bool_from_post('profile_click_to_enter', false);
$bgUseVideoAudio = profile_bool_from_post('profile_bg_use_video_audio', false) ? 1 : 0;
$enterText = profile_clean_text($_POST['profile_enter_text'] ?? '', 80);
$enterTextDb = $enterText !== '' ? $enterText : null;
$socialsStyle = profile_allowed_value((string)($_POST['profile_socials_style'] ?? 'cards'), ['cards', 'icons'], 'cards');
$showEmbeds = profile_bool_from_post('profile_show_embeds', true);
$badgesDisplay = profile_allowed_value((string)($_POST['profile_badges_display'] ?? 'both'), ['both', 'card_only', 'tab_only', 'none'], 'both');
$badgesPosition = profile_allowed_value((string)($_POST['profile_badges_position'] ?? 'below_bio'), ['below_bio', 'below_username', 'right_of_name'], 'below_bio');
$discordServerInvite = trim((string)($_POST['discord_server_invite'] ?? ''));

// Premium Features 3.X Parameters Extraction & Validation
$customAlias = isset($_POST['custom_alias']) ? trim((string)$_POST['custom_alias']) : '';
$customAliasDb = $customAlias !== '' ? $customAlias : null;
if ($customAliasDb !== null) {
    if (!preg_match('/^[a-zA-Z0-9_-]{3,30}$/', $customAliasDb)) {
        profile_json_response(['ok' => false, 'message' => 'L\'alias URL personalizzato non è valido.'], 422);
    }
    // Parole riservate (cripsum_reserved_names). Si guarda solo un alias che
    // cambia: chi ha gia' un alias finito nell'elenco deve poter salvare il resto.
    $stmt = $mysqli->prepare("SELECT custom_alias FROM utenti WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $targetUserId);
    $stmt->execute();
    $currentAlias = (string)($stmt->get_result()->fetch_assoc()['custom_alias'] ?? '');
    $stmt->close();
    if (strtolower($customAliasDb) !== strtolower($currentAlias) && cripsum_is_reserved_name($customAliasDb)) {
        profile_json_response(['ok' => false, 'message' => 'Questo alias è riservato.'], 422);
    }
    $stmt = $mysqli->prepare("SELECT id FROM utenti WHERE LOWER(username) = LOWER(?) AND id != ? LIMIT 1");
    $stmt->bind_param('si', $customAliasDb, $targetUserId);
    $stmt->execute();
    if ($stmt->get_result()->fetch_assoc()) {
        $stmt->close();
        profile_json_response(['ok' => false, 'message' => 'L\'alias coincide con lo username di un altro utente.'], 422);
    }
    $stmt->close();
    $stmt = $mysqli->prepare("SELECT id FROM utenti WHERE LOWER(custom_alias) = LOWER(?) AND id != ? LIMIT 1");
    $stmt->bind_param('si', $customAliasDb, $targetUserId);
    $stmt->execute();
    if ($stmt->get_result()->fetch_assoc()) {
        $stmt->close();
        profile_json_response(['ok' => false, 'message' => 'Alias già in uso da un altro utente.'], 409);
    }
    $stmt->close();
}

$tiltEnabled = profile_bool_from_post('tilt_enabled', true) ? 1 : 0;
$tiltMax = min(max((int)($_POST['tilt_max'] ?? 15), 0), 45);
$tiltGlare = min(max((float)($_POST['tilt_glare'] ?? 0.0), 0.0), 1.0);
$tiltZoom = min(max((float)($_POST['tilt_zoom'] ?? 1.05), 1.0), 1.3);
$tiltSpeed = min(max((int)($_POST['tilt_speed'] ?? 400), 100), 2000);

$profileTagsJsonDb = json_encode(profile_tags_clean($_POST['profile_tags_json'] ?? '[]', $isPremium));

$profileTabTitle = profile_clean_text($_POST['profile_tab_title'] ?? '', 80);
$profileTabTitleDb = $profileTabTitle !== '' ? $profileTabTitle : null;
$profileTabAnimation = profile_allowed_value((string)($_POST['profile_tab_animation'] ?? 'static'), ['static', 'marquee', 'bounce', 'pulse'], 'static');
$profileTabAnimationSpeed = min(max((int)($_POST['profile_tab_animation_speed'] ?? 1000), 200), 5000);
$profileTabAnimationText = profile_clean_text($_POST['profile_tab_animation_text'] ?? '', 120);
$profileTabAnimationTextDb = $profileTabAnimationText !== '' ? $profileTabAnimationText : null;

// Lo stile angoli non esiste piu': i raggi derivano da forma e arrotondamento.
// Le colonne restano, con valori neutri.
$profileCornerStyle = 'circle';
$profileCornerStyleCustom = 8;
$profileBorderStyle = $styleColumns['profile_border_style'];

$oldInvite = $profile['discord_server_invite'] ?? '';
$discordServerCache = $profile['discord_server_cache'] ?? null;
$discordServerCacheTime = (int)($profile['discord_server_cache_time'] ?? 0);

if ($discordServerInvite !== $oldInvite) {
    if ($discordServerInvite !== '') {
        $inviteCode = trim($discordServerInvite);
        $urlParts = parse_url($inviteCode);
        if ($urlParts && isset($urlParts['path'])) {
            $path = trim($urlParts['path'], '/');
            if ($path !== '') {
                $parts = explode('/', $path);
                $inviteCode = end($parts);
            }
        }
        $widgetData = profile_fetch_discord_server_data($inviteCode);
        if ($widgetData) {
            $discordServerCache = json_encode($widgetData);
            $discordServerCacheTime = time();
        } else {
            $discordServerCache = null;
            $discordServerCacheTime = 0;
        }
    } else {
        $discordServerCache = null;
        $discordServerCacheTime = 0;
    }
}

$sectionsOrder = trim((string)($_POST['profile_sections_order'] ?? ''));
if ($sectionsOrder === '') {
    $sectionsOrder = 'links,embeds,stats,projects,blocks,contents,fav_games,fav_watch,fav_music,fav_read,characters,badges,activity,discord_server';
}
// I quattro preferiti compresi: senza, il loro posto si perdeva a ogni Salva e
// tornavano in fondo.
$allowedSectionsList = ['links', 'embeds', 'stats', 'projects', 'blocks', 'contents', 'fav_games', 'fav_watch', 'fav_music', 'fav_read', 'characters', 'badges', 'activity', 'discord_server'];
$sectionsArray = explode(',', $sectionsOrder);
$validSectionsArray = array_values(array_intersect($sectionsArray, $allowedSectionsList));
if (empty($validSectionsArray)) {
    $validSectionsArray = $allowedSectionsList;
}
$sectionsOrderDb = implode(',', $validSectionsArray);


if (!profile_is_valid_username($username)) {
    profile_json_response(['ok' => false, 'message' => 'Invalid username. Use 3-20 characters, letters, numbers, or underscores.'], 422);
}

// Parole riservate (cripsum_reserved_names), come in registrazione e nelle
// impostazioni: solo per uno username che cambia.
if (strcasecmp($username, (string)($profile['username'] ?? '')) !== 0 && cripsum_is_reserved_name($username)) {
    profile_json_response(['ok' => false, 'message' => 'Questo username è una parola del sito, scegline un altro.'], 422);
}

if (mb_strlen($bio, 'UTF-8') > 280) {
    profile_json_response(['ok' => false, 'message' => 'Bio too long.'], 422);
}

if (!profile_is_valid_discord_id($discordId)) {
    profile_json_response(['ok' => false, 'message' => 'Invalid Discord ID. Must contain only numbers.'], 422);
}

// Con Discord collegato l'ID e' quello confermato dall'autorizzazione, e non
// si cambia da qui. Nell'editor il campo e' in sola lettura, ma bastava
// mandare la richiesta a mano per sostituirlo con l'ID di un altro: ed e' da
// quell'ID che il bot riconosce l'account (comandi, premi dei giveaway, ruoli).
$connectedDiscordId = !empty($profile['discord_username']) ? trim((string)($profile['discord_id'] ?? '')) : '';
if ($connectedDiscordId !== '') {
    $discordId = $connectedDiscordId;
    $discordIdDb = $connectedDiscordId;
}

$hasConnectedDiscord = !empty($profile['discord_username']) && $discordIdDb !== null && $discordIdDb === (string)($profile['discord_id'] ?? '');
if (!$hasConnectedDiscord) {
    $discordUseAvatar = 0;
    $discordUseDisplayName = 0;
}

if (!profile_is_safe_url($musicUrl, false)) {
    profile_json_response(['ok' => false, 'message' => 'Invalid music URL.'], 422);
}

$stmt = $mysqli->prepare("SELECT id FROM utenti WHERE LOWER(username) = LOWER(?) AND id != ? LIMIT 1");
$stmt->bind_param('si', $username, $targetUserId);
$stmt->execute();
$exists = $stmt->get_result()->fetch_assoc();
$stmt->close();
if ($exists) {
    profile_json_response(['ok' => false, 'message' => 'Username already in use.'], 409);
}

$avatarLimit = $isPremium ? 10 * 1024 * 1024 : 2 * 1024 * 1024;
$avatarUpload = profile_handle_image_upload($_FILES['avatar'] ?? ['error' => UPLOAD_ERR_NO_FILE], $avatarLimit);
if (!empty($avatarUpload['error'])) {
    profile_json_response(['ok' => false, 'message' => 'Avatar: ' . $avatarUpload['error']], 422);
}

$bannerLimit = $isPremium ? 50 * 1024 * 1024 : 12 * 1024 * 1024;
$bannerUpload = profile_handle_background_upload($_FILES['banner'] ?? ['error' => UPLOAD_ERR_NO_FILE], $bannerLimit);
if (!empty($bannerUpload['error'])) {
    profile_json_response(['ok' => false, 'message' => 'Profile background: ' . $bannerUpload['error']], 422);
}

$musicUpload = profile_handle_audio_upload($_FILES['profile_music_file'] ?? ['error' => UPLOAD_ERR_NO_FILE], 12 * 1024 * 1024);
if (!empty($musicUpload['error'])) {
    profile_json_response(['ok' => false, 'message' => 'Profile audio: ' . $musicUpload['error']], 422);
}
$removeMusicUpload = !empty($_POST['remove_profile_music_upload']);
$avatarChanged = !empty($avatarUpload['has_file']);
if ($avatarChanged) {
    $discordUseAvatar = 0;
}
if (!empty($musicUpload['has_file'])) {
    $musicUrlDb = null;
}

function profile_decode_rows(string $key): array
{
    $raw = $_POST[$key] ?? '[]';
    $rows = json_decode((string)$raw, true);
    return is_array($rows) ? $rows : [];
}

try {
    $mysqli->begin_transaction();

    $stmt = $mysqli->prepare("
        UPDATE utenti
        SET username = ?, display_name = ?, bio = ?, accent_color = ?, profile_secondary_color = ?, profile_card_color = ?, profile_text_color = ?, profile_button_shape = ?, profile_theme = ?, profile_layout = ?, profile_visibility = ?, discord_id = ?, discord_use_avatar = ?, discord_use_display_name = ?, profile_status = ?,
            profile_music_url = ?, profile_music_title = ?, profile_music_artist = ?, profile_effect = ?, avatar_ring_style = ?, avatar_ring_color = ?,
            profile_show_stats = ?, profile_show_socials = ?, profile_show_links = ?, profile_show_projects = ?, profile_show_contents = ?, profile_show_blocks = ?, profile_show_badges = ?, profile_show_activity = ?, profile_show_discord = ?, profile_show_audio_player = ?, avatar_ring_enabled = ?, profile_show_characters = ?,
            profile_enter_text = ?, profile_click_to_enter = ?, profile_socials_style = ?, profile_show_embeds = ?, profile_sections_order = ?, profile_badges_display = ?,
            profile_badges_position = ?, discord_server_invite = ?, discord_server_cache = ?, discord_server_cache_time = ?,
            profile_font = ?, profile_border_radius = ?, profile_card_opacity = ?, profile_card_blur = ?, profile_border_opacity = ?, profile_border_color = ?, profile_border_width = ?,
            profile_name_style = ?,
            profile_ui_shape = ?, profile_avatar_shape = ?, profile_social_size = ?, profile_icon_spacing = ?, profile_badge_size = ?, profile_avatar_border = ?,
            custom_alias = ?, tilt_enabled = ?, tilt_max = ?, tilt_glare = ?, tilt_zoom = ?, tilt_speed = ?, profile_tags_json = ?, profile_tab_title = ?, profile_tab_animation = ?, profile_tab_animation_speed = ?, profile_tab_animation_text = ?, profile_corner_style = ?, profile_corner_style_custom = ?, profile_border_style = ?,
            profile_show_audio_btn = ?, profile_audio_btn_position = ?, profile_audio_default_volume = ?,
            profile_bg_overlay_opacity = COALESCE(?, profile_bg_overlay_opacity), profile_bg_blur = ?, profile_bg_orbs_opacity = ?,
            profile_bg_use_video_audio = ?,
            profile_updated_at = NOW()
        WHERE id = ?
    ");
    $stmt->bind_param(
        'ssssssssssssiisssssssiiiiiiiiiiiisisisssssisiiiisisssiiiisiiddisssissisisddidii',
        $username,
        $displayNameDb,
        $bioDb,
        $accentColor,
        $secondaryColor,
        $cardColorDb,
        $textColorDb,
        $buttonShape,
        $theme,
        $layout,
        $visibility,
        $discordIdDb,
        $discordUseAvatar,
        $discordUseDisplayName,
        $profileStatusDb,
        $musicUrlDb,
        $musicTitleDb,
        $musicArtistDb,
        $profileEffect,
        $avatarRingStyle,
        $avatarRingColor,
        $showStats,
        $showSocials,
        $showLinks,
        $showProjects,
        $showContents,
        $showBlocks,
        $showBadges,
        $showActivity,
        $showDiscord,
        $showAudioPlayer,
        $avatarRingEnabled,
        $showCharacters,
        $enterTextDb,
        $clickToEnter,
        $socialsStyle,
        $showEmbeds,
        $sectionsOrderDb,
        $badgesDisplay,
        $badgesPosition,
        $discordServerInvite,
        $discordServerCache,
        $discordServerCacheTime,
        $font,
        $borderRadius,
        $cardOpacity,
        $cardBlur,
        $borderOpacity,
        $borderColorDb,
        $borderWidth,
        $profileNameStyleJson,
        $uiShape,
        $avatarShape,
        $socialSize,
        $iconSpacing,
        $badgeSize,
        $avatarBorder,
        $customAliasDb,
        $tiltEnabled,
        $tiltMax,
        $tiltGlare,
        $tiltZoom,
        $tiltSpeed,
        $profileTagsJsonDb,
        $profileTabTitleDb,
        $profileTabAnimation,
        $profileTabAnimationSpeed,
        $profileTabAnimationTextDb,
        $profileCornerStyle,
        $profileCornerStyleCustom,
        $profileBorderStyle,
        $showAudioBtn,
        $audioBtnPosition,
        $audioDefaultVolume,
        $bgOverlayOpacity,
        $bgBlur,
        $bgOrbsOpacity,
        $bgUseVideoAudio,
        $targetUserId
    );
    if (!$stmt->execute()) throw new RuntimeException('Error updating profile.');
    $stmt->close();

    // Il salvataggio tocca anche `discord_use_avatar`: l'avatar puo' essere
    // cambiato, quindi get_pfp.php dimentica quello che ricordava.
    require_once __DIR__ . '/../includes/avatar_fastcache.php';
    avatar_fastcache_bump((int)$targetUserId);

    if ($isPremium) {
        $layoutSnap = $layoutSnapChoice;
        $cursorEffect = profile_allowed_value((string)($_POST['profile_cursor_effect'] ?? 'none'), ['none', 'follower', 'trail', 'trail_stars', 'cat_follower', 'trail_hearts', 'comet', 'ripple', 'fireflies', 'fireworks', 'bubbles', 'pixels', 'snow'], 'none');
        $cursorCustomUrl = isset($_POST['profile_cursor_custom_url']) ? trim((string)$_POST['profile_cursor_custom_url']) : '';
        if ($cursorCustomUrl !== '' && !profile_is_safe_url($cursorCustomUrl, false)) {
            $cursorCustomUrl = '';
        }
        $cursorCustomUrlDb = $cursorCustomUrl !== '' ? $cursorCustomUrl : null;
        $bgGrain = ($profileEffect === 'bg_grain') ? 1 : 0;
        $musicTheme = profile_allowed_value((string)($_POST['profile_music_theme'] ?? 'default'), ['default', 'retro', 'cyberpunk', 'synthwave'], 'default');
        $hideMeta = profile_bool_from_post('profile_hide_meta', false) ? 1 : 0;

        $cursorCustomHoverUrl = isset($_POST['profile_cursor_custom_hover_url']) ? trim((string)$_POST['profile_cursor_custom_hover_url']) : '';
        if ($cursorCustomHoverUrl !== '' && !profile_is_safe_url($cursorCustomHoverUrl, false)) {
            $cursorCustomHoverUrl = '';
        }
        $cursorCustomHoverUrlDb = $cursorCustomHoverUrl !== '' ? $cursorCustomHoverUrl : null;

        // Misura e punta del cursore. Un client vecchio manda ancora solo
        // "dal centro"; le colonne vecchie restano allineate per chi non ha
        // ancora la migration del cursore.
        $cursorSize = profile_cursor_size_clean($_POST['profile_cursor_size'] ?? null);
        $cursorHotspot = $cursorCustomUrlDb === null ? null : (profile_cursor_hotspot_clean($_POST['profile_cursor_hotspot'] ?? null)
            ?? (profile_bool_from_post('profile_cursor_custom_center', false) ? '50,50' : '0,0'));
        $cursorHoverHotspot = $cursorCustomHoverUrlDb === null ? null : (profile_cursor_hotspot_clean($_POST['profile_cursor_hover_hotspot'] ?? null)
            ?? (profile_bool_from_post('profile_cursor_custom_hover_center', false) ? '50,50' : '0,0'));
        $cursorCustomCenter = $cursorHotspot === '50,50' ? 1 : 0;
        $cursorCustomHoverCenter = $cursorHoverHotspot === '50,50' ? 1 : 0;
    } else {
        $layoutSnap = 0;
        $cursorEffect = 'none';
        $cursorCustomUrlDb = null;
        $bgGrain = 0;
        $musicTheme = 'default';
        $hideMeta = 0;
        $cursorCustomCenter = 0;
        $cursorCustomHoverUrlDb = null;
        $cursorCustomHoverCenter = 0;
        $cursorSize = PROFILE_CURSOR_SIZE_DEFAULT;
        $cursorHotspot = null;
        $cursorHoverHotspot = null;
    }

    // L'aspetto delle sezioni e' di tutti i piani; un client che non manda la
    // configurazione conserva quella salvata.
    $sectionsConfig = profile_sections_config_clean((string)($_POST['profile_sections_config'] ?? $profile['profile_sections_config'] ?? ''));

    // La scelta delle statistiche vale per tutti i piani e vive dentro la
    // configurazione delle sezioni. Un client che non la manda la conserva, e
    // vuota vuol dire «mai scelte»: restano le quattro di sempre.
    if ((string)($_POST['profile_stats_json'] ?? '') !== '') {
        $statsKeys = profile_stats_clean_keys((string)$_POST['profile_stats_json'], $isPremium);
    } else {
        $currentStats = profile_stats_selection($profile);
        $statsKeys = $currentStats['explicit'] ? profile_stats_clean_keys($currentStats['keys'], $isPremium) : null;
    }
    $sectionsConfig = profile_stats_merge_config($sectionsConfig, $statsKeys);

    $stmtPremium = $mysqli->prepare("
        UPDATE utenti
        SET profile_layout_snap = ?, profile_cursor_effect = ?, profile_cursor_custom_url = ?, profile_bg_grain = ?, profile_music_theme = ?, profile_sections_config = ?, profile_hide_meta = ?, profile_cursor_custom_center = ?, profile_cursor_custom_hover_url = ?, profile_cursor_custom_hover_center = ?
        WHERE id = ?
    ");
    $stmtPremium->bind_param('ississiisii', $layoutSnap, $cursorEffect, $cursorCustomUrlDb, $bgGrain, $musicTheme, $sectionsConfig, $hideMeta, $cursorCustomCenter, $cursorCustomHoverUrlDb, $cursorCustomHoverCenter, $targetUserId);
    if (!$stmtPremium->execute()) throw new RuntimeException('Error updating premium settings.');
    $stmtPremium->close();

    /*
     * Colonne della migration v7 (migrations/2026-09-20_profile_v7.sql).
     * Si scrive solo quello che esiste davvero: finche' la migration non gira
     * il salvataggio funziona come prima invece di fallire tutto.
     */
    $musicCover = trim((string)($_POST['profile_music_cover'] ?? ''));
    if (!$isPremium || !profile_is_safe_url($musicCover, false)) {
        $musicCover = '';
    }
    // Togliendo il brano se ne va anche la copertina.
    if ($removeMusicUpload && $musicUrlDb === null && empty($musicUpload['has_file'])) {
        $musicCover = '';
    }

    $v7Values = [
        'profile_music_cover' => ['s', $musicCover !== '' ? $musicCover : null],
        'profile_views_label' => ['i', profile_bool_from_post('profile_views_label', true)],
        'profile_views_pill' => ['i', profile_bool_from_post('profile_views_pill', true)],
        'profile_show_fav_games' => ['i', profile_bool_from_post('profile_show_fav_games', true)],
        'profile_show_fav_watch' => ['i', profile_bool_from_post('profile_show_fav_watch', true)],
        'profile_show_fav_music' => ['i', profile_bool_from_post('profile_show_fav_music', true)],
        'profile_show_fav_read' => ['i', profile_bool_from_post('profile_show_fav_read', true)],
        // Migration del cursore (migrations/2026-09-22_profile_cursor.sql).
        'profile_cursor_size' => ['i', $cursorSize],
        'profile_cursor_hotspot' => ['s', $cursorHotspot],
        'profile_cursor_hover_hotspot' => ['s', $cursorHoverHotspot],
    ];

    // Migration dei colori: solo i campi arrivati, cosi' una scheda dell'editor
    // aperta da prima non li azzera.
    foreach (profile_colors_from_input($_POST) as $column => $value) {
        $v7Values[$column] = [$column === 'profile_bg_opacity' ? 'i' : 's', $value];
    }

    // Le opzioni della card, con la stessa regola.
    $cardJson = profile_card_from_input($_POST, $isPremium);
    if ($cardJson !== null) {
        $v7Values['profile_card_json'] = ['s', $cardJson !== '' ? $cardJson : null];
    }

    $v7Set = [];
    $v7Types = '';
    $v7Params = [];
    foreach ($v7Values as $column => [$type, $value]) {
        if (!profile_v7_column_available($mysqli, $column)) continue;
        $v7Set[] = '`' . $column . '` = ?';
        $v7Types .= $type;
        $v7Params[] = $value;
    }

    if ($v7Set) {
        $stmtV7 = $mysqli->prepare('UPDATE utenti SET ' . implode(', ', $v7Set) . ' WHERE id = ?');
        if (!$stmtV7) throw new RuntimeException('Error updating profile extras.');
        $v7Types .= 'i';
        $v7Params[] = $targetUserId;
        $stmtV7->bind_param($v7Types, ...$v7Params);
        if (!$stmtV7->execute()) throw new RuntimeException('Error updating profile extras.');
        $stmtV7->close();
    }

    if (!empty($avatarUpload['has_file']) && isset($avatarUpload['tmp_path'], $avatarUpload['mime'], $avatarUpload['ext'])) {
        $uploadDir = __DIR__ . '/../uploads/profile_media/user_' . $targetUserId;
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        foreach (glob($uploadDir . '/avatar_*') as $oldFile) {
            @unlink($oldFile);
        }

        $randomHash = bin2hex(random_bytes(16));
        $fileName = 'avatar_' . $randomHash . '.' . $avatarUpload['ext'];
        $targetPath = $uploadDir . '/' . $fileName;

        if (move_uploaded_file($avatarUpload['tmp_path'], $targetPath)) {
            $relativeUrl = '/uploads/profile_media/user_' . $targetUserId . '/' . $fileName;
            $stmt = $mysqli->prepare("UPDATE utenti SET profile_pic = ?, profile_pic_type = ? WHERE id = ?");
            $stmt->bind_param('ssi', $relativeUrl, $avatarUpload['mime'], $targetUserId);
            if (!$stmt->execute()) throw new RuntimeException('Error saving avatar.');
            $stmt->close();

            // Le risposte ricordate di get_pfp.php valgono un giorno: senza
            // questo la foto vecchia resterebbe in giro fino a domani.
            require_once __DIR__ . '/../includes/avatar_fastcache.php';
            avatar_fastcache_bump((int)$targetUserId);

            if (function_exists('profile_unlock_achievement')) {
                profile_unlock_achievement($mysqli, $targetUserId, 2);
            }
            profile_record_activity($mysqli, $targetUserId, 'profile_update', 'Updated profile picture');
        } else {
            throw new RuntimeException('Error saving avatar file on server.');
        }
    }

    if (!empty($bannerUpload['has_file']) && isset($bannerUpload['tmp_path'], $bannerUpload['mime'], $bannerUpload['ext'])) {
        $uploadDir = __DIR__ . '/../uploads/profile_media/user_' . $targetUserId;
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        foreach (glob($uploadDir . '/banner_*') as $oldFile) {
            @unlink($oldFile);
        }

        $randomHash = bin2hex(random_bytes(16));
        $fileName = 'banner_' . $randomHash . '.' . $bannerUpload['ext'];
        $targetPath = $uploadDir . '/' . $fileName;

        if (move_uploaded_file($bannerUpload['tmp_path'], $targetPath)) {
            $relativeUrl = '/uploads/profile_media/user_' . $targetUserId . '/' . $fileName;
            $stmt = $mysqli->prepare("UPDATE utenti SET profile_banner = ?, profile_banner_type = ? WHERE id = ?");
            $stmt->bind_param('ssi', $relativeUrl, $bannerUpload['mime'], $targetUserId);
            if (!$stmt->execute()) throw new RuntimeException('Error saving profile background.');
            $stmt->close();
        } else {
            throw new RuntimeException('Error saving background file on server.');
        }
    }

    if (!empty($musicUpload['has_file']) && isset($musicUpload['blob'], $musicUpload['mime'])) {
        $stmt = $mysqli->prepare("UPDATE utenti SET profile_music_blob = ?, profile_music_mime = ?, profile_music_url = NULL WHERE id = ?");
        $null = null;
        $stmt->bind_param('bsi', $null, $musicUpload['mime'], $targetUserId);
        $stmt->send_long_data(0, $musicUpload['blob']);
        if (!$stmt->execute()) throw new RuntimeException('Error saving MP3.');
        $stmt->close();
    } elseif ($removeMusicUpload || $musicUrlDb) {
        $stmt = $mysqli->prepare("UPDATE utenti SET profile_music_blob = NULL, profile_music_mime = NULL WHERE id = ?");
        $stmt->bind_param('i', $targetUserId);
        if (!$stmt->execute()) throw new RuntimeException('Error removing MP3.');
        $stmt->close();
    }

    // Social, link, progetti, contenuti, blocchi, embed e preferiti (includes/profile_items.php).
    profile_items_save_all($mysqli, $targetUserId, $_POST, $isPremium);

    if ($musicUrlDb || !empty($musicUpload['has_file'])) {
        profile_record_activity($mysqli, $targetUserId, 'music', 'Updated profile song', $musicUrlDb ?: null);
    }

    profile_picks_save($mysqli, $targetUserId, profile_decode_rows('badges_json'), profile_decode_rows('characters_json'));

    profile_record_activity($mysqli, $targetUserId, 'profile_update', 'Updated profile');

    $mysqli->commit();

    // Clean up unused media files on server
    profile_cleanup_unused_media($mysqli, $targetUserId);

    // ── MISSION TRACKING ─────────────────────────────────────────────────────
    // Traccia solo quando l'utente modifica il PROPRIO profilo.
    // Lo staff che modifica profili altrui non genera progresso missioni.
    if ($targetUserId === $currentUserId) {
        try {
            trackMissionProgress($mysqli, $currentUserId, 'edit_profile');
        } catch (Throwable $trackErr) {
            error_log('[MissionTracking update_profile] ' . $trackErr->getMessage());
        }
    }
    // ── /MISSION TRACKING ────────────────────────────────────────────────────

    if ($targetUserId === $currentUserId) {
        $_SESSION['username'] = $username;
    }

    // R9: l'area «Cosmetici» dell'editor (pezzi dello Shop e badge accanto al
    // nome) si salva con il profilo. Solo sul proprio profilo; un pezzo che non
    // e' piu' tuo non blocca il resto: il profilo e' gia' salvato, arriva un avviso.
    $cosmSaved = null;
    $cosmWarning = null;
    if ($targetUserId === $currentUserId && isset($_POST['cosm_slots'])) {
        try {
            require_once __DIR__ . '/../includes/cosmetics/editor.php';
            $cosmSaved = cosm_editor_apply($mysqli, $currentUserId, $_POST);
        } catch (Throwable $cosmErr) {
            error_log('[cosm] salva dall\'editor: ' . $cosmErr->getMessage());
            $cosmWarning = (($_POST['editor_lang'] ?? 'it') === 'en')
                ? 'Your profile is saved, but the cosmetics were not: reload the editor and try again.'
                : 'Il profilo è salvato, i cosmetici no: ricarica l\'editor e riprova.';
        }
    }

    // Clear draft on successful save
    if (isset($_SESSION['profile_draft'][$targetUserId])) {
        unset($_SESSION['profile_draft'][$targetUserId]);
    }

    profile_json_response([
        'ok' => true,
        'message' => 'Profile saved.',
        // «Vedi profilo» dopo Pubblica: l'indirizzo vero (bio, se i profili vivono li').
        'profile_url' => cripsum_profile_url(['username' => $username, 'custom_alias' => $customAliasDb]),
        'cosm' => $cosmSaved !== null ? cosm_api_loadout_view($cosmSaved) : null,
        'cosm_warning' => $cosmWarning,
    ]);
} catch (Throwable $e) {
    $mysqli->rollback();
    profile_json_response(['ok' => false, 'message' => $e->getMessage()], 422);
}
