<?php

namespace App\Http\Controllers\Courier;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Services\Couriers\CourierLocationService;
use App\Services\Couriers\CourierOrderService;
use App\Services\Telegram\CourierLocationSender;
use App\Support\AfterResponse;
use App\Support\CourierText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function __construct(private CourierOrderService $orders) {}

    public function open(Request $request): View
    {
        return view('courier.open', [
            'orders' => $this->orders->openOrders($request->attributes->get('courier')),
        ]);
    }

    public function mine(Request $request): View
    {
        return view('courier.mine', [
            'orders' => $this->orders->mineOrders($request->attributes->get('courier')),
        ]);
    }

    public function done(Request $request): View
    {
        return view('courier.done', [
            'orders' => $this->orders->doneOrders($request->attributes->get('courier')),
        ]);
    }

    public function show(Request $request, int $order): View
    {
        return view('courier.order', [
            'order' => $this->orders->findForCourier($request->attributes->get('courier'), $order),
        ]);
    }

    public function take(Request $request, int $order): RedirectResponse
    {
        $taken = $this->orders->take($request->attributes->get('courier'), $order);

        return redirect()->route('courier.mine')
            ->with('status', __('courier.order.taken', ['number' => CourierText::orderNumber($taken)]));
    }

    /** Mijoz lokatsiyasini kuryerning Telegram botiga yuboradi. */
    public function sendLocation(Request $request, int $order): RedirectResponse
    {
        $courier = $request->attributes->get('courier');
        $found = $this->orders->findForCourier($courier, $order);

        $ok = app(CourierLocationSender::class)->send($found, $courier);

        return back()->with('status', $ok ? __('ux_courier.location_sent') : __('ux_courier.location_failed'));
    }

    /** Qadam tugmasi telefon nuqtasini ham olib keladi: mijoz "yo'lda" xabarida kuryerni darhol xaritada ko'radi. */
    public function advance(Request $request, int $order, CourierLocationService $locations): RedirectResponse
    {
        $data = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
        ]);
        $courier = $request->attributes->get('courier');

        if (isset($data['lat'], $data['lng'])) {
            $locations->record($courier, $data['lat'], $data['lng']);
        }

        $updated = $this->orders->advance($courier, $order);

        if ($updated->status === OrderStatus::OnTheWay) {
            AfterResponse::run(fn () => $locations->askForLiveLocation($courier), 'Courier live-location ask');
        }

        return back()->with('status', __('courier.step.done', [
            'status' => $updated->status->label(),
        ]));
    }

    public function collect(Request $request, int $order): RedirectResponse
    {
        $data = $request->validate([
            'collected_amount' => ['nullable', 'numeric', 'min:0'],
            'delivery_code' => ['nullable', 'string', 'max:16'],
        ]);

        $updated = $this->orders->collect(
            $request->attributes->get('courier'),
            $order,
            $data['collected_amount'] ?? null,
            $data['delivery_code'] ?? null,
        );

        return redirect()->route('courier.done')->with('status', __('courier.collect.done', [
            'number' => CourierText::orderNumber($updated),
            'amount' => CourierText::money($updated->collected_amount),
        ]));
    }

    public function fail(Request $request, int $order): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $this->orders->fail(
            $request->attributes->get('courier'),
            $order,
            $data['reason'],
            $data['note'] ?? null,
        );

        return redirect()->route('courier.done')->with('status', __('courier.failed.done', [
            'number' => CourierText::orderNumber($updated),
        ]));
    }

    public function markUnavailable(Request $request, int $order, int $item): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string']]);
        $this->orders->markUnavailable($request->attributes->get('courier'), $order, $item, $data['reason']);

        return back()->with('status', __('courier.unavailable.marked'));
    }

    public function clearUnavailable(Request $request, int $order, int $item): RedirectResponse
    {
        $this->orders->clearUnavailable($request->attributes->get('courier'), $order, $item);

        return back()->with('status', __('courier.unavailable.cleared'));
    }
}
