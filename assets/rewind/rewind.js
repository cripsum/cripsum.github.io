/*
 * Cripsum™ — Rewind 2026: avvio.
 *
 * Chiede il Rewind a /api/rewind/get.php, lo trasforma nei dati che le slide
 * si aspettano (RW.toView, in rewind-data.js) e monta il lettore. Qui stanno
 * anche i comandi (tocchi, tasti, pausa, audio), il cambio di periodo per i
 * Premium e i pulsanti della card (immagine in rewind-export.js).
 */
(async () => {
    'use strict';
    const RW = window.RW;
    const L = RW.L;
    const lang = RW.lang;

    RW.frame = document.querySelector('[data-frame]');
    RW.fx = document.querySelector('[data-fx]');

    // ── Caricamento ────────────────────────────────────────────

    const boot = document.querySelector('[data-boot]');
    const fail = (msg) => {
        boot.innerHTML = `<div class="rw-boot__msg"><p>${RW.esc(msg)}</p><a class="cta" href="/${lang}/home">${L('Torna alla home', 'Back to home')}</a></div>`;
        boot.classList.add('is-error');
    };

    const period = new URLSearchParams(location.search).get('period');
    let result;
    try {
        const [res] = await Promise.all([
            fetch('/api/rewind/get.php?lang=' + lang + (period ? '&period=' + encodeURIComponent(period) : ''), { credentials: 'include' }),
            document.fonts.load('900 40px Poppins').catch(() => {}),
            document.fonts.load('800 40px Poppins').catch(() => {}),
            document.fonts.load('700 40px Poppins').catch(() => {}),
        ]);
        result = await res.json();
        // il permesso e' caduto mentre la scheda era aperta: la pagina mostra il blocco
        if (res.status === 403 && result.code === 'PREMIUM_ONLY') { location.reload(); return; }
        if (!res.ok || !result.ok) throw new Error(result.error || 'Rewind');
    } catch (e) {
        fail(e && e.message && e.message !== 'Rewind' ? e.message : L('Non riesco a caricare il tuo Rewind. Riprova tra poco.', 'Your Rewind could not be loaded. Try again shortly.'));
        return;
    }

    const access = result.access || {};
    const data = RW.toView(result.rewind, access);
    RW.view = data;

    // le immagini prima di partire: una foto che arriva a meta' animazione si vede
    const imgs = [data.user.avatar, data.rarest && data.rarest.img, data.mostPulled && data.mostPulled.img, data.persona.img, '/img/amongus-logo.jpg']
        .concat((data.mostPulled ? data.mostPulled.choices : []).map((c) => c.img)).filter(Boolean);
    await Promise.race([
        Promise.all(imgs.map((src) => new Promise((ok) => { const i = new Image(); i.onload = i.onerror = ok; i.src = src; }))),
        new Promise((ok) => setTimeout(ok, 5000)),
    ]);
    await document.fonts.ready;

    const defs = data.story.map((id) => RW.SLIDES.find((s) => s.id === id)).filter(Boolean);
    const player = new RW.Player({ defs, chapters: RW.CHAPTERS, data });
    player.memo = { cardStyle: result.card_style || '' };
    player.access = access;
    RW.player = player;
    boot.classList.add('is-done');
    const side = document.querySelector('[data-side-period]');
    if (side) side.textContent = `${data.period.key === 'all' ? L('Da sempre', 'All time') : L('Ultimo anno', 'Last year')} · ${data.period.start} – ${data.period.end}`;

    // ── Comandi ────────────────────────────────────────────────

    const nextOrStart = (origin) => {
        if (player.i === 0 && !player.started) {
            const b = document.querySelector('[data-play]');
            if (b) b.click();
            return;
        }
        player.next(origin ? { origin } : {});
    };

    let holdTimer = null;
    let held = false;
    document.querySelectorAll('[data-tap]').forEach((zone) => {
        zone.addEventListener('pointerdown', () => {
            held = false;
            clearTimeout(holdTimer);
            holdTimer = setTimeout(() => {
                held = true;
                player.holding = true;
                player.hud.classList.add('is-hidden');
            }, 240);
        });
        const release = (e, go) => {
            clearTimeout(holdTimer);
            if (held) {
                held = false;
                player.holding = false;
                player.hud.classList.remove('is-hidden');
                return;
            }
            if (!go) return;
            const f = RW.frame.getBoundingClientRect();
            const origin = { x: e.clientX - f.left, y: e.clientY - f.top };
            if (zone.dataset.tap === 'next') nextOrStart(origin); else player.prev();
        };
        zone.addEventListener('pointerup', (e) => release(e, true));
        zone.addEventListener('pointercancel', (e) => release(e, false));
        zone.addEventListener('pointerleave', (e) => release(e, false));
    });
    document.querySelectorAll('[data-nav]').forEach((b) => b.addEventListener('click', () => {
        if (b.dataset.nav === 'next') nextOrStart(); else player.prev();
    }));
    document.querySelector('[data-pause]').addEventListener('click', () => player.togglePause());
    const muteBtn = document.querySelector('[data-mute]');
    muteBtn.addEventListener('click', () => muteBtn.classList.toggle('is-muted', player.audio.toggleMute()));
    document.addEventListener('keydown', (e) => {
        if (e.target.closest && e.target.closest('input, textarea')) return;
        if (e.key === 'ArrowRight') { e.preventDefault(); nextOrStart(); }
        else if (e.key === 'ArrowLeft') { e.preventDefault(); player.prev(); }
        else if (e.key === ' ') { e.preventDefault(); player.togglePause(); }
        else if (e.key === 'Escape') { location.href = '/' + lang + '/home'; }
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && !RW.rec) player.togglePause(true);
    });

    // Premium: ultimo anno o da sempre (la pagina riparte sul periodo scelto)
    RW.switchPeriod = (p) => {
        const url = new URL(location.href);
        url.searchParams.set('period', p);
        location.href = url.toString();
    };

    // ── Pulsanti della card ────────────────────────────────────

    const post = (body) => fetch('/api/rewind/share.php', {
        method: 'POST',
        credentials: 'include',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.CRIPSUM_CSRF || '' },
        body: JSON.stringify({ period: data.period.key, lang, ...body }),
    }).then(async (res) => {
        const out = await res.json().catch(() => ({}));
        if (!res.ok || !out.ok) throw new Error(out.error || String(res.status));
        return out;
    });

    // la card scelta resta: la ritrova chi torna e la vede chi apre il link
    let savedStyle = player.memo.cardStyle;
    const saveStyle = (state) => {
        const style = RW.cardStyle(state);
        if (style === savedStyle) return Promise.resolve();
        savedStyle = style;
        player.memo.cardStyle = style;
        return post({ action: 'style', style }).catch(() => { savedStyle = null; });
    };

    // L'immagine si prepara poco dopo ogni cambio: al tocco su Condividi deve
    // essere gia' pronta, perche' il telefono apre la condivisione solo se
    // la si chiede subito dopo il tocco.
    let image = { key: '', blob: null, job: null };
    const imageFor = (state) => {
        const key = RW.cardStyle(state);
        if (image.key === key && image.job) return image.job;
        const job = RW.cardImage(data, { ...state, stats: [...state.stats] });
        image = { key, blob: null, job };
        job.then((blob) => { if (image.key === key) image.blob = blob; }, () => { if (image.key === key) image = { key: '', blob: null, job: null }; });
        return job;
    };
    let prepare = 0;
    RW.onCardState = (state) => {
        clearTimeout(prepare);
        prepare = setTimeout(() => imageFor(state).catch(() => {}), 1300);
    };
    const readyImage = (state) => (image.key === RW.cardStyle(state) ? image.blob : null);

    let shareUrl = null;
    const copy = (text) => (navigator.clipboard ? navigator.clipboard.writeText(text).then(() => true, () => false) : Promise.resolve(false));

    RW.onCardAction = async (act, state, toast) => {
        const fail = () => toast(L('Non sono riuscito a creare l\'immagine', 'The image could not be created'));

        if (act === 'link') {
            // al secondo tocco il link c'e' gia': si copia subito, dentro il tocco
            if (shareUrl) {
                saveStyle(state);
                if (await copy(shareUrl)) { toast(L('Link copiato', 'Link copied')); return; }
                // niente appunti (pagina non sicura o permesso negato): la condivisione del sistema
                if (navigator.share) { navigator.share({ url: shareUrl }).catch(() => {}); return; }
                toast(L('Non riesco a copiare il link', 'The link could not be copied'));
                return;
            }
            try {
                await saveStyle(state);
                shareUrl = (await post({ action: 'enable' })).url;
                toast(await copy(shareUrl) ? L('Link copiato', 'Link copied') : L('Link pronto: tocca di nuovo per copiarlo', 'Link ready: tap again to copy it'));
            } catch (e) {
                toast(L('Non sono riuscito a creare il link', 'The link could not be created'));
            }
            return;
        }

        if (act === 'scarica') {
            let blob = readyImage(state);
            if (!blob) {
                toast(L('Preparo l\'immagine…', 'Preparing the image…'));
                try { blob = await imageFor(state); } catch (e) { fail(); return; }
            }
            RW.saveBlob(blob, RW.cardFileName(data));
            toast(L('Immagine salvata', 'Image saved'));
            saveStyle(state);
            return;
        }

        if (act === 'condividi') {
            let blob = readyImage(state);
            const late = !blob;
            if (late) {
                toast(L('Preparo l\'immagine…', 'Preparing the image…'));
                try { blob = await imageFor(state); } catch (e) { fail(); return; }
            }
            const file = new File([blob], RW.cardFileName(data), { type: 'image/png' });
            if (navigator.canShare && navigator.canShare({ files: [file] })) {
                try {
                    await navigator.share({ files: [file], text: L(`Il mio Rewind ${data.edition} su cripsum.com`, `My ${data.edition} Rewind on cripsum.com`) });
                    saveStyle(state);
                } catch (e) {
                    if (e && e.name === 'AbortError') return;
                    // il telefono vuole la condivisione subito dopo il tocco: ora l'immagine e' pronta
                    toast(late ? L('Pronta: tocca di nuovo Condividi', 'Ready: tap Share again') : L('Non riesco ad aprire la condivisione', 'Sharing could not be opened'));
                }
                return;
            }
            // sul computer: si scarica, poi la si carica dove si vuole
            RW.saveBlob(blob, RW.cardFileName(data));
            toast(L('Immagine salvata: ora pubblicala dove vuoi', 'Image saved: now post it wherever you like'));
            saveStyle(state);
        }
    };

    // ?from=<slide> riparte da una slide (comodo per riguardarne una)
    const from = new URLSearchParams(location.search).get('from');
    const fromIdx = from ? player.defs.findIndex((x) => x.id === from) : -1;
    if (fromIdx > 0) {
        player.started = true;
        player.go(fromIdx);
    } else {
        player.go(0);
    }
    document.body.dataset.ready = '1';
})();
