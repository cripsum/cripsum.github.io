/*
 * Cripsum™ — Rewind 2026: le slide (copertina e capitoli 01–03).
 *
 * Ogni slide dice: capitolo, colori, come entra (tin), quanto dura, il
 * markup e cosa anima una volta entrata. I dati arrivano gia' preparati da
 * rewind.js (RW.view): qui non si fanno conti sul payload, si racconta.
 * L'ordine e quali slide esistono li decide il server (payload.story).
 *
 * Tutto quello che arriva dal database passa per esc().
 */
(() => {
    'use strict';
    const RW = window.RW;
    const { esc, mask, words, fmt, L } = RW;
    const C = RW.C = { ink: '#0d0d0e', paper: '#f2ede3', red: '#ff3b2b', lime: '#d6f442', orange: '#ff8b1f', teal: '#14c3a5', night: '#14183a', pink: '#ff2d8d', goon: '#0b070d', goonFg: '#fff7fb', gold: '#fbbf24' };

    /** Numeri casuali ma sempre uguali, per animazioni che non cambiano a ogni apertura. */
    const seeded = RW.seeded = (s) => () => ((s = (s * 1664525 + 1013904223) >>> 0) / 4294967296);

    const IO = RW.IO = 'cubic-bezier(.76,0,.24,1)';
    const OUT = RW.OUT = 'cubic-bezier(.16,1,.3,1)';
    const BACK = RW.BACK = 'cubic-bezier(.34,1.56,.64,1)';

    RW.CHAPTERS = [
        { key: 'intro', num: '', name: 'Intro' },
        { key: 'c1', num: '01', name: L('Il tuo tempo', 'Your time') },
        { key: 'c2', num: '02', name: L('Le tue pull', 'Your pulls') },
        { key: 'c3', num: '03', name: L('Gioco', 'Games') },
        { key: 'c4', num: '04', name: 'Community' },
        { key: 'c5', num: '05', name: L('Traguardi', 'Milestones') },
        { key: 'goon', num: '+', name: 'GoonLand' },
        { key: 'c6', num: '06', name: L('Il finale', 'The finale') },
    ];

    RW.ARROW = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h13M13 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    RW.HEART = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7.5-4.6-9.6-9.3C.9 8.3 3 4.5 6.7 4.5c2.2 0 3.7 1.3 4.6 2.8h1.4c.9-1.5 2.4-2.8 4.6-2.8 3.7 0 5.8 3.8 4.3 7.2C19.5 16.4 12 21 12 21z" fill="currentColor"/></svg>';

    // ── Pezzi comuni ───────────────────────────────────────────

    RW.chapter = ({ key, num, title, items, bg, fg, ac, music }) => ({
        id: 'cap-' + key,
        ch: key,
        bg, fg, ac, music,
        tin: 'rewind',
        dur: 5600,
        label: L('Capitolo', 'Chapter') + ' ' + num + ' · ' + title.join(' '),
        html: (d) => `
            <div class="ch-top"><p class="k">${mask(L('Capitolo', 'Chapter'), 0)}</p><p class="k">${mask('Rewind ' + d.edition, 90)}</p></div>
            <div class="s-sp"></div>
            <h2 class="ch-num m"><span style="--d:40ms">${num}</span></h2>
            <h3 class="ch-title">${title.map((t, i) => mask(t, 260 + i * 90)).join('')}</h3>
            <ul class="ch-list">${items(d).map((t, i) => `<li class="r" style="--d:${760 + i * 90}ms">${esc(t)}</li>`).join('')}</ul>
            <div class="ch-tape"><i class="ln" style="--d:500ms;animation-duration:4800ms;animation-timing-function:linear"></i></div>`,
        enter: (el) => {
            if (RW.reduce) return;
            el.querySelector('.ch-num').animate([{ transform: 'scale(1)' }, { transform: 'scale(1.04)' }], { duration: 6000, delay: 1200, easing: 'ease-in-out', fill: 'forwards' });
        },
    });
    const chapter = RW.chapter;

    /** Nella copertina di un capitolo, solo le voci delle slide che ci sono davvero. */
    const has = (d, id) => d.story.includes(id);
    RW.has = has;

    /** Una domanda: le opzioni non scelte cadono, quella scelta apre la slide dopo. */
    const quiz = RW.quiz = (el, api, { selector, autoPick, onPick }) => {
        let done = false;
        const opts = [...el.querySelectorAll(selector)];
        const choose = async (btn) => {
            if (done) return;
            done = true;
            api.answered();
            btn.classList.add('is-picked');
            onPick && onPick(btn);
            opts.forEach((o, k) => {
                if (o === btn) return;
                const dir = k % 2 ? 1 : -1;
                o.animate([{ transform: 'none', opacity: 1 }, { transform: `translateY(70cqw) rotate(${dir * 14}deg)`, opacity: 0 }], { duration: 760, delay: 60 * k, easing: 'cubic-bezier(.55,0,.9,.4)', fill: 'forwards' });
            });
            await btn.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.06)', offset: .4 }, { transform: 'scale(1)' }], { duration: 600, easing: OUT }).finished;
            await RW.wait(380);
            const r = RW.rect(btn);
            api.next({ transition: 'flood', origin: { x: r.cx, y: r.cy } });
        };
        opts.forEach((o) => o.addEventListener('click', () => choose(o)));
        if (RW.rec) {
            api.wait(3900).then(() => { if (!done) RW.autoPress(opts[autoPick]); }).catch(() => {});
        }
    };

    /** Numero grande con l'unita' accanto. */
    RW.bigN = (unit, { size = 30, d = 2000, attr = 'data-n' } = {}) => `
        <div style="display:flex;align-items:flex-end;gap:3cqw;flex-wrap:wrap">
            <p class="big" ${attr} style="--big:${size}cqw"></p>${unit ? `<span class="unit r" style="--d:${d}ms;margin-bottom:${(size / 10).toFixed(1)}cqw">${unit}</span>` : ''}
        </div>`;
    const bigN = RW.bigN;

    RW.chips = (list, d0 = 3000) => `<div class="chips">${list.filter(Boolean).map(([b, s], i) => `<div class="chip r" style="--d:${d0 + i * 120}ms"><b>${b}</b><span>${s}</span></div>`).join('')}</div>`;
    const chips = RW.chips;

    /** Verdetto di una domanda, consumato dalla prima slide che lo mostra. */
    RW.takeVerdict = (p, key) => {
        const v = p.memo[key];
        p.memo[key] = undefined;
        return v;
    };

    const plural = RW.plural = (n, one, many) => (Number(n) === 1 ? one : many);

    // ── Capitoli 01–03 ─────────────────────────────────────────

    RW.SLIDES = [
        {
            id: 'intro', ch: 'intro', bg: C.ink, fg: C.paper, ac: C.red, music: '1', wait: true, label: L('Copertina', 'Cover'),
            html: (d, p) => {
                const months = L('G F M A M G L A S O N D', 'J F M A M J J A S O N D').split(' ');
                const choose = p.access && p.access.can_choose;
                return `
                <p class="k">${mask('cripsum.com Rewind', 0)}</p>
                <div class="scrub fd" style="--d:150ms" data-scrub>
                    <div class="scrub__months">${months.map((m) => `<span>${m}</span>`).join('')}</div>
                    <div class="scrub__track">
                        <i class="scrub__fill" data-fill></i>
                        ${Array.from({ length: 13 }, (_, i) => `<span class="scrub__tick" style="left:${(i / 12 * 100).toFixed(3)}%"></span>`).join('')}
                        <span class="scrub__head" data-head style="left:100%"></span>
                        <span class="scrub__tag" data-tag style="left:100%">${esc(d.period.end)}</span>
                    </div>
                </div>
                <div class="s-sp"></div>
                <p class="big intro-year" data-year>${d.edition}</p>
                <h1 class="t" style="margin-top:4cqw">${d.period.key === 'all'
                    ? mask(L('Tutto il tuo tempo,', 'All your time,'), 1900) + mask(`<span class="ac">${L('riavvolto.', 'rewound.')}</span>`, 2020)
                    : mask(L('Il tuo ultimo anno,', 'Your last year,'), 1900) + mask(`<span class="ac">${L('riavvolto.', 'rewound.')}</span>`, 2020)}</h1>
                <p class="lead r" style="--d:2500ms;margin-top:4cqw">${d.period.key === 'all'
                    ? L(`Ciao <strong>@${esc(d.user.username)}</strong>. Tutto quello che hai fatto su cripsum.com, dal ${esc(d.period.start)} a oggi.`, `Hi <strong>@${esc(d.user.username)}</strong>. Everything you did on cripsum.com, from ${esc(d.period.start)} until today.`)
                    : L(`Ciao <strong>@${esc(d.user.username)}</strong>. 365 giorni su cripsum.com, dal ${esc(d.period.start)} a oggi. Vediamo com'è andata.`, `Hi <strong>@${esc(d.user.username)}</strong>. 365 days on cripsum.com, from ${esc(d.period.start)} until today. Let's see how it went.`)}</p>
                <div class="s-sp"></div>
                <div class="intro-row">
                    <button type="button" class="intro-play p hit" style="--d:3100ms" data-play>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 4l14 8-14 8z" fill="currentColor"/></svg>
                        ${L('Premi play', 'Press play')}
                    </button>
                    ${choose ? `<div class="pk-seg intro-period hit r" style="--d:3300ms" data-period>
                        <button type="button" data-p="r365" class="${d.period.key === 'r365' ? 'is-on' : ''}">${L('Ultimo anno', 'Last year')}</button>
                        <button type="button" data-p="all" class="${d.period.key === 'all' ? 'is-on' : ''}">${L('Da sempre', 'All time')}</button>
                    </div>` : ''}
                </div>`;
            },
            enter: async (el, api) => {
                const d = api.data;
                RW.odometer(el.querySelector('[data-year]'), String(d.edition), { dur: 3000, delay: 700 });
                const head = el.querySelector('[data-head]');
                const tag = el.querySelector('[data-tag]');
                const fill = el.querySelector('[data-fill]');
                const months = [...el.querySelectorAll('.scrub__months span')];
                const track = el.querySelector('.scrub__track');
                const parse = (x) => { const [g, m, y] = x.split('.').map(Number); return Date.UTC(y, m - 1, g); };
                const d0 = parse(d.period.start);
                const d1 = parse(d.period.end);
                const place = (p) => {
                    head.style.left = (p * 100) + '%';
                    fill.style.transform = `scaleX(${p})`;
                    const tw = tag.offsetWidth / track.offsetWidth * 100;
                    tag.style.left = Math.max(tw / 2, Math.min(100 - tw / 2, p * 100)) + '%';
                    const t = new Date(d0 + (d1 - d0) * p);
                    tag.textContent = String(t.getUTCDate()).padStart(2, '0') + '.' + String(t.getUTCMonth() + 1).padStart(2, '0') + '.' + String(t.getUTCFullYear()).slice(2);
                    months.forEach((m, i) => m.classList.toggle('is-on', i === t.getUTCMonth()));
                };
                // Premium: ultimo anno o da sempre, ricaricando il racconto
                el.querySelectorAll('[data-p]').forEach((b) => b.addEventListener('click', () => {
                    if (b.classList.contains('is-on') || !RW.switchPeriod) return;
                    RW.switchPeriod(b.dataset.p);
                }));
                const btn = el.querySelector('[data-play]');
                btn.addEventListener('click', () => {
                    api.answered();
                    api.player.started = true;
                    api.player.audio.enable();
                    api.next({ transition: 'rewind' });
                }, { once: true });
                place(1);
                if (!RW.reduce) {
                    await api.wait(500);
                    await RW.tween(2800, (e) => place(1 - e), { ease: RW.ease.inOutCubic });
                    months.forEach((m) => m.classList.remove('is-on'));
                    head.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.3)' }, { transform: 'scale(1)' }], { duration: 1400, iterations: Infinity, easing: 'ease-in-out' });
                } else {
                    place(0);
                }
                if (RW.rec) {
                    await api.wait(2600);
                    RW.autoPress(btn);
                }
            },
        },

        chapter({ key: 'c1', num: '01', title: L('Il tuo|tempo', 'Your|time').split('|'), bg: C.paper, fg: C.ink, ac: C.red, music: '1',
            items: (d) => [has(d, 'ore') && L('Ore', 'Hours'), has(d, 'orario') && L('Orari', 'Hours of the day'), has(d, 'calendario') && L('Calendario', 'Calendar'), has(d, 'posti') && L('I tuoi posti', 'Your places')].filter(Boolean) }),

        {
            id: 'quiz-ore', ch: 'c1', bg: C.paper, fg: C.ink, ac: C.red, music: '1', tin: 'flood', wait: true, label: L('Domanda sulle ore', 'Hours question'),
            html: (d) => `
                <p class="k">${mask(L('Domanda', 'Question') + ' ' + RW.quizNo(d, 'quiz-ore'), 0)}</p>
                <h2 class="t t--m" style="margin-top:4cqw">${words(d.period.key === 'all' ? L('Quante ore pensi di aver passato su cripsum.com in tutto?', 'How many hours do you think you have spent on cripsum.com in total?') : L('Quante ore pensi di aver passato su cripsum.com quest\'anno?', 'How many hours do you think you spent on cripsum.com this year?'), 120, 55)}</h2>
                <div class="s-sp"></div>
                <div class="q-opts">${d.time.guesses.map((g, i) => `<button type="button" class="q-opt hit r" style="--d:${950 + i * 120}ms" data-g="${g}">${fmt(g)}<small>${L('ore', 'hours')}</small></button>`).join('')}</div>
                <p class="q-hint fd" style="--d:1700ms;margin-top:5cqw">${L('Tocca una risposta', 'Tap an answer')}</p>`,
            enter: (el, api) => quiz(el, api, {
                selector: '[data-g]',
                autoPick: 0,
                onPick: (b) => { api.player.memo.guessHours = Number(b.dataset.g); },
            }),
        },

        {
            id: 'ore', ch: 'c1', bg: C.red, fg: C.paper, ac: C.ink, music: '1', tin: 'flood', dur: 10000, label: L('Ore passate', 'Hours spent'),
            html: (d, p) => {
                const g = RW.takeVerdict(p, 'guessHours');
                const verdict = g == null ? '' : g === d.time.hours ? L('Esatto!', 'Spot on!') : g < d.time.hours ? L('Molte di più', 'Way more') : L('Un po\' di meno', 'A bit less');
                const films = Math.round(d.time.hours / 2);
                return `
                <p class="k">${mask(L('Tempo passato qui', 'Time spent here'), 0)}</p>
                <div class="s-sp"></div>
                ${verdict ? `<p class="verdict p" style="--d:2900ms">${verdict}</p>` : ''}
                <div style="margin-top:4cqw">${bigN(plural(d.time.hours, L('ora', 'hour'), L('ore', 'hours')), { size: 34, d: 2300 })}</div>
                <p class="lead r" style="--d:2600ms;margin-top:5cqw">${L(`Distribuite su <strong>${d.time.daysActive} giorni</strong>.`, `Spread over <strong>${d.time.daysActive} days</strong>.`)}${films >= 2 ? ' ' + L(`È come guardare ${fmt(films)} film uno dopo l'altro.`, `That's ${fmt(films)} films back to back.`) : ''}</p>
                <div class="s-sp"></div>
                ${chips([
                    d.time.streak > 1 && [d.time.streak + ' ' + L('giorni', 'days'), L('Di fila, il record', 'In a row, your best')],
                    d.time.sessions > 0 && [fmt(d.time.sessions), L('Sessioni', 'Sessions')],
                    d.time.longest && [esc(d.time.longest), L('La più lunga', 'The longest')],
                    [d.time.daysActive, L('Giorni attivi', 'Active days')],
                ], 3300)}`;
            },
            enter: (el, api) => { RW.odometer(el.querySelector('[data-n]'), api.data.time.hours, { dur: 2800, delay: 150 }); },
        },

        {
            id: 'orario', ch: 'c1', bg: C.night, fg: C.paper, ac: C.lime, music: '1', tin: 'shutter', dur: 11500, label: L('Il tuo orario', 'Your hours'),
            html: (d) => {
                const max = Math.max(1, ...d.hours.histogram);
                const night = d.hours.split[0];
                const chrono = d.hours.chrono;
                return `
                <p class="k">${mask(L('Il tuo orario', 'Your hours'), 0)}</p>
                <h2 class="t t--m" style="margin-top:3cqw">${words(L(`Sul sito ti si trova soprattutto alle **${d.hours.peak}.**`, `You are mostly around at **${d.hours.peak}:00.**`), 150, 60)}</h2>
                <div class="s-sp"></div>
                <p class="day__clock fd" style="--d:300ms" data-clock>00:00</p>
                <div class="day__chart" data-chart>
                    <div class="day__band" style="left:0;width:25%"><span>${L('Notte', 'Night')}</span></div>
                    ${d.hours.histogram.map((v, i) => `<i class="hb${i === d.hours.peak ? ' is-peak' : ''}" style="--h:${Math.max(4, Math.round(v / max * 100))}%"></i>`).join('')}
                    <span class="day__head" data-head style="opacity:0"></span>
                    <span class="day__tag" data-tag>${d.hours.peak}:00 · ${L('ora di punta', 'peak hour')}</span>
                </div>
                <div class="day__axis"><span>00</span><span>06</span><span>12</span><span>18</span><span>24</span></div>
                <div class="s-sp"></div>
                <div class="split" data-split>${d.hours.split.map((x) => `<div class="${x.top ? 'is-top' : ''}" style="--w:calc(${x.p}% - .45cqw)"></div>`).join('')}</div>
                <div class="split-l">${d.hours.split.map((x, i) => `<div class="fd" style="--d:${4700 + i * 120}ms"><b class="${x.top ? 'ac' : ''}">${x.p}%</b><span>${x.label}</span><small>${x.range}</small></div>`).join('')}</div>
                <p class="lead r" style="--d:5400ms;margin-top:4cqw">${RW.chronoLine(chrono, night.p)}</p>`;
            },
            enter: async (el, api) => {
                const h = api.data.hours;
                const bars = [...el.querySelectorAll('.hb')];
                const head = el.querySelector('[data-head]');
                const clock = el.querySelector('[data-clock]');
                const chart = el.querySelector('[data-chart]');
                const tag = el.querySelector('[data-tag]');
                const START = 700;
                const SWEEP = 3600;
                const placeTag = () => {
                    const pr = bars[h.peak].getBoundingClientRect();
                    const cr = chart.getBoundingClientRect();
                    const k = chart.offsetWidth / cr.width;
                    const tw = tag.offsetWidth;
                    tag.style.left = Math.min(chart.offsetWidth - tw, Math.max(0, (pr.left - cr.left + pr.width / 2) * k - tw / 2)) + 'px';
                    tag.style.top = ((pr.top - cr.top) * k - tag.offsetHeight - 10) + 'px';
                };
                if (RW.reduce) {
                    bars.forEach((b) => { b.style.transform = 'none'; });
                    clock.textContent = h.peak + ':00';
                    placeTag();
                    tag.style.opacity = 1;
                    return;
                }
                bars.forEach((b, i) => {
                    b.animate([{ transform: 'scaleY(0)' }, { transform: 'scaleY(1)' }], { duration: 700, delay: START + SWEEP * ((i + .5) / 24), easing: BACK, fill: 'both' });
                });
                head.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 300, delay: START, fill: 'forwards' });
                RW.tween(SWEEP, (e) => {
                    head.style.left = (e * 100) + '%';
                    const mins = Math.min(1439, Math.floor(e * 1440));
                    clock.textContent = String(Math.floor(mins / 60)).padStart(2, '0') + ':' + String(mins % 60).padStart(2, '0');
                }, { delay: START, ease: RW.ease.linear });
                await api.wait(START + SWEEP + 200);
                head.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 400, fill: 'forwards' });
                clock.textContent = h.peak + ':00';
                clock.animate([{ transform: 'scale(1.08)', color: C.lime }, { transform: 'none', color: C.paper }], { duration: 900, easing: OUT });
                placeTag();
                tag.animate([{ opacity: 0, transform: 'translateY(3cqw) scale(.7)' }, { opacity: 1, transform: 'none' }], { duration: 650, easing: BACK, fill: 'forwards' });
                bars[h.peak].animate([{ transform: 'scaleY(1)' }, { transform: 'scaleY(1.08)' }, { transform: 'scaleY(1)' }], { duration: 700, easing: OUT });
                el.querySelectorAll('[data-split] > div').forEach((s, i) => {
                    s.animate([{ transform: 'scaleX(0)', opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 800, delay: 500 + i * 140, easing: OUT, fill: 'both' });
                });
            },
        },

        {
            id: 'calendario', ch: 'c1', bg: C.ink, fg: C.paper, ac: C.lime, music: '1', tin: 'flood', dur: 11000, label: L('Il tuo calendario', 'Your calendar'),
            html: (d) => {
                const cal = d.calendar;
                const b = cal.busiest;
                return `
                <p class="k">${mask(L('Il tuo calendario', 'Your calendar'), 0)}</p>
                <h2 class="t t--m" style="margin-top:3cqw">${words(L(`**${cal.active}** giorni su 365.`, `**${cal.active}** days out of 365.`), 150, 70)}</h2>
                <p class="lead r" style="--d:600ms;margin-top:2.4cqw">${L('Ogni quadratino è un giorno: più è acceso, più ci sei stato.', 'Every square is a day: the brighter, the longer you stayed.')}</p>
                <div class="s-sp"></div>
                <div class="cal" data-wrap>${cal.blocks.map((m) => `<div class="cal-m"><span>${m.name}</span><div class="cal-g">${'<i class="x"></i>'.repeat(m.offset)}${m.levels.map((v, i) => `<i class="l${v}${m.best === i ? ' is-best' : ''}"></i>`).join('')}</div></div>`).join('')}<span class="heat-pin" data-pin></span></div>
                <div class="s-sp"></div>
                ${b ? `<div data-busy style="opacity:0">
                    <p class="k">${L('Il giorno più intenso', 'Your busiest day')}</p>
                    <h3 class="t" style="margin-top:2cqw">${esc(b.date)}</h3>
                    <p class="lead" style="margin-top:2cqw">${L(`<strong>${esc(b.time)}</strong> sul sito`, `<strong>${esc(b.time)}</strong> on the site`)}${b.actions ? L(` e ${fmt(b.actions)} cose fatte in un giorno solo.`, ` and ${fmt(b.actions)} things done in a single day.`) : '.'}${b.inStreak ? ' ' + L(`Era dentro la tua serie record di <strong>${d.time.streak} giorni</strong>.`, `Right in the middle of your <strong>${d.time.streak}-day</strong> streak.`) : ''}</p>
                </div>` : ''}`;
            },
            enter: async (el, api) => {
                el.querySelectorAll('.cal-m').forEach((m, mi) => {
                    m.querySelector('span').animate([{ opacity: 0 }, { opacity: 1 }], { duration: 500, delay: 700 + mi * 160, fill: 'both' });
                    m.querySelectorAll('i').forEach((c, i) => {
                        c.animate([{ transform: 'scale(0)', opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 380, delay: 700 + mi * 160 + i * 9, easing: OUT, fill: 'both' });
                    });
                });
                const best = el.querySelector('.cal i.is-best');
                const busy = el.querySelector('[data-busy]');
                if (!best || !busy) return;
                await api.wait(700 + 12 * 160 + 700);
                const wrap = el.querySelector('[data-wrap]');
                const pin = el.querySelector('[data-pin]');
                const br = best.getBoundingClientRect();
                const wr = wrap.getBoundingClientRect();
                const k = wrap.offsetWidth / wr.width;
                pin.style.left = ((br.left - wr.left + br.width / 2) * k) + 'px';
                pin.style.top = ((br.top - wr.top + br.height / 2) * k) + 'px';
                best.animate([{ transform: 'scale(1)' }, { transform: 'scale(2.4)' }, { transform: 'scale(1.5)' }], { duration: 900, easing: OUT, fill: 'forwards' });
                pin.animate([{ opacity: 0, transform: 'scale(3)' }, { opacity: 1, transform: 'scale(1)' }], { duration: 700, easing: OUT, fill: 'forwards' });
                busy.animate([{ opacity: 0, transform: 'translateY(6cqw)' }, { opacity: 1, transform: 'none' }], { duration: 1000, delay: 300, easing: OUT, fill: 'forwards' });
            },
        },

        {
            id: 'mesi', ch: 'c1', bg: C.paper, fg: C.ink, ac: C.red, music: '1', tin: 'flood', dur: 10000, label: L('Il mese migliore', 'Best month'),
            html: (d) => {
                const m = d.months;
                const max = Math.max(1, ...m.bars.map((b) => b.hours));
                return `
                <p class="k">${mask(L('Il tuo mese migliore', 'Your best month'), 0)}</p>
                <h2 class="t t--xl" style="margin-top:3cqw">${mask(esc(m.best.name), 2350)}</h2>
                <p class="lead r" style="--d:2700ms;margin-top:3cqw">${L(`<strong>${m.best.hours} ore</strong> in un mese solo.`, `<strong>${m.best.hours} hours</strong> in a single month.`)}${m.best.summer ? ' ' + L('Le vacanze si vedono.', 'Summer holidays, clearly.') : ''}</p>
                <div class="s-sp"></div>
                <div class="months-wrap"><div class="months">${m.bars.map((b) => `<div class="mo${b.best ? ' is-best' : ''}"><i style="--h:${Math.max(2, Math.round(b.hours / max * 100))}%"></i><span>${esc(b.label)}</span></div>`).join('')}</div><span class="mo-flag" data-flag style="opacity:0">${m.best.hours} h</span></div>
                <div class="s-sp"></div>
                ${m.calm ? `<p class="small fd" style="--d:3400ms">${L(`Il mese più tranquillo: ${esc(m.calm.name)}, ${m.calm.hours} ore.`, `Your quietest month: ${esc(m.calm.name)}, ${m.calm.hours} hours.`)}</p>` : ''}`;
            },
            enter: async (el, api) => {
                el.querySelectorAll('.mo i').forEach((b, i) => {
                    const best = b.parentElement.classList.contains('is-best');
                    b.animate([{ transform: 'scaleY(0)' }, { transform: 'scaleY(1)' }], { duration: best ? 1300 : 900, delay: best ? 1500 : 350 + i * 80, easing: best ? BACK : OUT, fill: 'both' });
                });
                const best = el.querySelector('.mo.is-best i');
                if (!best) return;
                await api.wait(2400);
                const flag = el.querySelector('[data-flag]');
                const wrapEl = el.querySelector('.months-wrap');
                const wrap = wrapEl.getBoundingClientRect();
                const r = best.getBoundingClientRect();
                const k = wrapEl.offsetWidth / wrap.width;
                flag.style.left = ((r.left + r.width / 2 - wrap.left) * k) + 'px';
                flag.style.top = ((r.top - wrap.top) * k) + 'px';
                flag.animate([{ opacity: 0, transform: 'translate(-50%, -60%) scale(.5)' }, { opacity: 1, transform: 'translate(-50%, -130%) scale(1)' }], { duration: 700, easing: BACK, fill: 'forwards' });
            },
        },

        {
            id: 'posti', ch: 'c1', bg: C.red, fg: C.paper, ac: C.ink, music: '1', tin: 'shutter', dur: 10500, label: L('I tuoi posti', 'Your places'),
            html: (d) => {
                const max = Math.max(1, d.pages[0].hours);
                const top = d.pages[0];
                return `
                <p class="k">${mask(L('Dove sei stato', 'Where you hung out'), 0)}</p>
                <h2 class="t" style="margin-top:3cqw">${mask(L('Le tue zone', 'Your favourite'), 100)}${mask(L('preferite', 'spots'), 180)}</h2>
                <div class="s-sp"></div>
                <ol class="top" data-top>${d.pages.map((x, i) => `<li><span class="top__n">${i + 1}</span><div class="top__b"><b>${esc(x.name)}</b><span class="top__bar"><i style="--w:${Math.max(3, Math.round(x.hours / max * 100))}%"></i></span></div><span class="top__v">${x.hours} h</span></li>`).join('')}</ol>
                <div class="s-sp"></div>
                <p class="lead r" style="--d:4300ms">${L(`Il tuo posto è <strong>${esc(top.name)}</strong>: ${top.hours} ore.`, `Your place is <strong>${esc(top.name)}</strong>: ${top.hours} hours.`)}${top.hours >= 48 ? ' ' + L(`Più di ${Math.floor(top.hours / 24)} giorni interi.`, `Over ${Math.floor(top.hours / 24)} full days.`) : ''}</p>`;
            },
            enter: (el) => {
                const rows = [...el.querySelectorAll('.top li')];
                rows.forEach((li, i) => {
                    const delay = 700 + (rows.length - 1 - i) * 520;
                    li.animate([{ opacity: 0, transform: 'translateX(30cqw)' }, { opacity: 1, transform: 'none' }], { duration: 900, delay, easing: OUT, fill: 'both' });
                    li.querySelector('.top__bar i').animate([{ transform: 'scaleX(0)' }, { transform: 'scaleX(1)' }], { duration: 1000, delay: delay + 250, easing: OUT, fill: 'both' });
                });
            },
        },

        chapter({ key: 'c2', num: '02', title: L('Le tue|pull', 'Your|pulls').split('|'), bg: C.ink, fg: C.paper, ac: C.lime, music: '4',
            items: (d) => [has(d, 'pull') && 'Lootbox', has(d, 'colpo') && L('Il colpo grosso', 'The big hit'), has(d, 'collezione') && L('Collezione', 'Collection'), has(d, 'eventi') && L('Eventi live', 'Live events')].filter(Boolean) }),

        {
            id: 'pull', ch: 'c2', bg: C.ink, fg: C.paper, ac: C.lime, music: '4', tin: 'flood', dur: 10000, cls: 's--pulls', label: 'Pull',
            html: (d) => `
                <div class="rain" data-rain></div>
                <p class="k">${mask(L('Lootbox e gacha', 'Lootboxes and gacha'), 0)}</p>
                <div class="s-sp"></div>
                <p class="big" data-n style="--big:31cqw"></p>
                <h2 class="t" style="margin-top:2cqw">${mask(plural(d.gacha.pulls, L('pull aperta.', 'pull opened.'), L('pull aperte.', 'pulls opened.')), 2200)}</h2>
                <p class="lead r" style="--d:2700ms;margin-top:4cqw">${d.gacha.fresh ? L(`Di cui <strong>${d.gacha.fresh}</strong> personaggi nuovi.`, `<strong>${d.gacha.fresh}</strong> of them were new characters.`) : ''}${d.gacha.spent ? (d.gacha.fresh ? ' ' : '') + (d.gacha.shards ? L(`Per farlo hai speso <strong>${fmt(d.gacha.spent)} Godos</strong>, Shards comprese.`, `It cost you <strong>${fmt(d.gacha.spent)} Godos</strong>, Shards included.`) : L(`Per farlo hai speso <strong>${fmt(d.gacha.spent)} Godos</strong>.`, `It cost you <strong>${fmt(d.gacha.spent)} Godos</strong>.`)) : ''}</p>
                <div class="s-sp"></div>
                ${chips([
                    d.gacha.pityMax > 0 && [d.gacha.pityMax, L('Pity più alto', 'Highest pity')],
                    (d.gacha.won + d.gacha.lost) > 0 && [L(`${d.gacha.won} su ${d.gacha.won + d.gacha.lost}`, `${d.gacha.won} of ${d.gacha.won + d.gacha.lost}`), L('50/50 vinti', '50/50s won')],
                ], 3300)}`,
            enter: (el, api) => {
                RW.odometer(el.querySelector('[data-n]'), api.data.gacha.pulls, { dur: 2700, delay: 100 });
                if (RW.reduce) return;
                const rain = el.querySelector('[data-rain]');
                const rnd = seeded(7);
                const cols = ['#9ca3af', '#9ca3af', '#9ca3af', '#9ca3af', '#38bdf8', '#38bdf8', '#c084fc', '#fbbf24'];
                const H = el.clientHeight;
                for (let i = 0; i < 30; i++) {
                    const c = document.createElement('i');
                    c.style.setProperty('--c', cols[Math.floor(rnd() * cols.length)]);
                    c.style.left = (rnd() * 88) + '%';
                    rain.appendChild(c);
                    const rot = (rnd() - .5) * 140;
                    c.animate([
                        { transform: `translateY(-30cqw) rotate(${rot * .3}deg)` },
                        { transform: `translateY(${H + 60}px) rotate(${rot}deg)` },
                    ], { duration: 1500 + rnd() * 900, delay: rnd() * 2300, easing: 'cubic-bezier(.45,0,.85,.55)', fill: 'both' });
                }
            },
        },

        {
            id: 'colpo', ch: 'c2', bg: C.ink, fg: C.paper, ac: C.gold, music: '4', tin: 'dip', dur: 13000, label: L('Il colpo grosso', 'The big hit'),
            onBuild: (el, api) => { el.style.setProperty('--ac', api.data.rarest.color); },
            html: (d) => `
                <p class="k">${mask(L('Il colpo grosso', 'The big hit'), 0)}</p>
                <div class="s-sp"></div>
                <div class="pack-stage" data-stage style="--rc:${d.rarest.color}">
                    <div class="burst-ring" data-ring></div>
                    <div class="rays" data-rays>${Array.from({ length: 18 }, () => '<i></i>').join('')}</div>
                    <div class="pack-card" data-card style="transform:rotateY(180deg)">
                        <div class="pack-card__face">${d.rarest.img ? `<img src="${esc(d.rarest.img)}" alt="">` : ''}<span class="pack-card__tag">${esc(d.rarest.rarityLabel)}</span><div class="pack-card__foil" data-foil></div></div>
                        <div class="pack-card__back"><img src="/img/amongus-logo.jpg" alt=""></div>
                    </div>
                    <div class="pack" data-pack>
                        <div class="pack__body">
                            <div class="pack__stripe"></div>
                            <div><img class="pack__logoimg" src="/img/amongus-logo.jpg" alt=""><div class="pack__name" style="margin-top:2.6cqw">${L('Bustina', 'Pack')}<br>Rewind ${d.edition}</div></div>
                            <div class="pack__stripe pack__stripe--c"></div>
                        </div>
                        <div class="pack__top" data-top></div>
                    </div>
                    <div class="pack__seam" data-seam></div>
                </div>
                <div class="s-sp"></div>
                <div data-info style="min-height:44cqw;--rc:${d.rarest.color}"></div>`,
            enter: async (el, api) => {
                const r = api.data.rarest;
                const stage = el.querySelector('[data-stage]');
                const pack = el.querySelector('[data-pack]');
                const top = el.querySelector('[data-top]');
                const seam = el.querySelector('[data-seam]');
                const card = el.querySelector('[data-card]');
                const info = el.querySelector('[data-info]');
                const showInfo = () => {
                    info.innerHTML = `
                        <span class="rar-pill p" style="--d:0ms">${esc(r.rarityLabel)}</span>
                        <h2 class="t" style="margin-top:3cqw">${mask(esc(r.name), 150)}</h2>
                        <p class="lead r" style="--d:450ms;margin-top:2.6cqw">${r.pity ? L(`Uscito con solo <strong>${r.pity}</strong> di pity, il ${esc(r.date)}.`, `Pulled at just <strong>${r.pity}</strong> pity, on ${esc(r.date)}.`) : L(`Arrivato il ${esc(r.date)}.`, `Arrived on ${esc(r.date)}.`)} ${r.top ? L('Il pezzo più raro della tua collezione.', 'The rarest piece in your collection.') : (api.data.period.key === 'all' ? L('Il pull più fortunato di sempre.', 'Your luckiest pull ever.') : L('Il pull più fortunato del tuo anno.', 'The luckiest pull of your year.'))}</p>`;
                };
                if (RW.reduce) {
                    pack.style.display = 'none';
                    seam.style.display = 'none';
                    card.style.transform = 'none';
                    showInfo();
                    return;
                }
                await stage.animate([
                    { transform: 'translateY(-130cqw) rotate(-10deg)' },
                    { transform: 'translateY(0) rotate(0deg)' },
                ], { duration: 1000, easing: 'cubic-bezier(.2,1.25,.4,1)', fill: 'both' }).finished;
                await api.wait(250);
                pack.animate([
                    { transform: 'rotate(0)' }, { transform: 'rotate(-2deg)' }, { transform: 'rotate(2deg)' },
                    { transform: 'rotate(-3.5deg)' }, { transform: 'rotate(3.5deg)' }, { transform: 'rotate(-5deg) scale(1.02)' },
                    { transform: 'rotate(5deg) scale(1.03)' }, { transform: 'rotate(0) scale(1.03)' },
                ], { duration: 900, easing: 'ease-in-out', fill: 'forwards' });
                await seam.animate([{ transform: 'scaleX(0)' }, { transform: 'scaleX(1)' }], { duration: 900, easing: 'cubic-bezier(.6,0,.3,1)', fill: 'forwards' }).finished;
                RW.shake(.7);
                top.animate([{ transform: 'none', opacity: 1 }, { transform: 'translate(36cqw, -46cqw) rotate(42deg)', opacity: 0 }], { duration: 900, easing: 'cubic-bezier(.2,.7,.3,1)', fill: 'forwards' });
                seam.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 500, delay: 200, fill: 'forwards' });
                await api.wait(200);
                await card.animate([{ transform: 'translateY(0) rotateY(180deg)' }, { transform: 'translateY(-52%) rotateY(180deg)' }], { duration: 900, easing: OUT, fill: 'forwards' }).finished;
                pack.animate([{ transform: 'rotate(0) scale(1.03)', opacity: 1 }, { transform: 'translateY(140%) rotate(8deg) scale(1)', opacity: 0 }], { duration: 900, easing: 'cubic-bezier(.55,0,.85,.4)', fill: 'forwards' });
                const flip = card.animate([
                    { transform: 'translateY(-52%) rotateY(180deg) scale(1)' },
                    { transform: 'translateY(-24%) rotateY(275deg) scale(1.18)', offset: .5 },
                    { transform: 'translateY(0) rotateY(360deg) scale(1.08)' },
                ], { duration: 1500, easing: 'cubic-bezier(.35,0,.15,1)', fill: 'forwards' });
                await api.wait(820);
                const rays = [...el.querySelectorAll('[data-rays] i')];
                rays.forEach((ray, i) => {
                    const a = i * (360 / rays.length);
                    ray.animate([
                        { transform: `rotate(${a}deg) translateY(20cqw) scaleY(0)`, opacity: 1 },
                        { transform: `rotate(${a}deg) translateY(34cqw) scaleY(1)`, opacity: 1, offset: .35 },
                        { transform: `rotate(${a}deg) translateY(58cqw) scaleY(0)`, opacity: 0 },
                    ], { duration: 1100, easing: OUT, fill: 'forwards' });
                });
                el.querySelector('[data-ring]').animate([{ transform: 'scale(.3)', opacity: 1 }, { transform: 'scale(2.6)', opacity: 0 }], { duration: 1200, easing: OUT, fill: 'forwards' });
                RW.shake(1);
                await flip.finished;
                el.querySelector('[data-foil]').animate([{ backgroundPosition: '130% 0' }, { backgroundPosition: '-30% 0' }], { duration: 2600, iterations: Infinity, easing: 'ease-in-out' });
                showInfo();
                card.animate([
                    { transform: 'translateY(0) rotateY(360deg) scale(1.08) rotateX(0deg)' },
                    { transform: 'translateY(-1.5cqw) rotateY(370deg) scale(1.08) rotateX(4deg)' },
                    { transform: 'translateY(0) rotateY(352deg) scale(1.08) rotateX(-3deg)' },
                    { transform: 'translateY(0) rotateY(360deg) scale(1.08) rotateX(0deg)' },
                ], { duration: 5200, iterations: Infinity, easing: 'ease-in-out' });
            },
        },

        {
            id: 'quiz-pg', ch: 'c2', bg: C.orange, fg: C.ink, ac: C.ink, music: '4', tin: 'blade', wait: true, label: L('Domanda sul personaggio', 'Character question'),
            html: (d) => `
                <p class="k">${mask(L('Domanda', 'Question') + ' ' + RW.quizNo(d, 'quiz-pg'), 0)}</p>
                <h2 class="t t--m" style="margin-top:4cqw">${words(L('Chi ti è uscito più volte dalle lootbox?', 'Who did you pull the most from lootboxes?'), 120, 55)}</h2>
                <div class="s-sp"></div>
                <div class="q-portraits">${d.mostPulled.choices.map((c, i) => `<button type="button" class="q-por hit r" style="--d:${900 + i * 130}ms" data-pick="${i}">${c.img ? `<img src="${esc(c.img)}" alt="">` : '<span class="q-por__blank"></span>'}<span>${esc(c.name)}</span></button>`).join('')}</div>
                <div class="s-sp"></div>
                <p class="q-hint fd" style="--d:1700ms">${L('Tocca un ritratto', 'Tap a portrait')}</p>`,
            enter: (el, api) => quiz(el, api, {
                selector: '[data-pick]',
                autoPick: 0,
                onPick: (b) => {
                    api.player.memo.pickedChar = api.data.mostPulled.choices[Number(b.dataset.pick)];
                    api.player.memo.morphFrom = b.querySelector('img');
                },
            }),
        },

        {
            id: 'compagno', ch: 'c2', bg: C.ink, fg: C.paper, ac: C.orange, music: '4', tin: 'flood', dur: 9000, label: L('Il personaggio più uscito', 'Most pulled character'),
            html: (d, p) => {
                const pick = RW.takeVerdict(p, 'pickedChar');
                const m = d.mostPulled;
                const verdict = !pick ? '' : pick.right ? L('Esatto!', 'Spot on!') : L('Era', 'It was') + ' ' + m.name;
                const flying = pick && pick.right && p.memo.morphFrom && !RW.reduce && m.img;
                return `
                <p class="k">${mask(L('Il tuo compagno fisso', 'Your constant companion'), 0)}</p>
                ${verdict ? `<p class="verdict p" style="--d:1500ms;margin-top:3cqw">${esc(verdict)}</p>` : ''}
                <div class="s-sp"></div>
                <div class="char-big">${m.img ? `<img src="${esc(m.img)}" alt="" data-target${flying ? ' style="visibility:hidden"' : ''}>` : '<span class="char-big__blank" data-target></span>'}
                    <div class="stamp-n p" style="--d:1300ms"><div><b data-n></b><small>${L('volte', 'times')}</small></div></div></div>
                <div class="s-sp"></div>
                <h2 class="t" style="margin-top:4cqw">${mask(esc(m.name), 800)}</h2>
                <p class="lead r" style="--d:1150ms;margin-top:2.6cqw">${L(`Ti è uscito <strong>${m.times} volte</strong>. Ormai siete parenti.`, `You pulled it <strong>${m.times} times</strong>. Practically family by now.`)}</p>`;
            },
            onBuild: (el, api) => {
                const memo = api.player.memo;
                const target = el.querySelector('[data-target]');
                if (target && target.style.visibility === 'hidden') RW.morph(memo.morphFrom, target, { dur: 1250 });
                memo.morphFrom = null;
            },
            enter: (el, api) => {
                const target = el.querySelector('[data-target]');
                if (target && target.style.visibility !== 'hidden' && !RW.reduce) {
                    target.animate([{ transform: 'scale(.6) rotate(-6deg)', opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 1100, easing: OUT, fill: 'both' });
                }
                RW.odometer(el.querySelector('[data-n]'), api.data.mostPulled.times, { dur: 1600, delay: 1400 });
            },
        },

        {
            id: 'collezione', ch: 'c2', bg: C.paper, fg: C.ink, ac: C.red, music: '4', tin: 'shutter', dur: 10000, label: L('La tua collezione', 'Your collection'),
            html: (d) => {
                const c = d.collection;
                return `
                <p class="k">${mask(L('La tua collezione', 'Your collection'), 0)}</p>
                <div style="margin-top:3cqw">${bigN('%', { size: 32, d: 1900 })}</div>
                <p class="lead r" style="--d:2100ms;margin-top:3cqw">${L(`Hai <strong>${fmt(c.owned)}</strong> personaggi su ${fmt(c.catalogue)}.`, `You own <strong>${fmt(c.owned)}</strong> characters out of ${fmt(c.catalogue)}.`)}${c.fresh ? ' ' + L(`<strong>${c.fresh}</strong> sono arrivati ${d.period.key === 'all' ? 'in questo periodo' : 'quest\'anno'}.`, `<strong>${c.fresh}</strong> arrived ${d.period.key === 'all' ? 'in this period' : 'this year'}.`) : ''}</p>
                <div class="s-sp"></div>
                <div class="rar">${c.rarities.map((r) => `<div class="rar__row"><span class="rar__l">${esc(r.label)}</span><span class="rar__bar"><i style="--w:${r.of && r.n ? Math.max(2, Math.round(r.n / r.of * 100)) : 0}%;--c:${r.color}"></i></span><span class="rar__v">${r.n}/${r.of}</span></div>`).join('')}</div>
                <div class="s-sp"></div>`;
            },
            enter: (el, api) => {
                RW.odometer(el.querySelector('[data-n]'), api.data.collection.completion, { dur: 2000, delay: 200 });
                el.querySelectorAll('.rar__row').forEach((row, i) => {
                    row.animate([{ opacity: 0, transform: 'translateY(4cqw)' }, { opacity: 1, transform: 'none' }], { duration: 800, delay: 1200 + i * 120, easing: OUT, fill: 'both' });
                    row.querySelector('.rar__bar i').animate([{ transform: 'scaleX(0)' }, { transform: 'scaleX(1)' }], { duration: 1100, delay: 1400 + i * 120, easing: OUT, fill: 'both' });
                });
            },
        },

        {
            id: 'eventi', ch: 'c2', bg: C.ink, fg: C.paper, ac: C.lime, music: '4', tin: 'flood', dur: 10000, label: L('Eventi live', 'Live events'),
            html: (d) => {
                const e = d.events;
                const cols = [C.gold, C.teal, C.lime, C.orange];
                const shown = e.list.slice(-4);
                return `
                <p class="k">${mask(L('Eventi live', 'Live events'), 0)}</p>
                <h2 class="t t--m" style="margin-top:3cqw">${words(L(`Hai partecipato a **${e.joined}** **${plural(e.joined, 'evento.', 'eventi.')}**`, `You took part in **${e.joined}** **${plural(e.joined, 'event.', 'events.')}**`), 150, 60)}</h2>
                <div class="s-sp"></div>
                <div class="evs" data-evs style="height:${shown.length > 1 ? (shown.length - 1) * 17 + 26 : 26}cqw">${shown.map((x, i) => `<div class="ev" style="--c:${cols[i % 4]};top:${i * 17}cqw"><span class="ev__when">${esc(x.when)}</span><b>${esc(x.name)}</b><span class="ev__no">${String(i + 1).padStart(2, '0')}</span></div>`).join('')}</div>
                <div class="s-sp"></div>
                ${chips([
                    e.free > 0 && [e.free, L('Pull gratis', 'Free pulls')],
                    e.rare > 0 && [e.rare, L('Drop rari', 'Rare drops')],
                    e.saved > 0 && [fmt(e.saved), L('Godos risparmiati', 'Godos saved')],
                    e.held > 0 && [L(`${e.joined} su ${e.held}`, `${e.joined} of ${e.held}`), L('Eventi del periodo', 'Events in the period')],
                ], 3200)}`;
            },
            enter: (el) => {
                el.querySelectorAll('.ev').forEach((c, i) => {
                    const r = [-3, 2, -1.5, 1][i % 4];
                    c.animate([{ transform: `translateX(110cqw) rotate(${r * 4}deg)` }, { transform: `rotate(${r}deg)` }], { duration: 1000, delay: 600 + i * 300, easing: 'cubic-bezier(.2,1.1,.35,1)', fill: 'both' });
                });
            },
        },

        chapter({ key: 'c3', num: '03', title: [L('Gioco', 'Games')], bg: C.lime, fg: C.ink, ac: C.ink, music: '7',
            items: (d) => [has(d, 'godo') && 'GODO!', has(d, 'torre') && L('La Torre', 'The Tower'), has(d, 'duelli') && L('Duelli', 'Duels'), has(d, 'dle') && 'Cripsumdle', has(d, 'pullspot') && 'Pullspot', has(d, 'animespot') && 'Animespot'].filter(Boolean) }),

        {
            id: 'quiz-gioco', ch: 'c3', bg: C.ink, fg: C.paper, ac: C.lime, music: '7', tin: 'flood', wait: true, label: L('Domanda sul gioco', 'Game question'),
            html: (d) => `
                <p class="k">${mask(L('Domanda', 'Question') + ' ' + RW.quizNo(d, 'quiz-gioco'), 0)}</p>
                <h2 class="t t--m" style="margin-top:4cqw">${words(L('A cosa hai giocato di più?', 'What did you play the most?'), 120, 60)}</h2>
                <div class="s-sp"></div>
                <div class="q-opts">${d.games.choices.map((c, i) => `<button type="button" class="q-opt q-opt--row hit r" style="--d:${800 + i * 120}ms" data-game="${esc(c.id)}"><b>${esc(c.name)}</b><small>${esc(c.sub)}</small></button>`).join('')}</div>
                <div class="s-sp"></div>`,
            enter: (el, api) => quiz(el, api, {
                selector: '[data-game]',
                autoPick: 0,
                onPick: (b) => { api.player.memo.pickedGame = b.dataset.game; },
            }),
        },

        {
            id: 'godo', ch: 'c3', bg: C.red, fg: C.paper, ac: C.lime, music: '7', tin: 'flood', dur: 10500, label: 'GODO!',
            html: (d, p) => {
                const g = d.games.godo;
                const pick = RW.takeVerdict(p, 'pickedGame');
                const cards = [
                    { v: g.won, l: L('mani vinte', 'hands won'), c: C.lime },
                    { v: g.calls, l: L('GODO! chiamati', 'GODO! calls'), c: C.paper },
                    { v: g.chain, l: L('catena più lunga', 'longest chain'), c: C.teal },
                ];
                return `
                <div style="display:flex;justify-content:space-between;align-items:center">
                    <p class="k">${mask(pick ? L('Il tuo gioco', 'Your game') : 'GODO!', 0)}</p>
                    ${pick ? `<p class="verdict p" style="--d:500ms;transform:rotate(3deg)">${pick === 'godo' ? L('Indovinato', 'You got it') : L('Era questo', 'It was this one')}</p>` : ''}
                </div>
                <h2 class="godo-logo" style="margin-top:3cqw">${mask('GODO!', 2400)}</h2>
                <p class="lead r" style="--d:2800ms;margin-top:3cqw">${L(`Hai vinto <strong>${g.won} ${plural(g.won, 'mano', 'mani')} su ${g.hands}</strong>.`, `You won <strong>${g.won} ${plural(g.won, 'hand', 'hands')} out of ${g.hands}</strong>.`)}${g.catches ? ' ' + L(`Hai beccato <strong>${g.catches} ${plural(g.catches, 'persona', 'persone')}</strong> che si erano scordate di dire GODO!`, `You caught <strong>${g.catches} ${plural(g.catches, 'player', 'players')}</strong> who forgot to call GODO!`) : ''}</p>
                <div class="s-sp"></div>
                <div class="deal" data-deal>${cards.map((c) => `<div class="gcard" style="--c:${c.c};--tc:${C.ink}"><div class="gcard__v">${esc(String(c.v))}</div><div class="gcard__l">${esc(c.l)}</div><span class="gcard__c">G!</span></div>`).join('')}</div>
                <div class="s-sp"></div>`;
            },
            enter: async (el, api) => {
                const cards = [...el.querySelectorAll('.gcard')];
                const n = cards.length;
                const pose = (i) => {
                    const k = i - (n - 1) / 2;
                    return `translate(${k * 27}cqw, ${Math.abs(k) * 4}cqw) rotate(${k * 8}deg)`;
                };
                cards.forEach((c, i) => {
                    c.animate([
                        { transform: 'translate(0, 110cqw) rotate(0deg) scale(.8)' },
                        { transform: 'translate(0, 6cqw) rotate(0deg) scale(1)', offset: .45 },
                        { transform: pose(i) },
                    ], { duration: 1300, delay: 250 + i * 300, easing: 'cubic-bezier(.2,1,.3,1)', fill: 'both' });
                });
                await api.wait(250 + n * 300 + 1200);
                cards.forEach((c, i) => c.animate([{ transform: pose(i) }, { transform: pose(i) + ' translateY(-5cqw) scale(1.05)' }, { transform: pose(i) }], { duration: 650, delay: i * 140, easing: 'ease-in-out' }));
            },
        },

        {
            id: 'torre', ch: 'c3', bg: C.lime, fg: C.ink, ac: C.red, music: '7', tin: 'shutter', dur: 11500, label: L('La Torre', 'The Tower'),
            html: (d, p) => {
                const t = d.games.tower;
                const pick = RW.takeVerdict(p, 'pickedGame');
                // non piu' di 60 piani disegnati: la cima si vede, il resto si intuisce
                const from = Math.max(1, t.best - 59);
                return `
                <div style="display:flex;justify-content:space-between;align-items:center">
                    <p class="k">${mask(L('La Torre', 'The Tower'), 0)}</p>
                    ${pick ? `<p class="verdict p" style="--d:500ms;transform:rotate(3deg)">${pick === 'torre' ? L('Indovinato', 'You got it') : L('Era questo', 'It was this one')}</p>` : ''}
                </div>
                <div class="tower-count" style="margin-top:2cqw"><p class="big" data-floor>${from}</p><span class="unit r" style="--d:200ms">° ${L('piano', 'floor')}</span></div>
                <p class="lead r" style="--d:400ms;margin-top:1cqw">${d.period.key === 'all' ? L('Il punto più alto che hai raggiunto.', 'The highest point you reached.') : L('Il punto più alto che hai raggiunto quest\'anno.', 'The highest point you reached this year.')}</p>
                <div class="tower-win" data-win>
                    <div class="tower" data-tower>${Array.from({ length: t.best - from + 1 }, (_, i) => {
                        const n = from + i;
                        const boss = n % 10 === 0;
                        const topF = n === t.best;
                        return `<div class="fl${boss ? ' is-boss' : ''}${topF ? ' is-top' : ''}"><span>${topF ? L('Piano', 'Floor') + ' ' + n + ' · record' : L('P.', 'F.') + ' ' + n}</span><span>${boss ? 'Boss' : ''}</span></div>`;
                    }).join('')}</div>
                    <div class="flag" data-flag style="opacity:0"></div>
                </div>
                <div style="margin-top:4cqw">${chips([[t.cleared, L(plural(t.cleared, 'Piano superato', 'Piani superati'), plural(t.cleared, 'Floor cleared', 'Floors cleared'))], t.bosses > 0 && [t.bosses + ' boss', L('Battuti', 'Beaten')]], 4600)}</div>`;
            },
            enter: async (el) => {
                const floors = [...el.querySelectorAll('.fl')];
                const tower = el.querySelector('[data-tower]');
                const win = el.querySelector('[data-win]');
                const num = el.querySelector('[data-floor]');
                const n = floors.length;
                const first = Number(num.textContent) || 1;
                const CLIMB = Math.min(3800, 900 + n * 80);
                const START = 450;
                const ease = RW.ease.inOutCubic;
                const inv = (y) => {
                    let lo = 0, hi = 1;
                    for (let k = 0; k < 24; k++) { const mid = (lo + hi) / 2; if (ease(mid) < y) lo = mid; else hi = mid; }
                    return lo;
                };
                floors.forEach((f, i) => {
                    const delay = START + CLIMB * inv(n > 1 ? i / (n - 1) : 1);
                    f.animate([{ opacity: 0, transform: 'translateY(-4cqw) scaleX(.7)' }, { opacity: 1, transform: 'none' }], { duration: 420, delay, easing: BACK, fill: 'both' });
                });
                const k = win.offsetHeight / win.getBoundingClientRect().height;
                const pitchPx = n > 2 ? Math.abs(floors[1].getBoundingClientRect().bottom - floors[2].getBoundingClientRect().bottom) * k : 0;
                const winH = win.offsetHeight;
                const totalH = tower.offsetHeight;
                await RW.tween(CLIMB, (e) => {
                    const shown = 1 + e * (n - 1);
                    num.textContent = Math.max(first, Math.round(first - 1 + shown));
                    const y = Math.max(0, Math.min(totalH - winH * .8, shown * pitchPx - winH * .78));
                    tower.style.transform = `translateY(${y}px)`;
                }, { delay: START, ease });
                const fr = floors[n - 1].getBoundingClientRect();
                const wr = win.getBoundingClientRect();
                const flag = el.querySelector('[data-flag]');
                flag.style.marginLeft = '-.35cqw';
                flag.style.top = ((fr.top - wr.top) * k - flag.offsetHeight) + 'px';
                flag.style.opacity = '1';
                flag.animate([{ transform: 'scaleY(0)' }, { transform: 'scaleY(1)' }], { duration: 700, easing: BACK, fill: 'both' });
                num.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.12)' }, { transform: 'scale(1)' }], { duration: 600, easing: OUT });
                RW.shake(.5);
            },
        },

        {
            id: 'duelli', ch: 'c3', bg: C.ink, fg: C.paper, ac: C.red, music: '7', tin: 'flood', dur: 11000, label: L('Duelli', 'Duels'),
            html: (d, p) => {
                const du = d.games.duels;
                const pick = RW.takeVerdict(p, 'pickedGame');
                const chart = du.rating.length >= 3;
                let svg = '';
                let dot = '';
                let lbl = '';
                if (chart) {
                    const lo = Math.min(du.start ?? du.rating[0], ...du.rating) - 40;
                    const hi = Math.max(...du.rating) + 30;
                    const pts = du.rating.map((v, i) => [i / (du.rating.length - 1) * 300, 140 - (v - lo) / (hi - lo) * 140]);
                    const line = pts.map(([x, y], i) => (i ? 'L' : 'M') + x.toFixed(1) + ' ' + y.toFixed(1)).join(' ');
                    const peakI = du.rating.indexOf(Math.max(...du.rating));
                    const startY = 140 - ((du.start ?? du.rating[0]) - lo) / (hi - lo) * 140;
                    svg = `<svg viewBox="0 0 300 140" preserveAspectRatio="none">
                        <line class="chart__base" x1="0" x2="300" y1="${startY.toFixed(1)}" y2="${startY.toFixed(1)}"/>
                        <path class="chart__area" data-area d="${line} L300 140 L0 140 Z"/>
                        <path class="chart__line" data-line d="${line}"/></svg>`;
                    dot = `<span class="chart__dot" data-dot style="left:${(pts[peakI][0] / 3).toFixed(2)}%;top:${(pts[peakI][1] / 1.4).toFixed(2)}%"></span>`;
                    lbl = du.start != null ? `<span class="chart__lbl" style="left:0;top:calc(${(startY / 1.4).toFixed(2)}% + 1.4cqw)">${L('Partenza', 'Start')} ${fmt(du.start)}</span>` : '';
                }
                return `
                <div style="display:flex;justify-content:space-between;align-items:center">
                    <p class="k">${mask(chart ? L('Duelli classificati', 'Ranked duels') : L('Duelli', 'Duels'), 0)}</p>
                    ${pick ? `<p class="verdict p" style="--d:500ms;transform:rotate(3deg)">${pick === 'duelli' ? L('Indovinato', 'You got it') : L('Era questo', 'It was this one')}</p>` : ''}
                </div>
                <div style="margin-top:3cqw">${bigN(chart ? L('punti', 'points') : plural(du.played, L('partita', 'match'), L('partite', 'matches')), { size: 26, d: 2400 })}</div>
                <p class="lead r" style="--d:2600ms;margin-top:3cqw">${chart ? (du.start != null ? L(`Il tuo picco. Eri partito da <strong>${fmt(du.start)}</strong>.`, `Your peak. You started from <strong>${fmt(du.start)}</strong>.`) : L('Il tuo picco in classificata.', 'Your ranked peak.')) : L(`Ne hai vinte <strong>${du.won}</strong>.`, `You won <strong>${du.won}</strong>.`)}</p>
                <div class="s-sp"></div>
                ${chart ? `<div class="chart" data-chart>${svg}${dot}${lbl}</div><div class="s-sp"></div>` : ''}
                ${chips([
                    du.ranked > 0 && [L(`${du.rankedWon} su ${du.ranked}`, `${du.rankedWon} of ${du.ranked}`), L('Classificate vinte', 'Ranked wins')],
                    du.bot > 0 && [du.bot, L('Contro i bot', 'Against bots')],
                    du.private > 0 && [du.private, L('Private con amici', 'Private with friends')],
                    du.bestStreak > 1 && [du.bestStreak + ' ' + L('di fila', 'in a row'), L('Serie migliore', 'Best streak')],
                ], 3600)}`;
            },
            enter: (el, api) => {
                const du = api.data.games.duels;
                const chart = du.rating.length >= 3;
                RW.odometer(el.querySelector('[data-n]'), chart ? du.peak : du.played, { dur: 2600, delay: 200 });
                if (!chart) return;
                // Linea e area si scoprono insieme da sinistra con un ritaglio sull'SVG.
                // (Con i trattini la linea si fermava prima del picco: il tratto e' in
                // pixel di schermo, non nelle unita' del disegno.) I margini negativi
                // lasciano interi il tratto in cima e il punto.
                el.querySelector('[data-chart] svg').animate([{ clipPath: 'inset(-12% 100% -12% -3%)' }, { clipPath: 'inset(-12% -3% -12% -3%)' }], { duration: 2800, delay: 700, easing: 'cubic-bezier(.45,0,.2,1)', fill: 'both' });
                el.querySelector('[data-dot]').animate([{ opacity: 0, transform: 'scale(0)' }, { opacity: 1, transform: 'scale(1)' }], { duration: 600, delay: 3200, easing: BACK, fill: 'both' });
            },
        },

        {
            id: 'rivale', ch: 'c3', bg: C.lime, fg: C.ink, ac: C.ink, music: '7', tin: 'blade', dur: 9500, label: L('Il tuo rivale', 'Your rival'),
            html: (d) => {
                const r = d.games.rival;
                return `
                <p class="k">${mask(L('Il tuo rivale', 'Your rival'), 0)}</p>
                <h2 class="t t--m" style="margin-top:3cqw">${words(L('C\'è qualcuno che ti ha battuto più di tutti.', 'There\'s someone who beat you more than anyone else.'), 150, 50)}</h2>
                <div class="s-sp"></div>
                <div class="vs" data-vs>
                    <div class="vs__half vs__half--a" data-a><div class="vs__who"><img src="${esc(d.user.avatar)}" alt=""><div><b>${L('Tu', 'You')}</b><small>${L(`l'hai battuto ${r.youBeat} volte`, `you beat them ${r.youBeat} times`)}</small></div></div></div>
                    <div class="vs__half vs__half--b" data-b><div class="vs__who"><img src="${esc(r.avatar)}" alt=""><div><b>@${esc(r.name)}</b><small>${L(`ti ha battuto ${r.beatYou} volte`, `beat you ${r.beatYou} times`)}</small></div></div></div>
                    <div class="vs__mark" data-mark style="opacity:0">VS</div>
                </div>
                <div class="s-sp"></div>
                <p class="lead fd" style="--d:3200ms">${L(`${r.beatYou} a ${r.youBeat} per @${esc(r.name)}.`, `${r.beatYou} to ${r.youBeat} for @${esc(r.name)}.`)} ${L(`Rivincita nel ${d.edition + 1}?`, `Rematch in ${d.edition + 1}?`)}</p>`;
            },
            enter: async (el, api) => {
                const a = el.querySelector('[data-a]');
                const b = el.querySelector('[data-b]');
                const m = el.querySelector('[data-mark]');
                if (RW.reduce) { m.style.opacity = 1; return; }
                a.animate([{ transform: 'translateX(-105%)' }, { transform: 'none' }], { duration: 950, delay: 650, easing: IO, fill: 'both' });
                b.animate([{ transform: 'translateX(105%)' }, { transform: 'none' }], { duration: 950, delay: 650, easing: IO, fill: 'both' });
                a.querySelector('img').animate([{ transform: 'scale(0)' }, { transform: 'none' }], { duration: 700, delay: 1450, easing: BACK, fill: 'both' });
                b.querySelector('img').animate([{ transform: 'scale(0)' }, { transform: 'none' }], { duration: 700, delay: 1550, easing: BACK, fill: 'both' });
                await api.wait(1700);
                m.style.opacity = '';
                await m.animate([{ transform: 'scale(3.2) rotate(-25deg)', opacity: 0 }, { transform: 'scale(1) rotate(-8deg)', opacity: 1 }], { duration: 420, easing: 'cubic-bezier(.3,1.4,.5,1)', fill: 'both' }).finished;
                RW.shake(1.3);
            },
        },

        {
            id: 'dle', ch: 'c3', bg: C.ink, fg: C.paper, ac: C.lime, music: '7', tin: 'flood', dur: 10500, label: 'Cripsumdle',
            html: (d, p) => {
                const c = d.games.cripsumdle;
                const pick = RW.takeVerdict(p, 'pickedGame');
                const cells = c.grid.padEnd(154, '-').slice(0, 154);
                const cls = { w: ' gc--w', f: ' gc--f', l: ' gc--l' };
                return `
                <div style="display:flex;justify-content:space-between;align-items:center">
                    <p class="k">${mask('Cripsumdle', 0)}</p>
                    ${pick ? `<p class="verdict p" style="--d:500ms;transform:rotate(3deg)">${pick === 'cripsumdle' ? L('Indovinato', 'You got it') : L('Era questo', 'It was this one')}</p>` : ''}
                </div>
                <div style="display:flex;align-items:flex-end;gap:3cqw;margin-top:2cqw"><p class="big" data-n style="--big:30cqw">0</p><span class="unit r" style="--d:2600ms;margin-bottom:2.4cqw">${L('vittorie<br>di fila', 'wins<br>in a row')}</span></div>
                <p class="lead r" style="--d:3100ms;margin-top:3cqw">${L(`Su <strong>${c.played} partite</strong> ne hai vinte ${c.won}`, `Out of <strong>${c.played} games</strong> you won ${c.won}`)}${c.daily ? L(`, ${c.daily} nel Giornaliero`, `, ${c.daily} of them Dailies`) : ''}.${c.first ? ' ' + L(`<strong>${c.first}</strong> al primo colpo.`, `<strong>${c.first}</strong> at the first try.`) : ''}</p>
                <div class="s-sp"></div>
                <div class="grid14" data-grid>${[...cells].map((ch) => `<i class="gc${cls[ch] || ''}"></i>`).join('')}</div>
                <div class="legend fd" style="--d:2200ms;margin-top:3.4cqw">
                    <span><i style="background:${C.lime}"></i>${L('Vinta', 'Won')}</span><span><i style="background:${C.paper}"></i>${L('Al primo colpo', 'First try')}</span><span><i style="background:${C.red}"></i>${L('Persa', 'Lost')}</span>
                </div>`;
            },
            enter: async (el, api) => {
                const c = api.data.games.cripsumdle;
                const cells = [...el.querySelectorAll('.gc')];
                cells.forEach((cell, i) => {
                    cell.animate([{ transform: 'rotateX(-90deg)' }, { transform: 'rotateX(0deg)' }], { duration: 560, delay: 250 + (i % 14 + Math.floor(i / 14)) * 34, easing: BACK, fill: 'both' });
                });
                let best = [0, 0];
                let s = 0;
                const g = c.grid;
                for (let i = 0; i <= g.length; i++) {
                    if (i === g.length || g[i] === 'l') {
                        if (i - s > best[1] - best[0]) best = [s, i];
                        s = i + 1;
                    }
                }
                const run = cells.slice(best[0], best[1]).slice(-Math.max(1, c.streak));
                RW.odometer(el.querySelector('[data-n]'), c.streak, { dur: 1700, delay: 1900 });
                await api.wait(1900);
                for (const cell of run) {
                    cell.classList.add('is-streak');
                    cell.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.35)' }, { transform: 'scale(1)' }], { duration: 380, easing: OUT });
                    await api.wait(70);
                }
            },
        },

        {
            id: 'pullspot', ch: 'c3', bg: C.orange, fg: C.ink, ac: C.ink, music: '7', tin: 'shutter', dur: 10000, label: 'Pullspot',
            html: (d, p) => {
                const ps = d.games.pullspot;
                const pick = RW.takeVerdict(p, 'pickedGame');
                return `
                <div style="display:flex;justify-content:space-between;align-items:center">
                    <p class="k">${mask('Pullspot', 0)}</p>
                    ${pick ? `<p class="verdict p" style="--d:500ms;transform:rotate(3deg)">${pick === 'pullspot' ? L('Indovinato', 'You got it') : L('Era questo', 'It was this one')}</p>` : ''}
                </div>
                <div class="s-sp"></div>
                <div class="eq" data-eq>${Array.from({ length: 26 }, () => '<i></i>').join('')}</div>
                <div class="s-sp"></div>
                ${bigN(plural(ps.won, L('indovinato', 'guessed'), L('indovinati', 'guessed')), { size: 30, d: 2300 })}
                <p class="lead r" style="--d:2600ms;margin-top:3cqw">${L(`Su ${ps.played} partite.`, `Out of ${ps.played} games.`)}${ps.best && ps.best.name ? ' ' + (ps.best.tries === 1 ? L(`<strong>${esc(ps.best.name)}</strong> l'hai preso al primo tentativo.`, `You got <strong>${esc(ps.best.name)}</strong> at the first attempt.`) : L(`Il più veloce: <strong>${esc(ps.best.name)}</strong> in ${ps.best.tries} tentativi.`, `Your fastest: <strong>${esc(ps.best.name)}</strong> in ${ps.best.tries} attempts.`)) : ''}</p>
                <div style="margin-top:6cqw">${chips([[ps.rate + '%', L('Partite vinte', 'Games won')], ps.first > 0 && [ps.first, L('Al primo colpo', 'First try')]], 3200)}</div>`;
            },
            enter: (el, api) => {
                RW.odometer(el.querySelector('[data-n]'), api.data.games.pullspot.won, { dur: 2400, delay: 300 });
                if (RW.reduce) return;
                const rnd = seeded(3);
                el.querySelectorAll('.eq i').forEach((b, i) => {
                    const hs = Array.from({ length: 6 }, () => .15 + rnd() * .85);
                    b.animate([{ transform: 'scaleY(.08)' }, ...hs.map((h) => ({ transform: `scaleY(${h.toFixed(2)})` })), { transform: 'scaleY(.08)' }], { duration: 2600 + rnd() * 1400, delay: 200 + i * 30, iterations: Infinity, easing: 'ease-in-out' });
                });
            },
        },

        {
            id: 'animespot', ch: 'c3', bg: C.teal, fg: C.ink, ac: C.ink, music: '7', tin: 'flood', dur: 10500, label: 'Animespot',
            html: (d, p) => {
                const a = d.games.animespot;
                const pick = RW.takeVerdict(p, 'pickedGame');
                return `
                <div style="display:flex;justify-content:space-between;align-items:center">
                    <p class="k">${mask('Animespot', 0)}</p>
                    ${pick ? `<p class="verdict p" style="--d:500ms;transform:rotate(3deg)">${pick === 'animespot' ? L('Indovinato', 'You got it') : L('Era questo', 'It was this one')}</p>` : ''}
                </div>
                <div class="s-sp"></div>
                <div class="disc" data-disc>
                    <div class="disc__vinyl" data-vinyl><div class="disc__label">${d.edition}</div></div>
                    <div class="disc__sleeve" data-sleeve><span>${L('Animespot · lato A', 'Animespot · side A')}</span><b>${L('Le sigle<br>del tuo<br>anno', 'The openings<br>of your<br>year')}</b></div>
                </div>
                <div class="s-sp"></div>
                ${bigN(plural(a.won, L('sigla', 'opening'), L('sigle', 'openings')), { size: 30, d: 2600 })}
                <p class="lead r" style="--d:2900ms;margin-top:3cqw">${L(`Riconosciute su ${a.played}`, `Recognised out of ${a.played}`)}${a.points ? L(`, per <strong>${fmt(a.points)} punti</strong>`, `, for <strong>${fmt(a.points)} points</strong>`) : ''}.${a.best && a.best.name ? ' ' + L(`La più difficile: <strong>${esc(a.best.name)}</strong>${a.best.level ? ', livello ' + esc(a.best.level) : ''}.`, `The hardest: <strong>${esc(a.best.name)}</strong>${a.best.level ? ', ' + esc(a.best.level) + ' level' : ''}.`) : ''}</p>`;
            },
            enter: async (el, api) => {
                RW.odometer(el.querySelector('[data-n]'), api.data.games.animespot.won, { dur: 2200, delay: 900 });
                const v = el.querySelector('[data-vinyl]');
                const s = el.querySelector('[data-sleeve]');
                if (RW.reduce) { v.style.transform = 'translateX(30cqw)'; return; }
                s.animate([{ transform: 'translateX(-70cqw) rotate(-8deg)' }, { transform: 'none' }], { duration: 1000, easing: OUT, fill: 'both' });
                v.animate([{ transform: 'translateX(-70cqw) rotate(0deg)' }, { transform: 'translateX(0) rotate(0deg)' }], { duration: 1000, easing: OUT, fill: 'both' });
                await api.wait(1100);
                await v.animate([{ transform: 'translateX(0) rotate(0deg)' }, { transform: 'translateX(30cqw) rotate(220deg)' }], { duration: 1200, easing: 'cubic-bezier(.3,0,.2,1)', fill: 'forwards' }).finished;
                v.animate([{ transform: 'translateX(30cqw) rotate(220deg)' }, { transform: 'translateX(30cqw) rotate(580deg)' }], { duration: 1800, iterations: Infinity });
            },
        },
    ];

    /** «Domanda 1 di 3», contando solo le domande che ci sono davvero. */
    RW.quizNo = (d, id) => {
        const all = d.story.filter((x) => x.startsWith('quiz-'));
        return L(`${all.indexOf(id) + 1} di ${all.length}`, `${all.indexOf(id) + 1} of ${all.length}`);
    };

    /** La frase sotto l'orario, secondo il tipo di persona. */
    RW.chronoLine = (chrono, night) => ({
        nottambulo: L(`Sei un <strong>nottambulo</strong>: il ${night}% del tuo tempo se ne va tra mezzanotte e le 6.`, `You're a <strong>night owl</strong>: ${night}% of your time goes between midnight and 6am.`),
        mattiniero: L('Sei un tipo <strong>mattiniero</strong>: il sito lo apri col caffè.', 'You\'re an <strong>early bird</strong>: the site comes with your coffee.'),
        diurno: L('Sei un tipo <strong>diurno</strong>: il grosso lo fai nel pomeriggio.', 'You\'re a <strong>daytime</strong> type: most of it happens in the afternoon.'),
        serale: L('Sei un tipo <strong>serale</strong>: la sera è casa tua.', 'You\'re an <strong>evening</strong> type: the night shift starts after dinner.'),
    }[chrono] || L('Il tuo orario è <strong>equilibrato</strong>: un po\' a tutte le ore.', 'Your hours are <strong>balanced</strong>: a bit of everything.'));
})();
