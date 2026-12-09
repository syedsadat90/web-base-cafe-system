<?php
declare(strict_types=1);

require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/coupons.php';
require __DIR__ . '/../includes/orders.php';
require __DIR__ . '/../includes/customers.php';
require __DIR__ . '/../includes/reservations.php';
require __DIR__ . '/../includes/reports.php';

$database = database_connection();
$token = strtoupper(substr(bin2hex(random_bytes(6)), 0, 10));
$menuName = 'Test item ' . $token;
$inventoryName = 'Test stock ' . $token;
$phone = '+88017123' . str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
$couponCode = 'TEST' . $token;
$orderIds = [];
$temporaryUserId = null;
$profilePhone = null;
$testFailed = false;

try {
    $staffId = $database->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();
    if (!$staffId) {
        $staff = $database->prepare(
            'INSERT INTO users (full_name, email, password_hash)
             VALUES (:name, :email, :password_hash)'
        );
        $staff->execute([
            'name' => 'Integration Test',
            'email' => 'integration-' . strtolower($token) . '@example.test',
            'password_hash' => password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT),
        ]);
        $temporaryUserId = (int) $database->lastInsertId();
        $staffId = $temporaryUserId;
    }

    $menu = $database->prepare(
        'INSERT INTO menu_items (name, category, price) VALUES (:name, :category, :price)'
    );
    $menu->execute(['name' => $menuName, 'category' => 'Test', 'price' => '150.00']);
    $menuId = (int) $database->lastInsertId();

    $stock = $database->prepare(
        'INSERT INTO inventory_items (name, unit, quantity, reorder_level)
         VALUES (:name, :unit, :quantity, :reorder)'
    );
    $stock->execute([
        'name' => $inventoryName,
        'unit' => 'kg',
        'quantity' => '1.00',
        'reorder' => '0.10',
    ]);
    $inventoryId = (int) $database->lastInsertId();
    $database->prepare(
        'INSERT INTO menu_recipes (menu_item_id, inventory_item_id, quantity_required)
         VALUES (:menu_id, :inventory_id, :quantity)'
    )->execute(['menu_id' => $menuId, 'inventory_id' => $inventoryId, 'quantity' => '0.10']);

    $customerId = register_customer($database, 'Integration Customer', $phone, 'TestPassword123!');
    $database->prepare('UPDATE customer_accounts SET points = 1000 WHERE id = :id')
        ->execute(['id' => $customerId]);
    create_coupon($database, $couponCode, 'percent', '10.00', '0.00', null);

    $firstOrder = create_customer_order(
        $database,
        'Integration Customer',
        $phone,
        '123 Test Street, Test City',
        '',
        [$menuId => 2],
        $couponCode,
        $customerId,
        100
    );
    $orderIds[] = $firstOrder['id'];
    if ((float) $firstOrder['total'] !== 260.0) {
        throw new RuntimeException('Coupon and loyalty discounts did not produce the expected total.');
    }
    $stockAfterOrder = (float) $database->query(
        'SELECT quantity FROM inventory_items WHERE id = ' . $inventoryId
    )->fetchColumn();
    if (abs($stockAfterOrder - 0.80) > 0.001) {
        throw new RuntimeException('Recipe stock was not deducted when the order was placed.');
    }

    foreach (['confirmed', 'preparing', 'cancelled'] as $status) {
        if (!change_customer_order_status($database, (int) $firstOrder['id'], $status, (int) $staffId)) {
            throw new RuntimeException('The cancellation status progression failed.');
        }
    }
    $stockAfterCancel = (float) $database->query(
        'SELECT quantity FROM inventory_items WHERE id = ' . $inventoryId
    )->fetchColumn();
    $pointsAfterCancel = (int) $database->query(
        'SELECT points FROM customer_accounts WHERE id = ' . $customerId
    )->fetchColumn();
    if (abs($stockAfterCancel - 1.0) > 0.001 || $pointsAfterCancel !== 1000) {
        throw new RuntimeException('Cancellation did not restore stock and redeemed points.');
    }

    $manualOrder = create_customer_order(
        $database,
        'Integration Customer',
        $phone,
        '123 Test Street, Test City',
        '',
        [$menuId => 1],
        '',
        $customerId,
        0,
        'manual_transfer',
        payment_order_reference('TEST')
    );
    $orderIds[] = $manualOrder['id'];
    if ($manualOrder['payment_status'] !== 'pending'
        || change_customer_order_status($database, (int) $manualOrder['id'], 'confirmed', (int) $staffId)
        || submit_manual_payment_reference(
            $database,
            $manualOrder['code'],
            '+88019999999999',
            'TRX-TEST-VERIFY-1'
        )
        || !submit_manual_payment_reference(
            $database,
            $manualOrder['code'],
            $phone,
            'TRX-TEST-VERIFY-1'
        )
        || submit_manual_payment_reference(
            $database,
            $manualOrder['code'],
            $phone,
            'TRX-TEST-VERIFY-2'
        )
        || !review_manual_payment($database, (int) $manualOrder['id'], 'verify', (int) $staffId)
        || !change_customer_order_status($database, (int) $manualOrder['id'], 'confirmed', (int) $staffId)) {
        throw new RuntimeException('Manual transfer submission, verification, or fulfillment failed.');
    }

    $rejectedManualOrder = create_customer_order(
        $database,
        'Integration Customer',
        $phone,
        '123 Test Street, Test City',
        '',
        [$menuId => 1],
        '',
        $customerId,
        0,
        'manual_transfer',
        payment_order_reference('TEST')
    );
    $orderIds[] = $rejectedManualOrder['id'];
    if (!submit_manual_payment_reference(
        $database,
        $rejectedManualOrder['code'],
        $phone,
        'TRX-TEST-REJECT-1'
    )
        || !review_manual_payment(
            $database,
            (int) $rejectedManualOrder['id'],
            'reject',
            (int) $staffId
        )
        || change_customer_order_status(
            $database,
            (int) $rejectedManualOrder['id'],
            'confirmed',
            (int) $staffId
        )) {
        throw new RuntimeException('Rejected manual transfers were incorrectly fulfilled.');
    }

    $secondOrder = create_customer_order(
        $database,
        'Integration Customer',
        $phone,
        '123 Test Street, Test City',
        '',
        [$menuId => 1],
        '',
        $customerId
    );
    $orderIds[] = $secondOrder['id'];
    foreach (['confirmed', 'preparing', 'out_for_delivery', 'delivered'] as $status) {
        if (!change_customer_order_status($database, (int) $secondOrder['id'], $status, (int) $staffId)) {
            throw new RuntimeException('The delivery status progression failed.');
        }
    }
    $earnedPoints = (int) $database->query(
        'SELECT points FROM customer_accounts WHERE id = ' . $customerId
    )->fetchColumn();
    if ($earnedPoints !== 1001) {
        throw new RuntimeException('Delivered order did not award loyalty points.');
    }

    $reservationDate = date('Y-m-d', strtotime('+30 days'));
    create_table_reservation(
        $database,
        'Integration Customer',
        $phone,
        12,
        $reservationDate,
        '20:00:00',
        ''
    );
    create_table_reservation(
        $database,
        'Integration Customer',
        $phone,
        12,
        $reservationDate,
        '20:00:00',
        ''
    );
    $slotAvailability = reservation_slot_availability($database, $reservationDate);
    if ($slotAvailability['20:00']['remaining'] !== 0
        || $slotAvailability['20:00']['available']) {
        throw new RuntimeException('Reservation availability did not reflect the full slot.');
    }
    $slotWasFull = false;
    try {
        create_table_reservation(
            $database,
            'Integration Customer',
            $phone,
            1,
            $reservationDate,
            '20:00:00',
            ''
        );
    } catch (DomainException) {
        $slotWasFull = true;
    }
    if (!$slotWasFull) {
        throw new RuntimeException('Reservation capacity allowed an overbooked slot.');
    }

    $profilePhone = '+88017123' . str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
    $wrongPasswordRejected = false;
    try {
        update_customer_profile(
            $database,
            $customerId,
            'Updated Integration Customer',
            $profilePhone,
            'WrongPassword123!',
            null
        );
    } catch (DomainException) {
        $wrongPasswordRejected = true;
    }
    if (!$wrongPasswordRejected || !find_customer_by_phone($database, $phone)) {
        throw new RuntimeException('Profile settings changed without the current password.');
    }

    $updatedProfile = update_customer_profile(
        $database,
        $customerId,
        'Updated Integration Customer',
        $profilePhone,
        'TestPassword123!',
        'UpdatedPassword123!'
    );
    $updatedCustomer = find_customer_by_phone($database, $profilePhone);
    if ($updatedProfile['phone'] !== $profilePhone
        || !$updatedCustomer
        || !password_verify('UpdatedPassword123!', (string) $updatedCustomer['password_hash'])
        || count(customer_order_history($database, $profilePhone)) !== 4
        || count(customer_reservation_history($database, $profilePhone)) !== 2) {
        throw new RuntimeException('Profile updates did not preserve linked order and reservation history.');
    }

    $gatewayReference = 'TEST' . strtoupper(bin2hex(random_bytes(12)));
    $newGatewayCheckoutRejected = false;
    try {
        create_customer_order(
            $database,
            'Updated Integration Customer',
            $profilePhone,
            '123 Test Street, Test City',
            '',
            [$menuId => 1],
            '',
            $customerId,
            0,
            'shurjopay',
            $gatewayReference
        );
    } catch (InvalidArgumentException) {
        $newGatewayCheckoutRejected = true;
    }
    if (!$newGatewayCheckoutRejected) {
        throw new RuntimeException('New ShurjoPay checkout was unexpectedly accepted.');
    }

    $gatewayOrderCode = 'CO-' . strtoupper(bin2hex(random_bytes(6)));
    $gatewayTotal = (string) $database->query(
        'SELECT price FROM menu_items WHERE id = ' . $menuId
    )->fetchColumn();
    $database->prepare(
        'INSERT INTO customer_orders
            (order_code, customer_name, customer_phone, delivery_address, total, payment_method, status)
         VALUES (:code, :name, :phone, :address, :total, :payment, :status)'
    )->execute([
        'code' => $gatewayOrderCode,
        'name' => 'Updated Integration Customer',
        'phone' => $profilePhone,
        'address' => '123 Test Street, Test City',
        'total' => $gatewayTotal,
        'payment' => 'shurjopay',
        'status' => 'pending',
    ]);
    $gatewayOrderId = (int) $database->lastInsertId();
    $orderIds[] = $gatewayOrderId;
    $database->prepare(
        'INSERT INTO customer_order_items
            (order_id, menu_item_id, item_name, quantity, unit_price, line_total)
         VALUES (:order_id, :menu_id, :name, 1, :price, :total)'
    )->execute([
        'order_id' => $gatewayOrderId,
        'menu_id' => $menuId,
        'name' => $menuName,
        'price' => $gatewayTotal,
        'total' => $gatewayTotal,
    ]);
    $database->prepare(
        'INSERT INTO customer_order_status_history (order_id, status)
         VALUES (:order_id, :status)'
    )->execute(['order_id' => $gatewayOrderId, 'status' => 'pending']);
    $database->prepare(
        'INSERT INTO order_payments
            (order_id, provider, payment_status, amount, transaction_reference)
         VALUES (:order_id, :provider, :status, :amount, :reference)'
    )->execute([
        'order_id' => $gatewayOrderId,
        'provider' => 'shurjopay',
        'status' => 'pending',
        'amount' => $gatewayTotal,
        'reference' => $gatewayReference,
    ]);
    $gatewayOrder = [
        'id' => $gatewayOrderId,
        'total' => $gatewayTotal,
        'payment_status' => 'pending',
    ];
    if ($gatewayOrder['payment_status'] !== 'pending'
        || change_customer_order_status($database, (int) $gatewayOrder['id'], 'confirmed', (int) $staffId)) {
        throw new RuntimeException('An unpaid shurjoPay order could be fulfilled.');
    }
    $gatewayVerification = [[
        'order_id' => $gatewayReference,
        'sp_order_id' => 'SP-' . $token,
        'sp_code' => '1000',
        'amount' => $gatewayOrder['total'],
        'currency' => 'BDT',
    ]];
    if (apply_shurjopay_verification(
        $database,
        $gatewayReference,
        'SP-' . $token,
        [array_merge($gatewayVerification[0], ['amount' => '999.00'])]
    ) !== 'invalid') {
        throw new RuntimeException('shurjoPay verification accepted a mismatched amount.');
    }
    if (apply_shurjopay_verification(
        $database,
        $gatewayReference,
        'SP-' . $token,
        [array_merge($gatewayVerification[0], ['sp_code' => '2000'])]
    ) !== 'failed') {
        throw new RuntimeException('A verified unsuccessful shurjoPay response was not recorded.');
    }
    if (apply_shurjopay_verification(
        $database,
        $gatewayReference,
        'SP-' . $token,
        $gatewayVerification
    ) !== 'paid'
        || apply_shurjopay_verification(
            $database,
            $gatewayReference,
            'SP-' . $token,
            $gatewayVerification
        ) !== 'paid'
        || !change_customer_order_status($database, (int) $gatewayOrder['id'], 'confirmed', (int) $staffId)
        || change_customer_order_status($database, (int) $gatewayOrder['id'], 'cancelled', (int) $staffId)) {
        throw new RuntimeException('shurjoPay verification was not idempotent or paid-order fulfillment was unsafe.');
    }

    sales_report($database);
    echo "PASS - discounts, stock, loyalty, manual transfers, reservations, legacy ShurjoPay verification, profile updates, and reports\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'FAIL - ' . $exception->getMessage() . "\n");
    $testFailed = true;
} finally {
    foreach ($orderIds as $orderId) {
        $database->prepare('DELETE FROM customer_orders WHERE id = :id')
            ->execute(['id' => $orderId]);
    }
    $database->prepare('DELETE FROM table_reservations WHERE customer_phone = :phone')
        ->execute(['phone' => $phone]);
    if ($profilePhone !== null) {
        $database->prepare('DELETE FROM table_reservations WHERE customer_phone = :phone')
            ->execute(['phone' => $profilePhone]);
    }
    $database->prepare('DELETE FROM coupons WHERE code = :code')
        ->execute(['code' => $couponCode]);
    $database->prepare('DELETE FROM customer_accounts WHERE phone = :phone')
        ->execute(['phone' => $profilePhone ?? $phone]);
    $database->prepare('DELETE FROM inventory_items WHERE name = :name')
        ->execute(['name' => $inventoryName]);
    $database->prepare('DELETE FROM menu_items WHERE name = :name')
        ->execute(['name' => $menuName]);
    if ($temporaryUserId !== null) {
        $database->prepare('DELETE FROM users WHERE id = :id')
            ->execute(['id' => $temporaryUserId]);
    }
}

exit($testFailed ? 1 : 0);
