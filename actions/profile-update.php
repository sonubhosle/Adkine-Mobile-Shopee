<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notification-service.php';

session_init();
require_auth();

$userId = auth_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid security token.');
        redirect('/account.php');
    }

    $fullName = trim($_POST['full_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');

    if ($fullName === '' || normalized_indian_phone($phone) === null) {
        set_flash('error', 'Enter your full name and a valid 10-digit Indian mobile number.');
        redirect('/account.php');
    }

    db_query("UPDATE users SET full_name = ?, phone = ?, updated_at = NOW() WHERE id = ?", [$fullName, $phone, $userId]);
    $_SESSION['auth_user']['full_name'] = $fullName;
    $_SESSION['auth_user']['phone'] = $phone;

    set_flash('success', 'Profile information updated successfully.');
}

redirect('/account.php');

