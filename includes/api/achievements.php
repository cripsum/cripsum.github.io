<?php
declare(strict_types=1);

/**
 * API pubbliche v1 — achievement: il catalogo e quelli di un utente.
 *
 * Quelli segreti restano coperti finche' chi guarda non li ha: fuori da /me
 * sono sempre coperti. Qui non si sblocca niente: si legge soltanto.
 */

require_once __DIR__ . '/boards.php';
require_once __DIR__ . '/../achievements.php';

function api_ach_category(string $key): array
{
    return ['key' => $key, 'name' => (string)(ACH_CATEGORIES[$key][api_lang()] ?? $key)];
}

function api_ach_tier(string $key): array
{
    return ['key' => $key, 'name' => (string)(ACH_TIERS[$key][api_lang()] ?? $key)];
}

function api_ach_view(array $a, bool $hidden): array
{
    $rarity = ach_rarity(api_db());
    $players = (int)$rarity['players'];

    return [
        'id' => (int)$a['id'],
        'name' => $hidden ? null : ach_text($a, 'nome', api_lang()),
        'description' => $hidden ? null : ach_text($a, 'descrizione', api_lang()),
        'image_url' => $hidden ? null : api_url(ach_image_url($a['img_url'])),
        'category' => api_ach_category((string)$a['categoria']),
        'tier' => api_ach_tier((string)$a['livello']),
        'points' => (int)$a['punti'],
        'secret' => (bool)$a['segreto'],
        'series' => $hidden ? null : $a['serie'],
        'reward' => $hidden ? null : (int)$a['ricompensa'],
        'owned_by' => $players >= 10 ? round((int)($rarity['owners'][$a['id']] ?? 0) / $players * 100, 1) : null,
    ];
}

function api_achievements_list(ApiRequest $r): array
{
    $items = [];
    foreach (ach_catalog(api_db()) as $a) {
        if (!$a['attivo']
            || ($r->get('category') !== null && $a['categoria'] !== $r->get('category'))
            || ($r->get('tier') !== null && $a['livello'] !== $r->get('tier'))) {
            continue;
        }
        $items[] = api_ach_view($a, $a['segreto']);
    }

    return api_result(array_slice($items, $r->offset(), $r->limit()), api_pagination($r->page(), $r->limit(), count($items)));
}

function api_achievements_get(ApiRequest $r): array
{
    $a = ach_catalog(api_db())[(int)$r->get('id')] ?? null;
    if (!$a || !$a['attivo']) {
        throw new ApiError('NOT_FOUND');
    }
    $rarity = ach_rarity(api_db());

    return api_result(api_ach_view($a, $a['segreto']) + ['owners' => (int)($rarity['owners'][$a['id']] ?? 0)]);
}

/** @return array{unlocked:int, total:int, points:int, points_total:int, rank:array} */
function api_achievement_totals(int $userId): array
{
    $unlocked = ach_user_unlocked(api_db(), $userId);
    $count = $total = $points = $pointsTotal = 0;
    foreach (ach_catalog(api_db()) as $id => $a) {
        $has = isset($unlocked[$id]);
        // Tolto dalla pagina: conta solo per chi ce l'ha gia'.
        if (!$a['attivo'] && !$has) {
            continue;
        }
        $total++;
        $pointsTotal += $a['punti'];
        if ($has) {
            $count++;
            $points += $a['punti'];
        }
    }
    $rank = ach_rank($points, api_lang());

    return [
        'unlocked' => $count, 'total' => $total, 'points' => $points, 'points_total' => $pointsTotal,
        'rank' => ['name' => (string)$rank['name'], 'min' => (int)$rank['min'], 'next' => $rank['next'] ? ['name' => (string)$rank['next']['name'], 'min' => (int)$rank['next']['min']] : null],
    ];
}

function api_user_achievements(ApiRequest $r, int $userId, bool $owner): array
{
    $db = api_db();
    $catalog = ach_catalog($db);
    $unlocked = ach_user_unlocked($db, $userId);
    $status = (string)$r->get('status');

    $values = [];
    $defs = ach_metric_defs();
    if ($owner && $status !== 'unlocked') {
        $metrics = [];
        foreach ($catalog as $id => $a) {
            if ($a['metrica'] !== null && $a['attivo'] && !isset($unlocked[$id])) {
                $metrics[] = $a['metrica'];
            }
        }
        $values = ach_values($db, $userId, $metrics) + ach_values_from_unlocked($catalog, $unlocked);
    }

    $items = [];
    $series = [];
    foreach ($catalog as $id => $a) {
        $has = isset($unlocked[$id]);
        if (!$a['attivo'] && !$has) {
            continue;
        }
        if ($a['serie'] !== null && !$a['segreto']) {
            $series[$a['serie']] ??= ['series' => $a['serie'], 'unlocked' => 0, 'total' => 0];
            $series[$a['serie']]['total']++;
            $series[$a['serie']]['unlocked'] += $has ? 1 : 0;
        }
        if (($status === 'unlocked' && !$has) || ($status === 'locked' && $has) || ($r->get('category') !== null && $a['categoria'] !== $r->get('category'))) {
            continue;
        }
        $item = api_ach_view($a, $a['segreto'] && !($owner && $has)) + ['unlocked' => $has, 'unlocked_at' => $has ? api_date($unlocked[$id]['at']) : null];
        if ($owner) {
            $metric = $a['metrica'];
            $item['progress'] = !$has && !$a['segreto'] && $metric !== null && isset($values[$metric]) && $defs[$metric]['format'] !== 'bool'
                ? ['current' => min((int)$values[$metric], $a['soglia']), 'target' => (int)$a['soglia']] : null;
        }
        $items[] = $item;
    }
    if ($status === 'unlocked') {
        usort($items, static fn($a, $b) => [(string)$b['unlocked_at'], $b['id']] <=> [(string)$a['unlocked_at'], $a['id']]);
    }

    return api_result([
        'totals' => api_achievement_totals($userId),
        'series' => array_values($series),
        'achievements' => array_slice($items, $r->offset(), $r->limit()),
    ], api_pagination($r->page(), $r->limit(), count($items)));
}
