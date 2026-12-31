// Costruisce la pagina in ../deliverit:  npm run costruisci
// Non carica niente da nessuna parte. La cartella files/ (dove sta lo zip) non viene mai toccata.
import fs from 'node:fs';
import path from 'node:path';
import { createHash } from 'node:crypto';
import { build } from 'vite';
import { pack } from './pack.mjs';
import { page, notFound } from '../page/template.mjs';

const ROOT = path.resolve(import.meta.dirname, '..'), OUT = path.resolve(process.env.USCITA ?? path.join(ROOT, '../deliverit')), HOME = 'https://deliverit.cripsum.com/';
const json = f => JSON.parse(fs.readFileSync(path.join(ROOT, f), 'utf8'));

// si svuota solo una cartella fatta da questo programma
if (fs.existsSync(OUT) && fs.readdirSync(OUT).some(f => f !== 'files') && !fs.existsSync(path.join(OUT, '.fatta-da-publish'))) throw new Error('In ' + OUT + ' ci sono file che non ho messo io: non la tocco');

const packed = pack(), release = json('release.json'), parcels = json('materials/parcels.json');
for (const lang of ['en', 'it']) {
  const file = path.join(ROOT, lang === 'it' ? 'it/index.html' : 'index.html');
  fs.mkdirSync(path.dirname(file), { recursive: true });
  fs.writeFileSync(file, page({ lang, t: json(`page/${lang}.json`), release, parcels, media: packed.media.at, photos: packed.photos, home: HOME }));
}

const TEMP = path.join(ROOT, 'build/pagina' + (process.env.USCITA ? '-' + process.pid : ''));
await build({ root: ROOT, configFile: path.join(ROOT, 'vite.config.js'), logLevel: 'warn', build: { outDir: TEMP, emptyOutDir: true } });

fs.mkdirSync(OUT, { recursive: true });
for (const f of fs.readdirSync(OUT)) if (f !== 'files') fs.rmSync(path.join(OUT, f), { recursive: true, force: true });
fs.writeFileSync(path.join(OUT, '.fatta-da-publish'), 'Cartella costruita da deliverit-src/tools/publish.mjs: non modificarla a mano.\n');
const put = (as, data) => { const to = path.join(OUT, as); fs.mkdirSync(path.dirname(to), { recursive: true }); fs.writeFileSync(to, data); };
fs.cpSync(TEMP, OUT, { recursive: true });
fs.rmSync(TEMP, { recursive: true, force: true });
for (const set of [packed.world, packed.sounds, packed.media]) for (const f of set.files) put(f.as, f.data);
for (const n of [32, 180, 192, 512]) put(`icon-${n}.png`, fs.readFileSync(path.join(ROOT, `materials/brand/icon-${n}.png`)));
put('og.jpg', fs.readFileSync(path.join(ROOT, 'materials/images/og.jpg')));
put('404.html', notFound({ home: HOME }));

// l'unico pezzetto di programma scritto dentro alla pagina: il server lo riconosce dall'impronta
const inline = new Set();
for (const f of ['index.html', 'it/index.html']) for (const [, code] of fs.readFileSync(path.join(OUT, f), 'utf8').matchAll(/<script>([\s\S]*?)<\/script>/g)) inline.add(`'sha256-${createHash('sha256').update(code).digest('base64')}'`);
const csp = `default-src 'self'; script-src 'self' 'wasm-unsafe-eval' ${[...inline].join(' ')}; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https://cripsum.com; connect-src 'self' blob:; media-src 'self' blob:; font-src 'self'; base-uri 'self'; form-action 'none'; object-src 'none'; frame-ancestors 'self'; upgrade-insecure-requests`;
put('.htaccess', fs.readFileSync(path.join(ROOT, 'static/htaccess.txt'), 'utf8').replace('{{csp}}', csp));
put('robots.txt', `User-agent: *\nAllow: /\n\nSitemap: ${HOME}sitemap.xml\n`);
put('sitemap.xml', `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">\n${['', 'it/'].map(p => `  <url><loc>${HOME}${p}</loc><xhtml:link rel="alternate" hreflang="en" href="${HOME}"/><xhtml:link rel="alternate" hreflang="it" href="${HOME}it/"/><xhtml:link rel="alternate" hreflang="x-default" href="${HOME}"/></url>`).join('\n')}\n</urlset>\n`);

const size = dir => fs.readdirSync(dir, { withFileTypes: true }).reduce((n, f) => n + (f.name === 'files' ? 0 : f.isDirectory() ? size(path.join(dir, f.name)) : fs.statSync(path.join(dir, f.name)).size), 0);
console.log(`Pronta in ${OUT} (${(size(OUT) / 1e6).toFixed(1)} MB, versione ${release.version})`);
