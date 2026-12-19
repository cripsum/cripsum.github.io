<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../includes/rewind_helpers.php';

/**
 * Rewind (pannello: Sito > Rewind).
 *
 * GET   le edizioni (tabella rewind_edizioni), lo stato di adesso e qualche
 *       numero: quanti l'hanno gia' guardato, quanti link pubblici.
 * POST  salva un'edizione: anno, apertura, chiusura, accesa o spenta. Solo
 *       l'owner, come la manutenzione: aprire il Rewind a tutti cambia cosa
 *       vede ogni utente del sito.
 *
 * Senza la migrazione 2026_12_19_rewind_2026.sql la tabella non c'e': il
 * sito usa le date scritte in includes/stats_tracker.php e qui si legge
 * soltanto (ready = false).
 */

$rwMe = (int)($adminUser['id'] ?? 0);
$rwCanEdit = admin_is_owner_role($adminUser['ruolo'] ?? '');

/** Le edizioni, la piu' recente prima. */
function rewind_admin_editions(mysqli $mysqli): array
{
    $out = [];
    $result = $mysqli->query('SELECT id, anno, apre_il, chiude_il, period_key, attiva, updated_at FROM rewind_edizioni ORDER BY anno DESC');
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $out[] = [
                'id' => (int)$row['id'],
                'anno' => (int)$row['anno'],
                'apre_il' => (string)$row['apre_il'],
                'chiude_il' => (string)$row['chiude_il'],
                'attiva' => (int)$row['attiva'] === 1,
                'updated_at' => $row['updated_at'],
            ];
        }
        $result->free();
    }

    return $out;
}

/** Tutto quello che il pannello mostra. */
function rewind_admin_view(mysqli $mysqli, bool $canEdit): array
{
    $ready = admin_table_exists($mysqli, 'rewind_edizioni');
    rewind_edition_rows($mysqli, true);
    $window = rewind_free_window();
    $now = time();

    $state = empty($window['start']) ? 'spento' : (!empty($window['active']) ? 'aperto' : ($now < (int)$window['start'] ? 'presto' : 'chiuso'));

    // i numeri dell'edizione di adesso (o della prossima, o dell'ultima)
    $since = !empty($window['start']) ? date('Y-m-d H:i:s', (int)$window['start']) : date('Y-m-d H:i:s', $now - 365 * 86400);
    $hasRewind = admin_table_exists($mysqli, 'user_rewind');
    $seenReady = $hasRewind && admin_column_exists($mysqli, 'user_rewind', 'seen_at');
    $stats = [
        'seen' => $seenReady ? admin_safe_count($mysqli, 'SELECT COUNT(DISTINCT utente_id) AS total FROM user_rewind WHERE seen_at >= ?', 's', [$since]) : null,
        'public' => $hasRewind ? admin_safe_count($mysqli, 'SELECT COUNT(*) AS total FROM user_rewind WHERE is_public = 1') : 0,
        'views' => $hasRewind ? admin_safe_count($mysqli, 'SELECT COALESCE(SUM(share_views), 0) AS total FROM user_rewind WHERE is_public = 1') : 0,
        'styled' => $hasRewind && admin_column_exists($mysqli, 'user_rewind', 'card_style')
            ? admin_safe_count($mysqli, 'SELECT COUNT(*) AS total FROM user_rewind WHERE card_style IS NOT NULL') : null,
    ];

    return [
        'ready' => $ready,
        'seen_ready' => $seenReady,
        'can_edit' => $canEdit,
        'editions' => $ready ? rewind_admin_editions($mysqli) : [],
        'now' => [
            'state' => $state,
            'year' => (int)($window['year'] ?? date('Y')),
            'start' => (int)($window['start'] ?? 0),
            'end' => (int)($window['end'] ?? 0),
            'label' => rewind_free_window_label('it'),
        ],
        // le date di riserva, quando la tabella non c'e'
        'fallback' => ['start' => REWIND_FREE_WINDOW_START, 'end' => REWIND_FREE_WINDOW_END],
        'stats' => $stats,
    ];
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        admin_ok(rewind_admin_view($mysqli, $rwCanEdit));
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        admin_fail('Metodo non valido.', 405);
    }
    if (!$rwCanEdit) {
        admin_fail('Solo l\'owner può cambiare le date del Rewind.', 403);
    }
    if (!admin_table_exists($mysqli, 'rewind_edizioni')) {
        admin_fail('Manca la tabella delle edizioni: applica la migrazione 2026_12_19_rewind_2026.sql.', 409);
    }

    $input = admin_input();
    $id = (int)($input['id'] ?? 0);
    $year = (int)($input['anno'] ?? 0);
    $opens = admin_parse_datetime((string)($input['apre_il'] ?? ''));
    // il modulo ha solo i minuti: chi chiude «alle 23:59» chiude alla fine di quel minuto
    $closesRaw = trim((string)($input['chiude_il'] ?? ''));
    if (preg_match('/\d{2}:\d{2}$/', $closesRaw)) {
        $closesRaw .= ':59';
    }
    $closes = admin_parse_datetime($closesRaw);
    $active = !empty($input['attiva']) ? 1 : 0;

    if ($year < 2020 || $year > 2100) {
        admin_fail('Scegli l\'anno dell\'edizione.', 422, ['field' => 'anno']);
    }
    if ($opens === null) {
        admin_fail('La data di apertura non è valida.', 422, ['field' => 'apre_il']);
    }
    if ($closes === null || strtotime($closes) <= strtotime($opens)) {
        admin_fail('La chiusura deve venire dopo l\'apertura.', 422, ['field' => 'chiude_il']);
    }
    if (strtotime($closes) - strtotime($opens) > 62 * 86400) {
        admin_fail('Un\'edizione aperta a tutti dura al massimo due mesi.', 422, ['field' => 'chiude_il']);
    }

    // un anno ha una sola edizione (chiave unica su anno)
    $other = admin_safe_count($mysqli, 'SELECT COUNT(*) AS total FROM rewind_edizioni WHERE anno = ? AND id <> ?', 'ii', [$year, $id]);
    if ($other > 0) {
        admin_fail('Esiste già un\'edizione ' . $year . '.', 422, ['field' => 'anno']);
    }

    if ($id > 0) {
        $stmt = $mysqli->prepare('UPDATE rewind_edizioni SET anno = ?, apre_il = ?, chiude_il = ?, attiva = ? WHERE id = ?');
        if (!$stmt) {
            admin_fail('Non riesco a salvare l\'edizione.', 500);
        }
        $stmt->bind_param('issii', $year, $opens, $closes, $active, $id);
    } else {
        $stmt = $mysqli->prepare("INSERT INTO rewind_edizioni (anno, apre_il, chiude_il, period_key, attiva) VALUES (?, ?, ?, 'r365', ?)");
        if (!$stmt) {
            admin_fail('Non riesco a salvare l\'edizione.', 500);
        }
        $stmt->bind_param('issi', $year, $opens, $closes, $active);
    }
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
        admin_fail('Non riesco a salvare l\'edizione.', 500);
    }

    admin_log($mysqli, $rwMe, $id > 0 ? 'rewind_edition_update' : 'rewind_edition_create', null, [
        'anno' => $year, 'apre_il' => $opens, 'chiude_il' => $closes, 'attiva' => $active,
    ]);

    admin_ok(rewind_admin_view($mysqli, $rwCanEdit) + ['saved' => $year]);
} catch (Throwable $e) {
    error_log('[admin/rewind] ' . $e->getMessage());
    admin_fail('Errore nella sezione Rewind.', 500);
}
