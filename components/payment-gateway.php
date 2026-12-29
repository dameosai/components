<?php
declare(strict_types=1);

/* ============================================================
 * 1. Dependencies
 * ============================================================ */
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'db' . DIRECTORY_SEPARATOR . 'db.php';

/* ============================================================
 * 2. Structured Logging (logs/payment-gateway.log)
 * ============================================================ */
if (!function_exists('dameos_payment_log')) {
    /**
     * @param array<string, mixed> $context
     */
    function dameos_payment_log(string $gateway, string $level, string $event, string $message, array $context = []): void
    {
        $logDir = dameos_base_path() . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }

        // Minor: Strip secrets, keys, signatures, hashes, and payment payloads from logs.
        $blocked = [
            'secret', 'client_secret', 'webhook_secret', 'previous_webhook_secret',
            'password', 'merchant_password', 'merchant_hash', 'key1', 'key2',
            'token', 'signature', 'card', 'pan', 'cvv', 'payload', 'raw_body',
        ];
        foreach ($blocked as $sensitive) {
            unset($context[$sensitive]);
        }

        $entry = array_merge([
            'ts'         => gmdate('Y-m-d\TH:i:s\Z'),
            'level'      => strtolower($level),
            'request_id' => dameos_request_id(),
            'component'  => 'payment_gateway',
            'gateway'    => $gateway,
            'event'      => $event,
            'message'    => $message,
            'script'     => $_SERVER['SCRIPT_NAME'] ?? (PHP_SAPI === 'cli' ? 'cli' : 'unknown'),
        ], $context);

        $line = json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL;
        @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'payment-gateway.log', $line, FILE_APPEND | LOCK_EX);
    }
}

/* ============================================================
 * 3. Shared Helpers
 * ============================================================ */
if (!function_exists('dameos_env_bool')) {
    function dameos_env_bool(string $key): bool
    {
        $val = strtolower(trim((string) (dameos_env($key, '') ?? '')));
        return in_array($val, ['1', 'true', 'yes', 'on'], true);
    }
}

/* ============================================================
 * 4. Rapid Gateway Configuration and Helpers
 * ============================================================ */
if (!function_exists('dameos_rapid_config')) {
    /**
     * @return array<string, mixed>
     */
    function dameos_rapid_config(): array
    {
        dameos_load_env();

        return [
            'enabled'                 => dameos_env_bool('RAPID_GATEWAY_ENABLED'),
            'environment'             => trim((string) (dameos_env('RAPID_GATEWAY_ENVIRONMENT', '') ?? '')),
            'base_url'                => rtrim(trim((string) (dameos_env('RAPID_GATEWAY_BASE_URL', '') ?? '')), '/'),
            'merchant_id'             => trim((string) (dameos_env('RAPID_GATEWAY_MERCHANT_ID', '') ?? '')),
            'client_id'               => trim((string) (dameos_env('RAPID_GATEWAY_CLIENT_ID', '') ?? '')),
            'client_secret'           => (string) (dameos_env('RAPID_GATEWAY_CLIENT_SECRET', '') ?? ''),
            'publishable_key'         => trim((string) (dameos_env('RAPID_GATEWAY_PUBLISHABLE_KEY', '') ?? '')),
            'webhook_secret'          => (string) (dameos_env('RAPID_GATEWAY_WEBHOOK_SECRET', '') ?? ''),
            'previous_webhook_secret' => (string) (dameos_env('RAPID_GATEWAY_PREVIOUS_WEBHOOK_SECRET', '') ?? ''),
        ];
    }
}

if (!function_exists('dameos_rapid_is_ready')) {
    function dameos_rapid_is_ready(): bool
    {
        $cfg = dameos_rapid_config();
        return $cfg['enabled']
            && $cfg['environment'] !== ''
            && $cfg['base_url'] !== ''
            && $cfg['merchant_id'] !== ''
            && $cfg['client_id'] !== ''
            && $cfg['client_secret'] !== '';
    }
}

if (!function_exists('dameos_rapid_request')) {
    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    function dameos_rapid_request(string $method, string $endpoint, array $payload = []): ?array
    {
        $cfg = dameos_rapid_config();
        if (!dameos_rapid_is_ready()) {
            dameos_payment_log('rapid', 'error', 'config_incomplete', 'Rapid Gateway is disabled or missing required .env values.', [
                'enabled' => (bool) $cfg['enabled'],
            ]);
            return null;
        }

        $method = strtoupper(trim($method));
        $path   = '/' . ltrim(trim($endpoint), '/');
        $url    = $cfg['base_url'] . $path;

        // Minor: Refuse non-HTTPS endpoints for payment gateway API calls.
        if (!str_starts_with(strtolower($url), 'https://')) {
            dameos_payment_log('rapid', 'error', 'insecure_url', 'Rejected non-HTTPS Rapid Gateway base URL.');
            return null;
        }

        $startedAt = microtime(true);
        $ch = curl_init($url);
        if ($ch === false) {
            dameos_payment_log('rapid', 'error', 'curl_init_failed', 'Unable to initialize cURL handle.');
            return null;
        }

        $headers = [
            'Accept: application/json',
            'Content-Type: application/json',
            'X-Merchant-Id: ' . $cfg['merchant_id'],
            'X-Client-Id: ' . $cfg['client_id'],
            'Authorization: Bearer ' . $cfg['client_secret'],
        ];

        $opts = [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER     => $headers,
        ];

        if ($payload !== [] && in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            $opts[CURLOPT_POSTFIELDS] = (string) json_encode($payload, JSON_UNESCAPED_SLASHES);
        }

        curl_setopt_array($ch, $opts);
        $response   = curl_exec($ch);
        $httpStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr    = curl_error($ch);
        curl_close($ch);

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

        if ($response === false || $httpStatus < 200 || $httpStatus >= 300) {
            dameos_payment_log('rapid', 'error', 'api_request_failed', 'Rapid Gateway API request failed.', [
                'method'      => $method,
                'endpoint'    => $path,
                'http_status' => $httpStatus,
                'duration_ms' => $durationMs,
                'curl_error'  => $curlErr !== '' ? $curlErr : null,
            ]);
            return null;
        }

        $decoded = json_decode((string) $response, true);
        if (!is_array($decoded)) {
            dameos_payment_log('rapid', 'error', 'invalid_response', 'Rapid Gateway returned non-JSON response.', [
                'endpoint'    => $path,
                'http_status' => $httpStatus,
                'duration_ms' => $durationMs,
            ]);
            return null;
        }

        dameos_payment_log('rapid', 'info', 'api_request_ok', 'Rapid Gateway API request succeeded.', [
            'method'      => $method,
            'endpoint'    => $path,
            'http_status' => $httpStatus,
            'duration_ms' => $durationMs,
        ]);
        return $decoded;
    }
}

if (!function_exists('dameos_rapid_verify_webhook')) {
    function dameos_rapid_verify_webhook(string $rawBody, string $signatureHeader): bool
    {
        $cfg = dameos_rapid_config();
        $signatureHeader = trim($signatureHeader);

        if ($signatureHeader === '' || ($cfg['webhook_secret'] === '' && $cfg['previous_webhook_secret'] === '')) {
            dameos_payment_log('rapid', 'warning', 'webhook_rejected', 'Missing webhook signature or secret in .env.');
            return false;
        }

        // Minor: Support current and previous webhook secret for safe key rotation.
        $candidates = array_filter([
            $cfg['webhook_secret'],
            $cfg['previous_webhook_secret'],
        ], static fn(string $s): bool => $s !== '');

        foreach ($candidates as $secret) {
            $expected = hash_hmac('sha256', $rawBody, $secret);
            if (hash_equals($expected, $signatureHeader) || hash_equals('sha256=' . $expected, $signatureHeader)) {
                return true;
            }
        }

        dameos_payment_log('rapid', 'warning', 'webhook_signature_invalid', 'Rejected Rapid Gateway webhook with invalid signature.');
        return false;
    }
}

/* ============================================================
 * 5. Alfa Gateway (Bank Alfalah APG) Configuration and Helpers
 * ============================================================ */
if (!function_exists('dameos_alfa_config')) {
    /**
     * @return array<string, mixed>
     */
    function dameos_alfa_config(): array
    {
        dameos_load_env();

        return [
            'enabled'             => dameos_env_bool('ALFA_GATEWAY_ENABLED'),
            'environment'         => trim((string) (dameos_env('ALFA_GATEWAY_ENVIRONMENT', '') ?? '')),
            'merchant_id'         => trim((string) (dameos_env('ALFA_GATEWAY_MERCHANT_ID', '') ?? '')),
            'store_id'            => trim((string) (dameos_env('ALFA_GATEWAY_STORE_ID', '') ?? '')),
            'channel_id'          => trim((string) (dameos_env('ALFA_GATEWAY_CHANNEL_ID', '') ?? '')),
            'transaction_type_id' => trim((string) (dameos_env('ALFA_GATEWAY_TRANSACTION_TYPE_ID', '') ?? '')),
            'merchant_username'   => trim((string) (dameos_env('ALFA_GATEWAY_MERCHANT_USERNAME', '') ?? '')),
            'merchant_password'   => (string) (dameos_env('ALFA_GATEWAY_MERCHANT_PASSWORD', '') ?? ''),
            'merchant_hash'       => (string) (dameos_env('ALFA_GATEWAY_MERCHANT_HASH', '') ?? ''),
            'key1'                => (string) (dameos_env('ALFA_GATEWAY_KEY1', '') ?? ''),
            'key2'                => (string) (dameos_env('ALFA_GATEWAY_KEY2', '') ?? ''),
            'return_url'          => trim((string) (dameos_env('ALFA_GATEWAY_RETURN_URL', '') ?? '')),
            'listener_url'        => trim((string) (dameos_env('ALFA_GATEWAY_LISTENER_URL', '') ?? '')),
        ];
    }
}

if (!function_exists('dameos_alfa_is_ready')) {
    function dameos_alfa_is_ready(): bool
    {
        $cfg = dameos_alfa_config();
        return $cfg['enabled']
            && $cfg['environment'] !== ''
            && $cfg['merchant_id'] !== ''
            && $cfg['store_id'] !== ''
            && $cfg['channel_id'] !== ''
            && $cfg['transaction_type_id'] !== ''
            && $cfg['merchant_username'] !== ''
            && $cfg['merchant_password'] !== ''
            && $cfg['merchant_hash'] !== ''
            && $cfg['key1'] !== ''
            && $cfg['key2'] !== ''
            && $cfg['return_url'] !== '';
    }
}

if (!function_exists('dameos_alfa_build_request_hash')) {
    /**
     * @param array<string, string|int|float> $fields
     */
    function dameos_alfa_build_request_hash(array $fields): string
    {
        $cfg = dameos_alfa_config();
        if ($cfg['key1'] === '' || $cfg['key2'] === '') {
            dameos_payment_log('alfa', 'error', 'config_incomplete', 'ALFA_GATEWAY_KEY1 or ALFA_GATEWAY_KEY2 is missing in .env.');
            throw new RuntimeException('Alfa Gateway encryption keys are missing.');
        }

        $pairs = [];
        foreach ($fields as $k => $v) {
            $pairs[] = $k . '=' . $v;
        }
        $mapString = implode('&', $pairs);

        // Minor: APG expects AES-128-CBC encryption using Key1 as cipher key and Key2 as IV.
        $encrypted = openssl_encrypt($mapString, 'AES-128-CBC', $cfg['key1'], OPENSSL_RAW_DATA, $cfg['key2']);
        if ($encrypted === false) {
            dameos_payment_log('alfa', 'error', 'hash_failed', 'Failed to compute Alfa Gateway RequestHash.');
            throw new RuntimeException('Unable to generate Alfa Gateway request hash.');
        }

        return base64_encode($encrypted);
    }
}

if (!function_exists('dameos_alfa_build_payment_payload')) {
    /**
     * @param array<string, string|int|float> $extraFields
     * @return array<string, string>
     */
    function dameos_alfa_build_payment_payload(string $orderRef, string $amount, array $extraFields = []): array
    {
        $cfg = dameos_alfa_config();
        if (!dameos_alfa_is_ready()) {
            dameos_payment_log('alfa', 'error', 'config_incomplete', 'Alfa Gateway is disabled or missing required .env values.', [
                'enabled' => (bool) $cfg['enabled'],
            ]);
            throw new RuntimeException('Alfa Gateway configuration is incomplete.');
        }

        $orderRef = trim($orderRef);
        $amount   = trim($amount);
        if ($orderRef === '' || $amount === '' || !is_numeric($amount) || (float) $amount <= 0) {
            dameos_payment_log('alfa', 'warning', 'invalid_input', 'Rejected Alfa payload with invalid order reference or amount.');
            throw new InvalidArgumentException('Valid order reference and positive amount are required.');
        }

        $fields = array_merge([
            'HS_MerchantId'       => (string) $cfg['merchant_id'],
            'HS_StoreId'          => (string) $cfg['store_id'],
            'HS_ChannelId'        => (string) $cfg['channel_id'],
            'HS_TransactionType'  => (string) $cfg['transaction_type_id'],
            'HS_MerchantUsername' => (string) $cfg['merchant_username'],
            'HS_MerchantPassword' => (string) $cfg['merchant_password'],
            'HS_MerchantHash'     => (string) $cfg['merchant_hash'],
            'HS_ReturnURL'        => (string) $cfg['return_url'],
            'HS_TransactionReferenceNumber' => $orderRef,
            'HS_TransactionAmount'          => number_format((float) $amount, 2, '.', ''),
        ], array_map('strval', $extraFields));

        if ($cfg['listener_url'] !== '') {
            $fields['HS_ListenerURL'] = (string) $cfg['listener_url'];
        }

        $fields['HS_RequestHash'] = dameos_alfa_build_request_hash($fields);
        return $fields;
    }
}

if (!function_exists('dameos_alfa_verify_callback')) {
    /**
     * @param array<string, string|int|float> $fields
     */
    function dameos_alfa_verify_callback(array $fields, string $providedHash): bool
    {
        $providedHash = trim($providedHash);
        if ($providedHash === '') {
            dameos_payment_log('alfa', 'warning', 'callback_rejected', 'Rejected Alfa Gateway callback with empty hash.');
            return false;
        }

        unset($fields['RequestHash'], $fields['HS_RequestHash']);
        try {
            $expected = dameos_alfa_build_request_hash($fields);
        } catch (Throwable $e) {
            return false;
        }

        $valid = hash_equals($expected, $providedHash);
        if (!$valid) {
            dameos_payment_log('alfa', 'warning', 'callback_hash_invalid', 'Rejected Alfa Gateway callback with invalid hash.');
        }

        return $valid;
    }
}
