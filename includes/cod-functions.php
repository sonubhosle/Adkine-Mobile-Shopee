<?php
/** Cash-on-delivery eligibility and doorstep collection helpers. */

function cod_customer_is_eligible(int $userId): bool
{
    $successfulOrders = (int) (db_fetch_value(
        "SELECT COUNT(*) FROM orders WHERE user_id = ? AND order_status = 'delivered' AND payment_status = 'paid' AND payment_method <> 'cod'",
        [$userId]
    ) ?? 0);

    return $successfulOrders >= 5;
}

function cod_collection_is_paid(?array $collection): bool
{
    return $collection !== null && in_array($collection['collection_status'], ['collected', 'verified', 'reconciled'], true);
}
