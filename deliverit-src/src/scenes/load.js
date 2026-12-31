// Scena 2, si carica. Tutto è a metri e in funzione di un numero solo: riavvolgendo torna indietro da solo.
import * as THREE from 'three';
import { DEG, clamp, over, span, lerp } from '../pieces.js';
import { place, steering } from '../route.js';
import { COS, L, SIN, SPOTS } from './yard.js';
import { Path, walk } from '../walk.js';

const DECK = 1.0, TOP = -4.62, FOOT = -7.0; // pianale, attacco e punta della rampa (misurati sul modello aperto)
const line = (...points) => new Path(points.map(p => L(...p)));

const up = (x, end) => line([2.9, 0, -2.2], [2.6, 0, -6], [x + 0.5, 0, -8.4], [x, 0, -7.6], [x, 0.02, FOOT], [x, DECK, TOP], [x, DECK, end]);
const PATHS = {
  box: up(-0.55, 0.6), letter: up(0.45, -0.4), crate: up(-0.1, -2.6),
  cone: line([2.9, 0, -2.2], [2.6, 0, -6], [1.0, 0, -8.6], [0.45, 0, -7.7], [0.45, 0.02, FOOT], [0.45, 0.62, -5.55]),
  chase: line([0.45, 0.62, -5.55], [0.5, 0.02, FOOT], [0.2, 0, -8.6], [-0.6, 0, -10.6]),
  away: line([-0.6, 0, -10.6], [1.6, 0, -9.6], [3.1, 0, -6.4], [3.1, 0, 2.4])
};
const MELON = line([0.45, 1.5, -5.55], [0.5, 0.7, -6.2], [0.5, 0.0, -7.3], [0.1, 0, -9.0], [-0.65, 0, -11.2]);

export const load = {
  people: c => c.rich ? ['box', 'letter', 'cone', 'gift', 'crate'] : ['box', 'cone', 'gift', 'crate'],
  things: c => c.rich ? ['Vase', 'Cake', 'Melon', 'Piano', 'Penguin', 'Beware'] : ['Vase', 'Melon', 'Piano', 'Penguin', 'Beware'],
  enter(c) {
    const { cast } = c;
    cast.show({ people: this.people(c), things: [] });
    const spots = c.tall ? SPOTS.tall : SPOTS.wide; this.gift = spots.gift; this.pet = spots.Penguin; this.chest = spots.Beware;
    for (const [name, [x, z, yaw]] of [['Penguin', this.pet], ['Beware', this.chest]]) { const t = cast.lay(name); if (t) { t.position.set(x, 0, z); t.rotation.set(0, yaw * DEG, 0); } }
    cast.people.gift.next = 1;
  },
  pose(p, c) {
    const { cast } = c, moving = c.moving;
    c.weather.set('day'); c.town.show('yard', 'street');
    const s = c.travel(c.u), at = place(s), driving = s > 0.01;
    cast.park(at.x, at.z, at.yaw, { metres: s, steer: steering(at.bend) * (driving ? 1 : 0) + over(p, 0.8, 0.86) * 0 });
    cast.door('RearDoor', over(p, 0.12, 0.23) * (1 - over(p, 0.79, 0.832)));
    cast.door('Ramp', over(p, 0.2, 0.31) * (1 - over(p, 0.7, 0.8)));
    this.weight = 0.03 * over(p, 0.44, 0.5) + 0.02 * over(p, 0.6, 0.66);

    // chi sale: spunta da dietro al camion con il suo pacco e va dentro
    const climb = (name, thing, from, to, clip = 'carry_walk') => {
      const a = cast.people[name]; if (!a) return;
      const path = PATHS[name], d = path.length * span(p, from, to);
      a.scene.visible = p > from && !(name === 'box' && p > 0.82);
      if (thing) { if (a.scene.visible) cast.carry(name, thing); else cast.lay(thing, false); }
      walk(a, path, d, { clip, rest: thing ? 'carry' : 'idle', moving });
      return d;
    };
    if (p < 0.825) climb('box', 'Vase', 0.24, 0.5); else { cast.lay('Vase', false); cast.people.box.scene.visible = true; cast.seat('box', 'drive'); }
    climb('letter', 'Cake', 0.31, 0.57);

    // il pianoforte: crate lo spinge, piano
    const piano = cast.things.Piano, d = PATHS.crate.length * span(p, 0.38, 0.69), crate = cast.people.crate;
    crate.scene.visible = piano.visible = p > 0.38;
    walk(crate, PATHS.crate, d, { clip: 'carry_walk', rest: 'carry', moving });
    const ahead = PATHS.crate.at(Math.min(d + 0.66, PATHS.crate.length)), over_ = Math.max(0, d + 0.66 - PATHS.crate.length), yaw = PATHS.crate.at(d + 0.4).yaw;
    piano.position.set(ahead.x + Math.sin(yaw) * over_, ahead.y, ahead.z + Math.cos(yaw) * over_);
    const slope = Math.atan2(PATHS.crate.at(d + 1).y - PATHS.crate.at(d + 0.3).y, 0.7);
    piano.rotation.set(-slope * 0.9, yaw, 0, 'YXZ');

    // il cocomero scappa a metà rampa, e cone gli corre dietro
    const cone = cast.people.cone, melon = cast.things.Melon, lost = 0.575;
    cone.scene.visible = p > 0.42;
    if (p < lost) { if (p > 0.42) cast.carry('cone', 'Melon'); walk(cone, PATHS.cone, PATHS.cone.length * span(p, 0.42, lost - 0.005), { clip: 'carry_walk', rest: 'carry', moving }); if (p <= 0.42) cast.lay('Melon', false); }
    else if (p < 0.72) {
      cast.lay('Melon');
      const k = span(p, lost, 0.685), roll = MELON.length * (1 - (1 - k) ** 1.7), spot = MELON.at(roll);
      melon.position.set(spot.x, spot.y + (k > 0.3 && k < 1 ? Math.abs(Math.sin((k - 0.3) * 15)) * 0.14 * (1 - k) : 0), spot.z);
      melon.rotation.set(0, 0, 0); this.spin ??= new THREE.Vector3(); this.spin.set(-COS, 0, SIN); melon.setRotationFromAxisAngle(this.spin, roll / 0.34);
      melon.position.y += 0.34; melon.position.sub(this.spin.set(0, 0.34, 0).applyQuaternion(melon.quaternion)); // gira attorno al suo centro
      const chase = PATHS.chase.length * span(p, lost + 0.02, 0.715);
      walk(cone, PATHS.chase, chase, { clip: 'run', rest: chase < 0.1 ? 'shock' : 'idle', moving });
    } else if (p < 0.835) { cast.carry('cone', 'Melon'); walk(cone, PATHS.away, PATHS.away.length * span(p, 0.725, 0.83), { clip: 'carry_walk', rest: 'carry', moving }); }
    else { cast.lay('Melon', false); cast.seat('cone', 'ride'); }
    if (p < 0.835 && cone.scene.parent !== cast.world) cast.world.add(cone.scene);
    if (p < 0.825 && cast.people.box.scene.parent !== cast.world) cast.world.add(cast.people.box.scene);

    // gift resta a dare indicazioni, e saluta quando partono
    const look = lerp(this.gift[2], c.tall ? -40 : -60, over(p, 0.05, 0.2)); cast.put('gift', this.gift[0], this.gift[1], lerp(look, 60, over(p, 0.8, 0.9)) * DEG);
    if (p > 0.84) { for (const n of ['Vase', 'Cake', 'Melon']) cast.lay(n, false); crate.scene.visible = piano.visible = false; if (cast.people.letter) cast.people.letter.scene.visible = false; }
    cast.lamp('Brake', p > 0.8 && !driving); cast.lamp('BlinkL', driving && s < 9 && c.blink);

    c.cue('door-open', p > 0.13); c.cue('box', p > 0.3); c.cue('crack', p > lost, { volume: 0.5 }); c.cue('door-shut', p > 0.83, { then: () => { cast.push = -0.07; } }); c.cue('engine-start', p > 0.838);
  },
  tick(time, dt, c) {
    c.cast.springs(time, dt, { on: c.story.p > 0.838, low: 0.04 * clamp(this.weight * 20) });
    c.cast.live('gift', 'idle', c.story.p > 0.82 ? ['hello'] : ['there', 'thumb', 'clap'], dt, c.story.p > 0.82 ? 2.5 : 5);
    const g = c.cast.things.Penguin; if (g) g.rotation.y = this.pet[2] * DEG + Math.sin(time * 0.7) * 0.5;
  }
};
