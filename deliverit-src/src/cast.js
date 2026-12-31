// La compagnia: un camion, i corrieri, i pacchi. Uno solo di ognuno per tutta la pagina, passato di scena in scena.
import * as THREE from 'three';
import { Vehicle, Actor } from './deliverit-look.js';
import { model } from './loader.js';
import { clamp, luck } from './pieces.js';

// Il camion ha tanti pezzetti: contorni e ombre solo a quelli che si notano. Dimezza il lavoro e a occhio non cambia.
const PART = /^(truck|BlinkL|BlinkR|Brake|CabDoor_.|Dangle|Head|JumpSeat_.|Ramp|RearDoor_.|Reverse|SteeringWheel|Wheel_..|Wiper_.|SideDoor_.)$/;
function lighten(root) {
  root.traverse(x => {
    if (!x.isMesh) return;
    let n = x; while (n && !PART.test(n.name)) n = n.parent;
    const part = n?.name ?? 'truck';
    if (x.userData.ink) x.visible = /^(truck|CabDoor|RearDoor|Wheel)/.test(part);
    if (!/^(truck|Wheel)/.test(part)) x.castShadow = false;
    if (/^(JumpSeat|Dangle)/.test(part)) x.visible = false;
  });
}

export class Cast {
  constructor(look, world) { Object.assign(this, { look, world, people: {}, things: {}, truck: null, still: false, moving: false }); this.dice = luck(77); }

  async loadTruck(count) {
    if (this.truck) return this.truck;
    const truck = new Vehicle(await model(this.look, 'models/truck', undefined, count), this.look);
    truck.open('Ramp', 0); // la rampa si misura alla prima apertura: va fatto prima di girare il camion
    lighten(truck.scene);
    truck.scene.rotation.order = 'YXZ'; truck.scene.visible = false;
    this.world.add(truck.scene);
    Object.assign(this, { truck, doors: {}, lamps: {}, gone: null, lean: 0, dive: 0, push: 0, rate: 0, wipers: ['Wiper_L', 'Wiper_R'].map(n => truck.scene.getObjectByName(n)), rest: truck.body.position.y });
    return truck;
  }
  async loadPerson(name, count) {
    if (this.people[name]) return this.people[name];
    const actor = new Actor(await model(this.look, `models/people/${name}`, undefined, count));
    actor.name = name; actor.scene.visible = false; actor.next = 2 + this.dice() * 6;
    actor.play('idle', { fade: 0 }); actor.update(this.dice() * 2);
    this.world.add(actor.scene);
    return this.people[name] ??= actor;
  }
  async loadThing(name, count) {
    if (this.things[name]) return this.things[name];
    const thing = (await model(this.look, `models/parcels/${name}`, undefined, count)).scene;
    thing.name = name; thing.visible = false;
    this.world.add(thing);
    return this.things[name] ??= thing;
  }

  /** All'inizio di ogni scena: si vede solo chi è in elenco, e tutti tornano come nuovi. */
  show({ truck = true, people = [], things = [] }) {
    this.truck.scene.visible = truck;
    for (const [name, a] of Object.entries(this.people)) {
      a.scene.visible = people.includes(name);
      if (a.scene.parent !== this.world) this.world.add(a.scene);
      a.scene.scale.setScalar(1); a.doing = null;
      if (a.held) a.hold(null);
    }
    for (const [name, t] of Object.entries(this.things)) this.lay(name, things.includes(name) ? undefined : false);
    for (const [name] of Object.entries(this.lamps)) this.lamp(name, false);
    this.door('RearDoor', 0); this.door('Ramp', 0);
    this.truck.scene.rotation.set(0, 0, 0); this.gone = null; this.truck.steer(0);
  }

  put(name, x, z, yaw = 0, y = 0) { const a = this.people[name]; if (!a) return; if (a.scene.parent !== this.world) this.world.add(a.scene); a.scene.position.set(x, y, z); a.scene.rotation.set(0, yaw, 0); return a; }
  seat(name, clip) { const a = this.people[name]; if (!a || a.scene.parent === this.truck.body) return; if (a.held) a.hold(null); this.truck.seat(a, clip); a.doing = null; }
  /** Un pacco per terra (o nascosto con false). */
  lay(name, visible = true) {
    const t = this.things[name]; if (!t) return;
    for (const a of Object.values(this.people)) if (a.held === t) a.hold(null);
    if (t.parent !== this.world) { this.world.add(t); t.scale.setScalar(1); t.rotation.set(0, 0, 0); }
    t.visible = visible;
    return t;
  }
  carry(name, thing) { const a = this.people[name], t = this.things[thing]; if (!a || !t || a.held === t) return; t.scale.setScalar(1); t.visible = true; a.hold(t); }

  door(what, amount) { if (this.doors[what] === amount) return; this.doors[what] = amount; this.truck.open(what, amount); }
  lamp(which, on) { if (!!this.lamps[which] === on) return; this.lamps[which] = on; this.truck.lamps(which, on); }

  /** Mette il camion in un punto e fa girare le ruote dei metri giusti, in avanti o all'indietro. */
  park(x, z, yaw, { metres = 0, steer = 0, jump = false } = {}) {
    const t = this.truck;
    t.scene.position.set(x, 0, z); t.scene.rotation.set(0, yaw, 0);
    if (this.gone !== null && !jump) { const d = metres - this.gone; if (d) t.roll(d); this.step = d; } else this.step = 0;
    this.gone = metres;
    t.steer(steer); this.bend = steer;
  }
  /** Molle e motore: la carrozzeria si siede in frenata, piega in curva e trema da ferma. Si muove col tempo, quindi non è mai immobile. */
  springs(time, dt, { on = true, low = 0 } = {}) {
    const v = dt > 0 ? clamp((this.step ?? 0) / dt, -60, 60) : 0, pull = clamp((v - this.rate) / Math.max(dt, 0.008), -60, 60);
    this.rate += (v - this.rate) * Math.min(1, dt * 7);
    const k = Math.min(1, dt * 9);
    this.dive += (clamp(-pull * 0.0011, -0.022, 0.03) - this.dive) * k;
    this.lean += (clamp((this.bend ?? 0) * 0.13 * clamp(Math.abs(v) / 8, 0.25, 1), -0.05, 0.05) - this.lean) * k;
    const b = this.truck.body, speed = clamp(Math.abs(v) / 20);
    b.rotation.set(this.dive + (on ? Math.sin(time * 23) * 0.0011 * speed : 0), 0, this.lean + (on ? Math.sin(time * 17) * 0.0016 * (0.4 + speed) : 0));
    b.position.y = this.rest - low + (on ? Math.sin(time * 34) * 0.0028 : 0) + this.push;
    this.push *= Math.exp(-dt * 6);
  }
  wipe(time, on) {
    this.wiped = (this.wiped ?? 0) + ((on ? 1 : 0) - (this.wiped ?? 0)) * 0.1;
    const a = this.wiped < 0.01 ? 0 : (0.5 - 0.5 * Math.cos(time * 4.6)) * 1.15 * this.wiped;
    this.wipers.forEach((w, i) => { if (!w) return; w.userData.rest ??= w.rotation.z; w.rotation.z = w.userData.rest + a * (w.userData.way ??= 1); });
  }

  /** Vive da solo: riposa e ogni tanto fa uno dei suoi gesti. */
  live(name, rest, gestures, dt, every = 8) {
    const a = this.people[name]; if (!a) return;
    if (a.doing) return;
    if ((a.next -= dt) > 0 || !gestures.length) return a.play(rest);
    a.next = every * (0.7 + this.dice() * 0.7);
    this.gesture(name, gestures[Math.floor(this.dice() * gestures.length)], rest);
  }
  gesture(name, clip, rest = 'idle') {
    const a = this.people[name]; if (!a) return;
    const token = a.doing = {};
    a.play(clip, { once: true }).then(() => { if (a.doing === token) { a.doing = null; a.play(rest); } });
  }
  /** Una mossa e basta, che si ripete finché qualcuno non la cambia. */
  act(name, clip, speed = 1) { const a = this.people[name]; if (!a) return; a.doing = null; a.play(clip, { speed }); }

  update(dt) { for (const a of Object.values(this.people)) if (a.scene.visible) a.update(dt); }
}
export { THREE };
