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

        // Minor: Strip OAuth secrets, tokens, codes, and state values from logs.
        foreach (['client_secret', 'secret', 'access_token', 'id_token', 'refresh_token', 'token', 'code', 'state', 'code_verifier'] as $sensitive) {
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
 * 3. Supported Providers & Centralized .env Credentials
 *    (google, facebook, linkedin, instagram, github, microsoft, apple, x)
 * ============================================================ */
if (!function_exists('dameos_oauth_supported_providers')) {
    /** @return array<int, string> */
    function dameos_oauth_supported_providers(): array
    {
        return ['google', 'facebook', 'linkedin', 'instagram', 'github', 'microsoft', 'apple', 'x'];
    }
}

if (!function_exists('dameos_oauth_is_supported_provider')) {
    function dameos_oauth_is_supported_provider(string $provider): bool
    {
        return in_array(strtolower(trim($provider)), dameos_oauth_supported_providers(), true);
    }
}

if (!function_exists('dameos_oauth_provider_env_map')) {
    /**
     * @return array<string, array{id: string, secret: string, redirect: string, tenant?: string}>
     */
    function dameos_oauth_provider_env_map(): array
    {
        return [
            'google'    => ['id' => 'GOOGLE_OAUTH_CLIENT_ID',    'secret' => 'GOOGLE_OAUTH_CLIENT_SECRET',    'redirect' => 'GOOGLE_OAUTH_REDIRECT_URI'],
            'facebook'  => ['id' => 'FACEBOOK_OAUTH_CLIENT_ID',  'secret' => 'FACEBOOK_OAUTH_CLIENT_SECRET',  'redirect' => 'FACEBOOK_OAUTH_REDIRECT_URI'],
            'linkedin'  => ['id' => 'LINKEDIN_OAUTH_CLIENT_ID',  'secret' => 'LINKEDIN_OAUTH_CLIENT_SECRET',  'redirect' => 'LINKEDIN_OAUTH_REDIRECT_URI'],
            'instagram' => ['id' => 'INSTAGRAM_OAUTH_CLIENT_ID', 'secret' => 'INSTAGRAM_OAUTH_CLIENT_SECRET', 'redirect' => 'INSTAGRAM_OAUTH_REDIRECT_URI'],
            'github'    => ['id' => 'GITHUB_OAUTH_CLIENT_ID',    'secret' => 'GITHUB_OAUTH_CLIENT_SECRET',    'redirect' => 'GITHUB_OAUTH_REDIRECT_URI'],
            'microsoft' => ['id' => 'MICROSOFT_OAUTH_CLIENT_ID', 'secret' => 'MICROSOFT_OAUTH_CLIENT_SECRET', 'redirect' => 'MICROSOFT_OAUTH_REDIRECT_URI', 'tenant' => 'MICROSOFT_OAUTH_TENANT'],
            'apple'     => ['id' => 'APPLE_OAUTH_CLIENT_ID',     'secret' => 'APPLE_OAUTH_CLIENT_SECRET',     'redirect' => 'APPLE_OAUTH_REDIRECT_URI'],
            'x'         => ['id' => 'X_OAUTH_CLIENT_ID',         'secret' => 'X_OAUTH_CLIENT_SECRET',         'redirect' => 'X_OAUTH_REDIRECT_URI'],
        ];
    }
}

if (!function_exists('dameos_oauth_get_credentials')) {
    /**
     * @return array{provider: string, client_id: string, client_secret: string, redirect_uri: string, tenant: string}
     */
    function dameos_oauth_get_credentials(string $provider): array
    {
        $key = strtolower(trim($provider));
        $map = dameos_oauth_provider_env_map();
        if (!isset($map[$key])) {
            return ['provider' => $key, 'client_id' => '', 'client_secret' => '', 'redirect_uri' => '', 'tenant' => 'common'];
        }

        if (function_exists('dameos_load_env')) {
            dameos_load_env();
        }

        $env = $map[$key];
        $clientId     = trim((string) (dameos_env($env['id'], '') ?? ''));
        $clientSecret = trim((string) (dameos_env($env['secret'], '') ?? ''));
        $redirectRaw  = trim((string) (dameos_env($env['redirect'], '') ?? ''));
        $tenant       = isset($env['tenant']) ? trim((string) (dameos_env($env['tenant'], 'common') ?? 'common')) : 'common';
        if ($tenant === '') {
            $tenant = 'common';
        }

        $redirectUri = '';
        if ($redirectRaw !== '') {
            $redirectUri = $redirectRaw;
        } else {
            $authBase = rtrim(trim((string) (dameos_env('AUTH_SITE_URL', '') ?? '')), '/');
            if ($authBase !== '') {
                $redirectUri = $authBase . '/social-callback?provider=' . urlencode($key);
            }
        }

        return [
            'provider'      => $key,
            'client_id'     => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri'  => $redirectUri,
            'tenant'        => $tenant,
        ];
    }
}

if (!function_exists('dameos_oauth_is_configured')) {
    function dameos_oauth_is_configured(string $provider): bool
    {
        $creds = dameos_oauth_get_credentials($provider);
        return $creds['client_id'] !== '' && $creds['client_secret'] !== '' && $creds['redirect_uri'] !== '';
    }
}

if (!function_exists('dameos_oauth_configured_providers')) {
    /** @return array<int, string> */
    function dameos_oauth_configured_providers(): array
    {
        $configured = [];
        foreach (dameos_oauth_supported_providers() as $provider) {
            if (dameos_oauth_is_configured($provider)) {
                $configured[] = $provider;
            }
        }
        return $configured;
    }
}

/* ============================================================
 * 4. State CSRF, PKCE & Redirect URI Helpers
 * ============================================================ */
if (!function_exists('dameos_oauth_issue_state')) {
    function dameos_oauth_issue_state(string $provider, string $action = 'login'): string
    {
        $state = bin2hex(random_bytes(24));
        $_SESSION['oauth_state']    = $state;
        $_SESSION['oauth_provider'] = strtolower(trim($provider));
        $_SESSION['oauth_action']   = strtolower(trim($action)) === 'signup' ? 'signup' : 'login';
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

if (!function_exists('dameos_oauth_consume_state')) {
    function dameos_oauth_consume_state(): void
    {
        unset(
            $_SESSION['oauth_state'],
            $_SESSION['oauth_provider'],
            $_SESSION['oauth_action'],
            $_SESSION['oauth_code_verifier']
        );
    }
}

if (!function_exists('dameos_oauth_issue_pkce')) {
    /**
     * Generates PKCE verifier/challenge pair (S256) for X OAuth 2.0.
     * @return array{verifier: string, challenge: string}
     */
    function dameos_oauth_issue_pkce(): array
    {
        $verifier  = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $_SESSION['oauth_code_verifier'] = $verifier;
        return ['verifier' => $verifier, 'challenge' => $challenge];
    }
}

if (!function_exists('dameos_oauth_get_pkce_verifier')) {
    function dameos_oauth_get_pkce_verifier(): string
    {
        return (string) ($_SESSION['oauth_code_verifier'] ?? '');
    }
}

if (!function_exists('dameos_oauth_redirect_uri')) {
    function dameos_oauth_redirect_uri(string $provider, ?string $configuredUrl = null): string
    {
        $configuredUrl = trim((string) $configuredUrl);
        if ($configuredUrl !== '') {
            return $configuredUrl;
        }

        $creds = dameos_oauth_get_credentials($provider);
        if ($creds['redirect_uri'] === '') {
            dameos_oauth_log('error', 'config_missing', 'AUTH_SITE_URL or provider redirect URI is missing in .env.', [
                'provider' => strtolower(trim($provider)),
            ]);
            throw new RuntimeException('AUTH_SITE_URL is not configured.');
        }

        return $creds['redirect_uri'];
    }
}

/* ============================================================
 * 5. Authorization URL Builder (All 8 Providers)
 * ============================================================ */
if (!function_exists('dameos_oauth_build_auth_url')) {
    function dameos_oauth_build_auth_url(
        string $provider,
        string $clientId,
        string $redirectUri,
        string $state,
        string $codeChallenge = '',
        string $tenant = 'common'
    ): string {
        $provider = strtolower(trim($provider));
        $tenant   = $tenant !== '' ? $tenant : 'common';

        switch ($provider) {
            case 'google':
                return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
                    'response_type' => 'code',
                    'client_id'     => $clientId,
                    'redirect_uri'  => $redirectUri,
                    'scope'         => 'openid email profile',
                    'state'         => $state,
                    'access_type'   => 'online',
                    'prompt'        => 'select_account',
                ]);

            case 'facebook':
                return 'https://www.facebook.com/v19.0/dialog/oauth?' . http_build_query([
                    'client_id'    => $clientId,
                    'redirect_uri' => $redirectUri,
                    'scope'        => 'email,public_profile',
                    'state'        => $state,
                ]);

            case 'linkedin':
                return 'https://www.linkedin.com/oauth/v2/authorization?' . http_build_query([
                    'response_type' => 'code',
                    'client_id'     => $clientId,
                    'redirect_uri'  => $redirectUri,
                    'scope'         => 'openid profile email',
                    'state'         => $state,
                ]);

            case 'instagram':
                return 'https://www.instagram.com/oauth/authorize?' . http_build_query([
                    'client_id'     => $clientId,
                    'redirect_uri'  => $redirectUri,
                    'response_type' => 'code',
                    'scope'         => 'instagram_business_basic',
                    'state'         => $state,
                ]);

            case 'github':
                return 'https://github.com/login/oauth/authorize?' . http_build_query([
                    'client_id'    => $clientId,
                    'redirect_uri' => $redirectUri,
                    'scope'        => 'user:email read:user',
                    'state'        => $state,
                ]);

            case 'microsoft':
                return 'https://login.microsoftonline.com/' . rawurlencode($tenant) . '/oauth2/v2.0/authorize?' . http_build_query([
                    'client_id'     => $clientId,
                    'response_type' => 'code',
                    'redirect_uri'  => $redirectUri,
                    'response_mode' => 'query',
                    'scope'         => 'openid profile email User.Read',
                    'state'         => $state,
                ]);

            case 'apple':
                return 'https://appleid.apple.com/auth/authorize?' . http_build_query([
                    'response_type' => 'code',
                    'response_mode' => 'form_post',
                    'client_id'     => $clientId,
                    'redirect_uri'  => $redirectUri,
                    'scope'         => 'name email',
                    'state'         => $state,
                ]);

            case 'x':
                $params = [
                    'response_type'         => 'code',
                    'client_id'             => $clientId,
                    'redirect_uri'          => $redirectUri,
                    'scope'                 => 'tweet.read users.read offline.access',
                    'state'                 => $state,
                    'code_challenge_method' => 'S256',
                    'code_challenge'        => $codeChallenge,
                ];
                return 'https://twitter.com/i/oauth2/authorize?' . http_build_query($params);

            default:
                return '';
        }
    }
}

/* ============================================================
 * 6. Secure OAuth HTTP Request Helper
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
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER     => array_merge(['Accept: application/json', 'User-Agent: DameosAI-OAuth/1.0'], $headers),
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

/* ============================================================
 * 7. Authorization Code -> Token Exchange (All 8 Providers)
 * ============================================================ */
if (!function_exists('dameos_oauth_exchange_code')) {
    /**
     * @param array{provider: string, client_id: string, client_secret: string, redirect_uri: string, tenant?: string} $creds
     * @return array<string, mixed>|null
     */
    function dameos_oauth_exchange_code(string $provider, string $code, array $creds, string $codeVerifier = ''): ?array
    {
        $provider = strtolower(trim($provider));
        $tenant   = ($creds['tenant'] ?? 'common') !== '' ? (string) $creds['tenant'] : 'common';

        switch ($provider) {
            case 'google':
                return dameos_oauth_http_request('https://oauth2.googleapis.com/token', [
                    'code'          => $code,
                    'client_id'     => $creds['client_id'],
                    'client_secret' => $creds['client_secret'],
                    'redirect_uri'  => $creds['redirect_uri'],
                    'grant_type'    => 'authorization_code',
                ]);

            case 'facebook':
                return dameos_oauth_http_request('https://graph.facebook.com/v19.0/oauth/access_token', [
                    'client_id'     => $creds['client_id'],
                    'client_secret' => $creds['client_secret'],
                    'redirect_uri'  => $creds['redirect_uri'],
                    'code'          => $code,
                ]);

            case 'linkedin':
                return dameos_oauth_http_request('https://www.linkedin.com/oauth/v2/accessToken', [
                    'grant_type'    => 'authorization_code',
                    'code'          => $code,
                    'redirect_uri'  => $creds['redirect_uri'],
                    'client_id'     => $creds['client_id'],
                    'client_secret' => $creds['client_secret'],
                ]);

            case 'instagram':
                return dameos_oauth_http_request('https://api.instagram.com/oauth/access_token', [
                    'client_id'     => $creds['client_id'],
                    'client_secret' => $creds['client_secret'],
                    'grant_type'    => 'authorization_code',
                    'redirect_uri'  => $creds['redirect_uri'],
                    'code'          => $code,
                ]);

            case 'github':
                return dameos_oauth_http_request('https://github.com/login/oauth/access_token', [
                    'client_id'     => $creds['client_id'],
                    'client_secret' => $creds['client_secret'],
                    'code'          => $code,
                    'redirect_uri'  => $creds['redirect_uri'],
                ]);

            case 'microsoft':
                return dameos_oauth_http_request('https://login.microsoftonline.com/' . rawurlencode($tenant) . '/oauth2/v2.0/token', [
                    'client_id'     => $creds['client_id'],
                    'client_secret' => $creds['client_secret'],
                    'code'          => $code,
                    'redirect_uri'  => $creds['redirect_uri'],
                    'grant_type'    => 'authorization_code',
                ]);

            case 'apple':
                return dameos_oauth_http_request('https://appleid.apple.com/auth/token', [
                    'client_id'     => $creds['client_id'],
                    'client_secret' => $creds['client_secret'],
                    'code'          => $code,
                    'redirect_uri'  => $creds['redirect_uri'],
                    'grant_type'    => 'authorization_code',
                ]);

            case 'x':
                $basic = base64_encode($creds['client_id'] . ':' . $creds['client_secret']);
                return dameos_oauth_http_request(
                    'https://api.twitter.com/2/oauth2/token',
                    [
                        'code'          => $code,
                        'grant_type'    => 'authorization_code',
                        'redirect_uri'  => $creds['redirect_uri'],
                        'code_verifier' => $codeVerifier,
                    ],
                    ['Authorization: Basic ' . $basic]
                );

            default:
                return null;
        }
    }
}

/* ============================================================
 * 8. Normalized User Profile Fetcher (All 8 Providers)
 * ============================================================ */
if (!function_exists('dameos_oauth_decode_jwt_payload')) {
    /** @return array<string, mixed> */
    function dameos_oauth_decode_jwt_payload(string $jwt): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return [];
        }
        $payload = base64_decode(strtr($parts[1], '-_', '+/'), true);
        if ($payload === false) {
            return [];
        }
        $decoded = json_decode($payload, true);
        return is_array($decoded) ? $decoded : [];
    }
}

if (!function_exists('dameos_oauth_fetch_profile')) {
    /**
     * @param array<string, mixed> $tokenData
     * @return array{provider: string, provider_id: string, email: string, email_verified: bool, name: string, avatar: string, username: string}|null
     */
    function dameos_oauth_fetch_profile(string $provider, array $tokenData): ?array
    {
        $provider    = strtolower(trim($provider));
        $accessToken = (string) ($tokenData['access_token'] ?? '');
        $idToken     = (string) ($tokenData['id_token'] ?? '');

        if ($provider === 'apple') {
            $claims = $idToken !== '' ? dameos_oauth_decode_jwt_payload($idToken) : [];
            $sub    = (string) ($claims['sub'] ?? '');
            if ($sub === '') {
                return null;
            }
            $email = strtolower(trim((string) ($claims['email'] ?? '')));
            return [
                'provider'       => 'apple',
                'provider_id'    => $sub,
                'email'          => $email,
                'email_verified' => ($claims['email_verified'] ?? false) === true || ($claims['email_verified'] ?? '') === 'true',
                'name'           => '',
                'avatar'         => '',
                'username'       => '',
            ];
        }

        if ($accessToken === '') {
            return null;
        }

        $authHeader = ['Authorization: Bearer ' . $accessToken];

        switch ($provider) {
            case 'google':
                $res = dameos_oauth_http_request('https://openidconnect.googleapis.com/v1/userinfo', [], $authHeader);
                if ($res === null || empty($res['sub'])) {
                    return null;
                }
                return [
                    'provider'       => 'google',
                    'provider_id'    => (string) $res['sub'],
                    'email'          => strtolower(trim((string) ($res['email'] ?? ''))),
                    'email_verified' => !empty($res['email_verified']),
                    'name'           => trim((string) ($res['name'] ?? '')),
                    'avatar'         => trim((string) ($res['picture'] ?? '')),
                    'username'       => '',
                ];

            case 'facebook':
                $res = dameos_oauth_http_request(
                    'https://graph.facebook.com/v19.0/me?fields=id,name,email,picture.type(large)',
                    [],
                    $authHeader
                );
                if ($res === null || empty($res['id'])) {
                    return null;
                }
                return [
                    'provider'       => 'facebook',
                    'provider_id'    => (string) $res['id'],
                    'email'          => strtolower(trim((string) ($res['email'] ?? ''))),
                    'email_verified' => !empty($res['email']),
                    'name'           => trim((string) ($res['name'] ?? '')),
                    'avatar'         => trim((string) ($res['picture']['data']['url'] ?? '')),
                    'username'       => '',
                ];

            case 'linkedin':
                $res = dameos_oauth_http_request('https://api.linkedin.com/v2/userinfo', [], $authHeader);
                if ($res === null || empty($res['sub'])) {
                    return null;
                }
                return [
                    'provider'       => 'linkedin',
                    'provider_id'    => (string) $res['sub'],
                    'email'          => strtolower(trim((string) ($res['email'] ?? ''))),
                    'email_verified' => !empty($res['email_verified']),
                    'name'           => trim((string) ($res['name'] ?? '')),
                    'avatar'         => trim((string) ($res['picture'] ?? '')),
                    'username'       => '',
                ];

            case 'instagram':
                $res = dameos_oauth_http_request(
                    'https://graph.instagram.com/me?fields=id,username,name,profile_picture_url',
                    [],
                    $authHeader
                );
                if ($res === null || empty($res['id'])) {
                    return null;
                }
                return [
                    'provider'       => 'instagram',
                    'provider_id'    => (string) $res['id'],
                    'email'          => '',
                    'email_verified' => false,
                    'name'           => trim((string) ($res['name'] ?? ($res['username'] ?? ''))),
                    'avatar'         => trim((string) ($res['profile_picture_url'] ?? '')),
                    'username'       => trim((string) ($res['username'] ?? '')),
                ];

            case 'github':
                $res = dameos_oauth_http_request('https://api.github.com/user', [], $authHeader);
                if ($res === null || empty($res['id'])) {
                    return null;
                }
                $email    = strtolower(trim((string) ($res['email'] ?? '')));
                $verified = false;
                if ($email === '') {
                    $emails = dameos_oauth_http_request('https://api.github.com/user/emails', [], $authHeader);
                    if (is_array($emails)) {
                        foreach ($emails as $row) {
                            if (is_array($row) && !empty($row['primary']) && !empty($row['email'])) {
                                $email    = strtolower(trim((string) $row['email']));
                                $verified = !empty($row['verified']);
                                break;
                            }
                        }
                    }
                } else {
                    $verified = true;
                }
                return [
                    'provider'       => 'github',
                    'provider_id'    => (string) $res['id'],
                    'email'          => $email,
                    'email_verified' => $verified,
                    'name'           => trim((string) ($res['name'] ?? ($res['login'] ?? ''))),
                    'avatar'         => trim((string) ($res['avatar_url'] ?? '')),
                    'username'       => trim((string) ($res['login'] ?? '')),
                ];

            case 'microsoft':
                $res = dameos_oauth_http_request('https://graph.microsoft.com/v1.0/me', [], $authHeader);
                if ($res === null || empty($res['id'])) {
                    return null;
                }
                $email = strtolower(trim((string) ($res['mail'] ?? ($res['userPrincipalName'] ?? ''))));
                return [
                    'provider'       => 'microsoft',
                    'provider_id'    => (string) $res['id'],
                    'email'          => $email,
                    'email_verified' => $email !== '',
                    'name'           => trim((string) ($res['displayName'] ?? '')),
                    'avatar'         => '',
                    'username'       => '',
                ];

            case 'x':
                $res = dameos_oauth_http_request(
                    'https://api.twitter.com/2/users/me?user.fields=profile_image_url,name,username',
                    [],
                    $authHeader
                );
                $data = is_array($res['data'] ?? null) ? $res['data'] : null;
                if ($data === null || empty($data['id'])) {
                    return null;
                }
                return [
                    'provider'       => 'x',
                    'provider_id'    => (string) $data['id'],
                    'email'          => '',
                    'email_verified' => false,
                    'name'           => trim((string) ($data['name'] ?? ($data['username'] ?? ''))),
                    'avatar'         => trim((string) ($data['profile_image_url'] ?? '')),
                    'username'       => trim((string) ($data['username'] ?? '')),
                ];

            default:
                return null;
        }
    }
}
