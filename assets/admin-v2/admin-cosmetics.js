/*
 * Pannello admin › Shop Godos (piano § 11, tavola 9): Catalogo, Set,
 * Vetrina, Vendite, Impostazioni.
 *
 * API in /api/admin/cosmetics.php (logica in includes/cosmetics/admin.php).
 * Le anteprime usano gli stessi pezzi dello shop: assets/cosmetics/
 * cosmetics.js (CripsumCosm) e tryon.js (CripsumTryOn, la «Prova» con le
 * viste Profilo e Chat), sulla foto di chi usa il pannello.
 * Prezzi, sconti, pezzi dei Set, attivo, archivio, rimborsi e impostazioni:
 * solo owner (il server lo controlla comunque).
 */
(() => {
    'use strict';

    const A = window.CripsumAdmin;
    if (!A) return;

    const { api, openModal, closeModal, confirmBox, showToast, setLoading, emptyState } = A;
    const e = A.escapeHtml;
    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
    const C = () => window.CripsumCosm;
    const Try = () => window.CripsumTryOn;

    const EP = 'cosmetics.php';
    const get = (action, params = {}) => api(`${EP}?${new URLSearchParams({ action, ...params })}`);
    const post = (action, body = {}) => api(EP, { method: 'POST', body: { action, ...body } });
    const num = (n) => Number(n || 0).toLocaleString('it-IT');
    const coin = (n) => `<span class="cadm-coin"><img src="/img/godos.png" alt="" width="14" height="14">${num(n)}</span>`;

    const RARITY = {
        comune: ['Comune', '#9ca3af'], raro: ['Raro', '#38bdf8'], epico: ['Epico', '#c084fc'],
        leggendario: ['Leggendario', '#fbbf24'], mitico: ['Mitico', '#f4f1ea'],
    };
    const POOL = { permanente: 'Sempre in vendita', rotazione: 'Solo in vetrina', limitato: 'Limitato', esclusivo: 'Si guadagna' };
    const KEYS = { frame: 'f', profile_fx: 'x', name_style: 'n', title: 'ti', card_theme: 'k', chat_flair: 'c', entrance: 'e' };
    const rarityChip = (r) => `<span class="cadm-rar${r === 'mitico' ? ' is-mitico' : ''}" style="--rc:${(RARITY[r] || RARITY.comune)[1]}">${e((RARITY[r] || [r])[0])}</span>`;

    let meta = null;
    let items = null;
    let sets = null;
    let badges = null;
    let tryView = null;

    /* ── Dati ─────────────────────────────────────────────────────────── */

    const box = (name) => $(`[data-cosm-admin="${name}"]`);

    const ensureMeta = async (target) => {
        if (meta) return true;
        const data = await get('meta');
        if (data.ready === false) {
            if (target) target.innerHTML = `<p class="shop-admin-note"><i class="fa-solid fa-circle-info"></i> ${e(data.message)}</p>`;
            return false;
        }
        meta = data.meta;
        const newSet = $('#cosmNewSetBtn');
        if (newSet) newSet.hidden = !meta.owner;
        return true;
    };
    const loadItems = async (force = false) => {
        if (!items || force) items = (await get('items')).items;
        return items;
    };
    const loadSets = async (force = false) => {
        if (!sets || force) sets = (await get('sets')).sets;
        return sets;
    };
    const loadBadges = async () => {
        if (!badges) badges = (await get('badges')).badges;
        return badges;
    };
    const itemById = (id) => (items || []).find((it) => it.id === Number(id));

    /* ── Anteprime ────────────────────────────────────────────────────── */

    const piece = (it) => {
        const p = { i: it.id, t: it.template, r: it.rarity };
        if (it.palette && it.palette.length) p.p = it.palette.join(',');
        if (it.slot === 'title') { p.it = it.name_it || 'Titolo'; p.en = it.name_en || p.it; }
        return p;
    };

    /** Anteprima piccola di un pezzo (tabella, Set, vetrina). */
    const thumb = (it) => {
        const Cs = C();
        if (!Cs || !it) return '<span class="cadm-th"></span>';
        const p = piece(it);
        const me = meta ? meta.me : { avatar_s: '' };
        switch (it.slot) {
            case 'frame': return `<span class="cadm-th">${Cs.avatar(me.avatar_s, 30, p, { lod: 's' })}</span>`;
            case 'name_style': return `<span class="cadm-th cadm-th--txt">${Cs.name('Aa', p, { lite: true })}</span>`;
            case 'title': return `<span class="cadm-th cadm-th--wide">${Cs.title(p, 'it', { small: true })}</span>`;
            case 'card_theme': return `<span class="cadm-th"><span class="cw-swatch cosm-k cadm-swatch" data-ck="${e(it.template)}" data-ck-base style="${Cs.vars(p.p)}"><i class="cosm-k-l"></i></span></span>`;
            case 'chat_flair': return `<span class="cadm-th"><span class="cadm-flair" data-cfl="${e(it.template)}" style="${Cs.vars(p.p)}"><span class="cosm-fl-bubble">Aa</span></span></span>`;
            case 'profile_fx': return '<span class="cadm-th cadm-th--ico"><i class="fa-solid fa-wand-magic-sparkles"></i></span>';
            case 'entrance': return '<span class="cadm-th cadm-th--ico"><i class="fa-solid fa-door-open"></i></span>';
            case 'badge': return it.badge_img ? `<span class="cadm-th"><img src="${e(it.badge_img)}" alt="" width="26" height="26"></span>` : '<span class="cadm-th cadm-th--ico"><i class="fa-solid fa-certificate"></i></span>';
            default: return '<span class="cadm-th"></span>';
        }
    };

    const stopTry = () => { if (tryView) { tryView.destroy(); tryView = null; } };
    // La finestra condivisa del pannello: alla chiusura si ferma l'effetto dell'anteprima.
    document.getElementById('adminModal')?.addEventListener('hidden.bs.modal', stopTry);

    /** L'anteprima grande nella finestra: la «Prova» dello shop con quel look addosso. */
    const drawTry = (target, look, view = 'profile', extra = '') => {
        stopTry();
        if (!target || !Try() || !meta) return;
        target.innerHTML = `<div class="cadm-try"></div>${extra}`;
        tryView = Try().render($('.cadm-try', target), { view, me: meta.me, look, lang: 'it', playEntrance: false });
        C()?.observe(target);
    };

    /* ── Catalogo ─────────────────────────────────────────────────────── */

    const F = { slot: 'all', status: 'all', q: '' };

    const statusBadge = (it) => it.archived ? '<span class="admin-badge">Archiviato</span>'
        : it.active ? '<span class="admin-badge admin-badge--success">Attivo</span>' : '<span class="admin-badge admin-badge--warning">Bozza</span>';

    const renderCatalog = () => {
        const target = box('catalogo');
        if (!target) return;
        const q = F.q.trim().toLowerCase();
        const list = items.filter((it) => (F.slot === 'all' || it.slot === F.slot)
            && (F.status === 'all' || (F.status === 'active' && it.active && !it.archived) || (F.status === 'draft' && !it.active && !it.archived) || (F.status === 'archived' && it.archived))
            && (!q || `${it.name_it} ${it.name_en} ${it.slug} ${it.set ? it.set.name : ''}`.toLowerCase().includes(q)));
        const chips = ['all', ...Object.keys(meta.slots)].map((s) => `<button type="button" class="cadm-chip${F.slot === s ? ' is-on' : ''}" data-cadm-slot="${s}">${e(s === 'all' ? 'Tutti' : meta.slots[s])}</button>`).join('');
        const rows = list.map((it) => `<tr data-cadm-item="${it.id}">
                <td>${thumb(it)}</td>
                <td><b class="cadm-name">${e(it.name_it)}</b><small class="admin-row-sub">${e(it.slug)}${it.set ? ` · Set ${e(it.set.name)}` : ''}</small></td>
                <td>${e(meta.slots[it.slot] || it.slot)}</td>
                <td>${rarityChip(it.rarity)}</td>
                <td class="admin-nowrap">${it.pool === 'esclusivo' ? '<span class="admin-muted">—</span>' : coin(it.price)}</td>
                <td class="admin-nowrap">${e(POOL[it.pool] || it.pool)}${it.stock_total !== null ? `<small class="admin-row-sub">${num(it.stock_left)}/${num(it.stock_total)} rimasti</small>` : ''}</td>
                <td class="admin-nowrap">${num(it.owners)}</td>
                <td class="admin-nowrap">${it.sold.n ? `${num(it.sold.n)} · ${coin(it.sold.godos)}` : '<span class="admin-muted">—</span>'}</td>
                <td>${statusBadge(it)}</td>
                <td><button type="button" class="admin-btn admin-btn--small" data-cadm-edit="${it.id}"><i class="fa-solid fa-pen"></i> Modifica</button></td>
            </tr>`).join('');
        target.innerHTML = `<div class="cadm-bar">
                <div class="cadm-chips" role="group" aria-label="Tipo">${chips}</div>
                <div class="cadm-bar-end">
                    <select data-cadm-status aria-label="Stato"><option value="all">Tutti gli stati</option><option value="active">Attivi</option><option value="draft">Bozze</option><option value="archived">Archiviati</option></select>
                    <input type="search" data-cadm-q placeholder="Cerca un pezzo…" value="${e(F.q)}" aria-label="Cerca">
                </div>
            </div>
            <p class="cadm-count">${num(list.length)} pezzi${list.length !== items.length ? ` su ${num(items.length)}` : ''} · ${num((sets || []).length)} Set</p>
            ${list.length ? `<div class="admin-table-wrap"><table class="admin-table cadm-table"><thead><tr><th></th><th>Pezzo</th><th>Tipo</th><th>Rarità</th><th>Prezzo</th><th>Gruppo</th><th>Lo hanno</th><th>Venduti</th><th>Stato</th><th></th></tr></thead><tbody>${rows}</tbody></table></div>`
                : emptyState('fa-solid fa-magnifying-glass', 'Nessun pezzo', 'Cambia i filtri o la ricerca.')}`;
        $('[data-cadm-status]', target).value = F.status;
        C()?.observe(target);
    };

    const loadCatalog = async () => {
        const target = box('catalogo');
        if (!target) return;
        setLoading(target);
        try {
            if (!(await ensureMeta(target))) return;
            await Promise.all([loadItems(true), loadSets()]);
            renderCatalog();
        } catch (error) {
            target.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Errore del catalogo', error.message);
        }
    };

    document.addEventListener('click', (ev) => {
        const chip = ev.target.closest('[data-cadm-slot]');
        if (chip) { F.slot = chip.dataset.cadmSlot; renderCatalog(); return; }
        const edit = ev.target.closest('[data-cadm-edit]');
        if (edit) { openItem(itemById(edit.dataset.cadmEdit)); return; }
        const row = ev.target.closest('tr[data-cadm-item]');
        if (row && !ev.target.closest('button, a')) openItem(itemById(row.dataset.cadmItem));
    });
    document.addEventListener('change', (ev) => {
        if (ev.target.matches('[data-cadm-status]')) { F.status = ev.target.value; renderCatalog(); }
    });
    let searchTimer = 0;
    document.addEventListener('input', (ev) => {
        if (!ev.target.matches('[data-cadm-q]')) return;
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            F.q = ev.target.value;
            const pos = ev.target.selectionStart;
            renderCatalog();
            const again = $('[data-cadm-q]');
            if (again) { again.focus(); again.setSelectionRange(pos, pos); }
        }, 180);
    });

    /* ── Finestra di un pezzo ─────────────────────────────────────────── */

    const field = (name, label, control, opts = {}) => `<div class="admin-field${opts.full ? ' admin-field--full' : ''}"${opts.hidden ? ' hidden' : ''}${opts.attr || ''}>
        <label for="cadm-${name}">${e(label)}${opts.hint !== undefined ? ` <small class="cadm-hint" data-cadm-hint="${name}">${e(opts.hint)}</small>` : ''}</label>${control}</div>`;
    const toLocal = (v) => (v ? String(v).replace(' ', 'T').slice(0, 16) : '');

    const paletteControl = (palette) => {
        const list = (palette || []).slice(0, 3);
        const pickers = [0, 1, 2].map((i) => `<input type="color" value="${e(list[i] || '#000000')}" data-cadm-pick="${i}" aria-label="Colore ${i + 1}"${list[i] ? '' : ' class="is-empty"'}>`).join('');
        return `<div class="cadm-palette">${pickers}<input id="cadm-palette" name="palette" value="${e(list.join(','))}" placeholder="vuota: i colori del modello" maxlength="30"><button type="button" class="admin-btn admin-btn--small" data-cadm-pal-clear title="Torna ai colori del modello"><i class="fa-solid fa-rotate-left"></i></button></div>`;
    };
    const wirePalette = (form, onChange) => {
        const text = form.elements.palette;
        const sync = () => {
            const list = text.value.split(',').map((c) => c.trim().toLowerCase()).filter((c) => /^#[0-9a-f]{6}$/.test(c)).slice(0, 3);
            $$('[data-cadm-pick]', form).forEach((p, i) => { p.value = list[i] || '#000000'; p.classList.toggle('is-empty', !list[i]); });
        };
        $$('[data-cadm-pick]', form).forEach((p) => p.addEventListener('input', () => {
            const list = text.value.split(',').map((c) => c.trim()).filter((c) => /^#[0-9a-f]{6}$/i.test(c));
            const i = Number(p.dataset.cadmPick);
            while (list.length < i) list.push(p.value);
            list[i] = p.value;
            text.value = list.slice(0, 3).join(',');
            p.classList.remove('is-empty');
            onChange();
        }));
        text.addEventListener('input', () => { sync(); onChange(); });
        $('[data-cadm-pal-clear]', form)?.addEventListener('click', () => { text.value = ''; sync(); onChange(); });
    };

    const openItem = async (it, opts = {}) => {
        if (!(await ensureMeta())) return;
        const owner = meta.owner;
        const isNew = !it;
        const slot0 = it ? it.slot : 'frame';
        const cur = it || { slot: slot0, template: meta.templates[slot0][0], palette: [], rarity: 'comune', name_it: '', name_en: '', desc_it: '', desc_en: '',
            price: (meta.prices[slot0] || {}).comune || 0, pool: 'permanente', unlock_rule: null, stock_total: null, available_from: null, available_until: null, active: false, badge_id: null };
        if (cur.slot === 'badge') await loadBadges();
        const ownerOnly = owner ? '' : ' disabled';
        const opt = (list, value, label = (v) => v) => list.map((v) => `<option value="${e(v)}"${v === value ? ' selected' : ''}>${e(label(v))}</option>`).join('');
        const badgeSelect = () => `<select id="cadm-badge" name="badge_id"${isNew || owner ? '' : ' disabled'}><option value="">— scegli —</option>${(badges || []).map((b) => `<option value="${b.id}"${b.id === cur.badge_id ? ' selected' : ''}>${e(b.name)}</option>`).join('')}</select>`;
        const html = `<form class="cadm-edit" data-cadm-form novalidate>
            <div class="cadm-edit-main admin-form-grid">
                ${isNew ? field('slot', 'Tipo', `<select id="cadm-slot" name="slot">${opt(Object.keys(meta.slots), cur.slot, (s) => meta.slots[s])}</select>`) : ''}
                ${field('name_it', 'Nome IT *', `<input id="cadm-name_it" name="name_it" maxlength="80" value="${e(cur.name_it)}" required>`)}
                ${field('name_en', 'Nome EN', `<input id="cadm-name_en" name="name_en" maxlength="80" value="${e(cur.name_en)}">`)}
                ${field('template', 'Modello', `<select id="cadm-template" name="template">${opt(meta.templates[cur.slot] || [], cur.template)}</select>`)}
                ${field('palette', 'Tavolozza', paletteControl(cur.palette))}
                ${field('rarity', 'Rarità', `<select id="cadm-rarity" name="rarity">${opt(meta.rarities, cur.rarity, (r) => RARITY[r][0])}</select>`)}
                ${field('price', 'Prezzo (Godos)', `<input id="cadm-price" name="price" type="number" min="0" max="1000000" step="50" value="${Number(cur.price) || 0}"${ownerOnly}>`, { hint: '' })}
                ${field('pool', 'Gruppo', `<select id="cadm-pool" name="pool"${ownerOnly}>${opt(meta.pools, cur.pool, (p) => POOL[p] || p)}</select>`)}
                ${field('unlock_rule', 'Come si guadagna', `<select id="cadm-unlock_rule" name="unlock_rule"${ownerOnly}><option value="">— scegli —</option>${meta.rules.map((r) => `<option value="${e(r.key)}"${r.key === cur.unlock_rule ? ' selected' : ''}>${e(r.how)}</option>`).join('')}</select>`, { hidden: cur.pool !== 'esclusivo', attr: ' data-cadm-rule' })}
                ${field('stock_total', 'Pezzi contati', `<input id="cadm-stock_total" name="stock_total" type="number" min="1" placeholder="nessun limite" value="${cur.stock_total ?? ''}"${ownerOnly}>`, { hint: cur.stock_total !== null && !isNew ? `${num(cur.stock_left)} rimasti` : '' })}
                ${field('available_from', 'In vendita dal', `<input id="cadm-available_from" name="available_from" type="datetime-local" value="${e(toLocal(cur.available_from))}"${ownerOnly}>`)}
                ${field('available_until', 'Fino al', `<input id="cadm-available_until" name="available_until" type="datetime-local" value="${e(toLocal(cur.available_until))}"${ownerOnly}>`)}
                ${cur.slot === 'badge' || isNew ? field('badge_id', 'Badge collegato', badgeSelect(), { hidden: cur.slot !== 'badge', attr: ' data-cadm-badge' }) : ''}
                ${field('active', 'Attivo', `<label class="cadm-check"><input id="cadm-active" name="active" type="checkbox"${cur.active ? ' checked' : ''}${ownerOnly}> Si vede nello shop</label>`)}
                ${field('desc_it', 'Descrizione IT', `<textarea id="cadm-desc_it" name="desc_it" maxlength="240" rows="2">${e(cur.desc_it)}</textarea>`, { full: true })}
                ${field('desc_en', 'Descrizione EN', `<textarea id="cadm-desc_en" name="desc_en" maxlength="240" rows="2">${e(cur.desc_en)}</textarea>`, { full: true })}
            </div>
            <div class="cadm-preview" data-cadm-preview aria-label="Anteprima"></div>
        </form>`;
        const footer = `${owner ? '' : '<span class="cadm-foot-note"><i class="fa-solid fa-shield-halved"></i> Prezzo, attivazione e rimborsi: solo owner</span>'}
            ${!isNew ? '<button type="button" class="admin-btn" data-cadm-dup><i class="fa-regular fa-copy"></i> Duplica come variante</button>' : ''}
            ${!isNew && owner ? `<button type="button" class="admin-btn${cur.archived ? '' : ' admin-btn--danger'}" data-cadm-arch>${cur.archived ? '<i class="fa-solid fa-box-open"></i> Ripristina' : '<i class="fa-solid fa-box-archive"></i> Archivia'}</button>` : ''}
            <button type="button" class="admin-btn" data-admin-close="1">Annulla</button>
            <button type="button" class="admin-btn admin-btn--primary" data-cadm-save><i class="fa-solid fa-floppy-disk"></i> Salva</button>`;
        openModal(isNew ? 'Nuovo pezzo' : `Modifica · ${cur.name_it}`, isNew ? (owner ? 'Lo crei spento: accendilo quando è pronto.' : 'Si crea come bozza: l\'owner lo accende.')
            : `slug ${cur.slug}${cur.set ? ` · nel Set ${cur.set.name}` : ''}`, html, footer);

        const form = $('#adminModalBody [data-cadm-form]');
        const read = () => {
            const fd = new FormData(form);
            const slot = isNew ? fd.get('slot') : cur.slot;
            const palette = String(fd.get('palette') || '').split(',').map((c) => c.trim().toLowerCase()).filter((c) => /^#[0-9a-f]{6}$/.test(c)).slice(0, 3);
            const badge = (badges || []).find((b) => b.id === Number(fd.get('badge_id')));
            return { id: cur.id, slot, template: String(fd.get('template') || ''), palette, rarity: String(fd.get('rarity') || 'comune'),
                name_it: String(fd.get('name_it') || '').trim() || 'Senza nome', name_en: String(fd.get('name_en') || '').trim(), badge_img: badge ? badge.img : cur.badge_img };
        };
        const hint = () => {
            const it2 = read();
            const s = meta.prices[it2.slot] || {};
            const h = $('[data-cadm-hint="price"]', form);
            if (h) h.textContent = s[it2.rarity] ? `· consigliato ${num(s[it2.rarity])}` : '· rarità insolita per questo tipo';
        };
        const preview = () => {
            const it2 = read();
            const target = $('[data-cadm-preview]', form);
            if (it2.slot === 'badge') {
                stopTry();
                target.innerHTML = it2.badge_img ? `<div class="cadm-badge-prev"><img src="${e(it2.badge_img)}" alt="" width="96" height="96"><span><img src="${e(it2.badge_img)}" alt="" width="32" height="32"><img src="${e(it2.badge_img)}" alt="" width="18" height="18"></span><small>Accanto al nome in chat e nelle classifiche</small></div>`
                    : emptyState('fa-solid fa-certificate', 'Scegli il badge', 'Il pezzo mostra l\'immagine del badge collegato.');
                return;
            }
            const p = piece(it2);
            const sizes = it2.slot === 'frame' ? `<div class="cadm-sizes">${C().avatar(meta.me.avatar, 64, p, { lod: 'm' })}${C().avatar(meta.me.avatar_s, 40, p, { lod: 's' })}${C().avatar(meta.me.avatar_s, 28, p, { lod: 's' })}<small>L · M · S sulla tua foto</small></div>` : '';
            drawTry(target, { [KEYS[it2.slot]]: p }, it2.slot === 'chat_flair' ? 'chat' : 'profile', sizes);
        };
        const refreshAll = () => { hint(); preview(); };

        wirePalette(form, preview);
        form.addEventListener('input', (ev) => { if (ev.target.name !== 'palette') refreshAll(); });
        form.addEventListener('change', async (ev) => {
            if (ev.target.name === 'pool') $('[data-cadm-rule]', form).hidden = ev.target.value !== 'esclusivo';
            if (ev.target.name === 'slot') {
                const slot = ev.target.value;
                form.elements.template.innerHTML = opt(meta.templates[slot] || [], (meta.templates[slot] || [])[0]);
                const b = $('[data-cadm-badge]', form);
                if (slot === 'badge') {
                    await loadBadges();
                    if (b) { b.hidden = false; $('select', b).innerHTML = `<option value="">— scegli —</option>${badges.map((x) => `<option value="${x.id}">${e(x.name)}</option>`).join('')}`; }
                } else if (b) b.hidden = true;
                const s = meta.prices[slot] || {};
                if (s[form.elements.rarity.value]) form.elements.price.value = s[form.elements.rarity.value];
            }
            refreshAll();
        });
        refreshAll();
        if (opts.focus) form.elements[opts.focus]?.focus();

        $('[data-cadm-save]')?.addEventListener('click', async (ev) => {
            const btn = ev.currentTarget;
            const fd = new FormData(form);
            const body = { id: cur.id || 0, template: fd.get('template'), palette: fd.get('palette'), rarity: fd.get('rarity'),
                name_it: fd.get('name_it'), name_en: fd.get('name_en'), desc_it: fd.get('desc_it'), desc_en: fd.get('desc_en') };
            if (isNew) { body.slot = fd.get('slot'); body.badge_id = fd.get('badge_id') || ''; }
            if (owner) Object.assign(body, { price: fd.get('price'), pool: fd.get('pool'), unlock_rule: fd.get('unlock_rule') || '', stock_total: fd.get('stock_total'),
                available_from: fd.get('available_from'), available_until: fd.get('available_until'), active: form.elements.active.checked ? 1 : 0,
                ...(cur.slot === 'badge' || body.slot === 'badge' ? { badge_id: fd.get('badge_id') || '' } : {}) });
            btn.disabled = true;
            try {
                const res = await post('item_save', body);
                closeModal();
                showToast(res.message || 'Salvato.');
                await loadItems(true);
                renderCatalog();
            } catch (error) {
                showToast(error.message, true);
            } finally {
                btn.disabled = false;
            }
        });
        $('[data-cadm-dup]')?.addEventListener('click', async () => {
            try {
                const res = await post('item_duplicate', { id: cur.id });
                showToast(res.message);
                await loadItems(true);
                renderCatalog();
                openItem(itemById(res.id), { focus: 'name_it' });
            } catch (error) {
                showToast(error.message, true);
            }
        });
        $('[data-cadm-arch]')?.addEventListener('click', () => {
            const archiving = !cur.archived;
            confirmBox(archiving ? 'Archiviare il pezzo?' : 'Ripristinare il pezzo?',
                archiving ? `<p class="admin-muted">«${e(cur.name_it)}» non si vende più e sparisce dal catalogo. Chi ce l'ha lo tiene e lo usa (${num(cur.owners)} persone).</p>`
                    : `<p class="admin-muted">«${e(cur.name_it)}» torna nel catalogo come prima.</p>`,
                async () => {
                    const res = await post('item_archive', { id: cur.id, archived: archiving ? 1 : 0 });
                    closeModal();
                    showToast(res.message);
                    await loadItems(true);
                    renderCatalog();
                });
        });
    };

    /* ── Set ──────────────────────────────────────────────────────────── */

    const emblem = (slug, size = 40) => `<img class="cadm-emblem" src="/img/shopgodos/set-${e(slug)}.svg" alt="" width="${size}" height="${size}">`;

    const renderSets = () => {
        const target = box('set');
        if (!target) return;
        target.innerHTML = `<div class="cadm-sets">${sets.map((s) => `<button type="button" class="cadm-set${s.active && !s.archived ? '' : ' is-off'}" data-cadm-set="${s.id}">
                <span class="cadm-set-head">${emblem(s.emblem)}<span><b>${e(s.name_it)}</b>${rarityChip(s.rarity)}</span></span>
                <span class="cadm-set-pieces">${s.pieces.map((id) => thumb(itemById(id))).join('')}</span>
                <span class="cadm-set-meta"><span>−${num(s.discount_pct)}%</span><span>${num(s.complete)} con il Set completo</span><span>${s.sold.n ? `${num(s.sold.n)} venduti · ${num(s.sold.godos)} Godos` : 'mai venduto'}</span>${s.archived ? '<span class="admin-badge">Archiviato</span>' : s.active ? '' : '<span class="admin-badge admin-badge--warning">Spento</span>'}</span>
            </button>`).join('')}</div>`;
        C()?.observe(target);
    };

    const loadSetsSection = async () => {
        const target = box('set');
        if (!target) return;
        setLoading(target);
        try {
            if (!(await ensureMeta(target))) return;
            await Promise.all([loadItems(), loadSets(true)]);
            renderSets();
        } catch (error) {
            target.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Errore dei Set', error.message);
        }
    };

    const openSet = async (set) => {
        if (!(await ensureMeta())) return;
        await loadItems();
        const owner = meta.owner;
        const isNew = !set;
        const cur = set || { name_it: '', name_en: '', desc_it: '', desc_en: '', rarity: 'epico', palette: [], discount_pct: 20, pool: 'rotazione', emblem: 'generico',
            active: false, pieces: [], available_from: null, available_until: null };
        let pieces = cur.pieces.slice();
        const ownerOnly = owner ? '' : ' disabled';
        const opt = (list, value, label = (v) => v) => list.map((v) => `<option value="${e(v)}"${v === value ? ' selected' : ''}>${e(label(v))}</option>`).join('');
        const piecesHtml = () => pieces.map((id, i) => {
            const it = itemById(id);
            return `<li class="cadm-piece">${thumb(it)}<span><b>${e(it ? it.name_it : '#' + id)}</b><small>${e(it ? meta.slots[it.slot] : '')} · ${it ? coin(it.price) : ''}</small></span>
                ${owner ? `<span class="cadm-piece-act"><button type="button" class="admin-btn admin-btn--small" data-cadm-up="${i}" aria-label="Su"${i === 0 ? ' disabled' : ''}><i class="fa-solid fa-arrow-up"></i></button>
                <button type="button" class="admin-btn admin-btn--small" data-cadm-rm="${i}" aria-label="Togli"><i class="fa-solid fa-xmark"></i></button></span>` : ''}</li>`;
        }).join('');
        const addable = () => items.filter((it) => !it.archived && it.slot !== 'badge' && (!it.set || it.set.id === cur.id) && !pieces.includes(it.id)
            && !pieces.some((p) => (itemById(p) || {}).slot === it.slot));
        const html = `<form class="cadm-edit" data-cadm-setform novalidate>
            <div class="cadm-edit-main admin-form-grid">
                ${field('s-name_it', 'Nome IT *', `<input id="cadm-s-name_it" name="name_it" maxlength="80" value="${e(cur.name_it)}" required>`)}
                ${field('s-name_en', 'Nome EN', `<input id="cadm-s-name_en" name="name_en" maxlength="80" value="${e(cur.name_en)}">`)}
                ${field('s-rarity', 'Rarità', `<select id="cadm-s-rarity" name="rarity">${opt(meta.rarities, cur.rarity, (r) => RARITY[r][0])}</select>`)}
                ${field('s-emblem', 'Emblema', `<div class="cadm-emblem-pick"><select id="cadm-s-emblem" name="emblem">${opt(meta.emblems, cur.emblem)}</select><span data-cadm-emb>${emblem(cur.emblem, 34)}</span></div>`)}
                ${field('palette', 'Tavolozza', paletteControl(cur.palette))}
                ${field('s-discount', 'Sconto del Set (%)', `<input id="cadm-s-discount" name="discount_pct" type="number" min="0" max="60" value="${Number(cur.discount_pct)}"${ownerOnly}>`)}
                ${field('s-pool', 'Gruppo', `<select id="cadm-s-pool" name="pool"${ownerOnly}>${opt(meta.set_pools, cur.pool, (p) => POOL[p] || p)}</select>`)}
                ${field('s-active', 'Attivo', `<label class="cadm-check"><input id="cadm-s-active" name="active" type="checkbox"${cur.active ? ' checked' : ''}${ownerOnly}> Si vede nello shop</label>`)}
                ${field('s-from', 'In vendita dal', `<input id="cadm-s-from" name="available_from" type="datetime-local" value="${e(toLocal(cur.available_from))}"${ownerOnly}>`)}
                ${field('s-until', 'Fino al', `<input id="cadm-s-until" name="available_until" type="datetime-local" value="${e(toLocal(cur.available_until))}"${ownerOnly}>`)}
                ${field('s-desc_it', 'Descrizione IT', `<textarea id="cadm-s-desc_it" name="desc_it" maxlength="240" rows="2">${e(cur.desc_it)}</textarea>`, { full: true })}
                ${field('s-desc_en', 'Descrizione EN', `<textarea id="cadm-s-desc_en" name="desc_en" maxlength="240" rows="2">${e(cur.desc_en)}</textarea>`, { full: true })}
                <div class="admin-field admin-field--full"><label>Pezzi (uno per tipo, da 2 a 7)</label><ul class="cadm-pieces" data-cadm-pieces>${piecesHtml()}</ul>
                    ${owner ? '<select data-cadm-add aria-label="Aggiungi un pezzo"></select>' : '<small class="admin-muted">I pezzi del Set li cambia l\'owner.</small>'}</div>
            </div>
            <div class="cadm-preview" data-cadm-preview aria-label="Anteprima del Set intero"></div>
        </form>`;
        openModal(isNew ? 'Nuovo Set' : `Set · ${cur.name_it}`, isNew ? 'Lo crei spento: accendilo quando è pronto.' : `slug ${cur.slug} · ${num(cur.complete)} persone lo hanno completo`, html,
            `${owner ? '' : '<span class="cadm-foot-note"><i class="fa-solid fa-shield-halved"></i> Sconto e pezzi: solo owner</span>'}
            <button type="button" class="admin-btn" data-admin-close="1">Annulla</button><button type="button" class="admin-btn admin-btn--primary" data-cadm-setsave><i class="fa-solid fa-floppy-disk"></i> Salva</button>`);
        const form = $('#adminModalBody [data-cadm-setform]');
        const preview = () => {
            const look = {};
            pieces.map(itemById).filter(Boolean).forEach((it) => { if (KEYS[it.slot]) look[KEYS[it.slot]] = piece(it); });
            if (pieces.length) { look.s = 'anteprima'; look.m = form.elements.emblem.value; }
            drawTry($('[data-cadm-preview]', form), look);
        };
        const redrawPieces = () => {
            $('[data-cadm-pieces]', form).innerHTML = piecesHtml();
            const add = $('[data-cadm-add]', form);
            if (add) add.innerHTML = `<option value="">+ Aggiungi un pezzo…</option>${addable().map((it) => `<option value="${it.id}">${e(meta.slots[it.slot])} · ${e(it.name_it)}</option>`).join('')}`;
            C()?.observe(form);
            preview();
        };
        wirePalette(form, preview);
        form.addEventListener('change', (ev) => {
            if (ev.target.matches('[data-cadm-add]') && ev.target.value) { pieces.push(Number(ev.target.value)); redrawPieces(); return; }
            if (ev.target.name === 'emblem') $('[data-cadm-emb]', form).innerHTML = emblem(ev.target.value, 34);
            preview();
        });
        form.addEventListener('click', (ev) => {
            const up = ev.target.closest('[data-cadm-up]');
            const rm = ev.target.closest('[data-cadm-rm]');
            if (up) { const i = Number(up.dataset.cadmUp); [pieces[i - 1], pieces[i]] = [pieces[i], pieces[i - 1]]; redrawPieces(); }
            if (rm) { pieces.splice(Number(rm.dataset.cadmRm), 1); redrawPieces(); }
        });
        redrawPieces();
        $('[data-cadm-setsave]')?.addEventListener('click', async (ev) => {
            const btn = ev.currentTarget;
            const fd = new FormData(form);
            const body = { id: cur.id || 0, name_it: fd.get('name_it'), name_en: fd.get('name_en'), desc_it: fd.get('desc_it'), desc_en: fd.get('desc_en'),
                rarity: fd.get('rarity'), emblem: fd.get('emblem'), palette: fd.get('palette') };
            if (owner) Object.assign(body, { discount_pct: fd.get('discount_pct'), pool: fd.get('pool'), active: form.elements.active.checked ? 1 : 0,
                available_from: fd.get('available_from'), available_until: fd.get('available_until'), pieces });
            btn.disabled = true;
            try {
                const res = await post('set_save', body);
                closeModal();
                showToast(res.message || 'Set salvato.');
                await Promise.all([loadSets(true), loadItems(true)]);
                renderSets();
            } catch (error) {
                showToast(error.message, true);
            } finally {
                btn.disabled = false;
            }
        });
    };

    document.addEventListener('click', (ev) => {
        const s = ev.target.closest('[data-cadm-set]');
        if (s) openSet((sets || []).find((x) => x.id === Number(s.dataset.cadmSet)));
    });

    /* ── Vetrina ──────────────────────────────────────────────────────── */

    const weekLabel = (w) => new Date(w + 'T12:00:00').toLocaleDateString('it-IT', { day: 'numeric', month: 'short' });
    const fmtLeft = (sec) => {
        const s = Math.max(0, sec);
        const d = Math.floor(s / 86400), h = Math.floor((s % 86400) / 3600), m = Math.floor((s % 3600) / 60), x = s % 60;
        const p = (n) => String(n).padStart(2, '0');
        return `${d ? d + 'g ' : ''}${p(h)}:${p(m)}:${p(x)}`;
    };
    let weeks = null;
    let clockTimer = 0;
    let showAllPast = false;

    const renderCalendar = () => {
        const target = box('vetrina');
        if (!target) return;
        const st = meta.settings;
        // Lo storico: le ultime 2 settimane con una vetrina, le altre a richiesta; quelle vuote (prima dello shop) in una riga.
        const past = weeks.filter((w) => w.state === 'past');
        const pastFull = past.filter((w) => w.sets.length || w.items.length);
        const pastShown = showAllPast ? pastFull : pastFull.slice(-2);
        const hidden = pastFull.length - pastShown.length;
        const emptyPast = past.length - pastFull.length;
        const head = (hidden ? `<button type="button" class="admin-btn admin-btn--small cadm-pastall" data-cadm-pastall><i class="fa-solid fa-clock-rotate-left"></i> Mostra lo storico (altre ${num(hidden)} settimane)</button>` : '')
            + (emptyPast && !hidden ? `<p class="cadm-pastnote">${pastFull.length ? `Prima: ${num(emptyPast)} settimane senza vetrina.` : 'Ancora nessuno storico: la prima vetrina è quella in corso.'}</p>` : '');
        const rows = head + [...pastShown, ...weeks.filter((w) => w.state !== 'past')].map((w) => {
            const deal = w.items.find((it) => it.discount > 0);
            const state = w.state === 'past' ? 'storico' : w.state === 'current' ? `in corso · cambia tra <span data-cadm-clock>${fmtLeft(meta.week.ends_at - Math.floor(Date.now() / 1000))}</span>`
                : w.mode === 'manuale' ? 'fissata a mano' : 'anteprima automatica';
            const tag = w.state === 'past' ? '<span class="admin-badge">Sola lettura</span>' : w.state === 'current' ? '<span class="admin-badge admin-badge--success">In corso</span>'
                : w.mode === 'manuale' ? '<span class="admin-badge admin-badge--warning">Fissata</span>' : '<span class="admin-badge">Automatica</span>';
            const actions = w.state !== 'future' ? '' : w.mode === 'manuale'
                ? `<button type="button" class="admin-btn admin-btn--small" data-cadm-fix="${w.week}">Modifica</button><button type="button" class="admin-btn admin-btn--small" data-cadm-auto="${w.week}">Torna automatica</button>`
                : `<button type="button" class="admin-btn admin-btn--small" data-cadm-fix="${w.week}">Fissa a mano</button>`;
            const empty = !w.sets.length && !w.items.length;
            return `<div class="cadm-week is-${w.state}${w.mode === 'manuale' ? ' is-manual' : ''}">
                <div class="cadm-week-when"><b>Settimana del ${e(weekLabel(w.week))}</b><small>${state}</small></div>
                <div class="cadm-week-what">${empty ? `<span class="admin-muted">${w.state === 'past' ? 'Nessuna vetrina (lo shop non c\'era ancora)' : 'Vuota'}</span>`
                    : `${w.sets.map((s) => `<span class="cadm-week-set" title="Set ${e(s.name)}">${emblem(s.emblem, 30)}</span>`).join('')}<span class="cadm-week-items">${w.items.slice(0, 8).map((it) => thumb(Object.assign({}, it, { name_it: it.name }))).join('')}</span>
                    <small>${num(w.sets.length)} Set · ${num(w.items.length)} pezzi · ${deal ? `affare: ${e(deal.name)} −${deal.discount}%` : 'nessun affare'}${w.note ? ` · «${e(w.note)}»` : ''}</small>`}
                    ${w.warnings.length ? `<p class="cadm-warn"><i class="fa-solid fa-triangle-exclamation"></i> ${w.warnings.map(e).join(' · ')}</p>` : ''}</div>
                <div class="cadm-week-act">${tag}${actions}</div>
            </div>`;
        }).join('');
        target.innerHTML = `<div class="cadm-weeks">${rows}</div>
            <p class="cadm-how"><b>Come sceglie da sola:</b> ${num(st.vetrina_set)} Set (al massimo ${num(st.mitici_set)} Mitico) che non si vedono da ${num(st.pausa_set)} settimane,
            ${num(st.vetrina_pezzi)} pezzi singoli che non si vedono da ${num(st.pausa_pezzi)} (1 Mitico, 3 Leggendari, il resto Epici; al massimo 2 per tipo)${st.affare_sconto ? `, un affare −${num(st.affare_sconto)}%` : ''}.
            Più un pezzo manca, più è probabile che torni. Stesso seme per settimana: l'anteprima è quello che uscirà, se nel frattempo non cambiano catalogo o impostazioni.</p>`;
        C()?.observe(target);
        clearInterval(clockTimer);
        clockTimer = setInterval(() => {
            const el = $('[data-cadm-clock]');
            if (!el) { clearInterval(clockTimer); return; }
            el.textContent = fmtLeft(meta.week.ends_at - Math.floor(Date.now() / 1000));
        }, 1000);
    };

    const loadCalendar = async () => {
        const target = box('vetrina');
        if (!target) return;
        setLoading(target, 6);
        try {
            if (!(await ensureMeta(target))) return;
            await Promise.all([loadItems(), loadSets()]);
            weeks = (await get('calendar')).weeks;
            renderCalendar();
        } catch (error) {
            target.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Errore della vetrina', error.message);
        }
    };

    const openFix = (week) => {
        const w = weeks.find((x) => x.week === week);
        if (!w) return;
        let chosen = w.items.map((it) => ({ id: it.id, discount: it.discount }));
        const eligibleSets = sets.filter((s) => s.active && !s.archived && s.pieces.length);
        const eligibleItems = items.filter((it) => it.active && !it.archived && !it.set && it.pool !== 'esclusivo');
        const chosenHtml = () => chosen.map((c, i) => {
            const it = itemById(c.id);
            return `<li class="cadm-piece">${thumb(it)}<span><b>${e(it ? it.name_it : '#' + c.id)}</b><small>${it ? e(meta.slots[it.slot]) + ' · ' + rarityChip(it.rarity) : ''}</small></span>
                <label class="cadm-disc">sconto <input type="number" min="0" max="90" value="${c.discount}" data-cadm-disc="${i}" aria-label="Sconto">%</label>
                <button type="button" class="admin-btn admin-btn--small" data-cadm-rmi="${i}" aria-label="Togli"><i class="fa-solid fa-xmark"></i></button></li>`;
        }).join('');
        const html = `<form class="cadm-fix" data-cadm-fixform novalidate>
            <div class="admin-field admin-field--full"><label>Set in vetrina</label><div class="cadm-fix-sets">${eligibleSets.map((s) => `<label class="cadm-check cadm-fix-set"><input type="checkbox" name="sets" value="${s.id}"${w.sets.some((x) => x.id === s.id) ? ' checked' : ''}>${emblem(s.emblem, 24)} ${e(s.name_it)} ${rarityChip(s.rarity)}</label>`).join('')}</div></div>
            <div class="admin-field admin-field--full"><label>Pezzi singoli (l'affare è quello con lo sconto)</label><ul class="cadm-pieces" data-cadm-chosen>${chosenHtml()}</ul>
                <select data-cadm-addi aria-label="Aggiungi un pezzo"></select></div>
            ${field('note', 'Nota (solo per lo staff)', `<input id="cadm-note" name="note" maxlength="200" value="${e(w.note || '')}" placeholder="es. settimana di Natale">`, { full: true })}
        </form>`;
        openModal(`Fissa a mano · settimana del ${weekLabel(week)}`, w.mode === 'manuale' ? 'Fissata a mano: non si rigenera più da sola.' : 'Parte dall\'anteprima automatica: cambia quello che vuoi.', html,
            '<button type="button" class="admin-btn" data-admin-close="1">Annulla</button><button type="button" class="admin-btn admin-btn--primary" data-cadm-fixsave><i class="fa-solid fa-thumbtack"></i> Fissa questa settimana</button>');
        const form = $('#adminModalBody [data-cadm-fixform]');
        const redraw = () => {
            $('[data-cadm-chosen]', form).innerHTML = chosenHtml();
            $('[data-cadm-addi]', form).innerHTML = `<option value="">+ Aggiungi un pezzo…</option>${eligibleItems.filter((it) => !chosen.some((c) => c.id === it.id))
                .map((it) => `<option value="${it.id}">${e(RARITY[it.rarity][0])} · ${e(meta.slots[it.slot])} · ${e(it.name_it)}</option>`).join('')}`;
            C()?.observe(form);
        };
        form.addEventListener('change', (ev) => {
            if (ev.target.matches('[data-cadm-addi]') && ev.target.value) { chosen.push({ id: Number(ev.target.value), discount: 0 }); redraw(); }
        });
        form.addEventListener('input', (ev) => {
            if (ev.target.matches('[data-cadm-disc]')) chosen[Number(ev.target.dataset.cadmDisc)].discount = Math.max(0, Math.min(90, Number(ev.target.value) || 0));
        });
        form.addEventListener('click', (ev) => {
            const rm = ev.target.closest('[data-cadm-rmi]');
            if (rm) { chosen.splice(Number(rm.dataset.cadmRmi), 1); redraw(); }
        });
        redraw();
        $('[data-cadm-fixsave]')?.addEventListener('click', async (ev) => {
            const btn = ev.currentTarget;
            btn.disabled = true;
            try {
                const res = await post('week_fix', { week, sets: $$('input[name="sets"]:checked', form).map((i) => Number(i.value)), items: chosen, note: form.elements.note.value });
                closeModal();
                showToast(res.message);
                loadCalendar();
            } catch (error) {
                showToast(error.message, true);
            } finally {
                btn.disabled = false;
            }
        });
    };

    document.addEventListener('click', (ev) => {
        if (ev.target.closest('[data-cadm-pastall]')) { showAllPast = true; renderCalendar(); return; }
        const fix = ev.target.closest('[data-cadm-fix]');
        if (fix) { openFix(fix.dataset.cadmFix); return; }
        const auto = ev.target.closest('[data-cadm-auto]');
        if (auto) {
            confirmBox('Tornare automatica?', `<p class="admin-muted">La settimana del ${e(weekLabel(auto.dataset.cadmAuto))} si sceglierà da sola quando arriva (vedi l'anteprima).</p>`, async () => {
                const res = await post('week_auto', { week: auto.dataset.cadmAuto });
                showToast(res.message);
                loadCalendar();
            });
        }
    });

    /* ── Vendite ──────────────────────────────────────────────────────── */

    let salesQ = '';
    const loadSales = async () => {
        const target = box('vendite');
        if (!target) return;
        setLoading(target);
        try {
            if (!(await ensureMeta(target))) return;
            const s = (await get('sales', salesQ ? { q: salesQ } : {})).sales;
            const maxW = Math.max(1, ...s.weeks.map((w) => w.godos));
            target.innerHTML = `<div class="cadm-cards">
                    <div class="cadm-card"><small>Incasso</small><b>${coin(s.total.godos)}</b></div>
                    <div class="cadm-card"><small>Acquisti</small><b>${num(s.total.n)}</b></div>
                    <div class="cadm-card"><small>Clienti</small><b>${num(s.total.buyers)}</b></div>
                    <div class="cadm-card"><small>Rimborsati</small><b>${num(s.refunded.n)}</b><span class="admin-row-sub">${num(s.refunded.godos)} Godos</span></div>
                </div>
                <div class="cadm-split">
                    <div><h4 class="cadm-h">Per settimana</h4>${s.weeks.length ? `<ul class="cadm-bars">${s.weeks.map((w) => `<li><span>${e(weekLabel(w.week))}</span><i style="--w:${Math.round((w.godos / maxW) * 100)}%"></i><b>${num(w.godos)}</b><small>${num(w.n)}</small></li>`).join('')}</ul>` : '<p class="admin-muted">Ancora nessuna vendita.</p>'}</div>
                    <div><h4 class="cadm-h">I più venduti</h4>${s.top.length ? `<ol class="cadm-top">${s.top.map((t) => `<li><b>${e(t.name)}</b><span>${num(t.n)} · ${coin(t.godos)}</span></li>`).join('')}</ol>` : '<p class="admin-muted">—</p>'}</div>
                </div>
                <div class="cadm-bar"><h4 class="cadm-h">Ultimi acquisti</h4><div class="cadm-bar-end"><input type="search" data-cadm-sq placeholder="Cerca un utente…" value="${e(salesQ)}" aria-label="Cerca un utente"></div></div>
                ${s.recent.length ? `<div class="admin-table-wrap"><table class="admin-table cadm-table"><thead><tr><th>#</th><th>Quando</th><th>Chi</th><th>Cosa</th><th>Pagato</th><th></th></tr></thead><tbody>
                ${s.recent.map((p) => `<tr${p.refunded_at ? ' class="is-refunded"' : ''}><td>${p.id}</td><td class="admin-nowrap">${e(A.formatDate ? A.formatDate(p.created_at) : p.created_at)}</td>
                    <td>@${e(p.username)}</td><td>${e(p.name)}${p.discount ? ` <small class="admin-muted">−${p.discount}%</small>` : ''}</td><td class="admin-nowrap">${coin(p.price)}</td>
                    <td>${p.refunded_at ? `<span class="admin-badge">Rimborsato${p.refunded_by ? ' da @' + e(p.refunded_by) : ''}</span>` : meta.owner ? `<button type="button" class="admin-btn admin-btn--small admin-btn--danger" data-cadm-refund="${p.id}" data-who="${e(p.username)}" data-what="${e(p.name)}" data-godos="${p.price}">Rimborsa</button>` : ''}</td></tr>`).join('')}
                </tbody></table></div>` : emptyState('fa-solid fa-receipt', 'Nessun acquisto', salesQ ? 'Nessun acquisto per questa ricerca.' : 'Qui compaiono gli acquisti dello Shop Godos.')}`;
        } catch (error) {
            target.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Errore delle vendite', error.message);
        }
    };
    let salesTimer = 0;
    document.addEventListener('input', (ev) => {
        if (!ev.target.matches('[data-cadm-sq]')) return;
        clearTimeout(salesTimer);
        salesTimer = setTimeout(async () => {
            salesQ = ev.target.value.trim();
            await loadSales();
            const again = $('[data-cadm-sq]');
            if (again) { again.focus(); again.setSelectionRange(again.value.length, again.value.length); }
        }, 300);
    });
    document.addEventListener('click', (ev) => {
        const r = ev.target.closest('[data-cadm-refund]');
        if (!r) return;
        confirmBox('Rimborsare questo acquisto?', `<p class="admin-muted">@${e(r.dataset.who)} riceve indietro <b>${num(r.dataset.godos)} Godos</b> e perde «${e(r.dataset.what)}» (anche dal look, se ce l'ha addosso). Il badge del pezzo e quello del Set completo si tolgono. Non si annulla.</p>`, async () => {
            const res = await post('refund', { id: Number(r.dataset.cadmRefund) });
            showToast(res.message);
            loadSales();
            items = null;
        });
    });

    /* ── Impostazioni ─────────────────────────────────────────────────── */

    const loadSettings = async () => {
        const target = box('impostazioni');
        if (!target) return;
        setLoading(target, 2);
        try {
            meta = null; // le impostazioni sempre fresche
            if (!(await ensureMeta(target))) return;
            const st = meta.settings;
            const dis = meta.owner ? '' : ' disabled';
            const n = (name, label, value, max, help) => field('st-' + name, label, `<input id="cadm-st-${name}" name="${name}" type="number" min="0" max="${max}" value="${Number(value)}"${dis}>`, { hint: help });
            target.innerHTML = `<form class="cadm-settings" data-cadm-stform novalidate>
                    <div class="cadm-open${st.aperto ? ' is-open' : ''}">
                        <label class="cadm-check cadm-open-switch"><input type="checkbox" name="aperto"${st.aperto ? ' checked' : ''}${dis}> <b>Shop Godos aperto</b></label>
                        <p>${st.aperto ? 'Lo vede chiunque: /it/shop è lo Shop Godos e i cosmetici si comprano.' : 'Lo vede solo lo staff: gli altri hanno ancora il negozio di sempre. Aprendolo, chi ha già fatto un\'impresa riceve il suo titolo (con l\'avviso in posta).'}</p>
                    </div>
                    <div class="admin-form-grid">
                        ${n('vetrina_set', 'Set in vetrina', st.vetrina_set, 6, '0–6')}
                        ${n('vetrina_pezzi', 'Pezzi singoli in vetrina', st.vetrina_pezzi, 24, '0–24')}
                        ${n('pausa_set', 'Pausa di un Set (settimane)', st.pausa_set, 26, 'prima che torni')}
                        ${n('pausa_pezzi', 'Pausa di un pezzo (settimane)', st.pausa_pezzi, 26, 'prima che torni')}
                        ${n('affare_sconto', 'Sconto dell\'affare (%)', st.affare_sconto, 90, '0 = niente affare')}
                        ${n('mitici_set', 'Set Mitici a settimana', st.mitici_set, 6, 'al massimo')}
                    </div>
                    <div class="cadm-music" data-cadm-music>
                        <div class="cadm-music-head"><b>Musica dello shop</b><p>Un brano in loop sotto lo Shop Godos. Ognuno la accende e la spegne per sé dal pulsante «Musica»; non parte mai da sola e si abbassa quando suona lo sblocco.</p></div>
                        <label class="cadm-check"><input type="checkbox" name="musica_attiva"${st.musica_attiva ? ' checked' : ''}${dis}> Musica nello shop</label>
                        <div class="cadm-music-file">
                            <i class="fa-solid fa-file-audio" aria-hidden="true"></i>
                            <span data-cadm-music-name>${st.musica_url ? `<b>${e(st.musica_url.split('/').pop())}</b>${st.musica_ok ? '' : ' <span class="cadm-warn">file non trovato</span>'}` : '<span class="admin-muted">Nessun brano caricato</span>'}</span>
                            ${st.musica_url && st.musica_ok ? `<audio controls preload="none" src="${e(st.musica_url)}"></audio>` : ''}
                            ${meta.owner ? `<label class="admin-btn admin-btn--sm"><i class="fa-solid fa-upload"></i> ${st.musica_url ? 'Cambia brano' : 'Carica un brano'}<input type="file" accept="audio/mpeg,audio/ogg,audio/mp4,.mp3,.ogg,.m4a" hidden data-cadm-music-up></label>` : ''}
                            ${meta.owner && st.musica_url ? '<button type="button" class="admin-btn admin-btn--sm" data-cadm-music-del><i class="fa-solid fa-xmark"></i> Togli</button>' : ''}
                        </div>
                        <input type="hidden" name="musica_url" value="${e(st.musica_url)}">
                        <div class="admin-form-grid">
                            ${field('st-musica_titolo', 'Titolo (facoltativo)', `<input id="cadm-st-musica_titolo" name="musica_titolo" maxlength="80" value="${e(st.musica_titolo)}" placeholder="es. Lo-fi del Godo"${dis}>`, { hint: 'si vede passando sul pulsante' })}
                            ${field('st-musica_volume', 'Volume di partenza (%)', `<input id="cadm-st-musica_volume" name="musica_volume" type="number" min="0" max="100" value="${Number(st.musica_volume)}"${dis}>`, { hint: '0–100, consigliato 30' })}
                        </div>
                    </div>
                    <div class="cadm-settings-foot">
                        ${meta.owner ? '<button type="button" class="admin-btn admin-btn--primary" data-cadm-stsave><i class="fa-solid fa-floppy-disk"></i> Salva</button>' : '<span class="cadm-foot-note"><i class="fa-solid fa-shield-halved"></i> Le impostazioni le cambia l\'owner</span>'}
                    </div>
                </form>
                <div class="cadm-tools">
                    <div><b>Titoli-impresa</b><p>${meta.rules.map((r) => e(r.how)).join('<br>')}</p><button type="button" class="admin-btn" data-cadm-rewards><i class="fa-solid fa-award"></i> Assegna adesso a chi li ha meritati</button></div>
                    <div><b>Cache dei profili</b><p>Ogni persona ha il suo look già pronto da disegnare (chat, classifiche, profilo). Si aggiorna da solo; questo lo rifà per tutti dal catalogo di adesso.</p><button type="button" class="admin-btn" data-cadm-rebuild><i class="fa-solid fa-rotate"></i> Ricostruisci la cache dei profili</button></div>
                </div>`;
        } catch (error) {
            target.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Errore delle impostazioni', error.message);
        }
    };
    document.addEventListener('click', async (ev) => {
        const save = ev.target.closest('[data-cadm-stsave]');
        if (save) {
            const form = $('[data-cadm-stform]');
            const fd = new FormData(form);
            const body = { aperto: form.elements.aperto.checked ? 1 : 0 };
            ['vetrina_set', 'vetrina_pezzi', 'pausa_set', 'pausa_pezzi', 'affare_sconto', 'mitici_set', 'musica_volume'].forEach((k) => { body[k] = Number(fd.get(k)); });
            body.musica_attiva = form.elements.musica_attiva.checked ? 1 : 0;
            body.musica_url = String(fd.get('musica_url') || '');
            body.musica_titolo = String(fd.get('musica_titolo') || '');
            const go = async () => {
                save.disabled = true;
                try {
                    const res = await post('settings_save', body);
                    showToast(res.message);
                    meta = null;
                    loadSettings();
                } catch (error) {
                    showToast(error.message, true);
                } finally {
                    save.disabled = false;
                }
            };
            if (body.aperto && !meta.settings.aperto) {
                confirmBox('Aprire lo Shop Godos a tutti?', '<p class="admin-muted">Da adesso /it/shop è lo Shop Godos per chiunque, i cosmetici si comprano e si vedono in giro per il sito. Chi ha già fatto un\'impresa riceve il suo titolo con un avviso in posta.</p>', go);
            } else {
                go();
            }
            return;
        }
        const musicDel = ev.target.closest('[data-cadm-music-del]');
        if (musicDel) {
            const form = $('[data-cadm-stform]');
            form.elements.musica_url.value = '';
            form.elements.musica_attiva.checked = false;
            const name = form.querySelector('[data-cadm-music-name]');
            if (name) name.innerHTML = '<span class="admin-muted">Nessun brano: vale quando salvi</span>';
            form.querySelector('.cadm-music-file audio')?.remove();
            musicDel.remove();
            return;
        }
        const rewards = ev.target.closest('[data-cadm-rewards]');
        if (rewards) {
            rewards.disabled = true;
            try { showToast((await post('rewards_sync')).message); } catch (error) { showToast(error.message, true); } finally { rewards.disabled = false; }
            return;
        }
        const rebuild = ev.target.closest('[data-cadm-rebuild]');
        if (rebuild) {
            rebuild.disabled = true;
            try { showToast((await post('rebuild_renders')).message); } catch (error) { showToast(error.message, true); } finally { rebuild.disabled = false; }
        }
    });

    // Il brano si carica con l'upload del pannello in /audio/shop/; vale quando si salva.
    document.addEventListener('change', async (ev) => {
        const input = ev.target.closest('[data-cadm-music-up]');
        if (!input || !input.files || !input.files[0]) return;
        const form = $('[data-cadm-stform]');
        const fd = new FormData();
        fd.append('file', input.files[0]);
        fd.append('type', 'audio');
        fd.append('folder', 'shop');
        try {
            showToast('Caricamento del brano…');
            const res = await api('upload_media.php', { method: 'POST', body: fd });
            A.trackUpload?.(res.url);
            form.elements.musica_url.value = res.url;
            form.elements.musica_attiva.checked = true;
            const name = form.querySelector('[data-cadm-music-name]');
            if (name) name.innerHTML = `<b>${e(res.url.split('/').pop())}</b> <span class="admin-muted">· vale quando salvi</span>`;
            showToast('Brano caricato: premi «Salva».');
        } catch (error) {
            showToast(error.message, true);
        } finally {
            input.value = '';
        }
    });

    /* ── Avvio ────────────────────────────────────────────────────────── */

    document.addEventListener('DOMContentLoaded', () => {
        $('#cosmNewItemBtn')?.addEventListener('click', () => openItem(null, { focus: 'name_it' }));
        $('#cosmNewSetBtn')?.addEventListener('click', () => openSet(null));
    });
    A.registerSection('cosm-catalogo', loadCatalog);
    A.registerSection('cosm-set', loadSetsSection);
    A.registerSection('cosm-vetrina', loadCalendar);
    A.registerSection('cosm-vendite', loadSales);
    A.registerSection('cosm-impostazioni', loadSettings);
})();
