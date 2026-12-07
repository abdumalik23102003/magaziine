<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\Api\OrderResource;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Orders\CartService;
use App\Services\Orders\OrderItemChanges;
use App\Services\Orders\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Mijozning o'z buyurtmalari: ro'yxat, ko'rish, bekor qilish, tahrirlash (kuryer olguncha). */
class CustomerOrderController extends ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $orders = Order::query()->where('user_id', $request->user()->id)
            ->with('courier.user:id,name')->latest('id')->paginate($this->perPage($request));

        return OrderResource::collection($orders);
    }

    public function show(Request $request, int $order): JsonResponse
    {
        return $this->respond($this->resource($request, $this->own($request, $order)));
    }

    public function cancel(Request $request, int $order): JsonResponse
    {
        $found = $this->own($request, $order);

        if (! $found->isCancellableByCustomer()) {
            throw new HttpException(409, __('This order can no longer be cancelled.'));
        }

        $found->cancel();

        return $this->respond($this->resource($request, $found->refresh()));
    }

    public function update(Request $request, int $order, OrderService $orders): JsonResponse
    {
        $found = $this->own($request, $order);
        $data = $request->validate([
            'phone' => ['sometimes', 'string', 'min:7', 'max:32', 'regex:/^[0-9+()\-\s]+$/'],
            'city' => ['sometimes', 'string', 'max:50'],
            'address' => ['sometimes', 'string', 'max:150'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        return $this->respond($this->resource($request, $orders->updateDelivery($found, $data)));
    }

    public function addItem(Request $request, int $order, OrderItemChanges $changes): JsonResponse
    {
        $found = $this->own($request, $order);
        $data = $request->validate([
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.CartService::MAX_QTY],
        ]);

        return $this->respond($this->resource($request, $changes->add($found, (int) $data['variant_id'], (int) $data['quantity'], $request->user())));
    }

    public function updateItem(Request $request, int $order, int $item, OrderItemChanges $changes): JsonResponse
    {
        $found = $this->own($request, $order);
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:'.CartService::MAX_QTY]]);

        return $this->respond($this->resource($request, $changes->setQuantity($found, $this->item($found, $item), (int) $data['quantity'], $request->user())));
    }

    public function removeItem(Request $request, int $order, int $item, OrderItemChanges $changes): JsonResponse
    {
        $found = $this->own($request, $order);

        return $this->respond($this->resource($request, $changes->remove($found, $this->item($found, $item), $request->user())));
    }

    public function reorder(Request $request, int $order, OrderService $orders): JsonResponse
    {
        return $this->respond(['added' => $orders->reorder($this->own($request, $order))]);
    }

    private function own(Request $request, int $id): Order
    {
        return Order::query()->where('user_id', $request->user()->id)->findOrFail($id);
    }

    private function item(Order $order, int $itemId): OrderItem
    {
        return $order->items()->findOrFail($itemId);
    }

    /**
     * @return array<string, mixed>
     */
    private function resource(Request $request, Order $order): array
    {
        return (new OrderResource($order->load(['items', 'courier.user:id,name'])))->resolve($request);
    }
}
