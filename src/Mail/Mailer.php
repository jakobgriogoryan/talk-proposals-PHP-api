<?php

declare(strict_types=1);

namespace App\Mail;

use App\Config\Config;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;
use RuntimeException;

/**
 * Simple mailer using PHP's mail() function or SMTP via PHPMailer.
 */
final class Mailer
{
    public function __construct(
        private Config $config
    ) {
    }

    /**
     * Send an email.
     */
    public function send(string $to, string $subject, string $body, ?string $fromName = null, ?string $fromAddress = null): bool
    {
        $mailer = $this->config->get('mail.mailer', 'smtp');
        
        if ($mailer === 'smtp') {
            return $this->sendViaSmtp($to, $subject, $body, $fromName, $fromAddress);
        }
        
        if ($mailer === 'sendmail' || $mailer === 'mail') {
            return $this->sendViaMail($to, $subject, $body, $fromName, $fromAddress);
        }
        
        if ($mailer === 'log') {
            return $this->logEmail($to, $subject, $body);
        }
        
        throw new RuntimeException("Unsupported mail driver: {$mailer}");
    }

    private function sendViaSmtp(string $to, string $subject, string $body, ?string $fromName, ?string $fromAddress): bool
    {
        $mail = new PHPMailer(true);
        
        $fromAddress = $fromAddress ?? $this->config->get('mail.from_address', 'noreply@talkproposals.local');
        $fromName = $fromName ?? $this->config->get('mail.from_name', 'Talk Proposals');
        $host = $this->config->get('mail.host', 'smtp.mailtrap.io');
        $port = $this->config->get('mail.port', 2525);
        $username = $this->config->get('mail.username', '');
        $password = $this->config->get('mail.password', '');
        $encryption = $this->config->get('mail.encryption', 'tls');
        
        try {
            // Server settings
            $mail->isSMTP();
            $mail->Host = $host;
            $mail->SMTPAuth = !empty($username) && !empty($password);
            $mail->Username = $username;
            $mail->Password = $password;
            $mail->Port = $port;
            
            // Encryption
            if ($encryption === 'ssl') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($encryption === 'tls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            }
            
            // Optional: Enable verbose debug output (for testing)
            // $mail->SMTPDebug = SMTP::DEBUG_SERVER;
            
            // Recipients
            $mail->setFrom($fromAddress, $fromName);
            $mail->addAddress($to);
            
            // Content
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $body;
            $mail->CharSet = 'UTF-8';
            
            $mail->send();
            error_log("Email sent successfully via SMTP to: {$to}, subject: {$subject}");
            return true;
        } catch (Exception $e) {
            error_log("Failed to send email via SMTP to: {$to}, subject: {$subject}, error: {$mail->ErrorInfo}");
            return false;
        }
    }

    private function sendViaMail(string $to, string $subject, string $body, ?string $fromName, ?string $fromAddress): bool
    {
        $fromAddress = $fromAddress ?? $this->config->get('mail.from_address', 'noreply@talkproposals.local');
        $fromName = $fromName ?? $this->config->get('mail.from_name', 'Talk Proposals');
        
        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . $this->encodeHeader($fromName, $fromAddress),
        ];
        
        $result = mail($to, $subject, $body, implode("\r\n", $headers));
        
        if (!$result) {
            error_log("Failed to send email to: {$to}");
        }
        
        return $result;
    }

    private function logEmail(string $to, string $subject, string $body): bool
    {
        $logPath = dirname(__DIR__, 2) . '/storage/logs/mail.log';
        $logDir = dirname($logPath);
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }
        
        $logEntry = sprintf(
            "[%s] To: %s | Subject: %s\n%s\n%s\n",
            date('Y-m-d H:i:s'),
            $to,
            $subject,
            str_repeat('-', 80),
            $body
        );
        
        file_put_contents($logPath, $logEntry, FILE_APPEND);
        return true;
    }

    private function encodeHeader(string $name, string $email): string
    {
        if (preg_match('/[^\x20-\x7E]/', $name)) {
            return '=?UTF-8?B?' . base64_encode($name) . '?= <' . $email . '>';
        }
        return "{$name} <{$email}>";
    }
}
