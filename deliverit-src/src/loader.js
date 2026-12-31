// Scarica i modelli stretti (.bin), li apre e li passa alla libreria del gioco. Conta la percentuale vera e riprova se cade la linea.
import * as THREE from 'three';
import { SIZES, WORLD } from './generated/pack.js';

export const root = new URL(document.documentElement.dataset.root, location.href).href;
export const base = root + WORLD;
export const manager = new THREE.LoadingManager();
const ready = new Map();
manager.setURLModifier(url => ready.get(url) ?? url);

async function bytes(path, count) {
  for (let turn = 0; ; turn++) {
    try {
      const answer = await fetch(base + path);
      if (!answer.ok) throw new Error(`${path}: ${answer.status}`);
      if (!answer.body || !count) return new Uint8Array(await answer.arrayBuffer());
      const reader = answer.body.getReader(), parts = [];
      let size = 0;
      for (;;) { const { done, value } = await reader.read(); if (done) break; parts.push(value); size += value.length; count(path, size); }
      const all = new Uint8Array(size);
      let at = 0;
      for (const p of parts) { all.set(p, at); at += p.length; }
      return all;
    } catch (error) {
      if (turn >= 3) throw error;
      await new Promise(r => setTimeout(r, 600 * 2 ** turn));
    }
  }
}

/** Le due immagini delle superfici: si scaricano qui per contarle, poi la libreria le ritrova nella memoria del browser. */
export const textures = count => Promise.all(['textures/surfaces.webp', 'textures/leaves.webp'].map(f => bytes(f, count)));

const asked = new Map();
/** Un modello, una volta sola. */
export function model(look, path, options, count) {
  const key = path + JSON.stringify(options ?? {});
  if (!asked.has(key)) asked.set(key, (async () => {
    const packed = await bytes(path + '.bin', count);
    const open = packed[0] === 0x1f && packed[1] === 0x8b ? await new Response(new Blob([packed]).stream().pipeThrough(new DecompressionStream('gzip'))).blob() : new Blob([packed]);
    const url = URL.createObjectURL(open), name = `${path}.glb`;
    ready.set(base + name, url);
    try { return await look.load(name, options); } finally { ready.delete(base + name); URL.revokeObjectURL(url); }
  })().catch(error => { asked.delete(key); throw error; }));
  return asked.get(key);
}
export const weight = path => SIZES[path] ?? SIZES[path + '.bin'] ?? 0;
