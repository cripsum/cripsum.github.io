// The look of DELIVER IT! for three.js: the same hand-painted surfaces, two-tone light and ink outlines as the game.
//
//   const look = await loadLook({ base: '/deliverit/', renderer });
//   const truck = await look.load('models/truck.glb');           // { scene, clips }
//   scene.add(truck.scene, look.sun, look.sun.target);
//   every frame: look.update(seconds, camera, renderer);
//
// The models carry everything in their vertices: colour, where they fall on the drawing (TEXCOORD_0 x 64 = metres) and what they are made of
// (TEXCOORD_1.x = surface 0-53). Tested with three.js r188.
import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { MeshoptDecoder } from 'three/addons/libs/meshopt_decoder.module.js';

const TILE = 256, COLUMNS = 8, ROWS = 7, LAYERS = 54;

// per surface: repeats per metre, tone, hue, relief, gloss, mirror, velvet, worn edges (generated from the game)
const TABLE = [
  0.625,.55,.35,.5,.25,0,0,.45, 1.25,.9,.6,.8,.08,0,.05,1, 1.6667,.6,.4,.6,.1,0,.05,.4, 1,1,.7,.8,.3,0,0,.8, .8333,1.1,.8,1,.06,0,0,.9, 1,1.1,.7,1.2,.03,0,.05,.3,
  .7143,.45,.3,.45,.8,.3,0,1, 1.6667,.75,.4,.6,.75,.55,0,.9, 1,1.1,1,1,.18,.05,0,.8, 2.5,.6,.25,.8,.22,0,.1,.6, 2,.35,.2,.35,.65,.1,0,.4, 3.3333,.85,.4,.9,.04,0,.35,.5,
  3.8462,1,.4,1.2,.03,0,.6,.2, 4.1667,.95,.5,.8,.04,0,.35,.9, 4.1667,.5,.3,.65,.45,.05,.05,.8, 3.125,1.1,.6,1.1,.05,0,.8,0, 1.6667,.4,.45,.4,.28,0,.3,.2, .3333,.85,.6,.9,.05,0,0,.6,
  .5,1.1,.9,1.2,.05,0,0,.5, .4167,.95,.6,1.2,.08,0,0,.8, .3125,1.15,.7,1.3,.08,0,0,.8, .3846,.8,.5,.8,.08,0,0,.7, .5,1.1,.8,1.4,.18,0,0,.5, .5,1.05,.6,1.2,.25,.05,0,.5,
  .5,.9,.7,1.4,.45,.2,0,.8, .3333,.9,.4,.9,.14,0,0,.4, .4167,.9,.5,1.1,.12,0,0,.6, .5,1.05,.6,1.5,.2,0,0,.4, .4167,1.15,.9,1.1,.04,0,.25,0, .4167,1.05,.7,1.2,.05,0,0,.2,
  .5556,1.15,.6,1.4,.08,0,0,.2, .3333,.7,.5,1,.1,0,.1,.1, .3333,.45,.6,.9,.35,0,.15,0, 1.1111,1.15,.8,1.2,.1,0,.1,.1, .625,1.25,1,1.4,.08,0,.2,0, .5556,.25,.2,.15,1,.9,0,0,
  1.25,.3,.3,.2,.95,.25,0,.3, .8333,.75,.5,.9,.8,.2,0,.2, 1.6667,.95,.5,1.1,.02,0,.6,0, .5,1.1,.4,.8,.16,0,0,.3, 2.7778,1.1,.6,1.4,.18,0,0,.3, 2.5,1,.7,1.2,.06,0,.1,.6,
  1.6667,.35,.4,.5,.6,.05,.1,0, .625,.95,.8,.7,.45,.05,0,.3, 1.6667,.8,.4,1.3,.6,.35,0,.9, 2.5,1,.6,1,.1,0,.5,0, 1.4286,.75,.45,.75,.04,0,.5,.4, .7143,1,.4,.5,.03,0,.1,.2,
  .4167,.42,.35,.4,.07,0,0,.25, .8333,.7,.55,.4,.34,.03,0,.6, .8333,.8,.6,1,.22,0,0,.4, .625,.85,.8,.25,.8,.1,0,.2, .5,.75,.5,.15,.95,.18,0,.3, 1.6667,.95,.6,.8,.04,0,.1,.4];

const linear = hex => new THREE.Color(hex);

const COMMON = /* glsl */`
  uniform vec3 ambientSky, ambientSide, ambientGround, fogTint;
  uniform vec3 fogRange; // start, 1 / length, strength
  uniform float exposure;

  vec3 roomLight(vec3 n) { return n.y > 0.0 ? mix(ambientSide, ambientSky, n.y) : mix(ambientSide, ambientGround, -n.y); }
  float bands(float v) {
    float w = max(fwidth(v), 0.045);
    return 0.52 * smoothstep(0.07 - w, 0.07 + w, v) + 0.26 * smoothstep(0.5 - w * 2.0, 0.5 + w * 2.0, v) + 0.22 * clamp(v, 0.0, 1.0);
  }
  vec3 skyColor(vec3 d) {
    vec3 c = mix(vec3(0.965, 0.83, 0.63), vec3(0.43, 0.72, 0.79), smoothstep(-0.02, 0.24, d.y));
    return mix(c, vec3(0.105, 0.335, 0.56), smoothstep(0.10, 0.80, d.y));
  }
  vec3 mirrored(vec3 d, float blur) { return mix(fogTint * vec3(0.36, 0.33, 0.34), skyColor(vec3(d.x, max(d.y, 0.02), d.z)), smoothstep(-0.05 - blur, 0.05 + blur, d.y)); }
  vec3 fogged(vec3 c, float away) { float f = clamp((away - fogRange.x) * fogRange.y, 0.0, 1.0); return mix(c, fogTint, f * f * fogRange.z); }

  // the camera of the game: a little warmer, a little more contrast, and bright spots never burn
  vec3 neutral(vec3 x) { const float a = 0.2, b = 0.29, c = 0.24, d = 0.272, e = 0.02, f = 0.3; return (x * (a * x + c * b) + d * e) / (x * (a * x + b) + d * f) - e / f; }
  vec4 developed(vec3 c, float alpha) {
    c *= exposure;
    c = pow(max(c, 0.0) / 0.18, vec3(1.08)) * 0.18;
    c = max(mix(vec3(dot(c, vec3(0.2126, 0.7152, 0.0722))), c, 1.12), 0.0);
    vec3 white = 1.0 / neutral(vec3(5.3));
    c = neutral(c * white) * white;
    return vec4(clamp(c, 0.0, 1.0), alpha);
  }
`;

const TOON_VERTEX = /* glsl */`
  #include <common>
  #include <skinning_pars_vertex>
  #include <shadowmap_pars_vertex>
  attribute vec2 uv1;
  varying vec3 vPlace, vWay, vTint;
  varying vec2 vSpot;
  flat varying int vKind;
  void main() {
    #include <beginnormal_vertex>
    #include <skinbase_vertex>
    #include <skinnormal_vertex>
    #include <defaultnormal_vertex>
    #include <begin_vertex>
    #include <skinning_vertex>
    #include <project_vertex>
    #include <worldpos_vertex>
    #include <shadowmap_vertex>
    vPlace = (modelMatrix * vec4(transformed, 1.0)).xyz;
    vWay = inverseTransformDirection(transformedNormal, viewMatrix);
    vTint = color.rgb;
    vSpot = uv * 64.0;
    vKind = int(uv1.x + 0.5);
  }`;

const TOON_FRAGMENT = /* glsl */`
  precision highp sampler2DArray;
  #include <common>
  #include <packing>
  #include <lights_pars_begin>
  #include <shadowmap_pars_fragment>
  #include <shadowmask_pars_fragment>
  ${COMMON}
  uniform sampler2DArray surfaces;
  uniform vec4 table[${LAYERS * 2}];
  uniform vec3 tint;
  uniform float glow, opacity;
  varying vec3 vPlace, vWay, vTint;
  varying vec2 vSpot;
  flat varying int vKind;

  void main() {
    vec3 n0 = normalize(vWay), n = n0, view = normalize(cameraPosition - vPlace);
    int id = clamp(vKind, 0, ${LAYERS - 1});
    vec4 a = table[id * 2], b = table[id * 2 + 1];
    vec2 spot = vSpot * a.x;
    vec4 t = texture(surfaces, vec3(spot, float(id))); // tone, hue, slope x, slope y
    float tone = (t.r * 2.0 - 1.0) * a.y, hue = (t.g * 2.0 - 1.0) * a.z;

    // the relief of the drawing, without tangents
    vec3 px = dFdx(vPlace), py = dFdy(vPlace);
    vec2 ux = dFdx(spot), uy = dFdy(spot);
    vec3 qx = cross(py, n), qy = cross(n, px);
    float way = sign(dot(px, qx));
    vec3 along = (qx * ux.x + qy * uy.x) * way, across = (qx * ux.y + qy * uy.y) * way;
    float size = max(dot(along, along), dot(across, across));
    if (size > 1e-20) n = normalize(n + (along * (t.b * 2.0 - 1.0) + across * (t.a * 2.0 - 1.0)) * a.w * inversesqrt(size));

    // worn edges and dirty corners: how fast the surface turns tells where they are
    vec3 nx = dFdx(n0), ny = dFdy(n0);
    float turn = (dot(nx, px) + dot(ny, py)) / max(dot(px, px) + dot(py, py), 1e-9);
    float fine = 1.0 - smoothstep(0.004, 0.013, sqrt(max(dot(px, px), dot(py, py))));
    float worn = smoothstep(9.0, 42.0, turn) * b.w * clamp(0.75 + tone * 1.6, 0.0, 1.0) * fine;
    float dirt = smoothstep(9.0, 42.0, -turn) * 0.35 * fine;

    vec3 albedo = vTint * tint * max(0.0, 1.0 + tone) * (1.0 + hue * vec3(0.20, 0.02, -0.24));
    albedo = mix(albedo, albedo * 1.28 + 0.055, worn * 0.8) * (1.0 - dirt);
    float gloss = clamp(b.x * (1.0 + tone * 0.8) - worn * 0.2, 0.0, 1.0);

    vec3 sunWay = vec3(0.0, 1.0, 0.0), sunColor = vec3(0.0);
    #if NUM_DIR_LIGHTS > 0
      sunWay = inverseTransformDirection(directionalLights[0].direction, viewMatrix);
      sunColor = directionalLights[0].color;
    #endif
    float shade = getShadowMask(), slant = dot(n, sunWay), facing = clamp(dot(n, view), 0.0, 1.0);
    // the border between light and shadow follows the brush strokes
    float lit = bands(clamp(slant + (slant > 0.0 ? tone * 0.10 : 0.0), 0.0, 1.0)) * shade;
    float edge = clamp(shade * (1.0 - shade) * 4.0, 0.0, 1.0) * clamp(slant * 3.0, 0.0, 1.0);
    vec3 light = roomLight(n) * (0.80 + 0.32 * facing) + sunColor * lit + sunColor * edge * vec3(0.16, 0.05, 0.0);
    vec3 spread3 = fwidth(n0);
    float spread = dot(spread3, spread3), calm = 1.0 / (1.0 + 60.0 * spread);
    float sharp = exp2(2.0 + gloss * 7.5), wide = 1.0 + sharp * min(spread, 1.0) * 0.5;
    float spark = pow(clamp(dot(n, normalize(view + sunWay)), 0.0, 1.0), sharp / wide);
    spark = mix(spark * 0.35, smoothstep(0.35, 0.62, spark), clamp(gloss * 1.6 - 0.5, 0.0, 1.0)) * gloss / wide;
    vec3 shine = sunColor * spark * shade * clamp(slant * 4.0, 0.0, 1.0);

    float graze = pow(1.0 - facing, 4.0) * calm;
    vec3 color = albedo * light + graze * 0.18 * (0.35 + 0.65 * lit) * sunColor * (albedo * 0.5 + 0.5);
    color += albedo * light * b.z * pow(1.0 - facing, 2.2) * 0.8 * calm; // velvet
    float mirror = b.y * (0.18 + 0.82 * pow(1.0 - facing, 3.0) * calm) * (0.30 + 0.70 * max(shade, clamp(n.y, 0.0, 1.0)));
    if (mirror > 0.004) {
      float metal = clamp(b.y * 1.6 - 0.4, 0.0, 1.0);
      color = mix(color, mirrored(reflect(-view, n), 1.0 - gloss) * mix(vec3(1.0), clamp(albedo * 2.2, 0.0, 1.0), metal), clamp(mirror, 0.0, 1.0));
    }
    color += shine * 0.55 * mix(vec3(1.0), clamp(albedo * 1.8, 0.0, 1.0), clamp(b.y * 1.6 - 0.4, 0.0, 1.0));
    color = mix(color, albedo * max(glow, 1.0), clamp(glow, 0.0, 1.0));
    gl_FragColor = developed(fogged(color, distance(cameraPosition, vPlace)), opacity);
    #include <colorspace_fragment>
  }`;

const GLASS_FRAGMENT = /* glsl */`
  #include <common>
  ${COMMON}
  varying vec3 vPlace, vWay, vTint;
  varying vec2 vSpot;
  flat varying int vKind;
  void main() {
    vec3 n = normalize(vWay), view = normalize(cameraPosition - vPlace);
    if (dot(n, view) < 0.0) n = -n;
    float graze = pow(1.0 - clamp(dot(n, view), 0.0, 1.0), 3.0);
    vec3 seen = mirrored(reflect(-view, n), 0.1);
    float streak = smoothstep(0.02, 0.0, abs(fract((vPlace.x + vPlace.z) * 0.35 + vPlace.y * 0.5) - 0.5) - 0.06) * 0.10;
    gl_FragColor = developed(fogged(seen, distance(cameraPosition, vPlace)), clamp(0.16 + 0.55 * graze + streak, 0.0, 0.85));
    #include <colorspace_fragment>
  }`;

const INK_VERTEX = /* glsl */`
  #include <common>
  #include <skinning_pars_vertex>
  uniform vec2 screen;
  uniform float inkWidth;
  varying vec3 vInk, vPlace;
  void main() {
    #include <beginnormal_vertex>
    #include <skinbase_vertex>
    #include <skinnormal_vertex>
    #include <defaultnormal_vertex>
    #include <begin_vertex>
    #include <skinning_vertex>
    #include <project_vertex>
    vPlace = (modelMatrix * vec4(transformed, 1.0)).xyz;
    vec2 way = (projectionMatrix * vec4(transformedNormal, 0.0)).xy * screen;
    way /= max(length(way), 1e-4);
    float width = inkWidth * (screen.y / 1080.0) * clamp(8.0 / max(gl_Position.w, 0.01), 0.22, 1.0);
    gl_Position.xy += way * width * 2.0 / screen * gl_Position.w;
    vInk = color.rgb * 0.24 * vec3(0.85, 0.62, 0.95);
  }`;

const INK_FRAGMENT = /* glsl */`
  #include <common>
  ${COMMON}
  varying vec3 vInk, vPlace;
  void main() {
    gl_FragColor = developed(fogged(vInk, distance(cameraPosition, vPlace)), 1.0);
    #include <colorspace_fragment>
  }`;

// a twig is a point: the shader opens it towards the camera and moves it with the wind
const LEAF_VERTEX = /* glsl */`
  #include <common>
  attribute vec2 uv1;
  uniform float time;
  varying vec3 vPlace, vWay, vTint;
  varying vec2 vLeaf;
  float luckOf(vec3 p) { return fract(sin(dot(floor(p * 50.0), vec3(12.9898, 78.233, 37.719))) * 43758.5453); }
  void main() {
    vec3 heart = (modelMatrix * vec4(position, 1.0)).xyz, puff = vec3(0.0), at = heart;
    float bend = sin(time * 1.3 + heart.x * 0.4 + heart.z * 0.3);
    if (uv1.x > 125.5) {
      vec2 cell = uv * 4.0, corner = (fract(cell) - 0.5) * 2.033;
      float luck = luckOf(heart), turn = luck * 6.2832 + sin(time * 2.1 + luck * 40.0) * 0.12, half_ = color.a * 2.0;
      corner = mat2(cos(turn), sin(turn), -sin(turn), cos(turn)) * corner;
      vec3 right = vec3(viewMatrix[0][0], viewMatrix[1][0], viewMatrix[2][0]), up = vec3(viewMatrix[0][1], viewMatrix[1][1], viewMatrix[2][1]);
      puff = right * corner.x + up * corner.y;
      at += puff * half_ + vec3(bend, 0.0, bend * 0.6) * (0.03 + half_ * 0.06);
    } else at += vec3(bend, 0.0, bend * 0.6) * color.a * 0.08;
    vPlace = at;
    vWay = normalize(mat3(modelMatrix) * normal) + puff * 0.55;
    vTint = color.rgb;
    vLeaf = uv;
    gl_Position = projectionMatrix * viewMatrix * vec4(at, 1.0);
  }`;

const LEAF_FRAGMENT = /* glsl */`
  #include <common>
  #include <lights_pars_begin>
  ${COMMON}
  uniform sampler2D leaves;
  varying vec3 vPlace, vWay, vTint;
  varying vec2 vLeaf;
  void main() {
    vec4 t = texture2D(leaves, vLeaf);
    float cut = clamp((t.a - 0.42) / max(fwidth(t.a), 1e-4) + 0.5, 0.0, 1.0);
    if (cut < 0.02) discard;
    float tone = t.r * 2.0 - 1.0, hue = t.g * 2.0 - 1.0;
    vec3 albedo = vTint * max(0.12, 1.0 + tone * 0.95) * (1.0 + hue * vec3(0.42, 0.03, -0.30));
    vec3 n = normalize(vWay), view = normalize(cameraPosition - vPlace), sunWay = vec3(0.0, 1.0, 0.0), sunColor = vec3(0.0);
    #if NUM_DIR_LIGHTS > 0
      sunWay = inverseTransformDirection(directionalLights[0].direction, viewMatrix);
      sunColor = directionalLights[0].color;
    #endif
    float lit = bands(clamp(dot(n, sunWay) * 0.72 + 0.24 + (t.b - 0.5) * 0.30, 0.0, 1.0));
    vec3 color = albedo * (roomLight(n) * (0.62 + 0.42 * t.b) + sunColor * lit);
    color += albedo * vec3(1.25, 1.15, 0.45) * sunColor * pow(clamp(dot(-view, sunWay), 0.0, 1.0), 3.0) * (0.35 + 0.65 * t.b) * 0.75;
    gl_FragColor = developed(fogged(color, distance(cameraPosition, vPlace)), cut);
    #include <colorspace_fragment>
  }`;

/** The sheet is a grey picture with four panels (tone, hue, slope x, slope y) of 8 x 7 drawings: it becomes one texture with 54 layers. */
async function readSurfaces(url, anisotropy) {
  const picture = await createImageBitmap(await (await fetch(url)).blob(), { colorSpaceConversion: 'none', premultiplyAlpha: 'none' });
  const { width, height } = picture;
  const canvas = new OffscreenCanvas(width, height), pen = canvas.getContext('2d', { willReadFrequently: true });
  pen.drawImage(picture, 0, 0);
  const all = new Uint32Array(pen.getImageData(0, 0, width, height).data.buffer), out = new Uint8Array(TILE * TILE * 4 * LAYERS);
  for (let layer = 0, o = 0; layer < LAYERS; layer++) {
    const x0 = layer % COLUMNS * TILE, y0 = Math.floor(layer / COLUMNS) * TILE;
    for (let y = TILE - 1; y >= 0; y--) for (let x = 0; x < TILE; x++) { // Unity counts from the bottom
      const i = (y0 + y) * width + x0 + x, right = COLUMNS * TILE, below = ROWS * TILE * width;
      out[o++] = all[i] & 255; out[o++] = all[i + right] & 255; out[o++] = all[i + below] & 255; out[o++] = all[i + below + right] & 255;
    }
  }
  const texture = new THREE.DataArrayTexture(out, TILE, TILE, LAYERS);
  Object.assign(texture, { format: THREE.RGBAFormat, wrapS: THREE.RepeatWrapping, wrapT: THREE.RepeatWrapping, minFilter: THREE.LinearMipmapLinearFilter, magFilter: THREE.LinearFilter, generateMipmaps: true, anisotropy, needsUpdate: true });
  return texture;
}

export async function loadLook({ base = './', renderer, manager, shadowSize = 2048, shadowReach = 14 } = {}) {
  const anisotropy = Math.min(8, renderer.capabilities.getMaxAnisotropy());
  const [surfaces, leaves] = await Promise.all([
    readSurfaces(base + 'textures/surfaces.webp', anisotropy),
    new THREE.TextureLoader(manager).loadAsync(base + 'textures/leaves.webp')
  ]);
  leaves.colorSpace = THREE.NoColorSpace;

  // the same sun as the game, at the same height
  const sun = new THREE.DirectionalLight('#FFEFD0', 1.25);
  sun.position.set(12, 13.2, 9.5);
  sun.castShadow = true;
  sun.shadow.mapSize.set(shadowSize, shadowSize);
  sun.shadow.normalBias = 0.03;
  sun.shadow.bias = -0.0004;
  sun.shadow.radius = 3;
  Object.assign(sun.shadow.camera, { left: -shadowReach, right: shadowReach, top: shadowReach, bottom: -shadowReach, near: 1, far: 60 });

  // shared by every material: change a value here and the whole page follows (evening, fog, brighter...)
  const shared = {
    ambientSky: { value: linear('#93A9C9') }, ambientSide: { value: linear('#8A83A3') }, ambientGround: { value: linear('#7C6A66') },
    fogTint: { value: linear('#E9D3AE') }, fogRange: { value: new THREE.Vector3(60, 1 / 140, 0.85) }, exposure: { value: 1.09 },
    time: { value: 0 }, screen: { value: new THREE.Vector2(1920, 1080) }, inkWidth: { value: 1.7 },
    surfaces: { value: surfaces }, leaves: { value: leaves }, table: { value: Array.from({ length: LAYERS * 2 }, (_, i) => new THREE.Vector4(...TABLE.slice(i * 4, i * 4 + 4))) }
  };

  function material({ vertex = TOON_VERTEX, fragment = TOON_FRAGMENT, lights = true, uniforms = {}, ...rest }) {
    const own = lights ? THREE.UniformsUtils.clone(THREE.UniformsLib.lights) : {};
    return new THREE.ShaderMaterial({ vertexShader: vertex, fragmentShader: fragment, lights, vertexColors: true, toneMapped: false, uniforms: { ...own, ...shared, ...uniforms }, ...rest });
  }

  const toon = ({ tint = '#FFFFFF', glow = 0 } = {}) => material({ uniforms: { tint: { value: linear(tint) }, glow: { value: glow }, opacity: { value: 1 } } });
  const materials = {
    toon: toon(), glow: toon({ glow: 1.6 }), screen: toon({ tint: '#3A4750', glow: 0.5 }), mirror: toon({ tint: '#C9D6DC' }),
    glass: material({ fragment: GLASS_FRAGMENT, lights: false, transparent: true, depthWrite: false, side: THREE.DoubleSide }),
    leaves: material({ vertex: LEAF_VERTEX, fragment: LEAF_FRAGMENT, side: THREE.DoubleSide, alphaToCoverage: true,
      // the edge of a leaf must not make the canvas itself transparent: only the colour is written
      blending: THREE.CustomBlending, blendSrc: THREE.OneFactor, blendDst: THREE.ZeroFactor, blendSrcAlpha: THREE.ZeroFactor, blendDstAlpha: THREE.OneFactor }),
    ink: material({ vertex: INK_VERTEX, fragment: INK_FRAGMENT, lights: false, side: THREE.BackSide })
  };

  /** Dresses any model exported from the game. outline: false for what is far away or tiny. */
  function dress(root, { outline = true, shadow = true } = {}) {
    const meshes = [];
    root.traverse(o => { if (o.isMesh && !o.userData.ink) meshes.push(o); });
    for (const mesh of meshes) {
      const kind = mesh.material.name;
      mesh.material = materials[kind] ?? materials.toon;
      mesh.castShadow = shadow && kind !== 'glass' && kind !== 'leaves';
      mesh.receiveShadow = kind !== 'glass';
      if (mesh.isSkinnedMesh) mesh.frustumCulled = false;
      if (kind === 'leaves') mesh.frustumCulled = false;
      if (!outline || kind === 'glass' || kind === 'leaves') continue;
      const ink = mesh.isSkinnedMesh ? new THREE.SkinnedMesh(mesh.geometry, materials.ink) : new THREE.Mesh(mesh.geometry, materials.ink);
      if (mesh.isSkinnedMesh) { ink.bind(mesh.skeleton, mesh.bindMatrix); ink.frustumCulled = false; }
      ink.userData.ink = true;
      ink.position.copy(mesh.position); ink.quaternion.copy(mesh.quaternion); ink.scale.copy(mesh.scale);
      mesh.isSkinnedMesh ? mesh.parent.add(ink) : (ink.position.set(0, 0, 0), ink.quaternion.identity(), ink.scale.set(1, 1, 1), mesh.add(ink));
    }
    return root;
  }

  /** Turns a lamp of a vehicle on or off: lamp(truck.scene.getObjectByName('Head'), true). */
  const burning = toon({ glow: 2.4 });
  function lamp(node, on) {
    node.traverse(o => { if (o.isMesh && !o.userData.ink) o.material = on ? burning : materials.toon; });
  }

  const loader = new GLTFLoader(manager).setMeshoptDecoder(MeshoptDecoder);
  async function load(path, options) {
    const gltf = await loader.loadAsync(base + path);
    return { scene: dress(gltf.scene, options), clips: gltf.animations };
  }

  /** A flat piece of ground, or a painted line: floor(80, 8, 19, '#8E8A86'). The surface numbers are in PAGINA.md. */
  function floor(width, depth, surface, color, { u = 0, v = 0 } = {}) {
    const geometry = new THREE.PlaneGeometry(width, depth).rotateX(-Math.PI / 2), at = geometry.attributes.position, c = new THREE.Color(color);
    const each = f => new Float32Array(Array.from({ length: at.count }, (_, i) => f(i)).flat());
    geometry.setAttribute('uv', new THREE.BufferAttribute(each(i => [(at.getX(i) + u) / 64, (at.getZ(i) + v) / 64]), 2)); // metres / 64
    geometry.setAttribute('uv1', new THREE.BufferAttribute(each(() => [surface, 0]), 2));
    geometry.setAttribute('color', new THREE.BufferAttribute(each(() => c.toArray()), 3));
    const mesh = new THREE.Mesh(geometry, materials.toon);
    mesh.receiveShadow = true;
    return mesh;
  }

  // the skies of the game. blendMood('day', 'night', 0.3) can follow the scroll
  const MOODS = {
    day: { sun: '#FFEFD0', power: 1.25, sky: '#93A9C9', side: '#8A83A3', ground: '#7C6A66', fog: '#F2DFC0', near: 45, far: 330 },
    storm: { sun: '#DEE5EE', power: 0.5, sky: '#93A9C9', side: '#8A83A3', ground: '#7C6A66', fog: '#697078', near: 22, far: 200 },
    snow: { sun: '#E3EAF5', power: 1.05, sky: '#93A9C9', side: '#8A83A3', ground: '#7C6A66', fog: '#E6EBEE', near: 16, far: 170 },
    night: { sun: '#3D4F85', power: 1.25, sky: '#33406B', side: '#292B4F', ground: '#1A1A2E', fog: '#1C2545', near: 45, far: 330 }
  };
  const one = new THREE.Color();
  function blendMood(from, to = from, t = 0) {
    const a = MOODS[from], b = MOODS[to], mix = key => new THREE.Color(a[key]).lerp(one.set(b[key]), t);
    sun.color.copy(mix('sun')); sun.intensity = a.power + (b.power - a.power) * t;
    shared.ambientSky.value.copy(mix('sky')); shared.ambientSide.value.copy(mix('side')); shared.ambientGround.value.copy(mix('ground'));
    const near = a.near + (b.near - a.near) * t, far = a.far + (b.far - a.far) * t;
    shared.fogTint.value.copy(mix('fog')); shared.fogRange.value.set(near, 1 / (far - near), 0.85);
    return shared.fogTint.value; // for scene.background, if there is no sky
  }

  function update(seconds, camera, renderer) {
    shared.time.value = seconds;
    renderer.getDrawingBufferSize(shared.screen.value);
  }

  return { sun, shared, materials, material: toon, dress, lamp, floor, blendMood, load, update };
}

/** A courier or a customer: play('walk'), play('hello', { once: true }).then(...). Only one mouth at a time is drawn. */
export class Actor {
  constructor({ scene, clips }) {
    this.scene = scene;
    this.mixer = new THREE.AnimationMixer(scene);
    this.actions = Object.fromEntries(clips.map(c => [c.name, this.mixer.clipAction(c)]));
    this.mouths = [];
    /** Attach here whatever is carried: it follows the arms in carry, carry_walk and throw. */
    this.carry = scene.getObjectByName('Carry');
    scene.traverse(o => { if (/^Mouth\d+$/.test(o.name)) this.mouths.push(o); });
  }

  play(name, { once = false, fade = 0.25, speed = 1 } = {}) {
    const next = this.actions[name];
    if (!next) throw new Error(`no clip "${name}": ${Object.keys(this.actions).join(', ')}`);
    if (next === this.current && !once) return Promise.resolve();
    next.reset().setLoop(once ? THREE.LoopOnce : THREE.LoopRepeat, Infinity);
    next.clampWhenFinished = once;
    next.timeScale = speed;
    next.play();
    if (this.current && this.current !== next) next.crossFadeFrom(this.current, fade, false);
    this.current = next;
    return once ? new Promise(done => {
      const over = e => { if (e.action !== next) return; this.mixer.removeEventListener('finished', over); done(); };
      this.mixer.addEventListener('finished', over);
    }) : Promise.resolve();
  }

  /** Puts a parcel in the arms (null to take it away). Best with the ones as wide as the vase: Vase, Cake, Melon, Egg, Ticking, Pizzas, Penguin. */
  hold(model) {
    if (this.held) this.carry.remove(this.held);
    this.held = model;
    if (!model) return;
    model.position.set(0, 0, 0); model.rotation.set(0, 0, 0); model.updateMatrixWorld(true);
    model.position.copy(new THREE.Box3().setFromObject(model).getCenter(new THREE.Vector3()).negate());
    this.carry.add(model);
  }

  update(seconds) {
    this.mixer.update(seconds);
    // while two clips blend, two mouths are half open: only the bigger one is shown, at full size
    let best = null;
    for (const m of this.mouths) { m.visible = false; if (!best || m.scale.x > best.scale.x) best = m; }
    if (best) { best.visible = true; best.scale.setScalar(1); }
  }
}

/**
 * A vehicle that already knows how to stand on its wheels, steer, lean and open. The front is +Z.
 *   const truck = new Vehicle(await look.load('models/truck.glb'), look); scene.add(truck.scene);
 *   truck.roll(metres); truck.steer(-0.4); truck.open('RearDoor', 1); truck.open('Ramp', 1); truck.lamps('Head', true); truck.seat(actor);
 */
export class Vehicle {
  // how far each door turns when it is open: the rear ones fold flat against the sides, like in the game
  static HINGES = { RearDoor_L: -264, RearDoor_R: 264, CabDoor_L: -78, CabDoor_R: 78, SideDoor_L: -78, SideDoor_R: 78 };

  constructor({ scene }, look) {
    this.look = look;
    /** Move and turn this one: it stands on the ground between the wheels. */
    this.scene = new THREE.Group();
    /** The body alone, for bumps and curves: truck.body.rotation.z = 0.03; the wheels stay down. */
    this.body = scene;
    this.scene.add(scene);
    this.scene.updateMatrixWorld(true);
    const wheels = ['FL', 'FR', 'RL', 'RR'].map(n => scene.getObjectByName('Wheel_' + n)).filter(Boolean), box = new THREE.Box3();
    this.ground = -Math.min(...wheels.map(w => box.setFromObject(w).min.y));
    this.radius = (box.max.y - box.min.y) / 2;
    scene.position.y = this.ground;
    this.scene.updateMatrixWorld(true);
    this.wheels = wheels.map(wheel => {
      const pivot = new THREE.Group();
      pivot.position.copy(wheel.getWorldPosition(new THREE.Vector3()));
      this.scene.add(pivot);
      pivot.updateMatrixWorld(true);
      pivot.attach(wheel);
      return { pivot, wheel, front: wheel.name.startsWith('Wheel_F') };
    });
    this.steering = scene.getObjectByName('SteeringWheel');
  }

  /** How far the vehicle has gone since the last call, in metres. */
  roll(metres) { for (const { wheel } of this.wheels) wheel.rotateX(metres / this.radius); }

  /** Radians, positive to the left as seen by the driver. */
  steer(angle) {
    for (const w of this.wheels) if (w.front) w.pivot.rotation.y = angle;
    if (this.steering) { this.wheelRest ??= this.steering.quaternion.clone(); this.steering.quaternion.copy(this.wheelRest).multiply(new THREE.Quaternion().setFromAxisAngle(this.column ??= new THREE.Vector3(0, 0, 1), -angle * 4)); }
  }

  /** open('RearDoor', 0..1) moves both doors, open('RearDoor_L', 1) only one. open('Ramp', 1) slides the ramp out, then lays it on the ground. */
  open(what, amount) {
    for (const [name, most] of Object.entries(Vehicle.HINGES)) {
      const door = name.startsWith(what) && this.scene.getObjectByName(name);
      if (door) door.rotation.y = most * amount * Math.PI / 180;
    }
    const ramp = what === 'Ramp' && this.scene.getObjectByName('Ramp');
    if (!ramp) return;
    this.rampAt ??= { place: ramp.position.clone(), length: new THREE.Box3().setFromObject(ramp).getSize(new THREE.Vector3()).z };
    const { place, length } = this.rampAt, out = Math.min(amount / 0.6, 1), down = Math.max((amount - 0.6) / 0.4, 0);
    ramp.position.set(place.x, place.y + 0.058 * out, place.z - (length + 0.02) * out);
    ramp.rotation.x = -Math.asin(Math.min((place.y + 0.058 + this.ground) / length, 1)) * down;
  }

  /** 'Head', 'Brake', 'Reverse', 'BlinkL', 'BlinkR'. */
  lamps(which, on) { const node = this.scene.getObjectByName(which); if (node) this.look.lamp(node, on); }

  /** Puts somebody on board: the clips "drive" and "ride" already sit in the right seat of the truck. */
  seat(actor, clip = 'drive') { actor.scene.position.set(0, 0, 0); actor.scene.rotation.set(0, 0, 0); this.body.add(actor.scene); actor.play(clip, { fade: 0 }); }
}
