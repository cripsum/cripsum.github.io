<?php
declare(strict_types=1);

/** Il messaggio di verifica: dove sta, e pubblicarlo. */

require_once __DIR__ . '/bootstrap.php';

botpanel_serve_post($mysqli, 'verify');
