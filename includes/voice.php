<?php
/**
 * Chiamate: private, di gruppo e voce globale, con webcam e schermo condiviso.
 *
 * Audio e video non passano da qui. Il motore è LiveKit, su un server nostro: il
 * sito decide chi può entrare e firma un permesso che scade, il browser si
 * collega con quello, e LiveKit avvisa il sito quando qualcuno entra o esce
 * (api/voice/hook.php). Nessun controllo continuo, da nessuna delle due parti.
 *
 * Le stanze:
 *   p-<id>    chiamata privata (voice_calls)
 *   g-<id>    chiamata di gruppo (voice_calls)
 *   globale   una sola, sempre aperta: chi c'è sta nel timbro della chat globale
 *
 * Un permesso resta valido finché non scade, quindi non basta controllare
 * quando lo si dà: a ogni ingresso voice_hook() rifà gli stessi controlli e
 * fa uscire chi non deve starci.
 *
 * Senza config/voice_config.php o senza migrations/2026_12_30_chiamate.sql
 * voice_ready() è falso e sul sito non compare niente.
 */

require_once __DIR__ . '/chat_groups.php';

if (!defined('VOICE_RING')) {
    define('VOICE_RING', 45);              // secondi di squillo
    define('VOICE_GROUP_MAX', 25);
    define('VOICE_SOURCES', ['microphone', 'camera', 'screen_share', 'screen_share_audio']);
    define('VOICE_CARD_KEYS', ['f', 'n', 'ti', 'b', 'k']); // i cosmetici della card: cornice, nome, titolo, badge, tema
    define('VOICE_GLOBAL_ROOM', 'globale');
    define('VOICE_GLOBAL_AGE', 86400);     // età minima dell'account per la voce globale
    define('VOICE_OUT', 600);              // chi viene fatto uscire dallo staff aspetta dieci minuti
    define('VOICE_TOKEN_TTL', 600);
    define('VOICE_SYNC', 300);             // ogni quanto, al massimo, si ricontrolla chi c'è davvero
    define('VOICE_UNANSWERED_MAX', 5);     // chiamate a vuoto alla stessa persona in dieci minuti
}

if (!function_exists('voice_ready')) {

    // ── Configurazione, permessi, comandi a LiveKit ────────────────────────

    function voice_config(): bool
    {
        static $ok = null;
        if ($ok === null) {
            $file = dirname(__DIR__) . '/config/voice_config.php';
            if (!defined('VOICE_URL') && is_file($file)) {
                require_once $file;
            }
            $ok = defined('VOICE_URL') && defined('VOICE_API_KEY') && defined('VOICE_API_SECRET')
                && preg_match('~^wss?://~', (string)VOICE_URL) && VOICE_API_KEY !== '' && strlen((string)VOICE_API_SECRET) >= 32;
        }
        return $ok;
    }

    function voice_ready(mysqli $mysqli): bool
    {
        return voice_config() && rt_dir() !== ''
            && rt_has_table($mysqli, 'voice_calls') && rt_has_table($mysqli, 'voice_call_members');
    }

    /** L'indirizzo per i comandi e per sapere se il server della voce è acceso. */
    function voice_http(): string
    {
        return voice_config() ? rtrim((string)preg_replace('~^ws~', 'http', (string)VOICE_URL), '/') : '';
    }

    function voice_b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    function voice_jwt(array $claims): string
    {
        $now = time();
        $claims += ['iss' => VOICE_API_KEY, 'nbf' => $now - 30, 'exp' => $now + 60];
        $body = voice_b64('{"alg":"HS256","typ":"JWT"}') . '.'
            . voice_b64((string)json_encode($claims, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        return $body . '.' . voice_b64(hash_hmac('sha256', $body, (string)VOICE_API_SECRET, true));
    }

    /** Gli avvisi di LiveKit sono firmati con la stessa chiave, e la firma copre il contenuto. */
    function voice_hook_valid(string $header, string $body): bool
    {
        $parts = explode('.', trim((string)preg_replace('/^Bearer\s+/i', '', $header)));
        if (!voice_config() || count($parts) !== 3) {
            return false;
        }
        $unb64 = static fn(string $v): string => (string)base64_decode(strtr($v, '-_', '+/'));
        $head = json_decode($unb64($parts[0]), true);
        $claims = json_decode($unb64($parts[1]), true);
        $good = hash_hmac('sha256', $parts[0] . '.' . $parts[1], (string)VOICE_API_SECRET, true);
        if (!is_array($head) || !is_array($claims) || ($head['alg'] ?? '') !== 'HS256' || !hash_equals($good, $unb64($parts[2]))) {
            return false;
        }
        $sum = (string)($claims['sha256'] ?? '');
        return ($claims['iss'] ?? '') === VOICE_API_KEY
            && (int)($claims['exp'] ?? 0) >= time() - 60 && (int)($claims['nbf'] ?? 0) <= time() + 60
            && hash_equals(base64_encode(hash('sha256', $body, true)), $sum);
    }

    /**
     * Un comando a LiveKit (ListParticipants, RemoveParticipant, ...).
     * Null se il server della voce non risponde, elenco vuoto se ha detto di no.
     */
    function voice_api(string $method, array $body, string $room, int $timeout = 4): ?array
    {
        $token = voice_jwt(['video' => ['room' => $room, 'roomAdmin' => true, 'roomCreate' => true]]);
        $curl = curl_init(voice_http() . '/twirp/livekit.RoomService/' . $method);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $token],
            CURLOPT_USERAGENT => 'CripsumVoice/1.0',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $raw = curl_exec($curl);
        $code = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        if ($raw === false || $code === 0 || $code >= 500) {
            return null;
        }
        $data = json_decode((string)$raw, true);
        return $code < 300 && is_array($data) ? $data : [];
    }

    /** Un comando che non serve aspettare: parte dopo che la risposta è già arrivata al browser. */
    function voice_later(string $method, array $body, string $room): void
    {
        if (!isset($GLOBALS['voice_queue'])) {
            $GLOBALS['voice_queue'] = [];
            register_shutdown_function(static function (): void {
                $jobs = $GLOBALS['voice_queue'];
                $GLOBALS['voice_queue'] = [];
                ignore_user_abort(true);
                if (function_exists('fastcgi_finish_request')) {
                    @fastcgi_finish_request();
                } elseif (function_exists('litespeed_finish_request')) {
                    @litespeed_finish_request();
                }
                foreach ($jobs as [$method, $body, $room]) {
                    voice_api($method, $body, $room);
                }
            });
        }
        $GLOBALS['voice_queue'][] = [$method, $body, $room];
    }

    // ── Persone ────────────────────────────────────────────────────────────

    /** Nome, username e cosmetici (cornice e stile del nome): [id => ['n', 'u', 'c']]. */
    function voice_people(mysqli $mysqli, array $ids, array $keys = ['f', 'n']): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        require_once __DIR__ . '/cosmetics/public.php';
        $cosm = cosm_public_renders($mysqli, $ids, $keys);
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $mysqli->prepare("SELECT id, username, display_name FROM utenti WHERE id IN ($marks)");
        $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
        $stmt->execute();
        $out = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $id = (int)$row['id'];
            $out[$id] = ['n' => (string)($row['display_name'] ?: $row['username']), 'u' => (string)$row['username'], 'c' => $cosm[$id] ?? null];
        }
        $stmt->close();
        return $out;
    }

    /** Le facce di una striscia: [{i, n, f}], al massimo quattro. */
    function voice_faces(array $people): array
    {
        $out = [];
        foreach (array_slice($people, 0, 4, true) as $id => $row) {
            $face = ['i' => (int)$id, 'n' => (string)($row['n'] ?? '')];
            $frame = $row['c']['f'] ?? ($row['f'] ?? null);
            $out[] = $frame ? $face + ['f' => $frame] : $face;
        }
        return $out;
    }

    /** In che stanza è una persona, adesso. */
    function voice_where(int $userId): string
    {
        return (string)(rt_read('u:' . $userId)['voice']['room'] ?? '');
    }

    function voice_set_where(int $userId, string $room, string $sid): void
    {
        rt_update('u:' . $userId, static function (array $data) use ($room, $sid): ?array {
            if ($room === '') {
                if (($data['voice']['sid'] ?? '') !== $sid) {
                    return null; // è già rientrato con una connessione nuova
                }
                unset($data['voice']);
            } else {
                $data['voice'] = ['room' => $room, 'sid' => $sid];
            }
            return $data;
        });
    }

    /** Sta mostrando lo schermo? Vale per la connessione `$sid`: chi rientra riparte da zero. */
    function voice_set_live(int $userId, string $room, string $sid, bool $on): void
    {
        rt_update('u:' . $userId, static function (array $data) use ($room, $sid, $on): ?array {
            if (($data['voice']['sid'] ?? '') !== $sid || ($data['voice']['room'] ?? '') !== $room || !empty($data['voice']['live']) === $on) {
                return null;
            }
            $data['voice']['live'] = $on ? 1 : 0;
            return $data;
        });
    }

    function voice_is_live(int $userId, string $room): bool
    {
        $voice = rt_read('u:' . $userId)['voice'] ?? [];
        return ($voice['room'] ?? '') === $room && !empty($voice['live']);
    }

    /** Lo stesso, da una riga di ListParticipants. */
    function voice_row_live(array $row): bool
    {
        return in_array('SCREEN_SHARE', array_column($row['tracks'] ?? [], 'source'), true);
    }

    /** Fa uscire una persona dalla chiamata in cui è. Con `$room`, solo se è quella. */
    function voice_drop(int $userId, ?string $room = null): void
    {
        $where = voice_where($userId);
        if ($where === '' || ($room !== null && $where !== $room) || !voice_config()) {
            return;
        }
        voice_later('RemoveParticipant', ['room' => $where, 'identity' => 'u' . $userId], $where);
    }

    /**
     * Cosa può mandare una persona in una stanza. Nella voce globale webcam e schermo ci sono solo
     * se lo staff li ha accesi, e non per chi se li è visti fermare da poco.
     */
    function voice_sources(mysqli $mysqli, int $userId, string $room): array
    {
        if ($room !== VOICE_GLOBAL_ROOM) {
            return VOICE_SOURCES;
        }
        require_once __DIR__ . '/chat_global.php';
        gc_restore_settings($mysqli);
        $stopped = (int)(rt_read('g')['voice']['nov'][(string)$userId] ?? 0) > time();
        return gc_settings()['video'] && !$stopped ? VOICE_SOURCES : ['microphone'];
    }

    /** Cambia quello che una persona può mandare mentre è dentro: LiveKit ferma da sé quello che non può più. */
    function voice_allow(int $userId, string $room, array $sources): array
    {
        return ['room' => $room, 'identity' => 'u' . $userId, 'permission' => [
            'can_subscribe' => true, 'can_publish' => true, 'can_publish_data' => true,
            'can_publish_sources' => array_map('strtoupper', $sources),
        ]];
    }

    /**
     * Il permesso per entrare in una stanza, solo quella. Nome e cosmetici
     * viaggiano dentro il permesso firmato, così nessuno può presentarsi come un
     * altro. I messaggi fra i browser dicono solo chi guarda una stream e chi
     * ha le cuffie spente (call.js).
     */
    function voice_pass(mysqli $mysqli, int $userId, string $room, array $call): array
    {
        // Una chiamata alla volta: entrare qui chiude quella di prima, anche su un altro dispositivo.
        $before = voice_where($userId);
        if ($before !== '' && $before !== $room) {
            voice_later('RemoveParticipant', ['room' => $before, 'identity' => 'u' . $userId], $before);
        }
        $me = voice_people($mysqli, [$userId], VOICE_CARD_KEYS)[$userId] ?? ['n' => '', 'u' => '', 'c' => null];
        $hidden = sc_hidden_ids($mysqli, $userId);
        return [
            'url' => (string)VOICE_URL,
            'token' => voice_jwt([
                'sub' => 'u' . $userId,
                'name' => $me['n'],
                'metadata' => (string)json_encode(array_filter(['u' => $me['u'], 'c' => $me['c']]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'exp' => time() + VOICE_TOKEN_TTL,
                'video' => [
                    'room' => $room, 'roomJoin' => true, 'canSubscribe' => true,
                    'canPublish' => true, 'canPublishSources' => voice_sources($mysqli, $userId, $room), 'canPublishData' => true, 'canUpdateOwnMetadata' => false,
                ],
            ]),
            'call' => $call,
            // Chi ho bloccato, o mi ha bloccato: il browser non ne ascolta l'audio.
            'hidden' => $hidden,
        ];
    }

    // ── Chiamate private e di gruppo ───────────────────────────────────────

    function voice_room(array $call): string
    {
        return ($call['kind'] === 'group' ? 'g-' : 'p-') . $call['id'];
    }

    function voice_call(mysqli $mysqli, string $where, string $types, array $params): ?array
    {
        $stmt = $mysqli->prepare("
            SELECT id, kind, chat_id, created_by, status, message_id, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age,
                   UNIX_TIMESTAMP(created_at) AS created_ts, UNIX_TIMESTAMP(answered_at) AS answered_ts, UNIX_TIMESTAMP(ended_at) AS ended_ts,
                   TIMESTAMPDIFF(SECOND, COALESCE(synced_at, created_at), NOW()) AS sync_age
            FROM voice_calls WHERE $where ORDER BY id DESC LIMIT 1
        ");
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return null;
        }
        foreach (['id', 'chat_id', 'created_by', 'message_id', 'age', 'created_ts', 'answered_ts', 'ended_ts', 'sync_age'] as $key) {
            $row[$key] = (int)$row[$key];
        }
        $row['open'] = in_array($row['status'], ['ringing', 'active'], true);
        return $row;
    }

    function voice_call_by_id(mysqli $mysqli, int $id): ?array
    {
        return $id > 0 ? voice_call($mysqli, 'id = ?', 'i', [$id]) : null;
    }

    function voice_open_call(mysqli $mysqli, string $kind, int $chatId): ?array
    {
        return voice_call($mysqli, "kind = ? AND chat_id = ? AND status IN ('ringing', 'active')", 'si', [$kind, $chatId]);
    }

    /** Id di chi è dentro adesso, nell'ordine in cui è entrato. */
    function voice_inside(mysqli $mysqli, int $callId): array
    {
        $stmt = $mysqli->prepare('SELECT user_id FROM voice_call_members WHERE call_id = ? AND sid IS NOT NULL ORDER BY joined_at, id');
        $stmt->bind_param('i', $callId);
        $stmt->execute();
        $ids = array_map(static fn($r) => (int)$r[0], $stmt->get_result()->fetch_all(MYSQLI_NUM));
        $stmt->close();
        return $ids;
    }

    function voice_create(mysqli $mysqli, string $kind, int $chatId, int $userId): array
    {
        $status = $kind === 'group' ? 'active' : 'ringing';
        $stmt = $mysqli->prepare('INSERT INTO voice_calls (kind, chat_id, created_by, status, answered_at) VALUES (?, ?, ?, ?, IF(? = \'group\', NOW(), NULL))');
        $stmt->bind_param('siiss', $kind, $chatId, $userId, $status, $kind);
        $stmt->execute();
        $id = (int)$mysqli->insert_id;
        $stmt->close();
        return voice_call_by_id($mysqli, $id);
    }

    /**
     * Chiede a LiveKit chi c'è davvero in una chiamata e corregge il database:
     * serve solo se un avviso si è perso. Null se il server della voce non risponde.
     */
    function voice_sync_call(mysqli $mysqli, array $call): ?array
    {
        $room = voice_room($call);
        $data = voice_api('ListParticipants', ['room' => $room], $room, 3);
        if ($data === null) {
            return null;
        }
        $live = [];
        foreach (($data['participants'] ?? []) as $row) {
            if (preg_match('/^u(\d+)$/', (string)($row['identity'] ?? ''), $m)) {
                $live[(int)$m[1]] = (string)($row['sid'] ?? '');
            }
        }
        $gone = array_diff(voice_inside($mysqli, $call['id']), array_keys($live));
        foreach ($gone as $userId) {
            voice_member_out($mysqli, $call['id'], $userId, null);
        }
        foreach ($live as $userId => $sid) {
            voice_member_in($mysqli, $call['id'], $userId, $sid);
        }
        $mysqli->query('UPDATE voice_calls SET synced_at = NOW() WHERE id = ' . (int)$call['id']);
        return array_keys($live);
    }

    /**
     * Uscita e già rientrata? Quando la linea fa un salto il browser a volte si
     * scollega e si ricollega in un decimo di secondo: non è un riattacco.
     */
    function voice_came_back(mysqli $mysqli, array $call, int $userId): bool
    {
        usleep(400000);
        $room = voice_room($call);
        foreach ((voice_api('ListParticipants', ['room' => $room], $room, 3)['participants'] ?? []) as $row) {
            if (($row['identity'] ?? '') === 'u' . $userId && ($row['state'] ?? '') !== 'DISCONNECTED') {
                voice_member_in($mysqli, $call['id'], $userId, (string)($row['sid'] ?? ''));
                return true;
            }
        }
        return false;
    }

    /** Segna una persona dentro. Vero se è la prima volta che entra in questa chiamata. */
    function voice_member_in(mysqli $mysqli, int $callId, int $userId, string $sid): bool
    {
        $stmt = $mysqli->prepare('INSERT INTO voice_call_members (call_id, user_id, sid, joined_at) VALUES (?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE sid = VALUES(sid), left_at = NULL');
        $stmt->bind_param('iis', $callId, $userId, $sid);
        $stmt->execute();
        $first = $stmt->affected_rows === 1; // 2 = la riga c'era già
        $stmt->close();
        return $first;
    }

    /** Segna una persona fuori. Con `$sid`, solo se è uscita proprio quella connessione. */
    function voice_member_out(mysqli $mysqli, int $callId, int $userId, ?string $sid): bool
    {
        $stmt = $mysqli->prepare('UPDATE voice_call_members SET sid = NULL, left_at = NOW() WHERE call_id = ? AND user_id = ? AND sid IS NOT NULL AND (? IS NULL OR sid = ?)');
        $stmt->bind_param('iiss', $callId, $userId, $sid, $sid);
        $stmt->execute();
        $out = $stmt->affected_rows > 0;
        $stmt->close();
        return $out;
    }

    function voice_over(): ChatError
    {
        return new ChatError(rt_t('La chiamata è finita.', 'The call is over.'), 410);
    }

    /** Quello che la finestra deve sapere della chiamata. */
    function voice_call_view(array $call): array
    {
        return [
            'id' => $call['id'],
            'kind' => $call['kind'],
            'by' => $call['created_by'],
            'status' => $call['status'],
            'since' => $call['answered_ts'] ?: 0,
            'now' => time(), // il browser misura da qui: il suo orologio può essere sbagliato
            'ring' => VOICE_RING,
        ];
    }

    // ── Private ────────────────────────────────────────────────────────────

    /** Perché questa persona non può essere chiamata, o stringa vuota se può. */
    function voice_private_refusal(mysqli $mysqli, array $pair): string
    {
        $me = (int)$pair['me']['user_id'];
        $other = (int)$pair['other']['user_id'];
        // Stesso testo per blocco, impostazioni e account non attivo: chi è bloccato non deve capirlo da qui.
        $no = rt_t('Questa persona non riceve chiamate da te.', 'This person does not take calls from you.');
        if (!sc_can_message($mysqli, $me, $other)['ok']) {
            return $no;
        }
        if ($pair['me']['is_request'] || $pair['other']['is_request']) {
            return rt_t('Potete chiamarvi quando la richiesta di messaggio è stata accettata.', 'You can call each other once the message request is accepted.');
        }
        $from = sc_settings($mysqli, $other)['calls_from'];
        return $from === 'all' || ($from === 'friends' && sc_are_friends($mysqli, $me, $other)) ? '' : $no;
    }

    /** Entra in una chiamata privata: risponde se sta squillando, altrimenti chiama. */
    function voice_enter_private(mysqli $mysqli, int $userId, int $conversationId, int $callId): array
    {
        $pair = cc_pm_require($mysqli, $conversationId, $userId);
        $otherId = (int)$pair['other']['user_id'];
        if (sc_is_blocked($mysqli, $userId, $otherId)) {
            throw new ChatError(rt_t('Questa persona non riceve chiamate da te.', 'This person does not take calls from you.'), 403);
        }

        $lock = sc_lock_pair($mysqli, $userId, $otherId);
        try {
            $call = voice_open_call($mysqli, 'private', $conversationId);
            if ($callId > 0 && (!$call || $call['id'] !== $callId)) {
                throw voice_over();
            }
            // Rimasta aperta per sbaglio: uno squillo scaduto o mai partito (chi chiamava non si è
            // collegato), o una stanza dove non c'è più nessuno.
            if ($call && ($call['status'] === 'ringing'
                ? $call['age'] > VOICE_RING + 20 || ($call['age'] > 10 && $call['created_by'] !== $userId && !voice_inside($mysqli, $call['id']))
                : voice_sync_call($mysqli, $call) === [])) {
                voice_end_private($mysqli, $call, $call['status'] === 'ringing' ? 'missed' : 'ended');
                $call = null;
                if ($callId > 0) {
                    throw voice_over();
                }
            }

            if (!$call) {
                $refusal = voice_private_refusal($mysqli, $pair);
                if ($refusal !== '') {
                    throw new ChatError($refusal, 403);
                }
                $stmt = $mysqli->prepare("SELECT SUM(chat_id = ? AND created_at > NOW() - INTERVAL 10 MINUTE), COUNT(*) FROM voice_calls WHERE kind = 'private' AND created_by = ? AND status IN ('missed', 'declined') AND created_at > NOW() - INTERVAL 1 HOUR");
                $stmt->bind_param('ii', $conversationId, $userId);
                $stmt->execute();
                [$here, $all] = array_map('intval', $stmt->get_result()->fetch_row());
                $stmt->close();
                if ($here >= VOICE_UNANSWERED_MAX || $all >= VOICE_UNANSWERED_MAX * 4) {
                    throw new ChatError(rt_t('Hai già chiamato più volte. Riprova fra un po\'.', 'You already called several times. Try again in a while.'), 429);
                }
                $call = voice_create($mysqli, 'private', $conversationId, $userId);
            } elseif ($call['status'] === 'ringing' && $call['created_by'] !== $userId) {
                $mysqli->query("UPDATE voice_calls SET status = 'active', answered_at = NOW() WHERE id = {$call['id']} AND status = 'ringing'");
                $call = voice_call_by_id($mysqli, $call['id']);
                cc_pm_signal($pair, ['t' => 'vs', 'k' => $call['id']]);
            }
        } finally {
            sc_unlock($mysqli, $lock);
        }

        return voice_pass($mysqli, $userId, voice_room($call), voice_call_view($call));
    }

    /** Chi chiama si è collegato: adesso l'altro sente squillare. */
    function voice_ring(mysqli $mysqli, array $call): void
    {
        $pair = cc_pm_pair($mysqli, $call['chat_id'], $call['created_by']);
        if (!$pair || $pair['other']['muted']) {
            return; // chat silenziata: niente squillo, resta la chiamata persa
        }
        $caller = voice_people($mysqli, [$call['created_by']])[$call['created_by']] ?? null;
        if (!$caller) {
            return;
        }
        $event = [
            't' => 'vr', 'c' => $call['chat_id'], 'k' => $call['id'], 'f' => $call['created_by'],
            'n' => (string)(($pair['me']['nickname'] ?? '') ?: $caller['n']), 'u' => time() + VOICE_RING,
        ];
        rt_push_user((int)$pair['other']['user_id'], $caller['c'] ? $event + ['x' => $caller['c']] : $event);
    }

    /**
     * Chiude una chiamata privata e la scrive fra i messaggi. Ci arrivano in
     * tanti (chi riattacca, chi rifiuta, gli avvisi di LiveKit): solo il primo fa qualcosa.
     */
    function voice_end_private(mysqli $mysqli, array $call, string $status): bool
    {
        $stmt = $mysqli->prepare("UPDATE voice_calls SET status = ?, ended_at = NOW() WHERE id = ? AND status = ?");
        $stmt->bind_param('sis', $status, $call['id'], $call['status']);
        $stmt->execute();
        $mine = $stmt->affected_rows > 0;
        $stmt->close();
        if (!$mine) {
            return false;
        }
        $mysqli->query("UPDATE voice_call_members SET sid = NULL, left_at = COALESCE(left_at, NOW()) WHERE call_id = {$call['id']}");
        $room = voice_room($call);
        voice_later('DeleteRoom', ['room' => $room], $room);

        $pair = cc_pm_pair($mysqli, $call['chat_id'], $call['created_by']);
        if (!$pair) {
            return true;
        }
        cc_pm_signal($pair, ['t' => 'vs', 'k' => $call['id'], 'e' => $status]);

        $callerId = $call['created_by'];
        $otherId = (int)$pair['other']['user_id'];
        $chatId = $call['chat_id'];
        try {
            $body = ['missed' => 'Chiamata persa', 'declined' => 'Chiamata rifiutata'][$status] ?? 'Chiamata vocale';
            $stmt = $mysqli->prepare("INSERT INTO private_messages (conversation_id, sender_id, message, message_type) VALUES (?, ?, ?, 'call')");
            $stmt->bind_param('iis', $chatId, $callerId, $body);
            $stmt->execute();
            $messageId = (int)$mysqli->insert_id;
            $stmt->close();
            $mysqli->query("UPDATE voice_calls SET message_id = $messageId WHERE id = {$call['id']}");
            $mysqli->query("UPDATE private_conversations SET updated_at = NOW() WHERE id = $chatId");

            // La riga non deve risultare «da leggere» a chi c'era. A chi l'ha persa sì. Se c'erano già
            // messaggi non letti il segno resta dov'è.
            $readers = $status === 'missed' ? (string)$callerId : "$callerId, $otherId";
            $mysqli->query("
                UPDATE private_conversation_participants cp
                SET cp.last_read_message_id = $messageId, cp.is_archived = 0
                WHERE cp.conversation_id = $chatId AND cp.user_id IN ($readers)
                  AND NOT EXISTS (SELECT 1 FROM private_messages m WHERE m.conversation_id = $chatId AND m.id < $messageId
                                  AND m.id > COALESCE(cp.last_read_message_id, 0) AND m.sender_id <> cp.user_id AND m.deleted_at IS NULL)
            ");
        } catch (Throwable $e) {
            error_log('[voice] riga della chiamata: ' . $e->getMessage());
            return true;
        }

        // `v`: riga di una chiamata, aggiorna la chat senza avvisare nessuno.
        $quiet = ['t' => 'pm', 'm' => $messageId, 'c' => $chatId, 'f' => $callerId, 'q' => 1, 'v' => 1];
        rt_push_user($callerId, $quiet);
        rt_push_user($otherId, $status === 'missed'
            ? ['t' => 'pm', 'm' => $messageId, 'c' => $chatId, 'f' => $callerId] + ($pair['other']['muted'] ? ['q' => 1] : [])
            : $quiet);
        return true;
    }

    function voice_decline(mysqli $mysqli, int $userId, int $callId): void
    {
        $call = voice_call_by_id($mysqli, $callId);
        if (!$call || $call['kind'] !== 'private' || $call['created_by'] === $userId || !cc_pm_pair($mysqli, $call['chat_id'], $userId)) {
            throw voice_over();
        }
        if ($call['status'] === 'ringing') {
            voice_end_private($mysqli, $call, 'declined');
        }
    }

    // ── Gruppi ─────────────────────────────────────────────────────────────

    function voice_enter_group(mysqli $mysqli, int $userId, int $chatId): array
    {
        $member = cg_require($mysqli, $chatId, $userId);
        $lock = 'voice-g-' . $chatId;
        $stmt = $mysqli->prepare('SELECT GET_LOCK(?, 5)');
        $stmt->bind_param('s', $lock);
        $stmt->execute();
        $stmt->get_result();
        $stmt->close();
        try {
            $call = voice_open_call($mysqli, 'group', $chatId);
            if ($call && $call['age'] > 90) {
                $inside = voice_inside($mysqli, $call['id']);
                // Vuota da un po', o non controllata di recente: la verità la sa LiveKit.
                if ((!$inside || $call['sync_age'] > VOICE_SYNC) && voice_sync_call($mysqli, $call) === []) {
                    voice_end_group($mysqli, $call);
                    $call = null;
                }
            }
            if (!$call) {
                if (cg_settings($mysqli, $chatId)['message_permission'] === 'admins_only' && !$member['is_staff']) {
                    throw new ChatError(rt_t('In questo gruppo le chiamate le iniziano gli amministratori.', 'In this group only admins start calls.'), 403);
                }
                $call = voice_create($mysqli, 'group', $chatId, $userId);
            }
        } finally {
            $stmt = $mysqli->prepare('SELECT RELEASE_LOCK(?)');
            $stmt->bind_param('s', $lock);
            $stmt->execute();
            $stmt->get_result();
            $stmt->close();
        }

        $inside = voice_inside($mysqli, $call['id']);
        if (count($inside) >= VOICE_GROUP_MAX && !in_array($userId, $inside, true)) {
            throw new ChatError(rt_t('La chiamata è al completo: ' . VOICE_GROUP_MAX . ' persone.', 'The call is full: ' . VOICE_GROUP_MAX . ' people.'), 409);
        }
        return voice_pass($mysqli, $userId, voice_room($call), voice_call_view($call) + ['max' => VOICE_GROUP_MAX]);
    }

    /** La striscia «Chiamata in corso» di un gruppo, o null se non c'è nessuno dentro. */
    function voice_group_state(mysqli $mysqli, int $chatId, bool $check = false): ?array
    {
        if (!voice_ready($mysqli) || !($call = voice_open_call($mysqli, 'group', $chatId))) {
            return null;
        }
        $ids = voice_inside($mysqli, $call['id']);
        if ($check && $ids && $call['sync_age'] > VOICE_SYNC) {
            if (voice_sync_call($mysqli, $call) === []) {
                voice_end_group($mysqli, $call);
                return null;
            }
            $ids = voice_inside($mysqli, $call['id']);
        }
        if (!$ids) {
            return null;
        }
        $people = voice_people($mysqli, array_merge(array_slice($ids, 0, 4), [$call['created_by']]));
        $shown = [];
        foreach (array_slice($ids, 0, 4) as $id) {
            if (isset($people[$id])) {
                $shown[$id] = $people[$id];
            }
        }
        $room = voice_room($call);
        $live = count(array_filter($ids, static fn(int $id): bool => voice_is_live($id, $room)));
        return ['id' => $call['id'], 'by' => $people[$call['created_by']]['n'] ?? '', 'at' => $call['created_ts'], 'n' => count($ids), 'l' => $live, 'p' => voice_faces($shown)];
    }

    function voice_group_signal(mysqli $mysqli, int $chatId): void
    {
        cg_signal($mysqli, $chatId, ['t' => 'vc', 'v' => voice_group_state($mysqli, $chatId)]);
    }

    /** Il primo è entrato: riga nel gruppo e un avviso solo, che rispetta chi l'ha silenziato. */
    function voice_group_begin(mysqli $mysqli, array $call): void
    {
        $mysqli->query("UPDATE voice_calls SET message_id = 0 WHERE id = {$call['id']} AND message_id IS NULL");
        if ($mysqli->affected_rows < 1) {
            return;
        }
        $messageId = cg_system($mysqli, $call['chat_id'], 'call', ['username' => cg_username($mysqli, $call['created_by'])]);
        if ($messageId > 0) {
            $mysqli->query("UPDATE voice_calls SET message_id = $messageId WHERE id = {$call['id']}");
            cg_signal_message($mysqli, $call['chat_id'], ['t' => 'gm', 'm' => $messageId, 'f' => $call['created_by']]);
        }
    }

    function voice_end_group(mysqli $mysqli, array $call): void
    {
        $mysqli->query("UPDATE voice_calls SET status = 'ended', ended_at = NOW() WHERE id = {$call['id']} AND status = 'active'");
        if ($mysqli->affected_rows < 1) {
            return;
        }
        $mysqli->query("UPDATE voice_call_members SET sid = NULL, left_at = COALESCE(left_at, NOW()) WHERE call_id = {$call['id']}");
        $room = voice_room($call);
        voice_later('DeleteRoom', ['room' => $room], $room);
        if ($call['message_id'] > 0) {
            // La riga dell'inizio diventa quella della chiamata finita: una riga sola per chiamata.
            $body = 'Chiamata di gruppo.';
            $seconds = max(0, time() - $call['created_ts']);
            $stmt = $mysqli->prepare("UPDATE chat_messages SET body = ?, metadata_json = JSON_SET(metadata_json, '$.seconds', ?) WHERE id = ?");
            $stmt->bind_param('sii', $body, $seconds, $call['message_id']);
            $stmt->execute();
            $stmt->close();
            cg_signal($mysqli, $call['chat_id'], ['t' => 'gu', 'm' => $call['message_id'], 'f' => 0]);
        }
        voice_group_signal($mysqli, $call['chat_id']);
    }

    // ── Voce globale ───────────────────────────────────────────────────────

    /** Perché questa persona non può stare nella voce globale, o stringa vuota se può. */
    function voice_global_refusal(mysqli $mysqli, int $userId): string
    {
        require_once __DIR__ . '/chat_global.php';
        gc_restore_settings($mysqli);
        if (!gc_settings()['voice']) {
            return rt_t('La voce globale è chiusa.', 'The global voice is closed.');
        }
        $timeout = rt_has_col($mysqli, 'utenti', 'chat_timeout_until') ? 'chat_timeout_until' : 'NULL AS chat_timeout_until';
        $stmt = $mysqli->prepare("SELECT ruolo, email_verificata, isBannato, banned_until, lineeGuidaChat, $timeout, TIMESTAMPDIFF(SECOND, data_creazione, NOW()) AS age FROM utenti WHERE id = ?");
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $expired = $user && !empty($user['banned_until']) && strtotime((string)$user['banned_until']) <= time();
        if (!$user || ((int)$user['isBannato'] === 1 && !$expired)) {
            return rt_t('Account sospeso.', 'Account suspended.');
        }
        if ((int)$user['lineeGuidaChat'] !== 1) {
            return rt_t('Prima accetta il regolamento della chat globale.', 'First accept the global chat policy.');
        }
        $until = !empty($user['chat_timeout_until']) ? (int)strtotime((string)$user['chat_timeout_until']) : 0;
        if ($until > time()) {
            $left = gc_duration_label($until - time());
            return rt_t("Sei mutato nella chat globale: la voce torna fra $left.", "You are muted in the global chat: voice is back in $left.");
        }
        if (in_array($user['ruolo'], ['admin', 'owner'], true)) {
            return '';
        }
        if ((int)$user['email_verificata'] !== 1) {
            return rt_t('Per entrare serve un\'email verificata.', 'You need a verified email to join.');
        }
        if ($user['age'] !== null && (int)$user['age'] < VOICE_GLOBAL_AGE) {
            return rt_t('Per entrare serve un account di almeno 24 ore.', 'Your account must be at least 24 hours old to join.');
        }
        $out = (int)(rt_read('g')['voice']['out'][(string)$userId] ?? 0);
        if ($out > time()) {
            $left = gc_duration_label($out - time());
            return rt_t("Lo staff ti ha fatto uscire: puoi rientrare fra $left.", "The staff removed you: you can come back in $left.");
        }
        return '';
    }

    function voice_enter_global(mysqli $mysqli, int $userId): array
    {
        $refusal = voice_global_refusal($mysqli, $userId);
        if ($refusal !== '') {
            throw new ChatError($refusal, 403);
        }
        voice_global_sync($mysqli, 60);
        return voice_pass($mysqli, $userId, VOICE_GLOBAL_ROOM, ['id' => 0, 'kind' => 'global', 'status' => 'active', 'since' => 0]);
    }

    /** Cambia l'elenco di chi è nella voce globale; chi guarda la chat lo riceve al giro dopo. */
    function voice_global_people(callable $change): void
    {
        rt_push_global(null, static function (array $data) use ($change): ?array {
            $voice = isset($data['voice']) && is_array($data['voice']) ? $data['voice'] : [];
            $people = $change($voice['p'] ?? []);
            $voice['chk'] = time();
            foreach (['out', 'nov'] as $list) {
                $voice[$list] = array_filter($voice[$list] ?? [], static fn($until) => (int)$until > time());
            }
            $voice['p'] = $people;
            $data['voice'] = $voice;
            return $data;
        });
    }

    function voice_global_entry(mysqli $mysqli, int $userId, string $sid): array
    {
        $who = voice_people($mysqli, [$userId])[$userId] ?? ['n' => '', 'c' => null];
        $entry = ['s' => $sid, 'n' => $who['n']];
        return isset($who['c']['f']) ? $entry + ['f' => $who['c']['f']] : $entry;
    }

    /** Ricontrolla chi c'è davvero, se l'elenco non è vuoto ed è fermo da più di `$age` secondi. */
    function voice_global_sync(mysqli $mysqli, int $age = VOICE_SYNC): void
    {
        $voice = rt_read('g')['voice'] ?? [];
        if (empty($voice['p']) || time() - (int)($voice['chk'] ?? 0) < $age || !voice_ready($mysqli)) {
            return;
        }
        // Prima si segna, poi si chiede: due richieste insieme non lo fanno due volte.
        voice_global_people(static fn(array $people): array => $people);
        $data = voice_api('ListParticipants', ['room' => VOICE_GLOBAL_ROOM], VOICE_GLOBAL_ROOM, 3);
        $live = [];
        foreach (($data['participants'] ?? []) as $row) {
            if (preg_match('/^u(\d+)$/', (string)($row['identity'] ?? ''), $m)) {
                $live[$m[1]] = $voice['p'][$m[1]] ?? voice_global_entry($mysqli, (int)$m[1], (string)$row['sid']);
                $live[$m[1]]['s'] = (string)$row['sid'];
                unset($live[$m[1]]['l']);
                if (voice_row_live($row)) {
                    $live[$m[1]]['l'] = 1;
                }
            }
        }
        if (array_keys($live) != array_keys($voice['p']) || array_column($live, 'l') != array_column($voice['p'], 'l')) {
            voice_global_people(static fn(): array => $live); // server della voce spento: nessuno è in voce
        }
    }

    // ── Strumenti dello staff ──────────────────────────────────────────────

    /** Lo staff agisce su una persona della voce globale: mai su se stesso, sugli altri dello staff solo l'owner. */
    function voice_staff_target(mysqli $mysqli, array $admin, int $targetId): array
    {
        $target = sc_user_brief($mysqli, $targetId);
        if (!$target || $targetId === (int)$admin['id'] || !isset(rt_read('g')['voice']['p'][(string)$targetId])) {
            throw new ChatError(rt_t('Questa persona non è nella voce globale.', 'This person is not in the global voice.'), 404);
        }
        if (in_array($target['ruolo'], ['admin', 'owner'], true) && $admin['ruolo'] !== 'owner') {
            throw new ChatError(rt_t('Non puoi farlo a un membro dello staff.', 'You cannot do this to a staff member.'), 403);
        }
        return $target;
    }

    function voice_staff_mute(mysqli $mysqli, array $admin, int $targetId): void
    {
        voice_staff_target($mysqli, $admin, $targetId);
        $where = ['room' => VOICE_GLOBAL_ROOM, 'identity' => 'u' . $targetId];
        $person = voice_api('GetParticipant', $where, VOICE_GLOBAL_ROOM);
        if ($person === null) {
            throw new ChatError(rt_t('Voce non disponibile.', 'Voice is not available.'), 503);
        }
        foreach (($person['tracks'] ?? []) as $track) {
            if (($track['type'] ?? 'AUDIO') === 'AUDIO' && !empty($track['sid'])) {
                voice_api('MutePublishedTrack', $where + ['track_sid' => (string)$track['sid'], 'muted' => true], VOICE_GLOBAL_ROOM);
            }
        }
        gc_log($mysqli, (int)$admin['id'], 'chat_voice_mute', $targetId, []);
    }

    function voice_staff_kick(mysqli $mysqli, array $admin, int $targetId): void
    {
        voice_staff_target($mysqli, $admin, $targetId);
        rt_update('g', static function (array $data) use ($targetId): array {
            $data['voice']['out'][(string)$targetId] = time() + VOICE_OUT;
            return $data;
        });
        voice_api('RemoveParticipant', ['room' => VOICE_GLOBAL_ROOM, 'identity' => 'u' . $targetId], VOICE_GLOBAL_ROOM);
        gc_log($mysqli, (int)$admin['id'], 'chat_voice_kick', $targetId, ['minutes' => (int)(VOICE_OUT / 60)]);
    }

    /** Ferma webcam e schermo di una persona: per dieci minuti può solo parlare, anche se esce e rientra. */
    function voice_staff_video(mysqli $mysqli, array $admin, int $targetId): void
    {
        voice_staff_target($mysqli, $admin, $targetId);
        rt_update('g', static function (array $data) use ($targetId): array {
            $data['voice']['nov'][(string)$targetId] = time() + VOICE_OUT;
            return $data;
        });
        if (voice_api('UpdateParticipant', voice_allow($targetId, VOICE_GLOBAL_ROOM, ['microphone']), VOICE_GLOBAL_ROOM) === null) {
            throw new ChatError(rt_t('Voce non disponibile.', 'Voice is not available.'), 503);
        }
        gc_log($mysqli, (int)$admin['id'], 'chat_voice_video_stop', $targetId, ['minutes' => (int)(VOICE_OUT / 60)]);
    }

    /** Accende o spegne webcam e schermo nella voce globale, anche per chi è già dentro. */
    function voice_staff_video_open(mysqli $mysqli, int $adminId, bool $on): void
    {
        gc_save_setting($mysqli, 'video', $on ? '1' : '0', $adminId);
        rt_push_global(null, static function (array $data) use ($on): array {
            $data['settings']['video'] = $on ? 1 : 0;
            return $data;
        });
        foreach (array_keys(rt_read('g')['voice']['p'] ?? []) as $userId) {
            voice_later('UpdateParticipant', voice_allow((int)$userId, VOICE_GLOBAL_ROOM, voice_sources($mysqli, (int)$userId, VOICE_GLOBAL_ROOM)), VOICE_GLOBAL_ROOM);
        }
        gc_log($mysqli, $adminId, $on ? 'chat_voice_video_on' : 'chat_voice_video_off', null, []);
    }

    /** Chiudere la voce globale fa uscire tutti. */
    function voice_staff_open(mysqli $mysqli, int $adminId, bool $on): void
    {
        gc_save_setting($mysqli, 'voice', $on ? '1' : '0', $adminId);
        rt_push_global(null, static function (array $data) use ($on): array {
            $data['settings']['voice'] = $on ? 1 : 0;
            return $data;
        });
        if (!$on) {
            voice_later('DeleteRoom', ['room' => VOICE_GLOBAL_ROOM], VOICE_GLOBAL_ROOM);
        }
        gc_log($mysqli, $adminId, $on ? 'chat_voice_on' : 'chat_voice_off', null, []);
    }

    // ── Quando altrove cambia qualcosa ─────────────────────────────────────

    /** Bloccare una persona chiude la chiamata che si aveva con lei. */
    function voice_on_block(mysqli $mysqli, int $a, int $b): void
    {
        if (!voice_ready($mysqli) || !($chatId = cc_pm_find($mysqli, $a, $b))) {
            return;
        }
        $call = voice_open_call($mysqli, 'private', $chatId);
        if ($call) {
            voice_end_private($mysqli, $call, $call['status'] === 'ringing' ? 'missed' : 'ended');
        }
    }

    /** Chi lascia un gruppo, o ne viene tolto, esce anche dalla chiamata. */
    function voice_on_group_exit(mysqli $mysqli, int $chatId, int $userId): void
    {
        if (voice_ready($mysqli) && ($call = voice_open_call($mysqli, 'group', $chatId))) {
            voice_drop($userId, voice_room($call));
        }
    }

    // ── Avvisi di LiveKit ──────────────────────────────────────────────────

    /** Il segno LIVE nella striscia della chat: nelle private non c'è una striscia, lo si vede in chiamata. */
    function voice_hook_live(mysqli $mysqli, string $room, int $userId, string $sid, bool $on): void
    {
        if ($room === VOICE_GLOBAL_ROOM) {
            $key = (string)$userId;
            voice_global_people(static function (array $people) use ($key, $sid, $on): array {
                if (($people[$key]['s'] ?? '') === $sid) {
                    unset($people[$key]['l']);
                    $people[$key] += $on ? ['l' => 1] : [];
                }
                return $people;
            });
        } elseif (preg_match('/^g-(\d+)$/', $room, $m) && ($call = voice_call_by_id($mysqli, (int)$m[1])) && $call['open']) {
            voice_set_live($userId, $room, $sid, $on);
            voice_group_signal($mysqli, $call['chat_id']);
        }
    }

    /**
     * Qualcuno è entrato, qualcuno è uscito, ha cominciato o smesso di mostrare
     * lo schermo, una stanza si è chiusa. È l'unico posto che sa chi c'è, e
     * ricontrolla i permessi a ogni ingresso.
     */
    function voice_hook(mysqli $mysqli, array $data): void
    {
        $event = (string)($data['event'] ?? '');
        $room = (string)($data['room']['name'] ?? '');
        $sid = (string)($data['participant']['sid'] ?? '');
        $userId = preg_match('/^u(\d+)$/', (string)($data['participant']['identity'] ?? ''), $m) ? (int)$m[1] : 0;
        // Chi perde la linea, o passa a un'altra pagina, rientra con la stessa identità e LiveKit chiude il
        // doppione: la persona non è mai uscita.
        $back = ($data['participant']['disconnectReason'] ?? '') === 'DUPLICATE_IDENTITY';
        $joined = $event === 'participant_joined';
        if (in_array($event, ['track_published', 'track_unpublished'], true)) {
            if ($userId > 0 && ($data['track']['source'] ?? '') === 'SCREEN_SHARE') {
                voice_hook_live($mysqli, $room, $userId, $sid, $event === 'track_published');
            }
            return;
        }
        $left = in_array($event, ['participant_left', 'participant_connection_aborted'], true);
        if (!($joined || $left) || $userId > 0) {
            if ($joined) {
                voice_set_where($userId, $room, $sid);
            } elseif ($left) {
                voice_set_where($userId, '', $sid);
            }
        } else {
            return;
        }
        $out = static fn() => voice_later('RemoveParticipant', ['room' => $room, 'identity' => 'u' . $userId], $room);

        if ($room === VOICE_GLOBAL_ROOM) {
            $key = (string)$userId;
            if ($joined) {
                if (voice_global_refusal($mysqli, $userId) !== '') {
                    $out();
                    return;
                }
                $entry = voice_global_entry($mysqli, $userId, $sid);
                voice_global_people(static fn(array $people): array => array_diff_key($people, [$key => 1]) + [$key => $entry]);
            } elseif ($left && !$back) {
                voice_global_people(static function (array $people) use ($key, $sid): array {
                    if (($people[$key]['s'] ?? '') === $sid) {
                        unset($people[$key]);
                    }
                    return $people;
                });
            } elseif ($event === 'room_finished') {
                voice_global_people(static fn(): array => []);
            }
            return;
        }

        if (!preg_match('/^([pg])-(\d+)$/', $room, $m)) {
            return;
        }
        $call = voice_call_by_id($mysqli, (int)$m[2]);
        if (!$call || voice_room($call) !== $room || !$call['open']) {
            if ($joined) {
                voice_later('DeleteRoom', ['room' => $room], $room);
            }
            return;
        }

        if ($call['kind'] === 'private') {
            if ($joined) {
                $pair = cc_pm_pair($mysqli, $call['chat_id'], $userId);
                if (!$pair || sc_is_blocked($mysqli, $userId, (int)$pair['other']['user_id'])) {
                    $out();
                    return;
                }
                $first = voice_member_in($mysqli, $call['id'], $userId, $sid);
                if ($first && $call['status'] === 'ringing' && $userId === $call['created_by']) {
                    voice_ring($mysqli, $call);
                }
            } elseif ($event === 'room_finished' || ($left && !$back && voice_member_out($mysqli, $call['id'], $userId, $sid))) {
                if ($left && voice_came_back($mysqli, $call, $userId)) {
                    return;
                }
                voice_end_private($mysqli, $call, $call['status'] === 'ringing' ? 'missed' : 'ended');
            }
            return;
        }

        if ($joined) {
            $member = cg_member($mysqli, $call['chat_id'], $userId);
            $others = array_diff(voice_inside($mysqli, $call['id']), [$userId]);
            if (!$member || $member['status'] !== 'active' || count($others) >= VOICE_GROUP_MAX) {
                $out();
                return;
            }
            voice_member_in($mysqli, $call['id'], $userId, $sid);
            voice_group_begin($mysqli, $call);
            voice_group_signal($mysqli, $call['chat_id']);
        } elseif ($event === 'room_finished') {
            voice_end_group($mysqli, $call);
        } elseif ($left && !$back && voice_member_out($mysqli, $call['id'], $userId, $sid)) {
            // Rimasta vuota: la chiude LiveKit fra qualche secondo, così chi perde la linea può rientrare.
            voice_group_signal($mysqli, $call['chat_id']);
        }
    }
}
