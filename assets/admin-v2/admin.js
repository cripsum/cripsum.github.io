(() => {
    'use strict';

    const body = document.body;
    const csrf = body.dataset.csrf || '';
    const adminRole = body.dataset.adminRole || 'utente';
    const apiBase = '/api/admin';

    const state = {
        section: 'dashboard',
        q: '',
        achievements: { page: 1 },
        messages: { page: 1 },
        tickets: { page: 1, status: 'all' },
        reports: { page: 1, source: 'all', status: 'open' },
        cache: { homeSlides: [], achievements: [], messages: [], tickets: [], reports: [], customBadges: [] }
    };

    let toastTimer = null;
    let modal = null;
    let confirmModal = null;
    let confirmAction = null;

    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>'"]/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;'
    }[char]));

    const compactNumber = (num) => {
        num = Number(num || 0);
        if (num >= 1000000) return `${(num / 1000000).toFixed(1)}M`;
        if (num >= 1000) return `${(num / 1000).toFixed(1)}K`;
        return String(num);
    };

    const formatDate = (value) => {
        if (!value) return '—';
        const date = new Date(String(value).replace(' ', 'T'));
        if (Number.isNaN(date.getTime())) return String(value);
        return date.toLocaleDateString('it-IT', { day: '2-digit', month: '2-digit', year: 'numeric' });
    };

    const formatDateTime = (value) => {
        if (!value) return '—';
        const date = new Date(String(value).replace(' ', 'T'));
        if (Number.isNaN(date.getTime())) return String(value);
        return date.toLocaleString('it-IT', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
    };

    const showToast = (message, isError = false) => {
        const toast = $('#adminToast');
        if (!toast) return;
        toast.textContent = message;
        toast.classList.toggle('is-error', isError);
        toast.classList.add('is-visible');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => toast.classList.remove('is-visible'), 2600);
    };

    const api = async (endpoint, options = {}) => {
        const url = endpoint.startsWith('http') ? endpoint : `${apiBase}/${endpoint}`;
        const headers = { 'X-CSRF-Token': csrf, 'X-Requested-With': 'fetch', ...(options.headers || {}) };
        let bodyPayload = options.body;
        if (bodyPayload && !(bodyPayload instanceof FormData)) {
            headers['Content-Type'] = 'application/json';
            bodyPayload = JSON.stringify(bodyPayload);
        }
        let response;
        try {
            response = await fetch(url, { ...options, headers, body: bodyPayload, cache: 'no-store' });
        } catch (error) {
            throw new Error('API non raggiungibile. Controlla che /api/admin sia stato caricato.');
        }

        const contentType = response.headers.get('content-type') || '';
        let data;

        if (contentType.includes('application/json')) {
            data = await response.json();
        } else {
            const text = await response.text();
            const clean = text.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
            data = { ok: response.ok, message: clean || `HTTP ${response.status}` };
        }

        if (!response.ok || data.ok === false) throw new Error(data.message || data.error || `HTTP ${response.status}`);
        return data;
    };

    /*
     * Immagini caricate da un form della finestra: quando la finestra si
     * chiude (salvata o annullata) si mandano al server, che cancella solo
     * quelle che nessuna riga del database usa. Cosi' le foto caricate e poi
     * sostituite, o di un form chiuso senza salvare, non restano sul disco;
     * quelle salvate sono in uso e restano.
     */
    const pendingUploads = new Set();

    const trackUpload = (url) => {
        if (url) pendingUploads.add(String(url));
    };

    const discardPendingUploads = async () => {
        if (!pendingUploads.size) return;
        const files = Array.from(pendingUploads);
        pendingUploads.clear();
        try {
            await api('discard_media.php', { method: 'POST', body: { files } });
        } catch (error) {
            // Non e' un errore per chi usa il pannello: al massimo resta un file.
            console.warn('discard_media', error);
        }
    };

    /*
     * Caricamento di un video con la barra di avanzamento (fetch non la da').
     * folder: la cartella di vid/ (edits, esports). Il video caricato si
     * segna come gli altri upload: se il form si chiude senza salvare, va via.
     */
    const uploadVideo = (file, folder, onProgress = () => {}) => new Promise((resolve, reject) => {
        const fd = new FormData();
        fd.append('file', file);
        fd.append('type', 'video');
        fd.append('folder', folder);
        const xhr = new XMLHttpRequest();
        xhr.open('POST', `${apiBase}/upload_media.php`);
        xhr.setRequestHeader('X-CSRF-Token', csrf);
        xhr.setRequestHeader('X-Requested-With', 'fetch');
        xhr.upload.addEventListener('progress', (event) => {
            if (event.lengthComputable) onProgress(event.loaded / event.total);
        });
        xhr.addEventListener('load', () => {
            let data = null;
            try {
                data = JSON.parse(xhr.responseText);
            } catch (_) {
                // risposta non JSON (limite del server superato)
            }
            if (xhr.status >= 200 && xhr.status < 300 && data && data.ok !== false && data.url) {
                trackUpload(data.url);
                resolve(data.url);
            } else {
                reject(new Error(data?.message || (xhr.status === 413 ? 'Il video supera il limite del server.' : `Caricamento non riuscito (HTTP ${xhr.status}).`)));
            }
        });
        xhr.addEventListener('error', () => reject(new Error('Caricamento interrotto: controlla la connessione.')));
        xhr.send(fd);
    });

    const setLoading = (container, rows = 4) => {
        if (!container) return;
        container.innerHTML = `<div class="admin-stack">${Array.from({ length: rows }).map(() => '<div class="admin-row-card"><div class="admin-row-main"><span class="admin-avatar"></span><div><div class="admin-row-title">Caricamento...</div><div class="admin-row-sub">Attendi</div></div></div></div>').join('')}</div>`;
    };

    const emptyState = (icon, title, text = '') => `
        <div class="admin-empty">
            <i class="${icon}"></i>
            <strong>${escapeHtml(title)}</strong>
            ${text ? `<span>${escapeHtml(text)}</span>` : ''}
        </div>
    `;

    const roleBadge = (role) => {
        const cls = role === 'owner' ? 'admin-badge--warning' : role === 'admin' ? 'admin-badge--info' : '';
        return `<span class="admin-badge ${cls}">${escapeHtml(role || 'utente')}</span>`;
    };

    const statusBadge = (isBanned) => isBanned == 1
        ? '<span class="admin-badge admin-badge--danger"><i class="fa-solid fa-ban"></i>Bannato</span>'
        : '<span class="admin-badge admin-badge--success"><i class="fa-solid fa-check"></i>Attivo</span>';

    const premiumBadge = (isPremium) => Number(isPremium) === 1
        ? '<span class="admin-badge admin-badge--premium"><img class="cr-premium-gem" src="/img/premium.svg" alt="">Premium</span>'
        : '';


    const assetUrl = (value) => {
        value = String(value || '').trim();
        if (!value) return '';
        if (/^https?:\/\//i.test(value)) return value;
        if (value.startsWith('/')) return value;
        if (value.startsWith('img/')) return `/${value}`;
        return `/img/${value.replace(/^\/+/, '')}`;
    };

    const thumb = (url, icon = 'fa-solid fa-image') => {
        const src = assetUrl(url);
        return src
            ? `<span class="admin-thumb"><img src="${escapeHtml(src)}" alt="" loading="lazy" onerror="this.closest('.admin-thumb').classList.add('is-broken'); this.remove();"></span>`
            : `<span class="admin-thumb admin-thumb--fallback"><i class="${icon}"></i></span>`;
    };

    /*
     * Un campo immagine come quelli delle news e del negozio: anteprima,
     * percorso (si puo' sempre incollare a mano) e «Carica». Il file va in
     * img/{folder}/ con upload_media.php; nel campo finisce l'indirizzo
     * (/img/...) o, con relative, il percorso dentro img/ (le icone degli
     * achievement si salvano cosi'). bindImageFields() lo fa funzionare.
     */
    const imageFieldHtml = ({ name, value = '', folder, placeholder = '/img/... oppure https://...', relative = false }) => `
        <div class="shop-admin-media" data-image-field data-folder="${escapeHtml(folder)}"${relative ? ' data-relative="1"' : ''}>
            <span class="shop-admin-media__preview" data-image-thumb>${thumb(value)}</span>
            <div class="admin-input-group">
                <input name="${escapeHtml(name)}" value="${escapeHtml(value || '')}" maxlength="255" placeholder="${escapeHtml(placeholder)}" data-image-value>
                <label class="admin-btn shop-admin-upload" title="Carica un'immagine"><i class="fa-solid fa-upload"></i> Carica<input type="file" accept="image/jpeg,image/png,image/gif,image/webp,image/svg+xml,.svg" data-image-file hidden></label>
            </div>
        </div>`;

    const bindImageFields = (root) => {
        $$('[data-image-field]', root).forEach((field) => {
            const text = $('[data-image-value]', field);
            const preview = $('[data-image-thumb]', field);
            text.addEventListener('input', () => { preview.innerHTML = thumb(text.value); });
            $('[data-image-file]', field).addEventListener('change', async (event) => {
                const input = event.target;
                const file = input.files?.[0];
                if (!file) return;
                try {
                    showToast('Caricamento immagine...');
                    const fd = new FormData();
                    fd.append('file', file);
                    fd.append('type', 'image');
                    fd.append('folder', field.dataset.folder);
                    const res = await api('upload_media.php', { method: 'POST', body: fd });
                    trackUpload(res.url);
                    text.value = field.dataset.relative ? res.filename : res.url;
                    text.dispatchEvent(new Event('input', { bubbles: true }));
                    showToast('Immagine caricata.');
                } catch (error) {
                    showToast(error.message, true);
                } finally {
                    input.value = '';
                }
            });
        });
    };

    const closeButtons = (root = document) => {
        $$('[data-admin-close], [data-admin-close="1"]', root).forEach((button) => {
            if (button.dataset.adminCloseBound === '1') return;
            button.dataset.adminCloseBound = '1';
            button.addEventListener('click', () => {
                const modalEl = button.closest('.admin-modal');
                if (!modalEl) return;
                if (modalEl.id === 'confirmModal') confirmModal?.hide();
                else modal?.hide();
            });
        });
    };

    const createFallbackModal = (element) => ({
        show() {
            if (!element) return;
            element.classList.add('is-open');
            element.style.display = 'block';
            element.removeAttribute('aria-hidden');
            document.body.classList.add('modal-open');
        },
        hide() {
            if (!element) return;
            const wasOpen = element.classList.contains('is-open');
            // Come Bootstrap: chi ascolta hide.bs.modal puo' fermare la chiusura.
            if (wasOpen) {
                const request = new Event('hide.bs.modal', { cancelable: true });
                element.dispatchEvent(request);
                if (request.defaultPrevented) return;
            }
            element.classList.remove('is-open');
            element.style.display = 'none';
            element.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('modal-open');
            if (wasOpen) element.dispatchEvent(new Event('hidden.bs.modal'));
        }
    });

    /*
     * Uscire senza salvare. Un clic fuori dalla finestra, Esc, la X o
     * Annulla con delle modifiche in sospeso non le buttano via: compare un
     * riquadro dentro la finestra stessa (niente confirm() del browser,
     * niente seconda modale sopra la prima) che chiede se uscire davvero.
     *
     * Ogni campo si ricorda il valore che aveva quando è comparso, anche
     * quelli aggiunti dopo (una FAQ nuova, una lista ricaricata dentro la
     * finestra): ci sono modifiche se almeno un campo ora è diverso e chi usa
     * il pannello ci ha messo mano. Rimettere il valore di prima rende la
     * finestra di nuovo pulita. Dopo un salvataggio closeModal() chiude
     * senza chiedere. I campi dentro [data-dirty-ignore] hanno una guardia
     * loro (la scheda utente, con la barra di salvataggio).
     */
    const leaveGuard = (() => {
        const baseline = new WeakMap();
        const SKIP_TYPES = ['file', 'search', 'button', 'submit', 'reset', 'image'];
        let element = null;
        let overlay = null;
        let touched = false;   // un gesto vero dentro la finestra
        let allowNext = false; // la prossima chiusura passa senza chiedere
        let lastField = null;  // ultimo campo toccato: il fuoco ci torna

        const bodyEl = () => $('#adminModalBody');

        const valueOf = (field) => {
            if (field.type === 'checkbox' || field.type === 'radio') return field.checked ? '1' : '0';
            if (field.tagName === 'SELECT' && field.multiple) return Array.from(field.selectedOptions, (o) => o.value).join('\n');
            return field.value;
        };

        const fields = () => {
            const root = bodyEl();
            return root
                ? $$('input, select, textarea', root).filter((f) => !SKIP_TYPES.includes(f.type) && !f.closest('[data-dirty-ignore]'))
                : [];
        };

        // Il valore di partenza di ogni campo nuovo (quelli gia' visti restano).
        const remember = () => fields().forEach((f) => {
            if (!baseline.has(f)) baseline.set(f, valueOf(f));
        });

        const changedFields = () => (touched ? fields().filter((f) => baseline.has(f) && baseline.get(f) !== valueOf(f)) : []);

        // Il nome del campo come lo legge chi usa il pannello.
        const labelOf = (field) => {
            const wrap = field.closest('.admin-field');
            const label = (field.id && $(`label[for="${CSS.escape(field.id)}"]`)) || wrap?.querySelector('label');
            if (!label) return field.getAttribute('aria-label') || '';
            const copy = label.cloneNode(true);
            $$('input, select, textarea, small, output, [data-gallery-count], .shop-admin-req', copy).forEach((el) => el.remove());
            return copy.textContent.replace(/\s+/g, ' ').replace(/[*:]\s*$/, '').trim();
        };

        const summary = (list) => {
            const names = Array.from(new Set(list.map(labelOf).filter(Boolean)));
            if (!names.length) return 'Hai delle modifiche non salvate in questa finestra.';
            const shown = names.slice(0, 4).join(', ');
            const more = names.length > 4 ? ` e altri ${names.length - 4}` : '';
            return `Hai modificato: ${shown}${more}.`;
        };

        const setInert = (on) => {
            const content = overlay?.parentElement;
            if (!content) return;
            Array.from(content.children).forEach((child) => {
                if (child !== overlay) child.inert = on;
            });
        };

        const hideOverlay = () => {
            if (!overlay || overlay.hidden) return;
            overlay.hidden = true;
            setInert(false);
            if (lastField && document.contains(lastField)) lastField.focus({ preventScroll: true });
        };

        const showOverlay = (list) => {
            $('[data-leave-text]', overlay).textContent = `${summary(list)} Se esci ora le perdi.`;
            overlay.hidden = false;
            setInert(true);
            $('[data-leave-stay]', overlay).focus({ preventScroll: true });
        };

        const nudge = () => {
            overlay.classList.remove('is-nudged');
            void overlay.offsetWidth;
            overlay.classList.add('is-nudged');
            $('[data-leave-stay]', overlay).focus({ preventScroll: true });
        };

        const build = () => {
            const content = element.querySelector('.modal-content');
            if (!content) return;
            overlay = document.createElement('div');
            overlay.className = 'admin-leave';
            overlay.hidden = true;
            overlay.setAttribute('role', 'alertdialog');
            overlay.setAttribute('aria-modal', 'true');
            overlay.setAttribute('aria-labelledby', 'adminLeaveTitle');
            overlay.setAttribute('aria-describedby', 'adminLeaveText');
            overlay.innerHTML = `
                <div class="admin-leave__card">
                    <span class="admin-leave__icon" aria-hidden="true"><i class="fa-solid fa-triangle-exclamation"></i></span>
                    <strong id="adminLeaveTitle">Uscire senza salvare?</strong>
                    <p id="adminLeaveText" data-leave-text></p>
                    <div class="admin-leave__actions">
                        <button type="button" class="admin-btn admin-btn--primary" data-leave-stay><i class="fa-solid fa-pen"></i> Continua a modificare</button>
                        <button type="button" class="admin-btn admin-btn--danger" data-leave-discard><i class="fa-solid fa-trash-can"></i> Esci senza salvare</button>
                    </div>
                </div>`;
            content.appendChild(overlay);

            $('[data-leave-stay]', overlay).addEventListener('click', hideOverlay);
            $('[data-leave-discard]', overlay).addEventListener('click', () => {
                allowNext = true;
                hideOverlay();
                modal?.hide();
            });

            // Esc con il riquadro aperto vuol dire "continua a modificare".
            // Si prende in cattura sulla finestra, prima del gestore di
            // Bootstrap che la leggerebbe come richiesta di chiusura.
            element.addEventListener('keydown', (event) => {
                if (event.key !== 'Escape' || overlay.hidden) return;
                event.preventDefault();
                event.stopImmediatePropagation();
                hideOverlay();
            }, true);
        };

        return {
            init(modalElement) {
                element = modalElement;
                const body = bodyEl();
                if (!element || !body) return;
                build();

                // I campi che compaiono dopo (liste ricaricate, righe
                // aggiunte) si ricordano il loro valore di partenza.
                new MutationObserver(remember).observe(body, { childList: true, subtree: true });

                // Solo i gesti veri contano: i valori messi dal codice
                // (anteprime, caricamenti in corso) non sono modifiche.
                ['input', 'change', 'click'].forEach((type) => body.addEventListener(type, (event) => {
                    if (event.isTrusted) touched = true;
                }, true));

                body.addEventListener('focusin', (event) => {
                    if (event.target.matches?.('input, select, textarea')) lastField = event.target;
                });

                element.addEventListener('hide.bs.modal', (event) => {
                    if (event.target !== element || event.defaultPrevented) return;
                    if (allowNext) return;

                    // Riquadro gia' aperto e un altro clic fuori: non chiude,
                    // il riquadro vibra per dire che la risposta serve.
                    if (overlay && !overlay.hidden) {
                        event.preventDefault();
                        nudge();
                        return;
                    }

                    const changed = changedFields();
                    if (!changed.length) return;
                    event.preventDefault();
                    showOverlay(changed);
                });

                element.addEventListener('hidden.bs.modal', () => {
                    allowNext = false;
                    touched = false;
                    hideOverlay();
                });
            },

            /** Finestra nuova: si riparte da pulito. */
            reset() {
                allowNext = false;
                touched = false;
                lastField = null;
                hideOverlay();
            },

            /** La prossima chiusura e' voluta (dopo un salvataggio). */
            allowClose() {
                allowNext = true;
            },

            /** Salvataggio fatto senza chiudere: i valori attuali diventano quelli di partenza. */
            markClean() {
                fields().forEach((f) => baseline.set(f, valueOf(f)));
                touched = false;
            },
        };
    })();

    const initModalInstances = () => {
        const adminModalElement = $('#adminModal');
        const confirmModalElement = $('#confirmModal');

        adminModalElement?.addEventListener('hidden.bs.modal', discardPendingUploads);
        leaveGuard.init(adminModalElement);

        if (window.bootstrap && window.bootstrap.Modal) {
            modal = adminModalElement ? new window.bootstrap.Modal(adminModalElement) : createFallbackModal(adminModalElement);
            confirmModal = confirmModalElement ? new window.bootstrap.Modal(confirmModalElement) : createFallbackModal(confirmModalElement);
            return;
        }

        modal = createFallbackModal(adminModalElement);
        confirmModal = createFallbackModal(confirmModalElement);

        $$('[data-admin-close="1"]').forEach((button) => {
            button.addEventListener('click', () => {
                button.closest('.modal')?.classList.contains('admin-modal') && createFallbackModal(button.closest('.modal')).hide();
            });
        });

        document.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') return;
            modal?.hide();
            confirmModal?.hide();
        });
    };

    const openModal = (title, subtitle, bodyHtml, footerHtml = '') => {
        const titleEl = $('#adminModalTitle');
        const subtitleEl = $('#adminModalSubtitle');
        const bodyEl = $('#adminModalBody');
        const footerEl = $('#adminModalFooter');

        if (!titleEl || !bodyEl || !footerEl || !modal) {
            showToast('Modal admin non inizializzato. Ricarica la pagina.', true);
            return;
        }

        leaveGuard.reset();
        titleEl.textContent = title;
        if (subtitleEl) subtitleEl.textContent = subtitle || '';
        bodyEl.innerHTML = bodyHtml;
        footerEl.innerHTML = footerHtml;
        closeButtons(footerEl);
        closeButtons(bodyEl);
        modal.show();
    };

    // Chiusura voluta dal codice (dopo un salvataggio riuscito): non chiede.
    const closeModal = () => {
        leaveGuard.allowClose();
        modal?.hide();
    };

    const confirmBox = (title, bodyHtml, action) => {
        const titleEl = $('#confirmTitle');
        const bodyEl = $('#confirmBody');

        if (!titleEl || !bodyEl || !confirmModal) {
            showToast('Conferma non disponibile. Ricarica la pagina.', true);
            return;
        }

        titleEl.textContent = title;
        bodyEl.innerHTML = bodyHtml;
        closeButtons(bodyEl);
        confirmAction = action;
        confirmModal.show();
    };

    const pagination = (target, data, onPage) => {
        const box = $(target);
        if (!box || !data || data.pages <= 1) {
            if (box) box.innerHTML = '';
            return;
        }
        const page = Number(data.page || 1);
        const pages = Number(data.pages || 1);
        const items = [];
        const start = Math.max(1, page - 2);
        const end = Math.min(pages, page + 2);
        items.push(`<button ${page <= 1 ? 'disabled' : ''} data-page="${page - 1}"><i class="fa-solid fa-chevron-left"></i></button>`);
        for (let i = start; i <= end; i++) items.push(`<button class="${i === page ? 'is-active' : ''}" data-page="${i}">${i}</button>`);
        items.push(`<button ${page >= pages ? 'disabled' : ''} data-page="${page + 1}"><i class="fa-solid fa-chevron-right"></i></button>`);
        box.innerHTML = items.join('');
        $$('button[data-page]', box).forEach((btn) => btn.addEventListener('click', () => onPage(Number(btn.dataset.page))));
    };

    const updateSidebarCounts = (stats = {}) => {
        const openReports = Number(stats.content_reports_open || 0)
            + Number(stats.chat_reports_open || 0)
            + Number(stats.profile_reports_open || 0)
            + Number(stats.anticheat_reports_open || 0);
        const openTickets = Number(stats.tickets_open || 0);

        const setPill = (key, count) => {
            const el = $(`[data-nav-count="${key}"]`);
            if (!el) return;
            el.hidden = count <= 0;
            el.textContent = count > 99 ? '99+' : String(count);
            el.title = `${count} aperti`;
        };
        setPill('reports', openReports);
        setPill('tickets', openTickets);
    };

    const loadDashboard = async () => {
        try {
            const data = await api('get_stats.php');
            const stats = data.stats || {};
            updateSidebarCounts(stats);
            const openReportsTotal = Number(stats.content_reports_open || 0)
                + Number(stats.chat_reports_open || 0)
                + Number(stats.profile_reports_open || 0)
                + Number(stats.anticheat_reports_open || 0);

            const queueBox = $('#adminActionQueue');
            if (queueBox) {
                const readNavBadge = (sec) => {
                    const el = $(`[data-admin-nav] [data-section="${sec}"] .cmod-navcount:not([hidden]):not([data-nav-live])`);
                    if (!el) return 0;
                    const n = parseInt(String(el.textContent || '').replace(/\D+/g, ''), 10);
                    return Number.isFinite(n) ? n : 0;
                };
                const queueItems = [
                    { sec: 'tickets', icon: 'fa-solid fa-headset', label: 'Ticket aperti', count: Number(stats.tickets_open || 0), tone: 'amber' },
                    { sec: 'reports', icon: 'fa-solid fa-flag', label: 'Segnalazioni', count: openReportsTotal, tone: 'red' },
                    { sec: 'appeals', icon: 'fa-solid fa-scale-balanced', label: 'Ricorsi in attesa', count: readNavBadge('appeals'), tone: 'amber' },
                    { sec: 'cripsumpedia', icon: 'fa-solid fa-book-open', label: 'Proposte Wiki', count: readNavBadge('cripsumpedia'), tone: 'neutral' },
                ].filter((it) => it.count > 0);
                if (queueItems.length) {
                    queueBox.hidden = false;
                    queueBox.innerHTML = `
                        <div class="admin-queue-head">
                            <span>Da gestire ora</span>
                        </div>
                        <div class="admin-queue-cards">
                            ${queueItems.map((it) => `
                                <button type="button" class="admin-queue-card admin-queue-card--${it.tone}" data-queue-jump="${it.sec}">
                                    <span class="admin-queue-ico"><i class="${it.icon}"></i></span>
                                    <span class="admin-queue-meta">
                                        <strong>${it.count > 99 ? '99+' : it.count}</strong>
                                        <small>${escapeHtml(it.label)}</small>
                                    </span>
                                    <i class="fa-solid fa-chevron-right admin-queue-go"></i>
                                </button>
                            `).join('')}
                        </div>`;
                    $$('[data-queue-jump]', queueBox).forEach((btn) => {
                        btn.addEventListener('click', () => switchSection(btn.dataset.queueJump));
                    });
                } else {
                    queueBox.hidden = true;
                    queueBox.innerHTML = '';
                }
            }

            $('#adminStatsGrid').innerHTML = [
                ['fa-solid fa-users', stats.users, 'Utenti totali', 'users'],
                ['fa-solid fa-triangle-exclamation', stats.active_warns, 'Warn attivi', 'users'],
                ['fa-solid fa-ban', stats.banned, 'Bannati', 'users'],
                ['fa-solid fa-headset', stats.tickets_open, 'Ticket aperti', 'tickets'],
                ['fa-solid fa-flag', openReportsTotal, 'Segnalazioni aperte', 'reports'],
                ['fa-solid fa-shield-halved', stats.anticheat_reports_open, 'Report Anti-Cheat', 'reports'],
                ['fa-solid fa-box-open', stats.characters, 'Personaggi', 'characters'],
                ['fa-solid fa-trophy', stats.achievements, 'Achievement', 'achievements'],
                ['fa-solid fa-user-shield', stats.admins, 'Admin / owner', 'users'],
                ['fa-solid fa-layer-group', stats.inventory_rows, 'Inventario', ''],
                ['fa-solid fa-medal', stats.unlocked_achievements, 'Sblocchi', ''],
                ['fa-solid fa-image', stats.shitposts, 'Shitpost', 'shitposts'],
            ].map(([icon, value, label, jump]) => `
                <article class="admin-stat-card${jump ? ' is-clickable' : ''}" ${jump ? `data-jump-section="${jump}" role="button" tabindex="0"` : ''}><i class="${icon}"></i><strong>${compactNumber(value)}</strong><span>${label}</span></article>
            `).join('');
            $$('[data-jump-section]', $('#adminStatsGrid')).forEach((card) => {
                card.addEventListener('click', () => switchSection(card.dataset.jumpSection));
                card.addEventListener('keydown', (ev) => {
                    if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); switchSection(card.dataset.jumpSection); }
                });
            });

            $('#latestUsersBox').innerHTML = (data.latest_users || []).length ? data.latest_users.map((user) => `
                <div class="admin-row-card admin-row-card--link" data-open-user="${Number(user.id)}" role="button" tabindex="0" aria-label="Apri la scheda di ${escapeHtml(user.username)}">
                    <div class="admin-row-main">
                        <img class="admin-avatar" src="/includes/get_pfp.php?id=${Number(user.id)}" alt="">
                        <div class="admin-cell-text">
                            <div class="admin-row-title">${escapeHtml(user.username)} ${premiumBadge(user.is_premium)}</div>
                            <div class="admin-row-sub">#${Number(user.id)} · ${formatDate(user.data_creazione)}</div>
                        </div>
                    </div>
                    <div class="admin-row-actions">${roleBadge(user.ruolo)}${statusBadge(user.isBannato)}</div>
                </div>
            `).join('') : emptyState('fa-solid fa-user', 'Nessun utente');

            await loadLogs(true);
        } catch (error) {
            const grid = $('#adminStatsGrid');
            if (grid) {
                grid.innerHTML = `<article class="admin-stat-card admin-stat-card--error"><i class="fa-solid fa-triangle-exclamation"></i><strong>Errore</strong><span>${escapeHtml(error.message)}</span></article>`;
            }
            const latest = $('#latestUsersBox');
            const logs = $('#dashboardLogsBox');
            if (latest) latest.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Utenti non caricati', error.message);
            if (logs) logs.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Log non caricati');
            showToast(error.message, true);
        }
    };

    // I personaggi hanno la loro sezione: admin-characters.js.

    // Categorie, livelli e metriche arrivano dal server insieme alla lista
    // (includes/achievements.php): il pannello non ne tiene una copia sua.
    let achievementMeta = { categories: {}, tiers: {}, tier_points: {}, metrics: {} };
    let achievementV3 = false;

    /** Come si sblocca, in parole: «Casse aperte ≥ 100», «Lo chiede il browser», «Solo dal codice». */
    const achievementUnlockLabel = (a) => {
        if (a.metrica) return `${escapeHtml(achievementMeta.metrics[a.metrica] || a.metrica)} ≥ ${Number(a.soglia || 1).toLocaleString('it-IT')}`;
        return Number(a.claim_client) === 1 ? 'Lo chiede il browser' : 'Solo dal codice';
    };

    const loadAchievements = async () => {
        const box = $('#achievementsTable'); setLoading(box);
        try {
            const params = new URLSearchParams({ q: state.q, page: state.achievements.page, limit: 30 });
            const data = await api(`get_achievements.php?${params}`);
            state.cache.achievements = data.achievements || [];
            achievementMeta = Object.assign(achievementMeta, data.meta || {});
            achievementV3 = !!data.v3;
            const badges = (a) => achievementV3 ? `
                <span class="admin-badge admin-badge--info">${escapeHtml(achievementMeta.categories[a.categoria] || a.categoria || '—')}</span>
                <span class="admin-badge">${escapeHtml(achievementMeta.tiers[a.livello] || a.livello || '—')}</span>
                ${Number(a.segreto) === 1 ? '<span class="admin-badge admin-badge--warning"><i class="fa-solid fa-user-secret"></i>Segreto</span>' : ''}
                ${Number(a.attivo) === 0 ? '<span class="admin-badge admin-badge--danger">Spento</span>' : ''}` : '';
            box.innerHTML = state.cache.achievements.length ? `
                <table class="admin-table"><thead><tr><th>Nome</th><th>${achievementV3 ? 'Si sblocca con' : 'Descrizione'}</th><th>Punti</th>${achievementV3 ? '<th>Premio</th>' : ''}<th>Sbloccato da</th><th>Azioni</th></tr></thead><tbody>
                    ${state.cache.achievements.map((a) => `<tr>
                        <td data-label="Nome"><div class="admin-name-cell">${thumb(a.image_url || a.img_url, 'fa-solid fa-trophy')}<div><div class="admin-row-title">${escapeHtml(a.nome)}</div><div class="admin-row-sub">#${Number(a.id)} ${badges(a)}</div></div></div></td>
                        <td data-label="${achievementV3 ? 'Si sblocca con' : 'Descrizione'}">${achievementV3 ? achievementUnlockLabel(a) : escapeHtml(a.descrizione || '—')}</td>
                        <td data-label="Punti">${Number(a.punti || 0)}</td>
                        ${achievementV3 ? `<td data-label="Premio">${Number(a.ricompensa || 0) > 0 ? Number(a.ricompensa).toLocaleString('it-IT') + ' Godos' : '—'}</td>` : ''}
                        <td data-label="Sbloccato da">${Number(a.owners || 0).toLocaleString('it-IT')}</td>
                        <td data-label="Azioni"><div class="admin-row-actions"><button class="admin-btn admin-btn--small" data-edit-achievement="${Number(a.id)}"><i class="fa-solid fa-pen"></i> Modifica</button><button class="admin-btn admin-btn--small admin-btn--danger" data-delete-achievement="${Number(a.id)}"><i class="fa-solid fa-trash"></i> Elimina</button></div></td>
                    </tr>`).join('')}
                </tbody></table>` : emptyState('fa-solid fa-trophy', 'Nessun achievement');
            $$('[data-edit-achievement]', box).forEach((b) => b.addEventListener('click', () => openAchievementForm(state.cache.achievements.find((a) => Number(a.id) === Number(b.dataset.editAchievement)))));
            $$('[data-delete-achievement]', box).forEach((b) => b.addEventListener('click', () => deleteAchievement(Number(b.dataset.deleteAchievement))));
            pagination('#achievementsPagination', data.pagination, (page) => { state.achievements.page = page; loadAchievements(); });
        } catch (error) { box.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Errore achievement', error.message); }
    };

    const achievementOptions = (map, selected) => Object.entries(map)
        .map(([value, label]) => `<option value="${escapeHtml(value)}" ${value === selected ? 'selected' : ''}>${escapeHtml(label)}</option>`).join('');

    const achievementFormHtml = (item = {}) => {
        const mode = item.metrica ? 'server' : (Number(item.claim_client) === 1 ? 'client' : (item.id ? 'code' : 'server'));
        const extra = achievementV3 ? `
            <div class="admin-field"><label>Categoria</label><select name="categoria">${achievementOptions(achievementMeta.categories, item.categoria || 'esplorazione')}</select></div>
            <div class="admin-field"><label>Livello</label><select name="livello" id="achLivello">${achievementOptions(achievementMeta.tiers, item.livello || 'bronzo')}</select></div>
            <div class="admin-field"><label>Punti</label><input type="number" min="0" max="100000" name="punti" id="achPunti" value="${Number(item.punti ?? 100)}"></div>
            <div class="admin-field"><label>Premio in Godos</label><input type="number" min="0" max="100000" name="ricompensa" id="achRicompensa" value="${Number(item.ricompensa || 0)}"></div>
            <div class="admin-field admin-field--full"><label>Come si sblocca</label>
                <select name="modo" id="achModo">
                    <option value="server" ${mode === 'server' ? 'selected' : ''}>Lo conta il server (consigliato)</option>
                    <option value="client" ${mode === 'client' ? 'selected' : ''}>Lo chiede il browser (minigiochi, cookie): il server non può verificarlo, tieni il premio basso</option>
                    <option value="code" ${mode === 'code' ? 'selected' : ''}>Solo dal codice o dal pannello utenti</option>
                </select>
            </div>
            <div class="admin-field" data-ach-server><label>Cosa conta</label><select name="metrica">${achievementOptions(achievementMeta.metrics, item.metrica || 'boxes')}</select></div>
            <div class="admin-field" data-ach-server><label>Quanto serve</label><input type="number" min="1" name="soglia" value="${Number(item.soglia || 1)}"></div>
            <div class="admin-field"><label>Serie (facoltativa)</label><input name="serie" value="${escapeHtml(item.serie || '')}" maxlength="40" placeholder="casse, amici…" pattern="[a-z0-9\\-]*"></div>
            <div class="admin-field"><label>Ordine nella pagina</label><input type="number" min="0" name="ordine" value="${Number(item.ordine ?? 9000)}"></div>
            <label class="admin-check"><input type="checkbox" name="segreto" value="1" ${Number(item.segreto || 0) === 1 ? 'checked' : ''}><span>Segreto: nome e descrizione nascosti finché non si sblocca</span></label>
            <label class="admin-check"><input type="checkbox" name="attivo" value="1" ${item.id && Number(item.attivo) === 0 ? '' : 'checked'}><span>Attivo: visibile nella pagina e sbloccabile</span></label>` : `
            <div class="admin-field"><label>Punti</label><input type="number" min="0" name="punti" value="${Number(item.punti || 0)}"></div>`;

        return `
        <form id="achievementForm" class="admin-form-grid">
            ${item.id ? `<input type="hidden" name="id" value="${Number(item.id)}">` : ''}
            <div class="admin-field"><label>Nome</label><input name="nome" value="${escapeHtml(item.nome || '')}" required maxlength="100"></div>
            <div class="admin-field"><label>Nome in inglese</label><input name="nome_en" value="${escapeHtml(item.nome_en || '')}" maxlength="100"></div>
            <div class="admin-field admin-field--full"><label>Descrizione</label><textarea name="descrizione" maxlength="600">${escapeHtml(item.descrizione || '')}</textarea></div>
            <div class="admin-field admin-field--full"><label>Descrizione in inglese</label><textarea name="descrizione_en" maxlength="600">${escapeHtml(item.descrizione_en || '')}</textarea></div>
            ${extra}
            <div class="admin-field admin-field--full"><label>Icona</label>${imageFieldHtml({ name: 'img_url', value: item.img_url || '', folder: 'icone-achievement', relative: true, placeholder: 'achievements/nome.svg (dentro img/) oppure https://…' })}</div>
        </form>`;
    };

    const openAchievementForm = (item = null) => {
        openModal(item ? 'Modifica achievement' : 'Nuovo achievement', item ? `ID ${item.id}${item.chiave ? ' · ' + item.chiave : ''}` : '', achievementFormHtml(item || {}), `<button class="admin-btn" data-admin-close="1">Annulla</button><button class="admin-btn admin-btn--primary" id="saveAchievementBtn">Salva</button>`);
        bindImageFields($('#achievementForm'));

        // Metrica e soglia servono solo se conta il server.
        const mode = $('#achModo');
        const syncMode = () => {
            if (!mode) return;
            $$('[data-ach-server]').forEach((field) => { field.hidden = mode.value !== 'server'; });
        };
        mode?.addEventListener('change', syncMode);
        syncMode();

        // Su un achievement nuovo il livello propone i punti che vale di solito.
        if (!item) {
            $('#achLivello')?.addEventListener('change', (event) => {
                const points = achievementMeta.tier_points[event.target.value];
                if (points && $('#achPunti')) $('#achPunti').value = points;
            });
        }

        $('#saveAchievementBtn')?.addEventListener('click', async () => {
            const form = $('#achievementForm');
            if (!form) return;
            if (!form.reportValidity()) return;
            const payload = Object.fromEntries(new FormData(form).entries());
            try { await api(item ? 'update_achievement.php' : 'create_achievement.php', { method: 'POST', body: payload }); closeModal(); showToast('Achievement salvato.'); loadAchievements(); loadDashboard(); }
            catch (error) { showToast(error.message, true); }
        });
    };

    const deleteAchievement = (id) => {
        const item = state.cache.achievements.find((a) => Number(a.id) === id) || {};
        const owners = Number(item.owners || 0);
        const warning = owners > 0
            ? `<p class="admin-muted"><strong>${owners.toLocaleString('it-IT')} ${owners === 1 ? 'utente lo ha sbloccato' : 'utenti lo hanno sbloccato'}</strong>: lo perderanno, insieme al badge in vetrina sul profilo.</p>`
            : '<p class="admin-muted">Nessun utente lo ha ancora sbloccato.</p>';
        const hint = achievementV3 ? '<p class="admin-muted">Per toglierlo solo dalla pagina senza levarlo a chi ce l’ha, spegni «Attivo» nella modifica.</p>' : '';
        // Il titolo della conferma è testo semplice: niente escape qui.
        confirmBox(`Eliminare «${item.nome || 'achievement'}»?`, warning + hint, async () => {
            await api('delete_achievement.php', { method: 'POST', body: { id } });
            showToast('Achievement eliminato.'); loadAchievements(); loadDashboard();
        });
    };

    const reportStatusBadge = (status) => {
        if (status === 'reviewed') return '<span class="admin-badge admin-badge--info"><i class="fa-solid fa-check-double"></i>Revisionata</span>';
        if (status === 'dismissed') return '<span class="admin-badge"><i class="fa-solid fa-eye-slash"></i>Ignorata</span>';
        return '<span class="admin-badge admin-badge--danger"><i class="fa-solid fa-flag"></i>Aperta</span>';
    };

    // Shitpost e Top Rimasti stanno in admin-community.js.

    const AC_STATE_LABELS = {
        absent: 'Assente (chiamata API diretta / script)',
        empty_token: 'Token vuoto',
        invalid_token: 'Token non valido',
        replayed_token: 'Token riutilizzato (replay)',
        missing_proof: 'Firma SHA-256 mancante',
        bad_proof: 'Firma SHA-256 non valida',
        seq_mismatch: 'Sequenza fuori sincrono',
        rate_limit: 'Spam sul rate-limit',
        ok: 'OK (bloccato da segnali comportamentali)',
    };

    const acSeverityBadge = (sev) => {
        const s = String(sev || 'low').toLowerCase();
        if (s === 'high') return '<span class="admin-badge admin-badge--danger"><i class="fa-solid fa-shield-halved"></i>ALTA</span>';
        if (s === 'medium') return '<span class="admin-badge admin-badge--warning"><i class="fa-solid fa-shield-halved"></i>MEDIA</span>';
        return '<span class="admin-badge admin-badge--info"><i class="fa-solid fa-shield-halved"></i>BASSA</span>';
    };

    const openAnticheatReportModal = (report) => {
        const d = report.details_parsed || {};
        const meta = d.meta || {};
        const hdr = d.headers || {};
        const events = Array.isArray(d.events) ? d.events : [];
        const acState = d.ac_state || (Array.isArray(d.codes) && d.codes.includes('missing_telemetry') ? 'absent' : 'ok');
        const payloadKeys = Array.isArray(d.payload_keys) ? d.payload_keys : [];
        const rawJson = JSON.stringify(d, null, 2);

        const row = (label, val) => `
            <div class="ac-detail-item">
                <small>${escapeHtml(label)}</small>
                <strong>${val}</strong>
            </div>`;

        const boolChip = (ok, yes = 'Sì', no = 'No') => ok
            ? `<span class="admin-badge admin-badge--success">${yes}</span>`
            : `<span class="admin-badge admin-badge--danger">${no}</span>`;

        const bodyHtml = `
            <div class="ac-detail-wrap" data-dirty-ignore="1">
                <div class="ac-detail-badges">
                    ${acSeverityBadge(report.severity)}
                    <span class="admin-badge">Strike: ${Number(report.strikes || 1)}</span>
                    <span class="admin-badge">Score: ${Number(report.score || 0)}</span>
                    ${report.target_banned != null ? statusBadge(report.target_banned) : ''}
                    ${reportStatusBadge(report.status)}
                </div>

                <div class="ac-detail-box">
                    <small class="ac-detail-sec">Motivi rilevati</small>
                    <p class="ac-detail-reason">${escapeHtml(report.reason || '—')}</p>
                </div>

                <div class="ac-detail-grid">
                    ${row('Utente', `${escapeHtml(report.target_username || 'sconosciuto')} <span class="admin-muted">#${Number(report.post_id || 0)}</span>`)}
                    ${row('Stato pacchetto AC', escapeHtml(AC_STATE_LABELS[acState] || acState))}
                    ${row('Banner / Modalità', escapeHtml(`${meta.banner_id || '—'} · ${meta.mode || '—'}`))}
                    ${row('Input rilevato', escapeHtml(meta.input || '—'))}
                    ${row('Indirizzo IP', `<code>${escapeHtml(report.ip_address || '—')}</code>`)}
                    ${row('Data creazione', escapeHtml(formatDateTime(report.created_at)))}
                    ${row('Timing Server (media / stddev)', escapeHtml(`${meta.server_mean_ms ?? '—'} ms / ${meta.server_stddev_ms ?? '—'} ms`))}
                    ${row('Telemetria Client', escapeHtml(`jitter: ${meta.client_jitter_ms ?? '—'} ms · pos fissa: ${meta.same_pos_streak ?? 0} · click 0ms: ${meta.zero_dur_streak ?? 0}`))}
                    ${meta.seq_expected != null ? row('Sequenza AC (attesa / ricevuta)', escapeHtml(`${meta.seq_expected} / ${meta.seq_received ?? 'nessuna'}`)) : ''}
                    ${meta.req_5m != null ? row('Richieste ultimi 5 min', escapeHtml(String(meta.req_5m))) : ''}
                    ${payloadKeys.length ? row('Chiavi POST inviate', `<code>${escapeHtml(payloadKeys.join(', '))}</code>`) : ''}
                    ${Object.keys(hdr).length ? row('Header HTTP', `Sec-Fetch: <code>${escapeHtml(hdr.sec_fetch_site || '—')}</code> · Origin ${boolChip(hdr.has_origin)} · UI ${boolChip(hdr.has_ui_header)}`) : ''}
                </div>

                <div class="ac-detail-box">
                    <small class="ac-detail-sec">User-Agent (DB)</small>
                    <code class="ac-detail-ua">${escapeHtml(report.user_agent || '—')}</code>
                </div>

                ${events.length ? `
                    <div class="ac-detail-box">
                        <small class="ac-detail-sec">Timeline tentativi bloccati (${events.length})</small>
                        <div class="ac-detail-timeline">
                            ${events.slice().reverse().map((ev) => `
                                <div class="ac-detail-ev">
                                    <span><b>#${Number(ev.strike || 0)}</b> · ${escapeHtml(ev.at || '—')}</span>
                                    <span>${escapeHtml(ev.banner_id || '—')} (${escapeHtml(ev.mode || '—')}) · AC: <code>${escapeHtml(ev.ac_state || '—')}</code> · score ${Number(ev.score || 0)}</span>
                                    <small class="admin-muted">${escapeHtml((ev.codes || []).join(', '))}${ev.ip ? ` · IP ${escapeHtml(ev.ip)}` : ''}</small>
                                </div>
                            `).join('')}
                        </div>
                    </div>
                ` : ''}

                <details class="ac-detail-raw">
                    <summary>JSON grezzo dal database (anticheat_reports.details)</summary>
                    <pre>${escapeHtml(rawJson)}</pre>
                </details>
            </div>
        `;

        const footerHtml = `
            ${report.post_id ? `<button type="button" class="admin-btn admin-btn--primary" data-ac-open-user="${Number(report.post_id)}"><i class="fa-solid fa-user-shield"></i> Apri scheda utente</button>` : ''}
            ${report.post_id ? `<button type="button" class="admin-btn" data-ac-quick-warn="1"><i class="fa-solid fa-triangle-exclamation"></i> Emetti Warn</button>` : ''}
            <button type="button" class="admin-btn" data-ac-set-status="reviewed"><i class="fa-solid fa-check-double"></i> Revisionata</button>
            <button type="button" class="admin-btn" data-ac-set-status="dismissed"><i class="fa-solid fa-eye-slash"></i> Ignora</button>
            <button type="button" class="admin-btn" data-admin-close="1">Chiudi</button>
        `;

        openModal(
            `Segnalazione Anti-Cheat #${Number(report.id)}`,
            `${report.target_username ? '@' + report.target_username : 'Utente #' + Number(report.post_id || 0)} · ${formatDateTime(report.created_at)}`,
            bodyHtml,
            footerHtml
        );

        const foot = $('#adminModalFooter');
        foot?.querySelector('[data-ac-open-user]')?.addEventListener('click', () => {
            const uid = Number(report.post_id || 0);
            if (uid) window.CripsumAdmin?.openUser?.(uid, 'moderation');
        });
        foot?.querySelector('[data-ac-quick-warn]')?.addEventListener('click', () => {
            openQuickWarnModal(report);
        });
        foot?.querySelectorAll('[data-ac-set-status]').forEach((btn) => {
            btn.addEventListener('click', async () => {
                await updateReportStatus(Number(report.id), 'anticheat', btn.dataset.acSetStatus);
                modal?.hide();
            });
        });
    };

    const openQuickWarnModal = (report) => {
        const uid = Number(report.target_user_id || (report.report_source === 'anticheat' ? report.post_id : 0));
        if (!uid) {
            showToast('Utente destinatario non individuato per questa segnalazione.', true);
            return;
        }
        const defaultReason = report.report_source === 'anticheat'
            ? `Attività automatica / cheat rilevata nelle Lootbox (${report.reason || 'Anti-Cheat'})`
            : `Segnalazione ${report.report_source_label || report.report_source}: ${report.reason || ''}`.trim();

        const html = `
            <form id="quickWarnForm" class="admin-form-grid" data-dirty-ignore="1">
                <div class="admin-field">
                    <label>Gravità</label>
                    <select name="severity">
                        <option value="low">Leggero (1 pt)</option>
                        <option value="medium" ${report.report_source !== 'anticheat' ? 'selected' : ''}>Medio (2 pt)</option>
                        <option value="high" ${report.report_source === 'anticheat' ? 'selected' : ''}>Grave (3 pt)</option>
                    </select>
                </div>
                <div class="admin-field">
                    <label>Scadenza automatica</label>
                    <select name="expires_days">
                        <option value="30">30 giorni</option>
                        <option value="90" selected>90 giorni</option>
                        <option value="180">180 giorni</option>
                        <option value="0">Mai</option>
                    </select>
                </div>
                <div class="admin-field admin-field--full">
                    <label>Motivo (visibile all'utente)</label>
                    <textarea name="reason" rows="3" maxlength="500" required>${escapeHtml(defaultReason.slice(0, 500))}</textarea>
                </div>
                <div class="admin-field admin-field--full">
                    <label>Nota interna staff (opzionale)</label>
                    <input name="staff_note" maxlength="500" value="${escapeHtml(`Report #${Number(report.id)} (${report.report_source})`)}" placeholder="Visibile solo agli admin">
                </div>
                <div class="admin-field admin-field--full" style="gap:.5rem;">
                    <label style="display:flex;align-items:center;gap:.55rem;text-transform:none;letter-spacing:0;font-size:.88rem;color:var(--admin-text);cursor:pointer;">
                        <input type="checkbox" name="send_email" checked> Invia anche email all'utente
                    </label>
                    <label style="display:flex;align-items:center;gap:.55rem;text-transform:none;letter-spacing:0;font-size:.88rem;color:var(--admin-text);cursor:pointer;">
                        <input type="checkbox" name="close_report" checked> Segna la segnalazione #${Number(report.id)} come revisionata
                    </label>
                </div>
            </form>`;

        openModal(
            `Emetti Warn a @${report.target_username || ('utente #' + uid)}`,
            `Da segnalazione #${Number(report.id)} · ${report.report_source_label || report.report_source}`,
            html,
            '<button type="button" class="admin-btn" data-admin-close="1">Annulla</button><button type="button" class="admin-btn admin-btn--primary" id="quickWarnSubmitBtn"><i class="fa-solid fa-triangle-exclamation"></i> Emetti Warn</button>'
        );

        $('#quickWarnSubmitBtn')?.addEventListener('click', async () => {
            const form = $('#quickWarnForm');
            if (!form || !form.reportValidity()) return;
            const btn = $('#quickWarnSubmitBtn');
            btn.disabled = true;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Invio…';
            try {
                const payload = {
                    action: 'warn',
                    user_id: uid,
                    severity: form.elements.severity.value,
                    expires_days: Number(form.elements.expires_days.value),
                    reason: form.elements.reason.value.trim(),
                    staff_note: form.elements.staff_note.value.trim(),
                    send_email: !!form.elements.send_email.checked,
                };
                if (form.elements.close_report.checked) {
                    payload.close_report = { id: Number(report.id), source: String(report.report_source || '') };
                }
                const res = await api('moderation.php', { method: 'POST', body: payload });
                closeModal();
                showToast(res.message || 'Warn emesso.');
                loadReports();
                loadDashboard();
            } catch (error) {
                showToast(error.message, true);
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-triangle-exclamation"></i> Emetti Warn';
            }
        });
    };

    const loadReports = async () => {
        const box = $('#reportsTable');
        if (!box) return;
        setLoading(box);
        try {
            const params = new URLSearchParams({ q: state.q, source: state.reports.source, status: state.reports.status, page: state.reports.page, limit: 30 });
            const data = await api(`get_reports.php?${params}`);
            state.cache.reports = data.reports || [];

            box.innerHTML = state.cache.reports.length ? `
                <div class="admin-table-wrap">
                <table class="admin-table admin-table--reports"><thead><tr><th>Segnalazione</th><th>Target</th><th>Stato</th><th style="text-align:right;">Azioni</th></tr></thead><tbody>
                    ${state.cache.reports.map((report, idx) => {
                        const isAc = report.report_source === 'anticheat';
                        const acState = report.details_parsed?.ac_state || '';
                        const acMeta = report.details_parsed?.meta || {};
                        const acEventsCount = Array.isArray(report.details_parsed?.events) ? report.details_parsed.events.length : 0;
                        const targetUid = Number(report.target_user_id || (isAc ? report.post_id : 0));
                        return `<tr>
                        <td data-label="Segnalazione">
                            <div class="admin-cell-text">
                                <div class="admin-row-title admin-badge-row">
                                    <span class="admin-badge admin-badge--info">${escapeHtml(report.report_source_label || report.report_source)}</span>
                                    ${isAc ? `${acSeverityBadge(report.severity)} <span class="admin-badge">${Number(report.strikes || 1)} strike · score ${Number(report.score || 0)}</span>` : ''}
                                </div>
                                <div class="admin-row-sub">Da ${escapeHtml(report.reporter_username || 'utente eliminato')} · ${formatDateTime(report.created_at)}${isAc && report.ip_address ? ` · IP ${escapeHtml(report.ip_address)}` : ''}</div>
                                <div class="admin-report-reason">${escapeHtml(report.reason || 'Nessun motivo')}</div>
                                ${isAc ? `<small class="admin-muted">AC: <code>${escapeHtml(acState || '—')}</code>${acMeta.mode ? ` · ${escapeHtml(acMeta.banner_id || '—')} (${escapeHtml(acMeta.mode)})` : ''}${acEventsCount > 1 ? ` · ${acEventsCount} tentativi` : ''}</small>` : ''}
                            </div>
                        </td>
                        <td data-label="Target">
                            <div class="admin-cell-text">
                                <div class="admin-row-title" title="${escapeHtml(report.target_title || '')}">${escapeHtml(report.target_title || 'Contenuto non trovato')}</div>
                                <div class="admin-row-sub">${escapeHtml(report.target_username || 'autore sconosciuto')} · #${Number(report.post_id || 0)}${isAc && report.target_banned == 1 ? ' · <strong style="color:#f87171">Bannato</strong>' : ''}</div>
                                <small class="admin-inline-links">
                                    ${report.target_url ? `<a href="${escapeHtml(report.target_url)}" target="_blank" rel="noopener">Apri</a>` : ''}
                                    ${targetUid ? `${report.target_url ? ' · ' : ''}<button type="button" class="admin-link-btn" data-open-user="${targetUid}" data-tab="moderation">Scheda utente</button>` : ''}
                                </small>
                            </div>
                        </td>
                        <td data-label="Stato" class="admin-nowrap">${reportStatusBadge(report.status)}</td>
                        <td data-label="Azioni"><div class="admin-row-actions">
                            ${isAc ? `<button class="admin-btn admin-btn--small admin-btn--primary" data-ac-inspect="${idx}" title="Dettagli completi dal DB"><i class="fa-solid fa-magnifying-glass-chart"></i> Dettagli</button>` : ''}
                            ${targetUid ? `<button class="admin-btn admin-btn--small" data-quick-warn="${idx}" title="Emetti Warn all'utente"><i class="fa-solid fa-triangle-exclamation"></i> Warn</button>` : ''}
                            ${report.status !== 'reviewed' ? `<button class="admin-btn admin-btn--small" data-report-status="${Number(report.id)}" data-source="${escapeHtml(report.report_source)}" data-status="reviewed" title="Segna revisionata"><i class="fa-solid fa-check-double"></i></button>` : ''}
                            ${report.status !== 'dismissed' ? `<button class="admin-btn admin-btn--small" data-report-status="${Number(report.id)}" data-source="${escapeHtml(report.report_source)}" data-status="dismissed" title="Ignora"><i class="fa-solid fa-eye-slash"></i></button>` : ''}
                            ${report.status !== 'open' ? `<button class="admin-btn admin-btn--small" data-report-status="${Number(report.id)}" data-source="${escapeHtml(report.report_source)}" data-status="open" title="Riapri"><i class="fa-solid fa-flag"></i></button>` : ''}
                        </div></td>
                    </tr>`;
                    }).join('')}
                </tbody></table></div>` : emptyState('fa-solid fa-flag', 'Nessuna segnalazione');

            $$('[data-report-status]', box).forEach((btn) => btn.addEventListener('click', () => updateReportStatus(Number(btn.dataset.reportStatus), btn.dataset.source, btn.dataset.status)));
            $$('[data-ac-inspect]', box).forEach((btn) => btn.addEventListener('click', () => {
                const rep = state.cache.reports[Number(btn.dataset.acInspect)];
                if (rep) openAnticheatReportModal(rep);
            }));
            $$('[data-quick-warn]', box).forEach((btn) => btn.addEventListener('click', () => {
                const rep = state.cache.reports[Number(btn.dataset.quickWarn)];
                if (rep) openQuickWarnModal(rep);
            }));
            pagination('#reportsPagination', data.pagination, (page) => { state.reports.page = page; loadReports(); });
        } catch (error) {
            box.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Errore segnalazioni', error.message);
        }
    };

    const updateReportStatus = async (id, source, status) => {
        try {
            await api('update_report_status.php', { method: 'POST', body: { id, source, status } });
            showToast('Segnalazione aggiornata.');
            loadReports(); loadDashboard();
        } catch (error) {
            showToast(error.message, true);
        }
    };


    /* Log leggibili: etichetta e icona per azione, dettagli in una riga
       invece del JSON grezzo. Li usa anche la scheda utente. */
    const LOG_ACTIONS = {
        update_user: ['fa-solid fa-user-pen', 'Account modificato'],
        lookup_user: ['fa-solid fa-magnifying-glass', 'Scheda utente consultata'],
        adjust_balance: ['fa-solid fa-coins', 'Saldo modificato'],
        ban_user: ['fa-solid fa-ban', 'Utente bannato'],
        unban_user: ['fa-solid fa-unlock', 'Ban rimosso'],
        warn_user: ['fa-solid fa-triangle-exclamation', 'Warn emesso'],
        revoke_warn: ['fa-solid fa-rotate-left', 'Warn revocato'],
        mute_user: ['fa-solid fa-comment-slash', 'Mute in chat globale'],
        unmute_user: ['fa-solid fa-comment', 'Mute tolto'],
        chat_timeout: ['fa-solid fa-comment-slash', 'Mute dalla chat'],
        chat_timeout_remove: ['fa-solid fa-comment', 'Mute tolto dalla chat'],
        chat_delete_message: ['fa-solid fa-comment-slash', 'Messaggio rimosso dalla chat'],
        chat_media_on: ['fa-solid fa-photo-film', 'File in chat globale accesi'],
        chat_media_off: ['fa-solid fa-photo-film', 'File in chat globale spenti'],
        chat_voice_on: ['fa-solid fa-headphones', 'Voce globale aperta'],
        chat_voice_off: ['fa-solid fa-headphones', 'Voce globale chiusa'],
        chat_voice_mute: ['fa-solid fa-microphone-slash', 'Microfono spento in voce globale'],
        chat_voice_video_on: ['fa-solid fa-video', 'Webcam e schermo accesi in voce globale'],
        chat_voice_video_off: ['fa-solid fa-video-slash', 'Webcam e schermo spenti in voce globale'],
        chat_voice_video_stop: ['fa-solid fa-video-slash', 'Webcam e schermo fermati in voce globale'],
        chat_voice_kick: ['fa-solid fa-arrow-right-from-bracket', 'Fatto uscire dalla voce globale'],
        appeal_accept: ['fa-solid fa-scale-balanced', 'Ricorso accolto'],
        appeal_reject: ['fa-solid fa-scale-balanced', 'Ricorso respinto'],
        add_staff_note: ['fa-solid fa-note-sticky', 'Nota staff aggiunta'],
        upload_media: ['fa-solid fa-cloud-arrow-up', 'Media caricato'],
        discard_media: ['fa-solid fa-trash-can', 'Media temporaneo rimosso'],
        esports_update_player: ['fa-solid fa-crosshairs', 'Player Team OHPY aggiornato'],
        esports_create_player: ['fa-solid fa-crosshairs', 'Player Team OHPY aggiunto'],
        esports_delete_player: ['fa-solid fa-trash', 'Player Team OHPY eliminato'],
        esports_reorder: ['fa-solid fa-arrow-down-short-wide', 'Ordine Team OHPY modificato'],
        esports_save: ['fa-solid fa-crosshairs', 'Sezione Team OHPY salvata'],
        gacha_banner_save: ['fa-solid fa-star', 'Banner Gacha salvato'],
        gacha_banner_delete: ['fa-solid fa-trash', 'Banner Gacha eliminato'],
        gacha_banner_toggle: ['fa-solid fa-toggle-on', 'Stato banner Gacha cambiato'],
        gacha_banner_reorder: ['fa-solid fa-arrow-down-short-wide', 'Ordine banner Gacha cambiato'],
        gacha_category_save: ['fa-solid fa-tags', 'Categoria Gacha salvata'],
        gacha_event_create: ['fa-solid fa-tower-broadcast', 'Evento live lanciato'],
        gacha_event_stop: ['fa-solid fa-hand', 'Evento live fermato'],
        gacha_event_cancel: ['fa-solid fa-xmark', 'Evento live annullato'],
        gacha_event_start_now: ['fa-solid fa-play', 'Evento live avviato subito'],
        gacha_category_delete: ['fa-solid fa-trash', 'Categoria Gacha eliminata'],
        shop_item_save: ['fa-solid fa-store', 'Articolo shop salvato'],
        shop_item_delete: ['fa-solid fa-trash', 'Articolo shop eliminato'],
        create_achievement: ['fa-solid fa-trophy', 'Achievement creato'],
        update_achievement: ['fa-solid fa-trophy', 'Achievement modificato'],
        delete_achievement: ['fa-solid fa-trash', 'Achievement eliminato'],
        save_home_slide: ['fa-solid fa-images', 'Slide homepage salvata'],
        delete_home_slide: ['fa-solid fa-trash', 'Slide homepage eliminata'],
        reorder_home_slides: ['fa-solid fa-arrow-down-short-wide', 'Ordine slide homepage cambiato'],
        maintenance_on: ['fa-solid fa-screwdriver-wrench', 'Sito messo in manutenzione'],
        maintenance_update: ['fa-solid fa-screwdriver-wrench', 'Manutenzione modificata'],
        maintenance_off: ['fa-solid fa-lock-open', 'Sito riaperto'],
        api_app_verify: ['fa-solid fa-code', 'App verificata'],
        api_app_unverify: ['fa-solid fa-code', 'Verifica di un\'app tolta'],
        api_app_suspend: ['fa-solid fa-link-slash', 'App sospesa'],
        api_app_restore: ['fa-solid fa-link', 'App riattivata'],
        news_create: ['fa-solid fa-newspaper', 'Novità pubblicata'],
        news_update: ['fa-solid fa-newspaper', 'Novità modificata'],
        news_visible: ['fa-solid fa-eye', 'Visibilità di una novità'],
        news_delete: ['fa-solid fa-trash', 'Novità eliminata'],
        emoji_create: ['fa-solid fa-face-grin-stars', 'Emoji custom creata'],
        emoji_update: ['fa-solid fa-face-grin-stars', 'Emoji custom modificata'],
        emoji_delete: ['fa-solid fa-trash', 'Emoji custom eliminata'],
        sticker_create: ['fa-solid fa-note-sticky', 'Sticker custom creato'],
        sticker_update: ['fa-solid fa-note-sticky', 'Sticker custom modificato'],
        sticker_delete: ['fa-solid fa-trash', 'Sticker custom eliminato'],
        sticker_reorder: ['fa-solid fa-arrow-down-short-wide', 'Ordine sticker modificato'],
        add_character_to_user: ['fa-solid fa-box-open', 'Personaggio dato'],
        remove_character_from_user: ['fa-solid fa-box-archive', 'Personaggio tolto'],
        add_achievement_to_user: ['fa-solid fa-trophy', 'Achievement assegnato'],
        remove_achievement_from_user: ['fa-solid fa-trophy', 'Achievement tolto'],
        add_badge_to_user: ['fa-solid fa-certificate', 'Badge assegnato'],
        remove_badge_from_user: ['fa-solid fa-certificate', 'Badge tolto'],
        create_message: ['fa-solid fa-envelope', 'Messaggio inviato'],
        export_users_csv: ['fa-solid fa-file-csv', 'Utenti esportati'],
        chisiamo_create_member: ['fa-solid fa-people-group', 'Membro aggiunto a Chi siamo'],
        chisiamo_update_member: ['fa-solid fa-people-group', 'Membro di Chi siamo modificato'],
        chisiamo_visible_member: ['fa-solid fa-eye', 'Visibilità di un membro'],
        chisiamo_reorder_members: ['fa-solid fa-arrow-down-short-wide', 'Ordine di Chi siamo'],
        chisiamo_delete_member: ['fa-solid fa-user-minus', 'Membro di Chi siamo eliminato'],
        chisiamo_approve_application: ['fa-solid fa-user-check', 'Candidatura approvata'],
        chisiamo_reject_application: ['fa-solid fa-user-xmark', 'Candidatura rifiutata'],
        chisiamo_delete_application: ['fa-solid fa-trash', 'Candidatura eliminata'],
        edits_create: ['fa-solid fa-clapperboard', 'Edit pubblicato'],
        edits_update: ['fa-solid fa-clapperboard', 'Edit modificato'],
        edits_state: ['fa-solid fa-eye', 'Stato di un edit'],
        edits_reorder: ['fa-solid fa-arrow-down-short-wide', 'Ordine degli edit'],
        edits_delete: ['fa-solid fa-trash', 'Edit eliminato'],
        edits_hide_dead: ['fa-solid fa-eye-slash', 'Edit senza video nascosti'],
        edits_save_category: ['fa-solid fa-tags', 'Categoria degli edit salvata'],
        edits_delete_category: ['fa-solid fa-tags', 'Categoria degli edit eliminata'],
        edits_reorder_categories: ['fa-solid fa-tags', 'Ordine delle categorie degli edit'],
        approve_shitpost: ['fa-solid fa-check', 'Shitpost approvato'],
        unapprove_shitpost: ['fa-solid fa-eye-slash', 'Shitpost rimesso in attesa'],
        update_shitpost: ['fa-solid fa-pen', 'Shitpost modificato'],
        delete_shitpost: ['fa-solid fa-trash', 'Shitpost eliminato'],
        delete_shitpost_comment: ['fa-solid fa-comment-slash', 'Commento a uno shitpost eliminato'],
        approve_toprimasti: ['fa-solid fa-check', 'Top Rimasti approvato'],
        unapprove_toprimasti: ['fa-solid fa-eye-slash', 'Top Rimasti rimesso in attesa'],
        update_toprimasti: ['fa-solid fa-pen', 'Top Rimasti modificato'],
        delete_toprimasti: ['fa-solid fa-trash', 'Top Rimasti eliminato'],
        delete_toprimasti_comment: ['fa-solid fa-comment-slash', 'Commento a un Top Rimasti eliminato'],
        reset_toprimasti_votes: ['fa-solid fa-rotate-left', 'Voti di un Top Rimasti azzerati'],
        update_report_status: ['fa-solid fa-flag', 'Segnalazione gestita'],
        community_settings: ['fa-solid fa-sliders', 'Regole di pubblicazione cambiate'],
        create_character: ['fa-solid fa-box-open', 'Personaggio creato'],
        update_character: ['fa-solid fa-box-open', 'Personaggio modificato'],
        delete_character: ['fa-solid fa-trash', 'Personaggio eliminato'],
        duel_kit_save: ['fa-solid fa-wand-magic-sparkles', 'Kit di un personaggio salvato'],
        duel_kit_reset: ['fa-solid fa-rotate-left', 'Kit tornato a quello del codice'],
        duel_traits: ['fa-solid fa-link', 'Legami di un personaggio cambiati'],
        duel_values: ['fa-solid fa-sliders', 'Valori di stati e regole dei duelli'],
        duel_balance_sim: ['fa-solid fa-scale-balanced', 'Prove del bilanciamento rifatte'],
        duel_switch: ['fa-solid fa-toggle-on', 'Interruttore dei duelli'],
        duel_season: ['fa-solid fa-calendar', 'Stagione modificata'],
        duel_season_rules: ['fa-solid fa-coins', 'Premi delle stagioni cambiati'],
        duel_season_close: ['fa-solid fa-flag-checkered', 'Stagione chiusa a mano'],
        duel_match_cancel: ['fa-solid fa-ban', 'Partita annullata'],
        duel_daily_save: ['fa-solid fa-calendar-day', 'Sfida del giorno scritta'],
        duel_daily_delete: ['fa-solid fa-calendar-xmark', 'Sfida del giorno tolta'],
        duel_trait_save: ['fa-solid fa-link', 'Legame salvato'],
        duel_trait_delete: ['fa-solid fa-link-slash', 'Legame tolto'],
    };
    const LOG_FIELDS = {
        name: 'nome', rarita: 'rarità', categoria: 'categoria', limitato: 'limitato', in_pool_standard: 'banner standard',
        catalogo: 'catalogo', img_url: 'immagine', audio_url: 'audio', video_url: 'video', testi: 'testi', utenti: 'utenti',
        username: 'username', display_name: 'nome', email: 'email', ruolo: 'ruolo', role: 'ruolo',
        data_creazione: 'registrazione', email_verificata: 'email verificata', is_premium: 'Premium',
        nsfw: 'NSFW', richpresence: 'Rich Presence', twofa_enabled: '2FA', soldi: 'Godos',
        premium_bonus_godos: 'bonus Godos', reason: 'motivo', duration: 'durata', banned_until: 'fino al',
        until: 'riapertura prevista', allowed: 'utenti ammessi', news_id: 'novità #', emoji_id: 'emoji #', sticker_id: 'sticker #', code: 'codice', is_animated: 'animata', totale: 'totale',
        personaggio: 'personaggio', character_id: 'ID personaggio', achievement_id: 'ID achievement', quantity: 'copie', rimaste: 'rimaste',
        badge: 'badge', badge_id: 'badge #', message_id: 'messaggio #', title_it: 'titolo', target_type: 'destinatari',
        post_id: 'post #', title: 'titolo', comment_id: 'commento #', from: 'da', via: 'tramite', nome: 'nome', titolo: 'titolo', member_id: 'membro #', candidatura_id: 'candidatura #', edit_id: 'edit #', category_id: 'categoria #', visibile: 'visibile', stato: 'stato', nascosti: 'nascosti',
        versione: 'versione', nota: 'nota', aggiunti: 'aggiunti', tolti: 'tolti', interruttore: 'interruttore', acceso: 'acceso',
        giorno: 'giorno', legame: 'legame', nuovo: 'nuovo',
        approvazione: 'approvazione staff', auto_approva: 'approvazione automatica', auto_approva_soglia: 'soglia fiducia',
        shitpost_aperto: 'shitpost aperti', rimasto_aperto: 'Top Rimasti aperti', max_post_giorno: 'post al giorno', max_in_attesa: 'post in attesa', max_media: 'media per post',
        stagione: 'stagione', fine: 'fine', giorni: 'giorni', vittoria_del_giorno: 'prima vittoria del giorno', partita: 'partita #', modalita: 'modalità',
    };
    const LOG_FLAGS = ['email_verificata', 'is_premium', 'nsfw', 'richpresence', 'twofa_enabled', 'limitato', 'in_pool_standard', 'is_animated', 'approvazione', 'auto_approva', 'shitpost_aperto', 'rimasto_aperto'];
    const CURRENCY_IMAGES = { Godos: '/img/godos.png', 'Godo Shards': '/img/godoshards.png', Frammenti: '/img/frammento.svg' };
    const LOG_DURATIONS = { '1h': '1 ora', '1d': '1 giorno', '3d': '3 giorni', '7d': '7 giorni', '30d': '30 giorni', permanent: 'per sempre', custom: 'data scelta' };
    const logValue = (key, value) => {
        if (value === null || value === undefined || value === '') return '—';
        if (LOG_FLAGS.includes(key)) return Number(value) === 1 ? 'sì' : 'no';
        if (key === 'duration') return LOG_DURATIONS[value] || String(value);
        if (typeof value === 'number') return value.toLocaleString('it-IT');
        return typeof value === 'object' ? JSON.stringify(value) : String(value);
    };
    const describeLog = (log) => {
        const fallbackLabel = String(log.action || 'azione')
            .replace(/_/g, ' ')
            .replace(/^\w/, (c) => c.toUpperCase());
        const [icon, label] = LOG_ACTIONS[log.action] || ['fa-solid fa-bolt', fallbackLabel];
        let image = null;
        let d = log.details_parsed;
        if (!d && log.details) {
            try { d = JSON.parse(log.details); } catch (error) { d = null; }
        }
        let text = '';
        if (d && typeof d === 'object') {
            if (log.action === 'adjust_balance' && 'da' in d) {
                const diff = Number(d.a) - Number(d.da);
                image = CURRENCY_IMAGES[d.valuta] || null;
                text = `${d.valuta}: ${logValue('', Number(d.da))} → ${logValue('', Number(d.a))} (${diff >= 0 ? '+' : '−'}${Math.abs(diff).toLocaleString('it-IT')})${d.nota ? ` · «${d.nota}»` : ''}`;
            } else {
                text = Object.entries(d).map(([key, value]) => (value && typeof value === 'object' && 'da' in value
                    ? `${LOG_FIELDS[key] || key}: ${logValue(key, value.da)} → ${logValue(key, value.a)}`
                    : `${LOG_FIELDS[key] || key}: ${logValue(key, value)}`)).join(' · ');
            }
        } else if (log.details) {
            text = String(log.details);
        }
        return { icon, image, label, text };
    };
    const logIcon = (d, cls = '') => (d.image
        ? `<img class="admin-currency ${cls}" src="${escapeHtml(d.image)}" alt="">`
        : `<i class="${escapeHtml(d.icon)} ${cls}"></i>`);

    const logMatchesCategory = (action, cat) => {
        if (!cat || cat === 'all') return true;
        const a = String(action || '');
        if (cat === 'moderation') return /^(warn_|revoke_warn|mute_|unmute_|chat_|add_staff_note|ban_|unban_|update_report|approve_|unapprove_|delete_shitpost|delete_toprimasti|community_settings)/.test(a);
        if (cat === 'users') return /^(update_user|lookup_user|adjust_balance|add_character|remove_character|add_achievement|remove_achievement|add_badge|remove_badge|export_users|create_message)/.test(a);
        if (cat === 'content') return /^(news_|emoji_|sticker_|chisiamo_|edits_|esports_|save_home_slide|delete_home_slide|reorder_home_slides|create_achievement|update_achievement|delete_achievement)/.test(a);
        if (cat === 'games') return /^(duel_|gacha_|shop_|create_character|update_character|delete_character)/.test(a);
        if (cat === 'system') return /^(maintenance_|api_app_|upload_media|discard_media)/.test(a);
        return true;
    };

    const loadLogs = async (dashboardOnly = false) => {
        try {
            const data = await api('get_logs.php');
            const logs = data.logs || [];
            const small = logs.slice(0, 8).map((log) => {
                const d = describeLog(log);
                return `
                <div class="admin-row-card${log.target_user_id ? ' admin-row-card--link' : ''}" ${log.target_user_id ? `data-open-user="${Number(log.target_user_id)}" data-tab="activity" role="button" tabindex="0"` : ''}>
                    <div class="admin-row-main"><span class="admin-brand-mark" style="width:2.2rem;height:2.2rem">${logIcon(d)}</span><div class="admin-cell-text"><div class="admin-row-title">${escapeHtml(d.label)}${log.target_username ? ` · ${escapeHtml(log.target_username)}` : ''}</div><div class="admin-row-sub">${escapeHtml(log.admin_username || 'Admin')} · ${formatDateTime(log.created_at)}</div></div></div>
                </div>`;
            }).join('') || emptyState('fa-solid fa-clock', 'Nessun log');
            $('#dashboardLogsBox').innerHTML = small;
            if (!dashboardOnly) {
                const cat = $('#logsCategoryFilter')?.value || 'all';
                const q = state.q.toLowerCase();
                const filtered = logs.filter((log) => {
                    if (!logMatchesCategory(log.action, cat)) return false;
                    if (!q) return true;
                    const d = describeLog(log);
                    return `${d.label} ${d.text} ${log.action} ${log.admin_username || ''} ${log.target_username || ''} ${log.ip_address || ''}`.toLowerCase().includes(q);
                });
                $('#logsTable').innerHTML = filtered.length ? `
                    <div class="admin-table-wrap">
                    <table class="admin-table admin-table--logs"><thead><tr><th>Azione</th><th>Admin</th><th>Target</th><th>Data</th><th>IP</th></tr></thead><tbody>
                    ${filtered.map((log) => {
                        const d = describeLog(log);
                        const target = log.target_user_id
                            ? `<button type="button" class="admin-link-btn" data-open-user="${Number(log.target_user_id)}" data-tab="activity">@${escapeHtml(log.target_username || `#${log.target_user_id}`)}</button>`
                            : '<span class="admin-muted">—</span>';
                        return `<tr>
                            <td data-label="Azione">
                                <div class="admin-cell-text">
                                    <div class="admin-row-title">${logIcon(d, 'admin-log-icon')}${escapeHtml(d.label)}</div>
                                    ${d.text ? `<div class="admin-row-sub admin-log-details" title="${escapeHtml(d.text)}">${escapeHtml(d.text)}</div>` : ''}
                                </div>
                            </td>
                            <td data-label="Admin" class="admin-nowrap"><b>${escapeHtml(log.admin_username || log.admin_id)}</b></td>
                            <td data-label="Target" class="admin-nowrap">${target}</td>
                            <td data-label="Data" class="admin-nowrap"><span class="admin-row-sub">${formatDateTime(log.created_at)}</span></td>
                            <td data-label="IP" class="admin-nowrap"><code>${escapeHtml(log.ip_address || '—')}</code></td>
                        </tr>`;
                    }).join('')}
                    </tbody></table></div>` : emptyState('fa-solid fa-clock-rotate-left', 'Nessun log trovato');
            }
        } catch (error) {
            if (!dashboardOnly) $('#logsTable').innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Errore log', error.message);
        }
    };

    const loadMessages = async () => {
        const box = $('#messagesTable'); setLoading(box);
        try {
            const data = await api('messages.php');
            state.cache.messages = data.messages || [];
            
            box.innerHTML = state.cache.messages.length ? `
                <div class="admin-table-wrap">
                <table class="admin-table admin-table--messages">
                    <thead>
                        <tr>
                            <th>Messaggio (IT / EN)</th>
                            <th>Categoria</th>
                            <th>Target</th>
                            <th>Destinatari &amp; Premi</th>
                            <th>Data</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${state.cache.messages.map((m) => `
                            <tr>
                                <td data-label="Messaggio">
                                    <div class="admin-cell-text">
                                        <div class="admin-row-title">${escapeHtml(m.title_it)}</div>
                                        ${m.title_en && m.title_en !== m.title_it ? `<div class="admin-row-sub">EN: ${escapeHtml(m.title_en)}</div>` : ''}
                                    </div>
                                </td>
                                <td data-label="Categoria" class="admin-nowrap"><span class="admin-badge cat-${escapeHtml(m.category)}">${escapeHtml(m.category)}</span></td>
                                <td data-label="Target" class="admin-nowrap"><span class="admin-badge admin-badge--info">${escapeHtml(m.target_type)}</span></td>
                                <td data-label="Destinatari" class="admin-nowrap">
                                    <div class="admin-badge-row">
                                        <span><b>${Number(m.recipient_count)}</b> utent${Number(m.recipient_count) === 1 ? 'e' : 'i'}</span>
                                        ${Number(m.reward_count) > 0 ? `<span class="admin-badge admin-badge--premium"><i class="fa-solid fa-gift"></i>${Number(m.reward_count)} premi</span>` : ''}
                                    </div>
                                </td>
                                <td data-label="Data" class="admin-nowrap"><span class="admin-row-sub">${formatDateTime(m.created_at)}</span></td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table></div>
            ` : emptyState('fa-solid fa-envelope', 'Nessun messaggio inviato');
        } catch (error) {
            box.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Errore messaggi', error.message);
        }
    };

    const loadTicketsAdmin = async () => {
        const box = $('#ticketsTable');
        if (!box) return;
        setLoading(box);
        try {
            const res = await fetch('/api/tickets.php').then(r => r.json());
            if (!res.ok) throw new Error(res.error || 'Errore caricamento ticket');
            
            state.cache.tickets = res.tickets || [];
            
            const statusFilter = $('#ticketsStatusFilterAdmin')?.value || 'all';
            let filtered = state.cache.tickets;
            if (statusFilter === 'open') {
                filtered = filtered.filter(t => t.status === 'open');
            } else if (statusFilter === 'closed') {
                filtered = filtered.filter(t => t.status === 'closed');
            }
            
            if (state.q) {
                const query = state.q.toLowerCase();
                filtered = filtered.filter(t => 
                    t.ticket_id.toLowerCase().includes(query) ||
                    t.title.toLowerCase().includes(query) ||
                    t.topic.toLowerCase().includes(query) ||
                    (t.username || '').toLowerCase().includes(query)
                );
            }
            
            const lang = document.documentElement.lang || 'it';
            
            box.innerHTML = filtered.length ? `
                <div class="admin-table-wrap">
                <table class="admin-table admin-table--tickets">
                    <thead>
                        <tr>
                            <th>Ticket &amp; Titolo</th>
                            <th>Utente</th>
                            <th>Argomento</th>
                            <th>Stato</th>
                            <th>Data</th>
                            <th style="text-align:right;">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${filtered.map(t => `
                            <tr>
                                <td data-label="Ticket">
                                    <div class="admin-cell-text">
                                        <div class="admin-row-title">${escapeHtml(t.title)}</div>
                                        <div class="admin-row-sub"><code>${escapeHtml(t.ticket_id)}</code></div>
                                    </div>
                                </td>
                                <td data-label="Utente" class="admin-nowrap">
                                    ${Number(t.user_id) > 0
                                        ? `<button type="button" class="admin-link-btn" data-open-user="${Number(t.user_id)}">@${escapeHtml(t.username || ('utente #' + t.user_id))}</button><div class="admin-row-sub">ID #${Number(t.user_id)}</div>`
                                        : `<b>${escapeHtml(t.username || 'Ospite')}</b>`}
                                </td>
                                <td data-label="Argomento"><span class="admin-badge cat-ticket" title="${escapeHtml(t.topic)}">${escapeHtml(t.topic)}</span></td>
                                <td data-label="Stato" class="admin-nowrap">
                                    <span class="admin-badge ${t.status === 'open' ? 'admin-badge--success' : ''}">
                                        ${t.status === 'open' ? '<i class="fa-solid fa-circle-dot"></i>Aperto' : '<i class="fa-solid fa-lock"></i>Chiuso'}
                                    </span>
                                </td>
                                <td data-label="Data" class="admin-nowrap"><span class="admin-row-sub">${formatDateTime(t.created_at)}</span></td>
                                <td data-label="Azioni">
                                    <div class="admin-row-actions">
                                        <a href="/${lang}/inbox?ticket_id=${encodeURIComponent(t.ticket_id)}" class="admin-btn admin-btn--small admin-btn--primary" style="text-decoration:none;"><i class="fa-solid fa-comments"></i> Rispondi</a>
                                    </div>
                                </td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table></div>
            ` : emptyState('fa-solid fa-headset', 'Nessun ticket trovato');
            
        } catch (error) {
            box.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Errore ticket', error.message);
        }
    };

    /* ── Anteprima Email (design system unificato) ──────────────────────── */
    const openEmailPreviewModal = async () => {
        openModal(
            'Anteprima Template Email',
            'Design system email unificato Cripsum™',
            '<div class="admin-muted" style="padding:2rem;text-align:center;"><i class="fa-solid fa-spinner fa-spin"></i> Caricamento template…</div>',
            '<button type="button" class="admin-btn" data-admin-close="1">Chiudi</button>'
        );

        try {
            const data = await api('email_preview.php');
            const list = data.templates || [];
            if (!list.length) {
                $('#adminModalBody').innerHTML = emptyState('fa-solid fa-envelope', 'Nessun template disponibile');
                return;
            }

            const body = $('#adminModalBody');
            body.innerHTML = `
                <div class="admin-email-preview" data-dirty-ignore="1">
                    <aside class="admin-email-preview__list" role="tablist" aria-label="Template email">
                        ${list.map((t, i) => `
                            <button type="button" class="admin-email-preview__item${i === 0 ? ' is-active' : ''}" data-ep-key="${escapeHtml(t.key)}" data-ep-subject="${escapeHtml(t.subject)}">
                                <strong>${escapeHtml(t.label)}</strong>
                                <small>${escapeHtml(t.subject)}</small>
                            </button>`).join('')}
                    </aside>
                    <div class="admin-email-preview__stage">
                        <div class="admin-email-preview__bar">
                            <div class="admin-cell-text">
                                <small class="admin-muted">Oggetto email</small>
                                <strong id="epSubject">${escapeHtml(list[0].subject)}</strong>
                            </div>
                            <div class="admin-seg" role="group" aria-label="Larghezza anteprima">
                                <button type="button" class="is-active" data-ep-width="desktop"><i class="fa-solid fa-desktop"></i> Desktop</button>
                                <button type="button" data-ep-width="mobile"><i class="fa-solid fa-mobile-screen"></i> Mobile</button>
                            </div>
                        </div>
                        <div class="admin-email-preview__framewrap" id="epFrameWrap">
                            <iframe id="epIframe" title="Anteprima email" sandbox="allow-same-origin" loading="eager"></iframe>
                        </div>
                    </div>
                </div>`;

            const iframe = $('#epIframe');
            const subjectEl = $('#epSubject');
            const frameWrap = $('#epFrameWrap');
            let epReqToken = 0;

            const loadTemplate = async (key, subject) => {
                const token = ++epReqToken;
                if (subjectEl) subjectEl.textContent = subject || '';
                if (iframe) {
                    iframe.srcdoc = '<!doctype html><html><body style="margin:0;background:#0b0b0e;color:#a1a1aa;font-family:sans-serif;display:grid;place-items:center;height:100vh;">Caricamento anteprima…</body></html>';
                }
                try {
                    const res = await api(`email_preview.php?key=${encodeURIComponent(key)}`);
                    if (token !== epReqToken) return;
                    if (subjectEl && res.subject) subjectEl.textContent = res.subject;
                    if (iframe) iframe.srcdoc = res.html || '';
                } catch (err) {
                    if (token !== epReqToken) return;
                    if (iframe) {
                        iframe.srcdoc = `<!doctype html><html><body style="margin:0;padding:24px;background:#0b0b0e;color:#f87171;font-family:sans-serif;">Errore caricamento anteprima: ${escapeHtml(err.message)}</body></html>`;
                    }
                }
            };

            $$('[data-ep-key]', body).forEach((btn) => {
                btn.addEventListener('click', () => {
                    $$('[data-ep-key]', body).forEach((b) => b.classList.toggle('is-active', b === btn));
                    loadTemplate(btn.dataset.epKey, btn.dataset.epSubject);
                });
            });

            $$('[data-ep-width]', body).forEach((btn) => {
                btn.addEventListener('click', () => {
                    $$('[data-ep-width]', body).forEach((b) => b.classList.toggle('is-active', b === btn));
                    frameWrap?.classList.toggle('is-mobile', btn.dataset.epWidth === 'mobile');
                });
            });

            loadTemplate(list[0].key, list[0].subject);
        } catch (error) {
            const body = $('#adminModalBody');
            if (body) body.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Errore anteprima email', error.message);
        }
    };

    const loadCustomBadges = async () => {
        if (state.cache.customBadges && state.cache.customBadges.length) return state.cache.customBadges;
        try {
            const data = await api('get_custom_badges.php');
            state.cache.customBadges = data.badges || [];
            return state.cache.customBadges;
        } catch (error) {
            console.error(error);
            return [];
        }
    };

    const COSM_SLOT_LABELS = {
        frame: 'Cornice',
        profile_fx: 'Effetto profilo',
        name_style: 'Stile nome',
        title: 'Titolo',
        card_theme: 'Tema card',
        chat_flair: 'Effetto chat',
        entrance: 'Ingresso',
        card_sleeve: 'Sleeve GODO!',
        badge: 'Badge (Shop)',
    };
    const COSM_SLOT_ORDER = Object.keys(COSM_SLOT_LABELS);

    const loadCosmeticItems = async () => {
        try {
            const data = await api('cosmetics.php?action=items');
            state.cache.cosmeticItems = Array.isArray(data.items) ? data.items : [];
            return state.cache.cosmeticItems;
        } catch (error) {
            console.error(error);
            return state.cache.cosmeticItems || [];
        }
    };

    const buildCosmeticOptionsHtml = (cosmeticsList, slotFilter = 'all') => {
        const tagOf = (it) => {
            if (it.archived) return ' [Archiviato]';
            if (!it.active) return ' [Nascosto]';
            if (it.pool === 'esclusivo') return it.unlock_rule ? ' [Premio]' : ' [Esclusivo]';
            return '';
        };
        const optionOf = (it) => `<option value="${Number(it.id)}">${escapeHtml(it.name_it)}${escapeHtml(tagOf(it))} · #${Number(it.id)}</option>`;
        if (slotFilter !== 'all') {
            const filtered = cosmeticsList.filter((it) => it.slot === slotFilter);
            return filtered.length
                ? filtered.map(optionOf).join('')
                : '<option value="" disabled selected>Nessun cosmetico in questa categoria</option>';
        }
        const bySlot = new Map();
        COSM_SLOT_ORDER.forEach((s) => bySlot.set(s, []));
        cosmeticsList.forEach((it) => {
            if (!bySlot.has(it.slot)) bySlot.set(it.slot, []);
            bySlot.get(it.slot).push(it);
        });
        let html = '';
        bySlot.forEach((list, slot) => {
            if (!list.length) return;
            html += `<optgroup label="${escapeHtml(COSM_SLOT_LABELS[slot] || slot)}">${list.map(optionOf).join('')}</optgroup>`;
        });
        return html;
    };

    // Tutti i personaggi per i premi: get_characters.php ne dava al massimo 80.
    let characterOptions = [];
    const openMessageForm = async ({ targetUser = '' } = {}) => {
        if (!characterOptions.length) {
            try {
                characterOptions = (await api('characters.php?action=options')).characters || [];
            } catch (e) { console.error(e); }
        }
        const [badgesList, cosmeticsList] = await Promise.all([loadCustomBadges(), loadCosmeticItems()]);
        
        const html = `
            <form id="messageForm" class="admin-form-grid" style="gap: 15px;">
                <div class="admin-field" style="grid-column: span 1;"><label>Destinatari (Target)</label>
                    <select name="target_type" id="msgTargetType" required>
                        <option value="single">Singolo utente</option>
                        <option value="group">Gruppo utenti (nomi separati da virgola)</option>
                        <option value="all">Tutti gli utenti</option>
                        <option value="premium">Utenti premium</option>
                    </select>
                </div>
                <div class="admin-field" id="msgTargetUserField" style="grid-column: span 1;"><label>Username destinatario/i</label>
                    <input name="target_user" id="msgTargetUser" placeholder="Inserisci username..." required>
                </div>
                <div class="admin-field" style="grid-column: span 1;"><label>Categoria</label>
                    <select name="category" required>
                        <option value="system">Notifiche di sistema</option>
                        <option value="changelog">Aggiornamenti e changelog</option>
                        <option value="security">Avvisi di sicurezza / Login</option>
                        <option value="moderation">Moderazione / Segnalazioni</option>
                        <option value="rewards">Ricompense / Punti</option>
                        <option value="special">Eventi speciali</option>
                        <option value="staff">Messaggi Staff</option>
                    </select>
                </div>
                
                <div class="admin-field" style="grid-column: span 1;"><label>Titolo (Italiano)</label>
                    <input name="title_it" placeholder="Titolo in italiano..." required maxlength="100">
                </div>
                <div class="admin-field" style="grid-column: span 1;"><label>Titolo (Inglese)</label>
                    <input name="title_en" placeholder="Titolo in inglese..." required maxlength="100">
                </div>
                
                <div class="admin-field admin-field--full"><label>Contenuto (Italiano)</label>
                    <textarea name="content_it" rows="4" placeholder="Contenuto in italiano..." required></textarea>
                </div>
                <div class="admin-field admin-field--full"><label>Contenuto (Inglese)</label>
                    <textarea name="content_en" rows="4" placeholder="Contenuto in inglese..." required></textarea>
                </div>
                
                <div class="admin-field admin-field--full" style="border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 15px; background: rgba(0,0,0,0.15);">
                    <label style="font-weight: 700; color: #a78bfa; display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; cursor: default;">
                        <span><i class="fa-solid fa-gift me-2"></i>Premi allegati (Opzionale)</span>
                        <button type="button" class="admin-btn admin-btn--small" id="btnAddReward" style="margin:0;"><i class="fa-solid fa-plus"></i> Aggiungi Premio</button>
                    </label>
                    
                    <div id="rewardsListContainer" style="display:flex; flex-direction:column; gap:10px; margin-bottom: 10px;"></div>
                </div>
            </form>
        `;

        openModal('Invia nuovo messaggio', 'Centro Messaggi', html, `<button class="admin-btn" data-admin-close="1">Annulla</button><button class="admin-btn admin-btn--primary" id="sendMessageSubmitBtn"><i class="fa-solid fa-paper-plane"></i> Invia</button>`);
        
        const targetTypeSel = $('#msgTargetType');
        const targetUserField = $('#msgTargetUserField');
        const targetUserInput = $('#msgTargetUser');
        if (targetUser) targetUserInput.value = targetUser;
        
        targetTypeSel.addEventListener('change', () => {
            const val = targetTypeSel.value;
            if (val === 'all' || val === 'premium') {
                targetUserField.style.display = 'none';
                targetUserInput.required = false;
            } else {
                targetUserField.style.display = 'block';
                targetUserInput.required = true;
                if (val === 'group') {
                    targetUserInput.placeholder = 'es. user1, user2, user3';
                } else {
                    targetUserInput.placeholder = 'Inserisci username...';
                }
            }
        });

        const rewardsContainer = $('#rewardsListContainer');
        let rewardIndex = 0;

        $('#btnAddReward').addEventListener('click', () => {
            const index = rewardIndex++;
            const row = document.createElement('div');
            row.className = 'admin-reward-row';
            row.style = 'display: grid; grid-template-columns: 150px 1fr 100px 40px; gap: 10px; align-items: center; background: rgba(255,255,255,0.03); padding: 8px; border-radius: 6px;';
            row.id = `reward-row-${index}`;
            
            const charOptions = characterOptions.map(c => `<option value="${Number(c.id)}">${escapeHtml(c.nome)} · #${Number(c.id)}</option>`).join('');
            const badgeOptions = badgesList.map(b => `<option value="${Number(b.id)}">${escapeHtml(b.name)}</option>`).join('');

            row.innerHTML = `
                <div>
                    <select class="admin-input rew-type" style="padding: 6px 10px;" data-row-idx="${index}">
                        <option value="points">Godos (Punti)</option>
                        <option value="godoshards">Godo Shards</option>
                        <option value="character">Personaggio</option>
                        <option value="badge">Badge</option>
                        <option value="cosmetic">Cosmetico</option>
                        <option value="premium">Premium</option>
                    </select>
                </div>
                <div class="rew-val-container" id="rew-val-container-${index}">
                    <input type="number" class="admin-input rew-val" placeholder="Quantità punti..." required min="1">
                </div>
                <div>
                    <input type="number" class="admin-input rew-qty" value="1" min="1" max="999" required placeholder="Moltiplicatore">
                </div>
                <button type="button" class="admin-btn admin-btn--danger btn-remove-reward" data-row-idx="${index}" style="padding:6px; margin:0;"><i class="fa-solid fa-trash"></i></button>
            `;
            
            rewardsContainer.appendChild(row);
            
            row.querySelector('.btn-remove-reward').addEventListener('click', () => {
                row.remove();
            });

            row.querySelector('.rew-type').addEventListener('change', (e) => {
                const type = e.target.value;
                const valContainer = $(`#rew-val-container-${index}`);
                const qtyInput = row.querySelector('.rew-qty');
                if (qtyInput) {
                    qtyInput.disabled = type === 'cosmetic';
                    if (type === 'cosmetic') qtyInput.value = '1';
                }
                if (type === 'points') {
                    valContainer.innerHTML = `<input type="number" class="admin-input rew-val" placeholder="Quantità punti..." required min="1">`;
                } else if (type === 'godoshards') {
                    valContainer.innerHTML = `<input type="number" class="admin-input rew-val" placeholder="Quantità shards..." required min="1">`;
                } else if (type === 'character') {
                    valContainer.innerHTML = charOptions ? `<select class="admin-input rew-val" required>${charOptions}</select>` : `<input type="number" class="admin-input rew-val" placeholder="ID personaggio..." required min="1">`;
                } else if (type === 'badge') {
                    valContainer.innerHTML = badgeOptions ? `<select class="admin-input rew-val" required>${badgeOptions}</select>` : `<input type="number" class="admin-input rew-val" placeholder="ID badge..." required min="1">`;
                } else if (type === 'cosmetic') {
                    if (cosmeticsList.length) {
                        const slotOpts = `<option value="all">Tutti i tipi</option>` + COSM_SLOT_ORDER.map((s) => `<option value="${s}">${escapeHtml(COSM_SLOT_LABELS[s])}</option>`).join('');
                        valContainer.innerHTML = `<div style="display:grid; grid-template-columns: 140px minmax(0, 1fr); gap: 8px;">
                            <select class="admin-input rew-cosm-slot" aria-label="Tipo cosmetico">${slotOpts}</select>
                            <select class="admin-input rew-val" required>${buildCosmeticOptionsHtml(cosmeticsList, 'all')}</select>
                        </div>`;
                        const slotSel = valContainer.querySelector('.rew-cosm-slot');
                        const itemSel = valContainer.querySelector('.rew-val');
                        slotSel.addEventListener('change', () => {
                            itemSel.innerHTML = buildCosmeticOptionsHtml(cosmeticsList, slotSel.value);
                        });
                    } else {
                        valContainer.innerHTML = `<input type="number" class="admin-input rew-val" placeholder="ID cosmetico..." required min="1">`;
                    }
                } else if (type === 'premium') {
                    valContainer.innerHTML = `<input type="number" class="admin-input rew-val" value="30" placeholder="Giorni..." required min="1">`;
                }
            });
        });

        $('#sendMessageSubmitBtn').addEventListener('click', async () => {
            const form = $('#messageForm');
            if (!form.reportValidity()) return;
            
            const formData = new FormData(form);
            const payload = {
                title_it: formData.get('title_it'),
                title_en: formData.get('title_en'),
                content_it: formData.get('content_it'),
                content_en: formData.get('content_en'),
                category: formData.get('category'),
                target_type: formData.get('target_type'),
                target_user: formData.get('target_user') || '',
                rewards: []
            };

            $$('.admin-reward-row').forEach(row => {
                const type = row.querySelector('.rew-type').value;
                const value = row.querySelector('.rew-val').value;
                const quantity = row.querySelector('.rew-qty').value;
                
                payload.rewards.push({
                    type: type,
                    value: value,
                    quantity: quantity
                });
            });

            const submitBtn = $('#sendMessageSubmitBtn');
            submitBtn.disabled = true;
            submitBtn.innerHTML = `<i class="fa-solid fa-spinner fa-spin me-2"></i>Invio in corso...`;

            try {
                await api('messages.php', { method: 'POST', body: payload });
                closeModal();
                showToast('Messaggio inviato con successo!');
                loadMessages();
            } catch (error) {
                showToast(error.message, true);
                submitBtn.disabled = false;
                submitBtn.innerHTML = `<i class="fa-solid fa-paper-plane"></i> Invia`;
            }
        });
    };

    /* ── Slide della homepage ─────────────────────────────────────────────
       La sezione "Cosa puoi fare su Cripsum" prima era scritta dentro
       home.js: per aggiungere una feature bisognava toccare il codice. Qui si
       creano, si spengono, si riordinano e si cancellano. */

    const loadHomeSlides = async () => {
        const box = $('#homeSlidesTable');
        setLoading(box);

        try {
            const data = await api('get_home_slides.php');
            state.cache.homeSlides = data.slides || [];

            if (data.available === false) {
                box.innerHTML = emptyState('fa-solid fa-database', 'Tabella mancante', data.message || 'Applica la migrazione.');
                return;
            }

            if (!state.cache.homeSlides.length) {
                box.innerHTML = emptyState('fa-solid fa-images', 'Nessuna slide', 'La homepage mostra quelle di riserva. Creane una con «Nuova».');
                return;
            }

            const ultima = state.cache.homeSlides.length - 1;

            box.innerHTML = `
                <table class="admin-table">
                    <thead><tr><th>Slide</th><th>Link</th><th>Stato</th><th>Ordine e azioni</th></tr></thead>
                    <tbody>
                        ${state.cache.homeSlides.map((s, i) => `
                            <tr draggable="true" data-slide-row="${Number(s.id)}">
                                <td data-label="Slide">
                                    <div class="admin-name-cell">
                                        <span class="admin-slide-grip" title="Trascina per riordinare" aria-hidden="true"><i class="fa-solid fa-grip-vertical"></i></span>
                                        ${thumb(s.media, 'fa-solid fa-image')}
                                        <div>
                                            <div class="admin-row-title">${escapeHtml(s.titolo)}</div>
                                            <div class="admin-row-sub">${escapeHtml(s.descrizione || '—')}</div>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="Link"><code>${escapeHtml(s.link || '—')}</code></td>
                                <td data-label="Stato">${s.attiva
                                    ? '<span class="admin-badge admin-badge--success">Attiva</span>'
                                    : '<span class="admin-badge">Spenta</span>'}</td>
                                <td data-label="Ordine e azioni">
                                    <div class="admin-row-actions admin-row-actions--slides">
                                        <button class="admin-btn admin-btn--small" data-slide-up="${Number(s.id)}" ${i === 0 ? 'disabled' : ''} title="Sposta su" aria-label="Sposta su"><i class="fa-solid fa-arrow-up"></i></button>
                                        <button class="admin-btn admin-btn--small" data-slide-down="${Number(s.id)}" ${i === ultima ? 'disabled' : ''} title="Sposta giù" aria-label="Sposta giù"><i class="fa-solid fa-arrow-down"></i></button>
                                        <button class="admin-btn admin-btn--small" data-edit-slide="${Number(s.id)}"><i class="fa-solid fa-pen"></i> Modifica</button>
                                        <button class="admin-btn admin-btn--small admin-btn--danger" data-delete-slide="${Number(s.id)}"><i class="fa-solid fa-trash"></i> Elimina</button>
                                    </div>
                                </td>
                            </tr>`).join('')}
                    </tbody>
                </table>`;

            const find = (id) => state.cache.homeSlides.find((s) => Number(s.id) === Number(id));

            $$('[data-edit-slide]', box).forEach((b) => b.addEventListener('click', () => openHomeSlideForm(find(b.dataset.editSlide))));
            $$('[data-delete-slide]', box).forEach((b) => b.addEventListener('click', () => deleteHomeSlide(Number(b.dataset.deleteSlide), find(b.dataset.deleteSlide)?.titolo)));
            $$('[data-slide-up]', box).forEach((b) => b.addEventListener('click', () => moveHomeSlide(Number(b.dataset.slideUp), -1)));
            $$('[data-slide-down]', box).forEach((b) => b.addEventListener('click', () => moveHomeSlide(Number(b.dataset.slideDown), 1)));

            enableHomeSlidesDrag(box);
        } catch (error) {
            box.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Errore', error.message);
        }
    };

    /**
     * Riordino trascinando le righe.
     *
     * Le frecce restano: il trascinamento HTML5 non esiste sul telefono, e con
     * quindici slide fare tre spostamenti con le frecce e' comunque piu' comodo
     * che tenere premuto.
     *
     * La riga si sposta nel DOM mentre la trascini, cosi' si vede dove andra' a
     * finire; l'ordine si manda al server una volta sola, quando molli.
     */
    /**
     * Riordino trascinando le righe di una tabella: le righe hanno
     * l'attributo `rowAttr` con il loro id, e a fine trascinamento
     * `onOrder` riceve l'elenco completo degli id nel nuovo ordine. Lo usano
     * le slide della home e le sezioni dello shop.
     */
    const enableRowDrag = (box, rowAttr, onOrder) => {
        const corpo = box.querySelector('tbody');
        if (!corpo) return;

        const selector = `[${rowAttr}]`;
        let trascinata = null;
        let ordineIniziale = [];

        const ordineAttuale = () => $$(selector, corpo).map((r) => Number(r.getAttribute(rowAttr)));

        corpo.addEventListener('dragstart', (event) => {
            const riga = event.target.closest(selector);
            if (!riga) return;

            trascinata = riga;
            ordineIniziale = ordineAttuale();
            riga.classList.add('is-dragging');

            // Firefox non avvia il trascinamento se non c'e' niente nel
            // dataTransfer.
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', riga.getAttribute(rowAttr));
        });

        corpo.addEventListener('dragover', (event) => {
            if (!trascinata) return;
            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';

            const sopra = event.target.closest(selector);
            if (!sopra || sopra === trascinata) return;

            // Si guarda se il puntatore e' sopra o sotto la meta' della riga:
            // senza questo, due righe vicine continuerebbero a scambiarsi di
            // posto a ogni pixel di movimento.
            const rect = sopra.getBoundingClientRect();
            const sottoLaMeta = event.clientY > rect.top + rect.height / 2;

            corpo.insertBefore(trascinata, sottoLaMeta ? sopra.nextSibling : sopra);
        });

        corpo.addEventListener('dragend', async () => {
            if (!trascinata) return;

            trascinata.classList.remove('is-dragging');
            trascinata = null;

            const ordine = ordineAttuale();
            if (ordine.join() === ordineIniziale.join()) return;

            await onOrder(ordine);
        });

        // Senza questo il browser rifiuta il rilascio e la riga "torna
        // indietro" con l'animazione di annullamento.
        corpo.addEventListener('drop', (event) => event.preventDefault());
    };

    const enableHomeSlidesDrag = (box) => enableRowDrag(box, 'data-slide-row', async (ordine) => {
        try {
            await api('reorder_home_slides.php', { method: 'POST', body: { order: ordine } });
            showToast('Ordine aggiornato.');
            loadHomeSlides();
        } catch (error) {
            showToast(error.message, true);
            loadHomeSlides();
        }
    });

    /**
     * Sposta una slide di un posto e rimanda su l'ordine completo.
     *
     * Si manda tutta la lista invece dei due id scambiati: il server rinumera
     * da capo e non restano mai due slide sulla stessa posizione.
     */
    const moveHomeSlide = async (id, delta) => {
        const ids = state.cache.homeSlides.map((s) => Number(s.id));
        const from = ids.indexOf(Number(id));
        const to = from + delta;

        if (from < 0 || to < 0 || to >= ids.length) return;

        ids.splice(to, 0, ids.splice(from, 1)[0]);

        try {
            await api('reorder_home_slides.php', { method: 'POST', body: { order: ids } });
            loadHomeSlides();
        } catch (error) {
            showToast(error.message, true);
        }
    };

    const homeSlideFormHtml = (item = {}) => `
        <form id="homeSlideForm" class="admin-form-grid">
            ${item.id ? `<input type="hidden" name="id" value="${Number(item.id)}">` : ''}
            <div class="admin-field admin-field--full">
                <label>Immagine</label>
                ${imageFieldHtml({ name: 'media', value: item.media || '', folder: 'home', placeholder: '/img/waguri.jpeg oppure https://...' })}
            </div>
            <div class="admin-field admin-field--full">
                <label>Link del bottone</label>
                <input name="link" value="${escapeHtml(item.link || '')}" placeholder="/it/lootbox — la versione /en/ viene da sé">
            </div>
            <div class="admin-field"><label>Titolo (IT)</label><input name="titolo" value="${escapeHtml(item.titolo || '')}" required maxlength="120"></div>
            <div class="admin-field"><label>Titolo (EN)</label><input name="titolo_en" value="${escapeHtml(item.titolo_en || '')}" maxlength="120" placeholder="vuoto = usa l'italiano"></div>
            <div class="admin-field"><label>Descrizione (IT)</label><textarea name="descrizione" maxlength="400">${escapeHtml(item.descrizione || '')}</textarea></div>
            <div class="admin-field"><label>Descrizione (EN)</label><textarea name="descrizione_en" maxlength="400" placeholder="vuoto = usa l'italiano">${escapeHtml(item.descrizione_en || '')}</textarea></div>
            <div class="admin-field"><label>Testo bottone (IT)</label><input name="testo_bottone" value="${escapeHtml(item.testo_bottone || '')}" maxlength="60" placeholder="Apri"></div>
            <div class="admin-field"><label>Testo bottone (EN)</label><input name="testo_bottone_en" value="${escapeHtml(item.testo_bottone_en || '')}" maxlength="60" placeholder="Open"></div>
            <div class="admin-field admin-field--full">
                <label><input type="checkbox" name="attiva" value="1" ${item.id && !item.attiva ? '' : 'checked'}> Mostra sulla homepage</label>
            </div>
        </form>`;

    const openHomeSlideForm = (item = null) => {
        openModal(
            item ? 'Modifica slide' : 'Nuova slide',
            item ? `ID ${item.id}` : 'Finisce in fondo, poi la sposti con le frecce',
            homeSlideFormHtml(item || {}),
            '<button class="admin-btn" data-admin-close="1">Annulla</button><button class="admin-btn admin-btn--primary" id="saveHomeSlideBtn">Salva</button>'
        );
        bindImageFields($('#homeSlideForm'));

        $('#saveHomeSlideBtn')?.addEventListener('click', async () => {
            const form = $('#homeSlideForm');
            if (!form) return;

            const payload = Object.fromEntries(new FormData(form).entries());
            // Una casella non spuntata non compare nel FormData: senza questo
            // non si riuscirebbe mai a spegnere una slide.
            payload.attiva = form.querySelector('[name="attiva"]').checked ? 1 : 0;

            try {
                await api('save_home_slide.php', { method: 'POST', body: payload });
                closeModal();
                showToast('Slide salvata.');
                loadHomeSlides();
            } catch (error) {
                showToast(error.message, true);
            }
        });
    };

    const deleteHomeSlide = (id, titolo) => confirmBox(
        'Eliminare la slide?',
        `<p class="admin-muted">«${escapeHtml(titolo || '')}» sparisce dalla homepage. Se vuoi solo toglierla per un po', modificala e togli la spunta invece di eliminarla.</p>`,
        async () => {
            await api('delete_home_slide.php', { method: 'POST', body: { id } });
            showToast('Slide eliminata.');
            loadHomeSlides();
        }
    );

    /* ── Sezioni esterne ──────────────────────────────────────────────
       Le sezioni dello shop stanno in admin-shop.js: si registrano qui e
       usano gli stessi strumenti (api, modali, toast) del resto del
       pannello. */

    const externalSections = {};

    window.CripsumAdmin = {
        role: adminRole,
        api,
        openModal,
        closeModal,
        confirmBox,
        showToast,
        escapeHtml,
        assetUrl,
        thumb,
        setLoading,
        emptyState,
        formatDate,
        enableRowDrag,
        trackUpload,
        discardPendingUploads,
        uploadVideo,
        markModalClean: () => leaveGuard.markClean(),
        getQuery: () => state.q,
        setQuery: (q) => {
            state.q = String(q || '').trim();
            const inp = $('#adminGlobalSearch');
            if (inp) inp.value = state.q;
        },
        getSection: () => state.section,
        switchSection: (name) => switchSection(name),
        describeLog,
        openMessageForm,
        openEmailPreviewModal,
        pagination,
        registerSection: (name, loader) => {
            externalSections[name] = loader;
            if (state.section === name) loader();
        },
    };

    const setDrawerOpen = (open) => {
        const sidebar = $('#adminSidebar');
        const backdrop = $('#adminDrawerBackdrop');
        const toggle = $('#adminDrawerToggle');
        if (!sidebar) return;
        sidebar.classList.toggle('is-drawer-open', open);
        document.body.classList.toggle('admin-drawer-lock', open);
        if (backdrop) backdrop.hidden = !open;
        if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    };

    const switchSection = (section) => {
        if (!section || !$(`[data-section-panel="${section}"]`)) section = 'dashboard';
        state.section = section;
        setDrawerOpen(false);
        $$('[data-admin-nav] button').forEach((b) => b.classList.toggle('is-active', b.dataset.section === section));
        $$('[data-section-panel]').forEach((panel) => panel.classList.toggle('is-active', panel.dataset.sectionPanel === section));
        document.dispatchEvent(new CustomEvent('admin:section', { detail: { section } }));
        if (externalSections[section]) externalSections[section]();
        if (section === 'dashboard') loadDashboard();
        if (section === 'achievements') loadAchievements();
        if (section === 'messages') loadMessages();
        if (section === 'tickets') loadTicketsAdmin();
        if (section === 'homeslides') loadHomeSlides();
        if (section === 'reports') loadReports();
        if (section === 'logs') loadLogs();
    };

    const debounce = (fn, wait = 260) => {
        let t = null;
        return (...args) => { clearTimeout(t); t = setTimeout(() => fn(...args), wait); };
    };

    const reloadCurrent = () => switchSection(state.section);

    document.addEventListener('DOMContentLoaded', () => {
        try {
            initModalInstances();
        closeButtons(document);

            $('#confirmActionBtn')?.addEventListener('click', async () => {
                if (!confirmAction) return;
                const btn = $('#confirmActionBtn');
                btn.disabled = true;
                try { await confirmAction(); confirmModal?.hide(); }
                catch (error) { showToast(error.message, true); }
                finally { btn.disabled = false; confirmAction = null; }
            });

            $$('[data-admin-nav] button').forEach((btn) => {
                btn.addEventListener('click', () => switchSection(btn.dataset.section));
            });

            $('#adminDrawerToggle')?.addEventListener('click', () => {
                const open = !$('#adminSidebar')?.classList.contains('is-drawer-open');
                setDrawerOpen(open);
            });
            $('#adminDrawerClose')?.addEventListener('click', () => setDrawerOpen(false));
            $('#adminDrawerBackdrop')?.addEventListener('click', () => setDrawerOpen(false));
            document.addEventListener('keydown', (ev) => {
                if (ev.key === 'Escape' && $('#adminSidebar')?.classList.contains('is-drawer-open')) {
                    setDrawerOpen(false);
                }
            });

            $('#adminRefreshBtn')?.addEventListener('click', reloadCurrent);
            $('#createAchievementBtn')?.addEventListener('click', () => openAchievementForm());
            $('#createHomeSlideBtn')?.addEventListener('click', () => openHomeSlideForm());
            $('#sendNewMessageBtn')?.addEventListener('click', () => openMessageForm());
            $('#openEmailPreviewBtn')?.addEventListener('click', () => openEmailPreviewModal());
            $('#headerEmailPreviewBtn')?.addEventListener('click', () => openEmailPreviewModal());
            $('#logsCategoryFilter')?.addEventListener('change', () => loadLogs(false));
            $('#reportsSourceFilter')?.addEventListener('change', (e) => { state.reports.source = e.target.value; state.reports.page = 1; loadReports(); });
            $('#reportsStatusFilter')?.addEventListener('change', (e) => { state.reports.status = e.target.value; state.reports.page = 1; loadReports(); });
            $('#ticketsStatusFilterAdmin')?.addEventListener('change', () => { loadTicketsAdmin(); });

            $('#adminGlobalSearch')?.addEventListener('input', debounce((e) => {
                state.q = e.target.value.trim();
                state.achievements.page = state.reports.page = 1;
                if (state.section === 'dashboard') switchSection('users');
                else reloadCurrent();
            }, 300));

            const hashSec = (window.location.hash || '').replace(/^#/, '').trim();
            if (hashSec && hashSec !== 'dashboard' && $(`[data-section-panel="${hashSec}"]`)) {
                switchSection(hashSec);
                api('get_stats.php').then((d) => updateSidebarCounts(d.stats || {})).catch(() => {});
            } else {
                document.dispatchEvent(new CustomEvent('admin:section', { detail: { section: 'dashboard' } }));
                loadDashboard();
            }
        } catch (error) {
            console.error('Admin init error:', error);
            const grid = $('#adminStatsGrid');
            if (grid) {
                grid.innerHTML = `<article class="admin-stat-card admin-stat-card--error"><i class="fa-solid fa-triangle-exclamation"></i><strong>Errore JS</strong><span>${escapeHtml(error.message)}</span></article>`;
            }
            showToast('Errore inizializzazione admin: ' + error.message, true);
        }
    });
})();
