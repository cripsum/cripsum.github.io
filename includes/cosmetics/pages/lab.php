<?php
/**
 * Shop Godos — Laboratorio: tutti i cosmetici del catalogo vero, a tutte le
 * misure, con effetti profilo, entrate, sblocco e contatore dei fotogrammi.
 * Solo staff. Si include da it|en/shop-lab.php con $labLang, $mysqli aperta
 * e login gia' controllato.
 */

require_once __DIR__ . '/../loadout.php';
require_once __DIR__ . '/../render.php';
require_once __DIR__ . '/../../theme.php';

$en = ($labLang ?? 'it') === 'en';
$t = static fn(string $it, string $enText): string => $en ? $enText : $it;
$uid = (int)($_SESSION['user_id'] ?? 0);

$me = cosm_ready($mysqli) ? cosm_row($mysqli, 'SELECT id, username, ruolo FROM utenti WHERE id = ? LIMIT 1', 'i', [$uid]) : null;
if (!$me || !cosm_is_staff((string)$me['ruolo'])) {
    header('Location: /' . ($en ? 'en' : 'it') . '/shop');
    exit;
}
if (function_exists('cripsum_release_session')) {
    cripsum_release_session();
}

$items = cosm_items($mysqli);
$sets = cosm_sets($mysqli);
$bySlot = [];
foreach ($items as $item) {
    $bySlot[$item['slot']][] = $item;
}
$avatar = '/includes/get_pfp.php?id=' . $uid . '&size=256';
$avatarSmall = '/includes/get_pfp.php?id=' . $uid . '&size=96';
$userName = (string)$me['username'];
$rarityName = [
    'comune' => $t('Comune', 'Common'), 'raro' => $t('Raro', 'Rare'), 'epico' => $t('Epico', 'Epic'),
    'leggendario' => $t('Leggendario', 'Legendary'), 'mitico' => $t('Mitico', 'Mythic'),
];
$name = static fn(array $row): string => $en && trim((string)($row['name_en'] ?? '')) !== '' ? (string)$row['name_en'] : (string)$row['name_it'];
$caption = static function (array $item) use ($rarityName, $name): string {
    return '<figcaption><b>' . cosm_h($name($item)) . '</b><span class="lab-r" data-r="' . cosm_h($item['rarity']) . '">' . cosm_h($rarityName[$item['rarity']] ?? '') . '</span>'
        . '<small>' . cosm_h($item['slug']) . ' · ' . cosm_h($item['template']) . ' · ' . cosm_h($item['pool']) . '</small></figcaption>';
};
$sections = [
    'cornici' => $t('Cornici', 'Frames'), 'nomi' => $t('Stili nome', 'Name styles'), 'titoli' => $t('Titoli', 'Titles'),
    'card' => $t('Temi card', 'Card themes'), 'sleeve' => $t('Sleeve GODO!', 'GODO! sleeves'), 'chat' => $t('Effetti chat', 'Chat effects'), 'effetti' => $t('Effetti profilo', 'Profile effects'),
    'entrate' => $t('Entrate', 'Entrances'), 'sblocco' => $t('Sblocco', 'Unlock'), 'set' => 'Set', 'badge' => 'Badge', 'prestazioni' => $t('Prestazioni', 'Performance'),
];
?>
<!DOCTYPE html>
<html lang="<?php echo $en ? 'en' : 'it'; ?>"<?php echo cripsum_theme_html_attr(); ?>>
<head>
    <?php include __DIR__ . '/../../head-import.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?php echo cosm_h($t('Laboratorio Shop Godos', 'Godos Shop lab')); ?> - Cripsum™</title>
    <?php cripsum_theme_head(); ?>
    <link rel="stylesheet" href="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/cosmetics.css')); ?>">
    <link rel="stylesheet" href="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/cosmetics-profile.css')); ?>">
    <link rel="stylesheet" href="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/sleeves.css')); ?>">
    <link rel="stylesheet" href="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/lab.css')); ?>">
</head>
<body class="cosm-lab" data-lang="<?php echo $en ? 'en' : 'it'; ?>" data-avatar="<?php echo cosm_h($avatar); ?>">
<header class="lab-head">
    <div>
        <h1><?php echo cosm_h($t('Laboratorio Shop Godos', 'Godos Shop lab')); ?></h1>
        <p><?php echo cosm_h($t(count($items) . ' pezzi, ' . count($sets) . ' Set, dal catalogo vero. Solo staff.', count($items) . ' items, ' . count($sets) . ' Sets, from the real catalogue. Staff only.')); ?></p>
    </div>
    <nav class="lab-nav">
        <?php foreach ($sections as $id => $label): ?><a href="#<?php echo $id; ?>"><?php echo cosm_h($label); ?></a><?php endforeach; ?>
    </nav>
</header>
<div class="lab-fps" id="labFps" aria-live="off">— fps</div>

<main class="lab-main">

<section id="cornici">
    <h2><?php echo cosm_h($sections['cornici']); ?> <small>L 120 · M 64 · S 36 · S 26</small></h2>
    <div class="lab-grid lab-frames">
        <?php foreach ($bySlot['frame'] ?? [] as $item): $p = cosm_piece_from_item($item); ?>
            <figure class="lab-cell">
                <div class="lab-sizes">
                    <?php echo cosm_html_avatar($avatar, 120, $p); ?>
                    <?php echo cosm_html_avatar($avatarSmall, 64, $p); ?>
                    <?php echo cosm_html_avatar($avatarSmall, 36, $p); ?>
                    <?php echo cosm_html_avatar($avatarSmall, 26, $p); ?>
                </div>
                <?php echo $caption($item); ?>
            </figure>
        <?php endforeach; ?>
    </div>
</section>

<section id="nomi">
    <h2><?php echo cosm_h($sections['nomi']); ?> <small><?php echo cosm_h($t('profilo · versione leggera in chat', 'profile · light version in chat')); ?></small></h2>
    <div class="lab-grid lab-names">
        <?php foreach ($bySlot['name_style'] ?? [] as $item): $p = cosm_piece_from_item($item); ?>
            <figure class="lab-cell">
                <div class="lab-name-big"><?php echo cosm_html_name($userName, $p); ?></div>
                <div class="lab-name-chat"><?php echo cosm_html_avatar($avatarSmall, 28, null); ?><?php echo cosm_html_name($userName, $p, true); ?><span>21:42</span></div>
                <?php echo $caption($item); ?>
            </figure>
        <?php endforeach; ?>
    </div>
</section>

<section id="titoli">
    <h2><?php echo cosm_h($sections['titoli']); ?></h2>
    <div class="lab-chips">
        <?php foreach ($bySlot['title'] ?? [] as $item): $p = cosm_piece_from_item($item); ?>
            <span class="lab-chip<?php echo $item['pool'] === 'esclusivo' ? ' is-locked' : ''; ?>" title="<?php echo cosm_h($item['slug'] . ' · ' . $item['pool']); ?>">
                <?php echo cosm_html_title($p, $en ? 'en' : 'it'); ?>
                <?php if ($item['pool'] === 'esclusivo'): ?><i class="fa-solid fa-lock" aria-hidden="true"></i><?php endif; ?>
            </span>
        <?php endforeach; ?>
    </div>
</section>

<section id="card">
    <h2><?php echo cosm_h($sections['card']); ?> <small><?php echo cosm_h($t('col fondo del tema; sul profilo resta il colore scelto', 'with the theme background; on the profile your colour stays')); ?></small></h2>
    <div class="lab-grid lab-cards">
        <?php foreach ($bySlot['card_theme'] ?? [] as $item): $p = cosm_piece_from_item($item); ?>
            <figure class="lab-cell">
                <div class="lab-card cosm-k"<?php echo cosm_html_card_attrs($p, true); ?>><?php echo cosm_html_card_layer($p, false); ?>
                    <?php echo cosm_html_avatar($avatarSmall, 64, null); ?><b><?php echo cosm_h($userName); ?></b><span>@<?php echo cosm_h($userName); ?></span>
                </div>
                <?php echo $caption($item); ?>
            </figure>
        <?php endforeach; ?>
    </div>
</section>

<section id="sleeve">
    <h2><?php echo cosm_h($sections['sleeve']); ?> <small><?php echo cosm_h($t('il retro delle carte: anteprima 110 · ventaglio del tavolo 34 e 24', 'the card back: preview 110 · table fan 34 and 24')); ?></small></h2>
    <div class="lab-grid lab-sleeves">
        <?php foreach ($bySlot['card_sleeve'] ?? [] as $item): $p = cosm_piece_from_item($item); ?>
            <figure class="lab-cell">
                <div class="lab-sleeve"><span class="cosm-sl-card" style="--slw:110px"><?php echo cosm_html_sleeve($p); ?></span>
                    <span class="cosm-sl-card" style="--slw:34px"><?php echo cosm_html_sleeve($p); ?></span>
                    <span class="cosm-sl-card" style="--slw:24px"><?php echo cosm_html_sleeve($p); ?></span></div>
                <?php echo $caption($item); ?>
            </figure>
        <?php endforeach; ?>
        <?php if (empty($bySlot['card_sleeve'])): ?><p><?php echo cosm_h($t('Nessuna sleeve: applica migrations/2026_12_17_cosmetics_sleeves.sql.', 'No sleeves: apply migrations/2026_12_17_cosmetics_sleeves.sql.')); ?></p><?php endif; ?>
    </div>
</section>

<section id="chat">
    <h2><?php echo cosm_h($sections['chat']); ?></h2>
    <div class="lab-grid lab-chat">
        <?php foreach ($bySlot['chat_flair'] ?? [] as $item): $p = cosm_piece_from_item($item); ?>
            <figure class="lab-cell">
                <div class="lab-msg"<?php echo cosm_html_flair_attrs($p); ?>>
                    <span class="cosm-fl-avatar"><?php echo cosm_html_avatar($avatarSmall, 36, null); ?></span>
                    <div><div class="lab-msg-who"><span class="cosm-fl-name"><?php echo cosm_h($userName); ?></span><span class="cosm-fl-time">21:42</span></div>
                    <div class="lab-msg-bub cosm-fl-bubble"><?php echo cosm_h($t('chi viene in torre stasera?', 'tower tonight, anyone?')); ?></div></div>
                </div>
                <?php echo $caption($item); ?>
            </figure>
        <?php endforeach; ?>
    </div>
</section>

<section id="effetti">
    <h2><?php echo cosm_h($sections['effetti']); ?> <small><?php echo cosm_h($t('passa sopra per animare · clic per lo schermo intero', 'hover to animate · click for full screen')); ?></small></h2>
    <div class="lab-grid lab-fx">
        <?php foreach ($bySlot['profile_fx'] ?? [] as $i => $item): ?>
            <figure class="lab-cell">
                <button type="button" class="lab-fx-stage" data-fx="<?php echo cosm_h($item['template']); ?>" data-seed="<?php echo $i * 7 + 3; ?>">
                    <canvas></canvas><span class="lab-fx-card"><?php echo cosm_html_avatar($avatarSmall, 44, null); ?></span>
                </button>
                <?php echo $caption($item); ?>
            </figure>
        <?php endforeach; ?>
    </div>
</section>

<section id="entrate">
    <h2><?php echo cosm_h($sections['entrate']); ?> <small><?php echo cosm_h($t('clic per rivederla', 'click to replay')); ?></small></h2>
    <div class="lab-grid lab-ent">
        <?php foreach ($bySlot['entrance'] ?? [] as $item): ?>
            <figure class="lab-cell">
                <button type="button" class="lab-ent-stage" data-ent="<?php echo cosm_h($item['template']); ?>">
                    <span class="lab-ent-card"><?php echo cosm_html_avatar($avatar, 76, null); ?><b><?php echo cosm_h($userName); ?></b><span>@<?php echo cosm_h($userName); ?></span><i></i><i></i></span>
                </button>
                <?php echo $caption($item); ?>
            </figure>
        <?php endforeach; ?>
    </div>
</section>

<section id="sblocco">
    <h2><?php echo cosm_h($sections['sblocco']); ?></h2>
    <div class="lab-row">
        <?php
        $firstFrame = [];
        foreach ($bySlot['frame'] ?? [] as $item) {
            $firstFrame[$item['rarity']] ??= $item;
        }
        foreach (['comune', 'raro', 'epico', 'leggendario', 'mitico'] as $r):
            $it = $firstFrame[$r] ?? null;
            if (!$it) continue;
        ?>
            <button type="button" class="lab-btn" data-reveal='<?php echo cosm_h(json_encode(['rarity' => $r, 'frame' => cosm_piece_from_item($it), 'name' => $name($it), 'label' => $rarityName[$r]], JSON_UNESCAPED_UNICODE)); ?>'><?php echo cosm_h($rarityName[$r] . ' · ' . $name($it)); ?></button>
        <?php endforeach; ?>
        <?php foreach (array_slice($sets, 0, 1) as $set): $pieces = array_map(static fn(int $id) => $items[$id] ?? null, $set['pieces']); $frameItem = array_values(array_filter($pieces, static fn($x) => $x && $x['slot'] === 'frame'))[0] ?? null; ?>
            <button type="button" class="lab-btn" data-reveal='<?php echo cosm_h(json_encode(['rarity' => $set['rarity'], 'frame' => $frameItem ? cosm_piece_from_item($frameItem) : null, 'name' => $name($set), 'label' => $t('Set completo', 'Set complete'), 'set' => count($set['pieces'])], JSON_UNESCAPED_UNICODE)); ?>'>Set · <?php echo cosm_h($name($set)); ?></button>
        <?php endforeach; ?>
        <label class="lab-sound"><input type="checkbox" id="labSound"> <?php echo cosm_h($t('Suono', 'Sound')); ?></label>
    </div>
</section>

<section id="set">
    <h2>Set</h2>
    <div class="lab-grid lab-sets">
        <?php foreach ($sets as $set):
            $pieces = [];
            foreach ($set['pieces'] as $id) {
                if (isset($items[$id])) {
                    $pieces[$items[$id]['slot']] = cosm_piece_from_item($items[$id]);
                }
            }
        ?>
            <figure class="lab-cell lab-set" data-cosm-set="<?php echo cosm_h($set['slug']); ?>">
                <div class="lab-card cosm-k"<?php echo cosm_html_card_attrs($pieces['card_theme'] ?? null, true); ?>><?php echo cosm_html_card_layer($pieces['card_theme'] ?? null, true); ?>
                    <?php echo cosm_html_avatar($avatar, 110, $pieces['frame'] ?? null); ?>
                    <span class="lab-set-name"><?php echo cosm_html_name($userName, $pieces['name_style'] ?? null); ?></span>
                    <span class="lab-set-title"><?php echo cosm_html_emblem($set['slug']); ?><?php echo cosm_html_title($pieces['title'] ?? null, $en ? 'en' : 'it'); ?></span>
                </div>
                <figcaption><b><?php echo cosm_h($name($set)); ?></b><span class="lab-r" data-r="<?php echo cosm_h($set['rarity']); ?>"><?php echo cosm_h($rarityName[$set['rarity']] ?? ''); ?></span>
                    <small><?php echo cosm_h($set['slug'] . ' · −' . $set['discount_pct'] . '% · ' . count($set['pieces']) . ' ' . $t('pezzi', 'pieces')); ?></small></figcaption>
            </figure>
        <?php endforeach; ?>
    </div>
</section>

<section id="badge">
    <h2>Badge</h2>
    <div class="lab-chips">
        <?php foreach ($sets as $set): ?>
            <span class="lab-badge"><img src="/img/shopgodos/set-<?php echo cosm_h($set['slug']); ?>.svg" alt=""><?php echo cosm_h($t('Set ', '') . $name($set) . $t('', ' Set')); ?></span>
        <?php endforeach; ?>
        <?php foreach ($bySlot['badge'] ?? [] as $item): ?>
            <span class="lab-badge"><?php echo $item['legacy_item_id'] ? '<i class="fa-solid fa-clock-rotate-left"></i>' : '<img src="/img/shopgodos/' . (str_contains($item['slug'], 'mecenate') ? 'badge-mecenate' : 'badge-cliente') . '.svg" alt="">'; ?><?php echo cosm_h($name($item)); ?></span>
        <?php endforeach; ?>
    </div>
</section>

<section id="prestazioni">
    <h2><?php echo cosm_h($sections['prestazioni']); ?></h2>
    <p class="lab-note"><?php echo cosm_h($t('Sessanta righe come in chat, cornici S: le animazioni fuori schermo si fermano da sole. Il contatore in alto a destra misura i fotogrammi di questa pagina.', 'Sixty chat-like rows with S frames: off-screen animations stop on their own. The counter top right measures this page\'s frames.')); ?></p>
    <button type="button" class="lab-btn" id="labStress"><?php echo cosm_h($t('Mostra 60 righe', 'Show 60 rows')); ?></button>
    <div class="lab-stress" id="labStressList" hidden data-frames='<?php echo cosm_h(json_encode(array_map(static fn(array $i) => cosm_piece_from_item($i), $bySlot['frame'] ?? []))); ?>' data-names='<?php echo cosm_h(json_encode(array_map(static fn(array $i) => cosm_piece_from_item($i), $bySlot['name_style'] ?? []))); ?>'></div>
</section>

</main>

<div class="lab-full" id="labFull" hidden><canvas></canvas><button type="button" class="lab-btn" id="labFullClose"><?php echo cosm_h($t('Chiudi', 'Close')); ?></button></div>

<script src="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/cosmetics.js')); ?>"></script>
<script src="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/fx.js')); ?>"></script>
<script src="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/entrance.js')); ?>"></script>
<script src="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/reveal.js')); ?>"></script>
<script src="<?php echo cosm_h(cripsum_asset('/assets/cosmetics/lab.js')); ?>"></script>
</body>
</html>
