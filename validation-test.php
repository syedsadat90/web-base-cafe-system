<?php
declare(strict_types=1);

require __DIR__ . '/../includes/validation.php';
require __DIR__ . '/../includes/form-validation.php';
require __DIR__ . '/../includes/inventory.php';
require __DIR__ . '/../includes/orders.php';
require __DIR__ . '/../includes/reservations.php';
require __DIR__ . '/../includes/reports.php';
require_once __DIR__ . '/../includes/coupons.php';
require_once __DIR__ . '/../includes/assistant-chat.php';

$checks = [
    'valid email and password' => valid_login_input('staff@example.com', 'coffee123'),
    'email is normalized' => normalize_email('  STAFF@EXAMPLE.COM ') === 'staff@example.com',
    'invalid email rejected' => !valid_login_input('not-an-email', 'coffee123'),
    'empty password rejected' => !valid_login_input('staff@example.com', ''),
    'non-string input rejected' => !valid_login_input([], null),
    'menu text is trimmed' => (static function (): bool {
        $_POST = ['name' => ' Latte '];
        return post_text('name', 20) === 'Latte';
    })(),
    'menu text length is limited' => (static function (): bool {
        $_POST = ['name' => str_repeat('a', 21)];
        return post_text('name', 20) === null;
    })(),
    'positive decimal is normalized' => (static function (): bool {
        $_POST = ['price' => '12.5'];
        return post_positive_number('price') === '12.50';
    })(),
    'zero quantity is accepted when requested' => (static function (): bool {
        $_POST = ['quantity' => '0'];
        return post_positive_number('quantity', true) === '0.00';
    })(),
    'negative quantity is rejected' => (static function (): bool {
        $_POST = ['quantity' => '-1'];
        return post_positive_number('quantity', true) === null;
    })(),
    'amount above decimal column limit is rejected' => (static function (): bool {
        $_POST = ['price' => '100000000'];
        return post_positive_number('price') === null;
    })(),
    'record ID must be a positive integer' => (static function (): bool {
        $_POST = ['id' => '2'];
        $valid = post_record_id() === 2;
        $_POST = ['id' => '2.5'];
        return $valid && post_record_id() === null;
    })(),
    'inventory summary separates low and out-of-stock items' => inventory_summary([
        ['quantity' => '0', 'reorder_level' => '2'],
        ['quantity' => '1', 'reorder_level' => '2'],
        ['quantity' => '5', 'reorder_level' => '2'],
    ]) === ['total' => 3, 'low_stock' => 1, 'out_of_stock' => 1],
    'customer phone is normalized and validated' =>
        normalize_customer_phone('+880 1712-345-678') === '+8801712345678'
        && valid_customer_phone('+880 1712-345-678'),
    'Bangladesh local and international phone formats match' =>
        normalize_customer_phone('01712-345678') === '+8801712345678'
        && normalize_customer_phone('+880 1712-345-678') === '+8801712345678'
        && normalize_customer_phone('8801712345678') === '+8801712345678',
    'invalid customer phone is rejected' => !valid_customer_phone('phone-number'),
    'assistant defaults to a small local Ollama model' => (static function (): bool {
        $original = getenv('OLLAMA_MODEL');
        putenv('OLLAMA_MODEL');
        $usesDefault = assistant_chat_model() === 'llama3.2:3b';
        if (is_string($original)) {
            putenv('OLLAMA_MODEL=' . $original);
        } else {
            putenv('OLLAMA_MODEL');
        }
        return $usesDefault;
    })(),
    'assistant supports a locally configured Ollama model' => (static function (): bool {
        $original = getenv('OLLAMA_MODEL');
        putenv('OLLAMA_MODEL=custom-model:latest');
        $model = assistant_chat_model();
        if (is_string($original)) {
            putenv('OLLAMA_MODEL=' . $original);
        } else {
            putenv('OLLAMA_MODEL');
        }
        return $model === 'custom-model:latest';
    })(),
    'assistant gives actionable local Ollama connection guidance' =>
        str_contains(assistant_chat_error_message(0, 'llama3.2:3b', true), '127.0.0.1:11434')
        && str_contains(assistant_chat_error_message(0, 'llama3.2:3b', true), 'Start Ollama'),
    'assistant explains how to install a missing local model' =>
        str_contains(assistant_chat_error_message(404, 'llama3.2:3b'), 'ollama pull llama3.2:3b'),
    'other assistant errors mention only the local HTTP status and model' =>
        assistant_chat_error_message(500, 'llama3.2:3b') ===
        'Ollama returned HTTP 500. Check that Ollama is running locally and the model `llama3.2:3b` is available, then try again.',
    'payment labels distinguish gateway, manual transfer, and cash on delivery' =>
        payment_method_label('shurjopay') === 'ShurjoPay hosted checkout'
        && payment_method_label('manual_transfer') === 'Manual mobile-wallet transfer'
        && payment_method_label('cash_on_delivery') === 'Cash on delivery',
    'gateway configuration stays unavailable until complete settings exist' => (static function (): bool {
        $names = [
            'SHURJOPAY_MODE',
            'SHURJOPAY_USERNAME',
            'SHURJOPAY_PASSWORD',
            'SHURJOPAY_PREFIX',
            'SHURJOPAY_API_URL',
            'SHURJOPAY_CALLBACK_URL',
            'MANUAL_PAYMENT_INSTRUCTIONS',
        ];
        $original = [];
        foreach ($names as $name) {
            $original[$name] = getenv($name);
            putenv($name);
        }
        try {
            $configuredInstructions = manual_payment_instructions();
            return checkout_payment_method_is_available('cash_on_delivery')
                && !shurjopay_is_configured()
                && !checkout_payment_method_is_available('shurjopay')
                && checkout_payment_method_is_available('manual_transfer')
                && is_string($configuredInstructions)
                && trim($configuredInstructions) !== '';
        } finally {
            foreach ($original as $name => $value) {
                putenv($value === false ? $name : $name . '=' . $value);
            }
        }
    })(),
    'ShurjoPay settings do not re-enable removed hosted checkout' => (static function (): bool {
        $values = [
            'SHURJOPAY_MODE' => 'sandbox',
            'SHURJOPAY_USERNAME' => 'sandbox-user',
            'SHURJOPAY_PASSWORD' => 'sandbox-password',
            'SHURJOPAY_PREFIX' => 'TEST',
            'SHURJOPAY_API_URL' => 'https://sandbox.shurjopayment.com',
            'SHURJOPAY_CALLBACK_URL' => 'https://example.test/actions/shurjopay-return.php',
        ];
        $original = [];
        foreach ($values as $name => $value) {
            $original[$name] = getenv($name);
            putenv($name . '=' . $value);
        }
        try {
            return checkout_payment_method_is_available('cash_on_delivery')
                && shurjopay_is_configured() === function_exists('curl_init')
                && !checkout_payment_method_is_available('shurjopay')
                && !checkout_payment_method_is_available('unknown');
        } finally {
            foreach ($original as $name => $value) {
                putenv($value === false ? $name : $name . '=' . $value);
            }
        }
    })(),
    'manual transfers require configured instructions and a plausible transaction reference' => (static function (): bool {
        $original = getenv('MANUAL_PAYMENT_INSTRUCTIONS');
        try {
            putenv('MANUAL_PAYMENT_INSTRUCTIONS');
            $configuredByDefault = checkout_payment_method_is_available('manual_transfer')
                && trim((string) manual_payment_instructions()) !== '';
            putenv('MANUAL_PAYMENT_INSTRUCTIONS=Send to the cafe merchant account.');
            $environmentOverrideWorks = manual_payment_instructions() === 'Send to the cafe merchant account.';
            putenv('MANUAL_PAYMENT_INSTRUCTIONS=' . str_repeat('A', 2001));
            $longInstructionsDisabled = !checkout_payment_method_is_available('manual_transfer');
            $validReferences = manual_transfer_reference_is_valid('A1B2-C3D4')
                && manual_transfer_reference_is_valid('trx.123/ABC')
                && !manual_transfer_reference_is_valid('x')
                && !manual_transfer_reference_is_valid('transfer id with spaces')
                && !manual_transfer_reference_is_valid(str_repeat('A', 81));
            return $configuredByDefault && $environmentOverrideWorks
                && $longInstructionsDisabled && $validReferences;
        } finally {
            putenv($original === false
                ? 'MANUAL_PAYMENT_INSTRUCTIONS'
                : 'MANUAL_PAYMENT_INSTRUCTIONS=' . $original);
        }
    })(),
    'payment order references match the stored merchant reference format' => (static function (): bool {
        $reference = payment_order_reference('TEST');
        return preg_match('/^TEST[A-F0-9]{24}$/', $reference) === 1;
    })(),
    'shurjoPay hosted checkout URL accepts only provider HTTPS hosts' =>
        shurjopay_checkout_url_is_safe('https://www.sandbox.shurjopayment.com/checkout/123')
        && !shurjopay_checkout_url_is_safe('http://www.sandbox.shurjopayment.com/checkout/123')
        && !shurjopay_checkout_url_is_safe('https://shurjopayment.com.attacker.test/checkout')
        && !shurjopay_checkout_url_is_safe('https://user@shurjopayment.com/checkout'),
    'shurjoPay checkout payload omits optional billing fields but retains required city' =>
        (static function (): bool {
            $payload = shurjopay_checkout_payload(
                ['prefix' => 'TEST', 'callback_url' => 'https://example.test/return'],
                'token',
                1,
                'TEST123',
                '125.00',
                'Test Customer',
                '+8801712345678',
                '12 Test Road, Dhaka',
                'Dhaka'
            );
            return $payload['customer_city'] === 'Dhaka'
                && $payload['customer_address'] === '12 Test Road, Dhaka'
                && !array_key_exists('customer_email', $payload)
                && !array_key_exists('customer_state', $payload)
                && !array_key_exists('customer_postcode', $payload)
                && !array_key_exists('customer_post_code', $payload);
        })(),
    'shurjoPay payment verification binds order, amount, and currency' => (static function (): bool {
        $reference = 'COC' . str_repeat('A1', 12);
        $response = [[
            'order_id' => $reference,
            'sp_order_id' => 'SP-TEST-1',
            'sp_code' => '1000',
            'amount' => '125.00',
            'currency' => 'BDT',
        ]];
        return shurjopay_verification_result($response, $reference, 'SP-TEST-1', '125.00') === 'paid'
            && shurjopay_verification_result($response, 'OTHER', 'SP-TEST-1', '125.00') === 'invalid'
            && shurjopay_verification_result($response, $reference, 'SP-OTHER', '125.00') === 'invalid'
            && shurjopay_verification_result($response, $reference, 'SP-TEST-1', '126.00') === 'invalid'
            && shurjopay_verification_result(
                [array_merge($response[0], ['currency' => 'USD'])],
                $reference,
                'SP-TEST-1',
                '125.00'
            ) === 'invalid'
            && shurjopay_verification_result(
                [array_merge($response[0], ['sp_code' => '2000'])],
                $reference,
                'SP-TEST-1',
                '125.00'
            ) === 'failed';
    })(),
    'live shurjoPay mode rejects sandbox endpoints and HTTP callbacks' => (static function (): bool {
        $names = [
            'SHURJOPAY_MODE',
            'SHURJOPAY_USERNAME',
            'SHURJOPAY_PASSWORD',
            'SHURJOPAY_PREFIX',
            'SHURJOPAY_API_URL',
            'SHURJOPAY_CALLBACK_URL',
        ];
        $original = [];
        foreach ($names as $name) {
            $original[$name] = getenv($name);
        }
        putenv('SHURJOPAY_MODE=live');
        putenv('SHURJOPAY_USERNAME=test');
        putenv('SHURJOPAY_PASSWORD=test-secret');
        putenv('SHURJOPAY_PREFIX=TEST');
        putenv('SHURJOPAY_API_URL=https://sandbox.shurjopayment.com');
        putenv('SHURJOPAY_CALLBACK_URL=http://localhost/callback');
        try {
            shurjopay_configuration();
            return false;
        } catch (RuntimeException) {
        } finally {
            foreach ($original as $name => $value) {
                putenv($value === false ? $name : $name . '=' . $value);
            }
        }
        return true;
    })(),
    'reservation dates must be valid and not in the past' =>
        reservation_date_is_bookable(date('Y-m-d'))
        && reservation_date_is_bookable(date('Y-m-d', strtotime('+1 day')))
        && !reservation_date_is_bookable(date('Y-m-d', strtotime('-1 day'))),
    'reservation capacity rejects invalid guest counts' =>
        !reservation_guest_count_is_valid(0)
        && !reservation_guest_count_is_valid(25)
        && reservation_guest_count_is_valid(24),
    'sales report periods are constrained to supported ranges' =>
        report_period_days('7') === 7 && report_period_days(30) === 30
        && report_period_days('90') === 90 && report_period_days('365') === null
        && report_period_days(['7']) === null,
    'percentage coupon calculates a bounded discount' => calculate_coupon_discount([
        'is_active' => 1,
        'usage_limit' => null,
        'usage_count' => 0,
        'minimum_order' => '200.00',
        'discount_type' => 'percent',
        'discount_value' => '10.00',
        'starts_at' => null,
        'ends_at' => null,
    ], 25000) === 2500,
    'coupon rejects unmet minimum, exhausted use, and expired codes' =>
        calculate_coupon_discount([
            'is_active' => 1, 'usage_limit' => null, 'usage_count' => 0,
            'minimum_order' => '200.00', 'discount_type' => 'percent',
            'discount_value' => '10.00', 'starts_at' => null, 'ends_at' => null,
        ], 19999) === null
        && calculate_coupon_discount([
            'is_active' => 1, 'usage_limit' => 1, 'usage_count' => 1,
            'minimum_order' => '0.00', 'discount_type' => 'fixed',
            'discount_value' => '50.00', 'starts_at' => null, 'ends_at' => null,
        ], 10000) === null
        && calculate_coupon_discount([
            'is_active' => 1, 'usage_limit' => null, 'usage_count' => 0,
            'minimum_order' => '0.00', 'discount_type' => 'fixed',
            'discount_value' => '50.00', 'starts_at' => null,
            'ends_at' => '2020-01-01 00:00:00',
        ], 10000, strtotime('2026-01-01 00:00:00')) === null,
    'fixed coupon never discounts more than the subtotal' => calculate_coupon_discount([
        'is_active' => 1,
        'usage_limit' => null,
        'usage_count' => 0,
        'minimum_order' => '0.00',
        'discount_type' => 'fixed',
        'discount_value' => '500.00',
        'starts_at' => null,
        'ends_at' => null,
    ], 1000) === 1000,
    'order quantities ignore zero and retain selected items' =>
        valid_order_quantities(['2' => '0', '5' => '3']) === [5 => 3],
    'empty or excessive order quantities are rejected' =>
        valid_order_quantities(['2' => '0']) === null
        && valid_order_quantities(['2' => '21']) === null,
    'order statuses follow delivery progression' =>
        next_order_statuses('pending') === ['confirmed', 'cancelled']
        && next_order_statuses('confirmed') === ['preparing', 'cancelled']
        && next_order_statuses('preparing') === ['out_for_delivery', 'cancelled']
        && next_order_statuses('out_for_delivery') === ['delivered']
        && next_order_statuses('delivered') === [],
    'delivery estimate updates with order status and formats midnight clearly' => (static function (): bool {
        $morning = strtotime('2026-01-01 10:00:00');
        $pending = customer_delivery_estimate(['status' => 'pending'], $morning);
        $confirmed = customer_delivery_estimate(['status' => 'confirmed'], $morning);
        $preparing = customer_delivery_estimate(
            ['status' => 'preparing'],
            strtotime('2026-01-01 23:40:00')
        );
        $dispatch = customer_delivery_estimate(['status' => 'out_for_delivery'], $morning);
        $anchored = customer_delivery_estimate([
            'status' => 'pending',
            'created_at' => '2026-01-01 23:16:00',
            'history' => [
                ['status' => 'pending', 'changed_at' => '2026-01-01 23:16:00'],
            ],
        ], strtotime('2026-01-01 18:00:00'));

        return is_array($pending)
            && $pending['window'] === '10:30 am – 10:45 am Jan 1'
            && str_contains($pending['note'], '30–45 minutes based on the current order status')
            && is_array($confirmed)
            && $confirmed['window'] === '10:25 am – 10:35 am Jan 1'
            && is_array($preparing)
            && $preparing['window'] === '11:55 pm Jan 1 – 12:10 am Jan 2'
            && is_array($dispatch)
            && $dispatch['title'] === 'Approximate arrival'
            && $dispatch['window'] === '10:10 am – 10:20 am Jan 1'
            && str_contains($dispatch['note'], '10–20 minutes based on the current order status')
            && is_array($anchored)
            && $anchored['window'] === '11:46 pm Jan 1 – 12:01 am Jan 2';
    })(),
    'delivered orders show actual delivery time' => customer_delivery_estimate([
        'status' => 'delivered',
        'history' => [
            ['status' => 'delivered', 'changed_at' => '2026-01-01 10:42:00'],
        ],
    ])['title'] === 'Delivered'
        && customer_delivery_estimate([
            'status' => 'delivered',
            'history' => [
                ['status' => 'delivered', 'changed_at' => '2026-01-01 10:42:00'],
            ],
        ])['window'] === 'Jan 1, 2026 · 10:42 am',
    'cancelled orders have no delivery estimate' =>
        customer_delivery_estimate(['status' => 'cancelled']) === null,
];

$failed = false;
foreach ($checks as $name => $passed) {
    echo ($passed ? 'PASS' : 'FAIL') . " - {$name}\n";
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
