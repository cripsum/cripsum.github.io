/**
 * Cripsum™ — GoonLand 2.0: Waifu Quiz v2.5 JS
 * Esperienza personalizzata a 10 step variati:
 *  1. Target (Waifu/Husbando/Qualsiasi) + Intensità (SFW -> NSFW)
 *  2. Multi-selezione fino a 3 tratti iconici (12 archetipi)
 *  3. 3 Slider interattivi di chimica (Dolce↔Dominante, Calma↔Caotica, Romantica↔Teasing)
 *  4. Palette colori capelli (8 swatch reali)
 *  5. Palette colori occhi (6 swatch reali)
 *  6. Acconciatura (6 scelte)
 *  7. Silhouette & presenza (6 scelte)
 *  8. Outfit (6 scelte)
 *  9. Scenario ideale (6 scelte)
 * 10. Green Flag decisiva (6 scelte)
 */
(function () {
    'use strict';

    const lang = document.body.dataset.glLang === 'en' ? 'en' : 'it';
    const isEn = lang === 'en';

    const $ = (id) => document.getElementById(id);
    const quizStage = $('glQuizStage');
    const stepLabel = $('glStepLabel');
    const stepPct = $('glStepPct');
    const progressBar = $('glProgressBar');
    const questionBox = $('glQuestionBox');
    const prevBtn = $('glPrevBtn');
    const nextBtn = $('glNextBtn');
    const resultBox = $('glQuizResult');
    const lightbox = $('glLightbox');
    const lightboxImg = $('glLightboxImg');
    const toastEl = $('glToast');

    if (!quizStage || !questionBox || !resultBox) return;

    const state = {
        target: 'waifu',
        intensity: 'safe',
        traits: [],
        sliders: { dom: 50, chaos: 45, tease: 55 },
        hair: '',
        eyes: '',
        hairstyle: '',
        body: '',
        outfit: '',
        setting: '',
        greenflag: '',
    };

    const TRAITS = [
        { v: 'tsundere',   ico: 'fa-fire',        it: 'Tsundere',          en: 'Tsundere' },
        { v: 'yandere',    ico: 'fa-heart-crack', it: 'Yandere',           en: 'Yandere' },
        { v: 'kuudere',    ico: 'fa-snowflake',   it: 'Kuudere',           en: 'Kuudere' },
        { v: 'oneesan',    ico: 'fa-crown',       it: 'Onee-san / Matura', en: 'Onee-san / Mature' },
        { v: 'tomboy',     ico: 'fa-bolt',        it: 'Tomboy',            en: 'Tomboy' },
        { v: 'goth',       ico: 'fa-moon',        it: 'Goth / Dark',       en: 'Goth / Dark' },
        { v: 'maid',       ico: 'fa-mug-hot',     it: 'Maid',              en: 'Maid' },
        { v: 'kemonomimi', ico: 'fa-cat',         it: 'Neko / Kitsune',    en: 'Neko / Kitsune' },
        { v: 'demon',      ico: 'fa-dragon',      it: 'Demon / Succubus',  en: 'Demon / Succubus' },
        { v: 'elf',        ico: 'fa-wand-sparkles', it: 'Elf / Fantasy',   en: 'Elf / Fantasy' },
        { v: 'gyaru',      ico: 'fa-star',        it: 'Gyaru',             en: 'Gyaru' },
        { v: 'vampire',    ico: 'fa-droplet',     it: 'Vampire',           en: 'Vampire' },
    ];

    const HAIR_SWATCHES = [
        { v: 'black_hair',  hex: 'linear-gradient(135deg,#1d1d26,#09090d)', it: 'Nero corvino',     en: 'Jet Black' },
        { v: 'blonde_hair', hex: 'linear-gradient(135deg,#ffe27a,#e6a825)', it: 'Biondo oro',       en: 'Golden Blonde' },
        { v: 'white_hair',  hex: 'linear-gradient(135deg,#ffffff,#c8d2e0)', it: 'Bianco / Argento', en: 'White / Silver' },
        { v: 'pink_hair',   hex: 'linear-gradient(135deg,#ff8cc6,#ff2d8d)', it: 'Rosa anime',       en: 'Anime Pink' },
        { v: 'red_hair',    hex: 'linear-gradient(135deg,#ff5252,#a80f24)', it: 'Rosso cremisi',    en: 'Crimson Red' },
        { v: 'blue_hair',   hex: 'linear-gradient(135deg,#56b4ff,#1d4ed8)', it: 'Blu notte',        en: 'Midnight Blue' },
        { v: 'purple_hair', hex: 'linear-gradient(135deg,#c084fc,#6d28d9)', it: 'Viola mistico',    en: 'Mystic Purple' },
        { v: 'brown_hair',  hex: 'linear-gradient(135deg,#a97142,#5c3317)', it: 'Castano caldo',    en: 'Warm Brown' },
    ];

    const EYE_SWATCHES = [
        { v: 'red_eyes',      hex: 'linear-gradient(135deg,#ff3b5c,#990024)', it: 'Rosso rubino',  en: 'Ruby Red' },
        { v: 'blue_eyes',     hex: 'linear-gradient(135deg,#38bdf8,#1e40af)', it: 'Blu zaffiro',   en: 'Sapphire Blue' },
        { v: 'green_eyes',    hex: 'linear-gradient(135deg,#4ade80,#15803d)', it: 'Smeraldo',      en: 'Emerald Green' },
        { v: 'yellow_eyes',   hex: 'linear-gradient(135deg,#fde047,#d97706)', it: 'Oro / Ambra',   en: 'Amber Gold' },
        { v: 'purple_eyes',   hex: 'linear-gradient(135deg,#d8b4fe,#7e22ce)', it: 'Viola ametista',en: 'Amethyst' },
        { v: 'heterochromia', hex: 'linear-gradient(135deg,#ff2d8d 50%,#38bdf8 50%)', it: 'Eterocromia', en: 'Heterochromia' },
    ];

    const STEPS = [
        { id: 'setup',     type: 'setup' },
        { id: 'traits',    type: 'traits' },
        { id: 'sliders',   type: 'sliders' },
        { id: 'hair',      type: 'swatch', items: HAIR_SWATCHES,
          it: { q: 'Quale colore di capelli ti conquista subito?', h: 'Usato direttamente per il match visivo dell’artwork.' },
          en: { q: 'Which hair color catches your eye first?', h: 'Directly weighted in your matched artwork.' } },
        { id: 'eyes',      type: 'swatch', items: EYE_SWATCHES,
          it: { q: 'Scegli lo sguardo e il colore degli occhi:', h: 'Il dettaglio che rende indimenticabile il design.' },
          en: { q: 'Pick the eye color and gaze:', h: 'The signature detail that makes a design unforgettable.' } },
        { id: 'hairstyle', type: 'grid3',
          it: { q: 'Acconciatura ideale?', h: 'Come preferisci il taglio dei capelli.' },
          en: { q: 'Ideal hairstyle?', h: 'Pick the hair styling you like most.' },
          opts: [
              { v: 'long_hair',  ico: 'fa-wind',      it: ['Lunghi e fluenti', 'Eleganti e scenografici'], en: ['Long & flowing', 'Graceful and iconic'] },
              { v: 'short_hair', ico: 'fa-scissors',  it: ['Corti / Bob', 'Sbarazzini e moderni'], en: ['Short / Bob', 'Sharp and modern'] },
              { v: 'twintails',  ico: 'fa-sparkles',  it: ['Twintails', 'Classico anime irresistibile'], en: ['Twintails', 'Irresistible anime classic'] },
              { v: 'ponytail',   ico: 'fa-bolt',      it: ['Coda alta', 'Dinamica e magnetica'], en: ['High ponytail', 'Dynamic and sporty'] },
              { v: 'braid',      ico: 'fa-feather',   it: ['Trecce / Ondulati', 'Raffinati e morbidi'], en: ['Braids / Wavy', 'Soft and refined'] },
              { v: 'any',        ico: 'fa-shuffle',   it: ['Sorprendimi', 'Lascia scegliere al motore'], en: ['Surprise me', 'Let the matcher decide'] },
          ] },
        { id: 'body',      type: 'grid3',
          it: { q: 'Che presenza fisica e silhouette preferisci?', h: 'Completa il profilo estetico del personaggio.' },
          en: { q: 'Which silhouette and presence do you prefer?', h: 'Shapes the overall aesthetic of your match.' },
          opts: [
              { v: 'tall',        ico: 'fa-up-long',           it: ['Alta & Slanciata', 'Presenza da protagonista'], en: ['Tall & poised', 'Commanding presence'] },
              { v: 'curvy',       ico: 'fa-fire-flame-curved', it: ['Formosa & Sensuale', 'Curve morbide e impatto'], en: ['Curvy & alluring', 'Bold visual allure'] },
              { v: 'athletic',    ico: 'fa-person-running',    it: ['Atletica & Tonica', 'Agile, energica, decisa'], en: ['Athletic & toned', 'Agile and energetic'] },
              { v: 'petite',      ico: 'fa-heart',             it: ['Minuta & Espressiva', 'Linee delicate e dolci'], en: ['Petite & expressive', 'Delicate, sweet lines'] },
              { v: 'regal',       ico: 'fa-gem',               it: ['Elegante & Regale', 'Portamento impeccabile'], en: ['Regal & graceful', 'Impeccable posture'] },
              { v: 'mysterious',  ico: 'fa-moon',              it: ['Sinuosa & Dark', 'Aura magnetica notturna'], en: ['Dark & hypnotic', 'Nocturnal magnetism'] },
          ] },
        { id: 'outfit',    type: 'grid3',
          it: { q: 'Quale stile d’outfit ti fa voltare subito?', h: 'Guida la scelta dell’abbigliamento nel risultato.' },
          en: { q: 'Which outfit style wins instantly?', h: 'Directly guides clothing tags on your match.' },
          opts: [
              { v: 'uniform',     ico: 'fa-user-tie',  it: ['Uniforme / Tailleur', 'Linee pulite e iconiche'], en: ['Uniform / Suit', 'Crisp iconic styling'] },
              { v: 'dress',       ico: 'fa-vest',      it: ['Abito da sera', 'Seta, nastri e classe'], en: ['Evening dress', 'Silk, ribbons & class'] },
              { v: 'dark_outfit', ico: 'fa-hat-wizard',it: ['Total Black / Calze', 'Choker, pizzo e contrasto'], en: ['Total Black / Lace', 'Choker, thighhighs & edge'] },
              { v: 'maid_outfit', ico: 'fa-mug-hot',   it: ['Maid / Fiocchi', 'Dettagli classici e fascino'], en: ['Maid / Frills', 'Classic charm & ribbons'] },
              { v: 'streetwear',  ico: 'fa-shirt',     it: ['Streetwear / Casual', 'Hoodie, giacche e stile'], en: ['Streetwear / Casual', 'Hoodies, jackets & vibe'] },
              { v: 'provocative', ico: 'fa-fire',      it: ['Audace / Bikini', 'Lingerie, bunny o swimsuit'], en: ['Bold / Bikini', 'Lingerie, bunny or swimsuit'] },
          ] },
        { id: 'setting',   type: 'grid3',
          it: { q: 'Dove vi incontrereste per la prima volta?', h: 'Definisce l’atmosfera e lo sfondo del tuo profilo.' },
          en: { q: 'Where would you meet for the first time?', h: 'Sets the atmosphere and ideal date scenario.' },
          opts: [
              { v: 'neon_city',   ico: 'fa-city',            it: ['Tokyo sotto i neon', 'Pioggia, luci rosa e adrenalina'], en: ['Neon Tokyo night', 'Rain, pink lights & sparks'] },
              { v: 'gothic_hall', ico: 'fa-chess-rook',      it: ['Castello a mezzanotte', 'Luna piena e mistero'], en: ['Midnight castle', 'Full moon & dark allure'] },
              { v: 'rain_cafe',   ico: 'fa-mug-saucer',      it: ['Caffè sotto la pioggia', 'Musica lofi e complicità'], en: ['Rainy cozy café', 'Lofi beats & closeness'] },
              { v: 'festival',    ico: 'fa-wand-sparkles',   it: ['Festival estivo', 'Yukata, lanterne e fuochi'], en: ['Summer festival', 'Yukata, lanterns & fireworks'] },
              { v: 'academy',     ico: 'fa-book-open',       it: ['Biblioteca segreta', 'Silenzio e sguardi complici'], en: ['Secret library', 'Quiet whispers & glances'] },
              { v: 'beach',       ico: 'fa-umbrella-beach',  it: ['Spiaggia al tramonto', 'Vento caldo e luce dorata'], en: ['Sunset beach', 'Warm breeze & golden light'] },
          ] },
        { id: 'greenflag', type: 'grid3',
          it: { q: 'Qual è la green flag definitiva che ti fa cedere?', h: 'Ultimo passo prima di calcolare il tuo profilo.' },
          en: { q: 'What is the ultimate green flag for you?', h: 'Final step before generating your custom profile.' },
          opts: [
              { v: 'rare_smile',  ico: 'fa-face-smile',       it: ['Sorriso solo per te', 'Fredda con tutti, dolce con te'], en: ['Smiles only for you', 'Cool to everyone, warm to you'] },
              { v: 'mind_reader', ico: 'fa-eye',              it: ['Ti legge nel pensiero', 'Capisce tutto con uno sguardo'], en: ['Reads your mind', 'Understands with one glance'] },
              { v: 'banter',      ico: 'fa-comments',         it: ['Botta e risposta', 'Ironia tagliente e sfide continue'], en: ['Razor banter', 'Sharp wit and playful rivalry'] },
              { v: 'devotion',    ico: 'fa-hand-holding-heart', it: ['Devozione assoluta', 'Sei sempre la sua priorità #1'], en: ['Total devotion', 'Always their #1 priority'] },
              { v: 'confidence',  ico: 'fa-crown',            it: ['Sicurezza magnetica', 'Prende in mano la situazione'], en: ['Magnetic confidence', 'Effortlessly takes charge'] },
              { v: 'midnight',    ico: 'fa-bolt',             it: ['Follia alle 3 di notte', 'Zero filtri, avventure improvvise'], en: ['3AM chaos partner', 'Zero filters, pure adventure'] },
          ] },
    ];

    const ARCHETYPES = {
        velvet_sovereign: {
            it: { title: 'Sovrana di Velluto', desc: 'Carisma magnetico, controllo naturale e presenza scenica. Non insegue mai: attira con un solo sguardo.', green: 'Ti protegge e ti fa sentire scelto ogni giorno.', red: 'Pretende la tua attenzione esclusiva.' },
            en: { title: 'Velvet Sovereign', desc: 'Magnetic poise, effortless command and commanding presence. Never chases — draws you in with a glance.', green: 'Fiercely protective and deeply loyal.', red: 'Expects your undivided attention.' },
        },
        crimson_yandere: {
            it: { title: 'Ossessione Cremisi', desc: 'Intensità assoluta e zero mezze misure. Ti osserva da vicino e farebbe follie pur di non lasciarti andare.', green: 'Devozione totale al 100%, non ti tradirebbe mai.', red: 'Controlla chi ti scrive alle 2 di notte.' },
            en: { title: 'Crimson Obsession', desc: 'All-in passion with zero half measures. Watches closely and would burn the world to keep you close.', green: 'Unshakeable 100% devotion.', red: 'Definitely checks who texts you at 2AM.' },
        },
        neon_provocateur: {
            it: { title: 'Provocatrice Neon', desc: 'Ironia fulminea, stile audace e gioco di sguardi continuo. Ti sfida a starle dietro e trasforma tutto in adrenalina.', green: 'Zero noia, complicità elettrica.', red: 'Ti stuzzica fino a farti perdere la calma.' },
            en: { title: 'Neon Provocateur', desc: 'Razor-sharp wit, bold fashion and relentless teasing. Turns every conversation into pure sparks.', green: 'Never a dull second together.', red: 'Loves pushing your buttons just to watch you blush.' },
        },
        midnight_goth: {
            it: { title: 'Musa di Mezzanotte', desc: 'Estetica dark, fascino gotico e profondità emotiva. Dietro l’aura notturna nasconde un lato sorprendentemente tenero.', green: 'Sincera, autentica, odia la superficialità.', red: 'Scompare nei suoi pensieri quando piove.' },
            en: { title: 'Midnight Muse', desc: 'Gothic allure, crisp contrast and deep emotion. Beneath the nocturnal edge lies rare tenderness.', green: 'Deeply genuine and fiercely authentic.', red: 'Gets lost in midnight daydreams.' },
        },
        silver_kuudere: {
            it: { title: 'Eclissi d’Argento', desc: 'Lucida, composta e quasi glaciale all’esterno — ma quando si apre solo con te, ogni gesto vale oro.', green: 'Calma, affidabile e zero drammi inutili.', red: 'Ci mette tempo a dire ad alta voce cosa prova.' },
            en: { title: 'Silver Eclipse', desc: 'Lucid, calm and seemingly cool on the outside — yet when they soften just for you, it hits twice as hard.', green: 'Composed, reliable, zero drama.', red: 'Takes a while to say feelings out loud.' },
        },
        arcane_enchantress: {
            it: { title: 'Incantatrice Arcana', desc: 'Fascino ultraterreno tra mito, magia e mistero. Sembra uscita da un altro mondo — ed è esattamente ciò che ti strega.', green: 'Ti porta fuori dalla routine ogni giorno.', red: 'Ha sempre un segreto in più da nascondere.' },
            en: { title: 'Arcane Enchantress', desc: 'Otherworldly allure straight out of myth and fantasy. Hypnotic, stylish and utterly unforgettable.', green: 'Turns everyday life into an adventure.', red: 'Always keeps one mystery up their sleeve.' },
        },
        spark_tsundere: {
            it: { title: 'Scintilla Tsundere', desc: 'Orgogliosa e pungente a parole, dolcissima nei fatti. Fa finta di non curarsene ma ricorda ogni tuo piccolo dettaglio.', green: 'Cura maniacale nei piccoli gesti.', red: 'Negherà fino alla fine di aver arrossito.' },
            en: { title: 'Spark Tsundere', desc: 'Proud and spiky in words, endlessly soft in actions. Pretends not to care while remembering every detail about you.', green: 'Thoughtful in all the little things.', red: 'Will deny blushing even while glowing red.' },
        },
        pastel_sanctuary: {
            it: { title: 'Rifugio Pastello', desc: 'Calore puro, dolcezza contagiosa e premura costante. Il porto sicuro dove torni sempre con il sorriso.', green: 'Empatia rara e presenza costante.', red: 'Troppo buona per dirti di no.' },
            en: { title: 'Pastel Sanctuary', desc: 'Pure warmth, effortless sweetness and genuine care. Your favorite safe haven after any chaotic day.', green: 'Rare empathy and constant warmth.', red: 'Way too sweet for their own good.' },
        },
        chaos_comet: {
            it: { title: 'Cometa Caotica', desc: 'Imprevedibile, vibrante ed esplosiva. Con lei non sai mai cosa succederà tra 10 minuti — ed è la parte migliore.', green: 'Energia infinita e risate garantite.', red: 'Ti trascina in piani assurdi a mezzanotte.' },
            en: { title: 'Chaos Comet', desc: 'Unpredictable, vibrant and electric. You never know what happens in the next 10 minutes — and you love it.', green: 'Boundless energy and nonstop laughs.', red: 'Drags you into wild midnight plans.' },
        },
    };

    const DATE_LABELS = {
        neon_city:   { it: 'Passeggiata notturna sotto i neon di Tokyo', en: 'Late-night walk under Tokyo neon lights' },
        gothic_hall: { it: 'Ballo segreto in un castello a mezzanotte', en: 'Midnight rendezvous in a gothic hall' },
        rain_cafe:   { it: 'Caffè caldo ascoltando la pioggia', en: 'Warm coffee while listening to the rain' },
        festival:    { it: 'Fuochi d’artificio al festival estivo', en: 'Fireworks at a summer lantern festival' },
        academy:     { it: 'Sguardi complici nella biblioteca vuota', en: 'Quiet glances in a secret library' },
        beach:       { it: 'Tramonto dorato in riva al mare', en: 'Golden sunset walk along the beach' },
    };

    let step = 0;
    let excludeKeys = [];
    let lastProfile = null;
    let autoTimer = null;
    let toastTimer = null;

    function showToast(msg, isErr) {
        if (!toastEl) return;
        toastEl.textContent = msg;
        toastEl.classList.toggle('is-err', !!isErr);
        toastEl.classList.add('is-open');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => toastEl.classList.remove('is-open'), 2600);
    }

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, (c) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
        }[c]));
    }

    function canProceed() {
        const s = STEPS[step];
        if (!s) return false;
        if (s.type === 'setup' || s.type === 'sliders') return true;
        if (s.type === 'traits') return state.traits.length >= 1;
        return Boolean(state[s.id]);
    }

    function updateNavButtons() {
        if (prevBtn) prevBtn.disabled = step === 0;
        if (nextBtn) {
            nextBtn.disabled = !canProceed();
            const span = nextBtn.querySelector('span');
            if (span) {
                span.textContent = step === STEPS.length - 1
                    ? (isEn ? 'Reveal my match' : 'Scopri il mio match')
                    : (isEn ? 'Next' : 'Avanti');
            }
        }
    }

    function renderStep() {
        const s = STEPS[step];
        const total = STEPS.length;
        const pct = Math.round(((step + 1) / total) * 100);
        if (stepLabel) stepLabel.textContent = `${step + 1} / ${total}`;
        if (stepPct) stepPct.textContent = `${pct}%`;
        if (progressBar) progressBar.style.width = `${pct}%`;

        let html = '';

        if (s.type === 'setup') {
            const targets = [
                { v: 'waifu',    ico: 'fa-heart',   it: ['Waifu', 'Match femminile'], en: ['Waifu', 'Female match'] },
                { v: 'husbando', ico: 'fa-bolt',    it: ['Husbando', 'Match maschile'], en: ['Husbando', 'Male match'] },
                { v: 'any',      ico: 'fa-shuffle', it: ['Sorprendimi', 'Qualsiasi genere'], en: ['Surprise me', 'Any gender'] },
            ];
            const ints = [
                { v: 'safe',       ico: 'fa-shield-heart', it: ['SFW Pulito', 'Estetica pura'], en: ['Clean SFW', 'Pure aesthetics'] },
                { v: 'suggestive', ico: 'fa-sparkles',     it: ['Ecchi Soft', 'Sensuale ma soft'], en: ['Soft Ecchi', 'Tastefully spicy'] },
                { v: 'nsfw_soft',  ico: 'fa-pepper-hot',   it: ['Questionable', 'Decisamente spicy'], en: ['Questionable', 'Bold & spicy'] },
                { v: 'explicit',   ico: 'fa-fire',         it: ['NSFW 18+', 'Senza filtri'], en: ['Explicit 18+', 'Unfiltered'] },
            ];
            html = `
                <div class="gl2-q-box">
                    <h2>${isEn ? 'Personalize your match' : 'Personalizza il tuo match'}</h2>
                    <p class="gl2-q-hint">${isEn ? 'Choose who you want to match with and how spicy the final artwork should be.' : 'Scegli chi vuoi incontrare e il livello di intensità dell’artwork finale.'}</p>

                    <div class="gl2-q-group">
                        <span class="gl2-q-label">${isEn ? 'Target' : 'Target'}</span>
                        <div class="gl2-answers gl2-answers--3">
                            ${targets.map((o) => {
                                const p = o[isEn ? 'en' : 'it'];
                                return `<button type="button" class="gl2-ans${state.target === o.v ? ' is-picked' : ''}" data-setup-target="${o.v}">
                                    <span class="gl2-ans__ico"><i class="fa-solid ${o.ico}"></i></span>
                                    <span><strong>${esc(p[0])}</strong><small>${esc(p[1])}</small></span>
                                </button>`;
                            }).join('')}
                        </div>
                    </div>

                    <div class="gl2-q-group">
                        <span class="gl2-q-label">${isEn ? 'Artwork intensity' : 'Intensità risultato'}</span>
                        <div class="gl2-answers">
                            ${ints.map((o) => {
                                const p = o[isEn ? 'en' : 'it'];
                                return `<button type="button" class="gl2-ans${state.intensity === o.v ? ' is-picked' : ''}" data-setup-int="${o.v}">
                                    <span class="gl2-ans__ico"><i class="fa-solid ${o.ico}"></i></span>
                                    <span><strong>${esc(p[0])}</strong><small>${esc(p[1])}</small></span>
                                </button>`;
                            }).join('')}
                        </div>
                    </div>
                </div>
            `;
        } else if (s.type === 'traits') {
            html = `
                <div class="gl2-q-box">
                    <h2>${isEn ? 'Pick up to 3 signature traits' : 'Scegli fino a 3 tratti che ami di più'}</h2>
                    <p class="gl2-q-hint">${isEn ? `Selected: ${state.traits.length} / 3 — combine archetypes to tailor your exact vibe.` : `Selezionati: ${state.traits.length} / 3 — combina gli archetipi per creare il tuo mix ideale.`}</p>
                    <div class="gl2-trait-grid">
                        ${TRAITS.map((t) => `
                            <button type="button" class="gl2-trait-btn${state.traits.includes(t.v) ? ' is-picked' : ''}" data-trait="${t.v}">
                                <i class="fa-solid ${t.ico}"></i>
                                <span>${esc(t[isEn ? 'en' : 'it'])}</span>
                            </button>
                        `).join('')}
                    </div>
                </div>
            `;
        } else if (s.type === 'sliders') {
            const rows = [
                { k: 'dom',   l: isEn ? 'Sweet & Caring' : 'Dolce & Protettiva', r: isEn ? 'Dominant & Bold' : 'Dominante & Audace' },
                { k: 'chaos', l: isEn ? 'Calm & Composed' : 'Calma & Glaciale',  r: isEn ? 'Chaotic & Wild' : 'Caotica & Imprevedibile' },
                { k: 'tease', l: isEn ? 'Romantic & Devoted' : 'Romantica & Devota', r: isEn ? 'Playful & Teasing' : 'Provocante & Teasing' },
            ];
            html = `
                <div class="gl2-q-box">
                    <h2>${isEn ? 'Tune your ideal chemistry' : 'Calibra la chimica ideale'}</h2>
                    <p class="gl2-q-hint">${isEn ? 'Slide each axis to fine-tune personality balance.' : 'Sposta i 3 cursori per bilanciare esattamente il carattere che cerchi.'}</p>
                    <div class="gl2-sliders">
                        ${rows.map((r) => `
                            <div class="gl2-slider-card">
                                <div class="gl2-slider-ends">
                                    <span>${esc(r.l)}</span>
                                    <span id="glSlVal_${r.k}">${state.sliders[r.k]}%</span>
                                    <span>${esc(r.r)}</span>
                                </div>
                                <input type="range" class="gl2-range" min="0" max="100" step="1" value="${state.sliders[r.k]}" data-slider="${r.k}">
                            </div>
                        `).join('')}
                    </div>
                </div>
            `;
        } else if (s.type === 'swatch') {
            const txt = s[isEn ? 'en' : 'it'];
            const picked = state[s.id];
            html = `
                <div class="gl2-q-box">
                    <h2>${esc(txt.q)}</h2>
                    <p class="gl2-q-hint">${esc(txt.h)}</p>
                    <div class="gl2-swatch-grid">
                        ${s.items.map((it) => `
                            <button type="button" class="gl2-swatch-btn${picked === it.v ? ' is-picked' : ''}" data-pick="${it.v}">
                                <span class="gl2-swatch-dot" style="background:${it.hex};"></span>
                                <span>${esc(it[isEn ? 'en' : 'it'])}</span>
                            </button>
                        `).join('')}
                    </div>
                </div>
            `;
        } else {
            const txt = s[isEn ? 'en' : 'it'];
            const picked = state[s.id];
            html = `
                <div class="gl2-q-box">
                    <h2>${esc(txt.q)}</h2>
                    <p class="gl2-q-hint">${esc(txt.h)}</p>
                    <div class="gl2-answers gl2-answers--3">
                        ${s.opts.map((o) => {
                            const p = o[isEn ? 'en' : 'it'];
                            return `
                                <button type="button" class="gl2-ans${picked === o.v ? ' is-picked' : ''}" data-pick="${o.v}">
                                    <span class="gl2-ans__ico"><i class="fa-solid ${o.ico}"></i></span>
                                    <span><strong>${esc(p[0])}</strong><small>${esc(p[1])}</small></span>
                                </button>
                            `;
                        }).join('')}
                    </div>
                </div>
            `;
        }

        questionBox.innerHTML = html;
        updateNavButtons();
    }

    function computeProfile() {
        const dom = state.sliders.dom;
        const chaos = state.sliders.chaos;
        const tease = state.sliders.tease;
        const traits = new Set(state.traits);

        let sweetness = Math.max(12, Math.min(98, Math.round(100 - dom * 0.65 + (traits.has('maid') ? 14 : 0) + (state.greenflag === 'devotion' ? 12 : 0))));
        let dark = Math.max(12, Math.min(98, Math.round(
            28
            + (traits.has('goth') ? 28 : 0)
            + (traits.has('yandere') ? 22 : 0)
            + (traits.has('vampire') ? 24 : 0)
            + (traits.has('demon') ? 20 : 0)
            + (state.outfit === 'dark_outfit' ? 16 : 0)
            + (state.setting === 'gothic_hall' ? 14 : 0)
        )));
        let intensityScore = state.intensity === 'explicit' ? 95 : (state.intensity === 'nsfw_soft' ? 82 : (state.intensity === 'suggestive' ? 68 : 44));

        let key = 'pastel_sanctuary';
        if (traits.has('yandere')) {
            key = 'crimson_yandere';
        } else if (traits.has('elf') || traits.has('demon') || traits.has('vampire')) {
            key = 'arcane_enchantress';
        } else if (traits.has('goth') || dark >= 72) {
            key = 'midnight_goth';
        } else if (traits.has('tsundere')) {
            key = 'spark_tsundere';
        } else if (traits.has('kuudere') || state.hair === 'white_hair') {
            key = 'silver_kuudere';
        } else if (dom >= 68 || traits.has('oneesan')) {
            key = 'velvet_sovereign';
        } else if (chaos >= 70) {
            key = 'chaos_comet';
        } else if (tease >= 66 || traits.has('gyaru')) {
            key = 'neon_provocateur';
        }

        const meta = ARCHETYPES[key][isEn ? 'en' : 'it'];
        const axes = {
            sweetness,
            dominance: dom,
            chaos,
            dark,
            teasing: tease,
            intensity: intensityScore,
        };
        const matchPct = Math.min(99, Math.max(86, Math.round(80 + Math.max(dom, chaos, tease, dark, sweetness) * 0.19)));
        const dateIdea = (DATE_LABELS[state.setting] || DATE_LABELS.neon_city)[isEn ? 'en' : 'it'];

        return { key, title: meta.title, desc: meta.desc, green: meta.green, red: meta.red, dateIdea, match: matchPct, axes };
    }

    async function submitQuiz(isReroll) {
        quizStage.hidden = true;
        resultBox.hidden = false;

        if (!isReroll) {
            excludeKeys = [];
            lastProfile = computeProfile();
        }
        const profile = lastProfile || computeProfile();

        resultBox.innerHTML = `
            <div class="gl2-stage__ph" style="min-height:320px;">
                <i class="fa-solid fa-wand-magic-sparkles fa-spin"></i>
                <strong>${isEn ? 'Matching your personalized profile…' : 'Generazione del tuo match personalizzato…'}</strong>
                <span>${esc(profile.title)}</span>
            </div>
        `;

        try {
            const res = await fetch('/api/goonland/quiz.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ answers: state, exclude: excludeKeys, lang }),
            });
            const data = await res.json();
            if (!res.ok || !data.ok || !data.result) {
                throw new Error(data.error || (isEn ? 'Match failed.' : 'Errore durante il match.'));
            }
            if (data.result.item_key) excludeKeys.push(data.result.item_key);
            renderResult(profile, data.result);
        } catch (err) {
            resultBox.innerHTML = `
                <div class="gl2-stage__ph" style="min-height:260px;">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    <strong>${esc(err.message)}</strong>
                    <div class="gl2-actions">
                        <button type="button" class="gl2-btn gl2-btn--pink" id="glQuizRetryBtn">
                            <i class="fa-solid fa-rotate-right"></i> ${isEn ? 'Retry' : 'Riprova'}
                        </button>
                        <button type="button" class="gl2-btn" id="glQuizBackEditBtn">
                            <i class="fa-solid fa-arrow-left"></i> ${isEn ? 'Back to quiz' : 'Torna alle domande'}
                        </button>
                    </div>
                </div>
            `;
            $('glQuizRetryBtn')?.addEventListener('click', () => submitQuiz(isReroll));
            $('glQuizBackEditBtn')?.addEventListener('click', () => {
                resultBox.hidden = true;
                quizStage.hidden = false;
                renderStep();
            });
        }
    }

    function renderResult(profile, res) {
        const AXIS_LABELS = isEn
            ? [
                ['sweetness', 'Sweetness'],
                ['dominance', 'Dominance'],
                ['chaos', 'Chaos'],
                ['dark', 'Dark Allure'],
                ['teasing', 'Teasing'],
                ['intensity', 'Intensity'],
            ]
            : [
                ['sweetness', 'Dolcezza'],
                ['dominance', 'Dominanza'],
                ['chaos', 'Caos'],
                ['dark', 'Fascino Dark'],
                ['teasing', 'Teasing'],
                ['intensity', 'Intensità'],
            ];

        const axesHtml = AXIS_LABELS.map(([k, lbl]) => {
            const val = profile.axes[k] ?? 50;
            return `
                <div class="gl2-axis">
                    <span>${esc(lbl)}</span>
                    <div class="gl2-axis-bar"><i style="width:${val}%"></i></div>
                    <b>${val}%</b>
                </div>
            `;
        }).join('');

        const traitChips = state.traits.map((tv) => {
            const found = TRAITS.find((t) => t.v === tv);
            return found ? `<span class="gl2-stat-chip"><i class="fa-solid ${found.ico}"></i> ${esc(found[isEn ? 'en' : 'it'])}</span>` : '';
        }).join('');

        const matchedTags = Array.isArray(res.matched_tags) && res.matched_tags.length
            ? res.matched_tags.map((t) => `<span class="gl2-stat-chip">#${esc(t.replace(/_/g, ' '))}</span>`).join('')
            : '';

        const dlUrl = `/api/goonland/generate.php?action=download&url=${encodeURIComponent(res.full_image || res.image)}`;

        resultBox.innerHTML = `
            <div class="gl2-qres">
                <div class="gl2-qres__art">
                    <img id="glQuizResImg" src="${esc(res.image)}" alt="${esc(profile.title)}" referrerpolicy="no-referrer" style="cursor:zoom-in;">
                    <span class="gl2-stage__badge">${esc(res.provider || 'GoonLand')} · ${esc(res.rating || 'S')}</span>
                </div>
                <div>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:.6rem;flex-wrap:wrap;">
                        <h2 style="margin:0;font-size:clamp(1.55rem,3vw,2.05rem);font-weight:700;">${esc(profile.title)}</h2>
                        <span class="gl2-stat-chip"><i class="fa-solid fa-heart"></i> <b>${profile.match}%</b> ${isEn ? 'match' : 'compatibilità'}</span>
                    </div>
                    <p style="margin:.45rem 0 0;color:var(--gl-text-2);font-size:.92rem;line-height:1.55;">${esc(profile.desc)}</p>

                    <div class="gl2-axes">${axesHtml}</div>

                    <div class="gl2-flags">
                        <div class="gl2-flag-box">
                            <strong><i class="fa-solid fa-circle-check" style="color:var(--gl-ok);"></i> Green Flag</strong>
                            ${esc(profile.green)}
                        </div>
                        <div class="gl2-flag-box">
                            <strong><i class="fa-solid fa-triangle-exclamation" style="color:var(--gl-pink-hi);"></i> Red Flag</strong>
                            ${esc(profile.red)}
                        </div>
                    </div>

                    <div style="font-size:.82rem;color:var(--gl-text-2);margin-bottom:.7rem;">
                        <i class="fa-solid fa-location-dot" style="color:var(--gl-pink-hi);margin-right:5px;"></i>
                        <b style="color:var(--gl-text);">${isEn ? 'Ideal date:' : 'Appuntamento ideale:'}</b> ${esc(profile.dateIdea)}
                    </div>

                    ${(traitChips || matchedTags) ? `<div class="gl2-home-stats" style="margin:.35rem 0 0;">${traitChips}${matchedTags}</div>` : ''}

                    <div class="gl2-actions" style="margin-top:1.15rem;">
                        <button type="button" class="gl2-btn gl2-btn--pink" id="glQuizReroll">
                            <i class="fa-solid fa-shuffle"></i> ${isEn ? 'Another artwork' : 'Altra immagine'}
                        </button>
                        <button type="button" class="gl2-btn" id="glQuizShareChat">
                            <i class="fa-solid fa-comments"></i> ${isEn ? 'Share in Chat' : 'Condividi in Chat'}
                        </button>
                        <button type="button" class="gl2-btn gl2-btn--sm" id="glQuizCopyLink">
                            <i class="fa-solid fa-link"></i> ${isEn ? 'Copy link' : 'Copia link'}
                        </button>
                        <a class="gl2-btn gl2-btn--sm" href="${esc(dlUrl)}">
                            <i class="fa-solid fa-download"></i> Download
                        </a>
                        ${res.post_url ? `<a class="gl2-btn gl2-btn--sm gl2-btn--ghost" href="${esc(res.post_url)}" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-up-right-from-square"></i> ${isEn ? 'Source' : 'Fonte'}</a>` : ''}
                        <button type="button" class="gl2-btn gl2-btn--sm gl2-btn--ghost" id="glQuizRestart">
                            <i class="fa-solid fa-rotate-left"></i> ${isEn ? 'Retake quiz' : 'Rifai il quiz'}
                        </button>
                    </div>
                </div>
            </div>
        `;

        const resImg = $('glQuizResImg');
        if (resImg && lightbox && lightboxImg) {
            resImg.addEventListener('click', () => {
                lightboxImg.src = res.image;
                lightbox.hidden = false;
            });
        }

        $('glQuizReroll')?.addEventListener('click', () => submitQuiz(true));

        $('glQuizCopyLink')?.addEventListener('click', async () => {
            const url = `${window.location.origin}/${lang}/goonland/anime-girl-quiz?result=${encodeURIComponent(profile.key)}&match=${profile.match}`;
            try {
                await navigator.clipboard.writeText(url);
                showToast(isEn ? 'Share link copied!' : 'Link copiato negli appunti!');
            } catch (_) {
                showToast(isEn ? 'Copy failed.' : 'Impossibile copiare.', true);
            }
        });

        $('glQuizShareChat')?.addEventListener('click', async (e) => {
            const btn = e.currentTarget;
            btn.disabled = true;
            try {
                const r = await fetch('/api/goonland/quiz.php?action=share', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        title: profile.title,
                        match: profile.match,
                        archetype: profile.key,
                        lang,
                    }),
                });
                const d = await r.json();
                if (!r.ok || !d.ok) throw new Error(d.error || 'Error');
                btn.classList.add('is-done');
                showToast(d.message || (isEn ? 'Shared!' : 'Condiviso in Chat!'));
            } catch (err) {
                btn.disabled = false;
                showToast(err.message || 'Error', true);
            }
        });

        $('glQuizRestart')?.addEventListener('click', () => {
            state.traits = [];
            state.hair = '';
            state.eyes = '';
            state.hairstyle = '';
            state.body = '';
            state.outfit = '';
            state.setting = '';
            state.greenflag = '';
            step = 0;
            excludeKeys = [];
            resultBox.hidden = true;
            quizStage.hidden = false;
            renderStep();
        });
    }

    // Event delegation nel box domande
    questionBox.addEventListener('click', (e) => {
        const tBtn = e.target.closest('[data-setup-target]');
        if (tBtn) {
            state.target = tBtn.dataset.setupTarget;
            questionBox.querySelectorAll('[data-setup-target]').forEach((b) => b.classList.toggle('is-picked', b === tBtn));
            updateNavButtons();
            return;
        }
        const iBtn = e.target.closest('[data-setup-int]');
        if (iBtn) {
            state.intensity = iBtn.dataset.setupInt;
            questionBox.querySelectorAll('[data-setup-int]').forEach((b) => b.classList.toggle('is-picked', b === iBtn));
            updateNavButtons();
            return;
        }
        const trBtn = e.target.closest('[data-trait]');
        if (trBtn) {
            const val = trBtn.dataset.trait;
            const idx = state.traits.indexOf(val);
            if (idx >= 0) {
                state.traits.splice(idx, 1);
            } else if (state.traits.length < 3) {
                state.traits.push(val);
            } else {
                showToast(isEn ? 'You can pick up to 3 traits.' : 'Puoi scegliere massimo 3 tratti.', true);
                return;
            }
            renderStep();
            return;
        }
        const pBtn = e.target.closest('[data-pick]');
        if (pBtn) {
            const s = STEPS[step];
            state[s.id] = pBtn.dataset.pick;
            questionBox.querySelectorAll('[data-pick]').forEach((b) => b.classList.toggle('is-picked', b === pBtn));
            updateNavButtons();
            clearTimeout(autoTimer);
            autoTimer = setTimeout(() => {
                if (step < STEPS.length - 1) {
                    step++;
                    renderStep();
                } else {
                    submitQuiz(false);
                }
            }, 220);
        }
    });

    questionBox.addEventListener('input', (e) => {
        const range = e.target.closest('[data-slider]');
        if (!range) return;
        const k = range.dataset.slider;
        state.sliders[k] = Number(range.value);
        const out = $(`glSlVal_${k}`);
        if (out) out.textContent = `${range.value}%`;
    });

    prevBtn?.addEventListener('click', () => {
        clearTimeout(autoTimer);
        if (step > 0) {
            step--;
            renderStep();
        }
    });

    nextBtn?.addEventListener('click', () => {
        clearTimeout(autoTimer);
        if (!canProceed()) return;
        if (step < STEPS.length - 1) {
            step++;
            renderStep();
        } else {
            submitQuiz(false);
        }
    });

    if (lightbox && lightboxImg) {
        lightbox.addEventListener('click', () => {
            lightbox.hidden = true;
            lightboxImg.src = '';
        });
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && lightbox && !lightbox.hidden) {
            lightbox.hidden = true;
            if (lightboxImg) lightboxImg.src = '';
            return;
        }
        if (quizStage.hidden) return;
        if (e.target && /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName)) return;
        if (e.key === 'ArrowLeft' && step > 0) {
            clearTimeout(autoTimer);
            step--;
            renderStep();
        } else if (e.key === 'Enter' && canProceed()) {
            clearTimeout(autoTimer);
            if (step < STEPS.length - 1) {
                step++;
                renderStep();
            } else {
                submitQuiz(false);
            }
        }
    });

    renderStep();
})();
