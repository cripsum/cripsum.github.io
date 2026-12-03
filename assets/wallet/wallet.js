/*
 * Storico di Godos, Shards e Frammenti.
 *
 * Un blocco [data-wallet] e' un elenco di movimenti letto da
 * /api/wallet/history.php. Due modi:
 *  - "full" (scheda Portafoglio delle impostazioni): filtri, giorni,
 *    «Carica altri»; si carica la prima volta che la scheda diventa visibile;
 *  - "compact" (negozio Shards): gli ultimi movimenti in una finestra che si
 *    apre dal saldo ([data-wallet-open]); si carica all'apertura.
 */
(function () {
    'use strict';

    var TEXT = {
        it: {
            empty: 'Nessun movimento da mostrare.',
            emptyFiltered: 'Nessun movimento con questi filtri.',
            error: 'Non sono riuscito a caricare i movimenti.',
            retry: 'Riprova',
            loading: 'Carico…',
            today: 'Oggi',
            yesterday: 'Ieri',
            balance: 'saldo',
            report: 'Segnala questo movimento',
            locale: 'it-IT'
        },
        en: {
            empty: 'No movements to show.',
            emptyFiltered: 'No movements match these filters.',
            error: 'Could not load your movements.',
            retry: 'Try again',
            loading: 'Loading…',
            today: 'Today',
            yesterday: 'Yesterday',
            balance: 'balance',
            report: 'Report this movement',
            locale: 'en-GB'
        }
    };

    var ICONS = {
        godos: { src: '/img/godos.png', it: 'Godos', en: 'Godos' },
        shards: { src: '/img/godoshards.png', it: 'Godo Shards', en: 'Godo Shards' },
        frammenti: { src: '/img/frammento.svg', it: 'Frammenti', en: 'Fragments' }
    };

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = text;
        return node;
    }

    function WalletHistory(root) {
        this.root = root;
        this.lang = root.getAttribute('data-wallet-lang') === 'en' ? 'en' : 'it';
        this.t = TEXT[this.lang];
        this.mode = root.getAttribute('data-wallet-mode') === 'compact' ? 'compact' : 'full';
        this.limit = this.mode === 'compact' ? 5 : 25;
        this.list = root.querySelector('[data-wallet-list]');
        this.more = root.querySelector('[data-wallet-more]');
        this.filters = { currency: '', direction: '' };
        this.cursor = null;
        this.loaded = false;
        this.busy = false;
        this.request = 0;
        this.lastDay = null;
        this.today = null;
        this.yesterday = null;
        // 'always': in italiano Intl non separa le migliaia sotto le 10.000
        // («2720»), mentre il PHP della pagina scrive «12.340».
        this.numberFormat = new Intl.NumberFormat(this.t.locale, { useGrouping: 'always' });
        this.bind();
    }

    WalletHistory.prototype.bind = function () {
        var self = this;

        this.root.addEventListener('click', function (event) {
            var button = event.target.closest('[data-wallet-currency], [data-wallet-direction]');
            if (!button || !self.root.contains(button)) return;

            var key = button.hasAttribute('data-wallet-currency') ? 'currency' : 'direction';
            var value = button.getAttribute(key === 'currency' ? 'data-wallet-currency' : 'data-wallet-direction') || '';
            if (self.filters[key] === value) return;

            self.filters[key] = value;
            var group = button.parentElement;
            Array.prototype.forEach.call(group.querySelectorAll('button'), function (other) {
                var active = other === button;
                other.classList.toggle('is-active', active);
                other.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            self.reload();
        });

        if (this.more) {
            this.more.addEventListener('click', function () {
                self.load(false);
            });
        }
    };

    WalletHistory.prototype.ensureLoaded = function () {
        if (!this.loaded) {
            this.loaded = true;
            this.load(true);
        }
    };

    WalletHistory.prototype.reload = function () {
        this.loaded = true;
        this.load(true);
    };

    WalletHistory.prototype.url = function (fresh) {
        var params = new URLSearchParams();
        params.set('lang', this.lang);
        params.set('limit', String(this.limit));
        if (this.filters.currency) params.set('currency', this.filters.currency);
        if (this.filters.direction) params.set('direction', this.filters.direction);
        if (!fresh && this.cursor) params.set('before', String(this.cursor));
        return '/api/wallet/history.php?' + params.toString();
    };

    WalletHistory.prototype.load = function (fresh) {
        var self = this;
        if (this.busy && !fresh) return;

        var ticket = ++this.request;
        this.busy = true;
        this.list.setAttribute('aria-busy', 'true');

        if (fresh) {
            this.cursor = null;
            this.lastDay = null;
            this.list.classList.add('is-loading');
        } else if (this.more) {
            this.more.disabled = true;
        }

        fetch(this.url(fresh), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (response) {
                return response.json().catch(function () { return {}; }).then(function (data) {
                    if (!response.ok || !data.ok) throw new Error('wallet');
                    return data;
                });
            })
            .then(function (data) {
                if (ticket !== self.request) return;
                self.today = data.today || null;
                self.yesterday = data.yesterday || null;
                if (fresh) self.list.textContent = '';
                self.render(data.items || [], fresh);
                self.cursor = data.next_cursor || null;
                if (self.more) self.more.hidden = self.mode === 'compact' || !self.cursor;
            })
            .catch(function () {
                if (ticket !== self.request) return;
                self.showError(fresh);
            })
            .then(function () {
                if (ticket !== self.request) return;
                self.busy = false;
                self.list.classList.remove('is-loading');
                self.list.setAttribute('aria-busy', 'false');
                if (self.more) self.more.disabled = false;
            });
    };

    WalletHistory.prototype.showError = function (fresh) {
        var self = this;
        if (fresh) this.list.textContent = '';
        var box = el('p', 'wallet-empty wallet-empty--error');
        box.appendChild(el('span', null, this.t.error + ' '));
        var retry = el('button', 'wallet-retry', this.t.retry);
        retry.type = 'button';
        retry.addEventListener('click', function () {
            box.remove();
            self.load(fresh);
        });
        box.appendChild(retry);
        this.list.appendChild(box);
    };

    WalletHistory.prototype.render = function (items, fresh) {
        if (fresh && !items.length) {
            var filtered = this.filters.currency || this.filters.direction;
            this.list.appendChild(el('p', 'wallet-empty', filtered ? this.t.emptyFiltered : this.t.empty));
            return;
        }

        var group = this.list.lastElementChild && this.list.lastElementChild.classList.contains('wallet-day')
            ? this.list.lastElementChild.querySelector('.wallet-day__rows')
            : null;

        for (var i = 0; i < items.length; i++) {
            var item = items[i];
            if (item.day !== this.lastDay || !group) {
                this.lastDay = item.day;
                var day = el('section', 'wallet-day');
                day.appendChild(el('h3', 'wallet-day__title', this.dayLabel(item.day)));
                group = el('div', 'wallet-day__rows');
                day.appendChild(group);
                this.list.appendChild(day);
            }
            group.appendChild(this.row(item));
        }
    };

    WalletHistory.prototype.dayLabel = function (day) {
        if (day === this.today) return this.t.today;
        if (day === this.yesterday) return this.t.yesterday;
        var date = new Date(day + 'T12:00:00');
        if (isNaN(date.getTime())) return day;
        var options = { day: 'numeric', month: 'long' };
        if (this.today && day.slice(0, 4) !== this.today.slice(0, 4)) options.year = 'numeric';
        return date.toLocaleDateString(this.t.locale, options);
    };

    WalletHistory.prototype.format = function (value) {
        return this.numberFormat.format(Math.abs(value));
    };

    WalletHistory.prototype.row = function (item) {
        var currency = ICONS[item.currency] || ICONS.godos;
        var incoming = item.delta > 0;
        var row = el('div', 'wallet-row');

        var icon = el('span', 'wallet-row__icon');
        icon.setAttribute('aria-hidden', 'true');
        icon.appendChild(el('i', item.icon || 'fa-solid fa-coins'));
        row.appendChild(icon);

        var body = el('div', 'wallet-row__body');
        var title = el(item.link ? 'a' : 'strong', 'wallet-row__label', item.label);
        if (item.link) title.href = item.link;
        body.appendChild(title);
        if (item.detail) body.appendChild(el('span', 'wallet-row__detail', item.detail));

        var meta = el('span', 'wallet-row__meta');
        var metaText = item.time;
        if (item.balance_after !== null && item.balance_after !== undefined) {
            metaText += ' · ' + this.t.balance + ' ' + this.numberFormat.format(item.balance_after);
        }
        meta.textContent = metaText;
        body.appendChild(meta);
        row.appendChild(body);

        var amount = el('span', 'wallet-row__amount ' + (incoming ? 'is-in' : 'is-out'));
        amount.appendChild(document.createTextNode((incoming ? '+' : '−') + this.format(item.delta)));
        var coin = el('img');
        coin.src = currency.src;
        coin.alt = currency[this.lang];
        coin.width = 16;
        coin.height = 16;
        amount.appendChild(coin);
        row.appendChild(amount);

        if (this.mode === 'full') {
            var report = el('a', 'wallet-row__report');
            report.href = '/' + this.lang + '/supporto?movimento=' + encodeURIComponent(item.id);
            report.title = this.t.report;
            report.setAttribute('aria-label', this.t.report);
            report.appendChild(el('i', 'fa-regular fa-flag'));
            row.appendChild(report);
        }

        return row;
    };

    /* ── Scheda delle impostazioni: si carica quando diventa visibile ── */

    function watchTab(history) {
        var tab = history.root.closest('.settings-tab-content');
        if (!tab) {
            history.ensureLoaded();
            return;
        }
        if (tab.classList.contains('active')) {
            history.ensureLoaded();
            return;
        }
        var observer = new MutationObserver(function () {
            if (tab.classList.contains('active')) {
                observer.disconnect();
                history.ensureLoaded();
            }
        });
        observer.observe(tab, { attributes: true, attributeFilter: ['class'] });
    }

    /* ── Finestra del negozio ───────────────────────────────────────── */

    function bindDialog(history) {
        var modal = history.root.closest('[data-wallet-modal]');
        if (!modal) return;
        var lastTrigger = null;
        var panel = modal.querySelector('[role="dialog"]');

        function open(trigger) {
            lastTrigger = trigger || document.activeElement;
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('shop-modal-open');
            history.reload();
            if (panel) {
                window.requestAnimationFrame(function () {
                    try { panel.focus({ preventScroll: true }); } catch (error) { panel.focus(); }
                });
            }
        }

        function close() {
            if (!modal.classList.contains('is-open')) return;
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
            if (!document.querySelector('.shop-action-modal.is-open')) {
                document.body.classList.remove('shop-modal-open');
            }
            if (lastTrigger && typeof lastTrigger.focus === 'function') {
                try { lastTrigger.focus({ preventScroll: true }); } catch (error) { lastTrigger.focus(); }
            }
        }

        document.addEventListener('click', function (event) {
            var opener = event.target.closest('[data-wallet-open]');
            if (opener) {
                event.preventDefault();
                open(opener);
                return;
            }
            if (event.target.closest('[data-wallet-close]') && modal.contains(event.target)) {
                event.preventDefault();
                close();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && modal.classList.contains('is-open')) close();
        });
    }

    function init() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-wallet]'), function (root) {
            var history = new WalletHistory(root);
            if (history.mode === 'compact') {
                bindDialog(history);
            } else {
                watchTab(history);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
