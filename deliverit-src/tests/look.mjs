// Fotografa le scene:  node tests/look.mjs <cartella uscita> <apparecchio> sezione:punto[,punto] ...
import path from 'node:path';
import { edge, DEVICES } from './edge.mjs';
import { serve } from '../tools/server.mjs';

const [out, device, ...want] = process.argv.slice(2), root = path.resolve(import.meta.dirname, process.env.CARTELLA ?? '../../deliverit');
const server = await serve(root), browser = await edge();
try {
  const page = await browser.tab(`http://127.0.0.1:${server.port}/${process.env.LINGUA === 'en' ? '' : 'it/'}?misure${process.env.QUERY ?? ''}`, DEVICES[device]);
  await page.until('window.deliveritReady', 20);
  await new Promise(r => setTimeout(r, 1200));
  if (!process.env.MISURE) await page.run(`document.head.insertAdjacentHTML('beforeend', ''); const s = new CSSStyleSheet(); s.replaceSync('body > p[style*=monospace]{display:none}'); document.adoptedStyleSheets = [s];`);
  for (const w of want) {
    const at = w.indexOf(':'), id = at < 0 ? w : w.slice(0, at), points = at < 0 ? undefined : w.slice(at + 1);
    if (id === '=') { await page.run(points.replaceAll('_', ' ')); await new Promise(r => setTimeout(r, 1500)); continue; }
    if (id.startsWith('#')) { await page.run(`document.querySelector('${id}').scrollIntoView({ block: 'start', behavior: 'instant' })`); await new Promise(r => setTimeout(r, 1200)); await page.shot(path.join(out, `${device}-${id.slice(1)}.jpg`)); continue; }
    for (const p of (points ?? '0').split(',')) {
      await page.at(id, +p, 200);
      await page.until(`!window.deliverit || deliverit.story.past || deliverit.act && document.querySelector('#canvas').classList.contains('ready') && !deliverit.fresh.length`, 15).catch(e => console.log(id, p, e.message));
      await new Promise(r => setTimeout(r, +(process.env.ATTESA ?? 900)));
      await page.shot(path.join(out, `${device}-${id}-${p}${process.env.NOME ?? ''}.jpg`));
      console.log(device, id, p, await page.run(`return window.deliverit ? deliverit.act + ' ' + deliverit.renderer.info.render.calls + ' disegni ' + Math.round(deliverit.renderer.info.render.triangles/1000) + 'k' : ''`));
    }
  }
  if (page.problems.length) console.log('PROBLEMI\n' + [...new Set(page.problems)].slice(0, 12).join('\n'));
} catch (e) { console.log(e.message); } finally { browser.close(); server.close(); }
process.exit(0);
