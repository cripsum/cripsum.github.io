(() => {
    'use strict';

    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

    const body = document.body;
    const LANG = (body.dataset.cdLang || 'it') === 'en' ? 'en' : 'it';
    const IS_EN = LANG === 'en';
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));

    const state = {
        mode: 'classic',
        isDaily: true,
        characters: [],
        game: null,
        stats: null,
        todayBoard: null,
        selectedChar: null,
        comboItems: [],
        comboIdx: -1,
        busy: false,
        nextResetTs: 0,
        lastAnimatedId: 0,
        audio: null,
    };

    const modeSeg = $('#cdModeSeg');
    const rhythmSeg = $('#cdRhythmSeg');
    const dayBadge = $('#cdDayBadge');
    const streakBadge = $('#cdStreakBadge');
    const timerWrap = $('#cdTimerWrap');
    const timerEl = $('#cdTimer');
    const zoomWrap = $('#cdZoomWrap');
    const zoomFrame = $('#cdZoomFrame');
    const zoomImg = $('#cdZoomImg');
    const zoomBadge = $('#cdZoomBadge');
    const zoomCaption = $('#cdZoomCaption');
    const inputArea = $('#cdInputArea');
    const comboBar = $('#cdComboBar');
    const searchInput = $('#cdSearchInput');
    const comboMenu = $('#cdComboMenu');
    const submitBtn = $('#cdSubmitBtn');
    const pipsEl = $('#cdPips');
    const hintsActions = $('#cdHintsActions');
    const hintsBox = $('#cdHintsBox');
    const resultEl = $('#cdResult');
    const boardCard = $('#cdBoardCard');
    const todayEl = $('#cdToday');
    const statsBtn = $('#cdStatsBtn');
    const statsModal = $('#cdStatsModal');
    const statsClose = $('#cdStatsClose');
    const statsBody = $('#cdStatsBody');
    const toastEl = $('#cdToast');

    /* ── Toast ─────────────────────────────────────────────────────────── */

    let toastTimer = null;
    const showToast = (msg, isErr = false) => {
        if (!toastEl) return;
        toastEl.textContent = msg;
        toastEl.classList.toggle('is-err', isErr);
        toastEl.classList.add('is-open');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => toastEl.classList.remove('is-open'), 2800);
    };

    /* ── Hero Avatar Cosmetics ─────────────────────────────────────────── */

    const hydrateMyCosm = () => {
        const pill = $('#cdMePill');
        const ava = $('#cdMeAva');
        const C = window.CripsumCosm;
        if (!pill || !ava || !C) return;
        try {
            const cosm = JSON.parse(pill.dataset.myCosm || 'null');
            if (cosm && cosm.f && cosm.f.t) {
                ava.classList.add('cosm-host');
                ava.style.setProperty('--s', '34px');
                ava.insertAdjacentHTML('beforeend', C.frame(cosm.f, C.lodFor(34)));
                C.observe(ava);
            }
        } catch { /* ignore */ }
    };

    /* ── Gliders ───────────────────────────────────────────────────────── */

    const moveGlider = (seg, instant = false) => {
        if (!seg) return;
        const glider = $('.cd-glider', seg);
        const active = $('.cd-seg-btn.is-active', seg);
        if (!glider || !active) return;
        if (instant) glider.style.transition = 'none';
        glider.style.opacity = '1';
        glider.style.transform = `translate3d(${active.offsetLeft}px, 0, 0)`;
        glider.style.width = `${active.offsetWidth}px`;
        if (instant) {
            glider.getBoundingClientRect();
            glider.style.transition = '';
        }
    };

    const syncSegs = (instant = false) => {
        $$('[data-cd-mode]', modeSeg).forEach((b) => {
            const on = b.dataset.cdMode === state.mode;
            b.classList.toggle('is-active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        $$('[data-cd-daily]', rhythmSeg).forEach((b) => {
            const on = (b.dataset.cdDaily === '1') === state.isDaily;
            b.classList.toggle('is-active', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        moveGlider(modeSeg, instant);
        moveGlider(rhythmSeg, instant);
    };

    /* ── Countdown Timer ───────────────────────────────────────────────── */

    const updateTimer = () => {
        if (!timerEl || !state.nextResetTs) return;
        const diff = Math.max(0, state.nextResetTs - Math.floor(Date.now() / 1000));
        const h = String(Math.floor(diff / 3600)).padStart(2, '0');
        const m = String(Math.floor((diff % 3600) / 60)).padStart(2, '0');
        const s = String(diff % 60).padStart(2, '0');
        timerEl.textContent = `${h}:${m}:${s}`;
    };
    setInterval(updateTimer, 1000);

    /* ── Audio Cleanup ─────────────────────────────────────────────────── */

    const stopAudio = () => {
        if (state.audio) {
            try { state.audio.pause(); } catch { /* ignore */ }
            state.audio = null;
        }
    };

    /* ── Custom Combobox (zero <select>/<datalist>) ────────────────────── */

    const closeCombo = () => {
        comboMenu.hidden = true;
        searchInput.setAttribute('aria-expanded', 'false');
        state.comboIdx = -1;
    };

    const highlightCombo = (idx) => {
        if (!state.comboItems.length) return;
        const len = state.comboItems.length;
        state.comboIdx = ((idx % len) + len) % len;
        $$('.cd-combo-opt', comboMenu).forEach((el, i) => {
            el.classList.toggle('is-focus', i === state.comboIdx);
            if (i === state.comboIdx) el.scrollIntoView({ block: 'nearest' });
        });
    };

    const highlightMatch = (text, q) => {
        if (!q) return esc(text);
        const low = text.toLowerCase();
        const idx = low.indexOf(q);
        if (idx === -1) return esc(text);
        return esc(text.slice(0, idx)) + '<mark>' + esc(text.slice(idx, idx + q.length)) + '</mark>' + esc(text.slice(idx + q.length));
    };

    const renderComboMenu = (queryRaw) => {
        const q = queryRaw.trim().toLowerCase();
        const guessed = new Set(state.game?.guessed_ids || []);
        const avail = state.characters.filter((c) => !guessed.has(c.id));

        let matches;
        if (!q) {
            matches = avail.slice(0, 14);
        } else {
            const starts = [];
            const contains = [];
            const metaHit = [];
            avail.forEach((c) => {
                const n = c.name.toLowerCase();
                if (n.startsWith(q)) starts.push(c);
                else if (n.includes(q)) contains.push(c);
                else if (c.category.toLowerCase().includes(q) || c.rarity_label.toLowerCase().includes(q)) metaHit.push(c);
            });
            matches = [...starts, ...contains, ...metaHit].slice(0, 18);
        }

        state.comboItems = matches;
        state.comboIdx = matches.length ? 0 : -1;

        if (!matches.length) {
            comboMenu.innerHTML = `<div class="cd-combo-empty">${IS_EN ? 'No matching characters left' : 'Nessun personaggio trovato'}</div>`;
        } else {
            comboMenu.innerHTML = matches.map((c, i) => `
                <button type="button" class="cd-combo-opt${i === 0 ? ' is-focus' : ''}" role="option" data-char-id="${c.id}">
                    <img src="${esc(c.img || '/img/default-avatar.png')}" alt="" loading="lazy">
                    <span class="cd-combo-opt__name">${highlightMatch(c.name, q)}</span>
                    <span class="cd-combo-opt__tags">
                        <span class="cd-r-dot" style="--rc:${esc(c.rarity_color)}"></span>
                        <span>${esc(c.rarity_label)}</span>
                        <span>· ${esc(c.category)}</span>
                    </span>
                </button>`).join('');

            $$('.cd-combo-opt', comboMenu).forEach((btn, i) => {
                btn.addEventListener('mouseenter', () => highlightCombo(i));
                btn.addEventListener('click', () => {
                    const picked = matches[i];
                    if (picked) {
                        selectAndSubmit(picked);
                    }
                });
            });
        }

        comboMenu.hidden = false;
        searchInput.setAttribute('aria-expanded', 'true');
    };

    const selectAndSubmit = (charObj) => {
        state.selectedChar = charObj;
        searchInput.value = charObj.name;
        submitBtn.disabled = false;
        closeCombo();
        submitGuess(charObj.id);
    };

    /* ── Render Stato Gioco ────────────────────────────────────────────── */

    const renderStatsBadges = () => {
        const st = state.stats;
        if (!st) return;
        const b = $('b', streakBadge);
        if (b) b.textContent = String(st.daily_streak || 0);
        const doneClassic = $('[data-done-mark="classic"]', modeSeg);
        const doneZoom = $('[data-done-mark="zoom"]', modeSeg);
        if (doneClassic) doneClassic.hidden = !st.today_done?.classic;
        if (doneZoom) doneZoom.hidden = !st.today_done?.zoom;
        requestAnimationFrame(() => moveGlider(modeSeg, true));
    };

    const renderPipsAndHints = (g) => {
        const max = g.max_guesses || 6;
        const guesses = g.guesses || [];
        const pips = [];
        for (let i = 0; i < max; i++) {
            const item = guesses[i];
            let cls = 'cd-pip';
            if (item) cls += item.is_target ? ' is-win' : ' is-wrong';
            pips.push(`<span class="${cls}"></span>`);
        }
        pipsEl.innerHTML = `${pips.join('')}<span class="cd-pips-txt">${guesses.length} / ${max}</span>`;

        const btns = [];
        if (g.status === 'playing') {
            if (g.hint_level < 1) {
                const left = Math.max(0, 3 - guesses.length);
                btns.push(`<button type="button" class="cd-hint-btn" data-hint-req="1"${g.can_hint_1 ? '' : ' disabled'}>
                    <i class="fa-solid fa-lightbulb"></i>
                    ${g.can_hint_1
                        ? (IS_EN ? 'Reveal trait hint' : 'Svela 1 tratto')
                        : (IS_EN ? `Trait hint in ${left}` : `Indizio tratto tra ${left}`)}
                </button>`);
            }
            if (g.hint_level < 2 && guesses.length >= 3) {
                const left = Math.max(0, 5 - guesses.length);
                btns.push(`<button type="button" class="cd-hint-btn" data-hint-req="2"${g.can_hint_2 ? '' : ' disabled'}>
                    <i class="fa-solid fa-font"></i>
                    ${g.can_hint_2
                        ? (IS_EN ? 'Reveal initials' : 'Svela iniziali')
                        : (IS_EN ? `Initials in ${left}` : `Iniziali tra ${left}`)}
                </button>`);
            }
        }
        hintsActions.innerHTML = btns.join('');
        $$('[data-hint-req]', hintsActions).forEach((b) => {
            b.addEventListener('click', () => requestHint(Number(b.dataset.hintReq)));
        });

        const h = g.hints || {};
        const chips = [];
        if (h.trait) {
            chips.push(`<span class="cd-hint-chip"><b>${IS_EN ? 'Trait:' : 'Tratto:'}</b> ${esc(h.trait)}</span>`);
        }
        if (h.initials) {
            chips.push(`<span class="cd-hint-chip"><b>${IS_EN ? 'Name:' : 'Nome:'}</b> <code>${esc(h.initials)}</code></span>`);
        }
        hintsBox.hidden = !chips.length;
        hintsBox.innerHTML = chips.join('');
    };

    const dirIcon = (dir) => {
        if (dir === 'up') return '<i class="fa-solid fa-arrow-up cd-tile__dir" aria-hidden="true"></i>';
        if (dir === 'down') return '<i class="fa-solid fa-arrow-down cd-tile__dir" aria-hidden="true"></i>';
        return '';
    };

    const statusIcon = (st, dir) => {
        if (st === 'exact') return '<i class="fa-solid fa-check" aria-hidden="true"></i>';
        if (dir) return dirIcon(dir);
        if (st === 'close') return '<i class="fa-solid fa-tilde" aria-hidden="true"></i>';
        return '<i class="fa-solid fa-xmark" aria-hidden="true"></i>';
    };

    const renderBoard = (g, animateCharId = 0) => {
        const guesses = g.guesses || [];
        if (!guesses.length) {
            boardCard.hidden = true;
            boardCard.innerHTML = '';
            return;
        }
        boardCard.hidden = false;

        if (g.mode === 'zoom') {
            boardCard.innerHTML = `
                <div class="cd-zoom-guesses">
                    ${guesses.slice().reverse().map((item) => `
                        <span class="cd-zchip${item.is_target ? ' is-win' : ''}">
                            <img src="${esc(item.img || '/img/default-avatar.png')}" alt="">
                            <span>${esc(item.name)}</span>
                            <i class="fa-solid ${item.is_target ? 'fa-check' : 'fa-xmark'}"></i>
                        </span>`).join('')}
                </div>`;
            return;
        }

        const headers = IS_EN
            ? ['Character', 'Rarity', 'Category', 'Role', 'Origin', 'Catalog']
            : ['Personaggio', 'Rarità', 'Categoria', 'Ruolo', 'Origine', 'Catalogo'];

        const rowsHtml = guesses.slice().reverse().map((item) => {
            const c = item.clues;
            const isNew = animateCharId > 0 && item.id === animateCharId;
            const cls = `cd-guess-row${isNew ? ' is-new' : ''}${item.is_target ? ' is-win' : ''}`;
            return `
                <div class="${cls}">
                    <div class="cd-char-cell">
                        <img src="${esc(item.img || '/img/default-avatar.png')}" alt="">
                        <strong>${esc(item.name)}</strong>
                    </div>
                    <div class="cd-tile cd-tile--${c.rarity.status}" style="--col:0">
                        <span class="cd-tile__k">${headers[1]}</span>
                        <span class="cd-tile__main">${statusIcon(c.rarity.status, c.rarity.dir)} ${esc(c.rarity.label)}</span>
                    </div>
                    <div class="cd-tile cd-tile--${c.category.status}" style="--col:1">
                        <span class="cd-tile__k">${headers[2]}</span>
                        <span class="cd-tile__main">${statusIcon(c.category.status, null)} ${esc(c.category.label)}</span>
                    </div>
                    <div class="cd-tile cd-tile--${c.role.status}" style="--col:2">
                        <span class="cd-tile__k">${headers[3]}</span>
                        <span class="cd-tile__main">${statusIcon(c.role.status, null)} ${esc(c.role.label)}</span>
                    </div>
                    <div class="cd-tile cd-tile--${c.origin.status}" style="--col:3">
                        <span class="cd-tile__k">${headers[4]}</span>
                        <span class="cd-tile__main">${statusIcon(c.origin.status, null)} ${esc(c.origin.label)}</span>
                        <span class="cd-tile__sub">${esc(c.origin.sub)}</span>
                    </div>
                    <div class="cd-tile cd-tile--${c.catalog_id.status}" style="--col:4">
                        <span class="cd-tile__k">${headers[5]}</span>
                        <span class="cd-tile__main">${statusIcon(c.catalog_id.status, c.catalog_id.dir)} ${esc(c.catalog_id.label)}</span>
                    </div>
                </div>`;
        }).join('');

        boardCard.innerHTML = `
            <div class="cd-grid-head">${headers.map((h) => `<span>${esc(h)}</span>`).join('')}</div>
            ${rowsHtml}`;
    };

    const renderResult = (g) => {
        if (g.status === 'playing' || !g.answer) {
            resultEl.hidden = true;
            resultEl.innerHTML = '';
            return;
        }
        const a = g.answer;
        const won = g.status === 'won';
        const tries = (g.guesses || []).length;
        const pure = won && g.hint_level === 0;
        const otherMode = g.mode === 'classic' ? 'zoom' : 'classic';
        const otherDone = state.stats?.today_done?.[otherMode];

        resultEl.hidden = false;
        resultEl.className = `cd-result ${won ? 'is-win' : 'is-loss'}`;
        resultEl.innerHTML = `
            <img class="cd-result__art" src="${esc(a.img || '/img/default-avatar.png')}" alt="${esc(a.name)}">
            <div class="cd-result__body">
                <div class="cd-result__kicker">
                    <i class="fa-solid ${won ? 'fa-circle-check' : 'fa-circle-xmark'}"></i>
                    <span>${won
                        ? (IS_EN ? `Solved in ${tries}/${g.max_guesses}!` : `Indovinato in ${tries}/${g.max_guesses}!`)
                        : (IS_EN ? 'Out of guesses — the character was:' : 'Tentativi finiti — il personaggio era:')}</span>
                </div>
                <h2>${esc(a.name)}</h2>
                <div class="cd-result__meta">
                    <span class="cd-tag"><span class="cd-r-dot" style="--rc:${esc(a.rarity_color)}"></span> ${esc(a.rarity_label)}</span>
                    <span class="cd-tag">${esc(a.category)}</span>
                    <span class="cd-tag">${esc(a.role)}</span>
                    <span class="cd-tag">#${Number(a.id)}</span>
                    ${g.godos_awarded > 0 ? `<span class="cd-tag cd-tag--godos"><img src="/img/godos.png" alt=""> +${Number(g.godos_awarded)} Godos</span>` : ''}
                    ${pure ? `<span class="cd-tag cd-tag--pure"><i class="fa-solid fa-sparkles"></i> ${IS_EN ? 'Pure (no hints)' : 'Puro (senza aiuti)'}</span>` : ''}
                </div>
                <div class="cd-result__actions">
                    <button type="button" class="cd-btn cd-btn--primary" id="cdCopyShare">
                        <i class="fa-solid fa-share-nodes"></i>
                        <span>${IS_EN ? 'Copy result' : 'Copia risultato'}</span>
                    </button>
                    <button type="button" class="cd-btn" id="cdGlobalShare">
                        <i class="fa-solid fa-comments"></i>
                        <span>${IS_EN ? 'Share in Global Chat' : 'Condividi in Chat Globale'}</span>
                    </button>
                    ${a.audio ? `<button type="button" class="cd-btn" id="cdPlayAudio" data-audio="${esc(a.audio)}"><i class="fa-solid fa-volume-high"></i> ${IS_EN ? 'Pull audio' : 'Audio pull'}</button>` : ''}
                    ${g.is_daily && !otherDone
                        ? `<button type="button" class="cd-btn" id="cdTryOther"><i class="fa-solid ${otherMode === 'zoom' ? 'fa-magnifying-glass-plus' : 'fa-table-cells'}"></i> ${otherMode === 'zoom' ? (IS_EN ? 'Play today’s Zoom' : 'Prova lo Zoom di oggi') : (IS_EN ? 'Play today’s Classic' : 'Prova il Classico di oggi')}</button>`
                        : ''}
                    ${!g.is_daily
                        ? `<button type="button" class="cd-btn cd-btn--primary" id="cdNewInf"><i class="fa-solid fa-rotate-right"></i> ${IS_EN ? 'Next character' : 'Prossimo personaggio'}</button>`
                        : `<button type="button" class="cd-btn" id="cdGoInf"><i class="fa-solid fa-infinity"></i> ${IS_EN ? 'Play Infinite' : 'Gioca Infinito'}</button>`}
                </div>
            </div>`;

        $('#cdCopyShare', resultEl)?.addEventListener('click', async (ev) => {
            const btn = ev.currentTarget;
            try {
                await navigator.clipboard.writeText(g.share_text);
                btn.classList.add('is-done');
                btn.innerHTML = `<i class="fa-solid fa-check"></i><span>${IS_EN ? 'Copied!' : 'Copiato!'}</span>`;
                showToast(IS_EN ? 'Result copied to clipboard!' : 'Risultato copiato negli appunti!');
            } catch {
                showToast(IS_EN ? 'Copy failed' : 'Copia non riuscita', true);
            }
        });

        $('#cdGlobalShare', resultEl)?.addEventListener('click', async (ev) => {
            const btn = ev.currentTarget;
            btn.disabled = true;
            try {
                const res = await fetch('/api/cripsumdle/share.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ mode: state.mode, daily: state.isDaily, lang: LANG }),
                });
                const d = await res.json();
                if (!res.ok || !d.ok) throw new Error(d.error || 'Error');
                btn.classList.add('is-done');
                btn.innerHTML = `<i class="fa-solid fa-check"></i><span>${IS_EN ? 'Shared!' : 'Condiviso!'}</span>`;
                showToast(d.message || (IS_EN ? 'Shared in Global Chat!' : 'Condiviso in Chat Globale!'));
            } catch (err) {
                btn.disabled = false;
                showToast(err.message, true);
            }
        });

        $('#cdPlayAudio', resultEl)?.addEventListener('click', (ev) => {
            const btn = ev.currentTarget;
            if (state.audio && !state.audio.paused) {
                stopAudio();
                btn.innerHTML = `<i class="fa-solid fa-volume-high"></i> ${IS_EN ? 'Pull audio' : 'Audio pull'}`;
                return;
            }
            stopAudio();
            const aEl = new Audio(btn.dataset.audio);
            aEl.volume = 0.7;
            state.audio = aEl;
            btn.innerHTML = `<i class="fa-solid fa-stop"></i> Stop`;
            aEl.addEventListener('ended', () => {
                btn.innerHTML = `<i class="fa-solid fa-volume-high"></i> ${IS_EN ? 'Pull audio' : 'Audio pull'}`;
            });
            aEl.play().catch(() => showToast(IS_EN ? 'Audio unavailable' : 'Audio non disponibile', true));
        });

        $('#cdTryOther', resultEl)?.addEventListener('click', () => {
            state.mode = otherMode;
            loadState(false);
        });

        $('#cdNewInf', resultEl)?.addEventListener('click', () => loadState(true));
        $('#cdGoInf', resultEl)?.addEventListener('click', () => {
            state.isDaily = false;
            loadState(false);
        });
    };

    const renderTodayBoard = () => {
        const tb = state.todayBoard;
        if (!state.isDaily || !tb || !tb.rows || !tb.rows.length) {
            todayEl.hidden = true;
            todayEl.innerHTML = '';
            return;
        }
        todayEl.hidden = false;
        const C = window.CripsumCosm;
        todayEl.innerHTML = `
            <div class="cd-today__head">
                <h3>${IS_EN ? `Solved today (${tb.count})` : `Chi l'ha risolto oggi (${tb.count})`}</h3>
                <a href="/${LANG}/classifica?tab=minigames&sub=cripsumdle">
                    <span>${IS_EN ? 'Full leaderboard' : 'Classifica completa'}</span>
                    <i class="fa-solid fa-arrow-right"></i>
                </a>
            </div>
            <div class="cd-today__list">
                ${tb.rows.map((r) => {
                    const hasF = Boolean(C && r.cosm?.f?.t);
                    const frameHtml = hasF ? C.frame(r.cosm.f, C.lodFor(36)) : '';
                    const nameHtml = C && r.cosm?.n?.t ? C.name(r.username, r.cosm.n, { lite: true }) : `<span class="cosm-n">${esc(r.username)}</span>`;
                    const badgesHtml = C && r.cosm?.b ? C.badges(r.cosm.b, LANG) : '';
                    return `
                        <a class="cd-today__row" href="/u/${encodeURIComponent(r.username)}">
                            <span class="cd-today__pos">#${Number(r.position)}</span>
                            <span class="cd-today__ava${hasF ? ' cosm-host' : ''}" style="--s:36px">
                                <img src="${esc(r.avatar)}" alt="${esc(r.username)}" loading="lazy">
                                ${frameHtml}
                            </span>
                            <span class="cd-today__who">${nameHtml}${badgesHtml}</span>
                            <span class="cd-today__tries">${Number(r.tries)}/6${r.pure ? ' · ★' : ''}</span>
                        </a>`;
                }).join('')}
            </div>`;
        if (C?.observe) C.observe(todayEl);
    };

    const renderAll = (animateCharId = 0) => {
        const g = state.game;
        if (!g) return;

        syncSegs(false);
        renderStatsBadges();

        if (g.is_daily && g.day_number) {
            dayBadge.hidden = false;
            dayBadge.textContent = `#${g.day_number}`;
            timerWrap.hidden = false;
            state.nextResetTs = g.next_reset_ts || 0;
            updateTimer();
        } else {
            dayBadge.hidden = true;
            timerWrap.hidden = true;
        }

        // Modalità Zoom
        if (g.mode === 'zoom' && g.zoom_url) {
            zoomWrap.hidden = false;
            zoomFrame.classList.add('is-updating');
            zoomImg.onload = () => zoomFrame.classList.remove('is-updating');
            zoomImg.src = g.zoom_url;
            zoomBadge.textContent = g.status === 'playing' ? `Zoom ${g.zoom_pct}%` : '100%';
            zoomCaption.textContent = g.status === 'playing'
                ? (IS_EN ? 'Each wrong guess zooms out slightly more.' : 'Ogni tentativo sbagliato allarga lo zoom.')
                : (IS_EN ? 'Full image revealed.' : 'Immagine completa svelata.');
        } else {
            zoomWrap.hidden = true;
        }

        const finished = g.status !== 'playing';
        inputArea.hidden = finished;
        if (!finished) {
            searchInput.value = '';
            state.selectedChar = null;
            submitBtn.disabled = true;
            closeCombo();
        }

        renderPipsAndHints(g);
        renderResult(g);
        renderBoard(g, animateCharId);
        renderTodayBoard();
    };

    /* ── API Calls ─────────────────────────────────────────────────────── */

    const loadState = async (forceNew = false) => {
        stopAudio();
        syncSegs(false);
        const needChars = state.characters.length === 0 ? '1' : '0';
        const params = new URLSearchParams({
            mode: state.mode,
            daily: state.isDaily ? '1' : '0',
            new: forceNew ? '1' : '0',
            chars: needChars,
            lang: LANG,
        });
        try {
            const res = await fetch(`/api/cripsumdle/state.php?${params}`, { credentials: 'same-origin' });
            const data = await res.json();
            if (!res.ok || !data.ok) throw new Error(data.error || 'Error');
            if (Array.isArray(data.characters)) state.characters = data.characters;
            state.game = data.game;
            state.stats = data.stats;
            state.todayBoard = data.today_board;
            renderAll(0);
        } catch (err) {
            showToast(err.message, true);
        }
    };

    const submitGuess = async (charId) => {
        if (state.busy || !charId) return;
        state.busy = true;
        submitBtn.disabled = true;
        try {
            const res = await fetch('/api/cripsumdle/guess.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    mode: state.mode,
                    daily: state.isDaily,
                    character_id: charId,
                    lang: LANG,
                }),
            });
            const data = await res.json();
            if (!res.ok || !data.ok) {
                comboBar.classList.remove('is-shake');
                void comboBar.offsetWidth;
                comboBar.classList.add('is-shake');
                showToast(data.error || 'Error', true);
                return;
            }
            state.game = data.game;
            state.stats = data.stats;
            state.todayBoard = data.today_board;
            renderAll(charId);

            if (Array.isArray(data.unlocked_achievements) && data.unlocked_achievements.length) {
                const a = data.unlocked_achievements[0];
                const nm = IS_EN ? (a.nome_en || a.nome) : (a.nome || a.nome_en);
                if (nm) showToast(`🏆 ${IS_EN ? 'Achievement unlocked:' : 'Achievement sbloccato:'} ${nm}`);
            }
        } catch (err) {
            showToast(err.message, true);
        } finally {
            state.busy = false;
        }
    };

    const requestHint = async (level) => {
        try {
            const res = await fetch('/api/cripsumdle/hint.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ mode: state.mode, daily: state.isDaily, level, lang: LANG }),
            });
            const data = await res.json();
            if (!res.ok || !data.ok) throw new Error(data.error || 'Error');
            state.game = data.game;
            renderPipsAndHints(state.game);
        } catch (err) {
            showToast(err.message, true);
        }
    };

    /* ── Stats Modal ───────────────────────────────────────────────────── */

    const openStatsModal = () => {
        const st = state.stats || { played: 0, won: 0, win_rate: 0, daily_streak: 0, best_daily_streak: 0, distribution: {} };
        const dist = st.distribution || {};
        const maxVal = Math.max(1, ...[1, 2, 3, 4, 5, 6].map((k) => Number(dist[k] || 0)));

        statsBody.innerHTML = `
            <div class="cd-stat-grid">
                <div class="cd-stat-box"><strong>${Number(st.played || 0)}</strong><span>${IS_EN ? 'Played' : 'Giocate'}</span></div>
                <div class="cd-stat-box"><strong>${Number(st.win_rate || 0)}%</strong><span>${IS_EN ? 'Win rate' : 'Vittorie'}</span></div>
                <div class="cd-stat-box"><strong>${Number(st.daily_streak || 0)}</strong><span>${IS_EN ? 'Daily streak' : 'Serie attiva'}</span></div>
                <div class="cd-stat-box"><strong>${Number(st.best_daily_streak || 0)}</strong><span>${IS_EN ? 'Best streak' : 'Record serie'}</span></div>
            </div>
            <p class="cd-dist-title">${IS_EN ? 'Guess distribution' : 'Distribuzione tentativi'}</p>
            <div class="cd-dist">
                ${[1, 2, 3, 4, 5, 6].map((n) => {
                    const c = Number(dist[n] || 0);
                    const pct = c > 0 ? Math.max(8, Math.round((c / maxVal) * 100)) : 0;
                    return `
                        <div class="cd-dist-row">
                            <span>${n}</span>
                            <div class="cd-dist-track"><div class="cd-dist-fill" style="width:${pct}%"></div></div>
                            <span>${c}</span>
                        </div>`;
                }).join('')}
            </div>`;

        statsModal.hidden = false;
        requestAnimationFrame(() => statsModal.classList.add('is-open'));
    };

    const closeStatsModal = () => {
        statsModal.classList.remove('is-open');
        setTimeout(() => {
            if (!statsModal.classList.contains('is-open')) statsModal.hidden = true;
        }, 200);
    };

    /* ── Events ────────────────────────────────────────────────────────── */

    const bindEvents = () => {
        $$('[data-cd-mode]', modeSeg).forEach((b) => {
            b.addEventListener('click', () => {
                if (state.mode === b.dataset.cdMode) return;
                state.mode = b.dataset.cdMode;
                loadState(false);
            });
        });

        $$('[data-cd-daily]', rhythmSeg).forEach((b) => {
            b.addEventListener('click', () => {
                const nextDaily = b.dataset.cdDaily === '1';
                if (state.isDaily === nextDaily) return;
                state.isDaily = nextDaily;
                loadState(false);
            });
        });

        searchInput.addEventListener('focus', () => renderComboMenu(searchInput.value));
        searchInput.addEventListener('input', () => {
            state.selectedChar = null;
            submitBtn.disabled = true;
            renderComboMenu(searchInput.value);
        });
        searchInput.addEventListener('keydown', (ev) => {
            if (ev.key === 'ArrowDown') {
                ev.preventDefault();
                if (comboMenu.hidden) renderComboMenu(searchInput.value);
                else highlightCombo(state.comboIdx + 1);
            } else if (ev.key === 'ArrowUp') {
                ev.preventDefault();
                if (!comboMenu.hidden) highlightCombo(state.comboIdx - 1);
            } else if (ev.key === 'Enter') {
                ev.preventDefault();
                if (!comboMenu.hidden && state.comboItems[state.comboIdx]) {
                    selectAndSubmit(state.comboItems[state.comboIdx]);
                } else if (state.comboItems.length === 1) {
                    selectAndSubmit(state.comboItems[0]);
                }
            } else if (ev.key === 'Escape') {
                closeCombo();
            }
        });

        submitBtn.addEventListener('click', () => {
            if (state.selectedChar) submitGuess(state.selectedChar.id);
            else if (state.comboItems[state.comboIdx]) selectAndSubmit(state.comboItems[state.comboIdx]);
        });

        document.addEventListener('click', (ev) => {
            if (!ev.target.closest('#cdCombo')) closeCombo();
        });

        document.addEventListener('keydown', (ev) => {
            if (ev.key === '/' && !ev.ctrlKey && !ev.metaKey && !ev.altKey
                && !['INPUT', 'TEXTAREA'].includes(document.activeElement?.tagName || '')
                && !inputArea.hidden) {
                ev.preventDefault();
                searchInput.focus();
            } else if (ev.key === 'Escape' && statsModal.classList.contains('is-open')) {
                closeStatsModal();
            }
        });

        statsBtn?.addEventListener('click', openStatsModal);
        statsClose?.addEventListener('click', closeStatsModal);
        statsModal?.addEventListener('click', (ev) => {
            if (ev.target === statsModal) closeStatsModal();
        });

        const ro = new ResizeObserver(() => {
            moveGlider(modeSeg, true);
            moveGlider(rhythmSeg, true);
        });
        if (modeSeg) ro.observe(modeSeg);
        if (rhythmSeg) ro.observe(rhythmSeg);

        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(() => {
                moveGlider(modeSeg, true);
                moveGlider(rhythmSeg, true);
            }).catch(() => {});
        }
    };

    const init = () => {
        hydrateMyCosm();
        bindEvents();
        syncSegs(true);
        loadState(false);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
