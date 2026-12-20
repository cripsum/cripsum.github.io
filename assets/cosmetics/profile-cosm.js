/* Shop Godos — i cosmetici sul profilo (profile.php, fase B4).
 *
 * Si carica solo se il proprietario ha qualcosa addosso. Fa quattro cose:
 *   - fa girare l'effetto profilo nel canvas fisso dietro le card (fx.js);
 *   - l'ingresso all'apertura, una volta per sessione e per profilo, dopo il
 *     «clicca per entrare» se c'e'; nell'anteprima dell'editor solo con
 *     CripsumCosmProfile.replay() (pulsante «Riproduci ingresso»);
 *   - il riflesso del tema «Carta Olografica» segue il puntatore quando la
 *     card si inclina;
 *   - con il tema su tutte le card, quelli fuori dallo schermo stanno fermi;
 *   - la barra della «Prova» quando si arriva dallo shop (?cosm_try=…).
 * In piu' tiene il posto ai cosmetici nell'anteprima dell'editor, che cambia
 * nome ed effetti dal vivo («un posto, un effetto», piano § 5.2): l'effetto
 * del nome gratuito non riscrive il nome dello shop e l'effetto pagina
 * gratuito resta spento finche' c'e' l'effetto profilo.
 */
(function () {
    'use strict';

    const cfgEl = document.getElementById('cosmProfile');
    if (!cfgEl || window.CripsumCosmProfile) return;
    let cfg;
    try { cfg = JSON.parse(cfgEl.textContent); } catch (e) { return; }

    const en = cfg.lang === 'en';
    const body = document.body;
    const hero = document.querySelector('.profile-smart-hero');
    const wrap = document.querySelector('.bio-avatar-wrap');
    const nameEl = document.querySelector('.profile-display-name');
    const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ── Il nome dello shop resta suo ─────────────────────────────────── */
    const shopName = nameEl && nameEl.querySelector('.cosm-n[data-cn]');
    if (shopName && window.CripsumNameEffects) {
        const apply = window.CripsumNameEffects.apply;
        window.CripsumNameEffects.apply = function (el, effect, opts) {
            if (el !== nameEl) return apply.call(this, el, effect, opts);
            // Cambia solo il testo (l'editor manda il nome a ogni tasto).
            const text = opts && opts.text !== undefined ? String(opts.text) : null;
            if (text && shopName.textContent !== text) {
                window.CripsumNameEffects.fill(shopName, text);
                shopName.dataset.text = text;
                el.dataset.text = text;
            }
            el.dataset.nameEffect = 'none';
        };
    }

    /* ── Effetto profilo ──────────────────────────────────────────────── */
    const canvas = document.querySelector('.cosm-fx-page');
    if (canvas && cfg.x && window.CripsumFx) window.CripsumFx.mount(canvas, cfg.x.t, { seed: cfg.id, design: cfg.x.d, tint: cfg.x.h });
    if (cfg.x && typeof window.initProfileEffects === 'function') {
        const init = window.initProfileEffects;
        window.initProfileEffects = function () {
            // La grana resta (data-bg-grain), le particelle gratuite no.
            body.dataset.profileEffect = 'none';
            document.querySelectorAll('.profile-effects-layer > *').forEach((node) => node.remove());
            return init.apply(this, arguments);
        };
    }

    /* ── Ingresso ─────────────────────────────────────────────────────── */
    let entrance = null;
    function play(force) {
        if (!cfg.e || !hero || !window.CripsumEntrance) return null;
        if (entrance && entrance.cleanup) entrance.cleanup();
        const opts = { card: hero, avatar: wrap, lang: cfg.lang, design: cfg.e.d, tint: cfg.e.h }; // R8: d = l'ingresso su misura
        entrance = force ? window.CripsumEntrance.play(cfg.e.t, opts) : window.CripsumEntrance.once(cfg.e.t, 'profilo-' + cfg.id, opts);
        return entrance;
    }
    if (cfg.e && !cfg.preview) {
        const overlay = document.getElementById('clickToEnterOverlay');
        const go = () => window.CripsumEntrance.ready().then(() => play(cfg.try));
        if (overlay && window.CripsumEntrance) {
            // Dopo il clic: prima non si vede niente.
            overlay.addEventListener('click', () => setTimeout(go, 60), { once: true });
        } else if (window.CripsumEntrance) {
            go();
        }
    }

    /* ── Carta Olografica: il riflesso segue l'inclinazione ───────────── */
    const themed = [...document.querySelectorAll('.bio-page .cosm-k')]; // la card principale, o tutte
    if (!reduced && window.matchMedia('(hover: hover)').matches) {
        themed.filter((card) => card.dataset.ck === 'holo' && card.dataset.tiltEnabled !== '0').forEach((card) => {
            let raf = 0;
            card.addEventListener('pointermove', (event) => {
                if (raf) return;
                raf = requestAnimationFrame(() => {
                    raf = 0;
                    const box = card.getBoundingClientRect();
                    const x = Math.max(0, Math.min(100, ((event.clientX - box.left) / box.width) * 100));
                    card.dataset.tiltX = '';
                    card.style.setProperty('--tilt-x', x.toFixed(1) + '%');
                });
            });
            card.addEventListener('pointerleave', () => {
                delete card.dataset.tiltX;
                card.style.removeProperty('--tilt-x');
            });
        });
    }

    /* ── Tema su tutte le card: si muove solo quello che si vede ──────── */
    if (themed.length > 1 && 'IntersectionObserver' in window) {
        const seen = new IntersectionObserver((entries) => entries.forEach((entry) => {
            const layer = entry.target.querySelector(':scope > .cosm-k-l');
            if (!layer) return;
            layer.classList.toggle('is-away', !entry.isIntersecting);
            const video = layer.querySelector('video');
            if (video) { if (entry.isIntersecting) video.play().catch(() => {}); else video.pause(); }
        }), { rootMargin: '120px 0px' });
        themed.forEach((card) => seen.observe(card));
    }

    /* ── «Prova» dallo Shop Godos ─────────────────────────────────────── */
    if (cfg.try) {
        const bar = document.createElement('div');
        bar.className = 'cosm-trybar';
        bar.setAttribute('role', 'status');
        const shop = /^\/(it|en)\/shop$/.test(cfg.shop || '') ? cfg.shop : '/it/shop';
        bar.innerHTML = `<b>${en ? 'Godos Shop try-on' : 'Prova dello Shop Godos'}</b>`
            + `<span>${en ? 'Not saved: only you can see this.' : 'Non è salvato: lo vedi solo tu.'}</span>`
            + `<a href="${shop}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>${en ? 'Back to the shop' : 'Torna allo shop'}</a>`;
        body.appendChild(bar);
    }

    window.CripsumCosmProfile = { replay: () => play(true), hasEntrance: !!cfg.e };
})();
