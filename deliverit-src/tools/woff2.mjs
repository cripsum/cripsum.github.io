// Da TTF a WOFF2 con quello che c'è in Node: le tabelle restano com'erano (nessuna trasformazione), le stringe Brotli.
import zlib from 'node:zlib';

const KNOWN = ['cmap', 'head', 'hhea', 'hmtx', 'maxp', 'name', 'OS/2', 'post', 'cvt ', 'fpgm', 'glyf', 'loca', 'prep', 'CFF ', 'VORG', 'EBDT', 'EBLC', 'gasp', 'hdmx', 'kern', 'LTSH', 'PCLT', 'VDMX', 'vhea', 'vmtx', 'BASE', 'GDEF', 'GPOS', 'GSUB'];
const base128 = n => { const out = [n & 127]; while ((n >>>= 7)) out.unshift(n & 127 | 128); return out; };

export function woff2(ttf) {
  const count = ttf.readUInt16BE(4), tables = [];
  for (let i = 0; i < count; i++) {
    const o = 12 + i * 16, tag = ttf.toString('latin1', o, o + 4), at = ttf.readUInt32BE(o + 8), length = ttf.readUInt32BE(o + 12);
    if (tag !== 'DSIG') tables.push({ tag, data: ttf.subarray(at, at + length) });
  }
  // glyf e loca vogliono stare vicine
  tables.sort((a, b) => a.tag < b.tag ? -1 : 1);
  const loca = tables.splice(tables.findIndex(t => t.tag === 'loca'), 1)[0];
  if (loca) tables.splice(tables.findIndex(t => t.tag === 'glyf') + 1, 0, loca);
  const directory = [];
  for (const { tag, data } of tables) {
    const known = KNOWN.indexOf(tag), plain = tag === 'glyf' || tag === 'loca' ? 3 : 0; // 3 = «non trasformata»
    directory.push((known < 0 ? 63 : known) | plain << 6);
    if (known < 0) directory.push(...Buffer.from(tag, 'latin1'));
    directory.push(...base128(data.length));
  }
  const body = zlib.brotliCompressSync(Buffer.concat(tables.map(t => t.data)), { params: { [zlib.constants.BROTLI_PARAM_MODE]: zlib.constants.BROTLI_MODE_FONT, [zlib.constants.BROTLI_PARAM_QUALITY]: 11 } });
  const sfnt = 12 + tables.length * 16 + tables.reduce((n, t) => n + (t.data.length + 3 & ~3), 0);
  const head = Buffer.alloc(48), start = 48 + directory.length + body.length, total = start + 3 & ~3;
  head.write('wOF2', 0, 'latin1'); ttf.copy(head, 4, 0, 4); head.writeUInt32BE(total, 8); head.writeUInt16BE(tables.length, 12);
  head.writeUInt32BE(sfnt, 16); head.writeUInt32BE(body.length, 20); head.writeUInt16BE(1, 24);
  return Buffer.concat([head, Buffer.from(directory), body, Buffer.alloc(total - start)]);
}
