<?php
declare(strict_types=1);

/* ============================================================
 * 1. Dependencies
 * ============================================================ */
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'db' . DIRECTORY_SEPARATOR . 'db.php';

/* ============================================================
 * 2. Structured Logging (logs/whatsapp-support.log)
 * ============================================================ */
if (!function_exists('dameos_wa_support_log')) {
    /**
     * @param array<string, mixed> $context
     */
    function dameos_wa_support_log(string $level, string $event, string $message, array $context = []): void
    {
        $logDir = dameos_base_path() . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }

        // Minor: Strip secrets, access tokens, phone numbers, and message bodies from logs.
        foreach (['token', 'access_token', 'secret', 'app_secret', 'verify_token', 'phone', 'to', 'body', 'text'] as $sensitive) {
            unset($context[$sensitive]);
        }

        $entry = array_merge([
            'ts'         => gmdate('Y-m-d\TH:i:s\Z'),
            'level'      => strtolower($level),
            'request_id' => dameos_request_id(),
            'component'  => 'whatsapp_support',
            'event'      => $event,
            'message'    => $message,
            'script'     => $_SERVER['SCRIPT_NAME'] ?? (PHP_SAPI === 'cli' ? 'cli' : 'unknown'),
        ], $context);

        $line = json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL;
        @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'whatsapp-support.log', $line, FILE_APPEND | LOCK_EX);
    }
}

/* ============================================================
 * 3. Configuration and Webhook Verification
 * ============================================================ */
if (!function_exists('dameos_wa_support_config')) {
    /**
     * @return array<string, string>
     */
    function dameos_wa_support_config(): array
    {
        dameos_load_env();

        return [
            'api_version'         => trim((string) (dameos_env('WHATSAPP_API_VERSION', '') ?? '')),
            'access_token'        => trim((string) (dameos_env('WHATSAPP_ACCESS_TOKEN', '') ?? '')),
            'app_secret'          => trim((string) (dameos_env('WHATSAPP_APP_SECRET', '') ?? '')),
            'verify_token'        => trim((string) (dameos_env('WHATSAPP_VERIFY_TOKEN', '') ?? '')),
            'phone_number_id'     => trim((string) (dameos_env('WHATSAPP_SUPPORT_PHONE_NUMBER_ID', '') ?? '')),
            'business_account_id' => trim((string) (dameos_env('WHATSAPP_SUPPORT_BUSINESS_ACCOUNT_ID', '') ?? '')),
            'template_name'       => trim((string) (dameos_env('WHATSAPP_USECASE_TEMPLATE_NAME', '') ?? '')),
            'template_language'   => trim((string) (dameos_env('WHATSAPP_TEMPLATE_LANGUAGE', '') ?? '')),
            'support_contact'     => trim((string) (dameos_env('WHATSAPP_SUPPORT_CONTACT', '') ?? '')),
        ];
    }
}

if (!function_exists('dameos_wa_support_verify_webhook')) {
    function dameos_wa_support_verify_webhook(string $rawBody, string $signatureHeader): bool
    {
        $cfg = dameos_wa_support_config();
        if ($cfg['app_secret'] === '') {
            dameos_wa_support_log('error', 'config_missing', 'WHATSAPP_APP_SECRET is missing in .env.');
            return false;
        }

        // Minor: Verify Meta X-Hub-Signature-256 against the raw request body.
        $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $cfg['app_secret']);
        $valid = $signatureHeader !== '' && hash_equals($expected, trim($signatureHeader));

        if (!$valid) {
            dameos_wa_support_log('warning', 'webhook_signature_invalid', 'Rejected WhatsApp webhook with invalid signature.');
        }

        return $valid;
    }
}

/* ============================================================
 * 4. WhatsApp Support Dispatch Helpers
 * ============================================================ */
if (!function_exists('dameos_wa_support_post')) {
    /**
     * @param array<string, mixed> $payload
     */
    function dameos_wa_support_post(array $payload, string $eventLabel): bool
    {
        $cfg = dameos_wa_support_config();
        if ($cfg['api_version'] === '' || $cfg['access_token'] === '' || $cfg['phone_number_id'] === '') {
            dameos_wa_support_log('error', 'config_missing', 'WhatsApp support credentials are incomplete in .env.', [
                'has_api_version' => $cfg['api_version'] !== '',
                'has_token'    => $cfg['access_token'] !== '',
                'has_phone_id' => $cfg['phone_number_id'] !== '',
            ]);
            return false;
        }

        $url = sprintf(
            'https://graph.facebook.com/%s/%s/messages',
            $cfg['api_version'],
            $cfg['phone_number_id']
        );

        $startedAt = microtime(true);
        $ch = curl_init($url);
        if ($ch === false) {
            dameos_wa_support_log('error', 'curl_init_failed', 'Unable to initialize cURL handle.');
            return false;
        }

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $cfg['access_token'],
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS     => (string) json_encode($payload, JSON_UNESCAPED_SLASHES),
        ]);

        $response   = curl_exec($ch);
        $httpStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr    = curl_error($ch);
        curl_close($ch);

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

        if ($response === false || $httpStatus < 200 || $httpStatus >= 300) {
            dameos_wa_support_log('error', 'send_failed', 'WhatsApp support API request failed.', [
                'action'      => $eventLabel,
                'http_status' => $httpStatus,
                'duration_ms' => $durationMs,
                'curl_error'  => $curlErr !== '' ? $curlErr : null,
            ]);
            return false;
        }

        dameos_wa_support_log('info', 'sent', 'WhatsApp support message dispatched.', [
            'action'      => $eventLabel,
            'http_status' => $httpStatus,
            'duration_ms' => $durationMs,
        ]);
        return true;
    }
}

if (!function_exists('dameos_wa_support_send_text')) {
    function dameos_wa_support_send_text(string $phone, string $message): bool
    {
        $to = (string) preg_replace('/\D+/', '', trim($phone));
        if ($to === '' || strlen($to) < 8 || trim($message) === '') {
            dameos_wa_support_log('warning', 'invalid_input', 'Rejected invalid phone or empty support message.');
            return false;
        }

        return dameos_wa_support_post([
            'messaging_product' => 'whatsapp',
            'to'                => $to,
            'type'              => 'text',
            'text'              => ['body' => trim($message)],
        ], 'text');
    }
}

if (!function_exists('dameos_wa_support_send_template')) {
    /**
     * @param array<int, array<string, mixed>> $components
     */
    function dameos_wa_support_send_template(
        string $phone,
        string $templateName = '',
        array $components = [],
        ?string $language = null
    ): bool {
        $cfg  = dameos_wa_support_config();
        $to   = (string) preg_replace('/\D+/', '', trim($phone));
        $name = trim($templateName) !== '' ? trim($templateName) : $cfg['template_name'];
        $lang = $language !== null && trim($language) !== '' ? trim($language) : $cfg['template_language'];

        if ($to === '' || strlen($to) < 8 || $name === '') {
            dameos_wa_support_log('warning', 'invalid_input', 'Rejected invalid phone or missing template name.');
            return false;
        }

        $template = [
            'name'     => $name,
            'language' => ['code' => $lang],
        ];
        if ($components !== []) {
            $template['components'] = $components;
        }

        return dameos_wa_support_post([
            'messaging_product' => 'whatsapp',
            'to'                => $to,
            'type'              => 'template',
            'template'          => $template,
        ], 'template');
    }
}
