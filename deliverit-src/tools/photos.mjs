// Le foto per chi vede la pagina ferma (e mentre una scena si scarica): si scattano dalla pagina vera.
// Prima `npm run costruisci`, poi `npm run foto`, poi di nuovo `npm run costruisci`. Serve Microsoft Edge e un computer con la scheda video.
import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { edge } from '../tests/edge.mjs';
import { serve } from './server.mjs';

const HERE = path.resolve(import.meta.dirname, '..'), OUT = path.join(HERE, 'photos'), RAW = path.join(OUT, '.grezze'), root = path.resolve(HERE, '../deliverit');
const SCENES = { yard: 0.02, load: 0.5, drive: 0.52, parcels: 0.5, trouble: 0.72, friends: 0.4, get: 0.92 };
fs.mkdirSync(RAW, { recursive: true });
const server = await serve(root), browser = await edge();
const hide = `const s = new CSSStyleSheet(); s.replaceSync('.top, main, .shutter, .ticket, .foot, .install, .makers, body > p { visibility: hidden !important }'); document.adoptedStyleSheets = [s];`;
const open = async (width, height, dpr = 1) => {
  const page = await browser.tab(`http://127.0.0.1:${server.port}/?misure&foto&grafica=alta`, { width, height, dpr });
  await page.until('window.deliveritReady', 25); await page.send('Emulation.setScrollbarsHidden', { hidden: true }); await page.run(hide); return page;
};
const settled = page => page.until(`deliverit.act && document.querySelector('#canvas').classList.contains('ready') && !deliverit.fresh.length`, 20);
const webp = (from, to, size, quality, crop = '') => execFileSync('ffmpeg', ['-v', 'error', '-y', '-i', from, '-vf', `${crop}scale=${size}:flags=lanczos`, '-quality', String(quality), to]);

async function scenes(name, width, height, size) {
  const page = await open(width, height);
  for (const [id, p] of Object.entries(SCENES)) {
    await page.at(id, p, 300); await settled(page); if (id === 'trouble') await page.until('deliverit.ACTS.trouble.bang >= 3.4', 20); await new Promise(r => setTimeout(r, 1100));
    const raw = path.join(RAW, id + name + '.png'); await page.shot(raw, { format: 'png' });
    webp(raw, path.join(OUT, id + name + '.webp'), size, 74);
  }
  await page.close();
}
async function parcels() {
  const page = await open(480, 480);
  await page.at('parcels', 0.6, 300); await settled(page);
  const names = await page.run('await deliverit.moreParcels(); deliverit.c.rich = false; for (const n of ["letter", "crate"]) deliverit.c.cast.people[n].scene.visible = false; return deliverit.c.tags.names');
  for (const name of names) {
    await new Promise(r => setTimeout(r, 900));
    const raw = path.join(RAW, 'parcel-' + name + '.png'); await page.shot(raw, { format: 'png' });
    webp(raw, path.join(OUT, 'parcel-' + name + '.webp'), '400:400', 72, 'crop=310:310:85:105,');
    await page.run('deliverit.c.tags.step(1)');
  }
  await page.close();
}
try { await Promise.all([scenes('', 1600, 900, '1600:900'), scenes('-tall', 900, 1000, '900:1000'), parcels()]); }
finally { browser.close(); server.close(); fs.rmSync(RAW, { recursive: true, force: true }); }
console.log(fs.readdirSync(OUT).length + ' foto pronte in photos/');
process.exit(0);
