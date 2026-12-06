<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../includes/admin/admin_shop_helpers.php';
require_once __DIR__ . '/../../includes/cosmetics/admin.php';

/**
 * Pannello admin › Shop Godos (piano § 11). Logica in includes/cosmetics/admin.php.
 *
 *   GET  ?action=meta                    tipi, modelli, rarita', gruppi, prezzi, regole, impostazioni, ruolo
 *   GET  ?action=items | sets | badges   catalogo, Set, badge personalizzati (per i pezzi di tipo badge)
 *   GET  ?action=badges_full             la scheda Badge: tutti i badge, chi li ha, se sono in vendita (R8)
 *   GET  ?action=calendar                vetrine da 8 settimane fa a 8 avanti (le future in anteprima)
 *   GET  ?action=sales[&q=nome]          incassi, settimane, i piu' venduti, ultimi acquisti
 *   POST {action: item_save, ...}        crea o modifica un pezzo (R8: design per i pezzi su misura, badge per un badge nuovo)
 *   POST {action: badge_save, ...}       crea o modifica un badge del sito (R8)
 *   POST {action: item_duplicate, id}    «Duplica come variante» (spenta)
 *   POST {action: item_archive, id, archived}            solo owner
 *   POST {action: set_save, ...}         crea (owner) o modifica un Set
 *   POST {action: week_fix, week, sets, items, note}     «Fissa a mano» una settimana futura
 *   POST {action: week_auto, week}       «Torna automatica»
 *   POST {action: refund, id}            rimborso di un acquisto, solo owner
 *   POST {action: settings_save, ...}    impostazioni e «Shop Godos aperto», solo owner
 *   POST {action: rewards_sync}          titoli-impresa a chi li ha meritati
 *   POST {action: rebuild_renders}       ricostruisce il look di tutti dal catalogo
 *
 * Permessi (D13): prezzi, sconti, pezzi dei Set, attivo, archivio, date,
 * pezzi contati, rimborsi e impostazioni solo owner. Ogni scrittura in admin_logs.
 */

$action = admin_shop_action();
$actor = $adminUser;
$actorId = (int)$adminUser['id'];
$isOwner = admin_is_owner_role((string)$adminUser['ruolo']);

if (!cosm_ready($mysqli)) {
    admin_ok(['ready' => false, 'message' => 'Le tabelle dello Shop Godos non esistono e il database non mi lascia crearle: esegui migrations/2026_12_07_shop_godos_cosmetici.sql in phpMyAdmin.']);
}

$ownerOnly = ['item_archive', 'refund', 'settings_save'];
if (in_array($action, $ownerOnly, true) && !$isOwner) {
    admin_fail('Solo l\'owner può farlo (prezzi, rimborsi e impostazioni dello Shop Godos).', 403);
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        switch ($action) {
            case 'meta':
                admin_ok(['ready' => true, 'meta' => cosm_admin_meta($mysqli, $actor)]);
            case 'items':
                admin_ok(['items' => cosm_admin_items($mysqli)]);
            case 'sets':
                admin_ok(['sets' => cosm_admin_sets($mysqli)]);
            case 'badges':
                admin_ok(['badges' => cosm_admin_badges($mysqli)]);
            case 'badges_full':
                admin_ok(['badges' => cosm_admin_badges_full($mysqli)]);
            case 'calendar':
                admin_ok(['weeks' => cosm_admin_calendar($mysqli), 'current' => cosm_week_start()]);
            case 'sales':
                admin_ok(['sales' => cosm_admin_sales($mysqli, mb_substr(trim((string)($_GET['q'] ?? '')), 0, 40, 'UTF-8'))]);
        }
        admin_fail('Azione non valida.', 400);
    }

    $in = admin_input();
    switch ($action) {
        case 'item_save':
            $id = cosm_admin_item_save($mysqli, $in, $actor);
            admin_log($mysqli, $actorId, (int)($in['id'] ?? 0) > 0 ? 'cosm_item_update' : 'cosm_item_create', null, ['item_id' => $id, 'name' => (string)($in['name_it'] ?? '')]);
            admin_ok(['id' => $id, 'message' => 'Pezzo salvato.']);
        case 'badge_save':
            $id = cosm_admin_badge_save($mysqli, $in, $actor);
            admin_log($mysqli, $actorId, (int)($in['id'] ?? 0) > 0 ? 'cosm_badge_update' : 'cosm_badge_create', null, ['badge_id' => $id, 'name' => (string)($in['name'] ?? '')]);
            admin_ok(['id' => $id, 'message' => 'Badge salvato.']);
        case 'item_duplicate':
            $id = cosm_admin_item_duplicate($mysqli, (int)($in['id'] ?? 0));
            admin_log($mysqli, $actorId, 'cosm_item_duplicate', null, ['from' => (int)($in['id'] ?? 0), 'item_id' => $id]);
            admin_ok(['id' => $id, 'message' => 'Variante creata (spenta): controllala e accendila.']);
        case 'variant_add': // varianti di colore: un colore nuovo dello stesso pezzo
            $id = cosm_admin_variant_add($mysqli, $in, $actor);
            admin_log($mysqli, $actorId, 'cosm_variant_add', null, ['from' => (int)($in['id'] ?? 0), 'item_id' => $id, 'name' => (string)($in['name_it'] ?? '')]);
            admin_ok(['id' => $id, 'message' => !empty($in['active']) ? 'Colore aggiunto e in vendita.' : 'Colore aggiunto (spento): controllalo e accendilo.']);
        case 'variant_link':
            cosm_admin_variant_link($mysqli, (int)($in['id'] ?? 0), (int)($in['lead'] ?? 0));
            admin_log($mysqli, $actorId, 'cosm_variant_link', null, ['item_id' => (int)($in['id'] ?? 0), 'lead' => (int)($in['lead'] ?? 0)]);
            admin_ok(['message' => (int)($in['lead'] ?? 0) > 0 ? 'Pezzo aggiunto ai colori.' : 'Tolto dal gruppo dei colori.']);
        case 'set_variant_add':
            $id = cosm_admin_set_variant_add($mysqli, $in, $actor);
            admin_log($mysqli, $actorId, 'cosm_set_variant_add', null, ['from' => (int)($in['id'] ?? 0), 'set_id' => $id]);
            admin_ok(['id' => $id, 'message' => 'Versione di colore creata (spenta): controllala e accendila.']);
        case 'item_archive':
            $archived = !empty($in['archived']);
            cosm_admin_item_archive($mysqli, (int)($in['id'] ?? 0), $archived);
            admin_log($mysqli, $actorId, $archived ? 'cosm_item_archive' : 'cosm_item_restore', null, ['item_id' => (int)($in['id'] ?? 0)]);
            admin_ok(['message' => $archived ? 'Archiviato: non si vende più, chi lo ha lo tiene.' : 'Ripristinato.']);
        case 'set_save':
            $id = cosm_admin_set_save($mysqli, $in, $actor);
            admin_log($mysqli, $actorId, (int)($in['id'] ?? 0) > 0 ? 'cosm_set_update' : 'cosm_set_create', null, ['set_id' => $id]);
            admin_ok(['id' => $id, 'message' => 'Set salvato.']);
        case 'week_fix':
            cosm_admin_week_fix($mysqli, (string)($in['week'] ?? ''), $in, $actorId);
            admin_log($mysqli, $actorId, 'cosm_week_fix', null, ['week' => (string)($in['week'] ?? ''), 'sets' => $in['sets'] ?? [], 'items' => $in['items'] ?? []]);
            admin_ok(['message' => 'Settimana fissata a mano.']);
        case 'week_auto':
            cosm_admin_week_auto($mysqli, (string)($in['week'] ?? ''));
            admin_log($mysqli, $actorId, 'cosm_week_auto', null, ['week' => (string)($in['week'] ?? '')]);
            admin_ok(['message' => 'La settimana torna automatica.']);
        case 'refund':
            $res = cosm_admin_refund($mysqli, (int)($in['id'] ?? 0), $actorId);
            admin_log($mysqli, $actorId, 'cosm_refund', $res['user_id'], ['purchase_id' => (int)($in['id'] ?? 0), 'godos' => $res['godos'], 'items' => $res['items']]);
            admin_ok(['message' => 'Rimborsati ' . number_format($res['godos'], 0, ',', '.') . ' Godos.', 'refund' => $res]);
        case 'settings_save':
            $res = cosm_admin_settings_save($mysqli, $in);
            admin_log($mysqli, $actorId, 'cosm_settings', null, array_intersect_key($in, array_flip(['aperto', 'vetrina_set', 'vetrina_pezzi', 'pausa_set', 'pausa_pezzi', 'affare_sconto', 'mitici_set', 'sconto_premium'])));
            admin_ok(['message' => $res['opened'] ? 'Shop Godos aperto a tutti' . ($res['granted'] ? ' · ' . $res['granted'] . ' titoli-impresa assegnati' : '') . '.' : 'Impostazioni salvate.'] + $res);
        case 'rewards_sync':
            $granted = cosm_rewards_sync($mysqli);
            admin_log($mysqli, $actorId, 'cosm_rewards_sync', null, ['granted' => count($granted)]);
            admin_ok(['granted' => count($granted), 'message' => $granted ? count($granted) . ' titoli-impresa assegnati.' : 'Nessun titolo nuovo da assegnare.']);
        case 'rebuild_renders':
            $n = cosm_admin_rebuild_renders($mysqli);
            admin_log($mysqli, $actorId, 'cosm_rebuild_renders', null, ['users' => $n]);
            admin_ok(['users' => $n, 'message' => "Look ricostruito per $n persone."]);
    }
    admin_fail('Azione non valida.', 400);
} catch (CosmAdminError $e) {
    admin_fail($e->getMessage(), 422);
} catch (Throwable $e) {
    error_log('[admin cosmetics] ' . $action . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    admin_fail('Errore del server: riprova. Se ricapita guarda il log PHP.', 500);
}
