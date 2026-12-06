<?php

declare(strict_types=1);

/**
 * Shop Godos — i messaggi delle API in italiano e in inglese.
 * cosm_t('poveri', 'en', ['n' => '1.500']) → "You need 1,500 more Godos."
 */

function cosm_strings(): array
{
    return [
        'metodo' => ['Metodo non consentito.', 'Method not allowed.'],
        'login' => ['Devi accedere per usare lo Shop Godos.', 'You need to log in to use the Godos Shop.'],
        'sessione' => ['Sessione scaduta. Ricarica la pagina.', 'Session expired. Reload the page.'],
        'bannato' => ['Il tuo account è sospeso.', 'Your account is suspended.'],
        'chiuso' => ['Lo Shop Godos apre a breve.', 'The Godos Shop opens soon.'],
        'preparazione' => ['Lo Shop Godos è in preparazione. Riprova tra poco.', 'The Godos Shop is being prepared. Try again shortly.'],
        'richiesta' => ['Richiesta non valida.', 'Invalid request.'],
        'non_trovato' => ['Questo pezzo non esiste.', 'This item does not exist.'],
        'set_non_trovato' => ['Questo Set non esiste.', 'This Set does not exist.'],
        'occupato' => ['Un altro acquisto è in corso. Riprova tra un attimo.', 'Another purchase is in progress. Try again in a moment.'],
        'posseduto' => ['Ce l\'hai già.', 'You already own it.'],
        'set_completo' => ['Hai già tutti i pezzi di questo Set.', 'You already own every piece of this Set.'],
        'esclusivo' => ['Questo pezzo è esclusivo e non è in vendita.', 'This item is exclusive and not for sale.'],
        'inattivo' => ['Questo pezzo non è in vendita.', 'This item is not for sale.'],
        'presto' => ['Non è ancora in vendita.', 'It is not on sale yet.'],
        'finito' => ['Non è più in vendita.', 'It is no longer on sale.'],
        'esaurito' => ['Esaurito.', 'Sold out.'],
        'fuori_vetrina' => ['Non è in vetrina questa settimana.', 'It is not in the showcase this week.'],
        'prezzo_cambiato' => ['Il prezzo è cambiato: ora costa {prezzo} Godos.', 'The price has changed: it now costs {prezzo} Godos.'],
        'poveri' => ['Ti mancano {n} Godos.', 'You need {n} more Godos.'],
        'errore' => ['Qualcosa è andato storto. Riprova.', 'Something went wrong. Try again.'],
        'non_tuo' => ['Non possiedi questo pezzo.', 'You do not own this item.'],
        'tipo_sbagliato' => ['Questo pezzo non va in quella casella.', 'This item does not go in that slot.'],
        'set_incompleto' => ['Ti mancano dei pezzi di questo Set.', 'You are missing some pieces of this Set.'],
        'preset_nome' => ['Dai un nome al look (massimo 40 caratteri).', 'Give the look a name (40 characters max).'],
        'preset_troppi' => ['Puoi salvare al massimo {n} look.', 'You can save at most {n} looks.'],
        'preset_vuoto' => ['Non hai niente addosso da salvare.', 'You are not wearing anything to save.'],
        'preset_non_trovato' => ['Questo look non esiste più.', 'This look no longer exists.'],
        'badge_troppi' => ['Accanto al nome puoi mettere al massimo {n} badge.', 'You can show at most {n} badges next to your name.'],
        'badge_non_tuo' => ['Non hai questo badge.', 'You do not have this badge.'],
        'negozio_cambiato' => ['Il negozio è cambiato: ricarica la pagina.', 'The shop has changed: reload the page.'],
    ];
}

function cosm_t(string $key, string $lang = 'it', array $vars = []): string
{
    $row = cosm_strings()[$key] ?? cosm_strings()['errore'];
    $text = $lang === 'en' ? $row[1] : $row[0];
    foreach ($vars as $name => $value) {
        $text = str_replace('{' . $name . '}', (string)$value, $text);
    }
    return $text;
}

/** Numero con il separatore delle migliaia della lingua (1.500 / 1,500). */
function cosm_num(int $value, string $lang = 'it'): string
{
    return $lang === 'en' ? number_format($value, 0, '.', ',') : number_format($value, 0, ',', '.');
}
