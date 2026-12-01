<?php
declare(strict_types=1);

/**
 * API pubbliche v1 — lo stato dei servizi. Risponde anche col database giu' o
 * col sito in manutenzione: per questo non passa da api_db().
 */

require_once __DIR__ . '/core.php';

function api_site_status(ApiRequest $r): array
{
    // status_connect() legge la configurazione dalle variabili globali.
    global $db_host, $db_user, $db_pass, $db_name;
    require_once __DIR__ . '/../status_helpers.php';

    $link = status_connect();
    $checks = status_latest_checks($link);
    $daily = status_daily($link, 90);
    $monitor = status_monitor($checks);

    $names = [
        'website' => ['Sito web', 'Website'],
        'database' => ['Database', 'Database'],
        'storage' => ['Archiviazione file', 'File storage'],
        'bot_api' => ['API Rich Presence', 'Rich Presence API'],
        'discord' => ['Bot Discord', 'Discord bot'],
    ];
    $states = [];
    $services = [];
    foreach (array_keys(status_services()) as $key) {
        $state = status_current($checks, $key);
        if ($key === 'database' && !$link) {
            $state = ['status' => 'outage', 'latency_ms' => null, 'age' => 0];
        }
        $states[$key] = $state;
        $uptime = status_uptime($daily, $key, 90);
        $services[] = [
            'key' => $key,
            'name' => isset($names[$key]) ? api_t(...$names[$key]) : $key,
            'status' => (string)$state['status'],
            'latency_ms' => $state['latency_ms'] === null ? null : (int)$state['latency_ms'],
            'checked_seconds_ago' => $state['age'] === null ? null : (int)$state['age'],
            'uptime_90d' => $uptime === null ? null : round($uptime, 2),
        ];
    }

    return api_result([
        'status' => status_overall($states),
        // I controlli li scrive il bot: se tace, lo stato non si sa.
        'monitor' => ['stale' => (bool)($monitor['stale'] || $monitor['never']), 'last_check_seconds_ago' => $monitor['age']],
        'services' => $services,
        'incidents' => array_map(static fn(array $i): array => [
            'service' => $i['service'], 'status' => $i['status'], 'started_at' => api_date($i['started_at']), 'ended_at' => api_date($i['ended_at']), 'duration_seconds' => $i['duration'],
        ], status_incidents($link, 10)),
        'page' => API_SITE . '/status',
    ]);
}
