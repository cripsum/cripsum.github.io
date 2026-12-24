/**
 * «Disposizione»: cosa mostra la card e dove. In alto le composizioni pronte,
 * sotto la card in piccolo coi pezzi da trascinare; toccandone uno si apre
 * «dove va», con aspetto, allineamento e larghezza. Gli stessi pezzi si toccano
 * anche nell'anteprima (assets/js/profile-pick.js): in fondo, «Dall'anteprima».
 *
 * I campi veri sono nascosti (`card_order`, `card_off`, `card_slots`,
 * `card_align`, `card_half`, `card_gap`, `card_av`, `card_flip`): qui si disegna
 * quello che c'e' scritto li'. Le regole dei posti sono in card-layout.js.
 * Player, Discord e riga in fondo hanno gia' un interruttore in un'altra area, e
 * gli aspetti pure: qui si comandano quelli, cosi' i due dicono sempre la stessa
 * cosa.
 */
(function () {
    'use strict';

    const PE = window.PE;
    const host = document.getElementById('peCardParts');
    const form = document.getElementById('profileEditForm');
    if (!PE || !host || !form || !window.CripsumCardLayout) return;

    const { t, escape, $$ } = PE;
    const parts = JSON.parse(host.dataset.rows);
    const rules = JSON.parse(host.dataset.rules);
    const info = Object.fromEntries(parts.map((part) => [part.key, part]));
    const { layout, move, can, blocked, reorder, widen, base } = window.CripsumCardLayout.create(rules);
    const field = Object.fromEntries(['order', 'off', 'slots', 'align', 'half', 'gap', 'av', 'flip'].map((key) => [key, form.querySelector(`[name="card_${key}"]`)]));
    const panel = host.closest('.pe-panel');

    // ── Il form ─────────────────────────────────────────────────────────────
    const list = (key) => field[key].value.split(',').filter(Boolean);
    const pairs = (key) => Object.fromEntries(list(key).map((pair) => pair.split(':')));
    const value = (name) => {
        const el = form.querySelector(`[name="${name}"]:not([type="hidden"])`) || form.querySelector(`[name="${name}"]`);
        return el ? String(el.value || '').trim() : '';
    };
    const picked = (name) => form.querySelector(`[name="${name}"]:checked`)?.value;
    const box = (name) => form.querySelector(`input[type="checkbox"][name="${name}"]`);

    const setOff = (key, off) => {
        const now = new Set(list('off'));
        if (off) now.add(key); else now.delete(key);
        field.off.value = [...now].join(',');
    };

    const badgeCount = () => {
        const worn = form.querySelector('[name="cosm_name_badges"]')?.value;
        try { const own = worn && JSON.parse(worn); if (own?.length) return own.length; } catch (_) { /* si guarda la sezione */ }
        const chosen = (PE.badges?.selected?.() || []).length;
        return PE.data.premium ? chosen : Math.min(chosen, 4);
    };

    /** Quanti elementi ha un pezzo da mostrare. Chi non e' qui c'e' sempre. */
    const COUNT = {
        cover: () => value('card_cover') !== '',
        thought: () => value('card_thought') !== '',
        pronouns: () => value('card_pronouns') !== '',
        title: () => { try { return !!info.title && !!JSON.parse(value('cosm_slots') || '{}').title; } catch (_) { return false; } },
        bio: () => value('bio') !== '',
        facts: () => value('card_place') !== '' || value('card_tz') !== '' || (Number(value('card_birth_day')) > 0 && Number(value('card_birth_month')) > 0),
        badges: badgeCount,
        tags: () => PE.items.collect('tags').some((tag) => String(tag.text || '').trim() !== ''),
        socials: () => PE.items.collect('socials').filter((s) => String(s.url || '').trim() !== '' && Number(s.is_visible ?? 1) !== 0).length,
        player: () => (picked('music_source') === 'link'
            ? value('profile_music_url') !== ''
            : document.getElementById('peMusicCard')?.dataset.hasFile === '1' || !!document.getElementById('peMusicInput')?.files?.length),
        discord: () => value('discord_id') !== '',
        server: () => value('discord_server_invite') !== '',
    };
    const count = (key) => (COUNT[key] ? Number(COUNT[key]()) : 1);

    // Gli interruttori che esistono gia' altrove: come si leggono e come si cambiano.
    const discord = {
        on: (key) => !!box('profile_show_discord')?.checked && !list('off').includes(key),
        set: (key, on) => {
            const main = box('profile_show_discord');
            const other = key === 'discord' ? 'server' : 'discord';
            // Acceso uno solo dei due: l'altro resta spento come si vedeva.
            if (on && main && !main.checked) { main.checked = true; setOff(other, true); }
            setOff(key, !on);
        },
    };
    const LINKED = {
        player: { on: () => !!box('profile_show_audio_player')?.checked, set: (key, on) => { box('profile_show_audio_player').checked = on; } },
        meta: { on: () => !box('profile_hide_meta')?.checked, set: (key, on) => { box('profile_hide_meta').checked = !on; }, locked: () => !!box('profile_hide_meta')?.disabled },
        discord,
        server: discord,
    };
    const isOn = (key) => (LINKED[key] ? LINKED[key].on(key) : !list('off').includes(key));
    const shows = (key) => count(key) > 0 && isOn(key);

    // Finche' uno non li sposta, i badge stanno dove li metteva l'opzione di una volta.
    const first = Object.fromEntries(Object.keys(rules.slots).map((key) => [key, base(key)]));
    if (value('profile_badges_position') === 'right_of_name') first.badges = 'name';

    /** La card come dice il form; `also` c'e' anche se adesso e' nascosto. */
    const read = (also = '') => {
        const there = {};
        [...rules.order, 'views'].forEach((key) => { if (shows(key) || (key === also && count(key))) there[key] = count(key); });
        return {
            format: picked('card_format') || 'center',
            flip: field.flip.value === '1',
            cover: shows('cover'),
            thought: shows('thought'),
            pronouns: shows('pronouns') || also === 'pronouns',
            factsOn: isOn('facts'),
            order: list('order'),
            slots: { ...first, ...pairs('slots') },
            align: pairs('align'),
            half: list('half'),
            there,
        };
    };

    const changed = (structural = true) => {
        PE.updateShowIf();
        PE.changed?.({ structural });
        sync();
    };

    const write = (card) => {
        field.slots.value = Object.keys(rules.slots).filter((key) => card.slots[key] !== first[key]).map((key) => `${key}:${card.slots[key]}`).join(',');
        field.align.value = Object.entries(card.align).map((pair) => pair.join(':')).join(',');
        field.order.value = card.order.join(',');
        field.half.value = card.half.join(',');
        field.flip.value = card.flip ? '1' : '';
        $$('[name="card_format"]', form).forEach((radio) => { radio.checked = radio.value === card.format; });
        changed();
    };

    const toggle = (key, on) => {
        if (LINKED[key]) LINKED[key].set(key, on); else setOff(key, !on);
        changed();
    };

    // ── Composizioni pronte ─────────────────────────────────────────────────
    const SOCIALS_LAST = [...rules.order.filter((key) => key !== 'socials' && key !== 'meta'), 'socials', 'meta'];
    const STARTS = {
        classic: { label: t('Classica', 'Classic'), format: 'center', art: ['-', '*', '-'] },
        corners: { label: t('Angoli', 'Corners'), format: 'center', slots: { badges: 'tr' }, art: ['-', '-', 'B'], mark: 'tr' },
        card: { label: t('Biglietto', 'Side by side'), format: 'wide', slots: { badges: 'side' }, art: ['-', '-', 'B'], mark: 'side' },
        left: { label: t('A sinistra', 'Left'), format: 'left', slots: { badges: 'side' }, art: ['-', '-', 'B'], mark: 'side', cover: true },
        mirror: { label: t('Specchio', 'Mirror'), format: 'wide', flip: true, order: SOCIALS_LAST, art: ['-', '*', 'B', '-'] },
        minimal: { label: t('Minimale', 'Minimal'), format: 'center', order: SOCIALS_LAST, off: ['badges', 'server'], art: ['-', 'B', '-'] },
    };
    const started = (card, start) => ({
        ...card,
        format: start.format,
        flip: !!start.flip,
        order: start.order || rules.order,
        slots: { ...first, badges: 'col', ...start.slots },
        align: {},
        half: [],
    });
    const print = (c) => JSON.stringify([c.format, c.format === 'wide' && c.flip, c.order, Object.keys(rules.slots).map((key) => c.slots[key]), c.align, c.half]);
    const startNow = (card) => Object.keys(STARTS).find((key) => print(started(card, STARTS[key])) === print(card)
        && (STARTS[key].off || []).every((part) => !(part in card.there)));

    let closeNote = null;
    const applyStart = (key) => {
        const before = startNow(read());
        if (before === key) return;
        // Quello che Minimale ha spento torna, scegliendone un'altra.
        if (before) (STARTS[before].off || []).forEach((part) => setOff(part, false));
        (STARTS[key].off || []).forEach((part) => setOff(part, true));
        selected = null;
        write(started(read(), STARTS[key]));
        // Sul telefono la barra in alto non ha «Annulla».
        closeNote?.();
        if (!document.getElementById('peUndo')?.offsetParent) closeNote = PE.toast(t(`Composizione «${STARTS[key].label}» applicata.`, `“${STARTS[key].label}” arrangement applied.`), { type: 'success', action: { label: t('Annulla', 'Undo'), run: PE.undo } });
    };

    // ── Disegnini ───────────────────────────────────────────────────────────
    /** La card in 46x58: `rows` sono le righe sotto il nome, `mark` il posto in chiaro. */
    const art = ({ format, flip = false, cover = false, rows, mark = '' }) => {
        const wide = format === 'wide';
        const center = format === 'center';
        const y = mark === 'tl' && !cover && !center ? 4 : 0;
        const bar = (x, top, w, h, kind) => `<rect class="is-${kind}" x="${x}" y="${top}" width="${w}" height="${h}" rx="${h > 5 ? 2.5 : 1.5}"/>`;
        let out = '<rect class="is-card" x=".5" y=".5" width="45" height="57" rx="6"/>';
        if (cover) out += '<path class="is-block" d="M1 12V6.5A5.5 5.5 0 0 1 6.5 1h33A5.5 5.5 0 0 1 45 6.5V12Z"/>';
        out += `<circle class="is-photo" cx="${center ? 23 : flip ? 34 : 12}" cy="${13 + y}" r="6"/>`;
        const x = center ? 13 : wide && !flip ? 21 : 6;
        const top = wide ? 9 + y : 22 + y;
        out += bar(x, top, wide ? 12 : center ? 20 : 18, 3, 'line') + bar(center ? 17 : x, top + 5, wide ? 8 : 12, 2, 'line');
        const spots = {
            tl: [4, 4, 9, 3.5],
            tr: [33, 4, 9, 3.5],
            side: wide ? [flip ? 20 : 35, 8 + y, 7, 9] : [21, 14, 20, 4.5],
            name: [x + (wide ? 14 : center ? 22 : 20), top, 7, 3],
            user: [(center ? 17 : x) + (wide ? 10 : 14), top + 4.7, 7, 2.6],
            under: [center ? 14 : x, top + (wide ? 9.5 : 10), wide ? 15 : 18, 3.4],
            end: [center ? 15 : 6, 50, 16, 3],
        };
        if (spots[mark]) out += bar(...spots[mark], 'mark');
        let at = (wide ? 24 : 33) + y + (mark === 'under' && !wide ? 5 : 0);
        rows.forEach((row) => {
            if (row === 'B') { out += bar(5, at, 36, Math.min(8, 54 - at), 'block'); at += 11; }
            if (row === '-') { out += bar(center ? 8 : 6, at, center ? 30 : 34, 3, 'line'); at += 6; }
            if (row === '*') { out += bar(center ? 14 : 6, at, 18, 4, 'mark'); at += 7; }
            if (row === 'f') { [0, 1, 2].forEach((i) => { out += bar((center ? 9 : 6) + i * 10, at, 8, 3.4, i ? 'line' : 'mark'); }); at += 7; }
        });
        return `<svg class="pe-lay-art" viewBox="0 0 46 58" aria-hidden="true">${out}</svg>`;
    };

    /** Nell'ordine in cui si leggono sulla card. */
    const PLACES = {
        tl: t('Angolo sinistro', 'Left corner'),
        tr: t('Angolo destro', 'Right corner'),
        name: t('Accanto al nome', 'Next to the name'),
        side: t('A destra', 'On the right'),
        under: t('Sotto il nome', 'Under the name'),
        user: t('Accanto allo username', 'Next to the username'),
        col: t('Nella colonna', 'In the column'),
        facts: t('Tra le informazioni', 'With the facts'),
        end: t('Ultima riga', 'Last row'),
    };
    const WHY = {
        thought: () => t('Lì c\'è già il pensiero.', 'The thought is already there.'),
        cover: () => t('Con la copertina lì c\'è la foto.', 'With a cover, the photo is there.'),
        crowd: (part, slot) => {
            const max = rules.crowd[part];
            const most = slot === 'side' ? max.side : max.corner;
            return t(`Qui ce ne stanno al massimo ${most}.`, `At most ${most} fit here.`);
        },
    };

    // ── La card in piccolo ──────────────────────────────────────────────────
    let selected = null; // { part } o { slot }: cosa mostra il riquadro aperto
    const ALIGN = [['left', t('A sinistra', 'Left')], ['center', t('Al centro', 'Center')], ['right', t('A destra', 'Right')]];

    const chip = (key) => `<button type="button" class="pe-map-part${selected?.part === key ? ' is-on' : ''}" data-part="${key}" data-open data-k="part-${key}" aria-label="${escape(info[key].label)}"><i class="${info[key].icon}" aria-hidden="true"></i><span>${escape(info[key].short)}</span></button>`;
    const hole = (slot, drag = false) => `<button type="button" class="pe-map-hole${drag ? ' is-drag-only' : ''}${selected?.slot === slot ? ' is-on' : ''}" data-hole="${slot}" data-k="hole-${slot}"${drag ? ' tabindex="-1" aria-hidden="true"' : ` aria-label="${escape(`${PLACES[slot]}: ${t('metti un pezzo', 'add an element')}`)}"`}><i class="fa-solid fa-plus" aria-hidden="true"></i><span>${escape(slot === 'tl' || slot === 'tr' ? t('Angolo', 'Corner') : PLACES[slot])}</span></button>`;

    /** Chi puo' andare in un posto vuoto. */
    const candidates = (card, slot) => Object.keys(card.there).filter((key) => rules.slots[key]?.includes(slot) && can(card, key, slot));

    const headHtml = (card, { place, under, thoughtLeft }) => {
        const wide = card.format === 'wide';
        const at = (slot) => Object.keys(place).find((key) => place[key] === slot);
        const thoughtCorner = card.thought && wide ? (card.flip ? 'tl' : 'tr') : '';
        const spot = (slot) => {
            const inside = at(slot) ? chip(at(slot)) : slot === thoughtCorner ? chip('thought') : candidates(card, slot).length ? hole(slot) : '';
            return `<div class="pe-map-spot is-${slot}" data-drop="${slot}">${inside}</div>`;
        };
        const photo = `<span class="pe-map-photo"><img src="${escape(document.getElementById('peAvatarPreview')?.src)}" alt="" draggable="false"></span>`;
        const side = card.format === 'center' || (card.thought && !wide) ? '' : spot('side');
        const bubble = card.thought && !wide ? chip('thought') : '';
        const names = `<div class="pe-map-names">
                ${thoughtCorner && at(thoughtCorner) ? `<div class="pe-map-line">${chip('thought')}</div>` : ''}
                <div class="pe-map-line" data-drop="name"><b>${escape(value('display_name') || value('username'))}</b>${at('name') ? chip(at('name')) : hole('name', true)}</div>
                <div class="pe-map-line" data-drop="user"><small>@${escape(value('username'))}</small>${place.pronouns === 'user' ? chip('pronouns') : ''}</div>
                <div class="pe-map-line is-under" data-drop="under">${under.map((key) => chip(key) + (key === 'facts' && place.pronouns === 'facts' ? chip('pronouns') : '')).join('')}${hole('under', true)}</div>
            </div>`;
        const main = wide
            ? (card.flip ? names + side + photo : photo + names + side)
            : (thoughtLeft ? bubble : '') + photo + (thoughtLeft ? '' : bubble) + side;
        return `<div class="pe-map-head" data-format="${card.format}"${card.cover ? ' data-cover' : ''}>
            ${card.cover ? `<span class="pe-map-cover"><img src="${escape(value('card_cover'))}" alt="" draggable="false"></span>` : ''}
            <div class="pe-map-top">${spot('tl')}${card.cover ? chip('cover') : ''}${spot('tr')}</div>
            <div class="pe-map-main">${main}</div>
            ${wide ? '' : names}
        </div>`;
    };

    /** L'occhio che mostra e nasconde un pezzo. */
    const eye = (key, on, cls, k) => {
        const locked = LINKED[key]?.locked?.();
        const title = on ? t('Nascondi', 'Hide') : t('Mostra', 'Show');
        return `<button type="button" class="${cls}" data-eye data-part="${key}" data-k="${k}"${locked ? ' data-premium-lock="1"' : ''} title="${escape(title)}" aria-label="${escape(`${title}: ${info[key].label}`)}"><i class="fa-solid ${locked ? 'fa-crown' : on ? 'fa-eye' : 'fa-eye-slash'}" aria-hidden="true"></i></button>`;
    };

    const cell = (key, on = true) => {
        const { label, short, icon, fixed } = info[key];
        const align = on ? ALIGN.find(([side]) => side === pairs('align')[key])?.[1] : '';
        return `<div class="pe-map-cell${on ? '' : ' is-off'}${selected?.part === key ? ' is-on' : ''}" data-part="${key}">
            ${fixed ? '' : `<button type="button" class="pe-drag" data-k="drag-${key}" title="${escape(t('Trascina, o usa le frecce su e giù', 'Drag, or use the up and down arrows'))}" aria-label="${escape(`${t('Sposta', 'Move')}: ${label}`)}"><i class="fa-solid fa-grip-vertical" aria-hidden="true"></i></button>`}
            <button type="button" class="pe-map-open" data-open data-k="part-${key}"><i class="${icon}" aria-hidden="true"></i><span>${escape(short)}</span>${align ? `<em>${escape(align)}</em>` : ''}</button>
            ${eye(key, on, 'pe-map-eye', `eye-${key}`)}
        </div>`;
    };

    const rowsHtml = (card, { place, rows }) => {
        const line = (cells) => `<li class="pe-map-row">${cells.join('')}</li>`;
        const done = new Set();
        const out = [];
        // I pezzi nascosti restano in fila, spenti, dove tornerebbero.
        card.order.forEach((key) => {
            const row = rows.find((r) => r.includes(key));
            if (row && !done.has(row)) {
                done.add(row);
                out.push(line(row.flatMap((part) => [
                    ...(part === 'meta' && place.views === 'end' ? [cell('views')] : []),
                    ...(part in card.there ? [cell(part)] : []),
                    ...(part === 'facts' && place.pronouns === 'facts' ? [cell('pronouns')] : []),
                ])));
            }
            if (!isOn(key) && count(key)) out.push(line([cell(key, false)]));
        });
        parts.filter((part) => part.fixed && count(part.key) && !isOn(part.key)).forEach((part) => out.push(line([cell(part.key, false)])));
        return `<ul class="pe-map-rows" data-drop="rows">${out.join('')}</ul>`;
    };

    // ── Il riquadro del pezzo ───────────────────────────────────────────────
    const seg = (label, options, act, now) => `<div class="pe-lay-opt"><span>${escape(label)}</span><div class="pe-seg" role="group" aria-label="${escape(label)}">
        ${options.map(([key, text, icon, locked]) => `<button type="button" class="pe-choice-body" ${act}="${escape(key)}" data-k="${act}-${escape(key)}" aria-pressed="${key === now}"${locked ? ' data-premium-lock="1"' : ''}${icon ? ` title="${escape(text)}" aria-label="${escape(text)}"` : ''}>${icon ? `<i class="fa-solid ${icon}" aria-hidden="true"></i>` : `<span class="pe-choice-label">${escape(text)}</span>`}</button>`).join('')}
    </div></div>`;

    /** Gli aspetti di un pezzo: le stesse scelte che ha nella sua area. */
    const LOOKS = { bio: ['card_bio'], badges: ['card_badges'], socials: ['profile_socials_style', 'card_socials'], player: ['profile_music_theme'], discord: ['card_dc'], server: ['card_sv'] };
    const OWN_TITLE = ['card_socials', 'card_bio'];
    const lookHtml = (name) => {
        const radios = $$(`input[type="radio"][name="${name}"]`, form);
        if (!radios.length) return '';
        const title = OWN_TITLE.includes(name) ? radios[0].closest('.pe-field').querySelector('.pe-field-title').textContent : t('Aspetto', 'Look');
        return seg(title, radios.map((r) => [r.value, r.closest('.pe-choice').querySelector('.pe-choice-label').textContent, '', r.disabled]), `data-look-${name.replace(/_/g, '-')}`, picked(name));
    };

    const placesHtml = (key, card, now) => {
        const why = (slot) => (key === 'pronouns' ? (slot === 'facts' && !card.factsOn ? null : '') : blocked(card, key, slot));
        const tiles = Object.keys(PLACES).filter((slot) => rules.slots[key]?.includes(slot)).map((slot) => [slot, why(slot)]).filter(([, reason]) => reason !== null);
        if (tiles.length < 2) return '';
        const rows = { col: ['-', '*', card.format === 'wide' ? 'B' : '-'], facts: ['-', 'f', '-'], end: ['-', 'B'] };
        return `<div class="pe-lay-tiles" style="--n: ${tiles.length}" role="group" aria-label="${escape(t('Dove va', 'Where it goes'))}">${tiles.map(([slot, reason]) => `
            <button type="button" class="pe-lay-tile" data-place="${slot}" data-k="place-${slot}" aria-pressed="${slot === now}"${reason ? ` aria-disabled="true" data-why="${reason}" title="${escape(WHY[reason](key, slot))}"` : ''}>
                ${art({ format: card.format, flip: card.format === 'wide' && card.flip, cover: card.cover, mark: slot, rows: rows[slot] || ['-', '-', 'B'] })}<span>${escape(PLACES[slot])}</span>
            </button>`).join('')}</div>`;
    };

    const detailHtml = () => {
        const close = `<button type="button" class="pe-icon-btn" data-close data-k="close" aria-label="${escape(t('Chiudi', 'Close'))}"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>`;
        if (selected?.slot) {
            const card = read();
            const fits = candidates(card, selected.slot);
            if (!fits.length || Object.values(layout(card).place).includes(selected.slot)) return '';
            return `<header><i class="fa-solid fa-plus" aria-hidden="true"></i><strong>${escape(PLACES[selected.slot])}</strong>${close}</header>
                <div class="pe-lay-fill">${fits.map((key) => `<button type="button" class="pe-map-part" data-fill="${key}" data-k="fill-${key}"><i class="${info[key].icon}" aria-hidden="true"></i><span>${escape(info[key].short)}</span></button>`).join('')}</div>`;
        }
        const key = selected?.part;
        if (!key || !count(key)) return '';
        return `<header><i class="${info[key].icon}" aria-hidden="true"></i><strong>${escape(info[key].label)}</strong>
                ${info[key].go ? `<button type="button" class="pe-lay-go" data-goto="${info[key].go}">${escape(key === 'badges' ? t('Scegli quali', 'Pick which') : t('Modifica', 'Edit'))}</button>` : ''}
                ${eye(key, isOn(key), 'pe-icon-btn', 'eye')}${close}</header>
            ${optionsHtml(key)}${sheet.hidden ? '' : nudgeHtml(key)}`;
    };

    /** Le scelte di un pezzo; vuoto se non ne ha. */
    const optionsHtml = (key) => {
        const card = read(key);
        const now = layout(card).place[key];
        const inColumn = now === 'col';
        const looks = (LOOKS[key] || []).filter((name) => name !== 'profile_socials_style' || inColumn);
        // Le card dei social riempiono la riga: non c'e' niente da allineare.
        const fills = key === 'socials' && picked('profile_socials_style') === 'cards';
        return `${placesHtml(key, card, now)}
            ${looks.map(lookHtml).join('')}
            ${inColumn && rules.align.includes(key) && !fills ? seg(t('Allineamento', 'Alignment'), ALIGN.map(([id, text]) => [id, text, `fa-align-${id}`]), 'data-align', card.align[key] || usual(card)) : ''}
            ${inColumn && key !== 'meta' ? seg(t('Larghezza', 'Width'), [['', t('Intera', 'Full')], ['half', t('Metà', 'Half')]], 'data-half', card.half.includes(key) ? 'half' : '') : ''}`;
    };
    /** Nel foglio del telefono non si trascina: si sale e si scende da qui. */
    const nudgeHtml = (key) => {
        const [up, down] = [true, false].map((dir) => neighbour(key, dir));
        if (!up && !down) return '';
        const arrow = (dir, to, text) => `<button type="button" class="pe-choice-body" data-nudge="${dir}" data-k="nudge-${dir}"${to ? '' : ' disabled'} title="${escape(text)}" aria-label="${escape(text)}"><i class="fa-solid fa-arrow-${dir}" aria-hidden="true"></i></button>`;
        return `<div class="pe-lay-opt"><span>${escape(t('Ordine', 'Order'))}</span><div class="pe-seg" role="group" aria-label="${escape(t('Ordine', 'Order'))}">${arrow('up', up, t('Sposta su', 'Move up'))}${arrow('down', down, t('Sposta giù', 'Move down'))}</div></div>`;
    };

    /** Dove sta un pezzo che nessuno ha allineato. */
    const usual = (card) => (card.format === 'center' ? 'center' : 'left');

    const wholeHtml = (card) => `<span class="pe-field-title">${escape(t('Tutta la card', 'The whole card'))}</span>
        ${seg(t('Foto', 'Photo'), [['s', t('Piccola', 'Small')], ['m', t('Media', 'Medium')], ['l', t('Grande', 'Large')]], 'data-av', field.av.value || 'm')}
        ${card.format === 'wide' ? seg(t('Lato della foto', 'Photo side'), [['', t('Sinistra', 'Left')], ['1', t('Destra', 'Right')]], 'data-flip', card.flip ? '1' : '') : ''}
        ${seg(t('Spazio tra i pezzi', 'Space between elements'), [['s', t('Poco', 'Tight')], ['m', t('Medio', 'Medium')], ['l', t('Tanto', 'Loose')]], 'data-gap', field.gap.value || 'm')}`;

    // ── Disegna ─────────────────────────────────────────────────────────────
    host.innerHTML = `<div class="pe-field"><span class="pe-field-title">${escape(t('Parti da qui', 'Start from here'))}</span><div class="pe-lay-tiles" style="--n: 6" data-box="starts"></div></div>
        <div class="pe-field"><span class="pe-field-title">${escape(t('La tua card', 'Your card'))}</span><div class="pe-map" data-box="map"></div></div>
        <div class="pe-lay-detail" data-box="detail" hidden></div>
        <div class="pe-field" data-box="add" hidden></div>
        <div class="pe-field" data-box="whole"></div>`;
    const boxes = Object.fromEntries($$('[data-box]', host).map((el) => [el.dataset.box, el]));
    // Sul telefono l'anteprima copre tutto: il riquadro del pezzo sale in un foglio in basso.
    const sheet = document.createElement('div');
    sheet.className = 'pe-lay-sheet';
    sheet.hidden = true;
    document.getElementById('pePreview')?.append(sheet);
    const drawn = {};
    let drag = null;

    /** Riscrive un riquadro solo se e' cambiato, e lascia il cursore dov'era. */
    const draw = (name, html) => {
        if (drawn[name] === html) return;
        drawn[name] = html;
        const held = boxes[name].contains(document.activeElement) ? document.activeElement.dataset.k : '';
        boxes[name].innerHTML = html;
        boxes[name].hidden = html === '';
        if (held) boxes[name].querySelector(`[data-k="${CSS.escape(held)}"]`)?.focus({ preventScroll: true });
    };

    /** Dove sta ogni pezzo, per accorgersi quando un'altra opzione (formato, copertina, pensiero) lo sposta. */
    const signature = (now) => JSON.stringify([now.place, now.rows]);
    let places = '';

    function sync() {
        if (drag?.on) return;
        const card = read();
        const now = layout(card);
        const start = startNow(card);
        const detail = detailHtml();
        if (!detail) {
            selected = null;
            if (!sheet.hidden) closeSheet();
        }
        places = places || signature(now);
        draw('starts', Object.entries(STARTS).map(([key, s]) => `<button type="button" class="pe-lay-tile" data-start="${key}" data-k="start-${key}" aria-pressed="${key === start}">${art({ ...s, rows: s.art })}<span>${escape(s.label)}</span></button>`).join(''));
        draw('map', headHtml(card, now) + rowsHtml(card, now));
        draw('detail', detail);
        draw('whole', wholeHtml(card));
        tell();
        const missing = parts.filter((part) => part.go && !count(part.key));
        draw('add', missing.length ? `<span class="pe-field-title">${escape(t('Da aggiungere', 'To add'))}</span><div class="pe-lay-fill">${missing.map((part) => `<button type="button" class="pe-map-hole" data-goto="${part.go}"><i class="${part.icon}" aria-hidden="true"></i><span>${escape(part.label)}</span></button>`).join('')}</div>` : '');
    }

    /** Il riquadro sta in basso, sopra il resto: il pezzo toccato deve restare in vista. */
    const select = (next) => {
        selected = next;
        closeNote?.();
        sync();
        if (!sheet.hidden) return;
        const el = selected && boxes.map.querySelector('.is-on')?.getBoundingClientRect();
        if (!el || !panel) return;
        const over = el.bottom + 12 - boxes.detail.getBoundingClientRect().top;
        const room = el.top - 12 - panel.getBoundingClientRect().top;
        if (over > 0) panel.scrollBy({ top: Math.min(over, room), behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    };

    // ── Tocchi ──────────────────────────────────────────────────────────────
    let dragged = false;
    const pickLook = (name, choice) => {
        const radio = $$(`input[type="radio"][name="${name}"]`, form).find((r) => r.value === choice);
        if (!radio || radio.checked) return;
        radio.checked = true;
        radio.dispatchEvent(new Event('change', { bubbles: true }));
    };

    const onClick = (event) => {
        const btn = event.target.closest('button');
        if (!btn || dragged) return;
        const d = btn.dataset;
        const key = selected?.part;
        const own = btn.closest('[data-part]')?.dataset.part;
        if ('start' in d) applyStart(d.start);
        else if ('eye' in d) toggle(own, !isOn(own));
        else if ('open' in d) select(key === own ? null : { part: own });
        else if ('hole' in d) select(selected?.slot === d.hole ? null : { slot: d.hole });
        else if ('close' in d) {
            const back = selected?.part ? `part-${selected.part}` : `hole-${selected?.slot}`;
            select(null);
            boxes.map.querySelector(`[data-k="${CSS.escape(back)}"]`)?.focus({ preventScroll: true });
        } else if ('fill' in d) {
            const { slot } = selected;
            selected = { part: d.fill };
            write(move(read(), d.fill, slot));
        } else if ('place' in d) {
            const card = read(key);
            if (d.why) PE.toast(WHY[d.why](key, d.place));
            else if (key === 'pronouns') write({ ...card, slots: { ...card.slots, pronouns: d.place } });
            else if (layout(card).place[key] !== d.place) write(move(card, key, d.place));
        } else if ('align' in d) {
            const card = read();
            if (d.align === usual(card)) delete card.align[key]; else card.align[key] = d.align;
            write(card);
        } else if ('half' in d) write(widen(read(key), key, d.half === 'half'));
        else if ('flip' in d) write({ ...read(), flip: d.flip === '1' });
        else if ('av' in d || 'gap' in d) {
            const which = 'av' in d ? 'av' : 'gap';
            field[which].value = d[which];
            changed(false);
        } else if ('nudge' in d) nudge(key, d.nudge === 'up');
        else if ('goto' in d) select(null);
        else (LOOKS[key] || []).forEach((name) => {
            const choice = btn.getAttribute(`data-look-${name.replace(/_/g, '-')}`);
            if (choice !== null) pickLook(name, choice);
        });
    };
    [host, sheet].forEach((el) => el.addEventListener('click', onClick));

    host.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && selected) {
            event.preventDefault();
            boxes.detail.querySelector('[data-close]')?.click();
            return;
        }
        const grip = event.target.closest('.pe-drag');
        if (!grip || !['ArrowUp', 'ArrowDown'].includes(event.key)) return;
        event.preventDefault();
        nudge(grip.closest('[data-part]').dataset.part, event.key === 'ArrowUp', true);
    });

    // ── Trascinare ──────────────────────────────────────────────────────────
    /** Le righe della colonna che seguono l'ordine, coi loro pezzi. */
    const columnRows = () => $$('.pe-map-row', boxes.map)
        .map((el) => ({ el, parts: $$('.pe-map-cell', el).map((c) => c.dataset.part).filter((key) => rules.order.includes(key)) }))
        .filter((row) => row.parts.length);

    /** Chi viene prima o dopo nella colonna. Con `all` contano anche i pezzi nascosti, che nella card in piccolo si vedono. */
    const neighbour = (part, up, all = false) => {
        const rows = columnRows().filter((row) => all || row.parts.includes(part) || row.parts.some(isOn));
        const at = rows.findIndex((row) => row.parts.includes(part));
        if (at < 0) return '';
        // In una coppia prima ci si scambia col compagno, poi si esce.
        const mate = rows[at].parts[rows[at].parts.indexOf(part) + (up ? -1 : 1)];
        const next = rows[at + (up ? -1 : 1)]?.parts;
        return mate || (up ? next?.[0] : next?.[next.length - 1]) || '';
    };
    const nudge = (part, up, all) => {
        const ref = neighbour(part, up, all);
        if (ref) write(reorder(read(part), part, ref, !up));
    };

    /** Cosa succede lasciandolo qui; intanto lo si vede. */
    const aim = () => {
        $$('.is-over, .is-before, .is-after', boxes.map).forEach((el) => el.classList.remove('is-over', 'is-before', 'is-after'));
        const spot = document.elementFromPoint(drag.x, drag.y)?.closest('[data-drop]');
        if (!spot || !boxes.map.contains(spot)) return null;
        const slot = spot.dataset.drop === 'rows' ? drag.slots.find((s) => ['col', 'end', 'facts'].includes(s)) : drag.slots.find((s) => s === spot.dataset.drop);
        if (!slot) return null;
        const rows = slot === 'col' ? columnRows() : [];
        if (!rows.length) { spot.classList.add('is-over'); return { slot }; }
        const below = rows.find(({ el }) => { const r = el.getBoundingClientRect(); return drag.y < r.top + r.height / 2; });
        const row = below || rows[rows.length - 1];
        const refs = row.parts.filter((key) => key !== drag.part);
        if (!refs.length) return { slot };
        row.el.classList.add(below ? 'is-before' : 'is-after');
        return { slot, ref: below ? refs[0] : refs[refs.length - 1], after: !below };
    };

    const lift = () => {
        const { part } = drag;
        const card = read(part);
        drag.on = true;
        drag.slots = part === 'pronouns'
            ? ['user', ...(card.factsOn ? ['facts'] : [])]
            : (rules.slots[part] || ['col']).filter((slot) => slot === 'col' || (slot !== 'auto' && can(card, part, slot)));
        selected = null;
        draw('detail', '');
        boxes.map.classList.add('is-dragging');
        document.body.classList.add('pe-grabbing');
        $$('[data-drop]', boxes.map).forEach((el) => el.classList.toggle('is-can', drag.slots.includes(el.dataset.drop)));
        $$(`[data-part="${part}"]`, boxes.map).forEach((el) => el.classList.add('is-moving'));
        drag.ghost = document.createElement('div');
        drag.ghost.className = 'pe-map-part pe-map-ghost';
        drag.ghost.innerHTML = `<i class="${info[part].icon}" aria-hidden="true"></i><span>${escape(info[part].short)}</span>`;
        document.body.append(drag.ghost);
        requestAnimationFrame(scroll);
    };

    /** Vicino ai bordi del pannello la pagina scorre da sola. */
    const scroll = () => {
        if (!drag?.on || !panel) return;
        const { top, bottom } = panel.getBoundingClientRect();
        const speed = drag.y < top + 50 ? -8 : drag.y > bottom - 50 ? 8 : 0;
        if (speed) { panel.scrollTop += speed; drag.target = aim(); }
        requestAnimationFrame(scroll);
    };

    const onMove = (event) => {
        if (event.pointerId !== drag.id) return;
        drag.x = event.clientX;
        drag.y = event.clientY;
        if (!drag.on) {
            if (Math.hypot(drag.x - drag.fromX, drag.y - drag.fromY) < 6) return;
            lift();
        }
        drag.ghost.style.transform = `translate(${drag.x + 10}px, ${drag.y - 14}px)`;
        drag.target = aim();
    };

    /** Fine: dove si e' lasciato, o com'era se `keep` e' falso. */
    const drop = (keep) => {
        const { on, part, target, ghost } = drag;
        drag = null;
        document.removeEventListener('pointermove', onMove);
        document.removeEventListener('pointerup', onUp);
        document.removeEventListener('pointercancel', onCancel);
        document.removeEventListener('keydown', onEscape, true);
        if (!on) return;
        // Il clic che arriva subito dopo non deve aprire il riquadro.
        dragged = true;
        setTimeout(() => { dragged = false; }, 0);
        ghost.remove();
        document.body.classList.remove('pe-grabbing');
        boxes.map.classList.remove('is-dragging');
        drawn.map = null;
        if (!keep || !target) { sync(); return; }
        let card = read(part);
        if (part === 'pronouns') card.slots.pronouns = target.slot;
        else if (rules.slots[part] && layout(card).place[part] !== target.slot) card = move(card, part, target.slot);
        write(target.ref ? reorder(card, part, target.ref, target.after) : card);
    };
    const onUp = (event) => { if (event.pointerId === drag.id) drop(true); };
    const onCancel = (event) => { if (event.pointerId === drag.id) drop(false); };
    const onEscape = (event) => {
        if (event.key !== 'Escape') return;
        event.preventDefault();
        event.stopPropagation();
        drop(false);
    };

    boxes.map.addEventListener('pointerdown', (event) => {
        if (event.button !== 0 || drag) return;
        // Col dito si trascina dalla maniglia: dal resto si scorre la pagina.
        const from = event.target.closest('.pe-drag') || (event.pointerType === 'mouse' ? event.target.closest('[data-open]') : null);
        const part = from?.closest('[data-part]').dataset.part;
        if (!part || !(rules.slots[part] || rules.order.includes(part))) return;
        drag = { id: event.pointerId, part, fromX: event.clientX, fromY: event.clientY };
        document.addEventListener('pointermove', onMove);
        document.addEventListener('pointerup', onUp);
        document.addEventListener('pointercancel', onCancel);
        document.addEventListener('keydown', onEscape, true);
    });

    /** Un'altra opzione ha spostato dei pezzi dall'ultima volta? Allora l'anteprima va rifatta. */
    const moved = () => {
        const before = places;
        places = signature(layout(read()));
        return before !== '' && before !== places;
    };

    // ── Dall'anteprima ──────────────────────────────────────────────────────
    const iframe = document.getElementById('profilePreviewIframe');
    let held = ''; // il pezzo scelto li'
    let told = '';

    /** Dice all'anteprima quale pezzo e' scelto e cosa si puo' fare. */
    function tell(again = false) {
        const on = held !== '' && shows(held);
        let tools = null;
        if (on && sheet.hidden) {
            const inColumn = rules.order.includes(held) && layout(read()).place[held] === 'col';
            tools = {
                label: info[held].label,
                up: inColumn ? neighbour(held, true) !== '' : null,
                down: inColumn ? neighbour(held, false) !== '' : null,
                place: optionsHtml(held).trim() !== '',
                open: selected?.part === held && !!boxes.detail.offsetParent,
                edit: info[held].go !== '',
                locked: !!LINKED[held]?.locked?.(),
            };
        }
        const message = { type: 'cripsum:part', part: on ? held : '', tools };
        const text = JSON.stringify(message);
        if (told === text && !again) return;
        told = text;
        iframe?.contentWindow?.postMessage(message, window.location.origin);
    }

    const openSheet = () => {
        sheet.hidden = false;
        sheet.append(boxes.detail);
        document.body.classList.add('pe-sheet-open');
    };
    function closeSheet() {
        held = '';
        sheet.hidden = true;
        host.insertBefore(boxes.detail, boxes.add);
        document.body.classList.remove('pe-sheet-open');
    }
    // Girando il telefono si puo' passare al tavolo col pannello di fianco.
    window.matchMedia('(min-width: 861px)').addEventListener('change', () => { if (!sheet.hidden) select(null); });

    const ACTS = {
        hello: () => tell(true),
        pick: (part) => {
            held = part;
            if (document.body.classList.contains('pe-show-preview')) {
                if (part && sheet.hidden) openSheet();
                select(part ? { part } : null);
                sheet.scrollTop = 0;
            } else tell();
        },
        up: (part) => nudge(part, true),
        down: (part) => nudge(part, false),
        eye: (part) => {
            if (LINKED[part]?.locked?.()) { PE.upsell(info[part].label); return; }
            held = '';
            closeNote?.();
            toggle(part, false);
            closeNote = PE.toast(t(`«${info[part].short}» non si vede più sulla card.`, `“${info[part].short}” no longer shows on the card.`), { action: { label: t('Rimetti', 'Put back'), run: () => { held = part; toggle(part, true); } } });
        },
        // Il posto si sceglie nel pannello, cosi' la card resta tutta in vista.
        place: (part) => {
            if (selected?.part === part && boxes.detail.offsetParent) { select(null); return; }
            PE.workspace?.leaveFull();
            PE.showView('profile', { focus: true });
            select({ part });
            const el = boxes.map.querySelector('.is-on');
            if (el) panel.scrollTo({ top: panel.scrollTop + el.getBoundingClientRect().top - panel.getBoundingClientRect().top - 90 });
            tell();
        },
    };
    window.addEventListener('message', (event) => {
        if (event.origin !== window.location.origin || event.source !== iframe?.contentWindow || event.data?.type !== 'cripsum:part') return;
        const { act, part } = event.data;
        if (!Object.hasOwn(ACTS, act) || (part !== '' && !Object.hasOwn(info, part))) return;
        if (part === '' && !['hello', 'pick'].includes(act)) return;
        ACTS[act](part);
    });
    // L'anteprima puo' essere pronta prima di questa pagina: chi arriva secondo saluta.
    tell(true);

    PE.cardParts = { sync, moved };
})();
