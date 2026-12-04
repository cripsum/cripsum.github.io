/* Shop Godos — Laboratorio (solo staff): effetti al passaggio, schermo intero,
   entrate, sblocco, prova con 60 righe e contatore dei fotogrammi. */
(function () {
    'use strict';
    const en = document.body.dataset.lang === 'en';
    const avatar = document.body.dataset.avatar;

    /* Contatore dei fotogrammi: media degli ultimi 60. */
    const fpsEl = document.getElementById('labFps');
    let frames = [], prev = performance.now();
    const tick = (now) => {
        frames.push(now - prev); prev = now;
        if (frames.length > 60) frames.shift();
        if (frames.length === 60 && Math.round(now / 250) !== tick.last) {
            tick.last = Math.round(now / 250);
            const avg = frames.reduce((a, b) => a + b, 0) / frames.length;
            const worst = Math.max(...frames);
            fpsEl.textContent = `${Math.round(1000 / avg)} fps · ${worst.toFixed(0)} ms max`;
            fpsEl.classList.toggle('is-slow', avg > 20);
            window.__labFps = { avg, worst };
        }
        requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);

    /* Effetti profilo: fermi finche' non ci si passa sopra; clic = schermo intero. */
    document.querySelectorAll('.lab-fx-stage').forEach((stage) => {
        const canvas = stage.querySelector('canvas');
        const name = stage.dataset.fx;
        const seed = +stage.dataset.seed || 7;
        CripsumFx.mount(canvas, name, { seed, still: 5 });
        let handle = null;
        stage.addEventListener('mouseenter', () => { handle = CripsumFx.mount(canvas, name, { seed }); });
        stage.addEventListener('mouseleave', () => { if (handle) handle.destroy(); handle = null; CripsumFx.mount(canvas, name, { seed, still: 5 }); });
        stage.addEventListener('click', () => openFull(name, seed));
    });
    const full = document.getElementById('labFull');
    let fullHandle = null;
    function openFull(name, seed) {
        full.hidden = false;
        fullHandle = CripsumFx.mount(full.querySelector('canvas'), name, { seed });
    }
    document.getElementById('labFullClose').addEventListener('click', () => { if (fullHandle) fullHandle.destroy(); fullHandle = null; full.hidden = true; });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !full.hidden) document.getElementById('labFullClose').click(); });

    /* Entrate: ognuna dentro il suo riquadro; clic per rivederla. */
    CripsumEntrance.ready().then(() => {
        document.querySelectorAll('.lab-ent-stage').forEach((stage, i) => {
            const run = () => CripsumEntrance.play(stage.dataset.ent, { host: stage, card: stage.querySelector('.lab-ent-card'), avatar: stage.querySelector('.cosm-av'), lang: en ? 'en' : 'it' });
            stage.addEventListener('click', run);
            setTimeout(run, 400 + i * 160);
        });
    });

    /* Sblocco. */
    const sound = document.getElementById('labSound');
    sound.checked = CripsumReveal.sound();
    sound.addEventListener('change', () => CripsumReveal.sound(sound.checked));
    const setIcons = ['fa-regular fa-circle', 'fa-solid fa-wand-magic-sparkles', 'fa-solid fa-font', 'fa-solid fa-tag', 'fa-regular fa-id-card'];
    document.querySelectorAll('[data-reveal]').forEach((btn) => btn.addEventListener('click', () => {
        const d = JSON.parse(btn.dataset.reveal);
        CripsumReveal.play({
            rarity: d.rarity, avatar, frame: d.frame, name: d.name, label: d.label,
            sub: d.set ? (en ? `${d.set} pieces · Set badge included` : `${d.set} pezzi · badge del Set incluso`) : (en ? 'Frame · it\'s yours now' : 'Cornice · ora è tua'),
            pieces: d.set ? setIcons.slice(0, d.set).map((icon) => ({ icon })) : [],
            equipLabel: d.set ? (en ? 'Equip the whole Set' : 'Equipaggia intero Set') : (en ? 'Equip now' : 'Equipaggia subito'),
            closeLabel: en ? 'Keep browsing' : 'Continua a guardare',
            skipLabel: en ? 'Click to skip' : 'Clic per saltare',
        });
    }));

    /* 60 righe come in chat con cornici S e nomi leggeri. */
    document.getElementById('labStress').addEventListener('click', () => {
        const list = document.getElementById('labStressList');
        const fr = JSON.parse(list.dataset.frames || '[]');
        const nm = JSON.parse(list.dataset.names || '[]');
        if (!list.hidden) { list.hidden = true; list.innerHTML = ''; return; }
        let html = '';
        for (let i = 0; i < 60; i++) {
            html += `<div class="lab-stress-row">${CripsumCosm.avatar(avatar, 36, fr[i % fr.length])}${CripsumCosm.name('utente' + (i + 1), nm[i % nm.length], { lite: true })}</div>`;
        }
        list.innerHTML = html;
        list.hidden = false;
        CripsumCosm.observe(list);
    });
})();
