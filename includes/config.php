<?php
/**
 * Application configuration.
 * Safe to commit to Git: secrets belong in includes/config.local.php (gitignored)
 * or server environment variables.
 */

if (is_file(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}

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

function config_define(string $key, mixed $value): void
{
    if (!defined($key)) {
        define($key, $value);
    }
}

config_define('ROOT_PATH', dirname(__DIR__));

// Database
config_define('DB_HOST', (string) config_value('DB_HOST', '127.0.0.1'));
config_define('DB_USER', (string) config_value('DB_USER', 'root'));
config_define('DB_PASS', (string) config_value('DB_PASS', ''));
config_define('DB_NAME', (string) config_value('DB_NAME', 'mobileshop2'));
config_define('DB_PORT', (int) config_value('DB_PORT', 3306));
config_define('DB_CHARSET', 'utf8mb4');

// Application
config_define('APP_ENV', (string) config_value('APP_ENV', 'production'));
config_define('APP_DEBUG', config_bool('APP_DEBUG', false));
config_define('SITE_URL', rtrim((string) config_value('SITE_URL', 'http://localhost/MobileShop2'), '/'));
config_define('BASE_PATH', rtrim((string) config_value('BASE_PATH', '/MobileShop2'), '/'));

// Paths and session
config_define('UPLOAD_DIR', __DIR__ . '/../uploads/');
config_define('UPLOAD_MAX_SIZE', 5242880);
config_define('LOGS_PATH', ROOT_PATH . '/logs');
config_define('SESSION_NAME', (string) config_value('SESSION_NAME', 'APEX_SESSION'));
config_define('SESSION_LIFETIME', (int) config_value('SESSION_LIFETIME', 86400));

// Authentication
config_define('OTP_EXPIRY_MINUTES', (int) config_value('OTP_EXPIRY_MINUTES', 10));
config_define('OTP_MAX_ATTEMPTS', (int) config_value('OTP_MAX_ATTEMPTS', 4));

// Payments (set real keys in config.local.php or environment variables)
config_define('RAZORPAY_KEY_ID', (string) config_value('RAZORPAY_KEY_ID', ''));
config_define('RAZORPAY_KEY_SECRET', (string) config_value('RAZORPAY_KEY_SECRET', ''));
config_define('RAZORPAY_WEBHOOK_SECRET', (string) config_value('RAZORPAY_WEBHOOK_SECRET', ''));

// Mail (set real SMTP credentials in config.local.php or environment variables)
config_define('SMTP_HOST', (string) config_value('SMTP_HOST', 'smtp.gmail.com'));
config_define('SMTP_PORT', (int) config_value('SMTP_PORT', 587));
config_define('SMTP_USERNAME', (string) config_value('SMTP_USERNAME', ''));
config_define('SMTP_PASSWORD', (string) config_value('SMTP_PASSWORD', ''));
config_define('SMTP_FROM_EMAIL', (string) config_value('SMTP_FROM_EMAIL', ''));
config_define('SMTP_FROM_NAME', (string) config_value('SMTP_FROM_NAME', 'Adkine Mobile Shopee'));
config_define('MAIL_DRIVER', (string) config_value('MAIL_DRIVER', 'smtp'));

if (!ini_get('zlib.output_compression')) {
    ini_set('zlib.output_compression', '1');
    ini_set('zlib.output_compression_level', '6');
}
