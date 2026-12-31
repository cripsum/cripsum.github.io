// Scena 4, i pacchi: uno alla volta sul bancale, si gira con il dito. Ognuno ha il suo piccolo gesto.
import { DEG, clamp, over, span } from '../pieces.js';
import { SQUARE, STOP, place, steering } from '../route.js';
import { Path, walk } from '../walk.js';

export const BIG = ['Piano', 'Octopus', 'Beware', 'Mannequin', 'Mirror'];
export const SPOT = { letter: [SQUARE + 2.5, -2.0], crate: [SQUARE - 2.7, -2.3] };
const ramp = (lane, to) => new Path([[STOP - 2.6, 1.0, -3 + lane], [STOP - 4.62, 1.0, -3 + lane], [STOP - 7.0, 0.02, -3 + lane], ...to]);
const DOWN = { letter: ramp(0.45, [[SPOT.letter[0], 0, SPOT.letter[1]]]), crate: ramp(-0.45, [[SQUARE + 1.8, 0, -4.2], [SPOT.crate[0], 0, SPOT.crate[1]]]) };

export const parcels = {
  people: c => c.rich ? ['letter', 'crate'] : [],
  things: () => [],
  enter(c) {
    const { cast } = c;
    cast.show({ people: ['box', 'cone', ...this.people(c)] });
    cast.seat('box', 'drive'); cast.seat('cone', 'ride');
    c.set.pallet.visible = true;
    this.slots = {}; this.since = 0; this.poke = 0; this.turn = 0; this.push = 0;
  },
  leave(c) { c.set.pallet.visible = false; this.reset(c); },
  reset(c) { for (const n of c.tags.names) { const t = c.cast.things[n]; if (t) { t.scale.setScalar(1); t.rotation.set(0, 0, 0); } } this.eyes?.(1); },
  pose(p, c) {
    const { cast } = c, s = c.travel(c.u), at = place(s);
    c.town.show('street'); c.weather.set('day');
    cast.park(at.x, at.z, at.yaw, { metres: s, steer: steering(at.bend) });
    cast.lamp('Brake', p < 0.13);
    cast.door('RearDoor', over(p, 0.115, 0.19)); cast.door('Ramp', over(p, 0.16, 0.24));
    for (const n of this.people(c)) { const a = cast.people[n], d = DOWN[n].length * span(p, n === 'letter' ? 0.2 : 0.26, n === 'letter' ? 0.38 : 0.5); a.scene.visible = p > 0.19; walk(a, DOWN[n], d, { moving: c.moving, rest: n === 'letter' ? 'idle' : 'stand' }); if (d >= DOWN[n].length) a.scene.rotation.y = Math.atan2(SQUARE - a.scene.position.x, 1.6 - a.scene.position.z); }
    this.there = p > 0.05;
    c.cue('engine-stop', p > 0.11); c.cue('door-open', p > 0.12); c.cue('box', p > 0.24);
  },
  tick(time, dt, c) {
    const { cast, tags } = c;
    cast.springs(time, dt, { on: c.story.p < 0.11 });
    this.since += dt; this.poke = Math.max(0, this.poke - dt);
    this.turn += this.push * dt; this.push *= Math.exp(-dt * 3.2);
    const n = tags.names.length;
    tags.names.forEach((name, i) => {
      const t = cast.things[name]; if (!t) return;
      let to = i - tags.index; if (to > n / 2) to -= n; if (to < -n / 2) to += n;
      to = this.there ? clamp(to, -2, 2) : 2;
      const was = this.slots[name] ?? (to === 0 ? 1.7 : to), now = this.slots[name] = Math.abs(to - was) < 0.002 ? to : was + (to - was) * (1 - Math.exp(-dt * 8.5)), away = Math.abs(now);
      t.visible = away < 1.6 && (away < 0.98 || c.rich);
      if (!t.visible) return;
      const k = Math.min(1, away), side = Math.sign(now), hop = Math.sin(Math.PI * k) * 0.55;
      t.position.set(SQUARE + side * k * 2.35 + (away > 1 ? side * (away - 1) * 1.5 : 0), 0.2 * (1 - k) + hop, 1.6 - k * 1.25);
      t.scale.setScalar(away > 1 ? Math.max(0.001, 1 - (away - 1) / 0.6) : 1);
      t.rotation.set(0, k * side * -0.5 + (1 - k) * (0.28 + this.turn) + away * 2.2, 0);
      if (k < 0.3) this.gesture(name, t, time, 1 - k / 0.3, c);
    });
  },
  /** Il carattere di ognuno. */
  gesture(name, t, time, k, c) {
    const s = this.since, poke = this.poke;
    if (name === 'Cactus') { const back = Math.sin(clamp(poke / 1.2) * Math.PI); t.position.z -= back * 0.32 * k; t.rotation.x = -back * 0.16 * k; }
    else if (name === 'Ticking') { const beat = (time * 1.6) % 1; t.rotation.z = Math.sin(time * 1.6 * Math.PI) * 0.045 * k; t.scale.setScalar(1 + Math.max(0, 0.2 - beat) * 0.22 * k); if (beat < this.beat && k > 0.9) c.sound.play('click', { volume: 0.35 }); this.beat = beat; }
    else if (name === 'Mannequin') { const seen = c.pointer.over === 'parcel' || c.pointer.down; if (!seen) this.sly = (this.sly ?? 0) + (Math.sin(time * 0.5) * 1.1 - (this.sly ?? 0)) * 0.02; t.rotation.y += (this.sly ?? 0) * k; }
    else if (name === 'Superball') { const b = Math.abs(Math.sin(time * 3.3)); t.position.y += b * 0.62 * k; const q = Math.max(0, 0.12 - b) * 1.6 * k; t.scale.set(1 + q, 1 - q, 1 + q); }
    else if (name === 'Egg') { t.rotation.z = Math.sin(time * 2.2) * 0.13 * k * (0.5 + 0.5 * Math.sin(time * 0.6)); if (poke > 0) t.position.x += Math.sin(time * 50) * 0.02; }
    else if (name === 'Goose') { const y = Math.max(0, Math.sin(time * 1.1)) * 0.1 * k + poke * 0.1; t.scale.set(1 - y * 0.4, 1 + y, 1 - y * 0.4); t.rotation.y += Math.sin(time * 0.8) * 0.35 * k; }
    else if (name === 'Beware') { this.eyes ??= c.eyesOf(t); this.eyes(1 + 0.45 * Math.max(clamp(poke), clamp(Math.sin(time * 0.9) * 5 - 4))); const j = clamp(poke) + (Math.sin(time * 0.9) > 0.96 ? 0.5 : 0); t.position.x += Math.sin(time * 47) * 0.018 * j; t.rotation.z = Math.sin(time * 41) * 0.02 * j; }
    else if (name === 'Disco') t.rotation.y += time * 0.8;
    else if (name === 'Chandelier') t.rotation.z = Math.sin(time * 1.9) * 0.09 * k;
    else if (name === 'Penguin') { t.position.y += Math.abs(Math.sin(time * 5)) * 0.1 * k * (poke > 0 || Math.sin(time * 0.8) > 0.4 ? 1 : 0); t.rotation.z = Math.sin(time * 2.5) * 0.05; }
    else if (name === 'Slime') { const q = Math.sin(time * 3) * 0.06 * k + Math.sin(time * 14) * 0.08 * clamp(poke); t.scale.set(1 + q, 1 - q, 1 + q); }
    else if (name === 'Rocket') { const j = 0.3 + clamp(poke) * 1.4; t.position.x += Math.sin(time * 61) * 0.006 * j; t.position.y += clamp(poke) * 0.12; }
    else if (name === 'Octopus') { const q = Math.sin(time * 1.7) * 0.035 * k; t.scale.set(1 + q, 1 - q, 1 + q); }
    else if (name === 'Melon') t.rotation.z = Math.sin(time * 1.5) * 0.1 * k;
    else t.position.y += Math.max(0, Math.sin(clamp(poke / 1.2) * Math.PI)) * 0.12;
  },
  changed(c) { this.since = 0; this.poke = 0; this.turn = 0; this.push = 0; c.sound.play('pop', { volume: 0.45 }); },
  drag(dx) { this.turn += dx * 0.011; this.push = dx * 0.4; },
  press(name, c) { if (name === 'parcel') { this.poke = 1.2; c.sound.play('box', { volume: 0.5 }); } }
};
