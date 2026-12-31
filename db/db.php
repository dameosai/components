<?php
declare(strict_types=1);

/* ============================================================
 * 1. Base Path and Environment Configuration
 * ============================================================ */
if (!function_exists('dameos_base_path')) {
    function dameos_base_path(): string
    {
        $liveRoot = '/home/sites/31a/f/ff536b85a5';
        if (is_file($liveRoot . '/.env')) {
            return $liveRoot;
        }
        return dirname(__DIR__, 2);
    }
}

if (!function_exists('dameos_load_env')) {
    function dameos_load_env(?string $envPath = null): void
    {
        static $loaded = false;
        if ($loaded) {
            return;
        }

        $path = $envPath ?? (dameos_base_path() . DIRECTORY_SEPARATOR . '.env');
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Environment configuration file is missing or unreadable.');
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            throw new RuntimeException('Unable to read environment configuration file.');
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            if ($key === '') {
                continue;
            }

            // Minor: Remove matching quotes so values remain consistent.
            $len = strlen($value);
            if ($len >= 2 && (
                ($value[0] === '"' && $value[$len - 1] === '"') ||
                ($value[0] === "'" && $value[$len - 1] === "'")
            )) {
                $value = substr($value, 1, -1);
            }

            if (getenv($key) === false) {
                putenv("{$key}={$value}");
            }
            if (!array_key_exists($key, $_ENV)) {
                $_ENV[$key] = $value;
            }
        }

        $loaded = true;
    }
}

if (!function_exists('dameos_env')) {
    function dameos_env(string $key, ?string $default = null): ?string
    {
        dameos_load_env();

        if (array_key_exists($key, $_ENV)) {
            return (string) $_ENV[$key];
        }

        $val = getenv($key);
        return $val === false ? $default : (string) $val;
    }
}

if (!function_exists('dameos_request_id')) {
    function dameos_request_id(): string
    {
        static $requestId = null;
        if ($requestId === null) {
            $requestId = bin2hex(random_bytes(8));
        }
        return $requestId;
    }
}

/* ============================================================
 * 2. Structured Database Logging
 * ============================================================ */
if (!function_exists('dameos_db_log')) {
    function dameos_db_log(string $dbKey, string $level, string $event, string $message, array $context = []): void
    {
        $logDir = dameos_base_path() . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }

        // Minor: Exclude credentials and identifiers from log context.
        foreach (['pass', 'password', 'user', 'username', 'secret', 'token', 'dsn'] as $sensitive) {
            unset($context[$sensitive]);
        }

        $entry = array_merge([
            'ts' => gmdate('Y-m-d\TH:i:s\Z'),
            'level' => strtolower($level),
            'request_id' => dameos_request_id(),
            'component' => 'db',
            'db' => $dbKey,
            'event' => $event,
            'message' => $message,
            'script' => $_SERVER['SCRIPT_NAME'] ?? (PHP_SAPI === 'cli' ? 'cli' : 'unknown'),
        ], $context);

        $line = json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL;
        @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'db.log', $line, FILE_APPEND | LOCK_EX);
    }
}

if (!function_exists('dameos_db_log_error')) {
    function dameos_db_log_error(string $dbKey, string $message, array $context = []): void
    {
        dameos_db_log($dbKey, 'error', 'db_error', $message, $context);
    }
}

/* ============================================================
 * 3. Database Credential Mapping
 * ============================================================ */
if (!function_exists('dameos_db_map')) {
    function dameos_db_map(): array
    {
        dameos_load_env();
        $port = dameos_env('DB_PORT', '3306') ?? '3306';

        return [
            'auth' => [
                'host' => dameos_env('AUTH_DB_HOST', '') ?? '',
                'port' => $port,
                'name' => dameos_env('AUTH_DB_NAME', '') ?? '',
                'user' => dameos_env('AUTH_DB_USER', '') ?? '',
                'pass' => dameos_env('AUTH_DB_PASS', '') ?? '',
            ],
            'admin' => [
                'host' => dameos_env('ADMIN_DB_HOST', '') ?? '',
                'port' => $port,
                'name' => dameos_env('ADMIN_DB_NAME', '') ?? '',
                'user' => dameos_env('ADMIN_DB_USER', '') ?? '',
                'pass' => dameos_env('ADMIN_DB_PASS', '') ?? '',
            ],
            'dameosai' => [
                'host' => dameos_env('DAI_DB_HOST', '') ?? '',
                'port' => $port,
                'name' => dameos_env('DAI_DB_NAME', '') ?? '',
                'user' => dameos_env('DAI_DB_USER', '') ?? '',
                'pass' => dameos_env('DAI_DB_PASS', '') ?? '',
            ],
            'lms' => [
                'host' => dameos_env('LMS_DB_HOST', '') ?? '',
                'port' => $port,
                'name' => dameos_env('LMS_DB_NAME', '') ?? '',
                'user' => dameos_env('LMS_DB_USER', '') ?? '',
                'pass' => dameos_env('LMS_DB_PASS', '') ?? '',
            ],
            'pms' => [
                'host' => dameos_env('PMS_DB_HOST', '') ?? '',
                'port' => $port,
                'name' => dameos_env('PMS_DB_NAME', '') ?? '',
                'user' => dameos_env('PMS_DB_USER', '') ?? '',
                'pass' => dameos_env('PMS_DB_PASS', '') ?? '',
            ],
            'hrms' => [
                'host' => dameos_env('HRMS_DB_HOST', '') ?? '',
                'port' => $port,
                'name' => dameos_env('HRMS_DB_NAME', '') ?? '',
                'user' => dameos_env('HRMS_DB_USER', '') ?? '',
                'pass' => dameos_env('HRMS_DB_PASS', '') ?? '',
            ],
            'support' => [
                'host' => dameos_env('SUPPORT_DB_HOST', '') ?? '',
                'port' => $port,
                'name' => dameos_env('SUPPORT_DB_NAME', '') ?? '',
                'user' => dameos_env('SUPPORT_DB_USER', '') ?? '',
                'pass' => dameos_env('SUPPORT_DB_PASS', '') ?? '',
            ],
        ];
    }
}

/* ============================================================
 * 4. PDO Connections
 * ============================================================ */
if (!function_exists('get_db_connection')) {
    function get_db_connection(string $key): PDO
    {
        static $connections = [];

        $normalized = strtolower(trim($key));
        // Minor: Keep backward compatibility with the DAI shorthand.
        if ($normalized === 'dai') {
            $normalized = 'dameosai';
        }

        if (isset($connections[$normalized]) && $connections[$normalized] instanceof PDO) {
            return $connections[$normalized];
        }

        $map = dameos_db_map();
        if (!isset($map[$normalized])) {
            dameos_db_log($normalized, 'error', 'unknown_db_key', 'Requested database key is not configured.');
            throw new InvalidArgumentException("Unknown database key: {$key}");
        }

        $cfg = $map[$normalized];
        if ($cfg['host'] === '' || $cfg['name'] === '' || $cfg['user'] === '') {
            dameos_db_log($normalized, 'error', 'config_missing', 'Database host, name or user is missing in .env.', [
                'host' => $cfg['host'],
                'port' => $cfg['port'],
                'dbname' => $cfg['name'],
            ]);
            throw new RuntimeException('Database configuration is incomplete.');
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $cfg['host'],
            $cfg['port'],
            $cfg['name']
        );

        try {
            $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
            ]);
            $connections[$normalized] = $pdo;
            return $pdo;
        } catch (PDOException $e) {
            dameos_db_log($normalized, 'error', 'connection_failed', 'PDO database connection failed.', [
                'host' => $cfg['host'],
                'port' => $cfg['port'],
                'dbname' => $cfg['name'],
                'code' => (string) $e->getCode(),
            ]);
            throw new RuntimeException('Database connection failed.');
        }
    }
}

/* ============================================================
 * 5. Database Convenience Helpers
 * ============================================================ */
if (!function_exists('db_auth')) {
    function db_auth(): PDO
    {
        return get_db_connection('auth');
    }
}
if (!function_exists('db_admin')) {
    function db_admin(): PDO
    {
        return get_db_connection('admin');
    }
}
if (!function_exists('db_dameosai')) {
    function db_dameosai(): PDO
    {
        return get_db_connection('dameosai');
    }
}
if (!function_exists('db_lms')) {
    function db_lms(): PDO
    {
        return get_db_connection('lms');
    }
}
if (!function_exists('db_pms')) {
    function db_pms(): PDO
    {
        return get_db_connection('pms');
    }
}
if (!function_exists('db_hrms')) {
    function db_hrms(): PDO
    {
        return get_db_connection('hrms');
    }
}
if (!function_exists('db_support')) {
    function db_support(): PDO
    {
        return get_db_connection('support');
    }
}

/* ============================================================
 * 5. Table-Aware Routing PDO Proxy (for multi-DB admin pages)
 * ============================================================ */
if (!class_exists('DameosRoutingPDO')) {
    class DameosRoutingPDO
    {
        private string $defaultKey;
        private ?PDO $lastConn = null;

        public function __construct(string $defaultKey = 'dai')
        {
            $this->defaultKey = $defaultKey;
        }

        private function resolveForSql(string $sql): PDO
        {
            if (preg_match('/\b(?:FROM|INTO|UPDATE|TRUNCATE(?:\s+TABLE)?)\s+`?([a-zA-Z0-9_]+)`?/i', $sql, $m)) {
                $table = strtolower($m[1]);
                if (function_exists('dameos_db_for_table')) {
                    $conn = dameos_db_for_table($table);
                    $this->lastConn = $conn;
                    return $conn;
                }
            }
            $conn = get_db_connection($this->defaultKey);
            $this->lastConn = $conn;
            return $conn;
        }

        /** @param array<int, mixed> $options */
        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return $this->resolveForSql($query)->prepare($query, $options);
        }

        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
        {
            $conn = $this->resolveForSql($query);
            return $fetchMode === null ? $conn->query($query) : $conn->query($query, $fetchMode, ...$fetchModeArgs);
        }

        public function exec(string $statement): int|false
        {
            return $this->resolveForSql($statement)->exec($statement);
        }

        public function lastInsertId(?string $name = null): string|false
        {
            $conn = $this->lastConn ?? get_db_connection($this->defaultKey);
            return $name === null ? $conn->lastInsertId() : $conn->lastInsertId($name);
        }

        public function beginTransaction(): bool
        {
            $conn = $this->lastConn ?? get_db_connection($this->defaultKey);
            return $conn->beginTransaction();
        }

        public function commit(): bool
        {
            $conn = $this->lastConn ?? get_db_connection($this->defaultKey);
            return $conn->commit();
        }

        public function rollBack(): bool
        {
            $conn = $this->lastConn ?? get_db_connection($this->defaultKey);
            return $conn->rollBack();
        }

        public function inTransaction(): bool
        {
            $conn = $this->lastConn ?? get_db_connection($this->defaultKey);
            return $conn->inTransaction();
        }

        public function quote(string $string, int $type = PDO::PARAM_STR): string|false
        {
            $conn = $this->lastConn ?? get_db_connection($this->defaultKey);
            return $conn->quote($string, $type);
        }
    }
}
