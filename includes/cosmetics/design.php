<?php

declare(strict_types=1);

/**
 * Shop Godos — i cosmetici «su misura» (R8): fatti dal pannello con foto,
 * GIF, video, colori e forme, senza scrivere codice.
 *
 * Un pezzo su misura ha il modello COSM_DESIGN_TEMPLATE e una descrizione
 * (cosmetic_items.params, JSON: la colonna prevista dal piano B1 per i parametri) che passa SEMPRE da cosm_design_clean():
 * solo valori di liste chiuse, numeri nei limiti, colori #rrggbb e file delle
 * cartelle del pannello (img/cosmetici, vid/cosmetici). La stessa
 * descrizione ripulita viaggia nel render ('d') e diventa markup con le
 * funzioni qui sotto. assets/cosmetics/cosmetics.js fa le stesse cose in JS:
 * le due vanno cambiate insieme.
 *
 * Chiavi corte, per tipo (vedi cosm_design_clean):
 *   frame       m (img|vid|shape), src, mo, un, sc, bd, ed, fb, sh, c[], th, gp; dc[0..4] = immagini attorno alla
 *               foto: src, x e y (centro dal centro della foto, % del diametro), s (grandezza, % del diametro),
 *               r (gradi), f (specchiata), z (front|back: davanti o dietro la foto), mo (none|float|sway|spin)
 *   name_style  fl (solid|grad|img), c[1..4], an, src, gl+glc (bagliore), ol+olc (contorno), sd+sdc (ombra),
 *               mo (none|flow|shine|pulse|flicker|glitch), wt, it, ls, up: tutto insieme
 *   title       sh, bg (solid|grad|img), c[1..2], ink, ed, src, ic (none|icon|img), icn, ics, mo
 *   chat_flair  bg, c[1..2], src, ink, ed, ra, bw, ar
 *   card_theme  src, fit, op, bl, bo, c[1..2]
 *   card_sleeve bg (solid|grad|img), c[1..3], an, src, fit (cover|contain), sc, op; pt (none|dots|grid|diamonds|stripes|waves|stars),
 *               pc, po; bd (solid|double|glow|dashed|none), bc, bw; em (godo|none|img), emi, es; mo (none|shine|holo|pulse|glitch|sparkle)
 *   profile_fx  k (particles|video), sp[1..3], mv, n, sz, ve, ro, src, op
 *   entrance    src, rv, c[1], du
 * I video si muovono solo sul profilo: in chat, nelle righe e nelle tessere
 * c'e' il colore di riserva (scelta del proprietario, 5/12/2026).
 */

const COSM_DESIGN_TEMPLATE = 'su_misura';
const COSM_DESIGN_IMG = ['png', 'apng', 'gif', 'webp', 'jpg', 'jpeg', 'svg'];
const COSM_DESIGN_VID = ['mp4', 'webm'];
/** Immagini attorno alla foto in una cornice su misura (6 dicembre: es. un pteranodonte in alto a destra, un po' fuori). */
const COSM_DESIGN_DECOR_MAX = 4;

final class CosmDesignError extends RuntimeException
{
}

/** Un file del pannello per i cosmetici, o null. $kind: img, vid o any. */
function cosm_design_url($value, string $kind = 'img'): ?string
{
    $url = trim((string)$value);
    $exts = $kind === 'vid' ? COSM_DESIGN_VID : ($kind === 'any' ? array_merge(COSM_DESIGN_IMG, COSM_DESIGN_VID) : COSM_DESIGN_IMG);
    $dir = $kind === 'vid' ? 'vid' : ($kind === 'any' ? '(?:img|vid)' : 'img');
    if (!preg_match('#^/' . $dir . '/cosmetici/[a-z0-9][a-z0-9._-]{0,150}\.(' . implode('|', $exts) . ')$#', $url) || str_contains($url, '..')) {
        return null;
    }
    // Un'immagine non sta in vid/ e un video non sta in img/.
    $ext = strtolower(pathinfo($url, PATHINFO_EXTENSION));
    if (str_starts_with($url, '/img/') !== in_array($ext, COSM_DESIGN_IMG, true)) {
        return null;
    }
    return $url;
}

function cosm_design_is_video(string $url): bool
{
    return in_array(strtolower(pathinfo($url, PATHINFO_EXTENSION)), COSM_DESIGN_VID, true);
}

function cosm_design_hex($value): ?string
{
    $v = strtolower(trim((string)$value));
    return preg_match('/^#[0-9a-f]{6}$/', $v) ? $v : null;
}

/** Colori: solo #rrggbb, da $min a $max. */
function cosm_design_colors($value, int $min, int $max, bool $strict, string $label): array
{
    $out = [];
    foreach (is_array($value) ? $value : [] as $c) {
        if (($hex = cosm_design_hex($c)) !== null) {
            $out[] = $hex;
        } elseif ($strict) {
            throw new CosmDesignError("$label: colore non valido.");
        }
    }
    $out = array_slice($out, 0, $max);
    if (count($out) < $min) {
        if ($strict) {
            throw new CosmDesignError("$label: servono almeno $min colori.");
        }
        return [];
    }
    return $out;
}

function cosm_design_pick($value, array $allowed, string $default, bool $strict = false, string $label = 'Scelta')
{
    if (in_array($value, $allowed, true)) {
        return $value;
    }
    if ($strict && $value !== null && $value !== '') {
        throw new CosmDesignError("$label non valida.");
    }
    return $default;
}

function cosm_design_int($value, int $min, int $max, int $default): int
{
    if (!is_numeric($value)) {
        return $default;
    }
    return max($min, min($max, (int)round((float)$value)));
}

/** Un file obbligatorio: in modo stretto la sua mancanza e' un errore. */
function cosm_design_need(?string $url, bool $strict, string $label): ?string
{
    if ($url === null && $strict) {
        throw new CosmDesignError("$label: carica il file (dalla cartella dei cosmetici).");
    }
    return $url;
}

/**
 * La descrizione ripulita di un pezzo su misura, o null se non e' valida.
 * $strict (pannello): lancia CosmDesignError con un messaggio da mostrare.
 */
function cosm_design_clean(string $slot, $raw, bool $strict = false): ?array
{
    if (is_string($raw)) {
        $raw = json_decode($raw, true);
    }
    if (!is_array($raw)) {
        if ($strict) {
            throw new CosmDesignError('Aspetto su misura mancante.');
        }
        return null;
    }
    $p = static fn(string $k, array $allowed, string $def, string $label) => cosm_design_pick($raw[$k] ?? null, $allowed, $def, $strict, $label);
    $d = [];
    switch ($slot) {
        case 'frame':
            $d['m'] = $p('m', ['img', 'vid', 'shape'], 'shape', 'Sorgente');
            if ($d['m'] === 'img') {
                $d['src'] = cosm_design_need(cosm_design_url($raw['src'] ?? '', 'img'), $strict, 'Immagine della cornice');
                $d['mo'] = $p('mo', ['none', 'slow', 'spin', 'pulse'], 'none', 'Movimento');
                $d['un'] = !empty($raw['un']) ? 1 : 0;
                $d['sc'] = cosm_design_int($raw['sc'] ?? 130, 100, 500, 130);
            } elseif ($d['m'] === 'vid') {
                $d['src'] = cosm_design_need(cosm_design_url($raw['src'] ?? '', 'vid'), $strict, 'Video della cornice');
                $d['bd'] = cosm_design_int($raw['bd'] ?? 16, 6, 30, 16);
                $d['ed'] = $p('ed', ['none', 'white', 'color'], 'white', 'Filo sui bordi');
            } else {
                $d['sh'] = $p('sh', ['filo', 'doppio', 'tratteggio', 'puntini', 'bagliore', 'sfumatura', 'nessuna'], 'filo', 'Forma');
                $d['c'] = cosm_design_colors($raw['c'] ?? [], 1, 3, $strict, 'Colori');
                $d['th'] = cosm_design_int($raw['th'] ?? 4, 1, 14, 4);
                $d['gp'] = cosm_design_int($raw['gp'] ?? 2, 0, 10, 2);
                $d['mo'] = $p('mo', ['none', 'spin', 'pulse', 'spark'], 'none', 'Movimento');
            }
            $d['fb'] = cosm_design_hex($raw['fb'] ?? '') ?? ($d['c'][0] ?? '#f5f5f7');
            // Le immagini attorno alla foto: dove vuoi, anche un po' fuori dal bordo, davanti o dietro la foto.
            $decor = [];
            foreach (array_slice(is_array($raw['dc'] ?? null) ? array_values($raw['dc']) : [], 0, COSM_DESIGN_DECOR_MAX) as $i => $dc) {
                if (!is_array($dc)) {
                    continue;
                }
                $src = cosm_design_url($dc['src'] ?? '', 'img');
                if ($src === null) {
                    if ($strict) {
                        throw new CosmDesignError('Immagine attorno alla foto n. ' . ($i + 1) . ': manca il file.');
                    }
                    continue;
                }
                $decor[] = [
                    'src' => $src,
                    'x' => cosm_design_int($dc['x'] ?? 60, -130, 130, 60),
                    'y' => cosm_design_int($dc['y'] ?? -60, -130, 130, -60),
                    's' => cosm_design_int($dc['s'] ?? 55, 10, 500, 55),
                    'r' => cosm_design_int($dc['r'] ?? 0, -180, 180, 0),
                    'f' => !empty($dc['f']) ? 1 : 0,
                    'z' => cosm_design_pick($dc['z'] ?? null, ['front', 'back'], 'front', false),
                    'mo' => cosm_design_pick($dc['mo'] ?? null, ['none', 'float', 'sway', 'spin'], 'none', false),
                ];
            }
            if ($decor) {
                $d['dc'] = $decor;
            }
            break;
        case 'name_style':
            // Tutto si combina (richiesta del proprietario, 5/12/2026): riempimento + bagliore + contorno
            // + ombra + movimento + stile delle lettere, per esempio sfumatura e bagliore insieme.
            $d['fl'] = $p('fl', ['solid', 'grad', 'img'], 'grad', 'Riempimento');
            $d['c'] = cosm_design_colors($raw['c'] ?? [], $d['fl'] === 'solid' ? 1 : 2, 4, $strict, 'Colori del nome');
            $d['an'] = cosm_design_int($raw['an'] ?? 100, 0, 360, 100);
            if ($d['fl'] === 'img') {
                $d['src'] = cosm_design_need(cosm_design_url($raw['src'] ?? '', 'img'), $strict, 'Immagine nelle lettere');
            }
            $d['gl'] = cosm_design_int($raw['gl'] ?? 0, 0, 100, 0);              // bagliore: 0 = spento
            $d['glc'] = cosm_design_hex($raw['glc'] ?? '') ?? ($d['c'][0] ?? '#ffffff');
            $d['ol'] = cosm_design_int($raw['ol'] ?? 0, 0, 3, 0);               // contorno in px
            $d['olc'] = cosm_design_hex($raw['olc'] ?? '') ?? '#000000';
            $d['sd'] = cosm_design_int($raw['sd'] ?? 0, 0, 4, 0);               // ombra (profondita' in px)
            $d['sdc'] = cosm_design_hex($raw['sdc'] ?? '') ?? '#000000';
            $d['mo'] = $p('mo', ['none', 'flow', 'shine', 'pulse', 'flicker', 'glitch'], 'none', 'Movimento');
            $d['wt'] = cosm_design_pick((string)($raw['wt'] ?? ''), ['400', '600', '800', '900'], '800', false);
            $d['it'] = !empty($raw['it']) ? 1 : 0;                               // corsivo
            $d['ls'] = cosm_design_int($raw['ls'] ?? 0, -4, 20, 0);              // spaziatura in centesimi di em
            $d['up'] = !empty($raw['up']) ? 1 : 0;                               // tutto maiuscolo
            break;
        case 'title':
            $d['sh'] = $p('sh', ['pill', 'plate', 'ribbon', 'outline'], 'plate', 'Forma');
            $d['bg'] = $p('bg', ['solid', 'grad', 'img'], 'solid', 'Sfondo');
            $d['c'] = cosm_design_colors($raw['c'] ?? [], 1, 2, $strict, 'Colori dello sfondo');
            $d['ink'] = cosm_design_hex($raw['ink'] ?? '') ?? '#ffffff';
            $d['ed'] = cosm_design_hex($raw['ed'] ?? '') ?? ($d['c'][0] ?? '#ffffff');
            if ($d['bg'] === 'img') {
                $d['src'] = cosm_design_need(cosm_design_url($raw['src'] ?? '', 'img'), $strict, 'Immagine dello sfondo');
            }
            $d['ic'] = $p('ic', ['none', 'icon', 'img'], 'none', 'Icona');
            if ($d['ic'] === 'icon') {
                $icn = trim((string)($raw['icn'] ?? ''));
                if (!preg_match('/^fa-(solid|regular|brands) fa-[a-z0-9-]{1,40}$/', $icn)) {
                    if ($strict) {
                        throw new CosmDesignError('Icona: scrivi un nome come «fa-solid fa-crown».');
                    }
                    $d['ic'] = 'none';
                } else {
                    $d['icn'] = $icn;
                }
            } elseif ($d['ic'] === 'img') {
                $d['ics'] = cosm_design_need(cosm_design_url($raw['ics'] ?? '', 'img'), $strict, 'Immagine dell\'icona');
            }
            $d['mo'] = $p('mo', ['none', 'sheen', 'glow'], 'none', 'Movimento');
            break;
        case 'chat_flair':
            $d['bg'] = $p('bg', ['solid', 'grad', 'img'], 'solid', 'Sfondo della bolla');
            $d['c'] = cosm_design_colors($raw['c'] ?? [], 1, 2, $strict, 'Colori della bolla');
            if ($d['bg'] === 'img') {
                $d['src'] = cosm_design_need(cosm_design_url($raw['src'] ?? '', 'img'), $strict, 'Immagine della bolla');
            }
            $d['ink'] = cosm_design_hex($raw['ink'] ?? '') ?? '#ffffff';
            $d['ed'] = cosm_design_hex($raw['ed'] ?? '') ?? ($d['c'][0] ?? '#ffffff');
            $d['ra'] = cosm_design_int($raw['ra'] ?? 16, 4, 24, 16);
            $d['bw'] = cosm_design_int($raw['bw'] ?? 1, 0, 3, 1);
            $d['ar'] = $p('ar', ['none', 'sweep', 'flash'], 'none', 'Arrivo del messaggio');
            break;
        case 'card_theme':
            $d['src'] = cosm_design_need(cosm_design_url($raw['src'] ?? '', 'any'), $strict, 'Trama della card');
            $d['fit'] = $p('fit', ['cover', 'tile'], 'cover', 'Come si stende');
            $d['op'] = cosm_design_int($raw['op'] ?? 35, 5, 100, 35);
            $d['bl'] = cosm_design_int($raw['bl'] ?? 0, 0, 10, 0);
            $d['bo'] = $p('bo', ['none', 'solid', 'grad'], 'none', 'Bordo');
            $d['c'] = cosm_design_colors($raw['c'] ?? [], 0, 2, $strict, 'Colori del bordo');
            if ($d['bo'] !== 'none' && !$d['c']) {
                $d['c'] = ['#f5f5f7'];
            }
            break;
        case 'card_sleeve':
            // GODO!: il retro delle carte. Sfondo (tinta, sfumatura, immagine), trama, bordo, emblema, effetto.
            $d['bg'] = $p('bg', ['solid', 'grad', 'img'], 'grad', 'Sfondo');
            $d['c'] = cosm_design_colors($raw['c'] ?? [], 0, 3, $strict, 'Colori dello sfondo') ?: ['#15161a', '#2a2d35'];
            if ($d['bg'] === 'grad' && count($d['c']) < 2) {
                $d['c'][] = '#0a0a0b';
            }
            $d['an'] = cosm_design_int($raw['an'] ?? 135, 0, 360, 135);
            if ($d['bg'] === 'img') {
                $d['src'] = cosm_design_need(cosm_design_url($raw['src'] ?? '', 'img'), $strict, 'Immagine della sleeve');
                $d['fit'] = $p('fit', ['cover', 'contain'], 'cover', 'Come sta l\'immagine');
                $d['sc'] = cosm_design_int($raw['sc'] ?? 100, 50, 200, 100);
                $d['op'] = cosm_design_int($raw['op'] ?? 0, 0, 90, 0);
            }
            $d['pt'] = $p('pt', ['none', 'dots', 'grid', 'diamonds', 'stripes', 'waves', 'stars'], 'none', 'Trama');
            if ($d['pt'] !== 'none') {
                $d['pc'] = cosm_design_hex($raw['pc'] ?? '') ?? '#ffffff';
                $d['po'] = cosm_design_int($raw['po'] ?? 18, 4, 70, 18);
            }
            $d['bd'] = $p('bd', ['solid', 'double', 'glow', 'dashed', 'none'], 'solid', 'Bordo');
            if ($d['bd'] !== 'none') {
                $d['bc'] = cosm_design_hex($raw['bc'] ?? '') ?? '#f5f5f7';
                $d['bw'] = cosm_design_int($raw['bw'] ?? 4, 1, 10, 4);
            }
            $d['em'] = $p('em', ['godo', 'none', 'img'], 'godo', 'Emblema');
            if ($d['em'] === 'img') {
                $d['emi'] = cosm_design_need(cosm_design_url($raw['emi'] ?? '', 'img'), $strict, 'Immagine dell\'emblema');
            }
            if ($d['em'] !== 'none') {
                $d['es'] = cosm_design_int($raw['es'] ?? 100, 40, 160, 100);
            }
            $d['mo'] = $p('mo', ['none', 'shine', 'holo', 'pulse', 'glitch', 'sparkle'], 'none', 'Effetto');
            break;
        case 'profile_fx':
            $d['k'] = $p('k', ['particles', 'video'], 'particles', 'Che cosa');
            if ($d['k'] === 'particles') {
                $sp = [];
                foreach (is_array($raw['sp'] ?? null) ? $raw['sp'] : [] as $u) {
                    if (($ok = cosm_design_url($u, 'img')) !== null) {
                        $sp[] = $ok;
                    }
                }
                $d['sp'] = array_slice(array_values(array_unique($sp)), 0, 3);
                if (!$d['sp'] && $strict) {
                    throw new CosmDesignError('Particelle: carica almeno un\'immagine.');
                }
                $d['mv'] = $p('mv', ['fall', 'rise', 'side', 'float'], 'fall', 'Come si muovono');
                $d['n'] = cosm_design_int($raw['n'] ?? 40, 5, 80, 40);
                $d['sz'] = cosm_design_int($raw['sz'] ?? 28, 8, 64, 28);
                $d['ve'] = cosm_design_int($raw['ve'] ?? 5, 1, 10, 5);
                $d['ro'] = cosm_design_int($raw['ro'] ?? 3, 0, 10, 3);
            } else {
                $d['src'] = cosm_design_need(cosm_design_url($raw['src'] ?? '', 'vid'), $strict, 'Video dietro la card');
                $d['op'] = cosm_design_int($raw['op'] ?? 60, 10, 100, 60);
            }
            break;
        case 'entrance':
            $d['src'] = cosm_design_need(cosm_design_url($raw['src'] ?? '', 'any'), $strict, 'File dell\'ingresso');
            $d['rv'] = $p('rv', ['fade', 'zoom', 'wipe'], 'fade', 'Come si scopre il profilo');
            $d['c'] = cosm_design_colors($raw['c'] ?? [], 0, 1, $strict, 'Colore') ?: ['#f5f5f7'];
            $d['du'] = cosm_design_int($raw['du'] ?? 3, 1, 4, 3);
            break;
        default:
            if ($strict) {
                throw new CosmDesignError('Questo tipo non ha un aspetto su misura.');
            }
            return null;
    }
    // Senza il file che serve il pezzo non si disegna (fuori dal pannello: si scarta).
    foreach (['src', 'ics', 'emi'] as $k) {
        if (array_key_exists($k, $d) && $d[$k] === null) {
            return null;
        }
    }
    if (($d['sp'] ?? null) === []) {
        return null;
    }
    return $d;
}

/** I colori principali (tavolozza del pezzo): servono alle versioni leggere e alle tessere. */
function cosm_design_palette(array $d): ?string
{
    $c = $d['c'] ?? [];
    if (!empty($d['fb'])) {
        array_unshift($c, $d['fb']);
    }
    $c = array_values(array_unique(array_filter($c)));
    return $c ? implode(',', array_slice($c, 0, 3)) : null;
}

/** I file che un pezzo usa (per non cancellarli dal pannello). */
function cosm_design_media(array $d): array
{
    $out = [];
    foreach (['src', 'ics'] as $k) {
        if (!empty($d[$k])) {
            $out[] = $d[$k];
        }
    }
    foreach ($d['sp'] ?? [] as $u) {
        $out[] = $u;
    }
    foreach ($d['dc'] ?? [] as $dc) {
        $out[] = $dc['src'];
    }
    return $out;
}

/* ── Markup (lo stesso di cosmetics.js) ───────────────────────────────── */

/** Lo sfondo di un pezzo: tinta, sfumatura o immagine. */
function cosm_design_fill(array $d): string
{
    $c = $d['c'] ?? [];
    if (($d['bg'] ?? '') === 'img' && !empty($d['src'])) {
        return 'url(' . $d['src'] . ') center / cover, ' . ($c[0] ?? '#111111');
    }
    if (($d['bg'] ?? '') === 'grad' && count($c) >= 2) {
        return 'linear-gradient(135deg, ' . $c[0] . ', ' . $c[1] . ')';
    }
    return $c[0] ?? '#111111';
}

/** La sfumatura del nome (anche la versione leggera delle GIF nelle lettere). */
function cosm_design_name_gradient(array $d): string
{
    $c = $d['c'] ?? ['#ffffff', '#cccccc'];
    $n = count($c);
    $stops = [];
    foreach ($c as $i => $col) {
        $stops[] = $col . ' ' . ($n > 1 ? (int)round($i * 100 / ($n - 1)) : 0) . '%';
    }
    return 'linear-gradient(' . (int)($d['an'] ?? 100) . 'deg, ' . implode(', ', $stops) . ')';
}

/** Gli attributi della cornice su misura (dopo data-lod). */
function cosm_design_frame_parts(array $d, string $lod): array
{
    $m = $d['m'] ?? 'shape';
    $vars = ['--ffb:' . ($d['fb'] ?? '#f5f5f7')];
    $attrs = ' data-fm="' . cosm_token($m) . '"';
    $inner = '<i></i><i></i><i></i><i></i>';
    if ($m === 'img') {
        $vars[] = '--fsc:' . ((int)($d['sc'] ?? 130) / 100);
        $attrs .= ' data-mo="' . cosm_token($d['mo'] ?? 'none') . '"' . (!empty($d['un']) ? ' data-un' : '');
        $img = '<img src="' . cosm_h($d['src']) . '" alt="" loading="lazy" decoding="async">';
        $inner = !empty($d['un']) ? '<i>' . $img . '</i><i></i><i></i><i></i>' : '<i></i><i></i><i>' . $img . '</i><i></i>';
    } elseif ($m === 'vid') {
        $vars[] = '--fbd:' . ((int)($d['bd'] ?? 16) / 100);
        $attrs .= ' data-ed="' . cosm_token($d['ed'] ?? 'white') . '"';
        // Il video si muove solo sul profilo (misura grande): altrove la fascia del colore di riserva.
        if ($lod === 'l') {
            $inner = '<i><video src="' . cosm_h($d['src']) . '" muted autoplay loop playsinline preload="metadata" disablepictureinpicture></video></i><i></i><i></i><i></i>';
        }
    } else {
        foreach (array_values($d['c'] ?? []) as $i => $col) {
            $vars[] = '--fc' . ($i + 1) . ':' . $col;
        }
        $vars[] = '--fth:' . (int)($d['th'] ?? 4);
        $vars[] = '--fgp:' . (int)($d['gp'] ?? 2);
        $attrs .= ' data-fs="' . cosm_token($d['sh'] ?? 'filo') . '" data-mo="' . cosm_token($d['mo'] ?? 'none') . '"';
    }
    // Le immagini attorno alla foto (dopo i quattro livelli dell'anello).
    foreach ($d['dc'] ?? [] as $dc) {
        $inner .= '<b class="cosm-fd" data-z="' . cosm_token($dc['z'] ?? 'front') . '" data-mo="' . cosm_token($dc['mo'] ?? 'none') . '"' . (!empty($dc['f']) ? ' data-fl' : '')
            . ' style="--dx:' . (int)$dc['x'] . ';--dy:' . (int)$dc['y'] . ';--ds:' . (int)$dc['s'] . ';--dr:' . (int)$dc['r'] . 'deg">'
            . '<img src="' . cosm_h($dc['src']) . '" alt="" loading="lazy" decoding="async"></b>';
    }
    return [$attrs, implode(';', $vars), $inner];
}

/** [attributi, stile] del nome su misura. $lite (chat, righe): solo colori, spessore e contorno. */
function cosm_design_name_parts(array $d, bool $lite = false): array
{
    $c = $d['c'] ?? ['#ffffff'];
    $grad = ($d['fl'] ?? 'grad') === 'solid' ? 'linear-gradient(' . $c[0] . ', ' . $c[0] . ')' : cosm_design_name_gradient($d);
    $vars = ['--ng:' . $grad];
    if (!$lite && ($d['fl'] ?? '') === 'img' && !empty($d['src'])) {
        $vars[] = '--nf:url(' . $d['src'] . ')';
    }
    $vars[] = '--nwt:' . (int)($d['wt'] ?? 800);
    $vars[] = '--nls:' . round((int)($d['ls'] ?? 0) / 100, 2) . 'em';
    if ((int)($d['ol'] ?? 0) > 0) {
        $vars[] = '--nol:' . (int)$d['ol'] . 'px';
        $vars[] = '--nolc:' . ($d['olc'] ?? '#000000');
    }
    if (!$lite) {
        $vars[] = '--ngl:' . round((int)($d['gl'] ?? 0) * .18, 1) . 'px';
        $vars[] = '--nglc:' . ($d['glc'] ?? $c[0]);
        $vars[] = '--nsd:' . (int)($d['sd'] ?? 0) . 'px';
        $vars[] = '--nsdc:' . ($d['sdc'] ?? '#000000');
    }
    $attrs = ' data-nf="' . cosm_token($d['fl'] ?? 'grad') . '"'
        . (!$lite ? ' data-mo="' . cosm_token($d['mo'] ?? 'none') . '"' : '')
        . (!empty($d['it']) ? ' data-it' : '') . (!empty($d['up']) ? ' data-up' : '');
    return [$attrs, implode(';', $vars)];
}

/** [attributi, stile, icona] del titolo su misura. */
function cosm_design_title_parts(array $d): array
{
    $vars = ['--tbg:' . cosm_design_fill($d), '--tink:' . ($d['ink'] ?? '#ffffff'), '--ted:' . ($d['ed'] ?? '#ffffff')];
    $attrs = ' data-ts="' . cosm_token($d['sh'] ?? 'plate') . '" data-mo="' . cosm_token($d['mo'] ?? 'none') . '"';
    $icon = '';
    if (($d['ic'] ?? '') === 'icon' && !empty($d['icn'])) {
        $icon = '<i class="' . cosm_h($d['icn']) . '" aria-hidden="true"></i>';
    } elseif (($d['ic'] ?? '') === 'img' && !empty($d['ics'])) {
        $icon = '<img class="cosm-t-ic" src="' . cosm_h($d['ics']) . '" alt="" loading="lazy" decoding="async">';
    }
    return [$attrs, implode(';', $vars), $icon];
}

/** [attributi, stile] dell'effetto chat su misura (la bolla). */
function cosm_design_flair_parts(array $d): array
{
    $vars = ['--sk-bg:' . cosm_design_fill($d), '--sk-ink:' . ($d['ink'] ?? '#ffffff'), '--sk-edge:' . ($d['ed'] ?? '#ffffff'),
        '--sk-rad:' . (int)($d['ra'] ?? 16) . 'px', '--sk-bw:' . (int)($d['bw'] ?? 1) . 'px'];
    return [' data-ar="' . cosm_token($d['ar'] ?? 'none') . '"', implode(';', $vars)];
}

/**
 * [attributi, stile, contenuto del livello .cosm-k-l] del tema della card su misura.
 * $motion: il video si muove (profilo); altrove la trama resta la sfumatura dei colori.
 */
function cosm_design_card_parts(array $d, bool $motion = true): array
{
    $c = $d['c'] ?? [];
    $video = !empty($d['src']) && cosm_design_is_video($d['src']);
    $vars = ['--kop:' . round((int)($d['op'] ?? 35) / 100, 2), '--kbl:' . (int)($d['bl'] ?? 0) . 'px'];
    if (!$video && !empty($d['src'])) {
        $vars[] = '--kimg:url(' . $d['src'] . ')';
    }
    foreach (array_values($c) as $i => $col) {
        $vars[] = '--kc' . ($i + 1) . ':' . $col;
    }
    $attrs = ' data-kf="' . cosm_token($d['fit'] ?? 'cover') . '" data-kb="' . cosm_token($d['bo'] ?? 'none') . '"' . ($video ? ' data-kv' : '');
    $layer = $video && $motion ? '<video class="cosm-k-v" src="' . cosm_h($d['src']) . '" muted autoplay loop playsinline preload="metadata" disablepictureinpicture></video>' : '';
    return [$attrs, implode(';', $vars), $layer];
}

/**
 * GODO! — [attributi, stile, contenuto] di una sleeve (il retro delle carte), su misura o preset.
 * Le misure sono in unita' del contenitore (cqw) in assets/cosmetics/sleeves.css: la stessa sleeve
 * resta nitida nel ventaglio da 24 px e nell'anteprima da 200 px. Gemella in cosmetics.js (sleeveParts).
 */
function cosm_design_sleeve_parts(array $d): array
{
    $c = array_values($d['c'] ?? ['#15161a']);
    $vars = ['--sl1:' . $c[0], '--sl2:' . ($c[1] ?? $c[0]), '--sl3:' . ($c[2] ?? ($c[1] ?? $c[0])), '--sla:' . (int)($d['an'] ?? 135) . 'deg'];
    $bg = (string)($d['bg'] ?? 'grad');
    $attrs = ' data-bg="' . cosm_token($bg) . '"';
    $inner = '<i class="sl-bg"></i>';
    if ($bg === 'img' && !empty($d['src'])) {
        $vars[] = '--slimg:url(' . $d['src'] . ')';
        $vars[] = '--slsc:' . round((int)($d['sc'] ?? 100) / 100, 2);
        $vars[] = '--slop:' . round((int)($d['op'] ?? 0) / 100, 2);
        $attrs .= ' data-fit="' . cosm_token($d['fit'] ?? 'cover') . '"';
        $inner .= '<i class="sl-img"></i>';
    }
    $pt = (string)($d['pt'] ?? 'none');
    $attrs .= ' data-pt="' . cosm_token($pt) . '"';
    if ($pt !== 'none') {
        $vars[] = '--slpc:' . ($d['pc'] ?? '#ffffff');
        $vars[] = '--slpo:' . round((int)($d['po'] ?? 18) / 100, 2);
        $inner .= '<i class="sl-pt"></i>';
    }
    $em = (string)($d['em'] ?? 'godo');
    $attrs .= ' data-em="' . cosm_token($em) . '"';
    if ($em === 'img' && !empty($d['emi'])) {
        $vars[] = '--slemi:url(' . $d['emi'] . ')';
    }
    if ($em !== 'none') {
        $vars[] = '--sles:' . round((int)($d['es'] ?? 100) / 100, 2);
    }
    $inner .= '<i class="sl-x"></i>';
    if ($em !== 'none') {
        $inner .= '<i class="sl-em"></i>';
    }
    $bd = (string)($d['bd'] ?? 'solid');
    $attrs .= ' data-bd="' . cosm_token($bd) . '"';
    if ($bd !== 'none') {
        $vars[] = '--slbc:' . ($d['bc'] ?? '#f5f5f7');
        $vars[] = '--slbw:' . (int)($d['bw'] ?? 4);
        $inner .= '<i class="sl-bd"></i>';
    }
    $mo = (string)($d['mo'] ?? 'none');
    $attrs .= ' data-mo="' . cosm_token($mo) . '"';
    if ($mo !== 'none') {
        $inner .= '<i class="sl-fx"></i>';
    }
    return [$attrs, implode(';', $vars), $inner];
}

/**
 * GODO! — i retro del negozio come preset dei parametri «su misura» (stesse chiavi di
 * cosm_design_clean card_sleeve). $palette: la tavolozza del pezzo (fino a 3 colori) al posto
 * dei colori di partenza. I modelli firmati (eclissi...fornace, impresa) hanno anche lo strato
 * .sl-x disegnato in sleeves.css. Gemella in cosmetics.js (sleevePreset).
 */
function cosm_sleeve_preset(string $template, ?string $palette = null): ?array
{
    $pal = [];
    foreach (explode(',', (string)$palette) as $col) {
        if (($hex = cosm_design_hex($col)) !== null) {
            $pal[] = $hex;
        }
    }
    $c = static fn(int $i, string $def): string => $pal[$i] ?? $def;
    $gold = '#e5b443';
    switch ($template) {
        case 'tinta':
            return ['bg' => 'solid', 'c' => [$c(0, '#1e64d8')], 'an' => 135, 'pt' => 'none', 'bd' => 'solid', 'bc' => $c(1, '#f5f5f7'), 'bw' => 4, 'em' => 'godo', 'es' => 74, 'mo' => 'none'];
        case 'righe':
            return ['bg' => 'grad', 'c' => [$c(0, '#15161a'), $c(1, '#2a2d35')], 'an' => 135, 'pt' => 'stripes', 'pc' => $c(2, '#e52521'), 'po' => 26, 'bd' => 'solid', 'bc' => '#f5f5f7', 'bw' => 4, 'em' => 'godo', 'es' => 78, 'mo' => 'none'];
        case 'pois':
            return ['bg' => 'grad', 'c' => [$c(0, '#229a48'), $c(1, '#0f5a2a')], 'an' => 160, 'pt' => 'dots', 'pc' => $c(2, '#ffffff'), 'po' => 22, 'bd' => 'solid', 'bc' => '#f5f5f7', 'bw' => 4, 'em' => 'godo', 'es' => 78, 'mo' => 'none'];
        case 'griglia':
            return ['bg' => 'grad', 'c' => [$c(0, '#1e64d8'), $c(1, '#0b2f6b')], 'an' => 180, 'pt' => 'grid', 'pc' => $c(2, '#9cc3ff'), 'po' => 24, 'bd' => 'double', 'bc' => '#f5f5f7', 'bw' => 4, 'em' => 'godo', 'es' => 78, 'mo' => 'none'];
        case 'onde':
            return ['bg' => 'grad', 'c' => [$c(0, '#0e7490'), $c(1, '#083344')], 'an' => 180, 'pt' => 'waves', 'pc' => $c(2, '#a5f3fc'), 'po' => 26, 'bd' => 'solid', 'bc' => '#e0faff', 'bw' => 4, 'em' => 'godo', 'es' => 78, 'mo' => 'shine'];
        case 'stellato':
            return ['bg' => 'grad', 'c' => [$c(0, '#0b1026'), $c(1, '#1b1f4a')], 'an' => 200, 'pt' => 'stars', 'pc' => $c(2, '#fff4c2'), 'po' => 46, 'bd' => 'solid', 'bc' => '#c9d2ff', 'bw' => 3, 'em' => 'godo', 'es' => 78, 'mo' => 'sparkle'];
        case 'carbonio':
            return ['bg' => 'grad', 'c' => [$c(0, '#1c1d21'), $c(1, '#0b0b0d')], 'an' => 135, 'pt' => 'diamonds', 'pc' => $c(2, '#3a3c44'), 'po' => 40, 'bd' => 'double', 'bc' => '#9a9ca6', 'bw' => 4, 'em' => 'godo', 'es' => 80, 'mo' => 'shine'];
        case 'filigrana':
            return ['bg' => 'grad', 'c' => [$c(0, '#2a1d0a'), $c(1, '#120c04')], 'an' => 150, 'pt' => 'waves', 'pc' => $c(2, $gold), 'po' => 30, 'bd' => 'double', 'bc' => $c(2, $gold), 'bw' => 5, 'em' => 'godo', 'es' => 80, 'mo' => 'shine'];
        case 'neon':
            return ['bg' => 'solid', 'c' => [$c(0, '#07070a')], 'an' => 135, 'pt' => 'grid', 'pc' => $c(1, '#ff2d95'), 'po' => 12, 'bd' => 'glow', 'bc' => $c(1, '#ff2d95'), 'bw' => 3, 'em' => 'godo', 'es' => 80, 'mo' => 'pulse'];
        case 'eclissi':
            return ['bg' => 'solid', 'c' => [$c(0, '#0b0b0c'), $c(1, '#ffd98a'), $c(2, '#fff6e0')], 'an' => 135, 'pt' => 'none', 'bd' => 'solid', 'bc' => $c(1, '#ffd98a'), 'bw' => 3, 'em' => 'godo', 'es' => 56, 'mo' => 'none'];
        case 'prisma':
            return ['bg' => 'grad', 'c' => [$c(0, '#f4f1ea'), $c(1, '#dfe8ff'), $c(2, '#ffe1f1')], 'an' => 135, 'pt' => 'none', 'bd' => 'solid', 'bc' => '#1a1a1c', 'bw' => 3, 'em' => 'godo', 'es' => 58, 'mo' => 'shine'];
        case 'lacca':
            return ['bg' => 'grad', 'c' => [$c(0, '#4a0f14'), $c(1, '#1a0507'), $c(2, '#d6a84f')], 'an' => 160, 'pt' => 'none', 'bd' => 'double', 'bc' => $c(2, '#d6a84f'), 'bw' => 5, 'em' => 'godo', 'es' => 56, 'mo' => 'shine'];
        case 'hanami':
            return ['bg' => 'grad', 'c' => [$c(0, '#0e0f13'), $c(1, '#26141d'), $c(2, '#ffb3c4')], 'an' => 170, 'pt' => 'none', 'bd' => 'solid', 'bc' => $c(2, '#ffb3c4'), 'bw' => 3, 'em' => 'godo', 'es' => 58, 'mo' => 'sparkle'];
        case 'hud':
            return ['bg' => 'solid', 'c' => [$c(0, '#070807'), $c(1, '#c8ff2e'), $c(2, '#ff2d55')], 'an' => 135, 'pt' => 'grid', 'pc' => $c(1, '#c8ff2e'), 'po' => 10, 'bd' => 'solid', 'bc' => $c(1, '#c8ff2e'), 'bw' => 2, 'em' => 'godo', 'es' => 54, 'mo' => 'glitch'];
        case 'abisso':
            return ['bg' => 'grad', 'c' => [$c(0, '#020608'), $c(1, '#06303a'), $c(2, '#3fe0c5')], 'an' => 180, 'pt' => 'none', 'bd' => 'solid', 'bc' => $c(2, '#3fe0c5'), 'bw' => 3, 'em' => 'godo', 'es' => 58, 'mo' => 'sparkle'];
        case 'cremisi':
            return ['bg' => 'grad', 'c' => [$c(0, '#0a0607'), $c(1, '#e3122f'), $c(2, '#ff7a2f')], 'an' => 180, 'pt' => 'none', 'bd' => 'solid', 'bc' => $c(1, '#e3122f'), 'bw' => 3, 'em' => 'godo', 'es' => 56, 'mo' => 'none'];
        case 'gelo':
            return ['bg' => 'grad', 'c' => [$c(0, '#eafcff'), $c(1, '#8fdcff'), $c(2, '#06202b')], 'an' => 165, 'pt' => 'none', 'bd' => 'solid', 'bc' => $c(2, '#06202b'), 'bw' => 4, 'em' => 'godo', 'es' => 58, 'mo' => 'shine'];
        case 'tesoro':
            return ['bg' => 'grad', 'c' => [$c(0, '#f2c14e'), $c(1, '#2f8f5b'), $c(2, '#0a0a0b')], 'an' => 180, 'pt' => 'none', 'bd' => 'double', 'bc' => $c(0, '#f2c14e'), 'bw' => 5, 'em' => 'godo', 'es' => 56, 'mo' => 'sparkle'];
        case 'aura':
            return ['bg' => 'grad', 'c' => [$c(0, '#f4f1ea'), $c(1, '#e7e2ff'), $c(2, '#ffe9d6')], 'an' => 145, 'pt' => 'none', 'bd' => 'glow', 'bc' => $c(1, '#bfb4ff'), 'bw' => 3, 'em' => 'godo', 'es' => 80, 'mo' => 'holo'];
        case 'fornace':
            return ['bg' => 'grad', 'c' => [$c(0, '#1a0805'), $c(1, '#3a1206'), $c(2, '#ff6a1a')], 'an' => 180, 'pt' => 'none', 'bd' => 'solid', 'bc' => $c(2, '#ff6a1a'), 'bw' => 3, 'em' => 'godo', 'es' => 78, 'mo' => 'pulse'];
        case 'impresa':
            return ['bg' => 'grad', 'c' => [$c(0, '#101013'), $c(1, '#050506')], 'an' => 180, 'pt' => 'none', 'bd' => 'double', 'bc' => $c(2, $gold), 'bw' => 5, 'em' => 'godo', 'es' => 78, 'mo' => 'shine'];
    }
    return null;
}

/** La descrizione di una sleeve: quella su misura, o il preset del modello. */
function cosm_sleeve_design(?array $piece): ?array
{
    if (!$piece || empty($piece['t'])) {
        return null;
    }
    $t = (string)$piece['t'];
    if ($t === COSM_DESIGN_TEMPLATE) {
        return is_array($piece['d'] ?? null) ? $piece['d'] : null;
    }
    return cosm_sleeve_preset($t, isset($piece['p']) ? (string)$piece['p'] : null);
}
