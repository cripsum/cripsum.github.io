/**
 * Il player della musica nella card (includes/profile_player.php).
 *
 * CripsumPlayer.init()   collega i comandi; si puo' richiamare, stacca quelli di prima
 * CripsumPlayer.paint()  titolo, artista e copertina senza ricaricare (editor)
 *
 * Chi suona lo dice getActiveAudioElement() in profile.js: il brano o il video
 * di sfondo.
 */
(function () {
    'use strict';

    const en = document.documentElement.lang === 'en';
    const $ = (selector, root = document) => root.querySelector(selector);
    const calm = window.matchMedia?.('(prefers-reduced-motion: reduce)');
    const clock = (seconds) => {
        if (!Number.isFinite(seconds) || seconds < 0) return '0:00';
        const whole = Math.floor(seconds);
        const minutes = Math.floor(whole / 60);
        const tail = String(whole % 60).padStart(2, '0');
        return minutes < 60 ? `${minutes}:${tail}` : `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, '0')}:${tail}`;
    };
    /** Gli iPhone ignorano il volume deciso dalla pagina. */
    const volumeLocked = (() => {
        const probe = document.createElement('audio');
        probe.volume = 0.5;
        return probe.volume !== 0.5;
    })();
    const canJump = (el) => el.seekable.length > 0 && el.seekable.end(el.seekable.length - 1) > 0.5;
    const volumeKey = () => 'cripsum.profile.audioVolume.' + (document.body.dataset.profileUrl || 'global');

    // ── Il disco prende e perde velocita' come uno vero ─────────────────────
    let ramp = 0;
    const spin = (root, on) => {
        const disc = $('.mp-cover', root)?.getAnimations?.().find((a) => a.animationName === 'mpSpin');
        cancelAnimationFrame(ramp);
        if (!disc) return;
        if (calm?.matches) { disc.pause(); return; }
        const from = disc.playState === 'running' ? disc.playbackRate : 0;
        const to = on ? 1 : 0;
        if (from === to) { if (!on) disc.pause(); return; }
        disc.playbackRate = Math.max(from, 0.01);
        disc.play();
        const start = performance.now();
        const span = on ? 900 : 700;
        const step = (now) => {
            const t = Math.min(1, (now - start) / span);
            disc.playbackRate = Math.max(0.01, from + (to - from) * (1 - (1 - t) ** 2));
            if (t < 1) ramp = requestAnimationFrame(step);
            else if (!on) disc.pause();
        };
        ramp = requestAnimationFrame(step);
    };

    // ── Titoli che non ci stanno ────────────────────────────────────────────
    const fit = (root) => root.querySelectorAll('.mp-run').forEach((run) => {
        const box = run.parentElement;
        const over = run.offsetWidth - (box.clientWidth - parseFloat(getComputedStyle(box).paddingInlineStart));
        box.classList.toggle('is-long', over > 3);
        if (over > 3) {
            run.style.setProperty('--mp-shift', `${-over - 22}px`);
            run.style.setProperty('--mp-time', `${Math.max(5, (over + 22) / 18).toFixed(1)}s`);
        }
    });

    const markCover = (root) => {
        const image = $('.mp-cover img', root);
        const fine = !!image && !(image.complete && !image.naturalWidth);
        root.classList.toggle('has-cover', fine);
        if (image) image.hidden = !fine;
        $('.mp-box', root).style.setProperty('--mp-image', fine ? `url(${JSON.stringify(image.src)})` : 'none');
    };

    let wires = null;
    let watcher = null;
    let sync = () => {};

    const init = () => {
        wires?.abort();
        watcher?.disconnect();
        sync = () => {};
        const root = $('[data-audio-player]');
        const song = document.getElementById('profileAudio');
        const video = document.getElementById('profileBgVideo');
        const sources = [song, video].filter(Boolean);
        if (!root || !sources.length) return;

        const { signal } = wires = new AbortController();
        const on = (el, type, run, options = {}) => el?.addEventListener(type, run, { signal, ...options });
        const active = () => window.getActiveAudioElement?.() || song;
        const box = $('.mp-box', root);
        const play = $('.js-profile-audio-toggle', root);
        const seek = $('#profileAudioProgress', root);
        const level = $('#profileVolumeSlider', root);
        const mute = $('.js-profile-volume-toggle', root);
        const volume = $('.mp-volume', root);
        const loop = $('.mp-loop', root);
        const now = $('#profileAudioCurrent', root);
        const total = $('#profileAudioTotal', root);
        let dragging = false;

        root.classList.toggle('no-volume', volumeLocked);

        const base = Number(sources[0].dataset.defaultVolume || 0.18);
        const start = window.getResolvedVolume?.(document.body.dataset.profileUrl || 'global', base) ?? base;
        sources.forEach((el) => { el.volume = start; });

        // ── Cosa si vede ────────────────────────────────────────────────────
        const paintAt = (share) => {
            box.style.setProperty('--mp-p', String(Math.max(0, Math.min(1, share)).toFixed(4)));
        };

        const paintTime = () => {
            const el = active();
            if (!el) return;
            const { duration } = el;
            const known = Number.isFinite(duration) && duration > 0;
            total.textContent = known ? clock(duration) : '0:00';
            // Certi siti non sanno mandare un pezzo di file: li' un salto riporterebbe all'inizio.
            seek.disabled = !known || !canJump(el);
            if (!dragging) {
                const share = known ? el.currentTime / duration : 0;
                seek.value = String(share * 100);
                paintAt(share);
                now.textContent = clock(el.currentTime);
                seek.setAttribute('aria-valuetext', `${clock(el.currentTime)} / ${total.textContent}`);
            }
            const { buffered } = el;
            if (known && buffered?.length) seek.style.setProperty('--mp-buffered', `${Math.min(100, (buffered.end(buffered.length - 1) / duration) * 100).toFixed(1)}%`);
            root.classList.toggle('is-idle', el.paused && el.currentTime < 0.05);
        };

        const paintVolume = () => {
            const el = active();
            if (!el) return;
            const quiet = el.muted || el.volume === 0;
            const heard = quiet ? 0 : el.volume;
            level.value = String(heard);
            level.style.setProperty('--mp-v', String(heard));
            $('i', mute).className = `fa-solid ${quiet ? 'fa-volume-xmark' : el.volume < 0.5 ? 'fa-volume-low' : 'fa-volume-high'}`;
        };

        const paintState = () => {
            const el = active();
            if (!el) return;
            const playing = !el.paused;
            const changed = root.classList.contains('is-playing') !== playing;
            root.classList.toggle('is-playing', playing);
            $('i', play).className = `fa-solid ${playing ? 'fa-pause' : 'fa-play'}`;
            play.setAttribute('aria-label', playing ? (en ? 'Pause' : 'Pausa') : (en ? 'Play' : 'Riproduci'));
            if (changed || playing) spin(root, playing);
            paintTime();
        };

        sync = () => { markCover(root); fit(root); paintVolume(); paintState(); };

        sources.forEach((el) => {
            const mine = (run) => () => { if (el === active()) run(); };
            ['loadedmetadata', 'durationchange', 'timeupdate', 'progress', 'seeked', 'emptied'].forEach((type) => on(el, type, mine(paintTime)));
            ['play', 'pause', 'ended'].forEach((type) => on(el, type, mine(paintState)));
            on(el, 'volumechange', mine(paintVolume));
        });

        // ── Comandi ─────────────────────────────────────────────────────────
        const toggle = async () => {
            const el = active();
            if (!el) return;
            if (!el.paused) { el.pause(); return; }
            sources.forEach((other) => { if (other !== el && other !== video) other.pause(); });
            if (el === video) el.muted = false;
            try {
                await el.play();
            } catch (error) {
                if (error.name === 'AbortError') return;
                window.profileToast?.(error.name === 'NotAllowedError'
                    ? (en ? 'The browser blocked the audio. Press again.' : 'Il browser ha bloccato l’audio. Premi di nuovo.')
                    : (en ? 'This song can’t be played.' : 'Questo brano non si riesce ad aprire.'));
            }
        };
        on(play, 'click', toggle);
        on($('[data-audio-art]', root), 'click', toggle);

        const jump = (seconds) => {
            const el = active();
            if (!el || !Number.isFinite(el.duration) || !canJump(el)) return;
            el.currentTime = Math.max(0, Math.min(el.duration - 0.1, el.currentTime + seconds));
            paintTime();
        };
        on($('.mp-back10', root), 'click', () => jump(-10));
        on($('.mp-next10', root), 'click', () => jump(10));

        on(loop, 'click', () => {
            const el = active();
            if (!el) return;
            el.loop = !el.loop;
            loop.classList.toggle('is-on', el.loop);
            loop.setAttribute('aria-pressed', String(el.loop));
        });

        // La barra: mentre si trascina il tempo segue il dito, il brano salta al rilascio.
        const release = () => { dragging = false; root.classList.remove('is-seeking'); };
        on(seek, 'input', () => {
            const el = active();
            if (!Number.isFinite(el?.duration)) return;
            dragging = true;
            root.classList.add('is-seeking');
            const share = Number(seek.value) / 100;
            paintAt(share);
            now.textContent = clock(share * el.duration);
        });
        on(seek, 'change', () => {
            const el = active();
            if (Number.isFinite(el?.duration)) el.currentTime = (Number(seek.value) / 100) * el.duration;
            release();
            paintTime();
        });
        // Un tocco interrotto (la pagina che scorre, una telefonata) non manda «change».
        ['pointercancel', 'blur'].forEach((type) => on(seek, type, () => { release(); paintTime(); }));

        on(level, 'input', () => {
            const el = active();
            if (!el) return;
            el.volume = Number(level.value);
            el.muted = el.volume === 0;
            try { localStorage.setItem(volumeKey(), level.value); } catch (_) { /* navigazione privata */ }
            paintVolume();
        });

        // Col mouse il cursore si apre da solo; col dito il primo tocco lo apre, il secondo toglie l'audio.
        let touch = false;
        on(mute, 'pointerdown', (event) => { touch = event.pointerType !== 'mouse'; });
        on(mute, 'click', () => {
            if (touch && !volumeLocked && !volume.classList.contains('is-open')) { volume.classList.add('is-open'); return; }
            const el = active();
            if (!el) return;
            el.muted = !el.muted;
            if (!el.muted && el.volume === 0) el.volume = base || 0.18;
            paintVolume();
        });
        on(document, 'pointerdown', (event) => { if (!volume.contains(event.target)) volume.classList.remove('is-open'); });
        on(volume, 'keydown', (event) => { if (event.key === 'Escape') { volume.classList.remove('is-open'); document.activeElement?.blur(); } });

        on(root, 'error', (event) => { if (event.target.matches?.('.mp-cover img')) markCover(root); }, { capture: true });

        if ('ResizeObserver' in window) {
            watcher = new ResizeObserver(() => fit(root));
            watcher.observe(root);
        }
        document.fonts?.ready.then(() => fit(root));
        sync();
    };

    const paint = ({ title, artist, cover } = {}) => {
        const root = $('[data-audio-player]');
        if (!root) return;
        if (title !== undefined) $('.mp-title .mp-run', root).textContent = title || (en ? 'Untitled' : 'Senza titolo');
        if (artist !== undefined) {
            $('.mp-artist .mp-run', root).textContent = artist || '';
            $('.mp-artist', root).hidden = !artist;
        }
        if (cover !== undefined) {
            let image = $('.mp-cover img', root);
            if (!cover) image?.remove();
            else if (image?.getAttribute('src') !== cover) {
                if (!image) {
                    image = document.createElement('img');
                    image.alt = '';
                    image.decoding = 'async';
                    $('.mp-cover', root).append(image);
                }
                image.hidden = false;
                image.src = cover;
            }
        }
        sync();
    };

    window.CripsumPlayer = { init, paint, sync: () => sync() };
})();
