// Copia dalla cartella del gioco solo i materiali che la pagina usa. Li legge e basta: di là non cambia niente.
//   node tools/materials.mjs [cartella dei materiali del gioco]
import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';

const ROOT = path.resolve(import.meta.dirname, '..'), HERE = path.join(ROOT, 'materials');
const GAME = path.resolve(process.argv[2] ?? path.join(ROOT, '../../../gioco-fico/Sito/materiali'));
if (!fs.existsSync(path.join(GAME, 'deliverit-look.js'))) throw new Error('Non trovo i materiali del gioco in ' + GAME);

const names = (folder, list) => list.split(' ').map(n => `models/${folder}${n}.glb`);
const COPY = [
  ...names('', 'truck icecream'),
  ...names('people/', 'box letter cone gift crate milk cactus teapot'),
  ...names('houses/', 'house-1 house-2 house-3 house-4 house-5 house-6 house-7 house-8'),
  ...JSON.parse(fs.readFileSync(path.join(GAME, 'parcels.json'), 'utf8')).map(p => p.model),
  ...names('props/', 'TreeRound TreeBirch TreeFir BushA FlowerBed LampClassic Bench PostBox LetterBox PhoneBox Hydrant BinA Cone FuelPump FountainSmall Kiosk CafeTable CafeUmbrella CrateStack Snowman Pigeon'),
  'textures/surfaces.webp', 'textures/leaves.webp', 'parcels.json', 'images/og.jpg',
  ...fs.readdirSync(path.join(GAME, 'sounds')).map(f => 'sounds/' + f),
  ...'ButtonRed ButtonRedDown ButtonTeal ButtonTealDown ButtonCream ButtonCreamDown Board Card TagPaper ClipBoard Sticker'.split(' ').map(n => `ui/${n}.webp`),
  'fonts/Stampino.ttf', 'fonts/Etichetta.ttf', 'fonts/Pennarello.ttf',
  'brand/logo.svg', 'brand/logo-ink.svg', 'brand/ohpy-games.svg', 'brand/icon-32.png', 'brand/icon-180.png', 'brand/icon-192.png', 'brand/icon-512.png',
  'video/trailer-en.mp4'
];
const CLIPS = ['loading', 'chase', 'do-not-open', 'into-the-sea', 'snow-icecream', 'night-rig'];

for (const file of COPY) {
  const to = path.join(HERE, file);
  fs.mkdirSync(path.dirname(to), { recursive: true });
  fs.copyFileSync(path.join(GAME, file), to);
}
fs.copyFileSync(path.join(GAME, 'deliverit-look.js'), path.join(ROOT, 'src/deliverit-look.js'));

// le clip: una misura per computer e una piccola per telefono
const ffmpeg = (...args) => execFileSync('ffmpeg', ['-v', 'error', '-y', ...args]);
fs.mkdirSync(path.join(HERE, 'video'), { recursive: true });
for (const clip of CLIPS) {
  const from = path.join(GAME, 'video', clip);
  for (const [name, width, crf] of [['', 960, 27], ['-s', 640, 29]]) {
    const to = path.join(HERE, 'video', clip + name);
    if (!fs.existsSync(to + '.mp4')) ffmpeg('-i', from + '.mp4', '-an', '-vf', `scale=${width}:-2`, '-c:v', 'libx264', '-preset', 'slow', '-crf', String(crf), '-pix_fmt', 'yuv420p', '-movflags', '+faststart', to + '.mp4');
  }
  if (!fs.existsSync(path.join(HERE, 'video', clip + '.webp'))) ffmpeg('-i', from + '.webp', '-vf', 'scale=640:-2', '-quality', '78', path.join(HERE, 'video', clip + '.webp'));
}
if (!fs.existsSync(path.join(HERE, 'video/trailer.webp'))) ffmpeg('-ss', '6.7', '-i', path.join(GAME, 'video/trailer-en.mp4'), '-frames:v', '1', '-vf', 'scale=1280:-2', '-quality', '80', path.join(HERE, 'video/trailer.webp'));
console.log(COPY.length, 'file copiati,', CLIPS.length, 'clip pronte');
