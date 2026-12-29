<?php
declare(strict_types=1);

/* ============================================================
 * 1. Dependencies and Namespaces
 * ============================================================ */
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

$dbDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'db';
require_once $dbDir . DIRECTORY_SEPARATOR . 'db.php';
require_once $dbDir . DIRECTORY_SEPARATOR . 'PHPMailer' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Exception.php';
require_once $dbDir . DIRECTORY_SEPARATOR . 'PHPMailer' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'PHPMailer.php';
require_once $dbDir . DIRECTORY_SEPARATOR . 'PHPMailer' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'SMTP.php';

/* ============================================================
 * 2. Structured Logging (logs/smtp.log)
 * ============================================================ */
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

        // Minor: Strip sensitive fields so credentials and email contents are never logged.
        foreach (['pass', 'password', 'user', 'username', 'secret', 'token', 'body', 'html', 'alt_body', 'to'] as $sensitive) {
            unset($context[$sensitive]);
        }

        $entry = array_merge([
            'ts'         => gmdate('Y-m-d\TH:i:s\Z'),
            'level'      => strtolower($level),
            'request_id' => dameos_request_id(),
            'component'  => 'smtp',
            'event'      => $event,
            'message'    => $message,
            'script'     => $_SERVER['SCRIPT_NAME'] ?? (PHP_SAPI === 'cli' ? 'cli' : 'unknown'),
        ], $context);

        $line = json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL;
        @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'smtp.log', $line, FILE_APPEND | LOCK_EX);
    }
}

/* ============================================================
 * 3. Sender Resolution and Header Sanitization
 * ============================================================ */
if (!function_exists('dameos_smtp_sanitize_header')) {
    function dameos_smtp_sanitize_header(string $value): string
    {
        // Minor: Remove CR/LF control characters to prevent header injection.
        return trim((string) preg_replace('/[\r\n]+/', ' ', $value));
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

        // Minor: Fall back to primary SMTP_USER when mailbox-specific key is empty.
        if ($address === '') {
            $address = trim((string) (dameos_env('SMTP_USER', '') ?? ''));
        }

        return $address;
    }
}

/* ============================================================
 * 4. Mailer Factory
 * ============================================================ */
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

        if ($host === '' || $port <= 0 || $user === '' || $pass === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            dameos_smtp_log('error', 'config_missing', 'SMTP configuration is incomplete or invalid in .env.', [
                'host'     => $host,
                'port'     => $port,
                'secure'   => $secure,
                'from_key' => $fromKey,
                'has_user' => $user !== '',
                'has_pass' => $pass !== '',
            ]);
            throw new RuntimeException('SMTP configuration is incomplete.');
        }

        // Minor: Normalize transport encryption strictly to SMTPS or STARTTLS.
        $encryption = ($secure === 'ssl' || $secure === 'smtps')
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;

        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = $host;
        $mail->SMTPAuth   = true;
        $mail->Username   = $user;
        $mail->Password   = $pass;
        $mail->SMTPSecure = $encryption;
        $mail->Port       = $port;
        $mail->CharSet    = PHPMailer::CHARSET_UTF8;
        $mail->Timeout    = 10;
        $mail->setFrom($from, dameos_smtp_sanitize_header($fromName));

        return $mail;
    }
}

/* ============================================================
 * 5. Send Mail Helper
 * ============================================================ */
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
            dameos_smtp_log('warning', 'invalid_recipient', 'Rejected invalid recipient email address.', [
                'from_key' => $fromKey,
            ]);
            return false;
        }

        $safeSubject = dameos_smtp_sanitize_header($subject);
        $startedAt = microtime(true);

        try {
            $mail = dameos_mailer($fromKey, $fromName);
            $mail->addAddress($to);
            $mail->isHTML(true);
            $mail->Subject = $safeSubject;
            $mail->Body    = $htmlBody;
            $mail->AltBody = $textBody !== '' ? $textBody : strip_tags($htmlBody);

            $mail->send();

            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            dameos_smtp_log('info', 'sent', 'Email sent successfully.', [
                'from_key'    => $fromKey,
                'host'        => $mail->Host,
                'port'        => $mail->Port,
                'duration_ms' => $durationMs,
            ]);
            return true;
        } catch (PHPMailerException $e) {
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            dameos_smtp_log('error', 'send_failed', 'PHPMailer failed to send email.', [
                'from_key'    => $fromKey,
                'duration_ms' => $durationMs,
                'error_code'  => (string) $e->getCode(),
                'error'       => $e->getMessage(),
            ]);
            return false;
        } catch (Throwable $e) {
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            dameos_smtp_log('error', 'send_failed', 'Unexpected error while sending email.', [
                'from_key'    => $fromKey,
                'duration_ms' => $durationMs,
                'error_code'  => (string) $e->getCode(),
            ]);
            return false;
        }
    }
}
