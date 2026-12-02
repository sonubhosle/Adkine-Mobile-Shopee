<?php
/**
 * MobileShopFlat — Razorpay Gateway Functions
 */

require_once __DIR__ . '/config.php';

function razorpay_is_configured(): bool
{
    $keyId = app_secret('razorpay_key_id', 'RAZORPAY_KEY_ID');
    $keySecret = app_secret('razorpay_key_secret', 'RAZORPAY_KEY_SECRET');
    if ($keyId === '' || $keySecret === '') {
        return false;
    }

    return APP_ENV !== 'production' || str_starts_with($keyId, 'rzp_live_');
}

function razorpay_create_order(string $receiptId, float $amount, array $notes = []): array
{
    if (!razorpay_is_configured()) {
        throw new RuntimeException('Online payments are not configured. Please choose Cash on Delivery or contact support.');
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException('The server payment client is unavailable. Please contact support.');
    }

    $amountInPaise = (int)round($amount * 100);
    $payload = json_encode([
        'receipt' => $receiptId,
        'amount' => $amountInPaise,
        'currency' => 'INR',
        'payment_capture' => 1,
        'notes' => $notes,
    ]);

    $keyId = app_secret('razorpay_key_id', 'RAZORPAY_KEY_ID');
    $keySecret = app_secret('razorpay_key_secret', 'RAZORPAY_KEY_SECRET');

    $ch = curl_init('https://api.razorpay.com/v1/orders');
    curl_setopt($ch, CURLOPT_USERPWD, $keyId . ':' . $keySecret);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err || $httpCode < 200 || $httpCode >= 300) {
        throw new RuntimeException('Unable to start the Razorpay payment. Please try again or choose Cash on Delivery.');
    }

    $data = json_decode($response, true);
    return is_array($data) ? $data : [];
}

function razorpay_create_payment_link(string $referenceId, float $amount, array $customer, array $notes = []): array
{
    if (!razorpay_is_configured() || !function_exists('curl_init')) {
        throw new RuntimeException('Razorpay payment links are not available on this server.');
    }

    $payload = json_encode([
        'reference_id' => substr($referenceId, 0, 40),
        'amount' => (int) round($amount * 100),
        'currency' => 'INR',
        'accept_partial' => false,
        'description' => 'Payment on delivery for order ' . ($notes['order_number'] ?? ''),
        'customer' => $customer,
        'notify' => ['sms' => false, 'email' => false],
        'reminder_enable' => false,
        'expire_by' => time() + 86400,
        'notes' => $notes,
    ], JSON_UNESCAPED_SLASHES);

    $keyId = app_secret('razorpay_key_id', 'RAZORPAY_KEY_ID');
    $keySecret = app_secret('razorpay_key_secret', 'RAZORPAY_KEY_SECRET');

    $ch = curl_init('https://api.razorpay.com/v1/payment_links');
    curl_setopt($ch, CURLOPT_USERPWD, $keyId . ':' . $keySecret);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    $data = is_string($response) ? json_decode($response, true) : null;
    if ($error !== '' || $httpCode < 200 || $httpCode >= 300 || !is_array($data) || empty($data['id']) || empty($data['short_url'])) {
        throw new RuntimeException('Unable to create the Razorpay payment link.');
    }
    return $data;
}

function razorpay_verify_signature(string $orderId, string $paymentId, string $signature): bool
{
    $keySecret = app_secret('razorpay_key_secret', 'RAZORPAY_KEY_SECRET');
    if ($keySecret === '') {
        return false;
    }

    $expectedSignature = hash_hmac('sha256', $orderId . '|' . $paymentId, $keySecret);
    return hash_equals($expectedSignature, $signature);
}

