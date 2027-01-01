<?php
declare(strict_types=1);

/* ============================================================
 * 1. Dependencies
 * ============================================================ */
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'db' . DIRECTORY_SEPARATOR . 'db.php';

/* ============================================================
 * 2. Structured Logging (logs/error-message.log)
 * ============================================================ */
if (!function_exists('dameos_error_log')) {
    /**
     * @param array<string, mixed> $context
     */
    function dameos_error_log(string $level, string $event, string $message, array $context = []): void
    {
        $logDir = dameos_base_path() . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }

        // Minor: Strip sensitive values so user-facing error logs never leak secrets.
        foreach (['password', 'pass', 'token', 'secret', 'otp', 'jwt', 'hash'] as $blocked) {
            unset($context[$blocked]);
        }

        $entry = array_merge([
            'ts'         => gmdate('Y-m-d\TH:i:s\Z'),
            'level'      => strtolower($level),
            'request_id' => dameos_request_id(),
            'component'  => 'error_message',
            'event'      => $event,
            'message'    => $message,
            'script'     => $_SERVER['SCRIPT_NAME'] ?? (PHP_SAPI === 'cli' ? 'cli' : 'unknown'),
        ], $context);

        $line = json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL;
        @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'error-message.log', $line, FILE_APPEND | LOCK_EX);
    }
}

/* ============================================================
 * 3. Centralized Message Catalog (Auth, Admin & Shared)
 * ============================================================ */
if (!function_exists('dameos_message_catalog')) {
    /**
     * @return array<string, string>
     */
    function dameos_message_catalog(): array
    {
        return [
            // Shared
            'generic_error'         => 'Something went wrong. Please try again.',
            'csrf_invalid'          => 'Your session expired. Please refresh and try again.',
            'rate_limited'          => 'Too many attempts. Please wait a moment and try again.',
            'unauthorized'          => 'You do not have permission to perform this action.',
            'validation_failed'     => 'Please check the highlighted fields and try again.',
            'service_unavailable'   => 'This service is temporarily unavailable. Please try again shortly.',

            // Auth
            'invalid_credentials'     => 'Invalid email/username or password.',
            'account_inactive'        => 'Your account is not active yet. Please verify your email.',
            'account_inactive_resent' => 'Your account is not active yet. A fresh activation link has been sent to your email.',
            'activation_email_sent'   => 'Account created! Please check your email and click the activation link to activate your account.',
            'activation_email_failed' => 'Account created, but we could not send the activation email right now. Please try signing in to resend it.',
            'username_taken'          => 'This username is already taken. Please choose another one.',
            'email_taken'             => 'An account with this email already exists. Please sign in instead.',
            'phone_taken'             => 'This phone number is already linked to another account.',
            'account_suspended'       => 'Your account has been suspended. Please contact support.',
            'account_activated'       => 'Your account has been activated. You can now sign in.',
            'account_already_active'  => 'Your account is already activated. Please sign in.',
            'activation_expired'      => 'This activation link has expired or is invalid.',
            'recaptcha_failed'        => 'Please complete the reCAPTCHA verification.',
            'otp_invalid'             => 'The verification code is invalid or expired.',
            'otp_sent'                => 'A verification code has been sent.',
            'otp_email_sent'          => 'A 6-digit verification code has been sent to your email address.',
            'otp_whatsapp_sent'       => 'A 6-digit verification code has been sent to your WhatsApp.',
            'otp_verified'            => 'Verification code confirmed. You may now set your new password.',
            'otp_cooldown'            => 'Please wait before requesting another verification code.',
            'otp_phone_missing'       => 'No WhatsApp or phone number is linked to this account. Please try Email instead.',
            'otp_delivery_failed'     => 'We could not deliver the verification code right now. Please try again or switch channels.',
            'user_not_found'          => 'We could not find an account matching that username or email.',
            'password_mismatch'       => 'Passwords do not match.',
            'password_updated'        => 'Your password has been updated. You can now sign in.',
            'oauth_unavailable'       => 'Social sign-in is currently unavailable. Please use another method.',
            'oauth_failed'            => 'Unable to complete social sign-in. Please try again.',
            'unsupported_provider'    => 'The selected sign-in provider is not supported.',
            'provider_not_configured' => 'This sign-in provider is not configured yet.',
            'oauth_cancelled'         => 'Social sign-in was cancelled. Please try again.',
            'oauth_invalid_state'     => 'Your sign-in session expired or could not be verified.',
            'oauth_token_failed'      => 'Unable to verify your social sign-in response.',
            'oauth_profile_failed'    => 'Unable to retrieve your account profile from the provider.',
            'oauth_ok'                => 'Social account verified successfully.',

            // Admin
            'admin_required'        => 'Administrator access is required.',
            'admin_saved'           => 'Changes saved successfully.',
            'admin_deleted'         => 'Record removed successfully.',
            'admin_not_found'       => 'The requested record could not be found.',
            'admin_email_failed'    => 'Unable to send the email right now. Please check the SMTP log.',
            'admin_email_sent'      => 'Email sent successfully.',
        ];
    }
}

if (!function_exists('dameos_error_message')) {
    function dameos_error_message(string $key, string $fallback = ''): string
    {
        $catalog = dameos_message_catalog();
        $normalized = strtolower(trim($key));

        if (isset($catalog[$normalized])) {
            return $catalog[$normalized];
        }

        return $fallback !== '' ? $fallback : $catalog['generic_error'];
    }
}

/* ============================================================
 * 4. Unified Session Flash Helpers & Notice Renderer
 * ============================================================ */
if (!function_exists('dameos_flash_set')) {
    function dameos_flash_set(string $type, string $message): void
    {
        $allowed = ['error', 'success', 'warning', 'info'];
        $safeType = in_array(strtolower(trim($type)), $allowed, true) ? strtolower(trim($type)) : 'info';
        $_SESSION['toast_type']    = $safeType;
        $_SESSION['toast_message'] = $message;
    }
}

if (!function_exists('dameos_flash_consume')) {
    /**
     * @return array{type: string, message: string}|null
     */
    function dameos_flash_consume(): ?array
    {
        if (empty($_SESSION['toast_message'])) {
            return null;
        }

        $allowed = ['error', 'success', 'warning', 'info'];
        $rawType = strtolower(trim((string) ($_SESSION['toast_type'] ?? 'info')));
        $notice = [
            'type'    => in_array($rawType, $allowed, true) ? $rawType : 'info',
            'message' => (string) $_SESSION['toast_message'],
        ];

        unset($_SESSION['toast_message'], $_SESSION['toast_type']);
        return $notice;
    }
}

if (!function_exists('dameos_render_notice')) {
    function dameos_render_notice(string $type, string $message): string
    {
        $message = trim($message);
        if ($message === '') {
            return '';
        }

        $styles = [
            'error'   => 'border-color:#fecaca;background:#fef2f2;color:#991b1b;',
            'success' => 'border-color:#bbf7d0;background:#f0fdf4;color:#166534;',
            'warning' => 'border-color:#fde68a;background:#fffbeb;color:#92400e;',
            'info'    => 'border-color:#bfdbfe;background:#eff6ff;color:#1e40af;',
        ];

        $safeType = array_key_exists(strtolower(trim($type)), $styles) ? strtolower(trim($type)) : 'info';
        $role     = $safeType === 'error' ? 'alert' : 'status';
        $escMsg   = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');

        // Minor: Inline palette guarantees consistent look across auth and admin pages.
        return sprintf(
            '<div class="dameos-notice dameos-notice-%s" role="%s" aria-live="polite" style="display:flex;align-items:flex-start;gap:10px;padding:12px 14px;border:1px solid;border-radius:12px;font-size:13px;line-height:1.45;margin-bottom:16px;%s"><span>%s</span></div>',
            $safeType,
            $role,
            $styles[$safeType],
            $escMsg
        );
    }
}

if (!function_exists('dameos_render_flash_notice')) {
    /**
     * Consumes the session flash message (if any) and renders it with dameos_render_notice().
     */
    function dameos_render_flash_notice(): string
    {
        $notice = dameos_flash_consume();
        if ($notice === null) {
            return '';
        }
        return dameos_render_notice($notice['type'], $notice['message']);
    }
}
