<?php
/**
 * Application configuration.
 *
 * Application runtime configuration.
 */

function config_value(string $key, mixed $default = null): mixed
{
    $environmentValue = getenv($key);
    if ($environmentValue !== false && $environmentValue !== '') {
        return $environmentValue;
    }

    return $default;
}

function config_bool(string $key, bool $default = false): bool
{
    $value = config_value($key, $default ? 'true' : 'false');
    return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
}

define('ROOT_PATH', dirname(__DIR__));

// Database
define('DB_HOST', (string) config_value('DB_HOST', '127.0.0.1'));
define('DB_USER', (string) config_value('DB_USER', 'root'));
define('DB_PASS', (string) config_value('DB_PASS', ''));
define('DB_NAME', (string) config_value('DB_NAME', 'mobileshop2'));
define('DB_PORT', (int) config_value('DB_PORT', 3306));
define('DB_CHARSET', 'utf8mb4');

// Application
define('APP_ENV', (string) config_value('APP_ENV', 'development'));
define('APP_DEBUG', config_bool('APP_DEBUG', true));
define('SITE_URL', rtrim((string) config_value('SITE_URL', 'http://localhost/MobileShop2'), '/'));
define('BASE_PATH', rtrim((string) config_value('BASE_PATH', '/MobileShop2'), '/'));

// Paths and session
define('UPLOAD_DIR', __DIR__ . '/../uploads/');
define('UPLOAD_MAX_SIZE', 5242880);
define('LOGS_PATH', ROOT_PATH . '/logs');
define('SESSION_NAME', (string) config_value('SESSION_NAME', 'APEX_SESSION'));
define('SESSION_LIFETIME', (int) config_value('SESSION_LIFETIME', 86400));

// Request-wide rate limiting (per source IP). Override with environment values
// when deploying behind a higher-traffic web server or a trusted proxy.
define('RATE_LIMIT_ENABLED', config_bool('RATE_LIMIT_ENABLED', true));
define('RATE_LIMIT_WINDOW_SECONDS', max(1, (int) config_value('RATE_LIMIT_WINDOW_SECONDS', 60)));
define('RATE_LIMIT_REQUESTS_PER_WINDOW', max(1, (int) config_value('RATE_LIMIT_REQUESTS_PER_WINDOW', 180)));
define('RATE_LIMIT_WRITE_REQUESTS_PER_WINDOW', max(1, (int) config_value('RATE_LIMIT_WRITE_REQUESTS_PER_WINDOW', 60)));

// Authentication
define('OTP_EXPIRY_MINUTES', (int) config_value('OTP_EXPIRY_MINUTES', 10));
define('OTP_MAX_ATTEMPTS', (int) config_value('OTP_MAX_ATTEMPTS', 4));
define('DELIVERY_CONFIRMATION_EXPIRY_DAYS', (int) config_value('DELIVERY_CONFIRMATION_EXPIRY_DAYS', 7));
define('DELIVERY_CONFIRMATION_MAX_ATTEMPTS', (int) config_value('DELIVERY_CONFIRMATION_MAX_ATTEMPTS', 4));

// Payments (managed via Admin -> Store Settings; env vars optional)
define('RAZORPAY_KEY_ID', (string) config_value('RAZORPAY_KEY_ID', ''));
define('RAZORPAY_KEY_SECRET', (string) config_value('RAZORPAY_KEY_SECRET', ''));
define('RAZORPAY_WEBHOOK_SECRET', (string) config_value('RAZORPAY_WEBHOOK_SECRET', ''));

// Mail (managed via Admin -> Store Settings; env vars optional)
define('SMTP_HOST', (string) config_value('SMTP_HOST', 'smtp.gmail.com'));
define('SMTP_PORT', (int) config_value('SMTP_PORT', 587));
define('SMTP_USERNAME', (string) config_value('SMTP_USERNAME', ''));
define('SMTP_PASSWORD', (string) config_value('SMTP_PASSWORD', ''));
define('SMTP_FROM_EMAIL', (string) config_value('SMTP_FROM_EMAIL', ''));
define('SMTP_FROM_NAME', (string) config_value('SMTP_FROM_NAME', 'Adkine Mobile Shopee'));
define('MAIL_DRIVER', (string) config_value('MAIL_DRIVER', 'smtp'));

// SMS (Fast2SMS — managed via Admin -> Store Settings; env vars optional)
define('SMS_DRIVER', (string) config_value('SMS_DRIVER', 'http'));
define('SMS_PROVIDER', (string) config_value('SMS_PROVIDER', 'fast2sms'));
define('SMS_GATEWAY_URL', (string) config_value('SMS_GATEWAY_URL', 'https://www.fast2sms.com/dev/bulkV2'));
define('SMS_API_KEY', (string) config_value('SMS_API_KEY', ''));
define('SMS_SENDER_ID', (string) config_value('SMS_SENDER_ID', 'Adkine Mobile Shopee'));

if (!ini_get('zlib.output_compression')) {
    ini_set('zlib.output_compression', '1');
    ini_set('zlib.output_compression_level', '6');
}

require_once __DIR__ . '/request-guard.php';
