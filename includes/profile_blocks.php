<?php

/**
 * I blocchi liberi del profilo.
 *
 * Un blocco e' una pila di pezzi (testo, titolo, immagine, ...) con uno stile
 * suo. Sta tutto in `utenti_profile_blocks.design`:
 *
 *   { "style": { "bg": "color", "color": "#1b1118" },
 *     "pieces": [ { "t": "title", "text": "Ciao" }, { "t": "text", "md": "..." } ] }
 *
 * Si scrivono solo le opzioni cambiate: quelle di partenza stanno qui e in
 * assets/profile-sections/blocks.css.
 *
 * I blocchi di prima (un titolo, un testo, una foto) si leggono da
 * profile_block_from_legacy() e diventano del nuovo tipo al primo salvataggio.
 */

/** I pezzi e chi li puo' usare. L'ordine e' quello del menu «Aggiungi un pezzo». */
const PROFILE_BLOCK_PIECES = [
    'text' => 'free', 'title' => 'free', 'image' => 'free', 'gallery' => 'premium', 'video' => 'premium',
    'columns' => 'premium', 'quote' => 'free', 'divider' => 'free', 'level' => 'premium', 'facts' => 'premium',
    'buttons' => 'premium', 'fold' => 'premium', 'countdown' => 'premium', 'html' => 'premium',
];

const PROFILE_BLOCK_SHAPES = ['round', 'square', 'circle', 'arch', 'hexagon', 'octagon', 'cut', 'drop', 'leaf', 'ticket'];
const PROFILE_BLOCK_FRAMES = ['line', 'thick', 'double', 'polaroid'];
const PROFILE_BLOCK_EFFECTS = ['bw', 'sepia', 'duo', 'dots', 'blur'];
// old-*: le misure dei blocchi di prima, finche' non se ne sceglie una.
const PROFILE_BLOCK_RATIOS = ['auto', '1/1', '4/3', '3/4', '16/9', '9/16', '21/9', 'old-cover', 'old-contain', 'old-original'];

/** Opzioni delle immagini e del blocco che vogliono il Premium. */
const PROFILE_BLOCK_PREMIUM_IMAGE = ['frame', 'frame_color', 'effect', 'hover', 'tilt', 'shadow'];
const PROFILE_BLOCK_PREMIUM_STYLE = ['color2', 'angle', 'image', 'focus', 'blur', 'dim', 'border', 'border_color', 'radius', 'pad', 'min', 'font', 'text'];

const PROFILE_BLOCK_MAX_PIECES = 60;
const PROFILE_BLOCK_TEXT_MAX = 8000;
const PROFILE_BLOCK_HTML_MAX = 30000;

/* ── Controllo ─────────────────────────────────────────────────────────── */

/**
 * Un lettore di opzioni: ogni metodo prende un valore dalla riga e lo mette in
 * $out solo se e' valido e diverso da quello di partenza.
 */
final class ProfileBlockReader
{
    public array $out = [];

    public function __construct(private array $row)
    {
    }

    public function get(string $key): mixed
    {
        return $this->row[$key] ?? null;
    }

    public function text(string $key, int $max): static
    {
        $value = profile_clean_text(is_scalar($this->get($key)) ? (string)$this->get($key) : '', $max);
        if ($value !== '') $this->out[$key] = $value;
        return $this;
    }

    public function lines(string $key, int $max): static
    {
        $value = is_scalar($this->get($key)) ? str_replace(["\r\n", "\r"], "\n", (string)$this->get($key)) : '';
        $value = rtrim(mb_substr(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? '', 0, $max, 'UTF-8'));
        if (trim($value) !== '') $this->out[$key] = $value;
        return $this;
    }

    public function int(string $key, int $min, int $max, int $default): static
    {
        $value = $this->get($key);
        if (is_numeric($value)) {
            $value = max($min, min($max, (int)round((float)$value)));
            if ($value !== $default) $this->out[$key] = $value;
        }
        return $this;
    }

    public function one(string $key, array $allowed): static
    {
        $value = $this->get($key);
        if (is_string($value) && in_array($value, $allowed, true)) $this->out[$key] = $value;
        return $this;
    }

    public function flag(string $key): static
    {
        if (in_array($this->get($key), [true, 1, '1', 'on'], true)) $this->out[$key] = 1;
        return $this;
    }

    public function color(string $key): static
    {
        $value = profile_optional_hex_color(is_string($this->get($key)) ? $this->get($key) : '');
        if ($value !== null) $this->out[$key] = $value;
        return $this;
    }

    public function url(string $key, int $max = 1000): static
    {
        $value = is_string($this->get($key)) ? trim($this->get($key)) : '';
        if ($value !== '' && strlen($value) <= $max && profile_is_safe_url($value, true)) $this->out[$key] = $value;
        return $this;
    }

    public function focus(string $key): static
    {
        $value = profile_item_focus($this->get($key));
        if ($value !== null) $this->out[$key] = $value;
        return $this;
    }

    public function font(string $key): static
    {
        $value = $this->get($key);
        if (is_string($value) && isset(profile_font_catalog()[$value])) $this->out[$key] = $value;
        return $this;
    }

    /** Un'icona Font Awesome, un'immagine caricata, oppure un'emoji o poche lettere. */
    public function icon(string $key): static
    {
        $value = is_string($this->get($key)) ? trim($this->get($key)) : '';
        if ($value === '') return $this;
        if (preg_match('/^[a-z0-9 -]{4,80}$/', $value) && str_contains($value, 'fa-')) $this->out[$key] = $value;
        elseif (profile_is_safe_url($value, true) && strlen($value) <= 500) $this->out[$key] = $value;
        elseif (mb_strlen($value, 'UTF-8') <= 8) $this->out[$key] = profile_clean_text($value, 8);
        return $this;
    }

    /** Un raggio solo, oppure quattro (in alto a sinistra, poi in senso orario). */
    public function radius(string $key, int $max = 120): static
    {
        $value = $this->get($key);
        if (is_array($value) && count($value) === 4) {
            $corners = array_map(static fn($v): int => is_numeric($v) ? max(0, min($max, (int)$v)) : 0, array_values($value));
            $this->out[$key] = count(array_unique($corners)) === 1 ? $corners[0] : $corners;
        } elseif (is_numeric($value)) {
            $this->out[$key] = max(0, min($max, (int)$value));
        }
        return $this;
    }
}

/** Le opzioni di un'immagine: le stesse per il pezzo «Immagine» e, in parte, per la galleria. */
function profile_block_clean_image(array $row): array
{
    return (new ProfileBlockReader($row))
        ->url('url')->text('alt', 160)->text('caption', 160)->url('link')
        ->one('shape', array_slice(PROFILE_BLOCK_SHAPES, 1))->radius('radius')
        ->one('ratio', array_slice(PROFILE_BLOCK_RATIOS, 1))->focus('focus')
        ->int('width', 15, 100, 100)->one('side', ['left', 'right'])->one('align', ['left', 'right'])
        ->one('frame', PROFILE_BLOCK_FRAMES)->color('frame_color')
        ->one('effect', PROFILE_BLOCK_EFFECTS)->flag('hover')->flag('shadow')
        ->int('tilt', -8, 8, 0)->out;
}

/** Un pezzo controllato, o null se e' vuoto o non esiste. $left: quanti pezzi si possono ancora aggiungere. */
function profile_block_clean_piece($row, int &$left, bool $nested = false): ?array
{
    if (!is_array($row) || $left <= 0) return null;
    $type = is_string($row['t'] ?? null) ? $row['t'] : '';
    if (!isset(PROFILE_BLOCK_PIECES[$type]) || ($nested && $type === 'columns')) return null;

    $r = new ProfileBlockReader($row);
    $list = static fn(string $key, int $max): array => array_slice(array_values(array_filter(is_array($row[$key] ?? null) ? $row[$key] : [], 'is_array')), 0, $max);

    switch ($type) {
        case 'text':
            $r->lines('md', PROFILE_BLOCK_TEXT_MAX)->flag('plain')->one('align', ['left', 'center', 'right'])->int('size', 11, 28, 15)->color('color');
            $full = isset($r->out['md']);
            break;
        case 'title':
            $r->text('text', 120)->int('size', 14, 96, 28)->font('font')->color('color')->one('align', ['left', 'center', 'right'])->flag('caps')
                ->text('tag', 50)->color('tag_bg')->color('tag_color');
            $full = isset($r->out['text']) || isset($r->out['tag']);
            break;
        case 'image':
            $r->out = profile_block_clean_image($row);
            $full = isset($r->out['url']);
            break;
        case 'gallery':
            $r->one('layout', ['mosaic', 'lead'])->int('cols', 2, 4, 3)->one('ratio', ['4/3', '3/4', '16/9'])->radius('radius')->int('gap', 0, 30, 10);
            foreach ($list('images', 9) as $image) {
                $clean = (new ProfileBlockReader($image))->url('url')->text('alt', 160)->focus('focus')->out;
                if (isset($clean['url'])) $r->out['images'][] = $clean;
            }
            $full = !empty($r->out['images']);
            break;
        case 'video':
            $r->url('url')->flag('loop')->one('ratio', ['1/1', '4/3', '16/9', '9/16', 'old-cover', 'old-contain', 'old-original'])->radius('radius')->int('width', 25, 100, 100)->one('align', ['left', 'right'])->text('caption', 160);
            $full = isset($r->out['url']);
            break;
        case 'columns':
            $r->int('gap', 0, 60, 24)->one('valign', ['center', 'end']);
            foreach (array_slice(is_array($row['cols'] ?? null) ? array_values($row['cols']) : [], 0, 3) as $column) {
                $r->out['cols'][] = profile_block_clean_pieces(is_array($column) ? $column : [], $left, true);
            }
            $full = count($r->out['cols'] ?? []) >= 2;
            break;
        case 'quote':
            $r->lines('text', 1000)->text('author', 80)->one('style', ['big', 'marks', 'box']);
            $full = isset($r->out['text']);
            break;
        case 'divider':
            $r->one('style', ['dots', 'dash', 'wave', 'symbol'])->icon('symbol')->color('color')->int('space', 0, 60, 8)->int('width', 10, 100, 100);
            $full = true;
            break;
        case 'level':
            $r->text('label', 60)->int('value', 0, 100, 0)->text('note', 20)->color('color');
            $full = isset($r->out['label']);
            break;
        case 'facts':
            $r->flag('split');
            foreach ($list('rows', 20) as $fact) {
                $clean = (new ProfileBlockReader($fact))->text('k', 40)->text('v', 160)->icon('icon')->out;
                if (isset($clean['k']) || isset($clean['v'])) $r->out['rows'][] = $clean;
            }
            $full = !empty($r->out['rows']);
            break;
        case 'buttons':
            $r->one('align', ['left', 'center', 'right', 'full']);
            foreach ($list('items', 8) as $button) {
                $clean = (new ProfileBlockReader($button))->text('label', 40)->url('url')->icon('icon')->one('style', ['line'])->color('color')->out;
                if (isset($clean['label'], $clean['url'])) $r->out['items'][] = $clean;
            }
            $full = !empty($r->out['items']);
            break;
        case 'fold':
            $r->text('title', 80)->lines('md', PROFILE_BLOCK_TEXT_MAX)->flag('open');
            $full = isset($r->out['md']);
            break;
        case 'countdown':
            $r->text('label', 80)->text('done', 80)->one('repeat', ['week', 'month', 'year']);
            $date = is_string($row['date'] ?? null) ? $row['date'] : '';
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/', $date, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) && (int)$m[4] < 24 && (int)$m[5] < 60) {
                $r->out['date'] = substr($date, 0, 16);
            }
            $full = isset($r->out['date']);
            break;
        case 'html':
            $r->lines('code', PROFILE_BLOCK_HTML_MAX);
            $full = isset($r->out['code']);
            break;
        default:
            $full = false;
    }

    if (!$full) return null;
    $left--;
    return ['t' => $type] + $r->out;
}

/** @return array<int,array<string,mixed>> */
function profile_block_clean_pieces(array $rows, int &$left, bool $nested = false): array
{
    $pieces = [];
    foreach ($rows as $row) {
        $piece = profile_block_clean_piece($row, $left, $nested);
        if ($piece !== null) $pieces[] = $piece;
    }
    return $pieces;
}

/** Un design controllato: resta tutto quello che e' valido, anche quello che oggi vorrebbe il Premium. */
function profile_block_clean(array $design): array
{
    $left = PROFILE_BLOCK_MAX_PIECES;
    $style = (new ProfileBlockReader(is_array($design['style'] ?? null) ? $design['style'] : []))
        ->one('w', ['half', 'third'])->one('align', ['center', 'right'])
        ->one('bg', ['soft', 'color', 'gradient', 'image'])->color('color')->color('color2')->int('angle', 0, 360, 135)
        ->url('image')->focus('focus')->int('blur', 0, 30, 0)->int('dim', 0, 90, 35)
        ->int('border', 0, 8, 0)->color('border_color')->int('radius', 0, 60, -1)->int('pad', 0, 60, -1)->int('min', 0, 700, 0)
        ->font('font')->color('text')->out;
    $pieces = profile_block_clean_pieces(is_array($design['pieces'] ?? null) ? $design['pieces'] : [], $left);
    return ['style' => $style, 'pieces' => $pieces];
}

/**
 * Il design di una riga, nuova o vecchia; null se non c'e' niente da mostrare.
 * $row: una riga della tabella, dell'editor o di un preset.
 */
function profile_block_design_of(array $row, bool $isPremium = true): ?array
{
    $design = $row['design'] ?? null;
    if (is_string($design) && $design !== '') {
        $design = json_decode($design, true);
    }
    $design = profile_block_clean(is_array($design) && $design ? $design : profile_block_from_legacy($row, $isPremium));
    return $design['pieces'] ? $design : null;
}

/** Un blocco di prima come pila di pezzi, con lo stesso aspetto. */
function profile_block_from_legacy(array $row, bool $isPremium = true): array
{
    $type = is_string($row['block_type'] ?? null) ? $row['block_type'] : 'text';
    $wide = in_array($type, ['markdown', 'html'], true);
    $style = $wide ? [] : ['w' => 'half'];

    $copy = [];
    $align = in_array($row['text_align'] ?? '', ['center', 'right'], true) ? ['align' => $row['text_align']] : [];
    if (trim((string)($row['title'] ?? '')) !== '' || trim((string)($row['card_tag_text'] ?? '')) !== '') {
        $copy[] = $align + [
            't' => 'title', 'text' => $row['title'] ?? '', 'size' => 16,
            'tag' => $row['card_tag_text'] ?? '', 'tag_bg' => $row['card_tag_bg'] ?? '', 'tag_color' => $row['card_tag_color'] ?? '',
        ];
    }
    if (trim((string)($row['body'] ?? '')) !== '') {
        $copy[] = match ($type) {
            'html' => ['t' => 'html', 'code' => $row['body']],
            'markdown' => $align + ['t' => 'text', 'md' => $row['body']],
            default => $align + ['t' => 'text', 'md' => $row['body'], 'plain' => 1, 'size' => 14],
        };
    }

    $media = [];
    $url = trim((string)($row['media_url'] ?? ''));
    if ($url !== '') {
        $fit = in_array($row['media_fit'] ?? '', ['contain', 'original'], true) ? $row['media_fit'] : 'cover';
        $side = in_array($row['media_align'] ?? '', ['left', 'right'], true) ? ['align' => $row['media_align']] : [];
        $isVideo = $type === 'video' || ($row['media_type'] ?? '') === 'video';
        $media[] = $side + ['t' => $isVideo ? 'video' : 'image', 'url' => $url, 'ratio' => 'old-' . $fit];
    }

    // Una foto da sola non ha bisogno del riquadro che le stava attorno.
    if ($copy && (empty($row['no_card_style']) || !$isPremium)) $style['bg'] = 'soft';

    return ['style' => $style, 'pieces' => ($row['media_position'] ?? 'top') === 'bottom' ? [...$copy, ...$media] : [...$media, ...$copy]];
}

/**
 * Quello che si puo' mostrare: senza Premium i pezzi e le opzioni riservati
 * restano salvati ma non escono, cosi' tornano se il Premium torna.
 */
function profile_block_allowed(array $design, bool $isPremium): array
{
    if ($isPremium) return $design;
    $design['style'] = array_diff_key($design['style'], array_flip(PROFILE_BLOCK_PREMIUM_STYLE));
    if (in_array($design['style']['bg'] ?? '', ['gradient', 'image'], true)) unset($design['style']['bg']);
    $design['pieces'] = array_values(array_filter($design['pieces'], static fn(array $p): bool => PROFILE_BLOCK_PIECES[$p['t']] === 'free' || ($p['t'] === 'video' && str_starts_with($p['ratio'] ?? '', 'old-'))));
    foreach ($design['pieces'] as &$piece) {
        if ($piece['t'] === 'image') $piece = array_diff_key($piece, array_flip(PROFILE_BLOCK_PREMIUM_IMAGE));
        if (isset($piece['font'])) $piece['font'] = profile_font_normalize($piece['font'], false);
    }
    return $design;
}

/** I font usati nei blocchi, per caricarli nella pagina. */
function profile_block_fonts(array $designs): array
{
    $fonts = [];
    array_walk_recursive($designs, static function ($value, $key) use (&$fonts): void {
        if ($key === 'font') $fonts[$value] = true;
        // La polaroid scrive la didascalia a mano, con questo.
        if ($key === 'frame' && $value === 'polaroid') $fonts['Caveat'] = true;
    });
    return array_keys($fonts);
}

/* ── Pagina ────────────────────────────────────────────────────────────── */

function profile_block_radius_css($radius): string
{
    return is_array($radius) ? implode(' ', array_map(static fn(int $r): string => $r . 'px', $radius)) : (int)$radius . 'px';
}

/** Icona, immagine caricata o emoji. */
function profile_block_icon_html(string $icon): string
{
    if ($icon === '') return '';
    if (str_contains($icon, 'fa-') && !str_contains($icon, '/')) return '<i class="' . profile_h($icon) . '" aria-hidden="true"></i>';
    if (str_contains($icon, '/')) return '<img src="' . profile_h($icon) . '" alt="" loading="lazy">';
    return '<span class="pb-emoji">' . profile_h($icon) . '</span>';
}

/**
 * La cornice di un'immagine o di un video: forma, bordo, effetto, inclinazione,
 * didascalia. $link: gli attributi di un <a>, se l'immagine porta da qualche parte.
 */
function profile_block_media_html(array $p, string $media, string $link = ''): string
{
    $shape = $p['shape'] ?? 'round';
    $frame = $p['frame'] ?? '';
    $ratio = $p['ratio'] ?? 'auto';
    $class = ['pb-media', 'pb-s-' . $shape];
    $style = [];
    if ($frame !== '') $class[] = 'pb-f-' . $frame;
    if (isset($p['effect'])) $class[] = 'pb-e-' . $p['effect'];
    if (!empty($p['hover'])) $class[] = 'pb-e-hover';
    if (!empty($p['shadow'])) $class[] = 'has-shadow';
    if (str_starts_with($ratio, 'old-')) $class[] = 'pb-r-' . $ratio;
    elseif ($shape === 'circle') $style[] = '--ratio:1/1';
    elseif ($ratio !== 'auto') $style[] = '--ratio:' . $ratio;
    elseif (in_array($shape, ['hexagon', 'octagon', 'drop'], true)) $style[] = '--ratio:1/1';
    if (isset($p['radius']) && $shape === 'round') $style[] = '--round:' . profile_block_radius_css($p['radius']);
    if (isset($p['frame_color'])) $style[] = '--frame:' . $p['frame_color'];
    if (!empty($p['tilt'])) $style[] = '--tilt:' . $p['tilt'] . 'deg';
    if (($p['width'] ?? 100) !== 100 && empty($p['side'])) $style[] = '--w:' . $p['width'] . '%';
    if (isset($p['align'])) $class[] = 'is-' . $p['align'];

    $caption = isset($p['caption']) ? '<figcaption>' . profile_h($p['caption']) . '</figcaption>' : '';
    $tag = $link !== '' ? 'a' : 'span';
    $inner = "<$tag class=\"pb-frame\"$link><span class=\"pb-shape\">$media</span></$tag>";
    if ($frame === 'polaroid') {
        $inner = '<span class="pb-polaroid">' . $inner . ($caption !== '' ? $caption : '<figcaption>&nbsp;</figcaption>') . '</span>';
        $caption = '';
    }
    return '<figure class="' . implode(' ', $class) . '"' . ($style ? ' style="' . profile_h(implode(';', $style)) . '"' : '') . '>' . $inner . $caption . '</figure>';
}

function profile_block_image_html(array $p, string $lang): string
{
    $focus = profile_item_focus_css($p['focus'] ?? null);
    $img = '<img src="' . profile_h($p['url']) . '" alt="' . profile_h($p['alt'] ?? '') . '" loading="lazy"' . ($focus !== '' ? ' style="' . $focus . '"' : '') . '>';
    if (empty($p['link'])) return profile_block_media_html($p, $img);
    $label = $p['alt'] ?? $p['caption'] ?? profile_short_url_label($p['link']);
    return profile_block_media_html($p, $img, ' href="' . profile_h($p['link']) . '" target="_blank" rel="noopener noreferrer" aria-label="' . profile_h($label) . '"');
}

/** Quando scade un conto alla rovescia (ora italiana), contando le ripetizioni. */
function profile_block_countdown_at(array $p, ?int $now = null): int
{
    $now ??= time();
    $zone = new DateTimeZone('Europe/Rome');
    $at = new DateTimeImmutable($p['date'], $zone);
    if (empty($p['repeat']) || $at->getTimestamp() > $now) return $at->getTimestamp();

    if ($p['repeat'] === 'week') {
        $weeks = intdiv($now - $at->getTimestamp(), 604800);
        for ($next = $at->modify("+$weeks week"); $next->getTimestamp() <= $now;) $next = $next->modify('+1 week');
        return $next->getTimestamp();
    }
    // Il 31 e il 29 febbraio cadono sull'ultimo giorno dei mesi piu' corti.
    $today = (new DateTimeImmutable('@' . $now))->setTimezone($zone);
    [$year, $month] = [(int)$today->format('Y'), $p['repeat'] === 'year' ? (int)$at->format('n') : (int)$today->format('n')];
    for ($i = 0; $i < 14; $i++) {
        $first = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), $zone);
        $next = $first->setDate($year, $month, min((int)$at->format('j'), (int)$first->format('t')))->setTime((int)$at->format('G'), (int)$at->format('i'));
        if ($next->getTimestamp() > $now) return $next->getTimestamp();
        if ($p['repeat'] === 'year') $year++;
        elseif (++$month > 12) [$year, $month] = [$year + 1, 1];
    }
    return $at->getTimestamp();
}

/**
 * HTML e CSS scritti dal proprietario, chiusi in una cornice che non esegue
 * JavaScript e non puo' toccare il resto della pagina. L'altezza la misura
 * assets/profile-sections/sections.js.
 */
function profile_block_html_frame(string $code, array $ctx): string
{
    $en = ($ctx['lang'] ?? 'it') === 'en';
    // Dentro la cornice un altro sito resterebbe senza script: al suo posto un link.
    $code = preg_replace_callback('~<iframe\b[^>]*?(?:\bsrc\s*=\s*(["\'])(.*?)\1)?[^>]*>(?:.*?</iframe>)?~is', static function (array $m) use ($en): string {
        $src = html_entity_decode($m[2] ?? '', ENT_QUOTES, 'UTF-8');
        if (str_starts_with($src, '//')) $src = 'https:' . $src;
        if (!profile_is_safe_url($src, true)) return '';
        return '<a href="' . profile_h($src) . '" target="_blank" rel="noopener">' . ($en ? 'Open on ' : 'Apri su ') . profile_h(preg_replace('/^www\./', '', (string)parse_url($src, PHP_URL_HOST))) . '</a>';
    }, $code) ?? '';

    $font = (string)($ctx['font'] ?? 'Poppins');
    $head = '<meta charset="utf-8"><base target="_blank">';
    if (($sheet = profile_font_stylesheet_url($font)) !== '') $head .= '<link rel="stylesheet" href="' . profile_h($sheet) . '">';
    if (str_contains($code, 'fa-')) $head .= '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@7.2.0/css/all.min.css">';
    $head .= '<style>:root{' . ($ctx['vars'] ?? '') . '}'
        . 'html{color-scheme:' . (($ctx['theme'] ?? 'dark') === 'light' ? 'light' : 'dark') . '}'
        . 'body{display:flow-root;margin:0;background:transparent;color:var(--text);font:15px/1.6 ' . profile_font_css_family($font) . ';overflow-wrap:anywhere}'
        . '*{box-sizing:border-box}img,video{max-width:100%;height:auto}a{color:var(--link)}</style>';

    // Stesso schema di colori dentro e fuori, o il browser mette un fondo pieno sotto la cornice.
    return '<iframe class="pb-html" data-pf-html style="color-scheme:' . (($ctx['theme'] ?? 'dark') === 'light' ? 'light' : 'dark') . '" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" loading="lazy" title="' . ($en ? 'Custom content' : 'Contenuto personalizzato') . '" srcdoc="'
        . profile_h('<!doctype html><html lang="' . ($en ? 'en' : 'it') . '"><head>' . $head . '</head><body>' . $code . '</body></html>') . '"></iframe>';
}

/** @param array{lang:string,font:string,theme:string,vars:string} $ctx */
function profile_block_piece_html(array $p, array $ctx): string
{
    $en = $ctx['lang'] === 'en';
    $css = static fn(array $style): string => ($style = implode(';', array_filter($style))) !== '' ? ' style="' . profile_h($style) . '"' : '';
    $align = isset($p['align']) ? 'text-align:' . $p['align'] : '';
    $color = isset($p['color']) ? 'color:' . $p['color'] : '';

    switch ($p['t']) {
        case 'text':
            $plain = !empty($p['plain']);
            return '<div class="pf-md' . ($plain ? ' is-plain' : '') . '"' . $css([$align, $color, isset($p['size']) ? 'font-size:' . $p['size'] . 'px' : '']) . '>'
                . ($plain ? nl2br(profile_h($p['md'])) : profile_markdown_to_html($p['md'])) . '</div>';

        case 'title':
            $size = (int)($p['size'] ?? 28);
            // I titoli grandi si stringono da soli dove lo spazio manca.
            $fit = $size > 26 ? 'font-size:clamp(' . round(min($size, 22 + $size * 0.2)) . 'px,' . round($size / 5.2, 1) . 'cqi,' . $size . 'px)' : 'font-size:' . $size . 'px';
            $tag = isset($p['tag']) ? ' <span class="pf-tag"' . $css([isset($p['tag_bg']) ? '--tag-bg:' . $p['tag_bg'] : '', isset($p['tag_color']) ? '--tag-fg:' . $p['tag_color'] : '']) . '>' . profile_h($p['tag']) . '</span>' : '';
            return '<h3 class="pb-title' . (!empty($p['caps']) ? ' is-caps' : '') . '"' . $css([$fit, $align, $color, isset($p['font']) ? 'font-family:' . profile_font_css_family($p['font']) : '']) . '>' . profile_h($p['text'] ?? '') . $tag . '</h3>';

        case 'image':
            return profile_block_image_html($p, $ctx['lang']);

        case 'gallery':
            $count = count($p['images']);
            $html = '<div class="pb-gallery pb-g-' . ($p['layout'] ?? 'grid') . '" data-count="' . $count . '" data-pf-gallery' . $css([
                isset($p['cols']) ? '--cols:' . $p['cols'] : '', isset($p['ratio']) ? '--ratio:' . $p['ratio'] : '',
                isset($p['gap']) ? '--gap:' . $p['gap'] . 'px' : '', isset($p['radius']) ? '--round:' . profile_block_radius_css($p['radius']) : '',
            ]) . '>';
            foreach ($p['images'] as $i => $image) {
                $focus = profile_item_focus_css($image['focus'] ?? null);
                $html .= '<button type="button" data-pf-zoom aria-label="' . profile_h($image['alt'] ?? ($en ? 'Open image ' : 'Apri immagine ') . ($i + 1)) . '"><img src="' . profile_h($image['url']) . '" alt="' . profile_h($image['alt'] ?? '') . '" loading="lazy"' . ($focus !== '' ? ' style="' . $focus . '"' : '') . '></button>';
            }
            return $html . '</div>';

        case 'video':
            $video = '<video src="' . profile_h($p['url']) . '" playsinline ' . (!empty($p['loop']) ? 'autoplay muted loop preload="auto" data-pf-loop' : 'controls preload="metadata"') . '></video>';
            return profile_block_media_html($p, $video);

        case 'columns':
            $html = '<div class="pb-columns" data-count="' . count($p['cols']) . '"' . $css([isset($p['gap']) ? '--gap:' . $p['gap'] . 'px' : '', isset($p['valign']) ? 'align-items:' . $p['valign'] : '']) . '>';
            foreach ($p['cols'] as $column) $html .= profile_block_stack_html($column, $ctx);
            return $html . '</div>';

        case 'quote':
            return '<figure class="pb-quote pb-q-' . ($p['style'] ?? 'bar') . '"><blockquote>' . profile_markdown_to_html($p['text']) . '</blockquote>' . (isset($p['author']) ? '<figcaption>' . profile_h($p['author']) . '</figcaption>' : '') . '</figure>';

        case 'divider':
            $style = $p['style'] ?? 'line';
            $symbol = $style === 'symbol' ? profile_block_icon_html($p['symbol'] ?? 'fa-solid fa-star') : '';
            return '<div class="pb-divider pb-d-' . $style . '" role="separator"' . $css([$color, isset($p['space']) ? '--space:' . $p['space'] . 'px' : '', isset($p['width']) ? '--w:' . $p['width'] . '%' : '']) . '>' . $symbol . '</div>';

        case 'level':
            $value = (int)($p['value'] ?? 0);
            return '<div class="pb-level"' . $css(['--v:' . round($value / 100, 2), isset($p['color']) ? '--fill:' . $p['color'] : '']) . '><b>' . profile_h($p['label']) . '</b><span>' . profile_h($p['note'] ?? $value . '%') . '</span>'
                . '<span class="pb-level__bar" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $value . '" aria-label="' . profile_h($p['label']) . '"><i></i></span></div>';

        case 'facts':
            $html = '<dl class="pb-facts' . (!empty($p['split']) ? ' is-split' : '') . '">';
            foreach ($p['rows'] as $row) {
                $html .= '<div><dt>' . (isset($row['icon']) ? '<span class="pb-facts__i">' . profile_block_icon_html($row['icon']) . '</span>' : '') . profile_h($row['k'] ?? '') . '</dt><dd>' . profile_h($row['v'] ?? '') . '</dd></div>';
            }
            return $html . '</dl>';

        case 'buttons':
            $html = '<div class="pb-buttons is-' . ($p['align'] ?? 'left') . '">';
            foreach ($p['items'] as $item) {
                $fill = $item['color'] ?? null;
                $line = ($item['style'] ?? '') === 'line';
                $html .= '<a class="pb-button' . ($line ? ' is-line' : '') . '" href="' . profile_h($item['url']) . '" target="_blank" rel="noopener noreferrer"' . $css($fill === null ? [] : ['--fill:' . $fill, '--on-fill:' . ($line ? 'inherit' : profile_style_contrast_text($fill))]) . '>'
                    . profile_block_icon_html($item['icon'] ?? '') . '<span>' . profile_h($item['label']) . '</span></a>';
            }
            return $html . '</div>';

        case 'fold':
            return '<details class="pb-fold"' . (!empty($p['open']) ? ' open' : '') . '><summary>' . profile_h($p['title'] ?? ($en ? 'Show' : 'Mostra')) . '<i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary><div class="pf-md">' . profile_markdown_to_html($p['md']) . '</div></details>';

        case 'countdown':
            $at = profile_block_countdown_at($p);
            $left = max(0, $at - time());
            $units = [[intdiv($left, 86400), $en ? 'days' : 'giorni'], [intdiv($left, 3600) % 24, $en ? 'hours' : 'ore'], [intdiv($left, 60) % 60, $en ? 'minutes' : 'minuti'], [$left % 60, $en ? 'seconds' : 'secondi']];
            $html = '<div class="pb-count" data-pf-count="' . $at . '"' . ($left === 0 ? ' data-over' : '') . '>' . (isset($p['label']) ? '<p class="pb-count__label">' . profile_h($p['label']) . '</p>' : '');
            if ($left === 0 && isset($p['done'])) return $html . '<p class="pb-count__done">' . profile_h($p['done']) . '</p></div>';
            $html .= '<div class="pb-count__row" role="timer">';
            foreach ($units as $i => [$value, $name]) $html .= '<span><b>' . ($i ? str_pad((string)$value, 2, '0', STR_PAD_LEFT) : $value) . '</b>' . $name . '</span>';
            return $html . '</div>' . (isset($p['done']) ? '<p class="pb-count__done" hidden>' . profile_h($p['done']) . '</p>' : '') . '</div>';

        case 'html':
            return profile_block_html_frame($p['code'], $ctx);
    }
    return '';
}

/**
 * Una pila di pezzi. Un'immagine «accanto» prende con se' i pezzi che la
 * seguono, fino alla prossima immagine accanto o a un divisore.
 */
function profile_block_stack_html(array $pieces, array $ctx): string
{
    $html = '<div class="pb-stack">';
    for ($i = 0, $n = count($pieces); $i < $n; $i++) {
        $piece = $pieces[$i];
        if ($piece['t'] !== 'image' || empty($piece['side'])) {
            $html .= profile_block_piece_html($piece, $ctx);
            continue;
        }
        $beside = [];
        while ($i + 1 < $n && $pieces[$i + 1]['t'] !== 'divider' && !($pieces[$i + 1]['t'] === 'image' && !empty($pieces[$i + 1]['side']))) {
            $beside[] = $pieces[++$i];
        }
        $width = max(15, min(80, (int)($piece['width'] ?? 40)));
        $left = $piece['side'] === 'left';
        $image = profile_block_piece_html($piece, $ctx);
        $text = profile_block_stack_html($beside, $ctx);
        $html .= '<div class="pb-side is-' . $piece['side'] . '" style="--cols:' . ($left ? $width . 'fr ' . (100 - $width) . 'fr' : (100 - $width) . 'fr ' . $width . 'fr') . '">' . ($left ? $image . $text : $text . $image) . '</div>';
    }
    return $html . '</div>';
}

/** Un blocco intero. Vuoto se, tolto quello che non si puo' mostrare, non resta niente. */
function profile_block_html(array $design, array $ctx): string
{
    if (!$design['pieces']) return '';
    $s = $design['style'];
    $bg = $s['bg'] ?? '';
    if (($bg === 'image' && empty($s['image'])) || ($bg === 'color' && empty($s['color'])) || ($bg === 'gradient' && empty($s['color']) && empty($s['color2']))) $bg = '';

    $class = ['pb', 'pb-w-' . ($s['w'] ?? 'full')];
    $style = [];
    if ($bg !== '') $class[] = 'has-bg pb-bg-' . $bg;
    if (isset($s['align'])) $class[] = 'is-' . $s['align'];

    // Su uno sfondo suo il testo deve leggersi: senza una scelta, bianco o nero.
    $text = $s['text'] ?? match ($bg) {
        'color' => profile_style_contrast_text($s['color']),
        'gradient' => profile_style_contrast_text($s['color'] ?? $s['color2']),
        'image' => '#ffffff',
        default => null,
    };
    if ($text !== null) $style[] = '--text:' . $text . ';--muted:color-mix(in srgb,' . $text . ' 76%,transparent);color:' . $text;
    // Su un colore l'accento puo' essere lo sfondo stesso: barre ed evidenziati prendono la tinta del testo.
    if (in_array($bg, ['color', 'gradient'], true)) $style[] = '--pf-hi:' . $text . ';--pf-fill:' . $text . ';--pf-on-fill:' . profile_style_contrast_text($text);
    if ($bg === 'color') $style[] = '--bg:' . $s['color'];
    if ($bg === 'gradient') $style[] = '--bg:linear-gradient(' . ($s['angle'] ?? 135) . 'deg,' . ($s['color'] ?? $s['color2']) . ',' . ($s['color2'] ?? $s['color']) . ')';
    foreach (['radius' => 'px', 'pad' => 'px', 'min' => 'px', 'border' => 'px'] as $key => $unit) {
        if (isset($s[$key])) $style[] = '--' . $key . ':' . $s[$key] . $unit;
    }
    if (!empty($s['border'])) $class[] = 'has-border';
    if (isset($s['border_color'])) $style[] = '--line:' . $s['border_color'];
    if (isset($s['font'])) {
        $family = profile_font_css_family($s['font']);
        $style[] = 'font-family:' . $family . ';--pf-strong:' . $family . ';--profile-font:' . $family;
        $ctx['font'] = $s['font'];
    }
    if ($text !== null) $ctx['vars'] .= ';--text:' . $text;

    $image = '';
    if ($bg === 'image') {
        $focus = profile_item_focus_css($s['focus'] ?? null);
        $image = '<span class="pb-photo" style="--dim:' . round(($s['dim'] ?? 35) / 100, 2) . (isset($s['blur']) ? ';--blur:' . $s['blur'] . 'px' : '') . '"><img src="' . profile_h($s['image']) . '" alt="" loading="lazy"' . ($focus !== '' ? ' style="' . $focus . '"' : '') . '></span>';
    }

    return '<article class="' . implode(' ', $class) . '"' . ($style ? ' style="' . profile_h(implode(';', $style)) . '"' : '') . '>' . $image . profile_block_stack_html($design['pieces'], $ctx) . '</article>';
}
