// Scena 6, gli amici: notte, lucine, palla da discoteca. Chi è puntato si fa avanti e balla.
import { DEG, clamp, lerp } from '../pieces.js';
import { NIGHT } from '../route.js';

const DANCE = { crate: 'robot', cone: 'disco', box: 'hen', letter: 'roll', gift: 'sit', milk: 'disco' };
const SPOTS = {
  wide: { crate: [-3.7, 0.7, 14], cone: [-2.2, 1.4, 9], box: [-0.75, 0.7, 3], letter: [0.75, 1.4, -3], gift: [2.2, 0.7, -9], milk: [3.7, 1.4, -14] },
  tall: { letter: [-1.45, 0.7, 10], box: [-0.5, 2.1, 5], cone: [1.5, 0.8, -10], gift: [0.75, 2.0, -6] }
};

export const friends = {
  people: c => c.rich && !c.tall ? ['crate', 'cone', 'box', 'letter', 'gift', 'milk'] : ['box', 'letter', 'cone', 'gift'],
  things: () => ['Disco'],
  enter(c) {
    this.spots = c.tall ? SPOTS.tall : c.rich ? SPOTS.wide : { cone: [-2.6, 1.2, 9], box: [-0.9, 0.9, 3], letter: [0.9, 1.3, -3], gift: [2.6, 0.9, -9] };
    c.cast.show({ truck: c.rich && !c.tall, people: this.people(c), things: ['Disco'] });
    c.set.party.visible = true; this.step = {}; this.party = 0; this.bright = 0; this.turn ??= 0;
    c.town.show('night');
    for (const n of this.people(c)) { const a = c.cast.people[n]; a.next = 1 + Math.random() * 6; }
    if (c.rich) { c.cast.lamp('Head', true); }
  },
  leave(c) { c.set.party.visible = false; this.stop(c); const d = c.cast.things.Disco; if (d) { d.scale.setScalar(1); d.rotation.set(0, 0, 0); } c.cast.lamp('Head', false); },
  start(c, seconds = 10) { this.party = seconds; c.sound.play('ding', { volume: 0.5 }); c.sound.dance(true); },
  stop(c) { if (this.party > 0) { this.party = 0; } c.sound.dance(false); },
  pose(p, c) {
    c.town.show('night');
    if (c.rich) c.cast.park(NIGHT + 11.2, -5.2, Math.PI / 2, { jump: true });
  },
  tick(time, dt, c) {
    const { cast } = c, disco = cast.things.Disco, was = this.party;
    this.party = Math.max(0, this.party - dt);
    if (was > 0 && this.party === 0) c.sound.dance(false);
    this.bright += ((this.party > 0 ? 1 : 0) - this.bright) * Math.min(1, dt * 2.5);
    if (c.story.id === 'friends') c.weather.set('night', 'night', 0, lerp(1.62, 1.9, this.bright)); else c.weather.set('day', 'night', clamp((c.story.p - 0.8) / 0.16), 1.62);
    this.turn += dt * lerp(0.5, 2.2, this.bright);
    if (disco) { disco.scale.setScalar(1.55); disco.position.set(NIGHT, 2.42, -1.9); disco.rotation.y = this.turn; }
    for (const n of this.people(c)) {
      const [x, z, yaw] = this.spots[n], a = cast.people[n], called = c.pointer.over === n || (c.called?.name === n && c.called.until > time), go = called || this.party > 0;
      this.step[n] = (this.step[n] ?? 0) + ((called ? 1 : this.party > 0 ? 0.35 : 0) - (this.step[n] ?? 0)) * Math.min(1, dt * 6);
      a.scene.position.set(NIGHT + x, 0, z + this.step[n] * 0.95); a.scene.rotation.set(0, yaw * DEG, 0);
      if (go) cast.act(n, DANCE[n]); else { if (a.current === a.actions[DANCE[n]]) a.doing = null; cast.live(n, n === 'box' || n === 'letter' ? 'idle' : 'stand', ['laugh', 'hello', 'clap', 'thumb'], dt, 11); }
    }
    c.set.spots.forEach((s, i) => { const a = this.turn * 0.7 + i * 1.7, r = c.tall ? 1.7 : 3.6; s.position.x = NIGHT + Math.sin(a) * r; s.position.z = 1.5 + Math.cos(a * 1.3) * 1.5; s.power = lerp(0.2, 0.46, this.bright); });
    if (c.rich) { cast.springs(time, dt); cast.lamp('BlinkL', c.blink); cast.lamp('BlinkR', c.blink); }
  },
  press(name, c) { if (name === 'truck') { c.sound.play('horn'); c.cast.push = 0.07; } else { c.called = { name, until: c.time + 5 }; c.sound.hello(); } }
};
