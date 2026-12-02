#!/usr/bin/env bash
# FAZA 2 / B: jonli hodisalar + kanal avtorizatsiyasi. Loyiha ildizida ishga tushiring. Qayta ishga tushirsa ham xavfsiz.
set -euo pipefail
test -f artisan || { echo "artisan topilmadi: loyiha ildizida ishga tushiring"; exit 1; }

mkdir -p app/Events/Live app/Support app/Observers tests/Feature

cat > app/Support/OrderLivePayload.php <<'PHP'
<?php

namespace App\Support;

use App\Enums\OrderStatus;
use App\Models\Order;

/** Brauzerga ketadigan buyurtma ma'lumoti: faqat kerakli minimum (telefon, manzil va summa yo'q). */
final class OrderLivePayload
{
    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public static function of(Order $order, array $extra = []): array
    {
        $status = $order->status instanceof OrderStatus ? $order->status : OrderStatus::tryFrom((string) $order->status);

        return [
            'id' => (int) $order->getKey(),
            'number' => $order->number,
            'status' => $status?->value,
            'status_label' => $status?->label(),
            'step' => $status?->step(),
            'has_courier' => $order->courier_id !== null,
            'eta_at' => $order->eta_at?->toIso8601String(),
            'at' => now()->toIso8601String(),
        ] + $extra;
    }
}
PHP

cat > app/Events/Live/OrderLiveEvent.php <<'PHP'
<?php

namespace App\Events\Live;

use App\Models\Order;
use App\Support\Live as LiveConfig;
use App\Support\OrderLivePayload;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Jonli buyurtma hodisalarining asosi. Modelni emas, faqat oddiy qiymatlarni saqlaydi (navbatda eskirmaydi),
 * tranzaksiya commit bo'lgandan keyin yuboriladi.
 */
abstract class OrderLiveEvent implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    /** @param array<string, mixed> $payload */
    public function __construct(
        public int $orderId,
        public ?int $customerId,
        public ?int $courierId,
        public array $payload,
        public ?int $previousCourierId = null,
        public bool $toPool = false,
    ) {}

    /** @param array<string, mixed> $extra */
    public static function snapshot(Order $order, array $extra = [], ?int $previousCourierId = null, bool $toPool = false): static
    {
        return new static(
            (int) $order->getKey(),
            $order->user_id === null ? null : (int) $order->user_id,
            $order->courier_id === null ? null : (int) $order->courier_id,
            OrderLivePayload::of($order, $extra),
            $previousCourierId,
            $toPool,
        );
    }

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel('orders.staff')];

        if ($this->customerId !== null) {
            $channels[] = new PrivateChannel('customer.'.$this->customerId);
        }

        foreach (array_unique(array_filter([$this->courierId, $this->previousCourierId])) as $id) {
            $channels[] = new PrivateChannel('courier.'.$id);
        }

        if ($this->toPool) {
            $channels[] = new PrivateChannel('couriers.open');
        }

        return $channels;
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return $this->payload;
    }

    public function broadcastWhen(): bool
    {
        return LiveConfig::enabled();
    }
}
PHP

cat > app/Events/Live/OrderPlaced.php <<'PHP'
<?php

namespace App\Events\Live;

use Illuminate\Broadcasting\PrivateChannel;

/** Yangi buyurtma tushdi (faqat xodimlarga). */
class OrderPlaced extends OrderLiveEvent
{
    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('orders.staff')];
    }

    public function broadcastAs(): string
    {
        return 'order.placed';
    }
}
PHP

cat > app/Events/Live/OrderStatusChanged.php <<'PHP'
<?php

namespace App\Events\Live;

/** Buyurtma holati o'zgardi (payload.from: oldingi holat). */
class OrderStatusChanged extends OrderLiveEvent
{
    public function broadcastAs(): string
    {
        return 'order.status';
    }
}
PHP

cat > app/Events/Live/OrderCourierChanged.php <<'PHP'
<?php

namespace App\Events\Live;

/** Kuryer biriktirildi, almashtirildi yoki olib tashlandi (eski kuryerga ham boradi). */
class OrderCourierChanged extends OrderLiveEvent
{
    public function broadcastAs(): string
    {
        return 'order.courier';
    }
}
PHP

cat > app/Events/Live/OrderContentEdited.php <<'PHP'
<?php

namespace App\Events\Live;

/** Buyurtma tarkibi yoki ma'lumoti tahrirlandi (payload.by: customer|staff, payload.ops: o'zgarish turlari). */
class OrderContentEdited extends OrderLiveEvent
{
    public function broadcastAs(): string
    {
        return 'order.edited';
    }
}
PHP

cat > app/Observers/OrderLiveObserver.php <<'PHP'
<?php

namespace App\Observers;

use App\Enums\OrderStatus;
use App\Events\Live\OrderCourierChanged;
use App\Events\Live\OrderPlaced;
use App\Events\Live\OrderStatusChanged;
use App\Models\Order;
use App\Support\Live;
use BackedEnum;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Buyurtma qayerdan o'zgarsa ham jonli hodisa yuboradi. Xato buyurtma jarayonini to'xtatmaydi; jonli rejim o'chiq bo'lsa hech narsa qilmaydi. */
class OrderLiveObserver
{
    public function created(Order $order): void
    {
        $this->emit(fn () => OrderPlaced::snapshot($order));
    }

    public function updated(Order $order): void
    {
        if ($order->wasChanged('status')) {
            $from = $this->value($order->getOriginal('status'));
            $to = $this->value($order->status);
            $ready = OrderStatus::Ready->value;
            $pool = $order->courier_id === null && ($from === $ready || $to === $ready);

            $this->emit(fn () => OrderStatusChanged::snapshot($order, ['from' => $from], null, $pool));
        }

        if ($order->wasChanged('courier_id')) {
            $previous = $order->getOriginal('courier_id');
            $previous = $previous === null ? null : (int) $previous;
            $pool = $previous === null || $order->courier_id === null;

            $this->emit(fn () => OrderCourierChanged::snapshot($order, [], $previous, $pool));
        }
    }

    private function emit(callable $make): void
    {
        if (! Live::enabled()) {
            return;
        }

        try {
            event($make());
        } catch (Throwable $e) {
            Log::warning('Live order event skipped: '.$e::class);
        }
    }

    private function value(mixed $status): ?string
    {
        return $status instanceof BackedEnum ? (string) $status->value : ($status === null ? null : (string) $status);
    }
}
PHP

cat > app/Observers/OrderEditLiveObserver.php <<'PHP'
<?php

namespace App\Observers;

use App\Events\Live\OrderContentEdited;
use App\Models\Order;
use App\Support\Live;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Tahrir jurnaliga yozuv tushganda jonli "buyurtma o'zgardi" hodisasi. */
class OrderEditLiveObserver
{
    public function created(Model $log): void
    {
        if (! Live::enabled()) {
            return;
        }

        try {
            $order = Order::query()->find($log->getAttribute('order_id'));

            if ($order === null) {
                return;
            }

            $ops = collect((array) data_get($log->getAttribute('changes'), 'ops', []))
                ->pluck('type')->filter()->map(fn ($type) => (string) $type)->values()->all();

            event(OrderContentEdited::snapshot($order, [
                'by' => (string) $log->getAttribute('actor_type'),
                'ops' => $ops,
            ]));
        } catch (Throwable $e) {
            Log::warning('Live order edit event skipped: '.$e::class);
        }
    }
}
PHP

cat > routes/channels.php <<'PHP'
<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
 * Jonli kanallar (Reverb). Avtorizatsiya: POST /broadcasting/auth (web sessiya).
 * Brauzerda: MagLive.private('orders.staff', { 'order.status': fn }).
 */

// Xodimlar (admin, moderator, operator): barcha buyurtma hodisalari.
Broadcast::channel('orders.staff', fn (User $user): bool => (bool) $user->is_active && $user->isStaff());

// Faol kuryerlar: ochiq (kuryersiz, tayyor) buyurtmalar ro'yxati.
Broadcast::channel('couriers.open', fn (User $user): bool => (bool) $user->is_active && $user->isCourier());

// Faqat o'sha kuryerning o'zi (courier.{couriers.id}).
Broadcast::channel('courier.{id}', function (User $user, string $id): bool {
    $courier = $user->courier;

    return (bool) $user->is_active && $courier !== null && $courier->isActive() && (int) $courier->id === (int) $id;
});

// Faqat mijozning o'zi (customer.{users.id}).
Broadcast::channel('customer.{id}', fn (User $user, string $id): bool => (bool) $user->is_active && (int) $user->id === (int) $id);
PHP

cat > tests/Feature/LiveEventsTest.php <<'PHP'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Events\Live\OrderContentEdited;
use App\Events\Live\OrderCourierChanged;
use App\Events\Live\OrderPlaced;
use App\Events\Live\OrderStatusChanged;
use App\Models\Courier;
use App\Models\Order;
use App\Models\OrderEditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LiveEventsTest extends TestCase
{
    use RefreshDatabase;

    private const EVENTS = [OrderPlaced::class, OrderStatusChanged::class, OrderCourierChanged::class, OrderContentEdited::class];

    private function enableLive(): void
    {
        config(['broadcasting.default' => 'reverb', 'live.enabled' => null, 'live.key' => 'test-key']);
    }

    private function order(?User $owner = null, OrderStatus $status = OrderStatus::Pending, ?int $courierId = null): Order
    {
        return Order::create([
            'user_id' => ($owner ?? User::factory()->create())->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '12.00',
            'cash_due' => '12.00',
            'courier_id' => $courierId,
        ]);
    }

    /** @return list<string> */
    private function channelsOf(object $event): array
    {
        $names = array_map(fn ($channel) => $channel->name, $event->broadcastOn());
        sort($names);

        return $names;
    }

    /** @return list<string> */
    private function expected(string ...$names): array
    {
        sort($names);

        return $names;
    }

    public function test_nothing_is_dispatched_while_live_is_off(): void
    {
        Event::fake(self::EVENTS);

        $order = $this->order();
        $order->update(['status' => OrderStatus::Confirmed]);

        foreach (self::EVENTS as $event) {
            Event::assertNotDispatched($event);
        }
    }

    public function test_new_order_goes_to_staff_only(): void
    {
        $this->enableLive();
        Event::fake(self::EVENTS);

        $order = $this->order();

        Event::assertDispatched(OrderPlaced::class, fn (OrderPlaced $e) => $e->orderId === $order->id
            && $e->broadcastAs() === 'order.placed'
            && $this->channelsOf($e) === $this->expected('private-orders.staff'));
    }

    public function test_status_change_reaches_staff_customer_and_courier_without_private_data(): void
    {
        $this->enableLive();
        $owner = User::factory()->create();
        $courier = Courier::factory()->create();
        $order = $this->order($owner, OrderStatus::Preparing, $courier->id);

        Event::fake(self::EVENTS);
        $order->update(['status' => OrderStatus::Ready]);

        Event::assertDispatched(OrderStatusChanged::class, function (OrderStatusChanged $e) use ($owner, $courier) {
            $this->assertSame('ready', $e->payload['status']);
            $this->assertSame('preparing', $e->payload['from']);
            $this->assertArrayNotHasKey('phone', $e->payload);
            $this->assertArrayNotHasKey('address', $e->payload);

            return $e->broadcastAs() === 'order.status'
                && $this->channelsOf($e) === $this->expected('private-orders.staff', 'private-customer.'.$owner->id, 'private-courier.'.$courier->id);
        });
    }

    public function test_ready_order_without_courier_is_announced_to_the_open_pool(): void
    {
        $this->enableLive();
        $owner = User::factory()->create();
        $order = $this->order($owner, OrderStatus::Preparing);

        Event::fake(self::EVENTS);
        $order->update(['status' => OrderStatus::Ready]);

        Event::assertDispatched(OrderStatusChanged::class, fn (OrderStatusChanged $e) => $this->channelsOf($e)
            === $this->expected('private-orders.staff', 'private-customer.'.$owner->id, 'private-couriers.open'));
    }

    public function test_courier_change_reaches_old_and_new_courier_and_the_pool(): void
    {
        $this->enableLive();
        $owner = User::factory()->create();
        $a = Courier::factory()->create();
        $b = Courier::factory()->create();
        $order = $this->order($owner, OrderStatus::Assigned, $a->id);

        Event::fake(self::EVENTS);
        $order->update(['courier_id' => $b->id]);

        Event::assertDispatched(OrderCourierChanged::class, fn (OrderCourierChanged $e) => $e->broadcastAs() === 'order.courier'
            && $this->channelsOf($e) === $this->expected('private-orders.staff', 'private-customer.'.$owner->id, 'private-courier.'.$a->id, 'private-courier.'.$b->id));

        $order->update(['courier_id' => null]);

        Event::assertDispatched(OrderCourierChanged::class, fn (OrderCourierChanged $e) => $e->courierId === null
            && $this->channelsOf($e) === $this->expected('private-orders.staff', 'private-customer.'.$owner->id, 'private-courier.'.$b->id, 'private-couriers.open'));
    }

    public function test_edit_log_broadcasts_the_changed_item_types(): void
    {
        $this->enableLive();
        $order = $this->order();

        Event::fake(self::EVENTS);

        OrderEditLog::query()->create([
            'order_id' => $order->id,
            'actor_id' => null,
            'actor_type' => 'staff',
            'action' => 'item_added',
            'changes' => ['ops' => [['type' => 'item_added']], 'totals' => ['from' => [], 'to' => []]],
            'reason' => null,
        ]);

        Event::assertDispatched(OrderContentEdited::class, fn (OrderContentEdited $e) => $e->broadcastAs() === 'order.edited'
            && $e->payload['ops'] === ['item_added']
            && $e->payload['by'] === 'staff');
    }

    private function authorizeChannel(?User $user, string $channel): TestResponse
    {
        if (! class_exists(\Laravel\Reverb\ReverbServiceProvider::class)) {
            $this->markTestSkipped('laravel/reverb o\'rnatilmagan.');
        }

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test',
            'broadcasting.connections.reverb.options.host' => 'localhost',
            'broadcasting.connections.reverb.options.port' => 8080,
            'broadcasting.connections.reverb.options.scheme' => 'http',
            'broadcasting.connections.reverb.options.useTLS' => false,
        ]);

        $request = $user ? $this->actingAs($user) : $this;

        return $request->post('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-'.$channel]);
    }

    public function test_staff_channel_is_for_staff_only(): void
    {
        $this->authorizeChannel(User::factory()->admin()->create(), 'orders.staff')->assertOk();
        $this->authorizeChannel(User::factory()->operator()->create(), 'orders.staff')->assertOk();
        $this->authorizeChannel(User::factory()->create(), 'orders.staff')->assertForbidden();
        $this->authorizeChannel(null, 'orders.staff')->assertForbidden();
    }

    public function test_customer_channel_is_for_its_owner_only(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $this->authorizeChannel($me, 'customer.'.$me->id)->assertOk();
        $this->authorizeChannel($me, 'customer.'.$other->id)->assertForbidden();
    }

    public function test_courier_channels_are_for_active_couriers_only(): void
    {
        $mine = Courier::factory()->create();
        $other = Courier::factory()->create();
        $blocked = Courier::factory()->blocked()->create();

        $this->authorizeChannel($mine->user, 'courier.'.$mine->id)->assertOk();
        $this->authorizeChannel($mine->user, 'courier.'.$other->id)->assertForbidden();
        $this->authorizeChannel($blocked->user, 'courier.'.$blocked->id)->assertForbidden();

        $this->authorizeChannel($mine->user, 'couriers.open')->assertOk();
        $this->authorizeChannel($blocked->user, 'couriers.open')->assertForbidden();
        $this->authorizeChannel(User::factory()->create(), 'couriers.open')->assertForbidden();
    }
}
PHP

# AppServiceProvider: observerlarni ulash (zaxira bilan, ikki marta ishlatilsa o'zgarmaydi).
P=app/Providers/AppServiceProvider.php
if ! grep -q 'OrderLiveObserver' "$P"; then
  cp "$P" "$P.bak-f2b"
  perl -i -pe 's/^use App\\Observers\\OrderEditedObserver;\n/$&use App\\Observers\\OrderEditLiveObserver;\nuse App\\Observers\\OrderLiveObserver;\n/' "$P"
  perl -i -pe 's/^(\s*)Order::observe\(CourierOrderObserver::class\);\n/$&$1Order::observe(OrderLiveObserver::class);\n/' "$P"
  perl -i -pe 's/^(\s*)\$editLog::observe\(OrderEditedObserver::class\);\n/$&$1\$editLog::observe(OrderEditLiveObserver::class);\n/' "$P"
fi
grep -q 'Order::observe(OrderLiveObserver::class)' "$P" || { echo "XATO: AppServiceProvider avtomatik o'zgarmadi, zaxira: $P.bak-f2b"; exit 1; }
grep -q 'editLog::observe(OrderEditLiveObserver::class)' "$P" || { echo "XATO: tahrir observeri ulanmadi, zaxira: $P.bak-f2b"; exit 1; }

# Hujjat
if ! grep -q '## Hodisalar va kanallar' docs/live.md; then
cat >> docs/live.md <<'DOC'

## Hodisalar va kanallar

| Hodisa (brauzerda nomi) | Kanallar |
| --- | --- |
| `order.placed` | `orders.staff` |
| `order.status` (`from`: oldingi holat) | `orders.staff`, `customer.{userId}`, `courier.{courierId}`; kuryersiz `Ready` bo'lsa `couriers.open` ham |
| `order.courier` | `orders.staff`, `customer.{userId}`, yangi va eski `courier.{id}`; ochiq ro'yxatga kirsa/chiqsa `couriers.open` |
| `order.edited` (`by`, `ops`) | `orders.staff`, `customer.{userId}`, `courier.{courierId}` |

Payload: `id, number, status, status_label, step, has_courier, eta_at, at` (telefon va manzil yo'q).
Kim ulanadi: `orders.staff` xodimlar, `couriers.open` faol kuryerlar, `courier.{id}` shu kuryer, `customer.{id}` shu mijoz.

Tekshirish (admin panel konsolida): `MagLive.private('orders.staff', { '*': console.log })`, so'ng buyurtma holatini o'zgartiring.
DOC
fi

echo "Tayyor. Endi: ./vendor/bin/sail artisan test --filter=LiveEventsTest"
