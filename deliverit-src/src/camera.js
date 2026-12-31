// I movimenti di macchina: tabelle di punti, una per schermi larghi e una per schermi in piedi, e una curva morbida che li unisce.
// Ogni punto: u (dove siamo nel racconto), p (posizione), t (dove guarda), f (apertura), x/y (dove sta il soggetto sullo schermo, da -1 a 1).
// ride: true = i numeri sono contati dal camion. hold: true = lì la macchina si ferma.
import * as THREE from 'three';

const FIELDS = 9;
const flatten = k => [...k.p, ...k.t, k.f, k.x, k.y];

export class Track {
  constructor(keys, truckX) {
    this.truckX = truckX;
    this.keys = keys.slice().sort((a, b) => a.u - b.u).map(k => ({ ...k, at: truckX(k.u), v: flatten(k) }));
    this.out = new Float64Array(FIELDS);
  }
  /** Il punto k visto dal camion (ride) oppure da terra. */
  seen(k, ride) { if (!!k.ride === ride) return k.v; const d = ride ? -k.at : k.at, v = k.v.slice(); v[0] += d; v[3] += d; return v; }
  at(u) {
    const K = this.keys, out = this.out, n = K.length;
    let i = 0;
    while (i < n - 2 && u >= K[i + 1].u) i++;
    const a = K[i], b = K[i + 1], h = b.u - a.u, t = Math.min(1, Math.max(0, (u - a.u) / h)), ride = !!(a.ride || b.ride);
    const A = this.seen(a, ride), B = this.seen(b, ride), before = !a.hold && i > 0 ? this.seen(K[i - 1], ride) : null, after = !b.hold && i < n - 2 ? this.seen(K[i + 2], ride) : null;
    const h0 = before ? a.u - K[i - 1].u : 0, h2 = after ? K[i + 2].u - b.u : 0, t2 = t * t, t3 = t2 * t;
    for (let j = 0; j < FIELDS; j++) {
      const d = (B[j] - A[j]) / h, slope = (e, he) => { const m = (d * he + e * h) / (h + he); return e * d <= 0 ? 0 : Math.sign(d) * Math.min(Math.abs(m), 3 * Math.abs(d), 3 * Math.abs(e)); }; // mai oltre i punti
      const ma = before ? slope((A[j] - before[j]) / h0, h0) : 0, mb = after ? slope((after[j] - B[j]) / h2, h2) : 0;
      out[j] = (2 * t3 - 3 * t2 + 1) * A[j] + (t3 - 2 * t2 + t) * h * ma + (3 * t2 - 2 * t3) * B[j] + (t3 - t2) * h * mb;
    }
    if (ride) { const x = this.truckX(u); out[0] += x; out[3] += x; }
    return out;
  }
}

const target = new THREE.Vector3(), side = new THREE.Vector3(), up = new THREE.Vector3(0, 1, 0);
/** Mette la camera dove dice la tabella. shift sposta l'immagine senza storcerla, così il soggetto sta dove il testo lascia posto. */
export function aim(camera, v, aspect, { sway = 0, lift = 0, back = 1 } = {}) {
  target.set(v[3], v[4], v[5]);
  camera.position.set(v[0], v[1], v[2]).sub(target).multiplyScalar(back).add(target);
  if (sway || lift) { side.copy(target).sub(camera.position).cross(up).normalize(); camera.position.addScaledVector(side, sway); camera.position.y += lift; }
  camera.lookAt(target);
  camera.aspect = aspect; camera.fov = v[6];
  camera.updateProjectionMatrix();
  camera.projectionMatrix.elements[8] = -v[7]; camera.projectionMatrix.elements[9] = -v[8];
  camera.projectionMatrixInverse.copy(camera.projectionMatrix).invert();
  camera.updateMatrixWorld();
}
