<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

session_init();
require_auth();

$userId = auth_id();
$orderId = (int)($_POST['order_id'] ?? 0);

if ($orderId > 0 && verify_csrf()) {
    $order = db_fetch_one("SELECT id, order_status FROM orders WHERE id = ? AND user_id = ?", [$orderId, $userId]);
    if ($order && in_array($order['order_status'], ['pending', 'processing'], true)) {
        $existing = db_fetch_one('SELECT status FROM order_cancellation_requests WHERE order_id = ?', [$orderId]);
        if ($existing && $existing['status'] === 'pending') {
            set_flash('info', 'Your cancellation request is already awaiting review.');
        } else {
            db_query("INSERT INTO order_cancellation_requests (order_id, requested_by, status, requested_at) VALUES (?, ?, 'pending', NOW()) ON DUPLICATE KEY UPDATE requested_by = VALUES(requested_by), status = 'pending', requested_at = NOW(), reviewed_by = NULL, reviewed_at = NULL, review_note = NULL", [$orderId, $userId]);
            db_query("INSERT INTO order_status_history (order_id, old_status, new_status, comment, changed_by) VALUES (?, ?, ?, 'Cancellation requested by customer.', ?)", [$orderId, $order['order_status'], $order['order_status'], $userId]);
            set_flash('success', 'Your cancellation request was sent to the store for approval.');
        }
    } else {
        set_flash('error', 'This order cannot be cancelled.');
    }
}

redirect('/orders.php');

