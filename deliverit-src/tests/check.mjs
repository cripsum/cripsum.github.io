// Le prove della pagina, ognuna per conto suo:  node tests/check.mjs scorri:telefono | ritorno:telefono | memoria:computer | suoni:computer | ferma | tasti:computer | misure:telefono | guasti
import path from 'node:path';
import { edge, DEVICES } from './edge.mjs';
import { serve } from '../tools/server.mjs';

const root = path.resolve(import.meta.dirname, process.env.CARTELLA ?? '../../deliverit'), wait = ms => new Promise(r => setTimeout(r, ms));
let bad = 0;
const is = (ok, text) => { if (!ok) bad++; console.log((ok ? '  ok    ' : '  MALE  ') + text); };
const opened = page => page.until(`!document.documentElement.classList.contains('shut') && window.deliverit`, 25);
const outside = page => [...new Set(page.asked.filter(u => /^https?:/.test(u) && !u.startsWith('http://127.0.0.1') && !u.startsWith('https://cripsum.com/includes/get_pfp.php')))];

const TESTS = {
  /** Si scorre tutta la pagina avanti e indietro come farebbe una persona, guardando ogni immagine. */
  async scorri(browser, home, device) {
    let bytes = 0;
    const page = await browser.tab(null, { ...DEVICES[device], before: async (send, on) => on('Network.loadingFinished', p => { bytes += p.encodedDataLength; }) }), t = Date.now();
    await page.open(home + '?misure'); await opened(page);
    const first = bytes, took = Date.now() - t;
    console.log(`  prima scena in ${took} ms, ${(first / 1e6).toFixed(2)} MB`);
    is(first < 5.2e6, 'la prima scena pesa meno di 5 MB');
    await page.until('deliverit.loaded.size >= 2 && !deliverit.fresh.length', 20);
    const report = await page.run(`
      const d = deliverit, frames = [], cam = d.camera.position, last = cam.clone(); let before = 0, stop = false;
      const see = now => { if (stop) return; if (before) { frames.push([now - before, d.act, d.story.p, d.story.u, cam.distanceTo(last), d.renderer.info.render.calls, d.fresh.length]); last.copy(cam); } before = now; requestAnimationFrame(see); };
      requestAnimationFrame(see);
      const end = document.querySelector('#makers').getBoundingClientRect().top + scrollY, vh = innerHeight;
      const run = (from, to, speed) => new Promise(done => { let y = from, was = performance.now(); const go = now => { y += Math.sign(to - from) * speed * vh * Math.min(0.05, (now - was) / 1000); was = now; const over = to > from ? y >= to : y <= to; scrollTo({ top: over ? to : y, behavior: 'instant' }); over ? done() : requestAnimationFrame(go); }; requestAnimationFrame(go); });
      await run(0, end, 1.15); await run(end, 0, 2.2); stop = true;
      const ms = frames.map(f => f[0]).sort((a, b) => a - b), slow = frames.filter(f => f[0] > 40).map(f => Math.round(f[0]) + ' ms ' + f[1] + ' ' + f[2].toFixed(2) + ' nuovi ' + f[6]);
      let jump = [0]; frames.forEach((f, i) => { if (i && f[1] === frames[i - 1][1] && f[4] > jump[0]) jump = [f[4], f[1], f[2]]; });
      const calls = {}; for (const f of frames) if (f[1]) calls[f[1]] = Math.max(calls[f[1]] ?? 0, f[5]);
      return { n: ms.length, middle: ms[ms.length >> 1], p99: ms[Math.floor(ms.length * 0.99)], worst: ms.at(-1), slow, jump, calls, loaded: [...d.loaded].length };`);
    console.log('  immagini', report.n, 'media', report.middle.toFixed(1), 'ms, una su cento', report.p99.toFixed(1), 'ms, peggiore', report.worst.toFixed(0), 'ms');
    if (report.slow.length) console.log('  lente:', report.slow.join(' | '));
    console.log('  disegni per scena', JSON.stringify(report.calls), 'salto più grande della camera', report.jump);
    is(report.loaded === 7, 'tutte le scene si sono caricate da sole');
    is(report.worst < 120, 'nessuno scatto oltre 120 ms');
    is(Math.max(...Object.values(report.calls)) <= (DEVICES[device].touch ? 160 : 210), 'pezzi disegnati sotto al limite');
    is(!outside(page).length, 'nessuna richiesta fuori dal sito ' + outside(page).join(' '));
    is(!page.problems.length, 'nessun errore ' + [...new Set(page.problems)].slice(0, 5).join(' | '));
  },
  /** La stessa altezza della pagina deve dare la stessa scena, sia scendendo sia risalendo. */
  async ritorno(browser, home, device) {
    const page = await browser.tab(home + '?misure', DEVICES[device]); await opened(page);
    await page.until('deliverit.loaded.size === 7 || (scrollTo(0, scrollY + innerHeight), false)', 40);
    const same = await page.run(`
      const d = deliverit, end = document.querySelector('#watch').getBoundingClientRect().top + scrollY, spots = Array.from({ length: 24 }, (_, i) => end * i / 24 + 7), read = async y => { scrollTo({ top: y, behavior: 'instant' }); await new Promise(r => setTimeout(r, 90)); for (let i = 0; i < 40 && Math.abs(d.story.s - y) > 0.6; i++) await new Promise(r => setTimeout(r, 25)); d.c.eye = d.c.head = 0; await new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r))); const t = d.c.cast.truck.scene.position; return [d.act, ...d.camera.position.toArray(), t.x, t.z]; };
      const there = [], back = []; for (const y of spots) there.push(await read(y)); for (const y of [...spots].reverse()) back.unshift(await read(y));
      return there.map((a, i) => [spots[i] | 0, a[0], back[i][0], a[0] === 'trouble' ? 0 : Math.max(...a.slice(1).map((v, k) => Math.abs(v - back[i][k + 1])))]).filter(r => r[1] !== r[2] || r[3] > 0.75);`);
    is(!same.length, 'tornando indietro la scena è la stessa ' + (same.length ? JSON.stringify(same) : ''));
    is(!outside(page).length, 'nessuna richiesta fuori dal sito ' + outside(page).join(' '));
    is(!page.problems.length, 'nessun errore ' + [...new Set(page.problems)].slice(0, 5).join(' | '));
  },
  async memoria(browser, home, device) {
    const page = await browser.tab(home + '?misure', DEVICES[device]); await opened(page); await page.until('deliverit.loaded.size === 7 || (scrollTo(0, scrollY + innerHeight), false)', 40);
    const lap = () => page.run(`const h = document.documentElement.scrollHeight; for (let k = 0; k <= 1; k += 0.02) { scrollTo({ top: h * k, behavior: 'instant' }); await new Promise(r => setTimeout(r, 70)); } scrollTo({ top: 0, behavior: 'instant' }); await new Promise(r => setTimeout(r, 400));`);
    const read = async () => { await page.send('HeapProfiler.collectGarbage'); const { usedSize } = await page.send('Runtime.getHeapUsage'); return { heap: usedSize / 1e6, ...(await page.run('const m = deliverit.renderer.info; return { geometries: m.memory.geometries, textures: m.memory.textures, programs: m.programs.length }')) }; };
    await lap(); await lap(); const a = await read(); await lap(); await lap(); await lap(); const b = await read();
    console.log('  dopo due giri', a, '\n  dopo altri tre', b);
    const all = await page.run('const seen = new Set(); deliverit.world.traverse(o => o.geometry && seen.add(o.geometry)); return seen.size');
    is(b.geometries <= all + 2 && b.geometries - a.geometries < 3 && b.textures === a.textures && b.programs === a.programs, `la scheda video non accumula niente (${b.geometries} forme su ${all} che esistono)`);
    is(b.heap - a.heap < 3, 'la memoria resta ferma');
    const buffers = await page.run(`const seen = new Set(); let n = 0; deliverit.world.traverse(o => { if (!o.geometry || seen.has(o.geometry)) return; seen.add(o.geometry); for (const x of [...Object.values(o.geometry.attributes), o.geometry.index]) if (x) n += (x.array ?? x.data?.array)?.byteLength ?? 0; }); return n / 1e6`);
    console.log('  forme in memoria', buffers.toFixed(0), 'MB');
  },
  async ferma(browser, home) {
    for (const [name, options, query] of [['meno movimento', { ...DEVICES.telefono, reduce: true }, ''], ['pagina ferma su computer', DEVICES.computer, '?ferma'], ['senza JavaScript', { ...DEVICES.telefono, before: send => send('Emulation.setScriptExecutionDisabled', { value: true }) }, '']]) {
      const page = await browser.tab(home + query, options); await wait(1500);
      const heavy = page.asked.filter(u => /stage|\.bin|\.mp3|\.mp4/.test(u));
      is(!heavy.length, name + ': niente 3D scaricato ' + heavy.slice(0, 2).join(' '));
      if (options.before) await page.send('Emulation.setScriptExecutionDisabled', { value: false });
      const seen = await page.run(`const h = document.documentElement.scrollHeight; for (let y = 0; y < h; y += innerHeight * 0.8) { scrollTo(0, y); await new Promise(r => setTimeout(r, 70)); } await new Promise(r => setTimeout(r, 700)); return { broken: [...document.images].filter(i => !i.naturalWidth && i.offsetWidth).map(i => i.currentSrc || i.src), wide: document.documentElement.scrollWidth - innerWidth, tags: [...document.querySelectorAll('.tag')].filter(t => t.offsetHeight > 40).length, height: h }`);
      is(!seen.broken.length, name + ': tutte le foto ci sono ' + seen.broken.join(' ')); is(seen.wide <= 0, name + ': non scorre di lato'); is(seen.tags === 20, name + ': venti cartellini, ' + seen.tags);
      const shot = await page.send('Page.captureScreenshot', { format: 'jpeg', quality: 70, captureBeyondViewport: true, clip: { x: 0, y: 0, width: options.width, height: Math.min(seen.height, 15000), scale: options.touch ? 0.5 : 0.4 } });
      (await import('node:fs')).writeFileSync(path.join(process.env.FOTO ?? '.', `ferma-${name.replaceAll(' ', '-')}.jpg`), Buffer.from(shot.data, 'base64'));
      is(!page.problems.length, name + ': nessun errore ' + page.problems.slice(0, 3).join(' | ')); await page.close();
    }
  },
  async tasti(browser, home, device) {
    const page = await browser.tab(home + '?misure', DEVICES[device]); await opened(page);
    await page.send('Browser.setDownloadBehavior', { behavior: 'deny' });
    const press = async (key, code, text) => { await page.send('Input.dispatchKeyEvent', { type: 'keyDown', key, code: key, windowsVirtualKeyCode: code, text }); await page.send('Input.dispatchKeyEvent', { type: 'keyUp', key, code: key, windowsVirtualKeyCode: code }); };
    const lost = [], order = [];
    for (let i = 0; i < 48; i++) {
      await press('Tab', 9); await wait(60);
      const look = () => page.run(`const e = document.activeElement; if (!e || e === document.body) return null; const b = e.getBoundingClientRect(); let o = 1; for (let n = e; n; n = n.parentElement) o *= +getComputedStyle(n).opacity; return { name: (e.getAttribute('aria-label') || e.textContent).trim().slice(0, 26), seen: b.bottom > 0 && b.top < innerHeight && b.width > 0 && o > 0.5, id: e.id }`);
      let at = await look(); if (at && !at.seen) { await wait(900); at = await look(); }
      if (!at) break; order.push(at.name); if (!at.seen) lost.push(at.name);
    }
    console.log('  giro con Tab:', order.join(' › '));
    const all = await page.run(`return [...document.querySelectorAll('a[href], button, video[controls], [tabindex="0"]')].filter(e => e.getClientRects().length && getComputedStyle(e).visibility !== 'hidden' && !e.disabled && !e.closest('.shutter')).map(e => (e.getAttribute('aria-label') || e.textContent).trim().slice(0, 26))`), missed = all.filter(n => !order.includes(n));
    is(!missed.length, `con la tastiera si arriva dappertutto (${order.length}) ${missed.join(', ')}`); is(!lost.length, 'quello che si sceglie si vede sempre ' + lost.join(', '));
    await page.at('parcels', 0.5, 900); await page.until(`deliverit.act === 'parcels'`);
    await press('ArrowRight', 39); await wait(500);
    is(await page.run(`return document.querySelector('.tag.on').dataset.parcel === deliverit.c.tags.names[1]`), 'freccia destra: pacco successivo');
    // il dito: un colpo deciso cambia pacco, su e giù scorre la pagina
    if (DEVICES[device].touch) {
      const swipe = async (x1, y1, x2, y2) => { await page.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x: x1, y: y1 }] }); for (let i = 1; i <= 6; i++) { await page.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x: x1 + (x2 - x1) * i / 6, y: y1 + (y2 - y1) * i / 6 }] }); await wait(14); } await page.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] }); await wait(600); };
      const { width, height } = DEVICES[device]; await swipe(width * 0.75, height * 0.4, width * 0.2, height * 0.4);
      is(await page.run(`return deliverit.c.tags.index`) === 2, 'colpo di dito a sinistra: pacco successivo');
      const y = await page.run('return scrollY'); await swipe(width * 0.5, height * 0.55, width * 0.5, height * 0.25); is(await page.run('return scrollY') > y + 60, 'dito in verticale: la pagina scorre');
    }
    await page.run(`navigator.share = async x => { window.shared = x.url; }; document.querySelector('a[data-short]').focus()`);
    const jump = await page.run(`const a = document.createElement('a'); a.href = '#get'; document.body.append(a); a.click(); a.remove(); await new Promise(r => setTimeout(r, 2600)); return [deliverit.story.id, deliverit.story.p, document.documentElement.classList.contains('shut'), document.activeElement.textContent]`);
    is(jump[0] === 'get' && !jump[2], 'salto diretto alla consegna ' + jump.join(' ')); await wait(800);
    const at = await page.run(`const c = deliverit.c.set.crate.position.clone(); c.y += 0.6; c.project(deliverit.camera); return [(c.x + 1) / 2 * innerWidth, (1 - c.y) / 2 * document.querySelector('#canvas').clientHeight]`);
    if (DEVICES[device].touch) { await page.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x: at[0], y: at[1] }] }); await wait(40); await page.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] }); }
    else await page.send('Input.dispatchMouseEvent', { type: 'mousePressed', x: at[0], y: at[1], button: 'left', clickCount: 1 }); await page.send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: at[0], y: at[1], button: 'left', clickCount: 1 }); await wait(700);
    const after = await page.run(`return [deliverit.ACTS.get.open, !document.querySelector('.after').hidden, window.shared]`);
    is(DEVICES[device].touch ? after[2] && after[0] : after[0] > 0 && after[1], 'premendo la scatola parte il download (o il link, sul telefono) ' + after.join(' '));
    is(!page.problems.length, 'nessun errore ' + [...new Set(page.problems)].slice(0, 4).join(' | '));
  },
  /** Ogni testo dentro allo schermo, niente sotto ai pulsanti in alto, tutto abbastanza grande per un dito. */
  async misure(browser, home, device) {
    for (const lang of ['', 'it/']) {
      const page = await browser.tab(home + lang + '?misure', DEVICES[device]); await opened(page);
      await page.run(`document.querySelector('.ticket').remove(); document.querySelectorAll('body > p')[0].style.display = 'none'; const l = [...document.querySelectorAll('.tag')]; const big = l.map(t => [t, t.textContent.length]).sort((a, b) => b[1] - a[1])[0][0]; deliverit.c.tags.step(l.indexOf(big));`);
      const wrong = [];
      for (const [id, p] of Object.entries({ yard: 0, load: 0.5, parcels: 0.8, trouble: 0.4, friends: 0.4, get: 0.8 })) {
        await page.at(id, p, 550);
        const found = await page.run(`const bad = [], header = [...document.querySelectorAll('.top > *, .top nav > *')].map(e => e.getBoundingClientRect()).filter(b => b.width), box = document.querySelector('#${id} .hold');
          const all = [...box.querySelectorAll('.sign, .note, .btn, .small-print, .facts li, .tag, .send, .turn p')].filter(e => e.offsetWidth && getComputedStyle(e.closest('.panel, .turn')).opacity > 0.9 && getComputedStyle(e).opacity > 0.5);
          for (const e of all) { const b = e.getBoundingClientRect(), name = (e.textContent.trim() || e.getAttribute('aria-label') || '').slice(0, 24);
            if (b.left < -1 || b.right > innerWidth + 1 || b.top < 0 || b.bottom > innerHeight + 1) bad.push('fuori: ' + name + ' ' + [b.left, b.top, b.right, b.bottom].map(Math.round));
            if (header.some(h => h.left < b.right - 3 && h.right > b.left + 3 && h.bottom > b.top + 3)) bad.push('sotto ai pulsanti: ' + name);
            for (const o of all) if (o !== e && !o.contains(e) && !e.contains(o)) { const c = o.getBoundingClientRect(), w = Math.min(b.right, c.right) - Math.max(b.left, c.left), h = Math.min(b.bottom, c.bottom) - Math.max(b.top, c.top); if (w > 8 && h > 8) bad.push('si toccano: ' + name + ' / ' + o.textContent.trim().slice(0, 20)); } }
          for (const e of document.querySelectorAll('.btn, .plate')) if (e.offsetWidth && (e.offsetHeight < 43 || e.offsetWidth < 43)) bad.push('piccolo: ' + e.textContent.trim());
          if (document.documentElement.scrollWidth > document.documentElement.clientWidth) bad.push('scorre di lato'); return [...new Set(bad)];`);
        for (const f of found) wrong.push(id + ' ' + f);
      }
      is(!wrong.length, `${device} ${lang || 'en/'}: testi e pulsanti a posto ${wrong.length ? '\n          ' + wrong.join('\n          ') : ''}`);
      await page.close();
    }
  },
  async guasti(browser, home) {
    let page = await browser.tab(home + '?misure', DEVICES.telefono); await opened(page); await wait(500);
    await page.run(`deliverit.renderer.getContext().getExtension('WEBGL_lose_context').loseContext()`); await wait(900);
    is(await page.run(`return !document.querySelector('#canvas').classList.contains('ready') && getComputedStyle(document.querySelector('.backdrop')).backgroundImage.includes('yard')`), 'se la scheda video si ferma restano le foto');
    await page.at('friends', 0.4, 700); is(await page.run(`return getComputedStyle(document.querySelector('.backdrop')).backgroundImage.includes('friends')`), 'e le foto cambiano scorrendo'); await page.close();
    page = await browser.tab(null, { ...DEVICES.telefono, before: send => send('Network.setBlockedURLs', { urlPatterns: [{ urlPattern: '*://*:*/*.bin', block: true }], urls: ['*.bin'] }) }); await page.open(home); await wait(7000);
    is(await page.run(`return !document.documentElement.classList.contains('shut') && document.querySelector('.backdrop').style.backgroundImage !== '' && document.querySelector('.hero').offsetHeight > 0`), 'se i modelli non arrivano la pagina si apre lo stesso con le foto'); await page.close();
    page = await browser.tab(null, DEVICES.computer); await page.open(home + '?misure#get'); await opened(page); await wait(1200);
    is(await page.run(`return deliverit.act === 'get' && deliverit.story.id === 'get'`), 'si può arrivare direttamente alla consegna'); await page.close();
    // da largo a stretto e ritorno, senza ricaricare
    page = await browser.tab(home + '?misure', DEVICES.computer); await opened(page); await page.at('friends', 0.3, 800);
    for (const [w, h] of [[500, 900], [1440, 810], [900, 900], [812, 375], [1440, 810]]) { await page.send('Emulation.setDeviceMetricsOverride', { width: w, height: h, deviceScaleFactor: 1, mobile: false, screenWidth: 1440, screenHeight: 810 }); await wait(500); }
    is(!page.problems.length, 'cambiando misura della finestra non si rompe niente ' + page.problems.slice(0, 2).join(' | ')); is(await page.run(`return deliverit.act !== null`), 'e la scena resta viva');
  }
};

TESTS.suoni = async (browser, home, device) => {
  const page = await browser.tab(home + '?misure', DEVICES[device]); await opened(page); await wait(400);
  is(!page.asked.some(u => u.endsWith('.mp3')), 'finché il suono è spento non si scarica');
  const at = await page.run(`const b = document.querySelector('[data-sound]').getBoundingClientRect(); return [b.left + b.width / 2, b.top + b.height / 2]`);
  for (const type of ['mousePressed', 'mouseReleased']) await page.send('Input.dispatchMouseEvent', { type, x: at[0], y: at[1], button: 'left', clickCount: 1 });
  await wait(1500);
  is(await page.run('return deliverit.c.sound.enabled'), 'il pulsante accende i suoni'); is(page.asked.some(u => /theme.mp3/.test(u)) && page.asked.some(u => /engine-loop.mp3/.test(u)), 'arrivano musica e motore');
  for (const [id, p] of [['load', 0.1], ['load', 0.6], ['load', 0.9], ['drive', 0.3], ['parcels', 0.3], ['trouble', 0.4], ['trouble', 0.7], ['friends', 0.3]]) await page.at(id, p, 700);
  await page.run(`document.querySelector('[data-dance]').click()`); await wait(1200);
  is(page.asked.some(u => /disco-loop.mp3/.test(u)) && await page.run('return deliverit.ACTS.friends.party > 5'), 'il pulsante «Balla» fa partire la festa');
  await page.at('get', 0.9, 900);
  const heard = [...new Set(page.asked.filter(u => u.endsWith('.mp3')).map(u => u.split('/').pop().slice(0, -4)))]; console.log('  sentiti: ' + heard.join(', '));
  is(heard.includes('boom'), 'il botto si sente'); is(!page.problems.length, 'nessun errore ' + page.problems.slice(0, 3).join(' | '));
};

const [name, device = 'telefono'] = (process.argv[2] ?? '').split(':');
if (!TESTS[name]) { console.log('Prove: ' + Object.keys(TESTS).join(', ')); process.exit(1); }
const server = await serve(root), browser = await edge();
console.log(`${name} ${device}`);
try { await TESTS[name](browser, `http://127.0.0.1:${server.port}/`, device); } catch (e) { bad++; console.log('  MALE  ' + e.message.split('\n')[0]); } finally { browser.close(); server.close(); }
process.exit(bad ? 1 : 0);
