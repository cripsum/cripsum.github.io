/**
 * Cripsum™ — GoonLand 2.0: Waifu Arena JS
 * Torneo 1v1 a eliminazione diretta (8 / 16 / 32 / 64 / 128 sfidanti),
 * preload progressivo (6 match avanti per prestazioni fluide anche a 128!),
 * scorciatoie tastiera (←/→ o 1/2), podio Top 4, share Chat Globale e classifica Community.
 */
(function () {
    'use strict';

    const lang = document.body.dataset.glLang === 'en' ? 'en' : 'it';
    const isEn = lang === 'en';

    const $ = (id) => document.getElementById(id);
    const poolSeg = $('glArenaPool');
    const sizeSeg = $('glArenaSize');
    const startBtn = $('glArenaStart');
    const stageEl = $('glArenaStage');
    const topEl = $('glArenaTop');
    const toastEl = $('glToast');

    if (!poolSeg || !sizeSeg || !stageEl) return;

    let currentPool = poolSeg.querySelector('.gl2-seg-btn.is-active')?.dataset.arenaPool || 'waifu_sfw';
    let currentSize = Number(sizeSeg.querySelector('.gl2-seg-btn.is-active')?.dataset.arenaSize || 16);

    let bracketSize = 16;
    let currentRound = [];
    let nextRound = [];
    let pairIndex = 0;
    let matchesLog = [];
    let runnerUp = null;
    let semifinalists = [];
    let isLocked = false;
    let finished = false;
    let toastTimer = null;
    const preloadedUrls = new Set();

    function showToast(msg, isErr) {
        if (!toastEl) return;
        toastEl.textContent = msg;
        toastEl.classList.toggle('is-err', !!isErr);
        toastEl.classList.add('is-open');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => toastEl.classList.remove('is-open'), 2600);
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

    function roundLabel(remaining) {
        if (remaining <= 2) return isEn ? 'Grand Final' : 'Finale';
        if (remaining === 4) return isEn ? 'Semifinals' : 'Semifinali';
        if (remaining === 8) return isEn ? 'Quarterfinals' : 'Quarti di finale';
        if (remaining === 16) return isEn ? 'Round of 16' : 'Ottavi di finale';
        if (remaining === 32) return isEn ? 'Round of 32' : 'Sedicesimi di finale';
        if (remaining === 64) return isEn ? 'Round of 64' : 'Trentaduesimi di finale';
        return isEn ? `Round of ${remaining}` : `Sessantaquattresimi (${remaining})`;
    }

    function preloadUpcoming() {
        // Pre-carica i prossimi 6 scontri (12 immagini) senza intasare la rete nei tornei da 128
        const start = pairIndex * 2;
        const slice = currentRound.slice(start, start + 12);
        for (const c of slice) {
            if (c && c.image && !preloadedUrls.has(c.image)) {
                preloadedUrls.add(c.image);
                const im = new Image();
                im.referrerPolicy = 'no-referrer';
                im.decoding = 'async';
                im.src = c.image;
            }
        }
    }

    function renderTop(rows) {
        if (!topEl) return;
        if (!Array.isArray(rows) || !rows.length) {
            topEl.innerHTML = `<div style="color:var(--gl-text-3);font-size:.85rem;">${isEn ? 'Complete a bracket to crown the first community champion!' : 'Completa un torneo per incoronare il primo campione della community!'}</div>`;
            return;
        }
        topEl.innerHTML = rows.slice(0, 8).map((r, i) => `
            <div class="gl2-arena-top-item">
                <span class="gl2-rank-pos" style="min-width:1.4rem;">#${i + 1}</span>
                <img src="${esc(r.image)}" alt="" loading="lazy" referrerpolicy="no-referrer">
                <div>
                    <strong>${esc(r.name)}</strong>
                    <small>${r.tournaments_won} 🏆 · ${r.wins}W (${r.win_rate}%)</small>
                </div>
            </div>
        `).join('');
    }

    function renderMatch() {
        const a = currentRound[pairIndex * 2];
        const b = currentRound[pairIndex * 2 + 1];
        if (!a || !b) return;

        preloadUpcoming();

        const totalPairs = currentRound.length / 2;
        const totalMatches = bracketSize - 1;
        const doneMatches = matchesLog.length;
        const pct = Math.min(100, Math.round((doneMatches / Math.max(1, totalMatches)) * 100));

        stageEl.innerHTML = `
            <div class="gl2-card" style="display:grid;gap:1rem;">
                <div class="gl2-arena-match-head">
                    <span class="gl2-arena-round"><i class="fa-solid fa-trophy" style="color:var(--gl-pink-hi);margin-right:7px;"></i>${esc(roundLabel(currentRound.length))}</span>
                    <span class="gl2-stat-chip">${isEn ? 'Match' : 'Scontro'} <b>${pairIndex + 1} / ${totalPairs}</b> · ${doneMatches}/${totalMatches}</span>
                </div>
                <div class="gl2-progress"><i style="width:${pct}%"></i></div>
                <div class="gl2-arena-duel">
                    <button type="button" class="gl2-fighter" data-side="0">
                        <div class="gl2-fighter__img">
                            <img src="${esc(a.image)}" alt="${esc(a.name)}" draggable="false" referrerpolicy="no-referrer">
                        </div>
                        <div class="gl2-fighter__info">
                            <strong>${esc(a.name)}</strong>
                            <small>${esc(a.series || a.provider || '')}</small>
                        </div>
                    </button>

                    <div class="gl2-vs-pill" aria-hidden="true">VS</div>

                    <button type="button" class="gl2-fighter" data-side="1">
                        <div class="gl2-fighter__img">
                            <img src="${esc(b.image)}" alt="${esc(b.name)}" draggable="false" referrerpolicy="no-referrer">
                        </div>
                        <div class="gl2-fighter__info">
                            <strong>${esc(b.name)}</strong>
                            <small>${esc(b.series || b.provider || '')}</small>
                        </div>
                    </button>
                </div>
                <div style="text-align:center;font-size:.78rem;color:var(--gl-text-3);">
                    ${isEn ? 'Click a card or press ← / → to pick your winner' : 'Clicca una card o premi ← / → per scegliere il vincitore'}
                </div>
            </div>
        `;

        stageEl.querySelectorAll('.gl2-fighter').forEach((btn) => {
            btn.addEventListener('click', () => pickWinner(Number(btn.dataset.side)));
        });
    }

    function pickWinner(side) {
        if (isLocked || finished) return;
        const a = currentRound[pairIndex * 2];
        const b = currentRound[pairIndex * 2 + 1];
        if (!a || !b) return;

        isLocked = true;
        const winner = side === 0 ? a : b;
        const loser = side === 0 ? b : a;

        const btns = stageEl.querySelectorAll('.gl2-fighter');
        btns.forEach((el) => {
            const s = Number(el.dataset.side);
            el.classList.toggle('is-picked', s === side);
            el.classList.toggle('is-eliminated', s !== side);
        });

        matchesLog.push({
            winner: { item_key: winner.item_key, name: winner.name, series: winner.series || '', image: winner.image },
            loser: { item_key: loser.item_key, name: loser.name, series: loser.series || '', image: loser.image },
        });
        nextRound.push(winner);

        if (currentRound.length === 4) {
            semifinalists.push(loser);
        } else if (currentRound.length === 2) {
            runnerUp = loser;
        }

        setTimeout(() => {
            pairIndex++;
            if (pairIndex * 2 >= currentRound.length) {
                if (nextRound.length === 1) {
                    isLocked = false;
                    finished = true;
                    crownChampion(nextRound[0]);
                    return;
                }
                currentRound = nextRound;
                nextRound = [];
                pairIndex = 0;
            }
            isLocked = false;
            renderMatch();
        }, 250);
    }

    async function crownChampion(champ) {
        const roundsWon = Math.round(Math.log2(bracketSize));
        const semiChips = semifinalists.map((sf) => `<span class="gl2-stat-chip">3°/4°: <b>${esc(sf.name)}</b></span>`).join('');

        stageEl.innerHTML = `
            <div class="gl2-arena-champ">
                <div class="gl2-arena-champ__img">
                    <img src="${esc(champ.image)}" alt="${esc(champ.name)}" referrerpolicy="no-referrer">
                </div>
                <div>
                    <h2 style="margin:0 0 .25rem;font-size:clamp(1.65rem,3.4vw,2.25rem);font-weight:700;">
                        <i class="fa-solid fa-crown" style="color:var(--gl-gold);margin-right:8px;"></i>${esc(champ.name)}
                    </h2>
                    ${champ.series ? `<p style="margin:0;color:var(--gl-text-2);font-size:.95rem;">${esc(champ.series)}</p>` : ''}

                    <div class="gl2-home-stats" style="margin-top:.95rem;">
                        <span class="gl2-stat-chip"><i class="fa-solid fa-trophy"></i> <b>${roundsWon}W - 0L</b> (${bracketSize} ${isEn ? 'bracket' : 'sfidanti'})</span>
                        ${runnerUp ? `<span class="gl2-stat-chip"><i class="fa-solid fa-medal"></i> 2°: <b>${esc(runnerUp.name)}</b></span>` : ''}
                        ${semiChips}
                    </div>

                    <div class="gl2-actions" style="margin-top:1.25rem;">
                        <button type="button" class="gl2-btn gl2-btn--pink" id="glArenaAgain">
                            <i class="fa-solid fa-rotate-right"></i> ${isEn ? 'New Bracket' : 'Nuovo Torneo'}
                        </button>
                        <button type="button" class="gl2-btn" id="glArenaShareChat">
                            <i class="fa-solid fa-comments"></i> ${isEn ? 'Share in Chat' : 'Condividi in Chat'}
                        </button>
                        <button type="button" class="gl2-btn gl2-btn--sm" id="glArenaCopy">
                            <i class="fa-regular fa-copy"></i> ${isEn ? 'Copy podium' : 'Copia podio'}
                        </button>
                    </div>
                </div>
            </div>
        `;

        $('glArenaAgain')?.addEventListener('click', startBracket);

        $('glArenaCopy')?.addEventListener('click', async () => {
            const text = isEn
                ? `🏆 GoonLand Waifu Arena (${bracketSize}-bracket)\n1st: ${champ.name}${champ.series ? ` (${champ.series})` : ''}${runnerUp ? `\n2nd: ${runnerUp.name}` : ''}`
                : `🏆 GoonLand Waifu Arena (torneo da ${bracketSize})\n1°: ${champ.name}${champ.series ? ` (${champ.series})` : ''}${runnerUp ? `\n2°: ${runnerUp.name}` : ''}`;
            try {
                await navigator.clipboard.writeText(text);
                showToast(isEn ? 'Podium copied!' : 'Podio copiato!');
            } catch (_) {
                showToast(isEn ? 'Copy failed.' : 'Impossibile copiare.', true);
            }
        });

        $('glArenaShareChat')?.addEventListener('click', async (e) => {
            const btn = e.currentTarget;
            btn.disabled = true;
            try {
                const res = await fetch('/api/goonland/arena.php?action=share', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        pool: currentPool,
                        size: bracketSize,
                        winner_name: champ.name,
                        winner_series: champ.series || '',
                        lang,
                    }),
                });
                const data = await res.json();
                if (!res.ok || !data.ok) throw new Error(data.error || 'Error');
                btn.classList.add('is-done');
                showToast(data.message || (isEn ? 'Shared!' : 'Condiviso!'));
            } catch (err) {
                btn.disabled = false;
                showToast(err.message || 'Error', true);
            }
        });

        try {
            const res = await fetch('/api/goonland/arena.php?action=finish', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    pool: currentPool,
                    size: bracketSize,
                    winner: { item_key: champ.item_key, name: champ.name, series: champ.series || '', image: champ.image },
                    matches: matchesLog,
                }),
            });
            const data = await res.json();
            if (data && data.ok && Array.isArray(data.top)) {
                renderTop(data.top);
            }
        } catch (_) {}
    }

    async function startBracket() {
        isLocked = false;
        finished = false;
        matchesLog = [];
        nextRound = [];
        pairIndex = 0;
        runnerUp = null;
        semifinalists = [];
        preloadedUrls.clear();

        stageEl.innerHTML = `
            <div class="gl2-card">
                <div class="gl2-stage__ph" style="min-height:320px;">
                    <i class="fa-solid fa-trophy fa-spin"></i>
                    <strong>${isEn ? `Drafting ${currentSize}-contestant bracket…` : `Preparazione torneo da ${currentSize} sfidanti…`}</strong>
                </div>
            </div>
        `;

        try {
            const res = await fetch(`/api/goonland/arena.php?action=bracket&pool=${encodeURIComponent(currentPool)}&size=${currentSize}&lang=${lang}`, {
                credentials: 'same-origin',
                cache: 'no-store',
            });
            const data = await res.json();
            if (!res.ok || !data.ok || !Array.isArray(data.contestants) || data.contestants.length < 4) {
                throw new Error(data.error || (isEn ? 'Could not build bracket.' : 'Impossibile creare il torneo.'));
            }
            bracketSize = data.size || data.contestants.length;
            currentRound = data.contestants;
            if (Array.isArray(data.top)) renderTop(data.top);
            if (data.requested_size && bracketSize < data.requested_size) {
                showToast(isEn ? `Loaded ${bracketSize} available contestants.` : `Caricati ${bracketSize} sfidanti disponibili.`);
            }

            renderMatch();
        } catch (err) {
            stageEl.innerHTML = `
                <div class="gl2-card">
                    <div class="gl2-stage__ph" style="min-height:240px;">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        <strong>${esc(err.message)}</strong>
                        <button type="button" class="gl2-btn gl2-btn--pink" id="glArenaRetry">${isEn ? 'Retry' : 'Riprova'}</button>
                    </div>
                </div>
            `;
            $('glArenaRetry')?.addEventListener('click', startBracket);
        }
    }

    poolSeg.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-arena-pool]');
        if (!btn) return;
        const p = btn.dataset.arenaPool;
        if (!p || p === currentPool) return;
        currentPool = p;
        poolSeg.querySelectorAll('.gl2-seg-btn').forEach((b) => {
            const on = b === btn;
            b.classList.toggle('is-active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        positionGlider(poolSeg);
        startBracket();
    });

    sizeSeg.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-arena-size]');
        if (!btn) return;
        const s = Number(btn.dataset.arenaSize);
        if (!s || s === currentSize) return;
        currentSize = s;
        sizeSeg.querySelectorAll('.gl2-seg-btn').forEach((b) => b.classList.toggle('is-active', b === btn));
        positionGlider(sizeSeg);
        startBracket();
    });

    startBtn?.addEventListener('click', startBracket);

    document.addEventListener('keydown', (e) => {
        if (finished || isLocked) return;
        if (e.target && /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName)) return;
        if (e.key === 'ArrowLeft' || e.key === '1') { e.preventDefault(); pickWinner(0); }
        else if (e.key === 'ArrowRight' || e.key === '2') { e.preventDefault(); pickWinner(1); }
    });

    if (typeof ResizeObserver !== 'undefined') {
        const ro = new ResizeObserver(() => {
            positionGlider(poolSeg);
            positionGlider(sizeSeg);
        });
        ro.observe(poolSeg);
        ro.observe(sizeSeg);
    }
    window.addEventListener('resize', () => {
        positionGlider(poolSeg);
        positionGlider(sizeSeg);
    });

    requestAnimationFrame(() => {
        positionGlider(poolSeg);
        positionGlider(sizeSeg);
    });

    startBracket();
})();
