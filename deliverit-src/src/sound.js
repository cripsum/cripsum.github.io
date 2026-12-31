// I suoni del gioco. Finché il pulsante è spento non si scarica niente; cambiando scheda tacciono.
import { on } from './bus.js';
import { SOUNDS } from './generated/pack.js';
import { root } from './loader.js';

const LEVEL = { horn: 0.7, boom: 0.9, cheer: 0.6, theme: 0.16, 'engine-loop': 0.22, 'engine-start': 0.5, 'engine-stop': 0.4, 'disco-loop': 0.42, 'door-open': 0.7, 'door-shut': 0.8, shutter: 0.5 };
const files = new Map();
let air = null, master = null, enabled = false, engine = null, theme = null, disco = null, dancing = false, trailer = false;

const get = name => files.get(name) ?? files.set(name, fetch(`${root}${SOUNDS}${name}.mp3`).then(r => r.arrayBuffer()).then(b => air.decodeAudioData(b)).catch(() => { files.delete(name); return null; })).get(name);
async function start(name, { volume = 1, rate = 1, loop = false, wait = 0 } = {}) {
  if (!enabled) return null;
  const buffer = await get(name);
  if (!buffer || !enabled) return null;
  const source = air.createBufferSource(), gain = air.createGain();
  source.buffer = buffer; source.loop = loop; source.playbackRate.value = rate;
  gain.gain.value = loop ? 0 : (LEVEL[name] ?? 0.6) * volume;
  source.connect(gain).connect(master); source.start(air.currentTime + wait);
  return { source, gain, level: LEVEL[name] ?? 0.6 };
}
const to = (voice, volume, seconds = 0.5) => voice?.gain.gain.setTargetAtTime(voice.level * volume, air.currentTime, seconds / 3);

export const sound = {
  get enabled() { return enabled; },
  play(name, options) { start(name, options); },
  hello() { start('hello-' + (1 + Math.floor(Math.random() * 4)), { volume: 0.8 }); },
  /** Il motore: quanto si sente e quanto corre. */
  drive(volume, rate) { if (!engine || !enabled) return; to(engine, volume, 0.35); engine.source.playbackRate.setTargetAtTime(rate, air.currentTime, 0.12); },
  dance(yes) { dancing = yes; if (!enabled) return; if (yes && !disco) start('disco-loop', { loop: true }).then(v => { disco = v; mix(); }); else mix(); },
  quiet(yes) { if (yes === this.hush) return; this.hush = yes; mix(); }
};
function mix() { if (!air) return; to(theme, dancing || trailer ? 0 : 1, 0.8); to(disco, dancing && !trailer ? 1 : 0, 0.3); if (trailer) to(engine, 0); }

async function turn(yes) {
  if (yes && !air) { air = new (window.AudioContext ?? window.webkitAudioContext)(); master = air.createGain(); master.connect(air.destination); }
  if (!air) return;
  enabled = yes;
  master.gain.setTargetAtTime(yes ? 1 : 0, air.currentTime, 0.08);
  if (!yes) return void setTimeout(() => { if (!enabled) air.suspend(); }, 400);
  await air.resume();
  engine ??= await start('engine-loop', { loop: true }); theme ??= await start('theme', { loop: true });
  mix();
}
on('sound', turn);
if (document.querySelector('[data-sound]').getAttribute('aria-pressed') === 'true') turn(true); // acceso prima che arrivasse il 3D
on('trailer', yes => { trailer = yes; mix(); });
document.addEventListener('visibilitychange', () => { if (!air) return; document.hidden ? air.suspend() : enabled && air.resume(); });
