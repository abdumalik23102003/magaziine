<?php

namespace App\Events\Live;

/** Buyurtma holati o'zgardi (payload.from: oldingi holat). */
class OrderStatusChanged extends OrderLiveEvent
{
    public function broadcastAs(): string
    {
        return 'order.status';
    }
}
