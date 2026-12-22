<?php

/**
 * Il Markdown dei blocchi liberi.
 *
 * Di base: grassetto, corsivo, barrato, codice, link, immagini, titoli, elenchi,
 * citazioni, tabelle e linee. In piu', rispetto al Markdown comune:
 *
 *   ==testo==                      evidenziato
 *   ||testo||                      coperto finche' non lo si tocca
 *   [testo]{rosa grande}           colore e misura
 *   ::: centro                     da qui in poi centrato, fino a :::
 *   :fa-bolt:                      un'icona
 *   ![foto](indirizzo){raggio=24}  immagine con le sue opzioni
 *   [x] fatto   [ ] da fare        caselle
 *
 * Il testo di partenza e' sempre protetto: di HTML esce solo quello scritto qui.
 */

const PROFILE_MD_COLORS = [
    'rosa' => '#ff7ad9', 'pink' => '#ff7ad9', 'rosso' => '#ff5a5f', 'red' => '#ff5a5f',
    'arancio' => '#ff9f43', 'arancione' => '#ff9f43', 'orange' => '#ff9f43', 'giallo' => '#ffd54a', 'yellow' => '#ffd54a',
    'verde' => '#4ade80', 'green' => '#4ade80', 'azzurro' => '#5cc8ff', 'cyan' => '#5cc8ff', 'blu' => '#5b8cff', 'blue' => '#5b8cff',
    'viola' => '#b18cff', 'purple' => '#b18cff', 'bianco' => '#ffffff', 'white' => '#ffffff', 'nero' => '#111111', 'black' => '#111111',
    'grigio' => 'var(--muted)', 'gray' => 'var(--muted)', 'grey' => 'var(--muted)',
    'accento' => 'var(--c-accent-text, var(--accent))', 'accent' => 'var(--c-accent-text, var(--accent))',
];
const PROFILE_MD_SIZES = ['piccolo' => '0.82em', 'small' => '0.82em', 'grande' => '1.45em', 'big' => '1.45em', 'large' => '1.45em', 'enorme' => '2.1em', 'huge' => '2.1em'];
const PROFILE_MD_ALIGN = ['centro' => 'center', 'center' => 'center', 'destra' => 'right', 'right' => 'right', 'sinistra' => 'left', 'left' => 'left'];
const PROFILE_MD_BRANDS = ['discord', 'youtube', 'tiktok', 'spotify', 'steam', 'github', 'twitch', 'instagram', 'x-twitter', 'telegram', 'reddit', 'soundcloud', 'playstation', 'xbox', 'apple', 'android', 'windows', 'linux', 'patreon', 'paypal', 'bluesky', 'kickstarter', 'facebook', 'whatsapp', 'snapchat', 'pinterest', 'itch-io', 'battle-net', 'unity', 'python', 'js', 'php', 'java', 'rust', 'docker', 'figma'];

/** Colore e misura fra parentesi graffe; null se una parola non si conosce. */
function profile_md_text_style(string $options): ?string
{
    $style = [];
    foreach (preg_split('/\s+/', trim(mb_strtolower($options, 'UTF-8'))) ?: [] as $word) {
        if (isset(PROFILE_MD_COLORS[$word])) {
            $style['color'] = PROFILE_MD_COLORS[$word];
        } elseif (preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/', $word)) {
            $style['color'] = $word;
        } elseif (isset(PROFILE_MD_SIZES[$word])) {
            $style['font-size'] = PROFILE_MD_SIZES[$word];
        } else {
            return null;
        }
    }
    return $style ? implode(';', array_map(static fn($k, $v) => "$k:$v", array_keys($style), $style)) : null;
}

/** Le opzioni di un'immagine nel testo: classi e stile. */
function profile_md_image_options(string $options): array
{
    $classes = ['pf-md-img'];
    $style = [];
    foreach (preg_split('/\s+/', trim(mb_strtolower(html_entity_decode($options, ENT_QUOTES, 'UTF-8'), 'UTF-8'))) ?: [] as $word) {
        if (preg_match('/^(?:raggio|radius)=(\d{1,3})(?:px)?$/', $word, $m)) {
            $style[] = 'border-radius:' . min(200, (int)$m[1]) . 'px';
        } elseif (preg_match('/^(?:larghezza|width)=(\d{1,3})%?$/', $word, $m)) {
            $style[] = 'width:' . max(5, min(100, (int)$m[1])) . '%';
        } elseif (in_array($word, ['cerchio', 'circle'], true)) {
            $classes[] = 'is-circle';
        } elseif (isset(PROFILE_MD_ALIGN[$word])) {
            $classes[] = 'is-' . PROFILE_MD_ALIGN[$word];
        }
    }
    return [implode(' ', $classes), implode(';', $style)];
}

/** Un indirizzo scritto nel testo, se si puo' usare. */
function profile_md_url(string $url, bool $image = false): ?string
{
    $url = html_entity_decode(trim($url), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if ($url === '' || preg_match('/[\x00-\x1F\x7F<>"\']/', $url)) {
        return null;
    }
    if (str_starts_with($url, '/')) {
        if (str_starts_with($url, '//') || str_contains($url, '\\')) return null;
        $path = (string)(parse_url($url, PHP_URL_PATH) ?? '');
        return preg_match('#(?:^|/)\.\.(?:/|$)#', $path) ? null : $url;
    }
    if (!filter_var($url, FILTER_VALIDATE_URL)) return null;
    $scheme = strtolower((string)(parse_url($url, PHP_URL_SCHEME) ?? ''));
    return in_array($scheme, $image ? ['http', 'https'] : ['http', 'https', 'mailto'], true) ? $url : null;
}

function profile_markdown_to_html(?string $markdown): string
{
    if ($markdown === null || $markdown === '') {
        return '';
    }

    $markdown = str_replace(["\r\n", "\r"], "\n", $markdown);

    $tokens = [];
    $prefix = 'CRIPSUMMDTOKEN';
    while (str_contains($markdown, $prefix)) {
        $prefix .= 'X';
    }
    // L'HTML gia' pronto esce dal testo e ci torna alla fine: nessuna regola lo tocca.
    $keep = static function (string $safeHtml) use (&$tokens, $prefix): string {
        $token = '@@' . $prefix . count($tokens) . '@@';
        $tokens[$token] = $safeHtml;
        return $token;
    };
    $replace = static fn(string $pattern, callable $with, string $text): string => preg_replace_callback($pattern, $with, $text) ?? $text;

    $markdown = $replace('/(^|\n)```[^\n]*\n(.*?)\n```(?=\n|$)/s', static fn(array $m): string => $m[1] . $keep('<pre><code>' . profile_h($m[2]) . '</code></pre>'), $markdown);

    $html = profile_h($markdown);
    $html = $replace('/`([^`\n]+)`/', static fn(array $m): string => $keep('<code>' . $m[1] . '</code>'), $html);

    // Immagini e link prima del resto, cosi' gli indirizzi restano come sono scritti.
    $html = $replace('/!\[([^\]\n]*)\]\(([^)\n]+)\)(?:\{([^}\n]*)\})?/', static function (array $m) use ($keep): string {
        $url = profile_md_url($m[2], true);
        if ($url === null) return $m[0];
        [$class, $style] = profile_md_image_options($m[3] ?? '');
        return $keep('<img class="' . $class . '" src="' . profile_h($url) . '" alt="' . $m[1] . '" loading="lazy"' . ($style !== '' ? ' style="' . $style . '"' : '') . '>');
    }, $html);
    $html = $replace('/\[([^\]\n]+)\]\(([^)\n]+)\)/', static function (array $m) use ($keep): string {
        $url = profile_md_url($m[2]);
        return $url === null ? $m[0] : $keep('<a href="' . profile_h($url) . '" target="_blank" rel="noopener noreferrer">') . $m[1] . $keep('</a>');
    }, $html);

    $html = $replace('/\[([^\]\n]+)\]\{([^}\n]{1,60})\}/', static function (array $m) use ($keep): string {
        $style = profile_md_text_style($m[2]);
        return $style === null ? $m[0] : $keep('<span style="' . $style . '">') . $m[1] . $keep('</span>');
    }, $html);
    $html = $replace('/:(?:fa-(solid|regular|brands) )?fa-([a-z0-9-]{1,40}):/', static function (array $m) use ($keep): string {
        $family = $m[1] !== '' ? $m[1] : (in_array($m[2], PROFILE_MD_BRANDS, true) ? 'brands' : 'solid');
        return $keep('<i class="fa-' . $family . ' fa-' . $m[2] . '" aria-hidden="true"></i>');
    }, $html);

    $html = $replace('/==(?=\S)([^=\n]+?)(?<=\S)==/', static fn(array $m): string => '<mark>' . $m[1] . '</mark>', $html);
    // Le righe di una tabella cominciano con una sola |.
    $html = $replace('/^(?!\s*\|(?!\|)).*$/m', static fn(array $line): string => preg_replace(
        '/\|\|(?=\S)([^|\n]+?)(?<=\S)\|\|/',
        '<span class="pf-spoiler" data-pf-spoiler role="button" tabindex="0">$1</span>',
        $line[0]
    ) ?? $line[0], $html);

    // I trattini bassi restano testo: il corsivo si fa solo con gli asterischi.
    $html = preg_replace('/~~([^~\n]+)~~/', '<del>$1</del>', $html) ?? $html;
    $html = preg_replace('/(?<!\*)\*\*([^*\n]+)\*\*(?!\*)/', '<strong>$1</strong>', $html) ?? $html;
    $html = preg_replace('/(?<!\*)\*([^*\n]+)\*(?!\*)/', '<em>$1</em>', $html) ?? $html;

    // ::: centro apre un pezzo allineato, ::: da solo lo chiude.
    $out = '';
    $align = '';
    foreach (preg_split('/^(:::[ \t]*\p{L}*)[ \t]*(?:\n|$)/mu', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html] as $part) {
        if (preg_match('/^:::[ \t]*(\p{L}*)$/u', $part, $m) && ($m[1] === '' || isset(PROFILE_MD_ALIGN[mb_strtolower($m[1], 'UTF-8')]))) {
            $align = PROFILE_MD_ALIGN[mb_strtolower($m[1], 'UTF-8')] ?? '';
            continue;
        }
        if ($align !== '') $part = trim($part, "\n");
        if ($part === '') continue;
        $part = profile_md_blocks($part, $tokens);
        $out .= $align !== '' ? '<div style="text-align:' . $align . '">' . $part . '</div>' : $part;
    }

    return $tokens ? strtr($out, $tokens) : $out;
}

/**
 * Titoli, elenchi, citazioni, tabelle e paragrafi di un pezzo di testo gia'
 * protetto. Un a capo resta un a capo; una riga vuota comincia un paragrafo, e
 * quelle in piu' allargano lo spazio, come le ha scritte chi scrive.
 *
 * @param array<string,string> $tokens l'HTML gia' pronto: un blocco di codice da solo sulla sua riga non sta in un paragrafo
 */
function profile_md_blocks(string $html, array $tokens = []): string
{
    $out = '';
    $kind = '';   // cosa e' aperto: p, blockquote, checks, ul, ol, table
    $rows = [];
    $blank = 0;
    $close = static function () use (&$out, &$kind, &$rows): void {
        $out .= match ($kind) {
            '' => '',
            'p' => '<p>' . implode('<br>', $rows) . '</p>',
            'blockquote' => '<blockquote>' . implode('<br>', $rows) . '</blockquote>',
            'checks' => '<ul class="pf-md-checks">' . implode('', $rows) . '</ul>',
            'table' => profile_md_table($rows),
            default => "<$kind>" . implode('', $rows) . "</$kind>",
        };
        $kind = '';
        $rows = [];
    };
    $add = static function (string $to, string $row) use (&$kind, &$rows, $close): void {
        if ($kind !== $to) $close();
        $kind = $to;
        $rows[] = $row;
    };

    foreach (explode("\n", trim($html, "\n")) as $line) {
        $line = trim($line);
        if ($line === '') {
            $close();
            if (++$blank > 1) $out .= '<p class="pf-md-gap"></p>';
            continue;
        }
        $blank = 0;
        if (preg_match('/^(#{1,6})\s+(.*)$/', $line, $m)) {
            $close();
            $level = strlen($m[1]);
            $out .= "<h$level>$m[2]</h$level>";
        } elseif (preg_match('/^(?:\*{3,}|-{3,})$/', $line)) {
            $close();
            $out .= '<hr>';
        } elseif (str_starts_with($tokens[$line] ?? '', '<pre')) {
            $close();
            $out .= $line;
        } elseif (preg_match('/^\|(.*)\|$/', $line, $m)) {
            $add('table', $m[1]);
        } elseif (preg_match('/^&gt;\s?(.*)$/', $line, $m)) {
            $add('blockquote', $m[1]);
        } elseif (preg_match('/^(?:[*-]\s+)?\[([ xX])\]\s+(.+)$/', $line, $m)) {
            $done = $m[1] !== ' ';
            $add('checks', '<li' . ($done ? ' class="is-done"' : '') . '><span class="pf-md-box">' . ($done ? '<i class="fa-solid fa-check" aria-hidden="true"></i>' : '') . '</span><span>' . $m[2] . '</span></li>');
        } elseif (preg_match('/^[*-]\s+(.*)$/', $line, $m)) {
            $add('ul', '<li>' . $m[1] . '</li>');
        } elseif (preg_match('/^\d+\.\s+(.*)$/', $line, $m)) {
            $add('ol', '<li>' . $m[1] . '</li>');
        } else {
            $add('p', $line);
        }
    }
    $close();
    return $out;
}

function profile_md_table(array $rows): string
{
    $cells = static fn(string $row, string $tag): string => '<tr>' . implode('', array_map(static fn(string $c): string => "<$tag>" . trim($c) . "</$tag>", explode('|', $row))) . '</tr>';
    $head = '';
    if (count($rows) > 1 && str_replace(['-', ':', ' ', '|'], '', $rows[1]) === '') {
        $head = '<thead>' . $cells($rows[0], 'th') . '</thead>';
        $rows = array_slice($rows, 2);
    }
    return '<div class="pf-md-table"><table>' . $head . '<tbody>' . implode('', array_map(static fn(string $r): string => $cells($r, 'td'), $rows)) . '</tbody></table></div>';
}
