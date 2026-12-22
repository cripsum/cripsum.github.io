/**
 * Editor del profilo — tutti i codici che si possono scrivere in un testo.
 *
 * Una finestra sola: a sinistra cosa si scrive, a destra cosa si vede. Un clic
 * mette l'esempio nel testo. La sintassi la legge includes/profile_markdown.php.
 */
(function () {
    'use strict';

    const PE = window.PE;
    const { t, $, escape } = PE;

    const icon = (name) => `<i class="fa-solid ${name}" aria-hidden="true"></i>`;
    const box = (done) => `<span class="pf-md-box">${done ? icon('fa-check') : ''}</span>`;

    const GROUPS = () => [
        [t('Testo', 'Text'), [
            [t('**grassetto**', '**bold**'), `<strong>${t('grassetto', 'bold')}</strong>`],
            [t('*corsivo*', '*italic*'), `<em>${t('corsivo', 'italic')}</em>`],
            [t('~~barrato~~', '~~struck~~'), `<del>${t('barrato', 'struck')}</del>`],
            [t('==evidenziato==', '==highlighted=='), `<mark>${t('evidenziato', 'highlighted')}</mark>`],
            [t('||spoiler||', '||spoiler||'), '<span class="pf-spoiler">spoiler</span>'],
            [t('[testo]{rosa}', '[text]{pink}'), `<span style="color:#ff7ad9">${t('testo', 'text')}</span>`],
            [t('[testo]{#5cc8ff grande}', '[text]{#5cc8ff big}'), `<span style="color:#5cc8ff;font-size:1.45em">${t('testo', 'text')}</span>`],
            ['`codice`', `<code>${t('codice', 'code')}</code>`],
            [t('[il mio sito](https://cripsum.com)', '[my site](https://cripsum.com)'), `<a>${t('il mio sito', 'my site')}</a>`],
            [':fa-bolt:', icon('fa-bolt')],
        ]],
        [t('Righe', 'Lines'), [
            [t('# Titolo grande', '# Large title'), `<b style="font-size:1.5em">${t('Titolo grande', 'Large title')}</b>`],
            [t('### Titolo piccolo', '### Small title'), `<b style="font-size:1.2em">${t('Titolo piccolo', 'Small title')}</b>`],
            [t('- uno\n- due', '- one\n- two'), `<ul><li>${t('uno', 'one')}</li><li>${t('due', 'two')}</li></ul>`],
            [t('1. primo\n2. secondo', '1. first\n2. second'), `<ol><li>${t('primo', 'first')}</li><li>${t('secondo', 'second')}</li></ol>`],
            [t('[x] fatto\n[ ] da fare', '[x] done\n[ ] to do'), `<ul class="pf-md-checks"><li class="is-done">${box(true)}<span>${t('fatto', 'done')}</span></li><li>${box(false)}<span>${t('da fare', 'to do')}</span></li></ul>`],
            [t('> una citazione', '> a quote'), `<blockquote>${t('una citazione', 'a quote')}</blockquote>`],
            [t('::: centro\nal centro\n:::', '::: center\ncentered\n:::'), `<div style="text-align:center">${t('al centro', 'centered')}</div>`],
            ['---', '<hr>'],
            [t('| Gioco | Ore |\n| --- | --- |\n| Silksong | 90 |', '| Game | Hours |\n| --- | --- |\n| Silksong | 90 |'), `<div class="pf-md-table"><table><tr><th>${t('Gioco', 'Game')}</th><th>${t('Ore', 'Hours')}</th></tr><tr><td>Silksong</td><td>90</td></tr></table></div>`],
        ]],
        [t('Immagini', 'Images'), [
            [t('![descrizione](https://…)', '![description](https://…)'), t('l\'immagine, larga quanto serve', 'the image, at its own width')],
            [t('![foto](https://…){larghezza=40 raggio=24}', '![photo](https://…){width=40 radius=24}'), t('larga il 40%, angoli arrotondati', '40% wide, rounded corners')],
            [t('![foto](https://…){cerchio centro}', '![photo](https://…){circle center}'), t('tonda e al centro', 'round and centered')],
            [t('![foto](https://…){larghezza=30 sinistra}', '![photo](https://…){width=30 left}'), t('a sinistra, col testo intorno', 'on the left, text flows around it')],
        ]],
    ];

    let dialog = null;
    let insert = null;

    const build = () => {
        dialog = document.createElement('dialog');
        dialog.className = 'pe-dialog be-guide';
        dialog.setAttribute('aria-labelledby', 'beGuideTitle');
        dialog.innerHTML = `
            <div class="be-guide-box">
                <header><h2 id="beGuideTitle">${escape(t('Cosa puoi scrivere', 'What you can write'))}</h2>
                    <button type="button" class="pe-icon-btn" data-close aria-label="${escape(t('Chiudi', 'Close'))}"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></header>
                <div class="be-guide-list">${GROUPS().map(([name, rows]) => `<h3>${escape(name)}</h3>${rows.map(([code, result]) => `
                    <button type="button" data-code="${escape(code)}" title="${escape(t('Metti nel testo', 'Insert'))}"><code>${escape(code)}</code><span class="pf-md">${result}</span></button>`).join('')}`).join('')}</div>
            </div>`;
        document.body.appendChild(dialog);
        dialog.addEventListener('click', (event) => {
            const row = event.target.closest('[data-code]');
            if (row) { dialog.close(); insert?.(row.dataset.code); return; }
            if (event.target === dialog || event.target.closest('[data-close]')) dialog.close();
        });
    };

    PE.markdownGuide = {
        /** `onInsert(testo)`: chi apre la guida decide dove finisce l'esempio. */
        open(onInsert) {
            if (!dialog) build();
            insert = onInsert;
            dialog.showModal();
            $('.be-guide-list', dialog).scrollTop = 0;
        },
    };
})();
