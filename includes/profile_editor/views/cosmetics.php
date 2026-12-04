<?php
/**
 * Area «Cosmetici» (Shop Godos, fase B4): il guardaroba dello shop
 * (assets/cosmetics/wardrobe.js, montato da editor-cosm.js) con l'anteprima
 * del profilo accanto che si ricarica a ogni scelta. Non passa da «Pubblica»:
 * equipaggiare vale subito (piano D7). C'e' solo se page.php ha $cosmEditor.
 */
?>
<div class="pe-cosm" id="peCosm">
    <div class="pe-cosm-intro">
        <a class="pe-btn pe-btn-secondary" href="<?php echo pe_h(cripsum_main_url($editorLang . '/shop')); ?>" target="_blank" rel="noopener">
            <i class="fa-solid fa-store" aria-hidden="true"></i><span><?php echo pe_h($tt('Apri lo Shop Godos', 'Open the Godos Shop')); ?></span>
        </a>
        <button type="button" class="pe-btn pe-btn-ghost" id="peCosmReplay"<?php echo empty(cosm_editor_worn($cosmEditor)['entrance']) ? ' hidden' : ''; ?>>
            <i class="fa-solid fa-play" aria-hidden="true"></i><span><?php echo pe_h($tt('Riproduci ingresso', 'Play entrance')); ?></span>
        </button>
        <span class="pe-cosm-saved" id="peCosmSaved" role="status" aria-live="polite"></span>
    </div>
    <div id="peCosmWardrobe"><p class="pe-note"><?php echo pe_h($tt('Carico il guardaroba…', 'Loading your wardrobe…')); ?></p></div>
</div>
