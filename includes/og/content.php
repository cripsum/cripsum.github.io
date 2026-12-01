<?php
declare(strict_types=1);

/**
 * Anteprime che dipendono dal database e che la pagina non puo' preparare da
 * se': quelle delle pagine con login, dove ai bot si risponde prima che la
 * pagina parta. Le richiama il campo 'content' del registro.
 *
 * Ogni funzione torna i campi da sostituire a quelli del registro, o un array
 * vuoto quando non c'e' niente da dire di diverso.
 */

/**
 * Il banner della Lootbox: quello di ?banner=<chiave> se e' attivo, altrimenti
 * il primo evento attivo. Il banner standard c'e' sempre: per lui bastano i
 * testi del registro.
 *
 * Legge i banner e basta. gacha_lootbox_state() qui non si usa: vuole un
 * utente e spedisce gli avvisi della wishlist.
 */
function cripsum_og_lootbox(mysqli $mysqli, string $lang): array
{
    require_once __DIR__ . '/../gacha/banners.php';

    $live = array_filter(gacha_banners($mysqli), static fn(array $b): bool => $b['tipo'] !== 'standard' && gacha_banner_status($b) === 'attivo');
    $wanted = is_string($_GET['banner'] ?? null) ? $_GET['banner'] : '';
    if ($wanted === 'standard') {
        return [];
    }

    $banner = $live[$wanted] ?? null;
    if ($banner === null) {
        foreach ($live as $candidate) {
            if ($candidate['tipo'] === 'evento') {
                $banner = $candidate;
                break;
            }
        }
    }
    if ($banner === null) {
        return [];
    }

    $en = $lang === 'en';
    $name = trim((string)($en && $banner['nome_en'] ? $banner['nome_en'] : $banner['nome']));
    $kind = [
        'evento' => ['Banner evento', 'Event banner'],
        'selezione' => ['Banner selezione', 'Selection banner'],
        'principiante' => ['Banner principiante', 'Beginner banner'],
    ][$banner['tipo']][$en ? 1 : 0];

    $end = gacha_ts($banner['data_fine']);
    $until = $end === null ? '' : ($en ? ', open until ' : ', aperto fino al ') . cripsum_og_date($end, $lang);
    $image = gacha_media($banner['sfondo']) ?? gacha_media($banner['arte'])
        ?? gacha_media(gacha_characters($mysqli)[$banner['rateup_id'] ?? 0]['img_url'] ?? null);

    return array_filter([
        'title' => $name !== '' ? $name . ' · Lootbox - Cripsum™' : '',
        'description' => $kind . $until . '. ' . cripsum_og_registry()['lootbox'][$lang][1],
        'image' => (string)$image,
        'theme_color' => preg_match('/^#[0-9a-f]{6}$/iD', (string)$banner['colore']) ? strtolower((string)$banner['colore']) : '',
    ]);
}

/** «14 dicembre», «December 14»; con l'anno solo se non e' quello in corso. */
function cripsum_og_date(int $time, string $lang): string
{
    $months = [
        'it' => ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'],
        'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    ][$lang === 'en' ? 'en' : 'it'];
    $month = $months[(int)date('n', $time) - 1];
    $other = date('Y', $time) !== date('Y');

    return $lang === 'en'
        ? $month . ' ' . date('j', $time) . ($other ? ', ' . date('Y', $time) : '')
        : date('j', $time) . ' ' . $month . ($other ? ' ' . date('Y', $time) : '');
}

/**
 * Tipo e misure vere di un'immagine del sito, o null: di quelle che escono da
 * un endpoint o da un altro sito non si dichiara niente, invece di inventare.
 */
function cripsum_og_image_info(string $url): ?array
{
    $path = str_starts_with($url, cripsum_og_site_url() . '/') ? substr($url, strlen(cripsum_og_site_url())) : $url;
    $path = rawurldecode(explode('?', $path, 2)[0]);
    if (!preg_match('~^/(?:img|uploads)/.+\.(?:jpe?g|png|gif|webp|avif)$~i', $path)) {
        return null;
    }

    $root = str_replace('\\', '/', (string)realpath(dirname(__DIR__, 2)));
    $file = str_replace('\\', '/', (string)realpath($root . $path));
    if (!preg_match('~^' . preg_quote($root, '~') . '/(?:img|uploads)/~', $file)) {
        return null;
    }

    $size = @getimagesize($file);

    return $size && $size[0] > 0 && $size[1] > 0
        ? ['image_type' => (string)$size['mime'], 'image_width' => (string)$size[0], 'image_height' => (string)$size[1]]
        : null;
}
