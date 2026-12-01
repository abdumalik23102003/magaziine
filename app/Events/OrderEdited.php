<?php

namespace App\Events;

use App\Models\Order;
use App\Models\User;

/** Buyurtma tarkibi yoki ma'lumoti o'zgardi (tranzaksiya tugagandan keyin yuboriladi). */
class OrderEdited
{
    /**
     * @param  list<array<string, mixed>>  $ops  o'zgarishlar ro'yxati (type: item_added, item_removed, item_quantity, details)
     * @param  string  $by  customer | staff
     */
    public function __construct(
        public Order $order,
        public array $ops,
        public string $by,
        public ?User $actor = null,
    ) {}
}
