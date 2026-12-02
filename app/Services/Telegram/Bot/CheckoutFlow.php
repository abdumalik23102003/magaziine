<?php

namespace App\Services\Telegram\Bot;

use App\Models\Order;
use App\Services\CartService;
use App\Services\OrderService;
use App\Support\DeliveryAddress;
use App\Support\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Botda buyurtma berish: ism → telefon → shahar → ko'cha → joylashuv → yetkazish → to'lov → izoh → tasdiq.
 * Buyurtma saytdagi bilan bitta OrderService orqali yaratiladi.
 */
class CheckoutFlow
{
    public function __construct(
        private CartService $cart,
        private OrderService $orders,
        private OrderScreen $orderScreen,
        private CartScreen $cartScreen,
    ) {}

    /** "co:..." tugmalari. */
    public function button(BotContext $c, string $action, string $value): void
    {
        if ($action === 'start') {
            $this->start($c);

            return;
        }

        $state = $c->state();
        if (($state['flow'] ?? null) !== 'checkout') {
            $c->toast($c->t('outdated'), true);

            return;
        }

        $step = $state['step'] ?? '';

        match (true) {
            $action === 'saved' && $step === 'choose' => $this->useSaved($c),
            $action === 'new' && $step === 'choose' => $this->ask($c, 'name', []),
            $action === 'name' && $step === 'name' => $this->input($c, $state, (string) $c->user->name),
            $action === 'method' && $step === 'delivery' => $this->method($c, $state, $value),
            $action === 'pay' && $step === 'payment' => $this->payment($c, $state, $value),
            $action === 'skip' && $step === 'note' => $this->confirm($c, $state['data'] ?? []),
            $action === 'place' && $step === 'confirm' => $this->place($c, $state['data'] ?? []),
            $action === 'cancel' => $this->cancel($c),
            default => $c->toast($c->t('outdated'), true),
        };
    }

    public function start(BotContext $c): void
    {
        if ($this->cart->summary()['items'] === []) {
            $this->cartScreen->cart($c);

            return;
        }

        $last = $this->lastOrder($c);

        if (! $last) {
            $this->ask($c, 'name', []);

            return;
        }

        $c->setState(['flow' => 'checkout', 'step' => 'choose', 'data' => []]);
        $c->send($c->t('checkout.saved', [
            'name' => e((string) $last->customer_name),
            'phone' => e((string) $last->phone),
            'address' => e((string) $last->address),
        ]), ['inline_keyboard' => [
            [$c->button($c->t('checkout.use_saved'), 'co:saved')],
            [$c->button($c->t('checkout.new'), 'co:new'), $c->button($c->t('cancel'), 'co:cancel')],
        ]]);
    }

    /** @param  array<string, mixed>  $state */
    public function input(BotContext $c, array $state, string $text): void
    {
        $data = $state['data'] ?? [];
        $text = Str::squish($text);

        switch ($state['step'] ?? '') {
            case 'name':
                if (mb_strlen($text) < 2 || mb_strlen($text) > 120) {
                    $c->send($c->t('checkout.bad_name'));

                    return;
                }
                $this->ask($c, 'phone', ['name' => $text] + $data);
                break;

            case 'phone':
                if (! $this->validPhone($text)) {
                    $c->send($c->t('checkout.bad_phone'));

                    return;
                }
                $this->ask($c, 'city', ['phone' => $text] + $data);
                break;

            case 'city':
                if (mb_strlen($text) < 2 || mb_strlen($text) > 50) {
                    $c->send($c->t('checkout.bad_city'));

                    return;
                }
                $this->ask($c, 'address', ['city' => $text] + $data);
                break;

            case 'address':
                if (mb_strlen($text) < 3 || mb_strlen($text) > 150) {
                    $c->send($c->t('checkout.bad_address'));

                    return;
                }
                $this->ask($c, 'location', ['address' => $text] + $data);
                break;

            case 'location':
                if (! config('geocoding.require_pin') && $this->isSkip($text)) {
                    $this->askDelivery($c, $data);

                    return;
                }
                $c->send($c->t('checkout.send_location'));
                break;

            case 'note':
                if (mb_strlen($text) > 1000) {
                    $c->send($c->t('checkout.long_note'));

                    return;
                }
                $this->confirm($c, ['note' => $text] + $data);
                break;

            default:
                $c->send($c->t('checkout.use_buttons'));
        }
    }

    /** @param  array<string, mixed>  $state */
    public function location(BotContext $c, array $state, float $lat, float $lng): void
    {
        if (($state['step'] ?? '') !== 'location' || abs($lat) > 90 || abs($lng) > 180) {
            $c->send($c->t('checkout.use_buttons'));

            return;
        }

        $this->askDelivery($c, ['delivery_lat' => round($lat, 7), 'delivery_lng' => round($lng, 7)] + ($state['data'] ?? []));
    }

    /** @param  array<string, mixed>  $data */
    private function ask(BotContext $c, string $step, array $data): void
    {
        $c->setState(['flow' => 'checkout', 'step' => $step, 'data' => $data]);

        if ($step === 'name') {
            $c->send($c->t('checkout.ask_name'), ['inline_keyboard' => [
                [$c->button('👤 '.Str::limit((string) $c->user->name, 40), 'co:name')],
                [$c->button($c->t('cancel'), 'co:cancel')],
            ]]);

            return;
        }

        $rows = [];
        if ($step === 'phone') {
            $rows[] = [['text' => $c->t('share_phone'), 'request_contact' => true]];
            if (filled($c->user->phone)) {
                $rows[] = [['text' => (string) $c->user->phone]];
            }
        }
        if ($step === 'location') {
            $rows[] = [['text' => $c->t('checkout.share_location'), 'request_location' => true]];
            if (! config('geocoding.require_pin')) {
                $rows[] = [['text' => $c->t('skip')]];
            }
        }

        $c->send($c->t('checkout.ask_'.$step), $c->replyKeyboard($rows));
    }

    private function useSaved(BotContext $c): void
    {
        $last = $this->lastOrder($c);
        if (! $last) {
            $this->ask($c, 'name', []);

            return;
        }

        $data = [
            'name' => $last->customer_name ?: $c->user->name,
            'phone' => $last->phone,
            'city' => $last->delivery_city,
            'address' => $last->delivery_street,
            'saved' => array_filter($last->only(Order::DELIVERY_FIELDS), fn ($value) => $value !== null),
        ];

        if (config('geocoding.require_pin') && ! $last->hasLocation()) {
            $this->ask($c, 'location', $data);

            return;
        }

        $this->askDelivery($c, $data);
    }

    /** @param  array<string, mixed>  $data */
    private function askDelivery(BotContext $c, array $data): void
    {
        $c->setState(['flow' => 'checkout', 'step' => 'delivery', 'data' => $data]);
        // Vaqtinchalik klaviatura o'rniga asosiy menyu qaytadi.
        $c->send($c->t('checkout.noted'), $c->mainKeyboard());

        $rows = [];
        foreach (array_keys((array) config('shop.delivery_methods')) as $key) {
            $fee = $this->fee($key);
            $rows[] = [$c->button(Labels::delivery($key).' — '.($fee === 0 ? $c->t('free') : \App\Support\Money::display(Money::format($fee))), 'co:method:'.$key)];
        }

        $c->send($c->t('checkout.ask_delivery'), ['inline_keyboard' => $rows]);
    }

    /** @param  array<string, mixed>  $state */
    private function method(BotContext $c, array $state, string $key): void
    {
        if (! array_key_exists($key, (array) config('shop.delivery_methods'))) {
            return;
        }

        $c->setState(['flow' => 'checkout', 'step' => 'payment', 'data' => ['delivery_method' => $key] + ($state['data'] ?? [])]);

        $rows = array_map(
            fn (string $payment) => [$c->button(Labels::payment($payment), 'co:pay:'.$payment)],
            array_keys((array) config('shop.payment_methods')),
        );

        $c->show($c->t('checkout.ask_payment'), $rows);
    }

    /** @param  array<string, mixed>  $state */
    private function payment(BotContext $c, array $state, string $key): void
    {
        if (! array_key_exists($key, (array) config('shop.payment_methods'))) {
            return;
        }

        $c->setState(['flow' => 'checkout', 'step' => 'note', 'data' => ['payment_method' => $key] + ($state['data'] ?? [])]);
        $c->show($c->t('checkout.ask_note'), [[$c->button($c->t('skip'), 'co:skip')]]);
    }

    /** @param  array<string, mixed>  $data */
    private function confirm(BotContext $c, array $data): void
    {
        $cart = $this->cart->summary();
        if ($cart['items'] === []) {
            $c->clearState();
            $this->cartScreen->cart($c);

            return;
        }

        $c->setState(['flow' => 'checkout', 'step' => 'confirm', 'data' => $data]);

        $fee = $this->fee($data['delivery_method']);
        $tax = (int) round($cart['subtotal_cents'] * (float) config('shop.tax_rate'));
        $items = collect($cart['items'])
            ->map(fn (array $item) => '• '.e($item['name']).' ('.e($item['variant']).') × '.$item['qty'].' = '.\App\Support\Money::display($item['line_total']))
            ->implode("\n");

        $c->send($c->t('checkout.confirm', [
            'items' => $items,
            'name' => e($data['name']),
            'phone' => e($data['phone']),
            'address' => e(DeliveryAddress::format($this->addressParts($data))),
            'delivery' => e(Labels::delivery($data['delivery_method'])),
            'payment' => e(Labels::payment($data['payment_method'])),
            'fee' => \App\Support\Money::display(Money::format($fee)),
            'total' => \App\Support\Money::display(Money::format($cart['subtotal_cents'] + $tax + $fee)),
        ]), ['inline_keyboard' => [[
            $c->button($c->t('checkout.place'), 'co:place'),
            $c->button($c->t('cancel'), 'co:cancel'),
        ]]]);
    }

    /** @param  array<string, mixed>  $data */
    private function place(BotContext $c, array $data): void
    {
        // Tugma ikki marta tez bosilsa bitta buyurtma yaratiladi.
        $lock = Cache::lock('tg-checkout:'.$c->user->id, 15);
        if (! $lock->get()) {
            return;
        }

        try {
            if (($c->state()['step'] ?? '') !== 'confirm') {
                return;
            }

            $delivery = array_merge($data['saved'] ?? [], array_filter([
                'delivery_lat' => $data['delivery_lat'] ?? null,
                'delivery_lng' => $data['delivery_lng'] ?? null,
            ], fn ($value) => $value !== null), [
                'delivery_city' => $data['city'],
                'delivery_street' => $data['address'],
            ]);

            $order = $this->orders->place($c->user, [
                'name' => $data['name'],
                'phone' => $data['phone'],
                'address' => DeliveryAddress::format($this->addressParts($data)),
                'delivery_method' => $data['delivery_method'],
                'payment_method' => $data['payment_method'],
                'note' => $data['note'] ?? null,
                'delivery' => $delivery,
            ]);

            $c->clearState();

            if (blank($c->user->phone)) {
                $c->user->update(['phone' => $data['phone']]);
            }

            $c->show($c->t('checkout.done', ['number' => $order->number]), [[$c->button($c->t('orders.open'), 'o:'.$order->id)]]);

            // Xabarnoma o'chiq bo'lsa buyurtma tafsiloti shu yerda ko'rsatiladi.
            if (! $c->user->telegram_notifications) {
                $c->send($c->t('checkout.thanks'), $c->mainKeyboard());
            }
        } finally {
            $lock->release();
        }
    }

    private function cancel(BotContext $c): void
    {
        $c->clearState();
        $c->send($c->t('cancelled'), $c->mainKeyboard());
    }

    private function lastOrder(BotContext $c): ?Order
    {
        return $c->user->orders()
            ->whereNotNull('delivery_city')
            ->whereNotNull('delivery_street')
            ->whereNotNull('phone')
            ->latest('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function addressParts(array $data): array
    {
        $saved = $data['saved'] ?? [];

        return [
            'city' => $data['city'],
            'address' => $data['address'],
            'house_number' => $saved['delivery_house_number'] ?? null,
            'apartment' => $saved['delivery_apartment'] ?? null,
            'entrance' => $saved['delivery_entrance'] ?? null,
            'floor' => $saved['delivery_floor'] ?? null,
            'district' => $saved['delivery_district'] ?? null,
        ];
    }

    private function fee(string $method): int
    {
        $subtotal = $this->cart->summary()['subtotal_cents'];

        return $subtotal >= Money::cents(config('shop.free_delivery_from'))
            ? 0
            : Money::cents(config("shop.delivery_methods.{$method}.fee"));
    }

    private function validPhone(string $phone): bool
    {
        return mb_strlen($phone) >= 7 && mb_strlen($phone) <= 32 && preg_match('/^[0-9+()\-\s]+$/', $phone) === 1;
    }

    private function isSkip(string $text): bool
    {
        foreach ((array) config('telegram.locales') as $locale) {
            if ($text === __('bot.skip', [], $locale)) {
                return true;
            }
        }

        return false;
    }
}
