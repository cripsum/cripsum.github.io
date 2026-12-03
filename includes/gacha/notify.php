<?php

/**
 * Quello che succede intorno a una pull, dopo il commit: achievement,
 * annuncio su Discord delle pull piu' rare, wishlist.
 *
 * Nessuna di queste funzioni lancia: una pull gia' salvata non deve mai
 * fallire per un premio o un messaggio che non parte.
 */

require_once __DIR__ . '/schema.php';

/* ── Achievement ──────────────────────────────────────────────────────── */

/**
 * Gli achievement che una pull può far scattare: casse aperte, personaggi
 * diversi, prime rarità, 50/50, pity, comuni di fila. Soglie e conti stanno
 * in includes/achievements.php, qui si chiede solo di rifarli per le due
 * sorgenti che una pull muove. Restituisce gli id appena sbloccati, per il
 * popup.
 */
function gacha_award_achievements(mysqli $mysqli, int $userId): array
{
    try {
        require_once __DIR__ . '/../achievements.php';
        return ach_sync($mysqli, $userId, ['collection', 'gacha']);
    } catch (Throwable $e) {
        error_log('[gacha achievement] ' . $e->getMessage());
        return [];
    }
}

/* ── Wishlist ─────────────────────────────────────────────────────────── */

/** Chi ottiene un personaggio lo toglie dalla sua wishlist. */
function gacha_wishlist_remove(mysqli $mysqli, int $userId, array $characterIds): void
{
    $characterIds = array_values(array_unique(array_filter(array_map('intval', $characterIds))));
    if (!$characterIds || !gacha_schema($mysqli)['wishlist']) {
        return;
    }
    try {
        $in = implode(',', $characterIds);
        $stmt = $mysqli->prepare("DELETE FROM utenti_wishlist WHERE utente_id = ? AND personaggio_id IN ($in)");
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('[gacha wishlist] ' . $e->getMessage());
    }
}

/**
 * Avvisa chi ha in wishlist un personaggio featured di un banner appena
 * partito. Non c'e' un cron: la funzione gira quando qualcuno apre la
 * lootbox o l'admin salva un banner, e ogni banner si avvisa una volta
 * sola (il flag avvisi_inviati si prende con un UPDATE atomico, cosi' due
 * richieste insieme non mandano il messaggio due volte).
 */
function gacha_wishlist_dispatch(mysqli $mysqli): void
{
    $schema = gacha_schema($mysqli);
    if (!$schema['v2'] || !$schema['wishlist'] || !gacha_has_col($mysqli, 'gacha_banner', 'avvisi_inviati')) {
        return;
    }

    try {
        $res = $mysqli->query(
            "SELECT id FROM gacha_banner
             WHERE avvisi_inviati = 0 AND attivo = 1
               AND (data_inizio IS NULL OR data_inizio <= NOW())
               AND (data_fine IS NULL OR data_fine >= NOW())
             LIMIT 5"
        );
        $pending = [];
        while ($res && ($row = $res->fetch_row())) {
            $pending[] = (int)$row[0];
        }
        if (!$pending) {
            return;
        }

        require_once __DIR__ . '/../reward_mail.php';
        require_once __DIR__ . '/../notification_prefs.php';
        require_once __DIR__ . '/banners.php';
        $banners = gacha_banners($mysqli);
        $chars = gacha_characters($mysqli);

        foreach ($pending as $bannerId) {
            $claim = $mysqli->prepare('UPDATE gacha_banner SET avvisi_inviati = 1 WHERE id = ? AND avvisi_inviati = 0');
            $claim->bind_param('i', $bannerId);
            $claim->execute();
            $mine = $claim->affected_rows > 0;
            $claim->close();
            if (!$mine) {
                continue;
            }

            $banner = null;
            foreach ($banners as $b) {
                if ((int)($b['id'] ?? 0) === $bannerId) {
                    $banner = $b;
                }
            }
            // Ogni nuovo banner: a chi lo vuole (Impostazioni → Notifiche).
            if ($banner) {
                gacha_notify_banner_new($mysqli, $banner, $chars);
            }

            if (!$banner || !$banner['featured']) {
                continue;
            }

            foreach ($banner['featured'] as $entry) {
                $character = $chars[(int)$entry['id']] ?? null;
                if (!$character) {
                    continue;
                }

                $stmt = $mysqli->prepare(
                    'SELECT w.utente_id FROM utenti_wishlist w
                     LEFT JOIN utenti_personaggi up ON up.utente_id = w.utente_id AND up.personaggio_id = w.personaggio_id
                     WHERE w.personaggio_id = ? AND up.utente_id IS NULL'
                );
                $characterId = (int)$character['id'];
                $stmt->bind_param('i', $characterId);
                $stmt->execute();
                $recipients = array_map(static fn($r) => (int)$r[0], $stmt->get_result()->fetch_all(MYSQLI_NUM));
                $stmt->close();
                if (!$recipients) {
                    continue;
                }

                $name = $character['nome'];
                $bannerIt = $banner['nome'];
                $bannerEn = $banner['nome_en'] ?: $banner['nome'];
                $key = rawurlencode($banner['key']);

                // Email e Poppy per chi li ha accesi; la posta solo a chi
                // non l'ha spenta (Impostazioni → Notifiche).
                $siteRecipients = $recipients;
                if (notif_ready($mysqli)) {
                    $siteRecipients = notif_filter_enabled($mysqli, $recipients, 'banner_wishlist', 'site');
                    foreach ($recipients as $recipientId) {
                        notif_send($mysqli, $recipientId, 'banner_wishlist', 'banner#' . $bannerId . ':char#' . $characterId, [
                            'title_it' => "$name è nel gacha!",
                            'title_en' => "$name is in the gacha!",
                            'text_it' => "Un personaggio della tua wishlist, $name, è appena arrivato come rate-up nel banner «{$bannerIt}».",
                            'text_en' => "A character from your wishlist, $name, just arrived as a rate-up in the «{$bannerEn}» banner.",
                            'path' => "lootbox?banner=$key",
                            'cta_it' => 'Apri la lootbox',
                            'cta_en' => 'Open the lootbox',
                        ]);
                    }
                }
                if (!$siteRecipients) {
                    continue;
                }
                cripsum_send_reward_mail(
                    $mysqli,
                    null,
                    $siteRecipients,
                    "$name è nel gacha!",
                    "$name is in the gacha!",
                    "Un personaggio della tua wishlist, $name, è appena arrivato come rate-up nel banner «{$bannerIt}». Lo trovi nella lootbox: /it/lootbox?banner=$key",
                    "A character from your wishlist, $name, just arrived as a rate-up in the «{$bannerEn}» banner. Find it in the lootbox: /en/lootbox?banner=$key",
                    [],
                    'system'
                );
            }
        }
    } catch (Throwable $e) {
        error_log('[gacha wishlist dispatch] ' . $e->getMessage());
    }
}

/**
 * «Nuovi banner» (Impostazioni → Notifiche): posta a chi l'ha accesa, email
 * e Poppy in coda per tutti quelli che li vogliono (l'email è accesa di
 * predefinito). La coda la smaltisce il timer del bot a lotti: un banner
 * nuovo non manda centinaia di email dalla pagina dell'admin.
 */
function gacha_notify_banner_new(mysqli $mysqli, array $banner, array $chars): void
{
    if (!notif_ready($mysqli) || empty($banner['id'])) {
        return;
    }
    try {
        $bannerId = (int)$banner['id'];
        $it = (string)$banner['nome'];
        $en = (string)($banner['nome_en'] ?: $banner['nome']);
        $names = [];
        foreach (array_slice($banner['featured'] ?? [], 0, 3) as $entry) {
            if (isset($chars[(int)$entry['id']])) {
                $names[] = (string)$chars[(int)$entry['id']]['nome'];
            }
        }
        $withIt = $names ? ' In rate-up: ' . implode(', ', $names) . '.' : '';
        $withEn = $names ? ' Rate-up: ' . implode(', ', $names) . '.' : '';
        $key = rawurlencode((string)$banner['key']);
        $payload = [
            'title_it' => "Nuovo banner: «{$it}»",
            'title_en' => "New banner: «{$en}»",
            'text_it' => "È appena partito il banner «{$it}» nella lootbox.$withIt",
            'text_en' => "The «{$en}» banner just started in the lootbox.$withEn",
            'path' => "lootbox?banner=$key",
            'cta_it' => 'Apri la lootbox',
            'cta_en' => 'Open the lootbox',
        ];
        $ref = 'banner#' . $bannerId;

        $res = $mysqli->query('SELECT u.id FROM utenti u WHERE u.isBannato = 0 AND ' . notif_audience_sql('banner_new', 'site'));
        $site = $res ? array_map(static fn($r) => (int)$r[0], $res->fetch_all(MYSQLI_NUM)) : [];
        if ($site) {
            cripsum_send_reward_mail($mysqli, null, $site, $payload['title_it'], $payload['title_en'], $payload['text_it'] . "\n\n/it/" . $payload['path'], $payload['text_en'] . "\n\n/en/" . $payload['path'], [], 'system');
        }
        notif_queue_audience($mysqli, 'banner_new', 'email', $ref, $payload);
        notif_queue_audience($mysqli, 'banner_new', 'dm', $ref, $payload);
    } catch (Throwable $e) {
        error_log('[gacha banner nuovo] ' . $e->getMessage());
    }
}

/* ── Annunci su Discord ───────────────────────────────────────────────── */

/**
 * Le pull segreto/theone si annunciano nel canale #gacha del server, tramite
 * il bot (endpoint /v1/announce, target logico "gacha"). Solo per chi ha il
 * profilo pubblico: un profilo privato non finisce in un canale pubblico.
 *
 * Gli annunci si mettono in coda e partono con gacha_flush_announcements()
 * dopo aver mandato la risposta, cosi' la pull non aspetta il bot.
 */
function gacha_queue_announcements(mysqli $mysqli, int $userId, array $banner, array $pulls, string $source = 'web', ?string $eventName = null): void
{
    $top = array_values(array_filter($pulls, static fn($p) => gacha_rarity_tier($p['character']['rarita']) >= 6));
    if (!$top) {
        return;
    }

    try {
        $schema = gacha_schema($mysqli);
        // Nell'annuncio si menziona solo chi ha collegato Discord davvero: un
        // ID scritto a mano nel profilo farebbe menzionare un'altra persona.
        $linkedDiscord = gacha_has_col($mysqli, 'utenti', 'discord_id') && gacha_has_col($mysqli, 'utenti', 'discord_username');
        $cols = 'username' . ($schema['visibility'] ? ', profile_visibility' : '')
            . ($linkedDiscord ? ', IF(COALESCE(LENGTH(discord_username), 0) > 0, discord_id, NULL) AS discord_id' : '');
        $stmt = $mysqli->prepare("SELECT $cols FROM utenti WHERE id = ? LIMIT 1");
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$user || (string)($user['profile_visibility'] ?? 'public') !== 'public') {
            return;
        }

        foreach ($top as $pull) {
            $GLOBALS['__gacha_announcements'][] = [
                'username' => (string)$user['username'],
                'discord_id' => (string)($user['discord_id'] ?? ''),
                'character' => $pull['character'],
                'banner' => $banner['nome'],
                'featured' => $pull['featured'],
                'is_new' => $pull['is_new'],
                'source' => $source,
                'evento' => $eventName,
            ];
        }
    } catch (Throwable $e) {
        error_log('[gacha announce] ' . $e->getMessage());
    }
}

/**
 * Chiude la risposta al browser (se il server lo permette) e poi manda gli
 * annunci in coda. Va chiamata come ultima cosa dagli endpoint di pull.
 */
function gacha_flush_announcements(): void
{
    $queue = $GLOBALS['__gacha_announcements'] ?? [];
    $GLOBALS['__gacha_announcements'] = [];
    if (!$queue || !function_exists('curl_init')) {
        return;
    }

    if (function_exists('fastcgi_finish_request')) {
        @fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
        @litespeed_finish_request();
    }

    require_once __DIR__ . '/../bot_client.php';

    foreach (array_slice($queue, 0, 5) as $item) {
        $c = $item['character'];
        $rarity = gacha_rarity_label($c['rarita'], 'it');
        $image = $c['img_url'] ? 'https://cripsum.com' . gacha_media($c['img_url'], '/img/') : null;
        $mention = $item['discord_id'] !== '' ? '<@' . $item['discord_id'] . '>' : '@' . $item['username'];
        $lines = [
            "$mention ha trovato **{$c['nome']}** ($rarity) nel banner **{$item['banner']}**!",
        ];
        if ($item['featured']) {
            $lines[] = '🌟 Rate-up vinto';
        }
        if ($item['is_new']) {
            $lines[] = '✨ Prima copia';
        }
        if (!empty($item['evento'])) {
            $lines[] = '⚡ Durante l\'evento **' . $item['evento'] . '**';
        }

        $payload = [
            'target' => 'gacha',
            'title' => '✦ ' . strtoupper($rarity) . ' ✦',
            'description' => implode("\n", $lines),
            'url' => 'https://cripsum.com/u/' . rawurlencode($item['username']),
            'color' => gacha_rarity_defs()[$c['rarita']]['color'] ?? '#a855f7',
            'image' => $image,
            'footer_text' => 'Cripsum Lootbox • ' . date('d/m/Y H:i'),
        ];

        $botBody = (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ch = curl_init(cripsum_bot_endpoint('/v1/announce'));
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => cripsum_bot_headers([], '/v1/announce', $botBody),
            CURLOPT_POSTFIELDS => $botBody,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
        ]);
        $response = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($status < 200 || $status >= 300) {
            error_log('[gacha announce] non pubblicato (' . $status . '): ' . (is_string($response) ? substr($response, 0, 200) : 'nessuna risposta'));
        }
    }
}
