/*
 * Pannello admin: sezione Utenti.
 *
 * La lista con i filtri e la scheda di un utente, divisa in schede: account,
 * economia, inventario, achievement, badge, moderazione e attivita'.
 *
 * La scheda legge sempre l'utente dal database (get_user_details.php) e
 * l'account salva solo i campi cambiati. Prima il form partiva dalla riga
 * della lista, che non ha le valute ne' NSFW, rich presence e 2FA: salvare un
 * utente gli azzerava i soldi e gli cambiava quelle impostazioni. Le valute
 * hanno un endpoint loro (adjust_user_balance.php) che somma e toglie sul
 * saldo del momento.
 *
 * Usa gli strumenti di admin.js (window.CripsumAdmin) come shop e gacha.
 */
(() => {
    'use strict';

    const A = window.CripsumAdmin;
    if (!A) return;

    const { api, openModal, confirmBox, showToast, setLoading, emptyState, pagination } = A;
    const e = A.escapeHtml;
    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

    const ONLINE_REFRESH_MS = 30000;
    const PREMIUM_BONUS = 25000;
    const PREMIUM_BADGE_ID = 5;

    const RARITY_FALLBACK = {
        comune: { label: 'Comune', color: '#9ca3af' }, raro: { label: 'Raro', color: '#38bdf8' },
        epico: { label: 'Epico', color: '#c084fc' }, leggendario: { label: 'Leggendario', color: '#fbbf24' },
        speciale: { label: 'Speciale', color: '#ffffff' }, segreto: { label: 'Segreto', color: '#a855f7' },
        theone: { label: 'The One', color: '#60a5fa' },
    };
    const PITY_LABELS = { standard: 'Standard', evento: 'Evento', principiante: 'Principiante' };
    const ROLE_LABELS = { utente: 'Utente', admin: 'Admin', owner: 'Owner' };
    const FIELD_LABELS = {
        username: 'username', display_name: 'nome visualizzato', email: 'email', ruolo: 'ruolo',
        data_creazione: 'data di registrazione', email_verificata: 'email verificata', is_premium: 'Premium',
        nsfw: 'NSFW', richpresence: 'Rich Presence',
    };

    /* ── Formattazione ────────────────────────────────────────────────── */

    // In italiano il punto delle migliaia manca sotto 10.000 ("5000" accanto
    // a "125.200"): per i saldi si mette sempre.
    const numberFormat = new Intl.NumberFormat('it-IT', { useGrouping: 'always' });
    const num = (value) => numberFormat.format(Number(value || 0));
    const compact = (value) => {
        const n = Number(value || 0);
        if (Math.abs(n) >= 1e6) return `${(n / 1e6).toLocaleString('it-IT', { maximumFractionDigits: 1 })}M`;
        if (Math.abs(n) >= 1e4) return `${(n / 1e3).toLocaleString('it-IT', { maximumFractionDigits: 1 })}K`;
        return num(n);
    };
    const flag = (value) => (Number(value) === 1 ? 1 : 0);

    // Le date arrivano gia' nell'ora del sito: si riformatta la stringa senza
    // passare da Date, che la sposterebbe nel fuso del browser.
    const dateParts = (value) => String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/);
    const fmtDay = (value) => {
        const m = dateParts(value);
        return m ? `${m[3]}/${m[2]}/${m[1]}` : '—';
    };
    const fmtStamp = (value) => {
        const m = dateParts(value);
        return m ? `${m[3]}/${m[2]}/${m[1]}${m[4] ? ` ${m[4]}:${m[5]}` : ''}` : '—';
    };
    // Valore per <input type="datetime-local" step="1">, sempre con i secondi:
    // il browser li toglie quando sono :00, e senza normalizzare il confronto
    // vedrebbe una modifica che non c'e'.
    const inputDate = (value) => {
        const m = dateParts(value);
        return m ? `${m[1]}-${m[2]}-${m[3]}T${m[4] || '00'}:${m[5] || '00'}:${m[6] || '00'}` : '';
    };
    const timeAgo = (seconds) => {
        const s = Math.max(0, Number(seconds) || 0);
        const plural = (n, one, many) => `${n} ${n === 1 ? one : many} fa`;
        if (s < 60) return 'adesso';
        if (s < 3600) return `${Math.floor(s / 60)} min fa`;
        if (s < 86400) return `${Math.floor(s / 3600)} h fa`;
        if (s < 86400 * 30) return plural(Math.floor(s / 86400), 'giorno', 'giorni');
        if (s < 86400 * 365) return plural(Math.floor(s / (86400 * 30)), 'mese', 'mesi');
        return plural(Math.floor(s / (86400 * 365)), 'anno', 'anni');
    };

    const roleBadge = (role) => {
        const cls = role === 'owner' ? 'admin-badge--warning' : role === 'admin' ? 'admin-badge--info' : '';
        const icon = role === 'owner' ? 'fa-crown' : role === 'admin' ? 'fa-user-shield' : 'fa-user';
        return `<span class="admin-badge ${cls}"><i class="fa-solid ${icon}"></i>${e(ROLE_LABELS[role] || role || 'Utente')}</span>`;
    };
    const banBadge = (user) => (Number(user.isBannato) === 1
        ? `<span class="admin-badge admin-badge--danger"><i class="fa-solid fa-ban"></i>${user.banned_until ? 'Ban a tempo' : 'Bannato'}</span>`
        : '<span class="admin-badge admin-badge--success"><i class="fa-solid fa-check"></i>Attivo</span>');
    const premiumBadge = (user) => (flag(user.is_premium)
        ? '<span class="admin-badge admin-badge--premium"><img class="cr-premium-gem" src="/img/premium.svg" alt="">Premium</span>'
        : '');
    const onlineBadge = (user) => (user.is_online
        ? '<span class="admin-badge admin-badge--success"><span class="admin-online-dot" aria-hidden="true"></span>Online</span>'
        : '');
    const lastSeen = (user) => (user.seconds_since_active === null || user.seconds_since_active === undefined
        ? '<span class="admin-muted">Mai</span>'
        : `<b class="${user.is_online ? 'admin-text-online' : ''}">${timeAgo(user.seconds_since_active)}</b><div class="admin-row-sub">${fmtStamp(user.ultimo_accesso)}</div>`);
    const twofaActive = (user) => flag(user.twofa_enabled) && flag(user.twofa_has_secret);
    // Godos, Godo Shards e Frammenti hanno la loro immagine; l'icona resta
    // solo se una valuta non ne ha una.
    const currencyIcon = (c) => (c.image
        ? `<img class="admin-currency" src="${e(c.image)}" alt="">`
        : `<i class="${e(c.icon)}"></i>`);

    const rarityKey = (value) => {
        const v = String(value || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ\s_-]/g, '');
        const aliases = { common: 'comune', rare: 'raro', epic: 'epico', legendary: 'leggendario', special: 'speciale', secret: 'segreto', one: 'theone' };
        return aliases[v] || v;
    };
    const rarityPill = (value) => {
        const key = rarityKey(value);
        const def = (sheet?.rarities || RARITY_FALLBACK)[key];
        return `<span class="admin-rarity" style="--c:${e(def?.color || '#9ca3af')}">${e(def?.label || value || '—')}</span>`;
    };
    const image = (url, icon, cls = 'admin-thumb') => (url
        ? `<span class="${cls}"><img src="${e(A.assetUrl(url))}" alt="" loading="lazy" onerror="this.parentNode.classList.add('is-broken'); this.outerHTML='<i class=&quot;${icon}&quot;></i>';"></span>`
        : `<span class="${cls} admin-thumb--fallback"><i class="${icon}"></i></span>`);

    /* ── Pulsanti ─────────────────────────────────────────────────────── */

    // Conferma in due tempi sul pulsante stesso: il primo click lo arma, il
    // secondo (entro qualche secondo) esegue. Evita una modale sopra la
    // scheda, che con Bootstrap si sovrappone male.
    const twoStep = (button, label = 'Confermi?') => {
        if (button.dataset.armed === '1') {
            clearTimeout(Number(button.dataset.armTimer));
            button.dataset.armed = '';
            button.classList.remove('is-armed');
            button.innerHTML = button.dataset.armHtml;
            return true;
        }
        button.dataset.armed = '1';
        button.dataset.armHtml = button.innerHTML;
        button.classList.add('is-armed');
        button.innerHTML = `<i class="fa-solid fa-triangle-exclamation"></i> ${e(label)}`;
        button.dataset.armTimer = String(setTimeout(() => {
            if (button.dataset.armed !== '1') return;
            button.dataset.armed = '';
            button.classList.remove('is-armed');
            button.innerHTML = button.dataset.armHtml;
        }, 4000));
        return false;
    };

    const busy = async (button, task) => {
        const html = button ? button.innerHTML : '';
        if (button) {
            button.disabled = true;
            button.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
        }
        try {
            return await task();
        } catch (error) {
            showToast(error.message, true);
            return undefined;
        } finally {
            if (button && button.isConnected) {
                button.disabled = false;
                button.innerHTML = html;
            }
        }
    };

    const copyText = async (value) => {
        try {
            await navigator.clipboard.writeText(String(value));
            showToast('Copiato negli appunti.');
        } catch (error) {
            showToast('Copia non riuscita: il browser non lo permette.', true);
        }
    };

    /* ── Lista ────────────────────────────────────────────────────────── */

    const state = {
        page: 1, status: 'all', role: 'all', premium: 'all', sort: 'data_creazione', dir: 'DESC',
        online: false, q: '', rows: [], currencies: [],
    };
    // La scheda cambia l'utente: la lista si ricarica quando si chiude, non a
    // ogni modifica, cosi' non lampeggia sotto la finestra.
    let listStale = false;

    const walletCell = (user) => (state.currencies.length
        ? `<div class="admin-user-wallet-mini">${state.currencies.map((c) => `<span title="${e(c.label)}: ${num(user[c.key])}">${currencyIcon(c)}${compact(user[c.key])}</span>`).join('')}</div>`
        : '<span class="admin-muted">—</span>');

    const userRow = (user) => {
        const id = Number(user.id);
        const banned = Number(user.isBannato) === 1;
        return `
        <tr class="admin-user-row${banned ? ' is-banned' : ''}" data-user-row="${id}" tabindex="0" aria-label="Apri la scheda di ${e(user.username)}">
            <td data-label="Utente">
                <div class="admin-cell-user">
                    <span class="admin-avatar-wrap${user.is_online ? ' is-online' : ''}"><img class="admin-avatar" src="${e(user.avatar_url)}" alt="" loading="lazy"></span>
                    <div class="admin-cell-text">
                        <div class="admin-row-title">${e(user.username)} ${premiumBadge(user)}</div>
                        <div class="admin-row-sub">#${id} · ${e(user.email)}</div>
                    </div>
                </div>
            </td>
            <td data-label="Stato"><div class="admin-status-stack">${roleBadge(user.ruolo)}${banBadge(user)}${onlineBadge(user)}</div></td>
            <td data-label="Saldo">${walletCell(user)}</td>
            <td data-label="Collezione"><div class="admin-user-counts"><span><b>${compact(user.character_count)}</b> personaggi</span><span><b>${compact(user.achievement_count)}</b> achievement</span></div></td>
            <td data-label="Attività" class="admin-nowrap">${lastSeen(user)}<div class="admin-row-sub">iscritto il ${fmtDay(user.data_creazione)}</div></td>
            <td data-label="Azioni"><div class="admin-row-actions">
                <button type="button" class="admin-btn admin-btn--small admin-btn--primary" data-user-open="${id}"><i class="fa-solid fa-id-card"></i> Scheda</button>
                ${banned
                    ? `<button type="button" class="admin-btn admin-btn--small" data-user-unban="${id}" title="Sbanna"><i class="fa-solid fa-unlock"></i> Sbanna</button>`
                    : `<button type="button" class="admin-btn admin-btn--small admin-btn--danger" data-user-open="${id}" data-tab="moderation" title="Banna"><i class="fa-solid fa-ban"></i></button>`}
            </div></td>
        </tr>`;
    };

    const renderOnlineToggle = (data) => {
        const button = $('#usersOnlineToggle');
        if (!button) return;
        button.hidden = !!data && data.online_available === false;
        button.classList.toggle('is-active', state.online);
        button.setAttribute('aria-pressed', state.online ? 'true' : 'false');
        const count = $('#usersOnlineCount');
        if (count && data) count.textContent = compact(data.online_count);
    };

    const renderSummary = (pages) => {
        const box = $('#usersSummary');
        if (!box || !pages) return;
        const total = Number(pages.total || 0);
        box.textContent = `${num(total)} ${total === 1 ? 'utente' : 'utenti'}${state.q ? ` per «${state.q}»` : ''}${pages.pages > 1 ? ` · pagina ${pages.page} di ${pages.pages}` : ''}`;
    };

    // `silent` e' l'aggiornamento automatico: niente scheletro di
    // caricamento, altrimenti la tabella lampeggia ogni 30 secondi.
    const loadUsers = async ({ silent = false } = {}) => {
        const box = $('#usersTable');
        if (!box) return;
        const q = A.getQuery();
        if (q !== state.q) {
            state.q = q;
            state.page = 1;
        }
        if (!silent) setLoading(box);
        try {
            const params = new URLSearchParams({
                q: state.q, status: state.status, role: state.role, premium: state.premium,
                page: state.page, sort: state.sort, dir: state.dir, online: state.online ? 1 : 0, limit: 20,
            });
            const data = await api(`get_users.php?${params}`);
            state.rows = data.users || [];
            state.currencies = data.currencies || [];
            renderOnlineToggle(data);
            renderSummary(data.pagination);
            box.innerHTML = state.rows.length ? `
                <table class="admin-table admin-users-table">
                    <thead><tr><th>Utente</th><th>Stato</th><th>Saldo</th><th>Collezione</th><th>Ultimo accesso</th><th><span class="visually-hidden">Azioni</span></th></tr></thead>
                    <tbody>${state.rows.map(userRow).join('')}</tbody>
                </table>`
                : state.online
                    ? emptyState('fa-solid fa-moon', 'Nessuno online', `Nessun utente attivo negli ultimi ${Number(data.online_window) || 30} secondi con questi filtri.`)
                    : emptyState('fa-solid fa-users', 'Nessun utente trovato', 'Prova a cambiare ricerca o filtri. Per cercare un ID scrivi #123.');
            pagination('#usersPagination', data.pagination, (page) => { state.page = page; loadUsers(); });
        } catch (error) {
            if (silent) return;
            box.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Errore utenti', error.message);
        }
    };

    const usersSectionActive = () => !!document.querySelector('[data-section-panel="users"].is-active');

    const unbanFromList = (id) => {
        const user = state.rows.find((row) => Number(row.id) === id);
        confirmBox('Sbannare utente?', `<p class="admin-muted">${e(user ? user.username : `#${id}`)} potrà accedere di nuovo.</p>`, async () => {
            await api('unban_user.php', { method: 'POST', body: { id } });
            showToast('Utente sbannato.');
            loadUsers({ silent: true });
        });
    };

    const bindList = () => {
        const box = $('#usersTable');
        if (!box || box.dataset.bound === '1') return;
        box.dataset.bound = '1';

        box.addEventListener('click', (event) => {
            const unban = event.target.closest('[data-user-unban]');
            if (unban) return unbanFromList(Number(unban.dataset.userUnban));
            const open = event.target.closest('[data-user-open]');
            if (open) return openUser(Number(open.dataset.userOpen), open.dataset.tab || 'account');
            if (event.target.closest('a, button, input, select, label')) return;
            const row = event.target.closest('[data-user-row]');
            if (row) openUser(Number(row.dataset.userRow));
        });
        box.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter' || !event.target.matches('[data-user-row]')) return;
            openUser(Number(event.target.dataset.userRow));
        });

        const reload = () => { state.page = 1; loadUsers(); };
        $('#usersStatusFilter')?.addEventListener('change', (ev) => { state.status = ev.target.value; reload(); });
        $('#usersRoleFilter')?.addEventListener('change', (ev) => { state.role = ev.target.value; reload(); });
        $('#usersPremiumFilter')?.addEventListener('change', (ev) => { state.premium = ev.target.value; reload(); });
        $('#usersSortFilter')?.addEventListener('change', (ev) => {
            const [sort, dir] = ev.target.value.split(':');
            state.sort = sort;
            state.dir = dir === 'ASC' ? 'ASC' : 'DESC';
            reload();
        });
        $('#usersOnlineToggle')?.addEventListener('click', () => {
            state.online = !state.online;
            renderOnlineToggle(null);
            reload();
        });
    };

    // Con la vista online accesa la lista si aggiorna da sola, ma solo se la
    // sezione e' aperta, la scheda e' visibile e non c'e' una modale aperta.
    setInterval(() => {
        if (!state.online || !usersSectionActive()) return;
        if (document.visibilityState !== 'visible') return;
        if (document.querySelector('.admin-modal.show, .admin-modal.is-open')) return;
        loadUsers({ silent: true });
    }, ONLINE_REFRESH_MS);

    /* ── Scheda utente ────────────────────────────────────────────────── */

    const TABS = [
        { key: 'account', icon: 'fa-solid fa-user-pen', label: 'Account' },
        { key: 'economy', icon: 'fa-solid fa-coins', image: '/img/godos.png', label: 'Economia' },
        { key: 'inventory', icon: 'fa-solid fa-box-open', label: 'Inventario' },
        { key: 'achievements', icon: 'fa-solid fa-trophy', label: 'Achievement' },
        { key: 'badges', icon: 'fa-solid fa-certificate', label: 'Badge' },
        { key: 'moderation', icon: 'fa-solid fa-gavel', label: 'Moderazione' },
        { key: 'activity', icon: 'fa-solid fa-clock-rotate-left', label: 'Attività' },
    ];

    let sheet = null;
    let openToken = 0;

    const sheetRoot = () => $('#adminModalBody [data-user-sheet]');
    const panel = (key) => $(`[data-panel="${key}"]`, sheetRoot() || document);
    const canManage = () => !!sheet?.data.permissions?.can_manage;
    const lockAttr = () => (canManage() ? '' : 'disabled');

    const openUser = async (id, tab = 'account') => {
        if (!id) return;
        const token = ++openToken;
        openModal('Scheda utente', 'Caricamento…', `
            <div class="admin-user-loading" data-user-loading>
                <span class="admin-avatar"></span>
                <div><div class="admin-row-title">Carico la scheda…</div><div class="admin-row-sub">Leggo account, saldo e inventario dal database</div></div>
            </div>`, '<button type="button" class="admin-btn" data-admin-close="1">Chiudi</button>');
        try {
            const data = await api(`get_user_details.php?id=${Number(id)}`);
            if (token !== openToken || !$('#adminModalBody [data-user-loading]')) return;
            renderSheet(data, tab);
        } catch (error) {
            if (token !== openToken) return;
            const body = $('#adminModalBody');
            if (body) body.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Scheda non caricata', error.message);
        }
    };

    // Rilegge l'utente e ridisegna la scheda restando sulla stessa sezione.
    const refreshSheet = async (tab = sheet?.tab || 'account') => {
        if (!sheet) return;
        const data = await api(`get_user_details.php?id=${Number(sheet.data.user.id)}`);
        if (!sheetRoot()) return;
        renderSheet(data, tab);
    };

    const tabCount = (key) => {
        if (!sheet) return '';
        const d = sheet.data;
        if (key === 'inventory') return d.inventory_stats?.characters ?? d.inventory.length;
        if (key === 'achievements') return d.achievements.length;
        if (key === 'badges') return d.badges ? d.badges.filter((b) => b.owned).length : '';
        if (key === 'moderation') {
            const w = Number(d.moderation?.active_warnings_count || 0);
            return w > 0 ? w : '';
        }
        return '';
    };

    const updateTabCounts = () => {
        $$('[data-tab-count]', sheetRoot() || document).forEach((el) => {
            const value = tabCount(el.dataset.tabCount);
            el.textContent = value === '' ? '' : compact(value);
            el.hidden = value === '';
        });
    };

    const renderSheet = (data, tab) => {
        const body = $('#adminModalBody');
        if (!body) return;
        const user = data.user;
        sheet = {
            data,
            tab,
            rarities: data.rarities || RARITY_FALLBACK,
            original: null,
            closeWarnedAt: 0,
            pickers: {},
            ledger: { loaded: false, page: 1, currency: '', direction: '', source: '', sources: null },
            actAudit: { loaded: false, subtab: 'staff' },
        };

        const title = $('#adminModalTitle');
        const subtitle = $('#adminModalSubtitle');
        if (title) title.textContent = `@${user.username}`;
        if (subtitle) subtitle.textContent = `ID #${Number(user.id)} · registrato il ${fmtDay(user.data_creazione)}`;

        body.innerHTML = `
            <div class="admin-user-sheet" data-user-sheet data-dirty-ignore>
                <aside class="admin-user-side" data-sheet-side>${sideHtml()}</aside>
                <div class="admin-user-main">
                    ${canManage() ? '' : `<p class="admin-user-note"><i class="fa-solid fa-lock"></i>${data.permissions.is_self ? 'Questo è il tuo account.' : 'Puoi solo consultare questo account: un admin gestisce gli utenti, un owner tutti.'}</p>`}
                    <div class="admin-user-tabs" role="tablist" aria-label="Sezioni della scheda">
                        ${TABS.map((t) => `<button type="button" role="tab" data-tab="${t.key}" aria-selected="false">${t.image ? `<img class="admin-currency" src="${t.image}" alt="">` : `<i class="${t.icon}"></i>`}<span>${t.label}</span><b data-tab-count="${t.key}" hidden></b></button>`).join('')}
                    </div>
                    ${TABS.map((t) => `<section class="admin-user-panel" data-panel="${t.key}" role="tabpanel" hidden></section>`).join('')}
                </div>
            </div>`;

        renderAccount();
        renderEconomy();
        renderInventory();
        renderAchievements();
        renderBadges();
        renderModeration();
        renderActivity();
        updateTabCounts();
        bindSheet(sheetRoot());
        showTab(TABS.some((t) => t.key === tab) ? tab : 'account');
    };

    const showTab = (key) => {
        const root = sheetRoot();
        if (!root || !sheet) return;
        sheet.tab = key;
        $$('[role="tab"]', root).forEach((btn) => {
            const active = btn.dataset.tab === key;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        $$('[data-panel]', root).forEach((p) => { p.hidden = p.dataset.panel !== key; });
        if (key === 'economy' && !sheet.ledger.loaded) {
            loadCurrencyLedger(1);
        }
        if (key === 'activity' && sheet.actAudit.subtab === 'account' && !sheet.actAudit.loaded) {
            loadAccountAudit();
        }
    };

    const loginMethods = (user) => {
        const out = [];
        if (flag(user.has_password)) out.push('password');
        if (flag(user.google_linked)) out.push('Google');
        if (user.discord_username) out.push(`Discord (${e(user.discord_username)})`);
        return out.length ? out.join(' · ') : '<span class="admin-muted">—</span>';
    };

    const sideHtml = () => {
        const { user: u, currencies, moderation, alt_check: altCheck } = sheet.data;
        const activeWarns = Number(moderation?.active_warnings_count || 0);
        const activePts = Number(moderation?.active_points || 0);
        const warnBadge = activeWarns > 0
            ? `<span class="admin-badge ${moderation?.standing?.escalation ? 'admin-badge--danger' : 'admin-badge--warning'}"><i class="fa-solid fa-triangle-exclamation"></i>${activeWarns} warn · ${activePts} pt</span>`
            : '';
        const muteBadge = moderation?.is_muted
            ? `<span class="admin-badge admin-badge--warning" title="Fino al ${fmtStamp(moderation.muted_until)}"><i class="fa-solid fa-comment-slash"></i>Mutato</span>`
            : '';
        const altCount = Array.isArray(altCheck?.matches) ? altCheck.matches.length : 0;
        const altBadge = altCount > 0
            ? `<span class="admin-badge admin-badge--warning" title="Altri account visti sugli stessi IP negli ultimi ${Number(altCheck.window_days || 60)} giorni"><i class="fa-solid fa-users-viewfinder"></i>${altCount} ${altCount === 1 ? 'possibile alt' : 'possibili alt'}</span>`
            : '';
        return `
            <div class="admin-user-id">
                <span class="admin-avatar-wrap${u.is_online ? ' is-online' : ''}"><img class="admin-user-avatar" src="${e(u.avatar_url)}" alt=""></span>
                <div class="admin-cell-text">
                    <h3>${e(u.username)}</h3>
                    ${u.display_name ? `<p>${e(u.display_name)}</p>` : ''}
                </div>
            </div>
            <div class="admin-user-tags">
                ${roleBadge(u.ruolo)}${banBadge(u)}${warnBadge}${muteBadge}${altBadge}${premiumBadge(u)}${onlineBadge(u)}
                ${'email_verificata' in u ? (flag(u.email_verificata)
                    ? '<span class="admin-badge admin-badge--info"><i class="fa-solid fa-envelope-circle-check"></i>Verificato</span>'
                    : '<span class="admin-badge"><i class="fa-solid fa-envelope"></i>Non verificato</span>') : ''}
                ${twofaActive(u) ? '<span class="admin-badge admin-badge--success"><i class="fa-solid fa-shield-halved"></i>2FA</span>' : ''}
            </div>
            ${currencies.length ? `<div class="admin-user-wallet">${currencies.map((c) => `
                <div>${currencyIcon(c)}<span>${e(c.label)}</span><b data-wallet-side="${e(c.key)}">${num(c.value)}</b></div>`).join('')}</div>` : ''}
            <dl class="admin-user-facts">
                <div><dt>Email</dt><dd>${e(u.email)}</dd></div>
                <div><dt>Ultimo accesso</dt><dd>${u.seconds_since_active === null || u.seconds_since_active === undefined ? 'Mai' : `${timeAgo(u.seconds_since_active)} · ${fmtStamp(u.ultimo_accesso)}`}</dd></div>
                <div><dt>Registrato</dt><dd>${fmtStamp(u.data_creazione)}</dd></div>
                ${u.profile_views !== undefined && u.profile_views !== null ? `<div><dt>Visite al profilo</dt><dd>${num(u.profile_views)}</dd></div>` : ''}
                <div><dt>Accede con</dt><dd>${loginMethods(u)}</dd></div>
            </dl>
            <div class="admin-user-links">
                <a class="admin-btn admin-btn--small" href="${e(u.profile_url)}" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Profilo</a>
                <button type="button" class="admin-btn admin-btn--small" data-copy="${Number(u.id)}" title="Copia l'ID"><i class="fa-regular fa-copy"></i> ID</button>
                <button type="button" class="admin-btn admin-btn--small" data-copy="${e(u.email)}" title="Copia l'email"><i class="fa-regular fa-copy"></i> Email</button>
                ${A.openMessageForm ? '<button type="button" class="admin-btn admin-btn--small" data-sheet-message title="Scrivigli dal Centro Messaggi"><i class="fa-solid fa-paper-plane"></i> Messaggio</button>' : ''}
            </div>`;
    };

    const refreshSide = () => {
        const side = $('[data-sheet-side]', sheetRoot() || document);
        if (side) side.innerHTML = sideHtml();
    };

    /* Account ----------------------------------------------------------- */

    const accountOriginal = (u) => {
        const out = { username: u.username || '', email: u.email || '', ruolo: u.ruolo || 'utente', data_creazione: inputDate(u.data_creazione) };
        if ('display_name' in u) out.display_name = u.display_name || '';
        ['email_verificata', 'is_premium', 'nsfw'].forEach((key) => {
            if (key in u) out[key] = flag(u[key]);
        });
        return out;
    };

    const switchRow = (name, label, help, checked) => `
        <label class="admin-user-switch" data-field="${name}">
            <span><strong>${label}</strong><small>${help}</small></span>
            <span class="shop-admin-switch"><input type="checkbox" name="${name}" ${checked ? 'checked' : ''} ${lockAttr()}><span></span></span>
        </label>`;

    const altCheckHtml = (alt) => {
        if (!alt || alt.available === false) return '';
        const matches = Array.isArray(alt.matches) ? alt.matches : [];
        const days = Number(alt.window_days || 60);
        const ipsChecked = Number(alt.ips_checked || 0);
        const srcLabels = { session: 'sessione', login: 'login' };
        const ipChips = (ips) => (ips || []).map((ip) => `<code class="admin-alt-ip">${e(ip)}</code>`).join(' ');
        const rows = matches.length
            ? `<div class="admin-alt-list">${matches.map((m) => `
                <div class="admin-alt-row">
                    <div class="admin-alt-who">
                        <img class="admin-avatar" src="${e(m.avatar_url)}" alt="" loading="lazy">
                        <div class="admin-cell-text">
                            <div class="admin-row-title">
                                <button type="button" class="admin-link-btn" data-open-user="${Number(m.id)}">@${e(m.username)}</button>
                                ${roleBadge(m.ruolo)}${banBadge(m)}
                            </div>
                            <div class="admin-row-sub">
                                IP: ${ipChips(m.shared_ips)} · ${(m.sources || []).map((s) => srcLabels[s] || s).join(' + ')} · visto ${fmtStamp(m.last_shared_at)}
                            </div>
                        </div>
                    </div>
                    <button type="button" class="admin-btn admin-btn--small" data-open-user="${Number(m.id)}"><i class="fa-solid fa-arrow-up-right-from-square"></i> Apri</button>
                </div>`).join('')}</div>`
            : `<p class="admin-alt-empty">${ipsChecked > 0
                ? 'Nessun altro account ha usato gli stessi IP recenti.'
                : `Nessun IP registrato nelle sessioni o nei login degli ultimi ${days} giorni.`}</p>`;
        const recent = ipsChecked > 0 && Array.isArray(alt.recent_ips) && alt.recent_ips.length
            ? `<div class="admin-alt-ips"><span>IP recenti controllati (${ipsChecked}):</span> ${ipChips(alt.recent_ips)}</div>`
            : '';
        return `
            <div class="admin-user-alts${matches.length ? ' has-matches' : ''}">
                <div class="admin-user-alts__head">
                    <i class="fa-solid fa-users-viewfinder"></i>
                    <div>
                        <strong>Possibili alt / multi-account</strong>
                        <small>Controllo passivo sugli IP degli ultimi ${days} giorni (sessioni e accessi riusciti). Un IP condiviso può anche indicare stessa rete Wi-Fi o operatore mobile.</small>
                    </div>
                    ${matches.length ? `<span class="admin-badge admin-badge--warning">${matches.length} ${matches.length === 1 ? 'account' : 'account'}</span>` : '<span class="admin-badge admin-badge--success">Pulito</span>'}
                </div>
                ${rows}
                ${recent}
            </div>`;
    };

    const renderAccount = () => {
        const box = panel('account');
        if (!box) return;
        const { user: u, permissions } = sheet.data;
        const o = accountOriginal(u);
        sheet.original = o;
        const roles = permissions.roles || {};
        const roleLocked = !canManage() || Object.values(roles).filter(Boolean).length <= 1;
        const twofaOn = flag(u.twofa_enabled) || flag(u.twofa_has_secret);

        box.innerHTML = `
            <form class="admin-user-form" data-account-form autocomplete="off" novalidate>
                <div class="admin-form-grid">
                    <div class="admin-field" data-field="username"><label for="uf-username">Username</label>
                        <input id="uf-username" name="username" value="${e(o.username)}" maxlength="20" spellcheck="false" ${lockAttr()}>
                        <small class="admin-user-help">3-20 caratteri: lettere, numeri e _. Cambia anche l'indirizzo del profilo.</small></div>
                    ${'display_name' in o ? `<div class="admin-field" data-field="display_name"><label for="uf-display">Nome visualizzato</label>
                        <input id="uf-display" name="display_name" value="${e(o.display_name)}" maxlength="40" placeholder="Nessuno (si vede lo username)" ${lockAttr()}></div>` : ''}
                    <div class="admin-field" data-field="email"><label for="uf-email">Email</label>
                        <input id="uf-email" type="text" inputmode="email" name="email" value="${e(o.email)}" spellcheck="false" ${lockAttr()}></div>
                    <div class="admin-field" data-field="ruolo"><label for="uf-role">Ruolo</label>
                        <select id="uf-role" name="ruolo" ${roleLocked ? 'disabled' : ''}>
                            ${['utente', 'admin', 'owner'].map((r) => `<option value="${r}" ${o.ruolo === r ? 'selected' : ''} ${roles[r] ? '' : 'disabled'}>${ROLE_LABELS[r]}</option>`).join('')}
                        </select>
                        ${roleLocked && canManage() ? `<small class="admin-user-help">${permissions.is_self ? 'Non puoi cambiare il tuo ruolo.' : 'Solo un owner assegna i ruoli.'}</small>` : ''}</div>
                    <div class="admin-field" data-field="data_creazione"><label for="uf-created">Registrato il</label>
                        <input id="uf-created" type="datetime-local" step="1" name="data_creazione" value="${e(o.data_creazione)}" ${lockAttr()}></div>
                </div>

                <div class="admin-user-switches">
                    ${'email_verificata' in o ? switchRow('email_verificata', 'Email verificata', "L'utente ha confermato il suo indirizzo.", o.email_verificata) : ''}
                    ${'is_premium' in o ? switchRow('is_premium', 'Premium', 'Badge Premium e funzioni in più del profilo.', o.is_premium) : ''}
                    ${'is_premium' in o ? `
                        <div class="admin-user-premium" data-premium-on hidden>
                            <label class="admin-user-check"><input type="checkbox" name="premium_bonus" checked> Bonus di benvenuto: +${num(PREMIUM_BONUS)} Godos, come un acquisto vero</label>
                            <label class="admin-user-check"><input type="checkbox" name="premium_email" checked> Avvisa l'utente via email</label>
                            <small class="admin-user-help">Il badge Premium viene assegnato comunque.</small>
                        </div>
                        <p class="admin-user-premium" data-premium-off hidden><i class="fa-solid fa-circle-info"></i> Toglie anche il badge Premium. I Godos del bonus restano all'utente.</p>` : ''}
                    ${'nsfw' in o ? switchRow('nsfw', 'Contenuti NSFW', 'Come «Mostra NSFW» nelle impostazioni dell\'utente.', o.nsfw) : ''}
                </div>

                <div class="admin-user-2fa${twofaActive(u) ? ' is-on' : ''}">
                    <i class="fa-solid fa-shield-halved"></i>
                    <div>
                        <strong>Autenticazione a due fattori</strong>
                        <small>${twofaActive(u)
                            ? `Attiva${u.twofa_enabled_at ? ` dal ${fmtStamp(u.twofa_enabled_at)}` : ''}. Disattivala se l'utente ha perso l'app di autenticazione.`
                            : twofaOn ? 'Segnata come attiva ma senza codice segreto: non protegge il login. Disattivala per sistemare il profilo.' : "Non attiva. Può accenderla solo l'utente, dalle impostazioni."}</small>
                    </div>
                    ${twofaOn && canManage() ? '<button type="button" class="admin-btn admin-btn--small admin-btn--danger" data-twofa-reset><i class="fa-solid fa-power-off"></i> Disattiva</button>' : ''}
                </div>

                ${altCheckHtml(sheet.data.alt_check)}

                ${canManage() ? `
                <div class="admin-user-savebar" data-savebar>
                    <span data-savebar-text>Nessuna modifica</span>
                    <div>
                        <button type="button" class="admin-btn admin-btn--small" data-account-reset disabled>Scarta</button>
                        <button type="submit" class="admin-btn admin-btn--small admin-btn--primary" data-account-save disabled><i class="fa-solid fa-floppy-disk"></i> Salva</button>
                    </div>
                </div>` : ''}
            </form>`;
        updateSavebar();
    };

    const accountForm = () => $('[data-account-form]', sheetRoot() || document);

    const normDate = (value) => (value && value.length === 16 ? `${value}:00` : value || '');

    const readAccount = () => {
        const form = accountForm();
        const out = {};
        if (!form || !sheet?.original) return out;
        Object.keys(sheet.original).forEach((key) => {
            const field = form.elements[key];
            if (!field) return;
            if (field.type === 'checkbox') out[key] = field.checked ? 1 : 0;
            else if (key === 'data_creazione') out[key] = normDate(field.value);
            else out[key] = field.value.trim();
        });
        return out;
    };

    const accountChanges = () => {
        const current = readAccount();
        return Object.keys(current).filter((key) => String(current[key]) !== String(sheet.original[key]));
    };

    const isDirty = () => !!sheet && !!accountForm() && accountChanges().length > 0;

    const updateSavebar = () => {
        const form = accountForm();
        if (!form) return;
        const changed = accountChanges();
        const bar = $('[data-savebar]', form);
        $$('[data-field]', form).forEach((el) => el.classList.toggle('is-changed', changed.includes(el.dataset.field)));

        const premium = form.elements.is_premium;
        const wasPremium = sheet.original.is_premium === 1;
        const on = $('[data-premium-on]', form);
        const off = $('[data-premium-off]', form);
        if (on) on.hidden = !(premium && premium.checked && !wasPremium);
        if (off) off.hidden = !(premium && !premium.checked && wasPremium);

        if (!bar) return;
        bar.classList.toggle('is-dirty', changed.length > 0);
        bar.classList.remove('is-warning');
        $('[data-savebar-text]', bar).textContent = changed.length
            ? `${changed.length} ${changed.length === 1 ? 'modifica' : 'modifiche'}: ${changed.map((key) => FIELD_LABELS[key] || key).join(', ')}`
            : 'Nessuna modifica';
        $('[data-account-save]', bar).disabled = !changed.length;
        $('[data-account-reset]', bar).disabled = !changed.length;
    };

    const saveAccount = async () => {
        const form = accountForm();
        if (!form || !canManage()) return;
        const changed = accountChanges();
        if (!changed.length) return;

        // Si controllano solo i campi cambiati: un account vecchio con uno
        // username o un'email fuori regola deve poter salvare il resto.
        const current = readAccount();
        const invalid = (name, message) => {
            showToast(message, true);
            form.elements[name]?.focus();
            return true;
        };
        if (changed.includes('username') && !/^[A-Za-z0-9_]{3,20}$/.test(current.username)
            && invalid('username', 'Username non valido: 3-20 caratteri, lettere, numeri o _.')) return;
        if (changed.includes('email') && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(current.email)
            && invalid('email', 'Email non valida.')) return;

        const button = $('[data-account-save]', form);
        if (changed.includes('ruolo') && !twoStep(button, `Ruolo: ${ROLE_LABELS[current.ruolo]}?`)) return;

        const payload = { id: Number(sheet.data.user.id) };
        changed.forEach((key) => { payload[key] = current[key]; });
        if (changed.includes('is_premium') && current.is_premium === 1) {
            payload.premium_bonus = form.elements.premium_bonus?.checked ? 1 : 0;
            payload.premium_email = form.elements.premium_email?.checked ? 1 : 0;
        }

        await busy(button, async () => {
            const res = await api('update_user.php', { method: 'POST', body: payload });
            listStale = true;
            showToast(res.message || 'Utente aggiornato.');
            await refreshSheet('account');
        });
    };

    const resetTwofa = async (button) => {
        if (!twoStep(button, 'Disattivo la 2FA?')) return;
        await busy(button, async () => {
            await api('update_user.php', { method: 'POST', body: { id: Number(sheet.data.user.id), twofa_reset: 1 } });
            listStale = true;
            showToast('2FA disattivata: al prossimo accesso basta la password.');
            // Le altre modifiche del form, se ce ne sono, restano da salvare.
            const pending = readAccount();
            await refreshSheet('account');
            const form = accountForm();
            if (!form) return;
            Object.entries(pending).forEach(([key, value]) => {
                const field = form.elements[key];
                if (!field) return;
                if (field.type === 'checkbox') field.checked = value === 1;
                else field.value = value;
            });
            updateSavebar();
        });
    };

    /* Economia ---------------------------------------------------------- */

    const renderEconomy = () => {
        const box = panel('economy');
        if (!box) return;
        const { currencies } = sheet.data;
        if (!currencies.length) {
            box.innerHTML = emptyState('fa-solid fa-coins', 'Nessuna valuta', 'Le colonne dei saldi non ci sono su questo database.');
            return;
        }
        box.innerHTML = `
            <p class="admin-user-note admin-user-note--info"><i class="fa-solid fa-circle-info"></i>Aggiungi e Togli partono dal saldo che c'è nel database in quel momento: se l'utente spende o vince mentre la scheda è aperta, non si perde niente. Ogni modifica finisce nel log e nel Portafoglio dell'utente, con la nota ma senza il tuo nome.</p>
            <div class="admin-user-wallets">
                ${currencies.map((c) => `
                <article class="admin-user-wallet-card" data-wallet="${e(c.key)}" data-mode="add">
                    <header>${currencyIcon(c)}<strong>${e(c.label)}</strong><b data-wallet-value>${num(c.value)}</b></header>
                    <div class="admin-seg" role="group" aria-label="Operazione su ${e(c.label)}">
                        <button type="button" class="is-active" data-wallet-mode="add" ${lockAttr()}><i class="fa-solid fa-plus"></i> Aggiungi</button>
                        <button type="button" data-wallet-mode="subtract" ${lockAttr()}><i class="fa-solid fa-minus"></i> Togli</button>
                        <button type="button" data-wallet-mode="set" ${lockAttr()}><i class="fa-solid fa-equals"></i> Imposta</button>
                    </div>
                    <input class="admin-input admin-user-amount" type="number" min="0" max="2000000000" step="1" inputmode="numeric" placeholder="Importo" data-wallet-amount aria-label="Importo di ${e(c.label)}" ${lockAttr()}>
                    <div class="admin-user-chips" data-wallet-chips>
                        ${[100, 1000, 10000, 100000].map((n) => `<button type="button" class="admin-user-chip" data-wallet-chip="${n}" ${lockAttr()}>+${num(n)}</button>`).join('')}
                    </div>
                    <input class="admin-input" type="text" maxlength="200" placeholder="Nota (facoltativa, la vede anche l'utente)" title="La nota compare nello storico del Portafoglio dell'utente, senza il tuo nome." data-wallet-note ${lockAttr()}>
                    <footer>
                        <span data-wallet-preview class="admin-muted">Scrivi un importo</span>
                        <button type="button" class="admin-btn admin-btn--small admin-btn--primary" data-wallet-apply disabled>Applica</button>
                    </footer>
                </article>`).join('')}
            </div>

            <div class="admin-ledger-wrap" data-ledger-box>
                <div class="admin-user-panel-head">
                    <div>
                        <strong>Registro movimenti valute</strong>
                        <small>Da dove arrivano e dove vengono spesi Godos, Godo Shards e Frammenti (missioni, achievement, codici, shop, pull, admin).</small>
                    </div>
                    <button type="button" class="admin-btn admin-btn--small" data-ledger-refresh><i class="fa-solid fa-rotate"></i> Aggiorna</button>
                </div>
                <div class="admin-ledger-filters">
                    <select class="admin-input" data-ledger-currency aria-label="Filtra per valuta">
                        <option value="">Tutte le valute</option>
                        <option value="godos">Godos</option>
                        <option value="shards">Godo Shards</option>
                        <option value="frammenti">Frammenti</option>
                    </select>
                    <select class="admin-input" data-ledger-direction aria-label="Filtra per direzione">
                        <option value="">Entrate e uscite</option>
                        <option value="in">Solo accrediti (+)</option>
                        <option value="out">Solo spese (−)</option>
                    </select>
                    <select class="admin-input" data-ledger-source aria-label="Filtra per sorgente">
                        <option value="">Tutte le origini</option>
                    </select>
                </div>
                <div class="admin-ledger-totals" data-ledger-totals hidden></div>
                <div data-ledger-list><div class="admin-muted" style="padding:1rem;text-align:center;">Caricamento registro…</div></div>
                <div class="admin-pagination" id="userLedgerPages" data-ledger-pages></div>
            </div>`;
    };

    const CURRENCY_LABELS = {
        godos: { label: 'Godos', img: '/img/godos.png' },
        shards: { label: 'Shards', img: '/img/godoshards.png' },
        frammenti: { label: 'Frammenti', img: '' },
    };

    const loadCurrencyLedger = async (page = 1) => {
        const root = sheetRoot();
        if (!root || !sheet) return;
        const listEl = $('[data-ledger-list]', root);
        const totalsEl = $('[data-ledger-totals]', root);
        const pagesEl = $('[data-ledger-pages]', root);
        if (!listEl) return;

        sheet.ledger.page = page;
        sheet.ledger.loaded = true;
        listEl.innerHTML = '<div class="admin-muted" style="padding:1rem;text-align:center;"><i class="fa-solid fa-spinner fa-spin"></i> Caricamento movimenti…</div>';

        try {
            const params = new URLSearchParams({
                type: 'currency',
                user_id: String(sheet.data.user.id),
                page: String(page),
                limit: '25',
            });
            if (sheet.ledger.currency) params.set('currency', sheet.ledger.currency);
            if (sheet.ledger.direction) params.set('direction', sheet.ledger.direction);
            if (sheet.ledger.source) params.set('source', sheet.ledger.source);

            const data = await api(`user_ledger.php?${params}`);
            if (!sheetRoot() || !sheet) return;

            if (data.sources && !sheet.ledger.sources) {
                sheet.ledger.sources = data.sources;
                const srcSel = $('[data-ledger-source]', root);
                if (srcSel) {
                    srcSel.innerHTML = '<option value="">Tutte le origini</option>' + Object.entries(data.sources)
                        .map(([k, m]) => `<option value="${e(k)}">${e(m.label)}</option>`).join('');
                    srcSel.value = sheet.ledger.source;
                }
            }

            const totals = data.totals || { total_in: 0, total_out: 0, net: 0, count: 0 };
            if (totalsEl) {
                totalsEl.hidden = totals.count === 0;
                totalsEl.innerHTML = `
                    <span class="admin-ledger-stat is-in"><i class="fa-solid fa-arrow-trend-up"></i> Entrate: <b>+${num(totals.total_in)}</b></span>
                    <span class="admin-ledger-stat is-out"><i class="fa-solid fa-arrow-trend-down"></i> Uscite: <b>−${num(totals.total_out)}</b></span>
                    <span class="admin-ledger-stat">Netto: <b>${totals.net >= 0 ? '+' : '−'}${num(Math.abs(totals.net))}</b></span>
                    <span class="admin-ledger-stat admin-muted">${num(totals.count)} movimenti</span>`;
            }

            const items = data.items || [];
            if (!items.length) {
                listEl.innerHTML = emptyState(
                    'fa-solid fa-receipt',
                    'Nessun movimento registrato',
                    'Nessun movimento corrisponde ai filtri. I movimenti di Godos, Shards e Frammenti vengono registrati dal 1 dicembre 2026 in poi.'
                );
                if (pagesEl) pagesEl.innerHTML = '';
                return;
            }

            listEl.innerHTML = `
                <div class="admin-table-wrap">
                    <table class="admin-table admin-ledger-table">
                        <thead><tr><th>Variazione</th><th>Origine</th><th>Dettaglio</th><th>Saldo</th><th>Data</th></tr></thead>
                        <tbody>${items.map((row) => {
                            const pos = Number(row.delta) > 0;
                            const cMeta = CURRENCY_LABELS[row.currency] || { label: row.currency, img: '' };
                            const balHtml = row.balance_before !== null && row.balance_after !== null
                                ? `<span class="admin-nowrap admin-muted">${num(row.balance_before)} → <b style="color:var(--admin-text)">${num(row.balance_after)}</b></span>`
                                : (row.balance_after !== null ? `<b>${num(row.balance_after)}</b>` : '<span class="admin-muted">—</span>');
                            return `<tr>
                                <td class="admin-nowrap">
                                    <span class="admin-ledger-delta ${pos ? 'is-in' : 'is-out'}">${pos ? '+' : '−'}${num(Math.abs(row.delta))}</span>
                                    <span class="admin-ledger-curr">${cMeta.img ? `<img class="admin-currency" src="${e(cMeta.img)}" alt="">` : ''}${e(cMeta.label)}</span>
                                </td>
                                <td>
                                    <span class="admin-badge" style="border-color:color-mix(in srgb, ${e(row.source_color || '#94a3b8')} 38%, transparent); color:${e(row.source_color || '#e5e7eb')};">
                                        <i class="${e(row.source_icon || 'fa-solid fa-coins')}"></i>${e(row.source_label || row.source)}
                                    </span>
                                </td>
                                <td>
                                    <div class="admin-row-title" style="font-weight:500;">${e(row.note || '—')}</div>
                                    ${row.source_ref ? `<div class="admin-row-sub">rif: <code>${e(row.source_ref)}</code>${row.actor_username ? ` · staff: @${e(row.actor_username)}` : ''}</div>` : (row.actor_username ? `<div class="admin-row-sub">staff: @${e(row.actor_username)}</div>` : '')}
                                </td>
                                <td class="admin-nowrap">${balHtml}</td>
                                <td class="admin-nowrap"><span class="admin-row-sub">${fmtStamp(row.created_at)}</span></td>
                            </tr>`;
                        }).join('')}</tbody>
                    </table>
                </div>`;

            if (pagesEl && data.pagination) {
                pagination('#userLedgerPages', data.pagination, (nextPage) => loadCurrencyLedger(nextPage));
            }
        } catch (error) {
            listEl.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Errore registro movimenti', error.message);
        }
    };

    const walletCurrency = (card) => sheet.data.currencies.find((c) => c.key === card.dataset.wallet);

    const walletResult = (card) => {
        const currency = walletCurrency(card);
        const raw = $('[data-wallet-amount]', card).value.trim();
        const amount = raw === '' ? NaN : Number(raw);
        if (!currency || !Number.isInteger(amount) || amount < 0 || amount > 2000000000) return null;
        const before = Number(currency.value || 0);
        const mode = card.dataset.mode;
        if (mode !== 'set' && amount === 0) return null;
        const after = mode === 'add' ? Math.min(2000000000, before + amount) : mode === 'subtract' ? Math.max(0, before - amount) : amount;
        return { before, after, amount, mode };
    };

    const updateWalletPreview = (card) => {
        const result = walletResult(card);
        const preview = $('[data-wallet-preview]', card);
        const apply = $('[data-wallet-apply]', card);
        if (!result) {
            preview.className = 'admin-muted';
            preview.textContent = 'Scrivi un importo';
            apply.disabled = true;
            return;
        }
        const diff = result.after - result.before;
        preview.className = diff > 0 ? 'admin-user-up' : diff < 0 ? 'admin-user-down' : 'admin-muted';
        preview.innerHTML = `${num(result.before)} <i class="fa-solid fa-arrow-right"></i> <b>${num(result.after)}</b>${diff ? ` <small>(${diff > 0 ? '+' : '−'}${num(Math.abs(diff))})</small>` : ''}`;
        apply.disabled = !canManage() || diff === 0;
    };

    const setWalletValue = (key, value) => {
        const currency = sheet.data.currencies.find((c) => c.key === key);
        if (currency) currency.value = value;
        sheet.data.user[key] = value;
        const root = sheetRoot();
        if (!root) return;
        const card = $(`[data-wallet="${key}"]`, root);
        if (card) {
            $('[data-wallet-value]', card).textContent = num(value);
            updateWalletPreview(card);
        }
        const side = $(`[data-wallet-side="${key}"]`, root);
        if (side) {
            side.textContent = num(value);
            side.classList.remove('is-flash');
            void side.offsetWidth;
            side.classList.add('is-flash');
        }
    };

    const applyWallet = async (card, button) => {
        const result = walletResult(card);
        if (!result || !canManage()) return;
        if (result.mode !== 'add' && !twoStep(button, result.mode === 'set' ? `Imposto ${num(result.after)}?` : `Tolgo ${num(result.amount)}?`)) return;
        await busy(button, async () => {
            const res = await api('adjust_user_balance.php', {
                method: 'POST',
                body: {
                    id: Number(sheet.data.user.id), currency: card.dataset.wallet, mode: result.mode,
                    amount: result.amount, note: $('[data-wallet-note]', card).value.trim(),
                },
            });
            listStale = true;
            $('[data-wallet-amount]', card).value = '';
            $('[data-wallet-note]', card).value = '';
            setWalletValue(card.dataset.wallet, Number(res.balance));
            showToast(`${walletCurrency(card)?.label || 'Saldo'}: ${res.message}`);
            if (sheet?.ledger?.loaded) loadCurrencyLedger(1);
        });
    };

    /* Ricerca per aggiungere (personaggi e achievement) ------------------ */

    const pickerHtml = (kind, placeholder, withQty) => `
        <div class="admin-user-picker" data-picker="${kind}">
            <label class="admin-global-search admin-user-picker-search"><i class="fa-solid fa-plus"></i>
                <input type="search" data-picker-input placeholder="${e(placeholder)}" autocomplete="off" aria-label="${e(placeholder)}">
            </label>
            ${withQty ? '<label class="admin-user-picker-qty" title="Copie da aggiungere">×<input type="number" class="admin-input" data-picker-qty min="1" max="9999" value="1" aria-label="Copie da aggiungere"></label>' : ''}
            <div class="admin-user-results" data-picker-results hidden></div>
        </div>`;

    const pickerTimers = {};
    const searchPicker = (picker) => {
        const kind = picker.dataset.picker;
        const input = $('[data-picker-input]', picker);
        const results = $('[data-picker-results]', picker);
        clearTimeout(pickerTimers[kind]);
        const q = input.value.trim();
        if (!q) {
            results.hidden = true;
            return;
        }
        pickerTimers[kind] = setTimeout(async () => {
            try {
                const endpoint = kind === 'character' ? 'get_characters.php' : 'get_achievements.php';
                const data = await api(`${endpoint}?${new URLSearchParams({ q, limit: 12 })}`);
                if (input.value.trim() !== q || !picker.isConnected) return;
                const items = (kind === 'character' ? data.characters : data.achievements) || [];
                sheet.pickers[kind] = new Map(items.map((item) => [Number(item.id), item]));
                renderPickerResults(picker, items);
            } catch (error) {
                results.hidden = false;
                results.innerHTML = `<p class="admin-user-results-empty">${e(error.message)}</p>`;
            }
        }, 250);
    };

    const renderPickerResults = (picker, items) => {
        const kind = picker.dataset.picker;
        const results = $('[data-picker-results]', picker);
        results.hidden = false;
        if (!items.length) {
            results.innerHTML = '<p class="admin-user-results-empty">Nessun risultato.</p>';
            return;
        }
        results.innerHTML = items.map((item) => {
            const id = Number(item.id);
            if (kind === 'character') {
                const owned = sheet.data.inventory.find((c) => Number(c.id) === id);
                return `<button type="button" class="admin-user-result" data-pick="${id}">
                    ${image(item.image_url || item.img_url, 'fa-solid fa-box-open')}
                    <span><b>${e(item.nome)}</b><small>${rarityPill(item.rarita)}${item.categoria ? ` · ${e(item.categoria)}` : ''}${owned ? ` · <em>ne ha già ${num(owned.quantita)}</em>` : ''}</small></span>
                    <i class="fa-solid fa-plus"></i>
                </button>`;
            }
            const owned = sheet.data.achievements.some((a) => Number(a.id) === id);
            return `<button type="button" class="admin-user-result" data-pick="${id}" ${owned ? 'disabled' : ''}>
                ${image(item.image_url || item.img_url, 'fa-solid fa-trophy')}
                <span><b>${e(item.nome)}</b><small>${num(item.punti)} punti${owned ? ' · <em>già sbloccato</em>' : ''}</small></span>
                <i class="fa-solid ${owned ? 'fa-check' : 'fa-plus'}"></i>
            </button>`;
        }).join('');
    };

    const pick = async (picker, button) => {
        const kind = picker.dataset.picker;
        const id = Number(button.dataset.pick);
        const item = sheet.pickers[kind]?.get(id);
        if (!item || !canManage()) return;
        const userId = Number(sheet.data.user.id);

        await busy(button, async () => {
            if (kind === 'character') {
                const qtyInput = $('[data-picker-qty]', picker);
                const quantity = Math.max(1, Math.min(9999, Number(qtyInput?.value) || 1));
                const res = await api('add_character_to_user.php', { method: 'POST', body: { user_id: userId, character_id: id, quantity } });
                setInventoryQuantity(item, Number(res.quantity) || quantity);
                showToast(`${item.nome}: ${res.message}`);
            } else {
                const res = await api('add_achievement_to_user.php', { method: 'POST', body: { user_id: userId, achievement_id: id } });
                if (!sheet.data.achievements.some((a) => Number(a.id) === id)) {
                    sheet.data.achievements.unshift({ ...item, image_url: item.image_url || item.img_url, unlocked_at: null });
                }
                renderAchievementList();
                showToast(`${item.nome}: ${res.message}`);
            }
            listStale = true;
            updateTabCounts();
        });
        if (picker.isConnected) renderPickerResults(picker, Array.from(sheet.pickers[kind]?.values() || []));
    };

    /* Inventario -------------------------------------------------------- */

    const renderInventory = () => {
        const box = panel('inventory');
        if (!box) return;
        const g = sheet.data.gacha;
        const rarities = sheet.rarities;
        const pity = g ? (g.pity || []).map((p) => `<span class="admin-user-chip is-static"><i class="fa-solid fa-gauge-high"></i>Pity ${e(PITY_LABELS[p.gruppo] || p.gruppo)} <b>${num(p.contatore)}</b>${flag(p.garantito) ? ' · garantito' : ''}</span>`).join('') : '';

        box.innerHTML = `
            <div class="admin-user-panel-head">
                <div><strong>Inventario</strong><small data-inv-stats></small></div>
                <div class="admin-user-chips">${g && g.pulls_total !== null ? `<span class="admin-user-chip is-static"><i class="fa-solid fa-dice"></i><b>${num(g.pulls_total)}</b> pull</span>` : ''}${pity}</div>
            </div>
            ${canManage() ? pickerHtml('character', 'Cerca un personaggio da dare…', true) : ''}
            <div class="admin-user-filters">
                <label class="admin-global-search"><i class="fa-solid fa-filter"></i><input type="search" data-inv-filter placeholder="Filtra l'inventario per nome o categoria" aria-label="Filtra l'inventario"></label>
                <select class="admin-input" data-inv-rarity aria-label="Filtra per rarità">
                    <option value="">Tutte le rarità</option>
                    ${Object.entries(rarities).map(([key, def]) => `<option value="${e(key)}">${e(def.label)}</option>`).join('')}
                </select>
            </div>
            <div class="admin-user-grid" data-inv-grid></div>`;
        renderInventoryGrid();
    };

    const renderInventoryGrid = () => {
        const root = sheetRoot() || document;
        const grid = $('[data-inv-grid]', root);
        if (!grid) return;
        const inv = sheet.data.inventory;
        const stats = $('[data-inv-stats]', root);
        if (stats) {
            const copies = inv.reduce((sum, c) => sum + Number(c.quantita || 1), 0);
            stats.textContent = `${num(inv.length)} ${inv.length === 1 ? 'personaggio' : 'personaggi'} · ${num(copies)} ${copies === 1 ? 'copia' : 'copie'}`;
        }
        const q = ($('[data-inv-filter]', root)?.value || '').trim().toLowerCase();
        const rarity = $('[data-inv-rarity]', root)?.value || '';
        const shown = inv.filter((c) => (!rarity || rarityKey(c.rarita) === rarity)
            && (!q || String(c.nome).toLowerCase().includes(q) || String(c.categoria || '').toLowerCase().includes(q)));

        if (!inv.length) {
            grid.innerHTML = emptyState('fa-solid fa-box-open', 'Inventario vuoto', canManage() ? 'Cerca un personaggio qui sopra per darglielo.' : '');
            return;
        }
        if (!shown.length) {
            grid.innerHTML = emptyState('fa-solid fa-filter', 'Nessun personaggio con questi filtri');
            return;
        }
        grid.innerHTML = shown.map((c) => `
            <article class="admin-user-item" data-char="${Number(c.id)}">
                ${image(c.image_url, 'fa-solid fa-box-open')}
                <div class="admin-cell-text">
                    <div class="admin-row-title">${e(c.nome)}</div>
                    <div class="admin-user-item-meta">${rarityPill(c.rarita)}${flag(c.limitato) ? '<span class="admin-pill admin-pill--limited">Limitato</span>' : ''}${c.categoria ? `<small>${e(c.categoria)}</small>` : ''}</div>
                </div>
                <div class="admin-user-qty">
                    ${canManage() ? `<button type="button" data-inv-dec title="Togli una copia" aria-label="Togli una copia di ${e(c.nome)}"><i class="fa-solid fa-minus"></i></button>` : ''}
                    <b>×${num(c.quantita)}</b>
                    ${canManage() ? `<button type="button" data-inv-inc title="Aggiungi una copia" aria-label="Aggiungi una copia di ${e(c.nome)}"><i class="fa-solid fa-plus"></i></button>` : ''}
                </div>
                ${canManage() ? `<button type="button" class="admin-icon-btn admin-user-remove" data-inv-remove title="Togli tutte le copie" aria-label="Togli ${e(c.nome)} dall'inventario"><i class="fa-solid fa-trash"></i></button>` : ''}
            </article>`).join('');
    };

    const sortInventory = () => {
        const order = Object.keys(sheet.rarities);
        sheet.data.inventory.sort((a, b) => (order.indexOf(rarityKey(b.rarita)) - order.indexOf(rarityKey(a.rarita))) || String(a.nome).localeCompare(String(b.nome), 'it'));
    };

    const setInventoryQuantity = (item, quantity) => {
        const inv = sheet.data.inventory;
        const index = inv.findIndex((c) => Number(c.id) === Number(item.id));
        if (quantity <= 0) {
            if (index >= 0) inv.splice(index, 1);
        } else if (index >= 0) {
            inv[index].quantita = quantity;
        } else {
            inv.push({
                id: Number(item.id), nome: item.nome, image_url: item.image_url || item.img_url, rarita: rarityKey(item.rarita),
                categoria: item.categoria, limitato: item.limitato, quantita: quantity,
            });
            sortInventory();
        }
        sheet.data.inventory_stats = { characters: inv.length, copies: inv.reduce((s, c) => s + Number(c.quantita || 1), 0) };
        renderInventoryGrid();
        updateTabCounts();
    };

    const inventoryAction = async (button, action) => {
        const card = button.closest('[data-char]');
        const item = sheet.data.inventory.find((c) => Number(c.id) === Number(card?.dataset.char));
        if (!item || !canManage()) return;
        const body = { user_id: Number(sheet.data.user.id), character_id: Number(item.id) };
        const last = Number(item.quantita) <= 1;

        if (action === 'inc') {
            await busy(button, async () => {
                const res = await api('add_character_to_user.php', { method: 'POST', body: { ...body, quantity: 1 } });
                listStale = true;
                setInventoryQuantity(item, Number(res.quantity) || Number(item.quantita) + 1);
            });
            return;
        }
        if ((action === 'remove' || last) && !twoStep(button, action === 'remove' ? 'Tolgo tutto?' : 'Tolgo?')) return;
        await busy(button, async () => {
            const res = await api('remove_character_from_user.php', { method: 'POST', body: action === 'dec' ? { ...body, quantity: 1 } : body });
            listStale = true;
            setInventoryQuantity(item, Number(res.quantity) || 0);
            if (!res.quantity) showToast(`${item.nome} tolto dall'inventario.`);
        });
    };

    /* Achievement ------------------------------------------------------- */

    const renderAchievements = () => {
        const box = panel('achievements');
        if (!box) return;
        box.innerHTML = `
            <div class="admin-user-panel-head"><div><strong>Achievement</strong><small data-ach-stats></small></div></div>
            ${canManage() ? pickerHtml('achievement', 'Cerca un achievement da assegnare…', false) : ''}
            <div class="admin-user-list" data-ach-list></div>`;
        renderAchievementList();
    };

    const renderAchievementList = () => {
        const root = sheetRoot() || document;
        const list = $('[data-ach-list]', root);
        if (!list) return;
        const ach = sheet.data.achievements;
        const stats = $('[data-ach-stats]', root);
        if (stats) {
            const points = ach.reduce((sum, a) => sum + Number(a.punti || 0), 0);
            stats.textContent = `${num(ach.length)} sbloccati · ${num(points)} punti`;
        }
        list.innerHTML = ach.length ? ach.map((a) => `
            <article class="admin-user-item" data-ach="${Number(a.id)}">
                ${image(a.image_url, 'fa-solid fa-trophy')}
                <div class="admin-cell-text">
                    <div class="admin-row-title">${e(a.nome)}</div>
                    <div class="admin-row-sub">${num(a.punti)} punti${a.unlocked_at ? ` · sbloccato il ${fmtDay(a.unlocked_at)}` : ''}</div>
                    ${a.descrizione ? `<span>${e(a.descrizione)}</span>` : ''}
                </div>
                ${canManage() ? `<button type="button" class="admin-icon-btn admin-user-remove" data-ach-remove title="Togli l'achievement" aria-label="Togli ${e(a.nome)}"><i class="fa-solid fa-trash"></i></button>` : ''}
            </article>`).join('')
            : emptyState('fa-solid fa-trophy', 'Nessun achievement', canManage() ? 'Cercane uno qui sopra per assegnarlo.' : '');
    };

    const removeAchievement = async (button) => {
        const card = button.closest('[data-ach]');
        const id = Number(card?.dataset.ach);
        const item = sheet.data.achievements.find((a) => Number(a.id) === id);
        if (!item || !canManage() || !twoStep(button, 'Tolgo?')) return;
        await busy(button, async () => {
            await api('remove_achievement_from_user.php', { method: 'POST', body: { user_id: Number(sheet.data.user.id), achievement_id: id } });
            listStale = true;
            sheet.data.achievements = sheet.data.achievements.filter((a) => Number(a.id) !== id);
            renderAchievementList();
            updateTabCounts();
            showToast(`${item.nome} tolto.`);
        });
    };

    /* Badge ------------------------------------------------------------- */

    const badgeIcon = (badge) => {
        if (badge.image_url) return `<img src="${e(A.assetUrl(badge.image_url))}" alt="" loading="lazy">`;
        const icon = String(badge.icon || '').trim();
        if (/^fa[a-z-]*\s/.test(icon)) return `<i class="${e(icon)}"></i>`;
        if (icon) return `<span>${e(icon)}</span>`;
        return '<i class="fa-solid fa-certificate"></i>';
    };

    const renderBadges = () => {
        const box = panel('badges');
        if (!box) return;
        const badges = sheet.data.badges;
        if (!badges) {
            box.innerHTML = emptyState('fa-solid fa-certificate', 'Badge non disponibili', 'Le tabelle dei badge personalizzati non ci sono su questo database.');
            return;
        }
        box.innerHTML = `
            <div class="admin-user-panel-head"><div><strong>Badge personalizzati</strong><small>Accendi un badge per assegnarlo, spegnilo per toglierlo.</small></div></div>
            ${badges.length ? `<div class="admin-user-badges">${badges.map((b) => `
                <label class="admin-user-badge${b.owned ? ' is-owned' : ''}" style="--c:${e(b.color || '#0f5bff')}">
                    <span class="admin-user-badge-icon">${badgeIcon(b)}</span>
                    <span class="admin-cell-text"><strong>${e(b.name)}</strong><small>${b.owned ? 'Assegnato' : 'Non assegnato'}${Number(b.id) === PREMIUM_BADGE_ID ? ' · segue il Premium' : ''}</small></span>
                    <span class="shop-admin-switch"><input type="checkbox" data-badge-toggle="${Number(b.id)}" ${b.owned ? 'checked' : ''} ${lockAttr()} aria-label="Badge ${e(b.name)}"><span></span></span>
                </label>`).join('')}</div>`
            : emptyState('fa-solid fa-certificate', 'Nessun badge creato')}`;
    };

    const toggleBadge = async (input) => {
        const id = Number(input.dataset.badgeToggle);
        const badge = sheet.data.badges?.find((b) => Number(b.id) === id);
        if (!badge || !canManage()) return;
        const wanted = input.checked;
        input.disabled = true;
        try {
            const res = await api('user_badges.php', { method: 'POST', body: { action: wanted ? 'add' : 'remove', user_id: Number(sheet.data.user.id), badge_id: id } });
            badge.owned = wanted;
            listStale = true;
            const card = input.closest('.admin-user-badge');
            card?.classList.toggle('is-owned', wanted);
            const small = card?.querySelector('small');
            if (small) small.textContent = `${wanted ? 'Assegnato' : 'Non assegnato'}${id === PREMIUM_BADGE_ID ? ' · segue il Premium' : ''}`;
            updateTabCounts();
            showToast(res.message);
        } catch (error) {
            input.checked = !wanted;
            showToast(error.message, true);
        } finally {
            input.disabled = !canManage();
        }
    };

    /* Moderazione ------------------------------------------------------- */

    const BAN_DURATIONS = [['1h', '1 ora'], ['1d', '1 giorno'], ['3d', '3 giorni'], ['7d', '7 giorni'], ['30d', '30 giorni'], ['permanent', 'Per sempre'], ['custom', 'Fino al…']];
    const BAN_REASONS = ['Spam', 'Linguaggio offensivo', 'Contenuti inappropriati', 'Multi-account', 'Abuso di bug', 'Molestie'];
    const WARN_REASONS = ['Autoclicker / Cheat Lootbox', 'Spam', 'Linguaggio offensivo', 'Contenuti inappropriati', 'Comportamento tossico', 'Violazione ToS'];
    // Durate del mute, in minuti. «Altro» apre numero e unità.
    const MUTE_DURATIONS = [['10', '10 minuti'], ['60', '1 ora'], ['720', '12 ore'], ['1440', '1 giorno'], ['4320', '3 giorni'], ['10080', '7 giorni'], ['43200', '30 giorni'], ['custom', 'Altro…']];
    const MUTE_REASONS = ['Spam', 'Flood', 'Linguaggio offensivo', 'Contenuti inappropriati', 'Litigi in chat', 'Pubblicità'];
    const STANDING_STEPS = ['In regola', 'Con avvisi', 'Limitato', 'A rischio', 'Sospeso'];
    const MOD_ACTION_LABELS = {
        warn: { label: 'Warn', icon: 'fa-solid fa-triangle-exclamation', cls: 'admin-badge--warning' },
        mute: { label: 'Mute chat', icon: 'fa-solid fa-comment-slash', cls: 'admin-badge--warning' },
        unmute: { label: 'Unmute', icon: 'fa-solid fa-comment', cls: 'admin-badge--info' },
        ban: { label: 'Ban', icon: 'fa-solid fa-ban', cls: 'admin-badge--danger' },
        unban: { label: 'Unban', icon: 'fa-solid fa-unlock', cls: 'admin-badge--success' },
        note: { label: 'Nota staff', icon: 'fa-solid fa-note-sticky', cls: 'admin-badge--info' },
    };
    const SEV_LABELS = { low: 'Leggero (1 pt)', medium: 'Medio (2 pt)', high: 'Grave (3 pt)' };

    const renderModeration = () => {
        const box = panel('moderation');
        if (!box) return;
        const { user: u, permissions, moderation } = sheet.data;
        const banned = Number(u.isBannato) === 1;
        const canBan = !!permissions.can_ban;
        const mod = moderation || {};
        const st = mod.standing || { level: banned ? 4 : 0, color: banned ? '#ef4444' : '#22c55e', label_it: banned ? 'sospeso' : 'in regola', escalation: false };
        const activeWarns = Number(mod.active_warnings_count || 0);
        const activePts = Number(mod.active_points || 0);
        const history = Array.isArray(mod.history) ? mod.history : [];

        const standingCard = `
            <div class="admin-mod-standing" style="--st-color:${e(st.color || '#22c55e')}">
                <div class="admin-mod-standing__head">
                    <div>
                        <small class="admin-muted">Stato dell'account</small>
                        <div class="admin-mod-standing__title">Account <strong style="color:${e(st.color || '#22c55e')}">${e(st.label_it || 'in regola')}</strong></div>
                    </div>
                    <div class="admin-mod-standing__pills">
                        <span class="admin-badge ${activeWarns > 0 ? 'admin-badge--warning' : 'admin-badge--success'}"><i class="fa-solid fa-triangle-exclamation"></i>${activeWarns} warn attivi</span>
                        <span class="admin-badge ${activePts >= 5 ? 'admin-badge--danger' : (activePts > 0 ? 'admin-badge--warning' : '')}">${activePts} pt attivi</span>
                        ${mod.is_muted ? '<span class="admin-badge admin-badge--warning"><i class="fa-solid fa-comment-slash"></i>Mutato</span>' : ''}
                    </div>
                </div>
                <div class="admin-mod-track">
                    ${STANDING_STEPS.map((lbl, idx) => {
                        const cls = idx === Number(st.level) ? 'is-current' : (idx < Number(st.level) ? 'is-passed' : '');
                        return `<div class="admin-mod-step ${cls}"><span class="admin-mod-step__dot"></span><small>${e(lbl)}</small></div>`;
                    }).join('')}
                </div>
            </div>`;

        const escalationBanner = (!banned && st.escalation) ? `
            <div class="admin-mod-escalation">
                <i class="fa-solid fa-shield-exclamation fa-triangle-exclamation"></i>
                <div>
                    <strong>Soglia di attenzione superata (${activeWarns} warn attivi · ${activePts} punti)</strong>
                    <small>L'utente ha raggiunto o superato la soglia di 3 warn attivi o 5 punti. Valuta una sospensione dell'account.</small>
                </div>
                ${canBan ? '<button type="button" class="admin-btn admin-btn--small admin-btn--danger" data-scroll-ban><i class="fa-solid fa-gavel"></i> Vai al Ban</button>' : ''}
            </div>` : '';

        const banCard = banned ? `
            <div class="admin-user-ban">
                <i class="fa-solid fa-ban"></i>
                <div>
                    <strong>${u.banned_until ? `Bannato fino al ${fmtStamp(u.banned_until)}` : 'Bannato per sempre'}</strong>
                    <dl>
                        <div><dt>Motivo</dt><dd>${u.motivo_ban ? e(u.motivo_ban) : '<span class="admin-muted">Nessun motivo scritto</span>'}</dd></div>
                        ${u.banned_at ? `<div><dt>Dal</dt><dd>${fmtStamp(u.banned_at)}</dd></div>` : ''}
                        ${u.banned_by_username ? `<div><dt>Da</dt><dd>${e(u.banned_by_username)}</dd></div>` : ''}
                    </dl>
                </div>
                ${canBan ? '<button type="button" class="admin-btn admin-btn--small" data-unban><i class="fa-solid fa-unlock"></i> Sbanna</button>' : ''}
            </div>`
            : '<div class="admin-user-ok"><i class="fa-solid fa-circle-check"></i><div><strong>Nessun ban attivo</strong><small>L\'account può accedere normalmente.</small></div></div>';

        const warnForm = canBan ? `
            <form class="admin-user-banform" data-warn-form novalidate>
                <div class="admin-user-panel-head">
                    <div>
                        <strong><i class="fa-solid fa-triangle-exclamation" style="color:#f59e0b;margin-right:6px;"></i>Emetti un Warn</strong>
                        <small>Avviso ufficiale: compare nella posta del sito, nello Stato account dell'utente, su Discord #site-logs e via email.</small>
                    </div>
                </div>
                <div class="admin-form-grid">
                    <div class="admin-field">
                        <label>Gravità</label>
                        <div class="admin-user-chips" role="radiogroup" aria-label="Gravità warn">
                            <label class="admin-user-chip admin-user-radio"><input type="radio" name="severity" value="low"><span>Leggero (1 pt)</span></label>
                            <label class="admin-user-chip admin-user-radio"><input type="radio" name="severity" value="medium" checked><span>Medio (2 pt)</span></label>
                            <label class="admin-user-chip admin-user-radio"><input type="radio" name="severity" value="high"><span>Grave (3 pt)</span></label>
                        </div>
                    </div>
                    <div class="admin-field">
                        <label>Scadenza automatica</label>
                        <div class="admin-user-chips" role="radiogroup" aria-label="Scadenza warn">
                            <label class="admin-user-chip admin-user-radio"><input type="radio" name="expires_days" value="30"><span>30 giorni</span></label>
                            <label class="admin-user-chip admin-user-radio"><input type="radio" name="expires_days" value="90" checked><span>90 giorni</span></label>
                            <label class="admin-user-chip admin-user-radio"><input type="radio" name="expires_days" value="180"><span>180 giorni</span></label>
                            <label class="admin-user-chip admin-user-radio"><input type="radio" name="expires_days" value="0"><span>Mai</span></label>
                        </div>
                    </div>
                </div>
                <div class="admin-field">
                    <label for="warn-reason">Motivo <small class="admin-muted">(visibile all'utente)</small></label>
                    <textarea id="warn-reason" name="reason" maxlength="500" rows="2" placeholder="Spiega chiaramente la violazione o il comportamento rilevato"></textarea>
                    <div class="admin-user-chips">${WARN_REASONS.map((r) => `<button type="button" class="admin-user-chip" data-ban-reason="${e(r)}">${e(r)}</button>`).join('')}</div>
                </div>
                <div class="admin-field">
                    <label for="warn-staff-note">Nota interna staff <small class="admin-muted">(facoltativa, solo per gli admin)</small></label>
                    <input id="warn-staff-note" type="text" name="staff_note" maxlength="500" placeholder="Es. ID segnalazione, prove o contesto interno">
                </div>
                <label class="admin-user-check" style="margin-top:0.25rem;">
                    <input type="checkbox" name="send_email" checked> Invia anche notifica email all'utente
                </label>
                <div class="admin-user-actions">
                    <button type="submit" class="admin-btn admin-btn--primary" data-warn-submit><i class="fa-solid fa-triangle-exclamation"></i> Emetti Warn</button>
                </div>
            </form>` : '';

        const muted = !!mod.is_muted;
        const muteCard = muted ? `
            <div class="admin-user-ban admin-user-ban--mute">
                <i class="fa-solid fa-comment-slash"></i>
                <div>
                    <strong>Mutato nella chat globale fino al ${fmtStamp(mod.muted_until)}</strong>
                    <dl>
                        <div><dt>Motivo</dt><dd>${mod.mute_info?.reason ? e(mod.mute_info.reason) : '<span class="admin-muted">Nessun motivo scritto</span>'}</dd></div>
                        ${mod.mute_info?.created_at ? `<div><dt>Dal</dt><dd>${fmtStamp(mod.mute_info.created_at)}</dd></div>` : ''}
                    </dl>
                </div>
                ${canBan ? '<button type="button" class="admin-btn admin-btn--small" data-unmute><i class="fa-solid fa-comment"></i> Togli mute</button>' : ''}
            </div>` : '';

        const muteForm = canBan ? `
            <form class="admin-user-banform" data-mute-form novalidate>
                <div class="admin-user-panel-head">
                    <div>
                        <strong><i class="fa-solid fa-comment-slash" style="margin-right:6px;"></i>${muted ? 'Cambia il mute' : 'Muta nella chat globale'}</strong>
                        <small>${muted ? 'Sostituisce durata e motivo di quello in corso.' : 'L\'utente legge la chat globale ma non può scriverci. Chat private e gruppi restano come sono.'}</small>
                    </div>
                </div>
                <div class="admin-field"><label>Durata</label>
                    <div class="admin-user-chips" role="radiogroup" aria-label="Durata del mute">
                        ${MUTE_DURATIONS.map(([value, label], i) => `<label class="admin-user-chip admin-user-radio"><input type="radio" name="minutes" value="${value}" ${i === 1 ? 'checked' : ''}><span>${label}</span></label>`).join('')}
                    </div>
                </div>
                <div class="admin-field" data-mute-custom hidden>
                    <label for="mute-amount">Per quanto</label>
                    <div class="admin-mute-custom">
                        <input id="mute-amount" type="number" name="amount" min="1" max="1000" step="1" value="2" inputmode="numeric">
                        <select name="unit" aria-label="Unità"><option value="1">minuti</option><option value="60">ore</option><option value="1440" selected>giorni</option></select>
                    </div>
                </div>
                <div class="admin-field"><label for="mute-reason">Motivo <small class="admin-muted">(lo vede l'utente)</small></label>
                    <textarea id="mute-reason" name="reason" maxlength="500" rows="2" placeholder="Spiega in breve perché"></textarea>
                    <div class="admin-user-chips">${MUTE_REASONS.map((r) => `<button type="button" class="admin-user-chip" data-ban-reason="${e(r)}">${e(r)}</button>`).join('')}</div>
                </div>
                <div class="admin-field">
                    <label for="mute-staff-note">Nota interna staff <small class="admin-muted">(facoltativa, solo per gli admin)</small></label>
                    <input id="mute-staff-note" type="text" name="staff_note" maxlength="500" placeholder="Es. contesto o prove">
                </div>
                <label class="admin-user-check" style="margin-top:0.25rem;">
                    <input type="checkbox" name="send_email"> Invia anche notifica email all'utente
                </label>
                <div class="admin-user-actions">
                    <button type="submit" class="admin-btn admin-btn--primary" data-mute-submit><i class="fa-solid fa-comment-slash"></i> ${muted ? 'Aggiorna il mute' : 'Muta'}</button>
                </div>
            </form>` : '';

        const historyBlock = `
            <div class="admin-mod-history">
                <div class="admin-user-panel-head">
                    <div>
                        <strong>Cronologia disciplinare e note staff</strong>
                        <small>${history.length ? `${history.length} provvedimenti o note registrate.` : 'Nessun provvedimento registrato finora.'}</small>
                    </div>
                </div>
                ${history.length ? `<div class="admin-mod-list">${history.map((item) => {
                    const meta = MOD_ACTION_LABELS[item.action_type] || { label: item.action_type, icon: 'fa-solid fa-shield', cls: '' };
                    let stateBadge = '';
                    if (item.action_type === 'warn') {
                        if (item.is_revoked) stateBadge = '<span class="admin-badge">Revocato</span>';
                        else if (item.is_expired) stateBadge = '<span class="admin-badge">Scaduto</span>';
                        else stateBadge = `<span class="admin-badge admin-badge--warning">Attivo · ${e(SEV_LABELS[item.severity] || `${item.points} pt`)}</span>`;
                    } else if (item.action_type === 'mute') {
                        if (item.is_revoked) stateBadge = '<span class="admin-badge">Tolto</span>';
                        else if (item.is_active) stateBadge = '<span class="admin-badge admin-badge--warning">In corso</span>';
                        else stateBadge = '<span class="admin-badge">Finito</span>';
                    }
                    const noteText = item.private_note || item.staff_note || '';
                    return `<article class="admin-mod-entry${item.is_revoked || item.is_expired ? ' is-inactive' : ''}">
                        <div class="admin-mod-entry__head">
                            <span class="admin-badge ${meta.cls}"><i class="${meta.icon}"></i>${e(meta.label)}</span>
                            ${stateBadge}
                            <span class="admin-row-sub" style="margin-left:auto;">${e(item.admin_username || 'Staff')} · ${fmtStamp(item.created_at)}</span>
                        </div>
                        ${item.action_type === 'note'
                            ? (noteText ? `<p class="admin-mod-entry__reason">${e(noteText)}</p>` : '')
                            : `${item.reason ? `<p class="admin-mod-entry__reason">${e(item.reason)}</p>` : ''}${noteText ? `<div class="admin-mod-entry__note"><i class="fa-solid fa-lock"></i> Nota staff: ${e(noteText)}</div>` : ''}`}
                        <div class="admin-mod-entry__foot">
                            <span class="admin-row-sub">
                                ${item.expires_at ? (item.action_type === 'mute' ? `Fino al ${fmtStamp(item.expires_at)}` : `Scade il ${fmtDay(item.expires_at)}`) : (item.action_type === 'warn' ? 'Senza scadenza' : '')}
                                ${item.is_revoked ? ` · Revocato da ${e(item.revoked_by_username || 'staff')} il ${fmtStamp(item.revoked_at)}${item.revoke_reason ? ` (${e(item.revoke_reason)})` : ''}` : ''}
                            </span>
                            ${(item.action_type === 'warn' && item.is_active && canBan)
                                ? `<button type="button" class="admin-btn admin-btn--small" data-revoke-warn="${Number(item.id)}"><i class="fa-solid fa-rotate-left"></i> Revoca</button>`
                                : ''}
                        </div>
                    </article>`;
                }).join('')}</div>` : emptyState('fa-solid fa-shield-check', 'Fedina pulita', 'Nessun warn, ban o nota interna registrata per questo utente.')}
            </div>`;

        const noteForm = canManage() ? `
            <form class="admin-user-banform" data-note-form novalidate>
                <div class="admin-user-panel-head">
                    <div>
                        <strong>Aggiungi nota interna staff</strong>
                        <small>Visibile solo agli admin, mai inviata all'utente.</small>
                    </div>
                </div>
                <div class="admin-field">
                    <textarea name="note" maxlength="500" rows="2" placeholder="Annotazione privata su questo utente…"></textarea>
                </div>
                <div class="admin-user-actions">
                    <button type="submit" class="admin-btn admin-btn--small" data-note-submit><i class="fa-solid fa-note-sticky"></i> Salva nota</button>
                </div>
            </form>` : '';

        const form = canBan ? `
            <form class="admin-user-banform" data-ban-form novalidate>
                <div class="admin-user-panel-head"><div><strong>${banned ? 'Cambia il ban' : 'Banna l\'account'}</strong><small>${banned ? 'Sostituisce durata e motivo di quello attuale.' : 'L\'utente viene scollegato, riceve email e vede la pagina del ban.'}</small></div></div>
                <div class="admin-field"><label>Durata</label>
                    <div class="admin-user-chips" role="radiogroup" aria-label="Durata del ban">
                        ${BAN_DURATIONS.map(([value, label], i) => `<label class="admin-user-chip admin-user-radio"><input type="radio" name="duration" value="${value}" ${i === (banned ? 5 : 1) ? 'checked' : ''}><span>${label}</span></label>`).join('')}
                    </div>
                </div>
                <div class="admin-field" data-ban-custom hidden><label for="ban-until">Fino al</label><input id="ban-until" type="datetime-local" name="customDate"></div>
                <div class="admin-field"><label for="ban-reason">Motivo <small class="admin-muted">(lo vede l'utente)</small></label>
                    <textarea id="ban-reason" name="reason" maxlength="255" rows="3" placeholder="Spiega in breve perché">${banned ? e(u.motivo_ban || '') : ''}</textarea>
                    <div class="admin-user-chips">${BAN_REASONS.map((r) => `<button type="button" class="admin-user-chip" data-ban-reason="${e(r)}">${e(r)}</button>`).join('')}</div>
                </div>
                <div class="admin-user-actions">
                    <button type="submit" class="admin-btn admin-btn--danger" data-ban-submit><i class="fa-solid fa-gavel"></i> ${banned ? 'Aggiorna il ban' : 'Banna'}</button>
                </div>
            </form>`
            : `<p class="admin-user-note"><i class="fa-solid fa-lock"></i>${permissions.is_self ? 'Non puoi moderare te stesso.' : 'Non hai i permessi per moderare questo account.'}</p>`;

        box.innerHTML = standingCard + escalationBanner + banCard + muteCard + warnForm + muteForm + historyBlock + noteForm + form;
    };

    const submitWarn = async (form) => {
        const button = $('[data-warn-submit]', form);
        const reason = form.elements.reason.value.trim();
        if (reason.length < 3) {
            showToast('Inserisci una motivazione (almeno 3 caratteri).', true);
            form.elements.reason.focus();
            return;
        }
        const severity = form.elements.severity.value || 'medium';
        const expiresDays = Number(form.elements.expires_days.value || 90);
        const staffNote = form.elements.staff_note.value.trim();
        const sendEmail = !!form.elements.send_email?.checked;

        await busy(button, async () => {
            const res = await api('moderation.php', {
                method: 'POST',
                body: {
                    action: 'warn',
                    user_id: Number(sheet.data.user.id),
                    severity,
                    expires_days: expiresDays,
                    reason,
                    staff_note: staffNote,
                    send_email: sendEmail,
                },
            });
            listStale = true;
            showToast(res.message || 'Warn emesso.');
            await refreshSheet('moderation');
        });
    };

    const revokeWarn = async (button) => {
        const warnId = Number(button.dataset.revokeWarn);
        if (!warnId || !twoStep(button, 'Revoco il warn?')) return;
        await busy(button, async () => {
            const res = await api('moderation.php', {
                method: 'POST',
                body: { action: 'revoke_warn', warn_id: warnId, revoke_reason: 'Revocato dallo staff' },
            });
            listStale = true;
            showToast(res.message || 'Warn revocato.');
            await refreshSheet('moderation');
        });
    };

    const submitMute = async (form) => {
        const button = $('[data-mute-submit]', form);
        const choice = form.elements.minutes.value;
        const minutes = choice === 'custom'
            ? Math.round(Number(form.elements.amount.value) * Number(form.elements.unit.value))
            : Number(choice);
        if (!Number.isFinite(minutes) || minutes < 1 || minutes > 525600) {
            showToast('Durata non valida: da 1 minuto a un anno.', true);
            form.elements.amount.focus();
            return;
        }
        const reason = form.elements.reason.value.trim();
        if (reason.length < 3) {
            showToast('Inserisci una motivazione (almeno 3 caratteri).', true);
            form.elements.reason.focus();
            return;
        }
        await busy(button, async () => {
            const res = await api('moderation.php', {
                method: 'POST',
                body: {
                    action: 'mute',
                    user_id: Number(sheet.data.user.id),
                    minutes,
                    reason,
                    staff_note: form.elements.staff_note.value.trim(),
                    send_email: !!form.elements.send_email?.checked,
                },
            });
            listStale = true;
            showToast(res.message || 'Utente mutato.');
            await refreshSheet('moderation');
        });
    };

    const unmute = async (button) => {
        if (!twoStep(button, 'Tolgo il mute?')) return;
        await busy(button, async () => {
            const res = await api('moderation.php', {
                method: 'POST',
                body: { action: 'unmute', user_id: Number(sheet.data.user.id) },
            });
            listStale = true;
            showToast(res.message || 'Mute tolto.');
            await refreshSheet('moderation');
        });
    };

    const submitStaffNote = async (form) => {
        const button = $('[data-note-submit]', form);
        const note = form.elements.note.value.trim();
        if (note.length < 2) {
            showToast('Scrivi una nota prima di salvare.', true);
            form.elements.note.focus();
            return;
        }
        await busy(button, async () => {
            const res = await api('moderation.php', {
                method: 'POST',
                body: { action: 'add_note', user_id: Number(sheet.data.user.id), note },
            });
            showToast(res.message || 'Nota salvata.');
            await refreshSheet('moderation');
        });
    };

    const submitBan = async (form) => {
        const button = $('[data-ban-submit]', form);
        const duration = form.elements.duration.value;
        const customDate = form.elements.customDate.value;
        if (duration === 'custom' && !customDate) {
            showToast('Scegli fino a quando dura il ban.', true);
            form.elements.customDate.focus();
            return;
        }
        if (!twoStep(button, 'Confermi il ban?')) return;
        await busy(button, async () => {
            const res = await api('ban_user.php', {
                method: 'POST',
                body: { id: Number(sheet.data.user.id), duration, customDate, reason: form.elements.reason.value.trim() },
            });
            listStale = true;
            showToast(res.message || 'Utente bannato.');
            await refreshSheet('moderation');
        });
    };

    const unban = async (button) => {
        if (!twoStep(button, 'Sbanno?')) return;
        await busy(button, async () => {
            await api('unban_user.php', { method: 'POST', body: { id: Number(sheet.data.user.id) } });
            listStale = true;
            showToast('Utente sbannato.');
            await refreshSheet('moderation');
        });
    };

    /* Attivita' --------------------------------------------------------- */

    const EVENT_LABELS = {
        username_change: { label: 'Cambio username', icon: 'fa-solid fa-signature' },
        email_change: { label: 'Cambio email', icon: 'fa-solid fa-envelope' },
        password_change: { label: 'Cambio password', icon: 'fa-solid fa-key' },
        password_reset_request: { label: 'Reset password', icon: 'fa-solid fa-unlock-keyhole' },
        twofa_change: { label: 'Sicurezza 2FA', icon: 'fa-solid fa-shield-halved' },
        profile_update: { label: 'Preferenze profilo', icon: 'fa-solid fa-sliders' },
        deletion_request: { label: 'Richiesta eliminazione', icon: 'fa-solid fa-user-slash' },
        warn_received: { label: 'Warn ricevuto', icon: 'fa-solid fa-triangle-exclamation' },
        warn_revoked: { label: 'Warn revocato', icon: 'fa-solid fa-rotate-left' },
        mute_applied: { label: 'Mute in chat globale', icon: 'fa-solid fa-comment-slash' },
        mute_lifted: { label: 'Mute tolto', icon: 'fa-solid fa-comment' },
        ban_applied: { label: 'Account bannato', icon: 'fa-solid fa-ban' },
        ban_removed: { label: 'Account sbannato', icon: 'fa-solid fa-unlock' },
    };

    const renderActivity = () => {
        const box = panel('activity');
        if (!box) return;
        const { logs, gacha } = sheet.data;
        const describe = A.describeLog || ((log) => ({ icon: 'fa-solid fa-bolt', label: log.action, text: log.details || '' }));
        const recent = gacha?.recent || [];
        const activeSub = sheet.actAudit?.subtab || 'staff';

        box.innerHTML = `
            <div class="admin-seg admin-activity-subtabs" role="tablist" aria-label="Tipo attività">
                <button type="button" class="${activeSub === 'staff' ? 'is-active' : ''}" data-act-subtab="staff"><i class="fa-solid fa-user-shield"></i> Azioni Staff (${logs.length})</button>
                <button type="button" class="${activeSub === 'account' ? 'is-active' : ''}" data-act-subtab="account"><i class="fa-solid fa-fingerprint"></i> Log Account & Accessi</button>
                <button type="button" class="${activeSub === 'pulls' ? 'is-active' : ''}" data-act-subtab="pulls"><i class="fa-solid fa-dice"></i> Ultime Pull (${recent.length})</button>
            </div>

            <div data-act-pane="staff" ${activeSub !== 'staff' ? 'hidden' : ''}>
                <div class="admin-user-panel-head"><div><strong>Azioni dello staff</strong><small>${logs.length ? `Le ultime ${logs.length} modifiche fatte dal pannello su questo account.` : 'Le modifiche fatte dal pannello su questo account.'}</small></div></div>
                ${logs.length ? `<ol class="admin-user-timeline">${logs.map((log) => {
                    const d = describe(log);
                    return `<li>
                        <span class="admin-user-timeline-icon">${d.image ? `<img class="admin-currency" src="${e(d.image)}" alt="">` : `<i class="${e(d.icon)}"></i>`}</span>
                        <div class="admin-cell-text">
                            <div class="admin-row-title">${e(d.label)}</div>
                            ${d.text ? `<span>${e(d.text)}</span>` : ''}
                            <div class="admin-row-sub">${e(log.admin_username || `admin #${log.admin_id}`)} · ${fmtStamp(log.created_at)}</div>
                        </div>
                    </li>`;
                }).join('')}</ol>` : emptyState('fa-solid fa-clock-rotate-left', 'Nessuna azione registrata')}
            </div>

            <div data-act-pane="account" ${activeSub !== 'account' ? 'hidden' : ''}>
                <div data-account-audit-box><div class="admin-muted" style="padding:1rem;text-align:center;">Caricamento log account…</div></div>
            </div>

            <div data-act-pane="pulls" ${activeSub !== 'pulls' ? 'hidden' : ''}>
                <div class="admin-user-panel-head"><div><strong>Ultime pull</strong><small>Dalla cronologia del gacha.</small></div></div>
                ${recent.length ? `<ol class="admin-user-pulls">${recent.map((p) => `
                    <li>${rarityPill(p.rarita)}<b>${e(p.nome || `#${p.personaggio_id}`)}</b><small>${e(p.banner_id || '')} · ${fmtStamp(p.created_at)}</small></li>`).join('')}
                </ol>` : emptyState('fa-solid fa-dice', 'Nessuna pull recente')}
            </div>`;
    };

    const loadAccountAudit = async () => {
        const root = sheetRoot();
        if (!root || !sheet) return;
        const box = $('[data-account-audit-box]', root);
        if (!box) return;
        sheet.actAudit.loaded = true;
        box.innerHTML = '<div class="admin-muted" style="padding:1rem;text-align:center;"><i class="fa-solid fa-spinner fa-spin"></i> Caricamento eventi account…</div>';

        try {
            const data = await api(`user_ledger.php?type=activity&user_id=${Number(sheet.data.user.id)}&limit=40`);
            if (!sheetRoot() || !sheet) return;
            const items = data.items || [];
            const logins = data.logins || [];

            const eventsHtml = items.length ? `
                <ol class="admin-user-timeline">${items.map((ev) => {
                    const meta = EVENT_LABELS[ev.event_type] || { label: ev.event_type, icon: 'fa-solid fa-circle-dot' };
                    return `<li>
                        <span class="admin-user-timeline-icon"><i class="${meta.icon}"></i></span>
                        <div class="admin-cell-text">
                            <div class="admin-row-title">${e(meta.label)}</div>
                            <span>${e(ev.summary)}</span>
                            <div class="admin-row-sub">${fmtStamp(ev.created_at)}${ev.ip_address ? ` · IP ${e(ev.ip_address)}` : ''}</div>
                        </div>
                    </li>`;
                }).join('')}</ol>` : emptyState('fa-solid fa-fingerprint', 'Nessuna modifica registrata', 'Le modifiche a username, email, password, 2FA e provvedimenti vengono tracciate dal 1 dicembre 2026 in poi.');

            const LOGIN_REASON_LABELS = {
                login_ok: 'Accesso riuscito',
                login_failed: 'Password / credenziali errate',
                '2fa_ok': 'Verifica 2FA riuscita',
                '2fa_failed': 'Codice 2FA errato',
                '2fa_backup_ok': 'Accesso con codice di backup 2FA',
                google_login_ok: 'Accesso con Google',
                google_register_ok: 'Registrazione con Google',
                google_ok_password_pending: 'Accesso Google (password da impostare)',
                password_change_ok: 'Password modificata',
                password_change_failed: 'Cambio password fallito',
                email_change_ok: 'Email modificata',
                email_change_failed: 'Cambio email fallito',
                enable_2fa_failed: 'Attivazione 2FA fallita',
                disable_2fa_failed: 'Disattivazione 2FA fallita',
            };

            const loginsHtml = logins.length ? `
                <div class="admin-table-wrap">
                    <table class="admin-table admin-logins-table">
                        <thead><tr><th style="width:88px;">Esito</th><th>IP &amp; Posizione approssimativa</th><th>Evento</th><th style="text-align:right;">Data</th></tr></thead>
                        <tbody>${logins.map((l) => {
                            const reasonText = LOGIN_REASON_LABELS[l.reason] || String(l.reason || 'Accesso').replace(/_/g, ' ');
                            return `<tr>
                                <td class="admin-nowrap">${l.success ? '<span class="admin-badge admin-badge--success">OK</span>' : '<span class="admin-badge admin-badge--danger">Fallito</span>'}</td>
                                <td>
                                    <code class="admin-ip-code" data-copy="${e(l.ip_address || '')}" title="Clicca per copiare: ${e(l.ip_address || '—')}">${e(l.ip_address || '—')}</code>
                                    ${l.location ? `<div class="admin-login-loc"><i class="fa-solid fa-location-dot"></i><span>${e(l.location)}</span></div>` : ''}
                                </td>
                                <td><span class="admin-row-sub" style="color:var(--admin-text);white-space:normal;">${e(reasonText)}</span></td>
                                <td class="admin-nowrap" style="text-align:right;"><span class="admin-row-sub">${fmtStamp(l.created_at)}</span></td>
                            </tr>`;
                        }).join('')}</tbody>
                    </table>
                </div>` : '<p class="admin-muted" style="margin:0.5rem 0 0;">Nessun tentativo di accesso recente registrato.</p>';

            box.innerHTML = `
                <div class="admin-user-panel-head">
                    <div><strong>Modifiche & eventi account</strong><small>Cambi username, email, password, 2FA, richieste e provvedimenti.</small></div>
                    <button type="button" class="admin-btn admin-btn--small" data-audit-refresh><i class="fa-solid fa-rotate"></i> Aggiorna</button>
                </div>
                ${eventsHtml}
                <div class="admin-user-panel-head" style="margin-top:1.25rem;">
                    <div><strong>Accessi e sicurezza recenti</strong><small>Ultimi 25 eventi da login_attempts.</small></div>
                </div>
                ${loginsHtml}`;
        } catch (error) {
            box.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Errore caricamento log', error.message);
        }
    };

    /* Eventi della scheda ----------------------------------------------- */

    const bindSheet = (root) => {
        if (!root) return;

        root.addEventListener('click', (event) => {
            const t = event.target;
            const tab = t.closest('[role="tab"][data-tab]');
            if (tab) return showTab(tab.dataset.tab);

            const copy = t.closest('[data-copy]');
            if (copy) return copyText(copy.dataset.copy);

            if (t.closest('[data-sheet-message]')) {
                if (isDirty()) {
                    showTab('account');
                    flashSavebar('Salva o scarta le modifiche prima di scrivere all\'utente.');
                    return;
                }
                return A.openMessageForm({ targetUser: sheet.data.user.username });
            }

            if (t.closest('[data-account-reset]')) {
                renderAccount();
                return;
            }
            const twofa = t.closest('[data-twofa-reset]');
            if (twofa) return resetTwofa(twofa);

            const mode = t.closest('[data-wallet-mode]');
            if (mode) {
                const card = mode.closest('[data-wallet]');
                card.dataset.mode = mode.dataset.walletMode;
                $$('[data-wallet-mode]', card).forEach((b) => b.classList.toggle('is-active', b === mode));
                $('[data-wallet-chips]', card).hidden = card.dataset.mode === 'set';
                updateWalletPreview(card);
                return $('[data-wallet-amount]', card).focus();
            }
            const chip = t.closest('[data-wallet-chip]');
            if (chip) {
                const card = chip.closest('[data-wallet]');
                const input = $('[data-wallet-amount]', card);
                input.value = String((Number(input.value) || 0) + Number(chip.dataset.walletChip));
                return updateWalletPreview(card);
            }
            const apply = t.closest('[data-wallet-apply]');
            if (apply) return applyWallet(apply.closest('[data-wallet]'), apply);

            const picked = t.closest('[data-pick]');
            if (picked) return pick(picked.closest('[data-picker]'), picked);

            const invBtn = t.closest('[data-inv-inc], [data-inv-dec], [data-inv-remove]');
            if (invBtn) return inventoryAction(invBtn, invBtn.hasAttribute('data-inv-inc') ? 'inc' : invBtn.hasAttribute('data-inv-dec') ? 'dec' : 'remove');

            const achRemove = t.closest('[data-ach-remove]');
            if (achRemove) return removeAchievement(achRemove);

            const reason = t.closest('[data-ban-reason]');
            if (reason) {
                const area = reason.closest('form').elements.reason;
                area.value = area.value.trim() ? `${area.value.trim()} · ${reason.dataset.banReason}` : reason.dataset.banReason;
                return area.focus();
            }
            const unbanBtn = t.closest('[data-unban]');
            if (unbanBtn) return unban(unbanBtn);

            const unmuteBtn = t.closest('[data-unmute]');
            if (unmuteBtn) return unmute(unmuteBtn);

            const revokeWarnBtn = t.closest('[data-revoke-warn]');
            if (revokeWarnBtn) return revokeWarn(revokeWarnBtn);

            if (t.closest('[data-scroll-ban]')) {
                const banForm = $('[data-ban-form]', root);
                if (banForm) {
                    banForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    banForm.elements.reason?.focus();
                }
                return;
            }

            if (t.closest('[data-ledger-refresh]')) {
                return loadCurrencyLedger(sheet.ledger.page || 1);
            }

            if (t.closest('[data-audit-refresh]')) {
                return loadAccountAudit();
            }

            const actSub = t.closest('[data-act-subtab]');
            if (actSub) {
                const sub = actSub.dataset.actSubtab;
                sheet.actAudit.subtab = sub;
                $$('[data-act-subtab]', root).forEach((b) => b.classList.toggle('is-active', b === actSub));
                $$('[data-act-pane]', root).forEach((p) => { p.hidden = p.dataset.actPane !== sub; });
                if (sub === 'account' && !sheet.actAudit.loaded) loadAccountAudit();
                return;
            }

            // Click fuori da una ricerca: si chiudono i suoi risultati.
            $$('[data-picker-results]', root).forEach((results) => {
                if (!results.closest('[data-picker]').contains(t)) results.hidden = true;
            });
            return undefined;
        });

        root.addEventListener('input', (event) => {
            const t = event.target;
            if (t.closest('[data-account-form]')) return updateSavebar();
            if (t.matches('[data-wallet-amount]')) return updateWalletPreview(t.closest('[data-wallet]'));
            if (t.matches('[data-picker-input]')) return searchPicker(t.closest('[data-picker]'));
            if (t.matches('[data-inv-filter]')) return renderInventoryGrid();
            return undefined;
        });

        root.addEventListener('change', (event) => {
            const t = event.target;
            if (t.closest('[data-account-form]')) return updateSavebar();
            if (t.matches('[data-inv-rarity]')) return renderInventoryGrid();
            if (t.matches('[data-badge-toggle]')) return toggleBadge(t);
            if (t.matches('[data-ledger-currency]')) {
                sheet.ledger.currency = t.value;
                return loadCurrencyLedger(1);
            }
            if (t.matches('[data-ledger-direction]')) {
                sheet.ledger.direction = t.value;
                return loadCurrencyLedger(1);
            }
            if (t.matches('[data-ledger-source]')) {
                sheet.ledger.source = t.value;
                return loadCurrencyLedger(1);
            }
            if (t.name === 'minutes' && t.closest('[data-mute-form]')) {
                const custom = $('[data-mute-custom]', root);
                if (custom) custom.hidden = t.value !== 'custom';
            }
            if (t.name === 'duration' && t.closest('[data-ban-form]')) {
                const custom = $('[data-ban-custom]', root);
                custom.hidden = t.value !== 'custom';
                if (t.value === 'custom') {
                    const input = custom.querySelector('input');
                    const now = new Date(Date.now() - new Date().getTimezoneOffset() * 60000);
                    input.min = now.toISOString().slice(0, 16);
                    input.focus();
                }
            }
            return undefined;
        });

        root.addEventListener('focusin', (event) => {
            const input = event.target.closest('[data-picker-input]');
            if (input && input.value.trim()) $('[data-picker-results]', input.closest('[data-picker]')).hidden = false;
        });

        root.addEventListener('keydown', (event) => {
            // Esc dentro una ricerca chiude i risultati, non la finestra.
            if (event.key === 'Escape' && event.target.matches('[data-picker-input]')) {
                const results = $('[data-picker-results]', event.target.closest('[data-picker]'));
                if (!results.hidden) {
                    results.hidden = true;
                    event.stopPropagation();
                }
            }
            if (event.key === 'Enter' && event.target.matches('[data-wallet-amount], [data-wallet-note]')) {
                event.preventDefault();
                const card = event.target.closest('[data-wallet]');
                const apply = $('[data-wallet-apply]', card);
                if (!apply.disabled) applyWallet(card, apply);
            }
        });

        root.addEventListener('submit', (event) => {
            event.preventDefault();
            if (event.target.matches('[data-account-form]')) saveAccount();
            if (event.target.matches('[data-ban-form]')) submitBan(event.target);
            if (event.target.matches('[data-warn-form]')) submitWarn(event.target);
            if (event.target.matches('[data-mute-form]')) submitMute(event.target);
            if (event.target.matches('[data-note-form]')) submitStaffNote(event.target);
        });
    };

    const flashSavebar = (text) => {
        const bar = $('[data-savebar]', sheetRoot() || document);
        if (!bar) return;
        $('[data-savebar-text]', bar).textContent = text;
        bar.classList.add('is-warning');
        bar.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    };

    /* Finestra ---------------------------------------------------------- */

    const modalEl = document.getElementById('adminModal');
    // Chiudere con modifiche non salvate: il primo tentativo avvisa, il
    // secondo (entro qualche secondo) chiude e le scarta.
    modalEl?.addEventListener('hide.bs.modal', (event) => {
        if (!sheetRoot() || !isDirty()) return;
        if (Date.now() - sheet.closeWarnedAt < 5000) return;
        event.preventDefault();
        sheet.closeWarnedAt = Date.now();
        showTab('account');
        flashSavebar('Modifiche non salvate: salva, oppure chiudi di nuovo per scartarle.');
    });
    modalEl?.addEventListener('hidden.bs.modal', () => {
        openToken++;
        sheet = null;
        if (listStale && usersSectionActive()) loadUsers({ silent: true });
        listStale = false;
    });

    // Qualsiasi elemento con data-open-user apre la scheda (la dashboard lo
    // usa sugli ultimi iscritti).
    document.addEventListener('click', (event) => {
        const el = event.target.closest('[data-open-user]');
        if (!el || el.closest('#usersTable')) return;
        event.preventDefault();
        openUser(Number(el.dataset.openUser), el.dataset.tab || 'account');
    });
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        const el = event.target.closest('[data-open-user][role="button"]');
        if (!el) return;
        event.preventDefault();
        openUser(Number(el.dataset.openUser), el.dataset.tab || 'account');
    });

    bindList();
    A.openUser = openUser;
    A.registerSection('users', loadUsers);
})();
