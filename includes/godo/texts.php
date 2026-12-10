<?php

declare(strict_types=1);

/**
 * GODO! — indirizzi, testi e configurazione per il browser (lobby e tavolo).
 * Tutti i testi dell'interfaccia stanno qui in italiano e in inglese: le
 * pagine passano a JS solo quelli della lingua della pagina.
 */

require_once __DIR__ . '/rules.php';
require_once __DIR__ . '/chaos.php';

function godo_urls(string $lang): array
{
    $en = $lang === 'en';
    $base = '/' . $lang . '/godo';
    return [
        'lobby' => $base,
        'table' => $base . ($en ? '/table' : '/tavolo'),
        'room' => $base . ($en ? '/room/' : '/stanza/'),
        'board' => '/' . $lang . '/classifica?tab=godo',
        'profile' => '/u/',
        'cards' => '/assets/godo/cards/',
        'stickers' => '/api/chat/stickers.php',
    ];
}

/** I testi dell'interfaccia: [chiave => [it, en]]. */
function godo_ui_texts(): array
{
    return [
        // Lobby
        'play' => ['Gioca', 'Play'],
        'quick' => ['Partita veloce', 'Quick Play'],
        'quick_sub' => ['Entri nella prima stanza pubblica con un posto libero.', 'Join the first public room with a free seat.'],
        'any_mode' => ['Qualsiasi', 'Any'],
        'code' => ['Codice stanza', 'Room code'],
        'code_ph' => ['GODO-XXXX', 'GODO-XXXX'],
        'enter' => ['Entra', 'Join'],
        'create' => ['Crea una stanza', 'Create a room'],
        'create_btn' => ['Crea stanza', 'Create room'],
        'visibility' => ['Chi entra', 'Who can join'],
        'v_public' => ['Pubblica', 'Public'],
        'v_friends' => ['Solo amici', 'Friends only'],
        'v_private' => ['Privata', 'Private'],
        'v_public_sub' => ['Compare nella lista delle stanze.', 'Shows up in the room list.'],
        'v_friends_sub' => ['La vedono solo i tuoi amici.', 'Only your friends can see it.'],
        'v_private_sub' => ['Si entra solo con il codice GODO-XXXX.', 'Join only with the GODO-XXXX code.'],
        'players' => ['Giocatori', 'Players'],
        'preset' => ['Regole', 'Rules'],
        'house' => ['Regole della casa', 'House rules'],
        'house_sub' => ['Cambia una regola e il preset diventa «Personalizzata».', 'Change any rule and the preset becomes «Custom».'],
        'chaos' => ['Carte Caos', 'Chaos cards'],
        'chaos_sub' => ['Accendi le carte che vuoi nel mazzo, una o due copie.', 'Turn on the cards you want in the deck, one or two copies.'],
        'copies_0' => ['Spenta', 'Off'],
        'copies_1' => ['1 copia', '1 copy'],
        'copies_2' => ['2 copie', '2 copies'],
        'rooms' => ['Stanze aperte', 'Open rooms'],
        'rooms_empty' => ['Nessuna stanza aperta adesso. Creane una o prova la partita veloce.', 'No open rooms right now. Create one or try Quick Play.'],
        'only_space' => ['Con posto libero', 'With a free seat'],
        'watch' => ['Guarda', 'Watch'],
        'join' => ['Siediti', 'Sit down'],
        'in_game' => ['In partita', 'Playing'],
        'waiting' => ['In attesa', 'Waiting'],
        'your_room' => ['Sei in una stanza', 'You are in a room'],
        'back_table' => ['Torna al tavolo', 'Back to the table'],
        'leave' => ['Esci', 'Leave'],
        'stats' => ['Le tue partite', 'Your games'],
        'games' => ['Partite', 'Games'],
        'wins' => ['Vittorie', 'Wins'],
        'best_streak' => ['Serie migliore', 'Best streak'],
        'catches' => ['BECCATO!', 'CAUGHT!'],
        'max_chain' => ['Cumulo record', 'Record stack'],
        'board' => ['Classifica vittorie', 'Wins leaderboard'],
        'board_all' => ['Classifica completa', 'Full leaderboard'],
        'how' => ['Come si gioca', 'How to play'],
        'closed_t' => ['GODO! arriva presto', 'GODO! is coming soon'],
        'closed_p' => ['Il tavolo è ancora in prova con lo staff.', 'The table is still being tested by the staff.'],
        'notready_t' => ['GODO! non è ancora pronto', 'GODO! is not ready yet'],
        'notready_p' => ['Manca la migrazione del database (migrations/2026_12_16_godo_game.sql).', 'The database migration is missing (migrations/2026_12_16_godo_game.sql).'],
        'beta' => ['Beta staff', 'Staff beta'],
        // Regole
        'r_mode' => ['Modalità', 'Mode'],
        'r_stack' => ['Stacking pesca', 'Draw stacking'],
        'r_draw' => ['Regola pesca', 'Draw rule'],
        'r_sevenZero' => ['Regola 7-0', '7-0 rule'],
        'r_jumpIn' => ['Jump-In (intromissione)', 'Jump-In'],
        'r_multi' => ['Multi-Drop (doppioni, tris)', 'Multi-Drop (pairs, trips)'],
        'r_challenge' => ['Sfida sul Jolly +4', 'Wild +4 challenge'],
        'r_mercy' => ['Mercy Rule', 'Mercy Rule'],
        'r_finish' => ['Chiusura con speciale', 'Going out on a special'],
        'r_call' => ['Chiamata GODO!', 'GODO! call'],
        'r_hand' => ['Mano iniziale', 'Starting hand'],
        'r_format' => ['Formato', 'Format'],
        'r_end' => ['Fine mano', 'Hand ends'],
        'end_all_sub' => ['Chi finisce le carte prende il suo posto, gli altri continuano.', 'Whoever runs out takes their place, the others play on.'],
        'end_first_sub' => ['La mano finisce appena uno resta senza carte.', 'The hand ends as soon as someone runs out.'],
        'r_timer' => ['Timer del turno', 'Turn timer'],
        'allowed' => ['Consentita', 'Allowed'],
        'forbidden' => ['Vietata', 'Forbidden'],
        'on' => ['Sì', 'On'],
        'off' => ['No', 'Off'],
        'cards_n' => ['carte', 'cards'],
        'mode_classic_sub' => ['108 carte, le regole classiche.', '108 cards, the classic rules.'],
        'mode_ruthless_sub' => ['168 carte, +6, +10, Roulette, Mercy a 25.', '168 cards, +6, +10, Roulette, Mercy at 25.'],
        'timer_private' => ['«Nessuno» solo nelle stanze private.', '«None» only in private rooms.'],
        // Tavolo
        'table' => ['Tavolo', 'Table'],
        'host' => ['Host', 'Host'],
        'start' => ['Inizia la partita', 'Start the game'],
        'need2' => ['Servono almeno 2 giocatori: aggiungi un bot.', 'You need at least 2 players: add a bot.'],
        'add_bot' => ['Aggiungi bot', 'Add bot'],
        'bot_relax' => ['Relax', 'Relaxed'],
        'bot_tattico' => ['Tattico', 'Tactical'],
        'bot_spietato' => ['Spietato', 'Ruthless'],
        'remove' => ['Togli', 'Remove'],
        'empty_seat' => ['Posto libero', 'Free seat'],
        'sit' => ['Siediti qui', 'Sit here'],
        'stand' => ['Alzati', 'Stand up'],
        'ready' => ['Pronto', 'Ready'],
        'not_ready' => ['Non pronto', 'Not ready'],
        'spectators' => ['Spettatori', 'Spectators'],
        'spectating' => ['Stai guardando', 'You are watching'],
        'invite' => ['Invita un amico', 'Invite a friend'],
        'invited' => ['Invito mandato', 'Invite sent'],
        'copy_link' => ['Copia link', 'Copy link'],
        'copied' => ['Copiato', 'Copied'],
        'settings' => ['Impostazioni stanza', 'Room settings'],
        'save' => ['Salva', 'Save'],
        'your_turn' => ['Tocca a te', 'Your turn'],
        'turn_of' => ['Tocca a %s', '%s\'s turn'],
        'draw' => ['Pesca', 'Draw'],
        'pass' => ['Tieni e passa', 'Keep & pass'],
        'accept' => ['Pesca +%d', 'Draw +%d'],
        'challenge' => ['Sfida!', 'Challenge!'],
        'godo' => ['GODO!', 'GODO!'],
        'caught_btn' => ['BECCATO!', 'CAUGHT!'],
        'pick_color' => ['Scegli il colore', 'Pick a color'],
        'pick_target' => ['Scegli un giocatore', 'Pick a player'],
        'cancel' => ['Annulla', 'Cancel'],
        'play_sel' => ['Gioca %d carte', 'Play %d cards'],
        'sort_color' => ['Ordina per colore', 'Sort by color'],
        'sort_value' => ['Ordina per valore', 'Sort by value'],
        'jump' => ['Intromettiti!', 'Jump in!'],
        'afk' => ['Sei in AFK: gioca l\'autopilota.', 'You are AFK: the autopilot is playing.'],
        'afk_back' => ['Riprendo io', 'I\'m back'],
        'away' => ['Assente', 'Away'],
        'left' => ['Uscito', 'Left'],
        'ko' => ['KO!', 'KO!'],
        'out_spect' => ['Sei fuori', 'You\'re out'], // seguito da «· Tocca a …»: si guarda il resto della mano
        'fin_spect' => ['Hai finito %s', 'You finished %s'],
        'fin_place' => ['%d°', '#%d'],
        'you_done' => ['Hai finito! %s', 'You\'re out! %s'],
        'done_t' => ['%s finisce %s', '%s finishes %s'],
        'stack_on_you' => ['Cumulo +%d su di te', '+%d stack on you'],
        'reshuffle' => ['Mazzo rimescolato', 'Deck reshuffled'],
        'deck' => ['Mazzo', 'Deck'],
        'round' => ['Mano %d', 'Hand %d'],
        'win_t' => ['%s vince!', '%s wins!'],
        'you_win' => ['Hai vinto!', 'You won!'],
        'series_t' => ['%s vince la serie!', '%s wins the series!'],
        'next_hand' => ['Prossima mano tra %ds', 'Next hand in %ds'],
        'rematch' => ['Rivincita', 'Rematch'],
        'rematch_wait' => ['Aspetto gli altri…', 'Waiting for the others…'],
        'to_lobby' => ['Torna alla lobby', 'Back to the lobby'],
        'practice' => ['Allenamento: con soli bot non si vincono Godos e non si va in classifica.', 'Practice: with only bots you earn no Godos and no leaderboard.'],
        'reward' => ['+%d Godos', '+%d Godos'],
        'points' => ['%d punti', '%d points'],
        'chat' => ['Chat', 'Chat'],
        'chat_ph' => ['Scrivi al tavolo…', 'Message the table…'],
        'send' => ['Invia', 'Send'],
        'react' => ['Reagisci', 'React'],
        'stickers' => ['Sticker', 'Stickers'],
        'emoji' => ['Emoji', 'Emoji'],
        'phrases' => ['Frasi', 'Phrases'],
        'sound' => ['Suoni', 'Sound'],
        'volume' => ['Volume', 'Volume'],
        'colorblind' => ['Modalità daltonici', 'Colorblind mode'],
        // Il tavolo 2.5D (assets/godo/world.js)
        'room_pick' => ['Stanza', 'Room'],
        'room_auto' => ['A caso', 'Random'],
        'room_bar' => ['Bar', 'Bar'],
        'room_club' => ['Club', 'Club'],
        'room_salotto' => ['Salotto', 'Living room'],
        'room_auto_hint' => ['A caso: a ogni mano una stanza diversa, la stessa per tutti al tavolo.', 'Random: a different room every hand, the same for everyone at the table.'],
        'room_fixed_hint' => ['Tutti al tavolo giocano in questa stanza.', 'Everyone at the table plays in this room.'],
        'music' => ['Musica della stanza', 'Room music'],
        'quality' => ['Qualità grafica', 'Graphics quality'],
        'q_auto' => ['Automatica', 'Automatic'],
        'q_alta' => ['Alta', 'High'],
        'q_media' => ['Media', 'Medium'],
        'q_bassa' => ['Bassa', 'Low'],
        'ambience' => ['Sottofondo della stanza', 'Room ambience'],
        'rules_t' => ['Le regole di questa stanza', 'This room\'s rules'],
        'pad_t' => ['La serie', 'The series'],
        'pad_single' => ['PARTITA SECCA', 'SINGLE GAME'],
        'pad_bo3' => ['AL MEGLIO DI 3', 'BEST OF 3'],
        'pad_p500' => ['CORSA AI 500', 'RACE TO 500'],
        'pad_none' => ['Si gioca una mano sola: chi vince, vince la partita.', 'One hand only: whoever wins it wins the game.'],
        'bell_hint' => ['Il campanello chiama GODO! quando ti resta una carta.', 'The bell calls GODO! when you have one card left.'],
        'add_friend' => ['Aggiungi amico', 'Add friend'],
        'friends_yes' => ['Siete amici', 'Friends'],
        'friend_sent' => ['Richiesta inviata', 'Request sent'],
        'friend_accept' => ['Accetta amicizia', 'Accept request'],
        'profile' => ['Profilo', 'Profile'],
        'wins_godo' => ['Vittorie a GODO!', 'GODO! wins'],
        'peek_t' => ['La mano di %s', '%s\'s hand'],
        'conn_lost' => ['Connessione persa, riprovo…', 'Connection lost, retrying…'],
        'room_closed' => ['La stanza è stata chiusa.', 'The room was closed.'],
        'host_give' => ['Passa l\'host', 'Pass host'],
        'host_give_t' => ['A chi passi l\'host?', 'Who gets the host?'],
        'host_give_q' => ['Passare l\'host a %s? Potrà avviare la partita, cambiare le regole e togliere i giocatori.', 'Make %s the host? They will be able to start the game, change the rules and remove players.'],
        'host_now' => ['Ora sei l\'host della stanza.', 'You are now the host of the room.'],
        'host_none' => ['Nella stanza non c\'è nessun altro.', 'There is nobody else in the room.'],
        'room_shut' => ['Chiudi la stanza', 'Close room'],
        'room_shut_q' => ['Chiudere la stanza? Escono tutti e il codice non funziona più.', 'Close the room? Everyone leaves and the code stops working.'],
        'leave_q' => ['Lasci il tavolo? Se c\'è una mano in corso la gioca l\'autopilota e la perdi.', 'Leave the table? If a hand is on, the autopilot plays it and you lose it.'],
        'leave_fin_q' => ['Hai già finito: il tuo posto in classifica resta tuo. Esci senza guardare la fine della mano?', 'You\'re already out of cards: your place stays yours. Leave without watching the end of the hand?'],
        // Frasi rapide (chiavi GODO_QUICK)
        'q_gg' => ['GG!', 'GG!'],
        'q_nice' => ['Bella mossa!', 'Nice move!'],
        'q_oops' => ['Ops…', 'Oops…'],
        'q_hurry' => ['Dai, muoviti!', 'Come on, hurry!'],
        'q_revenge' => ['Me la lego al dito', 'I\'ll remember this'],
        'q_nooo' => ['Nooo!', 'Nooo!'],
        'q_wow' => ['Wow!', 'Wow!'],
        'q_sorry' => ['Scusa!', 'Sorry!'],
        // Premi di fine mano
        'aw_stack_king' => ['Re dello Stacking', 'Stacking King'],
        'aw_target' => ['Bersaglio Preferito', 'Favorite Target'],
        'aw_miracle' => ['Miracolato', 'Miracle Worker'],
        'aw_merciless' => ['Senza Pietà', 'Merciless'],
        'aw_hawk' => ['Occhio di Falco', 'Hawk Eye'],
        // Colori
        'c_r' => ['Rosso', 'Red'],
        'c_b' => ['Blu', 'Blue'],
        'c_g' => ['Verde', 'Green'],
        'c_y' => ['Giallo', 'Yellow'],
        // Eventi (riga del registro)
        'e_draw' => ['%s pesca %d', '%s draws %d'],
        'e_skip' => ['%s salta il turno', '%s is skipped'],
        'e_reverse' => ['Cambio giro', 'Reverse'],
        'e_godo' => ['%s: GODO!', '%s: GODO!'],
        'e_caught' => ['%s beccato da %s: +2', '%s caught by %s: +2'],
        'e_ko' => ['%s è fuori (Mercy)', '%s is out (Mercy)'],
        'e_done' => ['%s ha finito le carte: %s', '%s ran out of cards: %s'],
        'e_swap' => ['%s e %s si scambiano le mani', '%s and %s swap hands'],
        'e_rotate' => ['Le mani girano', 'Hands rotate'],
        'e_shuffle' => ['Mani rimescolate e ridistribuite', 'Hands shuffled and dealt back'],
        'e_reflect' => ['%s rimanda il cumulo a %s', '%s bounces the stack back to %s'],
        'e_steal' => ['%s ruba una carta a %s', '%s steals a card from %s'],
        'e_peek' => ['%s sbircia la mano di %s', '%s peeks at %s\'s hand'],
        'e_gift' => ['%s regala +2 a %s', '%s gifts +2 to %s'],
        'e_bomb' => ['Bomba sul %s', 'Bomb on %s'],
        'e_roulette' => ['%s gira %d carte', '%s flips %d cards'],
        'e_challenge_ok' => ['Sfida vinta: %s bluffava', 'Challenge won: %s was bluffing'],
        'e_challenge_no' => ['Sfida persa', 'Challenge lost'],
        'e_timeout' => ['%s: tempo scaduto', '%s: time\'s up'],
        'e_afk' => ['%s è in AFK: gioca l\'autopilota', '%s is AFK: autopilot playing'],
        'e_left' => ['%s ha lasciato il tavolo', '%s left the table'],
        'e_kicked' => ['L\'host ha tolto %s dal tavolo', 'The host removed %s from the table'],
        'kicked_you' => ['L\'host ti ha tolto dal tavolo: guardi la partita da spettatore.', 'The host removed you from the table: you are watching as a spectator.'],
        'kick' => ['Togli dal tavolo', 'Remove from table'],
        'kick_q' => ['Togliere %s dal tavolo? Per il resto della mano al suo posto gioca l\'autopilota (la mano è persa) e lui guarda da spettatore.', 'Remove %s from the table? For the rest of the hand the autopilot plays their seat (they lose the hand) and they watch as a spectator.'],
        'e_discard_all' => ['%s scarta tutte le %s', '%s discards all %s'],
        'e_skipall' => ['%s salta tutti e rigioca', '%s skips everyone and plays again'],
        'e_jump' => ['%s si intromette!', '%s jumps in!'],
    ];
}

/** I testi in una lingua: [chiave => testo]. */
function godo_ui_strings(string $lang): array
{
    $i = $lang === 'en' ? 1 : 0;
    return array_map(static fn($pair) => $pair[$i], godo_ui_texts());
}

/** Tutto quello che serve a lobby e tavolo nel browser. */
function godo_page_config(string $lang, int $userId): array
{
    $en = $lang === 'en';
    $chaos = [];
    foreach (godo_chaos_info() as $key => $info) {
        $chaos[$key] = ['name' => $info[$en ? 'name_en' : 'name_it'], 'desc' => $info[$en ? 'desc_en' : 'desc_it'], 'target' => $info['target']];
    }
    $special = [];
    foreach (godo_special_info() as $key => $pair) {
        $special[$key] = $pair[$en ? 1 : 0];
    }
    $presets = [];
    foreach (['pura', 'bar', 'spietata', 'blitz'] as $p) {
        $presets[$p] = godo_preset_rules($p);
    }
    return [
        'lang' => $lang,
        'me' => $userId,
        'csrf' => function_exists('csrf_token') ? csrf_token() : '',
        'api' => '/api/godo/',
        'urls' => godo_urls($lang),
        'choices' => GODO_RULE_CHOICES,
        'labels' => godo_rule_labels($lang),
        'presets' => $presets,
        'defaults' => ['classic' => godo_rules_defaults('classic'), 'ruthless' => godo_rules_defaults('ruthless')],
        'chaos' => $chaos,
        'special' => $special,
        'quick' => GODO_QUICK,
        'bots' => GODO_BOT_LEVELS,
        't' => godo_ui_strings($lang),
    ];
}

/** I primi della classifica delle vittorie (lobby): [{id, name, wins, cosm?}]. */
function godo_top_winners(mysqli $m, int $limit = 5, string $mode = ''): array
{
    if (!rt_has_table($m, 'godo_player_stats')) {
        return [];
    }
    $col = $mode === 'classic' ? 'wins_classic' : ($mode === 'ruthless' ? 'wins_ruthless' : 'wins');
    $gcol = $mode === 'classic' ? 'games_classic' : ($mode === 'ruthless' ? 'games_ruthless' : 'games');
    $rows = godo_rows($m, "SELECT s.user_id, s.$col AS wins, s.$gcol AS games, u.username FROM godo_player_stats s JOIN utenti u ON u.id = s.user_id
        WHERE s.$col > 0 AND COALESCE(u.isBannato, 0) = 0 ORDER BY s.$col DESC, s.$gcol ASC, s.user_id ASC LIMIT " . max(1, min(100, $limit)));
    require_once __DIR__ . '/../cosmetics/public.php';
    $cosm = cosm_public_renders($m, array_map(static fn($r) => (int)$r['user_id'], $rows), COSM_KEYS_ROW);
    return array_map(static function ($r) use ($cosm) {
        $out = ['id' => (int)$r['user_id'], 'name' => (string)$r['username'], 'wins' => (int)$r['wins'], 'games' => (int)$r['games'], 'avatar' => godo_avatar((int)$r['user_id'], 64)];
        if (isset($cosm[(int)$r['user_id']])) {
            $out['cosm'] = $cosm[(int)$r['user_id']];
        }
        return $out;
    }, $rows);
}
