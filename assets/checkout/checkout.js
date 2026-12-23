/*
 * Checkout Premium (includes/checkout_next.php). Per chi e', come si paga, la
 * spunta di legge; la scheda a sinistra segue la scelta. Con la carta il
 * modulo va al server, che apre Stripe; PayPal si scarica solo se lo si
 * sceglie. Dopo il pagamento si torna qui, sulla schermata di conferma.
 */
(() => {
    'use strict';

    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
    const data = JSON.parse($('#ck-data').textContent);
    const T = data.text;
    const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const put = (text, ...values) => values.reduce((out, value, index) => out.replace(`%${index + 1}$s`, () => value).replace('%s', () => value), text);
    const number = new Intl.NumberFormat(data.lang === 'en' ? 'en-US' : 'it-IT', { useGrouping: 'always' });
    const card = $('[data-ck-card]');

    const pop = (delay = 0) => {
        if (still) return;
        $('.ck-gem', card).animate([
            { opacity: 0, transform: 'scale(0.2) rotate(-70deg)' },
            { opacity: 1, transform: 'scale(1.25) rotate(8deg)', offset: 0.6 },
            { opacity: 1, transform: 'none' },
        ], { duration: 700, delay, easing: 'cubic-bezier(.2, .8, .2, 1)', fill: 'backwards' });
    };
    const count = (delay = 0) => {
        const el = $('[data-ck-count]', card);
        if (still) return;
        const end = Number(el.dataset.ckCount);
        const from = performance.now() + delay;
        const step = (now) => {
            const k = Math.max(0, Math.min(1, (now - from) / 1200));
            el.textContent = `+${number.format(Math.round(end * (1 - (1 - k) ** 4)))}`;
            if (k < 1) requestAnimationFrame(step);
        };
        requestAnimationFrame(step);
    };

    // ── Dopo il pagamento ─────────────────────────────────────────────
    const done = $('[data-ck-done]');
    if (done) {
        const cheer = () => { pop(350); count(450); };
        if (!data.wait) { cheer(); return; }
        // Il Premium pagato con la carta lo attiva Stripe: arriva da solo, in genere subito.
        const from = Date.now();
        const ask = async () => {
            let active = false;
            try {
                const answer = await (await fetch(data.wait, { headers: { Accept: 'application/json' }, cache: 'no-store' })).json();
                active = answer.active === true;
            } catch (_) { /* si riprova al giro dopo */ }
            if (active) {
                done.classList.replace('is-waiting', 'is-active');
                cheer();
                return;
            }
            const gone = Date.now() - from;
            if (gone > 45000) {
                $('[data-ck-wait]').textContent = T.slow;
                $('[data-ck-help]').hidden = false;
            }
            if (gone < 600000) setTimeout(ask, gone > 45000 ? 15000 : 2500);
        };
        setTimeout(ask, 1200);
        return;
    }

    const form = $('[data-ck-form]');
    const types = $$('[name="purchase_type"]', form);
    const methods = $$('[name="payment_method"]', form);
    const gift = $('[data-ck-gift]', form);
    const input = $('[data-ck-input]', form);
    const state = $('[data-ck-state]', form);
    const mark = $('.ck-name__mark', form);
    const giftee = $('[data-ck-giftee]', form);
    const anyone = giftee.textContent;
    const friends = $$('[data-ck-friend]', form);
    const waiver = $('[data-ck-waiver]', form);
    const waiverCheck = $('input', waiver);
    const waiverState = $('[data-ck-waiver-state]', form);
    const pay = $('[data-ck-pay]', form);
    const payText = $('span', pay);
    const note = $('[data-ck-note]', form);
    const paypalBox = $('[data-ck-paypal]', form);
    const paypalFail = $('[data-ck-paypal-fail]', form);

    const isGift = () => types.find((radio) => radio.checked).value === 'gift';
    const method = () => methods.find((radio) => radio.checked).value;

    // ── La scheda gira e mostra chi riceve ────────────────────────────
    let shown = '';
    let flip = 0;
    const paint = (who) => {
        $$('[data-ck-pic]', card).forEach((img) => { if (who) img.src = who.avatar; });
        card.classList.toggle('is-blank', !who);
        $('[data-ck-name]', card).textContent = who ? who.name : T.who;
        $('[data-ck-user]', card).textContent = who ? who.username : '…';
        card.classList.toggle('is-gift', isGift());
    };
    const show = async (who) => {
        const key = `${isGift()}/${who ? who.username : ''}`;
        if (key === shown) return;
        const first = shown === '';
        shown = key;
        const mine = ++flip;
        if (first || still) { paint(who); if (first) { pop(700); count(500); } return; }
        const side = isGift() ? 1 : -1;
        card.getAnimations().forEach((move) => move.cancel());
        await card.animate([{ transform: 'rotateY(0)' }, { transform: `rotateY(${90 * side}deg)` }], { duration: 210, easing: 'cubic-bezier(.5, 0, 1, .6)', fill: 'forwards' }).finished.catch(() => {});
        if (mine !== flip) return;
        // La foto nuova si aspetta un attimo, girata di taglio non si vede.
        if (who) {
            const photo = new Image();
            photo.src = who.avatar;
            await Promise.race([photo.decode().catch(() => {}), new Promise((ok) => { setTimeout(ok, 700); })]);
            if (mine !== flip) return;
        }
        paint(who);
        card.getAnimations().forEach((move) => move.cancel());
        card.animate([{ transform: `rotateY(${-90 * side}deg)` }, { transform: 'rotateY(0)' }], { duration: 520, easing: 'cubic-bezier(.1, .7, .2, 1)' });
        if (who) pop(220);
    };

    // ── Chi riceve il regalo ──────────────────────────────────────────
    let person = null;
    let checking = null;
    let timer = 0;
    let asked = 0;
    const say = (kind, text) => {
        gift.dataset.state = kind;
        state.textContent = text;
        input.classList.toggle('is-invalid', kind === 'bad');
        input.setAttribute('aria-invalid', kind === 'bad' ? 'true' : 'false');
        mark.innerHTML = kind === 'ok' ? '<i class="fa-solid fa-check"></i>' : kind === 'bad' ? '<i class="fa-solid fa-xmark"></i>' : '';
    };
    // Vale anche il nome con la chiocciola o l'indirizzo della pagina incollato.
    const typed = () => decodeURIComponent(input.value.trim().replace(/[?#].*$/, '').replace(/\/+$/, '').replace(/^.*\//, '').replace(/^@/, '').replace(/%(?![0-9a-f]{2})/gi, ''));
    const refresh = () => {
        const giving = isGift();
        // Il campo spento non parte col modulo: chi torna su «Per me» compra per se'.
        input.disabled = !giving;
        gift.classList.toggle('is-open', giving);
        gift.inert = !giving;
        giftee.textContent = giving && person ? `@${person.username}` : anyone;
        friends.forEach((btn) => btn.setAttribute('aria-pressed', giving && person && btn.dataset.ckFriend === person.username ? 'true' : 'false'));
        payText.textContent = !giving ? put(T.pay, data.price) : person ? put(T.give, person.username, data.price) : put(T.giveNone, data.price);
        show(giving ? person : data.me);
    };
    const check = async () => {
        const mine = ++asked;
        const name = typed();
        person = null;
        if (!name) { say('', ''); refresh(); return; }
        say('wait', T.checking);
        try {
            const answer = await (await fetch(`/api/check_recipient.php?username=${encodeURIComponent(name)}`, { headers: { Accept: 'application/json' } })).json();
            if (mine !== asked) return;
            if (!answer.ok) say('bad', T.offline);
            else if (answer.is_self) say('bad', data.owned ? put(T.already, data.me.username) : T.self);
            else if (answer.banned) say('bad', T.banned);
            else if (!answer.exists) say('bad', T.none);
            else if (answer.is_premium) say('bad', put(T.already, answer.username));
            else {
                person = { username: answer.username, name: answer.name || answer.username, avatar: answer.avatar };
                say('ok', put(T.ready, answer.username));
            }
        } catch (_) {
            if (mine === asked) say('bad', T.offline);
        }
        if (mine === asked) refresh();
    };
    const lookUp = (delay) => {
        clearTimeout(timer);
        checking = new Promise((ok) => { timer = setTimeout(() => check().then(ok), delay); });
        return checking;
    };
    input.addEventListener('input', () => {
        person = null;
        asked += 1;
        say(typed() ? 'wait' : '', '');
        lookUp(400);
    });
    friends.forEach((btn) => btn.addEventListener('click', () => {
        input.value = btn.dataset.ckFriend;
        lookUp(0);
    }));
    types.forEach((radio) => radio.addEventListener('change', () => {
        refresh();
        if (isGift() && !person && !friends.length) input.focus({ preventScroll: true });
    }));

    // ── Cosa manca, detto accanto a dove manca ────────────────────────
    const shake = (el) => {
        el.scrollIntoView({ behavior: still ? 'auto' : 'smooth', block: 'center' });
        if (!still) el.animate([0, -7, 6, -4, 2, 0].map((x) => ({ transform: `translateX(${x}px)` })), { duration: 420, easing: 'ease-out' });
    };
    const flagWaiver = (on) => {
        waiver.classList.toggle('is-missing', on);
        waiverState.textContent = on ? T.waiver : '';
        waiverCheck.setAttribute('aria-invalid', on ? 'true' : 'false');
    };
    waiverCheck.addEventListener('change', () => flagWaiver(false));

    /** Vero se si puo' pagare; altrimenti segna il primo punto da sistemare. */
    const complete = () => {
        if (isGift() && !person) {
            if (gift.dataset.state !== 'bad') say('bad', T.needName);
            shake(gift);
            input.focus({ preventScroll: true });
            return false;
        }
        if (!waiverCheck.checked) {
            flagWaiver(true);
            shake(waiver);
            waiverCheck.focus({ preventScroll: true });
            return false;
        }
        return true;
    };
    const tell = (text) => {
        note.classList.add('nx-note--danger');
        $('span', note).textContent = text;
        note.hidden = false;
        note.scrollIntoView({ behavior: still ? 'auto' : 'smooth', block: 'center' });
    };

    // ── Carta ─────────────────────────────────────────────────────────
    let leaving = false;
    const busy = (on) => {
        leaving = on;
        pay.classList.toggle('is-busy', on);
        pay.setAttribute('aria-disabled', on ? 'true' : 'false');
        if (on) payText.textContent = T.opening;
        else refresh();
    };
    form.addEventListener('submit', async (event) => {
        if (leaving || method() !== 'stripe') { event.preventDefault(); return; }
        if (isGift() && !person && typed() && gift.dataset.state === 'wait') {
            // Il nome e' ancora in controllo: si aspetta la risposta e si riprova.
            event.preventDefault();
            await checking;
            if (person) form.requestSubmit(pay);
            else complete();
            return;
        }
        if (!complete()) { event.preventDefault(); return; }
        if (isGift()) input.value = person.username;
        busy(true);
    });
    // Tornando indietro da Stripe il browser rimette la pagina com'era.
    addEventListener('pageshow', (event) => { if (event.persisted) busy(false); });

    // ── PayPal ────────────────────────────────────────────────────────
    let sdk = null;
    let drawn = false;
    const loadSdk = () => {
        if (window.paypal?.Buttons) return Promise.resolve();
        sdk ||= new Promise((ok, fail) => {
            const script = document.createElement('script');
            script.src = data.paypal;
            script.onload = () => (window.paypal?.Buttons ? ok() : fail(new Error('paypal')));
            script.onerror = () => { script.remove(); fail(new Error('paypal')); };
            document.head.append(script);
        }).catch((error) => { sdk = null; throw error; });
        return sdk;
    };
    const post = async (url, body) => {
        const answer = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': data.csrf },
            body: JSON.stringify({ ...body, is_gift: isGift(), recipient_username: isGift() && person ? person.username : '', csrf_token: data.csrf }),
        });
        return answer.json();
    };
    const drawPaypal = async () => {
        if (drawn) return;
        drawn = true;
        paypalFail.hidden = true;
        paypalBox.classList.add('is-loading');
        try {
            await loadSdk();
            await window.paypal.Buttons({
                style: { shape: 'pill', height: 48 },
                onClick: (_, actions) => (complete() ? actions.resolve() : actions.reject()),
                createOrder: async () => {
                    const order = await post('/api/create_paypal_order.php', { waiver: waiverCheck.checked });
                    if (order.ok && order.id) return order.id;
                    // Il server risponde in italiano.
                    const error = new Error(order.message || '');
                    error.told = data.lang === 'it' && order.message ? order.message : T.paypalError;
                    tell(error.told);
                    throw error;
                },
                onApprove: async ({ orderID }) => {
                    paypalBox.classList.add('is-closing');
                    let result = null;
                    try { result = await post('/api/capture_paypal_order.php', { orderID }); } catch (_) { /* sotto */ }
                    if (result?.ok) {
                        const query = new URLSearchParams({ payment: 'success' });
                        if (isGift()) query.set('gift_to', person.username);
                        location.assign(`/${data.lang}/checkout-premium?${query}`);
                        return;
                    }
                    paypalBox.classList.remove('is-closing');
                    tell(`${result && data.lang === 'it' && result.message ? result.message : T.paypalUnsure} ${put(T.order, orderID)}.`);
                },
                onError: () => { if (note.hidden) tell(T.paypalError); },
            }).render('#paypal-button-container');
        } catch (_) {
            drawn = false;
            $('span', paypalFail).textContent = T.paypalFail;
            paypalFail.hidden = false;
        }
        paypalBox.classList.remove('is-loading');
    };
    $('button', paypalFail).addEventListener('click', drawPaypal);
    const pickMethod = () => {
        const paypal = method() === 'paypal';
        pay.hidden = paypal;
        paypalBox.hidden = !paypal;
        if (paypal) drawPaypal();
    };
    methods.forEach((radio) => radio.addEventListener('change', pickMethod));

    // ── La scheda segue il mouse, di poco ─────────────────────────────
    const stage = $('[data-ck-stage]');
    if (!still && matchMedia('(hover: hover)').matches) {
        stage.addEventListener('pointermove', (event) => {
            const box = stage.getBoundingClientRect();
            stage.style.setProperty('--rx', `${((event.clientY - box.top) / box.height - 0.5) * -9}deg`);
            stage.style.setProperty('--ry', `${((event.clientX - box.left) / box.width - 0.5) * 12}deg`);
        });
        stage.addEventListener('pointerleave', () => { stage.style.setProperty('--rx', '0deg'); stage.style.setProperty('--ry', '0deg'); });
    }

    // ── Sul telefono il prezzo resta in fondo finche' l'ordine non si vede ──
    const bar = $('[data-ck-bar]');
    if ('IntersectionObserver' in window) {
        bar.hidden = false;
        new IntersectionObserver(([entry]) => {
            bar.classList.toggle('is-up', !entry.isIntersecting);
            bar.inert = entry.isIntersecting;
        }, { rootMargin: '-80px 0px -120px' }).observe(form);
        $('a', bar).addEventListener('click', (event) => {
            event.preventDefault();
            form.scrollIntoView({ behavior: still ? 'auto' : 'smooth', block: 'start' });
        });
    }

    form.classList.add('is-ready');
    pickMethod();
    refresh();
    if (isGift() && input.value) lookUp(0);
    if (data.missing) { flagWaiver(true); shake(waiver); }
})();
