(() => {
    'use strict';

    const A = window.CripsumAdmin;
    if (!A) return;

    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
    const e = A.escapeHtml;
    const IS_EN = (document.documentElement.lang || '').toLowerCase().startsWith('en');

    const state = {
        days: 60,
        source: 'all',
        onlyBanned: false,
    };

    const roleBadge = (role) => {
        const r = String(role || 'utente').toLowerCase();
        if (r === 'owner') return '<span class="admin-badge admin-badge--warning"><i class="fa-solid fa-crown"></i>Owner</span>';
        if (r === 'admin') return '<span class="admin-badge admin-badge--info"><i class="fa-solid fa-user-shield"></i>Admin</span>';
        return '<span class="admin-badge">Utente</span>';
    };

    const banBadge = (acc) => {
        if (Number(acc.isBannato) !== 1) return '';
        const until = acc.banned_until ? ` · fino al ${A.formatDate(acc.banned_until)}` : '';
        return `<span class="admin-badge admin-badge--danger" title="${e(until.trim())}"><i class="fa-solid fa-ban"></i>Bannato</span>`;
    };

    const fmtStamp = (val) => {
        if (!val) return '—';
        const d = new Date(String(val).replace(' ', 'T'));
        if (Number.isNaN(d.getTime())) return String(val);
        return d.toLocaleString(IS_EN ? 'en-GB' : 'it-IT', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    };

    const srcLabels = IS_EN
        ? { session: 'session', login: 'login' }
        : { session: 'sessione', login: 'login' };

    const updateNavBadge = (count) => {
        const el = $('[data-nav-count="alts"]');
        if (!el) return;
        const n = Number(count || 0);
        el.hidden = n <= 0;
        el.textContent = n > 99 ? '99+' : String(n);
        el.title = IS_EN ? `${n} possible ban evasion clusters` : `${n} possibili ban evasion`;
    };

    const copyIp = async (ip) => {
        try {
            await navigator.clipboard.writeText(ip);
            A.showToast(IS_EN ? `Copied IP ${ip}` : `IP ${ip} copiato negli appunti.`);
        } catch {
            A.showToast(IS_EN ? 'Copy failed' : 'Copia non riuscita.', true);
        }
    };

    const renderCluster = (c) => {
        const isEvasion = Boolean(c.ban_evasion);
        const allBanned = !isEvasion && Number(c.banned_count) > 0 && Number(c.banned_count) === Number(c.account_count);
        const srcText = (c.sources || []).map((s) => srcLabels[s] || s).join(' + ');

        const riskBadge = isEvasion
            ? `<span class="admin-badge admin-badge--danger"><i class="fa-solid fa-triangle-exclamation"></i>${IS_EN ? 'Possible ban evasion' : 'Possibile ban evasion'}</span>`
            : allBanned
                ? `<span class="admin-badge admin-badge--warning"><i class="fa-solid fa-ban"></i>${IS_EN ? 'All banned' : 'Tutti bannati'}</span>`
                : '';

        return `
            <article class="admin-alt-cluster${isEvasion ? ' admin-alt-cluster--evasion' : ''}">
                <header class="admin-alt-cluster__head">
                    <div class="admin-alt-cluster__ipwrap">
                        <button type="button" class="admin-alt-cluster__ip" data-copy-ip="${e(c.ip_address)}" title="${IS_EN ? 'Copy IP' : 'Copia IP'}">
                            <i class="fa-solid fa-network-wired"></i>
                            <code>${e(c.ip_address)}</code>
                            <i class="fa-regular fa-copy admin-alt-copyico"></i>
                        </button>
                        <span class="admin-badge admin-badge--info">${Number(c.account_count)} account</span>
                        ${riskBadge}
                    </div>
                    <div class="admin-alt-cluster__meta">
                        <span>${e(srcText)}</span>
                        <span>·</span>
                        <span>${IS_EN ? 'Last seen' : 'Ultimo uso'} ${e(fmtStamp(c.last_seen_at))}</span>
                    </div>
                </header>
                <div class="admin-alt-cluster__accounts">
                    ${(c.accounts || []).map((acc) => {
                        const accSrc = (acc.sources || []).map((s) => srcLabels[s] || s).join(' + ');
                        const isBanned = Number(acc.isBannato) === 1;
                        return `
                            <div class="admin-alt-acc${isBanned ? ' is-banned' : ''}">
                                <div class="admin-alt-acc__who">
                                    <img class="admin-avatar" src="${e(acc.avatar_url)}" alt="" loading="lazy">
                                    <div class="admin-cell-text">
                                        <div class="admin-row-title">
                                            <button type="button" class="admin-link-btn" data-open-user="${Number(acc.id)}">@${e(acc.username)}</button>
                                            <span class="admin-muted">#${Number(acc.id)}</span>
                                            ${roleBadge(acc.ruolo)}
                                            ${banBadge(acc)}
                                        </div>
                                        <div class="admin-row-sub">
                                            ${acc.email ? `${e(acc.email)} · ` : ''}${e(accSrc)} (${Number(acc.hits || 1)}×) · ${IS_EN ? 'seen' : 'visto'} ${e(fmtStamp(acc.last_seen_at))}
                                        </div>
                                    </div>
                                </div>
                                <div class="admin-alt-acc__actions">
                                    <button type="button" class="admin-btn admin-btn--small" data-open-user="${Number(acc.id)}">
                                        <i class="fa-solid fa-id-card"></i> ${IS_EN ? 'Profile' : 'Scheda'}
                                    </button>
                                </div>
                            </div>`;
                    }).join('')}
                </div>
            </article>`;
    };

    const loadAlts = async () => {
        const box = $('#altsTable');
        const kpis = $('#altsKpis');
        if (!box) return;
        A.setLoading(box);
        try {
            const params = new URLSearchParams({
                days: String(state.days),
                source: state.source,
                only_banned: state.onlyBanned ? '1' : '0',
                q: A.getQuery ? A.getQuery() : '',
            });
            const data = await A.api(`get_alt_accounts.php?${params}`);
            const stats = data.stats || {};
            const clusters = Array.isArray(data.clusters) ? data.clusters : [];

            if (!state.onlyBanned && !(A.getQuery && A.getQuery())) {
                updateNavBadge(stats.ban_evasion_clusters || 0);
            }

            if (kpis) {
                kpis.innerHTML = `
                    <div class="admin-alts-kpi">
                        <i class="fa-solid fa-network-wired"></i>
                        <div>
                            <strong>${Number(stats.clusters_total || 0)}</strong>
                            <span>${IS_EN ? 'Shared IPs found' : 'IP condivisi rilevati'}</span>
                        </div>
                    </div>
                    <div class="admin-alts-kpi">
                        <i class="fa-solid fa-users"></i>
                        <div>
                            <strong>${Number(stats.unique_accounts || 0)}</strong>
                            <span>${IS_EN ? 'Involved accounts' : 'Account coinvolti'}</span>
                        </div>
                    </div>
                    <button type="button" class="admin-alts-kpi admin-alts-kpi--btn${Number(stats.ban_evasion_clusters || 0) > 0 ? ' is-alert' : ''}${state.onlyBanned ? ' is-active' : ''}" id="altsKpiEvasion">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        <div>
                            <strong>${Number(stats.ban_evasion_clusters || 0)}</strong>
                            <span>${IS_EN ? 'Possible ban evasion' : 'Possibile ban evasion'}</span>
                        </div>
                    </button>`;
                $('#altsKpiEvasion', kpis)?.addEventListener('click', () => {
                    const toggle = $('#altsOnlyBannedBtn');
                    if (toggle) toggle.click();
                });
            }

            if (data.available === false) {
                box.innerHTML = A.emptyState(
                    'fa-solid fa-database',
                    IS_EN ? 'No IP log tables available' : 'Nessuna tabella IP disponibile'
                );
                return;
            }

            if (!clusters.length) {
                box.innerHTML = A.emptyState(
                    'fa-solid fa-shield-check',
                    state.onlyBanned
                        ? (IS_EN ? 'No shared IP with banned accounts' : 'Nessun IP condiviso con account bannati')
                        : (IS_EN ? 'No shared IPs detected in this window' : 'Nessun IP condiviso rilevato in questo periodo'),
                    IS_EN
                        ? `Checked sessions and successful logins over the last ${Number(data.window_days || state.days)} days.`
                        : `Controllate sessioni e accessi riusciti degli ultimi ${Number(data.window_days || state.days)} giorni.`
                );
                return;
            }

            box.innerHTML = `
                <p class="admin-alts-note">
                    <i class="fa-solid fa-circle-info"></i>
                    <span>${IS_EN
                        ? 'Passive check only: a shared IP can also mean same home Wi-Fi, mobile carrier NAT, school, or VPN. Always review accounts before acting.'
                        : 'Rilevamento passivo: un IP condiviso può anche indicare stessa rete domestica, rete mobile condivisa (NAT), scuola o VPN. Verifica sempre gli account prima di intervenire.'}</span>
                </p>
                <div class="admin-alt-clusters">${clusters.map(renderCluster).join('')}</div>`;

            $$('[data-copy-ip]', box).forEach((btn) => {
                btn.addEventListener('click', () => copyIp(btn.dataset.copyIp));
            });
        } catch (err) {
            box.innerHTML = A.emptyState('fa-solid fa-triangle-exclamation', IS_EN ? 'Could not load alt detections' : 'Rilevamenti non caricati', err.message);
            A.showToast(err.message, true);
        }
    };

    const bindControls = () => {
        $('#altsDaysFilter')?.addEventListener('change', (ev) => {
            state.days = Number(ev.target.value || 60);
            loadAlts();
        });
        $('#altsSourceFilter')?.addEventListener('change', (ev) => {
            state.source = String(ev.target.value || 'all');
            loadAlts();
        });
        $('#altsOnlyBannedBtn')?.addEventListener('click', (ev) => {
            const btn = ev.currentTarget;
            state.onlyBanned = !state.onlyBanned;
            btn.setAttribute('aria-pressed', state.onlyBanned ? 'true' : 'false');
            btn.classList.toggle('is-on', state.onlyBanned);
            loadAlts();
        });
    };

    const prefetchBadge = () => {
        A.api('get_alt_accounts.php?days=60&source=all&only_banned=1')
            .then((d) => updateNavBadge(d?.stats?.ban_evasion_clusters || 0))
            .catch(() => {});
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => {
            bindControls();
            prefetchBadge();
        });
    } else {
        bindControls();
        prefetchBadge();
    }

    A.registerSection('alts', loadAlts);
})();
