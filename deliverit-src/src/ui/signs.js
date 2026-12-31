// Un titolo che va a capo lascia cartello e foglietto larghi quanto la riga intera: qui si stringono attorno alla scritta.
const signs = [...document.querySelectorAll('.sign, .note')];
function fit() {
  for (const s of signs) s.style.width = '';
  const sizes = signs.map(s => {
    if (!s.offsetWidth) return 0;
    const style = getComputedStyle(s), line = parseFloat(style.lineHeight), text = s.offsetHeight - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom);
    if (text < line * 1.5) return 0;
    const range = document.createRange(); range.selectNodeContents(s);
    const wide = Math.max(...[...range.getClientRects()].map(r => r.width));
    return Math.ceil(wide + parseFloat(style.paddingLeft) + parseFloat(style.paddingRight) + 4);
  });
  signs.forEach((s, i) => { if (sizes[i] && sizes[i] < s.offsetWidth) s.style.width = sizes[i] + 'px'; });
}
document.fonts?.ready.then(fit);
addEventListener('resize', fit);
