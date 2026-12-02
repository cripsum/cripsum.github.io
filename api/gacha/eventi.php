<?php
declare(strict_types=1);

/**
 * GET /api/gacha/eventi?lang=it
 *
 * Gli eventi live che l'utente vede in questo momento (per tutti, per un
 * banner, la sua Benedizione) e, per ogni banner toccato, il prezzo con
 * l'evento e le pull gratis dell'evento che gli restano. La lootbox lo
 * chiede quando il tempo reale dice che qualcosa e' cambiato e quando un
 * evento finisce.
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../includes/gacha/events.php';

try {
    // Un evento programmato appena partito si annuncia qui, se nessuno
    // l'ha ancora fatto.
    gacha_events_tick($mysqli);
    gacha_events_live($mysqli, true);
    $out = ['ok' => true] + gacha_events_client($mysqli, $gachaUserId, gacha_api_lang());

    // ?finito=ID: i numeri di un evento appena finito, per la riga di
    // chiusura della striscia (solo se l'utente poteva vederlo).
    $endedId = (int)($_GET['finito'] ?? 0);
    if ($endedId > 0 && gacha_events_ready($mysqli)) {
        $stmt = $mysqli->prepare('SELECT * FROM gacha_live_events WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $endedId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            $event = gacha_event_row($row);
            if (gacha_event_applies($event, null, $gachaUserId) && ($event['end_ts'] <= time() || !$event['active'])) {
                $out['finito'] = ['id' => $event['id'], 'pulls' => $event['pulls_count'], 'rari' => $event['rare_drops_count']];
            }
        }
    }
    gacha_api_json($out);
} catch (Throwable $e) {
    error_log('[gacha eventi api] ' . $e->getMessage());
    gacha_api_fail('Non riesco a leggere gli eventi.', 500);
}
