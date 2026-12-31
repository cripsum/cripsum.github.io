// Un Edge senza finestra, guidato dai suoi strumenti per sviluppatori: apre la pagina, la scorre, la fotografa.
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { spawn, execFileSync } from 'node:child_process';

const EDGE = process.env.EDGE ?? 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
export const DEVICES = {
  computer: { width: 1440, height: 810, dpr: 1 }, grande: { width: 2560, height: 1440, dpr: 1 }, fullhd: { width: 1920, height: 1080, dpr: 1 }, portatile: { width: 1280, height: 720, dpr: 1 },
  telefono: { width: 390, height: 844, dpr: 2, touch: true }, piccolo: { width: 375, height: 667, dpr: 2, touch: true }, stretto: { width: 320, height: 640, dpr: 2, touch: true }, tablet: { width: 768, height: 1024, dpr: 1.5, touch: true }, girato: { width: 812, height: 375, dpr: 2, touch: true }
};
const PHONE = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Mobile Safari/537.36';

export async function edge(args = []) {
  const home = fs.mkdtempSync(path.join(os.tmpdir(), 'deliverit-'));
  const child = spawn(EDGE, ['--headless=new', '--use-angle=d3d11', '--ignore-gpu-blocklist', '--mute-audio', '--no-first-run', '--window-size=2560,1440', '--disable-extensions', '--disable-sync', '--remote-debugging-port=0', '--autoplay-policy=no-user-gesture-required', `--user-data-dir=${home}`, ...args, 'about:blank'], { stdio: 'ignore' });
  const note = path.join(home, 'DevToolsActivePort');
  for (let i = 0; !fs.existsSync(note) || !fs.readFileSync(note, 'utf8').includes('\n'); i++) { if (i > 150) throw new Error('Edge non parte'); await new Promise(r => setTimeout(r, 100)); }
  const port = fs.readFileSync(note, 'utf8').split('\n')[0];
  return {
    async tab(url, { width, height, dpr, touch = false, reduce = false, before } = {}) {
      const { webSocketDebuggerUrl } = await (await fetch(`http://127.0.0.1:${port}/json/new?about:blank`, { method: 'PUT' })).json();
      const socket = new WebSocket(webSocketDebuggerUrl); await new Promise(r => { socket.onopen = r; });
      let id = 0; const waiting = new Map(), ears = {}, problems = [], asked = [];
      socket.onmessage = m => { const d = JSON.parse(m.data); if (d.id) { const w = waiting.get(d.id); waiting.delete(d.id); d.error ? w.no(new Error(d.error.message)) : w.yes(d.result); } else for (const f of ears[d.method] ?? []) f(d.params); };
      const send = (method, params = {}) => new Promise((yes, no) => { waiting.set(++id, { yes, no }); socket.send(JSON.stringify({ id, method, params })); });
      const on = (name, f) => (ears[name] ??= []).push(f);
      on('Runtime.exceptionThrown', p => problems.push(p.exceptionDetails.exception?.description ?? p.exceptionDetails.text));
      on('Runtime.consoleAPICalled', p => { if (['error', 'warning'].includes(p.type)) problems.push(p.args.map(a => a.value ?? a.description).join(' ')); });
      on('Log.entryAdded', p => { if (p.entry.level === 'error') problems.push(p.entry.text + ' ' + (p.entry.url ?? '')); });
      on('Network.requestWillBeSent', p => asked.push(p.request.url));
      await Promise.all(['Page', 'Runtime', 'Log', 'Network'].map(d => send(d + '.enable')));
      await send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: dpr, mobile: touch, screenWidth: width, screenHeight: height });
      if (touch) { await send('Emulation.setTouchEmulationEnabled', { enabled: true, maxTouchPoints: 5 }); await send('Emulation.setUserAgentOverride', { userAgent: PHONE, platform: 'Android' }); }
      if (reduce) await send('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'reduce' }] });
      await send('Emulation.setFocusEmulationEnabled', { enabled: true });
      if (before) await before(send, on);
      const run = async code => { const r = await send('Runtime.evaluate', { expression: `(async () => { ${code} })()`, awaitPromise: true, returnByValue: true }); if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description ?? r.exceptionDetails.text); return r.result.value; };
      const page = {
        send, on, run, problems, asked,
        async open(to) { await send('Page.navigate', { url: to }); await new Promise(r => setTimeout(r, 150)); },
        async until(code, seconds = 25) { const end = Date.now() + seconds * 1000; while (Date.now() < end) { if (await run(`return !!(${code})`).catch(() => false)) return true; await new Promise(r => setTimeout(r, 80)); } throw new Error('Non è successo in tempo: ' + code); },
        async shot(file, options = {}) { const { data } = await send('Page.captureScreenshot', { format: 'jpeg', quality: 82, ...options }); fs.mkdirSync(path.dirname(file), { recursive: true }); fs.writeFileSync(file, Buffer.from(data, 'base64')); },
        /** Porta la pagina a un punto di una sezione e aspetta che la scena ci arrivi. */
        async at(section, p, wait = 700) {
          await run(`const s = document.getElementById(${JSON.stringify(section)}), v = document.querySelector('#canvas').clientHeight; scrollTo({ top: s.getBoundingClientRect().top + scrollY + ${p} * (s.offsetHeight - v), behavior: 'instant' });`);
          await new Promise(r => setTimeout(r, wait));
        },
        close: () => { socket.close(); return fetch(`http://127.0.0.1:${port}/json/close/${webSocketDebuggerUrl.split('/').pop()}`).catch(() => {}); }
      };
      if (url) await page.open(url);
      return page;
    },
    close() {
      try { execFileSync('taskkill', ['/pid', String(child.pid), '/t', '/f'], { stdio: 'ignore' }); } catch { /* già chiuso */ }
      try { fs.rmSync(home, { recursive: true, force: true, maxRetries: 5, retryDelay: 200 }); } catch { /* la pulisce Windows */ }
    }
  };
}
