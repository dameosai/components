<?php
declare(strict_types=1);

/* ============================================================
 * DameosAI Ecosystem - Centralized Runtime Config & Module Hub
 * Location (Live): /home/sites/31a/f/ff536b85a5/components/db/config.php
 *
 * NOTE: All raw database credentials & PDO connections live ONLY
 *       in components/db/db.php (loaded below). Never add DB
 *       host/user/password literals to this file.
 * ============================================================ */

if (defined('DAMEOS_CENTRAL_CONFIG_LOADED')) {
    return;
}
define('DAMEOS_CENTRAL_CONFIG_LOADED', true);

date_default_timezone_set('Asia/Karachi');
@header_remove('X-Powered-By');
@header_remove('Server');

/* ------------------------------------------------------------
 * 1. Core Database & Environment Bootstrap (db.php)
 * ------------------------------------------------------------ */
$compDbDir     = __DIR__;
$compRoot      = dirname($compDbDir);
$compModDir    = $compRoot . DIRECTORY_SEPARATOR . 'components';
$compHelperDir = $compRoot . DIRECTORY_SEPARATOR . 'helper';

require_once $compDbDir . DIRECTORY_SEPARATOR . 'db.php';
dameos_load_env();

/* ------------------------------------------------------------
 * 2. Interlink Centralized Components & OAuth/CAPTCHA Helpers
 * ------------------------------------------------------------ */
$centralModules = [
    $compModDir . DIRECTORY_SEPARATOR . 'smtp.php',
    $compModDir . DIRECTORY_SEPARATOR . 'argon2id.php',
    $compModDir . DIRECTORY_SEPARATOR . 'jwt.php',
    $compModDir . DIRECTORY_SEPARATOR . 'whatsapp-otp.php',
    $compModDir . DIRECTORY_SEPARATOR . 'whatsapp-support.php',
    $compModDir . DIRECTORY_SEPARATOR . 'payment-gateway.php',
    $compModDir . DIRECTORY_SEPARATOR . 'error-message.php',
    $compModDir . DIRECTORY_SEPARATOR . 'countries.php',
    $compHelperDir . DIRECTORY_SEPARATOR . 'social-oauth.php',
    $compHelperDir . DIRECTORY_SEPARATOR . 'recaptcha-oauth.php',
];

foreach ($centralModules as $modulePath) {
    if (is_file($modulePath)) {
        require_once $modulePath;
    }
}

/* ------------------------------------------------------------
 * 3. Centralized Logging Directory (Outside Public Web Root)
 * ------------------------------------------------------------ */
$centralLogDir = dameos_base_path() . DIRECTORY_SEPARATOR . 'logs';
if (!is_dir($centralLogDir)) {
    @mkdir($centralLogDir, 0750, true);
}

/* ------------------------------------------------------------
 * 4. Environment-Driven Portal & Site URL Helpers
 * ------------------------------------------------------------ */
if (!function_exists('dameos_site_url')) {
    function dameos_site_url(string $envKey, string $path = ''): string
    {
        $base  = rtrim(trim((string) (dameos_env($envKey, '') ?? '')), '/');
        $clean = ltrim($path, '/');
        if ($base === '') {
            return $clean === '' ? '/' : '/' . $clean;
        }
        return $clean === '' ? $base . '/' : $base . '/' . $clean;
    }
}

if (!function_exists('dai_site_url')) {
    function dai_site_url(string $path = ''): string
    {
        return dameos_site_url('SITE_URL', $path);
    }
}

if (!function_exists('dai_auth_url')) {
    function dai_auth_url(string $path = ''): string
    {
        return dameos_site_url('AUTH_SITE_URL', $path);
    }
}

if (!function_exists('dai_policies_url')) {
    function dai_policies_url(string $path = ''): string
    {
        return dameos_site_url('POLICIES_SITE_URL', $path);
    }
}

if (!function_exists('dai_lms_url')) {
    function dai_lms_url(string $path = ''): string
    {
        return dameos_site_url('LMS_SITE_URL', $path);
    }
}

if (!function_exists('dai_pms_url')) {
    function dai_pms_url(string $path = ''): string
    {
        return dameos_site_url('PMS_SITE_URL', $path);
    }
}

if (!function_exists('dai_hrms_url')) {
    function dai_hrms_url(string $path = ''): string
    {
        return dameos_site_url('HRMS_SITE_URL', $path);
    }
}

if (!function_exists('dai_support_url')) {
    function dai_support_url(string $path = ''): string
    {
        return dameos_site_url('SUPPORT_SITE_URL', $path);
    }
}

if (!function_exists('dai_admin_url')) {
    function dai_admin_url(string $path = ''): string
    {
        return dameos_site_url('ADMIN_SITE_URL', $path);
    }
}

/* ------------------------------------------------------------
 * 5. Shared Database Accessors (Delegating to db.php)
 * ------------------------------------------------------------ */
if (!function_exists('dai_db')) {
    function dai_db(): PDO
    {
        return get_db_connection('dai');
    }
}

if (!function_exists('lms_db')) {
    function lms_db(): PDO
    {
        return get_db_connection('lms');
    }
}

/* ------------------------------------------------------------
 * 6. Escaping & HTTPS Helpers
 * ------------------------------------------------------------ */
if (!function_exists('dameos_is_https')) {
    function dameos_is_https(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
            return true;
        }
        $cfVisitor = (string) ($_SERVER['HTTP_CF_VISITOR'] ?? '');
        if ($cfVisitor !== '' && stripos($cfVisitor, '"scheme":"https"') !== false) {
            return true;
        }
        return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }
}

if (!function_exists('h')) {
    function h(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
    }
}

/* ------------------------------------------------------------
 * 7. Merged Portal Runtime Helpers (Loaded by Active Portal)
 * ------------------------------------------------------------ */
$activePortal = defined('DAMEOS_PORTAL') ? strtolower((string) DAMEOS_PORTAL) : '';

if ($activePortal === 'dameosai') {
    $daiRuntime = $compDbDir . DIRECTORY_SEPARATOR . 'dameosai-runtime.php';
    if (is_file($daiRuntime)) {
        require_once $daiRuntime;
    }
} elseif ($activePortal === 'lms') {
    $lmsRuntime = $compDbDir . DIRECTORY_SEPARATOR . 'lms-runtime.php';
    if (is_file($lmsRuntime)) {
        require_once $lmsRuntime;
    }
    $lmsHelpers = $compDbDir . DIRECTORY_SEPARATOR . 'lms-helpers.php';
    if (is_file($lmsHelpers)) {
        require_once $lmsHelpers;
    }
}
