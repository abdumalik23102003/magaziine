<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\Api\OrderResource;
use App\Models\Courier;
use App\Models\Order;
use App\Services\Couriers\CourierCustody;
use App\Services\Couriers\CourierDaySummary;
use App\Services\Couriers\CourierLedger;
use App\Services\Couriers\CourierLocationService;
use App\Services\Couriers\CourierOrderService;
use App\Services\Couriers\CourierShiftService;
use App\Support\CourierState;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Kuryer API (ruxsat: courier): smena, buyurtmalar (ochiq / menda / tugatilgan), qadamlar, pul olindi,
 * yetkazilmadi, tovar yo'q, hisob va joylashuv. Biznes mantiq CourierOrderService va CourierShiftService da.
 */
class CourierController extends ApiController
{
    public function __construct(private CourierOrderService $orders, private CourierShiftService $shifts) {}

    public function shift(Request $request): JsonResponse
    {
        return $this->respond($this->shiftState($this->courier($request)));
    }

    public function startShift(Request $request): JsonResponse
    {
        return $this->respond($this->shiftState($this->shifts->start($this->courier($request))));
    }

    public function pauseShift(Request $request): JsonResponse
    {
        return $this->respond($this->shiftState($this->shifts->pause($this->courier($request))));
    }

    public function resumeShift(Request $request): JsonResponse
    {
        return $this->respond($this->shiftState($this->shifts->resume($this->courier($request))));
    }

    public function endShift(Request $request): JsonResponse
    {
        return $this->respond(['summary' => $this->shifts->end($this->courier($request))]);
    }

    public function open(Request $request): JsonResponse
    {
        return $this->list($request, $this->orders->openOrders($this->courier($request)));
    }

    public function mine(Request $request): JsonResponse
    {
        return $this->list($request, $this->orders->mineOrders($this->courier($request)));
    }

    public function done(Request $request): JsonResponse
    {
        return $this->list($request, $this->orders->doneOrders($this->courier($request)));
    }

    public function show(Request $request, int $order): JsonResponse
    {
        return $this->respond($this->one($request, $this->orders->findForCourier($this->courier($request), $order)));
    }

    public function take(Request $request, int $order): JsonResponse
    {
        return $this->respond($this->one($request, $this->orders->take($this->courier($request), $order)));
    }

    /** Keyingi qadam; ixtiyoriy lat/lng bo'lsa kuryer joyi ham yangilanadi. */
    public function advance(Request $request, int $order, CourierLocationService $locations): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
        ]);
        $courier = $this->courier($request);

        if (isset($data['lat'], $data['lng'])) {
            $locations->record($courier, $data['lat'], $data['lng']);
        }

        return $this->respond($this->one($request, $this->orders->advance($courier, $order)));
    }

    public function collect(Request $request, int $order): JsonResponse
    {
        $data = $request->validate([
            'collected_amount' => ['nullable', 'numeric', 'min:0'],
            'delivery_code' => ['nullable', 'string', 'max:16'],
        ]);

        return $this->respond($this->one($request, $this->orders->collect($this->courier($request), $order, isset($data['collected_amount']) ? (string) $data['collected_amount'] : null, $data['delivery_code'] ?? null)));
    }

    public function fail(Request $request, int $order): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', Rule::in((array) config('courier.failed_reasons'))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->respond($this->one($request, $this->orders->fail($this->courier($request), $order, $data['reason'], $data['note'] ?? null)));
    }

    public function markUnavailable(Request $request, int $order, int $item): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);

        return $this->respond($this->one($request, $this->orders->markUnavailable($this->courier($request), $order, $item, $data['reason'])));
    }

    public function clearUnavailable(Request $request, int $order, int $item): JsonResponse
    {
        return $this->respond($this->one($request, $this->orders->clearUnavailable($this->courier($request), $order, $item)));
    }

    public function account(Request $request, CourierLedger $ledger, CourierDaySummary $days, CourierCustody $custody): JsonResponse
    {
        $courier = $this->courier($request);
        $summary = $days->for($courier);

        return $this->respond([
            'to_hand_over' => Money::roundSom($summary['to_hand_over']),
            'in_hand' => Money::roundSom($summary['in_hand']),
            'in_transit' => Money::roundSom($summary['in_transit']),
            'earnings_balance' => Money::roundSom($summary['earnings_balance']),
            'earned_today' => Money::roundSom($summary['earned_today']),
            'pending' => Money::roundSom($custody->holdings([$courier])[$courier->id]['pending'] ?? '0'),
            'today' => ['taken' => $summary['taken'], 'delivered' => $summary['delivered'], 'failed' => $summary['failed'], 'active' => $summary['active']],
            'history' => $ledger->history($courier, 30)->map(fn ($row): array => [
                'id' => $row->id,
                'type' => $row->type instanceof \BackedEnum ? $row->type->value : (string) $row->type,
                'amount' => Money::roundSom($row->amount),
                'order_id' => $row->order_id,
                'created_at' => $row->created_at?->toIso8601String(),
            ])->values(),
            'currency' => 'UZS',
        ]);
    }

    public function location(Request $request, CourierLocationService $locations): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $locations->record($this->courier($request), $data['lat'], $data['lng']);

        return $this->respond(['recorded' => true]);
    }

    private function courier(Request $request): Courier
    {
        $courier = $request->user()->courier()->first();

        abort_unless($courier !== null && CourierState::isActive($courier), 403, __('This account is not an active courier.'));

        return $courier;
    }

    /**
     * @return array<string, mixed>
     */
    private function shiftState(Courier $courier): array
    {
        return [
            'on_shift' => (bool) $courier->on_shift,
            'on_pause' => (bool) $courier->on_pause,
            'started_at' => $courier->shift_started_at?->toIso8601String(),
        ];
    }

    /**
     * @param  iterable<int, Order>  $orders
     */
    private function list(Request $request, iterable $orders): JsonResponse
    {
        return $this->respond(collect($orders)->map(fn ($order): array => $this->one($request, $order))->values());
    }

    /**
     * @return array<string, mixed>
     */
    private function one(Request $request, Order $order): array
    {
        return (new OrderResource($order->load('items')))->resolve($request);
    }
}
