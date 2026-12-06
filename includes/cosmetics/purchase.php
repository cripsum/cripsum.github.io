<?php

declare(strict_types=1);

/**
 * Shop Godos — acquisto di un pezzo o di un Set (piano § 9).
 *
 * Tutto in una transazione:
 *   GET_LOCK per utente → riga dell'utente FOR UPDATE → pezzi FOR UPDATE →
 *   disponibilita' e prezzo calcolati qui (mai dal client) → confronto con il
 *   prezzo che la persona ha visto → saldo scalato con «soldi >= prezzo» →
 *   acquisto, possesso, badge, pezzi contati → riga in user_currency_log →
 *   COMMIT.
 * La chiave $nonce (32 esadecimali, nuova a ogni conferma) e' unica per
 * utente: un doppio clic o una richiesta ripetuta restituiscono lo stesso
 * acquisto senza spendere due volte.
 */

require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/../user_audit.php';

final class CosmError extends RuntimeException
{
    public function __construct(public readonly string $key, public readonly int $http = 400, public readonly array $vars = [], public readonly array $extra = [])
    {
        parent::__construct($key);
    }
}

function cosm_nonce_valid(string $nonce): bool
{
    return (bool)preg_match('/^[a-f0-9]{32}$/', $nonce);
}

/** Una riga della query, o null. */
function cosm_row(mysqli $mysqli, string $sql, string $types = '', array $params = []): ?array
{
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('prepare: ' . $mysqli->error);
    }
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

/** Tutte le righe della query. */
function cosm_rows(mysqli $mysqli, string $sql, string $types = '', array $params = []): array
{
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('prepare: ' . $mysqli->error);
    }
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/** Esegue e restituisce le righe toccate (o lancia). */
function cosm_exec(mysqli $mysqli, string $sql, string $types = '', array $params = []): int
{
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('prepare: ' . $mysqli->error);
    }
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    if (!$stmt->execute()) {
        $err = $stmt->error;
        $stmt->close();
        throw new RuntimeException('execute: ' . $err);
    }
    $n = $stmt->affected_rows;
    $stmt->close();
    return $n;
}

/** Da' un badge (visibile), se non c'e' gia'. Vero se e' nuovo. */
function cosm_badge_give(mysqli $mysqli, int $userId, int $badgeId): bool
{
    if ($badgeId <= 0 || !auth_table_exists($mysqli, 'user_custom_badges')) {
        return false;
    }
    return cosm_exec($mysqli, 'INSERT INTO user_custom_badges (utente_id, badge_id, is_visible)
        SELECT ?, ?, 1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM user_custom_badges WHERE utente_id = ? AND badge_id = ?)',
        'iiii', [$userId, $badgeId, $userId, $badgeId]) === 1;
}

/** L'id del badge «Set completo» di un Set, creato se manca. */
function cosm_set_badge_id(mysqli $mysqli, array $set): ?int
{
    if (!empty($set['badge_id'])) {
        return (int)$set['badge_id'];
    }
    require_once __DIR__ . '/seed.php';
    $def = null;
    foreach (cosm_seed_sets() as $seed) {
        if ($seed['slug'] === $set['slug']) {
            $def = cosm_seed_set_badge($seed);
        }
    }
    $def ??= [
        'slug' => 'shopgodos-set-' . $set['slug'], 'name' => 'Set ' . $set['name_it'], 'name_en' => ($set['name_en'] ?: $set['name_it']) . ' Set',
        'descrizione' => 'Ha completato il Set ' . $set['name_it'] . ' dello Shop Godos.',
        'descrizione_en' => 'Completed the ' . ($set['name_en'] ?: $set['name_it']) . ' Set in the Godos Shop.',
        'image_url' => 'shopgodos/set-generico.svg', 'color' => '#f5f5f7', 'glow' => 0, 'animation' => 'none', 'badge_type' => 'custom',
    ];
    $id = cosm_badge_ensure($mysqli, $def);
    if ($id) {
        cosm_exec($mysqli, 'UPDATE cosmetic_sets SET badge_id = ? WHERE id = ? AND badge_id IS NULL', 'ii', [$id, (int)$set['id']]);
    }
    return $id;
}

/**
 * Se l'utente ora ha tutti i pezzi del Set, gli da' il badge. Restituisce lo
 * slug del Set se il badge e' nuovo.
 */
function cosm_set_completion(mysqli $mysqli, int $userId, int $setId): ?string
{
    $set = cosm_row($mysqli, 'SELECT * FROM cosmetic_sets WHERE id = ? LIMIT 1', 'i', [$setId]);
    if (!$set) {
        return null;
    }
    $missing = cosm_row($mysqli, 'SELECT COUNT(*) AS n FROM cosmetic_set_items si
        LEFT JOIN user_cosmetics uc ON uc.item_id = si.item_id AND uc.user_id = ?
        WHERE si.set_id = ? AND uc.item_id IS NULL', 'ii', [$userId, $setId]);
    if ((int)($missing['n'] ?? 1) > 0) {
        return null;
    }
    $badgeId = cosm_set_badge_id($mysqli, $set);
    return $badgeId && cosm_badge_give($mysqli, $userId, $badgeId) ? (string)$set['slug'] : null;
}

/**
 * Compra un pezzo ($kind = 'item') o un Set ($kind = 'set').
 *
 * $expected e' il prezzo che la persona ha visto: se il server calcola un
 * prezzo diverso (cambio di vetrina, pezzo comprato altrove) risponde
 * prezzo_cambiato con il prezzo nuovo e non spende niente.
 *
 * Lancia CosmError (messaggio con cosm_t) per tutti i rifiuti.
 */
function cosm_buy(mysqli $mysqli, int $userId, string $kind, int $refId, int $expected, string $nonce, ?int $now = null): array
{
    $now = $now ?? time();
    if (!in_array($kind, ['item', 'set'], true) || $refId <= 0 || $expected < 0 || !cosm_nonce_valid($nonce)) {
        throw new CosmError('richiesta', 400);
    }
    if (!cosm_ready($mysqli)) {
        throw new CosmError('preparazione', 503);
    }

    // Fuori dalla transazione: niente DDL dentro (creazione tabelle del
    // registro, generazione della vetrina).
    cripsum_audit_ensure_tables($mysqli);
    $rotation = cosm_rotation_current($mysqli, $now);

    $lockName = 'cosm_buy_' . $userId;
    $got = cosm_row($mysqli, 'SELECT GET_LOCK(?, 5) AS ok', 's', [$lockName]);
    if ((int)($got['ok'] ?? 0) !== 1) {
        throw new CosmError('occupato', 429);
    }

    try {
        $mysqli->begin_transaction();
        try {
            $result = cosm_buy_locked($mysqli, $userId, $kind, $refId, $expected, $nonce, $rotation, $now);
            $mysqli->commit();
        } catch (Throwable $e) {
            $mysqli->rollback();
            throw $e;
        }
    } finally {
        cosm_row($mysqli, 'SELECT RELEASE_LOCK(?) AS ok', 's', [$lockName]);
    }

    if (empty($result['replay'])) {
        // Statistiche Rewind e missioni: fuori dalla transazione, un loro
        // errore non annulla l'acquisto.
        try {
            if (function_exists('stats_track')) {
                stats_track($mysqli, $userId, 'godos_spent', (int)$result['spent']);
            }
            if (function_exists('trackMissionProgress')) {
                trackMissionProgress($mysqli, $userId, 'shop_purchase');
            }
        } catch (Throwable $e) {
            error_log('[cosm] statistiche acquisto: ' . $e->getMessage());
        }
    }
    return $result;
}

/** Il cuore dell'acquisto, gia' dentro lock e transazione. */
function cosm_buy_locked(mysqli $mysqli, int $userId, string $kind, int $refId, int $expected, string $nonce, array $rotation, int $now): array
{
    // 1. Stessa chiave = stesso acquisto: si restituisce quello.
    $previous = cosm_row($mysqli, 'SELECT * FROM cosmetic_purchases WHERE user_id = ? AND nonce = ? LIMIT 1', 'is', [$userId, $nonce]);
    if ($previous) {
        $user = cosm_row($mysqli, 'SELECT soldi FROM utenti WHERE id = ? LIMIT 1', 'i', [$userId]);
        return [
            'replay' => true,
            'purchase_id' => (int)$previous['id'],
            'kind' => (string)$previous['kind'],
            'ref_id' => (int)$previous['ref_id'],
            'spent' => (int)$previous['price_godos'],
            'balance' => (int)($user['soldi'] ?? 0),
            'items' => array_map('intval', json_decode((string)$previous['items'], true) ?: []),
            'set_completed' => null,
        ];
    }

    // 2. L'utente, bloccato: saldo, ruolo, ban.
    $user = cosm_row($mysqli, 'SELECT id, soldi, ruolo, isBannato, banned_until' . (auth_column_exists($mysqli, 'utenti', 'is_premium') ? ', is_premium' : '')
        . ' FROM utenti WHERE id = ? FOR UPDATE', 'i', [$userId]);
    if (!$user) {
        throw new CosmError('login', 401);
    }
    if ((int)$user['isBannato'] === 1 && ($user['banned_until'] === null || strtotime((string)$user['banned_until']) > $now)) {
        throw new CosmError('bannato', 403);
    }
    if (!cosm_shop_open($mysqli) && !cosm_is_staff((string)$user['ruolo'])) {
        throw new CosmError('chiuso', 403);
    }

    // 3. I pezzi, bloccati (servono per i pezzi contati), e cosa si compra.
    $sets = cosm_sets($mysqli);
    $owned = cosm_owned($mysqli, $userId);
    $setForBadge = null;
    // Premium: lo sconto in piu' sopra quello dello shop, lo stesso che la pagina ha mostrato.
    $premium = (int)($user['is_premium'] ?? 0) === 1 ? cosm_premium_setting($mysqli) : 0;
    $premiumNote = $premium > 0 ? ' · Premium −' . $premium . '%' : '';

    if ($kind === 'item') {
        $item = cosm_row($mysqli, 'SELECT i.*, si.set_id FROM cosmetic_items i LEFT JOIN cosmetic_set_items si ON si.item_id = i.id WHERE i.id = ? FOR UPDATE', 'i', [$refId]);
        if (!$item) {
            throw new CosmError('non_trovato', 404);
        }
        $item['id'] = (int)$item['id'];
        $item['set_id'] = $item['set_id'] !== null ? (int)$item['set_id'] : null;
        $offer = cosm_offer_premium(cosm_item_offer($item, $sets, $owned, $rotation, $now), $premium);
        if (!$offer['buyable']) {
            throw cosm_offer_error((string)$offer['reason']);
        }
        $price = (int)$offer['price'];
        $listPrice = (int)$offer['list'];
        $discount = (int)$offer['discount'];
        $grant = [$item];
        $setForBadge = $item['set_id'];
        $source = 'shop_cosmetic';
        $ref = 'cosm#' . $item['id'];
        $note = 'Shop Godos: ' . $item['name_it'] . ($discount > 0 ? ' (−' . $discount . '%)' : '') . $premiumNote;
    } else {
        $set = $sets[$refId] ?? null;
        if (!$set) {
            throw new CosmError('set_non_trovato', 404);
        }
        $locked = cosm_rows($mysqli, 'SELECT i.* FROM cosmetic_items i JOIN cosmetic_set_items si ON si.item_id = i.id WHERE si.set_id = ? ORDER BY si.position ASC FOR UPDATE', 'i', [$refId]);
        $items = [];
        foreach ($locked as $row) {
            $row['id'] = (int)$row['id'];
            $row['set_id'] = $refId;
            $items[$row['id']] = $row;
        }
        $offer = cosm_offer_premium(cosm_set_offer($set, $items, $owned, $rotation, $now), $premium);
        if (!$offer['buyable']) {
            throw cosm_offer_error((string)$offer['reason']);
        }
        foreach ($offer['missing'] as $id) {
            if ($items[$id]['stock_total'] !== null && (int)$items[$id]['stock_left'] <= 0) {
                throw new CosmError('esaurito', 410);
            }
        }
        $price = (int)$offer['price'];
        $listPrice = (int)$offer['list'];
        $discount = (int)$offer['discount'];
        $grant = array_map(static fn(int $id): array => $items[$id], $offer['missing']);
        $setForBadge = $refId;
        $source = 'shop_cosmetic_set';
        $ref = 'set#' . $refId;
        $note = 'Shop Godos: Set ' . $set['name_it'] . ' (' . count($grant) . ' pezzi, −' . $discount . '%)' . $premiumNote;
    }

    // 4. Il prezzo che la persona ha visto.
    if ($price !== $expected) {
        throw new CosmError('prezzo_cambiato', 409, ['prezzo' => $price], ['price' => $price]);
    }

    // 5. I Godos.
    $before = (int)$user['soldi'];
    if ($before < $price) {
        throw new CosmError('poveri', 402, ['n' => $price - $before], ['missing' => $price - $before, 'balance' => $before]);
    }
    if ($price > 0 && cosm_exec($mysqli, 'UPDATE utenti SET soldi = soldi - ? WHERE id = ? AND soldi >= ?', 'iii', [$price, $userId, $price]) !== 1) {
        throw new CosmError('poveri', 402, ['n' => $price], ['missing' => $price, 'balance' => $before]);
    }
    $after = $before - $price;

    // 6. L'acquisto e il possesso.
    $grantIds = array_map(static fn(array $it): int => (int)$it['id'], $grant);
    $week = $rotation['week'] ?? null;
    cosm_exec($mysqli, 'INSERT INTO cosmetic_purchases (user_id, kind, ref_id, price_godos, list_price, discount_pct, week_start, items, nonce, balance_after)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', 'isiiiisssi',
        [$userId, $kind, $refId, $price, $listPrice, $discount, $week, json_encode($grantIds), $nonce, $after]);
    $purchaseId = (int)$mysqli->insert_id;

    $sourceTag = $kind === 'set' ? 'set' : 'acquisto';
    foreach ($grant as $it) {
        // Quanto e' costato quel pezzo: nel Set la sua parte dello sconto.
        $paid = $kind === 'set' ? cosm_floor50((int)$it['price_godos'] * (100 - $discount) / 100) : $price;
        if ($kind === 'set' && $premium > 0) {
            $paid = cosm_floor50($paid * (100 - $premium) / 100);
        }
        cosm_exec($mysqli, 'INSERT INTO user_cosmetics (user_id, item_id, source, price_paid, purchase_id) VALUES (?, ?, ?, ?, ?)',
            'iisii', [$userId, (int)$it['id'], $sourceTag, $paid, $purchaseId]);
        if ($it['stock_total'] !== null) {
            if (cosm_exec($mysqli, 'UPDATE cosmetic_items SET stock_left = stock_left - 1 WHERE id = ? AND stock_left > 0', 'i', [(int)$it['id']]) !== 1) {
                throw new CosmError('esaurito', 410);
            }
        }
        if ($it['slot'] === 'badge' && !empty($it['badge_id'])) {
            cosm_badge_give($mysqli, $userId, (int)$it['badge_id']);
        }
    }

    // 7. Set completo (comprato insieme o pezzo per pezzo): il suo badge.
    $completed = $setForBadge ? cosm_set_completion($mysqli, $userId, (int)$setForBadge) : null;

    // 8. Il registro, nella stessa transazione.
    cripsum_log_currency($mysqli, $userId, 'godos', -$price, $source, $ref, $note, $before, $after);

    return [
        'replay' => false,
        'purchase_id' => $purchaseId,
        'kind' => $kind,
        'ref_id' => $refId,
        'spent' => $price,
        'list' => $listPrice,
        'discount' => $discount,
        'premium' => $premium,
        'balance' => $after,
        'items' => $grantIds,
        'set_completed' => $completed,
    ];
}

/** Il rifiuto giusto per il motivo di un'offerta non comprabile. */
function cosm_offer_error(string $reason): CosmError
{
    return match ($reason) {
        'posseduto' => new CosmError('posseduto', 409),
        'set_completo' => new CosmError('set_completo', 409),
        'esclusivo' => new CosmError('esclusivo', 403),
        'esaurito' => new CosmError('esaurito', 410),
        'fuori_vetrina' => new CosmError('fuori_vetrina', 409),
        'presto' => new CosmError('presto', 409),
        'finito' => new CosmError('finito', 409),
        default => new CosmError('inattivo', 409),
    };
}
