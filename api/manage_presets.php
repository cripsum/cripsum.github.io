<?php
require_once __DIR__ . '/../config/session_init.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/profile_helpers.php';
require_once __DIR__ . '/../includes/cosmetics/loadout.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

if (!isLoggedIn()) {
    echo json_encode(['ok' => false, 'message' => 'Devi essere loggato.']);
    exit;
}

$currentUserId = profile_current_user_id();
if ($currentUserId <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Utente non trovato.']);
    exit;
}

// Action dispatcher
$action = $_GET['action'] ?? '';
$isReadAction = $action === 'list';

if (($isReadAction && $_SERVER['REQUEST_METHOD'] !== 'GET') || (!$isReadAction && $_SERVER['REQUEST_METHOD'] !== 'POST')) {
    profile_json_response(['ok' => false, 'message' => 'Metodo non consentito.'], 405);
}

// Il preset viaggia con i file appena scelti: se il corpo supera il limite del
// server PHP scarta tutto il $_POST (come in api/update_profile.php).
if (!$isReadAction && !$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $limite = profile_server_upload_limit();
    profile_json_response(['ok' => false, 'message' => $limite > 0
        ? sprintf('File troppo pesante per il server: il massimo per un invio è %s.', profile_format_bytes($limite))
        : 'File troppo pesante: il server ha rifiutato l\'invio.'], 413);
}

if (!$isReadAction && !profile_validate_csrf($_POST['csrf_token'] ?? null)) {
    profile_json_response(['ok' => false, 'message' => 'Sessione scaduta. Ricarica la pagina.'], 419);
}

$targetSource = $isReadAction ? $_GET : $_POST;
$requestTargetUserId = isset($targetSource['target_user_id']) ? (int)$targetSource['target_user_id'] : 0;
$targetUserId = ($requestTargetUserId > 0 && profile_is_staff()) ? $requestTargetUserId : $currentUserId;

if (!profile_can_edit($targetUserId)) {
    profile_json_response(['ok' => false, 'message' => 'Non puoi modificare questo profilo.'], 403);
}

/**
 * Le colonne di `utenti` che un preset salva e rimette: un elenco solo per i
 * due versi. Un campo nuovo dell'editor va aggiunto qui. Restano fuori di
 * proposito username, alias e ID Discord: dicono chi sei, non come appare il
 * profilo. Le liste (link, badge, preferiti...) e i cosmetici sono piu' sotto.
 */
const PROFILE_PRESET_COLUMNS = [
    'display_name', 'bio', 'profile_banner_type', 'accent_color', 'profile_secondary_color',
    'profile_card_color', 'profile_text_color', 'profile_link_style', 'profile_button_shape',
    'profile_theme', 'profile_layout', 'profile_visibility', 'profile_status', 'profile_show_stats',
    'profile_show_socials', 'profile_show_links', 'profile_show_projects', 'profile_show_contents',
    'profile_show_blocks',
    'profile_show_badges', 'profile_show_activity', 'profile_show_discord', 'profile_music_url',
    'profile_music_mime', 'profile_music_title', 'profile_music_artist', 'profile_show_audio_player',
    'profile_effect', 'profile_show_characters', 'avatar_ring_enabled', 'avatar_ring_style',
    'avatar_ring_color', 'profile_enter_text', 'profile_click_to_enter', 'profile_socials_style',
    'profile_show_embeds', 'profile_sections_order', 'profile_sections_config', 'profile_badges_display', 'profile_badges_position',
    'discord_server_invite', 'profile_font', 'profile_border_radius', 'profile_card_opacity',
    'profile_card_blur', 'profile_border_opacity', 'profile_border_color', 'profile_border_width',
    'profile_name_style', 'profile_ui_shape', 'profile_avatar_shape', 'profile_social_size',
    'profile_icon_spacing', 'profile_badge_size', 'profile_button_size', 'profile_avatar_border',
    'tilt_enabled', 'tilt_max', 'tilt_glare', 'tilt_zoom', 'tilt_speed', 'profile_tags_json',
    'profile_tab_title', 'profile_tab_animation', 'profile_tab_animation_speed', 'profile_tab_animation_text',
    'profile_corner_style', 'profile_corner_style_custom', 'profile_border_style',
    'profile_hide_meta', 'profile_show_audio_btn', 'profile_audio_btn_position', 'profile_audio_default_volume',
    'profile_bg_overlay_opacity', 'profile_bg_blur', 'profile_bg_orbs_opacity', 'profile_bg_use_video_audio',
    'profile_layout_snap', 'profile_music_theme', 'profile_bg_grain', 'profile_cursor_effect',
    'profile_cursor_custom_url', 'profile_cursor_custom_center', 'profile_cursor_custom_hover_url', 'profile_cursor_custom_hover_center',
    // Migration v7: se le colonne non esistono ancora arrivano gia' con il
    // valore di ripiego da profile_v7_select_sql(), e al caricamento del
    // preset vengono saltate.
    'profile_music_cover', 'profile_views_label', 'profile_views_pill',
    'profile_show_fav_games', 'profile_show_fav_watch', 'profile_show_fav_music', 'profile_show_fav_read',
    // Migration del cursore, con la stessa regola.
    'profile_cursor_size', 'profile_cursor_hotspot', 'profile_cursor_hover_hotspot',
    // Migration dei colori, con la stessa regola.
    'profile_icon_color', 'profile_pill_color', 'profile_button_color', 'profile_bg_color', 'profile_bg_opacity',
    // Nome e foto presi da Discord (solo con l'account collegato).
    'discord_use_avatar', 'discord_use_display_name',
];

/** Il file appena scelto nell'editor e non ancora salvato, o null. Un file sbagliato ferma il salvataggio. */
function profile_preset_new_file(array $result): ?array
{
    if (!empty($result['error'])) {
        profile_json_response(['ok' => false, 'message' => $result['error']], 422);
    }
    return !empty($result['has_file']) ? $result : null;
}

/** Foto, sfondo e MP3 stanno dentro il preset: oltre un certo peso il database lo rifiuta. */
function profile_preset_db_error(mysqli_stmt $stmt, string $message): string
{
    return in_array($stmt->errno, [1153, 2006], true)
        ? 'Foto, sfondo e MP3 insieme pesano troppo per un preset: prova con uno sfondo più leggero.'
        : $message;
}

function profile_build_preset_data(mysqli $mysqli, int $targetUserId, bool $isOwner): ?array
{
    $profile = profile_get_edit_profile($mysqli, $targetUserId);
    if (!$profile) {
        return null;
    }

    $isPremium = (int)($profile['is_premium'] ?? 0) === 1;

    $presetData = [];
    // I cosmetici: quelli scelti nell'editor, anche non ancora salvati. Lo staff
    // sul profilo di un altro non ha quell'area: valgono quelli addosso.
    if (cosm_ready($mysqli)) {
        $presetData['cosmetics'] = cosm_profile_preset_data($mysqli, $targetUserId, $isOwner ? $_POST : null);
    }
    foreach (PROFILE_PRESET_COLUMNS as $col) {
        if (isset($_POST[$col])) {
            $presetData[$col] = $_POST[$col];
        } else {
            $presetData[$col] = $profile[$col] ?? null;
        }
    }

    // Gli interruttori arrivano come '0' o '1'. Uno che l'editor non manda resta
    // com'e' sul profilo: prima finiva spento nel preset.
    $booleans = [
        'tilt_enabled', 'avatar_ring_enabled', 'profile_avatar_border', 'profile_show_stats',
        'profile_show_socials', 'profile_show_links', 'profile_show_projects', 'profile_show_contents',
        'profile_show_blocks',
        'profile_show_badges', 'profile_show_activity', 'profile_show_discord', 'profile_show_audio_player',
        'profile_click_to_enter', 'profile_show_embeds', 'profile_show_characters',
        'profile_hide_meta', 'profile_show_audio_btn', 'profile_bg_use_video_audio',
        'profile_layout_snap', 'profile_cursor_custom_center', 'profile_cursor_custom_hover_center',
        'profile_views_label', 'profile_views_pill',
        'profile_show_fav_games', 'profile_show_fav_watch', 'profile_show_fav_music', 'profile_show_fav_read',
        'discord_use_avatar', 'discord_use_display_name'
    ];
    foreach ($booleans as $boolCol) {
        $presetData[$boolCol] = isset($_POST[$boolCol]) ? profile_bool_from_post($boolCol) : (int)($profile[$boolCol] ?? 0);
    }
    // La grana non ha un interruttore: e' uno degli effetti (come nel salvataggio).
    $presetData['profile_bg_grain'] = $presetData['profile_effect'] === 'bg_grain' ? 1 : 0;

    // Forme, bordo e nome come nel salvataggio del profilo. Prima il nome
    // veniva preso dal profilo salvato, perche' l'editor lo manda in campi
    // separati e non come `profile_name_style`.
    foreach (profile_style_columns_from_input($_POST + $profile, $profile) as $col => $value) {
        $presetData[$col] = $value;
    }
    if (isset($_POST['profile_layout_choice'])) {
        [$presetData['profile_layout'], $presetData['profile_layout_snap']] = profile_layout_from_input($_POST, $isPremium);
    }
    if ((string)($_POST['profile_stats_json'] ?? '') !== '') {
        $presetData['profile_sections_config'] = profile_stats_merge_config(
            is_string($presetData['profile_sections_config'] ?? null) ? $presetData['profile_sections_config'] : null,
            profile_stats_clean_keys((string)$_POST['profile_stats_json'], $isPremium)
        );
    }

    // Save layout structures as serialized lists
    $presetData['socials_json'] = $_POST['socials_json'] ?? '[]';
    $presetData['links_json'] = $_POST['links_json'] ?? '[]';
    $presetData['projects_json'] = $_POST['projects_json'] ?? '[]';
    $presetData['contents_json'] = $_POST['contents_json'] ?? '[]';
    $presetData['blocks_json'] = $_POST['blocks_json'] ?? '[]';
    $presetData['embeds_json'] = $_POST['embeds_json'] ?? '[]';
    $presetData['favorites_json'] = $_POST['favorites_json'] ?? '[]';
    $presetData['badges_json'] = $_POST['badges_json'] ?? '[]';
    $presetData['characters_json'] = $_POST['characters_json'] ?? '[]';

    // Fetch media blobs from the database
    $mediaStmt = $mysqli->prepare("SELECT profile_pic, profile_pic_type, profile_banner, profile_banner_type, profile_music_blob, profile_music_mime FROM utenti WHERE id = ? LIMIT 1");
    $mediaStmt->bind_param('i', $targetUserId);
    $mediaStmt->execute();
    $mediaRow = $mediaStmt->get_result()->fetch_assoc();
    $mediaStmt->close();

    if ($mediaRow) {
        // Read file contents if path is relative server path, else fallback to raw binary
        $picData = null;
        if ($mediaRow['profile_pic']) {
            if (str_starts_with($mediaRow['profile_pic'], '/uploads/')) {
                $filePath = __DIR__ . '/..' . $mediaRow['profile_pic'];
                if (file_exists($filePath)) {
                    $picData = base64_encode(file_get_contents($filePath));
                }
            } else {
                $picData = base64_encode($mediaRow['profile_pic']);
            }
        }
        $presetData['profile_pic_b64'] = $picData;
        $presetData['profile_pic_type'] = $mediaRow['profile_pic_type'];

        $bannerData = null;
        if ($mediaRow['profile_banner']) {
            if (str_starts_with($mediaRow['profile_banner'], '/uploads/')) {
                $filePath = __DIR__ . '/..' . $mediaRow['profile_banner'];
                if (file_exists($filePath)) {
                    $bannerData = base64_encode(file_get_contents($filePath));
                }
            } else {
                $bannerData = base64_encode($mediaRow['profile_banner']);
            }
        }
        $presetData['profile_banner_b64'] = $bannerData;
        $presetData['profile_banner_type'] = $mediaRow['profile_banner_type'];
        
        $presetData['profile_music_b64'] = $mediaRow['profile_music_blob'] ? base64_encode($mediaRow['profile_music_blob']) : null;
        $presetData['profile_music_mime'] = $mediaRow['profile_music_mime'];
    } else {
        $presetData['profile_pic_b64'] = null;
        $presetData['profile_pic_type'] = null;
        $presetData['profile_banner_b64'] = null;
        $presetData['profile_banner_type'] = null;
        $presetData['profile_music_b64'] = null;
        $presetData['profile_music_mime'] = null;
    }

    // I file appena scelti e non ancora salvati: il preset tiene quello che si
    // vede nell'anteprima, con gli stessi limiti del salvataggio.
    $noFile = ['error' => UPLOAD_ERR_NO_FILE];
    $newPic = profile_preset_new_file(profile_handle_image_upload($_FILES['avatar'] ?? $noFile, ($isPremium ? 10 : 2) * 1024 * 1024));
    if ($newPic) {
        $presetData['profile_pic_b64'] = base64_encode((string)file_get_contents($newPic['tmp_path']));
        $presetData['profile_pic_type'] = $newPic['mime'];
        $presetData['discord_use_avatar'] = 0;
    }
    $newBanner = profile_preset_new_file(profile_handle_background_upload($_FILES['banner'] ?? $noFile, ($isPremium ? 50 : 12) * 1024 * 1024));
    if ($newBanner) {
        $presetData['profile_banner_b64'] = base64_encode((string)file_get_contents($newBanner['tmp_path']));
        $presetData['profile_banner_type'] = $newBanner['mime'];
    }
    $newMusic = profile_preset_new_file(profile_handle_audio_upload($_FILES['profile_music_file'] ?? $noFile, 12 * 1024 * 1024));
    if ($newMusic) {
        $presetData['profile_music_b64'] = base64_encode($newMusic['blob']);
        $presetData['profile_music_mime'] = $newMusic['mime'];
        $presetData['profile_music_url'] = null;
    } elseif (trim((string)($_POST['profile_music_url'] ?? '')) !== '') {
        // Un link al posto dell'MP3 di prima: salvando, l'MP3 se ne va.
        $presetData['profile_music_b64'] = null;
        $presetData['profile_music_mime'] = null;
    }

    return $presetData;
}

switch ($action) {
    case 'list':
        // Solo quello che l'elenco mostra: preset_data contiene anche foto, sfondo
        // e MP3, decine di MB che il browser scaricava per due colori.
        $stmt = $mysqli->prepare("SELECT id, nome, created_at,
                JSON_UNQUOTE(JSON_EXTRACT(preset_data, '$.accent_color')) AS accent,
                JSON_UNQUOTE(JSON_EXTRACT(preset_data, '$.profile_secondary_color')) AS secondary,
                JSON_EXTRACT(preset_data, '$.cosmetics') IS NOT NULL AS has_cosmetics
            FROM utenti_presets WHERE utente_id = ? OR utente_id = ? ORDER BY created_at DESC");
        $stmt->bind_param('ii', $targetUserId, $currentUserId);
        $stmt->execute();
        $res = $stmt->get_result();
        $presets = [];
        while ($row = $res->fetch_assoc()) {
            $presets[] = [
                'id' => (int)$row['id'],
                'nome' => $row['nome'],
                'created_at' => $row['created_at'],
                'accent' => profile_optional_hex_color((string)$row['accent']),
                'secondary' => profile_optional_hex_color((string)$row['secondary']),
                'has_cosmetics' => (int)$row['has_cosmetics'] === 1,
            ];
        }
        $stmt->close();
        echo json_encode(['ok' => true, 'presets' => $presets]);
        break;

    case 'save':
        $nome = trim($_POST['preset_name'] ?? '');
        if ($nome === '') {
            echo json_encode(['ok' => false, 'message' => 'Il nome del preset non può essere vuoto.']);
            exit;
        }

        // Limit count check (5 presets max)
        $stmt = $mysqli->prepare("SELECT COUNT(*) as count FROM utenti_presets WHERE utente_id = ?");
        $stmt->bind_param('i', $targetUserId);
        $stmt->execute();
        $cntRow = $stmt->get_result()->fetch_assoc();
        $count = (int)($cntRow['count'] ?? 0);
        $stmt->close();

        $profile = profile_get_edit_profile($mysqli, $targetUserId);
        $isPremium = $profile && (int)($profile['is_premium'] ?? 0) === 1;

        if (!$isPremium) {
            echo json_encode(['ok' => false, 'message' => 'Il salvataggio dei preset personalizzati richiede un account Premium.']);
            exit;
        }

        if ($count >= 5) {
            echo json_encode(['ok' => false, 'message' => 'Hai raggiunto il limite massimo di 5 preset.']);
            exit;
        }

        $presetData = profile_build_preset_data($mysqli, $targetUserId, $targetUserId === $currentUserId);
        if (!$presetData) {
            echo json_encode(['ok' => false, 'message' => 'Profilo non trovato.']);
            exit;
        }

        $serialized = json_encode($presetData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $stmt = $mysqli->prepare("INSERT INTO utenti_presets (utente_id, nome, preset_data) VALUES (?, ?, ?)");
        $stmt->bind_param('iss', $targetUserId, $nome, $serialized);
        if ($stmt->execute()) {
            echo json_encode(['ok' => true, 'message' => 'Preset salvato con successo!']);
        } else {
            echo json_encode(['ok' => false, 'message' => profile_preset_db_error($stmt, 'Errore nel salvataggio del preset.')]);
        }
        $stmt->close();
        break;

    case 'update':
        $profile = profile_get_edit_profile($mysqli, $targetUserId);
        $isPremium = $profile && (int)($profile['is_premium'] ?? 0) === 1;
        if (!$isPremium) {
            echo json_encode(['ok' => false, 'message' => 'L\'aggiornamento dei preset personalizzati richiede un account Premium.']);
            exit;
        }

        $presetId = (int)($_POST['preset_id'] ?? 0);
        if ($presetId <= 0) {
            echo json_encode(['ok' => false, 'message' => 'Preset ID non valido.']);
            exit;
        }

        $stmt = $mysqli->prepare("SELECT id FROM utenti_presets WHERE id = ? AND (utente_id = ? OR utente_id = ?) LIMIT 1");
        $stmt->bind_param('iii', $presetId, $targetUserId, $currentUserId);
        $stmt->execute();
        $presetRow = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$presetRow) {
            echo json_encode(['ok' => false, 'message' => 'Preset non trovato.']);
            exit;
        }

        $presetData = profile_build_preset_data($mysqli, $targetUserId, $targetUserId === $currentUserId);
        if (!$presetData) {
            echo json_encode(['ok' => false, 'message' => 'Profilo non trovato.']);
            exit;
        }

        $serialized = json_encode($presetData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $stmt = $mysqli->prepare("UPDATE utenti_presets SET preset_data = ? WHERE id = ? AND (utente_id = ? OR utente_id = ?)");
        $stmt->bind_param('siii', $serialized, $presetId, $targetUserId, $currentUserId);
        if ($stmt->execute()) {
            echo json_encode(['ok' => true, 'message' => 'Preset aggiornato con successo!']);
        } else {
            echo json_encode(['ok' => false, 'message' => profile_preset_db_error($stmt, 'Errore nell\'aggiornamento del preset.')]);
        }
        $stmt->close();
        break;

    case 'load':
        $profile = profile_get_edit_profile($mysqli, $targetUserId);
        $isPremium = $profile && (int)($profile['is_premium'] ?? 0) === 1;
        if (!$isPremium) {
            echo json_encode(['ok' => false, 'message' => 'Il caricamento dei preset personalizzati richiede un account Premium.']);
            exit;
        }

        $presetId = (int)($_POST['preset_id'] ?? 0);
        if ($presetId <= 0) {
            echo json_encode(['ok' => false, 'message' => 'Preset ID non valido.']);
            exit;
        }

        $stmt = $mysqli->prepare("SELECT preset_data FROM utenti_presets WHERE id = ? AND (utente_id = ? OR utente_id = ?) LIMIT 1");
        $stmt->bind_param('iii', $presetId, $targetUserId, $currentUserId);
        $stmt->execute();
        $presetRow = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$presetRow) {
            echo json_encode(['ok' => false, 'message' => 'Preset non trovato.']);
            exit;
        }

        $presetData = json_decode($presetRow['preset_data'], true);
        if (!is_array($presetData)) {
            echo json_encode(['ok' => false, 'message' => 'Errore di decodifica dei dati del preset.']);
            exit;
        }

        // Preset data is user-controlled JSON, so the free-form columns that end
        // up in a URL or a colour are re-validated the same way the normal save
        // does. Anything invalid falls back to "unset" instead of being stored.
        $urlColumns = ['profile_cursor_custom_url', 'profile_cursor_custom_hover_url', 'profile_music_url'];
        foreach ($urlColumns as $urlCol) {
            if (array_key_exists($urlCol, $presetData)) {
                $candidate = trim((string)($presetData[$urlCol] ?? ''));
                $presetData[$urlCol] = ($candidate !== '' && profile_is_safe_url($candidate, true)) ? $candidate : null;
            }
        }
        // Misura e punta del cursore. Un preset salvato prima della migration
        // del cursore conosce solo "dal centro": la punta si ricava da li',
        // altrimenti l'immagine nuova terrebbe la punta di quella di adesso.
        if (array_key_exists('profile_cursor_size', $presetData)) {
            $presetData['profile_cursor_size'] = profile_cursor_size_clean($presetData['profile_cursor_size']);
        }
        foreach ([
            'profile_cursor_hotspot' => ['profile_cursor_custom_url', 'profile_cursor_custom_center'],
            'profile_cursor_hover_hotspot' => ['profile_cursor_custom_hover_url', 'profile_cursor_custom_hover_center'],
        ] as $hotspotCol => [$cursorUrlCol, $cursorCenterCol]) {
            if (!array_key_exists($cursorUrlCol, $presetData)) {
                continue;
            }
            $presetData[$hotspotCol] = empty($presetData[$cursorUrlCol])
                ? null
                : profile_cursor_hotspot_for($presetData, $hotspotCol, $cursorCenterCol);
        }
        // I preset di prima dei quattro colori si convertono come i profili; gli
        // altri si ricontrollano campo per campo.
        $presetData = (array_key_exists('profile_bg_opacity', $presetData) ? profile_colors_from_input($presetData) : profile_colors_from_legacy($presetData)) + $presetData;

        // "Dal centro" segue la punta, la grana segue l'effetto: come nel salvataggio.
        foreach (['profile_cursor_custom_center' => 'profile_cursor_hotspot', 'profile_cursor_custom_hover_center' => 'profile_cursor_hover_hotspot'] as $centerCol => $hotspotCol) {
            if (array_key_exists($hotspotCol, $presetData)) {
                $presetData[$centerCol] = $presetData[$hotspotCol] === '50,50' ? 1 : 0;
            }
        }
        if (array_key_exists('profile_effect', $presetData)) {
            $presetData['profile_bg_grain'] = $presetData['profile_effect'] === 'bg_grain' ? 1 : 0;
        }

        if (array_key_exists('profile_tags_json', $presetData)) {
            $presetData['profile_tags_json'] = json_encode(profile_tags_clean($presetData['profile_tags_json'], $isPremium));
        }

        // Nome e foto di Discord solo con l'account collegato. Un preset di prima
        // non li conosce: restano com'erano.
        if (empty($profile['discord_username']) || empty($profile['discord_id'])) {
            unset($presetData['discord_use_avatar'], $presetData['discord_use_display_name']);
        }

        // Required colours always keep a value; optional ones may be cleared —
        // matching what api/update_profile.php stores for the same columns.
        foreach (['accent_color', 'profile_secondary_color', 'avatar_ring_color'] as $colorCol) {
            if (array_key_exists($colorCol, $presetData)) {
                $presetData[$colorCol] = profile_normalize_hex_color($presetData[$colorCol] ?? '');
            }
        }
        foreach (['profile_card_color', 'profile_text_color', 'profile_border_color'] as $colorCol) {
            if (array_key_exists($colorCol, $presetData)) {
                $presetData[$colorCol] = profile_optional_hex_color($presetData[$colorCol] ?? '');
            }
        }

        $setParts = [];
        $types = '';
        $params = [];
        $v7Columns = profile_v7_columns();
        foreach (PROFILE_PRESET_COLUMNS as $col) {
            // Colonne della migration v7: finche' non esistono si saltano, o
            // il caricamento del preset fallirebbe tutto insieme.
            if (isset($v7Columns[$col]) && !profile_v7_column_available($mysqli, $col)) {
                continue;
            }
            if (array_key_exists($col, $presetData)) {
                $setParts[] = "`$col` = ?";
                $val = $presetData[$col];
                if (is_int($val) || is_bool($val)) {
                    $types .= 'i';
                    $params[] = (int)$val;
                } elseif (is_float($val)) {
                    $types .= 'd';
                    $params[] = (float)$val;
                } else {
                    $types .= 's';
                    $params[] = $val !== null ? (string)$val : null;
                }
            }
        }

        // Un altro server Discord: i dati ricordati sono di quello di prima, il
        // profilo li richiede alla prima visita.
        if (array_key_exists('discord_server_invite', $presetData)
            && trim((string)$presetData['discord_server_invite']) !== trim((string)($profile['discord_server_invite'] ?? ''))) {
            $setParts[] = 'discord_server_cache = NULL';
            $setParts[] = 'discord_server_cache_time = 0';
        }

        if (empty($setParts)) {
            echo json_encode(['ok' => false, 'message' => 'Nessun dato da aggiornare.']);
            exit;
        }

        $sql = "UPDATE utenti SET " . implode(', ', $setParts) . ", profile_updated_at = NOW() WHERE id = ?";
        $types .= 'i';
        $params[] = $targetUserId;

        $stmt = $mysqli->prepare($sql);
        if (!$stmt) {
            echo json_encode(['ok' => false, 'message' => 'Errore compilazione query di aggiornamento.']);
            exit;
        }

        $stmt->bind_param($types, ...$params);
        if (!$stmt->execute()) {
            $stmt->close();
            echo json_encode(['ok' => false, 'message' => 'Errore nell\'aggiornamento del profilo.']);
            exit;
        }
        $stmt->close();

        // 1. Restore Avatar (profile_pic)
        if (array_key_exists('profile_pic_b64', $presetData)) {
            if ($presetData['profile_pic_b64'] !== null) {
                $picBlob = base64_decode($presetData['profile_pic_b64']);
                $picMime = $presetData['profile_pic_type'] ?? 'image/png';
                
                $exts = [
                    'image/jpeg' => 'jpg',
                    'image/jpg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    'image/gif' => 'gif'
                ];
                $ext = $exts[$picMime] ?? 'png';
                
                $uploadDir = __DIR__ . '/../uploads/profile_media/user_' . $targetUserId;
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                
                foreach (glob($uploadDir . '/avatar_*') as $oldFile) {
                    @unlink($oldFile);
                }
                
                $randomHash = bin2hex(random_bytes(16));
                $fileName = 'avatar_' . $randomHash . '.' . $ext;
                $targetPath = $uploadDir . '/' . $fileName;
                
                if (file_put_contents($targetPath, $picBlob) !== false) {
                    $relativeUrl = '/uploads/profile_media/user_' . $targetUserId . '/' . $fileName;
                    $stmt = $mysqli->prepare("UPDATE utenti SET profile_pic = ?, profile_pic_type = ? WHERE id = ?");
                    $stmt->bind_param('ssi', $relativeUrl, $picMime, $targetUserId);
                    $stmt->execute();
                    $stmt->close();
                }
            } else {
                $stmt = $mysqli->prepare("UPDATE utenti SET profile_pic = NULL, profile_pic_type = NULL WHERE id = ?");
                $stmt->bind_param('i', $targetUserId);
                $stmt->execute();
                $stmt->close();

                $uploadDir = __DIR__ . '/../uploads/profile_media/user_' . $targetUserId;
                if (is_dir($uploadDir)) {
                    foreach (glob($uploadDir . '/avatar_*') as $oldFile) {
                        @unlink($oldFile);
                    }
                }
            }

            // La foto e' cambiata (o tolta): get_pfp.php deve dimenticare
            // quella che ricordava.
            require_once __DIR__ . '/../includes/avatar_fastcache.php';
            avatar_fastcache_bump((int)$targetUserId);
        }

        // 2. Restore Banner (profile_banner)
        if (array_key_exists('profile_banner_b64', $presetData)) {
            if ($presetData['profile_banner_b64'] !== null) {
                $bannerBlob = base64_decode($presetData['profile_banner_b64']);
                $bannerMime = $presetData['profile_banner_type'] ?? 'image/png';
                
                $exts = [
                    'image/jpeg' => 'jpg',
                    'image/jpg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    'image/gif' => 'gif',
                    'video/mp4' => 'mp4',
                    'video/webm' => 'webm'
                ];
                $ext = $exts[$bannerMime] ?? 'png';
                
                $uploadDir = __DIR__ . '/../uploads/profile_media/user_' . $targetUserId;
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                
                foreach (glob($uploadDir . '/banner_*') as $oldFile) {
                    @unlink($oldFile);
                }
                
                $randomHash = bin2hex(random_bytes(16));
                $fileName = 'banner_' . $randomHash . '.' . $ext;
                $targetPath = $uploadDir . '/' . $fileName;
                
                if (file_put_contents($targetPath, $bannerBlob) !== false) {
                    $relativeUrl = '/uploads/profile_media/user_' . $targetUserId . '/' . $fileName;
                    $stmt = $mysqli->prepare("UPDATE utenti SET profile_banner = ?, profile_banner_type = ? WHERE id = ?");
                    $stmt->bind_param('ssi', $relativeUrl, $bannerMime, $targetUserId);
                    $stmt->execute();
                    $stmt->close();
                }
            } else {
                $stmt = $mysqli->prepare("UPDATE utenti SET profile_banner = NULL, profile_banner_type = NULL WHERE id = ?");
                $stmt->bind_param('i', $targetUserId);
                $stmt->execute();
                $stmt->close();
                
                $uploadDir = __DIR__ . '/../uploads/profile_media/user_' . $targetUserId;
                if (is_dir($uploadDir)) {
                    foreach (glob($uploadDir . '/banner_*') as $oldFile) {
                        @unlink($oldFile);
                    }
                }
            }
        }

        // 3. Restore Music (profile_music_blob)
        if (array_key_exists('profile_music_b64', $presetData)) {
            if ($presetData['profile_music_b64'] !== null) {
                $musicBlob = base64_decode($presetData['profile_music_b64']);
                $musicMime = $presetData['profile_music_mime'] ?? 'audio/mpeg';
                $stmt = $mysqli->prepare("UPDATE utenti SET profile_music_blob = ?, profile_music_mime = ?, profile_music_url = NULL WHERE id = ?");
                $null = null;
                $stmt->bind_param('bsi', $null, $musicMime, $targetUserId);
                $stmt->send_long_data(0, $musicBlob);
                $stmt->execute();
                $stmt->close();
            } else {
                $stmt = $mysqli->prepare("UPDATE utenti SET profile_music_blob = NULL, profile_music_mime = NULL WHERE id = ?");
                $stmt->bind_param('i', $targetUserId);
                $stmt->execute();
                $stmt->close();
            }
        }

        // Preset payloads are built from raw POST data at save time, so they are
        // re-validated here exactly like api/update_profile.php does. Without
        // this a crafted preset could smuggle a `javascript:` URL into a link.
        $presetSafeUrl = static function ($url, bool $required = false): string {
            $url = trim((string)$url);
            return profile_is_safe_url($url, $required) ? $url : '';
        };
        $presetTag = static function (array $row) use ($isPremium): array {
            if (!$isPremium) {
                return [null, null, null];
            }
            $tagText = profile_clean_text($row['card_tag_text'] ?? '', 50);
            if ($tagText === '') {
                return [null, null, null];
            }
            return [
                $tagText,
                profile_optional_hex_color($row['card_tag_bg'] ?? ''),
                profile_optional_hex_color($row['card_tag_color'] ?? ''),
            ];
        };

        // Restore child relations within transactional execution context
        try {
            $mysqli->begin_transaction();

            // 1. Socials list restoration
            $mysqli->query("DELETE FROM utenti_social WHERE utente_id = " . $targetUserId);
            $socialRows = json_decode($presetData['socials_json'] ?? '[]', true) ?: [];
            $insertSocial = $mysqli->prepare("INSERT INTO utenti_social (utente_id, platform, label, display_username, url, sort_order, is_visible, icon) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $allowedPlatforms = ['tiktok', 'instagram', 'youtube', 'twitch', 'github', 'discord', 'telegram', 'x', 'twitter', 'spotify', 'soundcloud', 'steam', 'reddit', 'pinterest', 'snapchat', 'facebook', 'linkedin', 'paypal', 'patreon', 'kick', 'bluesky', 'threads', 'behance', 'dribbble', 'website', 'email', 'other'];
            foreach ($socialRows as $i => $row) {
                $platform = strtolower(profile_clean_text($row['platform'] ?? 'other', 32));
                $platform = in_array($platform, $allowedPlatforms, true) ? $platform : 'other';
                $label = profile_clean_text($row['label'] ?? $platform, 40);
                $displayUsername = profile_clean_text($row['display_username'] ?? '', 60);
                $displayUsernameDb = $displayUsername !== '' ? $displayUsername : null;
                $url = $presetSafeUrl($row['url'] ?? '', true);
                $visible = !empty($row['is_visible']) ? 1 : 0;
                $icon = isset($row['icon']) ? profile_clean_text($row['icon'], 255) : null;
                if ($url === '') continue;
                $insertSocial->bind_param('issssiis', $targetUserId, $platform, $label, $displayUsernameDb, $url, $i, $visible, $icon);
                $insertSocial->execute();
            }
            $insertSocial->close();

            // 2. Links list restoration
            $mysqli->query("DELETE FROM utenti_links WHERE utente_id = " . $targetUserId);
            $linkRows = json_decode($presetData['links_json'] ?? '[]', true) ?: [];
            $insertLink = $mysqli->prepare("INSERT INTO utenti_links (utente_id, title, description, url, icon, button_style, is_featured, is_visible, sort_order, card_tag_text, card_tag_bg, card_tag_color) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            foreach ($linkRows as $i => $row) {
                $title = profile_clean_text($row['title'] ?? '', 60);
                $description = profile_clean_text($row['description'] ?? '', 160);
                $url = $presetSafeUrl($row['url'] ?? '', true);
                $icon = profile_clean_text($row['icon'] ?? 'fa-solid fa-link', 255);
                if (!$isPremium && (preg_match('/^https?:\/\//i', $icon) || str_starts_with($icon, '/uploads/') || str_contains($icon, '.'))) {
                    $icon = 'fa-solid fa-link';
                }
                $buttonStyle = profile_allowed_value((string)($row['button_style'] ?? 'card'), ['card', 'compact', 'icon'], 'card');
                $featured = 0; // il pin non esiste piu': la colonna resta solo per compatibilita'
                $visible = !empty($row['is_visible']) ? 1 : 0;
                if ($title === '' || $url === '') continue;
                [$tagText, $tagBg, $tagColor] = $presetTag($row);
                $insertLink->bind_param('isssssiiisss', $targetUserId, $title, $description, $url, $icon, $buttonStyle, $featured, $visible, $i, $tagText, $tagBg, $tagColor);
                $insertLink->execute();
            }
            $insertLink->close();

            // 3. Projects list restoration
            $mysqli->query("DELETE FROM utenti_projects WHERE utente_id = " . $targetUserId);
            $projectRows = json_decode($presetData['projects_json'] ?? '[]', true) ?: [];
            // L'icona sta in una colonna che esiste solo dopo la migration: si
            // scrive a parte, dopo l'inserimento.
            $setProjectIcon = profile_item_icons_available($mysqli) ? $mysqli->prepare("UPDATE utenti_projects SET icon = ? WHERE id = ?") : null;
            $setContentIcon = profile_item_icons_available($mysqli) ? $mysqli->prepare("UPDATE utenti_contents SET icon = ? WHERE id = ?") : null;
            $presetIsPremium = (int)(profile_get_edit_profile($mysqli, $targetUserId)['is_premium'] ?? 0) === 1;
            $insertProject = $mysqli->prepare("INSERT INTO utenti_projects (utente_id, title, description, url, image_url, tech_stack, status, is_featured, is_visible, sort_order, card_tag_text, card_tag_bg, card_tag_color) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $allowedStatuses = ['active', 'paused', 'finished', 'idea'];
            foreach ($projectRows as $i => $row) {
                $title = profile_clean_text($row['title'] ?? '', 70);
                $description = profile_clean_text($row['description'] ?? '', 260);
                $url = $presetSafeUrl($row['url'] ?? '');
                $imageUrl = $presetSafeUrl($row['image_url'] ?? '');
                $techStack = profile_clean_text($row['tech_stack'] ?? '', 160);
                $status = profile_allowed_value((string)($row['status'] ?? 'active'), $allowedStatuses, 'active');
                $featured = 0; // il pin non esiste piu': la colonna resta solo per compatibilita'
                $visible = !empty($row['is_visible']) ? 1 : 0;
                if ($title === '') continue;
                [$tagText, $tagBg, $tagColor] = $presetTag($row);
                $insertProject->bind_param('issssssiiisss', $targetUserId, $title, $description, $url, $imageUrl, $techStack, $status, $featured, $visible, $i, $tagText, $tagBg, $tagColor);
                $insertProject->execute();
                if ($setProjectIcon) {
                    $itemIcon = profile_item_icon_value($row['icon'] ?? '', $presetIsPremium);
                    $itemId = (int)$mysqli->insert_id;
                    $setProjectIcon->bind_param('si', $itemIcon, $itemId);
                    $setProjectIcon->execute();
                }
            }
            $insertProject->close();

            // 4. Contents list restoration
            $mysqli->query("DELETE FROM utenti_contents WHERE utente_id = " . $targetUserId);
            $contentRows = json_decode($presetData['contents_json'] ?? '[]', true) ?: [];
            $insertContent = $mysqli->prepare("INSERT INTO utenti_contents (utente_id, content_type, title, description, url, thumbnail_url, is_featured, is_visible, sort_order, card_tag_text, card_tag_bg, card_tag_color) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $allowedTypes = ['edit', 'video', 'game', 'post', 'other'];
            foreach ($contentRows as $i => $row) {
                $cType = profile_allowed_value((string)($row['content_type'] ?? 'edit'), $allowedTypes, 'edit');
                $title = profile_clean_text($row['title'] ?? '', 70);
                $description = profile_clean_text($row['description'] ?? '', 220);
                $url = $presetSafeUrl($row['url'] ?? '');
                $thumbUrl = $presetSafeUrl($row['thumbnail_url'] ?? '');
                $featured = 0; // il pin non esiste piu': la colonna resta solo per compatibilita'
                $visible = !empty($row['is_visible']) ? 1 : 0;
                if ($title === '') continue;
                [$tagText, $tagBg, $tagColor] = $presetTag($row);
                $insertContent->bind_param('isssssiiisss', $targetUserId, $cType, $title, $description, $url, $thumbUrl, $featured, $visible, $i, $tagText, $tagBg, $tagColor);
                $insertContent->execute();
                if ($setContentIcon) {
                    $itemIcon = profile_item_icon_value($row['icon'] ?? '', $presetIsPremium);
                    $itemId = (int)$mysqli->insert_id;
                    $setContentIcon->bind_param('si', $itemIcon, $itemId);
                    $setContentIcon->execute();
                }
            }
            $insertContent->close();

            // 5. Blocks list restoration
            $mysqli->query("DELETE FROM utenti_profile_blocks WHERE utente_id = " . $targetUserId);
            $blockRows = json_decode($presetData['blocks_json'] ?? '[]', true) ?: [];
            $insertBlock = $mysqli->prepare("INSERT INTO utenti_profile_blocks (utente_id, block_type, title, body, media_url, media_type, is_featured, is_visible, sort_order, card_tag_text, card_tag_bg, card_tag_color, no_card_style, media_position, text_align, media_align, media_fit) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $allowedBTypes = ['text', 'image', 'gif', 'video'];
            if ($isPremium) {
                $allowedBTypes[] = 'markdown';
                $allowedBTypes[] = 'html';
            }
            foreach ($blockRows as $i => $row) {
                $bType = profile_allowed_value((string)($row['block_type'] ?? 'text'), $allowedBTypes, 'text');
                $title = profile_clean_text($row['title'] ?? '', 80);
                $body = trim((string)($row['body'] ?? ''));
                $maxLen = ($isPremium && in_array($bType, ['markdown', 'html'], true)) ? 5000 : 700;
                if ($isPremium && in_array($bType, ['markdown', 'html'], true)) {
                    $body = mb_substr($body, 0, $maxLen, 'UTF-8');
                } else {
                    $body = profile_clean_text($body, $maxLen);
                }
                $mediaUrl = $presetSafeUrl($row['media_url'] ?? '');
                $mType = profile_allowed_value((string)($row['media_type'] ?? $row['block_type'] ?? 'image'), $allowedBTypes, 'image');
                if ($mediaUrl === '') {
                    $mediaUrl = null;
                    $mType = 'text';
                }
                $featured = 0; // il pin non esiste piu': la colonna resta solo per compatibilita'
                $visible = !empty($row['is_visible']) ? 1 : 0;
                if ($title === '' && $body === '' && $mediaUrl === null) continue;
                [$tagText, $tagBg, $tagColor] = $presetTag($row);
                $noCardStyle = (!empty($row['no_card_style']) && $isPremium) ? 1 : 0;
                $allowedMPos = ['top', 'bottom'];
                $allowedTAlign = ['left', 'center', 'right'];
                $allowedMAlign = ['left', 'center', 'right'];
                $allowedMFit = ['cover', 'contain', 'original'];
                $mediaPosition = (isset($row['media_position']) && in_array($row['media_position'], $allowedMPos, true)) ? $row['media_position'] : 'top';
                $textAlign = (isset($row['text_align']) && in_array($row['text_align'], $allowedTAlign, true)) ? $row['text_align'] : 'left';
                $mediaAlign = (isset($row['media_align']) && in_array($row['media_align'], $allowedMAlign, true)) ? $row['media_align'] : 'center';
                $mediaFit = (isset($row['media_fit']) && in_array($row['media_fit'], $allowedMFit, true)) ? $row['media_fit'] : 'cover';
                $insertBlock->bind_param('isssssiiisssissss', $targetUserId, $bType, $title, $body, $mediaUrl, $mType, $featured, $visible, $i, $tagText, $tagBg, $tagColor, $noCardStyle, $mediaPosition, $textAlign, $mediaAlign, $mediaFit);
                $insertBlock->execute();
            }
            $insertBlock->close();

            // 6. Embeds list restoration
            $mysqli->query("DELETE FROM utenti_embeds WHERE utente_id = " . $targetUserId);
            $embedRows = json_decode($presetData['embeds_json'] ?? '[]', true) ?: [];
            $insertEmbed = $mysqli->prepare("INSERT INTO utenti_embeds (utente_id, type, title, url, sort_order, is_visible) VALUES (?, ?, ?, ?, ?, ?)");
            $allowedETypes = ['spotify', 'youtube', 'custom'];
            foreach ($embedRows as $i => $row) {
                $eType = profile_allowed_value((string)($row['type'] ?? 'spotify'), $allowedETypes, 'spotify');
                $title = profile_clean_text($row['title'] ?? '', 100);
                $titleDb = $title !== '' ? $title : null;
                $url = $presetSafeUrl($row['url'] ?? '', true);
                $visible = !empty($row['is_visible']) ? 1 : 0;
                if ($url === '') continue;
                // Il link incollato diventa quello da incorporare, come nel salvataggio.
                if ($eType === 'spotify') {
                    $url = profile_get_spotify_embed_url($url) ?: $url;
                } elseif ($eType === 'youtube') {
                    $url = profile_get_youtube_embed_url($url) ?: $url;
                }
                $insertEmbed->bind_param('isssii', $targetUserId, $eType, $titleDb, $url, $i, $visible);
                $insertEmbed->execute();
            }
            $insertEmbed->close();

            // 6b. Preferiti (giochi, anime/serie/film, canzoni, libri)
            // Solo dopo la migration v7: senza tabella si salta il ripristino
            // invece di far fallire tutto il caricamento del preset.
            if (profile_favorites_available($mysqli)) {
                $mysqli->query("DELETE FROM utenti_profile_favorites WHERE utente_id = " . $targetUserId);
                $favoriteRows = json_decode($presetData['favorites_json'] ?? '[]', true) ?: [];
                $insertFavorite = $mysqli->prepare(
                    "INSERT INTO utenti_profile_favorites (utente_id, kind, title, subtitle, image_url, url, meta, source, sort_order, is_visible)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $favoriteLimit = profile_favorites_limit((int)($profile['is_premium'] ?? 0) === 1);
                $favoriteCounts = array_fill_keys(array_values(PROFILE_FAVORITE_KINDS), 0);
                foreach ($favoriteRows as $row) {
                    $kind = profile_allowed_value((string)($row['kind'] ?? ''), array_values(PROFILE_FAVORITE_KINDS), '');
                    if ($kind === '' || $favoriteCounts[$kind] >= $favoriteLimit) continue;
                    $title = profile_clean_text($row['title'] ?? '', 120);
                    if ($title === '') continue;

                    $subtitle = profile_clean_text($row['subtitle'] ?? '', 120);
                    $meta = profile_clean_text($row['meta'] ?? '', 80);
                    $source = profile_clean_text($row['source'] ?? '', 60);
                    $image = $presetSafeUrl($row['image_url'] ?? '', true);
                    $url = $presetSafeUrl($row['url'] ?? '', true);

                    $subtitleDb = $subtitle !== '' ? $subtitle : null;
                    $imageDb = $image !== '' ? $image : null;
                    $urlDb = $url !== '' ? $url : null;
                    $metaDb = $meta !== '' ? $meta : null;
                    $sourceDb = $source !== '' ? $source : null;
                    $visible = !empty($row['is_visible']) ? 1 : 0;
                    $sort = $favoriteCounts[$kind];

                    $insertFavorite->bind_param('isssssssii', $targetUserId, $kind, $title, $subtitleDb, $imageDb, $urlDb, $metaDb, $sourceDb, $sort, $visible);
                    $insertFavorite->execute();
                    $favoriteCounts[$kind]++;
                }
                $insertFavorite->close();
            }

            // 7. Badges list restoration
            $mysqli->query("DELETE FROM utenti_profile_badges WHERE utente_id = " . $targetUserId);
            $mysqli->query("UPDATE user_custom_badges SET is_visible = 0, sort_order = 999 WHERE utente_id = " . $targetUserId);
            $badgeRows = json_decode($presetData['badges_json'] ?? '[]', true) ?: [];
            
            $insertAchievement = $mysqli->prepare("
                INSERT INTO utenti_profile_badges (utente_id, achievement_id, sort_order, is_visible)
                SELECT ?, ua.achievement_id, ?, 1
                FROM utenti_achievement ua
                WHERE ua.utente_id = ? AND ua.achievement_id = ?
                LIMIT 1
            ");
            
            $updateCustom = $mysqli->prepare("
                UPDATE user_custom_badges
                SET is_visible = 1, sort_order = ?
                WHERE utente_id = ? AND badge_id = ?
            ");
            
            foreach ($badgeRows as $i => $badgeCompoundId) {
                $badgeCompoundId = trim((string)$badgeCompoundId);
                if ($badgeCompoundId === '') continue;
                
                if (strpos($badgeCompoundId, 'custom_') === 0) {
                    $badgeId = (int)substr($badgeCompoundId, 7);
                    if ($badgeId > 0 && $updateCustom) {
                        $updateCustom->bind_param('iii', $i, $targetUserId, $badgeId);
                        $updateCustom->execute();
                    }
                } else {
                    $badgeId = $badgeCompoundId;
                    if (strpos($badgeCompoundId, 'achievement_') === 0) {
                        $badgeId = substr($badgeCompoundId, 12);
                    }
                    $badgeId = (int)$badgeId;
                    if ($badgeId > 0 && $insertAchievement) {
                        $insertAchievement->bind_param('iiii', $targetUserId, $i, $targetUserId, $badgeId);
                        $insertAchievement->execute();
                    }
                }
            }
            if ($insertAchievement) $insertAchievement->close();
            if ($updateCustom) $updateCustom->close();

            // 8. Characters list restoration
            $mysqli->query("DELETE FROM utenti_profile_characters WHERE utente_id = " . $targetUserId);
            $charRows = json_decode($presetData['characters_json'] ?? '[]', true) ?: [];
            $insertCharacter = $mysqli->prepare("
                INSERT INTO utenti_profile_characters (utente_id, personaggio_id, sort_order, is_visible)
                SELECT ?, up.personaggio_id, ?, 1
                FROM utenti_personaggi up
                WHERE up.utente_id = ? AND up.personaggio_id = ?
                LIMIT 1
            ");
            foreach ($charRows as $i => $charId) {
                $charId = (int)$charId;
                if ($charId <= 0) continue;
                $insertCharacter->bind_param('iiii', $targetUserId, $i, $targetUserId, $charId);
                $insertCharacter->execute();
            }
            if ($insertCharacter) $insertCharacter->close();

            $mysqli->commit();
            profile_cleanup_unused_media($mysqli, $targetUserId);

            // The editor draft still holds the settings from before the preset
            // was applied; keeping it would make the live preview show the old
            // profile until the next manual save.
            unset($_SESSION['profile_draft'][$targetUserId]);

            // I cosmetici, solo se il preset li ha (quelli di prima non li toccano).
            // Il profilo e' gia' a posto: se qui va male arriva un avviso.
            $cosmSkipped = [];
            $cosmFailed = false;
            if (is_array($presetData['cosmetics'] ?? null) && cosm_ready($mysqli)) {
                try {
                    $cosmSkipped = cosm_profile_preset_apply($mysqli, $targetUserId, $presetData['cosmetics']);
                } catch (Throwable $cosmErr) {
                    error_log('[cosm] preset del profilo: ' . $cosmErr->getMessage());
                    $cosmFailed = true;
                }
            }

            echo json_encode(['ok' => true, 'message' => 'Preset caricato con successo!', 'cosm_skipped' => $cosmSkipped, 'cosm_failed' => $cosmFailed], JSON_UNESCAPED_UNICODE);
        } catch (Exception $e) {
            $mysqli->rollback();
            echo json_encode(['ok' => false, 'message' => 'Errore nel caricamento delle relazioni: ' . $e->getMessage()]);
        }
        break;

    case 'duplicate':
        $presetId = (int)($_POST['preset_id'] ?? 0);
        if ($presetId <= 0) {
            echo json_encode(['ok' => false, 'message' => 'Preset ID non valido.']);
            exit;
        }

        // Count limit check (5 presets max)
        $stmt = $mysqli->prepare("SELECT COUNT(*) as count FROM utenti_presets WHERE utente_id = ?");
        $stmt->bind_param('i', $targetUserId);
        $stmt->execute();
        $cntRow = $stmt->get_result()->fetch_assoc();
        $count = (int)($cntRow['count'] ?? 0);
        $stmt->close();

        $profile = profile_get_edit_profile($mysqli, $targetUserId);
        $isPremium = $profile && (int)($profile['is_premium'] ?? 0) === 1;

        if (!$isPremium) {
            echo json_encode(['ok' => false, 'message' => 'La duplicazione dei preset personalizzati richiede un account Premium.']);
            exit;
        }

        if ($count >= 5) {
            echo json_encode(['ok' => false, 'message' => 'Hai raggiunto il limite massimo di 5 preset.']);
            exit;
        }
        $stmt = $mysqli->prepare("SELECT nome, preset_data FROM utenti_presets WHERE id = ? AND (utente_id = ? OR utente_id = ?) LIMIT 1");
        $stmt->bind_param('iii', $presetId, $targetUserId, $currentUserId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            echo json_encode(['ok' => false, 'message' => 'Preset non trovato.']);
            exit;
        }

        $newName = $row['nome'] . ' (Copia)';
        $stmt = $mysqli->prepare("INSERT INTO utenti_presets (utente_id, nome, preset_data) VALUES (?, ?, ?)");
        $stmt->bind_param('iss', $targetUserId, $newName, $row['preset_data']);
        if ($stmt->execute()) {
            echo json_encode(['ok' => true, 'message' => 'Preset duplicato con successo!']);
        } else {
            echo json_encode(['ok' => false, 'message' => profile_preset_db_error($stmt, 'Errore nella duplicazione del preset.')]);
        }
        $stmt->close();
        break;

    case 'rename':
        $profile = profile_get_edit_profile($mysqli, $targetUserId);
        $isPremium = $profile && (int)($profile['is_premium'] ?? 0) === 1;
        if (!$isPremium) {
            echo json_encode(['ok' => false, 'message' => 'La rinomina dei preset personalizzati richiede un account Premium.']);
            exit;
        }

        $presetId = (int)($_POST['preset_id'] ?? 0);
        $newName = trim($_POST['preset_name'] ?? '');
        if ($presetId <= 0 || $newName === '') {
            echo json_encode(['ok' => false, 'message' => 'Parametri non validi.']);
            exit;
        }

        $stmt = $mysqli->prepare("UPDATE utenti_presets SET nome = ? WHERE id = ? AND (utente_id = ? OR utente_id = ?)");
        $stmt->bind_param('siii', $newName, $presetId, $targetUserId, $currentUserId);
        if ($stmt->execute()) {
            echo json_encode(['ok' => true, 'message' => 'Preset rinominato!']);
        } else {
            echo json_encode(['ok' => false, 'message' => 'Errore nella rinomina del preset.']);
        }
        $stmt->close();
        break;

    case 'delete':
        $profile = profile_get_edit_profile($mysqli, $targetUserId);
        $isPremium = $profile && (int)($profile['is_premium'] ?? 0) === 1;
        if (!$isPremium) {
            echo json_encode(['ok' => false, 'message' => 'L\'eliminazione dei preset personalizzati richiede un account Premium.']);
            exit;
        }

        $presetId = (int)($_POST['preset_id'] ?? 0);
        if ($presetId <= 0) {
            echo json_encode(['ok' => false, 'message' => 'Preset ID non valido.']);
            exit;
        }

        $stmt = $mysqli->prepare("DELETE FROM utenti_presets WHERE id = ? AND (utente_id = ? OR utente_id = ?)");
        $stmt->bind_param('iii', $presetId, $targetUserId, $currentUserId);
        if ($stmt->execute()) {
            profile_cleanup_unused_media($mysqli, $targetUserId);
            echo json_encode(['ok' => true, 'message' => 'Preset eliminato.']);
        } else {
            echo json_encode(['ok' => false, 'message' => 'Errore nell\'eliminazione del preset.']);
        }
        $stmt->close();
        break;

    default:
        echo json_encode(['ok' => false, 'message' => 'Azione non supportata.']);
        break;
}
