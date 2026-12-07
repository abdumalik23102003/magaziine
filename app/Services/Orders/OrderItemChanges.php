<?php

namespace App\Services\Orders;

use App\Enums\ApprovalStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class OrderItemChanges
{
    private const REASON = 'Customer edit';

    public function __construct(private OrderEditor $editor) {}

    public function add(Order $order, int $variantId, int $quantity, User $actor): Order
    {
        $this->guard($order);

        return $this->editor->addItem(
            $order,
            $variantId,
            $quantity,
            $actor,
            OrderEditor::CUSTOMER,
            self::REASON,
        );
    }

    public function setQuantity(Order $order, OrderItem $item, int $quantity, User $actor): Order
    {
        $this->guard($order, $item);

        return $this->editor->setQuantity(
            $order,
            $item->id,
            $quantity,
            $actor,
            OrderEditor::CUSTOMER,
            self::REASON,
        );
    }

    public function remove(Order $order, OrderItem $item, User $actor): Order
    {
        $this->guard($order, $item);

        return $this->editor->removeItem(
            $order,
            $item->id,
            $actor,
            OrderEditor::CUSTOMER,
            self::REASON,
        );
    }

    /**
     * @return Collection<int, ProductVariant>
     */
    public function addable(Order $order, int $limit = 60): Collection
    {
        if (! $order->isCancellableByCustomer()) {
            return collect();
        }

        return ProductVariant::query()
            ->with('product:id,name')
            ->where('is_active', true)
            ->where('stock', '>', 0)
            ->whereNotIn('id', $order->items()->pluck('product_variant_id')->filter()->all())
            ->whereHas('product', fn ($query) => $query->where(
                'approval_status',
                ApprovalStatus::Approved->value
            ))
            ->orderBy('product_id')
            ->limit($limit)
            ->get();
    }

    private function guard(Order $order, ?OrderItem $item = null): void
    {
        if (! $order->isCancellableByCustomer()) {
            throw ValidationException::withMessages([
                'order' => __('This order can no longer be changed.'),
            ]);
        }

        if ($item !== null && $item->order_id !== $order->id) {
            throw ValidationException::withMessages([
                'item' => __('This item is not in the order.'),
            ]);
        }
    }
}
