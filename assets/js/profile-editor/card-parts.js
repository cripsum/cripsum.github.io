/**
 * «Cosa mostra la card»: i pezzi della card principale, uno per riga, con un
 * interruttore ognuno. Quelli con la maniglia si spostano, trascinando o con le
 * frecce.
 *
 * I campi veri sono due nascosti, `card_order` e `card_off`
 * (includes/profile_card.php): qui si disegna quello che c'e' scritto li'.
 * Player, Discord e riga in fondo hanno gia' un interruttore in un'altra area:
 * le righe comandano quello, cosi' i due dicono sempre la stessa cosa.
 */
(function () {
    'use strict';

    const PE = window.PE;
    const host = document.getElementById('peCardParts');
    const form = document.getElementById('profileEditForm');
    if (!PE || !host || !form) return;

    const { t, escape, $$ } = PE;
    const rows = JSON.parse(host.dataset.rows || '[]');
    const orderField = form.querySelector('[name="card_order"]');
    const offField = form.querySelector('[name="card_off"]');

    const list = (field) => field.value.split(',').filter(Boolean);
    const value = (name) => {
        const el = form.querySelector(`[name="${name}"]:not([type="hidden"])`) || form.querySelector(`[name="${name}"]`);
        return el ? String(el.value || '').trim() : '';
    };
    const box = (name) => form.querySelector(`input[type="checkbox"][name="${name}"]`);

    const setOff = (key, off) => {
        const now = new Set(list(offField));
        if (off) now.add(key); else now.delete(key);
        offField.value = [...now].join(',');
    };

    const hasBadges = () => {
        const worn = form.querySelector('[name="cosm_name_badges"]')?.value;
        try { if (worn && JSON.parse(worn)?.length) return true; } catch (_) { /* si guarda la sezione */ }
        return (PE.badges?.selected?.() || []).length > 0;
    };

    /** C'e' qualcosa da mostrare? Chi non e' qui c'e' sempre. */
    const FILLED = {
        cover: () => value('card_cover') !== '',
        thought: () => value('card_thought') !== '',
        pronouns: () => value('card_pronouns') !== '',
        bio: () => value('bio') !== '',
        facts: () => value('card_place') !== '' || value('card_tz') !== '' || (Number(value('card_birth_day')) > 0 && Number(value('card_birth_month')) > 0),
        badges: hasBadges,
        tags: () => PE.items.collect('tags').some((tag) => String(tag.text || '').trim() !== ''),
        socials: () => PE.items.collect('socials').some((s) => String(s.url || '').trim() !== ''),
        player: () => (form.querySelector('[name="music_source"]:checked')?.value === 'link'
            ? value('profile_music_url') !== ''
            : document.getElementById('peMusicCard')?.dataset.hasFile === '1' || !!document.getElementById('peMusicInput')?.files?.length),
        discord: () => value('discord_id') !== '',
        server: () => value('discord_server_invite') !== '',
    };

    // Gli interruttori che esistono gia' altrove: come si leggono e come si cambiano.
    const discord = {
        on: (key) => !!box('profile_show_discord')?.checked && !list(offField).includes(key),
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

    const isOn = (key) => (LINKED[key] ? LINKED[key].on(key) : !list(offField).includes(key));

    const rowHtml = (row) => `
        <li class="pe-part" data-part="${row.key}">
            ${row.fixed ? '<span class="pe-part-pin" aria-hidden="true"></span>' : `<button type="button" class="pe-drag" title="${escape(t('Trascina, o usa le frecce su e giù', 'Drag, or use the up and down arrows'))}" aria-label="${escape(t('Sposta', 'Move') + ': ' + row.label)}"><i class="fa-solid fa-grip-vertical" aria-hidden="true"></i></button>`}
            <button type="button" class="pe-part-go" data-goto="${row.go}"><i class="${row.icon}" aria-hidden="true"></i><span>${escape(row.label)}</span></button>
            <button type="button" class="pe-part-add" data-goto="${row.go}">${escape(t('Aggiungi', 'Add'))}</button>
            <label class="pe-part-switch"${LINKED[row.key]?.locked?.() ? ' data-premium-lock="1"' : ''}>
                <input class="pe-switch-input" type="checkbox" role="switch" data-part-switch="${row.key}" aria-label="${escape(row.label)}"${LINKED[row.key]?.locked?.() ? ' disabled' : ''}>
                <span class="pe-switch" aria-hidden="true"></span>
            </label>
        </li>`;

    host.innerHTML = `<ul class="pe-part-list">${rows.filter((r) => r.fixed).map(rowHtml).join('')}</ul>
        <ul class="pe-part-list pe-part-list--move">${rows.filter((r) => !r.fixed).map(rowHtml).join('')}</ul>`;
    const movable = host.querySelector('.pe-part-list--move');

    /** Righe e interruttori come dicono i campi. */
    const sync = () => {
        const order = list(orderField);
        const items = new Map($$('.pe-part', movable).map((el) => [el.dataset.part, el]));
        if ([...items.keys()].join() !== order.join()) order.forEach((key) => { if (items.has(key)) movable.append(items.get(key)); });
        // Accanto al nome i badge non hanno un posto nell'ordine.
        const inName = form.querySelector('[name="profile_badges_position"]:checked')?.value === 'right_of_name';
        $$('.pe-part', host).forEach((el) => {
            const key = el.dataset.part;
            const filled = FILLED[key] ? FILLED[key]() : true;
            const on = isOn(key);
            el.classList.toggle('is-empty', !filled);
            el.classList.toggle('is-off', filled && !on);
            el.classList.toggle('is-still', key === 'badges' && inName);
            const input = el.querySelector('.pe-switch-input');
            if (input.checked !== on) input.checked = on;
        });
    };

    const readOrder = () => {
        const next = $$('.pe-part', movable).map((el) => el.dataset.part).join(',');
        if (next === orderField.value) return;
        orderField.value = next;
        PE.changed?.({ structural: true });
    };

    host.addEventListener('change', (event) => {
        const key = event.target.dataset?.partSwitch;
        if (!key) return;
        const on = event.target.checked;
        if (LINKED[key]) LINKED[key].set(key, on); else setOff(key, !on);
        PE.updateShowIf();
        PE.changed?.({ structural: true });
        sync();
    });

    movable.addEventListener('keydown', (event) => {
        const grip = event.target.closest('.pe-drag');
        if (!grip || !['ArrowUp', 'ArrowDown'].includes(event.key)) return;
        event.preventDefault();
        const row = grip.closest('.pe-part');
        const up = event.key === 'ArrowUp';
        const near = up ? row.previousElementSibling : row.nextElementSibling;
        if (!near) return;
        if (up) near.before(row); else near.after(row);
        grip.focus();
        readOrder();
    });

    if (window.Sortable) {
        window.Sortable.create(movable, { handle: '.pe-drag', animation: 180, ghostClass: 'is-ghost', draggable: '.pe-part', onEnd: readOrder });
    }

    PE.cardParts = { sync };
})();
