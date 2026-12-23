<?php
/**
 * Cosa sta facendo su Discord chi ha il profilo. Lo include profile.php e lo
 * richiama ogni 30 secondi assets/js/profile.js; il riquadro lo disegna
 * includes/discord_widget.php. Se i dati non ci sono non stampa niente, e la
 * card il riquadro non lo mostra.
 */
require_once __DIR__ . '/discord_widget.php';

$discord_id = $discordProfileId ?? ($_GET['discordId'] ?? '');
$discord_id = is_string($discord_id) ? trim($discord_id) : '';
// Il profilo passa la sua lingua e l'aspetto scelto; quando il riquadro si
// aggiorna li manda profile.js.
$discordEn = ($discordLang ?? ($_GET['lang'] ?? 'it')) === 'en';
$discordLook = $discordLook ?? ($_GET['look'] ?? '');
$discordLook = in_array($discordLook, PROFILE_CARD_DISCORD, true) ? $discordLook : PROFILE_CARD_DEFAULTS['dc'];

function getDiscordPresence(string $discord_id): ?array
{
    if (!preg_match('/^\d{15,25}$/', $discord_id)) {
        return null;
    }

    if (!function_exists('curl_init')) {
        return null;
    }

    // 1. Prova con il bot personalizzato su Render.
    // Usiamo un timeout basso (2s) così se il bot è in sleep su Render il sito non si blocca e passa subito al fallback.
    $customUrl = 'https://api.cripsum.com/v1/users/' . rawurlencode($discord_id);
    $ch = curl_init($customUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT => 3,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_USERAGENT => 'CripsumBio/2.0',
    ]);

    $response = curl_exec($ch);
    $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response && $statusCode === 200) {
        $decoded = json_decode($response, true);
        if (is_array($decoded) && !empty($decoded['success'])) {
            $decoded['source'] = 'custom_bot';
            return $decoded;
        }
    }

    // 2. Fallback su Lanyard ufficiale se il bot personalizzato fallisce o va in timeout
    $lanyardUrl = 'https://api.lanyard.rest/v1/users/' . rawurlencode($discord_id);
    $ch = curl_init($lanyardUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_USERAGENT => 'CripsumBio/2.0',
    ]);

    $response = curl_exec($ch);
    $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response && $statusCode === 200) {
        $decoded = json_decode($response, true);
        if (is_array($decoded)) {
            $decoded['source'] = 'lanyard';
            return $decoded;
        }
    }

    return null;
}

$data = getDiscordPresence($discord_id);
echo discord_widget_html(is_array($data['data'] ?? null) ? $data['data'] : null, $discordLook, $discordEn);
