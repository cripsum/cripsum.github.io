// Scena 8, la consegna: il camion arriva in retromarcia, la scatola scende, il cliente esulta. Dentro alla scatola c'è il gioco.
import { DEG, over, span } from '../pieces.js';
import { HOME } from '../route.js';
import { Path, walk } from '../walk.js';

const AT = HOME + 6.4, Z = -1;
const BOX = new Path([[AT - 2.6, 1.0, Z], [AT - 4.62, 1.0, Z], [AT - 7.0, 0.02, Z], [HOME - 2.0, 0, -0.3], [HOME - 3.3, 0, 1.0]]);
const FAR = new Path([[HOME - 7.9, 0, -15.5], [HOME - 7.4, 0, -11], [HOME - 5.6, 0, -4.5], [HOME - 5.0, 0, -0.5]]);
const NEAR = new Path([[HOME - 8.1, 0, -15.5], [HOME - 7.6, 0, -11], [HOME - 5.9, 0, -5], [HOME - 4.5, 0, -0.7]]);
const SPOTS = { wide: { box: [-1.3, 1.9, -18], letter: [-0.1, 0.9, -28], cone: [1.5, 2.3, -30] }, tall: { box: [-2.0, -0.1, -14], letter: [-1.35, -0.9, -22] } };

export const get = {
  open: 0,
  people: c => c.rich ? ['cactus', 'box', 'letter', 'cone'] : ['cactus', 'box', 'letter'],
  things: () => [],
  enter(c) { c.cast.show({ people: this.people(c) }); c.set.crate.visible = true; c.town.show('home'); c.weather.set('day'); for (const n of ['box', 'letter']) c.cast.people[n].at = null; this.happy = 0; },
  leave(c) { c.set.crate.visible = c.set.confetti.visible = false; },
  pose(p, c) {
    const { cast, set } = c;
    c.town.show('home'); c.weather.set('day');
    const back = 15 * (1 - span(p, 0, 0.32)) ** 2;
    cast.park(AT + back, Z, Math.PI / 2, { metres: back });
    cast.lamp('Reverse', p < 0.31); cast.lamp('Brake', p > 0.27 && p < 0.4);
    cast.door('RearDoor', over(p, 0.32, 0.42)); cast.door('Ramp', over(p, 0.38, 0.47));
    const d = BOX.length * span(p, 0.47, 0.68), at = BOX.at(d), tail = BOX.at(Math.min(d + 0.8, BOX.length)), slope = d < BOX.length - 0.9 ? Math.atan2(at.y - tail.y, 0.8) : 0;
    this.landed = p >= 0.68;
    set.crate.position.set(at.x, at.y, at.z); set.crate.rotation.set(0, over(p, 0.56, 0.68) * 12 * DEG, slope * 0.95, 'YXZ');
    set.confetti.position.set(at.x, 0, at.z);
    // i due che la spingono, poi si mettono di fianco
    const spots = c.tall ? SPOTS.tall : SPOTS.wide;
    for (const [n, lane] of [['box', 0.42], ['letter', -0.42]]) {
      const a = cast.people[n], push = Math.max(0, d - 1.25), behind = BOX.at(push), k = over(p, 0.68, 0.76), [x, z, yaw] = spots[n];
      if (d - 1.25 < 0) behind.x += 1.25 - d;
      walk(a, BOX, Math.max(0.03, push), { clip: 'carry_walk', rest: this.landed ? 'idle' : 'carry', moving: c.moving && !this.landed && p > 0.47 });
      a.scene.position.set(behind.x + (HOME + x - behind.x) * k, behind.y * (1 - k), behind.z + lane * (1 - k) + (z - behind.z) * k);
      a.scene.rotation.set(0, -Math.PI / 2 * (1 - k) + yaw * DEG * k, 0);
    }
    if (cast.people.cone) { const [x, z, yaw] = SPOTS.wide.cone; cast.put('cone', HOME + x, z, yaw * DEG); cast.people.cone.scene.visible = p > 0.3; }
    const CUSTOMER = c.tall ? NEAR : FAR, go = CUSTOMER.length * span(p, 0.36, 0.66), who = cast.people.cactus;
    who.scene.visible = p > 0.3;
    walk(who, CUSTOMER, go, { rest: 'idle', moving: c.moving });
    if (go >= CUSTOMER.length) who.scene.rotation.y = 42 * DEG;
    this.ready = over(p, 0.69, 0.75);
    c.cue('door-open', p > 0.33); c.cue('box', p > 0.46); c.cue('ding', p > 0.69);
  },
  tick(time, dt, c) {
    const { cast, set } = c;
    cast.springs(time, dt, { on: c.story.p < 0.45 });
    if (this.open > 0 && this.landed) this.open += dt;
    set.box(this.landed ? this.open : 0, this.landed && c.story.p > 0.69 ? this.ready : 0, time);
    set.toss(this.landed ? this.open : 0);
    const joy = this.landed && this.open > 0 && this.open < 9;
    if (cast.people.cone) joy ? cast.act('cone', 'cheer') : cast.live('cone', 'idle', ['hello', 'clap', 'there'], dt, 6);
    if (c.story.p < 0.76) { this.happy = 0; return; }
    this.happy += dt;
    if (joy) for (const n of ['cactus', 'box', 'letter']) cast.act(n, 'cheer');
    else { const a = cast.people.cactus; if (this.happy < 2.7) a.play('clap'); else a.play(this.happy % 14 < 7 ? 'cheer' : 'idle'); cast.live('box', this.happy < 5 ? 'cheer' : 'idle', ['hello', 'thumb'], dt, 6); cast.live('letter', 'idle', ['thumb', 'clap'], dt, 5); }
  },
  /** Premuto il pulsante: il download è già partito per conto suo, qui si festeggia. */
  unpack(c) { this.open = 0.001; c.sound.play('box'); c.sound.play('pop', { wait: 0.15 }); c.sound.play('cheer', { wait: 0.25, volume: 0.7 }); }
};
