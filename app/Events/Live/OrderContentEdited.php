<?php

namespace App\Events\Live;

/** Buyurtma tarkibi yoki ma'lumoti tahrirlandi (payload.by: customer|staff, payload.ops: o'zgarish turlari). */
class OrderContentEdited extends OrderLiveEvent
{
    public function broadcastAs(): string
    {
        return 'order.edited';
    }
}
