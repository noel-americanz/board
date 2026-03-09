<?php

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

/**
 * Sends the daily board email via PHPMailer / SMTP.
 */
final class EmailSender
{
    /**
     * Send the board HTML to the configured recipients.
     *
     * @param  string   $htmlBody       Full HTML email body
     * @param  string[] $bccAddresses   Additional BCC recipients from form
     * @throws Exception
     */
    public static function send(string $htmlBody, array $bccAddresses = []): void
    {
        $mail = new PHPMailer(true);

        $mail->isSMTP();
        $mail->Host       = Config::SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = Config::SMTP_USER;
        $mail->Password   = Config::SMTP_PASS;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port       = Config::SMTP_PORT;

        $mail->setFrom(Config::SMTP_FROM, Config::SMTP_FROM_NAME);
        $mail->addReplyTo(Config::SMTP_REPLY_TO);

        // Always-BCC list (Scott, Noel, etc.)
        foreach (Config::SMTP_ALWAYS_BCC as $bcc) {
            $mail->addBCC($bcc);
        }

        // Dynamic BCC list from form
        foreach ($bccAddresses as $address) {
            $address = trim($address);
            if ($address !== '') {
                $mail->addBCC($address);
            }
        }

        $mail->isHTML(true);
        $mail->Subject = 'Daily Service Update';
        $mail->Body    = $htmlBody;

        $mail->send();
    }

    /**
     * Send raw debug POST data to the debug email address.
     */
    public static function sendDebug(array $postData): void
    {
        $message = '';
        foreach ($postData as $key => $value) {
            $message .= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . ":\n"
                      . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . "\n\n";
        }

        mail(Config::DEBUG_EMAIL, 'DEBUG INFO FROM SCOTT', $message);
    }
}
