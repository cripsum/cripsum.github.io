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
$key = trim((string)($_GET['key'] ?? $_GET['template'] ?? ''));
$site = defined('SITE_NAME') ? (string)SITE_NAME : 'Cripsum™';

if ($key === '') {
    $items = [];
    foreach ($catalog as $k => $entry) {
        $title = (string)($entry['opts']['primary']['title'] ?? $entry['label']);
        $subject = (string)($entry['subject'] ?? (str_contains($title, $site) ? $title : "{$title} - {$site}"));
        $items[] = [
            'key' => $k,
            'label' => $entry['label'],
            'subject' => $subject,
            'category' => $entry['opts']['category'] ?? 'account',
        ];
    }
    admin_ok(['templates' => $items]);
}

if (!isset($catalog[$key])) {
    admin_fail('Template email non trovato.', 404);
}

$rendered = cripsum_render_email($catalog[$key]['opts']);
$title = (string)($catalog[$key]['opts']['primary']['title'] ?? $catalog[$key]['label']);
$subject = (string)($catalog[$key]['subject'] ?? (str_contains($title, $site) ? $title : "{$title} - {$site}"));

if (($_GET['format'] ?? '') === 'html') {
    header('Content-Type: text/html; charset=utf-8');
    echo $rendered['html'];
    exit();
}

admin_ok([
    'key' => $key,
    'label' => $catalog[$key]['label'],
    'subject' => $subject,
    'html' => $rendered['html'],
    'text' => $rendered['text'],
]);
