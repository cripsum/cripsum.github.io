// I cartellini dei venti pacchi: uno alla volta, con pulsanti, frecce della tastiera o un colpo di dito.
import { emit } from '../bus.js';
import { story } from '../story.js';

const list = [...document.querySelectorAll('#tags .tag')], turn = document.querySelector('.turn'), box = document.querySelector('#tags');
export const tags = {
  names: list.map(li => li.dataset.parcel), index: 0,
  step(by) {
    const old = list[this.index];
    this.index = (this.index + by + list.length) % list.length;
    const now = list[this.index];
    old.classList.remove('on', 'swap'); now.classList.add('on'); void now.offsetWidth; now.classList.add('swap');
    turn.classList.add('known');
    emit('parcel', this.index);
  }
};
turn.hidden = false;
new ResizeObserver(() => turn.style.setProperty('--above', box.offsetHeight + 'px')).observe(box); // sul telefono le frecce stanno sopra al cartellino, alto quanto capita
box.setAttribute('aria-live', 'polite');
for (const b of turn.querySelectorAll('[data-step]')) b.addEventListener('click', () => tags.step(+b.dataset.step));
addEventListener('keydown', e => {
  if (story.id !== 'parcels' || e.ctrlKey || e.altKey || e.metaKey || !['ArrowLeft', 'ArrowRight'].includes(e.key)) return;
  e.preventDefault(); tags.step(e.key === 'ArrowLeft' ? -1 : 1);
});
