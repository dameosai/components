<?php
declare(strict_types=1);

/**
 * Centralized SMTP configuration & mail helper for all DameosAI projects.
 * Interlinked with ../db/db.php (.env loader & base path) and ../db/PHPMailer.
 *
 * All credentials are loaded from the centralized parent .env file.
 * Logs are written as structured JSON to logs/smtp.log (never logging passwords or message bodies).
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

$dbDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'db';
require_once $dbDir . DIRECTORY_SEPARATOR . 'db.php';
require_once $dbDir . DIRECTORY_SEPARATOR . 'PHPMailer' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Exception.php';
require_once $dbDir . DIRECTORY_SEPARATOR . 'PHPMailer' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'PHPMailer.php';
require_once $dbDir . DIRECTORY_SEPARATOR . 'PHPMailer' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'SMTP.php';

if (!function_exists('dameos_smtp_log')) {
    /**
     * @param array<string, mixed> $context
     */
    function dameos_smtp_log(string $level, string $event, string $message, array $context = []): void
    {
        $logDir = dameos_base_path() . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }

        // Strip sensitive keys defensively
        foreach (['pass', 'password', 'secret', 'token', 'body', 'html'] as $sensitive) {
            unset($context[$sensitive]);
        }

        $entry = array_merge([
            'ts' => gmdate('Y-m-d\TH:i:s\Z'),
            'level' => strtolower($level),
            'request_id' => dameos_request_id(),
            'component' => 'smtp',
            'event' => $event,
            'message' => $message,
            'script' => $_SERVER['SCRIPT_NAME'] ?? (PHP_SAPI === 'cli' ? 'cli' : 'unknown'),
        ], $context);

        $line = json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL;
        @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'smtp.log', $line, FILE_APPEND | LOCK_EX);
    }
}

if (!function_exists('dameos_smtp_sender')) {
    function dameos_smtp_sender(string $mailbox = 'no_reply'): string
    {
        dameos_load_env();

        $keyMap = [
            'info'       => 'SMTP_USER_INFO',
            'services'   => 'SMTP_USER_SERVICES',
            'promotion'  => 'SMTP_USER_PROMOTION',
            'internship' => 'SMTP_USER_INTERNSHIP',
            'learning'   => 'SMTP_USER_LEARNING',
            'support'    => 'SMTP_USER_SUPPORT',
            'no_reply'   => 'SMTP_USER_NO_REPLY',
            'noreply'    => 'SMTP_USER_NO_REPLY',
            'no-reply'   => 'SMTP_USER_NO_REPLY',
        ];

        $normalized = strtolower(trim($mailbox));
        $envKey = $keyMap[$normalized] ?? 'SMTP_USER_NO_REPLY';
        $address = trim((string) (dameos_env($envKey, '') ?? ''));

        if ($address === '') {
            $address = trim((string) (dameos_env('SMTP_USER', '') ?? ''));
        }

        return $address;
    }
}

if (!function_exists('dameos_mailer')) {
    function dameos_mailer(string $fromKey = 'no_reply', string $fromName = 'DameosAI'): PHPMailer
    {
        dameos_load_env();

        $host   = trim((string) (dameos_env('SMTP_HOST', '') ?? ''));
        $port   = (int) (dameos_env('SMTP_PORT', '587') ?? '587');
        $secure = strtolower(trim((string) (dameos_env('SMTP_SECURE', 'tls') ?? 'tls')));
        $user   = trim((string) (dameos_env('SMTP_USER', '') ?? ''));
        $pass   = (string) (dameos_env('SMTP_PASS', '') ?? '');
        $from   = dameos_smtp_sender($fromKey);

        if ($host === '' || $user === '' || $pass === '' || $from === '') {
            dameos_smtp_log('error', 'config_missing', 'SMTP configuration is incomplete in .env.', [
                'host' => $host,
                'port' => $port,
                'from_key' => $fromKey,
                'has_user' => $user !== '',
                'has_pass' => $pass !== '',
            ]);
            throw new RuntimeException('SMTP configuration is incomplete.');
        }

        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = $host;
        $mail->SMTPAuth   = true;
        $mail->Username   = $user;
        $mail->Password   = $pass;
        $mail->SMTPSecure = ($secure === 'ssl') ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = $port;
        $mail->CharSet    = PHPMailer::CHARSET_UTF8;
        $mail->Timeout    = 10;

        $mail->setFrom($from, $fromName);

        return $mail;
    }
}

if (!function_exists('dameos_send_mail')) {
    function dameos_send_mail(
        string $to,
        string $subject,
        string $htmlBody,
        string $textBody = '',
        string $fromKey = 'no_reply',
        string $fromName = 'DameosAI'
    ): bool {
        $to = trim($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            dameos_smtp_log('warning', 'invalid_recipient', 'Rejected invalid recipient email.', [
                'from_key' => $fromKey,
            ]);
            return false;
        }

        try {
            $mail = dameos_mailer($fromKey, $fromName);
            $mail->addAddress($to);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $htmlBody;
            $mail->AltBody = $textBody !== '' ? $textBody : strip_tags($htmlBody);

            $mail->send();

            dameos_smtp_log('info', 'sent', 'Email sent successfully.', [
                'from_key' => $fromKey,
            ]);
            return true;
        } catch (PHPMailerException $e) {
            dameos_smtp_log('error', 'send_failed', 'PHPMailer failed to send email.', [
                'from_key' => $fromKey,
                'error' => $e->getMessage(),
            ]);
            return false;
        } catch (Throwable $e) {
            dameos_smtp_log('error', 'send_failed', 'Unexpected error while sending email.', [
                'from_key' => $fromKey,
            ]);
            return false;
        }
    }
}
