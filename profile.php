<?php
require_once __DIR__ . '/config/session_init.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/profile_helpers.php';
require_once __DIR__ . '/includes/cripsum_og.php';
require_once __DIR__ . '/includes/profile_sections/sections.php';
require_once __DIR__ . '/includes/mission_tracker.php';
require_once __DIR__ . '/includes/social_functions.php';
require_once __DIR__ . '/includes/bio_sso.php';
require_once __DIR__ . '/includes/consent.php';

if (empty($_SESSION['social_csrf'])) {
    $_SESSION['social_csrf'] = bin2hex(random_bytes(32));
}
$socialCsrfToken = $_SESSION['social_csrf'];

checkBan($mysqli);
// On bio, a guest who is signed in on cripsum.com gets signed in here too.
cripsum_bio_auto_login($mysqli);

$isLoggedIn = isLoggedIn();
$currentUserId = profile_current_user_id();
$customAlias = $_GET['custom_alias'] ?? null;
if ($customAlias !== null) {
    $customAlias = trim((string)$customAlias);
    if (strtolower($customAlias) === 'profile') {
        $customAlias = null; // Treat /profile as direct profile.php visit
    }
}

// bio.cripsum.com/<name> (see includes/bio.php): the alias first, then the
// username, and the page stays there instead of moving to /u/.
$bioName = cripsum_site() === 'bio' ? trim((string)($_GET['bio_name'] ?? '')) : '';

if ($bioName !== '') {
    $profile = profile_get_public_profile_by_alias($mysqli, $bioName)
        ?? profile_get_public_profile($mysqli, $bioName, false);
} elseif ($customAlias !== null && $customAlias !== '') {
    $profile = profile_get_public_profile_by_alias($mysqli, $customAlias);

    // Redirect SEO: alias visits redirect to the canonical URL (/u/username,
    // or the bio address once profiles live there).
    if ($profile && !empty($profile['username']) && !isset($_GET['preview_mode'])) {
        header("HTTP/1.1 301 Moved Permanently");
        header('Location: ' . (CRIPSUM_BIO_PROFILES ? cripsum_profile_redirect_url($profile) : '/u/' . rawurlencode(strtolower($profile['username']))));
        exit;
    }

    // An alias nobody owns is just a wrong address: the site's 404.
    if (!$profile) {
        include __DIR__ . '/404.php';
        exit;
    }
} else {
    $identifier = profile_get_identifier();
    if (!$identifier) {
        if ($isLoggedIn && !empty($_SESSION['username'])) {
            header('Location: /u/' . rawurlencode(strtolower($_SESSION['username'])));
            exit;
        }
        // Redirect logged out users accessing their own profile to login
        $lang = cripsum_preferred_lang();
        header("Location: /{$lang}/accedi");
        exit;
    } else {
        $profile = profile_get_public_profile($mysqli, $identifier);
    }
}

// The profile's real address (includes/bio.php). On bio, /<username> of
// someone with an alias moves to /<alias>; once profiles live on bio
// (CRIPSUM_BIO_PROFILES) the old cripsum.com addresses (/u/, /profile/,
// /user/, ?id=) move there too. Never in the editor's preview, never for
// anything but a plain GET.
if ($profile && !isset($_GET['preview_mode']) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $canonicalTarget = null;
    if (cripsum_site() === 'bio') {
        $canonicalName = cripsum_bio_profile_name($profile);
        if ($bioName !== '' && strcasecmp($bioName, $canonicalName) !== 0) {
            $canonicalTarget = '/' . rawurlencode($canonicalName);
        }
    } elseif (CRIPSUM_BIO_PROFILES) {
        $canonicalTarget = cripsum_profile_redirect_url($profile);
    }
    if ($canonicalTarget !== null) {
        header('Location: ' . $canonicalTarget, true, 301);
        exit;
    }
}

$isNotFound = !$profile;
$isOwnProfile = false;
$canEdit = false;
$isPremium = false;
$isPrivateBlocked = false;
$isLoginBlocked = false;
$isDeactivated = false;
$viewTicket = '';
$socials = $links = $projects = $contents = $blocks = $badges = [];
$isOnline = false;
$lastSeen = null;

if ($profile) {
    $profileId = (int)$profile['id'];
    $isOwnProfile = $currentUserId === $profileId;
    $canEdit = profile_can_edit($profileId);
    $isPremium = (int)($profile['is_premium'] ?? 0) === 1;

    $isFriend = false;
    if ($isLoggedIn && !$canEdit) {
        $userOne = min($currentUserId, $profileId);
        $userTwo = max($currentUserId, $profileId);
        $stmtF = $mysqli->prepare("SELECT 1 FROM friendships WHERE user_one_id = ? AND user_two_id = ? LIMIT 1");
        if ($stmtF) {
            $stmtF->bind_param("ii", $userOne, $userTwo);
            $stmtF->execute();
            $resF = $stmtF->get_result();
            if ($resF->num_rows > 0) {
                $isFriend = true;
            }
            $stmtF->close();
        }
    }

    // An account waiting to be deleted behaves like a deactivated one: it stays
    // reachable for its owner (so they can cancel) and nobody else.
    if (!empty($profile['deletion_requested_at']) && !$isOwnProfile) {
        $isDeactivated = true;
        $isPrivateBlocked = true;
    } elseif (($profile['profile_visibility'] ?? 'public') === 'private' && !$canEdit) {
        $isPrivateBlocked = true;
    } elseif (($profile['profile_visibility'] ?? 'public') === 'friends' && !$canEdit && !$isFriend) {
        $isPrivateBlocked = true;
    } elseif (($profile['profile_visibility'] ?? 'public') === 'logged_in' && !$isLoggedIn) {
        $isLoginBlocked = true;
    } else {
        // La visita la conta il browser quando la pagina e' stata guardata
        // davvero (assets/js/profile-views.js): qui si prepara il biglietto.
        // L'anteprima dell'editor e il proprio profilo non sono visite.
        if (!isset($_GET['preview_mode']) && !$isOwnProfile) {
            require_once __DIR__ . '/includes/profile_views.php';
            if (profile_views_ready($mysqli)) {
                $viewTicket = profile_views_token($mysqli, $profileId);
            } elseif (!profile_views_is_bot((string)($_SERVER['HTTP_USER_AGENT'] ?? ''))) {
                // Prima della migrazione si conta come una volta, una per sessione.
                profile_increment_views($mysqli, $profileId);
            }
        }

        // ── MISSION TRACKING ─────────────────────────────────────────────
        // Traccia solo se: utente loggato + sta vedendo il profilo di un altro.
        // Non tracciare il proprio profilo (evita farming auto-visita).
        if ($isLoggedIn && !$isOwnProfile && $currentUserId > 0) {
            try {
                trackMissionProgress($mysqli, $currentUserId, 'visit_profile');
            } catch (Throwable $trackErr) {
                error_log('[MissionTracking profile.php] ' . $trackErr->getMessage());
            }
        }
        // ── /MISSION TRACKING ────────────────────────────────────────────
        if (isset($_GET['preview_mode']) && isset($_SESSION['profile_draft'][$profileId])) {
            $draft = $_SESSION['profile_draft'][$profileId];
            $cosmDraftInput = $draft; // R9: l'area «Cosmetici» viaggia con la bozza (cosm_draft_render)

            // The editor reloads this page on every change while it is also
            // saving drafts and uploading files. Rendering can take a while
            // (Discord widget lookups included), so hand the session lock back
            // now that the draft has been read; nothing below writes to it.
            cripsum_release_session();

            // Override profile values. Only keys that are real profile columns
            // are copied: the draft is raw POST data, so blindly merging it
            // would let a crafted request fake fields the renderer trusts
            // (`is_premium`, `id`, visibility, ...) inside the preview.
            $draftBlockedKeys = [
                'id', 'is_premium', 'ruolo', 'password', 'email', 'discord_username',
                'discord_global_name', 'discord_connected_at', 'discord_server_cache',
                'discord_server_cache_time', 'profile_updated_at', 'ultimo_accesso',
                'csrf_token', 'target_user_id', 'salva', 'viewport',
                'socials_json', 'links_json', 'projects_json', 'contents_json',
                'blocks_json', 'badges_json', 'characters_json', 'embeds_json',
                'profile_tags_json',
            ];
            // Editor-only flags that are not columns but that the renderer reads.
            $draftExtraKeys = ['remove_profile_music_upload'];
            foreach ($draft as $key => $val) {
                if (!is_string($key) || in_array($key, $draftBlockedKeys, true)) continue;
                // Only columns that already exist on the profile row may change.
                if (!array_key_exists($key, $profile) && !in_array($key, $draftExtraKeys, true)) continue;
                if (!is_scalar($val) && $val !== null) continue;
                $profile[$key] = $val;
            }
            $profile = profile_colors_from_input($draft) + $profile;
            if (!profile_colors_available($mysqli)) {
                $profile = profile_colors_from_legacy($profile) + $profile;
            }

            // `profile_name_style` is stored as one JSON column but edited as a
            // set of separate fields, so it has to be rebuilt for the preview.
            $draftNameStyle = profile_name_style_from_input(
                $draft,
                profile_style_hex($draft['profile_text_color'] ?? null),
                (string)($draft['profile_theme'] ?? 'dark')
            );
            if ($draftNameStyle !== null) {
                $profile['profile_name_style'] = json_encode($draftNameStyle);
            }

            // Come sopra: la card e' una colonna, nel form sono campi separati.
            $draftCard = profile_card_from_input($draft, $isPremium);
            if ($draftCard !== null) {
                $profile['profile_card_json'] = $draftCard;
            }

            // Il layout arriva dall'editor come una scelta unica fra cinque.
            if (isset($draft['profile_layout_choice'])) {
                [$profile['profile_layout'], $profile['profile_layout_snap']] = profile_layout_from_input($draft, $isPremium);
            }

            // Le statistiche scelte stanno dentro la configurazione delle sezioni.
            if (($draft['profile_stats_json'] ?? '') !== '') {
                $profile['profile_sections_config'] = profile_stats_merge_config(
                    $profile['profile_sections_config'] ?? null,
                    profile_stats_clean_keys($draft['profile_stats_json'], $isPremium)
                );
            }

            // Re-map booleans
            $booleans = [
                'tilt_enabled',
                'avatar_ring_enabled',
                'profile_avatar_border',
                'profile_show_stats',
                'profile_show_socials',
                'profile_show_links',
                'profile_show_projects',
                'profile_show_contents',
                'profile_show_blocks',
                'profile_show_badges',
                'profile_show_activity',
                'profile_show_discord',
                'profile_show_audio_player',
                'profile_click_to_enter',
                'profile_show_embeds',
                'profile_show_characters',
                'profile_hide_meta',
                'profile_show_audio_btn',
                'profile_bg_use_video_audio',
                'profile_views_label',
                'profile_views_pill',
                'profile_show_fav_games',
                'profile_show_fav_watch',
                'profile_show_fav_music',
                'profile_show_fav_read'
            ];
            // Gli interruttori dell'editor mandano sempre il loro "0" nascosto,
            // quindi una chiave assente vuol dire "non e' nel form", non "spento".
            // Prima diventava 0: `profile_show_socials` non ha un interruttore
            // nell'editor e i social sparivano dall'anteprima alla prima bozza.
            foreach ($booleans as $boolCol) {
                if (isset($draft[$boolCol])) {
                    $profile[$boolCol] = (int)$draft[$boolCol];
                }
            }

            // Le stesse regole del salvataggio (includes/profile_items.php), senza
            // fermarsi agli indirizzi scritti a meta'. Gli elementi con l'occhio
            // chiuso non si vedono, come sul profilo pubblico.
            $draftList = static function (string $type) use ($draft, $isPremium): array {
                $rows = json_decode((string)($draft[$type . '_json'] ?? ''), true);
                $rows = profile_items_clean($type, is_array($rows) ? $rows : [], $isPremium, false);
                return array_values(array_filter($rows, static fn(array $row): bool => (int)$row['is_visible'] === 1));
            };
            $socials = $draftList('socials');
            $links = $draftList('links');
            $projects = $draftList('projects');
            $contents = $draftList('contents');
            $draftEmbeds = $draftList('embeds');
            $blocks = [];
            foreach ($draftList('blocks') as $row) {
                $design = profile_block_design_of($row, $isPremium);
                if ($design !== null) $blocks[] = ['design' => $design] + $row;
            }
            if (isset($draft['profile_tags_json'])) {
                $profile['profile_tags_json'] = $draft['profile_tags_json'];
            }

            // Resolve badges
            $badges = [];
            if (isset($draft['badges_json'])) {
                $badgeCompoundIds = json_decode($draft['badges_json'], true) ?: [];
                foreach ($badgeCompoundIds as $i => $compoundId) {
                    if (str_starts_with($compoundId, 'custom_')) {
                        $badgeId = (int)substr($compoundId, 7);
                        $res = $mysqli->query("SELECT 'custom' AS badge_source, cb.id, cb.name AS nome, cb.name_en AS nome_en, cb.descrizione, cb.descrizione_en, cb.image_url AS img_url, 0 AS punti, $i AS sort_order, cb.color, cb.glow, cb.animation, cb.badge_type, cb.icon FROM custom_badges cb WHERE cb.id = " . $badgeId);
                        if ($row = $res->fetch_assoc()) {
                            $badges[] = badge_art_rows([$row])[0];
                        }
                    } else {
                        $badgeId = $compoundId;
                        if (str_starts_with($compoundId, 'achievement_')) {
                            $badgeId = (int)substr($compoundId, 12);
                        }
                        $res = $mysqli->query("SELECT 'achievement' AS badge_source, a.id, a.nome, a.nome_en, a.descrizione, a.descrizione_en, a.img_url, a.punti, $i AS sort_order, NULL AS color, 0 AS glow, 'none' AS animation, 'custom' AS badge_type, NULL AS icon FROM achievement a WHERE a.id = " . $badgeId);
                        if ($row = $res->fetch_assoc()) {
                            $badges[] = $row;
                        }
                    }
                }
            }

            // Resolve characters
            $characters = [];
            if (isset($draft['characters_json'])) {
                $charIds = json_decode($draft['characters_json'], true) ?: [];
                foreach ($charIds as $i => $charId) {
                    $charId = (int)$charId;
                    if ($charId <= 0) continue;
                    $res = $mysqli->query("
                        SELECT p.id, p.nome, COALESCE(p.img_url, '') AS img_url, COALESCE(p.rarità, '') AS rarità, COALESCE(up.quantità, 1) as quantità, up.data
                        FROM personaggi p
                        LEFT JOIN utenti_personaggi up ON up.personaggio_id = p.id AND up.utente_id = " . $profileId . "
                        WHERE p.id = " . $charId . "
                        LIMIT 1
                    ");
                    if ($row = $res->fetch_assoc()) {
                        $characters[] = $row;
                    }
                }
            }

            $favorites = array_fill_keys(array_values(PROFILE_FAVORITE_KINDS), []);
            foreach ($draftList('favorites') as $row) {
                $favorites[$row['kind']][] = $row;
            }
        } else {
            $favorites = profile_list_favorites($mysqli, $profileId, true);
            $socials = profile_list_socials($mysqli, $profileId, true);
            $links = profile_list_links($mysqli, $profileId, true);
            $projects = profile_list_projects($mysqli, $profileId, true);
            $contents = profile_list_contents($mysqli, $profileId, true);
            $blocks = profile_list_blocks($mysqli, $profileId, true);
            $badges = profile_list_visible_badges($mysqli, $profileId);
            $characters = profile_list_displayed_characters($mysqli, $profileId);
        }

        if (function_exists('isUserOnline')) {
            $isOnline = isUserOnline($mysqli, $profileId);
        }
        $lastSeen = $profile['ultimo_accesso'] ?? null;
    }
}

// A missing profile gets the site's 404, like any other wrong address. An
// account mid-deletion gets the very same page: whether it exists is nobody
// else's business.
if ($isNotFound || $isDeactivated) {
    include __DIR__ . '/404.php';
    exit;
}

// A profile this visitor may not see gets its notice on the site's own page,
// the same for every profile: none of the owner's background, colours or tab
// title shows through.
if ($isPrivateBlocked || $isLoginBlocked) {
    require_once __DIR__ . '/includes/avviso_page.php';

    $noticeLang = cripsum_preferred_lang();
    $nt = static fn(string $it, string $en): string => $noticeLang === 'it' ? $it : $en;
    $noticeUser = '@' . $profile['username'];
    $homeAction = ['href' => '/' . $noticeLang . '/home', 'icon' => 'fa-house', 'label' => $nt('Torna alla home', 'Go back home')];
    $backAction = ['href' => 'javascript:history.back()', 'icon' => 'fa-arrow-left', 'label' => $nt('Indietro', 'Go back')];

    if ($isLoginBlocked) {
        // Logging in from here brings them back to this profile. On bio the
        // login goes through bio/accedi.php, which returns to this address.
        if (cripsum_site() === 'bio') {
            $loginHref = '/accedi?' . http_build_query(['return' => cripsum_safe_return_path((string)($_SERVER['REQUEST_URI'] ?? '/'))]);
        } else {
            $_SESSION['redirect_after_login'] = '/u/' . rawurlencode(strtolower((string)$profile['username']));
            $loginHref = '/' . $noticeLang . '/accedi';
        }
        $notice = [
            'icon' => 'fa-user-lock',
            'headline' => $nt('Accesso richiesto', 'Login required'),
            'text' => $nt('Questo profilo è visibile solo agli utenti registrati.', 'This profile is only visible to registered users.'),
            'actions' => [
                ['href' => $loginHref, 'icon' => 'fa-right-to-bracket', 'label' => $nt('Accedi', 'Log in'), 'primary' => true],
                $homeAction,
            ],
        ];
    } elseif (($profile['profile_visibility'] ?? '') === 'friends') {
        $notice = [
            'icon' => 'fa-user-group',
            'headline' => $nt('Solo amici', 'Friends only'),
            'text' => $nt('Il profilo di ' . $noticeUser . ' è visibile solo agli amici.', $noticeUser . '\'s profile is only visible to friends.'),
            'actions' => [$homeAction + ['primary' => true], $backAction],
        ];
    } else {
        $notice = [
            'icon' => 'fa-lock',
            'headline' => $nt('Profilo privato', 'Private profile'),
            'text' => $nt($noticeUser . ' non mostra questo profilo.', $noticeUser . ' is not showing this profile.'),
            'actions' => [$homeAction + ['primary' => true], $backAction],
        ];
    }

    cripsum_avviso_page($notice + [
        'status' => 200,
        'lang' => $noticeLang,
        'title' => $notice['headline'],
        'og' => cripsum_og_profile($mysqli, $profile),
    ]);
    exit;
}

function profile_render_background(?array $profile, ?string $backgroundUrl, string $backgroundType): void
{
    $defaultBackgroundVideo = '/vid/nga.mp4';
    $url = $backgroundUrl ?: $defaultBackgroundVideo;
    $type = $backgroundUrl ? $backgroundType : 'video/mp4';
    $isVideo = str_starts_with($type, 'video/');
    $isImage = str_starts_with($type, 'image/');
?>
    <div class="bio-background" aria-hidden="true">
        <?php if ($isVideo): ?>
            <video class="bio-background__media" id="profileBgVideo" autoplay muted loop playsinline poster="">
                <source src="<?php echo profile_h($url); ?>" type="<?php echo profile_h($type); ?>">
            </video>
        <?php elseif ($isImage): ?>
            <img class="bio-background__media" src="<?php echo profile_h($url); ?>" alt="" loading="eager">
        <?php else: ?>
            <video class="bio-background__media" id="profileBgVideo" autoplay muted loop playsinline poster="">
                <source src="<?php echo profile_h($defaultBackgroundVideo); ?>" type="video/mp4">
            </video>
        <?php endif; ?>
        <div class="bio-orb bio-orb--one"></div>
        <div class="bio-orb bio-orb--two"></div>
    </div>
<?php
}

// Forme, bordi, riquadri e colori arrivano tutti da includes/profile_style.php.
$style = profile_style_resolve($profile ?: []);
$styleVars = profile_style_css_vars($style);
$theme = $style['theme'];
$accent = $style['accent'];
$secondaryColor = $style['secondary'];
$avatarShape = $style['avatar_shape'];
$controlShape = $style['control_shape'];
$rawLayout = $profile ? (string)($profile['profile_layout'] ?? 'standard') : 'standard';
$layoutAliases = [
    'left-tabs' => 'standard',
    'right-tabs' => 'showcase',
    'stacked' => 'clean',
    'center-split' => 'compact',
];
$rawLayout = $layoutAliases[$rawLayout] ?? $rawLayout;
$layout = profile_allowed_value($rawLayout, ['standard', 'compact', 'showcase', 'clean'], 'standard');
$layoutCss = [
    'standard' => 'standard',
    'compact' => 'center-split',
    'showcase' => 'right-tabs',
    'clean' => 'stacked',
][$layout] ?? 'standard';
$showEmbeds = $profile ? profile_flag($profile, 'profile_show_embeds', true) : false;
// In anteprima gli embed arrivano dalla bozza, come le altre liste.
$embeds = $showEmbeds ? ($draftEmbeds ?? profile_list_embeds($mysqli, $profileId, true)) : [];
$socialsStyle = $style['socials_style'];

$displayName = $profile ? profile_display_name($profile) : 'Profilo';
// The link to share and the QR code: the bio address on bio (or once profiles
// live there), cripsum.com/u/ otherwise (includes/bio.php).
$profileUrl = $profile ? cripsum_profile_url($profile) : 'https://cripsum.com/profile.php';
$discordId = $profile ? trim((string)($profile['discord_id'] ?? '')) : '';
$customStatus = $profile ? trim((string)($profile['profile_status'] ?? '')) : '';
$card = profile_card_public(profile_card_clean($profile['profile_card_json'] ?? null, $profile && (int)($profile['is_premium'] ?? 0) === 1));
$musicExternalUrl = $profile ? trim((string)($profile['profile_music_url'] ?? '')) : '';
$musicMime = $profile ? trim((string)($profile['profile_music_mime'] ?? '')) : '';
$hasUploadedMusic = $profile && $musicMime !== '' && empty($profile['remove_profile_music_upload']);
$stamp = ($profile && !empty($profile['profile_updated_at'])) ? (int)strtotime((string)$profile['profile_updated_at']) : time();
$musicUrl = $hasUploadedMusic ? '/includes/get_profile_music.php?id=' . (int)$profile['id'] . '&t=' . $stamp : $musicExternalUrl;
$musicTitle = $profile ? trim((string)($profile['profile_music_title'] ?? '')) : '';
$musicArtist = $profile ? trim((string)($profile['profile_music_artist'] ?? '')) : '';
// Copertina del brano: solo Premium, e solo se e' un indirizzo che sta in piedi.
$musicCover = ($profile && (int)($profile['is_premium'] ?? 0) === 1)
    ? trim((string)($profile['profile_music_cover'] ?? ''))
    : '';
if ($musicCover !== '' && !profile_is_safe_url($musicCover, true)) {
    $musicCover = '';
}
$showAudioPlayer = $profile ? ((int)($profile['profile_show_audio_player'] ?? 1) === 1) : false;

$backgroundUrl = $profile && !empty($profile['profile_banner_type']) ? '/includes/get_profile_banner.php?id=' . (int)$profile['id'] . '&t=' . $stamp : null;
$backgroundType = $profile && !empty($profile['profile_banner_type']) ? (string)$profile['profile_banner_type'] : 'video/mp4';

$bgUseVideoAudio = $profile ? ((int)($profile['profile_bg_use_video_audio'] ?? 0) === 1) : false;
$isBgVideo = str_starts_with($backgroundType, 'video/');
$hasMusic = $hasUploadedMusic || ($musicExternalUrl !== '' && profile_is_safe_url($musicExternalUrl, true)) || ($bgUseVideoAudio && $isBgVideo);

if ($hasMusic && $musicTitle === '') {
    if ($bgUseVideoAudio && $isBgVideo) {
        $musicTitle = 'Background Video';
        $musicArtist = 'Video Audio';
    }
}
$profileEffect = $profile ? profile_allowed_value((string)($profile['profile_effect'] ?? 'none'), ['none', 'cursor_glow', 'soft_particles', 'scanlines', 'ambient', 'aurora', 'gradient_waves', 'stars', 'spotlight', 'digital_noise', 'glass_rain', 'sakura_falling', 'cyber_grid', 'bg_grain'], 'none') : 'none';
$avatarRingStyle = $profile ? profile_ring_style($profile) : 'spin';
$avatarRingColor = $profile ? profile_normalize_hex_color($profile['avatar_ring_color'] ?: $accent) : $accent;

$showStats = $profile ? profile_flag($profile, 'profile_show_stats', true) : false;
$showSocials = $profile ? profile_flag($profile, 'profile_show_socials', true) : false;
$showLinks = $profile ? profile_flag($profile, 'profile_show_links', true) : false;
$showProjects = $profile ? profile_flag($profile, 'profile_show_projects', true) : false;
$showContents = $profile ? profile_flag($profile, 'profile_show_contents', true) : false;
$showBlocks = $profile ? profile_flag($profile, 'profile_show_blocks', true) : false;
$showBadges = $profile ? profile_flag($profile, 'profile_show_badges', true) : false;
$showActivity = $profile ? profile_flag($profile, 'profile_show_activity', true) : false;
$showDiscord = $profile ? profile_flag($profile, 'profile_show_discord', true) : false;
$showCharacters = $profile ? profile_flag($profile, 'profile_show_characters', true) : false;

// Aspetto del contatore delle visite, in alto a sinistra nella card: la parola
// "visite" e la pillola attorno si possono togliere una per una.
$viewsLabel = $profile ? profile_flag($profile, 'profile_views_label', true) : true;
$viewsPill = $profile ? profile_flag($profile, 'profile_views_pill', true) : true;

// Il font passa sempre dal catalogo (includes/profile_style.php): quello che
// non c'e' torna Poppins, e chi non ha il Premium tiene solo i font liberi.
$profileFont = profile_font_normalize(
    $profile ? ($profile['profile_font'] ?? 'Poppins') : 'Poppins',
    (int)($profile['is_premium'] ?? 0) === 1
);

// Immagini del cursore, misura e punta: le disegna assets/js/profile-cursor.js.
$cursorConfig = $profile ? profile_cursor_config($profile) : null;
$hideMeta = $isPremium && $profile ? profile_flag($profile, 'profile_hide_meta', false) : false;
$showAudioBtn = $profile ? profile_flag($profile, 'profile_show_audio_btn', true) : true;
$audioBtnPosition = ($profile && !empty($profile['profile_audio_btn_position'])) ? $profile['profile_audio_btn_position'] : 'bottom-right';
$audioDefaultVolume = ($profile && isset($profile['profile_audio_default_volume']) && $profile['profile_audio_default_volume'] !== '') ? (float)$profile['profile_audio_default_volume'] : 0.18;
$avatarBorder = $profile ? (int)($profile['profile_avatar_border'] ?? 1) : 1;

$visibleSocials = $showSocials ? $socials : [];
$visibleLinks = $showLinks ? $links : [];
$visibleProjects = $showProjects ? $projects : [];
$visibleContents = $showContents ? $contents : [];
$visibleBlocks = $showBlocks ? $blocks : [];

// Preferiti: ogni sezione ha il suo occhio, come le altre.
$favorites = isset($favorites) && is_array($favorites)
    ? $favorites
    : array_fill_keys(array_values(PROFILE_FAVORITE_KINDS), []);
$visibleFavorites = [];
foreach (PROFILE_FAVORITE_KINDS as $favSection => $favKind) {
    $favShown = $profile ? profile_flag($profile, 'profile_show_' . $favSection, true) : false;
    $visibleFavorites[$favKind] = $favShown
        ? array_slice($favorites[$favKind] ?? [], 0, profile_favorites_limit($isPremium))
        : [];
}
$hasFavorites = (bool)array_filter($visibleFavorites);
$badgesDisplay = $profile ? ($profile['profile_badges_display'] ?? 'both') : 'both';
$badgesPosition = $profile ? ($profile['profile_badges_position'] ?? 'below_bio') : 'below_bio';

$nameStyle = profile_name_style_normalize($profile['profile_name_style'] ?? null, $style['text_color'], $theme);

$showMiniBadges = $showBadges && ($badgesDisplay === 'both' || $badgesDisplay === 'card_only');
$showBadgesSection = $showBadges && ($badgesDisplay === 'both' || $badgesDisplay === 'tab_only');
$visibleBadges = $showBadges ? $badges : [];
$visibleCharacters = $showCharacters ? $characters : [];

$discordServerInvite = $profile ? ($profile['discord_server_invite'] ?? '') : '';
$discordServerCache = $profile ? ($profile['discord_server_cache'] ?? '') : '';
$discordServerCacheTime = $profile ? (int)($profile['discord_server_cache_time'] ?? 0) : 0;

$widgetData = null;
if (!empty($discordServerInvite)) {
    if (!empty($discordServerCache) && (time() - $discordServerCacheTime < 300)) {
        $widgetData = json_decode($discordServerCache, true);
    } else {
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
            $jsonStr = json_encode($widgetData);
            $updStmt = $mysqli->prepare("UPDATE utenti SET discord_server_cache = ?, discord_server_cache_time = ? WHERE id = ?");
            if ($updStmt) {
                $now = time();
                $updStmt->bind_param('sii', $jsonStr, $now, $profile['id']);
                $updStmt->execute();
                $updStmt->close();
            }
        } elseif (!empty($discordServerCache)) {
            $widgetData = json_decode($discordServerCache, true);
        }
    }
}

// The profile URL carries no language: use the one the visitor was browsing
// the site in. The navbar include below reassigns $lang, so the page keeps
// its own copy.
$lang = cripsum_preferred_lang();
$profileLang = $lang;
$pt = static fn(string $it, string $en): string => $profileLang === 'it' ? $it : $en;

// Le statistiche scelte dal proprietario (includes/profile_stats.php).
$stats = ($showStats && $profile) ? profile_stats_cards($mysqli, $profile, $profileLang) : [];
$hasStats = $stats !== [];
$sectionsConfig = $profile ? json_decode((string)($profile['profile_sections_config'] ?? ''), true) : null;
$visibleActivity = ($showActivity && $profile) ? profile_activity_days($mysqli, $profileId, is_array($sectionsConfig) ? $sectionsConfig : [], $profileLang) : [];
$hasDiscordSection = $showDiscord && (!empty($discordId) || !empty($widgetData));
$hasRightContent = $hasStats || $visibleLinks || $visibleProjects || $visibleContents || $visibleBlocks || ($visibleBadges && $showBadgesSection) || $visibleActivity || $visibleCharacters || $embeds || $hasFavorites;
$hasAnyPublicContent = $visibleSocials || $visibleLinks || $visibleProjects || $visibleContents || $visibleBlocks || $visibleBadges || $hasDiscordSection || $hasMusic || $embeds;

// Shop Godos (includes/cosmetics/public.php): il look del proprietario. Senza
// cosmetici addosso $cosm resta null e il profilo esce identico a prima.
// «Un posto, un effetto» (piano § 5.2): la cornice spegne l'anello, lo stile
// del nome spegne l'effetto del nome, l'effetto profilo spegne quello della
// pagina. Le scelte gratuite restano salvate e tornano togliendo il pezzo.
// ?cosm_try=… («Vedilo sul mio profilo vero» dello shop) prova dei pezzi sul
// proprio profilo senza salvare niente.
require_once __DIR__ . '/includes/cosmetics/public.php';
$cosm = null;
$cosmTry = false;
$profileEffectFree = $profileEffect;
if ($profile && !$isPrivateBlocked && !$isLoginBlocked) {
    if ($isOwnProfile && isset($_GET['cosm_try']) && is_string($_GET['cosm_try'])) {
        $cosm = cosm_profile_try($mysqli, (int)$profile['id'], $_SESSION['ruolo'] ?? null, $_GET['cosm_try']);
        $cosmTry = $cosm !== null;
    }
    // Anteprima dell'editor: il look della bozza (pezzi e badge scelti ma non ancora salvati).
    $cosmDraft = null;
    if (!$cosmTry && $isOwnProfile && isset($cosmDraftInput) && isset($cosmDraftInput['cosm_slots'])) {
        require_once __DIR__ . '/includes/cosmetics/editor.php';
        $cosmDraft = cosm_draft_render($mysqli, (int)$profile['id'], $cosmDraftInput);
        if ($cosmDraft !== null) {
            $cosm = $cosmDraft['render'];
        }
    }
    if (!$cosmTry && !isset($cosmDraft)) {
        $cosm = cosm_public_render($mysqli, (int)$profile['id'], COSM_KEYS_PROFILE);
    }
}
// R9: i badge accanto al nome. Mai scelti (null) = i badge della card di prima,
// presi dalla sezione Badge secondo «Dove mostrarli». Scelti = fino a 8, nel
// posto scelto, disegnati come quelli di prima. «b» (i 3 del resto del sito)
// sul profilo non si disegna.
$cosmNameBadges = null;
if ($cosm) {
    if (!empty($cosm['pc']) || !empty($cosm['b'])) {
        $cosmNameBadges = $cosm['pb'] ?? (!empty($cosm['pc']) ? [] : $cosm['b']);
    }
    unset($cosm['pb'], $cosm['pc'], $cosm['b']);
    if (!$cosm) {
        $cosm = null;
    }
}
$miniPool = $visibleBadges;
$miniAll = false;
if ($cosmNameBadges !== null) {
    $miniPool = array_map(static fn(array $b): array => [
        'badge_source' => ($b['k'] ?? '') === 'c' ? 'custom' : 'achievement',
        'id' => (int)($b['i'] ?? 0),
        'nome' => (string)($b['it'] ?? ''),
        'nome_en' => (string)($b['en'] ?? ''),
        'img_url' => isset($b['img']) ? (str_starts_with((string)$b['img'], '/img/') ? substr((string)$b['img'], 5) : (string)$b['img']) : null,
        'color' => $b['c'] ?? null,
        'icon' => $b['ic'] ?? null,
    ], $cosmNameBadges);
    $showMiniBadges = $miniPool !== [];
    $miniAll = true;
}
// I pezzi di markup: vuoti senza cosmetici, cosi' il profilo esce uguale byte per byte.
$cosmHtml = array_fill_keys(['heroClass', 'heroAttrs', 'heroLayer', 'cardClass', 'cardAttrs', 'cardLayer', 'statLayer', 'wrapClass', 'frame', 'nameBadges', 'title'], '');
if ($cosm) {
    if (!empty($cosm['f'])) {
        $avatarRingStyle = 'none';
        $cosmHtml['wrapClass'] = ' cosm-host';
        $cosmHtml['frame'] = cosm_html_frame($cosm['f'], 'l');
    }
    if (!empty($cosm['n'])) {
        $nameStyle['effect'] = 'none';
    }
    if (!empty($cosm['x'])) {
        $profileEffect = 'none';
    }
    if (!empty($cosm['k'])) {
        // Il tema della card mette trama, bordo e riflessi sopra il colore scelto nel profilo.
        $cosmHtml['heroClass'] = ' cosm-k';
        $cosmHtml['heroAttrs'] = cosm_html_card_attrs($cosm['k']);
        $cosmHtml['heroLayer'] = '                    ' . cosm_html_card_layer($cosm['k'], true) . "\n"; // R8: con il video della trama su misura
        if (!empty($cosm['ka'])) {
            // «Su tutte le card»: lo stesso tema sui riquadri delle sezioni e sulle statistiche.
            // Nelle statistiche, piccole e fino a otto, una trama video resta la sfumatura dei suoi colori.
            $cosmHtml['cardClass'] = ' cosm-k';
            $cosmHtml['cardAttrs'] = $cosmHtml['heroAttrs'];
            $cosmHtml['cardLayer'] = cosm_html_card_layer($cosm['k'], true);
            $cosmHtml['statLayer'] = cosm_html_card_layer($cosm['k'], false);
        }
    }
    if (!empty($cosm['s'])) {
        $cosmHtml['heroAttrs'] .= ' data-cosm-set="' . profile_h($cosm['s']) . '"';
    }
    if (!empty($cosm['b'])) {
        $cosmHtml['nameBadges'] = cosm_html_badges($cosm['b'], $profileLang);
    }
    if (!empty($cosm['ti'])) {
        // Di base sta sotto lo username; dove va lo sceglie la disposizione della card.
        $cosmTitle = cosm_html_title($cosm['ti'], $profileLang);
        $cosmHtml['title'] = '<div class="cosm-titlerow" data-part="title" style="--title: ' . profile_card_letters($cosmTitle) . '">' . (!empty($cosm['m']) ? cosm_html_emblem($cosm['m']) : '') . $cosmTitle . '</div>';
    }
}

$ogMeta = cripsum_og_profile($mysqli, $profile);
?>
<!DOCTYPE html>
<html lang="<?php echo $profileLang; ?>" <?php echo ($profile && profile_flag($profile, 'profile_click_to_enter', false)) ? 'class="click-to-enter-active"' : ''; ?>>

<head>
    <?php include __DIR__ . '/includes/head-import.php'; ?>
    <?php if ($profile): ?><link rel="canonical" href="<?php echo profile_h($profileUrl); ?>"><?php endif; ?>
    <?php if (cripsum_site() === 'bio' && preg_match('#^/[^/?]+/(\?|$)#', (string)($_SERVER['REQUEST_URI'] ?? ''))): ?>
        <?php /* Arrivati da cripsum.com con la barra in fondo (cripsum_profile_redirect_url): si toglie dalla barra degli indirizzi. */ ?>
        <script>history.replaceState(history.state, '', location.pathname.replace(/\/+$/, '') + location.search + location.hash);</script>
    <?php endif; ?>
    <?php
    $pageTitle = 'Cripsum™ - ' . ($profile ? profile_display_name($profile) : 'Profilo');
    if ($profile && !empty($profile['profile_tab_title'])) {
        $pageTitle = $profile['profile_tab_title'];
    }
    ?>
    <title><?php echo profile_h($pageTitle); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?php echo cripsum_asset('/assets/css/profile.css'); ?>">
    <link rel="stylesheet" href="<?php echo cripsum_asset('/assets/css/profile-layouts.css'); ?>">
    <link rel="stylesheet" href="<?php echo cripsum_asset('/assets/css/profile-parts.css'); ?>">
    <link rel="stylesheet" href="<?php echo cripsum_asset('/assets/css/profile-card.css'); ?>">
    <link rel="stylesheet" href="<?php echo cripsum_asset('/assets/css/profile-player.css'); ?>">
    <link rel="stylesheet" href="<?php echo cripsum_asset('/assets/profile-sections/sections.css'); ?>">
<?php if ($visibleBlocks): ?>
    <link rel="stylesheet" href="<?php echo cripsum_asset('/assets/profile-sections/blocks.css'); ?>">
<?php endif; ?>
    <link rel="stylesheet" href="<?php echo cripsum_asset('/assets/css/profile-colors.css'); ?>">
    <link rel="stylesheet" href="<?php echo cripsum_asset('/assets/profile-menu/menu.css'); ?>">
    <link rel="stylesheet" href="<?php echo cripsum_asset('/assets/css/profile-rings.css'); ?>">
    <link rel="stylesheet" href="/assets/css/profile-effects.css?v=1.1.0">
    <link rel="stylesheet" href="<?php echo profile_h(cripsum_asset('/assets/css/profile-name-effects.css')); ?>">
    <link rel="stylesheet" href="/assets/chat/kit.css?v=<?php echo @filemtime(__DIR__ . '/assets/chat/kit.css') ?: 1; ?>">
<?php if ($cosm): ?>
    <link rel="stylesheet" href="<?php echo profile_h(cosm_asset_url('cosmetics.css')); ?>">
    <link rel="stylesheet" href="<?php echo profile_h(cosm_asset_url('cosmetics-profile.css')); ?>">
    <link rel="stylesheet" href="<?php echo profile_h(cosm_asset_url('profile-cosm.css')); ?>">
<?php endif; ?>
    <script src="<?php echo profile_h(cripsum_asset('/assets/js/profile-tab-title.js')); ?>" defer></script>
    <script src="/assets/js/profile-effects.js?v=1.2.0" defer></script>
    <script src="<?php echo profile_h(cripsum_asset('/assets/js/profile-name-effects.js')); ?>" defer></script>
    <script src="<?php echo profile_h(cripsum_asset('/assets/js/profile-card.js')); ?>" defer></script>
    <script src="<?php echo profile_h(cripsum_asset('/assets/js/profile-player.js')); ?>" defer></script>
    <script src="/assets/js/profile-cursor.js?v=1.0.0" defer></script>
    <script src="<?php echo cripsum_asset('/assets/js/profile.js'); ?>" defer></script>
<?php if ($hasRightContent): ?>
    <script src="<?php echo cripsum_asset('/assets/profile-sections/sections.js'); ?>" defer></script>
<?php endif; ?>
    <script src="<?php echo cripsum_asset('/assets/profile-menu/menu.js'); ?>" defer></script>
    <?php if (isset($_GET['preview_mode'])): ?>
        <script src="<?php echo profile_h(cripsum_asset('/assets/js/profile-style.js')); ?>" defer></script>
    <?php endif; ?>
<?php if ($cosm): /* dopo gli script del nome e degli effetti: profile-cosm.js li tiene lontani dai posti dei cosmetici */ ?>
    <script src="<?php echo profile_h(cosm_asset_url('cosmetics.js')); ?>" defer></script>
<?php if (!empty($cosm['x'])): ?>
    <script src="<?php echo profile_h(cosm_asset_url('fx.js')); ?>" defer></script>
<?php endif; ?>
<?php if (!empty($cosm['e'])): ?>
    <script src="<?php echo profile_h(cosm_asset_url('entrance.js')); ?>" defer></script>
<?php endif; ?>
    <script src="<?php echo profile_h(cosm_asset_url('profile-cosm.js')); ?>" defer></script>
<?php endif; ?>
    <?php
    // Vuoto per i font che non vanno chiesti a Google: quelli del repository e
    // Poppins, che head-import.php carica gia' su tutte le pagine.
    // Dopo il font del profilo vengono quelli scelti nei blocchi liberi.
    $fontStylesheets = array_filter(array_map('profile_font_stylesheet_url', array_unique([$profileFont, ...profile_block_fonts($visibleBlocks)])));
    if ($fontStylesheets) {
        echo '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n";
        echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
        foreach ($fontStylesheets as $fontStylesheet) echo '<link href="' . profile_h($fontStylesheet) . '" rel="stylesheet">' . "\n";
    }
    ?>
    <style>
        .bio-v2-body {
            <?php foreach ($styleVars as $varName => $varValue): ?>
            <?php echo $varName; ?>: <?php echo preg_replace('/[^a-zA-Z0-9#%.,()\s-]/', '', (string)$varValue); ?> !important;
            <?php endforeach; ?>
            <?php /* Niente profile_h() qui: dentro <style> le entita' HTML non
                     vengono decodificate, e gli apici del nome diventavano
                     &#039; — regola invalida, font mai applicato. Il valore
                     esce da profile_font_catalog(), non dall'utente. */ ?>
            --profile-font: <?php echo profile_font_css_family($profileFont); ?> !important;
            font-family: var(--profile-font, "Poppins", sans-serif) !important;
            <?php /* I grassetti delle sezioni: Poppins arriva con un solo spessore (sections.css). */ ?>
            --pf-strong: <?php echo $profileFont === 'Poppins' ? "'Bandiere', 'Poppins Sezioni', 'Poppins', sans-serif" : profile_font_css_family($profileFont); ?>;
        }

        /* Scroll Snap Layout
           body.snap-active is added by JS only when snap is on AND there are 2+ slides.
           This prevents the single-card case from breaking the layout. */
        @media (min-width: 768px) {
            body.snap-active {
                overflow: hidden !important;
            }

            body.snap-active #bioPage {
                position: relative !important;
                height: 100vh !important;
                max-height: 100vh !important;
                width: 100% !important;
                max-width: 100% !important;
                overflow-y: scroll !important;
                overflow-x: hidden !important;
                display: block !important;
                padding: 0 !important;
                margin: 0 !important;
                scroll-behavior: auto !important;
                grid-template-columns: none !important;
                /* Hide scrollbar visually */
                scrollbar-width: none !important;
                -ms-overflow-style: none !important;
            }

            body.snap-active #bioPage::-webkit-scrollbar {
                display: none !important;
            }

            body.snap-active .profile-snap-slide-wrapper {
                min-height: 100vh !important;
                height: auto !important;
                width: 100% !important;
                margin: 0 !important;
                box-sizing: border-box !important;
                display: flex !important;
                flex-direction: column !important;
                align-items: center !important;
                justify-content: center !important;
                padding: 2rem 1rem !important;
                position: relative !important;
            }

            /* Piu' sezioni nella stessa schermata: si incolonnano con un po'
               di aria in mezzo. Se il gruppo e' piu' alto dello schermo ci si
               scorre dentro, come gia' fa una sezione lunga da sola. */
            body.snap-active .profile-snap-slide-wrapper.is-multi {
                gap: 1rem !important;
                justify-content: safe center !important;
            }

            body.snap-active.public-profile-body #bioPage .profile-smart-hero-wrapper {
                top: 0 !important;
                position: relative !important;
                align-self: auto !important;
                margin: 0 !important;
            }

            body.snap-active .profile-split-column,
            body.snap-active .profile-smart-content {
                display: contents !important;
            }

            /* Constrain child cards/sections inside snap wrappers – matches stacked layout width */
            body.snap-active .profile-snap-slide-wrapper>.bio-card,
            body.snap-active .profile-snap-slide-wrapper>section.bio-card,
            body.snap-active .profile-snap-slide-wrapper>.profile-split-item,
            body.snap-active .profile-snap-slide-wrapper>section,
            body.snap-active .profile-snap-slide-wrapper>div {
                width: min(660px, calc(100% - 32px)) !important;
                max-width: 660px !important;
                margin: 0 auto !important;
                box-sizing: border-box !important;
            }

            body.snap-active .profile-snap-slide-wrapper>.bio-card,
            body.snap-active .profile-snap-slide-wrapper>section.bio-card,
            body.snap-active .profile-snap-slide-wrapper>section {
                max-height: none !important;
                overflow-y: visible !important;
            }
        }

        /* Scroll Snap Pagination Dots */
        .profile-snap-dots {
            position: fixed !important;
            right: 24px !important;
            top: 50% !important;
            transform: translateY(-50%) !important;
            z-index: 99999 !important;
            display: flex !important;
            flex-direction: column !important;
            gap: 16px !important;
            padding: 14px 10px !important;
            border-radius: 100px !important;
            background: color-mix(in srgb, var(--p-card-base) 30%, transparent) !important;
            backdrop-filter: blur(16px) !important;
            -webkit-backdrop-filter: blur(16px) !important;
            border: 1px solid rgba(var(--t-ink), 0.08) !important;
            box-shadow: 0 10px 30px rgba(0, 0, 0, calc(0.3 * var(--t-shade))) !important;
            transition: opacity 0.4s ease, transform 0.4s ease !important;
            pointer-events: auto !important;
        }

        .profile-snap-dot {
            width: 8px !important;
            height: 8px !important;
            border-radius: 50% !important;
            background: color-mix(in srgb, var(--p-icon-control) 30%, transparent) !important;
            border: none !important;
            padding: 0 !important;
            cursor: pointer !important;
            position: relative !important;
            transition: all 0.4s cubic-bezier(0.16, 1, 0.3, 1) !important;
            opacity: 0.6 !important;
        }

        .profile-snap-dot:hover {
            background: color-mix(in srgb, var(--p-icon-control) 80%, transparent) !important;
            opacity: 1 !important;
            transform: scale(1.2) !important;
        }

        .profile-snap-dot.is-active {
            background: var(--c-accent-text, var(--accent)) !important;
            height: 22px !important;
            border-radius: 100px !important;
            opacity: 1 !important;
            transform: scale(1) !important;
            box-shadow: 0 0 12px var(--c-accent-text, var(--accent)) !important;
        }

        /* Tooltips */
        .profile-snap-dot::after {
            content: attr(data-label) !important;
            position: absolute !important;
            right: 24px !important;
            top: 50% !important;
            transform: translateY(-50%) translateX(10px) !important;
            background: var(--t-tip) !important;
            color: var(--t-text) !important;
            padding: 4px 10px !important;
            border-radius: 6px !important;
            font-size: 0.7rem !important;
            font-weight: 600 !important;
            white-space: nowrap !important;
            opacity: 0 !important;
            pointer-events: none !important;
            transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1) !important;
            border: 1px solid rgba(var(--t-ink), 0.08) !important;
            box-shadow: 0 4px 10px rgba(0, 0, 0, calc(0.2 * var(--t-shade))) !important;
        }

        .profile-snap-dot:hover::after {
            opacity: 1 !important;
            transform: translateY(-50%) translateX(0) !important;
        }

        @media (max-width: 767px) {
            .profile-snap-dots {
                display: none !important;
            }
        }

        /* Gli stili dei quattro player stanno in assets/css/profile.css,
           sotto "Player della musica": erano 250 righe di !important qui
           dentro, ricalcolate a ogni caricamento di ogni profilo. */
    </style>
</head>

<body
    class="bio-v2-body public-profile-body<?php echo ($profile && profile_flag($profile, 'profile_click_to_enter', false)) ? ' click-to-enter-active' : ''; ?>"
    data-logged-in="<?php echo $isLoggedIn ? '1' : '0'; ?>"
    data-user-id="<?php echo (int)($_SESSION['user_id'] ?? 0); ?>"
    data-current-user-id="<?php echo (int)($_SESSION['user_id'] ?? 0); ?>"
    data-csrf="<?php echo $socialCsrfToken; ?>"
    data-theme="<?php echo profile_h($theme); ?>"
    <?php if (isset($_GET['preview_mode']) && $canEdit): ?>data-preview-premium="<?php echo $isPremium ? '1' : '0'; ?>"<?php endif; ?>
    data-accent="<?php echo profile_h($accent); ?>"
    data-profile-url="<?php echo profile_h($profileUrl); ?>"
    data-discord-id="<?php echo profile_h($showDiscord ? $discordId : ''); ?>"
    data-profile-effect="<?php echo profile_h($profileEffect); ?>"
    data-control-shape="<?php echo profile_h($controlShape); ?>"
    data-profile-socials-style="<?php echo profile_h($socialsStyle); ?>"
    data-profile-layout="<?php echo profile_h($layoutCss); ?>"
    data-avatar-shape="<?php echo profile_h($avatarShape); ?>"
    data-avatar-border="<?php echo $avatarBorder; ?>"
    data-tab-title="<?php echo profile_h($pageTitle); ?>"
    data-tab-animation="<?php echo profile_h($profile['profile_tab_animation'] ?? 'static'); ?>"
    data-tab-animation-speed="<?php echo (int)($profile['profile_tab_animation_speed'] ?? 1000); ?>"
    data-tab-animation-text="<?php echo profile_h($profile['profile_tab_animation_text'] ?? ''); ?>"
    data-bg-use-video-audio="<?php echo (int)($profile['profile_bg_use_video_audio'] ?? 0) === 1 ? '1' : '0'; ?>"
    data-cursor-effect="<?php echo (int)($profile['is_premium'] ?? 0) === 1 ? profile_h($profile['profile_cursor_effect'] ?? 'none') : 'none'; ?>"
    data-layout-snap="<?php echo (int)($profile['is_premium'] ?? 0) === 1 && (int)($profile['profile_layout_snap'] ?? 0) === 1 ? '1' : '0'; ?>"
    <?php /* Quali sezioni stanno nella stessa schermata: gruppi separati da
             "|", sezioni separate da ",". Prima ogni sezione era per forza
             una schermata a se'. */ ?>
    data-snap-screens="<?php echo profile_h(profile_snap_screens_attr($profile ?: [])); ?>"
    data-bg-grain="<?php echo (int)($profile['is_premium'] ?? 0) === 1 && ((int)($profile['profile_bg_grain'] ?? 0) === 1 || $profileEffectFree === 'bg_grain') ? '1' : '0'; ?>"
    data-music-theme="<?php echo (int)($profile['is_premium'] ?? 0) === 1 ? profile_h($profile['profile_music_theme'] ?? 'default') : 'default'; ?>"
    <?php if ($cursorConfig): ?>data-cursor-config="<?php echo profile_h(json_encode($cursorConfig, JSON_UNESCAPED_SLASHES)); ?>"<?php endif; ?>
    style="--profile-ring: <?php echo profile_h($avatarRingColor); ?>;">

    <?php if ($profile && profile_flag($profile, 'profile_click_to_enter', false)): ?>
        <div id="clickToEnterOverlay" class="click-to-enter-overlay">
            <div class="click-to-enter-content">
                <button type="button" class="click-to-enter-btn">
                    <?php echo profile_h($profile['profile_enter_text'] ?: 'Click to Enter'); ?>
                </button>
            </div>
        </div>
    <?php endif; ?>

    <?php
    $isPublicProfilePage = true;
    if (!isset($_GET['preview_mode'])) {
        if (file_exists(__DIR__ . '/includes/navbar-bio.php')) include __DIR__ . '/includes/navbar-bio.php';
        else include __DIR__ . '/includes/navbar.php';
        if (file_exists(__DIR__ . '/includes/impostazioni.php')) include __DIR__ . '/includes/impostazioni.php';
    }
    $lang = $profileLang;
    ?>

    <?php profile_render_background($profile, $backgroundUrl, $backgroundType); ?>
<?php if ($cosm): /* l'effetto profilo dello Shop e' un canvas fisso dietro le card (assets/cosmetics/fx.js) */ ?>
<?php if (!empty($cosm['x'])): ?>
    <canvas class="cosm-fx-page" data-cosm-fx="<?php echo profile_h($cosm['x']['t']); ?>" style="position: fixed" aria-hidden="true"></canvas>
<?php endif; ?>
    <script type="application/json" id="cosmProfile"><?php echo json_encode([
            'id' => (int)$profile['id'],
            'lang' => $profileLang,
            'preview' => isset($_GET['preview_mode']),
            'try' => $cosmTry,
            'shop' => '/' . $profileLang . '/shop',
            'x' => $cosm['x'] ?? null,
            'e' => $cosm['e'] ?? null,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?></script>
<?php endif; ?>
    <div class="profile-effects-layer" aria-hidden="true"></div>

        <?php
        $tiltAttrs = 'data-tilt-enabled="' . (int)($profile['tilt_enabled'] ?? 1) . '" ' .
            'data-tilt-max="' . (int)($profile['tilt_max'] ?? 15) . '" ' .
            'data-tilt-glare="' . (float)($profile['tilt_glare'] ?? 0.0) . '" ' .
            'data-tilt-zoom="' . (float)($profile['tilt_zoom'] ?? 1.05) . '" ' .
            'data-tilt-speed="' . (int)($profile['tilt_speed'] ?? 400) . '"';
        ?>
        <?php
        $rel = ($isLoggedIn && isset($profile['id'])) ? getRelationshipStatus($mysqli, $currentUserId, $profile['id']) : null;
        ?>
        <?php
        // I pezzi della card, ognuno col suo HTML; l'ordine, il posto e quali si
        // vedono li sceglie chi ha il profilo (includes/profile_card.php).
        $isPreview = isset($_GET['preview_mode']);
        $viewsHtml = '';
        if (profile_card_shows($card, 'views')) {
            $viewsHtml = '<span class="bio-pill bio-pill--views' . ($viewsPill ? '' : ' bio-pill--bare') . '" data-views-pill>'
                . '<i class="fa-solid fa-eye"></i><span class="profile-views-count">' . profile_compact_number($profile['profile_views'] ?? 0) . '</span>'
                . '<span class="profile-views-label"' . ($viewsLabel ? '' : ' hidden') . '>' . $pt('visite', 'views') . '</span></span>';
        }
        $miniShown = $showMiniBadges && profile_card_shows($card, 'badges') ? (($isPremium || $miniAll) ? $miniPool : array_slice($miniPool, 0, 4)) : [];
        $pronounsInFacts = profile_card_slots($card, (string)$badgesPosition)['pronouns'] === 'facts' && profile_card_shows($card, 'facts');
        $cardParts = [
            'views' => $viewsHtml,
            'title' => $cosmHtml['title'],
            'bio' => profile_card_bio_part((string)($profile['bio'] ?? ''), $card),
            'facts' => profile_card_facts_html($card, $profileLang, $pronounsInFacts),
            'badges' => profile_card_badges_html($miniShown, $profileLang, false),
            'tags' => profile_card_tags_html(json_decode($profile['profile_tags_json'] ?? '[]', true)),
            'socials' => profile_card_socials_html($visibleSocials, (string)$socialsStyle, (int)($profile['is_premium'] ?? 0) === 1),
            'server' => $showDiscord && !empty($widgetData) ? profile_card_server_html($widgetData, $profileLang, $card['sv']) : '',
        ];
        ob_start();
        if ($hasMusic && $showAudioPlayer) {
            profile_render_audio_player([
                'title' => $musicTitle,
                'artist' => $musicArtist,
                'cover' => $musicCover,
                'src' => $musicUrl,
                'volume' => $audioDefaultVolume,
                'with_audio' => true,
            ]);
        } elseif ($isPreview) {
            // Nell'anteprima il player c'e' anche da nascosto: accendendo
            // l'interruttore compare subito.
            profile_render_audio_player([
                'title' => $hasMusic ? $musicTitle : '',
                'artist' => $hasMusic ? $musicArtist : '',
                'cover' => $musicCover,
                'volume' => $audioDefaultVolume,
                'hidden' => true,
            ]);
        }
        $cardParts['player'] = ob_get_clean();
        ob_start();
        ?>
        <?php if ($showDiscord && $discordId && profile_card_shows($card, 'discord')): ?>
            <?php
            // Dentro una funzione: il file usa nomi comuni ($data...) e senza
            // sovrascriveva quelli del profilo.
            $discordHtml = (static function (string $discordProfileId, string $discordLang, string $discordLook): string {
                ob_start();
                require __DIR__ . '/includes/discord_status.php';
                return trim((string)ob_get_clean());
            })((string)$discordId, $profileLang, $card['dc']);
            ?>
            <div class="profile-discord-left" data-part="discord" aria-label="<?php echo $pt('Attività su Discord', 'Discord activity'); ?>"<?php echo $discordHtml === '' ? ' hidden' : ''; ?>>
                <div class="discord-box" id="discordBox" data-look="<?php echo profile_h($card['dc']); ?>"><?php echo $discordHtml; ?></div>
            </div>
        <?php endif; ?>
        <?php
        $cardParts['discord'] = trim(ob_get_clean());
        $cardParts['meta'] = $hideMeta ? '' : 'meta'; // il suo HTML dipende da dove vanno le visite

        $cardThere = [];
        foreach ($cardParts as $cardPart => $cardHtml) {
            if ($cardHtml !== '' && profile_card_shows($card, $cardPart)) {
                $cardThere[$cardPart] = ['socials' => count($visibleSocials), 'badges' => count($miniShown)][$cardPart] ?? 1;
            }
        }
        $cardLayout = profile_card_layout($card, $cardThere, (string)$badgesPosition);
        // Solo quello che cambia rispetto alla card di base.
        $cardAttrs = ($card['av'] !== 'm' ? ' data-card-av="' . $card['av'] . '"' : '')
            . ($card['gap'] !== 'm' ? ' data-card-gap="' . $card['gap'] . '"' : '')
            . ($cardLayout['flip'] ? ' data-flip' : '')
            . ($cardLayout['bar'] ? ' data-bar' . ($cardLayout['beside'] !== '' ? '="beside"' : '') : '')
            . ($cardLayout['thought'] !== '' ? ' data-thought="left"' : '');

        // Fuori dalla colonna i social sono sempre icone.
        if (in_array('socials', [...$cardLayout['corners'], $cardLayout['side']], true)) {
            $cardParts['socials'] = profile_card_socials_html($visibleSocials, 'icons', (int)($profile['is_premium'] ?? 0) === 1);
        }
        ob_start();
        ?>
            <div class="profile-small-meta" data-part="meta">
                <?php if ($cardLayout['views'] === 'end') echo $viewsHtml, "\n"; ?>
                <?php if (!$hideMeta): ?>
                <?php if ($isOnline): ?>
                    <span class="bio-pill bio-pill--live bio-pill--status"><span class="bio-dot"></span>online</span>
                <?php elseif ($customStatus): ?>
                    <span class="bio-pill bio-pill--status"<?php if (in_array('meta', $cardLayout['corners'], true)) echo ' title="', profile_h($customStatus), '"'; ?>><?php echo profile_h($customStatus); ?></span>
                <?php else: ?>
                    <span class="bio-pill bio-pill--offline bio-pill--status"><span class="bio-dot"></span>offline</span>
                <?php endif; ?>
                <span title="<?php echo $pt('Iscrizione: ', 'Joined: ') . date('d/m/Y', strtotime($profile['data_creazione'])); ?>"><i class="fa-solid fa-calendar"></i><?php echo profile_h(profile_card_month($profile['data_creazione'], $profileLang)); ?></span>
                <?php if (!$isOnline && $lastSeen): ?><span title="<?php echo $pt('Ultimo accesso', 'Last seen'); ?>"><i class="fa-solid fa-clock"></i><?php echo profile_h(profile_card_ago($lastSeen, $profileLang)); ?></span><?php endif; ?>
                <?php endif; ?>
            </div>
        <?php $cardParts['meta'] = trim(ob_get_clean()); ?>
        <main class="bio-page profile-smart-page <?php echo (!$hasRightContent) ? 'profile-smart-page--single' : ''; ?> layout-<?php echo profile_h($layoutCss); ?>" id="bioPage">
            <div class="profile-smart-hero-wrapper">
                <section class="bio-hero bio-card profile-smart-hero js-tilt-card js-reveal<?php echo $cosmHtml['heroClass'], $card['cover'] !== '' ? ' has-cover' : ''; ?>" aria-label="<?php echo $pt('Profilo', 'Profile'); ?>" data-card-format="<?php echo $card['format']; ?>" data-card-socials="<?php echo $card['socials']; ?>" data-card-badges="<?php echo $card['badges']; ?>" data-cover-height="<?php echo $card['cover_h']; ?>" data-card-order="<?php echo implode(',', profile_card_order($card, (string)$badgesPosition)); ?>" <?php echo $tiltAttrs; ?><?php echo $cosmHtml['heroAttrs'], $cardAttrs; ?>>
<?php echo $cosmHtml['heroLayer']; ?>
                    <?php echo profile_card_cover_html($card), "\n"; ?>
                    <?php if ($cardLayout['views'] === 'auto'): ?>
                    <div class="profile-hero-actions-top">
                        <?php echo $viewsHtml, "\n"; ?>
                    </div>
                    <?php endif; ?>
                    <?php echo profile_card_corners_html($cardLayout['corners'], $cardParts, $card['thought']), "\n"; ?>

                    <div class="bio-avatar-wrap profile-smart-avatar<?php echo (!$isOwnProfile) ? ' user-card-trigger' : ''; ?><?php echo $cosmHtml['wrapClass']; ?>" data-ring="<?php echo profile_h($avatarRingStyle); ?>"
                        <?php echo (!$isOwnProfile) ? 'data-user-id="' . (int)$profile['id'] . '" data-username="' . profile_h($profile['username']) . '" style="cursor: pointer; --profile-ring: ' . profile_h($avatarRingColor) . ';"' : 'style="--profile-ring: ' . profile_h($avatarRingColor) . ';"'; ?>>
                        <div class="bio-avatar-ring" aria-hidden="true"><?php /* con la cornice dello Shop l'anello non si disegna, nemmeno i suoi strati */ echo $cosmHtml['frame'] === '' ? profile_ring_inner_html() : ''; ?></div>
                        <img class="bio-avatar" src="<?php echo profile_h(profile_avatar_url($profile, 256)); ?>" alt="Avatar di <?php echo profile_h($profile['username']); ?>" loading="eager" data-richpresence-pfp<?php echo (int)($profile['discord_use_avatar'] ?? 0) === 1 && !empty($profile['discord_id']) ? ' data-live-discord-avatar data-discord-id="' . profile_h($profile['discord_id']) . '" data-avatar-size="256"' : ''; ?>><?php echo $cosmHtml['frame'], "\n"; ?>
                        <?php echo profile_card_thought_html($card, profile_card_strip_style([$cardLayout['beside']], $cardParts)), "\n"; ?>
                    </div>

                    <?php
                    // Di fianco: alla foto nel formato a sinistra, al nome in quello affiancato.
                    $cardSide = $cardLayout['side'] !== '' ? '<div class="pc-side">' . $cardParts[$cardLayout['side']] . '</div>' : '';
                    $sideInName = $cardSide !== '' && $card['format'] === 'wide';
                    if (!$sideInName) echo $cardSide;
                    ?>
                    <div class="bio-name-block profile-smart-name<?php echo $sideInName ? ' has-side' : ''; ?>">
                        <?php if ($sideInName): // quanto spazio vuole il nome: se non c'e', il pezzo di fianco va sotto ?>
                        <div class="pc-names" style="--need: <?php echo max(mb_strlen($displayName, 'UTF-8') * 0.72, (mb_strlen($profile['username'] . ($pronounsInFacts ? '' : $card['pronouns']), 'UTF-8') + 1) * 0.6); ?>rem">
                        <?php endif; ?>
                        <div class="profile-name-row">
                            <h1 class="profile-display-name cn-name<?php echo mb_strlen($displayName, 'UTF-8') > 11 ? ' is-long' : ''; ?>"
                                <?php // Un nome lungo si rimpicciolisce quanto basta per stare su una riga (profile-card.css). ?>
                                <?php echo profile_name_style_attributes($nameStyle, ['--name-len' => mb_strlen($displayName, 'UTF-8')]); ?>
                                data-text="<?php echo profile_h($displayName); ?>">
                                <?php echo !empty($cosm['n']) ? cosm_html_name($displayName, $cosm['n']) : profile_format_name($displayName, $nameStyle); ?>
                            </h1><?php echo $cosmHtml['nameBadges'], "\n"; ?>
                            <?php if ($cardLayout['name'] !== '') echo $cardLayout['name'] === 'badges' ? profile_card_badges_html($miniShown, $profileLang, true) : $cardParts[$cardLayout['name']], "\n"; ?>
                        </div>
                        <p class="bio-username">@<?php echo profile_h($profile['username']); ?><?php if ($card['pronouns'] !== '' && !$pronounsInFacts): ?><span class="profile-pronouns"><?php echo profile_h($card['pronouns']); ?></span><?php endif; ?></p><?php if (($cardLayout['under'][0] ?? '') === 'title') echo $cardParts[array_shift($cardLayout['under'])]; echo "\n"; ?>
                        <?php if ($cardLayout['under']): ?><div class="pc-under"><?php foreach ($cardLayout['under'] as $cardPart) echo $cardParts[$cardPart]; ?></div><?php endif; ?>
                        <?php if ($sideInName) echo '</div>', $cardSide, "\n"; ?>
                    </div>

                    <?php echo profile_card_rows_html($cardLayout['rows'], $cardParts, $card); ?>
                    <?php if (!$hasAnyPublicContent && $isOwnProfile && !isset($_GET['preview_mode'])): ?>
                        <div class="profile-owner-nudge">
                            <i class="fa-solid fa-plus"></i>
                            <span><?php echo $pt('Aggiungi link, badge o contenuti per completare il profilo.', 'Add links, badges, or content to fill out the bio.'); ?></span>
                            <a href="<?php echo htmlspecialchars(cripsum_editor_url($lang), ENT_QUOTES, 'UTF-8'); ?>"><?php echo $pt('Modifica', 'Edit'); ?></a>
                        </div>
                    <?php endif; ?>

                    <?php $hasClickToEnter = $profile && profile_flag($profile, 'profile_click_to_enter', false); ?>
                    <?php if ($hasMusic && !$showAudioPlayer): ?>
                        <audio
                            id="profileAudio"
                            class="profile-hidden-audio"
                            preload="auto"
                            <?php if (!$hasClickToEnter): ?>autoplay<?php endif; ?>
                            loop
                            data-autoplay="1"
                            data-default-volume="<?php echo $audioDefaultVolume; ?>"
                            src="<?php echo profile_h($musicUrl); ?>"></audio>
                    <?php elseif (!$hasMusic && $isPreview): ?>
                        <audio id="profileAudio" preload="metadata"></audio>
                    <?php endif; ?>

                        <script>
                            (() => {
                                const audio = document.getElementById('profileAudio');
                                if (audio) {
                                    const profileUrl = document.body.dataset.profileUrl || window.location.pathname || 'global';
                                    const volumeKey = 'cripsum.profile.audioVolume.' + profileUrl;
                                    const defaultVolume = <?php echo $audioDefaultVolume; ?>;
                                    const savedVolume = localStorage.getItem(volumeKey) !== null ?
                                        Number(localStorage.getItem(volumeKey)) :
                                        defaultVolume;
                                    audio.volume = Math.min(Math.max(savedVolume, 0), 1);
                                }
                            })();
                        </script>

                </section>
            </div>

            <?php if ($hasRightContent): ?>
                <section class="bio-content profile-smart-content <?php echo $layoutCss === 'center-split' ? 'profile-smart-content--split' : ''; ?>" aria-label="<?php echo $pt('Contenuti del profilo', 'Profile content'); ?>">
                    <?php
                    $sectionsCtx = profile_sections_context($profile, $profileLang, $tiltAttrs, $cosmHtml, $style, $profileFont);
                    $sectionsHtml = [
                        'links' => profile_section_links($visibleLinks, $sectionsCtx),
                        'embeds' => profile_section_embeds($embeds, $sectionsCtx),
                        'stats' => profile_section_stats($stats, $sectionsCtx),
                        'projects' => profile_section_projects($visibleProjects, $sectionsCtx),
                        'blocks' => profile_section_blocks($visibleBlocks, $sectionsCtx),
                        'contents' => profile_section_contents($visibleContents, $sectionsCtx),
                        'characters' => profile_section_characters($visibleCharacters, $sectionsCtx),
                        'badges' => profile_section_badges($showBadgesSection ? $visibleBadges : [], $sectionsCtx),
                        'activity' => profile_section_activity($visibleActivity, $sectionsCtx),
                    ];
                    foreach (PROFILE_FAVORITE_KINDS as $favSection => $favKind) {
                        $sectionsHtml[$favSection] = profile_section_favorites($favKind, $visibleFavorites[$favKind], $sectionsCtx);
                    }

                    $sectionsOrderRaw = $profile['profile_sections_order'] ?? 'links,embeds,stats,projects,blocks,contents,fav_games,fav_watch,fav_music,fav_read,characters,badges,activity';
                    $sectionsOrder = explode(',', $sectionsOrderRaw);
                    $allowedSectionsList = ['links', 'embeds', 'stats', 'projects', 'blocks', 'contents', 'fav_games', 'fav_watch', 'fav_music', 'fav_read', 'characters', 'badges', 'activity'];

                    $orderedSectionsHtml = [];

                    foreach ($sectionsOrder as $secKey) {
                        $secKey = trim($secKey);
                        if (isset($sectionsHtml[$secKey])) {
                            if (trim($sectionsHtml[$secKey]) !== '') {
                                $orderedSectionsHtml[$secKey] = $sectionsHtml[$secKey];
                            }
                            unset($sectionsHtml[$secKey]);
                        }
                    }

                    foreach ($allowedSectionsList as $secKey) {
                        if (isset($sectionsHtml[$secKey]) && trim($sectionsHtml[$secKey]) !== '') {
                            $orderedSectionsHtml[$secKey] = $sectionsHtml[$secKey];
                        }
                    }

                    if ($layoutCss === 'center-split') {
                        foreach (profile_sections_split($orderedSectionsHtml, $sectionsCtx['config']) as $splitSide => $splitSections) {
                            // Vuota resta vuota davvero: il CSS la riconosce con :empty.
                            echo '<div class="profile-split-column profile-split-column--' . $splitSide . '">';
                            foreach ($splitSections as $sectionIndex => $sectionHtml) {
                                echo '<div class="profile-split-item" style="--profile-split-order: ' . (int)$sectionIndex . ';">' . $sectionHtml . '</div>';
                            }
                            echo '</div>';
                        }
                    } else {
                        foreach ($orderedSectionsHtml as $sectionHtml) {
                            echo $sectionHtml;
                        }
                    }
                    ?>
                </section>
            <?php endif; ?>
        </main>

    <div class="bio-toast" id="bioToast" role="status" aria-live="polite"></div>

    <?php if ($hasMusic): ?>
        <div class="profile-floating-audio-btn-container position-<?php echo profile_h($audioBtnPosition); ?>"
            style="position: fixed !important; z-index: 999999 !important; display: <?php echo (!$showAudioPlayer && ($showAudioBtn || ($bgUseVideoAudio && $isBgVideo))) ? 'flex' : 'none'; ?> !important; align-items: center !important; flex-direction: <?php echo (strpos($audioBtnPosition, 'left') !== false) ? 'row' : 'row-reverse'; ?> !important; <?php
                                                                                                                                                                                                                                                                                                                                                                if ($audioBtnPosition === 'top-left') echo 'top: 24px !important; left: 24px !important;';
                                                                                                                                                                                                                                                                                                                                                                elseif ($audioBtnPosition === 'top-right') echo 'top: 24px !important; right: 24px !important;';
                                                                                                                                                                                                                                                                                                                                                                elseif ($audioBtnPosition === 'bottom-left') echo 'bottom: 24px !important; left: 24px !important;';
                                                                                                                                                                                                                                                                                                                                                                else echo 'bottom: 24px !important; right: 24px !important;'; // bottom-right
                                                                                                                                                                                                                                                                                                                                                                ?>"
            data-floating-audio
            data-default-volume="<?php echo $audioDefaultVolume; ?>"
            data-show-audio-btn="<?php echo $showAudioBtn ? '1' : '0'; ?>"
            data-bg-use-video-audio="<?php echo $bgUseVideoAudio ? '1' : '0'; ?>">
            <button class="profile-floating-audio-btn" type="button" aria-label="<?php echo $pt('Attiva o disattiva l\'audio', 'Turn sound on or off'); ?>">
                <i class="fa-solid fa-volume-high"></i>
            </button>
            <div class="profile-floating-audio-slider-wrap">
                <input type="range" class="profile-floating-audio-slider" min="0" max="1" step="0.01" value="<?php echo $audioDefaultVolume; ?>" aria-label="Volume">
            </div>
        </div>
    <?php endif; ?>
    <?php include __DIR__ . '/includes/profile_menu/menu.php'; ?>
    <?php if (isset($_GET['preview_mode'])): /* Senza defer: prende una copia della pagina prima che gli altri script la tocchino. */ ?>
        <script src="<?php echo profile_h(cripsum_asset('/assets/js/profile-live.js')); ?>"></script>
        <script src="<?php echo profile_h(cripsum_asset('/assets/js/profile-pick.js')); ?>" defer></script>
    <?php endif; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <?php if (isset($_GET['preview_mode'])): ?>
        <script>
            // Restores the scroll offset captured before a refresh so reloading
            // the preview does not throw the user back to the top. The preview
            // stylesheet can move scrolling onto <body>, so both are handled.
            function previewScrollTop() {
                return window.scrollY
                    || document.documentElement.scrollTop
                    || document.body.scrollTop
                    || 0;
            }

            (function restorePreviewScroll() {
                let stored = null;
                try {
                    stored = sessionStorage.getItem('cripsum.preview.scroll');
                    sessionStorage.removeItem('cripsum.preview.scroll');
                } catch (_) {}
                const offset = Number(stored);
                if (!stored || !Number.isFinite(offset) || offset <= 0) return;
                const apply = () => {
                    window.scrollTo(0, offset);
                    document.documentElement.scrollTop = offset;
                    document.body.scrollTop = offset;
                };
                window.addEventListener('load', () => {
                    apply();
                    window.setTimeout(apply, 60);
                    window.setTimeout(apply, 240);
                });
            })();

            // The editor refreshes this page whenever a setting changes, so the
            // "click to enter" gate is only shown once per preview session.
            (function previewClickToEnter() {
                const KEY = 'cripsum.preview.entered';
                const dismiss = () => {
                    const overlay = document.getElementById('clickToEnterOverlay');
                    if (overlay) overlay.remove();
                    document.documentElement.classList.remove('click-to-enter-active');
                    document.body.classList.remove('click-to-enter-active');
                };

                let entered = false;
                try { entered = sessionStorage.getItem(KEY) === '1'; } catch (_) {}
                if (entered) dismiss();

                document.addEventListener('click', (event) => {
                    if (event.target && event.target.closest && event.target.closest('#clickToEnterOverlay')) {
                        try { sessionStorage.setItem(KEY, '1'); } catch (_) {}
                    }
                }, true);
            })();

            // Percent-encodes everything that could terminate the CSS string a
            // URL is dropped into, mirroring profile_css_url_value() in PHP.
            function previewCssUrl(value) {
                const url = String(value || '').trim();
                if (url === '') return '';
                if (/[\x00-\x20\x7F"'\\<>`]/.test(url)) return '';
                if (!/^https?:\/\//i.test(url) && !url.startsWith('/uploads/profile_media/')) return '';
                if (url.includes('..')) return '';
                return url.replace(/[()]/g, (ch) => (ch === '(' ? '%28' : '%29'));
            }

            /*
             * Anteprima dell'editor. L'editor manda tutti i valori del form a
             * ogni modifica ({type: 'cripsum:settings'}); qui si applica subito
             * cio' che non richiede di ridisegnare la pagina. Il resto arriva
             * con il ricaricamento dalla bozza ({type: 'cripsum:reload'}).
             */
            (function previewBridge() {
                const body = document.body;
                const $ = (selector) => document.querySelector(selector);
                const $$ = (selector) => Array.from(document.querySelectorAll(selector));
                const loadedFonts = new Set();
                let lastEffect = body.dataset.profileEffect || 'none';

                let lastCursor = body.dataset.cursorEffect || 'none';

                /*
                 * Link e riserva di ogni font, dal catalogo PHP. Prima il link
                 * veniva costruito dal solo nome della famiglia: l'anteprima
                 * caricava un unico spessore e i font del repository (Minecraft,
                 * Gang of Three) finivano lo stesso su Google Fonts.
                 */
                const FONTS = <?php echo json_encode(array_map(
                    static fn(string $family): array => [
                        'href' => profile_font_stylesheet_url($family),
                        'family' => profile_font_css_family($family),
                    ],
                    array_combine(array_keys(profile_font_catalog()), array_keys(profile_font_catalog()))
                ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;

                const loadFont = (family) => {
                    const entry = FONTS[family];
                    if (!entry || !entry.href || loadedFonts.has(family)) return;
                    loadedFonts.add(family);
                    const link = document.createElement('link');
                    link.rel = 'stylesheet';
                    link.href = entry.href;
                    document.head.appendChild(link);
                };

                const on = (s, name) => s[name] === '1';

                const applyName = (s) => {
                    const nameEl = $('.profile-display-name');
                    if (!nameEl || !window.CripsumProfileStyle) return;
                    const style = window.CripsumProfileStyle.nameStyle({
                        color: s.profile_name_color,
                        effect: s.profile_name_effect,
                        grad_color1: s.profile_name_grad_color1,
                        grad_color2: s.profile_name_grad_color2,
                        grad_angle: s.profile_name_grad_angle,
                        glow_color: s.profile_name_glow_color,
                        glitch_color1: s.profile_name_glitch_color1,
                        glitch_color2: s.profile_name_glitch_color2,
                        sparkle_color: s.profile_name_sparkle_color,
                    }, s.profile_text_color, s.profile_theme);

                    nameEl.style.setProperty('--name-color', style.color);
                    nameEl.style.setProperty('--name-grad-1', style.grad_color1);
                    nameEl.style.setProperty('--name-grad-2', style.grad_color2);
                    nameEl.style.setProperty('--name-angle', style.grad_angle + 'deg');
                    nameEl.style.setProperty('--name-glow-color', style.glow_color);
                    [['--name-glitch-1', style.glitch_color1], ['--name-glitch-2', style.glitch_color2], ['--name-sparkle-color', style.sparkle_color]].forEach(([name, value]) => {
                        if (value) nameEl.style.setProperty(name, value);
                        else nameEl.style.removeProperty(name);
                    });

                    // Con "usa il nome di Discord" il nome resta quello di Discord.
                    const text = on(s, 'discord_use_display_name')
                        ? (nameEl.dataset.text || nameEl.textContent)
                        : (String(s.display_name || '').trim() || String(s.username || '').trim() || nameEl.dataset.text || '');
                    // Lettere e particelle degli effetti: assets/js/profile-name-effects.js
                    window.CripsumNameEffects?.apply(nameEl, style.effect, { text });
                    const length = Array.from(text).length;
                    nameEl.style.setProperty('--name-len', length);
                    nameEl.classList.toggle('is-long', length > 11);
                };

                // assets/js/profile-card.js: gli stessi pezzi che disegna il PHP.
                const applyTexts = (s) => {
                    const card = window.CripsumProfileCard;
                    if (!card) return;
                    const off = String(s.card_off || '').split(',');
                    const text = (value, part) => (value === undefined ? undefined : off.includes(part) ? '' : String(value).trim());
                    if (s.username !== undefined) card.setUsername(String(s.username).trim() || 'username', text(s.card_pronouns, 'pronouns'));
                    if (s.bio !== undefined) card.setBio(off.includes('bio') ? '' : s.bio, s.card_bio || 'still');
                    card.setThought(text(s.card_thought, 'thought'));
                };

                const applyViews = (s) => {
                    const pill = $('[data-views-pill]');
                    if (!pill) return;
                    pill.classList.toggle('bio-pill--bare', !on(s, 'profile_views_pill'));
                    const label = pill.querySelector('.profile-views-label');
                    if (label) label.hidden = !on(s, 'profile_views_label');
                };

                // Formato, altezza della copertina e colori dei social: tre attributi.
                const applyCard = (s) => {
                    const hero = $('.bio-hero');
                    if (!hero || s.card_format === undefined) return;
                    hero.dataset.cardFormat = s.card_format;
                    hero.dataset.coverHeight = s.card_cover_h || 'mid';
                    const cover = hero.querySelector('.profile-cover img');
                    if (cover) {
                        const [x, y, zoom] = String(s.card_cover_pos || '50,50,1').split(',');
                        cover.style.cssText = `--cx: ${x}%; --cy: ${y}%; --cz: ${zoom}`;
                    }
                    hero.dataset.cardSocials = s.card_socials || 'theme';
                    hero.dataset.cardBadges = s.card_badges || 'strip';
                    // Come in PHP: c'e' solo quello che cambia rispetto alla card di base.
                    ['av', 'gap'].forEach((key) => hero.toggleAttribute(`data-card-${key}`, false));
                    if (['s', 'l'].includes(s.card_av)) hero.dataset.cardAv = s.card_av;
                    if (['s', 'l'].includes(s.card_gap)) hero.dataset.cardGap = s.card_gap;
                    window.CripsumProfileCard?.arrange(s.card_order, s.card_off);
                };

                const applyRing = (s) => {
                    const wrap = $('.bio-avatar-wrap');
                    if (!wrap) return;
                    const styles = window.CripsumProfileStyle;
                    if (!styles) return;
                    wrap.dataset.ring = styles.ringStyle(s.avatar_ring_style, s.avatar_ring_style !== 'none');
                    if (s.avatar_ring_color) {
                        wrap.style.setProperty('--profile-ring', s.avatar_ring_color);
                        body.style.setProperty('--profile-ring', s.avatar_ring_color);
                    }
                    let ring = wrap.querySelector('.bio-avatar-ring');
                    if (!ring) {
                        ring = document.createElement('div');
                        ring.className = 'bio-avatar-ring';
                        ring.setAttribute('aria-hidden', 'true');
                        wrap.prepend(ring);
                    }
                    if (!ring.querySelector('.ring-layer')) ring.innerHTML = styles.RING_INNER_HTML;
                    body.dataset.avatarBorder = on(s, 'profile_avatar_border') ? '1' : '0';
                };

                // Effetto e immagine del cursore si riavviano solo quando cambiano:
                // l'editor manda tutti i valori a ogni tasto premuto.
                let lastCursorConfig = body.dataset.cursorConfig || '';
                const applyCursor = (s, premium) => {
                    const effect = premium ? (s.profile_cursor_effect || 'none') : 'none';
                    if (effect !== lastCursor) {
                        lastCursor = effect;
                        body.dataset.cursorEffect = effect;
                        window.initCursorEffects?.();
                    }

                    const slot = (url, hotspot) => {
                        const clean = premium ? previewCssUrl(url) : '';
                        if (!clean) return null;
                        const [x, y] = String(hotspot || '').split(',').map(Number);
                        return { url: clean, x: Number.isFinite(x) ? x : 0, y: Number.isFinite(y) ? y : 0 };
                    };
                    const base = slot(s.profile_cursor_custom_url, s.profile_cursor_hotspot);
                    const hover = slot(s.profile_cursor_custom_hover_url, s.profile_cursor_hover_hotspot);
                    const config = base || hover ? JSON.stringify({ size: Number(s.profile_cursor_size) || 32, base, hover }) : '';
                    if (config !== lastCursorConfig) {
                        lastCursorConfig = config;
                        if (config) body.dataset.cursorConfig = config;
                        else delete body.dataset.cursorConfig;
                        window.initCustomCursorImage?.();
                    }
                };

                const applyTilt = (s) => {
                    const enabled = s.tilt_enabled === '0' ? '0' : '1';
                    $$('.js-tilt-card').forEach((card) => {
                        card.dataset.tiltEnabled = enabled;
                        if (s.tilt_max !== undefined) card.dataset.tiltMax = s.tilt_max;
                        if (s.tilt_glare !== undefined) card.dataset.tiltGlare = s.tilt_glare;
                        if (s.tilt_zoom !== undefined) card.dataset.tiltZoom = s.tilt_zoom;
                        if (s.tilt_speed !== undefined) card.dataset.tiltSpeed = s.tilt_speed;
                        if (enabled === '0') card.style.transform = 'none';
                    });
                };

                const applyAudio = (s, premium) => {
                    body.dataset.musicTheme = premium ? (s.profile_music_theme || 'default') : 'default';
                    const player = $('[data-audio-player]');
                    const showPlayer = on(s, 'profile_show_audio_player');
                    const audio = document.getElementById('profileAudio');
                    const hasMusic = !!(audio && (audio.getAttribute('src') || audio.currentSrc));
                    if (player) player.style.display = hasMusic && showPlayer ? '' : 'none';

                    window.CripsumPlayer?.paint({
                        title: String(s.profile_music_title || '').trim(),
                        artist: String(s.profile_music_artist || '').trim(),
                        cover: premium ? String(s.profile_music_cover || '').trim() : '',
                    });

                    const floating = $('[data-floating-audio]');
                    if (floating) {
                        const position = String(s.profile_audio_btn_position || 'bottom-right');
                        const show = !showPlayer && (on(s, 'profile_show_audio_btn') || on(s, 'profile_bg_use_video_audio'));
                        floating.className = 'profile-floating-audio-btn-container position-' + position;
                        floating.style.setProperty('display', show ? 'flex' : 'none', 'important');
                        floating.style.setProperty('top', position.startsWith('top') ? '24px' : 'auto', 'important');
                        floating.style.setProperty('bottom', position.startsWith('bottom') ? '24px' : 'auto', 'important');
                        floating.style.setProperty('left', position.includes('left') ? '24px' : 'auto', 'important');
                        floating.style.setProperty('right', position.includes('right') ? '24px' : 'auto', 'important');
                        floating.style.setProperty('flex-direction', position.includes('left') ? 'row' : 'row-reverse', 'important');
                    }
                    if (audio && s.profile_audio_default_volume !== undefined) {
                        const volume = Math.max(0, Math.min(1, Number(s.profile_audio_default_volume)));
                        if (Number.isFinite(volume)) audio.volume = volume;
                    }
                };

                const applySettings = (s, premium) => {
                    if (window.CripsumProfileStyle) window.CripsumProfileStyle.apply(body, s);
                    if (s.profile_font && FONTS[s.profile_font]) {
                        loadFont(s.profile_font);
                        body.style.setProperty('--profile-font', FONTS[s.profile_font].family, 'important');
                        body.style.setProperty('--pf-strong', s.profile_font === 'Poppins' ? "'Bandiere', 'Poppins Sezioni', 'Poppins', sans-serif" : FONTS[s.profile_font].family);
                    }

                    const effect = s.profile_effect || 'none';
                    body.dataset.bgGrain = premium && effect === 'bg_grain' ? '1' : '0';
                    if (effect !== lastEffect) {
                        body.dataset.profileEffect = effect;
                        lastEffect = effect;
                        $$('.profile-effects-layer .profile-effect-dot').forEach((dot) => dot.remove());
                        window.initProfileEffects?.();
                    }

                    applyName(s);
                    applyTexts(s);
                    applyViews(s);
                    applyCard(s);
                    applyRing(s);
                    applyCursor(s, premium);
                    applyTilt(s);
                    applyAudio(s, premium);
                };

                const applyMedia = (message) => {
                    if (message.kind === 'avatar') {
                        const avatar = $('.bio-avatar');
                        if (avatar) avatar.src = message.url;
                    } else if (message.kind === 'background') {
                        const background = $('.bio-background');
                        if (!background) return;
                        background.querySelectorAll('.bio-background__media, video').forEach((node) => node.remove());
                        let media;
                        if (String(message.fileType).startsWith('video/')) {
                            media = document.createElement('video');
                            Object.assign(media, { autoplay: true, muted: true, loop: true, playsInline: true, src: message.url });
                        } else {
                            media = document.createElement('img');
                            media.src = message.url;
                            media.alt = '';
                        }
                        media.className = 'bio-background__media';
                        background.prepend(media);
                        // Il glass rain legge lo sfondo: con quello nuovo va riavviato.
                        if (body.dataset.profileEffect === 'glass_rain') window.initProfileEffects?.();
                    } else if (message.kind === 'music') {
                        const audio = document.getElementById('profileAudio');
                        if (audio && audio.getAttribute('src') !== message.url) {
                            audio.src = message.url;
                            audio.load();
                        }
                        const player = $('[data-audio-player]');
                        if (player && body.dataset.previewShowPlayer !== '0') player.style.removeProperty('display');
                    }
                };

                const reloadPage = () => {
                    try {
                        sessionStorage.setItem('cripsum.preview.scroll', String(previewScrollTop()));
                    } catch (_) {}
                    window.location.reload();
                };

                const focusSection = (section) => {
                    const el = $(`[data-section-type="${CSS.escape(String(section || ''))}"]`);
                    if (!el || el.offsetParent === null) return;
                    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    el.classList.remove('profile-preview-flash');
                    void el.offsetWidth;
                    el.classList.add('profile-preview-flash');
                };

                // La schermata d'ingresso com'e' per chi arriva, senza ricaricare la pagina.
                const showEnter = (text) => {
                    document.getElementById('clickToEnterOverlay')?.remove();
                    const overlay = document.createElement('div');
                    overlay.id = 'clickToEnterOverlay';
                    overlay.className = 'click-to-enter-overlay';
                    overlay.innerHTML = '<div class="click-to-enter-content"><button type="button" class="click-to-enter-btn"></button></div>';
                    overlay.querySelector('button').textContent = String(text || '').slice(0, 80);
                    const active = (on) => [document.documentElement, document.body].forEach((el) => el.classList.toggle('click-to-enter-active', on));
                    overlay.addEventListener('click', () => {
                        active(false);
                        overlay.classList.add('is-hidden');
                        setTimeout(() => overlay.remove(), 700);
                    }, { once: true });
                    document.body.append(overlay);
                    active(true);
                };

                window.addEventListener('message', (event) => {
                    // L'editor ospita questa pagina in un iframe della stessa
                    // origine; tutto il resto viene ignorato.
                    if (event.origin !== window.location.origin || !event.data || typeof event.data !== 'object') return;
                    const message = event.data;
                    if (message.type === 'cripsum:settings' && message.settings) {
                        body.dataset.previewShowPlayer = message.settings.profile_show_audio_player === '1' ? '1' : '0';
                        applySettings(message.settings, !!message.premium && body.dataset.previewPremium === '1');
                    } else if (message.type === 'cripsum:media') {
                        applyMedia(message);
                    } else if (message.type === 'cripsum:enter') {
                        showEnter(message.text);
                    } else if (message.type === 'cripsum:focus') {
                        focusSection(message.section);
                    } else if (message.type === 'cripsum:refresh') {
                        // Cambiano solo i pezzi diversi: musica, video ed effetti non ripartono.
                        const live = window.CripsumProfileLive;
                        (live ? live.refresh({ saved: !!message.saved }) : Promise.resolve(false)).then((ok) => {
                            if (ok === null) return; // superato da una richiesta piu' nuova
                            if (ok) event.source.postMessage({ type: 'cripsum:refreshed' }, event.origin);
                            else reloadPage();
                        });
                    } else if (message.type === 'cripsum:reload') {
                        reloadPage();
                    }
                });
            })();
        </script>
    <?php endif; ?>
    <?php if ($viewTicket !== ''): ?>
        <script src="<?php echo profile_h(cripsum_asset('/assets/js/profile-views.js')); ?>" data-profile="<?php echo (int)$profile['id']; ?>" data-ticket="<?php echo profile_h($viewTicket); ?>" defer></script>
    <?php endif; ?>
    <script src="/assets/chat/kit.js?v=<?php echo @filemtime(__DIR__ . '/assets/chat/kit.js') ?: 1; ?>" defer></script>
    <script src="/assets/social/user-card.js?v=<?php echo @filemtime(__DIR__ . '/assets/social/user-card.js') ?: 1; ?>" defer></script>
</body>

</html>
