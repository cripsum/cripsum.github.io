// Il racconto: a che punto siamo, quali testi si vedono, dove sta la saracinesca. Non sa niente del 3D, quindi funziona anche con le sole foto.
import { shutter } from './ui/shutter.js';

const html = document.documentElement, clamp = (x, a = 0, b = 1) => Math.min(b, Math.max(a, x));
const canvas = document.querySelector('#canvas'), backdrop = document.querySelector('.backdrop'), watch = document.querySelector('#watch'), install = document.querySelector('#install');
// da dove a dove si vede il testo di ogni sezione, e dove porta un link verso di lei
const SHOWN = { yard: [-9, 0.6], load: [0.08, 0.84], drive: [-0.02, 1], parcels: [0.13, 0.95], trouble: [0.05, 0.8], friends: [0.02, 0.8], get: [0.24, 9] };
const AIM = { yard: 0, load: 0.3, drive: 0.1, parcels: 0.3, trouble: 0.3, friends: 0.3, get: 0.8 };
const SIGNS = [[-0.04, 0.24], [0.2, 0.5], [0.46, 0.74], [0.7, 1]];

export const sections = [...document.querySelectorAll('.scene')].map(el => ({ id: el.dataset.scene, el, panel: el.querySelector('.panel'), top: 0, len: 1, begin: 0 }));
export const story = { s: 0, vh: 1, id: 'yard', p: 0, u: 0, moving: false, speed: 0, jumped: true, covered: false, still: false, bare: true };
const posts = [...document.querySelectorAll('.post')].filter(p => !p.parentElement.closest('.post'));
let draw = null, before = 0, idle = 0, last = '', live = false;

export function measure() {
  story.vh = canvas.clientHeight || innerHeight;
  let begin = 0;
  for (const s of sections) {
    const box = s.el.getBoundingClientRect();
    s.top = box.top + scrollY; s.len = Math.max(0.05, (box.height - story.vh) / story.vh);
    s.begin = begin; begin += s.len;
  }
  const w = watch.getBoundingClientRect();
  story.watchTop = w.top + scrollY; story.watchEnd = w.bottom + scrollY; story.end = install.getBoundingClientRect().top + scrollY;
}
export const lengths = () => Object.fromEntries(sections.map(s => [s.id, { begin: s.begin, len: s.len }]));

function locate(s) {
  let at = sections[0];
  for (const x of sections) if (s >= x.top) at = x;
  const p = (s - at.top) / (at.len * story.vh);
  story.id = at.id; story.p = clamp(p); story.u = at.begin + story.p * at.len;
  story.past = at.id === 'friends' && p >= 1; // davanti ai video
}

function photo() {
  const el = sections.find(x => x.id === story.id).el, tall = innerWidth < innerHeight, url = (tall && el.dataset.photoTall) || el.dataset.photo;
  if (!url || last === url) return;
  last = url; backdrop.style.backgroundImage = `url("${url}")`;
}

function step(now) {
  requestAnimationFrame(step);
  if (document.hidden) { before = 0; return; }
  const dt = before ? Math.min(0.1, (now - before) / 1000) : 0.016, goal = clamp(scrollY, 0, Infinity);
  before = now;
  const far = Math.abs(goal - story.s) > story.vh * 2.4;
  story.jumped = far || !live; live = true;
  const next = far || story.jumped ? goal : story.s + (goal - story.s) * (1 - Math.exp(-dt / 0.13)), was = story.s;
  story.s = Math.abs(goal - next) < 0.3 ? goal : next;
  story.speed = story.jumped ? 0 : (story.s - was) / story.vh / dt; // schermi al secondo
  idle = Math.abs(story.speed) > 0.012 ? 0 : idle + dt;
  story.moving = idle < 0.16;
  locate(story.s);

  const { id, p, vh, s } = story;
  for (const x of sections) {
    const on = x.id === id && p >= SHOWN[id][0] && p <= SHOWN[id][1] && !story.past;
    if (on !== x.on) { x.on = on; x.el.classList.toggle('on', on); }
  }
  if (id === 'parcels') sections[3].el.classList.toggle('last', p > 0.62);
  if (id === 'drive' || posts.moved) {
    posts.moved = id === 'drive';
    posts.forEach((post, i) => { const [a, b] = SIGNS[i], t = clamp((p - a) / (b - a), 0, 1) * 2 - 1; post.style.transform = `translateX(${(id === 'drive' ? -Math.sign(t) * Math.abs(t) ** 3.4 * 118 : 118).toFixed(2)}vw)`; });
  }
  // la saracinesca: giù dopo gli amici, ferma dietro ai video, su con la consegna
  let up = 1, name = 1;
  if (id === 'friends') { up = 1 - clamp((p - 0.82) / 0.17); up = up * up * (3 - 2 * up); name = clamp((story.watchTop - s) / vh * 2 - 1); }
  if (id === 'get') { const k = clamp(p / 0.26); up = k * k * (3 - 2 * k); }
  shutter.set(up, name);
  story.covered = s > story.end + 4 || (up <= 0 && shutter.opened);

  if (draw) draw(now / 1000, dt); else photo();
}

/** La scena 3D si attacca qui; con null si torna alle foto. */
export function drawWith(fn) { draw = fn; }
export const showPhoto = photo;

export function begin() {
  measure();
  story.s = scrollY;
  addEventListener('resize', measure);
  document.fonts?.ready.then(measure);
  new ResizeObserver(measure).observe(document.querySelector('main'));
  requestAnimationFrame(step);
}

/** Va a una sezione e ne mostra il punto giusto, non l'inizio ancora vuoto. */
export function go(id, ready = () => true, focus = true) {
  const s = sections.find(x => x.id === id), el = s?.el ?? document.getElementById(id);
  if (!el) return false;
  const move = () => {
    measure();
    scrollTo({ top: s ? s.top + s.len * story.vh * AIM[id] : el.getBoundingClientRect().top + scrollY - 40, behavior: 'instant' });
    const title = el.querySelector('h1, h2');
    if (focus && title) { title.tabIndex = -1; title.focus({ preventScroll: true }); }
  };
  const away = s ? Math.abs(s.top - scrollY) : 1e9;
  if (s && away > story.vh * 2) shutter.blink(move, ready); else move();
  return true;
}
