// La città: terra, strade, case e arredi. Tre posti lungo la stessa via: il piazzale con la strada, la piazza di notte, la casa del cliente.
import * as THREE from 'three';
import { dressed, joined, flat, disc, block, shining, DEG } from './pieces.js';
import { SQUARE, STOP, NIGHT, HOME, CONE } from './route.js';

const STONE = '#C9B79C', SQUARES = '#A9A294', TAR = '#6F6D70', PAINT = '#F3E9D2', KERB = '#B9AF9F', WOOD = '#B98B55';
const END = SQUARE + 30;

// [casa, x, z, giro]; far = solo dal computer
const HOUSES = {
  street: [[6, -28], [1, -17], [2, -7.2], [3, 1.6], [4, 11], [5, 21.6], [7, 32], [8, 43], [2, 54], [6, 64], [3, 73], [1, 83], [2, 94], [8, 104], [5, 115], [6, 126], [3, 135]],
  end: [[6, END, -17], [1, END, -6], [2, END, 4.6], [3, END, 13.4]],
  across: [[8, 22], [3, 32], [4, 41.5], [1, 53], [7, 64], [6, 74], [5, 84], [2, 94], [4, 105]],
  night: [[3, NIGHT - 30], [6, NIGHT - 21], [1, NIGHT - 10], [4, NIGHT + 1.4], [7, NIGHT + 12], [2, NIGHT + 22]],
  home: [[6, HOME - 23.5], [2, HOME - 13.5], [4, HOME - 1.8], [7, HOME + 9.6], [3, HOME + 19], [1, HOME + 29]]
};
const PROPS = {
  yard: [['TreeRound', -12.5, -9.2], ['TreeBirch', 10, -9, 0, 'rich'], ['PostBox', 6.6, -10.6, 0, 'rich']],
  street: [['TreeRound', 14, -7.6], ['LampClassic', 25, -7.2], ['Bench', 29, -8.2], ['TreeBirch', 36, -7.6], ['Kiosk', 46.5, -8.6], ['LampClassic', 41, -7.2], ['FountainSmall', 55, -8.6], ['LampClassic', 62, -7.2], ['TreeFir', 68, -8], ['Hydrant', 59, -6.9, 0, 'rich'], ['TreeRound', 79, -7.8], ['LampClassic', 86, -7.2], ['FuelPump', 91, -8.4, 0, 'rich'], ['BinA', 88, -7.1, 0, 'rich'], ['TreeBirch', 97, -8], ['LampClassic', 105, -9.6], ['BushA', 100, -9.8, 0, 'rich']],
  night: [['LampClassic', NIGHT - 6.6, -2.2], ['LampClassic', NIGHT + 6.6, -2.2]],
  home: [['FlowerBed', HOME - 9.4, -8.6], ['LetterBox', HOME - 5.9, -10.4], ['TreeRound', HOME + 4.2, -9.4], ['TreeBirch', HOME - 15, -8.4, 0, 'rich']]
};
export const modelsOf = zone => [...new Set([...HOUSES[zone] ?? [], ...(zone === 'street' ? HOUSES.end : [])].map(([n]) => `models/houses/house-${n}`))];
export const propsOf = (zone, rich) => [...new Set(PROPS[zone].filter(p => rich || p[4] !== 'rich').map(([n]) => `models/props/${n}`))];

export class Town {
  constructor(look, world, rich) {
    Object.assign(this, { look, world, rich, zones: {}, windows: [], lit: new Set() });
    // tutta la terra è un pezzo solo, con una tinta sua: si bagna con la pioggia e si imbianca con la neve
    const pieces = [], put = (w, d, x, y, z, surface, color) => pieces.push(dressed(flat(w, d, x, y, z), surface, color));
    put(1100, 800, 150, -0.03, 0, 26, STONE);
    put(130, 60, 7 - 65, -0.012, 0, 19, SQUARES);
    const road = (from, to, z) => {
      put(to - from, 8.6, (from + to) / 2, 0, z, 25, TAR);
      for (let x = from + 3; x < to - 2; x += 5.4) put(2.4, 0.15, x, 0.012, z, 39, PAINT);
      for (const e of [-3.95, 3.95]) put(to - from, 0.11, (from + to) / 2, 0.012, z + e, 39, PAINT);
    };
    road(7, SQUARE - 12, -1.9); road(NIGHT - 60, NIGHT + 60, -5.4); road(HOME - 60, HOME + 60, -1.6);
    for (let i = 0; i < 7; i++) put(3, 0.55, SQUARE - 14.4, 0.014, -5.4 + i * 1.12, 39, PAINT);
    this.ground = new THREE.Mesh(joined(pieces), look.material());
    this.ground.receiveShadow = true; this.ground.frustumCulled = false;
    world.add(this.ground);
    // cordoli, uno per lato
    const kerbs = [[7, SQUARE - 12, -1.9], [NIGHT - 60, NIGHT + 60, -5.4], [HOME - 60, HOME + 60, -1.6]].flatMap(([a, b, z]) => [-4.42, 4.42].map(e => dressed(block(b - a, 0.13, 0.24, (a + b) / 2, 0.05, z + e), 21, KERB)));
    this.kerbs = new THREE.Mesh(joined(kerbs), this.ground.material);
    this.kerbs.receiveShadow = true;
    world.add(this.kerbs);
    // lampadine e macchie di luce dei lampioni
    const lamps = [...PROPS.street, ...PROPS.night].filter(p => p[0] === 'LampClassic');
    this.bulbs = shining(look, joined(lamps.map(([, x, z]) => dressed(new THREE.SphereGeometry(0.17, 12, 8).translate(x, 3.95, z), 0, '#FFFFFF'))), '#FFE2A0', 2.2);
    this.pools = shining(look, joined(lamps.flatMap(([, x, z]) => [dressed(disc(3.3, x, 0.03, z + 0.5), 0, '#FFFFFF'), dressed(disc(1.9, x, 0.034, z + 0.5), 0, '#FFFFFF')])), '#FFC46B', 1);
    this.bulbs.power = this.pools.power = 0;
    world.add(this.bulbs, this.pools);
    // le vetrine accese
    this.warm = look.material({ tint: '#FFC873', glow: 1.15 });
    this.warm.transparent = true; this.warm.depthWrite = false; this.warm.uniforms.opacity.value = 0.6;
    this.dark = look.materials.glass;
  }

  /** Mette in piedi una zona con i modelli già scaricati: get(percorso) li restituisce. */
  build(zone, get) {
    if (this.zones[zone]) return this.zones[zone];
    const group = new THREE.Group(), add = (path, x, z, yaw = 0, options) => {
      const o = get(path, options).scene.clone(true);
      o.position.set(x, 0, z); o.rotation.y = yaw * DEG; group.add(o);
      o.traverse(m => { if (m.isMesh && m.material === this.dark) this.windows.push({ mesh: m, x }); });
      o.updateMatrixWorld(true);
      return o;
    };
    if (zone === 'yard') for (const [n, x, z, yaw, only] of PROPS.yard) { if (this.rich || !only) add(`models/props/${n}`, x, z, yaw); }
    else {
      for (const [n, x] of HOUSES[zone]) add(`models/houses/house-${n}`, x, -14);
      if (zone === 'street') {
        this.end = new THREE.Group();
        for (const [n, x, z] of HOUSES.end) { const h = get(`models/houses/house-${n}`).scene.clone(true); h.position.set(x, 0, z); h.rotation.y = -Math.PI / 2; this.end.add(h); }
        group.add(this.end);
        if (this.rich) { this.across = new THREE.Group(); for (const [n, x] of HOUSES.across) { const h = get(`models/houses/house-${n}`).scene.clone(true); h.position.set(x, 0, 17); h.rotation.y = Math.PI; this.across.add(h); } group.add(this.across); }
      }
      for (const [n, x, z, yaw, only] of PROPS[zone]) if (this.rich || !only) add(`models/props/${n}`, x, z, yaw);
    }
    group.visible = false;
    group.traverse(o => { o.matrixAutoUpdate = false; o.updateMatrix(); });
    this.world.add(group);
    group.updateMatrixWorld(true);
    return this.zones[zone] = group;
  }

  show(...zones) { for (const [name, group] of Object.entries(this.zones)) group.visible = zones.includes(name); }

  /** Di notte lampioni e vetrine si accendono uno alla volta, non tutti insieme. */
  night(amount) {
    this.bulbs.power = Math.min(1, amount * 1.6); this.pools.power = amount * 0.2;
    for (const w of this.windows) {
      const on = amount > 0.35 + ((w.x * 7.3) % 1 + 1) % 1 * 0.5;
      if (on !== w.on) { w.on = on; w.mesh.material = on ? this.warm : this.dark; }
    }
  }
  tint(wet, snow) { this.ground.material.uniforms.tint.value.setRGB(1 - wet * 0.3 + snow * 0.42, 1 - wet * 0.26 + snow * 0.62, 1 - wet * 0.18 + snow * 0.98); }
}
export { CONE, STOP, WOOD };
