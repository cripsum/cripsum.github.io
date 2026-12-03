<?php

declare(strict_types=1);

/**
 * Cripsum™ — Design System Unificato per tutte le Email.
 *
 * Un solo motore HTML + Plain Text (`multipart/alternative`) usato da:
 *   - verifica email (registrazione / cambio email)
 *   - benvenuto post-verifica
 *   - reset password (IT / EN)
 *   - regalo Cripsum™ Premium
 *   - ricevuta acquisti (PayPal / Stripe, bilingue)
 *   - avvisi di sicurezza (nuovo accesso, 2FA, cambio password, cancellazione)
 *   - moderazione (Warn, Ban temporaneo/permanente, Unban)
 *
 * Layout table-based scuro coerente con l'identita' di Cripsum™ (#09090b / #111114),
 * compatibile con Gmail, Apple Mail, Outlook e client mobile.
 */

require_once __DIR__ . '/../config/email_config.php';

if (!function_exists('cripsum_email_mime')) {
    function cripsum_email_mime(string $text): string
    {
        return '=?UTF-8?B?' . base64_encode($text) . '?=';
    }
}

/** Palette per categoria email. */
function cripsum_email_theme(string $category): array
{
    return match ($category) {
        'security'   => ['accent' => '#38bdf8', 'accent_bg' => '#0c2335', 'accent_border' => '#1e4e6e', 'badge_it' => 'Sicurezza',   'badge_en' => 'Security'],
        'commerce'   => ['accent' => '#f59e0b', 'accent_bg' => '#2b1e08', 'accent_border' => '#664711', 'badge_it' => 'Acquisti',    'badge_en' => 'Purchases'],
        'premium'    => ['accent' => '#a855f7', 'accent_bg' => '#221036', 'accent_border' => '#58298c', 'badge_it' => 'Premium',     'badge_en' => 'Premium'],
        'warn'       => ['accent' => '#f59e0b', 'accent_bg' => '#2b1e08', 'accent_border' => '#784e10', 'badge_it' => 'Moderazione', 'badge_en' => 'Moderation'],
        'ban'        => ['accent' => '#ef4444', 'accent_bg' => '#2d0f14', 'accent_border' => '#7a1f2d', 'badge_it' => 'Moderazione', 'badge_en' => 'Moderation'],
        'unban'      => ['accent' => '#22c55e', 'accent_bg' => '#0b2917', 'accent_border' => '#1c6338', 'badge_it' => 'Moderazione', 'badge_en' => 'Moderation'],
        default      => ['accent' => '#3b82f6', 'accent_bg' => '#0e1d3b', 'accent_border' => '#1f4287', 'badge_it' => 'Account',     'badge_en' => 'Account'],
    };
}

/** Converte markdown leggerissimo (**grassetto**, link) in HTML sicuro per email. */
function cripsum_email_rich_text(string $text): string
{
    $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $escaped = preg_replace('/\*\*(.+?)\*\*/s', '<strong style="color:#ffffff;font-weight:700;">$1</strong>', $escaped) ?? $escaped;
    return nl2br($escaped);
}

/**
 * Renderizza una sezione email (usata sia per email monolingua sia per blocchi bilingue).
 *
 * $block keys:
 *   title, intro, body (string|array di paragrafi), rows (array di [label, value]),
 *   bullets (array di stringhe), callout (['type'=>'info'|'warn'|'danger'|'success', 'text'=>'...']),
 *   cta (['label'=>'...', 'url'=>'...']), secondary_note
 */
function cripsum_email_render_block(array $block, array $theme, bool $isSecondary = false): string
{
    $h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $accent = $theme['accent'];
    $parts = [];

    if (!empty($block['title'])) {
        $tag = $isSecondary ? 'h2' : 'h1';
        $size = $isSecondary ? '18px' : '22px';
        $parts[] = "<{$tag} style=\"margin:0 0 10px;font-size:{$size};line-height:1.3;font-weight:800;color:#ffffff;letter-spacing:-0.02em;\">" . $h($block['title']) . "</{$tag}>";
    }

    if (!empty($block['intro'])) {
        $parts[] = '<p style="margin:0 0 16px;font-size:15px;line-height:1.65;color:#d4d4d8;">' . cripsum_email_rich_text((string)$block['intro']) . '</p>';
    }

    if (!empty($block['body'])) {
        $paragraphs = is_array($block['body']) ? $block['body'] : [(string)$block['body']];
        foreach ($paragraphs as $p) {
            if (trim((string)$p) === '') continue;
            $parts[] = '<p style="margin:0 0 14px;font-size:14px;line-height:1.65;color:#d4d4d8;">' . cripsum_email_rich_text((string)$p) . '</p>';
        }
    }

    if (!empty($block['rows']) && is_array($block['rows'])) {
        $trs = '';
        $count = count($block['rows']);
        foreach (array_values($block['rows']) as $idx => $pair) {
            $lbl = $h($pair[0] ?? '');
            $val = $h($pair[1] ?? '');
            $border = $idx < $count - 1 ? 'border-bottom:1px solid #27272a;' : '';
            $trs .= "<tr>
                <td style=\"padding:10px 14px;{$border}font-size:13px;color:#a1a1aa;width:38%;vertical-align:top;\">{$lbl}</td>
                <td style=\"padding:10px 14px;{$border}font-size:13px;color:#fafafa;font-weight:600;word-break:break-word;vertical-align:top;\">{$val}</td>
            </tr>";
        }
        $parts[] = "<table role=\"presentation\" border=\"0\" cellpadding=\"0\" cellspacing=\"0\" width=\"100%\" style=\"margin:16px 0;background-color:#18181b;border:1px solid #27272a;border-radius:12px;border-collapse:separate;\">{$trs}</table>";
    }

    if (!empty($block['bullets']) && is_array($block['bullets'])) {
        $lis = '';
        foreach ($block['bullets'] as $item) {
            $lis .= '<li style="margin:0 0 8px;color:#d4d4d8;font-size:14px;line-height:1.55;">' . cripsum_email_rich_text((string)$item) . '</li>';
        }
        $parts[] = "<ul style=\"margin:14px 0 18px;padding-left:20px;\">{$lis}</ul>";
    }

    if (!empty($block['cta']) && !empty($block['cta']['url']) && !empty($block['cta']['label'])) {
        $url = $h($block['cta']['url']);
        $label = $h($block['cta']['label']);
        $btnText = in_array($accent, ['#f59e0b', '#38bdf8', '#22c55e'], true) ? '#09090b' : '#ffffff';
        $parts[] = "
            <table role=\"presentation\" border=\"0\" cellpadding=\"0\" cellspacing=\"0\" style=\"margin:22px 0 14px;\">
                <tr>
                    <td align=\"center\" bgcolor=\"{$accent}\" style=\"border-radius:999px;\">
                        <a href=\"{$url}\" target=\"_blank\" style=\"display:inline-block;padding:13px 28px;font-size:14px;font-weight:700;color:{$btnText};text-decoration:none;border-radius:999px;\">{$label}</a>
                    </td>
                </tr>
            </table>";
        if (!empty($block['cta']['show_fallback'])) {
            $parts[] = '<p style="margin:0 0 14px;font-size:12px;line-height:1.5;color:#71717a;word-break:break-all;">' . $h($block['cta']['fallback_label'] ?? 'Link diretto:') . ' <a href="' . $url . '" style="color:#a1a1aa;text-decoration:underline;">' . $url . '</a></p>';
        }
    }

    if (!empty($block['callout']) && !empty($block['callout']['text'])) {
        $cType = (string)($block['callout']['type'] ?? 'info');
        $cStyle = match ($cType) {
            'danger'  => ['bg' => '#2a1116', 'border' => '#7f1d1d', 'color' => '#fecaca'],
            'warn'    => ['bg' => '#291d08', 'border' => '#78350f', 'color' => '#fde68a'],
            'success' => ['bg' => '#0b2615', 'border' => '#14532d', 'color' => '#bbf7d0'],
            default   => ['bg' => '#111c2d', 'border' => '#1e3a5f', 'color' => '#bae6fd'],
        };
        $parts[] = "<div style=\"margin:16px 0 0;padding:12px 15px;background-color:{$cStyle['bg']};border:1px solid {$cStyle['border']};border-radius:10px;font-size:13px;line-height:1.55;color:{$cStyle['color']};\">"
            . cripsum_email_rich_text((string)$block['callout']['text'])
            . '</div>';
    }

    if (!empty($block['secondary_note'])) {
        $parts[] = '<p style="margin:14px 0 0;font-size:12.5px;line-height:1.55;color:#71717a;">' . cripsum_email_rich_text((string)$block['secondary_note']) . '</p>';
    }

    return implode("\n", $parts);
}

/**
 * Genera HTML e Plain Text completi del Design System Cripsum™.
 *
 * $opts:
 *   'category'   => 'account'|'security'|'commerce'|'premium'|'warn'|'ban'|'unban'
 *   'lang'       => 'it'|'en' (lingua principale)
 *   'preheader'  => testo anteprima invisibile
 *   'badge'      => etichetta badge custom (facoltativa)
 *   'primary'    => blocco principale (vedi cripsum_email_render_block)
 *   'secondary'  => blocco secondario opzionale (es. versione EN sotto IT per email bilingue)
 *   'footer_note'=> nota extra nel footer (facoltativa)
 *   'unsubscribe'=> ['url' => '...', 'text' => '...'] link «disattiva» nel footer
 *                   (avvisi che si possono spegnere, includes/notification_prefs.php)
 *
 * @return array{html: string, text: string}
 */
function cripsum_render_email(array $opts): array
{
    $h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $siteName = defined('SITE_NAME') ? (string)SITE_NAME : 'Cripsum™';
    $siteUrl = rtrim(defined('SITE_URL') ? (string)SITE_URL : 'https://cripsum.com', '/');
    $lang = (($opts['lang'] ?? 'it') === 'en') ? 'en' : 'it';
    $category = (string)($opts['category'] ?? 'account');
    $theme = cripsum_email_theme($category);
    $badgeText = (string)($opts['badge'] ?? ($lang === 'en' ? $theme['badge_en'] : $theme['badge_it']));
    $preheader = (string)($opts['preheader'] ?? '');

    $primary = is_array($opts['primary'] ?? null) ? $opts['primary'] : [];
    $secondary = is_array($opts['secondary'] ?? null) ? $opts['secondary'] : null;

    $primaryHtml = cripsum_email_render_block($primary, $theme, false);
    $secondaryHtml = '';
    if ($secondary) {
        $secondaryHtml = '
            <tr>
                <td style="padding:0 32px;">
                    <div style="height:1px;background-color:#27272a;margin:4px 0 22px;"></div>
                </td>
            </tr>
            <tr>
                <td style="padding:0 32px 28px;">
                    ' . cripsum_email_render_block($secondary, $theme, true) . '
                </td>
            </tr>';
    }

    $tosPath = $lang === 'en' ? '/en/tos' : '/it/tos';
    $privPath = $lang === 'en' ? '/en/privacy' : '/it/privacy';
    $suppPath = $lang === 'en' ? '/en/supporto' : '/it/supporto';
    $tosLbl = $lang === 'en' ? 'Terms of Service' : 'Termini di servizio';
    $privLbl = $lang === 'en' ? 'Privacy Policy' : 'Informativa privacy';
    $suppLbl = $lang === 'en' ? 'Support' : 'Supporto';
    $autoNote = (string)($opts['footer_note'] ?? ($lang === 'en'
        ? "This is an automated message from {$siteName}. Need help? Write to tos@cripsum.com."
        : "Questa è un'email automatica inviata da {$siteName}. Hai bisogno di aiuto? Scrivi a tos@cripsum.com."));
    $year = date('Y');
    $unsub = !empty($opts['unsubscribe']['url'])
        ? '<p style="margin:0 0 10px;font-size:12px;line-height:1.55;color:#71717a;">' . $h((string)($opts['unsubscribe']['text'] ?? ''))
            . ' <a href="' . $h((string)$opts['unsubscribe']['url']) . '" style="color:#a1a1aa;text-decoration:underline;">' . $h($lang === 'en' ? 'Turn them off' : 'Disattivale') . '</a></p>'
        : '';

    $html = '<!DOCTYPE html>
<html lang="' . $lang . '">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="dark">
    <meta name="supported-color-schemes" content="dark">
    <title>' . $h($primary['title'] ?? $siteName) . '</title>
</head>
<body style="margin:0;padding:0;background-color:#09090b;color:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;-webkit-font-smoothing:antialiased;">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;mso-hide:all;">' . $h($preheader) . '&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;</div>
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color:#09090b;padding:32px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width:580px;background-color:#111114;border:1px solid #27272a;border-radius:20px;overflow:hidden;">
                    <tr>
                        <td style="height:4px;background-color:' . $theme['accent'] . ';font-size:0;line-height:0;">&nbsp;</td>
                    </tr>
                    <tr>
                        <td style="padding:24px 32px 18px;border-bottom:1px solid #1f1f23;">
                            <a href="' . $h($siteUrl) . '" style="text-decoration:none;color:#ffffff;font-size:20px;font-weight:800;letter-spacing:-0.03em;">' . $h($siteName) . '</a>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px 32px ' . ($secondary ? '20px' : '28px') . ';">
                            ' . $primaryHtml . '
                        </td>
                    </tr>
                    ' . $secondaryHtml . '
                    <tr>
                        <td style="padding:20px 32px 24px;background-color:#0d0d10;border-top:1px solid #1f1f23;text-align:center;">
                            <p style="margin:0 0 10px;font-size:12px;line-height:1.55;color:#71717a;">' . $h($autoNote) . '</p>
                            ' . $unsub . '
                            <p style="margin:0 0 8px;font-size:12px;color:#71717a;">
                                <a href="' . $h($siteUrl . $tosPath) . '" style="color:#a1a1aa;text-decoration:none;">' . $h($tosLbl) . '</a>
                                &nbsp;·&nbsp;
                                <a href="' . $h($siteUrl . $privPath) . '" style="color:#a1a1aa;text-decoration:none;">' . $h($privLbl) . '</a>
                                &nbsp;·&nbsp;
                                <a href="' . $h($siteUrl . $suppPath) . '" style="color:#a1a1aa;text-decoration:none;">' . $h($suppLbl) . '</a>
                            </p>
                            <p style="margin:0;font-size:11px;color:#52525b;">© ' . $year . ' ' . $h($siteName) . ' · ' . $h($siteUrl) . '</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>';

    // Costruzione versione Plain Text coerente
    $plainBlock = static function (array $b): string {
        $lines = [];
        if (!empty($b['title'])) $lines[] = strtoupper((string)$b['title']);
        if (!empty($b['intro'])) $lines[] = strip_tags(str_replace('**', '', (string)$b['intro']));
        if (!empty($b['body'])) {
            foreach ((is_array($b['body']) ? $b['body'] : [(string)$b['body']]) as $p) {
                if (trim((string)$p) !== '') $lines[] = strip_tags(str_replace('**', '', (string)$p));
            }
        }
        if (!empty($b['rows'])) {
            foreach ($b['rows'] as $pair) {
                $lines[] = '- ' . ($pair[0] ?? '') . ': ' . ($pair[1] ?? '');
            }
        }
        if (!empty($b['bullets'])) {
            foreach ($b['bullets'] as $item) {
                $lines[] = '* ' . strip_tags(str_replace('**', '', (string)$item));
            }
        }
        if (!empty($b['cta']['url'])) {
            $lines[] = ($b['cta']['label'] ?? 'Apri') . ': ' . $b['cta']['url'];
        }
        if (!empty($b['callout']['text'])) {
            $lines[] = '[' . strip_tags(str_replace('**', '', (string)$b['callout']['text'])) . ']';
        }
        if (!empty($b['secondary_note'])) {
            $lines[] = strip_tags(str_replace('**', '', (string)$b['secondary_note']));
        }
        return implode("\n\n", $lines);
    };

    $textParts = [$siteName, $plainBlock($primary)];
    if ($secondary) {
        $textParts[] = "----------------------------------------\n" . $plainBlock($secondary);
    }
    $textParts[] = $autoNote . "\n" . $siteUrl;
    if (!empty($opts['unsubscribe']['url'])) {
        $textParts[] = trim((string)($opts['unsubscribe']['text'] ?? '')) . ' ' . $opts['unsubscribe']['url'];
    }

    return [
        'html' => $html,
        'text' => implode("\n\n", $textParts),
    ];
}

/**
 * Invia un'email multipart/alternative (Plain Text + HTML) con il design system Cripsum™.
 */
function cripsum_send_email(string $toEmail, string $subject, array $renderOpts, ?string $replyTo = null, array $extraHeaders = []): bool
{
    $toEmail = trim($toEmail);
    if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $fromName = defined('FROM_NAME') ? (string)FROM_NAME : 'Cripsum™';
    $fromEmail = defined('FROM_EMAIL') ? (string)FROM_EMAIL : 'noreply@cripsum.com';
    $reply = $replyTo ?: $fromEmail;

    $rendered = cripsum_render_email($renderOpts);
    $boundary = 'cripsum_' . bin2hex(random_bytes(12));

    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        'From: ' . cripsum_email_mime($fromName) . ' <' . $fromEmail . '>',
        'Reply-To: ' . $reply,
        'Return-Path: ' . $fromEmail,
        'X-Mailer: CripsumMail/2.0',
    ];
    // Intestazioni in più (List-Unsubscribe…): mai un a capo dentro.
    foreach ($extraHeaders as $header) {
        $header = str_replace(["\r", "\n"], '', (string)$header);
        if ($header !== '') {
            $headers[] = $header;
        }
    }

    $body = "--{$boundary}\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($rendered['text'])) . "\r\n"
        . "--{$boundary}\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($rendered['html'])) . "\r\n"
        . "--{$boundary}--\r\n";

    $ok = @mail($toEmail, cripsum_email_mime($subject), $body, implode("\r\n", $headers));
    if (!$ok) {
        error_log('[cripsum_send_email] Invio fallito verso ' . $toEmail . ' (' . $subject . ')');
    }
    return $ok;
}

/** Helper dedicato per l'email di reset password (usato da it/invia_link.php e en/invia_link.php). */
function cripsum_send_password_reset_email(string $email, string $username, string $resetLink, string $lang = 'it'): bool
{
    $site = defined('SITE_NAME') ? (string)SITE_NAME : 'Cripsum™';
    $isEn = $lang === 'en';
    $name = $username !== '' ? $username : ($isEn ? 'there' : 'utente');

    $subject = $isEn
        ? "Reset your password - {$site}"
        : "Reimposta la tua password - {$site}";

    $opts = [
        'category' => 'security',
        'lang' => $isEn ? 'en' : 'it',
        'preheader' => $isEn
            ? 'Use this link within 1 hour to choose a new password.'
            : 'Usa questo link entro 1 ora per scegliere una nuova password.',
        'primary' => $isEn ? [
            'title' => 'Reset your password',
            'intro' => "Hi **{$name}**, we received a request to reset the password for your {$site} account.",
            'body' => 'Click the button below to choose a new password. For your safety, this link expires automatically in **1 hour** and can only be used once.',
            'cta' => [
                'label' => 'Choose a new password',
                'url' => $resetLink,
                'show_fallback' => true,
                'fallback_label' => 'If the button does not work, copy this link:',
            ],
            'callout' => [
                'type' => 'warn',
                'text' => 'Did not request this? You can safely ignore this email — your current password will stay unchanged.',
            ],
        ] : [
            'title' => 'Reimposta la tua password',
            'intro' => "Ciao **{$name}**, abbiamo ricevuto una richiesta per reimpostare la password del tuo account {$site}.",
            'body' => 'Clicca sul pulsante qui sotto per scegliere una nuova password. Per la tua sicurezza, questo link scade automaticamente tra **1 ora** ed è monouso.',
            'cta' => [
                'label' => 'Scegli una nuova password',
                'url' => $resetLink,
                'show_fallback' => true,
                'fallback_label' => 'Se il pulsante non funziona, copia questo link:',
            ],
            'callout' => [
                'type' => 'warn',
                'text' => 'Non hai richiesto tu il reset? Puoi ignorare tranquillamente questa email: la tua password attuale resterà invariata.',
            ],
        ],
    ];

    return cripsum_send_email($email, $subject, $opts);
}

/**
 * Catalogo anteprime per il pannello admin (mostra tutti i template reali renderizzati).
 */
function cripsum_email_preview_catalog(): array
{
    $site = defined('SITE_NAME') ? (string)SITE_NAME : 'Cripsum™';
    $url = rtrim(defined('SITE_URL') ? (string)SITE_URL : 'https://cripsum.com', '/');

    return [
        'verification' => [
            'label' => 'Verifica Email (Registrazione)',
            'opts' => [
                'category' => 'account',
                'lang' => 'it',
                'preheader' => 'Conferma il tuo indirizzo email per attivare il tuo account.',
                'primary' => [
                    'title' => 'Verifica il tuo indirizzo email',
                    'intro' => "Ciao **mario_rossi**, benvenuto su **{$site}**!",
                    'body' => 'Ti manca un solo passaggio per completare la registrazione e accedere a tutte le funzioni del sito.',
                    'cta' => ['label' => 'Verifica la tua email', 'url' => $url . '/it/verifica-email?token=esempio', 'show_fallback' => true],
                    'callout' => ['type' => 'info', 'text' => 'Questo link scadrà tra **24 ore** per motivi di sicurezza.'],
                ],
            ],
        ],
        'welcome' => [
            'label' => 'Benvenuto post-verifica',
            'opts' => [
                'category' => 'account',
                'lang' => 'it',
                'preheader' => 'Il tuo account è attivo! Scopri lootbox, profili e community.',
                'primary' => [
                    'title' => "Benvenuto su {$site}!",
                    'intro' => 'Ciao **mario_rossi**, il tuo indirizzo email è stato verificato con successo.',
                    'bullets' => [
                        'Personalizza il tuo **profilo** con musica, badge, avatar e tema',
                        'Apri le **Lootbox** e colleziona personaggi rari e segreti',
                        'Completa **missioni e achievement** per guadagnare Godos',
                        'Partecipa alla **community**, alle chat e ai duelli',
                    ],
                    'cta' => ['label' => 'Vai alla Home', 'url' => $url . '/it/home'],
                ],
            ],
        ],
        'password_reset' => [
            'label' => 'Reset Password',
            'opts' => [
                'category' => 'security',
                'lang' => 'it',
                'preheader' => 'Usa questo link entro 1 ora per scegliere una nuova password.',
                'primary' => [
                    'title' => 'Reimposta la tua password',
                    'intro' => "Ciao **mario_rossi**, abbiamo ricevuto una richiesta per reimpostare la password del tuo account {$site}.",
                    'body' => 'Clicca sul pulsante qui sotto per scegliere una nuova password. Il link scade automaticamente tra **1 ora**.',
                    'cta' => ['label' => 'Scegli una nuova password', 'url' => $url . '/it/reset_password.php?token=esempio', 'show_fallback' => true],
                    'callout' => ['type' => 'warn', 'text' => 'Non hai richiesto tu il reset? Puoi ignorare questa email: la tua password attuale resterà invariata.'],
                ],
            ],
        ],
        'security_notice' => [
            'label' => 'Avviso Sicurezza (Nuovo accesso / 2FA)',
            'opts' => [
                'category' => 'security',
                'lang' => 'it',
                'preheader' => 'Nuovo accesso rilevato sul tuo account.',
                'primary' => [
                    'title' => 'Sicurezza: nuovo accesso rilevato',
                    'intro' => 'Ciao **mario_rossi**, abbiamo rilevato un nuovo accesso al tuo account da un IP o dispositivo diverso dal solito.',
                    'rows' => [
                        ['Data e ora', date('d/m/Y H:i')],
                        ['Indirizzo IP', '93.70.100.179'],
                        ['Posizione approssimativa', 'Milano, Lombardia, Italia'],
                        ['Dispositivo', 'Chrome · Windows 10/11'],
                    ],
                    'cta' => ['label' => 'Controlla i dispositivi', 'url' => $url . '/it/impostazioni'],
                    'callout' => ['type' => 'warn', 'text' => 'Se non sei stato tu, cambia subito password e scollega le sessioni attive dalle Impostazioni.'],
                ],
            ],
        ],
        'purchase_receipt' => [
            'label' => 'Ricevuta Acquisto (Premium / Shards)',
            'opts' => [
                'category' => 'commerce',
                'lang' => 'it',
                'preheader' => 'Conferma del tuo acquisto su Cripsum™.',
                'primary' => [
                    'title' => 'Conferma del tuo acquisto',
                    'intro' => 'Ciao **mario_rossi**, abbiamo ricevuto il tuo pagamento e accreditato il contenuto sul tuo account.',
                    'rows' => [
                        ['Prodotto', '160 Godo Shards'],
                        ['Dettagli', 'Bonus primo acquisto (×2)'],
                        ['Importo', '4,99 EUR'],
                        ['Data', date('d/m/Y H:i')],
                        ['Pagamento', 'Stripe'],
                        ['ID ordine', 'cs_live_example_123456'],
                    ],
                    'callout' => ['type' => 'info', 'text' => 'Hai acconsentito alla fornitura immediata del contenuto digitale prendendo atto della perdita del diritto di recesso di 14 giorni (art. 59, lett. o, Codice del Consumo).'],
                ],
            ],
        ],
        'premium_gift' => [
            'label' => 'Regalo Cripsum™ Premium',
            'opts' => [
                'category' => 'premium',
                'lang' => 'it',
                'preheader' => 'Qualcuno ti ha regalato Cripsum™ Premium!',
                'primary' => [
                    'title' => 'Hai ricevuto Cripsum™ Premium in regalo!',
                    'intro' => 'Ciao **mario_rossi**, **cripsum** ti ha appena regalato **Cripsum™ Premium**!',
                    'bullets' => [
                        '**Badge Premium** esclusivo sul tuo profilo',
                        '**25.000 Godos** bonus accreditati subito',
                        '**500 Godos** extra riscattabili ogni giorno nelle Lootbox',
                        '**Boost ×2** su tutte le missioni giornaliere e settimanali',
                    ],
                    'cta' => ['label' => 'Scopri i tuoi vantaggi', 'url' => $url . '/it/impostazioni'],
                ],
            ],
        ],
        'deletion_scheduled' => [
            'label' => 'Cancellazione Account Programmata',
            'opts' => [
                'category' => 'security',
                'lang' => 'it',
                'preheader' => 'Hai 30 giorni per annullare la cancellazione del tuo account.',
                'primary' => [
                    'title' => 'Cancellazione account programmata',
                    'intro' => 'Ciao **mario_rossi**, abbiamo ricevuto la richiesta di eliminazione del tuo account.',
                    'rows' => [
                        ['Data eliminazione definitiva', date('d/m/Y', strtotime('+30 days'))],
                        ['Periodo di ripensamento', '30 giorni'],
                    ],
                    'body' => 'Hai cambiato idea? Accedi di nuovo prima di quella data per annullare automaticamente la cancellazione.',
                    'cta' => ['label' => 'Accedi per annullare', 'url' => $url . '/it/accedi'],
                ],
            ],
        ],
        'mod_warn' => [
            'label' => 'Moderazione — Avviso (Warn)',
            'opts' => [
                'category' => 'warn',
                'lang' => 'it',
                'preheader' => 'Hai ricevuto un avviso di moderazione sul tuo account.',
                'primary' => [
                    'title' => 'Hai ricevuto un avviso (Warn)',
                    'intro' => 'Ciao **mario_rossi**, lo staff ha emesso un avviso disciplinare sul tuo account per una violazione dei Termini di servizio.',
                    'rows' => [
                        ['Gravità', 'Media (2 punti)'],
                        ['Motivo', 'Uso di autoclicker / automazione nelle lootbox'],
                        ['Scadenza avviso', date('d/m/Y', strtotime('+90 days'))],
                        ['Avvisi attivi totali', '2 avvisi (3 punti)'],
                    ],
                    'cta' => ['label' => 'Controlla lo stato dell\'account', 'url' => $url . '/it/impostazioni#stato-account'],
                    'callout' => ['type' => 'warn', 'text' => 'Ulteriori violazioni possono comportare la sospensione o il ban definitivo. Se ritieni si tratti di un errore, puoi chiedere un ricorso da **Impostazioni → Stato dell\'account**, sotto l\'avviso (uno per provvedimento, entro 6 mesi).'],
                ],
            ],
        ],
        'mod_ban' => [
            'label' => 'Moderazione — Ban / Sospensione',
            'opts' => [
                'category' => 'ban',
                'lang' => 'it',
                'preheader' => 'Il tuo account Cripsum™ è stato sospeso.',
                'primary' => [
                    'title' => 'Il tuo account è stato sospeso',
                    'intro' => 'Ciao **mario_rossi**, il tuo account è stato sospeso dallo staff per violazione dei Termini di servizio.',
                    'rows' => [
                        ['Provvedimento', 'Sospensione temporanea (7 giorni)'],
                        ['Fine sospensione', date('d/m/Y H:i', strtotime('+7 days'))],
                        ['Motivo', 'Uso ripetuto di script automatici nelle lootbox'],
                    ],
                    'callout' => ['type' => 'danger', 'text' => 'Non è consentito creare altri account per aggirare il ban. Se ritieni che la decisione sia errata, puoi chiedere un ricorso entro 6 mesi: accedi con il tuo account e trovi il modulo nella pagina della sospensione (un ricorso per provvedimento).'],
                ],
            ],
        ],
        'mod_unban' => [
            'label' => 'Moderazione — Revoca Ban (Unban)',
            'opts' => [
                'category' => 'unban',
                'lang' => 'it',
                'preheader' => 'La sospensione sul tuo account è stata rimossa.',
                'primary' => [
                    'title' => 'Sospensione rimossa',
                    'intro' => 'Ciao **mario_rossi**, il ban sul tuo account è stato revocato dallo staff. Ora puoi tornare ad accedere normalmente.',
                    'cta' => ['label' => 'Accedi a Cripsum™', 'url' => $url . '/it/accedi'],
                    'callout' => ['type' => 'success', 'text' => 'Ti invitiamo a rispettare i Termini di servizio per mantenere il tuo account in regola.'],
                ],
            ],
        ],
    ];
}
