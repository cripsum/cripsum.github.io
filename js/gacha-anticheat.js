/**
 * gacha-anticheat.js — Anti-cheat leggero lato client per le lootbox.
 *
 * Raccoglie segnali reali di interazione (isTrusted, webdriver, visibilita'
 * scheda, coordinate fisse e movimento mouse, durata click/pressione, varianza
 * degli intervalli) rispettando tastiera (Spazio/Invio) e dispositivi touch.
 *
 * Gestisce il token rotante di sessione e il modale <dialog> di verifica
 * manuale (3 bersagli in ordine 1-2-3 su griglia 4x3 + cooldown progressivo).
 */
'use strict';

(function () {
    const INIT = window.GACHA_INIT || {};
    const AC_INIT = INIT.anticheat || {};
    const EN = INIT.lang === 'en';
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const VERIFY_API = '/api/gacha/anticheat_verify.php';

    const T = EN ? {
        title: 'Security check',
        sub: 'Automated activity was detected on your pulls',
        intro: 'Automated pulling, scripts, extensions and autoclickers are forbidden by the Terms of Service and can lead to a ban.',
        tosLink: 'Read the Terms of Service',
        waitMsg: (s) => `Wait ${s}s before completing the check…`,
        prompt: 'Click <b>1</b>, <b>2</b> and <b>3</b> in order to continue:',
        progress: (n) => `${n} / 3 selected`,
        verifying: 'Verifying…',
        refresh: 'New sequence',
        untrustedClick: 'Use a real manual click to complete the check.',
        netError: 'Network error. Try again.',
        verifiedToast: 'Verified! You can pull again.',
        reasonsTitle: 'Detected signals',
    } : {
        title: 'Verifica di sicurezza',
        sub: 'Rilevata attività automatica sulle tue pull',
        intro: 'Pull automatiche, script, estensioni e autoclicker sono vietati dai Termini di servizio e comportano il ban dell\'account.',
        tosLink: 'Leggi i Termini di servizio',
        waitMsg: (s) => `Attendi ${s}s prima di completare la verifica…`,
        prompt: 'Clicca <b>1</b>, <b>2</b> e <b>3</b> in ordine per continuare:',
        progress: (n) => `${n} / 3 selezionati`,
        verifying: 'Verifica in corso…',
        refresh: 'Nuova sequenza',
        untrustedClick: 'Serve un click manuale reale per completare la verifica.',
        netError: 'Errore di rete. Riprova.',
        verifiedToast: 'Verifica completata! Ora puoi tornare a pullare.',
        reasonsTitle: 'Segnali rilevati',
    };

    const st = {
        token: typeof AC_INIT.token === 'string' ? AC_INIT.token : '',
        exempt: !!AC_INIT.exempt,
        locked: !!AC_INIT.locked,
        lockData: AC_INIT.locked ? {
            wait_s: Number(AC_INIT.wait_s || 0),
            strikes: Number(AC_INIT.strikes || 1),
            reasons: Array.isArray(AC_INIT.reasons) ? AC_INIT.reasons : [],
            challenge: AC_INIT.challenge || null,
        } : null,

        // Telemetria puntatore / tastiera
        movesSinceLast: 0,
        lastPointerType: 'mouse',
        lastPointerDownAt: 0,
        lastPressDurationMs: null,
        lastKeyDownAt: 0,
        lastTrustedKeyAt: 0,
        lastKeyDurationMs: null,

        // Serie storiche comportamentali
        lastClickPos: null,
        samePosStreak: 0,
        zeroDurStreak: 0,
        recentDurations: [],
        recentPullTs: [],

        // Ultimo evento catturato per la pull in partenza
        pendingCapture: null,

        // Stato sfida nel modale
        cooldownTimer: null,
        cooldownLeft: 0,
        challenge: null,
        picks: [],
        pickTimings: [],
        submitting: false,
    };

    /* ── Listener passivi leggeri ─────────────────────────────────────── */
    let lastMoveStamp = 0;
    document.addEventListener('pointermove', (e) => {
        if (!e.isTrusted) return;
        if (e.pointerType === 'mouse' || e.pointerType === 'pen') {
            const now = performance.now();
            if (now - lastMoveStamp >= 40) {
                st.movesSinceLast = Math.min(999, st.movesSinceLast + 1);
                lastMoveStamp = now;
            }
        }
    }, { passive: true, capture: true });

    document.addEventListener('pointerdown', (e) => {
        if (!e.isTrusted) return;
        st.lastPointerType = e.pointerType || 'mouse';
        st.lastPointerDownAt = performance.now();
    }, { passive: true, capture: true });

    document.addEventListener('pointerup', (e) => {
        if (!e.isTrusted || !st.lastPointerDownAt) return;
        const dur = performance.now() - st.lastPointerDownAt;
        if (dur >= 0 && dur < 5000) {
            st.lastPressDurationMs = Math.round(dur * 10) / 10;
        }
    }, { passive: true, capture: true });

    document.addEventListener('keydown', (e) => {
        if (!e.isTrusted || e.repeat) return;
        if (e.code === 'Space' || e.code === 'Enter' || e.code === 'NumpadEnter') {
            st.lastKeyDownAt = performance.now();
            st.lastTrustedKeyAt = st.lastKeyDownAt;
        }
    }, { passive: true, capture: true });

    document.addEventListener('keyup', (e) => {
        if (!e.isTrusted || !st.lastKeyDownAt) return;
        if (e.code === 'Space' || e.code === 'Enter' || e.code === 'NumpadEnter') {
            const dur = performance.now() - st.lastKeyDownAt;
            if (dur >= 0 && dur < 5000) {
                st.lastKeyDurationMs = Math.round(dur * 10) / 10;
            }
        }
    }, { passive: true, capture: true });

    /* ── Rilevamento ambiente automatizzato ───────────────────────────── */
    function detectAutomationEnv() {
        const flags = [];
        try {
            if (navigator.webdriver === true) {
                flags.push('webdriver');
            } else {
                const winMarkers = [
                    '__webdriver_evaluate', '__selenium_evaluate', '__webdriver_script_function',
                    '__fxdriver_evaluate', '__driver_evaluate', '_Selenium_IDE_Recorder',
                    '__playwright', '__pw_manual', '_phantom', 'callPhantom', 'domAutomation',
                    'domAutomationController',
                ];
                for (const key of winMarkers) {
                    if (key in window) {
                        flags.push('webdriver');
                        break;
                    }
                }
                if (!flags.includes('webdriver')) {
                    for (const k of Object.keys(document)) {
                        if (/^\$cdc_|^__webdriver/.test(k)) {
                            flags.push('webdriver');
                            break;
                        }
                    }
                }
            }
        } catch (e) {}

        try {
            const desc = Object.getOwnPropertyDescriptor(Event.prototype, 'isTrusted');
            if (desc && typeof desc.get === 'function') {
                const src = Function.prototype.toString.call(desc.get);
                if (!src.includes('[native code]')) {
                    flags.push('tampered_api');
                }
            }
        } catch (e) {}

        return flags;
    }

    function calcIntervalStats(timestamps) {
        const gaps = [];
        for (let i = 1; i < timestamps.length; i++) {
            const d = timestamps[i] - timestamps[i - 1];
            if (d > 50 && d < 20000) gaps.push(d);
        }
        if (gaps.length < 2) {
            return { samples: gaps.length, mean: null, jitter: null };
        }
        const mean = gaps.reduce((a, b) => a + b, 0) / gaps.length;
        const variance = gaps.reduce((acc, g) => acc + (g - mean) * (g - mean), 0) / gaps.length;
        return {
            samples: gaps.length,
            mean: Math.round(mean * 10) / 10,
            jitter: Math.round(Math.sqrt(variance) * 10) / 10,
        };
    }

    /* ── Cattura evento originario della pull ─────────────────────────── */
    function capture(event, hint) {
        const now = performance.now();
        const flags = detectAutomationEnv();

        if (!event || event.isTrusted !== true) {
            flags.push('untrusted_event');
        }
        if (document.visibilityState && document.visibilityState !== 'visible') {
            flags.push('hidden_tab');
        }

        let inputType = 'mouse';
        if (hint === 'keyboard' || event?.type === 'keydown') {
            inputType = 'keyboard';
        } else if (
            event?.type === 'click'
            && event?.detail === 0
            && (now - st.lastTrustedKeyAt) < 300
        ) {
            // Attivazione accessibile da tastiera (Tab + Invio/Spazio su pulsante).
            inputType = 'keyboard';
        } else if (
            st.lastPointerType === 'touch'
            || event?.pointerType === 'touch'
            || (window.matchMedia && window.matchMedia('(hover: none) and (pointer: coarse)').matches && st.movesSinceLast === 0)
        ) {
            inputType = 'touch';
        }

        if (inputType !== 'touch' && typeof document.hasFocus === 'function' && !document.hasFocus()) {
            flags.push('unfocused_window');
        }

        let x = null;
        let y = null;
        if (inputType === 'mouse' && event && typeof event.clientX === 'number' && typeof event.clientY === 'number') {
            x = Math.round(event.clientX);
            y = Math.round(event.clientY);
            if (x === 0 && y === 0 && Number(event.detail || 0) > 0) {
                flags.push('zero_coords_mouse');
            }
        }

        st.pendingCapture = {
            capturedAt: now,
            inputType,
            x,
            y,
            flags: [...new Set(flags)],
        };
    }

    /** Costruisce il payload `ac` da allegare alla POST della pull. */
    function buildPayload() {
        const now = performance.now();
        const cap = st.pendingCapture;
        st.pendingCapture = null;

        const flags = cap ? [...cap.flags] : ['untrusted_event', ...detectAutomationEnv()];
        const inputType = cap ? cap.inputType : 'mouse';

        // Coordinate fisse solo per input mouse.
        const moves = st.movesSinceLast;
        if (inputType === 'mouse' && cap && cap.x !== null && cap.y !== null) {
            if (
                st.lastClickPos
                && st.lastClickPos.x === cap.x
                && st.lastClickPos.y === cap.y
                && moves === 0
            ) {
                st.samePosStreak += 1;
            } else {
                st.samePosStreak = 0;
            }
            st.lastClickPos = { x: cap.x, y: cap.y };
        } else {
            st.samePosStreak = 0;
        }
        st.movesSinceLast = 0;

        // Durata pressione click/tasto.
        const pressDur = inputType === 'keyboard' ? st.lastKeyDurationMs : st.lastPressDurationMs;
        if (pressDur !== null && inputType !== 'touch') {
            if (pressDur <= 2.0) {
                st.zeroDurStreak += 1;
            } else {
                st.zeroDurStreak = 0;
            }
            st.recentDurations.push(pressDur);
            if (st.recentDurations.length > 6) st.recentDurations.shift();
        } else {
            st.zeroDurStreak = 0;
        }

        let constDurStreak = 0;
        if (st.recentDurations.length >= 6) {
            const minD = Math.min(...st.recentDurations);
            const maxD = Math.max(...st.recentDurations);
            if (maxD - minD < 1.5) {
                constDurStreak = st.recentDurations.length;
            }
        }

        // Ritmo pull lato client.
        st.recentPullTs.push(now);
        if (st.recentPullTs.length > 10) st.recentPullTs.shift();
        const iv = calcIntervalStats(st.recentPullTs);

        return {
            t: st.token,
            flags: [...new Set(flags)],
            beh: {
                input: inputType,
                moves_since_last: moves,
                same_pos_streak: st.samePosStreak,
                zero_dur_streak: st.zeroDurStreak,
                const_dur_streak: constDurStreak,
                interval_samples: iv.samples,
                mean_ms: iv.mean,
                jitter_ms: iv.jitter,
            },
        };
    }

    function setToken(newToken) {
        if (typeof newToken === 'string' && newToken.length >= 16) {
            st.token = newToken;
        }
    }

    function resetBehaviors() {
        st.samePosStreak = 0;
        st.zeroDurStreak = 0;
        st.recentDurations = [];
        st.recentPullTs = [];
        st.lastClickPos = null;
        st.movesSinceLast = 0;
    }

    /* ── Modale di verifica interattiva (3 bersagli 1-2-3 su griglia 4x3) ── */
    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, (c) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
        }[c]));
    }

    function stopCooldown() {
        if (st.cooldownTimer) {
            clearInterval(st.cooldownTimer);
            st.cooldownTimer = null;
        }
    }

    function renderChallengeGrid(dlg) {
        const grid = dlg.querySelector('[data-ac-grid]');
        const status = dlg.querySelector('[data-ac-status]');
        const progress = dlg.querySelector('[data-ac-progress]');
        if (!grid) return;

        const ch = st.challenge;
        const disabled = st.cooldownLeft > 0 || st.submitting;
        st.picks = [];
        st.pickTimings = [];

        if (progress) progress.textContent = T.progress(0);
        if (status) {
            status.textContent = '';
            status.className = 'lm-ac__status';
        }

        if (!ch || !Array.isArray(ch.tiles)) {
            grid.innerHTML = '';
            return;
        }

        grid.classList.toggle('is-disabled', disabled);
        grid.innerHTML = ch.tiles.map((tile) => {
            if (tile.kind === 'num') {
                return `<button type="button" class="lm-ac__tile lm-ac__tile--num" data-ac-tile="${esc(tile.id)}"${disabled ? ' disabled' : ''}><span>${esc(tile.label)}</span></button>`;
            }
            return `<button type="button" class="lm-ac__tile lm-ac__tile--decoy" data-ac-tile="${esc(tile.id)}"${disabled ? ' disabled' : ''} aria-label="Decoy"><i class="fa-solid ${esc(tile.icon || 'fa-star')}"></i></button>`;
        }).join('');
    }

    function updateCooldownUI(dlg) {
        const waitBox = dlg.querySelector('[data-ac-wait]');
        const grid = dlg.querySelector('[data-ac-grid]');
        if (!waitBox) return;

        if (st.cooldownLeft > 0) {
            waitBox.hidden = false;
            waitBox.innerHTML = `<i class="fa-regular fa-clock"></i> <span>${esc(T.waitMsg(st.cooldownLeft))}</span>`;
            if (grid) {
                grid.classList.add('is-disabled');
                grid.querySelectorAll('button').forEach((b) => { b.disabled = true; });
            }
        } else {
            waitBox.hidden = true;
            if (grid && !st.submitting) {
                grid.classList.remove('is-disabled');
                grid.querySelectorAll('button').forEach((b) => {
                    if (!b.classList.contains('is-picked')) b.disabled = false;
                });
            }
        }
    }

    function startCooldown(dlg, seconds) {
        stopCooldown();
        st.cooldownLeft = Math.max(0, Math.ceil(Number(seconds || 0)));
        updateCooldownUI(dlg);
        if (st.cooldownLeft <= 0) return;

        st.cooldownTimer = setInterval(() => {
            st.cooldownLeft = Math.max(0, st.cooldownLeft - 1);
            updateCooldownUI(dlg);
            if (st.cooldownLeft <= 0) {
                stopCooldown();
            }
        }, 1000);
    }

    function showModalStatus(dlg, msg, isError = true) {
        const el = dlg.querySelector('[data-ac-status]');
        if (!el) return;
        el.textContent = msg || '';
        el.className = 'lm-ac__status' + (msg ? (isError ? ' is-error' : ' is-ok') : '');
    }

    function shakeGrid(dlg) {
        const grid = dlg.querySelector('[data-ac-grid]');
        if (!grid) return;
        grid.classList.remove('is-shake');
        void grid.offsetWidth;
        grid.classList.add('is-shake');
    }

    async function submitVerify(dlg, allTrusted) {
        if (st.submitting || !st.challenge) return;
        st.submitting = true;
        showModalStatus(dlg, T.verifying, false);
        const grid = dlg.querySelector('[data-ac-grid]');
        grid?.querySelectorAll('button').forEach((b) => { b.disabled = true; });

        try {
            const resp = await fetch(VERIFY_API, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
                credentials: 'same-origin',
                body: JSON.stringify({
                    action: 'verify',
                    challenge_id: st.challenge.id,
                    picks: st.picks,
                    timings: st.pickTimings,
                    trusted: !!allTrusted,
                    lang: EN ? 'en' : 'it',
                }),
            });
            const data = await resp.json().catch(() => ({}));

            if (resp.ok && data.ok) {
                stopCooldown();
                st.locked = false;
                st.lockData = null;
                st.challenge = null;
                setToken(data.ac_token);
                resetBehaviors();
                window.LootboxModal?.close(dlg, 'verified');
                window.GachaUI?.showToast?.(data.message || T.verifiedToast, 'success');
                return;
            }

            if (typeof data.wait_s === 'number' && data.wait_s > 0) {
                startCooldown(dlg, data.wait_s);
            }
            if (data.challenge) {
                st.challenge = data.challenge;
            }
            renderChallengeGrid(dlg);
            shakeGrid(dlg);
            showModalStatus(dlg, data.message || T.netError, true);
        } catch (err) {
            renderChallengeGrid(dlg);
            showModalStatus(dlg, T.netError, true);
        } finally {
            st.submitting = false;
            updateCooldownUI(dlg);
        }
    }

    async function refreshChallenge(dlg) {
        if (st.submitting) return;
        st.submitting = true;
        try {
            const resp = await fetch(VERIFY_API, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
                credentials: 'same-origin',
                body: JSON.stringify({ action: 'refresh', lang: EN ? 'en' : 'it' }),
            });
            const data = await resp.json().catch(() => ({}));
            if (data.ok && !data.locked) {
                st.locked = false;
                st.lockData = null;
                setToken(data.ac_token);
                window.LootboxModal?.close(dlg, 'unlocked');
                return;
            }
            if (data.challenge) {
                st.challenge = data.challenge;
                if (typeof data.wait_s === 'number') startCooldown(dlg, data.wait_s);
                renderChallengeGrid(dlg);
            }
        } catch (e) {
            showModalStatus(dlg, T.netError, true);
        } finally {
            st.submitting = false;
            updateCooldownUI(dlg);
        }
    }

    function ensureModalBound(dlg) {
        if (dlg.dataset.acReady) return;
        dlg.dataset.acReady = '1';
        let allTrusted = true;

        dlg.addEventListener('click', (e) => {
            const ref = e.target.closest('[data-ac-refresh]');
            if (ref) {
                refreshChallenge(dlg);
                return;
            }
            const tile = e.target.closest('[data-ac-tile]');
            if (!tile || tile.disabled || st.cooldownLeft > 0 || st.submitting) return;

            if (!e.isTrusted) {
                allTrusted = false;
                shakeGrid(dlg);
                showModalStatus(dlg, T.untrustedClick, true);
                return;
            }

            const id = tile.dataset.acTile;
            if (!id || st.picks.includes(id)) return;

            if (st.picks.length === 0) allTrusted = true;
            st.picks.push(id);
            st.pickTimings.push(Math.round(performance.now()));
            tile.classList.add('is-picked');
            tile.disabled = true;

            const prog = dlg.querySelector('[data-ac-progress]');
            if (prog) prog.textContent = T.progress(st.picks.length);

            if (st.picks.length >= (st.challenge?.count || 3)) {
                submitVerify(dlg, allTrusted);
            }
        });
    }

    function openVerifyModal(payload) {
        const dlg = document.getElementById('gachaAnticheatModal');
        if (!dlg) {
            window.GachaUI?.showToast?.(payload?.message || T.sub, 'error');
            return;
        }
        ensureModalBound(dlg);

        st.locked = true;
        st.lockData = payload;
        st.challenge = payload?.challenge || null;

        const body = dlg.querySelector('[data-ac-body]');
        const reasons = Array.isArray(payload?.reasons) ? payload.reasons : [];
        const tosHref = EN ? '/en/tos#games' : '/it/tos#giochi';

        if (body) {
            body.innerHTML = `
                <div class="lm-ac">
                    <p class="lm-ac__intro">${esc(T.intro)} <a href="${tosHref}" target="_blank" rel="noopener">${esc(T.tosLink)}</a>.</p>
                    ${reasons.length ? `
                        <div class="lm-ac__reasons">
                            <small>${esc(T.reasonsTitle)}</small>
                            <ul>${reasons.slice(0, 3).map((r) => `<li><i class="fa-solid fa-triangle-exclamation"></i> ${esc(r)}</li>`).join('')}</ul>
                        </div>
                    ` : ''}
                    <div class="lm-ac__wait" data-ac-wait hidden></div>
                    <div class="lm-ac__head">
                        <span class="lm-ac__prompt">${T.prompt}</span>
                        <span class="lm-ac__progress" data-ac-progress>${esc(T.progress(0))}</span>
                    </div>
                    <div class="lm-ac__grid" data-ac-grid></div>
                    <p class="lm-ac__status" data-ac-status aria-live="polite"></p>
                </div>
            `;
        }

        const foot = dlg.querySelector('[data-ac-foot]');
        if (foot) {
            foot.innerHTML = `
                <button type="button" class="lm-btn" data-ac-refresh><i class="fa-solid fa-rotate"></i> ${esc(T.refresh)}</button>
                <span class="lm-sp"></span>
                <button type="button" class="lm-btn" data-lm-close>${EN ? 'Close' : 'Chiudi'}</button>
            `;
        }

        startCooldown(dlg, payload?.wait_s || 0);
        renderChallengeGrid(dlg);

        window.LootboxModal?.open(dlg, {
            onClose: () => stopCooldown(),
        });
    }

    function handleBlocked(errPayload) {
        openVerifyModal(errPayload);
    }

    /** Se la sessione e' gia' bloccata (es. dopo reload), apre subito il modale senza sprecare una fetch. */
    function checkPreLocked() {
        if (st.exempt) return false;
        if (st.locked && st.lockData) {
            openVerifyModal(st.lockData);
            return true;
        }
        return false;
    }

    window.GachaAntiCheat = {
        capture,
        buildPayload,
        setToken,
        handleBlocked,
        checkPreLocked,
        isLocked: () => !st.exempt && st.locked,
    };
})();
