<?php
/**
 * Cripsum™ — API Missioni: CLAIM
 * Riscatta la ricompensa di una missione completata.
 * Aggiunge i punti in utenti.soldi.
 * Protezione anti-doppio-claim server-side.
 *
 * Endpoint : POST /api/missions/claim.php
 * Auth     : sessione PHP (isLoggedIn()) + token CSRF (header X-CSRF-Token)
 * Body     : JSON { "user_mission_id": int }
 * Response : JSON
 */

require_once '../../config/session_init.php';
require_once '../../config/database.php';
require_once '../../includes/functions.php';
require_once '../../includes/stats_tracker.php';
require_once '../../includes/mission_tracker.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// ── Auth ──────────────────────────────────────────────────────
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Non autenticato', 'code' => 'UNAUTHENTICATED']);
    exit();
}

// ── Solo POST ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Metodo non consentito']);
    exit();
}

if (!isset($mysqli) || !($mysqli instanceof mysqli)) {
    http_response_code(500);
    echo json_encode(['error' => 'Database non disponibile']);
    exit();
}

$mysqli->set_charset('utf8mb4');
$userId = (int)$_SESSION['user_id'];
checkBan($mysqli);

// ── Leggi body JSON ──────────────────────────────────────────
$body = file_get_contents('php://input');
$payload = json_decode($body, true);

if (!is_array($payload)) {
    $payload = [];
}

// ── CSRF ─────────────────────────────────────────────────────
$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($payload['csrf_token'] ?? null);
if (!csrf_validate(is_string($csrf) ? $csrf : null)) {
    http_response_code(419);
    echo json_encode(['error' => 'Sessione scaduta. Ricarica la pagina.', 'code' => 'CSRF_FAILED']);
    exit();
}

$userMissionId = isset($payload['user_mission_id']) ? (int)$payload['user_mission_id'] : 0;

if ($userMissionId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Parametro mancante o non valido: user_mission_id']);
    exit();
}

// ── Transazione atomica: verifica + claim + punti ────────────
$mysqli->begin_transaction();

try {
    // 1. Leggi la missione con lock esclusivo (anti-race-condition)
    $stmt = $mysqli->prepare("
        SELECT
            um.id,
            um.user_id,
            um.completata,
            um.riscattata,
            m.punti_reward,
            m.titolo,
            m.slug,
            u.is_premium
        FROM user_missions um
        JOIN missions m ON m.id = um.mission_id
        JOIN utenti u ON u.id = um.user_id
        WHERE um.id = ?
        FOR UPDATE
    ");
    $stmt->bind_param('i', $userMissionId);
    $stmt->execute();
    $result  = $stmt->get_result();
    $mission = $result->fetch_assoc();
    $stmt->close();

    // ── Validazioni ───────────────────────────────────────────

    // La missione esiste?
    if (!$mission) {
        $mysqli->rollback();
        http_response_code(404);
        echo json_encode(['error' => 'Missione non trovata', 'code' => 'NOT_FOUND']);
        exit();
    }

    // Appartiene all'utente loggato?
    if ((int)$mission['user_id'] !== $userId) {
        $mysqli->rollback();
        http_response_code(403);
        echo json_encode(['error' => 'Accesso negato', 'code' => 'FORBIDDEN']);
        exit();
    }

    // È completata?
    if ((int)$mission['completata'] !== 1) {
        $mysqli->rollback();
        http_response_code(409);
        echo json_encode(['error' => 'Missione non ancora completata', 'code' => 'NOT_COMPLETED']);
        exit();
    }

    // Non è già stata riscattata?
    if ((int)$mission['riscattata'] === 1) {
        $mysqli->rollback();
        http_response_code(409);
        echo json_encode(['error' => 'Ricompensa già riscattata', 'code' => 'ALREADY_CLAIMED']);
        exit();
    }

    $punti = (int)$mission['punti_reward'];
    if ((int)($mission['is_premium'] ?? 0) === 1) {
        $punti *= 2;
    }

    // 2. Segna come riscattata
    $updateMission = $mysqli->prepare("
        UPDATE user_missions
        SET riscattata = 1, claimed_at = NOW()
        WHERE id = ? AND riscattata = 0
    ");
    $updateMission->bind_param('i', $userMissionId);
    $updateMission->execute();

    // Controlla che l'UPDATE abbia effettivamente modificato 1 riga
    // (ulteriore protezione contro race condition doppio-click)
    if ($updateMission->affected_rows !== 1) {
        $updateMission->close();
        $mysqli->rollback();
        http_response_code(409);
        echo json_encode(['error' => 'Ricompensa già riscattata (concorrenza)', 'code' => 'ALREADY_CLAIMED']);
        exit();
    }
    $updateMission->close();

    // 3. Aggiungi i punti all'utente
    $updatePoints = $mysqli->prepare("
        UPDATE utenti SET soldi = soldi + ? WHERE id = ?
    ");
    $updatePoints->bind_param('ii', $punti, $userId);
    $updatePoints->execute();
    $updatePoints->close();

    // 4. Leggi il nuovo totale punti
    $stmtPunti = $mysqli->prepare("SELECT soldi FROM utenti WHERE id = ?");
    $stmtPunti->bind_param('i', $userId);
    $stmtPunti->execute();
    $resultPunti  = $stmtPunti->get_result();
    $userRow      = $resultPunti->fetch_assoc();
    $stmtPunti->close();
    $nuovoTotale  = (int)($userRow['soldi'] ?? 0);

    $mysqli->commit();

    // Audit valuta: accredito Godos da missione
    if ($punti > 0) {
        if (!function_exists('cripsum_log_currency')) {
            require_once __DIR__ . '/../../includes/user_audit.php';
        }
        $mRef = !empty($mission['mission_id']) ? 'mission#' . (int)$mission['mission_id'] : 'um#' . $userMissionId;
        $mNote = (string)($mission['titolo'] ?? $mission['codice'] ?? 'Missione completata');
        if ((int)($mission['is_premium'] ?? 0) === 1) {
            $mNote .= ' (x2 Premium)';
        }
        cripsum_log_currency($mysqli, $userId, 'godos', $punti, 'mission_claim', $mRef, $mNote, $nuovoTotale - $punti, $nuovoTotale);
    }

    // Statistiche Rewind: la missione è completata e riscattata.
    try {
        stats_track_many($mysqli, $userId, [
            "missions_claimed" => 1,
            "godos_earned"     => $punti,
        ]);

        // «Riscatta 3 ricompense» è a sua volta una missione. Non si innesca
        // da sola: il tracker aggiorna solo le missioni non ancora riscattate,
        // quindi quella appena incassata qui sopra è già fuori dal giro.
        trackMissionProgress($mysqli, $userId, 'claim_mission');

        // Achievement «completa N missioni»: il conto lo rifà il motore.
        require_once __DIR__ . '/../../includes/achievements.php';
        ach_sync($mysqli, $userId, ['missions']);
    } catch (Throwable $trackErr) {
        error_log("[Stats missions/claim] " . $trackErr->getMessage());
    }

    // ── Risposta successo ─────────────────────────────────────
    echo json_encode([
        'success'      => true,
        'punti_earned' => $punti,
        'nuovo_totale' => $nuovoTotale,
        'missione'     => $mission['titolo'],
        'slug'         => $mission['slug'],
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    $mysqli->rollback();
    error_log('[API missions/claim] User ' . $userId . ' — ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Errore interno', 'code' => 'INTERNAL_ERROR']);
}
