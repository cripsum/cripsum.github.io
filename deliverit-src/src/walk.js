// Camminate legate allo scorrimento: contano i metri, non il tempo, quindi tornano indietro da sole.
import { clamp } from './pieces.js';

/** Una linea spezzata per terra (o sulla rampa): [x, y, z], ... */
export class Path {
  constructor(points) {
    this.points = points; this.marks = [0];
    for (let i = 1; i < points.length; i++) this.marks.push(this.marks[i - 1] + Math.hypot(...points[i].map((v, j) => v - points[i - 1][j])));
    this.length = this.marks.at(-1);
  }
  spot(d) {
    d = clamp(d, 0, this.length);
    let i = 0;
    while (i < this.points.length - 2 && d > this.marks[i + 1]) i++;
    const a = this.points[i], b = this.points[i + 1], t = (d - this.marks[i]) / (this.marks[i + 1] - this.marks[i]);
    return [a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t, a[2] + (b[2] - a[2]) * t];
  }
  at(d) {
    const here = this.spot(d), a = this.spot(Math.max(d - 0.45, 0)), b = this.spot(Math.min(d + 0.45, this.length));
    return { x: here[0], y: here[1], z: here[2], yaw: Math.atan2(b[0] - a[0], b[2] - a[2]) };
  }
}

const PACE = { walk: 3.4, run: 5.6, carry_walk: 2.6 }, STRIDE = 1.7; // scorrendo in fretta le gambe non devono frullare
/** Porta qualcuno ai metri giusti. Quando non si scorre si ferma in piedi e respira, invece di restare con un piede in aria. */
export function walk(actor, path, metres, { clip = 'walk', rest = 'idle', moving = true, face } = {}) {
  const there = path.at(metres), going = moving && metres > 0.02 && metres < path.length - 0.02;
  actor.scene.position.set(there.x, there.y, there.z);
  actor.scene.rotation.set(0, face ?? there.yaw, 0);
  actor.play(going ? clip : rest, { fade: 0.18, speed: going ? 0 : 1 });
  if (going) { const long = actor.current.getClip().duration; actor.current.timeScale = 0; actor.current.time = (metres / (PACE[clip] * STRIDE)) % long; }
  return there;
}
