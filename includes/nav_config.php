<?php

/**
 * Sorgente unica del menu di navigazione.
 *
 * Prima di questo file il markup della navbar era duplicato in navbar.php,
 * navbar-bio.php, navbar-lootbox.php e navbar-goonland.php: aggiungere una
 * voce voleva dire ricordarsi di toccare quattro file. Qui il menu e' un
 * array, il rendering sta in nav_render.php e le quattro navbar restano come
 * wrapper che passano un `variant` diverso.
 */

if (!function_exists('nav_lang')) {

    /**
     * Lingua corrente dedotta dal primo segmento della URI.
     */
    function nav_lang(?string $uri = null): string
    {
        $uri  = $uri ?? ($_SERVER['REQUEST_URI'] ?? '/');
        $lang = explode('/', trim($uri, '/'))[0] ?? '';

        if (in_array($lang, ['it', 'en'], true)) {
            return $lang;
        }

        // Pagine senza lingua nell'URL (i profili /u/nome): quella che
        // l'utente stava usando, ricordata da session_init.php.
        return function_exists('cripsum_preferred_lang') ? cripsum_preferred_lang() : 'it';
    }

    /**
     * Stringhe della navbar. E' un superset delle chiavi che usavano le
     * vecchie navbar: le pagine che leggono $t dopo l'include continuano a
     * trovare quello che si aspettano.
     */
    function nav_translations(string $lang): array
    {
        $strings = [
            'it' => [
                'memes'          => 'Memes',
                'top_rimasti'    => 'Top rimasti',
                'games'          => 'Giochi',
                'duels'          => 'Duelli',
                'shop'           => 'Shop',
                'store'          => 'Negozio',
                'gacha_shop'     => 'Shop Godos',
                'other'          => 'Altro',
                'leaderboard'    => 'Classifica',
                'donations'      => 'Donazioni',
                'about'          => 'Chi siamo',
                'esports'        => 'Team OHPY',
                'login'          => 'Accedi',
                'register'       => 'Registrati',
                'my_profile'     => 'Il mio profilo',
                'bio_page'       => 'La tua pagina',
                'settings'       => 'Impostazioni',
                'inventory'      => 'Inventario',
                'global_chat'    => 'Chat Globale',
                'admin_panel'    => 'Pannello Admin',
                'search_ph'      => 'Cerca utente...',
                'search_lbl'     => 'Cerca utente',
                'search_clear'   => 'Cancella ricerca',
                'no_results'     => 'Nessun utente trovato',
                'searching'      => 'Ricerca in corso...',
                'search_err'     => 'Errore nella ricerca, riprova',
                'user_badge'     => 'Utente',
                'my_profile_alt' => 'Profilo',
                'missions'       => 'Missioni',
                'private_chat'   => 'Chat Privata',
                'rewind'         => 'Il tuo Rewind',
                'rewind_premium' => 'Funzione Premium',
                'rewind_new'     => 'Nuovo',
                'friends'        => 'Amici',
                'achievements'   => 'Achievements',
                'sec_play'       => 'Gioco',
                'sec_social'     => 'Social',
                'sec_restricted' => 'Riservato',
                'account_menu'   => 'Menu account',
                'close'          => 'Chiudi',
                'missions_ready' => 'ricompense da riscuotere',
                'achv_new'       => 'Nuovi achievement sbloccati',
                'has_news'       => 'Ci sono novità nel menu account',
                'streak_tip'     => ['%d giorno di fila', '%d giorni di fila'],
                'inbox'          => 'Notifiche',
                'inbox_unread'   => 'novità da vedere',
                'inbox_empty'    => 'Notifiche e posta',
                'bell_inbox'     => 'Apri la posta',
                'bell_alerts'    => 'Avvisi',
                'lang_switch'    => 'Passa a',
                'search_hint'    => 'Premi / per cercare',
                'logout'         => 'Logout',
                'back_cripsum'   => 'Torna su Cripsum',
                'home_page'      => 'Home page',
                'goon_gen'       => 'Goon Generator',
                'waifu_quiz'     => 'Waifu Quiz',
                'smash_pass'     => 'Smash or Pass',
                'coming_soon'    => 'Coming soon',
                'open_nav'       => 'Apri il menu',
            ],
            'en' => [
                'memes'          => 'Memes',
                'top_rimasti'    => 'Top braindeads',
                'games'          => 'Games',
                'duels'          => 'Duels',
                'shop'           => 'Shop',
                'store'          => 'Store',
                'gacha_shop'     => 'Godos Shop',
                'other'          => 'More',
                'leaderboard'    => 'Leaderboard',
                'donations'      => 'Donate',
                'about'          => 'About us',
                'esports'        => 'Team OHPY',
                'login'          => 'Log in',
                'register'       => 'Sign up',
                'my_profile'     => 'My profile',
                'bio_page'       => 'Your page',
                'settings'       => 'Settings',
                'inventory'      => 'Inventory',
                'global_chat'    => 'Global Chat',
                'admin_panel'    => 'Admin Panel',
                'search_ph'      => 'Search user...',
                'search_lbl'     => 'Search user',
                'search_clear'   => 'Clear search',
                'no_results'     => 'No users found',
                'searching'      => 'Searching...',
                'search_err'     => 'Search error, try again',
                'user_badge'     => 'User',
                'my_profile_alt' => 'Profile',
                'missions'       => 'Missions',
                'private_chat'   => 'Private Chat',
                'rewind'         => 'Your Rewind',
                'rewind_premium' => 'Premium feature',
                'rewind_new'     => 'New',
                'friends'        => 'Friends',
                'achievements'   => 'Achievements',
                'sec_play'       => 'Play',
                'sec_social'     => 'Social',
                'sec_restricted' => 'Restricted',
                'account_menu'   => 'Account menu',
                'close'          => 'Close',
                'missions_ready' => 'rewards to claim',
                'achv_new'       => 'New achievements unlocked',
                'has_news'       => 'You have news in the account menu',
                'streak_tip'     => ['%d day in a row', '%d days in a row'],
                'inbox'          => 'Notifications',
                'inbox_unread'   => 'new things to see',
                'inbox_empty'    => 'Notifications and inbox',
                'bell_inbox'     => 'Open the inbox',
                'bell_alerts'    => 'Alerts',
                'lang_switch'    => 'Switch to',
                'search_hint'    => 'Press / to search',
                'logout'         => 'Log out',
                'back_cripsum'   => 'Back to Cripsum',
                'home_page'      => 'Home page',
                'goon_gen'       => 'Goon Generator',
                'waifu_quiz'     => 'Waifu Quiz',
                'smash_pass'     => 'Smash or Pass',
                'coming_soon'    => 'Coming soon',
                'open_nav'       => 'Open menu',
            ],
        ];

        return $strings[$lang] ?? $strings['it'];
    }

    /**
     * Vero se l'indirizzo corrente sta dentro questa voce di menu.
     *
     * Confronta per prefisso di percorso, cosi' /it/cripsumpedia/qualcosa
     * accende comunque la voce CripsumPedia. Il taglio sulla query evita che
     * ?page=2 spenga la voce.
     */
    function nav_is_current(string $href, string $uri): bool
    {
        if ($href === '' || $href === '#') {
            return false;
        }

        $path = rtrim(strtok($href, '?'), '/');
        $cur  = rtrim(strtok($uri, '?'), '/');

        if ($path === '') {
            return false;
        }

        return $cur === $path || strpos($cur . '/', $path . '/') === 0;
    }

    /**
     * URL della stessa pagina nell'altra lingua.
     */
    function nav_switch_url(string $uri, string $lang, string $altLang): string
    {
        // Le pagine di bio.cripsum.com non hanno /it/ o /en/: la lingua passa
        // con ?lang= (bio_lang() in includes/bio_pages.php).
        if (function_exists('cripsum_site') && cripsum_site() === 'bio' && !preg_match('#^/(it|en)(/|$)#', $uri)) {
            $path = (string)(parse_url($uri, PHP_URL_PATH) ?: '/');
            parse_str((string)(parse_url($uri, PHP_URL_QUERY) ?? ''), $query);
            $query['lang'] = $altLang;

            return $path . '?' . http_build_query($query);
        }

        return preg_replace('#^/' . $lang . '(/|$)#', '/' . $altLang . '$1', $uri) ?? $uri;
    }

    /**
     * Voci di sinistra. `variant` decide quale set: goonland ha una nav
     * completamente diversa, le altre condividono la stessa.
     *
     * $flags['godo']: GODO! e' aperto a chi guarda (nav_godo_open), quindi
     * la voce compare nel menu Giochi.
     */
    function nav_primary_menu(string $lang, array $t, string $variant = 'main', array $flags = []): array
    {
        // Le pagine di recupero password vogliono solo il marchio: chi sta
        // reimpostando la password non deve poter finire altrove per sbaglio.
        if ($variant === 'minimal') {
            return [];
        }

        if ($variant === 'goonland') {
            return [
                ['type' => 'link', 'id' => 'back',     'icon' => 'fa-arrow-left',      'label' => $t['back_cripsum'], 'href' => "/$lang/home"],
                ['type' => 'link', 'id' => 'gl-home',  'icon' => 'fa-house',           'label' => $t['home_page'],    'href' => "/$lang/goonland/home"],
                ['type' => 'link', 'id' => 'gl-gen',   'icon' => 'fa-gears',           'label' => $t['goon_gen'],     'href' => "/$lang/goonland/goon-generator"],
                ['type' => 'link', 'id' => 'gl-quiz',  'icon' => 'fa-circle-question', 'label' => $t['waifu_quiz'],   'href' => "/$lang/goonland/anime-girl-quiz"],
                ['type' => 'link', 'id' => 'gl-smash', 'icon' => 'fa-heart',           'label' => $t['smash_pass'],   'href' => "/$lang/goonland/smash-or-pass"],
                ['type' => 'link', 'id' => 'gl-arena', 'icon' => 'fa-trophy',          'label' => 'Waifu Arena',       'href' => "/$lang/goonland/waifu-arena"],
            ];
        }

        return [
            ['type' => 'link', 'id' => 'home', 'icon' => 'fa-house', 'label' => $t['home_page'], 'href' => "/$lang/home"],
            [
                'type'  => 'menu',
                'id'    => 'memes',
                'icon'  => 'fa-image',
                'label' => $t['memes'],
                'items' => [
                    ['icon' => 'fa-fire',   'label' => 'Shitpost',        'href' => "/$lang/shitpost"],
                    ['icon' => 'fa-tiktok', 'label' => 'TikTokPedia',     'href' => "/$lang/tiktokpedia", 'brand' => true],
                    ['icon' => 'fa-star',   'label' => $t['top_rimasti'], 'href' => "/$lang/rimasti"],
                    ['icon' => 'fa-book',   'label' => 'CripsumPedia',    'href' => "/$lang/cripsumpedia/home"],
                ],
            ],
            [
                'type'  => 'menu',
                'id'    => 'games',
                'icon'  => 'fa-gamepad',
                'label' => $t['games'],
                'items' => [
                    ['icon' => 'fa-dice',              'label' => 'Gambling',   'href' => "/$lang/gambling"],
                    ['icon' => 'fa-box-open',          'label' => 'Lootbox',    'href' => "/$lang/lootbox"],
                    ['icon' => 'fa-gamepad',           'label' => $t['duels'],  'href' => "/$lang/duelli/"],
                    ...(!empty($flags['godo']) ? [['icon' => 'fa-clone', 'label' => 'GODO!', 'href' => "/$lang/godo"]] : []),
                    ['icon' => 'fa-headphones-simple', 'label' => 'Pullspot',   'href' => "/$lang/pullspot"],
                    ['icon' => 'fa-table-cells',       'label' => 'Cripsumdle', 'href' => "/$lang/cripsumdle"],
                    ['icon' => 'fa-compact-disc',      'label' => 'Animespot',  'href' => "/$lang/animespot"],
                ],
            ],
            [
                'type'  => 'menu',
                'id'    => 'shop',
                'icon'  => 'fa-cart-shopping',
                'label' => $t['shop'],
                'items' => [
                    ['icon' => 'fa-store', 'label' => $t['store'],      'href' => "/$lang/negozio"],
                    ['icon' => 'fa-shirt', 'label' => 'Merch',          'href' => "/$lang/merch"],
                    ['icon' => 'fa-gem',   'label' => $t['gacha_shop'], 'href' => "/$lang/shop"],
                ],
            ],
            [
                'type'  => 'menu',
                'id'    => 'other',
                'icon'  => 'fa-ellipsis',
                'label' => $t['other'],
                'items' => [
                    ['icon' => 'fa-trophy',     'label' => $t['leaderboard'], 'href' => "/$lang/classifica"],
                    ['icon' => 'fa-download',   'label' => 'Downloads',       'href' => "/$lang/download"],
                    ['icon' => 'fa-heart',      'label' => $t['donations'], 'href' => "/$lang/donazioni"],
                    ['icon' => 'fa-users',      'label' => $t['about'],     'href' => "/$lang/chisiamo"],
                    ['icon' => 'fa-crosshairs', 'label' => $t['esports'],   'href' => "/$lang/ohpy"],
                ],
            ],
            ['type' => 'link', 'id' => 'edits', 'icon' => 'fa-video', 'label' => 'Edits', 'href' => "/$lang/edits"],
        ];
    }

    /**
     * Le chiamate vocali per il browser: dove risponde il motore della voce e i
     * file da caricare quando serve (assets/rt/rt.js). Null se le chiamate non
     * sono attive, e allora sul sito non ne compare traccia. La navbar sta su
     * ogni pagina: un errore vale «no».
     */
    function nav_voice_config(array $ctx, $mysqli = null): ?array
    {
        $mysqli = $mysqli ?? ($GLOBALS['mysqli'] ?? null);
        if (empty($ctx['userId']) || !$mysqli instanceof mysqli) {
            return null;
        }
        try {
            require_once __DIR__ . '/voice.php';
            if (!voice_ready($mysqli)) {
                return null;
            }
            require_once __DIR__ . '/bio.php';
            return [
                'http' => voice_http(),
                // Su bio.cripsum.com la pagina della chiamata non c'è: si apre quella di cripsum.com.
                'home' => cripsum_site() === 'bio' ? rtrim(cripsum_main_url(), '/') : '',
                'js' => cripsum_asset('/assets/voice/voice.js'),
                'css' => cripsum_asset('/assets/voice/voice.css'),
                'cosmJs' => cripsum_asset('/assets/cosmetics/cosmetics.js'),
                'cosmCss' => cripsum_asset('/assets/cosmetics/cosmetics.css'),
            ];
        } catch (Throwable $e) {
            error_log('[navbar] voce: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * GODO! si puo' aprire da chi guarda: migrazione applicata e gioco aperto
     * a tutti, oppure in beta e chi guarda e' dello staff. La navbar sta su
     * ogni pagina: costa la lettura di godo_settings (lo schema arriva dalla
     * cache del tempo reale) e un errore vale «no».
     */
    function nav_godo_open($mysqli): bool
    {
        if (!$mysqli instanceof mysqli || !is_file(__DIR__ . '/godo/db.php')) {
            return false;
        }
        try {
            require_once __DIR__ . '/godo/db.php';
            return godo_db_ready($mysqli) && godo_open_for($mysqli);
        } catch (Throwable $e) {
            error_log('[navbar] GODO!: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Contenuto del pannello account.
     *
     * $ctx: ruolo, nsfw, can_rewind, unread_chat, mentions.
     * Le sezioni con layout `tiles` diventano una griglia di riquadri, quelle
     * con `rows` righe piene: le tre voci di gioco sono destinazioni note e
     * riconoscibili dall'icona, quindi occupano una riga sola invece di tre.
     */
    function nav_account_panel(string $lang, array $t, array $ctx): array
    {
        $ruolo   = $ctx['ruolo'] ?? '';
        $isStaff = ($ruolo === 'admin' || $ruolo === 'owner');

        $sections = [];

        $sections[] = [
            'id'     => 'play',
            'label'  => $t['sec_play'],
            'layout' => 'tiles',
            'items'  => [
                [
                    'icon'  => 'fa-trophy',
                    'label' => $t['achievements'],
                    'href'  => "/$lang/achievements",
                    // Gli achievement non hanno uno stato "letto" a database:
                    // il pallino lo decide il browser confrontando questa
                    // data con l'ultima volta che la pagina e' stata aperta.
                    'new_since' => $ctx['achv_latest'] ?? null,
                ],
                [
                    'icon'  => 'fa-bullseye',
                    'label' => $t['missions'],
                    'href'  => "/$lang/missions",
                    'badge' => ((int)($ctx['missions'] ?? 0)) > 0 ? (int)$ctx['missions'] : null,
                    'tip'   => ((int)($ctx['missions'] ?? 0)) > 0
                        ? (int)$ctx['missions'] . ' ' . $t['missions_ready']
                        : null,
                ],
                ['icon' => 'fa-box', 'label' => $t['inventory'], 'href' => "/$lang/inventario"],
            ],
        ];

        $sections[] = [
            'id'     => 'social',
            'label'  => $t['sec_social'],
            'layout' => 'rows',
            'items'  => [
                [
                    'icon'  => 'fa-message',
                    'label' => $t['private_chat'],
                    'href'  => "/$lang/chat",
                    'badge' => ((int)($ctx['unread_chat'] ?? 0)) > 0 ? (int)$ctx['unread_chat'] : null,
                    'key'   => 'chat',
                ],
                [
                    'icon'  => 'fa-envelope',
                    'label' => $t['global_chat'],
                    'href'  => "/$lang/global-chat",
                    // Menzioni ancora da vedere.
                    'badge' => ((int)($ctx['mentions'] ?? 0)) > 0 ? (int)$ctx['mentions'] : null,
                    'key'   => 'global',
                ],
                [
                    'icon'  => 'fa-user-group',
                    'label' => $t['friends'],
                    'href'  => "/$lang/amici",
                    'badge' => ((int)($ctx['friends'] ?? 0)) > 0 ? (int)$ctx['friends'] : null,
                    'key'   => 'friends',
                ],
            ],
        ];

        $extra = [];
        if (!empty($ctx['can_rewind'])) {
            // La gemma Premium compare a chi il Rewind non può ancora aprirlo: la voce
            // resta cliccabile e porta alla schermata che spiega perché.
            $locked = !empty($ctx['rewind_locked']);

            $extra[] = [
                'icon'  => 'fa-clock-rotate-left',
                'label' => $t['rewind'],
                'href'  => "/$lang/rewind",
                'mark'  => $locked ? 'premium' : null,
                'tip'   => $locked ? $t['rewind_premium'] : null,
                'pill'  => !$locked && !empty($ctx['rewind_new']) ? $t['rewind_new'] : null,
            ];
        }
        if ($extra) {
            $sections[] = ['id' => 'extra', 'label' => null, 'layout' => 'rows', 'items' => $extra];
        }

        $restricted = [];
        if ($isStaff) {
            $restricted[] = [
                'icon'  => 'fa-shield-halved',
                'label' => $t['admin_panel'],
                'href'  => "/$lang/admin",
                'tone'  => 'staff',
            ];
        }
        if ((int)($ctx['nsfw'] ?? 0) === 1) {
            $restricted[] = [
                'icon'  => 'fa-eye-slash',
                'label' => 'GoonLand',
                'href'  => "/$lang/goonland/home",
                'tone'  => 'nsfw',
            ];
        }

        return [
            'sections'   => $sections,
            'restricted' => $restricted,
            'settings'   => ['icon' => 'fa-gear', 'label' => $t['settings'], 'href' => "/$lang/impostazioni"],
            'logout'     => ['icon' => 'fa-right-from-bracket', 'label' => $t['logout'], 'href' => 'https://cripsum.com/logout'],
        ];
    }

    /**
     * Colonne di una tabella, con cache per richiesta.
     *
     * Lo schema di questo progetto viene migrato a mano, quindi una colonna
     * puo' non esserci ancora: chi legge deve degradare, non esplodere.
     */
    function nav_table_columns(mysqli $mysqli, string $table): array
    {
        static $cache = [];

        if (isset($cache[$table])) {
            return $cache[$table];
        }
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            return $cache[$table] = [];
        }

        try {
            $res = $mysqli->query('SHOW COLUMNS FROM `' . $table . '`');
        } catch (Throwable $e) {
            return $cache[$table] = [];
        }
        if (!$res) {
            return $cache[$table] = [];
        }

        $cols = [];
        while ($row = $res->fetch_assoc()) {
            if (!empty($row['Field'])) {
                $cols[] = $row['Field'];
            }
        }
        $res->free();

        return $cache[$table] = $cols;
    }

    /**
     * Prima colonna esistente fra quelle candidate, o null.
     */
    function nav_pick_column(mysqli $mysqli, string $table, array $candidates): ?string
    {
        $existing = nav_table_columns($mysqli, $table);
        foreach ($candidates as $wanted) {
            foreach ($existing as $real) {
                if (strcasecmp($real, $wanted) === 0) {
                    return $real;
                }
            }
        }

        return null;
    }

    /**
     * Numeri e pallini del pannello account, in una query sola.
     *
     * La navbar sta su ogni pagina, quindi tutto quello che serve al
     * pannello viene letto insieme: il saldo, le tre statistiche e i
     * conteggi che accendono gli indicatori rossi.
     *
     * Non c'e' cache: un pallino che resta acceso dopo che hai riscosso la
     * missione e' peggio di una query in piu', e le sottoquery girano tutte
     * su colonne indicizzate. La navbar ne fa gia' due per i messaggi.
     *
     * Ogni valore puo' essere null quando la colonna o la tabella non
     * esistono ancora: lo schema qui si migra a mano, quindi il renderer
     * salta la voce invece di mostrare uno zero inventato.
     */
    /**
     * Il colore della fiammella: sale coi giorni di fila, come su TikTok.
     * TikTok non pubblica le sue soglie: per cambiarle basta questa tabella
     * (i colori sono in css/navbar.css, .cnav-streak--…).
     */
    function nav_streak_tone(int $days): string
    {
        foreach ([200 => 'blue', 100 => 'purple', 30 => 'red', 10 => 'orange', 3 => 'yellow'] as $from => $tone) {
            if ($days >= $from) {
                return $tone;
            }
        }

        return 'grey';
    }

    function nav_user_snapshot(mysqli $mysqli, int $userId): array
    {
        $empty = [
            'streak'       => null,
            'achv_latest'  => null,
            'missions'     => 0,
            'friends'      => 0,
        ];

        if ($userId <= 0) {
            return $empty;
        }

        $snap = $empty;

        try {
            $select   = [];
            $types    = '';
            $params   = [];
            $joinStat = false;

            $streakCol = nav_pick_column($mysqli, 'user_stat_totals', ['current_streak']);
            if ($streakCol !== null && nav_pick_column($mysqli, 'user_stat_totals', ['utente_id']) !== null) {
                $select[] = 's.`' . $streakCol . '` AS streak';
                $joinStat = true;
            }

            $achvUser = nav_pick_column($mysqli, 'utenti_achievement', ['utente_id', 'user_id', 'id_utente']);
            if ($achvUser !== null) {
                // Serve a decidere se l'utente ha gia' visto gli ultimi
                // sbloccati: non c'e' una colonna "letto", quindi il
                // confronto lo fa il browser con quello che ha memorizzato.
                $achvDate = nav_pick_column($mysqli, 'utenti_achievement', ['data', 'unlocked_at', 'created_at']);
                if ($achvDate !== null) {
                    $select[] = '(SELECT UNIX_TIMESTAMP(MAX(a2.`' . $achvDate . '`)) FROM `utenti_achievement` a2 WHERE a2.`' . $achvUser . '` = u.id) AS achv_latest';
                }
            }

            // Missione finita ma ricompensa non ritirata.
            //
            // Il periodo va filtrato: user_missions conserva anche le
            // giornaliere e settimanali scadute, e quelle restano completate
            // e non riscosse per sempre. La pagina missioni non le mostra
            // (fetchUserMissionsForPeriod legge solo il periodo corrente),
            // quindi contarle accenderebbe un pallino su cui non si puo'
            // fare niente. I due periodi arrivano da mission_generator.php
            // invece che ricalcolati qui: sono la stessa definizione che usa
            // la pagina, e tenerne due allineate a mano finirebbe male.
            $mUser  = nav_pick_column($mysqli, 'user_missions', ['user_id', 'utente_id']);
            $mDone  = nav_pick_column($mysqli, 'user_missions', ['completata', 'completed']);
            $mTaken = nav_pick_column($mysqli, 'user_missions', ['riscattata', 'claimed']);
            $mType  = nav_pick_column($mysqli, 'user_missions', ['tipo']);
            $mPer   = nav_pick_column($mysqli, 'user_missions', ['periodo']);

            if (!function_exists('getMissionDailyPeriod') && file_exists(__DIR__ . '/mission_generator.php')) {
                require_once __DIR__ . '/mission_generator.php';
            }
            $canPeriod = function_exists('getMissionDailyPeriod') && function_exists('getMissionWeeklyPeriod');

            if ($mUser !== null && $mDone !== null && $mTaken !== null
                && $mType !== null && $mPer !== null && $canPeriod) {
                $select[] = '(SELECT COUNT(*) FROM `user_missions` m'
                    . ' WHERE m.`' . $mUser . '` = u.id'
                    . ' AND m.`' . $mDone . '` = 1'
                    . ' AND m.`' . $mTaken . '` = 0'
                    . ' AND ((m.`' . $mType . '` = \'daily\' AND m.`' . $mPer . '` = ?)'
                    . ' OR (m.`' . $mType . '` = \'weekly\' AND m.`' . $mPer . '` = ?))) AS missions';
                $types   .= 'ss';
                $params[] = getMissionDailyPeriod();
                $params[] = getMissionWeeklyPeriod();
            }

            // Richieste di amicizia ricevute e ancora in sospeso.
            $fRecv = nav_pick_column($mysqli, 'friendship_requests', ['receiver_id']);
            $fStat = nav_pick_column($mysqli, 'friendship_requests', ['status']);
            if ($fRecv !== null && $fStat !== null) {
                $select[] = '(SELECT COUNT(*) FROM `friendship_requests` r WHERE r.`' . $fRecv . '` = u.id'
                    . " AND r.`" . $fStat . "` = 'pending') AS friends";
            }

            if (!$select) {
                return $snap;
            }

            $sql = 'SELECT ' . implode(', ', $select) . ' FROM `utenti` u';
            if ($joinStat) {
                $sql .= ' LEFT JOIN `user_stat_totals` s ON s.utente_id = u.id';
            }
            $sql .= ' WHERE u.id = ? LIMIT 1';

            $stmt = $mysqli->prepare($sql);
            if (!$stmt) {
                return $snap;
            }

            // L'utente chiude la lista: il suo segnaposto e' l'ultimo della
            // query, dopo quelli che le sottoquery hanno aggiunto sopra.
            $types   .= 'i';
            $params[] = $userId;
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($row) {
                foreach (['streak', 'achv_latest'] as $key) {
                    if (array_key_exists($key, $row) && $row[$key] !== null) {
                        $snap[$key] = (int)$row[$key];
                    }
                }
                foreach (['missions', 'friends'] as $key) {
                    if (array_key_exists($key, $row)) {
                        $snap[$key] = (int)$row[$key];
                    }
                }
            }
        } catch (Throwable $e) {
            return $snap;
        }

        return $snap;
    }
}
