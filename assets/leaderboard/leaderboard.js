(() => {
    'use strict';

    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

    const body = document.body;
    const LANG = (body.dataset.lbLang || 'it') === 'en' ? 'en' : 'it';
    const IS_EN = LANG === 'en';
    const LOGGED_IN = body.dataset.lbLogged === '1';
    const MY_UID = Number(body.dataset.lbUid || 0);
    const REDUCED_MOTION = Boolean(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);

    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));

    const TABS_CONFIG = {
        collection: {
            subs: [
                { id: 'unique', label: IS_EN ? 'Unique characters' : 'Personaggi unici' },
                { id: 'boxes',  label: IS_EN ? 'Boxes opened' : 'Casse aperte' },
            ],
            ctaHref: `/${LANG}/lootbox`,
            ctaLabel: IS_EN ? 'Open Lootbox' : 'Vai alla Lootbox',
        },
        tower: {
            subs: [],
            ctaHref: `/${LANG}/duelli/`,
            ctaLabel: IS_EN ? 'Climb the Tower' : 'Scala la Torre',
        },
        duels: {
            subs: [
                { id: 'overall', label: IS_EN ? 'All-time' : 'Generale' },
                { id: 'season',  label: IS_EN ? 'Active Season' : 'Stagione attiva' },
                { id: 'daily',   label: IS_EN ? 'Daily Challenge' : 'Sfida del giorno' },
            ],
            ctaHref: `/${LANG}/duelli/`,
            ctaLabel: IS_EN ? 'Play Duels' : 'Gioca ai Duelli',
        },
        // GODO!: la scheda la stampa la pagina solo se il gioco e' aperto a chi guarda.
        godo: {
            subs: [
                { id: 'total',    label: IS_EN ? 'Overall' : 'Totale' },
                { id: 'classic',  label: IS_EN ? 'Classic' : 'Classica' },
                { id: 'ruthless', label: IS_EN ? 'Ruthless' : 'Spietata' },
            ],
            ctaHref: `/${LANG}/godo`,
            ctaLabel: IS_EN ? 'Play GODO!' : 'Gioca a GODO!',
        },
        achievements: {
            subs: [
                { id: 'points', label: IS_EN ? 'Tier points' : 'Punti Tier' },
                { id: 'count',  label: IS_EN ? 'Unlocked count' : 'Sbloccati' },
            ],
            ctaHref: `/${LANG}/achievements`,
            ctaLabel: IS_EN ? 'View Achievements' : 'Vai agli Achievement',
        },
        minigames: {
            subs: [
                { id: 'pullspot',   label: 'Pullspot' },
                { id: 'cripsumdle', label: 'Cripsumdle' },
                { id: 'animespot',  label: 'Animespot' },
                { id: 'goon',       label: 'Goon Generator' },
            ],
            ctaHref: `/${LANG}/pullspot`,
            ctaLabel: IS_EN ? 'Play Pullspot' : 'Gioca a Pullspot',
        },
        economy: {
            subs: [
                { id: 'godos',  label: 'Godos' },
                { id: 'shards', label: 'Godo Shards' },
            ],
            ctaHref: `/${LANG}/shop`,
            ctaLabel: IS_EN ? 'Open Godos Shop' : 'Apri Shop Godos',
        },
        community: {
            subs: [
                { id: 'missions', label: IS_EN ? 'Missions completed' : 'Missioni completate' },
                { id: 'views',    label: IS_EN ? 'Profile views' : 'Visite profilo' },
            ],
            ctaHref: `/${LANG}/missions`,
            ctaLabel: IS_EN ? 'View Missions' : 'Vai alle Missioni',
        },
    };

    const SUB_CTA = {
        'minigames:pullspot':   { href: `/${LANG}/pullspot`, label: IS_EN ? 'Play Pullspot' : 'Gioca a Pullspot' },
        'minigames:cripsumdle': { href: `/${LANG}/cripsumdle`, label: IS_EN ? 'Play Cripsumdle' : 'Gioca a Cripsumdle' },
        'minigames:animespot':  { href: `/${LANG}/animespot`, label: IS_EN ? 'Play Animespot' : 'Gioca ad Animespot' },
        'minigames:goon':       { href: `/${LANG}/goonland/goon-generator`, label: IS_EN ? 'Open Goon Generator' : 'Apri Goon Generator' },
    };

    const state = {
        tab: 'collection',
        sub: 'unique',
        period: 'sempre',
        scope: 'global',
        limit: 50,
        q: '',
    };

    let fetchCtrl = null;
    let meObserver = null;
    let meInView = false;
    let lastData = null;

    const tabsEl = $('#lbTabs');
    const tabsGlider = $('#lbTabsGlider');
    const scopeEl = $('#lbScope');
    const scopeGlider = scopeEl ? $('.lb-scope__glider', scopeEl) : null;
    const subbarEl = $('#lbSubbar');
    const subtabsEl = $('#lbSubtabs');
    const subRightEl = $('#lbSubRight');
    const podiumEl = $('#lbPodium');
    const listCardEl = $('#lbListCard');
    const listHeadEl = $('#lbListHead');
    const rowsEl = $('#lbRows');
    const moreWrapEl = $('#lbMoreWrap');
    const moreBtnEl = $('#lbMoreBtn');
    const searchEl = $('#lbSearch');
    const searchClearEl = $('#lbSearchClear');
    const dockEl = $('#lbDock');

    /* ── URL Sync ──────────────────────────────────────────────────────── */

    const readUrl = () => {
        const sp = new URLSearchParams(window.location.search);
        const tab = (sp.get('tab') || 'collection').toLowerCase();
        // Una scheda che la pagina non ha stampato (GODO! chiuso) vale come nessuna scheda.
        state.tab = TABS_CONFIG[tab] && tabsEl && tabsEl.querySelector(`[data-lb-tab="${tab}"]`) ? tab : 'collection';

        const cfg = TABS_CONFIG[state.tab];
        const sub = (sp.get('sub') || '').toLowerCase();
        if (cfg.subs.length) {
            state.sub = cfg.subs.some((s) => s.id === sub) ? sub : cfg.subs[0].id;
        } else {
            state.sub = '';
        }

        const per = (sp.get('period') || 'sempre').toLowerCase();
        state.period = ['sempre', 'mese', 'settimana'].includes(per) ? per : 'sempre';

        const sc = (sp.get('scope') || 'global').toLowerCase();
        state.scope = (LOGGED_IN && sc === 'friends') ? 'friends' : 'global';

        state.q = (sp.get('q') || '').trim();
        if (searchEl) searchEl.value = state.q;
        if (searchClearEl) searchClearEl.hidden = !state.q;
    };

    const writeUrl = (push = false) => {
        const sp = new URLSearchParams();
        if (state.tab !== 'collection') sp.set('tab', state.tab);
        const cfg = TABS_CONFIG[state.tab];
        if (cfg.subs.length && state.sub && state.sub !== cfg.subs[0].id) sp.set('sub', state.sub);
        if (state.tab === 'minigames' && ['animespot', 'pullspot', 'cripsumdle'].includes(state.sub) && state.period !== 'sempre') {
            sp.set('period', state.period);
        }
        if (state.scope === 'friends') sp.set('scope', 'friends');
        if (state.q) sp.set('q', state.q);

        const qs = sp.toString();
        const url = window.location.pathname + (qs ? `?${qs}` : '');
        try {
            if (push) history.pushState(null, '', url);
            else history.replaceState(null, '', url);
        } catch { /* ignore */ }
    };

    /* ── Gliders ───────────────────────────────────────────────────────── */

    const moveGlider = (container, glider, activeSelector, instant = false) => {
        if (!container || !glider) return;
        const btn = $(activeSelector, container);
        if (!btn) {
            glider.style.opacity = '0';
            return;
        }
        if (instant) glider.style.transition = 'none';
        glider.style.opacity = '1';
        glider.style.transform = `translate3d(${btn.offsetLeft}px, 0, 0)`;
        glider.style.width = `${btn.offsetWidth}px`;
        if (instant) {
            glider.getBoundingClientRect();
            glider.style.transition = '';
        }
    };

    const syncControlsUi = (instant = false) => {
        $$('.lb-tab', tabsEl).forEach((b) => {
            const on = b.dataset.lbTab === state.tab;
            b.classList.toggle('is-active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
            if (on && !instant && b.scrollIntoView) {
                b.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
            }
        });
        moveGlider(tabsEl, tabsGlider, '.lb-tab.is-active', instant);

        if (scopeEl) {
            $$('.lb-scope__btn', scopeEl).forEach((b) => {
                const on = b.dataset.lbScope === state.scope;
                b.classList.toggle('is-active', on);
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            moveGlider(scopeEl, scopeGlider, '.lb-scope__btn.is-active', instant);
        }

        renderSubbar(lastData?.meta || null);
    };

    const renderSubbar = (meta) => {
        const cfg = TABS_CONFIG[state.tab];
        const hasSubs = cfg.subs.length > 0;
        const hasPeriod = state.tab === 'minigames' && ['animespot', 'pullspot', 'cripsumdle'].includes(state.sub);
        const hasCount = meta && typeof meta.total_players === 'number' && meta.total_players > 0;
        const hasSeason = state.tab === 'duels' && state.sub === 'season' && meta?.active_season;
        const hasDaily = state.tab === 'duels' && state.sub === 'daily' && meta?.daily_title;

        if (!hasSubs && !hasPeriod && !hasCount) {
            subbarEl.hidden = true;
            return;
        }
        subbarEl.hidden = false;

        subtabsEl.innerHTML = cfg.subs.map((s) => `
            <button type="button" class="lb-subtab${s.id === state.sub ? ' is-active' : ''}" data-lb-sub="${esc(s.id)}" role="tab" aria-selected="${s.id === state.sub ? 'true' : 'false'}">
                ${esc(s.label)}
            </button>
        `).join('');

        $$('[data-lb-sub]', subtabsEl).forEach((b) => {
            b.addEventListener('click', () => {
                if (state.sub === b.dataset.lbSub) return;
                state.sub = b.dataset.lbSub;
                state.limit = 50;
                writeUrl(false);
                loadBoard();
            });
        });

        const rightParts = [];
        if (hasPeriod) {
            const periods = [
                ['sempre', IS_EN ? 'All-time' : 'Sempre'],
                ['mese', IS_EN ? 'Month' : 'Mese'],
                ['settimana', IS_EN ? 'Week' : 'Settimana'],
            ];
            rightParts.push(`
                <div class="lb-period-group" role="group" aria-label="Period">
                    ${periods.map(([id, lbl]) => `
                        <button type="button" class="lb-period-btn${state.period === id ? ' is-active' : ''}" data-lb-period="${id}">${esc(lbl)}</button>
                    `).join('')}
                </div>
            `);
        }
        if (hasSeason) {
            const s = meta.active_season;
            const label = s.name ? `${IS_EN ? 'Season' : 'Stagione'} ${s.number} · ${s.name}` : `${IS_EN ? 'Season' : 'Stagione'} ${s.number}`;
            rightParts.push(`<span class="lb-meta-pill"><i class="fa-solid fa-fire"></i> ${esc(label)}</span>`);
        }
        if (hasDaily) {
            rightParts.push(`<span class="lb-meta-pill"><i class="fa-solid fa-calendar-day"></i> ${esc(meta.daily_title)}</span>`);
        }
        if (hasCount) {
            const n = Number(meta.total_players).toLocaleString(IS_EN ? 'en-US' : 'it-IT');
            rightParts.push(`<span class="lb-meta-pill">${n} ${IS_EN ? 'players' : 'giocatori'}</span>`);
        }
        subRightEl.innerHTML = rightParts.join('');

        $$('[data-lb-period]', subRightEl).forEach((b) => {
            b.addEventListener('click', () => {
                if (state.period === b.dataset.lbPeriod) return;
                state.period = b.dataset.lbPeriod;
                state.limit = 50;
                writeUrl(false);
                loadBoard();
            });
        });
    };

    /* ── Rendering Helpers (Cosmetics-first) ───────────────────────────── */

    const renderAvatar = (entry, size, hostClass) => {
        const C = window.CripsumCosm;
        const f = entry.cosm?.f || null;
        const hasF = Boolean(C && f && f.t);
        const frameHtml = hasF ? C.frame(f, C.lodFor(size)) : '';
        return `
            <span class="${hostClass}${hasF ? ' cosm-host' : ''}" style="--s:${size}px">
                <img src="${esc(entry.avatar)}" alt="${esc(entry.display_name)}" loading="lazy" decoding="async">
                ${frameHtml}
            </span>`;
    };

    const renderName = (entry, lite = false) => {
        const C = window.CripsumCosm;
        const n = entry.cosm?.n || null;
        if (C && n && n.t) return C.name(entry.display_name, n, { lite });
        return `<span class="cosm-n">${esc(entry.display_name)}</span>`;
    };

    const renderBadges = (entry) => {
        const C = window.CripsumCosm;
        return C && entry.cosm?.b ? C.badges(entry.cosm.b, LANG) : '';
    };

    const renderTitle = (entry, small = false) => {
        const C = window.CripsumCosm;
        return C && entry.cosm?.ti ? C.title(entry.cosm.ti, LANG, { small }) : '';
    };

    const renderPill = (extra) => {
        if (!extra || !extra.pill) return '';
        const tone = extra.pill_tone ? ` lb-pill--${esc(extra.pill_tone)}` : '';
        return `<span class="lb-pill${tone}">${esc(extra.pill)}</span>`;
    };

    const renderVal = (entry) => {
        const ico = entry.extra?.currency_icon
            ? `<img class="lb-coin" src="${esc(entry.extra.currency_icon)}" alt="">`
            : '';
        return `${ico}<span class="lb-val-num" data-target-val="${esc(entry.display_value)}" data-raw-val="${Number(entry.value || 0)}">${esc(entry.display_value)}</span>`;
    };

    const renderPodiumCard = (entry) => {
        const pos = Number(entry.position);
        const isMe = MY_UID > 0 && Number(entry.id) === MY_UID;
        const C = window.CripsumCosm;
        const k = entry.cosm?.k || null;
        const hasK = Boolean(C && k && k.t);
        const bgHtml = hasK
            ? `<div class="lb-pod__bg cosm-k"${C.cardAttrs(k, true)}>${C.cardLayer(k, !REDUCED_MOTION)}</div>`
            : '';
        const avaSize = pos === 1 ? 92 : 76;
        const crown = pos === 1 ? '<i class="fa-solid fa-crown" aria-hidden="true"></i>' : '';
        const titleHtml = renderTitle(entry, true);
        const pct = typeof entry.extra?.pct === 'number' ? entry.extra.pct : null;
        const prem = entry.is_premium ? '<img class="cr-premium-gem lb-prem" src="/img/premium.svg" alt="Premium" title="Premium">' : '';

        return `
            <a class="lb-pod lb-pod--${pos}${isMe ? ' is-me' : ''}" href="/u/${encodeURIComponent(entry.username)}"${isMe ? ' data-lb-me-el="1"' : ''}>
                ${bgHtml}
                <span class="lb-pod__rank">${crown}#${pos}</span>
                ${isMe ? `<span class="lb-pod__me">${IS_EN ? 'You' : 'Tu'}</span>` : ''}
                ${renderAvatar(entry, avaSize, 'lb-pod__ava')}
                <div class="lb-pod__who">
                    <div class="lb-pod__name">
                        ${renderName(entry, false)}
                        ${prem}
                        ${renderBadges(entry)}
                    </div>
                    ${titleHtml ? `<div class="lb-pod__title">${titleHtml}</div>` : ''}
                    ${renderPill(entry.extra)}
                </div>
                <div class="lb-pod__stat">
                    <div class="lb-pod__val">${renderVal(entry)}</div>
                    ${entry.extra?.sub_text ? `<div class="lb-pod__sub">${esc(entry.extra.sub_text)}</div>` : ''}
                    ${pct !== null ? `<div class="lb-pod__bar"><i class="${pct >= 100 ? 'is-full' : ''}" style="width:${Math.max(4, pct)}%"></i></div>` : ''}
                </div>
            </a>`;
    };

    const renderRow = (entry, idx) => {
        const pos = Number(entry.position);
        const isMe = MY_UID > 0 && Number(entry.id) === MY_UID;
        const late = idx >= 20;
        const rankCls = pos <= 3 ? ` lb-row__rank--${pos}` : '';
        const titleHtml = renderTitle(entry, true);
        const pillHtml = renderPill(entry.extra);
        const pct = typeof entry.extra?.pct === 'number' ? entry.extra.pct : null;
        const prem = entry.is_premium ? '<img class="cr-premium-gem lb-prem" src="/img/premium.svg" alt="Premium" title="Premium">' : '';

        return `
            <a class="lb-row${isMe ? ' is-me' : ''}${late ? ' lb-row--late' : ''}"
               style="--i:${Math.min(idx, 13)}"
               href="/u/${encodeURIComponent(entry.username)}"
               ${isMe ? ' data-lb-me-el="1"' : ''}>
                <span class="lb-row__rank${rankCls}">#${pos}</span>
                ${renderAvatar(entry, 44, 'lb-ava')}
                <div class="lb-row__who">
                    <div class="lb-row__line">
                        <span class="lb-row__name">${renderName(entry, true)}</span>
                        ${prem}
                        ${renderBadges(entry)}
                        ${isMe ? `<span class="lb-tag-me">${IS_EN ? 'You' : 'Tu'}</span>` : ''}
                        ${titleHtml}
                    </div>
                    ${entry.extra?.sub_text ? `<div class="lb-row__sub">${esc(entry.extra.sub_text)}</div>` : ''}
                </div>
                <div class="lb-row__right">
                    ${pillHtml}
                    <div class="lb-metric">
                        <span class="lb-metric__val">${renderVal(entry)}</span>
                        ${pct !== null
                            ? `<span class="lb-metric__bar"><i class="${pct >= 100 ? 'is-full' : ''}" style="width:${Math.max(4, pct)}%"></i></span>`
                            : ''}
                    </div>
                    <i class="fa-solid fa-chevron-right lb-row__go" aria-hidden="true"></i>
                </div>
            </a>`;
    };

    /* ── Count-up leggero sui 3 valori del podio ───────────────────────── */

    const animatePodiumNumbers = () => {
        if (REDUCED_MOTION) return;
        const els = $$('.lb-pod .lb-val-num', podiumEl);
        els.forEach((el) => {
            const targetStr = el.dataset.targetVal || '';
            const raw = Number(el.dataset.rawVal || 0);
            // Salta i formati tempo (mm:ss.cc) o valori non numerici
            if (!Number.isFinite(raw) || raw <= 1 || targetStr.includes(':')) return;
            const match = targetStr.match(/^([^\d]*)([\d.,]+)(.*)$/);
            if (!match) return;
            const [, prefix, numPart, suffix] = match;
            const targetNum = parseInt(numPart.replace(/[.,]/g, ''), 10);
            if (!Number.isFinite(targetNum) || targetNum <= 1) return;

            const startVal = Math.max(0, Math.floor(targetNum * 0.72));
            const duration = 340;
            const t0 = performance.now();
            const locale = IS_EN ? 'en-US' : 'it-IT';

            const tick = (now) => {
                const p = Math.min(1, (now - t0) / duration);
                const eased = 1 - Math.pow(1 - p, 3);
                const cur = Math.round(startVal + (targetNum - startVal) * eased);
                el.textContent = p >= 1 ? targetStr : `${prefix}${cur.toLocaleString(locale)}${suffix}`;
                if (p < 1) requestAnimationFrame(tick);
            };
            requestAnimationFrame(tick);
        });
    };

    /* ── Dock Sticky «La tua posizione» ────────────────────────────────── */

    const updateDockVisibility = () => {
        if (!dockEl) return;
        const hasContent = dockEl.dataset.ready === '1';
        if (!hasContent) {
            dockEl.hidden = true;
            dockEl.classList.remove('is-visible');
            return;
        }
        dockEl.hidden = false;
        dockEl.classList.toggle('is-visible', !meInView);
    };

    const setupMeObserver = () => {
        if (meObserver) {
            meObserver.disconnect();
            meObserver = null;
        }
        const meEl = $('[data-lb-me-el="1"]');
        if (!meEl) {
            meInView = false;
            updateDockVisibility();
            return;
        }
        meObserver = new IntersectionObserver((entries) => {
            meInView = Boolean(entries[0]?.isIntersecting);
            updateDockVisibility();
        }, { threshold: 0.25 });
        meObserver.observe(meEl);
    };

    const renderDock = (data) => {
        if (!dockEl || !LOGGED_IN) return;
        const me = data.me;
        const cfg = TABS_CONFIG[state.tab];
        const subCta = SUB_CTA[`${state.tab}:${state.sub}`];
        const ctaHref = subCta ? subCta.href : cfg.ctaHref;
        const ctaLabel = subCta ? subCta.label : cfg.ctaLabel;

        if (!me) {
            if (!data.meta?.available) {
                dockEl.dataset.ready = '0';
                updateDockVisibility();
                return;
            }
            dockEl.dataset.ready = '1';
            dockEl.innerHTML = `
                <div class="lb-dock__left">
                    <span class="lb-dock__rank">—</span>
                    <div class="lb-dock__info">
                        <div class="lb-dock__top">${IS_EN ? 'Not ranked yet in this leaderboard' : 'Non sei ancora in questa classifica'}</div>
                        <div class="lb-dock__gap">${IS_EN ? 'Play or unlock progress to enter the rankings.' : 'Gioca o sblocca progressi per entrare in classifica.'}</div>
                    </div>
                </div>
                <a class="lb-dock__btn" href="${esc(ctaHref)}">${esc(ctaLabel)} <i class="fa-solid fa-arrow-right"></i></a>`;
            setupMeObserver();
            return;
        }

        let gapText = '';
        if (me.gap) {
            const unit = data.meta?.unit && data.meta.unit !== 'ms' ? ` ${data.meta.unit}` : '';
            if (me.gap.kind === 'leader') {
                gapText = IS_EN
                    ? `Leading by +${me.gap.diff_display}${unit} ahead of #2 (${me.gap.target_username})`
                    : `In testa con +${me.gap.diff_display}${unit} su #2 (${me.gap.target_username})`;
            } else if (me.gap.diff === 0) {
                gapText = IS_EN
                    ? `Tied with #${me.gap.target_position} (${me.gap.target_username})`
                    : `A pari merito con #${me.gap.target_position} (${me.gap.target_username})`;
            } else {
                gapText = IS_EN
                    ? `${me.gap.diff_display}${unit} away from #${me.gap.target_position} (${me.gap.target_username})`
                    : `Ti mancano ${me.gap.diff_display}${unit} per #${me.gap.target_position} (${me.gap.target_username})`;
            }
        } else {
            gapText = IS_EN ? 'You are the only ranked player here!' : 'Sei l\'unico in classifica finora!';
        }

        const meElExists = Boolean($('[data-lb-me-el="1"]'));
        dockEl.dataset.ready = '1';
        dockEl.innerHTML = `
            <div class="lb-dock__left">
                <span class="lb-dock__rank">#${Number(me.position)}</span>
                ${renderAvatar(me, 38, 'lb-ava lb-dock__ava')}
                <div class="lb-dock__info">
                    <div class="lb-dock__top">
                        <span>${renderName(me, true)}</span>
                        <span>·</span>
                        <span>${renderVal(me)}</span>
                    </div>
                    <div class="lb-dock__gap">${esc(gapText)}</div>
                </div>
            </div>
            ${meElExists
                ? `<button type="button" class="lb-dock__btn" id="lbJumpMe"><i class="fa-solid fa-crosshairs"></i> ${IS_EN ? 'Go to my row' : 'Vai alla mia riga'}</button>`
                : `<a class="lb-dock__btn" href="/u/${encodeURIComponent(me.username)}"><i class="fa-solid fa-user"></i> ${IS_EN ? 'My profile' : 'Il mio profilo'}</a>`}`;

        $('#lbJumpMe', dockEl)?.addEventListener('click', () => {
            const target = $('[data-lb-me-el="1"]');
            if (!target) return;
            target.scrollIntoView({ behavior: REDUCED_MOTION ? 'auto' : 'smooth', block: 'center' });
            target.classList.remove('is-flash');
            void target.offsetWidth;
            target.classList.add('is-flash');
        });

        if (window.CripsumCosm?.observe) window.CripsumCosm.observe(dockEl);
        setupMeObserver();
    };

    /* ── Skeletons & Empty States ──────────────────────────────────────── */

    const renderSkeleton = () => {
        podiumEl.innerHTML = state.q
            ? ''
            : '<div class="lb-skel-pod lb-skel-pod--2"></div><div class="lb-skel-pod lb-skel-pod--1"></div><div class="lb-skel-pod lb-skel-pod--3"></div>';
        listHeadEl.hidden = true;
        moreWrapEl.hidden = true;
        rowsEl.innerHTML = Array.from({ length: 8 }, () => '<div class="lb-skel-row"></div>').join('');
    };

    const renderEmpty = (icon, title, text, ctaHref = '', ctaLabel = '') => {
        podiumEl.innerHTML = '';
        listHeadEl.hidden = true;
        moreWrapEl.hidden = true;
        rowsEl.innerHTML = `
            <div class="lb-empty">
                <i class="${icon}" aria-hidden="true"></i>
                <strong>${esc(title)}</strong>
                ${text ? `<p>${esc(text)}</p>` : ''}
                ${ctaHref ? `<a class="lb-empty__cta" href="${esc(ctaHref)}">${esc(ctaLabel)} <i class="fa-solid fa-arrow-right"></i></a>` : ''}
            </div>`;
    };

    /* ── Fetch & Render ────────────────────────────────────────────────── */

    const loadBoard = async () => {
        syncControlsUi(false);
        if (fetchCtrl) fetchCtrl.abort();
        fetchCtrl = new AbortController();

        renderSkeleton();

        const params = new URLSearchParams({
            tab: state.tab,
            sub: state.sub,
            period: state.period,
            scope: state.scope,
            limit: String(state.limit),
            q: state.q,
            lang: LANG,
        });

        try {
            const res = await fetch(`/api/leaderboard.php?${params}`, {
                credentials: 'same-origin',
                signal: fetchCtrl.signal,
                headers: { Accept: 'application/json' },
            });
            const data = await res.json();
            if (!res.ok || !data.ok) {
                throw new Error(data.error || (IS_EN ? 'Failed to load leaderboard' : 'Errore caricamento classifica'));
            }
            lastData = data;
            renderSubbar(data.meta || null);

            const podium = Array.isArray(data.podium) ? data.podium : [];
            const rows = Array.isArray(data.rows) ? data.rows : [];
            const cfg = TABS_CONFIG[state.tab];
            const subCta = SUB_CTA[`${state.tab}:${state.sub}`];
            const ctaHref = subCta ? subCta.href : cfg.ctaHref;
            const ctaLabel = subCta ? subCta.label : cfg.ctaLabel;

            if (data.meta?.available === false) {
                const msg = state.tab === 'duels' && state.sub === 'season'
                    ? (IS_EN ? 'There is no active ranked season right now. Switch to All-time to see the global Duel rankings.' : 'Non c\'è nessuna stagione attiva al momento. Passa a «Generale» per la classifica globale dei Duelli.')
                    : (IS_EN ? 'This leaderboard is not available yet.' : 'Questa classifica non è ancora attiva.');
                renderEmpty('fa-solid fa-hourglass-half', IS_EN ? 'Not available yet' : 'Non ancora disponibile', msg);
                renderDock(data);
                return;
            }

            if (!podium.length && !rows.length) {
                if (state.q) {
                    renderEmpty(
                        'fa-solid fa-magnifying-glass',
                        IS_EN ? `No player matching “${state.q}”` : `Nessun giocatore trovato per «${state.q}»`,
                        IS_EN ? 'Try another username or clear the search filter.' : 'Prova con un altro username oppure cancella il filtro di ricerca.'
                    );
                } else if (state.scope === 'friends') {
                    renderEmpty(
                        'fa-solid fa-user-group',
                        IS_EN ? 'No friends ranked here yet' : 'Nessun amico in questa classifica',
                        IS_EN ? 'None of your friends have a score in this mode yet.' : 'Nessuno dei tuoi amici ha ancora un punteggio in questa modalità.',
                        ctaHref,
                        ctaLabel
                    );
                } else {
                    renderEmpty(
                        'fa-solid fa-trophy',
                        IS_EN ? 'No entries yet' : 'Classifica ancora vuota',
                        IS_EN ? 'Be the first to claim the #1 spot!' : 'Sii il primo a conquistare il primo posto!',
                        ctaHref,
                        ctaLabel
                    );
                }
                renderDock(data);
                return;
            }

            podiumEl.innerHTML = podium.map(renderPodiumCard).join('');
            rowsEl.innerHTML = rows.map(renderRow).join('');

            if (data.is_search) {
                listHeadEl.hidden = false;
                const count = Number(data.meta?.filtered_total || rows.length);
                listHeadEl.innerHTML = `<span>${IS_EN ? `Search results (${count})` : `Risultati ricerca (${count})`}</span><span>${IS_EN ? 'True rank shown' : 'Posizione reale'}</span>`;
            } else if (rows.length) {
                listHeadEl.hidden = false;
                listHeadEl.innerHTML = `<span>${IS_EN ? 'Player' : 'Giocatore'}</span><span>${IS_EN ? 'Score' : 'Punteggio'}</span>`;
            } else {
                listHeadEl.hidden = true;
            }

            moreWrapEl.hidden = !data.meta?.has_more || state.limit >= 100;

            animatePodiumNumbers();
            if (window.CripsumCosm?.observe) {
                window.CripsumCosm.observe(podiumEl);
                window.CripsumCosm.observe(rowsEl);
            }
            renderDock(data);
        } catch (err) {
            if (err.name === 'AbortError') return;
            renderEmpty('fa-solid fa-triangle-exclamation', IS_EN ? 'Could not load leaderboard' : 'Classifica non caricata', err.message);
        }
    };

    /* ── Event Bindings ────────────────────────────────────────────────── */

    const bindEvents = () => {
        $$('.lb-tab', tabsEl).forEach((btn) => {
            btn.addEventListener('click', () => {
                const nextTab = btn.dataset.lbTab;
                if (!nextTab || nextTab === state.tab) return;
                state.tab = nextTab;
                const cfg = TABS_CONFIG[nextTab];
                state.sub = cfg.subs.length ? cfg.subs[0].id : '';
                state.limit = 50;
                writeUrl(false);
                loadBoard();
            });
        });

        if (scopeEl) {
            $$('.lb-scope__btn', scopeEl).forEach((btn) => {
                btn.addEventListener('click', () => {
                    const nextScope = btn.dataset.lbScope;
                    if (!nextScope || nextScope === state.scope) return;
                    state.scope = nextScope;
                    state.limit = 50;
                    writeUrl(false);
                    loadBoard();
                });
            });
        }

        if (searchEl) {
            let timer = null;
            searchEl.addEventListener('input', () => {
                const val = searchEl.value.trim();
                if (searchClearEl) searchClearEl.hidden = !val;
                clearTimeout(timer);
                timer = setTimeout(() => {
                    if (state.q === val) return;
                    state.q = val;
                    state.limit = 50;
                    writeUrl(false);
                    loadBoard();
                }, 240);
            });
        }

        searchClearEl?.addEventListener('click', () => {
            if (!searchEl) return;
            searchEl.value = '';
            searchClearEl.hidden = true;
            if (state.q !== '') {
                state.q = '';
                state.limit = 50;
                writeUrl(false);
                loadBoard();
            }
            searchEl.focus();
        });

        moreBtnEl?.addEventListener('click', () => {
            state.limit = 100;
            loadBoard();
        });

        window.addEventListener('popstate', () => {
            readUrl();
            state.limit = 50;
            loadBoard();
        });

        const ro = new ResizeObserver(() => {
            moveGlider(tabsEl, tabsGlider, '.lb-tab.is-active', true);
            if (scopeEl) moveGlider(scopeEl, scopeGlider, '.lb-scope__btn.is-active', true);
        });
        if (tabsEl) ro.observe(tabsEl);
        if (scopeEl) ro.observe(scopeEl);

        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(() => {
                moveGlider(tabsEl, tabsGlider, '.lb-tab.is-active', true);
                if (scopeEl) moveGlider(scopeEl, scopeGlider, '.lb-scope__btn.is-active', true);
            }).catch(() => {});
        }
    };

    const init = () => {
        readUrl();
        bindEvents();
        syncControlsUi(true);
        loadBoard();
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
