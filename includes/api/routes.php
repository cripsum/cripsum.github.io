<?php
declare(strict_types=1);

/**
 * API pubbliche v1 — l'elenco delle rotte. E' l'unico: da qui nascono gli
 * indirizzi, i controlli sui parametri, OpenAPI e la documentazione.
 *
 * Una rotta nuova: una riga qui, la funzione nel suo file, e l'esempio in
 * examples.it.json / examples.en.json (si rifanno con lo strumento di prova).
 */

/** Gli scope dei token, tutti in sola lettura. */
const API_SCOPES = [
    'profile:read' => ['Profilo', 'Profile', 'Il tuo profilo, anche se non è visibile a tutti', 'Your profile, even if it is not public'],
    'games:read' => ['Giochi', 'Games', 'Duelli, Torre, minigiochi e achievement', 'Duels, Tower, minigames and achievements'],
    'inventory:read' => ['Inventario', 'Inventory', 'I tuoi personaggi e la cronologia delle pull', 'Your characters and pull history'],
    'economy:read' => ['Economia', 'Economy', 'Godos, Godoshards, Frammenti, pity e missioni', 'Godos, Godoshards, Frammenti, pity and missions'],
];

/** I gruppi della documentazione, nell'ordine dell'indice. */
const API_GROUPS = [
    'users' => ['Utenti', 'Users', 'Profili e statistiche di chi li mostra a tutti.', 'Profiles and stats of users who make them public.'],
    'me' => ['Il tuo account', 'Your account', 'I dati di chi ha dato il token. Non passano mai dalla cache.', 'The data of the token owner. Never cached.'],
    'gacha' => ['Personaggi e Lootbox', 'Characters and Lootbox', 'Il catalogo, i banner e le probabilità vere.', 'The catalog, the banners and the real odds.'],
    'duels' => ['Duelli e Torre', 'Duels and Tower', 'Stagioni, sfida del giorno, kit e regole.', 'Seasons, daily challenge, kits and rules.'],
    'leaderboards' => ['Classifiche', 'Leaderboards', 'Ci sta solo chi ha il profilo visibile a tutti e le statistiche accese.', 'Only users with a public profile and stats turned on.'],
    'achievements' => ['Achievement', 'Achievements', 'Quelli segreti restano coperti.', 'Secret ones stay hidden.'],
    'community' => ['Community', 'Community', 'Cripsumpedia, Shitpost, Top Rimasti e Team Ohpy.', 'Cripsumpedia, Shitpost, Top Rimasti and Team Ohpy.'],
    'site' => ['Sito', 'Site', 'Novità, numeri e stato dei servizi.', 'News, numbers and service status.'],
];

function api_routes(): array
{
    static $routes = null;
    if ($routes !== null) {
        return $routes;
    }

    $rarities = ['theone', 'segreto', 'speciale', 'leggendario', 'epico', 'raro', 'comune'];
    $user = ['user' => ['type' => 'string', 'required' => true, 'in' => 'path', 'max' => 40, 'example' => 'cripsum',
        'text' => ['Username o alias, id:42 oppure discord:123456789012345678.', 'Username or alias, id:42 or discord:123456789012345678.']]];
    $page = static fn(int $default = 20): array => [
        'page' => ['type' => 'int', 'min' => 1, 'max' => 10000, 'default' => 1, 'text' => ['Pagina.', 'Page.']],
        'limit' => ['type' => 'int', 'min' => 1, 'max' => 100, 'default' => $default, 'text' => ['Quanti per pagina, al massimo 100.', 'How many per page, up to 100.']],
    ];
    $rarity = ['rarity' => ['type' => 'enum', 'values' => $rarities, 'text' => ['Solo questa rarità.', 'Only this rarity.']]];
    $category = ['category' => ['type' => 'string', 'max' => 100, 'pattern' => '/^[a-z0-9_-]+$/', 'text' => ['Chiave della categoria.', 'Category key.']]];
    $q = ['q' => ['type' => 'string', 'max' => 60, 'text' => ['Testo da cercare.', 'Text to search.']]];
    $inventory = $rarity + $category + ['sort' => ['type' => 'enum', 'values' => ['rarity', 'recent', 'name', 'level', 'copies'], 'default' => 'rarity', 'text' => ['Ordine.', 'Order.']]] + $page();
    $matches = ['matches' => ['type' => 'int', 'min' => 0, 'max' => 30, 'default' => 10, 'text' => ['Quante partite recenti.', 'How many recent matches.']]];
    $achievements = [
        'status' => ['type' => 'enum', 'values' => ['all', 'unlocked', 'locked'], 'default' => 'unlocked', 'text' => ['Quali.', 'Which ones.']],
        'category' => ['type' => 'enum', 'values' => ['esplorazione', 'gacha', 'giochi', 'duelli', 'social', 'contenuti', 'progressione', 'account'], 'text' => ['Solo questa categoria.', 'Only this category.']],
    ] + $page(50);
    $tier = ['type' => 'enum', 'values' => ['bronzo', 'argento', 'oro', 'platino', 'diamante'], 'text' => ['Solo questo livello.', 'Only this tier.']];
    $id = static fn(string $it, string $en, int $example): array => ['id' => ['type' => 'int', 'required' => true, 'in' => 'path', 'min' => 1, 'max' => 99999999, 'example' => (string)$example, 'text' => [$it, $en]]];

    $list = [
        // ── Utenti ──────────────────────────────────────────────────────────
        ['users.profile', '/users/{user}', 60, 'users', 'users', $user, ['Profilo', 'Profile'],
            ['Nome, bio, badge, social, link e account Discord collegato, secondo quello che mostra nel profilo.', 'Name, bio, badges, socials, links and linked Discord account, following the profile settings.']],
        ['users.summary', '/users/{user}/summary', 60, 'users', 'users', $user, ['Riassunto', 'Summary'],
            ['Le cifre principali di tutti i giochi in una sola risposta: comodo per card e widget.', 'The main figures of every game in one response: handy for cards and widgets.']],
        ['users.presence', '/users/{user}/presence', 15, 'users', 'users', $user, ['Presenza Discord', 'Discord presence'],
            ['Stato e attività su Discord, se l\'account è collegato e mostrato nel profilo.', 'Discord status and activities, if the account is linked and shown on the profile.']],
        ['users.gacha', '/users/{user}/gacha', 60, 'users', 'users', $user, ['Lootbox', 'Lootbox'],
            ['Lootbox aperte, personaggi trovati per rarità, 50/50, preferiti e vetrina.', 'Boxes opened, characters found by rarity, 50/50, favorites and showcase.']],
        ['users.inventory', '/users/{user}/inventory', 60, 'users', 'users', $user + $inventory, ['Inventario', 'Inventory'],
            ['I personaggi che ha, con copie e livello. Quelli segreti restano coperti.', 'The characters they own, with copies and level. Secret ones stay hidden.']],
        ['users.duels', '/users/{user}/duels', 60, 'users', 'users', $user + $matches, ['Duelli e Torre', 'Duels and Tower'],
            ['Rating, stagione, squadra, Torre e ultime partite.', 'Rating, season, team, Tower and recent matches.']],
        ['users.games', '/users/{user}/games', 60, 'users', 'users', $user, ['Minigiochi', 'Minigames'],
            ['Subway Runner, AnimeSpot, PullSpot e daily di Discord.', 'Subway Runner, AnimeSpot, PullSpot and Discord daily.']],
        ['users.achievements', '/users/{user}/achievements', 60, 'users', 'users', $user + $achievements, ['Achievement', 'Achievements'],
            ['Sbloccati, punti, rango e serie.', 'Unlocked ones, points, rank and series.']],

        // ── Il tuo account ──────────────────────────────────────────────────
        ['me.profile', '/me', 0, 'me', 'users', [], ['Profilo', 'Profile'],
            ['Il tuo profilo e le informazioni sul token che stai usando.', 'Your profile and details about the token you are using.'], 'profile:read'],
        ['me.summary', '/me/summary', 0, 'me', 'users', [], ['Riassunto', 'Summary'],
            ['Come il riassunto pubblico, anche col profilo privato.', 'Like the public summary, even with a private profile.'], 'games:read'],
        ['me.gacha', '/me/gacha', 0, 'me', 'users', [], ['Lootbox', 'Lootbox'],
            ['Le tue Lootbox, con i personaggi segreti che hai.', 'Your boxes, including the secret characters you own.'], 'inventory:read'],
        ['me.inventory', '/me/inventory', 0, 'me', 'users', $inventory, ['Inventario', 'Inventory'],
            ['Tutti i tuoi personaggi.', 'All your characters.'], 'inventory:read'],
        ['me.pulls', '/me/pulls', 0, 'me', 'users', $page(), ['Cronologia pull', 'Pull history'],
            ['Le tue pull dalla più recente, con pity ed esito del 50/50.', 'Your pulls from the latest, with pity and 50/50 outcome.'], 'inventory:read'],
        ['me.duels', '/me/duels', 0, 'me', 'users', $matches, ['Duelli e Torre', 'Duels and Tower'],
            ['I tuoi duelli.', 'Your duels.'], 'games:read'],
        ['me.games', '/me/games', 0, 'me', 'users', [], ['Minigiochi', 'Minigames'],
            ['I tuoi minigiochi, ClickGoon compreso.', 'Your minigames, ClickGoon included.'], 'games:read'],
        ['me.achievements', '/me/achievements', 0, 'me', 'users', $achievements, ['Achievement', 'Achievements'],
            ['I tuoi achievement, con i progressi di quelli che mancano.', 'Your achievements, with progress on the missing ones.'], 'games:read'],
        ['me.economy', '/me/economy', 0, 'me', 'users', [], ['Economia', 'Economy'],
            ['Saldi, pity e missioni di oggi e della settimana.', 'Balances, pity and the missions of the day and week.'], 'economy:read'],

        // ── Personaggi e Lootbox ────────────────────────────────────────────
        ['characters.list', '/characters', 300, 'gacha', 'characters', $q + $rarity + $category + ['limited' => ['type' => 'bool', 'text' => ['Solo limitati (true) o solo non limitati (false).', 'Only limited (true) or only non limited (false).']]] + $page(50), ['Catalogo', 'Catalog'],
            ['I personaggi del catalogo. Dei segreti si vedono solo rarità e categoria.', 'The catalog characters. Secret ones only show rarity and category.']],
        ['characters.categories', '/characters/categories', 300, 'gacha', 'characters', [], ['Categorie', 'Categories'],
            ['Le categorie con quanti personaggi hanno.', 'The categories with how many characters they have.']],
        ['characters.rarities', '/characters/rarities', 300, 'gacha', 'characters', [], ['Rarità', 'Rarities'],
            ['Le rarità, dalla più alta, con peso e colore.', 'The rarities, highest first, with weight and color.']],
        ['characters.get', '/characters/{id}', 300, 'gacha', 'characters', $id('Id del personaggio.', 'Character id.', 1), ['Un personaggio', 'One character'],
            ['La scheda, quanti lo hanno e la percentuale di giocatori.', 'The sheet, how many own it and the share of players.']],
        ['gacha.banners', '/gacha/banners', 300, 'gacha', 'characters', ['status' => ['type' => 'enum', 'values' => ['current', 'active', 'upcoming', 'ended', 'all'], 'default' => 'current', 'text' => ['current: attivi e annunciati.', 'current: active and announced.']]], ['Banner', 'Banners'],
            ['I banner con costi, featured, pity e date.', 'Banners with costs, featured characters, pity and dates.']],
        ['gacha.banner', '/gacha/banners/{key}', 300, 'gacha', 'characters', ['key' => ['type' => 'string', 'required' => true, 'in' => 'path', 'max' => 60, 'pattern' => '/^[A-Za-z0-9_-]+$/', 'example' => 'standard', 'text' => ['Chiave del banner.', 'Banner key.']]], ['Un banner', 'One banner'],
            ['Anche le probabilità vere di ogni rarità e di ogni personaggio.', 'Also the real odds of each rarity and character.']],
        ['gacha.events', '/gacha/events', 60, 'gacha', 'characters', [], ['In corso adesso', 'Happening now'],
            ['Banner evento, stagione dei duelli e sfida del giorno.', 'Event banners, duel season and daily challenge.']],

        // ── Duelli e Torre ──────────────────────────────────────────────────
        ['duels.season', '/duels/season', 60, 'duels', 'duels', [], ['Stagione in corso', 'Current season'],
            ['Date, giocatori e premi della stagione.', 'Dates, players and rewards of the season.']],
        ['duels.season_get', '/duels/seasons/{number}', 60, 'duels', 'duels', ['number' => ['type' => 'int', 'required' => true, 'in' => 'path', 'min' => 1, 'max' => 9999, 'example' => '1', 'text' => ['Numero della stagione.', 'Season number.']]] + $page(), ['Una stagione', 'One season'],
            ['La classifica di una stagione, anche di quelle chiuse.', 'The ranking of a season, closed ones included.']],
        ['duels.daily', '/duels/daily', 60, 'duels', 'duels', [], ['Sfida di oggi', 'Today\'s challenge'],
            ['Avversari, regole, obiettivo e i primi venti.', 'Opponents, rules, goal and the top twenty.']],
        ['duels.daily_get', '/duels/daily/{date}', 60, 'duels', 'duels', ['date' => ['type' => 'date', 'required' => true, 'in' => 'path', 'example' => '2026-12-01', 'text' => ['Giorno, AAAA-MM-GG. Mai nel futuro.', 'Day, YYYY-MM-DD. Never in the future.']]], ['Sfida di un giorno', 'Challenge of a day'],
            ['Una sfida passata, con la sua classifica.', 'A past challenge, with its ranking.']],
        ['duels.characters', '/duels/characters', 300, 'duels', 'duels', ['role' => ['type' => 'enum', 'values' => ['tank', 'bruiser', 'dps', 'burst dps', 'sub dps', 'support', 'healer', 'controller', 'debuffer', 'buffer'], 'text' => ['Solo questo ruolo.', 'Only this role.']], 'trait' => ['type' => 'string', 'max' => 60, 'pattern' => '/^[A-Za-z0-9_-]+$/', 'text' => ['Chiave del legame.', 'Trait key.']]] + $page(50), ['Personaggi giocabili', 'Playable characters'],
            ['Ruolo, costo e legami di ogni personaggio giocabile.', 'Role, cost and traits of every playable character.']],
        ['duels.character', '/duels/characters/{id}', 300, 'duels', 'duels', $id('Id del personaggio.', 'Character id.', 1), ['Kit di un personaggio', 'Character kit'],
            ['Statistiche al livello 1 e al massimo, mosse e passiva.', 'Stats at level 1 and max, moves and passive.']],
        ['duels.traits', '/duels/traits', 300, 'duels', 'duels', [], ['Legami', 'Traits'],
            ['I legami, i bonus e chi ne fa parte.', 'Traits, bonuses and their members.']],
        ['duels.rules', '/duels/rules', 300, 'duels', 'duels', [], ['Regole', 'Rules'],
            ['Regole della partita, statistiche dei ruoli e costi.', 'Match rules, role stats and costs.']],
        ['duels.terrains', '/duels/terrains', 300, 'duels', 'duels', [], ['Terreni', 'Terrains'],
            ['I terreni e cosa fanno.', 'Terrains and what they do.']],
        ['tower', '/tower', 60, 'duels', 'duels', [], ['La Torre', 'The Tower'],
            ['Settori, regole speciali e il piano più alto raggiunto.', 'Sectors, special rules and the highest floor reached.']],

        // ── Classifiche ─────────────────────────────────────────────────────
        ['leaderboards.list', '/leaderboards', 60, 'leaderboards', 'boards', [], ['Elenco', 'List'],
            ['Le classifiche che ci sono e i loro periodi.', 'The available leaderboards and their periods.']],
        ['leaderboards.get', '/leaderboards/{type}', 60, 'leaderboards', 'boards', [
            'type' => ['type' => 'enum', 'required' => true, 'in' => 'path', 'values' => ['pulls', 'collection', 'achievements', 'missions', 'views', 'duels', 'tower', 'daily', 'subway', 'animespot', 'pullspot', 'godos', 'shards'], 'example' => 'duels', 'text' => ['Quale classifica.', 'Which leaderboard.']],
            'period' => ['type' => 'enum', 'values' => ['all', 'week', 'month'], 'default' => 'all', 'text' => ['Ultimi 7 giorni, 30 giorni o sempre. Non tutte li hanno.', 'Last 7 days, 30 days or all time. Not every one has them.']],
        ] + $page(), ['Una classifica', 'One leaderboard'],
            ['A pari valore, stesso posto. Nella Torre viene prima chi c\'è arrivato prima.', 'Same value, same position. In the Tower, whoever got there first comes first.']],

        // ── Achievement ─────────────────────────────────────────────────────
        ['achievements.list', '/achievements', 300, 'achievements', 'achievements', ['category' => $achievements['category'], 'tier' => $tier] + $page(50), ['Catalogo', 'Catalog'],
            ['Gli achievement con punti, livello e quanti li hanno.', 'Achievements with points, tier and how many own them.']],
        ['achievements.get', '/achievements/{id}', 300, 'achievements', 'achievements', $id('Id dell\'achievement.', 'Achievement id.', 1), ['Un achievement', 'One achievement'],
            ['Un solo achievement.', 'A single achievement.']],

        // ── Community ───────────────────────────────────────────────────────
        ['cripsumpedia.list', '/cripsumpedia', 300, 'community', 'community', $q + ['type' => ['type' => 'enum', 'values' => ['person', 'event', 'meme'], 'text' => ['Persone, eventi o meme.', 'People, events or memes.']], 'tag' => ['type' => 'string', 'max' => 140, 'pattern' => '/^[a-z0-9_-]+$/', 'text' => ['Slug di un tag.', 'Tag slug.']], 'sort' => ['type' => 'enum', 'values' => ['recent', 'title', 'popular'], 'default' => 'recent', 'text' => ['Ordine.', 'Order.']]] + $page(), ['Cripsumpedia', 'Cripsumpedia'],
            ['Le voci pubblicate.', 'Published entries.']],
        ['cripsumpedia.get', '/cripsumpedia/{type}/{slug}', 300, 'community', 'community', [
            'type' => ['type' => 'enum', 'required' => true, 'in' => 'path', 'values' => ['person', 'event', 'meme'], 'example' => 'person', 'text' => ['Tipo di voce.', 'Entry type.']],
            'slug' => ['type' => 'string', 'required' => true, 'in' => 'path', 'max' => 190, 'pattern' => '/^[A-Za-z0-9_-]+$/', 'example' => 'cripsum', 'text' => ['Slug della voce.', 'Entry slug.']],
        ], ['Una voce', 'One entry'],
            ['Testo, citazioni, relazioni e alias.', 'Text, quotes, relations and aliases.']],
        ['posts.list', '/posts/{type}', 60, 'community', 'community', [
            'type' => ['type' => 'enum', 'required' => true, 'in' => 'path', 'values' => ['shitpost', 'toprimasti'], 'example' => 'shitpost', 'text' => ['Quale sezione.', 'Which section.']],
        ] + $q + ['tag' => ['type' => 'string', 'max' => 40, 'text' => ['Un tag.', 'A tag.']], 'sort' => ['type' => 'enum', 'values' => ['recent', 'top'], 'default' => 'recent', 'text' => ['Ordine.', 'Order.']], 'spoiler' => ['type' => 'bool', 'default' => false, 'text' => ['true: anche i post segnati spoiler.', 'true: include posts marked as spoiler.']]] + $page(), ['Post', 'Posts'],
            ['I post approvati di Shitpost e Top Rimasti.', 'Approved posts of Shitpost and Top Rimasti.']],
        ['posts.get', '/posts/{type}/{id}', 60, 'community', 'community', [
            'type' => ['type' => 'enum', 'required' => true, 'in' => 'path', 'values' => ['shitpost', 'toprimasti'], 'example' => 'shitpost', 'text' => ['Quale sezione.', 'Which section.']],
        ] + $id('Id del post.', 'Post id.', 1), ['Un post', 'One post'],
            ['Un solo post.', 'A single post.']],
        ['esports.ohpy', '/esports/ohpy', 300, 'community', 'community', [], ['Team Ohpy', 'Team Ohpy'],
            ['Squadra, giocatori e palmarès.', 'Team, players and trophies.']],

        // ── Sito ────────────────────────────────────────────────────────────
        ['news.list', '/news', 300, 'site', 'community', $page(), ['Novità', 'News'],
            ['Le novità pubblicate, dalla più recente.', 'Published news, latest first.']],
        ['site.stats', '/stats', 300, 'site', 'site', [], ['Numeri del sito', 'Site numbers'],
            ['Utenti, Lootbox, duelli e post. Lo stesso di /site/stats.', 'Users, boxes, duels and posts. Same as /site/stats.']],
        ['site.stats2', '/site/stats', 300, 'site', 'site', [], ['Numeri del sito', 'Site numbers'], ['', ''], null, true],
        ['site.status', '/status', 30, 'site', 'status', [], ['Stato dei servizi', 'Service status'],
            ['Come stanno adesso, uptime a 90 giorni e problemi recenti.', 'Current state, 90 day uptime and recent incidents.']],
    ];

    // Le funzioni: un nome solo, api_<id con _ al posto dei punti>.
    $handlers = [
        'users.profile' => 'api_users_profile', 'me.profile' => 'api_me_profile', 'characters.get' => 'api_characters_get',
        'gacha.banners' => 'api_banners_list', 'gacha.banner' => 'api_banners_get', 'gacha.events' => 'api_gacha_events',
        'duels.season_get' => 'api_duels_season_get', 'duels.daily_get' => 'api_duels_daily', 'tower' => 'api_tower',
        'cripsumpedia.list' => 'api_pedia_list', 'cripsumpedia.get' => 'api_pedia_get', 'site.stats2' => 'api_site_stats',
    ];

    $routes = [];
    foreach ($list as $r) {
        $routes[$r[0]] = [
            'id' => $r[0], 'path' => $r[1], 'ttl' => $r[2], 'group' => $r[3], 'file' => $r[4], 'params' => $r[5], 'title' => $r[6], 'text' => $r[7],
            'scope' => $r[8] ?? null, 'hidden' => $r[9] ?? false, 'search' => isset($r[5]['q']),
            'handler' => $handlers[$r[0]] ?? 'api_' . str_replace('.', '_', $r[0]),
        ];
    }

    return $routes;
}

/** Le rotte di un gruppo, per la documentazione. */
function api_routes_in(string $group): array
{
    return array_filter(api_routes(), static fn(array $r): bool => $r['group'] === $group && !$r['hidden']);
}
