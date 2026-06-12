<?php
require_once __DIR__ . '/config.php';

/**
 * Send an HTML email via SMTP (socket-based, no external library needed)
 * or fall back to PHP mail().
 *
 * For production use, replace this with PHPMailer:
 *   composer require phpmailer/phpmailer
 */
function sendMail(string $to, string $toName, string $subject, string $htmlBody): bool {
    if (!MAIL_ENABLED) return true;

    if (MAIL_DRIVER === 'smtp') {
        return _smtpSend($to, $toName, $subject, $htmlBody);
    }
    // Fallback: PHP mail()
    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "From: " . MAIL_FROM_NAME . " <" . MAIL_FROM . ">\r\n";
    return mail($to, $subject, $htmlBody, $headers);
}

/**
 * Minimal SMTP sender using PHP sockets (no library dependency)
 */
function _smtpSend(string $to, string $toName, string $subject, string $body): bool {
    try {
        $host   = SMTP_HOST;
        $port   = SMTP_PORT;
        $secure = SMTP_SECURE; // tls|ssl|''

        // Build full email
        $date      = date('r');
        $msgId     = '<' . md5(uniqid()) . '@' . gethostname() . '>';
        $boundary  = md5(uniqid('b'));
        $fromName  = MAIL_FROM_NAME;
        $fromEmail = MAIL_FROM;

        $rawMsg = "Date: $date\r\n"
                . "Message-ID: $msgId\r\n"
                . "From: $fromName <$fromEmail>\r\n"
                . "To: $toName <$to>\r\n"
                . "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n"
                . "MIME-Version: 1.0\r\n"
                . "Content-Type: multipart/alternative; boundary=\"$boundary\"\r\n\r\n"
                . "--$boundary\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n\r\n"
                . strip_tags($body) . "\r\n\r\n"
                . "--$boundary\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\n\r\n"
                . $body . "\r\n\r\n"
                . "--$boundary--\r\n";

        // Open socket
        $errNo  = 0; $errStr = '';
        $socket = ($secure === 'ssl')
            ? fsockopen("ssl://$host", $port, $errNo, $errStr, 10)
            : fsockopen($host,          $port, $errNo, $errStr, 10);

        if (!$socket) throw new \RuntimeException("Socket: $errStr ($errNo)");

        $read = fn() => fgets($socket, 1024);
        $send = function(string $cmd) use ($socket, $read) {
            fwrite($socket, $cmd . "\r\n");
            return $read();
        };

        $read(); // 220 greeting
        $send("EHLO " . gethostname());
        // Read multi-line EHLO
        while (($line = $read()) && substr($line, 3, 1) === '-');

        if ($secure === 'tls') {
            $send("STARTTLS");
            stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            $send("EHLO " . gethostname());
            while (($line = $read()) && substr($line, 3, 1) === '-');
        }

        if (SMTP_AUTH) {
            $send("AUTH LOGIN");
            $send(base64_encode(SMTP_USER));
            $send(base64_encode(SMTP_PASS));
        }

        $send("MAIL FROM:<$fromEmail>");
        $send("RCPT TO:<$to>");
        $send("DATA");
        fwrite($socket, $rawMsg . ".\r\n");
        $read();
        $send("QUIT");
        fclose($socket);
        return true;
    } catch (\Throwable $e) {
        error_log('[ZT-Mailer] ' . $e->getMessage());
        return false;
    }
}
