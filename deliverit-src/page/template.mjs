// Lo stampo della pagina: uno solo per le due lingue. I testi stanno in en.json e it.json.
const LINKS = { discord: 'https://discord.gg/XdheJHVURw', tiktok: 'https://www.tiktok.com/@ohpygames', youtube: 'https://www.youtube.com/@OHPYGames', cripsum: 'https://cripsum.com/' };
const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);

// Gira prima di tutto il resto: decide subito fra pagina in 3D e pagina ferma, così niente salta mentre si carica.
const START = `(function(){
var d=document.documentElement,c=d.classList,n=navigator,q=location.search,kept={};
try{kept=JSON.parse(localStorage.getItem('deliverit')||'{}')}catch(e){}
c.add('js');
if(/Android|iPhone|iPad|iPod/i.test(n.userAgent)||(n.maxTouchPoints>1&&/Mac/.test(n.platform||'')))c.add('phone');
var calm=matchMedia('(prefers-reduced-motion: reduce)').matches&&!kept.want3d,thrift=n.connection&&n.connection.saveData;
if(/[?&]ferma/.test(q)||calm||thrift||!window.WebGL2RenderingContext||!window.DecompressionStream)return;
c.add('stage','shut');
setTimeout(function(){if(!window.deliveritReady)c.remove('shut')},6500);
})()`;

const ICONS = {
  soundOff: '<path d="M3 9v6h4l5 5V4L7 9zM16.3 8.3l-1.4 1.4 2.3 2.3-2.3 2.3 1.4 1.4 2.3-2.3 2.3 2.3 1.4-1.4-2.3-2.3 2.3-2.3-1.4-1.4-2.3 2.3z"/>',
  soundOn: '<path d="M3 9v6h4l5 5V4L7 9zM15 8.2v7.6c1.5-.7 2.5-2.1 2.5-3.8S16.500 8.900 15 8.200zM15 3.500v2.300c2.700.9 4.700 3.300 4.700 6.200s-2 5.300-4.700 6.200v2.300c4-.9 7-4.400 7-8.500s-3-7.600-7-8.500z"/>',
  play: '<path d="M7 4v16l13-8z"/>', left: '<path d="M16 3v18L4 12z"/>', right: '<path d="M8 3v18l12-9z"/>', down: '<path d="M3 8h18l-9 12z"/>'
};
const icon = name => `<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">${ICONS[name]}</svg>`;

// Chi ha fatto il gioco: solo i nomi del sito, mai quelli veri. Le foto arrivano dal profilo, così se le cambiano lì cambiano anche qui.
const MAKERS = [{ id: 13, name: 'cripsum', role: 'Developer' }, { id: 127, name: 'mychy', role: 'Game designer' }];

export function page({ lang, t, release, parcels, media, photos, home }) {
  const root = lang === 'it' ? '../' : './', path = lang === 'it' ? 'it/' : '', other = lang === 'it' ? 'en' : 'it', otherHref = lang === 'it' ? '../' : './it/';
  const m = f => `${root}${media}/${f}`, zip = `${root}files/${release.file}`, address = (home + path).replace(/^https:\/\//, '').replace(/\/$/, '');
  const meta = t.meta.replace('{mb}', Math.round(release.bytes / 1e6)).replace('{version}', release.version);
  const have = f => photos.has(f);
  const photo = (id, eager) => have(`${id}.webp`) ? `<picture class="photo">${have(`${id}-tall.webp`) ? `<source media="(max-width: 760px)" srcset="${m(`${id}-tall.webp`)}" width="900" height="1000">` : ''}<img src="${m(`${id}.webp`)}" alt="${esc(t.alt[id])}" width="1600" height="900" ${eager ? 'fetchpriority="high"' : 'loading="lazy"'} decoding="async"></picture>` : '<div class="photo"></div>';
  const scene = (id, inside, extra = '') => `
<section class="scene" id="${id}" data-scene="${id}"${have(`${id}.webp`) ? ` data-photo="${m(`${id}.webp`)}" data-photo-tall="${m(`${id}-tall.webp`)}"` : ''}${extra}>
  ${photo(id, id === 'yard')}
  <div class="hold">${inside}</div>
</section>`;
  const heading = (text, level = 2, cls = '') => `<h${level} class="sign ${cls}"><span>${esc(text)}</span></h${level}>`;
  const downloadButton = (cls = 'btn red') => `<a class="${cls}" data-download href="${zip}" download><span>${esc(t.getBeta)}</span></a>`;
  const shareButton = `<button type="button" class="btn red" data-share hidden><span>${esc(t.share)}</span></button>`;
  const discord = `<a class="btn teal" href="${LINKS.discord}" rel="noopener"><span>${esc(t.discord)}</span></a>`;

  const game = {
    '@context': 'https://schema.org', '@type': 'VideoGame', name: 'DELIVER IT!', url: home + path, description: t.description, image: home + 'og.jpg', inLanguage: ['en', 'it'],
    gamePlatform: 'PC game', operatingSystem: 'Windows 10, Windows 11', applicationCategory: 'Game', softwareVersion: release.version, playMode: ['CoOp', 'SinglePlayer'],
    numberOfPlayers: { '@type': 'QuantitativeValue', minValue: 1, maxValue: 6 }, author: { '@type': 'Organization', name: 'OHPY Games' }, publisher: { '@type': 'Organization', name: 'OHPY Games' },
    sameAs: [LINKS.tiktok, LINKS.youtube, LINKS.discord]
  };

  return `<!doctype html>
<html lang="${lang}" data-root="${root}" data-address="${home}${path}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>${esc(t.title)}</title>
<meta name="description" content="${esc(t.description)}">
<meta name="theme-color" content="#2F6673">
<script>${START}</script>
<link rel="canonical" href="${home}${path}">
<link rel="alternate" hreflang="en" href="${home}">
<link rel="alternate" hreflang="it" href="${home}it/">
<link rel="alternate" hreflang="x-default" href="${home}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="DELIVER IT!">
<meta property="og:title" content="${esc(t.title)}">
<meta property="og:description" content="${esc(t.description)}">
<meta property="og:url" content="${home}${path}">
<meta property="og:image" content="${home}og.jpg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="${esc(t.alt.yard)}">
<meta property="og:locale" content="${t.locale}">
<meta property="og:locale:alternate" content="${lang === 'it' ? 'en_US' : 'it_IT'}">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="${esc(t.title)}">
<meta name="twitter:description" content="${esc(t.description)}">
<meta name="twitter:image" content="${home}og.jpg">
<link rel="icon" type="image/png" sizes="32x32" href="${root}icon-32.png">
<link rel="icon" type="image/png" sizes="192x192" href="${root}icon-192.png">
<link rel="apple-touch-icon" href="${root}icon-180.png">
<link rel="preload" as="font" type="font/woff2" href="/src/generated/Stampino.woff2" crossorigin>
<link rel="preload" as="font" type="font/woff2" href="/src/generated/Etichetta.woff2" crossorigin>
<link rel="stylesheet" href="/src/styles/page.css">
<script type="application/ld+json">${JSON.stringify(game).replaceAll('<', '\\u003c')}</script>
<script type="module" src="/src/main.js"></script>
</head>
<body>
<a class="skip" href="#get">${esc(t.skip)}</a>
<header class="top" id="top">
  <a class="plate" href="#yard"><img src="/materials/brand/logo.svg" alt="DELIVER IT!" width="118" height="63"></a>
  <nav aria-label="${esc(t.menu)}">
    <button type="button" class="btn small cream round" data-sound aria-pressed="false" aria-label="${esc(t.soundOn)}" data-on="${esc(t.soundOn)}" data-off="${esc(t.soundOff)}" hidden><span>${icon('soundOff')}${icon('soundOn')}</span></button>
    <a class="btn small cream round lang" href="${otherHref}" hreflang="${other}" lang="${other}" aria-label="${esc(t.otherName)}"><span>${t.otherCode}</span></a>
    <a class="btn small red" data-download data-short href="${zip}" download><span>${esc(t.download)}</span></a>
  </nav>
</header>

<div class="backdrop" aria-hidden="true"></div>
<canvas id="canvas" aria-hidden="true"></canvas>
<div class="shutter" aria-hidden="true"><i></i><div class="slats"><img src="/materials/brand/logo.svg" alt="" width="474" height="253"><b data-percent>0%</b></div></div>

<main>
${scene('yard', `<div class="panel hero">
    ${heading('DELIVER IT!', 1)}
    <p class="note">${esc(t.hero)}</p>
    <div class="buttons">${shareButton}${downloadButton()}${discord}</div>
    <p class="small-print"><span class="only-phone">${esc(t.onPc)} </span>${esc(meta)}</p>
    <p class="small-print want3d" hidden><button type="button" class="link" data-3d>${esc(t.see3d)}</button></p>
  </div>
  <a class="arrow" href="#load" tabindex="-1" aria-hidden="true">${icon('down')}</a>`)}
${scene('load', `<div class="panel">${heading(t.loadTitle)}<p class="note">${esc(t.loadText)}</p></div>`)}
${scene('drive', `<div class="panel road">${heading(t.driveTitle, 2, 'post')}<p>${t.drive.map(x => `<span class="post"><span>${esc(x)}</span></span>`).join(' ')}</p></div>`)}
${scene('parcels', `<div class="panel">
    <div class="intro">${heading(t.parcelsTitle)}<p class="note">${esc(t.parcelsText)}</p></div>
    <ul class="tags" id="tags">${parcels.map((p, i) => `
      <li class="tag${i ? '' : ' on'}" data-parcel="${p.id}">
        ${have(`parcel-${p.id}.webp`) ? `<img src="${m(`parcel-${p.id}.webp`)}" alt="" width="400" height="400" loading="lazy" decoding="async">` : ''}
        <h3>${esc(p[lang].name)}</h3>
        <dl><div><dt>${esc(t.does)}</dt><dd>${esc(p[lang].does)}</dd></div><div><dt>${esc(t.how)}</dt>${p[lang].how.map(h => `<dd>${esc(h)}</dd>`).join('')}</div></dl>
      </li>`).join('')}
    </ul>
    <p class="more note">${esc(t.more)}</p>
  </div>
  <div class="turn" hidden><button type="button" class="btn small cream round" data-step="-1" aria-label="${esc(t.previous)}" aria-controls="tags"><span>${icon('left')}</span></button><p aria-hidden="true">${esc(t.turn)}</p><button type="button" class="btn small cream round" data-step="1" aria-label="${esc(t.next)}" aria-controls="tags"><span>${icon('right')}</span></button></div>`)}
${scene('trouble', `<div class="panel">${heading(t.troubleTitle)}<p class="note">${esc(t.troubleText)}</p></div>`)}
${scene('friends', `<div class="panel">${heading(t.friendsTitle)}
    <ul class="facts">${t.facts.map(f => `<li>${esc(f)}</li>`).join('')}</ul>
    <button type="button" class="btn teal" data-dance hidden><span>${esc(t.dance)}</span></button></div>`)}

<section class="flat watch" id="watch">
  ${heading(t.watchTitle)}
  <div class="board"><video id="trailer" src="${root}${media}/trailer-en.mp4" poster="${m('trailer.webp')}" preload="none" controls playsinline width="1280" height="720" aria-label="${esc(t.trailer)}"></video>
    <button type="button" class="btn red play" data-play hidden><span>${icon('play')}${esc(t.play)}</span></button></div>
  <ul class="clips">${Object.entries(t.clips).map(([id, name]) => `
    <li><figure><video src="${m(id + '.mp4')}" data-small="${m(id + '-s.mp4')}" poster="${m(id + '.webp')}" preload="none" muted loop playsinline controls width="640" height="360" aria-label="${esc(name)}"></video><figcaption>${esc(name)}</figcaption></figure></li>`).join('')}
  </ul>
</section>

${scene('get', `<div class="panel">
    ${heading(t.getTitle)}
    <div class="before">
      <div class="buttons">${shareButton}${downloadButton()}</div>
      <p class="small-print">${esc(meta)}</p>
      <div class="send only-phone"><p>${esc(t.onPc)}</p><p class="address"><span id="address">${esc(address)}</span> <button type="button" class="link" data-copy="#address" data-full="${home}${path}">${esc(t.copyLink)}</button></p><p><a data-anyway href="${zip}" download>${esc(t.anyway)}</a></p></div>
    </div>
    <div class="after" hidden tabindex="-1"><p>${esc(t.started)}</p><ol>${t.steps.map(s => `<li>${esc(s)}</li>`).join('')}</ol><p><a data-again href="${zip}" download>${esc(t.again)}</a></p></div>
  </div>`)}
</main>

<section class="flat install" id="install">
  <div class="clipboard">${heading(t.installTitle)}<ol>${t.steps.map(s => `<li>${esc(s)}</li>`).join('')}</ol></div>
  <div class="aside">
    <div class="warning"><h3>${esc(t.warnTitle)}</h3><p>${esc(t.warn)}</p></div>
    <div class="hash"><h3>${esc(t.sha)}</h3><p><code id="hash">${release.sha256}</code></p><button type="button" class="btn small cream" data-copy="#hash" hidden><span>${esc(t.copy)}</span></button></div>
  </div>
</section>

<section class="flat makers" id="makers">
  ${heading(t.makersTitle)}
  <ul>${MAKERS.map(m => `
    <li><a href="https://bio.cripsum.com/${m.name}" rel="noopener"><img src="https://cripsum.com/includes/get_pfp.php?id=${m.id}&amp;size=256" alt="" width="220" height="220" loading="lazy" decoding="async"><b>${m.name}</b><i>${m.role}</i><span class="link">${esc(t.profile)}</span></a></li>`).join('')}
  </ul>
</section>

<footer class="foot">
  <img src="/materials/brand/ohpy-games.svg" alt="OHPY Games" width="220" height="99" loading="lazy">
  <p>${esc(t.by)}</p>
  <ul><li><a href="${LINKS.discord}" rel="noopener">Discord</a></li><li><a href="${LINKS.tiktok}" rel="noopener">TikTok</a></li><li><a href="${LINKS.youtube}" rel="noopener">YouTube</a></li><li><a href="${LINKS.cripsum}">cripsum.com</a></li><li><a href="${otherHref}" hreflang="${other}" lang="${other}">${esc(t.otherName)}</a></li></ul>
  <p class="credits">${esc(t.sounds)}</p>
</footer>

<div class="ticket" data-for="${other}" lang="${other}" hidden><a href="${otherHref}" hreflang="${other}">${lang === 'it' ? 'Read in English' : 'Leggi in italiano'}</a><button type="button" class="link" aria-label="${lang === 'it' ? 'Close' : 'Chiudi'}">×</button></div>
<p class="said" role="status" aria-live="polite" data-copied="${esc(t.copied)}" data-fail="${esc(t.copyFail)}"></p>
</body>
</html>
`;
}

export function notFound({ home }) {
  return `<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>DELIVER IT! – 404</title><link rel="icon" href="${home}icon-32.png">
<style>body{margin:0;min-height:100vh;display:grid;place-content:center;justify-items:center;gap:20px;padding:24px;box-sizing:border-box;text-align:center;background:#2F6673;color:#FFF5E1;font:20px/1.4 system-ui,sans-serif}h1{margin:0;font-size:34px}p{margin:0}a{color:#FFF5E1}</style></head>
<body><img src="${home}icon-192.png" alt="" width="128" height="128"><h1>This package got lost</h1><p>There is nothing at this address. <a href="${home}">Back to the truck</a></p><p lang="it">Questo pacco si è perso. <a href="${home}it/" lang="it">Torna al camion</a></p></body>
</html>
`;
}
