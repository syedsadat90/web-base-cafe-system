<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/reports.php';

require_signed_in();
$days = report_period_days($_GET['days'] ?? '7');
if ($days === null) {
    http_response_code(400);
    exit('Choose a report period of 7, 30, or 90 days.');
}

try {
    $report = sales_report(database_connection(), $days);
} catch (PDOException $exception) {
    error_log('Coffee O Clock report export error: ' . $exception->getMessage());
    http_response_code(503);
    exit('The sales report is temporarily unavailable.');
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="coffee-oclock-sales-' . $days . '-days.csv"');
header('Cache-Control: no-store');
$output = fopen('php://output', 'wb');
if ($output === false) {
    http_response_code(500);
    exit('Could not generate the sales report.');
}

fputcsv($output, ['Coffee O Clock sales report', 'Last ' . $days . ' days']);
fputcsv($output, ['Delivered orders', (int) $report['summary']['order_count']]);
fputcsv($output, ['Net sales', number_format((float) $report['summary']['revenue'], 2, '.', '')]);
fputcsv($output, ['Coupon savings', number_format((float) $report['summary']['discounts'], 2, '.', '')]);
fputcsv($output, []);
fputcsv($output, ['Date', 'Delivered orders', 'Net sales']);
foreach ($report['daily'] as $day) {
    fputcsv($output, [
        $day['sale_date'],
        (int) $day['order_count'],
        number_format((float) $day['revenue'], 2, '.', ''),
    ]);
}
fclose($output);
