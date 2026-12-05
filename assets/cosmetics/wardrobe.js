/* Shop Godos — Guardaroba: cosa hai addosso, i tuoi pezzi per tipo, i badge
 * accanto al nome, i look salvati e i Set completi. Ogni clic vale subito
 * (piano D7): niente «Pubblica».
 *
 *   const w = CripsumWardrobe.mount(el, { state, lang, post, onChange, onShop, toast })
 *     state     lo stato dello shop (api/cosmetics/state.php)
 *     post(url, body) → Promise<{ ok, status, data }> (JSON con CSRF, lo fa chi monta)
 *     onChange(patch)  dopo ogni salvataggio: { loadout } o { presets }
 *     onShop(slot)     «Vai alla vetrina» (slot null) o «Guarda nel catalogo» per un tipo
 *     toast(text, isError)
 *   w.update(state)    ridisegna con lo stato nuovo
 *
 * Lo usano lo Shop Godos e (fase B4) l'area «Cosmetici» dell'editor profilo.
 */
(function () {
    'use strict';
    if (window.CripsumWardrobe) return;

    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const SLOTS = ['frame', 'profile_fx', 'name_style', 'title', 'card_theme', 'chat_flair', 'entrance'];
    const RANK = { comune: 0, raro: 1, epico: 2, leggendario: 3, mitico: 4 };

    const TXT = {
        it: {
            slot: { frame: ['Cornice', 'Le tue cornici'], profile_fx: ['Effetto', 'I tuoi effetti profilo'], name_style: ['Nome', 'I tuoi stili del nome'], title: ['Titolo', 'I tuoi titoli'],
                card_theme: ['Card', 'I tuoi temi della card'], chat_flair: ['Chat', 'I tuoi effetti chat'], entrance: ['Ingresso', 'I tuoi ingressi'], badges: ['Badge', 'Badge accanto al nome'] },
            none: 'Nessuno', noneLong: 'Niente in questa casella', pieces: (n) => n === 1 ? '1 pezzo' : `${n} pezzi`, setsDone: (n) => n === 1 ? '1 Set completo' : `${n} Set completi`,
            empty: 'Non hai ancora cosmetici di questo tipo.', seeCatalog: 'Guarda nel catalogo', emptyAll: 'Il tuo guardaroba è vuoto: quello che compri nello Shop Godos finisce qui.', toShop: 'Vai alla vetrina',
            badgesNote: (n) => `Fino a ${n}, accanto al tuo nome sul profilo. Quali si vedono anche in chat e in classifica (fino a 3) lo scegli nell'editor, in Cosmetici.`, badgesEmpty: 'Non hai ancora badge da mostrare.',
            presets: 'Look salvati', presetsEmpty: 'Salva il look di adesso per rimetterlo con un clic.', wear: 'Indossa', rename: 'Rinomina', del: 'Elimina', sure: 'Sicuro?',
            save: 'Salva questo look', savePh: 'Nome del look', saveOk: 'Look salvato', saved: 'Fatto', skipped: (n) => `Saltati ${n} pezzi che non hai più.`,
            sets: 'Set completi', equipSet: 'Equipaggia intero Set', wearing: 'Addosso', equipped: 'Equipaggiato', removed: 'Tolto', busy: 'Salvo…', count: (n, max) => `${n}/${max}`,
        },
        en: {
            slot: { frame: ['Frame', 'Your frames'], profile_fx: ['Effect', 'Your profile effects'], name_style: ['Name', 'Your name styles'], title: ['Title', 'Your titles'],
                card_theme: ['Card', 'Your card themes'], chat_flair: ['Chat', 'Your chat effects'], entrance: ['Entrance', 'Your entrances'], badges: ['Badges', 'Badges next to your name'] },
            none: 'None', noneLong: 'Nothing in this slot', pieces: (n) => n === 1 ? '1 item' : `${n} items`, setsDone: (n) => n === 1 ? '1 complete Set' : `${n} complete Sets`,
            empty: 'You have no cosmetics of this kind yet.', seeCatalog: 'See them in the catalogue', emptyAll: 'Your wardrobe is empty: what you buy in the Godos Shop ends up here.', toShop: 'Go to the showcase',
            badgesNote: (n) => `Up to ${n}, next to your name on your profile. Which ones also show in chat and leaderboards (up to 3) you pick in the editor, under Cosmetics.`, badgesEmpty: 'You have no badges to show yet.',
            presets: 'Saved looks', presetsEmpty: 'Save your current look to put it back on in one click.', wear: 'Wear', rename: 'Rename', del: 'Delete', sure: 'Sure?',
            save: 'Save this look', savePh: 'Look name', saveOk: 'Look saved', saved: 'Done', skipped: (n) => `Skipped ${n} items you no longer have.`,
            sets: 'Complete Sets', equipSet: 'Equip the whole Set', wearing: 'Wearing', equipped: 'Equipped', removed: 'Removed', busy: 'Saving…', count: (n, max) => `${n}/${max}`,
        },
    };
    const ICONS = { frame: 'fa-regular fa-circle', profile_fx: 'fa-solid fa-wand-magic-sparkles', name_style: 'fa-solid fa-font', title: 'fa-solid fa-tag',
        card_theme: 'fa-regular fa-id-card', chat_flair: 'fa-regular fa-message', entrance: 'fa-solid fa-door-open', badges: 'fa-solid fa-certificate' };

    function mount(el, opts) {
        const lang = opts.lang === 'en' ? 'en' : 'it';
        const t = TXT[lang];
        const C = window.CripsumCosm;
        let S = opts.state;
        let slot = 'frame';
        let busy = false;
        let renaming = null;
        let deleting = null;

        const byId = () => Object.fromEntries(S.items.map((i) => [i.id, i]));
        const owned = (s) => S.items.filter((i) => i.owned && i.slot === s).sort((a, b) => (RANK[b.rarity] - RANK[a.rarity]) || a.name.localeCompare(b.name));
        const me = () => S.me;

        /* Anteprime piccole: la stessa idea delle tessere dello shop. */
        function mini(it, size) {
            const p = window.CripsumTryOn.piece(it);
            const avatar = me().avatar_s || me().avatar;
            switch (it.slot) {
                case 'frame': return C.avatar(avatar, size, p, { lod: 'm' });
                case 'name_style': return `<span class="cw-aa">${C.name('Aa', p, { lite: size < 50 })}</span>`;
                case 'title': return C.title(p, lang, { small: true });
                case 'card_theme': return `<span class="cw-swatch cosm-k" data-ck="${esc(p.t)}" data-ck-base style="${C.vars(p.p)}"><i class="cosm-k-l"></i></span>`;
                case 'chat_flair': return `<span class="cw-flair"${C.flairAttrs(p)}><span class="cosm-fl-bubble">Aa</span></span>`;
                default: return `<i class="${ICONS[it.slot]} cw-ico" aria-hidden="true"></i>`;
            }
        }

        function slotCard(s) {
            const items = byId();
            const id = S.loadout.slots[s];
            const it = id ? items[id] : null;
            const label = t.slot[s][0];
            const prev = it ? mini(it, 52) : `<i class="${ICONS[s]} cw-ico is-empty" aria-hidden="true"></i>`;
            return `<button type="button" class="cw-slot${slot === s ? ' is-on' : ''}" data-cw-slot="${s}" aria-pressed="${slot === s}">
                <span class="cw-slot-prev">${prev}</span><span class="cw-slot-label">${esc(label)}</span><span class="cw-slot-val">${esc(it ? it.name : t.none)}</span></button>`;
        }

        function badgesCard() {
            const refs = S.loadout.badges || [];
            const list = refs.map((ref) => S.badges.find((b) => b.ref === ref)).filter(Boolean);
            const prev = list.length ? C.badges(list.map((b) => ({ it: b.it, en: b.en, img: b.img, ic: b.icon, c: b.color })), lang) : `<i class="${ICONS.badges} cw-ico is-empty" aria-hidden="true"></i>`;
            return `<button type="button" class="cw-slot${slot === 'badges' ? ' is-on' : ''}" data-cw-slot="badges" aria-pressed="${slot === 'badges'}">
                <span class="cw-slot-prev">${prev}</span><span class="cw-slot-label">${esc(t.slot.badges[0])}</span><span class="cw-slot-val">${esc(t.count(list.length, S.badges_max))}</span></button>`;
        }

        function pickList() {
            if (slot === 'badges') {
                const refs = S.loadout.badges || [];
                const full = refs.length >= S.badges_max;
                const chips = S.badges.map((b) => {
                    const on = refs.includes(b.ref);
                    const art = b.img ? `<img src="${esc(b.img)}" alt="" loading="lazy">` : `<i class="${esc(b.icon || 'fa-solid fa-certificate')}" aria-hidden="true"></i>`;
                    return `<button type="button" class="cw-badge${on ? ' is-on' : ''}" data-cw-badge="${esc(b.ref)}" aria-pressed="${on}"${!on && full ? ' disabled' : ''}><span class="cw-badge-art"${b.color ? ` style="--bc:${esc(b.color)}"` : ''}>${art}</span>${esc(b.name)}</button>`;
                }).join('');
                return `<div class="cw-pick-head"><h3>${esc(t.slot.badges[1])}</h3><small>${esc(t.count(refs.length, S.badges_max))}</small></div>
                    <p class="cw-note">${esc(t.badgesNote(S.badges_max))}</p>
                    ${S.badges.length ? `<div class="cw-badges">${chips}</div>` : `<p class="cw-empty">${esc(t.badgesEmpty)}</p>`}`;
            }
            const list = owned(slot);
            const current = S.loadout.slots[slot];
            const cells = list.map((it) => {
                const on = current === it.id;
                return `<button type="button" class="cw-item${on ? ' is-on' : ''}" data-cw-item="${it.id}" aria-pressed="${on}" data-r="${esc(it.rarity)}">
                    <span class="cw-item-prev">${mini(it, 64)}</span><span class="cw-item-name">${esc(it.name)}</span>${on ? '<i class="fa-solid fa-check cw-tick" aria-hidden="true"></i>' : ''}</button>`;
            }).join('');
            const none = `<button type="button" class="cw-item is-none${current ? '' : ' is-on'}" data-cw-item="0" aria-pressed="${!current}"><span class="cw-item-prev"><i class="fa-solid fa-ban cw-ico is-empty" aria-hidden="true"></i></span><span class="cw-item-name">${esc(t.none)}</span></button>`;
            return `<div class="cw-pick-head"><h3>${esc(t.slot[slot][1])}</h3><small>${list.length}</small></div>
                ${list.length ? `<div class="cw-grid">${none}${cells}</div>` : `<div class="cw-empty"><p>${esc(t.empty)}</p><button type="button" class="nx-btn nx-btn--sm nx-btn--outline" data-cw-shop="${slot}">${esc(t.seeCatalog)}</button></div>`}`;
        }

        function presetsHtml() {
            const rows = S.presets.map((p) => {
                const n = Object.values(p.slots || {}).filter(Boolean).length + (p.badges || []).length;
                if (renaming === p.id) {
                    return `<li class="cw-preset"><form class="cw-rename" data-cw-rename="${p.id}"><input class="nx-input" name="name" maxlength="40" value="${esc(p.name)}" aria-label="${esc(t.rename)}" required><button class="nx-btn nx-btn--sm nx-btn--primary" type="submit">${esc(t.saved)}</button></form></li>`;
                }
                return `<li class="cw-preset"><div><b>${esc(p.name)}</b><small>${esc(t.pieces(n))}</small></div>
                    <span class="cw-preset-act"><button type="button" class="nx-btn nx-btn--sm nx-btn--outline" data-cw-wear="${p.id}">${esc(t.wear)}</button>
                    <button type="button" class="nx-icon-btn" data-cw-ren="${p.id}" aria-label="${esc(t.rename)}" title="${esc(t.rename)}"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>
                    <button type="button" class="nx-icon-btn${deleting === p.id ? ' is-danger' : ''}" data-cw-del="${p.id}" aria-label="${esc(deleting === p.id ? t.sure : t.del)}" title="${esc(deleting === p.id ? t.sure : t.del)}">${deleting === p.id ? esc(t.sure) : '<i class="fa-solid fa-trash" aria-hidden="true"></i>'}</button></span></li>`;
            }).join('');
            const canSave = S.presets.length < S.presets_max;
            return `<div class="cw-side-block"><div class="cw-pick-head"><h3>${esc(t.presets)}</h3><small>${esc(t.count(S.presets.length, S.presets_max))}</small></div>
                ${rows ? `<ul class="cw-presets">${rows}</ul>` : `<p class="cw-note">${esc(t.presetsEmpty)}</p>`}
                ${canSave ? `<form class="cw-save"><input class="nx-input" name="name" maxlength="40" placeholder="${esc(t.savePh)}" aria-label="${esc(t.savePh)}" required><button class="nx-btn nx-btn--outline" type="submit"><i class="fa-regular fa-bookmark" aria-hidden="true"></i> ${esc(t.save)}</button></form>` : ''}</div>`;
        }

        function setsHtml() {
            const done = S.sets.filter((s) => s.pieces.length && s.owned_count >= s.pieces.length);
            if (!done.length) return '';
            return `<div class="cw-side-block"><div class="cw-pick-head"><h3>${esc(t.sets)}</h3><small>${done.length}</small></div><ul class="cw-sets">${done.map((s) => {
                const on = S.loadout.set_id === s.id;
                return `<li>${C.emblem(s.emblem)}<b>${esc(s.name)}</b><button type="button" class="nx-btn nx-btn--sm ${on ? 'nx-btn--soft' : 'nx-btn--primary'}" data-cw-set="${s.id}"${on ? ' disabled' : ''}>${esc(on ? t.wearing : t.equipSet)}</button></li>`;
            }).join('')}</ul></div>`;
        }

        function draw() {
            const ownedAll = S.items.filter((i) => i.owned && SLOTS.includes(i.slot));
            const setsDone = S.sets.filter((s) => s.pieces.length && s.owned_count >= s.pieces.length).length;
            if (!ownedAll.length && !S.badges.length && !S.presets.length) {
                el.innerHTML = `<div class="cw cw-is-empty"><p>${esc(t.emptyAll)}</p><button type="button" class="nx-btn nx-btn--primary" data-cw-shop>${esc(t.toShop)}</button></div>`;
                return;
            }
            el.innerHTML = `<div class="cw${busy ? ' is-busy' : ''}">
                <p class="cw-count">${esc(t.pieces(S.items.filter((i) => i.owned).length))}${setsDone ? ' · ' + esc(t.setsDone(setsDone)) : ''}</p>
                <div class="cw-slots">${SLOTS.map(slotCard).join('')}${badgesCard()}</div>
                <div class="cw-body"><div class="cw-pick">${pickList()}</div><aside class="cw-side">${presetsHtml()}${setsHtml()}</aside></div>
            </div>`;
            C.observe(el);
        }

        async function save(url, body, after) {
            if (busy) return;
            busy = true;
            el.querySelector('.cw')?.classList.add('is-busy');
            try {
                const res = await opts.post(url, body);
                if (!res.ok) { opts.toast(res.data.error || 'Errore', true); return; }
                after(res.data);
            } finally {
                busy = false;
                draw();
            }
        }

        el.addEventListener('click', (e) => {
            const b = e.target.closest('button');
            if (!b || !el.contains(b)) return;
            if (b.dataset.cwShop !== undefined) { opts.onShop && opts.onShop(b.dataset.cwShop || null); return; }
            if (b.dataset.cwSlot) { slot = b.dataset.cwSlot; draw(); return; }
            if (b.dataset.cwItem !== undefined) {
                const id = +b.dataset.cwItem || null;
                if (id === S.loadout.slots[slot]) return;
                save('/api/cosmetics/equip.php', { slot, item_id: id, lang }, (d) => {
                    S.loadout = d.loadout; opts.onChange({ loadout: d.loadout });
                    opts.toast(id ? t.equipped : t.removed, false);
                });
                return;
            }
            if (b.dataset.cwBadge) {
                const ref = b.dataset.cwBadge;
                const refs = (S.loadout.badges || []).slice();
                const i = refs.indexOf(ref);
                if (i >= 0) refs.splice(i, 1); else refs.push(ref);
                save('/api/cosmetics/equip.php', { badges: refs, lang }, (d) => { S.loadout = d.loadout; opts.onChange({ loadout: d.loadout }); });
                return;
            }
            if (b.dataset.cwSet) {
                save('/api/cosmetics/equip.php', { set_id: +b.dataset.cwSet, lang }, (d) => { S.loadout = d.loadout; opts.onChange({ loadout: d.loadout }); opts.toast(t.equipped, false); });
                return;
            }
            if (b.dataset.cwWear) {
                save('/api/cosmetics/equip.php', { preset_id: +b.dataset.cwWear, lang }, (d) => {
                    S.loadout = d.loadout; opts.onChange({ loadout: d.loadout });
                    opts.toast(d.skipped && d.skipped.length ? t.skipped(d.skipped.length) : t.equipped, false);
                });
                return;
            }
            if (b.dataset.cwRen) { renaming = +b.dataset.cwRen; deleting = null; draw(); el.querySelector('.cw-rename input')?.focus(); return; }
            if (b.dataset.cwDel) {
                const id = +b.dataset.cwDel;
                if (deleting !== id) { deleting = id; draw(); return; }
                deleting = null;
                save('/api/cosmetics/preset.php', { action: 'delete', id, lang }, (d) => { S.presets = d.presets; opts.onChange({ presets: d.presets }); });
            }
        });

        el.addEventListener('submit', (e) => {
            const form = e.target;
            e.preventDefault();
            const name = String(new FormData(form).get('name') || '').trim();
            if (!name) return;
            if (form.matches('.cw-save')) {
                save('/api/cosmetics/preset.php', { action: 'create', name, lang }, (d) => { S.presets = d.presets; opts.onChange({ presets: d.presets }); opts.toast(t.saveOk, false); });
            } else if (form.dataset.cwRename) {
                const id = +form.dataset.cwRename;
                renaming = null;
                save('/api/cosmetics/preset.php', { action: 'rename', id, name, lang }, (d) => { S.presets = d.presets; opts.onChange({ presets: d.presets }); });
            }
        });

        draw();
        return { update(state) { S = state; draw(); } };
    }

    window.CripsumWardrobe = { mount };
})();
