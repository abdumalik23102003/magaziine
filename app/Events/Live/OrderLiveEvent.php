<?php

namespace App\Events\Live;

use App\Models\Order;
use App\Support\Live as LiveConfig;
use App\Support\OrderLivePayload;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Jonli buyurtma hodisalarining asosi. Modelni emas, faqat oddiy qiymatlarni saqlaydi (navbatda eskirmaydi),
 * tranzaksiya commit bo'lgandan keyin yuboriladi.
 */
abstract class OrderLiveEvent implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    /** @param array<string, mixed> $payload */
    public function __construct(
        public int $orderId,
        public ?int $customerId,
        public ?int $courierId,
        public array $payload,
        public ?int $previousCourierId = null,
        public bool $toPool = false,
        public ?int $apartmentId = null,
    ) {}

    /** @param array<string, mixed> $extra */
    public static function snapshot(Order $order, array $extra = [], ?int $previousCourierId = null, bool $toPool = false): static
    {
        return new static(
            (int) $order->getKey(),
            $order->user_id === null ? null : (int) $order->user_id,
            $order->courier_id === null ? null : (int) $order->courier_id,
            OrderLivePayload::of($order, $extra),
            $previousCourierId,
            $toPool,
            $order->apartment_id === null ? null : (int) $order->apartment_id,
        );
    }

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel('orders.staff')];

        if ($this->apartmentId !== null) {
            $channels[] = new PrivateChannel('apartment.'.$this->apartmentId.'.orders');
        }

        if ($this->customerId !== null) {
            $channels[] = new PrivateChannel('customer.'.$this->customerId);
        }

        foreach (array_unique(array_filter([$this->courierId, $this->previousCourierId])) as $id) {
            $channels[] = new PrivateChannel('courier.'.$id);
        }

        if ($this->toPool) {
            $channels[] = new PrivateChannel('couriers.open');
        }

        return $channels;
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return $this->payload;
    }

    public function broadcastWhen(): bool
    {
        return LiveConfig::enabled();
    }
}
