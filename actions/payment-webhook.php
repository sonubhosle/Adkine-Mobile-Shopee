<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

$rawPayload = file_get_contents('php://input');
$signature = $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '';

if (!defined('RAZORPAY_WEBHOOK_SECRET') || RAZORPAY_WEBHOOK_SECRET === '') {
    http_response_code(503);
    exit('Webhook is not configured');
}

$expected = hash_hmac('sha256', $rawPayload, RAZORPAY_WEBHOOK_SECRET);
if (!hash_equals($expected, $signature)) {
    http_response_code(400);
    exit('Invalid signature');
}

$event = json_decode($rawPayload, true);
if (!empty($event['event']) && $event['event'] === 'payment.captured') {
    $payment = $event['payload']['payment']['entity'] ?? [];
    $orderId = $payment['order_id'] ?? null;
    $paymentId = $payment['id'] ?? null;

    if ($orderId) {
        db_query(
            "UPDATE orders SET payment_status = 'paid', razorpay_payment_id = ?, updated_at = NOW() WHERE razorpay_order_id = ?",
            [$paymentId, $orderId]
        );
    }
}

if (!empty($event['event']) && $event['event'] === 'payment_link.paid') {
    $link = $event['payload']['payment_link']['entity'] ?? [];
    $linkId = $link['id'] ?? null;
    $paymentId = $link['payment_id'] ?? null;
    if ($linkId && $paymentId) {
        $collection = db_fetch_one('SELECT cc.*, o.total_amount FROM cod_collections cc JOIN orders o ON o.id = cc.order_id WHERE cc.razorpay_payment_link_id = ? LIMIT 1', [$linkId]);
        if ($collection) {
            db_transaction(static function () use ($collection, $paymentId): void {
                db_query("UPDATE cod_collections SET collection_status = 'verified', razorpay_payment_id = ?, verified_at = NOW() WHERE id = ?", [$paymentId, (int) $collection['id']]);
                db_query("UPDATE orders SET payment_status = 'paid', razorpay_payment_id = ?, updated_at = NOW() WHERE id = ?", [$paymentId, (int) $collection['order_id']]);
                $existingPayment = db_fetch_one('SELECT id FROM payments WHERE transaction_ref = ? LIMIT 1', [$paymentId]);
                if (!$existingPayment) db_insert("INSERT INTO payments (order_id, transaction_ref, payment_method, gateway, amount, currency, status) VALUES (?, ?, 'cod_upi', 'razorpay', ?, 'INR', 'captured')", [(int) $collection['order_id'], $paymentId, (float) $collection['total_amount']]);
            });
        }
    }
}

json_response(['status' => 'ok']);

