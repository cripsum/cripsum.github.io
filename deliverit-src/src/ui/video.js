import { emit } from '../bus.js';

const calm = matchMedia('(prefers-reduced-motion: reduce)').matches, thrift = navigator.connection?.saveData;
const small = matchMedia('(max-width: 760px)').matches;

const trailer = document.querySelector('#trailer'), play = document.querySelector('[data-play]');
play.hidden = false; trailer.controls = false; // i comandi arrivano con il primo «play»: prima ci sarebbero due pulsanti uno sull'altro
play.addEventListener('click', () => { trailer.controls = true; trailer.play(); trailer.focus({ preventScroll: true }); });
trailer.addEventListener('play', () => { play.hidden = true; emit('trailer', true); });
for (const end of ['pause', 'ended']) trailer.addEventListener(end, () => emit('trailer', false));
trailer.addEventListener('ended', () => { play.hidden = false; });

// le clip girano solo quando si vedono; chi ha chiesto meno movimento o meno dati le fa partire da sé
const seen = new IntersectionObserver(list => { for (const { target, isIntersecting } of list) isIntersecting ? target.play().catch(() => { target.controls = true; }) : target.pause(); }, { threshold: 0.5 });
for (const clip of document.querySelectorAll('.clips video')) {
  if (small) clip.src = clip.dataset.small;
  if (calm || thrift) continue;
  clip.controls = false;
  seen.observe(clip);
}
