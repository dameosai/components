<?php
declare(strict_types=1);

/* ============================================================
 * DameosAI Ecosystem - Central Config Interface (Get / Put)
 * Location (Live): /home/sites/31a/f/ff536b85a5/components/db/config.php
 *
 * Clean 3-file structure (like C++ headers/impl/main):
 *   1. db.php     -> .env loader & PDO connections (logs/db.log)
 *   2. helper.php -> all runtime logic & loggers   (logs/*.log)
 *   3. config.php -> get/put API & portal wiring   (logs/config.log)
 * ============================================================ */

if (defined('DAMEOS_CENTRAL_CONFIG_LOADED')) {
    return;
}
define('DAMEOS_CENTRAL_CONFIG_LOADED', true);

date_default_timezone_set('Asia/Karachi');
@header_remove('X-Powered-By');
@header_remove('Server');

/* ------------------------------------------------------------
 * 1. Core Includes (db.php + Shared Modules + helper.php)
 * ------------------------------------------------------------ */
$compDbDir     = __DIR__;
$compRoot      = dirname($compDbDir);
$compModDir    = $compRoot . DIRECTORY_SEPARATOR . 'components';
$compHelperDir = $compRoot . DIRECTORY_SEPARATOR . 'helper';

require_once $compDbDir . DIRECTORY_SEPARATOR . 'db.php';
dameos_load_env();

/* ------------------------------------------------------------
 * 1a. Global Crash-Proof Error Renderer (DameosAI/system/errors/)
 * Registered BEFORE modules & helper.php so any uncaught exception
 * or fatal error across any portal renders the branded error UI.
 * ------------------------------------------------------------ */
if (!function_exists('dameos_render_system_error')) {
    function dameos_render_system_error(int $code = 500): void
    {
        static $rendered = false;
        if ($rendered) {
            return;
        }
        $rendered = true;

        $supported = [401, 403, 404, 419, 429, 500, 503];
        if (!in_array($code, $supported, true)) {
            $code = 500;
        }

        if (PHP_SAPI === 'cli') {
            return;
        }

        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        $isXhr  = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
        if ($isXhr || (str_contains($accept, 'application/json') && !str_contains($accept, 'text/html'))) {
            if (!headers_sent()) {
                http_response_code($code);
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: no-store');
            }
            echo json_encode(['success' => false, 'status' => $code, 'error' => 'A server error occurred. Please try again.']);
            return;
        }

        $base       = function_exists('dameos_base_path') ? rtrim(dameos_base_path(), '/\\') : dirname(__DIR__, 2);
        $candidates = [
            '/home/sites/31a/f/ff536b85a5/public_html/system/errors/' . $code . '.php',
            $base . DIRECTORY_SEPARATOR . 'public_html' . DIRECTORY_SEPARATOR . 'system' . DIRECTORY_SEPARATOR . 'errors' . DIRECTORY_SEPARATOR . $code . '.php',
            $base . DIRECTORY_SEPARATOR . 'DameosAI' . DIRECTORY_SEPARATOR . 'system' . DIRECTORY_SEPARATOR . 'errors' . DIRECTORY_SEPARATOR . $code . '.php',
            $base . DIRECTORY_SEPARATOR . 'dameosai' . DIRECTORY_SEPARATOR . 'system' . DIRECTORY_SEPARATOR . 'errors' . DIRECTORY_SEPARATOR . $code . '.php',
        ];
        foreach ($candidates as $errFile) {
            if (is_file($errFile)) {
                if (!headers_sent()) {
                    http_response_code($code);
                }
                @include $errFile;
                return;
            }
        }

        $siteUrl = rtrim((string) (dameos_env('SITE_URL', 'https://dameosai.com') ?? 'https://dameosai.com'), '/');
        if (!headers_sent() && $siteUrl !== '') {
            header('Location: ' . $siteUrl . '/system/errors/' . $code, true, 302);
            return;
        }
        if (!headers_sent()) {
            http_response_code($code);
            header('Content-Type: text/html; charset=utf-8');
        }
        echo '<!doctype html><meta charset="utf-8"><title>Error ' . $code . ' | Dameosai</title><body style="font-family:Inter,sans-serif;text-align:center;padding:80px 20px;"><h1>Error ' . $code . '</h1><p>Something went wrong. Please try again shortly.</p><a href="' . htmlspecialchars($siteUrl . '/', ENT_QUOTES, 'UTF-8') . '">Back to Home</a></body>';
    }
}

if (!defined('DAMEOS_ERROR_HANDLERS_REGISTERED')) {
    define('DAMEOS_ERROR_HANDLERS_REGISTERED', true);
    @ini_set('display_errors', '0');

    set_exception_handler(static function (Throwable $e): void {
        $base   = function_exists('dameos_base_path') ? dameos_base_path() : dirname(__DIR__, 2);
        $logDir = $base . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }
        $line = json_encode([
            'ts'      => gmdate('Y-m-d\TH:i:s\Z'),
            'level'   => 'error',
            'log'     => 'fatal-errors',
            'event'   => 'uncaught_exception',
            'portal'  => defined('DAMEOS_PORTAL') ? (string) DAMEOS_PORTAL : 'unknown',
            'script'  => (string) ($_SERVER['SCRIPT_NAME'] ?? ''),
            'class'   => get_class($e),
            'message' => $e->getMessage(),
            'file'    => basename($e->getFile()) . ':' . $e->getLine(),
        ], JSON_UNESCAPED_SLASHES) . PHP_EOL;
        @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'fatal-errors.log', $line, FILE_APPEND | LOCK_EX);
        dameos_render_system_error(500);
        exit;
    });

    register_shutdown_function(static function (): void {
        $err = error_get_last();
        if (!is_array($err)) {
            return;
        }
        $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR];
        if (!in_array((int) ($err['type'] ?? 0), $fatalTypes, true)) {
            return;
        }
        $base   = function_exists('dameos_base_path') ? dameos_base_path() : dirname(__DIR__, 2);
        $logDir = $base . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }
        $line = json_encode([
            'ts'      => gmdate('Y-m-d\TH:i:s\Z'),
            'level'   => 'critical',
            'log'     => 'fatal-errors',
            'event'   => 'php_fatal_error',
            'portal'  => defined('DAMEOS_PORTAL') ? (string) DAMEOS_PORTAL : 'unknown',
            'script'  => (string) ($_SERVER['SCRIPT_NAME'] ?? ''),
            'type'    => (int) ($err['type'] ?? 0),
            'message' => (string) ($err['message'] ?? ''),
            'file'    => basename((string) ($err['file'] ?? '')) . ':' . (int) ($err['line'] ?? 0),
        ], JSON_UNESCAPED_SLASHES) . PHP_EOL;
        @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'fatal-errors.log', $line, FILE_APPEND | LOCK_EX);
        dameos_render_system_error(500);
    });
}

$centralModules = [
    $compModDir . DIRECTORY_SEPARATOR . 'smtp.php',
    $compModDir . DIRECTORY_SEPARATOR . 'argon2id.php',
    $compModDir . DIRECTORY_SEPARATOR . 'jwt.php',
    $compModDir . DIRECTORY_SEPARATOR . 'whatsapp-otp.php',
    $compModDir . DIRECTORY_SEPARATOR . 'whatsapp-support.php',
    $compModDir . DIRECTORY_SEPARATOR . 'payment-gateway.php',
    $compModDir . DIRECTORY_SEPARATOR . 'error-message.php',
    $compModDir . DIRECTORY_SEPARATOR . 'countries.php',
    $compModDir . DIRECTORY_SEPARATOR . 'pagination.php',
    $compModDir . DIRECTORY_SEPARATOR . 'profile-card.php',
    $compHelperDir . DIRECTORY_SEPARATOR . 'social-oauth.php',
    $compHelperDir . DIRECTORY_SEPARATOR . 'recaptcha-oauth.php',
];

foreach ($centralModules as $modulePath) {
    if (is_file($modulePath)) {
        require_once $modulePath;
    }
}

require_once $compDbDir . DIRECTORY_SEPARATOR . 'helper.php';

/* ------------------------------------------------------------
 * 2. Runtime Config Store (GET / PUT API)
 * ------------------------------------------------------------ */
if (!function_exists('dameos_config_store')) {
    /**
     * @return array<string, mixed>
     */
    function &dameos_config_store(): array
    {
        static $store = null;
        if ($store === null) {
            $store = [
                'portal'    => defined('DAMEOS_PORTAL') ? strtolower((string) DAMEOS_PORTAL) : '',
                'urls'      => dameos_portal_urls(),
                'databases' => dameos_db_table_map(),
            ];
        }
        return $store;
    }
}

if (!function_exists('dameos_config_get')) {
    /**
     * Gets a runtime config value (checks in-memory store, then .env).
     */
    function dameos_config_get(string $key, mixed $default = null): mixed
    {
        $store = &dameos_config_store();
        if (array_key_exists($key, $store)) {
            return $store[$key];
        }
        $envVal = dameos_env($key, null);
        return $envVal !== null ? $envVal : $default;
    }
}

if (!function_exists('dameos_config_put')) {
    /**
     * Stores a runtime config value in memory and logs key update (never value).
     */
    function dameos_config_put(string $key, mixed $value): void
    {
        $store       = &dameos_config_store();
        $store[$key] = $value;
        dameos_write_log('config', 'info', 'config_put', 'Runtime configuration key updated.', ['key' => $key]);
    }
}

/* ------------------------------------------------------------
 * 3. Database Settings Table (GET / PUT API)
 * ------------------------------------------------------------ */
if (!function_exists('dameos_db_setting_get')) {
    function dameos_db_setting_get(string $key, ?string $default = null, ?PDO $pdo = null): ?string
    {
        try {
            $conn = $pdo ?? admin_db();
            $stmt = $conn->prepare('SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1');
            $stmt->execute([trim($key)]);
            $val = $stmt->fetchColumn();
            return $val !== false ? (string) $val : $default;
        } catch (Throwable $e) {
            dameos_write_log('config', 'warning', 'setting_get_failed', 'Failed reading DB setting.', [
                'key'   => $key,
                'error' => $e->getMessage(),
            ]);
            return $default;
        }
    }
}

if (!function_exists('dameos_db_setting_put')) {
    function dameos_db_setting_put(string $key, string $value, ?PDO $pdo = null): bool
    {
        try {
            $conn = $pdo ?? admin_db();
            $stmt = $conn->prepare(
                'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
            );
            $ok = $stmt->execute([trim($key), $value]);
            dameos_write_log('config', 'info', 'setting_put', 'Updated DB setting.', ['key' => $key, 'ok' => $ok]);
            return $ok;
        } catch (Throwable $e) {
            dameos_write_log('config', 'error', 'setting_put_failed', 'Failed updating DB setting.', [
                'key'   => $key,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }
}

/* ------------------------------------------------------------
 * 4. Portal Bootstrap Log
 * ------------------------------------------------------------ */
dameos_write_log('config', 'info', 'config_loaded', 'Central config initialized.', [
    'portal' => (string) dameos_config_get('portal', ''),
]);
