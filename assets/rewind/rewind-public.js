/*
 * Cripsum™ — Rewind 2026: la pagina pubblica (rewind_public.php).
 *
 * La card che la persona ha scelto nella storia, in grande, con i momenti
 * salienti del suo anno. Dati e card sono quelli della storia: RW.toView
 * (rewind-data.js) e RW.renderCard (rewind-cards.js). Il payload e' gia'
 * ripulito dal server (niente rivale, persona della chat, GoonLand, saldo).
 */
(() => {
    'use strict';
    const RW = window.RW;
    const raw = window.CRIPSUM_REWIND_DATA;
    const root = document.querySelector('[data-rp]');
    if (!RW || !raw || !root) return;
    const { L, esc, fmt } = RW;
    const OUT = 'cubic-bezier(.16,1,.3,1)';

    const d = RW.toView(raw, { edition: window.CRIPSUM_REWIND_EDITION });
    const style = RW.readCardStyle(d, raw.card_style);
    root.style.setProperty('--rp-ac', d.persona.ac || '#ff3b2b');

    // ── testi ──────────────────────────────────────────────────
    root.querySelector('[data-rp-kick]').textContent = `Rewind ${d.edition} · ${d.period.key === 'all' ? L('da sempre', 'all time') : L('ultimi 365 giorni', 'last 365 days')}`;
    const lead = [
        L(`Archetipo: <b>${esc(d.persona.name)}</b>.`, `Archetype: <b>${esc(d.persona.name)}</b>.`),
        d.time.hours ? L(`${fmt(d.time.hours)} ore su cripsum.com in ${d.time.daysActive} giorni.`, `${fmt(d.time.hours)} hours on cripsum.com over ${d.time.daysActive} days.`) : '',
    ].filter(Boolean).join(' ');
    root.querySelector('[data-rp-lead]').innerHTML = lead;

    // ── momenti salienti: le caselle del riepilogo, senza l'archetipo ──
    const moments = d.tiles.filter((t) => !t.persona).slice(0, 5);
    const list = root.querySelector('[data-rp-moments]');
    list.innerHTML = moments.map((m) => `
        <li class="rp-moment">
            ${m.img ? `<div class="rp-moment__who"><img src="${esc(m.img)}" alt=""><b class="sm">${esc(String(m.b))}</b></div>` : `<b${m.sm ? ' class="sm"' : ''} data-n="${esc(String(m.b))}">${esc(String(m.b))}</b>`}
            <span>${esc(m.s)}</span>
        </li>`).join('');

    // ── la card ────────────────────────────────────────────────
    const stage = root.querySelector('[data-rp-stage]');
    const H = style.format === 'post' ? 1350 : 1920;
    const box = document.createElement('div');
    box.className = 'rp-card cx-host';
    const card = RW.renderCard(d, style);
    box.appendChild(card);
    stage.appendChild(box);

    // il nome su una riga: se non ci sta si rimpicciolisce
    const name = root.querySelector('.rp-title span');
    const fitName = () => {
        name.style.fontSize = '';
        const max = name.parentElement.clientWidth;
        let size = parseFloat(getComputedStyle(name).fontSize);
        let guard = 30;
        while (name.scrollWidth > max && guard-- > 0) {
            size *= max / name.scrollWidth * .98;
            name.style.fontSize = size + 'px';
        }
    };

    const fit = () => {
        const wide = matchMedia('(min-width: 980px)').matches;
        const maxW = wide ? (style.format === 'post' ? 600 : 520) : Math.min(root.clientWidth - 40, 560);
        const maxH = wide ? Math.min(innerHeight - 48, 900) : innerHeight * .82;
        const k = Math.min(maxW / 1080, maxH / H);
        box.style.width = Math.round(1080 * k) + 'px';
        box.style.height = Math.round(H * k) + 'px';
        card.style.transform = `scale(${k})`;
        // dopo la card: prima la colonna del testo non ha ancora la sua larghezza
        fitName();
    };

    const start = async () => {
        await document.fonts.ready;
        RW.fitCard(card);
        fit();
        addEventListener('resize', fit);
        root.classList.add('is-on');
        document.body.dataset.ready = '1';
        if (RW.reduce) return;

        const rise = (el, delay, from = 'translateY(28px)') => el.animate([{ opacity: 0, transform: from }, { opacity: 1, transform: 'none' }], { duration: 900, delay, easing: OUT, fill: 'backwards' });
        [...root.querySelectorAll('.rp-text > *')].forEach((el, i) => rise(el, 80 + i * 110));
        box.animate([
            { opacity: 0, transform: 'translateY(60px) rotate(5deg) scale(.9)' },
            { opacity: 1, transform: 'none' },
        ], { duration: 1300, delay: 250, easing: OUT, fill: 'backwards' });
        [...list.children].forEach((li, i) => {
            rise(li, 750 + i * 120, 'translateX(-24px)');
            const n = li.querySelector('[data-n]');
            const value = n && /^[\d.]+$/.test(n.dataset.n) ? Number(n.dataset.n.replace(/\./g, '')) : null;
            if (value != null) RW.count(n, value, 1600, { delay: 700 + i * 120 });
        });
        rise(root.querySelector('.rp-actions'), 500);
    };

    // le foto della card prima dell'entrata: una foto che arriva a meta' si vede
    const pics = [...card.querySelectorAll('img')].map((img) => (img.complete ? null : new Promise((ok) => { img.onload = img.onerror = ok; }))).filter(Boolean);
    Promise.race([Promise.all(pics), new Promise((ok) => setTimeout(ok, 3000))]).then(start, start);
})();
