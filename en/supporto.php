<?php
require_once '../config/session_init.php';
require_once '../includes/theme.php';
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/bot_client.php';
require_once '../includes/ticket_helpers.php';
checkBan($mysqli);

$isLogged = function_exists('isLoggedIn') && isLoggedIn();

// Ticket links written by the bot on Discord land here
// (/supporto?ticket=TK-…): they lead to the conversation, which lives in the inbox.
$linkedTicket = isset($_GET['ticket']) ? preg_replace('/[^A-Za-z0-9-]/', '', (string)$_GET['ticket']) : '';
if ($linkedTicket !== '' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $ticketUrl = '/en/inbox?section=tickets&t=' . rawurlencode($linkedTicket);
    if ($isLogged) {
        header('Location: ' . $ticketUrl);
    } else {
        $_SESSION['redirect_after_login'] = $ticketUrl;
        $_SESSION['login_message'] = 'You must be logged in to open the ticket';
        header('Location: accedi');
    }
    exit();
}

$username = $_SESSION['username'] ?? '';
$userId = $_SESSION['user_id'] ?? 'N/A';
$userRole = $_SESSION['ruolo'] ?? 'utente';

// Fetch Discord ID if user is logged in
$discordId = '';
if ($isLogged) {
    $stmt = $mysqli->prepare("SELECT " . cripsum_linked_discord_sql() . " AS discord_id FROM utenti WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            $discordId = $row['discord_id'] ?? '';
        }
        $stmt->close();
    }
}

// A wallet movement to report (/supporto?movimento=123, from the flag in
// Settings → Wallet): the ticket starts already written, with the data taken
// from the ledger, and only if the movement belongs to the signed-in user.
$prefill = ['title' => '', 'message' => '', 'topic' => ''];
$movementId = (int)($_GET['movimento'] ?? 0);
if ($isLogged && $movementId > 0 && $_SERVER['REQUEST_METHOD'] === 'GET') {
    require_once '../includes/wallet_history.php';
    $movement = wallet_history_entry($mysqli, (int)$userId, $movementId, 'en');
    if ($movement) {
        $prefill = wallet_ticket_prefill($movement, 'en') + ['topic' => 'Problema Account'];
    }
}
$topicLabels = [
    'Segnalazione Bug' => 'Bug Report / Visual Error',
    'Problema Account' => 'Login / Account Issue',
];
$prefillTopic = $prefill['topic'] !== '' ? $prefill['topic'] : 'Segnalazione Bug';

$message_sent = false;
$error_message = '';
$ticketId = '';
$discord_thread_url = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_ticket') {
    $title = trim($_POST['title'] ?? '');
    $topic = trim($_POST['topic'] ?? '');
    $message = trim($_POST['message'] ?? '');
    $contact = trim($_POST['contact'] ?? '');
    $allowedTopics = ['Segnalazione Bug', 'Problema Account', 'Segnalazione Utente', 'Altro'];
    $rateIdentifier = $isLogged ? 'uid:' . (int)$userId : mb_strtolower($contact, 'UTF-8');
    
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error_message = 'The form session has expired. Reload the page and try again.';
    } elseif (empty($title) || empty($topic) || empty($message)) {
        $error_message = 'Please fill out all required fields.';
    } elseif (!in_array($topic, $allowedTopics, true)) {
        $error_message = 'Invalid topic.';
    } elseif (mb_strlen($title, 'UTF-8') > 200 || mb_strlen($contact, 'UTF-8') > 190 || mb_strlen($message, 'UTF-8') > 5000) {
        $error_message = 'One or more fields exceed the allowed length.';
    } elseif (auth_rate_limited($mysqli, $rateIdentifier, 'support_ticket', 5, 30)) {
        $error_message = 'Too many requests. Please try again later.';
    } else {
        auth_record_login_attempt($mysqli, $isLogged ? (int)$userId : null, $rateIdentifier, false, 'support_ticket');
        auth_session_rate_fail($rateIdentifier, 'support_ticket');

        // Generate a unique ID for the ticket
        $ticketId = 'TK-' . strtoupper(bin2hex(random_bytes(3)));
        
        // Save attachment locally if present
        $localAttachmentUrl = null;
        if (!empty($_FILES['attachment']['tmp_name']) && is_uploaded_file($_FILES['attachment']['tmp_name'])) {
            $check = getimagesize($_FILES['attachment']['tmp_name']);
            if ($check !== false) {
                if ($_FILES['attachment']['size'] <= 5 * 1024 * 1024) {
                    $allowedImageMimes = [
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/webp' => 'webp',
                        'image/gif' => 'gif',
                    ];
                    $detectedMime = (string)($check['mime'] ?? '');
                    if (!isset($allowedImageMimes[$detectedMime])) {
                        $error_message = 'Unsupported image format.';
                    }
                    $uploadDir = __DIR__ . '/../uploads/tickets/';
                    if (empty($error_message) && !is_dir($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }
                    $ext = $allowedImageMimes[$detectedMime] ?? '';
                    $fileName = 'img_' . bin2hex(random_bytes(16)) . '.' . $ext;
                    $targetFile = $uploadDir . $fileName;
                    if (empty($error_message) && move_uploaded_file($_FILES['attachment']['tmp_name'], $targetFile)) {
                        $localAttachmentUrl = '/uploads/tickets/' . $fileName;
                    } elseif (empty($error_message)) {
                        $error_message = 'Unable to save the uploaded image on the server.';
                    }
                } else {
                    $error_message = 'The attached image exceeds the maximum limit of 5MB.';
                }
            } else {
                $error_message = 'The uploaded file is not a valid image.';
            }
        }

        if (empty($error_message)) {
            // Save ticket to website database
            $dbUserId = $isLogged ? $userId : 0; // 0 for guests
            $stmtTicket = $mysqli->prepare("INSERT INTO site_tickets (ticket_id, user_id, title, topic) VALUES (?, ?, ?, ?)");
            if ($stmtTicket) {
                $stmtTicket->bind_param("siss", $ticketId, $dbUserId, $title, $topic);
                if ($stmtTicket->execute()) {
                    $stmtTicket->close();
                    
                    // Insert the first ticket message
                    $stmtMsg = $mysqli->prepare("INSERT INTO site_ticket_messages (ticket_id, sender_id, message, attachment_url) VALUES (?, ?, ?, ?)");
                    if ($stmtMsg) {
                        $stmtMsg->bind_param("siss", $ticketId, $dbUserId, $message, $localAttachmentUrl);
                        $stmtMsg->execute();
                        $stmtMsg->close();
                    }
                }
            }

            // Prepare bot payload
            $fullAttachmentUrl = $localAttachmentUrl ? 'https://cripsum.com' . $localAttachmentUrl : null;
            $ticketData = [
                'ticket_id' => $ticketId,
                'username' => $isLogged ? $username : 'Guest',
                'user_id' => $isLogged ? $userId : 'N/A',
                'role' => $isLogged ? $userRole : 'Guest',
                'contact' => $isLogged ? ($_SESSION['email'] ?? 'Logged on website') : $contact,
                'discord_id' => $discordId,
                'title' => $title,
                'topic' => $topic,
                'message' => $message,
                'attachment_url' => $fullAttachmentUrl,
                'ip' => $_SERVER['REMOTE_ADDR']
            ];
            
            if (function_exists('curl_init')) {
                $botBody = (string)json_encode($ticketData);
                $ch = curl_init(cripsum_bot_endpoint('/v1/tickets'));
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $botBody,
                    CURLOPT_HTTPHEADER => cripsum_bot_headers([], '/v1/tickets', $botBody),
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_TIMEOUT => 6,
                    CURLOPT_SSL_VERIFYPEER => true,
                ]);
                $response = curl_exec($ch);
                $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                
                if ($response && $statusCode === 200) {
                    $decoded = json_decode($response, true);
                    if (!empty($decoded['success'])) {
                        $message_sent = true;

                        // The bot opened the ticket thread on Discord: linking
                        // it makes replies travel both ways.
                        $threadId = (string)($decoded['thread_id'] ?? '');
                        if ($threadId !== '') {
                            cripsum_ticket_attach_thread($mysqli, $ticketId, $threadId);
                            $discord_thread_url = (string)($decoded['thread_url'] ?? '');
                        }
                    } else {
                        $error_message = 'Support server error: ' . ($decoded['error'] ?? 'Unable to send.');
                    }
                } else {
                    $error_message = 'The support server is currently offline. Please try again later or use the direct contacts below.';
                }
            } else {
                $error_message = 'cURL library is not available on the server.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en"<?= cripsum_theme_html_attr() ?>>
<head>
    <?php include '../includes/head-import.php'; ?>
    <?php cripsum_theme_head(); ?>
    <title>Cripsum™ - Support</title>

    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <link rel="stylesheet" href="<?= cripsum_theme_asset('/assets/static/static.css') ?>">
    <script src="/assets/static/static.js?v=1.0-static" defer></script>
    <style>
        /* Custom Dropdown */
        .custom-select-wrapper {
            position: relative;
            width: 100%;
            user-select: none;
        }
        .custom-select-trigger {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.8rem 1.2rem;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 10px;
            color: #fff;
            cursor: pointer;
            font-size: 0.95rem;
            transition: all 0.2s ease;
        }
        .custom-select-trigger:hover, .custom-select-trigger.open {
            border-color: rgba(139, 92, 246, 0.4);
            background: rgba(255, 255, 255, 0.05);
            box-shadow: 0 0 10px rgba(139, 92, 246, 0.1);
        }
        .custom-select-trigger i {
            font-size: 0.8rem;
            transition: transform 0.2s ease;
            color: var(--text-muted);
        }
        .custom-select-trigger.open i {
            transform: rotate(180deg);
        }
        .custom-options {
            position: absolute;
            top: calc(100% + 5px);
            left: 0;
            right: 0;
            background: #0d121f;
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 10px;
            z-index: 100;
            display: none;
            overflow: hidden;
            box-shadow: 0 10px 25px rgba(0,0,0,0.5);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
        }
        .custom-option {
            padding: 0.8rem 1.2rem;
            color: #9ca3af;
            cursor: pointer;
            transition: all 0.15s ease;
            font-size: 0.95rem;
        }
        .custom-option:hover {
            background: rgba(139, 92, 246, 0.15);
            color: #fff;
        }
        
        /* Custom File Upload & Preview */
        .file-upload-wrapper {
            position: relative;
        }
        .file-upload-label {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 1rem;
            background: rgba(255, 255, 255, 0.02);
            border: 1px dashed rgba(255, 255, 255, 0.12);
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.2s ease;
            font-size: 0.95rem;
        }
        .file-upload-label:hover {
            border-color: rgba(139, 92, 246, 0.4);
            background: rgba(255, 255, 255, 0.04);
        }
        .file-upload-label i {
            font-size: 1.2rem;
            color: #a78bfa;
        }
        .file-upload-preview {
            margin-top: 0.8rem;
            display: none;
            max-height: 180px;
            border-radius: 8px;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.08);
            position: relative;
        }
        .file-upload-preview img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            max-height: 180px;
            background: rgba(0,0,0,0.2);
        }
        .remove-preview-btn {
            position: absolute;
            top: 8px;
            right: 8px;
            background: rgba(239, 68, 68, 0.8);
            border: none;
            color: white;
            border-radius: 50%;
            width: 28px;
            height: 28px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            transition: background 0.2s;
        }
        .remove-preview-btn:hover {
            background: rgba(239, 68, 68, 1);
        }
    </style>
</head>

<body class="static-page">
    <?php include '../includes/navbar.php'; ?>
    
    <div class="static-bg" aria-hidden="true">
    </div>

    <main class="static-shell">
        <section class="static-hero static-hero--split static-reveal">
            <div>
                <h1>Need help?</h1>
                <p>Here you can find contacts and quick answers to common issues.</p>

                <?php if ($isLogged): ?>
                    <div class="static-alert static-alert--success" style="margin-top:1rem;">
                        <i class="fa-solid fa-user-check"></i>
                        <p>You are writing as <strong><?php echo htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?></strong> (ID: <?php echo $userId; ?>).</p>
                    </div>
                <?php endif; ?>
            </div>

            <aside class="static-hero__side">
                <span class="static-chip"><i class="fa-solid fa-clock"></i> Non-immediate response</span>
                <p>Submit a ticket below to receive support in real-time on our Discord channel.</p>
            </aside>
        </section>

        <!-- Support Ticket Form -->
        <section class="static-card static-reveal" style="margin-top: 1.5rem; margin-bottom: 1.5rem;">
            <h2>Submit a support ticket</h2>
            <p style="color: var(--text-muted); font-size: 0.9rem; margin-bottom: 1.2rem;">Your message will be sent directly to the Cripsum staff on Discord.</p>
            
            <?php if ($message_sent): ?>
                <div style="background: rgba(35, 165, 90, 0.08); border: 1px solid rgba(35, 165, 90, 0.15); padding: 1.2rem; border-radius: 12px; color: var(--color-green, #23a55a); display: flex; flex-direction: column; gap: 6px;">
                    <span style="display: flex; align-items: center; gap: 8px; font-weight: 700;">
                        <i class="fa-solid fa-circle-check" style="font-size: 1.2rem;"></i>
                        Ticket Submitted!
                    </span>
                    <p style="font-size: 0.95rem; opacity: 0.9;">
                        Your request has been registered with the code <strong><?php echo htmlspecialchars($ticketId); ?></strong>.
                        The staff has received it in the Discord channel and will reply as soon as possible.
                    </p>
                    <?php if ($isLogged): ?>
                    <p style="font-size: 0.95rem; opacity: 0.9;">
                        You can follow the conversation in your inbox:
                        <a href="/en/inbox?section=tickets&amp;t=<?php echo rawurlencode($ticketId); ?>" style="color: inherit; text-decoration: underline; font-weight: 700;">open the ticket</a>.
                    </p>
                    <?php endif; ?>
                    <?php if ($discord_thread_url !== ''): ?>
                    <p style="font-size: 0.95rem; opacity: 0.9;">
                        The ticket is open on <strong>Discord</strong> too:
                        <a href="<?php echo htmlspecialchars($discord_thread_url); ?>" target="_blank" rel="noopener" style="color: inherit; text-decoration: underline; font-weight: 700;">join the thread</a>
                        to talk to the staff live. Whatever you write there shows up here as well, and the other way around.
                    </p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <?php if ($error_message): ?>
                    <div style="background: rgba(239, 68, 68, 0.08); border: 1px solid rgba(239, 68, 68, 0.15); padding: 1rem; border-radius: 10px; color: #ef4444; display: flex; align-items: center; gap: 10px; margin-bottom: 1.2rem;">
                        <i class="fa-solid fa-circle-exclamation" style="font-size: 1.2rem;"></i>
                        <p><?php echo htmlspecialchars($error_message); ?></p>
                    </div>
                <?php endif; ?>
                
                <form action="" method="POST" enctype="multipart/form-data" style="display: flex; flex-direction: column; gap: 1.2rem;">
                    <input type="hidden" name="action" value="send_ticket">
                    <?php echo csrf_field(); ?>
                    
                    <!-- Title Field -->
                    <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                        <label for="title" style="font-weight: 600; font-size: 0.82rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.05em;">Report Title *</label>
                        <input type="text" name="title" id="title" required maxlength="200" value="<?php echo htmlspecialchars($prefill['title']); ?>" placeholder="E.g. Profile loading error, Lootbox bug..." style="padding: 0.8rem; background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; color: white; outline: none; font-family: inherit; font-size: 0.95rem;">
                    </div>

                    <!-- Custom Dropdown for Topic -->
                    <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                        <label style="font-weight: 600; font-size: 0.82rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.05em;">Topic *</label>
                        
                        <div class="custom-select-wrapper">
                            <div class="custom-select-trigger">
                                <span><?php echo htmlspecialchars($topicLabels[$prefillTopic]); ?></span>
                                <i class="fa-solid fa-chevron-down"></i>
                            </div>
                            <div class="custom-options">
                                <div class="custom-option" data-value="Segnalazione Bug">Bug Report / Visual Error</div>
                                <div class="custom-option" data-value="Problema Account">Login / Account Issue</div>
                                <div class="custom-option" data-value="Segnalazione Utente">User Report</div>
                                <div class="custom-option" data-value="Altro">Other / General Question</div>
                            </div>
                            <input type="hidden" name="topic" id="real-topic" value="<?php echo htmlspecialchars($prefillTopic); ?>">
                        </div>
                    </div>

                    <?php if (!$isLogged): ?>
                        <!-- Contact Field (Guests Only) -->
                        <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                            <label for="contact" style="font-weight: 600; font-size: 0.82rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.05em;">How can we contact you? *</label>
                            <input type="text" name="contact" id="contact" required maxlength="190" placeholder="Enter your Email, Telegram @username or Discord" style="padding: 0.8rem; background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; color: white; outline: none; font-family: inherit; font-size: 0.95rem;">
                        </div>
                    <?php endif; ?>

                    <!-- Message Field -->
                    <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                        <label for="message" style="font-weight: 600; font-size: 0.82rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.05em;">Message *</label>
                        <textarea name="message" id="message" required rows="5" maxlength="5000" placeholder="Provide as much detail as possible about the issue..." style="padding: 0.8rem; background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; color: white; outline: none; resize: vertical; font-family: inherit; line-height: 1.5; font-size: 0.95rem;"><?php echo htmlspecialchars($prefill['message']); ?></textarea>
                    </div>

                    <!-- Image Attachment with Preview -->
                    <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                        <label style="font-weight: 600; font-size: 0.82rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.05em;">Attach a screenshot (Optional, max 5MB)</label>
                        
                        <div class="file-upload-wrapper">
                            <label for="attachment" class="file-upload-label">
                                <i class="fa-solid fa-image"></i>
                                <span id="file-label">Drag or select an image...</span>
                            </label>
                            <input type="file" name="attachment" id="attachment" accept="image/*" style="display: none;">
                            
                            <div class="file-upload-preview" id="preview-container">
                                <button type="button" class="remove-preview-btn" id="remove-preview"><i class="fa-solid fa-xmark"></i></button>
                                <img id="image-preview" src="" alt="Attachment preview">
                            </div>
                        </div>
                    </div>

                    <button type="submit" style="padding: 1rem; background: #8b5cf6; border: none; border-radius: 8px; color: white; font-weight: 600; font-family: inherit; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; transition: all 0.2s; box-shadow: 0 4px 12px rgba(139, 92, 246, 0.2); font-size: 0.95rem; margin-top: 0.5rem;" onmouseover="this.style.background='#7c3aed'; this.style.transform='translateY(-1px)';" onmouseout="this.style.background='#8b5cf6'; this.style.transform='translateY(0)';">
                        <i class="fa-solid fa-paper-plane"></i> Submit Ticket
                    </button>
                </form>
            <?php endif; ?>
        </section>

        <!-- Alternative Contacts -->
        <section class="static-grid static-grid--2" style="margin-top:1rem;">
            <article class="static-contact-card static-reveal">
                <h2>Alternative Contacts</h2>
                <div class="static-grid">
                    <a href="mailto:sburra@cripsum.com" class="static-contact-link">
                        <i class="fa-solid fa-envelope"></i>
                        <span>Email: sburra@cripsum.com</span>
                    </a>
                    <a href="https://t.me/cripsum" class="static-contact-link" target="_blank" rel="noopener">
                        <i class="fa-brands fa-telegram"></i>
                        <span>Telegram: @cripsum</span>
                    </a>
                    <a href="https://discord.gg/XdheJHVURw" class="static-contact-link" target="_blank" rel="noopener">
                        <i class="fa-brands fa-discord"></i>
                        <span>Discord: Cripsum Server</span>
                    </a>
                    <a href="https://www.instagram.com/cripsum/" class="static-contact-link" target="_blank" rel="noopener">
                        <i class="fa-brands fa-instagram"></i>
                        <span>Instagram: @cripsum</span>
                    </a>
                </div>
            </article>

            <article class="static-card static-reveal">
                <h2>Before writing</h2>
                <ul style="padding-left: 1.2rem; display: flex; flex-direction: column; gap: 6px; font-size: 0.95rem; color: #d1d5db;">
                    <li>Explain what you were doing when the error occurred.</li>
                    <li>Attach a screenshot (recommended for visual bugs).</li>
                    <li>Indicate which browser and device you are using.</li>
                    <li>If you encounter a purchase issue, include your username.</li>
                </ul>
            </article>
        </section>

        <section class="static-faq static-reveal" id="supportFaq" style="margin-top:1rem;">
            <h2>Quick FAQ</h2>

            <label class="static-faq-search">
                <i class="fa-solid fa-search"></i>
                <input type="search" placeholder="Search FAQ..." data-static-faq-search="#supportFaq">
            </label>

            <details class="static-faq-item">
                <summary>I cannot log in</summary>
                <p>Try password recovery. If you do not receive the email, check spam or write to support.</p>
            </details>

            <details class="static-faq-item">
                <summary>The lootbox is not saving something</summary>
                <p>Check if you are logged in. Then try refreshing and verify that the session has not expired.</p>
            </details>

            <details class="static-faq-item">
                <summary>I see a visual bug</summary>
                <p>Perform a hard refresh and clear the cache. If it persists, send a screenshot and page name.</p>
            </details>

            <details class="static-faq-item">
                <summary>How do I report a user?</summary>
                <p>Use the tools on the page if available. Otherwise write to support with username and reason.</p>
            </details>

            <p class="static-empty" data-static-faq-empty>No results found.</p>
        </section>
    </main>

    <?php include '../includes/footer-en.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Custom Dropdown handling
            const trigger = document.querySelector('.custom-select-trigger');
            const optionsContainer = document.querySelector('.custom-options');
            const hiddenInput = document.querySelector('#real-topic');
            const options = document.querySelectorAll('.custom-option');
            
            if (trigger && optionsContainer) {
                trigger.addEventListener('click', function(e) {
                    e.stopPropagation();
                    const isOpen = trigger.classList.contains('open');
                    if (isOpen) {
                        optionsContainer.style.display = 'none';
                        trigger.classList.remove('open');
                    } else {
                        optionsContainer.style.display = 'block';
                        trigger.classList.add('open');
                    }
                });
                
                options.forEach(opt => {
                    opt.addEventListener('click', function() {
                        const val = this.getAttribute('data-value');
                        const text = this.textContent;
                        trigger.querySelector('span').textContent = text;
                        hiddenInput.value = val;
                        optionsContainer.style.display = 'none';
                        trigger.classList.remove('open');
                    });
                });
                
                document.addEventListener('click', function() {
                    optionsContainer.style.display = 'none';
                    trigger.classList.remove('open');
                });
            }

            // Image attachment & preview handling
            const fileInput = document.getElementById('attachment');
            const fileLabel = document.getElementById('file-label');
            const previewContainer = document.getElementById('preview-container');
            const imagePreview = document.getElementById('image-preview');
            const removePreview = document.getElementById('remove-preview');

            if (fileInput) {
                fileInput.addEventListener('change', function() {
                    const file = this.files[0];
                    if (file) {
                        if (!file.type.startsWith('image/')) {
                            alert('Please select image files only.');
                            this.value = '';
                            return;
                        }
                        if (file.size > 5 * 1024 * 1024) {
                            alert('The image cannot exceed 5MB.');
                            this.value = '';
                            return;
                        }

                        fileLabel.textContent = file.name;

                        const reader = new FileReader();
                        reader.onload = function(e) {
                            imagePreview.src = e.target.result;
                            previewContainer.style.display = 'block';
                        };
                        reader.readAsDataURL(file);
                    }
                });
            }

            if (removePreview) {
                removePreview.addEventListener('click', function(e) {
                    e.preventDefault();
                    fileInput.value = '';
                    fileLabel.textContent = "Drag or select an image...";
                    previewContainer.style.display = 'none';
                    imagePreview.src = '';
                });
            }
        });
    </script>
</body>
</html>
