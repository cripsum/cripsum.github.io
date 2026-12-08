/*
 * Pannello admin: Team esports (OHPY, Counter-Strike 2).
 *
 * Due schede: i player (lista con stato, riordino, modifica in una
 * finestra) e il team (testata, colori, social, palmares). Usa gli
 * strumenti dei form dello shop (A.forms, da admin-shop.js: va caricato
 * dopo) e l'API /api/admin/esports.php.
 *
 * I player nascono nascosti: si preparano, si guardano in anteprima dalla
 * loro pagina (lo staff la vede) e poi si mettono in line-up.
 */
(() => {
    'use strict';

    const A = window.CripsumAdmin;
    if (!A || !A.forms) return;

    const { api, confirmBox, showToast, thumb, setLoading, emptyState } = A;
    const { fields, sectionTitle, slugify, bindForm, formModal, moveButtons, grip, bindReorder, tabs, PRESETS, uploadImage } = A.forms;
    const e = A.escapeHtml;
    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

    const EP = 'esports.php';
    const get = (params = {}) => api(`${EP}?${new URLSearchParams(params)}`);
    const post = (action, body = {}) => api(EP, { method: 'POST', body: { action, ...body } });

    const state = { tab: 'divisioni', stato: '', divisionId: '', matchDivId: '' };

    const STATES = [
        ['titolare', 'Titolare', 'in line-up'],
        ['riserva', 'Riserva', 'in panchina'],
        ['staff', 'Staff', 'coach, analisti, manager'],
        ['ex', 'Ex', 'nella sezione degli ex'],
        ['nascosto', 'Nascosto', 'lo vede solo lo staff'],
    ];

    const DIV_STATES = [
        ['attiva', 'Attiva'],
        ['in_arrivo', 'In formazione'],
        ['archiviata', 'Archiviata'],
        ['nascosta', 'Nascosta (solo staff)'],
    ];

    const MATCH_OUTCOMES = [
        ['win', 'Vittoria'],
        ['loss', 'Sconfitta'],
        ['draw', 'Pareggio'],
        ['upcoming', 'In programma'],
    ];

    const TEAM_PRESETS = [
        ['CS2', '#f5a524', '#0a0a0b', '#161617'],
        ['Valorant', '#ff4655', '#0a0a0b', '#161617'],
        ['Marvel Rivals', '#e5a93c', '#0a0a0b', '#161617'],
        ['Fortnite', '#38bdf8', '#0a0a0b', '#161617'],
        ['Rocket League', '#00a8ff', '#0a0a0b', '#161617'],
        ...PRESETS,
    ];

    const divisionOf = (ctx, id) => (ctx.divisions || []).find((d) => Number(d.id) === Number(id)) || null;

    const matches = (...texts) => {
        const q = String(A.getQuery() || '').toLowerCase().trim();
        return !q || texts.some((t) => String(t || '').toLowerCase().includes(q));
    };

    const debounce = (fn, wait = 350) => {
        let timer = null;
        return (...args) => {
            clearTimeout(timer);
            timer = setTimeout(() => fn(...args), wait);
        };
    };

    const seconds = (value) => {
        const total = Math.max(0, Math.floor(Number(value) || 0));
        return `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`;
    };

    /* Fascia del Premier: stessi colori della pagina (esports_premier). */
    const premierColor = (rating) => {
        const tiers = [[30000, '#e4ae39'], [25000, '#eb4b4b'], [20000, '#d32ce6'], [15000, '#8847ff'], [10000, '#4b69ff'], [5000, '#5e98d9']];
        const tier = tiers.find(([min]) => rating >= min);
        return tier ? tier[1] : '#b0c3d9';
    };

    /* Un file di /audio/ con spazi e virgole nel nome, pronto per <audio>. */
    const audioSrc = (value) => {
        const v = String(value || '').trim();
        if (/^https:\/\//i.test(v)) return v;
        if (!v.startsWith('/audio/')) return '';
        try {
            return v.split('/').map((part) => encodeURIComponent(decodeURIComponent(part))).join('/');
        } catch (_) {
            return '';
        }
    };

    /* ── Lista dei player ───────────────────────────────────────────── */

    const playersTable = (box, ctx, reload) => {
        const divisions = ctx.divisions || [];
        if (ctx.divisions_ready && divisions.length && !state.divisionId) {
            state.divisionId = String(divisions[0].id);
        }
        let rows = ctx.players.filter((p) => matches(p.nickname, p.nome_reale, p.slug, p.utente, p.musica_titolo));
        if (ctx.divisions_ready && state.divisionId && state.divisionId !== 'all') {
            rows = rows.filter((p) => String(p.divisione_id || '') === String(state.divisionId));
        }
        if (state.stato) rows = rows.filter((p) => p.stato === state.stato);
        const canSort = !state.stato && !A.getQuery() && (!ctx.divisions_ready || (state.divisionId && state.divisionId !== 'all'));
        const last = rows.length - 1;
        const roleOf = (key) => ctx.roles.find((r) => r.key === key) || { label: key, icon: 'fa-solid fa-user' };
        const stateOptions = (current) => STATES.map(([value, label]) => `<option value="${value}" ${current === value ? 'selected' : ''}>${label}</option>`).join('');
        const divOptions = divisions.length
            ? `<option value="all" ${state.divisionId === 'all' ? 'selected' : ''}>Tutte le divisioni (${ctx.players.length})</option>` +
              divisions.map((d) => {
                  const cnt = ctx.players.filter((p) => Number(p.divisione_id) === Number(d.id)).length;
                  return `<option value="${Number(d.id)}" ${String(state.divisionId) === String(d.id) ? 'selected' : ''}>${e(d.nome)} (${cnt})</option>`;
              }).join('')
            : '';

        box.innerHTML = `
            <div class="shop-admin-bar">
                <div class="admin-toolbar-actions">
                    ${ctx.divisions_ready && divisions.length ? `<select class="admin-input" data-filter-div aria-label="Filtra per divisione">${divOptions}</select>` : ''}
                    <select class="admin-input" data-filter-stato aria-label="Filtra per stato">
                        <option value="">Tutti gli stati</option>
                        ${stateOptions(state.stato)}
                    </select>
                </div>
                <button type="button" class="admin-btn admin-btn--primary" data-new-player><i class="fa-solid fa-plus"></i> Nuovo player</button>
            </div>
            <p class="admin-muted esports-admin-note">Sulla pagina i player stanno in gruppi (line-up, panchina e staff, ex); dentro ogni divisione vale l'ordine di questa lista. Uno stesso player può essere aggiunto in più divisioni con ruoli e statistiche dedicati.</p>
            ${rows.length ? `
            <table class="admin-table">
                <thead><tr><th>Player</th>${state.divisionId === 'all' ? '<th>Divisione</th>' : ''}<th>Ruolo</th><th>Musica e highlights</th><th>Stato</th><th>Azioni</th></tr></thead>
                <tbody>
                    ${rows.map((p, i) => {
                        const role = roleOf(p.ruolo);
                        const div = divisionOf(ctx, p.divisione_id);
                        const pUrl = div ? `/it/ohpy/${div.slug}/${p.slug}` : `/it/ohpy/${p.slug}`;
                        return `
                        <tr ${canSort ? `draggable="true" data-shop-row="${Number(p.id)}"` : ''} class="${p.stato === 'nascosto' ? 'is-off' : ''}">
                            <td data-label="Player"><div class="admin-name-cell">${grip(canSort)}${thumb(p.foto, 'fa-solid fa-user')}<div>
                                <div class="admin-row-title">${e(p.nickname)}${p.nazionalita ? ` <span class="esports-admin-code">${e(p.nazionalita)}</span>` : ''}</div>
                                <div class="admin-row-sub"><a href="${e(pUrl)}" target="_blank" rel="noopener">${e(pUrl)} <i class="fa-solid fa-arrow-up-right-from-square"></i></a></div>
                            </div></div></td>
                            ${state.divisionId === 'all' ? `<td data-label="Divisione"><span class="admin-badge">${e(div ? div.nome : '—')}</span></td>` : ''}
                            <td data-label="Ruolo"><span class="esports-admin-role"><i class="${e(role.icon)}"></i> ${e(p.ruolo_label || role.label)}</span></td>
                            <td data-label="Musica e highlights"><div class="esports-admin-media">${p.musica_audio
                                ? `<span class="admin-badge admin-badge--success"><i class="fa-solid fa-music"></i>${e(p.musica_titolo || 'Sì')}</span>`
                                : ''}${Number(p.clip_count) > 0
                                ? `<span class="admin-badge admin-badge--info"><i class="fa-solid fa-clapperboard"></i>${Number(p.clip_count) === 1 ? '1 highlight' : `${Number(p.clip_count)} highlights`}</span>`
                                : ''}${!p.musica_audio && !(Number(p.clip_count) > 0) ? '<span class="admin-muted">—</span>' : ''}</div></td>
                            <td data-label="Stato">
                                <select class="admin-input shop-admin-state" data-state-player="${Number(p.id)}" aria-label="Stato di ${e(p.nickname)}">${stateOptions(p.stato)}</select>
                            </td>
                            <td data-label="Azioni"><div class="admin-row-actions admin-row-actions--slides">
                                ${canSort ? moveButtons(Number(p.id), i, last, false) : ''}
                                <button class="admin-btn admin-btn--small" data-edit-player="${Number(p.id)}"><i class="fa-solid fa-pen"></i> Modifica</button>
                                <button class="admin-btn admin-btn--small admin-btn--danger" data-delete-player="${Number(p.id)}" title="Elimina" aria-label="Elimina ${e(p.nickname)}"><i class="fa-solid fa-trash"></i></button>
                            </div></td>
                        </tr>`;
                    }).join('')}
                </tbody>
            </table>` : emptyState('fa-solid fa-users', 'Nessun player', ctx.players.length
                ? 'Nessun risultato con questo filtro.'
                : 'Aggiungi il primo con «Nuovo player»: nasce nascosto, lo provi dalla sua pagina e poi lo metti in line-up.')}`;

        const find = (id) => ctx.players.find((p) => Number(p.id) === Number(id));

        $('[data-filter-div]', box)?.addEventListener('change', (event) => {
            state.divisionId = event.target.value;
            playersTable(box, ctx, reload);
        });
        $('[data-filter-stato]', box).addEventListener('change', (event) => {
            state.stato = event.target.value;
            playersTable(box, ctx, reload);
        });
        $('[data-new-player]', box).addEventListener('click', () => playerForm(null, ctx, reload));
        $$('[data-edit-player]', box).forEach((b) => b.addEventListener('click', () => playerForm(find(b.dataset.editPlayer), ctx, reload)));

        $$('[data-state-player]', box).forEach((select) => {
            const previous = select.value;
            select.addEventListener('change', async () => {
                try {
                    const res = await post('set_state', { id: select.dataset.statePlayer, stato: select.value });
                    showToast(res.message);
                    reload();
                } catch (error) {
                    select.value = previous;
                    showToast(error.message, true);
                }
            });
        });

        $$('[data-delete-player]', box).forEach((b) => b.addEventListener('click', () => {
            const p = find(b.dataset.deletePlayer);
            confirmBox('Eliminare il player?', `<p class="admin-muted">«${e(p.nickname)}» sparisce da questa divisione e la sua pagina smette di funzionare. Foto e musica caricate si cancellano, se nessun altro le usa. Se ha solo lasciato il team, mettilo «Ex».</p>`, async () => {
                await post('delete_player', { id: p.id });
                showToast('Player eliminato.');
                reload();
            });
        }));

        if (canSort && rows.length) bindReorder(box, rows.map((p) => Number(p.id)), EP, 'reorder', reload);
    };

    /* ── Form del player ────────────────────────────────────────────── */

    const playerPreview = (form, ctx) => {
        const box = $('[data-player-preview]', form);
        if (!box) return;
        const val = (name) => form.elements[name]?.value?.trim() || '';
        const div = divisionOf(ctx, val('divisione_id'));
        const isCs2 = !div || div.gioco_tipo === 'cs2';
        const role = ctx.roles.find((r) => r.key === val('ruolo'));
        const accent = form.elements.colore_proprio?.checked ? val('colore_accento') : (div?.colore_accento || ctx.team.colore_accento || '#f5a524');
        const photo = A.assetUrl(val('foto'));
        const premier = isCs2 ? (Number(val('premier_rating').replace(/[.,\s']/g, '')) || 0) : 0;
        const rankLabel = !isCs2 ? val('rank_etichetta') : '';
        const rankColor = val('rank_colore') || accent || '#f5a524';
        const nickname = val('nickname') || 'Nickname';

        box.innerHTML = `
            <div class="esports-admin-card" style="--a: ${e(accent || '#f5a524')}">
                ${photo ? `<img src="${e(photo)}" alt="">` : `<span class="esports-admin-card__initial">${e(nickname.charAt(0).toUpperCase())}</span>`}
                <div class="esports-admin-card__top">
                    ${val('nazionalita') ? `<span class="esports-admin-code">${e(val('nazionalita'))}</span>` : ''}
                    ${val('musica_audio') ? '<i class="fa-solid fa-music"></i>' : ''}
                    ${val('clip1_video') || val('clip2_video') ? '<i class="fa-solid fa-clapperboard"></i>' : ''}
                    ${premier ? `<b style="--t: ${premierColor(premier)}">${premier >= 1000 ? `${Math.floor(premier / 1000)}<small>,${String(premier % 1000).padStart(3, '0')}</small>` : premier}</b>` : ''}
                    ${rankLabel ? `<b style="--t: ${e(rankColor)}">${e(rankLabel)}</b>` : ''}
                </div>
                <div class="esports-admin-card__body">
                    <small><i class="${e(role?.icon || 'fa-solid fa-user')}"></i> ${e(val('ruolo_label') || role?.label || '')}</small>
                    <strong>${e(nickname)}</strong>
                    ${val('nome_reale') ? `<span>${e(val('nome_reale'))}</span>` : ''}
                </div>
            </div>
            ${val('stato') === 'nascosto' ? '<small class="shop-admin-help"><i class="fa-solid fa-eye-slash"></i> Nascosto: sulla pagina lo vede solo lo staff.</small>' : ''}`;

        const slugPreview = $('[data-slug-preview]', form);
        if (slugPreview) {
            const pSlug = slugify(val('slug') || val('nickname')).slice(0, 60) || '...';
            slugPreview.textContent = div ? `${div.slug}/${pSlug}` : pSlug;
        }
    };

    const musicFields = (values) => `
        <div class="admin-field admin-field--full esports-admin-kit" data-kit-search>
            <label for="esKitQuery">Cerca il music kit</label>
            <div class="esports-admin-kit__box">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search" id="esKitQuery" placeholder="es. Daniel Sadowski, Crimson Assault" autocomplete="off" data-kit-query>
            </div>
            <div class="esports-admin-kit__results" data-kit-results hidden></div>
            <small class="shop-admin-help">Dal catalogo pubblico dei kit di CS2: compila titolo, artista e copertina. Il file audio lo carichi tu qui sotto.</small>
        </div>
        ${fields([
            { name: 'musica_titolo', label: 'Titolo del brano', max: 120, placeholder: 'es. Crimson Assault' },
            { name: 'musica_artista', label: 'Artista', max: 120, placeholder: 'es. Daniel Sadowski' },
            { name: 'musica_cover', label: 'Copertina del kit', type: 'image', full: true },
        ], values)}
        <div class="admin-field admin-field--full" data-audio-field>
            <label for="esAudio">File audio</label>
            <div class="admin-input-group">
                <input type="text" id="esAudio" name="musica_audio" value="${e(values.musica_audio || '')}" placeholder="/audio/esports/brano.mp3 oppure https://..." data-audio-input>
                <label class="admin-btn shop-admin-upload"><i class="fa-solid fa-upload"></i> Carica<input type="file" accept="audio/mpeg,audio/ogg,audio/mp4,audio/aac,audio/wav,.mp3,.ogg,.m4a,.aac,.wav" data-upload-audio hidden></label>
            </div>
            <audio class="esports-admin-audio" controls preload="none" data-audio-preview hidden></audio>
            <small class="shop-admin-help">mp3, ogg, m4a, aac o wav, fino a 35 MB. Un brano sostituito si cancella dal sito quando salvi.</small>
        </div>
        <div class="admin-field">
            <label for="esStart">Parti da (secondi) <span class="shop-admin-help" data-start-label>${seconds(values.musica_inizio)}</span></label>
            <div class="admin-input-group">
                <input type="number" id="esStart" name="musica_inizio" min="0" max="3600" step="1" inputmode="numeric" value="${Number(values.musica_inizio || 0)}">
                <button type="button" class="admin-btn" data-audio-here title="Usa il punto a cui è arrivata l'anteprima"><i class="fa-solid fa-location-crosshairs"></i> Parti da qui</button>
            </div>
            <small class="shop-admin-help">Per far partire la musica dal drop: ascolta l'anteprima, fermala nel punto giusto e premi «Parti da qui».</small>
        </div>
        <div class="admin-field">
            <label for="esVolume">Volume di partenza: <output data-volume-out>${Number(values.musica_volume ?? 60)}</output>%</label>
            <input type="range" id="esVolume" name="musica_volume" min="0" max="100" step="1" value="${Number(values.musica_volume ?? 60)}" class="esports-admin-range">
            <small class="shop-admin-help">Chi ascolta può cambiarlo dalla pagina del player.</small>
        </div>`;

    let kitCatalog = null;

    const loadKits = () => {
        if (!kitCatalog) {
            kitCatalog = get({ action: 'music_kits' }).then((res) => res.kits || []).catch((error) => {
                kitCatalog = null;
                throw error;
            });
        }
        return kitCatalog;
    };

    const normalize = (value) => String(value || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

    const bindKitSearch = (form) => {
        const wrap = $('[data-kit-search]', form);
        if (!wrap) return;
        const input = $('[data-kit-query]', wrap);
        const results = $('[data-kit-results]', wrap);
        let kits = [];

        const render = () => {
            const words = normalize(input.value).trim().split(/\s+/).filter(Boolean);
            if (!words.length) {
                results.hidden = true;
                results.innerHTML = '';
                return;
            }
            const found = kits.filter((kit) => {
                const hay = normalize(`${kit.artist} ${kit.title}`);
                return words.every((word) => hay.includes(word));
            }).slice(0, 12);

            results.hidden = false;
            results.innerHTML = found.length
                ? found.map((kit) => `
                    <button type="button" class="esports-admin-kit__item" data-kit="${e(kit.id)}" style="--c: ${e(kit.color || '#4b69ff')}">
                        ${kit.image ? `<img src="${e(kit.image)}" alt="" loading="lazy">` : '<i class="fa-solid fa-compact-disc"></i>'}
                        <span><strong>${e(kit.title)}</strong><small>${e(kit.artist)}</small></span>
                    </button>`).join('')
                : '<p class="admin-muted">Nessun kit con questo nome.</p>';
        };

        const ensureKits = async () => {
            if (kits.length) return true;
            results.hidden = false;
            results.innerHTML = '<p class="admin-muted">Carico il catalogo dei kit...</p>';
            try {
                kits = await loadKits();
                return true;
            } catch (error) {
                results.innerHTML = `<p class="admin-danger-text">${e(error.message)}</p>`;
                return false;
            }
        };

        input.addEventListener('focus', async () => {
            if (await ensureKits()) render();
        });
        input.addEventListener('input', async () => {
            if (await ensureKits()) render();
        });
        input.addEventListener('keydown', (event) => {
            // Invio non deve salvare il form, Esc chiude i risultati e non la finestra.
            if (event.key === 'Enter') event.preventDefault();
            if (event.key === 'Escape' && !results.hidden) {
                event.stopPropagation();
                results.hidden = true;
            }
        });

        results.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-kit]');
            if (!button) return;
            const kit = kits.find((k) => k.id === button.dataset.kit);
            if (!kit) return;

            form.elements.musica_titolo.value = kit.title;
            form.elements.musica_artista.value = kit.artist;
            input.value = kit.artist ? `${kit.artist}, ${kit.title}` : kit.title;
            results.hidden = true;
            form.dispatchEvent(new Event('input'));

            if (!kit.image) {
                showToast('Kit scelto: ora carica il file audio.');
                return;
            }

            try {
                showToast('Copio la copertina del kit...');
                const res = await post('import_cover', { image: kit.image, kit: kit.id });
                const cover = form.elements.musica_cover;
                cover.value = res.url;
                A.trackUpload?.(res.url);
                cover.dispatchEvent(new Event('input', { bubbles: true }));
                showToast('Kit scelto: ora carica il file audio.');
            } catch (error) {
                showToast(error.message, true);
            }
        });
    };

    const bindMusic = (form) => {
        const input = $('[data-audio-input]', form);
        const upload = $('[data-upload-audio]', form);
        const preview = $('[data-audio-preview]', form);
        const start = form.elements.musica_inizio;
        const volume = form.elements.musica_volume;
        const volumeOut = $('[data-volume-out]', form);
        const startLabel = $('[data-start-label]', form);
        const here = $('[data-audio-here]', form);
        if (!input || !preview) return;

        const setPreview = () => {
            const src = audioSrc(input.value);
            preview.hidden = !src;
            if (!src) {
                if (preview.getAttribute('src')) {
                    preview.pause();
                    preview.removeAttribute('src');
                    preview.dataset.src = '';
                }
                return;
            }
            if (preview.dataset.src === src) return;
            preview.dataset.src = src;
            preview.src = src;
        };

        const showStart = () => {
            if (startLabel) startLabel.textContent = seconds(start.value);
        };

        preview.addEventListener('loadedmetadata', () => {
            const s = Number(start.value) || 0;
            if (s > 0 && s < preview.duration) preview.currentTime = s;
        });

        preview.addEventListener('error', () => {
            if (preview.getAttribute('src')) showToast('Anteprima: il file audio non si apre.', true);
        });

        input.addEventListener('change', setPreview);
        input.addEventListener('input', debounce(setPreview));

        volume.addEventListener('input', () => {
            volumeOut.textContent = volume.value;
            preview.volume = Number(volume.value) / 100;
        });

        start.addEventListener('input', showStart);
        start.addEventListener('change', () => {
            const s = Number(start.value) || 0;
            if (preview.readyState > 0 && s < preview.duration) preview.currentTime = s;
        });

        here.addEventListener('click', () => {
            if (!preview.getAttribute('src') || preview.readyState === 0) {
                showToast('Fai partire l\'anteprima e fermala nel punto giusto.', true);
                return;
            }
            start.value = String(Math.floor(preview.currentTime));
            showStart();
            showToast(`La musica partirà da ${seconds(start.value)}.`);
        });

        upload.addEventListener('change', async () => {
            const file = upload.files?.[0];
            if (!file) return;
            const fd = new FormData();
            fd.append('file', file);
            fd.append('type', 'audio');
            fd.append('folder', 'esports');
            try {
                showToast('Caricamento audio...');
                const res = await api('upload_media.php', { method: 'POST', body: fd });
                input.value = res.url;
                A.trackUpload?.(res.url);
                setPreview();
                form.dispatchEvent(new Event('input'));
                showToast('Audio caricato: scegli da dove farlo partire.');
            } catch (error) {
                showToast(error.message, true);
            } finally {
                upload.value = '';
            }
        });

        // Chiusa la finestra, l'anteprima non deve continuare a suonare.
        $('#adminModal')?.addEventListener('hidden.bs.modal', () => preview.pause(), { once: true });

        preview.volume = Number(volume.value) / 100;
        setPreview();
    };

    /* ── Clip in game (al massimo 2 per player) ─────────────────────── */

    /*
     * Due spazi fissi, "Clip 1" e "Clip 2", come il campo video degli Edit:
     * il video si carica in vid/esports/ con la barra di avanzamento,
     * proporzioni e fotogramma si leggono dal file locale senza aspettare il
     * caricamento, e un fotogramma diventa la copertina. I valori stanno in
     * campi nascosti clipN_*, che il server trasforma nel JSON della colonna.
     */
    const CLIP_KEYS = ['video', 'copertina', 'titolo', 'titolo_en', 'larghezza', 'altezza'];
    const CLIP_EMPTY_INFO = 'MP4 o WebM, fino a 100 MB. Meglio H.264: lo leggono tutti i browser.';

    const fmtSize = (bytes) => (bytes > 1048576 ? `${(bytes / 1048576).toFixed(1).replace('.', ',')} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);

    const clipSlot = (i, values) => {
        const v = (key) => values[`clip${i}_${key}`] ?? '';
        const has = Boolean(v('video'));
        return `
            <div class="admin-field admin-field--full esports-admin-clip" data-clip-slot="${i}">
                <div class="esports-admin-clip__head">
                    <strong><i class="fa-solid fa-clapperboard"></i> Highlight ${i}</strong>
                    <button type="button" class="admin-btn admin-btn--small admin-btn--danger" data-clip-remove ${has ? '' : 'hidden'}><i class="fa-solid fa-trash"></i> Togli</button>
                </div>
                <input type="hidden" name="clip${i}_video" value="${e(v('video'))}">
                <input type="hidden" name="clip${i}_larghezza" value="${e(v('larghezza'))}">
                <input type="hidden" name="clip${i}_altezza" value="${e(v('altezza'))}">
                <div class="pages-admin-vfile">
                    <i class="fa-solid fa-file-video"></i>
                    <div>
                        <strong data-clip-name></strong>
                        <small data-clip-info></small>
                        <span class="pages-admin-progress" data-clip-progress hidden><i></i></span>
                    </div>
                    <label class="admin-btn admin-btn--small"><i class="fa-solid fa-upload"></i> <span data-clip-choose></span><input type="file" accept="video/mp4,video/webm,video/quicktime,.mp4,.webm,.mov,.m4v" data-clip-file hidden></label>
                </div>
                <div class="pages-admin-frame esports-admin-clip__frame" data-clip-frame hidden>
                    <canvas data-clip-canvas width="160" height="90" aria-hidden="true"></canvas>
                    <div>
                        <small class="shop-admin-help" data-clip-time>Scegli il fotogramma per la copertina</small>
                        <input type="range" class="esports-admin-range" min="0" max="1" step="0.05" value="0" data-clip-range aria-label="Fotogramma della copertina dell'highlight ${i}">
                        <button type="button" class="admin-btn admin-btn--small" data-clip-use><i class="fa-solid fa-image"></i> Usa questo fotogramma</button>
                    </div>
                </div>
                <div class="admin-form-grid esports-admin-clip__fields">
                    ${fields([
                        { name: `clip${i}_copertina`, label: 'Copertina', type: 'image', full: true, help: 'Si vede prima di far partire il video. Caricando il video se ne prende una da sola: la cambi col cursore qui sopra o caricandone un\'altra.' },
                        { name: `clip${i}_titolo`, label: 'Titolo (IT)', max: 80, placeholder: 'es. Ace con la Deagle su Mirage' },
                        { name: `clip${i}_titolo_en`, label: 'Titolo (EN)', max: 80, placeholder: 'vuoto = usa l\'italiano' },
                    ], values)}
                </div>
            </div>`;
    };

    const clipsSection = (values, ctx) => (ctx.clips_ready
        ? [
            sectionTitle('Highlights', 'Le sue clip in game, al massimo 2. Stanno in fondo alla sua pagina, nel player del sito, con copertina e titolo; mentre ne va una la musica si ferma.'),
            clipSlot(1, values),
            clipSlot(2, values),
            '<div class="admin-field--full esports-admin-clip__tools"><button type="button" class="admin-btn admin-btn--small" data-clip-swap><i class="fa-solid fa-right-left"></i> Scambia l\'ordine</button></div>',
        ]
        : [
            sectionTitle('Highlights'),
            '<p class="shop-admin-note admin-field--full"><i class="fa-solid fa-circle-info"></i> Applica migrations/2026_09_28_esports_clip.sql per caricare gli highlights dei player.</p>',
        ]);

    const bindClips = (form) => {
        const slots = $$('[data-clip-slot]', form);
        if (!slots.length) return;
        const views = new Map();

        slots.forEach((slot) => {
            const i = slot.dataset.clipSlot;
            const input = (key) => form.elements[`clip${i}_${key}`];
            const name = $('[data-clip-name]', slot);
            const info = $('[data-clip-info]', slot);
            const progress = $('[data-clip-progress]', slot);
            const choose = $('[data-clip-choose]', slot);
            const remove = $('[data-clip-remove]', slot);
            const frame = $('[data-clip-frame]', slot);
            const canvas = $('[data-clip-canvas]', slot);
            const range = $('[data-clip-range]', slot);
            const timeLabel = $('[data-clip-time]', slot);
            let probe = null;
            let autoCover = false;

            const setCover = (url) => {
                const cover = input('copertina');
                cover.value = url;
                cover.dispatchEvent(new Event('input', { bubbles: true }));
            };

            const draw = () => {
                if (!probe || !probe.videoWidth) return;
                canvas.width = probe.videoWidth;
                canvas.height = probe.videoHeight;
                canvas.getContext('2d').drawImage(probe, 0, 0, canvas.width, canvas.height);
                timeLabel.textContent = `Fotogramma a ${seconds(probe.currentTime)}`;
            };

            const useFrame = async (silent = false) => {
                if (!probe || !probe.videoWidth) return;
                const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.86));
                if (!blob) return;
                try {
                    if (!silent) showToast('Caricamento copertina...');
                    setCover(await uploadImage(new File([blob], `clip-${i}.jpg`, { type: 'image/jpeg' }), 'esports'));
                    if (!silent) showToast('Copertina aggiornata.');
                } catch (error) {
                    showToast(error.message, true);
                }
            };

            const dropProbe = () => {
                if (!probe) return;
                probe.removeAttribute('src');
                probe.load();
                probe = null;
            };

            // fresh: file appena scelto (si legge dal computer, tutto subito,
            // e se manca la copertina se ne prende una da sola). Altrimenti il
            // video sul sito: solo quello che serve per il fotogramma.
            const loadProbe = (src, fresh = false) => {
                dropProbe();
                const video = document.createElement('video');
                probe = video;
                video.muted = true;
                video.playsInline = true;
                video.crossOrigin = 'anonymous';
                video.preload = fresh ? 'auto' : 'metadata';
                autoCover = fresh && !input('copertina').value.trim();
                video.addEventListener('loadedmetadata', () => {
                    if (probe !== video) return;
                    input('larghezza').value = video.videoWidth || '';
                    input('altezza').value = video.videoHeight || '';
                    // Il video sul sito dice le sue misure vere: quelle salvate possono essere vecchie.
                    if (!fresh && video.videoWidth) {
                        info.textContent = `Già sul sito · ${seconds(video.duration)} · ${video.videoWidth}×${video.videoHeight}`;
                    }
                    range.max = String(Math.max(0.1, video.duration || 0));
                    // Un terzo dentro la clip: di solito c'e' gia' l'azione.
                    range.value = String((video.duration || 0) / 3);
                    video.currentTime = Number(range.value);
                    frame.hidden = false;
                });
                video.addEventListener('seeked', () => {
                    if (probe !== video) return;
                    draw();
                    if (autoCover) {
                        autoCover = false;
                        useFrame(true);
                    }
                });
                video.addEventListener('error', () => {
                    if (probe === video && fresh) info.textContent = 'Il browser non riesce a leggere questo video: prova un MP4 (H.264).';
                });
                video.src = src;
            };

            // La vista dello spazio dai valori dei campi (all'apertura e dopo "Scambia").
            const refresh = () => {
                const video = input('video').value;
                const width = input('larghezza').value;
                name.textContent = video ? String(video).split('/').pop() : 'Nessun video';
                info.textContent = video ? `Già sul sito${width ? ` · ${width}×${input('altezza').value}` : ''}` : CLIP_EMPTY_INFO;
                choose.textContent = video ? 'Sostituisci' : 'Scegli il video';
                remove.hidden = !video;
                frame.hidden = true;
                if (video) loadProbe(video);
                else dropProbe();
            };

            range.addEventListener('input', () => {
                if (probe) probe.currentTime = Number(range.value);
            });
            $('[data-clip-use]', slot).addEventListener('click', () => useFrame(false));

            $('[data-clip-file]', slot).addEventListener('change', async (event) => {
                const file = event.target.files?.[0];
                event.target.value = '';
                if (!file) return;
                name.textContent = file.name;
                info.textContent = `${fmtSize(file.size)} · caricamento...`;
                progress.hidden = false;
                progress.firstElementChild.style.width = '0%';
                loadProbe(URL.createObjectURL(file), true);
                try {
                    const url = await A.uploadVideo(file, 'esports', (p) => {
                        progress.firstElementChild.style.width = `${Math.round(p * 100)}%`;
                    });
                    input('video').value = url;
                    const width = input('larghezza').value;
                    info.textContent = `${fmtSize(file.size)} · caricato${probe?.duration ? ` · ${seconds(probe.duration)}` : ''}${width ? ` · ${width}×${input('altezza').value}` : ''}`;
                    choose.textContent = 'Sostituisci';
                    remove.hidden = false;
                    form.dispatchEvent(new Event('input'));
                } catch (error) {
                    info.textContent = error.message;
                    showToast(error.message, true);
                } finally {
                    progress.hidden = true;
                }
            });

            // Togli: conferma sullo stesso tasto (dentro una finestra non se
            // ne apre un'altra). Il video si cancella dal sito quando salvi.
            remove.addEventListener('click', () => {
                if (remove.dataset.armed !== '1') {
                    remove.dataset.armed = '1';
                    remove.innerHTML = '<i class="fa-solid fa-triangle-exclamation"></i> Sicuro?';
                    setTimeout(() => {
                        remove.dataset.armed = '';
                        remove.innerHTML = '<i class="fa-solid fa-trash"></i> Togli';
                    }, 3000);
                    return;
                }
                remove.dataset.armed = '';
                remove.innerHTML = '<i class="fa-solid fa-trash"></i> Togli';
                CLIP_KEYS.forEach((key) => { input(key).value = ''; });
                input('copertina').dispatchEvent(new Event('input', { bubbles: true }));
                refresh();
                form.dispatchEvent(new Event('input'));
            });

            views.set(i, { refresh, drop: dropProbe });
            refresh();
        });

        $('[data-clip-swap]', form)?.addEventListener('click', () => {
            CLIP_KEYS.forEach((key) => {
                const a = form.elements[`clip1_${key}`];
                const b = form.elements[`clip2_${key}`];
                [a.value, b.value] = [b.value, a.value];
            });
            ['1', '2'].forEach((i) => {
                form.elements[`clip${i}_copertina`].dispatchEvent(new Event('input', { bubbles: true }));
                views.get(i)?.refresh();
            });
            form.dispatchEvent(new Event('input'));
            showToast('Ordine degli highlights scambiato.');
        });

        // Chiusa la finestra, i video letti per il fotogramma non restano a scaricare.
        $('#adminModal')?.addEventListener('hidden.bs.modal', () => {
            views.forEach((view) => view.drop());
        }, { once: true });
    };

    const playerForm = (item, ctx, reload) => {
        const divisions = ctx.divisions || [];
        const defaultDivId = item?.divisione_id || (state.divisionId && state.divisionId !== 'all' ? Number(state.divisionId) : (divisions[0]?.id || 0));
        const initDiv = divisionOf(ctx, defaultDivId);
        const values = item
            ? {
                ...item,
                divisione_id: String(item.divisione_id || defaultDivId || ''),
                statistiche: item.statistiche_testo || '',
                colore_accento: item.colore_accento || initDiv?.colore_accento || ctx.team.colore_accento || '#f5a524',
                rank_colore: item.rank_colore || initDiv?.colore_accento || '#f5a524',
            }
            : {
                divisione_id: String(defaultDivId || ''),
                stato: 'nascosto',
                ruolo: 'rifler',
                musica_volume: 60,
                musica_inizio: 0,
                colore_accento: initDiv?.colore_accento || ctx.team.colore_accento || '#f5a524',
                rank_colore: initDiv?.colore_accento || '#f5a524',
            };

        const countries = [['', '— nessuna —'], ...ctx.countries.map(([code, name]) => [code, `${name} (${code})`])];
        if (values.nazionalita && !ctx.countries.some(([code]) => code === values.nazionalita)) {
            countries.push([values.nazionalita, values.nazionalita]);
        }

        const divSelect = ctx.divisions_ready && divisions.length
            ? [{ name: 'divisione_id', label: 'Divisione / Gioco', type: 'select', options: divisions.map((d) => [String(d.id), d.nome]) }]
            : [];

        const html = `
            <div class="admin-field--full shop-admin-split">
                <div class="admin-form-grid">
                    ${fields([
                        sectionTitle('Chi è'),
                        ...divSelect,
                        { name: 'nickname', label: 'Nickname', required: true, max: 40, placeholder: 'es. cripsum' },
                        { name: 'nome_reale', label: 'Nome reale', max: 80, placeholder: 'facoltativo' },
                        { name: 'ruolo', label: 'Ruolo', type: 'select', options: ctx.roles.map((r) => [r.key, r.label]) },
                        { name: 'stato', label: 'Stato', type: 'select', options: STATES.map(([value, label, hint]) => [value, `${label}: ${hint}`]) },
                        { name: 'ruolo_label', label: 'Ruolo personalizzato (IT)', max: 60, placeholder: 'vuoto = quello scelto sopra', help: 'es. «Entry fragger e meme lord».' },
                        { name: 'ruolo_label_en', label: 'Ruolo personalizzato (EN)', max: 60, placeholder: 'vuoto = usa l\'italiano' },
                        { name: 'nazionalita', label: 'Nazionalità', type: 'select', options: countries },
                        { name: 'slug', label: 'Indirizzo', max: 60, placeholder: 'vuoto = dal nickname', help: 'La pagina sarà <code>/it/ohpy/<b data-slug-preview>...</b></code>' },
                    ], values)}
                </div>
                <div class="shop-admin-preview-wrap"><span class="shop-admin-help">Anteprima della card</span><div data-player-preview></div></div>
            </div>
            ${fields([
                sectionTitle('Aspetto', 'Foto verticale (3:4). Un PNG scontornato su sfondo trasparente rende benissimo: nella sua pagina ha dietro il nickname gigante.'),
                { name: 'foto', label: 'Foto', type: 'image', help: 'Vuota = la foto profilo del suo account Cripsum, se è collegato.' },
                { name: 'sfondo', label: 'Sfondo della pagina', type: 'image', help: 'Facoltativo: riempie la testata della sua pagina, dietro la foto.' },
                { name: 'colore_proprio', label: 'Un colore suo, diverso da quello della divisione', type: 'checkbox', checked: false },
                `<div data-color-field class="admin-field--full esports-admin-color">${fields([{ name: 'colore_accento', label: 'Colore del player', type: 'color', value: '#f5a524' }], values)}</div>`,

                sectionTitle('Testi'),
                { name: 'frase', label: 'Frase (IT)', max: 200, placeholder: 'La sua frase tipica, sotto il nickname' },
                { name: 'frase_en', label: 'Frase (EN)', max: 200, placeholder: 'vuoto = usa l\'italiano' },
                { name: 'bio', label: 'Bio (IT)', type: 'textarea', max: 3000, rows: 4 },
                { name: 'bio_en', label: 'Bio (EN)', type: 'textarea', max: 3000, rows: 4, placeholder: 'vuoto = usa l\'italiano' },

                sectionTitle('Rank e Statistiche', 'Tutto facoltativo: quello che resta vuoto non compare.'),
                `<div data-cs2-ranks class="admin-field--full admin-form-grid">${fields([
                    { name: 'premier_rating', label: 'Premier rating (CS2)', inputmode: 'numeric', placeholder: 'es. 18452', help: 'Il colore della fascia si mette da solo.' },
                    { name: 'faceit_livello', label: 'Livello FACEIT', type: 'select', options: [['', 'Dall\'ELO (o nessuno)'], ...Array.from({ length: 10 }, (_, i) => [String(i + 1), `Livello ${i + 1}`])] },
                    { name: 'faceit_elo', label: 'ELO FACEIT', inputmode: 'numeric', placeholder: 'es. 2150', help: 'Con l\'ELO il livello si calcola da solo.' },
                ], values)}</div>`,
                ...(ctx.rank_cols_ready ? [`<div data-custom-ranks class="admin-field--full admin-form-grid">${fields([
                    { name: 'rank_etichetta', label: 'Rank (es. Immortal 3, Grand Champion II, Unreal)', max: 48, placeholder: 'es. Immortal 3' },
                    { name: 'rank_valore', label: 'Punti / Dettaglio rank (facoltativo)', max: 48, placeholder: 'es. 240 RR / 1620 MMR' },
                    { name: 'rank_colore', label: 'Colore fascia rank', type: 'color', value: values.rank_colore || '#f5a524' },
                ], values)}</div>`] : []),
                { name: 'statistiche', label: 'Altre statistiche', type: 'textarea', rows: 5, full: true, placeholder: 'K/D: 1.24\nADR: 86.3\nHS%: 54%\nWin rate: 58%', help: 'Una per riga, «Etichetta: valore». Le prime 4 diventano i numeri grandi; i valori in % prendono una barra.' },

                sectionTitle('Setup'),
                { name: 'crosshair', label: 'Codice mirino', max: 64, full: true, placeholder: 'CSGO-xxxxx-xxxxx-xxxxx-xxxxx-xxxxx (oppure codice Valorant)', help: 'Facoltativo: sulla pagina del player compare il tasto per copiarlo.' },
                { name: 'setup_it', label: 'Setup (IT)', type: 'textarea', rows: 4, placeholder: 'Sensibilità: 1.2\nDPI: 800\nMouse: Logitech G Pro', help: 'Una riga per voce, «Etichetta: valore».' },
                { name: 'setup_en', label: 'Setup (EN)', type: 'textarea', rows: 4, placeholder: 'vuoto = usa l\'italiano' },

                sectionTitle('Curiosità', '«Etichetta: valore» diventa una scheda, «- frase» un punto dell\'elenco.'),
                { name: 'curiosita_it', label: 'Curiosità (IT)', type: 'textarea', rows: 5, placeholder: 'Mappa preferita: Mirage\n- Ha comprato una Zeus al pistol round' },
                { name: 'curiosita_en', label: 'Curiosità (EN)', type: 'textarea', rows: 5, placeholder: 'vuoto = usa l\'italiano' },

                sectionTitle('Social e profilo'),
                { name: 'utente', label: 'Profilo Cripsum (username)', max: 21, placeholder: 'es. cripsum', help: 'Aggiunge il link al profilo sul sito e collega automaticamente le sue altre divisioni OHPY.' },
                ...ctx.player_socials.map((s) => ({ name: `social_${s.key}`, label: s.label, max: 255, placeholder: 'https://...' })),

                sectionTitle('Musica', 'Parte da sola quando si apre la sua pagina. Carica l\'mp3 o incolla un link https.'),
                musicFields(values),

                ...clipsSection(values, ctx),
            ], values)}`;

        const subtitleUrl = initDiv && item ? `/it/ohpy/${initDiv.slug}/${item.slug}` : (item ? `/it/ohpy/${item.slug}` : 'Nasce nascosto: lo provi dalla sua pagina e poi lo metti in line-up');

        formModal({
            title: item ? `Player ${item.nickname}` : 'Nuovo player',
            subtitle: subtitleUrl,
            html,
            endpoint: EP,
            action: 'save_player',
            extra: { id: item?.id || 0 },
            after: reload,
            onReady: (form) => {
                const own = form.elements.colore_proprio;
                const colorField = $('[data-color-field]', form);
                const cs2Box = $('[data-cs2-ranks]', form);
                const customBox = $('[data-custom-ranks]', form);
                const kitWrap = $('[data-kit-search]', form);

                const syncColor = () => {
                    if (colorField) colorField.hidden = !own.checked;
                };
                const syncGame = () => {
                    const div = divisionOf(ctx, form.elements.divisione_id?.value);
                    const isCs2 = !div || div.gioco_tipo === 'cs2';
                    if (cs2Box) cs2Box.hidden = !isCs2;
                    if (customBox) customBox.hidden = isCs2;
                    if (kitWrap) kitWrap.hidden = !isCs2;
                };
                own?.addEventListener('change', syncColor);
                form.elements.divisione_id?.addEventListener('change', () => {
                    syncGame();
                    playerPreview(form, ctx);
                });
                syncColor();
                syncGame();

                bindForm(form, () => playerPreview(form, ctx), 'esports');
                bindKitSearch(form);
                bindMusic(form);
                bindClips(form);
            },
        });
    };

    /* ── Divisioni / Giochi ─────────────────────────────────────────── */

    const divisionForm = (item, presetKey, ctx, reload) => {
        const presets = ctx.game_presets || {};
        const p = presetKey && presets[presetKey] ? presets[presetKey] : null;
        const values = item
            ? { ...item, palmares: item.palmares_testo || '' }
            : {
                gioco_tipo: presetKey || 'custom',
                nome: p && presetKey !== 'custom' ? p.label : '',
                nome_corto: p ? p.short : '',
                slug: p ? p.slug : '',
                icona: p ? p.icon : 'fa-solid fa-gamepad',
                stato: 'attiva',
                colore_accento: p ? p.accent : '#f5a524',
                colore_sfondo: '#0a0a0b',
                colore_sfondo_2: '#161617',
                mostra_ex: 1,
                palmares: '',
            };

        const presetOptions = Object.entries(presets).map(([k, v]) => [k, v.label]);
        const html = fields([
            sectionTitle('Gioco e identità', 'Ogni divisione ha la sua pagina dedicata /it/ohpy/{slug} e il proprio roster.'),
            { name: 'gioco_tipo', label: 'Preset gioco', type: 'select', options: presetOptions, help: 'Adatta ruoli e campi rank dei player (CS2 usa Premier/FACEIT; gli altri il rank personalizzato).' },
            { name: 'stato', label: 'Stato', type: 'select', options: DIV_STATES },
            { name: 'nome', label: 'Nome del gioco', required: true, max: 80, placeholder: 'es. Valorant, Marvel Rivals, Fortnite' },
            { name: 'nome_corto', label: 'Sigla breve', max: 20, placeholder: 'es. VAL, MR, FN, RL' },
            { name: 'slug', label: 'Indirizzo', max: 40, placeholder: 'vuoto = dal nome', help: 'La pagina sarà <code>/it/ohpy/<b data-div-slug>...</b></code>' },
            { name: 'icona', label: 'Icona FontAwesome', max: 60, placeholder: 'fa-solid fa-gamepad' },

            sectionTitle('Testi'),
            { name: 'frase', label: 'Frase breve (IT)', max: 200, placeholder: 'Sottotitolo visibile anche nella card in Homepage' },
            { name: 'frase_en', label: 'Frase breve (EN)', max: 200, placeholder: 'vuoto = usa l\'italiano' },
            { name: 'descrizione', label: 'Descrizione (IT)', type: 'textarea', max: 3000, rows: 3 },
            { name: 'descrizione_en', label: 'Descrizione (EN)', type: 'textarea', max: 3000, rows: 3, placeholder: 'vuoto = usa l\'italiano' },

            sectionTitle('Immagini e colore'),
            { name: 'logo_gioco', label: 'Logo del gioco (facoltativo)', type: 'image' },
            { name: 'copertina', label: 'Copertina divisione', type: 'image', help: 'Usata sia nella card in Homepage che nella testata della divisione.' },
            { name: 'colore_accento', label: 'Colore accento', type: 'color', value: values.colore_accento || '#f5a524' },
            { name: 'colore_sfondo', label: 'Sfondo 1', type: 'color', value: '#0a0a0b' },
            { name: 'colore_sfondo_2', label: 'Sfondo 2', type: 'color', value: '#161617' },

            sectionTitle('Palmarès della divisione', 'Un risultato per riga: «data | torneo | piazzamento | link». Compare anche nel palmarès globale.'),
            { name: 'palmares', label: 'Risultati', type: 'textarea', rows: 5, full: true, placeholder: '2026-10-12 | Cripsum Cup | 1° | https://...' },
            { name: 'mostra_ex', label: 'Mostra la sezione degli ex player in questa divisione', type: 'checkbox' },
        ], values);

        formModal({
            title: item ? `Divisione ${item.nome}` : (p && presetKey !== 'custom' ? `Nuova divisione · ${p.label}` : 'Nuova divisione'),
            subtitle: item ? `/it/ohpy/${item.slug}` : 'Apparirà nella homepage /it/ohpy',
            html,
            endpoint: EP,
            action: 'save_division',
            extra: { id: item?.id || 0 },
            after: reload,
            onReady: (form) => {
                const syncSlug = () => {
                    const out = $('[data-div-slug]', form);
                    if (out) out.textContent = slugify(form.elements.slug?.value || form.elements.nome?.value).slice(0, 40) || '...';
                };
                form.elements.gioco_tipo?.addEventListener('change', () => {
                    const pr = presets[form.elements.gioco_tipo.value];
                    if (!pr || item) return;
                    if (!form.elements.nome.value && pr.slug) form.elements.nome.value = pr.label;
                    form.elements.nome_corto.value = pr.short;
                    form.elements.icona.value = pr.icon;
                    if (form.elements.colore_accento) form.elements.colore_accento.value = pr.accent;
                    syncSlug();
                });
                bindForm(form, syncSlug, 'esports');
                syncSlug();
            },
        });
    };

    const divisionsTable = (box, ctx, reload) => {
        if (!ctx.divisions_ready) {
            box.innerHTML = emptyState('fa-solid fa-database', 'Migrazione richiesta', 'Applica migrations/2026_12_14_ohpy_multigame.sql su phpMyAdmin per gestire le divisioni multi-gioco e i match.');
            return;
        }
        const rows = (ctx.divisions || []).filter((d) => matches(d.nome, d.slug, d.nome_corto, d.frase));
        const canSort = !A.getQuery();
        const last = rows.length - 1;
        const presets = ctx.game_presets || {};
        const stateOptions = (current) => DIV_STATES.map(([v, l]) => `<option value="${v}" ${current === v ? 'selected' : ''}>${l}</option>`).join('');

        box.innerHTML = `
            <div class="shop-admin-bar">
                <div class="admin-toolbar-actions" style="flex-wrap:wrap;">
                    ${Object.entries(presets).map(([k, pr]) => `
                        <button type="button" class="admin-btn admin-btn--small" data-preset-div="${e(k)}">
                            <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:${e(pr.accent)};"></span>
                            ${e(pr.label)}
                        </button>`).join('')}
                </div>
                <button type="button" class="admin-btn admin-btn--primary" data-new-div><i class="fa-solid fa-plus"></i> Nuova divisione</button>
            </div>
            <p class="admin-muted esports-admin-note">L'ordine di questa lista decide come compaiono i giochi nella homepage <code>/it/ohpy</code>. Clicca un preset in alto per creare subito una divisione già configurata.</p>
            ${rows.length ? `
            <table class="admin-table">
                <thead><tr><th>Divisione</th><th>Roster</th><th>Stato</th><th>Azioni</th></tr></thead>
                <tbody>
                    ${rows.map((d, i) => {
                        const divPlayers = ctx.players.filter((p) => Number(p.divisione_id) === Number(d.id));
                        const titolari = divPlayers.filter((p) => p.stato === 'titolare').length;
                        return `
                        <tr ${canSort ? `draggable="true" data-shop-row="${Number(d.id)}"` : ''} class="${d.stato === 'nascosta' ? 'is-off' : ''}">
                            <td data-label="Divisione"><div class="admin-name-cell">${grip(canSort)}${thumb(d.logo_gioco || d.copertina, d.icona || 'fa-solid fa-gamepad')}<div>
                                <div class="admin-row-title"><span style="display:inline-block;width:9px;height:9px;border-radius:50%;background:${e(d.colore_accento || '#f5a524')};margin-right:6px;"></span>${e(d.nome)}</div>
                                <div class="admin-row-sub"><a href="/it/ohpy/${e(d.slug)}" target="_blank" rel="noopener">/it/ohpy/${e(d.slug)} <i class="fa-solid fa-arrow-up-right-from-square"></i></a></div>
                            </div></div></td>
                            <td data-label="Roster"><button type="button" class="admin-btn admin-btn--small" data-open-div-roster="${Number(d.id)}"><i class="fa-solid fa-users"></i> ${titolari} titolari · ${divPlayers.length} tot</button></td>
                            <td data-label="Stato"><select class="admin-input shop-admin-state" data-state-div="${Number(d.id)}" aria-label="Stato di ${e(d.nome)}">${stateOptions(d.stato)}</select></td>
                            <td data-label="Azioni"><div class="admin-row-actions admin-row-actions--slides">
                                ${canSort ? moveButtons(Number(d.id), i, last, false) : ''}
                                <button class="admin-btn admin-btn--small" data-edit-div="${Number(d.id)}"><i class="fa-solid fa-pen"></i> Modifica</button>
                                <button class="admin-btn admin-btn--small admin-btn--danger" data-delete-div="${Number(d.id)}" title="Elimina" aria-label="Elimina ${e(d.nome)}"><i class="fa-solid fa-trash"></i></button>
                            </div></td>
                        </tr>`;
                    }).join('')}
                </tbody>
            </table>` : emptyState('fa-solid fa-gamepad', 'Nessuna divisione', 'Usa uno dei preset in alto (CS2, Valorant, Marvel Rivals, Fortnite, Rocket League) per iniziare.')}`;

        const find = (id) => (ctx.divisions || []).find((d) => Number(d.id) === Number(id));

        $('[data-new-div]', box)?.addEventListener('click', () => divisionForm(null, 'custom', ctx, reload));
        $$('[data-preset-div]', box).forEach((b) => b.addEventListener('click', () => divisionForm(null, b.dataset.presetDiv, ctx, reload)));
        $$('[data-edit-div]', box).forEach((b) => b.addEventListener('click', () => divisionForm(find(b.dataset.editDiv), null, ctx, reload)));
        $$('[data-open-div-roster]', box).forEach((b) => b.addEventListener('click', () => {
            state.divisionId = b.dataset.openDivRoster;
            state.tab = 'player';
            load();
        }));
        $$('[data-state-div]', box).forEach((select) => {
            const prev = select.value;
            select.addEventListener('change', async () => {
                try {
                    const res = await post('set_division_state', { id: select.dataset.stateDiv, stato: select.value });
                    showToast(res.message);
                    reload();
                } catch (err) {
                    select.value = prev;
                    showToast(err.message, true);
                }
            });
        });
        $$('[data-delete-div]', box).forEach((b) => b.addEventListener('click', () => {
            const d = find(b.dataset.deleteDiv);
            confirmBox('Eliminare la divisione?', `<p class="admin-muted">Eliminando «${e(d.nome)}» verranno eliminati anche tutti i player e i match collegati a questa divisione. Se vuoi solo nasconderla, cambia stato in «Archiviata» o «Nascosta».</p>`, async () => {
                await post('delete_division', { id: d.id });
                showToast('Divisione eliminata.');
                reload();
            });
        }));

        if (canSort && rows.length) bindReorder(box, rows.map((d) => Number(d.id)), EP, 'reorder_divisions', reload);
    };

    /* ── Match & Risultati ──────────────────────────────────────────── */

    const matchForm = (item, ctx, reload) => {
        const divisions = ctx.divisions || [];
        const values = item
            ? { ...item, divisione_id: String(item.divisione_id), data_match: item.data_input || '' }
            : { divisione_id: String(state.matchDivId || divisions[0]?.id || ''), esito: 'win', formato: 'BO3' };

        const html = fields([
            { name: 'divisione_id', label: 'Divisione / Gioco', type: 'select', options: divisions.map((d) => [String(d.id), d.nome]) },
            { name: 'esito', label: 'Esito', type: 'select', options: MATCH_OUTCOMES },
            { name: 'torneo', label: 'Torneo / Evento', required: true, max: 120, placeholder: 'es. FACEIT Open Cup' },
            { name: 'avversario', label: 'Avversario', required: true, max: 80, placeholder: 'es. Team Nova' },
            { name: 'punti_noi', label: 'Punteggio OHPY', inputmode: 'numeric', placeholder: 'es. 13 o 2' },
            { name: 'punti_loro', label: 'Punteggio avversario', inputmode: 'numeric', placeholder: 'es. 8 o 1' },
            { name: 'formato', label: 'Formato o mappa (facoltativo)', max: 40, placeholder: 'es. BO3, Mirage, Semifinale' },
            { name: 'data_match', label: 'Data e ora', type: 'datetime-local' },
            { name: 'link_url', label: 'Link VOD / Bracket (facoltativo)', max: 255, full: true, placeholder: 'https://...' },
        ], values);

        formModal({
            title: item ? `Match vs ${item.avversario}` : 'Nuovo match',
            subtitle: 'Compare nella homepage /it/ohpy e nella pagina della divisione',
            html,
            endpoint: EP,
            action: 'save_match',
            extra: { id: item?.id || 0 },
            after: reload,
            onReady: (form) => bindForm(form, null, 'esports'),
        });
    };

    const matchesTable = (box, ctx, reload) => {
        if (!ctx.matches_ready) {
            box.innerHTML = emptyState('fa-solid fa-database', 'Migrazione richiesta', 'Applica migrations/2026_12_14_ohpy_multigame.sql per gestire i match.');
            return;
        }
        const divisions = ctx.divisions || [];
        let rows = (ctx.matches || []).filter((m) => matches(m.torneo, m.avversario, m.divisione_nome, m.formato));
        if (state.matchDivId) rows = rows.filter((m) => String(m.divisione_id) === String(state.matchDivId));

        const outcomeBadge = (o) => ({
            win: '<span class="admin-badge admin-badge--success">Vittoria</span>',
            loss: '<span class="admin-badge admin-badge--danger">Sconfitta</span>',
            draw: '<span class="admin-badge">Pareggio</span>',
            upcoming: '<span class="admin-badge admin-badge--info">In programma</span>',
        }[o] || o);

        box.innerHTML = `
            <div class="shop-admin-bar">
                <div class="admin-toolbar-actions">
                    <select class="admin-input" data-filter-mdiv aria-label="Filtra per divisione">
                        <option value="">Tutte le divisioni</option>
                        ${divisions.map((d) => `<option value="${Number(d.id)}" ${String(state.matchDivId) === String(d.id) ? 'selected' : ''}>${e(d.nome)}</option>`).join('')}
                    </select>
                </div>
                <button type="button" class="admin-btn admin-btn--primary" data-new-match ${divisions.length ? '' : 'disabled'}><i class="fa-solid fa-plus"></i> Nuovo match</button>
            </div>
            ${rows.length ? `
            <table class="admin-table">
                <thead><tr><th>Divisione</th><th>Partita</th><th>Punteggio</th><th>Esito</th><th>Azioni</th></tr></thead>
                <tbody>
                    ${rows.map((m) => `
                        <tr>
                            <td data-label="Divisione"><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:${e(m.divisione_colore || '#f5a524')};margin-right:6px;"></span>${e(m.divisione_nome)}</td>
                            <td data-label="Partita"><div class="admin-row-title">OHPY vs ${e(m.avversario)}</div><div class="admin-row-sub">${e(m.torneo)}${m.formato ? ` · ${e(m.formato)}` : ''}</div></td>
                            <td data-label="Punteggio"><b>${m.punti_noi !== null && m.punti_loro !== null ? `${Number(m.punti_noi)} – ${Number(m.punti_loro)}` : (e(m.formato) || '—')}</b></td>
                            <td data-label="Esito">${outcomeBadge(m.esito)}</td>
                            <td data-label="Azioni"><div class="admin-row-actions">
                                <button class="admin-btn admin-btn--small" data-edit-match="${Number(m.id)}"><i class="fa-solid fa-pen"></i> Modifica</button>
                                <button class="admin-btn admin-btn--small admin-btn--danger" data-delete-match="${Number(m.id)}" title="Elimina"><i class="fa-solid fa-trash"></i></button>
                            </div></td>
                        </tr>`).join('')}
                </tbody>
            </table>` : emptyState('fa-solid fa-trophy', 'Nessun match registrato', 'Aggiungi un risultato o una partita in programma per mostrarla su /it/ohpy.')}`;

        const find = (id) => (ctx.matches || []).find((m) => Number(m.id) === Number(id));
        $('[data-filter-mdiv]', box)?.addEventListener('change', (ev) => {
            state.matchDivId = ev.target.value;
            matchesTable(box, ctx, reload);
        });
        $('[data-new-match]', box)?.addEventListener('click', () => matchForm(null, ctx, reload));
        $$('[data-edit-match]', box).forEach((b) => b.addEventListener('click', () => matchForm(find(b.dataset.editMatch), ctx, reload)));
        $$('[data-delete-match]', box).forEach((b) => b.addEventListener('click', () => {
            const m = find(b.dataset.deleteMatch);
            confirmBox('Eliminare il match?', `<p class="admin-muted">OHPY vs ${e(m.avversario)} (${e(m.torneo)}) verrà rimosso.</p>`, async () => {
                await post('delete_match', { id: m.id });
                showToast('Match eliminato.');
                reload();
            });
        }));
    };

    /* ── Team ───────────────────────────────────────────────────────── */

    const teamForm = (ctx, reload) => {
        const values = { ...ctx.team, palmares: ctx.team.palmares_testo || '' };

        const html = fields([
            sectionTitle('Nome e testi', 'La testata della pagina.'),
            { name: 'nome', label: 'Nome del team', required: true, max: 80 },
            { name: 'gioco', label: 'Gioco', max: 60, placeholder: 'Counter-Strike 2', help: 'Nel titolo della pagina e nelle anteprime dei link.' },
            { name: 'frase', label: 'Frase (IT)', max: 200 },
            { name: 'frase_en', label: 'Frase (EN)', max: 200, placeholder: 'vuoto = usa l\'italiano' },
            { name: 'descrizione', label: 'Descrizione (IT)', type: 'textarea', max: 3000, rows: 3 },
            { name: 'descrizione_en', label: 'Descrizione (EN)', type: 'textarea', max: 3000, rows: 3, placeholder: 'vuoto = usa l\'italiano' },

            sectionTitle('Immagini', 'Il logo sta sopra il nome; la copertina riempie la testata, scurita in basso.'),
            { name: 'logo', label: 'Logo', type: 'image' },
            { name: 'copertina', label: 'Copertina', type: 'image' },

            sectionTitle('Colori', 'Testo e bordi si adattano da soli. Parti da un preset e ritocca.'),
            `<div class="admin-field--full shop-admin-presets">${TEAM_PRESETS.map(([name, a, b1, b2]) =>
                `<button type="button" class="shop-admin-preset" data-preset="${a},${b1},${b2}" style="--a:${a};--b1:${b1};--b2:${b2}"><span></span>${e(name)}</button>`).join('')}</div>`,
            { name: 'colore_accento', label: 'Colore principale', type: 'color', value: '#f5a524' },
            { name: 'colore_sfondo', label: 'Sfondo 1', type: 'color', value: '#07080c' },
            { name: 'colore_sfondo_2', label: 'Sfondo 2', type: 'color', value: '#1c1307' },
            '<div class="admin-field admin-field--full"><label>Anteprima</label><div class="shop-admin-theme" data-theme-preview></div></div>',

            sectionTitle('Bottone e social', 'Il bottone è facoltativo, per esempio «Entra nel Discord».'),
            { name: 'link_testo', label: 'Testo del bottone (IT)', max: 60 },
            { name: 'link_testo_en', label: 'Testo del bottone (EN)', max: 60, placeholder: 'vuoto = usa l\'italiano' },
            { name: 'link_url', label: 'Link del bottone', max: 255, full: true, placeholder: 'https://discord.gg/... oppure /it/...' },
            ...ctx.team_socials.map((s) => ({ name: `social_${s.key}`, label: s.label, max: 255, placeholder: 'https://...' })),

            sectionTitle('Palmarès', 'Un risultato per riga: «data | torneo | piazzamento | link». Data e link sono facoltativi; 1°, 2° e 3° prendono la medaglia.'),
            { name: 'palmares', label: 'Risultati', type: 'textarea', rows: 5, full: true, placeholder: '2026-05-12 | Cripsum Cup | 1° | https://...\n03/2026 | Torneo del bar | 3°' },

            sectionTitle('Sezioni sulla Homepage'),
            { name: 'mostra_match', label: 'Mostra gli ultimi risultati e prossimi match', type: 'checkbox' },
            { name: 'mostra_palmares', label: 'Mostra il palmarès globale in Homepage', type: 'checkbox' },
            { name: 'mostra_ex', label: 'Mostra la sezione degli ex player (legacy)', type: 'checkbox' },
        ], values);

        formModal({
            title: /^team\b/i.test(ctx.team.nome) ? ctx.team.nome : `Team ${ctx.team.nome}`,
            subtitle: 'Testata, colori, social e palmarès della pagina /it/ohpy',
            html,
            endpoint: EP,
            action: 'save_team',
            after: reload,
            onReady: (form) => {
                const preview = $('[data-theme-preview]', form);
                const draw = () => {
                    const val = (name) => form.elements[name]?.value || '';
                    const accent = val('colore_accento') || '#f5a524';
                    const hex = accent.replace('#', '');
                    const [r, g, b] = [0, 2, 4].map((i) => parseInt(hex.slice(i, i + 2), 16));
                    preview.style.setProperty('--a', accent);
                    preview.style.setProperty('--b1', val('colore_sfondo') || '#07080c');
                    preview.style.setProperty('--b2', val('colore_sfondo_2') || '#1c1307');
                    preview.style.setProperty('--on', (0.299 * r + 0.587 * g + 0.114 * b) / 255 > 0.62 ? '#161000' : '#ffffff');
                    preview.innerHTML = `
                        <strong class="esports-admin-theme__title">${e(val('nome') || 'OHPY')}</strong>
                        <small>${e(val('frase') || 'La frase del team')}</small>
                        <span class="shop-admin-theme__btn">${e(val('link_testo') || 'Line-up')}</span>`;
                };

                $$('[data-preset]', form).forEach((button) => button.addEventListener('click', () => {
                    const [a, b1, b2] = button.dataset.preset.split(',');
                    [['colore_accento', a], ['colore_sfondo', b1], ['colore_sfondo_2', b2]].forEach(([name, value]) => {
                        const picker = form.elements[name];
                        picker.value = value;
                        const text = $('[data-color-text]', picker.parentElement);
                        if (text) text.value = value;
                    });
                    draw();
                }));

                bindForm(form, draw, 'esports');
            },
        });
    };

    const teamPanel = (box, ctx, reload) => {
        const t = ctx.team;
        const count = (stato) => ctx.players.filter((p) => p.stato === stato).length;
        const palmares = String(t.palmares_testo || '').split('\n').filter((line) => line.trim()).length;
        const socials = ctx.team_socials.filter((s) => t[`social_${s.key}`]);

        box.innerHTML = `
            <div class="esports-admin-team" style="--a: ${e(t.colore_accento || '#f5a524')}; --b1: ${e(t.colore_sfondo || '#07080c')}; --b2: ${e(t.colore_sfondo_2 || '#1c1307')}">
                ${t.copertina ? `<img class="esports-admin-team__cover" src="${e(A.assetUrl(t.copertina))}" alt="">` : ''}
                <div class="esports-admin-team__main">
                    ${t.logo ? `<img class="esports-admin-team__logo" src="${e(A.assetUrl(t.logo))}" alt="">` : ''}
                    <div>
                        <strong>${e(t.nome)}</strong>
                        <small>${e(t.frase || 'Nessuna frase')}</small>
                    </div>
                </div>
                <ul class="esports-admin-team__facts">
                    <li><b>${count('titolare')}</b> in line-up</li>
                    <li><b>${count('riserva') + count('staff')}</b> in panchina e staff</li>
                    <li><b>${count('ex')}</b> ex ${Number(t.mostra_ex) === 1 ? '' : '(sezione spenta)'}</li>
                    <li><b>${palmares}</b> risultati nel palmarès</li>
                    <li><b>${socials.length}</b> social ${socials.length ? `(${socials.map((s) => e(s.label)).join(', ')})` : ''}</li>
                </ul>
                <div class="esports-admin-team__actions">
                    <a class="admin-btn" href="/it/ohpy" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Apri la pagina</a>
                    <button type="button" class="admin-btn admin-btn--primary" data-edit-team><i class="fa-solid fa-pen"></i> Modifica team e pagina</button>
                </div>
            </div>`;

        $('[data-edit-team]', box).addEventListener('click', () => teamForm(ctx, reload));
    };

    /* ── Sezione ────────────────────────────────────────────────────── */

    const load = async () => {
        const root = $('[data-esports-admin]');
        if (!root) return;

        const body = tabs(root, [
            ['divisioni', 'Divisioni', 'fa-solid fa-gamepad'],
            ['player', 'Roster & Player', 'fa-solid fa-users'],
            ['match', 'Match & Risultati', 'fa-solid fa-trophy'],
            ['team', 'Organizzazione', 'fa-solid fa-flag'],
        ], state.tab, (tab) => {
            state.tab = tab;
            load();
        });

        setLoading(body);
        let ctx;
        try {
            ctx = await get({ action: 'list' });
        } catch (error) {
            body.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Errore', error.message);
            return;
        }

        if (ctx.ready === false) {
            body.innerHTML = emptyState('fa-solid fa-database', 'Migrazione da applicare', ctx.message);
            return;
        }

        if (state.tab === 'divisioni') divisionsTable(body, ctx, load);
        else if (state.tab === 'match') matchesTable(body, ctx, load);
        else if (state.tab === 'team') teamPanel(body, ctx, load);
        else playersTable(body, ctx, load);
    };

    A.registerSection('esports', load);
})();
