import './ui/signs.js';
import './ui/menu.js';
import './ui/share.js';
import './ui/download.js';
import './ui/video.js';
import { shutter } from './ui/shutter.js';
import { begin, go, sections } from './story.js';

// La parte in 3D si scarica solo se serve: chi vede la pagina ferma non prende nemmeno three.js.
if (document.documentElement.classList.contains('stage')) {
  begin();
  let ready = () => true;
  import('./stage.js').then(m => { ready = m.ready; return m.start(); }).catch(error => {
    console.warn('Il 3D non parte, restano le foto.', error);
    shutter.open();
  });

  // i link dentro alla pagina portano al punto giusto della scena
  addEventListener('click', e => {
    const a = e.target.closest?.('a[href^="#"]');
    if (!a || e.ctrlKey || e.metaKey || e.shiftKey || !go(a.hash.slice(1), () => ready(a.hash.slice(1)))) return;
    e.preventDefault();
    history.replaceState(null, '', a.hash === '#yard' ? location.pathname + location.search : a.hash);
  });
  if (location.hash.length > 1 && !history.state?.deliverit) requestAnimationFrame(() => go(location.hash.slice(1), undefined, false));
  history.replaceState({ deliverit: true }, '');
  // con la tastiera si arriva anche ai pulsanti delle scene non ancora in vista
  document.querySelector('main').addEventListener('focusin', e => {
    const s = sections.find(x => x.el.contains(e.target));
    if (s && !s.on && !e.target.matches('h1, h2')) go(s.id, undefined, false);
  });
}
