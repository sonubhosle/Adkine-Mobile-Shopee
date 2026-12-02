<?php
/**
 * Customer notification preferences and delivery helpers.
 * Email is used for security notices; SMS is optional and provider-agnostic.
 */

function notification_preferences(int $userId): array
{
    $defaults = [
        'preferred_language' => current_language(),
        'email_updates' => 1,
        'sms_updates' => 1,
        'email_marketing' => 0,
        'sms_marketing' => 0,
        'sms_security' => 1,
    ];
    try {
        $saved = db_fetch_one('SELECT preferred_language, email_updates, sms_updates, email_marketing, sms_marketing, sms_security FROM user_notification_preferences WHERE user_id = ?', [$userId]);
    } catch (mysqli_sql_exception $exception) {
        // Keep authentication and account pages usable on installations that
        // have not yet run the optional notification migration.
        error_log('Notification preferences are unavailable: ' . $exception->getMessage());
        return $defaults;
    }
    return $saved ? array_merge($defaults, $saved) : $defaults;
}

function notification_copy(string $type, string $language, array $values = []): array
{
    $copy = [
        'en' => [
            'registration' => ['Verify your email address', 'Your email verification code is {code}. It expires in {minutes} minutes. Do not share this code.'],
            'login_otp' => ['Your sign-in verification code', 'Your verification code is {code}. It expires in {minutes} minutes. Do not share this code.'],
            'password_reset' => ['Your password reset code', 'Your password reset code is {code}. It expires in {minutes} minutes. Do not share this code.'],
            'order_update' => ['Your order has been updated', 'Order {reference} is now {status}.'],
            'repair_update' => ['Your repair has been updated', 'Repair ticket {reference} is now {status}.'],
        ],
        'mr' => [
            'login_otp' => ['तुमचा साइन-इन पडताळणी कोड', 'तुमचा पडताळणी कोड {code} आहे. तो {minutes} मिनिटांत कालबाह्य होईल. हा कोड कोणालाही सांगू नका.'],
            'password_reset' => ['तुमचा पासवर्ड रीसेट कोड', 'तुमचा पासवर्ड रीसेट कोड {code} आहे. तो {minutes} मिनिटांत कालबाह्य होईल. हा कोड कोणालाही सांगू नका.'],
            'order_update' => ['तुमच्या ऑर्डरचे अपडेट', 'ऑर्डर {reference} ची स्थिती आता {status} आहे.'],
            'repair_update' => ['तुमच्या दुरुस्तीचे अपडेट', 'दुरुस्ती तिकीट {reference} ची स्थिती आता {status} आहे.'],
        ],
    ];
    $language = $language === 'mr' ? 'mr' : 'en';
    if (isset($values['status'])) {
        $status = (string) $values['status'];
        $marathiStatuses = [
            'pending' => 'प्रलंबित', 'processing' => 'प्रक्रियेत', 'shipped' => 'पाठवले', 'delivered' => 'वितरित', 'cancelled' => 'रद्द',
            'received' => 'प्राप्त', 'diagnosis_pending' => 'तपासणी प्रलंबित', 'estimate_sent' => 'अंदाज पाठवला', 'estimate_approved' => 'अंदाज मंजूर',
            'in_repair' => 'दुरुस्ती सुरू', 'waiting_parts' => 'सुट्या भागांची प्रतीक्षा', 'qa_testing' => 'चाचणी सुरू',
            'ready_for_delivery' => 'वितरणासाठी तयार', 'completed' => 'पूर्ण',
        ];
        $values['status'] = $language === 'mr'
            ? ($marathiStatuses[$status] ?? str_replace('_', ' ', $status))
            : ucwords(str_replace('_', ' ', $status));
    }
    [$subject, $message] = $copy[$language][$type] ?? $copy['en'][$type] ?? $copy['en']['login_otp'];
    foreach ($values as $key => $value) {
        $subject = str_replace('{' . $key . '}', (string)$value, $subject);
        $message = str_replace('{' . $key . '}', (string)$value, $message);
    }
    return ['subject' => $subject, 'message' => $message];
}

function normalized_indian_phone(string $phone): ?string
{
    $digits = preg_replace('/\D+/', '', $phone);
    if (strlen($digits) === 10) {
        return '+91' . $digits;
    }
    if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
        return '+' . $digits;
    }
    return null;
}

function send_sms_notification(string $phone, string $message): bool
{
    $recipient = normalized_indian_phone($phone);
    if ($recipient === null) {
        return false;
    }
    $smsDriver     = strtolower(app_secret('sms_driver', 'SMS_DRIVER', 'http'));
    $smsProvider   = strtolower(app_secret('sms_provider', 'SMS_PROVIDER', 'fast2sms'));
    $smsGatewayUrl = app_secret('sms_gateway_url', 'SMS_GATEWAY_URL', 'https://www.fast2sms.com/dev/bulkV2');
    $smsApiKey     = app_secret('sms_api_key', 'SMS_API_KEY');
    $smsSenderId   = app_secret('sms_sender_id', 'SMS_SENDER_ID', 'Adkine Mobile Shopee');

    if ($smsDriver === 'log') {
        error_log('SMS not sent (SMS_DRIVER=log) to ' . $recipient . ': ' . $message);
        return false;
    }
    if ($smsDriver !== 'http' || $smsGatewayUrl === '' || $smsApiKey === '') {
        throw new RuntimeException('SMS delivery is not configured. Set SMS driver to HTTP and configure gateway settings.');
    }
    if (!function_exists('curl_init') && !in_array('https', stream_get_wrappers(), true)) {
        throw new RuntimeException('SMS delivery requires the PHP cURL or OpenSSL extension for HTTPS requests.');
    }

    $payload = $smsProvider === 'fast2sms'
        ? ['route' => 'q', 'message' => $message, 'numbers' => substr($recipient, -10)]
        : ['to' => $recipient, 'message' => $message, 'sender_id' => $smsSenderId];
    $headers = $smsProvider === 'fast2sms'
        ? ['Content-Type: application/json', 'Accept: application/json', 'Authorization: ' . $smsApiKey]
        : ['Content-Type: application/json', 'Authorization: Bearer ' . $smsApiKey];
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $response = false;
    $status = 0;
    $error = '';
    if (function_exists('curl_init')) {
        $curl = curl_init($smsGatewayUrl);
        curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);
    } else {
        $context = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $body, 'timeout' => 15, 'ignore_errors' => true]]);
        $response = @file_get_contents($smsGatewayUrl, false, $context);
        $responseHeaders = $http_response_header ?? [];
        if (isset($responseHeaders[0]) && preg_match('/\s(\d{3})\s/', $responseHeaders[0], $matches)) {
            $status = (int) $matches[1];
        }
        if ($response === false) $error = 'HTTP request failed.';
    }

    $result = is_string($response) ? json_decode($response, true) : null;
    $providerFailed = $smsProvider === 'fast2sms' && (!is_array($result) || empty($result['return']));
    if ($response === false || $status < 200 || $status >= 300 || $providerFailed) {
        $providerMessage = is_array($result) && isset($result['message']) && is_scalar($result['message']) ? ': ' . $result['message'] : '';
        throw new RuntimeException('SMS gateway rejected delivery' . ($error !== '' ? ': ' . $error : $providerMessage));
    }
    return true;
}

/** Sends an OTP by email and, where enabled, by mobile SMS. */
function deliver_security_otp(array $user, string $type, string $code, string $language, bool $sendSms = true): array
{
    require_once __DIR__ . '/mailer.php';
    $content = notification_copy($type, $language, ['code' => $code, 'minutes' => OTP_EXPIRY_MINUTES]);
    $html = '<!doctype html><html lang="' . e($language) . '"><body style="font-family:Arial,sans-serif;color:#172033;line-height:1.6"><h2>' . e($content['subject']) . '</h2><p>' . e($content['message']) . '</p></body></html>';
    send_smtp_email((string) $user['email'], $content['subject'], $content['message'], $html);

    $smsSent = false;
    if ($sendSms && !empty($user['phone'])) {
        try {
            $smsSent = send_sms_notification((string) $user['phone'], $content['message']);
        } catch (RuntimeException $exception) {
            error_log('Security SMS delivery failed: ' . $exception->getMessage());
        }
    }
    return ['email' => true, 'sms' => $smsSent];
}

/**
 * Sends a non-security order/repair update only through channels the customer
 * has opted into. Delivery failures are logged so status changes still finish.
 */
function deliver_customer_update(int $userId, string $type, array $values): array
{
    require_once __DIR__ . '/mailer.php';
    $user = db_fetch_one('SELECT id, email, phone FROM users WHERE id = ? LIMIT 1', [$userId]);
    if (!$user) {
        return ['email' => false, 'sms' => false];
    }
    $preferences = notification_preferences($userId);
    $content = notification_copy($type, $preferences['preferred_language'], $values);
    $delivered = ['email' => false, 'sms' => false];
    if (!empty($preferences['email_updates'])) {
        try {
            send_smtp_email($user['email'], $content['subject'], $content['message']);
            $delivered['email'] = true;
        } catch (RuntimeException $exception) {
            error_log('Customer update email failed: ' . $exception->getMessage());
        }
    }
    if (!empty($preferences['sms_updates']) && !empty($user['phone'])) {
        try {
            $delivered['sms'] = send_sms_notification($user['phone'], $content['message']);
        } catch (RuntimeException $exception) {
            error_log('Customer update SMS failed: ' . $exception->getMessage());
        }
    }
    return $delivered;
}
