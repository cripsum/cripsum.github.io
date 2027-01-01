<?php
/**
 * Strumenti dello staff per la chat globale. Solo admin e owner.
 *
 * POST action =
 *   pin        { id }                 fissa un messaggio in alto come avviso
 *   unpin                             toglie l'avviso
 *   slow       { seconds }            attesa minima fra due messaggi (0-120)
 *   media      { on }                 accende o spegne l'invio di file
 *   discord    { on }                 riprende o mette in pausa il collegamento con Discord
 *   voice      { on }                 apre o chiude la voce globale
 *   voice_video{ on }                 accende o spegne webcam e schermo nella voce globale
 *   voice_stop { user_id }            ferma webcam e schermo di una persona per dieci minuti
 *   voice_mute { user_id }            spegne il microfono a una persona in voce
 *   voice_kick { user_id }            la fa uscire dalla voce per dieci minuti
 *   timeout    { user_id, minutes, reason }   mute dalla chat globale (0 = toglie)
 *   word_add   { word }               aggiunge una parola al filtro
 *   word_remove{ word_id }
 * GET          → impostazioni attuali e parole del filtro
 *
 * Ogni azione finisce nel registro dello staff (admin_logs).
 */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../includes/chat_global.php';
require_once __DIR__ . '/../../includes/chat_bridge.php';
require_once __DIR__ . '/../../includes/voice.php';

chat_run(static function () use ($mysqli, $chatUser): void {
    gc_require_mod($chatUser);

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        gc_restore_settings($mysqli);
        send_success([
            'settings' => gc_settings(),
            'words' => gc_words_list($mysqli),
            'timeout_available' => rt_has_col($mysqli, 'utenti', 'chat_timeout_until'),
            'media_available' => gc_media_ready($mysqli),
            'voice_available' => voice_ready($mysqli),
            'discord' => dcb_status($mysqli),
            'guests' => gc_muted_guests_list($mysqli),
        ]);
    }

    $input = get_json_input();
    $action = (string)($input['action'] ?? '');
    $adminId = (int)$chatUser['id'];

    switch ($action) {
        case 'pin':
            $message = gc_one($mysqli, (int)($input['id'] ?? 0));
            if (!$message || $message['is_deleted']) {
                throw new ChatError(rt_t('Messaggio non trovato.', 'Message not found.'), 404);
            }
            gc_set_pinned($mysqli, $message);
            gc_log($mysqli, $adminId, 'chat_pin', (int)$message['user_id'], ['message_id' => (int)$message['id']]);
            send_success(['settings' => gc_settings()]);
            // no break
        case 'unpin':
            gc_set_pinned($mysqli, null);
            gc_log($mysqli, $adminId, 'chat_unpin', null, []);
            send_success(['settings' => gc_settings()]);
            // no break
        case 'slow':
            $seconds = gc_set_slow($mysqli, $adminId, (int)($input['seconds'] ?? 0));
            gc_log($mysqli, $adminId, 'chat_slow_mode', null, ['seconds' => $seconds]);
            send_success(['settings' => gc_settings()]);
            // no break
        case 'media':
            if (!gc_media_ready($mysqli)) {
                throw new ChatError(rt_t('I file nella chat globale non sono ancora disponibili.', 'Files are not available in the global chat yet.'), 503);
            }
            $on = !empty($input['on']);
            gc_set_media($mysqli, $adminId, $on);
            gc_log($mysqli, $adminId, $on ? 'chat_media_on' : 'chat_media_off', null, []);
            send_success(['settings' => gc_settings()]);
            // no break
        case 'discord':
            $on = !empty($input['on']);
            dcb_set_paused($mysqli, !$on);
            gc_log($mysqli, $adminId, $on ? 'chat_discord_on' : 'chat_discord_off', null, []);
            send_success(['discord' => dcb_status($mysqli)]);
            // no break
        case 'voice':
        case 'voice_video':
        case 'voice_stop':
        case 'voice_mute':
        case 'voice_kick':
            if (!voice_ready($mysqli)) {
                throw new ChatError(rt_t('Voce non disponibile.', 'Voice is not available.'), 503);
            }
            if ($action === 'voice') {
                voice_staff_open($mysqli, $adminId, !empty($input['on']));
            } elseif ($action === 'voice_video') {
                voice_staff_video_open($mysqli, $adminId, !empty($input['on']));
            } elseif ($action === 'voice_stop') {
                voice_staff_video($mysqli, $chatUser, (int)($input['user_id'] ?? 0));
            } elseif ($action === 'voice_mute') {
                voice_staff_mute($mysqli, $chatUser, (int)($input['user_id'] ?? 0));
            } else {
                voice_staff_kick($mysqli, $chatUser, (int)($input['user_id'] ?? 0));
            }
            send_success(['settings' => gc_settings()]);
            // no break
        case 'timeout':
            $until = gc_timeout($mysqli, $chatUser, (int)($input['user_id'] ?? 0), (int)($input['minutes'] ?? 0), (string)($input['reason'] ?? ''));
            send_success(['until_ts' => $until, 'guests' => gc_muted_guests_list($mysqli)]);
            // no break
        case 'word_add':
            gc_words_change($mysqli, $chatUser, 'add', (string)($input['word'] ?? ''));
            send_success(['words' => gc_words_list($mysqli)]);
            // no break
        case 'word_remove':
            gc_words_change($mysqli, $chatUser, 'remove', '', (int)($input['word_id'] ?? 0));
            send_success(['words' => gc_words_list($mysqli)]);
            // no break
        default:
            throw new ChatError(rt_t('Azione non supportata.', 'Unsupported action.'), 422);
    }
});
