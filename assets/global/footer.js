(() => {
    'use strict';

    if (window.__cripsumFooterClassicLoaded) return;
    window.__cripsumFooterClassicLoaded = true;

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[data-footer-back-top]').forEach((button) => {
            button.addEventListener('click', () => {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });
        });

        document.querySelector('[data-footer-joke]')?.addEventListener('click', () => {
            if (typeof window.unlockAchievement === 'function') window.unlockAchievement(10);
        });
    });
})();
