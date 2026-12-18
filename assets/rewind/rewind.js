/*
 * Cripsum™ — Rewind 2026: avvio.
 *
 * Chiede il Rewind a /api/rewind/get.php, lo trasforma nei dati che le slide
 * si aspettano (RW.view) e monta il lettore. Qui stanno anche i comandi
 * (tocchi, tasti, pausa, audio), il cambio di periodo per i Premium e i
 * pulsanti della card.
 *
 * Il payload e' gia' calcolato dal server: qui si fanno solo conversioni di
 * forma (date leggibili, il calendario disegnato per mesi, i colori delle
 * rarita'), nessun conteggio nuovo.
 */
(async () => {
    'use strict';
    const RW = window.RW;
    const L = RW.L;
    const lang = RW.lang;

    RW.frame = document.querySelector('[data-frame]');
    RW.fx = document.querySelector('[data-fx]');

    // ── Testi fissi ────────────────────────────────────────────

    const MONTHS = L('gennaio febbraio marzo aprile maggio giugno luglio agosto settembre ottobre novembre dicembre', 'January February March April May June July August September October November December').split(' ');
    const MONTHS_SHORT = L('Gen Feb Mar Apr Mag Giu Lug Ago Set Ott Nov Dic', 'Jan Feb Mar Apr May Jun Jul Aug Sep Oct Nov Dec').split(' ');
    const PAGES = {
        home: 'Home', profilo: L('Profili', 'Profiles'), rewind: 'Rewind', chat: 'Chat', 'global-chat': L('Chat globale', 'Global chat'),
        inbox: 'Inbox', amici: L('Amici', 'Friends'), lootbox: 'Lootbox', gacha: 'Shop Godos', negozio: L('Negozio', 'Store'),
        inventario: L('Inventario', 'Inventory'), achievements: 'Achievement', missions: L('Missioni', 'Missions'),
        pullspot: 'Pullspot', animespot: 'Animespot', cripsumdle: 'Cripsumdle', godo: 'GODO!', game: L('Duelli', 'Duels'),
        gambling: 'Gambling', goonland: 'GoonLand', shitpost: 'Shitpost', rimasti: 'Top Rimasti', cripsumpedia: 'CripsumPedia',
        edits: 'Edits', download: 'Download', tiktokpedia: 'TikTokPedia', merch: 'Merch', donazioni: L('Donazioni', 'Donations'),
        impostazioni: L('Impostazioni', 'Settings'), classifica: L('Classifica', 'Leaderboard'), esports: 'OHPY', lore: 'Lore',
        chisiamo: L('Chi siamo', 'About us'), bot: 'Bot', altro: L('Altro', 'Other'),
    };
    const RARITY = {
        comune: [L('Comuni', 'Common'), '#9ca3af'], raro: [L('Rari', 'Rare'), '#38bdf8'], epico: [L('Epici', 'Epic'), '#c084fc'],
        leggendario: [L('Leggendari', 'Legendary'), '#fbbf24'], speciale: [L('Speciali', 'Special'), '#e879f9'],
        segreto: [L('Segreti', 'Secret'), '#a855f7'], theone: ['The One', '#3b82f6'],
    };
    const RARITY_ONE = { comune: L('Comune', 'Common'), raro: L('Raro', 'Rare'), epico: L('Epico', 'Epic'), leggendario: L('Leggendario', 'Legendary'), speciale: L('Speciale', 'Special'), segreto: L('Segreto', 'Secret'), theone: 'The One' };
    const COSMETIC = { comune: '#9ca3af', raro: '#38bdf8', epico: '#c084fc', leggendario: '#fbbf24', mitico: '#f4f1ea' };
    const PERSONAS = {
        nottambulo: [L('Il Nottambulo', 'The Night Owl'), 'fa-solid fa-moon'],
        collezionista: [L('Il Collezionista', 'The Collector'), 'fa-solid fa-gem'],
        sociale: [L('L\'Anima della Chat', 'The Chat Soul'), 'fa-solid fa-comments'],
        competitivo: [L('Il Competitivo', 'The Competitor'), 'fa-solid fa-trophy'],
        architetto: [L('L\'Architetto', 'The Architect'), 'fa-solid fa-palette'],
        completista: [L('Il Completista', 'The Completionist'), 'fa-solid fa-list-check'],
        creatore: [L('Il Creatore', 'The Creator'), 'fa-solid fa-wand-magic-sparkles'],
        maratoneta: [L('Il Maratoneta', 'The Marathoner'), 'fa-solid fa-fire-flame-curved'],
        fantasma: [L('Il Fantasma', 'The Ghost'), 'fa-solid fa-ghost'],
        esploratore: [L('L\'Esploratore', 'The Explorer'), 'fa-solid fa-compass'],
        scalatore: [L('Lo Scalatore', 'The Climber'), 'fa-solid fa-chess-rook'],
        baro: [L('Il Baro', 'The Card Shark'), 'fa-solid fa-clone'],
    };
    const GAMES = {
        godo: ['GODO!', L('il gioco di carte da tavolo', 'the table card game')],
        duelli: [L('Duelli', 'Duels'), L('carte, squadre, classificate', 'cards, teams, ranked')],
        cripsumdle: ['Cripsumdle', L('il personaggio del giorno', 'the character of the day')],
        pullspot: ['Pullspot', L('indovina il personaggio', 'guess the character')],
        animespot: ['Animespot', L('le sigle degli anime', 'anime openings')],
        torre: [L('La Torre', 'The Tower'), L('un piano alla volta', 'one floor at a time')],
    };

    const fmt = RW.fmt;
    const parseDay = (s) => { const [y, m, d] = String(s).slice(0, 10).split('-').map(Number); return Date.UTC(y, m - 1, d); };
    const dotted = (s) => { const [y, m, d] = String(s).slice(0, 10).split('-'); return `${d}.${m}.${y}`; };
    const longDate = (s) => { const t = new Date(parseDay(s)); return L(`${t.getUTCDate()} ${MONTHS[t.getUTCMonth()]}`, `${MONTHS[t.getUTCMonth()]} ${t.getUTCDate()}`); };
    const duration = (sec) => {
        const h = Math.floor(sec / 3600);
        const m = Math.round((sec % 3600) / 60);
        return h > 0 ? `${h} h${m ? ' ' + m + ' min' : ''}` : `${m} min`;
    };
    const num = (v) => Number(v) || 0;

    // ── Dal payload ai dati delle slide ────────────────────────

    function toView(p, access) {
        const u = p.user || {};
        const t = p.time || {};
        const h = p.hours || {};
        const g = p.games || {};
        const period = p.period || {};
        const months = p.months || {};
        const persona = p.persona || {};

        const view = {
            story: Array.isArray(p.story) ? p.story : [],
            edition: num(access && access.edition) || new Date().getFullYear(),
            user: {
                username: u.username || '', display: u.display_name || u.username || '', avatar: u.avatar || '/img/Susremaster.png',
                avatarBg: '#cfe4ff', number: num(u.id), nsfw: !!u.adult, accent: /^#[0-9a-f]{3,8}$/i.test(u.accent_color || '') ? u.accent_color : '#ff3b2b',
            },
            period: { key: period.key || 'r365', start: dotted(period.start || '2026-01-01'), end: dotted(period.end || '2026-12-31') },
        };

        // tempo
        view.time = {
            hours: num(t.hours),
            guesses: (p.quiz && p.quiz.hours) || [],
            daysActive: num(t.days_active),
            streak: num(months.longest_streak) || num(t.longest_streak),
            sessions: num(t.sessions),
            longest: t.longest_session ? duration(num(t.longest_session)) : '',
        };

        // orario: fasce che sommano a 100
        const split = [num(h.share_night), num(h.share_morning), num(h.share_day)];
        split.push(h.share_evening != null ? num(h.share_evening) : Math.max(0, 100 - split[0] - split[1] - split[2]));
        const labels = [[L('Notte', 'Night'), '00–06'], [L('Mattina', 'Morning'), '06–12'], [L('Pomeriggio', 'Afternoon'), '12–18'], [L('Sera', 'Evening'), '18–24']];
        const topSplit = h.chronotype === 'nottambulo' ? 0 : split.indexOf(Math.max(...split));
        view.hours = {
            hasData: !!h.has_data,
            histogram: Array.isArray(h.buckets) ? h.buckets.map(num) : Array(24).fill(0),
            peak: num(h.peak_hour),
            chrono: h.chronotype || 'equilibrato',
            split: labels.map(([label, range], i) => ({ label, range, p: split[i], top: i === topSplit })),
        };

        // calendario: i 12 mesi, ogni giorno dell'ultimo anno una volta sola
        view.calendar = calendarView(p.calendar || {}, period, months);

        // mesi
        const list = Array.isArray(months.list) ? months.list : [];
        const bars = list.slice(-12).map((m) => ({ label: MONTHS_SHORT[Number(m.month.slice(5, 7)) - 1], hours: num(m.hours), ym: m.month }));
        const best = months.best || null;
        const bestIdx = best ? bars.findIndex((b) => b.ym === best.month) : -1;
        if (bestIdx >= 0) bars[bestIdx].best = true;
        const monthName = (ym) => {
            const name = MONTHS[Number(ym.slice(5, 7)) - 1];
            const cap = name.charAt(0).toUpperCase() + name.slice(1);
            return period.key === 'all' ? `${cap} ${ym.slice(0, 4)}` : cap;
        };
        const active = bars.filter((b) => b.hours > 0 && !b.best);
        const calm = active.length ? active.reduce((a, b) => (b.hours < a.hours ? b : a)) : null;
        view.months = {
            bars,
            best: best ? { name: monthName(best.month), hours: num(best.hours), summer: ['06', '07', '08'].includes(best.month.slice(5, 7)) } : null,
            calm: calm ? { name: monthName(calm.ym).toLowerCase(), hours: calm.hours } : null,
        };

        // posti
        view.pages = ((p.pages && p.pages.top) || []).slice(0, 5).map((x) => ({ name: PAGES[x.key] || x.key, hours: Math.max(1, Math.round(num(x.seconds) / 3600)) }));

        // gacha
        const gc = p.gacha || {};
        view.gacha = { pulls: num(gc.pulls), fresh: num(gc.new_chars), pityMax: num(gc.max_pity), won: num(gc.won_5050), lost: num(gc.lost_5050), spent: num(gc.godos_spent) };
        const coll = p.collection || {};
        const bestPull = gc.best_pull || coll.rarest || null;
        view.rarest = bestPull ? {
            name: bestPull.nome || '', img: bestPull.img_url || null,
            rarityLabel: RARITY_ONE[bestPull.rarita] || bestPull.rarita || '', color: (RARITY[bestPull.rarita] || ['', '#fbbf24'])[1],
            pity: num(bestPull.pity_al_momento) || num(coll.rarest && coll.rarest.pity),
            date: (bestPull.created_at || bestPull.data) ? longDate(bestPull.created_at || bestPull.data) : '',
        } : null;
        if (view.rarest && view.rarest.color === '#9ca3af') view.rarest.color = '#d1d5db';
        // «il pezzo piu' raro della collezione» solo se lo e' davvero
        const RANK = ['comune', 'raro', 'epico', 'leggendario', 'speciale', 'segreto', 'theone'];
        if (view.rarest) view.rarest.top = !coll.rarest || RANK.indexOf(bestPull.rarita) >= RANK.indexOf(coll.rarest.rarita);

        const qc = (p.quiz && p.quiz.characters) || {};
        const most = coll.most_pulled || null;
        view.mostPulled = most ? {
            name: most.nome || '', img: most.img_url || null, times: num(most.pulls),
            choices: (qc.choices || []).map((c) => ({ name: c.name, img: c.img_url || null, right: !!c.right })),
        } : null;
        view.topChars = (qc.top || []).map((c) => ({ name: c.name, img: c.img_url || '', v: num(c.n) }));
        view.collection = {
            owned: num(coll.owned), catalogue: num(coll.catalogue), completion: num(coll.completion), fresh: num(coll.new_in_period),
            rarities: (p.rarities || []).filter((r) => num(r.total) > 0).map((r) => {
                const base = RARITY[r.rarity] || [r.rarity, '#9ca3af'];
                return {
                    label: r.limited ? (lang === 'en' ? `Limited ${base[0].toLowerCase()}` : `${base[0]} limitati`) : base[0],
                    n: num(r.owned), of: num(r.total),
                    // sul fondo chiaro della slide i colori troppo chiari diventano inchiostro
                    color: r.limited ? '#db2777' : (r.rarity === 'comune' ? '#0d0d0e' : (r.rarity === 'speciale' ? '#c026d3' : base[1])),
                };
            }),
        };

        const ev = p.events || {};
        view.events = {
            joined: num(ev.joined), held: num(ev.held), free: num(ev.free), rare: num(ev.rare), saved: num(ev.saved),
            list: (ev.list || []).map((x) => ({ name: lang === 'en' ? x.name_en || x.name : x.name, when: MONTHS[Number(String(x.date).slice(5, 7)) - 1] || '' })),
        };

        // giochi
        const quizGames = (p.quiz && p.quiz.games) || {};
        const godo = p.godo || {};
        const tower = p.tower || {};
        const dle = p.cripsumdle || {};
        const du = p.duels || {};
        const rival = p.rival || null;
        view.games = {
            most: quizGames.most || null,
            choices: (quizGames.options || []).map((id) => ({ id, name: (GAMES[id] || [id])[0], sub: (GAMES[id] || ['', ''])[1] })),
            godo: { hands: num(godo.hands), won: num(godo.won), rate: num(godo.rate), calls: num(godo.calls), catches: num(godo.catches), chain: num(godo.chain) },
            tower: { best: num(tower.best), cleared: num(tower.cleared), bosses: num(tower.bosses) },
            cripsumdle: { played: num(dle.played), won: num(dle.won), first: num(dle.first), streak: num(dle.streak), daily: num(dle.daily), grid: String(dle.grid || '') },
            duels: {
                played: num(du.played), won: num(du.won), ranked: num(du.ranked), rankedWon: num(du.ranked_won), bot: num(du.bot), private: num(du.private),
                peak: num(du.peak), start: du.start == null ? null : num(du.start), rating: Array.isArray(du.rating) ? du.rating.map(num) : [], bestStreak: num(du.best_streak),
            },
            rival: rival ? { name: rival.username, avatar: rival.avatar, beatYou: num(rival.beat_you), youBeat: num(rival.you_beat) } : null,
            pullspot: {
                played: num(g.pullspot_played), won: num(g.pullspot_won), first: num(g.pullspot_first), rate: num(g.pullspot_rate),
                best: g.pullspot_best_who ? { name: g.pullspot_best_who, tries: num(g.pullspot_best) } : null,
            },
            animespot: {
                played: num(g.animespot_played), won: num(g.animespot_won), points: num(g.animespot_points),
                best: g.animespot_best_who ? { name: g.animespot_best_who, level: [null, L('facile', 'easy'), L('medio', 'medium'), L('difficile', 'hard'), L('estremo', 'extreme')][num(g.animespot_best_lvl)] || '' } : null,
            },
        };

        // community
        const so = p.social || {};
        view.social = {
            total: num(so.msg_total), global: num(so.msg_global), private: num(so.msg_private), group: num(so.msg_group),
            friends: num(so.friends_total), newFriends: num(so.friends_added),
            partner: so.top_partner ? { name: so.top_partner.username, avatar: so.top_partner.avatar } : null,
        };
        const co = p.content || {};
        const bp = co.best_post || null;
        const tr = co.top_rimasto || null;
        view.content = {
            posts: num(co.shitposts), rimasti: num(co.rimasti), comments: num(co.comments), likesReceived: num(co.likes_received),
            likesGiven: num(co.likes_given), views: num(co.views_received),
            best: bp ? { title: bp.titolo || '', likes: num(bp.likes), comments: 0, img: bp.media_url || null, when: bp.data_creazione ? longDate(bp.data_creazione) : '' } : null,
            rimasto: tr ? { title: tr.titolo || '', votes: num(tr.votes), img: tr.media_url || null, month: tr.data_creazione ? longDate(tr.data_creazione) : '' } : null,
        };
        const pr = p.profile || {};
        view.profile = { views: num(pr.views_in_period) || num(pr.views_lifetime), allTime: !num(pr.views_in_period), changes: num(pr.changes) };

        // traguardi
        const a = p.achievements || {};
        view.achievements = {
            unlocked: num(a.unlocked_in_period), points: num(a.points_in_period), total: num(a.total_unlocked), catalogue: num(a.catalogue), completion: num(a.completion),
            icons: (a.icons || []).filter((x) => x.img_url).map((x) => ({ img: x.img_url, name: lang === 'en' ? x.name_en || x.name : x.name })),
            rarest: a.rarest ? { name: (lang === 'en' ? a.rarest.nome_en : '') || a.rarest.nome, img: a.rarest.img_url || null, share: a.rarest.owners_pct ?? null } : null,
        };
        view.missions = { completed: num((p.missions || {}).completed), claimed: num((p.missions || {}).claimed) };
        const ec = p.economy || {};
        view.economy = { earned: num(ec.earned), spent: num(ec.spent), net: num(ec.net), balance: num(ec.balance) };
        const sh = p.shop || {};
        view.shop = {
            purchases: num(sh.purchases), spent: num(sh.spent),
            items: (sh.items || []).map((x) => ({ name: lang === 'en' ? x.name_en || x.name : x.name, price: num(x.price), color: COSMETIC[x.rarity] || '#9ca3af' })),
        };
        const rk = p.ranking || {};
        view.ranking = { topPercent: Math.max(1, num(rk.top_percent)), people: num(rk.total_users) };

        // GoonLand
        const gl = p.goon || {};
        view.goon = { clicks: num(gl.clicks), votes: num(gl.votes), smashPct: gl.smash_pct == null ? null : num(gl.smash_pct), arena: gl.arena || null };

        const cm = p.community || {};
        view.community = { pulls: num(cm.pulls), messages: num(cm.messages), games: num(cm.games), people: num(cm.people), share: Number(cm.share) || 0 };

        // archetipo
        const slug = persona.slug || 'esploratore';
        const full = (lang === 'en' ? persona.name_en : persona.name_it) || (PERSONAS[slug] || [slug])[0];
        const split2 = lang === 'en' ? /^(The)\s+(.+)$/.exec(full) : /^(Il|Lo|La|L')\s?(.+)$/.exec(full);
        view.persona = {
            slug, name: full, short: split2 ? split2[2] : full, article: split2 ? split2[1] : '', word: split2 ? split2[2] : full,
            desc: (lang === 'en' ? persona.desc_en : persona.desc_it) || '',
            img: persona.image || null, icon: (PERSONAS[slug] || [null, 'fa-solid fa-compass'])[1],
            bg: persona.bg || '#14183a', fg: '#f2ede3', ac: persona.ac || '#d6f442',
            reel: Object.entries(PERSONAS).filter(([k]) => k !== slug).map(([, v]) => v[0]),
        };
        view.persona.traits = traitsFor(slug, view);
        view.bits = bitsFor(view);
        view.tiles = tilesFor(view);

        return view;
    }

    function calendarView(cal, period, months) {
        const days = cal.days || {};
        const end = parseDay(period.end || new Date().toISOString().slice(0, 10));
        const start = end - 364 * 86400000;
        const values = Object.entries(days).filter(([k]) => { const t = parseDay(k); return t >= start && t <= end; }).map(([, v]) => num(v.seconds));
        const sorted = values.filter((v) => v > 0).sort((x, y) => x - y);
        const q = (f) => sorted.length ? sorted[Math.min(sorted.length - 1, Math.floor(sorted.length * f))] : 0;
        const [q1, q2, q3] = [q(.25), q(.5), q(.75)];
        const level = (iso) => {
            const v = days[iso];
            if (!v) return 0;
            const s = num(v.seconds);
            if (s <= 0) return 1;
            return s <= q1 ? 1 : s <= q2 ? 2 : s <= q3 ? 3 : 4;
        };
        const busiest = cal.busiest_day || null;
        const endYear = new Date(end).getUTCFullYear();
        const blocks = MONTHS_SHORT.map((name, m) => {
            const len = new Date(Date.UTC(endYear, m + 1, 0)).getUTCDate();
            const levels = [];
            let best = -1;
            for (let d = 1; d <= len; d++) {
                // la data di questo giorno dentro l'ultimo anno: quest'anno o l'anno prima
                let ts = Date.UTC(endYear, m, d);
                if (ts > end) ts = Date.UTC(endYear - 1, m, d);
                if (ts < start) { levels.push('x'); continue; }
                const iso = new Date(ts).toISOString().slice(0, 10);
                levels.push(level(iso));
                if (busiest && busiest.date === iso) best = d - 1;
            }
            const offset = (new Date(Date.UTC(endYear, m, 1)).getUTCDay() + 6) % 7;
            return { name, offset, levels, best };
        });
        const activeDays = values.filter((v) => v >= 0).length;
        let b = null;
        if (busiest && parseDay(busiest.date) >= start) {
            b = {
                date: longDate(busiest.date),
                time: duration(num(busiest.seconds)),
                actions: num(busiest.actions),
                // «dentro la tua serie record» ha senso solo per una serie vera
                inStreak: !!(months.streak_start && num(months.longest_streak) >= 3 && busiest.date >= months.streak_start && busiest.date <= months.streak_end),
            };
        }
        return { blocks, active: activeDays, busiest: b };
    }

    /** I tre motivi sotto l'archetipo: i dati che lo spiegano. */
    function traitsFor(slug, d) {
        const t = (strong, rest) => `<b>${strong}</b> ${rest}`;
        const g = d.games;
        const list = {
            nottambulo: [t(d.hours.split[0].p + '%', L('del tempo di notte', 'of your time at night')), t(d.hours.peak + ':00', L('ora di punta', 'peak hour')), t(d.time.streak, L('giorni di fila', 'days in a row'))],
            collezionista: [t(fmt(d.gacha.pulls), 'pull'), t(d.collection.completion + '%', L('della collezione', 'of the collection')), d.rarest && t(RW.esc(d.rarest.name), L('il colpo grosso', 'the big hit'))],
            sociale: [t(fmt(d.social.total), L('messaggi', 'messages')), t(d.social.friends, L('amici', 'friends')), d.social.partner && t('@' + RW.esc(d.social.partner.name), L('la tua persona', 'your person'))],
            competitivo: [t(fmt(g.duels.played), L('duelli', 'duels')), g.duels.peak && t(fmt(g.duels.peak), L('punti di picco', 'peak points')), t(g.godo.won, L('mani di GODO! vinte', 'GODO! hands won'))],
            architetto: [t(d.profile.changes, L('modifiche al profilo', 'profile edits')), t(fmt(d.profile.views), L('visite', 'visits'))],
            completista: [t(d.achievements.unlocked, 'achievement'), t(d.achievements.completion + '%', L('completato', 'completed')), t(d.missions.completed, L('missioni', 'missions'))],
            creatore: [t(d.content.posts, 'post'), t(fmt(d.content.likesReceived), L('like ricevuti', 'likes received')), t(d.content.comments, L('commenti', 'comments'))],
            maratoneta: [t(fmt(d.time.hours), L('ore', 'hours')), t(d.time.daysActive, L('giorni attivi', 'active days')), t(d.time.streak, L('giorni di fila', 'days in a row'))],
            fantasma: [t(d.time.daysActive, L('giorni attivi', 'active days')), t(fmt(d.time.hours), L('ore in tutto', 'hours in total'))],
            esploratore: [t(d.pages.length, L('zone visitate', 'places visited')), t(fmt(d.time.hours), L('ore', 'hours'))],
            scalatore: [t(g.tower.best + '°', L('piano', 'floor')), t(g.tower.cleared, L('piani superati', 'floors cleared')), t(g.tower.bosses, 'boss')],
            baro: [t(g.godo.hands, L('mani giocate', 'hands played')), t(g.godo.won, L('vinte', 'won')), t(g.godo.calls, L('GODO! chiamati', 'GODO! calls'))],
        };
        return (list[slug] || []).filter(Boolean).filter((x) => !/<b>0%?<\/b>/.test(x)).slice(0, 3);
    }

    /** I pezzi dell'anno che girano nel vortice dell'archetipo. */
    function bitsFor(d) {
        const g = d.games;
        const out = [
            d.time.hours && `${fmt(d.time.hours)} ${L('ore', 'hours')}`,
            d.hours.hasData && `${d.hours.peak}:00`,
            d.gacha.pulls && `${fmt(d.gacha.pulls)} pull`,
            g.godo.hands && 'GODO!',
            d.social.partner && '@' + d.social.partner.name,
            g.tower.best && `${L('Piano', 'Floor')} ${g.tower.best}`,
            d.social.total && `${fmt(d.social.total)} ${L('messaggi', 'messages')}`,
            d.rarest && d.rarest.name,
            g.cripsumdle.streak && `${g.cripsumdle.streak} ${L('di fila', 'in a row')}`,
            d.calendar.busiest && d.calendar.busiest.date,
            d.mostPulled && `${d.mostPulled.name} ×${d.mostPulled.times}`,
            g.duels.peak && `${fmt(g.duels.peak)} ${L('punti', 'points')}`,
            d.achievements.unlocked && `${d.achievements.unlocked} achievement`,
            d.economy.net > 0 && `+${fmt(d.economy.net)} Godos`,
            d.time.daysActive && `${d.time.daysActive} ${L('giorni', 'days')}`,
            d.content.posts && `${d.content.posts} post`,
        ].filter(Boolean);
        return out.slice(0, 14);
    }

    /** Le caselle del riepilogo: solo quello che c'e'. */
    function tilesFor(d) {
        const C = RW.C;
        const g = d.games;
        return [
            d.time.hours && { tb: C.red, tf: C.paper, b: fmt(d.time.hours), s: L('ore su cripsum.com', 'hours on cripsum.com') },
            d.rarest && d.rarest.img && { img: d.rarest.img, b: d.rarest.name, sm: true, s: L('il colpo grosso', 'the big hit') },
            d.gacha.pulls && { tb: C.ink, tf: C.lime, b: fmt(d.gacha.pulls), s: 'pull' },
            d.social.total && { tb: C.orange, tf: C.ink, b: fmt(d.social.total), s: L('messaggi', 'messages') },
            g.tower.best && { tb: C.lime, tf: C.ink, b: g.tower.best + '°', s: L('piano della Torre', 'Tower floor') },
            g.godo.won && { tb: C.teal, tf: C.ink, b: g.godo.won, s: L('mani di GODO! vinte', 'GODO! hands won') },
            d.achievements.unlocked && { tb: C.ink, tf: C.paper, b: d.achievements.unlocked, s: 'achievement' },
            g.cripsumdle.streak && { tb: C.paper, tf: C.ink, b: g.cripsumdle.streak, s: L('Cripsumdle di fila', 'Cripsumdle streak') },
            d.time.daysActive && { tb: C.teal, tf: C.ink, b: d.time.daysActive, s: L('giorni attivi', 'active days') },
        ].filter(Boolean).slice(0, 7).concat([{ tb: d.persona.bg, tf: d.persona.fg, b: d.persona.short, sm: true, s: L('il tuo archetipo', 'your archetype') }]);
    }

    // ── Caricamento ────────────────────────────────────────────

    const boot = document.querySelector('[data-boot]');
    const fail = (msg) => {
        boot.innerHTML = `<div class="rw-boot__msg"><p>${RW.esc(msg)}</p><a class="cta" href="/${lang}/home">${L('Torna alla home', 'Back to home')}</a></div>`;
        boot.classList.add('is-error');
    };

    const period = new URLSearchParams(location.search).get('period');
    let result;
    try {
        const [res] = await Promise.all([
            fetch('/api/rewind/get.php?lang=' + lang + (period ? '&period=' + encodeURIComponent(period) : ''), { credentials: 'include' }),
            document.fonts.load('900 40px Poppins').catch(() => {}),
            document.fonts.load('800 40px Poppins').catch(() => {}),
            document.fonts.load('700 40px Poppins').catch(() => {}),
        ]);
        result = await res.json();
        // il permesso e' caduto mentre la scheda era aperta: la pagina mostra il blocco
        if (res.status === 403 && result.code === 'PREMIUM_ONLY') { location.reload(); return; }
        if (!res.ok || !result.ok) throw new Error(result.error || 'Rewind');
    } catch (e) {
        fail(e && e.message && e.message !== 'Rewind' ? e.message : L('Non riesco a caricare il tuo Rewind. Riprova tra poco.', 'Your Rewind could not be loaded. Try again shortly.'));
        return;
    }

    const access = result.access || {};
    const data = toView(result.rewind, access);
    RW.view = data;

    // le immagini prima di partire: una foto che arriva a meta' animazione si vede
    const imgs = [data.user.avatar, data.rarest && data.rarest.img, data.mostPulled && data.mostPulled.img, data.persona.img, '/img/amongus-logo.jpg']
        .concat((data.mostPulled ? data.mostPulled.choices : []).map((c) => c.img)).filter(Boolean);
    await Promise.race([
        Promise.all(imgs.map((src) => new Promise((ok) => { const i = new Image(); i.onload = i.onerror = ok; i.src = src; }))),
        new Promise((ok) => setTimeout(ok, 5000)),
    ]);
    await document.fonts.ready;

    const defs = data.story.map((id) => RW.SLIDES.find((s) => s.id === id)).filter(Boolean);
    const player = new RW.Player({ defs, chapters: RW.CHAPTERS, data });
    player.memo = { cardStyle: result.rewind.card_style || '' };
    player.access = access;
    RW.player = player;
    boot.classList.add('is-done');
    const side = document.querySelector('[data-side-period]');
    if (side) side.textContent = `${data.period.key === 'all' ? L('Da sempre', 'All time') : L('Ultimo anno', 'Last year')} · ${data.period.start} – ${data.period.end}`;

    // ── Comandi ────────────────────────────────────────────────

    const nextOrStart = (origin) => {
        if (player.i === 0 && !player.started) {
            const b = document.querySelector('[data-play]');
            if (b) b.click();
            return;
        }
        player.next(origin ? { origin } : {});
    };

    let holdTimer = null;
    let held = false;
    document.querySelectorAll('[data-tap]').forEach((zone) => {
        zone.addEventListener('pointerdown', () => {
            held = false;
            clearTimeout(holdTimer);
            holdTimer = setTimeout(() => {
                held = true;
                player.holding = true;
                player.hud.classList.add('is-hidden');
            }, 240);
        });
        const release = (e, go) => {
            clearTimeout(holdTimer);
            if (held) {
                held = false;
                player.holding = false;
                player.hud.classList.remove('is-hidden');
                return;
            }
            if (!go) return;
            const f = RW.frame.getBoundingClientRect();
            const origin = { x: e.clientX - f.left, y: e.clientY - f.top };
            if (zone.dataset.tap === 'next') nextOrStart(origin); else player.prev();
        };
        zone.addEventListener('pointerup', (e) => release(e, true));
        zone.addEventListener('pointercancel', (e) => release(e, false));
        zone.addEventListener('pointerleave', (e) => release(e, false));
    });
    document.querySelectorAll('[data-nav]').forEach((b) => b.addEventListener('click', () => {
        if (b.dataset.nav === 'next') nextOrStart(); else player.prev();
    }));
    document.querySelector('[data-pause]').addEventListener('click', () => player.togglePause());
    const muteBtn = document.querySelector('[data-mute]');
    muteBtn.addEventListener('click', () => muteBtn.classList.toggle('is-muted', player.audio.toggleMute()));
    document.addEventListener('keydown', (e) => {
        if (e.target.closest && e.target.closest('input, textarea')) return;
        if (e.key === 'ArrowRight') { e.preventDefault(); nextOrStart(); }
        else if (e.key === 'ArrowLeft') { e.preventDefault(); player.prev(); }
        else if (e.key === ' ') { e.preventDefault(); player.togglePause(); }
        else if (e.key === 'Escape') { location.href = '/' + lang + '/home'; }
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && !RW.rec) player.togglePause(true);
    });

    // Premium: ultimo anno o da sempre (la pagina riparte sul periodo scelto)
    RW.switchPeriod = (p) => {
        const url = new URL(location.href);
        url.searchParams.set('period', p);
        location.href = url.toString();
    };

    // ── Pulsanti della card ────────────────────────────────────

    RW.onCardAction = async (act, state, toast) => {
        if (act === 'link') {
            try {
                const res = await fetch('/api/rewind/share.php', {
                    method: 'POST',
                    credentials: 'include',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.CRIPSUM_CSRF || '' },
                    body: JSON.stringify({ action: 'enable', period: data.period.key, lang }),
                });
                const out = await res.json();
                if (!res.ok || !out.ok) throw new Error(out.error || '');
                await navigator.clipboard?.writeText(out.url).catch(() => {});
                toast(L('Link copiato', 'Link copied'));
            } catch (e) {
                toast(L('Non sono riuscito a creare il link', 'The link could not be created'));
            }
            return;
        }
        // Condividi e Scarica: l'immagine vera arriva con la fase R4
        toast(L('Tra poco potrai salvarla come immagine', 'Saving it as an image is coming soon'));
    };

    // ?from=<slide> riparte da una slide (comodo per riguardarne una)
    const from = new URLSearchParams(location.search).get('from');
    const fromIdx = from ? player.defs.findIndex((x) => x.id === from) : -1;
    if (fromIdx > 0) {
        player.started = true;
        player.go(fromIdx);
    } else {
        player.go(0);
    }
    document.body.dataset.ready = '1';
})();
