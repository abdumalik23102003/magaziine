<?php

namespace App\Events\Live;

/** Kuryer pulni oldi (payment_status = collected). Payload: collected_amount (so'm). */
class PaymentCollected extends OrderLiveEvent
{
    public function broadcastAs(): string
    {
        return 'payment.collected';
    }
}
