<?php

/**
 * GODO! — l'inizio comune delle pagine (lobby e tavolo). Si include in cima
 * al modello, fuori da ogni funzione: config/database.php deve lasciare
 * $mysqli globale.
 *
 * Prima: $godoLang ('it' o 'en'). Dopo: $gLang, $gEn, $gUserId, $gReady,
 * $gOpen, $gUrls, $h(), $gT().
 *
 * head-import.php e la navbar sovrascrivono $t e $lang: qui si usa $g.
 */

require_once __DIR__ . '/../../../config/session_init.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../functions.php';
require_once __DIR__ . '/../../theme.php';
require_once __DIR__ . '/../store.php';
require_once __DIR__ . '/../texts.php';

$gLang = ($godoLang ?? 'it') === 'en' ? 'en' : 'it';
$gEn = $gLang === 'en';
$_SERVER['HTTP_X_CRIPSUM_LANG'] = $gLang;

checkBan($mysqli);

if (!isLoggedIn()) {
    $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
    $_SESSION['login_message'] = $gEn ? 'You need to be logged in to play' : 'Per giocare devi essere loggato';
    header('Location: /' . $gLang . '/accedi');
    exit();
}

$gUserId = (int)$_SESSION['user_id'];
$gReady = godo_db_ready($mysqli);
$gOpen = $gReady && godo_open_for($mysqli);
$gUrls = godo_urls($gLang);
$h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$gT = static fn(string $it, string $en) => $gEn ? $en : $it;
