<?php
require_once __DIR__ . '/bootstrap.php';

/**
 * Le immagini del pannello vanno in una sottocartella di img/ secondo da
 * dove si caricano (POST folder): negozio, merch/{collezione}, download,
 * gacha, personaggi, news, cosmetici (Shop Godos, con limiti piu' stretti).
 * Senza folder finiscono in img/ come prima.
 *
 * Anche gli SVG, ma ripuliti prima di salvarli (includes/svg_clean.php): si
 * scrive il file pulito, non quello arrivato. Non per i personaggi, che
 * finiscono anche nelle immagini generate dal server.
 *
 * Il primo livello e' una lista chiusa (ADMIN_MEDIA_FOLDERS, in
 * admin_media_helpers.php): img/ ha gia' cartelle con un significato
 * (badges, rewind, cripsumpedia) in cui il pannello non deve scrivere.
 */

function admin_upload_folder(string $folder): string
{
    $folder = trim($folder, " /");
    if ($folder === '') {
        return '';
    }

    $segments = explode('/', $folder);
    if (count($segments) > 2 || !in_array($segments[0], ADMIN_MEDIA_FOLDERS, true)) {
        admin_fail('Cartella di destinazione non valida.');
    }

    foreach ($segments as $segment) {
        if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,58}[a-z0-9])?$/', $segment)) {
            admin_fail('Cartella di destinazione non valida.');
        }
    }

    return implode('/', $segments) . '/';
}

/**
 * Anche gli audio possono andare in una sottocartella di audio/, una sola
 * e dalla lista chiusa ADMIN_AUDIO_FOLDERS (la musica dei player del team).
 * Senza folder finiscono in audio/ come prima.
 */
function admin_upload_audio_folder(string $folder): string
{
    $folder = trim($folder, " /");
    if ($folder === '') {
        return '';
    }

    if (!in_array($folder, ADMIN_AUDIO_FOLDERS, true)) {
        admin_fail('Cartella di destinazione non valida.');
    }

    return $folder . '/';
}

/**
 * I video possono andare in una sottocartella di vid/ dalla lista chiusa
 * ADMIN_VIDEO_FOLDERS (gli edit). Senza folder finiscono in vid/ come prima.
 */
function admin_upload_video_folder(string $folder): string
{
    $folder = trim($folder, " /");
    if ($folder === '') {
        return '';
    }

    if (!in_array($folder, ADMIN_VIDEO_FOLDERS, true)) {
        admin_fail('Cartella di destinazione non valida.');
    }

    return $folder . '/';
}

function admin_is_apng(string $path): bool
{
    $fh = @fopen($path, 'rb');
    if (!$fh) {
        return false;
    }
    $sig = fread($fh, 8);
    if ($sig !== "\x89PNG\r\n\x1a\n") {
        fclose($fh);
        return false;
    }
    $found = false;
    for ($i = 0; $i < 64 && !feof($fh); $i++) {
        $hdr = fread($fh, 8);
        if ($hdr === false || strlen($hdr) < 8) {
            break;
        }
        $len = unpack('N', substr($hdr, 0, 4))[1];
        $chunk = substr($hdr, 4, 4);
        if ($chunk === 'acTL') {
            $found = true;
            break;
        }
        if ($chunk === 'IDAT' || $chunk === 'IEND') {
            break;
        }
        if (fseek($fh, $len + 4, SEEK_CUR) !== 0) {
            break;
        }
    }
    fclose($fh);
    return $found;
}

function admin_is_animated_webp(string $path): bool
{
    $head = @file_get_contents($path, false, null, 0, 4096);
    if (!is_string($head) || strlen($head) < 21) {
        return false;
    }
    if (substr($head, 0, 4) !== 'RIFF' || substr($head, 8, 4) !== 'WEBP') {
        return false;
    }
    if (substr($head, 12, 4) === 'VP8X' && (ord($head[20]) & 0x02) !== 0) {
        return true;
    }
    return str_contains($head, 'ANIM');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    admin_fail('Metodo non consentito.', 405);
}

if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    $errCode = $_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE;
    admin_fail('Errore durante il caricamento del file (Codice: ' . $errCode . ').');
}

$file = $_FILES['file'];
$type = trim((string)($_POST['type'] ?? ''));

if ($type !== 'image' && $type !== 'audio' && $type !== 'video') {
    admin_fail('Tipo di media non specificato o non valido.');
}

if ($type === 'image') {
    $maxSize = 10 * 1024 * 1024;
} elseif ($type === 'audio') {
    $maxSize = 35 * 1024 * 1024;
} else {
    $maxSize = 100 * 1024 * 1024;
}

if ($file['size'] <= 0 || $file['size'] > $maxSize) {
    admin_fail('Il file supera la dimensione massima consentita.');
}

$allowedExtensions = [];
$targetDir = '';

$subFolder = '';

if ($type === 'image') {
    $subFolder = admin_upload_folder((string)($_POST['folder'] ?? ''));
    $allowedExtensions = str_starts_with($subFolder, 'personaggi') ? ['jpg', 'jpeg', 'png', 'gif', 'webp'] : ['jpg', 'jpeg', 'png', 'apng', 'gif', 'webp', 'svg'];
    $targetDir = __DIR__ . '/../../img/' . $subFolder;
} elseif ($type === 'audio') {
    $allowedExtensions = ['mp3', 'wav', 'ogg', 'm4a', 'aac'];
    $subFolder = admin_upload_audio_folder((string)($_POST['folder'] ?? ''));
    $targetDir = __DIR__ . '/../../audio/' . $subFolder;
} else {
    $subFolder = admin_upload_video_folder((string)($_POST['folder'] ?? ''));
    // Edit e clip del team si guardano nel player del browser: solo formati che sa leggere.
    $allowedExtensions = in_array($subFolder, ['edits/', 'esports/'], true) ? ['mp4', 'webm', 'mov', 'm4v'] : ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv'];
    $targetDir = __DIR__ . '/../../vid/' . $subFolder;
}

$origName = basename($file['name']);
$ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

// I cosmetici su misura dello Shop Godos (R8) girano su profili, chat e
// classifiche: file piccoli e solo formati che ogni browser legge.
$isAnimImg = $type === 'image' && (
    $ext === 'gif'
    || $ext === 'apng'
    || ($ext === 'png' && admin_is_apng($file['tmp_name']))
    || ($ext === 'webp' && admin_is_animated_webp($file['tmp_name']))
);
$cosmetic = $subFolder === 'cosmetici/';
if ($cosmetic) {
    if ($type === 'video') {
        $allowedExtensions = ['mp4', 'webm'];
    }
    $cosmeticMax = $type === 'video' ? 8 : ($isAnimImg ? 4 : 2);
    if ($type === 'audio' || $file['size'] > $cosmeticMax * 1024 * 1024) {
        admin_fail($type === 'video' ? 'Video dei cosmetici: al massimo 8 MB.' : ($isAnimImg ? 'GIF/APNG dei cosmetici: al massimo 4 MB.' : 'Immagini dei cosmetici: al massimo 2 MB.'));
    }
}

// La musica delle stanze di GODO! suona in loop al tavolo: formati che ogni browser legge, al massimo 15 MB.
if ($type === 'audio' && $subFolder === 'godo/') {
    $allowedExtensions = ['mp3', 'ogg', 'm4a'];
    if ($file['size'] > 15 * 1024 * 1024) {
        admin_fail('Musica di GODO!: al massimo 15 MB (mp3, ogg o m4a).');
    }
}

// Le emoji custom finiscono nelle chat e nelle reazioni: GIF/animate fino a 5 MB, statiche fino a 3 MB.
if ($subFolder === 'emojis/') {
    $emojiMax = $isAnimImg ? 5 : 3;
    if ($type !== 'image' || $file['size'] > $emojiMax * 1024 * 1024) {
        admin_fail($isAnimImg ? 'GIF/immagini animate per le emoji: al massimo 5 MB.' : 'Immagini statiche per le emoji: al massimo 3 MB.');
    }
}

// Gli sticker custom nelle chat: GIF/animate fino a 6 MB, statici fino a 4 MB.
if ($subFolder === 'stickers/') {
    $stickerMax = $isAnimImg ? 6 : 4;
    if ($type !== 'image' || $file['size'] > $stickerMax * 1024 * 1024) {
        admin_fail($isAnimImg ? 'GIF/immagini animate per gli sticker: al massimo 6 MB.' : 'Immagini statiche per gli sticker: al massimo 4 MB.');
    }
}

if (!in_array($ext, $allowedExtensions, true)) {
    admin_fail('Estensione file non consentita.');
}

// SVG: si legge, si ripulisce e si salva la versione pulita (niente controllo MIME:
// finfo lo chiama in tanti modi diversi; conta che il contenuto sia un SVG vero).
$svgClean = null;
if ($ext === 'svg') {
    require_once __DIR__ . '/../../includes/svg_clean.php';
    if ($file['size'] > CRIPSUM_SVG_MAX) {
        admin_fail('SVG: al massimo 1 MB.');
    }
    $svgClean = cripsum_svg_clean((string)@file_get_contents($file['tmp_name']));
    if ($svgClean === null) {
        admin_fail('Questo SVG non si legge: salvalo di nuovo come «SVG semplice» e riprova.');
    }
}

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);

if ($svgClean !== null) {
    // gia' controllato sopra
} elseif ($type === 'image') {
    $allowedMimes = ['image/jpeg', 'image/png', 'image/apng', 'image/gif', 'image/webp'];
    if (!in_array($mimeType, $allowedMimes, true)) {
        admin_fail('Tipo MIME dell\'immagine non valido.');
    }
} elseif ($type === 'audio') {
    $isAudioMime = str_starts_with($mimeType, 'audio/') || $mimeType === 'application/octet-stream' || $mimeType === 'application/x-zip-compressed';
    if (!$isAudioMime) {
        admin_fail('Tipo MIME audio non valido.');
    }
} else {
    $isVideoMime = str_starts_with($mimeType, 'video/') || $mimeType === 'application/octet-stream';
    if (!$isVideoMime) {
        admin_fail('Tipo MIME video non valido.');
    }
}

$sanitizedName = preg_replace('/[^a-zA-Z0-9_\-\.]/', '', pathinfo($origName, PATHINFO_FILENAME));
$sanitizedName = substr($sanitizedName, 0, 100);
if ($sanitizedName === '') {
    $sanitizedName = 'media_' . time();
}
if ($cosmetic) {
    // I cosmetici accettano solo nomi minuscoli (includes/cosmetics/design.php).
    $sanitizedName = strtolower($sanitizedName);
}

$finalFilename = time() . '_' . $sanitizedName . '.' . $ext;
$targetPath = $targetDir . $finalFilename;

if (!is_dir($targetDir)) {
    if (!mkdir($targetDir, 0755, true)) {
        admin_fail('Impossibile creare la cartella di destinazione sul server.', 500);
    }
}

if ($svgClean !== null) {
    if (!is_uploaded_file($file['tmp_name']) || file_put_contents($targetPath, $svgClean, LOCK_EX) === false) {
        admin_fail('Errore nel salvare il file sul server.', 500);
    }
    @unlink($file['tmp_name']);
} elseif (!move_uploaded_file($file['tmp_name'], $targetPath)) {
    admin_fail('Errore nel salvare il file sul server.', 500);
}

admin_log($mysqli, (int)$adminUser['id'], 'upload_media', null, [
    'filename' => $subFolder . $finalFilename,
    'type' => $type
]);

// filename resta relativo alla cartella del tipo (img/, audio/, vid/), come
// prima: i personaggi lo salvano cosi' e le pagine ci mettono davanti /img/.
$baseUrl = ['image' => '/img/', 'audio' => '/audio/', 'video' => '/vid/'][$type];

admin_ok([
    'message' => 'File caricato con successo.',
    'filename' => $subFolder . $finalFilename,
    'url' => $baseUrl . $subFolder . $finalFilename,
    'is_animated' => $isAnimImg,
]);
