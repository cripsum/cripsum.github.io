<?php
/**
 * Laboratorio dello Shop Godos (solo staff): includes/cosmetics/pages/lab.php.
 */
require_once '../config/session_init.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

checkBan($mysqli);
requireLogin();

$labLang = 'en';
require __DIR__ . '/../includes/cosmetics/pages/lab.php';
