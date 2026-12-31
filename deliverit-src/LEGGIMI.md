# La pagina di DELIVER IT!

Qui ci sono i sorgenti. La pagina che si vede su `deliverit.cripsum.com` è la cartella `deliverit/`: si costruisce da qui e non si modifica a mano.

## Guardarla sul computer e sul telefono

Dentro a questa cartella:

```powershell
npm run guarda
```

Scrive due indirizzi: uno per questo computer e uno per il telefono collegato allo stesso Wi-Fi. Si ferma con Ctrl+C.

In fondo all'indirizzo si può aggiungere:

| | |
|---|---|
| `?misure` | i numeri della fluidità, in basso a destra |
| `?ferma` | la versione senza 3D, con le foto |
| `?grafica=alta` | la grafica da computer anche sul telefono |

## Cambiare i testi

`page/it.json` e `page/en.json`. Poi si ricostruisce:

```powershell
npm run costruisci
```

Prima di pubblicare si guarda con `npm run guarda`.

## Una versione nuova del gioco

1. In `release.json` si cambiano versione, nome del file, peso e impronta. È l'unico file da toccare.
2. Si ricostruisce con `npm run costruisci`.
3. Lo zip nuovo si carica a mano da hPanel in `public_html/deliverit/files/`: è troppo grande per GitHub. Va caricato **prima** di pubblicare la pagina, altrimenti il pulsante porta a un file che non c'è.

L'impronta si ottiene così:

```powershell
Get-FileHash .\DeliverIt-Beta-0.9.19.zip -Algorithm SHA256
```

## Su un computer nuovo

Servono la cartella del gioco (`gioco-fico`) accanto a `cripsum.com`, Node e ffmpeg.

```powershell
npm install
```

```powershell
npm run materials
```

## Cosa c'è dentro

| | |
|---|---|
| `page/` | lo stampo della pagina, i testi, i venti pacchi |
| `src/stage.js` | chi dirige: scena attiva, caricamento, disegno |
| `src/shots.js` | tutte le inquadrature, una tabella per schermi larghi e una per telefoni |
| `src/scenes/` | una scena per file |
| `src/ui/` | menu, video, cartellini, copia del link, saracinesca |
| `src/deliverit-look.js` | l'aspetto del gioco: è una copia, **non si modifica** |
| `photos/` | le foto di riserva; dopo aver cambiato una scena si rifanno con `npm run costruisci`, `npm run foto`, `npm run costruisci` |
| `static/htaccess.txt` | le regole del server per la cartella `deliverit/` |

## Le prove

```powershell
node tests/check.mjs scorri:telefono
```

Al posto di `scorri:telefono` si può scrivere `ritorno:telefono`, `memoria:telefono`, `misure:telefono`, `tasti:telefono`, `suoni:telefono`, `ferma` o `guasti`. Gli apparecchi sono `telefono`, `piccolo`, `stretto`, `girato`, `tablet`, `portatile`, `computer`, `fullhd`, `grande`. `node tests/camera.mjs` dice dove la camera corre di più.

Le indicazioni per metterla online sono in `PIANO.md`, parte 7.
