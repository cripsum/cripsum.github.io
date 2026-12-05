(() => {
    'use strict';

    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));

    const initPasswordToggles = () => {
        $$('[data-toggle-password]').forEach((button) => {
            button.addEventListener('click', () => {
                const wrapper = button.closest('.auth-password');
                const input = wrapper?.querySelector('[data-password-input]');

                if (!input) return;

                const isPassword = input.type === 'password';
                input.type = isPassword ? 'text' : 'password';
                button.innerHTML = `<i class="fa-solid ${isPassword ? 'fa-eye-slash' : 'fa-eye'}"></i>`;
            });
        });
    };

    const initLoadingForms = () => {
        $$('[data-auth-form]').forEach((form) => {
            form.addEventListener('submit', () => {
                const button = form.querySelector('button[type="submit"]');
                if (!button) return;

                const text = button.dataset.submitText || button.textContent.trim() || 'Invio';
                button.classList.add('is-loading');
                button.innerHTML = `<i class="fa-solid fa-circle-notch fa-spin"></i><span>${text}</span>`;
            });
        });
    };

    const initReveal = () => {
        const items = $$('.auth-reveal');

        if (!('IntersectionObserver' in window)) {
            items.forEach((item) => item.classList.add('is-visible'));
            return;
        }

        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target);
            });
        }, { threshold: 0.12 });

        items.forEach((item) => observer.observe(item));
    };

    const initDropdownFallback = () => {
        const toggles = $$('[data-bs-toggle="dropdown"], .dropdown-toggle');

        toggles.forEach((toggle) => {
            if (toggle.dataset.authDropdownBound === '1') return;
            toggle.dataset.authDropdownBound = '1';

            toggle.addEventListener('click', (event) => {
                const hasBootstrap = window.bootstrap && window.bootstrap.Dropdown;
                if (hasBootstrap) return;

                event.preventDefault();
                event.stopPropagation();

                const parent = toggle.closest('.dropdown') || toggle.parentElement;
                const menu = parent?.querySelector('.dropdown-menu');

                if (!menu) return;

                $$('.dropdown-menu.show').forEach((other) => {
                    if (other !== menu) other.classList.remove('show');
                });

                menu.classList.toggle('show');
            });
        });

        document.addEventListener('click', (event) => {
            if (event.target.closest('.dropdown')) return;
            $$('.dropdown-menu.show').forEach((menu) => menu.classList.remove('show'));
        });
    };

    const initSettingsTabs = () => {
        const sidebar = $('.settings-sidebar');
        if (!sidebar) return;

        const tabButtons = $$('.settings-tab-btn', sidebar);
        const tabContents = $$('.settings-tab-content');

        const switchTab = (tabId) => {
            const targetButton = tabButtons.find(btn => btn.dataset.tab === tabId);
            const targetContent = $(`#tab-${tabId}`);

            if (!targetButton || !targetContent) return;

            tabButtons.forEach(btn => btn.classList.remove('active'));
            tabContents.forEach(content => content.classList.remove('active'));

            targetButton.classList.add('active');
            targetContent.classList.add('active');

            if (window.location.hash !== `#${tabId}`) {
                history.replaceState(null, null, `#${tabId}`);
            }
        };

        tabButtons.forEach(btn => {
            btn.addEventListener('click', () => {
                switchTab(btn.dataset.tab);
            });
        });

        // Email, password, 2FA e contenuti per adulti stanno tutti in
        // «Account e sicurezza»: i vecchi link aprono quella scheda.
        const accountPanels = { email: 'email', password: 'password', twofa: 'twofa', security: 'twofa', adult: 'adult', nsfw: 'adult' };

        const mapSettingsHash = (rawHash) => {
            if (accountPanels[rawHash]) return 'account';
            if (rawHash === 'stato-account' || rawHash === 'account-standing' || rawHash === 'standing') return 'standing';
            if (rawHash === 'portafoglio' || rawHash === 'movimenti') return 'wallet';
            return rawHash;
        };

        // Dentro «Account e sicurezza» porta al riquadro chiesto dal link.
        const scrollToPanel = (rawHash) => {
            const panel = accountPanels[rawHash] && $(`#settings-${accountPanels[rawHash]}`);
            if (panel) requestAnimationFrame(() => panel.scrollIntoView({ behavior: 'smooth', block: 'start' }));
        };

        let initialTab = 'profile';
        const hash = window.location.hash.replace('#', '');
        if (hash) {
            const mappedHash = mapSettingsHash(hash);
            const targetContent = $(`#tab-${mappedHash}`);
            if (targetContent) {
                initialTab = mappedHash;
            }
        }

        switchTab(initialTab);
        if (hash) scrollToPanel(hash);

        window.addEventListener('hashchange', () => {
            const hash = window.location.hash.replace('#', '');
            if (hash) {
                const mappedHash = mapSettingsHash(hash);
                switchTab(mappedHash);
                scrollToPanel(hash);
            }
        });
    };

    // Spunte che chiedono conferma quando vengono attivate (la dichiarazione
    // dei 18 anni per GoonLand): se l'utente annulla, la spunta torna vuota.
    const initConfirmOnCheck = () => {
        $$('input[type="checkbox"][data-confirm-on-check]').forEach((input) => {
            input.addEventListener('change', () => {
                if (input.checked && !window.confirm(input.dataset.confirmOnCheck)) {
                    input.checked = false;
                }
            });
        });
    };

    // QR della 2FA disegnato qui, con qrcode-generator caricato solo nella
    // pagina di attivazione: il segreto non passa da nessun servizio esterno.
    const initTotpQr = () => {
        $$('img[data-totp-qr]').forEach((img) => {
            if (typeof window.qrcode !== 'function') return;
            try {
                const qr = window.qrcode(0, 'M');
                qr.addData(img.dataset.totpQr);
                qr.make();
                img.src = qr.createDataURL(5, 2);
            } catch (_) {}
        });
    };

    const initDiscordDisconnect = () => {
        $$('[data-discord-disconnect-form]').forEach((form) => {
            form.addEventListener('submit', async (event) => {
                event.preventDefault();

                const confirmation = form.dataset.confirm;
                if (confirmation && !window.confirm(confirmation)) return;

                const button = form.querySelector('button[type="submit"]');
                const originalButtonHtml = button?.innerHTML;

                if (button) {
                    button.disabled = true;
                    button.classList.add('is-loading');
                    button.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i>';
                }

                try {
                    const response = await fetch(form.action, {
                        method: 'POST',
                        body: new FormData(form),
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    const data = await response.json().catch(() => ({}));

                    if (!response.ok || !data.ok) {
                        throw new Error(data.message || form.dataset.error || 'Unable to disconnect Discord.');
                    }

                    if (window.location.hash !== '#connections') {
                        history.replaceState(null, '', '#connections');
                    }
                    window.location.reload();
                } catch (error) {
                    window.alert(error.message || form.dataset.error || 'Unable to disconnect Discord.');

                    if (button) {
                        button.disabled = false;
                        button.classList.remove('is-loading');
                        button.innerHTML = originalButtonHtml;
                    }
                }
            });
        });
    };

    document.addEventListener('DOMContentLoaded', () => {
        initPasswordToggles();
        initLoadingForms();
        initReveal();
        initDropdownFallback();
        initSettingsTabs();
        initDiscordDisconnect();
        initConfirmOnCheck();
        initTotpQr();
    });
})();
