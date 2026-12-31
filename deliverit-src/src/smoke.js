// Il fumo di cartone: palle tonde a due toni. Una nuvola nella piazza, e una davanti alla camera che copre il cambio di scena.
import * as THREE from 'three';
import { Crowd, ease, luck, pop, span } from './pieces.js';

// a due toni con il contorno, come i fumetti: con la luce vera sembravano sassi
const smoke = () => new THREE.ShaderMaterial({
  toneMapped: false, uniforms: { tint: { value: new THREE.Color(1, 1, 1) } },
  vertexShader: 'varying vec3 n, v; void main() { vec4 p = modelViewMatrix * instanceMatrix * vec4(position, 1.0); n = normalMatrix * mat3(instanceMatrix) * normal; v = -p.xyz; gl_Position = projectionMatrix * p; }',
  fragmentShader: `uniform vec3 tint; varying vec3 n, v;
    void main() {
      vec3 N = normalize(n); float up = dot(N, normalize(vec3(-0.35, 0.78, 0.5))), face = dot(N, normalize(v)), w = fwidth(up) + 0.002, e = fwidth(face) + 0.002;
      vec3 c = mix(vec3(0.60, 0.46, 0.31), vec3(0.83, 0.70, 0.52), smoothstep(-0.42 - w, -0.42 + w, up)); c = mix(c, vec3(1.0, 0.92, 0.78), smoothstep(0.12 - w, 0.12 + w, up));
      c = mix(vec3(0.16, 0.09, 0.06), c, smoothstep(0.17 - e, 0.17 + e, face));
      gl_FragColor = vec4(c * tint, 1.0);
      #include <colorspace_fragment>
    }`
});
const ball = detail => new THREE.IcosahedronGeometry(1, detail);

export class Blast {
  constructor(look, world, count, x, z) {
    this.crowd = new Crowd(look, ball(4), count, { ink: false, material: smoke() }); this.crowd.meshes[0].receiveShadow = false; this.crowd.group.position.set(x, 0, z); this.crowd.group.visible = false; world.add(this.crowd.group);
    const r = luck(7);
    this.puffs = Array.from({ length: count }, (_, i) => { const a = r() * 6.283, d = 0.6 + r() * 4.8; return { x: Math.cos(a) * d * 1.45, y: 0.4 + r() * 3.3 * (1 - d / 9), z: Math.sin(a) * d * 0.85, size: 0.55 + r() * 1.25, wait: d * 0.035 + r() * 0.08, drift: r() }; });
  }
  /** t: secondi dal botto; clear: 0-1 quanto si è aperto. */
  pose(t, time) {
    this.crowd.group.visible = t > 0.1;
    if (t <= 0.1) return;
    this.puffs.forEach((p, i) => {
      const k = span(t, 0.1 + p.wait, 0.62 + p.wait), out = 1 - (1 - k) ** 3, thin = ease(span(t, 1.15 + p.wait * 2, 3)), size = p.size * pop(k) * (1 - thin) * (1 + Math.sin(time * 1.1 + i) * 0.03);
      this.crowd.set(i, p.x * out * (1 + thin * 0.25), (p.y + thin * 1.3) * (0.35 + 0.65 * out), p.z * out, [size, size * 0.92, size], 0, p.drift * 6);
    });
    this.crowd.done();
  }
}

export class Curtain {
  constructor(look, camera) {
    this.camera = camera;
    this.count = 74; this.material = smoke(); this.crowd = new Crowd(look, ball(4), this.count, { ink: false, shadow: false, material: this.material }); this.crowd.meshes[0].receiveShadow = false; this.crowd.group.visible = false;
    camera.add(this.crowd.group);
    const r = luck(23); this.puffs = Array.from({ length: this.count }, () => ({ jx: r() - 0.5, jy: r() - 0.5, z: r(), size: r(), wait: r() }));
  }
  /** cover: 0-1 mentre si chiude; clear: 0-1 mentre si apre. */
  pose(cover, clear, time, dark = 0) {
    this.material.uniforms.tint.value.setRGB(1 - dark * 0.72, 1 - dark * 0.66, 1 - dark * 0.42);
    this.crowd.group.visible = cover > 0.001 && clear < 0.999;
    if (!this.crowd.group.visible) return;
    const m = this.camera.projectionMatrix.elements, wide = m[5] > m[0], nx = wide ? 10 : 6, ny = wide ? 6 : 10, D = 3.2;
    for (let i = 0; i < this.count; i++) {
      const p = this.puffs[i], n = i % (nx * ny), cx = n % nx, cy = Math.floor(n / nx), extra = i >= nx * ny;
      const u = extra ? p.jx * 1.7 : ((cx + 0.5 + p.jx * 0.35) / nx * 2 - 1) * 1.12, v = extra ? p.jy * 1.7 : ((cy + 0.5 + p.jy * 0.35) / ny * 2 - 1) * 1.12;
      const far = Math.hypot(u, v) / 1.6, d = D + (p.z - 0.5) * 0.7, cell = Math.max(2.24 / nx / m[0], 2.24 / ny / m[5]) * D;
      const k = pop(span(cover, (1 - v) * 0.12 + p.wait * 0.12, 0.72 + p.wait * 0.2)), o = ease(span(clear, (1.1 - far) * 0.35 + p.wait * 0.12, 0.8 + p.wait * 0.2));
      const size = cell * (0.8 + p.size * 0.42) * k * (1 - o) * (1 + Math.sin(time * 1.3 + i * 2) * 0.015);
      const x = (u * (1 + o * 0.9) + m[8]) * d / m[0], y = (v - (1 - Math.min(1, k)) * 1.3 + o * 0.5 + m[9]) * d / m[5];
      this.crowd.set(i, x, y, -d, size, 0, p.jx * 6);
    }
    this.crowd.done();
  }
}
