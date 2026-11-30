<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notification-service.php';

session_init();
require_auth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf()) {
    set_flash('error', 'Invalid security token. Please try again.');
    redirect('/account.php');
}

$userId = (int) auth_id();
$language = ($_POST['preferred_language'] ?? 'en') === 'mr' ? 'mr' : 'en';
$twoFactor = isset($_POST['two_factor_enabled']) ? 1 : 0;
$emailUpdates = isset($_POST['email_updates']) ? 1 : 0;
$smsUpdates = isset($_POST['sms_updates']) ? 1 : 0;
$emailMarketing = isset($_POST['email_marketing']) ? 1 : 0;
$smsMarketing = isset($_POST['sms_marketing']) ? 1 : 0;
$smsSecurity = isset($_POST['sms_security']) ? 1 : 0;
$user = db_fetch_one('SELECT phone FROM users WHERE id = ?', [$userId]);

if (($twoFactor || $smsUpdates || $smsMarketing || $smsSecurity) && empty(normalized_indian_phone((string) ($user['phone'] ?? '')))) {
    set_flash('error', 'Add a valid 10-digit Indian mobile number before enabling SMS or two-step verification.');
    redirect('/account.php');
}

db_transaction(static function () use ($userId, $language, $emailUpdates, $smsUpdates, $emailMarketing, $smsMarketing, $smsSecurity, $twoFactor): void {
    db_query(
        'INSERT INTO user_notification_preferences (user_id, preferred_language, email_updates, sms_updates, email_marketing, sms_marketing, sms_security) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE preferred_language = VALUES(preferred_language), email_updates = VALUES(email_updates), sms_updates = VALUES(sms_updates), email_marketing = VALUES(email_marketing), sms_marketing = VALUES(sms_marketing), sms_security = VALUES(sms_security)',
        [$userId, $language, $emailUpdates, $smsUpdates, $emailMarketing, $smsMarketing, $smsSecurity]
    );
    db_query('UPDATE users SET two_factor_enabled = ?, updated_at = NOW() WHERE id = ?', [$twoFactor, $userId]);
});

$_SESSION['preferred_language'] = $language;
set_flash('success', 'Notification and security preferences saved.');
redirect('/account.php');
