/*
 * Pannello admin: Stickers custom (gruppo "Community").
 *
 * Gestisce gli sticker statici e animati (GIF / APNG / WebP) salvati nella
 * tabella `chat_stickers` e disponibili sia nella chat globale sia nelle chat
 * private e di gruppo.
 *
 * I file caricati vanno in img/stickers/ tramite upload_media.php e vengono
 * tracciati con trackUpload() cosi' eventuali upload annullati spariscono da soli.
 */
(() => {
    'use strict';

    const A = window.CripsumAdmin;
    if (!A) return;

    const { api, openModal, closeModal, confirmBox, showToast, setLoading, emptyState, enableRowDrag } = A;
    const e = A.escapeHtml;
    const $ = (sel, root = document) => root.querySelector(sel);

    const root = $('[data-stickers-admin]');
    if (!root) return;

    const CODE_RE = /^[A-Za-z0-9_\-]{1,40}$/;
    const FIELD_BY_ERROR = [
        [/^codice/i, 'code'],
        [/^nome/i, 'name'],
        [/^categoria/i, 'category'],
        [/^(immagine|indirizzo)/i, 'url'],
    ];

    let view = null;
    let typeFilter = 'all';
    let categoryFilter = 'all';

    const post = (action, body = {}) => api('stickers.php', { method: 'POST', body: { action, ...body } });
    const find = (id) => (view?.stickers || []).find((item) => Number(item.id) === Number(id));

    const safeImgUrl = (url) => {
        const value = String(url || '').trim();
        if (!value || value.startsWith('//')) return '';
        if (/^[a-z][a-z0-9+.-]*:/i.test(value) && !/^https?:\/\//i.test(value)) return '';
        return A.assetUrl(value) || '';
    };

    const guessAnimatedFromUrl = (url) => /\.(?:gif|apng)(?:[?#].*)?$/i.test(String(url || '').trim());

    const suggestCodeFromFilename = (filename) => {
        const base = String(filename || '').replace(/\.[^.]+$/, '');
        return base
            .toLowerCase()
            .replace(/[^a-z0-9_\-]+/g, '_')
            .replace(/^_+|_+$/g, '')
            .slice(0, 40);
    };

    const suggestNameFromFilename = (filename) => {
        const base = String(filename || '').replace(/\.[^.]+$/, '').replace(/[_\-]+/g, ' ').trim();
        if (!base) return '';
        return base.charAt(0).toUpperCase() + base.slice(1, 80);
    };

    const syncCategoryFilter = () => {
        const select = $('#stickersCategoryFilter');
        if (!select || !view) return;
        const cats = view.categories || [];
        const current = categoryFilter;
        select.innerHTML = `<option value="all">Tutte le categorie</option>${cats.map((c) => `<option value="${e(c)}">${e(c)}</option>`).join('')}`;
        if (current !== 'all' && cats.includes(current)) {
            select.value = current;
        } else {
            categoryFilter = 'all';
            select.value = 'all';
        }
    };

    const updateSummary = () => {
        const box = $('#stickersSummary');
        if (!box || !view) return;
        const all = view.stickers || [];
        const animated = all.filter((item) => item.is_animated).length;
        const staticCount = all.length - animated;
        box.textContent = all.length
            ? `${all.length} sticker totali · ${staticCount} statici · ${animated} GIF/animati. Usabili in chat globale, private e gruppi.`
            : 'Sticker statici e animati (GIF) inviabili nella chat globale e nelle chat private/di gruppo.';
    };

    /* ── Elenco ──────────────────────────────────────────────────────── */

    const render = () => {
        syncCategoryFilter();
        updateSummary();

        if (!view.ready) {
            root.innerHTML = emptyState('fa-solid fa-database', 'Tabella non disponibile', 'Impossibile accedere alla tabella chat_stickers.');
            return;
        }

        const all = view.stickers || [];
        if (!all.length) {
            root.innerHTML = emptyState('fa-solid fa-note-sticky', 'Nessuno sticker custom', 'Aggiungi il primo sticker statico o GIF con «Nuovo sticker».');
            return;
        }

        const q = (A.getQuery?.() || '').toLowerCase();
        const filtered = all.filter((item) => {
            if (typeFilter === 'animated' && !item.is_animated) return false;
            if (typeFilter === 'static' && item.is_animated) return false;
            if (categoryFilter !== 'all' && item.category !== categoryFilter) return false;
            if (q && !item.code.toLowerCase().includes(q) && !item.name.toLowerCase().includes(q)
                && !item.category.toLowerCase().includes(q) && !item.url.toLowerCase().includes(q)) return false;
            return true;
        });

        if (!filtered.length) {
            root.innerHTML = emptyState('fa-solid fa-magnifying-glass', 'Nessun risultato', 'Nessuno sticker corrisponde ai filtri attuali.');
            return;
        }

        const canReorder = !q && typeFilter === 'all' && categoryFilter === 'all' && filtered.length > 1;

        root.innerHTML = `
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Sticker</th>
                        <th>Categoria</th>
                        <th>Tipo</th>
                        <th>File / URL</th>
                        <th>Azioni</th>
                    </tr>
                </thead>
                <tbody data-stickers-tbody>
                    ${filtered.map((item) => {
                        const src = safeImgUrl(item.url);
                        return `
                        <tr data-sticker-row="${Number(item.id)}"${canReorder ? ' draggable="true"' : ''}>
                            <td data-label="Sticker">
                                <div class="admin-name-cell">
                                    ${canReorder ? '<span class="admin-drag-handle" title="Trascina per riordinare" aria-hidden="true"><i class="fa-solid fa-grip-vertical"></i></span>' : ''}
                                    <span class="admin-stickers__swatch">
                                        ${src
                                            ? `<img src="${e(src)}" alt="${e(item.name || item.code)}" loading="lazy">`
                                            : '<i class="fa-regular fa-image"></i>'}
                                    </span>
                                    <div>
                                        <div class="admin-row-title">${e(item.name || item.code)}</div>
                                        <div class="admin-row-sub"><code>${e(item.code)}</code> · #${Number(item.id)}</div>
                                    </div>
                                </div>
                            </td>
                            <td data-label="Categoria">
                                <span class="admin-badge">${e(item.category || 'Generali')}</span>
                            </td>
                            <td data-label="Tipo">
                                ${item.is_animated
                                    ? '<span class="admin-badge admin-badge--warning"><i class="fa-solid fa-film" aria-hidden="true"></i> GIF / Animato</span>'
                                    : '<span class="admin-badge"><i class="fa-regular fa-image" aria-hidden="true"></i> Immagine</span>'}
                            </td>
                            <td data-label="File / URL">
                                <span class="admin-emojis__url" title="${e(item.url)}">${e(item.url)}</span>
                            </td>
                            <td data-label="Azioni">
                                <div class="admin-row-actions">
                                    <button type="button" class="admin-btn admin-btn--small" data-sticker-edit="${Number(item.id)}">
                                        <i class="fa-solid fa-pen"></i> Modifica
                                    </button>
                                    <button type="button" class="admin-btn admin-btn--small admin-btn--danger" data-sticker-delete="${Number(item.id)}">
                                        <i class="fa-solid fa-trash"></i> Elimina
                                    </button>
                                </div>
                            </td>
                        </tr>`;
                    }).join('')}
                </tbody>
            </table>`;

        if (canReorder && typeof enableRowDrag === 'function') {
            enableRowDrag(root, 'data-sticker-row', async (ids) => {
                try {
                    const res = await post('reorder', { ids: ids.map(Number) });
                    view = { ...view, stickers: res.stickers, categories: res.categories };
                    showToast('Ordine sticker salvato.');
                } catch (error) {
                    showToast(error.message, true);
                    render();
                }
            });
        }
    };

    const load = async () => {
        setLoading(root);
        try {
            view = await api('stickers.php');
            render();
        } catch (error) {
            root.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Stickers non caricati', error.message);
        }
    };

    /* ── Modulo creazione / modifica ─────────────────────────────────── */

    const formHtml = (item) => {
        const isEdit = Boolean(item?.id);
        const categories = view?.categories?.length ? view.categories : ['Generali'];
        return `
        <form id="stickerForm" class="admin-form-grid admin-emojis__form" novalidate>
            ${isEdit ? `<input type="hidden" name="id" value="${Number(item.id)}">` : ''}

            <div class="admin-field admin-field--full">
                <label>Carica immagine o GIF</label>
                <div class="admin-emojis__dropzone" data-sticker-dropzone>
                    <div class="admin-stickers__dropzone-preview" data-sticker-drop-preview></div>
                    <div class="admin-emojis__dropzone-copy">
                        <strong>Trascina qui una foto o una GIF per lo sticker</strong>
                        <small>PNG (anche trasparente), JPG, WEBP, GIF, APNG, SVG · Max 4 MB statici, 6 MB GIF/animati, 1 MB SVG.</small>
                    </div>
                    <label class="admin-btn admin-btn--primary admin-emojis__upload-btn">
                        <i class="fa-solid fa-upload"></i> Scegli file
                        <input type="file" accept="image/png,image/jpeg,image/gif,image/webp,image/apng,image/svg+xml,.apng,.svg" data-sticker-upload hidden>
                    </label>
                </div>
            </div>

            <div class="admin-field">
                <label for="stickerName">Nome sticker</label>
                <input id="stickerName" name="name" value="${e(item?.name || '')}" maxlength="80" placeholder="es. Gooner Dance" required>
                <small class="shop-admin-help">Usato come etichetta e nella ricerca del pannello sticker in chat.</small>
            </div>

            <div class="admin-field">
                <label for="stickerCode">Codice univoco</label>
                <input id="stickerCode" name="code" value="${e(item?.code || '')}" maxlength="40" placeholder="es. gooner_dance" autocomplete="off" spellcheck="false" required>
                <small class="shop-admin-help">Solo lettere, numeri, <code>_</code> e <code>-</code> (max 40 caratteri).</small>
            </div>

            <div class="admin-field">
                <label for="stickerCategory">Categoria / Pacchetto</label>
                <input id="stickerCategory" name="category" value="${e(item?.category || 'Generali')}" maxlength="60" list="stickerCategoryList" placeholder="es. Meme, Reazioni, Generali" autocomplete="off">
                <datalist id="stickerCategoryList">${categories.map((cat) => `<option value="${e(cat)}">`).join('')}</datalist>
                <small class="shop-admin-help">Crea schede separate nel selettore sticker delle chat quando hai più categorie.</small>
            </div>

            <div class="admin-field">
                <label for="stickerUrl">Percorso o URL immagine / GIF</label>
                <input id="stickerUrl" name="url" value="${e(item?.url || '')}" maxlength="255" placeholder="/img/stickers/... oppure https://..." autocomplete="off" required>
                <small class="shop-admin-help">Compilato automaticamente caricando un file, oppure incolla un percorso <code>/img/...</code> o <code>https://...</code>.</small>
            </div>

            <div class="admin-field admin-field--full shop-admin-check">
                <label>
                    <input type="checkbox" name="is_animated" value="1" ${item?.is_animated ? 'checked' : ''}>
                    <span>Sticker animato (GIF / APNG / WebP animata)</span>
                </label>
                <small class="shop-admin-help">Rilevato automaticamente al caricamento; mostra il badge «GIF» nel selettore sticker.</small>
            </div>

            <div class="admin-field admin-field--full" data-dirty-ignore>
                <label>Anteprima in chat</label>
                <div class="admin-stickers__preview-strip" data-sticker-live-preview></div>
            </div>
        </form>`;
    };

    const payload = (form) => ({
        id: Number(form.elements.id?.value || 0),
        name: form.elements.name.value.trim(),
        code: form.elements.code.value.trim().replace(/^:+|:+$/g, ''),
        category: form.elements.category.value.trim() || 'Generali',
        url: form.elements.url.value.trim(),
        is_animated: form.elements.is_animated.checked ? 1 : 0,
    });

    const openForm = (item = null) => {
        openModal(
            item ? `Modifica sticker: ${item.name || item.code}` : 'Nuovo sticker custom',
            item ? `ID #${item.id}` : 'Disponibile subito nella chat globale e nelle chat private/di gruppo',
            formHtml(item),
            '<button type="button" class="admin-btn" data-admin-close="1">Annulla</button><button type="button" class="admin-btn admin-btn--primary" id="saveStickerBtn"><i class="fa-solid fa-floppy-disk"></i> Salva</button>'
        );

        const form = $('#stickerForm');
        if (!form) return;

        const dropzone = $('[data-sticker-dropzone]', form);
        const dropPreview = $('[data-sticker-drop-preview]', form);
        const livePreview = $('[data-sticker-live-preview]', form);
        const uploadInput = $('[data-sticker-upload]', form);

        const paintPreview = () => {
            const data = payload(form);
            const src = safeImgUrl(data.url);
            const title = data.name || data.code || 'Sticker';

            dropPreview.innerHTML = src
                ? `<img src="${e(src)}" alt="${e(title)}" onerror="this.replaceWith(Object.assign(document.createElement('i'),{className:'fa-solid fa-triangle-exclamation'}))">`
                : '<i class="fa-regular fa-note-sticky"></i>';

            livePreview.innerHTML = `
                <div class="admin-emojis__preview-card">
                    <span>Nel pannello sticker</span>
                    <div class="admin-stickers__mock-tile">
                        ${src ? `<img src="${e(src)}" alt="${e(title)}">` : '<i class="fa-regular fa-note-sticky"></i>'}
                        ${data.is_animated ? '<span class="admin-stickers__mock-gif">GIF</span>' : ''}
                    </div>
                </div>
                <div class="admin-emojis__preview-card">
                    <span>Inviato in chat</span>
                    <div class="admin-stickers__mock-chat">
                        ${src ? `<img src="${e(src)}" alt="${e(title)}">` : '<span class="admin-emojis__placeholder">Anteprima sticker</span>'}
                        <time>21:42 <i class="fa-solid fa-check-double"></i></time>
                    </div>
                </div>`;
        };

        const uploadFile = async (file) => {
            if (!file) return;
            dropzone.classList.add('is-uploading');
            try {
                showToast('Caricamento sticker...');
                const fd = new FormData();
                fd.append('file', file);
                fd.append('type', 'image');
                fd.append('folder', 'stickers');
                const res = await api('upload_media.php', { method: 'POST', body: fd });
                A.trackUpload?.(res.url);

                form.elements.url.value = res.url;
                if (typeof res.is_animated === 'boolean') {
                    form.elements.is_animated.checked = res.is_animated;
                } else {
                    form.elements.is_animated.checked = guessAnimatedFromUrl(res.url);
                }

                if (!form.elements.code.value.trim()) {
                    const suggestedCode = suggestCodeFromFilename(file.name);
                    if (suggestedCode) form.elements.code.value = suggestedCode;
                }
                if (!form.elements.name.value.trim()) {
                    const suggestedName = suggestNameFromFilename(file.name);
                    if (suggestedName) form.elements.name.value = suggestedName;
                }

                form.elements.url.dispatchEvent(new Event('input', { bubbles: true }));
                showToast(res.is_animated ? 'Sticker animato caricato.' : 'Sticker caricato.');
            } catch (error) {
                showToast(error.message, true);
            } finally {
                dropzone.classList.remove('is-uploading');
                if (uploadInput) uploadInput.value = '';
            }
        };

        uploadInput?.addEventListener('change', (event) => {
            const file = event.target.files?.[0];
            if (file) uploadFile(file);
        });

        ['dragenter', 'dragover'].forEach((evt) => {
            dropzone.addEventListener(evt, (event) => {
                event.preventDefault();
                dropzone.classList.add('is-dragover');
            });
        });
        ['dragleave', 'drop'].forEach((evt) => {
            dropzone.addEventListener(evt, (event) => {
                event.preventDefault();
                dropzone.classList.remove('is-dragover');
            });
        });
        dropzone.addEventListener('drop', (event) => {
            const file = event.dataTransfer?.files?.[0];
            if (file) uploadFile(file);
        });

        form.addEventListener('input', (event) => {
            if (event.target.name === 'url' && guessAnimatedFromUrl(event.target.value)) {
                form.elements.is_animated.checked = true;
            }
            paintPreview();
        });
        form.addEventListener('change', paintPreview);
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            $('#saveStickerBtn')?.click();
        });

        $('#saveStickerBtn')?.addEventListener('click', async (event) => {
            const data = payload(form);
            if (!CODE_RE.test(data.code)) {
                showToast('Codice non valido: usa lettere, numeri, _ o - (max 40 caratteri).', true);
                form.elements.code.focus();
                return;
            }
            if (!data.url) {
                showToast('Carica un\'immagine/GIF o inserisci un URL valido.', true);
                form.elements.url.focus();
                return;
            }

            const button = event.currentTarget;
            button.disabled = true;
            try {
                const res = await post('save', data);
                view = { ...view, stickers: res.stickers, categories: res.categories };
                closeModal();
                showToast(res.created ? `Sticker «${data.name || data.code}» creato.` : `Sticker «${data.name || data.code}» aggiornato.`);
                render();
            } catch (error) {
                showToast(error.message, true);
                const field = (FIELD_BY_ERROR.find(([pattern]) => pattern.test(error.message)) || [])[1];
                if (field) form.elements[field]?.focus();
                button.disabled = false;
            }
        });

        paintPreview();
        if (!item) {
            form.elements.name?.focus();
        }
    };

    /* ── Eventi sezione ──────────────────────────────────────────────── */

    root.addEventListener('click', (event) => {
        const editBtn = event.target.closest('[data-sticker-edit]');
        if (editBtn) {
            const item = find(editBtn.dataset.stickerEdit);
            if (item) openForm(item);
            return;
        }

        const deleteBtn = event.target.closest('[data-sticker-delete]');
        if (deleteBtn) {
            const item = find(deleteBtn.dataset.stickerDelete);
            if (!item) return;
            const src = safeImgUrl(item.url);
            confirmBox(
                'Eliminare lo sticker?',
                `<div class="admin-emojis__confirm">
                    <span class="admin-stickers__swatch">${src ? `<img src="${e(src)}" alt="${e(item.name || item.code)}">` : ''}</span>
                    <div>
                        <p style="margin:0 0 .35rem;">Vuoi eliminare <strong>${e(item.name || item.code)}</strong> (<code>${e(item.code)}</code>)?</p>
                        <p class="admin-muted" style="margin:0;">Sparirà subito dal pannello sticker delle chat. Se il file sta in <code>img/stickers/</code> e non è usato altrove verrà rimosso.</p>
                    </div>
                </div>`,
                async () => {
                    const res = await post('delete', { id: Number(item.id) });
                    view = { ...view, stickers: res.stickers, categories: res.categories };
                    render();
                    showToast(`Sticker «${item.name || item.code}» eliminato.`);
                }
            );
        }
    });

    $('#createStickerBtn')?.addEventListener('click', () => {
        if (view && !view.ready) {
            showToast('Tabella degli sticker non disponibile.', true);
            return;
        }
        openForm();
    });

    $('#stickersTypeFilter')?.addEventListener('change', (event) => {
        typeFilter = event.target.value || 'all';
        if (view) render();
    });

    $('#stickersCategoryFilter')?.addEventListener('change', (event) => {
        categoryFilter = event.target.value || 'all';
        if (view) render();
    });

    A.registerSection('stickers', load);
})();
