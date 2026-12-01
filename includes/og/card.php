<?php
declare(strict_types=1);

/**
 * Le card 1200×630 delle anteprime: cosa c'e' scritto, a che indirizzo stanno
 * e dove si conservano. Il disegno e' in includes/og/draw.php.
 *
 * Una card e' descritta da una scheda:
 *   title, sub, meta   i tre testi (il secondo e il terzo possono mancare)
 *   tile               l'immagine nel riquadro, un percorso del sito
 *
 * Nell'indirizzo non passa mai testo: solo quale pagina o quale contenuto, e
 * la lingua. I testi li legge il server, dal registro o dal database, con le
 * stesse regole delle pagine: quello che un ospite non vede non ha una card.
 */

/** Da alzare quando cambia il disegno: le card gia' fatte si rifanno. */
const CRIPSUM_OG_CARD_VERSION = 1;
const CRIPSUM_OG_CARD_TILE = '/img/amongus-logo.jpg';
const CRIPSUM_OG_CARD_TYPES = ['pedia', 'ohpy', 'banner', 'shitpost', 'rimasto'];

/** Quante card si tengono, e per quanti giorni senza che nessuno le chieda. */
const CRIPSUM_OG_CARD_MAX = 600;
const CRIPSUM_OG_CARD_DAYS = 60;

function cripsum_og_font(string $weight): string
{
    return dirname(__DIR__, 2) . '/assets/fonts/Poppins-' . $weight . '.ttf';
}

/** Vero se il server sa disegnare: senza, le anteprime usano l'immagine del sito. */
function cripsum_og_cards_ready(): bool
{
    static $ready = null;

    return $ready ??= function_exists('imagecreatetruecolor') && function_exists('imagettftext')
        && function_exists('imagejpeg') && function_exists('imagecreatefromstring')
        && is_readable(cripsum_og_font('Regular')) && is_readable(cripsum_og_font('SemiBold'));
}

// ── Le schede ────────────────────────────────────────────────────────────────

/** La card di una pagina del registro, o null se non ne ha una. */
function cripsum_og_card_route(string $key, string $lang): ?array
{
    $row = cripsum_og_registry()[$key] ?? null;
    $card = $row['card'] ?? (isset($row['image']) ? false : CRIPSUM_OG_CARD_TILE);
    if ($row === null || $card === false) {
        return null;
    }

    [$title, $sub] = $row[$lang] ?? $row['it'] ?? $row['en'];
    // «Squadra - Duelli»: il nome della pagina, e sotto la sezione.
    $parts = explode(' - ', $title, 2);

    return [
        'title' => $parts[0],
        'sub' => $sub,
        'meta' => isset($parts[1]) && $parts[1] !== 'Cripsum' ? $parts[1] : '',
        'tile' => $card,
    ];
}

/** La card di un contenuto, o null se non c'e' o non e' pubblico. */
function cripsum_og_card_entity(mysqli $mysqli, string $type, int $id, string $lang): ?array
{
    if ($id <= 0) {
        return null;
    }
    try {
        return match ($type) {
            'pedia' => cripsum_og_card_pedia($mysqli, $id, $lang),
            'ohpy' => cripsum_og_card_player($mysqli, $id, $lang),
            'banner' => cripsum_og_card_banner($mysqli, $id, $lang),
            'shitpost', 'rimasto' => cripsum_og_card_post($mysqli, $type, $id, $lang),
            default => null,
        };
    } catch (Throwable $e) {
        error_log('[og] card ' . $type . ' ' . $id . ': ' . $e->getMessage());

        return null;
    }
}

function cripsum_og_card_pedia(mysqli $mysqli, int $id, string $lang): ?array
{
    if (!cripsum_og_table_exists($mysqli, 'cripsumpedia_entries')) {
        return null;
    }
    $deleted = cripsum_og_column_exists($mysqli, 'cripsumpedia_entries', 'deleted_at') ? ' AND deleted_at IS NULL' : '';
    $stmt = $mysqli->prepare("SELECT entry_type, title, title_en, subtitle, subtitle_en, description, description_en, image_url, banner_url
        FROM cripsumpedia_entries WHERE id = ? AND status = 'published'$deleted LIMIT 1");
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }

    $en = $lang === 'en';
    $pick = static function (string $field) use ($row, $en): string {
        $other = trim((string)$row[$field . '_en']);

        return $en && $other !== '' ? $other : trim((string)$row[$field]);
    };
    $kind = ['person' => ['Persona', 'Person'], 'event' => ['Evento', 'Event'], 'meme' => ['Meme', 'Meme']][$row['entry_type']] ?? ['', ''];

    return [
        'title' => $pick('title'),
        'sub' => $pick('subtitle') ?: strip_tags($pick('description')),
        'meta' => 'Cripsumpedia' . ($kind[0] !== '' ? ' · ' . $kind[$en ? 1 : 0] : ''),
        'tile' => trim((string)$row['image_url']) ?: trim((string)$row['banner_url']) ?: CRIPSUM_OG_CARD_TILE,
    ];
}

function cripsum_og_card_player(mysqli $mysqli, int $id, string $lang): ?array
{
    require_once __DIR__ . '/../esports/esports.php';
    $teamRow = esports_ready($mysqli) ? esports_team_row($mysqli) : null;
    if (!$teamRow) {
        return null;
    }

    $team = esports_team_view($teamRow, $lang);
    $players = array_map(static fn(array $r): array => esports_player_view($r, $lang), esports_player_rows($mysqli, $team['id']));
    $groups = esports_group_players($players, $team['show_ex'], false);
    foreach (array_merge($groups['lineup'], $groups['bench'], $groups['former']) as $player) {
        if ($player['id'] === $id) {
            return [
                'title' => $player['nickname'],
                'sub' => $player['tagline'] !== '' ? $player['tagline'] : $player['role_label'],
                'meta' => $team['label'] . ' · ' . $team['game'],
                'tile' => cripsum_og_local_file($player['photo']) !== null ? $player['photo'] : ($team['cover'] ?: $team['logo'] ?: CRIPSUM_OG_CARD_TILE),
            ];
        }
    }

    return null;
}

function cripsum_og_card_banner(mysqli $mysqli, int $id, string $lang): ?array
{
    $banner = cripsum_og_banners($mysqli)[(string)$id] ?? null;
    if ($banner === null) {
        return null;
    }
    $text = cripsum_og_banner_text($banner, $lang);

    return ['title' => $text['name'], 'sub' => $text['line'], 'meta' => 'Lootbox', 'tile' => cripsum_og_banner_image($mysqli, $banner) ?: '/img/cassa.png'];
}

/** Serve ai post che non hanno una foto da mostrare: di uno spoiler non si dice altro. */
function cripsum_og_card_post(mysqli $mysqli, string $type, int $id, string $lang): ?array
{
    $table = $type === 'rimasto' ? 'toprimasti' : 'shitposts';
    if (!cripsum_og_table_exists($mysqli, $table)) {
        return null;
    }
    $stmt = $mysqli->prepare("SELECT p.titolo, u.username FROM $table p LEFT JOIN utenti u ON u.id = p.id_utente WHERE p.id = ? AND p.approvato = 1 LIMIT 1");
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }

    $section = cripsum_og_registry()[$type === 'rimasto' ? 'rimasti' : 'shitpost'];
    $name = $section[$lang][0];
    $title = trim((string)$row['titolo']);

    return [
        'title' => $title !== '' ? $title : $name,
        'sub' => trim((string)$row['username']) !== '' ? '@' . trim((string)$row['username']) : '',
        'meta' => $title !== '' ? $name : '',
        'tile' => CRIPSUM_OG_CARD_TILE,
    ];
}

// ── Indirizzi ────────────────────────────────────────────────────────────────

/**
 * Il testo di una scheda pronto da disegnare: senza i segni che il carattere
 * non ha (emoji, altri alfabeti). Se del titolo non resta niente vale la
 * sezione.
 */
function cripsum_og_card_clean(array $spec): array
{
    foreach (['title', 'sub', 'meta'] as $field) {
        $text = html_entity_decode((string)$spec[$field], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = mb_scrub($text, 'UTF-8');
        // Latino con gli accenti, la punteggiatura comune, € e ™.
        $text = (string)preg_replace('/[^\x{20}-\x{7E}\x{A1}-\x{17F}\x{2013}\x{2014}\x{2018}-\x{201A}\x{201C}-\x{201E}\x{2022}\x{2026}\x{2039}\x{203A}\x{20AC}\x{2122}]/u', ' ', $text);
        $spec[$field] = cripsum_og_trim((string)preg_replace('/\s+/u', ' ', $text), $field === 'title' ? 120 : 180);
    }
    if (!preg_match('/[\p{L}\p{N}]/u', $spec['title'])) {
        $spec['title'] = $spec['meta'] !== '' ? $spec['meta'] : 'Cripsum™';
        $spec['meta'] = '';
    }

    return $spec;
}

/** L'impronta di una card: cambia quando cambiano testi, immagine o disegno. */
function cripsum_og_card_hash(array $spec): string
{
    $file = cripsum_og_local_file($spec['tile']);

    return substr(sha1(json_encode([CRIPSUM_OG_CARD_VERSION, $spec['title'], $spec['sub'], $spec['meta'], $spec['tile'], $file !== null ? (int)@filemtime($file) : 0],
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)), 0, 16);
}

/** L'indirizzo della card di una pagina, o '' se non si puo' fare. */
function cripsum_og_card_route_url(string $key, string $lang): string
{
    $spec = cripsum_og_cards_ready() ? cripsum_og_card_route($key, $lang) : null;

    return $spec === null ? '' : cripsum_og_abs('/api/og/card.php?' . http_build_query(
        ['p' => $key, 'l' => $lang, 'v' => cripsum_og_card_hash(cripsum_og_card_clean($spec))]
    ));
}

/** L'indirizzo della card di un contenuto, o '' se non si puo' fare o non e' pubblico. */
function cripsum_og_card_entity_url(mysqli $mysqli, string $type, int $id, string $lang): string
{
    $spec = cripsum_og_cards_ready() ? cripsum_og_card_entity($mysqli, $type, $id, $lang) : null;

    return $spec === null ? '' : cripsum_og_abs('/api/og/card.php?' . http_build_query(
        ['t' => $type, 'id' => $id, 'l' => $lang, 'v' => cripsum_og_card_hash(cripsum_og_card_clean($spec))]
    ));
}

// ── Copie su disco ───────────────────────────────────────────────────────────

/** La cartella delle card gia' disegnate (chiusa dal .htaccess), o '' se non si puo' scrivere. */
function cripsum_og_card_dir(): string
{
    $dir = dirname(__DIR__, 2) . '/uploads/og_cache';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return '';
    }

    return is_writable($dir) ? $dir : '';
}

/**
 * Il JPEG di una scheda, dalla copia o disegnato adesso. Il nome del file e'
 * l'impronta calcolata qui, non quella dell'indirizzo: chiedere indirizzi
 * inventati non crea file. Null se il disegno non riesce.
 */
function cripsum_og_card_jpeg(array $spec): ?string
{
    $spec = cripsum_og_card_clean($spec);
    $dir = cripsum_og_card_dir();
    $file = $dir === '' ? '' : $dir . '/' . cripsum_og_card_hash($spec) . '.jpg';

    if ($file !== '' && is_file($file)) {
        $jpeg = (string)@file_get_contents($file);
        if (str_starts_with($jpeg, "\xFF\xD8")) {
            if ((int)@filemtime($file) < time() - 86400) {
                @touch($file);
            }

            return $jpeg;
        }
    }

    require_once __DIR__ . '/draw.php';
    $jpeg = cripsum_og_draw($spec);
    if ($jpeg !== null && $file !== '') {
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $jpeg) !== strlen($jpeg) || !@rename($tmp, $file)) {
            @unlink($tmp);
        }
        if (random_int(1, 30) === 1) {
            cripsum_og_card_sweep($dir);
        }
    }

    return $jpeg;
}

/** Toglie le card che nessuno chiede da un pezzo e, se sono troppe, le piu' vecchie. */
function cripsum_og_card_sweep(string $dir, int $max = CRIPSUM_OG_CARD_MAX, int $days = CRIPSUM_OG_CARD_DAYS): int
{
    $files = [];
    $removed = 0;
    foreach (glob($dir . '/*') ?: [] as $file) {
        $time = (int)@filemtime($file);
        $stale = str_ends_with($file, '.tmp') ? $time < time() - 3600 : $time < time() - $days * 86400;
        if ($stale) {
            $removed += @unlink($file) ? 1 : 0;
        } elseif (str_ends_with($file, '.jpg')) {
            $files[$file] = $time;
        }
    }
    asort($files);
    foreach (array_slice(array_keys($files), 0, max(0, count($files) - $max)) as $file) {
        $removed += @unlink($file) ? 1 : 0;
    }

    return $removed;
}
