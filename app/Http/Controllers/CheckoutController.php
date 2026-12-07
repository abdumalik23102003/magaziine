<?php

namespace App\Http\Controllers;

use App\Services\Orders\CartService;
use App\Services\Orders\CheckoutPlacement;
use App\Services\Orders\OrderService;
use App\Support\CheckoutRules;
use App\Support\Money;
use App\Support\ShopMethods;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CheckoutController extends Controller
{
    public function __construct(private CartService $cart, private OrderService $orders) {}

    public function show(Request $request): View|RedirectResponse
    {
        $cart = $this->cart->summary();

        if ($cart['items'] === []) {
            return redirect()->route('catalog.index')->with('status', __('flash.cart.empty'));
        }

        $freeFrom = Money::cents(config('shop.free_delivery_from'));
        $methods = [];

        foreach (ShopMethods::delivery() as $key => $method) {
            $fee = $cart['subtotal_cents'] >= $freeFrom ? 0 : Money::cents($method['fee']);
            $methods[$key] = $method + ['fee_value' => Money::format($fee)];
        }

        return view('pages.checkout', [
            'map' => config('geocoding.map'),
            'pin' => $this->pin($request),
            'cart' => $cart,
            'methods' => $methods,
            'payments' => ShopMethods::payment(),
            'user' => $request->user(),
        ]);
    }

    /** Forma maydonlarida bo'shliqlar tozalanadi (uzunlik tekshiruvi tozalangan qiymatga qo'llanadi). */
    private const TEXT_FIELDS = ['name', 'city', 'address', 'apartment', 'country', 'region', 'district', 'house_number', 'postcode', 'entrance', 'floor'];

    public function store(Request $request): RedirectResponse
    {
        $request->merge(collect(self::TEXT_FIELDS)
            ->filter(fn (string $key): bool => is_string($request->input($key)))
            ->mapWithKeys(fn (string $key): array => [$key => Str::squish($request->input($key))])
            ->all());

        $data = $request->validate(CheckoutRules::rules($request), CheckoutRules::messages());

        $order = app(CheckoutPlacement::class)->place($request->user(), $data);

        return redirect()
            ->route('orders.show', $order)
            ->with('status', __('flash.order.placed', ['number' => $order->number]));
    }

    /**
     * Xarita boshlang'ich pini: avval xato bilan qaytgan forma (old), keyin foydalanuvchining oxirgi buyurtma joyi.
     *
     * @return array{lat: mixed, lng: mixed, source: ?string}
     */
    private function pin(Request $request): array
    {
        if (is_numeric(old('delivery_lat')) && is_numeric(old('delivery_lng'))) {
            return ['lat' => old('delivery_lat'), 'lng' => old('delivery_lng'), 'source' => 'old'];
        }

        $last = $request->user()?->orders()->whereNotNull('delivery_lat')->whereNotNull('delivery_lng')->latest('id')->first(['delivery_lat', 'delivery_lng']);

        return $last
            ? ['lat' => $last->delivery_lat, 'lng' => $last->delivery_lng, 'source' => 'saved']
            : ['lat' => null, 'lng' => null, 'source' => null];
    }
}
