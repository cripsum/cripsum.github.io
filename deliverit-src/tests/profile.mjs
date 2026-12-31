// Dove si perde tempo mentre si scorre:  node tests/profile.mjs <apparecchio>   (elenca cosa gira nelle immagini lente)
import path from 'node:path';
import { edge, DEVICES } from './edge.mjs';
import { serve } from '../tools/server.mjs';
const server = await serve(path.resolve(process.env.CARTELLA ?? path.join(import.meta.dirname, '../../deliverit'))), browser = await edge(), device = process.argv[2] ?? 'telefono';
try {
  const sizes = [], page = await browser.tab(null, { ...DEVICES[device], before: async (send, on) => { const urls = {}; on('Network.responseReceived', p => { urls[p.requestId] = p.response.url; }); on('Network.loadingFinished', p => sizes.push([Math.round(p.encodedDataLength / 1000), (urls[p.requestId] ?? '').split('/').slice(3).join('/')])); } });
  await page.open(`http://127.0.0.1:${server.port}/?misure`); await page.until(`!document.documentElement.classList.contains('shut') && window.deliverit`, 25);
  console.log('PRIMA SCENA (kB)\n' + sizes.sort((a, b) => b[0] - a[0]).slice(0, 34).map(s => s.join(' ')).join('\n'));
  await page.send('Profiler.enable'); await page.send('Profiler.setSamplingInterval', { interval: 500 }); await page.send('Profiler.start');
  await page.run(`const end = document.querySelector('#makers').getBoundingClientRect().top + scrollY; let y = 0, was = performance.now(); await new Promise(done => { const go = now => { y += 1.3 * innerHeight * Math.min(0.05, (now - was) / 1000); was = now; scrollTo({ top: y, behavior: 'instant' }); y > end ? done() : requestAnimationFrame(go); }; requestAnimationFrame(go); });`);
  const { profile } = await page.send('Profiler.stop'), nodes = new Map(profile.nodes.map(n => [n.id, n])), up = new Map(); for (const n of profile.nodes) for (const c of n.children ?? []) up.set(c, n.id);
  // blocchi di lavoro senza pause più lunghi di 30 ms
  let t = profile.startTime, block = null; const blocks = [];
  profile.samples.forEach((id, i) => { const dt = profile.timeDeltas[i]; t += dt; const name = nodes.get(id).callFrame.functionName, idle = name === '(idle)' || name === '(program)'; if (idle) { if (block && dt > 1500) { if (block.ms > 30000) blocks.push(block); block = null; } return; } block ??= { at: (t - profile.startTime) / 1e6, ms: 0, who: {} }; block.ms += dt; const seen = new Set(); for (let n = id; n; n = up.get(n)) { const f = nodes.get(n).callFrame, k = f.functionName || '·' + f.lineNumber + ':' + f.columnNumber; if (!seen.has(k)) { seen.add(k); block.who[k] = (block.who[k] ?? 0) + dt; } } });
  for (const b of blocks.sort((a, c) => c.ms - a.ms).slice(0, 14)) console.log(`${b.at.toFixed(1)}s ${(b.ms / 1000).toFixed(0)} ms: ` + Object.entries(b.who).sort((a, c) => c[1] - a[1]).filter(([k]) => k !== '(root)').slice(0, 26).map(([k, v]) => `${k} ${(v / 1000).toFixed(0)}`).join(', '));
} finally { browser.close(); server.close(); }
process.exit(0);
