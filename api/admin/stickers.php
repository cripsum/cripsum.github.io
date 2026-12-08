<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../includes/realtime.php';

/**
 * Stickers custom delle chat (pannello: Community > Stickers).
 *
 * GET                  tutti gli sticker custom in `chat_stickers` + elenco categorie.
 * POST action=save     crea (senza id) o modifica (con id) uno sticker (immagine o GIF).
 * POST action=reorder  salva l'ordine degli sticker (`ids: [1, 2, ...]`).
 * POST action=delete   elimina uno sticker e rimuove il file caricato se non usato altrove.
 *
 * Gli sticker stanno nella tabella `chat_stickers` e sono disponibili sia nella chat
 * globale che nelle chat private e di gruppo. Ad ogni modifica viene invalidata subito
 * la cache realtime `stickers`.
 */

const STICKER_ADMIN_TABLE = 'chat_stickers';
const STICKER_CODE_MAX = 40;
const STICKER_NAME_MAX = 80;
const STICKER_CAT_MAX = 60;
const STICKER_URL_MAX = 255;

$stickerMe = (int)($adminUser['id'] ?? 0);

function sticker_admin_ensure_schema(mysqli $mysqli): bool
{
    $created = false;
    if (!admin_table_exists($mysqli, STICKER_ADMIN_TABLE)) {
        $ok = (bool)$mysqli->query("
            CREATE TABLE IF NOT EXISTS `chat_stickers` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `code` VARCHAR(64) NOT NULL,
                `name` VARCHAR(80) NOT NULL DEFAULT '',
                `category` VARCHAR(60) NOT NULL DEFAULT 'Generali',
                `url` VARCHAR(255) NOT NULL,
                `is_animated` TINYINT(1) NOT NULL DEFAULT 0,
                `sort_order` INT NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_chat_stickers_code` (`code`),
                KEY `idx_chat_stickers_order` (`category`, `sort_order`, `id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        if (!$ok) {
            return false;
        }
        $created = true;
    }

    // Assicura che messages.message_type (chat globale) accetti anche 'sticker'.
    if (admin_table_exists($mysqli, 'messages')) {
        $res = $mysqli->query("SHOW COLUMNS FROM `messages` LIKE 'message_type'");
        if ($res && ($col = $res->fetch_assoc())) {
            $colType = strtolower((string)($col['Type'] ?? ''));
            if (str_starts_with($colType, 'enum(') && !str_contains($colType, "'sticker'")) {
                @$mysqli->query("ALTER TABLE `messages` MODIFY COLUMN `message_type` ENUM('text', 'gif', 'sticker') NOT NULL DEFAULT 'text'");
            }
            $res->free();
        }
    }

    if ($created) {
        rt_schema_forget();
    }

    return true;
}

function sticker_admin_row(array $row): array
{
    return [
        'id' => (int)$row['id'],
        'code' => (string)$row['code'],
        'name' => (string)($row['name'] ?? ''),
        'category' => (string)($row['category'] ?? 'Generali'),
        'url' => (string)$row['url'],
        'is_animated' => (int)($row['is_animated'] ?? 0) === 1,
        'sort_order' => (int)($row['sort_order'] ?? 0),
        'created_at' => (string)($row['created_at'] ?? ''),
    ];
}

function sticker_admin_find(mysqli $mysqli, int $id): ?array
{
    $stmt = $mysqli->prepare('SELECT id, code, name, category, url, is_animated, sort_order, created_at FROM ' . STICKER_ADMIN_TABLE . ' WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ? sticker_admin_row($row) : null;
}

function sticker_admin_list(mysqli $mysqli): array
{
    $items = [];
    $result = $mysqli->query('SELECT id, code, name, category, url, is_animated, sort_order, created_at FROM ' . STICKER_ADMIN_TABLE . ' ORDER BY sort_order ASC, id ASC');
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $items[] = sticker_admin_row($row);
        }
        $result->free();
    }

    return $items;
}

function sticker_admin_categories(array $items): array
{
    $cats = [];
    foreach ($items as $item) {
        $cat = trim((string)($item['category'] ?? ''));
        if ($cat !== '' && !in_array($cat, $cats, true)) {
            $cats[] = $cat;
        }
    }
    if (!$cats) {
        $cats[] = 'Generali';
    }
    return $cats;
}

function sticker_admin_invalidate_cache(): void
{
    rt_update('stickers', static fn() => ['at' => 0, 'list' => []]);
}

function sticker_admin_clean_code(string $raw): string
{
    $code = trim($raw);
    $code = trim($code, ':');
    $code = trim($code);

    if ($code === '') {
        admin_fail('Codice: campo obbligatorio.', 422, ['field' => 'code']);
    }
    if (!preg_match('/^[A-Za-z0-9_\-]{1,' . STICKER_CODE_MAX . '}$/', $code)) {
        admin_fail('Codice: usa solo lettere, numeri, underscore (_) e trattini (-), al massimo ' . STICKER_CODE_MAX . ' caratteri.', 422, ['field' => 'code']);
    }

    return $code;
}

function sticker_admin_clean_text(string $raw, string $label, string $field, int $max, string $default = ''): string
{
    $value = trim(preg_replace('~\s+~u', ' ', $raw) ?? '');
    if ($value === '') {
        return $default;
    }
    $len = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    if ($len > $max) {
        admin_fail($label . ': al massimo ' . $max . ' caratteri.', 422, ['field' => $field]);
    }
    return $value;
}

function sticker_admin_clean_url(string $raw): string
{
    $url = trim(str_replace('\\', '/', $raw));
    if ($url === '') {
        admin_fail('Immagine o GIF: carica un file o incolla un indirizzo valido.', 422, ['field' => 'url']);
    }
    if (preg_match('~^img/~i', $url)) {
        $url = '/' . $url;
    }
    if (strlen($url) > STICKER_URL_MAX) {
        admin_fail('Indirizzo immagine troppo lungo (massimo ' . STICKER_URL_MAX . ' caratteri).', 422, ['field' => 'url']);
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

function sticker_admin_detect_animated(string $url): int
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
    $ready = sticker_admin_ensure_schema($mysqli);

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $list = $ready ? sticker_admin_list($mysqli) : [];
        admin_ok([
            'stickers' => $list,
            'categories' => sticker_admin_categories($list),
            'ready' => $ready,
            'limits' => [
                'code_max' => STICKER_CODE_MAX,
                'name_max' => STICKER_NAME_MAX,
                'category_max' => STICKER_CAT_MAX,
                'url_max' => STICKER_URL_MAX,
            ],
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        admin_fail('Metodo non valido.', 405);
    }

    if (!$ready) {
        admin_fail('Impossibile accedere alla tabella degli sticker (chat_stickers).', 500);
    }

    $input = admin_input();
    $action = (string)($input['action'] ?? '');

    if ($action === 'save') {
        $id = (int)($input['id'] ?? 0);
        $before = $id > 0 ? sticker_admin_find($mysqli, $id) : null;
        if ($id > 0 && !$before) {
            admin_fail('Questo sticker non esiste più.', 404);
        }

        $code = sticker_admin_clean_code((string)($input['code'] ?? ''));
        $name = sticker_admin_clean_text((string)($input['name'] ?? ''), 'Nome', 'name', STICKER_NAME_MAX, $code);
        $category = sticker_admin_clean_text((string)($input['category'] ?? ''), 'Categoria', 'category', STICKER_CAT_MAX, 'Generali');
        $url = sticker_admin_clean_url((string)($input['url'] ?? ''));

        if (array_key_exists('is_animated', $input) && $input['is_animated'] !== null && $input['is_animated'] !== '') {
            $isAnimated = !empty($input['is_animated']) && $input['is_animated'] !== '0' && $input['is_animated'] !== 'false' ? 1 : 0;
        } else {
            $isAnimated = sticker_admin_detect_animated($url);
        }

        $dup = $mysqli->prepare('SELECT id FROM ' . STICKER_ADMIN_TABLE . ' WHERE LOWER(code) = LOWER(?) AND id <> ? LIMIT 1');
        if (!$dup) {
            admin_fail('Errore nel controllo del codice sticker.', 500);
        }
        $dup->bind_param('si', $code, $id);
        $dup->execute();
        $exists = (bool)$dup->get_result()->fetch_row();
        $dup->close();

        if ($exists) {
            admin_fail('Codice: esiste già uno sticker con codice "' . $code . '".', 409, ['field' => 'code']);
        }

        if ($before) {
            $stmt = $mysqli->prepare('UPDATE ' . STICKER_ADMIN_TABLE . ' SET code = ?, name = ?, category = ?, url = ?, is_animated = ? WHERE id = ?');
            if (!$stmt) {
                admin_fail('Non riesco a salvare lo sticker.', 500);
            }
            $stmt->bind_param('ssssii', $code, $name, $category, $url, $isAnimated, $id);
        } else {
            $nextOrder = 0;
            if ($res = $mysqli->query('SELECT COALESCE(MAX(sort_order), -1) + 1 FROM ' . STICKER_ADMIN_TABLE)) {
                $nextOrder = (int)($res->fetch_row()[0] ?? 0);
                $res->free();
            }
            $stmt = $mysqli->prepare('INSERT INTO ' . STICKER_ADMIN_TABLE . ' (code, name, category, url, is_animated, sort_order) VALUES (?, ?, ?, ?, ?, ?)');
            if (!$stmt) {
                admin_fail('Non riesco a salvare lo sticker.', 500);
            }
            $stmt->bind_param('ssssii', $code, $name, $category, $url, $isAnimated, $nextOrder);
        }

        if (!$stmt->execute()) {
            $errno = $stmt->errno;
            $stmt->close();
            if ($errno === 1062) {
                admin_fail('Codice: esiste già uno sticker con questo codice.', 409, ['field' => 'code']);
            }
            admin_fail('Non riesco a salvare lo sticker.', 500);
        }
        if (!$before) {
            $id = (int)$stmt->insert_id;
        }
        $stmt->close();

        if ($before && $before['url'] !== '' && $before['url'] !== $url) {
            admin_media_cleanup($mysqli, [$before['url']], $stickerMe);
        }

        sticker_admin_invalidate_cache();

        admin_log($mysqli, $stickerMe, $before ? 'sticker_update' : 'sticker_create', null, [
            'sticker_id' => $id,
            'code' => $code,
            'nome' => $name,
            'categoria' => $category,
            'is_animated' => $isAnimated,
        ]);

        $list = sticker_admin_list($mysqli);
        admin_ok([
            'stickers' => $list,
            'categories' => sticker_admin_categories($list),
            'id' => $id,
            'created' => !$before,
        ]);
    }

    if ($action === 'reorder') {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($input['ids'] ?? [])), static fn($v) => $v > 0)));
        if (!$ids) {
            admin_fail('Ordine non valido.', 422);
        }

        $mysqli->begin_transaction();
        try {
            $stmt = $mysqli->prepare('UPDATE ' . STICKER_ADMIN_TABLE . ' SET sort_order = ? WHERE id = ?');
            if (!$stmt) {
                throw new RuntimeException('Prepare failed');
            }
            foreach ($ids as $pos => $sid) {
                $stmt->bind_param('ii', $pos, $sid);
                $stmt->execute();
            }
            $stmt->close();
            $mysqli->commit();
        } catch (Throwable $e) {
            $mysqli->rollback();
            admin_fail('Non riesco a salvare l\'ordine degli sticker.', 500);
        }

        sticker_admin_invalidate_cache();
        admin_log($mysqli, $stickerMe, 'sticker_reorder', null, ['totale' => count($ids)]);

        $list = sticker_admin_list($mysqli);
        admin_ok([
            'stickers' => $list,
            'categories' => sticker_admin_categories($list),
        ]);
    }

    if ($action === 'delete') {
        $id = (int)($input['id'] ?? 0);
        $before = $id > 0 ? sticker_admin_find($mysqli, $id) : null;
        if (!$before) {
            admin_fail('Questo sticker non esiste più.', 404);
        }

        $stmt = $mysqli->prepare('DELETE FROM ' . STICKER_ADMIN_TABLE . ' WHERE id = ?');
        if (!$stmt) {
            admin_fail('Non riesco a eliminare lo sticker.', 500);
        }
        $stmt->bind_param('i', $id);
        if (!$stmt->execute()) {
            $stmt->close();
            admin_fail('Non riesco a eliminare lo sticker.', 500);
        }
        $stmt->close();

        if ($before['url'] !== '') {
            admin_media_cleanup($mysqli, [$before['url']], $stickerMe);
        }

        sticker_admin_invalidate_cache();

        admin_log($mysqli, $stickerMe, 'sticker_delete', null, [
            'sticker_id' => $id,
            'code' => $before['code'],
            'nome' => $before['name'],
        ]);

        $list = sticker_admin_list($mysqli);
        admin_ok([
            'stickers' => $list,
            'categories' => sticker_admin_categories($list),
        ]);
    }

    admin_fail('Azione non valida.', 400);
} catch (Throwable $e) {
    error_log('[admin stickers] ' . $e->getMessage());
    admin_fail('Errore imprevisto nella gestione degli sticker.', 500);
}
