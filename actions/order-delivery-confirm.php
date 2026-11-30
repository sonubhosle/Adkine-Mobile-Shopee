<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

session_init();
require_auth();

$orderId = (int) ($_POST['order_id'] ?? 0);
$returnUrl = '/orders.php';
if ($orderId > 0) {
    $returnUrl = '/order-detail.php?id=' . $orderId;
}

if (!verify_csrf()) {
    set_flash('error', 'Invalid security token. Please try again.');
    redirect($returnUrl);
}

$order = db_fetch_one(
    "SELECT id, order_number, order_status FROM orders WHERE id = ? AND user_id = ? LIMIT 1",
    [$orderId, auth_id()]
);
if (!$order || $order['order_status'] !== 'delivered') {
    set_flash('error', 'This order is not available for delivery confirmation.');
    redirect($returnUrl);
}

$confirmation = db_fetch_one('SELECT * FROM order_delivery_confirmations WHERE order_id = ? LIMIT 1', [$orderId]);
if (!$confirmation || !empty($confirmation['confirmed_at'])) {
    set_flash('error', 'This delivery confirmation is no longer available.');
    redirect($returnUrl);
}
if (strtotime($confirmation['expires_at']) <= time() || (int) $confirmation['attempts'] >= DELIVERY_CONFIRMATION_MAX_ATTEMPTS) {
    set_flash('error', 'This confirmation code has expired. Please contact the store for a new code.');
    redirect($returnUrl);
}

$code = preg_replace('/\D/', '', (string) ($_POST['code'] ?? ''));
if (strlen($code) !== 6 || !password_verify($code, $confirmation['code_hash'])) {
    db_query('UPDATE order_delivery_confirmations SET attempts = attempts + 1 WHERE order_id = ?', [$orderId]);
    set_flash('error', 'Invalid delivery confirmation code. Please try again.');
    redirect($returnUrl);
}

$confirmed = db_transaction(static function () use ($orderId): bool {
    $updated = db_query('UPDATE order_delivery_confirmations SET confirmed_at = NOW(), confirmed_by = ? WHERE order_id = ? AND confirmed_at IS NULL', [auth_id(), $orderId]);
    if ($updated !== 1) {
        return false;
    }
    db_insert(
        "INSERT INTO order_status_history (order_id, old_status, new_status, comment, changed_by, created_at)
         VALUES (?, 'delivered', 'delivered', 'Customer confirmed delivery receipt.', ?, NOW())",
        [$orderId, auth_id()]
    );
    return true;
});

if (!$confirmed) {
    set_flash('error', 'This delivery has already been confirmed.');
    redirect($returnUrl);
}

set_flash('success', 'Thank you. Your delivery confirmation has been recorded.');
redirect($returnUrl);
