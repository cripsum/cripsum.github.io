/* Shop Godos — l'area «Cosmetici» dell'editor profilo (fase B4).
 *
 * Monta il guardaroba dello shop (wardrobe.js) nell'area, tiene aggiornate le
 * note «un posto, un effetto» delle aree Aspetto ed Effetti (con il loro
 * pulsante «Togli …») e, dopo ogni cambio, ricarica l'anteprima del profilo
 * come fa l'editor ({type: 'cripsum:reload'}): equipaggiare vale subito e non
 * passa da «Pubblica». «Riproduci ingresso» fa ripartire l'ingresso
 * nell'anteprima (assets/cosmetics/profile-cosm.js).
 *
 * Stato iniziale: #peCosmState (includes/cosmetics/editor.php).
 */
(function () {
    'use strict';

    const dataEl = document.getElementById('peCosmState');
    const host = document.getElementById('peCosmWardrobe');
    if (!dataEl || !host || !window.CripsumWardrobe) return;
    let cfg;
    try { cfg = JSON.parse(dataEl.textContent); } catch (e) { return; }

    const lang = cfg.lang === 'en' ? 'en' : 'it';
    const en = lang === 'en';
    const S = cfg.state;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const T = en
        ? { network: 'No connection: try again.', removed: 'Removed from your look', saved: 'Saved · the preview is updating', error: 'Something went wrong' }
        : { network: 'Nessuna connessione: riprova.', removed: 'Tolto dal tuo look', saved: 'Salvato · l\'anteprima si aggiorna', error: 'Qualcosa è andato storto' };

    async function post(url, body) {
        try {
            const res = await fetch(url, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrf },
                body: JSON.stringify(Object.assign({ lang }, body)),
            });
            const data = await res.json().catch(() => ({}));
            return { ok: res.ok && data.ok !== false, status: res.status, data };
        } catch (e) {
            return { ok: false, status: 0, data: { error: T.network } };
        }
    }

    function toast(text, isError) {
        if (window.PE && typeof window.PE.toast === 'function') window.PE.toast(text, { type: isError ? 'error' : 'success' });
    }

    /* ── Anteprima ────────────────────────────────────────────────────── */
    const iframe = document.getElementById('profilePreviewIframe');
    const frame = document.getElementById('peFrame');
    function reloadPreview() {
        if (!iframe || !iframe.contentWindow) return;
        frame?.classList.add('is-loading');
        iframe.contentWindow.postMessage({ type: 'cripsum:reload' }, window.location.origin);
    }
    const saved = document.getElementById('peCosmSaved');
    let savedTimer = 0;
    function markSaved() {
        if (!saved) return;
        saved.textContent = T.saved;
        clearTimeout(savedTimer);
        savedTimer = setTimeout(() => { saved.textContent = ''; }, 4000);
    }

    /* ── Note «un posto, un effetto» e «Riproduci ingresso» ───────────── */
    const replayBtn = document.getElementById('peCosmReplay');
    function syncWorn() {
        const slots = (S.loadout && S.loadout.slots) || {};
        document.querySelectorAll('[data-cosm-note]').forEach((note) => { note.hidden = !slots[note.dataset.cosmNote]; });
        if (replayBtn) replayBtn.hidden = !slots.entrance;
    }
    replayBtn?.addEventListener('click', () => {
        try { iframe?.contentWindow?.CripsumCosmProfile?.replay(); } catch (e) { /* anteprima non pronta */ }
    });

    let wardrobe = null;
    function changed(patch) {
        if (patch.presets) S.presets = patch.presets;
        if (patch.loadout) {
            S.loadout = patch.loadout;
            syncWorn();
            reloadPreview();
            markSaved();
        }
    }

    document.addEventListener('click', async (event) => {
        const btn = event.target.closest('[data-cosm-off]');
        if (!btn) return;
        btn.disabled = true;
        const res = await post('/api/cosmetics/equip.php', { slot: btn.dataset.cosmOff, item_id: null });
        btn.disabled = false;
        if (!res.ok) { toast(res.data.error || T.error, true); return; }
        changed({ loadout: res.data.loadout });
        if (wardrobe) wardrobe.update(S);
        toast(T.removed, false);
    });

    /* ── Guardaroba ───────────────────────────────────────────────────── */
    host.textContent = '';
    wardrobe = window.CripsumWardrobe.mount(host, {
        state: S, lang, post, toast,
        onChange: changed,
        // «Vai alla vetrina» / «Guarda nel catalogo»: lo shop in un'altra scheda, l'editor resta aperto.
        onShop: (slot) => window.open(cfg.shop + (slot ? '#catalogo-' + encodeURIComponent(slot) : ''), '_blank', 'noopener'),
    });
    syncWorn();
})();
