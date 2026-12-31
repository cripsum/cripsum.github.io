# Il piano della pagina di DELIVER IT!

Scritto il 31 dicembre 2026. Parte da `PAGINA.md`, nella cartella del gioco, e dice **come** e **in che ordine** la costruisco. **La pagina è scritta tutta**, in una volta sola come hai chiesto: cosa è venuto diverso da qui è nella parte 10. Come si usa è in `LEGGIMI.md`.

I numeri con ✓ li ho provati nel browser con i modelli veri (three.js 0.188, 1440×810 e 390×844). Quelli senza ✓ sono punti di passaggio o stime.

**Indice:** 0. Cosa cambia rispetto a PAGINA.md · 1. Le tappe · 2. Le tappe nel dettaglio · 3. Le scene 3D · 4. Com'è fatta sotto · 5. Il conto del peso · 6. I rischi · 7. Metterla online · 8. I controlli finali · 9. Due domande · 10. Com'è andata

---

## 0. Cosa cambia rispetto a PAGINA.md

L'idea, i testi e la storia restano quelli. Ho controllato i file uno per uno e queste cose non tornano.

### Da correggere

| | PAGINA.md dice | Cosa ho trovato | Cosa faccio |
|---|---|---|---|
| 1 | Camminate legate allo scorrimento con `mixer.update(0)` | Così si disegnano tutte le bocche insieme: un corriere costa **126** chiamate di disegno invece di **6** ✓ | Uso `actor.update(0)`, che ne tiene una. Avanti e indietro la posa torna identica ✓ |
| 2 | Il camion è girato di 90° e poi si apre la rampa | La libreria misura la rampa alla prima apertura: a camion girato legge 2,21 m invece di 2,61 e la rampa esce corta ✓ | Chiamo `truck.open('Ramp', 0)` appena caricato, prima di girarlo |
| 3 | `logo.svg` è rosso, `logo-ink.svg` è scuro | `logo.svg` è **crema**, `logo-ink.svg` è **rosso**. Il crema sulla saracinesca crema non si vedrebbe (contrasto 1,09) | Saracinesca color ottanio con logo crema e striscia gialla e nera, come nel finale del trailer |
| 4 | Non scrivere la data d'uscita | Il trailer finisce con il cartello **«COMING 2027»**, dal secondo 42 circa | Domanda 1, in fondo |
| 5 | La guida finisce di notte, poi pacchi e guaio, e *dopo* il fumo «è notte» | Così la notte arriva due volte | Alla fine della guida **torna giorno**: hanno guidato tutta la notte. Il fumo porta poi alla seconda sera |
| 6 | Modelli da 11 MB, compressione solo per testi e caratteri | Stretti pesano **5,2 MB invece di 11** | Li pubblico già stretti e la pagina li riapre ✓ |
| 7 | Meno di 90 chiamate da telefono | Il camion da solo ne fa **84** ✓ | Tolgo contorni e ombre ai pezzetti che non si notano: scende a **43** ✓ |
| 8 | Se la media supera 22 ms si abbassa la grafica | Un telefono a 30 immagini al secondo sta a 33 ms, e un iPhone in risparmio energetico è bloccato lì: finirebbero sempre alle foto | Soglie diverse per telefono e computer (4.4) |
| 9 | Il perno delle case è davanti alla porta, il cliente «esce» | Il perno è davanti alla vetrina; in `house-4` la porta è 4,5 m a sinistra ✓. Le case sono un pezzo unico: le porte **non si aprono** | Il cliente arriva a piedi dall'angolo della casa |
| 10 | Record Cloudflare «con la nuvola accesa» | Con `bio-prova` proprio questo ha dato l'errore 525: il certificato non riusciva a nascere | Prima nuvola grigia, poi certificato, poi nuvola arancione (parte 7) |
| 11 | Indirizzo di prova `deliverit-prova` | Se usa la stessa cartella, prova e pagina vera sono la stessa cosa | Nessuna copia di prova: si guarda dal computer con `npm run guarda` e poi direttamente su `deliverit.cripsum.com` (deciso il 31 dicembre) |
| 12 | Immagine della voce Download: `images/og.jpg` | Il sito la cercherebbe in `cripsum.com/images/`, che non esiste | Indirizzo intero: `https://deliverit.cripsum.com/og.jpg` |
| 13 | Il `.htaccess` proposto | Mancano: il passaggio a https (le regole del sito non valgono nelle cartelle che hanno le loro), una pagina 404, il blocco dell'elenco dei file, la regola per non tenere vecchio l'HTML | Li aggiungo. I rimandi restano provvisori (302) finché tutto è stabile |
| 14 | Contrasto almeno 4,5 a 1 | Crema sul rosso del pulsante fa 3,94 | Scritta dei pulsanti rossi grande e in grassetto (almeno 24 px): per quella misura basta 3 |

### Cose che non esistono fra i modelli

| Serve | Come la risolvo |
|---|---|
| Scatola grande che si apre, bancale, pali dei cartelli, fumo, coriandoli, pioggia, neve | Forme semplici con le superfici del gioco (cartone 1, assi 4, vernice 39). Scatola, bancale, cartello, fumo e pioggia già provati: sembrano del gioco ✓ |
| La televisione per il trailer | Non c'è. Uso la bacheca `ui/Board`. Se la vuoi vera, va esportata dalla cartella del gioco |
| La polizia nel traffico | C'è solo nel testo. Nel traffico passa il furgone dei gelati |
| Lampioni accesi, fari che illuminano, luci colorate | L'aspetto del gioco nel browser ha **una luce sola**. Disegno a terra le macchie di luce e metto una lampadina luminosa sui lampioni ✓ |
| Finestre accese di notte | Si accendono le **vetrine** ✓, non le finestre dei piani alti |
| La mossa «raccogli da terra» | Non c'è: il pacco salta in braccio con un piccolo arco |
| Vicini «sfocati» nella scena dei pacchi | La sfocatura è esclusa dallo stesso PAGINA.md: li metto in ombra |
| L'oca che allunga il collo | È un pezzo unico: si stira tutta di poco |
| Foto del trailer prima di premere, foto verticali, foto della consegna | Le faccio io dai modelli e dal trailer |

### Miglioramenti che propongo

- **Il cielo.** Quello beige piatto delle foto lascia una riga all'orizzonte. Ho provato il cielo celeste sfumato con i colori che il gioco usa nei riflessi, e la riga sparisce ✓. Costa una chiamata. Lo guardiamo alla tappa 2, e si può tornare al beige.
- **Pacchi e guaio nello stesso posto.** PAGINA.md li mette a 30 metri di distanza. Tenendoli insieme il passaggio è continuo e non si carica niente di nuovo.
- **La saracinesca torna due volte**: scende dopo gli amici, fa da sfondo ai video, si rialza sulla consegna.
- **`ohpygames` con una regola di Cloudflare**, come facevi con `bio`: niente sottodominio e niente certificato su Hostinger.
- **Chi arriva da TikTok** apre la pagina dentro l'app, dove la condivisione e i download spesso non vanno. Sotto «Mandami il link» c'è sempre l'indirizzo scritto grande, con «Copia».

---

## 1. Le tappe

Una scena non ancora fatta mostra la sua foto, quindi la pagina è completa a ogni tappa.

| | Tappa | In breve |
|---|---|---|
| 1 | **La pagina senza 3D** | Testi, foto, video, download, due lingue. Si può già aprire al pubblico |
| 2 | **Il piazzale** | Saracinesca e prima scena 3D. **Qui ci fermiamo e la guardiamo insieme** |
| 3 | **Si carica** | Scena 2 |
| 4 | **Si guida** | Scena 3, con pioggia, neve, notte e alba |
| 5 | **La consegna** | Saracinesca sui video e scena 8, con la scatola del download |
| 6 | **Pacchi e guaio** | Scene 4 e 5, nello stesso posto |
| 7 | **Gli amici** | Scena 6 e il pulsante «Balla» |
| 8 | **Suoni e rifiniture** | Suoni, passaggi, piccoli gesti |
| 9 | **Prove e apertura** | Lista finale, indirizzo vero, voce nella pagina Download |

La consegna viene prima dei pacchi perché chiude la storia: dalla tappa 5 il viaggio ha già inizio, mezzo e fine.

---

## 2. Le tappe nel dettaglio

### Tappa 1 – La pagina senza 3D

**Cosa vedrai.** La pagina intera in inglese e in italiano: titolo e pulsanti subito, una foto grande per ogni scena, i venti pacchi con il loro cartellino, il trailer nella bacheca, le clip che partono quando si vedono, il download con i quattro passi, l'avviso di Windows e l'impronta del file da copiare. È anche la pagina che vedrà chi non ha il 3D, quindi deve essere bella da sola.

| File | Compito |
|---|---|
| `deliverit-src/package.json`, `vite.config.js` | Le tre librerie e la costruzione, con indirizzi relativi: la stessa pagina va in prova e online |
| `deliverit-src/release.json` | Versione, file, peso e impronta: l'unico file da cambiare a ogni versione |
| `deliverit-src/page/template.html`, `page/en.json`, `page/it.json` | Uno stampo solo e i testi nelle due lingue: le pagine non possono diventare diverse |
| `deliverit-src/src/main.js`, `src/ui/`, `src/styles/` | Menu, lingua, copia e condivisione, video, cartellini, aspetto |
| `deliverit-src/tools/materials.mjs` | Copia dalla cartella del gioco solo ciò che serve, senza toccarla |
| `deliverit-src/tools/photos.mjs` | Foto dai modelli: 20 pacchi, versioni verticali, consegna, copertina del trailer, clip piccole per telefono |
| `deliverit-src/tools/publish.mjs` | Costruisce `deliverit/`, senza mai cancellare `files/` |
| `deliverit-src/public/` | `.htaccess`, `404.html`, `robots.txt`, `sitemap.xml`, icone, `og.jpg` |
| `.htaccess` del sito | **Una riga**: `deliverit-src` fra le cartelle che non si aprono |
| `.gitignore` del sito | `deliverit/files/` e `deliverit-src/node_modules/` |
| `includes/security_helpers.php` | `deliverit`, `deliverit-src` e `ohpygames` fra i nomi riservati, come le altre cartelle |

**Dipende da:** il tuo via e la domanda 1.

**È finita quando:** titolo e pulsanti si vedono entro 1,5 s con una linea 4G simulata; tutto funziona con JavaScript spento, a parte copia e lingua suggerita; nessuna scritta esce dallo schermo nelle cinque misure; nessuna richiesta ad altri siti; Lighthouse da telefono almeno 95 per accessibilità e SEO.

### Tappa 2 – Il piazzale (poi ci fermiamo)

**Cosa vedrai.** La saracinesca con la percentuale vera, che si alza sul piazzale vivo. Il camion suona se lo premi, i corrieri fanno un gesto, la cassa spalanca gli occhi ✓, il pinguino saltella. Con `?misure` in fondo all'indirizzo compaiono i numeri della fluidità, così li leggi anche sul tuo telefono.

| File | Compito |
|---|---|
| `src/deliverit-look.js` | La libreria del gioco, copiata **senza modifiche** |
| `src/director.js` | Decide quale scena è attiva, chi si vede, cosa si carica |
| `src/camera.js` | Le tabelle dei punti e il movimento fra uno e l'altro |
| `src/stage.js` | Cielo, orizzonte, sole che segue la camera, disegno |
| `src/loader.js` | Scarica i modelli stretti, li apre, conta la percentuale, riprova se cade la linea |
| `src/quality.js` | I livelli di grafica e quando si abbassano |
| `src/cast.js` | Il camion e i corrieri: uno solo per tutta la pagina, passati di scena in scena |
| `src/scenes/1-yard.js`, `src/ui/shutter.js` | Il piazzale e la saracinesca |
| `tools/pack.mjs` | Stringe i modelli e scrive l'elenco dei pesi |
| `tests/scroll.mjs` | La prova automatica: scorre avanti e indietro, conta i disegni, scatta le foto |

**Dipende da:** tappa 1. La parte 3D si scarica solo se serve: senza 3D non arriva nemmeno three.js.

**È finita quando:** saracinesca su in meno di 6 s su 4G; meno di 200 chiamate da computer e meno di 90 da telefono; 60 immagini al secondo sul portatile di prova e almeno 30 sul telefono di prova per due minuti; se si spegne il 3D a metà arriva la foto; la guardi tu e dici che va bene.

**Cosa decidiamo insieme:** il cielo, il colore della saracinesca, quanto è vicina la camera, la fluidità sui tuoi apparecchi.

### Tappa 3 – Si carica

**Cosa vedrai.** Scorrendo, la camera gira dietro al camion, si aprono portoni e rampa, i corrieri caricano, l'anguria scappa, si chiude e si parte.

**File:** `src/scenes/2-loading.js`; `src/walk.js` (camminate a metri, uguali avanti e indietro); `src/pieces.js` (forme semplici con le superfici del gioco).

**Dipende da:** tappa 2 approvata.

**È finita quando:** andando su e giù dieci volte tutti tornano nello stesso punto (differenza sotto 1 cm); i piedi non scivolano e non bucano la rampa; il passaggio dal piazzale non ha scatti.

### Tappa 4 – Si guida

**Cosa vedrai.** Il viaggio lungo la via con le tre inquadrature, i cartelli stradali, temporale, neve, notte con i fari, e l'alba all'arrivo.

**File:** `src/scenes/3-drive.js`; `src/weather.js` (pioggia, neve, ora del giorno); `src/ui/signs.js` (il testo vero sopra ai cartelli 3D).

**Dipende da:** tappa 3.

**È finita quando:** le ruote girano dei metri giusti; nessuna casa appare di colpo; i cartelli si leggono anche scorrendo in fretta e non coprono il muso; siamo nei limiti anche nel punto più pesante, l'inquadratura da dietro.

### Tappa 5 – La consegna

**Cosa vedrai.** La saracinesca scende sui video e si rialza sul camion in retromarcia. I corrieri posano la scatola con il pulsante, il cliente esulta. Premi: parte il download, la scatola si apre e volano i coriandoli.

**File:** `src/scenes/8-delivery.js`; `src/ui/download.js` (pulsante, passi, «Mandami il link», copia); modifiche a `src/ui/shutter.js`.

**Dipende da:** tappa 4. Finché mancano pacchi, guaio e amici, le loro sezioni restano con le foto.

**È finita quando:** il download parte subito da Chrome, Edge e Firefox, anche premendo a metà animazione; durante i video il 3D è fermo davvero; da telefono il pulsante grande condivide o copia il link.

### Tappa 6 – Pacchi e guaio

**Cosa vedrai.** I venti pacchi sul bancale, uno alla volta, da girare con il dito o con le frecce. Poi il pacco che ticchetta, il botto di cartone e il fumo che porta alla notte.

**File:** `src/scenes/4-parcels.js`, `src/scenes/5-trouble.js`, `src/smoke.js`, `src/ui/tag.js` (cartellino e frecce).

**Dipende da:** tappa 4, perché il camion arriva da lì.

**È finita quando:** trascinare un pacco di lato non blocca lo scorrimento in verticale; i pacchi si cambiano da tastiera; saltando il botto a tutta velocità non resta niente fuori posto; tornando su il camion è di nuovo in piedi.

### Tappa 7 – Gli amici

**Cosa vedrai.** I sei corrieri di notte sotto la palla da discoteca. Passandoci sopra ballano, e «Balla» li fa ballare tutti per dieci secondi.

**File:** `src/scenes/6-friends.js`.

**Dipende da:** tappa 6, perché si entra dal fumo.

**È finita quando:** sei corrieri insieme restano fluidi sul portatile e quattro sul telefono; «Balla» funziona da tastiera; le luci cambiano piano e non lampeggiano.

### Tappa 8 – Suoni e rifiniture

**Cosa vedrai e sentirai.** Il pulsante del suono, il motore che segue la velocità, portoni, clacson, saracinesca, musica nel ballo. E tutti i passaggi ripassati uno per uno.

**File:** `src/sound.js`, e ritocchi alle scene.

**Dipende da:** tutte le scene.

**È finita quando:** a suono spento non si scarica nessun suono; nessun rumore si ripete scorrendo su e giù; cambiando scheda il suono si ferma.

### Tappa 9 – Prove e apertura

**Cosa vedrai.** La pagina a `https://deliverit.cripsum.com`, con lucchetto, zip scaricabile, `ohpygames` che porta lì e la voce nella pagina Download.

**File:** `deliverit/`, costruita con lo stesso comando della prova.

**Dipende da:** i tuoi passaggi della parte 7.

**È finita quando:** tutta la lista della parte 8 è spuntata.

> Se vuoi l'indirizzo vero prima del 3D, i passaggi della parte 7 si possono fare già dopo la tappa 1.

---

## 3. Le scene 3D

**Come leggere le tabelle.** Metri: X lungo la via, Y altezza, Z verso chi guarda. «Apertura» sono i gradi in verticale. ✓ = inquadratura provata. Fra un punto e l'altro la camera segue una curva morbida.

**Da telefono** il soggetto sta nella metà alta e il testo in quella bassa. Camion e personaggi si mettono in profondità, uno dietro l'altro, e non in fila.

**Lunghezza delle sezioni**, in altezze di schermo (cambio la 3 e la 8 rispetto a PAGINA.md):

| Scena | 1 | 2 | 3 | 4 | 5 | 6 | 7 | 8 |
|---|---|---|---|---|---|---|---|---|
| Computer | 1 | 2,2 | 3 *(era 2,5)* | 1,2 | 2 | 1,3 | 1 | 1,6 *(era 1,3)* |
| Telefono | 1 | 1,8 | 2,4 | 1,2 | 1,7 | 1,2 | quanto serve | 1,5 |

**Regola del ritorno.** Ogni scena sa disegnarsi da un numero solo, da 0 a 100. Tornando indietro non «annulla» niente: disegna il numero di prima.

### Scena 0 – La saracinesca

Solo HTML e CSS. Parte già abbassata, con titolo e pulsanti davanti. Si alza da sola dopo 6 s anche se il programma della pagina non parte, e senza JavaScript non compare proprio. Se ricarichi a metà pagina si alza sulla scena in cui sei.

### Scena 1 – Il piazzale

**Chi c'è:** `truck` in (−1,5; 0; −2,5) girato di 62°; `box`, `letter`, `cone`, `gift`; `Penguin`, `Beware`; `TreeRound`, `TreeBirch`, `PostBox`; `house-1` … `house-4` a z −14. Terra: superficie 19.

| Scorrimento | Computer: posizione → guarda, apertura | Telefono |
|---|---|---|
| 0% | (−2,5; 3,0; 19,5) → (−3,2; 3,0; 0), 34 ✓ | (13; 3,4; 19) → (1,6; 0,2; −1,2), 38 ✓ |
| 100% | (−7,5; 2,9; 15,5) → (−3,7; 2,3; −1,5), 34 | (3; 3,3; 19) → (−1; 0,4; −1,8), 38 |

| % | Cosa succede |
|---|---|
| 0–100 | `box` fa `hello`, poi `idle`, e saluta ogni 8 s circa; `letter` `cheer`; `cone` `disco`; `gift` `thumb` e poi `stand`. Si muovono col tempo, anche da fermi |
| 70–100 | I corrieri smettono e si girano verso il retro del camion |

- **Inizio:** la saracinesca si alza e sono già in movimento.
- **Passaggio:** la camera sta già girando. L'ultimo punto della scena 1 è il primo della 2.
- **Indietro:** tornano ai loro posti e riprendono i gesti.
- **Da premere:** aree invisibili semplici attorno a camion, corrieri, cassa e pinguino. Il puntatore sposta la camera di 0,35 m al massimo.
- **Telefono:** senza `cone` e `TreeBirch`; `letter` 80 cm più a sinistra, perché nella prova usciva a metà; camera che respira da sola.

### Scena 2 – Si carica

**Chi c'è:** gli stessi, più `crate` con `Piano`; `Vase`, `Cake` e `Melon` a terra dietro al camion.

| Scorrimento | Computer | Telefono |
|---|---|---|
| 12% | (−12,5; 2,9; 11,5) → (−4,2; 1,6; −3), 35 ✓ | (−9; 3,2; 17) → (−3,4; 0,6; −2,5), 38 ✓ |
| 30% | (−17,4; 2,5; −3,6) → (−6,6; 1,5; −4,6), 34 ✓ | (−19,9; 3,2; −7,2) → (−6,9; 1,2; −5,1), 38 ✓ |
| 60% | (−15,6; 2,8; −0,4) → (−6,9; 1,4; −4,8), 35 ✓ | uguale a prima, 40 cm più bassa |
| 88% | (7,6; 2,3; 8,6) → (1,2; 2,0; −0,4), 35 ✓ | (8,6; 2,7; 9,6) → (2; 1; 0,2), 38 ✓ |

| % | Cosa succede |
|---|---|
| 0–15 | `box`, `letter` e `cone` vanno dietro al camion (`walk`, a metri). La camera li accompagna |
| 15–26 | `truck.open('RearDoor', 0→1)`; i pacchi saltano in braccio (`actor.hold`) |
| 24–33 | `truck.open('Ramp', 0→1)` |
| 33–58 | `box` sale con `Vase`, poi `letter` con `Cake` (`carry_walk`) |
| 42–70 | `crate` spinge `Piano` con `carry_walk` a metà velocità: sembra proprio che spinga ✓ |
| 50–72 | `cone` sale con `Melon`. A metà rampa l'anguria scappa, rotola giù, e `cone` le corre dietro (`run`) ✓ |
| 72–79 | Rampa dentro, portoni chiusi con il colpo, `truck.body` giù di 4 cm con un rimbalzo |
| 79–92 | Mentre la camera gira davanti, dove il retro non si vede: `truck.seat(box, 'drive')` e `truck.seat(cone, 'ride')` ✓ |
| 92–100 | Si accende il motore. Il camion fa 2,3 m dritto e poi curva a sinistra (raggio 12 m, ruote a 0,39): arriva in strada a x 6,2, dritto verso +X |

- **Inizio:** nessuno stacco, la camera continua il giro.
- **Passaggio:** il camion sta già andando quando comincia la scena 3.
- **Indietro:** tutto è a metri, quindi si riavvolge. La cabina si svuota mentre è fuori vista.
- **Telefono:** senza `letter` e la torta. Restano vaso, pianoforte e anguria.

### Scena 3 – Si guida

**Chi c'è:** `truck` con `box` e `cone`; le otto case ripetute lungo la via, su due lati al livello Alto e su uno al Medio; `LampClassic`, `TreeRound`, `TreeBirch`, `TreeFir`, `Kiosk`, `FountainSmall`, `FuelPump`, `Bench`, `Hydrant`, `BinA`, `BushA`, un `Cone`; `icecream` nell'altro senso, solo in Alto. In fondo, a x 196, quattro case chiudono la via.

**T** è la x del camion, che va da 6,2 a 150.

| Scorrimento | Computer | Telefono |
|---|---|---|
| 0–32% di fianco | (T+1,5; 2,6; 15) → (T+1,5; 2,9; 0), 36 ✓ | (T+12; 2,6; 14,5) → (T+1,5; 1; 0), 38 ✓ |
| 40% passaggio | (T+9,5; 1,7; 11) → (T+1,5; 2,5; 0), 36 ✓ | – |
| 46–62% davanti | (T+11,5; 0,9; 5,2) → (T+1,5; 2,2; 0), 36 ✓ | (T+15; 1,1; 6,2) → (T+3; 1; 0), 38 ✓ |
| 68% passaggio | (T+2; 5,2; 11,5) → (T+2,5; 1,6; 0), 36 ✓ | (T−2; 5; 13) → (T+2; 0,8; 0), 38 |
| 74–100% da dietro | (T−14,5; 6,4; 5,4) → (T+7; 0,9; 0), 36 ✓ | (T−18,5; 6,6; 5,2) → (T+4; −0,6; 0), 38 ✓ |

| % | Cosa succede |
|---|---|
| 0–18 | Giorno. Primo cartello: «Guida» |
| 18–28 | `blendMood('day', 'storm')`: cominciano la pioggia e i tergicristalli (`Wiper_L`, `Wiper_R`) |
| 28–42 | Temporale. Cartello: «Pioggia, neve, notte» |
| 42–50 | `blendMood('storm', 'snow')`: la pioggia diventa neve, a terra compaiono macchie bianche (superficie 32) |
| 50–62 | Neve. Il camion evita il cono: freccia (`BlinkL`), `truck.steer`, la carrozzeria piega (`truck.body`). Cartello: «Traffico, polizia» |
| 62–70 | `blendMood('snow', 'night')`: si accendono i fari (`truck.lamps('Head', true)`), la macchia di luce davanti ✓, lampioni e vetrine |
| 70–86 | Notte, da dietro. Cartello: «Ogni viaggio è diverso» |
| 86–100 | `blendMood('night', 'day')`: alba. `Brake` acceso, il camion si siede sulle molle e rallenta |

`truck.roll` riceve sempre la differenza di metri, quindi le ruote girano giuste anche all'indietro.

- **I cartelli:** pali e tavola in 3D, testo vero in HTML sopra alla tavola. Entrano da destra, si fermano un tratto accanto al muso e scivolano via. Sono le parole di PAGINA.md, divise in quattro.
- **Passaggio:** il camion entra nella piazzetta e accosta senza stacchi.
- **Telefono:** un lato di case, 160 gocce invece di 420, niente traffico; cartelli in HTML nella metà bassa.

### Scena 4 – I 72 pacchi

**Chi c'è:** `truck` fermo in (178,5; 0; −3) con portoni e rampa aperti; il bancale di assi in (168; 0; 1,6), largo 1,9 m; un pacco sopra, due vicini in ombra a terra; `box` e `letter` sullo sfondo al livello Alto.

| Momento | Computer | Telefono |
|---|---|---|
| Arrivo (0–15%) | (171,5; 3,4; 14) → (177; 1,4; −1), 36 ✓ | (161,8; 2,5; 10,5) → (170,5; 0,4; −0,6), 38 ✓ |
| Pacco normale | (168,55; 1,05; 5,6) → (168,55; 0,72; 1,6), 34 ✓ | (168; 1,15; 6,4) → (168; 0,2; 1,6), 38 ✓ |
| Pacco grande (`Piano`, `Octopus`, `Beware`, `Mannequin`, `Mirror`) | (168,9; 1,35; 7,4) → (168,9; 1,0; 1,6), 34 ✓ | (168; 1,5; 8) → (168; 0,3; 1,6), 38 |

| % | Cosa succede |
|---|---|
| 0–15 | Il camion accosta, si aprono portoni e rampa; `Vase` scivola giù e salta sul bancale |
| 15–85 | Si gioca. Lo scorrimento muove la camera appena appena |
| 85–100 | Compare «e altri 52»; la camera comincia ad allontanarsi |

**I gesti:** `Cactus` fa un passo indietro se toccato; `Ticking` batte i secondi; `Mannequin` si gira quando il puntatore è altrove; `Superball` rimbalza; `Egg` dondola; `Goose` si stira; `Beware` spalanca gli occhi; `Disco` gira; `Chandelier` oscilla; `Penguin` saltella; `Slime` si schiaccia; `Rocket` trema. Gli altri arrivano con un piccolo rimbalzo e un quarto di giro.

- **Trascinare:** di lato gira il pacco, in verticale scorre la pagina. Cambiano pacco le frecce, la tastiera e un colpo di dito deciso.
- **Indietro:** la pagina ricorda il pacco che stavi guardando.
- **Telefono:** cartellino sotto al pacco, un vicino solo, nessun corriere.

### Scena 5 – Qualcosa va storto

**Chi c'è:** lo stesso posto; `Ticking` sul bancale; `box`, `letter`, `cone`, `gift`.

| Scorrimento | Computer | Telefono |
|---|---|---|
| 0–10% | (168,3; 1,1; 5,4) → (168; 0,55; 1,6), 34 ✓ | (168,2; 1,3; 6,6) → (168; 0,4; 1,6), 38 ✓ |
| 45% | (166,5; 2,4; 17,5) → (170,5; 2; −1), 36 ✓ | (161,8; 2,5; 10,5) → (170,5; 0,4; −0,6), 38 ✓ |
| 60–88% | (166,5; 2,4; 17,5) → (172,5; 2; −1), 36 ✓ | (163,5; 3,2; 17) → (175; 0,6; −2), 38 ✓ |

| % | Cosa succede |
|---|---|
| 0–10 | Il pacco di prima salta via, arriva `Ticking` |
| 10–45 | Il ticchettio accelera; la camera si allontana |
| 25–50 | `box` e `letter` fanno `shock`; `cone` e `gift` scappano (`run`) |
| **60** | **Il botto**, che parte da solo e dura 1,6 s: un solo bagliore caldo e morbido, il camion si alza e si corica su un fianco ✓, i pacchi volano, i corrieri fanno `tumble`, si gonfiano una quarantina di palle di fumo ✓ |
| 60–80 | Il fumo si apre un poco e si vede il disastro: chi si è rialzato fa `laugh` o `no` |
| 80–88 | Il fumo si richiude fino a riempire lo schermo. **Lì dietro** la scena diventa la 6 |
| 88–100 | Il fumo si dirada: è notte |

- **Chi corre:** se si passa l'80% prima che il botto sia finito, il fumo copre subito tutto. Lo scorrimento non si blocca mai.
- **Indietro:** sotto l'88% il fumo copre, dietro si torna al giorno; sotto il 60% il camion si rimette in piedi mentre è coperto.
- **Telefono:** tre corrieri (senza `cone`), 24 palle di fumo, quattro pacchi che volano invece di dieci.

### Scena 6 – Porta i tuoi amici

**Chi c'è:** a x 240: `crate`, `cone`, `box`, `letter`, `gift`, `milk`; `parcels/Disco` appesa a 2,9 m e ingrandita di 1,6; `house-1`, `house-4`, `house-7`; due `LampClassic`; il camion parcheggiato in (249,5; 0; −5,2) con le quattro frecce.

| Scorrimento | Computer | Telefono |
|---|---|---|
| 0–80% | (239,6; 2; 13) → (239,6; 1,9; 0), 36 ✓ | (240,1; 2,2; 13,5) → (240,1; 1; 0), 38 ✓ |
| 100% | (239,6; 2,6; 15,5) → (239,6; 2,2; 0), 36 | (240,1; 2,8; 16) → (240,1; 1,4; 0), 38 |

| % | Cosa succede |
|---|---|
| 0–80 | Fermi in `idle` e `stand`. Chi è puntato fa due passi avanti e balla: `crate` `robot`, `cone` e `milk` `disco`, `box` `hen`, `letter` `roll`, `gift` `sit` |
| «Balla» | Tutti insieme per 10 s: la palla gira, a terra ruotano macchie colorate ✓, la scena si schiarisce (`look.shared.exposure` da 1,09 a 1,5 ✓), con il suono acceso parte `disco-loop.mp3` |
| 80–100 | Scende la saracinesca |

- **Inizio:** dal fumo. **Passaggio:** quando la saracinesca è giù il 3D si ferma del tutto.
- **Indietro:** la saracinesca si rialza sulla notte.
- **Telefono:** quattro corrieri su due file (`box` davanti, `letter` e `cone` ai lati, `gift` dietro), senza camion. `milk` non si scarica.

### Scena 7 – Guardalo in azione

Niente 3D: lo sfondo è la saracinesca. Trailer nella bacheca, che parte premendo. Sotto, sei clip: `loading`, `chase`, `do-not-open`, `into-the-sea`, `snow-icecream`, `night-rig`. Da telefono in versione più piccola.

### Scena 8 – La consegna

**Chi c'è:** `truck`; `house-4` a x 278,2, `house-2` e `house-7` ai lati; `cactus`, `box`, `letter`, `cone`; la scatola di cartone (1,5 × 1,15 × 1,5 m) in (276,6; 0; 1,2); `FlowerBed`, `LetterBox`.

| Scorrimento | Computer | Telefono |
|---|---|---|
| 0–55% | (273,2; 2,3; 12,5) → (279,4; 1,9; −1), 36 ✓ | (270,6; 2,7; 12,5) → (278,4; 0,2; −0,4), 38 ✓ |
| 100% | (274,8; 1,9; 8,2) → (277,4; 1,1; 0), 36 ✓ | (275,2; 2,2; 8,6) → (276,7; 0,2; 0,8), 38 ✓ |

| % | Cosa succede |
|---|---|
| 0–40 | La saracinesca si alza: è giorno. Il camion arriva in retromarcia da x 300 a 286, `Reverse` acceso, poi `Brake` |
| 40–52 | Portoni e rampa |
| 35–70 | `cactus` spunta dall'angolo di `house-4` e si avvicina (`walk`, a metri) |
| 52–72 | `box` e `letter` spingono giù la scatola (`carry_walk`) |
| 72–100 | Scatola a terra. `cactus` fa `clap` e poi `cheer`; `box` `cheer`; `letter` `thumb`; `cone` `hello` |
| Premendo | **Il download parte subito.** Le ali della scatola si aprono, saltano i coriandoli, tutti fanno `cheer`, accanto si aprono i quattro passi |

- **Il pulsante** è HTML, sta sopra alla scatola e la segue. Con la tastiera si raggiunge come ogni altro link.
- **Indietro:** il camion risale e la saracinesca torna giù. La scatola, se aperta, resta aperta.
- **Telefono:** senza `cone`. Il pulsante grande è «Mandami il link», con il download normale sotto.

---

## 4. Com'è fatta sotto

### 4.1 Il direttore

- La pagina è HTML normale. L'altezza delle sezioni sta nei fogli di stile, quindi ricaricando a metà il browser sa già dove tornare.
- Un canvas solo, fisso dietro. ScrollTrigger dice solo «a che percentuale siamo»; i testi fermi si fermano con il CSS.
- Il valore vero viene inseguito in 0,15 s. **La pagina non è mai rallentata né spostata.**
- Ogni scena ha la forma di PAGINA.md: `load()`, `enter()`, `leave()`, `scrub(0…1)`, `tick(tempo, passo)`.
- **Un solo proprietario alla volta** per camion e corrieri. Alla cucitura fra due scene una prova automatica controlla che posizioni e camera combacino.
- Chi non è in scena ha `visible = false`, perché i personaggi non spariscono da soli.

### 4.2 Chi carica cosa, e quando

| Quando | Cosa |
|---|---|
| Subito | HTML, stile, due caratteri, logo, pulsanti, foto della scena in vista |
| Dopo, se c'è il 3D | three.js, le due immagini delle superfici, i modelli della scena in vista |
| Alzata la saracinesca | La scena dopo, un modello alla volta e nei momenti liberi |
| Entrando in una scena | Quella successiva. Per i pacchi prima i due vicini, poi gli altri |
| Chi salta in fondo | Prima la scena dove è arrivato: intanto vede la foto |

- **Modelli stretti:** file con nome neutro (`.bin`) che la pagina riapre da sola ✓. Così non dipendiamo dalla compressione del server, la percentuale è vera, e Cloudflare di norma tiene in memoria quel tipo di file, cosa che con i `.glb` non fa. Lo controllo online alla prima tappa in 3D.
- **Impronta automatica:** la cartella dei materiali prende il nome dal suo contenuto. Nessuno deve ricordarsi di cambiare `assets/1/` in `assets/2/`.
- **Niente scatti al primo sguardo:** ogni scena si prepara prima di entrare in vista (`renderer.compileAsync`, poi un disegno minuscolo).

### 4.3 L'aspetto

- `deliverit-look.js` non si tocca. Tutto il resto le sta intorno, usando ciò che espone (`look.shared`, `look.materials`, `look.sun`).
- Dopo ogni `blendMood` porto la nebbia al massimo (`look.shared.fogRange.value.z = 1`) e calcolo lo sfondo con la stessa curva di colore: così sparisce la riga all'orizzonte ✓.
- Le copie di fumo e pioggia prendono la nebbia dal punto della loro nuvola, non dal proprio: con la nuvola lontana il colore viene sbagliato ✓. Tengo sempre la nuvola nel posto della scena.
- Il sole segue la camera a scatti piccoli e regolari, altrimenti i bordi delle ombre tremano.

### 4.4 Il livello di grafica

**Scelta all'inizio:**

| Livello | A chi |
|---|---|
| Senza 3D | Niente WebGL 2, «riduci animazioni», risparmio dati, scheda video finta, caricamento fallito |
| Medio | Schermo a tocco, schermo stretto, poca memoria, pochi processori |
| Alto | Tutti gli altri, se i primi disegni dietro la saracinesca sono veloci. Se no, Medio |

**Quando si abbassa.** Guardo il valore di mezzo di 90 immagini, non la media, saltando i primi 2 secondi di ogni scena e il ritorno da un'altra scheda. La soglia è 22 ms da computer e 38 ms da telefono. Se il ritmo è fisso a 33 ms è il telefono che si limita da solo, e non tocco niente.

**Cosa si toglie, un gradino alla volta:** densità dei pixel (2 → 1,5 → 1,25 → 1), poi contorni di arredi e pezzi del camion, ombre da 2048 a 1024, traffico e case del lato vicino, infine un corriere in meno. Alle foto si passa solo sotto 18 immagini al secondo per 5 secondi. Non risale da solo, così non balla; si ricorda per la visita dopo.

**Il disegno si ferma** quando la scheda è nascosta, davanti alla saracinesca chiusa e quando parte il trailer.

### 4.5 La versione senza 3D

È la tappa 1: stesso HTML, foto e clip al posto delle scene. Chi ha «riduci animazioni» vede foto ferme, video solo premendo, e un pulsante «Guarda in 3D» se lo vuole comunque. Se il 3D cade a metà, la foto della scena entra in dissolvenza.

### 4.6 I suoni

Spento all'inizio; la scelta si ricorda. I file si scaricano solo accendendolo: 0,24 MB, più la musica quando serve.

| Suono | Dove |
|---|---|
| `shutter` | Saracinesca |
| `horn`, `hello-1` … `hello-4` | Premendo camion e corrieri |
| `door-open`, `door-shut`, `box` | Portoni, pacchi e scatola |
| `engine-start`, `engine-loop`, `engine-stop` | Partenza, viaggio (più acuto se si scorre veloce), arrivo |
| `skid` | Il cono schivato |
| `click`, `ding` | Pulsanti, ticchettio, cambio pacco |
| `crack`, `boom`, `pop` | Botto, fumo, coriandoli |
| `cheer` | Consegna |
| `theme` | Sottofondo basso, tranne nel ballo |
| `disco-loop` | «Balla» |

I suoni singoli partono solo andando avanti e una volta per passaggio.

---

## 5. Il conto del peso

### Da scaricare

Pesi veri dei file. «Stretto» è ciò che arriva davvero.

| Scena | Modelli nuovi | Interi | Stretti | Altro |
|---|---|---|---|---|
| Prima della saracinesca | 14 | 4,05 MB | 1,68 MB | superfici e foglie 1,64 · three.js e GSAP 0,22 · caratteri 0,04 · interfaccia circa 0,1 |
| **Totale prima scena** | | | **circa 3,7 MB** | limite 6 MB: **dentro** |
| 2 – Si carica | 5 | 1,01 MB | 0,48 MB | |
| 3 – Si guida | 14 | 1,36 MB | 0,68 MB | gelati, solo Alto: 0,27 |
| 4 – Pacchi | 14 | 1,70 MB | 1,03 MB | |
| 5 – Guaio | 0 | – | – | |
| 6 – Amici | 1 | 0,54 MB | 0,20 MB | non su telefono |
| 8 – Consegna | 3 | 0,38 MB | 0,20 MB | |
| **Tutto il 3D** | | | **circa 6,5 MB** | |
| Trailer | – | 9,7 MB | – | solo premendo |
| Sei clip | – | circa 6 MB | – | solo quando si vedono; versione piccola su telefono |

### Da disegnare

Il limite è 200 chiamate da computer e 90 da telefono. «Provato» viene dalle inquadrature vere; dove il camion era ancora intero ho scritto il numero alto, che scenderà di circa 40.

| Scena | Computer, provato | Telefono, provato | Personaggi insieme (computer / telefono) |
|---|---|---|---|
| 1 – Piazzale | 142–148 (camion intero) | 80 | 4 / 3 |
| 2 – Si carica | 69–90 | 70–73 | 4 / 3 |
| 3 – Di fianco, davanti | 105, 112 | 60, 63 | 2 / 2 |
| 3 – Da dietro, il punto più pesante | **156** (era 202) | 70 | 2 / 2 |
| 3 – Temporale | 163 con i gelati interi | circa 65, senza traffico | 2 / 2 |
| 4 – Pacchi | 79–91 (camion intero) | 56 | 2 / 0 |
| 5 – Guaio | 80–140 | 56–66 | 4 / 3 |
| 6 – Amici | 78 | 37, più luci e lampioni | 6 / 4 |
| 8 – Consegna | 108–138 (camion intero) | 46 | 4 / 3 |

**Tutte dentro ai limiti.** Il più alto da telefono è il piazzale, con 10 chiamate di margine: ogni oggetto in più lì va pesato.

**Memoria:** le superfici occupano circa 19 MB nella scheda video. Mentre si preparano ne servono per un attimo circa 175 di memoria normale: vedi il rischio 2.

---

## 6. I rischi, dal più grave

| | Rischio | La prova più piccola che lo toglie | Se va male |
|---|---|---|---|
| 1 | **Non è fluida sui telefoni veri**, o scaldano. Finora ho provato solo su un computer potente: i conti dicono di sì, la prova no | Primo giorno della tappa 2: la pagina aperta sui telefoni per due minuti con `?misure` | Pixel e ombre più bassi, poi meno case. In ultimo, su quei telefoni, le foto |
| 2 | **Un iPhone chiude la pagina per la memoria**, preparando le superfici (un'immagine da 4096×3584) | La stessa pagina, aperta su un iPhone e ricaricata cinque volte | Si chiede alla cartella del gioco un foglio di superfici più piccolo |
| 3 | **Scatti quando appare qualcosa di nuovo.** Il primo disegno mi è costato 457 ms anche su questo computer | Tappa 2: misuro il primo secondo dopo la saracinesca. Tappa 3: l'ingresso nella scena 2 | Si prepara di più dietro la saracinesca, accettando un secondo in più |
| 4 | **Qualcosa resta fuori posto** tornando indietro, saltando in fondo o ricaricando a metà | `tests/scroll.mjs` dalla tappa 2: salti a caso fra le scene e confronto delle posizioni | La scena si ridisegna da capo a ogni ingresso |
| 5 | **Il download non arriva al gioco:** Chrome, Edge o Windows possono avvisare che il file è insolito o non firmato | Appena lo zip è online, scaricarlo e aprirlo su un PC che non l'ha mai visto | Avviso già pronto nella pagina; l'unica cura vera è firmare il gioco |
| 6 | **Il testo copre il camion** o non si legge in qualche formato | Foto automatiche di ogni scena nelle cinque misure, a ogni tappa | Si sposta il punto di camera di quel formato |
| 7 | **Dentro l'app di TikTok** condivisione e download non vanno | Tappa 1: aprire il link di prova da un messaggio TikTok | Indirizzo grande da copiare, già previsto |
| 8 | **Certificato che non nasce** (errore 525) | Già capitato con `bio-prova`: si segue l'ordine della parte 7 | Certificato di origine di Cloudflare |
| 9 | **Troppi download.** Il piano gratuito di Cloudflare non è pensato per distribuire file grossi | Guardare il traffico nella prima settimana | Lo zip va su uno spazio apposta: si cambia solo `release.json` |

---

## 7. Metterla online

### Cosa faccio io

1. Costruisco la pagina in `deliverit/`.
2. Preparo le modifiche a `.htaccess`, `.gitignore` e nomi riservati.
3. Preparo `robots.txt`, mappa del sito, 404 e anteprime.
4. Dopo ogni tuo invio controllo da fuori: https, rimandi, memoria di Cloudflare, anteprime, console.
5. Dopo che hai caricato lo zip, e se mi dai l'ok a scaricarlo, controllo che l'impronta sia quella giusta.

Non faccio commit, non pubblico e non tocco Cloudflare, hPanel o DNS.

### Cosa fai tu

**A. Per vederla prima di pubblicarla**

1. Apri il terminale in `deliverit-src` e lancia `npm run guarda`.
2. Apri gli indirizzi che scrive, dal computer e dal telefono sullo stesso Wi-Fi.

**B. Per aprire l'indirizzo vero** (una volta sola, circa mezz'ora). I nomi dei menu possono essere un po' diversi.

1. Fai commit e invio: la cartella `deliverit` deve essere già sul server.
2. In **hPanel** vai su *Siti web → cripsum.com → Domini → Sottodomini*.
3. Scrivi `deliverit` come nome.
4. Spunta *Cartella personalizzata per sottodominio* e scrivi `deliverit`. **Non** scegliere «Utilizza la directory public_html»: quella era per `bio`. Premi *Crea*.
5. Sempre in hPanel copia l'indirizzo IP del sito: è nei dettagli del piano di hosting.
6. In **Cloudflare** apri *cripsum.com → DNS → Record → Aggiungi record*. Tipo `A`, nome `deliverit`, indirizzo l'IP appena copiato, **nuvola grigia**. Salva.
7. Torna in **hPanel**, *Sicurezza → SSL*, scegli `deliverit.cripsum.com` e premi *Installa*. Aspetta che diventi *Attivo*: può volerci qualche minuto.
8. In **Cloudflare** modifica quel record e accendi la **nuvola arancione**. Salva.
9. Apri `https://deliverit.cripsum.com` in una finestra in incognito. Deve esserci il lucchetto.

Se vedi l'errore 525, rimetti la nuvola grigia, aspetta il certificato e riprova.

**C. Per caricare lo zip**

1. In **hPanel** apri *File → Gestione file* ed entra in `public_html/deliverit`.
2. Crea la cartella `files`, se non c'è, ed entra.
3. Carica `DeliverIt-Beta-0.9.19.zip`, che sta nella cartella `Builds` del gioco. Lascia la pagina aperta fino alla fine.
4. Se dice che è troppo grande, usa FileZilla con i dati di *File → Account FTP* e trascinalo nella stessa cartella.
5. Premi *Scarica* dalla pagina e apri il gioco.

Lo zip non passa mai da Git.

**D. Per `ohpygames.cripsum.com`**

1. In **Cloudflare**, *DNS → Aggiungi record*: tipo `CNAME`, nome `ohpygames`, destinazione `cripsum.com`, nuvola **arancione**.
2. *Regole → Regole di reindirizzamento → Crea regola*.
3. Condizione: *Nome host* uguale a `ohpygames.cripsum.com`.
4. Azione: reindirizzamento statico a `https://deliverit.cripsum.com/`, codice **302**. Non 301: i browser lo ricordano a lungo, e un giorno lì ci sarà la pagina dello studio.

**E. Per la voce nella pagina Download**

Nel pannello, *Shop → Download*, con lo stato «presto» finché la pagina non è aperta:

| Campo | Cosa scrivere |
|---|---|
| Nome (IT) e (EN) | DELIVER IT! |
| Slug | `deliver-it` |
| Tipo | Link |
| Link | `https://deliverit.cripsum.com/it/` |
| Link inglese | `https://deliverit.cripsum.com/` |
| Descrizione breve (IT) | Fino a sei corrieri, un camion e pacchi che non vogliono farsi consegnare. |
| Descrizione breve (EN) | Up to six couriers, one truck and packages that don't want to be delivered. |
| Immagine | `https://deliverit.cripsum.com/og.jpg` (si vede solo a pagina online) |
| Badge (IT) e (EN) | Beta |
| Testo bottone (IT) / (EN) | Vai alla pagina del gioco / Go to the game page |
| In evidenza | sì |

Tre cose da sapere: per i primi 14 giorni il sito mostra «Nuovo» al posto di «Beta»; nell'elenco il pulsante dice sempre «Apri», mentre il tuo testo si vede nella scheda; il contatore conterà le visite alla pagina, non i download.

---

## 8. I controlli finali

**Il download**
- [ ] Parte da Chrome, Edge e Firefox; l'impronta è giusta e il gioco si apre.
- [ ] Il pulsante si preme prima che il 3D sia pronto e con JavaScript spento.
- [ ] Da telefono «Mandami il link» condivide, o copia dove non si può condividere.
- [ ] Dentro l'app di TikTok si riesce a copiare l'indirizzo.

**Lo scorrimento**
- [ ] Avanti e indietro velocissimo per tutta la pagina: niente resta fuori posto.
- [ ] Ricaricando a metà di ogni scena si riparte da lì.
- [ ] Saltando in fondo appena aperta la pagina, il pulsante c'è subito.
- [ ] In nessun punto la pagina si blocca o si sposta da sola.

**L'aspetto**
- [ ] 375×812, 768×1024, 1280×720, 1920×1080, 2560×1440: nessuna scritta copre il camion o esce dallo schermo.
- [ ] Telefono girato in orizzontale.
- [ ] Nessuna casa che appare di colpo, nessuna ombra che trema, nessuna riga all'orizzonte.
- [ ] Nessuna data d'uscita, prezzo o promessa fuori posto, video compresi.

**La fluidità**
- [ ] Telefono Android medio, iPhone e portatile senza scheda video: fluidi per cinque minuti e non scottano.
- [ ] Dieci minuti con la pagina aperta: la memoria non cresce.
- [ ] Sotto 200 chiamate da computer e 90 da telefono, in ogni scena.
- [ ] Il 3D si ferma davvero a scheda nascosta e davanti ai video.
- [ ] Un iPhone in risparmio energetico non finisce alle foto.

**Per tutti**
- [ ] Completa e curata con «riduci animazioni» e senza WebGL.
- [ ] Solo tastiera, dall'inizio al download; «Salta alla fine» è il primo elemento.
- [ ] Una passata con un lettore di schermo in tutte e due le lingue.
- [ ] Contrasto almeno 4,5, o 3 per le scritte grandi; un solo bagliore nel botto.

**Online**
- [ ] Lucchetto su `deliverit` e `ohpygames`; `cripsum.com/deliverit` porta al gioco.
- [ ] `cripsum.com/deliverit-src/` è chiuso, `bio.cripsum.com` e il resto del sito vanno come prima.
- [ ] Una versione nuova si vede subito, senza svuotare la memoria del browser.
- [ ] Anteprima giusta su Discord, WhatsApp e X, in inglese e in italiano.
- [ ] Lighthouse da telefono: accessibilità e SEO almeno 95, prestazioni almeno 80.
- [ ] Nessun errore nella console, nessuna richiesta ad altri siti.
- [ ] La voce nella pagina Download porta qui, nella lingua giusta.
- [ ] Crediti dei suoni nel piede; da nessuna parte il nome vero, la mail o foto private.

---

## 9. Due domande

1. **Il trailer dice «COMING 2027».** Lo taglio prima di quel cartello, così non promettiamo una data, o la data va bene e resta com'è? Se non mi dici niente, lo taglio al secondo 41.
2. **Con cosa possiamo provarla?** Mi servono i modelli del tuo telefono e, se conosci qualcuno che può aprire un link, di un iPhone e di un portatile senza scheda video. Se manca l'iPhone, il rischio 2 resta aperto e lì parto prudente, con la grafica più leggera.

---

## 10. Com'è andata

**Le tue risposte.** Il trailer resta intero, con «COMING 2027». La pagina deve essere perfetta anche da telefono. In più c'è la sezione «Chi l'ha fatto», con cripsum (Developer) e mychy (Game designer): foto prese dal sito e collegamento ai profili.

**Cosa è diverso dal piano**

| Piano | Com'è |
|---|---|
| GSAP e ScrollTrigger | Non servono: bastano poche righe, e la pagina pesa meno |
| Nomi dei file | `src/stage.js` fa il direttore, le inquadrature sono in `src/shots.js`, le scene in `src/scenes/` senza numero, le prove in `tests/check.mjs` |
| Camion coricato con il tetto verso chi guarda | Cade con il muso verso chi guarda: si vedeva solo il fondo scuro |
| Da telefono meno di 90 disegni per immagine | Sono al massimo **153** (carico), 51–116 nelle altre scene. La fluidità sul computer regge, ma va confermata sui telefoni veri |
| Pulsanti rossi a 24 px in grassetto | Il rosso è un po' più scuro, così basta la scritta normale |
| Copia di prova in `deliverit-prova/` | Tolta: era un doppione. Si prova direttamente su `deliverit.cripsum.com` |
| Lighthouse | Non fatto: si fa con la pagina online |

**Misurato su questo computer**

| | Computer | Telefono (simulato) |
|---|---|---|
| Prima scena | 4,9 MB | 4,8–5,0 MB |
| Immagine peggiore in tutta la pagina | 42 ms | 42–55 ms |
| Memoria dopo cinque giri | ferma | ferma |

**Da provare con apparecchi veri:** fluidità e calore sui telefoni, memoria degli iPhone, portatili senza scheda video, l'app di TikTok, il download da Chrome, Edge e Firefox.
