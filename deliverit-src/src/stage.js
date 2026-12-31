// Il direttore: un canvas solo, una scena alla volta. Decide chi si vede, cosa si scarica e dove sta la camera.
import * as THREE from 'three';
import { loadLook } from './deliverit-look.js';
import { emit, on } from './bus.js';
import { base, manager, model, textures, weight } from './loader.js';
import { density, pause, quality, watch } from './quality.js';
import { drawWith, lengths, measure, sections, showPhoto, story } from './story.js';
import { shutter } from './ui/shutter.js';
import { tags } from './ui/tags.js';
import { sound } from './sound.js';
import { Cast } from './cast.js';
import { Town, modelsOf, propsOf } from './town.js';
import { Weather } from './weather.js';
import { Blast, Curtain } from './smoke.js';
import { buildSet } from './set.js';
import { Track, aim } from './camera.js';
import { WIDE, TALL } from './shots.js';
import { DEG, clamp, dressed, shining, span } from './pieces.js';
import { SQUARE, journey, place } from './route.js';
import { yard } from './scenes/yard.js';
import { load } from './scenes/load.js';
import { drive } from './scenes/drive.js';
import { BIG, parcels } from './scenes/parcels.js';
import { TURN, trouble } from './scenes/trouble.js';
import { friends } from './scenes/friends.js';
import { get } from './scenes/get.js';

const ACTS = { yard, load, drive, parcels, trouble, friends, get }, ORDER = Object.keys(ACTS);
const canvas = document.querySelector('#canvas'), query = new URLSearchParams(location.search);
const far = { outline: false, shadow: false }, light = { outline: false };
const loaded = new Set(), loading = new Map();
export const ready = id => !ACTS[id] || loaded.has(id) || failed;
let failed = false;

export async function start() {
  const renderer = new THREE.WebGLRenderer({ canvas, antialias: true, powerPreference: 'high-performance' });
  if (!renderer.capabilities.maxVaryings || renderer.getContext().getParameter(renderer.getContext().MAX_ARRAY_TEXTURE_LAYERS) < 64) throw new Error('scheda video troppo vecchia');
  renderer.debug.checkShaderErrors = query.has('misure'); // chiedere gli errori costringe ad aspettare la scheda video
  renderer.shadowMap.enabled = true; renderer.shadowMap.autoUpdate = false;
  globalThis.OffscreenCanvas ??= function (w, h) { return Object.assign(document.createElement('canvas'), { width: w, height: h }); };

  const world = new THREE.Scene(), camera = new THREE.PerspectiveCamera(36, 1, 0.3, 420);
  world.add(camera);
  const c = { story, rich: quality.rich, quality, tags, sound, moving: false, u: 0, time: 0, blink: false, shake: 0, pointer: { x: 0, y: 0, over: null, down: false }, tall: false };

  // ---- scaricare ----
  const here = () => { measure(); const id = [...sections].reverse().find(s => scrollY >= s.top - 2)?.id ?? 'yard'; return id; };
  const need = {
    yard: () => [...modelsOf('street'), ...propsOf('yard', c.rich)], load: () => [], drive: () => propsOf('street', c.rich), parcels: () => [], trouble: () => [],
    friends: () => [...modelsOf('night'), ...propsOf('night', c.rich)], get: () => [...modelsOf('home'), ...propsOf('home', c.rich)]
  };
  const first = here(), got = new Map(), sizes = new Map();
  let counting = true;
  const count = (path, bytes) => { got.set(path, bytes); if (counting) shutter.percent([...got].reduce((n, [, b]) => n + b, 0) / total); };
  const wants = id => [...need[id]().map(path => ({ path, options: path.includes('props') ? light : far })), ...ACTS[id].people({ ...c, tall: false }).map(n => ({ path: `models/people/${n}`, person: n })), ...ACTS[id].things(c).map(n => ({ path: `models/parcels/${n}`, thing: n }))];
  const opening = ['textures/surfaces.webp', 'textures/leaves.webp', 'models/truck.bin', ...new Set(wants(first).map(w => w.path + '.bin'))];
  const total = opening.reduce((n, p) => n + weight(p), 0);

  await textures(count);
  const look = await loadLook({ base, renderer, manager, shadowSize: c.rich ? 2048 : 1024 });
  world.add(look.sun, look.sun.target);
  const cast = c.cast = new Cast(look, world), town = c.town = new Town(look, world, c.rich), weather = c.weather = new Weather(look, world, world, c.rich ? 900 : 380);
  await document.fonts?.load('40px Stampino').catch(() => {});
  c.set = buildSet(look, world, c.rich);
  c.set.flash = shining(look, dressed(new THREE.SphereGeometry(1, 24, 16), 0, '#FFFFFF'), '#FFE9B0', 1.4); c.set.flash.power = 0; world.add(c.set.flash);
  c.blast = new Blast(look, world, c.rich ? 40 : 24, SQUARE, 1.2);
  const curtain = new Curtain(look, camera);
  c.eyesOf = root => {
    const eyes = []; root.traverse(m => { if (m.isMesh && m.material === look.materials.glow) { const b = new THREE.Box3().setFromBufferAttribute(m.geometry.attributes.position); eyes.push({ m, y: m.position.y, middle: (b.min.y + b.max.y) / 2 }); } });
    return k => { for (const e of eyes) { e.m.scale.y = k; e.m.position.y = e.y + e.middle * (1 - k); } };
  };

  // le vetrine di notte cambiano vernice: la si tiene su un pezzetto nascosto, così si prepara insieme al resto
  /** Prepara in parallelo i colori di tutto quello che c'è, anche nascosto: altrimenti la prima pioggia o il primo faro fanno uno scatto. */
  let swatch = null;
  const prepare = () => {
    const pane = !swatch && town.windows[0]?.mesh;
    if (pane) { swatch = new THREE.Mesh(pane.geometry, town.warm); swatch.receiveShadow = pane.receiveShadow; swatch.visible = false; world.add(swatch); fresh.push(swatch); }
    return renderer.compileAsync(world, camera).catch(() => {});
  };

  const fresh = []; // appena arrivati: si disegnano una volta di nascosto, così non c'è lo scatto quando entrano in scena
  function bring(id, tell) {
    if (loading.has(id)) return loading.get(id);
    const job = (async () => {
      const list = wants(id), models = new Map();
      if (!cast.truck) { await cast.loadTruck(tell); fresh.push(cast.truck.scene); }
      const one = async w => {
        if (w.person) { const had = cast.people[w.person]; const a = await cast.loadPerson(w.person, tell); if (!had) fresh.push(a.scene); }
        else if (w.thing) { const had = cast.things[w.thing]; const t = await cast.loadThing(w.thing, tell); if (!had) fresh.push(t); }
        else models.set(w.path, await model(look, w.path, w.options, tell));
      };
      if (tell) await Promise.all(list.map(one)); // la prima scena tutta insieme
      else for (const w of list) { await one(w); await new Promise(r => (window.requestIdleCallback ?? setTimeout)(r, { timeout: 300 })); } // le altre una cosa alla volta, nei momenti liberi
      const zone = { yard: ['yard', 'street0'], drive: ['street'], friends: ['night'], get: ['home'] }[id];
      const take = path => models.get(path);
      if (id === 'yard' || id === 'load' || id === 'drive' || id === 'parcels' || id === 'trouble') await streets(tell);
      if (zone?.[0] === 'night' || zone?.[0] === 'home') { town.build(zone[0], take); fresh.push(town.zones[zone[0]]); }
      if (id === 'drive' && c.rich && !quality.thin) iceCream();
      if (!tell) await prepare();
      loaded.add(id);
    })();
    loading.set(id, job);
    job.catch(() => loading.delete(id));
    return job;
  }
  // la via è una sola per cinque scene: si costruisce la prima volta che serve
  let street = null;
  const streets = tell => street ??= (async () => {
    const paths = [...new Set([...modelsOf('street'), ...propsOf('yard', c.rich), ...propsOf('street', c.rich)])], models = new Map();
    await Promise.all(paths.map(async p => models.set(p, await model(look, p, p.includes('props') ? light : far, tell))));
    town.build('yard', p => models.get(p)); town.build('street', p => models.get(p)); fresh.push(town.zones.yard, town.zones.street);
  })();
  async function iceCream() {
    const { Vehicle } = await import('./deliverit-look.js');
    c.ice = new Vehicle(await model(look, 'models/icecream', { outline: false, shadow: false }), look);
    c.ice.scene.rotation.y = -Math.PI / 2; c.ice.scene.visible = false; world.add(c.ice.scene); fresh.push(c.ice.scene);
  }
  async function moreParcels() { for (const n of tags.names) { if (failed) return; const had = cast.things[n], t = await cast.loadThing(n); if (!had) fresh.push(t); await new Promise(r => setTimeout(r, 40)); } }

  // ---- schermo e macchina da presa ----
  let tracks = null, size = '';
  function fit() {
    const w = canvas.clientWidth, h = canvas.clientHeight; if (!w || !h) return;
    const d = density(), key = `${w} ${h} ${d}`;
    if (key !== size) { size = key; renderer.setPixelRatio(d); renderer.setSize(w, h, false); }
    const was = c.tall; c.tall = w / h < 1; c.aspect = w / h; c.w = w; c.h = h;
    measure();
    const L = lengths(), u = (id, at) => L[id].begin + at * L[id].len, table = c.tall ? TALL : WIDE;
    c.travel = journey(u('load', 0.84), u('parcels', 0.11));
    const truckX = v => place(c.travel(v)).x, seen = innerHeight;
    // dove il testo lascia posto: il soggetto va al centro di quel pezzo di schermo
    const free = {};
    for (const s of sections) {
      const panel = (s.id === 'parcels' ? document.querySelector('#tags') : s.panel).getBoundingClientRect(), hold = s.el.querySelector('.hold').getBoundingClientRect();
      let x = 0, y = 0;
      if (c.tall) { const top = s.id === 'parcels' ? 130 : 66, height = s.id === 'drive' ? seen * 0.3 : Math.max(panel.height + (s.id === 'parcels' ? 90 : 30), seen * 0.24), end = Math.min(hold.height || seen, seen) - height; y = 1 - (Math.max(top + 60, top + (end - top) * 0.55) / h) * 2; }
      else { x = s.id === 'drive' ? -0.2 : clamp((panel.width + (parseFloat(getComputedStyle(s.panel).left) || 0)) / w, 0, 0.46) * 0.8; if (s.id === 'yard') y = -0.1; }
      free[s.id] = query.has('foto') ? { x: 0, y: 0 } : { x, y };
    }
    // su un telefono molto basso o una finestra quadrata ci si allontana un poco invece di tagliare
    c.back = query.has('foto') ? 1 : c.tall ? Math.max(1, 0.5 / Math.max(0.42, c.aspect) * 0.94) : Math.max(1, 1.62 / c.aspect);
    tracks = Object.fromEntries(Object.entries(table).map(([name, keys]) => [name, new Track(keys.map(k => ({ ...k, u: u(k.in, k.at), x: k.x ?? free[k.in].x, y: k.y ?? free[k.in].y })), truckX)]));
    if (was !== c.tall && act) { ACTS[act].leave?.(c); act = null; } // da largo a stretto cambiano i posti: la scena si ridispone
  }
  let act = null;
  fit();
  new ResizeObserver(fit).observe(canvas);
  addEventListener('resize', fit); document.fonts?.ready.then(fit);

  // ---- premere e puntare ----
  const HIT = { truck: [2.2, 4, 10.4], person: [1, 1.9, 1], parcel: [1.7, 1.7, 1.7], Penguin: [0.7, 0.9, 0.7], Beware: [1.2, 1.1, 1.2], crate: [1.7, 1.9, 1.7] };
  const ray = new THREE.Raycaster(), box = new THREE.Box3(), inverse = new THREE.Matrix4(), local = new THREE.Ray(), point = new THREE.Vector3(), mouse = new THREE.Vector2();
  function under(x, y) {
    mouse.set(x / c.w * 2 - 1, 1 - y / c.h * 2); ray.setFromCamera(mouse, camera);
    let best = null, near = 1e9;
    const test = (name, object, [w, h, d]) => { if (!object?.visible) return; inverse.copy(object.matrixWorld).invert(); local.copy(ray.ray).applyMatrix4(inverse); box.min.set(-w / 2, 0, -d / 2); box.max.set(w / 2, h, d / 2); if (!local.intersectBox(box, point)) return; const away = point.applyMatrix4(object.matrixWorld).distanceTo(camera.position); if (away < near) { near = away; best = name; } };
    if (act === 'yard' || act === 'friends') { test('truck', cast.truck.scene, HIT.truck); for (const n of ACTS[act].people(c)) test(n, cast.people[n]?.scene, HIT.person); }
    if (act === 'yard') for (const n of ['Penguin', 'Beware']) test(n, cast.things[n], HIT[n]);
    if (act === 'parcels') test('parcel', c.set.pallet, HIT.parcel);
    if (act === 'get') test('crate', c.set.crate, HIT.crate);
    return best;
  }
  const bare = e => e.target === canvas || e.target === document.documentElement || e.target === document.body || e.target.classList?.contains('hold');
  let grip = null;
  addEventListener('pointermove', e => {
    if (e.pointerType === 'mouse') { c.pointer.x = e.clientX / innerWidth * 2 - 1; c.pointer.y = e.clientY / innerHeight * 2 - 1; c.pointer.at = bare(e) ? [e.clientX, e.clientY] : null; }
    if (grip && e.pointerId === grip.id) { const dx = e.clientX - grip.x; grip.far += Math.abs(dx); grip.x = e.clientX; grip.fast = grip.fast * 0.7 + dx / Math.max(4, e.timeStamp - grip.t) * 0.3; grip.t = e.timeStamp; parcels.drag(dx); }
  }, { passive: true });
  addEventListener('pointerdown', e => { if (act === 'parcels' && bare(e) && c.pointer.on !== false) { grip = { id: e.pointerId, x: e.clientX, x0: e.clientX, y0: e.clientY, t: e.timeStamp, far: 0, fast: 0 }; c.pointer.down = true; document.documentElement.style.cursor = 'grabbing'; } }, { passive: true });
  const drop = e => {
    if (!grip || e.pointerId !== grip.id) return;
    const g = grip; grip = null; c.pointer.down = false; document.documentElement.style.cursor = '';
    // un colpo deciso di dito cambia pacco, un trascinamento lento lo gira e basta
    if (e.type === 'pointerup' && e.pointerType !== 'mouse' && Math.abs(g.fast) > 0.55 && Math.abs(e.clientX - g.x0) > 34) tags.step(g.fast < 0 ? 1 : -1);
    if (g.far > 6) document.querySelector('.turn').classList.add('known');
  };
  addEventListener('pointerup', drop); addEventListener('pointercancel', drop);
  let pressed = null;
  addEventListener('pointerdown', e => { pressed = [e.clientX, e.clientY]; }, { passive: true, capture: true });
  addEventListener('click', e => {
    if (!bare(e) || !act || !loaded.has(act) || (pressed && Math.hypot(e.clientX - pressed[0], e.clientY - pressed[1]) > 12)) return;
    const name = under(e.clientX, e.clientY); if (!name) return;
    if (name === 'crate') { if (get.landed) emit('box'); } else ACTS[act].press?.(name, c);
  });
  on('parcel', () => { if (act === 'parcels') parcels.changed(c); });
  on('download', () => { get.unpack(c); });
  on('shared', () => { if (act === 'get') get.unpack(c); });
  const dance = document.querySelector('[data-dance]'); dance.hidden = false; dance.addEventListener('click', () => friends.start(c));
  on('trailer', yes => { c.trailer = yes; });

  // ---- una volta per passaggio, e solo andando avanti ----
  const cues = {};
  c.cue = (name, now, { volume, then } = {}) => { const key = act + name, was = cues[key]; cues[key] = now; if (now && was === false && !jumped && story.speed > 0) { sound.play(name, { volume }); then?.(); } };

  // ---- ogni immagine ----
  let turn = 0, seenAt = performance.now(), lastS = -1;
  const sunAt = new THREE.Vector3(), right = new THREE.Vector3(), over_ = new THREE.Vector3(), SUN = new THREE.Vector3(12, 13.2, 9.5), pixel = 28 / look.sun.shadow.mapSize.x;
  right.crossVectors(new THREE.Vector3(0, 1, 0), SUN).normalize(); over_.crossVectors(SUN, right).normalize();

  let saved = 0, jumped = true;
  function draw(time, step) {
    // sui telefoni a 120 al secondo se ne disegna una sì e una no: non si nota, e la batteria ringrazia
    saved += step; jumped ||= story.jumped;
    if (quality.touch && saved < 0.0105) return;
    const dt = Math.min(0.1, saved); saved = 0;
    const s = story, showing = s.id === 'trouble' && s.p >= TURN ? 'friends' : s.id;
    // la scena non c'è ancora: si vede la foto, e intanto si scarica questa prima delle altre
    if (!loaded.has(showing)) { canvas.classList.remove('ready'); showPhoto(); if (shutter.opened) queue(showing); pause(0.5); return; }
    if (s.covered || c.trailer) { pause(0.6); sound.drive(0, 1); return; }
    if (!shutter.opened) return;
    const p = showing === 'friends' && s.id === 'trouble' ? 0 : s.p;
    Object.assign(c, { time, moving: s.moving, u: s.u, blink: time % 0.86 < 0.45, p });
    if (act !== showing) {
      if (act) ACTS[act].leave?.(c);
      act = showing; ACTS[act].enter(c, p); pause(1.5);
      for (const k of Object.keys(cues)) if (k.startsWith(act)) delete cues[k];
      if (act === 'parcels') { moreParcels(); }
      queue(ORDER[Math.min(ORDER.length - 1, ORDER.indexOf(act) + 1)]);
    }
    ACTS[act].pose(p, c); ACTS[act].tick(time, dt, c); cast.update(dt);
    town.night(weather.dark); town.tint(weather.wet, weather.white);
    if (town.across) { town.across.visible = act === 'drive' && s.p > 0.3 && !quality.thin; town.end.visible = act !== 'yard' && act !== 'load'; }

    // camera
    const track = s.id === 'get' ? tracks.home : showing === 'friends' ? tracks.night : tracks.town, v = track.at(s.u);
    c.eye = (c.eye ?? 0) + ((quality.touch ? Math.sin(time * 0.45) * 0.7 : c.pointer.x) - (c.eye ?? 0)) * Math.min(1, dt * 2.6);
    c.head = (c.head ?? 0) + ((quality.touch ? Math.sin(time * 0.31) * 0.5 : -c.pointer.y) - (c.head ?? 0)) * Math.min(1, dt * 2.6);
    c.shake = Math.max(0, c.shake - dt * 2.4);
    const near = act === 'parcels' ? 0.3 : 1, big = act === 'parcels' ? (c.zoom = (c.zoom ?? 0) + ((BIG.includes(tags.names[tags.index]) ? 1 : 0) - (c.zoom ?? 0)) * Math.min(1, dt * 5)) * span(s.p, 0.12, 0.3) * (1 - span(s.p, 0.9, 1)) : 0;
    aim(camera, big ? [...v.slice(0, 4), v[4] + big * 0.12, ...v.slice(5)] : v, c.aspect, { sway: c.eye * 0.35 * near + Math.sin(time * 71) * 0.05 * c.shake ** 2, lift: c.head * 0.16 * near + Math.sin(time * 83) * 0.05 * c.shake ** 2, back: c.back * (1 + big * 0.34) });
    curtain.pose(s.id === 'trouble' ? span(s.p, 0.795, 0.872) : 0, s.id === 'trouble' ? span(s.p, 0.892, 1) : 0, time, weather.dark);
    weather.update(time, camera);

    // il sole segue la scena a passi di un puntino d'ombra, così i bordi non tremano
    const focus = act === 'drive' || (act === 'load' && s.p > 0.8) ? sunAt.set(cast.truck.scene.position.x + 1.5, 0, 0) : sunAt.set(v[3], 0, clamp(v[5], -3, 2));
    const a = Math.round(focus.dot(right) / pixel) * pixel - focus.dot(right), b = Math.round(focus.dot(over_) / pixel) * pixel - focus.dot(over_);
    focus.addScaledVector(right, a).addScaledVector(over_, b);
    look.sun.target.position.copy(focus); look.sun.position.copy(focus).add(SUN);

    // motore: solo quando il camion viaggia
    const go = Math.abs(cast.rate ?? 0); sound.drive(act === 'drive' || (act === 'load' && s.p > 0.84) || (act === 'parcels' && s.p < 0.11) ? clamp(0.45 + go / 40) : 0, 0.8 + clamp(go / 45) * 0.75);

    if (c.pointer.at && ++turn % 4 === 0) { c.pointer.over = under(...c.pointer.at); document.documentElement.style.cursor = grip ? 'grabbing' : c.pointer.over === 'parcel' ? 'grab' : c.pointer.over ? 'pointer' : ''; } else if (!c.pointer.at) c.pointer.over = null;

    look.update(time, camera, renderer);
    // un modello nuovo per volta, in un angolino di un pixel
    const next = fresh.shift();
    if (next) warm(next);
    renderer.shadowMap.needsUpdate = c.rich || (c.frame = (c.frame ?? 0) + 1) % 2 === 0 || jumped;
    renderer.render(world, camera);
    jumped = false;
    canvas.classList.add('ready');

    const now = performance.now(), ms = now - seenAt; seenAt = now;
    const say = watch(ms);
    if (say === 'lower') fit(); else if (say === 'photos') stop();
    meter?.(ms, renderer);
  }
  const eye2 = new THREE.PerspectiveCamera(60, 1, 0.1, 900);
  function warm(object) {
    const shown = world.children.map(o => [o, o.visible]), inside = [];
    for (const [o] of shown) o.visible = o.isLight || o === object || o === look.sun.target;
    object.traverse(o => { inside.push([o, o.frustumCulled]); o.frustumCulled = false; });
    let p = object; while (p && p !== world) { p.visible = true; p = p.parent; }
    eye2.position.set(0, 4, 40); eye2.lookAt(0, 0, 0); eye2.updateMatrixWorld();
    renderer.setScissorTest(true); renderer.setScissor(0, 0, 1, 1); renderer.setViewport(0, 0, 1, 1); renderer.shadowMap.needsUpdate = true;
    renderer.render(world, eye2);
    renderer.setScissorTest(false); renderer.setViewport(0, 0, c.w, c.h); renderer.setScissor(0, 0, c.w, c.h);
    for (const [o, v] of shown) o.visible = v;
    for (const [o, v] of inside) o.frustumCulled = v;
    pause(0.15);
  }

  let busy = null;
  function queue(id) {
    if (!id || loaded.has(id) || loading.has(id)) return;
    busy = bring(id).then(() => { busy = null; const after = ORDER[ORDER.indexOf(id) + 1]; if (after && !quality.touch) queue(after); }).catch(error => { console.warn('Scena non scaricata:', id, error); setTimeout(() => queue(id), 4000); });
  }
  function stop() { failed = true; canvas.classList.remove('ready'); drawWith(null); setTimeout(() => renderer.dispose(), 500); }
  canvas.addEventListener('webglcontextlost', e => { e.preventDefault(); stop(); });

  let meter = null;
  if (query.has('misure')) {
    const label = document.createElement('p'); label.style.cssText = 'position:fixed;z-index:9;right:6px;bottom:6px;margin:0;padding:5px 9px;font:13px/1.35 ui-monospace,monospace;background:#2A2230;color:#FFF5E1;white-space:pre;pointer-events:none'; document.body.append(label);
    const last = []; let shown = 0;
    meter = (ms, r) => { last.push(ms); if (last.length > 90) last.shift(); if (performance.now() - shown < 400) return; shown = performance.now(); const sorted = [...last].sort((a, b) => a - b), mid = sorted[sorted.length >> 1]; label.textContent = `${Math.round(1000 / mid)} al secondo · peggiore ${Math.round(sorted.at(-1))} ms\n${r.info.render.calls} disegni · ${Math.round(r.info.render.triangles / 1000)} mila triangoli\n${c.rich ? 'alta' : 'media'}, pixel ${density().toFixed(2)} · ${act} ${(story.p * 100).toFixed(0)}%`; };
    window.deliverit = { c, story, renderer, world, camera, look, loaded, fresh, quality, ACTS, get act() { return act; }, bring, moreParcels, fit };
  }

  await bring(first, count);
  counting = false; shutter.percent(1);
  await prepare();
  drawWith(draw);
  // si prepara tutto dietro alla saracinesca, poi si alza
  while (fresh.length) { warm(fresh.shift()); await new Promise(r => setTimeout(r)); }
  const covered = story.past || (story.id === 'get' && story.p < 0.02);
  shutter.open(covered ? 0 : 1);
  fresh.push(weather.drops, c.set.beam, c.set.cone, c.set.flash, town.bulbs, c.blast.crowd.group, curtain.crowd.group, c.set.confetti, c.set.party, c.set.crate, c.set.pallet);
  queue(ORDER[ORDER.indexOf(first) + 1]);
}
