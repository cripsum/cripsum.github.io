<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../includes/realtime.php';

/**
 * Emoji custom del sito (pannello: Community > Emoji custom).
 *
 * GET                 tutte le emoji custom in tabella game_emojis.
 * POST action=save    crea (senza id) o modifica (con id) un'emoji (immagine o GIF).
 * POST action=delete  elimina un'emoji e rimuove il file caricato se non usato altrove.
 *
 * Le emoji custom stanno nella tabella `game_emojis`, condivisa tra chat globale,
 * chat private/di gruppo (inline :codice: e reazioni) e reazioni backend dei duelli.
 * Ad ogni modifica viene azzerata la cache realtime `emoji` cosi' le chat vedono
 * subito il cambiamento senza aspettare i 10 minuti di TTL.
 */

const EMOJI_ADMIN_TABLE = 'game_emojis';
const EMOJI_CODE_MAX = 32;
const EMOJI_URL_MAX = 255;

$emojiMe = (int)($adminUser['id'] ?? 0);

function emoji_admin_ensure_table(mysqli $mysqli): bool
{
    if (admin_table_exists($mysqli, EMOJI_ADMIN_TABLE)) {
        return true;
    }

    $ok = (bool)$mysqli->query("
        CREATE TABLE IF NOT EXISTS `game_emojis` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `code` varchar(64) NOT NULL,
            `url` varchar(255) NOT NULL,
            `is_animated` tinyint(1) NOT NULL DEFAULT 0,
            `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
            PRIMARY KEY (`id`),
            UNIQUE KEY `code` (`code`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    if ($ok) {
        rt_schema_forget();
    }

    return $ok;
}

function emoji_admin_row(array $row): array
{
    return [
        'id' => (int)$row['id'],
        'code' => (string)$row['code'],
        'url' => (string)$row['url'],
        'is_animated' => (int)($row['is_animated'] ?? 0) === 1,
        'created_at' => (string)($row['created_at'] ?? ''),
    ];
}

function emoji_admin_find(mysqli $mysqli, int $id): ?array
{
    $stmt = $mysqli->prepare('SELECT id, code, url, is_animated, created_at FROM ' . EMOJI_ADMIN_TABLE . ' WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ? emoji_admin_row($row) : null;
}

function emoji_admin_list(mysqli $mysqli): array
{
    $items = [];
    $result = $mysqli->query('SELECT id, code, url, is_animated, created_at FROM ' . EMOJI_ADMIN_TABLE . ' ORDER BY id ASC');
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $items[] = emoji_admin_row($row);
        }
        $result->free();
    }

    return $items;
}

function emoji_admin_invalidate_cache(): void
{
    rt_update('emoji', static fn() => ['at' => 0, 'list' => []]);
}

function emoji_admin_clean_code(string $raw): string
{
    $code = trim($raw);
    $code = trim($code, ':');
    $code = trim($code);

    if ($code === '') {
        admin_fail('Codice: campo obbligatorio.', 422, ['field' => 'code']);
    }
    if (!preg_match('/^[A-Za-z0-9_\-]{1,' . EMOJI_CODE_MAX . '}$/', $code)) {
        admin_fail('Codice: usa solo lettere, numeri, underscore (_) e trattini (-), al massimo ' . EMOJI_CODE_MAX . ' caratteri.', 422, ['field' => 'code']);
    }

    return $code;
}

function emoji_admin_clean_url(string $raw): string
{
    $url = trim(str_replace('\\', '/', $raw));
    if ($url === '') {
        admin_fail('Immagine o GIF: carica un file o incolla un indirizzo valido.', 422, ['field' => 'url']);
    }
    if (preg_match('~^img/~i', $url)) {
        $url = '/' . $url;
    }
    if (strlen($url) > EMOJI_URL_MAX) {
        admin_fail('Indirizzo immagine troppo lungo (massimo ' . EMOJI_URL_MAX . ' caratteri).', 422, ['field' => 'url']);
    }
    if (str_contains($url, '..')) {
        admin_fail('Immagine o GIF: percorso non valido.', 422, ['field' => 'url']);
    }

    if (preg_match('~^/(?!/)[A-Za-z0-9_\-./%]+\.(?:jpe?g|png|apng|gif|webp|avif|svg)$~i', $url)) {
        return $url;
    }
    if (preg_match('~^https?://~i', $url) && filter_var($url, FILTER_VALIDATE_URL) && !preg_match('~["\'<>\s]~', $url)) {
        return $url;
    }

    admin_fail('Immagine o GIF: usa un file del sito (/img/...) oppure un indirizzo https valido.', 422, ['field' => 'url']);
}

function emoji_admin_detect_animated(string $url): int
{
    $path = (string)(parse_url($url, PHP_URL_PATH) ?? '');
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if ($ext === 'gif' || $ext === 'apng') {
        return 1;
    }
    if (str_starts_with($url, '/img/') && !str_contains($url, '..')) {
        $disk = realpath(__DIR__ . '/../../' . ltrim($url, '/'));
        $imgRoot = realpath(__DIR__ . '/../../img');
        if ($disk && $imgRoot && str_starts_with($disk, $imgRoot) && is_file($disk)) {
            $head = @file_get_contents($disk, false, null, 0, 4096);
            if (is_string($head)) {
                if ($ext === 'png' && str_contains($head, 'acTL')) {
                    return 1;
                }
                if ($ext === 'webp' && str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP'
                    && ((substr($head, 12, 4) === 'VP8X' && strlen($head) > 20 && (ord($head[20]) & 0x02) !== 0) || str_contains($head, 'ANIM'))) {
                    return 1;
                }
            }
        }
    }

    return 0;
}

try {
    $ready = emoji_admin_ensure_table($mysqli);

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        admin_ok([
            'emojis' => $ready ? emoji_admin_list($mysqli) : [],
            'ready' => $ready,
            'limits' => [
                'code_max' => EMOJI_CODE_MAX,
                'url_max' => EMOJI_URL_MAX,
            ],
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        admin_fail('Metodo non valido.', 405);
    }

    if (!$ready) {
        admin_fail('Impossibile accedere alla tabella delle emoji custom (game_emojis).', 500);
    }

    $input = admin_input();
    $action = (string)($input['action'] ?? '');

    if ($action === 'save') {
        $id = (int)($input['id'] ?? 0);
        $before = $id > 0 ? emoji_admin_find($mysqli, $id) : null;
        if ($id > 0 && !$before) {
            admin_fail('Questa emoji non esiste più.', 404);
        }

        $code = emoji_admin_clean_code((string)($input['code'] ?? ''));
        $url = emoji_admin_clean_url((string)($input['url'] ?? ''));

        if (array_key_exists('is_animated', $input) && $input['is_animated'] !== null && $input['is_animated'] !== '') {
            $isAnimated = !empty($input['is_animated']) && $input['is_animated'] !== '0' && $input['is_animated'] !== 'false' ? 1 : 0;
        } else {
            $isAnimated = emoji_admin_detect_animated($url);
        }

        $dup = $mysqli->prepare('SELECT id FROM ' . EMOJI_ADMIN_TABLE . ' WHERE LOWER(code) = LOWER(?) AND id <> ? LIMIT 1');
        if (!$dup) {
            admin_fail('Errore nel controllo del codice emoji.', 500);
        }
        $dup->bind_param('si', $code, $id);
        $dup->execute();
        $exists = (bool)$dup->get_result()->fetch_row();
        $dup->close();

        if ($exists) {
            admin_fail('Codice: esiste già un\'emoji con codice :' . $code . ':.', 409, ['field' => 'code']);
        }

        if ($before) {
            $stmt = $mysqli->prepare('UPDATE ' . EMOJI_ADMIN_TABLE . ' SET code = ?, url = ?, is_animated = ? WHERE id = ?');
            if (!$stmt) {
                admin_fail('Non riesco a salvare l\'emoji.', 500);
            }
            $stmt->bind_param('ssii', $code, $url, $isAnimated, $id);
        } else {
            $stmt = $mysqli->prepare('INSERT INTO ' . EMOJI_ADMIN_TABLE . ' (code, url, is_animated) VALUES (?, ?, ?)');
            if (!$stmt) {
                admin_fail('Non riesco a salvare l\'emoji.', 500);
            }
            $stmt->bind_param('ssi', $code, $url, $isAnimated);
        }

        if (!$stmt->execute()) {
            $errno = $stmt->errno;
            $stmt->close();
            if ($errno === 1062) {
                admin_fail('Codice: esiste già un\'emoji con questo codice.', 409, ['field' => 'code']);
            }
            admin_fail('Non riesco a salvare l\'emoji.', 500);
        }
        if (!$before) {
            $id = (int)$stmt->insert_id;
        }
        $stmt->close();

        if ($before && $before['url'] !== '' && $before['url'] !== $url) {
            admin_media_cleanup($mysqli, [$before['url']], $emojiMe);
        }

        emoji_admin_invalidate_cache();

        admin_log($mysqli, $emojiMe, $before ? 'emoji_update' : 'emoji_create', null, [
            'emoji_id' => $id,
            'code' => $code,
            'is_animated' => $isAnimated,
        ]);

        admin_ok([
            'emojis' => emoji_admin_list($mysqli),
            'id' => $id,
            'created' => !$before,
        ]);
    }

    if ($action === 'delete') {
        $id = (int)($input['id'] ?? 0);
        $before = $id > 0 ? emoji_admin_find($mysqli, $id) : null;
        if (!$before) {
            admin_fail('Questa emoji non esiste più.', 404);
        }

        $stmt = $mysqli->prepare('DELETE FROM ' . EMOJI_ADMIN_TABLE . ' WHERE id = ?');
        if (!$stmt) {
            admin_fail('Non riesco a eliminare l\'emoji.', 500);
        }
        $stmt->bind_param('i', $id);
        if (!$stmt->execute()) {
            $stmt->close();
            admin_fail('Non riesco a eliminare l\'emoji.', 500);
        }
        $stmt->close();

        if ($before['url'] !== '') {
            admin_media_cleanup($mysqli, [$before['url']], $emojiMe);
        }

        emoji_admin_invalidate_cache();

        admin_log($mysqli, $emojiMe, 'emoji_delete', null, [
            'emoji_id' => $id,
            'code' => $before['code'],
        ]);

        admin_ok([
            'emojis' => emoji_admin_list($mysqli),
        ]);
    }

    admin_fail('Azione non valida.', 400);
} catch (Throwable $e) {
    error_log('[admin emojis] ' . $e->getMessage());
    admin_fail('Errore imprevisto nella gestione delle emoji.', 500);
}
