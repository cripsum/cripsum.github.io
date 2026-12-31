// Stringe i modelli in file .bin (gzip) e mette tutto in una cartella che prende il nome dal contenuto:
// se cambia un file cambia l'indirizzo, e nessuno vede roba vecchia.
import fs from 'node:fs';
import path from 'node:path';
import zlib from 'node:zlib';
import { createHash } from 'node:crypto';
import { woff2 } from './woff2.mjs';

const ROOT = path.resolve(import.meta.dirname, '..'), FROM = path.join(ROOT, 'materials');
const walk = dir => fs.readdirSync(dir, { withFileTypes: true }).flatMap(f => f.isDirectory() ? walk(path.join(dir, f.name)) : [path.join(dir, f.name)]);

function folder(name, files) {
  const hash = createHash('sha256');
  for (const f of files) hash.update(f.as).update(f.data);
  const at = `${name}-${hash.digest('hex').slice(0, 10)}`;
  return { at, files: files.map(f => ({ as: `${at}/${f.as}`, data: f.data })) };
}

export function pack() {
  const list = dir => walk(path.join(FROM, dir)).map(f => ({ as: path.relative(FROM, f).replaceAll('\\', '/'), data: fs.readFileSync(f) }));
  const models = list('models').map(f => ({ as: f.as.replace('.glb', '.bin'), data: zlib.gzipSync(f.data, { level: 9 }) }));
  const world = folder('3d', [...models, ...list('textures')]);
  const sounds = folder('sounds', list('sounds').map(f => ({ ...f, as: f.as.replace('sounds/', '') })));
  const photos = fs.existsSync(path.join(ROOT, 'photos')) ? walk(path.join(ROOT, 'photos')).map(f => ({ as: path.basename(f), data: fs.readFileSync(f) })) : [];
  const media = folder('media', [...list('video').map(f => ({ ...f, as: f.as.replace('video/', '') })), ...photos]);

  const fonts = path.join(ROOT, 'src/generated');
  fs.mkdirSync(fonts, { recursive: true });
  for (const f of list('fonts')) fs.writeFileSync(path.join(fonts, path.basename(f.as).replace('.ttf', '.woff2')), woff2(f.data));
  const sizes = Object.fromEntries(world.files.map(f => [f.as.slice(world.at.length + 1), f.data.length]));
  fs.writeFileSync(path.join(fonts, 'pack.js'), `// scritto da tools/pack.mjs\nexport const WORLD = '${world.at}/';\nexport const SOUNDS = '${sounds.at}/';\nexport const SIZES = ${JSON.stringify(sizes)};\n`);
  return { world, sounds, media, sizes, photos: new Set(photos.map(p => p.as)) };
}
