<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/customers.php';
require __DIR__ . '/../includes/form-validation.php';
require __DIR__ . '/../includes/orders.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_is_valid($_POST['csrf_token'] ?? null)) {
    http_response_code(400);
    exit('The form expired. Return to your account and try again.');
}
if (empty($_SESSION['customer_id'])) {
    header('Location: ../customer-account.php');
    exit;
}

$name = post_text('name', 100);
$phone = post_text('phone', 20);
$currentPassword = $_POST['current_password'] ?? null;
$newPassword = $_POST['new_password'] ?? null;
$length = static fn (string $value): int =>
    function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);

if ($name === null || $length($name) < 2 || $phone === null
    || !valid_customer_phone($phone) || !is_string($currentPassword)
    || $length($currentPassword) < 8 || $length($currentPassword) > 200
    || !is_string($newPassword) || ($newPassword !== ''
        && ($length($newPassword) < 8 || $length($newPassword) > 200))) {
    $_SESSION['customer_notice'] = 'Check your name, phone number, and password lengths.';
    $_SESSION['customer_notice_type'] = 'error';
    header('Location: ../customer-account.php');
    exit;
}

try {
    $customer = update_customer_profile(
        database_connection(),
        (int) $_SESSION['customer_id'],
        $name,
        $phone,
        $currentPassword,
        $newPassword === '' ? null : $newPassword
    );
    $_SESSION['customer_name'] = $customer['full_name'];
    $_SESSION['customer_phone'] = $customer['phone'];
    session_regenerate_id(true);
    $_SESSION['customer_notice'] = 'Your account settings were saved.';
    $_SESSION['customer_notice_type'] = 'success';
} catch (DomainException $exception) {
    $_SESSION['customer_notice'] = $exception->getMessage();
    $_SESSION['customer_notice_type'] = 'error';
} catch (PDOException $exception) {
    if ($exception->getCode() === '23000') {
        $_SESSION['customer_notice'] = 'Another account already uses that phone number.';
    } else {
        error_log('Coffee O Clock customer profile update error: ' . $exception->getMessage());
        $_SESSION['customer_notice'] = 'Could not save your account settings. Please try again.';
    }
    $_SESSION['customer_notice_type'] = 'error';
} catch (Throwable $exception) {
    error_log('Coffee O Clock customer profile update error: ' . $exception->getMessage());
    $_SESSION['customer_notice'] = 'Could not save your account settings. Please try again.';
    $_SESSION['customer_notice_type'] = 'error';
}

header('Location: ../customer-account.php');
exit;
