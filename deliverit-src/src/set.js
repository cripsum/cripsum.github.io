// Il materiale di scena fatto a mano: bancale, fari, cono, scatola del download, coriandoli, lucine.
import * as THREE from 'three';
import { DEG, block, disc, dressed, ease, joined, luck, over, pop, shining, solid, span, Crowd } from './pieces.js';
import { CONE, NIGHT, SQUARE } from './route.js';

const CARD = '#C4935C';

export function buildSet(look, world, rich) {
  const set = {};
  const hide = o => { o.visible = false; world.add(o); return o; };

  const top = new THREE.CylinderGeometry(0.95, 0.95, 0.2, 36).translate(0, 0.1, 0);
  set.pallet = hide(solid(look, dressed(top, 4, '#B98B55'))); set.pallet.position.set(SQUARE, 0, 1.6);

  const beam = new THREE.Shape([[-1.15, 0], [1.15, 0], [3.5, 9], [2.4, 10.6], [0, 11.2], [-2.4, 10.6], [-3.5, 9]].map(p => new THREE.Vector2(...p)));
  set.beam = shining(look, dressed(new THREE.ShapeGeometry(beam).rotateX(Math.PI / 2), 0, '#FFFFFF'), '#FFE3A3', 1);
  set.beam.material.side = THREE.DoubleSide; set.beam.power = 0; world.add(set.beam);

  // il cono in mezzo alla strada: due pezzi bianchi e arancio, senza scaricare niente
  set.cone = hide(new THREE.Group()); set.cone.position.set(CONE, 0, 0.35);
  set.cone.add(solid(look, joined([dressed(block(0.5, 0.06, 0.5, 0, 0.03, 0), 11, '#D9482F'), dressed(new THREE.CylinderGeometry(0.13, 0.2, 0.26, 18).translate(0, 0.19, 0), 11, '#D9482F'), dressed(new THREE.CylinderGeometry(0.085, 0.13, 0.18, 18).translate(0, 0.41, 0), 11, '#FFF5E1'), dressed(new THREE.CylinderGeometry(0.03, 0.085, 0.24, 18).translate(0, 0.62, 0), 11, '#D9482F')])));

  // ---- la scatola del download ----
  const Q = 1.5, H = 1.15, T = 0.05, crate = set.crate = hide(new THREE.Group());
  crate.add(solid(look, joined([block(Q, H, T, 0, H / 2, Q / 2), block(Q, H, T, 0, H / 2, -Q / 2), block(T, H, Q, Q / 2, H / 2, 0), block(T, H, Q, -Q / 2, H / 2, 0), block(Q, T, Q, 0, T / 2, 0)].map(g => dressed(g, 1, CARD)))));
  const flaps = [1, -1].map(way => { const hinge = new THREE.Group(); hinge.position.set(0, H + 0.01, way * Q / 2); hinge.add(solid(look, dressed(block(Q, T, Q / 2 - 0.01, 0, 0, -way * Q / 4), 1, '#CFA06A'))); crate.add(hinge); return { hinge, way }; });
  const tape = solid(look, joined([dressed(block(Q + 0.015, 0.012, 0.2, 0, H + 0.045, 0), 39, '#EBAA37'), dressed(block(0.012, 0.3, 0.2, Q / 2 + 0.03, H - 0.12, 0), 39, '#EBAA37'), dressed(block(0.012, 0.3, 0.2, -Q / 2 - 0.03, H - 0.12, 0), 39, '#EBAA37')]), { ink: false, shadow: false });
  crate.add(tape);
  const paper = document.createElement('canvas'); paper.width = 512; paper.height = 256;
  const pen = paper.getContext('2d'); pen.fillStyle = '#B5321D'; pen.textAlign = 'center'; pen.textBaseline = 'middle'; pen.font = '118px Stampino, sans-serif'; pen.fillText('DELIVER IT!', 256, 112, 490); pen.fillRect(40, 186, 432, 12); pen.fillRect(110, 210, 292, 7);
  const print = new THREE.CanvasTexture(paper); print.colorSpace = THREE.SRGBColorSpace; print.anisotropy = 4;
  const stamp = new THREE.Mesh(new THREE.PlaneGeometry(1.25, 0.625).translate(0, 0.56, Q / 2 + T / 2 + 0.006), new THREE.MeshBasicMaterial({ map: print, transparent: true, depthWrite: false, toneMapped: false })); crate.add(stamp);
  // il pulsante rosso in cima
  const base = solid(look, dressed(new THREE.CylinderGeometry(0.36, 0.4, 0.1, 32).translate(0, 0.05, 0), 7, '#8D9096')), cap = solid(look, dressed(new THREE.SphereGeometry(0.31, 28, 12, 0, Math.PI * 2, 0, Math.PI / 2).scale(1, 0.62, 1).translate(0, 0.08, 0), 43, '#D9482F'));
  const button = new THREE.Group(); button.add(base, cap); button.position.y = H + 0.05; crate.add(button);
  /** open: da quanto è aperta (secondi); ready: 0-1 quanto è uscito il pulsante. */
  set.box = (open, ready, time) => {
    const k = open > 0 ? pop(span(open, 0.12, 0.75)) : 0;
    for (const { hinge, way } of flaps) hinge.rotation.x = way * k * 118 * DEG;
    tape.visible = open <= 0;
    const press = open > 0 ? 1 - Math.min(1, open / 0.12) : 0, fly = open > 0.12 ? open - 0.12 : 0;
    button.visible = ready > 0.01 && fly < 2.2;
    button.scale.setScalar(Math.max(0.001, pop(ready)));
    button.position.set(fly * 0.9, H + 0.05 + fly * 5.6 - fly * fly * 4.9, fly * 0.5); button.rotation.set(fly * 5, 0, -fly * 7);
    cap.position.y = open > 0 ? -0.09 * press : Math.max(0, Math.sin(time * 3.4)) * 0.05 - 0.02;
  };

  // ---- coriandoli ----
  const dice = luck(41), each = rich ? 34 : 16, colors = ['#D9482F', '#EBAA37', '#2F6673', '#FFF5E1'];
  const crowds = colors.map(c => new Crowd(look, dressed(block(0.11, 0.008, 0.075), 1, c), each, { ink: false, shadow: false }));
  const bits = crowds.map(() => Array.from({ length: each }, () => ({ a: dice() * 6.283, out: 0.7 + dice() * 2.6, up: 5.2 + dice() * 3.6, wait: dice() * 0.35, spin: 4 + dice() * 9, sway: dice() * 6 })));
  set.confetti = new THREE.Group(); for (const c of crowds) set.confetti.add(c.group); set.confetti.visible = false; world.add(set.confetti);
  /** Una curva a mano: salgono con la spinta, poi scendono piano sventolando e restano per terra. */
  set.toss = open => {
    set.confetti.visible = open > 0.12 && open < 14;
    if (!set.confetti.visible) return;
    const away = 1 - over(open, 11, 14);
    crowds.forEach((crowd, n) => {
      bits[n].forEach((b, i) => {
        const t = Math.max(0, open - 0.12 - b.wait), rise = Math.min(t, 0.62), high = 0.9 + b.up * rise - b.up / 1.24 * rise * rise, fall = Math.max(0, t - 0.62), y = Math.max(0.012 + n * 0.004, high - fall * 1.15 - Math.min(fall, 0.5) * 0.3), down = y < 0.03;
        const r = b.out * (1 - Math.exp(-t * 1.7)), sway = down ? 0 : Math.sin(t * 2.6 + b.sway) * 0.16;
        const stop = down ? 0 : 1, turn = b.spin * t * stop;
        crowd.set(i, Math.cos(b.a) * r + sway, y, Math.sin(b.a) * r + sway * 0.6, t > 0 ? away : 0, down ? 0 : turn, b.a * 3 + (down ? b.sway : turn * 0.4), down ? 0 : turn * 0.7);
      });
      crowd.done();
    });
  };

  // ---- la festa di notte: filo di lucine, macchie di colore ----
  set.party = hide(new THREE.Group());
  const bulbs = [], wire = [], rope = t => [NIGHT - 6.6 + 13.2 * t, 4.05 - Math.sin(t * Math.PI) * 0.42, -1.9];
  for (let i = 0; i < 21; i++) { const [x, y, z] = rope((i + 0.5) / 21); if (Math.abs(i - 10) > 0) bulbs.push(dressed(new THREE.SphereGeometry(0.075, 8, 6).translate(x, y - 0.11, z), 0, ['#FFE2A0', '#FF9C7A', '#FFF5E1', '#9ED7DF'][i % 4])); }
  const curve = new THREE.CatmullRomCurve3(Array.from({ length: 9 }, (_, i) => new THREE.Vector3(...rope(i / 8))));
  wire.push(dressed(new THREE.TubeGeometry(curve, 24, 0.014, 4), 0, '#2A2230'), dressed(new THREE.CylinderGeometry(0.012, 0.012, 0.3, 4).translate(NIGHT, 3.5, -1.9), 0, '#2A2230'));
  const lights = shining(look, joined(bulbs), '#FFFFFF', 1.9), rig = solid(look, joined(wire), { ink: false, shadow: false });
  lights.power = 1; set.party.add(lights, rig);
  set.spots = ['#D9482F', '#EBAA37', '#4FA7B8', '#8FBF63'].slice(0, rich ? 4 : 3).map((c, i) => { const s = shining(look, dressed(disc(1.25, 0, 0, 0, 28), 0, '#FFFFFF'), c, 1.2); s.position.y = 0.04 + i * 0.004; set.party.add(s); return s; });
  return set;
}
export { ease };
