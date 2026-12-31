// La saracinesca: HTML e CSS. Copre il caricamento, poi segue lo scorrimento attorno ai video.
const html = document.documentElement, box = document.querySelector('.shutter'), slats = box.querySelector('.slats'), percent = box.querySelector('[data-percent]'), logo = box.querySelector('img');
let opened = false, last = -1, shown = 0, moving = null;

export const shutter = {
  get opened() { return opened; },
  percent(part) { shown = Math.max(shown, Math.min(100, Math.floor(part * 100))); percent.textContent = shown + '%'; },
  /** La prima volta si alza da sola, con un rimbalzo in cima. Se nel frattempo si è arrivati ai video resta giù. */
  open(up = 1) {
    if (opened) return;
    opened = window.deliveritReady = true;
    percent.classList.add('done');
    if (up >= 1 && slats.animate) {
      box.classList.add('seen');
      moving = slats.animate([{ transform: 'translateY(0)', easing: 'cubic-bezier(.6,0,.5,1)' }, { transform: 'translateY(-103%)', offset: 0.7, easing: 'ease-out' }, { transform: 'translateY(-95.5%)', offset: 0.84, easing: 'ease-in' }, { transform: 'translateY(-102%)' }], 950);
      moving.finished.catch(() => {}).then(() => { moving = null; if (last >= 1 || last < 0) box.classList.remove('seen'); });
    }
    html.classList.remove('shut');
    this.set(up);
  },
  /** 0 = giù, 1 = su. */
  set(up, name = 1) {
    if (!opened || up === last) { if (opened) logo.style.opacity = name; return; }
    last = up;
    box.style.setProperty('--up', up);
    logo.style.opacity = name;
    if (up < 1) { slats.classList.add('middle'); box.classList.add('seen'); }
    else if (!moving) box.classList.remove('seen');
  },
  /** Scende, fa cambiare posto alla pagina mentre copre tutto, aspetta che la scena sia pronta e si rialza. */
  async blink(go, ready) {
    if (!opened || last < 1 || moving || !slats.animate) return go();
    const run = (from, to, ms, easing) => { moving = slats.animate([{ transform: `translateY(${from}%)` }, { transform: `translateY(${to}%)` }], { duration: ms, easing, fill: 'forwards' }); return moving.finished.catch(() => {}); };
    slats.classList.add('middle'); logo.style.opacity = 1; box.classList.add('seen');
    await run(-102, 0, 330, 'cubic-bezier(.5,0,.9,.6)');
    go();
    const limit = performance.now() + 4000;
    do await new Promise(r => setTimeout(r, 60)); while (!ready() && performance.now() < limit);
    const down = moving;
    if (last >= 1) await run(0, -102, 520, 'cubic-bezier(.5,0,.3,1)');
    down.cancel(); moving?.cancel(); moving = null;
    if (last >= 1) box.classList.remove('seen');
  }
};
