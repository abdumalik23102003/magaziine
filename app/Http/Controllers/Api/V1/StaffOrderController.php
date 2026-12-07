<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Http\Resources\Api\OrderResource;
use App\Models\Courier;
use App\Models\Order;
use App\Services\Couriers\OrderAssignmentService;
use App\Services\Orders\CashierService;
use App\Services\Orders\OrderStateMachine;
use App\Support\LocalDay;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Xodim buyurtmalari (ruxsat: staff): ro'yxat, 360, holat o'tkazish, kuryer biriktirish, kassa tasdig'i. Punkt chegarasi avtomatik. */
class StaffOrderController extends ApiController
{
    public function __construct(private OrderStateMachine $machine) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_map(fn (OrderStatus $s): string => $s->value, OrderStatus::cases()))],
            'courier_id' => ['nullable', 'string', 'max:12'],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Order::query()->with(['courier.user:id,name', 'items'])->latest('id');

        $query->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status));
        $query->when($filters['courier_id'] ?? null, fn (Builder $q, string $courier) => $courier === 'none' ? $q->whereNull('courier_id') : $q->where('courier_id', (int) $courier));
        $query->when($filters['from'] ?? null, fn (Builder $q, string $day) => $q->where('created_at', '>=', LocalDay::between($day, $day)[0]));
        $query->when($filters['to'] ?? null, fn (Builder $q, string $day) => $q->where('created_at', '<=', LocalDay::between($day, $day)[1]));
        $query->when(trim((string) ($filters['q'] ?? '')) !== '', function (Builder $q) use ($filters): void {
            $like = '%'.addcslashes(trim((string) $filters['q']), '%_\\').'%';
            $digits = preg_replace('/\D+/', '', (string) $filters['q']) ?? '';

            $q->where(function (Builder $inner) use ($like, $digits): void {
                $inner->where('customer_name', 'like', $like)->orWhere('phone', 'like', $like);

                if ($digits !== '' && strlen($digits) <= 9) {
                    $inner->orWhere('id', (int) $digits);
                }
            });
        });

        return OrderResource::collection($query->paginate($this->perPage($request)));
    }

    /** 360: buyurtma, tovarlar, keyingi ruxsat etilgan holatlar va holat jurnali. */
    public function show(Request $request, int $order): JsonResponse
    {
        $found = Order::query()->with(['items', 'courier.user:id,name'])->findOrFail($order);

        return $this->respond((new OrderResource($found))->resolve($request) + [
            'allowed_statuses' => array_map(fn (OrderStatus $s): string => $s->value, $this->machine->allowed($found->status)),
            'history' => $found->statusLogs()->latest('id')->limit(50)->get()->map(fn ($log): array => [
                'from' => $log->from_status,
                'to' => $log->to_status,
                'actor_type' => $log->actor_type,
                'note' => $log->note,
                'at' => $log->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function transition(Request $request, int $order): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_map(fn (OrderStatus $s): string => $s->value, OrderStatus::cases()))],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $found = Order::query()->findOrFail($order);
        $updated = $this->machine->transition($found, OrderStatus::from($data['status']), $request->user(), 'staff', $data['note'] ?? null);

        return $this->respond((new OrderResource($updated->load(['items', 'courier.user:id,name'])))->resolve($request));
    }

    public function confirmPayment(Request $request, int $order, CashierService $cashier): JsonResponse
    {
        $updated = $cashier->confirm(Order::query()->findOrFail($order), $request->user());

        return $this->respond((new OrderResource($updated->load(['items', 'courier.user:id,name'])))->resolve($request));
    }

    public function assign(Request $request, int $order, OrderAssignmentService $assignments): JsonResponse
    {
        Gate::authorize('assignCourier', Order::class);

        $data = $request->validate([
            'courier_id' => ['required', 'integer', 'exists:couriers,id'],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        $updated = $assignments->assign(Order::query()->findOrFail($order), Courier::query()->findOrFail((int) $data['courier_id']), $request->user(), $data['reason'] ?? null);

        return $this->respond((new OrderResource($updated->load(['items', 'courier.user:id,name'])))->resolve($request));
    }

    public function unassign(Request $request, int $order, OrderAssignmentService $assignments): JsonResponse
    {
        Gate::authorize('assignCourier', Order::class);

        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);

        $updated = $assignments->unassign(Order::query()->findOrFail($order), $request->user(), $data['reason']);

        return $this->respond((new OrderResource($updated->load(['items', 'courier.user:id,name'])))->resolve($request));
    }
}
