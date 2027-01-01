<?php
/**
 * Chat globale — la parte che usa il database.
 *
 * Ogni scrittura (invio, modifica, eliminazione, reazione) finisce nel
 * database e, in forma neutra, nel timbro della chat globale: da lì la
 * leggono tutti i browser collegati senza altre query. La forma «per
 * utente» la costruisce gc_view() in includes/chat_global_view.php.
 */

require_once __DIR__ . '/chat_global_view.php';
require_once __DIR__ . '/social_core.php';
require_once __DIR__ . '/chat_core.php';
require_once __DIR__ . '/cosmetics/public.php';

if (!defined('GC_NEW_ACCOUNT_SECONDS')) {
    define('GC_NEW_ACCOUNT_SECONDS', 600);   // account più giovani di così: limiti più stretti
    define('GC_NEW_ACCOUNT_WAIT', 15);
    define('GC_MAX_LINKS', 3);
    define('GC_SLOW_MAX', 120);
    define('GC_MEDIA_PER_MINUTE', 5);        // messaggi con file al minuto, a persona (lo staff è escluso)
}

if (!function_exists('gc_fetch')) {

    /**
     * Vero se la chat globale può ospitare chi scrive da Discord
     * (migrations/2026_12_21_chat_discord.sql).
     */
    function gc_guests_ready(mysqli $mysqli): bool
    {
        return rt_has_table($mysqli, 'discord_chat_guests') && rt_has_col($mysqli, 'messages', 'discord_guest_id');
    }

    /**
     * Le colonne di un messaggio. Un ospite Discord esce con `user_id`
     * negativo (-id dell'ospite): chi confronta gli id non lo confonde con un
     * utente, e chi lo nasconde o lo raggruppa funziona senza saperlo.
     */
    function gc_select(mysqli $mysqli): string
    {
        if (gc_guests_ready($mysqli)) {
            return '
                SELECT m.id, COALESCE(m.user_id, -m.discord_guest_id) AS user_id, m.message, m.message_type,
                       m.media_url, m.media_preview_url, m.media_title,
                       m.reply_to, m.created_at, UNIX_TIMESTAMP(m.created_at) AS ts, m.edited_at, m.deleted_at, m.origin,
                       COALESCE(u.username, g.display_name) AS username, COALESCE(u.display_name, g.display_name) AS display_name,
                       u.ruolo, u.is_premium, g.discord_id AS guest_discord_id, g.avatar_hash AS guest_avatar,
                       rm.id AS reply_id, COALESCE(rm.user_id, -rm.discord_guest_id) AS reply_user_id, rm.message AS reply_message,
                       rm.message_type AS reply_type, rm.deleted_at AS reply_deleted,
                       COALESCE(ru.username, rg.display_name) AS reply_username
                FROM messages m
                LEFT JOIN utenti u ON u.id = m.user_id
                LEFT JOIN discord_chat_guests g ON g.id = m.discord_guest_id
                LEFT JOIN messages rm ON rm.id = m.reply_to
                LEFT JOIN utenti ru ON ru.id = rm.user_id
                LEFT JOIN discord_chat_guests rg ON rg.id = rm.discord_guest_id
            ';
        }
        return '
            SELECT m.id, m.user_id, m.message, m.message_type, m.media_url, m.media_preview_url, m.media_title,
                   m.reply_to, m.created_at, UNIX_TIMESTAMP(m.created_at) AS ts, m.edited_at, m.deleted_at,
                   u.username, u.display_name, u.ruolo, u.is_premium,
                   rm.id AS reply_id, rm.user_id AS reply_user_id, rm.message AS reply_message,
                   rm.message_type AS reply_type, rm.deleted_at AS reply_deleted, ru.username AS reply_username
            FROM messages m
            INNER JOIN utenti u ON u.id = m.user_id
            LEFT JOIN messages rm ON rm.id = m.reply_to
            LEFT JOIN utenti ru ON ru.id = rm.user_id
        ';
    }

    /**
     * La foto Discord di un ospite, dal CDN di Discord. L'indirizzo si
     * costruisce qui da id e impronta già controllati, mai da un testo
     * arrivato da fuori.
     */
    function gc_guest_avatar(string $discordId, ?string $hash): string
    {
        if (!preg_match('/^\d{15,25}$/', $discordId)) {
            return '/img/abdul.jpg';
        }
        if ($hash !== null && preg_match('/^(a_)?[a-f0-9]{16,64}$/', $hash)) {
            return "https://cdn.discordapp.com/avatars/$discordId/$hash.webp?size=128";
        }
        // Senza foto Discord ne dà una delle sue sei, scelta dall'id.
        return 'https://cdn.discordapp.com/embed/avatars/' . (((int)$discordId >> 22) % 6) . '.png';
    }

    /** Badge del profilo mostrato accanto al nome, per più utenti insieme. */
    function gc_badges(mysqli $mysqli, array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if (!$userIds || !rt_has_table($mysqli, 'utenti_profile_badges') || !rt_has_table($mysqli, 'achievement')) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($userIds), '?'));
        $stmt = $mysqli->prepare("
            SELECT b.utente_id, a.nome, a.img_url
            FROM utenti_profile_badges b
            INNER JOIN achievement a ON a.id = b.achievement_id
            WHERE b.is_visible = 1 AND b.utente_id IN ($marks)
            ORDER BY b.sort_order ASC, b.id ASC
        ");
        $stmt->bind_param(str_repeat('i', count($userIds)), ...$userIds);
        $stmt->execute();
        $result = $stmt->get_result();
        $badges = [];
        while ($row = $result->fetch_assoc()) {
            $id = (int)$row['utente_id'];
            if (!isset($badges[$id])) {
                $badges[$id] = [
                    'name' => (string)$row['nome'],
                    'image' => !empty($row['img_url']) ? '/img/' . ltrim((string)$row['img_url'], '/') : null,
                ];
            }
        }
        $stmt->close();
        return $badges;
    }

    function gc_reactions(mysqli $mysqli, array $messageIds): array
    {
        $messageIds = array_values(array_unique(array_filter(array_map('intval', $messageIds))));
        if (!$messageIds || !rt_has_table($mysqli, 'chat_reactions')) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($messageIds), '?'));
        $stmt = $mysqli->prepare("SELECT message_id, emoji, user_id FROM chat_reactions WHERE message_id IN ($marks) ORDER BY id ASC");
        $stmt->bind_param(str_repeat('i', count($messageIds)), ...$messageIds);
        $stmt->execute();
        $result = $stmt->get_result();
        $map = [];
        while ($row = $result->fetch_assoc()) {
            $map[(int)$row['message_id']][(string)$row['emoji']][] = (int)$row['user_id'];
        }
        $stmt->close();

        // Quelle di chi reagisce da Discord senza account collegato, con l'id
        // negativo degli ospiti: si sommano alle altre.
        if (rt_has_table($mysqli, 'discord_chat_guest_reactions')) {
            $stmt = $mysqli->prepare("SELECT message_id, emoji, -discord_guest_id AS user_id FROM discord_chat_guest_reactions WHERE message_id IN ($marks) ORDER BY id ASC");
            $stmt->bind_param(str_repeat('i', count($messageIds)), ...$messageIds);
            $stmt->execute();
            foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
                $map[(int)$row['message_id']][(string)$row['emoji']][] = (int)$row['user_id'];
            }
            $stmt->close();
        }

        $out = [];
        foreach ($map as $messageId => $byEmoji) {
            foreach ($byEmoji as $emoji => $users) {
                $out[$messageId][] = ['emoji' => (string)$emoji, 'count' => count($users), 'users' => array_slice($users, 0, 400)];
            }
        }
        return $out;
    }

    /**
     * Mette in coda per Discord quello che è appena successo a un messaggio
     * (create, update, delete, react). La coda sta in includes/chat_bridge.php; se
     * non c'è un canale collegato non succede niente. Un errore qui non deve
     * mai far fallire la chat del sito.
     */
    function gc_to_discord(mysqli $mysqli, string $op, int $messageId, ?array $extra = null): void
    {
        if (!gc_guests_ready($mysqli)) {
            return;
        }
        try {
            require_once __DIR__ . '/chat_bridge.php';
            dcb_enqueue($mysqli, $op, $messageId, $extra);
        } catch (Throwable $e) {
            error_log('[chat discord] coda: ' . $e->getMessage());
        }
    }

    // ── File dei messaggi ──────────────────────────────────────────────────

    /** Vero se la chat globale può tenere file (migrations/2026_12_20_chat_media.sql). */
    function gc_media_ready(mysqli $mysqli): bool
    {
        return rt_has_table($mysqli, 'global_message_attachments');
    }

    /** I file di più messaggi insieme, nell'ordine in cui sono stati mandati. */
    function gc_attachments(mysqli $mysqli, array $messageIds): array
    {
        $messageIds = array_values(array_unique(array_filter(array_map('intval', $messageIds))));
        if (!$messageIds || !gc_media_ready($mysqli)) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($messageIds), '?'));
        $stmt = $mysqli->prepare("SELECT message_id, file_name, file_path, file_size, file_mime, file_type, is_spoiler FROM global_message_attachments WHERE message_id IN ($marks) ORDER BY message_id ASC, sort_order ASC, id ASC");
        $stmt->bind_param(str_repeat('i', count($messageIds)), ...$messageIds);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $map = [];
        foreach ($rows as $row) {
            // Stesso controllo degli allegati dei gruppi: si mostra solo un
            // percorso che ha la forma di quelli scritti dal sito.
            foreach (cc_clean_attachments([$row]) as $file) {
                $map[(int)$row['message_id']][] = $file + ['spoiler' => (int)$row['is_spoiler'] === 1];
            }
        }
        return $map;
    }

    /** «Foto», «Video»… al posto del testo, dove un messaggio si cita in una riga. */
    function gc_media_label(?string $kind): string
    {
        switch ($kind) {
            case 'image':
                return rt_t('Foto', 'Photo');
            case 'video':
                return 'Video';
            case 'audio':
                return 'Audio';
            default:
                return 'File';
        }
    }

    /** Salva i file di un messaggio appena scritto. Va chiamata dentro la sua transazione. */
    function gc_attach(mysqli $mysqli, int $messageId, array $files): void
    {
        $stmt = $mysqli->prepare('INSERT INTO global_message_attachments (message_id, file_name, file_path, file_size, file_mime, file_type, is_spoiler, source_id, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach (array_values($files) as $order => $file) {
            // Solo i file che arrivano da Discord hanno questi due.
            $spoiler = (int)($file['is_spoiler'] ?? 0);
            $source = $file['source_id'] ?? null;
            $stmt->bind_param('ississisi', $messageId, $file['file_name'], $file['file_path'], $file['file_size'], $file['file_mime'], $file['file_type'], $spoiler, $source, $order);
            $stmt->execute();
        }
        $stmt->close();
    }

    /** Toglie i file di un messaggio: prima le righe, poi i file dal disco. */
    function gc_detach(mysqli $mysqli, int $messageId): void
    {
        $files = gc_attachments($mysqli, [$messageId])[$messageId] ?? [];
        if (!$files) {
            return;
        }
        $stmt = $mysqli->prepare('DELETE FROM global_message_attachments WHERE message_id = ?');
        $stmt->bind_param('i', $messageId);
        $stmt->execute();
        $stmt->close();
        foreach ($files as $file) {
            cc_delete_upload($file['file_path']);
        }
    }

    /** Dalle righe del database alla forma neutra, uguale per chiunque la legga. */
    function gc_neutral(mysqli $mysqli, array $rows): array
    {
        if (!$rows) {
            return [];
        }
        // I file servono per i messaggi e, di quelli citati, per dire che cos'erano.
        $withMedia = [];
        foreach ($rows as $row) {
            if (($row['message_type'] ?? '') === 'media' && empty($row['deleted_at'])) {
                $withMedia[] = (int)$row['id'];
            }
            if (($row['reply_type'] ?? '') === 'media' && empty($row['reply_deleted'])) {
                $withMedia[] = (int)$row['reply_id'];
            }
        }
        $attachments = gc_attachments($mysqli, $withMedia);
        $badges = gc_badges($mysqli, array_filter(array_map(static fn($r) => (int)$r['user_id'], $rows), static fn($id) => $id > 0));
        $reactions = gc_reactions($mysqli, array_map(static fn($r) => (int)$r['id'], $rows));
        // Shop Godos: il look di chi scrive (cornice, nome, titolo, badge, effetto chat). Solo per chi ne ha uno.
        // anche chi e' citato nelle risposte: la citazione porta lo stile del suo nome
        $cosm = cosm_public_renders($mysqli, array_values(array_filter(array_merge(array_map(static fn($r) => (int)$r['user_id'], $rows), array_map(static fn($r) => (int)($r['reply_user_id'] ?? 0), $rows)), static fn($id) => $id > 0)), COSM_KEYS_CHAT);

        $out = [];
        foreach ($rows as $row) {
            $id = (int)$row['id'];
            $userId = (int)$row['user_id'];
            $guest = $userId < 0;
            $deleted = !empty($row['deleted_at']);
            $role = (string)($row['ruolo'] ?? 'utente');
            $type = (string)($row['message_type'] ?? 'text');
            $type = in_array($type, ['text', 'gif', 'sticker', 'media'], true) ? $type : 'text';
            $text = $deleted ? '' : (string)$row['message'];

            $reply = null;
            if (!$deleted && !empty($row['reply_id'])) {
                $replyDeleted = !empty($row['reply_deleted']);
                $reply = [
                    'id' => (int)$row['reply_id'],
                    'user_id' => (int)$row['reply_user_id'],
                    'username' => (string)($row['reply_username'] ?? 'utente'),
                    'message' => $replyDeleted ? '' : cc_preview(cc_hide_spoilers($row['reply_message']), 110),
                    'message_type' => $replyDeleted ? 'deleted' : (string)($row['reply_type'] ?? 'text'),
                    'media_kind' => $attachments[(int)$row['reply_id']][0]['file_type'] ?? null,
                    'guest' => (int)$row['reply_user_id'] < 0,
                ] + (isset($cosm[(int)$row['reply_user_id']]['n']) ? ['cosm' => ['n' => $cosm[(int)$row['reply_user_id']]['n']]] : []);
            }

            $out[] = [
                'id' => $id,
                'user_id' => $userId,
                'username' => (string)$row['username'],
                'display_name' => (string)(($row['display_name'] ?? '') ?: $row['username']),
                'is_premium' => (int)($row['is_premium'] ?? 0) === 1,
                'profile_url' => $guest ? null : '/u/' . rawurlencode((string)$row['username']),
                'avatar_url' => $guest
                    ? gc_guest_avatar((string)$row['guest_discord_id'], $row['guest_avatar'] ?? null)
                    : '/includes/get_pfp.php?id=' . $userId,
                'guest' => $guest,
                'origin' => ($row['origin'] ?? 'site') === 'discord' ? 'discord' : 'site',
                'role' => $role,
                'role_badge' => $role === 'owner' ? ['label' => 'Owner', 'class' => 'owner'] : ($role === 'admin' ? ['label' => 'Admin', 'class' => 'admin'] : null),
                'badge' => $badges[$userId] ?? null,
                'message_type' => $deleted ? 'text' : $type,
                'message' => $text,
                'media_url' => $deleted ? null : ($row['media_url'] ?? null),
                'media_preview_url' => $deleted ? null : ($row['media_preview_url'] ?? null),
                'media_title' => $deleted ? null : ($row['media_title'] ?? null),
                'attachments' => $deleted ? [] : ($attachments[$id] ?? []),
                'created_at' => (string)$row['created_at'],
                'ts' => (int)$row['ts'],
                'edited_at' => $deleted ? null : ($row['edited_at'] ?? null),
                'is_deleted' => $deleted,
                'reactions' => $deleted ? [] : ($reactions[$id] ?? []),
                'reply' => $reply,
                'mentions' => $deleted ? [] : gc_mentions($text),
            ] + (isset($cosm[$userId]) ? ['cosm' => $cosm[$userId]] : []);
        }
        return $out;
    }

    /**
     * Messaggi della chat globale in forma neutra.
     * Opzioni: after, before, around, ids, search, limit.
     */
    function gc_fetch(mysqli $mysqli, array $options = []): array
    {
        $limit = max(1, min(80, (int)($options['limit'] ?? MESSAGES_PER_PAGE)));

        $run = static function (string $where, string $types, array $params, string $order, int $take) use ($mysqli): array {
            $stmt = $mysqli->prepare(gc_select($mysqli) . ($where !== '' ? " WHERE $where" : '') . " ORDER BY m.id $order LIMIT ?");
            $all = array_merge($params, [$take]);
            $stmt->bind_param($types . 'i', ...$all);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            return $rows;
        };

        if (!empty($options['ids'])) {
            $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array)$options['ids'])))), 0, 80);
            if (!$ids) {
                return [];
            }
            $marks = implode(',', array_fill(0, count($ids), '?'));
            return gc_neutral($mysqli, $run("m.id IN ($marks)", str_repeat('i', count($ids)), $ids, 'ASC', count($ids)));
        }

        if (!empty($options['around'])) {
            $around = (int)$options['around'];
            $half = (int)ceil($limit / 2);
            $older = array_reverse($run('m.id <= ?', 'i', [$around], 'DESC', $half));
            $newer = $run('m.id > ?', 'i', [$around], 'ASC', $half);
            return gc_neutral($mysqli, array_merge($older, $newer));
        }

        $where = [];
        $types = '';
        $params = [];
        $search = trim((string)($options['search'] ?? ''));
        if ($search !== '') {
            $search = mb_substr($search, 0, (int)CHAT_MAX_SEARCH_LENGTH, 'UTF-8');
            $like = '%' . addcslashes($search, '\\%_') . '%';
            $name = gc_guests_ready($mysqli) ? 'COALESCE(u.username, g.display_name)' : 'u.username';
            $where[] = "m.deleted_at IS NULL AND (m.message LIKE ? OR m.media_title LIKE ? OR $name LIKE ?)";
            $types .= 'sss';
            array_push($params, $like, $like, $like);
        }

        if (!empty($options['after'])) {
            $where[] = 'm.id > ?';
            $types .= 'i';
            $params[] = (int)$options['after'];
            return gc_neutral($mysqli, $run(implode(' AND ', $where), $types, $params, 'ASC', $limit));
        }

        if (!empty($options['before'])) {
            $where[] = 'm.id < ?';
            $types .= 'i';
            $params[] = (int)$options['before'];
        }
        return gc_neutral($mysqli, array_reverse($run(implode(' AND ', $where), $types, $params, 'DESC', $limit)));
    }

    function gc_one(mysqli $mysqli, int $messageId): ?array
    {
        return gc_fetch($mysqli, ['ids' => [$messageId]])[0] ?? null;
    }

    /** Messaggi neutri → visti da un utente, tolti quelli di chi ha nascosto. */
    function gc_views(array $messages, array $user, array $hidden): array
    {
        $hiddenMap = array_flip($hidden);
        $out = [];
        foreach ($messages as $message) {
            if (isset($hiddenMap[(int)$message['user_id']])) {
                continue;
            }
            if (!empty($message['reply']) && isset($hiddenMap[(int)$message['reply']['user_id']])) {
                $message['reply']['message'] = '';
                $message['reply']['message_type'] = 'deleted';
            }
            $out[] = gc_view($message, (int)$user['id'], (string)$user['ruolo'], (string)$user['username']);
        }
        return $out;
    }

    /** Utenti nascosti a chi guarda (bloccati e mutati), dal timbro se è recente. */
    function gc_hidden(mysqli $mysqli, int $userId): array
    {
        $stamp = rt_read('u:' . $userId);
        if (isset($stamp['hidden']) && (time() - (int)($stamp['hidden_at'] ?? 0)) < 600) {
            return array_map('intval', $stamp['hidden']);
        }
        return sc_refresh_hidden($mysqli, $userId);
    }

    // ── Filtro parole ──────────────────────────────────────────────────────

    function gc_words(mysqli $mysqli): array
    {
        $cached = rt_read('words');
        if (!empty($cached['at']) && (time() - (int)$cached['at']) < 600 && isset($cached['list'])) {
            return $cached['list'];
        }

        $words = json_decode((string)CHAT_BANNED_WORDS, true);
        $words = is_array($words) ? $words : [];
        if (rt_has_table($mysqli, 'chat_word_filters')) {
            $result = $mysqli->query('SELECT word FROM chat_word_filters WHERE is_active = 1');
            while ($result && ($row = $result->fetch_row())) {
                $words[] = (string)$row[0];
            }
        }
        $words = array_values(array_unique(array_filter(array_map(static fn($w) => mb_strtolower(trim((string)$w), 'UTF-8'), $words))));
        rt_update('words', static fn() => ['at' => time(), 'list' => $words]);
        return $words;
    }

    function gc_has_bad_word(mysqli $mysqli, string $text): bool
    {
        if ($text === '') {
            return false;
        }
        $haystack = mb_strtolower($text, 'UTF-8');
        foreach (gc_words($mysqli) as $word) {
            if ($word !== '' && mb_strpos($haystack, $word, 0, 'UTF-8') !== false) {
                return true;
            }
        }
        return false;
    }

    // ── Invio ──────────────────────────────────────────────────────────────

    function gc_settings(): array
    {
        $settings = rt_read('g')['settings'] ?? [];
        return [
            'slow' => max(0, min(GC_SLOW_MAX, (int)($settings['slow'] ?? (int)MESSAGE_TIMEOUT))),
            'media' => !isset($settings['media']) || (bool)$settings['media'],
            'voice' => !isset($settings['voice']) || (bool)$settings['voice'],
            'video' => !empty($settings['video']), // webcam e schermo nella voce globale: spenti finché lo staff non li accende
            'pinned' => $settings['pinned'] ?? null,
        ];
    }

    /**
     * Le impostazioni dello staff stanno nel timbro, dove si leggono senza
     * database, e nel database, dove restano. Se il timbro è stato ricreato
     * si riprendono da lì: un interruttore spento non deve riaccendersi da sé.
     */
    function gc_restore_settings(mysqli $mysqli): void
    {
        $settings = rt_read('g')['settings'] ?? [];
        if ((isset($settings['slow']) && isset($settings['media']) && isset($settings['voice']) && isset($settings['video'])) || !rt_has_table($mysqli, 'chat_global_settings')) {
            return;
        }
        $saved = [];
        $result = $mysqli->query('SELECT setting_key, setting_value FROM chat_global_settings');
        while ($result && ($row = $result->fetch_row())) {
            $saved[(string)$row[0]] = (string)$row[1];
        }
        rt_push_global(null, static function (array $data) use ($saved): array {
            $data['settings']['slow'] = (int)($data['settings']['slow'] ?? $saved['slow'] ?? (int)MESSAGE_TIMEOUT);
            $data['settings']['media'] = (int)($data['settings']['media'] ?? $saved['media'] ?? 1);
            $data['settings']['voice'] = (int)($data['settings']['voice'] ?? $saved['voice'] ?? 1);
            $data['settings']['video'] = (int)($data['settings']['video'] ?? $saved['video'] ?? 0);
            return $data;
        });
    }

    function gc_save_setting(mysqli $mysqli, string $key, string $value, int $adminId): void
    {
        if (!rt_has_table($mysqli, 'chat_global_settings')) {
            return;
        }
        $stmt = $mysqli->prepare('INSERT INTO chat_global_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)');
        $stmt->bind_param('ssi', $key, $value, $adminId);
        $stmt->execute();
        $stmt->close();
    }

    /** Accende o spegne l'invio di file nella chat globale. */
    function gc_set_media(mysqli $mysqli, int $adminId, bool $on): void
    {
        gc_save_setting($mysqli, 'media', $on ? '1' : '0', $adminId);
        rt_push_global(null, static function (array $data) use ($on): array {
            $data['settings']['media'] = $on ? 1 : 0;
            return $data;
        });
    }

    /** Controlli che valgono per ogni testo che entra nella chat globale. */
    function gc_check_text(mysqli $mysqli, string $text, bool $allowEmpty, ?int $max = null): string
    {
        $text = cc_validate_text($text, $allowEmpty, $max ?? (int)MAX_MESSAGE_LENGTH);
        if ($text !== '' && preg_match('/(.)\1{24,}/u', $text)) {
            throw new ChatError(rt_t('Messaggio troppo ripetitivo.', 'Message too repetitive.'), 422);
        }
        if (preg_match_all('#https?://#i', $text) > GC_MAX_LINKS) {
            throw new ChatError(rt_t('Troppi link in un solo messaggio.', 'Too many links in one message.'), 422);
        }
        if (gc_has_bad_word($mysqli, $text)) {
            throw new ChatError(rt_t('Messaggio bloccato dal filtro.', 'Message blocked by the filter.'), 422);
        }
        return $text;
    }

    function gc_ensure_sticker_type(mysqli $mysqli): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;
        try {
            $res = $mysqli->query("SHOW COLUMNS FROM `messages` LIKE 'message_type'");
            if ($res && ($col = $res->fetch_assoc())) {
                $colType = strtolower((string)($col['Type'] ?? ''));
                if (str_starts_with($colType, 'enum(') && !str_contains($colType, "'sticker'")) {
                    @$mysqli->query("ALTER TABLE `messages` MODIFY COLUMN `message_type` ENUM('text', 'gif', 'sticker') NOT NULL DEFAULT 'text'");
                }
                $res->free();
            }
        } catch (Throwable $e) {
            error_log('[chat globale] enum sticker: ' . $e->getMessage());
        }
    }

    /**
     * Il messaggio già salvato con questo codice, se c'è.
     *
     * Il browser manda un codice unico per ogni invio. Se arriva due volte
     * (rete caduta, nuovo tentativo) il messaggio c'è già: lo si restituisce
     * così com'è, senza farlo passare dai limiti di ritmo.
     */
    function gc_already_sent(mysqli $mysqli, int $userId, array $input): ?array
    {
        $nonce = trim((string)($input['client_nonce'] ?? ''));
        if (!preg_match('/^[a-zA-Z0-9._:-]{8,90}$/', $nonce)) {
            return null;
        }
        $stmt = $mysqli->prepare('SELECT id FROM messages WHERE client_nonce = ? AND user_id = ? LIMIT 1');
        $stmt->bind_param('si', $nonce, $userId);
        $stmt->execute();
        $existingId = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
        $stmt->close();
        return $existingId > 0 ? gc_one($mysqli, $existingId) : null;
    }

    /** Chi è mutato dallo staff legge ma non scrive, e non modifica quello che ha già scritto. */
    function gc_check_muted(array $user): void
    {
        $until = !empty($user['chat_timeout_until']) ? (int)strtotime((string)$user['chat_timeout_until']) : 0;
        if ($until <= time()) {
            return;
        }
        $left = gc_duration_label($until - time());
        throw new ChatError(rt_t(
            "Sei mutato nella chat globale. Potrai scrivere di nuovo tra $left.",
            "You are muted in the global chat. You can write again in $left."
        ), 403);
    }

    /** «5 min», «3 h», «2 giorni»: arrotondato per eccesso, mai «0 min». */
    function gc_duration_label(int $seconds): string
    {
        if ($seconds < 3600) {
            return max(1, (int)ceil($seconds / 60)) . ' min';
        }
        if ($seconds < 2 * 86400) {
            return (int)ceil($seconds / 3600) . ' h';
        }
        return (int)ceil($seconds / 86400) . rt_t(' giorni', ' days');
    }

    /** Vero se l'account ha meno di dieci minuti: niente link e niente file. */
    function gc_is_new_account(mysqli $mysqli, int $userId): bool
    {
        if (!rt_has_col($mysqli, 'utenti', 'data_creazione')) {
            return false;
        }
        $stmt = $mysqli->prepare('SELECT TIMESTAMPDIFF(SECOND, data_creazione, NOW()) FROM utenti WHERE id = ?');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $age = $stmt->get_result()->fetch_row()[0] ?? null;
        $stmt->close();
        return $age !== null && (int)$age < GC_NEW_ACCOUNT_SECONDS;
    }

    /**
     * Può mandare file adesso? Si chiede prima di scrivere qualsiasi cosa sul
     * disco: un invio rifiutato non deve costare un caricamento.
     */
    function gc_check_media(mysqli $mysqli, array $user): void
    {
        if (!gc_media_ready($mysqli)) {
            throw new ChatError(rt_t('I file nella chat globale non sono ancora disponibili.', 'Files are not available in the global chat yet.'), 503);
        }
        gc_check_muted($user);
        if (!empty($user['is_mod'])) {
            return;
        }
        gc_restore_settings($mysqli);
        if (!gc_settings()['media']) {
            throw new ChatError(rt_t('Lo staff ha spento i file nella chat globale.', 'The staff turned files off in the global chat.'), 403);
        }
        $userId = (int)$user['id'];
        if (gc_is_new_account($mysqli, $userId)) {
            throw new ChatError(rt_t('Gli account appena creati non possono ancora mandare file.', 'Brand-new accounts cannot send files yet.'), 403);
        }
        $stmt = $mysqli->prepare("SELECT COUNT(*) FROM messages WHERE user_id = ? AND message_type = 'media' AND created_at > NOW() - INTERVAL 1 MINUTE");
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $recent = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
        $stmt->close();
        if ($recent >= GC_MEDIA_PER_MINUTE) {
            throw new ChatError(rt_t('Stai mandando troppi file. Aspetta un attimo.', 'You are sending too many files. Wait a moment.'), 429);
        }
    }

    /** Ritmo: modalità lenta per tutti, più stretta per gli account appena nati. Lo staff è escluso. */
    function gc_check_pace(mysqli $mysqli, array $user, string $text): void
    {
        if (!empty($user['is_mod'])) {
            return;
        }
        $userId = (int)$user['id'];
        $stmt = $mysqli->prepare('SELECT message, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age FROM messages WHERE user_id = ? ORDER BY id DESC LIMIT 1');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $last = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $wait = gc_settings()['slow'];
        if (gc_is_new_account($mysqli, $userId)) {
            $wait = max($wait, GC_NEW_ACCOUNT_WAIT);
            if (preg_match('#https?://#i', $text)) {
                throw new ChatError(rt_t('Gli account appena creati non possono ancora mandare link.', 'Brand-new accounts cannot send links yet.'), 403);
            }
        }
        if ($last && $last['age'] !== null && (int)$last['age'] < $wait) {
            $left = $wait - (int)$last['age'];
            throw new ChatError(rt_t("Aspetta ancora {$left}s.", "Wait {$left}s more."), 429);
        }
        if ($last && $text !== '' && (int)$last['age'] < 60
            && mb_strtolower((string)$last['message'], 'UTF-8') === mb_strtolower($text, 'UTF-8')) {
            throw new ChatError(rt_t('Hai appena scritto la stessa cosa.', 'You just wrote the same thing.'), 429);
        }
    }

    /**
     * Scrive un messaggio nella chat globale. `$attachments` sono file già
     * controllati e salvati da cc_store_upload(); se l'invio fallisce tocca a
     * chi chiama toglierli dal disco.
     */
    function gc_send(mysqli $mysqli, array $user, array $input, array $attachments = []): array
    {
        $userId = (int)$user['id'];
        $rawType = (string)($input['type'] ?? $input['message_type'] ?? 'text');
        $type = $attachments ? 'media' : (in_array($rawType, ['gif', 'sticker'], true) ? $rawType : 'text');
        $text = $type === 'sticker' ? '' : gc_check_text($mysqli, (string)($input['message'] ?? ''), $type !== 'text');

        $sent = gc_already_sent($mysqli, $userId, $input);
        if ($sent) {
            // Il messaggio c'è già, con i suoi file: questi sono una copia.
            foreach ($attachments as $file) {
                cc_delete_upload($file['file_path']);
            }
            return $sent;
        }

        gc_check_muted($user);

        $mediaUrl = null;
        $mediaPreview = null;
        $mediaTitle = null;
        if ($type === 'gif') {
            $mediaUrl = trim((string)($input['media_url'] ?? ''));
            $mediaPreview = trim((string)($input['media_preview_url'] ?? $mediaUrl));
            if (!chat_is_allowed_gif_url($mediaUrl) || !chat_is_allowed_gif_url($mediaPreview)) {
                throw new ChatError(rt_t('GIF non valida.', 'Invalid GIF.'), 422);
            }
            $mediaTitle = mb_substr(cc_clean_text((string)($input['media_title'] ?? 'GIF')), 0, 160, 'UTF-8') ?: 'GIF';
        } elseif ($type === 'sticker') {
            $sticker = cc_find_sticker($mysqli, $input);
            if (!$sticker) {
                throw new ChatError(rt_t('Sticker non valido.', 'Invalid sticker.'), 422);
            }
            gc_ensure_sticker_type($mysqli);
            $mediaUrl = $sticker['url'];
            $mediaPreview = $sticker['url'];
            $mediaTitle = mb_substr(cc_clean_text($sticker['name'] ?: $sticker['code']), 0, 160, 'UTF-8') ?: 'Sticker';
        }

        gc_check_pace($mysqli, $user, $text);

        $replyTo = (int)($input['reply_to'] ?? 0);
        if ($replyTo > 0) {
            $stmt = $mysqli->prepare('SELECT id FROM messages WHERE id = ? AND deleted_at IS NULL LIMIT 1');
            $stmt->bind_param('i', $replyTo);
            $stmt->execute();
            $replyTo = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
            $stmt->close();
        }
        $replyParam = $replyTo > 0 ? $replyTo : null;

        $nonce = trim((string)($input['client_nonce'] ?? ''));
        // «dc:» è riservato ai messaggi che arrivano da Discord.
        $nonce = preg_match('/^(?!dc:)[a-zA-Z0-9._:-]{8,90}$/', $nonce) ? $nonce : bin2hex(random_bytes(16));

        // Il messaggio e i suoi file entrano insieme: mai una riga «media»
        // senza file, nemmeno se la seconda scrittura non va.
        $messageId = 0;
        $mysqli->begin_transaction();
        try {
            $stmt = $mysqli->prepare('INSERT INTO messages (user_id, message, message_type, media_url, media_preview_url, media_title, reply_to, created_at, client_nonce) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?)');
            $stmt->bind_param('isssssis', $userId, $text, $type, $mediaUrl, $mediaPreview, $mediaTitle, $replyParam, $nonce);
            $stmt->execute();
            $messageId = (int)$mysqli->insert_id;
            $stmt->close();
            if ($attachments) {
                gc_attach($mysqli, $messageId, $attachments);
            }
            // Insieme al messaggio: se il sito cade adesso, o ci sono tutti e due o nessuno.
            gc_to_discord($mysqli, 'create', $messageId);
            $mysqli->commit();
        } catch (Throwable $e) {
            $mysqli->rollback();
            // Stesso nonce mandato due volte nello stesso istante (la rete è
            // caduta e il browser ha riprovato): si restituisce il messaggio
            // già salvato dall'altra richiesta.
            $sent = $e instanceof mysqli_sql_exception && (int)$e->getCode() === 1062
                ? gc_already_sent($mysqli, $userId, ['client_nonce' => $nonce])
                : null;
            if (!$sent) {
                throw $e;
            }
            foreach ($attachments as $file) {
                cc_delete_upload($file['file_path']);
            }
            return $sent;
        }

        try {
            if (function_exists('trackMissionProgress')) {
                trackMissionProgress($mysqli, $userId, 'send_message');
                trackMissionProgress($mysqli, $userId, 'use_global_chat');
            }
        } catch (Throwable $e) {
            error_log('[chat globale] tracking: ' . $e->getMessage());
        }

        $message = gc_one($mysqli, $messageId);
        if (!$message) {
            throw new ChatError(rt_t('Invio non riuscito.', 'Could not send the message.'), 500);
        }

        rt_push_global(['t' => 'msg', 'm' => $message], static function (array $data) use ($userId): array {
            unset($data['typing'][(string)$userId]);
            return $data;
        });

        gc_notify_mentions($mysqli, $userId, $message);
        return $message;
    }

    /** Id degli utenti (non bannati) con uno di questi nomi: al massimo cinque per messaggio. */
    function gc_mention_targets(mysqli $mysqli, array $names): array
    {
        $names = array_slice(array_values($names), 0, 5);
        if (!$names) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($names), '?'));
        $stmt = $mysqli->prepare("SELECT id FROM utenti WHERE username IN ($marks) AND isBannato = 0");
        $stmt->bind_param(str_repeat('s', count($names)), ...$names);
        $stmt->execute();
        $result = $stmt->get_result();
        $targets = [];
        while ($row = $result->fetch_row()) {
            $targets[] = (int)$row[0];
        }
        $stmt->close();
        return $targets;
    }

    /**
     * Avvisa le persone menzionate, se esistono e non c'è un blocco di mezzo.
     * Rispondere a un messaggio vale come menzionare chi l'ha scritto. La
     * menzione resta «da vedere» (rt_mentions) finché non aprono la chat.
     */
    function gc_notify_mentions(mysqli $mysqli, int $senderId, array $message): void
    {
        try {
            // L'autore del messaggio a cui si risponde va per primo: i nomi
            // oltre il quinto non vengono avvisati, lui sì.
            // Un ospite Discord non riceve avvisi dal sito, e il suo nome può
            // essere uguale allo username di un altro: non si cerca.
            $names = $message['mentions'] ?? [];
            if (!empty($message['reply']['username']) && (int)($message['reply']['user_id'] ?? 0) > 0) {
                array_unshift($names, strtolower((string)$message['reply']['username']));
            }
            $targets = gc_mention_targets($mysqli, array_unique($names));
            if (!$targets) {
                return;
            }
            if ($senderId < 0) {
                foreach ($targets as $targetId) {
                    if (!in_array($senderId, sc_muted_guests($mysqli, $targetId), true)) {
                        rt_mention_add($targetId, (int)$message['id'], $senderId);
                    }
                }
                return;
            }
            $hidden = array_flip(sc_hidden_ids($mysqli, $senderId));
            foreach ($targets as $targetId) {
                if ($targetId === $senderId || isset($hidden[$targetId])) {
                    continue;
                }
                rt_mention_add($targetId, (int)$message['id'], $senderId);
            }
        } catch (Throwable $e) {
            error_log('[chat globale] menzioni: ' . $e->getMessage());
        }
    }

    /** Un messaggio eliminato non è più una menzione da vedere per nessuno. */
    function gc_forget_mentions(mysqli $mysqli, int $messageId, string $text): void
    {
        try {
            $targets = gc_mention_targets($mysqli, gc_mentions($text));

            // Anche chi aveva ricevuto questo messaggio come risposta.
            $stmt = $mysqli->prepare('SELECT r.user_id FROM messages m INNER JOIN messages r ON r.id = m.reply_to WHERE m.id = ?');
            $stmt->bind_param('i', $messageId);
            $stmt->execute();
            $replied = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
            $stmt->close();
            if ($replied > 0) {
                $targets[] = $replied;
            }

            foreach (array_unique($targets) as $targetId) {
                rt_mentions_clear($targetId, [$messageId]);
            }
        } catch (Throwable $e) {
            error_log('[chat globale] menzioni eliminate: ' . $e->getMessage());
        }
    }

    function gc_row(mysqli $mysqli, int $messageId): array
    {
        $author = gc_guests_ready($mysqli) ? 'COALESCE(user_id, -discord_guest_id) AS user_id, origin' : "user_id, 'site' AS origin";
        $stmt = $mysqli->prepare("SELECT id, $author, message, message_type, created_at, deleted_at, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age FROM messages WHERE id = ? LIMIT 1");
        $stmt->bind_param('i', $messageId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            throw new ChatError(rt_t('Messaggio non trovato.', 'Message not found.'), 404);
        }
        return $row;
    }

    function gc_broadcast_update(mysqli $mysqli, int $messageId): ?array
    {
        $message = gc_one($mysqli, $messageId);
        if ($message) {
            rt_push_global(['t' => 'upd', 'm' => $message]);
        }
        return $message;
    }

    function gc_edit(mysqli $mysqli, array $user, int $messageId, string $text): array
    {
        $row = gc_row($mysqli, $messageId);
        if (!empty($row['deleted_at'])) {
            throw new ChatError(rt_t('Messaggio già eliminato.', 'Message already deleted.'), 422);
        }
        if ((int)$row['user_id'] !== (int)$user['id']) {
            throw new ChatError(rt_t('Puoi modificare solo i tuoi messaggi.', 'You can only edit your own messages.'), 403);
        }
        if ($row['origin'] === 'discord') {
            throw new ChatError(rt_t('Questo messaggio è stato scritto su Discord: modificalo lì.', 'This message was written on Discord: edit it there.'), 422);
        }
        if (!in_array($row['message_type'], ['text', 'media'], true)) {
            throw new ChatError(rt_t('Questo messaggio non si può modificare.', 'This message cannot be edited.'), 422);
        }
        gc_check_muted($user);
        if (empty($user['is_mod']) && (int)$row['age'] > (int)CHAT_EDIT_WINDOW_SECONDS) {
            throw new ChatError(rt_t('Tempo per la modifica scaduto.', 'The time to edit has expired.'), 403);
        }

        // Il testo che accompagna dei file si può anche togliere del tutto.
        $text = gc_check_text($mysqli, $text, $row['message_type'] === 'media');
        $stmt = $mysqli->prepare('UPDATE messages SET message = ?, edited_at = NOW() WHERE id = ? AND user_id = ?');
        $userId = (int)$user['id'];
        $stmt->bind_param('sii', $text, $messageId, $userId);
        $stmt->execute();
        $stmt->close();
        gc_to_discord($mysqli, 'update', $messageId);

        return gc_broadcast_update($mysqli, $messageId) ?? [];
    }

    function gc_log(mysqli $mysqli, int $adminId, string $action, ?int $targetId, array $details): void
    {
        if (!rt_has_table($mysqli, 'admin_logs')) {
            return;
        }
        try {
            $ip = $_SERVER['REMOTE_ADDR'] ?? null;
            $json = $details ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
            $stmt = $mysqli->prepare('INSERT INTO admin_logs (admin_id, target_user_id, action, details, ip_address, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
            $stmt->bind_param('iisss', $adminId, $targetId, $action, $json, $ip);
            $stmt->execute();
            $stmt->close();
        } catch (Throwable $e) {
            error_log('[chat globale] log staff: ' . $e->getMessage());
        }
    }

    /**
     * Svuota un messaggio: testo, file, reazioni, menzioni e avviso fissato, e
     * lo dice alle pagine aperte. I permessi e gli avvisi sono di chi chiama;
     * `$deletedBy` manca quando l'eliminazione arriva da Discord.
     */
    function gc_erase(mysqli $mysqli, array $row, ?int $deletedBy): array
    {
        $messageId = (int)$row['id'];
        $stmt = $mysqli->prepare('UPDATE messages SET message = "", deleted_at = NOW(), deleted_by = ? WHERE id = ?');
        $stmt->bind_param('ii', $deletedBy, $messageId);
        $stmt->execute();
        $stmt->close();
        gc_detach($mysqli, $messageId);
        gc_to_discord($mysqli, 'delete', $messageId);

        if (rt_has_table($mysqli, 'chat_reactions')) {
            $stmt = $mysqli->prepare('DELETE FROM chat_reactions WHERE message_id = ?');
            $stmt->bind_param('i', $messageId);
            $stmt->execute();
            $stmt->close();
        }

        if (rt_has_table($mysqli, 'discord_chat_guest_reactions')) {
            $stmt = $mysqli->prepare('DELETE FROM discord_chat_guest_reactions WHERE message_id = ?');
            $stmt->bind_param('i', $messageId);
            $stmt->execute();
            $stmt->close();
        }

        gc_forget_mentions($mysqli, $messageId, (string)$row['message']);

        // Se era il messaggio fissato in alto, l'avviso decade.
        $pinned = gc_settings()['pinned'];
        if (is_array($pinned) && (int)($pinned['id'] ?? 0) === $messageId) {
            gc_set_pinned($mysqli, null);
        }

        return gc_broadcast_update($mysqli, $messageId) ?? [];
    }

    function gc_delete(mysqli $mysqli, array $user, int $messageId, string $reason = ''): array
    {
        $row = gc_row($mysqli, $messageId);
        if (!empty($row['deleted_at'])) {
            return gc_one($mysqli, $messageId) ?? [];
        }

        $userId = (int)$user['id'];
        $mine = (int)$row['user_id'] === $userId;
        if (!$mine && empty($user['is_mod'])) {
            throw new ChatError(rt_t('Non puoi eliminare questo messaggio.', 'You cannot delete this message.'), 403);
        }

        $files = gc_attachments($mysqli, [$messageId])[$messageId] ?? [];
        $fileNames = array_map(static fn($f) => (string)$f['file_name'], $files);

        $erased = gc_erase($mysqli, $row, $userId);

        if (!$mine) {
            $reason = mb_substr(cc_clean_text($reason), 0, 200, 'UTF-8');
            $authorId = (int)$row['user_id'];
            gc_log($mysqli, $userId, 'chat_delete_message', $authorId > 0 ? $authorId : null, [
                'message_id' => $messageId,
                'content' => mb_substr((string)$row['message'], 0, 500, 'UTF-8'),
                'reason' => $reason,
            ] + ($fileNames ? ['files' => $fileNames] : []));

            if ($authorId > 0 && function_exists('sendSecurityInboxMessage')) {
                $sent = date('d/m/Y H:i', strtotime((string)$row['created_at']));
                $quoted = str_replace(['*', '[', ']', '`'], '', mb_substr((string)$row['message'], 0, 300, 'UTF-8'));
                if ($quoted === '' && $fileNames) {
                    $quoted = str_replace(['*', '[', ']', '`'], '', mb_substr(implode(', ', $fileNames), 0, 300, 'UTF-8'));
                }
                $whyIt = $reason !== '' ? "\n- **Motivo:** " . str_replace(['*', '[', ']'], '', $reason) : '';
                $whyEn = $reason !== '' ? "\n- **Reason:** " . str_replace(['*', '[', ']'], '', $reason) : '';
                try {
                    sendSecurityInboxMessage(
                        $mysqli,
                        (int)$row['user_id'],
                        'Messaggio rimosso dalla Chat Globale',
                        'Message removed from Global Chat',
                        "Un moderatore ha rimosso un tuo messaggio nella Chat Globale per violazione delle linee guida.\n\n- **Inviato il:** $sent\n- **Contenuto:** \"$quoted\"$whyIt\n\nTi invitiamo a rispettare le [linee guida](/it/chat-policy).",
                        "A moderator removed one of your messages in the Global Chat for breaking the guidelines.\n\n- **Sent on:** $sent\n- **Content:** \"$quoted\"$whyEn\n\nPlease follow the [guidelines](/en/chat-policy).",
                        'system'
                    );
                } catch (Throwable $e) {
                    error_log('[chat globale] avviso rimozione: ' . $e->getMessage());
                }
            }
        }

        return $erased;
    }

    function gc_reaction_from_discord(mysqli $mysqli, int $messageId, int $userId, string $emoji): bool
    {
        if (!rt_has_col($mysqli, 'chat_reactions', 'origin')) {
            return false;
        }
        $stmt = $mysqli->prepare("SELECT 1 FROM chat_reactions WHERE message_id = ? AND user_id = ? AND emoji = ? AND origin = 'discord'");
        $stmt->bind_param('iis', $messageId, $userId, $emoji);
        $stmt->execute();
        $found = $stmt->get_result()->fetch_row() !== null;
        $stmt->close();
        return $found;
    }

    function gc_react(mysqli $mysqli, array $user, int $messageId, string $emoji): array
    {
        $row = gc_row($mysqli, $messageId);
        if (!empty($row['deleted_at'])) {
            throw new ChatError(rt_t('Messaggio non trovato.', 'Message not found.'), 404);
        }
        if (!rt_has_table($mysqli, 'chat_reactions')) {
            throw new ChatError(rt_t('Reazioni non disponibili.', 'Reactions are not available.'), 503);
        }
        $length = rt_col_len($mysqli, 'chat_reactions', 'emoji') ?: 16;
        if (!cc_valid_reaction($mysqli, $emoji, $length)) {
            throw new ChatError(rt_t('Reazione non valida.', 'Invalid reaction.'), 422);
        }

        $userId = (int)$user['id'];
        $fromDiscord = gc_reaction_from_discord($mysqli, $messageId, $userId, $emoji);
        $stmt = $mysqli->prepare('DELETE FROM chat_reactions WHERE message_id = ? AND user_id = ? AND emoji = ?');
        $stmt->bind_param('iis', $messageId, $userId, $emoji);
        $stmt->execute();
        $removed = $stmt->affected_rows > 0;
        $stmt->close();

        if (!$removed) {
            $stmt = $mysqli->prepare('SELECT COUNT(*) FROM chat_reactions WHERE message_id = ? AND user_id = ?');
            $stmt->bind_param('ii', $messageId, $userId);
            $stmt->execute();
            $mine = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
            $stmt->close();
            if ($mine >= 6) {
                throw new ChatError(rt_t('Hai già messo troppe reazioni a questo messaggio.', 'You already added too many reactions to this message.'), 422);
            }
            $stmt = $mysqli->prepare('INSERT INTO chat_reactions (message_id, user_id, emoji, created_at) VALUES (?, ?, ?, NOW())');
            $stmt->bind_param('iis', $messageId, $userId, $emoji);
            $stmt->execute();
            $stmt->close();
        }
        // Messa su Discord e tolta qui: va tolta anche là, a suo nome.
        gc_to_discord($mysqli, 'react', $messageId, $removed && $fromDiscord ? ['user_id' => $userId, 'emoji' => $emoji] : null);

        return gc_broadcast_update($mysqli, $messageId) ?? [];
    }

    // ── Presenza e conteggio online ────────────────────────────────────────

    function gc_presence_entry(array $user): array
    {
        return [
            'u' => (string)$user['username'],
            'd' => (string)(($user['display_name'] ?? '') ?: $user['username']),
            'r' => (string)$user['ruolo'],
            'p' => !empty($user['is_premium']) ? 1 : 0,
        ];
    }

    /** Riconta gli utenti online sul sito, al massimo una volta ogni mezzo minuto in tutto. */
    function gc_online_refresh(mysqli $mysqli, bool $force = false): void
    {
        if (!$force && !gc_online_stale(rt_read('g'))) {
            return;
        }
        $window = max(60, (int)CHAT_ONLINE_WINDOW);
        $stmt = $mysqli->prepare('SELECT COUNT(*) FROM utenti WHERE ultimo_accesso >= NOW() - INTERVAL ? SECOND AND isBannato = 0');
        $stmt->bind_param('i', $window);
        $stmt->execute();
        $count = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
        $stmt->close();

        rt_push_global(null, static function (array $data) use ($count): array {
            $data['online'] = ['at' => time(), 'count' => $count];
            return $data;
        });
    }

    // ── Strumenti dello staff ──────────────────────────────────────────────

    function gc_require_mod(array $user): void
    {
        if (empty($user['is_mod'])) {
            throw new ChatError(rt_t('Azione riservata allo staff.', 'Staff only.'), 403);
        }
    }

    /** L'avviso fissato come sta nel timbro: una riga, uguale per tutti. */
    function gc_pinned_view(?array $message): ?array
    {
        if (!$message) {
            return null;
        }
        $text = cc_preview(cc_hide_spoilers($message['message']), 220);
        if ($message['message_type'] === 'gif') {
            $text = trim('[GIF] ' . $text);
        } elseif ($message['message_type'] === 'sticker') {
            $text = trim('[Sticker] ' . (string)($message['media_title'] ?? ''));
        }
        return [
            'id' => (int)$message['id'],
            'user_id' => (int)$message['user_id'],
            'username' => (string)$message['username'],
            'guest' => (int)$message['user_id'] < 0,
            'message' => $text,
            // «Foto», «Video»… lo scrive la pagina, nella lingua di chi guarda.
            'media_kind' => $message['message_type'] === 'media' ? ($message['attachments'][0]['file_type'] ?? 'file') : null,
            'ts' => (int)$message['ts'],
        ];
    }

    /** Fissa in alto un messaggio (o toglie l'avviso con null). */
    function gc_set_pinned(mysqli $mysqli, ?array $message): void
    {
        $hasColumn = rt_has_col($mysqli, 'messages', 'pinned_at');
        if ($hasColumn) {
            $mysqli->query('UPDATE messages SET pinned_at = NULL WHERE pinned_at IS NOT NULL');
            if ($message) {
                $stmt = $mysqli->prepare('UPDATE messages SET pinned_at = NOW() WHERE id = ?');
                $id = (int)$message['id'];
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->close();
            }
        }

        $pinned = gc_pinned_view($message);
        rt_push_global(null, static function (array $data) use ($pinned): array {
            $data['settings']['pinned'] = $pinned;
            return $data;
        });
    }

    /**
     * Rimette nel timbro l'avviso fissato se il timbro è stato ricreato:
     * con la colonna `pinned_at` l'avviso sopravvive anche a quello.
     */
    function gc_restore_pinned(mysqli $mysqli): void
    {
        $stamp = rt_read('g');
        if (isset($stamp['settings']) && array_key_exists('pinned', $stamp['settings'])) {
            return;
        }
        $message = null;
        if (rt_has_col($mysqli, 'messages', 'pinned_at')) {
            $result = $mysqli->query('SELECT id FROM messages WHERE pinned_at IS NOT NULL AND deleted_at IS NULL ORDER BY pinned_at DESC LIMIT 1');
            $row = $result ? $result->fetch_row() : null;
            if ($row) {
                $message = gc_one($mysqli, (int)$row[0]);
            }
        }
        $pinned = gc_pinned_view($message);
        rt_push_global(null, static function (array $data) use ($pinned): array {
            $data['settings']['pinned'] = $pinned;
            return $data;
        });
    }

    function gc_set_slow(mysqli $mysqli, int $adminId, int $seconds): int
    {
        $seconds = max(0, min(GC_SLOW_MAX, $seconds));
        gc_save_setting($mysqli, 'slow', (string)$seconds, $adminId);
        rt_push_global(null, static function (array $data) use ($seconds): array {
            $data['settings']['slow'] = $seconds;
            return $data;
        });
        return $seconds;
    }

    /**
     * Mute dello staff, dal menu di un messaggio (0 minuti = lo toglie). È lo
     * stesso provvedimento del pannello admin (includes/moderation.php): stessa
     * cronologia, stesso avviso all'utente.
     */
    function gc_timeout(mysqli $mysqli, array $admin, int $targetId, int $minutes, string $reason = ''): ?int
    {
        require_once __DIR__ . '/moderation.php';

        if (!rt_has_col($mysqli, 'utenti', 'chat_timeout_until')) {
            throw new ChatError(rt_t(
                'Il mute non è ancora attivo su questo server (manca la migration).',
                'The mute is not available on this server yet (migration missing).'
            ), 503);
        }
        if ($targetId < 0) {
            return gc_guest_timeout($mysqli, $admin, -$targetId, $minutes, $reason);
        }
        $target = sc_user_brief($mysqli, $targetId);
        if (!$target || $targetId === (int)$admin['id']) {
            throw new ChatError(rt_t('Utente non valido.', 'Invalid user.'), 422);
        }
        if (in_array($target['ruolo'], ['admin', 'owner'], true) && $admin['ruolo'] !== 'owner') {
            throw new ChatError(rt_t('Non puoi mutare un membro dello staff.', 'You cannot mute a staff member.'), 403);
        }

        $reason = mb_substr(cc_clean_text($reason), 0, 200, 'UTF-8');
        $minutes = max(0, min(MOD_MUTE_MAX_MINUTES, $minutes));
        $result = $minutes > 0
            ? mod_issue_mute($mysqli, $targetId, (int)$admin['id'], (string)$admin['username'], $reason !== '' ? $reason : 'Violazione del regolamento della chat', $minutes)
            : mod_lift_mute($mysqli, $targetId, (int)$admin['id'], (string)$admin['username'], $reason);
        if (!$result['ok']) {
            throw new ChatError((string)$result['error'], 422);
        }

        gc_log($mysqli, (int)$admin['id'], $minutes > 0 ? 'chat_timeout' : 'chat_timeout_remove', $targetId, [
            'minutes' => $minutes,
            'reason' => $reason,
        ]);

        return $minutes > 0 ? (int)strtotime((string)$result['until']) : null;
    }

    /** Mute dello staff per un ospite: i suoi messaggi restano su Discord e non arrivano sul sito. */
    function gc_guest_timeout(mysqli $mysqli, array $admin, int $guestId, int $minutes, string $reason): ?int
    {
        if (!gc_guests_ready($mysqli)) {
            throw new ChatError(rt_t('Utente non valido.', 'Invalid user.'), 422);
        }
        $stmt = $mysqli->prepare('SELECT display_name, discord_id FROM discord_chat_guests WHERE id = ?');
        $stmt->bind_param('i', $guestId);
        $stmt->execute();
        $guest = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$guest) {
            throw new ChatError(rt_t('Utente non valido.', 'Invalid user.'), 422);
        }

        $reason = mb_substr(cc_clean_text($reason), 0, 200, 'UTF-8');
        $minutes = max(0, min(MOD_MUTE_MAX_MINUTES, $minutes));
        $until = $minutes > 0 ? date('Y-m-d H:i:s', time() + $minutes * 60) : null;
        $by = $minutes > 0 ? (int)$admin['id'] : null;
        $why = $minutes > 0 ? $reason : null;
        $stmt = $mysqli->prepare('UPDATE discord_chat_guests SET blocked_until = ?, blocked_by = ?, blocked_reason = ? WHERE id = ?');
        $stmt->bind_param('sisi', $until, $by, $why, $guestId);
        $stmt->execute();
        $stmt->close();

        gc_log($mysqli, (int)$admin['id'], $minutes > 0 ? 'chat_timeout' : 'chat_timeout_remove', null, [
            'discord_guest' => (string)$guest['display_name'],
            'discord_id' => (string)$guest['discord_id'],
            'minutes' => $minutes,
            'reason' => $reason,
        ]);
        return $until !== null ? (int)strtotime($until) : null;
    }

    /** Gli ospiti Discord mutati in questo momento, per toglierli dalla Moderazione. */
    function gc_muted_guests_list(mysqli $mysqli): array
    {
        if (!gc_guests_ready($mysqli)) {
            return [];
        }
        $list = [];
        $result = $mysqli->query('SELECT id, display_name, blocked_until FROM discord_chat_guests WHERE blocked_until IS NOT NULL ORDER BY blocked_until ASC LIMIT 100');
        while ($result && ($row = $result->fetch_assoc())) {
            if (strtotime((string)$row['blocked_until']) > time()) {
                $list[] = ['id' => -(int)$row['id'], 'name' => (string)$row['display_name'], 'until_ts' => (int)strtotime((string)$row['blocked_until'])];
            }
        }
        return $list;
    }

    function gc_words_list(mysqli $mysqli): array
    {
        if (!rt_has_table($mysqli, 'chat_word_filters')) {
            return [];
        }
        $result = $mysqli->query('SELECT id, word, is_active FROM chat_word_filters ORDER BY word ASC');
        $list = [];
        while ($result && ($row = $result->fetch_assoc())) {
            $list[] = ['id' => (int)$row['id'], 'word' => (string)$row['word'], 'is_active' => (int)$row['is_active'] === 1];
        }
        return $list;
    }

    function gc_words_change(mysqli $mysqli, array $admin, string $action, string $word, int $wordId = 0): void
    {
        if (!rt_has_table($mysqli, 'chat_word_filters')) {
            throw new ChatError(rt_t('Il filtro parole non è disponibile.', 'The word filter is not available.'), 503);
        }

        if ($action === 'add') {
            $word = mb_strtolower(cc_clean_text($word), 'UTF-8');
            if (mb_strlen($word, 'UTF-8') < 2 || mb_strlen($word, 'UTF-8') > 80) {
                throw new ChatError(rt_t('Parola non valida (da 2 a 80 caratteri).', 'Invalid word (2 to 80 characters).'), 422);
            }
            $stmt = $mysqli->prepare('SELECT id FROM chat_word_filters WHERE word = ? LIMIT 1');
            $stmt->bind_param('s', $word);
            $stmt->execute();
            $existing = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
            $stmt->close();
            if ($existing > 0) {
                $stmt = $mysqli->prepare('UPDATE chat_word_filters SET is_active = 1 WHERE id = ?');
                $stmt->bind_param('i', $existing);
            } else {
                $stmt = $mysqli->prepare('INSERT INTO chat_word_filters (word, is_active) VALUES (?, 1)');
                $stmt->bind_param('s', $word);
            }
            $stmt->execute();
            $stmt->close();
            gc_log($mysqli, (int)$admin['id'], 'chat_word_add', null, ['word' => $word]);
        } else {
            $stmt = $mysqli->prepare('DELETE FROM chat_word_filters WHERE id = ?');
            $stmt->bind_param('i', $wordId);
            $stmt->execute();
            $stmt->close();
            gc_log($mysqli, (int)$admin['id'], 'chat_word_remove', null, ['word_id' => $wordId]);
        }

        $path = rt_path('words');
        if ($path !== '' && is_file($path)) {
            @unlink($path);
        }
    }
}
