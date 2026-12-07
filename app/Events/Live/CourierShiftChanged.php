<?php

namespace App\Events\Live;

use App\Models\Courier;
use App\Support\Live as LiveConfig;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Kuryer smenasi boshlandi, to'xtadi yoki tugadi. Faqat xodimlar kanaliga (orders.staff, punkt kanali) ketadi. */
class CourierShiftChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public int $courierId,
        public ?int $apartmentId,
        public bool $onShift,
        public bool $onPause,
    ) {}

    public static function snapshot(Courier $courier): self
    {
        return new self(
            (int) $courier->getKey(),
            $courier->apartment_id === null ? null : (int) $courier->apartment_id,
            (bool) $courier->on_shift,
            (bool) $courier->on_pause,
        );
    }

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel('orders.staff')];

        if ($this->apartmentId !== null) {
            $channels[] = new PrivateChannel('apartment.'.$this->apartmentId.'.orders');
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'courier.shift';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'courier_id' => $this->courierId,
            'on_shift' => $this->onShift,
            'on_pause' => $this->onPause,
            'at' => now()->toIso8601String(),
        ];
    }

    public function broadcastWhen(): bool
    {
        return LiveConfig::enabled();
    }
}
