/**
 * Cripsum™ — GoonLand 2.0: Waifu Quiz JS
 * 10 domande multi-tratto, 5 assi di personalità, 14 archetipi,
 * matching preciso multi-tag, reroll posa, share Chat Globale e link copiabile.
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
    const toastEl = $('glToast');

    if (!quizStage || !questionBox || !resultBox) return;

    const QUESTIONS = [
        {
            key: 'type',
            it: { q: 'Che energia cerchi prima di tutto?', h: 'La prima impressione che ti cattura subito.' },
            en: { q: 'What energy pulls you in first?', h: 'The instant aura that catches your eye.' },
            opts: [
                { v: 'sweet',      ico: 'fa-heart',       it: ['Dolce e affettuosa', 'Calorosa, rassicurante, piena di attenzioni'], en: ['Sweet & warm', 'Caring, cozy, full of affection'] },
                { v: 'dominant',   ico: 'fa-crown',       it: ['Dominante e sicura', 'Sguardo magnetico, comando naturale'], en: ['Dominant & bold', 'Magnetic gaze, effortless command'] },
                { v: 'chaotic',    ico: 'fa-bolt',        it: ['Caotica e imprevedibile', 'Zero noia, energia pura'], en: ['Chaotic & wild', 'Zero boredom, pure sparks'] },
                { v: 'mysterious', ico: 'fa-moon',        it: ['Misteriosa e glaciale', 'Elegante, riservata, tutta da scoprire'], en: ['Mysterious & cool', 'Poised, enigmatic, magnetic'] },
            ],
        },
        {
            key: 'control',
            it: { q: 'Che dinamica preferisci tra voi due?', h: 'Chi guida il ritmo della conversazione.' },
            en: { q: 'What dynamic do you prefer?', h: 'Who sets the pace between you two.' },
            opts: [
                { v: 'lead',   ico: 'fa-compass',        it: ['Prendo io l’iniziativa', 'Mi piace guidare e proteggere'], en: ['I take the lead', 'I like guiding and protecting'] },
                { v: 'follow', ico: 'fa-wand-sparkles',  it: ['Lascio fare a lei', 'Adoro quando detta le regole'], en: ['She takes charge', 'Love when she sets the rules'] },
                { v: 'equal',  ico: 'fa-scale-balanced', it: ['Alla pari', 'Complicità e sintonia perfetta'], en: ['Equal partners', 'Balanced chemistry and rhythm'] },
                { v: 'tease',  ico: 'fa-face-grin-wink', it: ['Sfida e provocazione', 'Botta e risposta costante'], en: ['Playful teasing', 'Constant banter and mind games'] },
            ],
        },
        {
            key: 'personality',
            it: { q: 'Quale classico archetipo anime ti conquista?', h: 'Quello a cui cedi ogni volta.' },
            en: { q: 'Which classic anime archetype wins you over?', h: 'The one you fall for every single time.' },
            opts: [
                { v: 'caring',   ico: 'fa-sun',          it: ['Deredere / Protettiva', 'Sempre presente e luminosa'], en: ['Deredere / Caring', 'Warm, supportive and radiant'] },
                { v: 'tsundere', ico: 'fa-fire',         it: ['Tsundere', 'Finta dura fuori, tenera dentro'], en: ['Tsundere', 'Spiky outside, soft inside'] },
                { v: 'yandere',  ico: 'fa-heart-crack',  it: ['Yandere', 'Ossessiva, intensa, tutta per te'], en: ['Yandere', 'Obsessive, intense, all yours'] },
                { v: 'kuudere',  ico: 'fa-snowflake',    it: ['Kuudere', 'Calma, lucida, rara nel mostrare emozioni'], en: ['Kuudere', 'Composed, calm, rare smiles'] },
            ],
        },
        {
            key: 'vibe',
            it: { q: 'Quale atmosfera visiva ti attrae di più?', h: 'Luci, colori e mood generale.' },
            en: { q: 'Which visual atmosphere draws you in?', h: 'Lighting, palette, and overall mood.' },
            opts: [
                { v: 'cute',    ico: 'fa-sparkles',      it: ['Pastello e kawaii', 'Morbida, luminosa, irresistibile'], en: ['Pastel & kawaii', 'Soft, bright, adorable'] },
                { v: 'dark',    ico: 'fa-skull',         it: ['Dark e notturna', 'Ombre, contrasto, fascino gotico'], en: ['Dark & nocturnal', 'Shadows, contrast, gothic allure'] },
                { v: 'elegant', ico: 'fa-gem',           it: ['Elegante e regale', 'Classe assoluta, dettagli curati'], en: ['Elegant & regal', 'Pure poise and refined details'] },
                { v: 'chaotic', ico: 'fa-champagne-glasses', it: ['Pop e ribelle', 'Espressiva, sfacciata, vivace'], en: ['Pop & rebellious', 'Expressive, bold, electric'] },
            ],
        },
        {
            key: 'relationship',
            it: { q: 'Come vorresti che ti trattasse?', h: 'Il suo modo di dimostrare interesse.' },
            en: { q: 'How should she treat you?', h: 'Her signature way of showing affection.' },
            opts: [
                { v: 'devoted', ico: 'fa-hand-holding-heart', it: ['Devota e fedele', 'Sei sempre la sua priorità'], en: ['Devoted & loyal', 'You are always her priority'] },
                { v: 'playful', ico: 'fa-dice',               it: ['Giocosa e ironica', 'Ride, stuzzica e ti sorprende'], en: ['Playful & witty', 'Teases, jokes and surprises you'] },
                { v: 'intense', ico: 'fa-flame',              it: ['Intensa e possessiva', 'Sguardi fissi, zero mezze misure'], en: ['Intense & possessive', 'All-in passion, no half measures'] },
                { v: 'distant', ico: 'fa-feather',            it: ['Sottile e raffinata', 'Pochi gesti, ma indimenticabili'], en: ['Subtle & refined', 'Rare gestures that hit deep'] },
            ],
        },
        {
            key: 'style',
            it: { q: 'Scegli l’estetica che preferisci:', h: 'Influenza direttamente il match dell’artwork.' },
            en: { q: 'Pick your favorite aesthetic:', h: 'Directly shapes your matched artwork.' },
            opts: [
                { v: 'maid',    ico: 'fa-mug-hot',       it: ['Maid / Classica', 'Fiocchi, grembiule e fascino timeless'], en: ['Maid / Classic', 'Frills, ribbons and timeless charm'] },
                { v: 'goth',    ico: 'fa-crow',          it: ['Goth / Lolita Dark', 'Nero profondo, pizzi e mistero'], en: ['Goth / Dark Lolita', 'Deep black, lace and allure'] },
                { v: 'gyaru',   ico: 'fa-star',          it: ['Gyaru / Trendy', 'Stile audace, sicurezza e glamour'], en: ['Gyaru / Trendy', 'Bold fashion, confidence and glam'] },
                { v: 'fantasy', ico: 'fa-dragon',        it: ['Fantasy / Demon / Elf', 'Corna, ali, orecchie e magia'], en: ['Fantasy / Demon / Elf', 'Horns, wings, ears and magic'] },
            ],
        },
        {
            key: 'body',
            it: { q: 'Quale silhouette preferisci?', h: 'Un dettaglio chiave del design del personaggio.' },
            en: { q: 'Which character silhouette do you prefer?', h: 'A key detail in character design.' },
            opts: [
                { v: 'tall',        ico: 'fa-up-long',        it: ['Alta e slanciata', 'Presenza scenica da onee-san'], en: ['Tall & poised', 'Commanding onee-san presence'] },
                { v: 'short_adult', ico: 'fa-heart',          it: ['Minuta ed espressiva', 'Linee delicate e sguardo dolce'], en: ['Petite & expressive', 'Delicate lines and sweet vibe'] },
                { v: 'curvy',       ico: 'fa-fire-flame-curved', it: ['Formosa e sensuale', 'Curve morbide e impatto visivo'], en: ['Curvy & alluring', 'Soft curves and striking appeal'] },
                { v: 'athletic',    ico: 'fa-person-running', it: ['Atletica e dinamica', 'Tonica, agile, sempre pronta'], en: ['Athletic & dynamic', 'Toned, agile, full of energy'] },
            ],
        },
        {
            key: 'hair',
            it: { q: 'Colore di capelli ideale?', h: 'Il tratto più riconoscibile dell’immagine.' },
            en: { q: 'Ideal hair color?', h: 'One of the strongest visual match signals.' },
            opts: [
                { v: 'black_hair',   ico: 'fa-circle',   it: ['Neri corvini', 'Eleganti, lucidi, magnetici'], en: ['Jet black', 'Sleek, glossy, magnetic'] },
                { v: 'blonde_hair',  ico: 'fa-sun',      it: ['Biondi / Dorati', 'Luminosi e impossibili da ignorare'], en: ['Blonde / Golden', 'Bright and impossible to miss'] },
                { v: 'white_hair',   ico: 'fa-snowflake', it: ['Bianchi / Argento', 'Eterei, rari e iconici'], en: ['White / Silver', 'Ethereal, rare and iconic'] },
                { v: 'colored_hair', ico: 'fa-palette',  it: ['Rosa / Colorati', 'Stile anime puro, vibrante'], en: ['Pink / Vibrant', 'Pure anime pop palette'] },
            ],
        },
        {
            key: 'outfit',
            it: { q: 'Che outfit ti fa girare subito?', h: 'Lo stile dell’abbigliamento nell’artwork.' },
            en: { q: 'Which outfit catches your eye instantly?', h: 'Guides the clothing tags on your match.' },
            opts: [
                { v: 'uniform',     ico: 'fa-user-tie',  it: ['Uniforme / Tailleur', 'Linee pulite e stile iconico'], en: ['Uniform / Suit', 'Crisp lines and iconic styling'] },
                { v: 'dress',       ico: 'fa-vest',      it: ['Abito elegante', 'Seta, nastri e femminilità'], en: ['Elegant dress', 'Silk, ribbons and grace'] },
                { v: 'dark_outfit', ico: 'fa-hat-wizard', it: ['Total Black / Calze alte', 'Stile dark irresistibile'], en: ['Total Black / Thighhighs', 'Irresistible dark styling'] },
                { v: 'provocative', ico: 'fa-fire',      it: ['Audace / Provocante', 'Lingerie, bikini o bunny suit'], en: ['Bold / Provocative', 'Lingerie, bikini or bunny suit'] },
            ],
        },
        {
            key: 'intensity',
            it: { q: 'Livello di intensità del risultato?', h: 'Scegli quanto spinto dev’essere l’artwork finale.' },
            en: { q: 'Result intensity level?', h: 'Choose how spicy the final matched artwork should be.' },
            opts: [
                { v: 'safe',       ico: 'fa-shield-heart', it: ['SFW Pulito', 'Estetica pura e sicura'], en: ['Clean SFW', 'Pure aesthetics, fully safe'] },
                { v: 'suggestive', ico: 'fa-sparkles',     it: ['Ecchi Soft', 'Sensuale ma raffinato'], en: ['Soft Ecchi', 'Sensual yet tasteful'] },
                { v: 'nsfw_soft',  ico: 'fa-pepper-hot',   it: ['Spicy / Questionable', 'Decisamente provocante'], en: ['Spicy / Questionable', 'Bold and suggestive'] },
                { v: 'explicit',   ico: 'fa-fire',         it: ['NSFW Explicit', 'Senza filtri (18+)'], en: ['Explicit NSFW', 'Unfiltered (18+)'] },
            ],
        },
    ];

    const ARCHETYPES = {
        velvet_empress: {
            it: { title: 'Imperatrice di Velluto', desc: 'Carisma magnetico, controllo naturale ed eleganza notturna. Non alza mai la voce: le basta uno sguardo.' },
            en: { title: 'Velvet Empress', desc: 'Magnetic poise, effortless control and nocturnal elegance. She never raises her voice — one glance is enough.' },
        },
        crimson_yandere: {
            it: { title: 'Ossessione Cremisi', desc: 'Amore totale, zero vie di mezzo. Ti osserva da vicino e brucerebbe il mondo pur di tenerti al suo fianco.' },
            en: { title: 'Crimson Obsession', desc: 'All-consuming devotion with zero half measures. Intense, fiercely loyal, and completely fixated on you.' },
        },
        neon_tease: {
            it: { title: 'Provocatrice Neon', desc: 'Botta e risposta fulminei, sorriso complice e stile audace. Ti sfida a starle dietro — e adori il gioco.' },
            en: { title: 'Neon Tease', desc: 'Razor-sharp banter, playful smirk and bold fashion. She dares you to keep up — and you love every second.' },
        },
        pastel_angel: {
            it: { title: 'Angelo Pastello', desc: 'Calore puro, premura costante e dolcezza contagiosa. Il rifugio perfetto dopo qualsiasi giornata caotica.' },
            en: { title: 'Pastel Angel', desc: 'Pure warmth, genuine care and effortless sweetness. Your favorite safe haven after any chaotic day.' },
        },
        midnight_goth: {
            it: { title: 'Musa di Mezzanotte', desc: 'Pizzi neri, aura misteriosa e sensibilità nascosta. Dietro lo sguardo glaciale batte una passione intensa.' },
            en: { title: 'Midnight Muse', desc: 'Dark lace, nocturnal aura and hidden depth. Beneath her composed gaze burns rare intensity.' },
        },
        celestial_kuudere: {
            it: { title: 'Regina d’Argento', desc: 'Calma, lucida, imperturbabile — ma quando si scioglie solo per te, quel sorriso vale più di mille parole.' },
            en: { title: 'Silver Sovereign', desc: 'Cool, lucid and composed — yet when she softens exclusively for you, one smile beats a thousand words.' },
        },
        spark_tsundere: {
            it: { title: 'Scintilla Tsundere', desc: 'Orgogliosa e pungente a parole, dolcissima nei fatti. Ti fa impazzire prima di ammettere quanto tiene a te.' },
            en: { title: 'Spark Tsundere', desc: 'Proud and sharp-tongued in words, endlessly sweet in deeds. Loves keeping you guessing before softening.' },
        },
        arcane_enchantress: {
            it: { title: 'Incantatrice Arcana', desc: 'Fascino ultraterreno tra mito e fantasia. Elegante, magnetica e fuori dal comune.' },
            en: { title: 'Arcane Enchantress', desc: 'Otherworldly charm straight out of myth and fantasy. Hypnotic, stylish and unforgettable.' },
        },
        royal_maid: {
            it: { title: 'Dama Devota', desc: 'Precisione, classe e dedizione impeccabile. Sa esattamente cosa vuoi ancora prima che tu lo chieda.' },
            en: { title: 'Devoted Dame', desc: 'Poise, elegance and impeccable devotion. Knows what you want before you even say a word.' },
        },
        chaos_gremlin: {
            it: { title: 'Energia Caotica', desc: 'Imprevedibile, brillante e irresistibilmente folle. Ogni minuto insieme è una sorpresa.' },
            en: { title: 'Chaotic Spark', desc: 'Unpredictable, vibrant and irresistibly wild. Every single minute together is pure adrenaline.' },
        },
    };

    const AXIS_LABELS = isEn
        ? [
            ['sweetness', 'Sweetness'],
            ['dominance', 'Dominance'],
            ['chaos', 'Chaos'],
            ['dark', 'Dark Vibe'],
            ['teasing', 'Teasing'],
        ]
        : [
            ['sweetness', 'Dolcezza'],
            ['dominance', 'Dominanza'],
            ['chaos', 'Caos'],
            ['dark', 'Estetica Dark'],
            ['teasing', 'Teasing'],
        ];

    const answers = {};
    let step = 0;
    let excludeKeys = [];
    let lastResult = null;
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

    function computeProfile() {
        const axes = { sweetness: 38, dominance: 35, chaos: 32, dark: 30, teasing: 35 };
        const add = (k, v) => { axes[k] = Math.max(8, Math.min(98, axes[k] + v)); };

        if (answers.type === 'sweet')      { add('sweetness', 34); add('dark', -12); }
        if (answers.type === 'dominant')   { add('dominance', 36); add('teasing', 12); }
        if (answers.type === 'chaotic')    { add('chaos', 38); add('teasing', 16); }
        if (answers.type === 'mysterious') { add('dark', 32); add('dominance', 12); }

        if (answers.control === 'follow')  { add('dominance', 24); }
        if (answers.control === 'lead')    { add('sweetness', 14); add('dominance', -10); }
        if (answers.control === 'tease')   { add('teasing', 28); add('chaos', 12); }
        if (answers.control === 'equal')   { add('sweetness', 10); }

        if (answers.personality === 'caring')   { add('sweetness', 26); }
        if (answers.personality === 'tsundere') { add('teasing', 24); add('sweetness', 8); }
        if (answers.personality === 'yandere')  { add('dark', 26); add('dominance', 20); add('chaos', 18); }
        if (answers.personality === 'kuudere')  { add('dark', 16); add('chaos', -14); }

        if (answers.vibe === 'cute')    { add('sweetness', 22); add('dark', -10); }
        if (answers.vibe === 'dark')    { add('dark', 30); }
        if (answers.vibe === 'elegant') { add('dominance', 14); add('chaos', -10); }
        if (answers.vibe === 'chaotic') { add('chaos', 26); add('teasing', 14); }

        if (answers.relationship === 'devoted') { add('sweetness', 18); }
        if (answers.relationship === 'playful') { add('teasing', 20); add('chaos', 12); }
        if (answers.relationship === 'intense') { add('dominance', 16); add('dark', 12); }
        if (answers.relationship === 'distant') { add('dark', 14); add('sweetness', -8); }

        if (answers.style === 'goth')    add('dark', 22);
        if (answers.style === 'maid')    add('sweetness', 14);
        if (answers.style === 'gyaru')   add('teasing', 18);
        if (answers.style === 'fantasy') add('dark', 10);

        // Scegli archetipo coerente
        let key = 'pastel_angel';
        if (answers.personality === 'yandere') {
            key = 'crimson_yandere';
        } else if (answers.style === 'fantasy' && (axes.dark >= 55 || answers.vibe === 'elegant')) {
            key = 'arcane_enchantress';
        } else if (answers.style === 'goth' || (axes.dark >= 74 && axes.dominance < 76)) {
            key = 'midnight_goth';
        } else if (axes.dominance >= 70) {
            key = 'velvet_empress';
        } else if (answers.personality === 'tsundere') {
            key = 'spark_tsundere';
        } else if (answers.personality === 'kuudere' || answers.hair === 'white_hair') {
            key = 'celestial_kuudere';
        } else if (axes.chaos >= 72) {
            key = 'chaos_gremlin';
        } else if (axes.teasing >= 68 || answers.style === 'gyaru') {
            key = 'neon_tease';
        } else if (answers.style === 'maid') {
            key = 'royal_maid';
        } else {
            key = 'pastel_angel';
        }

        const meta = ARCHETYPES[key][isEn ? 'en' : 'it'];
        const topAxis = Math.max(...Object.values(axes));
        const matchPct = Math.min(99, Math.max(84, Math.round(78 + topAxis * 0.21)));

        return { key, title: meta.title, desc: meta.desc, match: matchPct, axes };
    }

    function renderQuestion() {
        const q = QUESTIONS[step];
        const total = QUESTIONS.length;
        const pct = Math.round(((step + 1) / total) * 100);
        if (stepLabel) stepLabel.textContent = `${step + 1} / ${total}`;
        if (stepPct) stepPct.textContent = `${pct}%`;
        if (progressBar) progressBar.style.width = `${pct}%`;

        const txt = q[isEn ? 'en' : 'it'];
        const picked = answers[q.key] || '';

        questionBox.innerHTML = `
            <div class="gl2-q-box" key="${step}">
                <h2>${esc(txt.q)}</h2>
                <p class="gl2-q-hint">${esc(txt.h)}</p>
                <div class="gl2-answers">
                    ${q.opts.map((o, idx) => {
                        const pair = o[isEn ? 'en' : 'it'];
                        return `
                            <button type="button" class="gl2-ans${picked === o.v ? ' is-picked' : ''}" data-opt="${esc(o.v)}" data-idx="${idx}">
                                <span class="gl2-ans__ico"><i class="fa-solid ${esc(o.ico)}"></i></span>
                                <span>
                                    <strong>${esc(pair[0])}</strong>
                                    <small>${esc(pair[1])}</small>
                                </span>
                            </button>
                        `;
                    }).join('')}
                </div>
            </div>
        `;

        if (prevBtn) prevBtn.disabled = step === 0;
        if (nextBtn) {
            nextBtn.disabled = !picked;
            const span = nextBtn.querySelector('span');
            if (span) {
                span.textContent = step === total - 1
                    ? (isEn ? 'Reveal match' : 'Scopri il match')
                    : (isEn ? 'Next' : 'Avanti');
            }
        }
    }

    function selectOption(val, autoAdvance) {
        const q = QUESTIONS[step];
        answers[q.key] = val;
        questionBox.querySelectorAll('.gl2-ans').forEach((b) => {
            b.classList.toggle('is-picked', b.dataset.opt === val);
        });
        if (nextBtn) nextBtn.disabled = false;

        if (autoAdvance) {
            clearTimeout(autoTimer);
            autoTimer = setTimeout(() => {
                if (step < QUESTIONS.length - 1) {
                    step++;
                    renderQuestion();
                } else {
                    submitQuiz(false);
                }
            }, 210);
        }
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
                <strong>${isEn ? 'Matching your ideal archetype…' : 'Cerchiamo il match perfetto per il tuo profilo…'}</strong>
                <span>${esc(profile.title)}</span>
            </div>
        `;

        try {
            const res = await fetch('/api/goonland/quiz.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ answers, exclude: excludeKeys, lang }),
            });
            const data = await res.json();
            if (!res.ok || !data.ok || !data.result) {
                throw new Error(data.error || (isEn ? 'Match failed.' : 'Errore durante il match.'));
            }
            lastResult = data.result;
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
                renderQuestion();
            });
        }
    }

    function renderResult(profile, res) {
        const matchedTags = Array.isArray(res.matched_tags) && res.matched_tags.length
            ? res.matched_tags.map((t) => `<span class="gl2-stat-chip">#${esc(t.replace(/_/g, ' '))}</span>`).join('')
            : '';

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

        const dlUrl = `/api/goonland/generate.php?action=download&url=${encodeURIComponent(res.full_image || res.image)}`;

        resultBox.innerHTML = `
            <div class="gl2-qres">
                <div class="gl2-qres__art">
                    <img src="${esc(res.image)}" alt="${esc(profile.title)}" loading="eager">
                    <span class="gl2-stage__badge">${esc(res.provider || 'GoonLand')} · ${esc(res.rating || 'S')}</span>
                </div>
                <div>
                    <div style="display:flex;align-items:center;gap:.55rem;flex-wrap:wrap;">
                        <span class="gl2-kicker"><i class="fa-solid fa-sparkles"></i> ${isEn ? 'Your Archetype' : 'Il tuo Archetipo'}</span>
                        <span class="gl2-stat-chip"><i class="fa-solid fa-heart"></i> <b>${profile.match}%</b> ${isEn ? 'match' : 'compatibilità'}</span>
                    </div>
                    <h2 style="margin:.65rem 0 .35rem;font-size:clamp(1.5rem,3vw,2rem);font-weight:700;">${esc(profile.title)}</h2>
                    <p style="margin:0;color:var(--gl-text-2);font-size:.92rem;line-height:1.55;">${esc(profile.desc)}</p>

                    <div class="gl2-axes">${axesHtml}</div>

                    ${matchedTags ? `<div class="gl2-home-stats" style="margin:.4rem 0 0;">${matchedTags}</div>` : ''}

                    <div class="gl2-actions" style="margin-top:1.15rem;">
                        <button type="button" class="gl2-btn gl2-btn--pink" id="glQuizReroll">
                            <i class="fa-solid fa-shuffle"></i> ${isEn ? 'Reroll artwork' : 'Altra immagine'}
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
            Object.keys(answers).forEach((k) => delete answers[k]);
            step = 0;
            excludeKeys = [];
            lastResult = null;
            resultBox.hidden = true;
            quizStage.hidden = false;
            renderQuestion();
        });
    }

    // Click risposte
    questionBox.addEventListener('click', (e) => {
        const btn = e.target.closest('.gl2-ans');
        if (!btn) return;
        selectOption(btn.dataset.opt, true);
    });

    prevBtn?.addEventListener('click', () => {
        clearTimeout(autoTimer);
        if (step > 0) {
            step--;
            renderQuestion();
        }
    });

    nextBtn?.addEventListener('click', () => {
        clearTimeout(autoTimer);
        const q = QUESTIONS[step];
        if (!answers[q.key]) return;
        if (step < QUESTIONS.length - 1) {
            step++;
            renderQuestion();
        } else {
            submitQuiz(false);
        }
    });

    // Scorciatoie tastiera (1-4, frecce)
    document.addEventListener('keydown', (e) => {
        if (quizStage.hidden) return;
        if (e.target && /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName)) return;
        if (e.key >= '1' && e.key <= '4') {
            const idx = Number(e.key) - 1;
            const opt = QUESTIONS[step]?.opts[idx];
            if (opt) selectOption(opt.v, true);
        } else if (e.key === 'ArrowLeft' && step > 0) {
            clearTimeout(autoTimer);
            step--;
            renderQuestion();
        } else if ((e.key === 'ArrowRight' || e.key === 'Enter') && answers[QUESTIONS[step].key]) {
            clearTimeout(autoTimer);
            if (step < QUESTIONS.length - 1) {
                step++;
                renderQuestion();
            } else {
                submitQuiz(false);
            }
        }
    });

    renderQuestion();
})();
