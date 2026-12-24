/**
 * Dove finisce ogni pezzo della card: le regole di profile_card_layout()
 * (includes/profile_card.php), qui per disegnare la card in piccolo e sapere
 * quali posti sono liberi. Elenchi e limiti arrivano dal PHP; se la funzione di
 * la' cambia, va cambiata anche questa.
 *
 * Una card e': { format, flip, cover, thought, pronouns, factsOn, order, slots,
 * half, align, there }. `slots` ha un posto per ogni pezzo, `there` quanti
 * elementi ha ogni pezzo che si vede.
 */
(function () {
    'use strict';

    const SINGLE = ['tl', 'tr', 'side'];

    const create = (rules) => {
        const base = (part) => rules.slots[part][0];

        /** { place: { badges: 'tr', ... }, rows: [['bio'], ['discord', 'server']], under: [...], thoughtLeft } */
        const layout = (card) => {
            const { format, cover, thought } = card;
            const flip = format === 'wide' && card.flip;
            const inFacts = card.pronouns && card.factsOn && card.slots.pronouns === 'facts';
            const there = inFacts ? { ...card.there, facts: 1 } : card.there;
            const want = Object.keys(rules.slots).filter((part) => part !== 'pronouns' && part in there);
            const taken = {};
            const place = {};

            const photo = format === 'center' ? '' : (flip ? 'tr' : 'tl');
            const home = format === 'center' || (format === 'wide' && thought !== flip) ? 'tl' : 'tr';
            const fits = (part, slot) => {
                const max = rules.crowd[part] || {};
                if (slot === 'side') return there[part] <= (max.side ?? 99) && !taken.side && (format === 'wide' || (format === 'left' && !thought));
                if (slot === 'under') return part !== 'bio' || format === 'wide';
                if (slot !== 'tl' && slot !== 'tr') return true;
                const most = Math.min(max.corner ?? 99, cover ? max.cover ?? 99 : 99, format === 'center' ? max.center ?? 99 : 99);
                if (taken[slot] || there[part] > most) return false;
                if (format === 'center') return !thought || (!taken.tl && !taken.tr);
                if (thought && format === 'wide') return part === 'views' && slot === photo;
                if (!cover) return true;
                return slot === photo ? format === 'wide' && part === 'views' : !thought || part === 'views';
            };
            const settle = (part, slot) => { place[part] = slot; taken[slot] = part; };

            want.forEach((part) => { if (card.slots[part] !== 'auto' && fits(part, card.slots[part])) settle(part, card.slots[part]); });
            want.filter((part) => !place[part]).forEach((part) => {
                const slot = card.slots[part];
                const near = slot === 'auto'
                    ? (format === 'left' ? ['tr'] : [home, home === 'tl' ? 'tr' : 'tl'])
                    : rules.nearest[part]?.[slot] || [];
                settle(part, [...near, part === 'views' ? 'end' : 'col'].find((slot) => fits(part, slot)));
            });
            if (card.pronouns) place.pronouns = inFacts ? 'facts' : 'user';

            const rows = [];
            const under = [];
            card.order.forEach((part) => {
                const slot = place[part] || (part in there || (part === 'meta' && place.views === 'end') ? 'col' : '');
                if (slot === 'under') under.push(part);
                if (slot !== 'col') return;
                const last = rows[rows.length - 1];
                if (last?.length === 1 && card.half.includes(part) && card.half.includes(last[0])) last.push(part);
                else rows.push([part]);
                if (part in there) place[part] = 'col';
            });
            return { place, rows, under, thoughtLeft: thought && (flip || (format === 'center' && !!taken.tr)) };
        };

        const put = (card, part, slot) => ({ ...card, slots: { ...card.slots, [part]: slot } });
        const same = (a, b) => JSON.stringify(layout(a).place) === JSON.stringify(layout(b).place);

        /** Mette un pezzo in un posto. Angoli e fianco ne tengono uno: chi c'era prende il posto lasciato. */
        const move = (card, part, slot) => {
            const now = layout(card).place;
            let next = put(card, part, slot);
            if (SINGLE.includes(slot)) {
                Object.keys(rules.slots).filter((p) => p !== part && next.slots[p] === slot && now[p] !== slot).forEach((p) => {
                    next = put(next, p, rules.slots[p].includes(now[p]) ? now[p] : base(p));
                });
                const other = Object.keys(now).find((p) => p !== part && now[p] === slot);
                if (other) {
                    const swapped = rules.slots[other].includes(now[part]) ? put(next, other, now[part]) : null;
                    const done = swapped && layout(swapped).place;
                    next = done && done[other] === now[part] && done[part] === slot ? swapped : put(next, other, base(other));
                }
            }
            // Le visite dove andrebbero da sole restano libere di seguire il formato.
            const auto = put(next, 'views', 'auto');
            return same(auto, next) ? auto : next;
        };

        const can = (card, part, slot) => layout(move(card, part, slot)).place[part] === slot;

        /**
         * Perche' un pezzo non puo' andare in un posto: '' se puo', 'thought',
         * 'cover' o 'crowd' se qualcosa lo impedisce, null se il formato quel
         * posto non ce l'ha.
         */
        const blocked = (card, part, slot) => {
            if (can(card, part, slot)) return '';
            const free = { thought: { thought: false }, cover: { cover: false }, crowd: { there: { ...card.there, [part]: 1 } } };
            const cause = Object.keys(free).find((key) => can({ ...card, ...free[key] }, part, slot));
            if (cause) return cause;
            return can({ ...card, ...free.thought, ...free.cover, ...free.crowd }, part, slot) ? (card.thought ? 'thought' : 'cover') : null;
        };

        /** Un pezzo della colonna prima o dopo un altro. Chi lascia una coppia torna a tutta larghezza, e cosi' chi resta. */
        const reorder = (card, part, ref, after) => {
            const order = card.order.filter((p) => p !== part);
            order.splice(order.indexOf(ref) + (after ? 1 : 0), 0, part);
            const pair = (c) => layout(c).rows.find((row) => row.length > 1 && row.includes(part)) || [];
            const next = { ...card, order };
            const old = pair(card);
            return old.length && [...old].sort().join() !== [...pair(next)].sort().join()
                ? { ...next, half: card.half.filter((p) => !old.includes(p)) }
                : next;
        };

        /** Meta' larghezza: serve un compagno, quello sotto o quello sopra. */
        const widen = (card, part, half) => {
            const { rows } = layout(card);
            const at = rows.findIndex((row) => row.includes(part));
            if (!half) return { ...card, half: card.half.filter((p) => p !== part && !(rows[at]?.length > 1 && rows[at].includes(p))) };
            const mate = [rows[at + 1], rows[at - 1]].find((row) => row?.length === 1 && row[0] !== 'meta');
            return { ...card, half: [...new Set([...card.half, part, ...(mate || [])])] };
        };

        return { layout, move, can, blocked, reorder, widen, base };
    };

    globalThis.CripsumCardLayout = { create };
})();
