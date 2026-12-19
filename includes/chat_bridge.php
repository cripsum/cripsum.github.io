<?php
/**
 * Chat globale ↔ Discord: il lato del sito.
 *
 * DA DISCORD AL SITO
 * Il Presence Bot ascolta un canale solo, quello del suo .env
 * (DISCORD_GLOBAL_CHAT_CHANNEL_ID, nel server di casa), e passa qui quello che
 * vede: messaggi nuovi, modifiche, eliminazioni. Il bot dice soltanto «questo
 * ID Discord ha scritto questo»: chi sia sul sito, se sia bannato o mutato e
 * cosa possa scrivere lo decide questo file, leggendo il database.
 *
 * Ogni funzione si può chiamare due volte con gli stessi dati senza danni: il
 * bot ritenta quando la rete cade, e l'id del messaggio Discord è unico.
 *
 * DAL SITO A DISCORD
 * Quello che succede a un messaggio finisce in una coda nel database
 * (discord_chat_outbox), nella stessa transazione del messaggio. Dopo aver
 * risposto al browser il sito «suona il campanello» al bot, che ritira la coda
 * un lavoro alla volta (api/bot/chat/outbox.php). Se il bot è spento la coda
 * aspetta; se il campanello si perde, il bot guarda da sé ogni minuto.
 *
 * Tabelle: migrations/2026_12_21_chat_discord.sql.
 */

require_once __DIR__ . '/chat_global.php';
require_once __DIR__ . '/bot_auth.php';

if (!defined('DCB_MAX_LEN')) {
    define('DCB_MAX_LEN', 2000);                     // caratteri di un messaggio Discord
    define('DCB_MAX_FILES', 10);                     // allegati per messaggio, come su Discord
    define('DCB_BURST', 8);                          // messaggi ogni 10 secondi, a persona
    define('DCB_DAY_AUTHOR', 200 * 1024 * 1024);     // byte di file al giorno, a persona
    define('DCB_DAY_TOTAL', 1024 * 1024 * 1024);     // e in tutto
    define('DCB_CATCH_UP', 86400);                   // secondi: più vecchio di così non si recupera
    define('DCB_LEASE', 150);                        // secondi che il bot ha per finire un lavoro
    define('DCB_MAX_ATTEMPTS', 12);                  // con le pause crescenti, più di un'ora
}

if (!function_exists('dcb_ready')) {

    function dcb_ready(mysqli $mysqli): bool
    {
        return gc_guests_ready($mysqli) && gc_media_ready($mysqli)
            && rt_has_table($mysqli, 'discord_chat_links') && rt_has_table($mysqli, 'discord_chat_state');
    }

    function dcb_state(mysqli $mysqli): array
    {
        if (!dcb_ready($mysqli)) {
            return [];
        }
        $result = $mysqli->query('SELECT * FROM discord_chat_state WHERE id = 1');
        return ($result ? $result->fetch_assoc() : null) ?: [];
    }

    /** Lo stato per la pagina e per la Moderazione. */
    function dcb_status(mysqli $mysqli): array
    {
        $state = dcb_state($mysqli);
        $linked = !empty($state['channel_id']);
        return [
            'available' => $linked,
            'on' => $linked && (int)$state['paused'] === 0,
            'channel' => $linked ? (string)$state['channel_name'] : null,
            'last_seen_ts' => !empty($state['last_hello_at']) ? (int)strtotime((string)$state['last_hello_at']) : null,
            'queued' => $linked ? dcb_queued($mysqli) : 0,
        ];
    }

    function dcb_set_paused(mysqli $mysqli, bool $paused): void
    {
        if (empty(dcb_state($mysqli)['channel_id'])) {
            throw new ChatError(rt_t('Nessun canale Discord collegato.', 'No Discord channel linked.'), 503);
        }
        $value = $paused ? 1 : 0;
        $stmt = $mysqli->prepare('UPDATE discord_chat_state SET paused = ? WHERE id = 1');
        $stmt->bind_param('i', $value);
        $stmt->execute();
        $stmt->close();
    }

    /**
     * Il bot si presenta: all'avvio e poi ogni pochi minuti. Riceve la pausa e
     * l'ultimo messaggio visto, da cui riprendere dopo uno spegnimento.
     */
    function dcb_hello(mysqli $mysqli, string $guildId, string $channelId, string $channelName): array
    {
        $state = dcb_state($mysqli);
        // Canale cambiato nel .env: l'ultimo messaggio visto era di un altro.
        $cursor = ($state['channel_id'] ?? null) === $channelId ? ($state['last_discord_id'] ?? null) : null;
        $recent = [];
        if ($cursor !== null) {
            $stmt = $mysqli->prepare('SELECT l.discord_message_id FROM discord_chat_links l INNER JOIN messages m ON m.id = l.message_id WHERE l.channel_id = ? AND m.deleted_at IS NULL ORDER BY CAST(l.discord_message_id AS UNSIGNED) DESC LIMIT 100');
            $stmt->bind_param('s', $channelId);
            $stmt->execute();
            $recent = array_column($stmt->get_result()->fetch_all(MYSQLI_NUM), 0);
            $stmt->close();
        }
        $channelName = mb_substr(cc_clean_text($channelName), 0, 100, 'UTF-8');
        if (($state['channel_id'] ?? null) !== $channelId) {
            $stmt = $mysqli->prepare('UPDATE discord_chat_state SET last_discord_id = NULL WHERE id = 1');
            $stmt->execute();
            $stmt->close();
        }
        // L'ultimo messaggio visto non si riscrive: nel frattempo può essere andato avanti.
        $stmt = $mysqli->prepare('
            INSERT INTO discord_chat_state (id, guild_id, channel_id, channel_name, last_hello_at) VALUES (1, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE guild_id = VALUES(guild_id), channel_id = VALUES(channel_id), channel_name = VALUES(channel_name), last_hello_at = NOW()
        ');
        $stmt->bind_param('sss', $guildId, $channelId, $channelName);
        $stmt->execute();
        $stmt->close();
        // `recent`: quelli che il sito crede ancora nel canale, per scoprire
        // cosa è stato eliminato mentre il bot era spento.
        return ['paused' => !empty($state['paused']), 'last_discord_id' => $cursor, 'recent' => $recent];
    }

    /** Segna l'ultimo messaggio visto, anche se non è stato accettato. Mai all'indietro. */
    function dcb_seen(mysqli $mysqli, string $discordMessageId): void
    {
        $stmt = $mysqli->prepare('
            UPDATE discord_chat_state SET last_discord_id = ?
            WHERE id = 1 AND (last_discord_id IS NULL OR CAST(last_discord_id AS UNSIGNED) < CAST(? AS UNSIGNED))
        ');
        $stmt->bind_param('ss', $discordMessageId, $discordMessageId);
        $stmt->execute();
        $stmt->close();
    }

    /** Il messaggio del sito legato a uno di Discord. */
    function dcb_linked_message(mysqli $mysqli, string $discordMessageId): int
    {
        $stmt = $mysqli->prepare('SELECT message_id FROM discord_chat_links WHERE discord_message_id = ?');
        $stmt->bind_param('s', $discordMessageId);
        $stmt->execute();
        $id = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
        $stmt->close();
        return $id;
    }

    // ── Chi scrive ─────────────────────────────────────────────────────────

    /** L'account del sito collegato a un Discord: solo il collegamento vero, mai l'ID scritto a mano. */
    function dcb_linked_user(mysqli $mysqli, string $discordId): ?array
    {
        $timeout = rt_has_col($mysqli, 'utenti', 'chat_timeout_until') ? ', chat_timeout_until' : '';
        $stmt = $mysqli->prepare("SELECT id, username, isBannato, banned_until$timeout FROM utenti WHERE discord_id = ? AND COALESCE(LENGTH(discord_username), 0) > 0 ORDER BY id ASC LIMIT 1");
        $stmt->bind_param('s', $discordId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    /** L'ospite, creato o aggiornato con nome e foto di adesso. */
    function dcb_guest(mysqli $mysqli, array $author): array
    {
        $clean = static fn(string $v, int $max): string => mb_substr(trim(preg_replace('/\s+/u', ' ', cc_clean_text(mb_scrub($v, 'UTF-8'))) ?? ''), 0, $max, 'UTF-8');
        $discordId = (string)$author['id'];
        $username = $clean((string)($author['username'] ?? ''), 64);
        // Niente @ in testa: un ospite non deve sembrare uno username del sito.
        $name = $clean(ltrim((string)($author['name'] ?? ''), '@ '), 80) ?: ($username ?: 'Discord');
        $hash = (string)($author['avatar'] ?? '');
        $hash = preg_match('/^(a_)?[a-f0-9]{16,64}$/', $hash) ? $hash : null;

        $stmt = $mysqli->prepare('
            INSERT INTO discord_chat_guests (discord_id, username, display_name, avatar_hash) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE username = VALUES(username), display_name = VALUES(display_name), avatar_hash = VALUES(avatar_hash), last_seen_at = NOW()
        ');
        $stmt->bind_param('ssss', $discordId, $username, $name, $hash);
        $stmt->execute();
        $stmt->close();

        $stmt = $mysqli->prepare('SELECT id, blocked_until FROM discord_chat_guests WHERE discord_id = ?');
        $stmt->bind_param('s', $discordId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row;
    }

    /**
     * Chi è l'autore sul sito e perché, eventualmente, non può scrivere.
     *
     * @return array{user_id: ?int, guest_id: ?int, refused: ?string}
     */
    function dcb_author(mysqli $mysqli, array $author): array
    {
        $future = static fn($date): bool => !empty($date) && strtotime((string)$date) > time();
        $user = dcb_linked_user($mysqli, (string)$author['id']);
        if ($user) {
            $banned = (int)$user['isBannato'] === 1 && (empty($user['banned_until']) || $future($user['banned_until']));
            return [
                'user_id' => (int)$user['id'],
                'guest_id' => null,
                'refused' => $banned ? 'banned' : ($future($user['chat_timeout_until'] ?? null) ? 'muted' : null),
            ];
        }
        $guest = dcb_guest($mysqli, $author);
        return ['user_id' => null, 'guest_id' => (int)$guest['id'], 'refused' => $future($guest['blocked_until']) ? 'muted' : null];
    }

    // ── Testo ──────────────────────────────────────────────────────────────

    /**
     * Le menzioni di Discord (`<@id>`) diventano @username per chi ha
     * l'account collegato, e il solo nome per gli altri: con la @ davanti
     * avviserebbero un utente del sito che si chiama allo stesso modo.
     */
    function dcb_text(mysqli $mysqli, array $payload): string
    {
        $names = is_array($payload['mentions'] ?? null) ? $payload['mentions'] : [];
        $text = mb_scrub((string)($payload['content'] ?? ''), 'UTF-8');
        $cache = [];
        $text = preg_replace_callback('/<@!?(\d{15,25})>/', static function (array $m) use ($mysqli, $names, &$cache): string {
            $id = $m[1];
            if (!isset($cache[$id])) {
                $user = count($cache) < 20 ? dcb_linked_user($mysqli, $id) : null;
                $cache[$id] = $user
                    ? '@' . $user['username']
                    : (trim(str_replace('@', '', (string)($names[$id] ?? ''))) ?: 'utente');
            }
            return $cache[$id];
        }, $text) ?? $text;

        $text = cc_clean_text($text);
        return mb_strlen($text, 'UTF-8') > DCB_MAX_LEN ? rtrim(mb_substr($text, 0, DCB_MAX_LEN - 1, 'UTF-8')) . '…' : $text;
    }

    /** La riga al posto di un file che non si può mostrare: uguale in tutte le lingue. */
    function dcb_file_note(array $file): string
    {
        $name = cc_clean_text(mb_scrub((string)($file['name'] ?? ''), 'UTF-8'));
        $name = trim(preg_replace('/[\s<>]+/u', ' ', $name) ?? '') ?: 'file';
        $size = (int)($file['size'] ?? 0);
        $weight = $size >= 1048576 ? round($size / 1048576, 1) . ' MB' : max(1, (int)round($size / 1024)) . ' KB';
        return '📎 ' . mb_substr($name, 0, 80, 'UTF-8') . ' (' . $weight . ') · Discord';
    }

    function dcb_with_notes(string $text, array $files): string
    {
        $notes = implode("\n", array_map('dcb_file_note', $files));
        return trim($text . ($notes !== '' ? "\n" . $notes : ''));
    }

    // ── File ───────────────────────────────────────────────────────────────

    /**
     * Vero solo per un allegato nel CDN di Discord. È il controllo che sta fra
     * un indirizzo arrivato da fuori e una richiesta fatta dal server: niente
     * altri domini, porte, credenziali o protocolli.
     */
    function dcb_is_discord_file(string $url): bool
    {
        $p = parse_url($url);
        return is_array($p)
            && strtolower((string)($p['scheme'] ?? '')) === 'https'
            && in_array(strtolower((string)($p['host'] ?? '')), ['cdn.discordapp.com', 'media.discordapp.net'], true)
            && !isset($p['user']) && !isset($p['pass']) && !isset($p['port'])
            && preg_match('#^/(?:attachments|ephemeral-attachments)/\d{15,25}/\d{15,25}/[^/]+$#', (string)($p['path'] ?? '')) === 1;
    }

    /** Scarica un file in un temporaneo, fermandosi al limite. Null se non va. */
    function dcb_download(string $url, int $limit): ?string
    {
        if (!dcb_is_discord_file($url)) {
            return null;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'dcb');
        $out = $tmp !== false ? fopen($tmp, 'wb') : false;
        if (!$out) {
            return null;
        }

        // DCB_TEST_CDN esiste solo sul banco di prova: un finto CDN in locale.
        $test = defined('DCB_TEST_CDN') ? (string)constant('DCB_TEST_CDN') : '';
        $got = 0;
        $ch = curl_init($test !== '' ? $test . parse_url($url, PHP_URL_PATH) : $url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => $test !== '' ? CURLPROTO_HTTP : CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT => 'CripsumChat/1.0',
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use ($out, $limit, &$got): int {
                $got += strlen($chunk);
                // Dire di aver scritto meno di quanto ricevuto ferma il trasferimento.
                return $got > $limit ? 0 : (int)fwrite($out, $chunk);
            },
        ]);
        $ok = curl_exec($ch) === true && (int)curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200 && $got > 0 && $got <= $limit;
        curl_close($ch);
        fclose($out);
        if (!$ok) {
            @unlink($tmp);
            return null;
        }
        return $tmp;
    }

    /** Byte di file arrivati da Discord nelle ultime 24 ore: di una persona e in tutto. */
    function dcb_day_bytes(mysqli $mysqli, array $who): array
    {
        $column = $who['user_id'] !== null ? 'm.user_id' : 'm.discord_guest_id';
        $id = $who['user_id'] ?? $who['guest_id'];
        $stmt = $mysqli->prepare("
            SELECT COALESCE(SUM(a.file_size), 0), COALESCE(SUM(IF($column = ?, a.file_size, 0)), 0)
            FROM messages m INNER JOIN global_message_attachments a ON a.message_id = m.id
            WHERE m.origin = 'discord' AND m.created_at > NOW() - INTERVAL 1 DAY
        ");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        [$total, $mine] = $stmt->get_result()->fetch_row();
        $stmt->close();
        return [(int)$mine, (int)$total];
    }

    /**
     * Copia sul sito i file di un messaggio: i link di Discord scadono. Quelli
     * che non si possono mostrare tornano in `left`, e di loro resta il nome.
     *
     * @return array{stored: array, left: array}
     */
    function dcb_files(mysqli $mysqli, array $files, array $who): array
    {
        $stored = [];
        $left = [];
        gc_restore_settings($mysqli);
        $open = gc_settings()['media'];
        [$mine, $total] = dcb_day_bytes($mysqli, $who);
        $limit = 50 * 1024 * 1024;

        foreach (array_values($files) as $index => $file) {
            $size = (int)($file['size'] ?? 0);
            $tmp = null;
            if ($open && $index < DCB_MAX_FILES && $size > 0 && $size <= $limit
                && $mine + $size <= DCB_DAY_AUTHOR && $total + $size <= DCB_DAY_TOTAL) {
                $tmp = dcb_download((string)($file['url'] ?? ''), $limit);
            }
            if ($tmp === null) {
                $left[] = $file;
                continue;
            }
            try {
                $saved = cc_store_checked($tmp, (string)($file['name'] ?? 'file'), (int)filesize($tmp), static function (string $from, string $to): bool {
                    // Un temporaneo lo legge solo chi l'ha creato: il server web deve poterlo servire.
                    return (@rename($from, $to) || @copy($from, $to)) && @chmod($to, 0644);
                });
                $saved['source_id'] = preg_match('/^\d{15,25}$/', (string)($file['id'] ?? '')) ? (string)$file['id'] : null;
                $saved['is_spoiler'] = !empty($file['spoiler']) ? 1 : 0;
                $mine += (int)$saved['file_size'];
                $total += (int)$saved['file_size'];
                if ($saved['file_type'] === 'video' && !empty($file['poster'])) {
                    $poster = dcb_download((string)$file['poster'], 1024 * 1024);
                    if ($poster !== null) {
                        cc_store_poster_checked($saved['file_path'], $poster, (int)filesize($poster));
                        @unlink($poster);
                    }
                }
                $stored[] = $saved;
            } catch (ChatError $e) {
                $left[] = $file; // tipo non ammesso, o troppo grande per quel tipo
            } finally {
                if (is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        }
        return ['stored' => $stored, 'left' => $left];
    }

    // ── Messaggi ───────────────────────────────────────────────────────────

    /** Troppi messaggi in pochi secondi dalla stessa persona: il flood resta su Discord. */
    function dcb_too_fast(mysqli $mysqli, array $who): bool
    {
        $column = $who['user_id'] !== null ? 'user_id' : 'discord_guest_id';
        $id = $who['user_id'] ?? $who['guest_id'];
        $stmt = $mysqli->prepare("SELECT COUNT(*) FROM messages WHERE $column = ? AND origin = 'discord' AND created_at > NOW() - INTERVAL 10 SECOND");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $count = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
        $stmt->close();
        return $count >= DCB_BURST;
    }

    /**
     * Un messaggio scritto nel canale. Risponde sempre con `stored`, e con
     * `reason` quando non è entrato: banned, muted, rate, filter, empty, old.
     */
    function dcb_receive(mysqli $mysqli, array $payload): array
    {
        $discordId = (string)$payload['id'];
        $existing = dcb_linked_message($mysqli, $discordId);
        if ($existing > 0) {
            return ['stored' => true, 'duplicate' => true, 'message_id' => $existing];
        }

        $result = dcb_store($mysqli, $payload);
        // Solo adesso: se il salvataggio fallisce, dopo un riavvio si ritenta.
        dcb_seen($mysqli, $discordId);
        return $result;
    }

    function dcb_store(mysqli $mysqli, array $payload): array
    {
        $discordId = (string)$payload['id'];
        // L'ora vera di Discord: conta per i messaggi recuperati dopo uno spegnimento.
        $ts = min(time(), (int)($payload['ts'] ?? time()));
        if ($ts < time() - DCB_CATCH_UP) {
            return ['stored' => false, 'reason' => 'old'];
        }

        $who = dcb_author($mysqli, $payload['author']);
        if ($who['refused'] !== null) {
            return ['stored' => false, 'reason' => $who['refused']];
        }
        if (empty($payload['catch_up']) && dcb_too_fast($mysqli, $who)) {
            return ['stored' => false, 'reason' => 'rate'];
        }

        try {
            $text = gc_check_text($mysqli, dcb_text($mysqli, $payload), true, DCB_MAX_LEN);
        } catch (ChatError $e) {
            return ['stored' => false, 'reason' => 'filter'];
        }

        $type = 'text';
        $gifUrl = $gifPreview = $gifTitle = null;
        $sticker = is_array($payload['sticker'] ?? null) ? $payload['sticker'] : [];
        // Gli sticker stanno a un indirizzo di Discord che non scade: non serve copiarli.
        if ($sticker && preg_match('#^https://(?:cdn\.discordapp\.com|media\.discordapp\.net)/stickers/\d{15,25}\.(?:png|gif)$#', (string)($sticker['url'] ?? ''))) {
            $type = 'sticker';
            $gifUrl = $gifPreview = (string)$sticker['url'];
            $gifTitle = mb_substr(cc_clean_text(mb_scrub((string)($sticker['name'] ?? ''), 'UTF-8')), 0, 160, 'UTF-8') ?: 'Sticker';
        }
        $gif = is_array($payload['gif'] ?? null) ? $payload['gif'] : [];
        if ($gif && chat_is_allowed_gif_url((string)($gif['url'] ?? ''))) {
            $type = 'gif';
            $gifUrl = (string)$gif['url'];
            $gifPreview = chat_is_allowed_gif_url((string)($gif['preview'] ?? '')) ? (string)$gif['preview'] : $gifUrl;
            $gifTitle = mb_substr(cc_clean_text(mb_scrub((string)($gif['title'] ?? ''), 'UTF-8')), 0, 160, 'UTF-8') ?: 'GIF';
            $text = ''; // il testo era solo il link
        }

        $files = ['stored' => [], 'left' => []];
        $incoming = array_values(array_filter((array)($payload['attachments'] ?? []), 'is_array'));
        if ($incoming && $type === 'text') {
            $files = dcb_files($mysqli, array_slice($incoming, 0, 20), $who);
            $text = dcb_with_notes($text, $files['left']);
            $type = $files['stored'] ? 'media' : 'text';
        }
        if ($type === 'text' && $text === '') {
            return ['stored' => false, 'reason' => 'empty'];
        }

        $reply = !empty($payload['reply_to']) ? (dcb_linked_message($mysqli, (string)$payload['reply_to']) ?: null) : null;
        $nonce = 'dc:' . $discordId;
        $channel = (string)$payload['channel_id'];

        $mysqli->begin_transaction();
        try {
            $stmt = $mysqli->prepare("
                INSERT INTO messages (user_id, discord_guest_id, origin, message, message_type, media_url, media_preview_url, media_title, reply_to, created_at, client_nonce)
                VALUES (?, ?, 'discord', ?, ?, ?, ?, ?, ?, FROM_UNIXTIME(?), ?)
            ");
            $stmt->bind_param('iisssssiis', $who['user_id'], $who['guest_id'], $text, $type, $gifUrl, $gifPreview, $gifTitle, $reply, $ts, $nonce);
            $stmt->execute();
            $messageId = (int)$mysqli->insert_id;
            $stmt->close();
            if ($files['stored']) {
                gc_attach($mysqli, $messageId, $files['stored']);
            }
            $stmt = $mysqli->prepare("INSERT INTO discord_chat_links (discord_message_id, message_id, channel_id, direction, via) VALUES (?, ?, ?, 'in', 'user')");
            $stmt->bind_param('sis', $discordId, $messageId, $channel);
            $stmt->execute();
            $stmt->close();
            $mysqli->commit();
        } catch (Throwable $e) {
            $mysqli->rollback();
            foreach ($files['stored'] as $file) {
                cc_delete_upload($file['file_path']);
            }
            // Lo stesso messaggio arrivato due volte insieme: l'altra richiesta l'ha già scritto.
            $existing = (int)$e->getCode() === 1062 ? dcb_linked_message($mysqli, $discordId) : 0;
            if ($existing > 0) {
                return ['stored' => true, 'duplicate' => true, 'message_id' => $existing];
            }
            throw $e;
        }

        $message = gc_one($mysqli, $messageId);
        if ($message) {
            rt_push_global(['t' => 'msg', 'm' => $message]);
            gc_notify_mentions($mysqli, (int)$message['user_id'], $message);
        }
        return ['stored' => true, 'message_id' => $messageId, 'files' => count($files['stored']), 'files_left' => count($files['left'])];
    }

    /** Un messaggio modificato su Discord: cambia il testo, e spariscono i file tolti. */
    function dcb_update(mysqli $mysqli, array $payload): array
    {
        $messageId = dcb_linked_message($mysqli, (string)$payload['id']);
        if ($messageId <= 0) {
            return ['stored' => false, 'reason' => 'unknown'];
        }
        $row = gc_row($mysqli, $messageId);
        $who = dcb_author($mysqli, $payload['author']);
        if (!empty($row['deleted_at']) || $who['refused'] !== null || !in_array($row['message_type'], ['text', 'media'], true)) {
            return ['stored' => false, 'reason' => $who['refused'] ?? 'closed'];
        }

        $stmt = $mysqli->prepare('SELECT id, file_path, source_id FROM global_message_attachments WHERE message_id = ?');
        $stmt->bind_param('i', $messageId);
        $stmt->execute();
        $have = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $incoming = array_values(array_filter((array)($payload['attachments'] ?? []), 'is_array'));
        $wanted = array_map(static fn($f) => (string)($f['id'] ?? ''), $incoming);
        $known = array_map(static fn($f) => (string)$f['source_id'], $have);
        $gone = array_filter($have, static fn($f) => !in_array((string)$f['source_id'], $wanted, true));
        $left = array_values(array_filter($incoming, static fn($f) => !in_array((string)($f['id'] ?? ''), $known, true)));

        try {
            $text = gc_check_text($mysqli, dcb_text($mysqli, $payload), true, DCB_MAX_LEN);
        } catch (ChatError $e) {
            return ['stored' => false, 'reason' => 'filter'];
        }
        $text = dcb_with_notes($text, $left);
        if ($text === (string)$row['message'] && !$gone) {
            return ['stored' => true, 'unchanged' => true, 'message_id' => $messageId];
        }
        $type = count($have) > count($gone) ? 'media' : 'text';
        if ($type === 'text' && $text === '') {
            return ['stored' => false, 'reason' => 'empty'];
        }

        foreach ($gone as $file) {
            $fileId = (int)$file['id'];
            $stmt = $mysqli->prepare('DELETE FROM global_message_attachments WHERE id = ?');
            $stmt->bind_param('i', $fileId);
            $stmt->execute();
            $stmt->close();
            cc_delete_upload((string)$file['file_path']);
        }
        $stmt = $mysqli->prepare('UPDATE messages SET message = ?, message_type = ?, edited_at = NOW() WHERE id = ?');
        $stmt->bind_param('ssi', $text, $type, $messageId);
        $stmt->execute();
        $stmt->close();
        gc_broadcast_update($mysqli, $messageId);
        return ['stored' => true, 'message_id' => $messageId];
    }

    /** Messaggi eliminati su Discord, dall'autore o da un moderatore: spariscono anche dal sito. */
    function dcb_delete(mysqli $mysqli, array $discordIds): int
    {
        $count = 0;
        foreach (array_slice($discordIds, 0, 100) as $discordId) {
            $messageId = dcb_linked_message($mysqli, (string)$discordId);
            if ($messageId <= 0) {
                continue;
            }
            $row = gc_row($mysqli, $messageId);
            if (empty($row['deleted_at'])) {
                // Un messaggio del sito può occuparne più d'uno su Discord:
                // tolto uno, gc_erase() mette in coda anche gli altri.
                $stmt = $mysqli->prepare('DELETE FROM discord_chat_links WHERE discord_message_id = ?');
                $gone = (string)$discordId;
                $stmt->bind_param('s', $gone);
                $stmt->execute();
                $stmt->close();
                gc_erase($mysqli, $row, null);
                $count++;
            }
        }
        return $count;
    }

    // ── Dal sito a Discord: la coda ────────────────────────────────────────

    function dcb_outbox_ready(mysqli $mysqli): bool
    {
        return dcb_ready($mysqli) && rt_has_table($mysqli, 'discord_chat_outbox');
    }

    function dcb_queued(mysqli $mysqli): int
    {
        if (!dcb_outbox_ready($mysqli)) {
            return 0;
        }
        $result = $mysqli->query("SELECT COUNT(*) FROM discord_chat_outbox WHERE status IN ('pending', 'sending')");
        return $result ? (int)$result->fetch_row()[0] : 0;
    }

    /** I messaggi Discord legati a uno del sito, dal primo. */
    function dcb_links(mysqli $mysqli, int $messageId): array
    {
        $stmt = $mysqli->prepare('SELECT discord_message_id AS id, channel_id, direction, via FROM discord_chat_links WHERE message_id = ? ORDER BY CAST(discord_message_id AS UNSIGNED) ASC');
        $stmt->bind_param('i', $messageId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    function dcb_add_job(mysqli $mysqli, string $op, ?int $messageId, ?array $payload): void
    {
        $json = $payload !== null ? json_encode($payload) : null;
        $stmt = $mysqli->prepare('INSERT INTO discord_chat_outbox (op, message_id, payload, next_attempt_at) VALUES (?, ?, ?, NOW())');
        $stmt->bind_param('sis', $op, $messageId, $json);
        $stmt->execute();
        $stmt->close();
        dcb_ring();
    }

    function dcb_enqueue(mysqli $mysqli, string $op, int $messageId, ?array $extra = null): void
    {
        $state = dcb_outbox_ready($mysqli) ? dcb_state($mysqli) : [];
        if (empty($state['channel_id'])) {
            return;
        }

        if ($op === 'create') {
            // In pausa non parte niente di nuovo, e non partirà dopo.
            if ((int)$state['paused'] === 0) {
                dcb_add_job($mysqli, 'create', $messageId, null);
            }
            return;
        }

        $links = dcb_links($mysqli, $messageId);
        if ($op === 'react') {
            if ($links && dcb_reactions_ready($mysqli)) {
                dcb_enqueue_reaction($mysqli, $messageId, $extra);
            }
            return;
        }
        if ($op === 'update') {
            // Non ancora pubblicato: quando toccherà a lui partirà col testo nuovo.
            if ($links) {
                dcb_add_job($mysqli, 'update', $messageId, null);
            }
            return;
        }

        // Eliminazione: gli id si segnano qui, perché i legami potrebbero
        // sparire prima che il bot arrivi. Se il messaggio è in corso di
        // pubblicazione i legami non ci sono ancora: li cerca il lavoro stesso.
        if ($links || dcb_has_create($mysqli, $messageId)) {
            dcb_add_job($mysqli, 'delete', $messageId, ['ids' => array_column($links, 'id')]);
        }
    }

    /** Un aggiornamento delle reazioni vale per tutte: se ce n'è già uno in attesa basta quello. */
    function dcb_enqueue_reaction(mysqli $mysqli, int $messageId, ?array $extra): void
    {
        $remove = null;
        if ($extra) {
            $userId = (int)$extra['user_id'];
            $stmt = $mysqli->prepare('SELECT ' . cripsum_linked_discord_sql() . ' FROM utenti WHERE id = ?');
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $discordId = $stmt->get_result()->fetch_row()[0] ?? null;
            $stmt->close();
            $remove = $discordId ? ['remove' => ['user_id' => (string)$discordId, 'emoji' => (string)$extra['emoji']]] : null;
        }
        if ($remove === null) {
            $stmt = $mysqli->prepare("SELECT 1 FROM discord_chat_outbox WHERE message_id = ? AND op = 'react' AND status = 'pending' LIMIT 1");
            $stmt->bind_param('i', $messageId);
            $stmt->execute();
            $waiting = $stmt->get_result()->fetch_row() !== null;
            $stmt->close();
            if ($waiting) {
                return;
            }
        }
        dcb_add_job($mysqli, 'react', $messageId, $remove);
    }

    function dcb_has_create(mysqli $mysqli, int $messageId): bool
    {
        $stmt = $mysqli->prepare("SELECT COUNT(*) FROM discord_chat_outbox WHERE message_id = ? AND op = 'create' AND status IN ('pending', 'sending')");
        $stmt->bind_param('i', $messageId);
        $stmt->execute();
        $count = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
        $stmt->close();
        return $count > 0;
    }

    /** Account in cancellazione: via da Discord le copie dei suoi messaggi scritti sul sito. */
    function dcb_enqueue_account(mysqli $mysqli, int $userId): void
    {
        if (!dcb_outbox_ready($mysqli) || empty(dcb_state($mysqli)['channel_id'])) {
            return;
        }
        $stmt = $mysqli->prepare("SELECT l.discord_message_id FROM discord_chat_links l INNER JOIN messages m ON m.id = l.message_id WHERE m.user_id = ? AND l.direction = 'out'");
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $ids = array_column($stmt->get_result()->fetch_all(MYSQLI_NUM), 0);
        $stmt->close();
        foreach (array_chunk($ids, 50) as $chunk) {
            dcb_add_job($mysqli, 'delete', null, ['ids' => $chunk]);
        }
    }

    /**
     * Il campanello: dopo la risposta al browser dice al bot che c'è posta.
     * Non porta niente con sé, quindi se si perde non si perde nulla.
     */
    function dcb_ring(): void
    {
        static $registered = false;
        if ($registered || !function_exists('curl_init')) {
            return;
        }
        $registered = true;
        register_shutdown_function(static function (): void {
            ignore_user_abort(true);
            if (function_exists('fastcgi_finish_request')) {
                @fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                @litespeed_finish_request();
            }
            if (session_status() === PHP_SESSION_ACTIVE) {
                @session_write_close();
            }
            try {
                require_once __DIR__ . '/bot_client.php';
                $path = '/v1/chat/wake';
                $body = '{}';
                $ch = curl_init(cripsum_bot_endpoint($path));
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_HTTPHEADER => cripsum_bot_headers([], $path, $body),
                    CURLOPT_POSTFIELDS => $body,
                    CURLOPT_CONNECTTIMEOUT => 2,
                    CURLOPT_TIMEOUT => 3,
                    CURLOPT_SSL_VERIFYPEER => true,
                ]);
                curl_exec($ch);
                curl_close($ch);
            } catch (Throwable $e) {
                error_log('[chat discord] campanello: ' . $e->getMessage());
            }
        });
    }

    // ── Dal sito a Discord: il ritiro ──────────────────────────────────────

    /** Chi ha scritto: il suo Discord se è collegato, e comunque nome e foto del sito. */
    function dcb_sender(mysqli $mysqli, int $userId): array
    {
        $stmt = $mysqli->prepare('SELECT username, ' . cripsum_linked_discord_sql() . ' AS discord_id, UNIX_TIMESTAMP(profile_updated_at) AS stamp FROM utenti WHERE id = ?');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        return [
            'username' => (string)($row['username'] ?? 'utente'),
            'discord_id' => $row['discord_id'] ?? null,
            // Con l'ora dell'ultima modifica Discord riscarica la foto quando cambia.
            'avatar' => '/api/chat/avatar/' . $userId . '-' . (int)($row['stamp'] ?? 0) . '.png',
        ];
    }

    /**
     * Le persone nominate con @ che hanno Discord collegato: username → ID.
     * Cinque al massimo, e mai chi ha bloccato o mutato chi scrive.
     */
    function dcb_mentions(mysqli $mysqli, int $senderId, array $names): array
    {
        $names = array_slice(array_values(array_unique($names)), 0, 5);
        if (!$names) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($names), '?'));
        $stmt = $mysqli->prepare('SELECT id, username, ' . cripsum_linked_discord_sql() . " AS discord_id FROM utenti WHERE username IN ($marks) AND isBannato = 0");
        $stmt->bind_param(str_repeat('s', count($names)), ...$names);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $hidden = array_flip(sc_hidden_ids($mysqli, $senderId));
        $out = [];
        foreach ($rows as $row) {
            $id = (int)$row['id'];
            if (!empty($row['discord_id']) && $id !== $senderId && !isset($hidden[$id]) && !dcb_has_muted($mysqli, $id, $senderId)) {
                $out[strtolower((string)$row['username'])] = (string)$row['discord_id'];
            }
        }
        return $out;
    }

    function dcb_has_muted(mysqli $mysqli, int $muterId, int $mutedId): bool
    {
        if (!rt_has_table($mysqli, 'chat_mutes')) {
            return false;
        }
        $stmt = $mysqli->prepare('SELECT 1 FROM chat_mutes WHERE muter_id = ? AND muted_id = ? LIMIT 1');
        $stmt->bind_param('ii', $muterId, $mutedId);
        $stmt->execute();
        $found = $stmt->get_result()->fetch_row() !== null;
        $stmt->close();
        return $found;
    }

    /** A chi si risponde: nome, anteprima e, se è su Discord, dove. */
    function dcb_reply(mysqli $mysqli, int $senderId, ?array $reply): ?array
    {
        if (!$reply) {
            return null;
        }
        $link = dcb_links($mysqli, (int)$reply['id'])[0] ?? null;
        $text = $reply['message_type'] === 'deleted' ? '' : trim((string)$reply['message']);
        if ($text === '') {
            // In italiano, come il resto di quello che il sito scrive nel canale.
            $kind = ['image' => 'Foto', 'video' => 'Video', 'audio' => 'Audio'][$reply['media_kind'] ?? ''] ?? 'File';
            $text = ['gif' => 'GIF', 'sticker' => 'Sticker', 'media' => $kind][$reply['message_type']] ?? '';
        }

        // Chi ha scritto su Discord riceve l'avviso, come con una risposta
        // normale. Gli altri si nominano e basta.
        $discordId = null;
        $authorId = (int)$reply['user_id'];
        if ($link && $link['direction'] === 'in') {
            if ($authorId < 0) {
                $guestId = -$authorId;
                $stmt = $mysqli->prepare('SELECT discord_id FROM discord_chat_guests WHERE id = ?');
                $stmt->bind_param('i', $guestId);
                $stmt->execute();
                $discordId = $stmt->get_result()->fetch_row()[0] ?? null;
                $stmt->close();
            } elseif ($authorId !== $senderId) {
                $discordId = dcb_mentions($mysqli, $senderId, [(string)$reply['username']])[strtolower((string)$reply['username'])] ?? null;
            }
        }
        return [
            'name' => (string)$reply['username'],
            'text' => cc_preview($text, 90),
            'discord_id' => $discordId,
            'message_id' => $link['id'] ?? null,
        ];
    }

    /** Tutto quello che serve al bot per pubblicare o riscrivere un messaggio. Null se non c'è più. */
    function dcb_outgoing(mysqli $mysqli, int $messageId): ?array
    {
        $message = gc_one($mysqli, $messageId);
        if (!$message || $message['is_deleted'] || $message['guest'] || $message['origin'] !== 'site') {
            return null;
        }
        $senderId = (int)$message['user_id'];
        return [
            'message_id' => $messageId,
            'author' => dcb_sender($mysqli, $senderId),
            'text' => (string)$message['message'],
            'mentions' => (object)dcb_mentions($mysqli, $senderId, $message['mentions']),
            'reply' => dcb_reply($mysqli, $senderId, $message['reply']),
            'reactions' => dcb_site_reactions($mysqli, $messageId),
            'gif' => $message['message_type'] === 'gif' ? (string)$message['media_url'] : null,
            'sticker' => $message['message_type'] === 'sticker'
                ? ['url' => (string)$message['media_url'], 'name' => (string)($message['media_title'] ?? 'Sticker')]
                : null,
            'files' => array_map(static fn($file) => [
                'path' => (string)$file['file_path'],
                'name' => (string)$file['file_name'],
                'size' => (int)$file['file_size'],
            ], $message['attachments']),
        ];
    }

    function dcb_close_job(mysqli $mysqli, int $jobId, string $status, ?string $error = null): void
    {
        $error = $error !== null ? mb_substr($error, 0, 250, 'UTF-8') : null;
        $stmt = $mysqli->prepare('UPDATE discord_chat_outbox SET status = ?, last_error = ?, done_at = NOW() WHERE id = ?');
        $stmt->bind_param('ssi', $status, $error, $jobId);
        $stmt->execute();
        $stmt->close();
    }

    /**
     * Il prossimo lavoro, o null. Sempre il più vecchio: finché non è chiuso
     * quelli dopo aspettano, così su Discord l'ordine è quello del sito.
     */
    function dcb_next_job(mysqli $mysqli): ?array
    {
        for ($i = 0; $i < 50; $i++) {
            $lease = DCB_LEASE;
            $old = DCB_CATCH_UP;
            $mysqli->begin_transaction();
            $job = $mysqli->query("
                SELECT id, op, message_id, payload, status, attempts, next_attempt_at <= NOW() AS due, created_at < NOW() - INTERVAL $old SECOND AS old
                FROM discord_chat_outbox WHERE status IN ('pending', 'sending') ORDER BY id ASC LIMIT 1 FOR UPDATE
            ")->fetch_assoc();
            if (!$job || (int)$job['due'] === 0) {
                $mysqli->commit();
                return null;
            }
            $jobId = (int)$job['id'];
            $mysqli->query("UPDATE discord_chat_outbox SET status = 'sending', attempts = attempts + 1, next_attempt_at = NOW() + INTERVAL $lease SECOND WHERE id = $jobId");
            $mysqli->commit();

            $messageId = $job['message_id'] !== null ? (int)$job['message_id'] : 0;
            if ((int)$job['attempts'] >= DCB_MAX_ATTEMPTS) {
                dcb_close_job($mysqli, $jobId, 'failed', 'troppi tentativi');
                continue;
            }

            if ($job['op'] === 'delete') {
                $ids = (array)(json_decode((string)$job['payload'], true)['ids'] ?? []);
                $ids = array_values(array_unique(array_merge($ids, array_column(dcb_links($mysqli, $messageId), 'id'))));
                if (!$ids) {
                    dcb_close_job($mysqli, $jobId, 'skipped');
                    continue;
                }
                return ['id' => $jobId, 'op' => 'delete', 'attempts' => (int)$job['attempts'], 'ids' => $ids];
            }

            if ($job['op'] === 'react') {
                $links = dcb_links($mysqli, $messageId);
                $payload = json_decode((string)$job['payload'], true);
                if (!$links || (int)$job['old'] === 1) {
                    dcb_close_job($mysqli, $jobId, 'skipped');
                    continue;
                }
                return ['id' => $jobId, 'op' => 'react', 'attempts' => (int)$job['attempts'],
                    'target' => ['id' => $links[0]['id'], 'via' => $links[0]['via']],
                    'reactions' => dcb_site_reactions($mysqli, $messageId),
                    'remove' => $payload['remove'] ?? null,
                    // Solo per i messaggi del sito: serve a riscrivere la riga dei numeri.
                    'message' => $links[0]['direction'] === 'out' ? dcb_outgoing($mysqli, $messageId) : null];
            }

            $out = (int)$job['old'] === 1 ? null : dcb_outgoing($mysqli, $messageId);
            $links = $out ? array_values(array_filter(dcb_links($mysqli, $messageId), static fn($l) => $l['direction'] === 'out')) : [];
            if (!$out || ($job['op'] === 'update' && !$links)) {
                dcb_close_job($mysqli, $jobId, 'skipped');
                continue;
            }
            return ['id' => $jobId, 'op' => (string)$job['op'], 'attempts' => (int)$job['attempts'], 'message' => $out,
                // Pubblicato a metà prima di una caduta: il bot riparte da qui.
                'sent' => array_map(static fn($l) => ['id' => $l['id'], 'via' => $l['via']], $links)];
        }
        return null;
    }

    /** Un pezzo pubblicato: si segna subito, così una caduta non lo fa ripetere. */
    function dcb_link_out(mysqli $mysqli, int $jobId, array $sent): void
    {
        $stmt = $mysqli->prepare('SELECT message_id FROM discord_chat_outbox WHERE id = ?');
        $stmt->bind_param('i', $jobId);
        $stmt->execute();
        $messageId = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
        $stmt->close();
        $channel = (string)(dcb_state($mysqli)['channel_id'] ?? '');
        foreach ($sent as $one) {
            $discordId = (string)($one['id'] ?? '');
            $via = ($one['via'] ?? '') === 'bot' ? 'bot' : 'webhook';
            if ($messageId <= 0 || !preg_match('/^\d{15,25}$/', $discordId)) {
                continue;
            }
            // Passa da `messages`: se nel frattempo l'account è sparito non resta un legame orfano.
            $stmt = $mysqli->prepare("INSERT IGNORE INTO discord_chat_links (discord_message_id, message_id, channel_id, direction, via) SELECT ?, id, ?, 'out', ? FROM messages WHERE id = ?");
            $stmt->bind_param('sssi', $discordId, $channel, $via, $messageId);
            $stmt->execute();
            $stmt->close();
        }
    }

    /**
     * Com'è andato un lavoro. `result`: done, partial (un pezzo di più), retry
     * (Discord non c'è: si riprova più tardi), failed (non andrà mai).
     */
    function dcb_job_result(mysqli $mysqli, array $result): void
    {
        $jobId = (int)($result['id'] ?? 0);
        if ($jobId <= 0) {
            return;
        }
        if (!empty($result['sent']) && is_array($result['sent'])) {
            dcb_link_out($mysqli, $jobId, $result['sent']);
        }
        $error = isset($result['error']) ? cc_clean_text(mb_scrub((string)$result['error'], 'UTF-8')) : null;
        switch ($result['result'] ?? '') {
            case 'done':
                dcb_close_job($mysqli, $jobId, 'done');
                break;
            case 'failed':
                dcb_close_job($mysqli, $jobId, 'failed', $error);
                break;
            case 'retry':
                $error = mb_substr((string)$error, 0, 250, 'UTF-8');
                // 10 s, 20 s, 40 s… fino a dieci minuti.
                $stmt = $mysqli->prepare("UPDATE discord_chat_outbox SET status = 'pending', last_error = ?, next_attempt_at = NOW() + INTERVAL LEAST(600, 5 * POW(2, attempts)) SECOND WHERE id = ?");
                $stmt->bind_param('si', $error, $jobId);
                $stmt->execute();
                $stmt->close();
                break;
            case 'partial':
                $lease = DCB_LEASE;
                $mysqli->query("UPDATE discord_chat_outbox SET next_attempt_at = NOW() + INTERVAL $lease SECOND WHERE id = $jobId");
                break;
        }
        if (random_int(1, 50) === 1) {
            $mysqli->query("DELETE FROM discord_chat_outbox WHERE status IN ('done', 'skipped', 'failed') AND created_at < NOW() - INTERVAL 14 DAY");
        }
    }

    // ── Reazioni ───────────────────────────────────────────────────────────

    /** Vero con migrations/2026_12_22_chat_reazioni.sql. */
    function dcb_reactions_ready(mysqli $mysqli): bool
    {
        return dcb_outbox_ready($mysqli) && rt_has_table($mysqli, 'discord_chat_guest_reactions') && rt_has_col($mysqli, 'chat_reactions', 'origin');
    }

    /** Le reazioni messe sul sito a un messaggio, con quante persone: quelle di Discord le ha già Discord. */
    function dcb_site_reactions(mysqli $mysqli, int $messageId): array
    {
        if (!dcb_reactions_ready($mysqli)) {
            return [];
        }
        $stmt = $mysqli->prepare("SELECT emoji, COUNT(*) AS total FROM chat_reactions WHERE message_id = ? AND origin = 'site' GROUP BY emoji ORDER BY MIN(id) ASC LIMIT 20");
        $stmt->bind_param('i', $messageId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return array_map(static fn($row) => ['emoji' => (string)$row['emoji'], 'count' => (int)$row['total']], $rows);
    }

    /**
     * Discord e il sito possono scrivere la stessa emoji con o senza il
     * carattere «variante» (U+FE0F): senza questo, due cuori uguali
     * comparirebbero come due reazioni diverse.
     */
    function dcb_same_emoji(mysqli $mysqli, int $messageId, string $emoji): string
    {
        $bare = str_replace("\u{FE0F}", '', $emoji);
        foreach (gc_reactions($mysqli, [$messageId])[$messageId] ?? [] as $reaction) {
            if (str_replace("\u{FE0F}", '', $reaction['emoji']) === $bare) {
                return $reaction['emoji'];
            }
        }
        return $emoji;
    }

    function dcb_reaction(mysqli $mysqli, string $discordMessageId, array $user, string $emoji, bool $add): array
    {
        $messageId = dcb_linked_message($mysqli, $discordMessageId);
        if ($messageId <= 0) {
            return ['stored' => false, 'reason' => 'unknown'];
        }
        if (!empty(gc_row($mysqli, $messageId)['deleted_at'])) {
            return ['stored' => false, 'reason' => 'closed'];
        }
        // Un'emoji del server che il sito non ha non si può mostrare.
        if (!cc_valid_reaction($mysqli, $emoji, rt_col_len($mysqli, 'chat_reactions', 'emoji') ?: 50)) {
            return ['stored' => false, 'reason' => 'emoji'];
        }
        $emoji = dcb_same_emoji($mysqli, $messageId, $emoji);

        $linked = dcb_linked_user($mysqli, (string)$user['id']);
        if ($add) {
            $who = dcb_author($mysqli, $user);
            if ($who['refused'] !== null) {
                return ['stored' => false, 'reason' => $who['refused']];
            }
        } else {
            // Togliendo, Discord dice solo l'id: niente ospiti nuovi per questo.
            $guest = null;
            if (!$linked) {
                $discordId = (string)$user['id'];
                $stmt = $mysqli->prepare('SELECT id FROM discord_chat_guests WHERE discord_id = ?');
                $stmt->bind_param('s', $discordId);
                $stmt->execute();
                $guest = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
                $stmt->close();
            }
            $who = ['user_id' => $linked ? (int)$linked['id'] : null, 'guest_id' => $guest];
        }

        [$table, $column, $id] = $who['user_id'] !== null
            ? ['chat_reactions', 'user_id', $who['user_id']]
            : ['discord_chat_guest_reactions', 'discord_guest_id', (int)$who['guest_id']];
        if ($add) {
            $origin = $table === 'chat_reactions' ? ", 'discord'" : '';
            $originColumn = $table === 'chat_reactions' ? ', origin' : '';
            $stmt = $mysqli->prepare("INSERT IGNORE INTO $table (message_id, $column, emoji, created_at$originColumn) VALUES (?, ?, ?, NOW()$origin)");
        } else {
            $stmt = $mysqli->prepare("DELETE FROM $table WHERE message_id = ? AND $column = ? AND emoji = ?");
        }
        $stmt->bind_param('iis', $messageId, $id, $emoji);
        $stmt->execute();
        $changed = $stmt->affected_rows > 0;
        $stmt->close();
        if ($changed) {
            gc_broadcast_update($mysqli, $messageId);
        }
        return ['stored' => true, 'changed' => $changed];
    }

    /** Un moderatore ha tolto tutte le reazioni su Discord, o tutte quelle di un'emoji. Quelle messe sul sito restano. */
    function dcb_clear_reactions(mysqli $mysqli, string $discordMessageId, string $emoji): bool
    {
        $messageId = dcb_linked_message($mysqli, $discordMessageId);
        if ($messageId <= 0) {
            return false;
        }
        $emoji = $emoji !== '' ? dcb_same_emoji($mysqli, $messageId, $emoji) : '';
        foreach (["chat_reactions WHERE origin = 'discord' AND", 'discord_chat_guest_reactions WHERE'] as $from) {
            $stmt = $mysqli->prepare("DELETE FROM $from message_id = ? AND (? = '' OR emoji = ?)");
            $stmt->bind_param('iss', $messageId, $emoji, $emoji);
            $stmt->execute();
            $stmt->close();
        }
        gc_broadcast_update($mysqli, $messageId);
        return true;
    }
}
