<?php
/**
 * Editor del profilo: una sola pagina per italiano e inglese.
 *
 * it/edit-profile.php ed en/edit-profile.php impostano $editorLang e includono
 * questo file. Prima erano due copie quasi identiche (piu' due copie del JS)
 * e ogni correzione andava fatta due volte.
 *
 * Organizzazione: una barra in alto (stato, annulla, anteprima, salva), una
 * barra laterale con sei aree e il pannello dell'area scelta. Le aree stanno in
 * views/, i controlli in fields.php, le scelte possibili in catalog.php.
 */

require_once __DIR__ . '/../../config/session_init.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/../profile_helpers.php';
require_once __DIR__ . '/../profile_sections/sections.php';
require_once __DIR__ . '/fields.php';
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/back.php';

$editorLang = ($editorLang ?? 'it') === 'en' ? 'en' : 'it';
$lang = $editorLang;
$tt = static fn(string $it, string $en): string => $editorLang === 'it' ? $it : $en;

// Quando i profili vivono su bio (CRIPSUM_BIO_PROFILES, includes/bio.php)
// l'editor e' bio.cripsum.com/editor: da cripsum.com si va li', con la lingua.
// L'area aperta (#aspetto...) il browser la tiene da solo.
$onBio = cripsum_site() === 'bio';
if (!$onBio && CRIPSUM_BIO_PROFILES) {
    $bioQuery = ['lang' => $editorLang] + (isset($_GET['user_id']) ? ['user_id' => (int)$_GET['user_id']] : []);
    // Su bio il browser dira' solo «da cripsum.com»: la pagina esatta va detta qui.
    $from = pe_back_referer();
    if ($from !== null && $from[0] === 'main') {
        $bioQuery['from'] = $from[1];
    }
    header('Location: ' . cripsum_bio_url('editor?' . http_build_query($bioQuery)), true, 302);
    exit;
}

checkBan($mysqli);

if (!isLoggedIn()) {
    $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
    $_SESSION['login_message'] = $tt('Per modificare il profilo devi essere loggato', 'You need to log in to edit your profile');
    header('Location: accedi');
    exit;
}

$currentUserId = (int)$_SESSION['user_id'];
$targetUserId = isset($_GET['user_id']) && profile_is_staff() ? (int)$_GET['user_id'] : $currentUserId;

if (!profile_can_edit($targetUserId)) {
    http_response_code(403);
    exit($tt('Accesso negato.', 'Access denied.'));
}

$profile = profile_get_edit_profile($mysqli, $targetUserId);
if (!$profile) {
    http_response_code(404);
    exit($tt('Profilo non trovato.', 'Profile not found.'));
}

$isPremium = (int)($profile['is_premium'] ?? 0) === 1;

// L'editor parte sempre dal profilo pubblicato: una bozza lasciata da una
// visita precedente farebbe vedere nell'anteprima cose che il form non ha.
unset($_SESSION['profile_draft'][$targetUserId]);
$GLOBALS['pe'] = ['lang' => $editorLang, 'premium' => $isPremium];

$catalog = profile_editor_catalog($tt);
// Senza la migration v7 la tabella dei preferiti non c'e': le quattro sezioni
// spariscono dall'editor invece di offrire un salvataggio che fallirebbe.
if (!profile_favorites_available($mysqli)) {
    foreach (array_keys(PROFILE_FAVORITE_KINDS) as $favSection) {
        unset($catalog['sections'][$favSection]);
    }
}
$style = profile_style_resolve($profile);
// L'editor prende il colore del profilo; il grigio di partenza sul pannello
// scuro non si vedrebbe (interruttori, barre), quindi li' usa il bianco del sito.
const PROFILE_EDITOR_NEUTRAL = '#f5f5f7';
$editorAccent = $style['accent'] === PROFILE_SITE_LOOK['dark']['accent_color'] ? PROFILE_EDITOR_NEUTRAL : $style['accent'];
// Senza la migration dei colori restano le opzioni di prima.
$colorsReady = profile_colors_available($mysqli);
// Migration della card (2026_12_28): senza, le sue opzioni non si offrono.
$cardReady = profile_card_available($mysqli);
$card = profile_card_clean($profile['profile_card_json'] ?? null, (int)($profile['is_premium'] ?? 0) === 1);
$nameStyle = profile_name_style_normalize($profile['profile_name_style'] ?? null, $style['text_color'], $style['theme']);
[$layoutChoice] = profile_layout_choice_for($profile);

$socials = profile_list_socials($mysqli, $targetUserId, false);
$links = profile_list_links($mysqli, $targetUserId, false);
$projects = profile_list_projects($mysqli, $targetUserId, false);
$contents = profile_list_contents($mysqli, $targetUserId, false);
$blocks = profile_list_blocks($mysqli, $targetUserId, false);
$embeds = profile_list_embeds($mysqli, $targetUserId, false);
// I preferiti stanno in una tabella sola, ma l'editor li mostra come quattro
// liste: qui si dividono per sezione, come le vede chi modifica.
$favoritesByKind = profile_list_favorites($mysqli, $targetUserId, false);
$favoriteItems = [];
foreach (PROFILE_FAVORITE_KINDS as $favSection => $favKind) {
    $favoriteItems[$favSection] = array_map(static fn(array $row): array => [
        'title' => (string)($row['title'] ?? ''),
        'subtitle' => (string)($row['subtitle'] ?? ''),
        'meta' => (string)($row['meta'] ?? ''),
        'image_url' => (string)($row['image_url'] ?? ''),
        'url' => (string)($row['url'] ?? ''),
        'source' => (string)($row['source'] ?? ''),
        'rating' => (string)($row['rating'] ?? ''),
        'state' => (string)($row['state'] ?? ''),
        'review' => (string)($row['review'] ?? ''),
        'info' => (string)($row['info'] ?? ''),
        'image_wide' => (string)($row['image_wide'] ?? ''),
        'is_visible' => (int)($row['is_visible'] ?? 1),
    ], $favoritesByKind[$favKind] ?? []);
}
// Voti, recensioni, blocchi composti: dopo migrations/2026_12_27_profilo_sezioni.sql.
$sectionsReady = profile_sections_ready($mysqli);
$tags = json_decode($profile['profile_tags_json'] ?? '[]', true);
$tags = is_array($tags) ? $tags : [];
$availableBadges = profile_list_all_user_badges($mysqli, $targetUserId);
$inventoryCharacters = profile_list_inventory_characters($mysqli, $targetUserId);
$displayedCharacterIds = array_map(static fn($c) => (int)$c['id'], profile_list_displayed_characters($mysqli, $targetUserId));

$sectionsConfig = json_decode($profile['profile_sections_config'] ?? '', true);
$sectionsConfig = is_array($sectionsConfig) ? $sectionsConfig : [];
$sectionsOrder = array_values(array_intersect(
    array_map('trim', explode(',', (string)($profile['profile_sections_order'] ?: 'links,embeds,stats,projects,blocks,contents,fav_games,fav_watch,fav_music,fav_read,characters,badges,activity'))),
    array_keys($catalog['sections'])
));
foreach (array_keys($catalog['sections']) as $sectionKey) {
    if (!in_array($sectionKey, $sectionsOrder, true)) {
        $sectionsOrder[] = $sectionKey;
    }
}

// L'aspetto di ogni sezione, come si vede adesso sul profilo.
$sectionLooks = [];
foreach (array_keys($catalog['section_looks']) as $sectionKey) {
    $sectionLooks[$sectionKey] = profile_section_look($sectionKey, $sectionsConfig, (string)($profile['profile_link_style'] ?? ''));
}

// Statistiche del profilo: catalogo con i valori di adesso e scelta attuale.
$statsSelection = profile_stats_selection($profile);
$statsCatalog = profile_stats_editor_catalog($mysqli, $profile, $editorLang);

$csrf = profile_csrf_token();
$flashSuccess = $_SESSION['profile_flash_success'] ?? '';
$flashError = $_SESSION['profile_flash_error'] ?? '';
unset($_SESSION['profile_flash_success'], $_SESSION['profile_flash_error']);

$discordConnected = !empty($profile['discord_id']) && !empty($profile['discord_username']);
$discordAvatarUrl = $discordConnected ? profile_discord_avatar_url((string)$profile['discord_id'], $profile['discord_avatar'] ?? null, 128) : null;
$discordDisplayName = trim((string)($profile['discord_global_name'] ?? '')) ?: trim((string)($profile['discord_username'] ?? ''));
$connectDiscordParams = ['return_url' => $_SERVER['REQUEST_URI'] ?? '/' . $editorLang . '/edit-profile'];
if (profile_is_staff() && $targetUserId !== $currentUserId) {
    $connectDiscordParams['target_user_id'] = $targetUserId;
}
$connectDiscordUrl = '/auth/discord_connect.php?' . http_build_query($connectDiscordParams);

$stamp = !empty($profile['profile_updated_at']) ? (int)strtotime((string)$profile['profile_updated_at']) : time();
$avatarUrl = profile_avatar_url($profile, 256);
$hasCustomBackground = !empty($profile['profile_banner_type']);
$backgroundUrl = $hasCustomBackground ? '/includes/get_profile_banner.php?id=' . (int)$profile['id'] . '&t=' . $stamp : '';
$backgroundType = $hasCustomBackground ? (string)$profile['profile_banner_type'] : '';
$hasUploadedMusic = !empty($profile['profile_music_mime']);
$hasCustomAvatar = (int)($profile['discord_use_avatar'] ?? 0) === 1;
if (!$hasCustomAvatar && ($picStmt = $mysqli->prepare("SELECT profile_pic FROM utenti WHERE id = ? LIMIT 1"))) {
    $picStmt->bind_param('i', $targetUserId);
    $picStmt->execute();
    $hasCustomAvatar = trim((string)($picStmt->get_result()->fetch_assoc()['profile_pic'] ?? '')) !== '';
    $picStmt->close();
}
$profileUrl = cripsum_profile_url($profile);
$backUrl = pe_back_url($profileUrl);
$homeUrl = cripsum_main_url($editorLang . '/home');
$staffUserQuery = !empty($_GET['user_id']) && profile_is_staff() ? ['user_id' => (int)$_GET['user_id']] : [];
$switchLangUrl = $onBio
    ? '/editor?' . http_build_query(['lang' => $editorLang === 'it' ? 'en' : 'it'] + $staffUserQuery)
    : '/' . ($editorLang === 'it' ? 'en' : 'it') . '/edit-profile' . ($staffUserQuery ? '?' . http_build_query($staffUserQuery) : '');
$serverUploadLimit = profile_server_upload_limit();
$uploadLimits = [
    'avatar' => profile_effective_upload_limit(($isPremium ? 10 : 2) * 1024 * 1024),
    'background' => profile_effective_upload_limit(($isPremium ? 50 : 12) * 1024 * 1024),
    'music' => profile_effective_upload_limit(12 * 1024 * 1024),
];

$views = [
    'profile' => ['icon' => 'fa-solid fa-user', 'label' => $tt('Profilo', 'Profile'), 'title' => $tt('Il tuo profilo', 'Your profile'), 'desc' => $tt('Foto, nome, bio, tag e social: la parte che si vede per prima.', 'Photo, name, bio, tags and socials: what people see first.')],
    'sections' => ['icon' => 'fa-solid fa-layer-group', 'label' => $tt('Sezioni', 'Sections'), 'title' => $tt('Sezioni', 'Sections'), 'desc' => $tt('I blocchi sotto il profilo, nello stesso ordine in cui appaiono. Trascinali per riordinarli.', 'The blocks below your profile, in the order they appear. Drag to reorder.')],
    'appearance' => ['icon' => 'fa-solid fa-palette', 'label' => $tt('Aspetto', 'Style'), 'title' => $tt('Aspetto', 'Style'), 'desc' => $tt('Tema, colori, layout, forme e sfondo.', 'Theme, colors, layout, shapes and background.')],
    'cosmetics' => ['icon' => 'fa-solid fa-wand-magic-sparkles', 'label' => $tt('Cosmetici', 'Cosmetics'), 'title' => $tt('Cosmetici', 'Cosmetics'), 'desc' => $tt('Gli effetti del profilo e quello che hai preso nello Shop Godos, in un posto solo. Si vede subito nell\'anteprima e si salva con «Salva».', 'Profile effects and what you got in the Godos Shop, in one place. It shows right away in the preview and is saved with «Save».')],
    'music' => ['icon' => 'fa-solid fa-music', 'label' => $tt('Musica', 'Music'), 'title' => $tt('Musica', 'Music'), 'desc' => $tt('Una canzone che parte quando qualcuno apre il tuo profilo.', 'A song that plays when someone opens your profile.')],
    'settings' => ['icon' => 'fa-solid fa-gear', 'label' => $tt('Impostazioni', 'Settings'), 'short' => $tt('Opzioni', 'Settings'), 'title' => $tt('Impostazioni', 'Settings'), 'desc' => $tt('Privacy, indirizzo, Discord e scheda del browser.', 'Privacy, address, Discord and browser tab.')],
];

// R9: l'area «Cosmetici» unisce gli effetti gratuiti e lo Shop Godos.
// $cosmEditor: lo stato dello shop (chi puo' usarlo, sul proprio profilo); a
// shop chiuso, se le tabelle ci sono, uno stato leggero con i soli badge
// accanto al nome ('light' => true). Null (staff sul profilo di un altro,
// tabelle assenti) = solo gli effetti gratuiti e i badge come prima di R9.
// $cosmInitial: i tre campi nascosti (cosm_slots, cosm_name_badges, cosm_site_badges).
$cosmEditor = null;
$cosmInitial = null;
if ($targetUserId === $currentUserId) {
    require_once __DIR__ . '/../cosmetics/editor.php';
    $cosmEditor = cosm_editor_state($mysqli, $currentUserId, $editorLang);
    if ($cosmEditor === null && auth_table_exists($mysqli, 'user_cosmetic_loadout') && auth_table_exists($mysqli, 'cosmetic_items')) {
        try {
            $cosmEditor = [
                'light' => true,
                'items' => [], 'sets' => [], 'presets' => [],
                'loadout' => cosm_api_loadout_view(cosm_loadout($mysqli, $currentUserId)),
                'badges' => array_values(array_map(static fn(array $b): array => [
                    'ref' => $b['ref'], 'kind' => $b['kind'], 'name' => $editorLang === 'en' ? $b['name_en'] : $b['name_it'],
                    'it' => $b['name_it'], 'en' => $b['name_en'], 'img' => $b['img'], 'icon' => $b['icon'], 'color' => $b['color'],
                ], cosm_badges_owned($mysqli, $currentUserId))),
                'badges_max' => COSM_NAME_BADGES_MAX, 'site_badges_max' => COSM_SITE_BADGES_MAX,
            ];
        } catch (Throwable $e) {
            error_log('[cosm] editor leggero: ' . $e->getMessage());
            $cosmEditor = null;
        }
    }
    if ($cosmEditor) {
        $cosmInitial = cosm_editor_initial(
            $cosmEditor['loadout'] + ['badges_set' => false, 'site_badges' => null],
            cosm_legacy_name_badges($profile, $availableBadges, $isPremium)
        );
    }
}
$cosmShop = $cosmEditor && empty($cosmEditor['light']);

/** Dati iniziali per il JS, stampati in un blocco JSON. */
$editorData = [
    'lang' => $editorLang,
    'premium' => $isPremium,
    'targetUserId' => $targetUserId,
    'profileId' => (int)$profile['id'],
    'profileUrl' => $profileUrl,
    'serverUploadLimit' => $serverUploadLimit,
    'uploadLimits' => $uploadLimits,
    'catalog' => $catalog,
    'siteLook' => PROFILE_SITE_LOOK,
    'neutralAccent' => PROFILE_EDITOR_NEUTRAL,
    'nameEffectsOwnColors' => PROFILE_NAME_EFFECTS_OWN_COLORS,
    'items' => [
        'socials' => $socials,
        'links' => $links,
        'projects' => $projects,
        'contents' => $contents,
        'blocks' => $blocks,
        'embeds' => $embeds,
        'tags' => $tags,
    ] + $favoriteItems,
    'favoritesAvailable' => profile_favorites_available($mysqli),
    'badges' => $availableBadges,
    'characters' => array_map(static fn($c) => [
        'id' => (int)$c['id'],
        'name' => (string)$c['nome'],
        'img' => profile_character_img_url($c),
        'color' => gacha_rarity_defs()[gacha_rarity_key((string)($c['rarità'] ?? '')) ?: 'comune']['color'],
        'qty' => (int)($c['quantità'] ?? 0),
    ], $inventoryCharacters),
    'displayedCharacters' => $displayedCharacterIds,
    'sectionsOrder' => $sectionsOrder,
    'sectionsConfig' => (object)$sectionsConfig,
    'sectionsReady' => $sectionsReady,
    // Preferiti: i nomi degli stati e delle info; blocchi: cosa vuole il Premium.
    'favoriteStates' => array_combine(['game', 'watch', 'read'], array_map(static fn(string $kind): array => profile_favorite_states($kind, $editorLang), ['game', 'watch', 'read'])),
    'favoriteInfo' => profile_favorite_info_labels($editorLang),
    'blocks' => [
        'pieces' => PROFILE_BLOCK_PIECES,
        'premiumImage' => PROFILE_BLOCK_PREMIUM_IMAGE,
        'premiumStyle' => PROFILE_BLOCK_PREMIUM_STYLE,
        'maxPieces' => PROFILE_BLOCK_MAX_PIECES,
        'textMax' => PROFILE_BLOCK_TEXT_MAX,
        'htmlMax' => PROFILE_BLOCK_HTML_MAX,
        // La foto profilo, che resta aggiornata: serve ai modelli pronti.
        'avatar' => cripsum_main_url('includes/get_pfp.php?id=' . $targetUserId),
    ],
    'stats' => [
        'catalog' => $statsCatalog,
        'groups' => profile_stats_groups($editorLang),
        'selected' => profile_stats_clean_keys($statsSelection['keys'], $isPremium),
        // Senza una scelta salvata il profilo usa le quattro di sempre (zeri
        // nascosti): l'editor la salva solo se l'utente la tocca.
        'explicit' => $statsSelection['explicit'],
        'limit' => profile_stats_limit($isPremium),
        'limitPremium' => PROFILE_STATS_LIMIT_PREMIUM,
    ],
    'hasServerMusic' => $hasUploadedMusic || trim((string)($profile['profile_music_url'] ?? '')) !== '',
    'flash' => ['success' => $flashSuccess, 'error' => $flashError],
    'tiltPreset' => profile_tilt_preset_for($profile),
    // Icona delle card di progetti e contenuti: solo dopo la migration.
    'itemIcons' => profile_item_icons_available($mysqli),
    'hasCustomAvatar' => $hasCustomAvatar,
    'hasCustomBackground' => $hasCustomBackground,
    'discordConnected' => $discordConnected,
    'userKey' => (int)$currentUserId . '-' . $targetUserId,
];

$pv = static fn(string $col, $default = '') => $profile[$col] ?? $default;
$pflag = static fn(string $col, int $default = 1): bool => (int)($profile[$col] ?? $default) === 1;
?>
<!DOCTYPE html>
<html lang="<?php echo $editorLang; ?>">

<head>
    <?php include __DIR__ . '/../head-import.php'; ?>
    <title><?php echo pe_h($tt('Modifica profilo', 'Edit profile')); ?> · Cripsum™</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <link rel="stylesheet" href="<?php echo pe_h(cripsum_asset('/assets/css/profile-editor.css')); ?>">
    <link rel="stylesheet" href="<?php echo pe_h(cripsum_asset('/assets/profile-sections/blocks.css')); ?>">
    <link rel="stylesheet" href="<?php echo pe_h(cripsum_asset('/assets/css/profile-blocks-editor.css')); ?>">
    <link rel="stylesheet" href="<?php echo cripsum_asset('/assets/css/profile-rings.css'); ?>">
    <link rel="stylesheet" href="/assets/css/profile-effects.css?v=1.1.0">
    <link rel="stylesheet" href="<?php echo pe_h(cripsum_asset('/assets/css/profile-name-effects.css')); ?>">
    <link rel="stylesheet" href="<?php echo pe_h(cripsum_asset('/assets/css/photo-cropper.css')); ?>">
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js" defer></script>
    <script src="<?php echo pe_h(cripsum_asset('/assets/js/photo-cropper.js')); ?>" defer></script>
    <script src="<?php echo pe_h(cripsum_asset('/assets/js/profile-tab-title.js')); ?>" defer></script>
    <script src="/assets/js/profile-effects.js?v=1.2.0" defer></script>
    <script src="<?php echo pe_h(cripsum_asset('/assets/js/profile-name-effects.js')); ?>" defer></script>
    <script src="/assets/js/profile-cursor.js?v=1.0.0" defer></script>
    <script src="<?php echo pe_h(cripsum_asset('/assets/js/profile-editor/components.js')); ?>" defer></script>
    <script src="<?php echo pe_h(cripsum_asset('/assets/js/profile-editor/markdown-guide.js')); ?>" defer></script>
    <script src="<?php echo pe_h(cripsum_asset('/assets/js/profile-editor/blocks.js')); ?>" defer></script>
    <script src="<?php echo pe_h(cripsum_asset('/assets/js/profile-editor/items.js')); ?>" defer></script>
    <script src="<?php echo pe_h(cripsum_asset('/assets/js/profile-editor/card-layout.js')); ?>" defer></script>
    <script src="<?php echo pe_h(cripsum_asset('/assets/js/profile-editor/card-parts.js')); ?>" defer></script>
    <script src="<?php echo pe_h(cripsum_asset('/assets/js/profile-editor/workspace.js')); ?>" defer></script>
    <script src="<?php echo pe_h(cripsum_asset('/assets/js/profile-editor/editor.js')); ?>" defer></script>
<?php if ($cosmEditor): /* R9: anche lo stato leggero (badge accanto al nome) usa questi file */ ?>
    <link rel="stylesheet" href="<?php echo pe_h(cripsum_asset('/assets/cosmetics/cosmetics.css')); ?>">
    <link rel="stylesheet" href="<?php echo pe_h(cripsum_asset('/assets/cosmetics/cosmetics-profile.css')); ?>">
    <link rel="stylesheet" href="<?php echo pe_h(cripsum_asset('/assets/cosmetics/wardrobe.css')); ?>">
    <link rel="stylesheet" href="<?php echo pe_h(cripsum_asset('/assets/cosmetics/sleeves.css')); ?>">
    <link rel="stylesheet" href="<?php echo pe_h(cripsum_asset('/assets/cosmetics/editor-cosm.css')); ?>">
    <script src="<?php echo pe_h(cripsum_asset('/assets/cosmetics/cosmetics.js')); ?>" defer></script>
    <script src="<?php echo pe_h(cripsum_asset('/assets/cosmetics/tryon.js')); ?>" defer></script>
    <script src="<?php echo pe_h(cripsum_asset('/assets/cosmetics/wardrobe.js')); ?>" defer></script>
    <script src="<?php echo pe_h(cripsum_asset('/assets/cosmetics/editor-cosm.js')); ?>" defer></script>
<?php endif; ?>
</head>

<body class="pe-body<?php echo $isPremium ? ' is-premium' : ''; ?>" style="--pe-accent: <?php echo pe_h($editorAccent); ?>; --pe-on-accent: <?php echo profile_style_contrast_text($editorAccent); ?>; --editor-accent: <?php echo pe_h($editorAccent); ?>;">
    <script type="application/json" id="peData"><?php echo json_encode($editorData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?></script>
<?php if ($cosmEditor): ?>
    <script type="application/json" id="peCosmState"><?php echo json_encode(['state' => $cosmEditor, 'lang' => $editorLang, 'shop' => cripsum_main_url($editorLang . '/shop'), 'display' => profile_display_name($profile), 'engines' => [cripsum_asset('/assets/cosmetics/fx.js'), cripsum_asset('/assets/cosmetics/entrance.js')]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?></script>
<?php endif; ?>

    <?php if ($discordConnected): ?>
        <form id="disconnectDiscordForm" method="post" action="/auth/discord_disconnect.php" hidden>
            <input type="hidden" name="csrf_token" value="<?php echo pe_h($csrf); ?>">
            <input type="hidden" name="target_user_id" value="<?php echo $targetUserId; ?>">
            <input type="hidden" name="return_url" value="<?php echo pe_h($_SERVER['REQUEST_URI'] ?? ''); ?>">
        </form>
    <?php endif; ?>

    <form id="profileEditForm" class="pe-app" method="post" enctype="multipart/form-data" action="/api/update_profile.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?php echo pe_h($csrf); ?>">
        <input type="hidden" name="target_user_id" value="<?php echo $targetUserId; ?>">
        <?php foreach (['socials_json', 'links_json', 'projects_json', 'contents_json', 'blocks_json', 'badges_json', 'characters_json', 'embeds_json', 'favorites_json', 'profile_tags_json', 'profile_sections_order', 'profile_sections_config', 'profile_stats_json'] as $hiddenJson): ?>
            <input type="hidden" name="<?php echo $hiddenJson; ?>" data-json-field="<?php echo $hiddenJson; ?>">
        <?php endforeach; ?>

        <!-- Barra in alto -->
        <header class="pe-topbar">
            <div class="pe-topbar-start">
                <a class="pe-icon-btn" href="<?php echo pe_h($backUrl); ?>" title="<?php echo pe_h($tt('Indietro', 'Back')); ?>" data-leave-editor>
                    <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                    <span class="visually-hidden"><?php echo pe_h($tt('Indietro', 'Back')); ?></span>
                </a>
                <div class="pe-brand">
                    <strong><?php echo pe_h($tt('Editor profilo', 'Profile editor')); ?></strong>
                    <span class="pe-status" id="peStatus" data-state="saved" role="status" aria-live="polite">
                        <span class="pe-status-dot" aria-hidden="true"></span>
                        <span class="pe-status-text"><?php echo pe_h($tt('Tutto salvato', 'Everything saved')); ?></span>
                    </span>
                </div>
            </div>

            <div class="pe-topbar-center">
                <button type="button" class="pe-icon-btn" id="peUndo" disabled title="<?php echo pe_h($tt('Annulla', 'Undo')); ?> (Ctrl+Z)"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i></button>
                <button type="button" class="pe-icon-btn" id="peRedo" disabled title="<?php echo pe_h($tt('Ripeti', 'Redo')); ?> (Ctrl+Y)"><i class="fa-solid fa-rotate-right" aria-hidden="true"></i></button>
                <button type="button" class="pe-search-btn" id="peSearchOpen">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <span><?php echo pe_h($tt('Cerca un\'impostazione', 'Find a setting')); ?></span>
                    <kbd>Ctrl K</kbd>
                </button>
            </div>

            <div class="pe-topbar-end">
                <div class="pe-device" role="group" aria-label="<?php echo pe_h($tt('Dispositivo anteprima', 'Preview device')); ?>">
                    <button type="button" class="is-active" data-device="desktop" title="<?php echo pe_h($tt('Computer', 'Desktop')); ?>"><i class="fa-solid fa-desktop" aria-hidden="true"></i></button>
                    <button type="button" data-device="tablet" title="Tablet"><i class="fa-solid fa-tablet-screen-button" aria-hidden="true"></i></button>
                    <button type="button" data-device="mobile" title="<?php echo pe_h($tt('Telefono', 'Phone')); ?>"><i class="fa-solid fa-mobile-screen" aria-hidden="true"></i></button>
                </div>
                <button type="button" class="pe-icon-btn pe-full-btn" id="pePreviewFull" aria-pressed="false" title="<?php echo pe_h($tt('Anteprima grande', 'Full preview')); ?>"><i class="fa-solid fa-expand" aria-hidden="true"></i></button>
                <a class="pe-lang" href="<?php echo pe_h($switchLangUrl); ?>" data-leave-editor title="<?php echo pe_h($tt('Switch to English', 'Passa all\'italiano')); ?>"><?php echo $editorLang === 'it' ? 'EN' : 'IT'; ?></a>
                <?php if (!$isPremium): ?>
                    <button type="button" class="pe-btn pe-btn-ghost pe-premium-btn" data-open-upsell><i class="fa-solid fa-crown" aria-hidden="true"></i><span>Premium</span></button>
                <?php endif; ?>
                <a class="pe-btn pe-btn-ghost pe-home-btn" href="<?php echo pe_h($homeUrl); ?>" title="<?php echo pe_h($tt('Torna alla home', 'Back to home')); ?>" data-leave-editor><i class="fa-solid fa-house" aria-hidden="true"></i><span>Home</span></a>
                <a class="pe-btn pe-btn-ghost pe-hide-sm" href="<?php echo pe_h($profileUrl); ?>" target="_blank" rel="noopener"><i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i><span><?php echo pe_h($tt('Vedi profilo', 'View profile')); ?></span></a>
                <button type="submit" class="pe-btn pe-btn-primary" id="pePublish">
                    <i class="fa-solid fa-floppy-disk pe-publish-icon" aria-hidden="true"></i>
                    <i class="fa-solid fa-circle-notch pe-publish-spin" aria-hidden="true"></i>
                    <span class="pe-publish-label"><?php echo pe_h($tt('Salva', 'Save')); ?></span>
                    <span class="pe-publish-progress" aria-hidden="true"></span>
                </button>
            </div>
        </header>

        <!-- Navigazione fra le aree -->
        <nav class="pe-rail" aria-label="<?php echo pe_h($tt('Aree dell\'editor', 'Editor areas')); ?>">
            <?php foreach ($views as $viewKey => $view): ?>
                <button type="button" class="pe-rail-btn<?php echo $viewKey === 'profile' ? ' is-active' : ''; ?>" data-view="<?php echo $viewKey; ?>" aria-controls="view-<?php echo $viewKey; ?>">
                    <i class="<?php echo pe_h($view['icon']); ?>" aria-hidden="true"></i>
                    <span class="pe-rail-label"><?php echo pe_h($view['label']); ?></span>
                    <span class="pe-rail-short" aria-hidden="true"><?php echo pe_h($view['short'] ?? $view['label']); ?></span>
                </button>
            <?php endforeach; ?>
            <button type="button" class="pe-rail-btn pe-rail-preview" data-toggle-preview>
                <i class="fa-solid fa-eye" aria-hidden="true"></i>
                <span class="pe-rail-label"><?php echo pe_h($tt('Anteprima', 'Preview')); ?></span>
                <span class="pe-rail-short" aria-hidden="true"><?php echo pe_h($tt('Vedi', 'View')); ?></span>
            </button>
        </nav>

        <!-- Pannello dell'area -->
        <aside class="pe-panel" id="pePanel">
            <?php if (!$isPremium): ?>
                <div class="pe-plan-banner" id="pePlanBanner" hidden>
                    <i class="fa-solid fa-crown" aria-hidden="true"></i>
                    <p><?php echo pe_h($tt('Stai usando il piano Base. Le opzioni con la corona sono Premium.', 'You are on the Basic plan. Options with a crown are Premium.')); ?></p>
                    <button type="button" class="pe-link" data-open-upsell><?php echo pe_h($tt('Scopri', 'Learn more')); ?></button>
                    <button type="button" class="pe-icon-btn pe-icon-btn-sm" data-dismiss-banner aria-label="<?php echo pe_h($tt('Chiudi', 'Close')); ?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                </div>
            <?php endif; ?>

            <?php foreach ($views as $viewKey => $view): ?>
                <section class="pe-view<?php echo $viewKey === 'profile' ? ' is-active' : ''; ?>" id="view-<?php echo $viewKey; ?>" data-view-panel="<?php echo $viewKey; ?>" <?php echo $viewKey === 'profile' ? '' : 'hidden'; ?>>
                    <header class="pe-view-head">
                        <h2><?php echo pe_h($view['title']); ?></h2>
                    </header>
                    <div class="pe-view-body">
                        <?php include __DIR__ . '/views/' . $viewKey . '.php'; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </aside>

        <!-- Compositore di un blocco: copre il pannello mentre si lavora (assets/js/profile-editor/blocks.js) -->
        <div class="pe-blockpanel" id="peBlockEditor" hidden></div>

        <!-- Il bordo fra pannello e anteprima si trascina (assets/js/profile-editor/workspace.js) -->
        <div class="pe-grip" id="peGrip" role="separator" aria-orientation="vertical" aria-controls="pePanel" tabindex="0" aria-label="<?php echo pe_h($tt('Larghezza del pannello', 'Panel width')); ?>" title="<?php echo pe_h($tt('Trascina per allargare, doppio clic per la misura di partenza', 'Drag to resize, double-click to reset')); ?>"></div>

        <!-- Anteprima -->
        <main class="pe-preview" id="pePreview" aria-label="<?php echo pe_h($tt('Anteprima del profilo', 'Profile preview')); ?>">
            <div class="pe-preview-stage">
                <div class="pe-frame is-desktop" id="peFrame">
                    <iframe id="profilePreviewIframe" title="<?php echo pe_h($tt('Anteprima del profilo', 'Profile preview')); ?>" src="/profile.php?id=<?php echo (int)$profile['id']; ?>&amp;preview_mode=1"></iframe>
                    <div class="pe-frame-loading" aria-hidden="true"><span></span></div>
                </div>
            </div>
            <button type="button" class="pe-preview-close" data-toggle-preview>
                <i class="fa-solid fa-pen" aria-hidden="true"></i><span><?php echo pe_h($tt('Torna a modificare', 'Back to editing')); ?></span>
            </button>
        </main>
    </form>

    <!-- Ricerca delle impostazioni -->
    <dialog class="pe-dialog pe-palette" id="pePalette" aria-label="<?php echo pe_h($tt('Cerca un\'impostazione', 'Find a setting')); ?>">
        <div class="pe-palette-box">
            <div class="pe-palette-input">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search" id="pePaletteInput" placeholder="<?php echo pe_h($tt('Es. colore nome, bordi, musica…', 'E.g. name color, borders, music…')); ?>" autocomplete="off">
                <kbd>Esc</kbd>
            </div>
            <ul class="pe-palette-results" id="pePaletteResults" role="listbox"></ul>
        </div>
    </dialog>

    <!-- Proposta Premium: si apre solo quando serve -->
    <dialog class="pe-dialog pe-upsell" id="peUpsell" aria-labelledby="peUpsellTitle">
        <div class="pe-upsell-box">
            <button type="button" class="pe-icon-btn pe-dialog-close" data-close-dialog aria-label="<?php echo pe_h($tt('Chiudi', 'Close')); ?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            <span class="pe-upsell-badge"><i class="fa-solid fa-crown" aria-hidden="true"></i> Premium</span>
            <h2 id="peUpsellTitle"><?php echo pe_h($tt('Sblocca tutta la personalizzazione', 'Unlock every customization')); ?></h2>
            <p class="pe-upsell-reason" id="peUpsellReason"></p>
            <ul class="pe-upsell-list">
                <li><i class="fa-solid fa-check" aria-hidden="true"></i><?php echo pe_h($tt('Link, social e blocchi senza limiti', 'Unlimited links, socials and blocks')); ?></li>
                <li><i class="fa-solid fa-check" aria-hidden="true"></i><?php echo pe_h($tt('Temi pronti e preset salvati', 'Ready-made themes and saved presets')); ?></li>
                <li><i class="fa-solid fa-check" aria-hidden="true"></i><?php echo pe_h($tt('Icone e immagini caricate ovunque', 'Upload icons and images everywhere')); ?></li>
                <li><i class="fa-solid fa-check" aria-hidden="true"></i><?php echo pe_h($tt('Font, effetti e cursori esclusivi', 'Exclusive fonts, effects and cursors')); ?></li>
                <li><i class="fa-solid fa-check" aria-hidden="true"></i><?php echo pe_h($tt('Blocchi con gallerie, colonne, video e HTML; layout a schermate', 'Blocks with galleries, columns, video and HTML; full-screen layout')); ?></li>
                <li><i class="fa-solid fa-check" aria-hidden="true"></i><?php echo pe_h($tt('File più grandi: foto 10MB, sfondi 50MB', 'Bigger files: 10MB photos, 50MB backgrounds')); ?></li>
                <li><i class="fa-solid fa-check" aria-hidden="true"></i><?php echo pe_h($tt('25.000 Godos inclusi', '25,000 Godos included')); ?></li>
            </ul>
            <div class="pe-upsell-actions">
                <a class="pe-btn pe-btn-primary" href="/<?php echo $editorLang; ?>/checkout-premium.php" data-leave-editor><?php echo pe_h($tt('Passa a Premium · €2.99 una tantum', 'Go Premium · €2.99 one-time')); ?></a>
                <button type="button" class="pe-btn pe-btn-ghost" data-close-dialog><?php echo pe_h($tt('Non ora', 'Not now')); ?></button>
            </div>
        </div>
    </dialog>

    <!-- Conferme: al posto della finestra grigia del browser, che ignorava
         l'aspetto dell'editor e non si poteva scrivere in due lingue. -->
    <dialog class="pe-dialog pe-confirm" id="peConfirm" aria-labelledby="peConfirmTitle">
        <div class="pe-confirm-box">
            <span class="pe-confirm-icon" id="peConfirmIcon" aria-hidden="true"><i class="fa-solid fa-circle-question"></i></span>
            <h2 id="peConfirmTitle"></h2>
            <p id="peConfirmText"></p>
            <div class="pe-confirm-actions">
                <button type="button" class="pe-btn pe-btn-ghost" id="peConfirmCancel"></button>
                <button type="button" class="pe-btn pe-btn-primary" id="peConfirmOk"></button>
            </div>
        </div>
    </dialog>

    <div class="pe-toasts" id="peToasts" aria-live="polite"></div>
    <div class="pe-uploads" id="peUploads" aria-live="polite"></div>
</body>

</html>
