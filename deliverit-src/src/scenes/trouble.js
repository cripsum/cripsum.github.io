// Scena 5, il guaio: si scorre fino al botto, che poi va da solo. Tornando sopra al punto del botto si riavvolge in fretta.
import { DEG, clamp, ease, lerp, luck, over, pop, span } from '../pieces.js';
import { SQUARE, STOP } from '../route.js';
import { Path, walk } from '../walk.js';
import { SPOT } from './parcels.js';

export const BANG = 0.6, TURN = 0.882; // il botto; il punto in cui, dietro al fumo, si diventa la notte degli amici
const FULL = 3.4, dice = luck(99);
const FLY = ['Vase', 'Melon', 'Pizzas', 'Penguin', 'Superball', 'Cake', 'Egg', 'Goose', 'Rocket', 'Fishbowl'];
const TO = [[-3.6, 3.4], [3.4, 4.0], [-1.6, 5.0], [1.7, 3.0], [-5.4, 1.4], [5.4, 2.6], [-2.4, 1.6], [0.4, 5.6], [4.2, 0.8], [-4.4, 4.9]].map(([x, z], i) => ({ x, z, high: 2.8 + dice() * 2.4, wait: 0.12 + dice() * 0.12, last: 0.95 + dice() * 0.35, spin: (dice() - 0.5) * 14, lie: i % 2 ? 0 : 1 }));
const run = (x, z, x2, z2) => new Path([[SQUARE + x, 0, z], [SQUARE + x2, 0, z2]]);
const WAYS = {
  wide: { run: { gift: run(3.6, 3.6, 5.4, 5.0), crate: run(SPOT.crate[0] - SQUARE, SPOT.crate[1], -4.6, -1.6), box: run(-1.9, 3.5, -2.2, 5.0), letter: run(SPOT.letter[0] - SQUARE, SPOT.letter[1], 4.2, 0.6) }, land: { gift: [1.5, 0.5], crate: [-1.2, 0.4], box: [-0.5, 0.9], letter: [1.3, 1.4] } },
  tall: { run: { gift: run(2.5, 3.5, 3.9, 4.7), box: run(-1.3, 3.5, 0.2, 5.4), letter: run(2.3, -0.9, 3.5, 0.6) }, land: { gift: [1.2, 0.5], box: [0.5, 0.8], letter: [0.9, 1.2] } }
};

export const trouble = {
  people: c => c.rich && !c.tall ? ['box', 'letter', 'gift', 'crate'] : ['box', 'letter', 'gift'],
  things: c => ['Ticking', ...FLY.slice(0, c.rich ? 10 : 4)],
  enter(c, p) {
    c.cast.show({ people: this.people(c) });
    c.set.pallet.visible = true;
    this.ways = WAYS[c.tall ? 'tall' : 'wide'];
    this.bang = p >= BANG ? FULL : 0; this.phase = 0; this.beat = 1; this.done = this.bang > 0; this.old = c.tags.names[c.tags.index];
    for (const a of Object.values(c.cast.people)) a.after = null;
  },
  leave(c) { c.set.pallet.visible = false; c.set.flash.power = 0; c.blast.pose(0, 0); this.reset(c); },
  reset(c) { for (const n of this.things(c)) { const t = c.cast.things[n]; if (t) { t.scale.setScalar(1); t.rotation.set(0, 0, 0); } } c.cast.truck.scene.position.y = 0; },
  pose(p, c) {
    const { cast } = c, t = this.bang;
    c.town.show('street');
    if (p < 0.8) c.weather.set('day'); else c.weather.set('day', 'night', over(p, 0.8, 0.96), lerp(1.09, 1.62, over(p, 0.8, 0.96)));
    // il camion si alza e si corica su un fianco
    const k = span(t, 0.16, 1.02), fall = k < 1 ? k * k * (1.6 - 0.6 * k) : 1, tilt = (fall + Math.sin(span(t, 1.02, 1.5) * Math.PI) * -0.045) * Math.PI / 2, hop = Math.sin(k * Math.PI) * 1.5;
    cast.park(STOP, -3, Math.PI / 2, { jump: true });
    // e finisce con il muso verso di noi, così si riconosce anche coricato
    const swing = ease(k); cast.truck.scene.rotation.set(0, (90 - (c.tall ? 108 : 92) * swing) * DEG, tilt); cast.truck.scene.position.set(STOP - 2.0 * swing, 1.99 * Math.sin(tilt) + hop, -3 - 1.7 * swing);
    cast.door('RearDoor', 1); cast.door('Ramp', 1 - over(t, 0.1, 0.3));

    const swap = over(p, 0.01, 0.075), tick = cast.lay('Ticking'), burst = t > 0.1;
    if (tick) {
      const swell = span(t, 0, 0.1), hurry = over(p, 0.1, 0.58);
      tick.visible = swap > 0.02 && !burst;
      tick.position.set(SQUARE + (1 - swap) * 1.9, 0.2 + Math.sin(swap * Math.PI) * 0.6, 1.6); tick.rotation.set(0, 0.25 + (1 - swap) * 2, Math.sin(this.phase * Math.PI) * (0.05 + hurry * 0.07));
      tick.scale.setScalar(1 + swell * 0.7 + Math.max(0, 0.22 - this.phase % 1) * (0.2 + hurry * 0.5));
    }
    // i pacchi in volo; prima del botto si vede solo quello che era sul bancale, che salta giù
    this.things(c).slice(1).forEach((name, i) => {
      const o = cast.lay(name), a = TO[i]; if (!o) return;
      const f = span(t, a.wait, a.wait + a.last), again = span(t, a.wait + a.last, a.wait + a.last + 0.32), spin = a.spin * (1 - (1 - f) ** 1.6);
      o.visible = burst;
      o.scale.setScalar(Math.min(1, 0.4 + f * 2));
      o.position.set(SQUARE + a.x * (0.12 + f * 0.8 + again * 0.08), Math.sin(f * Math.PI) * a.high + 0.4 * (1 - f) + Math.sin(again * Math.PI) * 0.25 + (a.lie ? 0.24 * f : 0), 1.2 + (a.z - 1.2) * (f * 0.92 + again * 0.08));
      o.rotation.set(a.lie ? spin * 0.6 * (1 - f) + 88 * DEG * f : spin * (1 - f), a.x * 1.7 + spin * 0.4, spin * 0.5 * (1 - f));
    });
    const old = this.old !== 'Ticking' && cast.things[this.old];
    if (old && !burst && swap < 1) { cast.lay(this.old); old.position.set(SQUARE - swap * 1.6, 0.2 + Math.sin(swap * Math.PI) * 0.7 - swap * 0.2, 1.6); old.rotation.set(0, 0.28 - swap * 2, 0); old.scale.setScalar(Math.max(0.001, 1 - swap ** 3)); }
    else if (old && !burst) old.visible = false;

    // chi guarda si spaventa, scappa, ruzzola, si rialza
    for (const name of this.people(c)) {
      const a = cast.people[name], path = this.ways.run[name], bold = name === 'box' || name === 'letter', from = bold ? 0.5 : 0.4, here = path.spot(0), facing = Math.atan2(SQUARE - here[0], 1.6 - here[2]);
      if (t <= 0.14) {
        a.after = null;
        const d = path.length * span(p, from, BANG);
        if (p < 0.24) { cast.put(name, here[0], here[2], facing); a.play(name === 'box' ? 'idle' : 'stand'); }
        else walk(a, path, d, { clip: 'run', rest: 'shock', moving: c.moving, face: d <= 0.02 ? facing : undefined });
      } else {
        const d = path.at(path.length * span(Math.max(p, BANG), from, BANG)), k2 = 1 - (1 - span(t, 0.14, 0.85)) ** 2, [lx, lz] = this.ways.land[name];
        a.scene.position.set(d.x + lx * k2, Math.sin(span(t, 0.14, 0.7) * Math.PI) * 0.75, d.z + lz * k2);
        a.scene.rotation.set(0, d.yaw + k2 * 0.5, 0);
        if (t < 2.95) { a.after = null; a.play('tumble', { fade: 0.08, speed: 0 }); a.current.timeScale = 0; a.current.time = clamp(t - 0.12, 0, 2.79); }
        else { a.after ??= { letter: 'no', gift: 'laugh', box: 'laugh', crate: 'no' }[name]; a.play(a.after, { fade: 0.3 }); a.scene.rotation.y = lerp(d.yaw + 0.5, 0.2, 1); }
      }
    }
    const f = c.set.flash; f.position.set(SQUARE, 0.7, 1.6); f.scale.setScalar(0.4 + 4.6 * ease(span(t, 0.08, 0.34))); f.power = t > 0.08 ? 0.85 * (1 - span(t, 0.12, 0.42)) : 0;
    c.blast.pose(t, c.time);
  },
  tick(time, dt, c) {
    const p = c.story.p, hurry = over(p, 0.08, BANG), before = this.phase;
    this.phase += dt * lerp(1.3, 7, hurry * hurry);
    if (this.bang === 0 && p > 0.05 && Math.floor(before) !== Math.floor(this.phase)) c.sound.play('click', { volume: 0.5, rate: 1 + hurry * 0.5 });
    if (p >= BANG) this.bang = Math.min(FULL, this.bang + dt); else this.bang = Math.max(0, this.bang - dt * 4);
    if (this.bang > 0.08 && !this.done && p >= BANG) { this.done = true; c.sound.play('boom'); c.sound.play('crack', { volume: 0.6, wait: 0.55 }); c.shake = 1; }
    if (this.bang === 0) this.done = false;
    c.cast.springs(time, dt, { on: false });
  }
};
export { pop };
