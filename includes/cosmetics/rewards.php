<?php

declare(strict_types=1);

/**
 * Shop Godos — i titoli-impresa (gruppo «esclusivo», decisione D5): non si
 * comprano, si guadagnano. La regola sta in cosmetic_items.unlock_rule.
 *
 * Per ogni regola:
 *   - chi la soddisfa adesso, con una query sola (anche per tutti insieme:
 *     vale per chi l'impresa l'ha fatta prima che lo shop esistesse);
 *   - come si ottiene, in due lingue, e quanto manca a una persona (lo shop
 *     lo scrive sulla tessera e nella finestra del pezzo);
 * cosm_rewards_sync() da' il pezzo a chi l'ha meritato (user_cosmetics, fonte
 * «premio») e manda un avviso nella posta.
 *
 * Si chiama aprendo lo shop (per chi lo apre), dove l'impresa succede (Torre
 * al piano 100, pull della Lootbox, fine stagione dei Duelli), dal pannello
 * («Assegna adesso») e quando lo shop si apre a tutti. A shop chiuso si
 * assegnano solo allo staff: gli altri li ricevono all'apertura, con l'avviso.
 * Non lancia mai: un errore qui non deve fermare una pull o una partita.
 */

require_once __DIR__ . '/purchase.php';

const COSM_REWARD_RULES = ['torre_100', 'theone', 'stagione_campione', 'collezione_100',
    // GODO!: le sleeve esclusive (godo_player_stats, includes/godo/finish.php).
    'godo_primo', 'godo_spietato', 'godo_catena', 'godo_limite', 'godo_otto', 'godo_intoccabile', 'godo_falco', 'godo_leggenda'];

/** Le regole di GODO!: [regola => [condizione SQL su godo_player_stats, colonna del progresso, soglia]]. */
const COSM_GODO_RULES = [
    'godo_primo' => ['wins >= 1', 'wins', 1],
    'godo_spietato' => ['wins_ruthless >= 10', 'wins_ruthless', 10],
    'godo_catena' => ['max_chain >= 12', 'max_chain', 12],
    'godo_limite' => ['survivor_wins >= 1', 'survivor_wins', 1],
    'godo_otto' => ['big_table_wins >= 1', 'big_table_wins', 1],
    'godo_intoccabile' => ['clean_wins >= 1', 'clean_wins', 1],
    'godo_falco' => ['catches >= 5', 'catches', 5],
    'godo_leggenda' => ['(wins >= 100 OR best_streak >= 5)', 'wins', 100],
];

/** Il piano in cima alla Torre dei Duelli (DUEL_TOWER_FLOORS, se la Torre e' caricata). */
function cosm_reward_tower_top(): int
{
    return defined('DUEL_TOWER_FLOORS') ? (int)DUEL_TOWER_FLOORS : 100;
}

/**
 * Come si ottiene: ['how' => frase intera, 'short' => due o tre parole per la
 * tessera, 'link' => dove si fa, 'cta' => testo del link, 'done' => la frase dell'avviso].
 */
function cosm_reward_how(string $rule, string $lang): ?array
{
    $en = $lang === 'en';
    $top = cosm_reward_tower_top();
    $defs = [
        'torre_100' => [
            ['Batti il piano ' . $top . ' della Torre dei Duelli.', 'Beat floor ' . $top . ' of the Duels Tower.'],
            ['Torre, piano ' . $top, 'Tower floor ' . $top], 'duelli/torre', ['Vai alla Torre', 'Go to the Tower'],
            ['Hai battuto il piano ' . $top . ' della Torre dei Duelli.', 'You beat floor ' . $top . ' of the Duels Tower.'],
        ],
        'theone' => [
            ['Trova un personaggio The One nella Lootbox.', 'Pull a The One character in the Lootbox.'],
            ['Una pull The One', 'A The One pull'], 'lootbox', ['Vai alla Lootbox', 'Go to the Lootbox'],
            ['Hai trovato un personaggio The One nella Lootbox.', 'You pulled a The One character in the Lootbox.'],
        ],
        'stagione_campione' => [
            ['Chiudi una stagione dei Duelli in fascia Campione o Leggenda (conta il punteggio più alto raggiunto).', 'Finish a Duels season in Champion or Legend (your peak rating counts).'],
            ['Stagione da Campione', 'Champion season'], 'duelli/stagione', ['Vai alla stagione', 'Go to the season'],
            ['Hai chiuso una stagione dei Duelli in fascia Campione o Leggenda.', 'You finished a Duels season in Champion or Legend.'],
        ],
        'collezione_100' => [
            ['Trova tutti i personaggi della Lootbox (quelli nascosti dal catalogo non contano).', 'Find every Lootbox character (the ones hidden from the catalogue do not count).'],
            ['Collezione completa', 'Full collection'], 'inventario', ['Vai all\'inventario', 'Go to your inventory'],
            ['Hai trovato tutti i personaggi della Lootbox.', 'You found every Lootbox character.'],
        ],
    ];
    $g = static fn(string $it, string $en, string $sit, string $sen, string $dit, string $den): array => [[$it, $en], [$sit, $sen], 'godo', ['Gioca a GODO!', 'Play GODO!'], [$dit, $den]];
    $defs += [
        'godo_primo' => $g('Vinci la tua prima partita a GODO! contro altre persone.', 'Win your first GODO! game against other people.', 'Prima vittoria', 'First win',
            'Hai vinto la tua prima partita a GODO!.', 'You won your first GODO! game.'),
        'godo_spietato' => $g('Vinci 10 partite a GODO! in modalità Spietata.', 'Win 10 GODO! games in Ruthless mode.', '10 Spietate', '10 Ruthless wins',
            'Hai vinto 10 partite Spietate a GODO!.', 'You won 10 Ruthless GODO! games.'),
        'godo_catena' => $g('Porta un cumulo di carte pesca a +12 o più.', 'Push a draw stack to +12 or more.', 'Cumulo +12', '+12 stack',
            'Hai portato un cumulo a +12 o più.', 'You pushed a stack to +12 or more.'),
        'godo_limite' => $g('Vinci una Spietata dopo aver avuto 20 carte o più in mano.', 'Win a Ruthless game after holding 20 or more cards.', 'Rimonta da 20', 'Comeback from 20',
            'Hai vinto una Spietata dopo aver avuto 20 carte in mano.', 'You won a Ruthless game after holding 20 cards.'),
        'godo_otto' => $g('Vinci una partita a un tavolo con almeno 6 persone.', 'Win a game at a table with at least 6 people.', 'Tavolo da 6+', 'Table of 6+',
            'Hai vinto a un tavolo con almeno 6 persone.', 'You won at a table with at least 6 people.'),
        'godo_intoccabile' => $g('Vinci senza pescare una carta per colpa degli altri.', 'Win without drawing a single card because of someone else.', 'Vittoria pulita', 'Clean win',
            'Hai vinto senza pescare per colpa degli altri.', 'You won without drawing because of anyone else.'),
        'godo_falco' => $g('Becca 5 giocatori che non hanno chiamato GODO!.', 'Catch 5 players who did not call GODO!.', '5 BECCATO!', '5 catches',
            'Hai beccato 5 giocatori senza GODO!.', 'You caught 5 players without GODO!.'),
        'godo_leggenda' => $g('Vinci 100 partite a GODO!, oppure 5 di fila contro altre persone.', 'Win 100 GODO! games, or 5 in a row against other people.', '100 vittorie', '100 wins',
            'Sei una leggenda del tavolo di GODO!.', 'You are a GODO! table legend.'),
    ];
    if (!isset($defs[$rule])) {
        return null;
    }
    [$how, $short, $path, $cta, $done] = $defs[$rule];
    $k = $en ? 1 : 0;
    return ['how' => $how[$k], 'short' => $short[$k], 'link' => '/' . ($en ? 'en' : 'it') . '/' . $path, 'cta' => $cta[$k], 'done' => $done[$k]];
}

/** I personaggi da trovare per la collezione completa (come gli achievement). */
function cosm_reward_collection_total(mysqli $mysqli): int
{
    if (!auth_table_exists($mysqli, 'personaggi')) {
        return 0;
    }
    $row = auth_column_exists($mysqli, 'personaggi', 'catalogo')
        ? cosm_row($mysqli, "SELECT COUNT(*) AS n FROM personaggi WHERE catalogo <> 'nascosto'")
        : cosm_row($mysqli, 'SELECT COUNT(*) AS n FROM personaggi');
    return (int)($row['n'] ?? 0);
}

/**
 * Chi soddisfa la regola adesso: elenco di id. Con $userId guarda solo lui.
 * Le tabelle che mancano (Torre non installata...) danno un elenco vuoto.
 */
function cosm_reward_qualifiers(mysqli $mysqli, string $rule, ?int $userId = null): array
{
    $one = $userId !== null;
    $rows = [];
    switch ($rule) {
        case 'torre_100':
            if (!auth_table_exists($mysqli, 'game_tower_progress')) {
                return [];
            }
            $sql = 'SELECT user_id AS u FROM game_tower_progress WHERE best_floor >= ?' . ($one ? ' AND user_id = ?' : '');
            $rows = cosm_rows($mysqli, $sql, $one ? 'ii' : 'i', $one ? [cosm_reward_tower_top(), $userId] : [cosm_reward_tower_top()]);
            break;
        case 'theone':
            if (!auth_table_exists($mysqli, 'utenti_personaggi') || !auth_table_exists($mysqli, 'personaggi')) {
                return [];
            }
            $sql = "SELECT DISTINCT up.utente_id AS u FROM utenti_personaggi up JOIN personaggi p ON p.id = up.personaggio_id
                WHERE LOWER(REPLACE(p.`rarità`, ' ', '')) IN ('theone', 'one')" . ($one ? ' AND up.utente_id = ?' : '');
            $rows = cosm_rows($mysqli, $sql, $one ? 'i' : '', $one ? [$userId] : []);
            break;
        case 'stagione_campione':
            if (!auth_table_exists($mysqli, 'game_season_ratings') || !auth_table_exists($mysqli, 'game_seasons')) {
                return [];
            }
            $sql = "SELECT DISTINCT r.user_id AS u FROM game_season_ratings r JOIN game_seasons s ON s.id = r.season_id
                WHERE s.status = 'closed' AND r.tier IN ('campione', 'leggenda')" . ($one ? ' AND r.user_id = ?' : '');
            $rows = cosm_rows($mysqli, $sql, $one ? 'i' : '', $one ? [$userId] : []);
            break;
        case 'collezione_100':
            $total = cosm_reward_collection_total($mysqli);
            if ($total <= 0 || !auth_table_exists($mysqli, 'utenti_personaggi')) {
                return [];
            }
            $hidden = auth_column_exists($mysqli, 'personaggi', 'catalogo') ? " AND p.catalogo <> 'nascosto'" : '';
            $sql = 'SELECT up.utente_id AS u FROM utenti_personaggi up JOIN personaggi p ON p.id = up.personaggio_id' . $hidden
                . ($one ? ' WHERE up.utente_id = ?' : '') . ' GROUP BY up.utente_id HAVING COUNT(DISTINCT up.personaggio_id) >= ?';
            $rows = cosm_rows($mysqli, $sql, $one ? 'ii' : 'i', $one ? [$userId, $total] : [$total]);
            break;
        default:
            if (!isset(COSM_GODO_RULES[$rule]) || !auth_table_exists($mysqli, 'godo_player_stats')) {
                return [];
            }
            $sql = 'SELECT user_id AS u FROM godo_player_stats WHERE ' . COSM_GODO_RULES[$rule][0] . ($one ? ' AND user_id = ?' : '');
            $rows = cosm_rows($mysqli, $sql, $one ? 'i' : '', $one ? [$userId] : []);
    }
    return array_values(array_unique(array_map(static fn(array $r): int => (int)$r['u'], $rows)));
}

/**
 * Quanto manca a una persona: ['have' => n, 'need' => n, 'text' => frase].
 */
function cosm_reward_progress(mysqli $mysqli, string $rule, int $userId, string $lang): ?array
{
    $en = $lang === 'en';
    $num = static fn(int $n): string => number_format($n, 0, ',', $en ? ',' : '.');
    try {
        switch ($rule) {
            case 'torre_100':
                $top = cosm_reward_tower_top();
                $best = auth_table_exists($mysqli, 'game_tower_progress')
                    ? (int)(cosm_row($mysqli, 'SELECT best_floor FROM game_tower_progress WHERE user_id = ?', 'i', [$userId])['best_floor'] ?? 0) : 0;
                return ['have' => min($best, $top), 'need' => $top, 'text' => $best > 0
                    ? ($en ? "Your highest floor: $best of $top." : "Il tuo piano più alto: $best di $top.")
                    : ($en ? 'You have not beaten a floor yet.' : 'Non hai ancora superato un piano.')];
            case 'theone':
                $n = count(cosm_reward_qualifiers($mysqli, 'theone', $userId));
                return ['have' => $n, 'need' => 1, 'text' => $n ? ($en ? 'You found one.' : 'Ne hai trovato uno.') : ($en ? 'You have not found one yet.' : 'Non ne hai ancora trovato uno.')];
            case 'stagione_campione':
                $best = null;
                if (auth_table_exists($mysqli, 'game_season_ratings') && auth_table_exists($mysqli, 'game_seasons')) {
                    $order = ['bronzo' => 1, 'argento' => 2, 'oro' => 3, 'diamante' => 4, 'campione' => 5, 'leggenda' => 6];
                    foreach (cosm_rows($mysqli, "SELECT r.tier FROM game_season_ratings r JOIN game_seasons s ON s.id = r.season_id
                        WHERE s.status = 'closed' AND r.user_id = ? AND r.tier IS NOT NULL", 'i', [$userId]) as $row) {
                        $tier = (string)$row['tier'];
                        if (isset($order[$tier]) && ($best === null || $order[$tier] > $order[$best])) {
                            $best = $tier;
                        }
                    }
                }
                $names = ['bronzo' => ['Bronzo', 'Bronze'], 'argento' => ['Argento', 'Silver'], 'oro' => ['Oro', 'Gold'], 'diamante' => ['Diamante', 'Diamond'],
                    'campione' => ['Campione', 'Champion'], 'leggenda' => ['Leggenda', 'Legend']];
                $done = in_array($best, ['campione', 'leggenda'], true);
                return ['have' => $done ? 1 : 0, 'need' => 1, 'text' => $best !== null
                    ? ($en ? 'Your best finished season: ' . $names[$best][1] . '.' : 'La tua stagione chiusa migliore: ' . $names[$best][0] . '.')
                    : ($en ? 'You have not finished a season in the ranking yet.' : 'Non hai ancora chiuso una stagione in classifica.')];
            case 'collezione_100':
                $total = cosm_reward_collection_total($mysqli);
                $have = 0;
                if ($total > 0) {
                    $hidden = auth_column_exists($mysqli, 'personaggi', 'catalogo') ? " AND p.catalogo <> 'nascosto'" : '';
                    $have = (int)(cosm_row($mysqli, 'SELECT COUNT(DISTINCT up.personaggio_id) AS n FROM utenti_personaggi up JOIN personaggi p ON p.id = up.personaggio_id
                        WHERE up.utente_id = ?' . $hidden, 'i', [$userId])['n'] ?? 0);
                }
                return ['have' => min($have, $total), 'need' => $total, 'text' => $en ? 'You have ' . $num($have) . ' of ' . $num($total) . '.' : 'Ne hai ' . $num($have) . ' su ' . $num($total) . '.'];
            default:
                if (!isset(COSM_GODO_RULES[$rule])) {
                    break;
                }
                [, $col, $need] = COSM_GODO_RULES[$rule];
                $row = auth_table_exists($mysqli, 'godo_player_stats')
                    ? cosm_row($mysqli, "SELECT `$col` AS v, best_streak AS s FROM godo_player_stats WHERE user_id = ?", 'i', [$userId]) : null;
                $have = (int)($row['v'] ?? 0);
                if ($rule === 'godo_leggenda' && (int)($row['s'] ?? 0) >= 5) {
                    $have = $need;
                }
                return ['have' => min($have, $need), 'need' => $need, 'text' => $en ? 'You have ' . $num($have) . ' of ' . $num($need) . '.' : 'Sei a ' . $num($have) . ' su ' . $num($need) . '.'];
        }
    } catch (Throwable $e) {
        error_log('[cosm] progresso ' . $rule . ': ' . $e->getMessage());
    }
    return null;
}

/** I titoli-impresa del catalogo: [regola => riga di cosmetic_items]. Solo quelli attivi e non archiviati. */
function cosm_reward_items(mysqli $mysqli, ?array $rules = null): array
{
    $out = [];
    foreach (cosm_rows($mysqli, "SELECT id, unlock_rule, name_it, name_en FROM cosmetic_items
        WHERE pool = 'esclusivo' AND unlock_rule IS NOT NULL AND active = 1 AND archived_at IS NULL ORDER BY id ASC") as $row) {
        $rule = (string)$row['unlock_rule'];
        if (in_array($rule, COSM_REWARD_RULES, true) && ($rules === null || in_array($rule, $rules, true)) && !isset($out[$rule])) {
            $out[$rule] = $row;
        }
    }
    return $out;
}

/**
 * Da' i titoli-impresa a chi li ha meritati e non li ha ancora. $userId null
 * = tutti. Restituisce i nuovi: [[user_id, item_id, regola], ...]. Con
 * $notify manda l'avviso nella posta a ognuno dei nuovi.
 */
function cosm_rewards_sync(?mysqli $mysqli, ?int $userId = null, ?array $rules = null, bool $notify = true): array
{
    if (!$mysqli instanceof mysqli) {
        return [];
    }
    $granted = [];
    try {
        if (!auth_table_exists($mysqli, 'user_cosmetics') || !auth_table_exists($mysqli, 'cosmetic_items')) {
            return [];
        }
        $open = cosm_shop_open_light($mysqli);
        if (!$open && $userId !== null) {
            // A shop chiuso solo lo staff: gli altri li ricevono all'apertura.
            $role = cosm_row($mysqli, 'SELECT ruolo FROM utenti WHERE id = ? LIMIT 1', 'i', [$userId]);
            if (!$role || !cosm_is_staff((string)$role['ruolo'])) {
                return [];
            }
        }
        foreach (cosm_reward_items($mysqli, $rules) as $rule => $item) {
            $who = cosm_reward_qualifiers($mysqli, $rule, $userId);
            if (!$who) {
                continue;
            }
            if (!$open && $userId === null) {
                $marks = implode(',', array_fill(0, count($who), '?'));
                $who = array_map(static fn(array $r): int => (int)$r['id'], cosm_rows($mysqli,
                    "SELECT id FROM utenti WHERE ruolo IN ('admin', 'owner') AND id IN ($marks)", str_repeat('i', count($who)), $who));
            }
            foreach ($who as $uid) {
                if (cosm_exec($mysqli, "INSERT IGNORE INTO user_cosmetics (user_id, item_id, source, price_paid) VALUES (?, ?, 'premio', 0)",
                    'ii', [$uid, (int)$item['id']]) === 1) {
                    $granted[] = [$uid, (int)$item['id'], $rule];
                    if ($notify) {
                        cosm_reward_notify($mysqli, $uid, $item, $rule);
                    }
                }
            }
        }
    } catch (Throwable $e) {
        error_log('[cosm] titoli-impresa: ' . $e->getMessage());
    }
    return $granted;
}

/** L'avviso nella posta: il titolo e dove si mette. */
function cosm_reward_notify(mysqli $mysqli, int $userId, array $item, string $rule): void
{
    $it = (string)$item['name_it'];
    $en = trim((string)($item['name_en'] ?? '')) !== '' ? (string)$item['name_en'] : $it;
    $done = cosm_reward_how($rule, 'it')['done'] ?? '';
    $doneEn = cosm_reward_how($rule, 'en')['done'] ?? '';
    $titleIt = "Titolo sbloccato: «{$it}»";
    $titleEn = "Title unlocked: «{$en}»";
    $bodyIt = "{$done} Il titolo è tuo: mettilo sotto il nome dall'area «Cosmetici» dell'editor del profilo.";
    $bodyEn = "{$doneEn} The title is yours: wear it under your name from the «Cosmetics» area of the profile editor.";
    try {
        $community = __DIR__ . '/../community/community.php';
        if (is_file($community)) {
            require_once $community;
        }
        if (function_exists('cm_notify')) {
            cm_notify($mysqli, $userId, $titleIt, $titleEn, $bodyIt, $bodyEn, 'system');
        } elseif (function_exists('sendSecurityInboxMessage')) {
            sendSecurityInboxMessage($mysqli, $userId, $titleIt, $titleEn, $bodyIt, $bodyEn, 'system');
        }
    } catch (Throwable $e) {
        error_log('[cosm] avviso titolo: ' . $e->getMessage());
    }
}

/**
 * Per lo shop: come si ottiene e quanto manca, per ogni titolo-impresa.
 * [item_id => ['rule', 'how', 'short', 'link', 'cta', 'have', 'need', 'text']]
 */
function cosm_reward_cards(mysqli $mysqli, array $items, int $userId, string $lang): array
{
    $out = [];
    foreach ($items as $item) {
        $rule = (string)($item['unlock_rule'] ?? '');
        if (($item['pool'] ?? '') !== 'esclusivo' || !in_array($rule, COSM_REWARD_RULES, true)) {
            continue;
        }
        $how = cosm_reward_how($rule, $lang);
        if ($how === null) {
            continue;
        }
        unset($how['done']);
        $out[(int)$item['id']] = ['rule' => $rule] + $how +(cosm_reward_progress($mysqli, $rule, $userId, $lang) ?? ['have' => 0, 'need' => 1, 'text' => '']);
    }
    return $out;
}
