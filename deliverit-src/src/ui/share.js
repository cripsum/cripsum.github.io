import { emit } from '../bus.js';

const said = document.querySelector('.said'), html = document.documentElement;
let timer;
/** Una riga in alto, letta anche dai lettori di schermo. */
export function say(text, link) {
  said.textContent = text;
  if (link) { const a = document.createElement('a'); a.href = link.href; a.textContent = link.text; said.append(' ', a); }
  clearTimeout(timer);
  timer = setTimeout(() => { said.textContent = ''; }, link ? 9000 : 3500);
}

async function copy(text, shown) {
  try { await navigator.clipboard.writeText(text); return say(said.dataset.copied); } catch { /* dentro ad altre app spesso è vietato */ }
  const box = document.createElement('textarea');
  box.value = text; box.readOnly = true; box.style.cssText = 'position:fixed;top:0;opacity:0;font-size:16px';
  document.body.append(box); box.select(); box.setSelectionRange(0, text.length);
  let done = false;
  try { done = document.execCommand('copy'); } catch { /* resta il modo a mano */ }
  box.remove();
  if (!done && shown) getSelection().selectAllChildren(shown);
  say(done ? said.dataset.copied : said.dataset.fail);
}

for (const button of document.querySelectorAll('[data-copy]')) {
  button.hidden = false;
  const shown = document.querySelector(button.dataset.copy);
  button.addEventListener('click', () => copy(button.dataset.full ?? shown.textContent, shown));
}

// Da telefono non si può giocare: il pulsante grande manda il link a sé stessi.
if (html.classList.contains('phone')) for (const button of document.querySelectorAll('[data-share]')) {
  button.hidden = false;
  button.addEventListener('click', async () => {
    const address = html.dataset.address;
    if (!navigator.share) { await copy(address, document.querySelector('#address')); return emit('shared'); }
    try { await navigator.share({ title: 'DELIVER IT!', url: address }); emit('shared'); } catch (error) { if (error.name !== 'AbortError') copy(address, document.querySelector('#address')); }
  });
}
