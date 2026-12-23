/*
 * Le statistiche di «La tua pagina» (includes/bio_stats.php): la scelta del
 * periodo, il grafico che si legge col puntatore, col dito o con le frecce, i
 * nomi dei paesi. I tre periodi sono gia' nella pagina: qui non si chiede
 * niente al server. I numeri sono anche nelle tabelle, senza JavaScript.
 */
(() => {
    'use strict';

    const root = document.querySelector('[data-bd-stats]');
    if (!root) return;

    const lang = document.documentElement.lang === 'en' ? 'en' : 'it';
    const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const number = new Intl.NumberFormat(lang === 'it' ? 'it-IT' : 'en-US', { useGrouping: 'always' });

    // ── I paesi: se il server non sa i nomi li scrive il browser ──────
    try {
        const names = new Intl.DisplayNames([lang], { type: 'region' });
        root.querySelectorAll('[data-bd-country]').forEach((el) => {
            if (el.textContent === el.dataset.bdCountry) el.textContent = names.of(el.dataset.bdCountry) || el.textContent;
        });
    } catch (_) { /* resta la sigla */ }

    // ── Il grafico ────────────────────────────────────────────────────
    const views = (n) => (n === 1 ? (lang === 'it' ? '1 visita' : '1 view') : `${number.format(n)} ${lang === 'it' ? 'visite' : 'views'}`);

    root.querySelectorAll('[data-bd-chart]').forEach((chart) => {
        const { top, points, before } = JSON.parse(chart.dataset.bdChart);
        const plot = chart.querySelector('.bd-chart__plot');
        const cross = chart.querySelector('.bd-chart__cross');
        const dot = chart.querySelector('.bd-chart__dot');
        const tip = chart.querySelector('.bd-tip');
        const [value, day, past] = tip.children;
        const last = points.length - 1;
        let at = -1;

        const show = (index) => {
            at = Math.max(0, Math.min(last, index));
            const [n, label, was, wasLabel] = points[at];
            const x = at / last;
            const y = 1 - n / top;
            cross.hidden = dot.hidden = tip.hidden = false;
            chart.classList.add('is-live');
            cross.style.left = dot.style.left = `${x * 100}%`;
            dot.style.top = `${y * 100}%`;
            value.textContent = views(n);
            day.textContent = label;
            past.textContent = before ? `${lang === 'it' ? 'Prima' : 'Before'}: ${views(was)}, ${wasLabel}` : '';
            // Di fianco alla linea, dalla parte dove c'e' posto.
            const box = plot.getBoundingClientRect();
            const w = tip.offsetWidth;
            const h = tip.offsetHeight;
            const px = x * box.width;
            const left = px + 14 + w <= box.width ? px + 14 : Math.max(0, px - 14 - w);
            tip.style.transform = `translate(${left}px, ${Math.max(0, Math.min(box.height - h, y * box.height - h / 2))}px)`;
        };
        const hide = () => {
            at = -1;
            cross.hidden = dot.hidden = tip.hidden = true;
            chart.classList.remove('is-live');
        };
        const follow = (event) => {
            const box = plot.getBoundingClientRect();
            show(Math.round((event.clientX - box.left) / box.width * last));
        };

        plot.addEventListener('pointermove', follow);
        plot.addEventListener('pointerdown', follow);
        // Col dito il numero resta dopo il tocco; un tocco altrove lo chiude.
        plot.addEventListener('pointerleave', (event) => { if (event.pointerType === 'mouse') hide(); });
        document.addEventListener('pointerdown', (event) => { if (at >= 0 && !plot.contains(event.target)) hide(); });
        chart.addEventListener('focus', () => { if (chart.matches(':focus-visible')) show(last); });
        chart.addEventListener('blur', hide);
        chart.addEventListener('keydown', (event) => {
            const move = { ArrowLeft: at - 1, ArrowRight: at + 1, Home: 0, End: last }[event.key];
            if (move !== undefined) { event.preventDefault(); show(move); }
            else if (event.key === 'Escape') hide();
        });
    });

    // ── Comparsa: una volta per periodo, quando si vede ───────────────
    const enter = (panel) => {
        if (still || panel.dataset.seen) return;
        panel.dataset.seen = '1';
        panel.classList.add('is-in');
        panel.querySelectorAll('[data-bd-count]').forEach((el) => {
            const end = Number(el.dataset.bdCount);
            const from = performance.now();
            const step = (now) => {
                const k = Math.min(1, (now - from) / 700);
                el.textContent = number.format(Math.round(end * (1 - (1 - k) ** 3)));
                if (k < 1) requestAnimationFrame(step);
            };
            if (end > 0) requestAnimationFrame(step);
        });
    };

    // ── Il periodo ────────────────────────────────────────────────────
    const KEY = 'cripsum_bio_periodo';
    const tabs = [...root.querySelectorAll('[data-bd-range]')];
    if (!tabs.length) return;
    const panelOf = (tab) => document.getElementById(tab.getAttribute('aria-controls'));

    const pick = (tab, save = true) => {
        tabs.forEach((other) => {
            const on = other === tab;
            other.classList.toggle('is-active', on);
            other.setAttribute('aria-selected', on ? 'true' : 'false');
            other.tabIndex = on ? 0 : -1;
            panelOf(other).hidden = !on;
        });
        if (save) {
            try { localStorage.setItem(KEY, tab.dataset.bdRange); } catch (_) { /* la scelta vale per questa visita */ }
            enter(panelOf(tab));
        }
    };

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => pick(tab));
        tab.addEventListener('keydown', (event) => {
            const move = { ArrowLeft: index - 1, ArrowRight: index + 1 }[event.key];
            if (move === undefined) return;
            event.preventDefault();
            const next = tabs[(move + tabs.length) % tabs.length];
            next.focus();
            pick(next);
        });
    });

    let saved = null;
    try { saved = localStorage.getItem(KEY); } catch (_) { /* si parte da 30 giorni */ }
    const start = tabs.find((tab) => tab.dataset.bdRange === saved) || tabs.find((tab) => tab.classList.contains('is-active'));
    pick(start, false);

    if ('IntersectionObserver' in window) {
        const seen = new IntersectionObserver((entries) => {
            if (!entries.some((entry) => entry.isIntersecting)) return;
            seen.disconnect();
            enter(panelOf(tabs.find((tab) => tab.classList.contains('is-active'))));
        }, { threshold: 0.05 });
        seen.observe(root);
    }
})();
