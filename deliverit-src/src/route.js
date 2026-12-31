// La strada del camion, a metri: dal piazzale alla piazza dei pacchi. Uguale avanti e indietro.
import { DEG, clamp, ease } from './pieces.js';

export const YARD = { x: -1.5, z: -2.5, yaw: 62 * DEG };
export const SQUARE = 112, STOP = SQUARE + 10.5, CONE = 72, NIGHT = 240, HOME = 330;
const LINE = 2.33, R = 12, TURN = Math.PI / 2 - YARD.yaw, ARC = R * TURN, TO = 6.19, AXLES = 4.9;
const LENGTH = LINE + ARC + STOP - TO;

const lane = x => {
  const dodge = clamp(Math.abs(x - CONE) / 15), side = Math.cos(dodge * Math.PI / 2) ** 2;
  return -1.75 * side - 3 * ease((x - (SQUARE - 19)) / 23);
};
const yawAt = x => Math.atan2(1, (lane(x + 0.05) - lane(x - 0.05)) / 0.1);

export function place(s) {
  if (s <= LINE) { return { x: YARD.x + Math.sin(YARD.yaw) * s, z: YARD.z + Math.cos(YARD.yaw) * s, yaw: YARD.yaw, bend: 0 }; }
  if (s <= LINE + ARC) {
    const yaw = YARD.yaw + (s - LINE) / R, k = clamp((s - LINE) / 0.8) * clamp((LINE + ARC - s) / 0.8);
    return { x: YARD.x + Math.sin(YARD.yaw) * LINE + R * (Math.cos(YARD.yaw) - Math.cos(yaw)), z: YARD.z + Math.cos(YARD.yaw) * LINE + R * (Math.sin(yaw) - Math.sin(YARD.yaw)), yaw, bend: k / R };
  }
  const x = TO + s - LINE - ARC;
  return { x, z: lane(x), yaw: yawAt(x), bend: (yawAt(x + 0.3) - yawAt(x - 0.3)) / 0.6 };
}
export const steering = bend => Math.atan(AXLES * bend);

/** Quanti metri ha fatto a quel punto del racconto: parte piano, viaggia uguale, si ferma piano. */
export function journey(from, to) {
  const all = to - from, start = Math.min(0.5, all * 0.16), stop = Math.min(0.55, all * 0.16), v = LENGTH / (all - start / 2 - stop / 2);
  return u => {
    const t = clamp(u - from, 0, all);
    if (t < start) return v * t * t / (2 * start);
    if (t < all - stop) return v * (t - start / 2);
    const left = all - t;
    return LENGTH - v * left * left / (2 * stop);
  };
}
