<?php

declare(strict_types=1);

/**
 * Le immagini SVG caricate dal pannello (api/admin/upload_media.php), ripulite
 * prima di salvarle.
 *
 * Un SVG e' un documento, non solo un'immagine: dentro un <img> non esegue
 * niente, ma aperto da solo (img/cosmetici/x.svg nella barra degli indirizzi)
 * gira con l'origine del sito. Qui resta solo il disegno:
 * - elementi da una lista chiusa (forme, testo, sfumature, filtri, maschere,
 *   animazioni); script, foreignObject, link <a>, iframe e il resto spariscono
 *   con tutto quello che contengono;
 * - niente attributi on…, niente attributi in namespace sconosciuti;
 * - href solo verso un pezzo dello stesso file (#id) o un'immagine data: in
 *   base64; url(…) negli stili solo verso #id; niente @import;
 * - niente DOCTYPE ed entita' (niente file esterni, niente «billion laughs»),
 *   niente istruzioni di elaborazione (xml-stylesheet);
 * - le animazioni non possono cambiare href ne' gli on….
 * Se la radice non ha larghezza e altezza ma ha il viewBox, le prende dal
 * viewBox: senza, alcuni browser disegnano l'SVG a 0×0 nei canvas.
 *
 * Restituisce l'SVG pulito, o null se il file non e' un SVG leggibile.
 */

const CRIPSUM_SVG_NS = 'http://www.w3.org/2000/svg';
const CRIPSUM_SVG_XLINK = 'http://www.w3.org/1999/xlink';
const CRIPSUM_SVG_MAX = 1024 * 1024;

const CRIPSUM_SVG_ELEMENTS = [
    'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'metadata', 'switch', 'view',
    'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
    'text', 'tspan', 'textpath',
    'lineargradient', 'radialgradient', 'stop', 'pattern', 'clippath', 'mask', 'marker', 'image', 'style',
    'filter', 'feblend', 'fecolormatrix', 'fecomponenttransfer', 'fecomposite', 'feconvolvematrix',
    'fediffuselighting', 'fedisplacementmap', 'fedistantlight', 'fedropshadow', 'feflood',
    'fefunca', 'fefuncb', 'fefuncg', 'fefuncr', 'fegaussianblur', 'feimage', 'femerge', 'femergenode',
    'femorphology', 'feoffset', 'fepointlight', 'fespecularlighting', 'fespotlight', 'fetile', 'feturbulence',
    'animate', 'animatetransform', 'animatemotion', 'mpath', 'set',
];

function cripsum_svg_clean(string $raw): ?string
{
    if ($raw === '' || strlen($raw) > CRIPSUM_SVG_MAX || !class_exists('DOMDocument')) {
        return null;
    }
    // Un BOM all'inizio si toglie; DOCTYPE ed entita' non si accettano proprio.
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? '';
    if (preg_match('/<!DOCTYPE|<!ENTITY/i', $raw)) {
        return null;
    }

    $dom = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $ok = $dom->loadXML($raw, LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $root = $dom->documentElement;
    if (!$ok || !$root || strtolower($root->localName) !== 'svg' || $root->namespaceURI !== CRIPSUM_SVG_NS) {
        return null;
    }

    // Istruzioni di elaborazione (xml-stylesheet e simili) fuori e dentro la radice.
    $xpath = new DOMXPath($dom);
    foreach (iterator_to_array($xpath->query('//processing-instruction()')) as $pi) {
        $pi->parentNode->removeChild($pi);
    }

    cripsum_svg_walk($root);

    $w = trim($root->getAttribute('width'));
    $h = trim($root->getAttribute('height'));
    if (($w === '' || $h === '') && preg_match('/^\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)\s*$/', $root->getAttribute('viewBox'), $m)) {
        if ($w === '') {
            $root->setAttribute('width', $m[1]);
        }
        if ($h === '') {
            $root->setAttribute('height', $m[2]);
        }
    }

    $out = $dom->saveXML($root);
    return $out === false || $out === '' ? null : $out . "\n";
}

/** Toglie quello che non e' disegno da un elemento e dai suoi figli. */
function cripsum_svg_walk(DOMElement $el): void
{
    foreach (iterator_to_array($el->childNodes) as $child) {
        if ($child instanceof DOMElement) {
            if ($child->namespaceURI !== CRIPSUM_SVG_NS || !in_array(strtolower($child->localName), CRIPSUM_SVG_ELEMENTS, true)) {
                $el->removeChild($child);
                continue;
            }
            cripsum_svg_walk($child);
        } elseif ($child instanceof DOMProcessingInstruction) {
            $el->removeChild($child);
        } elseif ($child instanceof DOMText && strtolower($el->localName) === 'style') {
            $child->data = cripsum_svg_css($child->data);
        }
    }

    $name = strtolower($el->localName);
    foreach (iterator_to_array($el->attributes) as $attr) {
        /** @var DOMAttr $attr */
        $local = strtolower($attr->localName);
        $ns = (string)$attr->namespaceURI;
        $value = (string)$attr->value;
        $drop = false;
        if ($ns !== '' && $ns !== CRIPSUM_SVG_XLINK && $ns !== 'http://www.w3.org/XML/1998/namespace') {
            $drop = true; // attributi di altri vocabolari (Inkscape, Illustrator…): non servono al disegno
        } elseif (str_starts_with($local, 'on')) {
            $drop = true;
        } elseif ($local === 'href') {
            $drop = !cripsum_svg_href_ok($value);
        } elseif ($local === 'style') {
            $attr->value = cripsum_svg_css($value);
        } elseif (preg_match('/(?:java|vb)script\s*:|data\s*:\s*(?!image\/(?:png|jpe?g|gif|webp);base64,)/i', preg_replace('/[\x00-\x20]+/', '', $value) ?? '')) {
            $drop = true;
        } elseif (in_array($local, ['attributename'], true) && preg_match('/^(?:.*:)?(?:href|on.*)$/i', trim($value))) {
            $drop = true;
        }
        if ($drop) {
            $el->removeAttributeNode($attr);
        }
    }

    // Un'animazione che non dice piu' cosa anima (attributeName tolto) non deve restare a toccare href per default.
    if (in_array($name, ['animate', 'set'], true) && !$el->hasAttribute('attributeName')) {
        $el->parentNode?->removeChild($el);
    }
}

/** href ammessi: un pezzo dello stesso file, o un'immagine raster in base64. */
function cripsum_svg_href_ok(string $value): bool
{
    $v = trim($value);
    return (bool)preg_match('/^#[A-Za-z_][\w.:-]*$/', $v)
        || (bool)preg_match('#^data:image/(?:png|jpe?g|gif|webp);base64,[A-Za-z0-9+/=\s]+$#', $v);
}

/** Gli stili: niente @import, niente url() verso fuori, niente espressioni o script. */
function cripsum_svg_css(string $css): string
{
    // Gli escape CSS (\69 per «i») servirebbero solo a nascondere @import o url(): via.
    $css = str_replace('\\', '', $css);
    $css = preg_replace('/@import[^;]*;?/i', '', $css) ?? '';
    $css = preg_replace_callback('/url\(\s*([\'"]?)(.*?)\1\s*\)/i', static fn(array $m): string => preg_match('/^#[A-Za-z_][\w.:-]*$/', trim($m[2])) ? $m[0] : 'none', $css) ?? '';
    $css = preg_replace('/expression\s*\(|(?:java|vb)script\s*:|-moz-binding|behavior\s*:/i', '', $css) ?? '';
    return $css;
}
