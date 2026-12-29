<?php
declare(strict_types=1);

/* ============================================================
 * 1. Dependencies
 * ============================================================ */
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'db' . DIRECTORY_SEPARATOR . 'db.php';

/* ============================================================
 * 2. Structured Logging (logs/social-oauth.log)
 * ============================================================ */
if (!function_exists('dameos_oauth_log')) {
    /**
     * @param array<string, mixed> $context
     */
    function dameos_oauth_log(string $level, string $event, string $message, array $context = []): void
    {
        $logDir = dameos_base_path() . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }

        // Minor: Strip OAuth tokens, secrets, codes, and state values from logs.
        foreach (['client_secret', 'secret', 'access_token', 'id_token', 'refresh_token', 'token', 'code', 'state'] as $sensitive) {
            unset($context[$sensitive]);
        }

        $entry = array_merge([
            'ts'         => gmdate('Y-m-d\TH:i:s\Z'),
            'level'      => strtolower($level),
            'request_id' => dameos_request_id(),
            'component'  => 'social_oauth',
            'event'      => $event,
            'message'    => $message,
            'script'     => $_SERVER['SCRIPT_NAME'] ?? (PHP_SAPI === 'cli' ? 'cli' : 'unknown'),
        ], $context);

        $line = json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL;
        @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'social-oauth.log', $line, FILE_APPEND | LOCK_EX);
    }
}

/* ============================================================
 * 3. Provider Validation, State CSRF & Redirect URI Helpers
 * ============================================================ */
if (!function_exists('dameos_oauth_is_supported_provider')) {
    function dameos_oauth_is_supported_provider(string $provider): bool
    {
        return in_array(strtolower(trim($provider)), ['google', 'github', 'facebook'], true);
    }
}

if (!function_exists('dameos_oauth_issue_state')) {
    function dameos_oauth_issue_state(string $provider, string $action = 'login'): string
    {
        $state = bin2hex(random_bytes(24));
        $_SESSION['oauth_state']    = $state;
        $_SESSION['oauth_provider'] = strtolower(trim($provider));
        $_SESSION['oauth_action']   = strtolower(trim($action));
        return $state;
    }
}

if (!function_exists('dameos_oauth_verify_state')) {
    function dameos_oauth_verify_state(string $provider, string $state): bool
    {
        $expectedState    = (string) ($_SESSION['oauth_state'] ?? '');
        $expectedProvider = (string) ($_SESSION['oauth_provider'] ?? '');
        $provider         = strtolower(trim($provider));

        $ok = $state !== ''
            && $expectedState !== ''
            && hash_equals($expectedState, $state)
            && hash_equals($expectedProvider, $provider);

        if (!$ok) {
            dameos_oauth_log('warning', 'state_invalid', 'Rejected OAuth callback with invalid CSRF state.', [
                'provider' => $provider,
            ]);
        }

        return $ok;
    }
}

if (!function_exists('dameos_oauth_redirect_uri')) {
    function dameos_oauth_redirect_uri(string $provider, ?string $configuredUrl = null): string
    {
        $configuredUrl = trim((string) $configuredUrl);
        if ($configuredUrl !== '') {
            return $configuredUrl;
        }

        $authBase = rtrim(trim((string) (dameos_env('AUTH_SITE_URL', '') ?? '')), '/');
        if ($authBase === '') {
            dameos_oauth_log('error', 'config_missing', 'AUTH_SITE_URL is missing in .env.');
            throw new RuntimeException('AUTH_SITE_URL is not configured.');
        }

        return $authBase . '/social-callback?provider=' . urlencode(strtolower(trim($provider)));
    }
}

/* ============================================================
 * 4. Authorization URL Builder
 * ============================================================ */
if (!function_exists('dameos_oauth_build_auth_url')) {
    function dameos_oauth_build_auth_url(string $provider, string $clientId, string $redirectUri, string $state): string
    {
        $provider = strtolower(trim($provider));

        if ($provider === 'google') {
            return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
                'response_type' => 'code',
                'client_id'     => $clientId,
                'redirect_uri'  => $redirectUri,
                'scope'         => 'openid email profile',
                'state'         => $state,
                'access_type'   => 'online',
                'prompt'        => 'select_account',
            ]);
        }

        if ($provider === 'github') {
            return 'https://github.com/login/oauth/authorize?' . http_build_query([
                'client_id'    => $clientId,
                'redirect_uri' => $redirectUri,
                'scope'        => 'user:email read:user',
                'state'        => $state,
            ]);
        }

        if ($provider === 'facebook') {
            return 'https://www.facebook.com/v18.0/dialog/oauth?' . http_build_query([
                'client_id'    => $clientId,
                'redirect_uri' => $redirectUri,
                'scope'        => 'email,public_profile',
                'state'        => $state,
            ]);
        }

        return '';
    }
}

/* ============================================================
 * 5. Secure OAuth HTTP Request Helper
 * ============================================================ */
if (!function_exists('dameos_oauth_http_request')) {
    /**
     * @param array<string, mixed> $postFields
     * @param array<int, string>   $headers
     * @return array<string, mixed>|null
     */
    function dameos_oauth_http_request(string $url, array $postFields = [], array $headers = []): ?array
    {
        if (!str_starts_with(strtolower($url), 'https://')) {
            dameos_oauth_log('error', 'insecure_url', 'Rejected non-HTTPS OAuth endpoint.');
            return null;
        }

        $startedAt = microtime(true);
        $ch = curl_init($url);
        if ($ch === false) {
            dameos_oauth_log('error', 'curl_init_failed', 'Unable to initialize cURL handle.');
            return null;
        }

        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER     => array_merge(['Accept: application/json'], $headers),
        ];

        if ($postFields !== []) {
            $opts[CURLOPT_POST]       = true;
            $opts[CURLOPT_POSTFIELDS] = http_build_query($postFields);
        }

        curl_setopt_array($ch, $opts);
        $response   = curl_exec($ch);
        $httpStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr    = curl_error($ch);
        curl_close($ch);

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

        if ($response === false || $httpStatus < 200 || $httpStatus >= 300) {
            dameos_oauth_log('error', 'http_failed', 'OAuth provider HTTP request failed.', [
                'http_status' => $httpStatus,
                'duration_ms' => $durationMs,
                'curl_error'  => $curlErr !== '' ? $curlErr : null,
            ]);
            return null;
        }

        $decoded = json_decode((string) $response, true);
        if (!is_array($decoded)) {
            dameos_oauth_log('error', 'invalid_json', 'OAuth provider returned non-JSON response.', [
                'http_status' => $httpStatus,
                'duration_ms' => $durationMs,
            ]);
            return null;
        }

        return $decoded;
    }
}
