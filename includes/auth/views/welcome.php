<?php
/** «Sei dentro»: dopo la verifica dell'email o la registrazione con Google. Dati in $d (authf_card). */
if (!defined('CRIPSUM_AUTH_FLOW')) {
    http_response_code(404);
    exit;
}
?>
<?php
$links = [
    ['fa-house', authf_url('home'), 'go_home'],
    ['fa-pen', authf_url('edit-profile'), 'go_profile'],
    ['fa-gear', authf_url('impostazioni'), 'go_settings'],
];
$back = (string)($d['back'] ?? '');
if ($back !== '' && $back !== 'home') {
    array_unshift($links, ['fa-arrow-left', authf_redirect_url($back), 'go_back']);
}
?>
<?= authf_heading(authf_t('welcome_h', (string)$d['username']), authf_h(authf_t((string)($d['text'] ?? 'welcome_verified'))), 'fa-solid fa-check', 'ok') ?>
<ul class="af-go">
    <?php foreach ($links as [$icon, $href, $key]): ?>
        <li><a href="<?= authf_h($href) ?>">
            <i class="fa-solid <?= $icon ?>" aria-hidden="true"></i>
            <span><?= authf_h(authf_t($key)) ?><small><?= authf_h(authf_t($key . '_s')) ?></small></span>
            <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
        </a></li>
    <?php endforeach; ?>
</ul>
