<?php
/**
 * Shop Godos — tutto quello che serve alla pagina in una richiesta.
 *
 * GET ?lang=it|en
 *   week      lunedi' della vetrina, fine (timestamp e ISO), secondi rimasti
 *   balance   Godos e Shards
 *   rotation  Set e pezzi in vetrina (con lo sconto dell'affare)
 *   items     catalogo pubblico con l'offerta di adesso per ogni pezzo
 *   sets      i Set con il prezzo che scala sui pezzi mancanti
 *   loadout   cosa hai addosso (pezzi e badge accanto al nome), presets
 *   badges    i badge che puoi mettere accanto al nome
 *
 * Lo stesso stato la pagina /it/shop lo mette gia' nell'HTML
 * (cosm_state_payload() in includes/cosmetics/state.php); questa API serve
 * quando cambia la vetrina a pagina aperta.
 *
 * Solo per chi e' collegato; finche' lo shop e' chiuso, solo lo staff.
 */
require_once __DIR__ . '/../../includes/cosmetics/api.php';

[$mysqli, $user, , $lang] = cosm_api_begin('GET');

cosm_api_run($lang, static fn(): array => cosm_state_payload($mysqli, $user, $lang));
