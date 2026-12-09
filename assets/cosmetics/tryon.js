/* Shop Godos — «Prova»: come ti vedono gli altri con un look addosso.
 *
 *   const view = CripsumTryOn.render(el, { view: 'profile' | 'chat' | 'board', me, look, lang, playEntrance })
 *     disegna la vista dentro el; view.destroy() ferma l'effetto, view.replay() rifa' l'ingresso
 *   CripsumTryOn.piece(item)                  il pezzo di render di un pezzo del catalogo
 *   CripsumTryOn.wear(render, items, sets, byId)  il render con quei pezzi addosso (+ Risonanza)
 *
 * me: { name, username, avatar, avatar_s }. look: un render come quello del
 * guardaroba ({f, x, n, ti, k, c, e, b, s, m}). Le persone della chat e della
 * classifica sono finte: nessun dato di altri utenti.
 */
(function () {
    'use strict';
    if (window.CripsumTryOn) return;

    const KEYS = { frame: 'f', profile_fx: 'x', name_style: 'n', title: 'ti', card_theme: 'k', chat_flair: 'c', entrance: 'e', card_sleeve: 'sl' };
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const safe = (v) => String(v ?? '').replace(/[^a-z0-9_-]/gi, '');

    const TXT = {
        it: {
            replay: 'Riproduci ingresso', chat: 'Chat globale', online: '28 online', board: 'Classifica Lootbox', boardSub: 'casse aperte',
            others: ['giuly', 'teo', 'marti', 'sam'],
            msgs: [['giuly', 'qualcuno per un duello?', '21:38'], ['me', 'arrivo, dammi due minuti', '21:39'], ['teo', 'occhio che stasera è in forma', '21:39'], ['marti', 'ahahah', '21:40'], ['me', 'vediamo chi ride dopo', '21:40']],
            seen: 'Così ti vedono gli altri',
        },
        en: {
            replay: 'Play entrance', chat: 'Global chat', online: '28 online', board: 'Lootbox leaderboard', boardSub: 'crates opened',
            others: ['giuly', 'teo', 'marti', 'sam'],
            msgs: [['giuly', 'anyone up for a duel?', '21:38'], ['me', 'on my way, give me two minutes', '21:39'], ['teo', 'careful, they are on form tonight', '21:39'], ['marti', 'lmao', '21:40'], ['me', 'we will see who laughs later', '21:40']],
            seen: 'This is how others see you',
        },
    };
    const OTHER_COLORS = { giuly: '#ff9f0a', teo: '#64d2ff', marti: '#bf5af2', sam: '#30d158' };

    function piece(item) {
        if (!item) return null;
        const p = { i: item.id, t: item.template, r: item.rarity };
        if (item.palette && item.palette.length) p.p = item.palette.join(',');
        if (item.template === 'su_misura' && item.design) p.d = item.design; // R8
        if (item.tint && item.template !== 'su_misura') p.h = item.tint; // varianti di colore
        if (item.slot === 'title') { p.it = item.name; p.en = item.name; }
        return p;
    }

    /** La Risonanza: il Set i cui pezzi sono tutti addosso nel render. */
    function resonance(render, sets, byId) {
        for (const set of sets || []) {
            if (!set.pieces || !set.pieces.length) continue;
            // Per ogni tipo che il Set ha, quello addosso in quel tipo e' uno dei suoi pezzi (come cosm_loadout_set: i
            // bundle possono avere piu' pezzi dello stesso tipo e badge, che non contano; la sleeve di GODO! nemmeno).
            const bySlot = {};
            set.pieces.forEach((id) => { const it = byId[id]; const k = it && it.slot !== 'card_sleeve' && KEYS[it.slot]; if (k) (bySlot[k] ||= []).push(id); });
            const keys = Object.keys(bySlot);
            if (keys.length && keys.every((k) => render[k] && bySlot[k].includes(render[k].i))) return set;
        }
        return null;
    }

    function wear(base, items, sets, byId) {
        const r = Object.assign({}, base || {});
        delete r.s; delete r.m;
        const seen = {}; // piu' pezzi dello stesso tipo (bundle): vale il primo
        (items || []).forEach((it) => { const k = KEYS[it.slot]; if (k && !seen[k]) { r[k] = piece(it); seen[k] = true; } });
        const set = resonance(r, sets, byId);
        if (set) { r.s = set.slug; r.m = set.emblem || set.slug; }
        return r;
    }

    const letter = (name, size) => `<span class="ct-letter" style="--s:${size}px;--c:${OTHER_COLORS[name] || '#8e8e93'}" aria-hidden="true">${esc(name.charAt(0).toUpperCase())}</span>`;

    function titleHtml(r, lang, small) {
        const C = window.CripsumCosm;
        if (!r.ti) return '';
        return `<span class="ct-title">${r.m ? C.emblem(r.m) : ''}${C.title(r.ti, lang, { small })}</span>`;
    }

    function profileView(me, r, lang, t) {
        const C = window.CripsumCosm;
        return `<div class="ct-stage" data-view="profile">
            ${r.x ? '<canvas class="ct-fx" aria-hidden="true"></canvas>' : ''}
            <div class="ct-card${r.k ? ' cosm-k' : ''}"${r.k ? C.cardAttrs(r.k, true) : ''}${r.s ? ` data-cosm-set="${safe(r.s)}"` : ''}>${r.k ? C.cardLayer(r.k, true) : ''}
                <div class="ct-av">${C.avatar(me.avatar, 104, r.f, { alt: '' })}</div>
                <div class="ct-name">${C.name(me.name, r.n)}${C.badges(r.b, lang)}</div>
                <div class="ct-user">@${esc(me.username)}</div>
                ${titleHtml(r, lang, false)}
                <div class="ct-bio" aria-hidden="true"><i></i><i></i></div>
            </div>
            ${r.e ? `<button type="button" class="nx-btn nx-btn--soft nx-btn--sm ct-replay"><i class="fa-solid fa-play" aria-hidden="true"></i> ${esc(t.replay)}</button>` : ''}
        </div>`;
    }

    function chatView(me, r, lang, t) {
        const C = window.CripsumCosm;
        const rows = t.msgs.map(([who, text, time]) => {
            if (who === 'me') {
                return `<div class="ct-msg is-me"${C.flairAttrs(r.c)}>
                    <span class="ct-msg-av cosm-fl-avatar">${C.avatar(me.avatar_s || me.avatar, 36, r.f, { lod: 's' })}</span>
                    <div class="ct-msg-body"><div class="ct-msg-who"><span class="cosm-fl-name">${C.name(me.name, r.n, { lite: true })}</span>${C.badges(r.b, lang)}${r.ti ? C.title(r.ti, lang, { small: true }) : ''}<span class="cosm-fl-time">${time}</span></div>
                    <div class="ct-msg-bub cosm-fl-bubble">${esc(text)}</div></div></div>`;
            }
            return `<div class="ct-msg"><span class="ct-msg-av">${letter(who, 36)}</span>
                <div class="ct-msg-body"><div class="ct-msg-who"><span class="ct-plain">${esc(who)}</span><span class="ct-time">${time}</span></div>
                <div class="ct-msg-bub">${esc(text)}</div></div></div>`;
        }).join('');
        return `<div class="ct-chat" data-view="chat"><div class="ct-panel-head"><b>${esc(t.chat)}</b><span>· ${esc(t.online)}</span></div><div class="ct-chat-list">${rows}</div></div>`;
    }

    function boardView(me, r, lang, t) {
        const C = window.CripsumCosm;
        const fmt = (n) => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, lang === 'en' ? ',' : '.');
        const people = [['giuly', 1840], ['teo', 1625], ['me', 1502], ['marti', 1311], ['sam', 1209]];
        const rows = people.map(([who, score], i) => {
            if (who === 'me') {
                return `<li class="ct-row is-me"><span class="ct-rank">${i + 1}</span>${C.avatar(me.avatar_s || me.avatar, 40, r.f, { lod: 's' })}
                    <span class="ct-row-who"><span class="ct-row-name">${C.name(me.name, r.n, { lite: true })}${C.badges(r.b, lang)}</span>${r.ti ? C.title(r.ti, lang, { small: true }) : ''}</span><b>${fmt(score)}</b></li>`;
            }
            return `<li class="ct-row"><span class="ct-rank">${i + 1}</span>${letter(who, 40)}<span class="ct-row-who"><span class="ct-plain">${esc(who)}</span></span><b>${fmt(score)}</b></li>`;
        }).join('');
        return `<div class="ct-board" data-view="board"><div class="ct-panel-head"><b>${esc(t.board)}</b><span>${esc(t.boardSub)}</span></div><ol class="ct-rows">${rows}</ol></div>`;
    }

    function render(el, opts) {
        const lang = opts.lang === 'en' ? 'en' : 'it';
        const t = TXT[lang];
        const r = opts.look || {};
        const me = opts.me;
        const view = opts.view === 'chat' || opts.view === 'board' ? opts.view : 'profile';
        el.innerHTML = view === 'chat' ? chatView(me, r, lang, t) : view === 'board' ? boardView(me, r, lang, t) : profileView(me, r, lang, t);
        if (window.CripsumCosm) window.CripsumCosm.observe(el);

        let fx = null;
        const canvas = el.querySelector('.ct-fx');
        if (canvas && window.CripsumFx) fx = window.CripsumFx.mount(canvas, r.x.t, { seed: 11, design: r.x.d, tint: r.x.h });

        const stage = el.querySelector('.ct-stage');
        let ent = null;
        const replay = () => {
            if (!stage || !r.e || !window.CripsumEntrance) return;
            if (ent) ent.cleanup();
            ent = window.CripsumEntrance.play(r.e.t, { host: stage, card: stage.querySelector('.ct-card'), avatar: stage.querySelector('.ct-av .cosm-av'), lang, design: r.e.d, tint: r.e.h });
        };
        const btn = el.querySelector('.ct-replay');
        if (btn) btn.addEventListener('click', replay);
        if (opts.playEntrance && r.e && window.CripsumEntrance) window.CripsumEntrance.ready().then(replay);

        return {
            replay,
            destroy() { if (fx) fx.destroy(); if (ent) ent.cleanup(); fx = null; ent = null; },
        };
    }

    window.CripsumTryOn = { render, piece, wear, resonance, KEYS };
})();
