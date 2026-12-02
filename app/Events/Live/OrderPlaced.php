<?php

namespace App\Events\Live;

use Illuminate\Broadcasting\PrivateChannel;

/** Yangi buyurtma tushdi (faqat xodimlarga). */
class OrderPlaced extends OrderLiveEvent
{
    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('orders.staff')];
    }

    public function broadcastAs(): string
    {
        return 'order.placed';
    }
}
