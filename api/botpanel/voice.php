<?php
declare(strict_types=1);

/** La dashboard delle stanze vocali in un canale di testo: dove sta, e pubblicarla. */

require_once __DIR__ . '/bootstrap.php';

botpanel_serve_post($mysqli, 'voice');
