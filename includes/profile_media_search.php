<?php

/**
 * Fonti esterne per le sezioni "preferiti" del profilo e per il brano del
 * player. L'endpoint e' api/profile/media_search.php: qui ci sono solo le
 * chiamate e la conversione dei risultati, senza sessione ne' database, cosi'
 * si possono provare da riga di comando quando una fonte cambia idea.
 *
 * Quattro tipi, ognuno con le sue fonti. Tutte pubbliche e senza chiave: una
 * chiave da rinnovare a mano sarebbe una sezione del profilo che un giorno
 * smette di funzionare senza che nessuno se ne accorga.
 *
 *   game   Steam (solo giochi, con i dettagli del negozio) + Wikipedia per
 *          quello che Steam non vende
 *   watch  AniList per gli anime + Cinemeta per film e serie
 *   music  iTunes Search, che porta anche la copertina
 *   read   AniList per manga e light novel + OpenLibrary per i libri
 *
 * Ogni ricerca fa al massimo due giri: nel primo tutte le fonti insieme, nel
 * secondo i dettagli di quello che si e' trovato. Poi pms_finish() unisce i
 * doppioni, mette in cima il titolo cercato e in fondo chi non ha copertina.
 *
 * Scelte e trappole (provate il 20 settembre e il 22 dicembre 2026):
 * - `storesearch` di Steam mescola ai giochi i DLC e le colonne sonore, che
 *   non hanno copertina: si usa solo se la ricerca per categoria non risponde.
 * - La copertina verticale dei giochi recenti non sta piu' all'indirizzo
 *   `library_600x900.jpg`: il nome vero lo dice IStoreBrowseService/GetItems.
 * - Wikipedia senza `pilicense=any` nasconde le copertine (non sono libere), e
 *   quella italiana ha spesso una schermata: si preferisce l'immagine della
 *   pagina inglese dello stesso gioco.
 * - Jikan risponde 504 a intermittenza, AniList no: gli anime arrivano da li'.
 * - AniList con `type: MANGA` restituisce anche le light novel (`format:
 *   NOVEL`), quindi manga e LN vengono dalla stessa richiesta.
 * - Google Books risponde 429 dagli IP condivisi anche senza chiave: per i
 *   libri si usa OpenLibrary.
 * - Le anteprime audio di iTunes non si usano: Apple le concede solo per
 *   vendere il brano, accanto al suo marchio.
 * - Una fonte che non risponde non fa fallire la ricerca: si tiene quello che
 *   e' arrivato dalle altre, e resta sempre l'inserimento a mano.
 */

require_once __DIR__ . '/profile_helpers.php';

const PMS_KINDS = ['game', 'watch', 'music', 'read'];
const PMS_LIMIT = 12;             // risultati chiesti a ogni fonte
const PMS_RESULTS = 24;           // risultati mostrati
const PMS_TIMEOUT = 7;            // secondi per giro

// ─────────────────────────────────────────────────────────────
//  Richieste in uscita
// ─────────────────────────────────────────────────────────────

/**
 * Piu' richieste insieme: si aspetta la piu' lenta, non la somma. Una fonte che
 * non risponde vale null e il chiamante tiene quello che ha.
 *
 * Ogni richiesta e' `['url' => …, 'json' => corpo POST, 'optional' => bool]`.
 * Lo User-Agent e' obbligatorio: cURL di PHP non ne manda uno e piu' di un
 * CDN dietro Cloudflare risponde 403 a chi si presenta senza.
 */
function pms_fetch_all(array $requests): array
{
    $answers = array_fill_keys(array_keys($requests), null);
    if (!$requests || !function_exists('curl_multi_init')) {
        return $answers;
    }

    $multi = curl_multi_init();
    $handles = [];
    foreach ($requests as $key => $request) {
        $ch = curl_init($request['url']);
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_TIMEOUT => PMS_TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'CripsumProfile/8.0 (+https://cripsum.com)',
        ];
        if (isset($request['json'])) {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = json_encode($request['json'], JSON_UNESCAPED_UNICODE);
            $options[CURLOPT_HTTPHEADER] = ['Content-Type: application/json', 'Accept: application/json'];
        }
        curl_setopt_array($ch, $options);
        curl_multi_add_handle($multi, $ch);
        $handles[$key] = $ch;
    }

    do {
        $status = curl_multi_exec($multi, $running);
        if ($running) curl_multi_select($multi, 0.5);
    } while ($running && $status === CURLM_OK);

    foreach ($handles as $key => $ch) {
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $decoded = $code >= 200 && $code < 300 ? json_decode((string)curl_multi_getcontent($ch), true) : null;
        curl_multi_remove_handle($multi, $ch);
        curl_close($ch);
        // Wikipedia e AniList dicono «troppe richieste» anche con un 200.
        if (is_array($decoded) && !isset($decoded['error']) && !(isset($decoded['errors']) && empty($decoded['data']))) {
            $answers[$key] = $decoded;
        } elseif (empty($requests[$key]['optional'])) {
            // Chi guarda i risultati deve sapere che sono monchi: una risposta
            // parziale non va messa in cache per un giorno intero.
            $GLOBALS['pms_source_failed'] = true;
        }
    }
    curl_multi_close($multi);
    return $answers;
}

/** Vero se durante l'ultima pms_search() una fonte non ha risposto. */
function pms_last_search_incomplete(): bool
{
    return !empty($GLOBALS['pms_source_failed']);
}

// ─────────────────────────────────────────────────────────────
//  Un risultato
// ─────────────────────────────────────────────────────────────

/**
 * Un risultato pulito, come lo vuole l'editor.
 *
 * `$more`: subtitle, meta, image, url, wide, info (chiavi di
 * PROFILE_FAVORITE_INFO_KEYS => valore), year, class (film o serie), other
 * (il titolo nelle altre lingue), alias (soprannomi: aiutano a trovarlo ma non
 * lo mettono in cima), weight (quanto e' famoso, a parita' di titolo).
 */
function pms_item(string $source, $id, string $title, array $more = []): ?array
{
    // Le fonti lasciano entita' HTML e segni invisibili di direzione del testo.
    $clean = static fn(string $text): string => trim(preg_replace('/[\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}®™©]/u', '', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    $title = profile_clean_text($clean($title), 120);
    if ($title === '') {
        return null;
    }
    $safe = static fn(string $url): string => $url !== '' && strlen($url) <= 500 && profile_is_safe_url($url, true) ? $url : '';

    $info = [];
    foreach ($more['info'] ?? [] as $key => $value) {
        $value = profile_clean_text($clean(is_array($value) ? implode(', ', array_slice(array_filter($value), 0, 3)) : (string)$value), 90);
        if ($value !== '' && $value !== '0') $info[$key] = $value;
    }
    return [
        'source' => $source . ':' . $id,
        'title' => $title,
        'subtitle' => profile_clean_text($clean((string)($more['subtitle'] ?? '')), 120),
        'meta' => profile_clean_text((string)($more['meta'] ?? ''), 80),
        'image' => $safe((string)($more['image'] ?? '')),
        'wide' => $safe((string)($more['wide'] ?? '')),
        'url' => $safe((string)($more['url'] ?? '')),
        'info' => $info,
        '_year' => (int)($more['year'] ?? 0),
        '_class' => (string)($more['class'] ?? ''),
        '_names' => array_values(array_filter(array_merge([$title], $more['other'] ?? []), 'is_string')),
        '_alias' => array_values(array_filter($more['alias'] ?? [], 'is_string')),
        '_weight' => (float)($more['weight'] ?? 0),
        '_family' => $source,
    ];
}

/** Minuscole, senza accenti ne' punteggiatura: per confrontare due titoli. */
function pms_plain(string $text): string
{
    $text = mb_strtolower(str_replace(['®', '™', '©', '’', "'"], '', $text), 'UTF-8');
    $text = strtr($text, [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'ō' => 'o', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ū' => 'u', 'ç' => 'c', 'ñ' => 'n', '&' => ' and ',
    ]);
    return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? '');
}

/** Lo stesso gioco in un'altra edizione ha la stessa chiave: «II» e «2» sono lo stesso numero. */
function pms_game_key(string $title): string
{
    $key = ' ' . pms_plain($title) . ' ';
    $key = preg_replace('/ (?:the )?(?:complete|definitive|special|enhanced|deluxe|digital deluxe|ultimate|gold|premium|standard|anniversary|\d+(?:st|nd|rd|th) anniversary|legendary|goty|game of the year|directors cut|collectors|royal|launch|next gen) edition /u', ' ', $key) ?? $key;
    $key = preg_replace('/ (?:remastered|remaster|goty|directors cut|hd|vr) (?=$)/u', ' ', $key) ?? $key;
    $key = preg_replace('/( (?:[ivx]+|\d+)) (?:enhanced|legacy) (?=$)/u', '$1 ', $key) ?? $key;
    $key = preg_replace('/^ the /u', ' ', $key) ?? $key;
    static $roman = ['ii' => 2, 'iii' => 3, 'iv' => 4, 'v' => 5, 'vi' => 6, 'vii' => 7, 'viii' => 8, 'ix' => 9, 'xi' => 11, 'xii' => 12, 'xiii' => 13, 'xiv' => 14, 'xv' => 15, 'xvi' => 16];
    return implode(' ', array_map(static fn(string $w): string => (string)($roman[$w] ?? $w), explode(' ', trim($key))));
}

/** La chiave di un libro: il numero del volume non fa un libro diverso. */
function pms_book_key(string $title): string
{
    $key = pms_plain($title);
    $short = preg_replace('/\s+(?:(?:vol|volume|tomo|parte|part|t)\s*\d{1,3}\b.*|\d{1,3})$/u', '', $key) ?? $key;
    return $short !== '' ? $short : $key;
}

/**
 * Quanto un titolo somiglia a quello scritto: 0 e' lui, 1 comincia cosi' o ne
 * ha le iniziali («gta»), 2 ha tutte le parole, 3 qualcuna, 4 nessuna.
 */
function pms_distance(string $query, array $names): int
{
    $query = pms_plain($query);
    $words = array_filter(explode(' ', $query), static fn(string $w): bool => $w !== '');
    $best = 4;
    foreach ($names as $name) {
        $plain = pms_plain($name);
        if ($plain === '') continue;
        if ($plain === $query || pms_game_key($name) === pms_game_key($query)) return 0;
        if (str_starts_with($plain, $query . ' ')) { $best = min($best, 1); continue; }
        $initials = '';
        foreach (explode(' ', pms_game_key($name)) as $word) $initials .= mb_substr($word, 0, preg_match('/^\d+$/', $word) ? null : 1, 'UTF-8');
        $short = str_replace(' ', '', $query);
        if (mb_strlen($short, 'UTF-8') >= 3 && str_starts_with($initials, $short)) { $best = min($best, 1); continue; }
        $found = count(array_filter($words, static fn(string $w): bool => str_contains(' ' . $plain, ' ' . $w)));
        if ($words && $found === count($words)) $best = min($best, 2);
        elseif ($found > 0) $best = min($best, 3);
    }
    return $best;
}

/** Unisce due risultati che sono la stessa cosa: titolo piu' corto, prima copertina che c'e'. */
function pms_merge(array $a, array $b): array
{
    // Chi ha la copertina comanda: sua la fonte, il link e l'immagine larga.
    [$main, $extra] = $a['image'] === '' && $b['image'] !== '' ? [$b, $a] : [$a, $b];
    // «Nome (2005)» tiene il suo anno: distingue l'originale dal rifacimento.
    $dated = (bool)preg_match('/\((?:19|20)\d{2}\)/', $main['title']);
    if (!$dated && mb_strlen($extra['title'], 'UTF-8') < mb_strlen($main['title'], 'UTF-8')) $main['title'] = $extra['title'];
    foreach (['image', 'wide', 'url', 'subtitle', 'meta'] as $key) {
        if ($main[$key] === '') $main[$key] = $extra[$key];
    }
    // L'anno giusto e' il primo: Steam conta da quando il gioco e' arrivato li'.
    if ($extra['_year'] > 0 && ($main['_year'] === 0 || $extra['_year'] < $main['_year'])) {
        if ($main['meta'] === (string)$main['_year']) $main['meta'] = (string)$extra['_year'];
        $main['_year'] = $extra['_year'];
        $main['info'] = ['year' => (string)$extra['_year']] + $main['info'];
    }
    // Le pagine di un volume non sono quelle della serie.
    if ($main['_family'] !== $extra['_family']) unset($extra['info']['pages']);
    $main['info'] += $extra['info'];
    $main['_names'] = array_merge($main['_names'], $extra['_names']);
    return $main;
}

/**
 * Da qui escono i risultati veri: doppioni uniti, il titolo cercato in cima,
 * chi non ha copertina in fondo.
 *
 * `$keyOf` da' le chiavi di un risultato, `$same` dice se due con la stessa
 * chiave sono davvero la stessa cosa. `$byWords`: la fonte cerca «alla larga»,
 * quindi chi non c'entra con le parole scritte va dopo gli altri.
 */
function pms_finish(string $query, array $items, callable $keyOf, callable $same, bool $byWords = false): array
{
    $list = [];
    $places = [];
    foreach (array_filter($items) as $item) {
        $place = null;
        foreach ($keyOf($item) as $key) {
            foreach ($places[$key] ?? [] as $candidate) {
                if ($same($list[$candidate], $item)) { $place = $candidate; break 2; }
            }
        }
        if ($place === null) {
            $list[] = $item;
            $place = count($list) - 1;
        } else {
            $list[$place] = pms_merge($list[$place], $item);
        }
        foreach ($keyOf($item) as $key) $places[$key][$place] = $place;
    }

    foreach ($list as $i => $item) {
        $distance = pms_distance($query, $item['_names']);
        // Trovato solo per il soprannome: vale, ma dopo chi si chiama davvero cosi'.
        $near = $item['_alias'] && $distance > 1 ? max(1, pms_distance($query, $item['_alias'])) : $distance;
        $nick = $near < $distance;
        $distance = min($distance, $near);
        $list[$i]['_far'] = $distance;
        // Senza anno, o un gioco di Steam senza immagine larga, e' quasi sempre roba di contorno.
        $thin = ($item['_family'] === 'steam' && $item['wide'] === '') || ($item['_year'] === 0 && $item['_family'] !== 'itunes');
        $list[$i]['_rank'] = ($item['image'] === '' ? 100 : 0) + ($byWords ? $distance * 10 : ($distance === 0 ? 0 : 10)) + ($thin ? 15 : 0) + ($nick ? 1 : 0) - ($distance === 0 ? $item['_weight'] : 0);
    }
    if ($byWords && array_filter($list, static fn(array $item): bool => $item['_far'] <= 2)) {
        // Se quello giusto c'e', chi non c'entra da' solo fastidio: restano pochi titoli vicini.
        $loose = 0;
        $list = array_values(array_filter($list, static function (array $item) use (&$loose): bool {
            if ($item['_far'] <= 2) return $item['image'] !== '' || $item['_far'] <= 1;
            return $item['_far'] === 3 && $item['image'] !== '' && ++$loose <= 4;
        }));
    }
    // usort e' stabile: a parita' resta l'ordine della fonte.
    usort($list, static fn(array $a, array $b): int => $a['_rank'] <=> $b['_rank']);

    return array_map(static function (array $item): array {
        $info = [];
        foreach (PROFILE_FAVORITE_INFO_KEYS as $key) {
            if (isset($item['info'][$key]) && count($info) < PROFILE_FAVORITE_INFO_MAX) $info[] = [$key, $item['info'][$key]];
        }
        $item['info'] = $info;
        return array_filter($item, static fn(string $key): bool => $key[0] !== '_', ARRAY_FILTER_USE_KEY);
    }, array_slice($list, 0, PMS_RESULTS));
}

// ─────────────────────────────────────────────────────────────
//  Giochi
// ─────────────────────────────────────────────────────────────

/** Steam chiama le sue lingue per esteso. */
function pms_steam_language(string $lang): string
{
    return $lang === 'en' ? 'english' : 'italian';
}

/** Gli id dei giochi trovati, nell'ordine di Steam: `[appid => nome]`. */
function pms_steam_ids(?array $category, ?array $store): array
{
    $ids = [];
    foreach ($category['items'] ?? [] as $row) {
        // I pacchetti (`/subs/`, `/bundles/`) sono altre edizioni: si saltano.
        if (preg_match('#/apps/(\d+)/#', (string)($row['logo'] ?? ''), $m)) $ids[(int)$m[1]] = (string)($row['name'] ?? '');
    }
    if (!$ids) {
        foreach ($store['items'] ?? [] as $row) {
            if ((int)($row['id'] ?? 0) > 0) $ids[(int)$row['id']] = (string)($row['name'] ?? '');
        }
    }
    return array_slice($ids, 0, 16, true);
}

function pms_steam_games(array $ids, ?array $details): array
{
    $rows = [];
    foreach ($details['response']['store_items'] ?? [] as $row) $rows[(int)($row['appid'] ?? 0)] = $row;

    $items = [];
    foreach ($ids as $appId => $name) {
        $row = $rows[$appId] ?? null;
        $more = ['subtitle' => 'Steam', 'url' => 'https://store.steampowered.com/app/' . $appId . '/'];
        if ($row !== null) {
            // 0 e' un gioco; il resto e' DLC, demo, colonna sonora, programma.
            // Il descrittore 3 e' «solo adulti».
            if ((int)($row['type'] ?? 0) !== 0 || in_array(3, $row['content_descriptorids'] ?? [], true)) continue;
            $name = (string)($row['name'] ?? $name);
            $assets = $row['assets'] ?? [];
            $format = (string)($assets['asset_url_format'] ?? '');
            $asset = static fn(string $key): string => $format !== '' && !empty($assets[$key])
                ? 'https://shared.fastly.steamstatic.com/store_item_assets/' . str_replace('${FILENAME}', (string)$assets[$key], $format) : '';
            $release = $row['release'] ?? [];
            $time = (int)($release['original_release_date'] ?? 0) ?: (int)($release['steam_release_date'] ?? 0);
            // «FromSoftware, Inc.» -> «FromSoftware». Le piattaforme non si
            // scrivono: Steam conosce solo quelle dei computer.
            $names = static fn(string $key): array => array_slice(array_map(
                static fn(string $name): string => preg_replace('/,?\s+(?:Inc|LLC|L\.L\.C|Ltd|Co\.,? ?Ltd|GmbH|S\.?A\.?|S\.?r\.?l|Corp|Corporation|K\.K)\.?$/iu', '', trim($name)) ?? $name,
                array_column($row['basic_info'][$key] ?? [], 'name')
            ), 0, 2);
            $year = preg_match('/\(((?:19|20)\d{2})\)/', $name, $m) ? (int)$m[1] : ($time > 0 ? (int)gmdate('Y', $time) : 0);
            $developers = $names('developers');
            $more = [
                'subtitle' => $developers[0] ?? 'Steam',
                'meta' => $year ?: '',
                'year' => $year,
                'image' => $asset('library_capsule'),
                'wide' => $asset('library_hero'),
                'info' => ['year' => $year, 'developer' => $developers, 'publisher' => array_diff($names('publishers'), $developers)],
            ] + $more;
        } else {
            // Senza dettagli si riconoscono dal nome, e la copertina si tenta.
            if (preg_match('/soundtrack|\bdemo\b|\bdlc\b|season pass|\bost\b|artbook|dedicated server/i', $name)) continue;
            $more['image'] = 'https://cdn.cloudflare.steamstatic.com/steam/apps/' . $appId . '/library_600x900.jpg';
        }
        $items[] = pms_item('steam', $appId, $name, $more);
    }
    return $items;
}

function pms_wikipedia_request(string $query, string $lang): array
{
    return ['url' => 'https://' . $lang . '.wikipedia.org/w/api.php?' . http_build_query([
        'action' => 'query',
        'generator' => 'search',
        'gsrsearch' => $query . ($lang === 'en' ? ' video game' : ' videogioco'),
        'gsrlimit' => PMS_LIMIT,
        'prop' => 'pageimages|description' . ($lang === 'en' ? '' : '|langlinks'),
        'piprop' => 'thumbnail',
        'pithumbsize' => 500,
        'pilicense' => 'any',
        'pilimit' => 50,
        'lllang' => 'en',
        'lllimit' => 50,
        'format' => 'json',
        'formatversion' => 2,
    ])];
}

/** Le pagine che sono davvero un gioco, nell'ordine della ricerca. */
function pms_wikipedia_pages(?array $json): array
{
    $pages = $json['query']['pages'] ?? [];
    // `generator=search` restituisce le pagine sparpagliate: l'ordine giusto
    // sta in `index`, non in quello in cui arrivano.
    usort($pages, static fn(array $a, array $b): int => ((int)($a['index'] ?? 99)) <=> ((int)($b['index'] ?? 99)));

    return array_values(array_filter($pages, static function (array $page): bool {
        $description = (string)($page['description'] ?? '');
        // Cercando "zelda videogioco" escono anche il personaggio, il film, la
        // saga e chi l'ha scritta: «videogioco», al singolare, e' solo il gioco.
        return preg_match('/\bvideogioco\b|\bvideo game\b/iu', $description)
            && !preg_match('/personagg|character|serie\b|series|saga|franchise|aziend|company|evento|event\b|conferenza|conference|torneo|tournament|designer|develop|director|programm|producer|writer|composer|album|film|awards|soundtrack|colonna sonora|espansione|expansion/iu', $description)
            && !preg_match('/^(?:List|Development|Lista|Music) (?:of|di)\b/i', (string)($page['title'] ?? ''));
    }));
}

/** L'indirizzo senza i parametri di tracciamento che Wikipedia ci attacca. */
function pms_wikipedia_image(?array $page): string
{
    return strtok((string)($page['thumbnail']['source'] ?? ''), '?') ?: '';
}

function pms_wikipedia_games(array $pages, ?array $english, string $lang): array
{
    $covers = [];
    foreach ($english['query']['pages'] ?? [] as $page) $covers[(string)($page['title'] ?? '')] = $page;

    $items = [];
    foreach ($pages as $page) {
        $description = (string)($page['description'] ?? '');
        // "Nome (videogioco 2017)" -> "Nome": la precisazione e' per Wikipedia.
        $clean = static fn(string $title): string => preg_replace('/\s*\((?:videogioco|(?:\d{4} )?video game)[^)]*\)\s*$/iu', '', $title) ?? $title;
        $englishTitle = (string)($page['langlinks'][0]['title'] ?? '');
        $other = $covers[$englishTitle] ?? null;
        // La copertina e' verticale o quadrata; larga e' una schermata.
        $tall = static fn(?array $p): bool => $p && isset($p['thumbnail']) && (int)$p['thumbnail']['height'] >= (int)$p['thumbnail']['width'] * 0.95;
        $image = $tall($page) || !$tall($other) ? pms_wikipedia_image($page) : pms_wikipedia_image($other);
        if ($image === '') $image = pms_wikipedia_image($other);
        $year = preg_match('/\b(19|20)\d{2}\b/', $description . ' ' . (string)($page['title'] ?? ''), $m) ? (int)$m[0] : 0;
        $items[] = pms_item('wikipedia', $lang . (int)($page['pageid'] ?? 0), $clean((string)($page['title'] ?? '')), [
            'subtitle' => $lang === 'en' ? 'Video game' : 'Videogioco',
            'meta' => $year ?: '',
            'year' => $year,
            'image' => $image,
            'url' => 'https://' . $lang . '.wikipedia.org/?curid=' . (int)($page['pageid'] ?? 0),
            'info' => ['year' => $year],
            'other' => $englishTitle !== '' ? [$clean($englishTitle)] : [],
        ]);
    }
    return $items;
}

function pms_search_games(string $query, string $lang): array
{
    $steam = ['l' => pms_steam_language($lang), 'cc' => 'IT'];
    $first = pms_fetch_all([
        'category' => ['url' => 'https://store.steampowered.com/search/results/?' . http_build_query(['term' => $query, 'category1' => 998, 'json' => 1, 'ignore_preferences' => 1] + $steam), 'optional' => true],
        'store' => ['url' => 'https://store.steampowered.com/api/storesearch/?' . http_build_query(['term' => $query] + $steam)],
        'wiki' => pms_wikipedia_request($query, $lang),
    ]);
    $ids = pms_steam_ids($first['category'], $first['store']);
    $pages = pms_wikipedia_pages($first['wiki']);

    $second = [];
    if ($ids) {
        $second['details'] = ['url' => 'https://api.steampowered.com/IStoreBrowseService/GetItems/v1/?' . http_build_query(['input_json' => json_encode([
            'ids' => array_map(static fn(int $id): array => ['appid' => $id], array_keys($ids)),
            'context' => ['language' => $steam['l'], 'country_code' => 'IT'],
            'data_request' => ['include_assets' => true, 'include_release' => true, 'include_basic_info' => true],
        ])])];
    }
    $titles = array_filter(array_map(static fn(array $page): string => (string)($page['langlinks'][0]['title'] ?? ''), $pages));
    if ($titles) {
        $second['english'] = ['optional' => true, 'url' => 'https://en.wikipedia.org/w/api.php?' . http_build_query([
            'action' => 'query', 'titles' => implode('|', $titles), 'prop' => 'pageimages', 'piprop' => 'thumbnail', 'pithumbsize' => 500,
            'pilicense' => 'any', 'pilimit' => 50, 'format' => 'json', 'formatversion' => 2,
        ])];
    }
    $answers = pms_fetch_all($second) + ['details' => null, 'english' => null];

    return pms_finish(
        $query,
        array_merge(pms_steam_games($ids, $answers['details']), pms_wikipedia_games($pages, $answers['english'], $lang)),
        // Wikipedia da' l'anno: «Resident Evil 4» del 2005 cerca prima quello che Steam chiama «(2005)».
        static function (array $item): array {
            $keys = array_values(array_unique(array_map('pms_game_key', $item['_names'])));
            return $item['_family'] === 'wikipedia' && $item['_year'] > 0 ? array_merge([$keys[0] . ' ' . $item['_year']], $keys) : $keys;
        },
        // Due pagine di Wikipedia con lo stesso nome e anni lontani sono
        // l'originale e il rifacimento: li' sono due giochi diversi.
        static fn(array $a, array $b): bool => !($a['_family'] === 'wikipedia' && $b['_family'] === 'wikipedia' && abs($a['_year'] - $b['_year']) > 3),
        true
    );
}

// ─────────────────────────────────────────────────────────────
//  Anime, manga, film e serie
// ─────────────────────────────────────────────────────────────

/** AniList: anime con type ANIME, manga e light novel con type MANGA. */
function pms_anilist_request(string $query, string $type): array
{
    $gql = 'query ($q: String, $t: MediaType) {
        Page(perPage: ' . PMS_LIMIT . ') {
            media(search: $q, type: $t, sort: SEARCH_MATCH, isAdult: false) {
                id format countryOfOrigin seasonYear episodes duration chapters genres synonyms bannerImage siteUrl
                startDate { year }
                title { romaji english native }
                coverImage { extraLarge large }
                studios(isMain: true) { nodes { name } }
                staff(perPage: 4, sort: RELEVANCE) { edges { role node { name { full } } } }
            }
        }
    }';
    return ['url' => 'https://graphql.anilist.co', 'json' => ['query' => $gql, 'variables' => ['q' => $query, 't' => $type]]];
}

/** I generi in italiano; quelli che non ci sono restano come arrivano. */
function pms_genres(array $genres, string $lang): array
{
    static $it = [
        'Action' => 'Azione', 'Adventure' => 'Avventura', 'Comedy' => 'Commedia', 'Drama' => 'Drammatico', 'Supernatural' => 'Soprannaturale', 'Mystery' => 'Mistero',
        'Psychological' => 'Psicologico', 'Romance' => 'Romantico', 'Sci-Fi' => 'Fantascienza', 'Slice of Life' => 'Vita quotidiana', 'Sports' => 'Sport', 'Sport' => 'Sport',
        'Music' => 'Musica', 'Mahou Shoujo' => 'Maghette', 'Crime' => 'Crimine', 'Animation' => 'Animazione', 'Family' => 'Famiglia', 'Biography' => 'Biografico',
        'History' => 'Storico', 'War' => 'Guerra', 'Documentary' => 'Documentario', 'Musical' => 'Musical',
    ];
    $genres = array_slice(array_filter($genres, 'is_string'), 0, 3);
    return $lang === 'en' ? $genres : array_map(static fn(string $genre): string => $it[$genre] ?? $genre, $genres);
}

/** 95 -> «1 h 35 min». */
function pms_minutes(int $minutes): string
{
    if ($minutes <= 0) return '';
    return $minutes < 60 ? $minutes . ' min' : intdiv($minutes, 60) . ' h' . ($minutes % 60 ? ' ' . ($minutes % 60) . ' min' : '');
}

function pms_anilist_items(?array $json, string $type, string $lang): array
{
    $en = $lang === 'en';
    $formats = [
        'TV' => $en ? 'TV series' : 'Serie TV', 'TV_SHORT' => $en ? 'Short series' : 'Serie corta', 'MOVIE' => 'Film', 'SPECIAL' => $en ? 'Special' : 'Speciale',
        'OVA' => 'OVA', 'ONA' => 'ONA', 'MUSIC' => $en ? 'Music video' : 'Video musicale',
        'MANGA' => 'Manga', 'NOVEL' => 'Light novel', 'ONE_SHOT' => 'One shot',
    ];

    $items = [];
    foreach ($json['data']['Page']['media'] ?? [] as $row) {
        $names = array_values(array_filter([$row['title']['english'] ?? '', $row['title']['romaji'] ?? '', $row['title']['native'] ?? ''], static fn($name): bool => is_string($name) && trim($name) !== ''));
        $year = (int)($row['seasonYear'] ?? $row['startDate']['year'] ?? 0);
        $raw = (string)($row['format'] ?? '');
        $format = $formats[$raw] ?? $raw;
        if ($raw === 'MANGA') $format = ['KR' => 'Manhwa', 'CN' => 'Manhua', 'TW' => 'Manhua'][$row['countryOfOrigin'] ?? ''] ?? $format;
        $genres = pms_genres($row['genres'] ?? [], $lang);
        $info = ['year' => $year, 'format' => $format, 'genres' => $genres];
        $author = '';
        if ($type === 'ANIME') {
            $info['episodes'] = $raw === 'MOVIE' ? '' : (int)($row['episodes'] ?? 0);
            $info['length'] = $raw === 'MOVIE' ? pms_minutes((int)($row['duration'] ?? 0)) : '';
            $info['studio'] = array_slice(array_column($row['studios']['nodes'] ?? [], 'name'), 0, 2);
        } else {
            foreach ($row['staff']['edges'] ?? [] as $edge) {
                if (preg_match('/story|art\b|original creator/i', (string)($edge['role'] ?? ''))) { $author = (string)($edge['node']['name']['full'] ?? ''); break; }
            }
            $info['author'] = $author;
            $info['chapters'] = (int)($row['chapters'] ?? 0);
        }
        $items[] = pms_item('anilist', (int)($row['id'] ?? 0), $names[0] ?? '', [
            'subtitle' => $author !== '' ? $author : $format,
            'meta' => $author !== '' ? implode(' · ', array_filter([$format, $year ?: ''])) : ($year ?: ''),
            'year' => $year,
            'image' => (string)($row['coverImage']['extraLarge'] ?? '') ?: (string)($row['coverImage']['large'] ?? ''),
            'wide' => (string)($row['bannerImage'] ?? ''),
            'url' => (string)($row['siteUrl'] ?? ''),
            'info' => $info,
            'class' => $type === 'MANGA' ? $raw : ($raw === 'MOVIE' ? 'movie' : (in_array($raw, ['TV', 'TV_SHORT', 'ONA'], true) ? 'series' : 'extra')),
            'other' => array_slice($names, 1),
            'alias' => (array)($row['synonyms'] ?? []),
            'weight' => 5,
        ]);
    }
    return $items;
}

/** Cinemeta (Stremio): film e serie con i poster di IMDb, senza chiave. */
function pms_cinemeta_items(?array $json, string $type, array $details, string $lang): array
{
    $label = $type === 'movie' ? 'Film' : ($lang === 'en' ? 'TV series' : 'Serie TV');
    $items = [];
    foreach (array_slice($json['metas'] ?? [], 0, PMS_LIMIT) as $row) {
        $imdb = preg_replace('/[^a-z0-9]/i', '', (string)($row['imdb_id'] ?? $row['id'] ?? ''));
        if ($imdb === '') continue;
        $more = $details[$imdb]['meta'] ?? [];
        $years = str_replace('–', '-', (string)($row['releaseInfo'] ?? ''));
        $year = (int)substr($years, 0, 4);
        $items[] = pms_item('imdb', $imdb, (string)($row['name'] ?? ''), [
            'subtitle' => $label,
            'meta' => $years,
            'year' => $year,
            'image' => str_replace('/poster/small/', '/poster/medium/', (string)($row['poster'] ?? '')),
            'wide' => (string)($more['background'] ?? $row['background'] ?? ''),
            'url' => 'https://www.imdb.com/title/' . $imdb . '/',
            'info' => [
                'year' => rtrim($years, '-'),
                'format' => $label,
                'length' => $type === 'movie' ? pms_minutes((int)($more['runtime'] ?? 0)) : '',
                'director' => $type === 'movie' ? array_slice((array)($more['director'] ?? []), 0, 2) : '',
                'genres' => pms_genres((array)($more['genres'] ?? $more['genre'] ?? []), $lang),
            ],
            'class' => $type,
            'weight' => min(4, (float)($more['popularities']['moviedb'] ?? 0) / 20),
        ]);
    }
    return $items;
}

function pms_search_watch(string $query, string $lang): array
{
    $catalog = static fn(string $type): array => ['url' => 'https://v3-cinemeta.strem.io/catalog/' . $type . '/top/search=' . rawurlencode($query) . '.json'];
    $first = pms_fetch_all(['anime' => pms_anilist_request($query, 'ANIME'), 'movie' => $catalog('movie'), 'series' => $catalog('series')]);

    // Regia, durata e generi stanno nella scheda: si chiedono per i primi, che
    // sono quelli che si scelgono.
    $second = [];
    foreach (['movie' => 4, 'series' => 2] as $type => $limit) {
        foreach (array_slice($first[$type]['metas'] ?? [], 0, $limit) as $row) {
            $imdb = preg_replace('/[^a-z0-9]/i', '', (string)($row['imdb_id'] ?? $row['id'] ?? ''));
            if ($imdb !== '') $second[$imdb] = ['optional' => true, 'url' => 'https://v3-cinemeta.strem.io/meta/' . $type . '/' . $imdb . '.json'];
        }
    }
    $details = pms_fetch_all($second);

    // Prima gli anime, poi film e serie: chi cerca qui di solito cerca un
    // anime, e i titoli occidentali restano subito sotto.
    return pms_finish(
        $query,
        array_merge(
            pms_anilist_items($first['anime'], 'ANIME', $lang),
            pms_cinemeta_items($first['movie'], 'movie', $details, $lang),
            pms_cinemeta_items($first['series'], 'series', $details, $lang)
        ),
        static fn(array $item): array => array_unique(array_map('pms_plain', $item['_names'])),
        static fn(array $a, array $b): bool => $a['_family'] !== $b['_family'] && $a['_class'] === $b['_class'] && abs($a['_year'] - $b['_year']) <= 1
    );
}

// ─────────────────────────────────────────────────────────────
//  Canzoni e libri
// ─────────────────────────────────────────────────────────────

/** iTunes: brani con copertina. La miniatura si chiede piu' grande. */
function pms_search_music(string $query): array
{
    $json = pms_fetch_all(['songs' => ['url' => 'https://itunes.apple.com/search?' . http_build_query([
        'term' => $query,
        'entity' => 'song',
        'limit' => 25,
        'country' => 'IT',
    ])]])['songs'];

    $items = [];
    foreach ($json['results'] ?? [] as $row) {
        $year = substr((string)($row['releaseDate'] ?? ''), 0, 4);
        $items[] = pms_item('itunes', (int)($row['trackId'] ?? 0), (string)($row['trackName'] ?? ''), [
            'subtitle' => (string)($row['artistName'] ?? ''),
            'meta' => implode(' · ', array_filter([(string)($row['collectionName'] ?? ''), $year])),
            // L'immagine arriva a 100x100: l'indirizzo porta la misura, e
            // chiedendone una piu' grande il CDN la serve davvero.
            'image' => str_replace('100x100bb', '600x600bb', (string)($row['artworkUrl100'] ?? '')),
            'url' => (string)($row['trackViewUrl'] ?? ''),
        ]);
    }
    // Lo stesso brano esce una volta per album, singolo e raccolta. L'ordine
    // resta quello di Apple: qui il titolo da solo non dice qual e' quello giusto.
    $song = static fn(array $item): string => pms_plain((preg_replace('/\s*[(\[](?:feat|with|con)\b[^)\]]*[)\]]/iu', '', $item['title']) ?? $item['title']) . ' ' . $item['subtitle']);
    return pms_finish('', $items, static fn(array $item): array => [$song($item)], static fn(array $a, array $b): bool => true);
}

/** OpenLibrary: libri veri, con copertina dall'id `cover_i`. */
function pms_openlibrary_items(?array $json, string $lang): array
{
    $items = [];
    foreach ($json['docs'] ?? [] as $row) {
        $key = trim((string)($row['key'] ?? ''), '/');
        $title = (string)($row['title'] ?? '');
        if ($key === '' || preg_match('/sparknotes|cliffsnotes|study guide|summary of|riassunto|capire e analizzare/i', $title)) continue;
        $coverId = (int)($row['cover_i'] ?? 0);
        $year = (int)($row['first_publish_year'] ?? 0);
        $author = (string)($row['author_name'][0] ?? '');
        $items[] = pms_item('openlibrary', str_replace('/', '_', $key), $title, [
            'subtitle' => $author,
            'meta' => $year ?: '',
            'year' => $year,
            'image' => $coverId > 0 ? 'https://covers.openlibrary.org/b/id/' . $coverId . '-L.jpg' : '',
            'url' => 'https://openlibrary.org/' . $key,
            'info' => ['year' => $year, 'format' => $lang === 'en' ? 'Book' : 'Libro', 'author' => $author, 'pages' => (int)($row['number_of_pages_median'] ?? 0)],
            'class' => 'book',
        ]);
    }
    return $items;
}

function pms_search_read(string $query, string $lang): array
{
    $answers = pms_fetch_all([
        'manga' => pms_anilist_request($query, 'MANGA'),
        'books' => ['url' => 'https://openlibrary.org/search.json?' . http_build_query([
            'q' => $query,
            'limit' => 20,
            'fields' => 'key,title,author_name,first_publish_year,cover_i,number_of_pages_median',
        ])],
    ]);

    // Dei manga OpenLibrary ha i volumi sciolti: se AniList ha gia' la serie,
    // quelli con lo stesso nome finiscono dentro.
    $surname = static fn(array $item): string => ($words = explode(' ', pms_plain($item['subtitle']))) ? (string)end($words) : '';
    return pms_finish(
        $query,
        array_merge(pms_anilist_items($answers['manga'], 'MANGA', $lang), pms_openlibrary_items($answers['books'], $lang)),
        static fn(array $item): array => array_unique(array_map('pms_book_key', $item['_names'])),
        static function (array $a, array $b) use ($surname): bool {
            if ($a['_family'] === $b['_family'] && $a['_family'] === 'anilist') return false;
            if ($a['subtitle'] === '' || $b['subtitle'] === '' || $surname($a) === $surname($b)) return true;
            // Un volume, o un nome scritto nella sua lingua, e' la serie che AniList ha gia'.
            return $a['_family'] !== $b['_family']
                && (pms_book_key($b['title']) !== pms_plain($b['title']) || preg_match('/\p{Han}|\p{Hiragana}|\p{Katakana}|\p{Hangul}/u', $b['title'] . $b['subtitle']) === 1);
        },
        true
    );
}

/** Tutte le fonti di un tipo, unite, senza doppioni. */
function pms_search(string $kind, string $query, string $lang = 'it'): array
{
    $GLOBALS['pms_source_failed'] = false;
    $lang = $lang === 'en' ? 'en' : 'it';
    try {
        return match ($kind) {
            'game' => pms_search_games($query, $lang),
            'watch' => pms_search_watch($query, $lang),
            'music' => pms_search_music($query),
            'read' => pms_search_read($query, $lang),
            default => [],
        };
    } catch (Throwable $e) {
        error_log('[media_search] ' . $e->getMessage());
        $GLOBALS['pms_source_failed'] = true;
        return [];
    }
}
