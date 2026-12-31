// Scena 1, il piazzale. Tutti vivono da soli; scorrendo, i corrieri si avviano verso il retro del camion.
import { DEG, span } from '../pieces.js';
import { YARD } from '../route.js';
import { Path, walk } from '../walk.js';

export const COS = Math.cos(YARD.yaw), SIN = Math.sin(YARD.yaw);
/** Dai metri del camion fermo nel piazzale a quelli del mondo: x a sinistra di chi guida, z in avanti. */
export const L = (x, y, z) => [YARD.x + x * COS + z * SIN, y, YARD.z - x * SIN + z * COS];
export const SPOTS = {
  wide: { box: [3.5, 3.0, 10], letter: [4.9, 1.6, -12], cone: [1.7, 3.8, 18], gift: [-4.9, 2.9, 30], Penguin: [-3.3, 3.9, 20], Beware: [-6.9, 1.4, 24] },
  tall: { box: [7.4, 1.0, 44], letter: [7.2, -2.6, 58], gift: [4.4, 3.4, 40], Penguin: [6.6, 2.9, 42], Beware: [-1.5, 3.5, 36] }
};
const REST = { box: 'idle', letter: 'idle', cone: 'stand', gift: 'stand' }, GESTURES = { box: ['hello', 'hello', 'thumb'], letter: ['clap', 'hello'], cone: ['there', 'laugh'], gift: ['thumb', 'hello', 'clap'] };

export const yard = {
  people: c => c.rich && !c.tall ? ['box', 'letter', 'cone', 'gift'] : ['box', 'letter', 'gift'],
  things: () => ['Penguin', 'Beware'],
  enter(c) {
    c.cast.show({ people: this.people(c), things: this.things() });
    this.spots = c.tall ? SPOTS.tall : SPOTS.wide;
    this.ways = Object.fromEntries(['box', 'letter', 'cone'].filter(n => this.spots[n]).map(n => [n, new Path([[this.spots[n][0], 0, this.spots[n][1]], L(-0.4, 0, 7.0), L(2.6, 0, 7.2), L(3.6, 0, 4), L(2.9, 0, -2.2)])]));
    for (const [name, [x, z, yaw]] of Object.entries(this.spots)) {
      if (c.cast.people[name]) c.cast.put(name, x, z, yaw * DEG);
      const t = c.cast.things[name]; if (t) { t.position.set(x, 0, z); t.rotation.set(0, yaw * DEG, 0); }
    }
    c.cast.act('box', 'idle'); c.cast.act('letter', 'cheer'); c.cast.act('cone', 'disco'); c.cast.act('gift', 'stand');
    c.cast.people.box.next = 0.5; c.cast.people.gift.next = 1.6; c.cast.people.letter.next = 5; this.party = 6;
    this.eyes ??= c.eyesOf(c.cast.things.Beware);
    this.shake = this.hop = 0;
  },
  pose(p, c) {
    c.weather.set('day'); c.town.show('yard', 'street');
    c.cast.park(YARD.x, YARD.z, YARD.yaw);
    // passano davanti al muso e spariscono dietro al camion: da lì, nella scena dopo, escono con i pacchi
    this.gone = {};
    for (const [name, from] of [['letter', 0.3], ['box', 0.4], ['cone', 0.46]]) {
      const a = c.cast.people[name], way = this.ways[name]; if (!a?.scene.visible || !way) continue;
      const d = way.length * span(p, from, 0.98); this.gone[name] = d > 0;
      if (d > 0) walk(a, way, d, { clip: 'run', rest: REST[name], moving: c.moving });
      else { const [x, z, yaw] = this.spots[name]; a.scene.position.set(x, 0, z); a.scene.rotation.y = yaw * DEG; }
    }
  },
  tick(time, dt, c) {
    const { cast } = c;
    cast.springs(time, dt);
    this.party -= dt;
    for (const name of this.people(c)) {
      if (this.gone?.[name]) continue;
      if (name === 'cone' && this.party > 0) cast.act('cone', 'disco'); else if (name === 'letter' && this.party > 2) cast.act('letter', 'cheer');
      else cast.live(name, REST[name], GESTURES[name], dt, name === 'box' ? 7 : 9);
    }
    // il pinguino si guarda intorno, la cassa ogni tanto sbircia
    const g = cast.things.Penguin, b = cast.things.Beware, [px, pz, pyaw] = this.spots.Penguin, [bx, bz, byaw] = this.spots.Beware;
    this.hop = Math.max(0, this.hop - dt); this.shake = Math.max(0, this.shake - dt);
    g.position.set(px, Math.abs(Math.sin(this.hop * 7.85)) * 0.32 * Math.min(1, this.hop * 2), pz);
    g.rotation.set(0, pyaw * DEG + Math.sin(time * 0.7) * 0.5, Math.sin(time * 3.1) * 0.05);
    const peek = Math.max(this.shake > 0 ? 1 : 0, Math.max(0, Math.sin(time * 0.9) - 0.86) * 5);
    b.position.set(bx + Math.sin(time * 47) * 0.018 * Math.min(1, this.shake * 2), 0, bz); b.rotation.set(0, byaw * DEG + Math.sin(time * 41) * 0.03 * Math.min(1, this.shake * 2), 0);
    this.eyes(1 + peek * 0.45);
  },
  press(name, c) {
    if (name === 'truck') { c.cast.push = 0.075; c.sound.play('horn'); }
    else if (name === 'Penguin') { this.hop = 0.8; c.sound.play('pop', { volume: 0.5 }); }
    else if (name === 'Beware') { this.shake = 1.1; c.sound.play('box'); }
    else { const all = ['hello', 'thumb', 'clap', 'laugh', 'jump', 'no']; this.party = 0; c.cast.gesture(name, all[Math.floor(Math.random() * all.length)], REST[name]); c.sound.hello(); }
  }
};
