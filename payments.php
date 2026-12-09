<?php
declare(strict_types=1);

function payment_method_label(string $method): string
{
    return match ($method) {
        'shurjopay' => 'ShurjoPay hosted checkout',
        'manual_transfer' => 'Manual mobile-wallet transfer',
        default => 'Cash on delivery',
    };
}

function checkout_payment_method_is_available(string $method): bool
{
    return $method === 'cash_on_delivery'
        || ($method === 'manual_transfer' && manual_payment_instructions() !== null);
}

function manual_payment_instructions(): ?string
{
    $instructions = getenv('MANUAL_PAYMENT_INSTRUCTIONS');
    if ($instructions === false || trim($instructions) === '') {
        $settings = require __DIR__ . '/../config/payment-settings.php';
        if (!is_array($settings)
            || !is_string($settings['manual_payment_instructions'] ?? null)) {
            throw new RuntimeException('Manual payment instructions are not configured correctly.');
        }
        $instructions = $settings['manual_payment_instructions'];
    }

    $instructions = trim($instructions);
    $length = function_exists('mb_strlen') ? mb_strlen($instructions) : strlen($instructions);
    return $instructions !== '' && $length <= 2000 ? $instructions : null;
}

function manual_transfer_reference_is_valid(string $reference): bool
{
    return preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]{2,79}$/D', $reference) === 1;
}

function submit_manual_payment_reference(
    PDO $database,
    string $orderCode,
    string $phone,
    string $transferReference
): bool {
    if (!preg_match('/^CO-[A-F0-9]{12}$/', $orderCode)
        || !manual_transfer_reference_is_valid($transferReference)) {
        return false;
    }

    try {
        $database->beginTransaction();
        $query = $database->prepare(
            'SELECT o.id, o.payment_method, p.payment_status, m.transfer_reference
             FROM customer_orders o
             JOIN order_payments p ON p.order_id = o.id
             JOIN manual_payment_submissions m ON m.order_id = o.id
             WHERE o.order_code = :code AND o.customer_phone = :phone
             FOR UPDATE'
        );
        $query->execute(['code' => $orderCode, 'phone' => $phone]);
        $order = $query->fetch();
        if (!$order
            || $order['payment_method'] !== 'manual_transfer'
            || $order['payment_status'] !== 'pending'
            || $order['transfer_reference'] !== null) {
            $database->rollBack();
            return false;
        }

        $update = $database->prepare(
            'UPDATE manual_payment_submissions
             SET transfer_reference = :reference
             WHERE order_id = :order_id AND transfer_reference IS NULL'
        );
        $update->execute([
            'reference' => $transferReference,
            'order_id' => $order['id'],
        ]);
        if ($update->rowCount() !== 1) {
            $database->rollBack();
            return false;
        }
        $database->commit();
        return true;
    } catch (Throwable $exception) {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
        throw $exception;
    }
}

function shurjopay_is_configured(): bool
{
    if (!function_exists('curl_init')) {
        return false;
    }
    try {
        shurjopay_configuration();
        return true;
    } catch (RuntimeException) {
        return false;
    }
}

function review_manual_payment(
    PDO $database,
    int $orderId,
    string $decision,
    int $staffUserId
): bool {
    if ($orderId < 1 || $staffUserId < 1 || !in_array($decision, ['verify', 'reject'], true)) {
        return false;
    }

    try {
        $database->beginTransaction();
        $query = $database->prepare(
            'SELECT o.payment_method, p.provider, p.payment_status, m.transfer_reference
             FROM customer_orders o
             JOIN order_payments p ON p.order_id = o.id
             JOIN manual_payment_submissions m ON m.order_id = o.id
             WHERE o.id = :order_id
             FOR UPDATE'
        );
        $query->execute(['order_id' => $orderId]);
        $payment = $query->fetch();
        if (!$payment
            || $payment['payment_method'] !== 'manual_transfer'
            || $payment['provider'] !== 'manual_transfer'
            || $payment['payment_status'] !== 'pending'
            || !is_string($payment['transfer_reference'])
            || !manual_transfer_reference_is_valid($payment['transfer_reference'])) {
            $database->rollBack();
            return false;
        }

        $paymentStatus = $decision === 'verify' ? 'paid' : 'failed';
        $updatePayment = $database->prepare(
            'UPDATE order_payments SET payment_status = :status
             WHERE order_id = :order_id AND provider = :provider AND payment_status = :pending'
        );
        $updatePayment->execute([
            'status' => $paymentStatus,
            'order_id' => $orderId,
            'provider' => 'manual_transfer',
            'pending' => 'pending',
        ]);
        if ($updatePayment->rowCount() !== 1) {
            $database->rollBack();
            return false;
        }

        $updateSubmission = $database->prepare(
            'UPDATE manual_payment_submissions
             SET reviewed_by_user_id = :staff_id, reviewed_at = CURRENT_TIMESTAMP
             WHERE order_id = :order_id AND reviewed_at IS NULL'
        );
        $updateSubmission->execute(['staff_id' => $staffUserId, 'order_id' => $orderId]);
        if ($updateSubmission->rowCount() !== 1) {
            $database->rollBack();
            return false;
        }
        $database->commit();
        return true;
    } catch (Throwable $exception) {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
        throw $exception;
    }
}

function shurjopay_configuration(): array
{
    $mode = strtolower(trim((string) (getenv('SHURJOPAY_MODE') ?: 'sandbox')));
    $username = trim((string) (getenv('SHURJOPAY_USERNAME') ?: ''));
    $password = (string) (getenv('SHURJOPAY_PASSWORD') ?: '');
    $prefix = strtoupper(trim((string) (getenv('SHURJOPAY_PREFIX') ?: '')));
    $apiUrl = rtrim(trim((string) (getenv('SHURJOPAY_API_URL')
        ?: 'https://sandbox.shurjopayment.com')), '/');
    $callbackUrl = trim((string) (getenv('SHURJOPAY_CALLBACK_URL') ?: ''));

    if (!in_array($mode, ['sandbox', 'live'], true)) {
        throw new RuntimeException('SHURJOPAY_MODE must be sandbox or live.');
    }
    if ($username === '' || $password === '' || !preg_match('/^[A-Z0-9]{1,8}$/', $prefix)) {
        throw new RuntimeException('shurjoPay merchant credentials and a valid order prefix are required.');
    }
    $api = parse_url($apiUrl);
    if (!is_array($api) || strtolower((string) ($api['scheme'] ?? '')) !== 'https'
        || empty($api['host']) || isset($api['user']) || isset($api['pass'])
        || isset($api['query']) || isset($api['fragment'])) {
        throw new RuntimeException('SHURJOPAY_API_URL must be an HTTPS API base URL.');
    }
    $apiHost = strtolower((string) $api['host']);
    if (($apiHost !== 'shurjopayment.com' && !str_ends_with($apiHost, '.shurjopayment.com'))
        || ($mode === 'live' && str_contains($apiHost, 'sandbox'))
        || ($mode === 'sandbox' && !str_contains($apiHost, 'sandbox'))) {
        throw new RuntimeException('SHURJOPAY_API_URL does not match the selected provider mode.');
    }
    $callback = parse_url($callbackUrl);
    if (!is_array($callback) || !in_array(strtolower((string) ($callback['scheme'] ?? '')), ['https', 'http'], true)
        || empty($callback['host']) || isset($callback['user']) || isset($callback['pass'])
        || isset($callback['fragment'])
        || ($mode === 'live' && strtolower((string) $callback['scheme']) !== 'https')) {
        throw new RuntimeException('SHURJOPAY_CALLBACK_URL must be a valid HTTPS URL in live mode.');
    }

    return [
        'mode' => $mode,
        'username' => $username,
        'password' => $password,
        'prefix' => $prefix,
        'api_url' => $apiUrl,
        'callback_url' => $callbackUrl,
    ];
}

function payment_order_reference(string $prefix): string
{
    if (!preg_match('/^[A-Z0-9]{1,8}$/', $prefix)) {
        throw new InvalidArgumentException('Invalid payment reference prefix.');
    }
    return $prefix . strtoupper(bin2hex(random_bytes(12)));
}

function shurjopay_http_json(
    string $url,
    array $payload,
    ?string $bearerToken = null
): array {
    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP cURL is required for shurjoPay checkout.');
    }
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    if ($bearerToken !== null) {
        $headers[] = 'Authorization: Bearer ' . $bearerToken;
    }

    $handle = curl_init($url);
    if ($handle === false) {
        throw new RuntimeException('Could not start a shurjoPay request.');
    }
    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
    ]);
    $body = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($handle);
    curl_close($handle);

    if (!is_string($body) || $status < 200 || $status >= 300) {
        error_log('shurjoPay HTTP request failed (HTTP ' . $status . '): ' . $curlError);
        throw new RuntimeException('The payment provider could not complete the request.');
    }
    try {
        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        throw new RuntimeException('The payment provider returned an unreadable response.', 0, $exception);
    }
    if (!is_array($decoded)) {
        throw new RuntimeException('The payment provider returned an invalid response.');
    }
    return $decoded;
}

function shurjopay_start_checkout(
    array $config,
    string $merchantReference,
    string $amount,
    string $customerName,
    string $phone,
    string $address,
    string $city
): string {
    $tokenResponse = shurjopay_http_json($config['api_url'] . '/api/get_token', [
        'username' => $config['username'],
        'password' => $config['password'],
    ]);
    $token = $tokenResponse['token'] ?? null;
    $storeId = $tokenResponse['store_id'] ?? null;
    if (!is_string($token) || $token === '' || (!is_string($storeId) && !is_int($storeId))) {
        throw new RuntimeException('shurjoPay authentication did not return valid merchant details.');
    }

    $checkout = shurjopay_http_json(
        $config['api_url'] . '/api/secret-pay',
        shurjopay_checkout_payload(
            $config,
            $token,
            $storeId,
            $merchantReference,
            $amount,
            $customerName,
            $phone,
            $address,
            $city
        ),
        $token
    );

    $checkoutUrl = $checkout['checkout_url'] ?? null;
    if (!is_string($checkoutUrl) || !shurjopay_checkout_url_is_safe($checkoutUrl)) {
        throw new RuntimeException('shurjoPay did not return a valid hosted checkout URL.');
    }
    return $checkoutUrl;
}

function shurjopay_checkout_payload(
    array $config,
    string $token,
    string|int $storeId,
    string $merchantReference,
    string $amount,
    string $customerName,
    string $phone,
    string $address,
    string $city
): array {
    $clientIp = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP)
        ? (string) $_SERVER['REMOTE_ADDR']
        : '127.0.0.1';
    return [
        'token' => $token,
        'store_id' => $storeId,
        'prefix' => $config['prefix'],
        'currency' => 'BDT',
        'return_url' => $config['callback_url'],
        'cancel_url' => $config['callback_url'],
        'amount' => $amount,
        'order_id' => $merchantReference,
        'discount_amount' => 0,
        'disc_percent' => 0,
        'client_ip' => $clientIp,
        'customer_name' => $customerName,
        'customer_phone' => '0' . substr($phone, 4),
        'customer_address' => $address,
        'customer_city' => $city,
        'customer_country' => 'Bangladesh',
        'shipping_address' => $address,
        'shipping_city' => $city,
        'shipping_country' => 'Bangladesh',
        'received_person_name' => $customerName,
        'shipping_phone_number' => '0' . substr($phone, 4),
        'value1' => $merchantReference,
    ];
}

function shurjopay_checkout_url_is_safe(string $url): bool
{
    $parts = parse_url($url);
    if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
        || (isset($parts['port']) && (int) $parts['port'] !== 443)) {
        return false;
    }
    $host = strtolower((string) ($parts['host'] ?? ''));
    return $host === 'shurjopayment.com' || str_ends_with($host, '.shurjopayment.com');
}

function shurjopay_verify_order(array $config, string $providerOrderId): array
{
    $tokenResponse = shurjopay_http_json($config['api_url'] . '/api/get_token', [
        'username' => $config['username'],
        'password' => $config['password'],
    ]);
    $token = $tokenResponse['token'] ?? null;
    if (!is_string($token) || $token === '') {
        throw new RuntimeException('shurjoPay authentication did not return a valid token.');
    }
    return shurjopay_http_json($config['api_url'] . '/api/verification', [
        'order_id' => $providerOrderId,
    ], $token);
}

function shurjopay_verification_result(
    array $response,
    string $merchantReference,
    string $providerReference,
    string $expectedAmount
): string {
    $row = array_is_list($response) ? ($response[0] ?? null) : $response;
    if (is_object($row)) {
        $row = (array) $row;
    }
    if (!is_array($row)) {
        return 'invalid';
    }
    $merchantId = $row['order_id'] ?? null;
    $providerId = $row['sp_order_id'] ?? null;
    $hasIdentity = false;
    if (is_string($merchantId) && $merchantId !== '') {
        $hasIdentity = true;
        if (!hash_equals($merchantReference, $merchantId)) {
            return 'invalid';
        }
    }
    if (is_string($providerId) && $providerId !== '' && $providerReference !== '') {
        $hasIdentity = true;
        if (!hash_equals($providerReference, $providerId)) {
            return 'invalid';
        }
    }
    if (!$hasIdentity) {
        return 'invalid';
    }
    $currency = strtoupper((string) ($row['currency'] ?? ''));
    $amountValue = $row['amount'] ?? $row['payable_amount'] ?? null;
    if ($currency !== 'BDT' || !is_numeric($amountValue)
        || (int) round((float) $amountValue * 100) !== (int) round((float) $expectedAmount * 100)) {
        return 'invalid';
    }
    return (string) ($row['sp_code'] ?? '') === '1000' ? 'paid' : 'failed';
}

function apply_shurjopay_verification(
    PDO $database,
    string $merchantReference,
    string $providerReference,
    array $response
): string {
    $query = $database->prepare(
        'SELECT p.order_id, p.payment_status, p.amount, o.status AS order_status
         FROM order_payments p
         JOIN customer_orders o ON o.id = p.order_id
         WHERE p.provider = :provider AND p.transaction_reference = :reference
         LIMIT 1'
    );
    $query->execute(['provider' => 'shurjopay', 'reference' => $merchantReference]);
    $payment = $query->fetch();
    if (!$payment) {
        return 'invalid';
    }
    $result = shurjopay_verification_result(
        $response,
        $merchantReference,
        $providerReference,
        (string) $payment['amount']
    );
    if ($result === 'invalid') {
        return $result;
    }

    try {
        $database->beginTransaction();
        $lock = $database->prepare(
            'SELECT p.payment_status, o.status AS order_status
             FROM order_payments p
             JOIN customer_orders o ON o.id = p.order_id
             WHERE p.order_id = :order_id AND p.provider = :provider
             FOR UPDATE'
        );
        $lock->execute(['order_id' => $payment['order_id'], 'provider' => 'shurjopay']);
        $current = $lock->fetch();
        if (!$current) {
            $database->rollBack();
            return 'invalid';
        }
        if ((string) $current['payment_status'] === 'paid') {
            $database->commit();
            return 'paid';
        }
        if ((string) $current['payment_status'] === 'failed' && $result === 'failed') {
            $database->commit();
            return 'failed';
        }
        $update = $database->prepare(
            'UPDATE order_payments SET payment_status = :status
             WHERE order_id = :order_id AND provider = :provider AND payment_status = :previous'
        );
        $update->execute([
            'status' => $result,
            'order_id' => $payment['order_id'],
            'provider' => 'shurjopay',
            'previous' => $current['payment_status'],
        ]);
        $database->commit();
        return $result === 'paid' && (string) $current['order_status'] === 'cancelled'
            ? 'paid_cancelled_order'
            : $result;
    } catch (Throwable $exception) {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
        throw $exception;
    }
}
