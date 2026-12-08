/**
 * Cripsum™ — GoonLand 2.0: Goon Generator JS
 * Pre-fetch queue multi-provider, filmstrip sessione, lightbox, download proxy,
 * Top Gooners live con cosmetici Shop Godos e cooldown anti-spam.
 */
(function () {
    'use strict';

    const lang = document.body.dataset.glLang === 'en' ? 'en' : 'it';
    const isEn = lang === 'en';

    const T = isEn ? {
        generate: 'Generate image',
        generating: 'Loading…',
        wait: 'Wait',
        noItems: 'No images available right now. Try again in a moment.',
        copied: 'Image link copied!',
        copyErr: 'Could not copy link.',
        sourcePrefix: 'Source',
        clicks: 'clicks',
        emptyRank: 'No clicks recorded yet.',
    } : {
        generate: 'Genera immagine',
        generating: 'Caricamento…',
        wait: 'Attendi',
        noItems: 'Nessuna immagine disponibile ora. Riprova tra un attimo.',
        copied: 'Link immagine copiato!',
        copyErr: 'Impossibile copiare il link.',
        sourcePrefix: 'Fonte',
        clicks: 'click',
        emptyRank: 'Nessun click registrato.',
    };

    const $ = (id) => document.getElementById(id);
    const catBar = $('glCatBar');
    const stage = $('glStage');
    const placeholder = $('glPlaceholder');
    const genImg = $('glGenImg');
    const sourceBadge = $('glSourceBadge');
    const genBtn = $('glGenBtn');
    const downloadBtn = $('glDownloadBtn');
    const copyBtn = $('glCopyBtn');
    const postBtn = $('glPostBtn');
    const filmstrip = $('glFilmstrip');
    const myClicksEl = $('glMyClicks');
    const topListEl = $('glTopList');
    const lightbox = $('glLightbox');
    const lightboxImg = $('glLightboxImg');
    const toastEl = $('glToast');

    if (!catBar || !genBtn || !stage) return;

    const COOLDOWN_MS = 1500;
    const queues = Object.create(null);
    const fetching = Object.create(null);
    const history = [];

    let currentCat = (catBar.querySelector('[data-gl-cat].is-active') || catBar.querySelector('[data-gl-cat]'))?.dataset.glCat || 'sfw_waifu';
    let currentItem = null;
    let activeHistoryIdx = -1;
    let cooldownUntil = 0;
    let cooldownTimer = null;
    let toastTimer = null;

    function showToast(msg, isErr) {
        if (!toastEl) return;
        toastEl.textContent = msg;
        toastEl.classList.toggle('is-err', !!isErr);
        toastEl.classList.add('is-open');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => toastEl.classList.remove('is-open'), 2600);
    }

    function fmtNum(n) {
        return Number(n || 0).toLocaleString(isEn ? 'en-US' : 'it-IT');
    }

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, (c) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
        }[c]));
    }

    function preloadImg(url) {
        if (!url) return;
        const im = new Image();
        im.decoding = 'async';
        im.src = url;
    }

    async function refillQueue(cat, count) {
        if (fetching[cat]) return fetching[cat];
        fetching[cat] = (async () => {
            try {
                const res = await fetch(`/api/goonland/generate.php?action=batch&category=${encodeURIComponent(cat)}&count=${count || 6}&lang=${lang}`, {
                    credentials: 'same-origin',
                    cache: 'no-store',
                });
                const data = await res.json();
                if (!res.ok || !data.ok || !Array.isArray(data.items) || !data.items.length) {
                    return [];
                }
                if (!queues[cat]) queues[cat] = [];
                const seen = new Set(queues[cat].map((x) => x.image));
                for (const it of data.items) {
                    if (it && it.image && !seen.has(it.image)) {
                        seen.add(it.image);
                        queues[cat].push(it);
                    }
                }
                queues[cat].slice(0, 3).forEach((it) => preloadImg(it.image));
                return data.items;
            } catch (_) {
                return [];
            } finally {
                delete fetching[cat];
            }
        })();
        return fetching[cat];
    }

    function renderTopGooners(rows) {
        if (!topListEl) return;
        if (!Array.isArray(rows) || !rows.length) {
            topListEl.innerHTML = `<div style="color:var(--gl-text-3);font-size:.85rem;padding:.5rem 0;">${esc(T.emptyRank)}</div>`;
            return;
        }
        const C = window.CripsumCosm || null;
        topListEl.innerHTML = '';

        rows.forEach((row, idx) => {
            const a = document.createElement('a');
            a.className = 'gl2-rank-row';
            a.href = `/${lang}/user/${encodeURIComponent(row.username)}`;

            const pos = document.createElement('span');
            pos.className = 'gl2-rank-pos';
            pos.textContent = `#${idx + 1}`;
            a.appendChild(pos);

            const ava = document.createElement('span');
            ava.className = 'gl2-rank-ava';
            const img = document.createElement('img');
            img.src = row.avatar || `/includes/get_pfp.php?id=${row.id}&size=96`;
            img.alt = row.username;
            img.loading = 'lazy';
            ava.appendChild(img);
            if (C && row.cosm && row.cosm.frame) {
                C.frame(ava, row.cosm.frame, { lod: C.lodFor ? C.lodFor(36) : undefined });
            }
            a.appendChild(ava);

            const who = document.createElement('span');
            who.className = 'gl2-rank-who';
            const nameSpan = document.createElement('span');
            nameSpan.textContent = row.username;
            if (C && row.cosm && row.cosm.name) {
                C.name(nameSpan, row.cosm.name);
            }
            who.appendChild(nameSpan);
            if (C && row.cosm && Array.isArray(row.cosm.badges) && row.cosm.badges.length) {
                const bs = document.createElement('span');
                C.badges(bs, row.cosm.badges, { size: 13 });
                who.appendChild(bs);
            }
            a.appendChild(who);

            const val = document.createElement('span');
            val.className = 'gl2-rank-val';
            val.textContent = fmtNum(row.clicks);
            a.appendChild(val);

            topListEl.appendChild(a);
        });

        if (C && typeof C.observe === 'function') {
            C.observe(topListEl);
        }
    }

    function displayItem(item, histIdx) {
        if (!item || !item.image) return;
        currentItem = item;
        activeHistoryIdx = histIdx;

        genImg.classList.remove('is-ready');
        genImg.hidden = false;
        if (placeholder) placeholder.hidden = true;

        const targetUrl = item.image;
        genImg.onload = () => {
            if (currentItem && currentItem.image === targetUrl) {
                genImg.classList.add('is-ready');
            }
        };
        genImg.onerror = () => {
            if (currentItem && currentItem.image === targetUrl && item.full_image && item.full_image !== targetUrl) {
                genImg.src = item.full_image;
            }
        };
        genImg.src = targetUrl;
        genImg.alt = item.provider ? `GoonLand — ${item.provider}` : 'GoonLand artwork';

        if (sourceBadge) {
            const ratingLabel = item.rating ? String(item.rating).toUpperCase() : '';
            sourceBadge.textContent = [item.provider || 'GoonLand', ratingLabel].filter(Boolean).join(' · ');
            sourceBadge.hidden = false;
        }
        if (downloadBtn) downloadBtn.hidden = false;
        if (copyBtn) copyBtn.hidden = false;
        if (postBtn) {
            const srcUrl = item.post_url || item.source || '';
            if (srcUrl && /^https?:\/\//i.test(srcUrl)) {
                postBtn.href = srcUrl;
                postBtn.hidden = false;
            } else {
                postBtn.hidden = true;
            }
        }
        renderFilmstrip();
    }

    function renderFilmstrip() {
        if (!filmstrip) return;
        if (!history.length) {
            filmstrip.hidden = true;
            return;
        }
        filmstrip.hidden = false;
        filmstrip.innerHTML = '';
        history.forEach((it, idx) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'gl2-film-thumb' + (idx === activeHistoryIdx ? ' is-active' : '');
            btn.title = it.provider || 'Artwork';
            const im = document.createElement('img');
            im.src = it.image;
            im.alt = '';
            im.loading = 'lazy';
            btn.appendChild(im);
            btn.addEventListener('click', () => displayItem(it, idx));
            filmstrip.appendChild(btn);
        });
    }

    function startCooldown() {
        cooldownUntil = Date.now() + COOLDOWN_MS;
        genBtn.disabled = true;
        const label = genBtn.querySelector('span');
        const tick = () => {
            const rem = cooldownUntil - Date.now();
            if (rem <= 0) {
                clearInterval(cooldownTimer);
                cooldownTimer = null;
                genBtn.disabled = false;
                if (label) label.textContent = T.generate;
                return;
            }
            if (label) label.textContent = `${T.wait} ${(rem / 1000).toFixed(1)}s`;
        };
        tick();
        clearInterval(cooldownTimer);
        cooldownTimer = setInterval(tick, 120);
    }

    async function registerClick() {
        try {
            const res = await fetch(`/api/goonland/generate.php?action=click&lang=${lang}`, {
                method: 'POST',
                credentials: 'same-origin',
            });
            const data = await res.json();
            if (data && data.ok) {
                if (myClicksEl && typeof data.my_clicks === 'number') {
                    myClicksEl.textContent = fmtNum(data.my_clicks);
                }
                if (Array.isArray(data.top)) {
                    renderTopGooners(data.top);
                }
            }
        } catch (_) {}
    }

    async function generateNext() {
        if (Date.now() < cooldownUntil || genBtn.dataset.busy === '1') return;

        const cat = currentCat;
        const label = genBtn.querySelector('span');
        genBtn.dataset.busy = '1';

        if (!queues[cat] || !queues[cat].length) {
            genBtn.disabled = true;
            if (label) label.textContent = T.generating;
            await refillQueue(cat, 6);
        }

        const q = queues[cat] || [];
        const item = q.shift();
        delete genBtn.dataset.busy;

        if (!item) {
            genBtn.disabled = false;
            if (label) label.textContent = T.generate;
            showToast(T.noItems, true);
            return;
        }

        history.unshift(item);
        if (history.length > 12) history.pop();
        displayItem(item, 0);
        startCooldown();
        registerClick();

        if (q.length <= 2) {
            refillQueue(cat, 6);
        } else {
            preloadImg(q[0].image);
        }
    }

    // Eventi categorie
    catBar.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-gl-cat]');
        if (!btn) return;
        const cat = btn.dataset.glCat;
        if (!cat || cat === currentCat) return;
        currentCat = cat;
        catBar.querySelectorAll('[data-gl-cat]').forEach((b) => {
            const on = b === btn;
            b.classList.toggle('is-active', on);
            b.setAttribute('aria-checked', on ? 'true' : 'false');
        });
        if (!queues[cat] || queues[cat].length < 2) {
            refillQueue(cat, 6);
        }
    });

    genBtn.addEventListener('click', generateNext);

    if (downloadBtn) {
        downloadBtn.addEventListener('click', () => {
            if (!currentItem) return;
            const u = currentItem.full_image || currentItem.image;
            window.location.href = `/api/goonland/generate.php?action=download&url=${encodeURIComponent(u)}`;
        });
    }

    if (copyBtn) {
        copyBtn.addEventListener('click', async () => {
            if (!currentItem) return;
            const u = currentItem.full_image || currentItem.image;
            try {
                await navigator.clipboard.writeText(u);
                showToast(T.copied);
            } catch (_) {
                showToast(T.copyErr, true);
            }
        });
    }

    // Lightbox zoom
    if (genImg && lightbox && lightboxImg) {
        genImg.addEventListener('click', () => {
            if (!currentItem) return;
            lightboxImg.src = currentItem.full_image || currentItem.image;
            lightbox.hidden = false;
        });
        lightbox.addEventListener('click', () => {
            lightbox.hidden = true;
            lightboxImg.src = '';
        });
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && lightbox && !lightbox.hidden) {
            lightbox.hidden = true;
            if (lightboxImg) lightboxImg.src = '';
            return;
        }
        if (e.target && /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName)) return;
        if (e.code === 'Space' || e.key === 'g' || e.key === 'G') {
            if (!lightbox || lightbox.hidden) {
                e.preventDefault();
                generateNext();
            }
        }
    });

    // Legacy 10-day GoonLand visit achievement check (ID 20)
    try {
        const key = 'gl_days_visited';
        const today = new Date().toISOString().slice(0, 10);
        const stored = JSON.parse(localStorage.getItem(key) || '[]');
        if (Array.isArray(stored) && !stored.includes(today)) {
            stored.push(today);
            localStorage.setItem(key, JSON.stringify(stored.slice(-30)));
        }
        if (Array.isArray(stored) && stored.length >= 10 && typeof window.unlockAchievement === 'function') {
            window.unlockAchievement(20);
        }
    } catch (_) {}

    // Boot Top Gooners + pre-fetch silenzioso della categoria iniziale
    let initialTop = [];
    try {
        initialTop = JSON.parse(topListEl?.dataset.initialTop || '[]');
    } catch (_) {}

    function bootTop() {
        renderTopGooners(initialTop);
    }
    if (window.CripsumCosm) {
        bootTop();
    } else {
        bootTop();
        window.addEventListener('load', bootTop, { once: true });
    }

    refillQueue(currentCat, 6);
})();
