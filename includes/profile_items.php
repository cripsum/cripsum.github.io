<?php

/**
 * Gli elementi delle sezioni del profilo: social, link, progetti, contenuti,
 * blocchi liberi, embed e preferiti.
 *
 * Un posto solo per dire quali campi hanno, come si controllano e come si
 * salvano. Lo usano il salvataggio (api/update_profile.php), i preset
 * (api/manage_presets.php) e l'anteprima dell'editor (profile.php): prima erano
 * tre elenchi scritti a mano, e un campo nuovo dimenticato in uno dei tre
 * spariva caricando un preset.
 *
 * Le righe si aggiornano invece di essere cancellate e riscritte, cosi' le
 * date restano vere: l'attivita' del profilo dice «ha aggiunto un progetto»
 * guardando quelle.
 */

require_once __DIR__ . '/profile_blocks.php';

/**
 * Quanti elementi per tipo. I preferiti si contano per sezione. A chi perde il
 * Premium quelli oltre il tetto restano salvati, ma non si vedono.
 */
const PROFILE_ITEM_LIMITS = [
    'free' => ['socials' => 5, 'links' => 5, 'projects' => 3, 'contents' => 3, 'blocks' => 1, 'embeds' => 3, 'favorites' => 4],
    'premium' => ['socials' => 100, 'links' => 100, 'projects' => 100, 'contents' => 100, 'blocks' => 100, 'embeds' => 100, 'favorites' => 8],
];

const PROFILE_SOCIAL_PLATFORMS = ['tiktok', 'instagram', 'youtube', 'twitch', 'github', 'discord', 'telegram', 'x', 'twitter', 'spotify', 'soundcloud', 'steam', 'reddit', 'pinterest', 'snapchat', 'facebook', 'linkedin', 'paypal', 'patreon', 'kick', 'bluesky', 'threads', 'behance', 'dribbble', 'website', 'email', 'other'];
const PROFILE_PROJECT_STATUSES = ['active', 'paused', 'finished', 'idea'];
const PROFILE_CONTENT_TYPES = ['edit', 'video', 'game', 'post', 'other'];
const PROFILE_EMBED_TYPES = ['spotify', 'youtube', 'custom'];

/** Gli stati di un preferito e i nomi delle info che la ricerca riempie da sola. */
const PROFILE_FAVORITE_STATES = ['now', 'done', 'full', 'paused', 'dropped', 'want'];
const PROFILE_FAVORITE_INFO_KEYS = ['year', 'format', 'episodes', 'length', 'studio', 'developer', 'publisher', 'genres', 'platforms', 'author', 'chapters', 'pages', 'director'];
const PROFILE_FAVORITE_INFO_MAX = 8;
const PROFILE_FAVORITE_REVIEW_MAX = 2000;

/**
 * Tabella, colonne e come riconoscere una riga gia' salvata.
 * `new`: colonne della migration 2026_12_27, scritte solo se ci sono.
 */
const PROFILE_ITEM_TABLES = [
    'socials' => ['table' => 'utenti_social', 'columns' => ['platform', 'label', 'display_username', 'url', 'icon'], 'new' => [], 'same' => ['platform', 'url'], 'touch' => false],
    'links' => ['table' => 'utenti_links', 'columns' => ['title', 'description', 'url', 'icon', 'card_tag_text', 'card_tag_bg', 'card_tag_color'], 'new' => ['image_url', 'image_focus'], 'same' => ['url'], 'touch' => true],
    'projects' => ['table' => 'utenti_projects', 'columns' => ['title', 'description', 'url', 'image_url', 'icon', 'tech_stack', 'status', 'card_tag_text', 'card_tag_bg', 'card_tag_color'], 'new' => ['url2', 'url2_label', 'image_fit', 'image_focus'], 'same' => ['title'], 'touch' => true],
    'contents' => ['table' => 'utenti_contents', 'columns' => ['content_type', 'title', 'description', 'url', 'thumbnail_url', 'icon', 'card_tag_text', 'card_tag_bg', 'card_tag_color'], 'new' => ['image_focus'], 'same' => ['title'], 'touch' => true],
    'blocks' => ['table' => 'utenti_profile_blocks', 'columns' => ['block_type', 'title', 'body', 'media_url', 'media_type', 'card_tag_text', 'card_tag_bg', 'card_tag_color'], 'new' => ['design'], 'same' => ['title'], 'touch' => true],
    'embeds' => ['table' => 'utenti_embeds', 'columns' => ['type', 'title', 'url'], 'new' => ['size'], 'same' => ['url'], 'touch' => true],
    'favorites' => ['table' => 'utenti_profile_favorites', 'columns' => ['kind', 'title', 'subtitle', 'image_url', 'url', 'meta', 'source'], 'new' => ['rating', 'state', 'review', 'info', 'image_wide'], 'same' => ['kind', 'title'], 'touch' => false],
];

/** Vero quando la migration 2026_12_27_profilo_sezioni.sql e' completa. */
function profile_sections_ready(mysqli $mysqli): bool
{
    static $ready = null;
    return $ready ??= function_exists('auth_column_exists') && auth_column_exists($mysqli, 'utenti_profile_blocks', 'design');
}

function profile_item_limit(string $type, bool $isPremium): int
{
    return PROFILE_ITEM_LIMITS[$isPremium ? 'premium' : 'free'][$type] ?? 0;
}

/** Le colonne di un tipo che ci sono davvero in questo database. */
function profile_item_columns(mysqli $mysqli, string $type): array
{
    $spec = PROFILE_ITEM_TABLES[$type];
    $columns = array_merge($spec['columns'], profile_sections_ready($mysqli) ? $spec['new'] : []);
    // Arrivata con migrations/2026-09-13_profile_item_icons.sql.
    return in_array($type, ['projects', 'contents'], true) && !profile_item_icons_available($mysqli)
        ? array_values(array_diff($columns, ['icon']))
        : $columns;
}

/** Gli elementi salvati di un tipo, nell'ordine scelto. Le colonne che mancano escono null. */
function profile_items_list(mysqli $mysqli, int $userId, string $type, bool $onlyVisible = true): array
{
    $spec = PROFILE_ITEM_TABLES[$type];
    if ($type === 'favorites' && !profile_favorites_available($mysqli)) return [];
    $columns = profile_item_columns($mysqli, $type);
    // Come un blocco era fatto prima della migration: serve a convertirlo.
    $extra = $type === 'blocks' ? ', no_card_style, media_position, text_align, media_align, media_fit' : '';
    $stmt = $mysqli->prepare('SELECT id, `' . implode('`, `', $columns) . "`$extra, is_visible, sort_order FROM `{$spec['table']}` WHERE utente_id = ? ORDER BY sort_order ASC, id ASC");
    if (!$stmt) return [];
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: [];
    $stmt->close();

    if ($type === 'blocks') {
        // Di un blocco contano il nome e il design: quelli di prima arrivano gia' convertiti.
        $blocks = [];
        foreach ($rows as $row) {
            $design = profile_block_design_of($row);
            if ($design !== null) $blocks[] = ['id' => $row['id'], 'title' => $row['title'], 'design' => $design, 'is_visible' => $row['is_visible'], 'sort_order' => $row['sort_order']];
        }
        $rows = $blocks;
    } elseif ($missing = array_fill_keys(array_diff([...$spec['columns'], ...$spec['new']], $columns), null)) {
        $rows = array_map(static fn(array $row): array => $row + $missing, $rows);
    }
    if (!$onlyVisible) return $rows;

    // Sul profilo contano i primi, nell'ordine scelto: gli stessi che l'editor non segna come di troppo.
    if (!profile_items_premium($mysqli, $userId)) {
        $limit = profile_item_limit($type, false);
        $seen = [];
        $rows = array_filter($rows, static function (array $row) use ($limit, &$seen): bool {
            $group = (string)($row['kind'] ?? '');
            $seen[$group] = ($seen[$group] ?? 0) + 1;
            return $seen[$group] <= $limit;
        });
    }
    return array_values(array_filter($rows, static fn(array $row): bool => (int)$row['is_visible'] === 1));
}

/** Se il proprietario ha il Premium: una domanda sola per pagina. */
function profile_items_premium(mysqli $mysqli, int $userId): bool
{
    static $known = [];
    if (isset($known[$userId])) return $known[$userId];
    $stmt = $mysqli->prepare('SELECT is_premium FROM utenti WHERE id = ?');
    if (!$stmt) return false;
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_row();
    $stmt->close();
    return $known[$userId] = (int)($row[0] ?? 0) === 1;
}

function profile_list_socials(mysqli $mysqli, int $userId, bool $onlyVisible = true): array
{
    return profile_items_list($mysqli, $userId, 'socials', $onlyVisible);
}

function profile_list_links(mysqli $mysqli, int $userId, bool $onlyVisible = true): array
{
    return profile_items_list($mysqli, $userId, 'links', $onlyVisible);
}

function profile_list_projects(mysqli $mysqli, int $userId, bool $onlyVisible = true): array
{
    return profile_items_list($mysqli, $userId, 'projects', $onlyVisible);
}

function profile_list_contents(mysqli $mysqli, int $userId, bool $onlyVisible = true): array
{
    return profile_items_list($mysqli, $userId, 'contents', $onlyVisible);
}

function profile_list_blocks(mysqli $mysqli, int $userId, bool $onlyVisible = true): array
{
    return profile_items_list($mysqli, $userId, 'blocks', $onlyVisible);
}

function profile_list_embeds(mysqli $mysqli, int $userId, bool $onlyVisible = true): array
{
    return profile_items_list($mysqli, $userId, 'embeds', $onlyVisible);
}

/** I preferiti divisi per tipo. Senza la migration v7 la tabella non esiste: liste vuote. */
function profile_list_favorites(mysqli $mysqli, int $userId, bool $onlyVisible = true): array
{
    $byKind = array_fill_keys(array_values(PROFILE_FAVORITE_KINDS), []);
    foreach (profile_items_list($mysqli, $userId, 'favorites', $onlyVisible) as $row) {
        if (isset($byKind[$row['kind']])) $byKind[$row['kind']][] = $row;
    }
    return $byKind;
}

/** Un messaggio nella lingua di chi sta usando l'editor. */
function profile_item_say(string $it, string $en): string
{
    return function_exists('cripsum_preferred_lang') && cripsum_preferred_lang() === 'en' ? $en : $it;
}

/** Punto a fuoco "x,y" in percentuale; null = al centro o non valido. */
function profile_item_focus($value): ?string
{
    if (!is_string($value) || !preg_match('/^(\d{1,3}),(\d{1,3})$/', trim($value), $m)) {
        return null;
    }
    $focus = min(100, (int)$m[1]) . ',' . min(100, (int)$m[2]);
    return $focus === '50,50' ? null : $focus;
}

/** Il punto a fuoco come `object-position`, pronto per uno style. */
function profile_item_focus_css($value): string
{
    $focus = profile_item_focus($value);
    return $focus === null ? '' : 'object-position:' . str_replace(',', '% ', $focus) . '%';
}

/** Le info di un preferito: coppie [nome, valore], al massimo otto. */
function profile_favorite_info_clean($raw): array
{
    if (is_string($raw)) {
        $raw = json_decode($raw, true);
    }
    $info = [];
    foreach (is_array($raw) ? $raw : [] as $row) {
        if (!is_array($row) || count($info) >= PROFILE_FAVORITE_INFO_MAX) continue;
        $name = profile_clean_text(is_scalar($row[0] ?? null) ? (string)$row[0] : '', 30);
        $value = profile_clean_text(is_scalar($row[1] ?? null) ? (string)$row[1] : '', 90);
        if ($name !== '' && $value !== '') {
            $info[] = [$name, $value];
        }
    }
    return $info;
}

/** Testo su piu' righe: tiene gli a capo, toglie il resto dei caratteri di controllo. */
function profile_clean_multiline($value, int $max): string
{
    $value = str_replace(["\r\n", "\r"], "\n", is_scalar($value) ? (string)$value : '');
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? '';
    $value = preg_replace("/\n{3,}/", "\n\n", $value) ?? '';
    return trim(mb_substr($value, 0, $max, 'UTF-8'));
}

/**
 * Una riga com'e' arrivata dall'editor o da un preset, controllata.
 *
 * Restituisce colonna => valore (null = vuoto), oppure null se la riga non ha
 * niente da salvare. Un indirizzo non valido ferma il salvataggio ($strict);
 * nei preset e nell'anteprima viene lasciato vuoto.
 */
function profile_item_clean(string $type, array $row, bool $isPremium, bool $strict = true): ?array
{
    $text = static function (string $key, int $max) use ($row): ?string {
        $value = profile_clean_text(is_scalar($row[$key] ?? null) ? (string)$row[$key] : '', $max);
        return $value !== '' ? $value : null;
    };
    $url = static function (string $key, int $max, string $what) use ($row, $strict): ?string {
        $value = trim(is_scalar($row[$key] ?? null) ? (string)$row[$key] : '');
        if ($value === '') return null;
        if (profile_is_safe_url($value, true) && strlen($value) <= $max) return $value;
        if ($strict) {
            throw new RuntimeException(profile_item_say('Indirizzo non valido: ', 'Invalid address: ') . $what);
        }
        return null;
    };
    $one = static fn(string $key, array $allowed, string $fallback): string => profile_allowed_value(is_scalar($row[$key] ?? null) ? (string)$row[$key] : '', $allowed, $fallback);

    $tag = ['card_tag_text' => null, 'card_tag_bg' => null, 'card_tag_color' => null];
    if ($isPremium && ($tagText = $text('card_tag_text', 50)) !== null) {
        $tag = [
            'card_tag_text' => $tagText,
            'card_tag_bg' => profile_optional_hex_color($row['card_tag_bg'] ?? ''),
            'card_tag_color' => profile_optional_hex_color($row['card_tag_color'] ?? ''),
        ];
    }

    switch ($type) {
        case 'socials':
            $platform = strtolower((string)($text('platform', 32) ?? 'other'));
            $platform = in_array($platform, PROFILE_SOCIAL_PLATFORMS, true) ? $platform : 'other';
            $label = $text('label', 40) ?? $platform;
            $address = $url('url', 255, $label);
            return $address === null ? null : [
                'platform' => $platform,
                'label' => $label,
                'display_username' => $text('display_username', 60),
                'url' => $address,
                'icon' => $isPremium ? $text('icon', 255) : null,
            ];

        case 'links':
            $title = $text('title', 60);
            $address = $url('url', 255, $title ?? 'link');
            if ($title === null && $address === null) return null;
            if ($title === null || $address === null) {
                if (!$strict) return null;
                throw new RuntimeException($title === null
                    ? profile_item_say('Un link deve avere un titolo.', 'A link must have a title.')
                    : profile_item_say('Manca l\'indirizzo del link: ', 'Missing link address: ') . $title);
            }
            return [
                'title' => $title,
                'description' => $text('description', 160),
                'url' => $address,
                'icon' => profile_item_icon_value($row['icon'] ?? '', $isPremium) ?? 'fa-solid fa-link',
                'image_url' => $url('image_url', 255, $title),
                'image_focus' => profile_item_focus($row['image_focus'] ?? null),
            ] + $tag;

        case 'projects':
            $title = $text('title', 70);
            if ($title === null) return null;
            $second = $url('url2', 255, $title);
            return [
                'title' => $title,
                'description' => $text('description', 260),
                'url' => $url('url', 255, $title),
                'url2' => $second,
                'url2_label' => $second !== null ? $text('url2_label', 30) : null,
                'image_url' => $url('image_url', 255, $title),
                'image_fit' => $one('image_fit', ['contain'], '') ?: null,
                'image_focus' => profile_item_focus($row['image_focus'] ?? null),
                'icon' => profile_item_icon_value($row['icon'] ?? '', $isPremium),
                'tech_stack' => $text('tech_stack', 160),
                'status' => $one('status', PROFILE_PROJECT_STATUSES, 'active'),
            ] + $tag;

        case 'contents':
            $title = $text('title', 70);
            if ($title === null) return null;
            return [
                'content_type' => $one('content_type', PROFILE_CONTENT_TYPES, 'other'),
                'title' => $title,
                'description' => $text('description', 220),
                'url' => $url('url', 255, $title),
                'thumbnail_url' => $url('thumbnail_url', 255, $title),
                'image_focus' => profile_item_focus($row['image_focus'] ?? null),
                'icon' => profile_item_icon_value($row['icon'] ?? '', $isPremium),
            ] + $tag;

        case 'blocks':
            // Il titolo e' solo il nome del blocco nell'editor: quello che si legge
            // sul profilo sta nei pezzi, etichetta compresa.
            $design = profile_block_design_of($row, $isPremium);
            if ($design === null) return null;
            return [
                'block_type' => 'composto',
                'title' => $text('title', 80),
                'body' => null,
                'media_url' => null,
                'media_type' => 'text',
                'design' => json_encode($design, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'card_tag_text' => null, 'card_tag_bg' => null, 'card_tag_color' => null,
            ];

        case 'embeds':
            $kind = $one('type', PROFILE_EMBED_TYPES, 'spotify');
            $address = $url('url', 500, 'embed');
            if ($address === null) return null;
            $size = is_scalar($row['size'] ?? null) ? trim((string)$row['size']) : '';
            if ($kind === 'spotify') {
                $address = profile_get_spotify_embed_url($address) ?: $address;
                $size = $size === 'compact' ? $size : '';
            } elseif ($kind === 'youtube') {
                // Uno Short incollato e' verticale anche senza dirlo.
                if ($size === '' && preg_match('#youtube\.com/shorts/#i', $address)) $size = 'short';
                $address = profile_get_youtube_embed_url($address) ?: $address;
                $size = $size === 'short' ? $size : '';
            } else {
                $size = ctype_digit($size) ? (string)max(120, min(900, (int)$size)) : '';
            }
            return ['type' => $kind, 'title' => $text('title', 100), 'url' => $address, 'size' => $size !== '' ? $size : null];

        case 'favorites':
            $kind = $one('kind', array_values(PROFILE_FAVORITE_KINDS), '');
            $title = $text('title', 120);
            if ($kind === '' || $title === null) return null;
            // Voto, stato, recensione e info: le canzoni non li hanno.
            $rated = $kind !== 'music';
            $rating = $rated && is_numeric($row['rating'] ?? null) ? (float)$row['rating'] : 0.0;
            $info = $rated ? profile_favorite_info_clean($row['info'] ?? null) : [];
            $review = $rated ? profile_clean_multiline($row['review'] ?? '', PROFILE_FAVORITE_REVIEW_MAX) : '';
            return [
                'kind' => $kind,
                'title' => $title,
                'subtitle' => $text('subtitle', 120),
                'image_url' => $url('image_url', 500, $title),
                'url' => $url('url', 500, $title),
                'meta' => $text('meta', 80),
                'source' => $text('source', 60),
                'rating' => $rating > 0 ? number_format(max(0.5, min(10, round($rating * 2) / 2)), 1, '.', '') : null,
                'state' => $rated ? ($one('state', PROFILE_FAVORITE_STATES, '') ?: null) : null,
                'review' => $review !== '' ? $review : null,
                'info' => $info ? json_encode($info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'image_wide' => $url('image_wide', 500, $title),
            ];
    }

    return null;
}

/**
 * Le righe di un tipo pulite e contate, come verranno salvate.
 *
 * @param bool $over  tiene in coda anche quelli oltre il tetto (`sort_order` dal tetto in su)
 * @return array<int,array<string,?string>> con `is_visible` e `sort_order`
 */
function profile_items_clean(string $type, array $rows, bool $isPremium, bool $strict = true, bool $over = false): array
{
    $limit = profile_item_limit($type, $isPremium);
    $clean = [];
    $perKind = [];
    foreach ($rows as $row) {
        if (!is_array($row)) continue;
        $values = profile_item_clean($type, $row, $isPremium, $strict);
        if ($values === null) continue;

        // I preferiti sono quattro liste in una tabella: tetto e posizione per lista.
        $group = $type === 'favorites' ? (string)$values['kind'] : '';
        $position = $perKind[$group] ?? 0;
        if ($position >= $limit && !$over) continue;
        $perKind[$group] = $position + 1;

        $hidden = in_array($row['is_visible'] ?? true, [false, 0, '0', ''], true);
        $clean[] = $values + ['is_visible' => $hidden ? '0' : '1', 'sort_order' => (string)$position];
    }
    return $clean;
}

/**
 * Salva una lista: aggiorna le righe che ci sono gia', aggiunge le nuove e
 * toglie quelle sparite. Oltre il tetto non si aggiunge niente, ma quello che
 * c'era gia' resta com'era. Da chiamare dentro una transazione.
 */
function profile_items_save(mysqli $mysqli, int $userId, string $type, array $rows, bool $isPremium, bool $strict = true): void
{
    $spec = PROFILE_ITEM_TABLES[$type] ?? null;
    if ($spec === null) return;
    if ($type === 'favorites' && !profile_favorites_available($mysqli)) return;
    // Senza la colonna `design` un blocco non ha dove stare: quelli salvati restano com'erano.
    if ($type === 'blocks' && !profile_sections_ready($mysqli)) return;

    $columns = profile_item_columns($mysqli, $type);
    $table = $spec['table'];
    $limit = profile_item_limit($type, $isPremium);
    $wanted = profile_items_clean($type, $rows, $isPremium, $strict, true);

    $stmt = $mysqli->prepare("SELECT id, `" . implode('`, `', $columns) . "`, is_visible, sort_order FROM `$table` WHERE utente_id = ? ORDER BY sort_order, id");
    if (!$stmt) throw new RuntimeException('profile_items_save: ' . $table);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $old = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $old[(int)$row['id']] = $row;
    }
    $stmt->close();

    $signature = static fn(array $row, array $keys): string => implode("\x1f", array_map(static fn(string $k): string => (string)($row[$k] ?? ''), $keys));
    $matched = [];
    // Prima le righe identiche, poi quelle riconoscibili (stesso titolo, stesso indirizzo).
    foreach ([$columns, $spec['same']] as $keys) {
        $byKey = [];
        foreach ($old as $id => $row) {
            if (!in_array($id, $matched, true)) $byKey[$signature($row, $keys)][] = $id;
        }
        foreach ($wanted as $i => $row) {
            if (isset($matched[$i])) continue;
            $key = $signature($row, $keys);
            if (!empty($byKey[$key])) $matched[$i] = array_shift($byKey[$key]);
        }
    }

    $run = static function (string $sql, array $values) use ($mysqli, $table): void {
        $stmt = $mysqli->prepare($sql);
        if (!$stmt) throw new RuntimeException('profile_items_save: ' . $table);
        $stmt->bind_param(str_repeat('s', count($values)), ...$values);
        $done = $stmt->execute();
        $stmt->close();
        if (!$done) throw new RuntimeException('profile_items_save: ' . $table);
    };

    foreach (array_diff(array_keys($old), $matched) as $id) {
        $run("DELETE FROM `$table` WHERE id = ? AND utente_id = ?", [$id, $userId]);
    }

    foreach ($wanted as $i => $row) {
        $all = [...$columns, 'is_visible', 'sort_order'];
        if ((int)$row['sort_order'] >= $limit) {
            if (!isset($matched[$i])) continue;
            $row = array_intersect_key($old[$matched[$i]], array_flip($columns)) + $row;
        }
        $values = array_map(static fn(string $c): ?string => $row[$c] ?? null, $all);
        if (!isset($matched[$i])) {
            $run("INSERT INTO `$table` (utente_id, `" . implode('`, `', $all) . '`) VALUES (?' . str_repeat(', ?', count($all)) . ')', [$userId, ...$values]);
            continue;
        }
        $before = $old[$matched[$i]];
        if ($signature($before, $all) === $signature($row, $all)) continue;
        $touch = $spec['touch'] && $signature($before, $columns) !== $signature($row, $columns) ? ', updated_at = NOW()' : '';
        $run("UPDATE `$table` SET `" . implode('` = ?, `', $all) . "` = ?$touch WHERE id = ? AND utente_id = ?", [...$values, $matched[$i], $userId]);
    }
}

/** Le liste di un salvataggio: campo del form => tipo. */
const PROFILE_ITEM_FIELDS = [
    'socials_json' => 'socials', 'links_json' => 'links', 'projects_json' => 'projects', 'contents_json' => 'contents',
    'blocks_json' => 'blocks', 'embeds_json' => 'embeds', 'favorites_json' => 'favorites',
];

/** Tutte le liste insieme, da `$_POST` o dai dati di un preset. */
function profile_items_save_all(mysqli $mysqli, int $userId, array $source, bool $isPremium, bool $strict = true): void
{
    foreach (PROFILE_ITEM_FIELDS as $field => $type) {
        $rows = json_decode((string)($source[$field] ?? '[]'), true);
        profile_items_save($mysqli, $userId, $type, is_array($rows) ? $rows : [], $isPremium, $strict);
    }
}

/**
 * I badge («achievement_12», «custom_3» o il solo numero di un achievement) e i
 * personaggi da mostrare, nell'ordine scelto. Si salvano solo quelli che l'utente ha.
 */
function profile_picks_save(mysqli $mysqli, int $userId, array $badges, array $characters): void
{
    $run = static function (string $sql, string $types, ...$values) use ($mysqli): void {
        $stmt = $mysqli->prepare($sql);
        if (!$stmt) throw new RuntimeException('profile_picks_save');
        $stmt->bind_param($types, ...$values);
        $done = $stmt->execute();
        $stmt->close();
        if (!$done) throw new RuntimeException('profile_picks_save');
    };

    $run('DELETE FROM utenti_profile_badges WHERE utente_id = ?', 'i', $userId);
    $run('UPDATE user_custom_badges SET is_visible = 0, sort_order = 999 WHERE utente_id = ?', 'i', $userId);
    foreach (array_values($badges) as $i => $badge) {
        if (!is_scalar($badge) || !preg_match('/^(?:(custom|achievement)_)?(\d+)$/', trim((string)$badge), $m) || (int)$m[2] <= 0) continue;
        if ($m[1] === 'custom') {
            $run('UPDATE user_custom_badges SET is_visible = 1, sort_order = ? WHERE utente_id = ? AND badge_id = ?', 'iii', $i, $userId, (int)$m[2]);
        } else {
            $run('INSERT INTO utenti_profile_badges (utente_id, achievement_id, sort_order, is_visible)
                  SELECT ?, ua.achievement_id, ?, 1 FROM utenti_achievement ua WHERE ua.utente_id = ? AND ua.achievement_id = ? LIMIT 1', 'iiii', $userId, $i, $userId, (int)$m[2]);
        }
    }

    $run('DELETE FROM utenti_profile_characters WHERE utente_id = ?', 'i', $userId);
    foreach (array_slice(array_values($characters), 0, 12) as $i => $character) {
        if (!is_numeric($character) || (int)$character <= 0) continue;
        $run('INSERT INTO utenti_profile_characters (utente_id, personaggio_id, sort_order, is_visible)
              SELECT ?, up.personaggio_id, ?, 1 FROM utenti_personaggi up WHERE up.utente_id = ? AND up.personaggio_id = ? LIMIT 1', 'iiii', $userId, $i, $userId, (int)$character);
    }
}
