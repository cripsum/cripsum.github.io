/**
 * Cripsum™ — GoonLand 2.0: Smash or Pass JS
 * Swipe stack 60fps con pointer drag, tastiera (←/→/Z), Undo,
 * coda pre-caricata 0ms, percentuale community live e classifica Più Smashati.
 */
(function () {
    'use strict';

    const lang = document.body.dataset.glLang === 'en' ? 'en' : 'it';
    const isEn = lang === 'en';

    const $ = (id) => document.getElementById(id);
    const modeBar = $('glSpModes');
    const deckEl = $('glSpDeck');
    const commEl = $('glSpComm');
    const passBtn = $('glSpPass');
    const smashBtn = $('glSpSmash');
    const undoBtn = $('glSpUndo');
    const smashCntEl = $('glSpSmashCnt');
    const passCntEl = $('glSpPassCnt');
    const rateEl = $('glSpRate');
    const topEl = $('glSpTop');
    const toastEl = $('glToast');

    if (!modeBar || !deckEl) return;

    let currentMode = modeBar.querySelector('.gl2-seg-btn.is-active')?.dataset.spMode || 'waifu_sfw';
    const queues = Object.create(null);
    const seenByMode = Object.create(null);
    const fetching = Object.create(null);
    const undoStack = [];
    const stats = { smash: 0, pass: 0 };
    let isAnimating = false;
    let toastTimer = null;

    function showToast(msg, isErr) {
        if (!toastEl) return;
        toastEl.textContent = msg;
        toastEl.classList.toggle('is-err', !!isErr);
        toastEl.classList.add('is-open');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => toastEl.classList.remove('is-open'), 2500);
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

    function preloadImg(url) {
        if (!url) return;
        const im = new Image();
        im.decoding = 'async';
        im.src = url;
    }

    function getQueue(mode) {
        if (!queues[mode]) queues[mode] = [];
        return queues[mode];
    }
    function getSeen(mode) {
        if (!seenByMode[mode]) seenByMode[mode] = new Set();
        return seenByMode[mode];
    }

    async function refillMode(mode, count) {
        if (fetching[mode]) return fetching[mode];
        fetching[mode] = (async () => {
            try {
                const seen = Array.from(getSeen(mode)).slice(-60).join(',');
                const url = `/api/goonland/smashpass.php?action=batch&mode=${encodeURIComponent(mode)}&count=${count || 6}&exclude=${encodeURIComponent(seen)}&lang=${lang}`;
                const res = await fetch(url, { credentials: 'same-origin', cache: 'no-store' });
                const data = await res.json();
                if (!res.ok || !data.ok || !Array.isArray(data.cards)) {
                    return [];
                }
                const q = getQueue(mode);
                const s = getSeen(mode);
                const inQ = new Set(q.map((c) => c.item_key));
                for (const card of data.cards) {
                    if (card && card.item_key && card.image && !inQ.has(card.item_key)) {
                        inQ.add(card.item_key);
                        s.add(card.item_key);
                        q.push(card);
                    }
                }
                q.slice(0, 4).forEach((c) => preloadImg(c.image));
                return data.cards;
            } catch (_) {
                return [];
            } finally {
                delete fetching[mode];
            }
        })();
        return fetching[mode];
    }

    async function loadTop(mode) {
        if (!topEl) return;
        try {
            const res = await fetch(`/api/goonland/smashpass.php?action=top&mode=${encodeURIComponent(mode)}`, {
                credentials: 'same-origin',
            });
            const data = await res.json();
            if (!data || !data.ok || !Array.isArray(data.rows) || !data.rows.length) {
                topEl.innerHTML = `<div style="color:var(--gl-text-3);font-size:.84rem;padding:.35rem 0;">${isEn ? 'Start voting to populate the leaderboard!' : 'Inizia a votare per popolare la classifica!'}</div>`;
                return;
            }
            topEl.innerHTML = data.rows.slice(0, 8).map((r, i) => `
                <div class="gl2-rank-row">
                    <span class="gl2-rank-pos">#${i + 1}</span>
                    <span class="gl2-rank-ava"><img src="${esc(r.image)}" alt="" loading="lazy" referrerpolicy="no-referrer"></span>
                    <span class="gl2-rank-who" style="display:grid;gap:1px;">
                        <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${esc(r.name)}</span>
                        ${r.series ? `<small style="color:var(--gl-text-3);font-size:.73rem;font-weight:500;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${esc(r.series)}</small>` : ''}
                    </span>
                    <span class="gl2-rank-val">${r.pct}%</span>
                </div>
            `).join('');
        } catch (_) {}
    }

    function updateStatsUI() {
        if (smashCntEl) smashCntEl.textContent = String(stats.smash);
        if (passCntEl) passCntEl.textContent = String(stats.pass);
        const tot = stats.smash + stats.pass;
        if (rateEl) rateEl.textContent = tot > 0 ? `${Math.round((stats.smash / tot) * 100)}%` : '0%';
        if (undoBtn) undoBtn.disabled = undoStack.length === 0;
    }

    function buildCardEl(card, isFront) {
        const el = document.createElement('article');
        el.className = 'gl2-sp-card ' + (isFront ? 'gl2-sp-card--front' : 'gl2-sp-card--back');
        el.dataset.key = card.item_key;
        el.innerHTML = `
            <div class="gl2-sp-card__img">
                <img src="${esc(card.image)}" alt="${esc(card.name)}" draggable="false" referrerpolicy="no-referrer">
                <span class="gl2-sp-stamp gl2-sp-stamp--smash">SMASH</span>
                <span class="gl2-sp-stamp gl2-sp-stamp--pass">PASS</span>
                ${card.rating ? `<span class="gl2-stage__badge">${esc(card.rating)}</span>` : ''}
            </div>
            <div class="gl2-sp-card__info">
                <div class="gl2-sp-card__top">
                    <h3>${esc(card.name || 'Character')}</h3>
                    ${card.provider ? `<span style="font-size:.73rem;color:var(--gl-text-3);flex:none;">${esc(card.provider)}</span>` : ''}
                </div>
                <p>${esc(card.series || '')}</p>
            </div>
        `;
        const img = el.querySelector('img');
        if (img) {
            img.addEventListener('error', () => {
                if (card.full_image && img.src !== card.full_image) {
                    img.src = card.full_image;
                }
            }, { once: true });
        }
        return el;
    }

    function bindDrag(cardEl, card) {
        let dragging = false;
        let startX = 0;
        let startY = 0;
        let dx = 0;
        let dy = 0;

        cardEl.addEventListener('pointerdown', (e) => {
            if (isAnimating || e.button > 0) return;
            dragging = true;
            startX = e.clientX;
            startY = e.clientY;
            dx = 0;
            dy = 0;
            cardEl.style.transition = 'none';
            cardEl.setPointerCapture(e.pointerId);
        });

        cardEl.addEventListener('pointermove', (e) => {
            if (!dragging) return;
            dx = e.clientX - startX;
            dy = (e.clientY - startY) * 0.25;
            const rot = dx * 0.048;
            cardEl.style.transform = `translate3d(${dx}px, ${dy}px, 0) rotate(${rot}deg)`;
            const ratio = Math.min(1, Math.abs(dx) / 96);
            cardEl.style.setProperty('--sp-smash', dx > 12 ? ratio.toFixed(2) : '0');
            cardEl.style.setProperty('--sp-pass', dx < -12 ? ratio.toFixed(2) : '0');
        });

        const release = (e) => {
            if (!dragging) return;
            dragging = false;
            try { cardEl.releasePointerCapture(e.pointerId); } catch (_) {}
            if (dx >= 92) {
                commitVote('smash', cardEl, card);
            } else if (dx <= -92) {
                commitVote('pass', cardEl, card);
            } else {
                cardEl.style.transition = 'transform 260ms var(--gl-ease)';
                cardEl.style.transform = 'translate3d(0, 0, 0) rotate(0deg)';
                cardEl.style.setProperty('--sp-smash', '0');
                cardEl.style.setProperty('--sp-pass', '0');
            }
        };

        cardEl.addEventListener('pointerup', release);
        cardEl.addEventListener('pointercancel', release);
    }

    function renderDeck() {
        const q = getQueue(currentMode);
        deckEl.innerHTML = '';

        if (!q.length) {
            deckEl.innerHTML = `
                <div class="gl2-card" style="height:100%;display:grid;place-items:center;text-align:center;">
                    <div class="gl2-stage__ph">
                        <i class="fa-solid fa-fire fa-spin"></i>
                        <strong>${isEn ? 'Loading characters…' : 'Caricamento personaggi…'}</strong>
                    </div>
                </div>
            `;
            return;
        }

        if (q[1]) {
            deckEl.appendChild(buildCardEl(q[1], false));
        }
        const front = buildCardEl(q[0], true);
        deckEl.appendChild(front);
        bindDrag(front, q[0]);
    }

    async function sendVote(card, decision) {
        try {
            const res = await fetch('/api/goonland/smashpass.php?action=vote', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    item_key: card.item_key,
                    mode: currentMode,
                    name: card.name || '',
                    series: card.series || '',
                    image: card.image || '',
                    decision,
                }),
            });
            const data = await res.json();
            if (commEl && data && data.ok && data.community && data.community.total_votes > 0) {
                const pct = data.community.smash_pct;
                const tot = data.community.total_votes;
                commEl.textContent = isEn
                    ? `${card.name}: ${pct}% of the community voted SMASH (${tot} votes)`
                    : `${card.name}: ${pct}% della community ha fatto SMASH (${tot} voti)`;
            }
            if ((stats.smash + stats.pass) % 3 === 1) {
                loadTop(currentMode);
            }
        } catch (_) {}
    }

    function commitVote(decision, cardEl, card) {
        if (isAnimating) return;
        const q = getQueue(currentMode);
        const activeCard = card || q[0];
        const el = cardEl || deckEl.querySelector('.gl2-sp-card--front');
        if (!activeCard || !el) return;

        isAnimating = true;
        const dir = decision === 'smash' ? 1 : -1;
        el.style.setProperty('--sp-smash', dir > 0 ? '1' : '0');
        el.style.setProperty('--sp-pass', dir < 0 ? '1' : '0');
        el.style.transition = 'transform 300ms cubic-bezier(0.16, 1, 0.3, 1), opacity 260ms ease';
        el.style.transform = `translate3d(${dir * 480}px, 28px, 0) rotate(${dir * 22}deg)`;
        el.style.opacity = '0';

        const backEl = deckEl.querySelector('.gl2-sp-card--back');
        if (backEl) {
            backEl.style.transform = 'scale(1) translateY(0)';
            backEl.style.opacity = '1';
        }

        q.shift();
        if (decision === 'smash') stats.smash++;
        else stats.pass++;

        undoStack.push({ mode: currentMode, card: activeCard, decision });
        if (undoStack.length > 15) undoStack.shift();
        updateStatsUI();
        sendVote(activeCard, decision);

        setTimeout(async () => {
            isAnimating = false;
            if (!q.length) {
                renderDeck();
                await refillMode(currentMode, 6);
            }
            renderDeck();
            if (q.length <= 3) {
                refillMode(currentMode, 6);
            }
        }, 260);
    }

    function undoLast() {
        if (isAnimating || !undoStack.length) return;
        const last = undoStack.pop();
        if (last.decision === 'smash' && stats.smash > 0) stats.smash--;
        if (last.decision === 'pass' && stats.pass > 0) stats.pass--;

        if (last.mode !== currentMode) {
            switchMode(last.mode, false);
        }
        getQueue(currentMode).unshift(last.card);
        updateStatsUI();
        renderDeck();
        if (commEl) commEl.textContent = isEn ? 'Undone last vote.' : 'Ultimo voto annullato.';
    }

    async function switchMode(mode, shouldLoadTop) {
        currentMode = mode;
        modeBar.querySelectorAll('.gl2-seg-btn').forEach((b) => {
            const on = b.dataset.spMode === mode;
            b.classList.toggle('is-active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        positionGlider(modeBar);
        if (commEl) commEl.textContent = '';

        const q = getQueue(mode);
        renderDeck();
        if (q.length < 3) {
            const added = await refillMode(mode, 6);
            if (!added.length && !q.length) {
                showToast(isEn ? 'Could not load characters right now.' : 'Impossibile caricare personaggi ora.', true);
            }
            if (currentMode === mode) renderDeck();
        }
        if (shouldLoadTop !== false) loadTop(mode);
    }

    modeBar.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-sp-mode]');
        if (!btn) return;
        const m = btn.dataset.spMode;
        if (m && m !== currentMode) switchMode(m, true);
    });

    passBtn?.addEventListener('click', () => commitVote('pass'));
    smashBtn?.addEventListener('click', () => commitVote('smash'));
    undoBtn?.addEventListener('click', undoLast);

    document.addEventListener('keydown', (e) => {
        if (e.target && /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName)) return;
        if (e.key === 'ArrowLeft') { e.preventDefault(); commitVote('pass'); }
        else if (e.key === 'ArrowRight') { e.preventDefault(); commitVote('smash'); }
        else if (e.key === 'z' || e.key === 'Z') { e.preventDefault(); undoLast(); }
    });

    if (typeof ResizeObserver !== 'undefined') {
        new ResizeObserver(() => positionGlider(modeBar)).observe(modeBar);
    }
    window.addEventListener('resize', () => positionGlider(modeBar));

    requestAnimationFrame(() => positionGlider(modeBar));
    updateStatsUI();
    switchMode(currentMode, true);
})();
