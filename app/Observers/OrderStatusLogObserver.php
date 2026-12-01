<?php

namespace App\Observers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Models\User;
use App\Support\OrderStatusContext;
use BackedEnum;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Holat o'zgarishi qayerdan kelmasin (sayt, bot, Mini App, panel, kuryer) tarixga yoziladi. Log xatosi buyurtmani to'xtatmaydi. */
class OrderStatusLogObserver
{
    public function created(Order $order): void
    {
        $this->write($order, null, $this->value($order->status) ?? ($order->getRawOriginal('status') ?: OrderStatus::Pending->value));
    }

    public function updated(Order $order): void
    {
        if ($order->wasChanged('status')) {
            $this->write($order, $this->value($order->getOriginal('status')), $this->value($order->status));
        }
    }

    private function write(Order $order, ?string $from, ?string $to): void
    {
        if ($to === null) {
            return;
        }

        try {
            $context = OrderStatusContext::current();
            $actor = $context['actor'] ?? auth()->user();

            OrderStatusLog::query()->create([
                'order_id' => $order->getKey(),
                'from_status' => $from,
                'to_status' => $to,
                'actor_id' => $actor?->getKey(),
                'actor_type' => $context['type'] ?? $this->guessType($actor),
                'note' => $context['note'] ?? null,
            ]);
        } catch (Throwable $e) {
            Log::warning('Order status log failed: '.$e->getMessage(), ['order' => $order->getKey()]);
        }
    }

    private function guessType(?User $actor): string
    {
        return match (true) {
            $actor === null => 'system',
            $actor->isStaff() => 'staff',
            default => 'customer',
        };
    }

    private function value(mixed $status): ?string
    {
        return $status instanceof BackedEnum ? (string) $status->value : ($status === null ? null : (string) $status);
    }
}
