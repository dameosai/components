<?php
declare(strict_types=1);

/* ============================================================
 * DameosAI Ecosystem - Centralized Runtime Helper Implementation
 * Location (Live): /home/sites/31a/f/ff536b85a5/components/db/helper.php
 *
 * Contains all heavy runtime logic, DB query helpers, portal URL
 * resolvers, and the shared per-file JSONL logger (logs/*.log).
 * Entrypoint & get/put API live in components/db/config.php.
 * ============================================================ */

/* ------------------------------------------------------------
 * 1. Unified Per-File Structured Logger (logs/{name}.log)
 * ------------------------------------------------------------ */
if (!function_exists('dameos_write_log')) {
    /**
     * Writes a structured JSON line to /home/sites/31a/f/ff536b85a5/logs/{name}.log
     * (or parent workspace logs/ locally). Automatically strips sensitive fields.
     *
     * @param array<string, mixed> $context
     */
    function dameos_write_log(string $logName, string $level, string $event, string $message, array $context = []): void
    {
        $baseDir = function_exists('dameos_base_path') ? dameos_base_path() : dirname(__DIR__, 2);
        $logDir  = $baseDir . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }

        $safeName = preg_replace('/[^a-z0-9_-]/i', '-', strtolower(trim($logName)));
        $safeName = trim((string) $safeName, '-');
        if ($safeName === '') {
            $safeName = 'app';
        }

        // Strip secrets, passwords, tokens, OTPs, and hashes from every log file.
        $blocked = [
            'password', 'pass', 'client_secret', 'secret', 'secret_key', 'api_key',
            'token', 'access_token', 'id_token', 'refresh_token', 'jwt', 'hash',
            'otp', 'code', 'state', 'code_verifier', 'card', 'pan', 'cvv', 'payload',
        ];
        foreach ($blocked as $key) {
            unset($context[$key]);
        }

        $entry = array_merge([
            'ts'         => gmdate('Y-m-d\TH:i:s\Z'),
            'level'      => strtolower(trim($level)),
            'request_id' => function_exists('dameos_request_id') ? dameos_request_id() : 'cli',
            'log'        => $safeName,
            'event'      => $event,
            'message'    => $message,
            'script'     => $_SERVER['SCRIPT_NAME'] ?? (PHP_SAPI === 'cli' ? 'cli' : 'unknown'),
        ], $context);

        $line = json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL;
        @file_put_contents($logDir . DIRECTORY_SEPARATOR . $safeName . '.log', $line, FILE_APPEND | LOCK_EX);
    }
}

if (!function_exists('dameos_uploads_root')) {
    /**
     * Authoritative centralized uploads root directory shared across all portals.
     * Defined at top-level before portal boot routines (e.g. ensure_upload_protection).
     */
    function dameos_uploads_root(): string
    {
        $envDir = trim((string) (dameos_env('PRIVATE_UPLOADS_DIR', '') ?? ($_ENV['PRIVATE_UPLOADS_DIR'] ?? '')));
        if ($envDir !== '') {
            return rtrim($envDir, '/\\');
        }
        $base = function_exists('dameos_base_path') ? dameos_base_path() : dirname(__DIR__, 2);
        return rtrim($base, '/\\') . DIRECTORY_SEPARATOR . 'uploads';
    }
}

/* ------------------------------------------------------------
 * 2. Environment-Driven Portal & Site URL Helpers (No Defaults)
 * ------------------------------------------------------------ */
if (!function_exists('dameos_site_url')) {
    function dameos_site_url(string $envKey, string $path = ''): string
    {
        $base  = rtrim(trim((string) (dameos_env($envKey, '') ?? '')), '/');
        $clean = ltrim($path, '/');
        if ($base === '') {
            return $clean === '' ? '' : $clean;
        }
        return $clean === '' ? $base . '/' : $base . '/' . $clean;
    }
}

if (!function_exists('dameos_portal_urls')) {
    /** @return array<string, string> */
    function dameos_portal_urls(): array
    {
        return [
            'site'     => dameos_site_url('SITE_URL'),
            'auth'     => dameos_site_url('AUTH_SITE_URL'),
            'admin'    => dameos_site_url('ADMIN_SITE_URL'),
            'policies' => dameos_site_url('POLICIES_SITE_URL'),
            'lms'      => dameos_site_url('LMS_SITE_URL'),
            'pms'      => dameos_site_url('PMS_SITE_URL'),
            'hrms'     => dameos_site_url('HRMS_SITE_URL'),
            'support'  => dameos_site_url('SUPPORT_SITE_URL'),
        ];
    }
}

if (!function_exists('dai_site_url'))     { function dai_site_url(string $path = ''): string     { return dameos_site_url('SITE_URL', $path); } }
if (!function_exists('dai_auth_url'))     { function dai_auth_url(string $path = ''): string     { return dameos_site_url('AUTH_SITE_URL', $path); } }
if (!function_exists('dai_policies_url')) { function dai_policies_url(string $path = ''): string { return dameos_site_url('POLICIES_SITE_URL', $path); } }
if (!function_exists('dai_lms_url'))      { function dai_lms_url(string $path = ''): string      { return dameos_site_url('LMS_SITE_URL', $path); } }
if (!function_exists('dai_pms_url'))      { function dai_pms_url(string $path = ''): string      { return dameos_site_url('PMS_SITE_URL', $path); } }
if (!function_exists('dai_hrms_url'))     { function dai_hrms_url(string $path = ''): string     { return dameos_site_url('HRMS_SITE_URL', $path); } }
if (!function_exists('dai_support_url'))  { function dai_support_url(string $path = ''): string  { return dameos_site_url('SUPPORT_SITE_URL', $path); } }
if (!function_exists('dai_admin_url'))    { function dai_admin_url(string $path = ''): string    { return dameos_site_url('ADMIN_SITE_URL', $path); } }

if (!function_exists('dameos_error_page_url')) {
    /** Returns centralized SITE_URL/system/errors/{code} URL. */
    function dameos_error_page_url(int $code): string
    {
        return dameos_site_url('SITE_URL', 'system/errors/' . $code);
    }
}

if (!function_exists('dameos_system_page_url')) {
    /** Returns centralized SITE_URL/system/{page} URL (maintenance | coming-soon). */
    function dameos_system_page_url(string $page): string
    {
        $slug = trim($page, '/');
        return dameos_site_url('SITE_URL', 'system/' . $slug);
    }
}

/* ------------------------------------------------------------
 * 3. Shared DB Accessors (All 7 Databases) & Data Loaders
 * ------------------------------------------------------------ */
if (!function_exists('auth_db'))    { function auth_db(): PDO    { return get_db_connection('auth'); } }
if (!function_exists('admin_db'))   { function admin_db(): PDO   { return get_db_connection('admin'); } }
if (!function_exists('dai_db'))     { function dai_db(): PDO     { return get_db_connection('dai'); } }
if (!function_exists('lms_db'))     { function lms_db(): PDO     { return get_db_connection('lms'); } }
if (!function_exists('hrms_db'))    { function hrms_db(): PDO    { return get_db_connection('hrms'); } }
if (!function_exists('pms_db'))     { function pms_db(): PDO     { return get_db_connection('pms'); } }
if (!function_exists('support_db')) { function support_db(): PDO { return get_db_connection('support'); } }

if (!function_exists('dameos_db_table_map')) {
    /**
     * Exact database -> tables mapping matching md/database/*.sql.
     * @return array<string, array<int, string>>
     */
    function dameos_db_table_map(): array
    {
        return [
            'auth'    => ['users', 'user_data', 'addresses', 'user_sessions', 'password_resets', 'rate_limits', 'social_logins', 'captcha_settings', 'roles', 'role_portal_permissions'],
            'admin'   => ['settings', 'rapid_gateway_webhook_events', 'policies', 'companies', 'page_meta', 'social_links', 'team_members', 'technologies', 'password_resets', 'navigation_menus', 'features', 'activity_logs'],
            'dai'     => ['api_keys', 'blog_categories', 'blog_posts', 'blog_tags', 'blog_post_tags', 'services', 'cart', 'coupons', 'custom_services', 'favorites', 'license_verification_logs', 'orders', 'order_items', 'product_keys', 'project_categories', 'project_stacks', 'quote_requests', 'subscribers', 'testimonials'],
            'lms'     => ['learning_programs', 'learning_applications', 'lms_user_roles', 'lms_categories', 'lms_courses', 'lms_course_sections', 'lms_lessons', 'lms_enrollments', 'lms_lesson_progress', 'lms_assignments', 'lms_assignment_submissions', 'lms_quizzes', 'lms_quiz_questions', 'lms_quiz_attempts', 'lms_certificates', 'lms_notifications', 'lms_settings'],
            'hrms'    => ['user_experience', 'user_education', 'internships', 'internship_positions'],
            'pms'     => ['pms_projects', 'pms_project_members', 'pms_tasks', 'pms_milestones'],
            'support' => ['messages', 'support_tickets', 'support_ticket_replies', 'sent_emails'],
        ];
    }
}

if (!function_exists('dameos_db_for_table')) {
    function dameos_db_for_table(string $table): PDO
    {
        $target = strtolower(trim($table));
        foreach (dameos_db_table_map() as $dbKey => $tables) {
            if (in_array($target, $tables, true)) {
                return get_db_connection($dbKey);
            }
        }
        return dai_db();
    }
}

if (!function_exists('dameos_load_nav_menus')) {
    /** @return array<int, array<string, mixed>> */
    function dameos_load_nav_menus(string $position, ?PDO $pdo = null): array
    {
        try {
            $conn = $pdo ?? admin_db();
            $stmt = $conn->prepare('SELECT * FROM navigation_menus WHERE position = ? ORDER BY sort_order ASC, id ASC');
            $stmt->execute([trim($position)]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            dameos_write_log('config', 'warning', 'nav_menus_load_failed', 'Unable to read navigation_menus from admin DB.', ['position' => $position, 'error' => $e->getMessage()]);
            return [];
        }
    }
}

if (!function_exists('dameos_load_social_links')) {
    /** @return array<int, array<string, mixed>> */
    function dameos_load_social_links(?PDO $pdo = null): array
    {
        try {
            $conn = $pdo ?? admin_db();
            return $conn->query('SELECT * FROM social_links ORDER BY sort_order ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            dameos_write_log('config', 'warning', 'social_links_load_failed', 'Unable to read social_links from admin DB.', ['error' => $e->getMessage()]);
            return [];
        }
    }
}

if (!function_exists('dameos_load_site_settings')) {
    /** @return array<string, string> */
    function dameos_load_site_settings(?PDO $pdo = null): array
    {
        try {
            $conn = $pdo ?? admin_db();
            $rows = $conn->query('SELECT setting_key, setting_value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
            return is_array($rows) ? $rows : [];
        } catch (Throwable $e) {
            dameos_write_log('config', 'warning', 'settings_load_failed', 'Unable to read settings table from admin DB.', ['error' => $e->getMessage()]);
            return [];
        }
    }
}

if (!function_exists('dameos_load_page_meta')) {
    /** @return array<string, mixed>|null */
    function dameos_load_page_meta(string $portal, string $pageName, ?PDO $pdo = null): ?array
    {
        try {
            $conn = $pdo ?? admin_db();
            $stmt = $conn->prepare('SELECT * FROM page_meta WHERE portal = ? AND page_name = ? AND is_active = 1 LIMIT 1');
            $stmt->execute([strtolower(trim($portal)), strtolower(trim($pageName))]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable $e) {
            dameos_write_log('config', 'warning', 'page_meta_load_failed', 'Unable to read page_meta row.', [
                'portal' => $portal,
                'page'   => $pageName,
                'error'  => $e->getMessage(),
            ]);
            return null;
        }
    }
}

if (!function_exists('dameos_load_policies')) {
    /** @return array<int, array<string, mixed>> */
    function dameos_load_policies(bool $navOnly = false, ?PDO $pdo = null): array
    {
        try {
            $conn = $pdo ?? admin_db();
            $sql  = $navOnly
                ? 'SELECT * FROM policies WHERE is_published = 1 AND show_in_nav = 1 ORDER BY sort_order ASC, id ASC'
                : 'SELECT * FROM policies WHERE is_published = 1 ORDER BY sort_order ASC, id ASC';
            return $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            dameos_write_log('config', 'warning', 'policies_load_failed', 'Unable to read policies table.', ['error' => $e->getMessage()]);
            return [];
        }
    }
}

/* ------------------------------------------------------------
 * 4. Shared HTTPS & Output Escaping Helpers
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

if (!function_exists('dameos_session_cookie_domain')) {
    /**
     * Returns '.dameosai.com' on production dameosai.com & subdomains so SSO sessions
     * work seamlessly across auth, admin, dameosai, lms, hrms, pms, support, policies.
     * Returns '' on localhost / 127.0.0.1 / IP addresses.
     */
    function dameos_session_cookie_domain(): string
    {
        $configured = trim((string) (dameos_env('SESSION_COOKIE_DOMAIN', '') ?? ''));
        if ($configured !== '') {
            return $configured;
        }
        $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
        $host = preg_replace('/:\d+$/', '', $host) ?? '';
        if ($host === '' || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return '';
        }
        if ($host === 'dameosai.com' || str_ends_with($host, '.dameosai.com')) {
            return '.dameosai.com';
        }
        return '';
    }
}

if (!function_exists('dameos_start_session')) {
    /**
     * Unified cross-subdomain session bootstrapper for every DameosAI portal.
     */
    function dameos_start_session(): void
    {
        if (PHP_SAPI === 'cli' || session_status() !== PHP_SESSION_NONE) {
            return;
        }

        // Shared session save directory outside public_html on live hosting
        $baseDir = function_exists('dameos_base_path') ? dameos_base_path() : '';
        if ($baseDir !== '' && is_file($baseDir . DIRECTORY_SEPARATOR . '.env')) {
            $sessDir = $baseDir . DIRECTORY_SEPARATOR . 'sessions';
            if (!is_dir($sessDir)) {
                @mkdir($sessDir, 0700, true);
            }
            if (is_dir($sessDir) && is_writable($sessDir)) {
                @session_save_path($sessDir);
            }
        }

        $cookieName = trim((string) (dameos_env('SESSION_COOKIE_NAME', 'DAMEOSAISESSID') ?? 'DAMEOSAISESSID'));
        if ($cookieName === '') {
            $cookieName = 'DAMEOSAISESSID';
        }

        @ini_set('session.use_only_cookies', '1');
        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.cookie_httponly', '1');
        @session_name($cookieName);

        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => dameos_session_cookie_domain(),
            'secure'   => dameos_is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        @session_start();
    }
}

/* ------------------------------------------------------------
 * 5. Merged Portal Runtime Implementations
 * ------------------------------------------------------------ */
/* ------------------------------------------------------------
 * 7. Merged Portal Runtime & Helpers (Single config.php)
 * ------------------------------------------------------------ */
$activePortal = defined('DAMEOS_PORTAL') ? strtolower((string) DAMEOS_PORTAL) : '';

if ($activePortal === 'dameosai' || $activePortal === 'admin') {
    /* === BEGIN DAMEOSAI RUNTIME === */
/**
 * Dameosai - Database Configuration & Security Helpers
 */

// Ensure consistent Pakistan Standard Time for discount start/end windows and timestamps
date_default_timezone_set('Asia/Karachi');

// Security: Hide X-Powered-By and Server headers
@header_remove('X-Powered-By');
@header_remove('Server');

// 1. Load runtime environment first, then use .env only for missing values.
// Some PHP deployments expose variables through getenv()/$_SERVER but leave
// $_ENV empty when variables_order does not include "E".
$runtime_environment = getenv();
if (is_array($runtime_environment)) {
    foreach ($runtime_environment as $name => $value) {
        if (is_string($name) && !array_key_exists($name, $_ENV)) {
            $_ENV[$name] = (string)$value;
        }
    }
}
foreach ($_SERVER as $name => $value) {
    if (is_string($name) && str_starts_with($name, 'SMTP_') && !array_key_exists($name, $_ENV)) {
        $_ENV[$name] = (string)$value;
    }
}

$prod_env_path = '/home/sites/31a/f/ff536b85a5/.env';
$configured_env_path = trim((string)($_ENV['DAMEOSAI_ENV_PATH'] ?? ''));
$env_candidates = array_filter([
    $configured_env_path,
    $prod_env_path,
    dirname(__DIR__) . '/.env',
], static fn($path) => $path !== '');
$env_path = '';
foreach ($env_candidates as $candidate_path) {
    if (is_file($candidate_path) && is_readable($candidate_path)) {
        $env_path = $candidate_path;
        break;
    }
}
if (file_exists($env_path)) {
    $lines = file($env_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);
        if (strpos(trim($line), '#') === 0) continue;
        $parts = explode('=', $line, 2);
        if (count($parts) === 2) {
            $name = trim($parts[0]);
            $value = trim($parts[1]);
            // Remove quotes if present
            if (preg_match('/^"(.*)"$/', $value, $matches) || preg_match("/^'(.*)'$/", $value, $matches)) {
                $value = $matches[1];
            }
            // Process-level configuration takes precedence over .env values.
            if (!array_key_exists($name, $_ENV)) {
                $_ENV[$name] = $value;
                putenv("{$name}={$value}");
            }
        }
    }
}

// Keep runtime and activity logs outside the public project directory.
$central_log_dir = rtrim(trim((string)($_ENV['DAMEOSAI_LOG_DIR'] ?? '/home/sites/31a/f/ff536b85a5/logs')), '/\\');
if (!is_dir($central_log_dir)) {
    @mkdir($central_log_dir, 0750, true);
}
$request_path_for_log = strtolower((string)(parse_url($_SERVER['SCRIPT_NAME'] ?? '', PHP_URL_PATH) ?: ''));
$request_log_file = str_contains($request_path_for_log, '/auth/') ? 'auth.log'
    : (str_contains($request_path_for_log, '/admin/') ? 'admin.log' : 'system.log');
if (is_dir($central_log_dir) && is_writable($central_log_dir)) {
    ini_set('error_log', $central_log_dir . DIRECTORY_SEPARATOR . $request_log_file);
}

function ensure_learning_details_token_columns(PDO $pdo): void {
    // Schema managed via SQL files in md/database/ (no runtime DDL).
}

function ensure_users_platform_role_schema(PDO $pdo): void {
    // Schema managed via SQL files in md/database/ (no runtime DDL).
}

function generate_unique_order_no(PDO $pdo, string $prefix = 'orddev', int $length = 6): string {
    $chars = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $max = strlen($chars) - 1;
    do {
        $random = '';
        for ($i = 0; $i < $length; $i++) {
            $random .= $chars[random_int(0, $max)];
        }
        $order_no = $prefix . $random;
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE order_no = ?');
        $stmt->execute([$order_no]);
        $exists = (int)$stmt->fetchColumn() > 0;
    } while ($exists);
    return $order_no;
}

function send_order_placed_email(PDO $pdo, int $order_id, string $method_label = 'Payment Gateway'): void {
    try {
        $stmt = $pdo->prepare('SELECT o.*, u.name AS user_name, u.email AS user_email FROM orders o JOIN users u ON o.user_id = u.id WHERE o.id = ? LIMIT 1');
        $stmt->execute([$order_id]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order || empty($order['user_email'])) return;

        $order_no = (string)$order['order_no'];
        $tracking_url = app_absolute_url('track-order?ord=' . urlencode($order_no));
        $subject = "Order Placed - {$order_no} - Dameosai";
        $discount = (float)($order['discount'] ?? 0);
        $subtotal = (float)($order['subtotal'] ?? $order['grand_total']);
        $grand_total = (float)($order['grand_total'] ?? 0);
        $order_cur = strtoupper(trim((string)($order['currency_code'] ?? 'PKR')));
        $order_cc = strtoupper(trim((string)($order['country_code'] ?? 'PK')));
        $order_tax = (float)($order['tax_amount'] ?? 0);
        $order_tax_name = trim((string)($order['tax_name'] ?? 'Tax'));
        $order_tax_rate = (float)($order['tax_rate'] ?? 0);
        $message_body = '
        <div style="font-family: sans-serif; max-width: 600px; margin: 0 auto; border: 1px solid #e5e5ea; border-radius: 12px; padding: 25px; background-color: #ffffff;">
            <div style="text-align: center; margin-bottom: 20px;">
                <h2 style="color: #0066cc; margin: 0;">Dameosai</h2>
                <p style="color: #7a7a7a; font-size: 14px; margin: 5px 0 0 0;">Order Invoice</p>
            </div>
            <hr style="border: 0; border-top: 1px solid #eeeeee;">
            <div style="margin: 20px 0;">
                <p style="font-size: 16px; color: #1d1d1f;">Hello ' . h($order['user_name']) . ',</p>
                <p style="font-size: 14px; color: #333333; line-height: 1.6;">
                    Your order has been placed successfully using <strong>' . h($method_label) . '</strong>. Your invoice is attached. Once your payment is confirmed, we will send you a Paid Receipt email automatically.
                </p>
                <div style="margin: 25px 0; text-align: center;">
                    <a href="' . h($tracking_url) . '" style="background-color: #0066cc; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 8px; font-weight: bold; font-size: 14px; display: inline-block;">Check Order Status</a>
                </div>
            </div>
            <hr style="border: 0; border-top: 1px solid #eeeeee;">
            <div style="margin: 20px 0; font-size: 13px; color: #333333;">
                <h3 style="color: #1d1d1f; margin-bottom: 10px;">Order Summary</h3>
                <table style="width: 100%; border-collapse: collapse; text-align: left;">
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Order Number:</td><td style="padding: 6px 0; font-weight: bold;">' . h($order_no) . '</td></tr>
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Payment Method:</td><td style="padding: 6px 0;">' . h($method_label) . '</td></tr>
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Status:</td><td style="padding: 6px 0; font-weight: bold; color: #d97706;">Pending Payment</td></tr>
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Region / Currency:</td><td style="padding: 6px 0; font-weight: bold;">' . h($order_cc . ' / ' . $order_cur) . '</td></tr>
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Subtotal:</td><td style="padding: 6px 0;">' . h(format_order_amount($subtotal, $order_cur)) . '</td></tr>'
                    . ($discount > 0 ? '<tr><td style="padding: 6px 0; color: #7a7a7a;">Discount:</td><td style="padding: 6px 0; color: #e11d48;">-' . h(format_order_amount($discount, $order_cur)) . '</td></tr>' : '')
                    . ($order_tax > 0 ? '<tr><td style="padding: 6px 0; color: #7a7a7a;">' . h($order_tax_name) . ' (' . h(rtrim(rtrim(number_format($order_tax_rate, 2, '.', ''), '0'), '.')) . '%):</td><td style="padding: 6px 0;">' . h(format_order_amount($order_tax, $order_cur)) . '</td></tr>' : '') . '
                    <tr><td style="padding: 6px 0; color: #7a7a7a; font-weight: bold;">Grand Total:</td><td style="padding: 6px 0; font-weight: bold; color: #0066cc;">' . h(format_order_amount($grand_total, $order_cur)) . '</td></tr>
                </table>
            </div>
            <div style="text-align: center; margin-top: 30px; font-size: 12px; color: #7a7a7a;">
                <p>Thank you for choosing Dameosai!</p>
                <p style="font-size: 10px;">This is an automated email from an unmonitored mailbox. Please do not reply directly.</p>
            </div>
        </div>';

        $attachments = [];
        if (function_exists('generate_order_invoice_file')) {
            $invoice_file = generate_order_invoice_file($pdo, $order_id);
            if ($invoice_file && file_exists($invoice_file)) $attachments[] = $invoice_file;
        }
        $debug = '';
        $noreply = trim((string)($_ENV['SMTP_USER_NO_REPLY'] ?? ''));
        send_smtp_email($order['user_email'], $subject, $message_body, $noreply, 'Dameosai Outbox', $debug, $attachments);
        log_activity('email', 'Sent Order Placed Email', "Order Number: {$order_no}\nMethod: {$method_label}\nTo: {$order['user_email']}");
    } catch (Throwable $e) {
        log_activity('system', 'Order Placed Email Failed', ['order_id' => $order_id, 'method' => $method_label, 'error' => $e->getMessage()]);
    }
}

function send_order_paid_receipt_email(PDO $pdo, int $order_id, string $payment_ref = '', string $method_label = 'Payment Gateway'): void {
    try {
        $stmt = $pdo->prepare('SELECT o.*, u.name AS user_name, u.email AS user_email FROM orders o JOIN users u ON o.user_id = u.id WHERE o.id = ? LIMIT 1');
        $stmt->execute([$order_id]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order || empty($order['user_email'])) return;

        $order_no = (string)$order['order_no'];
        $tracking_url = app_absolute_url('track-order?ord=' . urlencode($order_no));
        $subject = "Payment Receipt (PAID) - {$order_no} - Dameosai";
        $discount = (float)($order['discount'] ?? 0);
        $subtotal = (float)($order['subtotal'] ?? $order['grand_total']);
        $grand_total = (float)($order['grand_total'] ?? 0);
        $ref_display = $payment_ref !== '' ? $payment_ref : (string)($order['payment_reference'] ?? '');

        $items_stmt = $pdo->prepare('SELECT oi.service_id, oi.price, oi.quantity, s.title, s.category, s.file_path FROM order_items oi JOIN services s ON oi.service_id = s.id WHERE oi.order_id = ?');
        $items_stmt->execute([$order_id]);
        $order_items = $items_stmt->fetchAll(PDO::FETCH_ASSOC);

        $site_url = rtrim(app_absolute_url(), '/') . '/';
        $delivery_html = '';
        foreach ($order_items as $item) {
            $allocated_key = null;
            $download_link = null;
            if (($item['category'] ?? '') !== 'web-templates') {
                // Re-use already assigned key for this order if present; otherwise atomically claim one.
                $existing_stmt = $pdo->prepare("SELECT id, product_key, download_url FROM product_keys WHERE order_id = ? AND service_id = ? LIMIT 1");
                $existing_stmt->execute([$order_id, (int)$item['service_id']]);
                $key_row = $existing_stmt->fetch(PDO::FETCH_ASSOC);
                if (!$key_row) {
                    $own_tx = !$pdo->inTransaction();
                    if ($own_tx) $pdo->beginTransaction();
                    try {
                        $key_stmt = $pdo->prepare("SELECT id, product_key, download_url FROM product_keys WHERE service_id = ? AND status = 'available' LIMIT 1 FOR UPDATE");
                        $key_stmt->execute([(int)$item['service_id']]);
                        $candidate = $key_stmt->fetch(PDO::FETCH_ASSOC);
                        if ($candidate) {
                            $claim = $pdo->prepare("UPDATE product_keys SET status = 'assigned', order_id = ?, assigned_at = NOW() WHERE id = ? AND status = 'available'");
                            $claim->execute([$order_id, (int)$candidate['id']]);
                            if ($claim->rowCount() > 0) {
                                $key_row = $candidate;
                            }
                        }
                        if ($own_tx) $pdo->commit();
                    } catch (Throwable $k_ex) {
                        if ($own_tx && $pdo->inTransaction()) $pdo->rollBack();
                        $key_row = false;
                    }
                }
                if ($key_row) {
                    $allocated_key = $key_row['product_key'];
                    if (!empty($key_row['download_url'])) $download_link = $key_row['download_url'];
                }
            }
            if (empty($download_link) && !empty($item['file_path'])) {
                $download_link = $site_url . ltrim((string)$item['file_path'], '/');
            }
            if (!empty($allocated_key) || !empty($download_link)) {
                $safe_download_link = null;
                if (!empty($download_link)) {
                    $dl_parts = parse_url((string)$download_link);
                    $dl_scheme = strtolower((string)($dl_parts['scheme'] ?? ''));
                    if (in_array($dl_scheme, ['http', 'https'], true) || str_starts_with((string)$download_link, '/')) {
                        $safe_download_link = (string)$download_link;
                    }
                }
                $delivery_html .= '<div style="margin: 10px 0; padding: 8px 0; border-bottom: 1px dashed #e5e5ea; font-size: 13px;">';
                $delivery_html .= '<strong>' . h($item['title']) . '</strong>';
                if ($safe_download_link !== null) $delivery_html .= ' — <a href="' . h($safe_download_link) . '" style="color: #0066cc; text-decoration: none; font-weight: bold;">Download</a>';
                if (!empty($allocated_key)) $delivery_html .= ' <span style="display:inline-block; margin-left:6px; padding:2px 6px; background:#f0fdf4; border:1px solid #bbf7d0; color:#15803d; border-radius:4px; font-family:monospace;">Key: ' . h($allocated_key) . '</span>';
                $delivery_html .= '</div>';
            }
        }

        $message_body = '
        <div style="font-family: sans-serif; max-width: 600px; margin: 0 auto; border: 1px solid #e5e5ea; border-radius: 12px; padding: 25px; background-color: #ffffff;">
            <div style="text-align: center; margin-bottom: 20px;">
                <h2 style="color: #0066cc; margin: 0;">Dameosai</h2>
                <p style="display:inline-block; margin:8px 0 0 0; padding:4px 12px; background:#ecfdf5; border:1px solid #a7f3d0; color:#047857; border-radius:999px; font-size:12px; font-weight:bold;">PAID RECEIPT</p>
            </div>
            <hr style="border: 0; border-top: 1px solid #eeeeee;">
            <div style="margin: 20px 0;">
                <p style="font-size: 16px; color: #1d1d1f;">Hello ' . h($order['user_name']) . ',</p>
                <p style="font-size: 14px; color: #333333; line-height: 1.6;">
                    Thank you! Your payment via <strong>' . h($method_label) . '</strong> has been confirmed and your order is now marked <strong>PAID</strong>. Your paid receipt is attached below.
                </p>
                <div style="margin: 25px 0; text-align: center;">
                    <a href="' . h($tracking_url) . '" style="background-color: #047857; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 8px; font-weight: bold; font-size: 14px; display: inline-block;">View Order &amp; Receipt</a>
                </div>
            </div>
            <hr style="border: 0; border-top: 1px solid #eeeeee;">
            <div style="margin: 20px 0; font-size: 13px; color: #333333;">
                <h3 style="color: #1d1d1f; margin-bottom: 10px;">Payment Receipt Summary</h3>
                <table style="width: 100%; border-collapse: collapse; text-align: left;">
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Order Number:</td><td style="padding: 6px 0; font-weight: bold;">' . h($order_no) . '</td></tr>
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Payment Method:</td><td style="padding: 6px 0;">' . h($method_label) . '</td></tr>'
                    . ($ref_display !== '' ? '<tr><td style="padding: 6px 0; color: #7a7a7a;">Payment Reference:</td><td style="padding: 6px 0; font-family: monospace;">' . h($ref_display) . '</td></tr>' : '') . '
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Payment Status:</td><td style="padding: 6px 0; font-weight: bold; color: #047857;">PAID</td></tr>
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Region / Currency:</td><td style="padding: 6px 0; font-weight: bold;">' . h(strtoupper(trim((string)($order['country_code'] ?? 'PK'))) . ' / ' . strtoupper(trim((string)($order['currency_code'] ?? 'PKR')))) . '</td></tr>
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Subtotal:</td><td style="padding: 6px 0;">' . h(format_order_amount($subtotal, $order['currency_code'] ?? 'PKR')) . '</td></tr>'
                    . ($discount > 0 ? '<tr><td style="padding: 6px 0; color: #7a7a7a;">Discount:</td><td style="padding: 6px 0; color: #e11d48;">-' . h(format_order_amount($discount, $order['currency_code'] ?? 'PKR')) . '</td></tr>' : '')
                    . ((float)($order['tax_amount'] ?? 0) > 0 ? '<tr><td style="padding: 6px 0; color: #7a7a7a;">' . h(trim((string)($order['tax_name'] ?? 'Tax'))) . ' (' . h(rtrim(rtrim(number_format((float)($order['tax_rate'] ?? 0), 2, '.', ''), '0'), '.')) . '%):</td><td style="padding: 6px 0;">' . h(format_order_amount((float)$order['tax_amount'], $order['currency_code'] ?? 'PKR')) . '</td></tr>' : '') . '
                    <tr><td style="padding: 6px 0; color: #7a7a7a; font-weight: bold;">Amount Paid:</td><td style="padding: 6px 0; font-weight: bold; color: #047857;">' . h(format_order_amount($grand_total, $order['currency_code'] ?? 'PKR')) . '</td></tr>
                </table>
            </div>'
            . ($delivery_html !== '' ? '<hr style="border: 0; border-top: 1px solid #eeeeee;"><div style="margin: 20px 0;"><h3 style="color: #1d1d1f; font-size: 14px; margin-bottom: 8px;">Your Downloads &amp; License Keys</h3>' . $delivery_html . '</div>' : '') . '
            <div style="text-align: center; margin-top: 30px; font-size: 12px; color: #7a7a7a;">
                <p>Thank you for choosing Dameosai!</p>
                <p style="font-size: 10px;">This is an automated receipt from an unmonitored mailbox. Please do not reply directly.</p>
            </div>
        </div>';

        $attachments = [];
        if (function_exists('generate_order_invoice_file')) {
            $invoice_file = generate_order_invoice_file($pdo, $order_id);
            if ($invoice_file && file_exists($invoice_file)) $attachments[] = $invoice_file;
        }
        $debug = '';
        $noreply = trim((string)($_ENV['SMTP_USER_NO_REPLY'] ?? ''));
        send_smtp_email($order['user_email'], $subject, $message_body, $noreply, 'Dameosai Outbox', $debug, $attachments);
        log_activity('email', 'Sent Paid Receipt Email', "Order Number: {$order_no}\nMethod: {$method_label}\nRef: {$ref_display}\nTo: {$order['user_email']}");
    } catch (Throwable $e) {
        log_activity('system', 'Paid Receipt Email Failed', ['order_id' => $order_id, 'method' => $method_label, 'error' => $e->getMessage()]);
    }
}

function app_absolute_url(string $path = ''): string {
    $base = rtrim((string)app_base_url(), '/');
    if (preg_match('#^https?://#i', $base)) {
        return $path !== '' ? $base . '/' . ltrim($path, '/') : $base;
    }
    $site = trim((string)($_ENV['SITE_URL'] ?? ''));
    if ($site !== '' && preg_match('#^https?://#i', $site)) {
        $origin = rtrim($site, '/');
    } else {
        $scheme = (function_exists('is_https_connection') && is_https_connection()) ? 'https://' : 'http://';
        $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        $origin = $host !== '' ? ($scheme . $host) : '';
        if ($origin !== '' && $base !== '' && $base !== '/') {
            $origin .= '/' . ltrim($base, '/');
        }
    }
    return $path !== '' ? rtrim($origin, '/') . '/' . ltrim($path, '/') : rtrim($origin, '/');
}

function rapid_gateway_normalize_base_url(string $url): string {
    $url = trim($url);
    $default = 'https://secure.rapid-gateway.com';
    if ($url === '') {
        return $default;
    }
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return $default;
    }
    $scheme = strtolower((string)$parts['scheme']);
    $host = strtolower((string)$parts['host']);
    $allowed_hosts = ['secure.rapid-gateway.com', 'rapid-gateway.com', 'api.rapid-gateway.com'];
    if ($scheme !== 'https' || !in_array($host, $allowed_hosts, true)) {
        return $default;
    }
    $origin = 'https://' . $host;
    if (!empty($parts['port']) && (int)$parts['port'] !== 443) {
        $origin .= ':' . (int)$parts['port'];
    }
    return $origin;
}

function rapid_gateway_config(PDO $pdo): array {
    $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'rapid_gateway_config' LIMIT 1");
    $stmt->execute();
    $value = json_decode((string)$stmt->fetchColumn(), true);
    $config = is_array($value) ? $value : [];
    $env = [
        'enabled' => filter_var($_ENV['RAPID_GATEWAY_ENABLED'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'environment' => strtoupper(trim((string)($_ENV['RAPID_GATEWAY_ENVIRONMENT'] ?? 'TEST'))),
        'base_url' => trim((string)($_ENV['RAPID_GATEWAY_BASE_URL'] ?? 'https://secure.rapid-gateway.com')),
        'merchant_id' => trim((string)($_ENV['RAPID_GATEWAY_MERCHANT_ID'] ?? '')),
        'client_id' => trim((string)($_ENV['RAPID_GATEWAY_CLIENT_ID'] ?? '')),
        'client_secret' => trim((string)($_ENV['RAPID_GATEWAY_CLIENT_SECRET'] ?? '')),
        'publishable_key' => trim((string)($_ENV['RAPID_GATEWAY_PUBLISHABLE_KEY'] ?? '')),
        'webhook_secret' => trim((string)($_ENV['RAPID_GATEWAY_WEBHOOK_SECRET'] ?? '')),
        'previous_webhook_secret' => trim((string)($_ENV['RAPID_GATEWAY_PREVIOUS_WEBHOOK_SECRET'] ?? '')),
    ];
    foreach ($env as $key => $fallback) {
        if ($key === 'enabled') {
            if (!array_key_exists('enabled', $config)) $config['enabled'] = $fallback;
            continue;
        }
        if ($fallback !== '' && (!isset($config[$key]) || trim((string)$config[$key]) === '')) {
            $config[$key] = $fallback;
        }
    }
    $config['base_url'] = rapid_gateway_normalize_base_url((string)($config['base_url'] ?? 'https://secure.rapid-gateway.com'));
    $config['environment'] = in_array(strtoupper((string)($config['environment'] ?? 'TEST')), ['LIVE', 'TEST'], true)
        ? strtoupper((string)$config['environment'])
        : 'TEST';
    return $config;
}

function ensure_rapid_gateway_order_columns(PDO $pdo): void {
    // Schema managed via SQL files in md/database/ (no runtime DDL).
}

function client_ip_address(): string {
    $ip = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function check_rate_limit(PDO $pdo, string $bucket, string $identifier, int $max_attempts, int $window_seconds): array {
    $now = time();
    $key = hash('sha256', $bucket . '|' . $identifier);
    $expires = $now + max(1, $window_seconds);

    if (random_int(1, 200) === 1) {
        $pdo->prepare("DELETE FROM rate_limits WHERE expires_at <= ?")->execute([$now]);
    }
    $pdo->prepare("DELETE FROM rate_limits WHERE bucket_key = ? AND expires_at <= ?")->execute([$key, $now]);

    $stmt = $pdo->prepare("INSERT INTO rate_limits (bucket_key, hits, window_started_at, expires_at)
        VALUES (?, 1, ?, ?)
        ON DUPLICATE KEY UPDATE
            hits = IF(expires_at <= ?, 1, hits + 1),
            window_started_at = IF(expires_at <= ?, ?, window_started_at),
            expires_at = IF(expires_at <= ?, ?, expires_at)");
    $stmt->execute([$key, $now, $expires, $now, $now, $now, $now, $expires]);

    $read = $pdo->prepare("SELECT hits, expires_at FROM rate_limits WHERE bucket_key = ? LIMIT 1");
    $read->execute([$key]);
    $row = $read->fetch(PDO::FETCH_ASSOC);
    $hits = (int)($row['hits'] ?? 1);
    $retry_after = max(1, (int)($row['expires_at'] ?? $expires) - $now);

    return ['allowed' => $hits <= $max_attempts, 'hits' => $hits, 'retry_after' => $retry_after];
}

function respond_rate_limited(int $retry_after = 60, bool $json = false, string $message = 'Too many requests. Please try again later.'): void {
    http_response_code(429);
    header('Retry-After: ' . max(1, $retry_after));
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'failed', 'success' => false, 'message' => $message, 'retry_after' => max(1, $retry_after)]);
        exit;
    }
    $error_file = dirname(__DIR__) . '/system/errors/429.php';
    if (is_file($error_file)) {
        require $error_file;
        exit;
    }
    echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    exit;
}

function rapid_gateway_normalize_mobile(string $mobile): string {
    $digits = preg_replace('/\D+/', '', $mobile) ?? '';
    if (str_starts_with($digits, '92') && strlen($digits) === 12) {
        $digits = '0' . substr($digits, 2);
    }
    return $digits;
}

function rapid_gateway_get_access_token(array $config): array {
    $url = rtrim((string)($config['base_url'] ?? 'https://secure.rapid-gateway.com'), '/') . '/oauth2/token';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERPWD => ($config['client_id'] ?? '') . ':' . ($config['client_secret'] ?? ''),
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
        CURLOPT_POSTFIELDS => http_build_query(['grant_type' => 'client_credentials']),
    ]);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_err = curl_error($ch);
    curl_close($ch);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    $token = is_array($data) ? (string)($data['access_token'] ?? '') : '';
    return ['status' => $status, 'token' => $token, 'error' => $curl_err, 'data' => is_array($data) ? $data : []];
}

function rapid_gateway_request(string $method, string $path, array $config, ?string $token = null, array $body = [], array $extra_headers = []): array {
    $url = rtrim((string)($config['base_url'] ?? 'https://secure.rapid-gateway.com'), '/') . $path;
    $ch = curl_init($url);
    $headers = array_merge(['Accept: application/json', 'Content-Type: application/json'], $extra_headers);
    if ($token) $headers[] = 'Authorization: Bearer ' . $token;
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => $body ? json_encode($body) : null,
    ]);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_err = curl_error($ch);
    curl_close($ch);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    return ['status' => $status, 'data' => is_array($data) ? $data : [], 'raw' => (string)$raw, 'error' => $curl_err];
}

function alfa_gateway_config(PDO $pdo): array {
    $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'alfa_gateway_config' LIMIT 1");
    $stmt->execute();
    $value = json_decode((string)$stmt->fetchColumn(), true);
    $config = is_array($value) ? $value : [];
    $env = [
        'enabled' => filter_var($_ENV['ALFA_GATEWAY_ENABLED'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'environment' => strtoupper(trim((string)($_ENV['ALFA_GATEWAY_ENVIRONMENT'] ?? 'TEST'))),
        'merchant_id' => trim((string)($_ENV['ALFA_GATEWAY_MERCHANT_ID'] ?? '')),
        'store_id' => trim((string)($_ENV['ALFA_GATEWAY_STORE_ID'] ?? '')),
        'channel_id' => trim((string)($_ENV['ALFA_GATEWAY_CHANNEL_ID'] ?? '1001')),
        'transaction_type_id' => trim((string)($_ENV['ALFA_GATEWAY_TRANSACTION_TYPE_ID'] ?? '3')),
        'merchant_username' => trim((string)($_ENV['ALFA_GATEWAY_MERCHANT_USERNAME'] ?? '')),
        'merchant_password' => trim((string)($_ENV['ALFA_GATEWAY_MERCHANT_PASSWORD'] ?? '')),
        'merchant_hash' => trim((string)($_ENV['ALFA_GATEWAY_MERCHANT_HASH'] ?? '')),
        'key1' => trim((string)($_ENV['ALFA_GATEWAY_KEY1'] ?? '')),
        'key2' => trim((string)($_ENV['ALFA_GATEWAY_KEY2'] ?? '')),
        'return_url' => trim((string)($_ENV['ALFA_GATEWAY_RETURN_URL'] ?? '')),
        'listener_url' => trim((string)($_ENV['ALFA_GATEWAY_LISTENER_URL'] ?? '')),
    ];
    foreach ($env as $key => $fallback) {
        if ($key === 'enabled') {
            if (!array_key_exists('enabled', $config)) $config['enabled'] = $fallback;
            continue;
        }
        if ($fallback !== '' && (!isset($config[$key]) || trim((string)$config[$key]) === '')) {
            $config[$key] = $fallback;
        }
    }
    $config['environment'] = in_array(strtoupper((string)($config['environment'] ?? 'TEST')), ['LIVE', 'TEST'], true)
        ? strtoupper((string)$config['environment'])
        : 'TEST';
    $config['channel_id'] = trim((string)($config['channel_id'] ?? '1001')) ?: '1001';
    $config['transaction_type_id'] = trim((string)($config['transaction_type_id'] ?? '3')) ?: '3';
    return $config;
}

function alfa_gateway_endpoints(string $environment): array {
    $is_live = strtoupper($environment) === 'LIVE';
    $base = $is_live ? 'https://payments.bankalfalah.com' : 'https://sandbox.bankalfalah.com';
    return [
        'base' => $base,
        'handshake' => $base . '/HS/HS/HS',
        'sso' => $base . '/SSO/SSO/SSO',
        'ipn_status' => $base . '/HS/api/IPN/OrderStatus',
    ];
}

function alfa_gateway_encrypt(string $data_string, string $key1, string $key2): string {
    $cipher = openssl_encrypt(
        $data_string,
        'aes-128-cbc',
        substr($key1, 0, 16),
        OPENSSL_RAW_DATA,
        substr($key2, 0, 16)
    );
    return $cipher !== false ? base64_encode($cipher) : '';
}

// WhatsApp Cloud API sender for account verification codes.
function send_whatsapp_verification_code(string $phone, string $code, string $purpose = 'password_recovery'): bool {
    $version = trim((string)($_ENV['WHATSAPP_API_VERSION'] ?? ''));
    $token = trim((string)($_ENV['WHATSAPP_ACCESS_TOKEN'] ?? ''));
    $phone_id = trim((string)($_ENV['WHATSAPP_PHONE_NUMBER_ID'] ?? ''));
    $usecase_text = [
        'learning' => 'your learning application',
        'mfa_setup' => 'two-step verification setup',
        'mfa_login' => 'your sign-in',
    ][$purpose] ?? null;
    if ($purpose !== 'password_recovery' && $usecase_text === null) return false;
    $template = $usecase_text === null
        ? trim((string)($_ENV['WHATSAPP_TEMPLATE_NAME'] ?? ''))
        : trim((string)($_ENV['WHATSAPP_USECASE_TEMPLATE_NAME'] ?? ''));
    $language = trim((string)($_ENV['WHATSAPP_TEMPLATE_LANGUAGE'] ?? 'en_US'));
    $support_contact = trim((string)($_ENV['WHATSAPP_SUPPORT_CONTACT'] ?? ''));
    $expiry_minutes = max(1, min(60, (int)($_ENV['WHATSAPP_OTP_EXPIRY_MINUTES'] ?? 10)));
    $recipient = preg_replace('/\D+/', '', $phone);
    if (!function_exists('curl_init') || $version === '' || $token === '' || $phone_id === '' || $template === '' || !preg_match('/^[0-9+(). -]{8,30}$/', $support_contact) || strlen($recipient) < 8 || strlen($recipient) > 15) {
        error_log('WhatsApp Cloud API delivery unavailable: cURL, API settings, support contact, template, or recipient is invalid.');
        return false;
    }
    $body_parameters = [['type' => 'text', 'text' => $code]];
    if ($usecase_text !== null) $body_parameters[] = ['type' => 'text', 'text' => $usecase_text];
    $body_parameters[] = ['type' => 'text', 'text' => $support_contact];
    if ($usecase_text === null) $body_parameters[] = ['type' => 'text', 'text' => (string)$expiry_minutes];
    $template_components = [['type' => 'body', 'parameters' => $body_parameters]];
    // Both the recovery and use-case authentication templates include a URL OTP button at index 0.
    // Body-only templates can disable it via WHATSAPP_TEMPLATE_OTP_BUTTON=false (or WHATSAPP_USECASE_TEMPLATE_OTP_BUTTON=false).
    $include_otp_button = $usecase_text === null
        ? filter_var($_ENV['WHATSAPP_TEMPLATE_OTP_BUTTON'] ?? true, FILTER_VALIDATE_BOOLEAN)
        : filter_var($_ENV['WHATSAPP_USECASE_TEMPLATE_OTP_BUTTON'] ?? ($_ENV['WHATSAPP_TEMPLATE_OTP_BUTTON'] ?? true), FILTER_VALIDATE_BOOLEAN);
    if ($include_otp_button) {
        $template_components[] = [
            'type' => 'button', 'sub_type' => 'url', 'index' => '0',
            'parameters' => [['type' => 'text', 'text' => $code]],
        ];
    }
    $payload = json_encode([
        'messaging_product' => 'whatsapp', 'to' => $recipient, 'type' => 'template',
        'template' => ['name' => $template, 'language' => ['code' => $language], 'components' => $template_components],
    ], JSON_UNESCAPED_SLASHES);
    if ($payload === false) return false;
    $curl = curl_init('https://graph.facebook.com/' . rawurlencode($version) . '/' . rawurlencode($phone_id) . '/messages');
    curl_setopt_array($curl, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 12,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
    ]);
    $response = curl_exec($curl);
    $transport_error = curl_error($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    if (!is_string($response) || $status < 200 || $status >= 300) {
        $meta = is_string($response) ? json_decode($response, true) : null;
        $meta_error = is_array($meta) ? ($meta['error'] ?? []) : [];
        error_log('WhatsApp Cloud API delivery failed: HTTP ' . $status
            . ', Meta code ' . (int)($meta_error['code'] ?? 0)
            . ', type ' . preg_replace('/[^A-Za-z0-9_]/', '', (string)($meta_error['type'] ?? 'unknown'))
            . ($transport_error !== '' ? ', transport ' . preg_replace('/[^A-Za-z0-9 _.-]/', '', $transport_error) : ''));
        if (function_exists('log_activity')) {
            $meta_details = (string)($meta_error['error_data']['details'] ?? '');
            $meta_details = preg_replace('/\b[0-9]{6,15}\b/', '[REDACTED]', $meta_details);
            log_activity('auth', 'WhatsApp Verification Delivery Failed', [
                'HTTP Status' => $status,
                'Meta Error Code' => (int)($meta_error['code'] ?? 0),
                'Meta Error Type' => (string)($meta_error['type'] ?? 'unknown'),
                'Meta Error Details' => substr($meta_details, 0, 300),
            ]);
        }
        return false;
    }
    return true;
}

// Centralized DB connection via components/db/db.php (no raw DB creds here)
$jwt_secret = !empty($_ENV['JWT_SECRET']) ? $_ENV['JWT_SECRET'] : hash_hmac('sha256', __FILE__, php_uname());
$jwt_exp = (int)($_ENV['JWT_EXPIRATION'] ?? 86400);
try {
    if ($activePortal === 'admin' && class_exists('DameosRoutingPDO')) {
        $pdo = new DameosRoutingPDO('admin');
    } else {
        $pdo = get_db_connection('dai');
    }
    // Schema managed via SQL files in md/database/ (no runtime ALTER TABLE).
} catch (Throwable $e) {
    dameos_write_log('config', 'error', 'dai_db_connect_failed', 'Database connection failed during DameosAI bootstrap.', ['error' => $e->getMessage()]);
    if (defined('DAMEOS_APP_ROOT') && is_file(DAMEOS_APP_ROOT . '/system/errors/503.php')) { require DAMEOS_APP_ROOT . '/system/errors/503.php'; } else { http_response_code(503); echo 'Service Temporarily Unavailable'; }
    exit;
}

// 3. Cloudflare-Aware HTTPS & Client IP Helpers + Secure Session Setup
function is_https_connection(): bool {
    return (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        || (isset($_SERVER['HTTP_CF_VISITOR']) && strpos($_SERVER['HTTP_CF_VISITOR'], '"https"') !== false);
}

// Return the app's mount path so links work in root installs and local subfolders.
function app_base_url(): string {
    $project_root = realpath(dirname(__DIR__));
    $document_root = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    if ($project_root && $document_root) {
        $project_path = str_replace('\\', '/', $project_root);
        $document_path = rtrim(str_replace('\\', '/', $document_root), '/');
        $path_is_inside_document_root = stripos($project_path, $document_path) === 0
            && (strlen($project_path) === strlen($document_path)
                || substr($project_path, strlen($document_path), 1) === '/');
        if ($path_is_inside_document_root) {
            $relative_path = trim(substr($project_path, strlen($document_path)), '/');
            if ($relative_path === '' || $relative_path === false) {
                return '/';
            }
            return '/' . $relative_path . '/';
        }
    }
    return '/';
}

function country_code_to_name(string $code): string {
    $code = strtoupper(trim($code));
    if (!preg_match('/^[A-Z]{2}$/', $code) || $code === 'XX' || $code === 'T1') {
        return '';
    }
    if (class_exists('Locale')) {
        $name = \Locale::getDisplayRegion('-' . $code, 'en');
        if (is_string($name) && $name !== '' && strtoupper($name) !== $code) {
            return $name;
        }
    }
    static $common = [
        'PK' => 'Pakistan', 'IN' => 'India', 'BD' => 'Bangladesh', 'AE' => 'United Arab Emirates',
        'SA' => 'Saudi Arabia', 'GB' => 'United Kingdom', 'US' => 'United States', 'CA' => 'Canada',
        'AU' => 'Australia', 'DE' => 'Germany', 'FR' => 'France', 'IT' => 'Italy', 'ES' => 'Spain',
        'NL' => 'Netherlands', 'SE' => 'Sweden', 'NO' => 'Norway', 'DK' => 'Denmark', 'FI' => 'Finland',
        'TR' => 'Turkey', 'MY' => 'Malaysia', 'SG' => 'Singapore', 'ID' => 'Indonesia', 'PH' => 'Philippines',
        'CN' => 'China', 'JP' => 'Japan', 'KR' => 'South Korea', 'BR' => 'Brazil', 'MX' => 'Mexico',
        'ZA' => 'South Africa', 'NG' => 'Nigeria', 'EG' => 'Egypt', 'QA' => 'Qatar', 'KW' => 'Kuwait',
        'OM' => 'Oman', 'BH' => 'Bahrain', 'AF' => 'Afghanistan', 'LK' => 'Sri Lanka', 'NP' => 'Nepal',
        'RU' => 'Russia', 'UA' => 'Ukraine', 'PL' => 'Poland', 'CH' => 'Switzerland', 'AT' => 'Austria',
    ];
    return $common[$code] ?? $code;
}

function resolve_ip_geo(string $ip): array {
    $ip = trim($ip);
    $is_local = ($ip === '' || $ip === '127.0.0.1' || $ip === '::1'
        || preg_match('/^(127\.|192\.168\.|10\.|172\.(1[6-9]|2[0-9]|3[0-1])\.)/', $ip) === 1);

    $country_code = strtoupper(trim((string)(
        $_SERVER['HTTP_CF_IPCOUNTRY']
        ?? $_SERVER['GEOIP_COUNTRY_CODE']
        ?? $_SERVER['HTTP_X_COUNTRY_CODE']
        ?? ''
    )));
    if ($country_code === 'XX' || $country_code === 'T1' || !preg_match('/^[A-Z]{2}$/', $country_code)) {
        $country_code = '';
    }
    $city = trim((string)($_SERVER['HTTP_CF_IPCITY'] ?? ''));
    $region = trim((string)($_SERVER['HTTP_CF_REGION'] ?? ''));
    $timezone = trim((string)($_SERVER['HTTP_CF_TIMEZONE'] ?? ''));

    // Cache lookup in session so repeated checks stay fast.
    if (!$is_local && isset($_SESSION['geo_cache'][$ip]) && is_array($_SESSION['geo_cache'][$ip])) {
        $cached = $_SESSION['geo_cache'][$ip];
        if (!empty($cached['country_code']) && (!empty($cached['city']) || !empty($cached['timezone']))) {
            return $cached;
        }
    }

    // Perform fast TLS-verified lookup when edge headers do not supply full country/city/timezone.
    if (!$is_local && ($country_code === '' || $city === '' || $timezone === '') && function_exists('curl_init')) {
        $ch = curl_init('https://ipapi.co/' . rawurlencode($ip) . '/json/');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 3,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: DameosaiGeoIP/1.0'],
        ]);
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($status === 200 && is_string($raw) && $raw !== '') {
            $data = json_decode($raw, true);
            if (is_array($data) && empty($data['error'])) {
                if ($country_code === '' && !empty($data['country_code'])) {
                    $cc = strtoupper(trim((string)$data['country_code']));
                    if (preg_match('/^[A-Z]{2}$/', $cc)) {
                        $country_code = $cc;
                    }
                }
                if ($city === '' && !empty($data['city'])) {
                    $city = trim((string)$data['city']);
                }
                if ($region === '' && !empty($data['region'])) {
                    $region = trim((string)$data['region']);
                }
                if ($timezone === '' && !empty($data['timezone'])) {
                    $tz_candidate = trim((string)$data['timezone']);
                    if (in_array($tz_candidate, timezone_identifiers_list(), true)) {
                        $timezone = $tz_candidate;
                    }
                }
            }
        }
    }

    $country_name = country_code_to_name($country_code);
    if ($is_local) {
        $label = 'Localhost';
    } else {
        $parts = array_filter([$city, $country_name !== '' ? $country_name : ($country_code !== '' ? $country_code : '')], 'strlen');
        $label = !empty($parts) ? implode(', ', $parts) : 'Location unavailable';
    }

    $result = [
        'ip' => $ip,
        'country_code' => $country_code,
        'country' => $country_name,
        'city' => $city,
        'region' => $region,
        'timezone' => $timezone,
        'label' => $label,
    ];
    if (!$is_local && $country_code !== '' && isset($_SESSION)) {
        $_SESSION['geo_cache'][$ip] = $result;
    }
    return $result;
}

function get_client_ip(): string {
    $candidates = [];
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $candidates[] = trim($_SERVER['HTTP_CF_CONNECTING_IP']);
    }
    if (!empty($_SERVER['REMOTE_ADDR'])) {
        $candidates[] = trim($_SERVER['REMOTE_ADDR']);
    }
    foreach ($candidates as $ip) {
        if ($ip === '::1') {
            return '127.0.0.1';
        }
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    return '127.0.0.1';
}

$is_secure_conn = is_https_connection();

if (session_status() === PHP_SESSION_NONE) {
    dameos_start_session();
}

// Auth pages contain session-bound CSRF and MFA fields; never cache those responses.
$request_script = str_replace('\\', '/', strtolower((string)($_SERVER['SCRIPT_NAME'] ?? '')));
if (preg_match('#(?:^|/)auth/[^/]+(?:\.php)?$#', $request_script)) {
    header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('CDN-Cache-Control: no-store');
    header('Cloudflare-CDN-Cache-Control: no-store');
}

// 4. Session Hijacking Protection (Regenerate session ID occasionally)
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
    if (!isset($_SESSION['created'])) {
        $_SESSION['created'] = time();
    } else if (time() - $_SESSION['created'] > 1800) { // Every 30 minutes
        @session_regenerate_id(true);
        $_SESSION['created'] = time();
    }
}

// 5. XSS Prevention Sanitization Helper
if (!function_exists('h')) {
    function h(?string $string): string {
        return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
    }
}

// 6. CSRF Protection Helpers
function generate_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Security & Upload Helpers
function safe_http_url(string $url): ?string {
    $url = trim($url);
    if ($url === '') {
        return null;
    }
    $clean = preg_replace('/[\x00-\x20\x7f]+/', '', $url) ?? '';
    if (str_starts_with($clean, '/') && !str_starts_with($clean, '//') && !str_starts_with($clean, '/\\')) {
        return $url;
    }
    $parts = parse_url($clean);
    if (!is_array($parts)) {
        return null;
    }
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
        return null;
    }
    return $url;
}

function private_uploads_root(): string {
    return dameos_uploads_root();
}

function upload_subdir(string $subdir): string {
    $subdir = trim($subdir, '/\\');
    $dir = private_uploads_root() . ($subdir !== '' ? DIRECTORY_SEPARATOR . $subdir : '');
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return rtrim($dir, '/\\') . DIRECTORY_SEPARATOR;
}

function delete_private_upload(string $rel_path, string $allowed_subdir = ''): bool {
    if ($rel_path === '') {
        return false;
    }
    $resolved = resolve_upload_path($rel_path, $allowed_subdir);
    if ($resolved === null) {
        return false;
    }
    return @unlink($resolved);
}

function resolve_upload_path(string $rel_path, string $allowed_subdir = ''): ?string {
    $rel_path = trim(str_replace('\\', '/', $rel_path));
    if ($rel_path === '' || str_contains($rel_path, "\0") || str_contains($rel_path, '..')) {
        return null;
    }
    $sub_rel = preg_replace('#^/?uploads/#i', '', ltrim($rel_path, '/')) ?? '';
    $roots = array_values(array_unique(array_filter([
        dameos_uploads_root(),
        dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads',
        defined('DAMEOS_APP_ROOT') ? rtrim((string) DAMEOS_APP_ROOT, '/\\') . DIRECTORY_SEPARATOR . 'uploads' : '',
    ])));
    foreach ($roots as $root) {
        $base_dir = $root;
        if ($allowed_subdir !== '') {
            $base_dir .= DIRECTORY_SEPARATOR . trim($allowed_subdir, '/\\');
        }
        $base_real = realpath($base_dir);
        if ($base_real === false) {
            continue;
        }
        $candidate = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $sub_rel);
        $candidate_real = realpath($candidate);
        if ($candidate_real === false || !is_file($candidate_real)) {
            continue;
        }
        $prefix = rtrim($base_real, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (str_starts_with($candidate_real, $prefix)) {
            return $candidate_real;
        }
    }
    return null;
}

function ensure_upload_protection(): void {
    $uploads_root = private_uploads_root();
    if (!is_dir($uploads_root)) {
        @mkdir($uploads_root, 0750, true);
    }
    $root_ht = $uploads_root . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($root_ht)) {
        $rules = "Require all denied\nOptions -Indexes\n";
        @file_put_contents($root_ht, $rules, LOCK_EX);
    }
    $subdirs = [
        'avatars', 'blog', 'companies', 'internship', 'invoices',
        'learning', 'logo', 'projects', 'resumes', 'screenshots',
        'service', 'support', 'team',
    ];
    foreach ($subdirs as $sub) {
        $sub_dir = $uploads_root . DIRECTORY_SEPARATOR . $sub;
        if (!is_dir($sub_dir)) {
            @mkdir($sub_dir, 0750, true);
        }
    }
}
ensure_upload_protection();

function hash_password_secure(string $plain): string {
    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    return password_hash($plain, $algo);
}

function review_token_secret(): string {
    $secret = trim((string)($_ENV['REVIEW_TOKEN_SECRET'] ?? ''));
    if ($secret !== '') {
        return $secret;
    }
    $jwt = trim((string)($_ENV['JWT_SECRET'] ?? ''));
    if ($jwt !== '') {
        return hash('sha256', 'review-token|' . $jwt);
    }
    throw new RuntimeException('REVIEW_TOKEN_SECRET or JWT_SECRET must be configured.');
}

function generate_review_token(string $email): string {
    return hash_hmac('sha256', strtolower(trim($email)), review_token_secret());
}

function verify_review_token(string $email, string $token): bool {
    if ($email === '' || $token === '') {
        return false;
    }
    $expected = generate_review_token($email);
    return hash_equals($expected, strtolower(trim($token)));
}

function verify_csrf_token($token) {
    if (!isset($_SESSION['csrf_token']) || !is_string($token) || $token === '') {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Shared HTML allowlist sanitizer for blog content (DOMDocument parser).
 * Safe for both admin/blog-editor.php and public pages/blog-detail.php.
 */
function sanitize_blog_content(string $html): string {
    if (trim($html) === '') {
        return '';
    }
    $allowed_tags = [
        'p', 'br', 'h2', 'h3', 'h4', 'ul', 'ol', 'li',
        'strong', 'b', 'em', 'i', 'u', 'blockquote', 'pre', 'code', 'a', 'img', 'hr',
    ];
    $allowed_attrs = [
        'a' => ['href', 'title', 'target', 'rel'],
        'img' => ['src', 'alt', 'title', 'width', 'height'],
    ];

    $dom = new DOMDocument('1.0', 'UTF-8');
    $prev = libxml_use_internal_errors(true);
    $wrapped = '<!DOCTYPE html><html><body><div id="__sanitize_root">' . $html . '</div></body></html>';
    $dom->loadHTML('<?xml encoding="utf-8" ?>' . $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);

    $root = $dom->getElementById('__sanitize_root');
    if (!$root) {
        return h(strip_tags($html));
    }

    $walk = static function (DOMNode $node) use (&$walk, $allowed_tags, $allowed_attrs): void {
        if (!$node->hasChildNodes()) {
            return;
        }
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }
        foreach ($children as $child) {
            if ($child->nodeType === XML_COMMENT_NODE) {
                $node->removeChild($child);
                continue;
            }
            if ($child->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }
            $tag = strtolower($child->nodeName);
            if (!in_array($tag, $allowed_tags, true)) {
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math'], true)) {
                    $node->removeChild($child);
                    continue;
                }
                $walk($child);
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }
            $tag_allowed = $allowed_attrs[$tag] ?? [];
            if ($child->hasAttributes()) {
                $remove_attrs = [];
                foreach ($child->attributes as $attr) {
                    $attr_name = strtolower($attr->nodeName);
                    if (!in_array($attr_name, $tag_allowed, true)) {
                        $remove_attrs[] = $attr->nodeName;
                        continue;
                    }
                    if ($attr_name === 'href' || $attr_name === 'src') {
                        $decoded = html_entity_decode((string)$attr->nodeValue, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        $trimmed = trim(preg_replace('/[\x00-\x20\x7f]+/', '', $decoded) ?? '');
                        $is_relative = str_starts_with($trimmed, '/') && !str_starts_with($trimmed, '//');
                        $is_hash = str_starts_with($trimmed, '#');
                        $parts = parse_url($trimmed);
                        $scheme = is_array($parts) ? strtolower((string)($parts['scheme'] ?? '')) : '';
                        if (!$is_relative && !$is_hash && !in_array($scheme, ['http', 'https'], true)) {
                            $remove_attrs[] = $attr->nodeName;
                        }
                    }
                    if ($tag === 'a' && $attr_name === 'target' && strtolower(trim((string)$attr->nodeValue)) !== '_blank') {
                        $remove_attrs[] = $attr->nodeName;
                    }
                }
                foreach ($remove_attrs as $ra) {
                    $child->removeAttribute($ra);
                }
            }
            if ($tag === 'a' && $child->hasAttribute('target')) {
                $child->setAttribute('rel', 'noopener noreferrer');
            }
            $walk($child);
        }
    };

    $walk($root);
    $out = '';
    foreach ($root->childNodes as $child) {
        $out .= $dom->saveHTML($child);
    }
    return $out;
}

function generate_mfa_csrf_token(): string {
    if (empty($_SESSION['mfa_csrf_token'])) {
        $_SESSION['mfa_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['mfa_csrf_token'];
}

function verify_mfa_csrf_token($token): bool {
    if (!isset($_SESSION['mfa_csrf_token']) || !is_string($token) || $token === '') {
        return false;
    }
    return hash_equals((string)$_SESSION['mfa_csrf_token'], $token);
}

// 7. JWT Authentication Helpers
function base64url_encode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64url_decode($data) {
    return base64_decode(strtr($data, '-_', '+/'));
}

function generate_jwt($payload) {
    global $jwt_secret;
    $header = json_encode(['alg' => 'HS256', 'typ' => 'JWT']);
    
    $base64UrlHeader = base64url_encode($header);
    $base64UrlPayload = base64url_encode(json_encode($payload));
    
    $signature = hash_hmac('sha256', $base64UrlHeader . "." . $base64UrlPayload, $jwt_secret, true);
    $base64UrlSignature = base64url_encode($signature);
    
    return $base64UrlHeader . "." . $base64UrlPayload . "." . $base64UrlSignature;
}

function verify_jwt($jwt) {
    global $jwt_secret;
    if (empty($jwt) || !is_string($jwt)) return false;
    
    $parts = explode('.', $jwt);
    if (count($parts) !== 3) {
        return false;
    }
    list($header, $payload, $signature) = $parts;

    $header_json = json_decode(base64url_decode($header), true);
    if (!is_array($header_json) || ($header_json['alg'] ?? '') !== 'HS256') {
        return false;
    }
    
    $expected_signature = hash_hmac('sha256', $header . "." . $payload, $jwt_secret, true);
    $base64UrlExpectedSignature = base64url_encode($expected_signature);
    
    if (hash_equals($base64UrlExpectedSignature, $signature)) {
        $decoded_payload = json_decode(base64url_decode($payload), true);
        if (!is_array($decoded_payload) || empty($decoded_payload['id'])) {
            return false;
        }
        if (!isset($decoded_payload['exp']) || !is_numeric($decoded_payload['exp']) || (int)$decoded_payload['exp'] < time()) {
            return false; // Missing or expired exp claim
        }
        return $decoded_payload;
    }
    return false;
}

// 7.5 TOTP Multi-factor Authentication Helpers
function generate_totp_secret() {
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $secret = '';
    for ($i = 0; $i < 16; $i++) {
        $secret .= $chars[random_int(0, 31)];
    }
    return $secret;
}

function get_totp_code($secret, $time_slice = null) {
    if ($time_slice === null) {
        $time_slice = floor(time() / 30);
    }
    
    // Base32 Decode
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $map = array_flip(str_split($chars));
    $secret = strtoupper($secret);
    $binary = '';
    foreach (str_split($secret) as $char) {
        if (!isset($map[$char])) continue;
        $binary .= str_pad(decbin($map[$char]), 5, '0', STR_PAD_LEFT);
    }
    $bytes = '';
    foreach (str_split($binary, 8) as $byte) {
        if (strlen($byte) < 8) break;
        $bytes .= chr(bindec($byte));
    }
    
    // Calculate HMAC-SHA1
    $time_key = pack('N*', 0) . pack('N*', $time_slice);
    $hmac = hash_hmac('sha1', $time_key, $bytes, true);
    
    // Dynamic truncation
    $offset = ord($hmac[19]) & 0xf;
    $otp = (
        ((ord($hmac[$offset]) & 0x7f) << 24) |
        ((ord($hmac[$offset + 1]) & 0xff) << 16) |
        ((ord($hmac[$offset + 2]) & 0xff) << 8) |
        (ord($hmac[$offset + 3]) & 0xff)
    ) % 1000000;
    
    return str_pad($otp, 6, '0', STR_PAD_LEFT);
}

function verify_totp_code($secret, $code) {
    $time = floor(time() / 30);
    // Allow window of 1 time slice before/after (clock drift check)
    for ($i = -1; $i <= 1; $i++) {
        if (get_totp_code($secret, $time + $i) === $code) {
            return true;
        }
    }
    return false;
}

// 8. Auth State Initialization
$current_user = null;
$jwt_cookie_name = 'dameosai_jwt';

function clear_jwt_cookie() {
    global $jwt_cookie_name, $is_secure_conn;
    $opts = [
        'expires' => time() - 3600,
        'path' => '/',
        'domain' => dameos_session_cookie_domain(),
        'secure' => (bool)$is_secure_conn,
        'httponly' => true,
        'samesite' => 'Lax'
    ];
    setcookie($jwt_cookie_name ?? 'dameosai_jwt', '', $opts);
    setcookie('dameosai_jwt_token', '', $opts);
}

// Check both primary cookie and legacy name if present (auth_db + HS256 JWT / session fallback)
$active_jwt = $_COOKIE[$jwt_cookie_name] ?? $_COOKIE['dameosai_jwt_token'] ?? null;

if ($active_jwt) {
    $decoded = function_exists('dameos_jwt_decode') ? dameos_jwt_decode((string) $active_jwt) : null;
    if (!$decoded && function_exists('verify_jwt')) {
        $decoded = verify_jwt($active_jwt);
    }
    if (is_array($decoded) && !empty($decoded['id'])) {
        $session_valid = !empty($decoded['session_token']);
        if ($session_valid) {
            try {
                $tok = (string) $decoded['session_token'];
                $authPdo = auth_db();
                $sess_stmt = $authPdo->prepare("SELECT id FROM user_sessions WHERE (session_token = ? OR session_token = ?) AND user_id = ? LIMIT 1");
                $sess_stmt->execute([$tok, hash('sha256', $tok), (string) $decoded['id']]);
                if (!$sess_stmt->fetch()) {
                    $session_valid = false;
                } else {
                    $authPdo->prepare("UPDATE user_sessions SET last_active = CURRENT_TIMESTAMP WHERE session_token = ? OR session_token = ?")
                        ->execute([$tok, hash('sha256', $tok)]);
                }
            } catch (Throwable $e) {
                $session_valid = false;
            }
        }

        if (!$session_valid) {
            clear_jwt_cookie();
        } else {
            try {
                $stmt = auth_db()->prepare("SELECT id, username, name, email, phone, role, profile_image, first_name, last_name, company_name, failed_attempts, locked_until FROM users WHERE id = ? LIMIT 1");
                $stmt->execute([(string) $decoded['id']]);
                $db_user = $stmt->fetch(PDO::FETCH_ASSOC);
                if (is_array($db_user)) {
                    $now = date('Y-m-d H:i:s');
                    if (!empty($db_user['locked_until']) && $db_user['locked_until'] > $now) {
                        clear_jwt_cookie();
                    } else {
                        $current_user = $db_user;
                    }
                }
            } catch (Throwable $e) {
                // Non-fatal
            }
        }
    } else {
        clear_jwt_cookie();
    }
}

// Session fallback authentication if cookie wasn't provided or blocked
if (!$current_user && (!empty($_SESSION['user_id']) || !empty($_SESSION['auth_user_id']))) {
    $sess_uid      = (string) ($_SESSION['user_id'] ?? $_SESSION['auth_user_id'] ?? '');
    $session_token = (string) ($_SESSION['user_session_token'] ?? $_SESSION['auth_session_token'] ?? '');
    if ($sess_uid === '' || $session_token === '') {
        unset($_SESSION['user_id'], $_SESSION['auth_user_id'], $_SESSION['user_session_token'], $_SESSION['auth_session_token'], $_SESSION['user_session_id']);
    } else {
        try {
            $authPdo = auth_db();
            $sess_stmt = $authPdo->prepare("SELECT id FROM user_sessions WHERE (session_token = ? OR session_token = ?) AND user_id = ? LIMIT 1");
            $sess_stmt->execute([$session_token, hash('sha256', $session_token), $sess_uid]);
            if ($sess_stmt->fetchColumn()) {
                $stmt = $authPdo->prepare("SELECT id, username, name, email, phone, role, profile_image, first_name, last_name, company_name, failed_attempts, locked_until FROM users WHERE id = ? LIMIT 1");
                $stmt->execute([$sess_uid]);
                $db_user = $stmt->fetch(PDO::FETCH_ASSOC);
                if (is_array($db_user)) {
                    $now = date('Y-m-d H:i:s');
                    if (empty($db_user['locked_until']) || $db_user['locked_until'] <= $now) {
                        $current_user = $db_user;
                    }
                }
            } else {
                unset($_SESSION['user_id'], $_SESSION['auth_user_id'], $_SESSION['user_session_token'], $_SESSION['auth_session_token'], $_SESSION['user_session_id']);
            }
        } catch (Throwable $e) {
            unset($_SESSION['user_id'], $_SESSION['auth_user_id'], $_SESSION['user_session_token'], $_SESSION['auth_session_token'], $_SESSION['user_session_id']);
        }
    }
}

// Helper: Check if user is logged in
function is_logged_in(): bool {
    global $current_user;
    return !empty($current_user);
}

// Helper: Enforce login requirement
function require_login() {
    global $current_user;
    if (!$current_user && function_exists('dameos_sso_current_user')) {
        $current_user = dameos_sso_current_user();
    }
    if (!$current_user) {
        $scheme   = (function_exists('dameos_is_https') && dameos_is_https()) ? 'https' : 'http';
        $host     = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $reqUri   = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $currUrl  = $host !== '' ? ($scheme . '://' . $host . $reqUri) : '';
        $loginUrl = function_exists('dai_auth_url')
            ? dai_auth_url('login' . ($currUrl !== '' ? '?redirect=' . rawurlencode($currUrl) : ''))
            : (app_base_url() . 'auth/login');
        header('Location: ' . $loginUrl, true, 302);
        exit;
    }
}

// Device policy is a UI restriction, not a substitute for authorization.
function admin_mobile_device() {
    if (PHP_SAPI === 'cli') {
        return false;
    }
    return ($_SERVER['HTTP_SEC_CH_UA_MOBILE'] ?? '') === '?1'
        || preg_match('/Android|iPhone|iPad|iPod|Tablet|Kindle|Silk|PlayBook|Mobile|IEMobile|Opera Mini|webOS|BlackBerry/i', $_SERVER['HTTP_USER_AGENT'] ?? '') === 1;
}

// Helper: Enforce admin requirement (supports admin, super-admin, and RBAC-authorized custom roles)
function require_admin() {
    global $pdo, $current_user, $jwt_cookie_name, $is_secure_conn;
    $expects_json = strpos(strtolower($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
    $site_dest    = function_exists('dai_site_url') ? dai_site_url() : 'https://dameosai.com/';

    if (admin_mobile_device()) {
        if ($expects_json) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Please use a desktop browser to access the admin panel.']);
        } else {
            header('Location: ' . ($site_dest !== '' ? $site_dest : 'https://dameosai.com/'), true, 302);
        }
        exit;
    }

    if (!$current_user && function_exists('admin_current_user')) {
        $current_user = admin_current_user();
    }
    if (!$current_user && function_exists('dameos_sso_current_user')) {
        $current_user = dameos_sso_current_user();
    }

    $role = strtolower(trim((string) ($current_user['role'] ?? '')));
    $allowed = false;
    if ($current_user && ($role === 'admin' || $role === 'super-admin')) {
        $allowed = true;
    } elseif ($current_user && function_exists('admin_user_can_access_portal') && function_exists('admin_current_module')) {
        $allowed = admin_user_can_access_portal($role, admin_current_module());
    }

    if (!$allowed) {
        if ($expects_json) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Your admin session is no longer active. Refresh the page and sign in again.']);
            exit;
        }
        if (!$current_user && function_exists('dai_auth_url')) {
            $scheme  = (function_exists('dameos_is_https') && dameos_is_https()) ? 'https' : 'http';
            $host    = (string) ($_SERVER['HTTP_HOST'] ?? '');
            $reqUri  = (string) ($_SERVER['REQUEST_URI'] ?? '/');
            $currUrl = $host !== '' ? ($scheme . '://' . $host . $reqUri) : '';
            header('Location: ' . dai_auth_url('login' . ($currUrl !== '' ? '?redirect=' . rawurlencode($currUrl) : '')), true, 302);
            exit;
        }
        if (function_exists('dameos_error_page_url')) {
            header('Location: ' . dameos_error_page_url(403), true, 302);
            exit;
        }
        http_response_code(403);
        exit('403 Forbidden');
    }

    // Inactivity check: 30 minutes = 1800 seconds (uses MySQL TIMESTAMPDIFF to avoid UTC vs PKT timezone skew)
    $now = time();
    $admin_timed_out = (isset($_SESSION['admin_last_activity']) && ($now - (int) $_SESSION['admin_last_activity'] > 1800));
    $timeout_jwt = $_COOKIE[$jwt_cookie_name] ?? $_COOKIE['dameosai_jwt_token'] ?? null;
    $active_token = (string)($_SESSION['user_session_token'] ?? ($_SESSION['auth_session_token'] ?? ''));
    if ($active_token === '' && $timeout_jwt) {
        $decoded_check = verify_jwt($timeout_jwt);
        if ($decoded_check && !empty($decoded_check['session_token'])) {
            $active_token = (string)$decoded_check['session_token'];
        }
    }
    if (!$admin_timed_out && $active_token !== '' && !isset($_SESSION['admin_last_activity'])) {
        try {
            $la_stmt = auth_db()->prepare("SELECT TIMESTAMPDIFF(SECOND, last_active, NOW()) AS idle_seconds FROM user_sessions WHERE session_token = ? OR session_token = ? LIMIT 1");
            $la_stmt->execute([$active_token, hash('sha256', $active_token)]);
            $idle_seconds = $la_stmt->fetchColumn();
            if ($idle_seconds !== false && $idle_seconds !== null && (int) $idle_seconds > 1800) {
                $admin_timed_out = true;
            }
        } catch (Throwable $e) {}
    }
    if ($admin_timed_out) {
        log_activity('auth', 'Admin Session Timeout', "User ID: {$current_user['id']} logged out due to 30-minute inactivity.");
        
        // Revoke server-side session & clear JWT cookie
        if ($active_token !== '') {
            try {
                auth_db()->prepare("DELETE FROM user_sessions WHERE session_token = ? OR session_token = ?")->execute([$active_token, hash('sha256', $active_token)]);
            } catch (Throwable $e) {}
        }
        clear_jwt_cookie();
        
        // Clear session variables
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'] ?: '/',
                'domain'   => $params['domain'] ?? '',
                'secure'   => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => 'Lax',
            ]);
        }
        @session_destroy();
        
        if (function_exists('dameos_start_session')) {
            dameos_start_session();
        } else {
            @session_start();
        }
        $_SESSION['toast_message'] = "Logged out due to 30 minutes of inactivity.";
        $_SESSION['toast_type'] = "info";

        if ($expects_json) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Your admin session expired. Refresh the page and sign in again.']);
            exit;
        }
        
        $scheme   = (function_exists('dameos_is_https') && dameos_is_https()) ? 'https' : 'http';
        $host     = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $reqUri   = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $currUrl  = $host !== '' ? ($scheme . '://' . $host . $reqUri) : '';
        $loginUrl = function_exists('dai_auth_url')
            ? dai_auth_url('login' . ($currUrl !== '' ? '?redirect=' . rawurlencode($currUrl) : ''))
            : (app_base_url() . 'auth/login');
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        header('Location: ' . $loginUrl, true, 302);
        exit;
    }
    $_SESSION['admin_last_activity'] = $now;
    if ($active_token !== '') {
        try {
            auth_db()->prepare("UPDATE user_sessions SET last_active = NOW() WHERE session_token = ? OR session_token = ?")->execute([$active_token, hash('sha256', $active_token)]);
        } catch (Throwable $e) {}
    }
}

// 9. Global Settings & Google reCAPTCHA Verification Helpers
function get_setting($key, $default = null, $reload = false) {
    global $pdo, $global_settings;
    if ($reload || !isset($global_settings) || !is_array($global_settings)) {
        try {
            if (isset($pdo) && $pdo instanceof PDO) {
                $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
                $global_settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            } else {
                $global_settings = [];
            }
        } catch (Exception $e) {
            $global_settings = [];
        }
    }
    return $global_settings[$key] ?? $default;
}

/**
 * Resolve effective pricing, discount window, and free-download eligibility for a service/project.
 */
function resolve_service_pricing(array $service, ?int $now = null): array {
    $now = $now ?? time();
    $pricing_type = strtolower(trim((string)($service['pricing_type'] ?? 'pricing')));
    if ($pricing_type !== 'free' && $pricing_type !== 'pricing') {
        $pricing_type = 'pricing';
    }

    $original_price = max(0.0, (float)($service['original_price'] ?? 0.0));
    $legacy_price = max(0.0, (float)($service['price'] ?? 0.0));
    $discounted_price = max(0.0, (float)($service['discounted_price'] ?? 0.0));
    $start_raw = trim((string)($service['discount_start_time'] ?? ''));
    $end_raw = trim((string)($service['discount_end_time'] ?? ''));
    $explicit_free_discount = !empty($service['discount_is_free']);

    $start_ts = $start_raw !== '' ? strtotime($start_raw) : false;
    $end_ts = $end_raw !== '' ? strtotime($end_raw) : false;
    $has_discount_window = ($start_ts !== false) || ($end_ts !== false);

    if ($pricing_type === 'free') {
        return [
            'pricing_type' => 'free',
            'is_free' => true,
            'is_discounted' => false,
            'is_100_discount' => false,
            'allow_free_download' => true,
            'discount_status' => 'none',
            'discount_percent' => 0,
            'original_price' => 0.0,
            'discounted_price' => 0.0,
            'active_price' => 0.0,
            'discount_start_time' => null,
            'discount_end_time' => null,
            'discount_start_ts' => null,
            'discount_end_ts' => null,
        ];
    }

    $base_price = $original_price > 0 ? $original_price : $legacy_price;
    $discount_status = 'none';
    $is_discounted = false;
    $is_100_discount = false;
    $discount_percent = 0;
    $active_price = $base_price;

    if ($base_price > 0) {
        $same_price_100_off = ($discounted_price > 0 && abs($discounted_price - $base_price) < 0.005);
        $has_paid_discount = ($discounted_price > 0 && $discounted_price < $base_price);
        $has_free_discount = ($same_price_100_off && $has_discount_window) || ($explicit_free_discount && $discounted_price <= 0 && $has_discount_window);

        if ($has_paid_discount || $has_free_discount) {
            $has_started = ($start_ts === false) || ($start_ts <= $now);
            $not_ended = ($end_ts === false) || ($end_ts > $now);
            $valid_range = ($start_ts === false || $end_ts === false || $end_ts > $start_ts);

            if ($valid_range) {
                if ($has_discount_window && !$has_started) {
                    $discount_status = 'scheduled';
                    $discount_percent = $has_free_discount ? 100 : (int)round((($base_price - $discounted_price) / $base_price) * 100);
                } elseif ($has_discount_window && !$not_ended) {
                    $discount_status = 'expired';
                } else {
                    $discount_status = 'active';
                    $is_discounted = true;
                    if ($has_free_discount) {
                        $is_100_discount = true;
                        $discount_percent = 100;
                        $active_price = 0.0;
                    } else {
                        $discount_percent = (int)round((($base_price - $discounted_price) / $base_price) * 100);
                        $active_price = $discounted_price;
                    }
                }
            }
        }
    }

    return [
        'pricing_type' => 'pricing',
        'is_free' => false,
        'is_discounted' => $is_discounted,
        'is_100_discount' => $is_100_discount,
        'allow_free_download' => $is_100_discount,
        'discount_status' => $discount_status,
        'discount_percent' => $discount_percent,
        'original_price' => $base_price,
        'discounted_price' => $discounted_price,
        'active_price' => $active_price,
        'discount_start_time' => $start_ts !== false ? date('Y-m-d H:i:s', $start_ts) : null,
        'discount_end_time' => $end_ts !== false ? date('Y-m-d H:i:s', $end_ts) : null,
        'discount_start_ts' => $start_ts !== false ? $start_ts : null,
        'discount_end_ts' => $end_ts !== false ? $end_ts : null,
    ];
}

/** Redirect after an admin POST using HTTP 303 PRG and session flash messages. */
function admin_prg_redirect(string $flash_key, string $success = '', string $error = '', string $fallback_url = ''): void {
    if ($success !== '') {
        $_SESSION[$flash_key . '_success'] = $success;
    }
    if ($error !== '') {
        $_SESSION[$flash_key . '_error'] = $error;
    }
    $target = $fallback_url !== '' ? $fallback_url : (string)($_SERVER['REQUEST_URI'] ?? '');
    if ($target === '' || preg_match('#^(?:https?:)?//#i', $target) || str_contains($target, "\r") || str_contains($target, "\n")) {
        $target = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'dashboard'));
    }
    header('Location: ' . $target, true, 303);
    exit;
}

/** Supported country catalog (198 countries) sourced from centralized components/components/countries.php. */
function get_country_currency_catalog(): array {
    static $catalog = null;
    if ($catalog !== null) return $catalog;
    $liveRoot    = '/home/sites/31a/f/ff536b85a5';
    $centralRoot = is_file($liveRoot . '/.env') ? $liveRoot : dirname(__DIR__, 2);
    $path        = $centralRoot . '/components/components/countries.php';
    if (is_file($path)) {
        require_once $path;
        if (function_exists('dameos_country_currency_catalog')) {
            $catalog = dameos_country_currency_catalog();
            return $catalog;
        }
    }
    $catalog = [
        'PK' => ['name' => 'Pakistan', 'currency' => 'PKR', 'currency_name' => 'Pakistani Rupee', 'symbol' => 'Rs.', 'region' => 'Asia'],
        'US' => ['name' => 'United States', 'currency' => 'USD', 'currency_name' => 'US Dollar', 'symbol' => '$', 'region' => 'Americas'],
    ];
    return $catalog;
}

/** Detect visitor's country code from IP once per session (via edge header or TLS-verified lookup). */
function detect_ip_country_code(): string {
    if (!empty($_SESSION['_ip_detected_country'])) {
        return (string)$_SESSION['_ip_detected_country'];
    }
    $catalog = get_country_currency_catalog();
    $code = '';
    $cf_cc = strtoupper(trim((string)($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')));
    if (strlen($cf_cc) === 2 && isset($catalog[$cf_cc])) {
        $code = $cf_cc;
    } elseif (function_exists('resolve_ip_geo')) {
        $geo = resolve_ip_geo(client_ip_address());
        $label = (string)($geo['country'] ?? '');
        if ($label !== '') {
            foreach ($catalog as $cc => $meta) {
                if (strcasecmp($meta['name'], $label) === 0) {
                    $code = $cc;
                    break;
                }
            }
        }
    }
    $detected = $code !== '' ? $code : 'PK';
    $_SESSION['_ip_detected_country'] = $detected;
    return $detected;
}

/** Default currencies seeded in memory until admin saves custom settings. */
function default_currencies_config(): array {
    return [
        ['code' => 'PKR', 'name' => 'Pakistani Rupee', 'symbol' => 'Rs.', 'rate' => 1.0, 'enabled' => 1, 'is_base' => 1, 'auto_rate' => 0],
        ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'rate' => 0.0036, 'enabled' => 1, 'is_base' => 0, 'auto_rate' => 1],
        ['code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'rate' => 0.0033, 'enabled' => 1, 'is_base' => 0, 'auto_rate' => 1],
        ['code' => 'GBP', 'name' => 'British Pound', 'symbol' => '£', 'rate' => 0.0028, 'enabled' => 1, 'is_base' => 0, 'auto_rate' => 1],
        ['code' => 'AED', 'name' => 'UAE Dirham', 'symbol' => 'AED', 'rate' => 0.0132, 'enabled' => 1, 'is_base' => 0, 'auto_rate' => 1],
        ['code' => 'SAR', 'name' => 'Saudi Riyal', 'symbol' => 'SAR', 'rate' => 0.0135, 'enabled' => 1, 'is_base' => 0, 'auto_rate' => 1],
    ];
}

/** Load configured currencies from the settings table. */
function get_currencies_config(): array {
    $raw = (string)get_setting('currencies_config', '');
    $decoded = $raw !== '' ? json_decode($raw, true) : null;
    if (!is_array($decoded) || empty($decoded)) {
        return default_currencies_config();
    }
    $clean = [];
    $has_base = false;
    foreach ($decoded as $row) {
        if (!is_array($row)) continue;
        $code = strtoupper(preg_replace('/[^A-Z]/i', '', (string)($row['code'] ?? '')));
        if (strlen($code) !== 3) continue;
        $is_base = !empty($row['is_base']) ? 1 : 0;
        if ($is_base) $has_base = true;
        $rate = $is_base ? 1.0 : max(0.000001, (float)($row['rate'] ?? 1.0));
        $clean[] = [
            'code' => $code,
            'name' => trim((string)($row['name'] ?? $code)),
            'symbol' => trim((string)($row['symbol'] ?? $code)),
            'rate' => $rate,
            'enabled' => $is_base ? 1 : (!empty($row['enabled']) ? 1 : 0),
            'is_base' => $is_base,
            'auto_rate' => $is_base ? 0 : (!empty($row['auto_rate']) ? 1 : 0),
        ];
    }
    if (empty($clean)) return default_currencies_config();
    if (!$has_base) {
        $clean[0]['is_base'] = 1;
        $clean[0]['enabled'] = 1;
        $clean[0]['rate'] = 1.0;
        $clean[0]['auto_rate'] = 0;
    }
    return $clean;
}

/** Return only enabled currencies indexed by uppercase ISO code. */
function get_enabled_currencies(): array {
    $out = [];
    foreach (get_currencies_config() as $row) {
        if (!empty($row['enabled'])) {
            $out[$row['code']] = $row;
        }
    }
    return $out;
}

/** Return the base currency row (default PKR). */
function get_base_currency(): array {
    foreach (get_currencies_config() as $row) {
        if (!empty($row['is_base'])) return $row;
    }
    return ['code' => 'PKR', 'name' => 'Pakistani Rupee', 'symbol' => 'Rs.', 'rate' => 1.0, 'enabled' => 1, 'is_base' => 1, 'auto_rate' => 0];
}

/** Fetch live FX conversion rates from open.er-api.com (TLS verified, strict timeouts). */
function fetch_live_currency_rates(string $base_code = 'PKR'): array {
    $base_code = strtoupper(preg_replace('/[^A-Z]/i', '', $base_code));
    if (strlen($base_code) !== 3) {
        return ['success' => false, 'error' => 'Invalid base currency code.', 'rates' => []];
    }
    $url = 'https://open.er-api.com/v6/latest/' . rawurlencode($base_code);
    $body = false;
    $http_code = 0;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $http_code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_err = curl_error($ch);
        curl_close($ch);
        if ($body === false || $http_code !== 200) {
            error_log('Live FX fetch failed: HTTP ' . $http_code . ' ' . $curl_err);
            return ['success' => false, 'error' => 'Could not fetch live exchange rates right now.', 'rates' => []];
        }
    } else {
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'method' => 'GET']]);
        $body = @file_get_contents($url, false, $ctx);
        if ($body === false) {
            return ['success' => false, 'error' => 'Could not fetch live exchange rates (cURL unavailable).', 'rates' => []];
        }
    }

    $data = json_decode((string)$body, true);
    if (!is_array($data) || ($data['result'] ?? '') !== 'success' || !is_array($data['rates'] ?? null)) {
        return ['success' => false, 'error' => 'Invalid response from exchange rate provider.', 'rates' => []];
    }

    $rates = [];
    foreach ($data['rates'] as $code => $val) {
        $c = strtoupper(trim((string)$code));
        if (strlen($c) === 3 && is_numeric($val) && (float)$val > 0) {
            $rates[$c] = (float)$val;
        }
    }
    return ['success' => true, 'rates' => $rates, 'updated_at' => gmdate('Y-m-d H:i:s') . ' UTC'];
}

/** Load configured tax rates from the settings table. */
function get_tax_rates_config(): array {
    $raw = (string)get_setting('tax_rates_config', '');
    $decoded = $raw !== '' ? json_decode($raw, true) : null;
    if (!is_array($decoded)) return [];
    $clean = [];
    foreach ($decoded as $row) {
        if (!is_array($row)) continue;
        $cc = strtoupper(preg_replace('/[^A-Z]/i', '', (string)($row['country_code'] ?? '')));
        if (strlen($cc) !== 2) continue;
        $rate = max(0.0, min(100.0, (float)($row['rate_percent'] ?? 0)));
        $clean[] = [
            'country_code' => $cc,
            'country_name' => trim((string)($row['country_name'] ?? $cc)),
            'tax_name' => trim((string)($row['tax_name'] ?? 'Tax')),
            'rate_percent' => $rate,
            'enabled' => !empty($row['enabled']) ? 1 : 0,
        ];
    }
    return $clean;
}

/** Return applicable enabled tax rule for a country code, or null. */
function get_applicable_tax(?string $country_code = null): ?array {
    $cc = strtoupper(trim((string)($country_code ?? get_active_country_code())));
    if (strlen($cc) !== 2) return null;
    foreach (get_tax_rates_config() as $row) {
        if (!empty($row['enabled']) && $row['country_code'] === $cc && $row['rate_percent'] > 0) {
            return $row;
        }
    }
    return null;
}

/** Resolve visitor's selected country code (URL prefix -> session -> cookie -> default PK). */
function get_active_country_code(): string {
    $catalog = get_country_currency_catalog();
    $url_cc = strtoupper(trim((string)($_GET['country_code'] ?? '')));
    if (strlen($url_cc) === 2 && isset($catalog[$url_cc])) {
        return $url_cc;
    }
    $sess_cc = strtoupper(trim((string)($_SESSION['user_country'] ?? '')));
    if (strlen($sess_cc) === 2 && isset($catalog[$sess_cc])) {
        return $sess_cc;
    }
    $cookie_cc = strtoupper(trim((string)($_COOKIE['dameosai_country'] ?? '')));
    if (strlen($cookie_cc) === 2 && isset($catalog[$cookie_cc])) {
        return $cookie_cc;
    }
    return detect_ip_country_code();
}

/** Resolve visitor's active currency row (session -> cookie -> URL/IP country default -> base). */
function get_active_currency(): array {
    $enabled = get_enabled_currencies();
    $base = get_base_currency();
    $sess_cur = strtoupper(trim((string)($_SESSION['user_currency'] ?? '')));
    if ($sess_cur !== '' && isset($enabled[$sess_cur])) {
        return $enabled[$sess_cur];
    }
    $cookie_cur = strtoupper(trim((string)($_COOKIE['dameosai_currency'] ?? '')));
    if ($cookie_cur !== '' && isset($enabled[$cookie_cur])) {
        return $enabled[$cookie_cur];
    }
    $active_cc = get_active_country_code();
    $catalog = get_country_currency_catalog();
    if ($active_cc !== '' && isset($catalog[$active_cc])) {
        $mapped = $catalog[$active_cc]['currency'];
        if (isset($enabled[$mapped])) {
            return $enabled[$mapped];
        }
    }
    return $enabled[$base['code']] ?? $base;
}

/** Convert an amount from the store base currency to the active (or given) currency. */
function convert_price_from_base(float $amount, ?string $currency_code = null): float {
    $enabled = get_enabled_currencies();
    $cur = ($currency_code !== null && isset($enabled[strtoupper($currency_code)]))
        ? $enabled[strtoupper($currency_code)]
        : get_active_currency();
    if (!empty($cur['is_base'])) {
        return $amount;
    }
    return $amount * (float)($cur['rate'] ?? 1.0);
}

/** Format an amount stored in the base currency into the active (or given) display currency. */
function format_price(float $base_amount, ?string $currency_code = null): string {
    $enabled = get_enabled_currencies();
    $cur = ($currency_code !== null && isset($enabled[strtoupper($currency_code)]))
        ? $enabled[strtoupper($currency_code)]
        : get_active_currency();
    $converted = !empty($cur['is_base']) ? $base_amount : ($base_amount * (float)($cur['rate'] ?? 1.0));
    $decimals = in_array($cur['code'], ['PKR', 'INR', 'JPY', 'KRW'], true) ? 0 : 2;
    if ($converted >= 100 && $decimals === 2 && abs($converted - round($converted)) < 0.005) {
        $decimals = 0;
    }
    return $cur['symbol'] . ' ' . number_format($converted, $decimals);
}

/** Build a public URL prefixed with the active lowercase country code (e.g. /pk/projects). */
function localized_app_url(string $path = '', ?string $country_code = null): string {
    $base = app_base_url();
    $cc = strtolower(trim((string)($country_code ?? get_active_country_code())));
    if (!preg_match('/^[a-z]{2}$/', $cc)) {
        $cc = 'pk';
    }
    $clean_path = ltrim($path, '/');
    if ($clean_path === '' || strtolower($clean_path) === 'index' || strtolower($clean_path) === 'index.php') {
        return $base . $cc . '/';
    }
    return $base . $cc . '/' . $clean_path;
}

/**
 * Format a frozen order amount in the exact currency it was purchased in (never re-converted).
 */
function format_order_amount(float $amount, ?string $currency_code = null): string {
    $code = strtoupper(trim((string)($currency_code ?: 'PKR')));
    if (strlen($code) !== 3) {
        $code = 'PKR';
    }
    $symbol = $code;
    foreach (get_currencies_config() as $row) {
        if ($row['code'] === $code) {
            $symbol = $row['symbol'] ?: $code;
            break;
        }
    }
    if ($symbol === $code && $code === 'PKR') $symbol = 'Rs.';
    if ($symbol === $code && $code === 'USD') $symbol = '$';
    if ($symbol === $code && $code === 'EUR') $symbol = '€';
    if ($symbol === $code && $code === 'GBP') $symbol = '£';
    $decimals = in_array($code, ['PKR', 'INR', 'JPY', 'KRW'], true) ? 0 : 2;
    if ($amount >= 100 && $decimals === 2 && abs($amount - round($amount)) < 0.005) {
        $decimals = 0;
    }
    return $symbol . ' ' . number_format($amount, $decimals);
}

/**
 * Safely add missing columns for discount start date, order currency/tax freezing, and user locale.
 * Runs at most once per version per session using read-only SHOW COLUMNS checks before ALTER TABLE.
 */
function ensure_locale_currency_schema(PDO $pdo): void {
    // Schema managed via SQL files in md/database/ (no runtime DDL).
}

/** Lightweight live active visitor counter (5-minute window, hashed IP+UA, zero DDL). */
function get_live_visitor_count(): int {
    $window_seconds = 300;
    $now = time();
    $file = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'dameosai_live_visitors.json';
    $visitor_hash = substr(hash('sha256', client_ip_address() . '|' . (string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 16);

    $data = [];
    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return 1;
    }
    if (@flock($fp, LOCK_EX)) {
        $raw = stream_get_contents($fp);
        $decoded = $raw !== false && $raw !== '' ? json_decode($raw, true) : null;
        if (is_array($decoded)) {
            foreach ($decoded as $k => $ts) {
                if (is_string($k) && is_numeric($ts) && ($now - (int)$ts) <= $window_seconds) {
                    $data[$k] = (int)$ts;
                }
            }
        }
        $data[$visitor_hash] = $now;
        @ftruncate($fp, 0);
        @rewind($fp);
        @fwrite($fp, json_encode($data));
        @fflush($fp);
        @flock($fp, LOCK_UN);
    }
    @fclose($fp);
    return max(1, count($data));
}

/** Build a safe, absolute image URL for branded authentication emails. */
function auth_brand_logos(): array {
    $site_name = trim((string)get_setting('site_name', 'Dameosai'));
    if ($site_name === '') {
        $site_name = 'Dameosai';
    }
    return [
        'site_name' => $site_name,
        'favicon' => ltrim((string)get_setting('favicon_path', ''), '/'),
        'logo_light' => ltrim((string)get_setting('logo_path', ''), '/'),
        'logo_dark' => ltrim((string)get_setting('logo_dark_path', ''), '/'),
    ];
}

function auth_email_logo_html(): string {
    $site_name = trim((string)get_setting('site_name', 'Dameosai'));
    if ($site_name === '') {
        $site_name = 'Dameosai';
    }
    $logo_path = trim((string)get_setting('logo_path', ''));
    $site_url = trim((string)($_ENV['SITE_URL'] ?? ''));
    if ($site_url === '') {
        $site_url = app_absolute_url();
    }
    $site_parts = parse_url($site_url);
    if (!is_array($site_parts) || empty($site_parts['host']) || !in_array(strtolower($site_parts['scheme'] ?? ''), ['https', 'http'], true)) {
        $site_url = '';
    }
    $site_url = $site_url !== '' ? rtrim($site_url, '/') . '/' : '';

    if ($logo_path !== '' && !preg_match('#^(?:[a-z][a-z0-9+.-]*:|//|\\\\)#i', $logo_path)) {
        $normalized = str_replace('\\', '/', ltrim($logo_path, '/'));
        $segments = explode('/', $normalized);
        if (!in_array('..', $segments, true) && resolve_upload_path($normalized) !== null) {
            $encoded_path = implode('/', array_map('rawurlencode', $segments));
            $logo_url = $site_url . $encoded_path;
            return '<div style="text-align:center;margin:0 0 24px"><img src="' . h($logo_url) . '" alt="' . h($site_name) . '" style="display:inline-block;max-width:190px;max-height:64px;width:auto;height:auto;object-fit:contain"></div>';
        }
    }

    return '<div style="text-align:center;margin:0 0 24px"><span style="color:#0066ff;font-size:24px;font-weight:700;letter-spacing:.04em">' . h($site_name) . '</span></div>';
}

function auth_mfa_email_html(string $code, string $message = 'Use this 6-digit code to complete your sign-in'): string {
    return '<div style="font-family:Arial,sans-serif;max-width:520px;margin:0 auto;padding:28px;border:1px solid #e2e8f0;border-radius:16px;background:#fff;color:#0a0a0a">'
        . auth_email_logo_html()
        . '<h2 style="font-size:20px">Two-Step Verification</h2><p>' . h($message) . ':</p>'
        . '<div style="font-size:24px;font-weight:bold;background:#f8fafc;color:#0066ff;padding:12px;text-align:center;border-radius:8px;letter-spacing:6px;margin:16px 0">' . h($code) . '</div>'
        . '<p style="color:#64748b">This code is valid for 5 minutes. If you did not request it, secure your account.</p></div>';
}

function get_recaptcha_site_key() {
    $key = get_setting('recaptcha_site_key');
    if (!empty($key)) {
        return $key;
    }
    // Google official test site key fallback for local environments
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if (strpos($host, 'localhost') !== false || strpos($host, '127.0.0.1') !== false || strpos($host, '[::1]') !== false) {
        return '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI';
    }
    return '';
}

function get_recaptcha_secret_key() {
    $key = get_setting('recaptcha_secret_key');
    if (!empty($key)) {
        return $key;
    }
    // Google official test secret key fallback for local environments
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if (strpos($host, 'localhost') !== false || strpos($host, '127.0.0.1') !== false || strpos($host, '[::1]') !== false) {
        return '6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe';
    }
    return '';
}

function is_recaptcha_enabled($action = null) {
    $master = get_setting('recaptcha_enabled', '1');
    if ($master === '0' || $master === 'false' || $master === 0 || empty($master)) {
        return false;
    }
    $site_key = get_recaptcha_site_key();
    $secret_key = get_recaptcha_secret_key();
    if (empty($site_key) || empty($secret_key)) {
        return false;
    }
    if ($action !== null) {
        $key = 'recaptcha_' . strtolower(str_replace('-', '_', $action));
        $action_enabled = get_setting($key, '1');
        if ($action_enabled === '0' || $action_enabled === 'false' || $action_enabled === 0 || empty($action_enabled)) {
            return false;
        }
    }
    return true;
}

function verify_recaptcha($action = null) {
    if (!is_recaptcha_enabled($action)) {
        return true;
    }

    $secret = get_recaptcha_secret_key();
    if (empty($secret)) {
        return true;
    }

    $response = $_POST['g-recaptcha-response'] ?? '';

    // Never trust spoofable Host or forwarded-IP headers to bypass reCAPTCHA.
    if (empty($response)) {
        return false;
    }
    if (empty($response)) {
        return false;
    }
    
    $url = 'https://www.google.com/recaptcha/api/siteverify';
    $data = [
        'secret' => $secret,
        'response' => $response,
        'remoteip' => $ip
    ];
    
    $result = false;
    $http_status = 200;
    
    // Verify Google's certificate so untrusted endpoints cannot receive the reCAPTCHA secret.
    if (function_exists('curl_init')) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3); // 3 seconds max timeout
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        $result = curl_exec($ch);
        $http_status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    }
    
    // 2. Fallback to stream context file_get_contents if cURL is disabled
    if ($result === false && ini_get('allow_url_fopen')) {
        $options = [
            'http' => [
                'header'  => "Content-type: application/x-www-form-urlencoded\r\n",
                'method'  => 'POST',
                'content' => http_build_query($data),
                'timeout' => 3
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true
            ]
        ];
        $context = stream_context_create($options);
        $result = @file_get_contents($url, false, $context);
    }
    
    // 3. Grace Connection Bypass: If the server cannot reach Google (network down, firewall, DNS timeout),
    // allow legitimate users through so they are not blocked by connectivity issues
    if ($result === false || (int)$http_status !== 200) {
        return true; 
    }
    
    $json = json_decode($result, true);
    if (isset($json['success']) && $json['success'] === true) {
        return true;
    }
    
    // Log reCAPTCHA API verification failure details
    $error_codes = (isset($json['error-codes']) && is_array($json['error-codes'])) ? implode(', ', $json['error-codes']) : 'unknown';
    log_activity('auth', 'reCAPTCHA Verification Failed', [
        'action' => $action,
        'hostname' => $host,
        'ip' => $ip,
        'error_codes' => $error_codes,
        'google_response' => $json
    ]);
    
    // 4. Misconfiguration Grace Bypass: If the API validation returned hostname-mismatch or secret issues
    if (isset($json['error-codes']) && is_array($json['error-codes'])) {
        foreach ($json['error-codes'] as $err) {
            if (in_array($err, ['invalid-input-secret', 'missing-input-secret', 'hostname-mismatch'])) {
                return true;
            }
        }
    }
    
    return false;
}

// 9b. Social Media Login & OAuth Helper Functions
function get_social_providers() {
    global $pdo;
    try {
        $stmt = $pdo->query("SELECT * FROM social_logins ORDER BY id ASC");
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

function get_social_provider($provider) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT * FROM social_logins WHERE provider = ? LIMIT 1");
        $stmt->execute([$provider]);
        return $stmt->fetch();
    } catch (PDOException $e) {
        return false;
    }
}

// 9c. Universal User Session Registration Helper
function login_user_session($user, $exp_duration = 86400, $redirect_url = null) {
    global $pdo, $current_user, $jwt_cookie_name;
    $jwt_cookie_name = 'dameosai_jwt';
    $is_secure_conn = is_https_connection();

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    
    // Register active user in global and session state
    $current_user = $user;
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['dameosai_user'] = $user;
    // Sync user's saved country & currency from DB (falls back to current session/cookie choice)
    $u_cc = strtoupper(trim((string)($user['country_code'] ?? '')));
    $u_cur = strtoupper(trim((string)($user['currency_code'] ?? '')));
    if (strlen($u_cc) === 2 && empty($_SESSION['user_country'])) {
        $_SESSION['user_country'] = $u_cc;
    }
    if (strlen($u_cur) === 3 && empty($_SESSION['user_currency'])) {
        $_SESSION['user_currency'] = $u_cur;
    }
    $user_role = strtolower(trim($user['role'] ?? 'user'));
    if ($user_role === 'admin') {
        $_SESSION['admin_last_activity'] = time();
    }
    
    // Generate new session token
    $session_token = bin2hex(random_bytes(32));
    $_SESSION['user_session_token'] = $session_token;
    
    // IP and User Agent (Cloudflare-aware)
    $user_ip = get_client_ip();
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    $login_time = date('Y-m-d H:i:s');
    
    // Record client IP, country/city location, and local timezone cleanly.
    $geo = resolve_ip_geo($user_ip);
    $location = $geo['label'];
    if (!empty($geo['timezone']) && $location !== 'Location unavailable' && $location !== 'Localhost') {
        $location .= ' (' . $geo['timezone'] . ')';
    }
    
    // Device parsing
    $device = 'Unknown Device / Browser';
    if (!empty($user_agent)) {
        $browser = "Unknown Browser";
        if (preg_match('/MSIE/i', $user_agent) && !preg_match('/Opera/i', $user_agent)) { $browser = 'Internet Explorer'; }
        elseif (preg_match('/Firefox/i', $user_agent)) { $browser = 'Mozilla Firefox'; }
        elseif (preg_match('/Chrome/i', $user_agent)) { $browser = 'Google Chrome'; }
        elseif (preg_match('/Safari/i', $user_agent)) { $browser = 'Apple Safari'; }
        elseif (preg_match('/Opera/i', $user_agent)) { $browser = 'Opera'; }
        
        $os = "Unknown OS";
        if (preg_match('/windows|win32/i', $user_agent)) { $os = 'Windows'; }
        elseif (preg_match('/macintosh|mac os x/i', $user_agent)) { $os = 'macOS'; }
        elseif (preg_match('/linux/i', $user_agent)) { $os = 'Linux'; }
        elseif (preg_match('/iphone|ipad/i', $user_agent)) { $os = 'iOS'; }
        elseif (preg_match('/android/i', $user_agent)) { $os = 'Android'; }
        
        $device = "$browser on $os";
    }
    
    // Save to user_sessions
    try {
        $sess_stmt = $pdo->prepare("INSERT INTO user_sessions (user_id, session_token, ip_address, user_agent, device_info, location) VALUES (?, ?, ?, ?, ?, ?)");
        $sess_stmt->execute([$user['id'], $session_token, $user_ip, $user_agent, $device, $location]);
        $_SESSION['user_session_id'] = (int)$pdo->lastInsertId();
    } catch (PDOException $e) {
        if (function_exists('log_auth_event')) {
            log_auth_event('User Session Record Creation Failed', ['User ID' => (string)$user['id']], $e);
        } else {
            log_activity('auth', 'User Session Record Creation Failed', 'User ID: ' . $user['id'] . "\n" . $e->getMessage());
        }
    }
    
    // Generate JWT containing session_token
    $payload = [
        'id' => $user['id'],
        'email' => $user['email'],
        'role' => $user['role'],
        'session_token' => $session_token,
        'exp' => time() + $exp_duration
    ];
    $jwt = generate_jwt($payload);
    
    // Set cookie
    setcookie($jwt_cookie_name, $jwt, [
        'expires' => time() + $exp_duration,
        'path' => '/',
        'domain' => dameos_session_cookie_domain(),
        'secure' => $is_secure_conn,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    
    // Send Login Alert if enabled
    if (isset($user['security_alerts_enabled']) && (int)$user['security_alerts_enabled'] === 1) {
        $subject = "Dameosai Security Alert - New Login Detected";
        $body_html = "
            <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);'>
                <div style='background-color: #0066cc; padding: 24px; text-align: center; color: white;'>
                    <h2 style='margin: 0; font-size: 20px; font-weight: bold;'>Security Notification</h2>
                </div>
                <div style='padding: 24px;'>
                    <p>Dear <strong>" . h($user['name']) . "</strong>,</p>
                    <p>A new login was successfully detected on your Dameosai account. If this was you, you can safely ignore this email.</p>
                    <div style='background-color: #f7fafc; border: 1px solid #edf2f7; border-radius: 8px; padding: 16px; margin: 20px 0; font-family: monospace; font-size: 13px;'>
                        <div><strong>Time:</strong> " . h($login_time) . "</div>
                        <div><strong>IP Address:</strong> " . h($user_ip) . "</div>
                        <div><strong>Location:</strong> " . h($location) . "</div>
                        <div><strong>Device / OS:</strong> " . h($device) . "</div>
                    </div>
                    <p style='color: #718096; font-size: 12px;'>If you did not authorize this login, please change your password immediately to protect your account.</p>
                </div>
                <div style='background-color: #edf2f7; padding: 16px; text-align: center; font-size: 11px; color: #a0aec0;'>
                    &copy; " . date('Y') . " Dameosai. All rights reserved.
                </div>
            </div>
        ";
        $noreply = trim((string)($_ENV['SMTP_USER_NO_REPLY'] ?? ''));
        send_smtp_email($user['email'], $subject, $body_html, $noreply, 'Dameosai Security');
    }

    if (function_exists('log_auth_event')) {
        log_auth_event('User Login Succeeded', [
            'User ID' => (string)$user['id'],
            'Role' => (string)($user['role'] ?? 'user'),
            'Session Duration Seconds' => (string)$exp_duration,
            'Device' => $device,
            'Location' => $location,
        ]);
    } else {
        log_activity('auth', 'User Login Succeeded', 'User ID: ' . $user['id'] . "\nRole: " . ($user['role'] ?? 'user'));
    }
    
    if ($redirect_url) {
        header("Location: " . $redirect_url);
        exit;
    }
}

// 10. Socket-based SMTP Email Sender Helper
function send_smtp_email($to, $subject, $message_body, $from_email, $from_name, &$debug_out = '', $attachments = []) {
    // Lazy-load PHPMailer classes
    require_once __DIR__ . '/PHPMailer/src/Exception.php';
    require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
    require_once __DIR__ . '/PHPMailer/src/SMTP.php';

    $smtp_host = trim((string)($_ENV['SMTP_HOST'] ?? ''));
    $smtp_port = (int)($_ENV['SMTP_PORT'] ?? 587);
    $smtp_secure = strtolower(trim((string)($_ENV['SMTP_SECURE'] ?? 'tls')));
    $smtp_user = trim((string)($_ENV['SMTP_USER'] ?? ''));
    $smtp_pass = (string)($_ENV['SMTP_PASS'] ?? '');

    // SMTP_USER / SMTP_PASS are the primary mailbox credentials. SMTP_USER_*
    // values below identify send-as aliases and must not replace the login.
    $sender_profiles = [
        'info@' => 'INFO',
        'services@' => 'SERVICES',
        'promotion@' => 'PROMOTION',
        'internship@' => 'INTERNSHIP',
        'learn@' => 'LEARNING',
        'message@' => 'SUPPORT',
        'support@' => 'SUPPORT',
        'no-reply@' => 'NO_REPLY',
    ];
    $normalized_from = strtolower(trim((string)$from_email));
    $sender_profile = null;
    foreach ($sender_profiles as $local_part => $profile) {
        $sender_key = 'SMTP_USER_' . $profile;
        $configured_sender = strtolower(trim((string)($_ENV[$sender_key] ?? '')));
        if (str_starts_with($normalized_from, $local_part)
            || ($configured_sender !== '' && $normalized_from === $configured_sender)) {
            $sender_profile = $profile;
            break;
        }
    }

    if ($sender_profile !== null) {
        $profile_user = trim((string)($_ENV['SMTP_LOGIN_' . $sender_profile] ?? ''));
        $profile_pass = (string)($_ENV['SMTP_PASS_' . $sender_profile] ?? '');
        if ($profile_user !== '' && trim($profile_pass) !== '') {
            $smtp_user = $profile_user;
            $smtp_pass = $profile_pass;
        }
    }

    // Google displays app passwords in groups for readability; whitespace is
    // formatting only and must not be sent as part of the SMTP credential.
    if (strcasecmp($smtp_host, 'smtp.gmail.com') === 0) {
        $smtp_pass = preg_replace('/\s+/', '', $smtp_pass);
    }

    if ($smtp_host === '' || $smtp_user === '' || $smtp_pass === '') {
        $debug_out .= "Email delivery is not configured. Set SMTP_HOST, SMTP_USER, and SMTP_PASS in the local environment.\n";
        error_log('Email delivery skipped because SMTP configuration is incomplete.');
        return false;
    }

    if ($smtp_port < 1 || $smtp_port > 65535 || !in_array($smtp_secure, ['tls', 'starttls', 'ssl', 'smtps'], true)) {
        throw new RuntimeException('The SMTP port or encryption mode is invalid (TLS/SSL required).');
    }

    // Determine dynamic From email based on mapped environment variables
    $final_from_email = trim((string)$from_email);
    $sender_env_key = $sender_profile !== null ? 'SMTP_USER_' . $sender_profile : '';
    if ($sender_env_key !== '' && !empty($_ENV[$sender_env_key])) {
        $final_from_email = trim((string)$_ENV[$sender_env_key]);
    }

    if ($final_from_email === '' || !filter_var($final_from_email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('The configured SMTP sender address is missing or invalid.');
    }

    try {
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

        // Server settings
        $mail->isSMTP();
        $mail->Host       = $smtp_host;
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtp_user;
        $mail->Password   = $smtp_pass;
        $mail->SMTPSecure = in_array($smtp_secure, ['tls', 'starttls'], true)
            ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS
            : (in_array($smtp_secure, ['ssl', 'smtps'], true)
                ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                : '');
        $mail->Port       = $smtp_port;
        $mail->CharSet    = 'UTF-8';

        // Debug output configuration
        $mail->SMTPDebug  = 0;
        $mail->Debugoutput = function($str, $level) use (&$debug_out) {
            $debug_out .= trim($str) . "\n";
        };

        // Recipients
        $mail->setFrom($final_from_email, $from_name);
        // Keep the SMTP envelope aligned with the authenticated primary mailbox;
        // the visible From address can still be one of its configured aliases.
        $mail->Sender = $smtp_user;
        $mail->addAddress($to);
        $mail->addReplyTo($final_from_email, $from_name);

        // Attachments
        if (!empty($attachments)) {
            foreach ($attachments as $file_path) {
                if (file_exists($file_path)) {
                    $mail->addAttachment($file_path);
                }
            }
        }

        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $message_body;

        $mail->send();
        return true;
    } catch (\Throwable $e) {
        // Keep the transport reason in the server log while returning a generic
        // exception to callers; never return SMTP replies or credentials to users.
        $diagnostic = isset($mail) && $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage();
        $diagnostic = preg_replace('/[\r\n]+/', ' ', (string)$diagnostic);
        error_log('Email delivery failed' . ($sender_profile ? ' for ' . strtolower($sender_profile) : '') . ': ' . $diagnostic);
        $debug_out .= 'SMTP delivery failed. See the server PHP error log for the transport reason. ';
        throw new RuntimeException('Email delivery failed.', 0, $e);
    }
}

/**
 * Log activity in both the database and local log files
 * @param string $log_type 'email', 'auth', 'system', etc.
 * @param string $action Summary of the action
 * @param string|array $details Detailed text or structure
 */
function log_activity($log_type, $action, $details = '') {
    global $pdo, $current_user;
    
    // Normalize details array/json
    if (is_array($details)) {
        $details_str = json_encode($details, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    } else {
        $details_str = (string)$details;
    }
    
    $ip = get_client_ip();
    $user_id = $current_user['id'] ?? null;
    
    // 1. Write to local log files (Manual Logging)
    try {
        global $central_log_dir, $request_log_file;
        $logs_dir = $central_log_dir;
        if (!is_dir($logs_dir)) @mkdir($logs_dir, 0750, true);
        
        $timestamp = date('Y-m-d H:i:s');
        $username = $current_user['name'] ?? 'System';
        $user_id_str = $user_id ? "User ID: $user_id" : "Session: anonymous";
        
        $safe_action = str_replace(["\r", "\n"], ' ', (string)$action);
        $safe_username = str_replace(["\r", "\n"], ' ', (string)$username);
        $safe_ip = str_replace(["\r", "\n"], ' ', (string)$ip);
        $safe_details = str_replace(["\r", "\n"], ' ', $details_str);

        $log_entry = "[$timestamp] [IP: $safe_ip] [$user_id_str] ($safe_username) ACTION: $safe_action\n";
        if (!empty($safe_details)) {
            $log_entry .= "DETAILS: $safe_details\n";
        }
        $log_entry .= str_repeat('-', 80) . "\n";
        
        if (@file_put_contents($logs_dir . DIRECTORY_SEPARATOR . $request_log_file, $log_entry, FILE_APPEND | LOCK_EX) === false) {
            error_log('Activity log write failed for ' . $request_log_file . '.');
        }
    } catch (Exception $file_ex) {
        // Fallback silently if file writing fails
    }
    
    // 2. Save to MySQL database (activity_logs lives in admin_db)
    try {
        $logPdo = function_exists('admin_db') ? admin_db() : $pdo;
        $stmt = $logPdo->prepare("INSERT INTO activity_logs (log_type, action, details, ip_address, user_id) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$log_type, $action, $details_str, $ip, $user_id]);
        return true;
    } catch (Throwable $db_ex) {
        error_log('Activity log database insert failed: ' . $db_ex->getCode());
        return false;
    }
}

// Record every dynamic PHP module request, even when it has no explicit action log.
register_shutdown_function(static function (): void {
    if (PHP_SAPI === 'cli') return;
    $path = (string)(parse_url($_SERVER['SCRIPT_NAME'] ?? '', PHP_URL_PATH) ?: '');
    $is_ajax = isset($_GET['ajax'])
        || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    if ($path === '' || str_ends_with(strtolower($path), '.log') || $is_ajax) return;
    log_activity('system', 'Module Request', [
        'Module' => basename($path),
        'Path' => $path,
        'Method' => strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')),
        'HTTP Status' => http_response_code() ?: 200,
    ]);
});

/**
 * Generate clean URL slugs from text
 */
function slugify($text) {
    // replace non letter or digits by -
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    // remove unwanted characters
    $text = preg_replace('~[^-\w]+~', '', $text);
    // trim
    $text = trim($text, '-');
    // remove duplicate -
    $text = preg_replace('~-+~', '-', $text);
    // lowercase
    $text = strtolower($text);
    if (empty($text)) {
        return 'n-a';
    }
    return $text;
}
/**
 * Generate a unique random User ID in the format 'dai' + 4 alphanumeric characters/digits
 */
function generate_user_id($pdo) {
    do {
        $chars = '0123456789abcdefghijklmnopqrstuvwxyz';
        $random_suffix = '';
        for ($i = 0; $i < 4; $i++) {
            $random_suffix .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $id = 'dai' . $random_suffix;
        
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE id = ?");
        $stmt->execute([$id]);
        $exists = $stmt->fetchColumn() > 0;
    } while ($exists);
    return $id;
}

/**
 * Retrieve all project categories
 */
function get_project_categories($pdo) {
    try {
        $stmt = $pdo->query("SELECT * FROM project_categories ORDER BY name ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Retrieve all tech stacks
 */
function get_project_stacks($pdo) {
    try {
        $stmt = $pdo->query("SELECT * FROM project_stacks ORDER BY name ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Generate a printable standalone HTML invoice file for an order
 * Returns the absolute filepath on disk, or null on failure.
 */
function invoice_template_config(PDO $pdo): array {
    $defaults = [
        'brand_mode' => 'both', // 'both' | 'logo' | 'name'
        'logo_path' => '',
        'logo_width' => '110',
        'company_name' => 'DAMEOSAI',
        'tagline' => app_absolute_url(),
        'document_title_unpaid' => 'ORDER INVOICE',
        'document_title_paid' => 'PAYMENT RECEIPT',
        'invoice_prefix' => 'INV-',
        'currency_label' => 'Rs.',
        'support_email' => trim((string)($_ENV['SMTP_USER_SUPPORT'] ?? $_ENV['SMTP_USER'] ?? '')),
        'support_phone' => '',
        'address' => '',
        'tax_id' => '',
        'accent_color' => '#0066cc',
        'terms_note' => 'All digital orders are subject to license verification terms.',
        'footer_note' => 'Thank you for your purchase with Dameosai!',
        'footer_align' => 'left', // 'left' | 'center' | 'right'
        'footer_image_path' => '',
        'footer_image_width' => '90',
        'show_customer_email' => '1',
        'show_payment_ref' => '1',
        'show_category' => '1',
        'show_terms' => '1',
        'custom_html_enabled' => '0',
        'custom_html' => '',
    ];
    $allow_empty = ['logo_path', 'support_phone', 'address', 'tax_id', 'terms_note', 'footer_image_path', 'custom_html'];
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'invoice_template_config' LIMIT 1");
        $stmt->execute();
        $saved = json_decode((string)$stmt->fetchColumn(), true);
        if (is_array($saved)) {
            foreach ($defaults as $k => $v) {
                if (isset($saved[$k]) && (is_string($saved[$k]) || is_numeric($saved[$k]))) {
                    $val = trim((string)$saved[$k]);
                    if (in_array($k, $allow_empty, true) || $val !== '') {
                        $defaults[$k] = $val;
                    }
                }
            }
        }
    } catch (Throwable $e) {
        // Use defaults if setting is not yet saved
    }
    if (!in_array($defaults['brand_mode'], ['both', 'logo', 'name'], true)) {
        $defaults['brand_mode'] = 'both';
    }
    if (!in_array($defaults['footer_align'], ['left', 'center', 'right'], true)) {
        $defaults['footer_align'] = 'left';
    }
    $fiw = (int)$defaults['footer_image_width'];
    $defaults['footer_image_width'] = (string)max(40, min(240, $fiw > 0 ? $fiw : 90));
    $lw = (int)$defaults['logo_width'];
    $defaults['logo_width'] = (string)max(60, min(220, $lw > 0 ? $lw : 110));
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $defaults['accent_color'])) {
        $defaults['accent_color'] = '#0066cc';
    }
    foreach (['show_customer_email', 'show_payment_ref', 'show_category', 'show_terms', 'custom_html_enabled'] as $flag) {
        $defaults[$flag] = ($defaults[$flag] === '1') ? '1' : '0';
    }
    return $defaults;
}

function pdf_prepare_logo_jpeg(string $abs_path): ?array {
    if ($abs_path === '' || !is_file($abs_path)) return null;
    $info = @getimagesize($abs_path);
    if (!$info || empty($info[0]) || empty($info[1])) return null;
    $mime = strtolower((string)($info['mime'] ?? ''));
    if ($mime === 'image/jpeg' || $mime === 'image/jpg') {
        $bytes = @file_get_contents($abs_path);
        return ($bytes !== false && $bytes !== '') ? ['data' => $bytes, 'w' => (int)$info[0], 'h' => (int)$info[1]] : null;
    }
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
        return null;
    }
    $src = match ($mime) {
        'image/png' => function_exists('imagecreatefrompng') ? @imagecreatefrompng($abs_path) : false,
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($abs_path) : false,
        'image/gif' => function_exists('imagecreatefromgif') ? @imagecreatefromgif($abs_path) : false,
        default => false,
    };
    if (!$src) return null;
    $w = imagesx($src);
    $h = imagesy($src);
    $canvas = imagecreatetruecolor($w, $h);
    $white = imagecolorallocate($canvas, 255, 255, 255);
    imagefilledrectangle($canvas, 0, 0, $w, $h, $white);
    imagealphablending($canvas, true);
    imagecopy($canvas, $src, 0, 0, 0, 0, $w, $h);
    ob_start();
    imagejpeg($canvas, null, 92);
    $bytes = ob_get_clean();
    imagedestroy($src);
    imagedestroy($canvas);
    return ($bytes !== false && $bytes !== '') ? ['data' => $bytes, 'w' => $w, 'h' => $h] : null;
}

function format_order_payment_method_label(?string $payment_method): string {
    $pm = strtolower(trim((string)$payment_method));
    return match ($pm) {
        'gateway', 'rapid', 'rapid_gateway', 'rapidgateway' => 'Rapid Gateway',
        'alfa', 'alfalah', 'alfa_gateway', 'apg' => 'Alfa Payment Gateway (Bank Alfalah)',
        '', 'bank', 'bank_transfer' => 'Direct Bank Transfer',
        default => ucwords(str_replace(['_', '-'], ' ', $pm)),
    };
}

/**
 * Minimal zero-dependency PDF 1.4 writer for crisp A4 invoices/receipts.
 */
function pdf_escape_text(string $text): string {
    $ascii = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
    if ($ascii === false) {
        $ascii = preg_replace('/[^\x20-\x7E]/', ' ', $text) ?? '';
    }
    return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $ascii);
}

function generate_order_invoice_file($pdo, $order_identifier) {
    try {
        $stmt = $pdo->prepare("
            SELECT o.*, u.name as user_name, u.email as user_email
            FROM orders o
            LEFT JOIN users u ON o.user_id = u.id
            WHERE o.id = ? OR o.order_no = ?
            LIMIT 1
        ");
        $stmt->execute([$order_identifier, $order_identifier]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) return null;

        $items_stmt = $pdo->prepare("
            SELECT oi.*, s.title as product_title, s.category as product_category
            FROM order_items oi
            LEFT JOIN services s ON oi.service_id = s.id
            WHERE oi.order_id = ?
        ");
        $items_stmt->execute([$order['id']]);
        $items = $items_stmt->fetchAll(PDO::FETCH_ASSOC);

        $invoices_dir = rtrim(upload_subdir('invoices'), '/\\');
        if (!is_dir($invoices_dir)) {
            @mkdir($invoices_dir, 0755, true);
        }
        $safe_order_no = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$order['order_no']);
        $file_path = $invoices_dir . '/invoice_' . $safe_order_no . '.pdf';

        $status_raw = (string)($order['status'] ?? 'Pending');
        $status_lower = strtolower($status_raw);
        $is_paid = in_array($status_lower, ['approved', 'completed', 'paid'], true);
        $is_failed = in_array($status_lower, ['cancelled', 'rejected', 'payment failed'], true);

        // RGB colors (0..1)
        $accent_r = $is_paid ? '0.02' : ($is_failed ? '0.86' : '0.85');
        $accent_g = $is_paid ? '0.59' : ($is_failed ? '0.15' : '0.47');
        $accent_b = $is_paid ? '0.41' : ($is_failed ? '0.15' : '0.02');
        $payment_label = format_order_payment_method_label($order['payment_method'] ?? 'bank');
        $payment_ref = trim((string)($order['payment_reference'] ?? ''));
        $doc_title = $is_paid ? 'PAYMENT RECEIPT' : 'ORDER INVOICE';
        $inv_date = !empty($order['created_at']) ? date('d M Y, h:i A', strtotime((string)$order['created_at'])) : date('d M Y, h:i A');

        // Build PDF content stream (A4: 595 x 842 pt)
        $ops = [];
        $draw_text = static function (string $font, int $size, float $x, float $y, string $text, string $rgb = '0.06 0.09 0.16') use (&$ops): void {
            $ops[] = "BT {$rgb} rg /{$font} {$size} Tf 1 0 0 1 {$x} {$y} Tm (" . pdf_escape_text($text) . ") Tj ET";
        };
        $draw_rect = static function (float $x, float $y, float $w, float $h, string $fill_rgb) use (&$ops): void {
            $ops[] = "q {$fill_rgb} rg {$x} {$y} {$w} {$h} re f Q";
        };
        $draw_line = static function (float $x1, float $y1, float $x2, float $y2, string $stroke_rgb = '0.89 0.91 0.94', float $lw = 1.0) use (&$ops): void {
            $ops[] = "q {$stroke_rgb} RG {$lw} w {$x1} {$y1} m {$x2} {$y2} l S Q";
        };

        $inv_tpl = invoice_template_config($pdo);
        $brand_mode = $inv_tpl['brand_mode'];
        $doc_title = $is_paid ? $inv_tpl['document_title_paid'] : $inv_tpl['document_title_unpaid'];
        $order_cur_code = strtoupper(trim((string)($order['currency_code'] ?? '')));
        $order_cc_code = strtoupper(trim((string)($order['country_code'] ?? 'PK')));
        $currency_label = ($order_cur_code !== '' && strlen($order_cur_code) === 3)
            ? ($order_cur_code === 'PKR' ? 'Rs.' : $order_cur_code)
            : $inv_tpl['currency_label'];
        $pdf_decimals = in_array($order_cur_code ?: 'PKR', ['PKR', 'INR', 'JPY', 'KRW'], true) ? 0 : 2;
        $invoice_no = $inv_tpl['invoice_prefix'] . $safe_order_no;

        $hex = ltrim($inv_tpl['accent_color'], '#');
        $br = number_format(hexdec(substr($hex, 0, 2)) / 255, 2, '.', '');
        $bg = number_format(hexdec(substr($hex, 2, 2)) / 255, 2, '.', '');
        $bb = number_format(hexdec(substr($hex, 4, 2)) / 255, 2, '.', '');
        $brand_rgb = "{$br} {$bg} {$bb}";

        // Resolve logo for PDF embedding when brand_mode is 'logo' or 'both'
        $pdf_logo = null;
        if ($brand_mode === 'logo' || $brand_mode === 'both') {
            $logo_rel = trim((string)($inv_tpl['logo_path'] ?? ''));
            if ($logo_rel === '') {
                global $logo_path;
                $logo_rel = trim((string)($logo_path ?? ''));
            }
            if ($logo_rel !== '') {
                $logo_abs = resolve_upload_path($logo_rel, 'logo');
                if ($logo_abs !== null) {
                    $pdf_logo = pdf_prepare_logo_jpeg($logo_abs);
                }
            }
        }

        // Top accent bar
        $draw_rect(0, 830, 595, 12, $brand_rgb);

        // Header brand block (Logo only, Name only, or Both)
        $meta_y = 750;
        if ($pdf_logo !== null) {
            $lw = (float)max(60, min(180, (int)$inv_tpl['logo_width']));
            $lh = round($lw * ($pdf_logo['h'] / max(1, $pdf_logo['w'])), 2);
            if ($lh > 46) {
                $lh = 46;
                $lw = round($lh * ($pdf_logo['w'] / max(1, $pdf_logo['h'])), 2);
            }
            $logo_y = 808 - $lh;
            $ops[] = "q {$lw} 0 0 {$lh} 48 {$logo_y} cm /Im1 Do Q";
            if ($brand_mode === 'both') {
                $draw_text('F2', 20, 48 + $lw + 10, $logo_y + ($lh / 2) - 6, $inv_tpl['company_name'], '0.04 0.07 0.12');
            }
            $tagline_y = $logo_y - 14;
            $draw_text('F1', 10, 48, $tagline_y, $inv_tpl['tagline'] . '  |  ' . $doc_title, '0.39 0.45 0.55');
            $meta_y = $tagline_y - 14;
        } else {
            $draw_text('F2', 24, 48, 782, $inv_tpl['company_name'], '0.04 0.07 0.12');
            $draw_text('F1', 10, 48, 764, $inv_tpl['tagline'] . '  |  ' . $doc_title, '0.39 0.45 0.55');
            $meta_y = 750;
        }

        if ($inv_tpl['address'] !== '') {
            $draw_text('F1', 8, 48, $meta_y, substr($inv_tpl['address'], 0, 72), '0.45 0.50 0.58');
            $meta_y -= 11;
        }
        $tax_phone_line = [];
        if ($inv_tpl['tax_id'] !== '') $tax_phone_line[] = 'Tax / NTN: ' . $inv_tpl['tax_id'];
        if ($inv_tpl['support_phone'] !== '') $tax_phone_line[] = 'Phone: ' . $inv_tpl['support_phone'];
        if (!empty($tax_phone_line)) {
            $draw_text('F1', 8, 48, $meta_y, implode('  |  ', $tax_phone_line), '0.45 0.50 0.58');
        }

        // Status badge on right
        $badge_text = strtoupper($status_raw);
        $badge_w = max(84, strlen($badge_text) * 6.8 + 24);
        $badge_x = 547 - $badge_w;
        $draw_rect($badge_x, 774, $badge_w, 22, "{$accent_r} {$accent_g} {$accent_b}");
        $draw_text('F2', 9, $badge_x + 12, 782, $badge_text, '1 1 1');
        $draw_text('F2', 11, 380, 756, $invoice_no, '0.06 0.09 0.16');
        $draw_text('F1', 9, 380, 742, 'Date: ' . $inv_date, '0.39 0.45 0.55');

        $draw_line(48, 720, 547, 720, '0.89 0.91 0.94', 1.2);

        // Customer & Payment metadata
        $draw_text('F2', 8, 48, 698, 'CUSTOMER DETAILS', '0.58 0.64 0.72');
        $draw_text('F2', 11, 48, 682, (string)($order['user_name'] ?? 'Valued Customer'), '0.06 0.09 0.16');
        if ($inv_tpl['show_customer_email'] === '1') {
            $draw_text('F1', 10, 48, 667, (string)($order['user_email'] ?? ''), '0.28 0.33 0.41');
        }

        $draw_text('F2', 8, 320, 698, 'PAYMENT METHOD', '0.58 0.64 0.72');
        $draw_text('F2', 11, 320, 682, $payment_label, '0.06 0.09 0.16');
        $draw_text('F1', 10, 320, 667, 'Status: ' . $status_raw, '0.28 0.33 0.41');
        if ($inv_tpl['show_payment_ref'] === '1' && $payment_ref !== '') {
            $draw_text('F1', 9, 320, 653, 'Ref: ' . substr($payment_ref, 0, 40), '0.39 0.45 0.55');
        }

        // Table Header
        $table_y = 616;
        $draw_rect(48, $table_y - 6, 499, 24, '0.96 0.97 0.98');
        $draw_text('F2', 8, 58, $table_y + 3, 'ITEM DESCRIPTION', '0.39 0.45 0.55');
        $draw_text('F2', 8, 325, $table_y + 3, 'QTY', '0.39 0.45 0.55');
        $draw_text('F2', 8, 385, $table_y + 3, 'UNIT PRICE', '0.39 0.45 0.55');
        $draw_text('F2', 8, 478, $table_y + 3, 'TOTAL', '0.39 0.45 0.55');
        $draw_line(48, $table_y - 6, 547, $table_y - 6, '0.82 0.85 0.89', 1.0);

        $y = $table_y - 28;
        foreach ($items as $item) {
            if ($y < 190) break;
            $title = (string)($item['product_title'] ?? 'Product');
            if (strlen($title) > 44) $title = substr($title, 0, 41) . '...';
            $cat = (string)($item['product_category'] ?? 'Digital');
            $qty = max(1, (int)($item['quantity'] ?? 1));
            $unit_price = (float)($item['price'] ?? 0);
            $line_total = $unit_price * $qty;

            $draw_text('F2', 10, 58, $y, $title, '0.09 0.12 0.18');
            if ($inv_tpl['show_category'] === '1') {
                $draw_text('F1', 8, 58, $y - 12, 'Category: ' . $cat, '0.45 0.50 0.58');
            }
            $draw_text('F1', 10, 330, $y - 2, (string)$qty, '0.28 0.33 0.41');
            $draw_text('F1', 10, 385, $y - 2, $currency_label . ' ' . number_format($unit_price, $pdf_decimals), '0.28 0.33 0.41');
            $draw_text('F2', 10, 470, $y - 2, $currency_label . ' ' . number_format($line_total, $pdf_decimals), '0.06 0.09 0.16');
            $draw_line(48, $y - 22, 547, $y - 22, '0.92 0.94 0.96', 0.8);
            $y -= 36;
        }

        // Totals Block
        $totals_y = max($y - 20, 145);
        $subtotal = (float)($order['subtotal'] ?? $order['grand_total']);
        $discount = (float)($order['discount'] ?? 0);
        $grand_total = (float)($order['grand_total'] ?? 0);

        $draw_text('F1', 10, 355, $totals_y, 'Subtotal:', '0.39 0.45 0.55');
        $draw_text('F1', 10, 465, $totals_y, $currency_label . ' ' . number_format($subtotal, $pdf_decimals), '0.20 0.25 0.33');
        $totals_y -= 18;

        if ($discount > 0) {
            $draw_text('F1', 10, 355, $totals_y, 'Discount:', '0.88 0.11 0.28');
            $draw_text('F1', 10, 465, $totals_y, '-' . $currency_label . ' ' . number_format($discount, $pdf_decimals), '0.88 0.11 0.28');
            $totals_y -= 18;
        }

        $inv_tax_amt = (float)($order['tax_amount'] ?? 0);
        if ($inv_tax_amt > 0) {
            $inv_tax_lbl = trim((string)($order['tax_name'] ?? 'Tax')) . ' (' . rtrim(rtrim(number_format((float)($order['tax_rate'] ?? 0), 2, '.', ''), '0'), '.') . '%):';
            $draw_text('F1', 10, 355, $totals_y, $inv_tax_lbl, '0.39 0.45 0.55');
            $draw_text('F1', 10, 465, $totals_y, $currency_label . ' ' . number_format($inv_tax_amt, $pdf_decimals), '0.20 0.25 0.33');
            $totals_y -= 18;
        }

        $draw_line(350, $totals_y + 10, 547, $totals_y + 10, '0.82 0.85 0.89', 1.2);
        $total_label = $is_paid ? 'Amount Paid:' : 'Grand Total:';
        $draw_text('F2', 12, 355, $totals_y - 6, $total_label, '0.06 0.09 0.16');
        $draw_text('F2', 12, 465, $totals_y - 6, $currency_label . ' ' . number_format($grand_total, $pdf_decimals), $is_paid ? '0.02 0.59 0.41' : '0.00 0.40 0.80');
        $draw_text('F1', 8, 355, $totals_y - 20, 'Region: ' . $order_cc_code . ' | Currency: ' . ($order_cur_code ?: 'PKR'), '0.45 0.50 0.58');

        // Optional Terms Note
        if ($inv_tpl['show_terms'] === '1' && $inv_tpl['terms_note'] !== '') {
            $draw_text('F2', 7, 48, 102, 'TERMS & NOTES', '0.58 0.64 0.72');
            $draw_text('F1', 8, 48, 90, substr($inv_tpl['terms_note'], 0, 110), '0.45 0.50 0.58');
        }

        // Footer (supports optional embedded image & left/center/right alignment)
        $draw_line(48, 92, 547, 92, '0.91 0.93 0.96', 0.8);
        $footer_align = $inv_tpl['footer_align'];
        $pdf_footer_img = null;
        if (!empty($inv_tpl['footer_image_path'])) {
            $fi_abs = resolve_upload_path($inv_tpl['footer_image_path'], 'logo');
            if ($fi_abs !== null) {
                $pdf_footer_img = pdf_prepare_logo_jpeg($fi_abs);
            }
        }
        $draw_aligned_text = static function (string $font, int $size, string $text, float $y, string $rgb, string $align) use ($draw_text): void {
            $est_w = strlen($text) * ($size * 0.50);
            $x = match ($align) {
                'center' => max(48.0, (595.0 - $est_w) / 2.0),
                'right' => max(48.0, 547.0 - $est_w),
                default => 48.0,
            };
            $draw_text($font, $size, $x, $y, $text, $rgb);
        };
        if ($pdf_footer_img !== null) {
            $fw = (float)max(40, min(200, (int)$inv_tpl['footer_image_width']));
            $fh = round($fw * ($pdf_footer_img['h'] / max(1, $pdf_footer_img['w'])), 2);
            if ($fh > 36) {
                $fh = 36;
                $fw = round($fh * ($pdf_footer_img['w'] / max(1, $pdf_footer_img['h'])), 2);
            }
            $fx = match ($footer_align) {
                'center' => round((595.0 - $fw) / 2.0, 2),
                'right' => round(547.0 - $fw, 2),
                default => 48.0,
            };
            $ops[] = "q {$fw} 0 0 {$fh} {$fx} 54 cm /Im2 Do Q";
            $draw_aligned_text('F1', 9, $inv_tpl['footer_note'], 40, '0.45 0.50 0.58', $footer_align);
            $contact_line = 'For support or inquiries, contact ' . $inv_tpl['support_email'];
            if ($inv_tpl['support_phone'] !== '') {
                $contact_line .= '  |  ' . $inv_tpl['support_phone'];
            }
            $draw_aligned_text('F1', 8, $contact_line, 28, '0.58 0.64 0.72', $footer_align);
        } else {
            $draw_aligned_text('F1', 9, $inv_tpl['footer_note'], 68, '0.45 0.50 0.58', $footer_align);
            $contact_line = 'For support or inquiries, contact ' . $inv_tpl['support_email'];
            if ($inv_tpl['support_phone'] !== '') {
                $contact_line .= '  |  ' . $inv_tpl['support_phone'];
            }
            $draw_aligned_text('F1', 8, $contact_line, 54, '0.58 0.64 0.72', $footer_align);
        }

        $stream = implode("\n", $ops);
        $xobj_entries = [];
        $next_obj = 7;
        $objects = [];
        if ($pdf_logo !== null) {
            $logo_obj = $next_obj++;
            $img_data = $pdf_logo['data'];
            $xobj_entries[] = "/Im1 {$logo_obj} 0 R";
            $objects[$logo_obj] = "{$logo_obj} 0 obj\n<< /Type /XObject /Subtype /Image /Width {$pdf_logo['w']} /Height {$pdf_logo['h']} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($img_data) . " >>\nstream\n{$img_data}\nendstream\nendobj\n";
        }
        if ($pdf_footer_img !== null) {
            $fimg_obj = $next_obj++;
            $fimg_data = $pdf_footer_img['data'];
            $xobj_entries[] = "/Im2 {$fimg_obj} 0 R";
            $objects[$fimg_obj] = "{$fimg_obj} 0 obj\n<< /Type /XObject /Subtype /Image /Width {$pdf_footer_img['w']} /Height {$pdf_footer_img['h']} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($fimg_data) . " >>\nstream\n{$fimg_data}\nendstream\nendobj\n";
        }
        $xobj_resource = !empty($xobj_entries) ? ' /XObject << ' . implode(' ', $xobj_entries) . ' >>' : '';
        $base_objects = [
            1 => "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            2 => "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
            3 => "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >>{$xobj_resource} >> /Contents 6 0 R >>\nendobj\n",
            4 => "4 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
            5 => "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>\nendobj\n",
            6 => "6 0 obj\n<< /Length " . strlen($stream) . " >>\nstream\n{$stream}\nendstream\nendobj\n",
        ];
        $objects = $base_objects + $objects;
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];
        foreach ($objects as $num => $obj) {
            $offsets[$num] = strlen($pdf);
            $pdf .= $obj;
        }
        $xref_offset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref_offset}\n%%EOF";

        file_put_contents($file_path, $pdf);
        return $file_path;
    } catch (Throwable $e) {
        error_log('Invoice PDF generation failed: ' . $e->getMessage());
        return null;
    }
}

// 11. Load Global Settings Array & Maintenance Mode Redirect Check
try {
    $settings_stmt = admin_db()->query("SELECT setting_key, setting_value FROM settings");
    $global_settings = $settings_stmt->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (Throwable $e) {
    $global_settings = [];
}

// Auto-ensure locale, multi-currency, tax, and discount_start_time columns exist (runs once per session)
if ($activePortal === 'dameosai' && isset($pdo) && $pdo instanceof PDO) {
    ensure_locale_currency_schema($pdo);
}

$db_maintenance = $global_settings['maintenance_mode'] ?? '0';

if ($activePortal === 'dameosai' && $db_maintenance === '1') {
    $is_admin_user = ($current_user && ($current_user['role'] ?? '') === 'admin');
    $request_uri = $_SERVER['SCRIPT_NAME'] ?? '';
    
    $is_maintenance_page = (strpos($request_uri, 'maintenance.php') !== false);
    $is_admin_area = (strpos($request_uri, '/admin/') !== false);
    $is_auth_area = (strpos($request_uri, '/auth/') !== false);
    $is_asset = (strpos($request_uri, '/assets/') !== false);

    if (!$is_admin_user && !$is_maintenance_page && !$is_admin_area && !$is_auth_area && !$is_asset) {
        header('Location: ' . app_base_url() . 'maintenance');
        exit;
    }
}
    /* === END DAMEOSAI RUNTIME === */
} elseif ($activePortal === 'lms') {
    /* === BEGIN LMS RUNTIME === */
/**
 * DameosAI LMS - Production Configuration & Shared Database Bootstrap
 *
 * Uses the single shared DameosAI .env file (hosting or parent htdocs),
 * connects to the shared DameosAI MySQL database (`DAI_DB_*`), and
 * stores LMS-specific tables under the `lms_` prefix so existing DameosAI
 * tables (`users`, `user_sessions`, `learning_applications`, etc.) remain intact.
 */


define('LMS_CONFIG_LOADED', true);
define('LMS_ROOT', dirname(__DIR__));

date_default_timezone_set('Asia/Karachi');
@header_remove('X-Powered-By');
@header_remove('Server');

// =========================================================================
// Environment Loading (Shared DameosAI .env)
// =========================================================================
$runtimeEnv = getenv();
if (is_array($runtimeEnv)) {
    foreach ($runtimeEnv as $name => $value) {
        if (is_string($name) && !array_key_exists($name, $_ENV)) {
            $_ENV[$name] = (string) $value;
        }
    }
}
foreach ($_SERVER as $name => $value) {
    if (is_string($name) && (str_starts_with($name, 'SMTP_') || str_starts_with($name, 'DAI_DB_')) && !array_key_exists($name, $_ENV)) {
        $_ENV[$name] = (string) $value;
    }
}

function lms_load_env(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $line = (string) preg_replace('/^\xEF\xBB\xBF/', '', $line);
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if ($value !== '' && (
            (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, "'") && str_ends_with($value, "'"))
        )) {
            $value = substr($value, 1, -1);
        }
        if ($key !== '' && !array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $value;
            putenv("{$key}={$value}");
        }
    }
}

function env(string $key, ?string $default = null): ?string
{
    if (array_key_exists($key, $_ENV)) {
        return (string) $_ENV[$key];
    }
    $val = getenv($key);
    return $val === false ? $default : (string) $val;
}

$prodEnvPath = '/home/sites/31a/f/ff536b85a5/.env';
$envCandidates = array_filter([
    trim((string) ($_ENV['DAMEOSAI_ENV_PATH'] ?? '')),
    $prodEnvPath,
    dirname(LMS_ROOT) . DIRECTORY_SEPARATOR . '.env',
    LMS_ROOT . DIRECTORY_SEPARATOR . '.env',
], static fn(string $p): bool => $p !== '');

foreach ($envCandidates as $candidate) {
    if (is_file($candidate) && is_readable($candidate)) {
        lms_load_env($candidate);
        define('LMS_ENV_PATH', $candidate);
        break;
    }
}
if (!defined('LMS_ENV_PATH')) {
    define('LMS_ENV_PATH', '');
}

define('APP_NAME', env('LMS_APP_NAME', env('APP_NAME', 'DameosAI LMS')));
define('APP_ENV', env('APP_ENV', 'production'));
define('APP_DEBUG', filter_var(env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN));
define('AUTO_MIGRATE', filter_var(env('LMS_AUTO_MIGRATE', 'true'), FILTER_VALIDATE_BOOLEAN));

// All LMS uploads live outside public web root in /home/sites/31a/f/ff536b85a5/uploads/lms
$uploadDir = rtrim(trim((string) env('LMS_UPLOAD_DIR', '/home/sites/31a/f/ff536b85a5/uploads/lms')), '/\\');
define('UPLOAD_ROOT', $uploadDir);
$lmsUploadFolders = [
    'logo',
    'profile-images',
    'course-thumbnails',
    'course-content/videos',
    'course-content/documents',
    'course-content/presentations',
    'course-content/resources',
    'assignments/attachments',
    'assignments/submissions',
    'quizzes/attachments',
    'certificates',
    'temporary',
];
if (is_dir(dirname(UPLOAD_ROOT)) && is_writable(dirname(UPLOAD_ROOT))) {
    foreach ($lmsUploadFolders as $sub) {
        $dirPath = UPLOAD_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $sub);
        if (!is_dir($dirPath)) {
            @mkdir($dirPath, 0750, true);
        }
    }
}

define('LMS_JWT_COOKIE', env('LMS_JWT_COOKIE', 'dameosai_lms_jwt'));
define('DAMEOSAI_JWT_COOKIE', 'dameosai_jwt');
define('JWT_SECRET', (string) env('JWT_SECRET', ''));
define('JWT_EXPIRATION', max(300, (int) env('JWT_EXPIRATION', '86400')));

// Centralized role-based logging outside public directory (`lms_auth.log`, `lms_admin.log`, `lms_teacher.log`, `lms_student.log`)
$centralLogDir = rtrim(trim((string) env('DAMEOSAI_LOG_DIR', '/home/sites/31a/f/ff536b85a5/logs')), '/\\');
if (!is_dir($centralLogDir)) {
    @mkdir($centralLogDir, 0750, true);
}
define('LMS_LOG_DIR', $centralLogDir);

$scriptPathForLog = strtolower((string) (parse_url((string) ($_SERVER['SCRIPT_NAME'] ?? ''), PHP_URL_PATH) ?: ''));
$lmsLogChannel = str_contains($scriptPathForLog, '/auth/') ? 'auth'
    : (str_contains($scriptPathForLog, '/admin/') ? 'admin'
    : (str_contains($scriptPathForLog, '/teacher/') ? 'teacher'
    : (str_contains($scriptPathForLog, '/student/') ? 'student' : 'system')));
define('LMS_LOG_FILE', LMS_LOG_DIR . DIRECTORY_SEPARATOR . "lms_{$lmsLogChannel}.log");

if (is_dir(LMS_LOG_DIR) && is_writable(LMS_LOG_DIR)) {
    ini_set('error_log', LMS_LOG_FILE);
}

function lms_log(string $channel, string $message, array $context = []): void
{
    $allowed = ['auth', 'admin', 'teacher', 'student', 'system'];
    $safeChannel = in_array($channel, $allowed, true) ? $channel : 'system';
    if (!is_dir(LMS_LOG_DIR) || !is_writable(LMS_LOG_DIR)) {
        error_log("[lms_{$safeChannel}] {$message}");
        return;
    }
    $ip = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? 'cli');
    $ctx = $context !== [] ? ' ' . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';
    $line = sprintf("[%s] [%s] [ip:%s] %s%s\n", date('Y-m-d H:i:s'), $safeChannel, $ip, $message, $ctx);
    @file_put_contents(LMS_LOG_DIR . DIRECTORY_SEPARATOR . "lms_{$safeChannel}.log", $line, FILE_APPEND | LOCK_EX);
}

// Detect base URL from LMS_SITE_URL (with fallback to LMS_APP_URL / request host)
$configuredBase = rtrim((string) env('LMS_SITE_URL', env('LMS_APP_URL', '')), '/');
define('LMS_SITE_URL', $configuredBase !== '' ? $configuredBase : 'https://lms.dameosai.com');
if ($configuredBase !== '') {
    define('APP_URL', $configuredBase);
    define('APP_BASE_PATH', rtrim((string) (parse_url($configuredBase, PHP_URL_PATH) ?? ''), '/'));
} else {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    $scheme = $isHttps ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? parse_url(LMS_SITE_URL, PHP_URL_HOST) ?? '');
    $scriptDir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')));
    $basePath = rtrim((string) preg_replace('#/(auth|admin|teacher|student)(/.*)?$#', '', $scriptDir), '/');
    define('APP_BASE_PATH', $basePath);
    define('APP_URL', "{$scheme}://{$host}{$basePath}");
}

error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

// =========================================================================
// Security Headers & Session Initialization
// =========================================================================
$isSecureConn = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
define('IS_SECURE_CONN', $isSecureConn);

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if (IS_SECURE_CONN) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    dameos_start_session();
}

// =========================================================================
// Dual Database Connections (both share DB_PORT from shared .env)
//   - dai_db(): DameosAI main database (`DAI_DB_*`) for users/sessions/resets
//   - db():     Dedicated LMS database (`LMS_DB_*`) for all `lms_*` tables
// =========================================================================
function lms_connect_pdo(string $prefix, string $label): PDO
{
    $key = strtoupper(trim($prefix)) === 'LMS_DB' ? 'lms' : 'dai';
    return get_db_connection($key);
}

function lms_ensure_dai_users_schema(PDO $pdo): void
{
    // Schema managed via SQL files in md/database/ (no runtime DDL).
}

if (!function_exists('dai_db')) {
    function dai_db(): PDO
    {
        return get_db_connection('dai');
    }
}

if (!function_exists('db')) {
    function db(): PDO
    {
        return lms_db();
    }
}

// =========================================================================
// LMS Schema Bootstrap (ONLY `lms_*` tables; never alters DameosAI tables)
// User IDs are VARCHAR(20) to match DameosAI `users.id`.
// =========================================================================
function lms_ensure_schema(PDO $pdo): void
{
    // Schema managed via SQL files in md/database/ (no runtime DDL).
}
    /* === END LMS RUNTIME === */

    /* === BEGIN LMS HELPERS === */
/**
 * DameosAI LMS - Shared Application, Security, Hex JWT & PHPMailer Helpers
 */

// =========================================================================
// Output Escaping & URLs
// =========================================================================
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    $base = APP_BASE_PATH;
    if ($clean === '') {
        return $base !== '' ? $base . '/' : '/';
    }
    return ($base !== '' ? $base : '') . '/' . $clean;
}

function redirect(string $path): never
{
    $target = str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '/')
        ? $path
        : url($path);
    header('Location: ' . $target);
    exit;
}

// =========================================================================
// Password Hashing (Mandatory Bcrypt per LMS policy)
// =========================================================================
function hash_password_secure(string $password): string
{
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

function password_needs_bcrypt_rehash(string $hash): bool
{
    return password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => 12]);
}

// =========================================================================
// CSRF Protection
// =========================================================================
function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    $submitted = (string) ($_POST['_csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $expected = (string) ($_SESSION['_csrf_token'] ?? '');
    return $expected !== '' && $submitted !== '' && hash_equals($expected, $submitted);
}

function require_csrf(): void
{
    if (!verify_csrf()) {
        flash('danger', 'Your session token expired. Please try again.');
        redirect($_SERVER['HTTP_REFERER'] ?? url('auth/login.php'));
    }
}

// =========================================================================
// Flash Messages
// =========================================================================
function flash(string $type, string $message): void
{
    $_SESSION['_flashes'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $flashes = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);
    return is_array($flashes) ? $flashes : [];
}

// =========================================================================
// Hexadecimal JWT Helpers (shared JWT_SECRET with DameosAI)
// =========================================================================
function base64url_encode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64url_decode(string $data): string
{
    $decoded = base64_decode(strtr($data, '-_', '+/'), true);
    return $decoded === false ? '' : $decoded;
}

function jwt_to_hex(string $jwt): string
{
    return bin2hex($jwt);
}

function hex_to_jwt(string $hex): ?string
{
    $clean = trim($hex);
    if ($clean === '' || (strlen($clean) % 2) !== 0 || !ctype_xdigit($clean)) {
        return null;
    }
    $raw = hex2bin($clean);
    return $raw === false ? null : $raw;
}

function generate_jwt_hex(array $payload): string
{
    if (JWT_SECRET === '') {
        throw new RuntimeException('JWT_SECRET is not configured in the shared .env file.');
    }
    $header = base64url_encode((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $body = base64url_encode((string) json_encode($payload));
    $sig = base64url_encode(hash_hmac('sha256', "{$header}.{$body}", JWT_SECRET, true));
    return jwt_to_hex("{$header}.{$body}.{$sig}");
}

function verify_jwt_hex(?string $token): ?array
{
    if (!$token || JWT_SECRET === '') {
        return null;
    }

    // Accept hex-encoded JWT (primary) or standard dot-separated JWT (SSO compatibility)
    $jwt = str_contains($token, '.') ? $token : hex_to_jwt($token);
    if ($jwt === null || substr_count($jwt, '.') !== 2) {
        return null;
    }

    [$header, $payload, $signature] = explode('.', $jwt, 3);
    $headerJson = json_decode(base64url_decode($header), true);
    if (!is_array($headerJson) || ($headerJson['alg'] ?? '') !== 'HS256') {
        return null;
    }

    $expected = base64url_encode(hash_hmac('sha256', "{$header}.{$payload}", JWT_SECRET, true));
    if (!hash_equals($expected, $signature)) {
        return null;
    }

    $decoded = json_decode(base64url_decode($payload), true);
    if (!is_array($decoded) || empty($decoded['id'])) {
        return null;
    }
    if (!isset($decoded['exp']) || !is_numeric($decoded['exp']) || (int) $decoded['exp'] < time()) {
        return null;
    }
    return $decoded;
}

function set_jwt_hex_cookie(string $hexJwt, int $expiresAt): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    setcookie(LMS_JWT_COOKIE, $hexJwt, [
        'expires' => $expiresAt,
        'path' => '/',
        'domain' => dameos_session_cookie_domain(),
        'secure' => IS_SECURE_CONN,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function clear_jwt_cookie(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    $opts = [
        'expires' => time() - 3600,
        'path' => '/',
        'domain' => dameos_session_cookie_domain(),
        'secure' => IS_SECURE_CONN,
        'httponly' => true,
        'samesite' => 'Lax',
    ];
    setcookie(LMS_JWT_COOKIE, '', $opts);
    setcookie(DAMEOSAI_JWT_COOKIE, '', $opts);
    setcookie('dameosai_jwt_token', '', $opts);
}

function client_ip_address(): string
{
    $ip = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
    return substr(trim($ip), 0, 45);
}

// =========================================================================
// Shared DameosAI Authentication & LMS Role Resolution (Dual DB Safe)
// =========================================================================
function fetch_users_map(array $userIds): array
{
    $ids = array_values(array_unique(array_filter(array_map('strval', $userIds), static fn(string $id): bool => $id !== '')));
    if ($ids === []) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = auth_db()->prepare(
        "SELECT id, name, first_name, last_name, email, phone, role AS site_role, platform, status, profile_image AS avatar, company_name, created_at
         FROM users WHERE id IN ({$placeholders})"
    );
    $stmt->execute($ids);
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[(string) $row['id']] = $row;
    }
    return $map;
}

function fetch_lms_roles_map(): array
{
    $rows = db()->query('SELECT user_id, lms_role, platform, bio FROM lms_user_roles')->fetchAll();
    $map = [];
    foreach ($rows as $row) {
        $map[(string) $row['user_id']] = $row;
    }
    return $map;
}

function resolve_lms_role(PDO $lmsPdo, array $userRow): string
{
    $siteRole = strtolower(trim((string) ($userRow['role'] ?? $userRow['site_role'] ?? 'user')));
    if (in_array($siteRole, ['admin', 'teacher', 'student'], true)) {
        return $siteRole;
    }
    $stmt = $lmsPdo->prepare('SELECT lms_role FROM lms_user_roles WHERE user_id = ? LIMIT 1');
    $stmt->execute([(string) $userRow['id']]);
    $mapped = $stmt->fetchColumn();
    if (in_array($mapped, ['admin', 'teacher', 'student'], true)) {
        return (string) $mapped;
    }
    return 'student';
}

function load_user_by_id(PDO $lmsPdo, string $userId): ?array
{
    $stmt = auth_db()->prepare(
        'SELECT id, username, name, first_name, last_name, email, phone,
                role AS site_role, platform, status, profile_image, profile_image AS avatar,
                company_name, created_at
         FROM users WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if (!$user || strtolower((string) ($user['status'] ?? 'active')) !== 'active') {
        return null;
    }

    $rStmt = $lmsPdo->prepare('SELECT lms_role, platform, bio FROM lms_user_roles WHERE user_id = ? LIMIT 1');
    $rStmt->execute([$userId]);
    $roleRow = $rStmt->fetch() ?: ['lms_role' => null, 'platform' => null, 'bio' => null];

    $siteRole = strtolower(trim((string) $user['site_role']));
    $user['lms_role'] = $roleRow['lms_role'];
    $user['bio'] = $roleRow['bio'];
    $user['role'] = in_array($siteRole, ['admin', 'teacher', 'student'], true)
        ? $siteRole
        : (in_array($roleRow['lms_role'] ?? '', ['admin', 'teacher', 'student'], true) ? $roleRow['lms_role'] : 'student');
    $user['platform'] = $user['role'] === 'admin'
        ? 'all'
        : ((string) ($user['platform'] ?: ($roleRow['platform'] ?: 'lms')));
    return $user;
}

function current_user(): ?array
{
    static $cached = null;
    static $loaded = false;
    if ($loaded) {
        return $cached;
    }
    $loaded = true;

    try {
        $daiPdo = auth_db();
        $lmsPdo = db();
        $userId = (string) ($_SESSION['user_id'] ?? ($_SESSION['auth_user_id'] ?? ''));

        if ($userId === '') {
            $cookieToken = $_COOKIE[LMS_JWT_COOKIE]
                ?? $_COOKIE[DAMEOSAI_JWT_COOKIE]
                ?? $_COOKIE['dameosai_jwt_token']
                ?? null;
            if (is_string($cookieToken) && $cookieToken !== '') {
                $decoded = function_exists('dameos_jwt_decode') ? dameos_jwt_decode($cookieToken) : null;
                if (!$decoded) {
                    $decoded = verify_jwt_hex($cookieToken);
                }
                if (is_array($decoded) && !empty($decoded['id']) && !empty($decoded['session_token'])) {
                    $tok  = (string) $decoded['session_token'];
                    $sess = $daiPdo->prepare('SELECT id FROM user_sessions WHERE (session_token = ? OR session_token = ?) AND user_id = ? LIMIT 1');
                    $sess->execute([$tok, hash('sha256', $tok), (string) $decoded['id']]);
                    if ($sess->fetch()) {
                        $daiPdo->prepare('UPDATE user_sessions SET last_active = CURRENT_TIMESTAMP WHERE session_token = ? OR session_token = ?')
                            ->execute([$tok, hash('sha256', $tok)]);
                        $userId = (string) $decoded['id'];
                        $_SESSION['user_id'] = $userId;
                        $_SESSION['auth_user_id'] = $userId;
                        $_SESSION['session_token'] = $tok;
                    } else {
                        clear_jwt_cookie();
                    }
                } else {
                    clear_jwt_cookie();
                }
            }
        }

        if ($userId === '') {
            return null;
        }

        $user = load_user_by_id($lmsPdo, $userId);
        if (!$user) {
            logout_user();
            return null;
        }

        $_SESSION['user_role'] = (string) $user['role'];
        $_SESSION['user_name'] = (string) $user['name'];
        $cached = $user;
        return $cached;
    } catch (Throwable $e) {
        lms_log('auth', 'current_user error', ['error' => $e->getMessage()]);
        return null;
    }
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function login_user(array $user, bool $remember = false): void
{
    $daiPdo = auth_db();
    $lmsPdo = db();
    session_regenerate_id(true);
    $uid = (string) $user['id'];
    $lmsRole = resolve_lms_role($lmsPdo, $user);

    $_SESSION['user_id'] = $uid;
    $_SESSION['user_role'] = $lmsRole;
    $_SESSION['user_name'] = (string) $user['name'];

    $sessionToken = bin2hex(random_bytes(32));
    $_SESSION['session_token'] = $sessionToken;

    $ip = client_ip_address();
    $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    try {
        $daiPdo->prepare(
            'INSERT INTO user_sessions (user_id, session_token, ip_address, user_agent, device_info) VALUES (?, ?, ?, ?, ?)'
        )->execute([$uid, $sessionToken, $ip, $ua, 'DameosAI LMS']);
    } catch (Throwable $e) {
        lms_log('auth', 'session record insert failed', ['error' => $e->getMessage()]);
    }

    if (JWT_SECRET !== '') {
        $ttl = $remember ? max(JWT_EXPIRATION, 604800) : JWT_EXPIRATION;
        $exp = time() + $ttl;
        $hexJwt = generate_jwt_hex([
            'id' => $uid,
            'email' => (string) ($user['email'] ?? ''),
            'name' => (string) ($user['name'] ?? ''),
            'role' => $lmsRole,
            'session_token' => $sessionToken,
            'iat' => time(),
            'exp' => $exp,
        ]);
        set_jwt_hex_cookie($hexJwt, $exp);
    }
    lms_log('auth', 'User login succeeded', ['user_id' => $uid, 'role' => $lmsRole]);
}

function logout_user(): void
{
    try {
        $daiPdo = auth_db();
        $sessionToken = (string) ($_SESSION['session_token'] ?? '');
        if ($sessionToken === '') {
            $cookieToken = $_COOKIE[LMS_JWT_COOKIE] ?? $_COOKIE[DAMEOSAI_JWT_COOKIE] ?? $_COOKIE['dameosai_jwt_token'] ?? null;
            if (is_string($cookieToken)) {
                $decoded = verify_jwt_hex($cookieToken);
                if ($decoded && !empty($decoded['session_token'])) {
                    $sessionToken = (string) $decoded['session_token'];
                }
            }
        }
        if ($sessionToken !== '') {
            $daiPdo->prepare('DELETE FROM user_sessions WHERE session_token = ?')->execute([$sessionToken]);
        }
        if (!empty($_SESSION['user_id'])) {
            lms_log('auth', 'User logout', ['user_id' => (string) $_SESSION['user_id']]);
        }
    } catch (Throwable $e) {
        lms_log('auth', 'logout revocation failed', ['error' => $e->getMessage()]);
    }

    clear_jwt_cookie();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function dashboard_url_for_role(string $role): string
{
    return match ($role) {
        'admin' => url('admin/dashboard.php'),
        'teacher' => url('teacher/dashboard.php'),
        default => url('student/dashboard.php'),
    };
}

function require_auth(): array
{
    $user = current_user();
    if ($user === null) {
        flash('warning', 'Please sign in to continue.');
        redirect('auth/login.php');
    }
    return $user;
}

function require_role(array|string $roles): array
{
    $user = require_auth();
    $allowed = is_array($roles) ? $roles : [$roles];
    if (!in_array($user['role'], $allowed, true)) {
        http_response_code(403);
        flash('danger', 'You do not have permission to access that page.');
        redirect(dashboard_url_for_role((string) $user['role']));
    }
    return $user;
}

function generate_user_id(PDO $pdo): string
{
    do {
        $id = 'DAI' . strtoupper(bin2hex(random_bytes(5)));
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id = ?');
        $stmt->execute([$id]);
    } while ((int) $stmt->fetchColumn() > 0);
    return $id;
}

// =========================================================================
// SMTP Email Sender (Reuses DameosAI PHPMailer & shared .env SMTP_*)
// =========================================================================
function lms_send_email(
    string $to,
    string $subject,
    string $htmlBody,
    ?string $fromEmail = null,
    string $fromName = 'DameosAI LMS',
    array $attachments = []
): bool {
    $candidates = array_filter([
        trim((string) env('PHPMAILER_PATH', '')),
        dirname(LMS_ROOT) . '/dameosai/db/PHPMailer/src',
        dirname(LMS_ROOT) . '/public_html/db/PHPMailer/src',
        LMS_ROOT . '/db/PHPMailer/src',
    ], static fn(string $p): bool => $p !== '');

    $mailerDir = '';
    foreach ($candidates as $dir) {
        if (is_file($dir . '/PHPMailer.php') && is_file($dir . '/SMTP.php') && is_file($dir . '/Exception.php')) {
            $mailerDir = $dir;
            break;
        }
    }

    if ($mailerDir === '') {
        error_log('LMS Mail Error: PHPMailer library not found.');
        return false;
    }

    require_once $mailerDir . '/Exception.php';
    require_once $mailerDir . '/PHPMailer.php';
    require_once $mailerDir . '/SMTP.php';

    $smtpHost = trim((string) env('SMTP_HOST', ''));
    $smtpPort = (int) env('SMTP_PORT', '587');
    $smtpSecure = strtolower(trim((string) env('SMTP_SECURE', 'tls')));
    $smtpUser = trim((string) env('SMTP_USER', ''));
    $smtpPass = (string) env('SMTP_PASS', '');

    if (strcasecmp($smtpHost, 'smtp.gmail.com') === 0) {
        $smtpPass = (string) preg_replace('/\s+/', '', $smtpPass);
    }

    if ($smtpHost === '' || $smtpUser === '' || $smtpPass === '') {
        error_log('LMS Mail Error: SMTP_HOST, SMTP_USER, or SMTP_PASS missing in shared .env.');
        return false;
    }

    $sender = trim((string) ($fromEmail ?: env('SMTP_USER_LEARNING', env('SMTP_USER_NO_REPLY', $smtpUser))));
    if (!filter_var($sender, FILTER_VALIDATE_EMAIL)) {
        $sender = $smtpUser;
    }

    try {
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $smtpHost;
        $mail->SMTPAuth = true;
        $mail->Username = $smtpUser;
        $mail->Password = $smtpPass;
        $mail->SMTPSecure = in_array($smtpSecure, ['tls', 'starttls'], true)
            ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS
            : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port = $smtpPort;
        $mail->CharSet = 'UTF-8';
        $mail->SMTPDebug = 0;

        $mail->setFrom($sender, $fromName);
        $mail->Sender = $smtpUser;
        $mail->addAddress($to);
        $mail->addReplyTo($sender, $fromName);

        foreach ($attachments as $filePath) {
            if (is_file($filePath)) {
                $mail->addAttachment($filePath);
            }
        }

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;
        $mail->AltBody = strip_tags($htmlBody);

        return $mail->send();
    } catch (Throwable $e) {
        error_log('LMS Mail Error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Send authentication-related emails strictly from the NO-REPLY mailbox.
 */
function lms_send_auth_email(string $to, string $subject, string $htmlBody): bool
{
    $noReply = trim((string) env('SMTP_USER_NO_REPLY', ''));
    return lms_send_email($to, $subject, $htmlBody, $noReply !== '' ? $noReply : null, 'DameosAI Security');
}

/**
 * Send all LMS notifications/updates strictly from the LEARN mailbox.
 */
function lms_send_notification_email(string $to, string $subject, string $htmlBody, array $attachments = []): bool
{
    $learn = trim((string) env('SMTP_USER_LEARNING', ''));
    return lms_send_email($to, $subject, $htmlBody, $learn !== '' ? $learn : null, 'DameosAI Learning', $attachments);
}

// =========================================================================
// DameosAI Learning Portal Sync (reads `learning_programs` / `learning_applications` from `lms_db()`, `users` from `auth_db()`)
// =========================================================================
function fetch_dai_learning_programs(): array
{
    try {
        return lms_db()->query('SELECT * FROM learning_programs ORDER BY created_at DESC')->fetchAll();
    } catch (Throwable $e) {
        lms_log('system', 'Failed to fetch learning_programs from LMS DB', ['error' => $e->getMessage()]);
        return [];
    }
}

function fetch_dai_learning_applications(?string $status = null): array
{
    try {
        $sql = 'SELECT a.*, p.title AS program_title, p.description AS program_description, p.duration AS program_duration, p.image AS program_image
                FROM learning_applications a
                LEFT JOIN learning_programs p ON p.id = a.program_id';
        $params = [];
        if ($status !== null && $status !== '') {
            $sql .= ' WHERE a.status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY a.created_at DESC';
        $stmt = lms_db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        lms_log('system', 'Failed to fetch learning_applications from LMS DB', ['error' => $e->getMessage()]);
        return [];
    }
}

function sync_learning_application_to_lms(array $app, bool $sendEmail = false): array
{
    $daiPdo = auth_db();
    $lmsPdo = lms_db();

    $email = strtolower(trim((string) ($app['lms_email'] ?: $app['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Invalid email on learning application.'];
    }

    $name = trim((string) ($app['name'] ?? ''));
    $firstName = trim((string) ($app['first_name'] ?? ''));
    $lastName = trim((string) ($app['last_name'] ?? ''));
    if ($name === '') {
        $name = trim("{$firstName} {$lastName}") ?: $email;
    }
    if ($firstName === '') {
        $parts = preg_split('/\s+/', $name, 2) ?: [$name];
        $firstName = $parts[0];
        $lastName = $lastName !== '' ? $lastName : ($parts[1] ?? '');
    }

    $rawPass = (string) ($app['lms_password'] ?? '');
    if ($rawPass === '') {
        $rawPass = bin2hex(random_bytes(8));
    }
    $bcryptHash = hash_password_secure($rawPass);

    $existing = $daiPdo->prepare('SELECT id, password, role FROM users WHERE email = ? LIMIT 1');
    $existing->execute([$email]);
    $userRow = $existing->fetch();

    if ($userRow) {
        $userId = (string) $userRow['id'];
        // Always ensure non-empty password is bcrypt encrypted
        if (password_needs_bcrypt_rehash((string) $userRow['password'])) {
            $daiPdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([$bcryptHash, $userId]);
        }
        $existingRole = strtolower((string) ($userRow['role'] ?? 'user'));
        $newRole = $existingRole === 'admin' ? 'admin' : ($existingRole === 'teacher' ? 'teacher' : 'student');
        $newPlatform = $newRole === 'admin' ? 'all' : 'lms';
        $daiPdo->prepare(
            'UPDATE users SET role = ?, platform = ?,
             name = COALESCE(NULLIF(name, ""), ?), first_name = COALESCE(NULLIF(first_name, ""), ?),
             last_name = COALESCE(NULLIF(last_name, ""), ?), phone = COALESCE(NULLIF(phone, ""), ?),
             profile_image = COALESCE(NULLIF(profile_image, ""), ?) WHERE id = ?'
        )->execute([$newRole, $newPlatform, $name, $firstName, $lastName, $app['mobile'] ?? null, $app['profile_image'] ?? null, $userId]);
    } else {
        $userId = generate_user_id($daiPdo);
        $daiPdo->prepare(
            'INSERT INTO users (id, name, first_name, last_name, email, phone, password, role, platform, status, profile_image)
             VALUES (?, ?, ?, ?, ?, ?, ?, "student", "lms", "active", ?)'
        )->execute([$userId, $name, $firstName, $lastName, $email, $app['mobile'] ?? null, $bcryptHash, $app['profile_image'] ?? null]);
    }

    // Ensure student role + platform=lms exists in LMS DB
    $lmsPdo->prepare(
        'INSERT INTO lms_user_roles (user_id, lms_role, platform) VALUES (?, "student", "lms")
         ON DUPLICATE KEY UPDATE lms_role = IF(lms_role = "teacher", "teacher", "student"), platform = IF(lms_role = "admin", "all", "lms")'
    )->execute([$userId]);

    // Ensure matching course exists in LMS DB if program_title present
    $courseTitle = trim((string) ($app['program_title'] ?? ''));
    if ($courseTitle !== '') {
        $cStmt = $lmsPdo->prepare('SELECT id FROM lms_courses WHERE title = ? LIMIT 1');
        $cStmt->execute([$courseTitle]);
        $courseId = (int) $cStmt->fetchColumn();
        if ($courseId === 0) {
            $adminRow = $daiPdo->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn();
            $teacherId = $adminRow ? (string) $adminRow : $userId;
            $slug = unique_slug($lmsPdo, 'lms_courses', $courseTitle);
            $lmsPdo->prepare(
                'INSERT INTO lms_courses (teacher_id, title, slug, description, duration, thumbnail, status)
                 VALUES (?, ?, ?, ?, ?, ?, "published")'
            )->execute([$teacherId, $courseTitle, $slug, (string) ($app['program_description'] ?? ''), (string) ($app['program_duration'] ?? ''), $app['program_image'] ?? null]);
            $courseId = (int) $lmsPdo->lastInsertId();
        }
        $lmsPdo->prepare('INSERT IGNORE INTO lms_enrollments (course_id, student_id) VALUES (?, ?)')->execute([$courseId, $userId]);
        notify($lmsPdo, $userId, 'Course Enrolled', 'You have been enrolled in "' . $courseTitle . '".', 'success', 'student/my-courses.php');
    }

    if ($sendEmail) {
        $body = '<div style="font-family:Inter,Arial,sans-serif;max-width:560px;margin:0 auto;padding:24px;border:1px solid #E2E8F0;border-radius:12px;">'
            . '<h2 style="color:#2563EB;margin-top:0">Welcome to DameosAI LMS</h2>'
            . '<p>Hello ' . e($name) . ',</p>'
            . '<p>Your learning account is ready' . ($courseTitle !== '' ? ' and you are enrolled in <strong>' . e($courseTitle) . '</strong>' : '') . '.</p>'
            . '<p><a href="' . e(LMS_SITE_URL) . '" style="background:#2563EB;color:#fff;padding:10px 20px;border-radius:8px;text-decoration:none;font-weight:600">Open LMS</a></p>'
            . '<p style="color:#64748B;font-size:12px">DameosAI Learning Team</p></div>';
        lms_send_notification_email($email, 'Your DameosAI LMS Account is Ready', $body);
    }

    lms_log('admin', 'Synced learning application to LMS', ['app_id' => $app['id'] ?? null, 'user_id' => $userId, 'email' => $email]);
    return ['ok' => true, 'user_id' => $userId];
}

// =========================================================================
// Formatting, Slugs & Badges
// =========================================================================
function format_date(?string $date, string $format = 'M j, Y'): string
{
    if (!$date) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts === false ? '—' : date($format, $ts);
}

function format_datetime(?string $date): string
{
    return format_date($date, 'M j, Y g:i A');
}

function slugify(string $text): string
{
    $slug = strtolower(trim($text));
    $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
    $slug = trim($slug, '-');
    return $slug !== '' ? $slug : 'item-' . bin2hex(random_bytes(3));
}

function unique_slug(PDO $pdo, string $table, string $text, ?int $excludeId = null): string
{
    $allowedTables = ['lms_courses', 'lms_categories'];
    if (!in_array($table, $allowedTables, true)) {
        throw new InvalidArgumentException('Invalid table for slug generation.');
    }

    $base = slugify($text);
    $slug = $base;
    $counter = 1;

    while (true) {
        if ($excludeId !== null) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE slug = ? AND id <> ?");
            $stmt->execute([$slug, $excludeId]);
        } else {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE slug = ?");
            $stmt->execute([$slug]);
        }
        if ((int) $stmt->fetchColumn() === 0) {
            return $slug;
        }
        $counter++;
        $slug = "{$base}-{$counter}";
    }
}

function status_badge(string $status): string
{
    $key = strtolower(trim($status));
    $label = ucwords(str_replace('_', ' ', $key));
    $variant = match ($key) {
        'active', 'published', 'completed', 'reviewed', 'passed', 'verified' => 'success',
        'draft', 'pending', 'under_review', 'submitted' => 'info',
        'late', 'warning', 'inactive' => 'warning',
        'suspended', 'archived', 'failed', 'dropped', 'overdue' => 'danger',
        default => 'neutral',
    };
    return '<span class="badge badge-' . $variant . '">' . e($label) . '</span>';
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $out = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        if ($part !== '') {
            $out .= strtoupper(substr($part, 0, 1));
        }
    }
    return $out !== '' ? $out : 'U';
}

// =========================================================================
// Secure File Upload Helper
// =========================================================================
function media_url(?string $path): string
{
    $raw = str_replace('\\', '/', trim((string) ($path ?? '')));
    if ($raw === '') {
        return '';
    }
    if (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://')) {
        return $raw;
    }
    $rel = ltrim((string) preg_replace('#^uploads/#', '', $raw), '/');
    return url('?file=' . rawurlencode($rel));
}

function get_branding(): array
{
    static $branding = null;
    if (is_array($branding)) {
        return $branding;
    }
    $branding = ['logo_light' => '', 'logo_dark' => '', 'favicon' => ''];
    try {
        $pdo = db();
        $branding['logo_light'] = get_setting($pdo, 'site_logo_light', '');
        $branding['logo_dark'] = get_setting($pdo, 'site_logo_dark', '');
        $branding['favicon'] = get_setting($pdo, 'site_favicon', '');
    } catch (Throwable $e) {
        // DB unavailable; keep empty defaults
    }
    return $branding;
}

function render_brand_logo(string $variant = 'light', int $height = 36): string
{
    $b = get_branding();
    $path = $variant === 'dark'
        ? ($b['logo_dark'] ?: $b['logo_light'])
        : ($b['logo_light'] ?: $b['logo_dark']);

    if ($path !== '') {
        return '<img src="' . e(media_url($path)) . '" alt="' . e(APP_NAME) . '" style="height:' . $height . 'px;width:auto;max-width:190px;object-fit:contain">';
    }

    $fallback = $variant === 'dark' ? 'assets/logo/logo-white.png' : 'assets/logo/logo.png';
    $absFallback = LMS_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $fallback);
    if (is_file($absFallback) && filesize($absFallback) > 0) {
        return '<img src="' . e(url($fallback)) . '" alt="' . e(APP_NAME) . '" style="height:' . $height . 'px;width:auto;max-width:190px;object-fit:contain">';
    }

    return '<span class="brand-mark">D</span>';
}

function handle_upload(
    array $file,
    string $subdir,
    array $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'doc', 'docx', 'ppt', 'pptx', 'txt', 'zip'],
    array $allowedMimes = [],
    int $maxBytes = 10485760
): array {
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['ok' => false, 'error' => 'Invalid upload parameters.'];
    }
    if ((int) $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'empty' => true, 'error' => 'No file uploaded.'];
    }
    if ((int) $file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'File upload failed with error code ' . (int) $file['error'] . '.'];
    }
    if ((int) $file['size'] > $maxBytes) {
        return ['ok' => false, 'error' => 'File exceeds maximum allowed size (' . round($maxBytes / 1048576, 1) . ' MB).'];
    }

    $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if ($ext === '' || !in_array($ext, $allowedExts, true)) {
        return ['ok' => false, 'error' => 'File type .' . e($ext) . ' is not allowed.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file((string) $file['tmp_name']);
    if ($allowedMimes !== [] && !in_array($mime, $allowedMimes, true)) {
        return ['ok' => false, 'error' => 'Detected file MIME type (' . $mime . ') is not permitted.'];
    }

    $cleanSubdir = trim(str_replace(['..', '\\'], ['', '/'], $subdir), '/');
    $targetDir = UPLOAD_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanSubdir);
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
        return ['ok' => false, 'error' => 'Upload directory could not be prepared.'];
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $ext;
    $destPath = $targetDir . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file((string) $file['tmp_name'], $destPath)) {
        return ['ok' => false, 'error' => 'Could not save uploaded file.'];
    }

    return ['ok' => true, 'path' => $cleanSubdir . '/' . $filename, 'mime' => $mime];
}

// =========================================================================
// Domain Helpers (Notifications, Progress, Settings, Pagination)
// =========================================================================
function notify(PDO $pdo, string $userId, string $title, string $message, string $type = 'info', ?string $link = null): void
{
    $stmt = $pdo->prepare('INSERT INTO lms_notifications (user_id, title, message, type, link) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$userId, $title, $message, $type, $link]);
}

function get_unread_notifications_count(PDO $pdo, string $userId): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM lms_notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

function get_course_progress(PDO $pdo, string $studentId, int $courseId): array
{
    $totalStmt = $pdo->prepare('SELECT COUNT(*) FROM lms_lessons WHERE course_id = ?');
    $totalStmt->execute([$courseId]);
    $total = (int) $totalStmt->fetchColumn();

    if ($total === 0) {
        return ['completed' => 0, 'total' => 0, 'percent' => 0];
    }

    $doneStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM lms_lesson_progress lp
         INNER JOIN lms_lessons l ON l.id = lp.lesson_id
         WHERE lp.student_id = ? AND l.course_id = ?'
    );
    $doneStmt->execute([$studentId, $courseId]);
    $completed = (int) $doneStmt->fetchColumn();
    $percent = (int) round(($completed / $total) * 100);

    return ['completed' => $completed, 'total' => $total, 'percent' => min(100, $percent)];
}

function get_setting(PDO $pdo, string $key, string $default = ''): string
{
    $stmt = $pdo->prepare('SELECT setting_value FROM lms_settings WHERE setting_key = ? LIMIT 1');
    $stmt->execute([$key]);
    $val = $stmt->fetchColumn();
    return $val === false ? $default : (string) $val;
}

function set_setting(PDO $pdo, string $key, string $value): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO lms_settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute([$key, $value]);
}

function paginate(int $total, int $perPage = 15, int $currentPage = 1): array
{
    $pages = max(1, (int) ceil($total / max(1, $perPage)));
    $page = max(1, min($currentPage, $pages));
    return [
        'total' => $total,
        'per_page' => $perPage,
        'page' => $page,
        'pages' => $pages,
        'offset' => ($page - 1) * $perPage,
    ];
}
    /* === END LMS HELPERS === */
} elseif ($activePortal === 'auth') {
    // Auth portal uses auth_db() and all shared modules loaded above.
    dameos_start_session();

    if (!function_exists('dameos_auth_csrf_token')) {
        function dameos_auth_csrf_token(): string
        {
            if (empty($_SESSION['auth_csrf_token'])) {
                $_SESSION['auth_csrf_token'] = bin2hex(random_bytes(32));
            }
            return (string) $_SESSION['auth_csrf_token'];
        }
    }

    if (!function_exists('dameos_auth_verify_csrf')) {
        function dameos_auth_verify_csrf(string $submitted): bool
        {
            $expected = (string) ($_SESSION['auth_csrf_token'] ?? '');
            return $expected !== '' && $submitted !== '' && hash_equals($expected, $submitted);
        }
    }

    if (!function_exists('dameos_auth_find_user')) {
        /** @return array<string, mixed>|null */
        function dameos_auth_find_user(string $identifier): ?array
        {
            $id    = trim($identifier);
            $lower = strtolower($id);
            if ($id === '') {
                return null;
            }
            try {
                $stmt = auth_db()->prepare('SELECT * FROM users WHERE LOWER(email) = ? OR LOWER(username) = ? OR LOWER(name) = ? LIMIT 1');
                $stmt->execute([$lower, $lower, $lower]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                return is_array($row) ? $row : null;
            } catch (Throwable $e) {
                // Backward-compatible fallback if live users table lacks `username` column
                try {
                    $stmt2 = auth_db()->prepare('SELECT * FROM users WHERE LOWER(email) = ? OR LOWER(name) = ? LIMIT 1');
                    $stmt2->execute([$lower, $lower]);
                    $row2 = $stmt2->fetch(PDO::FETCH_ASSOC);
                    return is_array($row2) ? $row2 : null;
                } catch (Throwable $e2) {
                    dameos_write_log('auth-db', 'error', 'find_user_failed', 'Database lookup failed.', ['error' => $e2->getMessage()]);
                    return null;
                }
            }
        }
    }

    if (!function_exists('dameos_auth_verify_login')) {
        /**
         * Verifies credentials against `users` table (Argon2id/password_verify).
         * @return array{ok: bool, code: string, user: array<string, mixed>|null}
         */
        function dameos_auth_verify_login(string $identifier, string $password): array
        {
            $user = dameos_auth_find_user($identifier);
            if ($user === null || $password === '') {
                dameos_write_log('auth-login', 'warning', 'login_failed', 'User not found or empty password.');
                return ['ok' => false, 'code' => 'invalid_credentials', 'user' => null];
            }

            $storedHash = (string) ($user['password'] ?? '');
            $verified   = function_exists('dameos_password_verify')
                ? dameos_password_verify($password, $storedHash)
                : password_verify($password, $storedHash);

            if (!$verified) {
                try {
                    auth_db()->prepare('UPDATE users SET failed_attempts = failed_attempts + 1 WHERE id = ?')
                        ->execute([$user['id']]);
                } catch (Throwable $e) {
                    // Do not fail auth response on counter update error.
                }
                dameos_write_log('auth-login', 'warning', 'login_failed', 'Invalid password.', ['user_id' => (string) $user['id']]);
                return ['ok' => false, 'code' => 'invalid_credentials', 'user' => null];
            }

            $status = strtolower(trim((string) ($user['status'] ?? 'active')));
            if ($status === 'suspended' || $status === 'banned') {
                dameos_write_log('auth-login', 'warning', 'login_blocked', 'Account is suspended or banned.', ['user_id' => (string) $user['id'], 'status' => $status]);
                return ['ok' => false, 'code' => 'account_suspended', 'user' => null];
            }
            if ($status === 'inactive' || $status === 'pending') {
                dameos_write_log('auth-login', 'warning', 'login_blocked', 'Account is inactive or pending activation.', ['user_id' => (string) $user['id'], 'status' => $status]);
                $resent = function_exists('dameos_auth_resend_activation') && dameos_auth_resend_activation($user);
                return ['ok' => false, 'code' => $resent ? 'account_inactive_resent' : 'account_inactive', 'user' => null];
            }

            // Reset failed attempts & transparently upgrade password hash if needed
            try {
                if (function_exists('dameos_password_upgrade_if_needed')) {
                    $newHash = dameos_password_upgrade_if_needed($password, $storedHash);
                    if ($newHash !== null) {
                        auth_db()->prepare('UPDATE users SET password = ?, failed_attempts = 0 WHERE id = ?')
                            ->execute([$newHash, $user['id']]);
                    } else {
                        auth_db()->prepare('UPDATE users SET failed_attempts = 0 WHERE id = ?')
                            ->execute([$user['id']]);
                    }
                } else {
                    auth_db()->prepare('UPDATE users SET failed_attempts = 0 WHERE id = ?')
                        ->execute([$user['id']]);
                }
            } catch (Throwable $e) {
                // Non-fatal.
            }

            return ['ok' => true, 'code' => 'ok', 'user' => $user];
        }
    }

    if (!function_exists('dameos_auth_create_session')) {
        /**
         * Creates a persisted `user_sessions` row, rotates PHP session ID,
         * and sets the cross-subdomain `.dameosai.com` HS256 JWT SSO cookie.
         * @param array<string, mixed> $user
         */
        function dameos_auth_create_session(array $user, int $ttlSeconds = 86400): bool
        {
            $userId       = (string) ($user['id'] ?? '');
            $role         = (string) ($user['role'] ?? 'user');
            $sessionToken = bin2hex(random_bytes(32));
            $tokenHash    = hash('sha256', $sessionToken);
            $expiresAt    = gmdate('Y-m-d H:i:s', time() + max(300, $ttlSeconds));
            $ip           = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
            $ua           = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

            $dbSaved = false;
            try {
                auth_db()->prepare(
                    'INSERT INTO user_sessions (user_id, session_token, ip_address, user_agent, expires_at) VALUES (?, ?, ?, ?, ?)'
                )->execute([$userId, $tokenHash, $ip, $ua, $expiresAt]);
                $dbSaved = true;
            } catch (Throwable $e) {
                // Backward-compatible fallback if live user_sessions table does not yet have expires_at
                try {
                    auth_db()->prepare(
                        'INSERT INTO user_sessions (user_id, session_token, ip_address, user_agent) VALUES (?, ?, ?, ?)'
                    )->execute([$userId, $tokenHash, $ip, $ua]);
                    $dbSaved = true;
                } catch (Throwable $e2) {
                    dameos_write_log('auth-login', 'error', 'session_insert_failed', 'Failed creating user_sessions row.', ['error' => $e2->getMessage()]);
                }
            }

            if (session_status() === PHP_SESSION_ACTIVE) {
                @session_regenerate_id(true);
            }
            $_SESSION['auth_user_id']       = $userId;
            $_SESSION['user_id']            = $userId;
            $_SESSION['auth_user_role']     = $role;
            $_SESSION['user_role']          = $role;
            $_SESSION['auth_session_token'] = $sessionToken;
            $_SESSION['user_session_token'] = $sessionToken;
            $_SESSION['session_token']      = $sessionToken;

            // Issue cross-subdomain `.dameosai.com` JWT SSO cookie so all portals authenticate even across PHP-FPM pools
            if (PHP_SAPI !== 'cli' && !headers_sent() && function_exists('dameos_jwt_encode')) {
                try {
                    $jwt = dameos_jwt_encode([
                        'id'            => $userId,
                        'email'         => (string) ($user['email'] ?? ''),
                        'name'          => (string) ($user['name'] ?? ''),
                        'role'          => $role,
                        'session_token' => $sessionToken,
                    ], max(300, $ttlSeconds));
                    setcookie('dameosai_jwt', $jwt, [
                        'expires'  => time() + max(300, $ttlSeconds),
                        'path'     => '/',
                        'domain'   => dameos_session_cookie_domain(),
                        'secure'   => dameos_is_https(),
                        'httponly' => true,
                        'samesite' => 'Lax',
                    ]);
                } catch (Throwable $e) {
                    dameos_write_log('auth-login', 'warning', 'jwt_cookie_failed', 'Unable to issue SSO JWT cookie.', ['error' => $e->getMessage()]);
                }
            }

            dameos_write_log('auth-login', 'info', 'login_succeeded', 'User session created.', ['user_id' => $userId, 'role' => $role, 'db_saved' => $dbSaved]);
            return true;
        }
    }

    if (!function_exists('dameos_auth_check_availability')) {
        /**
         * Live DB availability check for signup fields (username, email, phone).
         * @return array{ok: bool, valid: bool, available: bool, message: string}
         */
        function dameos_auth_check_availability(string $field, string $value): array
        {
            $f = strtolower(trim($field));
            $v = trim($value);

            if ($f === 'username') {
                if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,29}$/', $v)) {
                    return [
                        'ok'        => true,
                        'valid'     => false,
                        'available' => false,
                        'message'   => 'Username must be 3-30 characters (letters, numbers, dots, underscores, or hyphens).',
                    ];
                }
                try {
                    $stmt = auth_db()->prepare('SELECT id FROM users WHERE LOWER(username) = ? LIMIT 1');
                    $stmt->execute([strtolower($v)]);
                    $taken = $stmt->fetchColumn() !== false;
                    return [
                        'ok'        => true,
                        'valid'     => true,
                        'available' => !$taken,
                        'message'   => $taken ? 'This username is already taken.' : 'Username is available.',
                    ];
                } catch (Throwable $e) {
                    dameos_write_log('auth-signup', 'error', 'availability_check_failed', 'Username lookup failed.', ['error' => $e->getMessage()]);
                    return ['ok' => false, 'valid' => true, 'available' => false, 'message' => 'Unable to verify username right now.'];
                }
            }

            if ($f === 'email') {
                $email = strtolower($v);
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    return [
                        'ok'        => true,
                        'valid'     => false,
                        'available' => false,
                        'message'   => 'Please enter a valid email address.',
                    ];
                }
                try {
                    $stmt = auth_db()->prepare('SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1');
                    $stmt->execute([$email]);
                    $taken = $stmt->fetchColumn() !== false;
                    return [
                        'ok'        => true,
                        'valid'     => true,
                        'available' => !$taken,
                        'message'   => $taken ? 'This email is already registered.' : 'Email is available.',
                    ];
                } catch (Throwable $e) {
                    dameos_write_log('auth-signup', 'error', 'availability_check_failed', 'Email lookup failed.', ['error' => $e->getMessage()]);
                    return ['ok' => false, 'valid' => true, 'available' => false, 'message' => 'Unable to verify email right now.'];
                }
            }

            if ($f === 'phone') {
                $digits = (string) preg_replace('/\D+/', '', $v);
                if (strlen($digits) < 7 || strlen($digits) > 15) {
                    return [
                        'ok'        => true,
                        'valid'     => false,
                        'available' => false,
                        'message'   => 'Please enter a valid phone number.',
                    ];
                }
                try {
                    $stmt = auth_db()->prepare("SELECT id FROM users WHERE REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(phone, ''), '+', ''), ' ', ''), '-', ''), '(', ''), ')', '') = ? LIMIT 1");
                    $stmt->execute([$digits]);
                    $taken = $stmt->fetchColumn() !== false;
                    return [
                        'ok'        => true,
                        'valid'     => true,
                        'available' => !$taken,
                        'message'   => $taken ? 'This phone number is already registered.' : 'Phone number is available.',
                    ];
                } catch (Throwable $e) {
                    dameos_write_log('auth-signup', 'error', 'availability_check_failed', 'Phone lookup failed.', ['error' => $e->getMessage()]);
                    return ['ok' => false, 'valid' => true, 'available' => false, 'message' => 'Unable to verify phone number right now.'];
                }
            }

            return ['ok' => false, 'valid' => false, 'available' => false, 'message' => 'Unsupported field.'];
        }
    }

    if (!function_exists('dameos_auth_register_user')) {
        /**
         * Registers a new inactive user account pending activation and dispatches the activation email.
         * @param array<string, string> $data
         * @return array{ok: bool, code: string, user_id: string, activation_token: string, email_sent: bool, masked_email: string}
         */
        function dameos_auth_register_user(array $data): array
        {
            $firstName   = trim((string) ($data['first_name'] ?? ''));
            $lastName    = trim((string) ($data['last_name'] ?? ''));
            $username    = trim((string) ($data['username'] ?? ''));
            $email       = strtolower(trim((string) ($data['email'] ?? '')));
            $phone       = (string) preg_replace('/[\s().-]+/', '', trim((string) ($data['phone'] ?? '')));
            $phoneDigits = (string) preg_replace('/\D+/', '', $phone);
            $countryIso  = strtoupper(trim((string) ($data['country_iso'] ?? 'PK')));
            if (!preg_match('/^[A-Z]{2}$/', $countryIso)) {
                $countryIso = 'PK';
            }
            $password  = (string) ($data['password'] ?? '');
            $confirm   = (string) ($data['confirm_password'] ?? '');

            $emptyFail = static fn(string $code): array => [
                'ok'               => false,
                'code'             => $code,
                'user_id'          => '',
                'activation_token' => '',
                'email_sent'       => false,
                'masked_email'     => '',
            ];

            if (
                $firstName === ''
                || $lastName === ''
                || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,29}$/', $username)
                || !filter_var($email, FILTER_VALIDATE_EMAIL)
            ) {
                dameos_write_log('auth-signup', 'warning', 'signup_rejected', 'Validation failed on name, username, or email.');
                return $emptyFail('validation_failed');
            }
            if (strlen($password) < 8 || $password !== $confirm) {
                $code = $password !== $confirm ? 'password_mismatch' : 'validation_failed';
                dameos_write_log('auth-signup', 'warning', 'signup_rejected', 'Password validation failed.', ['reason' => $code]);
                return $emptyFail($code);
            }

            try {
                $conn = auth_db();

                $dupEmail = $conn->prepare('SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1');
                $dupEmail->execute([$email]);
                if ($dupEmail->fetchColumn() !== false) {
                    dameos_write_log('auth-signup', 'warning', 'signup_rejected', 'Duplicate email address.', ['reason' => 'email_taken']);
                    return $emptyFail('email_taken');
                }

                $dupUser = $conn->prepare('SELECT id FROM users WHERE LOWER(username) = ? LIMIT 1');
                $dupUser->execute([strtolower($username)]);
                if ($dupUser->fetchColumn() !== false) {
                    dameos_write_log('auth-signup', 'warning', 'signup_rejected', 'Duplicate username.', ['reason' => 'username_taken']);
                    return $emptyFail('username_taken');
                }

                if ($phoneDigits !== '' && strlen($phoneDigits) >= 7) {
                    $dupPhone = $conn->prepare("SELECT id FROM users WHERE REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(phone, ''), '+', ''), ' ', ''), '-', ''), '(', ''), ')', '') = ? LIMIT 1");
                    $dupPhone->execute([$phoneDigits]);
                    if ($dupPhone->fetchColumn() !== false) {
                        dameos_write_log('auth-signup', 'warning', 'signup_rejected', 'Duplicate phone number.', ['reason' => 'phone_taken']);
                        return $emptyFail('phone_taken');
                    }
                }

                $userId = 'dai' . substr(bin2hex(random_bytes(4)), 0, 6);
                $hash   = function_exists('dameos_password_hash')
                    ? dameos_password_hash($password)
                    : password_hash($password, PASSWORD_ARGON2ID);
                $fullName = trim($firstName . ' ' . $lastName);
                $actToken = bin2hex(random_bytes(32));
                $actHash  = hash('sha256', $actToken);

                $currencyCode = 'PKR';
                if (function_exists('dameos_country_currency')) {
                    $cur = dameos_country_currency($countryIso);
                    if (!empty($cur['code'])) {
                        $currencyCode = strtoupper((string) $cur['code']);
                    }
                }

                $conn->prepare(
                    'INSERT INTO users (id, first_name, last_name, name, username, email, phone, password, role, status, country_code, currency_code, activation_token, activation_expires_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR))'
                )->execute([$userId, $firstName, $lastName, $fullName, $username, $email, $phone !== '' ? $phone : null, $hash, 'user', 'inactive', $countryIso, $currencyCode, $actHash]);

                $mailSent = function_exists('dameos_auth_send_activation_email')
                    && dameos_auth_send_activation_email($userId, $email, $fullName, $actToken);
                $maskedEmail = function_exists('dameos_auth_mask_email') ? dameos_auth_mask_email($email) : '';

                dameos_write_log('auth-signup', 'info', 'signup_succeeded', 'User registered pending activation.', [
                    'user_id'               => $userId,
                    'activation_email_sent' => $mailSent,
                ]);
                return [
                    'ok'               => true,
                    'code'             => $mailSent ? 'activation_email_sent' : 'activation_email_failed',
                    'user_id'          => $userId,
                    'activation_token' => $actToken,
                    'email_sent'       => $mailSent,
                    'masked_email'     => $maskedEmail,
                ];
            } catch (Throwable $e) {
                dameos_write_log('auth-signup', 'error', 'signup_failed', 'Database error during registration.', ['error' => $e->getMessage()]);
                return $emptyFail('generic_error');
            }
        }
    }

    if (!function_exists('dameos_auth_send_activation_email')) {
        function dameos_auth_send_activation_email(string $userId, string $email, string $name, string $rawToken): bool
        {
            $email = strtolower(trim($email));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $rawToken === '' || !function_exists('dameos_send_mail')) {
                return false;
            }
            $authBase = rtrim(trim((string) (dameos_env('AUTH_SITE_URL', 'https://auth.dameosai.com') ?? 'https://auth.dameosai.com')), '/');
            $link     = $authBase . '/activate?token=' . urlencode($rawToken);
            $safeName = htmlspecialchars(trim($name) !== '' ? $name : 'there', ENT_QUOTES, 'UTF-8');
            $safeLink = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');

            $html = '<div style="font-family:Inter,Arial,sans-serif;max-width:520px;margin:0 auto;padding:28px;border:1px solid #e2e8f0;border-radius:16px;color:#0f172a;">'
                . '<h2 style="margin:0 0 12px;font-size:20px;color:#0f172a;">Activate Your Dameosai Account</h2>'
                . '<p style="margin:0 0 18px;font-size:14px;line-height:1.6;color:#475569;">Hello ' . $safeName . ', click the button below to confirm your email and activate your Dameosai account:</p>'
                . '<p style="text-align:center;margin:22px 0;"><a href="' . $safeLink . '" style="display:inline-block;padding:12px 24px;background:#0066ff;color:#ffffff;text-decoration:none;border-radius:10px;font-weight:600;font-size:14px;">Activate Account</a></p>'
                . '<p style="margin:0;font-size:12px;line-height:1.6;color:#64748b;word-break:break-all;">Or copy and paste this link into your browser:<br>' . $safeLink . '</p>'
                . '<p style="margin:14px 0 0;font-size:12px;color:#64748b;">This link expires in 24 hours.</p>'
                . '</div>';
            $text = "Hello {$name},\n\nActivate your Dameosai account by opening this link (valid for 24 hours):\n{$link}\n";

            $sent = dameos_send_mail($email, 'Activate Your Dameosai Account', $html, $text, 'no_reply', 'Dameosai Accounts');
            dameos_write_log('auth-activate', $sent ? 'info' : 'error', $sent ? 'activation_email_sent' : 'activation_email_failed', $sent ? 'Activation email dispatched.' : 'Failed to send activation email.', [
                'user_id' => $userId,
            ]);
            return $sent;
        }
    }

    if (!function_exists('dameos_auth_resend_activation')) {
        /** @param array<string, mixed> $user */
        function dameos_auth_resend_activation(array $user): bool
        {
            $userId = (string) ($user['id'] ?? '');
            $email  = strtolower(trim((string) ($user['email'] ?? '')));
            $name   = trim((string) ($user['first_name'] ?? ($user['name'] ?? '')));
            if ($userId === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return false;
            }
            $lastSent = (int) ($_SESSION['auth_act_resent_at'][$userId] ?? 0);
            if ($lastSent > 0 && (time() - $lastSent) < 60) {
                return false;
            }
            try {
                $rawToken = bin2hex(random_bytes(32));
                $hash     = hash('sha256', $rawToken);
                auth_db()->prepare('UPDATE users SET activation_token = ?, activation_expires_at = DATE_ADD(NOW(), INTERVAL 24 HOUR) WHERE id = ?')
                    ->execute([$hash, $userId]);
                $sent = dameos_auth_send_activation_email($userId, $email, $name, $rawToken);
                if ($sent) {
                    $_SESSION['auth_act_resent_at'][$userId] = time();
                }
                return $sent;
            } catch (Throwable $e) {
                dameos_write_log('auth-activate', 'error', 'activation_resend_failed', 'Failed regenerating activation token.', ['user_id' => $userId, 'error' => $e->getMessage()]);
                return false;
            }
        }
    }

    if (!function_exists('dameos_auth_inspect_activation_token')) {
        function dameos_auth_inspect_activation_token(string $rawToken): string
        {
            $token = trim($rawToken);
            if ($token === '') {
                return 'expired';
            }
            $hash = hash('sha256', $token);
            try {
                $stmt = auth_db()->prepare('SELECT status, (activation_expires_at IS NOT NULL AND activation_expires_at < NOW()) AS is_expired FROM users WHERE activation_token = ? LIMIT 1');
                $stmt->execute([$hash]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!is_array($row)) {
                    return 'expired';
                }
                if (strtolower((string) ($row['status'] ?? '')) === 'active') {
                    return 'active';
                }
                if (!empty($row['is_expired'])) {
                    return 'expired';
                }
                return 'confirm';
            } catch (Throwable $e) {
                return 'expired';
            }
        }
    }

    if (!function_exists('dameos_auth_activate_account')) {
        /**
         * Activates a user account from a 24-hour activation token.
         * @return array{state: string, code: string}
         */
        function dameos_auth_activate_account(string $rawToken): array
        {
            $token = trim($rawToken);
            if ($token === '') {
                return ['state' => 'expired', 'code' => 'activation_expired'];
            }
            $hash = hash('sha256', $token);
            try {
                $conn = auth_db();
                $stmt = $conn->prepare('SELECT id, status, (activation_expires_at IS NOT NULL AND activation_expires_at < NOW()) AS is_expired FROM users WHERE activation_token = ? LIMIT 1');
                $stmt->execute([$hash]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!is_array($row)) {
                    return ['state' => 'expired', 'code' => 'activation_expired'];
                }
                if (strtolower((string) ($row['status'] ?? '')) === 'active') {
                    return ['state' => 'active', 'code' => 'account_already_active'];
                }
                if (!empty($row['is_expired'])) {
                    return ['state' => 'expired', 'code' => 'activation_expired'];
                }

                $conn->prepare("UPDATE users SET status = 'active', activation_token = NULL, activation_expires_at = NULL WHERE id = ?")
                    ->execute([$row['id']]);
                dameos_write_log('auth-activate', 'info', 'account_activated', 'Account activated.', ['user_id' => (string) $row['id']]);
                return ['state' => 'active', 'code' => 'account_activated'];
            } catch (Throwable $e) {
                dameos_write_log('auth-activate', 'error', 'activation_failed', 'Activation query failed.', ['error' => $e->getMessage()]);
                return ['state' => 'expired', 'code' => 'activation_expired'];
            }
        }
    }

    if (!function_exists('dameos_auth_mask_email')) {
        function dameos_auth_mask_email(string $email): string
        {
            $parts = explode('@', trim($email), 2);
            if (count($parts) !== 2) {
                return '***';
            }
            $local  = $parts[0];
            $domain = $parts[1];
            $prefix = strlen($local) > 2 ? substr($local, 0, 2) : substr($local, 0, 1);
            return $prefix . '***@' . $domain;
        }
    }

    if (!function_exists('dameos_auth_mask_phone')) {
        function dameos_auth_mask_phone(string $phone): string
        {
            $digits = (string) preg_replace('/\D+/', '', $phone);
            if (strlen($digits) <= 4) {
                return '***';
            }
            return '+' . str_repeat('*', max(3, strlen($digits) - 4)) . substr($digits, -4);
        }
    }

    if (!function_exists('dameos_auth_send_reset_otp')) {
        /**
         * Generates a 6-digit password-reset OTP and delivers it via Email (SMTP) or WhatsApp Cloud API.
         * Persists hashed challenge in both $_SESSION['auth_reset_otp'] and `password_resets`.
         *
         * @return array{ok: bool, code: string, message: string, cooldown: int, masked_target: string}
         */
        function dameos_auth_send_reset_otp(string $identifier, string $channel = 'email'): array
        {
            $id      = trim($identifier);
            $chan    = strtolower(trim($channel));
            $cooldownSec = max(15, (int) (dameos_env('WHATSAPP_OTP_RESEND_COOLDOWN', '60') ?? '60'));
            $expiryMin   = max(1, min(60, (int) (dameos_env('WHATSAPP_OTP_EXPIRY_MINUTES', '10') ?? '10')));

            if ($id === '' || !in_array($chan, ['email', 'whatsapp'], true)) {
                return [
                    'ok'            => false,
                    'code'          => 'validation_failed',
                    'message'       => dameos_error_message('validation_failed'),
                    'cooldown'      => 0,
                    'masked_target' => '',
                ];
            }

            $existing = $_SESSION['auth_reset_otp'] ?? null;
            if (is_array($existing) && !empty($existing['sent_at'])) {
                $elapsed = time() - (int) $existing['sent_at'];
                if ($elapsed < $cooldownSec) {
                    $wait = $cooldownSec - $elapsed;
                    dameos_write_log('auth-forgot-password', 'info', 'otp_cooldown', 'OTP resend throttled by cooldown.', ['channel' => $chan, 'wait_seconds' => $wait]);
                    return [
                        'ok'            => false,
                        'code'          => 'otp_cooldown',
                        'message'       => 'Please wait ' . $wait . ' seconds before requesting another code.',
                        'cooldown'      => $wait,
                        'masked_target' => '',
                    ];
                }
            }

            $user = dameos_auth_find_user($id);
            if ($user === null) {
                dameos_write_log('auth-forgot-password', 'warning', 'otp_user_not_found', 'No user found for password recovery.', ['channel' => $chan]);
                return [
                    'ok'            => false,
                    'code'          => 'user_not_found',
                    'message'       => dameos_error_message('user_not_found'),
                    'cooldown'      => 0,
                    'masked_target' => '',
                ];
            }

            $otp     = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $otpHash = hash('sha256', $otp);
            $email   = strtolower(trim((string) ($user['email'] ?? '')));
            $name    = trim((string) ($user['first_name'] ?? ($user['name'] ?? 'there')));
            $sent    = false;
            $masked  = '';

            if ($chan === 'email') {
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    dameos_write_log('auth-forgot-password', 'warning', 'otp_email_missing', 'Account has no valid email address.', ['user_id' => (string) $user['id']]);
                    return [
                        'ok'            => false,
                        'code'          => 'otp_delivery_failed',
                        'message'       => 'No valid email address is linked to this account.',
                        'cooldown'      => 0,
                        'masked_target' => '',
                    ];
                }

                $safeName = htmlspecialchars($name !== '' ? $name : 'there', ENT_QUOTES, 'UTF-8');
                $htmlBody = '<div style="font-family:Inter,Arial,sans-serif;max-width:520px;margin:0 auto;padding:28px;border:1px solid #e2e8f0;border-radius:16px;color:#0f172a;">'
                    . '<h2 style="margin:0 0 12px;font-size:20px;color:#0f172a;">Password Recovery Code</h2>'
                    . '<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#475569;">Hello ' . $safeName . ', use the 6-digit verification code below to reset your Dameosai account password:</p>'
                    . '<div style="text-align:center;margin:20px 0;padding:16px;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:12px;font-size:32px;font-weight:800;letter-spacing:8px;color:#0066ff;">' . $otp . '</div>'
                    . '<p style="margin:0;font-size:13px;line-height:1.6;color:#64748b;">This code expires in ' . $expiryMin . ' minutes. If you did not request a password reset, you can safely ignore this email.</p>'
                    . '</div>';
                $textBody = "Hello {$name},\n\nYour Dameosai password recovery code is: {$otp}\n\nThis code expires in {$expiryMin} minutes. If you did not request this, please ignore this email.";

                $sent   = function_exists('dameos_send_mail') && dameos_send_mail($email, 'Your Dameosai Password Reset Code', $htmlBody, $textBody, 'no_reply', 'Dameosai Security');
                $masked = dameos_auth_mask_email($email);
            } else {
                $phoneCandidates = [
                    trim((string) ($user['two_factor_whatsapp_phone'] ?? '')),
                    trim((string) ($user['phone'] ?? '')),
                ];
                $phone = '';
                foreach ($phoneCandidates as $cand) {
                    if (strlen((string) preg_replace('/\D+/', '', $cand)) >= 8) {
                        $phone = $cand;
                        break;
                    }
                }
                if ($phone === '') {
                    dameos_write_log('auth-forgot-password', 'warning', 'otp_phone_missing', 'Account has no WhatsApp or phone number.', ['user_id' => (string) $user['id']]);
                    return [
                        'ok'            => false,
                        'code'          => 'otp_phone_missing',
                        'message'       => dameos_error_message('otp_phone_missing'),
                        'cooldown'      => 0,
                        'masked_target' => '',
                    ];
                }

                $sent   = function_exists('dameos_wa_otp_send') && dameos_wa_otp_send($phone, $otp);
                $masked = dameos_auth_mask_phone($phone);
            }

            if (!$sent) {
                dameos_write_log('auth-forgot-password', 'error', 'otp_send_failed', 'Failed delivering password reset OTP.', [
                    'user_id' => (string) $user['id'],
                    'channel' => $chan,
                ]);
                return [
                    'ok'            => false,
                    'code'          => 'otp_delivery_failed',
                    'message'       => dameos_error_message('otp_delivery_failed'),
                    'cooldown'      => 0,
                    'masked_target' => '',
                ];
            }

            $expiresTs = time() + ($expiryMin * 60);
            $_SESSION['auth_reset_otp'] = [
                'user_id'    => (string) $user['id'],
                'email'      => $email,
                'identifier' => strtolower($id),
                'channel'    => $chan,
                'otp_hash'   => $otpHash,
                'sent_at'    => time(),
                'expires_at' => $expiresTs,
                'attempts'   => 0,
                'verified'   => false,
            ];

            // Persist OTP hash in `password_resets` as DB-backed resilience fallback
            if ($email !== '') {
                try {
                    $conn = auth_db();
                    $conn->prepare('DELETE FROM password_resets WHERE email = ?')->execute([$email]);
                    $conn->prepare('INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)')
                        ->execute([$email, $otpHash, date('Y-m-d H:i:s', $expiresTs)]);
                } catch (Throwable $e) {
                    // Session challenge remains authoritative even if DB insert fails.
                }
            }

            dameos_write_log('auth-forgot-password', 'info', 'otp_sent', 'Password reset OTP delivered.', [
                'user_id' => (string) $user['id'],
                'channel' => $chan,
            ]);

            $msgKey = $chan === 'whatsapp' ? 'otp_whatsapp_sent' : 'otp_email_sent';
            return [
                'ok'            => true,
                'code'          => $msgKey,
                'message'       => dameos_error_message($msgKey) . ($masked !== '' ? ' (' . $masked . ')' : ''),
                'cooldown'      => $cooldownSec,
                'masked_target' => $masked,
            ];
        }
    }

    if (!function_exists('dameos_auth_verify_reset_otp')) {
        /**
         * Verifies a 6-digit password reset OTP against session challenge or `password_resets` table.
         *
         * @return array{ok: bool, code: string, message: string}
         */
        function dameos_auth_verify_reset_otp(string $identifier, string $otp): array
        {
            $id        = trim($identifier);
            $cleanOtp  = (string) preg_replace('/\D+/', '', trim($otp));
            $maxTries  = max(1, (int) (dameos_env('WHATSAPP_OTP_MAX_ATTEMPTS', '5') ?? '5'));

            if ($id === '' || strlen($cleanOtp) !== 6) {
                return ['ok' => false, 'code' => 'otp_invalid', 'message' => dameos_error_message('otp_invalid')];
            }

            $submittedHash = hash('sha256', $cleanOtp);
            $stored        = $_SESSION['auth_reset_otp'] ?? null;

            if (is_array($stored) && !empty($stored['otp_hash'])) {
                if ((int) ($stored['attempts'] ?? 0) >= $maxTries) {
                    unset($_SESSION['auth_reset_otp']);
                    dameos_write_log('auth-forgot-password', 'warning', 'otp_max_attempts', 'Exceeded max OTP verification attempts.');
                    return ['ok' => false, 'code' => 'rate_limited', 'message' => 'Too many invalid attempts. Please request a new code.'];
                }
                if (time() > (int) ($stored['expires_at'] ?? 0)) {
                    unset($_SESSION['auth_reset_otp']);
                    dameos_write_log('auth-forgot-password', 'warning', 'otp_expired', 'Password reset OTP expired.');
                    return ['ok' => false, 'code' => 'otp_invalid', 'message' => dameos_error_message('otp_invalid')];
                }
                if (hash_equals((string) $stored['otp_hash'], $submittedHash)) {
                    $_SESSION['auth_reset_otp']['verified'] = true;
                    dameos_write_log('auth-forgot-password', 'info', 'otp_verified', 'Password reset OTP verified.', ['user_id' => (string) ($stored['user_id'] ?? '')]);
                    return ['ok' => true, 'code' => 'otp_verified', 'message' => dameos_error_message('otp_verified')];
                }

                $_SESSION['auth_reset_otp']['attempts'] = (int) ($stored['attempts'] ?? 0) + 1;
                dameos_write_log('auth-forgot-password', 'warning', 'otp_mismatch', 'Submitted password reset OTP did not match.');
                return ['ok' => false, 'code' => 'otp_invalid', 'message' => dameos_error_message('otp_invalid')];
            }

            // DB fallback via `password_resets`
            $user = dameos_auth_find_user($id);
            if ($user !== null && !empty($user['email'])) {
                try {
                    $stmt = auth_db()->prepare('SELECT id, token, expires_at FROM password_resets WHERE email = ? ORDER BY id DESC LIMIT 1');
                    $stmt->execute([strtolower((string) $user['email'])]);
                    $row = $stmt->fetch(PDO::FETCH_ASSOC);
                    if (is_array($row) && strtotime((string) $row['expires_at']) >= time() && hash_equals((string) $row['token'], $submittedHash)) {
                        $_SESSION['auth_reset_otp'] = [
                            'user_id'    => (string) $user['id'],
                            'email'      => strtolower((string) $user['email']),
                            'identifier' => strtolower($id),
                            'otp_hash'   => $submittedHash,
                            'expires_at' => strtotime((string) $row['expires_at']),
                            'attempts'   => 0,
                            'verified'   => true,
                        ];
                        dameos_write_log('auth-forgot-password', 'info', 'otp_verified', 'Password reset OTP verified via DB fallback.', ['user_id' => (string) $user['id']]);
                        return ['ok' => true, 'code' => 'otp_verified', 'message' => dameos_error_message('otp_verified')];
                    }
                } catch (Throwable $e) {
                    // Fall through to invalid
                }
            }

            dameos_write_log('auth-forgot-password', 'warning', 'otp_invalid', 'Invalid or expired password reset OTP.');
            return ['ok' => false, 'code' => 'otp_invalid', 'message' => dameos_error_message('otp_invalid')];
        }
    }

    if (!function_exists('dameos_auth_reset_password')) {
        /**
         * Verifies OTP from session challenge or `password_resets`, updates Argon2id password, and revokes sessions.
         * @return array{ok: bool, code: string}
         */
        function dameos_auth_reset_password(string $identifier, string $otp, string $newPassword, string $confirmPassword): array
        {
            if (strlen($newPassword) < 8 || $newPassword !== $confirmPassword) {
                return ['ok' => false, 'code' => $newPassword !== $confirmPassword ? 'password_mismatch' : 'validation_failed'];
            }

            $verify = dameos_auth_verify_reset_otp($identifier, $otp);
            if (!$verify['ok']) {
                return ['ok' => false, 'code' => $verify['code']];
            }

            $storedUserId = (string) ($_SESSION['auth_reset_otp']['user_id'] ?? '');
            $user         = dameos_auth_find_user($identifier);
            if ($user === null && $storedUserId !== '') {
                try {
                    $st = auth_db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
                    $st->execute([$storedUserId]);
                    $r = $st->fetch(PDO::FETCH_ASSOC);
                    $user = is_array($r) ? $r : null;
                } catch (Throwable $e) {
                    $user = null;
                }
            }
            if ($user === null) {
                return ['ok' => false, 'code' => 'user_not_found'];
            }

            try {
                $conn = auth_db();
                $hash = function_exists('dameos_password_hash')
                    ? dameos_password_hash($newPassword)
                    : password_hash($newPassword, PASSWORD_ARGON2ID);
                $conn->prepare('UPDATE users SET password = ?, failed_attempts = 0 WHERE id = ?')->execute([$hash, $user['id']]);
                $conn->prepare('DELETE FROM user_sessions WHERE user_id = ?')->execute([$user['id']]);
                if (!empty($user['email'])) {
                    try {
                        $conn->prepare('DELETE FROM password_resets WHERE email = ?')->execute([strtolower((string) $user['email'])]);
                    } catch (Throwable $e) {
                        // Best-effort cleanup
                    }
                }
                unset($_SESSION['auth_reset_otp']);
                dameos_write_log('auth-forgot-password', 'info', 'password_updated', 'Password reset completed.', ['user_id' => (string) $user['id']]);
                return ['ok' => true, 'code' => 'password_updated'];
            } catch (Throwable $e) {
                dameos_write_log('auth-forgot-password', 'error', 'reset_failed', 'Failed updating password.', ['error' => $e->getMessage()]);
                return ['ok' => false, 'code' => 'generic_error'];
            }
        }
    }
} elseif ($activePortal === 'admin') {
    // Admin portal uses admin_db() / dai_db() and all shared modules loaded above.
    dameos_start_session();
}


/* ------------------------------------------------------------
 * 7. Global RBAC, Post-Login Redirect & Cloudflare Security Headers
 * ------------------------------------------------------------ */
if (!function_exists('dameos_rbac_can_access_portal')) {
    function dameos_rbac_can_access_portal(string $role, string $portal): bool
    {
        $r = strtolower(trim($role));
        $p = strtolower(trim($portal));
        if ($r === '' || $p === '') {
            return false;
        }
        if ($r === 'admin' || $r === 'super-admin') {
            return true;
        }
        if ($r === 'user') {
            return $p === 'dameosai';
        }
        try {
            $stmt = auth_db()->prepare('SELECT can_access FROM role_portal_permissions WHERE role_slug = ? AND portal = ? LIMIT 1');
            $stmt->execute([$r, $p]);
            return ((int) $stmt->fetchColumn()) === 1;
        } catch (Throwable $e) {
            dameos_write_log('rbac', 'warning', 'rbac_lookup_failed', 'Failed reading role_portal_permissions.', [
                'role'   => $r,
                'portal' => $p,
                'error'  => $e->getMessage(),
            ]);
            return false;
        }
    }
}

if (!function_exists('dameos_rbac_redirect_url_for_role')) {
    function dameos_rbac_redirect_url_for_role(string $role): string
    {
        $urls = dameos_portal_urls();
        $r    = strtolower(trim($role));

        if ($r === 'admin' || $r === 'super-admin') {
            $adminBase = rtrim((string) ($urls['admin'] ?? ''), '/');
            return $adminBase !== '' ? $adminBase . '/index' : '/';
        }
        if ($r === 'user') {
            $siteBase = rtrim((string) ($urls['site'] ?? ''), '/');
            return $siteBase !== '' ? $siteBase . '/' : '/';
        }

        $portalOrder = [
            'central'  => rtrim((string) ($urls['admin'] ?? ''), '/') . '/central/dashboard',
            'web'      => rtrim((string) ($urls['admin'] ?? ''), '/') . '/web/dashboard',
            'policies' => rtrim((string) ($urls['admin'] ?? ''), '/') . '/policies/dashboard',
            'lms'      => rtrim((string) ($urls['lms'] ?? ''), '/') . '/',
            'hrms'     => rtrim((string) ($urls['hrms'] ?? ''), '/') . '/',
            'pms'      => rtrim((string) ($urls['pms'] ?? ''), '/') . '/',
            'support'  => rtrim((string) ($urls['support'] ?? ''), '/') . '/',
        ];

        foreach ($portalOrder as $portalKey => $targetUrl) {
            if (dameos_rbac_can_access_portal($r, $portalKey) && $targetUrl !== '/' && !str_starts_with($targetUrl, '/')) {
                return $targetUrl;
            }
        }

        $siteBase = rtrim((string) ($urls['site'] ?? ''), '/');
        return $siteBase !== '' ? $siteBase . '/' : '/';
    }
}

if (!function_exists('dameos_emit_security_headers')) {
    /**
     * Emits Cloudflare-compatible baseline HTTP security headers (safe when headers not yet sent).
     */
    function dameos_emit_security_headers(): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }
        @header_remove('X-Powered-By');
        @header_remove('Server');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        if (dameos_is_https()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }
}

dameos_emit_security_headers();

if (!function_exists('dameos_sso_current_user')) {
    /**
     * Universal cross-subdomain SSO user resolver (PHP session + `.dameosai.com` JWT cookie fallback).
     * Verifies against `auth_db()` so all 8 portals stay seamlessly authenticated.
     * @return array<string, mixed>|null
     */
    function dameos_sso_current_user(): ?array
    {
        static $resolved = false;
        static $cached   = null;
        if ($resolved) {
            return $cached;
        }
        $resolved = true;

        $uid = (string) ($_SESSION['auth_user_id'] ?? ($_SESSION['user_id'] ?? ''));

        if ($uid === '') {
            $jwt = $_COOKIE['dameosai_jwt'] ?? $_COOKIE['dameosai_jwt_token'] ?? null;
            if (is_string($jwt) && $jwt !== '' && function_exists('dameos_jwt_decode')) {
                $decoded = dameos_jwt_decode($jwt);
                if (is_array($decoded) && !empty($decoded['id']) && !empty($decoded['session_token'])) {
                    try {
                        $tok  = (string) $decoded['session_token'];
                        $stmt = auth_db()->prepare('SELECT id FROM user_sessions WHERE (session_token = ? OR session_token = ?) AND user_id = ? LIMIT 1');
                        $stmt->execute([$tok, hash('sha256', $tok), (string) $decoded['id']]);
                        if ($stmt->fetchColumn()) {
                            $uid = (string) $decoded['id'];
                            $_SESSION['auth_user_id']       = $uid;
                            $_SESSION['user_id']            = $uid;
                            $_SESSION['auth_session_token'] = $tok;
                            $_SESSION['user_session_token'] = $tok;
                        } else {
                            dameos_write_log('sso', 'warning', 'sso_session_missing', 'JWT decoded but no matching user_sessions row found.', ['user_id' => (string) $decoded['id']]);
                        }
                    } catch (Throwable $e) {
                        dameos_write_log('sso', 'error', 'sso_session_query_failed', 'Failed verifying JWT session in auth_db.', ['error' => $e->getMessage()]);
                    }
                } else {
                    dameos_write_log('sso', 'warning', 'sso_jwt_invalid', 'SSO JWT cookie present but failed decode or missing claims.');
                }
            }
        }

        if ($uid === '') {
            return null;
        }

        try {
            $stmt = auth_db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([$uid]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $st  = is_array($row) ? strtolower(trim((string) ($row['status'] ?? 'active'))) : '';
            if (is_array($row) && ($st === '' || $st === 'active')) {
                $_SESSION['auth_user_role'] = (string) ($row['role'] ?? 'user');
                $_SESSION['user_role']      = (string) ($row['role'] ?? 'user');
                $cached = $row;
                return $cached;
            }
        } catch (Throwable $e) {
            dameos_write_log('sso', 'error', 'sso_user_load_failed', 'Failed resolving SSO user.', ['error' => $e->getMessage()]);
        }

        return null;
    }
}


/* ------------------------------------------------------------
 * 8. Unified Cross-Portal Avatar, Initials & Synchronized Profile API
 *    Shared across DameosAI, Admin, LMS, HRMS, PMS, and Support.
 * ------------------------------------------------------------ */
if (!function_exists('dameos_avatars_upload_dir')) {
    function dameos_avatars_upload_dir(): string
    {
        $root = dameos_uploads_root();
        if (!is_dir($root)) {
            @mkdir($root, 0755, true);
        }
        $dir = $root . DIRECTORY_SEPARATOR . 'avatars';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir . DIRECTORY_SEPARATOR;
    }
}

if (!function_exists('dameos_post_exceeded_limit')) {
    /**
     * Detects when PHP silently discarded $_POST and $_FILES because the upload exceeded `post_max_size`.
     */
    function dameos_post_exceeded_limit(): bool
    {
        return (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST')
            && empty($_POST)
            && empty($_FILES)
            && ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0);
    }
}

if (!function_exists('dameos_user_initials')) {
    /**
     * Returns 2-letter uppercase initials strictly from first_name + last_name first letters
     * (falls back to splitting `name`, then `username`, then 'U').
     *
     * @param array<string, mixed> $user
     */
    function dameos_user_initials(array $user): string
    {
        $first = trim((string) ($user['first_name'] ?? ''));
        $last  = trim((string) ($user['last_name'] ?? ''));

        $charAt = static function (string $s): string {
            $s = trim($s);
            if ($s === '') {
                return '';
            }
            return function_exists('mb_substr')
                ? mb_strtoupper(mb_substr($s, 0, 1, 'UTF-8'), 'UTF-8')
                : strtoupper(substr($s, 0, 1));
        };

        if ($first !== '' && $last !== '') {
            return $charAt($first) . $charAt($last);
        }

        $name = trim((string) ($user['name'] ?? ''));
        if ($name !== '') {
            $parts = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if (count($parts) >= 2) {
                return $charAt($parts[0]) . $charAt($parts[count($parts) - 1]);
            }
            if (count($parts) === 1) {
                return function_exists('mb_substr')
                    ? mb_strtoupper(mb_substr($parts[0], 0, 2, 'UTF-8'), 'UTF-8')
                    : strtoupper(substr($parts[0], 0, 2));
            }
        }

        if ($first !== '') {
            return function_exists('mb_substr')
                ? mb_strtoupper(mb_substr($first, 0, 2, 'UTF-8'), 'UTF-8')
                : strtoupper(substr($first, 0, 2));
        }

        $username = trim((string) ($user['username'] ?? ''));
        if ($username !== '') {
            return function_exists('mb_substr')
                ? mb_strtoupper(mb_substr($username, 0, 2, 'UTF-8'), 'UTF-8')
                : strtoupper(substr($username, 0, 2));
        }

        return 'U';
    }
}

if (!function_exists('dameos_user_avatar_url')) {
    /**
     * Resolves a user's DB `profile_image` (or `avatar`) to a canonical cross-subdomain URL
     * served via SITE_URL/uploads/avatars/... (or direct HTTPS URL). Returns '' if unset.
     *
     * @param array<string, mixed> $user
     */
    function dameos_user_avatar_url(array $user): string
    {
        $raw = trim((string) ($user['profile_image'] ?? ($user['avatar'] ?? '')));
        if ($raw === '' || stripos($raw, 'default') !== false) {
            return '';
        }

        if (filter_var($raw, FILTER_VALIDATE_URL) !== false) {
            $scheme = strtolower((string) parse_url($raw, PHP_URL_SCHEME));
            return $scheme === 'https' ? $raw : '';
        }

        $clean = ltrim(str_replace('\\', '/', $raw), '/');
        if ($clean === '' || str_contains($clean, '..')) {
            return '';
        }

        // Legacy LMS `profile-images/...` path -> serve from LMS media endpoint
        if (str_starts_with($clean, 'profile-images/')) {
            $lmsBase = rtrim(dai_lms_url(), '/');
            return ($lmsBase !== '' ? $lmsBase : '') . '/?file=' . rawurlencode($clean);
        }

        if (!str_starts_with($clean, 'uploads/')) {
            $clean = 'uploads/' . $clean;
        }

        $encoded = implode('/', array_map('rawurlencode', explode('/', $clean)));
        $siteBase = rtrim(dai_site_url(), '/');
        $url = ($siteBase !== '' ? $siteBase . '/' : '/') . $encoded;

        // Append filemtime cache-buster when file exists in shared uploads directory
        $sub = preg_replace('#^uploads/#i', '', $clean) ?? '';
        $diskPath = dameos_uploads_root() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $sub);
        if (is_file($diskPath)) {
            $ver = (int) @filemtime($diskPath);
            if ($ver > 0) {
                $url .= '?v=' . $ver;
            }
        }

        return $url;
    }
}

if (!function_exists('dameos_render_avatar')) {
    /**
     * Renders a unified circular avatar: DB profile_image when present, otherwise crisp
     * First+Last initials circle (with automatic `onerror` fallback to initials).
     *
     * @param array<string, mixed> $user
     * @param array{size?: int, font_size?: int, class?: string, alt?: string, id?: string} $opts
     */
    function dameos_render_avatar(array $user, array $opts = []): string
    {
        $size     = max(20, (int) ($opts['size'] ?? 36));
        $fontSize = max(10, (int) ($opts['font_size'] ?? (int) round($size * 0.38)));
        $extraCls = trim((string) ($opts['class'] ?? ''));
        $alt      = trim((string) ($opts['alt'] ?? ((string) ($user['name'] ?? 'User'))));
        $imgId    = trim((string) ($opts['id'] ?? ''));

        $initials = dameos_user_initials($user);
        $url      = dameos_user_avatar_url($user);

        $wrapStyle = sprintf(
            'width:%dpx;height:%dpx;min-width:%dpx;min-height:%dpx;border-radius:9999px;overflow:hidden;display:inline-flex;align-items:center;justify-content:center;position:relative;flex-shrink:0;background:linear-gradient(135deg,#0066ff,#2563eb);color:#ffffff;font-weight:700;font-size:%dpx;letter-spacing:0.03em;line-height:1;user-select:none;border:2px solid rgba(0,102,255,0.18);',
            $size,
            $size,
            $size,
            $size,
            $fontSize
        );
        $imgStyle = 'width:100%;height:100%;object-fit:cover;display:block;';
        $fbStyle  = 'width:100%;height:100%;display:none;align-items:center;justify-content:center;';
        $clsAttr  = 'dameos-avatar' . ($extraCls !== '' ? ' ' . h($extraCls) : '');
        $idAttr   = $imgId !== '' ? ' id="' . h($imgId) . '"' : '';

        if ($url !== '') {
            return '<span class="' . $clsAttr . '" style="' . $wrapStyle . '">'
                . '<img' . $idAttr . ' src="' . h($url) . '" alt="' . h($alt) . '" style="' . $imgStyle . '" decoding="async" onerror="this.style.display=\'none\';if(this.nextElementSibling){this.nextElementSibling.style.display=\'flex\';}">'
                . '<span class="dameos-avatar-initials" style="' . $fbStyle . '">' . h($initials) . '</span>'
                . '</span>';
        }

        return '<span class="' . $clsAttr . '" style="' . $wrapStyle . '" aria-label="' . h($alt) . '">'
            . '<span' . $idAttr . ' class="dameos-avatar-initials" style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;">' . h($initials) . '</span>'
            . '</span>';
    }
}

if (!function_exists('dameos_profile_load_user')) {
    /**
     * Fetches the authoritative synchronized user profile row directly from `auth_db().users`.
     * @return array<string, mixed>|null
     */
    function dameos_profile_load_user(string $userId): ?array
    {
        if (trim($userId) === '') {
            return null;
        }
        try {
            $stmt = auth_db()->prepare(
                'SELECT id, username, first_name, last_name, name, email, phone, company_name, role, profile_image, country_code, currency_code, status, created_at
                 FROM users WHERE id = ? LIMIT 1'
            );
            $stmt->execute([$userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return null;
            }
            // Keep LMS `avatar` alias in sync
            $row['avatar'] = $row['profile_image'] ?? '';
            return $row;
        } catch (Throwable $e) {
            dameos_write_log('profile', 'error', 'profile_load_failed', 'Failed loading user profile.', ['user_id' => $userId, 'error' => $e->getMessage()]);
            return null;
        }
    }
}

if (!function_exists('dameos_profile_save_avatar')) {
    /**
     * Validates and stores an uploaded avatar into shared `/uploads/avatars/` and updates `auth_db().users.profile_image`.
     * @param array<string, mixed> $file
     * @return array{ok: bool, error: string, path: string}
     */
    function dameos_profile_save_avatar(string $userId, array $file, string $currentImage = ''): array
    {
        $errCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errCode !== UPLOAD_ERR_OK) {
            $errMap = [
                UPLOAD_ERR_INI_SIZE   => 'Selected image exceeds the server upload limit. Please choose a smaller image.',
                UPLOAD_ERR_FORM_SIZE  => 'Selected image exceeds the allowed form upload limit.',
                UPLOAD_ERR_PARTIAL    => 'The image upload was interrupted. Please try again.',
                UPLOAD_ERR_NO_FILE    => 'Please select an image file to upload.',
                UPLOAD_ERR_NO_TMP_DIR => 'Server temporary upload directory is missing.',
                UPLOAD_ERR_CANT_WRITE => 'Server could not write the uploaded file to disk.',
                UPLOAD_ERR_EXTENSION  => 'A server extension blocked this file upload.',
            ];
            $msg = $errMap[$errCode] ?? 'Please select a valid image file to upload.';
            dameos_write_log('profile', 'warning', 'avatar_upload_error', $msg, ['user_id' => $userId, 'error_code' => $errCode]);
            return ['ok' => false, 'error' => $msg, 'path' => ''];
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            return ['ok' => false, 'error' => 'Uploaded temporary file was not found. Please try again.', 'path' => ''];
        }
        if ((int) ($file['size'] ?? 0) > 5 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'Profile image must be smaller than 5MB.', 'path' => ''];
        }

        // Detect authoritative MIME type with safe fallbacks if fileinfo is unavailable
        $mime = '';
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = strtolower(trim((string) @finfo_file($finfo, $tmpPath)));
                @finfo_close($finfo);
            }
        }
        if ($mime === '' || $mime === 'application/octet-stream') {
            $imgInfo = @getimagesize($tmpPath);
            if (is_array($imgInfo) && !empty($imgInfo['mime'])) {
                $mime = strtolower(trim((string) $imgInfo['mime']));
            }
        }
        if ($mime === '' && function_exists('mime_content_type')) {
            $mime = strtolower(trim((string) @mime_content_type($tmpPath)));
        }

        $mimeAliases = [
            'image/pjpeg' => 'image/jpeg',
            'image/jpg'   => 'image/jpeg',
            'image/x-png' => 'image/png',
        ];
        if (isset($mimeAliases[$mime])) {
            $mime = $mimeAliases[$mime];
        }

        $mimeToExt = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
        ];
        if (!isset($mimeToExt[$mime])) {
            dameos_write_log('profile', 'warning', 'avatar_invalid_mime', 'Rejected unsupported avatar MIME type.', ['user_id' => $userId, 'mime' => $mime, 'name' => (string) ($file['name'] ?? '')]);
            return ['ok' => false, 'error' => 'Only JPG, PNG, WEBP, and GIF images are allowed.', 'path' => ''];
        }

        $uploadDir = dameos_avatars_upload_dir();
        if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
            @chmod($uploadDir, 0755);
        }
        if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
            dameos_write_log('profile', 'error', 'avatar_dir_unwritable', 'Avatars upload directory is not writable.', [
                'user_id'     => $userId,
                'upload_dir'  => $uploadDir,
                'is_dir'      => is_dir($uploadDir),
                'is_writable' => is_writable($uploadDir),
            ]);
            return ['ok' => false, 'error' => 'Uploads directory is not writable. Please check folder permissions for uploads/avatars.', 'path' => ''];
        }

        $safeExt  = $mimeToExt[$mime];
        $filename = 'avatar_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $userId) . '_' . bin2hex(random_bytes(6)) . '.' . $safeExt;
        $destPath = $uploadDir . $filename;

        $moved = is_uploaded_file($tmpPath)
            ? @move_uploaded_file($tmpPath, $destPath)
            : @rename($tmpPath, $destPath);
        if (!$moved) {
            // Fallback copy+unlink if cross-device temp directory blocked move
            if (@copy($tmpPath, $destPath)) {
                @unlink($tmpPath);
                $moved = true;
            }
        }
        if (!$moved || !is_file($destPath)) {
            $lastErr = error_get_last();
            dameos_write_log('profile', 'error', 'avatar_move_failed', 'Unable to save uploaded avatar file.', [
                'user_id'    => $userId,
                'upload_dir' => $uploadDir,
                'php_error'  => is_array($lastErr) ? ($lastErr['message'] ?? '') : '',
            ]);
            return ['ok' => false, 'error' => 'Unable to save the uploaded image. Check uploads/avatars permissions.', 'path' => ''];
        }
        @chmod($destPath, 0644);

        $dbPath = 'uploads/avatars/' . $filename;
        try {
            auth_db()->prepare('UPDATE users SET profile_image = ? WHERE id = ?')->execute([$dbPath, $userId]);
        } catch (Throwable $e) {
            @unlink($destPath);
            dameos_write_log('profile', 'error', 'avatar_db_failed', 'Failed saving avatar path to DB.', ['user_id' => $userId, 'error' => $e->getMessage()]);
            return ['ok' => false, 'error' => 'Database error while saving profile image.', 'path' => ''];
        }

        // Remove previous local avatar if present
        $prev = trim(str_replace('\\', '/', $currentImage));
        if ($prev !== '' && str_starts_with($prev, 'uploads/avatars/')) {
            $oldFile = $uploadDir . basename($prev);
            if ($oldFile !== $destPath && is_file($oldFile)) {
                @unlink($oldFile);
            }
        }

        dameos_write_log('profile', 'info', 'avatar_updated', 'User profile avatar updated.', ['user_id' => $userId, 'path' => $dbPath]);
        return ['ok' => true, 'error' => '', 'path' => $dbPath];
    }
}

if (!function_exists('dameos_profile_update')) {
    /**
     * Authoritative cross-portal profile update handler (syncs `auth_db().users` across DameosAI, Admin, and LMS).
     * Never modifies `role`. Supports simultaneous bio + avatar update OR standalone avatar upload.
     *
     * @param array<string, mixed> $post
     * @param array<string, mixed>|null $avatarFile
     * @return array{ok: bool, error: string, success: string, user: array<string, mixed>|null}
     */
    function dameos_profile_update(string $userId, array $post, ?array $avatarFile = null): array
    {
        $existing = dameos_profile_load_user($userId);
        if ($existing === null) {
            return ['ok' => false, 'error' => 'Account record not found.', 'success' => '', 'user' => null];
        }

        // Standalone avatar-only upload (triggered by "Upload Photo Now" button in Edit mode)
        $isAvatarOnly = !empty($post['upload_avatar']);
        if ($isAvatarOnly) {
            if (!is_array($avatarFile)) {
                return ['ok' => false, 'error' => 'Please choose an image file first.', 'success' => '', 'user' => $existing];
            }
            $up = dameos_profile_save_avatar($userId, $avatarFile, (string) ($existing['profile_image'] ?? ''));
            if (!$up['ok']) {
                return ['ok' => false, 'error' => $up['error'], 'success' => '', 'user' => $existing];
            }
            $fresh = dameos_profile_load_user($userId) ?? $existing;
            return ['ok' => true, 'error' => '', 'success' => 'Profile photo updated successfully.', 'user' => $fresh];
        }

        $firstName   = trim((string) ($post['first_name'] ?? ''));
        $lastName    = trim((string) ($post['last_name'] ?? ''));
        $username    = trim((string) ($post['username'] ?? ''));
        $email       = strtolower(trim((string) ($post['email'] ?? '')));
        $companyName = trim((string) ($post['company_name'] ?? ''));

        // Build normalized phone from country_code + phone_local OR direct phone field
        $dial       = trim((string) ($post['country_code'] ?? ''));
        $localPhone = (string) preg_replace('/\D+/', '', (string) ($post['phone_local'] ?? ''));
        $rawPhone   = trim((string) ($post['phone'] ?? ''));
        if ($localPhone !== '') {
            $dialClean = '+' . ltrim((string) preg_replace('/\D+/', '', $dial !== '' ? $dial : '+92'), '+');
            $phone = $dialClean . $localPhone;
        } else {
            $phone = (string) preg_replace('/[\s().-]+/', '', $rawPhone);
        }
        $phoneDigits = (string) preg_replace('/\D+/', '', $phone);

        if ($firstName === '' || $lastName === '') {
            return ['ok' => false, 'error' => 'First name and last name are required.', 'success' => '', 'user' => $existing];
        }
        if ($username === '' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,29}$/', $username)) {
            return ['ok' => false, 'error' => 'Username must be 3-30 characters (letters, numbers, dots, underscores, or hyphens).', 'success' => '', 'user' => $existing];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Please enter a valid email address.', 'success' => '', 'user' => $existing];
        }
        if ($phone !== '' && (strlen($phoneDigits) < 7 || strlen($phoneDigits) > 15)) {
            return ['ok' => false, 'error' => 'Please enter a valid mobile number with country code.', 'success' => '', 'user' => $existing];
        }

        try {
            $conn = auth_db();

            // Check email uniqueness
            $stEmail = $conn->prepare('SELECT id FROM users WHERE LOWER(email) = ? AND id <> ? LIMIT 1');
            $stEmail->execute([$email, $userId]);
            if ($stEmail->fetchColumn() !== false) {
                return ['ok' => false, 'error' => 'This email address is already in use by another account.', 'success' => '', 'user' => $existing];
            }

            // Check username uniqueness
            $stUser = $conn->prepare('SELECT id FROM users WHERE LOWER(username) = ? AND id <> ? LIMIT 1');
            $stUser->execute([strtolower($username), $userId]);
            if ($stUser->fetchColumn() !== false) {
                return ['ok' => false, 'error' => 'This username is already taken. Please choose another one.', 'success' => '', 'user' => $existing];
            }

            // Check phone uniqueness (when provided)
            if ($phoneDigits !== '') {
                $stPhone = $conn->prepare("SELECT id FROM users WHERE REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(phone, ''), '+', ''), ' ', ''), '-', ''), '(', ''), ')', '') = ? AND id <> ? LIMIT 1");
                $stPhone->execute([$phoneDigits, $userId]);
                if ($stPhone->fetchColumn() !== false) {
                    return ['ok' => false, 'error' => 'This mobile number is already linked to another account.', 'success' => '', 'user' => $existing];
                }
            }

            // Handle optional avatar included in the same form submit
            if (is_array($avatarFile) && ($avatarFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $up = dameos_profile_save_avatar($userId, $avatarFile, (string) ($existing['profile_image'] ?? ''));
                if (!$up['ok']) {
                    return ['ok' => false, 'error' => $up['error'], 'success' => '', 'user' => $existing];
                }
            }

            $fullName = trim($firstName . ' ' . $lastName);
            $conn->prepare(
                'UPDATE users SET first_name = ?, last_name = ?, name = ?, username = ?, email = ?, phone = ?, company_name = ? WHERE id = ?'
            )->execute([
                $firstName,
                $lastName,
                $fullName,
                $username,
                $email,
                $phone !== '' ? $phone : null,
                $companyName !== '' ? $companyName : null,
                $userId,
            ]);

            $fresh = dameos_profile_load_user($userId) ?? $existing;
            $_SESSION['user_name'] = $fullName;
            dameos_write_log('profile', 'info', 'profile_updated', 'Synchronized user profile updated.', ['user_id' => $userId]);

            return ['ok' => true, 'error' => '', 'success' => 'Profile updated successfully.', 'user' => $fresh];
        } catch (Throwable $e) {
            dameos_write_log('profile', 'error', 'profile_update_failed', 'Failed updating user profile.', ['user_id' => $userId, 'error' => $e->getMessage()]);
            return ['ok' => false, 'error' => 'Failed to update profile details. Please try again.', 'success' => '', 'user' => $existing];
        }
    }
}
