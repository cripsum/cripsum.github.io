<?php
/*
 * Catalogo delle mappe di Subway Surfers: e' l'unica fonte per la pagina
 * (card, filtri), per subway.js (letto dal JSON stampato nella pagina) e per
 * la whitelist delle API (includes/subway_helpers.php).
 *
 * Tutte le mappe caricano la build Unity direttamente da jsDelivr CDN.
 * `mb` e' il peso indicativo del download per mappa.
 */

function subway_catalog(): array
{
    $cdn = static fn(
        string $slug,
        string $name,
        string $region,
        int $hue,
        string $pkg,
        string $build,
        string $loader = 'UnityLoader.2019.2.js',
        ?string $bootstrap = '4399.js',
        int $mb = 53
    ): array => [
        'slug' => $slug,
        'name' => $name,
        'region' => $region,
        'mb' => $mb,
        'hue' => $hue,
        'pkg' => $pkg,
        'build' => $build,
        'loader' => $loader,
        'bootstrap' => $bootstrap,
    ];
    $v2Loader = 'loaders/v2/unity/static/UnityLoader.2019.2.js';

    return [
        $cdn('london', 'London', 'europe', 350, 'subwaylondon@1.0.0', 'Build/London.json', 'UnityLoader.2019.2.js', '4399.js', 54),
        $cdn('saintpetersburg', 'Saint Petersburg', 'europe', 205, 'subwaystpetersburg@1.0.0', 'Build/StPetersburg.json', $v2Loader),
        $cdn('iceland', 'Iceland', 'europe', 190, 'subwayiceland@1.0.0', 'Build/Iceland/Iceland_1.json'),
        $cdn('berlin', 'Berlin', 'europe', 45, 'subwayberlin@1.0.0', 'Build/Berlin.json', 'UnityLoader.2019.2.js', '4399.js', 54),
        $cdn('monaco', 'Monaco', 'europe', 330, 'subwaymonaco@1.1.0', 'Build/Monaco.json', 'UnityLoader.2019.2.js', '4399.js', 52),
        $cdn('zurich', 'Zurich', 'europe', 0, 'subwayzurich@1.1.3', 'Build/ZurichNewPrivacy.json'),

        $cdn('neworleans', 'New Orleans', 'america', 275, 'subwayneworleans@1.0.0', 'Build/NewOrleans.json'),
        $cdn('havana', 'Havana', 'america', 15, 'subwayhavana@2.0.0', 'Build/Havana_4.json', $v2Loader),
        $cdn('mexico', 'Mexico', 'america', 140, 'subwaymexico@1.0.0', 'Build/Mexico/Mexico3.json', 'UnityLoader.2019.2.js', 'subwaySurf14.08.js'),
        $cdn('miami', 'Miami', 'america', 310, 'subwaymiami@1.0.0', 'Build/Miami/subway_miami_v1.json', 'UnityLoader.2019.2.js', null, 54),
        $cdn('houston', 'Houston', 'america', 30, 'subwayhouston@1.1.0', 'Build/Houston/Houston.json', 'UnityLoader.2019.2.js', '4399.sf.js'),
        $cdn('sanfrancisco', 'San Francisco', 'america', 12, 'subwaysanfrancisco@1.0.0', 'Build/SanFrancisco.json', 'UnityLoader.2019.2.js', '4399.js', 52),

        $cdn('beijing', 'Beijing', 'asia', 0, 'subwaybeijing@1.0.0', 'Build/Beijing_2.json', $v2Loader, '4399.js', 54),

        $cdn('winterholiday', 'Winter Holiday', 'event', 185, 'subwaywinterholiday@1.0.0', 'Build/WinterHoliday/WinterHoliday.json', 'UnityLoader.2019.2.js', 'subwaySurf14.08.js', 54),
    ];
}

function subway_catalog_active(): array
{
    return subway_catalog();
}

function subway_catalog_slugs(): array
{
    return array_column(subway_catalog(), 'slug');
}
