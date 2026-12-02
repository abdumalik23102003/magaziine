<?php

namespace App\Observers;

use App\Events\Live\OrderContentEdited;
use App\Models\Order;
use App\Support\Live;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Tahrir jurnaliga yozuv tushganda jonli "buyurtma o'zgardi" hodisasi. */
class OrderEditLiveObserver
{
    public function created(Model $log): void
    {
        if (! Live::enabled()) {
            return;
        }

        try {
            $order = Order::query()->find($log->getAttribute('order_id'));

            if ($order === null) {
                return;
            }

            $ops = collect((array) data_get($log->getAttribute('changes'), 'ops', []))
                ->pluck('type')->filter()->map(fn ($type) => (string) $type)->values()->all();

            event(OrderContentEdited::snapshot($order, [
                'by' => (string) $log->getAttribute('actor_type'),
                'ops' => $ops,
            ]));
        } catch (Throwable $e) {
            Log::warning('Live order edit event skipped: '.$e::class);
        }
    }
}
