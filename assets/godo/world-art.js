/* GODO! — l'arte del tavolo 2.5D (assets/godo/world.js la mette in scena).
 *
 * Tutto SVG disegnato nel codice, nello stile delle carte: forme pulite, contorno scuro sottile, ombre e luci
 * morbide, nessun alone colorato ai lati. Ogni funzione restituisce una stringa SVG.
 * Gli id interni cominciano tutti con gdw- (la pagina ha anche le maschere delle sleeve).
 *
 * window.GODOART = { rooms: { bar, club, salotto }, air: { bar, club }, O: { ...oggetti } }
 * Nato dal prototipo di proposte-home/godo-tavolo (F0), approvato dall'owner il 2026-12-10.
 */
(function () {
    'use strict';
    let seed = 11;
    const rnd = () => ((seed = (seed * 16807) % 2147483647) - 1) / 2147483646;
    const f = (n) => +n.toFixed(1);
    const INK = '#0b0b0c';
    const HAND = 'Caveat, \'Segoe Print\', \'Bradley Hand\', cursive';
    const SANS = 'Poppins, sans-serif';
    const EMBLEM = '/assets/godo/cards/emblem.svg';

    // ── Stanze (viewBox 1600x1000, riempiono lo schermo) ────────────────────
    function bottle(x, y, h, w, col, kind) {
        const n = w * 0.34, nh = h * 0.34, sh = h * 0.12;
        const body = kind === 1
            ? `M${f(x - w / 2)} ${y} v${f(-(h - nh - sh))} q0 ${f(-sh)} ${f(w / 2 - n / 2)} ${f(-sh)} v${f(-nh)} h${f(n)} v${f(nh)} q${f(w / 2 - n / 2)} 0 ${f(w / 2 - n / 2)} ${f(sh)} v${f(h - nh - sh)}z`
            : `M${f(x - w / 2)} ${y} v${f(-(h - nh))} q0 ${f(-sh * 1.6)} ${f(w / 2 - n / 2)} ${f(-sh * 1.9)} v${f(-(nh - sh * 1.9))} h${f(n)} v${f(nh - sh * 1.9)} q${f(w / 2 - n / 2)} ${f(sh * 0.3)} ${f(w / 2 - n / 2)} ${f(sh * 1.9)} v${f(h - nh)}z`;
        return `<path d="${body}" fill="${col}" stroke="${INK}" stroke-width="2" stroke-opacity=".6"/>
            <rect x="${f(x - w / 2 + w * 0.16)}" y="${f(y - (h - nh) * 0.82)}" width="${f(w * 0.12)}" height="${f((h - nh) * 0.64)}" rx="${f(w * 0.06)}" fill="#fff" opacity=".16"/>
            <rect x="${f(x - w * 0.34)}" y="${f(y - (h - nh) * 0.55)}" width="${f(w * 0.68)}" height="${f((h - nh) * 0.26)}" rx="2" fill="#e8d9b8" opacity=".5"/>`;
    }
    const FLOOR_LINES = '<g stroke="#000" stroke-opacity=".35" stroke-width="2">' + Array.from({ length: 9 }, (_, i) => `<line x1="${-200 + i * 240}" y1="1000" x2="${560 + i * 60}" y2="640"/>`).join('') + '</g>';
    const floor = (id, a, b, planks) => `<defs><linearGradient id="${id}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${a}"/><stop offset="1" stop-color="${b}"/></linearGradient></defs>
        <rect x="0" y="640" width="1600" height="360" fill="url(#${id})"/>${planks ? FLOOR_LINES : ''}<rect x="0" y="636" width="1600" height="8" fill="#000" opacity=".55"/>`;

    function bar(lang) {
        seed = 7;
        let shelves = '';
        const cols = ['#4a2a12', '#1f3a22', '#5a1d18', '#2a2016', '#6a4a1a', '#183028', '#3a1a2a'];
        for (const [y, x0, x1] of [[322, 20, 560], [322, 1040, 1580], [520, 0, 470], [520, 1130, 1600]]) {
            shelves += `<rect x="${x0 - 10}" y="${y}" width="${x1 - x0 + 20}" height="16" fill="#2a170c" stroke="${INK}" stroke-opacity=".5" stroke-width="2"/>
                <rect x="${x0 - 10}" y="${y + 16}" width="${x1 - x0 + 20}" height="10" fill="#0c0705" opacity=".8"/>`;
            for (let x = x0 + 18; x < x1 - 10; x += 26 + rnd() * 22) {
                shelves += bottle(f(x), y, f(80 + rnd() * 62), f(22 + rnd() * 12), cols[Math.floor(rnd() * cols.length)], rnd() > 0.5 ? 1 : 0);
            }
        }
        const en = lang === 'en';
        return `<svg viewBox="0 0 1600 1000" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
        <defs>
            <pattern id="gdw-mt" width="132" height="58" patternUnits="userSpaceOnUse">
                <rect width="132" height="58" fill="#0e0806"/>
                <rect x="2" y="2" width="62" height="25" rx="2.5" fill="#3a1f15"/><rect x="68" y="2" width="62" height="25" rx="2.5" fill="#331b12"/>
                <rect x="-31" y="31" width="62" height="25" rx="2.5" fill="#2e1910"/><rect x="35" y="31" width="62" height="25" rx="2.5" fill="#3d2117"/><rect x="101" y="31" width="62" height="25" rx="2.5" fill="#2f1a11"/>
            </pattern>
            <filter id="gdw-gr" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency=".85" numOctaves="2" stitchTiles="stitch"/>
                <feColorMatrix values="0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 .5 0"/></filter>
            <filter id="gdw-dof"><feGaussianBlur stdDeviation="2.4"/></filter>
            <radialGradient id="gdw-cal" cx="50%" cy="22%" r="70%"><stop offset="0" stop-color="#ffb661" stop-opacity=".26"/><stop offset=".55" stop-color="#ff9f3a" stop-opacity=".06"/><stop offset="1" stop-color="#000" stop-opacity="0"/></radialGradient>
        </defs>
        <rect width="1600" height="1000" fill="url(#gdw-mt)"/>
        <rect class="gdw-grana" width="1600" height="1000" filter="url(#gdw-gr)" opacity=".55"/>
        <g filter="url(#gdw-dof)" opacity=".92">${shelves}
            <g transform="translate(1210 120)">
                <rect x="-8" y="-8" width="236" height="166" rx="6" fill="#3a2414" stroke="${INK}" stroke-width="3"/>
                <rect width="220" height="150" rx="3" fill="#131614"/>
                <text x="110" y="62" text-anchor="middle" font-family="${HAND}" font-size="52" font-weight="700" fill="#efe9dc" opacity=".88">GODO!</text>
                <text x="110" y="98" text-anchor="middle" font-family="${HAND}" font-size="25" fill="#efe9dc" opacity=".7">${en ? 'tournament tonight 9pm' : 'torneo stasera ore 21'}</text>
                <text x="110" y="128" text-anchor="middle" font-family="${HAND}" font-size="22" fill="#f2c21a" opacity=".7">${en ? '+4 = next round on you' : '+4 = giro offerto'}</text>
            </g>
            <g transform="translate(200 110)">
                <rect x="-6" y="-6" width="162" height="208" rx="4" fill="#20140c" stroke="${INK}" stroke-width="3"/>
                <rect width="150" height="196" fill="#c9b48a"/><rect x="10" y="10" width="130" height="176" fill="#e52521"/>
                <circle cx="75" cy="92" r="46" fill="#f2c21a" stroke="${INK}" stroke-width="4"/>
                <text x="75" y="100" text-anchor="middle" font-family="${SANS}" font-weight="700" font-size="23" letter-spacing="-.5" fill="#e52521" stroke="${INK}" stroke-width="1.4" paint-order="stroke">GODO!</text>
                <text x="75" y="170" text-anchor="middle" font-family="${SANS}" font-weight="600" font-size="13" fill="#fff6e0">${en ? 'THE BAR GAME' : 'IL GIOCO DEL BAR'}</text>
            </g>
        </g>
        ${floor('gdw-pav1', '#1c100a', '#080403', true)}
        <rect width="1600" height="1000" fill="url(#gdw-cal)"/>
        </svg>`;
    }

    function club() {
        seed = 19;
        let city = '', bokeh = '', lit = '';
        let x = 270;
        while (x < 1330) {
            const w = 40 + rnd() * 70, h = 90 + rnd() * 230;
            city += `<rect x="${f(x)}" y="${f(470 - h)}" width="${f(w)}" height="${f(h)}" fill="#0a0807"/>`;
            for (let k = 0; k < h / 14; k++) {
                if (rnd() < 0.36) lit += `<rect x="${f(x + 5 + rnd() * (w - 12))}" y="${f(470 - h + 8 + k * 14)}" width="3.4" height="5.2" fill="${rnd() < 0.8 ? '#ffc070' : '#fff1d2'}" opacity="${f(0.45 + rnd() * 0.5)}"/>`;
            }
            x += w + 4 + rnd() * 10;
        }
        for (let k = 0; k < 46; k++) {
            const c = ['#ffb347', '#ffd9a0', '#ff8a4a', '#fff2d8', '#ffcf70'][Math.floor(rnd() * 5)];
            bokeh += `<circle cx="${f(280 + rnd() * 1040)}" cy="${f(250 + rnd() * 230)}" r="${f(5 + rnd() * 22)}" fill="${c}" opacity="${f(0.08 + rnd() * 0.32)}"/>`;
        }
        return `<svg viewBox="0 0 1600 1000" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
        <defs>
            <pattern id="gdw-dg" width="34" height="1000" patternUnits="userSpaceOnUse"><rect width="34" height="1000" fill="#110c0a"/><rect width="2" height="1000" fill="#000" opacity=".7"/><rect x="2" width="1.2" height="1000" fill="#3a2a20" opacity=".5"/></pattern>
            <linearGradient id="gdw-sky" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0d0a09"/><stop offset=".65" stop-color="#21150d"/><stop offset="1" stop-color="#3a220f"/></linearGradient>
            <filter id="gdw-bk"><feGaussianBlur stdDeviation="3.2"/></filter><filter id="gdw-b1"><feGaussianBlur stdDeviation="1.1"/></filter>
            <linearGradient id="gdw-rif" x1="0" y1="0" x2="1" y2="1"><stop offset=".38" stop-color="#fff" stop-opacity="0"/><stop offset=".47" stop-color="#fff" stop-opacity=".07"/><stop offset=".52" stop-color="#fff" stop-opacity="0"/></linearGradient>
        </defs>
        <rect width="1600" height="1000" fill="url(#gdw-dg)"/>
        <rect x="250" y="20" width="1100" height="470" fill="url(#gdw-sky)"/>
        <g filter="url(#gdw-b1)">${city}${lit}</g>
        <g filter="url(#gdw-bk)">${bokeh}</g>
        <g class="gdw-pioggia" stroke="#cfd8e0" stroke-opacity=".16" stroke-width="1.2">${Array.from({ length: 34 }, () => { const px = f(260 + rnd() * 1080), py = f(30 + rnd() * 440); return `<line x1="${px}" y1="${py}" x2="${f(px - 3)}" y2="${f(py + 14 + rnd() * 10)}"/>`; }).join('')}</g>
        <rect x="250" y="20" width="1100" height="470" fill="url(#gdw-rif)"/>
        <g fill="#070504" stroke="#2a1d15" stroke-width="2">
            <rect x="236" y="8" width="1128" height="18"/><rect x="236" y="484" width="1128" height="22"/>
            <rect x="236" y="8" width="18" height="498"/><rect x="1346" y="8" width="18" height="498"/>
            <rect x="520" y="8" width="12" height="498"/><rect x="794" y="8" width="12" height="498"/><rect x="1068" y="8" width="12" height="498"/>
        </g>
        <rect x="0" y="506" width="1600" height="494" fill="#0b0807"/>
        ${floor('gdw-pav2', '#140a09', '#040202', false)}
        </svg>`;
    }

    function salotto() {
        seed = 31;
        let books = '';
        let bx = 1178;
        const bc = ['#7a3b2a', '#3d5a4a', '#c99a4a', '#5a4a6a', '#8a6a3a', '#2f4a5a', '#a0522d', '#6a7a3a'];
        while (bx < 1500) {
            const w = 16 + rnd() * 14, h = 70 + rnd() * 34;
            books += `<rect x="${f(bx)}" y="${f(330 - h)}" width="${f(w)}" height="${f(h)}" rx="2" fill="${bc[Math.floor(rnd() * bc.length)]}" stroke="${INK}" stroke-opacity=".5" stroke-width="1.5"/>
                <rect x="${f(bx + 3)}" y="${f(330 - h + 10)}" width="${f(w - 6)}" height="3" fill="#f0e2c0" opacity=".45"/>`;
            bx += w + 1.5;
        }
        const leaf = (x, y, s, r) => `<path transform="translate(${x} ${y}) rotate(${r}) scale(${s})" d="M0 0c-30-20-62-60-40-110 8-18 30-28 40-6 10-22 34-12 40 6 22 50-10 90-40 110z" fill="#1f3a26" stroke="${INK}" stroke-width="3" stroke-opacity=".5"/>
            <path transform="translate(${x} ${y}) rotate(${r}) scale(${s})" d="M0 0v-104" stroke="#2f5a3a" stroke-width="3"/>`;
        return `<svg viewBox="0 0 1600 1000" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
        <defs>
            <pattern id="gdw-cart" width="44" height="1000" patternUnits="userSpaceOnUse"><rect width="44" height="1000" fill="#2b2019"/><rect x="20" width="4" height="1000" fill="#33261d"/></pattern>
            <linearGradient id="gdw-tram" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#6a4a3a"/><stop offset=".45" stop-color="#d9874a"/><stop offset=".8" stop-color="#ffc07a"/><stop offset="1" stop-color="#ffd9a0"/></linearGradient>
            <linearGradient id="gdw-tenda" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#cdbfa8"/><stop offset=".25" stop-color="#e9ddc8"/><stop offset=".5" stop-color="#c7b89f"/><stop offset=".75" stop-color="#e6d9c3"/><stop offset="1" stop-color="#bfae94"/></linearGradient>
            <linearGradient id="gdw-raggio" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#ffd2a0" stop-opacity=".16"/><stop offset="1" stop-color="#ffd2a0" stop-opacity="0"/></linearGradient>
            <radialGradient id="gdw-lamp" cx="0" cy="0" r="1"><stop offset="0" stop-color="#ffcf8a" stop-opacity=".34"/><stop offset="1" stop-color="#ffcf8a" stop-opacity="0"/></radialGradient>
            <filter id="gdw-dof2"><feGaussianBlur stdDeviation="1.6"/></filter>
        </defs>
        <rect width="1600" height="1000" fill="url(#gdw-cart)"/>
        <g filter="url(#gdw-dof2)">
            <rect x="96" y="56" width="470" height="470" fill="url(#gdw-tram)"/>
            <path d="M96 420l60-26 40 10 34-30 60 18 40-40 50 30 70-14 46 28 70-10v160H96z" fill="#3a2418"/>
            <rect x="300" y="318" width="22" height="60" fill="#3a2418"/>
            <g fill="#efe6d6" stroke="${INK}" stroke-opacity=".55" stroke-width="2.5">
                <rect x="84" y="44" width="494" height="16"/><rect x="84" y="522" width="494" height="20"/><rect x="84" y="44" width="16" height="498"/><rect x="562" y="44" width="16" height="498"/>
                <rect x="322" y="44" width="12" height="498"/><rect x="84" y="284" width="494" height="12"/>
            </g>
            <path d="M40 20h120c-6 120 10 260-4 380 20 40 10 90-40 140H40z" fill="url(#gdw-tenda)" stroke="${INK}" stroke-opacity=".45" stroke-width="2"/>
            <path d="M622 20H502c6 120-10 260 4 380-20 40-10 90 40 140h76z" fill="url(#gdw-tenda)" stroke="${INK}" stroke-opacity=".45" stroke-width="2"/>
            <rect x="20" y="10" width="620" height="14" rx="7" fill="#5a3a22" stroke="${INK}" stroke-width="2"/>
            <rect x="1160" y="330" width="360" height="16" fill="#4a3020" stroke="${INK}" stroke-opacity=".5" stroke-width="2"/>${books}
            <g transform="translate(860 120)">
                <rect x="-10" y="-10" width="200" height="150" rx="4" fill="#6a4a2a" stroke="${INK}" stroke-width="3"/>
                <rect width="180" height="130" fill="#efe6d4"/>
                <image href="${EMBLEM}" x="45" y="20" width="90" height="90"/>
            </g>
            <g transform="translate(1440 520)">
                <path d="M-6 0h12l18 -330h-48z" fill="#2a1d14"/>
                <path d="M-70 -330h140l-26 -80h-88z" fill="#e8d6b0" stroke="${INK}" stroke-width="3"/>
                <ellipse cx="0" cy="-320" rx="220" ry="160" fill="url(#gdw-lamp)"/>
            </g>
            <rect x="1400" y="560" width="120" height="90" rx="8" fill="#8a4a2a" stroke="${INK}" stroke-width="3"/>
            ${leaf(1440, 580, 1.4, -24)}${leaf(1470, 580, 1.7, 6)}${leaf(1500, 580, 1.3, 30)}${leaf(1420, 590, 1.1, -50)}
        </g>
        ${floor('gdw-pav3', '#3a2416', '#120a05', true)}
        <polygon points="560,80 330,540 1100,1000 1500,1000" fill="url(#gdw-raggio)"/>
        <polygon points="560,300 430,540 900,1000 1180,1000" fill="url(#gdw-raggio)"/>
        </svg>`;
    }

    // ── La luce dall'alto ───────────────────────────────────────────────────
    function lampBar() {
        return `<svg width="420" height="560" viewBox="-210 0 420 560" aria-hidden="true">
            <defs>
                <linearGradient id="gdw-cono" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffd9a0" stop-opacity=".24"/><stop offset="1" stop-color="#ffd9a0" stop-opacity="0"/></linearGradient>
                <linearGradient id="gdw-smalto" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#0f2419"/><stop offset=".4" stop-color="#2c5a3e"/><stop offset=".55" stop-color="#3d7a54"/><stop offset="1" stop-color="#0f2419"/></linearGradient>
                <radialGradient id="gdw-bulbo"><stop offset="0" stop-color="#fff8e6"/><stop offset=".5" stop-color="#ffd27a"/><stop offset="1" stop-color="#ffb347" stop-opacity="0"/></radialGradient>
            </defs>
            <polygon class="gdw-cono" points="-96,120 96,120 210,560 -210,560" fill="url(#gdw-cono)"/>
            <line x1="0" y1="0" x2="0" y2="62" stroke="#0a0a0a" stroke-width="3"/>
            <rect x="-9" y="58" width="18" height="14" rx="3" fill="#1a1a1a"/>
            <path d="M-12 72h24l84 50h-192z" fill="url(#gdw-smalto)" stroke="${INK}" stroke-width="3" stroke-linejoin="round"/>
            <ellipse cx="0" cy="122" rx="96" ry="12" fill="#ffe7b8" stroke="${INK}" stroke-width="2"/>
            <ellipse cx="0" cy="126" rx="40" ry="20" fill="url(#gdw-bulbo)"/>
            <path d="M-60 92q60-14 120 0" stroke="#fff" stroke-opacity=".18" stroke-width="4" fill="none"/>
        </svg>`;
    }
    function spotClub() {
        return `<svg width="360" height="620" viewBox="-180 0 360 620" aria-hidden="true">
            <defs><linearGradient id="gdw-fc" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff0d6" stop-opacity=".2"/><stop offset="1" stop-color="#fff0d6" stop-opacity="0"/></linearGradient></defs>
            <polygon class="gdw-cono" points="-26,40 26,40 180,620 -180,620" fill="url(#gdw-fc)"/>
            <rect x="-34" y="0" width="68" height="40" rx="6" fill="#111" stroke="#2a2a2a" stroke-width="2"/>
            <ellipse cx="0" cy="40" rx="26" ry="6" fill="#fff6e0"/>
        </svg>`;
    }

    // ── Oggetti ─────────────────────────────────────────────────────────────
    const O = {
        /** Bicchiere con bibita e ghiaccio (bar). */
        glass(liq = '#b8621c') {
            return `<svg width="54" height="76" viewBox="0 0 54 76" aria-hidden="true"><defs><linearGradient id="gdw-vb" x1="0" x2="1"><stop offset="0" stop-color="#fff" stop-opacity=".28"/><stop offset=".25" stop-color="#fff" stop-opacity=".06"/><stop offset="1" stop-color="#fff" stop-opacity=".18"/></linearGradient></defs>
                <path d="M6 10h42l-5 60q-1 5-6 5H17q-5 0-6-5z" fill="${liq}" opacity=".88"/>
                <path d="M6 10h42l-1.6 18H7.6z" fill="#fff" opacity=".12"/>
                <rect x="15" y="22" width="12" height="11" rx="3" fill="#f4fbff" opacity=".8" transform="rotate(-12 21 27)"/><rect x="27" y="18" width="11" height="10" rx="3" fill="#f4fbff" opacity=".7" transform="rotate(10 32 23)"/>
                <path d="M6 10h42l-5 60q-1 5-6 5H17q-5 0-6-5z" fill="url(#gdw-vb)" stroke="${INK}" stroke-width="2"/>
                <ellipse cx="27" cy="10" rx="21" ry="4" fill="#fff" fill-opacity=".22" stroke="${INK}" stroke-width="2"/>
                <path d="M12 16l3 50" stroke="#fff" stroke-opacity=".5" stroke-width="2.4" stroke-linecap="round"/></svg>`;
        },
        /** Bicchiere basso con un cubo grande (club). */
        tumbler() {
            return `<svg width="80" height="78" viewBox="0 0 58 56" aria-hidden="true"><defs><linearGradient id="gdw-tg" x1="0" x2="1"><stop offset="0" stop-color="#fff" stop-opacity=".3"/><stop offset=".3" stop-color="#fff" stop-opacity=".05"/><stop offset=".8" stop-color="#fff" stop-opacity=".04"/><stop offset="1" stop-color="#fff" stop-opacity=".24"/></linearGradient></defs>
                <path d="M8.4 25h41.2l-1.7 22q-.3 3-3.3 3H13.4q-3 0-3.3-3z" fill="#6a2f0c" opacity=".88"/>
                <ellipse cx="29" cy="25" rx="20.6" ry="3.4" fill="#b4621f"/>
                <rect x="17" y="13" width="21" height="19" rx="4.5" fill="#eef8ff" fill-opacity=".62" stroke="#fff" stroke-opacity=".8" stroke-width="1" transform="rotate(-9 27.5 22.5)"/>
                <path d="M21 16l5-1" stroke="#fff" stroke-width="1.6" stroke-linecap="round" opacity=".9"/>
                <path d="M6 6h46l-3 44q-.4 4-4.6 4H13.6Q9.4 54 9 50z" fill="url(#gdw-tg)" stroke="${INK}" stroke-width="2"/>
                <path d="M9.6 46h38.8l-.4 4q-.4 4-4.6 4H13.6q-4.2 0-4.6-4z" fill="#fff" opacity=".2"/>
                <ellipse cx="29" cy="6" rx="23" ry="4" fill="none" stroke="${INK}" stroke-width="2"/><ellipse cx="29" cy="6" rx="21" ry="2.8" fill="none" stroke="#fff" stroke-opacity=".45" stroke-width="1.2"/>
                <path d="M11.5 11l2.2 34" stroke="#fff" stroke-opacity=".6" stroke-width="2.2" stroke-linecap="round"/><path d="M46 12l-1.2 18" stroke="#fff" stroke-opacity=".3" stroke-width="1.6" stroke-linecap="round"/></svg>`;
        },
        /** Tazza che fuma (salotto). */
        mug(col = '#c4553a') {
            return `<svg width="70" height="92" viewBox="0 0 70 92" aria-hidden="true">
                <g class="gdw-vapore" fill="none" stroke="#fff" stroke-opacity=".38" stroke-width="3" stroke-linecap="round">
                    <path d="M24 34c-6-8 6-12 0-20s4-12 0-18"/><path d="M36 30c-6-8 6-12 0-20s4-12 0-18"/></g>
                <path d="M47 46q16 0 16 12t-16 12" fill="none" stroke="${INK}" stroke-width="9"/><path d="M47 46q16 0 16 12t-16 12" fill="none" stroke="${col}" stroke-width="5"/>
                <path d="M8 40h42v34q0 12-12 12H20q-12 0-12-12z" fill="${col}" stroke="${INK}" stroke-width="2.2"/>
                <ellipse cx="29" cy="40" rx="21" ry="5" fill="#3a1d0f" stroke="${INK}" stroke-width="2.2"/>
                <path d="M14 48v24" stroke="#fff" stroke-opacity=".35" stroke-width="3" stroke-linecap="round"/></svg>`;
        },
        /** Campanello da banco: premerlo chiama GODO!. La cupola (.gdw-cupola) oscilla quando suona. */
        bell() {
            return `<svg width="74" height="62" viewBox="0 0 74 62" aria-hidden="true"><defs><radialGradient id="gdw-dm" cx=".35" cy=".3" r=".8"><stop offset="0" stop-color="#fff6d6"/><stop offset=".35" stop-color="#e5b443"/><stop offset="1" stop-color="#7a5414"/></radialGradient></defs>
                <rect x="4" y="46" width="66" height="12" rx="5" fill="#1a1a1c" stroke="${INK}" stroke-width="2"/>
                <g class="gdw-cupola">
                    <path d="M9 47q0-32 28-32t28 32z" fill="url(#gdw-dm)" stroke="${INK}" stroke-width="2.2"/>
                    <rect class="gdw-pulsante" x="33" y="5" width="8" height="12" rx="2" fill="#c9c9ce" stroke="${INK}" stroke-width="2"/><ellipse cx="37" cy="5" rx="8" ry="3.2" fill="#e7e7ea" stroke="${INK}" stroke-width="2"/>
                    <path d="M18 36q6-14 18-16" stroke="#fff" stroke-opacity=".55" stroke-width="3" fill="none" stroke-linecap="round"/>
                </g></svg>`;
        },
        /** Clessidra del turno: la sabbia si aggiorna con sand(p). */
        hourglass(p = 0) {
            return `<svg width="46" height="84" viewBox="0 0 46 84" aria-hidden="true"><defs><linearGradient id="gdw-lg" x1="0" x2="1"><stop offset="0" stop-color="#fff" stop-opacity=".34"/><stop offset=".4" stop-color="#fff" stop-opacity=".05"/><stop offset="1" stop-color="#fff" stop-opacity=".2"/></linearGradient>
                <clipPath id="gdw-cl-su"><path d="M9 10H37Q37 28 25 42H21Q9 28 9 10Z"/></clipPath><clipPath id="gdw-cl-giu"><path d="M21 42H25Q37 56 37 74H9Q9 56 21 42Z"/></clipPath></defs>
                <g class="gdw-sabbia">${O.sand(p)}</g>
                <path d="M9 10h28q0 18-12 32 12 14 12 32H9q0-18 12-32-12-14-12-32z" fill="url(#gdw-lg)" stroke="${INK}" stroke-width="2"/>
                <rect x="3" y="3" width="40" height="8" rx="3" fill="#6b4428" stroke="${INK}" stroke-width="2"/><rect x="3" y="73" width="40" height="8" rx="3" fill="#6b4428" stroke="${INK}" stroke-width="2"/>
                <rect x="5" y="10" width="3" height="64" fill="#4a2c18"/><rect x="38" y="10" width="3" height="64" fill="#4a2c18"/></svg>`;
        },
        /** La sabbia: p = parte del tempo gia' passata (0 appena girata, 1 finita). */
        sand(p) {
            const q = Math.max(0, Math.min(1, p));
            // Sopra: la superficie scende fino al collo (y 42), tagliata dalla forma del bulbo. Sotto: un mucchietto che cresce.
            const top = f(12 + 30 * q);
            const h = 2 + 16 * q;
            const stream = q > 0.002 && q < 0.998 ? `<path d="M23 42V${f(74 - h)}" stroke="#f2c14e" stroke-width="1.6"/>` : '';
            const upper = q < 0.998 ? `<rect x="9" y="${top}" width="28" height="${f(42 - top)}" fill="#f2c14e" clip-path="url(#gdw-cl-su)"/>` : '';
            const lower = q > 0.002 ? `<path d="M9 74V${f(74 - h)}Q23 ${f(74 - h - 7 * q)} 37 ${f(74 - h)}V74z" fill="#f2c14e" clip-path="url(#gdw-cl-giu)"/>` : '';
            return upper + stream + lower;
        },
        /** Scatola del mazzo, in piedi (toccarla mostra le regole della stanza). */
        box() {
            return `<svg width="84" height="104" viewBox="0 0 84 104" aria-hidden="true">
                <path d="M6 30l44-10 28 12-44 10z" fill="#2c2c31" stroke="${INK}" stroke-width="2" stroke-linejoin="round"/>
                <path d="M6 30l28 12v58L6 88z" fill="#e52521" stroke="${INK}" stroke-width="2" stroke-linejoin="round"/>
                <path d="M34 42l44-10v58l-44 10z" fill="#141416" stroke="${INK}" stroke-width="2" stroke-linejoin="round"/>
                <path d="M6 30l3-14 44-10 25 26-28-12z" fill="#1d1d21" stroke="${INK}" stroke-width="2" stroke-linejoin="round"/>
                <path d="M38 48l36-8v44l-36 8z" fill="none" stroke="#e5b443" stroke-width="1.3" opacity=".75"/>
                <image href="${EMBLEM}" x="-17" y="-17" width="34" height="34" transform="translate(56 66) skewY(-12.80)"/>
                <text x="0" y="0" text-anchor="middle" dominant-baseline="central" font-family="${SANS}" font-weight="700" font-size="9" letter-spacing=".4" fill="#fff" transform="matrix(0 -1 1 0.429 20 65)">GODO!</text>
                <path d="M10 34l22 10" stroke="#fff" stroke-opacity=".3" stroke-width="2"/></svg>`;
        },
        /**
         * Blocco segnapunti: titolo e righe [nome, valore, in testa, fuori gioco, riga nuova], scritte a mano.
         * La carta si allunga con le righe (fino a 8) cosi' nessuna e' schiacciata; i nomi lunghi si stringono,
         * quelli corti restano come sono. Chi non e' piu' in gioco ha il nome barrato a matita; la riga nuova
         * (.gdw-barra.is-new) si disegna con un tratto. dark: intestazione scura (club).
         */
        pad(title, rows, dark) {
            const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
            const list = rows.slice(0, 8);
            const n = Math.max(1, list.length);
            const lh = n > 6 ? 21 : 22, fs = 19, top = 46;
            const last = top + (n - 1) * lh;
            const ph = Math.max(180, last + 20);
            const H = ph + 10;
            const lines = Math.max(7, n);
            let r = '';
            list.forEach(([name, val, lead, out, fresh], i) => {
                const y = top + i * lh;
                const est = String(name).length * fs * 0.43;
                const w = Math.min(84, est);
                const fit = est > 84 ? ' textLength="84" lengthAdjust="spacingAndGlyphs"' : '';
                const col = lead ? '#b11d1a' : '#2a2a30';
                r += `<text x="16" y="${y}" font-family="${HAND}" font-size="${fs}" fill="${col}"${fit}>${esc(name)}</text><text x="128" y="${y}" font-family="${HAND}" font-size="20" fill="${col}" text-anchor="end">${esc(val)}</text>`;
                if (out) {
                    // Il tratto a matita: un po' storto, ripassato una volta, grafite opaca.
                    const yy = y - 6, x1 = 11, x2 = f(16 + w + 6);
                    r += `<g class="gdw-barra${fresh ? ' is-new' : ''}"><path d="M${x1} ${f(yy + 1.2)}Q${f((x1 + x2) / 2)} ${f(yy - 1.6)} ${x2} ${f(yy + 0.4)}" pathLength="100" stroke="#4e4e56" stroke-width="1.8" stroke-linecap="round" fill="none" opacity=".88"/>
                        <path d="M${f(x1 + 3)} ${f(yy + 2.2)}Q${f((x1 + x2) / 2)} ${f(yy + 0.2)} ${f(x2 - 2)} ${f(yy + 1.6)}" pathLength="100" stroke="#4e4e56" stroke-width="1" stroke-linecap="round" fill="none" opacity=".5"/></g>`;
                }
            });
            const head = dark ? '#2a1410' : '#e52521';
            return `<svg width="150" height="${H}" viewBox="0 0 150 ${H}" aria-hidden="true"><rect x="6" y="6" width="140" height="${ph}" rx="5" fill="#000" opacity=".25" transform="translate(4 5)"/>
                <rect x="4" y="4" width="140" height="${ph}" rx="5" fill="${dark ? '#f1e8d6' : '#fbf6ea'}" stroke="${INK}" stroke-width="2"/>
                <rect x="4" y="4" width="140" height="18" rx="5" fill="${head}"/><g fill="#ccc">${Array.from({ length: lines }, (_, i) => `<rect x="10" y="${top + 6 + i * lh}" width="128" height="1"/>`).join('')}</g>
                <rect x="104" y="24" width="1.2" height="${ph - 24}" fill="#e52521" opacity=".45"/>
                <text x="74" y="17" text-anchor="middle" font-family="${SANS}" font-weight="700" font-size="9.5" fill="#fff">${esc(title)}</text>${r}</svg>`;
        },
        pencil() {
            return `<svg width="150" height="16" viewBox="0 0 150 16" aria-hidden="true"><path d="M10 3h112v10H10z" fill="#f2c21a" stroke="${INK}" stroke-width="1.6"/><path d="M122 3l20 5-20 5z" fill="#e8c9a0" stroke="${INK}" stroke-width="1.6"/>
                <path d="M137 6.8l5 1.2-5 1.2z" fill="#333"/><rect x="2" y="3" width="10" height="10" rx="2" fill="#e88a8a" stroke="${INK}" stroke-width="1.6"/><rect x="10" y="3" width="6" height="10" fill="#c9c9ce" stroke="${INK}" stroke-width="1.6"/>
                <rect x="20" y="5" width="98" height="2" fill="#fff" opacity=".35"/></svg>`;
        },
        /** Moneta Godo vista dall'alto (appoggiata). */
        coin(s = 34) {
            return `<svg width="${s}" height="${s}" viewBox="0 0 40 40" aria-hidden="true"><defs><radialGradient id="gdw-mg" cx=".38" cy=".34" r=".7"><stop offset="0" stop-color="#fff3c4"/><stop offset=".45" stop-color="#f2c14e"/><stop offset="1" stop-color="#a87414"/></radialGradient></defs>
                <circle cx="20" cy="20" r="18" fill="url(#gdw-mg)" stroke="${INK}" stroke-width="1.6"/><circle cx="20" cy="20" r="13.5" fill="none" stroke="#8a5e12" stroke-width="1.4" stroke-dasharray="1.6 1.4"/>
                <text x="20" y="25.5" text-anchor="middle" font-family="${SANS}" font-weight="700" font-size="14" fill="#7a5410">G</text></svg>`;
        },
        /** Pila di monete in piedi: ogni moneta ha il suo bordo zigrinato ed e' un filo storta. */
        stack(n = 6) {
            const T = 5, RX = 19, RY = 5.5, H = 16 + n * T;
            let s = '<defs><linearGradient id="gdw-pe" x1="0" x2="1"><stop offset="0" stop-color="#7a520e"/><stop offset=".3" stop-color="#f2c14e"/><stop offset=".55" stop-color="#ffe08a"/><stop offset=".8" stop-color="#c8902a"/><stop offset="1" stop-color="#6a4508"/></linearGradient>'
                + '<radialGradient id="gdw-pf" cx=".4" cy=".35" r=".75"><stop offset="0" stop-color="#fff3c4"/><stop offset=".5" stop-color="#f2c14e"/><stop offset="1" stop-color="#b07a18"/></radialGradient></defs>';
            for (let k = 0; k < n; k++) {
                const cx = 24 + ((k * 37) % 5 - 2) * 0.9, yt = H - RY - T - k * T;
                let reed = '';
                for (let i = -15; i <= 15; i += 3) reed += `M${f(cx + i)} ${f(yt + 1.2 + RY * (1 - Math.sqrt(1 - (i / RX) ** 2)))}v${T - 1.6}`;
                s += `<path d="M${f(cx - RX)} ${yt}v${T}a${RX} ${RY} 0 0 0 ${RX * 2} 0v${-T}" fill="url(#gdw-pe)" stroke="${INK}" stroke-width="1.3"/>
                    <path d="${reed}" stroke="#7a520e" stroke-width=".7" opacity=".55"/>
                    <ellipse cx="${f(cx)}" cy="${yt}" rx="${RX}" ry="${RY}" fill="url(#gdw-pf)" stroke="${INK}" stroke-width="1.3"/>`;
                if (k === n - 1) s += `<ellipse cx="${f(cx)}" cy="${yt}" rx="12.5" ry="3.4" fill="none" stroke="#8a5e12" stroke-width="1.1" stroke-dasharray="1.6 1.3"/>`;
            }
            return `<svg width="48" height="${H}" viewBox="0 0 48 ${H}" aria-hidden="true">${s}</svg>`;
        },
        /** Fiches Godos (club). */
        chips(n, col) {
            let s = '';
            for (let k = 0; k < n; k++) {
                const y = 6 + (n - 1 - k) * 5;
                s += `<path d="M3 ${y + 6}v5q0 5 19 5t19-5v-5" fill="${col}" stroke="${INK}" stroke-width="1.3"/><path d="M9 ${y + 10}v4M22 ${y + 12}v4M35 ${y + 10}v4" stroke="#fff" stroke-width="2.4" opacity=".8"/>`;
            }
            s += `<ellipse cx="22" cy="12" rx="19" ry="5" fill="${col}" stroke="${INK}" stroke-width="1.3"/><ellipse cx="22" cy="12" rx="11" ry="2.8" fill="none" stroke="#fff" stroke-width="1.6" stroke-dasharray="3 2.4"/>`;
            return `<svg width="44" height="${22 + n * 5}" viewBox="0 0 44 ${22 + n * 5}" aria-hidden="true">${s}</svg>`;
        },
        coaster(col = '#c9a070') {
            return `<svg width="70" height="70" viewBox="0 0 70 70" aria-hidden="true"><circle cx="35" cy="35" r="32" fill="${col}" stroke="${INK}" stroke-width="2"/><circle cx="35" cy="35" r="26" fill="none" stroke="#7a4a24" stroke-width="1.5" stroke-dasharray="2 3"/>
                <text x="35" y="40" text-anchor="middle" font-family="${SANS}" font-weight="700" font-size="12" fill="#7a2a1a">GODO!</text></svg>`;
        },
        /** Il centrotavola di vimini del salotto, sotto gli scarti. */
        doily(r) {
            return `<svg width="${r * 2}" height="${r * 2}" viewBox="-100 -100 200 200" aria-hidden="true"><defs><pattern id="gdw-pag" width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="6" height="6" fill="#d9c08a"/><rect width="3" height="6" fill="#c9ab70"/></pattern></defs>
                <circle r="98" fill="url(#gdw-pag)" stroke="#8a6a3a" stroke-width="2"/><circle r="90" fill="none" stroke="#b5583c" stroke-width="1.4" stroke-dasharray="3 3"/><circle r="70" fill="#efe4cc" opacity=".55"/></svg>`;
        },
        cookies() {
            const b = (x, y, r) => `<circle cx="${x}" cy="${y}" r="${r}" fill="#c98a4a" stroke="${INK}" stroke-width="1.5"/><circle cx="${x - r * 0.3}" cy="${y - r * 0.2}" r="${r * 0.16}" fill="#4a2a14"/><circle cx="${x + r * 0.3}" cy="${y + r * 0.25}" r="${r * 0.14}" fill="#4a2a14"/><circle cx="${x + r * 0.1}" cy="${y - r * 0.45}" r="${r * 0.12}" fill="#4a2a14"/>`;
            return `<svg width="110" height="110" viewBox="0 0 110 110" aria-hidden="true"><circle cx="55" cy="55" r="50" fill="#f6f2ea" stroke="${INK}" stroke-width="2"/><circle cx="55" cy="55" r="38" fill="none" stroke="#5a7a9a" stroke-width="1.4" opacity=".5"/>
                ${b(42, 46, 15)}${b(66, 50, 14)}${b(54, 70, 15)}</svg>`;
        },
        /**
         * Poppy, il gatto del sito, che dorme raggomitolata sul bordo del tavolo (dalle sue foto): soriana grigio-tortora,
         * strisce scure affusolate, la «M» in fronte, lista bianca che si apre nel muso e nelle guance, naso rosa, la riga
         * scura all'angolo degli occhi, orecchie rosa coi ciuffi, zampe bianche, coda ad anelli con la punta scura.
         * Classi per le animazioni: .gdw-coda, .gdw-orecchie, .gdw-occhio-chiuso / .gdw-occhio-aperto (con .is-awake), .gdw-zz.
         */
        poppy() {
            const K = '#2a221e';      // il contorno: bruno scurissimo, piu' morbido del nero sul pelo
            const ST = '#5b4d44';     // le strisce
            const ST2 = '#76675d';    // le strisce piu' chiare sui fianchi
            const WH = '#f8f5f0';     // il bianco
            /** Una striscia affusolata: larga w in (x, y), a punta dopo len, piegata di bend. */
            const stripe = (x, y, len, ang, w, bend = 0, col = ST) => {
                const r = (ang * Math.PI) / 180;
                const dx = Math.sin(r) * len, dy = Math.cos(r) * len;
                const nx = Math.cos(r) * w / 2, ny = -Math.sin(r) * w / 2;
                const ex = x + dx, ey = y + dy;
                const mx = x + dx * 0.5 + Math.cos(r) * bend, my = y + dy * 0.5 - Math.sin(r) * bend;
                return `<path d="M${f(x - nx)} ${f(y - ny)}Q${f(mx - nx * 0.6)} ${f(my - ny * 0.6)} ${f(ex)} ${f(ey)}Q${f(mx + nx * 0.6)} ${f(my + ny * 0.6)} ${f(x + nx)} ${f(y + ny)}Z" fill="${col}"/>`;
            };
            // Strisce del dorso: dalla spina in giu' lungo il fianco.
            // Le strisce del dorso: irregolari come quelle vere (lunghezze, larghezze e curve diverse, qualcuna spezzata).
            const back = [[69, 51, 17, 22, 4.6, 2.4], [77.5, 46.5, 22, 15, 5.4, -2], [88, 43, 14, 9, 4.2, 1.8], [96, 41.5, 24, 5, 5.8, -2.6], [107, 40.6, 18, -1, 4.4, 2.2],
                [116, 41, 25, -6, 5.6, -2.4], [127, 43.4, 16, -12, 4.2, 2], [136, 47, 21, -19, 5, -2.2], [145, 53.6, 14, -28, 4, 1.6]]
                .map(([x, y, len, ang, w, bend]) => stripe(x, y, len, ang, w, bend)).join('');
            const bits = [[90, 59, 7, 10, 3], [111, 60.5, 8, -2, 3.2], [131, 61, 6, -14, 2.8], [80, 64, 6, 16, 2.6]]
                .map(([x, y, len, ang, w]) => stripe(x, y, len, ang, w, 0.8, ST2)).join('');
            const flank = [[97, 64, 10, 4], [120, 64.5, 9, -8]].map(([x, y, len, ang]) => stripe(x, y, len, ang, 3, 0.6, ST2)).join('');
            // La «M» e le strisce della testa.
            const brow = [[37.5, 40.5, 12, -16, 2.6], [42.3, 39.2, 13, -5, 2.4], [49.7, 39.2, 13, 5, 2.4], [54.5, 40.5, 12, 16, 2.6], [46, 38.6, 7, 0, 2.2]]
                .map(([x, y, len, ang, w]) => stripe(x, y, len, ang, w)).join('');
            const cheeks = [stripe(29, 63, 11, 64, 2.6, 0.6), stripe(29, 68, 10, 76, 2.2, 0.4), stripe(63, 63, 11, -64, 2.6, -0.6), stripe(63, 68, 10, -76, 2.2, -0.4)].join('');
            return `<svg width="150" height="103" viewBox="0 0 160 110" aria-hidden="true">
                <defs>
                    <linearGradient id="gdw-pp-corpo" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#a39486"/><stop offset=".45" stop-color="#bfb2a6"/><stop offset=".85" stop-color="#ddd5cb"/><stop offset="1" stop-color="#ece6de"/></linearGradient>
                    <radialGradient id="gdw-pp-testa" cx=".5" cy=".38" r=".62"><stop offset="0" stop-color="#cbbfb3"/><stop offset=".7" stop-color="#b3a598"/><stop offset="1" stop-color="#9c8d80"/></radialGradient>
                    <radialGradient id="gdw-pp-coscia" cx=".45" cy=".35" r=".7"><stop offset="0" stop-color="#bcaea1"/><stop offset="1" stop-color="#9a8b7e"/></radialGradient>
                    <linearGradient id="gdw-pp-coda" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#b8ab9f"/><stop offset="1" stop-color="#94857a"/></linearGradient>
                    <linearGradient id="gdw-pp-ombra" x1="0" y1="0" x2="0" y2="1"><stop offset=".55" stop-color="#2a221e" stop-opacity="0"/><stop offset="1" stop-color="#2a221e" stop-opacity=".22"/></linearGradient>
                </defs>
                <!-- il corpo raggomitolato -->
                <path d="M52 94C46 62 72 40 104 40C136 40 158 58 156 80C154 98 134 105 102 105H64C56 105 53 100 52 94Z" fill="url(#gdw-pp-corpo)" stroke="${K}" stroke-width="1.8"/>
                <path d="M66 52C80 44 96 41.5 106 41.5C124 41.5 139 46 149 58" stroke="#6b5c52" stroke-width="7" stroke-linecap="round" fill="none" opacity=".45"/>
                ${back}${bits}${flank}
                <!-- la coscia piegata, con gli anelli -->
                <path d="M106 96C100 80 108 66 126 64C142 63 152 74 150 88C148 99 138 104 124 104C114 104 108 101 106 96Z" fill="url(#gdw-pp-coscia)" opacity=".9"/>
                <path d="M107 84C110 72 118 66 128 65.5C140 65 148 72 150 82" stroke="${K}" stroke-opacity=".45" stroke-width="1.4" fill="none"/>
                ${stripe(118, 68, 11, 28, 3.6, 1)}${stripe(130, 66.5, 12, 4, 3.8, 0.6)}${stripe(142, 70, 11, -26, 3.4, -0.8)}
                <path d="M52 94C46 62 72 40 104 40C136 40 158 58 156 80C154 98 134 105 102 105H64C56 105 53 100 52 94Z" fill="url(#gdw-pp-ombra)"/>
                <!-- le orecchie -->
                <g class="gdw-orecchie">
                    <path d="M21.5 53L14.6 26.8Q13.8 21.6 18.6 23.6L38 39.6Z" fill="#a8998c" stroke="${K}" stroke-width="1.7" stroke-linejoin="round"/>
                    <path d="M23.4 48.6L18.6 30.2L33.6 41.6Z" fill="#e8b4aa"/>
                    <path d="M20 37l6 3.4M20.6 41.8l5.6 1.6M22 45.6l4.6.6" stroke="${WH}" stroke-width="1.1" stroke-linecap="round" opacity=".9"/>
                    <path d="M54 39.6L73.4 23.6Q78.2 21.6 77.4 26.8L70.5 53Z" fill="#a8998c" stroke="${K}" stroke-width="1.7" stroke-linejoin="round"/>
                    <path d="M68.6 48.6L73.4 30.2L58.4 41.6Z" fill="#e8b4aa"/>
                    <path d="M72 37l-6 3.4M71.4 41.8l-5.6 1.6M70 45.6l-4.6.6" stroke="${WH}" stroke-width="1.1" stroke-linecap="round" opacity=".9"/>
                    <path d="M16.2 24.4l2.4 7M75.8 24.4l-2.4 7" stroke="#5b4d44" stroke-width="2" stroke-linecap="round" opacity=".7"/>
                </g>
                <!-- la testa, con le guance a ciuffi -->
                <path d="M46 37.6C58 37.6 68.6 43.6 72.4 54.4L76.6 63.6L73.2 65L77.4 68.4L73.2 69.6L76 73.4C71.6 82 60.6 88.4 46 88.4C31.4 88.4 20.4 82 16 73.4L18.8 69.6L14.6 68.4L18.8 65L15.4 63.6L19.6 54.4C23.4 43.6 34 37.6 46 37.6Z" fill="url(#gdw-pp-testa)" stroke="${K}" stroke-width="1.8" stroke-linejoin="round"/>
                ${brow}${cheeks}
                <!-- la lista bianca che si apre nel muso e nelle guance -->
                <path d="M46 40.6C47.6 46.4 49 51.6 52.2 56.6C56.4 61 61.8 64.2 62.4 71C63 80.6 55.6 86.6 46 86.6C36.4 86.6 29 80.6 29.6 71C30.2 64.2 35.6 61 39.8 56.6C43 51.6 44.4 46.4 46 40.6Z" fill="${WH}"/>
                <path d="M33 79.6Q46 90 59 79.6" stroke="#d6cdc2" stroke-width="1.2" fill="none"/>
                <!-- occhi chiusi, con la riga scura che continua all'angolo -->
                <path d="M29.6 58.6Q35.2 63.4 40.8 59.2" stroke="${K}" stroke-width="2.2" stroke-linecap="round" fill="none"/>
                <path d="M29.6 58.6Q26.6 60.6 24.4 63.4" stroke="${K}" stroke-width="1.5" stroke-linecap="round" fill="none"/>
                <path class="gdw-occhio-chiuso" d="M51.2 59.2Q56.8 63.4 62.4 58.6" stroke="${K}" stroke-width="2.2" stroke-linecap="round" fill="none"/>
                <g class="gdw-occhio-aperto" display="none"><path d="M50.8 59.6Q56.2 54.6 62.6 58.8Q57 63.6 50.8 59.6Z" fill="#a9cfe2" stroke="${K}" stroke-width="1.6" stroke-linejoin="round"/>
                    <ellipse cx="56.6" cy="59.2" rx="1.3" ry="2.7" fill="#1d1816"/><circle cx="57.9" cy="58" r=".8" fill="#fff"/></g>
                <path d="M62.4 58.6Q65.4 60.6 67.6 63.4" stroke="${K}" stroke-width="1.5" stroke-linecap="round" fill="none"/>
                <!-- il muso: cuscinetti dei baffi, naso rosa, bocca -->
                <ellipse cx="41.2" cy="73.4" rx="6" ry="4.4" fill="${WH}" stroke="#d9d0c5" stroke-width=".8"/><ellipse cx="50.8" cy="73.4" rx="6" ry="4.4" fill="${WH}" stroke="#d9d0c5" stroke-width=".8"/>
                <g fill="#9a8b80"><circle cx="38.4" cy="72.6" r=".55"/><circle cx="40.6" cy="74.4" r=".55"/><circle cx="38.8" cy="75.6" r=".5"/><circle cx="53.6" cy="72.6" r=".55"/><circle cx="51.4" cy="74.4" r=".55"/><circle cx="53.2" cy="75.6" r=".5"/></g>
                <path d="M42.4 66.2Q46 65 49.6 66.2Q49.2 68.8 46 70.8Q42.8 68.8 42.4 66.2Z" fill="#f0a3ad" stroke="#b86d78" stroke-width=".8" stroke-linejoin="round"/>
                <ellipse cx="44.8" cy="66.6" rx="1.4" ry=".7" fill="#fff" opacity=".6"/>
                <path d="M46 70.8V72.2M46 72.2Q43.6 74.8 41.2 73.4M46 72.2Q48.4 74.8 50.8 73.4" stroke="#3b302b" stroke-width="1.15" stroke-linecap="round" fill="none"/>
                <!-- i baffi -->
                <g stroke-linecap="round" fill="none">
                    <path d="M37 73.4Q25 71 11 72.4M37 75.4Q26 75.8 13 79M38 77.2Q30 80 18 85.6M55 73.4Q67 71 81 72.4M55 75.4Q66 75.8 79 79M54 77.2Q62 80 74 85.6" stroke="#000" stroke-opacity=".22" stroke-width="1.6"/>
                    <path d="M37 73.4Q25 71 11 72.4M37 75.4Q26 75.8 13 79M38 77.2Q30 80 18 85.6M55 73.4Q67 71 81 72.4M55 75.4Q66 75.8 79 79M54 77.2Q62 80 74 85.6" stroke="#fff" stroke-width=".8"/>
                </g>
                <!-- le zampe bianche sotto il mento -->
                <path d="M25.6 85C23.6 95.4 29.6 101.4 39.4 101.4C47.6 101.4 50.2 95.6 48 87.4Z" fill="${WH}" stroke="${K}" stroke-width="1.6" stroke-linejoin="round"/>
                <path d="M47.4 87.4C45.6 95.8 51.6 101.6 61.6 101.2C69.8 100.8 71.6 94.6 68.8 86.6Z" fill="${WH}" stroke="${K}" stroke-width="1.6" stroke-linejoin="round"/>
                <path d="M32.6 99.6v-3.2M37.6 100.6v-3.6M42.8 100v-3.2M55 100.2v-3.2M60 100.8v-3.6M65 99.8v-3.2" stroke="#cfc5b9" stroke-width="1.1" stroke-linecap="round"/>
                <!-- la coda avvolta davanti, ad anelli, con la punta scura -->
                <g class="gdw-coda">
                    <path d="M150 86C159 99 149 107.4 129 107.8C114 108 101 107.2 90 104.6" stroke="${K}" stroke-width="13.4" stroke-linecap="round" fill="none"/>
                    <path d="M150 86C159 99 149 107.4 129 107.8C114 108 101 107.2 90 104.6" stroke="url(#gdw-pp-coda)" stroke-width="10.4" stroke-linecap="round" fill="none"/>
                    <path d="M150 86C159 99 149 107.4 129 107.8C114 108 101 107.2 90 104.6" stroke="${ST}" stroke-width="10.4" stroke-dasharray="4.2 5.2 3.4 6.6 4.6 5.8" stroke-dashoffset="2" fill="none"/>
                    <path d="M98 106.4C95 105.8 92.4 105.2 90 104.6" stroke="#4a3e37" stroke-width="10.4" stroke-linecap="round" fill="none"/>
                    <path d="M147 91C150 99 141 103.6 124 104.2" stroke="#fff" stroke-opacity=".22" stroke-width="2" stroke-linecap="round" fill="none"/>
                </g>
                <g class="gdw-zz"><text x="80" y="30" font-family="${HAND}" font-size="16" fill="#efe6d6" opacity=".85">z</text><text x="90" y="19" font-family="${HAND}" font-size="12" fill="#efe6d6" opacity=".6">z</text></g>
            </svg>`;
        },
        /**
         * Il giro stampato sul panno: due archi con le punte dritte sulla tangente. Il verso antiorario e' lo
         * specchio del gruppo .gdw-giro-dir (archi e punte insieme), mai le punte da sole. Lo specchio sta FUORI dal
         * gruppo che gira: cosi' specchiato gira anche al contrario (dentro, le punte cambiavano verso ma gli archi
         * continuavano a girare in senso orario).
         */
        ring(ink) {
            return `<svg class="gdt-ring gdw-giro" id="gdt-ring" viewBox="-100 -100 200 200" aria-hidden="true">
                <circle class="gdw-giro-base" r="96" fill="none" stroke="${ink}" stroke-opacity=".22" stroke-width="1.2"/>
                <g class="gdw-giro-dir"><g class="gdt-ring-rot" id="gdt-ring-rot">
                    <path class="gdw-arco" d="M-60 -75A96 96 0 0 1 60 -75"/>
                    <path class="gdw-arco" d="M60 75A96 96 0 0 1 -60 75"/>
                    <path class="gdt-ring-arrow" d="M62.89 -81.01L68.59 -68.13L54.77 -70.86Z"/><path class="gdt-ring-arrow" d="M-62.89 81.01L-68.59 68.13L-54.77 70.86Z"/>
                </g></g>
                <text x="0" y="-80" text-anchor="middle" font-family="${SANS}" font-weight="700" font-size="8.5" letter-spacing="2" fill="${ink}" fill-opacity=".5">GODO!</text>
            </svg>`;
        },
    };

    window.GODOART = { rooms: { bar, club, salotto }, air: { bar: lampBar, club: spotClub }, O };
})();
