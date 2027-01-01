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
