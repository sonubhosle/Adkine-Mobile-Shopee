<?php
/**
 * Copy this file to config.local.php and fill in your real credentials.
 * config.local.php is ignored by .gitignore.
 */

define('DB_HOST', '127.0.0.1');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'mobileshop2');
define('DB_PORT', 3306);

define('APP_ENV', 'production');
define('APP_DEBUG', false);
define('SITE_URL', 'https://yourdomain.com');
define('BASE_PATH', '');

// Razorpay
define('RAZORPAY_KEY_ID', '');
define('RAZORPAY_KEY_SECRET', '');
define('RAZORPAY_WEBHOOK_SECRET', '');

// Mail (SMTP)
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', '');
define('SMTP_PASSWORD', '');
define('SMTP_FROM_EMAIL', '');
define('SMTP_FROM_NAME', 'Adkine Mobile Shopee');
define('MAIL_DRIVER', 'smtp');
