<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notification-service.php';
require_once __DIR__ . '/../includes/delivery-confirmation.php';
require_once __DIR__ . '/../includes/payment-functions.php';
session_init(); require_role('delivery_agent'); require_csrf();
$orderId = (int) ($_POST['order_id'] ?? 0); $action = $_POST['action'] ?? 'verify';
$order = db_fetch_one('SELECT id, user_id, order_number, order_status, payment_method, payment_status, total_amount FROM orders WHERE id = ? AND delivery_agent_id = ? LIMIT 1', [$orderId, auth_id()]);
if (!$order) { set_flash('error', 'This order is not assigned to you.'); redirect('/delivery/index.php'); }
$collection = db_fetch_one('SELECT * FROM cod_collections WHERE order_id = ? LIMIT 1', [$orderId]);

if ($action === 'collect_cash') {
    $amount = (float) ($_POST['amount'] ?? 0);
    if ($order['order_status'] !== 'shipped' || $order['payment_method'] !== 'cod' || $order['payment_status'] === 'paid') { set_flash('error', 'Cash cannot be collected for this order.'); redirect('/delivery/index.php'); }
    if ($amount <= 0 || abs($amount - (float) $order['total_amount']) > 0.009) { set_flash('error', 'Cash received must exactly match the COD amount.'); redirect('/delivery/index.php'); }
    try {
        db_transaction(static function () use ($order, $orderId, $amount): void {
            db_query("INSERT INTO cod_collections (order_id, delivery_agent_id, collection_method, collection_status, amount, collected_at) VALUES (?, ?, 'cash', 'collected', ?, NOW()) ON DUPLICATE KEY UPDATE delivery_agent_id = VALUES(delivery_agent_id), collection_method = 'cash', collection_status = 'collected', amount = VALUES(amount), razorpay_payment_link_id = NULL, razorpay_payment_id = NULL, payment_url = NULL, collected_at = NOW(), verified_at = NULL", [$orderId, auth_id(), $amount]);
            db_query("UPDATE orders SET payment_status = 'paid', updated_at = NOW() WHERE id = ? AND payment_status = 'pending'", [$orderId]);
            $existingPayment = db_fetch_one('SELECT id FROM payments WHERE transaction_ref = ? LIMIT 1', ['COD-CASH-' . $orderId]);
            if (!$existingPayment) db_insert("INSERT INTO payments (order_id, transaction_ref, payment_method, gateway, amount, currency, status) VALUES (?, ?, 'cod_cash', 'cash', ?, 'INR', 'captured')", [$orderId, 'COD-CASH-' . $orderId, $amount]);
        });
        set_flash('success', 'Cash collection recorded. Now verify the customer delivery code.');
    } catch (Throwable $e) { error_log('COD cash collection failed: ' . $e->getMessage()); set_flash('error', 'Cash collection could not be recorded.'); }
    redirect('/delivery/index.php');
}

if ($action === 'create_payment_link') {
    if ($order['order_status'] !== 'shipped' || $order['payment_method'] !== 'cod' || $order['payment_status'] === 'paid') { set_flash('error', 'A payment link cannot be created for this order.'); redirect('/delivery/index.php'); }
    if ($collection && $collection['collection_method'] === 'cash' && $collection['collection_status'] !== 'failed') { set_flash('error', 'Cash is already recorded for this order.'); redirect('/delivery/index.php'); }
    $customer = db_fetch_one('SELECT full_name, email, phone FROM users WHERE id = ? LIMIT 1', [(int) $order['user_id']]);
    try {
        $link = razorpay_create_payment_link('COD-' . $orderId . '-' . time(), (float) $order['total_amount'], ['name' => (string) ($customer['full_name'] ?? ''), 'email' => (string) ($customer['email'] ?? ''), 'contact' => substr(preg_replace('/\D/', '', (string) ($customer['phone'] ?? '')), -10)], ['order_id' => (string) $orderId, 'order_number' => (string) $order['order_number'], 'purpose' => 'cod_delivery']);
        db_query("INSERT INTO cod_collections (order_id, delivery_agent_id, collection_method, collection_status, amount, razorpay_payment_link_id, payment_url) VALUES (?, ?, 'razorpay_link', 'pending', ?, ?, ?) ON DUPLICATE KEY UPDATE delivery_agent_id = VALUES(delivery_agent_id), collection_method = 'razorpay_link', collection_status = 'pending', amount = VALUES(amount), razorpay_payment_link_id = VALUES(razorpay_payment_link_id), payment_url = VALUES(payment_url), razorpay_payment_id = NULL, verified_at = NULL", [$orderId, auth_id(), (float) $order['total_amount'], $link['id'], $link['short_url']]);
        set_flash('success', 'Razorpay payment link created. Open it for the customer and wait for verified payment.');
    } catch (RuntimeException $e) { error_log('COD payment link failed: ' . $e->getMessage()); set_flash('error', 'The Razorpay payment link could not be created.'); }
    redirect('/delivery/index.php');
}

if ($action === 'resend' && $order['order_status'] === 'shipped') {
    try { send_delivery_confirmation_code($order); set_flash('success', 'A new confirmation code was emailed to the customer.'); }
    catch (RuntimeException $e) { error_log('Delivery confirmation resend failed: ' . $e->getMessage()); set_flash('error', 'The confirmation code could not be emailed.'); }
    redirect('/delivery/index.php');
}
if ($order['order_status'] !== 'shipped') { set_flash('error', 'Only shipped orders can be marked delivered.'); redirect('/delivery/index.php'); }
if ($order['payment_method'] === 'cod' && $order['payment_status'] !== 'paid') { set_flash('error', 'Collect cash or wait for verified Razorpay payment before delivery confirmation.'); redirect('/delivery/index.php'); }
$confirmation = db_fetch_one('SELECT * FROM order_delivery_confirmations WHERE order_id = ? LIMIT 1', [$orderId]);
if (!$confirmation || strtotime($confirmation['expires_at']) <= time() || (int) $confirmation['attempts'] >= DELIVERY_CONFIRMATION_MAX_ATTEMPTS) { set_flash('error', 'The customer code is unavailable or expired. Send a new code first.'); redirect('/delivery/index.php'); }
$code = preg_replace('/\D/', '', (string) ($_POST['code'] ?? ''));
if (strlen($code) !== 6 || !password_verify($code, $confirmation['code_hash'])) { db_query('UPDATE order_delivery_confirmations SET attempts = attempts + 1 WHERE order_id = ?', [$orderId]); set_flash('error', 'Invalid customer delivery code. Please try again.'); redirect('/delivery/index.php'); }
try {
    db_transaction(static function () use ($order, $orderId): void {
        $confirmed = db_query('UPDATE order_delivery_confirmations SET confirmed_at = NOW(), confirmed_by = ? WHERE order_id = ? AND confirmed_at IS NULL', [auth_id(), $orderId]);
        if ($confirmed !== 1) throw new RuntimeException('This delivery code was already used.');
        $updated = db_query("UPDATE orders SET order_status = 'delivered', updated_at = NOW() WHERE id = ? AND order_status = 'shipped'", [(int) $order['id']]);
        if ($updated !== 1) throw new RuntimeException('The order status changed before delivery could be recorded.');
        if ($order['payment_method'] === 'cod') db_query("UPDATE cod_collections SET collection_status = 'verified', verified_at = NOW() WHERE order_id = ? AND collection_status IN ('collected', 'verified')", [$orderId]);
        db_insert("INSERT INTO order_status_history (order_id, old_status, new_status, comment, changed_by) VALUES (?, 'shipped', 'delivered', 'Delivery code verified by assigned delivery agent.', ?)", [(int) $order['id'], auth_id()]);
    });
    deliver_customer_update((int) $order['user_id'], 'order_update', ['reference' => $order['order_number'], 'status' => 'delivered']);
    set_flash('success', 'Customer code verified. Order marked delivered.');
} catch (RuntimeException $e) { error_log('Delivery completion failed: ' . $e->getMessage()); set_flash('error', 'The order could not be marked delivered.'); }
redirect('/delivery/index.php');
