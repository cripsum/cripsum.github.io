/*
 * Pannello admin: App (gruppo "Sito").
 *
 * Le app che gli utenti hanno registrato per «Collega con Cripsum»: chi le ha
 * fatte, dove rimandano, quanti le usano. Si verificano (cambia la scritta
 * nella pagina di consenso) o si sospendono (i token muoiono subito).
 * Tutto passa da /api/admin/api_apps.php.
 */
(() => {
    'use strict';

    const A = window.CripsumAdmin;
    if (!A) return;

    const { api, confirmBox, showToast, emptyState, setLoading } = A;
    const e = A.escapeHtml;
    const root = document.querySelector('[data-api-admin]');
    if (!root) return;

    let view = null;

    const badge = (app) => {
        if (app.status === 'suspended') return '<span class="admin-badge admin-badge--danger">Sospesa</span>';
        return app.verified ? '<span class="admin-badge admin-badge--success">Verificata</span>' : '<span class="admin-badge">Non verificata</span>';
    };

    const render = () => {
        if (!view.ready) {
            root.innerHTML = emptyState('fa-solid fa-code', 'Non ancora attive', 'Applica la migrazione 2026_12_03_api_v1.sql.');
            return;
        }
        const note = `<p class="admin-muted cpa-note">Chiavi personali attive: ${Number(view.keys)}.</p>`;
        if (!view.apps.length) {
            root.innerHTML = emptyState('fa-solid fa-code', 'Nessuna app', 'Quando qualcuno ne crea una dalle Impostazioni, la trovi qui.') + note;
            return;
        }
        root.innerHTML = `<div class="admin-stack">${view.apps.map((app) => `
            <div class="admin-row-card">
                <div class="admin-row-main">
                    <img class="admin-avatar" src="/includes/get_pfp.php?id=${Number(app.owner.id)}" alt="">
                    <div>
                        <div class="admin-row-title">${e(app.name)} ${badge(app)}</div>
                        <div class="admin-row-sub">di ${e(app.owner.username || 'account eliminato')} · ${app.type === 'confidential' ? 'riservata' : 'pubblica'} · ${Number(app.users) === 1 ? '1 persona collegata' : `${Number(app.users)} persone collegate`} · creata il ${e(A.formatDate(app.created_at))}</div>
                        <div class="admin-row-sub">Torna su ${app.redirect_uris.map((u) => `<code>${e(u)}</code>`).join(', ')}</div>
                        ${app.homepage ? `<div class="admin-row-sub">Sito <a href="${e(app.homepage)}" target="_blank" rel="noopener noreferrer nofollow">${e(app.homepage)}</a></div>` : ''}
                        ${app.description ? `<div class="admin-row-sub">${e(app.description)}</div>` : ''}
                    </div>
                </div>
                <div class="admin-row-actions">
                    ${app.status === 'active' ? `
                        <button type="button" class="admin-btn admin-btn--small" data-api-act="${app.verified ? 'unverify' : 'verify'}" data-id="${Number(app.id)}">${app.verified ? 'Togli verifica' : 'Verifica'}</button>
                        <button type="button" class="admin-btn admin-btn--small admin-btn--danger" data-api-act="suspend" data-id="${Number(app.id)}" data-name="${e(app.name)}">Sospendi</button>`
                        : `<button type="button" class="admin-btn admin-btn--small" data-api-act="restore" data-id="${Number(app.id)}">Riattiva</button>`}
                </div>
            </div>`).join('')}</div>${note}`;
    };

    const load = async () => {
        setLoading(root);
        try {
            view = await api('api_apps.php');
            render();
        } catch (error) {
            root.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'App non caricate', error.message);
        }
    };

    const DONE = { verify: 'App verificata.', unverify: 'Verifica tolta.', suspend: 'App sospesa.', restore: 'App riattivata.' };
    const run = async (action, id) => {
        try {
            view = await api('api_apps.php', { method: 'POST', body: { action, id } });
            render();
            showToast(DONE[action]);
        } catch (error) {
            showToast(error.message, true);
        }
    };

    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-api-act]');
        if (!button) return;
        const { apiAct: action, id, name } = button.dataset;
        if (action === 'suspend') {
            confirmBox('Sospendere l\'app?', `<p class="admin-muted"><b>${e(name)}</b> smette subito di leggere i dati di chi l'ha collegata. Se la riattivi, chi la usa deve ricollegarsi.</p>`, () => run(action, id));
            return;
        }
        run(action, id);
    });

    A.registerSection('apiapps', load);
})();
