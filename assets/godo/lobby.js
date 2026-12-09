/* GODO! — la lobby (includes/godo/pages/lobby.php).
 *
 * Partita veloce e codice stanza portano al tavolo; «Crea una stanza» ha i
 * preset, le regole della casa (cambiando una regola il preset diventa
 * «Personalizzata», come sul server: includes/godo/rules.php
 * godo_rules_preset) e le carte Caos una per una, 0/1/2 copie. La lista
 * delle stanze si aggiorna leggendo il timbro «gl» (api/godo/rt.php?l=1,
 * zero database): solo quando cambia si chiede api/godo/hub.php.
 */
(function () {
    'use strict';
    const G = window.GODO;
    const { C, t, esc } = G;
    const D = JSON.parse(document.getElementById('gdp-data').textContent || 'null');
    if (!D) return;
    const $ = (s, r = document) => r.querySelector(s);
    const L = C.labels;
    const go = (roomId) => { location.href = C.urls.table + '?r=' + roomId; };
    const seg = G.seg;

    async function run(btn, fn) {
        if (btn) btn.disabled = true;
        try {
            await fn();
        } catch (e) {
            G.toast(e.message, true);
            if (btn) btn.disabled = false;
        }
    }

    // ── Entrare ──────────────────────────────────────────────────────────
    async function joinCode(code, btn) {
        await run(btn, async () => {
            const res = await G.api('room', { action: 'join', code: String(code || '').trim() });
            go(res.room);
        });
    }
    if (D.code) joinCode(D.code);

    let quickMode = '';
    function renderQuickMode() {
        const box = $('#gdp-quick-mode');
        box.innerHTML = [['', t('any_mode')], ['classic', L.mode.classic], ['ruthless', L.mode.ruthless]]
            .map(([v, label]) => `<button type="button" role="radio" aria-checked="${v === quickMode}" class="${v === quickMode ? 'gdp-on' : ''}" data-v="${v}">${esc(label)}</button>`).join('');
    }
    $('#gdp-quick-mode').addEventListener('click', (e) => {
        const b = e.target.closest('button[data-v]');
        if (!b) return;
        quickMode = b.dataset.v;
        renderQuickMode();
    });
    renderQuickMode();
    $('#gdp-quick').addEventListener('click', (e) => run(e.currentTarget, async () => {
        const res = await G.api('room', { action: 'quick', mode: quickMode });
        go(res.room);
    }));
    $('#gdp-code').addEventListener('submit', (e) => {
        e.preventDefault();
        const v = $('#gdp-code-in').value;
        if (v.trim()) joinCode(v, e.submitter || null);
    });

    // ── La stanza in cui sei ─────────────────────────────────────────────
    function renderMine() {
        const box = $('#gdp-mine');
        if (!D.room) {
            box.hidden = true;
            box.innerHTML = '';
            return;
        }
        box.hidden = false;
        box.innerHTML = `<div class="gdp-mine"><div><span class="gdp-lab">${esc(t('your_room'))}</span>
            <strong class="gdp-mine-code">${esc(D.room.code)}</strong><span class="gdp-pill">${esc(D.room.status === 'playing' ? t('in_game') : t('waiting'))}</span></div>
            <div class="gdp-mine-act"><button type="button" class="gdp-btn gdp-btn-sm" data-leave>${esc(t('leave'))}</button>
            <a class="gdp-btn gdp-btn-sm gdp-btn-w" href="${esc(C.urls.table + '?r=' + D.room.id)}">${esc(t('back_table'))}</a></div></div>`;
        box.querySelector('[data-leave]').addEventListener('click', (e) => run(e.currentTarget, async () => {
            await G.api('room', { action: 'leave', r: D.room.id });
            D.room = null;
            renderMine();
            refresh();
        }));
    }
    renderMine();

    // ── Crea una stanza (il modulo sta in common.js: GODO.rulesForm) ─────
    G.rulesForm($('#gdp-create'), { vis: 'public', max: 6, preset: 'pura', rules: G.clone(C.presets.pura) }, {
        title: t('create'),
        submitLabel: t('create_btn'),
        onSubmit: (model, btn) => run(btn, async () => {
            const res = await G.api('room', { action: 'create', visibility: model.vis, max: model.max, preset: model.preset, rules: model.rules });
            go(res.room);
        }),
    });
    G.tips($('#gdp-tip'));

    // ── Stanze aperte ────────────────────────────────────────────────────
    const filters = { mode: '', space: false };
    function renderRooms() {
        const box = $('#gdp-rooms');
        const list = D.rooms || [];
        const rows = list.map((r) => {
            const mode = L.mode[r.mode] || r.mode;
            const chips = [`<span class="gdp-chip gdp-chip-${r.mode}">${esc(mode)}</span>`, `<span class="gdp-chip">${esc(L.preset[r.preset] || r.preset)}</span>`];
            if (r.chaos) chips.push(`<span class="gdp-chip">${esc(t('chaos'))} ×${r.chaos}</span>`);
            if (r.visibility === 'friends') chips.push(`<span class="gdp-chip">${esc(t('v_friends'))}</span>`);
            const action = r.space ? `<button type="button" class="gdp-btn gdp-btn-sm" data-join="${r.id}">${esc(t('join'))}</button>`
                : `<button type="button" class="gdp-btn gdp-btn-sm" data-watch="${r.id}">${esc(t('watch'))}</button>`;
            return `<li class="gdp-room">
                <img class="godo-av" src="${esc(r.host.avatar)}" width="40" height="40" alt="" loading="lazy">
                <div class="gdp-room-m"><strong>${esc(r.host.name)}</strong><div class="gdp-chips">${chips.join('')}</div></div>
                <div class="gdp-room-s"><span class="gdp-seats" title="${esc(t('players'))}">${r.seated}/${r.max}</span>
                    <span class="gdp-mut gdp-room-st">${esc(r.status === 'playing' ? t('in_game') : t('waiting'))}</span></div>
                ${action}</li>`;
        }).join('');
        box.innerHTML = `<div class="gdp-sec-t"><h2 class="gdp-h2">${esc(t('rooms'))}</h2>
            <label class="gdp-check"><input type="checkbox" id="gdp-space"${filters.space ? ' checked' : ''}> ${esc(t('only_space'))}</label></div>
            ${seg('fmode', [['', t('any_mode')], ['classic', L.mode.classic], ['ruthless', L.mode.ruthless]], filters.mode)}
            ${rows ? `<ul class="gdp-rooms">${rows}</ul>` : `<p class="gdp-empty">${esc(t('rooms_empty'))}</p>`}`;
    }
    $('#gdp-rooms').addEventListener('click', (e) => {
        const f = e.target.closest('.gdp-mseg[data-rule="fmode"] button[data-v]');
        if (f) {
            filters.mode = f.dataset.v;
            refresh();
            return;
        }
        const j = e.target.closest('[data-join],[data-watch]');
        if (!j) return;
        const id = Number(j.dataset.join || j.dataset.watch);
        run(j, async () => {
            const res = await G.api('room', { action: 'join', r: id, spectate: !!j.dataset.watch });
            go(res.room);
        });
    });
    $('#gdp-rooms').addEventListener('change', (e) => {
        if (e.target.id === 'gdp-space') {
            filters.space = e.target.checked;
            refresh();
        }
    });
    renderRooms();

    let busy = false;
    async function refresh() {
        if (busy) return;
        busy = true;
        try {
            const res = await G.api('hub', null, { mode: filters.mode, space: filters.space ? 1 : 0 });
            D.rooms = res.rooms;
            D.room = res.room;
            D.stats = res.stats;
            renderRooms();
            renderMine();
            renderStats();
        } catch (e) {
            /* riprova al prossimo giro */
        } finally {
            busy = false;
        }
    }

    let listV = null;
    async function poll() {
        if (!document.hidden) {
            try {
                const s = await G.stamp({ l: 1 });
                if (listV !== null && s.v !== listV) refresh();
                listV = s.v;
            } catch (e) { /* rete */ }
        }
        setTimeout(poll, 5000);
    }
    setTimeout(poll, 1500);

    // ── Statistiche e classifica ─────────────────────────────────────────
    function renderStats() {
        const s = D.stats || {};
        const cell = (label, value) => `<div class="gdp-stat"><strong class="gdp-num">${G.fmt(value)}</strong><span>${esc(label)}</span></div>`;
        $('#gdp-stats').innerHTML = `<h2 class="gdp-h2">${esc(t('stats'))}</h2><div class="gdp-stat-grid">
            ${cell(t('games'), s.games)}${cell(t('wins'), s.wins)}${cell(L.mode.classic, s.wins_classic)}${cell(L.mode.ruthless, s.wins_ruthless)}
            ${cell(t('best_streak'), s.best_streak)}${cell(t('catches'), s.catches)}</div>`;
    }
    renderStats();

    function renderTop() {
        const list = D.top || [];
        const rows = list.map((p, i) => `<li><span class="gdp-pos gdp-num">${i + 1}</span>
            <a class="gdp-who" href="/u/${encodeURIComponent(p.name)}">${G.avatarHtml(p.avatar, 32, p.cosm, '')}<span class="gdp-who-n">${G.nameHtml(p.name, p.cosm, true)}</span></a>
            <strong class="gdp-num">${G.fmt(p.wins)}</strong></li>`).join('');
        $('#gdp-top').innerHTML = `<div class="gdp-sec-t"><h2 class="gdp-h2">${esc(t('board'))}</h2><a class="gdp-link" href="${esc(C.urls.board)}">${esc(t('board_all'))}</a></div>
            ${rows ? `<ol class="gdp-top">${rows}</ol>` : `<p class="gdp-empty">—</p>`}`;
        if (window.CripsumCosm) window.CripsumCosm.observe($('#gdp-top'));
    }
    renderTop();
})();
