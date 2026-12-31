// L'ora del giorno e il tempo: cielo, aria, pioggia e neve. Tutto dipende da un numero, quindi torna indietro.
import * as THREE from 'three';
import { developed, lerp } from './pieces.js';

const SKIES = { day: ['#4A93BE', '#A9D3DC'], storm: ['#4E565F', '#69727A'], snow: ['#A9B9C4', '#CFDADF'], night: ['#0B1230', '#18224A'] };
const WET = { day: 0, storm: 1, snow: 0.15, night: 0 }, WHITE = { day: 0, storm: 0, snow: 1, night: 0.15 }, DARK = { day: 0, storm: 0.2, snow: 0, night: 1 }, FALL = { day: 0, storm: 1, snow: 1, night: 0 };

export class Weather {
  constructor(look, world, scene, count) {
    Object.assign(this, { look, scene, state: '', wet: 0, white: 0, dark: 0, fall: 0 });
    this.low = new THREE.Color();
    this.sky = new THREE.Mesh(new THREE.SphereGeometry(300, 24, 16), new THREE.ShaderMaterial({
      side: THREE.BackSide, depthWrite: false, depthTest: false, toneMapped: false,
      uniforms: { top: { value: new THREE.Color() }, middle: { value: new THREE.Color() }, low: { value: this.low }, clouds: { value: 1 }, drift: { value: 0 } },
      vertexShader: 'varying vec3 way; void main() { way = position; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }',
      // nuvole a cuscino, a due toni come tutto il resto
      fragmentShader: `uniform vec3 top, middle, low; uniform float clouds, drift; varying vec3 way;
        float puff(vec2 p, vec2 at, float r) { p -= at; p.y *= 1.5; return r - length(p); }
        float cloud(vec2 p) { float d = puff(p, vec2(0.0), 0.10); d = max(d, puff(p, vec2(0.11, -0.012), 0.075)); d = max(d, puff(p, vec2(-0.12, -0.016), 0.07)); d = max(d, puff(p, vec2(0.045, 0.045), 0.075)); d = max(d, puff(p, vec2(0.2, -0.03), 0.045)); d = max(d, puff(p, vec2(-0.2, -0.032), 0.042)); return p.y < -0.045 ? -1.0 : d; }
        void main() {
          vec3 d = normalize(way); float h = max(d.y, 0.0);
          vec3 c = mix(low, middle, smoothstep(0.0, 0.17, h)); c = mix(c, top, smoothstep(0.10, 0.72, h));
          if (clouds > 0.01 && d.y > 0.04) {
            float turn = atan(d.x, -d.z) + drift, cell = floor(turn / 0.62), luck = fract(sin(cell * 12.9898) * 43758.5453);
            vec2 p = vec2(turn - (cell + 0.5) * 0.62 + (luck - 0.5) * 0.12, d.y - 0.24 - luck * 0.17) / (0.75 + luck * 0.5);
            float a = cloud(p), b = cloud(p + vec2(0.018, -0.03)), w = min(fwidth(a), 0.01) + 0.001;
            c = mix(c, mix(vec3(0.80, 0.86, 0.88), vec3(0.99, 0.97, 0.92), smoothstep(-0.004, 0.004, b)), smoothstep(-w, w, a) * clouds * 0.92);
          }
          gl_FragColor = vec4(c, 1.0);
          #include <colorspace_fragment>
        }`
    }));
    this.sky.renderOrder = -10; this.sky.frustumCulled = false;
    world.add(this.sky);

    // gocce e fiocchi: cadono nello shader e restano al loro posto nel mondo, è la camera che ci passa in mezzo
    const quad = new THREE.InstancedBufferGeometry(), seeds = new Float32Array(count * 4);
    quad.setAttribute('position', new THREE.BufferAttribute(new Float32Array([-1, -1, 0, 1, -1, 0, 1, 1, 0, -1, 1, 0]), 3)); quad.setIndex([0, 1, 2, 0, 2, 3]);
    for (let i = 0; i < seeds.length; i++) seeds[i] = Math.random();
    quad.setAttribute('seed', new THREE.InstancedBufferAttribute(seeds, 4)); quad.instanceCount = count;
    this.drops = new THREE.Mesh(quad, new THREE.ShaderMaterial({
      transparent: true, depthWrite: false, side: THREE.DoubleSide, toneMapped: false,
      uniforms: { time: { value: 0 }, snow: { value: 0 }, amount: { value: 0 }, eye: { value: new THREE.Vector3() }, box: { value: new THREE.Vector3(26, 11, 26) } },
      vertexShader: `attribute vec4 seed; uniform float time, snow, amount; uniform vec3 eye, box; varying vec2 at; varying float soft;
        void main() {
          at = position.xy;
          float speed = mix(13.0 + 4.0 * seed.w, 1.3 + 1.2 * seed.w, snow);
          vec3 p = seed.xyz * box; p.y -= time * speed; p.x -= (box.y - mod(p.y, box.y)) * mix(0.10, 0.0, snow);
          p.x += snow * sin(time * 0.9 + seed.w * 40.0) * 0.5; p.z += snow * cos(time * 0.7 + seed.y * 30.0) * 0.4;
          p.xz = mod(p.xz - eye.xz, box.xz) - box.xz * 0.5 + eye.xz; p.y = mod(p.y, box.y);
          vec4 v = viewMatrix * vec4(p, 1.0);
          soft = smoothstep(1.4, 4.0, -v.z);
          float on = step(seed.w * 0.98 + 0.01, amount);
          vec2 size = mix(vec2(0.011, 0.34), vec2(0.045), snow) * on;
          v.xy += position.xy * size + vec2(position.y * size.y * 0.12 * (1.0 - snow), 0.0);
          gl_Position = projectionMatrix * v;
        }`,
      fragmentShader: `uniform float snow; varying vec2 at; varying float soft;
        void main() { float round = 1.0 - smoothstep(0.72, 1.0, length(at)); gl_FragColor = vec4(mix(vec3(0.80, 0.88, 0.94), vec3(1.0), snow), mix(0.42, 0.95 * round, snow) * soft); #include <colorspace_fragment> }`.replace(' #include', '\n#include').replace('> }', '>\n}')
    }));
    this.drops.frustumCulled = false; this.drops.visible = false; this.drops.renderOrder = 5;
    world.add(this.drops);
    this.colors = Object.fromEntries(Object.entries(SKIES).map(([k, v]) => [k, v.map(c => new THREE.Color(c))]));
  }

  set(from, to = from, t = 0, exposure = 1.09) {
    const key = `${from} ${to} ${t.toFixed(4)} ${exposure.toFixed(3)}`;
    if (key === this.state) return;
    this.state = key;
    const { look } = this, u = this.sky.material.uniforms, mix = table => lerp(table[from], table[to], t);
    look.blendMood(from, to, t);
    look.shared.fogRange.value.z = 1; // l'aria lontana arriva fino in fondo, così l'orizzonte non lascia la riga
    look.shared.exposure.value = exposure;
    developed(look.shared.fogTint.value, exposure, this.low);
    u.top.value.copy(this.colors[from][0]).lerp(this.colors[to][0], t); u.middle.value.copy(this.colors[from][1]).lerp(this.colors[to][1], t);
    u.clouds.value = lerp(from === 'day' ? 1 : 0, to === 'day' ? 1 : 0, t);
    this.wet = mix(WET); this.white = mix(WHITE); this.dark = mix(DARK); this.fall = mix(FALL);
    const d = this.drops.material.uniforms, snowy = (from === 'snow' ? 1 - t : 0) + (to === 'snow' ? t : 0);
    d.snow.value = this.fall > 0 ? Math.min(1, Math.max(0, snowy * 1.6 - 0.3)) : 0;
    d.amount.value = this.fall * lerp(0.72, 1, d.snow.value);
    this.drops.visible = this.fall > 0.01;
  }

  update(time, camera) {
    this.sky.position.copy(camera.position); this.sky.position.y = 0;
    this.sky.material.uniforms.drift.value = time * 0.0035;
    const d = this.drops.material.uniforms;
    d.time.value = time % 3600; d.eye.value.copy(camera.position);
  }
}
