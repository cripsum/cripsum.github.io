<?php

/** Tutte le sezioni del profilo. Si include sempre questo. */

foreach (['base', 'links', 'favorites', 'characters', 'badges', 'works', 'data', 'activity'] as $file) {
    require_once __DIR__ . '/' . $file . '.php';
}
unset($file);
