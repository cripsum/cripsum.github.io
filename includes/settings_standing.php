<?php
/**
 * Cripsum™ — Pannello "Stato dell'account" (stile Discord Account Standing)
 * incluso in it/impostazioni.php ed en/impostazioni.php.
 */
require_once __DIR__ . '/moderation.php';
require_once __DIR__ . '/moderation_appeals.php';

$stLang = ($settingsLanguage ?? 'it') === 'en' ? 'en' : 'it';
$stEn = $stLang === 'en';
$stUid = (int)($userId ?? ($_SESSION['user_id'] ?? 0));
$stMod = isset($standingSummary) && is_array($standingSummary)
    ? $standingSummary
    : ($stUid > 0 ? mod_user_summary($mysqli, $stUid, false) : null);
$stStanding = $stMod['standing'] ?? ['level' => 0, 'key' => 'all_good', 'color' => '#22c55e', 'label_it' => 'in regola', 'label_en' => 'all good'];
$stLevel = (int)$stStanding['level'];
$stColor = (string)$stStanding['color'];
$stLabel = $stEn ? (string)$stStanding['label_en'] : (string)$stStanding['label_it'];
$stActive = $stMod['active_warnings'] ?? [];
$stHistory = $stMod['history'] ?? [];
$stPast = array_values(array_filter($stHistory, static fn($i) => empty($i['is_active'])));
$stPoints = (int)($stMod['active_points'] ?? 0);
$stMuted = !empty($stMod['is_muted']);
$stMutedUntil = $stMod['muted_until'] ?? null;
$stMuteInfo = $stMod['mute_info'] ?? null;

// Ricorsi (includes/moderation_appeals.php): il pulsante sotto ogni warn
// attivo, e lo stato dei ricorsi già inviati. $appealResult lo prepara la
// pagina quando un invio non è andato: si riapre quel modulo col testo.
$stAppealsOn = isset($mysqli) && $mysqli instanceof mysqli && appeals_ready($mysqli);
$stTargets = $stAppealsOn ? appeal_targets($mysqli, $stUid) : [];
$stAppeals = $stAppealsOn ? appeal_user_appeals($mysqli, $stUid) : [];
$stAppealRetry = (isset($appealResult) && is_array($appealResult) && empty($appealResult['ok'])) ? $appealResult : null;
$stAppealBox = static function (int $actionId) use ($stAppealsOn, $stTargets, $stAppeals, $stLang, $stAppealRetry): string {
    if (!$stAppealsOn) {
        return '';
    }
    $key = 'action:' . $actionId;
    $appeal = $stAppeals[$key] ?? null;
    $target = $stTargets[$key] ?? null;
    if (!$appeal && !$target) {
        return '';
    }
    $retry = $stAppealRetry && $stAppealRetry['target'] === $key;
    return appeal_box_html($target ?? ['key' => $key, 'within_window' => false], $appeal, $stLang, '#standing', $retry ? (string)$stAppealRetry['draft'] : '', $retry);
};

$stCopy = $stEn ? [
    'heading' => 'Your account is',
    'desc_ok' => 'Thank you for upholding Cripsum™\'s <a href="tos">Terms of Service</a> and <a href="chat-policy">Chat Policy</a>. If you ever receive a warning or restriction, it will appear here.',
    'desc_warn' => 'Your account has active moderation actions. Please review our <a href="tos">Terms of Service</a> and <a href="chat-policy">Chat Policy</a> to avoid further restrictions.',
    'steps' => ['All good', 'Limited', 'Very limited', 'At risk', 'Suspended'],
    'active_title' => 'Active warnings & restrictions',
    'none_title' => 'No active violations',
    'none_sub' => 'Your record is clean. Warnings expire automatically once their duration ends.',
    'muted_title' => 'Global chat mute active',
    'muted_until' => 'Until %s',
    'muted_note' => 'You can read the global chat, but not write in it. Private chats and groups work as usual.',
    'muted_perm' => 'Permanent',
    'expires' => 'Expires on %s',
    'no_expiry' => 'No expiry',
    'points_unit' => '%d active pt|%d active pts',
    'past_title' => 'Past & resolved history (%d)',
    'status_revoked' => 'Revoked',
    'status_expired' => 'Expired',
    'appeal_note' => 'Think a warning or restriction was issued by mistake? You can request a review by writing to <a href="mailto:tos@cripsum.com">tos@cripsum.com</a> or opening a ticket in <a href="supporto">Support</a>.',
    'appeal_note_form' => 'Think a warning was issued by mistake? Use <strong>Request an appeal</strong> below it: one appeal per action, within 6 months. The staff answers by email and in your inbox. For anything else, open a ticket in <a href="supporto">Support</a>.',
    'types' => ['warn' => 'Warning', 'mute' => 'Chat mute', 'unmute' => 'Unmute', 'ban' => 'Suspension', 'unban' => 'Suspension lifted'],
] : [
    'heading' => 'Il tuo account è',
    'desc_ok' => 'Grazie per rispettare i <a href="tos">Termini di servizio</a> e il <a href="chat-policy">Regolamento della chat</a> di Cripsum™. Se dovesse esserci una violazione o un avviso, comparirà qui.',
    'desc_warn' => 'Il tuo account ha provvedimenti di moderazione attivi. Rileggi i <a href="tos">Termini di servizio</a> e il <a href="chat-policy">Regolamento della chat</a> per evitare sospensioni.',
    'steps' => ['In regola', 'Con avvisi', 'Limitato', 'A rischio', 'Sospeso'],
    'active_title' => 'Avvisi e limitazioni attive',
    'none_title' => 'Nessuna violazione attiva',
    'none_sub' => 'Il tuo profilo è pulito. Eventuali avvisi scadono automaticamente al termine della loro durata.',
    'muted_title' => 'Mute attivo in chat globale',
    'muted_until' => 'Fino al %s',
    'muted_note' => 'Puoi leggere la chat globale, ma non scriverci. Chat private e gruppi funzionano come sempre.',
    'muted_perm' => 'Permanente',
    'expires' => 'Scade il %s',
    'no_expiry' => 'Senza scadenza',
    'points_unit' => '%d punto attivo|%d punti attivi',
    'past_title' => 'Cronologia passata e risolta (%d)',
    'status_revoked' => 'Revocato',
    'status_expired' => 'Scaduto',
    'appeal_note' => 'Pensi che un avviso o una limitazione sia un errore? Puoi chiedere un riesame scrivendo a <a href="mailto:tos@cripsum.com">tos@cripsum.com</a> oppure aprendo un ticket su <a href="supporto">Supporto</a>.',
    'appeal_note_form' => 'Pensi che un avviso sia un errore? Usa <strong>Richiedi ricorso</strong> sotto l\'avviso: un ricorso per provvedimento, entro 6 mesi. Lo staff risponde per email e nella posta del sito. Per tutto il resto apri un ticket su <a href="supporto">Supporto</a>.',
    'types' => ['warn' => 'Warn', 'mute' => 'Mute chat', 'unmute' => 'Unmute', 'ban' => 'Sospensione', 'unban' => 'Sospensione rimossa'],
];

$stH = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$stFmt = static fn(?string $d) => $d ? date($stEn ? 'M j, Y' : 'd/m/Y', strtotime($d)) : '—';
$stFmtDt = static fn(?string $d) => $d ? date($stEn ? 'M j, Y H:i' : 'd/m/Y H:i', strtotime($d)) : '—';
$stIcon = match ($stLevel) {
    0 => 'fa-check',
    4 => 'fa-ban',
    default => 'fa-exclamation',
};
$ptsForms = explode('|', $stCopy['points_unit']);
$ptsLabel = sprintf($stPoints === 1 ? $ptsForms[0] : $ptsForms[1], $stPoints);
?>
<div class="settings-tab-content" id="tab-standing">
    <article class="settings-panel auth-reveal">
        <div class="standing-hero" style="--standing-color: <?= $stH($stColor) ?>;">
            <div class="standing-hero__top">
                <div class="standing-avatar">
                    <img src="/includes/get_pfp.php?id=<?= $stUid ?>" alt="<?= $stH($username ?? '') ?>" onerror="this.src='/img/abdul.jpg'">
                </div>
                <div class="standing-hero__copy">
                    <h2><?= $stH($stCopy['heading']) ?> <span class="standing-status-word"><?= $stH($stLabel) ?></span></h2>
                    <p><?= $stLevel === 0 ? $stCopy['desc_ok'] : $stCopy['desc_warn'] ?></p>
                    <?php if ($stPoints > 0): ?>
                        <span class="standing-pts-pill"><i class="fa-solid fa-shield-halved"></i> <?= $stH($ptsLabel) ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="standing-track" role="list" aria-label="<?= $stEn ? 'Account standing scale' : 'Scala stato account' ?>">
                <?php foreach ($stCopy['steps'] as $idx => $stepLabel):
                    $isCurrent = $idx === $stLevel;
                    $isPassed = $idx < $stLevel;
                    $cls = $isCurrent ? 'is-current' : ($isPassed ? 'is-passed' : '');
                ?>
                    <div class="standing-step <?= $cls ?>" role="listitem">
                        <div class="standing-step__node">
                            <?php if ($isCurrent): ?>
                                <i class="fa-solid <?= $stIcon ?>"></i>
                            <?php elseif ($isPassed): ?>
                                <span class="standing-step__dot"></span>
                            <?php endif; ?>
                        </div>
                        <span class="standing-step__label"><?= $stH($stepLabel) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="standing-section">
            <h3 class="standing-section__title"><?= $stH($stCopy['active_title']) ?></h3>

            <?php if ($stMuted): ?>
                <div class="standing-item standing-item--warn">
                    <div class="standing-item__icon"><i class="fa-solid fa-comment-slash"></i></div>
                    <div class="standing-item__body">
                        <div class="standing-item__head">
                            <strong><?= $stH($stCopy['muted_title']) ?></strong>
                            <span class="standing-badge standing-badge--medium"><?= $stH($stMutedUntil ? sprintf($stCopy['muted_until'], $stFmtDt($stMutedUntil)) : $stCopy['muted_perm']) ?></span>
                        </div>
                        <?php if (!empty($stMuteInfo['reason'])): ?>
                            <p class="standing-item__reason"><?= $stH($stMuteInfo['reason']) ?></p>
                        <?php endif; ?>
                        <div class="standing-item__meta">
                            <span><?= $stH($stCopy['muted_note']) ?></span>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (empty($stActive) && !$stMuted): ?>
                <div class="standing-empty">
                    <i class="fa-solid fa-circle-check"></i>
                    <div>
                        <strong><?= $stH($stCopy['none_title']) ?></strong>
                        <p><?= $stH($stCopy['none_sub']) ?></p>
                    </div>
                </div>
            <?php else: ?>
                <div class="standing-list">
                    <?php foreach ($stActive as $w): ?>
                        <div class="standing-item standing-item--<?= $stH($w['severity']) ?>">
                            <div class="standing-item__icon"><i class="fa-solid fa-triangle-exclamation"></i></div>
                            <div class="standing-item__body">
                                <div class="standing-item__head">
                                    <strong><?= $stH($stCopy['types']['warn']) ?></strong>
                                    <span class="standing-badge standing-badge--<?= $stH($w['severity']) ?>"><?= $stH(mod_severity_label($w['severity'], $stLang)) ?></span>
                                </div>
                                <p class="standing-item__reason"><?= $stH($w['reason']) ?></p>
                                <div class="standing-item__meta">
                                    <span><i class="fa-regular fa-calendar"></i> <?= $stH($stFmtDt($w['created_at'])) ?></span>
                                    <span><i class="fa-regular fa-clock"></i> <?= $stH($w['expires_at'] ? sprintf($stCopy['expires'], $stFmt($w['expires_at'])) : $stCopy['no_expiry']) ?></span>
                                </div>
                                <?= $stAppealBox((int)$w['id']) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($stPast)): ?>
            <details class="standing-history">
                <summary><?= $stH(sprintf($stCopy['past_title'], count($stPast))) ?></summary>
                <div class="standing-list">
                    <?php foreach ($stPast as $p):
                        $typeLbl = $stCopy['types'][$p['action_type']] ?? ucfirst($p['action_type']);
                        $stateLbl = !empty($p['is_revoked']) ? $stCopy['status_revoked'] : (!empty($p['is_expired']) ? $stCopy['status_expired'] : '');
                    ?>
                        <div class="standing-item standing-item--past">
                            <div class="standing-item__body">
                                <div class="standing-item__head">
                                    <strong><?= $stH($typeLbl) ?></strong>
                                    <?php if ($stateLbl !== ''): ?>
                                        <span class="standing-badge standing-badge--muted"><?= $stH($stateLbl) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($p['reason'] !== ''): ?>
                                    <p class="standing-item__reason"><?= $stH($p['reason']) ?></p>
                                <?php endif; ?>
                                <div class="standing-item__meta">
                                    <span><?= $stH($stFmtDt($p['created_at'])) ?></span>
                                    <?php if (!empty($p['revoke_reason'])): ?>
                                        <span>· <?= $stH($p['revoke_reason']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if (isset($stAppeals['action:' . (int)$p['id']])): ?>
                                    <?= $stAppealBox((int)$p['id']) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php endif; ?>

        <p class="standing-appeal"><?= $stAppealsOn ? $stCopy['appeal_note_form'] : $stCopy['appeal_note'] ?></p>
    </article>
</div>
