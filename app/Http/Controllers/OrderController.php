<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Orders\CartService;
use App\Services\Orders\OrderItemChanges;
use App\Services\Orders\OrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function show(Request $request, Order $order): View
    {
        $this->authorizeOwner($request, $order);

        return view('pages.order', [
            'order' => $order->load('items'),
            'addable' => app(OrderItemChanges::class)->addable($order),
        ]);
    }

    public function update(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        $this->authorizeOwner($request, $order);

        $orders->updateDelivery($order, $request->only(['phone', 'city', 'address', 'note']));

        return back()->with('status', __('flash.order.updated', ['number' => $order->number]));
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOwner($request, $order);

        if (! $order->isCancellableByCustomer()) {
            return back()->with('status', __('flash.order.not_cancellable'));
        }

        $order->cancel();

        return back()->with('status', __('flash.order.cancelled', ['number' => $order->number]));
    }

    public function reorder(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        $this->authorizeOwner($request, $order);

        $added = $orders->reorder($order);

        $message = $added > 0 ? trans_choice('flash.order.reordered', $added) : __('flash.order.reorder_none');

        return redirect()->route('cart.show')->with('status', $message);
    }

    public function addItem(Request $request, Order $order, OrderItemChanges $changes): RedirectResponse
    {
        $this->authorizeOwner($request, $order);

        $data = $request->validate([
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.CartService::MAX_QTY],
        ]);

        $changes->add($order, (int) $data['variant_id'], (int) $data['quantity'], $request->user());

        return back()->with('status', __('flash.order.updated', ['number' => $order->number]));
    }

    public function updateItem(Request $request, Order $order, OrderItem $item, OrderItemChanges $changes): RedirectResponse
    {
        $this->authorizeOwner($request, $order);

        $data = $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:'.CartService::MAX_QTY]]);

        $changes->setQuantity($order, $item, (int) $data['quantity'], $request->user());

        return back()->with('status', __('flash.order.updated', ['number' => $order->number]));
    }

    public function removeItem(Request $request, Order $order, OrderItem $item, OrderItemChanges $changes): RedirectResponse
    {
        $this->authorizeOwner($request, $order);

        $changes->remove($order, $item, $request->user());

        return back()->with('status', __('flash.order.updated', ['number' => $order->number]));
    }

    private function authorizeOwner(Request $request, Order $order): void
    {
        abort_unless($order->user_id === $request->user()->id, 404);
    }
}
