<?php

namespace Database\Seeders\Demo;

use App\Enums\CourierStatus;
use App\Enums\OrderStatus;
use App\Models\Apartment;
use App\Models\Courier;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Couriers\CourierOrderService;
use App\Services\Orders\CashierService;
use App\Services\Orders\OrderStateMachine;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Tarixiy (60 kun) va "jonli" buyurtmalar. Hammasi haqiqiy servislar orqali o'tadi (holat mashinasi, kuryer, kassa),
 * shuning uchun jurnal, zimma, ish haqi va hisobotlar real oqim bilan bir xil bo'ladi. Vaqt Carbon::setTestNow bilan orqaga suriladi.
 */
class DemoOrderSeeder extends Seeder
{
    private const ZONE_WEIGHTS = ['chilonzor' => 45, 'yunusobod' => 35, 'sergeli' => 20];

    private const FEE = 12000;

    private User $admin;

    /** @var array<string, list<ProductVariant>> */
    private array $variants = [];

    /** @var list<User> */
    private array $customers = [];

    public function run(): void
    {
        $people = require __DIR__.'/data/people.php';
        $this->admin = User::query()->where('email', 'admin@'.$people['domain'])->firstOrFail();
        $this->customers = User::query()->where('email', 'like', 'customer%@'.$people['domain'])->orderBy('id')->get()->all();

        $now = CarbonImmutable::now();

        try {
            $this->prepareCouriers();
            $this->history($now, (int) config('demo.history_days'));
            $this->restoreCouriers($people['couriers']);
            Carbon::setTestNow($now);
            $this->live();
        } finally {
            Carbon::setTestNow();
        }
    }

    /** Tarix davomida hamma kuryer ishlaydi; oxirida haqiqiy holat qaytariladi. */
    private function prepareCouriers(): void
    {
        Courier::query()->update(['status' => CourierStatus::Active->value, 'on_shift' => true, 'on_pause' => false]);
    }

    /**
     * @param  list<array<int, mixed>>  $couriers
     */
    private function restoreCouriers(array $couriers): void
    {
        foreach ($couriers as [$key, , , , , , $state]) {
            Courier::query()->whereHas('user', fn ($q) => $q->where('email', 'like', $key.'@%'))->update([
                'status' => $state === 'blocked' ? CourierStatus::Blocked->value : CourierStatus::Active->value,
                'on_shift' => in_array($state, ['on', 'pause'], true),
                'on_pause' => $state === 'pause',
            ]);
        }
    }

    private function history(CarbonImmutable $now, int $days): void
    {
        for ($offset = $days; $offset >= 1; $offset--) {
            $day = $now->subDays($offset)->startOfDay();

            for ($i = mt_rand(1, 6); $i > 0; $i--) {
                $at = $day->setTime(mt_rand(9, 20), mt_rand(0, 59));
                $roll = mt_rand(1, 100);
                $outcome = $roll <= 8 ? 'cancel' : ($roll <= 14 ? 'fail' : ($offset <= 1 ? 'delivered' : 'complete'));

                $this->flow($this->customer(), $this->zone(), $at, $outcome);
            }
        }
    }

    /** Hozirgi holatdagi buyurtmalar: har bir punkt va holat uchun ko'rinadigan namuna. */
    private function live(): void
    {
        $plan = [
            'chilonzor' => ['pending', 'confirmed', 'preparing', 'ready', 'assigned', 'on_the_way', 'arrived'],
            'yunusobod' => ['pending', 'ready', 'assigned', 'delivered', 'cancel'],
            'sergeli' => ['pending', 'ready'],
        ];

        foreach ($plan as $slug => $stages) {
            foreach ($stages as $stage) {
                Carbon::setTestNow(CarbonImmutable::now()->subMinutes(mt_rand(5, 90)));
                $this->flow($this->customer(), Apartment::query()->where('slug', $slug)->firstOrFail(), CarbonImmutable::now(), $stage, live: true);
            }
        }
    }

    /** @param  'complete'|'delivered'|'fail'|'cancel'|string  $outcome */
    private function flow(User $customer, Apartment $apartment, CarbonImmutable $at, string $outcome, bool $live = false): void
    {
        Carbon::setTestNow($at);
        $machine = app(OrderStateMachine::class);
        $order = $this->place($customer, $apartment);

        if ($outcome === 'pending') {
            return;
        }

        if ($outcome === 'cancel') {
            $this->tick();
            $machine->transition($order, OrderStatus::Cancelled, $customer, 'customer');

            return;
        }

        foreach ([OrderStatus::Confirmed, OrderStatus::Preparing, OrderStatus::Ready] as $step) {
            $this->tick();
            $machine->transition($order, $step, $this->admin, 'staff');

            if ($step->value === $outcome) {
                return;
            }
        }

        $courier = $this->courierFor($apartment, $live ? $outcome : null);
        if ($courier === null) {
            return;
        }

        $service = app(CourierOrderService::class);

        $this->tick();
        $service->take($courier, $order->id);

        if ($outcome === 'assigned') {
            return;
        }

        $this->tick();
        $service->advance($courier, $order->id);

        if ($outcome === 'on_the_way') {
            return;
        }

        $this->tick();
        $service->advance($courier, $order->id);

        if ($outcome === 'arrived') {
            return;
        }

        $this->tick();

        if ($outcome === 'fail') {
            $service->fail($courier, $order->id, 'no_answer');

            return;
        }

        $service->collect($courier, $order->id);

        if ($outcome === 'complete') {
            $this->tick();
            app(CashierService::class)->confirm($order->refresh(), $this->admin);
        }
    }

    private function tick(): void
    {
        Carbon::setTestNow(Carbon::now()->addMinutes(mt_rand(4, 25)));
    }

    private function place(User $customer, Apartment $apartment): Order
    {
        $lines = collect($this->variantsOf($apartment))->map(fn (ProductVariant $v): array => [mt_rand(), $v])->sortBy(0)->pluck(1)->take(mt_rand(1, 4));
        $items = $lines->map(fn (ProductVariant $v): array => ['variant' => $v, 'quantity' => mt_rand(1, 3), 'price' => (int) round((float) $v->final_price)]);
        $subtotal = $items->sum(fn (array $i): int => $i['price'] * $i['quantity']);
        $addresses = (require __DIR__.'/data/people.php')['addresses'][$apartment->slug] ?? ['Toshkent'];

        $order = new Order([
            'user_id' => $customer->id,
            'customer_name' => $customer->name,
            'status' => OrderStatus::Pending,
            'subtotal' => (string) $subtotal,
            'tax' => '0',
            'delivery_fee' => (string) self::FEE,
            'total_price' => (string) ($subtotal + self::FEE),
            'delivery_method' => 'express',
            'payment_method' => 'cod',
            'phone' => $customer->phone,
            'address' => $addresses[mt_rand(0, count($addresses) - 1)],
            'cash_due' => (string) ($subtotal + self::FEE),
        ]);
        $order->forceFill(['apartment_id' => $apartment->id])->save();

        foreach ($items as $item) {
            $order->items()->create([
                'product_variant_id' => $item['variant']->id,
                'product_name' => $item['variant']->product->name,
                'variant_name' => $item['variant']->name,
                'price' => (string) $item['price'],
                'quantity' => $item['quantity'],
            ]);
        }

        return $order->refresh();
    }

    /**
     * @return list<ProductVariant>
     */
    private function variantsOf(Apartment $apartment): array
    {
        return $this->variants[$apartment->slug] ??= ProductVariant::query()
            ->with('product:id,name')
            ->where('is_active', true)->where('stock', '>', 0)
            ->whereHas('product', fn ($q) => $q->active()->whereHas('apartments', fn ($a) => $a->whereKey($apartment->id)))
            ->orderBy('id')->get()->all();
    }

    private function customer(): User
    {
        return $this->customers[mt_rand(0, count($this->customers) - 1)];
    }

    private function zone(): Apartment
    {
        $roll = mt_rand(1, 100);
        $slug = $roll <= 45 ? 'chilonzor' : ($roll <= 80 ? 'yunusobod' : 'sergeli');

        return Apartment::query()->where('slug', $slug)->firstOrFail();
    }

    /** Punktning kuryeri; jonli buyurtmalarda har holat uchun doimiy kuryer (3 ta limitdan oshmasin). */
    private function courierFor(Apartment $apartment, ?string $stage): ?Courier
    {
        $couriers = Courier::query()->where('apartment_id', $apartment->id)->orderBy('id')->get();

        if ($couriers->isEmpty()) {
            return null;
        }

        if ($stage !== null) {
            return $couriers->first();
        }

        return $couriers[mt_rand(0, $couriers->count() - 1)];
    }
}
