<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\Orders\EtaService;

/** Holat qayerdan o'zgarmasin (panel, kassa, kuryer), ETA bir xil qoida bilan yangilanadi. */
class OrderEtaObserver
{
    public function __construct(private EtaService $eta) {}

    public function updating(Order $order): void
    {
        $this->eta->refresh($order);
    }
}
