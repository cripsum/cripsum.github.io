// Quanto corre la camera, scena per scena:  node tests/camera.mjs
import { Track } from '../src/camera.js';
import { WIDE, TALL } from '../src/shots.js';
import { journey, place } from '../src/route.js';
for (const [name, T, len] of [['computer', WIDE, { yard: 1.1, load: 3.2, drive: 4.2, parcels: 1.7, trouble: 2.4, friends: 1.7, get: 1.9 }], ['telefono', TALL, { yard: 1, load: 3, drive: 3.7, parcels: 1.5, trouble: 2.2, friends: 1.6, get: 1.7 }]]) {
  const begin = {}; let b = 0; for (const k in len) { begin[k] = b; b += len[k]; } const u = (i, a) => begin[i] + a * len[i], travel = journey(u('load', 0.84), u('parcels', 0.11)), truck = v => place(travel(v)).x;
  for (const [part, keys] of Object.entries(T)) { const t = new Track(keys.map(k => ({ x: 0, y: 0, ...k, u: u(k.in, k.at) })), truck), a = u(keys[0].in, keys[0].at), z = u(keys.at(-1).in, keys.at(-1).at), top = []; let last = null; for (let v = a; v <= z; v += 0.02) { const o = [...t.at(v)], x = truck(v); if (last) top.push([Math.hypot(o[0] - x - last[0], o[1] - last[1], o[2] - last[2]) / 0.02, v]); last = [o[0] - x, o[1], o[2]]; } top.sort((p, q) => q[0] - p[0]); const w = v => { const k = Object.keys(len).findLast(k => begin[k] <= v); return k + ' ' + ((v - begin[k]) / len[k]).toFixed(2); }; console.log(name, part, 'più svelta', top[0][0].toFixed(0), 'm per schermo a', w(top[0][1])); }
}
