/*
 * Pannello admin: Ricorsi (gruppo "Community").
 *
 * La coda dei ricorsi su warn e ban: ogni ricorso si apre con il
 * provvedimento (com'era e com'è adesso), lo stato dell'account con le note
 * dello staff, i ricorsi precedenti e il testo dell'utente. «Accogli» revoca
 * il warn o toglie il ban; «Respingi» chiede una risposta, che l'utente
 * riceve per email, in posta e da Poppy.
 *
 * Tutto passa da /api/admin/appeals.php; le regole stanno in
 * includes/moderation_appeals.php.
 */
(() => {
    'use strict';

    const A = window.CripsumAdmin;
    if (!A) return;

    const { api, openModal, closeModal, confirmBox, showToast, emptyState, setLoading } = A;
    const e = A.escapeHtml;
    const $ = (sel, root = document) => root.querySelector(sel);

    const root = $('[data-appeals-admin]');
    if (!root) return;

    const state = { status: 'pending', page: 1, data: null };

    const STATUS = {
        pending: ['In attesa', 'admin-badge--warning'],
        accepted: ['Accolto', 'admin-badge--success'],
        rejected: ['Respinto', 'admin-badge--danger'],
    };
    const TABS = [['pending', 'In attesa'], ['accepted', 'Accolti'], ['rejected', 'Respinti'], ['all', 'Tutti']];
    const SEVERITY = { low: 'Lieve', medium: 'Media', high: 'Grave' };
    const CURRENT = {
        active: ['Ancora attivo', 'admin-badge--warning'],
        expired: ['Scaduto', ''],
        revoked: ['Revocato', 'admin-badge--success'],
        lifted: ['Ban già tolto', 'admin-badge--success'],
        replaced: ['Sostituito da un altro ban', ''],
        missing: ['Non più nel registro', ''],
        unknown: ['—', ''],
    };
    const OUTCOME = {
        warn_revoked: 'Warn revocato',
        unbanned: 'Ban tolto',
        already_inactive: 'Il provvedimento non era più attivo',
    };
    const HISTORY = { warn: 'Warn', mute: 'Mute', unmute: 'Unmute', ban: 'Ban', unban: 'Unban', note: 'Nota staff' };

    const badge = ([label, cls]) => `<span class="admin-badge ${cls}">${e(label)}</span>`;
    const typeLabel = (item) => item.action_type === 'ban'
        ? 'Ban'
        : `Warn${item.severity && SEVERITY[item.severity] ? ` (${SEVERITY[item.severity]})` : ''}`;
    const when = (value) => {
        if (!value) return '—';
        const date = new Date(String(value).replace(' ', 'T'));
        return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleString('it-IT', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
    };
    const relative = new Intl.RelativeTimeFormat('it', { numeric: 'auto', style: 'short' });
    const ago = (value) => {
        const time = new Date(String(value).replace(' ', 'T')).getTime();
        if (!Number.isFinite(time)) return '';
        const seconds = Math.max(0, (Date.now() - time) / 1000);
        if (seconds < 60) return 'adesso';
        if (seconds < 3600) return relative.format(-Math.round(seconds / 60), 'minute');
        if (seconds < 86400) return relative.format(-Math.round(seconds / 3600), 'hour');
        return relative.format(-Math.round(seconds / 86400), 'day');
    };
    const text = (value) => e(value || '').replace(/\n/g, '<br>');

    // Il numero accanto a «Ricorsi» nel menu.
    const paintNav = (pending) => {
        const button = $('[data-admin-nav] [data-section="appeals"]');
        if (!button) return;
        let count = $('.cmod-navcount', button);
        if (!pending) {
            count?.remove();
            return;
        }
        if (!count) {
            count = document.createElement('em');
            count.className = 'cmod-navcount';
            button.appendChild(count);
        }
        count.textContent = pending > 99 ? '99+' : String(pending);
        count.title = `${pending} in attesa`;
    };

    // ── Elenco ──────────────────────────────────────────────────────────────

    const render = () => {
        const d = state.data;
        if (!d.ready) {
            root.innerHTML = emptyState('fa-solid fa-database', 'Ricorsi non ancora attivi', `Esegui ${d.migration} in phpMyAdmin: finché la tabella non c'è, utenti e pagina del ban non mostrano il pulsante.`);
            return;
        }
        paintNav(Number(d.counts.pending || 0));

        const total = Object.values(d.counts).reduce((sum, n) => sum + Number(n || 0), 0);
        const tabs = `<div class="cmod-tabs appeals-tabs" role="tablist">${TABS.map(([key, label]) => {
            const n = key === 'all' ? total : Number(d.counts[key] || 0);
            const active = key === state.status;
            return `<button type="button" role="tab" class="${active ? 'is-active' : ''}" aria-selected="${active}" data-appeals-tab="${key}">${label}${n ? `<em class="${key === 'pending' ? 'is-red' : ''}">${n}</em>` : ''}</button>`;
        }).join('')}</div>`;

        if (!d.items.length) {
            const empty = state.status === 'pending'
                ? emptyState('fa-solid fa-circle-check', 'Nessun ricorso da decidere', 'Quando un utente chiede di rivedere un warn o un ban, lo trovi qui e arriva un avviso in #site-logs.')
                : emptyState('fa-solid fa-scale-balanced', 'Nessun ricorso', '');
            root.innerHTML = tabs + empty;
            return;
        }

        const rows = d.items.map((item) => `
            <div class="admin-row-card">
                <div class="admin-row-main">
                    <img class="admin-avatar" src="/includes/get_pfp.php?id=${Number(item.user_id)}" alt="">
                    <div>
                        <div class="admin-row-title">@${e(item.username)} · ${e(typeLabel(item))} ${badge(STATUS[item.status] || STATUS.pending)}</div>
                        <div class="admin-row-sub">«${e(item.excerpt)}${item.excerpt.length >= 160 ? '…' : ''}»</div>
                        <div class="admin-row-sub">Inviato ${e(ago(item.created_at))}${item.decided_at ? ` · deciso ${e(ago(item.decided_at))}${item.decided_by ? ` da ${e(item.decided_by)}` : ''}` : ''}${item.outcome ? ` · ${e(OUTCOME[item.outcome] || item.outcome)}` : ''}</div>
                    </div>
                </div>
                <div class="admin-row-actions">
                    <button type="button" class="admin-btn admin-btn--small${item.status === 'pending' ? ' admin-btn--primary' : ''}" data-appeal-open="${Number(item.id)}">${item.status === 'pending' ? 'Decidi' : 'Apri'} <i class="fa-solid fa-arrow-right"></i></button>
                </div>
            </div>`).join('');

        const p = d.pagination;
        const pages = p.pages > 1 ? `<div class="cmod-pages">
            <button type="button" class="admin-btn admin-btn--small" data-appeals-page="${p.page - 1}" ${p.page <= 1 ? 'disabled' : ''} aria-label="Pagina precedente"><i class="fa-solid fa-chevron-left"></i></button>
            <span>${p.page} / ${p.pages}</span>
            <button type="button" class="admin-btn admin-btn--small" data-appeals-page="${p.page + 1}" ${p.page >= p.pages ? 'disabled' : ''} aria-label="Pagina successiva"><i class="fa-solid fa-chevron-right"></i></button>
        </div>` : '';

        root.innerHTML = `${tabs}<div class="admin-stack appeals-list">${rows}</div>${pages}`;
    };

    const load = async () => {
        setLoading(root, 3);
        try {
            state.data = await api(`appeals.php?${new URLSearchParams({ action: 'list', status: state.status, page: String(state.page) })}`);
            render();
        } catch (error) {
            root.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Ricorsi non caricati', error.message);
        }
    };

    // ── Dettaglio e decisione ───────────────────────────────────────────────

    const detailHtml = (res) => {
        const { appeal, snapshot, action, current, standing, history, previous } = res.detail;
        const isBan = appeal.action_type === 'ban';
        const reason = (action && action.reason) || snapshot.reason || '';
        const issuedBy = (action && action.admin_username) || snapshot.admin_username;
        const issuedAt = (action && action.created_at) || snapshot.created_at;
        const expires = (action && action.expires_at) || snapshot.expires_at;
        const parts = [];

        if (appeal.status === 'pending' && res.is_issuer) {
            parts.push('<p class="admin-user-note appeals-note"><i class="fa-solid fa-user-shield"></i>Hai emesso tu questo provvedimento: se puoi, lascia decidere un altro membro dello staff.</p>');
        }

        parts.push(`
            <section class="appeals-block">
                <h3>Il provvedimento</h3>
                <div class="admin-mod-entry">
                    <div class="admin-mod-entry__head">
                        <strong>${isBan ? 'Ban' : 'Warn'}</strong>
                        ${!isBan && snapshot.severity ? badge([`${SEVERITY[snapshot.severity] || snapshot.severity} · ${Number(snapshot.points || 0)} pt`, '']) : ''}
                        ${badge(CURRENT[current] || CURRENT.unknown)}
                    </div>
                    <p class="admin-mod-entry__reason">${reason ? text(reason) : '<span class="admin-muted">Nessun motivo scritto</span>'}</p>
                    ${action && action.private_note ? `<div class="admin-mod-entry__note"><i class="fa-solid fa-lock"></i> Nota staff: ${text(action.private_note)}</div>` : ''}
                    <div class="admin-row-sub">
                        ${issuedAt ? `Emesso il ${e(when(issuedAt))}` : 'Ban precedente al registro (prima del 1/12/2026)'}${issuedBy ? ` da ${e(issuedBy)}` : ''}
                        · ${expires ? `${isBan ? 'fino al' : 'scade il'} ${e(when(expires))}` : (isBan ? 'permanente' : 'senza scadenza')}
                        ${action && action.related_report ? ` · segnalazione ${e(action.related_report)}` : ''}
                        ${action && action.revoked_at ? ` · revocato il ${e(when(action.revoked_at))}${action.revoked_by ? ` da ${e(action.revoked_by)}` : ''}` : ''}
                    </div>
                </div>
            </section>`);

        parts.push(`
            <section class="appeals-block">
                <h3>Il ricorso di @${e(appeal.username)}</h3>
                <blockquote class="appeals-message">${text(appeal.message)}</blockquote>
                <div class="admin-row-sub">Inviato il ${e(when(appeal.created_at))}</div>
            </section>`);

        const historyHtml = history.length ? `<div class="admin-mod-list">${history.map((h) => `
            <div class="admin-mod-entry${h.is_active ? '' : ' is-inactive'}">
                <div class="admin-mod-entry__head"><strong>${e(HISTORY[h.action_type] || h.action_type)}</strong>${h.action_type === 'warn' && h.severity ? badge([SEVERITY[h.severity] || h.severity, '']) : ''}${h.is_revoked ? badge(['Revocato', '']) : (h.is_expired ? badge(['Scaduto', '']) : '')}<span class="admin-row-sub">${e(when(h.created_at))}${h.admin_username ? ` · ${e(h.admin_username)}` : ''}</span></div>
                ${h.reason ? `<p class="admin-mod-entry__reason">${text(h.reason)}</p>` : ''}
                ${h.private_note ? `<div class="admin-mod-entry__note"><i class="fa-solid fa-lock"></i> ${text(h.private_note)}</div>` : ''}
            </div>`).join('')}</div>` : '<p class="admin-muted">Nessun provvedimento nel registro.</p>';

        parts.push(`
            <section class="appeals-block">
                <h3>Stato dell'account</h3>
                <p class="appeals-standing"><span class="appeals-standing__dot" style="background:${e(standing.color || '#888')}"></span>${e(standing.label || '—')} · ${Number(standing.active_warnings)} warn attivi (${Number(standing.active_points)} punti)${standing.is_banned ? ' · <strong>bannato</strong>' : ''}</p>
                ${historyHtml}
            </section>`);

        parts.push(`
            <section class="appeals-block">
                <h3>Ricorsi precedenti</h3>
                ${previous.length ? `<p class="admin-row-sub">${previous.map((p) => `#${Number(p.id)} ${e(p.action_type === 'ban' ? 'ban' : 'warn')} · ${badge(STATUS[p.status] || STATUS.pending)} · ${e(when(p.created_at))}`).join('<br>')}</p>` : '<p class="admin-muted">Nessuno: è il primo ricorso di questo utente.</p>'}
            </section>`);

        if (appeal.status !== 'pending') {
            parts.push(`
                <section class="appeals-block">
                    <h3>Decisione</h3>
                    <p>${badge(STATUS[appeal.status])} ${appeal.decided_by ? `da ${e(appeal.decided_by)}` : ''} il ${e(when(appeal.decided_at))}${appeal.outcome ? ` · ${e(OUTCOME[appeal.outcome] || appeal.outcome)}` : ''}</p>
                    ${appeal.staff_reply ? `<blockquote class="appeals-message">${text(appeal.staff_reply)}</blockquote>` : '<p class="admin-muted">Nessuna risposta scritta.</p>'}
                </section>`);
        } else if (res.can_decide) {
            parts.push(`
                <section class="appeals-block">
                    <h3>Decisione</h3>
                    <div class="admin-field">
                        <label for="appealReply">Risposta all'utente</label>
                        <textarea id="appealReply" class="admin-input" maxlength="2000" placeholder="Cosa hai deciso e perché. Per respingere è obbligatoria: l'utente la riceve per email, in posta e da Poppy."></textarea>
                    </div>
                    <p class="admin-muted appeals-hint">${isBan
                        ? (current === 'active' ? 'Accogliendo, il ban si toglie subito e l\'utente può accedere di nuovo.' : 'Il ban non è più quello del ricorso: accogliendo non cambia niente, l\'utente riceve solo la risposta.')
                        : (current === 'active' ? 'Accogliendo, il warn si revoca e non conta più nello stato dell\'account.' : 'Il warn non è più attivo: accogliendo non cambia niente, l\'utente riceve solo la risposta.')}</p>
                </section>`);
        } else {
            parts.push('<p class="admin-user-note admin-user-note--info appeals-note"><i class="fa-solid fa-lock"></i>Su questo utente decide solo l\'owner.</p>');
        }

        return parts.join('');
    };

    const decide = async (id, decision, button) => {
        const field = $('#appealReply');
        const reply = field ? field.value.trim() : '';
        if (decision === 'reject' && reply.length < 10) {
            showToast('Per respingere scrivi all\'utente il perché (almeno 10 caratteri).', true);
            field?.focus();
            return;
        }
        const send = async () => {
            if (button) button.disabled = true;
            try {
                const res = await api('appeals.php', { method: 'POST', body: { action: 'decide', id, decision, reply } });
                showToast(res.message || 'Fatto.');
                closeModal();
                paintNav(Number(res.pending || 0));
                load();
            } catch (error) {
                showToast(error.message, true);
                if (button) button.disabled = false;
            }
        };
        if (decision === 'accept') {
            confirmBox('Accogliere il ricorso?', `<p>${e(button?.dataset.confirm || 'Il provvedimento viene tolto.')}</p><p class="admin-muted">L'utente riceve la decisione per email, in posta e da Poppy.</p>`, send);
        } else {
            send();
        }
    };

    const openDetail = async (id) => {
        try {
            const res = await api(`appeals.php?action=detail&id=${Number(id)}`);
            const { appeal, current } = res.detail;
            const isBan = appeal.action_type === 'ban';
            const active = current === 'active';
            const acceptLabel = !active ? 'Accogli' : (isBan ? 'Accogli e togli il ban' : 'Accogli e revoca il warn');
            const footer = appeal.status === 'pending' && res.can_decide
                ? `<button type="button" class="admin-btn admin-btn--danger" data-appeal-decide="reject"><i class="fa-solid fa-xmark"></i> Respingi</button>
                   <button type="button" class="admin-btn admin-btn--primary" data-appeal-decide="accept" data-confirm="${e(active ? (isBan ? `Il ban di @${appeal.username} si toglie subito.` : `Il warn di @${appeal.username} viene revocato.`) : 'Il provvedimento non è più attivo: cambia solo lo stato del ricorso.')}"><i class="fa-solid fa-check"></i> ${e(acceptLabel)}</button>`
                : '<button type="button" class="admin-btn" data-admin-close>Chiudi</button>';
            openModal(`Ricorso #${Number(appeal.id)}`, `@${appeal.username} · ${isBan ? 'Ban' : 'Warn'} · ${(STATUS[appeal.status] || STATUS.pending)[0]}`, detailHtml(res), footer);
            document.querySelectorAll('#adminModalFooter [data-appeal-decide]').forEach((button) => {
                button.addEventListener('click', () => decide(Number(appeal.id), button.dataset.appealDecide, button));
            });
        } catch (error) {
            showToast(error.message, true);
        }
    };

    root.addEventListener('click', (event) => {
        const tab = event.target.closest('[data-appeals-tab]');
        if (tab) {
            state.status = tab.dataset.appealsTab;
            state.page = 1;
            load();
            return;
        }
        const page = event.target.closest('[data-appeals-page]');
        if (page && !page.disabled) {
            state.page = Number(page.dataset.appealsPage);
            load();
            return;
        }
        const open = event.target.closest('[data-appeal-open]');
        if (open) openDetail(Number(open.dataset.appealOpen));
    });

    A.registerSection('appeals', load);
})();
