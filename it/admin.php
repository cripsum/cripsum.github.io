<?php
require_once __DIR__ . '/../config/session_init.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin/admin_helpers.php';
require_once __DIR__ . '/../includes/theme.php';

mysqli_report(MYSQLI_REPORT_OFF);
if (isset($mysqli) && $mysqli instanceof mysqli) {
    @$mysqli->set_charset('utf8mb4');
}

$currentAdmin = admin_require_access($mysqli, false);
$csrfToken = admin_csrf_token();
// Il pallino sulla voce «Manutenzione» del menu, gia' giusto al primo caricamento.
$maintenanceOn = cripsum_maintenance_state($mysqli)['enabled'];
// Il pallino rosso sulla voce «Eventi live» quando un evento delle lootbox e' in corso.
$gachaLiveOn = false;
if (admin_table_exists($mysqli, 'gacha_live_events') && ($liveStmt = $mysqli->prepare('SELECT 1 FROM gacha_live_events WHERE active = 1 AND starts_at <= ? AND ends_at > ? LIMIT 1'))) {
    $liveNow = date('Y-m-d H:i:s');
    $liveStmt->bind_param('ss', $liveNow, $liveNow);
    $liveStmt->execute();
    $gachaLiveOn = (bool)$liveStmt->get_result()->fetch_row();
    $liveStmt->close();
}
// I ricorsi in attesa (includes/moderation_appeals.php): il numero accanto a «Ricorsi».
require_once __DIR__ . '/../includes/moderation_appeals.php';
$appealsPending = appeal_pending_count($mysqli);
// Le proposte della Cripsumpedia in attesa: il numero accanto alla voce del menu.
$cripsumpediaPending = 0;
if (admin_table_exists($mysqli, 'cripsumpedia_revisions') && ($pendingResult = $mysqli->query("SELECT COUNT(*) FROM cripsumpedia_revisions WHERE status = 'pending'"))) {
    $cripsumpediaPending = (int)($pendingResult->fetch_row()[0] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="it"<?= cripsum_theme_html_attr() ?>>

<head>
    <?php include __DIR__ . '/../includes/head-import.php'; ?>
    <title>Cripsum™ - Admin</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <link rel="stylesheet" href="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin.css')); ?>">
    <link rel="stylesheet" href="<?php echo admin_h(cripsum_asset('/assets/cosmetics/cosmetics.css')); ?>">
    <link rel="stylesheet" href="<?php echo admin_h(cripsum_asset('/assets/cosmetics/cosmetics-profile.css')); ?>">
    <link rel="stylesheet" href="<?php echo admin_h(cripsum_asset('/assets/cosmetics/sleeves.css')); ?>">
    <link rel="stylesheet" href="<?php echo admin_h(cripsum_asset('/assets/cosmetics/wardrobe.css')); ?>">
    <?php cripsum_theme_head(); ?>
</head>

<body class="admin-v2-body" data-csrf="<?php echo admin_h($csrfToken); ?>" data-admin-id="<?php echo (int)$currentAdmin['id']; ?>" data-admin-role="<?php echo admin_h($currentAdmin['ruolo']); ?>">
    <?php include __DIR__ . '/../includes/navbar.php'; ?>
    <?php include __DIR__ . '/../includes/impostazioni.php'; ?>


    <main class="admin-shell">
        <aside class="admin-sidebar" id="adminSidebar" aria-label="Navigazione admin">
            <div class="admin-brand-card">
                <img class="admin-brand-avatar" src="<?php echo admin_h(admin_avatar_url((int)$currentAdmin['id'])); ?>" alt="<?php echo admin_h($currentAdmin['username']); ?>" width="42" height="42">
                <div style="min-width:0;flex:1;">
                    <strong>Admin Panel</strong>
                    <small><?php echo admin_h($currentAdmin['username']); ?> · <?php echo admin_h($currentAdmin['ruolo']); ?></small>
                </div>
                <button type="button" class="admin-icon-btn admin-drawer-close" id="adminDrawerClose" aria-label="Chiudi menu"><i class="fa-solid fa-xmark"></i></button>
            </div>

            <nav class="admin-nav" data-admin-nav>
                <button type="button" class="is-active" data-section="dashboard"><i class="fa-solid fa-chart-line"></i><span>Dashboard</span></button>
                <button type="button" data-section="users"><i class="fa-solid fa-users"></i><span>Utenti</span></button>
                <button type="button" data-section="characters"><i class="fa-solid fa-box-open"></i><span>Personaggi</span></button>
                <button type="button" data-section="achievements"><i class="fa-solid fa-trophy"></i><span>Achievement</span></button>
                <button type="button" data-section="messages"><i class="fa-solid fa-envelope"></i><span>Centro Messaggi</span></button>
                <button type="button" data-section="tickets"><i class="fa-solid fa-headset"></i><span>Ticket Supporto</span><em class="cmod-navcount" data-nav-count="tickets" hidden>0</em></button>
                <button type="button" data-section="homeslides"><i class="fa-solid fa-house-laptop"></i><span>Slide homepage</span></button>
                <span class="admin-nav-label">Pagine</span>
                <button type="button" data-section="chisiamo"><i class="fa-solid fa-people-group"></i><span>Chi siamo</span></button>
                <button type="button" data-section="edits"><i class="fa-solid fa-clapperboard"></i><span>Edits</span></button>
                <span class="admin-nav-label">Duelli</span>
                <button type="button" data-section="duel-kits"><i class="fa-solid fa-wand-magic-sparkles"></i><span>Kit personaggi</span></button>
                <button type="button" data-section="duel-traits"><i class="fa-solid fa-link"></i><span>Legami</span></button>
                <button type="button" data-section="duel-values"><i class="fa-solid fa-sliders"></i><span>Stati, terreni e regole</span></button>
                <button type="button" data-section="duel-balance"><i class="fa-solid fa-scale-balanced"></i><span>Bilanciamento</span></button>
                <button type="button" data-section="duel-seasons"><i class="fa-solid fa-calendar"></i><span>Stagioni</span></button>
                <button type="button" data-section="duel-daily"><i class="fa-solid fa-calendar-day"></i><span>Sfida del giorno</span></button>
                <button type="button" data-section="duel-tower"><i class="fa-solid fa-chess-rook"></i><span>Torre</span></button>
                <button type="button" data-section="duel-matches"><i class="fa-solid fa-chess-board"></i><span>Partite</span></button>
                <span class="admin-nav-label">GODO!</span>
                <button type="button" data-section="godo"><i class="fa-solid fa-clone"></i><span>Tavolo e premi</span></button>
                <span class="admin-nav-label">Gacha</span>
                <button type="button" data-section="gacha-banner"><i class="fa-solid fa-star"></i><span>Banner</span></button>
                <button type="button" data-section="gacha-eventi"><i class="fa-solid fa-tower-broadcast"></i><span>Eventi live</span><em class="cmod-navcount gev-navdot" data-nav-live<?php echo $gachaLiveOn ? '' : ' hidden'; ?> aria-label="Un evento è in corso"></em></button>
                <button type="button" data-section="gacha-categorie"><i class="fa-solid fa-tags"></i><span>Categorie</span></button>
                <span class="admin-nav-label">Shop</span>
                <button type="button" data-section="shop-negozio"><i class="fa-solid fa-store"></i><span>Negozio</span></button>
                <button type="button" data-section="shop-merch"><i class="fa-solid fa-shirt"></i><span>Merch</span></button>
                <button type="button" data-section="shop-gacha"><i class="fa-solid fa-gem"></i><span>Shop Gacha</span></button>
                <button type="button" data-section="shop-download"><i class="fa-solid fa-download"></i><span>Download</span></button>
                <span class="admin-nav-label">Shop Godos</span>
                <button type="button" data-section="cosm-catalogo"><i class="fa-solid fa-gem"></i><span>Catalogo</span></button>
                <button type="button" data-section="cosm-set"><i class="fa-solid fa-layer-group"></i><span>Set</span></button>
                <button type="button" data-section="cosm-badge"><i class="fa-solid fa-certificate"></i><span>Badge</span></button>
                <button type="button" data-section="cosm-vetrina"><i class="fa-solid fa-calendar-week"></i><span>Vetrina</span></button>
                <button type="button" data-section="cosm-vendite"><i class="fa-solid fa-coins"></i><span>Vendite</span></button>
                <button type="button" data-section="cosm-impostazioni"><i class="fa-solid fa-sliders"></i><span>Impostazioni</span></button>
                <span class="admin-nav-label">Esports</span>
                <button type="button" data-section="esports"><i class="fa-solid fa-crosshairs"></i><span>Team OHPY</span></button>
                <span class="admin-nav-label">Community</span>
                <button type="button" data-section="shitposts"><i class="fa-solid fa-image"></i><span>Shitpost</span></button>
                <button type="button" data-section="toprimasti"><i class="fa-solid fa-ranking-star"></i><span>Top Rimasti</span></button>
                <button type="button" data-section="cripsumpedia"><i class="fa-solid fa-book-open"></i><span>Cripsumpedia</span><?php if ($cripsumpediaPending > 0): ?><em class="cmod-navcount" title="<?php echo (int)$cripsumpediaPending; ?> da approvare"><?php echo $cripsumpediaPending > 99 ? '99+' : (int)$cripsumpediaPending; ?></em><?php endif; ?></button>
                <button type="button" data-section="emojis"><i class="fa-solid fa-face-grin-stars"></i><span>Emoji custom</span></button>
                <button type="button" data-section="stickers"><i class="fa-solid fa-note-sticky"></i><span>Stickers</span></button>
                <button type="button" data-section="reports"><i class="fa-solid fa-flag"></i><span>Segnalazioni</span><em class="cmod-navcount" data-nav-count="reports" hidden>0</em></button>
                <button type="button" data-section="appeals"><i class="fa-solid fa-scale-balanced"></i><span>Ricorsi</span><?php if ($appealsPending > 0): ?><em class="cmod-navcount" title="<?php echo (int)$appealsPending; ?> in attesa"><?php echo $appealsPending > 99 ? '99+' : (int)$appealsPending; ?></em><?php endif; ?></button>
                <button type="button" data-section="alts"><i class="fa-solid fa-users-viewfinder"></i><span>Possibili alt</span><em class="cmod-navcount" data-nav-count="alts" hidden>0</em></button>
                <button type="button" data-section="logs"><i class="fa-solid fa-clock-rotate-left"></i><span>Log</span></button>
                <span class="admin-nav-label">Sito</span>
                <button type="button" data-section="news"><i class="fa-solid fa-newspaper"></i><span>Novità</span></button>
                <button type="button" data-section="rewind"><i class="fa-solid fa-clock-rotate-left"></i><span>Rewind</span></button>
                <button type="button" data-section="apiapps"><i class="fa-solid fa-code"></i><span>App</span></button>
                <button type="button" data-section="maintenance"<?php echo $maintenanceOn ? ' class="has-alert"' : ''; ?>><i class="fa-solid fa-screwdriver-wrench"></i><span>Manutenzione</span></button>
            </nav>

            <form method="post" action="/api/admin/export_users_csv.php">
                <input type="hidden" name="csrf_token" value="<?php echo admin_h($csrfToken); ?>">
                <button type="submit" class="admin-side-link" style="width:100%; border:0; text-align:left;">
                    <i class="fa-solid fa-file-csv"></i>
                    <span>Esporta utenti CSV</span>
                </button>
            </form>
        </aside>

        <div class="admin-drawer-backdrop" id="adminDrawerBackdrop" hidden></div>

        <section class="admin-main">
            <header class="admin-header">
                <div class="admin-header-title">
                    <button type="button" class="admin-icon-btn admin-drawer-toggle" id="adminDrawerToggle" aria-label="Apri menu" aria-controls="adminSidebar" aria-expanded="false"><i class="fa-solid fa-bars"></i></button>
                    <h1>Pannello Admin</h1>
                </div>
                <div class="admin-header-actions">
                    <label class="admin-global-search">
                        <i class="fa-solid fa-search"></i>
                        <input type="search" id="adminGlobalSearch" placeholder="Cerca nel pannello (utenti: nome, email o #ID)">
                    </label>
                    <button type="button" class="admin-icon-btn" id="headerEmailPreviewBtn" title="Anteprima template email"><i class="fa-solid fa-envelope-open-text"></i></button>
                    <button type="button" class="admin-icon-btn" id="adminRefreshBtn" title="Aggiorna"><i class="fa-solid fa-rotate"></i></button>
                </div>
            </header>

            <section class="admin-section is-active" id="section-dashboard" data-section-panel="dashboard">
                <div class="admin-queue-grid" id="adminActionQueue" hidden></div>
                <div class="admin-stats-grid" id="adminStatsGrid">
                    <article class="admin-stat-card is-loading"></article>
                    <article class="admin-stat-card is-loading"></article>
                    <article class="admin-stat-card is-loading"></article>
                    <article class="admin-stat-card is-loading"></article>
                </div>

                <div class="admin-grid-two">
                    <article class="admin-panel">
                        <div class="admin-panel-head">
                            <div><strong>Ultimi utenti</strong><small>Registrazioni recenti</small></div>
                        </div>
                        <div id="latestUsersBox" class="admin-stack"></div>
                    </article>
                    <article class="admin-panel">
                        <div class="admin-panel-head">
                            <div><strong>Ultime azioni</strong><small>Log admin recenti</small></div>
                        </div>
                        <div id="dashboardLogsBox" class="admin-stack"></div>
                    </article>
                </div>
            </section>

            <section class="admin-section" id="section-users" data-section-panel="users">
                <div class="admin-toolbar admin-toolbar--users">
                    <div>
                        <strong>Utenti</strong>
                        <small id="usersSummary">Account, saldo, inventario, badge e moderazione. Clicca una riga per aprire la scheda.</small>
                    </div>
                    <div class="admin-toolbar-actions">
                        <button type="button" class="admin-btn admin-btn--online" id="usersOnlineToggle" aria-pressed="false" title="Utenti attivi negli ultimi 30 secondi, come sul profilo">
                            <span class="admin-online-dot" aria-hidden="true"></span>
                            <span>Online ora</span>
                            <b id="usersOnlineCount">—</b>
                        </button>
                        <select id="usersStatusFilter" class="admin-input" aria-label="Filtra per stato">
                            <option value="all">Tutti gli stati</option>
                            <option value="active">Attivi</option>
                            <option value="banned">Bannati</option>
                        </select>
                        <select id="usersRoleFilter" class="admin-input" aria-label="Filtra per ruolo">
                            <option value="all">Tutti i ruoli</option>
                            <option value="utente">Utenti</option>
                            <option value="admin">Admin</option>
                            <option value="owner">Owner</option>
                        </select>
                        <select id="usersPremiumFilter" class="admin-input" aria-label="Filtra per Premium">
                            <option value="all">Premium e non</option>
                            <option value="premium">Solo Premium</option>
                            <option value="free">Senza Premium</option>
                        </select>
                        <select id="usersSortFilter" class="admin-input" aria-label="Ordina utenti">
                            <option value="data_creazione:DESC">Registrati di recente</option>
                            <option value="data_creazione:ASC">Registrati da più tempo</option>
                            <option value="ultimo_accesso:DESC">Ultimo accesso più recente</option>
                            <option value="ultimo_accesso:ASC">Ultimo accesso meno recente</option>
                            <option value="soldi:DESC">Più Godos</option>
                            <option value="godoshards_balance:DESC">Più Godo Shards</option>
                            <option value="frammenti:DESC">Più Frammenti</option>
                            <option value="username:ASC">Username A-Z</option>
                            <option value="id:ASC">ID crescente</option>
                        </select>
                    </div>
                </div>
                <div id="usersTable" class="admin-table-card"></div>
                <div id="usersPagination" class="admin-pagination"></div>
            </section>

            <section class="admin-section" id="section-characters" data-section-panel="characters">
                <div class="admin-toolbar">
                    <div>
                        <strong>Personaggi</strong>
                        <small>Gacha e duelli: scheda, file della pull, catalogo e abilità. Le categorie stanno in Gacha › Categorie, i banner in Gacha › Banner.</small>
                    </div>
                </div>
                <div class="admin-table-card shop-admin" data-characters-admin></div>
                <div id="charactersPagination" class="admin-pagination"></div>
            </section>

            <section class="admin-section" id="section-achievements" data-section-panel="achievements">
                <div class="admin-toolbar">
                    <div><strong>Achievement</strong><small>Gestisci badge e obiettivi sbloccabili.</small></div>
                    <button type="button" class="admin-btn admin-btn--primary" id="createAchievementBtn"><i class="fa-solid fa-plus"></i> Nuovo</button>
                </div>
                <div id="achievementsTable" class="admin-table-card"></div>
                <div id="achievementsPagination" class="admin-pagination"></div>
            </section>

            <section class="admin-section" id="section-homeslides" data-section-panel="homeslides">
                <div class="admin-toolbar">
                    <div>
                        <strong>Slide homepage</strong>
                        <small>La sezione «Cosa puoi fare su Cripsum». Trascina le righe, o usa le frecce, per cambiare l'ordine in cui appaiono.</small>
                    </div>
                    <button type="button" class="admin-btn admin-btn--primary" id="createHomeSlideBtn"><i class="fa-solid fa-plus"></i> Nuova</button>
                </div>
                <div id="homeSlidesTable" class="admin-table-card"></div>
            </section>

            <section class="admin-section" id="section-duel-kits" data-section-panel="duel-kits">
                <div class="admin-toolbar">
                    <div>
                        <strong>Kit personaggi</strong>
                        <small>Passiva, mosse e ultimate di ogni personaggio, con il testo che legge il giocatore e la prova contro i bot. Un kit salvato vale dalla prossima partita; ogni salvataggio resta tra le versioni.</small>
                    </div>
                </div>
                <div class="dz-root" data-duel-admin="kits"></div>
            </section>

            <section class="admin-section" id="section-duel-values" data-section-panel="duel-values">
                <div class="admin-toolbar">
                    <div>
                        <strong>Stati, terreni e regole</strong>
                        <small>I valori base degli stati del catalogo, cosa fanno i terreni e le costanti del combattimento. Cambiarne uno vale per tutti i kit che lo usano.</small>
                    </div>
                </div>
                <div class="dz-root" data-duel-admin="values"></div>
            </section>

            <section class="admin-section" id="section-duel-balance" data-section-panel="duel-balance">
                <div class="admin-toolbar">
                    <div>
                        <strong>Bilanciamento</strong>
                        <small>Vittorie e scelte per personaggio, ruolo e rarità dalle partite vere, più le prove tra bot.</small>
                    </div>
                </div>
                <div class="dz-root" data-duel-admin="balance"></div>
            </section>

            <section class="admin-section" id="section-duel-seasons" data-section-panel="duel-seasons">
                <div class="admin-toolbar">
                    <div>
                        <strong>Stagioni</strong>
                        <small>Accese o spente, nome e fine di quella in corso, premi in Godos, archivio.</small>
                    </div>
                </div>
                <div class="dz-root" data-duel-admin="seasons"></div>
            </section>

            <section class="admin-section" id="section-duel-traits" data-section-panel="duel-traits">
                <div class="admin-toolbar">
                    <div>
                        <strong>Legami</strong>
                        <small>I legami tra personaggi: chi ne fa parte (per nome o per categoria) e i bonus con 2 o 3 membri in squadra.</small>
                    </div>
                </div>
                <div class="dz-root" data-duel-admin="traits"></div>
            </section>

            <section class="admin-section" id="section-duel-daily" data-section-panel="duel-daily">
                <div class="admin-toolbar">
                    <div>
                        <strong>Sfida del giorno</strong>
                        <small>Il calendario delle sfide del giorno: quelle scritte qui e quelle automatiche, chi le ha giocate, la classifica.</small>
                    </div>
                </div>
                <div class="dz-root" data-duel-admin="daily"></div>
            </section>

            <section class="admin-section" id="section-duel-tower" data-section-panel="duel-tower">
                <div class="admin-toolbar">
                    <div>
                        <strong>Torre</strong>
                        <small>I cento piani: squadra, bot, potenziamenti, regola e premi di ognuno, i nomi dei tratti, la prova con le squadre di riferimento. Qui si apre la Torre a tutti.</small>
                    </div>
                </div>
                <div class="dz-root" data-duel-admin="tower"></div>
            </section>

            <section class="admin-section" id="section-duel-matches" data-section-panel="duel-matches">
                <div class="admin-toolbar">
                    <div>
                        <strong>Partite</strong>
                        <small>Partite in corso e finite: guardare, rivedere, annullare. Qui si aprono i duelli a tutti.</small>
                    </div>
                </div>
                <div class="dz-root" data-duel-admin="matches"></div>
            </section>

            <section class="admin-section" id="section-gacha-banner" data-section-panel="gacha-banner">
                <div class="admin-toolbar">
                    <div>
                        <strong>Banner gacha</strong>
                        <small>Rate-up, pool esclusivi o per categoria, probabilità, pity e limiti. Pagina: <a href="/it/lootbox" target="_blank" rel="noopener">/it/lootbox</a>.</small>
                    </div>
                    <button type="button" class="admin-btn admin-btn--primary" id="createGachaBannerBtn"><i class="fa-solid fa-plus"></i> Nuovo banner</button>
                </div>
                <div class="admin-table-card" data-gacha-admin="banner"></div>
            </section>

            <section class="admin-section" id="section-gacha-eventi" data-section-panel="gacha-eventi">
                <div class="admin-toolbar">
                    <div>
                        <strong>Eventi live</strong>
                        <small>Buff temporanei sulle Lootbox: probabilità, sconti, pull gratis, pity, frammenti. Si accendono subito o a un'ora e si fermano quando vuoi. Pagina: <a href="/it/lootbox" target="_blank" rel="noopener">/it/lootbox</a>.</small>
                    </div>
                    <button type="button" class="admin-btn admin-btn--primary" id="createGachaEventBtn"><i class="fa-solid fa-plus"></i> Evento personalizzato</button>
                </div>
                <div class="admin-table-card" data-gacha-admin="eventi"></div>
            </section>

            <section class="admin-section" id="section-gacha-categorie" data-section-panel="gacha-categorie">
                <div class="admin-toolbar">
                    <div>
                        <strong>Categorie dei personaggi</strong>
                        <small>Nome, colore e icona nei filtri dell'inventario, premio per chi completa la collezione. Rinominarne una aggiorna i personaggi.</small>
                    </div>
                    <button type="button" class="admin-btn admin-btn--primary" id="createGachaCategoryBtn"><i class="fa-solid fa-plus"></i> Nuova categoria</button>
                </div>
                <div class="admin-table-card" data-gacha-admin="categorie"></div>
            </section>

            <section class="admin-section" id="section-shop-negozio" data-section-panel="shop-negozio">
                <div class="admin-toolbar">
                    <div>
                        <strong>Negozio</strong>
                        <small>Prodotti finti della pagina <a href="/it/negozio" target="_blank" rel="noopener">/it/negozio</a>: nessun pagamento vero.</small>
                    </div>
                </div>
                <div class="admin-table-card shop-admin" data-shop-admin="negozio"></div>
            </section>

            <section class="admin-section" id="section-shop-merch" data-section-panel="shop-merch">
                <div class="admin-toolbar">
                    <div>
                        <strong>Merch</strong>
                        <small>Collezioni (simonetussi.ph, Poppy...) con i loro prodotti finti. Pagina: <a href="/it/merch" target="_blank" rel="noopener">/it/merch</a>.</small>
                    </div>
                </div>
                <div class="admin-table-card shop-admin" data-shop-admin="merch"></div>
            </section>

            <section class="admin-section" id="section-shop-gacha" data-section-panel="shop-gacha">
                <div class="admin-toolbar">
                    <div>
                        <strong>Shop Gacha</strong>
                        <small>Pacchetti di Godo Shards (soldi veri) e i vecchi oggetti Godos. I cosmetici e i badge dello Shop Godos stanno nel gruppo «Shop Godos». Pagina: <a href="/it/shop" target="_blank" rel="noopener">/it/shop</a>.</small>
                    </div>
                </div>
                <div class="admin-table-card shop-admin" data-shop-admin="gacha"></div>
            </section>

            <section class="admin-section" id="section-shop-download" data-section-panel="shop-download">
                <div class="admin-toolbar">
                    <div>
                        <strong>Download</strong>
                        <small>File e link della pagina <a href="/it/download" target="_blank" rel="noopener">/it/download</a>.</small>
                    </div>
                </div>
                <div class="admin-table-card shop-admin" data-shop-admin="download"></div>
            </section>

            <section class="admin-section" id="section-cosm-catalogo" data-section-panel="cosm-catalogo">
                <div class="admin-toolbar">
                    <div>
                        <strong>Shop Godos › Catalogo</strong>
                        <small>Tutti i cosmetici: quelli su misura (foto, GIF, video, colori e forme) e quelli dal codice. Aspetto e vendita in passi separati, con l'anteprima sulla tua foto. Mettere in vendita e i prezzi: solo owner; gli admin creano bozze. Pagina: <a href="/it/shop" target="_blank" rel="noopener">/it/shop</a>.</small>
                    </div>
                    <button type="button" class="admin-btn admin-btn--primary" id="cosmNewItemBtn"><i class="fa-solid fa-plus"></i> Crea cosmetico</button>
                </div>
                <div class="admin-table-card cadm" data-cosm-admin="catalogo"></div>
            </section>

            <section class="admin-section" id="section-cosm-set" data-section-panel="cosm-set">
                <div class="admin-toolbar">
                    <div>
                        <strong>Shop Godos › Set</strong>
                        <small>I Set con i loro pezzi, lo sconto e il badge di Set completo. Pezzi e sconto solo owner.</small>
                    </div>
                    <button type="button" class="admin-btn admin-btn--primary" id="cosmNewSetBtn" hidden><i class="fa-solid fa-plus"></i> Nuovo Set</button>
                </div>
                <div class="admin-table-card cadm" data-cosm-admin="set"></div>
            </section>

            <section class="admin-section" id="section-cosm-badge" data-section-panel="cosm-badge">
                <div class="admin-toolbar">
                    <div>
                        <strong>Shop Godos › Badge</strong>
                        <small>Tutti i badge del sito, anche quelli che ci sono già: nome, tooltip, descrizioni, immagine o icona, colore, bagliore e animazione. «Metti in vendita» porta al passo Vendita.</small>
                    </div>
                    <button type="button" class="admin-btn admin-btn--primary" id="cosmNewBadgeBtn"><i class="fa-solid fa-plus"></i> Nuovo badge</button>
                </div>
                <div class="admin-table-card cadm" data-cosm-admin="badge"></div>
            </section>

            <section class="admin-section" id="section-cosm-vetrina" data-section-panel="cosm-vetrina">
                <div class="admin-toolbar">
                    <div>
                        <strong>Shop Godos › Vetrina</strong>
                        <small>Cambia ogni lunedì alle 00:00 (Europe/Rome). Le settimane passate sono lo storico; le prossime si vedono in anteprima e si possono fissare a mano.</small>
                    </div>
                </div>
                <div class="admin-table-card cadm" data-cosm-admin="vetrina"></div>
            </section>

            <section class="admin-section" id="section-cosm-vendite" data-section-panel="cosm-vendite">
                <div class="admin-toolbar">
                    <div>
                        <strong>Shop Godos › Vendite</strong>
                        <small>Incassi in Godos, i più venduti e gli ultimi acquisti. Il rimborso (solo owner) toglie il pezzo e restituisce i Godos.</small>
                    </div>
                </div>
                <div class="admin-table-card cadm" data-cosm-admin="vendite"></div>
            </section>

            <section class="admin-section" id="section-cosm-impostazioni" data-section-panel="cosm-impostazioni">
                <div class="admin-toolbar">
                    <div>
                        <strong>Shop Godos › Impostazioni</strong>
                        <small>Apertura a tutti, quanti Set e pezzi in vetrina, pause e affare. Le impostazioni valgono dalla prossima vetrina.</small>
                    </div>
                </div>
                <div class="admin-table-card cadm" data-cosm-admin="impostazioni"></div>
            </section>

            <section class="admin-section" id="section-chisiamo" data-section-panel="chisiamo">
                <div class="admin-toolbar">
                    <div>
                        <strong>Chi siamo</strong>
                        <small>Il team della pagina <a href="/it/chisiamo" target="_blank" rel="noopener">/it/chisiamo</a>, le candidature arrivate dal sito e i testi della pagina.</small>
                    </div>
                </div>
                <div class="admin-table-card shop-admin" data-chisiamo-admin></div>
            </section>

            <section class="admin-section" id="section-edits" data-section-panel="edits">
                <div class="admin-toolbar">
                    <div>
                        <strong>Edits</strong>
                        <small>Gli edit della pagina <a href="/it/edits" target="_blank" rel="noopener">/it/edits</a>: file caricati o link Streamable, categorie dei filtri e testi.</small>
                    </div>
                </div>
                <div class="admin-table-card shop-admin" data-edits-admin></div>
            </section>

            <section class="admin-section" id="section-esports" data-section-panel="esports">
                <div class="admin-toolbar">
                    <div>
                        <strong>Team OHPY</strong>
                        <small>Il team di Counter-Strike 2: player con le loro pagine, musica e pagina <a href="/it/ohpy" target="_blank" rel="noopener">/it/ohpy</a>.</small>
                    </div>
                </div>
                <div class="admin-table-card shop-admin" data-esports-admin></div>
            </section>

            <section class="admin-section" id="section-shitposts" data-section-panel="shitposts">
                <div class="admin-toolbar">
                    <div>
                        <strong>Shitpost</strong>
                        <small>Coda di approvazione, post pubblicati, segnalazioni e regole.</small>
                    </div>
                </div>
                <div class="admin-table-card cmod" data-community-admin="shitpost"></div>
            </section>

            <section class="admin-section" id="section-toprimasti" data-section-panel="toprimasti">
                <div class="admin-toolbar">
                    <div>
                        <strong>Top Rimasti</strong>
                        <small>Coda di approvazione, classifica, voti, segnalazioni e regole.</small>
                    </div>
                </div>
                <div class="admin-table-card cmod" data-community-admin="rimasto"></div>
            </section>

            <section class="admin-section" id="section-cripsumpedia" data-section-panel="cripsumpedia">
                <div class="admin-toolbar">
                    <div>
                        <strong>Cripsumpedia</strong>
                        <small>Proposte da approvare, tutte le voci, chi può scrivere e l'import da Chi siamo. Le proposte si leggono e si approvano nella pagina <a href="/it/cripsumpedia/revisione" target="_blank" rel="noopener">Da approvare</a>.</small>
                    </div>
                </div>
                <div class="admin-table-card" data-cripsumpedia-admin></div>
            </section>

            <section class="admin-section" id="section-emojis" data-section-panel="emojis">
                <div class="admin-toolbar">
                    <div>
                        <strong>Emoji custom</strong>
                        <small id="emojisSummary">Emoji e GIF personalizzate usate nelle chat (globale, private, gruppi) e nelle reazioni. Si scrivono come :codice:.</small>
                    </div>
                    <div class="admin-toolbar-actions">
                        <select id="emojisTypeFilter" class="admin-input" aria-label="Filtra tipo emoji">
                            <option value="all">Tutte</option>
                            <option value="static">Solo immagini</option>
                            <option value="animated">Solo GIF / animate</option>
                        </select>
                        <button type="button" class="admin-btn admin-btn--primary" id="createEmojiBtn"><i class="fa-solid fa-plus"></i> Nuova emoji</button>
                    </div>
                </div>
                <div class="admin-table-card" data-emojis-admin></div>
            </section>

            <section class="admin-section" id="section-stickers" data-section-panel="stickers">
                <div class="admin-toolbar">
                    <div>
                        <strong>Stickers</strong>
                        <small id="stickersSummary">Sticker statici e animati (GIF) inviabili nella chat globale e nelle chat private/di gruppo.</small>
                    </div>
                    <div class="admin-toolbar-actions">
                        <select id="stickersCategoryFilter" class="admin-input" aria-label="Filtra categoria sticker">
                            <option value="all">Tutte le categorie</option>
                        </select>
                        <select id="stickersTypeFilter" class="admin-input" aria-label="Filtra tipo sticker">
                            <option value="all">Tutti</option>
                            <option value="static">Solo immagini</option>
                            <option value="animated">Solo GIF / animati</option>
                        </select>
                        <button type="button" class="admin-btn admin-btn--primary" id="createStickerBtn"><i class="fa-solid fa-plus"></i> Nuovo sticker</button>
                    </div>
                </div>
                <div class="admin-table-card" data-stickers-admin></div>
            </section>

            <section class="admin-section" id="section-reports" data-section-panel="reports">
                <div class="admin-toolbar">
                    <div>
                        <strong>Segnalazioni</strong>
                        <small>Controlla report su Shitpost, Top Rimasti, Chat, Profili e Anti-Cheat.</small>
                    </div>
                    <div class="admin-toolbar-actions">
                        <select id="reportsSourceFilter" class="admin-input">
                            <option value="all">Tutte</option>
                            <option value="content">Contenuti</option>
                            <option value="chat">Chat</option>
                            <option value="profile">Profili</option>
                            <option value="anticheat">Anti-Cheat</option>
                        </select>
                        <select id="reportsStatusFilter" class="admin-input">
                            <option value="open">Aperte</option>
                            <option value="reviewed">Revisionate</option>
                            <option value="dismissed">Ignorate</option>
                            <option value="all">Tutte</option>
                        </select>
                    </div>
                </div>
                <div id="reportsTable" class="admin-table-card"></div>
                <div id="reportsPagination" class="admin-pagination"></div>
            </section>

            <section class="admin-section" id="section-appeals" data-section-panel="appeals">
                <div class="admin-toolbar">
                    <div>
                        <strong>Ricorsi</strong>
                        <small>Le richieste di rivedere un warn o un ban, con il provvedimento e lo storico dell'utente. Accolto: il warn si revoca o il ban si toglie. Respinto: l'utente riceve la tua risposta. Un ricorso per provvedimento.</small>
                    </div>
                </div>
                <div data-appeals-admin></div>
            </section>

            <section class="admin-section" id="section-alts" data-section-panel="alts">
                <div class="admin-toolbar">
                    <div>
                        <strong>Possibili alt / multi-account</strong>
                        <small>Account che hanno condiviso lo stesso IP in sessioni o accessi riusciti recenti. Clicca un account per aprire la scheda completa.</small>
                    </div>
                    <div class="admin-toolbar-actions">
                        <select id="altsDaysFilter" class="admin-input" aria-label="Finestra temporale">
                            <option value="7">Ultimi 7 giorni</option>
                            <option value="30">Ultimi 30 giorni</option>
                            <option value="60" selected>Ultimi 60 giorni</option>
                            <option value="90">Ultimi 90 giorni</option>
                            <option value="180">Ultimi 180 giorni</option>
                        </select>
                        <select id="altsSourceFilter" class="admin-input" aria-label="Fonte IP">
                            <option value="all" selected>Sessioni e login</option>
                            <option value="sessions">Solo sessioni</option>
                            <option value="logins">Solo login</option>
                        </select>
                        <button type="button" class="admin-btn admin-alt-filter-toggle" id="altsOnlyBannedBtn" aria-pressed="false">
                            <i class="fa-solid fa-ban"></i> Solo con bannati
                        </button>
                    </div>
                </div>
                <div class="admin-alts-kpis" id="altsKpis"></div>
                <div id="altsTable" class="admin-table-card"></div>
            </section>

            <section class="admin-section" id="section-logs" data-section-panel="logs">
                <div class="admin-toolbar">
                    <div><strong>Log admin</strong><small>Azioni recenti del pannello.</small></div>
                    <div class="admin-toolbar-actions">
                        <select id="logsCategoryFilter" class="admin-input" aria-label="Filtra categoria log">
                            <option value="all">Tutte le azioni</option>
                            <option value="moderation">Moderazione (Warn / Ban / Report)</option>
                            <option value="users">Utenti &amp; Saldi</option>
                            <option value="content">Contenuti, News &amp; Pagine</option>
                            <option value="games">Gacha, Duelli &amp; Shop</option>
                            <option value="system">Sistema &amp; Media</option>
                        </select>
                    </div>
                </div>
                <div id="logsTable" class="admin-table-card"></div>
            </section>

            <section class="admin-section" id="section-news" data-section-panel="news">
                <div class="admin-toolbar">
                    <div>
                        <strong>Novità</strong>
                        <small>Le notizie della finestra «News &amp; Changelog» della homepage: quando ne esce una nuova, si apre da sola a chi non l'ha ancora letta.</small>
                    </div>
                    <button type="button" class="admin-btn admin-btn--primary" id="createNewsBtn"><i class="fa-solid fa-plus"></i> Nuova</button>
                </div>
                <div class="admin-table-card" data-news-admin></div>
            </section>

            <section class="admin-section" id="section-rewind" data-section-panel="rewind">
                <div class="admin-toolbar">
                    <div><strong>Rewind</strong><small>Le due settimane in cui il Rewind è aperto a tutti, edizione per edizione, e chi l'ha già guardato. Fuori da quelle date lo vedono solo Premium e staff.</small></div>
                </div>
                <div class="admin-table-card" data-rewind-admin></div>
            </section>

            <section class="admin-section" id="section-apiapps" data-section-panel="apiapps">
                <div class="admin-toolbar">
                    <div><strong>App</strong><small>Le app degli utenti che usano «Collega con Cripsum». Verificarne una cambia solo la scritta nella pagina di consenso; sospenderla chiude subito tutti i collegamenti.</small></div>
                </div>
                <div class="admin-table-card" data-api-admin></div>
            </section>

            <section class="admin-section" id="section-godo" data-section-panel="godo">
                <div class="admin-toolbar">
                    <div><strong>GODO!</strong><small>Beta o aperto a tutti, premi in Godos e regole anti-farm, stanze aperte.</small></div>
                </div>
                <div class="admin-table-card" data-godo-admin></div>
            </section>

            <section class="admin-section" id="section-maintenance" data-section-panel="maintenance">
                <div class="admin-toolbar">
                    <div><strong>Manutenzione</strong><small>Chiude il sito a tutti tranne a chi scegli tu, con un motivo che legge chi arriva.</small></div>
                </div>
                <div class="admin-table-card" data-maintenance-admin></div>
            </section>

            <section class="admin-section" id="section-messages" data-section-panel="messages">
                <div class="admin-toolbar">
                    <div>
                        <strong>Centro Messaggi</strong>
                        <small>Invia comunicazioni ufficiali e assegna ricompense agli utenti.</small>
                    </div>
                    <div class="admin-toolbar-actions">
                        <button type="button" class="admin-btn" id="openEmailPreviewBtn">
                            <i class="fa-solid fa-envelope-open-text"></i> Anteprima Email
                        </button>
                        <button type="button" class="admin-btn admin-btn--primary" id="sendNewMessageBtn">
                            <i class="fa-solid fa-paper-plane"></i> Nuovo Messaggio
                        </button>
                    </div>
                </div>
                <div id="messagesTable" class="admin-table-card"></div>
            </section>

            <section class="admin-section" id="section-tickets" data-section-panel="tickets">
                <div class="admin-toolbar">
                    <div>
                        <strong>Ticket Supporto</strong>
                        <small>Gestisci e rispondi ai ticket di supporto inviati dagli utenti.</small>
                    </div>
                    <div class="admin-toolbar-actions">
                        <select id="ticketsStatusFilterAdmin" class="admin-input">
                            <option value="all">Tutti</option>
                            <option value="open">Aperti</option>
                            <option value="closed">Chiusi</option>
                        </select>
                    </div>
                </div>
                <div id="ticketsTable" class="admin-table-card"></div>
            </section>
        </section>
    </main>

    <div class="modal fade admin-modal" id="adminModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="adminModalTitle">Admin</h5>
                        <small id="adminModalSubtitle"></small>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Chiudi"></button>
                </div>
                <div class="modal-body" id="adminModalBody"></div>
                <div class="modal-footer" id="adminModalFooter"></div>
            </div>
        </div>
    </div>

    <div class="modal fade admin-modal" id="confirmModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="confirmTitle">Conferma</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Chiudi"></button>
                </div>
                <div class="modal-body" id="confirmBody"></div>
                <div class="modal-footer">
                    <button type="button" class="admin-btn" data-bs-dismiss="modal">Annulla</button>
                    <button type="button" class="admin-btn admin-btn--danger" id="confirmActionBtn">Conferma</button>
                </div>
            </div>
        </div>
    </div>

    <div class="admin-toast" id="adminToast" role="status" aria-live="polite"></div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-shell.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-users.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-shop.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-gacha.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-gacha-eventi.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-esports.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-pages.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-characters.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-community.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-cripsumpedia.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-appeals.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-alts.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-maintenance.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-rewind.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-api.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-news.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-emojis.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-stickers.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-duels.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-godo.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/cosmetics/cosmetics.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/cosmetics/fx.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/cosmetics/entrance.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/cosmetics/tryon.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-cosmetics.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-cosmetics-studio.js')); ?>"></script>
    <script src="<?php echo admin_h(cripsum_asset('/assets/admin-v2/admin-cosmetics-colori.js')); ?>"></script>
</body>

</html>
