/*
 * Cripsum™ — Rewind 2026: la card come immagine (PNG 1080×1920 o 1080×1350).
 *
 * Non si ridisegna niente: la card e' la stessa dell'anteprima (rewind-cards.js),
 * messa dentro un SVG con <foreignObject> insieme al suo CSS (il pezzo di
 * rewind.css tra «card:inizio» e «card:fine»), ai caratteri Poppins e alle foto
 * trasformate in data URL. Il browser disegna l'SVG su un canvas e il canvas
 * diventa il PNG. Niente esce dal browser: le foto sono del sito, i caratteri
 * sono quelli che la pagina ha gia' caricato.
 */
(() => {
    'use strict';
    const RW = window.RW;

    const FONTS = 'https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&display=block';
    const BLANK = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    const toDataUrl = (blob) => new Promise((ok, ko) => {
        const r = new FileReader();
        r.onload = () => ok(String(r.result));
        r.onerror = () => ko(r.error);
        r.readAsDataURL(blob);
    });
    const xmlText = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;');
    const pause = (ms) => new Promise((ok) => setTimeout(ok, ms));

    /** Una promessa ricordata, dimenticata se fallisce (cosi' si riprova). */
    const once = (make) => {
        let p = null;
        return () => {
            if (!p) p = make().catch((e) => { p = null; throw e; });
            return p;
        };
    };

    const cardCss = once(async () => {
        const link = [...document.querySelectorAll('link[rel="stylesheet"]')].find((l) => /\/assets\/rewind\/rewind\.css/.test(l.href));
        if (!link) throw new Error('rewind.css');
        const text = await (await fetch(link.href, { credentials: 'same-origin' })).text();
        const a = text.indexOf('/* card:inizio */');
        const b = text.indexOf('/* card:fine */');
        if (a < 0 || b < a) throw new Error('card css');
        return text.slice(a, b);
    });

    // Poppins in data URL: dentro un'immagine SVG i caratteri esterni non si caricano
    const fontCss = once(async () => {
        const css = await (await fetch(FONTS)).text();
        const faces = (css.match(/@font-face\s*\{[^}]*\}/g) || []).filter((f) => !/U\+0900/.test(f));
        const out = await Promise.all(faces.map(async (face) => {
            const m = face.match(/url\(([^)]+)\)/);
            if (!m) return '';
            const url = m[1].replace(/['"]/g, '');
            const data = await toDataUrl(await (await fetch(url)).blob());
            return face.replace(m[0], `url(${data})`);
        }));
        return out.join('\n');
    });

    const pictures = new Map();
    const picture = (src) => {
        if (!src || src.startsWith('data:')) return Promise.resolve(src || BLANK);
        if (!pictures.has(src)) {
            pictures.set(src, fetch(src, { credentials: 'same-origin' })
                .then((r) => (r.ok ? r.blob() : Promise.reject(new Error(String(r.status)))))
                .then(toDataUrl)
                .catch(() => BLANK));
        }
        return pictures.get(src);
    };

    /** Il PNG della card con queste scelte ({ tpl, color, format, stats, top5 }). */
    RW.cardImage = async (d, o) => {
        const [css, fonts] = await Promise.all([cardCss(), fontCss().catch(() => '')]);
        const W = 1080;
        const H = o.format === 'post' ? 1350 : 1920;

        // la card si monta fuori dallo schermo per misurare i testi (fitCard)
        const host = document.createElement('div');
        host.className = 'cx-host';
        host.setAttribute('aria-hidden', 'true');
        host.style.cssText = `position:fixed;left:-${W * 3}px;top:0;width:${W}px;pointer-events:none;`;
        const card = RW.renderCard(d, o);
        host.appendChild(card);
        (document.querySelector('[data-shell]') || document.body).appendChild(host);
        let xml;
        try {
            RW.fitCard(card);
            await Promise.all([...card.querySelectorAll('img')].map(async (img) => {
                img.setAttribute('src', await picture(img.getAttribute('src')));
            }));
            xml = new XMLSerializer().serializeToString(card);
        } finally {
            host.remove();
        }

        const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="${W}" height="${H}"><foreignObject x="0" y="0" width="${W}" height="${H}"><div xmlns="http://www.w3.org/1999/xhtml" class="cx-host"><style>${xmlText(fonts)}\n${xmlText(css)}</style>${xml}</div></foreignObject></svg>`;
        const img = new Image();
        img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
        await new Promise((ok, ko) => {
            if (img.complete && img.naturalWidth) { ok(); return; }
            img.onload = () => ok();
            img.onerror = () => ko(new Error('svg'));
        });

        const canvas = document.createElement('canvas');
        canvas.width = W;
        canvas.height = H;
        const ctx = canvas.getContext('2d');
        // Safari a volte disegna la prima volta senza foto e caratteri: si ridisegna
        ctx.drawImage(img, 0, 0, W, H);
        await pause(150);
        ctx.clearRect(0, 0, W, H);
        ctx.drawImage(img, 0, 0, W, H);

        return new Promise((ok, ko) => canvas.toBlob((b) => (b ? ok(b) : ko(new Error('png'))), 'image/png'));
    };

    /** Il nome del file: rewind-2026-nome.png */
    RW.cardFileName = (d) => `rewind-${d.edition}-${String(d.user.username || 'cripsum').toLowerCase().replace(/[^a-z0-9_-]+/g, '') || 'cripsum'}.png`;

    /** Scarica un blob con un nome. */
    RW.saveBlob = (blob, name) => {
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = name;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 60000);
    };
})();
