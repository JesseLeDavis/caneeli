<?php
// Transactional email helper (SMTP via PHPMailer).
//
// send_mail() is intentionally fail-safe: if SMTP isn't configured, or sending
// throws, it logs and returns false instead of bubbling an exception. Callers
// (the Stripe webhook, the admin fulfill flow) must never break because an
// email couldn't go out.

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

/**
 * Plain-text version of an HTML email, for the text part every email carries.
 * Keeps line and paragraph breaks and link addresses, and drops the <head>
 * (CSS and title) and the hidden preheader, which strip_tags() alone would
 * leave in. Spam filters compare the two parts, so they should read alike.
 */
function html_to_text($html)
{
    $t = preg_replace('#<head\b.*?</head>#is', '', (string) $html);
    $t = preg_replace('#<(style|script)\b.*?</\1>#is', '', $t);
    $t = preg_replace('#<div[^>]*display:\s*none[^>]*>.*?</div>#is', '', $t);
    // Links whose text isn't already the address: "text (url)".
    $t = preg_replace_callback('#<a\b[^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', function ($m) {
        $text = trim(strip_tags($m[2]));
        $href = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
        if ($text === '') return '';
        return stripos($href, 'mailto:') === 0 || stripos($href, preg_replace('#^https?://#', '', $text)) !== false
            ? $text
            : "$text ($href)";
    }, $t);
    $t = preg_replace('#<br\s*/?>#i', "\n", $t);
    $t = preg_replace('#</(p|div|h[1-6]|tr|li|table|blockquote)>#i', "\n\n", $t);
    $t = html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8');
    $t = str_replace("\xC2\xA0", ' ', $t);
    $lines = array_map(fn ($l) => trim(preg_replace('/[ \t]+/', ' ', $l)), explode("\n", $t));
    return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
}

/**
 * Send a single HTML email.
 *
 * @param string      $toEmail Recipient address
 * @param string      $toName  Recipient display name
 * @param string      $subject Subject line
 * @param string      $html    HTML body (full document)
 * @param string      $altText Plain-text fallback (auto-derived if empty)
 * @param string|null $bcc     Optional BCC address
 * @param string|null $replyTo Optional Reply-To address (e.g. so replies reach Annie)
 * @return bool  true on success, false if not configured or send failed
 */
function send_mail($toEmail, $toName, $subject, $html, $altText = '', $bcc = null, $replyTo = null)
{
    $toEmail = trim((string) $toEmail);
    if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        error_log("send_mail: missing/invalid recipient for subject \"$subject\"");
        return false;
    }
    // Test site: every email goes to one inbox instead of its real recipient
    // (sample customers are fake, and Annie shouldn't get test order copies).
    // Set MAIL_TEST_INBOX in .env.test; without it the test site sends nothing.
    if (defined('APP_ENV') && APP_ENV === 'test') {
        $inbox = trim((string) (defined('MAIL_TEST_INBOX') ? MAIL_TEST_INBOX : ''));
        if (!filter_var($inbox, FILTER_VALIDATE_EMAIL)) {
            error_log("send_mail: test site, no MAIL_TEST_INBOX — skipping \"$subject\" to $toEmail");
            return false;
        }
        $subject = "[TEST for $toEmail] $subject";
        $toEmail = $inbox;
        $bcc     = null;
    }
    if (SMTP_HOST === '' || MAIL_FROM_EMAIL === '') {
        error_log("send_mail: SMTP not configured — skipping email \"$subject\" to $toEmail");
        return false;
    }

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->Port       = SMTP_PORT;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;
        $mail->SMTPSecure = SMTP_SECURE === 'ssl'
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
        $mail->addAddress($toEmail, $toName !== '' ? $toName : $toEmail);
        if ($bcc) {
            $mail->addBCC($bcc);
        }
        if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $mail->addReplyTo($replyTo);
        }

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $html;
        $mail->AltBody = $altText !== '' ? $altText : html_to_text($html);

        $mail->send();
        return true;
    } catch (PHPMailerException $e) {
        error_log('send_mail failed: ' . $mail->ErrorInfo);
        return false;
    } catch (\Throwable $e) {
        error_log('send_mail failed: ' . $e->getMessage());
        return false;
    }
}
