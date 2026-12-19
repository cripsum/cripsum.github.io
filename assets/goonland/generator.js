/**
 * Cripsum™ — GoonLand 2.0: Goon Generator JS
 * Switch SFW/NSFW con glider rosa + dropdown custom categorie,
 * pre-fetch queue multi-provider, filmstrip sessione, lightbox, download proxy,
 * Top Gooners live con cosmetici Shop Godos.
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
        emptyRank: 'No clicks recorded yet.',
    } : {
        generate: 'Genera immagine',
        generating: 'Caricamento…',
        wait: 'Attendi',
        noItems: 'Nessuna immagine disponibile ora. Riprova tra un attimo.',
        copied: 'Link immagine copiato!',
        copyErr: 'Impossibile copiare il link.',
        emptyRank: 'Nessun click registrato.',
    };

    const $ = (id) => document.getElementById(id);
    const toolbar = $('glGenToolbar');
    const modeSeg = $('glModeSeg');
    const ddWrap = $('glCatDropdown');
    const ddBtn = $('glCatBtn');
    const ddBtnIco = $('glCatBtnIco');
    const ddBtnLbl = $('glCatBtnLbl');
    const ddMenu = $('glCatMenu');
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

    if (!toolbar || !genBtn || !stage) return;

    let allCats = [];
    try {
        allCats = JSON.parse(toolbar.dataset.cats || '[]');
    } catch (_) {}
    if (!allCats.length) return;

    const COOLDOWN_MS = 1400;
    const queues = Object.create(null);
    const fetching = Object.create(null);
    const history = [];

    let currentRating = 'sfw';
    let currentCat = (allCats.find((c) => !c.nsfw) || allCats[0]).id;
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

    function positionGlider(seg) {
        if (!seg) return;
        const glider = seg.querySelector('.gl2-glider');
        const active = seg.querySelector('.gl2-seg-btn.is-active');
        if (!glider || !active) return;
        glider.style.width = `${active.offsetWidth}px`;
        glider.style.transform = `translate3d(${active.offsetLeft}px, 0, 0)`;
        glider.style.opacity = '1';
    }

    function itemImg(it) {
        return (it && (it.image || it.url)) || '';
    }
    function itemFull(it) {
        return (it && (it.full_image || it.full_url || it.image || it.url)) || '';
    }
    function itemProv(it) {
        return (it && (it.provider || it.source)) || 'GoonLand';
    }

    function preloadImg(url) {
        if (!url) return;
        const im = new Image();
        im.referrerPolicy = 'no-referrer';
        im.decoding = 'async';
        im.src = url;
    }

    function setDropdownOpen(open) {
        if (!ddWrap || !ddMenu || !ddBtn) return;
        ddWrap.classList.toggle('is-open', open);
        ddMenu.hidden = !open;
        ddBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    function renderDropdown() {
        const filtered = allCats.filter((c) => (currentRating === 'nsfw' ? c.nsfw : !c.nsfw));
        let active = filtered.find((c) => c.id === currentCat);
        if (!active) {
            active = filtered[0] || allCats[0];
            currentCat = active.id;
        }

        if (ddBtnIco) ddBtnIco.innerHTML = `<i class="fa-solid ${esc(active.icon)}"></i>`;
        if (ddBtnLbl) ddBtnLbl.textContent = active.label;

        if (!ddMenu) return;
        ddMenu.innerHTML = filtered.map((c) => `
            <button type="button" class="gl2-dd__item${c.id === currentCat ? ' is-active' : ''}" data-cat-pick="${esc(c.id)}" role="option" aria-selected="${c.id === currentCat ? 'true' : 'false'}">
                <span class="gl2-dd__item-ico"><i class="fa-solid ${esc(c.icon)}"></i></span>
                <span class="gl2-dd__item-body">
                    <strong>${esc(c.label)}</strong>
                    ${c.desc ? `<small>${esc(c.desc)}</small>` : ''}
                </span>
                ${c.id === currentCat ? '<i class="fa-solid fa-check gl2-dd__check"></i>' : ''}
            </button>
        `).join('');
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
                const seen = new Set(queues[cat].concat(history).map((x) => itemImg(x)));
                for (const it of data.items) {
                    const img = itemImg(it);
                    if (img && !seen.has(img)) {
                        seen.add(img);
                        queues[cat].push(it);
                    }
                }
                queues[cat].slice(0, 3).forEach((it) => preloadImg(itemImg(it)));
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

    function displayItem(item, histIdx, cat = currentCat) {
        const targetUrl = itemImg(item);
        if (!targetUrl) return;
        currentItem = item;
        activeHistoryIdx = histIdx;

        genImg.classList.remove('is-ready');
        genImg.hidden = false;
        if (placeholder) placeholder.hidden = true;

        genImg.onload = () => {
            if (currentItem && itemImg(currentItem) === targetUrl) {
                genImg.classList.add('is-ready');
            }
        };
        let triedFull = false;
        genImg.onerror = () => {
            if (currentItem !== item) return;
            const full = itemFull(item);
            if (!triedFull && /^https?:\/\//i.test(full)) {
                triedFull = true;
                genImg.src = `/api/goonland/img.php?url=${encodeURIComponent(full)}`;
                return;
            }
            // Immagine non più disponibile: passa alla prossima dello stesso stile
            genImg.onerror = null;
            const pos = history.indexOf(item);
            if (pos !== -1) history.splice(pos, 1);
            const next = (queues[cat] || []).shift();
            if (next) {
                history.unshift(next);
                displayItem(next, 0, cat);
            } else {
                genImg.hidden = true;
                if (placeholder) placeholder.hidden = false;
                renderFilmstrip();
                showToast(T.noItems, true);
            }
        };
        genImg.src = targetUrl;
        genImg.alt = `GoonLand — ${itemProv(item)}`;

        if (sourceBadge) {
            const ratingLabel = item.rating ? String(item.rating).toUpperCase() : '';
            sourceBadge.textContent = [itemProv(item), ratingLabel].filter(Boolean).join(' · ');
            sourceBadge.hidden = false;
        }
        if (downloadBtn) downloadBtn.hidden = false;
        if (copyBtn) copyBtn.hidden = false;
        if (postBtn) {
            const srcUrl = item.post_url || '';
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
            btn.title = itemProv(it);
            const im = document.createElement('img');
            im.src = itemImg(it);
            im.referrerPolicy = 'no-referrer';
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
        displayItem(item, 0, cat);
        startCooldown();
        registerClick();

        if (q.length <= 2) {
            refillQueue(cat, 6);
        } else {
            preloadImg(itemImg(q[0]));
        }
    }

    // Eventi Switch SFW / NSFW
    modeSeg?.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-gen-rating]');
        if (!btn) return;
        const r = btn.dataset.genRating;
        if (!r || r === currentRating) return;
        currentRating = r;
        modeSeg.querySelectorAll('.gl2-seg-btn').forEach((b) => {
            const on = b === btn;
            b.classList.toggle('is-active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        positionGlider(modeSeg);
        setDropdownOpen(false);
        renderDropdown();
        if (!queues[currentCat] || queues[currentCat].length < 2) {
            refillQueue(currentCat, 6);
        }
    });

    // Eventi Dropdown custom categorie
    ddBtn?.addEventListener('click', (e) => {
        e.stopPropagation();
        setDropdownOpen(ddMenu.hidden);
    });

    ddMenu?.addEventListener('click', (e) => {
        const item = e.target.closest('[data-cat-pick]');
        if (!item) return;
        const cid = item.dataset.catPick;
        if (cid) {
            currentCat = cid;
            renderDropdown();
            setDropdownOpen(false);
            if (!queues[currentCat] || queues[currentCat].length < 2) {
                refillQueue(currentCat, 6);
            }
        }
    });

    document.addEventListener('click', (e) => {
        if (ddWrap && !ddWrap.contains(e.target)) {
            setDropdownOpen(false);
        }
    });

    genBtn.addEventListener('click', generateNext);

    downloadBtn?.addEventListener('click', () => {
        if (!currentItem) return;
        const u = itemFull(currentItem);
        window.location.href = `/api/goonland/generate.php?action=download&url=${encodeURIComponent(u)}`;
    });

    copyBtn?.addEventListener('click', async () => {
        if (!currentItem) return;
        const u = itemFull(currentItem);
        try {
            await navigator.clipboard.writeText(u);
            showToast(T.copied);
        } catch (_) {
            showToast(T.copyErr, true);
        }
    });

    if (genImg && lightbox && lightboxImg) {
        genImg.addEventListener('click', () => {
            if (!currentItem) return;
            lightboxImg.src = itemImg(currentItem);
            lightbox.hidden = false;
        });
        lightbox.addEventListener('click', () => {
            lightbox.hidden = true;
            lightboxImg.src = '';
        });
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            setDropdownOpen(false);
            if (lightbox && !lightbox.hidden) {
                lightbox.hidden = true;
                if (lightboxImg) lightboxImg.src = '';
            }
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

    if (typeof ResizeObserver !== 'undefined' && modeSeg) {
        new ResizeObserver(() => positionGlider(modeSeg)).observe(modeSeg);
    }
    window.addEventListener('resize', () => positionGlider(modeSeg));

    let initialTop = [];
    try {
        initialTop = JSON.parse(topListEl?.dataset.initialTop || '[]');
    } catch (_) {}

    function bootTop() { renderTopGooners(initialTop); }
    bootTop();
    if (!window.CripsumCosm) window.addEventListener('load', bootTop, { once: true });

    renderDropdown();
    requestAnimationFrame(() => positionGlider(modeSeg));
    refillQueue(currentCat, 6);
})();
