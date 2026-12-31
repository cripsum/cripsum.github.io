// Scena 3, si guida: giorno, temporale, neve, notte, alba.
import { DEG, clamp, over, span } from '../pieces.js';
import { CONE, place, steering } from '../route.js';

export const drive = {
  people: () => ['box', 'cone'],
  things: () => [],
  enter(c) {
    c.cast.show({ people: ['box', 'cone'] });
    c.cast.seat('box', 'drive'); c.cast.seat('cone', 'ride');
    c.set.cone.visible = true;
  },
  leave(c) { c.set.cone.visible = false; c.set.beam.power = 0; if (c.ice) c.ice.scene.visible = false; c.cast.lamp('Head', false); c.cast.lamp('BlinkL', false); },
  pose(p, c) {
    const { cast, weather, set } = c, s = c.travel(c.u), at = place(s);
    c.town.show('street', p < 0.25 ? 'yard' : '');
    cast.park(at.x, at.z, at.yaw, { metres: s, steer: steering(at.bend) });
    if (p < 0.3) weather.set('day', 'storm', over(p, 0.13, 0.26));
    else if (p < 0.55) weather.set('storm', 'snow', over(p, 0.38, 0.49));
    else if (p < 0.8) weather.set('snow', 'night', over(p, 0.6, 0.72), 1.09 + 0.45 * over(p, 0.62, 0.72));
    else weather.set('night', 'day', over(p, 0.87, 0.985), 1.54 - 0.45 * over(p, 0.87, 0.97));
    const dark = weather.dark, front = at.x + Math.sin(at.yaw) * 5.3;
    cast.lamp('Head', dark > 0.14 || weather.wet > 0.4);
    set.beam.power = clamp(dark * 1.3 - 0.2) * 0.3; set.beam.position.set(front, 0.03, at.z + Math.cos(at.yaw) * 5.3); set.beam.rotation.y = at.yaw;
    cast.lamp('BlinkL', at.x > CONE - 24 && at.x < CONE - 1 && c.blink);
    cast.lamp('Brake', p > 0.95);
    // i gelati passano dall'altra parte (solo dove la grafica è alta)
    if (c.ice) { const k = span(p, 0.14, 0.4); c.ice.scene.visible = k > 0 && k < 1 && !c.quality.thin; const x = at.x + 34 - k * 76; c.ice.scene.position.set(x, 0, -4.1); if (this.iceAt !== undefined) c.ice.roll(-(x - this.iceAt)); this.iceAt = x; }
    c.cue('skid', at.x > CONE - 9, { volume: 0.5 });
  },
  tick(time, dt, c) { c.cast.springs(time, dt); c.cast.wipe(time, c.weather.fall > 0.3); }
};
