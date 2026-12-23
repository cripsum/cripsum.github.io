<?php

declare(strict_types=1);

/**
 * I disegni dei badge personalizzati (custom_badges) che non hanno
 * un'immagine loro.
 *
 * Prima si vedevano con un simbolo generico di Font Awesome. Qui ogni badge
 * senza immagine trova il suo disegno, in quest'ordine:
 *   1. Premium (id 5) e chi regala Premium (id 11), che assegna il codice;
 *   2. il simbolo scelto dallo staff (fa-crown -> la corona disegnata);
 *   3. il tipo del badge (staff, verificato, …);
 *   4. senza simbolo, la medaglia.
 * Un'immagine caricata dallo staff vince sempre. Un simbolo che non e' in
 * elenco (i marchi, come Discord, e quelli senza un disegno vicino) resta
 * com'e', invece di diventare un disegno che non c'entra.
 *
 * I disegni stanno in img/badges/; per aggiungerne uno basta il file .svg e
 * una riga in BADGE_ART_ICONS.
 */
const PREMIUM_BADGE_ID = 5;
const PREMIUM_GIFTER_BADGE_ID = 11;
/** Da aumentare quando si ritocca un disegno: i browser tengono il vecchio per una settimana. */
const BADGE_ART_VERSION = '2';

const BADGE_ART_IDS = [
    PREMIUM_BADGE_ID => 'premium.svg',
    PREMIUM_GIFTER_BADGE_ID => 'badges/regalo.svg?v=' . BADGE_ART_VERSION,
];

/** Disegno => i simboli di Font Awesome (nomi vecchi e nuovi) che sostituisce. */
const BADGE_ART_ICONS = [
    'staff' => ['shield', 'shield-halved', 'shield-alt', 'user-shield', 'user-tie', 'id-badge', 'person-military-pointing', 'building-shield'],
    'verificato' => ['circle-check', 'check-circle', 'check', 'certificate', 'badge-check', 'user-check', 'check-double', 'thumbs-up', 'stamp'],
    'developer' => ['code', 'laptop-code', 'terminal', 'code-branch', 'file-code', 'laptop', 'computer', 'desktop', 'keyboard', 'database', 'server', 'microchip'],
    'artista' => ['palette', 'paintbrush', 'paint-brush', 'brush', 'paint-roller', 'pen-nib', 'pencil', 'pen', 'image', 'images', 'wand-magic-sparkles', 'camera', 'camera-retro'],
    'regalo' => ['gift', 'gifts', 'box-open', 'hand-holding-heart', 'hand-holding-dollar', 'hand-holding-usd', 'circle-dollar-to-slot', 'donate'],
    'corona' => ['crown', 'chess-king', 'chess-queen'],
    'stella' => ['star', 'star-half-stroke', 'ranking-star', 'wand-sparkles'],
    'medaglia' => ['medal', 'award', 'ribbon'],
    'trofeo' => ['trophy', 'flag-checkered'],
    'cuore' => ['heart', 'heart-pulse', 'heartbeat', 'kiss-wink-heart', 'face-kiss-wink-heart'],
    'gruppo' => ['users', 'user-group', 'user-friends', 'people-group', 'handshake', 'handshake-angle', 'handshake-simple', 'hands-helping', 'people-roof'],
    'fiamma' => ['fire', 'fire-flame-curved', 'fire-alt', 'fire-flame-simple', 'burn', 'meteor'],
    'fulmine' => ['bolt', 'bolt-lightning', 'plug', 'plug-circle-bolt', 'cloud-bolt'],
    'attrezzi' => ['screwdriver-wrench', 'tools', 'hammer', 'wrench', 'screwdriver', 'gear', 'cog', 'gears', 'cogs', 'helmet-safety', 'hard-hat', 'trowel'],
    'insetto' => ['bug', 'bugs', 'bug-slash'],
    'provetta' => ['flask', 'flask-vial', 'vial', 'vials', 'vial-circle-check', 'microscope', 'atom', 'dna'],
    'gamepad' => ['gamepad', 'dice', 'dice-d20', 'dice-d6', 'puzzle-piece'],
    'robot' => ['robot'],
    'fantasma' => ['ghost'],
    'teschio' => ['skull', 'skull-crossbones', 'book-skull'],
    'razzo' => ['rocket', 'shuttle-space', 'space-shuttle', 'user-astronaut', 'satellite'],
    'nota' => ['music', 'headphones', 'headphones-simple', 'headphones-alt', 'compact-disc', 'record-vinyl', 'guitar', 'drum', 'microphone', 'microphone-lines'],
    'ciak' => ['film', 'clapperboard', 'video', 'photo-film', 'photo-video', 'scissors', 'cut', 'circle-play', 'play-circle', 'play', 'tv'],
    'libro' => ['book', 'book-open', 'book-open-reader', 'book-bookmark', 'bookmark', 'graduation-cap', 'feather', 'feather-pointed', 'feather-alt', 'scroll', 'newspaper'],
    'megafono' => ['bullhorn', 'bell', 'tower-broadcast', 'broadcast-tower', 'comment', 'comments', 'comment-dots'],
    'diamante' => ['gem', 'diamond'],
    'luna' => ['moon', 'cloud-moon'],
    'martelletto' => ['gavel', 'scale-balanced', 'balance-scale', 'user-slash', 'ban', 'user-gear', 'user-cog'],
    'orologio' => ['clock', 'hourglass', 'hourglass-half', 'hourglass-end', 'stopwatch', 'clock-rotate-left', 'history', 'calendar', 'calendar-days', 'calendar-check', 'cake-candles', 'birthday-cake'],
    'moneta' => ['coins', 'sack-dollar', 'money-bill', 'money-bill-wave', 'dollar-sign', 'euro-sign', 'piggy-bank'],
    'germoglio' => ['seedling', 'leaf', 'clover', 'tree', 'spa', 'user-plus'],
    'drago' => ['dragon'],
    'zampa' => ['paw', 'cat', 'dog'],
    'bersaglio' => ['bullseye', 'crosshairs', 'gun', 'location-crosshairs'],
];

/** Il tipo del badge, per chi ha un simbolo che non e' in elenco. */
const BADGE_ART_TYPES = [
    'staff' => 'staff', 'verified' => 'verificato', 'developer' => 'developer', 'artist' => 'artista', 'rare' => 'diamante',
];

/** «fa-solid fa-crown» => «crown»; stringa vuota se non c'e' un simbolo. */
function badge_art_icon_name(?string $icon): string
{
    foreach (preg_split('/\s+/', strtolower(trim((string)$icon))) ?: [] as $token) {
        if (str_starts_with($token, 'fa-')
            && !preg_match('/^fa-(solid|regular|light|thin|duotone|sharp|brands|classic|fw|xs|sm|lg|xl|2xs|2xl|\d+x|spin|pulse|beat|bounce|fade|shake|flip.*|rotate-.*)$/', $token)) {
            return substr($token, 3);
        }
    }

    return '';
}

/**
 * L'immagine di un badge personalizzato, com'e' scritta nel database
 * (relativa a /img/): la sua, oppure il disegno; stringa vuota se resta solo
 * il simbolo.
 */
function badge_art_image(int $customBadgeId, ?string $image, ?string $icon = null, ?string $type = null): string
{
    static $byIcon = null;
    $image = trim((string)$image);
    if ($image !== '' || $customBadgeId <= 0) {
        return $image;
    }
    if (isset(BADGE_ART_IDS[$customBadgeId])) {
        return BADGE_ART_IDS[$customBadgeId];
    }
    if ($byIcon === null) {
        $byIcon = [];
        foreach (BADGE_ART_ICONS as $art => $names) {
            $byIcon += array_fill_keys($names, $art);
        }
    }
    $name = badge_art_icon_name($icon);
    $art = $byIcon[$name] ?? BADGE_ART_TYPES[(string)$type] ?? ($name === '' ? 'medaglia' : '');

    return $art === '' ? '' : 'badges/' . $art . '.svg?v=' . BADGE_ART_VERSION;
}

/** La mappa per il pannello: [simbolo => indirizzo del disegno] e [id => indirizzo]. */
function badge_art_map(): array
{
    $icons = [];
    foreach (BADGE_ART_ICONS as $art => $names) {
        $icons += array_fill_keys($names, '/img/badges/' . $art . '.svg?v=' . BADGE_ART_VERSION);
    }

    return ['icons' => $icons, 'ids' => array_map(static fn(string $file): string => '/img/' . $file, BADGE_ART_IDS)];
}

/** Le righe dei badge del profilo (badge_source, id, img_url, icon, badge_type) con il disegno al suo posto. */
function badge_art_rows(array $rows): array
{
    foreach ($rows as &$row) {
        if (($row['badge_source'] ?? '') === 'custom') {
            $row['img_url'] = badge_art_image((int)$row['id'], $row['img_url'] ?? null, $row['icon'] ?? null, $row['badge_type'] ?? null);
        }
    }
    unset($row);

    return $rows;
}
