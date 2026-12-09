<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/form-validation.php';
require __DIR__ . '/../includes/orders.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}
if (!csrf_is_valid($_POST['csrf_token'] ?? null)) {
    http_response_code(400);
    exit('The transfer form expired. Return to your order and try again.');
}

$orderCode = is_string($_POST['order_code'] ?? null)
    ? strtoupper(trim($_POST['order_code']))
    : '';
$phone = is_string($_POST['phone'] ?? null)
    ? normalize_customer_phone($_POST['phone'])
    : '';
$transferReference = post_text('transfer_reference', 80);

if (!valid_customer_phone($phone) || $transferReference === null
    || !manual_transfer_reference_is_valid($transferReference)) {
    $_SESSION['order_confirmation'] = ['code' => $orderCode, 'phone' => $phone];
    $_SESSION['payment_notice'] = 'Enter a valid transaction reference from your mobile wallet.';
    $_SESSION['payment_notice_type'] = 'error';
    header('Location: ../track-order.php', true, 303);
    exit;
}

try {
    if (!submit_manual_payment_reference(
        database_connection(),
        $orderCode,
        $phone,
        $transferReference
    )) {
        $_SESSION['order_confirmation'] = ['code' => $orderCode, 'phone' => $phone];
        $_SESSION['payment_notice'] = 'This order is not awaiting a transfer reference. Refresh tracking or contact the cafe.';
        $_SESSION['payment_notice_type'] = 'error';
        header('Location: ../track-order.php', true, 303);
        exit;
    }

    $_SESSION['order_confirmation'] = ['code' => $orderCode, 'phone' => $phone];
    $_SESSION['payment_notice'] = 'Transfer reference submitted. The order remains unpaid until cafe staff verify the funds.';
    $_SESSION['payment_notice_type'] = 'success';
    header('Location: ../track-order.php', true, 303);
    exit;
} catch (PDOException $exception) {
    $_SESSION['order_confirmation'] = ['code' => $orderCode, 'phone' => $phone];
    if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
        $_SESSION['payment_notice'] = 'That transfer reference is already linked to an order. Check it or contact the cafe.';
    } else {
        error_log('Coffee O Clock manual transfer reference error: ' . $exception->getMessage());
        $_SESSION['payment_notice'] = 'Could not save the transfer reference. Please try again later.';
    }
    $_SESSION['payment_notice_type'] = 'error';
    header('Location: ../track-order.php', true, 303);
    exit;
} catch (Throwable $exception) {
    error_log('Coffee O Clock manual transfer reference error: ' . $exception->getMessage());
    $_SESSION['order_confirmation'] = ['code' => $orderCode, 'phone' => $phone];
    $_SESSION['payment_notice'] = 'Could not save the transfer reference. Please try again later.';
    $_SESSION['payment_notice_type'] = 'error';
    header('Location: ../track-order.php', true, 303);
    exit;
}
