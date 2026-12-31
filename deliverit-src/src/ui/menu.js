import { emit } from '../bus.js';
import { recall, remember } from '../kept.js';

const html = document.documentElement, stage = html.classList.contains('stage');

// suono: spento finché non lo si accende, poi si ricorda
const button = document.querySelector('[data-sound]');
if (stage) {
  button.hidden = false;
  const set = on => { button.setAttribute('aria-pressed', on); emit('sound', on); };
  button.addEventListener('click', () => { const on = button.getAttribute('aria-pressed') !== 'true'; remember('sound', on); set(on); });
  // il browser lascia partire i suoni solo dopo un gesto: se erano accesi si riaccendono al primo tocco
  if (recall('sound')) addEventListener('click', e => { if (!button.contains(e.target)) set(true); }, { once: true });
}

// la lingua si propone con un biglietto, senza spostare nessuno
const ticket = document.querySelector('.ticket'), mine = (navigator.languages?.[0] ?? navigator.language ?? 'en').slice(0, 2).toLowerCase();
const wanted = mine === 'it' ? 'it' : 'en';
if (ticket.dataset.for === wanted && !recall('ticket')) {
  const away = () => scrollY > innerHeight * 0.5; // più giù coprirebbe la scena
  setTimeout(() => { ticket.hidden = away(); }, 2500);
  addEventListener('scroll', () => { if (away()) ticket.hidden = true; }, { passive: true });
  ticket.addEventListener('click', () => { remember('ticket', true); ticket.hidden = true; });
}
for (const a of document.querySelectorAll('a[hreflang]')) a.addEventListener('click', () => remember('ticket', true));

// chi ha chiesto meno movimento vede la pagina ferma, ma se vuole può accendere il 3D
const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
if (!stage && calm && window.WebGL2RenderingContext && window.DecompressionStream) {
  const line = document.querySelector('.want3d');
  line.hidden = false;
  line.querySelector('button').addEventListener('click', () => { remember('want3d', true); location.reload(); });
}
