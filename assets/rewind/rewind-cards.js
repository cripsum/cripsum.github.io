/*
 * Cripsum™ — Rewind 2026: le cinque card finali e la schermata per sceglierle.
 * Ogni modello ha tre combinazioni di colore e due formati (storia 1080x1920,
 * post 1080x1350). Le misure sono quelle dell'immagine vera.
 */
(() => {
    'use strict';
    const RW = window.RW;
    const esc = RW.esc;
    const L = RW.L;
    const periodLabel = (d) => (d.period.key === 'all' ? L('Da sempre su cripsum.com', 'All time on cripsum.com') : L('Ultimi 365 giorni su cripsum.com', 'Last 365 days on cripsum.com'));
    const shortDate = (x) => String(x || '').replace(/^(\d\d)\.(\d\d)\.\d\d(\d\d)$/, '$1.$2.$3');
    const C = { ink: '#0d0d0e', paper: '#f2ede3', red: '#ff3b2b', lime: '#d6f442', orange: '#ff8b1f', teal: '#14c3a5', night: '#14183a', gold: '#fbbf24' };

    /** Le statistiche che si possono mettere su una card. */
    RW.cardStats = (d) => ([
        { key: 'ore', n: d.time.hours, label: L('Ore su cripsum.com', 'Hours on cripsum.com'), short: L('Ore', 'Hours'), value: RW.fmt(d.time.hours), desc: L(`in ${d.time.daysActive} giorni`, `over ${d.time.daysActive} days`) },
        { key: 'pull', n: d.gacha.pulls, label: L('Pull aperte', 'Pulls opened'), short: 'Pull', value: RW.fmt(d.gacha.pulls), desc: L(`${d.gacha.fresh} personaggi nuovi`, `${d.gacha.fresh} new characters`) },
        { key: 'torre', n: d.games.tower.best, label: L('Piano della Torre', 'Tower floor'), short: L('Torre', 'Tower'), value: d.games.tower.best + '°', desc: L(`${d.games.tower.bosses} boss battuti`, `${d.games.tower.bosses} bosses beaten`) },
        { key: 'godo', n: d.games.godo.won, label: L('Mani di GODO! vinte', 'GODO! hands won'), short: 'GODO!', value: String(d.games.godo.won), desc: L(`su ${d.games.godo.hands} mani`, `out of ${d.games.godo.hands}`) },
        { key: 'msg', n: d.social.total, label: L('Messaggi scritti', 'Messages sent'), short: L('Messaggi', 'Messages'), value: RW.fmt(d.social.total), desc: L('in chat e nei gruppi', 'in chats and groups') },
        { key: 'giorni', n: d.time.daysActive, label: L('Giorni attivi', 'Active days'), short: L('Giorni', 'Days'), value: String(d.time.daysActive), desc: L(`record di ${d.time.streak} di fila`, `best streak ${d.time.streak}`) },
        { key: 'dle', n: d.games.cripsumdle.streak, label: L('Cripsumdle di fila', 'Cripsumdle streak'), short: 'Dle', value: String(d.games.cripsumdle.streak), desc: L('vittorie di fila', 'wins in a row') },
        { key: 'ach', n: d.achievements.unlocked, label: L('Achievement sbloccati', 'Achievements unlocked'), short: 'Achievement', value: String(d.achievements.unlocked), desc: L(`${RW.fmt(d.achievements.points)} punti`, `${RW.fmt(d.achievements.points)} points`) },
        { key: 'nuovi', n: d.gacha.fresh, label: L('Personaggi nuovi', 'New characters'), short: L('Nuovi', 'New'), value: String(d.gacha.fresh), desc: L('dalle lootbox', 'from lootboxes') },
        { key: 'ora', n: d.hours.hasData ? 1 : 0, label: L('Ora di punta', 'Peak hour'), short: L('Ora', 'Hour'), value: d.hours.peak + ':00', desc: L('il tuo orario', 'your hour') },
    ]).filter((x) => Number(x.n) > 0);

    /** Le prime tre che ci sono, per la card appena aperta. */
    RW.defaultCardStats = (d) => RW.cardStats(d).slice(0, 3).map((x) => x.key);

    const pick = (d, keys) => {
        const all = RW.cardStats(d);
        return keys.map((k) => all.find((s) => s.key === k)).filter(Boolean);
    };

    /** Codice a barre ricavato dal nome: sempre uguale per la stessa persona. */
    const barcode = (seed, w = 300, h = 150, color = 'currentColor') => {
        let x = 0;
        let s = 0;
        for (const ch of seed) s = (s * 31 + ch.charCodeAt(0)) >>> 0;
        let rects = '';
        while (x < w - 6) {
            s = (s * 1103515245 + 12345) >>> 0;
            const bw = 2 + (s >>> 8) % 7;
            const gap = 2 + (s >>> 16) % 5;
            rects += `<rect x="${x}" y="0" width="${bw}" height="${h}" fill="${color}"/>`;
            x += bw + gap;
        }
        return `<svg viewBox="0 0 ${w} ${h}" preserveAspectRatio="none">${rects}</svg>`;
    };

    const zigzag = (w, h, tooth = 32, depth = 18) => {
        const pts = [];
        const n = Math.round(w / tooth);
        const step = w / n;
        for (let i = 0; i <= n; i++) pts.push(`${(i * step).toFixed(1)}px ${i % 2 ? depth : 0}px`);
        for (let i = n; i >= 0; i--) pts.push(`${(i * step).toFixed(1)}px calc(100% - ${i % 2 ? depth : 0}px)`);
        return `polygon(${pts.join(',')})`;
    };

    const av = (d) => `<img class="cx-av" src="${esc(d.user.avatar)}" alt="" style="--avbg:${d.user.avatarBg}">`;

    // ── I modelli ──────────────────────────────────────────────

    const T = RW.cardTemplates = {
        manifesto: {
            name: 'Manifesto',
            colors: [
                { b: C.paper, f: C.ink, a: C.red },
                { b: C.red, f: C.paper, a: C.ink },
                { b: C.ink, f: C.paper, a: C.lime },
            ],
            render(d, o) {
                const [hero, ...rest] = pick(d, o.stats);
                const rows = [...rest, ...(d.hours.hasData ? [{ label: L('Ora di punta', 'Peak hour'), value: d.hours.peak + ':00' }] : [])].slice(0, o.format === 'post' ? 2 : 3);
                if (!hero) return '';
                return `
                    <div class="mf-top"><span>cripsum.com Rewind</span><span>${d.edition}</span></div>
                    <div class="mf-rule"></div>
                    <div class="mf-hero"><div class="mf-hero__n fit" data-max="940">${esc(hero.value)}</div><div class="mf-hero__l">${esc(hero.label)}</div></div>
                    <div class="mf-persona"><span>${L('Il mio archetipo', 'My archetype')}</span><b class="fit" data-max="920">${esc(d.persona.short)}</b></div>
                    <div class="mf-rows">${rows.map((r) => `<div class="mf-row"><span>${esc(r.label)}</span><b>${esc(r.value)}</b></div>`).join('')}</div>
                    <div class="mf-foot">${av(d)}<div><b>@${esc(d.user.username)}</b><small>${esc(periodLabel(d))}</small></div><span class="cx-url">cripsum.com/rewind</span></div>`;
            },
        },

        biglietto: {
            name: RW.L('Biglietto', 'Ticket'),
            colors: [
                { b: C.red, f: C.paper, p: C.paper, a: C.red },
                { b: C.ink, f: C.paper, p: C.lime, a: C.ink },
                { b: C.teal, f: C.ink, p: C.paper, a: '#0e8f79' },
            ],
            render(d, o) {
                const s = pick(d, o.stats);
                const fields = [
                    { label: L('Dal', 'From'), value: shortDate(d.period.start) },
                    { label: L('Al', 'To'), value: shortDate(d.period.end) },
                    ...s.map((x) => ({ label: x.short, value: x.value })),
                    ...(d.hours.hasData ? [{ label: L('Ora di punta', 'Peak hour'), value: d.hours.peak + ':00' }] : []),
                ].slice(0, o.format === 'post' ? 4 : 6);
                return `
                    <div class="tk-head">cripsum.com Rewind · ${d.edition}</div>
                    <div class="tk">
                        <div class="tk__main">
                            <div class="tk__kick">${L('Il tour del mio anno', 'My year on tour')} · n. ${String(d.user.number).padStart(4, '0')}</div>
                            <div class="tk__title fit" data-max="720">${esc(d.persona.short)}</div>
                            <div class="tk__who">${av(d)}<b>@${esc(d.user.username)}</b></div>
                            <div class="tk__year">${d.edition}</div>
                            <div class="tk__grid">${fields.map((f) => `<div class="tk__f"><span>${esc(f.label)}</span><b>${esc(f.value)}</b></div>`).join('')}</div>
                        </div>
                        <div class="tk__perf"></div>
                        <div class="tk__stub">${barcode(d.user.username)}<div><b>${L('Ammette uno', 'Admit one')}</b><span>cripsum.com/rewind</span></div></div>
                    </div>
                    <div class="cx-url">${esc(periodLabel(d))}</div>`;
            },
        },

        carta: {
            name: RW.L('Carta', 'Card'),
            colors: [
                { b: C.ink, f: C.paper, fr: C.gold, frf: C.ink, cin: '#17171a', cf: C.paper, artbg: '#2a2418' },
                { b: C.red, f: C.paper, fr: C.paper, frf: C.ink, cin: C.ink, cf: C.paper, artbg: '#3a1512' },
                { b: C.lime, f: C.ink, fr: C.ink, frf: C.lime, cin: C.paper, cf: C.ink, artbg: '#e4dfd3' },
            ],
            render(d, o) {
                const s = pick(d, o.stats);
                const icons = ['◆', '▲', '●'];
                return `
                    <div class="cc-cap">${L('La mia carta<br>del', 'My card<br>of')} ${d.edition}<small>cripsum.com Rewind</small></div>
                    <div class="cc"><div class="cc__in">
                        <div class="cc__top"><b>${esc(d.user.display)}</b><span><em>${RW.fmt(d.time.hours)}</em> ${L('ORE', 'HRS')}</span></div>
                        <div class="cc__art"><img src="${esc(d.user.avatar)}" alt="" style="--avbg:${d.user.avatarBg}"></div>
                        <div class="cc__type">${esc(d.persona.short)} · Rewind ${d.edition}</div>
                        <div class="cc__moves">${s.map((x, i) => `
                            <div class="cc__move"><span class="cc__ico">${icons[i % 3]}</span><div class="cc__mv"><b>${esc(x.label)}</b><span>${esc(x.desc || '')}</span></div><span class="cc__dmg">${esc(x.value)}</span></div>`).join('')}
                        </div>
                        <div class="cc__flav">«${esc(d.persona.desc)}»</div>
                        <div class="cc__foot"><span>${String(d.user.number).padStart(3, '0')}${d.community.people ? '/' + d.community.people : ''}</span><span>cripsum.com/rewind</span></div>
                    </div></div>
                    <div class="cx-url cx--carta-url">cripsum.com/rewind</div>`;
            },
        },

        scontrino: {
            name: RW.L('Scontrino', 'Receipt'),
            colors: [
                { b: C.red, f: C.paper, p: C.paper, a: C.red },
                { b: C.lime, f: C.ink, p: C.paper, a: C.ink },
                { b: C.ink, f: C.paper, p: C.paper, a: '#d8321f' },
            ],
            render(d, o) {
                const s = pick(d, o.stats);
                const base = [
                    ...s.map((x) => [x.label, x.value]),
                    ...RW.cardStats(d).map((x) => [x.label, x.value]),
                    ...(d.games.godo.calls ? [[L('GODO! chiamati', 'GODO! calls'), d.games.godo.calls]] : []),
                    ...(d.games.cripsumdle.won ? [[L('Cripsumdle vinti', 'Cripsumdle wins'), d.games.cripsumdle.won]] : []),
                    ...(d.months.best ? [[L('Mese migliore', 'Best month'), d.months.best.name]] : []),
                ];
                const seen = new Set();
                const rows = base.filter(([l]) => !seen.has(l) && seen.add(l)).slice(0, o.format === 'post' ? 6 : 9);
                return `
                    <div class="rc-wrap"><div class="rc" style="clip-path:${zigzag(o.format === 'post' ? 760 : 780)}">
                        <div class="rc__logo fit" data-max="650">cripsum.com</div>
                        <div class="rc__c">Rewind ${d.edition} · ${L('scontrino n.', 'receipt no.')} ${String(d.user.number).padStart(4, '0')}<br>${L('Cassa 1 · cliente', 'Till 1 · customer')} @${esc(d.user.username)}<br>${esc(d.period.start)} — ${esc(d.period.end)}</div>
                        <div class="rc__hr"></div>
                        ${rows.map(([l, v]) => `<div class="rc__row"><span>${esc(l)}</span><i></i><b>${esc(typeof v === 'number' ? RW.fmt(v) : v)}</b></div>`).join('')}
                        <div class="rc__hr"></div>
                        <div class="rc__tot"><span>${L('Totale', 'Total')}</span><b>${L('Un anno<br>ben speso', 'A year<br>well spent')}</b></div>
                        <div class="rc__c">${L('Archetipo', 'Archetype')}: ${esc(d.persona.name)}${d.gacha.spent ? '<br>' + L('Pagato in Godos', 'Paid in Godos') + ': ' + RW.fmt(d.gacha.spent) : ''}</div>
                        ${barcode(d.user.username + 'r', 600, 120, '#0d0d0e')}
                        <div class="rc__c">${L('Grazie e arrivederci al', 'Thank you, see you in')} ${d.edition + 1}</div>
                    </div></div>`;
            },
        },

        top5: {
            name: 'Top 5',
            colors: [
                { b: C.ink, f: C.paper, a: C.lime },
                { b: C.paper, f: C.ink, a: C.red },
                { b: C.orange, f: C.ink, a: C.ink },
            ],
            render(d, o) {
                const chars = o.top5 === 'personaggi';
                const list = chars ? d.topChars : d.pages;
                if (!list.length) return '';
                const max = Math.max(1, ...list.map((x) => x.v ?? x.hours));
                return `
                    <div class="t5-kick">cripsum.com Rewind ${d.edition}</div>
                    <div class="t5-title">${L('La mia<br>top', 'My<br>top')} ${Math.min(5, list.length)}</div>
                    <div class="t5-sub">${chars ? L('I personaggi che mi sono usciti di più', 'The characters I pulled the most') : L('Dove ho passato l\'anno', 'Where I spent the year')}</div>
                    <ol class="t5-list">${list.slice(0, 5).map((x, i) => {
                        const v = x.v ?? x.hours;
                        return `<li class="t5-li"><span class="t5-n">${i + 1}</span>${chars ? `<img class="t5-img" src="${esc(x.img)}" alt="">` : ''}<div class="t5-body"><b>${esc(x.name)}</b><div class="t5-bar"><i style="--w:${Math.round(v / max * 100)}%"></i></div></div><span class="t5-v">${chars ? '×' + v : v + ' h'}</span></li>`;
                    }).join('')}</ol>
                    <div class="t5-foot">${av(d)}<b>@${esc(d.user.username)}</b><span class="cx-url">cripsum.com/rewind</span></div>`;
            },
        },
    };

    RW.cardOrder = ['manifesto', 'biglietto', 'carta', 'scontrino', 'top5'];

    /** Le scelte in una riga, come le salva il server: «modello,colore,formato,stat.stat.stat,top5». */
    RW.cardStyle = (o) => [o.tpl, o.color, o.format, o.stats.join('.'), o.top5].join(',');

    /** Le scelte salvate, tenendo solo quello che questa persona puo' avere. */
    RW.readCardStyle = (d, saved) => {
        const [tpl, color, format, stats, top5] = String(saved || '').split(',');
        const have = RW.cardStats(d).map((x) => x.key);
        const kept = String(stats || '').split('.').filter((k) => have.includes(k)).slice(0, 3);
        const lists = { posti: d.pages.length > 0, personaggi: d.topChars.length > 0 };
        const o = {
            tpl: T[tpl] ? tpl : 'manifesto',
            color: Math.min(2, Math.max(0, Number(color) || 0)),
            format: format === 'post' ? 'post' : 'story',
            stats: kept.length ? kept : RW.defaultCardStats(d),
            top5: lists[top5] ? top5 : (lists.posti ? 'posti' : 'personaggi'),
        };
        // la Top 5 c'e' solo se c'e' una classifica da mettere
        if (o.tpl === 'top5' && !lists.posti && !lists.personaggi) o.tpl = 'manifesto';
        return o;
    };

    /** Crea la card come elemento, alla grandezza vera. */
    RW.renderCard = (d, o) => {
        const t = T[o.tpl];
        const col = t.colors[o.color] || t.colors[0];
        const el = document.createElement('div');
        el.className = `cx cx--${o.tpl === 'biglietto' ? 'ticket' : o.tpl === 'scontrino' ? 'receipt' : o.tpl} cx--${o.format}`;
        for (const [k, v] of Object.entries(col)) el.style.setProperty('--' + k, v);
        el.innerHTML = t.render(d, o);
        return el;
    };

    /** Rimpicciolisce i testi marcati .fit finche' non stanno nella larghezza. */
    RW.fitCard = (el) => {
        el.querySelectorAll('.fit').forEach((f) => {
            const max = Number(f.dataset.max) || 900;
            let size = parseFloat(getComputedStyle(f).fontSize);
            f.style.width = 'max-content';
            let guard = 40;
            while (f.scrollWidth > max && guard-- > 0) {
                size *= max / f.scrollWidth * .99;
                f.style.fontSize = size + 'px';
            }
            f.style.width = '';
        });
    };

    // ── La schermata per scegliere ─────────────────────────────

    RW.mountPicker = (el, api) => {
        const d = api.data;
        const state = RW.readCardStyle(d, api.player.memo.cardStyle);
        const order = RW.cardOrder.filter((k) => k !== 'top5' || d.pages.length || d.topChars.length);
        // chi prepara l'immagine in anticipo (rewind.js) sa sempre cosa c'e' sulla card
        const changed = () => { if (RW.onCardState) RW.onCardState(state); };
        const stage = el.querySelector('[data-stage]');
        const tabs = el.querySelector('[data-tabs]');
        const dots = el.querySelector('[data-dots]');
        const seg = el.querySelector('[data-seg]');
        let current = null;
        let busy = false;

        const size = () => {
            const W = 1080;
            const H = state.format === 'story' ? 1920 : 1350;
            const sw = stage.clientWidth;
            const sh = stage.clientHeight;
            const k = Math.min(sw / W, sh / H);
            return { W, H, k, w: W * k, h: H * k };
        };

        const make = () => {
            const s = size();
            const box = document.createElement('div');
            box.className = 'pk-card';
            box.style.width = s.w + 'px';
            box.style.height = s.h + 'px';
            box.style.marginLeft = (-s.w / 2) + 'px';
            box.style.marginTop = (-s.h / 2) + 'px';
            const card = RW.renderCard(d, state);
            card.style.transform = `scale(${s.k})`;
            box.appendChild(card);
            stage.appendChild(box);
            RW.fitCard(card);
            return box;
        };

        const paintControls = () => {
            tabs.innerHTML = order.map((k) => `<button type="button" class="pk-tab hit${k === state.tpl ? ' is-on' : ''}" data-tpl="${k}">${T[k].name}</button>`).join('');
            dots.innerHTML = T[state.tpl].colors.map((c, i) => `<button type="button" class="pk-dot hit${i === state.color ? ' is-on' : ''}" data-color="${i}" style="--c1:${c.b};--c2:${c.p || c.fr || c.a}" aria-label="${RW.L('Colore', 'Colour')} ${i + 1}"></button>`).join('');
            seg.querySelectorAll('button').forEach((b) => b.classList.toggle('is-on', b.dataset.format === state.format));
        };

        const swap = async (kind, origin) => {
            if (busy) return;
            busy = true;
            const old = current;
            const neu = make();
            current = neu;
            if (RW.reduce || !old) {
                old && old.remove();
                busy = false;
                return;
            }
            if (kind === 'tpl') {
                const dir = origin || 1;
                old.animate([{ transform: 'none', opacity: 1 }, { transform: `translateX(${-dir * 70}%) rotateY(${dir * 55}deg) scale(.85)`, opacity: 0 }], { duration: 700, easing: 'cubic-bezier(.76,0,.24,1)', fill: 'forwards' });
                await neu.animate([{ transform: `translateX(${dir * 70}%) rotateY(${-dir * 55}deg) scale(.85)`, opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 900, delay: 120, easing: 'cubic-bezier(.16,1,.3,1)', fill: 'backwards' }).finished;
            } else if (kind === 'color') {
                const r = RW.rect(dots.querySelector('.is-on') || dots);
                const s = RW.rect(neu);
                const x = r.cx - s.x;
                const y = r.cy - s.y;
                const R = Math.hypot(Math.max(x, s.w - x), Math.max(y, s.h - y));
                await neu.animate([{ clipPath: `circle(0px at ${x}px ${y}px)` }, { clipPath: `circle(${R}px at ${x}px ${y}px)` }], { duration: 850, easing: 'cubic-bezier(.65,0,.15,1)' }).finished;
            } else {
                const ratio = old.clientHeight / neu.clientHeight;
                old.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 250, fill: 'forwards' });
                await neu.animate([{ transform: `scaleY(${ratio})`, opacity: .4 }, { transform: 'none', opacity: 1 }], { duration: 800, easing: 'cubic-bezier(.16,1,.3,1)' }).finished;
            }
            old.remove();
            busy = false;
        };

        el.addEventListener('click', (e) => {
            const t = e.target.closest('[data-tpl],[data-color],[data-format],[data-act],[data-stat]');
            if (!t) return;
            if (t.dataset.tpl && t.dataset.tpl !== state.tpl && !busy) {
                const dir = order.indexOf(t.dataset.tpl) > order.indexOf(state.tpl) ? 1 : -1;
                state.tpl = t.dataset.tpl;
                state.color = 0;
                paintControls();
                swap('tpl', dir);
                changed();
            } else if (t.dataset.color != null && Number(t.dataset.color) !== state.color && !busy) {
                state.color = Number(t.dataset.color);
                paintControls();
                swap('color');
                changed();
            } else if (t.dataset.format && t.dataset.format !== state.format && !busy) {
                state.format = t.dataset.format;
                paintControls();
                swap('format');
                changed();
            } else if (t.dataset.act === 'dati') {
                toggleSheet(true);
            } else if (t.dataset.act === 'chiudi') {
                toggleSheet(false);
            } else if (t.dataset.stat) {
                const k = t.dataset.stat;
                if (k === 'posti' || k === 'personaggi') {
                    if (state.top5 === k) return;
                    state.top5 = k;
                } else if (state.stats.includes(k)) {
                    if (state.stats.length < 2) return;
                    state.stats = state.stats.filter((x) => x !== k);
                } else {
                    state.stats = [...state.stats.slice(-2), k];
                }
                paintSheet();
                swap('format');
                changed();
            } else if (t.dataset.act) {
                // immagine, condivisione e link: rewind.js
                if (RW.onCardAction) RW.onCardAction(t.dataset.act, state, toast);
            }
        });

        // scorrere col dito cambia modello
        let sx = null;
        stage.classList.add('hit');
        stage.addEventListener('pointerdown', (e) => { sx = e.clientX; });
        stage.addEventListener('pointerup', (e) => {
            if (sx == null) return;
            const dx = e.clientX - sx;
            sx = null;
            if (Math.abs(dx) < 40 || busy) return;
            const i = order.indexOf(state.tpl);
            const j = Math.max(0, Math.min(order.length - 1, i + (dx < 0 ? 1 : -1)));
            if (j === i) return;
            state.tpl = order[j];
            state.color = 0;
            paintControls();
            swap('tpl', dx < 0 ? 1 : -1);
            changed();
        });

        const sheet = el.querySelector('[data-sheet]');
        const paintSheet = () => {
            const top5 = state.tpl === 'top5';
            sheet.querySelector('h4').textContent = top5 ? L('Quale classifica', 'Which ranking') : L('Cosa metti sulla card', 'What goes on your card');
            sheet.querySelector('p').textContent = top5 ? L('Dove hai passato l\'anno o i personaggi usciti di piu\'.', 'Where you spent the year, or the characters you pulled most.') : L('Scegline fino a tre. La card si aggiorna subito.', 'Pick up to three. The card updates right away.');
            const chips = top5
                ? [d.pages.length && ['posti', L('Dove sei stato', 'Where you went')], d.topChars.length && ['personaggi', L('I tuoi personaggi', 'Your characters')]].filter(Boolean)
                    .map(([k, label]) => `<button type="button" class="pk-chip hit${state.top5 === k ? ' is-on' : ''}" data-stat="${k}">${label}</button>`)
                : RW.cardStats(d).map((s) => `<button type="button" class="pk-chip hit${state.stats.includes(s.key) ? ' is-on' : ''}" data-stat="${s.key}">${esc(s.label)}<b>${esc(s.value)}</b></button>`);
            sheet.querySelector('[data-chips]').innerHTML = chips.join('');
        };
        const toggleSheet = (on) => {
            paintSheet();
            sheet.animate([{ transform: on ? 'translateY(105%)' : 'none' }, { transform: on ? 'none' : 'translateY(105%)' }], { duration: 650, easing: 'cubic-bezier(.16,1,.3,1)', fill: 'forwards' });
        };

        const toastEl = el.querySelector('[data-toast]');
        const toast = (msg) => {
            toastEl.textContent = msg;
            toastEl.animate([
                { opacity: 0, transform: 'translate(-50%, 3cqw)' },
                { opacity: 1, transform: 'translate(-50%, 0)', offset: .15 },
                { opacity: 1, transform: 'translate(-50%, 0)', offset: .85 },
                { opacity: 0, transform: 'translate(-50%, -2cqw)' },
            ], { duration: 2000, easing: 'ease-out', fill: 'forwards' });
        };

        paintControls();
        current = make();
        changed();
        current.animate([{ transform: 'translateY(30%) rotate(6deg) scale(.8)', opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 1200, delay: 250, easing: 'cubic-bezier(.16,1,.3,1)', fill: 'backwards' });

        return {
            state,
            click: (sel) => el.querySelector(sel),
        };
    };

})();
