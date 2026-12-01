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
 * I banner a tempo aperti adesso, per chiave. Lo standard non c'e': e' sempre
 * lo stesso e per lui bastano i testi del registro.
 *
 * Legge i banner e basta. gacha_lootbox_state() qui non si usa: vuole un
 * utente e spedisce gli avvisi della wishlist.
 */
function cripsum_og_banners(mysqli $mysqli): array
{
    require_once __DIR__ . '/../gacha/banners.php';

    return array_filter(gacha_banners($mysqli), static fn(array $b): bool => $b['tipo'] !== 'standard' && gacha_banner_status($b) === 'attivo');
}

/** Nome del banner e riga «Banner evento, aperto fino al 14 dicembre». */
function cripsum_og_banner_text(array $banner, string $lang): array
{
    $en = $lang === 'en';
    $kind = [
        'evento' => ['Banner evento', 'Event banner'],
        'selezione' => ['Banner selezione', 'Selection banner'],
        'principiante' => ['Banner principiante', 'Beginner banner'],
    ][$banner['tipo']][$en ? 1 : 0];
    $end = gacha_ts($banner['data_fine']);

    return [
        'name' => trim((string)($en && $banner['nome_en'] ? $banner['nome_en'] : $banner['nome'])),
        'line' => $kind . ($end === null ? '' : ($en ? ', open until ' : ', aperto fino al ') . cripsum_og_date($end, $lang)) . '.',
    ];
}

/** L'immagine del banner: la sua arte, il suo sfondo, il personaggio rate-up. */
function cripsum_og_banner_image(mysqli $mysqli, array $banner): string
{
    return gacha_media($banner['arte']) ?? gacha_media($banner['sfondo'])
        ?? gacha_media(gacha_characters($mysqli)[$banner['rateup_id'] ?? 0]['img_url'] ?? null) ?? '';
}

/**
 * La Lootbox per i bot: il banner di ?banner=<chiave> se e' aperto, altrimenti
 * il primo evento. Senza, i testi del registro.
 */
function cripsum_og_lootbox(mysqli $mysqli, string $lang): array
{
    $live = cripsum_og_banners($mysqli);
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

    $text = cripsum_og_banner_text($banner, $lang);

    return array_filter([
        'title' => $text['name'] !== '' ? $text['name'] . ' · Lootbox - Cripsum™' : '',
        'description' => $text['line'] . ' ' . cripsum_og_registry()['lootbox'][$lang][1],
        'image' => cripsum_og_card_entity_url($mysqli, 'banner', (int)$banner['id'], $lang) ?: cripsum_og_banner_image($mysqli, $banner),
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

/** Il file di un'immagine del sito, o null: solo dentro img/ e uploads/, mai da fuori. */
function cripsum_og_local_file(string $url): ?string
{
    $path = str_starts_with($url, cripsum_og_site_url() . '/') ? substr($url, strlen(cripsum_og_site_url())) : $url;
    if (str_starts_with($path, 'img/') || str_starts_with($path, 'uploads/')) {
        $path = '/' . $path;
    }
    $path = rawurldecode(explode('?', $path, 2)[0]);
    if (str_contains($path, "\0") || !preg_match('~^/(?:img|uploads)/.+\.(?:jpe?g|png|gif|webp|avif)$~i', $path)) {
        return null;
    }

    $root = str_replace('\\', '/', (string)realpath(dirname(__DIR__, 2)));
    $file = str_replace('\\', '/', (string)realpath($root . $path));

    return preg_match('~^' . preg_quote($root, '~') . '/(?:img|uploads)/~', $file) && is_file($file) ? $file : null;
}

/**
 * Tipo e misure vere di un'immagine del sito, o null: di quelle che escono da
 * un endpoint o da un altro sito non si dichiara niente, invece di inventare.
 */
function cripsum_og_image_info(string $url): ?array
{
    if (str_starts_with($url, cripsum_og_site_url() . '/api/og/card.php?')) {
        return ['image_type' => 'image/jpeg', 'image_width' => '1200', 'image_height' => '630'];
    }

    $file = cripsum_og_local_file($url);
    $size = $file !== null ? @getimagesize($file) : false;

    return $size && $size[0] > 0 && $size[1] > 0
        ? ['image_type' => (string)$size['mime'], 'image_width' => (string)$size[0], 'image_height' => (string)$size[1]]
        : null;
}
