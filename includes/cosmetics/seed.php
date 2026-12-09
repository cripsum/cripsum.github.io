<?php

declare(strict_types=1);

/**
 * Shop Godos — il catalogo iniziale (piano bottega-piano.md, § 4).
 *
 * Da qui escono sia la parte di dati di migrations/2026_12_07_shop_godos_cosmetici.sql
 * (con lo strumento proposte-home/strumenti/bottega/genera-migrazione.php) sia
 * il riempimento automatico quando la migrazione manca. Gli slug non cambiano
 * mai: nomi, prezzi, rarita' e gruppo si cambiano dal pannello, e
 * l'inserimento e' sempre INSERT IGNORE, quindi non tocca quello che il
 * pannello ha gia' cambiato.
 */

require_once __DIR__ . '/templates.php';

/**
 * La versione del catalogo iniziale: si alza quando qui si aggiungono pezzi. Al primo
 * avvio con una versione nuova cosm_after_ready() rilancia il riempimento, che
 * aggiunge solo gli slug che mancano (INSERT IGNORE): non tocca niente del resto.
 * 1 = B1 (146 pezzi), 2 = B5 (10 badge in piu'), 3 = effetti chat come veste della bolla
 * (nomi e descrizioni nuove: i database gia' riempiti le prendono da revisions.php), 4 = Set completi:
 * 7 pezzi per Set (13 nuovi, 5 ingressi singoli dentro il loro Set), Sakura Notturna rifatto, 5 = rifinitura:
 * niente nomi doppi, descrizioni dei pezzi ridisegnati, i titoli-impresa con il loro emblema, 6 = R10:
 * il Set Prisma con l'effetto profilo nuovo e l'ingresso che diventa «Proiezione Olografica», 7 = R10: l'Eclissi
 * con l'effetto profilo e l'ingresso nuovi (cambiano solo le descrizioni), 8 = R10: Oro Imperiale rifatto tutto
 * (cambiano le descrizioni di cornice, effetto, card e ingresso; il rombo della cornice diventa un sigillo), 9 = R10:
 * Caos Cremisi rifatto tutto (descrizioni del Set e dei pezzi), 10 = R10: Abisso Cosmico rifatto (la card diventa
 * «Abisso Profondo», descrizioni del Set e dei pezzi), 11 = R10: Cyber 2099 rifatto (descrizioni dei pezzi), 12 = R10:
 * Gelo Artico rifatto (descrizioni dei pezzi), 13 = R10: Tesoro del Godo rifatto (descrizioni dei pezzi),
 * 14 = R10: i 10 effetti profilo e i 4 ingressi singoli rifatti (descrizioni), 15 = card Caos senza strappo, Neve
 * Profonda con il ghiaccio ai bordi, Jackpot senza mucchi (descrizioni) e sei tinte nuove per i messaggi, 16 = prezzi
 * piu' normali, circa un quinto (COSM_PRICES; cambiano solo i pezzi ancora al prezzo di partenza).
 */
const COSM_CATALOG_VERSION = 16;

/**
 * Un pezzo del catalogo.
 * $pool null = permanente per Comuni e Rari, rotazione per il resto.
 */
function cosm_seed_item(string $slug, string $slot, string $template, string $rarity, string $nameIt, string $nameEn,
    string $descIt = '', string $descEn = '', ?string $palette = null, ?string $pool = null, ?int $price = null, array $extra = []): array
{
    return [
        'slug' => $slug,
        'slot' => $slot,
        'template' => $template,
        'palette' => cosm_palette_clean($palette),
        'rarity' => $rarity,
        'price_godos' => $price ?? cosm_suggested_price($slot, $rarity),
        'pool' => $pool ?? (in_array($rarity, ['comune', 'raro'], true) ? 'permanente' : 'rotazione'),
        'name_it' => $nameIt,
        'name_en' => $nameEn,
        'desc_it' => $descIt,
        'desc_en' => $descEn,
        'unlock_rule' => $extra['unlock_rule'] ?? null,
        'badge' => $extra['badge'] ?? null,
        // Variante di colore: lo slug del pezzo principale del gruppo (la migrazione lo trasforma in variant_of).
        'variant_of' => $extra['variant_of'] ?? null,
        // Il Set di cui fa parte (slug): la migrazione lo mette in cosmetic_set_items.
        'set' => $extra['set'] ?? null,
    ];
}

/** I 9 Set con i loro 7 pezzi: un pezzo per tipo (cornice, effetto, nome, titolo, card, chat, ingresso). Quelli fatti
 *  dal pannello possono essere bundle liberi (COSM_SET_PIECES_MAX). */
function cosm_seed_sets(): array
{
    $s = static fn(string $slug, string $rarity, string $palette, int $discount, string $nameIt, string $nameEn, string $descIt, string $descEn, string $badgeColor, array $pieces): array => [
        'slug' => $slug, 'rarity' => $rarity, 'palette' => cosm_palette_clean($palette), 'discount_pct' => $discount,
        'name_it' => $nameIt, 'name_en' => $nameEn, 'desc_it' => $descIt, 'desc_en' => $descEn,
        'pool' => 'rotazione', 'emblem' => $slug, 'badge_color' => $badgeColor, 'pieces' => $pieces,
    ];
    $i = 'cosm_seed_item';

    return [
        $s('eclissi', 'mitico', '#0b0b0c,#ffd98a,#fff6e0', 25, 'Eclissi', 'Eclipse',
            'Il Sole si spegne, resta la corona. Cinque pezzi neri e oro per chi arriva sempre in ritardo ma fa comunque scena.',
            'The Sun goes out, the corona stays. Five black and gold pieces for whoever is always late but still makes an entrance.', '#ffd98a', [
                $i('eclissi-cornice', 'frame', 'eclissi', 'mitico', 'Corona d\'Eclissi', 'Eclipse Corona',
                    'Disco nero, raggi di corona che girano piano e un lampo che percorre il bordo.', 'A black disc, slowly turning corona rays and a flash running along the edge.', '#0b0b0c,#ffd98a,#fff6e0'),
                $i('eclissi-effetto', 'profile_fx', 'eclissi', 'leggendario', 'Aura dell\'Eclissi', 'Eclipse Aura',
                    'L\'eclissi totale in alto, con la corona a filamenti e le stelle; ogni tanto le perle di Baily e il primo raggio.', 'A total eclipse high in the sky with a filament corona and stars; now and then Baily\'s beads and the first ray of light.', '#0b0b0c,#ffd98a,#fff6e0'),
                $i('eclissi-nome', 'name_style', 'luce', 'leggendario', 'Luce Radente', 'Grazing Light',
                    'Lettere avorio con un filo di luce calda che le attraversa.', 'Ivory letters crossed by a thread of warm light.', '#fff6e0,#ffd98a'),
                $i('eclissi-titolo', 'title', 'corona', 'epico', 'Ombra del Sole', 'Shadow of the Sun', '', '', '#0b0b0c,#ffd98a'),
                $i('eclissi-card', 'card_theme', 'totalita', 'leggendario', 'Totalità', 'Totality',
                    'Card nera a grana fine: la corona dell\'eclissi sorge dal bordo in alto e un arco d\'oro le resta vicino.', 'A fine-grain black card: the eclipse corona rises from the top edge, with a gold arc beside it.', '#0b0b0c,#ffd98a,#fff6e0'),
                $i('eclissi-chat', 'chat_flair', 'corona', 'leggendario', 'Corona', 'Corona',
                    'Nero assoluto e un\'eclissi nell\'angolo della bolla: la corona gira piano.', 'Absolute black and an eclipse in the corner of your bubble: the corona slowly turns.', '#0b0b0c,#ffd98a,#fff6e0'),
                $i('ingresso-eclissi', 'entrance', 'eclissi', 'leggendario', 'Eclissi Totale', 'Total Eclipse', 'La Luna copre il Sole al posto della tua foto, si apre la corona, poi il primo raggio riporta la luce e ti scopre.', 'The Moon covers the Sun where your photo is, the corona opens, then the first ray brings back the light and reveals you.', '#0b0b0c,#ffd98a'),
            ]),
        $s('prisma', 'mitico', '#f4f1ea,#1a1a1c', 25, 'Prisma', 'Prism',
            'Vetro tagliato, luce che si piega e colori che compaiono solo sui bordi. Il Set più elegante dello shop.',
            'Cut glass, bending light and colours that only show up on the edges. The most elegant Set in the shop.', '#f4f1ea', [
                $i('prisma-cornice', 'frame', 'prisma', 'mitico', 'Rifrazione', 'Refraction',
                    'Anello di vetro a dodici facce: la luce si scompone e segue il puntatore.', 'A twelve-faceted glass ring: light splits and follows your pointer.', '#f4f1ea,#1a1a1c'),
                $i('prisma-effetto', 'profile_fx', 'caustiche', 'leggendario', 'Caustiche', 'Caustics',
                    'Un prisma di vetro che ruota piano, lo spettro che si apre sulla pagina e la luce che danza come sul fondo di una piscina.', 'A slowly turning glass prism, a spectrum opening across the page and light dancing like the bottom of a pool.', '#f4f1ea'),
                $i('prisma-nome', 'name_style', 'holo', 'leggendario', 'Olografico', 'Holographic',
                    'Foil iridescente che cambia colore con il movimento.', 'Iridescent foil that shifts colour as you move.', '#f4f1ea'),
                $i('prisma-titolo', 'title', 'foil', 'epico', 'Mito Vivente', 'Living Myth', '', '', '#f4f1ea'),
                $i('prisma-card', 'card_theme', 'holo', 'leggendario', 'Carta Olografica', 'Holo Card',
                    'La card diventa una carta collezionabile olografica.', 'Your card becomes a holographic collectible card.', '#f4f1ea,#1a1a1c'),
                $i('prisma-chat', 'chat_flair', 'prisma', 'leggendario', 'Prisma', 'Prism',
                    'Perla con il bordo iridescente; una banda di luce scomposta passa sulla bolla.', 'Pearl with an iridescent edge; a band of split light sweeps across your bubble.', '#f4f1ea,#1a1a1c'),
                $i('prisma-ingresso', 'entrance', 'rifrazione', 'leggendario', 'Proiezione Olografica', 'Holographic Projection',
                    'Nel buio un fascio costruisce il tuo profilo riga per riga, poi i colori si riallineano e la proiezione si stabilizza.', 'In the dark a beam builds your profile line by line, then the colours realign and the projection settles.', '#f4f1ea,#1a1a1c'),
            ]),
        $s('oro-imperiale', 'mitico', '#d6a84f,#f5ead0,#4a0f14', 25, 'Oro Imperiale', 'Imperial Gold',
            'Alloro, oro lucido e un sigillo di ceralacca. Per chi i Godos li conta a pile.',
            'Laurel, polished gold and a wax seal. For those who count their Godos in stacks.', '#d6a84f', [
                $i('oro-cornice', 'frame', 'alloro', 'mitico', 'Alloro Imperiale', 'Imperial Laurel',
                    'Corona d\'alloro foglia per foglia, con le bacche, un fiocco rosso e un sigillo di ceralacca; un riflesso passa sulle foglie.', 'A laurel wreath leaf by leaf, with berries, a red ribbon and a wax seal; a gleam passes over the leaves.', '#d6a84f,#f5ead0,#4a0f14'),
                $i('oro-effetto', 'profile_fx', 'foglia', 'leggendario', 'Foglia d\'Oro', 'Gold Leaf',
                    'Drappi di velluto rosso con le frange d\'oro e foglia d\'oro che cade e brilla quando gira verso la luce.', 'Red velvet drapes with gold fringe, and gold leaf falling and flashing as it turns to the light.', '#d6a84f,#f5ead0'),
                $i('oro-nome', 'name_style', 'oro', 'leggendario', 'Oro Lucido', 'Polished Gold',
                    'Oro metallico con un riflesso che passa.', 'Metallic gold with a passing glint.', '#d6a84f,#f5ead0'),
                $i('oro-titolo', 'title', 'oro', 'epico', 'Imperatore dei Godos', 'Emperor of Godos', '', '', '#d6a84f'),
                $i('oro-chat', 'chat_flair', 'sigillo', 'leggendario', 'Sigillo d\'Oro', 'Gold Seal',
                    'Lacca nera, doppio filo e angoli d\'oro, un sigillo di ceralacca accanto all\'ora.', 'Black lacquer, a double gold line and gold corners, a wax seal by the time.', '#d6a84f,#4a0f14'),
                $i('oro-card', 'card_theme', 'lacca', 'leggendario', 'Lacca Imperiale', 'Imperial Lacquer',
                    'Lacca rossa e nera, damasco d\'oro, doppio filo con il filo rosso, borchie e alloro negli angoli.', 'Red and black lacquer, gold damask, a double line with a red thread, studs and laurel in the corners.', '#d6a84f,#f5ead0,#4a0f14'),
                $i('oro-ingresso', 'entrance', 'proclama', 'leggendario', 'Proclama', 'Proclamation',
                    'Due stendardi si srotolano, l\'alloro cresce attorno alla foto e il sigillo di ceralacca si imprime sulla card.', 'Two banners unroll, laurel grows around your photo and a wax seal stamps the card.', '#d6a84f,#f5ead0,#4a0f14'),
            ]),
        $s('sakura-notturna', 'leggendario', '#0e0f13,#ffb3c4,#ffc98a', 20, 'Sakura Notturna', 'Night Sakura',
            'Una notte di hanami: la luna, i rami in fiore, petali che cadono anche quando nessuno guarda.',
            'A hanami night: the moon, blossoming branches, petals falling even when nobody is watching.', '#ffb3c4', [
                $i('sakura-cornice', 'frame', 'sakura', 'leggendario', 'Ramo di Ciliegio', 'Cherry Branch',
                    'Un ramo vero che abbraccia la foto: fiori, boccioli e petali che si staccano.', 'A real branch hugging your photo: blossoms, buds and drifting petals.', '#0e0f13,#ffb3c4,#ffc98a'),
                $i('sakura-effetto', 'profile_fx', 'hanami', 'leggendario', 'Hanami', 'Hanami',
                    'La luna, due rami in fiore che ondeggiano dagli angoli, petali su tre piani e una folata ogni tanto.', 'The moon, two blossoming branches swaying from the corners, petals in three layers and a gust now and then.', '#ffb3c4,#ffc98a'),
                $i('sakura-nome', 'name_style', 'sakura', 'epico', 'Inchiostro di Sakura', 'Sakura Ink',
                    'Rosa e pesca che scorrono, un fiore che gira davanti al nome, un petalo che passa.', 'Pink and peach flowing, a blossom turning before your name, a passing petal.', '#ffb3c4,#ffc98a'),
                $i('sakura-titolo', 'title', 'hanami', 'epico', 'Fiore di Mezzanotte', 'Midnight Bloom', '', '', '#ffb3c4'),
                $i('sakura-chat', 'chat_flair', 'petalo', 'raro', 'Petalo', 'Petal',
                    'Carta rosa con un ramo di ciliegio; due petali cadono piano.', 'Pink paper with a cherry branch; two petals drift down.', '#ffb3c4', 'rotazione'),
                $i('sakura-card', 'card_theme', 'hanami', 'leggendario', 'Notte di Hanami', 'Hanami Night',
                    'Notte, un ramo in fiore sopra la card, la luna e petali che scendono.', 'Night, a blossoming branch over your card, the moon and falling petals.', '#0e0f13,#ffb3c4,#ffc98a'),
                $i('sakura-ingresso', 'entrance', 'hanami', 'leggendario', 'Folata di Hanami', 'Hanami Gust',
                    'Scende la notte, entrano i rami e una folata di petali gira attorno alla foto.', 'Night falls, the branches come in and a gust of petals swirls around your photo.', '#0e0f13,#ffb3c4,#ffc98a'),
            ]),
        $s('cyber-2099', 'leggendario', '#070807,#c8ff2e,#ff2d55', 20, 'Cyber Glitch 2099', 'Cyber Glitch 2099',
            'Interfaccia da mirino, segnale corrotto e un kernel che non ce la fa più.',
            'A targeting interface, a corrupted signal and a kernel that has had enough.', '#c8ff2e', [
                $i('cyber-cornice', 'frame', 'hud', 'leggendario', 'HUD 2099', 'HUD 2099',
                    'Anello a segmenti con il reticolo e le tacche del mirino, il radar che gira e un salto di glitch ogni tanto.', 'A segmented ring with a reticle and crosshair ticks, a sweeping radar and a glitch jump now and then.', '#c8ff2e,#ff2d55'),
                $i('cyber-effetto', 'profile_fx', 'segnale', 'leggendario', 'Segnale Corrotto', 'Corrupted Signal',
                    'Una città lontana con le finestre che si accendono, il pavimento a griglia che scorre, colonne di dati e ogni tanto il segnale che si corrompe.', 'A distant city with windows lighting up, a scrolling grid floor, data columns and now and then a corrupted signal.', '#c8ff2e,#ff2d55'),
                $i('cyber-nome', 'name_style', 'glitch', 'epico', 'Micro-glitch', 'Micro-glitch',
                    'Il nome si sdoppia in lime e rosso per pochi fotogrammi.', 'Your name splits into lime and red for a few frames.', '#c8ff2e,#ff2d55'),
                $i('cyber-titolo', 'title', 'glitch', 'epico', 'Kernel Panic', 'Kernel Panic', '', '', '#c8ff2e'),
                $i('cyber-card', 'card_theme', 'hud', 'epico', 'Interfaccia', 'Interface',
                    'Angoli da mirino, il righello, le letture negli angoli, la griglia e una riga di scansione che passa.', 'Targeting corners, a ruler, corner readouts, a faint grid and a sweeping scan line.', '#c8ff2e'),
                $i('cyber-chat', 'chat_flair', 'terminale', 'epico', 'Terminale', 'Terminal',
                    'Un terminale: «>» davanti, angoli da mirino, ogni tanto un glitch; arrivando si scrive da solo.', 'A terminal: «>» in front, crosshair corners, a glitch now and then; it types itself when it arrives.', '#070807,#c8ff2e,#ff2d55'),
                $i('ingresso-avvio', 'entrance', 'avvio', 'epico', 'Avvio di Sistema', 'System Boot', 'Il tubo si accende, il sistema si avvia riga per riga, il profilo si disegna in fil di ferro e la scansione lo riempie.', 'The tube switches on, the system boots line by line, your profile is drawn in wireframe and the scan fills it in.', '#c8ff2e,#ff2d55'),
            ]),
        $s('abisso-cosmico', 'leggendario', '#020608,#3fe0c5,#eafffb', 20, 'Abisso Cosmico', 'Cosmic Abyss',
            'Una lente gravitazionale, due lune, una nebulosa che non finisce mai e un salto nell\'iperspazio.',
            'A gravitational lens, two moons, a nebula that never ends and a jump into hyperspace.', '#3fe0c5', [
                $i('abisso-cornice', 'frame', 'lente', 'leggendario', 'Lente Gravitazionale', 'Gravitational Lens',
                    'Alone deformato attorno alla foto e due lune che le girano intorno.', 'A warped halo around your photo and two moons orbiting it.', '#3fe0c5,#eafffb'),
                $i('abisso-effetto', 'profile_fx', 'nebbia', 'leggendario', 'Nebbia Cosmica', 'Cosmic Mist',
                    'Una nebulosa dipinta che si muove piano, una galassia lontana, stelle su tre piani e ogni tanto una cometa.', 'A painted nebula drifting slowly, a distant galaxy, stars on three layers and now and then a comet.', '#3fe0c5,#eafffb'),
                $i('abisso-nome', 'name_style', 'stelle', 'epico', 'Polvere di Stelle', 'Stardust',
                    'Dentro le lettere la nebulosa e le stelle dell\'abisso, su tre piani che scorrono.', 'Inside the letters, the nebula and stars of the abyss on three drifting layers.', '#3fe0c5,#eafffb'),
                $i('abisso-titolo', 'title', 'abisso', 'epico', 'Viandante dell\'Abisso', 'Abyss Walker', '', '', '#3fe0c5'),
                $i('abisso-chat', 'chat_flair', 'orbita', 'raro', 'Orbita Abissale', 'Abyssal Orbit',
                    'Il cielo dell\'abisso con la nebulosa e le stelle che salgono; una piccola luna gira attorno alla tua foto.', 'The sky of the abyss with its nebula and rising stars; a tiny moon orbits your photo.', '#3fe0c5', 'rotazione'),
                $i('abisso-card', 'card_theme', 'abisso', 'leggendario', 'Abisso Profondo', 'Deep Abyss',
                    'Il fondo dell\'abisso: una galassia lontana che gira, la nebulosa che sale, stelle su tre piani.', 'The bottom of the abyss: a distant galaxy turning, the rising nebula, stars on three layers.', '#020608,#3fe0c5,#eafffb'),
                $i('ingresso-portale', 'entrance', 'portale', 'leggendario', 'Portale', 'Portal', 'Le stelle diventano scie, il portale si apre sulla foto e il profilo esce dal centro.', 'The stars turn into streaks, the portal opens over your photo and your profile comes out of the centre.', '#f5f5f7'),
            ]),
        $s('caos-cremisi', 'leggendario', '#0a0607,#e3122f,#ff7a2f', 20, 'Caos Cremisi', 'Crimson Chaos',
            'Ferro spezzato, lava nelle crepe, braci e strappi che bruciano. Per chi in chat lascia il segno.',
            'Broken iron, lava in the cracks, embers and burning tears. For those who leave a mark in chat.', '#e3122f', [
                $i('caos-cornice', 'frame', 'caos', 'leggendario', 'Sigillo del Caos', 'Chaos Sigil',
                    'Anello di ferro nero spezzato, con le crepe di lava che pulsano e le scintille che escono dalle rotture.', 'A broken black iron ring with pulsing lava cracks and sparks escaping from the breaks.', '#e3122f,#ff7a2f'),
                $i('caos-effetto', 'profile_fx', 'braci', 'leggendario', 'Braci', 'Embers',
                    'Terra bruciata con le crepe di lava, braci che salgono con la scia, fumo e cenere; ogni tanto una vampata.', 'Scorched ground with lava cracks, embers rising with trails, smoke and ash; now and then a flare-up.', '#e3122f,#ff7a2f'),
                $i('caos-nome', 'name_style', 'rovente', 'epico', 'Ferro Rovente', 'Red-hot Iron',
                    'Ferro arroventato che respira: bianco-giallo dove scalda, rosso scuro dove si raffredda.', 'Red-hot iron that breathes: white-yellow where it burns, dark red where it cools.', '#e3122f,#ff7a2f'),
                $i('caos-titolo', 'title', 'brace', 'epico', 'Architetto del Caos', 'Architect of Chaos', '', '', '#e3122f'),
                $i('caos-chat', 'chat_flair', 'squarcio', 'raro', 'Squarcio', 'Slash',
                    'Nero bruciato con uno strappo che arde sul bordo e braci che ne escono.', 'Scorched black with a tear burning at the edge and embers coming out of it.', '#e3122f,#ff7a2f', 'rotazione'),
                $i('caos-card', 'card_theme', 'cremisi', 'leggendario', 'Ferita Cremisi', 'Crimson Wound',
                    'Nero bruciato con la sua grana, braci che salgono e il fondo che si scalda di cremisi.', 'Scorched black with its grain, rising embers and a base warming to crimson.', '#0a0607,#e3122f,#ff7a2f'),
                $i('caos-ingresso', 'entrance', 'lacerazione', 'leggendario', 'Lacerazione', 'Laceration',
                    'Una crepa rovente si apre sulla foto, il velo si strappa con le fibre e cade, escono braci e fumo.', 'A red-hot crack opens over your photo, the veil tears with its fibres and falls, embers and smoke pour out.', '#0a0607,#e3122f,#ff7a2f'),
            ]),
        $s('gelo-artico', 'epico', '#eafcff,#8fdcff,#06202b', 20, 'Gelo Artico', 'Arctic Frost',
            'Cristalli, neve profonda e brina che cresce negli angoli. Il Set per iniziare.',
            'Crystals, deep snow and frost growing in the corners. The Set to start with.', '#8fdcff', [
                $i('gelo-cornice', 'frame', 'cristalli', 'epico', 'Cristalli', 'Crystals',
                    'Una corona di colonne di ghiaccio esagonali, con la faccia in luce e quella in ombra, e la brina attorno alla foto.', 'A crown of hexagonal ice columns, lit on one face and shaded on the other, with rime around your photo.', '#eafcff,#8fdcff,#06202b'),
                $i('gelo-effetto', 'profile_fx', 'neve', 'epico', 'Neve Profonda', 'Deep Snow',
                    'La pagina gela dai bordi: brina a rami su tutti i lati, ghiaccioli in alto, neve su tre piani con i cristalli veri vicino e ogni tanto una raffica.', 'The page freezes from its edges: branching frost on every side, icicles along the top, snow on three layers with real crystals up close and now and then a gust.', '#eafcff'),
                $i('gelo-nome', 'name_style', 'brina', 'raro', 'Brina', 'Frost',
                    'Lettere brinate con un luccichio.', 'Frosted letters with a sparkle.', '#eafcff,#8fdcff', 'rotazione'),
                $i('gelo-titolo', 'title', 'gelo', 'raro', 'Cuore di Ghiaccio', 'Heart of Ice', '', '', '#8fdcff', 'rotazione'),
                $i('gelo-card', 'card_theme', 'brina', 'raro', 'Vetro Brinato', 'Frosted Pane',
                    'Vetro brinato con i rami di ghiaccio che crescono dagli angoli.', 'Frosted glass with branches of ice growing from the corners.', '#eafcff,#8fdcff,#06202b', 'rotazione'),
                $i('gelo-chat', 'chat_flair', 'brina', 'raro', 'Lastra di Ghiaccio', 'Ice Sheet',
                    'Ghiaccio chiaro con la brina negli angoli e un luccichio che passa.', 'Clear ice with frost in the corners and a passing glint.', '#eafcff,#8fdcff,#06202b', 'rotazione'),
                $i('ingresso-cristallo', 'entrance', 'cristallo', 'epico', 'Cristallizzazione', 'Crystallize', 'Il ghiaccio cresce dai bordi a rami, la card si congela, le crepe partono dalla foto e tutto si spezza in schegge.', 'Ice grows in from the edges in branches, your card freezes, cracks spread from your photo and it all shatters.', '#eafcff,#8fdcff'),
            ]),
        $s('tesoro-godo', 'epico', '#f2c14e,#2f8f5b,#0a0a0b', 20, 'Tesoro del Godo', 'Godo Treasure',
            'Monete che girano, pioggia di Godos e un titolo che dice tutto.',
            'Spinning coins, a rain of Godos and a title that says it all.', '#f2c14e', [
                $i('godo-cornice', 'frame', 'godos', 'epico', 'Pioggia di Godos', 'Godos Rain',
                    'Una ghiera d\'oro zigrinata attorno alla foto e monete Godo che le girano attorno.', 'A milled gold bezel around your photo with Godo coins orbiting it.', '#f2c14e'),
                $i('godo-effetto', 'profile_fx', 'jackpot', 'epico', 'Jackpot', 'Jackpot',
                    'Monete che cadono girando su tre piani, pulviscolo d\'oro e ogni tanto il jackpot: una cascata dall\'alto.', 'Coins tumbling down on three layers, gold dust and now and then the jackpot: a cascade from above.', '#f2c14e'),
                $i('godo-nome', 'name_style', 'conio', 'raro', 'Conio', 'Minted',
                    'Il nome coniato in rilievo come su una moneta.', 'Your name minted in relief like on a coin.', '#f2c14e', 'rotazione'),
                $i('godo-titolo', 'title', 'conio', 'raro', 'Whale Certificato', 'Certified Whale', '', '', '#f2c14e', 'rotazione'),
                $i('godo-chat', 'chat_flair', 'godo', 'raro', 'Godo', 'Godo',
                    'Oro scuro coniato a monete; la moneta nell\'angolo gira.', 'Dark gold minted with coins; the coin in the corner spins.', '#f2c14e', 'rotazione'),
                $i('godo-card', 'card_theme', 'forziere', 'raro', 'Forziere', 'Treasure Chest',
                    'Panno verde da tavolo da gioco, il bordo zigrinato di una moneta e due Godos negli angoli.', 'Green gaming-table felt, the milled edge of a coin and two Godos in the corners.', '#f2c14e,#2f8f5b,#0a0a0b', 'rotazione'),
                $i('ingresso-oro', 'entrance', 'oro', 'leggendario', 'Corsa all\'Oro', 'Gold Rush', 'Le monete escono a fiotti dalla foto, rimbalzano e si ammucchiano sotto la card, poi un lampo d\'oro la scopre.', 'Coins burst out of your photo, bounce and pile up under your card, then a flash of gold reveals it.', '#f2c14e'),
            ]),
    ];
}

/** I pezzi che non stanno in un Set. */
function cosm_seed_singles(): array
{
    $i = 'cosm_seed_item';
    $items = [];

    // Cornici
    $items[] = $i('filo-argento', 'frame', 'filo', 'comune', 'Filo d\'Argento', 'Silver Thread', 'Un anello d\'argento smussato e un riflesso con la scintilla che gli gira attorno.', 'A bevelled silver ring with a sparkling glint running around it.', '#d9dbe0,#ffffff,#6b6f78');
    $items[] = $i('filo-rame', 'frame', 'filo', 'comune', 'Filo di Rame', 'Copper Thread', 'Un anello di rame smussato e un riflesso con la scintilla che gli gira attorno.', 'A bevelled copper ring with a sparkling glint running around it.', '#c98653,#ffe0c4,#6e3a1c');
    $items[] = $i('filo-ossidiana', 'frame', 'filo', 'comune', 'Filo d\'Ossidiana', 'Obsidian Thread', 'Un anello nero lucido e smussato, con un riflesso e la scintilla.', 'A glossy bevelled black ring with a glint and a sparkle.', '#2a2b30,#c9ccd6,#0b0b0d');
    $items[] = $i('doppio-filo', 'frame', 'doppio', 'comune', 'Doppio Filo', 'Double Thread', 'Due fili tratteggiati che girano in versi opposti.', 'Two dashed threads turning in opposite directions.', '#f5f5f7,#a1a1a6');
    $items[] = $i('orbita', 'frame', 'orbita', 'raro', 'Orbita', 'Orbit', 'Un satellite che gira attorno alla foto lasciando la scia.', 'A satellite circling your photo with a trail.', '#f5f5f7,#38bdf8');
    $items[] = $i('radar', 'frame', 'radar', 'raro', 'Radar', 'Radar', 'Un quadrante attorno alla foto: il fascio spazza e i punti si accendono al suo passaggio.', 'A scope around your photo: the beam sweeps and blips light up as it passes.', '#30d158');
    $items[] = $i('vinile', 'frame', 'vinile', 'raro', 'Vinile', 'Vinyl', 'I solchi di un disco che gira: la tua foto è l\'etichetta.', 'The grooves of a spinning record: your photo is the label.', '#151516,#ff453a');
    $items[] = $i('pixel', 'frame', 'pixel', 'raro', 'Pixel', 'Pixel', 'Un anello 8-bit che avanza a scatti.', 'An 8-bit ring moving in steps.', '#ff453a,#ffd60a');
    $items[] = $i('neon-tramonto', 'frame', 'neon', 'raro', 'Neon Tramonto', 'Sunset Neon', 'Un tubo al neon rosa e arancio, con uno sfarfallio raro.', 'A pink and orange neon tube with a rare flicker.', '#ff4f9a,#ff9f43');
    $items[] = $i('anelli-orbitali', 'frame', 'giroscopio', 'epico', 'Anelli Orbitali', 'Gyroscope', 'Tre anelli che girano attorno alla foto, davanti e dietro, con una cometa di luce su ognuno.', 'Three rings circling your photo, in front and behind, each with a running comet of light.', '#e8e8ed,#c084fc');
    $items[] = $i('catene-dorate', 'frame', 'catene', 'epico', 'Catene Dorate', 'Golden Chains', 'Maglie d\'oro che scorrono attorno alla foto.', 'Gold links sliding around your photo.', '#d6a84f,#fff1c9');
    $items[] = $i('fiamma-blu', 'frame', 'fiamma', 'epico', 'Fiamma Blu', 'Blue Flame', 'Un anello di lingue di fuoco blu che tremolano.', 'A ring of flickering blue flames.', '#3d8bff,#bfe3ff');
    $items[] = $i('aurora-cornice', 'frame', 'aurora', 'epico', 'Aurora', 'Aurora', 'Nastri d\'aurora verde-rosa che ondeggiano attorno alla foto.', 'Green and pink aurora ribbons swaying around your photo.', '#30d18c,#ff78b4');
    $items[] = $i('tempesta', 'frame', 'tempesta', 'epico', 'Tempesta', 'Storm', 'Fulmini sottili che corrono attorno alla foto.', 'Thin lightning bolts running around your photo.', '#dff3ff,#7cc4ff');
    $items[] = $i('fenice', 'frame', 'fenice', 'leggendario', 'Fenice', 'Phoenix', 'Due ali di fuoco che abbracciano la foto e si richiudono.', 'Two wings of fire wrapping your photo and folding back.', '#ff7a2f,#ffd27a,#e3122f');
    $items[] = $i('buco-nero', 'frame', 'buconero', 'mitico', 'Buco Nero', 'Black Hole', 'Un disco d\'accrescimento che gira e un arco di luce piegata sopra la foto.', 'A spinning accretion disc and an arc of bent light over your photo.', '#ffb35c,#fff2d6');
    $items[] = $i('supernova', 'frame', 'supernova', 'mitico', 'Supernova', 'Supernova', 'Il nucleo si accende, un\'onda si espande, ricomincia.', 'The core flares, a shock wave expands, again and again.', '#9be7ff,#ffffff,#ff6b6b');

    // Effetti profilo
    $items[] = $i('lucciole', 'profile_fx', 'lucciole', 'raro', 'Lucciole', 'Fireflies', 'Un prato d\'estate di notte: l\'erba alta che ondeggia e le lucciole che si accendono piano, ogni tanto tutte in fila.', 'A summer meadow at night: tall swaying grass and fireflies glowing softly, now and then all in a row.', '#ffc98a');
    $items[] = $i('neve-leggera', 'profile_fx', 'neveleggera', 'raro', 'Neve Leggera', 'Light Snow', 'Una nevicata quieta di notte: i fiocchi su tre piani si accendono passando nel fascio di un lampione.', 'A quiet snowfall at night: flakes on three layers light up as they drift through a streetlamp beam.', '#ffffff');
    $items[] = $i('stelle-cadenti', 'profile_fx', 'stellecadenti', 'raro', 'Stelle Cadenti', 'Shooting Stars', 'La Via Lattea sopra le colline, le stelle che tremolano e ogni tanto una stella cadente, a volte uno sciame.', 'The Milky Way above the hills, twinkling stars and now and then a shooting star, sometimes a whole shower.', '#ffffff');
    $items[] = $i('pioggia-neon', 'profile_fx', 'pioggianeon', 'epico', 'Pioggia al Neon', 'Neon Rain', 'Pioggia di notte in città: gocce accese di rosa e arancio dalle insegne, l\'asfalto bagnato con i riflessi che tremano.', 'Rain at night in the city: drops lit pink and orange by the signs, wet asphalt with trembling reflections.', '#ff4f9a,#ff9f43');
    $items[] = $i('foglie-autunno', 'profile_fx', 'foglie', 'epico', 'Foglie d\'Autunno', 'Autumn Leaves', 'Foglie vere d\'acero, quercia e betulla che cadono a pendolo da un ramo, e ogni tanto una folata.', 'Real maple, oak and birch leaves swinging down from a branch, and now and then a gust of wind.', '#e07a2f,#c9a227');
    $items[] = $i('coriandoli-lenti', 'profile_fx', 'coriandoli', 'epico', 'Coriandoli Lenti', 'Slow Confetti', 'Una festa al rallentatore: coriandoli a due facce che luccicano girando, stelle filanti e ogni tanto due spari.', 'A party in slow motion: two-sided confetti glinting as they turn, streamers and now and then two poppers.', null);
    $items[] = $i('fulmini-lontani', 'profile_fx', 'fulmini', 'epico', 'Fulmini Lontani', 'Distant Lightning', 'Un temporale all\'orizzonte: le nuvole basse si accendono da dentro e ogni tanto una saetta scende fino a terra.', 'A storm on the horizon: low clouds light up from within and now and then a bolt reaches the ground.', '#dff3ff,#7cc4ff');
    $items[] = $i('pioggia-pixel', 'profile_fx', 'pixelrain', 'epico', 'Pioggia di Pixel', 'Pixel Rain', 'Un piccolo mondo a 8 bit: stelle a pixel, colline a gradini e blocchi che cadono a scatti fino a riempire la fila.', 'A tiny 8-bit world: pixel stars, stepped hills and blocks falling in steps until the row fills up.', '#30d158,#ffd60a');
    $items[] = $i('aurora-boreale', 'profile_fx', 'aurora', 'leggendario', 'Aurora Boreale', 'Northern Lights', 'Tende d\'aurora fatte di raggi sopra le montagne, riflesse nel lago; ogni tanto una tempesta le fa danzare.', 'Aurora curtains made of rays above the mountains, mirrored in the lake; now and then a storm makes them dance.', '#30d18c,#ff78b4');
    $items[] = $i('stormo', 'profile_fx', 'stormo', 'leggendario', 'Stormo', 'Murmuration', 'Uno stormo che vola come un solo animale e cambia forma nel cielo al tramonto, sopra gli alberi.', 'A flock flying as one, changing shape in the sunset sky above the trees.', '#0a0a0b');

    // Stili nome
    $items[] = $i('nome-argento', 'name_style', 'argento', 'comune', 'Argento', 'Silver', 'Argento spazzolato con un riflesso lento.', 'Brushed silver with a slow glint.', '#ffffff,#c9ccd4');
    $items[] = $i('nome-rame', 'name_style', 'rame', 'comune', 'Rame', 'Copper', 'Rame caldo con un riflesso lento.', 'Warm copper with a slow glint.', '#ffe0c4,#c98653');
    $items[] = $i('nome-ossidiana', 'name_style', 'ossidiana', 'comune', 'Ossidiana', 'Obsidian', 'Nero lucido con il bordo illuminato.', 'Glossy black with a lit edge.', '#2a2b30,#c9ccd6');
    $items[] = $i('nome-tramonto', 'name_style', 'tramonto', 'raro', 'Tramonto', 'Sunset', 'Una sfumatura calda che si sposta piano.', 'A warm gradient slowly shifting.', '#ff7a59,#ffb36b,#ff4f9a');
    $items[] = $i('nome-mare', 'name_style', 'mare', 'raro', 'Mare Profondo', 'Deep Sea', 'Verde acqua che ondeggia.', 'Swaying teal.', '#1fb5a8,#7fe3d4');
    $items[] = $i('nome-marmo', 'name_style', 'marmo', 'raro', 'Marmo', 'Marble', 'Marmo bianco con le venature.', 'White marble with veins.', '#f5f5f7,#a1a1a6');
    $items[] = $i('nome-neon-rosso', 'name_style', 'neonrosso', 'raro', 'Neon Rosso', 'Red Neon', 'Un tubo al neon rosso, bagliore stretto.', 'A red neon tube with a tight glow.', '#ff453a');
    $items[] = $i('nome-lava', 'name_style', 'lava', 'epico', 'Lava', 'Lava', 'Roccia scura con colate che scorrono.', 'Dark rock with flowing streams.', '#ffcf5a,#ff5a1f');
    $items[] = $i('nome-inchiostro', 'name_style', 'inchiostro', 'epico', 'Inchiostro', 'Ink', 'Inchiostro che si allarga nelle lettere.', 'Ink spreading through the letters.', '#f5f5f7');
    $items[] = $i('nome-glitch-lieve', 'name_style', 'glitchlieve', 'epico', 'Glitch Lieve', 'Soft Glitch', 'Un glitch in bianco e nero, raro e discreto.', 'A rare, discreet black and white glitch.', '#e8e8ed');
    $items[] = $i('nome-brace', 'name_style', 'brace', 'epico', 'Brace', 'Ember', 'Lettere che covano come brace.', 'Letters smouldering like embers.', '#ff7a2f,#e3122f');
    $items[] = $i('nome-oro-rosa', 'name_style', 'orosa', 'leggendario', 'Oro Rosa Lucido', 'Polished Rose Gold', 'Oro rosa metallico con un riflesso che passa.', 'Metallic rose gold with a passing glint.', '#e8a58f,#ffe1d6');
    $items[] = $i('nome-aurora', 'name_style', 'aurora', 'leggendario', 'Luci del Nord', 'Polar Lights', 'I colori dell\'aurora che scorrono nelle lettere.', 'Aurora colours flowing through the letters.', '#30d18c,#ff78b4');

    // Titoli
    foreach ([
        ['npc-con-ambizioni', 'NPC con Ambizioni', 'NPC with Ambitions'], ['main-character', 'Main Character', 'Main Character'],
        ['tifoso-dei-comuni', 'Tifoso dei Comuni', 'Commons Enjoyer'], ['godo-dipendente', 'Godo Dipendente', 'Godo Addict'],
        ['shitposter-professionista', 'Shitposter Professionista', 'Professional Shitposter'], ['spammer-di-multi', 'Spammer di Multi', 'Multi Spammer'],
        ['investitore-pessimo', 'Investitore Pessimo', 'Terrible Investor'], ['rimasto-certificato', 'Rimasto Certificato', 'Certified Rimasto'],
        ['ha-sempre-ragione', 'Ha Sempre Ragione', 'Always Right'], ['sempre-online', 'Sempre Online', 'Always Online'],
        ['lurker-professionista', 'Lurker Professionista', 'Professional Lurker'], ['turista-della-chat', 'Turista della Chat', 'Chat Tourist'],
    ] as [$slug, $it, $en]) {
        $items[] = $i('titolo-' . $slug, 'title', 'semplice', 'comune', $it, $en);
    }
    foreach ([
        ['pullatore-seriale', 'Pullatore Seriale', 'Serial Puller'], ['maledetto-dal-5050', 'Maledetto dal 50/50', 'Cursed by the 50/50'],
        ['fortunato-di-natura', 'Fortunato di Natura', 'Born Lucky'], ['leggenda-della-chat', 'Leggenda della Chat', 'Chat Legend'],
        ['boss-finale', 'Boss Finale', 'Final Boss'], ['collezionista-ossessivo', 'Collezionista Ossessivo', 'Obsessive Collector'],
        ['veterano-di-cripsum', 'Veterano di Cripsum', 'Cripsum Veteran'],
    ] as [$slug, $it, $en]) {
        $items[] = $i('titolo-' . $slug, 'title', 'semplice', 'raro', $it, $en);
    }
    foreach ([
        ['signore-delle-pull', 'Signore delle Pull', 'Lord of Pulls'], ['fuori-di-testa', 'Fuori di Testa', 'Off the Rails'],
        ['ultimo-boss-del-server', 'Ultimo Boss del Server', 'Server\'s Last Boss'],
    ] as [$slug, $it, $en]) {
        $items[] = $i('titolo-' . $slug, 'title', 'semplice', 'epico', $it, $en);
    }
    foreach ([
        ['collezionista-supremo', 'Collezionista Supremo', 'Supreme Collector'], ['divinita-del-gacha', 'Divinità del Gacha', 'Gacha Deity'],
        ['leggenda-vivente-dei-godos', 'Leggenda Vivente dei Godos', 'Godos Living Legend'],
    ] as [$slug, $it, $en]) {
        $items[] = $i('titolo-' . $slug, 'title', 'semplice', 'leggendario', $it, $en);
    }
    // Titoli che dichiarano un'impresa: non si comprano, si ottengono.
    foreach ([
        ['re-della-torre', 'Re della Torre', 'King of the Tower', 'torre_100', 'Si ottiene battendo il piano 100 della Torre.', 'Earned by beating floor 100 of the Tower.'],
        ['ha-visto-the-one', 'Ha Visto The One', 'Saw The One', 'theone', 'Si ottiene trovando un The One nella Lootbox.', 'Earned by pulling a The One in the Lootbox.'],
        ['campione-di-stagione', 'Campione di Stagione', 'Season Champion', 'stagione_campione', 'Si ottiene chiudendo una stagione dei Duelli in fascia Campione o Leggenda.', 'Earned by finishing a Duels season in Champion or Legend.'],
        ['collezione-completa', 'Collezione Completa', 'Complete Collection', 'collezione_100', 'Si ottiene trovando tutti i personaggi della Lootbox.', 'Earned by finding every Lootbox character.'],
    ] as [$slug, $it, $en, $rule, $dIt, $dEn]) {
        $tpl = ['torre_100' => 'torre', 'theone' => 'theone', 'stagione_campione' => 'stagione', 'collezione_100' => 'collezione'][$rule];
        $items[] = $i('titolo-' . $slug, 'title', $tpl, 'leggendario', $it, $en, $dIt, $dEn, null, 'esclusivo', 0, ['unlock_rule' => $rule]);
    }

    // Temi della card
    $items[] = $i('card-carbonio', 'card_theme', 'carbonio', 'raro', 'Carbonio', 'Carbon', 'Trama di fibra di carbonio con un riflesso che si sposta.', 'Carbon fibre weave with a moving sheen.', '#141416');
    $items[] = $i('card-carta-di-riso', 'card_theme', 'cartariso', 'raro', 'Carta di Riso', 'Rice Paper', 'Carta chiara a fibre, pensata per il tema chiaro.', 'Light fibrous paper, made for the light theme.', '#f3efe6');
    $items[] = $i('card-linea-sottile', 'card_theme', 'lineasottile', 'raro', 'Linea Sottile', 'Fine Line', 'Doppio filo con un riflesso che lo percorre e un piccolo rombo in alto e in basso.', 'A double line with a travelling glint and a small diamond at top and bottom.', '#f5f5f7');
    $items[] = $i('card-marmo-nero', 'card_theme', 'marmo', 'epico', 'Marmo Nero', 'Black Marble', 'Marmo nero con vene d\'oro.', 'Black marble with golden veins.', '#0c0c0d,#d6a84f');
    $items[] = $i('card-circuito', 'card_theme', 'circuito', 'epico', 'Circuito', 'Circuit', 'Piste di circuito con impulsi che corrono.', 'Circuit traces with running pulses.', '#08100d,#30d158');
    $items[] = $i('card-bordo-iridescente', 'card_theme', 'iride', 'epico', 'Bordo Iridescente', 'Iridescent Edge', 'Un bordo che cambia colore girando piano.', 'An edge that slowly shifts colour.', null);
    $items[] = $i('card-velluto', 'card_theme', 'velluto', 'epico', 'Velluto', 'Velvet', 'Velluto scuro con un lucido morbido.', 'Dark velvet with a soft sheen.', '#2a0f1c');
    $items[] = $i('card-filigrana', 'card_theme', 'filigrana', 'leggendario', 'Filigrana', 'Filigree', 'Angoli d\'argento cesellato.', 'Chiselled silver corners.', '#c9ccd6');

    // Effetti chat
    foreach ([
        // 'bianco' e' diventato Arancio (sarebbe stato uguale alla tua bolla bianca): lo slug resta.
        ['bianco', 'Arancio', 'Orange', '#ff9f0a'], ['rosso', 'Rosso', 'Red', '#ff453a'], ['verde', 'Verde', 'Green', '#30d158'],
        ['ambra', 'Ambra', 'Amber', '#ffd98a'], ['ciano', 'Ciano', 'Cyan', '#38bdf8'], ['rosa', 'Rosa', 'Pink', '#ff6fa8'],
        // 6 dicembre: gli altri colori (chiari abbastanza da tenere leggibile il testo scuro della bolla)
        ['viola', 'Viola', 'Purple', '#bf5af2'], ['blu', 'Blu', 'Blue', '#0a84ff'], ['giallo', 'Giallo', 'Yellow', '#ffd60a'],
        ['lime', 'Lime', 'Lime', '#a3e635'], ['turchese', 'Turchese', 'Teal', '#2dd4bf'], ['grigio', 'Grigio', 'Grey', '#a1a1aa'],
    ] as [$slug, $it, $en, $color]) {
        $items[] = $i('chat-accento-' . $slug, 'chat_flair', 'accento', 'comune', 'Tinta ' . $it, $en . ' Tint',
            'Tutta la bolla dei tuoi messaggi nel tuo colore, anche per chi li legge.', 'Your whole message bubble in your colour, for everyone who reads it.', $color);
    }
    $items[] = $i('chat-scintilla', 'chat_flair', 'scintilla', 'raro', 'Scintilla', 'Spark', 'Fondo ambra scuro con polvere d\'oro; una scintilla brilla nell\'angolo.', 'Dark amber with gold dust; a spark twinkles in the corner.', '#ffd98a');
    $items[] = $i('chat-stella', 'chat_flair', 'stella', 'raro', 'Stella', 'Star', 'Un cielo di notte nella bolla: una stella respira e ogni tanto ne cade una.', 'A night sky in your bubble: one star breathes, now and then one falls.', '#f5f5f7');
    $items[] = $i('chat-cuore-pixel', 'chat_flair', 'cuorepixel', 'raro', 'Cuore Pixel', 'Pixel Heart', 'Una bolla a 8 bit con gli angoli a scalini e un cuore che batte.', 'An 8-bit bubble with stepped corners and a beating heart.', '#ff453a');
    $items[] = $i('chat-fulmine', 'chat_flair', 'fulmine', 'raro', 'Temporale', 'Thunderstorm', 'Un temporale nella bolla: pioggia di traverso e, ogni tanto, un lampo.', 'A storm in your bubble: slanted rain and, now and then, a flash.', '#ffd60a');
    $items[] = $i('chat-firma', 'chat_flair', 'firma', 'epico', 'Firma', 'Signature', 'Carta da lettere con le righe e una firma a mano sotto i tuoi messaggi.', 'Letter paper with ruled lines and a handwritten flourish under your messages.', '#f5f5f7');
    $items[] = $i('chat-onda', 'chat_flair', 'onda', 'epico', 'Onda', 'Wave', 'La marea dentro la bolla: due onde che vanno in versi opposti.', 'The tide inside your bubble: two waves moving in opposite directions.', '#38bdf8');
    $items[] = $i('chat-cometa', 'chat_flair', 'cometa', 'epico', 'Scia di Cometa', 'Comet Trail', 'Un cielo nero e una cometa che attraversa la bolla.', 'A black sky and a comet crossing your bubble.', '#ffffff');

    // Ingressi
    $items[] = $i('ingresso-dissolvenza', 'entrance', 'dissolvenza', 'raro', 'Dissolvenza', 'Fade In', 'Il buio copre la pagina, una luce calda si apre dalla tua foto e accende il pulviscolo; il profilo si mette a fuoco.', 'Darkness covers the page, a warm light opens from your photo and lights up the dust; your profile comes into focus.');
    $items[] = $i('ingresso-sipario', 'entrance', 'sipario', 'raro', 'Sipario', 'Curtain', 'Un sipario di velluto con la mantovana e le nappe d\'oro si apre alla greca: la scena è buia, la luce è sul tuo profilo.', 'A velvet curtain with gold tassels opens to the sides: the stage is dark and the spotlight is on your profile.');
    $items[] = $i('ingresso-petali', 'entrance', 'petali', 'epico', 'Esplosione di Petali', 'Petal Burst', 'La tua foto sboccia: una raffica di petali esce a vortice, gira nell\'aria e cade piano, con un po\' di polline d\'oro.', 'Your photo blooms: a whirl of petals bursts out, tumbles through the air and drifts down, with a little golden pollen.', '#ffb3c4');
    $items[] = $i('ingresso-fulmine', 'entrance', 'fulmine', 'epico', 'Fulmine', 'Lightning Strike', 'Il temporale: il fulmine scende a scatti dalle nuvole, colpisce la tua foto e il profilo appare nel lampo.', 'The storm: lightning steps down from the clouds, strikes your photo and your profile appears in the flash.', '#dff3ff,#7cc4ff');

    // Badge (si appoggiano a custom_badges)
    $items[] = $i('badge-cliente', 'badge', 'badge', 'comune', 'Cliente dello Shop', 'Shop Regular', 'Il badge di chi ha fatto spesa allo Shop Godos.', 'The badge of a Godos Shop customer.', '#f5f5f7', 'permanente', null,
        ['badge' => ['slug' => 'shopgodos-cliente', 'image_url' => 'shopgodos/badge-cliente.svg', 'color' => '#f5f5f7', 'glow' => 0, 'animation' => 'none']]);
    $items[] = $i('badge-mecenate', 'badge', 'badge', 'leggendario', 'Mecenate', 'Patron', 'Per chi sostiene l\'economia dei Godos da solo.', 'For those who hold up the Godos economy on their own.', '#ffd98a', 'permanente', null,
        ['badge' => ['slug' => 'shopgodos-mecenate', 'image_url' => 'shopgodos/badge-mecenate.svg', 'color' => '#ffd98a', 'glow' => 1, 'animation' => 'none']]);

    // Altri badge da comprare (catalogo versione 2, 5 dicembre 2026). Comuni e Rari sempre, Epici e
    // Leggendari in vetrina. Emblemi in img/shopgodos/ (strumenti/bottega/emblemi.js).
    foreach ([
        ['primo-pull', 'comune', 'Primo Pull', 'First Pull', 'Per chi si ricorda ancora la prima cassa aperta.', 'For those who still remember their first crate.', '#bf8045'],
        ['chiacchierone', 'comune', 'Chiacchierone', 'Chatterbox', 'Per chi in chat globale non sta mai zitto.', 'For those who never stop talking in global chat.', '#f5f5f7'],
        ['nottambulo', 'comune', 'Nottambulo', 'Night Owl', 'Online quando tutti gli altri dormono.', 'Online while everyone else is asleep.', '#f5e6b8'],
        ['fortuna', 'comune', 'Fortuna del Principiante', 'Beginner\'s Luck', 'Il ferro di cavallo di chi è appena arrivato e già pulla bene.', 'The horseshoe of the newcomer who already pulls well.', '#c9ccd4'],
        ['quadrifoglio', 'raro', 'Quadrifoglio', 'Four-Leaf Clover', 'Quattro foglie, zero 50/50 persi. Più o meno.', 'Four leaves, no lost 50/50s. More or less.', '#3cbf6e'],
        ['dado', 'raro', 'Dado Truccato', 'Loaded Die', 'Esce sempre il sei. Nessuno sa come.', 'It always lands on six. Nobody knows how.', '#c4161c'],
        ['serie', 'raro', 'Serie di Fuoco', 'Hot Streak', 'Per chi passa sul sito tutti i giorni.', 'For those who show up every single day.', '#ff6a2f'],
        ['clessidra', 'epico', 'Clessidra del Pity', 'Pity Hourglass', 'La sabbia che scende fino alla pull garantita.', 'The sand running down to the guaranteed pull.', '#f2b84b'],
        ['cometa', 'epico', 'Cometa', 'Comet', 'Passa una volta ogni tanto, e la notano tutti.', 'Comes by once in a while, and everyone notices.', '#2fbfee'],
        ['fenice', 'leggendario', 'Piuma di Fenice', 'Phoenix Feather', 'Rinasce dopo ogni multi andata male.', 'Rises again after every bad multi.', '#e3412b'],
    ] as [$slug, $rarity, $it, $en, $dIt, $dEn, $color]) {
        $items[] = $i('badge-' . $slug, 'badge', 'badge', $rarity, $it, $en, $dIt, $dEn, $color, null, null,
            ['badge' => ['slug' => 'shopgodos-' . $slug, 'image_url' => 'shopgodos/badge-' . $slug . '.svg', 'color' => $color, 'glow' => $rarity === 'leggendario' ? 1 : 0, 'animation' => 'none']]);
    }

    return $items;
}

/** Tutti i pezzi, nell'ordine in cui il catalogo li mostra (position = indice). */
function cosm_seed_all_items(): array
{
    $items = [];
    foreach (cosm_seed_sets() as $set) {
        foreach ($set['pieces'] as $piece) {
            $items[] = $piece + ['set' => $set['slug']];
        }
    }
    foreach (cosm_seed_singles() as $item) {
        $items[] = $item + ['set' => null];
    }
    foreach ($items as $k => &$item) {
        $item['position'] = ($k + 1) * 10;
    }
    unset($item);
    return $items;
}

/** Il badge che si ottiene completando un Set. */
function cosm_seed_set_badge(array $set): array
{
    return [
        'slug' => 'shopgodos-set-' . $set['slug'],
        'name' => 'Set ' . $set['name_it'],
        'name_en' => $set['name_en'] . ' Set',
        'descrizione' => 'Ha completato il Set ' . $set['name_it'] . ' dello Shop Godos.',
        'descrizione_en' => 'Completed the ' . $set['name_en'] . ' Set in the Godos Shop.',
        'image_url' => 'shopgodos/set-' . $set['slug'] . '.svg',
        'color' => $set['badge_color'],
        'glow' => $set['rarity'] === 'mitico' ? 1 : 0,
        'animation' => 'none',
        'badge_type' => 'custom',
    ];
}

/**
 * GODO! — le sleeve (il retro delle carte al tavolo), migrations/2026_12_17_cosmetics_sleeves.sql.
 * Comuni e Rare sempre in vendita, Epiche e Leggendarie in vetrina (le Leggendarie vanno coi Set
 * di punta: Eclissi, Prisma, Oro Imperiale, Sakura Notturna, Cyber 2099, Abisso Cosmico), due
 * Mitiche che reagiscono al tavolo e otto esclusive che si guadagnano giocando (regole godo_* in
 * rewards.php). Chi non ne mette nessuna ha il retro classico GODO!. Fuori da cosm_seed_all_items:
 * la migrazione di B1 ha l'ENUM senza card_sleeve.
 */
function cosm_seed_sleeves(): array
{
    $i = 'cosm_seed_item';
    $x = static fn(string $rule): array => ['unlock_rule' => $rule];
    // Le Tinte: un colore pieno, bordo bianco e il sigillo GODO!, negli stessi 12 colori delle tinte dei
    // messaggi (chat-accento-*). Nello shop sono un pezzo solo col colore da scegliere: il principale e'
    // Rosso, gli altri sono sue varianti; ogni colore si compra (e si possiede) per conto suo.
    $tinte = [];
    foreach ([
        ['rosso', 'Rosso', 'Red', '#ff453a'], ['arancio', 'Arancio', 'Orange', '#ff9f0a'], ['ambra', 'Ambra', 'Amber', '#ffd98a'],
        ['giallo', 'Giallo', 'Yellow', '#ffd60a'], ['lime', 'Lime', 'Lime', '#a3e635'], ['verde', 'Verde', 'Green', '#30d158'],
        ['turchese', 'Turchese', 'Teal', '#2dd4bf'], ['ciano', 'Ciano', 'Cyan', '#38bdf8'], ['blu', 'Blu', 'Blue', '#0a84ff'],
        ['viola', 'Viola', 'Purple', '#bf5af2'], ['rosa', 'Rosa', 'Pink', '#ff6fa8'], ['grigio', 'Grigio', 'Grey', '#a1a1aa'],
    ] as [$slug, $it, $en, $color]) {
        $tinte[] = $i('sleeve-tinta-' . $slug, 'card_sleeve', 'tinta', 'comune', 'Tinta ' . $it, $en . ' Tint',
            'Il retro delle tue carte in tinta unita, bordo bianco e il sigillo GODO! al centro.', 'Your card backs in a solid colour, white edge and the GODO! seal in the middle.',
            $color, null, null, $slug === 'rosso' ? [] : ['variant_of' => 'sleeve-tinta-rosso']);
    }
    return [
        ...$tinte,
        $i('sleeve-righe-rosse', 'card_sleeve', 'righe', 'comune', 'Righe Rosse', 'Red Stripes',
            'Nero carbone con righe rosse in diagonale.', 'Charcoal black with diagonal red stripes.', '#15161a,#2a2d35,#e52521'),
        $i('sleeve-pois-verdi', 'card_sleeve', 'pois', 'comune', 'Pois Verdi', 'Green Dots',
            'Verde tavolo da gioco e pois bianchi.', 'Card-table green with white dots.', '#229a48,#0f5a2a,#ffffff'),
        $i('sleeve-griglia', 'card_sleeve', 'griglia', 'raro', 'Griglia Notturna', 'Night Grid',
            'Blu notte con una griglia sottile e il doppio bordo.', 'Night blue with a thin grid and a double edge.', '#1e64d8,#0b2f6b,#9cc3ff'),
        $i('sleeve-onde', 'card_sleeve', 'onde', 'raro', 'Onde Lente', 'Slow Waves',
            'Onde turchesi e un riflesso che passa piano.', 'Teal waves and a slow passing sheen.', '#0e7490,#083344,#a5f3fc'),
        $i('sleeve-stellato', 'card_sleeve', 'stellato', 'raro', 'Cielo Stellato', 'Starry Sky',
            'Un cielo d\'inverno pieno di stelle che brillano a turno.', 'A winter sky full of stars twinkling in turn.', '#0b1026,#1b1f4a,#fff4c2'),
        $i('sleeve-carbonio', 'card_sleeve', 'carbonio', 'epico', 'Carbonio', 'Carbon',
            'Trama di fibra di carbonio, doppio bordo d\'acciaio e un riflesso freddo.', 'Carbon fibre weave, a double steel edge and a cold sheen.', '#1c1d21,#0b0b0d,#3a3c44'),
        $i('sleeve-filigrana', 'card_sleeve', 'filigrana', 'epico', 'Filigrana d\'Oro', 'Gold Filigree',
            'Bruno antico con volute d\'oro e il bordo inciso.', 'Antique brown with gold scrollwork and an engraved edge.', '#2a1d0a,#120c04,#e5b443'),
        $i('sleeve-neon', 'card_sleeve', 'neon', 'epico', 'Neon Rosa', 'Pink Neon',
            'Nero assoluto e un tubo al neon che respira lungo il bordo.', 'Pitch black and a neon tube breathing along the edge.', '#07070a,#ff2d95'),
        $i('sleeve-eclissi', 'card_sleeve', 'eclissi', 'leggendario', 'Eclissi Totale', 'Total Eclipse',
            'La Luna davanti al Sole: la corona gira piano attorno al sigillo, sul bordo brilla il «diamante» e in basso passano le fasi. Fa parte del Set Eclissi.', 'The Moon in front of the Sun: the corona slowly turns around the seal, the «diamond ring» shines on its edge and the phases pass below. Part of the Eclipse Set.', '#0b0b0c,#ffd98a,#fff6e0', null, null, ['set' => 'eclissi']),
        $i('sleeve-prisma', 'card_sleeve', 'prisma', 'leggendario', 'Prisma Olografico', 'Holographic Prism',
            'Carta perla a facce di cristallo che cambiano colore, con gli spigoli di luce e qualche scintilla. Fa parte del Set Prisma.', 'Pearl card with crystal facets that shift colour, light along the edges and a few sparkles. Part of the Prism Set.', '#f4f1ea,#dfe8ff,#ffe1f1', null, null, ['set' => 'prisma']),
        $i('sleeve-lacca', 'card_sleeve', 'lacca', 'leggendario', 'Lacca Imperiale', 'Imperial Lacquer',
            'Lacca rossa lucida, volute d\'oro negli angoli e un medaglione di perline attorno al sigillo. Fa parte del Set Oro Imperiale.', 'Glossy red lacquer, gold scrollwork in the corners and a beaded medallion around the seal. Part of the Imperial Gold Set.', '#4a0f14,#1a0507,#d6a84f', null, null, ['set' => 'oro-imperiale']),
        $i('sleeve-hanami', 'card_sleeve', 'hanami', 'leggendario', 'Notte di Hanami', 'Hanami Night',
            'La luna, un ramo di ciliegio in fiore e i petali che cadono piano sul retro. Fa parte del Set Sakura Notturna.', 'The moon, a cherry branch in bloom and petals slowly falling down the back. Part of the Night Sakura Set.', '#0e0f13,#26141d,#ffb3c4', null, null, ['set' => 'sakura-notturna']),
        $i('sleeve-hud', 'card_sleeve', 'hud', 'leggendario', 'HUD 2099', 'HUD 2099',
            'Mirino con gli anelli che girano in versi opposti, dati negli angoli, la linea di scansione e un glitch ogni tanto. Fa parte del Set Cyber Glitch 2099.', 'A crosshair with rings turning in opposite directions, data in the corners, the scan line and a glitch now and then. Part of the Cyber Glitch 2099 Set.', '#070807,#c8ff2e,#ff2d55', null, null, ['set' => 'cyber-2099']),
        $i('sleeve-abisso', 'card_sleeve', 'abisso', 'leggendario', 'Abisso Profondo', 'Deep Abyss',
            'Il fondo del mare: raggi di luce dall\'alto, le alghe, il plancton che si accende e le bolle che salgono. Fa parte del Set Abisso Cosmico.', 'The sea floor: light rays from above, kelp, glowing plankton and rising bubbles. Part of the Cosmic Abyss Set.', '#020608,#06303a,#3fe0c5', null, null, ['set' => 'abisso-cosmico']),
        $i('sleeve-cremisi', 'card_sleeve', 'cremisi', 'leggendario', 'Ferro Cremisi', 'Crimson Iron',
            'Ferro bruciato con le crepe di lava che pulsano dal sigillo e le braci che salgono. Fa parte del Set Caos Cremisi.', 'Scorched iron with lava cracks pulsing out of the seal and rising embers. Part of the Crimson Chaos Set.', '#0a0607,#e3122f,#ff7a2f', null, null, ['set' => 'caos-cremisi']),
        $i('sleeve-gelo', 'card_sleeve', 'gelo', 'epico', 'Brina Perenne', 'Everfrost',
            'Vetro di ghiaccio, la brina che cresce dagli angoli, cristalli di neve e la neve che cade. Fa parte del Set Gelo Artico.', 'Ice glass, frost growing from the corners, snow crystals and falling snow. Part of the Arctic Frost Set.', '#eafcff,#8fdcff,#06202b', null, null, ['set' => 'gelo-artico']),
        $i('sleeve-tesoro', 'card_sleeve', 'tesoro', 'epico', 'Banco dei Godos', 'Godos Bank',
            'Panno verde da tavolo da gioco, la ghiera zigrinata di una moneta, pile di Godos e una moneta che gira. Fa parte del Set Tesoro del Godo.', 'Green gaming-table felt, a coin\'s milled bezel, stacks of Godos and a spinning coin. Part of the Godo Treasure Set.', '#f2c14e,#2f8f5b,#0a0a0b', null, null, ['set' => 'tesoro-godo']),
        $i('sleeve-aura', 'card_sleeve', 'aura', 'mitico', 'Aura dell\'Ultima Carta', 'Last Card Aura',
            'Perla iridescente. Quando ti resta una carta sola l\'aura diventa oro e gira attorno al ventaglio.', 'Iridescent pearl. When you are down to one card the aura turns gold and circles your fan.', '#f4f1ea,#e7e2ff,#ffe9d6'),
        $i('sleeve-fornace', 'card_sleeve', 'fornace', 'mitico', 'Fornace', 'Furnace',
            'Braci sotto la superficie: più il cumulo di carte pesca cresce, più il retro si accende.', 'Embers under the surface: the bigger the draw stack grows, the hotter the back glows.', '#1a0805,#3a1206,#ff6a1a'),
        $i('sleeve-primo-godo', 'card_sleeve', 'impresa', 'epico', 'Primo GODO!', 'First GODO!',
            'Si ottiene vincendo la prima partita a GODO! contro altre persone.', 'Earned by winning your first GODO! game against other people.', '#101013,#050506,#e5b443', 'esclusivo', 0, $x('godo_primo')),
        $i('sleeve-senza-pieta', 'card_sleeve', 'impresa', 'leggendario', 'Senza Pietà', 'No Mercy Shown',
            'Si ottiene vincendo 10 partite in modalità Spietata.', 'Earned by winning 10 games in Ruthless mode.', '#1a0507,#050506,#ff453a', 'esclusivo', 0, $x('godo_spietato')),
        $i('sleeve-re-catena', 'card_sleeve', 'impresa', 'leggendario', 'Re della Catena', 'King of the Chain',
            'Si ottiene portando un cumulo di carte pesca a +12 o più.', 'Earned by pushing a draw stack to +12 or more.', '#1a0d05,#050506,#ff7a2e', 'esclusivo', 0, $x('godo_catena')),
        $i('sleeve-limite', 'card_sleeve', 'impresa', 'leggendario', 'Sopravvissuto al Limite', 'Edge Survivor',
            'Si ottiene vincendo una Spietata dopo aver avuto 20 carte o più in mano.', 'Earned by winning a Ruthless game after holding 20 or more cards.', '#05161a,#050506,#3fe0c5', 'esclusivo', 0, $x('godo_limite')),
        $i('sleeve-otto', 'card_sleeve', 'impresa', 'leggendario', 'Signore degli Otto', 'Lord of Eight',
            'Si ottiene vincendo a un tavolo con almeno 6 persone.', 'Earned by winning at a table with at least 6 people.', '#0b1026,#050506,#9cc3ff', 'esclusivo', 0, $x('godo_otto')),
        $i('sleeve-intoccabile', 'card_sleeve', 'impresa', 'epico', 'Intoccabile', 'Untouchable',
            'Si ottiene vincendo senza pescare una carta per colpa degli altri.', 'Earned by winning without drawing a single card because of someone else.', '#101013,#050506,#f5f5f7', 'esclusivo', 0, $x('godo_intoccabile')),
        $i('sleeve-falco', 'card_sleeve', 'impresa', 'epico', 'Occhio di Falco', 'Hawk Eye',
            'Si ottiene beccando 5 giocatori che non hanno chiamato GODO!.', 'Earned by catching 5 players who did not call GODO!.', '#0f1a0b,#050506,#a3e635', 'esclusivo', 0, $x('godo_falco')),
        $i('sleeve-leggenda', 'card_sleeve', 'impresa', 'mitico', 'Leggenda del Tavolo', 'Table Legend',
            'Si ottiene con 100 vittorie, oppure 5 di fila contro altre persone.', 'Earned with 100 wins, or 5 in a row against other people.', '#f4f1ea,#d9d4ff,#e5b443', 'esclusivo', 0, $x('godo_leggenda')),
    ];
}
