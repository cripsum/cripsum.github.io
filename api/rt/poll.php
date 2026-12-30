<?php
/**
 * «C'è qualcosa di nuovo?» — senza database.
 *
 * È la richiesta che ogni pagina aperta ripete di continuo. Legge due
 * timbri (quello dell'utente e, se chi chiama sta guardando la chat globale,
 * quello globale) e risponde con gli eventi successivi al numero che il
 * browser ricorda. Quasi sempre la risposta è «niente».
 *
 * GET u=<numero>            eventi personali dopo quel numero (-1 = solo il numero attuale)
 *     g=<numero>            eventi della chat globale (facoltativo)
 *     ga=<numero>           contatore di «chi scrive / chi c'è / impostazioni»
 *     e=<numero>            versione degli eventi live delle lootbox che il browser conosce
 *
 * Gli eventi personali portano solo id: il testo dei messaggi privati lo
 * chiede il browser agli endpoint della chat, che controllano i permessi.
 */
require_once __DIR__ . '/_light.php';
require_once __DIR__ . '/../../includes/chat_global_view.php';
require_once __DIR__ . '/../../includes/gacha/events_rt.php';

$user = rt_light_user();
cripsum_release_session();

if (rt_dir() === '') {
    // Cartella dei timbri non scrivibile: il browser ripiega sul controllo lento.
    rt_json(['ok' => true, 'off' => true]);
}

$out = ['ok' => true, 't' => time()];

$userStamp = rt_read('u:' . $user['id']);
$userCursor = isset($_GET['u']) ? (int)$_GET['u'] : -1;
$userEvents = rt_events_since($userStamp, $userCursor);
if ($userEvents !== null) {
    $out['u'] = $userEvents;
}

// Achievement sbloccati negli ultimi minuti. Una pagina appena aperta parte
// dal numero attuale e non rivedrebbe quello assegnato mentre si cambiava
// pagina: al primo giro li riceve qui, e il browser scarta quelli che ha già
// mostrato.
if ($userCursor < 0 && !empty($userStamp['events']) && is_array($userStamp['events'])) {
    $recent = [];
    foreach ($userStamp['events'] as $event) {
        if (($event['t'] ?? '') === 'ach' && (int)($event['at'] ?? 0) >= time() - 600) {
            $recent[] = (int)($event['a'] ?? 0);
        }
    }
    if ($recent) {
        $out['ach'] = array_values(array_unique(array_filter($recent)));
    }

    // Lo stesso per una chiamata che sta squillando mentre si cambia pagina.
    $ring = null;
    foreach ($userStamp['events'] as $event) {
        if (($event['t'] ?? '') === 'vr' && (int)($event['u'] ?? 0) > time()) {
            $ring = $event;
        } elseif (($event['t'] ?? '') === 'vs' && $ring && (int)$event['k'] === (int)$ring['k']) {
            $ring = null;
        }
    }
    if ($ring) {
        $out['ring'] = $ring;
    }
}

if (isset($_GET['g'])) {
    $hidden = isset($userStamp['hidden']) && is_array($userStamp['hidden']) ? array_map('intval', $userStamp['hidden']) : [];
    $hiddenMap = array_flip($hidden);
    $global = rt_read('g');

    $globalEvents = rt_events_since($global, (int)$_GET['g']);
    if ($globalEvents !== null) {
        $views = [];
        foreach ($globalEvents['events'] as $event) {
            $message = $event['m'] ?? null;
            if (!is_array($message) || isset($hiddenMap[(int)($message['user_id'] ?? 0)])) {
                continue;
            }
            if (!empty($message['reply']) && isset($hiddenMap[(int)($message['reply']['user_id'] ?? 0)])) {
                $message['reply']['message'] = '';
                $message['reply']['message_type'] = 'deleted';
            }
            $views[] = [
                's' => (int)$event['s'],
                't' => (string)$event['t'],
                'm' => gc_view($message, $user['id'], $user['ruolo'], $user['username']),
            ];
        }
        $globalEvents['events'] = $views;
        $out['g'] = $globalEvents;
    }

    $aux = (int)($global['aux'] ?? 0);
    if (!isset($_GET['ga']) || (int)$_GET['ga'] !== $aux) {
        $out['ga'] = ['aux' => $aux] + gc_aux_view($global, $user['id'], $hidden);
    }
    // Il conteggio degli online è vecchio: il primo che lo nota lo rifà.
    if (gc_online_stale($global) || !isset($global['present'][(string)$user['id']])) {
        $out['stale'] = true;
    }
}

// Eventi live delle lootbox: un timbro piccolo, letto a ogni giro. Il
// browser riceve l'elenco solo quando la versione cambia.
$gachaEvents = gacha_events_stamp();
if (isset($_GET['e'])) {
    $gachaEventsPublic = gacha_events_stamp_public($gachaEvents);
    if ((int)$_GET['e'] !== $gachaEventsPublic['v']) {
        $out['e'] = $gachaEventsPublic;
    }
}

// Un evento programmato è appena partito e nessuno l'ha ancora annunciato:
// lo fa questa richiesta (una sola: il timbro fa da prenotazione), dopo
// aver risposto, così il giro di controllo non aspetta il database.
if (gacha_events_stamp_claim($gachaEvents)) {
    http_response_code(200);
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if (function_exists('fastcgi_finish_request')) {
        @fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
        @litespeed_finish_request();
    }
    require_once __DIR__ . '/../../config/database.php';
    require_once __DIR__ . '/../../includes/functions.php';
    require_once __DIR__ . '/../../includes/gacha/events.php';
    gacha_events_tick($mysqli, true);
    gacha_events_flush_discord();
    exit();
}

rt_json($out);
