<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\Couriers\CourierCustody;

/** FAZA M: buyurtma kuryerga biriktirilishi, holati yoki summasi o'zgarganda zimma yozuvlarini moslaydi. */
class OrderCustodyObserver
{
    public function __construct(private CourierCustody $custody) {}

    public function saved(Order $order): void
    {
        if ($order->wasRecentlyCreated || $order->wasChanged(['courier_id', 'status', 'cash_due'])) {
            $this->custody->sync($order);
        }
    }
}
