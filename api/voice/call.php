<?php
/**
 * Chiamate vocali: entrare, rifiutare, sapere com'è finita.
 *
 * POST action =
 *   enter    { kind: private|group|global, id, call }   il permesso per collegarsi
 *   decline  { call }                                   rifiuta una chiamata che squilla
 *   state    { call }                                   com'è andata (per la schermata finale)
 *
 * Le regole stanno in includes/voice.php. Uscire non passa da qui: il browser
 * si scollega e l'avviso lo manda LiveKit (hook.php).
 */
require_once __DIR__ . '/../chat/bootstrap.php';
require_once __DIR__ . '/../../includes/voice.php';

chat_run(static function () use ($mysqli, $userId): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new ChatError('POST', 405);
    }
    if (!voice_ready($mysqli)) {
        throw new ChatError(rt_t('Voce non disponibile.', 'Voice is not available.'), 503);
    }
    $input = get_json_input();
    $id = (int)($input['id'] ?? 0);
    $callId = (int)($input['call'] ?? 0);

    switch ((string)($input['action'] ?? '')) {
        case 'enter':
            send_success(match ((string)($input['kind'] ?? '')) {
                'private' => voice_enter_private($mysqli, $userId, $id, $callId),
                'group' => voice_enter_group($mysqli, $userId, $id),
                'global' => voice_enter_global($mysqli, $userId),
                default => throw new ChatError(rt_t('Azione non supportata.', 'Unsupported action.'), 422),
            });
            // no break
        case 'decline':
            voice_decline($mysqli, $userId, $callId);
            send_success();
            // no break
        case 'state':
            $call = voice_call_by_id($mysqli, $callId);
            if (!$call || $call['kind'] !== 'private' || !cc_pm_pair($mysqli, $call['chat_id'], $userId)) {
                throw voice_over();
            }
            send_success(['call' => voice_call_view($call)]);
            // no break
        default:
            throw new ChatError(rt_t('Azione non supportata.', 'Unsupported action.'), 422);
    }
});
