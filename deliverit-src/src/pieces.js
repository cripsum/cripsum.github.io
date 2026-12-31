// Quello che fra i modelli non c'è, fatto con forme semplici e le superfici del gioco (i numeri sono in PAGINA.md, 5.1).
import * as THREE from 'three';
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js';

export const DEG = Math.PI / 180;
export const clamp = (x, a = 0, b = 1) => Math.min(b, Math.max(a, x));
export const lerp = (a, b, t) => a + (b - a) * t;
export const span = (x, a, b) => clamp((x - a) / (b - a));
export const ease = t => { t = clamp(t); return t * t * (3 - 2 * t); };
export const over = (x, a, b) => ease(span(x, a, b));
/** Arriva un poco oltre e torna: per ciò che spunta o si posa. */
export const pop = t => { t = clamp(t); const c = 1.9; return 1 + (c + 1) * (t - 1) ** 3 + c * (t - 1) ** 2; };
export function luck(seed) { return () => (seed = (seed * 16807) % 2147483647) / 2147483647; }

/** Veste una geometria: dove cade sul disegno (metri / 64), di che superficie è fatta, che colore ha. */
export function dressed(geometry, surface, color) {
  const g = geometry.index ? geometry.toNonIndexed() : geometry, p = g.attributes.position, n = g.attributes.normal, count = p.count, c = new THREE.Color(color).toArray();
  const uv = new Float32Array(count * 2), kind = new Float32Array(count * 2), tint = new Float32Array(count * 3);
  for (let i = 0; i < count; i++) {
    const x = Math.abs(n.getX(i)), y = Math.abs(n.getY(i)), z = Math.abs(n.getZ(i));
    const [a, b] = y >= x && y >= z ? [p.getX(i), p.getZ(i)] : x >= z ? [p.getZ(i), p.getY(i)] : [p.getX(i), p.getY(i)];
    uv.set([a / 64, b / 64], i * 2); kind.set([surface, 0], i * 2); tint.set(c, i * 3);
  }
  g.setAttribute('uv', new THREE.BufferAttribute(uv, 2)); g.setAttribute('uv1', new THREE.BufferAttribute(kind, 2)); g.setAttribute('color', new THREE.BufferAttribute(tint, 3));
  return g;
}
export const joined = list => mergeGeometries(list, false);

export function solid(look, geometry, { ink = true, shadow = true, material = look.materials.toon } = {}) {
  const mesh = new THREE.Mesh(geometry, material);
  mesh.castShadow = shadow; mesh.receiveShadow = true;
  if (ink) { const line = new THREE.Mesh(geometry, look.materials.ink); line.userData.ink = true; mesh.add(line); }
  return mesh;
}
export const block = (w, h, d, x = 0, y = 0, z = 0) => new THREE.BoxGeometry(w, h, d).translate(x, y, z);
export const flat = (w, d, x, y, z) => new THREE.PlaneGeometry(w, d).rotateX(-Math.PI / 2).translate(x, y, z);
export const disc = (r, x = 0, y = 0, z = 0, sides = 32) => new THREE.CircleGeometry(r, sides).rotateX(-Math.PI / 2).translate(x, y, z);

/** Una macchia di luce per terra o una lampadina: brilla da sola e si può sfumare con .power. */
export function shining(look, geometry, tint, glow = 1) {
  const material = look.material({ tint, glow });
  material.transparent = true; material.depthWrite = false;
  const mesh = new THREE.Mesh(geometry, material);
  return Object.defineProperty(mesh, 'power', { set(v) { material.uniforms.opacity.value = v; mesh.visible = v > 0.004; } });
}

/** Tanti pezzi uguali in un disegno solo. Vanno tenuti vicini al loro perno: la nebbia guarda lui, non loro. */
export class Crowd {
  constructor(look, geometry, count, { ink = true, shadow = true, material = look.materials.toon } = {}) {
    this.group = new THREE.Group();
    this.meshes = [new THREE.InstancedMesh(geometry, material, count)];
    if (ink) this.meshes.push(new THREE.InstancedMesh(geometry, look.materials.ink, count));
    for (const m of this.meshes) { m.frustumCulled = false; this.group.add(m); }
    if (ink) this.meshes[1].instanceMatrix = this.meshes[0].instanceMatrix;
    this.meshes[0].castShadow = shadow; this.meshes[0].receiveShadow = true;
    this.count = count; this.matrix = new THREE.Matrix4(); this.place = new THREE.Vector3(); this.turn = new THREE.Quaternion(); this.angles = new THREE.Euler(); this.size = new THREE.Vector3();
  }
  set(i, x, y, z, size, rx = 0, ry = 0, rz = 0) {
    this.matrix.compose(this.place.set(x, y, z), this.turn.setFromEuler(this.angles.set(rx, ry, rz)), typeof size === 'number' ? this.size.setScalar(Math.max(size, 1e-5)) : this.size.set(...size));
    this.meshes[0].setMatrixAt(i, this.matrix);
  }
  done() { this.meshes[0].instanceMatrix.needsUpdate = true; }
}

/** La curva di colore degli shader del gioco, per far combaciare cielo e aria lontana. */
export function developed(c, exposure, into = new THREE.Color()) {
  let v = [c.r, c.g, c.b].map(x => (Math.max(x * exposure, 0) / 0.18) ** 1.08 * 0.18);
  const g = v[0] * 0.2126 + v[1] * 0.7152 + v[2] * 0.0722;
  v = v.map(x => Math.max(g + (x - g) * 1.12, 0));
  const n = x => (x * (0.2 * x + 0.24 * 0.29) + 0.272 * 0.02) / (x * (0.2 * x + 0.29) + 0.272 * 0.3) - 0.02 / 0.3, white = 1 / n(5.3);
  return into.setRGB(...v.map(x => clamp(n(x * white) * white)));
}
