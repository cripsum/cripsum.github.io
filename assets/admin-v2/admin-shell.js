(() => {
    'use strict';

    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

    const IS_EN = (document.documentElement.lang || '').toLowerCase().startsWith('en');
    const PINS_KEY = 'cripsum.admin.pins.v1';
    const RECENTS_KEY = 'cripsum.admin.recents.v1';
    const DEFAULT_PINS = ['cosm-catalogo', 'messages', 'users'];

    const AREAS = [
        {
            id: 'dashboard',
            label: 'Dashboard',
            icon: 'fa-solid fa-chart-line',
            sections: ['dashboard'],
        },
        {
            id: 'utenti',
            label: IS_EN ? 'Users & Inbox' : 'Utenti & Posta',
            icon: 'fa-solid fa-users',
            sections: ['users', 'messages', 'tickets'],
        },
        {
            id: 'moderazione',
            label: IS_EN ? 'Moderation' : 'Moderazione',
            icon: 'fa-solid fa-shield-halved',
            sections: ['reports', 'appeals', 'alts', 'logs'],
        },
        {
            id: 'shopgodos',
            label: IS_EN ? 'Godos Shop' : 'Shop Godos',
            icon: 'fa-solid fa-gem',
            sections: ['cosm-catalogo', 'cosm-set', 'cosm-badge', 'cosm-vetrina', 'cosm-vendite', 'cosm-impostazioni'],
        },
        {
            id: 'gacha',
            label: 'Gacha',
            icon: 'fa-solid fa-dice',
            sections: ['characters', 'gacha-banner', 'gacha-eventi', 'gacha-categorie', 'achievements'],
        },
        {
            id: 'duelli',
            label: IS_EN ? 'Duels' : 'Duelli',
            icon: 'fa-solid fa-swords',
            fallbackIcon: 'fa-solid fa-chess-rook',
            sections: ['duel-kits', 'duel-traits', 'duel-values', 'duel-balance', 'duel-seasons', 'duel-daily', 'duel-tower', 'duel-matches'],
        },
        {
            id: 'godo',
            label: 'GODO!',
            icon: 'fa-solid fa-clone',
            sections: ['godo'],
        },
        {
            id: 'store',
            label: 'Store',
            icon: 'fa-solid fa-store',
            sections: ['shop-negozio', 'shop-merch', 'shop-gacha', 'shop-download'],
        },
        {
            id: 'community',
            label: 'Community',
            icon: 'fa-solid fa-comments',
            sections: ['cripsumpedia', 'shitposts', 'toprimasti', 'emojis', 'stickers'],
        },
        {
            id: 'sito',
            label: IS_EN ? 'Site' : 'Sito',
            icon: 'fa-solid fa-globe',
            sections: ['homeslides', 'news', 'chisiamo', 'edits', 'esports', 'apiapps', 'maintenance'],
        },
    ];

    const KEYWORDS = {
        dashboard: 'home panoramica statistiche overview coda',
        users: 'account ban warn alt ip multi account profilo ruoli saldo godos premium 2fa',
        messages: 'posta inbox regali premi email cosmetici broadcast notifiche',
        tickets: 'supporto assistenza richieste aiuto',
        reports: 'segnalazioni chat anticheat contenuti profili abusi',
        appeals: 'ricorsi sban contestazioni ban',
        alts: 'alt multi account ip condivisi ban evasion doppi account rilevamenti',
        logs: 'audit cronologia azioni admin eventi',
        'cosm-catalogo': 'cosmetici cornici frame banner colori effetti apng esclusivi nascosti shop godos',
        'cosm-set': 'bundle collezioni pacchetti cosmetici',
        'cosm-badge': 'medaglie distintivi targhette',
        'cosm-vetrina': 'rotazione settimanale featured home shop',
        'cosm-vendite': 'ordini acquisti incassi cronologia transazioni',
        'cosm-impostazioni': 'musica autoplay configurazione prezzi shop godos',
        characters: 'personaggi pull carte rarita gacha',
        'gacha-banner': 'rate up evocazioni banner lootbox',
        'gacha-eventi': 'live eventi temporanei moltiplicatore',
        'gacha-categorie': 'tag gruppi personaggi',
        achievements: 'obiettivi trofei traguardi sblocchi',
        'duel-kits': 'abilita mosse passiva ultimate personaggi duelli',
        'duel-traits': 'legami sinergie bonus tratti',
        'duel-values': 'stati terreni regole costanti combattimento',
        'duel-balance': 'bilanciamento nerf buff winrate statistiche',
        'duel-seasons': 'stagioni ranked classifica',
        'duel-daily': 'sfida giornaliera daily',
        'duel-tower': 'torre piani pve',
        'duel-matches': 'partite replay cronologia scontri',
        godo: 'carte gioco tavolo stanze beta premi godos anti farm tetto missioni',
        'shop-negozio': 'articoli prodotti negozio',
        'shop-merch': 'magliette felpe merchandising',
        'shop-gacha': 'pacchetti godos shards frammenti casse',
        'shop-download': 'file scaricabili risorse',
        cripsumpedia: 'wiki articoli revisioni proposte approvazioni',
        shitposts: 'meme post immagini feed',
        toprimasti: 'classifica voti rimasti',
        emojis: 'emoji reazioni chat personalizzate',
        stickers: 'adesivi sticker chat',
        homeslides: 'carousel slider homepage benvenuto',
        news: 'novita annunci changelog aggiornamenti',
        chisiamo: 'about team membri crediti',
        edits: 'video montaggi clip',
        esports: 'ohpy team tornei roster',
        apiapps: 'oauth app integrazioni api chiavi',
        maintenance: 'manutenzione offline chiusura blocco sito',
    };

    const areaBySection = new Map();
    const areaById = new Map();
    const lastSectionByArea = new Map();
    const sectionMeta = new Map(); // section -> { id, label, icon, areaId, btn }

    AREAS.forEach((a) => {
        areaById.set(a.id, a);
        a.sections.forEach((sec) => areaBySection.set(sec, a.id));
    });

    const escapeHtml = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));

    const readJsonArray = (key, fallback) => {
        try {
            const raw = localStorage.getItem(key);
            if (!raw) return fallback.slice();
            const parsed = JSON.parse(raw);
            return Array.isArray(parsed) ? parsed : fallback.slice();
        } catch {
            return fallback.slice();
        }
    };

    const writeJsonArray = (key, arr) => {
        try { localStorage.setItem(key, JSON.stringify(arr)); } catch { /* ignore */ }
    };

    let pins = readJsonArray(PINS_KEY, DEFAULT_PINS);
    let recents = readJsonArray(RECENTS_KEY, []);
    let currentSection = 'dashboard';
    let currentArea = 'dashboard';

    /* ── Custom Dropdowns (zero native <select> popups) ─────────────────── */

    let activeMenu = null; // { wrap, select, btn, menu, searchInput, items, focusedIdx }

    const closeDropdown = (returnFocus = false) => {
        if (!activeMenu) return;
        const { wrap, btn, menu } = activeMenu;
        wrap.classList.remove('is-open');
        btn.setAttribute('aria-expanded', 'false');
        menu.classList.remove('is-open');
        const toRemove = menu;
        setTimeout(() => {
            if (toRemove.parentNode && !toRemove.classList.contains('is-open')) {
                toRemove.remove();
            }
        }, 180);
        const focusTarget = returnFocus ? btn : null;
        activeMenu = null;
        if (focusTarget && focusTarget.isConnected) focusTarget.focus();
    };

    const positionDropdown = (btn, menu) => {
        const rect = btn.getBoundingClientRect();
        const vw = window.innerWidth;
        const vh = window.innerHeight;
        const gap = 6;
        const minW = Math.max(rect.width, 168);
        const maxW = Math.min(vw - 24, Math.max(minW, 340));
        menu.style.minWidth = `${Math.round(minW)}px`;
        menu.style.maxWidth = `${Math.round(maxW)}px`;

        const spaceBelow = vh - rect.bottom - gap - 12;
        const spaceAbove = rect.top - gap - 12;
        const naturalH = Math.min(menu.scrollHeight || 280, 310);
        const openUp = spaceBelow < Math.min(naturalH, 180) && spaceAbove > spaceBelow;
        const availH = Math.max(120, Math.min(310, openUp ? spaceAbove : spaceBelow));

        menu.style.maxHeight = `${Math.round(availH)}px`;
        menu.classList.toggle('is-up', openUp);

        const menuW = Math.min(maxW, Math.max(minW, menu.offsetWidth || minW));
        let left = rect.left;
        if (left + menuW > vw - 12) left = Math.max(12, vw - 12 - menuW);
        menu.style.left = `${Math.round(left)}px`;

        if (openUp) {
            menu.style.top = 'auto';
            menu.style.bottom = `${Math.round(vh - rect.top + gap)}px`;
        } else {
            menu.style.bottom = 'auto';
            menu.style.top = `${Math.round(rect.bottom + gap)}px`;
        }
    };

    const getSelectedText = (select) => {
        if (!select.options || !select.options.length) return '—';
        const idx = select.selectedIndex >= 0 ? select.selectedIndex : 0;
        const opt = select.options[idx];
        return opt ? (opt.textContent || '').trim() : '—';
    };

    const syncSelectUi = (select) => {
        const wrap = select._admDdWrap;
        if (!wrap) return;
        const btn = wrap._admDdBtn;
        const label = wrap._admDdLabel;
        if (label) label.textContent = getSelectedText(select);
        if (btn) {
            btn.disabled = !!select.disabled;
            btn.title = getSelectedText(select);
            wrap.classList.toggle('is-disabled', !!select.disabled);
        }
    };

    const openDropdown = (wrap, select, btn) => {
        if (select.disabled) return;
        if (activeMenu && activeMenu.select === select) {
            closeDropdown(true);
            return;
        }
        closeDropdown(false);

        const menu = document.createElement('div');
        menu.className = 'adm-dd-menu';
        menu.setAttribute('role', 'listbox');
        if (select.getAttribute('aria-label')) {
            menu.setAttribute('aria-label', select.getAttribute('aria-label'));
        }

        const totalOpts = select.options.length;
        let searchInput = null;
        if (totalOpts >= 12) {
            const searchWrap = document.createElement('div');
            searchWrap.className = 'adm-dd-search';
            searchWrap.innerHTML = `<i class="fa-solid fa-magnifying-glass"></i><input type="text" placeholder="${IS_EN ? 'Filter…' : 'Filtra…'}" autocomplete="off">`;
            searchInput = searchWrap.querySelector('input');
            menu.appendChild(searchWrap);
        }

        const list = document.createElement('div');
        list.className = 'adm-dd-list';
        menu.appendChild(list);

        const renderOptions = (filterText = '') => {
            const q = filterText.trim().toLowerCase();
            list.innerHTML = '';
            const items = [];

            const addOption = (opt, container) => {
                const txt = (opt.textContent || '').trim();
                if (q && !txt.toLowerCase().includes(q)) return false;
                const item = document.createElement('button');
                item.type = 'button';
                item.className = 'adm-dd-opt';
                item.setAttribute('role', 'option');
                item.dataset.value = opt.value;
                const isSel = opt.selected;
                if (isSel) {
                    item.classList.add('is-selected');
                    item.setAttribute('aria-selected', 'true');
                }
                if (opt.disabled) {
                    item.disabled = true;
                    item.classList.add('is-disabled');
                }
                item.innerHTML = `<span class="adm-dd-opt-txt">${escapeHtml(txt)}</span><i class="fa-solid fa-check adm-dd-check" aria-hidden="true"></i>`;
                item.addEventListener('click', (ev) => {
                    ev.preventDefault();
                    ev.stopPropagation();
                    if (opt.disabled) return;
                    const changed = select.value !== opt.value || !opt.selected;
                    opt.selected = true;
                    select.value = opt.value;
                    syncSelectUi(select);
                    closeDropdown(true);
                    if (changed) {
                        select.dispatchEvent(new Event('input', { bubbles: true }));
                        select.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                });
                container.appendChild(item);
                if (!opt.disabled) items.push(item);
                return true;
            };

            Array.from(select.children).forEach((child) => {
                if (child.tagName === 'OPTGROUP') {
                    const grp = document.createElement('div');
                    grp.className = 'adm-dd-group';
                    const head = document.createElement('div');
                    head.className = 'adm-dd-group-label';
                    head.textContent = child.label || '';
                    grp.appendChild(head);
                    let any = false;
                    Array.from(child.children).forEach((o) => {
                        if (o.tagName === 'OPTION' && addOption(o, grp)) any = true;
                    });
                    if (any) list.appendChild(grp);
                } else if (child.tagName === 'OPTION') {
                    addOption(child, list);
                }
            });

            if (!items.length) {
                const empty = document.createElement('div');
                empty.className = 'adm-dd-empty';
                empty.textContent = IS_EN ? 'No matching options' : 'Nessuna opzione';
                list.appendChild(empty);
            }
            if (activeMenu) {
                activeMenu.items = items;
                activeMenu.focusedIdx = Math.max(0, items.findIndex((i) => i.classList.contains('is-selected')));
                highlightDdItem(activeMenu.focusedIdx, false);
            }
        };

        const highlightDdItem = (idx, scroll = true) => {
            if (!activeMenu || !activeMenu.items.length) return;
            const len = activeMenu.items.length;
            const next = ((idx % len) + len) % len;
            activeMenu.focusedIdx = next;
            activeMenu.items.forEach((it, i) => it.classList.toggle('is-focus', i === next));
            if (scroll) activeMenu.items[next]?.scrollIntoView({ block: 'nearest' });
        };

        document.body.appendChild(menu);
        wrap.classList.add('is-open');
        btn.setAttribute('aria-expanded', 'true');

        activeMenu = { wrap, select, btn, menu, searchInput, items: [], focusedIdx: 0, highlightDdItem };
        renderOptions('');
        positionDropdown(btn, menu);

        requestAnimationFrame(() => {
            menu.classList.add('is-open');
            const selEl = list.querySelector('.adm-dd-opt.is-selected');
            if (selEl) selEl.scrollIntoView({ block: 'nearest' });
            if (searchInput) searchInput.focus({ preventScroll: true });
        });

        if (searchInput) {
            searchInput.addEventListener('input', () => {
                renderOptions(searchInput.value);
                positionDropdown(btn, menu);
            });
            searchInput.addEventListener('keydown', (ev) => {
                if (ev.key === 'ArrowDown') { ev.preventDefault(); highlightDdItem(activeMenu.focusedIdx + 1); }
                else if (ev.key === 'ArrowUp') { ev.preventDefault(); highlightDdItem(activeMenu.focusedIdx - 1); }
                else if (ev.key === 'Enter') {
                    ev.preventDefault();
                    activeMenu.items[activeMenu.focusedIdx]?.click();
                } else if (ev.key === 'Escape') {
                    ev.preventDefault();
                    closeDropdown(true);
                }
            });
        }
    };

    const enhanceOneSelect = (select) => {
        if (!select || select.tagName !== 'SELECT') return;
        if (select.dataset.admDd === '1') {
            syncSelectUi(select);
            return;
        }
        if (select.multiple || Number(select.size) > 1 || select.hasAttribute('data-native-select')) return;
        if (select.closest('.sg-dd, .adm-dd')) return;

        select.dataset.admDd = '1';

        const wrap = document.createElement('div');
        wrap.className = 'adm-dd';
        const inInlineBar = Boolean(select.closest(
            '.admin-toolbar-actions, .pages-admin-filters, .char-admin-filters, .cadm-bar, .cadm-bar-end, .shop-admin-bar, .dz-bar-top, .dz-actions, .dz-vhead, .dz-rule, .cpa-bar, td'
        ));
        const inFormField = Boolean(select.closest('.admin-field, .dz-f, .cpa-field, .admin-form-grid'));
        const inFlexFill = Boolean(select.closest('.cadm-emblem-pick, .admin-input-group'));
        if (inFlexFill) {
            wrap.classList.add('adm-dd--fill');
        } else if (inFormField && !inInlineBar) {
            wrap.classList.add('adm-dd--block');
        } else {
            wrap.classList.add('adm-dd--inline');
        }
        if (select.closest('td')) {
            wrap.classList.add('adm-dd--compact');
        }
        if (select.classList.contains('admin-input')) {
            wrap.classList.add('adm-dd--input');
        }
        // Preserve compact inline styles if explicitly set on select
        if (select.style.maxWidth) wrap.style.maxWidth = select.style.maxWidth;
        if (select.style.minWidth) wrap.style.minWidth = select.style.minWidth;

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'adm-dd-btn';
        btn.setAttribute('aria-haspopup', 'listbox');
        btn.setAttribute('aria-expanded', 'false');
        if (select.getAttribute('aria-label')) {
            btn.setAttribute('aria-label', select.getAttribute('aria-label'));
        }
        btn.innerHTML = `<span class="adm-dd-label"></span><i class="fa-solid fa-chevron-down adm-dd-chev" aria-hidden="true"></i>`;

        const parent = select.parentNode;
        if (!parent) return;
        parent.insertBefore(wrap, select);
        wrap.appendChild(select);
        wrap.appendChild(btn);

        select.classList.add('adm-dd-native');
        select.tabIndex = -1;
        select.setAttribute('aria-hidden', 'true');

        wrap._admDdBtn = btn;
        wrap._admDdLabel = btn.querySelector('.adm-dd-label');
        select._admDdWrap = wrap;

        syncSelectUi(select);

        btn.addEventListener('click', (ev) => {
            ev.preventDefault();
            ev.stopPropagation();
            openDropdown(wrap, select, btn);
        });

        btn.addEventListener('keydown', (ev) => {
            if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp' || ev.key === 'Enter' || ev.key === ' ') {
                ev.preventDefault();
                if (!activeMenu || activeMenu.select !== select) {
                    openDropdown(wrap, select, btn);
                } else if (ev.key === 'ArrowDown') {
                    activeMenu.highlightDdItem(activeMenu.focusedIdx + 1);
                } else if (ev.key === 'ArrowUp') {
                    activeMenu.highlightDdItem(activeMenu.focusedIdx - 1);
                } else if (ev.key === 'Enter' || ev.key === ' ') {
                    activeMenu.items[activeMenu.focusedIdx]?.click();
                }
            } else if (ev.key === 'Escape' && activeMenu && activeMenu.select === select) {
                ev.preventDefault();
                closeDropdown(true);
            }
        });

        select.addEventListener('change', () => syncSelectUi(select));
        select.addEventListener('input', () => syncSelectUi(select));

        // Watch dynamic <option> changes & disabled toggles
        const optObs = new MutationObserver(() => syncSelectUi(select));
        optObs.observe(select, {
            childList: true,
            subtree: true,
            characterData: true,
            attributes: true,
            attributeFilter: ['disabled', 'selected'],
        });

        // Support form reset
        const form = select.form;
        if (form && !form.dataset.admDdResetBound) {
            form.dataset.admDdResetBound = '1';
            form.addEventListener('reset', () => {
                requestAnimationFrame(() => {
                    $$('select[data-adm-dd="1"]', form).forEach(syncSelectUi);
                });
            });
        }
    };

    const enhanceSelects = (root = document) => {
        if (!root) return;
        if (root.tagName === 'SELECT') {
            enhanceOneSelect(root);
            return;
        }
        $$('select', root).forEach(enhanceOneSelect);
    };

    // Global click/key/scroll listeners for open dropdown
    document.addEventListener('click', (ev) => {
        if (!activeMenu) return;
        if (activeMenu.menu.contains(ev.target) || activeMenu.wrap.contains(ev.target)) return;
        closeDropdown(false);
    }, true);

    document.addEventListener('keydown', (ev) => {
        if (!activeMenu) return;
        if (activeMenu.searchInput && document.activeElement === activeMenu.searchInput) return;
        if (ev.key === 'Escape') {
            ev.preventDefault();
            closeDropdown(true);
        } else if (ev.key === 'ArrowDown') {
            ev.preventDefault();
            activeMenu.highlightDdItem(activeMenu.focusedIdx + 1);
        } else if (ev.key === 'ArrowUp') {
            ev.preventDefault();
            activeMenu.highlightDdItem(activeMenu.focusedIdx - 1);
        } else if (ev.key === 'Enter') {
            ev.preventDefault();
            activeMenu.items[activeMenu.focusedIdx]?.click();
        } else if (ev.key === 'Tab') {
            closeDropdown(false);
        }
    });

    window.addEventListener('resize', () => {
        if (activeMenu) positionDropdown(activeMenu.btn, activeMenu.menu);
    });

    window.addEventListener('scroll', (ev) => {
        if (!activeMenu) return;
        if (activeMenu.menu.contains(ev.target)) return;
        positionDropdown(activeMenu.btn, activeMenu.menu);
    }, true);

    // Click on <label for="selectId"> opens our custom button
    document.addEventListener('click', (ev) => {
        const lbl = ev.target.closest('label[for]');
        if (!lbl) return;
        const target = document.getElementById(lbl.getAttribute('for'));
        if (target && target.tagName === 'SELECT' && target._admDdWrap) {
            ev.preventDefault();
            const btn = target._admDdWrap._admDdBtn;
            btn?.focus();
            openDropdown(target._admDdWrap, target, btn);
        }
    });

    /* ── Shell Navigation (9 areas + sliding sub-tabs + pins + Ctrl+K) ──── */

    let sidebarEl = null;
    let navEl = null;
    let areasNavEl = null;
    let areasPillEl = null;
    let pinsBlockEl = null;
    let pinsListEl = null;
    let tabsOuterEl = null;
    let tabsGliderEl = null;
    let breadcrumbEl = null;
    let titleEl = null;
    let pinBtnEl = null;

    const getAreaFor = (section) => areaBySection.get(section) || 'sito';

    const updateAreaPill = (instant = false) => {
        if (!areasNavEl || !areasPillEl) return;
        const activeBtn = $('.admin-area-btn.is-active', areasNavEl);
        if (!activeBtn) {
            areasPillEl.style.opacity = '0';
            return;
        }
        if (instant) areasPillEl.style.transition = 'none';
        areasPillEl.style.opacity = '1';
        areasPillEl.style.transform = `translate3d(0, ${activeBtn.offsetTop}px, 0)`;
        areasPillEl.style.height = `${activeBtn.offsetHeight}px`;
        if (instant) {
            areasPillEl.getBoundingClientRect();
            areasPillEl.style.transition = '';
        }
    };

    const updateTabsGlider = (instant = false) => {
        if (!tabsOuterEl || !tabsGliderEl || tabsOuterEl.hidden) return;
        const activeGroup = $('.admin-tabgroup.is-active', navEl);
        const activeBtn = activeGroup ? $('button.is-active', activeGroup) : null;
        if (!activeBtn) {
            tabsGliderEl.style.opacity = '0';
            return;
        }
        if (instant) tabsGliderEl.style.transition = 'none';
        tabsGliderEl.style.opacity = '1';
        tabsGliderEl.style.transform = `translate3d(${activeBtn.offsetLeft}px, 0, 0)`;
        tabsGliderEl.style.width = `${activeBtn.offsetWidth}px`;
        if (instant) {
            tabsGliderEl.getBoundingClientRect();
            tabsGliderEl.style.transition = '';
        }
        // Keep active tab visible on narrow screens
        if (activeBtn.scrollIntoView) {
            activeBtn.scrollIntoView({ behavior: instant ? 'auto' : 'smooth', block: 'nearest', inline: 'nearest' });
        }
    };

    const syncAreaIndicators = () => {
        if (!areasNavEl || !navEl) return;
        AREAS.forEach((area) => {
            const areaBtn = $(`[data-area-btn="${area.id}"]`, areasNavEl);
            if (!areaBtn) return;
            const group = $(`[data-area-tabs="${area.id}"]`, navEl);
            const badgeSlot = $('.admin-area-ind', areaBtn);
            if (!group || !badgeSlot) return;

            let totalCount = 0;
            let hasLive = false;
            let hasAlert = false;

            $$('button[data-section]', group).forEach((btn) => {
                if (btn.classList.contains('has-alert')) hasAlert = true;
                const live = $('[data-nav-live]', btn);
                if (live && !live.hidden) hasLive = true;
                $$('.cmod-navcount:not([data-nav-live])', btn).forEach((em) => {
                    if (em.hidden) return;
                    const n = parseInt(String(em.textContent || '').replace(/\D+/g, ''), 10);
                    if (Number.isFinite(n) && n > 0) totalCount += n;
                });
            });

            if (totalCount > 0) {
                badgeSlot.innerHTML = `<em class="admin-area-count">${totalCount > 99 ? '99+' : totalCount}</em>`;
            } else if (hasLive) {
                badgeSlot.innerHTML = `<em class="admin-area-dot admin-area-dot--live" title="${IS_EN ? 'Live event active' : 'Evento live attivo'}"></em>`;
            } else if (hasAlert) {
                badgeSlot.innerHTML = `<em class="admin-area-dot admin-area-dot--warn" title="${IS_EN ? 'Maintenance active' : 'Manutenzione attiva'}"></em>`;
            } else {
                badgeSlot.innerHTML = '';
            }
        });
    };

    const renderPins = () => {
        if (!pinsBlockEl || !pinsListEl) return;
        pins = pins.filter((id) => sectionMeta.has(id));
        if (!pins.length) {
            pinsBlockEl.hidden = true;
            pinsListEl.innerHTML = '';
            return;
        }
        pinsBlockEl.hidden = false;
        pinsListEl.innerHTML = pins.map((id) => {
            const m = sectionMeta.get(id);
            const active = id === currentSection ? ' is-active' : '';
            return `
                <button type="button" class="admin-pin-item${active}" data-pin-jump="${escapeHtml(id)}" title="${escapeHtml(m.label)}">
                    <i class="${escapeHtml(m.icon)}"></i>
                    <span>${escapeHtml(m.label)}</span>
                </button>`;
        }).join('');
        $$('[data-pin-jump]', pinsListEl).forEach((b) => {
            b.addEventListener('click', () => navigate(b.dataset.pinJump));
        });
        requestAnimationFrame(() => updateAreaPill(true));
    };

    const togglePin = (section) => {
        if (!sectionMeta.has(section)) return;
        const idx = pins.indexOf(section);
        const added = idx === -1;
        if (added) {
            pins.unshift(section);
            if (pins.length > 6) pins = pins.slice(0, 6);
        } else {
            pins.splice(idx, 1);
        }
        writeJsonArray(PINS_KEY, pins);
        renderPins();
        syncPinButton(true);
        if (window.CripsumAdmin?.showToast) {
            const label = sectionMeta.get(section)?.label || section;
            window.CripsumAdmin.showToast(
                added
                    ? (IS_EN ? `Pinned “${label}”` : `«${label}» fissato nei rapidi`)
                    : (IS_EN ? `Unpinned “${label}”` : `«${label}» rimosso dai fissati`)
            );
        }
    };

    const syncPinButton = (animate = false) => {
        if (!pinBtnEl) return;
        const isPinned = pins.includes(currentSection);
        const isDash = currentSection === 'dashboard';
        pinBtnEl.hidden = isDash;
        pinBtnEl.classList.toggle('is-pinned', isPinned);
        pinBtnEl.setAttribute('aria-pressed', isPinned ? 'true' : 'false');
        pinBtnEl.title = isPinned
            ? (IS_EN ? 'Remove from pinned' : 'Rimuovi dai fissati')
            : (IS_EN ? 'Pin shortcut' : 'Fissa nella barra laterale');
        pinBtnEl.innerHTML = `<i class="${isPinned ? 'fa-solid' : 'fa-regular'} fa-star"></i><span>${isPinned ? (IS_EN ? 'Pinned' : 'Fissato') : (IS_EN ? 'Pin' : 'Fissa')}</span>`;
        if (animate) {
            pinBtnEl.classList.remove('is-pop');
            void pinBtnEl.offsetWidth;
            pinBtnEl.classList.add('is-pop');
        }
    };

    const recordRecent = (section) => {
        if (!section || section === 'dashboard' || !sectionMeta.has(section)) return;
        recents = [section, ...recents.filter((s) => s !== section)].slice(0, 5);
        writeJsonArray(RECENTS_KEY, recents);
    };

    const syncActive = (section, instant = false) => {
        if (!sectionMeta.has(section)) section = 'dashboard';
        currentSection = section;
        const meta = sectionMeta.get(section);
        const areaId = meta ? meta.areaId : getAreaFor(section);
        const areaChanged = areaId !== currentArea;
        currentArea = areaId;
        lastSectionByArea.set(areaId, section);
        recordRecent(section);

        // Update sidebar areas
        if (areasNavEl) {
            $$('.admin-area-btn', areasNavEl).forEach((b) => {
                b.classList.toggle('is-active', b.dataset.areaBtn === areaId);
            });
            updateAreaPill(instant);
        }

        // Update pins active highlight
        if (pinsListEl) {
            $$('[data-pin-jump]', pinsListEl).forEach((b) => {
                b.classList.toggle('is-active', b.dataset.pinJump === section);
            });
        }

        // Update sub-tabs visibility & glider
        if (tabsOuterEl && navEl) {
            const activeGroup = $(`[data-area-tabs="${areaId}"]`, navEl);
            const tabCount = activeGroup ? $$('button[data-section]', activeGroup).length : 0;
            $$('.admin-tabgroup', navEl).forEach((g) => {
                g.classList.toggle('is-active', g === activeGroup);
            });
            tabsOuterEl.hidden = tabCount <= 1;
            if (!tabsOuterEl.hidden) {
                requestAnimationFrame(() => updateTabsGlider(instant || areaChanged));
            }
        }

        // Update header breadcrumb + title + pin button
        const areaObj = areaById.get(areaId);
        if (breadcrumbEl) {
            if (areaId === 'dashboard') {
                breadcrumbEl.hidden = true;
            } else {
                breadcrumbEl.hidden = false;
                breadcrumbEl.innerHTML = `<span>${escapeHtml(areaObj?.label || areaId)}</span><i class="fa-solid fa-chevron-right"></i><span>${escapeHtml(meta?.label || section)}</span>`;
            }
        }
        if (titleEl) {
            titleEl.textContent = meta?.label || 'Dashboard';
        }
        syncPinButton(false);

        // Sync URL hash without scrolling
        const targetHash = section === 'dashboard' ? '' : `#${section}`;
        if (window.location.hash !== targetHash) {
            try {
                history.replaceState(null, '', targetHash || window.location.pathname + window.location.search);
            } catch { /* ignore */ }
        }
    };

    const navigate = (section) => {
        if (window.CripsumAdmin?.switchSection) {
            window.CripsumAdmin.switchSection(section);
        } else {
            const btn = $(`[data-admin-nav] [data-section="${section}"]`);
            btn?.click();
        }
    };

    /* ── Command Palette (Ctrl+K) ───────────────────────────────────────── */

    let palBg = null;
    let palInput = null;
    let palList = null;
    let palItems = [];
    let palIdx = 0;

    const closePalette = () => {
        if (!palBg || !palBg.classList.contains('is-open')) return;
        palBg.classList.remove('is-open');
        setTimeout(() => {
            if (palBg && !palBg.classList.contains('is-open')) palBg.hidden = true;
        }, 180);
    };

    const highlightPal = (idx) => {
        if (!palItems.length) return;
        const len = palItems.length;
        palIdx = ((idx % len) + len) % len;
        palItems.forEach((it, i) => it.classList.toggle('is-focus', i === palIdx));
        palItems[palIdx]?.scrollIntoView({ block: 'nearest' });
    };

    const renderPalette = (rawQuery = '') => {
        if (!palList) return;
        const q = rawQuery.trim().toLowerCase();
        palList.innerHTML = '';
        palItems = [];

        const addGroup = (heading, entries) => {
            if (!entries.length) return;
            const lbl = document.createElement('div');
            lbl.className = 'admin-pal-group';
            lbl.textContent = heading;
            palList.appendChild(lbl);

            entries.forEach((entry) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'admin-pal-item';
                btn.innerHTML = `
                    <span class="admin-pal-ico"><i class="${escapeHtml(entry.icon)}"></i></span>
                    <span class="admin-pal-txt">
                        <strong>${escapeHtml(entry.title)}</strong>
                        ${entry.sub ? `<small>${escapeHtml(entry.sub)}</small>` : ''}
                    </span>
                    <span class="admin-pal-right">${entry.right || ''}</span>`;
                btn.addEventListener('click', () => {
                    closePalette();
                    entry.run();
                });
                btn.addEventListener('mouseenter', () => {
                    const i = palItems.indexOf(btn);
                    if (i >= 0) highlightPal(i);
                });
                palList.appendChild(btn);
                palItems.push(btn);
            });
        };

        const toEntry = (id) => {
            const m = sectionMeta.get(id);
            if (!m) return null;
            const area = areaById.get(m.areaId);
            return {
                icon: m.icon,
                title: m.label,
                sub: area ? area.label : '',
                right: pins.includes(id) ? '<i class="fa-solid fa-star admin-pal-star"></i>' : '<kbd>↵</kbd>',
                run: () => navigate(id),
            };
        };

        if (!q) {
            addGroup(IS_EN ? 'Pinned' : 'Fissati', pins.map(toEntry).filter(Boolean));
            const recentOnly = recents.filter((id) => !pins.includes(id)).slice(0, 4);
            addGroup(IS_EN ? 'Recent' : 'Recenti', recentOnly.map(toEntry).filter(Boolean));
            addGroup(IS_EN ? 'Areas' : 'Aree principali', AREAS.map((a) => ({
                icon: a.icon,
                title: a.label,
                sub: `${a.sections.length} ${a.sections.length === 1 ? (IS_EN ? 'section' : 'sezione') : (IS_EN ? 'sections' : 'sezioni')}`,
                right: '<kbd>↵</kbd>',
                run: () => navigate(lastSectionByArea.get(a.id) || a.sections[0]),
            })));
        } else {
            const scored = [];
            sectionMeta.forEach((m) => {
                const area = areaById.get(m.areaId);
                const hayLabel = m.label.toLowerCase();
                const hayArea = (area?.label || '').toLowerCase();
                const hayKw = (KEYWORDS[m.id] || '').toLowerCase();
                let score = 0;
                if (hayLabel.startsWith(q)) score = 100;
                else if (hayLabel.includes(q)) score = 80;
                else if (hayArea.includes(q)) score = 55;
                else if (hayKw.includes(q)) score = 40;
                else if (m.id.toLowerCase().includes(q)) score = 35;
                if (score > 0) scored.push({ score, entry: toEntry(m.id) });
            });
            scored.sort((a, b) => b.score - a.score);
            addGroup(IS_EN ? 'Sections' : 'Sezioni', scored.slice(0, 12).map((s) => s.entry));

            addGroup(IS_EN ? 'Quick search' : 'Ricerca rapida', [{
                icon: 'fa-solid fa-user-magnifying-glass',
                title: IS_EN ? `Search user “${rawQuery.trim()}”` : `Cerca utente «${rawQuery.trim()}»`,
                sub: IS_EN ? 'Jump to Users and filter by username, email or #ID' : 'Apri Utenti filtrando per username, email o #ID',
                right: '<kbd>↵</kbd>',
                run: () => {
                    if (window.CripsumAdmin?.setQuery) {
                        window.CripsumAdmin.setQuery(rawQuery.trim());
                    }
                    navigate('users');
                },
            }]);
        }

        palIdx = 0;
        if (palItems.length) highlightPal(0);
    };

    const openPalette = () => {
        if (!palBg) {
            palBg = document.createElement('div');
            palBg.className = 'admin-pal-bg';
            palBg.hidden = true;
            palBg.innerHTML = `
                <div class="admin-pal-box" role="dialog" aria-modal="true" aria-label="${IS_EN ? 'Quick navigation' : 'Ricerca rapida pannello'}">
                    <div class="admin-pal-head">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input type="text" id="adminPalInput" placeholder="${IS_EN ? 'Jump to a section or search a user…' : 'Vai a una sezione o cerca un utente…'}" autocomplete="off" spellcheck="false">
                        <kbd>Esc</kbd>
                    </div>
                    <div class="admin-pal-list" id="adminPalList"></div>
                    <div class="admin-pal-foot">
                        <span><kbd>↑</kbd><kbd>↓</kbd> ${IS_EN ? 'Navigate' : 'Sposta'}</span>
                        <span><kbd>↵</kbd> ${IS_EN ? 'Open' : 'Apri'}</span>
                        <span><kbd>Esc</kbd> ${IS_EN ? 'Close' : 'Chiudi'}</span>
                    </div>
                </div>`;
            document.body.appendChild(palBg);
            palInput = $('#adminPalInput', palBg);
            palList = $('#adminPalList', palBg);

            palBg.addEventListener('click', (ev) => {
                if (ev.target === palBg) closePalette();
            });
            palInput.addEventListener('input', () => renderPalette(palInput.value));
            palInput.addEventListener('keydown', (ev) => {
                if (ev.key === 'ArrowDown') { ev.preventDefault(); highlightPal(palIdx + 1); }
                else if (ev.key === 'ArrowUp') { ev.preventDefault(); highlightPal(palIdx - 1); }
                else if (ev.key === 'Enter') {
                    ev.preventDefault();
                    palItems[palIdx]?.click();
                } else if (ev.key === 'Escape') {
                    ev.preventDefault();
                    closePalette();
                }
            });
        }
        closeDropdown(false);
        palBg.hidden = false;
        palInput.value = '';
        renderPalette('');
        requestAnimationFrame(() => {
            palBg.classList.add('is-open');
            palInput.focus();
        });
    };

    document.addEventListener('keydown', (ev) => {
        if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'k') {
            ev.preventDefault();
            if (palBg && palBg.classList.contains('is-open')) closePalette();
            else openPalette();
        }
    });

    /* ── Build & Mount Shell ────────────────────────────────────────────── */

    const buildShell = () => {
        sidebarEl = $('#adminSidebar');
        navEl = $('[data-admin-nav]');
        const mainEl = $('.admin-main');
        const headerEl = $('.admin-header');
        if (!sidebarEl || !navEl || !mainEl || !headerEl) return;

        // 1. Catalog every existing section button from [data-admin-nav]
        const buttonsBySection = new Map();
        $$('button[data-section]', navEl).forEach((btn) => {
            const id = btn.dataset.section;
            const label = ($('span', btn)?.textContent || btn.textContent || id).trim();
            const icon = $('i', btn)?.className || 'fa-solid fa-circle';
            const areaId = getAreaFor(id);
            sectionMeta.set(id, { id, label, icon, areaId, btn });
            buttonsBySection.set(id, btn);
        });

        // 2. Build horizontal sub-tab container right below .admin-header
        tabsOuterEl = document.createElement('div');
        tabsOuterEl.className = 'admin-tabs-outer';
        tabsOuterEl.hidden = true;

        // Remove old group labels inside navEl and wrap buttons by area
        $$('.admin-nav-label', navEl).forEach((lbl) => lbl.remove());
        navEl.classList.add('admin-tabs-nav');

        tabsGliderEl = document.createElement('span');
        tabsGliderEl.className = 'admin-tabs-glider';
        tabsGliderEl.setAttribute('aria-hidden', 'true');
        navEl.prepend(tabsGliderEl);

        const placed = new Set();
        AREAS.forEach((area) => {
            const group = document.createElement('div');
            group.className = 'admin-tabgroup';
            group.dataset.areaTabs = area.id;
            area.sections.forEach((sec) => {
                const btn = buttonsBySection.get(sec);
                if (btn) {
                    group.appendChild(btn);
                    placed.add(sec);
                }
            });
            navEl.appendChild(group);
        });

        // Safety fallback: any unmapped section goes into 'sito'
        const sitoGroup = $('[data-area-tabs="sito"]', navEl);
        buttonsBySection.forEach((btn, sec) => {
            if (!placed.has(sec) && sitoGroup) {
                sitoGroup.appendChild(btn);
            }
        });

        tabsOuterEl.appendChild(navEl);
        headerEl.insertAdjacentElement('afterend', tabsOuterEl);

        // 3. Upgrade .admin-header title with breadcrumb + pin button
        const titleWrap = $('.admin-header-title', headerEl);
        const oldH1 = $('h1', titleWrap || headerEl);
        if (titleWrap && oldH1) {
            const headingStack = document.createElement('div');
            headingStack.className = 'admin-heading-stack';

            breadcrumbEl = document.createElement('div');
            breadcrumbEl.className = 'admin-breadcrumb';
            breadcrumbEl.hidden = true;

            const titleRow = document.createElement('div');
            titleRow.className = 'admin-title-row';

            titleEl = oldH1;
            titleEl.id = 'adminActiveTitle';
            titleEl.textContent = 'Dashboard';

            pinBtnEl = document.createElement('button');
            pinBtnEl.type = 'button';
            pinBtnEl.id = 'adminPinBtn';
            pinBtnEl.className = 'admin-pin-btn';
            pinBtnEl.hidden = true;
            pinBtnEl.addEventListener('click', () => togglePin(currentSection));

            titleRow.appendChild(titleEl);
            titleRow.appendChild(pinBtnEl);
            headingStack.appendChild(breadcrumbEl);
            headingStack.appendChild(titleRow);
            titleWrap.appendChild(headingStack);
        }

        // 4. Populate new clean sidebar (Command trigger + Fissati + 9 Areas)
        const brandCard = $('.admin-brand-card', sidebarEl);
        const sideBody = document.createElement('div');
        sideBody.className = 'admin-side-body';

        const palTrigger = document.createElement('button');
        palTrigger.type = 'button';
        palTrigger.className = 'admin-pal-trigger';
        palTrigger.innerHTML = `<i class="fa-solid fa-magnifying-glass"></i><span>${IS_EN ? 'Search everywhere…' : 'Cerca ovunque…'}</span><kbd>Ctrl K</kbd>`;
        palTrigger.addEventListener('click', openPalette);
        sideBody.appendChild(palTrigger);

        pinsBlockEl = document.createElement('div');
        pinsBlockEl.className = 'admin-pins-block';
        pinsBlockEl.innerHTML = `<div class="admin-side-cap"><i class="fa-solid fa-star"></i><span>${IS_EN ? 'Pinned' : 'Fissati'}</span></div><div class="admin-pins-list" id="adminPinsList"></div>`;
        pinsListEl = $('#adminPinsList', pinsBlockEl);
        sideBody.appendChild(pinsBlockEl);

        const areasWrap = document.createElement('div');
        areasWrap.className = 'admin-areas-block';
        areasWrap.innerHTML = `<div class="admin-side-cap"><span>${IS_EN ? 'Areas' : 'Aree'}</span></div>`;

        areasNavEl = document.createElement('nav');
        areasNavEl.className = 'admin-areas';
        areasNavEl.id = 'adminAreaNav';
        areasNavEl.setAttribute('aria-label', IS_EN ? 'Admin areas' : 'Aree del pannello');

        areasPillEl = document.createElement('span');
        areasPillEl.className = 'admin-areas-pill';
        areasPillEl.setAttribute('aria-hidden', 'true');
        areasNavEl.appendChild(areasPillEl);

        AREAS.forEach((area) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'admin-area-btn';
            btn.dataset.areaBtn = area.id;
            const iconCls = area.fallbackIcon && area.id === 'duelli' ? area.fallbackIcon : area.icon;
            btn.innerHTML = `<i class="${iconCls}"></i><span class="admin-area-label">${escapeHtml(area.label)}</span><span class="admin-area-ind"></span>`;
            btn.addEventListener('click', () => {
                const target = lastSectionByArea.get(area.id) || area.sections[0];
                navigate(target);
            });
            areasNavEl.appendChild(btn);
        });

        areasWrap.appendChild(areasNavEl);
        sideBody.appendChild(areasWrap);

        if (brandCard) {
            brandCard.insertAdjacentElement('afterend', sideBody);
        } else {
            sidebarEl.prepend(sideBody);
        }

        // 5. Watch sub-tab badge/dot/alert changes and mirror to area buttons
        const navObs = new MutationObserver(() => {
            syncAreaIndicators();
            if (!tabsOuterEl.hidden) requestAnimationFrame(() => updateTabsGlider(true));
        });
        navObs.observe(navEl, {
            subtree: true,
            childList: true,
            characterData: true,
            attributes: true,
            attributeFilter: ['hidden', 'class'],
        });

        // 6. Keep gliders crisp on resize
        const ro = new ResizeObserver(() => {
            updateAreaPill(true);
            updateTabsGlider(true);
        });
        ro.observe(areasNavEl);
        ro.observe(tabsOuterEl);

        // 7. Listen to section switches and hashchange
        document.addEventListener('admin:section', (ev) => {
            const sec = ev.detail?.section;
            if (sec) syncActive(sec, false);
            requestAnimationFrame(() => $$('select[data-adm-dd="1"]', mainEl).forEach(syncSelectUi));
        });

        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(() => {
                updateAreaPill(true);
                updateTabsGlider(true);
            }).catch(() => {});
        }

        window.addEventListener('hashchange', () => {
            const sec = (window.location.hash || '').replace(/^#/, '').trim() || 'dashboard';
            if (sec !== currentSection && sectionMeta.has(sec)) {
                navigate(sec);
            }
        });

        // 8. Initial state sync
        renderPins();
        syncAreaIndicators();
        const initSec = window.CripsumAdmin?.getSection?.() || 'dashboard';
        syncActive(initSec, true);

        // 9. Enhance all existing and future <select> elements into custom Cripsum dropdowns
        enhanceSelects(mainEl);
        const modalEl = $('#adminModal');
        if (modalEl) enhanceSelects(modalEl);

        let pendingEnhance = false;
        const queueEnhance = () => {
            if (pendingEnhance) return;
            pendingEnhance = true;
            requestAnimationFrame(() => {
                pendingEnhance = false;
                enhanceSelects(mainEl);
                if (modalEl) enhanceSelects(modalEl);
            });
        };

        const domObs = new MutationObserver((muts) => {
            for (let i = 0; i < muts.length; i++) {
                if (muts[i].addedNodes && muts[i].addedNodes.length) {
                    queueEnhance();
                    break;
                }
            }
        });
        domObs.observe(mainEl, { childList: true, subtree: true });
        if (modalEl) {
            domObs.observe(modalEl, { childList: true, subtree: true });
            modalEl.addEventListener('hidden.bs.modal', () => closeDropdown(false));
            modalEl.addEventListener('shown.bs.modal', () => {
                enhanceSelects(modalEl);
                $$('select[data-adm-dd="1"]', modalEl).forEach(syncSelectUi);
            });
        }

        if (window.CripsumAdmin) {
            window.CripsumAdmin.enhanceSelects = enhanceSelects;
            window.CripsumAdmin.openCommandPalette = openPalette;
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', buildShell);
    } else {
        buildShell();
    }
})();
