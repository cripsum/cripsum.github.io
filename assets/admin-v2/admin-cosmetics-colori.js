/*
 * Pannello admin › Shop Godos › Colori: le varianti di colore (come su Discord, lo stesso cosmetico in piu' colori).
 *
 * Ogni colore e' un pezzo vero (prezzo suo, chi lo compra possiede quel colore); nello shop si vedono insieme, con la
 * scelta del colore. Qui: i colori di un pezzo, «Aggiungi un colore» (una copia con tavolozza e tinta nuove, anteprima
 * viva), collega un pezzo che c'e' gia', togli dal gruppo; e per i Set «Nuova versione di colore» (il Set intero con la
 * tinta). La tinta (gradi, saturazione) ricolora i modelli con i colori fissi; quelli che leggono la tavolozza cambiano
 * gia' con la tavolozza. Server: includes/cosmetics/admin.php (variant_add, variant_link, set_variant_add).
 */
(() => {
    'use strict';

    const A = window.CripsumAdmin;
    if (!A || !A.cosmShop) return;

    const S = A.cosmShop;
    const e = A.escapeHtml;
    const $ = (sel, root = document) => root.querySelector(sel);
    const SM = 'su_misura';
    const HEX = /^#[0-9a-f]{6}$/i;

    /** I colori del gruppo di un pezzo: prima il principale, poi gli altri nell'ordine del catalogo. */
    const groupOf = (it) => {
        const lead = it.variant_of || it.id;
        return S.items().filter((x) => (x.variant_of || x.id) === lead).sort((a, b) => (a.variant_of ? 1 : 0) - (b.variant_of ? 1 : 0) || a.id - b.id);
    };
/** Il colore del pallino: il piu' vivo della tavolozza (il primo colore e' spesso lo sfondo scuro). */
    const vivid = (list) => { let out = null, top = -1; (list || []).forEach((c) => { if (!/^#[0-9a-f]{6}$/i.test(c)) return; const [r, g, b] = [1, 3, 5].map((i) => parseInt(c.slice(i, i + 2), 16) / 255); const mx = Math.max(r, g, b), sc = (mx - Math.min(r, g, b)) * (0.35 + mx) + mx * 0.05; if (sc > top) { top = sc; out = c; } }); return out; };
    const swatchOf = (x) => (x && vivid(x.palette)) || '#8e8e93';
    /** La tonalita' (0-360) di un colore #rrggbb, o null per i grigi. */
    const hueOf = (hex) => {
        if (!HEX.test(hex || '')) return null;
        const [r, g, b] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255);
        const max = Math.max(r, g, b), min = Math.min(r, g, b), d = max - min;
        if (d < 0.06) return null;
        const h = max === r ? ((g - b) / d) % 6 : max === g ? (b - r) / d + 2 : (r - g) / d + 4;
        return (h * 60 + 360) % 360;
    };
    /** La tinta che porta il colore di partenza verso quello scelto (gradi da -180 a 180). */
    const hueShift = (from, to) => {
        const a = hueOf(from), b = hueOf(to);
        if (a === null || b === null) return 0;
        return Math.round(((b - a + 540) % 360) - 180);
    };
    const tintOf = (form) => {
        const h = Number(form.elements.hue.value) || 0, s = Number(form.elements.sat.value) || 100;
        return h === 0 && s === 100 ? '' : `${h},${s}`;
    };
    const tintControl = (h = 0, s = 100) => `<div class="cadm-tint">
        <label>Tonalità <input type="range" name="hue" min="-180" max="180" step="1" value="${h}" aria-label="Tonalità"><output data-cadm-hue>${h}°</output></label>
        <label>Saturazione <input type="range" name="sat" min="20" max="300" step="5" value="${s}" aria-label="Saturazione"><output data-cadm-sat>${s}%</output></label>
        <button type="button" class="admin-btn admin-btn--small" data-cadm-tint0>Nessuna tinta</button></div>`;

    /* ── I colori di un pezzo ─────────────────────────────────────────── */

    const open = async (it) => {
        if (!(await S.ensureMeta()) || !it) return;
        await S.loadItems();
        it = S.itemById(it.id) || it;
        const meta = S.meta();
        const owner = meta.owner;
        const list = groupOf(it);
        const lead = list[0];
        const inSet = !!it.set;
        const rows = list.map((x) => `<li class="cadm-color-row">
                <span class="cadm-color-sw" style="--sw:${e(swatchOf(x))}"></span>${S.thumb(x)}
                <span><b>${e(x.name_it)}</b>${x.id === lead.id ? ' <small class="cadm-made">principale</small>' : ''}<small class="admin-row-sub">${S.coin(x.price)} · ${S.num(x.owners)} lo hanno${x.tint ? ` · tinta ${e(x.tint)}` : ''}${x.active ? '' : ' · spento'}</small></span>
                <span class="cadm-piece-act"><button type="button" class="admin-btn admin-btn--small" data-cadm-copen="${x.id}"><i class="fa-solid fa-pen"></i> Modifica</button>
                ${list.length > 1 ? `<button type="button" class="admin-btn admin-btn--small" data-cadm-cunlink="${x.id}" title="Torna un pezzo a sé"><i class="fa-solid fa-link-slash"></i> Togli</button>` : ''}</span></li>`).join('');
        const linkable = S.items().filter((x) => x.slot === it.slot && !x.set && !x.archived && (x.variant_of || x.id) !== (lead.variant_of || lead.id));
        const html = inSet ? `<p class="shop-admin-note"><i class="fa-solid fa-circle-info"></i> «${e(it.name_it)}» fa parte del Set ${e(it.set.name)}: per un altro colore fai una
                <b>versione di colore del Set</b> (Set › apri il Set › Versione di colore).</p><ul class="cadm-color-list">${rows}</ul>`
            : `<form class="cadm-edit cadm-colors" data-cadm-colform novalidate>
            <div class="cadm-edit-main">
                <h3 class="cadm-h">I colori (${list.length})</h3>
                <ul class="cadm-color-list">${rows}</ul>
                ${it.slot === 'badge' ? '<p class="admin-muted">I badge non hanno varianti di colore.</p>' : `
                <h3 class="cadm-h">Aggiungi un colore</h3>
                <div class="admin-form-grid">
                    ${S.field('c-name_it', 'Nome IT *', `<input id="cadm-c-name_it" name="name_it" maxlength="80" placeholder="es. ${e(it.name_it)} Viola" required>`)}
                    ${S.field('c-name_en', 'Nome EN', `<input id="cadm-c-name_en" name="name_en" maxlength="80">`)}
                    ${S.field('palette', 'Tavolozza (il colore più vivo è il pallino nello shop)', S.paletteControl(it.palette), { full: true })}
                    ${it.template === SM ? '' : S.field('c-tint', 'Tinta (per i modelli con i colori fissi)', tintControl(), { full: true, hint: 'Cambia la tavolozza: la tinta si calcola da sola, poi ritoccala' })}
                    ${owner ? S.field('c-price', 'Prezzo', `<input id="cadm-c-price" name="price" type="number" min="0" max="1000000" value="${Number(it.price)}">`) : ''}
                    ${owner ? S.field('c-active', 'In vendita', `<label class="cadm-check"><input id="cadm-c-active" name="active" type="checkbox"> Subito, con gli altri colori</label>`) : ''}
                </div>`}
                ${linkable.length && it.slot !== 'badge' ? `<h3 class="cadm-h">Collega un pezzo che c'è già</h3>
                <div class="cadm-link-row"><select data-cadm-clink aria-label="Pezzo da collegare"><option value="">Scegli un pezzo dello stesso tipo…</option>${linkable.map((x) => `<option value="${x.id}">${e(x.name_it)}${x.variant_of ? ' (in un altro gruppo)' : ''}</option>`).join('')}</select>
                <button type="button" class="admin-btn admin-btn--small" data-cadm-clinkgo><i class="fa-solid fa-link"></i> Collega</button></div>` : ''}
            </div>
            <div class="cadm-preview" data-cadm-preview aria-label="Anteprima del colore nuovo"></div>
        </form>`;
        A.openModal(`Colori · ${lead.name_it}`, 'Nello shop i colori si vedono insieme: chi compra sceglie il colore. Ogni colore è un pezzo suo (prezzo, chi lo possiede).', html,
            `<button type="button" class="admin-btn" data-admin-close="1">Chiudi</button>${!inSet && it.slot !== 'badge' ? '<button type="button" class="admin-btn admin-btn--primary" data-cadm-cadd><i class="fa-solid fa-plus"></i> Aggiungi il colore</button>' : ''}`);
        const body = $('#adminModalBody');
        const form = $('[data-cadm-colform]', body);
        body.addEventListener('click', async (ev) => {
            const op = ev.target.closest('[data-cadm-copen]');
            if (op) { A.cosmStudio?.open(S.itemById(op.dataset.cadmCopen)); return; }
            const un = ev.target.closest('[data-cadm-cunlink]');
            if (un) {
                try { A.showToast((await S.post('variant_link', { id: Number(un.dataset.cadmCunlink), lead: 0 })).message); await S.refreshCatalog(); open(S.itemById(it.id)); } catch (error) { A.showToast(error.message, true); }
                return;
            }
            if (ev.target.closest('[data-cadm-clinkgo]')) {
                const sel = $('[data-cadm-clink]', body);
                if (!sel.value) { A.showToast('Scegli il pezzo da collegare.', true); return; }
                try { A.showToast((await S.post('variant_link', { id: Number(sel.value), lead: lead.id })).message); await S.refreshCatalog(); open(S.itemById(it.id)); } catch (error) { A.showToast(error.message, true); }
            }
        });
        if (!form || it.slot === 'badge') return;
        const preview = () => {
            const p = S.piece(it);
            const pal = form.elements.palette.value;
            if (pal) p.p = pal; else delete p.p;
            const t = form.elements.hue ? tintOf(form) : '';
            if (t) p.h = t; else delete p.h;
            if (p.t === 'title') { p.it = form.elements.name_it.value || it.name_it; p.en = p.it; }
            S.drawTry($('[data-cadm-preview]', form), { [S.KEYS[it.slot]]: p });
        };
        const showTint = () => {
            if (!form.elements.hue) return;
            $('[data-cadm-hue]', form).textContent = `${form.elements.hue.value}°`;
            $('[data-cadm-sat]', form).textContent = `${form.elements.sat.value}%`;
        };
        S.wirePalette(form, () => {
            // La tinta suggerita: dal colore piu' vivo di partenza a quello nuovo.
            if (form.elements.hue && !form.dataset.tintTouched) {
                const first = vivid(form.elements.palette.value.split(',').map((c) => c.trim())) || '';
                form.elements.hue.value = hueShift(swatchOf(it), first);
                showTint();
            }
            preview();
        });
        form.addEventListener('input', (ev) => {
            if (ev.target.name === 'hue' || ev.target.name === 'sat') { form.dataset.tintTouched = '1'; showTint(); preview(); }
            if (ev.target.name === 'name_it' && it.slot === 'title') preview();
        });
        form.addEventListener('click', (ev) => {
            if (ev.target.closest('[data-cadm-tint0]')) { form.elements.hue.value = 0; form.elements.sat.value = 100; form.dataset.tintTouched = '1'; showTint(); preview(); }
        });
        preview();
        $('[data-cadm-cadd]')?.addEventListener('click', async (ev) => {
            const btn = ev.currentTarget;
            const fd = new FormData(form);
            if (!String(fd.get('name_it') || '').trim()) { A.showToast('Scrivi il nome del colore nuovo.', true); form.elements.name_it.focus(); return; }
            const body2 = { id: it.id, name_it: fd.get('name_it'), name_en: fd.get('name_en'), palette: fd.get('palette'), tint: form.elements.hue ? tintOf(form) : '' };
            if (owner) Object.assign(body2, { price: Number(fd.get('price')) || 0, active: form.elements.active.checked ? 1 : 0 });
            btn.disabled = true;
            try {
                const res = await S.post('variant_add', body2);
                A.showToast(res.message);
                await S.refreshCatalog();
                open(S.itemById(res.id));
            } catch (error) {
                A.showToast(error.message, true);
                btn.disabled = false;
            }
        });
    };

    /* ── Versione di colore di un Set ─────────────────────────────────── */

    const openSet = async (set) => {
        if (!(await S.ensureMeta()) || !set) return;
        await S.loadItems();
        const pieces = set.pieces.map((id) => S.itemById(id)).filter(Boolean);
        const html = `<form class="cadm-edit cadm-colors" data-cadm-setcolform novalidate>
            <div class="cadm-edit-main">
                <p class="admin-muted">Un Set nuovo, spento, con una copia di ogni pezzo nel colore scelto: nello shop sta insieme a «${e(set.name_it)}», con la scelta del colore. Emblema e badge del Set restano quelli.</p>
                <div class="admin-form-grid">
                    ${S.field('v-label_it', 'Colore IT *', '<input id="cadm-v-label_it" name="label_it" maxlength="24" placeholder="es. Rosso" required>')}
                    ${S.field('v-label_en', 'Colore EN', '<input id="cadm-v-label_en" name="label_en" maxlength="24" placeholder="es. Red">')}
                    ${S.field('v-name_it', 'Nome del Set IT *', `<input id="cadm-v-name_it" name="name_it" maxlength="80" value="${e(set.name_it)}" required>`)}
                    ${S.field('v-name_en', 'Nome del Set EN', `<input id="cadm-v-name_en" name="name_en" maxlength="80" value="${e(set.name_en || '')}">`)}
                    ${S.field('v-swatch', 'Pallino nello shop', `<input id="cadm-v-swatch" name="swatch" type="color" value="${e(swatchOf(set))}">`)}
                    ${S.field('v-tint', 'Tinta di tutti i pezzi *', tintControl(), { full: true, hint: 'Si calcola dal pallino, poi ritoccala guardando l\'anteprima' })}
                </div>
                <p class="admin-muted">I nomi dei pezzi prendono il colore (es. «${e((pieces[0] || {}).name_it || 'Cornice')} Rosso»); il titolo no, il suo nome è quello che si legge.</p>
            </div>
            <div class="cadm-preview" data-cadm-preview aria-label="Anteprima del Set nel colore nuovo"></div>
        </form>`;
        A.openModal(`Versione di colore · ${set.name_it}`, `${pieces.length} pezzi · si crea spenta`, html,
            '<button type="button" class="admin-btn" data-admin-close="1">Annulla</button><button type="button" class="admin-btn admin-btn--primary" data-cadm-setcoladd><i class="fa-solid fa-palette"></i> Crea la versione</button>');
        const form = $('#adminModalBody [data-cadm-setcolform]');
        const showTint = () => {
            $('[data-cadm-hue]', form).textContent = `${form.elements.hue.value}°`;
            $('[data-cadm-sat]', form).textContent = `${form.elements.sat.value}%`;
        };
        const preview = () => {
            const t = tintOf(form);
            const look = {};
            pieces.forEach((it) => {
                if (!S.KEYS[it.slot]) return;
                const p = S.piece(it);
                if (t && p.t !== SM) p.h = t;
                look[S.KEYS[it.slot]] = p;
            });
            if (pieces.length) { look.s = 'anteprima'; look.m = set.emblem; }
            S.drawTry($('[data-cadm-preview]', form), look);
        };
        form.addEventListener('input', (ev) => {
            if (ev.target.name === 'hue' || ev.target.name === 'sat') { form.dataset.tintTouched = '1'; showTint(); preview(); return; }
            if (ev.target.name === 'swatch' && !form.dataset.tintTouched) { form.elements.hue.value = hueShift(swatchOf(set), ev.target.value); showTint(); preview(); }
            if (ev.target.name === 'label_it') {
                const base = set.name_it;
                if (!form.dataset.nameTouched) form.elements.name_it.value = ev.target.value.trim() ? `${base} ${ev.target.value.trim()}` : base;
            }
            if (ev.target.name === 'name_it') form.dataset.nameTouched = '1';
        });
        form.addEventListener('click', (ev) => {
            if (ev.target.closest('[data-cadm-tint0]')) { form.elements.hue.value = 0; form.elements.sat.value = 100; form.dataset.tintTouched = '1'; showTint(); preview(); }
        });
        preview();
        $('[data-cadm-setcoladd]')?.addEventListener('click', async (ev) => {
            const btn = ev.currentTarget;
            const fd = new FormData(form);
            if (!String(fd.get('label_it') || '').trim()) { A.showToast('Scrivi il nome del colore.', true); form.elements.label_it.focus(); return; }
            if (!tintOf(form)) { A.showToast('Scegli la tinta: senza, il Set sarebbe uguale.', true); return; }
            btn.disabled = true;
            try {
                const res = await S.post('set_variant_add', { id: set.id, label_it: fd.get('label_it'), label_en: fd.get('label_en'), name_it: fd.get('name_it'), name_en: fd.get('name_en'),
                    swatch: fd.get('swatch'), tint: tintOf(form) });
                A.showToast(res.message);
                await S.refreshCatalog();
                await S.loadSets(true);
                A.closeModal();
                S.refreshSets?.();
            } catch (error) {
                A.showToast(error.message, true);
                btn.disabled = false;
            }
        });
    };

    A.cosmColori = { open, openSet, groupOf };
})();
