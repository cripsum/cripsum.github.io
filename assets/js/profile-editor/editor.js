/**
 * Editor del profilo — regia.
 *
 * Il form e' l'unica fonte dello stato: ogni controllo scrive in un campo, e
 * da li' partono tre cose.
 *   1. Anteprima dal vivo: i valori viaggiano verso l'iframe con postMessage e
 *      profile.php li applica subito (profile-style.js per forme e colori).
 *   2. Bozza: dopo una breve pausa il form va a api/update_profile_draft.php;
 *      per i cambi che l'anteprima non sa disegnare da sola (liste, sezioni,
 *      layout) l'iframe si ricarica dalla bozza.
 *   3. Cronologia e stato: annulla/ripeti e "modifiche non salvate" si
 *      basano su un'istantanea del form.
 * "Salva" invia il form ad api/update_profile.php e resta nell'editor.
 */
(function () {
    'use strict';

    const PE = window.PE;
    if (!PE) return;
    const { t, $, $$, data } = PE;
    const form = document.getElementById('profileEditForm');
    const iframe = document.getElementById('profilePreviewIframe');
    if (!form) return;

    const storageKey = (name) => `cripsum.editor.${name}.${data.userKey || 'me'}`;
    const store = {
        get(name) { try { return localStorage.getItem(storageKey(name)); } catch (_) { return null; } },
        set(name, value) { try { localStorage.setItem(storageKey(name), value); } catch (_) { /* niente */ } },
    };

    // Campi che l'anteprima applica da sola, senza ricaricare la pagina.
    const LIVE_FIELDS = new Set([
        'accent_color', 'profile_secondary_color', 'profile_text_color', 'profile_theme', 'profile_card_color', 'profile_card_opacity', 'profile_card_blur',
        'profile_border_radius', 'profile_ui_shape', 'profile_avatar_shape', 'profile_border_width', 'profile_border_color', 'profile_border_opacity', 'profile_border_style',
        'profile_social_size', 'profile_icon_spacing', 'profile_badge_size', 'profile_font',
        'profile_icon_color', 'profile_pill_color', 'profile_button_color', 'profile_bg_color', 'profile_bg_opacity',
        'profile_bg_overlay_opacity', 'profile_bg_blur', 'profile_bg_orbs_opacity',
        'display_name', 'username', 'bio',
        'profile_name_color', 'profile_name_effect', 'profile_name_grad_color1', 'profile_name_grad_color2', 'profile_name_grad_angle', 'profile_name_glow_color',
        'profile_name_glitch_color1', 'profile_name_glitch_color2', 'profile_name_sparkle_color',
        'avatar_ring_style', 'avatar_ring_color', 'profile_avatar_border', 'profile_effect',
        'profile_views_label', 'profile_views_pill',
        'card_format', 'card_cover_h', 'card_socials', 'card_badges', 'card_bio', 'card_thought', 'card_pronouns',
        'profile_cursor_effect', 'profile_cursor_custom_url', 'profile_cursor_hotspot', 'profile_cursor_custom_hover_url', 'profile_cursor_hover_hotspot', 'profile_cursor_size',
        'tilt_preset', 'tilt_enabled', 'tilt_max', 'tilt_glare', 'tilt_zoom', 'tilt_speed',
        'profile_music_theme', 'profile_show_audio_btn', 'profile_audio_btn_position', 'profile_audio_default_volume', 'profile_show_audio_player',
        'profile_music_title', 'profile_music_artist', 'profile_music_cover',
        // Solo interni all'editor, non cambiano la pagina.
        'music_source', 'profile_tab_title', 'profile_tab_animation', 'profile_tab_animation_text', 'profile_tab_animation_speed',
        'custom_alias', 'profile_visibility',
    ]);

    // ── Valori del form ─────────────────────────────────────────────────────
    const syncJsonFields = () => {
        const set = (name, value) => {
            const input = form.querySelector(`[data-json-field="${name}"]`);
            if (input) input.value = typeof value === 'string' ? value : JSON.stringify(value);
        };
        set('socials_json', PE.items.collect('socials'));
        set('links_json', PE.items.collect('links'));
        set('projects_json', PE.items.collect('projects'));
        set('contents_json', PE.items.collect('contents'));
        set('blocks_json', PE.items.collect('blocks'));
        set('embeds_json', PE.items.collect('embeds'));
        // Le quattro liste dei preferiti viaggiano insieme, con `kind`.
        set('favorites_json', PE.items.collectFavorites());
        set('profile_tags_json', PE.items.collect('tags').slice(0, 10));
        set('badges_json', PE.badges.selected());
        set('characters_json', PE.characters.selected());
        set('profile_sections_order', PE.sections.order().join(','));
        set('profile_sections_config', PE.sections.config());
        set('profile_stats_json', PE.stats.value());
    };

    /** Il form cosi' com'e', con i JSON aggiornati. */
    const rawFormData = ({ withFiles = false } = {}) => {
        syncJsonFields();
        const fd = new FormData(form);
        if (!withFiles) ['avatar', 'banner', 'profile_music_file'].forEach((name) => fd.delete(name));
        // I radio delle righe hanno nomi casuali: il loro valore e' gia' nei JSON.
        Array.from(new Set(fd.keys())).filter((key) => key.startsWith('pe-local-')).forEach((key) => fd.delete(key));
        return fd;
    };

    /** FormData pronto da inviare: niente campi che servono solo all'editor. */
    const buildFormData = ({ withFiles = false } = {}) => {
        const fd = rawFormData({ withFiles });
        // Con "Carica un MP3" il link non deve sopravvivere.
        if (fd.get('music_source') === 'file') fd.set('profile_music_url', '');
        fd.delete('music_source');
        fd.delete('tilt_preset');
        // Con le schermate un tipo si vede se almeno una sua copia si vede:
        // gli occhi delle copie non sono campi del form.
        (PE.screens?.formOverrides?.() || []).forEach(([name, value]) => fd.set(name, value));
        return fd;
    };

    /** Tutti i valori come oggetto semplice (per anteprima e confronti). */
    const settings = () => {
        const out = {};
        for (const [key, value] of buildFormData().entries()) {
            if (typeof value === 'string') out[key] = value;
        }
        return out;
    };

    const snapshot = () => {
        const fd = rawFormData();
        const parts = [];
        for (const [key, value] of fd.entries()) {
            if (key === 'csrf_token' || typeof value !== 'string') continue;
            parts.push([key, value]);
        }
        return JSON.stringify(parts);
    };

    /** Riporta il form a un'istantanea (annulla, ripeti). */
    const restore = (snap) => {
        PE.blocks.remember();
        const entries = JSON.parse(snap);
        const values = new Map();
        entries.forEach(([key, value]) => {
            if (!values.has(key)) values.set(key, []);
            values.get(key).push(value);
        });
        const handled = new Set();
        $$('[name]', form).forEach((el) => {
            const name = el.name;
            if (['csrf_token', 'target_user_id'].includes(name) || el.type === 'file' || el.dataset.jsonField) return;
            const list = values.get(name) || [];
            if (el.type === 'checkbox') {
                el.checked = list.includes(el.value);
            } else if (el.type === 'radio') {
                el.checked = list.includes(el.value);
            } else if (el.type === 'hidden' && form.querySelector(`input[type="checkbox"][name="${CSS.escape(name)}"]`)) {
                // Il nascosto "0" della coppia hidden/checkbox resta com'e'.
            } else if (!handled.has(name)) {
                el.value = list.length ? list[list.length - 1] : '';
                handled.add(name);
            }
        });
        const json = (name, fallback) => {
            try { return JSON.parse((values.get(name) || [])[0] ?? fallback); } catch (_) { return JSON.parse(fallback); }
        };
        PE.items.load('socials', json('socials_json', '[]'));
        PE.items.load('links', json('links_json', '[]'));
        PE.items.load('projects', json('projects_json', '[]'));
        PE.items.load('contents', json('contents_json', '[]'));
        PE.items.load('blocks', json('blocks_json', '[]'));
        PE.items.load('embeds', json('embeds_json', '[]'));
        PE.items.loadFavorites(json('favorites_json', '[]'));
        PE.items.load('tags', json('profile_tags_json', '[]'));
        PE.badges.set(json('badges_json', '[]'));
        PE.characters.set(json('characters_json', '[]'));
        const statsRaw = (values.get('profile_stats_json') || [''])[0] || '';
        PE.stats.set(statsRaw === '' ? '' : json('profile_stats_json', '[]'));
        PE.sections.apply(((values.get('profile_sections_order') || [''])[0] || '').split(',').filter(Boolean), json('profile_sections_config', '{}'));
        PE.syncAll();
        syncDerived();
        PE.refreshSectionSummaries();
        PE.blocks.rebind();
        PE.cosm?.sync?.(); // R9: l'area «Cosmetici» ridisegna dai suoi campi nascosti
    };

    // ── Stato: bozza, pubblicato ────────────────────────────────────────────
    const statusEl = document.getElementById('peStatus');
    let publishedSnapshot = '';
    let draftState = 'idle';

    const renderStatus = () => {
        if (!statusEl) return;
        const dirty = snapshot() !== publishedSnapshot;
        let state = dirty ? 'dirty' : 'saved';
        let label = dirty ? t('Modifiche non salvate', 'Unsaved changes') : t('Tutto salvato', 'Everything saved');
        if (draftState === 'saving') { state = 'saving'; label = t('Salvo la bozza…', 'Saving draft…'); }
        if (draftState === 'error') { state = 'error'; label = t('Bozza non salvata', 'Draft not saved'); }
        statusEl.dataset.state = state;
        statusEl.querySelector('.pe-status-text').textContent = label;
        document.getElementById('pePublish')?.classList.toggle('is-attention', dirty);
    };

    let draftTimer = null;
    let draftQueue = Promise.resolve();
    let draftSeq = 0;
    let reloadPending = false;
    // Quante modifiche: una bozza in volo non deve "consumare" il ricaricamento di una modifica
    // arrivata dopo la sua istantanea, altrimenti l'anteprima resta alla modifica prima.
    let changeCount = 0;

    const saveDraft = () => {
        const seq = ++draftSeq;
        const upTo = changeCount;
        draftState = 'saving';
        renderStatus();
        const body = buildFormData();
        draftQueue = draftQueue.then(async () => {
            if (seq < draftSeq) return; // un'istantanea piu' nuova e' gia' in coda
            try {
                const res = await fetch('/api/update_profile_draft.php', { method: 'POST', body, credentials: 'same-origin' });
                const json = await res.json().catch(() => ({}));
                if (!json.ok) throw new Error(json.message || '');
                draftState = 'idle';
                if (reloadPending && seq === draftSeq) {
                    if (changeCount === upTo) reloadPending = false;
                    reloadPreview();
                }
            } catch (error) {
                draftState = 'error';
                if (error.message) PE.toast(error.message, { type: 'error' });
            }
            renderStatus();
        });
    };

    const scheduleDraft = (delay = 700) => {
        clearTimeout(draftTimer);
        draftTimer = setTimeout(saveDraft, delay);
    };

    // ── Cronologia ──────────────────────────────────────────────────────────
    const timeline = { stack: [], index: -1, timer: null, restoring: false };
    const undoBtn = document.getElementById('peUndo');
    const redoBtn = document.getElementById('peRedo');

    const updateHistoryButtons = () => {
        if (undoBtn) undoBtn.disabled = timeline.index <= 0;
        if (redoBtn) redoBtn.disabled = timeline.index >= timeline.stack.length - 1;
    };

    const pushHistory = () => {
        if (timeline.restoring) return;
        const snap = snapshot();
        if (timeline.stack[timeline.index] === snap) return;
        timeline.stack = timeline.stack.slice(0, timeline.index + 1);
        timeline.stack.push(snap);
        if (timeline.stack.length > 80) timeline.stack.shift();
        timeline.index = timeline.stack.length - 1;
        updateHistoryButtons();
    };

    // I cambi ravvicinati (una parola, un trascinamento) diventano un passo solo.
    const scheduleHistory = () => {
        clearTimeout(timeline.timer);
        timeline.timer = setTimeout(pushHistory, 450);
    };

    const goHistory = (step) => {
        clearTimeout(timeline.timer);
        pushHistory();
        const target = timeline.index + step;
        if (target < 0 || target >= timeline.stack.length) return;
        timeline.index = target;
        timeline.restoring = true;
        restore(timeline.stack[target]);
        timeline.restoring = false;
        updateHistoryButtons();
        sendLive();
        reloadPending = true;
        scheduleDraft(150);
        renderStatus();
    };

    undoBtn?.addEventListener('click', () => goHistory(-1));
    PE.undo = () => goHistory(-1);
    redoBtn?.addEventListener('click', () => goHistory(1));

    /** Da chiamare dopo ogni modifica. `structural`: l'anteprima va ricaricata. */
    /** `typing`: sta scrivendo un testo che si vede solo ricaricando, si aspetta la pausa. */
    PE.changed = ({ structural = false, live = true, typing = false } = {}) => {
        if (!ready) return;
        changeCount++;
        if (live) sendLive();
        if (structural || typing) reloadPending = true;
        scheduleDraft(structural ? 350 : 700);
        scheduleHistory();
        renderStatus();
        updateChecklist();
        PE.cardParts?.sync();
    };

    let ready = false;

    const onFieldEvent = (event) => {
        const el = event.target;
        if (!(el instanceof HTMLElement) || el.type === 'file' || el.closest('.pe-popover')) return;
        if (el.id === 'peCharacterSearch' || el.id === 'pePaletteInput') return;
        const insideItems = el.closest('.pe-item, .pe-badges, #peCharacters, [data-config], [data-instance-eye]');
        const name = el.name || '';
        if (!name && !insideItems && !el.dataset.field && !el.dataset.local) return;

        syncDerived(el);
        PE.updateShowIf();
        const writing = event.type === 'input' && el.matches('input[type="text"], input[type="url"], input[type="range"], textarea');
        const structural = insideItems ? !writing : (name && !LIVE_FIELDS.has(name));
        // Testi e cursori dentro le liste ricaricano l'anteprima solo a fine movimento.
        PE.changed({ structural: !!structural, typing: !!insideItems && writing });
    };
    form.addEventListener('input', onFieldEvent);
    form.addEventListener('change', onFieldEvent);

    // ── Campi collegati ─────────────────────────────────────────────────────
    const byName = (name) => form.querySelector(`[name="${CSS.escape(name)}"]:not([type="hidden"])`) || form.querySelector(`[name="${CSS.escape(name)}"]`);
    const radioValue = (name) => form.querySelector(`input[name="${CSS.escape(name)}"]:checked`)?.value ?? '';

    // ── Leggibilità dei colori ──────────────────────────────────────────────
    const toRgb = (color) => [1, 3, 5].map((i) => parseInt(color.slice(i, i + 2), 16));
    const toHex = (parts) => '#' + parts.map((x) => Math.round(x).toString(16).padStart(2, '0')).join('');
    const blend = (top, under, alpha) => toHex(toRgb(top).map((x, i) => x * alpha + toRgb(under)[i] * (1 - alpha)));
    const luminance = (color) => toRgb(color).reduce((sum, x, i) => {
        const c = x / 255;
        return sum + [0.2126, 0.7152, 0.0722][i] * (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4);
    }, 0);
    const contrast = (a, b) => {
        const [x, y] = [luminance(a), luminance(b)].sort((m, n) => n - m);
        return (x + 0.05) / (y + 0.05);
    };
    /** La tinta piu' vicina a `color` che si legge su `under`: verso il bianco o verso il nero. */
    const readable = (color, under, min) => {
        for (let step = 0.04; step <= 1.001; step += 0.04) {
            const options = ['#ffffff', '#000000'].map((end) => blend(end, color, Math.min(step, 1))).filter((c) => contrast(c, under) >= min);
            if (options.length) return options[0];
        }
        return luminance(under) > 0.4 ? '#111827' : '#ffffff';
    };

    PE.contrast = contrast;
    PE.readable = readable;

    /** Un riquadro com'e' sopra il colore di sfondo, coi valori del form o quelli che stanno per arrivare. */
    const cardColor = (next = {}) => {
        const raw = (name, fallback) => next[name] ?? (byName(name)?.value || fallback);
        const light = (next.profile_theme ?? radioValue('profile_theme')) === 'light';
        return blend(PE.hex(raw('profile_card_color', '')) || (light ? '#ffffff' : '#080c18'), PE.hex(raw('profile_bg_color', '')) || (light ? '#ffffff' : '#02040a'), Number(raw('profile_card_opacity', 68)) / 100);
    };
    /** Il nome bianco o nero di base passa a quello dei due che si legge; un colore scelto resta. */
    const nameColor = (next = {}) => {
        const current = PE.hex(byName('profile_name_color')?.value);
        if (!['#ffffff', '#f7f8ff', '#f5f5f7', '#111827', '#111111'].includes(current)) return current || '';
        const card = cardColor(next);
        return contrast('#ffffff', card) >= contrast('#111827', card) ? '#ffffff' : '#111827';
    };

    /**
     * Gli avvisi sotto i colori. Il fondo e' il riquadro sopra il colore
     * di sfondo: dell'immagine non si sa niente, quindi con riquadri quasi
     * trasparenti sopra un'immagine ben visibile non si dice nulla.
     */
    const checkContrast = () => {
        const notes = $$('[data-contrast-for]');
        if (!notes.length) return;
        const light = radioValue('profile_theme') === 'light';
        const value = (name) => PE.hex(byName(name)?.value);
        const base = light ? '#111827' : '#f7f8ff';
        const accent = value('accent_color') || data.siteLook.dark.accent_color;
        const cardOpacity = Number(byName('profile_card_opacity')?.value ?? 68) / 100;
        const bgOpacity = Number(byName('profile_bg_opacity')?.value ?? 80) / 100;
        const card = cardColor();
        const unsure = cardOpacity < 0.4 && bgOpacity < 0.6;
        const ownColors = ['gradient', 'rainbow', 'fire', 'water']; // PROFILE_NAME_EFFECTS_OWN_COLORS
        const rules = {
            profile_name_color: { color: ownColors.includes(radioValue('profile_name_effect')) ? null : value('profile_name_color'), under: card, min: 2, text: t('Il nome si legge poco sui riquadri.', 'Your name is hard to read on the boxes.') },
            profile_text_color: { color: value('profile_text_color') || base, under: card, min: 4.5, text: t('I testi si leggono poco sui riquadri.', 'Text is hard to read on the boxes.') },
            profile_icon_color: { color: value('profile_icon_color'), under: card, min: 3, text: t('Le icone si vedono poco sui riquadri.', 'Icons are hard to see on the boxes.') },
            profile_pill_color: { color: value('profile_pill_color'), under: blend(accent, card, 0.12), min: 4.5, text: t('Le pillole si leggono poco.', 'Pills are hard to read.') },
            profile_button_color: { color: value('profile_button_color'), under: card, min: 4.5, text: t('I pulsanti si leggono poco.', 'Buttons are hard to read.') },
        };
        notes.forEach((note) => {
            const rule = rules[note.dataset.contrastFor];
            const bad = !!rule?.color && !unsure && contrast(rule.color, rule.under) < rule.min;
            if (bad) {
                note.querySelector('span').textContent = rule.text;
                note.querySelector('button').onclick = () => applySettings({ [note.dataset.contrastFor]: readable(rule.color, rule.under, rule.min) });
            }
            note.hidden = !bad;
        });
    };

    const syncDerived = (changed = null) => {
        PE.cardParts?.sync();
        // Cambiando tema cambiano i colori di chi «segue il tema».
        if (changed?.name === 'profile_theme') {
            // Chi ha ancora i colori del sito passa a quelli dell'altro tema;
            // quelli cambiati a mano restano.
            const next = radioValue('profile_theme') === 'light' ? 'light' : 'dark';
            const from = data.siteLook[next === 'light' ? 'dark' : 'light'];
            if (PE.hex(byName('accent_color')?.value) === from.accent_color) {
                Object.entries(data.siteLook[next]).forEach(([name, color]) => {
                    const input = byName(name);
                    if (input && (PE.hex(input.value) || '') === from[name]) input.value = color;
                });
            }
            if (byName('profile_name_color')) byName('profile_name_color').value = nameColor();
            $$('[data-color-field]', form).forEach(PE.syncColor);
        }
        checkContrast();

        // L'anteprima piccola dello sfondo, col suo colore sopra.
        const bgPreview = document.getElementById('peBgPreview');
        if (bgPreview && byName('profile_bg_opacity')) {
            bgPreview.style.setProperty('--pe-bg-color', PE.hex(byName('profile_bg_color')?.value) || (radioValue('profile_theme') === 'light' ? '#ffffff' : '#02040a'));
            bgPreview.style.setProperty('--pe-bg-media', String(1 - Number(byName('profile_bg_opacity').value) / 100));
        }

        // Anello: "Nessuno" spegne l'anello.
        const ringValue = radioValue('avatar_ring_style');
        const ringEnabled = document.getElementById('peRingEnabled');
        if (ringValue && ringEnabled) ringEnabled.value = ringValue === 'none' ? '0' : '1';

        // I riquadri degli anelli usano la forma, la cornice e i colori scelti.
        const ringPicker = document.getElementById('peRingPicker');
        if (ringPicker) {
            ringPicker.dataset.avatarShape = radioValue('profile_avatar_shape') || 'circle';
            const frame = form.querySelector('input[type="checkbox"][name="profile_avatar_border"]');
            ringPicker.dataset.avatarBorder = frame && !frame.checked ? '0' : '1';
            const ringColor = PE.hex(byName('avatar_ring_color')?.value) || PE.hex(byName('accent_color')?.value);
            if (ringColor) ringPicker.style.setProperty('--profile-ring', ringColor);
            const secondary = PE.hex(byName('profile_secondary_color')?.value);
            if (secondary) ringPicker.style.setProperty('--accent-2', secondary);
        }

        // Le anteprime degli effetti usano i colori del profilo.
        const fxAccent = PE.hex(byName('accent_color')?.value);
        const fxSecondary = PE.hex(byName('profile_secondary_color')?.value);
        $$('[data-fx-picker]').forEach((picker) => {
            if (fxAccent) picker.style.setProperty('--accent', fxAccent);
            if (fxSecondary) picker.style.setProperty('--accent-2', fxSecondary);
        });

        // Inclinazione: il livello scrive i quattro valori.
        const tiltPreset = radioValue('tilt_preset');
        const tiltEnabled = document.getElementById('peTiltEnabled');
        if (tiltEnabled) tiltEnabled.value = tiltPreset === 'off' ? '0' : '1';
        if (changed?.name === 'tilt_preset' && data.catalog.tilt_presets[tiltPreset]) {
            const p = data.catalog.tilt_presets[tiltPreset];
            [['tilt_max', p.max], ['tilt_glare', p.glare], ['tilt_zoom', p.zoom], ['tilt_speed', p.speed]].forEach(([n, v]) => {
                const input = byName(n);
                if (input) { input.value = v; PE.syncSlider(input); }
            });
        }

        // Anteprima del nome dentro l'editor.
        // I colori valgono per l'anteprima e per i riquadri degli effetti.
        const nameFx = document.getElementById('peNameFx');
        if (nameFx) {
            nameFx.style.setProperty('--name-color', byName('profile_name_color')?.value || '#ffffff');
            nameFx.style.setProperty('--name-grad-1', byName('profile_name_grad_color1')?.value || '#ffffff');
            nameFx.style.setProperty('--name-grad-2', byName('profile_name_grad_color2')?.value || '#8b5cf6');
            nameFx.style.setProperty('--name-angle', `${byName('profile_name_grad_angle')?.value || 90}deg`);
            nameFx.style.setProperty('--name-glow-color', byName('profile_name_glow_color')?.value || '#8b5cf6');
            // Vuoti = colori classici: la variabile va proprio tolta.
            [['--name-glitch-1', 'profile_name_glitch_color1'], ['--name-glitch-2', 'profile_name_glitch_color2'], ['--name-sparkle-color', 'profile_name_sparkle_color']].forEach(([cssVar, field]) => {
                const value = PE.hex(byName(field)?.value);
                if (value) nameFx.style.setProperty(cssVar, value);
                else nameFx.style.removeProperty(cssVar);
            });
            const nameAccent = PE.hex(byName('accent_color')?.value);
            if (nameAccent) nameFx.style.setProperty('--accent', nameAccent);
        }
        const sample = document.querySelector('#peNamePreview .pe-name-sample');
        if (sample && window.CripsumNameEffects) {
            const displayName = byName('display_name')?.value.trim() || byName('username')?.value.trim() || 'Aa';
            window.CripsumNameEffects.apply(sample, radioValue('profile_name_effect') || 'none', { text: displayName });
        }

        // Forma della foto nell'editor.
        const avatarEditor = document.querySelector('.pe-avatar-editor');
        if (avatarEditor) avatarEditor.dataset.avatarShape = radioValue('profile_avatar_shape') || 'circle';

        // Le schermate esistono solo con il layout "A schermate": cambiando
        // layout il riquadro compare o sparisce.
        if (changed?.name === 'profile_layout_choice' || changed === null) {
            PE.screens?.render();
        }

        // Anteprima del contatore delle visite, accanto ai due interruttori.
        const viewsPreview = document.getElementById('peViewsPreview');
        if (viewsPreview) {
            const checked = (name) => !!form.querySelector(`input[type="checkbox"][name="${name}"]`)?.checked;
            viewsPreview.classList.toggle('bio-pill--bare', !checked('profile_views_pill'));
            viewsPreview.querySelector('.profile-views-label').hidden = !checked('profile_views_label');
        }

        // Riquadri del cursore e area di prova.
        PE.cursorEditor?.sync();

        // L'accento dell'editor segue quello del profilo.
        const chosen = PE.hex(byName('accent_color')?.value);
        const accent = chosen === data.siteLook.dark.accent_color ? data.neutralAccent : chosen;
        if (accent) {
            // --editor-accent serve al ritaglio foto, --accent alla guida Markdown.
            const rgb = [1, 3, 5].map((i) => parseInt(accent.slice(i, i + 2), 16)).join(', ');
            document.body.style.setProperty('--pe-accent', accent);
            document.body.style.setProperty('--pe-on-accent', luminance(accent) > 0.45 ? '#111827' : '#ffffff');
            document.body.style.setProperty('--editor-accent', accent);
            document.body.style.setProperty('--editor-accent-rgb', rgb);
            document.body.style.setProperty('--accent', accent);
            document.body.style.setProperty('--accent-rgb', rgb);
        }
    };

    // ── Anteprima ───────────────────────────────────────────────────────────
    const frame = document.getElementById('peFrame');
    const post = (message) => {
        if (iframe?.contentWindow) iframe.contentWindow.postMessage(message, window.location.origin);
    };

    let liveTimer = null;
    // Un timer breve e non requestAnimationFrame: rAF si ferma quando la finestra
    // non sta disegnando, e l'anteprima restava indietro senza motivo apparente.
    const sendLive = () => {
        clearTimeout(liveTimer);
        liveTimer = setTimeout(() => post({ type: 'cripsum:settings', settings: settings(), premium: !!data.premium }), 30);
    };

    // Un ricaricamento chiesto mentre l'anteprima sta gia' ricaricando andrebbe perso (il messaggio
    // arriva alla pagina che se ne va): si segna e parte appena finisce. Il timer evita di restare
    // bloccati se l'anteprima non risponde.
    let previewLoading = false;
    let reloadAgain = false;
    let previewTimer = 0;
    // La pagina dell'anteprima si aggiorna da sola senza ricaricarsi
    // (assets/js/profile-live.js); se non ci riesce si ricarica e arriva `load`.
    const reloadPreview = ({ saved = false } = {}) => {
        if (previewLoading) { reloadAgain = true; return; }
        previewLoading = true;
        clearTimeout(previewTimer);
        previewTimer = setTimeout(() => { previewLoading = false; }, 8000);
        frame?.classList.add('is-loading');
        post({ type: 'cripsum:refresh', saved });
    };

    const media = { avatar: null, background: null, music: null };

    const previewReady = () => {
        previewLoading = false;
        clearTimeout(previewTimer);
        if (reloadAgain) { reloadAgain = false; reloadPreview(); return false; }
        frame?.classList.remove('is-loading');
        sendLive();
        return true;
    };

    window.addEventListener('message', (event) => {
        if (event.origin === window.location.origin && event.source === iframe?.contentWindow && event.data?.type === 'cripsum:refreshed') previewReady();
    });

    iframe?.addEventListener('load', () => {
        if (!previewReady()) return;
        if (media.avatar) post({ type: 'cripsum:media', kind: 'avatar', url: media.avatar });
        if (media.background) post({ type: 'cripsum:media', kind: 'background', url: media.background.url, fileType: media.background.type });
        if (media.music) post({ type: 'cripsum:media', kind: 'music', url: media.music });
    });

    PE.focusPreviewSection = (section) => post({ type: 'cripsum:focus', section });
    // Dispositivo e larghezza del pannello: workspace.js

    // La schermata d'ingresso si rivede quando si accende e con «Guardala».
    const showEnter = () => post({ type: 'cripsum:enter', text: byName('profile_enter_text')?.value.trim() || 'Click to Enter' });
    document.getElementById('peEnterShow')?.addEventListener('click', showEnter);
    form.addEventListener('change', (event) => {
        if (event.target.name === 'profile_click_to_enter' && event.target.checked) showEnter();
    });

    // La matita sull'anteprima (assets/js/profile-pick.js) porta al comando.
    window.addEventListener('message', (event) => {
        if (event.origin !== window.location.origin || event.source !== iframe?.contentWindow || event.data?.type !== 'cripsum:edit') return;
        const { section, field, nth = 0, item = -1, items = 0 } = event.data;
        PE.workspace?.leaveFull();
        if (field) {
            // Senza Shop i badge della card si scelgono nella loro sezione.
            const place = field === '#grp-cosm-badges' && !document.querySelector(field) ? '#sec-badges' : field;
            const known = /^(#(?:grp|sec)-[a-z-]+|\[name="[a-z_]+"\])$/.test(place) ? document.querySelector(place.startsWith('#') ? place : `${place}:not([type="hidden"])`) : null;
            if (known) { PE.blocks.close(); reveal(known.closest('.pe-field, .pe-toggle') || known); }
            return;
        }
        if (!/^[a-z_]+$/.test(section || '')) return;
        const card = PE.sections.cardAt(section, Number(nth) || 0);
        if (!card) return;
        const rows = PE.items.shownIn(card);
        const row = rows.length === Number(items) ? rows[Number(item)] : null;
        if (row && PE.blocks.isOpen() && section === 'blocks') { PE.blocks.close(); }
        else if (PE.blocks.isOpen()) PE.blocks.close();
        reveal(row || card);
    });

    // Anteprima a tutto schermo sui telefoni
    $$('[data-toggle-preview]').forEach((btn) => btn.addEventListener('click', () => {
        document.body.classList.toggle('pe-show-preview');
    }));

    // ── File: foto, sfondo, musica ──────────────────────────────────────────
    const avatarInput = document.getElementById('peAvatarInput');
    const bannerInput = document.getElementById('peBannerInput');
    const musicInput = document.getElementById('peMusicInput');

    const rejectFile = (input, message) => {
        input.value = '';
        PE.toast(message, { type: 'error' });
    };

    const loadCropper = () => new Promise((resolve) => {
        if (window.CripsumPhotoCropper) { resolve(); return; }
        const script = document.createElement('script');
        script.src = '/assets/js/photo-cropper.js?v=1.3';
        script.onload = resolve;
        script.onerror = resolve;
        document.head.appendChild(script);
    });

    avatarInput?.addEventListener('change', async () => {
        let file = avatarInput.files?.[0];
        if (!file) return;
        if (!file.type.startsWith('image/')) { rejectFile(avatarInput, t('Scegli un\'immagine.', 'Choose an image.')); return; }
        await loadCropper();
        if (window.CripsumPhotoCropper) {
            let cropped = null;
            try {
                cropped = await window.CripsumPhotoCropper.open(file, { shape: radioValue('profile_avatar_shape') || 'circle' });
            } catch (_) {
                cropped = file;
            }
            if (!cropped) { avatarInput.value = ''; return; }
            if (cropped !== file) {
                const dt = new DataTransfer();
                dt.items.add(cropped);
                avatarInput.files = dt.files;
                file = cropped;
            }
        }
        const limit = data.uploadLimits.avatar;
        if (file.size > limit) { rejectFile(avatarInput, t(`Foto troppo pesante: il massimo è ${PE.formatBytes(limit)}.`, `Photo too large: the maximum is ${PE.formatBytes(limit)}.`)); return; }
        const reader = new FileReader();
        reader.onload = () => {
            media.avatar = reader.result;
            const preview = document.getElementById('peAvatarPreview');
            if (preview) preview.src = reader.result;
            post({ type: 'cripsum:media', kind: 'avatar', url: reader.result });
        };
        reader.readAsDataURL(file);
        const useDiscord = form.querySelector('input[type="checkbox"][name="discord_use_avatar"]');
        if (useDiscord?.checked) { useDiscord.checked = false; }
        PE.toast(t('Foto pronta: premi Salva per usarla.', 'Photo ready: press Save to use it.'), { type: 'success' });
        PE.changed({ live: false });
        updateChecklist();
    });

    bannerInput?.addEventListener('change', () => {
        const file = bannerInput.files?.[0];
        if (!file) return;
        if (!/^(image|video)\//.test(file.type)) { rejectFile(bannerInput, t('Usa un\'immagine o un video.', 'Use an image or a video.')); return; }
        const limit = data.uploadLimits.background;
        if (file.size > limit) { rejectFile(bannerInput, t(`Sfondo troppo pesante: il massimo è ${PE.formatBytes(limit)}.`, `Background too large: the maximum is ${PE.formatBytes(limit)}.`)); return; }
        const url = URL.createObjectURL(file);
        media.background = { url, type: file.type };
        const preview = document.getElementById('peBgPreview');
        if (preview) {
            preview.innerHTML = file.type.startsWith('video/') ? `<video src="${url}" muted loop playsinline autoplay></video>` : `<img src="${url}" alt="">`;
        }
        post({ type: 'cripsum:media', kind: 'background', url, fileType: file.type });
        PE.toast(t('Sfondo pronto: premi Salva per usarlo.', 'Background ready: press Save to use it.'), { type: 'success' });
        PE.changed({ live: false });
        updateChecklist();
    });

    musicInput?.addEventListener('change', () => {
        const file = musicInput.files?.[0];
        if (!file) return;
        if (!(file.type === 'audio/mpeg' || /\.mp3$/i.test(file.name))) { rejectFile(musicInput, t('Usa un file MP3.', 'Use an MP3 file.')); return; }
        const limit = data.uploadLimits.music;
        if (file.size > limit) { rejectFile(musicInput, t(`MP3 troppo pesante: il massimo è ${PE.formatBytes(limit)}.`, `MP3 too large: the maximum is ${PE.formatBytes(limit)}.`)); return; }
        media.music = URL.createObjectURL(file);
        const name = document.getElementById('peMusicName');
        if (name) name.textContent = file.name;
        const title = byName('profile_music_title');
        if (title && !title.value.trim()) title.value = file.name.replace(/\.mp3$/i, '');
        setMusicFileState(true);
        post({ type: 'cripsum:media', kind: 'music', url: media.music, title: title?.value || '' });
        PE.changed();
    });

    /** La card del file: nome, etichetta del pulsante e tasto Elimina. */
    const setMusicFileState = (hasFile, fileName = '') => {
        const card = document.getElementById('peMusicCard');
        const name = document.getElementById('peMusicName');
        const pick = document.getElementById('peMusicPick');
        const del = document.getElementById('peMusicDelete');
        if (card) card.dataset.hasFile = hasFile ? '1' : '0';
        if (name && !hasFile) name.textContent = t('Nessun file', 'No file');
        if (name && hasFile && fileName) name.textContent = fileName;
        if (pick) pick.textContent = hasFile ? t('Sostituisci', 'Replace') : t('Scegli', 'Choose');
        if (del) del.hidden = !hasFile;
    };

    document.getElementById('peMusicDelete')?.addEventListener('click', async (event) => {
        const button = event.currentTarget;
        const ok = await PE.confirm(
            t('Il file caricato viene cancellato subito, senza aspettare Salva.', 'The uploaded file is deleted right away, without waiting for Save.'),
            { title: t('Eliminare l\'audio del profilo?', 'Delete your profile audio?'), confirmLabel: t('Elimina', 'Delete'), danger: true }
        );
        if (!ok) return;

        button.disabled = true;
        try {
            const body = new FormData();
            body.set('csrf_token', form.querySelector('input[name="csrf_token"]').value);
            body.set('target_user_id', String(data.targetUserId));
            const response = await fetch('/api/profile/delete_music.php', { method: 'POST', body, credentials: 'same-origin' });
            const json = await response.json().catch(() => ({}));
            if (!response.ok || !json.ok) throw new Error(json.message || t('Non riesco a eliminare il file.', 'Cannot delete the file.'));

            // Il file scelto ma non ancora inviato va tolto anche dal form.
            if (musicInput) musicInput.value = '';
            media.music = null;
            const cover = byName('profile_music_cover');
            if (cover && cover.value) {
                cover.value = '';
                const wrap = cover.closest('[data-media-url]');
                if (wrap) PE.syncMediaUrl(wrap);
            }
            setMusicFileState(false);
            PE.toast(t('MP3 eliminato.', 'MP3 deleted.'), { type: 'success' });
            PE.changed({ structural: true });
        } catch (error) {
            PE.toast(error.message, { type: 'error' });
        } finally {
            button.disabled = false;
        }
    });

    // Cerca il brano su iTunes e riempie titolo, artista e copertina.
    document.getElementById('peMusicLookup')?.addEventListener('click', () => {
        PE.mediaSearch?.open('music', {
            title: t('Cerca una canzone', 'Find a song'),
            onPick: (item) => {
                const title = byName('profile_music_title');
                const artist = byName('profile_music_artist');
                if (title) { title.value = (item.title || '').slice(0, 80); title.peSyncCounter?.(); }
                if (artist) artist.value = (item.subtitle || '').slice(0, 80);
                const cover = byName('profile_music_cover');
                if (cover && item.image && data.premium) {
                    cover.value = item.image;
                    const wrap = cover.closest('[data-media-url]');
                    if (wrap) PE.syncMediaUrl(wrap);
                }
                PE.changed();
                PE.toast(t('Brano compilato.', 'Song filled in.'), { type: 'success' });
            },
        });
    });

    // ── Aree e navigazione ──────────────────────────────────────────────────
    const showView = (view, { focus = false } = {}) => {
        if (view === 'effects') view = 'cosmetics'; // R9: Effetti e' dentro Cosmetici (vecchi link e schede ricordate)
        if (!document.getElementById(`view-${view}`)) return;
        $$('.pe-rail-btn[data-view]').forEach((btn) => {
            const active = btn.dataset.view === view;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-current', active ? 'page' : 'false');
        });
        $$('[data-view-panel]').forEach((panel) => {
            const active = panel.dataset.viewPanel === view;
            panel.hidden = !active;
            panel.classList.toggle('is-active', active);
        });
        document.body.classList.remove('pe-show-preview');
        PE.blocks.close();
        const panel = document.getElementById('pePanel');
        if (panel && !focus) panel.scrollTop = 0;
        try { sessionStorage.setItem(storageKey('view'), view); } catch (_) { /* niente */ }
        if (location.hash !== `#${view}`) window.history.replaceState(null, '', `#${view}`);
        PE.updateShowIf();
    };

    $$('.pe-rail-btn[data-view]').forEach((btn) => btn.addEventListener('click', () => showView(btn.dataset.view)));

    /** Porta a un'impostazione: apre l'area, la sezione o i dettagli, evidenzia. */
    const reveal = (el) => {
        if (!el) return;
        const view = el.closest('[data-view-panel]')?.dataset.viewPanel;
        if (view) showView(view, { focus: true });
        let section = el.closest('.pe-section');
        // Con le schermate la scheda originale di un tipo sta fuori vista:
        // si va alla sua prima copia nelle schermate.
        if (section && section.closest('#peSectionsHolder')) {
            const shown = PE.screens?.cardFor?.(section.dataset.section);
            if (shown) {
                el = shown;
                section = shown;
            }
        }
        if (section) PE.sections.toggle(section, true);
        const details = el.closest('details');
        if (details) details.open = true;
        const item = el.closest('.pe-item');
        if (item && !item.classList.contains('is-open')) item.querySelector('.pe-item-toggle')?.click();
        requestAnimationFrame(() => {
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            el.classList.remove('pe-flash');
            void el.offsetWidth;
            el.classList.add('pe-flash');
            el.querySelector('input:not([type="hidden"]), select, textarea, button')?.focus({ preventScroll: true });
        });
    };

    document.addEventListener('click', (event) => {
        const go = event.target.closest('[data-goto]');
        const place = go && document.getElementById(go.dataset.goto);
        // Di un campo si mette in vista tutto il riquadro, col suo titolo.
        if (place) reveal(place.matches('input, textarea, select') ? place.closest('.pe-field') || place : place);
    });

    // ── Ricerca delle impostazioni ──────────────────────────────────────────
    const palette = document.getElementById('pePalette');
    const paletteInput = document.getElementById('pePaletteInput');
    const paletteResults = document.getElementById('pePaletteResults');
    const normalize = (s) => String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    let paletteIndex = [];
    let paletteActive = 0;

    const buildIndex = () => {
        const viewNames = Object.fromEntries($$('.pe-rail-btn[data-view]').map((b) => [b.dataset.view, (b.querySelector('.pe-rail-label') || b).textContent.trim()]));
        paletteIndex = $$('[data-search]', form).filter((el) => !el.closest('.pe-item')).map((el) => {
            const label = el.querySelector('.pe-field-title, .pe-field-label label, .pe-toggle-title, .pe-group-head h3, .pe-section-text strong, h4')?.textContent?.trim()
                || el.dataset.search.split(' ').slice(0, 4).join(' ');
            const group = el.closest('.pe-group')?.querySelector('.pe-group-head h3')?.textContent?.trim();
            const view = el.closest('[data-view-panel]')?.dataset.viewPanel;
            return { el, label, path: [viewNames[view], group !== label ? group : null].filter(Boolean).join(' › '), haystack: normalize(`${label} ${el.dataset.search} ${group || ''}`) };
        });
    };

    const renderResults = () => {
        const q = normalize(paletteInput.value).trim();
        const tokens = q.split(/\s+/).filter(Boolean);
        const results = (tokens.length
            ? paletteIndex.filter((r) => tokens.every((tok) => r.haystack.includes(tok)))
                .sort((a, b) => (normalize(a.label).startsWith(tokens[0]) ? -1 : 0) - (normalize(b.label).startsWith(tokens[0]) ? -1 : 0))
            : paletteIndex.filter((r) => r.el.classList.contains('pe-group') || r.el.classList.contains('pe-section'))
        ).slice(0, 12);
        paletteActive = 0;
        paletteResults.innerHTML = results.length ? '' : `<li class="pe-palette-empty">${PE.escape(t('Nessuna impostazione trovata.', 'No settings found.'))}</li>`;
        results.forEach((r, i) => {
            const li = document.createElement('li');
            li.setAttribute('role', 'option');
            li.className = 'pe-palette-result' + (i === 0 ? ' is-active' : '');
            li.innerHTML = '<strong></strong><small></small>';
            li.querySelector('strong').textContent = r.label;
            li.querySelector('small').textContent = r.path;
            li.addEventListener('click', () => { palette.close(); reveal(r.el); });
            li.addEventListener('mousemove', () => {
                paletteActive = i;
                $$('.pe-palette-result', paletteResults).forEach((x, j) => x.classList.toggle('is-active', j === i));
            });
            li.peTarget = r.el;
            paletteResults.appendChild(li);
        });
    };

    const openPalette = () => {
        if (!palette) return;
        buildIndex();
        paletteInput.value = '';
        renderResults();
        palette.showModal();
        paletteInput.focus();
    };

    document.getElementById('peSearchOpen')?.addEventListener('click', openPalette);
    paletteInput?.addEventListener('input', renderResults);
    paletteInput?.addEventListener('keydown', (event) => {
        const items = $$('.pe-palette-result', paletteResults);
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            paletteActive = (paletteActive + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % Math.max(items.length, 1);
            items.forEach((x, j) => x.classList.toggle('is-active', j === paletteActive));
            items[paletteActive]?.scrollIntoView({ block: 'nearest' });
        }
        if (event.key === 'Enter') {
            event.preventDefault();
            const target = items[paletteActive]?.peTarget;
            if (target) { palette.close(); reveal(target); }
        }
    });

    // ── Scorciatoie ─────────────────────────────────────────────────────────
    document.addEventListener('keydown', (event) => {
        const mod = event.ctrlKey || event.metaKey;
        if (!mod) return;
        const key = event.key.toLowerCase();
        const typing = event.target.matches?.('input:not([type="range"]):not([type="checkbox"]):not([type="radio"]), textarea');
        if (key === 'k') { event.preventDefault(); openPalette(); }
        if (key === 's') { event.preventDefault(); form.requestSubmit(); }
        if (!typing && key === 'z' && !event.shiftKey) { event.preventDefault(); goHistory(-1); }
        if (!typing && (key === 'y' || (key === 'z' && event.shiftKey))) { event.preventDefault(); goHistory(1); }
    });

    // ── Temi, palette, ripristino ───────────────────────────────────────────
    const setField = (name, value) => {
        const els = $$(`[name="${CSS.escape(name)}"]`, form);
        if (!els.length) return;
        const radios = els.filter((el) => el.type === 'radio');
        if (radios.length) { radios.forEach((r) => { r.checked = String(r.value) === String(value); }); return; }
        const box = els.find((el) => el.type === 'checkbox');
        if (box) { box.checked = value === true || value === 1 || value === '1' || value === 'glow'; return; }
        els[els.length - 1].value = value;
    };

    const applySettings = (values, message) => {
        pushHistory();
        Object.entries(values).forEach(([name, value]) => {
            if (name === 'profile_font' && !data.premium) {
                const option = form.querySelector(`select[name="profile_font"] option[value="${CSS.escape(value)}"]`);
                if (option?.dataset.locked) return;
            }
            setField(name, value);
        });
        PE.syncAll();
        syncDerived();
        PE.changed({ structural: true });
        pushHistory();
        if (message) PE.toast(message, { type: 'success', action: { label: t('Annulla', 'Undo'), run: () => goHistory(-1) } });
    };

    $$('[data-theme-preset]').forEach((btn) => btn.addEventListener('click', () => {
        if (!data.premium) return;
        const theme = data.catalog.themes.find((th) => th.value === btn.dataset.themePreset);
        if (!theme) return;
        // I colori che lo stile non dice tornano al tema: quelli di prima
        // potrebbero non leggersi sui riquadri nuovi.
        const values = { profile_icon_color: '', profile_pill_color: '', profile_button_color: '', profile_bg_color: '', ...theme.settings };
        values.profile_border_style = values.profile_border_style === 'glow' ? '1' : '0';
        values.profile_name_color = nameColor(values);
        applySettings(values, t(`Tema «${theme.label}» applicato.`, `“${theme.label}” theme applied.`));
    }));

    $$('[data-palette]').forEach((btn) => btn.addEventListener('click', () => {
        const p = data.catalog.palettes[Number(btn.dataset.palette)];
        if (p) applySettings({ accent_color: p.accent_color, profile_secondary_color: p.profile_secondary_color });
    }));

    document.getElementById('peResetAppearance')?.addEventListener('click', async () => {
        const ok = await PE.confirm(
            t('Colori, forme, bordi e sfondo tornano come erano all\'inizio. Potrai annullare.', 'Colors, shapes, borders and background go back to how they started. You can undo it.'),
            { title: t('Ripristinare l\'aspetto?', 'Reset the style?'), confirmLabel: t('Ripristina', 'Reset'), icon: 'fa-solid fa-rotate-left' }
        );
        if (!ok) return;
        applySettings({
            profile_name_color: nameColor({ profile_theme: 'dark', profile_card_opacity: 68, ...data.siteLook.dark }),
            profile_theme: 'dark', ...data.siteLook.dark, profile_layout_choice: 'clean',
            profile_border_radius: 30, profile_ui_shape: 'pill', profile_avatar_shape: 'circle', profile_card_opacity: 68, profile_card_blur: 20,
            profile_border_width: 1, profile_border_color: '', profile_border_opacity: 100, profile_border_style: '0',
            profile_socials_style: 'icons', profile_social_size: 42, profile_icon_spacing: 8, profile_font: 'Poppins',
            profile_icon_color: '', profile_pill_color: '', profile_button_color: '', profile_bg_opacity: 80,
            profile_bg_overlay_opacity: 1, profile_bg_blur: 0, profile_bg_orbs_opacity: 0,
        }, t('Aspetto ripristinato.', 'Style reset.'));
    });

    // ── Preset salvati ──────────────────────────────────────────────────────
    const presetsEl = document.getElementById('pePresets');
    const presetRequest = async (action, extra = {}, { withForm = false } = {}) => {
        // Il preset prende quello che si vede, file appena scelti compresi.
        if (withForm && PE.uploads.hasPending()) await PE.uploads.waitForAll();
        const body = withForm ? buildFormData({ withFiles: true }) : new FormData();
        body.set('csrf_token', form.querySelector('input[name="csrf_token"]').value);
        body.set('target_user_id', String(data.targetUserId));
        Object.entries(extra).forEach(([k, v]) => body.set(k, v));
        const res = await fetch(`/api/manage_presets.php?action=${action}`, { method: 'POST', body, credentials: 'same-origin' });
        const json = await res.json().catch(() => ({}));
        if (!res.ok || !json.ok) throw new Error(json.message || t('Operazione non riuscita.', 'Something went wrong.'));
        return json;
    };

    // L'avviso sui cosmetici rimasti fuori deve sopravvivere al ricaricamento.
    const presetNote = (json) => {
        const skipped = json.cosm_skipped || [];
        let note = '';
        if (json.cosm_failed) {
            note = t('Il preset è attivo, ma i cosmetici no: sceglili in Cosmetici.', 'The preset is on, but its cosmetics are not: pick them in Cosmetics.');
        } else if (skipped.length) {
            const names = skipped.map((it) => (data.lang === 'en' ? it.en || it.it : it.it)).filter(Boolean);
            note = t('Non hai più alcuni cosmetici di questo preset, sono rimasti fuori', 'You no longer own some cosmetics in this preset, so they were left out')
                + (names.length ? `: ${names.join(', ')}.` : '.');
        }
        if (note) try { sessionStorage.setItem('pe-preset-note', note); } catch (_) { /* niente avviso */ }
    };

    const inlineName = (anchor, initial, onSave) => {
        const row = document.createElement('div');
        row.className = 'pe-inline-form';
        row.innerHTML = `<input type="text" class="pe-input" maxlength="60" placeholder="${PE.escape(t('Nome del preset', 'Preset name'))}"><button type="button" class="pe-btn pe-btn-primary pe-btn-sm">${PE.escape(t('Salva', 'Save'))}</button><button type="button" class="pe-btn pe-btn-ghost pe-btn-sm">${PE.escape(t('Annulla', 'Cancel'))}</button>`;
        const input = row.querySelector('input');
        input.value = initial;
        const [save, cancel] = row.querySelectorAll('button');
        const done = () => row.remove();
        const submit = async () => {
            const name = input.value.trim();
            if (!name) { input.focus(); return; }
            save.disabled = true;
            try { await onSave(name); done(); } catch (error) { PE.toast(error.message, { type: 'error' }); save.disabled = false; }
        };
        save.addEventListener('click', submit);
        cancel.addEventListener('click', done);
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') { e.preventDefault(); submit(); }
            if (e.key === 'Escape') done();
        });
        anchor.appendChild(row);
        input.focus();
        input.select();
    };

    const loadPresets = async () => {
        if (!presetsEl || !data.premium) {
            if (presetsEl) presetsEl.innerHTML = `<p class="pe-empty-inline">${PE.escape(t('Con Premium puoi salvare fino a 5 look e passare dall\'uno all\'altro.', 'With Premium you can save up to 5 looks and switch between them.'))}</p>`;
            return;
        }
        presetsEl.innerHTML = `<p class="pe-empty-inline"><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> ${PE.escape(t('Carico i preset…', 'Loading presets…'))}</p>`;
        try {
            const res = await fetch(`/api/manage_presets.php?action=list&target_user_id=${encodeURIComponent(data.targetUserId)}`, { credentials: 'same-origin' });
            const json = await res.json();
            if (!json.ok) throw new Error(json.message);
            presetsEl.innerHTML = json.presets.length ? '' : `<p class="pe-empty-inline">${PE.escape(t('Nessun preset salvato.', 'No saved presets.'))}</p>`;
            json.presets.forEach((preset) => {
                const swatches = [preset.accent || '#0f5bff', preset.secondary || '#8b5cf6'];
                const row = document.createElement('div');
                row.className = 'pe-preset';
                row.innerHTML = `
                    <span class="pe-preset-swatch" style="--a:${PE.escape(swatches[0])};--b:${PE.escape(swatches[1])}"></span>
                    <span class="pe-preset-text"><strong></strong><small></small></span>
                    <button type="button" class="pe-btn pe-btn-secondary pe-btn-sm" data-act="load">${PE.escape(t('Usa', 'Apply'))}</button>
                    <button type="button" class="pe-icon-btn pe-icon-btn-sm" data-act="more" aria-label="${PE.escape(t('Altre azioni', 'More actions'))}"><i class="fa-solid fa-ellipsis" aria-hidden="true"></i></button>`;
                row.querySelector('strong').textContent = preset.nome;
                const created = new Date(String(preset.created_at || '').replace(' ', 'T'));
                row.querySelector('small').textContent = Number.isNaN(created.getTime())
                    ? (preset.created_at || '')
                    : created.toLocaleString(data.lang === 'en' ? 'en-GB' : 'it-IT', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
                row.querySelector('[data-act="load"]').addEventListener('click', async () => {
                    const ok = await PE.confirm(
                        t('Sostituisce il profilo salvato e la pagina si ricarica.', 'It replaces your saved profile and the page reloads.')
                            + (preset.has_cosmetics || !window.PE.cosm ? '' : ' ' + t('È un preset di prima: i cosmetici restano quelli di adesso. Per aggiungerli, sovrascrivilo.', 'This is an older preset: your cosmetics stay as they are. To add them, overwrite it.')),
                        { title: t('Usare questo preset?', 'Apply this preset?'), confirmLabel: t('Usa il preset', 'Apply preset'), icon: 'fa-solid fa-wand-magic-sparkles' }
                    );
                    if (!ok) return;
                    try {
                        const json = await presetRequest('load', { preset_id: preset.id });
                        presetNote(json);
                        publishedSnapshot = snapshot();
                        leaving = true;
                        window.location.reload();
                    } catch (error) { PE.toast(error.message, { type: 'error' }); }
                });
                row.querySelector('[data-act="more"]').addEventListener('click', (event) => {
                    const menu = document.createElement('div');
                    menu.className = 'pe-menu';
                    [
                        ['update', 'fa-solid fa-floppy-disk', t('Sovrascrivi con l\'attuale', 'Overwrite with current')],
                        ['rename', 'fa-solid fa-pen', t('Rinomina', 'Rename')],
                        ['duplicate', 'fa-regular fa-copy', t('Duplica', 'Duplicate')],
                        ['delete', 'fa-regular fa-trash-can', t('Elimina', 'Delete')],
                    ].forEach(([act, icon, label]) => {
                        const b = document.createElement('button');
                        b.type = 'button';
                        b.className = 'pe-menu-item' + (act === 'delete' ? ' is-danger' : '');
                        b.innerHTML = `<i class="${icon}" aria-hidden="true"></i><span>${PE.escape(label)}</span>`;
                        b.addEventListener('click', async () => {
                            PE.closePopover();
                            try {
                                if (act === 'rename') {
                                    inlineName(row, preset.nome, async (name) => { await presetRequest('rename', { preset_id: preset.id, preset_name: name }); loadPresets(); });
                                    return;
                                }
                                if (act === 'delete' && !await PE.confirm(
                                    t('Il preset sparisce per sempre.', 'The preset is gone for good.'),
                                    { title: t('Eliminare il preset?', 'Delete this preset?'), confirmLabel: t('Elimina', 'Delete'), danger: true }
                                )) return;
                                if (act === 'update' && !await PE.confirm(
                                    t('Il preset salvato viene sostituito dal profilo di adesso.', 'The saved preset is replaced by your profile as it is now.'),
                                    { title: t('Sovrascrivere il preset?', 'Overwrite the preset?'), confirmLabel: t('Sovrascrivi', 'Overwrite'), icon: 'fa-solid fa-floppy-disk' }
                                )) return;
                                const json = await presetRequest(act, { preset_id: preset.id, preset_name: preset.nome }, { withForm: act === 'update' });
                                PE.toast(json.message || t('Fatto.', 'Done.'), { type: 'success' });
                                loadPresets();
                            } catch (error) { PE.toast(error.message, { type: 'error' }); }
                        });
                        menu.appendChild(b);
                    });
                    PE.openPopover(event.currentTarget, menu, { className: 'pe-popover-menu' });
                });
                presetsEl.appendChild(row);
            });
        } catch (error) {
            presetsEl.innerHTML = `<p class="pe-empty-inline is-error">${PE.escape(error.message || t('Preset non disponibili.', 'Presets unavailable.'))}</p>`;
        }
    };

    document.getElementById('peSavePreset')?.addEventListener('click', () => {
        if (!data.premium || !presetsEl) return;
        inlineName(presetsEl.parentElement.querySelector('.pe-presets-head'), '', async (name) => {
            const json = await presetRequest('save', { preset_name: name }, { withForm: true });
            PE.toast(json.message || t('Preset salvato.', 'Preset saved.'), { type: 'success' });
            loadPresets();
        });
    });

    // ── Link breve ──────────────────────────────────────────────────────────
    const aliasInput = document.getElementById('peAlias');
    const aliasStatus = document.getElementById('peAliasStatus');
    const aliasHelp = document.getElementById('peAliasHelp');
    if (aliasInput && aliasStatus && aliasHelp) {
        const defaultHelp = aliasHelp.textContent;
        let aliasTimer = null;
        aliasInput.addEventListener('input', () => {
            clearTimeout(aliasTimer);
            const value = aliasInput.value.trim();
            aliasHelp.classList.remove('is-ok', 'is-error');
            if (!value) { aliasStatus.innerHTML = ''; aliasHelp.textContent = defaultHelp; return; }
            if (!/^[a-zA-Z0-9_-]{3,30}$/.test(value)) {
                aliasStatus.innerHTML = '<i class="fa-solid fa-circle-xmark" aria-hidden="true"></i>';
                aliasHelp.textContent = t('Da 3 a 30 caratteri: lettere, numeri, - e _.', '3 to 30 characters: letters, numbers, - and _.');
                aliasHelp.classList.add('is-error');
                return;
            }
            aliasStatus.innerHTML = '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>';
            aliasTimer = setTimeout(async () => {
                try {
                    const res = await fetch(`/api/check_alias.php?alias=${encodeURIComponent(value)}&target_user_id=${encodeURIComponent(data.targetUserId)}`, { credentials: 'same-origin' });
                    const json = await res.json();
                    aliasStatus.innerHTML = json.available ? '<i class="fa-solid fa-circle-check" aria-hidden="true"></i>' : '<i class="fa-solid fa-circle-xmark" aria-hidden="true"></i>';
                    aliasHelp.textContent = json.available ? t('Disponibile!', 'Available!') : (json.message || t('Non disponibile.', 'Not available.'));
                    aliasHelp.classList.add(json.available ? 'is-ok' : 'is-error');
                } catch (_) {
                    aliasStatus.innerHTML = '';
                    aliasHelp.textContent = defaultHelp;
                }
            }, 400);
        });
    }

    // ── Copia ───────────────────────────────────────────────────────────────
    document.addEventListener('click', async (event) => {
        const btn = event.target.closest('[data-copy]');
        if (!btn) return;
        const source = document.querySelector(btn.dataset.copy);
        const textValue = `https://${source?.textContent?.trim() || ''}`;
        try { await navigator.clipboard.writeText(textValue); PE.toast(t('Link copiato.', 'Link copied.'), { type: 'success' }); } catch (_) { /* niente */ }
    });

    // ── Primo accesso: cosa manca ───────────────────────────────────────────
    const checklistEl = document.getElementById('peChecklist');
    const updateChecklist = () => {
        if (!checklistEl || store.get('checklistDone') === '1') return;
        const steps = [
            { done: data.hasCustomAvatar || !!avatarInput?.files?.length, label: t('Metti una foto profilo', 'Add a profile photo'), go: 'grp-avatar' },
            { done: !!byName('bio')?.value.trim(), label: t('Scrivi una bio', 'Write a bio'), go: 'grp-identity' },
            { done: PE.items.count('socials') + PE.items.count('links') > 0, label: t('Aggiungi un social o un link', 'Add a social or a link'), go: 'grp-socials' },
            { done: data.hasCustomBackground || !!bannerInput?.files?.length, label: t('Scegli uno sfondo', 'Pick a background'), go: 'grp-background' },
        ];
        const done = steps.filter((s) => s.done).length;
        if (done === steps.length) {
            checklistEl.hidden = true;
            return;
        }
        checklistEl.hidden = false;
        checklistEl.innerHTML = `
            <div class="pe-checklist-head">
                <div><strong>${PE.escape(t('Completa il tuo profilo', 'Complete your profile'))}</strong><small>${done}/${steps.length}</small></div>
                <button type="button" class="pe-icon-btn pe-icon-btn-sm" aria-label="${PE.escape(t('Nascondi', 'Hide'))}" data-act="hide"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            </div>
            <div class="pe-checklist-bar"><span style="width:${(done / steps.length) * 100}%"></span></div>
            <ul>${steps.map((s) => `<li class="${s.done ? 'is-done' : ''}"><button type="button" data-goto="${s.go}"><i class="fa-solid ${s.done ? 'fa-circle-check' : 'fa-circle'}" aria-hidden="true"></i>${PE.escape(s.label)}</button></li>`).join('')}</ul>
            <p class="pe-help">${PE.escape(t('Le modifiche si vedono subito nell\'anteprima. Quando ti piace, premi Salva.', 'Changes show up right away in the preview. When you like it, press Publish.'))}</p>`;
        checklistEl.querySelector('[data-act="hide"]').addEventListener('click', () => {
            store.set('checklistDone', '1');
            checklistEl.hidden = true;
        });
    };

    // ── Banner del piano ────────────────────────────────────────────────────
    const planBanner = document.getElementById('pePlanBanner');
    if (planBanner && store.get('planBannerHidden') !== '1') planBanner.hidden = false;
    planBanner?.querySelector('[data-dismiss-banner]')?.addEventListener('click', () => {
        planBanner.hidden = true;
        store.set('planBannerHidden', '1');
    });

    PE.reveal = (el) => reveal(el); // R9: «Addosso» dell'area Cosmetici porta ai gruppi

    // ── Salva ────────────────────────────────────────────────────────────
    const publishBtn = document.getElementById('pePublish');
    let publishing = false;
    let leaving = false;

    const sendForm = (fd, onProgress) => new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', form.action, true);
        xhr.withCredentials = true;
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.upload.addEventListener('progress', (e) => { if (e.lengthComputable) onProgress(e.loaded / e.total); });
        xhr.addEventListener('load', () => {
            let json = null;
            try { json = JSON.parse(xhr.responseText || '{}'); } catch (_) {
                reject(new Error(t('Risposta del server non valida.', 'Unexpected server response.')));
                return;
            }
            if (xhr.status < 200 || xhr.status >= 300 || !json.ok) {
                const error = new Error(json.message || t('Salvataggio non riuscito.', 'Saving failed.'));
                error.code = json.code || null;
                reject(error);
                return;
            }
            resolve(json);
        });
        xhr.addEventListener('error', () => reject(new Error(t('Errore di rete.', 'Network error.'))));
        xhr.send(fd);
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (publishing) return;

        const username = byName('username');
        if (username && !/^(?!_)(?!.*_$)[a-zA-Z0-9_]{3,20}$/.test(username.value.trim())) {
            PE.toast(t('Username non valido: da 3 a 20 caratteri, lettere, numeri e trattino basso.', 'Invalid username: 3 to 20 characters, letters, numbers and underscore.'), { type: 'error' });
            reveal(document.getElementById('grp-identity'));
            return;
        }

        publishing = true;
        publishBtn.disabled = true;
        publishBtn.classList.add('is-busy');
        const label = publishBtn.querySelector('.pe-publish-label');
        const progress = publishBtn.querySelector('.pe-publish-progress');
        const setProgress = (ratio) => { progress.style.width = `${Math.round(ratio * 100)}%`; };

        try {
            if (PE.uploads.hasPending()) {
                label.textContent = t('Attendo i caricamenti…', 'Waiting for uploads…');
                await PE.uploads.waitForAll();
            }
            label.textContent = t('Salvo…', 'Saving…');

            let json;
            try {
                json = await sendForm(buildFormData({ withFiles: true }), setProgress);
            } catch (error) {
                if (error.code !== 'csrf') throw error;
                // Sessione rigenerata altrove: un nuovo token e un solo nuovo tentativo.
                const res = await fetch('/api/profile_csrf.php', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
                const fresh = await res.json().catch(() => null);
                if (!fresh?.csrf_token) throw error;
                $$('input[name="csrf_token"]').forEach((input) => { input.value = fresh.csrf_token; });
                json = await sendForm(buildFormData({ withFiles: true }), setProgress);
            }

            [avatarInput, bannerInput, musicInput].forEach((input) => { if (input) input.value = ''; });
            if (media.music) data.hasServerMusic = true;
            if (media.avatar) data.hasCustomAvatar = true;
            if (media.background) data.hasCustomBackground = true;
            media.avatar = media.background = media.music = null;
            publishedSnapshot = snapshot();
            if (json.profile_url) {
                data.profileUrl = json.profile_url;
                $$('a[href^="/u/"]').forEach((a) => { a.href = json.profile_url; });
                const link = document.getElementById('peProfileLink');
                if (link) link.textContent = `cripsum.com${json.profile_url}`;
            }
            renderStatus();
            reloadPreview({ saved: true });
            document.dispatchEvent(new CustomEvent('pe:saved', { detail: json })); // R9: il look salvato all'area «Cosmetici»
            PE.toast(t('Profilo salvato.', 'Profile saved.'), {
                type: 'success',
                timeout: 6000,
                action: { label: t('Vedi profilo', 'View profile'), run: () => window.open(data.profileUrl, '_blank', 'noopener') },
            });
        } catch (error) {
            PE.toast(error.message, { type: 'error', timeout: 7000 });
        } finally {
            publishing = false;
            publishBtn.disabled = false;
            publishBtn.classList.remove('is-busy');
            label.textContent = t('Salva', 'Save');
            setProgress(0);
        }
    });

    // ── Uscita con modifiche non salvate ─────────────────────────────────
    window.addEventListener('beforeunload', (event) => {
        if (leaving || publishing || !ready) return;
        if (snapshot() !== publishedSnapshot) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    document.addEventListener('click', async (event) => {
        const link = event.target.closest('[data-leave-editor]');
        if (!link) return;
        if (snapshot() === publishedSnapshot) { leaving = true; return; }
        // Il dialogo e' asincrono: il clic va fermato subito e, se si esce
        // davvero, il link si segue a mano.
        event.preventDefault();
        const ok = await PE.confirm(
            t('La bozza resta dove\'e\', ma il profilo non cambia finche\' non premi Salva.', 'The draft stays where it is, but your profile will not change until you press Save.'),
            { title: t('Uscire senza salvare?', 'Leave without saving?'), confirmLabel: t('Esci', 'Leave'), cancelLabel: t('Resta', 'Stay'), icon: 'fa-solid fa-door-open' }
        );
        if (!ok) return;
        leaving = true;
        if (link.target === '_blank') window.open(link.href, '_blank', 'noopener');
        else window.location.href = link.href;
    });

    // ── Avvio ───────────────────────────────────────────────────────────────
    // ── Anteprime degli effetti di pagina e cursore ─────────────────────────
    // Ogni riquadro fa girare l'effetto vero, ma solo mentre si vede: fuori
    // dallo schermo (o con l'area Effetti chiusa) il motore si ferma.
    const fxMounts = new Map();
    const fxArts = $$('.pe-fx-art');
    const mountFx = (art) => {
        if (fxMounts.has(art)) return;
        const page = art.dataset.pageFx;
        const effect = page || art.dataset.cursorFx;
        const engine = page ? window.CripsumPageEffects : window.CripsumCursorEffects;
        if (!effect || effect === 'none' || !engine) return;
        fxMounts.set(art, engine.mount(art, effect, { preview: true }));
    };
    const unmountFx = (art) => {
        fxMounts.get(art)?.destroy();
        fxMounts.delete(art);
    };
    if (fxArts.length && 'IntersectionObserver' in window) {
        const fxObserver = new IntersectionObserver((entries) => {
            entries.forEach((entry) => (entry.isIntersecting ? mountFx(entry.target) : unmountFx(entry.target)));
        }, { rootMargin: '80px' });
        fxArts.forEach((art) => fxObserver.observe(art));
        PE.watchFx = (art) => fxObserver.observe(art);
    }

    // ── Cursore personalizzato ──────────────────────────────────────────────
    // Due riquadri (normale e sopra i link): l'immagine in grande con la punta,
    // che si sposta cliccando o con le frecce. Sotto, l'area di prova con il
    // cursore vero (assets/js/profile-cursor.js, lo stesso del profilo). I
    // valori stanno in campi nascosti: bozza, anteprima e annulla li trattano
    // come tutti gli altri, e dopo un annulla basta ridisegnare (sync).
    PE.cursorEditor = (() => {
        const box = document.getElementById('peCursor');
        if (!box) return null;

        const STAGE = 104; // lato utile del riquadro, come nel CSS
        const clampPct = (n) => Math.min(100, Math.max(0, n));
        const parseHot = (value) => {
            const [x, y] = String(value || '').split(',').map(Number);
            return [Number.isFinite(x) ? clampPct(x) : 0, Number.isFinite(y) ? clampPct(y) : 0];
        };
        const formatHot = (x, y) => [x, y].map((n) => String(Math.round(clampPct(n) * 10) / 10)).join(',');

        const slots = $$('[data-cursor-slot]', box).map((el) => {
            const url = el.querySelector('[data-media-url] input');
            return {
                el,
                url,
                hot: el.querySelector('[data-cursor-hot-input]'),
                stage: el.querySelector('[data-cursor-stage]'),
                img: el.querySelector('.pe-cursor-figure img'),
                mark: el.querySelector('.pe-cursor-hot'),
                note: el.querySelector('[data-cursor-note]'),
                natural: null,
                pending: null,
                lastUrl: url.value.trim(),
            };
        });
        const [baseSlot, hoverSlot] = slots;
        const sizeInput = byName('profile_cursor_size');
        const test = document.getElementById('peCursorTest');
        const testText = test?.querySelector('[data-cursor-test-text]');
        let testCursor = null;
        let testKey = null;

        // Le immagini piccole si ingrandiscono, a pixel netti, per poter
        // scegliere la punta con precisione.
        const layout = (slot) => {
            if (!slot.natural) return;
            const [w, h] = slot.natural;
            const scale = Math.min(STAGE / Math.max(w, h), 8);
            slot.img.style.width = `${Math.max(1, Math.round(w * scale))}px`;
            slot.img.style.height = `${Math.max(1, Math.round(h * scale))}px`;
            slot.img.classList.toggle('is-pixelated', scale >= 2);
            placeMark(slot);
        };

        // Il segno sta al centro del pixel scelto.
        const placeMark = (slot) => {
            const [x, y] = parseHot(slot.hot.value);
            const center = (pct, size) => (size ? ((Math.min(size - 1, Math.round((pct / 100) * size)) + 0.5) / size) * 100 : pct);
            slot.mark.style.left = `${center(x, slot.natural?.[0])}%`;
            slot.mark.style.top = `${center(y, slot.natural?.[1])}%`;
        };

        const paint = (slot) => {
            const url = slot.url.value.trim();
            slot.el.classList.toggle('is-empty', !url);
            if (!url) {
                slot.img.removeAttribute('src');
                slot.img.dataset.src = '';
                slot.natural = null;
                slot.el.classList.remove('is-loading', 'is-broken');
            } else if (slot.img.dataset.src !== url) {
                slot.img.dataset.src = url;
                slot.natural = null;
                slot.el.classList.add('is-loading');
                slot.el.classList.remove('is-broken');
                slot.img.onload = () => {
                    if (slot.img.dataset.src !== url) return;
                    slot.natural = [slot.img.naturalWidth || 1, slot.img.naturalHeight || 1];
                    slot.el.classList.remove('is-loading');
                    layout(slot);
                };
                slot.img.onerror = () => {
                    if (slot.img.dataset.src !== url) return;
                    slot.el.classList.remove('is-loading');
                    slot.el.classList.add('is-broken');
                    notes();
                };
                slot.img.src = url;
            }
            placeMark(slot);
            const [x, y] = parseHot(slot.hot.value);
            $$('[data-cursor-hot]', slot.el).forEach((button) => {
                const [px, py] = parseHot(button.dataset.cursorHot);
                button.classList.toggle('is-active', !!url && px === x && py === y);
            });
        };

        const notes = () => {
            const hasBase = !!baseSlot?.url.value.trim();
            const text = (slot, empty) => {
                if (!slot?.note) return;
                if (slot.el.classList.contains('is-broken')) {
                    slot.note.textContent = t('Questa immagine non si carica: prova a ricaricarla.', 'This image does not load: try uploading it again.');
                } else {
                    slot.note.textContent = slot.url.value.trim() ? '' : empty;
                }
            };
            text(baseSlot, t('Vuoto: resta la freccia del sistema.', 'Empty: the system arrow stays.'));
            text(hoverSlot, hasBase
                ? t('Vuoto: sopra i link resta il cursore normale.', 'Empty: the default cursor stays over links too.')
                : t('Vuoto: sopra i link resta la manina del sistema.', 'Empty: the system hand stays over links.'));
        };

        const config = () => {
            const read = (slot) => {
                const url = slot?.url.value.trim();
                if (!url) return null;
                const [x, y] = parseHot(slot.hot.value);
                return { url, x, y };
            };
            return { size: Number(sizeInput?.value) || 32, base: read(baseSlot), hover: read(hoverSlot) };
        };

        const refreshTest = () => {
            if (!test || !window.CripsumCursor) return;
            const cfg = config();
            const ready = !!(cfg.base || cfg.hover);
            test.classList.toggle('is-empty', !ready);
            if (testText) testText.textContent = ready ? testText.dataset.ready : testText.dataset.empty;
            const key = JSON.stringify(cfg);
            if (key === testKey) return;
            testKey = key;
            if (testCursor) testCursor.update(ready ? cfg : null);
            else testCursor = window.CripsumCursor.mount(test, ready ? cfg : null);
        };

        const setHot = (slot, x, y) => {
            const value = formatHot(x, y);
            if (slot.hot.value === value) return;
            slot.hot.value = value;
            paint(slot);
            PE.emit(slot.hot);
        };

        // Il pixel sotto il mouse: la punta si aggancia ai pixel dell'immagine.
        const pick = (slot, event) => {
            if (!slot.natural) return;
            const rect = slot.img.getBoundingClientRect();
            if (!rect.width || !rect.height) return;
            const [w, h] = slot.natural;
            const px = Math.min(w - 1, Math.max(0, Math.floor(((event.clientX - rect.left) / rect.width) * w)));
            const py = Math.min(h - 1, Math.max(0, Math.floor(((event.clientY - rect.top) / rect.height) * h)));
            setHot(slot, (px / w) * 100, (py / h) * 100);
        };

        slots.forEach((slot) => {
            const upload = () => slot.el.querySelector('[data-act="upload"]')?.click();

            slot.stage.addEventListener('pointerdown', (event) => {
                if (event.button !== 0) return;
                if (!slot.url.value.trim()) {
                    upload();
                    return;
                }
                if (slot.url.disabled || !slot.natural) return;
                event.preventDefault();
                slot.stage.focus({ preventScroll: true });
                slot.stage.setPointerCapture?.(event.pointerId);
                slot.el.classList.add('is-picking');
                pick(slot, event);
                const move = (e) => pick(slot, e);
                const end = () => {
                    slot.el.classList.remove('is-picking');
                    slot.stage.removeEventListener('pointermove', move);
                    slot.stage.removeEventListener('pointerup', end);
                    slot.stage.removeEventListener('pointercancel', end);
                };
                slot.stage.addEventListener('pointermove', move);
                slot.stage.addEventListener('pointerup', end);
                slot.stage.addEventListener('pointercancel', end);
            });

            slot.stage.addEventListener('keydown', (event) => {
                if (!slot.url.value.trim()) {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        upload();
                    }
                    return;
                }
                const step = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[event.key];
                if (!step || !slot.natural || slot.url.disabled) return;
                event.preventDefault();
                const [w, h] = slot.natural;
                const [x, y] = parseHot(slot.hot.value);
                const jump = event.shiftKey ? 8 : 1;
                const px = Math.min(w - 1, Math.max(0, Math.round((x / 100) * w) + step[0] * jump));
                const py = Math.min(h - 1, Math.max(0, Math.round((y / 100) * h) + step[1] * jump));
                setHot(slot, (px / w) * 100, (py / h) * 100);
            });

            $$('[data-cursor-hot]', slot.el).forEach((button) => button.addEventListener('click', () => {
                if (!slot.url.value.trim()) return;
                const [x, y] = parseHot(button.dataset.cursorHot);
                setHot(slot, x, y);
            }));

            // Un .cur o un .ani porta la sua punta; un'immagine nuova qualsiasi
            // riparte dall'angolo in alto a sinistra, come una freccia. Arriva
            // prima dell'indirizzo, che poi fa scattare "input" qui sotto.
            slot.el.addEventListener('pe:uploaded', (event) => {
                slot.pending = event.detail?.hotspot || '0,0';
            });
            slot.url.addEventListener('input', () => {
                const url = slot.url.value.trim();
                if (url === slot.lastUrl) return;
                slot.lastUrl = url;
                slot.hot.value = url ? formatHot(...parseHot(slot.pending || '0,0')) : '0,0';
                slot.pending = null;
            });
        });

        sizeInput?.addEventListener('input', refreshTest);

        return {
            sync() {
                slots.forEach((slot) => {
                    slot.lastUrl = slot.url.value.trim();
                    paint(slot);
                });
                notes();
                refreshTest();
            },
        };
    })();

    // ── Anteprima della scheda del browser ──────────────────────────────────
    const tabPreviewTitle = document.getElementById('peTabPreviewTitle');
    let stopTabPreview = () => {};
    let tabPreviewKey = '';
    const updateTabPreview = () => {
        if (!tabPreviewTitle || !window.CripsumTabTitle) return;
        const options = {
            title: byName('profile_tab_title')?.value.trim() || tabPreviewTitle.dataset.defaultTitle || 'Cripsum™',
            animation: radioValue('profile_tab_animation') || 'static',
            speed: Number(byName('profile_tab_animation_speed')?.value || 1000),
            text: byName('profile_tab_animation_text')?.value || '',
        };
        const key = JSON.stringify(options);
        if (key === tabPreviewKey) return;
        tabPreviewKey = key;
        stopTabPreview();
        stopTabPreview = window.CripsumTabTitle.start(options, (frame) => { tabPreviewTitle.textContent = frame; });
    };
    form.addEventListener('input', (event) => {
        if (/^profile_tab_/.test(event.target?.name || '')) updateTabPreview();
    });
    form.addEventListener('change', (event) => {
        if (/^profile_tab_/.test(event.target?.name || '')) updateTabPreview();
    });

    const start = () => {
        // Riquadri degli effetti del nome: lettere e particelle vere.
        $$('.pe-name-art').forEach((art) => window.CripsumNameEffects?.apply(art, art.dataset.nameEffect, { text: 'Aa' }));
        PE.initComponents();
        PE.initItems();
        syncDerived();
        PE.updateShowIf();

        publishedSnapshot = snapshot();
        pushHistory();
        renderStatus();
        updateChecklist();
        loadPresets();
        updateTabPreview();

        const initialView = (location.hash || '').replace('#', '') || (() => { try { return sessionStorage.getItem(storageKey('view')); } catch (_) { return null; } })();
        if (initialView) showView(initialView);

        try {
            const note = sessionStorage.getItem('pe-preset-note');
            sessionStorage.removeItem('pe-preset-note');
            if (note) PE.toast(note, { type: 'error', timeout: 9000 });
        } catch (_) { /* memoria del browser chiusa */ }
        if (data.flash?.success) PE.toast(data.flash.success, { type: 'success' });
        if (data.flash?.error) PE.toast(data.flash.error, { type: 'error' });

        ready = true;
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
