<?php
// Email sending.
// 1. If vendor/autoload.php exists (Composer / PHPMailer), PHPMailer is used.
// 2. Otherwise the built-in SMTP sender is used, then PHP's mail() as a last resort.
// Failures are logged and remembered in mail_last_error(); they never break the guest's booking.

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

$GLOBALS['mail_error'] = '';

function mail_last_error(): string
{
    return (string)($GLOBALS['mail_error'] ?? '');
}

function mail_fail(string $message): bool
{
    $GLOBALS['mail_error'] = $message;
    error_log('Mail error: ' . $message);
    return false;
}

function send_email(string $to, string $subject, string $html, array $attachments = []): bool
{
    $GLOBALS['mail_error'] = '';
    $autoload = __DIR__ . '/../vendor/autoload.php';
    if (is_file($autoload)) {
        require_once $autoload;
        return phpmailer_send($to, $subject, $html, $attachments);
    }
    if (MAIL_DRIVER === 'smtp') {
        return smtp_send($to, $subject, $html);
    }
    $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n"
             . 'From: ' . MAIL_FROM_NAME . ' <' . MAIL_FROM . ">\r\n";
    return mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, $headers)
        ?: mail_fail('PHP mail() could not send the message.');
}

function phpmailer_send(string $to, string $subject, string $html, array $attachments = []): bool
{
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = MAIL_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = MAIL_USER;
        $mail->Password   = MAIL_PASS;
        $mail->SMTPSecure = MAIL_PORT === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = MAIL_PORT;
        $mail->Timeout    = 15;
        $mail->CharSet    = 'UTF-8';
        $mail->SMTPDebug  = 0;

        $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $html;
        $mail->AltBody = trim(strip_tags(str_replace(['<br>', '</p>', '</tr>'], "\n", $html)));
        foreach ($attachments as $a) {
            $mail->addStringAttachment($a['data'], $a['name'], 'base64', 'application/pdf');
        }
        $mail->send();
        return true;
    } catch (MailException $ex) {
        return mail_fail($mail->ErrorInfo ?: $ex->getMessage());
    } catch (Throwable $ex) {
        return mail_fail($ex->getMessage());
    }
}

// ---- Built-in SMTP sender (used only when PHPMailer is not installed) ----

function smtp_expect($sock, ?string $command, array $codes): bool
{
    if ($command !== null) {
        fwrite($sock, $command . "\r\n");
    }
    $response = '';
    while (($line = fgets($sock, 515)) !== false) {
        $response .= $line;
        if (isset($line[3]) && $line[3] === ' ') {
            break;
        }
    }
    $code = (int)substr($response, 0, 3);
    if (!in_array($code, $codes, true)) {
        return mail_fail('SMTP server replied: ' . trim($response));
    }
    return true;
}

function smtp_send(string $to, string $subject, string $html): bool
{
    $implicitTls = MAIL_PORT === 465;
    $sock = @fsockopen(($implicitTls ? 'ssl://' : '') . MAIL_HOST, MAIL_PORT, $errno, $errstr, 15);
    if (!$sock) {
        return mail_fail('Could not connect to ' . MAIL_HOST . ': ' . $errstr);
    }
    stream_set_timeout($sock, 15);
    $host = gethostname() ?: 'localhost';

    $ok = smtp_expect($sock, null, [220]) && smtp_expect($sock, 'EHLO ' . $host, [250]);
    if ($ok && !$implicitTls) {
        $ok = smtp_expect($sock, 'STARTTLS', [220])
            && stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)
            && smtp_expect($sock, 'EHLO ' . $host, [250]);
    }
    $ok = $ok
        && smtp_expect($sock, 'AUTH LOGIN', [334])
        && smtp_expect($sock, base64_encode(MAIL_USER), [334])
        && smtp_expect($sock, base64_encode(MAIL_PASS), [235])
        && smtp_expect($sock, 'MAIL FROM:<' . MAIL_FROM . '>', [250])
        && smtp_expect($sock, 'RCPT TO:<' . $to . '>', [250, 251])
        && smtp_expect($sock, 'DATA', [354]);

    if ($ok) {
        $message = 'From: ' . MAIL_FROM_NAME . ' <' . MAIL_FROM . ">\r\n"
                 . "To: $to\r\n"
                 . 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\n"
                 . 'Date: ' . date('r') . "\r\n"
                 . "MIME-Version: 1.0\r\n"
                 . "Content-Type: text/html; charset=UTF-8\r\n"
                 . "Content-Transfer-Encoding: base64\r\n\r\n"
                 . chunk_split(base64_encode($html));
        fwrite($sock, $message . "\r\n.\r\n");
        $ok = smtp_expect($sock, null, [250]);
    }
    smtp_expect($sock, 'QUIT', [221]);
    fclose($sock);
    return $ok;
}
