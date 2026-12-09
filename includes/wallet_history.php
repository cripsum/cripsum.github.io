<?php

declare(strict_types=1);

/**
 * Storico di Godos, Godo Shards e Frammenti visto dall'utente.
 *
 * Legge lo stesso registro dello staff (`user_currency_log`, scritto da
 * cripsum_log_currency() in includes/user_audit.php) ma mostra solo quello
 * che serve a chi guarda il proprio saldo:
 * - etichette sue, in italiano e in inglese (quelle dello staff stanno in
 *   cripsum_currency_source_labels() e restano per il pannello);
 * - mai chi ha fatto l'operazione: per le correzioni dello staff resta la
 *   nota, senza il nome dell'admin;
 * - un dettaglio leggibile ricavato dalla nota o dal riferimento (il nome
 *   del banner, dell'achievement, dell'oggetto comprato…).
 *
 * Usato da api/wallet/history.php (scheda Portafoglio delle impostazioni e
 * pannello «Ultimi movimenti» del negozio) e da it|en/supporto.php per
 * precompilare un ticket su un movimento.
 */

/** Vero se il registro esiste: senza, la scheda dice che lo storico non c'e' ancora. */
function wallet_history_ready(mysqli $mysqli): bool
{
    static $ready = null;
    if ($ready === null) {
        $ready = function_exists('auth_table_exists') && auth_table_exists($mysqli, 'user_currency_log');
    }
    return $ready;
}

/** Le valute che si possono filtrare, con la colonna di `utenti` che tiene il saldo. */
function wallet_currencies(): array
{
    return [
        'godos' => 'soldi',
        'shards' => 'godoshards_balance',
        'frammenti' => 'frammenti',
    ];
}

/**
 * Etichetta e icona di ogni `source` del registro, per l'utente.
 * Una sorgente nuova non ancora elencata qui si vede come «Movimento».
 */
function wallet_source_meta(string $source, string $lang = 'it'): array
{
    static $map = null;
    if ($map === null) {
        $map = [
            'mission_claim'        => ['Missione', 'Mission', 'fa-solid fa-bullseye'],
            'achievement'          => ['Achievement', 'Achievement', 'fa-solid fa-trophy'],
            'redeem_code'          => ['Codice riscattato', 'Code redeemed', 'fa-solid fa-ticket'],
            'premium_daily'        => ['Bonus giornaliero Premium', 'Premium daily bonus', 'fa-solid fa-gem'],
            'bot_daily'            => ['Daily su Discord', 'Discord daily', 'fa-brands fa-discord'],
            'bot_activity'         => ['Attività su Discord', 'Discord activity', 'fa-brands fa-discord'],
            'shop_purchase'        => ['Acquisto Shards', 'Shards purchase', 'fa-solid fa-cart-shopping'],
            'premium_bonus'        => ['Bonus Premium', 'Premium bonus', 'fa-solid fa-crown'],
            'shop_godos_item'      => ['Acquisto nel negozio', 'Shop purchase', 'fa-solid fa-bag-shopping'],
            'shop_cosmetic'        => ['Shop Godos', 'Godos Shop', 'fa-solid fa-wand-magic-sparkles'],
            'shop_cosmetic_set'    => ['Set dello Shop Godos', 'Godos Shop set', 'fa-solid fa-layer-group'],
            'shop_cosmetic_refund' => ['Rimborso Shop Godos', 'Godos Shop refund', 'fa-solid fa-rotate-left'],
            'currency_convert'     => ['Conversione', 'Conversion', 'fa-solid fa-arrows-rotate'],
            'gacha_pull'           => ['Pull 1×', 'Pull 1×', 'fa-solid fa-dice'],
            'gacha_multi'          => ['Pull 10×', 'Pull 10×', 'fa-solid fa-boxes-stacked'],
            'gacha_event_cashback' => ['Cashback evento', 'Event cashback', 'fa-solid fa-rotate-left'],
            'gacha_event_bonus'    => ['Frammenti evento', 'Event fragments', 'fa-solid fa-puzzle-piece'],
            'gacha_collection'     => ['Premio collezione', 'Collection reward', 'fa-solid fa-layer-group'],
            'duel_season'          => ['Premio Duelli', 'Duels reward', 'fa-solid fa-chess-knight'],
            'godo_game'            => ['GODO!', 'GODO!', 'fa-solid fa-clone'],
            'inbox_reward'         => ['Premio dalla posta', 'Mail reward', 'fa-solid fa-gift'],
            'admin_adjust'         => ['Correzione dello staff', 'Staff adjustment', 'fa-solid fa-user-shield'],
        ];
    }

    $row = $map[$source] ?? ['Movimento', 'Transaction', 'fa-solid fa-coins'];
    return [
        'label' => $lang === 'en' ? $row[1] : $row[0],
        'icon' => $row[2],
    ];
}

/**
 * Pagina di movimenti, dal piu' recente.
 *
 * @param array{currency?: string, direction?: string, before?: int, limit?: int} $opts
 * @return array{items: array<int, array>, next_cursor: int|null}
 */
function wallet_history_page(mysqli $mysqli, int $userId, array $opts = [], string $lang = 'it'): array
{
    $out = ['items' => [], 'next_cursor' => null];
    if ($userId <= 0 || !wallet_history_ready($mysqli)) {
        return $out;
    }

    $limit = max(1, min(50, (int)($opts['limit'] ?? 25)));
    $currency = (string)($opts['currency'] ?? '');
    $direction = (string)($opts['direction'] ?? '');
    $before = (int)($opts['before'] ?? 0);

    $where = 'user_id = ?';
    $types = 'i';
    $params = [$userId];

    if (isset(wallet_currencies()[$currency])) {
        $where .= ' AND currency = ?';
        $types .= 's';
        $params[] = $currency;
    }
    if ($direction === 'in') {
        $where .= ' AND delta > 0';
    } elseif ($direction === 'out') {
        $where .= ' AND delta < 0';
    }
    if ($before > 0) {
        $where .= ' AND id < ?';
        $types .= 'i';
        $params[] = $before;
    }

    // Una riga in piu' dice se c'e' un'altra pagina.
    $fetch = $limit + 1;
    $types .= 'i';
    $params[] = $fetch;

    try {
        $stmt = $mysqli->prepare("
            SELECT id, currency, delta, balance_after, source, source_ref, note, created_at
            FROM user_currency_log
            WHERE $where
            ORDER BY id DESC
            LIMIT ?
        ");
        if (!$stmt) {
            return $out;
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    } catch (Throwable $e) {
        error_log('[wallet_history] page: ' . $e->getMessage());
        return $out;
    }

    if (count($rows) > $limit) {
        $rows = array_slice($rows, 0, $limit);
        $out['next_cursor'] = (int)$rows[$limit - 1]['id'];
    }

    $names = wallet_resolve_names($mysqli, $rows, $lang);
    foreach ($rows as $row) {
        $out['items'][] = wallet_present_row($row, $lang, $names);
    }

    return $out;
}

/** Un movimento solo, se appartiene a chi lo chiede (per il ticket precompilato). */
function wallet_history_entry(mysqli $mysqli, int $userId, int $entryId, string $lang = 'it'): ?array
{
    if ($userId <= 0 || $entryId <= 0 || !wallet_history_ready($mysqli)) {
        return null;
    }

    try {
        $stmt = $mysqli->prepare('
            SELECT id, currency, delta, balance_after, source, source_ref, note, created_at
            FROM user_currency_log
            WHERE id = ? AND user_id = ?
            LIMIT 1
        ');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ii', $entryId, $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    } catch (Throwable $e) {
        return null;
    }

    if (!$row) {
        return null;
    }

    return wallet_present_row($row, $lang, wallet_resolve_names($mysqli, [$row], $lang));
}

/**
 * Saldi attuali, entrate e uscite degli ultimi 30 giorni, e da quando il
 * registro esiste (prima di quella data non c'e' niente da mostrare).
 */
function wallet_summary(mysqli $mysqli, int $userId): array
{
    $summary = [
        'balances' => ['godos' => 0, 'shards' => 0, 'frammenti' => null],
        'last30' => [
            'godos' => ['in' => 0, 'out' => 0],
            'shards' => ['in' => 0, 'out' => 0],
            'frammenti' => ['in' => 0, 'out' => 0],
        ],
        'since' => null,
    ];
    if ($userId <= 0) {
        return $summary;
    }

    $columns = [];
    foreach (wallet_currencies() as $key => $column) {
        if (!function_exists('auth_column_exists') || auth_column_exists($mysqli, 'utenti', $column)) {
            $columns[$key] = $column;
        }
    }

    try {
        if ($columns) {
            $select = implode(', ', array_map(static fn($k, $c) => "COALESCE(`$c`, 0) AS `$k`", array_keys($columns), $columns));
            $stmt = $mysqli->prepare("SELECT $select FROM utenti WHERE id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param('i', $userId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc() ?: [];
                $stmt->close();
                foreach ($columns as $key => $_) {
                    $summary['balances'][$key] = (int)($row[$key] ?? 0);
                }
            }
        }

        if (wallet_history_ready($mysqli)) {
            $stmt = $mysqli->prepare('
                SELECT currency,
                       COALESCE(SUM(CASE WHEN delta > 0 THEN delta ELSE 0 END), 0) AS total_in,
                       COALESCE(SUM(CASE WHEN delta < 0 THEN -delta ELSE 0 END), 0) AS total_out
                FROM user_currency_log
                WHERE user_id = ? AND created_at >= NOW() - INTERVAL 30 DAY
                GROUP BY currency
            ');
            if ($stmt) {
                $stmt->bind_param('i', $userId);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($r = $res->fetch_assoc()) {
                    $key = (string)$r['currency'];
                    if (isset($summary['last30'][$key])) {
                        $summary['last30'][$key] = ['in' => (int)$r['total_in'], 'out' => (int)$r['total_out']];
                    }
                }
                $stmt->close();
            }

            // La prima riga del registro, di chiunque: e' la data da cui si
            // registra, non il primo movimento di questa persona.
            $res = $mysqli->query('SELECT created_at FROM user_currency_log ORDER BY id ASC LIMIT 1');
            $first = $res ? $res->fetch_row() : null;
            if ($first && !empty($first[0])) {
                $summary['since'] = date('Y-m-d', strtotime((string)$first[0]));
            }
        }
    } catch (Throwable $e) {
        error_log('[wallet_history] summary: ' . $e->getMessage());
    }

    return $summary;
}

/**
 * Nomi di achievement e oggetti del negozio citati nella pagina, in una
 * query per tabella: il registro tiene solo `ach#12` e `item#3`.
 */
function wallet_resolve_names(mysqli $mysqli, array $rows, string $lang): array
{
    $names = ['ach' => [], 'item' => [], 'cosm' => [], 'set' => []];
    $achIds = [];
    $itemIds = [];
    $cosmIds = [];
    $setIds = [];

    foreach ($rows as $row) {
        $ref = (string)($row['source_ref'] ?? '');
        if ($row['source'] === 'achievement' && preg_match('/^ach#(\d+)$/', $ref, $m)) {
            $achIds[(int)$m[1]] = true;
        } elseif ($row['source'] === 'shop_godos_item' && preg_match('/^item#(\d+)$/', $ref, $m)) {
            $itemIds[(int)$m[1]] = true;
        } elseif (preg_match('/^cosm#(\d+)$/', $ref, $m)) {
            $cosmIds[(int)$m[1]] = true;
        } elseif (preg_match('/^set#(\d+)$/', $ref, $m)) {
            $setIds[(int)$m[1]] = true;
        }
    }

    $lookup = static function (string $table, array $ids, array $columns) use ($mysqli): array {
        $found = [];
        if (!$ids || !function_exists('auth_table_exists') || !auth_table_exists($mysqli, $table)) {
            return $found;
        }
        $in = implode(',', array_map('intval', array_keys($ids)));
        try {
            $res = $mysqli->query("SELECT * FROM `$table` WHERE id IN ($in)");
            while ($res && ($r = $res->fetch_assoc())) {
                foreach ($columns as $column) {
                    $value = trim((string)($r[$column] ?? ''));
                    if ($value !== '') {
                        $found[(int)$r['id']] = $value;
                        break;
                    }
                }
            }
        } catch (Throwable $e) {
            // Senza nome resta il dettaglio generico.
        }
        return $found;
    };

    $en = $lang === 'en';
    $names['ach'] = $lookup('achievement', $achIds, $en ? ['nome_en', 'nome'] : ['nome']);
    $names['item'] = $lookup('godos_shop_items', $itemIds, $en ? ['name_en', 'name_it'] : ['name_it', 'name_en']);
    $names['cosm'] = $lookup('cosmetic_items', $cosmIds, $en ? ['name_en', 'name_it'] : ['name_it', 'name_en']);
    $names['set'] = $lookup('cosmetic_sets', $setIds, $en ? ['name_en', 'name_it'] : ['name_it', 'name_en']);

    return $names;
}

/** Una riga del registro come la vede l'utente. */
function wallet_present_row(array $row, string $lang, array $names = []): array
{
    $source = (string)$row['source'];
    $meta = wallet_source_meta($source, $lang);
    $ts = strtotime((string)$row['created_at']) ?: time();

    return [
        'id' => (int)$row['id'],
        'currency' => (string)$row['currency'],
        'delta' => (int)$row['delta'],
        'balance_after' => $row['balance_after'] !== null ? (int)$row['balance_after'] : null,
        'source' => $source,
        'label' => $meta['label'],
        'icon' => $meta['icon'],
        'detail' => wallet_row_detail($row, $lang, $names),
        'link' => wallet_row_link($row, $lang),
        'day' => date('Y-m-d', $ts),
        'time' => date('H:i', $ts),
    ];
}

/**
 * Il dettaglio di una riga. Le note del registro sono scritte per lo staff,
 * in italiano: qui si tiene solo il pezzo che dice qualcosa a chi guarda
 * (il banner, il codice, la missione), tradotto dove serve.
 */
function wallet_row_detail(array $row, string $lang, array $names): ?string
{
    $en = $lang === 'en';
    $source = (string)$row['source'];
    $note = trim((string)($row['note'] ?? ''));
    $ref = (string)($row['source_ref'] ?? '');
    $m = [];

    switch ($source) {
        case 'gacha_pull':
        case 'gacha_multi':
            if (preg_match('/^Pull \d+× su (.+)$/u', $note, $m)) {
                return ($en ? 'on ' : 'su ') . '«' . $m[1] . '»';
            }
            return null;

        case 'mission_claim':
            return $note !== '' && $note !== 'Missione completata' ? $note : null;

        case 'achievement':
            if (preg_match('/^ach#(\d+)$/', $ref, $m) && isset($names['ach'][(int)$m[1]])) {
                return $names['ach'][(int)$m[1]];
            }
            if (preg_match('/^Riscatto (\d+) achievement$/u', $note, $m)) {
                return $en ? $m[1] . ' achievements' : $m[1] . ' achievement';
            }
            return null;

        case 'redeem_code':
            return $ref !== '' ? $ref : null;

        case 'shop_cosmetic':
        case 'shop_cosmetic_set':
        case 'shop_cosmetic_refund':
            if (preg_match('/^cosm#(\d+)$/', $ref, $m) && isset($names['cosm'][(int)$m[1]])) {
                return $names['cosm'][(int)$m[1]];
            }
            if (preg_match('/^set#(\d+)$/', $ref, $m) && isset($names['set'][(int)$m[1]])) {
                return 'Set ' . $names['set'][(int)$m[1]];
            }
            return null;

        case 'shop_godos_item':
            if (preg_match('/^item#(\d+)$/', $ref, $m) && isset($names['item'][(int)$m[1]])) {
                return $names['item'][(int)$m[1]];
            }
            if (preg_match('/^Acquisto negozio frammenti: (.+)$/u', $note, $m)) {
                return $m[1];
            }
            return null;

        case 'shop_purchase':
            $method = str_contains($note, 'PayPal') ? 'PayPal' : (str_contains($note, 'Stripe') ? 'Stripe' : '');
            $bonus = str_contains($note, 'bonus x2') ? ($en ? 'first purchase bonus ×2' : 'bonus primo acquisto ×2') : '';
            $parts = array_filter([$method, $bonus]);
            return $parts ? implode(' · ', $parts) : null;

        case 'premium_bonus':
            if (preg_match('/regalato da (.+?) \(/u', $note, $m) && trim($m[1]) !== '') {
                return ($en ? 'gift from ' : 'regalo di ') . trim($m[1]);
            }
            if (str_contains($note, 'dallo staff')) {
                return $en ? 'from the staff' : 'dallo staff';
            }
            if (str_contains($note, 'PayPal')) {
                return 'PayPal';
            }
            if (str_contains($note, 'Stripe')) {
                return 'Stripe';
            }
            return null;

        case 'currency_convert':
            if (preg_match('/^Conversione in (\d+) Godo Shards$/u', $note, $m)) {
                return ($en ? 'into ' : 'in ') . wallet_format_number((int)$m[1], $lang) . ' Godo Shards';
            }
            if (preg_match('/^Convertiti da (\d+) Godos$/u', $note, $m)) {
                return ($en ? 'from ' : 'da ') . wallet_format_number((int)$m[1], $lang) . ' Godos';
            }
            if (preg_match('/^Conversione doppioni in frammenti \((\d+) personaggi\)$/u', $note, $m)) {
                return $en ? 'duplicates of ' . $m[1] . ' characters' : 'doppioni di ' . $m[1] . ' personaggi';
            }
            return null;

        case 'bot_daily':
            if (preg_match('/streak (\d+)(, \+(\d+) bonus 7g)?/u', $note, $m)) {
                $text = ($en ? 'streak ' : 'serie ') . $m[1];
                if (!empty($m[3])) {
                    $text .= $en ? ' · weekly bonus' : ' · bonus settimana';
                }
                return $text;
            }
            return null;

        case 'gacha_event_cashback':
            if (preg_match('/^Cashback (\d+)% · evento (.+)$/u', $note, $m)) {
                return $m[1] . '% · ' . $m[2];
            }
            return null;

        case 'gacha_event_bonus':
            if (preg_match('/evento (.+)$/u', $note, $m)) {
                return $m[1];
            }
            return null;

        case 'duel_season':
            // Riferimento «tipo:chiave»: tower:5 e' il quinto piano della Torre.
            if (preg_match('/^tower:(\d+)$/', $ref, $m)) {
                return ($en ? 'Tower · floor ' : 'Torre · piano ') . $m[1];
            }
            if (preg_match('/^([a-z_]+):/', $ref, $m) || preg_match('/^Premio Duelli \((.+)\)$/u', $note, $m)) {
                return wallet_duel_kind($m[1], $lang);
            }
            return null;

        case 'godo_game':
            // Riferimento «tipo:mano» (includes/godo/finish.php): win:12 e' la vittoria della mano 12.
            if (preg_match('/^(win|play):\d+$/', $ref, $m)) {
                return $m[1] === 'win' ? ($en ? 'win' : 'vittoria') : ($en ? 'game played' : 'partita giocata');
            }
            return null;

        case 'admin_adjust':
            // La nota la scrive lo staff per l'utente (il pannello lo dice);
            // il nome di chi l'ha scritta resta fuori.
            $clean = trim((string)preg_replace('/\s*\(da [^()]*\)\s*$/u', '', $note));
            if ($clean === '' || preg_match('/^Operazione (add|subtract|set)$/', $clean)) {
                return null;
            }
            return $clean;

        case 'inbox_reward':
        case 'premium_daily':
        case 'bot_activity':
            return null;

        default:
            return $note !== '' ? $note : null;
    }
}

/** Dove porta una riga, quando c'e' un posto sensato. */
function wallet_row_link(array $row, string $lang): ?string
{
    $base = '/' . ($lang === 'en' ? 'en' : 'it') . '/';

    return match ((string)$row['source']) {
        'inbox_reward' => $base . 'inbox',
        'gacha_pull', 'gacha_multi' => $base . 'lootbox',
        'mission_claim' => $base . 'missions',
        'achievement' => $base . 'achievements',
        'godo_game' => $base . 'godo',
        default => null,
    };
}

/**
 * Titolo e testo di un ticket su un movimento (/supporto?movimento=123):
 * chi apre il ticket trova gia' scritti i dati del registro e aggiunge solo
 * cosa non torna; lo staff sa subito di quale riga si parla.
 *
 * @return array{title: string, message: string}
 */
function wallet_ticket_prefill(array $movement, string $lang = 'it'): array
{
    $en = $lang === 'en';
    $currencies = [
        'godos' => 'Godos',
        'shards' => 'Godo Shards',
        'frammenti' => $en ? 'Fragments' : 'Frammenti',
    ];
    $currency = $currencies[$movement['currency']] ?? 'Godos';
    $amount = ($movement['delta'] > 0 ? '+' : '−') . wallet_format_number(abs((int)$movement['delta']), $lang) . ' ' . $currency;
    $ref = 'L' . (int)$movement['id'];
    $cause = $movement['label'] . ($movement['detail'] ? ' (' . $movement['detail'] . ')' : '');
    $when = date($en ? 'M j, Y' : 'd/m/Y', strtotime((string)$movement['day'])) . ' ' . $movement['time'];

    $lines = [
        ($en ? '- Movement: ' : '- Movimento: ') . $ref,
        ($en ? '- Date: ' : '- Data: ') . $when,
        ($en ? '- Reason: ' : '- Causale: ') . $cause,
        ($en ? '- Amount: ' : '- Importo: ') . $amount,
    ];
    if ($movement['balance_after'] !== null) {
        $lines[] = ($en ? '- Balance after: ' : '- Saldo dopo: ') . wallet_format_number((int)$movement['balance_after'], $lang);
    }

    return [
        'title' => ($en ? 'Wallet movement ' : 'Movimento ') . $ref . ': ' . $movement['label'] . ' ' . $amount,
        'message' => ($en ? "I have a question about this movement in my wallet:\n\n" : "Ho un dubbio su questo movimento del mio portafoglio:\n\n")
            . implode("\n", $lines)
            . ($en ? "\n\nWhat doesn't add up: " : "\n\nCosa non torna: "),
    ];
}

function wallet_duel_kind(string $kind, string $lang): string
{
    $en = $lang === 'en';
    $map = [
        'season' => ['fine stagione', 'season end'],
        'daily_ch' => ['sfida del giorno', 'daily challenge'],
        'daily_win' => ['prima vittoria del giorno', 'first win of the day'],
        'tower' => ['Torre', 'Tower'],
    ];
    if (isset($map[$kind])) {
        return $map[$kind][$en ? 1 : 0];
    }
    return str_replace('_', ' ', $kind);
}

function wallet_format_number(int $value, string $lang): string
{
    return $lang === 'en' ? number_format($value, 0, '.', ',') : number_format($value, 0, ',', '.');
}
