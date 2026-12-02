<?php

namespace App\Events\Live;

/** Kuryer biriktirildi, almashtirildi yoki olib tashlandi (eski kuryerga ham boradi). */
class OrderCourierChanged extends OrderLiveEvent
{
    public function broadcastAs(): string
    {
        return 'order.courier';
    }
}
