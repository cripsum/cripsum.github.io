/*
 * Pannello admin: Rewind (gruppo "Sito").
 *
 * Le date in cui il Rewind e' aperto a tutti, edizione per edizione (tabella
 * rewind_edizioni), lo stato di adesso e qualche numero. Le anteprime aprono
 * la home con il banner anche a finestra chiusa (solo per lo staff).
 * Tutto passa da /api/admin/rewind.php; cambiare le date e' solo dell'owner.
 */
(() => {
    'use strict';

    const A = window.CripsumAdmin;
    if (!A) return;

    const { api, showToast, emptyState, setLoading } = A;
    const e = A.escapeHtml;
    const $ = (sel, root = document) => root.querySelector(sel);

    const root = $('[data-rewind-admin]');
    if (!root) return;

    let view = null;     // l'ultima risposta del server
    let editing = null;  // l'edizione nel modulo, o null

    const toInput = (mysql) => (mysql ? String(mysql).slice(0, 16).replace(' ', 'T') : '');
    const fromMysql = (mysql) => new Date(String(mysql).replace(' ', 'T'));
    const day = (date) => date.toLocaleString('it-IT', { day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' });
    const short = (seconds) => new Date(seconds * 1000).toLocaleString('it-IT', { day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' });
    const num = (n) => (n == null ? '—' : Number(n).toLocaleString('it-IT'));

    const status = () => {
        const n = view.now;
        const texts = {
            aperto: [`Il Rewind ${n.year} è aperto a tutti`, `Fino al ${short(n.end)}. Chi non è Premium lo vede finché è aperto; in home c'è il banner e nel menu la voce ha «Nuovo».`],
            presto: [`Il Rewind ${n.year} si apre il ${short(n.start)}`, `Fino ad allora lo vedono solo Premium e staff. Il banner in home comparirà da solo all'apertura.`],
            chiuso: [`Il Rewind ${n.year} si è chiuso`, 'Lo vedono solo Premium e staff; i link pubblici già condivisi continuano a funzionare. Aggiungi l\'edizione del prossimo anno quando vuoi.'],
            spento: ['Nessuna edizione accesa', 'Il Rewind lo vedono solo Premium e staff, niente banner in home.'],
        }[n.state];
        return `
            <div class="admin-maint__status ${n.state === 'aperto' ? 'is-live' : ''}" role="status">
                <span class="admin-maint__dot" aria-hidden="true"></span>
                <div><strong>${e(texts[0])}</strong><small>${e(texts[1])}</small></div>
            </div>`;
    };

    const stats = () => {
        const s = view.stats;
        const card = (icon, value, label) => `<div class="admin-stat-card"><i class="${icon}"></i><strong>${num(value)}</strong><span>${e(label)}</span></div>`;
        return `<div class="admin-stats-grid">
            ${card('fa-solid fa-eye', s.seen, `Hanno già visto il loro Rewind ${view.now.year}`)}
            ${card('fa-solid fa-link', s.public, 'Link pubblici attivi')}
            ${card('fa-solid fa-arrow-pointer', s.views, 'Visite ai link pubblici')}
            ${card('fa-solid fa-id-card', s.styled, 'Card scelte e salvate')}
        </div>`;
    };

    const list = () => {
        if (!view.ready) return '';
        if (!view.editions.length) return '<p class="admin-muted">Nessuna edizione: aggiungine una.</p>';
        return `<div class="admin-rw__list">${view.editions.map((ed) => `
            <div class="admin-rw__row${ed.attiva ? '' : ' is-off'}">
                <b>${ed.anno}</b>
                <span>dal ${e(day(fromMysql(ed.apre_il)))}<br>al ${e(day(fromMysql(ed.chiude_il)))}</span>
                <em>${ed.attiva ? 'accesa' : 'spenta'}</em>
                ${view.can_edit ? `<button type="button" class="admin-btn" data-rw-edit="${ed.id}"><i class="fa-solid fa-pen"></i> Modifica</button>` : ''}
            </div>`).join('')}</div>`;
    };

    const form = () => {
        if (!editing) return '';
        return `
            <form class="admin-maint__form admin-rw__form" data-rw-form novalidate>
                <strong>${editing.id ? `Edizione ${editing.anno}` : 'Nuova edizione'}</strong>
                <div class="admin-rw__fields">
                    <div class="admin-field"><label for="rwYear">Anno</label><input type="number" id="rwYear" name="anno" min="2020" max="2100" value="${Number(editing.anno)}"></div>
                    <div class="admin-field"><label for="rwOpens">Si apre a tutti</label><input type="datetime-local" id="rwOpens" name="apre_il" value="${e(toInput(editing.apre_il))}"></div>
                    <div class="admin-field"><label for="rwCloses">Si chiude</label><input type="datetime-local" id="rwCloses" name="chiude_il" value="${e(toInput(editing.chiude_il))}"></div>
                </div>
                <label class="admin-rw__switch"><input type="checkbox" name="attiva"${editing.attiva ? ' checked' : ''}> Accesa <small>spenta, il Rewind resta solo per Premium e staff anche in quelle date</small></label>
                <small class="admin-maint__hint"><span>I dati sono sempre gli ultimi 365 giorni di chi guarda. Ora del server (Italia).</span></small>
                <div class="admin-maint__actions">
                    <button type="button" class="admin-btn" data-rw-cancel>Annulla</button>
                    <button type="submit" class="admin-btn admin-btn--primary"><i class="fa-solid fa-floppy-disk"></i> Salva</button>
                </div>
            </form>`;
    };

    const previews = () => {
        const link = (q, label) => `<a class="admin-btn" href="/it/home?rewind_banner=1&${q}" target="_blank" rel="noopener">${e(label)}</a>`;
        return `
            <div class="admin-rw__preview">
                <strong>Anteprima del banner in home</strong>
                <small>Si apre la home con il banner anche se l'edizione non è aperta: lo vede così solo lo staff.</small>
                <div>${link('stato=nuovo', 'Chi non l\'ha visto')}${link('stato=visto', 'Chi l\'ha già visto')}${link('stato=ospite', 'Ospite')}${link('stato=nuovo&giorni=1', 'Ultimi giorni')}</div>
            </div>`;
    };

    const render = () => {
        root.innerHTML = `
            <div class="admin-maint admin-rw">
                ${status()}
                ${view.ready ? '' : `<p class="admin-maint__note is-warn"><i class="fa-solid fa-triangle-exclamation"></i> Manca la tabella <code>rewind_edizioni</code>: applica <code>2026_12_19_rewind_2026.sql</code>. Fino ad allora il sito usa le date scritte nel codice (dal ${e(view.fallback.start.split('-').reverse().join('/'))} al ${e(view.fallback.end.split('-').reverse().join('/'))}).</p>`}
                ${view.seen_ready ? '' : '<p class="admin-maint__note is-warn"><i class="fa-solid fa-triangle-exclamation"></i> Per sapere chi l\'ha già visto (banner e «Nuovo» nel menu) applica <code>2026_12_19_rewind_visto.sql</code>.</p>'}
                ${view.can_edit ? '' : '<p class="admin-maint__note"><i class="fa-solid fa-lock"></i> Solo l\'owner può cambiare le date: qui le vedi soltanto.</p>'}
                ${stats()}
                <div class="admin-rw__head"><strong>Edizioni</strong>${view.can_edit && view.ready && !editing ? '<button type="button" class="admin-btn admin-btn--primary" data-rw-new><i class="fa-solid fa-plus"></i> Nuova edizione</button>' : ''}</div>
                ${form()}
                ${list()}
                ${previews()}
            </div>`;
    };

    const load = async () => {
        setLoading(root);
        try {
            view = await api('rewind.php');
            render();
        } catch (error) {
            root.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Rewind non caricato', error.message);
        }
    };

    root.addEventListener('click', (event) => {
        if (event.target.closest('[data-rw-new]')) {
            const year = Math.max(new Date().getFullYear(), ...view.editions.map((ed) => ed.anno + 1));
            editing = { id: 0, anno: year, apre_il: `${year}-12-20 00:00`, chiude_il: `${year + 1}-01-03 23:59`, attiva: true };
            render();
            return;
        }
        const edit = event.target.closest('[data-rw-edit]');
        if (edit) {
            editing = { ...view.editions.find((ed) => ed.id === Number(edit.dataset.rwEdit)) };
            render();
            return;
        }
        if (event.target.closest('[data-rw-cancel]')) {
            editing = null;
            render();
        }
    });

    root.addEventListener('submit', async (event) => {
        if (!event.target.matches('[data-rw-form]')) return;
        event.preventDefault();
        const f = event.target;
        try {
            view = await api('rewind.php', {
                method: 'POST',
                body: {
                    id: editing.id,
                    anno: Number(f.anno.value),
                    apre_il: f.apre_il.value,
                    chiude_il: f.chiude_il.value,
                    attiva: f.attiva.checked,
                },
            });
            editing = null;
            render();
            showToast(`Edizione ${view.saved} salvata.`);
        } catch (error) {
            showToast(error.message, true);
            const field = /anno|edizione \d/i.test(error.message) ? f.anno : (/chiusura|due mesi/i.test(error.message) ? f.chiude_il : (/apertura/i.test(error.message) ? f.apre_il : null));
            if (field) field.focus();
        }
    });

    A.registerSection('rewind', load);
})();
