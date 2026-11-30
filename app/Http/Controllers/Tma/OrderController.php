<?php

namespace App\Http\Controllers\Tma;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        return view('tma.orders', [
            'orders' => $request->user()
                ->orders()
                ->withCount('items')
                ->latest('id')
                ->paginate(10),
        ]);
    }

    public function show(Request $request, Order $order): View
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        return view('tma.order', [
            'order' => $order->load('items'),
        ]);
    }

    public function update(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        if (! $order->isCancellableByCustomer()) {
            return back()->with('status', 'This order can no longer be edited.');
        }

        $data = $request->validate([
            'phone' => ['required', 'string', 'min:7', 'max:32'],
            'city' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $order->forceFill([
            'phone' => $data['phone'],
            'delivery_city' => $data['city'] ?? null,
            'delivery_street' => $data['address'] ?? null,
            'note' => $data['note'] ?? null,
        ])->save();

        return redirect()
            ->route('tma.orders.show', $order)
            ->with('status', 'Delivery details updated.');
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        if (! $order->isCancellableByCustomer()) {
            return back()->with('status', 'This order can no longer be cancelled.');
        }

        $order->cancel();

        return back()->with('status', "Order {$order->number} cancelled.");
    }

    public function reorder(
        Request $request,
        Order $order,
        OrderService $orders
    ): RedirectResponse {
        abort_unless($order->user_id === $request->user()->id, 404);

        $added = $orders->reorder($order);

        return redirect()->route('tma.cart')->with(
            'status',
            $added > 0
                ? "{$added} item(s) added to your cart."
                : 'None of these items are available right now.'
        );
    }
}
