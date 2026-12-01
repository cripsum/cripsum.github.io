<?php

declare(strict_types=1);

/**
 * Anti-cheat per le pull delle lootbox web (v2 — hardened).
 *
 * Difesa a piu' livelli:
 *  1. Client-to-server proof: token rotante monouso + salt di sessione +
 *     contatore sequenziale monotono (`seq`) + firma SHA-256 (`p`) legata a
 *     banner, modalita' e sequenza (impedisce replay e copia/incolla di fetch).
 *  2. Controllo header HTTP (`Sec-Fetch-Site`, `Origin`/`Referer`, header UI)
 *     per individuare chiamate cURL/Python/script esterni.
 *  3. Telemetria client (event.isTrusted, webdriver, scheda nascosta,
 *     manomissioni prototipi, coordinate fisse mouse, durata pressione, jitter).
 *  4. Muro lato server impossibile da falsificare dal client:
 *     - analisi varianza/ritmo sui timestamp reali PHP;
 *     - rilevamento skip di video non skippabili (Segreto / The One) e
 *       velocita' fisicamente impossibili rispetto alle animazioni UI;
 *     - checkpoint automatico su volumi sostenuti in 5 minuti (anti-farm bot);
 *     - persistenza degli strike dal DB (impedisce reset tramite logout/cookie).
 *  5. Logging ricco in `anticheat_reports.details` (stato `ac`, chiavi POST,
 *     header, telemetria, timeline ultimi 15 tentativi) + alert Discord #site-logs.
 *
 * Gli account con ruolo admin/owner sono esentati dal blocco.
 */

const GACHA_AC_SCORE_THRESHOLD = 65.0;
const GACHA_AC_CHALLENGE_TTL_S = 300;
const GACHA_AC_STRIKE_DECAY_S  = 7200; // 2 ore senza trigger azzerano gli strike
const GACHA_AC_REPORT_MERGE_S  = 900;  // 15 minuti: accorpa nella segnalazione aperta con timeline
const GACHA_AC_DISCORD_COOL_S  = 300;  // max 1 ping Discord ogni 5 minuti per utente (salvo escalation)

/** Admin e owner sono esentati dal blocco anti-cheat. */
function gacha_ac_is_exempt(): bool
{
    return in_array($_SESSION['ruolo'] ?? 'utente', ['admin', 'owner'], true);
}

/** Verifica se l'utente e' attualmente bannato. */
function gacha_ac_check_banned(mysqli $mysqli, int $userId): ?array
{
    try {
        $hasUntil = function_exists('auth_column_exists')
            ? auth_column_exists($mysqli, 'utenti', 'banned_until')
            : false;
        $sql = $hasUntil
            ? 'SELECT isBannato, banned_until FROM utenti WHERE id = ? LIMIT 1'
            : 'SELECT isBannato FROM utenti WHERE id = ? LIMIT 1';
        $stmt = $mysqli->prepare($sql);
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || (int)($row['isBannato'] ?? 0) !== 1) {
            return null;
        }
        $until = $row['banned_until'] ?? null;
        if ($until !== null && $until !== '' && strtotime((string)$until) <= time()) {
            return null;
        }
        return [
            'status' => 'error',
            'code' => 'ACCOUNT_BANNED',
            'message' => 'Il tuo account è bannato.',
        ];
    } catch (Throwable $e) {
        return null;
    }
}

/** Inizializza o restituisce lo stato anti-cheat in sessione. */
function &gacha_ac_state(): array
{
    if (!isset($_SESSION['gacha_ac']) || !is_array($_SESSION['gacha_ac'])) {
        $_SESSION['gacha_ac'] = [
            'token' => bin2hex(random_bytes(16)),
            'salt' => bin2hex(random_bytes(8)),
            'seq' => 0,
            'prev_token' => null,
            'prev_token_at' => 0,
            'score' => 0.0,
            'strikes' => 0,
            'last_strike_at' => 0,
            'last_pull_at' => 0.0,
            'last_single_ok_at' => 0.0,
            'fast_single_streak' => 0,
            'video_drop_at' => 0.0,
            'ts_single' => [],
            'ts_multi' => [],
            'req_5m_single' => [],
            'req_5m_multi' => [],
            'rl_hits' => [],
            'locked' => false,
            'lock_until' => 0,
            'lock_reasons' => [],
            'challenge' => null,
            'last_discord_at' => 0,
            'last_discord_strikes' => 0,
            'db_hydrated' => false,
        ];
    }
    if (empty($_SESSION['gacha_ac']['token'])) {
        $_SESSION['gacha_ac']['token'] = bin2hex(random_bytes(16));
    }
    if (empty($_SESSION['gacha_ac']['salt'])) {
        $_SESSION['gacha_ac']['salt'] = bin2hex(random_bytes(8));
    }
    if (!isset($_SESSION['gacha_ac']['seq'])) {
        $_SESSION['gacha_ac']['seq'] = 0;
    }
    return $_SESSION['gacha_ac'];
}

/** Carica una volta per sessione eventuali strike recenti dal DB (impedisce bypass via logout/relogin). */
function gacha_ac_hydrate_from_db(mysqli $mysqli, int $userId): void
{
    $st = &gacha_ac_state();
    if (!empty($st['db_hydrated'])) {
        return;
    }
    $st['db_hydrated'] = true;

    if (!function_exists('auth_table_exists') || !auth_table_exists($mysqli, 'anticheat_reports')) {
        return;
    }

    try {
        $stmt = $mysqli->prepare("
            SELECT strikes, reasons, created_at
            FROM anticheat_reports
            WHERE user_id = ? AND status = 'open' AND created_at >= DATE_SUB(NOW(), INTERVAL 2 HOUR)
            ORDER BY id DESC
            LIMIT 1
        ");
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($row) {
            $dbStrikes = max(0, (int)($row['strikes'] ?? 0));
            $createdAt = strtotime((string)($row['created_at'] ?? '')) ?: 0;
            if ($dbStrikes > (int)($st['strikes'] ?? 0)) {
                $st['strikes'] = $dbStrikes;
                $st['last_strike_at'] = $createdAt ?: time();
            }
            // Se aveva 2+ strike aperti negli ultimi 10 minuti e ha resettato i cookie,
            // richiede comunque una verifica umana prima di ripullare.
            if ($dbStrikes >= 2 && $createdAt > 0 && (time() - $createdAt) <= 600 && empty($st['locked'])) {
                $st['locked'] = true;
                $st['lock_until'] = time() + 10;
                $st['lock_reasons'] = ['session_reset_evasion'];
                gacha_ac_ensure_challenge($st, true);
            }
        }
    } catch (Throwable $e) {
        error_log('[gacha anticheat] hydrate error: ' . $e->getMessage());
    }
}

/** Restituisce il token corrente. */
function gacha_ac_current_token(): string
{
    $st = &gacha_ac_state();
    return (string)$st['token'];
}

/** Ruota il token e avanza il contatore sequenziale dopo una pull valida o verifica superata. */
function gacha_ac_rotate_token(bool $bumpSeq = true): array
{
    $st = &gacha_ac_state();
    $st['prev_token'] = $st['token'] ?? null;
    $st['prev_token_at'] = time();
    $st['token'] = bin2hex(random_bytes(16));
    if ($bumpSeq) {
        $st['seq'] = (int)($st['seq'] ?? 0) + 1;
    }
    return [
        'token' => (string)$st['token'],
        'seq' => (int)$st['seq'],
    ];
}

/** Calcola la firma attesa (prime 24 cifre hex di SHA-256). */
function gacha_ac_expected_proof(string $token, string $salt, string $bannerId, string $mode, int $seq, int $ts): string
{
    return substr(hash('sha256', "{$token}|{$salt}|{$bannerId}|{$mode}|{$seq}|{$ts}"), 0, 24);
}

/** Stato pubblico del blocco da esporre al caricamento della pagina lootbox. */
function gacha_ac_public_init(string $lang = 'it', ?mysqli $mysqli = null, ?int $userId = null): array
{
    if ($mysqli instanceof mysqli && $userId !== null && $userId > 0 && !gacha_ac_is_exempt()) {
        gacha_ac_hydrate_from_db($mysqli, $userId);
    }

    $st = &gacha_ac_state();
    $out = [
        'token' => (string)$st['token'],
        'salt' => (string)$st['salt'],
        'seq' => (int)($st['seq'] ?? 0),
        'exempt' => gacha_ac_is_exempt(),
        'locked' => false,
    ];
    if (!$out['exempt'] && !empty($st['locked'])) {
        $out['locked'] = true;
        $out['challenge'] = gacha_ac_ensure_challenge($st);
        $out['wait_s'] = max(0, (int)($st['lock_until'] ?? 0) - time());
        $out['strikes'] = (int)($st['strikes'] ?? 0);
        $out['reasons'] = gacha_ac_human_reasons($st['lock_reasons'] ?? [], $lang);
    }
    return $out;
}

/** Crea (o riutilizza se ancora valida) una sfida di sblocco da 3 bersagli su griglia 4x3. */
function gacha_ac_ensure_challenge(array &$st, bool $forceNew = false): array
{
    $now = time();
    $cur = $st['challenge'] ?? null;
    if (
        !$forceNew
        && is_array($cur)
        && !empty($cur['id'])
        && ($cur['expires_at'] ?? 0) > $now + 10
        && !empty($cur['tiles'])
    ) {
        return [
            'id' => $cur['id'],
            'tiles' => $cur['tiles'],
            'count' => 3,
            'expires_in' => max(1, (int)$cur['expires_at'] - $now),
        ];
    }

    $decoys = [
        'fa-star', 'fa-gem', 'fa-bolt', 'fa-moon', 'fa-fire',
        'fa-crown', 'fa-heart', 'fa-clover', 'fa-snowflake',
        'fa-feather', 'fa-compass', 'fa-shield',
    ];
    shuffle($decoys);

    $indices = range(0, 11);
    shuffle($indices);
    $targetPositions = array_slice($indices, 0, 3);

    $tiles = [];
    $expected = [];
    $decoyIdx = 0;

    for ($pos = 0; $pos < 12; $pos++) {
        $tileId = bin2hex(random_bytes(5));
        $targetOrder = array_search($pos, $targetPositions, true);
        if ($targetOrder !== false) {
            $num = (int)$targetOrder + 1;
            $expected[$num] = $tileId;
            $tiles[] = [
                'id' => $tileId,
                'kind' => 'num',
                'label' => (string)$num,
            ];
        } else {
            $tiles[] = [
                'id' => $tileId,
                'kind' => 'decoy',
                'icon' => $decoys[$decoyIdx % count($decoys)],
            ];
            $decoyIdx++;
        }
    }

    ksort($expected);
    $challengeId = bin2hex(random_bytes(8));

    $st['challenge'] = [
        'id' => $challengeId,
        'tiles' => $tiles,
        'expected' => array_values($expected),
        'issued_at' => microtime(true),
        'expires_at' => $now + GACHA_AC_CHALLENGE_TTL_S,
        'attempts' => 0,
    ];

    return [
        'id' => $challengeId,
        'tiles' => $tiles,
        'count' => 3,
        'expires_in' => GACHA_AC_CHALLENGE_TTL_S,
    ];
}

/** Traduce i codici motivo in etichette leggibili (per modale, admin e Discord). */
function gacha_ac_reason_label(string $code, string $lang = 'it'): string
{
    $mapIt = [
        'untrusted_event'          => 'Input simulato o script/estensione rilevato',
        'webdriver'                => 'Browser automatizzato / bot rilevato',
        'hidden_tab'               => 'Pull avviata con scheda non visibile',
        'unfocused_window'         => 'Finestra non attiva durante la pull',
        'zero_coords_mouse'        => 'Click mouse con coordinate nulle (automazione)',
        'tampered_api'             => 'Manomissione delle funzioni del browser',
        'missing_telemetry'        => 'Richiesta API diretta fuori dall\'interfaccia',
        'invalid_token'            => 'Token anti-automazione non valido',
        'replayed_token'           => 'Token riutilizzato (replay di richiesta)',
        'invalid_proof'            => 'Firma richiesta anti-cheat non valida (possibile script)',
        'seq_mismatch'             => 'Sequenza richieste fuori sincrono (interferenza script)',
        'bad_request_headers'      => 'Header HTTP anomali o cross-origin',
        'missing_origin_referer'   => 'Header Origin/Referer mancanti (script esterno)',
        'missing_ui_header'        => 'Header UI mancante (chiamata fuori interfaccia)',
        'fixed_cursor'             => 'Click ripetuti sullo stesso pixel senza movimento',
        'fixed_cursor_autoclicker' => 'Autoclicker rilevato (coordinate identiche senza movimento)',
        'instant_click_duration'   => 'Durata click istantanea/innaturale (autoclicker/macro)',
        'constant_press_duration'  => 'Durata pressione identica e ripetitiva (macro)',
        'robotic_client_rhythm'    => 'Ritmo di click perfettamente costante (autoclicker)',
        'low_client_jitter'        => 'Intervalli tra pull eccessivamente regolari',
        'metronomic_server_timing' => 'Intervalli lato server da autoclicker (varianza minima)',
        'regular_server_timing'    => 'Cadenza pull lato server sospettosamente regolare',
        'metronomic_multi_timing'  => 'Intervalli multi-pull costanti da automazione',
        'skipped_unskippable_video'=> 'Pull avviata durante un video non skippabile (bypass UI)',
        'impossible_ui_speed'      => 'Velocità pull incompatibile con le animazioni dell\'interfaccia',
        'sustained_high_volume'    => 'Volume continuo di pull troppo elevato in 5 minuti',
        'rate_limit_spam'          => 'Raffiche continue contro il limite di velocità',
        'sustained_bot_pace'       => 'Pull continue ad alta velocità senza interazione umana',
        'session_reset_evasion'    => 'Nuova sessione aperta con strike anti-cheat recenti attivi',
    ];
    $mapEn = [
        'untrusted_event'          => 'Simulated input or script/extension detected',
        'webdriver'                => 'Automated browser / bot detected',
        'hidden_tab'               => 'Pull triggered while tab was hidden',
        'unfocused_window'         => 'Window unfocused during pull',
        'zero_coords_mouse'        => 'Mouse click at null coordinates (automation)',
        'tampered_api'             => 'Browser API tampering detected',
        'missing_telemetry'        => 'Direct API call bypassing the interface',
        'invalid_token'            => 'Invalid anti-automation token',
        'replayed_token'           => 'Replayed token (duplicate request)',
        'invalid_proof'            => 'Invalid anti-cheat request proof (possible script)',
        'seq_mismatch'             => 'Out-of-sync request sequence (script interference)',
        'bad_request_headers'      => 'Abnormal or cross-origin HTTP headers',
        'missing_origin_referer'   => 'Missing Origin/Referer headers (external script)',
        'missing_ui_header'        => 'Missing UI header (direct API call)',
        'fixed_cursor'             => 'Repeated clicks on the exact same pixel without movement',
        'fixed_cursor_autoclicker' => 'Autoclicker detected (identical coordinates, zero movement)',
        'instant_click_duration'   => 'Instant/unnatural click duration (autoclicker/macro)',
        'constant_press_duration'  => 'Constant press duration across pulls (macro)',
        'robotic_client_rhythm'    => 'Metronomic click rhythm (autoclicker)',
        'low_client_jitter'        => 'Unusually regular intervals between pulls',
        'metronomic_server_timing' => 'Server-side autoclicker cadence (near-zero variance)',
        'regular_server_timing'    => 'Suspiciously regular server-side pull rhythm',
        'metronomic_multi_timing'  => 'Constant multi-pull automation cadence',
        'skipped_unskippable_video'=> 'Pull sent during an unskippable video (UI bypass)',
        'impossible_ui_speed'      => 'Pull speed incompatible with UI animations',
        'sustained_high_volume'    => 'Excessive continuous pull volume in 5 minutes',
        'rate_limit_spam'          => 'Repeated bursts hitting the speed limit',
        'sustained_bot_pace'       => 'Continuous high-speed pulls without human activity',
        'session_reset_evasion'    => 'New session opened while recent anti-cheat strikes are active',
    ];
    $map = $lang === 'en' ? $mapEn : $mapIt;
    return $map[$code] ?? $code;
}

function gacha_ac_human_reasons(array $codes, string $lang = 'it'): array
{
    $out = [];
    foreach (array_unique($codes) as $c) {
        $out[] = gacha_ac_reason_label((string)$c, $lang);
    }
    return $out;
}

/** Deviazione standard (in ms) degli intervalli tra timestamp consecutivi (in secondi). */
function gacha_ac_interval_stats(array $timestamps, float $maxGapSec = 25.0): array
{
    $gapsMs = [];
    $n = count($timestamps);
    for ($i = 1; $i < $n; $i++) {
        $diff = ((float)$timestamps[$i] - (float)$timestamps[$i - 1]);
        if ($diff > 0.05 && $diff <= $maxGapSec) {
            $gapsMs[] = $diff * 1000.0;
        }
    }
    $count = count($gapsMs);
    if ($count < 2) {
        return ['count' => $count, 'mean' => 0.0, 'stddev' => 9999.0];
    }
    $mean = array_sum($gapsMs) / $count;
    $var = 0.0;
    foreach ($gapsMs as $g) {
        $d = $g - $mean;
        $var += $d * $d;
    }
    $stddev = sqrt($var / $count);
    return ['count' => $count, 'mean' => $mean, 'stddev' => $stddev];
}

/** Controlla header HTTP di contorno (cURL / Python / cross-origin / script esterni). */
function gacha_ac_inspect_headers(): array
{
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $secSite = strtolower(trim((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));
    $secMode = strtolower(trim((string)($_SERVER['HTTP_SEC_FETCH_MODE'] ?? '')));
    $origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
    $referer = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
    $uiHeader = trim((string)($_SERVER['HTTP_X_GACHA_CLIENT'] ?? ''));

    $delta = 0.0;
    $reasons = [];

    if ($secSite !== '' && $secSite !== 'same-origin') {
        $delta += 60.0;
        $reasons[] = 'bad_request_headers';
    }
    if ($secMode !== '' && !in_array($secMode, ['cors', 'same-origin'], true)) {
        $delta += 40.0;
        $reasons[] = 'bad_request_headers';
    }
    if ($origin === '' && $referer === '') {
        // Richieste senza ne' Origin ne' Referer (tipiche di curl/python/node).
        $delta += 40.0;
        $reasons[] = 'missing_origin_referer';
    } elseif ($host !== '') {
        if ($origin !== '') {
            $origHost = strtolower((string)parse_url($origin, PHP_URL_HOST));
            $origPort = parse_url($origin, PHP_URL_PORT);
            $origFull = $origHost . ($origPort ? ':' . $origPort : '');
            if ($origHost !== '' && $origHost !== $host && $origFull !== $host) {
                $delta += 65.0;
                $reasons[] = 'bad_request_headers';
            }
        }
        if ($referer !== '') {
            $refHost = strtolower((string)parse_url($referer, PHP_URL_HOST));
            $refPort = parse_url($referer, PHP_URL_PORT);
            $refFull = $refHost . ($refPort ? ':' . $refPort : '');
            if ($refHost !== '' && $refHost !== $host && $refFull !== $host) {
                $delta += 60.0;
                $reasons[] = 'bad_request_headers';
            }
        }
    }

    if ($uiHeader !== 'web-ui') {
        $delta += 25.0;
        $reasons[] = 'missing_ui_header';
    }

    return [
        'delta' => $delta,
        'reasons' => array_values(array_unique($reasons)),
        'summary' => [
            'sec_fetch_site' => $secSite !== '' ? $secSite : null,
            'sec_fetch_mode' => $secMode !== '' ? $secMode : null,
            'has_origin' => $origin !== '',
            'has_referer' => $referer !== '',
            'has_ui_header' => $uiHeader === 'web-ui',
        ],
    ];
}

/** Registra un hit al rate-limit: troppe raffiche in pochi secondi aumentano lo score. */
function gacha_ac_record_rate_limit(mysqli $mysqli, int $userId, string $mode = 'single'): ?array
{
    if (gacha_ac_is_exempt()) {
        return null;
    }

    $st = &gacha_ac_state();
    $now = microtime(true);
    $st['rl_hits'] = array_values(array_filter(
        $st['rl_hits'] ?? [],
        static fn($t) => ($now - (float)$t) <= 30.0
    ));
    $st['rl_hits'][] = $now;

    if (count($st['rl_hits']) >= 5) {
        $st['score'] = (float)($st['score'] ?? 0) + 40.0;
        $st['rl_hits'] = [];
        if ($st['score'] >= GACHA_AC_SCORE_THRESHOLD) {
            return gacha_ac_trigger_lock($mysqli, $userId, ['rate_limit_spam'], [
                'ac_state' => 'rate_limit',
                'mode' => $mode,
                'source' => 'rate_limit',
            ]);
        }
    }

    return null;
}

/**
 * Chiamata DOPO una pull riuscita: salva eventuali vincoli temporali reali
 * (es. video Segreto/The One non skippabile) per smascherare bypass della UI.
 */
function gacha_ac_after_pull(array $result, string $mode = 'single'): void
{
    if (gacha_ac_is_exempt()) {
        return;
    }
    $st = &gacha_ac_state();
    $now = microtime(true);

    if ($mode === 'single') {
        $st['last_single_ok_at'] = $now;
    }

    $pulls = is_array($result['pulls'] ?? null) ? $result['pulls'] : [];
    foreach ($pulls as $p) {
        $char = is_array($p['character'] ?? null) ? $p['character'] : [];
        $rarity = (string)($char['rarita'] ?? '');
        $video = trim((string)($char['video_url'] ?? ''));
        if ($video !== '' && in_array($rarity, ['segreto', 'theone'], true)) {
            $st['video_drop_at'] = $now;
            break;
        }
    }
}

/**
 * Controllo principale da chiamare negli endpoint web PRIMA di gacha_pull().
 *
 * Restituisce null se la pull puo' procedere, oppure un array [httpStatus, jsonPayload]
 * da inviare subito al client (senza scalare valute).
 */
function gacha_ac_check_pull(mysqli $mysqli, int $userId, array $input, string $mode = 'single'): ?array
{
    // 1. Check ban sempre attivo (anche se l'utente aveva gia' una sessione aperta).
    $banErr = gacha_ac_check_banned($mysqli, $userId);
    if ($banErr !== null) {
        return [403, $banErr];
    }

    // 2. Admin / owner esentati dal blocco anti-cheat.
    if (gacha_ac_is_exempt()) {
        return null;
    }

    // 3. Ripristina eventuali strike recenti dal DB su nuova sessione.
    gacha_ac_hydrate_from_db($mysqli, $userId);

    $st = &gacha_ac_state();
    $now = microtime(true);
    $nowInt = time();
    $lang = (($input['lang'] ?? 'it') === 'en') ? 'en' : 'it';
    $bannerId = (string)($input['banner_id'] ?? '');

    // Decay degli strike dopo 2 ore tranquille.
    if (!empty($st['last_strike_at']) && ($nowInt - (int)$st['last_strike_at']) > GACHA_AC_STRIKE_DECAY_S) {
        $st['strikes'] = 0;
    }

    // Se la sessione e' gia' bloccata in attesa di verifica umana, rifiuta subito.
    if (!empty($st['locked'])) {
        return gacha_ac_locked_response($st, $lang);
    }

    // Decadimento naturale dello score quando l'utente fa pause umane.
    if (!empty($st['last_pull_at'])) {
        $idle = $now - (float)$st['last_pull_at'];
        if ($idle > 12.0) {
            $st['score'] = max(0.0, (float)$st['score'] - min(45.0, ($idle - 10.0) * 0.9));
        }
    }

    $ac = $input['ac'] ?? null;
    $delta = 0.0;
    $reasons = [];
    $acState = 'ok';
    $expectedSeq = (int)($st['seq'] ?? 0) + 1;
    $sentSeq = null;

    // ── A. Validazione payload `ac`, token rotante, sequenza e firma SHA-256 ──
    if (!is_array($ac)) {
        $acState = 'absent';
        $delta += 80.0;
        $reasons[] = 'missing_telemetry';
    } elseif (empty($ac['t']) || !is_string($ac['t'])) {
        $acState = 'empty_token';
        $delta += 80.0;
        $reasons[] = 'missing_telemetry';
    } else {
        $sentToken = (string)$ac['t'];
        $expected = (string)($st['token'] ?? '');
        $salt = (string)($st['salt'] ?? '');
        $prev = is_string($st['prev_token'] ?? null) ? $st['prev_token'] : '';
        $prevFresh = $prev !== '' && ($nowInt - (int)($st['prev_token_at'] ?? 0)) <= 60;
        $sentSeq = isset($ac['s']) && is_numeric($ac['s']) ? (int)$ac['s'] : null;
        $sentTs = isset($ac['ts']) && is_numeric($ac['ts']) ? (int)$ac['ts'] : null;
        $sentProof = is_string($ac['p'] ?? null) ? (string)$ac['p'] : '';

        if (!hash_equals($expected, $sentToken)) {
            if ($prevFresh && hash_equals($prev, $sentToken)) {
                $acState = 'replayed_token';
                $delta += 45.0;
                $reasons[] = 'replayed_token';
            } else {
                $acState = 'invalid_token';
                $delta += 65.0;
                $reasons[] = 'invalid_token';
            }
        } else {
            // Token valido: verifica anche firma crittografica e sequenza (se presenti).
            if ($sentSeq === null || $sentTs === null || $sentProof === '') {
                $acState = 'missing_proof';
                $delta += 75.0;
                $reasons[] = 'invalid_proof';
            } else {
                $expectedProof = gacha_ac_expected_proof($expected, $salt, $bannerId, $mode, $sentSeq, $sentTs);
                if (!hash_equals($expectedProof, $sentProof)) {
                    $acState = 'bad_proof';
                    $delta += 85.0;
                    $reasons[] = 'invalid_proof';
                } elseif ($sentSeq !== $expectedSeq) {
                    $acState = 'seq_mismatch';
                    $delta += 50.0;
                    $reasons[] = 'seq_mismatch';
                }
            }
        }
    }

    // ── B. Controllo header HTTP (script esterni / cURL / cross-origin) ─
    $hdrCheck = gacha_ac_inspect_headers();
    // Applica il controllo header solo in ambiente web reale (non su test CLI dove HTTP_HOST manca).
    if (!empty($_SERVER['HTTP_HOST'])) {
        if ($hdrCheck['delta'] > 0) {
            $delta += $hdrCheck['delta'];
            foreach ($hdrCheck['reasons'] as $r) {
                $reasons[] = $r;
            }
        }
    }

    // ── C. Segnali netti dal client (script, bot, estensioni DOM) ───────
    $clientFlags = (is_array($ac) && is_array($ac['flags'] ?? null)) ? $ac['flags'] : [];
    $flagWeights = [
        'untrusted_event'   => 100.0,
        'webdriver'         => 100.0,
        'tampered_api'      => 85.0,
        'hidden_tab'        => 80.0,
        'zero_coords_mouse' => 65.0,
        'unfocused_window'  => 25.0,
    ];
    foreach ($clientFlags as $flag) {
        if (is_string($flag) && isset($flagWeights[$flag])) {
            $delta += $flagWeights[$flag];
            $reasons[] = $flag;
        }
    }

    // ── D. Telemetria comportamentale dal client (autoclicker / macro) ──
    $beh = (is_array($ac) && is_array($ac['beh'] ?? null)) ? $ac['beh'] : [];
    $inputType = is_string($beh['input'] ?? null) ? $beh['input'] : 'mouse';
    $samePosStreak = (int)($beh['same_pos_streak'] ?? 0);
    $movesSinceLast = (int)($beh['moves_since_last'] ?? 0);
    $zeroDurStreak = (int)($beh['zero_dur_streak'] ?? 0);
    $constDurStreak = (int)($beh['const_dur_streak'] ?? 0);
    $clientJitter = isset($beh['jitter_ms']) && is_numeric($beh['jitter_ms']) ? (float)$beh['jitter_ms'] : null;
    $clientSamples = (int)($beh['interval_samples'] ?? 0);
    $clientMean = isset($beh['mean_ms']) && is_numeric($beh['mean_ms']) ? (float)$beh['mean_ms'] : 99999.0;

    // Coordinate fisse solo per input mouse (mai penalizzare tastiera o touch mobile).
    if ($inputType === 'mouse' && $movesSinceLast === 0) {
        if ($samePosStreak >= 8) {
            $delta += 65.0;
            $reasons[] = 'fixed_cursor_autoclicker';
        } elseif ($samePosStreak >= 5) {
            $delta += 32.0;
            $reasons[] = 'fixed_cursor';
        }
    }

    // Durata click/pressione istantanea (<=2 ms ripetuta: classico autoclicker OS).
    if ($zeroDurStreak >= 6) {
        $delta += 75.0;
        $reasons[] = 'instant_click_duration';
    } elseif ($zeroDurStreak >= 4) {
        $delta += 40.0;
        $reasons[] = 'instant_click_duration';
    }

    // Durata pressione perfettamente identica su 6+ pull consecutive (macro).
    if ($constDurStreak >= 6) {
        $delta += 45.0;
        $reasons[] = 'constant_press_duration';
    }

    // Ritmo client troppo regolare su 6+ campioni.
    if ($clientSamples >= 6 && $clientJitter !== null && $clientMean < 15000.0) {
        if ($clientJitter < 16.0) {
            $delta += 55.0;
            $reasons[] = 'robotic_client_rhythm';
        } elseif ($clientJitter < 32.0) {
            $delta += 22.0;
            $reasons[] = 'low_client_jitter';
        }
    }

    // ── E. Muro indipendente lato server (impossibile da falsificare via JS) ──
    // 1. Skip di video non skippabile (Segreto / The One: solo orb+fade e' ~1.8s).
    if (!empty($st['video_drop_at'])) {
        $sinceVideo = $now - (float)$st['video_drop_at'];
        if ($sinceVideo < 2.8) {
            $delta += 80.0;
            $reasons[] = 'skipped_unskippable_video';
        }
        $st['video_drop_at'] = 0.0;
    }

    // 2. Velocita' incompatibile con le animazioni UI su pull singole (<1.10s per 5 volte di fila).
    if ($mode === 'single' && !empty($st['last_single_ok_at'])) {
        $gapSingle = $now - (float)$st['last_single_ok_at'];
        if ($gapSingle < 1.12) {
            $st['fast_single_streak'] = (int)($st['fast_single_streak'] ?? 0) + 1;
        } else {
            $st['fast_single_streak'] = 0;
        }
        if ((int)$st['fast_single_streak'] >= 5) {
            $delta += 55.0;
            $reasons[] = 'impossible_ui_speed';
        }
    }

    // 3. Volume sostenuto in 5 minuti (anti-farm bot lento con jitter finto).
    $volKey = $mode === 'multi' ? 'req_5m_multi' : 'req_5m_single';
    $volList = array_values(array_filter(
        is_array($st[$volKey] ?? null) ? $st[$volKey] : [],
        static fn($t) => ($now - (float)$t) <= 300.0
    ));
    $volList[] = $now;
    $st[$volKey] = $volList;
    $req5m = count($volList);
    if (($mode === 'multi' && $req5m >= 35) || ($mode === 'single' && $req5m >= 90)) {
        $delta += 65.0;
        $reasons[] = 'sustained_high_volume';
        $st[$volKey] = [];
    }

    // 4. Analisi statistica intervalli lato server.
    $tsKey = $mode === 'multi' ? 'ts_multi' : 'ts_single';
    $list = is_array($st[$tsKey] ?? null) ? $st[$tsKey] : [];
    $list[] = $now;
    if (count($list) > 16) {
        $list = array_slice($list, -16);
    }
    $st[$tsKey] = $list;
    $st['last_pull_at'] = $now;

    $stats = gacha_ac_interval_stats($list, $mode === 'multi' ? 35.0 : 20.0);
    if ($stats['count'] >= 6) {
        if ($mode === 'single') {
            if ($stats['stddev'] < 24.0 && $stats['mean'] < 12000.0) {
                $delta += 60.0;
                $reasons[] = 'metronomic_server_timing';
            } elseif ($stats['stddev'] < 45.0 && $stats['mean'] < 7500.0) {
                $delta += 28.0;
                $reasons[] = 'regular_server_timing';
            }
        } else {
            if ($stats['stddev'] < 38.0 && $stats['mean'] < 18000.0) {
                $delta += 55.0;
                $reasons[] = 'metronomic_multi_timing';
            }
        }
    }

    // 5. Raffica continua ad alta velocita' senza movimento mouse (solo desktop mouse).
    if (
        $mode === 'single'
        && $inputType === 'mouse'
        && $movesSinceLast === 0
        && $stats['count'] >= 12
        && $stats['mean'] < 2400.0
    ) {
        $delta += 45.0;
        $reasons[] = 'sustained_bot_pace';
    }

    // Aggiorna lo score (se la pull e' pulita, lo score scende).
    if ($delta > 0) {
        $st['score'] = min(200.0, (float)($st['score'] ?? 0) + $delta);
    } else {
        $st['score'] = max(0.0, (float)($st['score'] ?? 0) - 8.0);
    }

    if ((float)$st['score'] >= GACHA_AC_SCORE_THRESHOLD) {
        return gacha_ac_trigger_lock($mysqli, $userId, $reasons ?: ['regular_server_timing'], [
            'ac_state' => $acState,
            'payload_keys' => array_slice(array_keys($input), 0, 15),
            'headers' => $hdrCheck['summary'],
            'mode' => $mode,
            'banner_id' => $bannerId,
            'input' => $inputType,
            'same_pos_streak' => $samePosStreak,
            'zero_dur_streak' => $zeroDurStreak,
            'fast_single_streak' => (int)($st['fast_single_streak'] ?? 0),
            'req_5m' => $req5m,
            'seq_expected' => $expectedSeq,
            'seq_received' => $sentSeq,
            'server_stddev_ms' => round($stats['stddev'], 1),
            'server_mean_ms' => round($stats['mean'], 1),
            'client_jitter_ms' => $clientJitter !== null ? round($clientJitter, 1) : null,
            'lang' => $lang,
        ]);
    }

    return null;
}

/** Attiva il blocco, genera la sfida, salva la segnalazione admin e prepara il ping Discord. */
function gacha_ac_trigger_lock(mysqli $mysqli, int $userId, array $reasons, array $meta = []): array
{
    $st = &gacha_ac_state();
    $now = time();
    $lang = (($meta['lang'] ?? 'it') === 'en') ? 'en' : 'it';

    $st['strikes'] = (int)($st['strikes'] ?? 0) + 1;
    $st['last_strike_at'] = $now;
    $strikes = $st['strikes'];

    // Cooldown progressivo per strike.
    $cooldownMap = [1 => 8, 2 => 25, 3 => 90];
    $cooldown = $cooldownMap[$strikes] ?? 300;

    $st['locked'] = true;
    $st['lock_until'] = $now + $cooldown;
    $st['lock_reasons'] = array_values(array_unique($reasons));
    $score = (int)round((float)($st['score'] ?? GACHA_AC_SCORE_THRESHOLD));

    gacha_ac_ensure_challenge($st, true);

    // Log su error_log + tabella admin + coda notifica Discord #site-logs.
    gacha_ac_report_incident($mysqli, $userId, $st['lock_reasons'], $score, $strikes, $meta);

    return gacha_ac_locked_response($st, $lang);
}

/** Payload HTTP 429 per il client quando la sessione e' bloccata. */
function gacha_ac_locked_response(array &$st, string $lang = 'it'): array
{
    $waitS = max(0, (int)($st['lock_until'] ?? 0) - time());
    $challenge = gacha_ac_ensure_challenge($st, false);
    $reasons = gacha_ac_human_reasons($st['lock_reasons'] ?? [], $lang);

    $msg = $lang === 'en'
        ? 'Suspicious automated activity detected. Complete the quick check to continue pulling.'
        : 'Attività automatica sospetta rilevata. Completa la verifica rapida per continuare a pullare.';

    return [429, [
        'status' => 'error',
        'code' => 'ANTICHEAT_CHALLENGE',
        'message' => $msg,
        'wait_s' => $waitS,
        'strikes' => (int)($st['strikes'] ?? 1),
        'reasons' => $reasons,
        'challenge' => $challenge,
    ]];
}

/** Verifica la risposta al mini-challenge interattivo (chiamata da api/gacha/anticheat_verify.php). */
function gacha_ac_verify_challenge(array $input, string $lang = 'it'): array
{
    $st = &gacha_ac_state();
    $now = time();

    if (empty($st['locked'])) {
        return [
            'ok' => true,
            'status' => 'success',
            'ac_token' => gacha_ac_current_token(),
            'ac_seq' => (int)($st['seq'] ?? 0),
        ];
    }

    $waitS = max(0, (int)($st['lock_until'] ?? 0) - $now);
    if ($waitS > 0) {
        return [
            'ok' => false,
            'http' => 429,
            'code' => 'COOLDOWN_ACTIVE',
            'wait_s' => $waitS,
            'message' => $lang === 'en'
                ? "Please wait {$waitS}s before verifying."
                : "Attendi ancora {$waitS}s prima di completare la verifica.",
        ];
    }

    $challenge = $st['challenge'] ?? null;
    $challengeId = is_string($input['challenge_id'] ?? null) ? $input['challenge_id'] : '';
    $picks = is_array($input['picks'] ?? null) ? $input['picks'] : [];
    $trusted = !empty($input['trusted']);
    $timings = is_array($input['timings'] ?? null) ? $input['timings'] : [];

    if (!is_array($challenge) || empty($challenge['id']) || ($challenge['expires_at'] ?? 0) < $now) {
        return [
            'ok' => false,
            'http' => 400,
            'code' => 'CHALLENGE_EXPIRED',
            'message' => $lang === 'en' ? 'Verification expired. Try the new one.' : 'Verifica scaduta. Completa quella nuova.',
            'challenge' => gacha_ac_ensure_challenge($st, true),
        ];
    }

    if (!hash_equals((string)$challenge['id'], $challengeId)) {
        return [
            'ok' => false,
            'http' => 400,
            'code' => 'CHALLENGE_MISMATCH',
            'message' => $lang === 'en' ? 'Verification out of sync. Try again.' : 'Verifica non aggiornata. Riprova.',
            'challenge' => gacha_ac_ensure_challenge($st, true),
        ];
    }

    if (!$trusted) {
        return [
            'ok' => false,
            'http' => 403,
            'code' => 'UNTRUSTED_VERIFY',
            'message' => $lang === 'en' ? 'Manual click required.' : 'È richiesto un click manuale reale.',
            'challenge' => gacha_ac_ensure_challenge($st, true),
        ];
    }

    // Controlla tempo minimo realistico tra emissione/click (evita bot istantanei).
    $elapsedMs = (microtime(true) - (float)($challenge['issued_at'] ?? 0)) * 1000.0;
    $tooFast = $elapsedMs < 350.0;
    if (!$tooFast && count($timings) >= 3) {
        $d1 = (float)$timings[1] - (float)$timings[0];
        $d2 = (float)$timings[2] - (float)$timings[1];
        if ($d1 < 60.0 || $d2 < 60.0) {
            $tooFast = true;
        }
    }

    $expected = $challenge['expected'] ?? [];
    $cleanPicks = array_values(array_map(static fn($v) => is_scalar($v) ? (string)$v : '', $picks));

    if ($tooFast || count($cleanPicks) !== count($expected) || $cleanPicks !== $expected) {
        $st['challenge']['attempts'] = (int)($st['challenge']['attempts'] ?? 0) + 1;
        return [
            'ok' => false,
            'http' => 400,
            'code' => 'CHALLENGE_WRONG',
            'message' => $lang === 'en'
                ? 'Wrong order or too fast. Click 1, 2, 3 in order.'
                : 'Ordine errato o troppo veloce. Clicca 1, 2, 3 in ordine.',
            'challenge' => gacha_ac_ensure_challenge($st, true),
        ];
    }

    // Verifica superata: sblocca, azzera score e ruota token + salt.
    $st['locked'] = false;
    $st['lock_until'] = 0;
    $st['lock_reasons'] = [];
    $st['challenge'] = null;
    $st['score'] = 0.0;
    $st['ts_single'] = [];
    $st['ts_multi'] = [];
    $st['rl_hits'] = [];
    $st['fast_single_streak'] = 0;
    $st['video_drop_at'] = 0.0;
    $st['salt'] = bin2hex(random_bytes(8));
    $rotated = gacha_ac_rotate_token(true);

    return [
        'ok' => true,
        'status' => 'success',
        'ac_token' => $rotated['token'],
        'ac_salt' => (string)$st['salt'],
        'ac_seq' => $rotated['seq'],
        'message' => $lang === 'en' ? 'Verified! You can pull again.' : 'Verifica completata! Ora puoi tornare a pullare.',
    ];
}

/* ── Persistenza segnalazioni admin + notifica Discord #site-logs ────── */

/** Crea la tabella anticheat_reports se non esiste (silenziosa se mancano permessi). */
function gacha_ac_ensure_table(mysqli $mysqli): bool
{
    static $checked = null;
    if ($checked !== null) {
        return $checked;
    }

    if (function_exists('auth_table_exists') && auth_table_exists($mysqli, 'anticheat_reports')) {
        return $checked = true;
    }

    try {
        $sql = "
            CREATE TABLE IF NOT EXISTS `anticheat_reports` (
              `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
              `user_id` int(11) NOT NULL,
              `source` varchar(32) NOT NULL DEFAULT 'lootbox',
              `severity` varchar(16) NOT NULL DEFAULT 'medium',
              `score` int(11) NOT NULL DEFAULT 0,
              `strikes` int(11) NOT NULL DEFAULT 1,
              `reasons` text NOT NULL,
              `details` text DEFAULT NULL,
              `ip_address` varchar(45) DEFAULT NULL,
              `user_agent` varchar(255) DEFAULT NULL,
              `status` enum('open','reviewed','dismissed') NOT NULL DEFAULT 'open',
              `reviewed_at` datetime DEFAULT NULL,
              `reviewed_by` int(11) DEFAULT NULL,
              `created_at` datetime NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id`),
              KEY `idx_ac_reports_status_created` (`status`, `created_at`),
              KEY `idx_ac_reports_user_created` (`user_id`, `created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ";
        return $checked = (bool)$mysqli->query($sql);
    } catch (Throwable $e) {
        error_log('[gacha anticheat] ensure table: ' . $e->getMessage());
        return $checked = false;
    }
}

function gacha_ac_severity(array $reasons, int $strikes): string
{
    $highReasons = [
        'untrusted_event', 'webdriver', 'tampered_api', 'missing_telemetry',
        'invalid_proof', 'skipped_unskippable_video', 'bad_request_headers',
    ];
    if ($strikes >= 3 || count(array_intersect($reasons, $highReasons)) > 0) {
        return 'high';
    }
    if (
        $strikes >= 2
        || in_array('fixed_cursor_autoclicker', $reasons, true)
        || in_array('metronomic_server_timing', $reasons, true)
        || in_array('instant_click_duration', $reasons, true)
        || in_array('impossible_ui_speed', $reasons, true)
        || in_array('replayed_token', $reasons, true)
    ) {
        return 'medium';
    }
    return 'low';
}

/**
 * Registra l'incidente in `anticheat_reports` (pannello admin, con timeline
 * completa dei tentativi) e accoda la notifica per Discord #site-logs.
 */
function gacha_ac_report_incident(mysqli $mysqli, int $userId, array $reasons, int $score, int $strikes, array $meta = []): void
{
    $severity = gacha_ac_severity($reasons, $strikes);
    $humanReasons = gacha_ac_human_reasons($reasons, 'it');
    $reasonSummary = implode(' · ', $humanReasons);
    $ip = function_exists('auth_client_ip') ? auth_client_ip() : substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    $uaRaw = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    $ua = function_exists('mb_substr') ? mb_substr($uaRaw, 0, 250) : substr($uaRaw, 0, 250);
    $username = (string)($_SESSION['username'] ?? ('user#' . $userId));
    $acState = (string)($meta['ac_state'] ?? 'unknown');

    error_log(sprintf(
        '[gacha anticheat] user=%d (%s) severity=%s ac_state=%s score=%d strikes=%d ip=%s reasons=%s',
        $userId,
        $username,
        $severity,
        $acState,
        $score,
        $strikes,
        $ip,
        implode(',', $reasons)
    ));

    $eventEntry = [
        'at' => date('Y-m-d H:i:s'),
        'strike' => $strikes,
        'score' => $score,
        'ac_state' => $acState,
        'mode' => (string)($meta['mode'] ?? 'single'),
        'banner_id' => (string)($meta['banner_id'] ?? ''),
        'codes' => $reasons,
        'ip' => $ip,
    ];

    $cleanMeta = $meta;
    $payloadKeys = is_array($cleanMeta['payload_keys'] ?? null) ? $cleanMeta['payload_keys'] : [];
    $headersInfo = is_array($cleanMeta['headers'] ?? null) ? $cleanMeta['headers'] : [];
    unset($cleanMeta['payload_keys'], $cleanMeta['headers'], $cleanMeta['ac_state']);

    // 1. Inserisci o aggiorna la segnalazione aperta nel DB per il pannello admin.
    if (gacha_ac_ensure_table($mysqli)) {
        try {
            $mergeMinutes = (int)ceil(GACHA_AC_REPORT_MERGE_S / 60);
            $find = $mysqli->prepare("
                SELECT id, strikes, score, details, reasons
                FROM anticheat_reports
                WHERE user_id = ? AND status = 'open' AND created_at >= DATE_SUB(NOW(), INTERVAL ? MINUTE)
                ORDER BY id DESC
                LIMIT 1
            ");
            $existing = null;
            if ($find) {
                $find->bind_param('ii', $userId, $mergeMinutes);
                $find->execute();
                $row = $find->get_result()->fetch_assoc();
                $find->close();
                if ($row) {
                    $existing = $row;
                }
            }

            $events = [$eventEntry];
            $allCodes = $reasons;
            if ($existing) {
                $prevDetails = json_decode((string)($existing['details'] ?? ''), true);
                if (is_array($prevDetails)) {
                    if (is_array($prevDetails['events'] ?? null)) {
                        $events = array_merge($prevDetails['events'], [$eventEntry]);
                        if (count($events) > 15) {
                            $events = array_slice($events, -15);
                        }
                    }
                    if (is_array($prevDetails['codes'] ?? null)) {
                        $allCodes = array_values(array_unique(array_merge($prevDetails['codes'], $reasons)));
                    }
                }
                $reasonSummary = implode(' · ', gacha_ac_human_reasons($allCodes, 'it'));
            }

            $detailsJson = (string)json_encode([
                'ac_state' => $acState,
                'codes' => $allCodes,
                'payload_keys' => $payloadKeys,
                'headers' => $headersInfo,
                'meta' => $cleanMeta,
                'events' => $events,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if ($existing) {
                $existingId = (int)$existing['id'];
                $upd = $mysqli->prepare("
                    UPDATE anticheat_reports
                    SET severity = ?, score = GREATEST(score, ?), strikes = GREATEST(strikes, ?),
                        reasons = ?, details = ?, ip_address = ?, user_agent = ?
                    WHERE id = ? LIMIT 1
                ");
                if ($upd) {
                    $upd->bind_param('siissssi', $severity, $score, $strikes, $reasonSummary, $detailsJson, $ip, $ua, $existingId);
                    $upd->execute();
                    $upd->close();
                }
            } else {
                $ins = $mysqli->prepare("
                    INSERT INTO anticheat_reports
                        (user_id, source, severity, score, strikes, reasons, details, ip_address, user_agent, status, created_at)
                    VALUES (?, 'lootbox', ?, ?, ?, ?, ?, ?, ?, 'open', NOW())
                ");
                if ($ins) {
                    $ins->bind_param('isiissss', $userId, $severity, $score, $strikes, $reasonSummary, $detailsJson, $ip, $ua);
                    $ins->execute();
                    $ins->close();
                }
            }
        } catch (Throwable $e) {
            error_log('[gacha anticheat] db report error: ' . $e->getMessage());
        }
    }

    // 2. Accoda notifica su Discord #site-logs (con throttling per non spammare).
    $st = &gacha_ac_state();
    $now = time();
    $shouldPingDiscord =
        empty($st['last_discord_at'])
        || ($now - (int)$st['last_discord_at']) >= GACHA_AC_DISCORD_COOL_S
        || ($strikes > (int)($st['last_discord_strikes'] ?? 0) && $strikes >= 2);

    if ($shouldPingDiscord) {
        $st['last_discord_at'] = $now;
        $st['last_discord_strikes'] = $strikes;

        $sevLabel = match ($severity) {
            'high' => 'ALTA',
            'medium' => 'MEDIA',
            default => 'BASSA',
        };

        $GLOBALS['__gacha_ac_discord_alert'] = [
            'user_id' => $userId,
            'username' => $username,
            'severity' => $sevLabel,
            'score' => $score,
            'strikes' => $strikes,
            'ac_state' => $acState,
            'reasons' => $reasonSummary,
            'mode' => (string)($meta['mode'] ?? 'single'),
            'banner_id' => (string)($meta['banner_id'] ?? ''),
        ];
    }
}

/**
 * Invia l'eventuale alert Discord accodato dopo aver chiuso la risposta HTTP al client,
 * cosi' l'utente non aspetta il timeout di cURL.
 */
function gacha_ac_flush_alerts(): void
{
    $alert = $GLOBALS['__gacha_ac_discord_alert'] ?? null;
    $GLOBALS['__gacha_ac_discord_alert'] = null;
    if (!is_array($alert) || !function_exists('notifyDiscordSiteLogs')) {
        return;
    }

    if (function_exists('fastcgi_finish_request')) {
        @fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
        @litespeed_finish_request();
    }

    try {
        $reasonsVal = function_exists('mb_substr')
            ? mb_substr($alert['reasons'], 0, 900)
            : substr($alert['reasons'], 0, 900);

        $fields = [
            ['name' => 'Utente', 'value' => '@' . $alert['username'] . ' (#' . $alert['user_id'] . ')', 'inline' => true],
            ['name' => 'Gravità', 'value' => $alert['severity'], 'inline' => true],
            ['name' => 'Strike / Score', 'value' => $alert['strikes'] . ' / ' . $alert['score'], 'inline' => true],
            ['name' => 'Stato AC', 'value' => (string)$alert['ac_state'], 'inline' => true],
            ['name' => 'Motivi rilevati', 'value' => $reasonsVal, 'inline' => false],
            ['name' => 'Pannello Admin', 'value' => 'https://cripsum.com/it/admin', 'inline' => false],
        ];
        if ($alert['banner_id'] !== '') {
            $fields[] = ['name' => 'Banner / Modalità', 'value' => $alert['banner_id'] . ' (' . $alert['mode'] . ')', 'inline' => true];
        }

        notifyDiscordSiteLogs(
            'security',
            '🛡️ Anti-Cheat Lootbox — Attività sospetta',
            "Le pull di **{$alert['username']}** sono state bloccate dall'anti-cheat delle lootbox. La segnalazione è visibile nel pannello admin.",
            $fields,
            (int)$alert['user_id']
        );
    } catch (Throwable $e) {
        error_log('[gacha anticheat] discord alert error: ' . $e->getMessage());
    }
}
