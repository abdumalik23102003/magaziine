#!/usr/bin/env bash
set -euo pipefail

[ -f artisan ] || { echo "XATO: loyiha ildizida (artisan turgan papkada) ishga tushiring."; exit 1; }
[ -f "app/Services/CourierShiftService.php" ] || { echo "XATO: avval 4-faza (T4.2) o'rnatilgan bo'lishi kerak."; exit 1; }

BK="storage/app/script-backups/$(date +%Y%m%d-%H%M%S)-f5t1"

bk() {
    if [ -f "$1" ] && [ ! -f "$BK/$1" ]; then
        mkdir -p "$BK/$(dirname "$1")"
        cp "$1" "$BK/$1"
    fi
}

prepare() {
    bk "$1"
    mkdir -p "$(dirname "$1")"
    echo "  yozildi: $1"
}

has() {
    NEEDLE="$2" perl -0 -ne '$f = 1 if index($_, $ENV{NEEDLE}) >= 0; END { $? = $f ? 0 : 1 }' "$1"
}

swap() {
    local file="$1" marker="$2"
    export OLD="${OLD%$'\n'}" NEW="${NEW%$'\n'}"
    [ -f "$file" ] || { echo "XATO: fayl topilmadi: $file"; exit 1; }
    if has "$file" "$marker"; then
        echo "  o'zgartirilgan: $file"
        return 0
    fi
    has "$file" "$OLD" || { echo "XATO: anchor topilmadi: $file"; printf '%s\n' "$OLD"; exit 1; }
    bk "$file"
    perl -0pi -e 's/\Q$ENV{OLD}\E/$ENV{NEW}/' "$file"
    echo "  yangilandi: $file"
}

prepare app/Services/OrderAssignmentService.php
cat > app/Services/OrderAssignmentService.php <<'EOF'
<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\Telegram\CourierOrderNotifier;
use App\Services\Telegram\TelegramNotifier;
use App\Support\CourierState;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Xodim tomonidan kuryer biriktirish, almashtirish va olib tashlash (panel, kassa va Order 360 shu orqali).
 * Qulf tartibi: avval kuryer, keyin buyurtma. Holat faqat OrderStateMachine orqali o'zgaradi.
 */
class OrderAssignmentService
{
    private const ASSIGNABLE = [
        OrderStatus::Ready, OrderStatus::Assigned, OrderStatus::OnTheWay, OrderStatus::Arrived, OrderStatus::Failed,
    ];

    public function __construct(
        private OrderStateMachine $machine,
        private AuditLogger $audit,
        private CourierOrderNotifier $couriers,
        private TelegramNotifier $customers,
    ) {}

    public function canAssign(Order $order): bool
    {
        return in_array($order->status, self::ASSIGNABLE, true) && ! $this->isPaid($order);
    }

    public function canUnassign(Order $order): bool
    {
        return $order->courier_id !== null
            && in_array($order->status, CourierState::activeOrderStatuses(), true)
            && ! $this->isPaid($order);
    }

    public function assign(Order $order, Courier $courier, User $actor, ?string $reason = null): Order
    {
        $this->authorize($actor);
        $reason = $this->clean($reason);

        $result = DB::transaction(function () use ($order, $courier, $actor, $reason): ?array {
            $target = Courier::query()->whereKey($courier->getKey())->lockForUpdate()->first();
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if (! $target) {
                $this->fail('courier', 'Kuryer topilmadi.');
            }

            if (! in_array($locked->status, self::ASSIGNABLE, true)) {
                $this->fail('order', "Bu holatdagi buyurtmaga kuryer biriktirilmaydi (avval «Ready» holatiga o'tkazing).");
            }

            if ($this->isPaid($locked)) {
                $this->fail('order', "Pul allaqachon olingan: kuryerni o'zgartirib bo'lmaydi.");
            }

            $from = $locked->status;
            $previousId = $locked->courier_id === null ? null : (int) $locked->courier_id;

            if ($previousId === (int) $target->id && in_array($from, CourierState::activeOrderStatuses(), true)) {
                return null;
            }

            $replacing = $previousId !== null && $previousId !== (int) $target->id;

            if ($replacing && $reason === null) {
                $this->fail('reason', 'Kuryerni almashtirish sababini yozing.');
            }

            $this->checkCourier($target, $locked);
            $note = $reason ?? 'Courier #'.$target->id;

            if ($from === OrderStatus::Failed) {
                $this->machine->transition($locked, OrderStatus::Ready, $actor, 'staff', $note);
            }

            $locked->update([
                'courier_id' => $target->id,
                'assigned_at' => now(),
                'eta_at' => null,
                'failed_reason' => null,
            ]);

            $this->machine->transition(
                $locked,
                OrderStatus::Assigned,
                $actor,
                'staff',
                $note,
                force: in_array($from, [OrderStatus::OnTheWay, OrderStatus::Arrived], true),
            );

            $this->audit->record(
                $replacing ? 'order.courier_reassigned' : 'order.courier_assigned',
                $locked,
                ['courier_id' => $previousId],
                ['courier_id' => $target->id, 'reason' => $reason],
                $actor,
            );

            return ['from' => $from, 'previous' => $replacing ? $previousId : null];
        });

        $order->refresh();

        if ($result === null) {
            return $order;
        }

        $this->quietly(fn () => $this->couriers->assigned($order, $courier));

        if ($result['previous'] !== null && ($old = Courier::withTrashed()->find($result['previous']))) {
            $this->quietly(fn () => $this->couriers->removed($order, $old));
        }

        // Holat o'zgarmagan bo'lsa observer xabar bermaydi.
        if ($result['from'] === OrderStatus::Assigned) {
            $this->quietly(fn () => $this->customers->courierChanged($order->load('user')));
        }

        return $order;
    }

    /** Kuryerni olib tashlaydi: buyurtma «Ready» holatiga qaytadi. */
    public function unassign(Order $order, User $actor, ?string $reason): Order
    {
        $this->authorize($actor);
        $reason = $this->clean($reason) ?? $this->fail('reason', 'Sababni yozing.');

        $previousId = DB::transaction(function () use ($order, $actor, $reason): int {
            $courierId = Order::query()->whereKey($order->getKey())->value('courier_id');

            if ($courierId !== null) {
                Courier::withTrashed()->whereKey($courierId)->lockForUpdate()->first();
            }

            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if (! $this->canUnassign($locked)) {
                $this->fail('order', "Bu buyurtmadan kuryerni olib bo'lmaydi.");
            }

            $previousId = (int) $locked->courier_id;
            $from = $locked->status;

            $locked->update(['courier_id' => null, 'assigned_at' => null, 'eta_at' => null]);
            $this->machine->transition($locked, OrderStatus::Ready, $actor, 'staff', $reason, force: $from !== OrderStatus::Assigned);

            $this->audit->record('order.courier_unassigned', $locked, ['courier_id' => $previousId], ['courier_id' => null, 'reason' => $reason], $actor);

            return $previousId;
        });

        $order->refresh();

        if ($old = Courier::withTrashed()->find($previousId)) {
            $this->quietly(fn () => $this->couriers->removed($order, $old));
        }

        return $order;
    }

    private function checkCourier(Courier $courier, Order $order): void
    {
        if (! $courier->isActive() || ! $courier->user?->is_active) {
            $this->fail('courier', 'Kuryer bloklangan yoki hisobi o\'chirilgan.');
        }

        if (! $courier->on_shift) {
            $this->fail('courier', 'Kuryer smenada emas.');
        }

        if ($courier->on_pause) {
            $this->fail('courier', 'Kuryer pauzada.');
        }

        if ((int) $courier->user_id === (int) $order->user_id) {
            $this->fail('courier', "Kuryer o'z buyurtmasini yetkaza olmaydi.");
        }

        $busy = Order::query()
            ->where('courier_id', $courier->id)
            ->whereKeyNot($order->getKey())
            ->whereIn('status', CourierState::activeOrderValues())
            ->count();
        $max = max(1, (int) config('courier.max_active_orders', 3));

        if ($busy >= $max) {
            $this->fail('courier', "Kuryerda allaqachon {$busy} ta faol buyurtma bor (eng ko'pi {$max}).");
        }
    }

    private function isPaid(Order $order): bool
    {
        return in_array($order->payment_status, [PaymentStatus::Collected, PaymentStatus::Confirmed], true);
    }

    private function authorize(User $actor): void
    {
        if (! $actor->can('assignCourier', Order::class)) {
            throw new AuthorizationException('Only staff can assign couriers.');
        }
    }

    private function clean(?string $reason): ?string
    {
        $reason = Str::limit(Str::squish((string) $reason), 200, '');

        return $reason === '' ? null : $reason;
    }

    /** Xabar yuborilmasa ham biriktirish bekor bo'lmaydi. */
    private function quietly(callable $send): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            Log::warning('Courier assignment notice failed: '.$e::class);
        }
    }

    private function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
EOF

prepare app/Filament/Resources/Orders/Actions/CourierAssignActions.php
cat > app/Filament/Resources/Orders/Actions/CourierAssignActions.php <<'EOF'
<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Models\Courier;
use App\Models\Order;
use App\Services\OrderAssignmentService;
use App\Support\CourierState;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

/** Buyurtmaga kuryer biriktirish tugmalari. Ko'rinish ham, bajarish ham OrderPolicy orqali. */
class CourierAssignActions
{
    public static function assign(): Action
    {
        return Action::make('assignCourier')
            ->label(fn (?Order $record): string => $record?->courier_id ? 'Kuryerni almashtirish' : 'Kuryer biriktirish')
            ->icon('heroicon-o-truck')
            ->color('primary')
            ->modalHeading(fn (?Order $record): string => 'Kuryer: '.($record?->number ?? ''))
            ->schema([
                Select::make('courier_id')
                    ->label('Smenadagi kuryer')
                    ->options(fn (): array => self::courierOptions())
                    ->helperText("Faqat smenada va pauzada bo'lmagan faol kuryerlar. Qavsda qo'lidagi buyurtmalar soni.")
                    ->required(),
                TextInput::make('reason')
                    ->label('Sabab')
                    ->helperText('Almashtirishda majburiy.')
                    ->maxLength(200),
            ])
            ->visible(fn (?Order $record): bool => $record !== null && self::allowed() && app(OrderAssignmentService::class)->canAssign($record))
            ->action(function (Order $record, array $data): void {
                abort_unless(self::allowed(), 403);

                self::run(fn () => app(OrderAssignmentService::class)->assign(
                    $record,
                    Courier::query()->findOrFail((int) $data['courier_id']),
                    auth()->user(),
                    $data['reason'] ?? null,
                ), 'Kuryer biriktirildi');
            });
    }

    public static function unassign(): Action
    {
        return Action::make('unassignCourier')
            ->label('Kuryerni olib tashlash')
            ->icon('heroicon-o-x-mark')
            ->color('gray')
            ->modalDescription("Buyurtma «Ready» holatiga qaytadi va kuryerga xabar boradi.")
            ->schema([
                TextInput::make('reason')->label('Sabab')->required()->maxLength(200),
            ])
            ->visible(fn (?Order $record): bool => $record !== null && self::allowed() && app(OrderAssignmentService::class)->canUnassign($record))
            ->action(function (Order $record, array $data): void {
                abort_unless(self::allowed(), 403);

                self::run(
                    fn () => app(OrderAssignmentService::class)->unassign($record, auth()->user(), $data['reason'] ?? null),
                    'Kuryer olib tashlandi',
                );
            });
    }

    /** @return array<int, string> */
    public static function courierOptions(): array
    {
        $max = max(1, (int) config('courier.max_active_orders', 3));

        return Courier::query()
            ->active()
            ->where('on_shift', true)
            ->where('on_pause', false)
            ->with('user:id,name')
            ->withCount(['orders as active_count' => fn ($query) => $query->whereIn('status', CourierState::activeOrderValues())])
            ->orderBy('active_count')
            ->get()
            ->mapWithKeys(fn (Courier $courier): array => [
                $courier->id => ($courier->user?->name ?? '#'.$courier->id).' · '.$courier->phone.' ('.$courier->active_count.'/'.$max.')',
            ])
            ->all();
    }

    private static function allowed(): bool
    {
        return (bool) auth()->user()?->can('assignCourier', Order::class);
    }

    private static function run(callable $callback, string $success): void
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            Notification::make()->title((string) collect($e->errors())->flatten()->first())->danger()->send();

            return;
        }

        Notification::make()->title($success)->success()->send();
    }
}
EOF

IFS= read -r -d '' OLD <<'EOF' || true
    public function update(User $user, Order $order): bool
    {
        return $user->hasRole(UserRole::Operator);
    }
EOF
IFS= read -r -d '' NEW <<'EOF' || true
    public function update(User $user, Order $order): bool
    {
        return $user->hasRole(UserRole::Operator);
    }

    /** Kuryer biriktirish va almashtirish: admin, moderator, operator. */
    public function assignCourier(User $user): bool
    {
        return $user->hasRole(UserRole::Moderator, UserRole::Operator);
    }
EOF
swap app/Policies/OrderPolicy.php "function assignCourier"

IFS= read -r -d '' OLD <<'EOF' || true
    public function orderChanged(Order $order): void
EOF
IFS= read -r -d '' NEW <<'EOF' || true
    public function assigned(Order $order, Courier $courier): void
    {
        $this->tell($courier, 'notify.courier_assigned', $order);
    }

    public function removed(Order $order, Courier $courier): void
    {
        $this->tell($courier, 'notify.courier_unassigned', $order);
    }

    private function tell(Courier $courier, string $key, Order $order): void
    {
        $user = $courier->user()->first();

        if ($user === null || $user->telegram_id === null) {
            return;
        }

        $this->api->sendMessage((int) $user->telegram_id, (string) __($key, [
            'number' => $order->number,
            'address' => e((string) $order->address),
            'total' => CourierText::money($order->cash_due),
        ], $this->notifier->locale($user)));
    }

    public function orderChanged(Order $order): void
EOF
swap app/Services/Telegram/CourierOrderNotifier.php "public function assigned("

IFS= read -r -d '' OLD <<'EOF' || true
use App\Models\Order;
EOF
IFS= read -r -d '' NEW <<'EOF' || true
use App\Models\Courier;
use App\Models\Order;
use App\Support\CourierText;
EOF
swap app/Services/Telegram/CourierOrderNotifier.php "use App\\Support\\CourierText;"

IFS= read -r -d '' OLD <<'EOF' || true
    /** Operator javobi
EOF
IFS= read -r -d '' NEW <<'EOF' || true
    /** Kuryer almashtirildi (holat o'zgarmaganda observer xabar bermaydi). */
    public function courierChanged(Order $order): void
    {
        $user = $order->user;
        $courier = $order->courier()->with('user')->first();

        if (! $user || ! $user->telegram_notifications || ! $courier) {
            return;
        }

        $locale = $this->locale($user);

        $this->send($user, __('notify.courier_changed', [
            'number' => $order->number,
            'name' => e((string) $courier->user?->name),
            'phone' => e((string) $courier->phone),
        ], $locale), $this->orderButtons($order, $locale));
    }

    /** Operator javobi
EOF
swap app/Services/Telegram/TelegramNotifier.php "function courierChanged"

IFS= read -r -d '' OLD <<'EOF' || true
    'view_order' => 
EOF
IFS= read -r -d '' NEW <<'EOF' || true
    'courier_assigned' => "🛵 Sizga <b>:number</b> buyurtmasi biriktirildi.\n📍 :address\n💵 Olinadigan summa: :total",
    'courier_unassigned' => "↩️ <b>:number</b> buyurtmasi sizdan olib qo'yildi.",
    'courier_changed' => "🛵 <b>:number</b> buyurtmangiz kuryeri almashdi: :name, :phone",
    'view_order' => 
EOF
swap lang/uz/notify.php "'courier_assigned'"

IFS= read -r -d '' NEW <<'EOF' || true
    'courier_assigned' => "🛵 Вам назначен заказ <b>:number</b>.\n📍 :address\n💵 Получить с клиента: :total",
    'courier_unassigned' => "↩️ Заказ <b>:number</b> снят с вас.",
    'courier_changed' => "🛵 По заказу <b>:number</b> сменился курьер: :name, :phone",
    'view_order' => 
EOF
IFS= read -r -d '' OLD <<'EOF' || true
    'view_order' => 
EOF
swap lang/ru/notify.php "'courier_assigned'"

IFS= read -r -d '' NEW <<'EOF' || true
    'courier_assigned' => "🛵 Order <b>:number</b> is assigned to you.\n📍 :address\n💵 To collect: :total",
    'courier_unassigned' => "↩️ Order <b>:number</b> was removed from you.",
    'courier_changed' => "🛵 Your order <b>:number</b> has a new courier: :name, :phone",
    'view_order' => 
EOF
IFS= read -r -d '' OLD <<'EOF' || true
    'view_order' => 
EOF
swap lang/en/notify.php "'courier_assigned'"

IFS= read -r -d '' OLD <<'EOF' || true
use App\Enums\OrderStatus;
EOF
IFS= read -r -d '' NEW <<'EOF' || true
use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\Actions\CourierAssignActions;
EOF
swap app/Filament/Resources/Orders/Tables/OrdersTable.php "use App\\Filament\\Resources\\Orders\\Actions\\CourierAssignActions;"

IFS= read -r -d '' OLD <<'EOF' || true
                TextColumn::make('items_count')
EOF
IFS= read -r -d '' NEW <<'EOF' || true
                TextColumn::make('courier.user.name')
                    ->label('Courier')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('items_count')
EOF
swap app/Filament/Resources/Orders/Tables/OrdersTable.php "courier.user.name"

IFS= read -r -d '' OLD <<'EOF' || true
                EditAction::make(),
EOF
IFS= read -r -d '' NEW <<'EOF' || true
                EditAction::make(),
                CourierAssignActions::assign(),
                CourierAssignActions::unassign(),
EOF
swap app/Filament/Resources/Orders/Tables/OrdersTable.php "CourierAssignActions::assign()"

IFS= read -r -d '' OLD <<'EOF' || true
use App\Filament\Resources\Orders\OrderResource;
EOF
IFS= read -r -d '' NEW <<'EOF' || true
use App\Filament\Resources\Orders\Actions\CourierAssignActions;
use App\Filament\Resources\Orders\OrderResource;
EOF
swap app/Filament/Resources/Orders/Pages/EditOrder.php "use App\\Filament\\Resources\\Orders\\Actions\\CourierAssignActions;"

IFS= read -r -d '' OLD <<'EOF' || true
    protected static string $resource = OrderResource::class;
EOF
IFS= read -r -d '' NEW <<'EOF' || true
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        $refresh = fn ($livewire) => $livewire->refreshFormData(['status']);

        return [
            CourierAssignActions::assign()->after($refresh),
            CourierAssignActions::unassign()->after($refresh),
        ];
    }
EOF
swap app/Filament/Resources/Orders/Pages/EditOrder.php "function getHeaderActions"

prepare tests/Feature/CourierAssignmentTest.php
cat > tests/Feature/CourierAssignmentTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Models\AuditLog;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderAssignmentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CourierAssignmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST']);

        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    private function courier(int $telegramId = 777, bool $onShift = true): Courier
    {
        $user = User::factory()->create();
        $user->forceFill(['telegram_id' => $telegramId, 'locale' => 'en'])->save();
        $factory = Courier::factory()->for($user);

        return ($onShift ? $factory->onShift() : $factory)->create();
    }

    private function order(OrderStatus $status = OrderStatus::Ready, array $extra = []): Order
    {
        return Order::create(array_merge([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '25.00',
            'cash_due' => '25.00',
            'address' => 'Amir Temur 1, Tashkent',
        ], $extra));
    }

    private function service(): OrderAssignmentService
    {
        return app(OrderAssignmentService::class);
    }

    private function assertTold(int $chatId, string $needle): void
    {
        Http::assertSent(fn (Request $r) => (int) ($r->data()['chat_id'] ?? 0) === $chatId
            && str_contains((string) ($r->data()['text'] ?? ''), $needle));
    }

    private function assertRefused(callable $callback, string $key): void
    {
        try {
            $callback();
            $this->fail('Rad etilishi kerak edi: '.$key);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    public function test_staff_assigns_a_ready_order(): void
    {
        $operator = User::factory()->operator()->create();
        $courier = $this->courier();
        $order = $this->order();

        $this->service()->assign($order, $courier, $operator);

        $this->assertSame(OrderStatus::Assigned, $order->status);
        $this->assertSame($courier->id, (int) $order->courier_id);
        $this->assertNotNull($order->assigned_at);
        $this->assertSame('staff', $order->statusLogs()->get()->last()->actor_type);
        $this->assertSame(1, AuditLog::query()->where('action', 'order.courier_assigned')->count());
        $this->assertTold(777, 'is assigned to you');
    }

    public function test_unfit_couriers_and_orders_are_refused(): void
    {
        $admin = User::factory()->admin()->create();
        $order = $this->order();

        $paused = $this->courier(701);
        $paused->forceFill(['on_pause' => true])->save();
        $blocked = $this->courier(702);
        $blocked->forceFill(['status' => 'blocked'])->save();

        foreach ([$this->courier(700, false), $paused, $blocked] as $courier) {
            $this->assertRefused(fn () => $this->service()->assign($order, $courier, $admin), 'courier');
        }

        $own = $this->courier(703);
        $this->assertRefused(fn () => $this->service()->assign($this->order(extra: ['user_id' => $own->user_id]), $own, $admin), 'courier');
        $this->assertRefused(fn () => $this->service()->assign($this->order(OrderStatus::Pending), $own, $admin), 'order');
        $this->assertNull($order->fresh()->courier_id);
    }

    public function test_a_courier_cannot_hold_more_than_the_limit(): void
    {
        config(['courier.max_active_orders' => 1]);
        $admin = User::factory()->admin()->create();
        $courier = $this->courier();
        $this->service()->assign($this->order(), $courier, $admin);

        $this->assertRefused(fn () => $this->service()->assign($this->order(), $courier, $admin), 'courier');
    }

    public function test_customers_cannot_assign(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->service()->assign($this->order(), $this->courier(), User::factory()->create());
    }

    public function test_replacing_needs_a_reason_and_tells_both_couriers(): void
    {
        $admin = User::factory()->admin()->create();
        $first = $this->courier(711);
        $second = $this->courier(712);
        $order = $this->order();
        $this->service()->assign($order, $first, $admin);

        $this->assertRefused(fn () => $this->service()->assign($order, $second, $admin), 'reason');

        $this->service()->assign($order, $second, $admin, 'Flat tyre');

        $this->assertSame(OrderStatus::Assigned, $order->status);
        $this->assertSame($second->id, (int) $order->courier_id);
        $this->assertTold(711, 'removed from you');
        $this->assertTold(712, 'is assigned to you');
        $this->assertSame(1, AuditLog::query()->where('action', 'order.courier_reassigned')->count());
    }

    public function test_replacing_on_the_way_goes_back_to_assigned(): void
    {
        $admin = User::factory()->admin()->create();
        $first = $this->courier(721);
        $order = $this->order(OrderStatus::OnTheWay, ['courier_id' => $first->id]);

        $this->service()->assign($order, $this->courier(722), $admin, 'Accident');

        $this->assertSame(OrderStatus::Assigned, $order->status);
    }

    public function test_unassigning_returns_the_order_to_ready(): void
    {
        $admin = User::factory()->admin()->create();
        $courier = $this->courier(731);
        $order = $this->order();
        $this->service()->assign($order, $courier, $admin);

        $this->assertRefused(fn () => $this->service()->unassign($order, $admin, ' '), 'reason');
        $this->service()->unassign($order, $admin, 'Customer asked to wait');

        $this->assertSame(OrderStatus::Ready, $order->status);
        $this->assertNull($order->courier_id);
        $this->assertNull($order->assigned_at);
        $this->assertTold(731, 'removed from you');
    }

    public function test_an_order_with_collected_money_cannot_change_courier(): void
    {
        $admin = User::factory()->admin()->create();
        $first = $this->courier(741);
        $order = $this->order(OrderStatus::Arrived, ['courier_id' => $first->id, 'payment_status' => PaymentStatus::Collected]);

        $this->assertRefused(fn () => $this->service()->assign($order, $this->courier(742), $admin, 'x'), 'order');
        $this->assertRefused(fn () => $this->service()->unassign($order, $admin, 'x'), 'order');
    }

    public function test_the_orders_table_action_assigns_a_courier(): void
    {
        $this->actingAs(User::factory()->operator()->create());
        $courier = $this->courier();
        $order = $this->order();

        Livewire::test(ListOrders::class)->callTableAction('assignCourier', $order, data: ['courier_id' => $courier->id]);

        $this->assertSame($courier->id, (int) $order->fresh()->courier_id);
    }
}
EOF

cat <<'EOF'

T5.1 tayyor. Tekshirish:
  ./vendor/bin/sail pint
  ./vendor/bin/sail artisan test --filter=CourierAssignment
  ./vendor/bin/sail artisan test
Keyingi: bash kuryer-f5-t2-timeline.sh
EOF
