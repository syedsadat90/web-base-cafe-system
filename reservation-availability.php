<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/orders.php';
require __DIR__ . '/../includes/reservations.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$date = $_GET['date'] ?? null;
if (!is_string($date) || !reservation_date_is_bookable($date)) {
    http_response_code(400);
    echo json_encode(['error' => 'Choose a valid future date.']);
    exit;
}

try {
    echo json_encode([
        'date' => $date,
        'capacity' => 24,
        'slots' => reservation_slot_availability(database_connection(), $date),
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (PDOException $exception) {
    error_log('Coffee O Clock reservation availability error: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode(['error' => 'Live availability is temporarily unavailable.']);
}
