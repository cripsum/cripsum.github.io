<?php
declare(strict_types=1);

/**
 * Titolo, descrizione e SEO di ogni pagina del sito, in italiano e in inglese.
 *
 * La chiave e' il file che gira, senza lingua e senza .php: 'tos' per
 * it/tos.php e en/tos.php, 'duelli/index' per it/duelli/index.php. La trova da
 * solo cripsum_og_route() (includes/og/route.php). Ogni riga:
 *
 *   it, en     [titolo, descrizione]. Una lingua che manca vuol dire che la
 *              pagina in quella lingua non esiste. Al titolo si aggiunge
 *              « - Cripsum™», tranne con 'raw'.
 *   raw        il titolo esce com'e' scritto
 *   path       il percorso dopo /it/ o /en/, se non e' uguale alla chiave;
 *              null quando lo sa solo la pagina (lo passa con $ogPaths)
 *   sub        i parametri che l'.htaccess prende dal percorso, nell'ordine:
 *              ['player'] fa /it/ohpy/<player>
 *   query      i parametri numerici che cambiano contenuto: ['post']
 *   global     pagina senza lingua nell'indirizzo
 *   login      si apre solo da collegati: ai bot delle anteprime si risponde
 *              con questi soli testi (includes/og/crawler.php)
 *   content    la funzione di includes/og/content.php che, per quei bot,
 *              legge dal database cosa c'e' adesso nella pagina
 *   card       l'immagine nel riquadro della card (includes/og/card.php); senza,
 *              la foto di Cripsum. false: niente card
 *   image      un'immagine pronta al posto della card (o di riserva, se c'e'
 *              anche card)
 *   robots     cosa dire ai motori di ricerca; senza, la pagina e' pubblica
 *              e stampa canonical e hreflang
 *   sitemap    [ogni quanto cambia, quanto conta]: la pagina sta in /sitemap.xml
 *              (includes/sitemap.php)
 *   noindex_if parametri che, se ci sono, rendono privata una pagina pubblica
 *   canonical  false: il canonical se lo stampa la pagina
 *   theme      false: niente theme-color
 *
 * Quello che una pagina imposta da se' ($ogMeta, $ogTitle, $ogDescription,
 * $ogImage, $ogUrl, $ogType) vince sempre: vedi includes/head-import.php.
 */

$private = 'noindex, nofollow';

return [
    // ── Pagine principali ────────────────────────────────────────────────────
    'home' => [
        'sitemap' => ['daily', '1.0'],
        'card' => false,
        'raw' => true,
        // index.html e' una pagina ferma: gli stessi testi li' sono scritti a mano.
        'it' => ['Cripsum™ — meme, edit, lootbox e profili della community', 'Homepage di Cripsum™. Edit, meme, gambling, profili custom, tanti giochi e tanto gooning.'],
        'en' => ['Cripsum™ — memes, edits, lootboxes and community profiles', 'Cripsum™ Homepage. Edits, memes, gambling, custom profiles, lots of games and plenty of gooning.'],
    ],
    'chisiamo' => [
        'sitemap' => ['monthly', '0.6'],
        'it' => ['Chi siamo', 'Il team di Cripsum™: editor, developer e gente strana che manda avanti il sito.'],
        'en' => ['About us', 'The Cripsum™ team: editors, developers and weird people keeping the site alive.'],
    ],
    'edits' => [
        'sitemap' => ['weekly', '0.8'],
        'card' => '/img/pfp choso2 cc.png',
        'sub' => ['edit'],
        'it' => ['Edits', 'Gli edit di Cripsum™: anime, giochi, influencer e meme.'],
        'en' => ['Edits', 'Cripsum™ edits: anime, games, influencers and memes.'],
    ],
    'ohpy' => [
        'sitemap' => ['weekly', '0.7'],
        'sub' => ['player'],
        'it' => ['Team OHPY', 'Il team di Cripsum™ su Counter-Strike 2.'],
        'en' => ['Team OHPY', 'The Cripsum™ Counter-Strike 2 team.'],
    ],
    'bot' => [
        'sitemap' => ['monthly', '0.6'],
        'card' => '/img/duelli/poppy.jpg',
        'sub' => ['guild', 'section'],
        'noindex_if' => ['guild'],
        'it' => ['Poppy', 'Il bot Discord di Cripsum™: moderazione, ticket, giveaway e altro per il tuo server.'],
        'en' => ['Poppy', 'The Cripsum™ Discord bot: moderation, tickets, giveaways and more for your server.'],
    ],
    'lore' => [
        'sitemap' => ['monthly', '0.6'],
        'raw' => true,
        'it' => ['La lore di cripsum.com', 'Le origini di cripsum.com, la sua evoluzione e la community.'],
        'en' => ['The cripsum.com lore', 'The origins of cripsum.com, its evolution and community.'],
    ],
    'donazioni' => [
        'it' => ['Donazioni', 'Le donazioni aiutano a mantenere il sito online e a portare avanti nuove funzioni. Sono completamente opzionali.'],
        'en' => ['Donations', 'Donations help keep the site online and bring new features. They are completely optional.'],
    ],
    'api-docs' => [
        'raw' => true,
        'it' => ['Cripsum™ API', 'Le API pubbliche di Cripsum™: profili, statistiche, personaggi, duelli, classifiche, e «Collega con Cripsum» per il tuo sito.'],
        'en' => ['Cripsum™ API', 'The public Cripsum™ API: profiles, stats, characters, duels, leaderboards, and "Connect with Cripsum" for your site.'],
    ],
    'opendata' => [
        'sitemap' => ['yearly', '0.3'],
        'it' => ['Opendata', 'Le ZTL di Cremona su una mappa.'],
    ],
    'tiktokpedia' => [
        'robots' => $private,
        'it' => ['TikTokpedia', 'L\'enciclopedia dei TikTok di Cripsum™.'],
        'en' => ['TikTokpedia', 'The encyclopedia of Cripsum™ TikToks.'],
    ],

    // ── Community ────────────────────────────────────────────────────────────
    'shitpost' => [
        'sitemap' => ['daily', '0.9'],
        'query' => ['post'],
        'it' => ['Shitpost', 'Meme, GIF e post della community.'],
        'en' => ['Shitpost', 'Memes, GIFs and posts from the community.'],
    ],
    'rimasti' => [
        'sitemap' => ['daily', '0.8'],
        'query' => ['post'],
        'it' => ['Top Rimasti', 'I post più votati dalla community.'],
        'en' => ['Top braindeads', 'The community\'s most voted posts.'],
    ],
    'cripsumpedia/index' => [
        'sitemap' => ['daily', '0.9'],
        'card' => '/img/chinese-essay-2.jpg',
        'raw' => true,
        'path' => 'cripsumpedia',
        'it' => ['Cripsumpedia - Cripsum', 'Cerca persone, eventi e meme di Cripsum.'],
        'en' => ['Cripsumpedia - Cripsum', 'Find Cripsum people, events and memes.'],
    ],
    'cripsumpedia/category' => [
        'card' => '/img/chinese-essay-2.jpg',
        'raw' => true,
        'path' => null,
        'it' => ['Cripsumpedia', 'Cerca persone, eventi e meme di Cripsum.'],
        'en' => ['Cripsumpedia', 'Find Cripsum people, events and memes.'],
    ],
    'cripsumpedia/entry' => [
        'raw' => true,
        'path' => null,
        'it' => ['Cripsumpedia', 'Cerca persone, eventi e meme di Cripsum.'],
        'en' => ['Cripsumpedia', 'Find Cripsum people, events and memes.'],
    ],
    'cripsumpedia/search' => ['robots' => $private, 'raw' => true, 'it' => ['Cerca - Cripsumpedia', 'Cerca persone, eventi e meme di Cripsum.'], 'en' => ['Search - Cripsumpedia', 'Find Cripsum people, events and memes.']],
    'cripsumpedia/scrivi' => ['robots' => $private, 'raw' => true, 'it' => ['Scrivi - Cripsumpedia', 'Scrivi una voce della Cripsumpedia.'], 'en' => ['Write - Cripsumpedia', 'Write a Cripsumpedia entry.']],
    'cripsumpedia/revisione' => ['robots' => $private, 'raw' => true, 'it' => ['Revisione - Cripsumpedia', 'Le proposte della Cripsumpedia da rivedere.'], 'en' => ['Review - Cripsumpedia', 'Cripsumpedia proposals to review.']],
    'cripsumpedia/cronologia' => ['robots' => $private, 'raw' => true, 'it' => ['Cronologia - Cripsumpedia', 'Le modifiche a una voce della Cripsumpedia.'], 'en' => ['History - Cripsumpedia', 'The edits made to a Cripsumpedia entry.']],

    // ── Gacha e negozio ──────────────────────────────────────────────────────
    'lootbox' => [
        'sitemap' => ['weekly', '0.8'],
        'card' => '/img/cassa.png',
        'login' => true,
        'content' => 'cripsum_og_lootbox',
        'it' => ['Lootbox', 'Apri lootbox e aggiungi personaggi alla tua collezione.'],
        'en' => ['Lootbox', 'Open lootboxes and add characters to your collection.'],
    ],
    // Laboratorio dello Shop Godos: solo staff, mai nei motori di ricerca.
    'shop-lab' => ['robots' => $private, 'login' => true, 'card' => false, 'it' => ['Laboratorio Shop Godos', 'Tutti i cosmetici dello Shop Godos a tutte le misure.'], 'en' => ['Godos Shop lab', 'Every Godos Shop cosmetic at every size.']],
    'shop' => [
        'sitemap' => ['monthly', '0.6'],
        'card' => '/img/godoshards.png',
        'login' => true,
        'it' => ['Shop Godos', 'Cornici, stili del nome, titoli ed effetti per il tuo profilo, una vetrina nuova ogni lunedì e le Godo Shards per le lootbox.'],
        'en' => ['Godos Shop', 'Frames, name styles, titles and effects for your profile, a new showcase every Monday and Godo Shards for the lootboxes.'],
    ],
    'inventario' => [
        'card' => '/img/waguri.jpeg',
        'login' => true,
        'image' => '/img/waguri.jpeg',
        'robots' => $private,
        'it' => ['Inventario', 'I personaggi che hai trovato e quelli che ti mancano.'],
        'en' => ['Inventory', 'The characters you found and the ones still missing.'],
    ],
    'negozio' => [
        'sitemap' => ['weekly', '0.6'],
        'sub' => ['prodotto'],
        'it' => ['Negozio', 'Prodotti che solo i più fichi oserebbero comprare.'],
        'en' => ['Shop', 'Products that only the coolest would dare to buy.'],
    ],
    'merch' => [
        'sitemap' => ['weekly', '0.6'],
        'card' => '/img/cappellino.jpg',
        'sub' => ['collezione', 'prodotto'],
        'it' => ['Merch', 'Le collezioni ufficiali (più o meno) dei personaggi di Cripsum™.'],
        'en' => ['Merch', 'The (more or less) official collections of Cripsum™ characters.'],
    ],
    'download' => [
        'sitemap' => ['weekly', '0.6'],
        'card' => '/img/dukedennis.jpg',
        'sub' => ['item'],
        'it' => ['Download', 'Scarica contenuti, file e robe del sito.'],
        'en' => ['Download', 'Download content, files and stuff from the site.'],
    ],
    'checkout' => ['robots' => $private, 'it' => ['Checkout', 'L\'ultimo passo prima di comprare dal negozio di Cripsum™.'], 'en' => ['Checkout', 'The last step before buying from the Cripsum™ shop.']],
    'confirm' => ['robots' => $private, 'it' => ['Ordine confermato', 'Il tuo ordine sul negozio di Cripsum™.'], 'en' => ['Order confirmed', 'Your order on the Cripsum™ shop.']],
    'checkout-premium' => ['login' => true, 'robots' => $private, 'raw' => true, 'it' => ['Cripsum™ Premium', 'Passa a Cripsum™ Premium o regalalo a un amico.'], 'en' => ['Cripsum™ Premium', 'Get Cripsum™ Premium or gift it to a friend.']],
    'animazione_personaggio' => ['robots' => $private, 'it' => ['Animazione personaggio', 'L\'animazione di pull di un personaggio.'], 'en' => ['Character preview', 'A character\'s pull animation.']],

    // ── Giochi ───────────────────────────────────────────────────────────────
    'gambling' => [
        'sitemap' => ['monthly', '0.6'],
        'login' => true,
        'it' => ['Gambling', 'Alimenta la tua gambling addiction in questo giochino da fichi.'],
        'en' => ['Gambling', 'Feed your gambling addiction in this cool little game.'],
    ],
    'achievements' => [
        'sitemap' => ['monthly', '0.5'],
        'card' => '/img/achievement-default.png',
        'login' => true,
        'image' => '/img/achievement-default.png',
        'it' => ['Achievement', 'Sblocca gli achievement del sito e guarda i tuoi progressi.'],
        'en' => ['Achievements', 'Unlock site achievements and track your progress.'],
    ],
    'missions' => [
        'sitemap' => ['weekly', '0.5'],
        'card' => '/img/godos.png',
        'login' => true,
        'it' => ['Missioni', 'Completa le missioni, guadagna Godos, sblocca ricompense. Nuove sfide ogni giorno.'],
        'en' => ['Missions', 'Complete missions, earn Godos, unlock rewards. New challenges every day.'],
    ],
    'rewind' => [
        'login' => true,
        // Dentro ci sono i dati di chi guarda. Quelli condivisi hanno i loro tag in rewind_public.php.
        'robots' => 'noindex',
        'raw' => true,
        'it' => ['Cripsum Rewind', 'Il tuo anno su Cripsum, raccontato in una storia.'],
        'en' => ['Cripsum Rewind', 'Your year on Cripsum, in one story.'],
    ],
    'subway' => [
        'login' => true,
        'robots' => $private,
        'it' => ['Subway Surfers', 'Gioca a Subway Surfers su Cripsum: 25 città World Tour, No-Coin Challenge con classifica, modalità allenamento e controlli configurabili.'],
        'en' => ['Subway Surfers', 'Play Subway Surfers on Cripsum: 25 World Tour cities, a ranked No-Coin Challenge, training mode and configurable controls.'],
    ],
    'pullspot' => [
        'login' => true,
        'it' => ['Pullspot', 'Indovina il personaggio Cripsum dalla musica della sua animazione di pull: sei tentativi, un frammento più lungo a ogni errore.'],
        'en' => ['Pullspot', 'Guess the Cripsum character from their pull animation track: six tries, a longer snippet after every miss.'],
    ],
    'animespot' => [
        'login' => true,
        'it' => ['Animespot', 'Indovina l\'anime dalla sua sigla: cinque tentativi, un frammento più lungo a ogni errore, cinque difficoltà.'],
        'en' => ['Animespot', 'Guess the anime from its opening or ending: five tries, a longer clip after every miss, five difficulties.'],
    ],
    'duelli/index' => [
        'card' => '/img/duelli/poppy.jpg',
        'login' => true,
        'path' => 'duelli/',
        'it' => ['Duelli', 'Metti in campo i tuoi personaggi e sfida gli altri.'],
        'en' => ['Duels', 'Field your characters and challenge the others.'],
    ],
    'duelli/torre' => [
        'card' => '/img/duelli/poppy.jpg',
        'login' => true,
        'it' => ['La Torre', 'Cento piani contro il bot, dal più facile al più difficile.'],
        'en' => ['The Tower', 'A hundred floors against the bot, from easiest to hardest.'],
    ],
    'duelli/squadra' => [
        'card' => '/img/duelli/poppy.jpg',
        'login' => true,
        'it' => ['Squadra - Duelli', 'Scegli i personaggi da mettere in campo nei Duelli.'],
        'en' => ['Team - Duels', 'Pick the characters to field in Duels.'],
    ],
    'duelli/stagione' => [
        'card' => '/img/duelli/poppy.jpg',
        'login' => true,
        'it' => ['Stagione - Duelli', 'La stagione Ranked dei Duelli: rango, punti e classifica.'],
        'en' => ['Season - Duels', 'The ranked Duels season: rank, points and leaderboard.'],
    ],
    'duelli/arena' => ['card' => '/img/duelli/poppy.jpg', 'login' => true, 'robots' => $private, 'it' => ['Duello', 'Una partita dei Duelli di Cripsum™.'], 'en' => ['Duel', 'A match in Cripsum™ Duels.']],
    'duelli/replay' => ['card' => '/img/duelli/poppy.jpg', 'login' => true, 'robots' => $private, 'it' => ['Replay - Duelli', 'Il replay di una partita dei Duelli di Cripsum™.'], 'en' => ['Replay - Duels', 'The replay of a Cripsum™ Duels match.']],
    'duelli/fine' => ['card' => '/img/duelli/poppy.jpg', 'login' => true, 'robots' => $private, 'it' => ['Fine partita - Duelli', 'Com\'è finita una partita dei Duelli di Cripsum™.'], 'en' => ['Match result - Duels', 'How a Cripsum™ Duels match ended.']],

    // ── Editing (solo owner; le pagine inglesi hanno ancora i testi italiani) ──
    'editing/home' => ['login' => true, 'robots' => $private, 'it' => ['Editing', 'Risorse per i tuoi progetti di editing.'], 'en' => ['Editing', 'Resources for your editing projects.']],
    'editing/audio' => ['login' => true, 'robots' => $private, 'it' => ['Audio - Editing', 'Libreria completa di effetti sonori e tracce musicali per i tuoi progetti.'], 'en' => ['Audio - Editing', 'A full library of sound effects and music tracks for your projects.']],
    'editing/clips' => ['login' => true, 'robots' => $private, 'it' => ['Clip & Flowframe - Editing', 'Materiale video di qualità e tool per la fluidità dei frame per creare edit professionali.'], 'en' => ['Clips & Flowframe - Editing', 'Quality footage and frame smoothing tools to make professional edits.']],
    'editing/downloads' => ['login' => true, 'robots' => $private, 'it' => ['Download - Editing', 'Software, plugin e strumenti essenziali per After Effects sempre aggiornati.'], 'en' => ['Downloads - Editing', 'Essential After Effects software, plugins and tools, always up to date.']],
    'editing/overlays' => ['login' => true, 'robots' => $private, 'it' => ['Overlay - Editing', 'Effetti visivi premium e overlay di alta qualità per arricchire i tuoi contenuti creativi.'], 'en' => ['Overlays - Editing', 'Premium visual effects and high quality overlays to enrich your creative content.']],
    'editing/projects' => ['login' => true, 'robots' => $private, 'it' => ['Progetti - Editing', 'File di progetto completi e template pronti all\'uso per accelerare il tuo processo creativo.'], 'en' => ['Projects - Editing', 'Complete project files and ready-made templates to speed up your creative process.']],
    'editing/tutorials' => ['login' => true, 'robots' => $private, 'it' => ['Tutorial & Preset - Editing', 'Impara le tecniche di editing più avanzate in After Effects e applica subito i preset professionali ai tuoi progetti.'], 'en' => ['Tutorials & Presets - Editing', 'Learn the most advanced After Effects editing techniques and apply professional presets to your projects.']],

    // ── GoonLand ─────────────────────────────────────────────────────────────
    'goonland/home' => ['login' => true, 'image' => '/img/raspberry-chan16gb.png', 'robots' => $private, 'raw' => true, 'it' => ['Cripsum™ GoonLand - Home', 'GoonLand è una sezione di Cripsum dove puoi goonare™ a volontà'], 'en' => ['Cripsum™ GoonLand - Home', 'Welcome to GoonLand: the place on Cripsum where you can goon as much as you want.']],
    'goonland/anime-girl-quiz' => ['image' => '/img/raspberry-chan16gb.png', 'robots' => $private, 'raw' => true, 'it' => ['Cripsum™ GoonLand - Waifu Quiz', 'Rispondi a 10 domande e trova la tua waifu ideale.'], 'en' => ['Cripsum™ GoonLand - Waifu Quiz', 'Answer 10 questions and find your ideal waifu.']],
    'goonland/goon-generator' => ['login' => true, 'robots' => $private, 'raw' => true, 'it' => ['Cripsum™ GoonLand - Goon Generator', 'Genera una foto, scaricala se vuoi e scala la classifica.'], 'en' => ['Cripsum™ GoonLand - Goon Generator', 'Generate an image, download your favorites, and climb the leaderboard.']],
    'goonland/smash-or-pass' => ['login' => true, 'robots' => $private, 'raw' => true, 'it' => ['Cripsum™ GoonLand - Smash or Pass', 'Ti esce un personaggio random. Tu decidi. Smash o pass.'], 'en' => ['Cripsum™ GoonLand - Smash or Pass', 'Get a random character and make your choice: Smash or Pass.']],

    // ── Supporto e pagine legali ─────────────────────────────────────────────
    'supporto' => [
        'sitemap' => ['monthly', '0.4'],
        'it' => ['Supporto', 'Contatti, ticket e risposte rapide ai problemi più comuni.'],
        'en' => ['Support', 'Contacts, tickets and quick answers to common issues.'],
    ],
    'tos' => [
        'sitemap' => ['yearly', '0.3'],
        'it' => ['Termini di servizio', 'Le regole per usare Cripsum™, comprare Premium e Godo Shards e stare nella community.'],
        'en' => ['Terms of Service', 'The rules for using Cripsum™, buying Premium and Godo Shards and being part of the community.'],
    ],
    'privacy' => [
        'sitemap' => ['yearly', '0.3'],
        'it' => ['Informativa privacy', 'Quali dati raccogliamo su Cripsum™, perché, con chi li condividiamo e come puoi controllarli.'],
        'en' => ['Privacy Policy', 'What data we collect on Cripsum™, why, who we share it with and how you can control it.'],
    ],
    'cookie' => [
        'sitemap' => ['yearly', '0.2'],
        'it' => ['Cookie policy', 'Quali cookie e strumenti simili usa Cripsum™ e come puoi gestirli.'],
        'en' => ['Cookie Policy', 'Which cookies and similar tools Cripsum™ uses and how you can manage them.'],
    ],
    'chat-policy' => [
        'sitemap' => ['yearly', '0.2'],
        'it' => ['Linee guida chat', 'Regole semplici per tenere la chat leggibile e sicura per tutti.'],
        'en' => ['Chat Policy', 'Simple rules to keep the chat readable and safe for everyone.'],
    ],
    'status' => [
        'global' => true,
        'robots' => 'noindex',
        'it' => ['Stato dei servizi', 'Stato in tempo reale dei servizi Cripsum: sito, database, API e bot Discord.'],
    ],

    // ── Accesso ──────────────────────────────────────────────────────────────
    'accedi' => ['robots' => $private, 'it' => ['Accedi', 'Entra nel tuo account Cripsum™.'], 'en' => ['Log in', 'Log in to your Cripsum™ account.']],
    'registrati' => ['robots' => $private, 'it' => ['Registrati', 'Crea il tuo account Cripsum™.'], 'en' => ['Sign up', 'Create your Cripsum™ account.']],
    'conferma-registrazione' => ['robots' => $private, 'it' => ['Conferma registrazione', 'L\'ultimo passo per creare il tuo account Cripsum™.'], 'en' => ['Confirm sign up', 'The last step to create your Cripsum™ account.']],
    'confirm-google-password' => ['robots' => $private, 'it' => ['Conferma l\'accesso', 'Conferma l\'accesso al tuo account Cripsum™.'], 'en' => ['Confirm sign in', 'Confirm the sign in to your Cripsum™ account.']],
    'imposta_password' => ['robots' => $private, 'it' => ['Imposta password', 'Imposta la password del tuo account Cripsum™.'], 'en' => ['Set password', 'Set the password of your Cripsum™ account.']],
    'password-dimenticata' => ['robots' => $private, 'it' => ['Password dimenticata', 'Recupera la password del tuo account Cripsum™.'], 'en' => ['Forgot password', 'Recover the password of your Cripsum™ account.']],
    'invia_link' => ['robots' => $private, 'path' => 'password-dimenticata', 'it' => ['Password dimenticata', 'Recupera la password del tuo account Cripsum™.'], 'en' => ['Forgot password', 'Recover the password of your Cripsum™ account.']],
    'reset_password' => ['robots' => $private, 'it' => ['Nuova password', 'Scegli una nuova password per il tuo account Cripsum™.'], 'en' => ['New password', 'Choose a new password for your Cripsum™ account.']],
    'salva_nuova_password' => ['robots' => $private, 'path' => 'reset_password', 'it' => ['Nuova password', 'Scegli una nuova password per il tuo account Cripsum™.'], 'en' => ['New password', 'Choose a new password for your Cripsum™ account.']],
    'verifica-2fa' => ['robots' => $private, 'it' => ['Verifica 2FA', 'Conferma che sei tu con il codice di verifica.'], 'en' => ['2FA verification', 'Confirm it is you with the verification code.']],
    'verifica-email' => ['robots' => $private, 'it' => ['Verifica email', 'Conferma l\'indirizzo email del tuo account Cripsum™.'], 'en' => ['Email verification', 'Confirm the email address of your Cripsum™ account.']],
    'oauth/authorize' => ['robots' => $private, 'global' => true, 'it' => ['Collega con Cripsum', 'Collega il tuo account Cripsum™ a un altro sito.'], 'en' => ['Connect with Cripsum', 'Connect your Cripsum™ account to another site.']],

    // ── Account ──────────────────────────────────────────────────────────────
    'impostazioni' => ['login' => true, 'robots' => $private, 'it' => ['Impostazioni', 'Profilo, sicurezza, notifiche e dati del tuo account.'], 'en' => ['Account settings', 'Your account\'s profile, security, notifications and data.']],
    'inbox' => ['login' => true, 'robots' => $private, 'it' => ['Posta', 'Comunicazioni del sito, premi da riscattare e ticket di supporto.'], 'en' => ['Inbox', 'Site announcements, rewards to claim and support tickets.']],
    'amici' => ['login' => true, 'robots' => $private, 'it' => ['Amici', 'I tuoi amici su Cripsum: richieste, persone suggerite e ricerca utenti.'], 'en' => ['Friends', 'Your friends on Cripsum: requests, suggested people and user search.']],
    'chat' => ['login' => true, 'robots' => $private, 'it' => ['Chat', 'Le tue chat private e di gruppo su Cripsum.'], 'en' => ['Chats', 'Your private and group chats on Cripsum.']],
    'global-chat' => ['login' => true, 'robots' => $private, 'it' => ['Chat Globale', 'La chat globale è uno spazio comune: rispetta gli altri, niente spam, niente contenuti pericolosi o per adulti.'], 'en' => ['Global Chat', 'The global chat is a shared space: respect others, no spam, no harmful or adult content.']],
    'edit-profile' => ['card' => '/img/profili2.png', 'login' => true, 'robots' => $private, 'it' => ['Modifica profilo', 'Crea la tua bio o il tuo portfolio.'], 'en' => ['Edit profile', 'Build your bio or portfolio.']],
    'candidatura-chisiamo' => ['login' => true, 'robots' => $private, 'it' => ['Candidatura Chi siamo', 'Manda i dati per apparire nella pagina Chi siamo. Ti rispondiamo nella posta del sito.'], 'en' => ['About us application', 'Send your details to appear on the About us page. We will reply in the site inbox.']],
    'banned' => ['robots' => $private, 'it' => ['Account sospeso', 'Il tuo account Cripsum™ è sospeso.'], 'en' => ['Account banned', 'Your Cripsum™ account is banned.']],
    'admin' => ['robots' => $private, 'it' => ['Admin', 'Il pannello dello staff di Cripsum™.'], 'en' => ['Admin', 'The Cripsum™ staff panel.']],

    // ── Profili e bio.cripsum.com (titolo, testo e indirizzo li danno loro) ──
    'profile' => ['card' => false, 'global' => true, 'canonical' => false, 'theme' => false, 'it' => ['Profilo', 'Profilo pubblico su Cripsum™.'], 'en' => ['Profile', 'Public profile on Cripsum™.']],
    'bio/index' => ['global' => true, 'raw' => true, 'path' => null, 'it' => ['bio.cripsum.com', 'Una pagina con la tua musica, i tuoi colori e tutti i tuoi link.'], 'en' => ['bio.cripsum.com', 'A page with your music, your colours and all your links.']],
    'bio/esplora' => ['global' => true, 'raw' => true, 'path' => null, 'it' => ['Esplora', 'Le pagine della community di Cripsum.'], 'en' => ['Explore', 'The pages of Cripsum\'s community.']],
    'bio/editor' => ['card' => '/img/profili2.png', 'login' => true, 'global' => true, 'robots' => $private, 'it' => ['Modifica profilo', 'Crea la tua bio o il tuo portfolio.'], 'en' => ['Edit profile', 'Build your bio or portfolio.']],
];
