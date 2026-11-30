<?php
/**
 * Sends the one-time delivery code when an order is dispatched. The customer
 * gives this code to the assigned delivery agent at handover.
 */

function send_delivery_confirmation_code(array $order): void
{
    require_once __DIR__ . '/mailer.php';

    $customer = db_fetch_one('SELECT id, email, full_name FROM users WHERE id = ? LIMIT 1', [(int) $order['user_id']]);
    if (!$customer || !filter_var($customer['email'], FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('The order customer does not have a valid email address.');
    }

    $code = (string) random_int(100000, 999999);
    db_query(
        'INSERT INTO order_delivery_confirmations (order_id, code_hash, attempts, expires_at, sent_at) VALUES (?, ?, 0, DATE_ADD(NOW(), INTERVAL ? DAY), NOW()) ON DUPLICATE KEY UPDATE code_hash = VALUES(code_hash), attempts = 0, expires_at = VALUES(expires_at), sent_at = NOW(), confirmed_at = NULL, confirmed_by = NULL',
        [(int) $order['id'], password_hash($code, PASSWORD_DEFAULT), DELIVERY_CONFIRMATION_EXPIRY_DAYS]
    );

    $orderNumber = (string) $order['order_number'];
    $subject = 'Delivery code for order #' . $orderNumber;
    $message = 'Your order #' . $orderNumber . ' is on its way. '
        . 'Give this code to the delivery agent only after you receive the order: ' . $code . ".\n\n"
        . 'This code expires in ' . DELIVERY_CONFIRMATION_EXPIRY_DAYS . ' days. Do not share it with anyone.';
    $html = '<!doctype html><html><body style="font-family:Arial,sans-serif;color:#172033;line-height:1.6">'
        . '<h2>Your order is on its way</h2><p>Your order <strong>#' . e($orderNumber) . '</strong> has been dispatched.</p>'
        . '<p>After receiving the order, give this code to the delivery agent:</p>'
        . '<p style="font-size:28px;font-weight:bold;letter-spacing:6px">' . e($code) . '</p>'
        . '<p>This code expires in ' . (int) DELIVERY_CONFIRMATION_EXPIRY_DAYS . ' days. Do not share it with anyone.</p>'
        . '</body></html>';

    send_smtp_email((string) $customer['email'], $subject, $message, $html);
}
