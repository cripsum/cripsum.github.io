<?php

declare(strict_types=1);

/**
 * GET /api/admin/email_preview.php
 *   - senza ?key: restituisce l'elenco dei template email disponibili
 *   - ?key=<id>&format=html: restituisce l'HTML renderizzato pronto per un iframe
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../includes/email_template.php';

$catalog = cripsum_email_preview_catalog();
$key = trim((string)($_GET['key'] ?? ''));

if ($key === '') {
    $items = [];
    foreach ($catalog as $k => $entry) {
        $items[] = [
            'key' => $k,
            'label' => $entry['label'],
            'category' => $entry['opts']['category'] ?? 'account',
        ];
    }
    admin_ok(['templates' => $items]);
}

if (!isset($catalog[$key])) {
    admin_fail('Template email non trovato.', 404);
}

$rendered = cripsum_render_email($catalog[$key]['opts']);

if (($_GET['format'] ?? '') === 'html') {
    header('Content-Type: text/html; charset=utf-8');
    echo $rendered['html'];
    exit();
}

admin_ok([
    'key' => $key,
    'label' => $catalog[$key]['label'],
    'html' => $rendered['html'],
    'text' => $rendered['text'],
]);
