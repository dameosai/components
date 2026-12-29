<?php
declare(strict_types=1);

/* ============================================================
 * 1. Dependencies
 * ============================================================ */
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'db' . DIRECTORY_SEPARATOR . 'db.php';

/* ============================================================
 * 2. Structured Logging (logs/argon2id.log)
 * ============================================================ */
if (!function_exists('dameos_argon2id_log')) {
    /**
     * @param array<string, mixed> $context
     */
    function dameos_argon2id_log(string $level, string $event, string $message, array $context = []): void
    {
        $logDir = dameos_base_path() . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }

        // Minor: Strip sensitive password and hash values before writing logs.
        foreach (['password', 'plain', 'hash', 'new_hash', 'secret', 'token'] as $sensitive) {
            unset($context[$sensitive]);
        }

        $entry = array_merge([
            'ts'         => gmdate('Y-m-d\TH:i:s\Z'),
            'level'      => strtolower($level),
            'request_id' => dameos_request_id(),
            'component'  => 'argon2id',
            'event'      => $event,
            'message'    => $message,
            'script'     => $_SERVER['SCRIPT_NAME'] ?? (PHP_SAPI === 'cli' ? 'cli' : 'unknown'),
        ], $context);

        $line = json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL;
        @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'argon2id.log', $line, FILE_APPEND | LOCK_EX);
    }
}

/* ============================================================
 * 3. Algorithm and Cost Configuration
 * ============================================================ */
if (!function_exists('dameos_password_algo')) {
    function dameos_password_algo(): string|int
    {
        // Minor: Prefer Argon2id; fall back to PASSWORD_DEFAULT if build lacks it.
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    }
}

if (!function_exists('dameos_password_options')) {
    /**
     * @return array<string, int>
     */
    function dameos_password_options(): array
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return [
                'memory_cost' => 65536,
                'time_cost'   => 3,
                'threads'     => 2,
            ];
        }

        return ['cost' => 12];
    }
}

/* ============================================================
 * 4. Hashing, Verification, and Transparent Upgrade
 * ============================================================ */
if (!function_exists('dameos_password_hash')) {
    function dameos_password_hash(string $password): string
    {
        if ($password === '') {
            dameos_argon2id_log('warning', 'empty_password', 'Refused to hash an empty password.');
            throw new InvalidArgumentException('Password cannot be empty.');
        }

        $algo = dameos_password_algo();
        $hash = password_hash($password, $algo, dameos_password_options());

        if ($hash === false) {
            dameos_argon2id_log('error', 'hash_failed', 'Password hashing returned false.');
            throw new RuntimeException('Unable to hash password.');
        }

        return $hash;
    }
}

if (!function_exists('dameos_password_verify')) {
    function dameos_password_verify(string $password, string $hash): bool
    {
        if ($password === '' || $hash === '') {
            return false;
        }

        return password_verify($password, $hash);
    }
}

if (!function_exists('dameos_password_needs_rehash')) {
    function dameos_password_needs_rehash(string $hash): bool
    {
        if ($hash === '') {
            return true;
        }

        return password_needs_rehash($hash, dameos_password_algo(), dameos_password_options());
    }
}

if (!function_exists('dameos_password_upgrade_if_needed')) {
    function dameos_password_upgrade_if_needed(string $password, string $hash): ?string
    {
        if (!dameos_password_verify($password, $hash)) {
            return null;
        }

        if (!dameos_password_needs_rehash($hash)) {
            return null;
        }

        $newHash = dameos_password_hash($password);
        dameos_argon2id_log('info', 'hash_upgraded', 'Legacy password hash upgraded to current Argon2id settings.');
        return $newHash;
    }
}
