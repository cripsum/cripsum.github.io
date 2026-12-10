/*
 * Pannello admin: GODO! (gruppo «GODO!»).
 *
 * L'interruttore beta / aperto a tutti, i premi in Godos con le regole
 * anti-farm (godo_settings), la musica di ogni stanza del tavolo (Bar, Club,
 * Salotto: file caricati in audio/godo/ con upload_media.php), i numeri di oggi
 * e le stanze aperte, che da qui si possono chiudere. Tutto passa da
 * /api/admin/godo.php.
 */
(() => {
    'use strict';

    const A = window.CripsumAdmin;
    if (!A) return;

    const { api, confirmBox, showToast, emptyState, setLoading } = A;
    const e = A.escapeHtml;
    const $ = (sel, root = document) => root.querySelector(sel);

    const root = $('[data-godo-admin]');
    if (!root) return;

    let view = null;

    const num = (v) => Number(v || 0).toLocaleString('it-IT');
    const ago = (ts) => {
        const s = Math.max(0, Math.floor(Date.now() / 1000) - Number(ts || 0));
        if (s < 60) return 'adesso';
        if (s < 3600) return `${Math.floor(s / 60)} min fa`;
        if (s < 86400) return `${Math.floor(s / 3600)} h fa`;
        return `${Math.floor(s / 86400)} g fa`;
    };
    const STATUS = { lobby: 'in attesa', playing: 'in partita' };
    const VIS = { public: 'pubblica', friends: 'amici', private: 'privata' };

    /** I campi dei premi, nell'ordine del modulo: [chiave, etichetta, unità, spiegazione]. */
    const FIELDS = [
        ['reward_win', 'Vittoria', 'Godos', 'A chi vince la partita (a fine serie, se si gioca al meglio di 3 o ai 500 punti).'],
        ['reward_per_human', 'Bonus per persona', 'Godos', 'Alla vittoria si aggiunge questo per ogni altra persona al tavolo: battere 5 persone vale più che batterne una.'],
        ['reward_play', 'Partita giocata', 'Godos', 'A tutti quelli che hanno giocato davvero, vincitore compreso.'],
        ['daily_cap', 'Tetto al giorno', 'Godos', 'Il massimo che una persona prende da GODO! in un giorno. 0 = niente premi.'],
        ['min_moves', 'Mosse minime', 'mosse', 'Una mano più corta non paga nessuno. Chi ha calato meno di 3 carte o ha lasciato il tavolo non prende niente.'],
    ];

    /** L'esempio sotto il modulo: quanto prende chi vince e chi no a un tavolo da 4. */
    const example = (vals) => {
        const cap = vals.daily_cap;
        const win = Math.min(cap, vals.reward_win + vals.reward_per_human * 3 + vals.reward_play);
        const play = Math.min(cap, vals.reward_play);
        return `A un tavolo da 4 persone chi vince prende <b>${num(win)}</b> Godos, gli altri <b>${num(play)}</b>.`;
    };

    const formValues = () => {
        const out = {};
        FIELDS.forEach(([key]) => { out[key] = Number($(`[name="${key}"]`, root)?.value || 0); });
        return out;
    };

    const render = () => {
        if (!view.ready) {
            root.innerHTML = emptyState('fa-solid fa-database', 'GODO! non è ancora installato', 'Applica la migrazione 2026_12_16_godo_game.sql, poi ricarica questa pagina.');
            return;
        }
        const n = view.numbers;
        const s = view.settings;
        const live = view.rooms.filter((r) => r.status === 'playing').length;

        root.innerHTML = `
            <div class="dz-root gadm">
                <div class="dz-cols">
                    <div class="dz-card">
                        <label class="dz-switch"><input type="checkbox" data-gadm-public${view.public ? ' checked' : ''}><span class="dz-switch-ui" aria-hidden="true"></span>
                            <span><b>GODO! aperto a tutti</b><small>${view.public
                                ? 'Tutti gli utenti vedono la lobby, la scheda in Classifica e le missioni di GODO!.'
                                : 'Beta: per ora lo vedono e ci giocano solo lo staff (admin e owner). Le missioni di GODO! non escono.'}</small></span></label>
                        <p class="gadm-links">
                            <a class="admin-link-btn" href="/it/godo" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Lobby</a>
                            <a class="admin-link-btn" href="/it/classifica?tab=godo" target="_blank" rel="noopener"><i class="fa-solid fa-ranking-star"></i> Classifica</a>
                        </p>
                    </div>
                    <div class="dz-card">
                        <p class="dz-label">Oggi <small>· solo partite con almeno due persone</small></p>
                        <div class="gadm-kpis">
                            <div><strong>${num(n.today_matches)}</strong><span>partite</span></div>
                            <div><strong>${num(n.today_godos)}</strong><span>Godos pagati</span></div>
                            <div><strong>${num(n.capped_today)}</strong><span>persone al tetto</span></div>
                            <div><strong>${num(n.today_practice)}</strong><span>allenamenti coi bot</span></div>
                        </div>
                        <p class="admin-muted gadm-week">Ultimi 7 giorni: ${num(n.week_players)} persone hanno giocato, ${num(n.week_godos)} Godos pagati.</p>
                    </div>
                </div>

                <form class="dz-card gadm-form" data-gadm-form novalidate>
                    <p class="dz-label">Premi in Godos e regole anti-farm</p>
                    <div class="gadm-fields">
                        ${FIELDS.map(([key, label, unit, help]) => `
                            <div class="admin-field">
                                <label for="gadm-${key}">${e(label)} <em>${e(unit)}</em></label>
                                <input type="number" class="admin-input" id="gadm-${key}" name="${key}" inputmode="numeric" step="1"
                                    min="${Number(view.limits[key].min)}" max="${Number(view.limits[key].max)}" value="${Number(s[key])}">
                                <small class="admin-muted">${e(help)}</small>
                            </div>`).join('')}
                    </div>
                    <p class="admin-muted gadm-example" data-gadm-example>${example(s)}</p>
                    <p class="admin-muted">L'allenamento con i soli bot non paga mai. Ogni premio si paga una volta sola e finisce nello storico del portafoglio come «GODO!».</p>
                    <div class="dz-actions"><button type="submit" class="admin-btn admin-btn--primary"><i class="fa-solid fa-floppy-disk"></i> Salva i premi</button></div>
                </form>

                <div class="dz-card">
                    <p class="dz-label">Musica delle stanze <small>· suona in loop al tavolo, sotto il sottofondo; chi gioca la può spegnere</small></p>
                    <div class="gadm-music">
                        ${Object.entries(view.music || {}).map(([room, m]) => `
                            <div class="gadm-music-row" data-gadm-room="${e(room)}">
                                <b>${e(m.label)}</b>
                                ${m.url ? (m.missing
                                    ? `<span class="admin-badge admin-badge--danger">File sparito: caricalo di nuovo</span>`
                                    : `<audio controls preload="none" src="${e(m.url)}"></audio><small class="admin-muted">${e(m.url.split('/').pop())}</small>`)
                                    : '<span class="admin-muted">Nessuna musica: c\'è solo il sottofondo.</span>'}
                                <span class="gadm-music-act">
                                    <label class="admin-btn"><i class="fa-solid fa-upload"></i> ${m.url ? 'Cambia' : 'Carica'}<input type="file" accept=".mp3,.ogg,.m4a,audio/mpeg,audio/ogg,audio/mp4" data-gadm-music-file hidden></label>
                                    ${m.url ? '<button type="button" class="admin-btn" data-gadm-music-off><i class="fa-solid fa-xmark"></i> Togli</button>' : ''}
                                </span>
                            </div>`).join('')}
                    </div>
                    <p class="admin-muted">mp3, ogg o m4a, al massimo 15 MB. Meglio un brano che si ripete bene (inizio e fine che si attaccano).</p>
                </div>

                <div class="dz-card">
                    <p class="dz-label">Stanze aperte <small>· ${num(view.rooms.length)}, ${num(live)} in partita</small></p>
                    ${view.rooms.length ? `<table class="admin-table"><thead><tr><th>Codice</th><th>Stato</th><th>Host</th><th>Al tavolo</th><th>Aperta</th><th></th></tr></thead><tbody>
                        ${view.rooms.map((r) => `<tr>
                            <td data-label="Codice"><b>${e(r.code)}</b> <small class="admin-muted">${VIS[r.visibility] || e(r.visibility)}${r.quick ? ' · Quick Play' : ''}</small></td>
                            <td data-label="Stato">${r.status === 'playing' ? `<span class="admin-badge admin-badge--success">${STATUS.playing}</span>` : STATUS[r.status] || e(r.status)}</td>
                            <td data-label="Host">${e(r.host || '—')}</td>
                            <td data-label="Al tavolo">${num(r.humans)} ${r.humans === 1 ? 'persona' : 'persone'}${r.bots ? ` + ${num(r.bots)} bot` : ''} <small class="admin-muted">su ${num(r.max)}${r.watching ? ` · ${num(r.watching)} guardano` : ''}</small></td>
                            <td data-label="Aperta">${ago(r.since)}</td>
                            <td><button type="button" class="admin-btn" data-gadm-close="${Number(r.id)}" data-code="${e(r.code)}"><i class="fa-solid fa-door-closed"></i> Chiudi</button></td>
                        </tr>`).join('')}
                    </tbody></table>` : '<p class="admin-muted">Nessuna stanza aperta in questo momento.</p>'}
                </div>

                <div class="dz-card">
                    <p class="dz-label">Più vittorie</p>
                    ${view.top.length ? `<ol class="gadm-top">${view.top.map((p) => `<li><img src="${e(p.avatar)}" alt=""><span>${e(p.name)}</span><small class="admin-muted">${num(p.wins)} vittorie su ${num(p.games)}</small></li>`).join('')}</ol>`
                        : '<p class="admin-muted">Ancora nessuna vittoria contro altre persone.</p>'}
                </div>
            </div>`;
    };

    const post = async (body) => {
        view = await api('godo.php', { method: 'POST', body });
        render();
        showToast(view.message);
    };

    const load = async () => {
        setLoading(root);
        try {
            view = await api('godo.php');
            render();
        } catch (error) {
            root.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'GODO! non caricato', error.message);
        }
    };

    root.addEventListener('change', (event) => {
        const input = event.target.closest('[data-gadm-public]');
        if (!input) return;
        const on = input.checked;
        input.checked = !on;
        confirmBox(on ? 'Aprire GODO! a tutti?' : 'Rimettere GODO! in beta?',
            `<p class="admin-muted">${on
                ? 'Da adesso ogni utente vede la lobby, può giocare e vincere Godos. Le missioni di GODO! escono dal giorno dopo.'
                : 'Chi non è staff vede «GODO! arriva presto». Le partite già in corso finiscono normalmente.'}</p>`,
            async () => {
                try { await post({ action: 'switch', on }); } catch (error) { showToast(error.message, true); }
            });
    });

    root.addEventListener('input', (event) => {
        if (!event.target.closest('[data-gadm-form]')) return;
        const box = $('[data-gadm-example]', root);
        if (box) box.innerHTML = example(formValues());
    });

    root.addEventListener('submit', async (event) => {
        if (!event.target.matches('[data-gadm-form]')) return;
        event.preventDefault();
        try {
            await post({ action: 'save', ...formValues() });
        } catch (error) {
            showToast(error.message, true);
        }
    });

    // La musica di una stanza: si carica il file (upload_media.php, cartella «godo»), poi si salva per quella stanza.
    root.addEventListener('change', async (event) => {
        const input = event.target.closest('[data-gadm-music-file]');
        if (!input || !input.files || !input.files[0]) return;
        const room = input.closest('[data-gadm-room]').dataset.gadmRoom;
        const file = input.files[0];
        if (file.size > 15 * 1024 * 1024) {
            showToast('Al massimo 15 MB.', true);
            input.value = '';
            return;
        }
        const fd = new FormData();
        fd.append('file', file);
        fd.append('type', 'audio');
        fd.append('folder', 'godo');
        const label = input.closest('label');
        if (label) label.classList.add('is-loading');
        try {
            const res = await api('upload_media.php', { method: 'POST', body: fd });
            await post({ action: 'music', room, url: res.url });
        } catch (error) {
            showToast(error.message, true);
            if (label) label.classList.remove('is-loading');
        }
    });

    root.addEventListener('click', (event) => {
        const off = event.target.closest('[data-gadm-music-off]');
        if (off) {
            const room = off.closest('[data-gadm-room]').dataset.gadmRoom;
            confirmBox('Togliere la musica?', '<p class="admin-muted">Al tavolo resta solo il sottofondo della stanza. Il file resta sul server.</p>',
                async () => {
                    try { await post({ action: 'music', room, url: '' }); } catch (error) { showToast(error.message, true); }
                });
            return;
        }
        const btn = event.target.closest('[data-gadm-close]');
        if (!btn) return;
        confirmBox(`Chiudere ${btn.dataset.code}?`,
            '<p class="admin-muted">Chi è dentro torna alla lobby. Se c\'è una mano in corso si annulla: niente premi né statistiche.</p>',
            async () => {
                try { await post({ action: 'close', id: Number(btn.dataset.gadmClose) }); } catch (error) { showToast(error.message, true); }
            });
    });

    A.registerSection('godo', load);
})();
