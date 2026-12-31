import { emit, on } from '../bus.js';
import { say } from './share.js';

const get = document.querySelector('#get'), before = get.querySelector('.before'), after = get.querySelector('.after'), install = document.querySelector('#install');
const phone = document.documentElement.classList.contains('phone');

// Il browser scarica da solo, subito: qui si aggiunge solo quello che succede intorno.
function started(near) {
  emit('download');
  if (near) { before.hidden = true; after.hidden = false; after.focus({ preventScroll: true }); }
  else say(after.querySelector('p').textContent, { href: '#install', text: install.querySelector('h2').textContent });
}
for (const a of document.querySelectorAll('[data-download], [data-anyway], [data-again]')) {
  if (phone && a.matches('.top *')) { a.href = '#get'; a.removeAttribute('download'); continue; }
  a.addEventListener('click', () => started(get.contains(a)));
}
// premere la scatola nella scena vale come premere il pulsante
on('box', () => get.querySelector(phone ? '[data-share]' : '.before [data-download]')?.click());
