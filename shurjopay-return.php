<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/orders.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$merchantReference = $_REQUEST['order_id'] ?? null;
$providerReference = $_REQUEST['sp_order_id'] ?? '';
if (!is_string($merchantReference) || !preg_match('/^[A-Z0-9]{1,8}[A-F0-9]{24}$/', $merchantReference)
    || !is_string($providerReference)
    || strlen($providerReference) > 80) {
    http_response_code(400);
    exit('The payment response was incomplete. Contact the cafe if you need help.');
}

try {
    $database = database_connection();
    $orderQuery = $database->prepare(
        'SELECT o.order_code, o.customer_phone
         FROM customer_orders o
         JOIN order_payments p ON p.order_id = o.id
         WHERE o.payment_method = :method AND p.provider = :provider
           AND p.transaction_reference = :reference
         LIMIT 1'
    );
    $orderQuery->execute([
        'method' => 'shurjopay',
        'provider' => 'shurjopay',
        'reference' => $merchantReference,
    ]);
    $order = $orderQuery->fetch();
    if (!$order) {
        http_response_code(404);
        exit('The payment order could not be found.');
    }

    try {
        $config = shurjopay_configuration();
        $verification = shurjopay_verify_order(
            $config,
            $providerReference !== '' ? $providerReference : $merchantReference
        );
        $result = apply_shurjopay_verification(
            $database,
            $merchantReference,
            $providerReference,
            $verification
        );
    } catch (Throwable $exception) {
        error_log('Coffee O Clock shurjoPay verification error: ' . $exception->getMessage());
        $result = 'pending';
    }

    $_SESSION['order_confirmation'] = [
        'code' => (string) $order['order_code'],
        'phone' => (string) $order['customer_phone'],
    ];
    $_SESSION['payment_notice'] = match ($result) {
        'paid' => 'Payment verified by shurjoPay. Your order is awaiting cafe confirmation.',
        'paid_cancelled_order' => 'Payment was verified for a cancelled order. Contact the cafe to arrange a refund.',
        'failed' => 'shurjoPay did not confirm payment. The order remains unpaid.',
        'pending' => 'Payment verification is temporarily unavailable. The order remains unpaid until confirmation.',
        default => 'The payment response could not be verified. The order remains unpaid until confirmation.',
    };
    $_SESSION['payment_notice_type'] = $result === 'paid' ? 'success' : 'error';
    header('Location: ../track-order.php', true, 303);
    exit;
} catch (PDOException $exception) {
    error_log('Coffee O Clock shurjoPay callback database error: ' . $exception->getMessage());
    http_response_code(503);
    exit('Order tracking is temporarily unavailable.');
}
