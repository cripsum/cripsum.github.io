/**
 * Editor del profilo — il compositore di un blocco libero.
 *
 * Un blocco e' `{style, pieces}` (includes/profile_blocks.php). Qui la riga
 * dell'elenco tiene solo il JSON; il compositore si apre sopra il pannello,
 * lavora su una copia in memoria e a ogni modifica la riscrive nella riga, cosi'
 * bozza, annulla e salvataggio funzionano come per tutto il resto.
 *
 * Ogni gruppo di campi e' un `.be-obj` legato a un oggetto del design
 * (`el.beObj`); il nome del campo sta in `data-field`. Un valore uguale a quello
 * di partenza (`data-default`) non si salva.
 */
(function () {
    'use strict';

    const PE = window.PE;
    const { t, $, $$, escape, data } = PE;
    const rules = data.blocks || { pieces: {}, premiumImage: [], premiumStyle: [], maxPieces: 60, textMax: 8000, htmlMax: 30000, avatar: '' };
    const root = document.getElementById('peBlockEditor');
    const panel = document.getElementById('pePanel');

    // Le funzioni dei campi arrivano da items.js, che si carica dopo questo file.
    const F = new Proxy({}, { get: (_, name) => PE.fields[name] });
    const clone = (value) => JSON.parse(JSON.stringify(value));
    const locked = (type) => rules.pieces[type] === 'premium' && !data.premium;
    const imageLocked = (name) => rules.premiumImage.includes(name);
    const styleLocked = (name) => rules.premiumStyle.includes(name);

    // ── Campi ───────────────────────────────────────────────────────────────
    const opt = (value, label, icon = '') => ({ value, label, icon });
    const ALIGN = () => [opt('left', '', 'fa-solid fa-align-left'), opt('center', '', 'fa-solid fa-align-center'), opt('right', '', 'fa-solid fa-align-right')];

    /** Un cursore: `auto` aggiunge in fondo a sinistra il valore «Auto» (-1). */
    const range = (label, name, value, { min = 0, max = 100, step = 1, def = min, format = 'px', auto = false, premium = false, showIf = '', zero = '' } = {}) => {
        const off = premium && !data.premium;
        const start = auto ? -1 : min;
        const base = auto ? -1 : def;
        return `<div class="pe-field pe-field--slider${off ? ' is-locked' : ''}"${off ? ' data-premium-lock="1"' : ''}${showIf ? ` data-show-if="${escape(showIf)}"` : ''}>
            <div class="pe-field-label"><span class="pe-field-title">${escape(label)}</span>${premium ? '<span class="pe-chip-premium"><i class="fa-solid fa-crown" aria-hidden="true"></i><span>Premium</span></span>' : ''}<output class="pe-value"></output></div>
            <input class="pe-range" type="range" data-field="${name}" data-default="${base}" min="${start}" max="${max}" step="${auto ? 1 : step}" value="${escape(value ?? base)}" data-format="${auto ? 'auto' : format}"${zero ? ` data-zero-label="${escape(zero)}"` : ''} aria-label="${escape(label)}"${off ? ' disabled' : ''}>
        </div>`;
    };

    /** Una scelta con il disegno di ogni voce. */
    const tiles = (name, value, options, art, { cols = 5, premium = false } = {}) => {
        const group = PE.uid('pe-local');
        const off = premium && !data.premium ? ' disabled' : '';
        return `<div class="pe-tiles be-tiles" role="radiogroup" style="--be-cols:${cols}">${options.map(([key, label]) => `
            <label class="pe-choice"><input type="radio" name="${group}" data-field="${name}" value="${key}"${(value || '') === key ? ' checked' : ''}${off}>
                <span class="pe-choice-body">${art(key)}<span class="pe-choice-label">${escape(label)}</span></span></label>`).join('')}</div>`;
    };

    const choice = (name, value, options, extra = {}) => F.seg(name, value || '', options, extra);
    const flag = (name, value, label, extra = {}) => F.toggle(name, !!value, label, extra);
    const lines = (name, value, { max, rows = 3, placeholder = '' }) => `
        <textarea class="pe-input pe-textarea" data-field="${name}" rows="${rows}" maxlength="${max}" placeholder="${escape(placeholder)}">${escape(value || '')}</textarea>`;

    // Il colore che si vede quando non se ne sceglie uno.
    const formColor = (name) => PE.hex(document.querySelector(`input[name="${name}"]`)?.value);
    const accent = () => formColor('accent_color') || '#f5f5f7';
    const ink = () => formColor('profile_text_color') || (document.querySelector('input[name="profile_theme"]:checked')?.value === 'light' ? '#111827' : '#f7f8ff');

    const more = (content, label = t('Altro', 'More')) => `
        <details class="pe-subsettings"><summary><i class="fa-solid fa-sliders" aria-hidden="true"></i>${escape(label)}</summary>${content}</details>`;

    const font = (name, value, { premium = false } = {}) => {
        const groups = (data.catalog || {}).font_groups || {};
        const options = ((data.catalog || {}).fonts || []).map((f) => `<option value="${escape(f.value)}"${f.value === value ? ' selected' : ''}${f.premium ? ' data-premium="1"' : ''}${f.premium && !data.premium ? ' data-locked="1"' : ''} data-group="${escape(groups[f.group] || f.group || '')}">${escape(f.label)}</option>`).join('');
        return `<select class="pe-select" data-field="${name}" data-font-preview data-searchable${premium && !data.premium ? ' disabled' : ''}><option value=""${value ? '' : ' selected'}>${escape(t('Quello del profilo', 'Same as the profile'))}</option>${options}</select>`;
    };

    const frameField = (value, src, showIf) => F.field(t('Inquadratura', 'Framing'), `
        <div data-focus-field data-focus-src='[data-field="${src}"]'><input type="hidden" data-field="focus" value="${escape(value || '')}"></div>`, { showIf });

    /** Testo con la barra: scrive i codici del Markdown al posto dell'utente. */
    const BAR = [
        ['bold', 'fa-bold', t('Grassetto', 'Bold')], ['italic', 'fa-italic', t('Corsivo', 'Italic')], ['mark', 'fa-highlighter', t('Evidenziato', 'Highlight')],
        ['color', 'fa-palette', t('Colore', 'Color')], ['size', 'fa-text-height', t('Grandezza', 'Size')], ['spoiler', 'fa-eye-slash', 'Spoiler'],
        ['link', 'fa-link', t('Link', 'Link')], ['list', 'fa-list-ul', t('Elenco', 'List')], ['checks', 'fa-square-check', t('Caselle', 'Checklist')],
        ['center', 'fa-align-center', t('Centrato', 'Centered')], ['icon', 'fa-icons', t('Icona', 'Icon')], ['guide', 'fa-circle-question', t('Tutti i codici', 'All codes')],
    ];
    const rich = (name, value, { rows = 6, max = rules.textMax } = {}) => `
        <div class="pe-field be-rich">
            <div class="be-bar" role="toolbar" aria-label="${escape(t('Formattazione', 'Formatting'))}">${BAR.map(([act, icon, label]) => `<button type="button" data-md="${act}" title="${escape(label)}" aria-label="${escape(label)}"><i class="fa-solid ${icon}" aria-hidden="true"></i></button>`).join('')}</div>
            <textarea class="pe-input pe-textarea" data-field="${name}" rows="${rows}" maxlength="${max}" data-counter placeholder="${escape(t('Scrivi qui…', 'Write here…'))}">${escape(value || '')}</textarea>
            <span class="pe-counter"></span>
        </div>`;

    // ── Immagini ────────────────────────────────────────────────────────────
    const SHAPES = [['', t('Arrotondata', 'Rounded')], ['square', t('Quadrata', 'Square')], ['circle', t('Cerchio', 'Circle')], ['arch', t('Arco', 'Arch')], ['hexagon', t('Esagono', 'Hexagon')], ['octagon', t('Ottagono', 'Octagon')], ['cut', t('Tagliata', 'Cut')], ['drop', t('Goccia', 'Blob')], ['leaf', t('Foglia', 'Leaf')], ['ticket', t('Biglietto', 'Ticket')]];
    const FRAMES = [['', t('Nessuna', 'None')], ['line', t('Linea', 'Line')], ['thick', t('Spessa', 'Thick')], ['double', t('Doppia', 'Double')], ['polaroid', 'Polaroid']];
    const EFFECTS = [['', t('Normale', 'Normal')], ['bw', t('B/N', 'B&W')], ['sepia', t('Seppia', 'Sepia')], ['duo', t('Due colori', 'Duotone')], ['dots', t('Retino', 'Halftone')], ['blur', t('Sfocata', 'Blurred')]];
    const IMAGE_TYPES = 'image/jpeg,image/png,image/webp,image/gif';
    const VIDEO_TYPES = 'video/mp4,video/webm';

    const thumb = (classes, inner = '') => `<span class="be-art pb-media ${classes}" aria-hidden="true"><span class="pb-frame"><span class="pb-shape">${inner}</span></span></span>`;

    const radiusField = (p, showIf = '') => {
        if (Array.isArray(p.radius)) {
            const names = [t('In alto a sinistra', 'Top left'), t('In alto a destra', 'Top right'), t('In basso a destra', 'Bottom right'), t('In basso a sinistra', 'Bottom left')];
            return F.field(t('Arrotondamento', 'Rounding'), `
                <div class="be-corners">${[0, 1, 3, 2].map((i) => `<label><i aria-hidden="true" data-corner-art="${i}"></i><input type="number" class="pe-input" data-corner="${i}" min="0" max="120" value="${escape(p.radius[i])}" aria-label="${escape(names[i])}"></label>`).join('')}</div>
                <button type="button" class="pe-link" data-act="corners-same">${escape(t('Tutti uguali', 'All the same'))}</button>`, { showIf });
        }
        return `<div${showIf ? ` data-show-if="${escape(showIf)}"` : ''}>${range(t('Arrotondamento', 'Rounding'), 'radius', p.radius, { max: 120, auto: true })}
            <button type="button" class="pe-link" data-act="corners">${escape(t('Angoli diversi', 'Different corners'))}</button></div>`;
    };

    const ratioOptions = (p, values) => {
        const list = values.map((v) => opt(v === 'auto' ? '' : v, v === 'auto' ? t('Originale', 'Original') : v.replace('/', ':')));
        // Le misure di un blocco di prima restano finche' non se ne sceglie una.
        if (String(p.ratio || '').startsWith('old-')) list.unshift(opt(p.ratio, t('Com\'era', 'As it was')));
        return list;
    };

    const imageOptions = (p) => {
        const photo = p.url || rules.avatar;
        return `
            ${F.field(t('Immagine', 'Image'), F.media('url', p.url, { purpose: 'block', accept: IMAGE_TYPES }))}
            ${F.field(t('Forma', 'Shape'), tiles('shape', p.shape, SHAPES, (k) => thumb('pb-s-' + (k || 'round'))))}
            ${radiusField(p, 'shape=')}
            ${F.field(t('Cornice', 'Frame'), tiles('frame', p.frame, FRAMES, (k) => (k === 'polaroid' ? '<span class="be-art be-art-polaroid" aria-hidden="true"></span>' : thumb('pb-s-round' + (k ? ' pb-f-' + k : ''))), { premium: true }), { premium: true })}
            ${F.field(t('Colore della cornice', 'Frame color'), F.color('frame_color', p.frame_color, { premium: true, auto: p.frame === 'line' ? ink() : (p.frame === 'polaroid' ? '#fbf9f4' : accent()) }), { showIf: 'frame!=' })}
            ${F.field(t('Effetto', 'Effect'), tiles('effect', p.effect, EFFECTS, (k) => thumb('pb-s-round' + (k ? ' pb-e-' + k : ''), `<img src="${escape(photo)}" alt="">`), { cols: 6, premium: true }), { premium: true })}
            <div data-show-if="effect!=">${flag('hover', p.hover, t('Torna normale passandoci sopra', 'Back to normal on hover'), { premium: true })}</div>
            ${F.field(t('Proporzioni', 'Proportions'), choice('ratio', p.ratio, ratioOptions(p, ['auto', '1/1', '4/3', '3/4', '16/9', '9/16', '21/9'])), { showIf: 'shape!=circle' })}
            ${frameField(p.focus, 'url', 'url!=')}
            ${F.field(t('Posizione', 'Position'), choice('side', p.side, [opt('', t('Da sola', 'On its own')), opt('left', t('A sinistra', 'On the left')), opt('right', t('A destra', 'On the right'))]))}
            ${p.side
                ? range(t('Larghezza', 'Width'), 'width', p.width, { min: 15, max: 80, def: 40, format: '%' })
                : range(t('Larghezza', 'Width'), 'width', p.width, { min: 15, max: 100, def: 100, format: '%' })
                    + F.field(t('Allineamento', 'Alignment'), choice('align', p.align, [opt('left', '', 'fa-solid fa-align-left'), opt('', '', 'fa-solid fa-align-center'), opt('right', '', 'fa-solid fa-align-right')]), { showIf: 'width!=100' })}
            ${range(t('Inclinazione', 'Tilt'), 'tilt', p.tilt, { min: -8, max: 8, def: 0, format: 'deg', premium: true })}
            ${F.field(t('Didascalia', 'Caption'), F.text('caption', p.caption, { max: 160 }))}
            ${more(`
                ${flag('shadow', p.shadow, t('Ombra', 'Shadow'), { premium: true })}
                ${F.field(t('Link', 'Link'), F.text('link', p.link, { type: 'url', max: 1000, placeholder: 'https://…' }))}
                ${F.field(t('Descrizione per chi non vede', 'Description for screen readers'), F.text('alt', p.alt, { max: 160 }))}`)}`;
    };

    // ── Righe dentro un pezzo: foto, dati, pulsanti ─────────────────────────
    const grip = (label = t('Trascina, o usa le frecce', 'Drag, or use the arrow keys')) => `<button type="button" class="pe-drag" title="${escape(label)}" aria-label="${escape(label)}"><i class="fa-solid fa-grip-vertical" aria-hidden="true"></i></button>`;
    const cross = () => `<button type="button" class="pe-icon-btn pe-icon-btn-sm" data-act="sub-remove" aria-label="${escape(t('Togli', 'Remove'))}"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>`;

    const SUBS = {
        gallery: {
            key: 'images', max: 9,
            row: (o) => `<div class="be-sub-line">${grip()}<img class="be-shot" src="${escape(o.url)}" alt=""><input type="hidden" data-field="url" value="${escape(o.url)}">
                ${F.text('alt', o.alt, { max: 160, placeholder: t('Descrizione', 'Description') })}
                <button type="button" class="pe-icon-btn pe-icon-btn-sm" data-act="sub-focus" title="${escape(t('Inquadratura', 'Framing'))}" aria-label="${escape(t('Inquadratura', 'Framing'))}"><i class="fa-solid fa-crosshairs" aria-hidden="true"></i></button>${cross()}</div>
                <div data-focus-field data-focus-src='[data-field="url"]' hidden><input type="hidden" data-field="focus" value="${escape(o.focus || '')}"></div>`,
            add: `<div class="pe-row-2">
                <button type="button" class="pe-add" data-act="photos"><i class="fa-solid fa-upload" aria-hidden="true"></i><span>${escape(t('Carica foto', 'Upload photos'))}</span></button>
                <button type="button" class="pe-add" data-act="photo-url"><i class="fa-solid fa-link" aria-hidden="true"></i><span>${escape(t('Da un link', 'From a link'))}</span></button></div>
                <div class="be-url" hidden><input type="url" class="pe-input" data-photo-url placeholder="https://…" aria-label="${escape(t('Indirizzo della foto', 'Photo address'))}"><button type="button" class="pe-btn pe-btn-primary pe-btn-sm" data-act="photo-url-use">${escape(t('Usa', 'Use'))}</button></div>`,
        },
        facts: {
            key: 'rows', max: 20, create: () => ({}),
            row: (o) => `<div class="be-sub-line">${grip()}${F.icon('icon', o.icon, 'fa-solid fa-icons')}
                ${F.text('k', o.k, { max: 40, placeholder: t('Età', 'Age') })}${F.text('v', o.v, { max: 160, placeholder: '21' })}${cross()}</div>`,
            add: `<button type="button" class="pe-add" data-act="sub-add"><i class="fa-solid fa-plus" aria-hidden="true"></i><span>${escape(t('Aggiungi una riga', 'Add a row'))}</span></button>`,
        },
        buttons: {
            key: 'items', max: 8, create: () => ({}),
            row: (o) => `<div class="be-sub-line">${grip()}${F.icon('icon', o.icon, 'fa-solid fa-icons')}${F.text('label', o.label, { max: 40, placeholder: t('Testo del pulsante', 'Button text') })}${cross()}</div>
                ${F.text('url', o.url, { type: 'url', max: 1000, placeholder: 'https://…' })}
                <div class="be-sub-line is-loose">${choice('style', o.style, [opt('', t('Pieno', 'Filled')), opt('line', t('Bordo', 'Outline'))])}${F.color('color', o.color, { auto: accent() })}</div>`,
            add: `<button type="button" class="pe-add" data-act="sub-add"><i class="fa-solid fa-plus" aria-hidden="true"></i><span>${escape(t('Aggiungi un pulsante', 'Add a button'))}</span></button>`,
        },
    };

    // ── I pezzi ─────────────────────────────────────────────────────────────
    const words = (text) => String(text || '').replace(/\{[^}]*\}|[*_~=|#>`[\]]|:::.*|\(https?:[^)]*\)/g, ' ').replace(/\s+/g, ' ').trim();
    const emoji = (value) => (value && !value.includes('fa-') && !value.includes('/') ? value : '');

    const PIECES = {
        text: {
            icon: 'fa-align-left', label: t('Testo', 'Text'), create: () => ({}),
            hint: (p) => words(p.md), missing: (p) => !p.md && t('Manca il testo', 'No text yet'),
            options: (p) => rich('md', p.md) + F.row2(
                F.field(t('Allineamento', 'Alignment'), choice('align', p.align || design.style.align || 'left', ALIGN()), { full: false }),
                F.field(t('Colore', 'Color'), F.color('color', p.color, { auto: ink() }), { full: false })
            ) + range(t('Grandezza', 'Size'), 'size', p.size, { min: 11, max: 28, def: 15 }),
        },
        title: {
            icon: 'fa-heading', label: t('Titolo', 'Title'), create: () => ({}),
            hint: (p) => p.text || p.tag, missing: (p) => !p.text && !p.tag && t('Manca il testo', 'No text yet'),
            options: (p) => `
                ${F.field(t('Testo', 'Text'), F.text('text', p.text, { max: 120 }))}
                ${range(t('Grandezza', 'Size'), 'size', p.size, { min: 14, max: 96, def: 28 })}
                ${F.field('Font', font('font', p.font))}
                ${F.row2(F.field(t('Allineamento', 'Alignment'), choice('align', p.align || design.style.align || 'left', ALIGN()), { full: false }), F.field(t('Colore', 'Color'), F.color('color', p.color, { auto: ink() }), { full: false }))}
                ${flag('caps', p.caps, t('Tutto maiuscolo', 'All caps'))}
                ${more(`${F.field(t('Etichetta accanto', 'Label next to it'), F.text('tag', p.tag, { max: 50, placeholder: t('Es. NUOVO', 'E.g. NEW') }))}
                    ${F.row2(F.field(t('Sfondo', 'Background'), F.color('tag_bg', p.tag_bg, { auto: accent() }), { full: false }), F.field(t('Testo', 'Text'), F.color('tag_color', p.tag_color, { auto: ink() }), { full: false }))}`)}`,
        },
        image: {
            icon: 'fa-image', label: t('Immagine', 'Image'), create: () => ({}),
            hint: (p) => p.caption || p.alt, missing: (p) => !p.url && t('Manca l\'immagine', 'No image yet'), image: (p) => p.url,
            options: imageOptions,
        },
        gallery: {
            icon: 'fa-images', label: t('Galleria', 'Gallery'), create: () => ({ images: [] }),
            hint: (p) => t(`${p.images.length} foto`, `${p.images.length} photos`), missing: (p) => !p.images.length && t('Mancano le foto', 'No photos yet'), image: (p) => p.images[0]?.url,
            options: (p) => `
                <div data-sub="gallery"></div>
                ${F.field(t('Disposizione', 'Arrangement'), choice('layout', p.layout, [opt('', t('Griglia', 'Grid')), opt('mosaic', t('Mosaico', 'Mosaic')), opt('lead', t('Una grande', 'One large'))]))}
                ${range(t('Colonne', 'Columns'), 'cols', p.cols, { min: 2, max: 4, def: 3, format: '' })}
                ${F.field(t('Proporzioni', 'Proportions'), choice('ratio', p.ratio, [opt('', '1:1'), opt('4/3', '4:3'), opt('3/4', '3:4'), opt('16/9', '16:9')]), { showIf: 'layout!=mosaic' })}
                ${range(t('Distanza', 'Spacing'), 'gap', p.gap, { max: 30, def: 10 })}
                ${radiusField(p)}`,
        },
        video: {
            icon: 'fa-video', label: 'Video', create: () => ({}),
            hint: (p) => p.caption, missing: (p) => !p.url && t('Manca il video', 'No video yet'),
            options: (p) => `
                ${F.field('Video', F.media('url', p.url, { purpose: 'block', accept: VIDEO_TYPES, kind: 'video' }), { help: escape(t('MP4 o WEBM, fino a 50 MB. YouTube va negli Embed.', 'MP4 or WEBM, up to 50 MB. YouTube goes in Embeds.')) })}
                ${flag('loop', p.loop, t('Muto e ripetuto, come una GIF', 'Muted and looping, like a GIF'))}
                ${F.field(t('Proporzioni', 'Proportions'), choice('ratio', p.ratio, ratioOptions(p, ['auto', '1/1', '4/3', '16/9', '9/16'])))}
                ${range(t('Larghezza', 'Width'), 'width', p.width, { min: 25, max: 100, def: 100, format: '%' })}
                ${F.field(t('Allineamento', 'Alignment'), choice('align', p.align, [opt('left', '', 'fa-solid fa-align-left'), opt('', '', 'fa-solid fa-align-center'), opt('right', '', 'fa-solid fa-align-right')]), { showIf: 'width!=100' })}
                ${radiusField(p)}
                ${F.field(t('Didascalia', 'Caption'), F.text('caption', p.caption, { max: 160 }))}`,
        },
        columns: {
            icon: 'fa-table-columns', label: t('Colonne', 'Columns'), create: () => ({ cols: [[], []] }),
            hint: (p) => t(`${p.cols.length} colonne`, `${p.cols.length} columns`), missing: (p) => !p.cols.some((c) => c.length) && t('Sono vuote', 'They are empty'),
            options: (p) => `
                ${F.field(t('Quante', 'How many'), F.seg('count', p.cols.length, [opt(2, '2'), opt(3, '3')], { local: true }))}
                ${range(t('Distanza', 'Spacing'), 'gap', p.gap, { max: 60, def: 24 })}
                ${F.field(t('In altezza', 'Vertical position'), choice('valign', p.valign, [opt('', t('In alto', 'Top')), opt('center', t('Al centro', 'Middle')), opt('end', t('In basso', 'Bottom'))]))}
                ${p.cols.map((_, i) => `<div class="be-col"><h5>${escape(t(`Colonna ${i + 1}`, `Column ${i + 1}`))}</h5><div data-column="${i}"></div></div>`).join('')}`,
        },
        quote: {
            icon: 'fa-quote-left', label: t('Citazione', 'Quote'), create: () => ({}),
            hint: (p) => words(p.text), missing: (p) => !p.text && t('Manca il testo', 'No text yet'),
            options: (p) => `
                ${F.field(t('Testo', 'Text'), lines('text', p.text, { max: 1000, rows: 4 }))}
                ${F.field(t('Autore', 'Author'), F.text('author', p.author, { max: 80 }))}
                ${F.field(t('Stile', 'Style'), choice('style', p.style, [opt('', t('Linea', 'Line')), opt('big', t('Grande', 'Large')), opt('marks', t('Virgolette', 'Quote marks')), opt('box', t('Riquadro', 'Box'))]))}`,
        },
        divider: {
            icon: 'fa-grip-lines', label: t('Divisore', 'Divider'), create: () => ({}), hint: () => '',
            options: (p) => `
                ${F.field(t('Stile', 'Style'), choice('style', p.style, [opt('', t('Linea', 'Line')), opt('dots', t('Punti', 'Dots')), opt('dash', t('Tratti', 'Dashes')), opt('wave', t('Onda', 'Wave')), opt('symbol', t('Simbolo', 'Symbol'))]))}
                <div class="pe-row-2" data-show-if="style=symbol">
                    ${F.field(t('Icona', 'Icon'), F.icon('symbol', emoji(p.symbol) ? '' : p.symbol, 'fa-solid fa-star'), { full: false })}
                    ${F.field(t('Oppure un\'emoji', 'Or an emoji'), `<input class="pe-input" type="text" data-emoji="symbol" value="${escape(emoji(p.symbol))}" maxlength="8" placeholder="🌙" autocomplete="off">`, { full: false })}
                </div>
                ${F.field(t('Colore', 'Color'), F.color('color', p.color, { auto: p.style === 'symbol' ? accent() : '#6c7489' }))}
                ${range(t('Larghezza', 'Width'), 'width', p.width, { min: 10, max: 100, def: 100, format: '%' })}
                ${range(t('Spazio sopra e sotto', 'Space above and below'), 'space', p.space, { max: 60, def: 8 })}`,
        },
        level: {
            icon: 'fa-bars-progress', label: t('Barra', 'Bar'), create: () => ({ value: 50 }),
            hint: (p) => [p.label, p.note || `${p.value || 0}%`].filter(Boolean).join(' · '), missing: (p) => !p.label && t('Manca il nome', 'No name yet'),
            options: (p) => `
                ${F.field(t('Nome', 'Name'), F.text('label', p.label, { max: 60, placeholder: t('Es. Livello d\'ansia', 'E.g. Anxiety level') }))}
                ${range(t('Quanto', 'How much'), 'value', p.value, { max: 100, def: 0, format: '%' })}
                ${F.row2(F.field(t('Testo al posto di %', 'Text instead of %'), F.text('note', p.note, { max: 20, placeholder: t('Es. Lv. 90', 'E.g. Lv. 90') }), { full: false }), F.field(t('Colore', 'Color'), F.color('color', p.color, { auto: accent() }), { full: false }))}`,
        },
        facts: {
            icon: 'fa-table-list', label: t('Scheda dati', 'Facts'), create: () => ({ rows: [{}] }),
            hint: (p) => p.rows.map((r) => r.k).filter(Boolean).join(', '), missing: (p) => !p.rows.some((r) => r.k || r.v) && t('Mancano i dati', 'No facts yet'),
            options: (p) => `<div data-sub="facts"></div>${flag('split', p.split, t('Su due colonne', 'In two columns'))}`,
        },
        buttons: {
            icon: 'fa-hand-pointer', label: t('Pulsanti', 'Buttons'), create: () => ({ items: [{}] }),
            hint: (p) => p.items.map((i) => i.label).filter(Boolean).join(', '), missing: (p) => !p.items.some((i) => i.label && i.url) && t('Servono testo e link', 'Text and link needed'),
            options: (p) => `<div data-sub="buttons"></div>${F.field(t('Posizione', 'Position'), choice('align', p.align || 'left', [...ALIGN(), opt('full', t('Tutta la riga', 'Full width'))]))}`,
        },
        fold: {
            icon: 'fa-chevron-down', label: t('A scomparsa', 'Collapsible'), create: () => ({}),
            hint: (p) => p.title || words(p.md), missing: (p) => !p.md && t('Manca il testo', 'No text yet'),
            options: (p) => `${F.field(t('Titolo', 'Title'), F.text('title', p.title, { max: 80, placeholder: t('Mostra', 'Show') }))}${rich('md', p.md)}${flag('open', p.open, t('Aperto all\'inizio', 'Open at first'))}`,
        },
        countdown: {
            icon: 'fa-hourglass-half', label: t('Conto', 'Countdown'), create: () => ({}),
            hint: (p) => p.label || (p.date || '').replace('T', ' '), missing: (p) => !p.date && t('Manca la data', 'No date yet'),
            options: (p) => `
                ${F.field(t('Fino a', 'Until'), `<input class="pe-input" type="datetime-local" data-field="date" value="${escape(p.date || '')}" min="2000-01-01T00:00" max="2100-12-31T23:59">`)}
                ${F.field(t('Scritta sopra', 'Text above'), F.text('label', p.label, { max: 80, placeholder: t('Es. Al mio compleanno', 'E.g. Until my birthday') }))}
                ${F.field(t('Quando arriva', 'When it is over'), F.text('done', p.done, { max: 80, placeholder: t('Es. È oggi!', 'E.g. It is today!') }))}
                ${F.field(t('Si ripete', 'Repeats'), choice('repeat', p.repeat, [opt('', t('No', 'No')), opt('week', t('Ogni settimana', 'Weekly')), opt('month', t('Ogni mese', 'Monthly')), opt('year', t('Ogni anno', 'Yearly'))]))}`,
        },
        html: {
            icon: 'fa-code', label: 'HTML', create: () => ({}),
            hint: (p) => words(String(p.code || '').replace(/<style[\s\S]*?<\/style>|<[^>]*>/gi, ' ')), missing: (p) => !p.code && t('Manca il codice', 'No code yet'),
            options: (p) => `<div class="pe-field"><textarea class="pe-input pe-textarea be-code" data-field="code" rows="14" maxlength="${rules.htmlMax}" data-counter spellcheck="false" placeholder="&lt;style&gt;…&lt;/style&gt;&#10;&lt;div&gt;…&lt;/div&gt;">${escape(p.code || '')}</textarea><span class="pe-counter"></span>
                <p class="pe-help">${escape(t('HTML e CSS liberi. JavaScript non funziona. I colori del profilo sono in var(--accent) e var(--text).', 'HTML and CSS are free. JavaScript does not run. Your profile colors are var(--accent) and var(--text).'))}</p></div>`,
        },
    };

    // ── Modelli pronti ──────────────────────────────────────────────────────
    const g = 'class="g"';
    const a = 'class="a"';
    const photo = (extra) => ({ t: 'image', url: rules.avatar, ...extra });
    const TEMPLATES = [
        { label: t('Chi sono', 'About me'), art: `<path d="M14 62V34a17 17 0 0 1 34 0v28z" ${g}/><rect x="58" y="22" width="44" height="8" rx="2" ${a}/><path d="M58 37h50v4H58zM58 45h42v4H58zM58 56h50v4H58z" ${g}/>`,
            make: () => ({ pieces: [photo({ side: 'left', width: 34, shape: 'arch', ratio: '3/4' }), { t: 'title', text: t('Ciao, entra pure', 'Hi, come on in'), size: 30 }, { t: 'text', md: t('Due righe su di te: ==cosa fai== e cosa ti piace.\n\nIl mio segreto è ||scrivilo qui||.', 'A few lines about you: ==what you do== and what you like.\n\nMy secret is ||write it here||.') }] }) },
        { label: t('Citazione', 'Quote'), art: `<rect width="120" height="80" ${g}/><path d="M22 30h76v7H22zM34 43h52v7H34z" class="w"/><path d="M48 58h24v4H48z" ${a}/>`,
            make: () => ({ style: data.premium ? { bg: 'image', image: rules.avatar, dim: 50, min: 240, align: 'center' } : { bg: 'soft', align: 'center' }, pieces: [{ t: 'quote', style: 'big', text: t('La tua frase preferita.', 'Your favorite line.'), author: t('chi l\'ha detta', 'who said it') }] }) },
        { label: t('Personaggio', 'Character'), premium: true, art: `<path d="M70 14h36v44l-8 8H62V22z" ${g}/><rect x="14" y="18" width="36" height="8" rx="2" ${a}/><path d="M14 34h40v2H14zM14 44h40v2H14zM14 54h40v2H14z" ${g}/>`,
            make: () => ({ pieces: [photo({ side: 'right', width: 42, shape: 'cut', ratio: '3/4' }), { t: 'title', text: t('Nome del personaggio', 'Character name'), size: 32 }, { t: 'facts', rows: [{ k: t('Gioco', 'Game'), v: '…' }, { k: t('Livello', 'Level'), v: '90' }, { k: t('Ruolo', 'Role'), v: '…' }] }, { t: 'level', label: t('Affinità', 'Affinity'), value: 100 }] }) },
        { label: 'Setup', premium: true, art: `<rect x="14" y="14" width="92" height="26" rx="4" ${g}/><path d="M14 48h28v4H14zM78 48h28v4H78zM14 60h28v4H14z" ${g}/><path d="M86 60h20v4H86z" ${a}/>`,
            make: () => ({ pieces: [{ t: 'title', text: t('Il mio setup', 'My setup'), size: 26 }, { t: 'image', ratio: '16/9' }, { t: 'facts', split: 1, rows: [{ k: 'CPU', v: '…', icon: 'fa-solid fa-microchip' }, { k: 'GPU', v: '…', icon: 'fa-solid fa-display' }, { k: 'RAM', v: '…', icon: 'fa-solid fa-memory' }, { k: t('Cuffie', 'Headphones'), v: '…', icon: 'fa-solid fa-headphones' }] }] }) },
        { label: t('Galleria', 'Gallery'), premium: true, art: `<rect x="12" y="12" width="56" height="56" rx="4" ${g}/><rect x="72" y="12" width="36" height="26" rx="4" ${a}/><rect x="72" y="42" width="36" height="26" rx="4" ${g}/>`,
            make: () => ({ pieces: [{ t: 'gallery', images: [], layout: 'lead' }] }) },
        { label: t('Obiettivi', 'Goals'), art: `<path d="M16 18h12v12H16zM16 36h12v12H16z" ${a}/><path d="M16 54h12v12H16zM36 22h64v4H36zM36 40h54v4H36zM36 58h60v4H36z" ${g}/>`,
            make: () => ({ pieces: [{ t: 'title', text: t('Obiettivi', 'Goals'), size: 28 }, { t: 'text', md: t('[x] Una cosa già fatta\n[x] Un\'altra\n[ ] Quella che manca', '[x] Something already done\n[x] Another one\n[ ] The one still missing') }] }) },
        { label: t('Contatti', 'Contacts'), premium: true, art: `<circle cx="60" cy="24" r="12" ${g}/><rect x="24" y="44" width="72" height="11" rx="5" ${a}/><rect x="24" y="59" width="72" height="11" rx="5" ${g}/>`,
            make: () => ({ style: { align: 'center' }, pieces: [photo({ shape: 'circle', width: 30 }), { t: 'title', text: t('Scrivimi', 'Get in touch'), size: 28, align: 'center' }, { t: 'buttons', align: 'full', items: [{ label: 'Discord', url: '', icon: 'fa-brands fa-discord' }, { label: 'Instagram', url: '', icon: 'fa-brands fa-instagram', style: 'line' }] }] }) },
        { label: t('Vuoto', 'Blank'), art: `<path d="M58 30h4v8h8v4h-8v8h-4v-8h-8v-4h8z" ${g}/>`, make: null },
    ];

    // ── Lettura e riassunto ─────────────────────────────────────────────────
    const object = (value) => (value && typeof value === 'object' && !Array.isArray(value) ? value : {});
    const listOf = (value) => (Array.isArray(value) ? value : []);
    const cleanPieces = (list) => listOf(list).filter((p) => p && PIECES[p.t]).map((p) => {
        const piece = { ...p };
        if (piece.t === 'columns') piece.cols = listOf(piece.cols).map(cleanPieces);
        if (SUBS[piece.t]) piece[SUBS[piece.t].key] = listOf(piece[SUBS[piece.t].key]).map((row) => ({ ...object(row) }));
        return piece;
    });

    /** Il JSON del campo (o un oggetto da PHP, dove un elenco vuoto arriva come []). */
    const parse = (raw) => {
        let design = raw;
        if (typeof raw === 'string') {
            try { design = JSON.parse(raw || '{}'); } catch (_) { design = {}; }
        }
        design = object(design);
        return { style: { ...object(design.style) }, pieces: cleanPieces(design.pieces) };
    };

    const flat = (pieces) => pieces.flatMap((p) => [p, ...(p.t === 'columns' ? flat(p.cols.flat()) : [])]);

    const summary = (item) => {
        const { style, pieces } = parse(item.design);
        const all = flat(pieces);
        const names = pieces.map((p) => PIECES[p.t].label);
        const title = item.title || all.find((p) => p.t === 'title' && p.text)?.text || words(all.find((p) => p.md)?.md).slice(0, 60);
        return {
            image: all.map((p) => PIECES[p.t].image?.(p)).find(Boolean) || (style.bg === 'image' ? style.image : ''),
            icon: 'fa-solid ' + (pieces.length ? PIECES[pieces[0].t].icon : 'fa-shapes'),
            title: title || t('Blocco senza nome', 'Untitled block'),
            subtitle: names.length ? names.slice(0, 4).join(', ') + (names.length > 4 ? ` +${names.length - 4}` : '') : t('Vuoto', 'Empty'),
            // Un blocco con soli pezzi incompleti non ha niente da salvare.
            warn: pieces.every((p) => PIECES[p.t].missing?.(p)),
        };
    };

    // ── Stato del compositore ───────────────────────────────────────────────
    let row = null;            // la riga dell'elenco che si sta modificando
    let design = null;         // il suo design, in memoria
    let tab = 'content';
    let fresh = false;         // appena aggiunto: se resta vuoto, chiudendo sparisce
    let blank = false;         // «Vuoto» scelto: niente modelli
    const openPieces = new WeakSet();
    const sortables = [];

    const input = (name) => row.querySelector(`[data-field="${name}"]`);

    /** Scrive il design nella riga e avvisa l'editor. */
    const commit = ({ typing = false } = {}) => {
        input('design').value = JSON.stringify(design);
        PE.items.refreshRow(row);
        PE.refreshSectionSummaries?.();
        PE.changed?.({ structural: !typing, typing, live: false });
    };

    // ── Un pezzo nell'elenco ────────────────────────────────────────────────
    const refreshHead = (li) => {
        const p = li.beObj;
        const type = PIECES[p.t];
        const missing = type.missing?.(p) || '';
        const image = type.image?.(p);
        const head = li.querySelector('.pe-item-summary');
        head.innerHTML = `<span class="pe-item-thumb">${image ? `<img src="${escape(image)}" alt="">` : `<i class="fa-solid ${type.icon}" aria-hidden="true"></i>`}</span>
            <span class="pe-item-text"><strong>${escape(type.label)}${locked(p.t) ? ' <i class="fa-solid fa-crown be-crown" aria-hidden="true"></i>' : ''}</strong><small></small></span>${missing ? '<i class="fa-solid fa-circle-exclamation pe-item-warn" aria-hidden="true"></i>' : ''}`;
        const small = head.querySelector('small');
        small.textContent = missing || String(type.hint?.(p) || '').slice(0, 80);
        small.hidden = !small.textContent;
    };

    const renderOptions = (li) => {
        const p = li.beObj;
        const body = li.querySelector(':scope > .pe-item-body');
        body.innerHTML = PIECES[p.t].options(p);
        $$('[data-sub]', body).forEach((el) => renderSub(el, p));
        $$('[data-column]', body).forEach((el) => renderList(el, p.cols[Number(el.dataset.column)], true));
        PE.initComponents(body);
    };

    const setOpen = (li, open) => {
        const p = li.beObj;
        li.classList.toggle('is-open', open);
        li.querySelector('.pe-item-toggle').setAttribute('aria-expanded', String(open));
        const body = li.querySelector(':scope > .pe-item-body');
        body.hidden = !open;
        if (open) { openPieces.add(p); renderOptions(li); } else { openPieces.delete(p); body.innerHTML = ''; }
    };

    const makePiece = (p) => {
        const li = document.createElement('li');
        li.className = 'pe-item be-obj be-piece';
        li.beObj = p;
        li.innerHTML = `<div class="pe-item-head">${grip()}
                <button type="button" class="pe-item-toggle" data-act="toggle" aria-expanded="false"><span class="pe-item-summary"></span></button>
                <button type="button" class="pe-icon-btn pe-icon-btn-sm" data-act="duplicate" title="${escape(t('Duplica', 'Duplicate'))}" aria-label="${escape(t('Duplica', 'Duplicate'))}"><i class="fa-regular fa-clone" aria-hidden="true"></i></button>
                <button type="button" class="pe-icon-btn pe-icon-btn-sm" data-act="delete" title="${escape(t('Elimina', 'Delete'))}" aria-label="${escape(t('Elimina', 'Delete'))}"><i class="fa-regular fa-trash-can" aria-hidden="true"></i></button>
            </div><div class="pe-item-body" hidden></div>`;
        refreshHead(li);
        if (openPieces.has(p) && !locked(p.t)) setOpen(li, true);
        return li;
    };

    const sortable = (list, group, draggable, onEnd) => {
        if (!window.Sortable) return;
        sortables.push(Sortable.create(list, {
            group: group ? { name: group, put: (to, from, el) => !(to.el.beNested && el.beObj?.t === 'columns') } : undefined,
            handle: '.pe-drag', animation: 180, ghostClass: 'is-ghost', draggable, onEnd,
        }));
    };

    /** L'ordine nella pagina torna nell'elenco del design. */
    const readOrder = (list) => list.beArray.splice(0, list.beArray.length, ...Array.from(list.children).filter((el) => el.beObj).map((el) => el.beObj));

    /** Una pila di pezzi con il suo «Aggiungi»: quella del blocco o di una colonna. */
    const renderList = (holder, pieces, nested = false) => {
        holder.innerHTML = `<ul class="pe-items be-pieces"></ul>
            <button type="button" class="pe-add" data-act="picker" aria-expanded="false"><i class="fa-solid fa-plus" aria-hidden="true"></i><span>${escape(t('Aggiungi un pezzo', 'Add a piece'))}</span></button>
            <div class="be-picker" hidden></div>`;
        const list = holder.querySelector('ul');
        list.beArray = pieces;
        list.beNested = nested;
        pieces.forEach((p) => list.appendChild(makePiece(p)));
        sortable(list, 'be-pieces', '.be-piece', (event) => { readOrder(event.from); readOrder(event.to); commit(); });
        return list;
    };

    const fillPicker = (picker, nested) => {
        picker.innerHTML = Object.entries(PIECES).filter(([key]) => !(nested && key === 'columns')).map(([key, type]) => `
            <button type="button" data-add-piece="${key}"${locked(key) ? ' class="is-locked"' : ''}><i class="fa-solid ${type.icon}" aria-hidden="true"></i><span>${escape(type.label)}</span>${locked(key) ? '<i class="fa-solid fa-crown be-crown" aria-hidden="true"></i>' : ''}</button>`).join('');
    };

    // ── Le righe dentro un pezzo ────────────────────────────────────────────
    const renderSub = (holder, p) => {
        const sub = SUBS[holder.dataset.sub];
        const items = p[sub.key];
        holder.innerHTML = `<div class="be-subs"></div>${items.length < sub.max ? sub.add : ''}`;
        const list = holder.querySelector('.be-subs');
        list.beArray = items;
        items.forEach((o) => {
            const el = document.createElement('div');
            el.className = 'be-obj be-sub';
            el.beObj = o;
            el.innerHTML = sub.row(o);
            list.appendChild(el);
        });
        sortable(list, null, '.be-sub', () => { readOrder(list); commit(); });
    };

    const redrawSub = (el) => {
        const holder = el.closest('[data-sub]');
        const li = el.closest('.be-piece');
        renderSub(holder, li.beObj);
        PE.initComponents(holder);
        refreshHead(li);
        commit();
        return holder;
    };

    const addPhotos = (el, urls) => {
        const p = el.closest('.be-piece').beObj;
        urls.filter(Boolean).slice(0, SUBS.gallery.max - p.images.length).forEach((url) => p.images.push({ url }));
        redrawSub(el);
    };

    // ── Stile del blocco ────────────────────────────────────────────────────
    const styleView = () => {
        const s = design.style;
        const pro = (name) => ({ premium: styleLocked(name) });
        return `<div class="be-obj be-style">
            ${F.field(t('Larghezza', 'Width'), choice('w', s.w, [opt('', t('Tutta', 'Full')), opt('half', t('Metà', 'Half')), opt('third', t('Un terzo', 'One third'))]))}
            ${F.field(t('Allineamento', 'Alignment'), choice('align', s.align, [opt('', '', 'fa-solid fa-align-left'), opt('center', '', 'fa-solid fa-align-center'), opt('right', '', 'fa-solid fa-align-right')]))}
            ${F.field(t('Sfondo', 'Background'), choice('bg', s.bg, [opt('', t('Nessuno', 'None')), opt('soft', t('Velo', 'Tint')), opt('color', t('Colore', 'Color')), opt('gradient', t('Sfumatura', 'Gradient')), opt('image', t('Immagine', 'Image'))], { premiumValues: ['gradient', 'image'] }))}
            <div class="pe-row-2" data-show-if="bg=color|gradient">
                ${F.field(t('Colore', 'Color'), F.color('color', s.color), { full: false })}
                ${F.field(t('Secondo colore', 'Second color'), F.color('color2', s.color2, pro('color2')), { full: false, showIf: 'bg=gradient' })}
            </div>
            ${range(t('Direzione', 'Direction'), 'angle', s.angle, { max: 360, step: 5, def: 135, format: 'deg', showIf: 'bg=gradient' })}
            <div class="be-group" data-show-if="bg=image">
                ${F.field(t('Immagine', 'Image'), F.media('image', s.image, { purpose: 'block', accept: IMAGE_TYPES }))}
                ${frameField(s.focus, 'image', 'image!=')}
                ${range(t('Oscuramento', 'Darkening'), 'dim', s.dim, { max: 90, def: 35, format: '%' })}
                ${range(t('Sfocatura', 'Blur'), 'blur', s.blur, { max: 30 })}
            </div>
            ${F.row2(F.field(t('Colore del testo', 'Text color'), F.color('text', s.text, { ...pro('text'), auto: ink() }), { full: false, ...pro('text') }), F.field('Font', font('font', s.font, pro('font')), { full: false, ...pro('font') }))}
            <div class="pe-contrast" data-be-contrast hidden><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span>${escape(t('Il testo si legge poco su questo sfondo.', 'Text is hard to read on this background.'))}</span><button type="button" class="pe-link" data-act="fix-contrast">${escape(t('Sistema', 'Fix'))}</button></div>
            ${range(t('Spazio interno', 'Padding'), 'pad', s.pad, { max: 60, auto: true, ...pro('pad') })}
            ${range(t('Arrotondamento', 'Rounding'), 'radius', s.radius, { max: 60, auto: true, ...pro('radius') })}
            ${range(t('Bordo', 'Border'), 'border', s.border, { max: 8, zero: t('Nessuno', 'None'), ...pro('border') })}
            ${F.field(t('Colore del bordo', 'Border color'), F.color('border_color', s.border_color, { ...pro('border_color'), auto: '#6c7489' }), { showIf: 'border!=0' })}
            ${range(t('Altezza minima', 'Minimum height'), 'min', s.min, { max: 700, step: 10, zero: t('Automatica', 'Automatic'), ...pro('min') })}
        </div>`;
    };

    /** Il testo del blocco si legge sul suo sfondo? Solo dove i due colori si sanno. */
    const checkContrast = () => {
        const note = $('[data-be-contrast]', root);
        if (!note) return;
        const s = design.style;
        const colors = [s.color, s.bg === 'gradient' ? s.color2 : null].map(PE.hex).filter(Boolean);
        const bad = data.premium && PE.hex(s.text) && ['color', 'gradient'].includes(s.bg) && colors.some((under) => PE.contrast(s.text, under) < 4.5);
        note.hidden = !bad;
        note.beUnder = colors[0];
    };

    // ── La finestra ─────────────────────────────────────────────────────────
    const templatesView = () => `
        <h4 class="be-title">${escape(t('Parti da un modello', 'Start from a template'))}</h4>
        <div class="be-templates">${TEMPLATES.map((m, i) => `
            <button type="button" data-template="${i}"${m.premium && !data.premium ? ' class="is-locked"' : ''}><svg viewBox="0 0 120 80" aria-hidden="true">${m.art}</svg><span>${escape(m.label)}${m.premium && !data.premium ? ' <i class="fa-solid fa-crown be-crown" aria-hidden="true"></i>' : ''}</span></button>`).join('')}</div>`;

    const render = () => {
        sortables.splice(0).forEach((s) => s.destroy());
        const top = root.scrollTop;
        root.innerHTML = `
            <header class="be-head">
                <button type="button" class="pe-icon-btn" data-act="close" title="${escape(t('Torna alle sezioni', 'Back to sections'))}" aria-label="${escape(t('Torna alle sezioni', 'Back to sections'))}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i></button>
                <input type="text" class="pe-input" data-name maxlength="80" autocomplete="off" value="${escape(input('title').value)}" placeholder="${escape(t('Nome del blocco', 'Block name'))}" aria-label="${escape(t('Nome del blocco, solo per te', 'Block name, only you see it'))}">
                <div class="pe-seg be-tabs" role="radiogroup">${[['content', t('Contenuto', 'Content')], ['style', t('Stile', 'Style')]].map(([key, label]) => `<label class="pe-choice"><input type="radio" name="pe-local-be-tab" data-tab value="${key}"${tab === key ? ' checked' : ''}><span class="pe-choice-body"><span class="pe-choice-label">${escape(label)}</span></span></label>`).join('')}</div>
            </header>
            <div class="be-body"></div>`;
        const body = $('.be-body', root);
        if (tab === 'style') {
            body.innerHTML = styleView();
            body.firstElementChild.beObj = design.style;
            PE.initComponents(body);
            checkContrast();
        } else if (!design.pieces.length && !blank) {
            body.innerHTML = templatesView();
        } else {
            const list = renderList(body, design.pieces);
            if (!list.children.length) togglePicker(body.querySelector('[data-act="picker"]'), true);
        }
        root.scrollTop = top;
    };

    const togglePicker = (button, force) => {
        const picker = button.nextElementSibling;
        const open = force ?? picker.hidden;
        picker.hidden = !open;
        button.setAttribute('aria-expanded', String(open));
        if (open) fillPicker(picker, button.previousElementSibling.beNested);
    };

    const addPiece = (button, key) => {
        if (locked(key)) { PE.upsell(PIECES[key].label); return; }
        if (flat(design.pieces).length >= rules.maxPieces) {
            PE.toast(t(`Un blocco arriva a ${rules.maxPieces} pezzi.`, `A block can hold ${rules.maxPieces} pieces.`), { type: 'error' });
            return;
        }
        const list = button.closest('.be-picker').parentElement.querySelector(':scope > .be-pieces');
        const piece = { t: key, ...PIECES[key].create() };
        list.beArray.push(piece);
        $$(':scope > .be-piece.is-open', list).forEach((li) => setOpen(li, false));
        openPieces.add(piece);
        const li = makePiece(piece);
        list.appendChild(li);
        togglePicker(list.nextElementSibling, false);
        commit();
        li.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        li.querySelector('.pe-item-body :is(input:not([type="hidden"], [type="radio"]), textarea)')?.focus({ preventScroll: true });
    };

    const movePiece = (el, step) => {
        const other = step < 0 ? el.previousElementSibling : el.nextElementSibling;
        if (!other?.beObj) return;
        el.parentElement.insertBefore(step < 0 ? el : other, step < 0 ? other : el);
        readOrder(el.parentElement);
        commit();
    };

    // ── Scrivere nei campi ──────────────────────────────────────────────────
    const write = (obj, el) => {
        const key = el.dataset.field;
        if (el.type === 'checkbox') {
            if (el.checked) obj[key] = 1; else delete obj[key];
        } else if (el.type === 'range') {
            if (el.value === el.dataset.default) delete obj[key]; else obj[key] = Number(el.value);
        } else if (el.value.trim() === '') {
            delete obj[key];
        } else {
            obj[key] = el.matches('textarea') ? el.value : el.value.trim();
        }
    };

    const redraw = (li, el) => {
        const key = el.dataset.field || el.dataset.local;
        renderOptions(li);
        const again = $(`[data-field="${key}"][value="${CSS.escape(el.value)}"], [data-local="${key}"][value="${CSS.escape(el.value)}"]`, li);
        again?.focus({ preventScroll: true });
    };

    const onField = (event) => {
        event.stopPropagation(); // l'editor guarda i campi del form: qui decide commit()
        const el = event.target;
        if (!row || !(el instanceof HTMLElement)) return;
        const typing = event.type === 'input' && el.matches('input:not([type="radio"], [type="checkbox"], [type="hidden"]), textarea');

        if ('tab' in el.dataset) {
            if (event.type === 'change') { tab = el.value; root.scrollTop = 0; render(); $(`[data-tab][value="${tab}"]`, root).focus(); }
            return;
        }
        if ('name' in el.dataset) {
            if (input('title').value === el.value) return;
            input('title').value = el.value;
            commit({ typing: true });
            return;
        }

        const holder = el.closest('.be-obj');
        const obj = holder?.beObj;
        const li = el.closest('.be-piece');
        if (!obj) return;

        if (el.dataset.corner) {
            obj.radius[Number(el.dataset.corner)] = Math.max(0, Math.min(120, parseInt(el.value, 10) || 0));
            commit({ typing });
            return;
        }
        if (el.dataset.emoji) {
            const value = el.value.trim();
            if (value) obj[el.dataset.emoji] = value; else delete obj[el.dataset.emoji];
            commit({ typing });
            return;
        }
        if (el.dataset.local === 'count') {
            const count = Number(el.value);
            while (obj.cols.length < count) obj.cols.push([]);
            // Togliendo una colonna i suoi pezzi passano nella precedente.
            while (obj.cols.length > count) { const last = obj.cols.pop(); obj.cols[obj.cols.length - 1].push(...last); }
            redraw(li, el);
            refreshHead(li);
            commit();
            return;
        }
        const key = el.dataset.field;
        if (!key) return;
        const before = JSON.stringify(obj[key]);
        write(obj, el);
        if (JSON.stringify(obj[key]) === before) return;

        // Un testo di prima, senza Markdown, lo diventa appena lo si tocca.
        if (key === 'md') delete obj.plain;
        if (key === 'side') { delete obj.width; delete obj.align; }
        if (key === 'side' || (key === 'symbol' && el.type === 'hidden') || (key === 'ratio' && before?.includes('old-'))) redraw(li, el);

        // Uno sfondo a colori parte dai colori del profilo, non da niente.
        if (key === 'bg' && ['color', 'gradient'].includes(el.value)) {
            obj.color ??= accent();
            if (el.value === 'gradient') obj.color2 ??= formColor('profile_secondary_color') || '#111318';
            render();
            $(`[data-field="bg"][value="${el.value}"]`, root).focus({ preventScroll: true });
            commit();
            return;
        }

        if (li) refreshHead(li);
        PE.updateShowIf(holder);
        if (event.type === 'change') $$('[data-focus-field]', holder).forEach(PE.syncFocus);
        if (tab === 'style') checkContrast();
        commit({ typing });
    };

    // ── Clic ────────────────────────────────────────────────────────────────
    const ACTIONS = {
        close: () => close(),
        toggle: (el) => {
            const li = el.closest('.be-piece');
            if (locked(li.beObj.t)) { PE.upsell(PIECES[li.beObj.t].label); return; }
            const open = !li.classList.contains('is-open');
            if (open) $$(':scope > .be-piece.is-open', li.parentElement).forEach((x) => setOpen(x, false));
            setOpen(li, open);
        },
        duplicate: (el) => {
            const li = el.closest('.be-piece');
            if (locked(li.beObj.t)) { PE.upsell(PIECES[li.beObj.t].label); return; }
            if (flat(design.pieces).length + flat([li.beObj]).length > rules.maxPieces) return;
            li.after(makePiece(clone(li.beObj)));
            readOrder(li.parentElement);
            commit();
        },
        delete: (el) => {
            const li = el.closest('.be-piece');
            const list = li.parentElement;
            const array = list.beArray;
            const index = array.indexOf(li.beObj);
            const [piece] = array.splice(index, 1);
            const owner = design;
            li.remove();
            commit();
            PE.toast(t('Pezzo eliminato.', 'Piece deleted.'), { action: { label: t('Annulla', 'Undo'), run: () => {
                if (design !== owner) { PE.undo?.(); return; }
                array.splice(index, 0, piece);
                render();
                commit();
            } } });
        },
        picker: (el) => togglePicker(el),
        corners: (el) => { const li = el.closest('.be-piece'); li.beObj.radius = Array(4).fill(li.beObj.radius ?? 18); renderOptions(li); commit(); },
        'corners-same': (el) => { const li = el.closest('.be-piece'); li.beObj.radius = li.beObj.radius[0]; renderOptions(li); commit(); },
        'sub-add': (el) => {
            const holder = el.closest('[data-sub]');
            const sub = SUBS[holder.dataset.sub];
            el.closest('.be-piece').beObj[sub.key].push(sub.create());
            redrawSub(el).querySelector('.be-sub:last-child input[type="text"]')?.focus();
        },
        'sub-remove': (el) => {
            const item = el.closest('.be-sub');
            item.parentElement.beArray.splice(item.parentElement.beArray.indexOf(item.beObj), 1);
            redrawSub(el);
        },
        'sub-focus': (el) => { const box = $('[data-focus-field]', el.closest('.be-sub')); box.hidden = !box.hidden; },
        photos: async (el) => {
            const files = await PE.pickFiles(IMAGE_TYPES);
            const urls = [];
            for (const file of files.slice(0, SUBS.gallery.max)) {
                try { urls.push((await PE.uploadFile(file, { purpose: 'block' })).url); } catch (_) { /* avviso gia' mostrato */ }
            }
            if (urls.length && el.isConnected) addPhotos(el, urls);
        },
        'photo-url': (el) => { const box = $('.be-url', el.closest('[data-sub]')); box.hidden = !box.hidden; if (!box.hidden) $('input', box).focus(); },
        'photo-url-use': (el) => { const url = $('[data-photo-url]', el.closest('[data-sub]')).value.trim(); if (/^(https?:\/\/|\/uploads\/)/i.test(url)) addPhotos(el, [url]); else PE.toast(t('Serve un indirizzo che inizia con https://', 'The address must start with https://'), { type: 'error' }); },
        'fix-contrast': (el) => {
            design.style.text = PE.readable(design.style.text, el.closest('[data-be-contrast]').beUnder, 4.5);
            render();
            commit();
        },
    };

    // ── Barra del testo ─────────────────────────────────────────────────────
    /** Scrive come se si battesse a tastiera: Ctrl+Z nel campo continua a funzionare. */
    const insert = (area, text, start = area.selectionStart, end = area.selectionEnd) => {
        area.focus();
        area.setSelectionRange(start, end);
        if (!document.execCommand('insertText', false, text)) {
            area.setRangeText(text, start, end, 'end');
            area.dispatchEvent(new Event('input', { bubbles: true }));
        }
    };

    const wrap = (area, before, after, sample) => {
        const { selectionStart: start, selectionEnd: end, value } = area;
        const inside = value.slice(start, end) || sample;
        insert(area, before + inside + after, start, end);
        area.setSelectionRange(start + before.length, start + before.length + inside.length);
    };

    /** Le righe toccate dalla selezione, ognuna con il suo inizio. */
    const prefix = (area, mark) => {
        const { value } = area;
        const start = value.lastIndexOf('\n', area.selectionStart - 1) + 1;
        const end = value.indexOf('\n', area.selectionEnd) === -1 ? value.length : value.indexOf('\n', area.selectionEnd);
        const text = value.slice(start, end).split('\n').map((line) => (line.startsWith(mark) ? line.slice(mark.length) : mark + line.replace(/^(?:- |\[[ x]\] )/, ''))).join('\n');
        insert(area, text, start, end);
    };

    const COLORS = data.lang === 'en'
        ? [['accent', 'var(--pe-accent)'], ['pink', '#ff7ad9'], ['red', '#ff5a5f'], ['orange', '#ff9f43'], ['yellow', '#ffd54a'], ['green', '#4ade80'], ['cyan', '#5cc8ff'], ['blue', '#5b8cff'], ['purple', '#b18cff'], ['white', '#ffffff'], ['gray', '#9aa3b5'], ['black', '#111111']]
        : [['accento', 'var(--pe-accent)'], ['rosa', '#ff7ad9'], ['rosso', '#ff5a5f'], ['arancio', '#ff9f43'], ['giallo', '#ffd54a'], ['verde', '#4ade80'], ['azzurro', '#5cc8ff'], ['blu', '#5b8cff'], ['viola', '#b18cff'], ['bianco', '#ffffff'], ['grigio', '#9aa3b5'], ['nero', '#111111']];
    const SIZES = data.lang === 'en' ? [['small', 'Small'], ['big', 'Big'], ['huge', 'Huge']] : [['piccolo', 'Piccolo'], ['grande', 'Grande'], ['enorme', 'Enorme']];

    /** [testo]{rosa grande}: un colore o una misura si aggiungono a quello che c'e' gia'. */
    const paint = (area, word, group) => {
        const { value } = area;
        let { selectionStart: start, selectionEnd: end } = area;
        const around = [...value.matchAll(/\[([^\]\n]*)\]\{([^}\n]*)\}/g)].find((m) => m.index <= start && m.index + m[0].length >= end);
        if (around) {
            const kept = around[2].split(/\s+/).filter((w) => w && !group.some(([name]) => name === w) && !(group === COLORS && w.startsWith('#')));
            insert(area, `[${around[1]}]{${[...kept, word].join(' ')}}`, around.index, around.index + around[0].length);
            area.setSelectionRange(around.index + 1, around.index + 1 + around[1].length);
            return;
        }
        wrap(area, '[', `]{${word}}`, t('testo', 'text'));
    };

    const popoverOf = (button, items, className, onPick) => {
        const box = document.createElement('div');
        box.className = className;
        items.forEach(([word, label]) => {
            const b = document.createElement('button');
            b.type = 'button';
            if (className === 'be-swatches') { b.style.background = label; b.title = word; b.setAttribute('aria-label', word); } else { b.className = 'pe-menu-item'; b.textContent = label; }
            b.addEventListener('click', () => { PE.closePopover(); onPick(word); });
            box.appendChild(b);
        });
        PE.openPopover(button, box, { className: 'pe-popover-menu' });
    };

    const MARKDOWN = {
        bold: (area) => wrap(area, '**', '**', t('testo', 'text')),
        italic: (area) => wrap(area, '*', '*', t('testo', 'text')),
        mark: (area) => wrap(area, '==', '==', t('testo', 'text')),
        spoiler: (area) => wrap(area, '||', '||', t('testo', 'text')),
        link: (area) => {
            const text = area.value.slice(area.selectionStart, area.selectionEnd);
            const start = area.selectionStart;
            const label = text || t('testo', 'text');
            insert(area, `[${label}](https://)`);
            area.setSelectionRange(start + label.length + 3, start + label.length + 11);
        },
        list: (area) => prefix(area, '- '),
        checks: (area) => prefix(area, '[ ] '),
        center: (area) => wrap(area, t('::: centro', '::: center') + '\n', '\n:::', t('testo', 'text')),
        color: (area, button) => popoverOf(button, COLORS, 'be-swatches', (word) => paint(area, word, COLORS)),
        size: (area, button) => popoverOf(button, SIZES, 'pe-menu', (word) => paint(area, word, SIZES)),
        icon: (area, button) => PE.openIconPicker(button, (value) => {
            if (!value) return;
            const [family, name] = value.split(' ');
            if (value.includes('/')) insert(area, `![](${value}){${t('larghezza', 'width')}=20}`);
            else if (name) insert(area, `:${family === 'fa-solid' ? '' : family + ' '}${name}:`);
            PE.closePopover();
        }),
        guide: (area) => PE.markdownGuide.open((text) => insert(area, text)),
    };

    // ── Apertura e chiusura ─────────────────────────────────────────────────
    const open = (target, options = {}) => {
        if (!data.sectionsReady) {
            PE.toast(t('I blocchi si potranno modificare appena finisce un aggiornamento del sito.', 'Blocks can be edited as soon as a site update is finished.'));
            return;
        }
        row = target;
        design = parse(input('design').value);
        tab = options.tab || 'content';
        fresh = !!options.fresh;
        blank = false;
        root.hidden = false;
        root.scrollTop = 0;
        panel.inert = true;
        document.body.classList.add('pe-block-open');
        render();
        PE.focusPreviewSection?.('blocks');
        $('[data-act="close"]', root).focus({ preventScroll: true });
    };

    const close = () => {
        if (!row) return;
        const done = row;
        const empty = fresh && !design.pieces.length;
        row = null;
        design = null;
        sortables.splice(0).forEach((s) => s.destroy());
        PE.closePopover();
        root.hidden = true;
        root.innerHTML = '';
        panel.inert = false;
        document.body.classList.remove('pe-block-open');
        if (empty) { done.remove(); PE.items.refreshList('blocks'); } else if (done.isConnected) done.querySelector('.pe-item-toggle').focus({ preventScroll: true });
    };

    /**
     * Dopo un annulla le righe sono state rifatte: si riprende da quella allo
     * stesso posto, oppure si chiude se quel blocco non c'e' piu'.
     */
    const filled = (r) => parse(r.querySelector('[data-field="design"]').value).pieces.length > 0;
    let place = -1;
    const remember = () => { place = row ? PE.items.rows('blocks').filter((r) => r === row || filled(r)).indexOf(row) : -1; };
    const rebind = () => {
        if (!row) return;
        const next = PE.items.rows('blocks').filter(filled)[place];
        if (!next) { row = null; design = null; root.hidden = true; root.innerHTML = ''; panel.inert = false; document.body.classList.remove('pe-block-open'); return; }
        // I pezzi aperti si riconoscono dalla posizione.
        const opened = flat(design.pieces).map((p) => openPieces.has(p));
        row = next;
        design = parse(input('design').value);
        fresh = false;
        flat(design.pieces).forEach((p, i) => { if (opened[i]) openPieces.add(p); });
        render();
    };

    PE.blocks = { open, close, rebind, remember, parse, summary, isOpen: () => !!row };
    if (!root) return;

    root.addEventListener('input', onField);
    root.addEventListener('change', onField);
    root.addEventListener('click', (event) => {
        const el = event.target.closest('[data-act], [data-add-piece], [data-template], [data-md]');
        if (!el || !row || event.target.closest('[data-premium-lock]')) return;
        if (el.dataset.addPiece) { addPiece(el, el.dataset.addPiece); return; }
        if (el.dataset.md) { MARKDOWN[el.dataset.md](el.closest('.be-rich').querySelector('textarea'), el); return; }
        if (el.dataset.template) {
            const model = TEMPLATES[Number(el.dataset.template)];
            if (model.premium && !data.premium) { PE.upsell(model.label); return; }
            blank = !model.make;
            if (model.make) {
                design = parse(clone(model.make()));
                if (!input('title').value) input('title').value = model.label;
            }
            render();
            if (model.make) commit();
            return;
        }
        if (ACTIONS[el.dataset.act]) ACTIONS[el.dataset.act](el);
    });
    root.addEventListener('keydown', (event) => {
        const el = event.target;
        if (event.key === 'Escape' && !$('.pe-popover')) { event.preventDefault(); close(); return; }
        if (el.matches('.pe-drag') && ['ArrowUp', 'ArrowDown'].includes(event.key)) {
            event.preventDefault();
            movePiece(el.closest('.be-sub, .be-piece'), event.key === 'ArrowUp' ? -1 : 1);
            el.focus();
        }
        // Invio in un campo di testo non deve pubblicare il profilo.
        if (event.key === 'Enter' && el.matches('input')) {
            event.preventDefault();
            if ('photoUrl' in el.dataset) ACTIONS['photo-url-use'](el);
        }
        if ((event.ctrlKey || event.metaKey) && !event.shiftKey && !event.altKey && el.matches('.be-rich textarea') && ['b', 'i'].includes(event.key.toLowerCase())) {
            event.preventDefault();
            MARKDOWN[event.key.toLowerCase() === 'b' ? 'bold' : 'italic'](el);
        }
    });
})();
