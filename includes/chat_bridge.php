<?php
/**
 * Chat globale ↔ Discord: il lato del sito.
 *
 * Il Presence Bot ascolta un canale solo, quello del suo .env
 * (DISCORD_GLOBAL_CHAT_CHANNEL_ID, nel server di casa), e passa qui quello che
 * vede: messaggi nuovi, modifiche, eliminazioni. Il bot dice soltanto «questo
 * ID Discord ha scritto questo»: chi sia sul sito, se sia bannato o mutato e
 * cosa possa scrivere lo decide questo file, leggendo il database.
 *
 * Ogni funzione si può chiamare due volte con gli stessi dati senza danni: il
 * bot ritenta quando la rete cade, e l'id del messaggio Discord è unico.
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
        return ['paused' => !empty($state['paused']), 'last_discord_id' => $cursor];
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
                gc_erase($mysqli, $row, null);
                $count++;
            }
        }
        return $count;
    }
}
