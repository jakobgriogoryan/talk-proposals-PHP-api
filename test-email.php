<?php

/**
 * Test email sending via SMTP (Mailtrap)
 * 
 * Usage: php test-email.php
 */

require __DIR__ . '/vendor/autoload.php';

use App\Bootstrap\App;
use App\Mail\Mailer;

// Load environment variables
$envFile = __DIR__ . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) {
            continue;
        }
        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            $value = trim($value, '"\'');
            $_ENV[trim($key)] = $value;
            putenv(trim($key) . '=' . $value);
        }
    }
}

$app = App::getInstance();
$config = $app->getConfig();
$mailer = new Mailer($config);

// Test email - use a real email address for Mailtrap
// Note: Mailtrap will capture all emails sent to any address
$to = $argv[1] ?? 'test@example.com';
$subject = 'Test Email from Talk Proposals';
$body = '<html>
<body style="font-family: Arial, sans-serif;">
    <h2>Test Email</h2>
    <p>This is a test email sent via SMTP (Mailtrap).</p>
    <p><strong>Configuration:</strong></p>
    <ul>
        <li>Host: ' . $config->get('mail.host') . '</li>
        <li>Port: ' . $config->get('mail.port') . '</li>
        <li>Encryption: ' . $config->get('mail.encryption') . '</li>
    </ul>
    <p>If you received this in Mailtrap, email configuration is working correctly!</p>
</body>
</html>';

echo "=== Email Configuration Test ===\n";
echo "SMTP Host: " . $config->get('mail.host') . "\n";
echo "SMTP Port: " . $config->get('mail.port') . "\n";
echo "SMTP Username: " . ($config->get('mail.username') ?: '(not set)') . "\n";
echo "Encryption: " . $config->get('mail.encryption') . "\n";
echo "From: " . $config->get('mail.from_address') . "\n";
echo "To: {$to}\n";
echo "Subject: {$subject}\n";
echo "---\n";

$result = $mailer->send($to, $subject, $body);

if ($result) {
    echo "✓ Email sent successfully via SMTP!\n";
    echo "\nCheck your Mailtrap inbox: https://mailtrap.io/inboxes\n";
    echo "Note: Mailtrap captures all emails regardless of recipient address.\n";
} else {
    echo "✗ Failed to send email. Check error logs above.\n";
}
