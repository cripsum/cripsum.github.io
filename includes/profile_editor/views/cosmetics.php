<?php
/**
 * Area «Cosmetici» (R9): gli effetti gratuiti (views/effects.php) e lo Shop
 * Godos insieme, una griglia sola per posto; i tipi che esistono solo nello
 * Shop e i badge accanto al nome (views/cosmetics-shop.php); cursore e
 * inclinazione; i look salvati e i Set completi.
 *
 * Le scelte dello Shop e dei badge stanno nei tre campi nascosti qui sotto (il
 * tema su tutte le card e' un interruttore vero, cosm_card_all): viaggiano con la bozza (l'anteprima le disegna, profile.php →
 * cosm_draft_render) e si salvano con «Salva» (api/update_profile.php →
 * cosm_editor_apply). La regia e' assets/cosmetics/editor-cosm.js.
 * $cosmEditor / $cosmInitial / $cosmShop: page.php.
 */
?>
<?php if ($cosmInitial !== null): ?>
<input type="hidden" name="cosm_slots" id="peCosmSlots" value="<?php echo pe_h(json_encode((object)$cosmInitial['slots'])); ?>">
<input type="hidden" name="cosm_name_badges" id="peCosmNames" value="<?php echo pe_h(json_encode(array_values($cosmInitial['names']))); ?>">
<input type="hidden" name="cosm_site_badges" id="peCosmSite" value="<?php echo pe_h(json_encode(array_values($cosmInitial['site']))); ?>">
<input type="hidden" name="editor_lang" value="<?php echo pe_h($editorLang); ?>">
<?php endif; ?>

<?php if ($cosmShop): ?>
<?php pe_group('grp-cosm-worn', $tt('Addosso', 'Wearing'), $tt('Quello che hai scelto, posto per posto. Un clic porta al suo gruppo.', 'What you picked, slot by slot. Click one to jump to it.'), [
    'keywords' => 'addosso cosmetici shop godos guardaroba',
    'action' => '<a class="pe-btn pe-btn-secondary pe-btn-sm" href="' . pe_h(cripsum_main_url($editorLang . '/shop')) . '" target="_blank" rel="noopener"><i class="fa-solid fa-store" aria-hidden="true"></i><span>' . pe_h($tt('Shop Godos', 'Godos Shop')) . '</span></a>',
]); ?>
<div class="pe-cosm-worn" id="peCosmWorn"></div>
<?php pe_group_end(); ?>
<?php endif; ?>

<?php include __DIR__ . '/effects.php'; ?>

<?php if ($cosmShop): ?>
<?php pe_group('grp-cosm-looks', $tt('Look salvati', 'Saved looks'), $tt('«Indossa» rimette un look nell\'anteprima: si salva con «Salva».', '«Wear» puts a look back in the preview: it is saved with «Save».'), ['keywords' => 'look salvati preset set completi']); ?>
<div id="peCosmLooks"></div>
<?php pe_group_end(); ?>
<?php endif; ?>
