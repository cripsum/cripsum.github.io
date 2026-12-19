/*
 * Cripsum™ — Rewind 2026: le slide (capitoli 04 Community, 05 Traguardi,
 * GoonLand e il finale). GoonLand esiste solo per chi ha attivato la
 * modalita' maggiorenni: lo decide il server (payload.story).
 */
(() => {
    'use strict';
    const RW = window.RW;
    const { esc, mask, words, fmt, L, C, IO, OUT, BACK, chapter, bigN, chips, seeded, has, plural } = RW;
    const CHECK = '<svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    const COMMENT = '<svg viewBox="0 0 24 24"><path d="M4 5h16v11H9l-5 4z" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round"/></svg>';
    const TROPHY = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h10v3h3v2a4 4 0 0 1-4 4h-.4A5 5 0 0 1 13 14.7V17h3v4H8v-4h3v-2.3A5 5 0 0 1 8.4 12H8a4 4 0 0 1-4-4V6h3zm0 5V8a2 2 0 0 1-1-.3V8a2 2 0 0 0 1 1.7zm10 0v1.7A2 2 0 0 0 18 8v-.3a2 2 0 0 1-1 .3z" fill="currentColor"/></svg>';
    const STAR = '<svg class="pv-star" viewBox="0 0 24 24"><path d="M12 1c.6 5.6 2.4 8.9 11 11-8.6 2.1-10.4 5.4-11 11-.6-5.6-2.4-8.9-11-11 8.6-2.1 10.4-5.4 11-11z" fill="currentColor"/></svg>';

    RW.SLIDES.push(
        // ── 04 Community ───────────────────────────────────────
        chapter({ key: 'c4', num: '04', title: ['Community'], bg: C.orange, fg: C.ink, ac: C.paper, music: '4',
            items: (d) => [has(d, 'messaggi') && L('Messaggi', 'Messages'), has(d, 'persona-chat') && L('La tua persona', 'Your person'), has(d, 'post') && 'Post', has(d, 'profilo') && L('Profilo', 'Profile')].filter(Boolean) }),

        {
            id: 'messaggi', ch: 'c4', bg: C.ink, fg: C.paper, ac: C.orange, music: '4', tin: 'flood', dur: 11000, label: L('Messaggi', 'Messages'),
            html: (d) => {
                const s = d.social;
                const pct = (n) => (s.total ? (n / s.total * 100).toFixed(1) : 0) + '%';
                const bubbles = L('gg|ahah|ci sei?|godo|ma dai|pull?|nooo|top', 'gg|lol|you there?|godo|no way|pull?|nooo|top').split('|');
                const perDay = d.time.daysActive ? Math.ceil(s.total / d.time.daysActive) : 0;
                const globalShare = s.total ? s.global / s.total : 0;
                return `
                <p class="k">${mask('Chat', 0)}</p>
                <div class="chatlog" data-log><div class="chatlog__in" data-logIn>${bubbles.map((w, i) => `<span class="bub${i % 3 === 1 ? ' me' : ''}">${esc(w)}</span>`).join('')}</div></div>
                <div class="s-sp"></div>
                ${bigN(plural(s.total, L('messaggio', 'message'), L('messaggi', 'messages')), { size: 30, d: 2500 })}
                <p class="lead r" style="--d:2800ms;margin-top:3cqw">${perDay > 1 ? L(`Quasi <strong>${perDay} per ogni giorno</strong> in cui sei passato.`, `Almost <strong>${perDay} for every day</strong> you stopped by.`) : ''}${globalShare >= .5 ? ' ' + L('La maggior parte in chat globale.', 'Most of them in the global chat.') : ''}</p>
                <div class="s-sp"></div>
                <div class="stack" data-stack>
                    <i style="--p:${pct(s.global)};--c:${C.orange}"></i><i style="--p:${pct(s.private)};--c:${C.paper}"></i><i style="--p:${pct(s.group)};--c:${C.teal}"></i>
                </div>
                <div class="stack-l fd" style="--d:3600ms">
                    ${[[C.orange, L('Globale', 'Global'), s.global], [C.paper, L('Private', 'Private'), s.private], [C.teal, L('Gruppi', 'Groups'), s.group]].filter((x) => x[2] > 0).map(([c, label, n]) => `<span style="--c:${c}"><i></i>${label} ${fmt(n)}</span>`).join('')}
                </div>`;
            },
            enter: async (el, api) => {
                RW.odometer(el.querySelector('[data-n]'), api.data.social.total, { dur: 2600, delay: 1300 });
                el.querySelectorAll('.stack i').forEach((b, i) => b.animate([{ transform: 'scaleX(0)' }, { transform: 'scaleX(1)' }], { duration: 900, delay: 3200 + i * 220, easing: OUT, fill: 'both' }));
                const bubs = [...el.querySelectorAll('.bub')];
                const inner = el.querySelector('[data-logIn]');
                const total = inner.scrollHeight;
                inner.style.transform = `translateY(${total}px)`;
                for (let i = 0; i < bubs.length; i++) {
                    const b = bubs[i];
                    const shown = b.offsetTop + b.offsetHeight;
                    const target = `translateY(${total - shown}px)`;
                    inner.animate([{ transform: getComputedStyle(inner).transform }, { transform: target }], { duration: 380, easing: OUT, fill: 'forwards' }).finished.then((a) => { inner.style.transform = target; a.cancel(); }).catch(() => {});
                    b.animate([{ transform: 'scale(0)' }, { transform: 'scale(1)' }], { duration: 450, easing: BACK, fill: 'forwards' });
                    await api.wait(i < 3 ? 420 : 300);
                }
            },
        },

        {
            id: 'persona-chat', ch: 'c4', bg: C.paper, fg: C.ink, ac: C.orange, music: '4', tin: 'shutter', dur: 9500, label: L('La persona con cui scrivi di più', 'The person you text the most'),
            html: (d) => {
                const p = d.social.partner;
                return `
                <p class="k">${mask(L('La tua persona', 'Your person'), 0)}</p>
                <h2 class="t t--m" style="margin-top:3cqw">${words(L('C\'è qualcuno a cui scrivi più che a chiunque altro.', 'There\'s someone you text more than anyone else.'), 150, 50)}</h2>
                <div class="s-sp"></div>
                <div class="duo" data-duo>
                    <span class="duo__av"><img src="${esc(d.user.avatar)}" alt=""></span>
                    <span class="duo__line" data-line></span>
                    ${Array.from({ length: 3 }, () => '<span class="duo__dot"></span>').join('')}
                    <span class="duo__av"><img src="${esc(p.avatar)}" alt=""></span>
                </div>
                <div class="s-sp"></div>
                <h3 class="t t--xl">${mask('@' + esc(p.name), 2000)}</h3>
                <p class="lead r" style="--d:2500ms;margin-top:3cqw">${L('La conversazione del tuo anno.', 'The conversation of your year.')}${d.social.friends ? ' ' + L(`Hai <strong>${d.social.friends} ${plural(d.social.friends, 'amico', 'amici')}</strong>${d.social.newFriends ? `, ${d.social.newFriends} ${plural(d.social.newFriends, 'nuovo', 'nuovi')} in questo periodo` : ''}.`, `You have <strong>${d.social.friends} ${plural(d.social.friends, 'friend', 'friends')}</strong>${d.social.newFriends ? `, ${d.social.newFriends} new in this period` : ''}.`) : ''}</p>`;
            },
            enter: async (el, api) => {
                const avs = el.querySelectorAll('.duo__av');
                avs[0].animate([{ transform: 'translateX(-40cqw) scale(.6)' }, { transform: 'none' }], { duration: 1000, delay: 500, easing: OUT, fill: 'both' });
                avs[1].animate([{ transform: 'translateX(40cqw) scale(.6)' }, { transform: 'none' }], { duration: 1000, delay: 650, easing: OUT, fill: 'both' });
                el.querySelector('[data-line]').animate([{ transform: 'scaleX(0)' }, { transform: 'scaleX(1)' }], { duration: 800, delay: 1300, easing: IO, fill: 'both' });
                if (RW.reduce) return;
                await api.wait(1900);
                el.querySelectorAll('.duo__dot').forEach((dot, i) => {
                    const fwd = i % 2 === 0;
                    dot.animate([
                        { left: (fwd ? 30 : 70) + '%', opacity: 0, transform: 'scale(.5)' },
                        { opacity: 1, transform: 'scale(1)', offset: .15 },
                        { opacity: 1, transform: 'scale(1)', offset: .85 },
                        { left: (fwd ? 70 : 30) + '%', opacity: 0, transform: 'scale(.5)' },
                    ], { duration: 1300, delay: i * 430, iterations: Infinity, easing: 'ease-in-out' });
                });
            },
        },

        {
            id: 'post', ch: 'c4', bg: C.ink, fg: C.paper, ac: C.red, music: '4', tin: 'flood', dur: 10500, cls: 's--pulls', label: L('I tuoi post', 'Your posts'),
            html: (d) => {
                const c = d.content;
                const rows = [
                    c.posts > 0 && ['posts', plural(c.posts, 'post', 'post')],
                    c.comments > 0 && ['comments', L(plural(c.comments, 'commento', 'commenti'), plural(c.comments, 'comment', 'comments'))],
                    c.likesReceived > 0 && ['likesReceived', L('like ricevuti', 'likes received')],
                    c.views > 0 && ['views', L('visualizzazioni', 'views')],
                ].filter(Boolean);
                return `
                <div class="hearts" data-hearts></div>
                <p class="k">${mask('Shitpost & Top Rimasti', 0)}</p>
                <div class="s-sp"></div>
                ${rows.map(([k, label], i) => `<div class="comm-row r" style="--d:${400 + i * 150}ms"><p class="big" data-c="${k}"></p><span>${label}</span></div>`).join('')}
                <div class="s-sp"></div>
                <p class="lead r" style="--d:3300ms">${c.likesGiven ? L(`E ne hai regalati <strong>${fmt(c.likesGiven)}</strong> agli altri.`, `And you gave <strong>${fmt(c.likesGiven)}</strong> to others.`) : ''}${c.rimasti ? ' ' + L(`In più hai mandato <strong>${c.rimasti} ${plural(c.rimasti, 'foto', 'foto')}</strong> a Top Rimasti.`, `Plus <strong>${c.rimasti} ${plural(c.rimasti, 'photo', 'photos')}</strong> sent to Top Rimasti.`) : ''}</p>`;
            },
            enter: async (el, api) => {
                const c = api.data.content;
                el.querySelectorAll('[data-c]').forEach((n, i) => RW.odometer(n, c[n.dataset.c], { dur: 2200, delay: 600 + i * 180 }));
                if (RW.reduce || !c.likesReceived) return;
                const box = el.querySelector('[data-hearts]');
                const rnd = seeded(5);
                const H = el.clientHeight;
                for (let i = 0; i < 18; i++) {
                    const s = document.createElement('span');
                    s.innerHTML = RW.HEART;
                    const svg = s.firstElementChild;
                    svg.style.left = (8 + rnd() * 84) + '%';
                    svg.style.top = H + 'px';
                    box.appendChild(svg);
                    const drift = (rnd() - .5) * 20;
                    svg.animate([
                        { transform: 'translate(0, 0) scale(.4)', opacity: 0 },
                        { transform: `translate(${drift / 2}cqw, -${H * .3}px) scale(1)`, opacity: .9, offset: .25 },
                        { transform: `translate(${drift}cqw, -${H * 1.05}px) scale(.8)`, opacity: 0 },
                    ], { duration: 3200 + rnd() * 1500, delay: 1600 + rnd() * 3500, easing: 'cubic-bezier(.3,.5,.5,1)', fill: 'both' });
                }
            },
        },

        {
            id: 'post-top', ch: 'c4', bg: C.orange, fg: C.ink, ac: C.ink, music: '4', tin: 'blade', dur: 10000, label: L('Il tuo post migliore', 'Your best post'),
            html: (d) => {
                const b = d.content.best;
                const r = d.content.rimasto;
                if (!b && r) {
                    return `
                    <p class="k">${mask('Top Rimasti', 0)}</p>
                    <div class="s-sp"></div>
                    <div class="post" data-post>
                        <div class="post__head"><img src="${esc(d.user.avatar)}" alt=""><span>@${esc(d.user.username)}</span><small>${esc(r.month)}</small></div>
                        <div class="post__title">${esc(r.title)}</div>
                        ${r.img ? `<div class="post__img"><img src="${esc(r.img)}" alt=""></div>` : ''}
                        <div class="post__foot"><span class="post__like" data-like>${RW.HEART}<b data-likes>0</b></span></div>
                    </div>
                    <div class="s-sp"></div>
                    <p class="lead r" style="--d:3000ms">${L(`Il tuo Top Rimasto più votato: <strong>${r.votes} ${plural(r.votes, 'voto', 'voti')}</strong>.`, `Your most voted Top Rimasto: <strong>${r.votes} ${plural(r.votes, 'vote', 'votes')}</strong>.`)}</p>`;
                }
                return `
                <p class="k">${mask(L('Il tuo post migliore', 'Your best post'), 0)}</p>
                <div class="s-sp"></div>
                <div class="post" data-post>
                    <div class="post__head"><img src="${esc(d.user.avatar)}" alt=""><span>@${esc(d.user.username)}</span><small>${esc(b.when)}</small></div>
                    <div class="post__title">${esc(b.title)}</div>
                    ${b.img ? `<div class="post__img"><img src="${esc(b.img)}" alt=""></div>` : ''}
                    <div class="post__foot"><span class="post__like" data-like>${RW.HEART}<b data-likes>0</b></span>${b.comments ? `<span>${COMMENT}<b>${b.comments}</b></span>` : ''}</div>
                </div>
                <div class="s-sp"></div>
                ${r ? `<p class="lead r" style="--d:3000ms">${L(`Il tuo Top Rimasto più votato: <strong>«${esc(r.title)}»</strong>, ${r.votes} ${plural(r.votes, 'voto', 'voti')}.`, `Your most voted Top Rimasto: <strong>“${esc(r.title)}”</strong>, ${r.votes} ${plural(r.votes, 'vote', 'votes')}.`)}</p>` : ''}`;
            },
            enter: async (el, api) => {
                const c = api.data.content;
                const post = el.querySelector('[data-post]');
                post.animate([{ transform: 'translateY(60cqw) rotate(8deg) scale(.8)', opacity: 0 }, { transform: 'rotate(-2deg)', opacity: 1 }], { duration: 1200, delay: 300, easing: OUT, fill: 'both' });
                await api.wait(1500);
                el.querySelector('[data-like]').animate([{ transform: 'scale(1)' }, { transform: 'scale(1.5)' }, { transform: 'scale(1)' }], { duration: 600, easing: BACK });
                RW.count(el.querySelector('[data-likes]'), c.best ? c.best.likes : c.rimasto.votes, 1600);
            },
        },

        {
            id: 'profilo', ch: 'c4', bg: C.paper, fg: C.ink, ac: C.red, music: '4', tin: 'flood', dur: 10500, label: L('Il tuo profilo', 'Your profile'),
            html: (d) => `
                <p class="k">${mask(L('Il tuo profilo', 'Your profile'), 0)}</p>
                <div class="s-sp"></div>
                <div class="prof" data-prof style="--pc:${esc(d.user.accent)}">
                    <div class="prof__banner"></div>
                    <div class="prof__body">
                        <img class="prof__av" src="${esc(d.user.avatar)}" alt="">
                        <div class="prof__name">${esc(d.user.display)}</div>
                        <div class="prof__line"></div><div class="prof__line prof__line--s"></div>
                        ${d.profile.changes > 0 ? `<span class="prof__chip" data-chip>${L('Modifica', 'Edit')} 1 ${L('di', 'of')} ${d.profile.changes}</span>` : ''}
                    </div>
                </div>
                <div class="s-sp"></div>
                ${bigN(L(plural(d.profile.views, 'visita', 'visite'), plural(d.profile.views, 'visit', 'visits')) + (d.profile.allTime ? ' ' + L('in tutto', 'in total') : ''), { size: 26, d: 2000 })}
                ${d.profile.changes > 0 ? `<p class="lead r" style="--d:2300ms;margin-top:3cqw">${L(`E l'hai cambiato <strong>${d.profile.changes} ${plural(d.profile.changes, 'volta', 'volte')}</strong>: colori, blocchi, sfondi. Non è mai finito.`, `And you changed it <strong>${d.profile.changes} ${plural(d.profile.changes, 'time', 'times')}</strong>: colours, blocks, backgrounds. Never finished.`)}</p>` : ''}`,
            enter: async (el, api) => {
                const p = api.data.profile;
                RW.odometer(el.querySelector('[data-n]'), p.views, { dur: 2400, delay: 400 });
                const prof = el.querySelector('[data-prof]');
                const chip = el.querySelector('[data-chip]');
                prof.animate([{ transform: 'translateY(20cqw) scale(.9)', opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 1000, easing: OUT, fill: 'both' });
                if (RW.reduce || !chip) return;
                const colors = ['#ff3b2b', '#14c3a5', '#d6f442', '#ff8b1f', '#38bdf8', '#c084fc', '#f2ede3'];
                await api.wait(900);
                for (let i = 1; i <= p.changes; i++) {
                    prof.style.setProperty('--pc', i === p.changes ? api.data.user.accent : colors[i % colors.length]);
                    chip.textContent = `${L('Modifica', 'Edit')} ${i} ${L('di', 'of')} ${p.changes}`;
                    await api.wait(Math.max(45, 420 * Math.pow(.86, i)));
                }
                prof.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.04)' }, { transform: 'scale(1)' }], { duration: 500, easing: OUT });
            },
        },

        // ── 05 Traguardi ───────────────────────────────────────
        chapter({ key: 'c5', num: '05', title: [L('Traguardi', 'Milestones')], bg: C.ink, fg: C.paper, ac: C.orange, music: '7',
            items: (d) => [has(d, 'achievement') && 'Achievement', has(d, 'missioni') && L('Missioni', 'Missions'), has(d, 'godos') && 'Godos', has(d, 'shop') && 'Shop Godos', has(d, 'classifica') && L('Il tuo posto', 'Your rank')].filter(Boolean) }),

        {
            id: 'achievement', ch: 'c5', bg: C.paper, fg: C.ink, ac: C.red, music: '7', tin: 'flood', dur: 10500, label: 'Achievement',
            html: (d) => {
                const a = d.achievements;
                return `
                <p class="k">${mask('Achievement', 0)}</p>
                <div style="margin-top:3cqw">${bigN(L(plural(a.unlocked, 'sbloccato', 'sbloccati'), 'unlocked'), { size: 30, d: 1800 })}</div>
                <p class="lead r" style="--d:2000ms;margin-top:3cqw">${a.points ? L(`<strong>${fmt(a.points)} punti</strong> in questo periodo.`, `<strong>${fmt(a.points)} points</strong> in this period.`) : ''} ${L(`In tutto ne hai ${a.total} su ${a.catalogue}.`, `${a.total} out of ${a.catalogue} in total.`)}</p>
                <div class="s-sp"></div>
                ${a.icons.length ? `<div class="badges">${a.icons.map((x) => `<img src="${esc(x.img)}" alt="${esc(x.name)}" title="${esc(x.name)}">`).join('')}</div>` : ''}
                <div class="s-sp"></div>
                ${a.rarest ? `<div class="rare-row r" style="--d:3600ms">${a.rarest.img ? `<img src="${esc(a.rarest.img)}" alt="">` : ''}<div><p class="k" style="color:inherit;opacity:.6">${L('Il più raro', 'The rarest')}</p><b>${esc(a.rarest.name)}</b>${a.rarest.share != null ? `<small>${L(`Ce l'ha solo il ${String(a.rarest.share).replace('.', ',')}% delle persone.`, `Only ${a.rarest.share}% of people have it.`)}</small>` : ''}</div></div>` : ''}`;
            },
            enter: (el, api) => {
                RW.odometer(el.querySelector('[data-n]'), api.data.achievements.unlocked, { dur: 1800, delay: 200 });
                el.querySelectorAll('.badges img').forEach((b, i) => {
                    b.animate([{ transform: 'scale(0) rotate(-30deg)' }, { transform: 'none' }], { duration: 700, delay: 2300 + i * 140, easing: BACK, fill: 'both' });
                });
            },
        },

        {
            id: 'missioni', ch: 'c5', bg: C.lime, fg: C.ink, ac: C.ink, music: '7', tin: 'shutter', dur: 10500, label: L('Missioni', 'Missions'),
            html: (d) => {
                const n = Math.min(24, d.missions.completed);
                const start = Math.max(1, d.missions.completed - n + 1);
                return `
                <p class="k">${mask(L('Missioni', 'Missions'), 0)}</p>
                <div class="checks" data-checks><div class="checks__in" data-in>${Array.from({ length: n }, (_, i) => `<div class="chk"><i>${CHECK}</i><span>${L('Missione', 'Mission')} n. ${String(start + i).padStart(3, '0')}</span></div>`).join('')}</div></div>
                <div class="s-sp"></div>
                ${bigN(L(plural(d.missions.completed, 'completata', 'completate'), 'completed'), { size: 30, d: 3000 })}
                <p class="lead r" style="--d:3300ms;margin-top:3cqw">${L(`Ne hai riscattate <strong>${d.missions.claimed}</strong>.`, `You claimed <strong>${d.missions.claimed}</strong>.`)}${d.missions.claimed < d.missions.completed ? ' ' + L(`${d.missions.completed - d.missions.claimed} ricompense sono ancora lì che aspettano.`, `${d.missions.completed - d.missions.claimed} rewards are still waiting for you.`) : ''}</p>`;
            },
            enter: async (el, api) => {
                RW.odometer(el.querySelector('[data-n]'), api.data.missions.completed, { dur: 2600, delay: 700 });
                const rows = [...el.querySelectorAll('.chk')];
                const inner = el.querySelector('[data-in]');
                if (!rows.length) return;
                const rowH = rows[0].offsetHeight;
                const visibleRows = Math.floor(el.querySelector('[data-checks]').offsetHeight / rowH);
                const maxShift = Math.max(0, rows.length - visibleRows);
                if (RW.reduce) { rows.forEach((r) => r.classList.add('is-done')); return; }
                await api.wait(400);
                inner.style.transition = 'transform 260ms cubic-bezier(.16,1,.3,1)';
                for (let i = 0; i < rows.length; i++) {
                    rows[i].classList.add('is-done');
                    rows[i].querySelector('i').animate([{ transform: 'scale(.6)' }, { transform: 'scale(1.2)' }, { transform: 'scale(1)' }], { duration: 300, easing: OUT });
                    if (i >= 3) inner.style.transform = `translateY(${-Math.min(maxShift, i - 3) * rowH}px)`;
                    await api.wait(Math.max(70, 360 * Math.pow(.86, i)));
                }
            },
        },

        {
            id: 'godos', ch: 'c5', bg: C.ink, fg: C.paper, ac: C.lime, music: '7', tin: 'flood', dur: 10500, label: 'Godos',
            html: (d) => {
                const e = d.economy;
                const max = Math.max(1, e.earned, e.spent);
                const up = e.net >= 0;
                return `
                <p class="k">${mask('Godos', 0)}</p>
                <div class="coin" data-coin><img src="/img/godos.png" alt=""></div>
                <div class="flow">
                    <div class="flow__row"><span class="fd" style="--d:300ms">${L('Guadagnati', 'Earned')}</span><div class="flow__bar" style="--c:${C.lime};--w:${Math.max(18, Math.round(e.earned / max * 100))}%" data-earn>+0</div></div>
                    <div class="flow__row"><span class="fd" style="--d:500ms">${L('Spesi', 'Spent')}</span><div class="flow__bar" style="--c:${C.red};--w:${Math.max(18, Math.round(e.spent / max * 100))}%" data-spent>−0</div></div>
                </div>
                <div class="s-sp"></div>
                <p class="k" style="color:inherit;opacity:.6">${d.period.key === 'all' ? L('In tutto', 'Overall') : L('Alla fine dell\'anno', 'At the end of the year')}</p>
                ${bigN('', { size: 24, d: 0 })}
                <p class="lead r" style="--d:3800ms;margin-top:3cqw">${up ? L('Sei in attivo.', 'You\'re in the green.') : L('Hai speso più di quanto hai guadagnato.', 'You spent more than you earned.')} ${L(`Ora nel portafoglio hai <strong>${fmt(e.balance)} Godos</strong>.`, `Your wallet now holds <strong>${fmt(e.balance)} Godos</strong>.`)}</p>`;
            },
            enter: async (el, api) => {
                const e = api.data.economy;
                const earn = el.querySelector('[data-earn]');
                const spent = el.querySelector('[data-spent]');
                earn.animate([{ transform: 'scaleX(0)' }, { transform: 'scaleX(1)' }], { duration: 1200, delay: 500, easing: OUT, fill: 'both' });
                spent.animate([{ transform: 'scaleX(0)' }, { transform: 'scaleX(1)' }], { duration: 1200, delay: 800, easing: OUT, fill: 'both' });
                RW.count(earn, e.earned, 1600, { delay: 500, fmt: (v) => '+' + fmt(v) });
                RW.count(spent, e.spent, 1600, { delay: 800, fmt: (v) => '−' + fmt(v) });
                RW.odometer(el.querySelector('[data-n]'), (e.net >= 0 ? '+' : '−') + fmt(Math.abs(e.net)), { dur: 2200, delay: 1900 });
                if (!RW.reduce) {
                    el.querySelector('[data-coin]').animate([{ transform: 'rotateY(0deg) translateY(0)' }, { transform: 'rotateY(180deg) translateY(-3cqw)' }, { transform: 'rotateY(360deg) translateY(0)' }], { duration: 2400, iterations: Infinity, easing: 'ease-in-out' });
                }
            },
        },

        {
            id: 'shop', ch: 'c5', bg: C.orange, fg: C.ink, ac: C.ink, music: '7', tin: 'blade', dur: 10000, label: 'Shop Godos',
            html: (d) => {
                const s = d.shop;
                const top = s.items[0];
                return `
                <p class="k">${mask('Shop Godos', 0)}</p>
                <h2 class="t t--m" style="margin-top:3cqw">${words(L(`**${s.purchases}** ${plural(s.purchases, 'cosmetico comprato.', 'cosmetici comprati.')}`, `**${s.purchases}** ${plural(s.purchases, 'cosmetic bought.', 'cosmetics bought.')}`), 150, 60)}</h2>
                <div class="s-sp"></div>
                <div class="shop">${s.items.map((x, i) => `<div class="shop__it${i === 0 ? ' is-top' : ''}" style="--r:${x.color};opacity:0"><b>${esc(x.name)}</b><span><img src="/img/godos.png" alt="">${fmt(x.price)}</span></div>`).join('')}</div>
                <div class="s-sp"></div>
                <p class="lead r" style="--d:2800ms">${L(`<strong>${fmt(s.spent)} Godos</strong> per farti bello.`, `<strong>${fmt(s.spent)} Godos</strong> to look your best.`)}${top ? ' ' + L(`Il pezzo più caro: <strong>${esc(top.name)}</strong>.`, `The priciest piece: <strong>${esc(top.name)}</strong>.`) : ''}</p>`;
            },
            enter: async (el, api) => {
                const items = [...el.querySelectorAll('.shop__it')];
                const rnd = seeded(9);
                items.forEach((it, i) => {
                    // in attesa del loro turno stanno ben sopra la slide e trasparenti:
                    // prima restavano visibili, ferme in cima
                    it.animate([
                        { transform: `translateY(-160cqw) rotate(${(rnd() - .5) * 40}deg)`, opacity: 0 },
                        { opacity: 1, offset: .2 },
                        { transform: 'none', opacity: 1 },
                    ], { duration: 1000, delay: 500 + i * 180, easing: 'cubic-bezier(.2,1.2,.4,1)', fill: 'both' });
                });
                const top = el.querySelector('.shop__it.is-top');
                if (!top) return;
                await api.wait(500 + items.length * 180 + 1100);
                top.animate([{ transform: 'rotate(0)' }, { transform: 'rotate(-4deg) scale(1.06)' }, { transform: 'rotate(3deg) scale(1.06)' }, { transform: 'rotate(0) scale(1)' }], { duration: 900, easing: 'ease-in-out' });
            },
        },

        {
            id: 'classifica', ch: 'c5', bg: C.ink, fg: C.paper, ac: C.lime, music: '7', tin: 'flood', dur: 10000, label: L('Rispetto agli altri', 'Compared to others'),
            html: (d) => {
                const r = d.ranking;
                const me = Math.min(r.topPercent - 1, 2);
                return `
                <p class="k">${mask(L('Rispetto agli altri', 'Compared to others'), 0)}</p>
                <div class="s-sp"></div>
                <div class="crowd" data-crowd>${Array.from({ length: 100 }, (_, i) => `<i class="${i < r.topPercent ? 'is-top' : ''}${i === me ? ' is-me' : ''}"></i>`).join('')}</div>
                <div class="s-sp"></div>
                <h2 class="t">${mask(L('Sei nel', 'You\'re in the'), 2600)}${mask(`<span class="ac">top ${r.topPercent}%</span>`, 2700)}${mask(L('di cripsum.com.', 'of cripsum.com.'), 2800)}</h2>
                <p class="lead r" style="--d:3300ms;margin-top:3cqw">${L(`Per tempo passato sul sito, su ${r.people} persone.`, `By time spent on the site, among ${r.people} people.`)}</p>`;
            },
            enter: async (el, api) => {
                const dots = [...el.querySelectorAll('.crowd i')];
                dots.forEach((dot, i) => {
                    dot.style.background = 'color-mix(in srgb, var(--fg) 20%, transparent)';
                    dot.animate([{ transform: 'scale(0)' }, { transform: 'scale(1)' }], { duration: 500, delay: 300 + (i % 10 + Math.floor(i / 10)) * 45, easing: BACK, fill: 'both' });
                });
                await api.wait(1900);
                dots.filter((x) => x.classList.contains('is-top')).forEach((dot, i) => {
                    dot.style.background = '';
                    dot.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.7)' }, { transform: 'scale(1)' }], { duration: 600, delay: i * 120, easing: OUT });
                });
                await api.wait(800);
                const me = el.querySelector('.crowd i.is-me');
                if (!me) return;
                me.style.background = '';
                if (!RW.reduce) me.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.35)' }, { transform: 'scale(1)' }], { duration: 1200, iterations: Infinity, easing: 'ease-in-out' });
            },
        },

        // ── GoonLand (solo con la modalita' maggiorenni) ───────
        {
            id: 'cap-goon', ch: 'goon', bg: C.goon, fg: C.goonFg, ac: C.pink, music: '9', cls: 's--goon', tin: 'censor', dur: 6200, label: 'GoonLand',
            html: (d) => `
                <div class="ch-top"><p class="k">${mask(L('Capitolo extra', 'Bonus chapter'), 0)}</p><p class="k">${mask('Rewind ' + d.edition, 90)}</p></div>
                <div class="s-sp"></div>
                <h2 class="goon-hero">${mask('Goon', 100)}${mask('Land', 200)}</h2>
                <p class="lead r" style="--d:800ms;margin-top:5cqw">${L('Quello che succede a GoonLand resta a GoonLand. Quasi.', 'What happens in GoonLand stays in GoonLand. Almost.')}</p>
                <ul class="ch-list">${['ClickGoon', d.goon.votes > 0 && 'Smash or Pass', d.goon.arena && 'Waifu Arena'].filter(Boolean).map((t, i) => `<li class="r" style="--d:${1000 + i * 90}ms">${t}</li>`).join('')}</ul>
                <div class="ch-tape"><i class="ln" style="--d:500ms;animation-duration:5400ms;animation-timing-function:linear"></i></div>`,
            enter: (el) => {
                if (RW.reduce) return;
                el.querySelector('.goon-hero').animate([{ transform: 'scale(1)' }, { transform: 'scale(1.04)' }], { duration: 6000, delay: 1200, easing: 'ease-in-out', fill: 'forwards' });
            },
        },

        {
            id: 'goon', ch: 'goon', bg: C.goon, fg: C.goonFg, ac: C.pink, music: '9', cls: 's--goon', tin: 'flood', dur: 13500, label: 'ClickGoon',
            html: (d) => {
                const g = d.goon;
                return `
                <p class="k">${mask('ClickGoon', 0)}</p>
                <h2 class="t t--m" style="margin-top:3cqw">${words(L('Hai goonato', 'You gooned'), 150, 90)}</h2>
                <div class="goon-num" data-gn>${Array.from({ length: 5 }, () => '<span class="goon-ring"></span>').join('')}<p class="big" data-n></p></div>
                <p class="lead r" style="--d:3100ms;text-align:center;max-width:none">${L(plural(g.clicks, 'volta.', 'volte.'), plural(g.clicks, 'time.', 'times.'))}</p>
                <div class="s-sp"></div>
                ${g.smashPct != null ? `<div class="r" style="--d:3900ms">
                    <p class="k" style="margin-bottom:2.4cqw">Smash or Pass</p>
                    <div class="sp"><span class="sp__a" data-sa style="flex-basis:50%">SMASH 50%</span><span class="sp__b" data-sb>50% PASS</span></div>
                    <p class="small" style="margin-top:2cqw">${L(`${fmt(g.votes)} voti dati.`, `${fmt(g.votes)} votes cast.`)}</p>
                </div>` : ''}
                ${g.arena && g.arena.champion ? `<div class="trophy r" style="--d:6300ms;margin-top:5cqw">${TROPHY}<div><b>${esc(g.arena.champion)}</b><small>${L(`La tua campionessa: ${g.arena.wins} ${plural(g.arena.wins, 'torneo vinto', 'tornei vinti')} su ${g.arena.runs} a Waifu Arena.`, `Your champion: ${g.arena.wins} of ${g.arena.runs} Waifu Arena tournaments.`)}</small></div></div>` : ''}`;
            },
            enter: async (el, api) => {
                const g = api.data.goon;
                const big = el.querySelector('[data-n]');
                RW.odometer(big, g.clicks, { dur: 3000, delay: 500 });
                if (!RW.reduce) {
                    const rings = [...el.querySelectorAll('.goon-ring')];
                    (async () => {
                        let gap = 420;
                        let k = 0;
                        const end = RW.now() + 3300;
                        await RW.wait(500);
                        while (RW.now() < end && api.alive()) {
                            rings[k++ % rings.length].animate([{ transform: 'scale(.7)', opacity: .95 }, { transform: 'scale(2.9)', opacity: 0 }], { duration: 1000, easing: OUT });
                            big.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.045)' }, { transform: 'scale(1)' }], { duration: 160, easing: 'ease-out' });
                            await RW.wait(gap);
                            gap = Math.max(110, gap * .82);
                        }
                    })();
                }
                if (g.smashPct == null) return;
                await api.wait(4300);
                const a = el.querySelector('[data-sa]');
                const b = el.querySelector('[data-sb]');
                const stops = [50, 82, 44, 71, 58, g.smashPct];
                let from = 50;
                for (let i = 1; i < stops.length; i++) {
                    const to = stops[i];
                    const f0 = from;
                    await RW.tween(i === 1 ? 600 : 420, (e) => {
                        const v = f0 + (to - f0) * e;
                        a.style.flexBasis = Math.max(18, Math.min(82, v)) + '%';
                        a.textContent = 'SMASH ' + Math.round(v) + '%';
                        b.textContent = Math.round(100 - v) + '% PASS';
                    }, { ease: RW.ease.inOutCubic });
                    from = to;
                }
            },
        },

        // ── 06 Il finale ───────────────────────────────────────
        chapter({ key: 'c6', num: '06', title: [L('Il finale', 'The finale')], bg: C.red, fg: C.paper, ac: C.ink, music: '1',
            items: (d) => [has(d, 'tutti') && L('cripsum.com, tutti insieme', 'cripsum.com, all together'), L('Il tuo archetipo', 'Your archetype'), L('La tua card', 'Your card')].filter(Boolean) }),

        {
            id: 'tutti', ch: 'c6', bg: C.paper, fg: C.ink, ac: C.red, music: '1', tin: 'flood', dur: 11500, label: L('cripsum.com, tutti insieme', 'cripsum.com, all together'),
            html: (d) => {
                const c = d.community;
                return `
                <p class="k">${mask(L('cripsum.com, tutti insieme', 'cripsum.com, all together'), 0)}</p>
                <h2 class="t t--m" style="margin-top:3cqw">${words(d.period.key === 'all' ? L('Da quando ci sei, tutti insieme abbiamo fatto:', 'Since you joined, all together we did:') : L('Quest\'anno, tutti insieme, abbiamo fatto:', 'This year, all together, we did:'), 120, 50)}</h2>
                <div class="s-sp"></div>
                <div class="comm-row r" style="--d:800ms"><p class="big" data-c="pulls"></p><span>pull</span></div>
                <div class="comm-row r" style="--d:950ms"><p class="big" data-c="messages"></p><span>${L('messaggi', 'messages')}</span></div>
                <div class="comm-row r" style="--d:1100ms"><p class="big" data-c="games"></p><span>${L('partite', 'games')}</span></div>
                <div class="s-sp"></div>
                <div class="waf" data-waf>${Array.from({ length: 100 }, () => '<i></i>').join('')}</div>
                <p class="lead r" style="--d:5200ms;margin-top:4cqw">${L(`Di tutto questo, il <strong>${String(c.share).replace('.', ',')}%</strong> l'hai fatto tu. Su ${c.people} persone.`, `Of all this, <strong>${c.share}%</strong> was you. Among ${c.people} people.`)}</p>`;
            },
            enter: async (el, api) => {
                const c = api.data.community;
                el.querySelectorAll('[data-c]').forEach((n, i) => RW.odometer(n, c[n.dataset.c], { dur: 2400, delay: 900 + i * 200 }));
                const cells = [...el.querySelectorAll('.waf i')];
                cells.forEach((cell, i) => {
                    cell.animate([{ transform: 'scale(0)' }, { transform: 'scale(1)' }], { duration: 500, delay: 3200 + (i % 20 + Math.floor(i / 20) * 2) * 22, easing: BACK, fill: 'both' });
                });
                await api.wait(4600);
                const whole = Math.floor(c.share);
                const half = c.share - whole >= .5;
                cells.slice(0, Math.min(100, whole + (half ? 1 : 0))).forEach((cell, i) => {
                    cell.classList.add(i === whole ? 'is-half' : 'is-me');
                    cell.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.9)' }, { transform: 'scale(1)' }], { duration: 700, delay: i * 120, easing: OUT });
                });
            },
        },

        {
            id: 'archetipo', ch: 'c6', bg: C.ink, fg: C.paper, ac: C.lime, music: '1', tin: 'dip', dur: 17500, label: L('Il tuo archetipo', 'Your archetype'),
            onBuild: (el, api) => { el.style.setProperty('--ac', api.data.persona.ac); },
            html: (d) => {
                const P = d.persona;
                const cols = [[C.lime, C.ink], [C.paper, C.ink], [C.orange, C.ink], [C.teal, C.ink], [C.red, C.paper]];
                const icon = P.img ? `<img class="pv-icon" data-icon src="${esc(P.img)}" alt="">` : `<span class="pv-icon pv-icon--fa" data-icon><i class="${esc(P.icon)}"></i></span>`;
                return `
                <div class="pv-fill" data-fill style="--pbg:${P.bg}"></div>
                <div class="pv-orbit" data-orbit>${d.bits.map((b, i) => `<span class="pv-chip" style="--c:${cols[i % 5][0]};--t:${cols[i % 5][1]}">${esc(b)}</span>`).join('')}</div>
                <span class="pv-ring" data-ring></span>
                <span class="pv-ring" data-ring2></span>
                <div class="pv-col">
                    <p class="k">${mask(L('Il tuo archetipo', 'Your archetype'), 0)}</p>
                    <h2 class="t t--m" style="margin-top:3cqw">${words(d.period.key === 'all' ? L('Tutto il tuo tempo, in una parola.', 'All your time, in one word.') : L('Tutto il tuo anno, in una parola.', 'Your whole year, in one word.'), 120, 60)}</h2>
                    <div class="s-sp"></div>
                    <div class="pv-center" data-center>
                        <div class="pv-stars" data-stars>${STAR.repeat(10)}</div>
                        <div class="pv-flick" data-flick></div>
                        ${icon}
                        <div class="pv-name" data-name>
                            <small>${esc(P.article || L('Sei', 'You are'))}</small>
                            <b data-word>${[...P.word.toUpperCase()].map((ch) => `<span>${ch === ' ' ? '&nbsp;' : esc(ch)}</span>`).join('')}</b>
                        </div>
                        <span class="pv-stamp" data-stamp>${d.edition}</span>
                    </div>
                    <div class="s-sp"></div>
                    <div class="pv-after" data-after>
                        <p class="lead" style="text-align:center;margin:0 auto">${words(P.desc, 0, 40)}</p>
                        ${P.traits.length ? `<div class="traits">${P.traits.map((t) => `<span class="trait">${t}</span>`).join('')}</div>` : ''}
                    </div>
                </div>`;
            },
            enter: async (el, api) => {
                const d = api.data;
                const P = d.persona;
                const center = el.querySelector('[data-center]');
                const flick = el.querySelector('[data-flick]');
                const icon = el.querySelector('[data-icon]');
                const name = el.querySelector('[data-name]');
                const word = el.querySelector('[data-word]');
                const stamp = el.querySelector('[data-stamp]');
                const after = el.querySelector('[data-after]');
                const fill = el.querySelector('[data-fill]');
                const k = el.offsetWidth / el.getBoundingClientRect().width;
                const er = el.getBoundingClientRect();
                const cr = center.getBoundingClientRect();
                const cy = (cr.top - er.top + cr.height / 2) * k;
                el.style.setProperty('--cy', cy + 'px');

                // il nome al centro, largo quanto puo' stare e mai di piu'
                const maxW = center.offsetWidth * .96;
                let size = 17;
                word.style.fontSize = size + 'cqw';
                while (word.scrollWidth > maxW && size > 6) { size -= .4; word.style.fontSize = size + 'cqw'; }

                const reveal = () => {
                    fill.style.clipPath = `circle(150% at 50% ${cy}px)`;
                    flick.style.opacity = 0;
                    el.querySelectorAll('.pv-chip').forEach((c) => { c.style.opacity = 0; });
                    [icon, name, stamp, after].forEach((x) => { x.style.opacity = 1; });
                    el.style.setProperty('--bg', P.bg);
                };
                if (RW.reduce) { reveal(); return; }

                // 1. i pezzi del tuo anno entrano dai bordi e girano attorno al centro
                const chips = [...el.querySelectorAll('.pv-chip')];
                const rnd = seeded(21);
                chips.forEach((c, i) => {
                    const ring = i % 2;
                    const a = Math.floor(i / 2) * (360 / Math.ceil(chips.length / 2)) + ring * 26 + rnd() * 8;
                    const r1 = ring ? 21 : 34;
                    const pos = (ang, rad, s) => `rotate(${ang}deg) translateX(${rad}cqw) rotate(${-ang}deg) translate(-50%, -50%) scale(${s})`;
                    c.animate([
                        { transform: pos(a, 120, 1), opacity: 0 },
                        { transform: pos(a + 120, r1 + 4, 1), opacity: 1, offset: .32 },
                        { transform: pos(a + 260, r1, .95), opacity: 1, offset: .66 },
                        { transform: pos(a + 330, r1 * .55, .7), opacity: 1, offset: .86 },
                        { transform: pos(a + 400, 0, 0), opacity: 1 },
                    ], { duration: 4700, delay: 300 + i * 45, easing: 'cubic-bezier(.45,.05,.55,.95)', fill: 'both' });
                });

                // 2. al centro scorrono gli archetipi, sempre piu' lenti
                const names = [...P.reel, ...P.reel];
                let gap = 70;
                let i = 0;
                await api.wait(900);
                const until = RW.now() + 4100;
                while (RW.now() < until) {
                    flick.textContent = names[i++ % names.length];
                    flick.animate([{ transform: 'scale(1.18)', opacity: .7 }, { transform: 'scale(1)', opacity: 1 }], { duration: Math.min(260, gap * 1.4), easing: 'ease-out' });
                    await api.wait(gap);
                    gap = Math.min(560, gap * 1.13);
                }

                // 3. il vortice collassa: onde, colore dell'archetipo, scossa
                flick.animate([{ transform: 'scale(1)', opacity: 1 }, { transform: 'scale(.2)', opacity: 0 }], { duration: 260, easing: 'cubic-bezier(.6,0,.9,.4)', fill: 'forwards' });
                await api.wait(200);
                el.querySelector('[data-ring]').animate([{ transform: 'scale(.1)', opacity: 1 }, { transform: 'scale(5)', opacity: 0 }], { duration: 1100, easing: OUT, fill: 'forwards' });
                el.querySelector('[data-ring2]').animate([{ transform: 'scale(.1)', opacity: 1 }, { transform: 'scale(3.2)', opacity: 0 }], { duration: 1300, delay: 140, easing: OUT, fill: 'forwards' });
                fill.animate([
                    { clipPath: `circle(0px at 50% ${cy}px)` },
                    { clipPath: `circle(${el.offsetHeight * 1.25}px at 50% ${cy}px)` },
                ], { duration: 1250, easing: 'cubic-bezier(.65,0,.15,1)', fill: 'forwards' }).finished.then(() => el.style.setProperty('--bg', P.bg)).catch(() => {});
                api.player.shell.style.setProperty('--shell-bg', `color-mix(in srgb, ${P.bg} 82%, #000)`);
                RW.shake(1.6);

                // 4. il nome cade lettera per lettera, l'icona sboccia
                name.style.opacity = 1;
                name.querySelector('small').animate([{ opacity: 0, transform: 'translateY(4cqw)', letterSpacing: '.9em' }, { opacity: .75, transform: 'none', letterSpacing: '.32em' }], { duration: 1000, delay: 250, easing: OUT, fill: 'both' });
                [...word.children].forEach((s, n) => {
                    s.animate([{ opacity: 0, transform: 'translateY(-90%) rotate(-14deg) scale(1.6)' }, { opacity: 1, transform: 'none' }], { duration: 760, delay: 200 + n * 55, easing: 'cubic-bezier(.2,1.5,.4,1)', fill: 'both' });
                });
                icon.style.opacity = 1;
                await icon.animate([
                    { transform: 'scale(0) rotate(-60deg)' },
                    { transform: 'scale(1.2) rotate(8deg)', offset: .6 },
                    { transform: 'scale(1) rotate(0deg)' },
                ], { duration: 1000, delay: 150, easing: 'cubic-bezier(.3,1.3,.5,1)', fill: 'both' }).finished;
                icon.animate([{ transform: 'translateY(0) rotate(0deg)' }, { transform: 'translateY(-2.2cqw) rotate(-4deg)' }, { transform: 'translateY(0) rotate(0deg)' }], { duration: 3200, iterations: Infinity, easing: 'ease-in-out' });

                // stelle che si accendono attorno, nei colori dell'archetipo
                const srnd = seeded(4);
                el.querySelectorAll('.pv-star').forEach((s, n, all) => {
                    const ang = n / all.length * Math.PI * 2 + srnd() * .5;
                    const rad = 26 + srnd() * 14;
                    s.style.left = `calc(50% + ${Math.cos(ang) * rad}cqw)`;
                    s.style.top = `calc(38% + ${Math.sin(ang) * rad * .62}cqw)`;
                    const sz = 2.6 + srnd() * 3.4;
                    s.style.width = s.style.height = sz + 'cqw';
                    s.animate([
                        { opacity: 0, transform: 'scale(0) rotate(0deg)' },
                        { opacity: 1, transform: 'scale(1) rotate(45deg)', offset: .3 },
                        { opacity: .8, transform: 'scale(.8) rotate(90deg)', offset: .7 },
                        { opacity: 0, transform: 'scale(0) rotate(135deg)' },
                    ], { duration: 1800 + srnd() * 1400, delay: n * 160, iterations: Infinity, easing: 'ease-in-out' });
                });

                // 5. timbro, descrizione, i motivi
                stamp.style.opacity = 1;
                stamp.animate([{ transform: 'scale(3) rotate(-30deg)', opacity: 0 }, { transform: 'scale(1) rotate(-12deg)', opacity: 1 }], { duration: 380, easing: 'cubic-bezier(.3,1.5,.5,1)', fill: 'both' });
                await api.wait(300);
                RW.shake(.8);
                after.style.opacity = 1;
                after.querySelectorAll('.w > span').forEach((w) => w.getAnimations().forEach((a) => { a.currentTime = 0; a.play(); }));
                after.querySelectorAll('.trait').forEach((t, n) => {
                    t.animate([{ opacity: 0, transform: 'translateY(5cqw) scale(.8)' }, { opacity: 1, transform: 'none' }], { duration: 800, delay: 1600 + n * 160, easing: BACK, fill: 'both' });
                });
            },
        },

        {
            id: 'riepilogo', ch: 'c6', bg: C.paper, fg: C.ink, ac: C.red, music: '1', tin: 'shutter', dur: 11000, label: L('Riepilogo', 'Summary'),
            html: (d) => `
                <p class="k">${mask(L('Il tuo anno in breve', 'Your year in short'), 0)}</p>
                <h2 class="t" style="margin-top:2cqw">${mask('Rewind ' + d.edition, 100)}</h2>
                <div class="s-sp"></div>
                <div class="sum">${d.tiles.map((t) => `<div class="tile${t.img ? ' tile--img' : ''}" style="--tb:${t.tb || C.ink};--tf:${t.tf || C.paper}">${t.img ? `<img class="bg" src="${esc(t.img)}" alt="">` : ''}<span>${esc(t.s)}</span><b class="${t.sm ? 'sm' : ''}">${esc(String(t.b))}</b></div>`).join('')}</div>
                <div class="s-sp"></div>
                <button type="button" class="cta hit r" style="--d:2500ms" data-cta>${L('Crea la tua card', 'Make your card')} ${RW.ARROW}</button>`,
            enter: (el, api) => {
                const rnd = seeded(11);
                el.querySelectorAll('.tile').forEach((t, i) => {
                    t.animate([
                        { transform: `translate(${(rnd() - .5) * 90}cqw, ${40 + rnd() * 60}cqw) rotate(${(rnd() - .5) * 50}deg) scale(.6)`, opacity: 0 },
                        { transform: 'none', opacity: 1 },
                    ], { duration: 1200, delay: 300 + i * 110, easing: OUT, fill: 'both' });
                });
                el.querySelector('[data-cta]').addEventListener('click', () => api.next({ transition: 'push' }));
            },
        },

        {
            id: 'card', ch: 'c6', bg: C.ink, fg: C.paper, ac: C.lime, music: '1', tin: 'push', wait: true, label: L('La tua card', 'Your card'),
            html: () => `
                <p class="k">${mask(L('La tua card', 'Your card'), 0)}</p>
                <div class="pk-tabs r" style="--d:150ms" data-tabs></div>
                <div class="pk-stage" data-stage></div>
                <div class="pk-row r" style="--d:400ms">
                    <div class="pk-dots" data-dots></div>
                    <div class="pk-seg hit" data-seg><button type="button" data-format="story">${L('Storia', 'Story')}</button><button type="button" data-format="post">Post</button></div>
                </div>
                <div class="pk-actions r" style="--d:550ms">
                    <button type="button" class="cta hit" data-act="condividi">${L('Condividi', 'Share')}</button>
                    <button type="button" class="pk-ghost hit" data-act="dati" aria-label="${L('Scegli i dati', 'Pick the stats')}"><svg viewBox="0 0 24 24"><path d="M4 7h10M18 7h2M4 17h4M12 17h8" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="16" cy="7" r="2.2" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="10" cy="17" r="2.2" fill="none" stroke="currentColor" stroke-width="2"/></svg></button>
                    <button type="button" class="pk-ghost hit" data-act="scarica" aria-label="${L('Scarica', 'Download')}"><svg viewBox="0 0 24 24"><path d="M12 4v11M7 10l5 5 5-5M5 20h14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                    <button type="button" class="pk-ghost hit" data-act="link" aria-label="${L('Copia il link', 'Copy the link')}"><svg viewBox="0 0 24 24"><path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button>
                </div>
                <div class="pk-sheet" data-sheet>
                    <h4>${L('Cosa metti sulla card', 'What goes on your card')}</h4>
                    <p>${L('Scegline fino a tre. La card si aggiorna subito.', 'Pick up to three. The card updates right away.')}</p>
                    <div class="pk-chips" data-chips></div>
                    <button type="button" class="cta hit" style="margin-top:5cqw;width:100%;background:var(--ink);color:var(--paper)" data-act="chiudi">${L('Fatto', 'Done')}</button>
                </div>
                <div class="pk-toast" data-toast></div>`,
            enter: (el, api) => { RW.mountPicker(el, api); },
        },
    );
})();
