/** Il menu dei profili: includes/profile_menu/menu.php. */
(() => {
    'use strict';

    const root = document.querySelector('[data-profile-menu]');
    if (!root) return;
    const button = root.querySelector('.pm-button');
    const panel = root.querySelector('.pm-panel');
    const phone = window.matchMedia('(max-width: 640px)');

    // ── Il lato: opposto al volume quando sta in basso a destra ──
    const volume = document.querySelector('[data-floating-audio]');
    const place = () => {
        const taken = !!volume && volume.classList.contains('position-bottom-right') && getComputedStyle(volume).display !== 'none';
        root.dataset.side = taken ? 'left' : 'right';
    };
    if (volume) {
        new MutationObserver(place).observe(volume, { attributes: true, attributeFilter: ['class', 'style'] });
        place();
    }

    // ── Sul telefono si ritira scorrendo in giu' e torna scorrendo in su ──
    const tops = new WeakMap();
    document.addEventListener('scroll', (event) => {
        const box = event.target === document ? document.scrollingElement : event.target;
        if (!phone.matches || !(box === document.scrollingElement || box === document.body || box.id === 'bioPage')) return;
        const before = tops.get(box) ?? 0;
        const now = Math.max(0, box.scrollTop);
        if (Math.abs(now - before) < 6) return;
        tops.set(box, now);
        const atEnd = now + box.clientHeight >= box.scrollHeight - 48;
        root.classList.toggle('is-away', now > before && now > 60 && !atEnd);
    }, { capture: true, passive: true });

    if (!panel) return;

    const calm = window.matchMedia('(prefers-reduced-motion: reduce)');
    const body = panel.querySelector('.pm-body');
    const views = [...panel.querySelectorAll('.pm-view')];
    const viewOf = (name) => views.find((v) => v.dataset.pmView === name);
    const menu = viewOf('menu');
    let current = 'menu';
    let opener = null;
    let settle;

    // ── Le viste: una alla volta, entrano di lato e il pannello cambia altezza ──
    const ready = {}; // cosa fare quando una vista compare
    const show = (name, { back = false, instant = false } = {}) => {
        const view = viewOf(name);
        if (!view) return;
        const before = body.offsetHeight;
        views.forEach((v) => {
            v.hidden = v !== view;
            v.classList.remove('is-entering');
        });
        current = name;
        view.scrollTop = 0;
        clearTimeout(settle);
        body.style.height = '';
        if (!instant && !calm.matches) {
            const after = view.offsetHeight;
            view.style.setProperty('--pm-from', back ? '-26px' : '26px');
            view.classList.add('is-entering');
            body.style.height = `${before}px`;
            void body.offsetHeight;
            body.style.height = `${after}px`;
            settle = setTimeout(() => { body.style.height = ''; }, 360);
        }
        ready[name]?.();
        if (instant) return;
        (name === 'menu' ? opener : view.querySelector('input[type="search"]') || view.querySelector('h2'))?.focus({ preventScroll: true });
    };

    // ── Aprire, chiudere e tornare indietro ──
    // Sul telefono ogni passo (pannello, vista) sta nella cronologia, cosi' il
    // tasto indietro ne toglie uno alla volta invece di lasciare la pagina.
    let steps = 0;
    const step = () => {
        if (!phone.matches) return;
        steps += 1;
        history.pushState({ profileMenu: steps }, '');
    };
    const leaveHistory = () => {
        const n = steps;
        steps = 0;
        if (n) history.go(-n);
        return n;
    };

    // Il pannello sta nel livello piu' alto del browser, sopra a ogni z-index: il
    // cursore personalizzato e la sua scia ci finirebbero sotto. Come popover
    // salgono nello stesso livello, e chi arriva dopo sta sopra.
    let lowering;
    const cursorLayers = () => document.querySelectorAll('body > .cfx, body > .cripsum-cursor-follower');
    const lowerCursor = () => cursorLayers().forEach((layer) => {
        if (!layer.hasAttribute('popover')) return;
        if (layer.matches(':popover-open')) layer.hidePopover();
        layer.removeAttribute('popover');
        layer.classList.remove('pm-cursor-layer');
    });
    const raiseCursor = () => {
        clearTimeout(lowering);
        lowerCursor();
        if (!HTMLElement.prototype.showPopover) return;
        cursorLayers().forEach((layer) => {
            layer.classList.add('pm-cursor-layer');
            layer.setAttribute('popover', 'manual');
            layer.showPopover();
        });
    };

    const open = () => {
        root.classList.remove('is-away');
        panel.style.removeProperty('--pm-drag');
        show('menu', { instant: true });
        panel.showModal();
        raiseCursor();
        button.setAttribute('aria-expanded', 'true');
        panel.focus({ preventScroll: true });
        step();
    };
    const close = () => { if (panel.open) panel.close(); };
    const back = () => {
        if (current === 'sent') close();
        else if (steps > 1) history.back();
        else show('menu', { back: true });
    };

    button.addEventListener('click', () => (panel.open ? close() : open()));
    panel.addEventListener('close', () => {
        button.setAttribute('aria-expanded', 'false');
        button.focus({ preventScroll: true });
        // Dopo l'uscita: finche' svanisce, il pannello e' ancora li' sopra.
        lowering = setTimeout(lowerCursor, 320);
        leaveHistory();
    });
    window.addEventListener('popstate', (event) => {
        if (!steps) return;
        steps = Math.min(steps, Number(event.state?.profileMenu) || 0);
        if (!steps || current === 'sent') close();
        else show('menu', { back: true });
    });
    // Tornando indietro da un'altra pagina il browser puo' riproporla col pannello aperto.
    window.addEventListener('pagehide', () => { steps = 0; close(); });

    panel.addEventListener('click', (event) => {
        const box = panel.getBoundingClientRect();
        const outside = event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
        if (event.target === panel && outside) close();
    });
    // Esc, e il gesto indietro di Android, che arriva come «cancel».
    panel.addEventListener('cancel', (event) => {
        if (event.target !== panel || current === 'menu' || current === 'sent') return;
        event.preventDefault();
        back();
    });

    panel.addEventListener('keydown', (event) => {
        // Le schermate del profilo scorrono con gli stessi tasti.
        event.stopPropagation();
        if (event.key === 'Escape' && current !== 'menu' && current !== 'sent') {
            event.preventDefault();
            back();
            return;
        }
        if (current !== 'menu') return;
        const list = [...menu.querySelectorAll('.pm-row')];
        const at = list.indexOf(document.activeElement);
        const next = { ArrowDown: at + 1, ArrowUp: at < 0 ? list.length - 1 : at - 1, Home: 0, End: list.length - 1 }[event.key];
        if (next === undefined) return;
        event.preventDefault();
        list[(next + list.length) % list.length].focus();
    });
    ['wheel', 'touchstart', 'touchmove', 'touchend'].forEach((type) => panel.addEventListener(type, (event) => event.stopPropagation(), { passive: true }));

    const goTo = (name) => {
        step();
        show(name);
    };
    panel.addEventListener('click', (event) => {
        const go = event.target.closest('[data-pm-go]');
        if (go) {
            opener = go;
            goTo(go.dataset.pmGo);
        } else if (event.target.closest('[data-pm-back]')) back();
        else if (event.target.closest('[data-pm-close]')) close();
    });

    // Sul telefono un link parte dopo aver tolto i passi in piu' dalla cronologia:
    // altrimenti, tornando, i primi «indietro» non farebbero niente.
    panel.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');
        if (!link || !steps || event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        window.addEventListener('popstate', () => location.assign(link.href), { once: true });
        leaveHistory();
    });

    // ── La tastiera del telefono copre il fondo dello schermo: il foglio ci sta sopra ──
    const screenView = window.visualViewport;
    const liftKeys = () => {
        const keys = panel.open && phone.matches ? Math.max(0, window.innerHeight - screenView.height - screenView.offsetTop) : 0;
        root.style.setProperty('--pm-keys', `${Math.round(keys)}px`);
        root.classList.toggle('is-typing', keys > 120);
    };
    if (screenView) {
        screenView.addEventListener('resize', liftKeys);
        screenView.addEventListener('scroll', liftKeys);
    }

    // ── Copia link: la conferma sta sulla riga o sull'icona ──
    const copy = async (text) => {
        try {
            await navigator.clipboard.writeText(text);
            return true;
        } catch {
            // Senza permesso o senza https: la strada di una volta. Il campo sta
            // nel pannello, perche' il resto della pagina non prende il fuoco.
            const field = document.createElement('textarea');
            field.value = text;
            field.style.cssText = 'position: fixed; opacity: 0';
            panel.append(field);
            field.select();
            const ok = document.execCommand('copy');
            field.remove();
            return ok;
        }
    };
    panel.querySelectorAll('[data-pm-copy]').forEach((node) => {
        const label = node.querySelector('span');
        const icon = label ? null : node.querySelector('i');
        const text = label ? label.textContent : node.getAttribute('aria-label');
        const say = (value) => (label ? (label.textContent = value) : node.setAttribute('aria-label', value));
        let timer;
        node.addEventListener('click', async () => {
            const ok = await copy(node.dataset.pmCopy);
            node.focus({ preventScroll: true });
            node.classList.toggle('is-done', ok);
            if (icon) icon.className = ok ? 'fa-solid fa-check' : 'fa-solid fa-xmark';
            say(ok ? node.dataset.done : node.dataset.failed);
            clearTimeout(timer);
            timer = setTimeout(() => {
                node.classList.remove('is-done');
                if (icon) icon.className = 'fa-regular fa-copy';
                say(text);
            }, 1800);
        });
    });

    // ── Condividi ──
    const share = viewOf('share');
    const qrBox = share.querySelector('.pm-qr');
    const saveQr = share.querySelector('[data-pm-save-qr]');
    const send = share.querySelector('[data-pm-send]');
    let qrScript = null;
    let dots = null;

    /** Il QR si disegna qui, con la libreria della verifica in due passaggi: nessun servizio esterno. */
    const loadQr = () => qrScript ??= new Promise((resolve) => {
        const script = document.createElement('script');
        script.src = 'https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js';
        script.integrity = 'sha384-8FWZA6BGMXhsfO+BLtrJK0We6gg5o1JyO8xQm6peWDEUs17ACA5ziE/NIAkl9z2k';
        script.crossOrigin = 'anonymous';
        script.onload = () => resolve(true);
        script.onerror = () => {
            qrScript = null;
            script.remove();
            resolve(false);
        };
        document.head.append(script);
    });
    ready.share = async () => {
        if (dots) return;
        saveQr.disabled = true;
        qrBox.removeAttribute('hidden');
        saveQr.hidden = false;
        if (!await loadQr()) {
            // Resta il link: il QR si riprova alla prossima apertura.
            qrBox.setAttribute('hidden', '');
            saveQr.hidden = true;
            return;
        }
        const qr = window.qrcode(0, 'M');
        qr.addData(share.dataset.url);
        qr.make();
        const n = qr.getModuleCount();
        dots = { n, at: [] };
        for (let y = 0; y < n; y += 1) for (let x = 0; x < n; x += 1) if (qr.isDark(y, x)) dots.at.push([x, y]);
        const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute('d', dots.at.map(([x, y]) => `M${x} ${y}h1v1h-1z`).join(''));
        path.setAttribute('shape-rendering', 'crispEdges');
        qrBox.setAttribute('viewBox', `0 0 ${n} ${n}`);
        qrBox.replaceChildren(path);
        saveQr.disabled = false;
    };

    saveQr.addEventListener('click', () => {
        if (!dots) return;
        const unit = Math.ceil(1000 / (dots.n + 8));
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = unit * (dots.n + 8);
        const pen = canvas.getContext('2d');
        pen.fillStyle = '#ffffff';
        pen.fillRect(0, 0, canvas.width, canvas.height);
        pen.fillStyle = '#111113';
        dots.at.forEach(([x, y]) => pen.fillRect((x + 4) * unit, (y + 4) * unit, unit, unit));
        canvas.toBlob((blob) => {
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = share.dataset.file;
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 1000);
        }, 'image/png');
    });

    // «Invia» apre il menu di condivisione del telefono: dove non c'e' non si mostra.
    if (navigator.share) {
        send.hidden = false;
        send.addEventListener('click', () => {
            navigator.share({ title: share.dataset.title, url: share.dataset.url }).catch(() => { /* chiuso senza scegliere */ });
        });
    }

    // ── Cerca ──
    const search = viewOf('search');
    const query = search.querySelector('input');
    const clear = search.querySelector('[data-pm-clear]');
    const found = search.querySelector('.pm-found');
    const note = search.querySelector('.pm-note-center');
    let typing;
    let request = null;
    let picked = -1;

    const pick = (at) => {
        const list = [...found.children];
        picked = list.length ? (at + list.length) % list.length : -1;
        list.forEach((item, i) => item.setAttribute('aria-selected', String(i === picked)));
        if (picked < 0) query.removeAttribute('aria-activedescendant');
        else {
            query.setAttribute('aria-activedescendant', list[picked].id);
            list[picked].scrollIntoView({ block: 'nearest' });
        }
    };

    const person = (user, i) => {
        // I nomi li scelgono gli utenti: nella pagina entrano solo come testo.
        const row = document.createElement('a');
        row.className = 'pm-row pm-person';
        row.id = `profileMenuFound${i}`;
        row.setAttribute('role', 'option');
        row.tabIndex = -1;
        row.href = search.dataset.people + encodeURIComponent(user.username);
        const photo = document.createElement('img');
        photo.alt = '';
        photo.onerror = () => {
            photo.onerror = null;
            photo.src = '/img/abdul.jpg';
        };
        photo.src = user.pfp;
        const text = document.createElement('span');
        const name = document.createElement('b');
        const own = document.createElement('bdi');
        own.textContent = (user.display_name || '').trim() || user.username;
        name.append(own);
        if (user.is_premium) {
            const gem = document.createElement('img');
            gem.src = '/img/premium.svg';
            gem.alt = 'Premium';
            name.append(gem);
        }
        const handle = document.createElement('small');
        handle.textContent = `@${user.username}${{ owner: ' · Owner', admin: ' · Admin' }[user.ruolo] || ''}`;
        text.append(name, handle);
        row.append(photo, text);
        return row;
    };

    const tell = (text, retry = false) => {
        found.replaceChildren();
        query.setAttribute('aria-expanded', 'false');
        pick(-1);
        note.textContent = text;
        if (!retry) return;
        const again = document.createElement('button');
        again.type = 'button';
        again.className = 'pm-btn';
        again.textContent = search.dataset.retry;
        again.addEventListener('click', () => {
            query.focus({ preventScroll: true });
            look();
        });
        note.append(again);
    };

    const look = async () => {
        const text = query.value.trim();
        request?.abort();
        const mine = request = new AbortController();
        found.classList.add('is-waiting');
        const late = setTimeout(() => mine.abort('late'), 10000);
        try {
            const answer = await fetch(`/includes/search_users.php?q=${encodeURIComponent(text)}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: mine.signal });
            if (answer.status === 429) throw new Error('busy');
            const people = answer.ok ? await answer.json() : null;
            if (request !== mine) return;
            if (!Array.isArray(people)) throw new Error('answer');
            if (!people.length) {
                tell(search.dataset.none);
                return;
            }
            note.replaceChildren();
            found.replaceChildren(...people.map(person));
            query.setAttribute('aria-expanded', 'true');
            pick(0);
        } catch (error) {
            // Superata da una ricerca nuova: ci pensa quella.
            if (request !== mine) return;
            if (error.message === 'busy') tell(search.dataset.busy);
            else tell(search.dataset.failed, true);
        } finally {
            clearTimeout(late);
            if (request === mine) found.classList.remove('is-waiting');
        }
    };

    query.addEventListener('input', () => {
        clearTimeout(typing);
        clear.hidden = !query.value;
        if (query.value.trim().length >= 2) {
            typing = setTimeout(look, 250);
            return;
        }
        request?.abort();
        request = null;
        found.classList.remove('is-waiting');
        tell('');
    });
    query.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            pick(picked + (event.key === 'ArrowDown' ? 1 : -1));
        } else if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            found.children[picked]?.click();
        }
    });
    clear.addEventListener('click', () => {
        query.value = '';
        query.dispatchEvent(new Event('input'));
        query.focus({ preventScroll: true });
    });

    // ── Segnala ──
    const form = viewOf('report')?.querySelector('form');
    if (form) {
        const submit = form.querySelector('[type="submit"]');
        const error = form.querySelector('.pm-error');
        const label = submit.textContent;
        form.addEventListener('change', () => { submit.disabled = !form.elements.reason.value; });
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (submit.disabled) return;
            submit.disabled = true;
            submit.textContent = form.dataset.sending;
            error.hidden = true;
            let answer = null;
            try {
                const response = await fetch('/api/report_profile.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                    body: JSON.stringify({ reported_user_id: Number(form.dataset.userId), reason: form.elements.reason.value, detail: form.elements.detail.value.trim() }),
                    signal: AbortSignal.timeout?.(20000),
                });
                answer = await response.json();
                if (response.status === 401) answer.login = true;
            } catch { /* rete assente, o risposta che non e' JSON */ }
            submit.textContent = label;
            submit.disabled = false;
            if (answer?.ok) {
                form.reset();
                submit.disabled = true;
                if (panel.open && current === 'report') show('sent');
            } else if (answer?.login) show('login');
            else {
                error.textContent = answer?.error || form.dataset.failed;
                error.hidden = false;
                error.scrollIntoView({ block: 'nearest' });
            }
        });
    }

    // ── Trascinare giu' il foglio, dalla maniglia o dalla testa di una vista ──
    let from = null;
    panel.addEventListener('pointerdown', (event) => {
        if (!phone.matches || !event.target.closest('.pm-grip, .pm-head') || event.target.closest('button')) return;
        from = { y: event.clientY, at: event.timeStamp };
        panel.setPointerCapture(event.pointerId);
        panel.classList.add('is-dragging');
    });
    panel.addEventListener('pointermove', (event) => {
        if (!from) return;
        panel.style.setProperty('--pm-drag', `${Math.max(0, event.clientY - from.y)}px`);
    });
    const release = (event) => {
        if (!from) return;
        const by = event.clientY - from.y;
        const speed = by / Math.max(1, event.timeStamp - from.at);
        from = null;
        panel.classList.remove('is-dragging');
        if (event.type === 'pointerup' && (by > 90 || (by > 24 && speed > 0.5))) close();
        else panel.style.removeProperty('--pm-drag');
    };
    panel.addEventListener('pointerup', release);
    panel.addEventListener('pointercancel', release);
})();
