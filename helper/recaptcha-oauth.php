<?php
declare(strict_types=1);

/* ============================================================
 * 1. Dependencies
 * ============================================================ */
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'db' . DIRECTORY_SEPARATOR . 'db.php';

/* ============================================================
 * 2. Structured Logging (logs/recaptcha-oauth.log)
 * ============================================================ */
if (!function_exists('dameos_captcha_log')) {
    /**
     * @param array<string, mixed> $context
     */
    function dameos_captcha_log(string $level, string $event, string $message, array $context = []): void
    {
        $logDir = dameos_base_path() . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }

        // Minor: Never write secrets, API keys, or captcha tokens into logs.
        foreach (['secret_key', 'secret', 'api_key', 'response', 'token', 'answer'] as $sensitive) {
            unset($context[$sensitive]);
        }

        $entry = array_merge([
            'ts'         => gmdate('Y-m-d\TH:i:s\Z'),
            'level'      => strtolower($level),
            'request_id' => dameos_request_id(),
            'component'  => 'recaptcha_oauth',
            'event'      => $event,
            'message'    => $message,
            'script'     => $_SERVER['SCRIPT_NAME'] ?? (PHP_SAPI === 'cli' ? 'cli' : 'unknown'),
        ], $context);

        $line = json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL;
        @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'recaptcha-oauth.log', $line, FILE_APPEND | LOCK_EX);
    }
}

/* ============================================================
 * 3. Supported Modes & Centralized .env Credentials
 *    Modes:
 *      - custom
 *      - recaptcha_v2
 *      - recaptcha_v2_invisible
 *      - recaptcha_v3
 *      - recaptcha_enterprise_v2
 *      - recaptcha_enterprise_v2_invisible
 *      - recaptcha_enterprise_v3
 *      - cloudflare_turnstile
 * ============================================================ */
if (!function_exists('dameos_captcha_supported_modes')) {
    /** @return array<int, string> */
    function dameos_captcha_supported_modes(): array
    {
        return [
            'custom',
            'recaptcha_v2',
            'recaptcha_v2_invisible',
            'recaptcha_v3',
            'recaptcha_enterprise_v2',
            'recaptcha_enterprise_v2_invisible',
            'recaptcha_enterprise_v3',
            'cloudflare_turnstile',
        ];
    }
}

if (!function_exists('dameos_captcha_active_mode')) {
    function dameos_captcha_active_mode(): string
    {
        if (function_exists('dameos_load_env')) {
            dameos_load_env();
        }
        $mode = strtolower(trim((string) (dameos_env('CAPTCHA_PROVIDER', '') ?? '')));
        return in_array($mode, dameos_captcha_supported_modes(), true) ? $mode : '';
    }
}

if (!function_exists('dameos_captcha_get_credentials')) {
    /**
     * @return array{mode: string, site_key: string, secret_key: string, project_id: string, api_key: string, min_score: float}
     */
    function dameos_captcha_get_credentials(?string $mode = null): array
    {
        if (function_exists('dameos_load_env')) {
            dameos_load_env();
        }

        $resolved = $mode !== null && trim($mode) !== ''
            ? strtolower(trim($mode))
            : dameos_captcha_active_mode();

        $env = static fn(string $k, string $default = ''): string => trim((string) (dameos_env($k, $default) ?? $default));

        switch ($resolved) {
            case 'custom':
                return [
                    'mode'       => 'custom',
                    'site_key'   => '',
                    'secret_key' => '',
                    'project_id' => '',
                    'api_key'    => '',
                    'min_score'  => 0.0,
                ];

            case 'recaptcha_v2':
                return [
                    'mode'       => 'recaptcha_v2',
                    'site_key'   => $env('RECAPTCHA_V2_SITE_KEY'),
                    'secret_key' => $env('RECAPTCHA_V2_SECRET_KEY'),
                    'project_id' => '',
                    'api_key'    => '',
                    'min_score'  => 0.0,
                ];

            case 'recaptcha_v2_invisible':
                return [
                    'mode'       => 'recaptcha_v2_invisible',
                    'site_key'   => $env('RECAPTCHA_V2_INVISIBLE_SITE_KEY'),
                    'secret_key' => $env('RECAPTCHA_V2_INVISIBLE_SECRET_KEY'),
                    'project_id' => '',
                    'api_key'    => '',
                    'min_score'  => 0.0,
                ];

            case 'recaptcha_v3':
                $score = (float) $env('RECAPTCHA_V3_MIN_SCORE', '0.5');
                return [
                    'mode'       => 'recaptcha_v3',
                    'site_key'   => $env('RECAPTCHA_V3_SITE_KEY'),
                    'secret_key' => $env('RECAPTCHA_V3_SECRET_KEY'),
                    'project_id' => '',
                    'api_key'    => '',
                    'min_score'  => ($score > 0 && $score <= 1.0) ? $score : 0.5,
                ];

            case 'recaptcha_enterprise_v2':
                return [
                    'mode'       => 'recaptcha_enterprise_v2',
                    'site_key'   => $env('RECAPTCHA_ENTERPRISE_V2_SITE_KEY'),
                    'secret_key' => '',
                    'project_id' => $env('RECAPTCHA_ENTERPRISE_PROJECT_ID'),
                    'api_key'    => $env('RECAPTCHA_ENTERPRISE_API_KEY'),
                    'min_score'  => 0.0,
                ];

            case 'recaptcha_enterprise_v2_invisible':
                return [
                    'mode'       => 'recaptcha_enterprise_v2_invisible',
                    'site_key'   => $env('RECAPTCHA_ENTERPRISE_V2_INVISIBLE_SITE_KEY'),
                    'secret_key' => '',
                    'project_id' => $env('RECAPTCHA_ENTERPRISE_PROJECT_ID'),
                    'api_key'    => $env('RECAPTCHA_ENTERPRISE_API_KEY'),
                    'min_score'  => 0.0,
                ];

            case 'recaptcha_enterprise_v3':
                $score = (float) $env('RECAPTCHA_ENTERPRISE_V3_MIN_SCORE', '0.5');
                return [
                    'mode'       => 'recaptcha_enterprise_v3',
                    'site_key'   => $env('RECAPTCHA_ENTERPRISE_V3_SITE_KEY'),
                    'secret_key' => '',
                    'project_id' => $env('RECAPTCHA_ENTERPRISE_PROJECT_ID'),
                    'api_key'    => $env('RECAPTCHA_ENTERPRISE_API_KEY'),
                    'min_score'  => ($score > 0 && $score <= 1.0) ? $score : 0.5,
                ];

            case 'cloudflare_turnstile':
                return [
                    'mode'       => 'cloudflare_turnstile',
                    'site_key'   => $env('CLOUDFLARE_TURNSTILE_SITE_KEY'),
                    'secret_key' => $env('CLOUDFLARE_TURNSTILE_SECRET_KEY'),
                    'project_id' => '',
                    'api_key'    => '',
                    'min_score'  => 0.0,
                ];

            default:
                return [
                    'mode'       => '',
                    'site_key'   => '',
                    'secret_key' => '',
                    'project_id' => '',
                    'api_key'    => '',
                    'min_score'  => 0.0,
                ];
        }
    }
}

if (!function_exists('dameos_captcha_is_configured')) {
    function dameos_captcha_is_configured(?string $mode = null): bool
    {
        $creds = dameos_captcha_get_credentials($mode);
        if ($creds['mode'] === 'custom') {
            return true;
        }
        if (str_starts_with($creds['mode'], 'recaptcha_enterprise_')) {
            return $creds['site_key'] !== '' && $creds['project_id'] !== '' && $creds['api_key'] !== '';
        }
        if ($creds['mode'] !== '') {
            return $creds['site_key'] !== '' && $creds['secret_key'] !== '';
        }
        return false;
    }
}

/* ============================================================
 * 4. Built-in Custom Math CAPTCHA (Session-Backed)
 * ============================================================ */
if (!function_exists('dameos_captcha_generate_custom')) {
    /**
     * @return array{question: string, token: string}
     */
    function dameos_captcha_generate_custom(): array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }
        $a = random_int(2, 15);
        $b = random_int(1, 12);
        $token = bin2hex(random_bytes(16));

        $_SESSION['custom_captcha'] = [
            'token'      => $token,
            'answer'     => (string) ($a + $b),
            'expires_at' => time() + 600,
        ];

        return [
            'question' => $a . ' + ' . $b . ' = ?',
            'token'    => $token,
        ];
    }
}

if (!function_exists('dameos_captcha_verify_custom')) {
    function dameos_captcha_verify_custom(string $answer, string $token = ''): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }
        $stored = $_SESSION['custom_captcha'] ?? null;
        unset($_SESSION['custom_captcha']);

        if (!is_array($stored) || time() > (int) ($stored['expires_at'] ?? 0)) {
            return false;
        }
        if ($token !== '' && !hash_equals((string) ($stored['token'] ?? ''), $token)) {
            return false;
        }
        return trim($answer) !== '' && hash_equals((string) ($stored['answer'] ?? ''), trim($answer));
    }
}

/* ============================================================
 * 5. Secure HTTPS POST Helper
 * ============================================================ */
if (!function_exists('dameos_captcha_http_post')) {
    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    function dameos_captcha_http_post(string $url, array $payload, bool $asJson = false): ?array
    {
        if (!str_starts_with(strtolower($url), 'https://')) {
            dameos_captcha_log('error', 'insecure_url', 'Rejected non-HTTPS CAPTCHA verification URL.');
            return null;
        }

        $ch = curl_init($url);
        if ($ch === false) {
            dameos_captcha_log('error', 'curl_init_failed', 'Unable to initialize cURL handle.');
            return null;
        }

        $headers = $asJson ? ['Content-Type: application/json', 'Accept: application/json'] : ['Accept: application/json'];
        $body    = $asJson ? (string) json_encode($payload) : http_build_query($payload);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response   = curl_exec($ch);
        $httpStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr    = curl_error($ch);
        curl_close($ch);

        if ($response === false || $httpStatus < 200 || $httpStatus >= 300) {
            dameos_captcha_log('error', 'verify_http_failed', 'CAPTCHA verification HTTP call failed.', [
                'http_status' => $httpStatus,
                'curl_error'  => $curlErr !== '' ? $curlErr : null,
            ]);
            return null;
        }

        $decoded = json_decode((string) $response, true);
        return is_array($decoded) ? $decoded : null;
    }
}

/* ============================================================
 * 6. Unified Server-Side CAPTCHA Verification (All 8 Modes)
 * ============================================================ */
if (!function_exists('dameos_captcha_verify')) {
    /**
     * @param array<string, mixed> $post
     * @return array{ok: bool, mode: string, message: string, score: float|null}
     */
    function dameos_captcha_verify(array $post, string $expectedAction = 'submit', ?string $modeOverride = null): array
    {
        $creds = dameos_captcha_get_credentials($modeOverride);
        $mode  = $creds['mode'];

        if ($mode === '') {
            return ['ok' => false, 'mode' => '', 'message' => 'CAPTCHA provider is not configured.', 'score' => null];
        }

        if (!dameos_captcha_is_configured($mode)) {
            dameos_captcha_log('error', 'config_missing', 'CAPTCHA credentials missing in .env.', ['mode' => $mode]);
            return ['ok' => false, 'mode' => $mode, 'message' => 'Security verification is unavailable.', 'score' => null];
        }

        if ($mode === 'custom') {
            $ok = dameos_captcha_verify_custom(
                (string) ($post['custom_captcha_answer'] ?? ''),
                (string) ($post['custom_captcha_token'] ?? '')
            );
            return [
                'ok'      => $ok,
                'mode'    => $mode,
                'message' => $ok ? 'Verified.' : 'Incorrect verification answer.',
                'score'   => null,
            ];
        }

        $remoteIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

        if ($mode === 'cloudflare_turnstile') {
            $token = trim((string) ($post['cf-turnstile-response'] ?? ''));
            if ($token === '') {
                return ['ok' => false, 'mode' => $mode, 'message' => 'Please complete the security check.', 'score' => null];
            }
            $res = dameos_captcha_http_post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret'   => $creds['secret_key'],
                'response' => $token,
                'remoteip' => $remoteIp,
            ]);
            $ok = is_array($res) && !empty($res['success']);
            if (!$ok) {
                dameos_captcha_log('warning', 'verify_failed', 'Cloudflare Turnstile verification failed.', ['mode' => $mode]);
            }
            return ['ok' => $ok, 'mode' => $mode, 'message' => $ok ? 'Verified.' : 'Security check failed.', 'score' => null];
        }

        if (str_starts_with($mode, 'recaptcha_enterprise_')) {
            $token = trim((string) ($post['g-recaptcha-response'] ?? ($post['recaptcha_token'] ?? '')));
            if ($token === '') {
                return ['ok' => false, 'mode' => $mode, 'message' => 'Please complete the reCAPTCHA verification.', 'score' => null];
            }

            $endpoint = 'https://recaptchaenterprise.googleapis.com/v1/projects/'
                . rawurlencode($creds['project_id'])
                . '/assessments?key='
                . rawurlencode($creds['api_key']);

            $res = dameos_captcha_http_post($endpoint, [
                'event' => [
                    'token'          => $token,
                    'expectedAction' => $expectedAction,
                    'siteKey'        => $creds['site_key'],
                ],
            ], true);

            $valid = !empty($res['tokenProperties']['valid']);
            $score = isset($res['riskAnalysis']['score']) ? (float) $res['riskAnalysis']['score'] : null;
            $ok    = $valid && ($mode !== 'recaptcha_enterprise_v3' || ($score !== null && $score >= $creds['min_score']));
            if (!$ok) {
                dameos_captcha_log('warning', 'verify_failed', 'reCAPTCHA Enterprise verification failed.', [
                    'mode'  => $mode,
                    'valid' => $valid,
                    'score' => $score,
                ]);
            }
            return ['ok' => $ok, 'mode' => $mode, 'message' => $ok ? 'Verified.' : 'reCAPTCHA verification failed.', 'score' => $score];
        }

        // Standard Google reCAPTCHA (v2, v2_invisible, v3)
        $token = trim((string) ($post['g-recaptcha-response'] ?? ($post['recaptcha_token'] ?? '')));
        if ($token === '') {
            return ['ok' => false, 'mode' => $mode, 'message' => 'Please complete the reCAPTCHA verification.', 'score' => null];
        }
        $res = dameos_captcha_http_post('https://www.google.com/recaptcha/api/siteverify', [
            'secret'   => $creds['secret_key'],
            'response' => $token,
            'remoteip' => $remoteIp,
        ]);
        $success = is_array($res) && !empty($res['success']);
        $score   = isset($res['score']) ? (float) $res['score'] : null;
        $ok      = $success && ($mode !== 'recaptcha_v3' || ($score !== null && $score >= $creds['min_score']));
        if (!$ok) {
            dameos_captcha_log('warning', 'verify_failed', 'Google reCAPTCHA verification failed.', [
                'mode'  => $mode,
                'score' => $score,
            ]);
        }
        return ['ok' => $ok, 'mode' => $mode, 'message' => $ok ? 'Verified.' : 'reCAPTCHA verification failed.', 'score' => $score];
    }
}
