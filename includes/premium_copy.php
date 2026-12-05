<?php
declare(strict_types=1);

/**
 * Prezzo, condizioni e vantaggi di Cripsum™ Premium, scritti in un posto solo.
 *
 * Li mostrano la homepage (includes/home_next.php) e il checkout
 * (includes/checkout_next.php): se cambia il prezzo o un vantaggio, si
 * cambia qui e le due pagine restano allineate. Il prezzo che
 * si paga davvero non dipende da questo file: lo decide il server quando apre
 * il pagamento (api/create_checkout_session.php, api/create_paypal_order.php).
 *
 * Ogni vantaggio e' una coppia [icona, testo]: 'coin' per i Godos, 'gem' per
 * il resto. Il testo contiene dei <strong> e va stampato cosi' com'e': e'
 * scritto qui sotto, non arriva da nessun utente.
 *
 * Lo sconto nello Shop Godos compare solo se lo shop e' aperto a tutti e lo
 * sconto Premium del pannello non e' 0 (cripsum_premium_shop_pct).
 *
 * @return array{price:string, terms:string, lead:string, perks:list<array{0:string,1:string}>}
 */
function cripsum_premium_copy(string $lang): array
{
    $shop = cripsum_premium_shop_pct();
    if ($lang === 'en') {
        return [
            'price' => '€2.99',
            'terms' => 'One-time, no subscription',
            'lead'  => 'Get premium perks, double your rewards, and show off your support to the community.',
            'perks' => [
                ['coin', '<strong>25.000 Godos</strong> instantly upon purchase'],
                ['coin', 'Daily claim of <strong>500 Godos</strong> in Lootbox'],
                ['coin', '<strong>Double Godos (2x)</strong> on Daily &amp; Weekly missions'],
                ...($shop > 0 ? [['coin', '<strong>' . $shop . '% off</strong> everything in the Godos Shop']] : []),
                ['gem', 'Unlock <strong>premium profile customization</strong>'],
                ['gem', '<strong>Cripsum Rewind any day</strong>, not just one week a year'],
                ['gem', 'Exclusive <strong>premium gem tag</strong> next to your name'],
                ['gem', '<strong>Featured</strong> in the homepage Supporters list'],
            ],
        ];
    }

    return [
        'price' => '€2,99',
        'terms' => 'Una tantum, nessun abbonamento',
        'lead'  => 'Ottieni vantaggi esclusivi, raddoppia i tuoi Godos e supporta la community.',
        'perks' => [
            ['coin', '<strong>25.000 Godos</strong> subito all\'acquisto'],
            ['coin', 'Riscatto giornaliero di <strong>500 Godos Lootbox</strong>'],
            ['coin', '<strong>Doppio boost (2x)</strong> sui Godos delle missioni'],
            ...($shop > 0 ? [['coin', '<strong>Sconto del ' . $shop . '%</strong> su tutto lo Shop Godos']] : []),
            ['gem', 'Sblocco della <strong>personalizzazione premium</strong> nei profili'],
            ['gem', '<strong>Cripsum Rewind quando vuoi</strong>, non solo una settimana l\'anno'],
            ['gem', '<strong>Tag premium</strong> con diamante vicino al tuo nome'],
            ['gem', '<strong>Nome in evidenza</strong> nella lista sostenitori'],
        ],
    ];
}

/**
 * Lo sconto Premium dello Shop Godos (pannello › Shop Godos › Impostazioni),
 * 0 se lo shop non e' aperto a tutti. Una query leggera sulle impostazioni,
 * senza caricare lo shop; se la tabella non c'e' ancora, 0.
 */
function cripsum_premium_shop_pct(): int
{
    static $pct = null;
    if ($pct !== null) {
        return $pct;
    }
    $pct = 0;
    $mysqli = $GLOBALS['mysqli'] ?? null;
    if (!$mysqli instanceof mysqli) {
        return $pct;
    }
    try {
        // Come COSM_SETTINGS_DEFAULTS (includes/cosmetics/schema.php) quando la riga non c'e'.
        $set = ['aperto' => '0', 'sconto_premium' => '10'];
        $res = $mysqli->query("SELECT chiave, valore FROM cosmetic_settings WHERE chiave IN ('aperto', 'sconto_premium')");
        while ($res && ($row = $res->fetch_assoc())) {
            $set[(string)$row['chiave']] = (string)$row['valore'];
        }
        $pct = $set['aperto'] === '1' ? max(0, min(30, (int)$set['sconto_premium'])) : 0;
    } catch (Throwable $e) {
        $pct = 0;
    }
    return $pct;
}
