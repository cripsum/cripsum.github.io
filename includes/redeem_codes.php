<?php

declare(strict_types=1);

/**
 * Central catalogue for Cripsum redeem codes.
 *
 * Optional availability fields for every entry:
 * - active: false disables the code immediately.
 * - starts_at: "YYYY-MM-DD HH:MM:SS" makes it available from that moment.
 * - expires_at: "YYYY-MM-DD HH:MM:SS" makes it unavailable at that moment.
 *
 * Dates are interpreted in the Europe/Rome timezone.
 */
function cripsum_redeem_codes(): array
{
    return [
        'signortoki' => ['tipo' => 'personaggio', 'nome' => 'TOKI'],
        'cripsum' => ['tipo' => 'personaggio', 'nome' => 'CRIPSUM'],
        'peak' => ['tipo' => 'personaggio', 'nome' => 'MAOMAO'],
        'sburevole' => ['tipo' => 'personaggio', 'nome' => 'ZIO DANILO SBUREVOLE'],

        '67' => [
            'tipo' => 'punti',
            'punti' => 67,
            'descrizione' => ['it' => '+67, aura', 'en' => '+67, aura'],
            'active' => true,
        ],
        'godo' => [
            'tipo' => 'punti',
            'punti' => 1000,
            'descrizione' => ['it' => '+1000, tieni, prenditi sta multi', 'en' => '+1000, here, take these 10 pulls'],
            'active' => true,
        ],
        'nauzterrone' => [
            'tipo' => 'punti',
            'punti' => 6767,
            'descrizione' => ['it' => 'xd xd 67 xd nauz terrone', 'en' => 'xd xd 67 xd nauz terrone'],
        ],
        'update30' => [
            'tipo' => 'punti',
            'punti' => 3000,
            'descrizione' => ['it' => '+3000 punti per l\'aggiornamento!', 'en' => '+3000 points for the update!'],
            'active' => false,
        ],
        'cripsumgift' => [
            'tipo' => 'punti',
            'punti' => 500,
            'descrizione' => ['it' => '5 pull uwu', 'en' => '5 pulls uwu'],
            'active' => false,
        ],
        '5050loser' => [
            'tipo' => 'punti',
            'punti' => 5000,
            'descrizione' => [
                'it' => 'Ci dispiaceva per la tua sfiga, quindi beccati queste 50 pull.',
                'en' => 'We felt bad for your terrible luck, so take these 50 pulls',
            ],
            'active' => true,
        ],
        'sossio' => [
            'tipo' => 'punti',
            'punti' => 10067,
            'descrizione' => ['it' => 'SOSSIOHH Ecco 100 pull!', 'en' => 'SOSSIOHH Here are 100 pulls!'],
            'active' => true,
        ],
        'tunggodisreal' => [
            'tipo' => 'punti',
            'punti' => 12000,
            'descrizione' => [
                'it' => 'Tung god ti ha fatto un regalino... Ecco 120 pull!',
                'en' => 'Tung god made you a little gift... Here are 120 pulls!',
                'active' => false,
            ],
        ],
        'sonsofsparda' => [
            'tipo' => 'punti',
            'punti' => 5000,
            'descrizione' => [
                'it' => 'Dante e Vergil ti hanno regalato 50 pull!',
                'en' => 'Dante and Vergil gifted you 50 pulls!',
            ],
            'active' => false,
        ],
        'jackpot' => [
            'tipo' => 'punti',
            'punti' => 8000,
            'descrizione' => ['it' => 'Jackpot! Ecco 80 pull!', 'en' => 'Jackpot! Here are 80 pulls!'],
            'active' => false,
        ],
        'godo2' => [
            'tipo' => 'punti',
            'punti' => 1000,
            'descrizione' => ['it' => '+1000, tieni, prenditi sta multi', 'en' => '+1000, here, take these 10 pulls'],
            'active' => true,
        ],
        'update31' => [
            'tipo' => 'punti',
            'punti' => 3100,
            'descrizione' => ['it' => '+3000 punti per l\'aggiornamento!', 'en' => '+3000 points for the update!'],
            'active' => false,
        ],
        'palestine' => [
            'tipo' => 'punti',
            'punti' => 3000,
            'descrizione' => ['it' => '+30 pull da parte di netanyahu', 'en' => '+30 pulls from netanyahu'],
            'active' => false,
        ],
        'isekaiglzer' => [
            'tipo' => 'punti',
            'punti' => 1000,
            'descrizione' => ['it' => '+10 pull', 'en' => '+10 pulls'],
            'active' => false,
        ],
        'sticazziminecraftdungeonplayerzestyahhh' => [
            'tipo' => 'punti',
            'punti' => 3000,
            'descrizione' => ['it' => '+30 pull', 'en' => '+30 pulls'],
            'active' => false,
        ],
        'testscadenza' => [
            'tipo' => 'punti',
            'punti' => 100,
            'descrizione' => ['it' => 'ehm test baka', 'en' => 'ehm test baka'],
            'expires_at' => '2026-07-07 23:59:59',
            'active' => false,
        ],
        'testscaduto' => [
            'tipo' => 'punti',
            'punti' => 100,
            'descrizione' => ['it' => 'ehm test baka', 'en' => 'ehm test baka'],
            'expires_at' => '2026-07-03 23:59:59',
            'active' => false,
        ],
        'testscadenza2' => [
            'tipo' => 'punti',
            'punti' => 100,
            'descrizione' => ['it' => 'ehm test baka', 'en' => 'ehm test baka'],
            'expires_at' => '2026-07-07 23:59:59',
            'active' => false,
        ],
        'newlootboxupdate' => [
            'tipo' => 'punti',
            'punti' => 2000,
            'descrizione' => ['it' => '+2000 godos', 'en' => '+2000 godos'],
            'expires_at' => '2026-07-10 23:59:59',
            'active' => false,
        ],
        'polyesterguy' => [
            'tipo' => 'punti',
            'punti' => 2000,
            'descrizione' => ['it' => '+2000 godos', 'en' => '+2000 godos'],
            'expires_at' => '2026-07-21 14:39:36',
            'active' => false,
        ],
        'torturacazzoepalle' => [
            'tipo' => 'punti',
            'punti' => 2000,
            'descrizione' => ['it' => '+2000 godos', 'en' => '+2000 godos'],
            'expires_at' => '2026-07-21 14:39:36',
            'active' => true,
        ],
        'kurumisburrata' => [
            'tipo' => 'punti',
            'punti' => 2069,
            'descrizione' => ['it' => '+2000 godos', 'en' => '+2000 godos'],
            'expires_at' => '2026-07-21 14:39:36',
            'active' => false,
        ],
        'ohhpoppyyy' => [
            'tipo' => 'punti',
            'punti' => 4000,
            'descrizione' => ['it' => '+4000 godos', 'en' => '+4000 godos'],
            'expires_at' => '2026-08-11 17:02:01',
            'active' => true,
        ],
        'newlootboxupdate2' => [
            'tipo' => 'punti',
            'punti' => 2000,
            'descrizione' => ['it' => '+2000 godos', 'en' => '+2000 godos'],
            'expires_at' => '2026-08-11 17:02:01',
            'active' => true,
        ],
        'miao' => [
            'tipo' => 'punti',
            'punti' => 2000,
            'descrizione' => ['it' => '+2000 godos', 'en' => '+2000 godos'],
            'expires_at' => '2026-08-11 17:02:01',
            'active' => true,
        ],
        '500h' => [
            'tipo' => 'punti',
            'punti' => 500,
            'descrizione' => ['it' => 'W 500 ore', 'en' => 'W 500 hours'],
            'starts_at' => '2026-09-24 00:00:01',
            'active' => true,
        ],
        'wsossio' => [
            'tipo' => 'punti',
            'punti' => 2000,
            'descrizione' => ['it' => 'W SOSSIO W SOSSIO +2000 GODOS', 'en' => 'W SOSSIO W SOSSIO +2000 GODOS'],
            'active' => true,
        ],
        'wpoppy' => [
            'tipo' => 'punti',
            'punti' => 2000,
            'descrizione' => ['it' => 'W POPPY W POPPY +2000 GODOS', 'en' => 'W POPPY W POPPY +2000 GODOS'],
            'active' => true,
        ],
        // Aggiornamento del 22/10/2026: la Torre, i duelli nuovi, il banner di Chri Mucca.
        'muuucca' => [
            'tipo' => 'punti',
            'punti' => 2000,
            'descrizione' => ['it' => 'Muuu! +2000 Godos per il banner di Chri Mucca', 'en' => 'Moo! +2000 Godos for the Chri Mucca banner'],
            'active' => true,
        ],
        'latorre' => [
            'tipo' => 'punti',
            'punti' => 2000,
            'descrizione' => ['it' => '+2000 Godos per salire la Torre', 'en' => '+2000 Godos to climb the Tower'],
            'active' => true,
        ],
    ];
}

function cripsum_redeem_code_date(?string $value): ?DateTimeImmutable
{
    if ($value === null || trim($value) === '') {
        return null;
    }

    try {
        return new DateTimeImmutable(trim($value), new DateTimeZone('Europe/Rome'));
    } catch (Throwable $e) {
        return null;
    }
}

/** Returns active, scheduled, expired or disabled. */
function cripsum_redeem_code_status(array $entry, ?DateTimeImmutable $now = null): string
{
    if (($entry['active'] ?? true) !== true) {
        return 'disabled';
    }

    $timezone = new DateTimeZone('Europe/Rome');
    $now = $now ? $now->setTimezone($timezone) : new DateTimeImmutable('now', $timezone);
    $startsRaw = isset($entry['starts_at']) ? trim((string)$entry['starts_at']) : '';
    $expiresRaw = isset($entry['expires_at']) ? trim((string)$entry['expires_at']) : '';
    $startsAt = cripsum_redeem_code_date($startsRaw !== '' ? $startsRaw : null);
    $expiresAt = cripsum_redeem_code_date($expiresRaw !== '' ? $expiresRaw : null);

    // A typo in a configured date must never leave a code active forever.
    if (($startsRaw !== '' && !$startsAt) || ($expiresRaw !== '' && !$expiresAt)) {
        return 'disabled';
    }

    if ($startsAt && $now < $startsAt) {
        return 'scheduled';
    }
    if ($expiresAt && $now >= $expiresAt) {
        return 'expired';
    }

    return 'active';
}

function cripsum_redeem_code_is_available(array $entry, ?DateTimeImmutable $now = null): bool
{
    return cripsum_redeem_code_status($entry, $now) === 'active';
}

/**
 * Messaggi di errore del riscatto, nella lingua richiesta.
 *
 * @return array<string, string>
 */
function cripsum_redeem_code_messages(string $lang = 'it'): array
{
    $lang = $lang === 'en' ? 'en' : 'it';

    return [
        'it' => [
            'err_invalid'      => 'Codice non valido, skill issue!',
            'err_expired'      => 'Questo codice è scaduto.',
            'err_unavailable'  => 'Questo codice non è disponibile al momento.',
            'err_already_used' => 'Codice già riscattato!',
            'err_char_missing' => 'Personaggio non trovato nel database.',
            'err_char_owned'   => 'Hai già questo personaggio!',
            'err_bad_config'   => 'Codice non configurato correttamente.',
            'err_unknown_type' => 'Tipo codice non riconosciuto.',
            'err_db'           => 'Errore del database, riprova più tardi.',
            'pts_suffix'       => 'punti',
        ],
        'en' => [
            'err_invalid'      => 'Invalid code, skill issue!',
            'err_expired'      => 'This code has expired.',
            'err_unavailable'  => 'This code is not available right now.',
            'err_already_used' => 'Code already redeemed!',
            'err_char_missing' => 'Character not found in the database.',
            'err_char_owned'   => 'You already have this character!',
            'err_bad_config'   => 'Code is not configured correctly.',
            'err_unknown_type' => 'Unknown code type.',
            'err_db'           => 'Database error, please try again later.',
            'pts_suffix'       => 'points',
        ],
    ][$lang];
}

/**
 * Riscatta un codice per un utente.
 *
 * Logica condivisa fra il riscatto dal sito (api/api_redeem_code.php, con
 * sessione e CSRF) e quello dal bot Discord (api/bot/redeem_code.php, con
 * chiave condivisa): l'autenticazione resta al chiamante, qui c'e' solo
 * l'effetto sul database. Il valore restituito e' gia' la risposta JSON.
 *
 * @return array<string, mixed>
 */
function cripsum_redeem_code_apply(mysqli $mysqli, int $userId, string $code, string $lang = 'it'): array
{
    $lang = $lang === 'en' ? 'en' : 'it';
    $t = cripsum_redeem_code_messages($lang);
    $code = strtolower(trim($code));

    if ($code === '' || $userId <= 0) {
        return ['status' => 'error', 'message' => $t['err_invalid']];
    }

    $codici = cripsum_redeem_codes();
    if (!isset($codici[$code])) {
        return ['status' => 'error', 'message' => $t['err_invalid']];
    }

    $entry = $codici[$code];
    $codeStatus = cripsum_redeem_code_status($entry);
    if ($codeStatus !== 'active') {
        return [
            'status' => 'error',
            'message' => $codeStatus === 'expired' ? $t['err_expired'] : $t['err_unavailable'],
            'code' => strtoupper($codeStatus),
        ];
    }

    // Un riscatto alla volta per account. Il controllo "gia' riscattato" e
    // l'accredito erano query separate senza transazione: due richieste
    // partite insieme (due browser, o sito e bot) passavano entrambe il
    // controllo e i punti arrivavano due volte. Il blocco sulla riga
    // dell'utente mette in fila la seconda, che trova il codice gia' usato.
    $mysqli->begin_transaction();
    try {
        $stmtLock = $mysqli->prepare('SELECT id FROM utenti WHERE id = ? LIMIT 1 FOR UPDATE');
        $stmtLock->bind_param('i', $userId);
        $stmtLock->execute();
        $stmtLock->get_result();
        $stmtLock->close();

        $result = cripsum_redeem_code_grant($mysqli, $userId, $code, $entry, $lang, $t);

        if (($result['status'] ?? '') === 'success') {
            $mysqli->commit();
        } else {
            $mysqli->rollback();
        }

        return $result;
    } catch (Throwable $e) {
        $mysqli->rollback();
        error_log('[redeem] utente ' . $userId . ', codice ' . $code . ': ' . $e->getMessage());
        return ['status' => 'error', 'message' => $t['err_db']];
    }
}

/**
 * Controlla e consegna un codice gia' validato. Va chiamata dentro la
 * transazione aperta da cripsum_redeem_code_apply(), con la riga dell'utente
 * bloccata.
 *
 * @param array<string, mixed>  $entry
 * @param array<string, string> $t
 * @return array<string, mixed>
 */
function cripsum_redeem_code_grant(mysqli $mysqli, int $userId, string $code, array $entry, string $lang, array $t): array
{
    $stmtCheck = $mysqli->prepare(
        'SELECT id FROM codici_riscattati WHERE codice = ? AND user_id = ? LIMIT 1'
    );
    if (!$stmtCheck) {
        return ['status' => 'error', 'message' => $t['err_db']];
    }
    $stmtCheck->bind_param('si', $code, $userId);
    $stmtCheck->execute();
    $stmtCheck->store_result();
    $alreadyRedeemed = $stmtCheck->num_rows > 0;
    $stmtCheck->close();

    if ($alreadyRedeemed) {
        return ['status' => 'error', 'message' => $t['err_already_used']];
    }

    if (($entry['tipo'] ?? '') === 'personaggio') {
        $stmtP = $mysqli->prepare('SELECT * FROM personaggi WHERE nome = ? LIMIT 1');
        if (!$stmtP) {
            return ['status' => 'error', 'message' => $t['err_db']];
        }
        $stmtP->bind_param('s', $entry['nome']);
        $stmtP->execute();
        $personaggio = $stmtP->get_result()->fetch_assoc();
        $stmtP->close();

        if (!$personaggio) {
            return ['status' => 'error', 'message' => $t['err_char_missing']];
        }

        $stmtChk = $mysqli->prepare(
            'SELECT 1 FROM utenti_personaggi WHERE utente_id = ? AND personaggio_id = ? LIMIT 1'
        );
        if (!$stmtChk) {
            return ['status' => 'error', 'message' => $t['err_db']];
        }
        $stmtChk->bind_param('ii', $userId, $personaggio['id']);
        $stmtChk->execute();
        $stmtChk->store_result();
        $haChar = $stmtChk->num_rows > 0;
        $stmtChk->close();

        if ($haChar) {
            return ['status' => 'error', 'message' => $t['err_char_owned']];
        }

        $stmtAdd = $mysqli->prepare(
            'INSERT INTO utenti_personaggi (utente_id, personaggio_id, data, quantità)
             VALUES (?, ?, NOW(), 1)
             ON DUPLICATE KEY UPDATE quantità = quantità + 1'
        );
        if (!$stmtAdd) {
            return ['status' => 'error', 'message' => $t['err_db']];
        }
        $stmtAdd->bind_param('ii', $userId, $personaggio['id']);
        $stmtAdd->execute();
        $stmtAdd->close();

        $stmtLog = $mysqli->prepare('INSERT INTO codici_riscattati (codice, user_id) VALUES (?, ?)');
        if ($stmtLog) {
            $stmtLog->bind_param('si', $code, $userId);
            $stmtLog->execute();
            $stmtLog->close();
        }

        return [
            'status'      => 'success',
            'tipo'        => 'personaggio',
            'personaggio' => $personaggio,
            'is_new'      => true,
        ];
    }

    if (($entry['tipo'] ?? '') === 'punti') {
        $puntiDaAggiungere = (int)($entry['punti'] ?? 0);
        if ($puntiDaAggiungere <= 0) {
            return ['status' => 'error', 'message' => $t['err_bad_config']];
        }

        $stmtUpd = $mysqli->prepare('UPDATE utenti SET soldi = soldi + ? WHERE id = ?');
        if (!$stmtUpd) {
            return ['status' => 'error', 'message' => $t['err_db']];
        }
        $stmtUpd->bind_param('ii', $puntiDaAggiungere, $userId);
        $stmtUpd->execute();
        $stmtUpd->close();

        $soldiRimasti = 0;
        $stmtSoldi = $mysqli->prepare('SELECT soldi FROM utenti WHERE id = ? LIMIT 1');
        if ($stmtSoldi) {
            $stmtSoldi->bind_param('i', $userId);
            $stmtSoldi->execute();
            $stmtSoldi->bind_result($soldiRimasti);
            $stmtSoldi->fetch();
            $stmtSoldi->close();
        }

        $stmtLog = $mysqli->prepare('INSERT INTO codici_riscattati (codice, user_id) VALUES (?, ?)');
        if ($stmtLog) {
            $stmtLog->bind_param('si', $code, $userId);
            $stmtLog->execute();
            $stmtLog->close();
        }

        if (!function_exists('cripsum_log_currency')) {
            require_once __DIR__ . '/user_audit.php';
        }
        cripsum_log_currency(
            $mysqli,
            $userId,
            'godos',
            $puntiDaAggiungere,
            'redeem_code',
            (string)$code,
            'Codice riscattato: ' . $code,
            $soldiRimasti - $puntiDaAggiungere,
            $soldiRimasti
        );

        $desc = $entry['descrizione'] ?? null;
        if (is_array($desc)) {
            $desc = $desc[$lang] ?? $desc['it'] ?? "+{$puntiDaAggiungere} {$t['pts_suffix']}!";
        } elseif ($desc === null) {
            $desc = "+{$puntiDaAggiungere} {$t['pts_suffix']}!";
        }

        return [
            'status'        => 'success',
            'tipo'          => 'punti',
            'punti'         => $puntiDaAggiungere,
            'soldi_rimasti' => (int)$soldiRimasti,
            'descrizione'   => $desc,
        ];
    }

    return ['status' => 'error', 'message' => $t['err_unknown_type']];
}
