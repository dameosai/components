<?php
declare(strict_types=1);

/* ============================================================
 * 1. Dependencies
 * ============================================================ */
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'db' . DIRECTORY_SEPARATOR . 'db.php';

/* ============================================================
 * 2. Structured Logging (logs/whatsapp-otp.log)
 * ============================================================ */
if (!function_exists('dameos_wa_otp_log')) {
    /**
     * @param array<string, mixed> $context
     */
    function dameos_wa_otp_log(string $level, string $event, string $message, array $context = []): void
    {
        $logDir = dameos_base_path() . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }

        // Minor: Strip access tokens, OTP values, and raw phone numbers from logs.
        foreach (['token', 'access_token', 'secret', 'otp', 'code', 'phone', 'to'] as $sensitive) {
            unset($context[$sensitive]);
        }

        $entry = array_merge([
            'ts'         => gmdate('Y-m-d\TH:i:s\Z'),
            'level'      => strtolower($level),
            'request_id' => dameos_request_id(),
            'component'  => 'whatsapp_otp',
            'event'      => $event,
            'message'    => $message,
            'script'     => $_SERVER['SCRIPT_NAME'] ?? (PHP_SAPI === 'cli' ? 'cli' : 'unknown'),
        ], $context);

        $line = json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL;
        @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'whatsapp-otp.log', $line, FILE_APPEND | LOCK_EX);
    }
}

/* ============================================================
 * 3. Configuration and OTP Helpers
 * ============================================================ */
if (!function_exists('dameos_wa_otp_config')) {
    /**
     * @return array<string, mixed>
     */
    function dameos_wa_otp_config(): array
    {
        dameos_load_env();

        return [
            'api_version'         => trim((string) (dameos_env('WHATSAPP_API_VERSION', '') ?? '')),
            'access_token'        => trim((string) (dameos_env('WHATSAPP_ACCESS_TOKEN', '') ?? '')),
            'phone_number_id'     => trim((string) (dameos_env('WHATSAPP_PHONE_NUMBER_ID', '') ?? '')),
            'business_account_id' => trim((string) (dameos_env('WHATSAPP_BUSINESS_ACCOUNT_ID', '') ?? '')),
            'template_name'       => trim((string) (dameos_env('WHATSAPP_TEMPLATE_NAME', '') ?? '')),
            'template_language'   => trim((string) (dameos_env('WHATSAPP_TEMPLATE_LANGUAGE', '') ?? '')),
            'expiry_minutes'      => (int) (dameos_env('WHATSAPP_OTP_EXPIRY_MINUTES', '') ?? ''),
            'otp_length'          => (int) (dameos_env('WHATSAPP_OTP_LENGTH', '') ?? ''),
            'max_attempts'        => (int) (dameos_env('WHATSAPP_OTP_MAX_ATTEMPTS', '') ?? ''),
            'resend_cooldown'     => (int) (dameos_env('WHATSAPP_OTP_RESEND_COOLDOWN', '') ?? ''),
        ];
    }
}

if (!function_exists('dameos_wa_otp_generate')) {
    function dameos_wa_otp_generate(?int $length = null): string
    {
        $cfg = dameos_wa_otp_config();
        $len = $length !== null ? max(4, min(10, $length)) : (int) $cfg['otp_length'];
        $otp = '';

        // Minor: Use CSPRNG random_int for unpredictable numeric OTP digits.
        for ($i = 0; $i < $len; $i++) {
            $otp .= (string) random_int(0, 9);
        }

        return $otp;
    }
}

if (!function_exists('dameos_wa_otp_normalize_phone')) {
    function dameos_wa_otp_normalize_phone(string $phone): string
    {
        return (string) preg_replace('/\D+/', '', trim($phone));
    }
}

/* ============================================================
 * 4. WhatsApp Cloud API Dispatch
 * ============================================================ */
if (!function_exists('dameos_wa_otp_send')) {
    function dameos_wa_otp_send(string $phone, string $otp): bool
    {
        $cfg = dameos_wa_otp_config();
        $to  = dameos_wa_otp_normalize_phone($phone);

        if ($to === '' || strlen($to) < 8) {
            dameos_wa_otp_log('warning', 'invalid_phone', 'Rejected invalid recipient phone number.');
            return false;
        }

        if (
            $cfg['api_version'] === ''
            || $cfg['access_token'] === ''
            || $cfg['phone_number_id'] === ''
            || $cfg['template_name'] === ''
            || $cfg['template_language'] === ''
        ) {
            dameos_wa_otp_log('error', 'config_missing', 'WhatsApp OTP configuration is incomplete in .env.', [
                'has_api_version' => $cfg['api_version'] !== '',
                'has_token'    => $cfg['access_token'] !== '',
                'has_phone_id' => $cfg['phone_number_id'] !== '',
                'has_template' => $cfg['template_name'] !== '',
                'has_language' => $cfg['template_language'] !== '',
            ]);
            return false;
        }

        $url = sprintf(
            'https://graph.facebook.com/%s/%s/messages',
            $cfg['api_version'],
            $cfg['phone_number_id']
        );

        $payload = [
            'messaging_product' => 'whatsapp',
            'to'                => $to,
            'type'              => 'template',
            'template'          => [
                'name'       => $cfg['template_name'],
                'language'   => ['code' => $cfg['template_language']],
                'components' => [
                    [
                        'type'       => 'body',
                        'parameters' => [
                            ['type' => 'text', 'text' => $otp],
                        ],
                    ],
                ],
            ],
        ];

        $startedAt = microtime(true);
        $ch = curl_init($url);
        if ($ch === false) {
            dameos_wa_otp_log('error', 'curl_init_failed', 'Unable to initialize cURL handle.');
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
            dameos_wa_otp_log('error', 'send_failed', 'WhatsApp OTP API request failed.', [
                'http_status' => $httpStatus,
                'duration_ms' => $durationMs,
                'curl_error'  => $curlErr !== '' ? $curlErr : null,
            ]);
            return false;
        }

        dameos_wa_otp_log('info', 'sent', 'WhatsApp OTP template dispatched.', [
            'http_status' => $httpStatus,
            'duration_ms' => $durationMs,
            'template'    => $cfg['template_name'],
        ]);
        return true;
    }
}
