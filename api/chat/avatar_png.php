<?php
/**
 * La foto profilo di un utente come PNG fermo, 256×256.
 *
 *   /api/chat/avatar/<id>-<ora ultima modifica>.png   (regola in .htaccess)
 *
 * La usa Discord per i messaggi che arrivano dal sito. includes/get_pfp.php
 * risponde in WebP, o con una GIF animata, o rimandando altrove: per gli avatar
 * Discord documenta solo JPG, PNG e GIF. Qui esce sempre un PNG, da un indirizzo semplice che finisce per .png.
 *
 * Come get_pfp.php è pubblico e risponde sempre con un'immagine vera.
 */

define('CRIPSUM_NO_AUTH_COOKIES', true);
require_once __DIR__ . '/../../includes/avatar_thumbnail.php';

const CHAT_AVATAR_SIDE = 256;

function chat_avatar_send(string $path, int $seconds): void
{
    header('Content-Type: image/png');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: public, max-age=' . $seconds);
    readfile($path);
    exit;
}

/** Ritaglia al centro e riscrive come PNG. Falso se non è un'immagine leggibile. */
function chat_avatar_render(string $binary, string $target): bool
{
    $info = @getimagesizefromstring($binary);
    if (!$info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > AVATAR_THUMB_MAX_SOURCE_PIXELS) {
        return false;
    }
    $source = @imagecreatefromstring($binary);
    if (!$source) {
        return false;
    }
    $side = min($info[0], $info[1]);
    $image = imagecreatetruecolor(CHAT_AVATAR_SIDE, CHAT_AVATAR_SIDE);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagecopyresampled($image, $source, 0, 0, intdiv($info[0] - $side, 2), intdiv($info[1] - $side, 2),
        CHAT_AVATAR_SIDE, CHAT_AVATAR_SIDE, $side, $side);

    // Prima un file a parte: una richiesta contemporanea non deve leggerne metà.
    $tmp = $target . '.' . getmypid() . '.tmp';
    $ok = @imagepng($image, $tmp, 6) && @rename($tmp, $target);
    imagedestroy($image);
    imagedestroy($source);
    if (!$ok) {
        @unlink($tmp);
    }
    return $ok;
}

/** La foto caricata dall'utente: un file sotto uploads/, oppure i vecchi dati dentro il database. */
function chat_avatar_source(int $userId): ?string
{
    require __DIR__ . '/../../config/database.php';
    $stmt = $mysqli->prepare('SELECT profile_pic FROM utenti WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $value = (string)($stmt->get_result()->fetch_row()[0] ?? '');
    $stmt->close();

    if ($value === '' || preg_match('#^https?://#i', $value)) {
        return null;
    }
    if (!str_starts_with($value, '/uploads/')) {
        return $value;
    }
    $root = realpath(__DIR__ . '/../../uploads');
    $file = str_contains($value, "\0") ? false : realpath(__DIR__ . '/../..' . $value);
    if ($root === false || $file === false || !is_file($file)) {
        return null;
    }
    $inside = str_starts_with(str_replace('\\', '/', $file), rtrim(str_replace('\\', '/', $root), '/') . '/');
    return $inside ? (string)@file_get_contents($file) : null;
}

$dir = avatar_thumb_dir();
if (!is_dir($dir)) {
    @mkdir($dir, 0755, true);
}
$userId = max(0, (int)($_GET['id'] ?? 0));
// Una foto già preparata vale un'ora: un'ora dopo il cambio Discord ha quella nuova
// comunque, perché l'indirizzo porta l'ora dell'ultima modifica.
$file = $dir . '/discord_' . $userId . '.png';

if ($userId > 0 && is_file($file) && filemtime($file) > time() - 3600
    && (int)($_GET['t'] ?? 0) <= filemtime($file)) {
    chat_avatar_send($file, 86400);
}

if ($userId > 0) {
    try {
        $binary = chat_avatar_source($userId);
        if ($binary !== null && $binary !== '' && chat_avatar_render($binary, $file)) {
            chat_avatar_send($file, 86400);
        }
    } catch (Throwable $e) {
        error_log('[chat avatar] ' . $e->getMessage());
    }
}

$default = $dir . '/discord_0.png';
if (!is_file($default)) {
    chat_avatar_render((string)@file_get_contents(__DIR__ . '/../../img/abdul.jpg'), $default);
}
if (is_file($default)) {
    chat_avatar_send($default, 300);
}
http_response_code(404);
