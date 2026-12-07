<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Courier;
use App\Services\Couriers\CourierBalances;
use App\Support\Money;
use Illuminate\Http\JsonResponse;

/** Kuryerlar ro'yxati: smena holati, oxirgi joy va hisob (qarz, ish haqi qoldig'i). */
class StaffCourierController extends ApiController
{
    public function index(CourierBalances $balances): JsonResponse
    {
        $couriers = Courier::query()->with('user:id,name')->orderBy('id')->get();
        $money = $balances->forCouriers($couriers);

        return $this->respond($couriers->map(fn (Courier $courier): array => [
            'id' => $courier->id,
            'name' => $courier->user?->name,
            'phone' => $courier->phone,
            'status' => $courier->status->value,
            'vehicle' => $courier->vehicle->value,
            'apartment_id' => $courier->apartment_id,
            'on_shift' => (bool) $courier->on_shift,
            'on_pause' => (bool) $courier->on_pause,
            'location' => $courier->last_lat === null ? null : ['lat' => (float) $courier->last_lat, 'lng' => (float) $courier->last_lng, 'at' => $courier->location_at?->toIso8601String()],
            'debt' => Money::roundSom($money[$courier->id]['debt'] ?? 0),
            'balance' => Money::roundSom($money[$courier->id]['balance'] ?? 0),
            'earned_today' => Money::roundSom($money[$courier->id]['today'] ?? 0),
        ])->values());
    }
}
