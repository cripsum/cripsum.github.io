/**
 * gacha.js — GoonLand Gacha System v3.0
 *
 * Fix v3:
 *  1. Video segreto/theone: card appare dopo 12s con video come sfondo
 *  2. Apertura veloce con F (fast pull): skip animazione, no skip su nuovi/speciali/segreti/theone
 *  3. Speciale: animazione arcobaleno fullscreen (rimossa scritta, no cerchio)
 *  4. Multi pull 10x con skip intelligente e resoconto finale
 *  5-7. Gestite nel CSS (navbar offset, layout, spazio vuoto)
 */

'use strict';

(function () {

  /* ══════════════════════════════════════════════════════
     i18n
  ══════════════════════════════════════════════════════ */
  const lang = location.pathname.split('/').find(s => s === 'it' || s === 'en') || 'it';

  const t = {
    it: {
      locale:             'it-IT',
      // API errors
      err_http:           (s) => `Errore ${s}`,
      err_unknown:        'Errore sconosciuto',
      err_pull:           'Errore durante la pull. Riprova!',
      err_multi:          'Errore multi pull. Riprova!',
      err_retry:          'Errore. Riprova!',
      err_history:        'Errore caricamento cronologia.',
      // Multi intro labels/subs
      intro_theone:       { label:'THE ONE',    sub:'Un miracolo raro tra i rari' },
      intro_segreto:      { label:'SEGRETO',    sub:'Qualcosa di molto raro...' },
      intro_speciale:     { label:'SPECIALE',   sub:'Una rarità fuori dal comune' },
      intro_leggendario:  { label:'LEGGENDARIO',sub:'Grande fortuna!' },
      intro_epico:        { label:'EPICO',      sub:'Una buona multi!' },
      intro_raro:         { label:'RARO',       sub:'Qualcosa di interessante' },
      intro_comune:       { label:'COMUNE',     sub:'Niente di speciale...' },
      // Multi navigation buttons
      btn_summary:        '<i class="fa-solid fa-flag-checkered"></i> Continua',
      btn_next:           (cur, tot) => `<i class="fa-solid fa-forward"></i> Prossima (${cur}/${tot})`,
      btn_next_label:     'Prossima',
      btn_skip_cov:       '<i class="fa-solid fa-forward-fast"></i> Salta',
      btn_next_inject:    '<i class="fa-solid fa-forward"></i> Prossima',
      btn_skip_inject:    '<i class="fa-solid fa-forward-fast"></i> Salta [S]',
      // Multi summary
      summary_title:      'Riepilogo Multi',
      summary_new_one:    (n) => `${n} nuovo`,
      summary_new_many:   (n) => `${n} nuovi`,
      summary_rare:       '✦ Raro trovato',
      btn_multi_again:    '<i class="fa-solid fa-rotate-right"></i> Apri x10',
      btn_close:          '<i class="fa-solid fa-xmark"></i> Chiudi',
      btn_inventory:      '<i class="fa-solid fa-layer-group"></i> Inventario',
      history_guaranteed: 'Garantito attivato',
      // Pity accanto alla barra
      pity_next:          (r) => `${r} garantito alla prossima`,
      pity_soft:          'Soft pity attivo · probabilità in salita',
      pity_within:        (r, n) => `${r} garantito entro <b>${n}</b>`,
      tier_up:            (r) => `${r} o superiore`,
      // Riepilogo multi
      summary_best:       'Migliore',
      summary_copy:       (n) => n === 1 ? 'prima copia' : `copia n. ${n}`,
      summary_spent:      (g, s) => g || s ? `Spesi ${[g ? `${g.toLocaleString('it-IT')} Godos` : '', s ? `${s} Shards` : ''].filter(Boolean).join(' + ')}` : 'Pull gratuite',
      summary_pity:       (c, h) => `Pity ${c}/${h}`,
      summary_rateup:     'Rate-Up',
      summary_guarantee:  'Garanzia 10×',
      summary_open:       'Apri nell\'inventario',
      summary_new_filter: '<i class="fa-solid fa-star"></i> Vedi i nuovi',
      destiny_saved:      'Bersaglio aggiornato.',
      destiny_points:     (p, m) => `Destino ${p}/${m}`,
      free_today:         (n) => `${n} pull gratis oggi`,
      card_free:          (n) => `${n} gratis`,
      card_left:          (n) => `${n} rimaste`,
      limit_total:        (u, m) => `${u} / ${m} pull usate`,
      limit_day:          (u, m) => `${u} / ${m} pull oggi`,
      soon_toast:         'Questo banner non è ancora iniziato.',
      convert_confirm:    (g, s) => `Vuoi convertire ${g} Godos in ${s} Godo Shards per completare la pull?`,
      banner_done:        (n) => `Hai fatto tutte le pull di «${n}»: il banner non c'è più.`,
    },
    en: {
      locale:             'en-GB',
      err_http:           (s) => `Error ${s}`,
      err_unknown:        'Unknown error',
      err_pull:           'Pull error. Try again!',
      err_multi:          'Multi pull error. Try again!',
      err_retry:          'Error. Try again!',
      err_history:        'Could not load history.',
      intro_theone:       { label:'THE ONE',     sub:'A miracle among miracles' },
      intro_segreto:      { label:'SECRET',      sub:'Something very rare...' },
      intro_speciale:     { label:'SPECIAL',     sub:'An uncommon rarity' },
      intro_leggendario:  { label:'LEGENDARY',   sub:'Great luck!' },
      intro_epico:        { label:'EPIC',        sub:'A good multi!' },
      intro_raro:         { label:'RARE',        sub:'Something interesting' },
      intro_comune:       { label:'COMMON',      sub:'Nothing special...' },
      btn_summary:        '<i class="fa-solid fa-flag-checkered"></i> Summary',
      btn_next:           (cur, tot) => `<i class="fa-solid fa-forward"></i> Next (${cur}/${tot})`,
      btn_next_label:     'Next',
      btn_skip_cov:       '<i class="fa-solid fa-forward-fast"></i> Skip',
      btn_next_inject:    '<i class="fa-solid fa-forward"></i> Next',
      btn_skip_inject:    '<i class="fa-solid fa-forward-fast"></i> Skip [S]',
      summary_title:      'Multi Summary',
      summary_new_one:    (n) => `${n} new`,
      summary_new_many:   (n) => `${n} new`,
      summary_rare:       '✦ Rare found',
      btn_multi_again:    '<i class="fa-solid fa-rotate-right"></i> Multi again',
      btn_close:          '<i class="fa-solid fa-xmark"></i> Close',
      btn_inventory:      '<i class="fa-solid fa-layer-group"></i> Inventory',
      history_guaranteed: 'Guaranteed activated',
      pity_next:          (r) => `${r} guaranteed on the next pull`,
      pity_soft:          'Soft pity active · odds rising',
      pity_within:        (r, n) => `${r} guaranteed within <b>${n}</b>`,
      tier_up:            (r) => `${r} or higher`,
      summary_best:       'Best',
      summary_copy:       (n) => n === 1 ? 'first copy' : `copy #${n}`,
      summary_spent:      (g, s) => g || s ? `Spent ${[g ? `${g.toLocaleString('en-GB')} Godos` : '', s ? `${s} Shards` : ''].filter(Boolean).join(' + ')}` : 'Free pulls',
      summary_pity:       (c, h) => `Pity ${c}/${h}`,
      summary_rateup:     'Rate-Up',
      summary_guarantee:  '10× guarantee',
      summary_open:       'Open in inventory',
      summary_new_filter: '<i class="fa-solid fa-star"></i> See new ones',
      destiny_saved:      'Target updated.',
      destiny_points:     (p, m) => `Destiny ${p}/${m}`,
      free_today:         (n) => `${n} free pull${n === 1 ? '' : 's'} today`,
      card_free:          (n) => `${n} free`,
      card_left:          (n) => `${n} left`,
      limit_total:        (u, m) => `${u} / ${m} pulls used`,
      limit_day:          (u, m) => `${u} / ${m} pulls today`,
      soon_toast:         'This banner has not started yet.',
      convert_confirm:    (g, s) => `Do you want to convert ${g} Godos into ${s} Godo Shards to complete the pull?`,
      banner_done:        (n) => `You've used every pull on “${n}”: the banner is gone.`,
    },
  }[lang];

  /**
   * Traduce una rarità normalizzata nel nome localizzato per la UI,
   * riutilizzando le label già presenti in t.intro_*.
   * Es. 'leggendario' → 'LEGENDARY' (EN) / 'LEGGENDARIO' (IT)
   */
  function rarityLabel(r) {
    return (t['intro_' + r]?.label ?? window.GACHA_INIT?.rarities?.find?.((x) => x.key === r)?.label ?? r).toUpperCase();
  }

  /* ══════════════════════════════════════════════════════
     CONFIG
  ══════════════════════════════════════════════════════ */
  const API_PULL = '/api/api_gacha_pull';
  const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const VIDEO_CARD_DELAY_MS = 15000; // ms dopo cui card appare sopra video (#1)
  const LOBOTOMY_CHARACTER_ID = 155;

  const RARITY_VIDEO   = new Set(['segreto', 'theone']);
  const RARITY_NO_SKIP = new Set(['segreto', 'theone', 'speciale']); // non skippabili con F
  const RARITY_EFFECTS = new Set(['leggendario', 'speciale', 'epico', 'raro']);

  const RARITY_COLORS = {
    comune:'#9ca3af', raro:'#38bdf8', epico:'#c084fc',
    leggendario:'#fbbf24', speciale:'#ffffff',
    segreto:'#a855f7', theone:'#60a5fa',
  };

  /* ══════════════════════════════════════════════════════
     STATE
  ══════════════════════════════════════════════════════ */
  const INIT = window.GACHA_INIT || {};
  const bannersByKey = new Map((INIT.banners || []).map((b) => [String(b.key ?? b.id), b]));
  const rarityLabels = Object.fromEntries((INIT.rarities || []).map((r) => [r.key, r.label]));

  const state = {
    activeBannerId:   String(INIT.activeBannerId ?? 'standard'),
    activeBannerType: bannersByKey.get(String(INIT.activeBannerId ?? 'standard'))?.tipo === 'standard' ? 'standard' : 'evento',
    godosPerShard:    Number(INIT.godosPerShard || 100),
    pityGroups:       JSON.parse(JSON.stringify(INIT.pity || {})),
    isPulling:        false,
    isFastPull:       false,  // #2: modalità apertura veloce
    overlayOpen:      false,
    soldi:            window.GACHA_INIT?.soldi        ?? 0,
    godoshards:       window.GACHA_INIT?.godoshards   ?? 0,
    pityStandard:     window.GACHA_INIT?.pityStandard ?? 0,
    pityEvento:       window.GACHA_INIT?.pityEvento   ?? 0,
    garantito:        window.GACHA_INIT?.garantito     ?? false,
    adminForceRarity: null,
    adminForceCharacterId: null,
    canSkip:          false,
    skipTimeout:      null,
    // Multi pull
    isMulti:          false,
    multiResults:     [],
    multiSkipping:    false,
    multiActionsReady:false,
    multiActionsShownOnce:false,
    multiWaiter:      null,   // carta della multi in attesa: { next, skip, isLast }
    _covActions:      null,   // riferimento azioni card-over-video multi
    videoPlaying:     false,  // true mentre un video segreto/theone è in riproduzione
    _videoAbortFn:    null,   // funzione per interrompere il video in corso
    /**
     * In che punto e' l'overlay. Decide cosa fanno i tasti e da dove puo'
     * partire una pull (prima c'erano solo isPulling e overlayOpen, che sul
     * riepilogo della multi dicevano "libero" e lasciavano partire pull
     * sopra al riepilogo):
     *   idle        overlay chiuso
     *   anim        sfera, effetti, video: nessun tasto
     *   card        carta della pull singola, pull finita
     *   multi-wait  carta della multi in attesa di "Prossima"
     *   summary     riepilogo della multi
     *   closing     dissolvenza di chiusura (0,4 s)
     */
    phase:            'idle',
  };

  const mediaPreloadCache = new Map();

  const volumeKey = 'cripsum.lootbox.volume';
  const muteKey = 'cripsum.lootbox.muted';

  let globalVolume = localStorage.getItem(volumeKey) !== null
    ? Number(localStorage.getItem(volumeKey))
    : 0.8;
  globalVolume = isNaN(globalVolume) ? 0.8 : Math.min(Math.max(globalVolume, 0), 1);

  let isMuted = localStorage.getItem(muteKey) === 'true';

  /* ══════════════════════════════════════════════════════
     DOM REFS
  ══════════════════════════════════════════════════════ */
  const $  = id  => document.getElementById(id);
  const $$ = sel => document.querySelectorAll(sel);

  const overlay        = $('gacha-overlay');
  const glowBurst      = $('gacha-glow-burst');
  const overlayStars   = $('overlay-stars');
  const particlesLayer = $('gacha-particles');
  const gachaFlash     = $('gacha-flash');

  const phaseOpening   = $('phase-opening');
  const phaseVideo     = $('phase-video');
  const phaseCard      = $('phase-card');
  const phaseMulti     = $('phase-multi'); // #4

  const videoEl        = $('gacha-video');
  const videoUnmuteBtn = $('video-unmute-btn');
  const skipBtn        = $('gacha-skip-btn');

  const gachaCard      = $('gacha-card');
  const cardBgGlow     = $('card-bg-glow');
  const cardImg        = $('card-img');
  const cardNewBadge   = $('card-new-badge');
  const card50Win      = $('card-50-win');
  const card50Loss     = $('card-50-loss');
  const cardRarityBar  = $('card-rarity-bar');
  const cardRarityLabel= $('card-rarity-label');
  const cardName       = $('card-name');

  const btnPullAgain   = $('btn-pull-again');
  const btnPull10      = $('btn-pull-10');   // #4
  const btnClose       = $('btn-close-overlay');
  const btnInventory   = $('btn-go-inventory');

  const audioEl        = $('gacha-audio');
  const toastEl        = $('gacha-toast');

  /* ══════════════════════════════════════════════════════
     INIT
  ══════════════════════════════════════════════════════ */
  function init() {
    createStars(overlayStars, 60);
    initSidebarCards();
    initPullButtons();
    initOverlayButtons();
    initKeyboard();
    initAdminCheats();
    injectMultiModal(); // #4
    initFloatingAudioBtn();
    initDestiny();
    updateBannerUI();
  }

  /* ════════════════════════════════════════════════════
     STARS
  ════════════════════════════════════════════════════ */
  function createStars(container, count) {
    if (!container) return;
    const frag = document.createDocumentFragment();
    for (let i = 0; i < count; i++) {
      const s = document.createElement('div');
      s.className = 'star';
      s.style.cssText = `left:${Math.random()*100}%;top:${Math.random()*100}%;animation-delay:${Math.random()*4}s;animation-duration:${2+Math.random()*3}s;`;
      frag.appendChild(s);
    }
    container.appendChild(frag);
  }

  /* ════════════════════════════════════════════════════
     SCELTA DEL BANNER
     Le carte (colonna, striscia mobile, elenco "Tutti") hanno
     data-banner-select; il passaggio visivo lo fa lootbox-ui.js.
  ════════════════════════════════════════════════════ */
  function initSidebarCards() {
    document.addEventListener('click', e => {
      const card = e.target.closest('[data-banner-select]');
      if (!card || state.isPulling) return;
      switchBanner(card.dataset.bannerSelect, card.dataset.bannerType);
    });
  }

  function switchBanner(bannerId, bannerType) {
    bannerId = String(bannerId);
    const nv = $(`banner-view-${bannerId}`);
    if (state.activeBannerId === bannerId || !nv) {
      window.LootboxUI?.closeRail?.();
      return;
    }
    const from = state.activeBannerId;
    state.activeBannerId   = bannerId;
    state.activeBannerType = bannerType ?? nv.dataset.bannerType ?? 'standard';
    if (window.GACHA_INIT) window.GACHA_INIT.activeBannerId = bannerId;

    if (window.LootboxUI?.showBanner) {
      window.LootboxUI.showBanner(from, bannerId);
    } else {
      const ov = $(`banner-view-${from}`);
      if (ov) ov.hidden = true;
      nv.hidden = false;
    }
    scheduleUrlUpdate();
  }

  /**
   * ?banner= nell'indirizzo, per ricaricare o condividere il banner giusto.
   * Si aggiorna solo quando ci si ferma: ogni cambio di indirizzo fa
   * lavorare Google Analytics (che lo conta anche come visita) e faceva
   * scattare l'animazione del cambio banner.
   */
  let urlTimer = null;
  function writeUrl() {
    clearTimeout(urlTimer);
    urlTimer = null;
    try {
      const url = new URL(location.href);
      const key = state.activeBannerId;
      if (key === 'standard') url.searchParams.delete('banner'); else url.searchParams.set('banner', key);
      if (url.href !== location.href) history.replaceState(null, '', url);
    } catch (e) {}
  }
  function scheduleUrlUpdate() {
    clearTimeout(urlTimer);
    urlTimer = setTimeout(writeUrl, 1500);
  }
  window.addEventListener('pagehide', () => { if (urlTimer) writeUrl(); });

  /* ════════════════════════════════════════════════════
     PULL BUTTONS
  ════════════════════════════════════════════════════ */
  function initPullButtons() {
    // Unico listener per tutti i pulsanti [data-pull-btn]
    // data-pull-qty="10" → multi, altrimenti singola
    $$('[data-pull-btn][data-banner-id]').forEach(btn => {
      btn.addEventListener('click', (e) => {
        if (!canStartPull()) return;
        if (window.GachaAntiCheat?.checkPreLocked?.()) return;
        window.GachaAntiCheat?.capture?.(e, 'pointer');
        const bannerId = btn.dataset.bannerId;
        const qty = btn.dataset.pullQty === '10' ? 10 : 1;
        checkGachaBalanceAndConfirm(bannerId, qty, () => {
          if (qty === 10) {
            startMultiPull(bannerId);
          } else {
            state.isFastPull = false;
            startPull(bannerId);
          }
        });
      });
    });
  }

  /* ════════════════════════════════════════════════════
     INGRESSO DELLE PULL
     Tutte le strade (pulsanti, tasti, "Apri ancora", "Apri x10" del
     riepilogo) passano da qui: una pull parte solo con l'overlay chiuso o
     fermo su una carta o sul riepilogo, mai sopra una pull in corso.
  ════════════════════════════════════════════════════ */
  const START_PHASES = ['idle', 'card', 'summary', 'closing'];
  function canStartPull() {
    return !state.isPulling && START_PHASES.includes(state.phase);
  }
  /** Prima di partire: chiusura in sospeso completata subito, riepilogo via. */
  function prepareStart() {
    if (closeTimer) finishClose();
    const summary = $('phase-summary');
    if (summary) summary.style.display = 'none';
  }
  /** La pull e' finita e l'overlay e' ancora aperto: si torna alla carta. */
  function settleOnCard() {
    if (state.overlayOpen && (state.phase === 'anim' || state.phase === 'card')) state.phase = 'card';
  }

  /* ════════════════════════════════════════════════════
     SINGLE PULL
  ════════════════════════════════════════════════════ */
  async function startPull(bannerId, fastMode = false) {
    if (!canStartPull()) return;
    prepareStart();

    const bannerView = document.getElementById('banner-view-' + bannerId) || document.getElementById('banner-view-standard');
    const costPunti = bannerView ? parseInt(bannerView.dataset.costo || '100') : 100;
    const costShards = Math.ceil(costPunti / 100);

    state.isPulling  = true;
    state.isFastPull = fastMode;
    state.phase      = 'anim';

    stopAudio();
    lockScroll();
    if (!state.overlayOpen) openOverlay();
    showPhase('opening');
    setRarityOnOverlay('comune');
    hideSkipBtn();

    const payload = { banner_id: bannerId, quantity: 1, lang };
    if (window.GachaAntiCheat?.buildPayload) payload.ac = window.GachaAntiCheat.buildPayload(bannerId, 'single');
    if (state.adminForceRarity) payload.force_rarity = state.adminForceRarity;
    if (state.adminForceCharacterId) payload.force_character_id = state.adminForceCharacterId;

    try {
      const resp = await fetch(API_PULL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN, 'X-Gacha-Client': 'web-ui' },
        body: JSON.stringify(payload),
        credentials: 'same-origin',
      });
      if (!resp.ok) {
        const err = await resp.json().catch(() => ({}));
        if (err.code === 'ANTICHEAT_CHALLENGE' && window.GachaAntiCheat?.handleBlocked) {
          closeOverlay();
          window.GachaAntiCheat.handleBlocked(err);
          return;
        }
        throw new Error(err.message ?? t.err_http(resp.status));
      }
      const data = await resp.json();
      if (data.status !== 'success') throw new Error(data.message ?? t.err_unknown);
      window.GachaAntiCheat?.syncFromServer?.(data);

      state.soldi        = data.soldi_rimasti ?? state.soldi;
      state.godoshards   = data.shards_rimaste ?? state.godoshards;
      state.pityStandard = data.pity_standard ?? state.pityStandard;
      state.pityEvento   = data.pity_evento   ?? state.pityEvento;
      state.garantito    = data.garantito     ?? state.garantito;
      applyServerState(data, bannerId);
      window._lastPullData = data;

      // Notice banner removed

      const rarity = normalizeRarity(data.personaggio.rarità);
      state.canSkip = !data.is_new && !RARITY_NO_SKIP.has(rarity);

      preloadPullMedia([data]);
      if (!RARITY_VIDEO.has(rarity)) playPullAudio(data);

      // #2 — Fast pull: se la rarità è skippabile salta animazione orb
      const orbWait = (state.isFastPull && state.canSkip) ? 0 : 900;
      if (orbWait > 0) await delay(orbWait);

      await revealPull(data);
      settleOnCard();
      updateBannerUI();
      triggerAchievements(data);

    } catch(err) {
      console.error('[Gacha] Pull error:', err);
      closeOverlay();
      showToast(err.message ?? t.err_pull, 'error');
    } finally {
      state.isPulling = false;
    }
  }

  /* ════════════════════════════════════════════════════
     #4 — MULTI PULL (10x)
  ════════════════════════════════════════════════════ */
  const API_MULTI = '/api/api_gacha_multi_pull';

  async function startMultiPull(bannerId) {
    if (!canStartPull()) return;
    prepareStart();

    const bannerView = document.getElementById('banner-view-' + bannerId) || document.getElementById('banner-view-standard');
    const costPunti = bannerView ? parseInt(bannerView.dataset.costo || '100') : 100;
    const costTotalePunti = costPunti * 10;
    const costTotaleShards = Math.ceil(costTotalePunti / 100);

    state.isMulti       = true;
    state.multiResults  = [];
    state.multiSkipping = false;
    state.multiActionsReady = false;
    state.multiActionsShownOnce = false;
    state.multiWaiter   = null;
    state.isPulling     = true;
    state.phase         = 'anim';

    stopAudio();
    lockScroll();
    openOverlay();
    showPhase('opening');
    setRarityOnOverlay('comune');

    const payload = { banner_id: bannerId, quantity: 10, lang };
    if (window.GachaAntiCheat?.buildPayload) payload.ac = window.GachaAntiCheat.buildPayload(bannerId, 'multi');
    if (state.adminForceRarity) payload.force_rarity = state.adminForceRarity;
    if (state.adminForceCharacterId) payload.force_character_id = state.adminForceCharacterId;

    try {
      // UN SOLO FETCH — tutte e 10 le pull calcolate server-side
      const resp = await fetch(API_MULTI, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN, 'X-Gacha-Client': 'web-ui' },
        body: JSON.stringify(payload),
        credentials: 'same-origin',
      });
      if (!resp.ok) {
        const err = await resp.json().catch(() => ({}));
        if (err.code === 'ANTICHEAT_CHALLENGE' && window.GachaAntiCheat?.handleBlocked) {
          state.isMulti = false;
          state.isPulling = false;
          closeOverlay();
          window.GachaAntiCheat.handleBlocked(err);
          return;
        }
        throw new Error(err.message ?? t.err_http(resp.status));
      }
      const data = await resp.json();
      if (data.status !== 'success') throw new Error(data.message ?? t.err_unknown);
      window.GachaAntiCheat?.syncFromServer?.(data);

      // Aggiorna stato globale con i dati finali del server
      state.soldi        = data.soldi_rimasti ?? state.soldi;
      state.godoshards   = data.shards_rimaste ?? state.godoshards;
      state.pityStandard = data.pity_standard ?? state.pityStandard;
      state.pityEvento   = data.pity_evento   ?? state.pityEvento;
      state.garantito    = data.garantito     ?? state.garantito;
      state.multiResults = data.pulls;
      applyServerState(data, bannerId);
      state.lastMulti = data;

      // Notice banner removed
      preloadPullMedia(data.pulls);

      // FIX 4: animazione intro prima delle pull
      await showMultiIntro(data.pulls);
      // Mostra le pull una ad una (dati già pronti, niente fetch)
      await showMultiPulls(data.pulls, bannerId);
      updateBannerUI();
      triggerAchievements(data);

    } catch(err) {
      console.error('[Gacha] Multi pull error:', err);
      state.isMulti   = false;
      state.isPulling = false;
      closeOverlay();
      showToast(err.message ?? t.err_multi, 'error');
      return;
    }

    state.isMulti   = false;
    state.isPulling = false;
  }

  // FIX 4: Animazione intro multi — rivela il livello di rarità trovato
  async function showMultiIntro(pulls) {
    // Calcola top rarity presente nella multi
    const rankOrder = ['theone','segreto','speciale','leggendario','epico','raro','comune'];
    let topRarity = 'comune';
    for (const r of pulls) {
      const ra = normalizeRarity(r.personaggio.rarità);
      if (rankOrder.indexOf(ra) < rankOrder.indexOf(topRarity)) topRarity = ra;
    }

    // Configura visual in base alla rarità massima
    const cfg = {
      theone:     { ...t.intro_theone,     color:'#60a5fa', stars:5, duration:3200 },
      segreto:    { ...t.intro_segreto,    color:'#a855f7', stars:5, duration:2800 },
      speciale:   { ...t.intro_speciale,   color:'#ffffff', stars:5, duration:2600 },
      leggendario:{ ...t.intro_leggendario,color:'#fbbf24', stars:4, duration:2400 },
      epico:      { ...t.intro_epico,      color:'#c084fc', stars:3, duration:2200 },
      raro:       { ...t.intro_raro,       color:'#38bdf8', stars:2, duration:2000 },
      comune:     { ...t.intro_comune,     color:'#9ca3af', stars:1, duration:1800 },
    };
    const { label, color, sub, stars, duration } = cfg[topRarity] ?? cfg.comune;

    const intro = document.createElement('div');
    intro.id = 'multi-intro';
    intro.style.cssText = [
      'position:absolute;inset:0;z-index:40;',
      'display:flex;align-items:center;justify-content:center;',
      'flex-direction:column;gap:16px;',
      `background:radial-gradient(ellipse at center,${color}18 0%,#050510 65%);`,
      'opacity:0;transition:opacity .5s ease;pointer-events:none;',
    ].join('');

    // Stelle animate
    const starsHtml = Array.from({length:5}, (_,i) => {
      const active = i < stars;
      const delay  = i * 140;
      return `<span class="mi-star ${active?'mi-star--on':''}" style="animation-delay:${delay}ms">★</span>`;
    }).join('');

    // Barra glow
    // FIX 2: speciale → stelle arcobaleno
    const starsColor = topRarity === 'speciale'
      ? 'url(#rainbow-grad)'
      : color;

    intro.innerHTML = `
      <svg width="0" height="0" style="position:absolute">
        <defs>
          <linearGradient id="rainbow-grad" x1="0%" y1="0%" x2="100%" y2="0%">
            <stop offset="0%"   stop-color="#ff004c"/>
            <stop offset="17%"  stop-color="#ff7a00"/>
            <stop offset="33%"  stop-color="#fff300"/>
            <stop offset="50%"  stop-color="#35ff00"/>
            <stop offset="67%"  stop-color="#00ffd5"/>
            <stop offset="83%"  stop-color="#0077ff"/>
            <stop offset="100%" stop-color="#7a00ff"/>
          </linearGradient>
        </defs>
      </svg>
      <div class="mi-glow" style="background:${topRarity==='speciale'?'conic-gradient(#ff004c,#ff7a00,#fff300,#35ff00,#00ffd5,#0077ff,#7a00ff,#ff004c)':color};box-shadow:0 0 60px ${color},0 0 120px ${color}44"></div>
      <div class="mi-stars" data-rarity="${topRarity}">${starsHtml}</div>
    `;

    overlay.appendChild(intro);
    showPhase('opening');

    // Fade in
    await delay(20);
    intro.style.opacity = '1';
    await delay(duration);

    // Fade out
    intro.style.transition = 'opacity .6s ease';
    intro.style.opacity = '0';
    await delay(620);
    intro.remove();
  }

  // Mostra le 10 pull una ad una dai dati già ricevuti
  async function showMultiPulls(pulls, bannerId) {
    const total = pulls.length;

    for (let i = 0; i < total; i++) {
      const pullData  = pulls[i];
      const rarity    = normalizeRarity(pullData.personaggio.rarità);
      const isSpecial = RARITY_NO_SKIP.has(rarity);
      const isNew     = pullData.is_new;
      const isLobotomy = getPulledCharacterId(pullData) === LOBOTOMY_CHARACTER_ID;
      const mustShow  = isNew || isSpecial || isLobotomy;
      state.multiActionsReady = false;

      // Aggiorna counter
      const counter = $('multi-counter');
      if (counter) { counter.textContent = `${i+1} / ${total}`; counter.style.display = 'block'; }

      if (state.multiSkipping && !mustShow) {
        // FIX 2: pull normale → skip silenzioso senza animazione
        await delay(20);
        continue;
      }

      state.multiSkipping = false;

      const hasVideo = pullData.personaggio.video_url && RARITY_VIDEO.has(rarity);

      // FIX 2: per pull normali (non mustShow) mostra card SUBITO senza orb
      if (!mustShow) {
        if (!hasVideo) playPullAudio(pullData);
        setRarityOnOverlay(rarity);
        await showCardInstant(pullData);
      } else {
        // Personaggio nuovo o rarità speciale: animazione completa
        if (!hasVideo) playPullAudio(pullData);
        showPhase('opening');
        setRarityOnOverlay('comune');
        await delay(700);

        if (hasVideo) {
          // FIX 6: video in multi → approccio semplice senza clone DOM
          await revealPullMultiVideo(pullData);
        } else {
          if (window.GachaEffects && RARITY_EFFECTS.has(rarity)) {
            await GachaEffects.play(rarity);
          }
          setRarityOnOverlay(rarity);
          await showCard(pullData);
        }
      }

      const isLast = (i === total - 1);
      await waitForMultiNext(i, total, isLast);
      stopAudio();
    }

    const counter = $('multi-counter');
    if (counter) counter.style.display = 'none';
    // FIX 2: ripristina bottoni dopo multi
    if (btnClose)     btnClose.style.display     = '';
    if (btnInventory) btnInventory.style.display  = '';
    document.getElementById('card-over-video-multi')?.remove();
    state._covActions = null;
    state.multiWaiter = null;
    state.multiActionsReady = false;
    state.multiActionsShownOnce = false;
    showMultiSummary(pulls);
  }

  // FIX 2: card istantanea — niente orb, niente bounce, comparsa veloce
  async function showCardInstant(data) {
    const p      = data.personaggio ?? data;
    const rarity = normalizeRarity(p.rarità);
    const color  = RARITY_COLORS[rarity] ?? '#fff';

    cardImg.src                  = p.img_url ? `/img/${p.img_url}` : '/img/cassa.png';
    cardImg.alt                  = characterName(p, '');
    cardName.textContent         = characterName(p);
    cardRarityBar.className      = `gacha-card-rarity-bar rarity-${rarity}`;
    cardRarityLabel.textContent  = rarityLabel(normalizeRarity(p.rarità ?? ''));
    cardBgGlow.style.background  = `radial-gradient(circle,${color}44 0%,transparent 70%)`;

    cardNewBadge.style.display = data.is_new ? '' : 'none';
    card50Win.style.display    = 'none';
    card50Loss.style.display   = 'none';
    if      (data.vinto_50_50 === 1) card50Win.style.display  = '';
    else if (data.vinto_50_50 === 0) card50Loss.style.display = '';

    if (btnInventory) btnInventory.style.display = 'none'; // FIX 2: nascosto durante multi
    if (btnClose)     btnClose.style.display     = 'none'; // FIX 2
    if (btnPullAgain) btnPullAgain.style.display = 'none';
    setMultiActionButtonsPending();

    spawnParticles(color, rarity);
    showPhase('card');

    // Animazione veloce: 150ms invece di 620ms
    gachaCard.classList.remove('is-revealed','is-idle');
    await delay(20);
    gachaCard.classList.add('is-revealed');
    if (state.isMulti) {
      setTimeout(() => gachaCard.classList.add('is-idle'), 150);
      await delay(20);
      return;
    }
    await delay(150);
    gachaCard.classList.add('is-idle');
  }

  // VIDEO MULTI: video come sfondo, card sovrapposta dopo 12s (come pull singola)
  // FIX 1: risolve appena la card diventa visibile (non aspetta fine video)
  // Il video continua in background; il cleanup avviene in waitForMultiNext
  async function revealPullMultiVideo(data) {
    const p = data.personaggio;
    setRarityOnOverlay(normalizeRarity(p.rarità));

    // Fade a nero
    const velo = document.createElement('div');
    velo.style.cssText = 'position:absolute;inset:0;background:#000;z-index:30;opacity:0;transition:opacity .6s ease;pointer-events:none;';
    overlay.appendChild(velo);
    await delay(20);
    velo.style.opacity = '1';
    await delay(650);

    showPhase('video');
    velo.style.opacity = '0';
    setTimeout(() => velo.remove(), 600);

    videoEl.src    = p.video_url.startsWith('/') ? p.video_url : `/vid/${p.video_url}`;
    videoEl.muted  = isMuted;
    videoEl.volume = globalVolume;
    videoEl.load();
    videoUnmuteBtn.style.display = 'none';

    const MULTI_VIDEO_CARD_DELAY = 15000;

    return new Promise(resolve => {
      let resolved  = false;
      let cardShown = false;

      // Risolve la promise e segnala al loop che può proseguire
      const finish = () => {
        if (!resolved) { resolved = true; resolve(); }
      };

      // Card appare dopo 12s — video continua in background
      const showCardAtTimer = async () => {
        if (cardShown) return;
        cardShown = true;
        showCardOverVideoSimple(data).then(() => {}); // fire-and-forget idle animation
        await delay(200); // attendi che _covActions sia settato e card sia visibile
        finish();         // ← risolve SUBITO, senza aspettare fine video
      };

      const cardTimer = setTimeout(showCardAtTimer, MULTI_VIDEO_CARD_DELAY);

      const onVideoDone = async () => {
        clearTimeout(cardTimer);
        clearTimeout(safeguard);
        videoEl.removeEventListener('ended', onVideoDone);
        videoEl.removeEventListener('error', onVideoDone);
        if (!cardShown) {
          // Video finito prima dei 12s → card normale (niente overlay video)
          cardShown = true;
          videoEl.pause(); videoEl.src = '';
          await showCard(data);
        }
        // Se cardShown è già true il video era ancora in corso quando la card
        // è apparsa: il cleanup vero lo fa waitForMultiNext quando l'utente preme.
        finish();
      };

      const safeguard = setTimeout(onVideoDone, 90000);
      videoEl.addEventListener('ended', onVideoDone, { once: true });
      videoEl.addEventListener('error', onVideoDone, { once: true });
      const pp = videoEl.play();
      if (pp) pp.then(() => triggerLobotomyFlash(data)).catch(() => {
        videoEl.muted = true;
        videoEl.play().then(() => triggerLobotomyFlash(data)).catch(() => onVideoDone());
      });
    });
  }

  // Card sovrapposta al video nella multi — SENZA clone DOM, diretta
  async function showCardOverVideoSimple(data) {
    const p      = data.personaggio ?? data;
    const rarity = normalizeRarity(p.rarità);
    const color  = RARITY_COLORS[rarity] ?? '#fff';

    // Crea layer trasparente sopra il video
    const cardOverlay = document.createElement('div');
    cardOverlay.id = 'card-over-video-multi';
    cardOverlay.style.cssText = [
      'position:absolute;inset:0;z-index:15;',
      'display:flex;flex-direction:column;align-items:center;justify-content:center;',
      'gap:20px;padding:20px 20px calc(20px + var(--safe-bot,0px));',
      'opacity:0;transition:opacity .7s ease;background:transparent;',
    ].join('');
    phaseVideo.appendChild(cardOverlay);

    // Costruisce card compatta inline (non clona il DOM)
    const imgSrc = p.img_url ? `/img/${p.img_url}` : '/img/cassa.png';
    cardOverlay.innerHTML = `
      <div class="gacha-card" id="cov-card">
        <div class="gacha-card-bg-glow" style="background:radial-gradient(circle,${color}55 0%,transparent 70%)"></div>
        <div class="gacha-card-frame" style="border-color:${color}88;box-shadow:0 0 40px ${color}44">
          <div class="gacha-card-img-wrap">
            <img id="card-img" class="card-img-godo" src="${imgSrc}" alt="${escapeHtml(characterName(p, ''))}" draggable="false"
                 onerror="this.src='/img/cassa.png'"
                 style="width:100%;height:100%;object-fit:cover;object-position:top">
          </div>
          <div class="gacha-card-img-shine"></div>
          ${data.is_new ? '<span class="gacha-card-new-badge">NEW!</span>' : ''}
          ${data.vinto_50_50===1 ? '<span class="gacha-card-50-badge gacha-card-50-badge--win"><i class="fa-solid fa-trophy"></i> Rate-Up!</span>' : ''}
          ${data.vinto_50_50===0 ? `<span class="gacha-card-50-badge gacha-card-50-badge--loss">${t.history_guaranteed}</span>` : ''}
        </div>
        <div class="gacha-card-details">
          <div class="gacha-card-rarity-bar rarity-${rarity}"></div>
          <p class="gacha-card-rarity-label" style="color:${color}">${escapeHtml(rarityLabel(normalizeRarity(p.rarità)))}</p>
          <h2 class="gacha-card-name">${escapeHtml(characterName(p))}</h2>
        </div>
      </div>
      <div class="cov-multi-actions" id="cov-actions">
        <button class="gacha-btn gacha-btn--primary" style="visibility:hidden;pointer-events:none" tabindex="-1" aria-hidden="true">${t.btn_next_label}</button>
        <button class="gacha-btn gacha-btn--ghost" style="visibility:hidden;pointer-events:none" tabindex="-1" aria-hidden="true">${t.btn_skip_inject}</button>
      </div>
    `;

    spawnParticles(color, rarity);

    // _covActions settato SUBITO — waitForMultiNext può iniettare i bottoni
    // non appena la card è visibile (non dopo l'idle di 620ms)
    state._covActions = cardOverlay.querySelector('#cov-actions');

    // Fade in card
    await delay(30);
    cardOverlay.style.opacity = '1';
    const covCard = cardOverlay.querySelector('#cov-card');
    covCard?.classList.remove('is-revealed','is-idle');
    await delay(60);
    covCard?.classList.add('is-revealed');
    // FIX 1: i bottoni appaiono subito con la card, non aspettiamo l'idle
    // (l'idle continua in background ma non blocca la Promise)
    await delay(80);
    covCard?.classList.add('is-idle');
  }

  function waitForMultiNext(idx, total, isLast) {
    return new Promise(resolve => {
      const btnNext  = $('btn-multi-next');
      const btnSkip  = $('btn-multi-skip');

      showMultiActionButtons(idx, total, isLast);
      if (btnPullAgain) btnPullAgain.style.display = 'none';
      // FIX 2: nascondi chiudi e inventario durante multi
      if (btnClose)     btnClose.style.display     = 'none';
      if (btnInventory) btnInventory.style.display  = 'none';

      // Inietta bottoni nel layer card-over-video se presente
      const covActs = state._covActions;
      if (covActs) {
        covActs.innerHTML = '';
        const nb = document.createElement('button');
        nb.className = 'gacha-btn gacha-btn--primary';
        nb.innerHTML = btnNext?.innerHTML ?? t.btn_next_label;
        nb.addEventListener('click', () => btnNext?.click(), { once: true });
        covActs.appendChild(nb);
        if (!isLast) {
          const sb = document.createElement('button');
          sb.className = 'gacha-btn gacha-btn--ghost';
          sb.innerHTML = t.btn_skip_cov;
          sb.addEventListener('click', () => btnSkip?.click(), { once: true });
          covActs.appendChild(sb);
        }
        state._covActions = null;
      }

      let resolved = false;
      // skip: salta le prossime carte normali; quelle da vedere per forza
      // (nuovi, Speciale, Segreto, The One) le mostra comunque il ciclo.
      const done = (skip) => {
        if (resolved) return;
        resolved = true;
        state.multiSkipping = skip;
        // Ferma il video se ancora in corso (es. video multi con card sovrapposta)
        if (videoEl && !videoEl.paused) { videoEl.pause(); videoEl.src = ''; }
        // Rimuovi card-over-video-multi se presente
        document.getElementById('card-over-video-multi')?.remove();
        state._covActions = null;
        state.multiWaiter = null;
        if (state.phase === 'multi-wait') state.phase = 'anim';
        cleanup();
        resolve();
      };

      const onNext = () => done(false);
      const onSkip = () => done(!isLast);

      function cleanup() {
        btnNext?.removeEventListener('click', onNext);
        btnSkip?.removeEventListener('click', onSkip);
        btnClose?.removeEventListener('click', onSkip);
      }

      btnNext?.addEventListener('click', onNext,  { once: true });
      btnSkip?.addEventListener('click', onSkip,  { once: true });
      btnClose?.addEventListener('click', onSkip, { once: true });
      // I tasti li gestisce initKeyboard, che chiama questi.
      state.multiWaiter = { next: onNext, skip: onSkip, isLast };
      state.phase = 'multi-wait';
    });
  }

  function injectMultiModal() {
    const actions = $('overlay-actions');
    if (!actions || $('btn-multi-next')) return; // evita duplicati

    const btnNext = document.createElement('button');
    btnNext.id = 'btn-multi-next';
    btnNext.className = 'gacha-btn gacha-btn--primary';
    btnNext.style.display = 'none';
    btnNext.innerHTML = t.btn_next_inject;
    actions.insertBefore(btnNext, actions.firstChild);

    const btnSkip = document.createElement('button');
    btnSkip.id = 'btn-multi-skip';
    btnSkip.className = 'gacha-btn gacha-btn--ghost';
    btnSkip.style.display = 'none';
    btnSkip.innerHTML = t.btn_skip_inject;
    actions.insertBefore(btnSkip, btnNext.nextSibling);

    const counter = document.createElement('div');
    counter.id = 'multi-counter';
    counter.style.cssText = 'position:absolute;top:14px;right:18px;font-size:.75rem;color:rgba(255,255,255,.35);font-weight:600;z-index:20;display:none;';
    overlay.appendChild(counter);
  }

  function showMultiSummary(results) {
    stopAudio(); // nessun audio nel resoconto

    phaseOpening.style.display = 'none';
    phaseVideo.style.display   = 'none';
    phaseCard.style.display    = 'none';
    if ($('btn-multi-next')) $('btn-multi-next').style.display = 'none';
    if ($('btn-multi-skip')) $('btn-multi-skip').style.display = 'none';
    if (btnPullAgain) btnPullAgain.style.display = '';

    let summary = $('phase-summary');
    if (!summary) {
      summary = document.createElement('div');
      summary.id = 'phase-summary';
      summary.className = 'gacha-phase gacha-phase--summary';
      overlay.appendChild(summary);
    }
    summary.style.display = 'flex';

    const rank = ['comune','raro','epico','leggendario','speciale','segreto','theone'];
    const rankOf = (r) => rank.indexOf(normalizeRarity(r?.personaggio?.rarità));
    const data = state.lastMulti || {};

    // Migliore pull: rarita' piu' alta, a parita' la prima.
    let bestIdx = 0;
    results.forEach((r, i) => { if (rankOf(r) > rankOf(results[bestIdx])) bestIdx = i; });
    const best = results[bestIdx];
    const topRarity = normalizeRarity(best?.personaggio?.rarità);
    const topColor = RARITY_COLORS[topRarity] ?? '#fff';

    const newCount = results.filter(r => r.is_new).length;
    const rateupCount = results.filter(r => r.vinto_50_50 === 1 || r.featured).length;
    const hasRare = results.some(r => ['segreto','theone','speciale'].includes(normalizeRarity(r.personaggio.rarità)));

    // Conteggio per rarita', dalla piu' alta.
    const counts = {};
    results.forEach(r => { const k = normalizeRarity(r.personaggio.rarità); counts[k] = (counts[k] || 0) + 1; });
    const distribution = rank.slice().reverse().filter(k => counts[k]).map(k =>
      `<span class="gms-dist-chip" style="--rc:${RARITY_COLORS[k] ?? '#fff'}"><b>${counts[k]}</b> ${escapeHtml(rarityLabel(k))}</span>`
    ).join('');

    const cards = results.map((r, idx) => {
      const p  = r.personaggio;
      const ra = normalizeRarity(p.rarità);
      const co = RARITY_COLORS[ra] ?? '#fff';
      const isTop = ['theone','segreto','speciale'].includes(ra);
      const isBest = idx === bestIdx && rankOf(r) >= rank.indexOf('leggendario');
      return `
        <button type="button" class="gms-card gms-card--${ra}${isBest ? ' gms-card--best' : ''}" style="--rc:${co};animation-delay:${idx * 55}ms" data-summary-idx="${idx}">
          <div class="gms-card-frame">
            <img class="gms-card-img" src="${p.img_url ? '/img/'+p.img_url : '/img/cassa.png'}"
                 alt="${escapeHtml(characterName(p, ''))}" loading="lazy" onerror="this.src='/img/cassa.png'">
            <div class="gms-card-shine"></div>
            ${isTop ? '<div class="gms-card-glow"></div>' : ''}
            ${r.is_new ? '<span class="gms-badge gms-badge--new">NEW</span>' : ''}
            ${r.vinto_50_50 === 1 || r.featured ? `<span class="gms-badge gms-badge--50">★ ${t.summary_rateup}</span>` : ''}
            ${r.garanzia_multi ? `<span class="gms-badge gms-badge--guarantee" title="${escapeHtml(t.summary_guarantee)}"><i class="fa-solid fa-shield"></i></span>` : ''}
          </div>
          <div class="gms-card-info">
            <span class="gms-card-rarity" style="color:${co}">${escapeHtml(rarityLabel(ra))}</span>
            <span class="gms-card-name">${escapeHtml(characterName(p, ''))}</span>
            ${r.copie ? `<span class="gms-card-copy">${escapeHtml(t.summary_copy(Number(r.copie)))}</span>` : ''}
          </div>
        </button>`;
    }).join('');

    const pity = data.pity;
    const meta = [
      pity ? t.summary_pity(pity.contatore, pity.hard) : '',
      t.summary_spent(Number(data.punti_spesi || 0), Number(data.shards_spese || 0)),
    ].filter(Boolean).map(x => `<span>${escapeHtml(x)}</span>`).join('<span aria-hidden="true">·</span>');

    const bestChar = best?.personaggio;
    const bestHtml = bestChar && rankOf(best) >= rank.indexOf('leggendario') ? `
      <div class="gms-best" style="--rc:${topColor}">
        <img src="${bestChar.img_url ? '/img/'+bestChar.img_url : '/img/cassa.png'}" alt="" onerror="this.src='/img/cassa.png'">
        <div>
          <small>${t.summary_best}</small>
          <strong>${escapeHtml(characterName(bestChar, ''))}</strong>
          <span style="color:${topColor}">${escapeHtml(rarityLabel(topRarity))}${best.is_new ? ' · NEW' : ''}${best.vinto_50_50 === 1 || best.featured ? ` · ★ ${t.summary_rateup}` : ''}</span>
        </div>
      </div>` : '';

    summary.innerHTML = `
      <div class="gms-inner">
        <div class="gms-header">
          <div class="gms-header-line" style="background:${topColor}"></div>
          <h2 class="gms-title">${t.summary_title}</h2>
          <div class="gms-header-badges">
            ${newCount > 0 ? `<span class="gms-badge gms-badge--count">${newCount === 1 ? t.summary_new_one(newCount) : t.summary_new_many(newCount)}</span>` : ''}
            ${rateupCount > 0 ? `<span class="gms-badge gms-badge--50">★ ${t.summary_rateup}${rateupCount > 1 ? ` ×${rateupCount}` : ''}</span>` : ''}
            ${hasRare ? `<span class="gms-badge gms-badge--rare">${t.summary_rare}</span>` : ''}
            ${data.garanzia_multi ? `<span class="gms-badge gms-badge--guarantee"><i class="fa-solid fa-shield"></i> ${t.summary_guarantee}</span>` : ''}
          </div>
          <div class="gms-distribution">${distribution}</div>
          ${meta ? `<div class="gms-meta">${meta}</div>` : ''}
        </div>
        ${bestHtml}
        <div class="gms-cards">${cards}</div>
        <div class="gms-footer">
          <button class="gms-btn gms-btn--primary" id="btn-multi-again">
            ${t.btn_multi_again}
          </button>
          <button class="gms-btn gms-btn--ghost" id="btn-summary-close">
            ${t.btn_close}
          </button>
          <a href="${newCount > 0 ? 'inventario?s=new' : 'inventario'}" class="gms-btn gms-btn--ghost">
            ${newCount > 0 ? t.summary_new_filter : t.btn_inventory}
          </a>
        </div>
      </div>`;

    // Una carta del riepilogo apre il personaggio nell'inventario.
    summary.querySelectorAll('[data-summary-idx]').forEach((cardEl) => {
      cardEl.addEventListener('click', () => {
        const r = results[Number(cardEl.dataset.summaryIdx)];
        const id = getPulledCharacterId(r);
        if (id) window.location.href = `inventario?c=${encodeURIComponent(id)}`;
      });
      cardEl.title = t.summary_open;
    });

    $('btn-summary-close')?.addEventListener('click', () => {
      summary.style.display = 'none';
      state.isMulti       = false;
      state.multiSkipping = false;
      closeOverlay();
    });
    $('btn-multi-again')?.addEventListener('click', (e) => {
      triggerMultiAgain(e, 'pointer');
    });
    state.phase = 'summary';
  }

  function triggerMultiAgain(e, hint = 'pointer') {
    if (!canStartPull()) return;
    if (window.GachaAntiCheat?.checkPreLocked?.()) {
      closeOverlay();
      return;
    }
    window.GachaAntiCheat?.capture?.(e, hint);
    // Il riepilogo lo toglie startMultiPull quando parte davvero (se il
    // saldo non basta e si annulla, resta dov'era).
    checkGachaBalanceAndConfirm(state.activeBannerId, 10, () => startMultiPull(state.activeBannerId));
  }


  /* ════════════════════════════════════════════════════
     REVEAL PRINCIPALE
  ════════════════════════════════════════════════════ */
  async function revealPull(data) {
    const p       = data.personaggio;
    const rarity  = normalizeRarity(p.rarità);
    const hasVideo = p.video_url && RARITY_VIDEO.has(rarity);

    setRarityOnOverlay(rarity);

    if (hasVideo) {
      await fadeToBlackThenVideo(p.video_url, data);
    } else {
      if (window.GachaEffects && RARITY_EFFECTS.has(rarity) && !state.isFastPull) {
        await GachaEffects.play(rarity);
      }
      await showCard(data);
    }
  }

  /* ════════════════════════════════════════════════════
     #1 — VIDEO + CARD OVERLAY DOPO 12s
  ════════════════════════════════════════════════════ */
  async function fadeToBlackThenVideo(videoUrl, data) {
    const velo = document.createElement('div');
    velo.style.cssText = 'position:absolute;inset:0;background:#000;z-index:30;opacity:0;transition:opacity .8s ease;pointer-events:none;';
    overlay.appendChild(velo);
    await delay(20);
    velo.style.opacity = '1';
    await delay(850);

    showPhase('video');
    velo.style.opacity = '0';
    setTimeout(() => velo.remove(), 800);

    await playRevealVideoWithEarlyCard(videoUrl, data);
  }

  async function playRevealVideoWithEarlyCard(videoUrl, data) {
    videoEl.src    = videoUrl.startsWith('/') ? videoUrl : `/vid/${videoUrl}`;
    videoEl.muted  = isMuted;
    videoEl.volume = globalVolume;
    videoEl.load();
    videoUnmuteBtn.style.display = 'none';

    let cardShown = false;

    // #1 — Mostra la card dopo VIDEO_CARD_DELAY_MS con video ancora in play come sfondo
    const cardTimer = setTimeout(async () => {
      if (!cardShown) {
        cardShown = true;
        await showCardOverVideo(data);
      }
    }, VIDEO_CARD_DELAY_MS);

    return new Promise(resolve => {
      let resolved = false;
      const done = async () => {
        if (resolved) return;
        resolved = true;
        clearTimeout(safeguard);
        clearTimeout(cardTimer);
        videoEl.removeEventListener('ended', done);
        videoEl.removeEventListener('error', done);
        // Se il video finisce prima che la card sia apparsa, mostrala ora
        if (!cardShown) {
          cardShown = true;
          videoEl.pause();
          videoEl.src = '';
          hideSkipBtn();
          await showCard(data);
        } else {
          // Card già visibile, video finito — lascia il video (src vuoto silenzioso)
          videoEl.pause();
          videoEl.src = '';
        }
        resolve();
      };

      const safeguard = setTimeout(done, 90000);
      videoEl.addEventListener('ended', done, { once: true });
      videoEl.addEventListener('error', done, { once: true });

      const pp = videoEl.play();
      if (pp) pp.then(() => triggerLobotomyFlash(data)).catch(() => {
        videoEl.muted = true;
        videoEl.play().then(() => triggerLobotomyFlash(data)).catch(() => done());
      });
    });
  }

  // Mostra card in overlay sovrapposta al video (video come sfondo)
  async function showCardOverVideo(data) {
    const p      = data.personaggio ?? data;
    const rarity = normalizeRarity(p.rarità);
    const color  = RARITY_COLORS[rarity] ?? '#fff';

    cardImg.src = p.img_url ? `/img/${p.img_url}` : '/img/cassa.png';
    cardImg.alt = characterName(p, '');
    cardName.textContent         = characterName(p);
    cardRarityBar.className      = `gacha-card-rarity-bar rarity-${rarity}`;
    cardRarityLabel.textContent  = rarityLabel(normalizeRarity(p.rarità ?? ''));
    cardBgGlow.style.background  = `radial-gradient(circle,${color}55 0%,transparent 70%)`;

    cardNewBadge.style.display = data.is_new ? '' : 'none';
    card50Win.style.display    = 'none';
    card50Loss.style.display   = 'none';
    if      (data.vinto_50_50 === 1) card50Win.style.display  = '';
    else if (data.vinto_50_50 === 0) card50Loss.style.display = '';

    if (btnInventory) btnInventory.style.display = '';
    spawnParticles(color, rarity);

    // #1 — Mostra card sovrapposta, video resta sotto
    // Il video continua in background, phase-video resta visibile
    // La card si sovrappone con position absolute
    const cardOverlay = document.createElement('div');
    cardOverlay.id = 'card-over-video';
    cardOverlay.style.cssText = `
      position:absolute;inset:0;z-index:15;
      display:flex;flex-direction:column;align-items:center;justify-content:center;
      gap:24px;padding:20px 20px calc(20px + var(--safe-bot,0px));
      opacity:0;transition:opacity .7s ease;
      background:transparent;
    `;

    // Clona card e actions in questo layer
    const cardClone   = gachaCard.cloneNode(true);
    const actClone    = $('overlay-actions').cloneNode(true);
    cardClone.id      = 'gacha-card-video-clone';
    cardClone.classList.remove('is-revealed','is-idle');
    cardOverlay.appendChild(cardClone);
    cardOverlay.appendChild(actClone);
    phaseVideo.appendChild(cardOverlay);

    // Collega pulsanti clone
    const cloneClose = cardOverlay.querySelector('#btn-close-overlay');
    const cloneAgain = cardOverlay.querySelector('#btn-pull-again');
    const cloneMulti = cardOverlay.querySelectorAll('[id^="btn-multi"]');

    cloneClose?.addEventListener('click', () => {
      abortVideo();
      closeOverlay();
    });
    cloneAgain?.addEventListener('click', (e) => {
      triggerPullAgain(e, 'pointer', true);
    });
    cloneMulti.forEach(b => b.style.display = 'none');

    // Multi: collega Prossima
    const cloneNext = cardOverlay.querySelector('#btn-multi-next');
    const cloneSkip = cardOverlay.querySelector('#btn-multi-skip');
    if (state.isMulti && cloneNext) {
      const origNext = $('btn-multi-next');
      cloneNext.style.display = origNext?.style.display ?? 'none';
      cloneNext.textContent = origNext?.textContent ?? '';
      cloneNext.addEventListener('click', () => origNext?.click());
    }
    if (state.isMulti && cloneSkip) {
      const origSkip = $('btn-multi-skip');
      cloneSkip.style.display = origSkip?.style.display ?? 'none';
      cloneSkip.addEventListener('click', () => origSkip?.click());
    }

    // Carta visibile sopra il video: Invio, Spazio ed Esc fanno quello che
    // fanno i suoi pulsanti.
    if (!state.isMulti && state.overlayOpen && state.phase === 'anim') state.phase = 'card';

    await delay(40);
    cardOverlay.style.opacity = '1';
    const clone = cardOverlay.querySelector('.gacha-card') ?? cardClone;
    clone.classList.remove('is-revealed','is-idle');
    await delay(80);
    clone.classList.add('is-revealed');
    await delay(620);
    clone.classList.add('is-idle');
  }

  /* ════════════════════════════════════════════════════
     SHOW CARD (rarità senza video)
  ════════════════════════════════════════════════════ */
  async function showCard(data) {
    const p      = data.personaggio ?? data;
    const rarity = normalizeRarity(p.rarità);
    const color  = RARITY_COLORS[rarity] ?? '#fff';

    cardImg.src = p.img_url ? `/img/${p.img_url}` : '/img/cassa.png';
    cardImg.alt = characterName(p, '');
    cardName.textContent         = characterName(p);
    cardRarityBar.className      = `gacha-card-rarity-bar rarity-${rarity}`;
    cardRarityLabel.textContent  = rarityLabel(normalizeRarity(p.rarità ?? ''));
    cardBgGlow.style.background  = `radial-gradient(circle,${color}55 0%,transparent 70%)`;

    cardNewBadge.style.display = data.is_new ? '' : 'none';
    card50Win.style.display    = 'none';
    card50Loss.style.display   = 'none';
    if      (data.vinto_50_50 === 1) card50Win.style.display  = '';
    else if (data.vinto_50_50 === 0) card50Loss.style.display = '';

    // Multi: mostra/nascondi bottoni giusti
    const counter = $('multi-counter');
    if (state.isMulti) {
      if (btnPullAgain) btnPullAgain.style.display = 'none';
      if (btnClose) btnClose.style.display = 'none';
      if (btnInventory) btnInventory.style.display = 'none';
      setMultiActionButtonsPending();
      if (counter) counter.style.display = 'block';
    } else {
      if (btnPullAgain) btnPullAgain.style.display = '';
      if (btnClose) btnClose.style.display = '';
      if (btnInventory) btnInventory.style.display = '';
      hideMultiActionButtons();
      if (counter) counter.style.display = 'none';
    }

    if (state.canSkip) showSkipBtn();

    spawnParticles(color, rarity);
    showPhase('card');

    gachaCard.classList.remove('is-revealed','is-idle');
    await delay(40);
    gachaCard.classList.add('is-revealed');
    if (state.isMulti) {
      setTimeout(() => gachaCard.classList.add('is-idle'), 620);
      await delay(20);
      return;
    }
    await delay(620);
    gachaCard.classList.add('is-idle');
  }

  /* ════════════════════════════════════════════════════
     OVERLAY
  ════════════════════════════════════════════════════ */
  function openOverlay() {
    overlay.classList.add('is-visible');
    state.overlayOpen = true;
    lockPage();
  }

  /**
   * Con l'overlay aperto la pagina sotto e' inerte e il focus passa
   * all'overlay: prima il pulsante cliccato ("Apri 10x") restava
   * selezionato dietro, e Spazio lo ripremeva facendo partire una multi
   * sopra al riepilogo. Alla chiusura il focus torna dov'era solo per chi
   * usa la tastiera.
   */
  const pageRoots = () => [$('gacha-layout'), document.querySelector('nav.navbar, header.navbar, #navbar, .navbar')].filter(Boolean);
  function lockPage() {
    if (state.pageLocked) return;
    state.pageLocked = true;
    const active = document.activeElement;
    state.returnFocus = active && active !== document.body && !overlay.contains(active) ? active : null;
    state.returnFocusVisible = !!state.returnFocus?.matches?.(':focus-visible');
    pageRoots().forEach((el) => { el.inert = true; });
    overlay.tabIndex = -1;
    overlay.focus({ preventScroll: true });
  }
  function releasePage() {
    if (!state.pageLocked) return;
    state.pageLocked = false;
    pageRoots().forEach((el) => { el.inert = false; });
    const back = state.returnFocus;
    state.returnFocus = null;
    if (back && state.returnFocusVisible && document.contains(back)) back.focus({ preventScroll: true });
    else if (overlay.contains(document.activeElement)) document.activeElement.blur();
  }

  /**
   * La chiusura ripulisce l'overlay dopo la dissolvenza (0,4 s). Se nel
   * frattempo parte un'altra pull, prepareStart() fa la pulizia subito:
   * prima arrivava a pull gia' avviata (diceva "non sei una multi",
   * nascondeva i pulsanti giusti, poteva fermare un video).
   */
  let closeTimer = null;
  function closeOverlay() {
    stopAudio();
    overlay.classList.remove('is-visible');
    state.overlayOpen = false;
    state.phase = 'closing';
    state.multiWaiter = null;
    hideSkipBtn();

    // Rimuovi card-over-video se esiste
    $('card-over-video')?.remove();
    $('phase-summary') && ($('phase-summary').style.display = 'none');

    clearTimeout(closeTimer);
    closeTimer = setTimeout(finishClose, 420);

    releasePage();
    unlockScroll();
  }

  function finishClose() {
    clearTimeout(closeTimer);
    closeTimer = null;
    // Eventi live: il riquadro «cosa ti ha dato l'evento» aspetta questo.
    document.dispatchEvent(new CustomEvent('gacha:closed'));
    setRarityOnOverlay('comune');
    gachaCard.classList.remove('is-revealed','is-idle');
    glowBurst.classList.remove('is-rainbow');
    phaseVideo.style.display   = 'none';
    phaseCard.style.display    = 'none';
    phaseOpening.style.display = 'flex';
    videoEl.pause();
    videoEl.src = '';
    card50Win.style.display  = 'none';
    card50Loss.style.display = 'none';
    cardNewBadge.style.display = 'none';
    state.canSkip    = false;
    state.isMulti    = false;
    particlesLayer.innerHTML = '';
    // Reset multi buttons
    $('btn-multi-next') && ($('btn-multi-next').style.display = 'none');
    $('btn-multi-skip') && ($('btn-multi-skip').style.display = 'none');
    $('multi-counter')  && ($('multi-counter').style.display  = 'none');
    if (btnPullAgain) btnPullAgain.style.display = '';
    if (!state.overlayOpen) state.phase = 'idle';
    removeExhaustedBanners();
  }

  function showPhase(p) {
    phaseOpening.style.display = p === 'opening' ? 'flex' : 'none';
    phaseVideo.style.display   = p === 'video'   ? 'flex' : 'none';
    phaseCard.style.display    = p === 'card'    ? 'flex' : 'none';
    // Il riepilogo non resta mai sotto a un'altra fase.
    const summary = $('phase-summary');
    if (summary) summary.style.display = 'none';
  }

  // Interrompe qualsiasi video in corso e pulisce lo stato
  function abortVideo() {
    if (state._videoAbortFn) { state._videoAbortFn(); state._videoAbortFn = null; }
    videoEl.pause();
    videoEl.src = '';
    state.videoPlaying = false;
    $('card-over-video')?.remove();
    document.getElementById('card-timer-shield')?.remove();
  }

  function setRarityOnOverlay(rarity) {
    overlay.setAttribute('data-rarity', rarity);
    const color = RARITY_COLORS[rarity] ?? '#fff';
    overlay.style.setProperty('--banner-accent',      color);
    overlay.style.setProperty('--banner-accent-glow', color + '55');
    glowBurst.classList.toggle('is-rainbow', rarity === 'speciale');
  }

  function setButtonHiddenButReserved(btn, hidden) {
    if (!btn) return;
    btn.style.display = '';
    btn.style.visibility = hidden ? 'hidden' : '';
    btn.style.pointerEvents = hidden ? 'none' : '';
    btn.setAttribute('aria-hidden', hidden ? 'true' : 'false');
    btn.setAttribute('aria-disabled', hidden ? 'true' : 'false');
    btn.tabIndex = hidden ? -1 : 0;
  }

  function setButtonVisibleButDisabled(btn) {
    if (!btn) return;
    btn.style.display = '';
    btn.style.visibility = '';
    btn.style.pointerEvents = 'none';
    btn.setAttribute('aria-hidden', 'false');
    btn.setAttribute('aria-disabled', 'true');
    btn.tabIndex = -1;
  }

  function setMultiActionButtonsPending() {
    if (state.multiActionsReady) return;
    const btnNext = $('btn-multi-next');
    const btnSkip = $('btn-multi-skip');
    if (btnNext && !btnNext.innerHTML.trim()) btnNext.innerHTML = t.btn_next_label;
    if (btnSkip && !btnSkip.innerHTML.trim()) btnSkip.innerHTML = t.btn_skip_inject;
    if (state.multiActionsShownOnce) {
      setButtonVisibleButDisabled(btnNext);
      setButtonVisibleButDisabled(btnSkip);
    } else {
      setButtonHiddenButReserved(btnNext, true);
      setButtonHiddenButReserved(btnSkip, true);
    }
  }

  function showMultiActionButtons(idx, total, isLast) {
    state.multiActionsReady = true;
    state.multiActionsShownOnce = true;
    const btnNext = $('btn-multi-next');
    const btnSkip = $('btn-multi-skip');
    if (btnNext) {
      btnNext.innerHTML = isLast ? t.btn_summary : t.btn_next(idx + 1, total);
    }
    if (btnSkip) {
      btnSkip.innerHTML = t.btn_skip_inject;
    }
    setButtonHiddenButReserved(btnNext, false);
    setButtonHiddenButReserved(btnSkip, isLast);
  }

  function hideMultiActionButtons() {
    state.multiActionsReady = false;
    ['btn-multi-next', 'btn-multi-skip'].forEach((id) => {
      const btn = $(id);
      if (!btn) return;
      btn.style.display = 'none';
      btn.style.visibility = '';
      btn.style.pointerEvents = '';
      btn.removeAttribute('aria-hidden');
      btn.removeAttribute('aria-disabled');
      btn.removeAttribute('tabindex');
    });
  }

  function getPulledCharacterId(data) {
    const p = data?.personaggio ?? data ?? {};
    return Number(p.id ?? p.personaggio_id ?? p.character_id ?? p.id_personaggio ?? 0);
  }

  function triggerLobotomyFlash(data) {
    if (!gachaFlash || getPulledCharacterId(data) !== LOBOTOMY_CHARACTER_ID) return;
    const p = data?.personaggio ?? data;
    if (p && typeof p === 'object') {
      if (p._lobotomyFlashPlayed) return;
      p._lobotomyFlashPlayed = true;
    }

    gachaFlash.classList.remove('is-lobotomy');
    void gachaFlash.offsetWidth;
    gachaFlash.classList.add('is-lobotomy');
    setTimeout(() => gachaFlash.classList.remove('is-lobotomy'), 1800);
  }

  /* ════════════════════════════════════════════════════
     SKIP BUTTON (resta solo per compatibilita': nella pagina non c'e')
  ════════════════════════════════════════════════════ */
  function showSkipBtn() {
    if (!skipBtn) return;
    skipBtn.style.display = 'flex';
    clearTimeout(state.skipTimeout);
    state.skipTimeout = setTimeout(hideSkipBtn, 5000);
  }
  function hideSkipBtn() {
    if (!skipBtn) return;
    skipBtn.style.display = 'none';
    clearTimeout(state.skipTimeout);
  }

  /* ════════════════════════════════════════════════════
     OVERLAY BUTTONS
  ════════════════════════════════════════════════════ */
  function triggerPullAgain(e, hint = 'pointer', fromVideo = false) {
    // Solo dalla carta di una pull finita (mai dal riepilogo o durante un'altra).
    if (state.isPulling || state.phase !== 'card') return;
    if (window.GachaAntiCheat?.checkPreLocked?.()) {
      abortVideo();
      closeOverlay();
      return;
    }
    window.GachaAntiCheat?.capture?.(e, hint);

    const { godos: costGodos, shards: costShards } = pullCost(state.activeBannerId, 1);

    // Check balance first BEFORE changing overlay phase to opening
    if (state.godoshards < costShards) {
      const pointsCost = godosNeeded(costGodos);
      if (state.soldi < pointsCost) {
        abortVideo();
        closeOverlay();
        showFundsModal({ bannerId: state.activeBannerId, quantity: 1, missingShards: costShards - state.godoshards, pointsCost, canConvert: false, onConfirm: () => {} });
        return;
      }
    }

    checkGachaBalanceAndConfirm(state.activeBannerId, 1, () => {
      stopAudio();
      abortVideo(); // cancella eventuale video in corso e pulisce il DOM
      gachaCard.classList.remove('is-revealed','is-idle');
      showPhase('opening');
      setRarityOnOverlay('comune');
      hideSkipBtn();
      state.isFastPull = false;
      if (fromVideo && btnPullAgain) btnPullAgain.style.display = '';
      setTimeout(() => pullAgainFromOverlay(), 80);
    });
  }

  function initOverlayButtons() {
    btnPullAgain?.addEventListener('click', (e) => {
      triggerPullAgain(e, 'pointer', false);
    });

    btnClose?.addEventListener('click', () => {
      if (state.isPulling) return;
      closeOverlay();
    });
  }

  async function pullAgainFromOverlay() {
    if (state.isPulling || state.phase !== 'card' || !state.overlayOpen) return;

    const bannerView = document.getElementById('banner-view-' + state.activeBannerId) || document.getElementById('banner-view-standard');
    const costPunti = bannerView ? parseInt(bannerView.dataset.costo || '100') : 100;
    const costShards = Math.ceil(costPunti / 100);

    state.isPulling  = true;
    state.isFastPull = false;
    state.phase      = 'anim';
    stopAudio();
    // Assicura che non ci siano residui del video precedente
    abortVideo();
    $('card-over-video')?.remove();

    const payload = { banner_id: state.activeBannerId, quantity: 1, lang };
    if (window.GachaAntiCheat?.buildPayload) payload.ac = window.GachaAntiCheat.buildPayload(state.activeBannerId, 'single');
    if (state.adminForceRarity) payload.force_rarity = state.adminForceRarity;
    if (state.adminForceCharacterId) payload.force_character_id = state.adminForceCharacterId;

    try {
      const resp = await fetch(API_PULL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN, 'X-Gacha-Client': 'web-ui' },
        body: JSON.stringify(payload),
        credentials: 'same-origin',
      });
      if (!resp.ok) {
        const err = await resp.json().catch(() => ({}));
        if (err.code === 'ANTICHEAT_CHALLENGE' && window.GachaAntiCheat?.handleBlocked) {
          closeOverlay();
          window.GachaAntiCheat.handleBlocked(err);
          return;
        }
        throw new Error(err.message ?? t.err_http(resp.status));
      }
      const data = await resp.json();
      if (data.status !== 'success') throw new Error(data.message);
      window.GachaAntiCheat?.syncFromServer?.(data);

      state.soldi        = data.soldi_rimasti ?? state.soldi;
      state.godoshards   = data.shards_rimaste ?? state.godoshards;
      state.pityStandard = data.pity_standard ?? state.pityStandard;
      state.pityEvento   = data.pity_evento   ?? state.pityEvento;
      state.garantito    = data.garantito     ?? state.garantito;
      applyServerState(data, state.activeBannerId);
      window._lastPullData = data;

      // Notice banner removed

      const rarity = normalizeRarity(data.personaggio.rarità);
      state.canSkip = !data.is_new && !RARITY_NO_SKIP.has(rarity);
      preloadPullMedia([data]);
      if (!RARITY_VIDEO.has(rarity)) playPullAudio(data);

      await delay(900);
      await revealPull(data);
      settleOnCard();
      updateBannerUI();
      triggerAchievements(data);
    } catch(err) {
      console.error('[Gacha] Pull again error:', err);
      closeOverlay();
      showToast(err.message ?? t.err_retry, 'error');
    } finally {
      state.isPulling = false;
    }
  }

  /* ════════════════════════════════════════════════════
     GachaUI (per riscattaCodice)
  ════════════════════════════════════════════════════ */
  window.GachaUI = {
    showToast,
    openRevealWithData: async (p) => {
      if (state.isPulling || !START_PHASES.includes(state.phase)) return;
      prepareStart();
      state.phase = 'anim';
      lockScroll();
      openOverlay();
      showPhase('card');
      setRarityOnOverlay(normalizeRarity(p.rarità ?? ''));
      await delay(60);
      await showCard({ personaggio: p, is_new: true, vinto_50_50: null });
      settleOnCard();
    },
    // Usato da riscattaCodice() per aggiornare i punti dopo un redeem di tipo 'punti'
    setSoldi: (nuoviSoldi) => {
      state.soldi = nuoviSoldi;
      updateBannerUI();
    },
    setShards: (nuoviShards) => {
      state.godoshards = nuoviShards;
      updateBannerUI();
    },
    // Impostazioni: volume e audio delle pull (gli stessi del pulsante flottante).
    getAudio: () => ({ volume: globalVolume, muted: isMuted }),
    setVolume: (v) => {
      globalVolume = Math.min(Math.max(Number(v) || 0, 0), 1);
      localStorage.setItem(volumeKey, String(globalVolume));
      if (globalVolume > 0 && isMuted) { isMuted = false; localStorage.setItem(muteKey, 'false'); }
      applyAudio();
    },
    setMuted: (m) => {
      isMuted = !!m;
      localStorage.setItem(muteKey, String(isMuted));
      applyAudio();
    },
    getPity: (group) => state.pityGroups[group] || null,
    getState: () => ({ soldi: state.soldi, godoshards: state.godoshards, godosPerShard: state.godosPerShard, activeBannerId: state.activeBannerId }),
    isBusy: () => state.isPulling || state.overlayOpen,
    switchBanner: (key) => switchBanner(key),
  };

  /* ════════════════════════════════════════════════════
     UPDATE BANNER UI
  ════════════════════════════════════════════════════ */
  function updateBannerUI() {
    $$('.user-points-val').forEach(el =>
      el.textContent = state.soldi.toLocaleString(t.locale)
    );
    $$('.user-shards-val').forEach(el =>
      el.textContent = state.godoshards.toLocaleString(t.locale)
    );

    // Il pity e' per gruppo: i banner evento condividono lo stesso.
    $$('.lb-view[data-pity-gruppo]').forEach(view => {
      const group = view.dataset.pityGruppo;
      const g = state.pityGroups[group] || {};
      const counter = Number(g.contatore || 0);
      const hard = Number(view.dataset.pityHard || 80);
      const soft = Number(view.dataset.pitySoft || 65);
      const soglia = view.dataset.pitySoglia || 'segreto';
      const tier = escapeHtml(pityTierLabel(soglia));

      const fill = view.querySelector('[data-pity-fill]');
      if (fill) {
        fill.style.width = Math.min(100, counter / Math.max(1, hard) * 100) + '%';
        fill.parentElement?.setAttribute('aria-valuenow', String(counter));
      }
      view.querySelectorAll('[data-pity-num], [data-pity-mini]').forEach(el => {
        if (el.textContent !== String(counter)) {
          el.textContent = String(counter);
          el.classList.remove('is-bumped'); void el.offsetWidth; el.classList.add('is-bumped');
        }
      });
      const note = view.querySelector('[data-pity-note]');
      if (note) {
        // La pull garantita e' la numero `hard`: con pity hard-1 e' la prossima.
        let html; let active;
        if (counter + 1 >= hard) { html = t.pity_next(tier); active = true; }
        else if (counter >= soft) { html = escapeHtml(t.pity_soft); active = true; }
        else { html = t.pity_within(tier, Math.max(1, hard - counter)); active = false; }
        note.innerHTML = html;
        note.classList.toggle('is-active', active);
        view.querySelector('[data-pity-box]')?.classList.toggle('is-soft', active);
      }
      view.querySelectorAll('[data-garantito-badge]').forEach(el => { el.style.display = g.garantito ? '' : 'none'; });

      const key = view.dataset.bannerId;
      const banner = bannersByKey.get(key);
      const uso = banner?.uso;
      if (uso) {
        const free = Number(uso.gratis_rimaste || 0);
        view.dataset.gratis = String(free);
        const freeChip = view.querySelector('[data-free-chip]');
        if (freeChip) {
          freeChip.hidden = !(free > 0);
          const text = freeChip.querySelector('[data-free-text]');
          if (text) text.textContent = t.free_today(free);
        }
        view.querySelectorAll('[data-free-badge], [data-cost-free]').forEach(el => { el.hidden = !(free > 0); });
        view.querySelectorAll('[data-cost-paid]').forEach(el => { el.hidden = free > 0; });
        const total = view.querySelector('[data-limit-total] span');
        if (total && uso.limite) total.textContent = t.limit_total(uso.totale, uso.limite);
        const day = view.querySelector('[data-limit-day] span');
        if (day && uso.limite_giorno) day.textContent = t.limit_day(uso.oggi, uso.limite_giorno);

        // Le carte del banner nell'elenco.
        $$(`[data-banner-select="${CSS.escape(key)}"]`).forEach(card => {
          const cf = card.querySelector('[data-card-free]');
          if (cf) {
            if (free > 0) cf.lastChild.textContent = ' ' + t.card_free(free);
            else cf.remove();
          }
          const cl = card.querySelector('[data-card-left]');
          if (cl && uso.limite) cl.lastChild.textContent = ' ' + t.card_left(Math.max(0, uso.limite - uso.totale));
        });
      }
    });
  }

  /** Cosa garantisce il pity, in parole: "Segreto", "Speciale o Segreto"... */
  function pityTierLabel(soglia) {
    const tiers = INIT.tierLabels || {};
    if (soglia === 'speciale') return tiers.speciale || rarityLabels.speciale || soglia;
    if (soglia === 'segreto' || soglia === 'theone') return tiers.segreto || rarityLabels.segreto || soglia;
    return t.tier_up(rarityLabels[soglia] || soglia);
  }

  /**
   * Aggiorna lo stato locale con la risposta di una pull: pity del gruppo
   * del banner, pity storici, limiti e pull gratuite rimaste.
   */
  function applyServerState(data, bannerId) {
    if (!data) return;
    if (data.pity?.gruppo) {
      state.pityGroups[data.pity.gruppo] = { contatore: data.pity.contatore, garantito: data.pity.garantito ? 1 : 0 };
    }
    if (state.pityGroups.standard && data.pity_standard != null) state.pityGroups.standard.contatore = data.pity_standard;
    if (state.pityGroups.evento && data.pity_evento != null) {
      state.pityGroups.evento.contatore = data.pity_evento;
      state.pityGroups.evento.garantito = data.garantito ? 1 : 0;
    }
    const banner = bannersByKey.get(String(data.banner_id ?? bannerId));
    if (banner && data.uso) banner.uso = data.uso;
    if (data.destino && banner?.destino) {
      banner.destino.punti = data.destino.punti;
      const box = document.querySelector(`[data-destiny][data-banner="${CSS.escape(String(banner.key))}"] [data-destiny-points]`);
      if (box) box.textContent = t.destiny_points(data.destino.punti, data.destino.max);
    }
    // Eventi live: pull gratis dell'evento rimaste e riquadro del risparmio.
    if (data.evento) window.LootboxEvents?.afterPull?.(data.evento, data.banner_id ?? bannerId);
  }

  /**
   * Banner con un limite fisso per utente (es. principiante): finite le
   * pull sparisce, come fa il server al prossimo caricamento. Quello
   * giornaliero no, domani si ricomincia.
   */
  function removeExhaustedBanners() {
    if (state.isPulling || state.overlayOpen) return;
    for (const [key, banner] of bannersByKey) {
      const uso = banner.uso;
      if (!uso || !uso.limite || uso.totale < uso.limite) continue;
      if (!$(`banner-view-${key}`)) continue;

      if (state.activeBannerId === key) {
        const next = document.querySelector('.lb-rail [data-banner-select="standard"]')
          || document.querySelector(`.lb-rail [data-banner-select]:not([data-banner-select="${CSS.escape(key)}"])`);
        if (next) switchBanner(next.dataset.bannerSelect, next.dataset.bannerType);
      }
      window.LootboxUI?.removeBanner?.(key);
      bannersByKey.delete(key);
      showToast(t.banner_done(banner.nome));
    }
  }

  /**
   * Costo di una pull in Godos e Shards, al cambio attuale e con le pull
   * gratis (del giorno e di un evento live). Con un evento `data-costo` e'
   * gia' il prezzo scontato (lo tiene aggiornato lootbox-eventi.js).
   */
  function pullCost(bannerId, quantity) {
    const bannerView = document.getElementById('banner-view-' + bannerId) || document.getElementById('banner-view-standard');
    const single = bannerView ? parseInt(bannerView.dataset.costo || '0', 10) : 0;
    const freeDay = bannerView ? parseInt(bannerView.dataset.gratis || '0', 10) : 0;
    const freeEvent = bannerView ? parseInt(bannerView.dataset.gratisEvento || '0', 10) : 0;
    const free = Math.min(quantity, freeDay + freeEvent);
    const godos = single * Math.max(0, quantity - free);
    return { godos, shards: godos > 0 ? Math.ceil(godos / state.godosPerShard) : 0 };
  }

  /* ════════════════════════════════════════════════════
     PARTICELLE
  ════════════════════════════════════════════════════ */
  function spawnParticles(color, rarity) {
    const mob=window.innerWidth<768;
    const count=rarity==='theone'?mob?30:70:rarity==='segreto'?mob?25:60:
      rarity==='speciale'?mob?20:50:rarity==='leggendario'?mob?15:40:
      rarity==='epico'?mob?10:28:mob?6:15;
    const frag=document.createDocumentFragment();
    for(let i=0;i<count;i++){
      const p=document.createElement('div'),sz=3+Math.random()*5,ang=Math.random()*Math.PI*2;
      const d=80+Math.random()*200,dur=600+Math.random()*900;
      p.className='gacha-particle';
      p.style.cssText=`width:${sz}px;height:${sz}px;background:${color};box-shadow:0 0 ${sz*2}px ${color};--px:${Math.cos(ang)*d}px;--py:${Math.sin(ang)*d}px;--dur:${dur}ms;`;
      frag.appendChild(p);
      setTimeout(()=>p.remove(),dur+100);
    }
    particlesLayer.appendChild(frag);
  }

  /* ════════════════════════════════════════════════════
     AUDIO
  ════════════════════════════════════════════════════ */
  function stopAudio() {
    if (!audioEl) return;
    audioEl.pause(); audioEl.currentTime = 0; audioEl.src = '';
  }
  function playAudio(url) {
    if (!url) return Promise.resolve(false);
    stopAudio();
    try {
      audioEl.src = url.startsWith('/') ? url : `/audio/${url}`;
      audioEl.currentTime = 0;
      audioEl.volume = globalVolume;
      audioEl.muted = isMuted;
      const playPromise = audioEl.play();
      return playPromise
        ? playPromise.then(() => true).catch(() => false)
        : Promise.resolve(true);
    } catch(e) {
      return Promise.resolve(false);
    }
  }
  function playPullAudio(data) {
    const p = data?.personaggio ?? data ?? {};
    playAudio(p.audio_url).then((started) => {
      if (started) triggerLobotomyFlash(data);
    });
  }
  function mediaSrc(path, base) {
    if (!path) return '';
    return String(path).startsWith('/') ? String(path) : `${base}${path}`;
  }
  function rememberPreload(src, loader) {
    if (!src || mediaPreloadCache.has(src)) return;
    mediaPreloadCache.set(src, loader);
    if (mediaPreloadCache.size > 40) {
      const oldest = mediaPreloadCache.keys().next().value;
      mediaPreloadCache.delete(oldest);
    }
  }
  function preloadSecretVideo(p) {
    const rarity = normalizeRarity(p?.rarità);
    const videoSrc = mediaSrc(p?.video_url, '/vid/');
    if (!videoSrc || !RARITY_VIDEO.has(rarity) || mediaPreloadCache.has(videoSrc)) return;

    const link = document.createElement('link');
    link.rel = 'preload';
    link.as = 'video';
    link.href = videoSrc;
    link.fetchPriority = 'high';
    document.head.appendChild(link);

    const video = document.createElement('video');
    video.preload = 'auto';
    video.muted = true;
    video.playsInline = true;
    video.src = videoSrc;
    video.load();
    rememberPreload(videoSrc, { link, video });
  }
  function preloadPullMedia(results) {
    const pulls = results || [];

    pulls.forEach((result) => {
      const p = result?.personaggio ?? result ?? {};
      preloadSecretVideo(p);
    });

    pulls.forEach((result) => {
      const p = result?.personaggio ?? result ?? {};
      const imgSrc = mediaSrc(p.img_url, '/img/');
      if (imgSrc && !mediaPreloadCache.has(imgSrc)) {
        const img = new Image();
        img.src = imgSrc;
        rememberPreload(imgSrc, img);
      }

      const rarity = normalizeRarity(p.rarità);
      const audioSrc = mediaSrc(p.audio_url, '/audio/');
      if (audioSrc && !RARITY_VIDEO.has(rarity) && !mediaPreloadCache.has(audioSrc)) {
        const audio = new Audio();
        audio.preload = 'auto';
        audio.src = audioSrc;
        audio.load();
        rememberPreload(audioSrc, audio);
      }
    });
  }

  let audioUi = null;
  /** Applica volume e muto a audio, video e controlli (pulsante e impostazioni). */
  function applyAudio() {
    if (audioEl) { audioEl.volume = globalVolume; audioEl.muted = isMuted; }
    if (videoEl) { videoEl.volume = globalVolume; videoEl.muted = isMuted; }
    audioUi?.();
    document.dispatchEvent(new CustomEvent('lootbox:audio', { detail: { volume: globalVolume, muted: isMuted } }));
  }

  function initFloatingAudioBtn() {
    const container = document.querySelector('[data-floating-audio]');
    if (!container) return;

    const btn = container.querySelector('.profile-floating-audio-btn');
    const icon = btn.querySelector('i');
    const slider = container.querySelector('.profile-floating-audio-slider');

    const updateUI = () => {
      if (isMuted || globalVolume === 0) {
        icon.className = 'fa-solid fa-volume-xmark';
        slider.value = '0';
      } else {
        icon.className = globalVolume < 0.5 ? 'fa-solid fa-volume-low' : 'fa-solid fa-volume-high';
        slider.value = String(globalVolume);
      }
      if (audioEl) {
        audioEl.volume = globalVolume;
        audioEl.muted = isMuted;
      }
      if (videoEl) {
        videoEl.volume = globalVolume;
        videoEl.muted = isMuted;
      }
    };
    audioUi = updateUI;

    updateUI();

    const toggleMute = () => {
      isMuted = !isMuted;
      localStorage.setItem(muteKey, String(isMuted));
      applyAudio();
    };

    btn.addEventListener('click', () => {
      toggleMute();
    });

    document.addEventListener('click', (e) => {
      if (!container.contains(e.target)) {
        container.classList.remove('show-slider');
      }
    });

    slider.addEventListener('input', () => {
      const val = Number(slider.value);
      globalVolume = val;
      isMuted = (val === 0);
      localStorage.setItem(volumeKey, String(val));
      localStorage.setItem(muteKey, String(isMuted));
      applyAudio();
    });
  }

  /* ════════════════════════════════════════════════════
     SCROLL LOCK
  ════════════════════════════════════════════════════ */
  let _tl = null;
  function lockScroll() {
    document.body.style.overflow = 'hidden';
    if (_tl) return;
    _tl = e => e.preventDefault();
    document.addEventListener('touchmove', _tl, { passive:false });
  }
  function unlockScroll() {
    document.body.style.overflow = '';
    if (_tl) { document.removeEventListener('touchmove', _tl); _tl = null; }
  }

  /* ════════════════════════════════════════════════════
     TOAST
  ════════════════════════════════════════════════════ */
  let _tt = null;
  function showToast(msg, type='info') {
    if (!toastEl) return;
    toastEl.textContent = msg;
    toastEl.className = `gacha-toast${type==='error'?' gacha-toast--error':''}`;
    toastEl.classList.add('is-visible');
    clearTimeout(_tt);
    _tt = setTimeout(() => toastEl.classList.remove('is-visible'), 3500);
  }

  /* ════════════════════════════════════════════════════
     TASTIERA
     Un solo gestore, e cosa fa un tasto dipende dalla fase:
       pagina          Spazio = Apri 1x
       animazione      niente (sfera, effetti e video non si saltano)
       carta singola   Invio / Spazio = Apri ancora, Esc = Chiudi
       carta multi     Invio / Spazio = Prossima, S / Esc = Salta
                       (si ferma comunque sulle carte da vedere per forza)
       riepilogo       Invio = Apri x10, Esc = Chiudi
       chiusura        niente
     I tasti tenuti premuti non contano. Se col Tab e' selezionato un
     pulsante dell'overlay, Invio e Spazio premono quello e basta.
  ════════════════════════════════════════════════════ */
  const SHORTCUT_KEYS = new Set(['Space', 'Enter', 'NumpadEnter', 'KeyS', 'Escape']);

  /** Il pulsante visibile: quello sopra al video se c'e', altrimenti l'originale. */
  function overlayButton(id) {
    return document.querySelector(`#card-over-video #${id}`) || $(id);
  }

  function initKeyboard() {
    document.addEventListener('keydown', (e) => {
      if (!SHORTCUT_KEYS.has(e.code) || e.ctrlKey || e.metaKey || e.altKey) return;
      // Un pop-up aperto (impostazioni, conversione...) si prende i tasti.
      if (window.LootboxModal?.anyOpen()) return;

      const activate = e.code === 'Space' || e.code === 'Enter' || e.code === 'NumpadEnter';
      if (e.repeat) {
        // Anche la pressione "nativa" di un pulsante a tasto tenuto giu'.
        if (state.overlayOpen && activate) e.preventDefault();
        return;
      }

      if (state.phase === 'idle') {
        if (e.code !== 'Space') return;
        if (e.target?.closest?.('input, textarea, select, button, a, [contenteditable], .modal, dialog')) return;
        e.preventDefault();
        if (!canStartPull()) return;
        if (window.GachaAntiCheat?.checkPreLocked?.()) return;
        window.GachaAntiCheat?.capture?.(e, 'keyboard');
        const bannerId = state.activeBannerId;
        checkGachaBalanceAndConfirm(bannerId, 1, () => {
          state.isFastPull = false;
          startPull(bannerId);
        });
        return;
      }

      if (!state.overlayOpen) return;
      if (activate && e.target?.closest?.('#gacha-overlay button, #gacha-overlay a')) return;
      if (activate || e.code === 'Escape') e.preventDefault();

      switch (state.phase) {
        case 'card':
          if (activate) triggerPullAgain(e, 'keyboard', !!document.querySelector('#card-over-video'));
          else if (e.code === 'Escape') overlayButton('btn-close-overlay')?.click();
          break;
        case 'multi-wait': {
          const w = state.multiWaiter;
          if (!w) break;
          if (activate) w.next();
          else if (e.code === 'Escape' || (e.code === 'KeyS' && !w.isLast)) {
            e.preventDefault();
            w.skip();
          }
          break;
        }
        case 'summary':
          if (e.code === 'Enter' || e.code === 'NumpadEnter') triggerMultiAgain(e, 'keyboard');
          else if (e.code === 'Escape') $('btn-summary-close')?.click();
          break;
        default:
          // anim, closing: niente
          break;
      }
    });
  }

  /* ════════════════════════════════════════════════════
     ADMIN CHEATS
  ════════════════════════════════════════════════════ */
  function initAdminCheats() {
    $$('.admin-force-rarity').forEach(cb => {
      cb.addEventListener('change', () => {
        $$('.admin-force-rarity').forEach(o => { if(o!==cb) o.checked=false; });
        state.adminForceRarity = cb.checked ? cb.dataset.rarity : null;
        if (cb.checked) {
          $$('.admin-force-character').forEach(o => { o.checked = false; });
          state.adminForceCharacterId = null;
        }
      });
    });
    $$('.admin-force-character').forEach(cb => {
      cb.addEventListener('change', () => {
        $$('.admin-force-character').forEach(o => { if(o!==cb) o.checked=false; });
        state.adminForceCharacterId = cb.checked ? Number(cb.dataset.characterId || 0) : null;
        if (cb.checked) {
          $$('.admin-force-rarity').forEach(o => { o.checked = false; });
          state.adminForceRarity = null;
        }
      });
    });
  }

  /* ════════════════════════════════════════════════════
     VALUTE PRIMA DELLA PULL
     Se mancano Shards si convertono i Godos (pop-up "Completa la
     pull"); se mancano anche i Godos lo stesso pop-up manda allo shop.
  ════════════════════════════════════════════════════ */
  function checkGachaBalanceAndConfirm(bannerId, quantity, onSuccess) {
    const bannerView = document.getElementById('banner-view-' + bannerId);
    if (bannerView?.dataset.stato === 'prossimamente') {
      showToast(t.soon_toast, 'error');
      return;
    }
    const { godos: costPunti, shards: costShards } = pullCost(bannerId, quantity);

    if (costPunti === 0 || state.godoshards >= costShards) {
      onSuccess();
      return;
    }

    const missingShards = costShards - state.godoshards;
    const pointsCost = godosNeeded(costPunti);
    showFundsModal({ bannerId, quantity, missingShards, pointsCost, canConvert: state.soldi >= pointsCost, onConfirm: onSuccess });
  }

  /**
   * Godos che il server scala davvero per un costo (come gacha_pull): le
   * Shards pagano le unita' intere, il resto (un prezzo scontato non
   * multiplo del cambio) si paga in Godos esatti; se i Godos non bastano
   * per quel resto e avanza una Shard, si usa quella.
   */
  function godosNeeded(costGodos) {
    const gps = Math.max(1, state.godosPerShard || 100);
    const whole = Math.floor(costGodos / gps);
    const rest = costGodos - whole * gps;
    const useShards = Math.min(whole, state.godoshards);
    let godos = (whole - useShards) * gps + rest;
    if (rest > 0 && state.soldi < godos && state.godoshards > useShards) godos -= rest;
    return godos;
  }

  function showFundsModal(opts) {
    const banner = bannersByKey.get(String(opts.bannerId));
    const payload = {
      ...opts,
      bannerName: banner?.nome ?? '',
      soldi: state.soldi,
      shards: state.godoshards,
      costShards: pullCost(opts.bannerId, opts.quantity).shards,
    };
    if (window.LootboxUI?.funds) {
      window.LootboxUI.funds(payload);
      return;
    }
    if (opts.canConvert && confirm(t.convert_confirm(opts.pointsCost, opts.missingShards))) opts.onConfirm();
  }

  /* ════════════════════════════════════════════════════
     DESTINO: SCELTA DEL RATE-UP
  ════════════════════════════════════════════════════ */
  function initDestiny() {
    document.addEventListener('click', async (e) => {
      const opt = e.target.closest('[data-destiny-target]');
      if (!opt || state.isPulling) return;
      const box = opt.closest('[data-destiny]');
      if (!box || opt.classList.contains('is-active')) return;
      const target = Number(opt.dataset.destinyTarget || 0);
      box.querySelectorAll('[data-destiny-target]').forEach(b => b.disabled = true);
      try {
        const resp = await fetch('/api/gacha/azioni.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
          credentials: 'same-origin',
          body: JSON.stringify({ action: 'destino', banner: box.dataset.banner, id: target }),
        });
        const data = await resp.json();
        if (!data.ok) throw new Error(data.message || t.err_retry);
        box.querySelectorAll('[data-destiny-target]').forEach(b => b.classList.toggle('is-active', b === opt));
        const label = box.querySelector('[data-destiny-label]');
        if (label) label.textContent = opt.dataset.name || '';
        window.LootboxUI?.closeDestiny?.(box);
        const points = box.querySelector('[data-destiny-points]');
        if (points) points.textContent = t.destiny_points(data.punti || 0, Number(box.dataset.max || 1));
        const banner = bannersByKey.get(String(box.dataset.banner));
        if (banner?.destino) { banner.destino.bersaglio = data.bersaglio; banner.destino.punti = data.punti; }
        showToast(t.destiny_saved);
      } catch (err) {
        showToast(err.message || t.err_retry, 'error');
      } finally {
        box.querySelectorAll('[data-destiny-target]').forEach(b => b.disabled = false);
      }
    });
  }

  /* ════════════════════════════════════════════════════
       ACHIEVEMENTS
  ════════════════════════════════════════════════════ */
  /**
   * Gli achievement del gacha (prima pull, casse aperte, comuni di fila,
   * personaggi trovati) li assegna il server dopo la pull e li rimanda in
   * `achievements`: qui si mostra solo il popup.
   */
  function triggerAchievements(data) {
    const ids = Array.isArray(data?.achievements) ? data.achievements : [];
    ids.forEach((id) => {
      if (typeof window.showAchievementPopup === 'function') window.showAchievementPopup(id);
    });
  }

  /* ════════════════════════════════════════════════════
     UTILITY
  ════════════════════════════════════════════════════ */
  function normalizeRarity(r){
    return String(r??'comune').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/[\s_-]+/g,'').trim();
  }
  function escapeHtml(s){
    return String(s??'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;');
  }
  function decodeHtmlEntities(s) {
    const el = document.createElement('textarea');
    el.innerHTML = String(s ?? '');
    return el.value;
  }
  function characterName(p, fallback = '—') {
    return decodeHtmlEntities(p?.nome ?? fallback);
  }
  function delay(ms){return new Promise(r=>setTimeout(r,ms));}

  /* ════════════════════════════════════════════════════
     BOOT
  ════════════════════════════════════════════════════ */
  if(document.readyState==='loading'){
    document.addEventListener('DOMContentLoaded',init);
  }else{
    init();
  }

})();
