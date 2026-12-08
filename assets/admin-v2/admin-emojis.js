/*
 * Pannello admin: Emoji custom (gruppo "Community").
 *
 * Gestisce le emoji e GIF personalizzate salvate nella tabella `game_emojis`,
 * condivise tra chat globale, chat private/di gruppo (inline :codice: e reazioni)
 * e reazioni lato server dei duelli.
 *
 * I file caricati finiscono in img/emojis/ tramite upload_media.php e vengono
 * tracciati con trackUpload() cosi' eventuali upload annullati spariscono da soli.
 */
(() => {
    'use strict';

    const A = window.CripsumAdmin;
    if (!A) return;

    const { api, openModal, closeModal, confirmBox, showToast, setLoading, emptyState, formatDate } = A;
    const e = A.escapeHtml;
    const $ = (sel, root = document) => root.querySelector(sel);

    const root = $('[data-emojis-admin]');
    if (!root) return;

    const CODE_RE = /^[A-Za-z0-9_\-]{1,32}$/;
    const FIELD_BY_ERROR = [
        [/^codice/i, 'code'],
        [/^(immagine|indirizzo)/i, 'url'],
    ];

    let view = null;
    let typeFilter = 'all';

    const post = (action, body = {}) => api('emojis.php', { method: 'POST', body: { action, ...body } });
    const find = (id) => (view?.emojis || []).find((item) => Number(item.id) === Number(id));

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
            .slice(0, 32);
    };

    const updateSummary = () => {
        const box = $('#emojisSummary');
        if (!box || !view) return;
        const all = view.emojis || [];
        const animated = all.filter((item) => item.is_animated).length;
        const staticCount = all.length - animated;
        box.textContent = all.length
            ? `${all.length} emoji totali · ${staticCount} statiche · ${animated} GIF/animate. Si scrivono in chat come :codice: e sono usabili anche come reazioni.`
            : 'Emoji e GIF personalizzate usate nelle chat (globale, private, gruppi) e nelle reazioni. Si scrivono come :codice:.';
    };

    /* ── Elenco ──────────────────────────────────────────────────────── */

    const render = () => {
        updateSummary();

        if (!view.ready) {
            root.innerHTML = emptyState('fa-solid fa-database', 'Tabella non disponibile', 'Impossibile accedere alla tabella game_emojis.');
            return;
        }

        const all = view.emojis || [];
        if (!all.length) {
            root.innerHTML = emptyState('fa-solid fa-face-grin-stars', 'Nessuna emoji custom', 'Aggiungi la prima immagine o GIF con «Nuova emoji».');
            return;
        }

        const q = (A.getQuery?.() || '').toLowerCase();
        const filtered = all.filter((item) => {
            if (typeFilter === 'animated' && !item.is_animated) return false;
            if (typeFilter === 'static' && item.is_animated) return false;
            if (q && !item.code.toLowerCase().includes(q) && !item.url.toLowerCase().includes(q)) return false;
            return true;
        });

        if (!filtered.length) {
            root.innerHTML = emptyState('fa-solid fa-magnifying-glass', 'Nessun risultato', 'Nessuna emoji corrisponde ai filtri attuali.');
            return;
        }

        root.innerHTML = `
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Emoji</th>
                        <th>Tipo</th>
                        <th>File / URL</th>
                        <th>Creata</th>
                        <th>Azioni</th>
                    </tr>
                </thead>
                <tbody>
                    ${filtered.map((item) => {
                        const src = safeImgUrl(item.url);
                        return `
                        <tr>
                            <td data-label="Emoji">
                                <div class="admin-name-cell">
                                    <span class="admin-emojis__swatch">
                                        ${src
                                            ? `<img src="${e(src)}" alt=":${e(item.code)}:" loading="lazy">`
                                            : '<i class="fa-regular fa-image"></i>'}
                                    </span>
                                    <div>
                                        <div class="admin-row-title">
                                            <button type="button" class="admin-emojis__code-btn" data-emoji-copy="${e(item.code)}" title="Copia :${e(item.code)}:">
                                                <code>:${e(item.code)}:</code>
                                                <i class="fa-regular fa-copy" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                        <div class="admin-row-sub">ID #${Number(item.id)}</div>
                                    </div>
                                </div>
                            </td>
                            <td data-label="Tipo">
                                ${item.is_animated
                                    ? '<span class="admin-badge admin-badge--warning"><i class="fa-solid fa-film" aria-hidden="true"></i> GIF / Animata</span>'
                                    : '<span class="admin-badge"><i class="fa-regular fa-image" aria-hidden="true"></i> Immagine</span>'}
                            </td>
                            <td data-label="File / URL">
                                <span class="admin-emojis__url" title="${e(item.url)}">${e(item.url)}</span>
                            </td>
                            <td data-label="Creata">
                                <span class="admin-row-sub">${e(formatDate(item.created_at))}</span>
                            </td>
                            <td data-label="Azioni">
                                <div class="admin-row-actions">
                                    <button type="button" class="admin-btn admin-btn--small" data-emoji-edit="${Number(item.id)}">
                                        <i class="fa-solid fa-pen"></i> Modifica
                                    </button>
                                    <button type="button" class="admin-btn admin-btn--small admin-btn--danger" data-emoji-delete="${Number(item.id)}">
                                        <i class="fa-solid fa-trash"></i> Elimina
                                    </button>
                                </div>
                            </td>
                        </tr>`;
                    }).join('')}
                </tbody>
            </table>`;
    };

    const load = async () => {
        setLoading(root);
        try {
            view = await api('emojis.php');
            render();
        } catch (error) {
            root.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Emoji non caricate', error.message);
        }
    };

    /* ── Modulo creazione / modifica ─────────────────────────────────── */

    const formHtml = (item) => {
        const isEdit = Boolean(item?.id);
        return `
        <form id="emojiForm" class="admin-form-grid admin-emojis__form" novalidate>
            ${isEdit ? `<input type="hidden" name="id" value="${Number(item.id)}">` : ''}

            <div class="admin-field admin-field--full">
                <label>Carica immagine o GIF</label>
                <div class="admin-emojis__dropzone" data-emoji-dropzone>
                    <div class="admin-emojis__dropzone-preview" data-emoji-drop-preview></div>
                    <div class="admin-emojis__dropzone-copy">
                        <strong>Trascina qui un'immagine o una GIF</strong>
                        <small>PNG, JPG, WEBP, GIF, APNG, SVG · Max 3 MB statiche, 5 MB GIF/animate, 1 MB SVG.</small>
                    </div>
                    <label class="admin-btn admin-btn--primary admin-emojis__upload-btn">
                        <i class="fa-solid fa-upload"></i> Scegli file
                        <input type="file" accept="image/png,image/jpeg,image/gif,image/webp,image/apng,image/svg+xml,.apng,.svg" data-emoji-upload hidden>
                    </label>
                </div>
            </div>

            <div class="admin-field">
                <label for="emojiCode">Codice emoji</label>
                <div class="admin-emojis__code-input">
                    <span>:</span>
                    <input id="emojiCode" name="code" value="${e(item?.code || '')}" maxlength="32" placeholder="es. pepe_gif" autocomplete="off" spellcheck="false" required>
                    <span>:</span>
                </div>
                <small class="shop-admin-help">Solo lettere, numeri, underscore (<code>_</code>) e trattini (<code>-</code>), max 32 caratteri.</small>
                ${isEdit ? `<small class="admin-emojis__warn" data-emoji-code-warn hidden><i class="fa-solid fa-triangle-exclamation"></i> Cambiando il codice, i messaggi vecchi con <code>:${e(item.code)}:</code> non si aggiornano automaticamente.</small>` : ''}
            </div>

            <div class="admin-field">
                <label for="emojiUrl">Percorso o URL immagine / GIF</label>
                <input id="emojiUrl" name="url" value="${e(item?.url || '')}" maxlength="255" placeholder="/img/emojis/... oppure https://..." autocomplete="off" required>
                <small class="shop-admin-help">Si compila automaticamente quando carichi un file, oppure puoi incollare un percorso <code>/img/...</code> o un link <code>https://...</code>.</small>
            </div>

            <div class="admin-field admin-field--full shop-admin-check">
                <label>
                    <input type="checkbox" name="is_animated" value="1" ${item?.is_animated ? 'checked' : ''}>
                    <span>Emoji animata (GIF / APNG / WebP animata)</span>
                </label>
                <small class="shop-admin-help">Viene rilevata automaticamente al caricamento del file; puoi cambiarla manualmente se usi un link esterno.</small>
            </div>

            <div class="admin-field admin-field--full" data-dirty-ignore>
                <label>Anteprima in chat</label>
                <div class="admin-emojis__preview-strip" data-emoji-live-preview></div>
            </div>
        </form>`;
    };

    const payload = (form) => ({
        id: Number(form.elements.id?.value || 0),
        code: form.elements.code.value.trim().replace(/^:+|:+$/g, ''),
        url: form.elements.url.value.trim(),
        is_animated: form.elements.is_animated.checked ? 1 : 0,
    });

    const openForm = (item = null) => {
        const originalCode = item?.code || '';
        openModal(
            item ? `Modifica :${item.code}:` : 'Nuova emoji custom',
            item ? `ID #${item.id}` : 'Disponibile subito nelle chat e nelle reazioni',
            formHtml(item),
            '<button type="button" class="admin-btn" data-admin-close="1">Annulla</button><button type="button" class="admin-btn admin-btn--primary" id="saveEmojiBtn"><i class="fa-solid fa-floppy-disk"></i> Salva</button>'
        );

        const form = $('#emojiForm');
        if (!form) return;

        const dropzone = $('[data-emoji-dropzone]', form);
        const dropPreview = $('[data-emoji-drop-preview]', form);
        const livePreview = $('[data-emoji-live-preview]', form);
        const codeWarn = $('[data-emoji-code-warn]', form);
        const uploadInput = $('[data-emoji-upload]', form);

        const paintPreview = () => {
            const data = payload(form);
            const src = safeImgUrl(data.url);
            const label = data.code || 'codice';

            if (codeWarn && originalCode) {
                codeWarn.hidden = data.code === '' || data.code === originalCode;
            }

            dropPreview.innerHTML = src
                ? `<img src="${e(src)}" alt=":${e(label)}:" onerror="this.replaceWith(Object.assign(document.createElement('i'),{className:'fa-solid fa-triangle-exclamation'}))">`
                : '<i class="fa-regular fa-face-smile"></i>';

            const imgTag = (cls) => (src
                ? `<img class="${cls}" src="${e(src)}" alt=":${e(label)}:" title=":${e(label)}:" onerror="this.style.opacity='0.25'">`
                : `<span class="admin-emojis__placeholder">:${e(label)}:</span>`);

            livePreview.innerHTML = `
                <div class="admin-emojis__preview-card">
                    <span>Nel messaggio</span>
                    <div class="admin-emojis__mock-msg">Bella giocata ${imgTag('admin-emojis__mock-inline')} gg!</div>
                </div>
                <div class="admin-emojis__preview-card">
                    <span>Reazione</span>
                    <div class="admin-emojis__mock-react">${imgTag('admin-emojis__mock-react-img')} <b>3</b></div>
                </div>
                <div class="admin-emojis__preview-card">
                    <span>Solo emoji</span>
                    <div class="admin-emojis__mock-big">${imgTag('admin-emojis__mock-big-img')}</div>
                </div>`;
        };

        const uploadFile = async (file) => {
            if (!file) return;
            dropzone.classList.add('is-uploading');
            try {
                showToast('Caricamento file...');
                const fd = new FormData();
                fd.append('file', file);
                fd.append('type', 'image');
                fd.append('folder', 'emojis');
                const res = await api('upload_media.php', { method: 'POST', body: fd });
                A.trackUpload?.(res.url);

                form.elements.url.value = res.url;
                if (typeof res.is_animated === 'boolean') {
                    form.elements.is_animated.checked = res.is_animated;
                } else {
                    form.elements.is_animated.checked = guessAnimatedFromUrl(res.url);
                }

                if (!form.elements.code.value.trim()) {
                    const suggested = suggestCodeFromFilename(file.name);
                    if (suggested) form.elements.code.value = suggested;
                }

                form.elements.url.dispatchEvent(new Event('input', { bubbles: true }));
                showToast(res.is_animated ? 'GIF / immagine animata caricata.' : 'Immagine caricata.');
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
            if (event.target.name === 'url') {
                const urlVal = event.target.value.trim();
                if (guessAnimatedFromUrl(urlVal)) {
                    form.elements.is_animated.checked = true;
                }
            }
            paintPreview();
        });
        form.addEventListener('change', paintPreview);
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            $('#saveEmojiBtn')?.click();
        });

        $('#saveEmojiBtn')?.addEventListener('click', async (event) => {
            const data = payload(form);
            if (!CODE_RE.test(data.code)) {
                showToast('Codice non valido: usa lettere, numeri, _ o - (max 32 caratteri).', true);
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
                view = { ...view, emojis: res.emojis };
                closeModal();
                showToast(res.created ? `Emoji :${data.code}: creata.` : `Emoji :${data.code}: aggiornata.`);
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
            form.elements.code?.focus();
        }
    };

    /* ── Eventi sezione ──────────────────────────────────────────────── */

    root.addEventListener('click', async (event) => {
        const copyBtn = event.target.closest('[data-emoji-copy]');
        if (copyBtn) {
            const snippet = `:${copyBtn.dataset.emojiCopy}:`;
            try {
                await navigator.clipboard.writeText(snippet);
                showToast(`Copiato ${snippet}`);
            } catch (_) {
                showToast(snippet);
            }
            return;
        }

        const editBtn = event.target.closest('[data-emoji-edit]');
        if (editBtn) {
            const item = find(editBtn.dataset.emojiEdit);
            if (item) openForm(item);
            return;
        }

        const deleteBtn = event.target.closest('[data-emoji-delete]');
        if (deleteBtn) {
            const item = find(deleteBtn.dataset.emojiDelete);
            if (!item) return;
            const src = safeImgUrl(item.url);
            confirmBox(
                'Eliminare l\'emoji custom?',
                `<div class="admin-emojis__confirm">
                    <span class="admin-emojis__swatch">${src ? `<img src="${e(src)}" alt=":${e(item.code)}:">` : ''}</span>
                    <div>
                        <p style="margin:0 0 .35rem;">Vuoi eliminare <code>:${e(item.code)}:</code>?</p>
                        <p class="admin-muted" style="margin:0;">Sparirà subito dal picker e dalle nuove reazioni. Eventuali file caricati nella cartella <code>img/emojis/</code> non usati altrove verranno rimossi.</p>
                    </div>
                </div>`,
                async () => {
                    const res = await post('delete', { id: Number(item.id) });
                    view = { ...view, emojis: res.emojis };
                    render();
                    showToast(`Emoji :${item.code}: eliminata.`);
                }
            );
        }
    });

    $('#createEmojiBtn')?.addEventListener('click', () => {
        if (view && !view.ready) {
            showToast('Tabella delle emoji non disponibile.', true);
            return;
        }
        openForm();
    });

    $('#emojisTypeFilter')?.addEventListener('change', (event) => {
        typeFilter = event.target.value || 'all';
        if (view) render();
    });

    A.registerSection('emojis', load);
})();
