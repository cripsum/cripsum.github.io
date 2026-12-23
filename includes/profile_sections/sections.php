<?php

/** Tutte le sezioni del profilo. Si include sempre questo. */

foreach (['base', 'links', 'favorites', 'characters', 'badges', 'works', 'data', 'activity', 'layout'] as $file) {
    require_once __DIR__ . '/' . $file . '.php';
}
unset($file);
