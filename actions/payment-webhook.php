<?php
/**
 * Razorpay Webhook Endpoint
 * URL: https://yourdomain.com/MobileShop2/actions/payment-webhook.php
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    json_response(['status' => false, 'message' => 'Method not allowed'], 405);
}

$rawPayload = file_get_contents('php://input');
$signature  = $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '';
$eventId    = $_SERVER['HTTP_X_RAZORPAY_EVENT_ID'] ?? '';

$webhookSecret = app_secret('razorpay_webhook_secret', 'RAZORPAY_WEBHOOK_SECRET');
if ($webhookSecret === '') {
    http_response_code(503);
    json_response(['status' => false, 'message' => 'Webhook secret not configured'], 503);
}

// 1. Verify Razorpay HMAC-SHA256 signature
$expected = hash_hmac('sha256', $rawPayload, $webhookSecret);
if ($signature === '' || !hash_equals($expected, $signature)) {
    http_response_code(400);
    json_response(['status' => false, 'message' => 'Invalid signature'], 400);
}

$payload = json_decode($rawPayload, true);
if (!is_array($payload) || empty($payload['event'])) {
    http_response_code(400);
    json_response(['status' => false, 'message' => 'Invalid payload'], 400);
}

$eventType = (string)$payload['event'];
if ($eventId === '') {
    $eventId = 'rzp_' . hash('sha256', $rawPayload);
}

// 2. Idempotency check (skip duplicate webhook deliveries)
$existing = db_fetch_one(
    "SELECT id FROM webhook_events WHERE event_id = ? LIMIT 1",
    [$eventId]
);
if ($existing) {
    json_response(['status' => 'ok', 'duplicate' => true]);
}

$status = 'processed';
$errorMessage = null;

try {
    $paymentEntity = $payload['payload']['payment']['entity'] ?? [];
    $orderEntity   = $payload['payload']['order']['entity'] ?? [];
    $refundEntity  = $payload['payload']['refund']['entity'] ?? [];

    $razorpayOrderId   = $paymentEntity['order_id'] ?? $orderEntity['id'] ?? null;
    $razorpayPaymentId = $paymentEntity['id'] ?? $refundEntity['payment_id'] ?? null;

    switch ($eventType) {
        case 'payment.captured':
        case 'order.paid':
            if ($razorpayOrderId) {
                db_query(
                    "UPDATE orders
                     SET payment_status = 'paid',
                         razorpay_payment_id = COALESCE(?, razorpay_payment_id),
                         updated_at = NOW()
                     WHERE razorpay_order_id = ? AND payment_status != 'paid'",
                    [$razorpayPaymentId, $razorpayOrderId]
                );
                db_query(
                    "UPDATE repairs
                     SET payment_status = 'paid',
                         updated_at = NOW()
                     WHERE razorpay_order_id = ? AND payment_status != 'paid'",
                    [$razorpayOrderId]
                );
            }
            break;

        case 'payment.failed':
            if ($razorpayOrderId) {
                db_query(
                    "UPDATE orders
                     SET payment_status = 'failed',
                         razorpay_payment_id = COALESCE(?, razorpay_payment_id),
                         updated_at = NOW()
                     WHERE razorpay_order_id = ? AND payment_status = 'pending'",
                    [$razorpayPaymentId, $razorpayOrderId]
                );
            }
            break;

        case 'refund.created':
        case 'refund.processed':
            if ($razorpayPaymentId) {
                db_query(
                    "UPDATE orders
                     SET payment_status = 'refunded',
                         updated_at = NOW()
                     WHERE razorpay_payment_id = ?",
                    [$razorpayPaymentId]
                );
            }
            break;

        case 'payment_link.paid':
            $link = $payload['payload']['payment_link']['entity'] ?? [];
            $linkId = $link['id'] ?? null;
            $paymentId = $link['payment_id'] ?? null;
            if ($linkId && $paymentId) {
                $collection = db_fetch_one(
                    'SELECT cc.*, o.total_amount FROM cod_collections cc JOIN orders o ON o.id = cc.order_id WHERE cc.razorpay_payment_link_id = ? LIMIT 1',
                    [$linkId]
                );
                if ($collection) {
                    db_transaction(static function () use ($collection, $paymentId): void {
                        db_query("UPDATE cod_collections SET collection_status = 'verified', razorpay_payment_id = ?, verified_at = NOW() WHERE id = ?", [$paymentId, (int) $collection['id']]);
                        db_query("UPDATE orders SET payment_status = 'paid', razorpay_payment_id = ?, updated_at = NOW() WHERE id = ?", [$paymentId, (int) $collection['order_id']]);
                        $existingPayment = db_fetch_one('SELECT id FROM payments WHERE transaction_ref = ? LIMIT 1', [$paymentId]);
                        if (!$existingPayment) {
                            db_insert("INSERT INTO payments (order_id, transaction_ref, payment_method, gateway, amount, currency, status) VALUES (?, ?, 'cod_upi', 'razorpay', ?, 'INR', 'captured')", [(int) $collection['order_id'], $paymentId, (float) $collection['total_amount']]);
                        }
                    });
                }
            }
            break;

        default:
            $status = 'ignored';
            break;
    }
} catch (\Throwable $e) {
    $status = 'failed';
    $errorMessage = $e->getMessage();
}

// 3. Record webhook event
try {
    db_query(
        "INSERT INTO webhook_events (gateway, event_id, event_type, payload, status, error_message)
         VALUES ('razorpay', ?, ?, ?, ?, ?)",
        [$eventId, $eventType, $rawPayload, $status, $errorMessage]
    );
} catch (\Throwable $ignore) {
    // Do not fail webhook ack if logging fails
}

if ($status === 'failed') {
    http_response_code(500);
    json_response(['status' => false, 'message' => 'Webhook processing failed'], 500);
}

json_response(['status' => 'ok', 'event' => $eventType]);
