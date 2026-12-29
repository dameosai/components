<?php
declare(strict_types=1);

/* ============================================================
 * 1. Dependencies
 * ============================================================ */
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'db' . DIRECTORY_SEPARATOR . 'db.php';

/* ============================================================
 * 2. Structured Logging (logs/jwt.log)
 * ============================================================ */
if (!function_exists('dameos_jwt_log')) {
    /**
     * @param array<string, mixed> $context
     */
    function dameos_jwt_log(string $level, string $event, string $message, array $context = []): void
    {
        $logDir = dameos_base_path() . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }

        // Minor: Strip secrets and raw tokens before writing logs.
        foreach (['secret', 'jwt', 'token', 'signature', 'payload', 'password'] as $sensitive) {
            unset($context[$sensitive]);
        }

        $entry = array_merge([
            'ts'         => gmdate('Y-m-d\TH:i:s\Z'),
            'level'      => strtolower($level),
            'request_id' => dameos_request_id(),
            'component'  => 'jwt',
            'event'      => $event,
            'message'    => $message,
            'script'     => $_SERVER['SCRIPT_NAME'] ?? (PHP_SAPI === 'cli' ? 'cli' : 'unknown'),
        ], $context);

        $line = json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL;
        @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'jwt.log', $line, FILE_APPEND | LOCK_EX);
    }
}

/* ============================================================
 * 3. Configuration and Base64URL Helpers
 * ============================================================ */
if (!function_exists('dameos_jwt_secret')) {
    function dameos_jwt_secret(): string
    {
        dameos_load_env();
        $secret = (string) (dameos_env('JWT_SECRET', '') ?? '');

        if (strlen($secret) < 32) {
            dameos_jwt_log('error', 'config_invalid', 'JWT_SECRET is missing or shorter than 32 characters.');
            throw new RuntimeException('JWT configuration is incomplete.');
        }

        return $secret;
    }
}

if (!function_exists('dameos_jwt_expiration')) {
    function dameos_jwt_expiration(): int
    {
        dameos_load_env();
        $raw = (int) (dameos_env('JWT_EXPIRATION', '3600') ?? '3600');
        // Minor: Enforce a safe positive expiration window.
        return $raw > 0 ? $raw : 3600;
    }
}

if (!function_exists('dameos_base64url_encode')) {
    function dameos_base64url_encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}

if (!function_exists('dameos_base64url_decode')) {
    function dameos_base64url_decode(string $data): string|false
    {
        $remainder = strlen($data) % 4;
        if ($remainder > 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        return base64_decode(strtr($data, '-_', '+/'), true);
    }
}

/* ============================================================
 * 4. Token Encode and Verify (HS256)
 * ============================================================ */
if (!function_exists('dameos_jwt_encode')) {
    /**
     * @param array<string, mixed> $claims
     */
    function dameos_jwt_encode(array $claims, ?int $ttlSeconds = null): string
    {
        $secret = dameos_jwt_secret();
        $now    = time();
        $ttl    = ($ttlSeconds !== null && $ttlSeconds > 0) ? $ttlSeconds : dameos_jwt_expiration();

        $header = ['typ' => 'JWT', 'alg' => 'HS256'];
        $payload = array_merge($claims, [
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + $ttl,
            'jti' => $claims['jti'] ?? bin2hex(random_bytes(12)),
        ]);

        $encodedHeader  = dameos_base64url_encode((string) json_encode($header, JSON_UNESCAPED_SLASHES));
        $encodedPayload = dameos_base64url_encode((string) json_encode($payload, JSON_UNESCAPED_SLASHES));
        $signingInput   = $encodedHeader . '.' . $encodedPayload;
        $signature      = hash_hmac('sha256', $signingInput, $secret, true);

        return $signingInput . '.' . dameos_base64url_encode($signature);
    }
}

if (!function_exists('dameos_jwt_decode')) {
    /**
     * @return array<string, mixed>|null
     */
    function dameos_jwt_decode(string $token): ?array
    {
        $token = trim($token);
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            dameos_jwt_log('warning', 'malformed_token', 'Rejected JWT with invalid segment count.');
            return null;
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;
        $rawHeader  = dameos_base64url_decode($encodedHeader);
        $rawPayload = dameos_base64url_decode($encodedPayload);
        $rawSig     = dameos_base64url_decode($encodedSignature);

        if ($rawHeader === false || $rawPayload === false || $rawSig === false) {
            dameos_jwt_log('warning', 'decode_failed', 'Rejected JWT with invalid base64url encoding.');
            return null;
        }

        $header  = json_decode($rawHeader, true);
        $payload = json_decode($rawPayload, true);
        if (!is_array($header) || !is_array($payload)) {
            dameos_jwt_log('warning', 'invalid_json', 'Rejected JWT with invalid JSON structure.');
            return null;
        }

        // Minor: Strictly allow HS256 to prevent algorithm confusion / none attacks.
        if (($header['alg'] ?? '') !== 'HS256') {
            dameos_jwt_log('warning', 'invalid_alg', 'Rejected JWT with disallowed algorithm.');
            return null;
        }

        $secret = dameos_jwt_secret();
        $expectedSig = hash_hmac('sha256', $encodedHeader . '.' . $encodedPayload, $secret, true);
        if (!hash_equals($expectedSig, $rawSig)) {
            dameos_jwt_log('warning', 'invalid_signature', 'Rejected JWT with invalid signature.');
            return null;
        }

        $now = time();
        if (isset($payload['nbf']) && (int) $payload['nbf'] > $now) {
            dameos_jwt_log('warning', 'token_not_active', 'Rejected JWT before nbf timestamp.');
            return null;
        }
        if (isset($payload['exp']) && (int) $payload['exp'] <= $now) {
            dameos_jwt_log('info', 'token_expired', 'Rejected expired JWT.');
            return null;
        }

        return $payload;
    }
}
