<?php

namespace App\Http\Controllers\Tma;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Orders\OrderItemChanges;
use App\Services\Orders\OrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        return view('tma.orders', [
            'orders' => $request->user()->orders()->withCount('items')->latest('id')->paginate(10),
        ]);
    }

    public function show(Request $request, Order $order): View
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        return view('tma.order', [
            'order' => $order->load('items'),
            'addable' => app(OrderItemChanges::class)->addable($order),
        ]);
    }

    public function reorder(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        $added = $orders->reorder($order);

        return redirect()->route('tma.cart')->with('status', $added > 0
            ? "{$added} item(s) added to your cart."
            : __('None of these items are available right now.'));
    }
}
