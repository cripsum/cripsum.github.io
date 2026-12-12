/* GODO! — gli oggetti delle carte Caos che si muovono sul tavolo (window.GODOPROPS): la calamita del Furto, lo specchio,
 * la lente della Sbirciata, il pacco del Regalo, la bomba di colore. Sono gli stessi disegni delle carte
 * (assets/godo/cards/k-*.svg), divisi nei pezzi che si animano:
 *
 *   magnet()      i poli guardano in basso; .gp-forza = le linee che tirano
 *   mirror()      .gp-lampo = il riflesso che passa quando il cumulo ci rimbalza
 *   lens()        la lente con l'occhio dentro; .gp-occhio, .gp-iride
 *   eye()         solo l'occhio, per l'avviso a chi e' osservato (si guarda intorno da solo)
 *   gift()        .gp-coperchio si apre (classe is-open sull'oggetto)
 *   bomb(colore)  .gp-miccia (lunga 100) si accorcia, .gp-scintilla ci corre sopra
 *   splat(colore) la macchia su chi e' colpito, check() il sigillo di chi si salva
 *
 * Qui solo SVG: i movimenti sono in table.js, i pezzi animati dal CSS in table.css.
 */
(function () {
    'use strict';
    const INK = '#15161A';
    const PAPER = '#FBFAF6';
    const COL = { r: '#E52521', b: '#1E64D8', g: '#229A48', y: '#F2C21A' };
    const DARK = { r: '#8E1512', b: '#123C86', g: '#125A29', y: '#A87A08' };
    const LIGHT = { r: '#FF7A6E', b: '#7FB0FF', g: '#6BD68C', y: '#FFE68A' };
    let n = 0;
    const uid = (k) => 'gp' + k + (++n);
    const svg = (box, inner) => `<svg viewBox="${box}" aria-hidden="true" focusable="false">${inner}</svg>`;

    function magnet() {
        const g = uid('m');
        const u = 'M-16,30 L-16,-4 C-16,-27 16,-27 16,-4 L16,30';
        return svg('-36 -36 72 82', `<defs><linearGradient id="${g}" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#FF5A50"/><stop offset=".5" stop-color="${COL.r}"/><stop offset="1" stop-color="#B3140F"/></linearGradient></defs>
            <g class="gp-forza" fill="none" stroke="${PAPER}" stroke-width="2.6" stroke-linecap="round"><path d="M-9,36 Q0,41 9,36"/><path d="M-14,40 Q0,48 14,40"/></g>
            <g fill="none" stroke-linejoin="round"><path d="${u}" stroke="${INK}" stroke-width="19.5"/><path d="M-16,28.4 L-16,-4 C-16,-27 16,-27 16,-4 L16,28.4" stroke="${COL.r}" stroke-width="14"/>
            <path d="M-21,16 L-21,-5 C-20,-24 4,-31 14,-20" stroke="#FF8A80" stroke-opacity=".75" stroke-width="2.6" stroke-linecap="round"/>
            <path d="M-16,28.4 L-16,17 M16,28.4 L16,17" stroke="${PAPER}" stroke-width="14"/><path d="M-11,28.4 L-11,17 M21,28.4 L21,17" stroke="#C9CED6" stroke-width="4"/>
            <path d="M-23,16.4 L-9,16.4 M9,16.4 L23,16.4" stroke="${INK}" stroke-width="2"/></g>`);
    }

    function mirror() {
        const a = uid('a'), c = uid('c');
        const shield = 'M0,-44 L34,-32 L34,-2 C34,22 18,36 0,46 C-18,36 -34,22 -34,-2 L-34,-32 Z';
        return svg('-44 -54 88 112', `<defs><linearGradient id="${a}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#F7FAFC"/><stop offset=".48" stop-color="#C6D0DA"/><stop offset=".5" stop-color="#E9EEF3"/><stop offset="1" stop-color="#A9B6C3"/></linearGradient>
            <clipPath id="${c}"><path d="${shield}"/></clipPath></defs>
            <path d="${shield}" transform="scale(1.17)" fill="#E5B443" stroke="${INK}" stroke-width="3" stroke-linejoin="round"/><path d="${shield}" transform="scale(1.1)" fill="none" stroke="#FFE6A3" stroke-width="1.4"/>
            <path d="${shield}" fill="url(#${a})" stroke="${INK}" stroke-width="2.6" stroke-linejoin="round"/>
            <g clip-path="url(#${c})"><path d="M-40,18 L14,-50 L26,-50 L-40,34 Z" fill="#FFFFFF" opacity=".55"/><rect class="gp-lampo" x="-18" y="-70" width="30" height="140" fill="#FFFFFF" opacity=".9"/></g>`);
    }

    function lens() {
        const g = uid('l'), c = uid('c');
        return svg('-40 -40 98 98', `<defs><radialGradient id="${g}" cx=".36" cy=".3" r=".8"><stop offset="0" stop-color="#F2F8FF" stop-opacity=".5"/><stop offset=".6" stop-color="#BBD3F2" stop-opacity=".28"/><stop offset="1" stop-color="#6F93C4" stop-opacity=".42"/></radialGradient>
            <clipPath id="${c}"><circle r="29"/></clipPath></defs>
            <path d="M23,23 L48,48" stroke="${INK}" stroke-width="15" stroke-linecap="round"/><path d="M27,27 L48,48" stroke="#8A5A34" stroke-width="9.5" stroke-linecap="round"/><path d="M28,25 L47,44" stroke="#C68D57" stroke-width="2.4" stroke-linecap="round"/>
            <circle r="30" fill="url(#${g})"/>
            <g clip-path="url(#${c})"><g class="gp-occhio"><path d="M-26,0 C-16,-17 16,-17 26,0 C16,17 -16,17 -26,0 Z" fill="${PAPER}" stroke="${INK}" stroke-width="2.6"/>
            <g class="gp-iride"><circle r="9.6" fill="${COL.b}" stroke="${INK}" stroke-width="2"/><circle r="4" fill="${INK}"/><circle cx="3" cy="-3.2" r="1.9" fill="#fff"/></g></g></g>
            <circle r="31" fill="none" stroke="${INK}" stroke-width="9"/><circle r="31" fill="none" stroke="#E5B443" stroke-width="5.4"/><path d="M-29,-9 A30.5,30.5 0 0 1 -9,-29" fill="none" stroke="#FFF1C4" stroke-width="2.2" stroke-linecap="round"/>`);
    }

    const eye = () => svg('-30 -22 60 44', `<g class="gp-occhio"><path d="M-26,0 C-16,-17 16,-17 26,0 C16,17 -16,17 -26,0 Z" fill="${PAPER}" stroke="${INK}" stroke-width="2.6"/>
        <g class="gp-iride"><circle r="9.6" fill="${COL.b}" stroke="${INK}" stroke-width="2"/><circle r="4" fill="${INK}"/><circle cx="3" cy="-3.2" r="1.9" fill="#fff"/></g></g>`);

    function gift() {
        return svg('-42 -46 84 86', `<g stroke="${INK}" stroke-linejoin="round"><rect x="-30" y="-8" width="60" height="42" rx="4" fill="${COL.r}" stroke-width="3"/><path d="M18,-6 L28.5,-6 L28.5,32.5 L18,32.5 Z" fill="#000" fill-opacity=".16" stroke="none"/>
            <rect x="-6.5" y="-8" width="13" height="42" fill="${COL.y}" stroke-width="2.6"/><path class="gp-dentro" d="M-27,-7 L27,-7 L24,1 L-24,1 Z" fill="#4A0A08" stroke="none"/>
            <g class="gp-coperchio"><path d="M-5,-21 C-20,-42 -37,-32 -26,-21 Z M5,-21 C20,-42 37,-32 26,-21 Z" fill="${COL.y}" stroke-width="3"/><path d="M-9,-23 C-17,-32 -25,-31 -23,-25 M9,-23 C17,-32 25,-31 23,-25" fill="none" stroke="#B98808" stroke-width="2"/>
            <rect x="-35" y="-21" width="70" height="16" rx="4" fill="#E94642" stroke-width="3"/><path d="M-31,-17.5 L31,-17.5" stroke="#FF8D85" stroke-width="2" stroke-linecap="round"/><rect x="-6.5" y="-21" width="13" height="16" fill="${COL.y}" stroke-width="2.6"/><rect x="-5" y="-27" width="10" height="9" rx="3" fill="#FFDB55" stroke-width="2.4"/></g></g>`);
    }

    function bomb(c) {
        const g = uid('b');
        return svg('-44 -54 98 100', `<defs><radialGradient id="${g}" cx=".36" cy=".3" r=".78"><stop offset="0" stop-color="${LIGHT[c] || '#7C8394'}"/><stop offset=".5" stop-color="${COL[c] || '#454B59'}"/><stop offset="1" stop-color="${DARK[c] || '#252830'}"/></radialGradient></defs>
            <path d="M13,-24 C20,-42 36,-44 42,-32" fill="none" stroke="${INK}" stroke-opacity=".35" stroke-width="8" stroke-linecap="round"/>
            <path class="gp-miccia" d="M42,-32 C36,-44 20,-42 13,-24" pathLength="100" fill="none" stroke="#D9B27A" stroke-width="4.4" stroke-linecap="round"/>
            <rect x="3" y="-34" width="18" height="13" rx="3" transform="rotate(33 12 -28)" fill="#5B616E" stroke="${INK}" stroke-width="2.6"/>
            <circle cx="-4" cy="8" r="31.5" fill="url(#${g})" stroke="${INK}" stroke-width="3"/><path d="M-25,-4 C-21,-15 -13,-20 -5,-21" fill="none" stroke="#fff" stroke-opacity=".7" stroke-width="5" stroke-linecap="round"/><path d="M14,30 C20,25 23,19 24,12" fill="none" stroke="#fff" stroke-opacity=".16" stroke-width="4" stroke-linecap="round"/>
            <g class="gp-scintilla" transform="translate(42 -32)"><g><path d="M0,-12 L2.6,-3.6 L11,-5 L4.2,1.6 L8,9 L0,5 L-8,9 L-4.2,1.6 L-11,-5 L-2.6,-3.6 Z" fill="#FFD43A" stroke="#FF8A1E" stroke-width="1.6" stroke-linejoin="round"/><circle r="3.1" fill="#fff"/></g></g>`);
    }

    const splat = (c) => svg('-50 -50 100 100', `<g fill="${COL[c] || COL.r}" stroke="${DARK[c] || INK}" stroke-width="2.2" stroke-linejoin="round"><path d="M-4,-33 C6,-40 13,-30 14,-22 C22,-30 35,-27 32,-15 C42,-10 39,4 29,6 C36,16 27,27 17,23 C14,36 -1,38 -6,26 C-16,34 -30,26 -25,14 C-38,11 -38,-5 -26,-8 C-34,-20 -22,-31 -12,-24 C-11,-28 -8,-31 -4,-33 Z"/>
        <circle cx="37" cy="-31" r="5"/><circle cx="-39" cy="23" r="4.2"/><circle cx="33" cy="33" r="3.6"/><circle cx="-35" cy="-31" r="3.4"/></g><path d="M-15,-14 C-10,-21 -3,-23 3,-22" fill="none" stroke="#fff" stroke-opacity=".6" stroke-width="4" stroke-linecap="round"/>`);
    const check = () => svg('-32 -32 64 64', `<circle r="23" fill="#0f1f15" stroke="#30d158" stroke-width="4.5"/><path d="M-10,1 L-3,9 L11,-8" fill="none" stroke="#30d158" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/>`);

    window.GODOPROPS = { magnet, mirror, lens, eye, gift, bomb, splat, check, COL, DARK, LIGHT };
})();
