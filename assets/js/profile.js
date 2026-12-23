(() => {
    'use strict';

    const body = document.body;
    
    const getActiveAudioElement = () => {
        const useBgVideoAudio = body.dataset.bgUseVideoAudio === '1';
        if (useBgVideoAudio) {
            const video = document.getElementById('profileBgVideo');
            if (video) return video;
        }
        return document.getElementById('profileAudio');
    };
    window.getActiveAudioElement = getActiveAudioElement;

    const toast = document.getElementById('bioToast') || document.getElementById('profileToast');
    let toastTimer = null;

    const getResolvedVolume = (profileUrl, defaultVol) => {
        const volumeKey = 'cripsum.profile.audioVolume.' + profileUrl;
        const lastDefaultVolumeKey = 'cripsum.profile.lastDefaultVolume.' + profileUrl;
        
        const lastDefaultVolume = localStorage.getItem(lastDefaultVolumeKey) !== null
            ? Number(localStorage.getItem(lastDefaultVolumeKey))
            : null;
            
        let targetVolume;
        if (lastDefaultVolume === null || lastDefaultVolume !== defaultVol) {
            targetVolume = defaultVol;
            localStorage.setItem(lastDefaultVolumeKey, String(defaultVol));
            localStorage.setItem(volumeKey, String(defaultVol));
        } else {
            targetVolume = localStorage.getItem(volumeKey) !== null
                ? Number(localStorage.getItem(volumeKey))
                : defaultVol;
        }
        return Math.min(Math.max(targetVolume, 0), 1);
    };

    // Serve anche al blocco piu' in basso in questo file, che e' un altro
    // IIFE e quindi non vede le costanti di questo: senza, la riproduzione
    // automatica dell'audio moriva con "getResolvedVolume is not defined" e
    // si portava dietro il resto di quel gestore.
    window.getResolvedVolume = getResolvedVolume;

    /**
     * Dove si ferma la card mentre le sezioni scorrono (profile-layouts.css).
     * Piu' alta dello schermo: si ferma con il fondo in vista, cosi' si legge
     * tutta e accanto alle sezioni non resta il vuoto.
     */
    const updateStickyBehavior = () => {
        const hero = document.querySelector('.public-profile-body .profile-smart-hero');
        const page = document.getElementById('bioPage');
        if (!hero || !page) return;
        const margin = parseFloat(getComputedStyle(page).paddingTop) || 16;
        const top = Math.min(margin, window.innerHeight - hero.offsetHeight - margin);
        hero.parentElement.style.setProperty('--hero-top', `${Math.round(top)}px`);
    };

    const updateProfileViewportFit = () => {
        if (!body.classList.contains('public-profile-body')) return;

        const page = document.getElementById('bioPage') || document.querySelector('.public-profile-body .bio-page');
        if (!page) return;

        const viewportHeight = window.innerHeight || document.documentElement.clientHeight || 0;
        const pageHeight = Math.ceil(page.getBoundingClientRect().height);
        body.classList.toggle('profile-fits-viewport', pageHeight <= viewportHeight);
    };

    const showToast = (message) => {
        if (!toast) return;
        toast.textContent = message;
        toast.classList.add('is-visible');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => toast.classList.remove('is-visible'), 2200);
    };

    window.profileToast = showToast;

    const hexToRgb = (hex) => {
        const clean = String(hex || '').replace('#', '').trim();
        if (!/^[0-9a-fA-F]{6}$/.test(clean)) return '15, 91, 255';
        const value = parseInt(clean, 16);
        const r = (value >> 16) & 255;
        const g = (value >> 8) & 255;
        const b = value & 255;
        return `${r}, ${g}, ${b}`;
    };

    const setAccent = (accent) => {
        const safeAccent = /^#[0-9a-fA-F]{6}$/.test(accent || '') ? accent : '#0f5bff';
        document.documentElement.style.setProperty('--accent', safeAccent);
        document.documentElement.style.setProperty('--accent-rgb', hexToRgb(safeAccent));
        document.documentElement.style.setProperty('--profile-accent', safeAccent);
    };

    const initReveal = () => {
        const revealItems = document.querySelectorAll('.js-reveal');
        if (!('IntersectionObserver' in window)) {
            revealItems.forEach((item) => item.classList.add('is-visible'));
            return;
        }
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target);
            });
        }, { threshold: 0.12 });
        revealItems.forEach((item) => observer.observe(item));
    };

    const initLiveDiscordAvatars = () => {
        const images = Array.from(document.querySelectorAll('img[data-live-discord-avatar][data-discord-id]'));
        if (!images.length) return;

        const defaultAvatarUrl = (discordId) => {
            try {
                return `https://cdn.discordapp.com/embed/avatars/${Number((BigInt(discordId) >> 22n) % 6n)}.png`;
            } catch (_) {
                return 'https://cdn.discordapp.com/embed/avatars/0.png';
            }
        };

        const avatarUrl = (user, size) => {
            const id = String(user?.id || '');
            const avatar = String(user?.avatar || '');
            if (!id || !avatar) return defaultAvatarUrl(id);
            const extension = avatar.startsWith('a_') ? 'gif' : 'png';
            return `https://cdn.discordapp.com/avatars/${encodeURIComponent(id)}/${encodeURIComponent(avatar)}.${extension}?size=${size}`;
        };

        const fetchDiscordUser = async (discordId) => {
            const cacheKey = `cripsum-discord-user-v1:${discordId}`;
            try {
                const cached = JSON.parse(sessionStorage.getItem(cacheKey) || 'null');
                if (cached?.user && Number(cached.expires) > Date.now()) return cached.user;
            } catch (_) {
                // Storage can be unavailable in private browsing.
            }

            const endpoints = [
                `https://api.cripsum.com/v1/users/${encodeURIComponent(discordId)}`,
                `https://api.lanyard.rest/v1/users/${encodeURIComponent(discordId)}`,
            ];

            for (const endpoint of endpoints) {
                const controller = new AbortController();
                const timeout = window.setTimeout(() => controller.abort(), 4500);
                try {
                    const response = await fetch(endpoint, {
                        headers: { Accept: 'application/json' },
                        credentials: 'omit',
                        signal: controller.signal,
                    });
                    if (!response.ok) continue;
                    const payload = await response.json();
                    const user = payload?.data?.discord_user;
                    if (!user || String(user.id || '') !== discordId) continue;
                    try {
                        sessionStorage.setItem(cacheKey, JSON.stringify({
                            user,
                            expires: Date.now() + 5 * 60 * 1000,
                        }));
                    } catch (_) {
                        // The live result still works without caching.
                    }
                    return user;
                } catch (_) {
                    // Try the next presence provider.
                } finally {
                    window.clearTimeout(timeout);
                }
            }
            return null;
        };

        const groupedImages = new Map();
        images.forEach((image) => {
            const discordId = image.dataset.discordId?.trim();
            if (!/^\d{15,25}$/.test(discordId || '')) return;
            const fallback = defaultAvatarUrl(discordId);
            image.addEventListener('error', () => {
                if (image.src !== fallback) image.src = fallback;
            });
            if (!groupedImages.has(discordId)) groupedImages.set(discordId, []);
            groupedImages.get(discordId).push(image);
        });

        groupedImages.forEach((discordImages, discordId) => {
            fetchDiscordUser(discordId).then((user) => {
                if (!user) return;
                discordImages.forEach((image) => {
                    const size = [64, 128, 256, 512, 1024].includes(Number(image.dataset.avatarSize))
                        ? Number(image.dataset.avatarSize)
                        : 256;
                    const currentUrl = avatarUrl(user, size);
                    if (image.src !== currentUrl) image.src = currentUrl;
                });
            });
        });
    };

    const tilted = new WeakSet();
    const initTilt = () => {
        // Si richiama quando l'anteprima dell'editor aggiunge una card.
        const cards = Array.from(document.querySelectorAll('.js-tilt-card')).filter((card) => !tilted.has(card));
        const canHover = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
        const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (!cards.length || !canHover || calm) return;

        cards.forEach((card) => {
            tilted.add(card);
            const getSpeed = () => parseInt(card.dataset.tiltSpeed ?? 400, 10);
            const getGlare = () => parseFloat(card.dataset.tiltGlare ?? 0);

            let glareInner = null;
            
            const checkAndCreateGlare = () => {
                const glareVal = getGlare();
                if (glareVal <= 0) {
                    const existing = card.querySelector('.js-tilt-glare');
                    if (existing) existing.style.display = 'none';
                    glareInner = null;
                    return;
                }
                card.style.position = 'relative';
                let glareContainer = card.querySelector('.js-tilt-glare');
                if (!glareContainer) {
                    glareContainer = document.createElement('div');
                    glareContainer.className = 'js-tilt-glare';
                    glareContainer.style.cssText = 'position: absolute; top: 0; left: 0; width: 100%; height: 100%; overflow: hidden; pointer-events: none; border-radius: inherit; z-index: 10; -webkit-mask-image: -webkit-radial-gradient(white, black);';
                    
                    glareInner = document.createElement('div');
                    glareInner.className = 'js-tilt-glare-inner';
                    glareInner.style.cssText = `position: absolute; top: 50%; left: 50%; width: 200%; height: 200%; background: radial-gradient(circle, rgba(255,255,255,${glareVal}) 0%, rgba(255,255,255,0) 60%); border-radius: 50%; transform: translate(-50%, -50%); pointer-events: none; opacity: 0; transition: opacity ${getSpeed()}ms cubic-bezier(.03,.98,.52,.99), transform ${getSpeed()}ms cubic-bezier(.03,.98,.52,.99);`;
                    
                    glareContainer.appendChild(glareInner);
                    card.appendChild(glareContainer);
                } else {
                    glareContainer.style.display = 'block';
                    glareInner = glareContainer.querySelector('.js-tilt-glare-inner');
                    if (glareInner) {
                        glareInner.style.background = `radial-gradient(circle, rgba(255,255,255,${glareVal}) 0%, rgba(255,255,255,0) 60%)`;
                    }
                }
            };

            let frame = null;

            card.addEventListener('mouseenter', () => {
                const enabled = card.dataset.tiltEnabled !== '0';
                if (!enabled) return;
                checkAndCreateGlare();

                card.style.transition = 'none';
                if (glareInner) {
                    glareInner.style.transition = 'none';
                    glareInner.style.opacity = '1';
                }
            });

            const rest = () => {
                const speed = getSpeed();
                cancelAnimationFrame(frame);
                card.style.transition = `transform ${speed}ms cubic-bezier(.03,.98,.52,.99), box-shadow ${speed}ms cubic-bezier(.03,.98,.52,.99)`;
                card.style.transform = 'perspective(1200px) rotateX(0deg) rotateY(0deg) scale3d(1, 1, 1)';
                if (glareInner) {
                    glareInner.style.transition = `opacity ${speed}ms cubic-bezier(.03,.98,.52,.99), transform ${speed}ms cubic-bezier(.03,.98,.52,.99)`;
                    glareInner.style.opacity = '0';
                    glareInner.style.transform = 'translate(-50%, -50%) translate(0%, 0%)';
                }
            };

            const handleMove = (event) => {
                const enabled = card.dataset.tiltEnabled !== '0';
                if (!enabled) return;
                // Sopra un lettore la card sta ferma: i suoi pulsanti non scappano.
                if (event.target.closest?.('[data-pf-embed]')) {
                    rest();
                    return;
                }

                const maxTilt = parseFloat(card.dataset.tiltMax ?? 15);
                const zoom = parseFloat(card.dataset.tiltZoom ?? 1.05);

                const rect = card.getBoundingClientRect();
                const x = event.clientX - rect.left;
                const y = event.clientY - rect.top;
                
                const rotateX = ((y / rect.height) - 0.5) * -maxTilt;
                const rotateY = ((x / rect.width) - 0.5) * maxTilt;

                const glareX = ((x / rect.width) - 0.5) * -100;
                const glareY = ((y / rect.height) - 0.5) * -100;

                cancelAnimationFrame(frame);
                frame = requestAnimationFrame(() => {
                    card.style.transform = `perspective(1200px) rotateX(${rotateX}deg) rotateY(${rotateY}deg) scale3d(${zoom}, ${zoom}, ${zoom})`;
                    if (glareInner) {
                        glareInner.style.transform = `translate(-50%, -50%) translate(${glareX}%, ${glareY}%)`;
                    }
                });
            };

            card.addEventListener('mousemove', handleMove);
            card.addEventListener('mouseleave', () => {
                const enabled = card.dataset.tiltEnabled !== '0';
                if (!enabled) {
                    card.style.transform = 'none';
                    return;
                }
                rest();
            });
        });
    };

    // ── L'attivita' di Discord (includes/discord_widget.php) ────────────────
    /** Porta davanti l'attivita' n: quelle che scorrono e quella in primo piano. */
    const showActivity = (widget, n) => {
        widget.querySelectorAll('[data-dw-item]').forEach((item, i) => {
            item.classList.toggle('is-out', i !== n && item.classList.contains('is-on'));
            item.classList.toggle('is-on', i === n);
        });
        const turn = widget.classList.contains('dw--turn');
        widget.querySelectorAll('[data-dw-go]').forEach((button, i) => {
            if (!turn) { button.hidden = i === n; return; }
            button.classList.remove('is-on', 'is-done');
            void button.offsetWidth; // il trattino riparte da capo anche se era gia' lui
            if (i <= n) button.classList.add(i === n ? 'is-on' : 'is-done');
        });
    };

    // Un'immagine che non arriva lascia il posto al simbolo dell'attivita' o alle iniziali del server.
    const dropBrokenImage = (img) => {
        const art = img.closest('.dw-art');
        if (art && !img.classList.contains('dw-mini')) {
            art.innerHTML = `<i class="fa-solid fa-${art.dataset.icon}" aria-hidden="true"></i>`;
        } else if (art) {
            img.remove();
        } else if (img.closest('.dw-banner')) {
            img.closest('[data-part]')?.setAttribute('data-look', 'row');
            img.closest('.dw').querySelector('.dw-about')?.remove();
            img.closest('.dw-banner').remove();
        } else if (img.classList.contains('dw-guild')) {
            const initials = document.createElement('span');
            initials.className = 'dw-guild';
            initials.setAttribute('aria-hidden', 'true');
            initials.textContent = img.closest('.dw-row').querySelector('b').textContent.trim().split(/\s+/).slice(0, 2).map((w) => [...w][0]).join('');
            img.replaceWith(initials);
        } else {
            img.style.visibility = 'hidden';
        }
    };

    const initDiscordWidget = () => {
        document.addEventListener('click', (event) => {
            const button = event.target.closest?.('[data-dw-go]');
            if (button) showActivity(button.closest('.dw'), Number(button.dataset.dwGo));
        });
        // Il trattino pieno passa alla prossima: cosi' col mouse sopra si ferma tutto insieme.
        document.addEventListener('animationend', (event) => {
            if (event.animationName !== 'dwTurn') return;
            const widget = event.target.closest('.dw');
            const count = widget.querySelectorAll('[data-dw-go]').length;
            showActivity(widget, (Number(event.target.closest('[data-dw-go]').dataset.dwGo) + 1) % count);
        });
        document.addEventListener('error', (event) => {
            if (event.target.tagName === 'IMG' && event.target.closest('.dw')) dropBrokenImage(event.target);
        }, true);
        // Quelle gia' rotte prima che arrivasse questo file non lo dicono piu'.
        document.querySelectorAll('.dw img').forEach((img) => {
            if (img.complete && !img.naturalWidth && img.currentSrc) dropBrokenImage(img);
        });
    };

    // Le stesse scritte di discord_time() in includes/discord_widget.php.
    const discordTime = (mode, start, end, en, now = Math.floor(Date.now() / 1000)) => {
        if (mode === 'at') {
            const s = Math.min(Math.max(0, now - start), end - start);
            const two = (n) => String(n).padStart(2, '0');
            return s >= 3600
                ? `${Math.floor(s / 3600)}:${two(Math.floor((s % 3600) / 60))}:${two(s % 60)}`
                : `${Math.floor(s / 60)}:${two(s % 60)}`;
        }
        const left = !start && end > 0;
        if (!start && end <= now) return '';
        const minutes = Math.floor(Math.max(0, left ? end - now : now - start) / 60);
        if (minutes < 1) {
            if (left) return en ? 'ending now' : 'sta per finire';
            if (mode === 'short') return en ? 'now' : 'ora';
            return en ? 'just now' : 'da poco';
        }
        const hours = Math.floor(minutes / 60);
        let text = `${minutes} min`;
        if (hours >= 48) {
            const days = Math.floor(hours / 24);
            text = mode === 'short' ? `${days} ${en ? 'd' : 'g'}` : `${days} ${en ? 'days' : 'giorni'}`;
        } else if (hours) text = `${hours} h${mode === 'since' && minutes % 60 ? ` ${minutes % 60} min` : ''}`;
        if (left) return en ? `${text} left` : `ancora ${text}`;
        return mode === 'short' ? text : `${en ? 'for' : 'da'} ${text}`;
    };

    const updateActivityTimestamps = () => {
        const en = document.documentElement.lang === 'en';
        const now = Date.now() / 1000;
        document.querySelectorAll('.dw [data-start]').forEach((item) => {
            const start = Number(item.dataset.start);
            const end = Number(item.dataset.end);
            item.querySelectorAll('[data-dw-time]').forEach((label) => {
                const text = discordTime(label.dataset.dwTime, start, end, en);
                if (label.textContent !== text) label.textContent = text;
            });
            if (start && end > start) item.querySelector('.dw-bar > span')?.style.setProperty('--p', Math.min(1, Math.max(0, (now - start) / (end - start))).toFixed(4));
        });
    };

    let discordMisses = 0;
    const refreshDiscordStatus = async () => {
        const box = document.getElementById('discordBox');
        const discordId = body.dataset.discordId;
        if (!box || !discordId) return;
        try {
            const params = new URLSearchParams({ discordId, lang: document.documentElement.lang === 'en' ? 'en' : 'it', look: box.dataset.look || '' });
            const response = await fetch(`/includes/discord_status.php?${params}`, {
                headers: { 'X-Requested-With': 'fetch' },
                cache: 'no-store'
            });
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const holder = document.createElement('template');
            holder.innerHTML = await response.text();
            const next = holder.content.querySelector('.dw');
            const now = box.querySelector('.dw');
            // Una risposta vuota puo' essere un attimo di silenzio del bot: si toglie alla terza.
            if (!next) {
                if (now && ++discordMisses < 3) return;
                box.replaceChildren();
            } else {
                discordMisses = 0;
                if (now?.dataset.sign === next.dataset.sign) {
                    // Non e' cambiato niente: si aggiornano solo gli orari e quello che scorre continua.
                    const items = now.querySelectorAll('[data-start]');
                    next.querySelectorAll('[data-start]').forEach((item, i) => Object.assign(items[i].dataset, { start: item.dataset.start, end: item.dataset.end }));
                } else {
                    // Si resta su quella che si stava guardando, se c'e' ancora.
                    const seen = now?.querySelector('[data-dw-item].is-on')?.dataset.dwItem;
                    const at = Array.from(next.querySelectorAll('[data-dw-item]')).findIndex((item) => item.dataset.dwItem === seen);
                    if (at > 0) showActivity(next, at);
                    box.replaceChildren(next);
                }
            }
            const part = box.closest('[data-part="discord"]');
            if (part) part.hidden = !box.firstElementChild;
            updateActivityTimestamps();
            updateStickyBehavior();
        } catch (error) {
            console.error('Errore aggiornamento Discord:', error);
        }
    };


    let floatingListeners = null;
    const initFloatingAudioBtn = () => {
        floatingListeners?.abort();
        const { signal } = floatingListeners = new AbortController();
        const container = document.querySelector('[data-floating-audio]');
        const audio = document.getElementById('profileAudio');
        const video = document.getElementById('profileBgVideo');
        if (!container) return;

        // Force correct positioning inline to override cached CSS position issues
        const btnPos = [...container.classList].find(c => c.startsWith('position-'))?.replace('position-', '') || 'bottom-right';
        container.style.setProperty('position', 'fixed', 'important');
        container.style.setProperty('z-index', '999999', 'important');
        container.style.setProperty('transform', 'none', 'important');
        container.style.setProperty('flex-direction', btnPos.includes('left') ? 'row' : 'row-reverse', 'important');
        
        const mainPlayer = document.querySelector('[data-audio-player]');
        const isMainPlayerVisible = mainPlayer && getComputedStyle(mainPlayer).display !== 'none';
        const showBtn = container.dataset.showAudioBtn === '1';
        const useBgVideoAudio = container.dataset.bgUseVideoAudio === '1';
        const isBgVideo = !!document.getElementById('profileBgVideo');
        
        const shouldShow = !isMainPlayerVisible && (showBtn || (useBgVideoAudio && isBgVideo));
        container.style.setProperty('display', shouldShow ? 'flex' : 'none', 'important');
        container.style.setProperty('align-items', 'center', 'important');
        
        container.style.setProperty('top', btnPos.startsWith('top') ? '24px' : 'auto', 'important');
        container.style.setProperty('bottom', btnPos.startsWith('bottom') ? '24px' : 'auto', 'important');
        container.style.setProperty('left', btnPos.includes('left') ? '24px' : 'auto', 'important');
        container.style.setProperty('right', btnPos.includes('right') ? '24px' : 'auto', 'important');

        const btn = container.querySelector('.profile-floating-audio-btn');
        const icon = btn.querySelector('i');
        const slider = container.querySelector('.profile-floating-audio-slider');

        // Set initial volume based on localStorage or default
        const defaultVolume = Number(container.dataset.defaultVolume || 0.18);
        const profileUrl = body.dataset.profileUrl || 'global';
        const resolvedVolume = getResolvedVolume(profileUrl, defaultVolume);
        
        if (audio) audio.volume = resolvedVolume;
        if (video) video.volume = resolvedVolume;
        slider.value = String(resolvedVolume);

        const updateUI = () => {
            const activeAudio = window.getActiveAudioElement();
            if (!activeAudio) return;
            const isMuted = activeAudio.muted || activeAudio.volume === 0;
            if (isMuted) {
                icon.className = 'fa-solid fa-volume-xmark';
                slider.value = '0';
            } else {
                icon.className = activeAudio.volume < 0.5 ? 'fa-solid fa-volume-low' : 'fa-solid fa-volume-high';
                slider.value = String(activeAudio.volume);
            }
        };

        // Initialize state
        updateUI();

        // Sync on audio events (in case volume changes elsewhere or muted by browser)
        if (audio) audio.addEventListener('volumechange', updateUI, { signal });
        if (video) video.addEventListener('volumechange', updateUI, { signal });

        // Click to mute/unmute or play if paused
        const toggleMute = async () => {
            const activeAudio = window.getActiveAudioElement();
            if (!activeAudio) return;
            if (activeAudio.paused) {
                activeAudio.muted = false;
                if (activeAudio.volume === 0) {
                    activeAudio.volume = defaultVolume;
                }
                try {
                    const otherAudio = activeAudio === video ? audio : video;
                    if (otherAudio && typeof otherAudio.pause === 'function') {
                        otherAudio.pause();
                    }
                    await activeAudio.play();
                } catch (err) {
                    console.warn('Playback failed:', err);
                }
            } else {
                activeAudio.muted = !activeAudio.muted;
                if (!activeAudio.muted && activeAudio.volume === 0) {
                    activeAudio.volume = defaultVolume;
                }
            }
            updateUI();
        };

        // Mobile touch variables
        let pressTimeout = null;
        let longPressTriggered = false;

        btn.addEventListener('click', (e) => {
            if (longPressTriggered) {
                longPressTriggered = false;
                return;
            }
            toggleMute();
        }, { signal });

        // Mobile Long Press Handling
        btn.addEventListener('touchstart', (e) => {
            longPressTriggered = false;
            pressTimeout = setTimeout(() => {
                longPressTriggered = true;
                container.classList.add('show-slider');
            }, 600); // 600ms hold
        }, { passive: true, signal });

        btn.addEventListener('touchend', () => {
            if (pressTimeout) {
                clearTimeout(pressTimeout);
            }
        }, { signal });

        btn.addEventListener('touchmove', () => {
            if (pressTimeout) {
                clearTimeout(pressTimeout);
            }
        }, { passive: true, signal });

        // Hide slider when clicking outside container
        document.addEventListener('click', (e) => {
            if (!container.contains(e.target)) {
                container.classList.remove('show-slider');
            }
        }, { signal });

        // Volume slider input
        slider.addEventListener('input', () => {
            const activeAudio = window.getActiveAudioElement();
            if (!activeAudio) return;
            const val = Number(slider.value);
            activeAudio.volume = val;
            activeAudio.muted = val === 0;
            const volumeKey = 'cripsum.profile.audioVolume.' + (body.dataset.profileUrl || 'global');
            localStorage.setItem(volumeKey, String(val));
            updateUI();
        }, { signal });
    };

    const handleRainResize = () => {
        if (window.currentRainInstance) {
            const canvas = document.querySelector('.profile-effects-layer canvas.raindrop-canvas');
            if (canvas) {
                const rect = canvas.getBoundingClientRect();
                window.currentRainInstance.resize(rect.width, rect.height);
            }
        }
    };

    /**
     * Sfondo del glass rain.
     *
     * RaindropFX legge lo sfondo una volta, come texture ferma: con un video
     * restava bloccato sul primo fotogramma (o sull'immagine di riserva). Qui il
     * video viene copiato su un canvas piccolo e ripassato alla libreria una
     * decina di volte al secondo, quindi la pioggia scorre sul video che si muove.
     */
    const createRainVideoSource = (video) => {
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d');
        const draw = () => {
            const vw = video.videoWidth;
            const vh = video.videoHeight;
            if (!vw || !vh) return false;
            const targetW = 640;
            const ratio = window.innerHeight / Math.max(1, window.innerWidth);
            const targetH = Math.round(targetW * ratio);
            if (canvas.width !== targetW || canvas.height !== targetH) {
                canvas.width = targetW;
                canvas.height = targetH;
            }
            // "cover", come il video di sfondo
            const scale = Math.max(targetW / vw, targetH / vh);
            const dw = vw * scale;
            const dh = vh * scale;
            try {
                ctx.drawImage(video, (targetW - dw) / 2, (targetH - dh) / 2, dw, dh);
                return true;
            } catch (_) {
                return false;
            }
        };
        const ready = () => new Promise((resolve) => {
            if (video.readyState >= 2 && draw()) { resolve(true); return; }
            const done = () => { video.removeEventListener('loadeddata', done); resolve(draw()); };
            video.addEventListener('loadeddata', done);
            setTimeout(done, 3000);
        });
        return { canvas, draw, ready };
    };

    const stopRain = () => {
        if (window.currentRainVideoTimer) {
            clearInterval(window.currentRainVideoTimer);
            window.currentRainVideoTimer = null;
        }
        if (window.currentRainInstance) {
            try {
                window.currentRainInstance.stop();
            } catch (e) {
                console.error('Error stopping RaindropFX:', e);
            }
            window.currentRainInstance = null;
        }
        document.querySelector('.profile-effects-layer canvas.raindrop-canvas')?.remove();
        document.querySelector('.profile-effects-foreground-layer')?.remove();
        window.removeEventListener('resize', handleRainResize);
    };

    const startGlassRain = (layer) => {
        // Spawn CSS foreground drops (visible ON TOP of the card)
        // These are pure CSS — no WebGL conflicts.
        const fgLayer = document.createElement('div');
        fgLayer.className = 'profile-effects-foreground-layer';
        document.body.appendChild(fgLayer);

        const fgCount = 18;
        const fgFragment = document.createDocumentFragment();
        for (let i = 0; i < fgCount; i++) {
            const drop = document.createElement('span');
            drop.className = 'profile-fg-drop';
            const size = 18 + Math.random() * 22;
            drop.style.width = size + 'px';
            drop.style.height = (size * 1.3) + 'px';
            drop.style.left = (2 + Math.random() * 96) + '%';
            drop.style.top = (-5 - Math.random() * 12) + '%';
            drop.style.setProperty('--drop-t', (4 + Math.random() * 6) + 's');
            drop.style.setProperty('--drop-d', (Math.random() * 8) + 's');
            fgFragment.appendChild(drop);
        }
        fgLayer.appendChild(fgFragment);

        const hasWebGL2 = !!window.WebGL2RenderingContext && !!document.createElement('canvas').getContext('webgl2');
        if (!hasWebGL2) {
            // Senza WebGL2: gocce CSS sullo sfondo.
            const fragment = document.createDocumentFragment();
            for (let i = 0; i < 50; i += 1) {
                const dot = document.createElement('span');
                dot.className = `profile-effect-dot profile-effect-dot--glass_rain ${Math.random() > 0.5 ? 'profile-effect-dot--glass_rain-static' : 'profile-effect-dot--glass_rain-trickle'}`;
                dot.style.setProperty('--x', `${Math.random() * 100}%`);
                dot.style.setProperty('--y', `${Math.random() * 100}%`);
                dot.style.setProperty('--s', `${0.55 + Math.random() * 1.45}`);
                dot.style.setProperty('--d', `${Math.random() * -12}s`);
                dot.style.setProperty('--t', `${7 + Math.random() * 11}s`);
                fragment.appendChild(dot);
            }
            layer.appendChild(fragment);
            return;
        }

        const loadRainLibrary = () => {
            if (window.RaindropFX) return Promise.resolve();
            return new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = '/assets/js/raindrop-fx.js?v=4.4.10';
                script.onload = resolve;
                script.onerror = reject;
                document.head.appendChild(script);
            });
        };

        loadRainLibrary().then(async () => {
            if (body.dataset.profileEffect !== 'glass_rain') return;

            // Single canvas for background rain (droplets + sliding drops behind card)
            // NOTE: Only ONE RaindropFX instance is used because the library shares static
            // Shader objects internally. Running two instances causes WebGL INVALID_OPERATION
            // errors ("uniform location is not from the associated program") since each
            // instance creates its own GL context but the shared shaders mix up uniform locations.
            // Foreground drops use pure CSS instead (see .profile-fg-drop).
            let canvas = layer.querySelector('canvas.raindrop-canvas');
            if (!canvas) {
                canvas = document.createElement('canvas');
                canvas.className = 'raindrop-canvas';
                canvas.style.position = 'absolute';
                canvas.style.top = '0';
                canvas.style.left = '0';
                canvas.style.width = '100%';
                canvas.style.height = '100%';
                canvas.style.pointerEvents = 'none';
                canvas.style.zIndex = '1';
                layer.appendChild(canvas);
            }

            const rect = canvas.getBoundingClientRect();
            canvas.width = rect.width;
            canvas.height = rect.height;

            const bgMedia = document.querySelector('.bio-background__media');
            let bgSource = '/img/banner_standard_bg.jpg';
            let videoSource = null;
            if (bgMedia && bgMedia.tagName === 'IMG') {
                bgSource = bgMedia.src;
            } else if (bgMedia && bgMedia.tagName === 'VIDEO') {
                videoSource = createRainVideoSource(bgMedia);
                if (await videoSource.ready()) {
                    bgSource = videoSource.canvas;
                } else {
                    videoSource = null;
                }
            }
            if (body.dataset.profileEffect !== 'glass_rain') return;

            try {
                // transparentBackground=false so RaindropFX renders its native
                // glass refraction effect (blurred background seen through wet glass).
                const raindropFx = new window.RaindropFX({
                    canvas: canvas,
                    background: bgSource,
                    transparentBackground: false,
                    spawnInterval: [0.03, 0.12],
                    spawnSize: [30, 65],
                    spawnLimit: 500,
                    dropletsPerSeconds: 500,
                    dropletSize: [6, 18],
                    mist: false,
                    backgroundBlurSteps: 2,
                    raindropShadowOffset: 0.75,
                    raindropLightBump: 0.6
                });
                raindropFx.start();
                window.currentRainInstance = raindropFx;
                window.addEventListener('resize', handleRainResize, { passive: true });

                if (videoSource) {
                    let busy = false;
                    window.currentRainVideoTimer = setInterval(async () => {
                        if (busy || document.hidden || bgMedia.paused || window.currentRainInstance !== raindropFx) return;
                        if (!videoSource.draw()) return;
                        busy = true;
                        try {
                            await raindropFx.setBackground(videoSource.canvas);
                        } catch (_) {
                            clearInterval(window.currentRainVideoTimer);
                            window.currentRainVideoTimer = null;
                        }
                        busy = false;
                    }, 66);
                }
            } catch (err) {
                console.error('Error starting RaindropFX:', err);
            }
        }).catch(err => {
            console.error('Failed to load raindrop-fx library:', err);
        });
    };

    /**
     * Effetto della pagina. Tutti tranne il glass rain arrivano da
     * assets/js/profile-effects.js, lo stesso motore delle anteprime
     * dell'editor.
     */
    const initProfileEffects = () => {
        const effect = body.dataset.profileEffect || 'none';
        const layer = document.querySelector('.profile-effects-layer');

        stopRain();
        if (window.currentPageEffect) {
            window.currentPageEffect.destroy();
            window.currentPageEffect = null;
        }
        if (!layer) return;
        layer.querySelectorAll('.profile-effect-dot').forEach((dot) => dot.remove());

        if (effect === 'glass_rain') {
            if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) startGlassRain(layer);
            return;
        }

        if (window.CripsumPageEffects) {
            window.currentPageEffect = window.CripsumPageEffects.mount(layer, effect);
        }
    };
    window.initProfileEffects = initProfileEffects;

    /** Effetto del cursore: stesso motore delle anteprime dell'editor. */
    const initCursorEffects = () => {
        if (window.currentCursorEffect) {
            window.currentCursorEffect.destroy();
            window.currentCursorEffect = null;
        }
        const cursorEffect = body.dataset.cursorEffect || 'none';
        if (cursorEffect === 'none' || !window.CripsumCursorEffects) return;
        window.currentCursorEffect = window.CripsumCursorEffects.mount(body, cursorEffect);
    };
    window.initCursorEffects = initCursorEffects;

    /**
     * Immagine del cursore: il motore e' assets/js/profile-cursor.js, lo
     * stesso dell'editor. La configurazione arriva da PHP (data-cursor-config)
     * o dall'anteprima dell'editor, che la riscrive e richiama questa funzione.
     */
    const initCustomCursorImage = () => {
        if (!window.CripsumCursor) return;
        let config = null;
        try {
            config = JSON.parse(body.dataset.cursorConfig || 'null');
        } catch (_) {
            config = null;
        }
        if (window.profileCursor) window.profileCursor.update(config);
        else window.profileCursor = window.CripsumCursor.mount(body, config);
    };
    window.initCustomCursorImage = initCustomCursorImage;


    /** Le due luci dello sfondo sui telefoni: il perche' sta in profile.css, «.bio-orb». */
    const initLights = () => {
        if (!window.matchMedia('(hover: none)').matches) return;
        // Quanto resta, dal centro al bordo, di un cerchio pieno di 208 px sfocato di 60.
        const CURVE = [[0, 0.998], [0.155, 0.986], [0.258, 0.944], [0.335, 0.868], [0.399, 0.762], [0.451, 0.652], [0.495, 0.545], [0.536, 0.442], [0.577, 0.342], [0.621, 0.246], [0.673, 0.155], [0.737, 0.077], [0.814, 0.028], [0.902, 0.007], [1, 0]];
        document.querySelectorAll('.bio-orb').forEach((light) => {
            const canvas = document.createElement('canvas');
            canvas.width = canvas.height = 97;
            const pen = canvas.getContext('2d');
            const gradient = pen.createRadialGradient(48.5, 48.5, 0, 48.5, 48.5, 48.5);
            CURVE.forEach(([at, alpha]) => gradient.addColorStop(at, `rgba(0, 0, 0, ${alpha})`));
            pen.fillStyle = gradient;
            pen.fillRect(0, 0, 97, 97);
            pen.globalCompositeOperation = 'source-in';
            pen.fillStyle = getComputedStyle(light).color;
            pen.fillRect(0, 0, 97, 97);
            light.replaceChildren(canvas);
        });
    };

    /*
     * Chrome per Android, tornando su una scheda lasciata in secondo piano, a
     * volte non ridisegna alcuni strati: sparivano la foto, le visite, il blocco
     * con username e bio. Nascondendo la pagina per un fotogramma gli strati si
     * buttano e si rifanno. Misure e animazioni non cambiano.
     */
    const initWakeRedraw = () => {
        if (!/Android/i.test(navigator.userAgent)) return;
        // Non tutto il menu: aperto, perderebbe il fuoco e con lui la tastiera.
        const parts = [...document.querySelectorAll('#bioPage, .pm-button, [data-floating-audio]')];
        let away = document.hidden;
        const redraw = () => {
            const done = () => parts.forEach((part) => part.classList.remove('is-waking'));
            parts.forEach((part) => part.classList.add('is-waking'));
            requestAnimationFrame(() => requestAnimationFrame(done));
            // Se i fotogrammi non partono la pagina non deve restare nascosta.
            setTimeout(done, 150);
        };
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) away = true;
            else if (away) {
                away = false;
                redraw();
            }
        });
        window.addEventListener('pageshow', (event) => { if (event.persisted) redraw(); });
    };

    /**
     * Ricompone le sezioni secondo le schermate scelte (layout a scorrimento).
     *
     * `data-snap-screens` arriva da profile.php:
     *   [ [ {s:"blocks", id:"a1", i:[0], t:"Chi sono"}, {s:"stats"} ],
     *     [ {s:"links"} ],
     *     [ {s:"blocks", id:"b2", i:[1,2], v:0} ] ]
     *
     * Ogni voce e' una sezione a se'. Lo stesso tipo puo' comparire piu'
     * volte (due "Blocchi liberi" su schermate diverse), ognuna con i suoi
     * elementi, il suo titolo e la sua icona; `v:0` la nasconde.
     *
     * Il server manda ogni tipo una volta sola, con tutti i suoi elementi:
     * qui si fanno le copie e ognuna prende i suoi.
     *
     * Gira prima di inclinazione e comparse, cosi' le copie sono gia' nella
     * pagina quando quelli si agganciano.
     */
    const applyScreenComposition = () => {
        const raw = body.dataset.snapScreens;
        if (!raw) return;

        let screens;
        try { screens = JSON.parse(raw); } catch (_) { return; }
        if (!Array.isArray(screens) || !screens.length) return;

        const content = document.querySelector('.profile-smart-content');
        if (!content) return;

        const originals = new Map();
        content.querySelectorAll('[data-section-type]').forEach((el) => {
            const key = el.dataset.sectionType;
            if (key && !originals.has(key)) originals.set(key, el);
        });
        if (!originals.size) return;

        const itemsOf = (el) => el.querySelector('[data-section-items]');

        // Gli elementi si fotografano e si tolgono PRIMA di distribuirli:
        // spostandoli man mano, le posizioni della configurazione non
        // corrisponderebbero piu' a niente. Si tiene anche una copia della
        // sezione vuota, da cui nascono le altre: presa dopo, porterebbe il
        // titolo gia' cambiato della prima.
        const snapshots = new Map();
        const templates = new Map();
        screens.forEach((slots) => (slots || []).forEach((slot) => {
            if (!slot || !Array.isArray(slot.i) || snapshots.has(slot.s)) return;
            const original = originals.get(slot.s);
            const box = original && itemsOf(original);
            if (!box) return;
            snapshots.set(slot.s, Array.from(box.children));
            box.textContent = '';
            templates.set(slot.s, original.cloneNode(true));
        }));

        /** L'icona di una copia: classe Font Awesome o immagine caricata. */
        const iconNode = (icon) => {
            if (/^(https?:\/\/|\/uploads\/)/i.test(icon)) {
                const wrap = document.createElement('span');
                wrap.className = 'profile-custom-icon-wrap';
                const img = document.createElement('img');
                img.className = 'profile-custom-icon';
                img.alt = '';
                img.src = icon;
                wrap.appendChild(img);
                return wrap;
            }
            const i = document.createElement('i');
            i.className = icon;
            i.setAttribute('aria-hidden', 'true');
            return i;
        };

        /**
         * Titolo e icona propri di una copia. Senza, resta l'intestazione
         * della sezione; con `h`, l'intestazione sparisce.
         */
        const applyHeading = (el, slot) => {
            const inside = el.querySelector(':scope > .pf-in') || el;
            let heading = inside.querySelector(':scope > .pf-head');
            if (slot.h) {
                heading?.remove();
                return;
            }
            const title = typeof slot.t === 'string' ? slot.t.trim() : '';
            const icon = typeof slot.c === 'string' ? slot.c.trim() : '';
            if (!title && !icon) return;

            if (!heading) {
                // I blocchi liberi non hanno intestazione finche' non se ne
                // sceglie una: la copia se la crea uguale alle altre.
                heading = document.createElement('h2');
                heading.className = 'pf-head';
                heading.innerHTML = '<span class="pf-head__t"></span>';
                inside.insertBefore(heading, inside.firstChild);
            }
            if (icon) {
                let box = heading.querySelector('.pf-head__i');
                if (!box) {
                    box = document.createElement('span');
                    box.className = 'pf-head__i';
                    heading.insertBefore(box, heading.firstChild);
                }
                box.replaceChildren(iconNode(icon));
            }
            if (title) {
                heading.querySelector('.pf-head__t').textContent = title;
                el.dataset.sectionTitle = title;
            }
        };

        const built = [];
        const firstVisible = new Map();
        const claimed = new Map();

        screens.forEach((slots, screenIndex) => {
            (slots || []).forEach((slot) => {
                const original = slot && originals.get(slot.s);
                if (!original) return;

                const snapshot = snapshots.get(slot.s);
                const mine = claimed.get(slot.s) || new Set();
                const wanted = [];
                if (snapshot && Array.isArray(slot.i)) {
                    slot.i.forEach((index) => {
                        if (!snapshot[index] || mine.has(index)) return;
                        mine.add(index);
                        wanted.push(snapshot[index]);
                    });
                    claimed.set(slot.s, mine);
                }

                // Nascosta: i suoi elementi restano suoi, ma non si vede.
                if (slot.v === 0) return;

                const isFirst = !firstVisible.has(slot.s);
                let el = original;
                if (!isFirst) {
                    el = (templates.get(slot.s) || original).cloneNode(true);
                    const box = itemsOf(el);
                    if (box) box.textContent = '';
                }

                const box = itemsOf(el);
                if (box) wanted.forEach((node) => box.appendChild(node));

                applyHeading(el, slot);
                // L'aspetto proprio di una copia (assets/profile-sections/sections.css).
                if (typeof slot.l === 'string' && slot.l) el.dataset.look = slot.l;
                if (isFirst) firstVisible.set(slot.s, el);
                el.dataset.snapScreen = String(screenIndex);
                built.push(el);
            });
        });

        // Un elemento che nessuna sezione ha rivendicato va nella prima
        // visibile del suo tipo: una configurazione rimasta indietro non
        // deve far sparire contenuti.
        snapshots.forEach((snapshot, key) => {
            const mine = claimed.get(key) || new Set();
            const target = firstVisible.get(key);
            const box = target && itemsOf(target);
            snapshot.forEach((node, index) => {
                if (!mine.has(index) && box) box.appendChild(node);
            });
        });

        // Un tipo con tutte le copie nascoste non si vede proprio.
        originals.forEach((el, key) => {
            if (snapshots.has(key) && !firstVisible.has(key)) el.remove();
        });

        // Le sezioni rimaste senza elementi non lasciano un riquadro vuoto.
        const kept = built.filter((el) => {
            const box = itemsOf(el);
            if (!box || !snapshots.has(el.dataset.sectionType)) return true;
            if (box.children.length > 0) return true;
            el.remove();
            return false;
        });

        kept.forEach((el) => {
            // Anche le sezioni senza elenco (statistiche, badge, attivita')
            // vanno rimesse in fila: saltarle le lasciava dov'erano, e
            // l'ordine delle schermate non tornava.
            content.appendChild(el);
        });

        // Quello che le schermate non nominano resta in fondo, dov'era.
        originals.forEach((el) => {
            if (el.isConnected && !el.dataset.snapScreen) content.appendChild(el);
        });
    };

    /*
     * Subito, non al DOMContentLoaded: lo scorrimento a schermate parte in
     * fondo a questo file e avvolge le sezioni. Se le schermate si
     * ricomponessero dopo, non troverebbe piu' niente da spezzare.
     */
    applyScreenComposition();

    /*
     * L'anteprima dell'editor cambia la pagina senza ricaricarla
     * (assets/js/profile-live.js): qui si riparte solo da quello che e' nuovo.
     */
    window.CripsumProfile = {
        compose: applyScreenComposition,
        refresh({ player = false, floating = false, touched = [] } = {}) {
            const near = (selector) => touched.some((el) => el.matches?.(selector) || el.querySelector?.(selector) || el.closest?.(selector));
            document.querySelectorAll('.js-reveal:not(.is-visible)').forEach((item) => item.classList.add('is-visible'));
            initTilt();
            if (near('[data-live-discord-avatar]')) initLiveDiscordAvatars();
            if (player) {
                window.CripsumPlayer?.init();
                const audio = document.getElementById('profileAudio');
                if (audio?.dataset.defaultVolume) audio.volume = getResolvedVolume(body.dataset.profileUrl || 'global', Number(audio.dataset.defaultVolume));
            }
            if (player || floating) initFloatingAudioBtn();
            if (near('.discord-box')) updateActivityTimestamps();
            if (near('.bio-background')) {
                initLights();
                // Il vetro bagnato legge lo sfondo.
                if (body.dataset.profileEffect === 'glass_rain') window.initProfileEffects();
            }
            updateStickyBehavior();
            updateProfileViewportFit();
        },
    };

    document.addEventListener('DOMContentLoaded', () => {
        setAccent(body.dataset.accent || '#0f5bff');
        // Il tema lo decide il proprietario: via la scelta che i visitatori avevano salvato.
        try { localStorage.removeItem('cripsum.profile.viewerTheme'); } catch (_) {}
        initReveal();
        initLiveDiscordAvatars();
        initTilt();
        window.CripsumPlayer?.init();
        initFloatingAudioBtn();
        initProfileEffects();
        initCursorEffects();
        initCustomCursorImage();
        initDiscordWidget();
        updateActivityTimestamps();
        initLights();
        initWakeRedraw();

        updateStickyBehavior();
        updateProfileViewportFit();
        window.addEventListener('resize', updateStickyBehavior);
        window.addEventListener('resize', updateProfileViewportFit);
        window.addEventListener('load', updateStickyBehavior);
        window.addEventListener('load', updateProfileViewportFit);
        if (window.ResizeObserver) {
            const profilePage = document.getElementById('bioPage');
            if (profilePage) {
                new ResizeObserver(updateProfileViewportFit).observe(profilePage);
                const hero = profilePage.querySelector('.profile-smart-hero');
                if (hero) new ResizeObserver(updateStickyBehavior).observe(hero);
            }
        }
        setInterval(updateActivityTimestamps, 1000);
        setInterval(refreshDiscordStatus, 30000);

        // Click to Enter Overlay
        const overlay = document.getElementById('clickToEnterOverlay');
        if (overlay) {
            overlay.addEventListener('click', async () => {
                const audio = window.getActiveAudioElement();
                if (audio) {
                    try {
                        if (audio === document.getElementById('profileBgVideo')) {
                            audio.muted = false;
                        }
                        await audio.play();
                    } catch (e) {
                        console.warn('Autoplay via click to enter skipped:', e.message);
                    }
                }
                document.documentElement.classList.remove('click-to-enter-active');
                document.body.classList.remove('click-to-enter-active');
                overlay.classList.add('is-hidden');
                overlay.addEventListener('transitionend', () => overlay.remove(), { once: true });
            });
        }
    });
})();

/* V2.9.2 - autoplay hidden profile music when player is disabled */
(() => {
    'use strict';

    const showProfileToast = (message) => {
        if (typeof window.profileToast === 'function') {
            window.profileToast(message);
        }
    };

    document.addEventListener('DOMContentLoaded', () => {
        const audio = window.getActiveAudioElement();
        const useBgVideoAudio = document.body.dataset.bgUseVideoAudio === '1';
        const hasAutoplay = (audio && audio.dataset && audio.dataset.autoplay === '1') || useBgVideoAudio;
        if (!audio || !hasAutoplay) return;
        if (document.getElementById('clickToEnterOverlay')) return;

        const defaultVol = Number(audio.dataset.defaultVolume || 0.18);
        const profileUrl = document.body.dataset.profileUrl || 'global';
        const resolvedVolume = window.getResolvedVolume(profileUrl, defaultVol);
        audio.volume = resolvedVolume;
        audio.loop = true;
        
        if (audio === document.getElementById('profileBgVideo')) {
            audio.muted = false;
        }

        const tryPlay = async (showMessage = false) => {
            const currentActive = window.getActiveAudioElement();
            if (!currentActive) return false;
            try {
                if (currentActive === document.getElementById('profileBgVideo')) {
                    currentActive.muted = false;
                }
                await currentActive.play();
                return true;
            } catch (error) {
                if (showMessage) showProfileToast('Tocca la pagina per avviare l’audio.');
                return false;
            }
        };

        const unlockOnInteraction = () => {
            let armed = true;
            const events = ['pointerdown', 'click', 'keydown', 'touchstart'];
            const cleanup = () => events.forEach((eventName) => document.removeEventListener(eventName, unlock, true));
            const unlock = async (e) => {
                if (e && e.target && e.target.closest('[data-floating-audio]')) return;
                const currentActive = window.getActiveAudioElement();
                if (!currentActive) return;
                if (!armed || !currentActive.paused) return;
                armed = false;
                const ok = await tryPlay(false);
                if (ok) {
                    cleanup();
                    showProfileToast('Audio profilo avviato.');
                } else {
                    armed = true;
                }
            };
            events.forEach((eventName) => document.addEventListener(eventName, unlock, true));
        };

        tryPlay(true).then((ok) => {
            if (!ok) unlockOnInteraction();
        });
    });
})();

/* Premium Custom Tooltips System */
(() => {
    'use strict';

    const body = document.body;
    let activeTooltip = null;
    let tooltipEl = null;
    let showTimeout = null;

    const createTooltip = () => {
        if (tooltipEl) return tooltipEl;
        tooltipEl = document.createElement('div');
        tooltipEl.className = 'profile-custom-tooltip';
        tooltipEl.setAttribute('aria-hidden', 'true');
        
        // Set fallback inline styles to ensure visibility transitions work regardless of cached CSS
        tooltipEl.style.position = 'fixed';
        tooltipEl.style.zIndex = '999999';
        tooltipEl.style.pointerEvents = 'none';
        tooltipEl.style.opacity = '0';
        tooltipEl.style.visibility = 'hidden';
        tooltipEl.style.transform = 'translateY(5px) scale(0.96)';
        tooltipEl.style.transition = 'opacity 0.26s cubic-bezier(0.16, 1, 0.3, 1), transform 0.26s cubic-bezier(0.16, 1, 0.3, 1)';
        
        document.body.appendChild(tooltipEl);
        return tooltipEl;
    };

    const showTooltip = (target, text) => {
        const tooltip = createTooltip();
        tooltip.textContent = text;
        
        tooltip.classList.remove('pos-top', 'pos-bottom');
        
        // Temporarily display block to calculate offset dimensions
        tooltip.style.display = 'block';
        const tWidth = tooltip.offsetWidth;
        const tHeight = tooltip.offsetHeight;
        
        // Position
        const targetRect = target.getBoundingClientRect();
        
        // Position horizontally (center relative to target in viewport coordinates)
        let left = targetRect.left + (targetRect.width - tWidth) / 2;
        const padding = 8;
        if (left < padding) left = padding;
        if (left + tWidth > window.innerWidth - padding) {
            left = window.innerWidth - tWidth - padding;
        }
        
        // Position vertically: try above first
        let top = targetRect.top - tHeight - 8;
        let posClass = 'pos-top';
        
        // If it goes off-screen vertically, put it below
        if (targetRect.top - tHeight - 8 < 0) {
            top = targetRect.bottom + 8;
            posClass = 'pos-bottom';
        }
        
        tooltip.style.left = `${left}px`;
        tooltip.style.top = `${top}px`;
        tooltip.classList.add(posClass);
        
        // Ensure visibility is shown before setting transitions
        tooltip.style.visibility = 'visible';
        
        // Force reflow
        tooltip.offsetHeight;
        
        // Animate in
        tooltip.style.opacity = '1';
        tooltip.style.transform = 'translateY(0) scale(1)';
        
        activeTooltip = target;
    };

    const hideTooltip = () => {
        if (tooltipEl) {
            tooltipEl.style.opacity = '0';
            tooltipEl.style.transform = 'translateY(5px) scale(0.96)';
            
            // Wait for transition to complete before setting visibility hidden
            setTimeout(() => {
                if (activeTooltip === null && tooltipEl.style.opacity === '0') {
                    tooltipEl.style.visibility = 'hidden';
                }
            }, 260);
        }
        activeTooltip = null;
    };

    const cancelShow = () => {
        if (showTimeout) {
            clearTimeout(showTimeout);
            showTimeout = null;
        }
    };

    document.addEventListener('mouseover', (e) => {
        const target = e.target.closest('[title], [data-tooltip]');
        if (!target) return;
        
        if (target === activeTooltip) return;
        
        if (target.hasAttribute('title')) {
            const titleVal = target.getAttribute('title');
            if (titleVal && titleVal.trim() !== '') {
                target.setAttribute('data-tooltip', titleVal);
                target.removeAttribute('title');
            } else {
                return;
            }
        }
        
        const tooltipText = target.getAttribute('data-tooltip');
        if (!tooltipText) return;
        
        cancelShow();
        
        // Premium 500ms hover-delay to prevent tooltip spamming while moving mous
        showTimeout = setTimeout(() => {
            showTooltip(target, tooltipText);
            showTimeout = null;
        }, 500);
    });

    document.addEventListener('mouseout', (e) => {
        const related = e.relatedTarget;
        
        if (activeTooltip) {
            if (related && (related === activeTooltip || activeTooltip.contains(related))) {
                return;
            }
            hideTooltip();
        }
        
        cancelShow();
    });

    document.addEventListener('click', () => {
        cancelShow();
        hideTooltip();
    });
    
    window.addEventListener('scroll', () => {
        cancelShow();
        hideTooltip();
    }, { passive: true });

    // Effetti del nome (lettere che saltano, scintille, braci, bolle).
    const nameEl = document.querySelector('.profile-display-name');
    if (nameEl && window.CripsumNameEffects) {
        window.CripsumNameEffects.apply(nameEl, nameEl.dataset.nameEffect || 'none');
    }

    const initTabTitleAnimation = () => {
        const title = body.dataset.tabTitle || document.title;
        const anim = body.dataset.tabAnimation || 'static';
        const speed = parseInt(body.dataset.tabAnimationSpeed ?? 1000, 10);
        const text = body.dataset.tabAnimationText ?? '';

        if (anim === 'static' || !window.CripsumTabTitle) return;

        // Fotogrammi e tempi stanno in profile-tab-title.js, condiviso con
        // l'anteprima della scheda nell'editor.
        window.CripsumTabTitle.start({ title, animation: anim, speed, text });
    };
    initTabTitleAnimation();

    const initScrollSnapPagination = () => {
        const activeBody = document.body;
        const bioPage = document.getElementById('bioPage');
        if (!bioPage) return;

        // Cleanup function to restore DOM to standard state
        const cleanupSlides = () => {
            const wrappers = Array.from(bioPage.querySelectorAll('.profile-snap-slide-wrapper'));
            wrappers.forEach(wrapper => {
                if (wrapper.classList.contains('profile-smart-hero-wrapper')) {
                    wrapper.classList.remove('profile-snap-slide-wrapper');
                } else {
                    const parent = wrapper.parentNode;
                    while (wrapper.firstChild) {
                        parent.insertBefore(wrapper.firstChild, wrapper);
                    }
                    wrapper.remove();
                }
            });
        };

        // First, restore DOM to clean state before querying
        cleanupSlides();

        // Helper to find all slide elements
        const getSlides = () => {
            const arr = [];
            const heroWrapper = bioPage.querySelector('.profile-smart-hero-wrapper');
            if (heroWrapper) arr.push(heroWrapper);

            const contentWrapper = bioPage.querySelector('.profile-smart-content');
            if (contentWrapper) {
                const children = Array.from(contentWrapper.querySelectorAll(':scope > section, .profile-split-item'));
                children.sort((a, b) => {
                    const styleA = a.style ? a.style.getPropertyValue('--profile-split-order') : '';
                    const styleB = b.style ? b.style.getPropertyValue('--profile-split-order') : '';
                    let orderA = parseInt(styleA, 10);
                    let orderB = parseInt(styleB, 10);
                    if (isNaN(orderA)) orderA = 0;
                    if (isNaN(orderB)) orderB = 0;
                    return orderA - orderB;
                });
                children.forEach(child => arr.push(child));
            }
            return arr;
        };

        const rawSlides = getSlides();

        // Cleanup global listeners - clear from window
        if (window._snapWheelHandler) {
            window.removeEventListener('wheel', window._snapWheelHandler, { passive: false });
            window._snapWheelHandler = null;
        }
        if (window._snapTouchStartHandler) {
            window.removeEventListener('touchstart', window._snapTouchStartHandler);
            window._snapTouchStartHandler = null;
        }
        if (window._snapTouchMoveHandler) {
            window.removeEventListener('touchmove', window._snapTouchMoveHandler, { passive: false });
            window._snapTouchMoveHandler = null;
        }
        if (window._snapTouchEndHandler) {
            window.removeEventListener('touchend', window._snapTouchEndHandler);
            window._snapTouchEndHandler = null;
        }
        if (window._snapKeyDownHandler) {
            window.removeEventListener('keydown', window._snapKeyDownHandler);
            window._snapKeyDownHandler = null;
        }
        if (window._snapResizeHandler) {
            window.removeEventListener('resize', window._snapResizeHandler);
            window._snapResizeHandler = null;
        }
        if (window._snapResizeObserver) {
            window._snapResizeObserver.disconnect();
            window._snapResizeObserver = null;
        }

        const existingDots = document.querySelector('.profile-snap-dots');
        if (existingDots) existingDots.remove();

        rawSlides.forEach(slide => {
            slide.classList.remove('profile-snap-slide', 'slide-active', 'slide-before', 'slide-after', 'is-active');
        });

        // 1. Mobile Check (< 768px)
        const isMobileWidth = () => window.innerWidth < 768;

        // If data-layout-snap is not active, OR we are on mobile, stop here!
        if (activeBody.getAttribute('data-layout-snap') !== '1' || isMobileWidth()) {
            activeBody.classList.remove('snap-active');
            bioPage.scrollTop = 0;

            // Keep the resize listener active so that if they resize back to desktop, it activates.
            if (activeBody.getAttribute('data-layout-snap') === '1') {
                const handleResize = () => {
                    if (window.innerWidth >= 768) {
                        initScrollSnapPagination();
                    }
                };
                window._snapResizeHandler = handleResize;
                window.addEventListener('resize', handleResize);
            }
            return;
        }

        if (rawSlides.length <= 1) {
            activeBody.classList.remove('snap-active');
            return;
        }

        // Activate snap mode – CSS depends on this class
        activeBody.classList.add('snap-active');

        /*
         * A quale schermata appartiene ogni pezzo.
         *
         * Lo dice `data-snap-screen`, che applyScreenComposition() ha gia'
         * scritto su ogni sezione (e su ogni parte, quando una sezione e'
         * spezzata fra schermate diverse). Qui si raggruppano i pezzi
         * consecutivi che portano lo stesso numero: prima ogni sezione era
         * per forza una schermata a se'.
         */
        const slides = [];
        let openWrapper = null;
        let openScreen = null;

        rawSlides.forEach(slide => {
            if (slide.classList.contains('profile-smart-hero-wrapper')) {
                slide.classList.add('profile-snap-slide-wrapper');
                slide.classList.add('profile-snap-slide');
                slides.push(slide);
                // La card del profilo resta una schermata sua.
                openWrapper = null;
                openScreen = null;
                return;
            }

            // Un pezzo senza numero fa schermata a se', come prima.
            const screen = slide.dataset.snapScreen !== undefined ? slide.dataset.snapScreen : null;

            if (openWrapper && screen !== null && screen === openScreen) {
                openWrapper.appendChild(slide);
                openWrapper.classList.add('is-multi');
                return;
            }

            const wrapper = document.createElement('div');
            wrapper.className = 'profile-snap-slide-wrapper profile-snap-slide';
            slide.parentNode.insertBefore(wrapper, slide);
            wrapper.appendChild(slide);
            slides.push(wrapper);
            openWrapper = wrapper;
            openScreen = screen;
        });

        // Raggruppando, tutte le sezioni possono finire in una schermata sola:
        // con la card del profilo fanno due, ma se resta una sola schermata lo
        // scorrimento a schermate non ha piu' senso.
        if (slides.length <= 1) {
            activeBody.classList.remove('snap-active');
            cleanupSlides();
            return;
        }

        /*
         * Scorrimento a schermate.
         *
         * Una slide piu' corta dello schermo si attraversa con un gesto. Una slide
         * piu' alta si scorre dentro liberamente e si esce solo dai bordi, con un
         * gesto nuovo e una spinta decisa. Prima ogni evento della rotella faceva
         * partire una nuova animazione senza fermare le altre (il trackpad ne
         * manda decine al secondo), e l'inerzia arrivata al bordo faceva cambiare
         * slide piu' volte di fila: da li' gli scatti su e giu'.
         */
        let activeIndex = 0;
        let animFrame = 0;
        let anim = null;                 // { kind: 'slide' | 'inner', target }
        let lastWheelAt = 0;
        let gestureLocked = false;       // questo gesto ha gia' cambiato slide o toccato un bordo
        let edgePush = 0;                // spinta accumulata verso il bordo
        const SLIDE_MS = 750;
        const GESTURE_GAP = 180;         // ms senza rotella: il gesto e' finito
        const PUSH_TALL = 90;            // px di spinta per uscire da una slide alta
        const PUSH_SHORT = 30;           // e da una normale

        const easeInOutCubic = (t) => {
            return t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
        };

        const viewport = () => bioPage.clientHeight || window.innerHeight;

        const bounds = (slide) => {
            const start = slide.offsetTop;
            const height = slide.offsetHeight;
            return { start, max: Math.max(start, start + height - viewport()), tall: height > viewport() + 2 };
        };

        const clampInto = (pos, b) => Math.min(b.max, Math.max(b.start, pos));

        /** Un'animazione sola alla volta: quella nuova sostituisce la vecchia. */
        const animateTo = (pos, duration, kind) => {
            cancelAnimationFrame(animFrame);
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) duration = 0;
            const from = bioPage.scrollTop;
            anim = { kind, target: pos };
            let startTime = 0;
            const step = (ts) => {
                if (!startTime) startTime = ts;
                const p = duration > 0 ? Math.min((ts - startTime) / duration, 1) : 1;
                const eased = kind === 'slide' ? easeInOutCubic(p) : 1 - Math.pow(1 - p, 3);
                bioPage.scrollTop = from + (pos - from) * eased;
                if (p < 1) {
                    animFrame = requestAnimationFrame(step);
                } else {
                    anim = null;
                    animFrame = 0;
                }
            };
            animFrame = requestAnimationFrame(step);
        };

        const stopInnerAnimation = () => {
            if (anim && anim.kind === 'inner') {
                cancelAnimationFrame(animFrame);
                anim = null;
                animFrame = 0;
            }
        };

        const slideAnimating = () => !!anim && anim.kind === 'slide';
        const currentPos = () => (anim && anim.kind === 'inner' ? anim.target : bioPage.scrollTop);

        const dotsContainer = document.createElement('div');
        dotsContainer.className = 'profile-snap-dots';
        const dots = [];

        /**
         * Va a una slide. Salendo in una slide piu' alta dello schermo si arriva
         * al suo fondo, dove si era rimasti: prima si finiva in cima.
         */
        const goToSlide = (index, { fromBelow = false, instant = false } = {}) => {
            if (index < 0 || index >= slides.length) return false;

            activeIndex = index;
            window._snapIndex = index;
            const b = bounds(slides[activeIndex]);
            const target = fromBelow ? b.max : b.start;
            if (instant) {
                cancelAnimationFrame(animFrame);
                anim = null;
                bioPage.scrollTop = target;
            } else {
                animateTo(target, SLIDE_MS, 'slide');
            }

            slides.forEach((slide, idx) => {
                slide.classList.toggle('is-active', idx === activeIndex);
            });

            dots.forEach((dot, idx) => {
                dot.classList.toggle('is-active', idx === activeIndex);
            });
            return true;
        };

        slides.forEach((slide, index) => {
            const dot = document.createElement('button');
            dot.type = 'button';
            dot.className = 'profile-snap-dot';

            let label = '';
            if (index === 0) {
                label = 'Profile';
            } else {
                let sectionEl = slide.querySelector('[data-section-title]');
                if (!sectionEl && slide.hasAttribute && slide.hasAttribute('data-section-title')) {
                    sectionEl = slide;
                }
                if (sectionEl) {
                    label = sectionEl.getAttribute('data-section-title') || '';
                }

                if (!label) {
                    const titleEl = slide.querySelector('h2, h3');
                    if (titleEl) {
                        label = titleEl.textContent.trim();
                    }
                }

                if (!label) {
                    // I blocchi liberi non hanno un titolo finche' non se ne scrive uno.
                    const isItalian = document.documentElement.lang === 'it';
                    label = sectionEl?.dataset.sectionType === 'blocks'
                        ? (isItalian ? 'Blocco' : 'Block')
                        : `${isItalian ? 'Sezione' : 'Section'} ${index}`;
                }
            }
            dot.setAttribute('data-label', label);

            dot.addEventListener('click', () => {
                if (slideAnimating()) return;
                goToSlide(index);
            });

            dotsContainer.appendChild(dot);
            dots.push(dot);
        });

        document.body.appendChild(dotsContainer);

        // Set initial state
        goToSlide(0, { instant: true });
        window._snapGo = (index) => goToSlide(Math.min(index, slides.length - 1), { instant: true });

        // 1. Rotella e trackpad
        const wheelDelta = (e) => {
            if (e.deltaMode === 1) return e.deltaY * 16;          // righe
            if (e.deltaMode === 2) return e.deltaY * viewport();  // pagine
            return e.deltaY;
        };

        const handleWheel = (e) => {
            if (window.innerWidth < 768) return;
            e.preventDefault();

            const now = performance.now();
            if (now - lastWheelAt > GESTURE_GAP) {
                gestureLocked = false;
                edgePush = 0;
            }
            lastWheelAt = now;

            const delta = wheelDelta(e);
            if (Math.abs(delta) < 1) return;

            // Durante il cambio di slide la rotella e l'inerzia non contano, e il
            // gesto resta bloccato finche' non si ferma.
            if (slideAnimating()) {
                gestureLocked = true;
                return;
            }
            if (gestureLocked) return;

            const currentSlide = slides[activeIndex];
            if (!currentSlide) return;
            const b = bounds(currentSlide);
            const dir = delta > 0 ? 1 : -1;

            if (b.tall) {
                const pos = currentPos();
                const atEdge = dir > 0 ? pos >= b.max - 1 : pos <= b.start + 1;
                if (!atEdge) {
                    const next = clampInto(pos + delta, b);
                    if (Math.abs(delta) >= 40) {
                        // Rotella del mouse: scatti lunghi, meglio un'animazione breve.
                        animateTo(next, 180, 'inner');
                    } else {
                        // Trackpad: segue il dito uno a uno.
                        stopInnerAnimation();
                        bioPage.scrollTop = next;
                    }
                    edgePush = 0;
                    // Arrivato al bordo con questo gesto: per uscire ne serve un altro.
                    if (next <= b.start + 1 || next >= b.max - 1) gestureLocked = true;
                    return;
                }
            }

            edgePush += Math.abs(delta);
            if (edgePush < (b.tall ? PUSH_TALL : PUSH_SHORT)) return;

            edgePush = 0;
            gestureLocked = true;
            goToSlide(activeIndex + dir, { fromBelow: dir < 0 });
        };

        window._snapWheelHandler = handleWheel;
        window.addEventListener('wheel', handleWheel, { passive: false });

        // 2. Tocco (tablet): dentro una slide alta il dito scorre, dai bordi si cambia slide
        let touchStartY = 0;
        let touchStartPos = 0;
        let touchStartedAtTop = false;
        let touchStartedAtBottom = false;

        const handleTouchStart = (e) => {
            if (window.innerWidth < 768) return;
            stopInnerAnimation();
            touchStartY = e.touches[0].clientY;
            touchStartPos = bioPage.scrollTop;
            const currentSlide = slides[activeIndex];
            if (currentSlide) {
                const b = bounds(currentSlide);
                touchStartedAtTop = touchStartPos <= b.start + 1;
                touchStartedAtBottom = touchStartPos >= b.max - 1;
            }
        };

        const handleTouchMove = (e) => {
            if (window.innerWidth < 768) return;
            e.preventDefault();
            if (slideAnimating()) return;

            const currentSlide = slides[activeIndex];
            if (!currentSlide) return;
            const b = bounds(currentSlide);
            if (b.tall) {
                bioPage.scrollTop = clampInto(touchStartPos + (touchStartY - e.touches[0].clientY), b);
            }
        };

        const handleTouchEnd = (e) => {
            if (window.innerWidth < 768) return;
            if (slideAnimating()) return;

            const diffY = touchStartY - e.changedTouches[0].clientY;
            if (Math.abs(diffY) <= 50) return;

            const currentSlide = slides[activeIndex];
            if (!currentSlide) return;
            const b = bounds(currentSlide);
            const dir = diffY > 0 ? 1 : -1;

            // In una slide alta si cambia solo se il gesto e' partito dal bordo:
            // altrimenti il dito ha solo scorso il contenuto.
            if (b.tall && !(dir > 0 ? touchStartedAtBottom : touchStartedAtTop)) return;

            goToSlide(activeIndex + dir, { fromBelow: dir < 0 });
        };

        window._snapTouchStartHandler = handleTouchStart;
        window._snapTouchMoveHandler = handleTouchMove;
        window._snapTouchEndHandler = handleTouchEnd;

        window.addEventListener('touchstart', handleTouchStart, { passive: true });
        window.addEventListener('touchmove', handleTouchMove, { passive: false });
        window.addEventListener('touchend', handleTouchEnd, { passive: true });

        // 3. Tastiera
        const handleKeyDown = (e) => {
            if (window.innerWidth < 768) return;
            const activeEl = document.activeElement;
            if (activeEl && (activeEl.tagName === 'INPUT' || activeEl.tagName === 'TEXTAREA' || activeEl.isContentEditable)) {
                return;
            }

            const keys = ['ArrowDown', 'ArrowUp', 'PageDown', 'PageUp', ' '];
            if (!keys.includes(e.key)) return;
            e.preventDefault();
            if (slideAnimating()) return;

            const currentSlide = slides[activeIndex];
            if (!currentSlide) return;
            const b = bounds(currentSlide);
            const dir = (e.key === 'ArrowUp' || e.key === 'PageUp') ? -1 : 1;

            if (b.tall) {
                const pos = currentPos();
                const atEdge = dir > 0 ? pos >= b.max - 1 : pos <= b.start + 1;
                if (!atEdge) {
                    const stepSize = (e.key === 'PageDown' || e.key === 'PageUp') ? viewport() * 0.8 : 150;
                    animateTo(clampInto(pos + dir * stepSize, b), 220, 'inner');
                    return;
                }
            }

            goToSlide(activeIndex + dir, { fromBelow: dir < 0 });
        };

        window._snapKeyDownHandler = handleKeyDown;
        window.addEventListener('keydown', handleKeyDown);

        // 4. Resize e contenuti che cambiano altezza (immagini, embed che si caricano)
        let lastWidth = window.innerWidth;
        const realign = () => {
            if (window.innerWidth < 768 || anim) return;
            const currentSlide = slides[activeIndex];
            if (!currentSlide) return;
            const b = bounds(currentSlide);
            // Dentro una slide alta si resta dove si era; le altre tornano allineate.
            bioPage.scrollTop = b.tall ? clampInto(bioPage.scrollTop, b) : b.start;
        };

        const handleResize = () => {
            const currentWidth = window.innerWidth;
            // Re-init completely if we cross the mobile/desktop threshold
            if ((lastWidth < 768 && currentWidth >= 768) || (lastWidth >= 768 && currentWidth < 768)) {
                lastWidth = currentWidth;
                initScrollSnapPagination();
                return;
            }
            lastWidth = currentWidth;
            realign();
        };
        window._snapResizeHandler = handleResize;
        window.addEventListener('resize', handleResize);

        if (window._snapResizeObserver) window._snapResizeObserver.disconnect();
        if ('ResizeObserver' in window) {
            let pending = 0;
            window._snapResizeObserver = new ResizeObserver(() => {
                cancelAnimationFrame(pending);
                pending = requestAnimationFrame(realign);
            });
            slides.forEach((slide) => window._snapResizeObserver.observe(slide));
        }
    };

    initScrollSnapPagination();
    window.initScrollSnapPagination = initScrollSnapPagination;
})();
