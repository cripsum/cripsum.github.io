// Mostra la pagina costruita su questo computer e sul telefono collegato allo stesso Wi-Fi.
//   npm run guarda       oppure  node tools/server.mjs [porta]
import http from 'node:http';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { gzipSync } from 'node:zlib';

const KINDS = { '.html': 'text/html; charset=utf-8', '.js': 'text/javascript', '.css': 'text/css', '.json': 'application/json', '.svg': 'image/svg+xml', '.png': 'image/png', '.jpg': 'image/jpeg', '.webp': 'image/webp', '.woff2': 'font/woff2', '.mp3': 'audio/mpeg', '.mp4': 'video/mp4', '.bin': 'application/octet-stream', '.zip': 'application/zip', '.txt': 'text/plain', '.xml': 'application/xml' };

export function serve(root, { port = 0, host = '127.0.0.1', builds } = {}) {
  const rules = fs.existsSync(path.join(root, '.htaccess')) ? fs.readFileSync(path.join(root, '.htaccess'), 'utf8') : '';
  const csp = rules.match(/Content-Security-Policy "([^"]+)"/)?.[1].replace('; upgrade-insecure-requests', ''); // qui non c'è https
  const server = http.createServer((ask, answer) => {
    const where = decodeURIComponent(new URL(ask.url, 'http://x').pathname);
    let file = path.join(root, where);
    if (!file.startsWith(path.resolve(root)) || /(^|[\\/])\./.test(path.relative(root, file))) { answer.statusCode = 403; return answer.end(); }
    if (builds && where.startsWith('/files/') && !fs.existsSync(file)) file = path.join(builds, path.basename(where)); // lo zip, direttamente dalla cartella del gioco
    if (fs.existsSync(file) && fs.statSync(file).isDirectory()) file = path.join(file, 'index.html');
    if (csp) answer.setHeader('Content-Security-Policy', csp);
    if (!fs.existsSync(file)) { answer.statusCode = 404; file = path.join(root, '404.html'); if (!fs.existsSync(file)) return answer.end(); }
    const size = fs.statSync(file).size, kind = path.extname(file), range = /^bytes=(\d*)-(\d*)$/.exec(ask.headers.range ?? '');
    answer.setHeader('Content-Type', KINDS[kind] ?? 'application/octet-stream');
    answer.setHeader('Accept-Ranges', 'bytes');
    answer.setHeader('Cache-Control', kind === '.html' ? 'no-cache' : 'public, max-age=31536000, immutable');
    if (kind === '.zip') answer.setHeader('Content-Disposition', 'attachment');
    // come fa Hostinger: testo e codice viaggiano compressi
    if (/gzip/.test(ask.headers['accept-encoding'] ?? '') && ['.html', '.js', '.css', '.json', '.svg', '.xml', '.txt'].includes(kind)) {
      const small = gzipSync(fs.readFileSync(file)); answer.setHeader('Content-Encoding', 'gzip'); answer.setHeader('Content-Length', small.length);
      return answer.end(ask.method === 'HEAD' ? undefined : small);
    }
    let from = 0, to = size - 1;
    if (range && answer.statusCode === 200) {
      from = range[1] ? +range[1] : size - +range[2]; to = range[1] && range[2] ? Math.min(+range[2], size - 1) : size - 1;
      answer.statusCode = 206; answer.setHeader('Content-Range', `bytes ${from}-${to}/${size}`);
    }
    answer.setHeader('Content-Length', to - from + 1);
    if (ask.method === 'HEAD') return answer.end();
    fs.createReadStream(file, { start: from, end: to }).on('error', () => answer.destroy()).pipe(answer);
  });
  return new Promise(ready => server.listen(port, host, () => ready({ port: server.address().port, close: () => server.close() })));
}

if (process.argv[1] === import.meta.filename) {
  const ROOT = path.resolve(import.meta.dirname, '../..');
  const { port } = await serve(path.join(ROOT, 'deliverit'), { port: +(process.argv[2] ?? 5180), host: '0.0.0.0', builds: path.resolve(ROOT, '../../gioco-fico/Builds') });
  console.log(`Su questo computer:  http://localhost:${port}/it/`);
  for (const list of Object.values(os.networkInterfaces())) for (const a of list) if (a.family === 'IPv4' && !a.internal && /^(192\.168|10\.|172\.(1[6-9]|2\d|3[01]))\./.test(a.address + '.')) console.log(`Dal telefono:        http://${a.address}:${port}/it/`);
  console.log('\nLascia aperta questa finestra mentre provi. Per fermarla: Ctrl+C');
}
