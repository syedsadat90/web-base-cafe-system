<?php
declare(strict_types=1);

require __DIR__ . '/../includes/action.php';
require __DIR__ . '/../includes/orders.php';

require_post_action();
$id = post_record_id();
$decision = post_text('decision', 10);
if ($id === null || !in_array($decision, ['verify', 'reject'], true)) {
    finish_action('Choose a valid manual payment review action.', 'error');
}

try {
    if (!review_manual_payment(
        database_connection(),
        $id,
        $decision,
        (int) $_SESSION['user_id']
    )) {
        finish_action('That manual payment is unavailable or has already been reviewed.', 'error');
    }

    finish_action($decision === 'verify'
        ? 'Transfer verified. The order is now marked paid.'
        : 'Transfer rejected. The order remains unpaid.');
} catch (Throwable $exception) {
    error_log('Coffee O Clock manual payment review error: ' . $exception->getMessage());
    finish_action('Could not update the manual payment. Refresh and try again.', 'error');
}
