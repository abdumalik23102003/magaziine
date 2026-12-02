#!/usr/bin/env bash
set -euo pipefail

[ -f artisan ] || { echo "XATO: loyiha ildizida (artisan turgan papkada) ishga tushiring."; exit 1; }
[ -f "app/Support/OrderTimeline.php" ] || { echo "XATO: avval kuryer-f5-t2-timeline.sh ni ishga tushiring."; exit 1; }

BK="storage/app/script-backups/$(date +%Y%m%d-%H%M%S)-f5t3"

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

prepare app/Services/EtaService.php
cat > app/Services/EtaService.php <<'EOF'
<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Services\Telegram\TelegramNotifier;
use App\Support\CourierState;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Taxminiy yetib borish vaqti (orders.eta_at). Me'yorlar config/courier.php da. */
class EtaService
{
    public function __construct(private AuditLogger $audit) {}

    /** Hozirgi holat uchun hisob; kuryer qo'lida bo'lmagan buyurtmada null. */
    public function estimate(Order $order): ?CarbonInterface
    {
        $rules = (array) config('courier.eta');
        $rule = $rules[(string) $order->delivery_method] ?? $rules['default'] ?? [];

        return match ($order->status) {
            OrderStatus::Assigned => $this->notBeforeSlot(
                ($order->assigned_at ?? now())->copy()->addMinutes((int) ($rule['minutes'] ?? 60)),
                $order,
                $rule,
            ),
            OrderStatus::OnTheWay => $this->notBeforeSlot(now()->addMinutes((int) ($rule['on_the_way'] ?? 40)), $order, $rule),
            OrderStatus::Arrived => now(),
            default => null,
        };
    }

    /** Saqlashdan oldin chaqiriladi (OrderEtaObserver): holat, kuryer yoki usul o'zgarsa ETA yangilanadi. */
    public function refresh(Order $order): void
    {
        if ($order->isDirty('status')) {
            if (in_array($order->status, CourierState::activeOrderStatuses(), true)) {
                if ($order->status === OrderStatus::Assigned && $order->assigned_at === null) {
                    $order->assigned_at = now();
                }

                $order->eta_at = $this->estimate($order);
            } elseif (! in_array($order->status, [OrderStatus::Delivered, OrderStatus::Completed], true)) {
                $order->eta_at = null;
            }

            return;
        }

        if ($order->isDirty(['assigned_at', 'courier_id', 'delivery_method'])
            && in_array($order->status, [OrderStatus::Assigned, OrderStatus::OnTheWay], true)) {
            $order->eta_at = $this->estimate($order);
        }
    }

    /** Xodim ETA ni qo'lda belgilaydi: hozirdan $minutes daqiqa keyin. Mijozga xabar boradi. */
    public function set(Order $order, int $minutes, User $actor, ?string $reason): Order
    {
        if (! $actor->can('assignCourier', Order::class)) {
            throw new AuthorizationException('Only staff can change the arrival time.');
        }

        $reason = Str::limit(Str::squish((string) $reason), 200, '');

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Sababni yozing.']);
        }

        if ($minutes < 1 || $minutes > 1440) {
            throw ValidationException::withMessages(['minutes' => "Daqiqa 1 dan 1440 gacha bo'lishi kerak."]);
        }

        DB::transaction(function () use ($order, $minutes, $actor, $reason): void {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status->isFinal() || $locked->status === OrderStatus::Delivered) {
                throw ValidationException::withMessages(['order' => 'Yetkazilgan yoki yopilgan buyurtmada vaqt o\'zgarmaydi.']);
            }

            $old = $locked->eta_at?->toDateTimeString();
            $locked->update(['eta_at' => now()->addMinutes($minutes)]);

            $this->audit->record('order.eta_changed', $locked, ['eta_at' => $old], [
                'eta_at' => $locked->eta_at->toDateTimeString(),
                'reason' => $reason,
            ], $actor);
        });

        $order->refresh();

        try {
            app(TelegramNotifier::class)->etaChanged($order->load('user'));
        } catch (Throwable $e) {
            Log::warning('ETA notice failed: '.$e::class);
        }

        return $order;
    }

    /**
     * Vaqt oralig'i tanlangan yetkazishda (kechki, ertalabki) oraliqdan oldingi vaqt va'da qilinmaydi.
     *
     * @param  array<string, mixed>  $rule
     */
    private function notBeforeSlot(CarbonInterface $eta, Order $order, array $rule): CarbonInterface
    {
        if (empty($rule['slot'])) {
            return $eta;
        }

        $slot = ($order->created_at ?? now())->copy()
            ->setTimezone((string) config('support.hours.timezone', 'Asia/Tashkent'))
            ->addDays((int) ($rule['day'] ?? 0))
            ->setTimeFromTimeString((string) $rule['slot'])
            ->setTimezone((string) config('app.timezone'));

        return $slot->greaterThan($eta) ? $slot : $eta;
    }
}
EOF

prepare app/Observers/OrderEtaObserver.php
cat > app/Observers/OrderEtaObserver.php <<'EOF'
<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\EtaService;

/** Holat qayerdan o'zgarmasin (panel, kassa, kuryer), ETA bir xil qoida bilan yangilanadi. */
class OrderEtaObserver
{
    public function __construct(private EtaService $eta) {}

    public function updating(Order $order): void
    {
        $this->eta->refresh($order);
    }
}
EOF

prepare app/Filament/Resources/Orders/Actions/EtaActions.php
cat > app/Filament/Resources/Orders/Actions/EtaActions.php <<'EOF'
<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\EtaService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

class EtaActions
{
    public static function change(): Action
    {
        return Action::make('changeEta')
            ->label("Yetib borish vaqti")
            ->icon('heroicon-o-clock')
            ->color('gray')
            ->schema([
                TextInput::make('minutes')->label('Hozirdan necha daqiqada')->integer()->minValue(1)->maxValue(1440)->default(30)->required(),
                TextInput::make('reason')->label('Sabab')->required()->maxLength(200),
            ])
            ->visible(fn (?Order $record): bool => $record !== null
                && ! $record->status->isFinal()
                && $record->status !== OrderStatus::Delivered
                && (bool) auth()->user()?->can('assignCourier', Order::class))
            ->action(function (Order $record, array $data): void {
                abort_unless((bool) auth()->user()?->can('assignCourier', Order::class), 403);

                try {
                    app(EtaService::class)->set($record, (int) $data['minutes'], auth()->user(), $data['reason'] ?? null);
                } catch (ValidationException $e) {
                    Notification::make()->title((string) collect($e->errors())->flatten()->first())->danger()->send();

                    return;
                }

                Notification::make()->title('Vaqt yangilandi')->success()->send();
            });
    }
}
EOF

IFS= read -r -d '' OLD <<'EOF' || true
    /* Pul ko'rinishi:
EOF
IFS= read -r -d '' NEW <<'EOF' || true
    /*
     * Taxminiy yetib borish (ETA). minutes: kuryer biriktirilgandan keyingi me'yor, on_the_way: yo'lga chiqqandan keyin.
     * slot: shu vaqtdan oldin va'da qilinmaydi; day: buyurtma berilgan kundan necha kun keyin.
     */
    'eta' => [
        'default' => ['minutes' => 60, 'on_the_way' => 40],
        'express' => ['minutes' => 45, 'on_the_way' => 25],
        'evening' => ['minutes' => 60, 'on_the_way' => 40, 'slot' => '20:00', 'day' => 0],
        'morning' => ['minutes' => 60, 'on_the_way' => 40, 'slot' => '09:00', 'day' => 1],
    ],

    /* Pul ko'rinishi:
EOF
swap config/courier.php "'eta' => ["

IFS= read -r -d '' OLD <<'EOF' || true
use App\Observers\OrderEditedObserver;
EOF
IFS= read -r -d '' NEW <<'EOF' || true
use App\Observers\OrderEditedObserver;
use App\Observers\OrderEtaObserver;
EOF
swap app/Providers/AppServiceProvider.php "use App\\Observers\\OrderEtaObserver;"

IFS= read -r -d '' OLD <<'EOF' || true
        Order::observe(OrderStatusLogObserver::class);
EOF
IFS= read -r -d '' NEW <<'EOF' || true
        Order::observe(OrderEtaObserver::class);
        Order::observe(OrderStatusLogObserver::class);
EOF
swap app/Providers/AppServiceProvider.php "Order::observe(OrderEtaObserver::class);"

IFS= read -r -d '' OLD <<'EOF' || true
    /** Operator javobi
EOF
IFS= read -r -d '' NEW <<'EOF' || true
    /** Xodim yetib borish vaqtini o'zgartirdi. */
    public function etaChanged(Order $order): void
    {
        $user = $order->user;

        if (! $user || ! $user->telegram_notifications || $order->eta_at === null) {
            return;
        }

        $locale = $this->locale($user);

        $this->send($user, __('notify.eta_changed', [
            'number' => $order->number,
            'time' => OrderTimeline::time($order->eta_at),
        ], $locale), $this->orderButtons($order, $locale));
    }

    /** Operator javobi
EOF
swap app/Services/Telegram/TelegramNotifier.php "function etaChanged"

IFS= read -r -d '' OLD <<'EOF' || true
use App\Models\User;
EOF
IFS= read -r -d '' NEW <<'EOF' || true
use App\Models\User;
use App\Support\OrderTimeline;
EOF
swap app/Services/Telegram/TelegramNotifier.php "use App\\Support\\OrderTimeline;"

IFS= read -r -d '' OLD <<'EOF' || true
    'view_order' => 
EOF
IFS= read -r -d '' NEW <<'EOF' || true
    'eta_changed' => "⏱ <b>:number</b> buyurtmangiz taxminan :time da yetib boradi.",
    'view_order' => 
EOF
swap lang/uz/notify.php "'eta_changed'"

IFS= read -r -d '' OLD <<'EOF' || true
    'view_order' => 
EOF
IFS= read -r -d '' NEW <<'EOF' || true
    'eta_changed' => "⏱ Новое время прибытия заказа <b>:number</b>: :time.",
    'view_order' => 
EOF
swap lang/ru/notify.php "'eta_changed'"

IFS= read -r -d '' OLD <<'EOF' || true
    'view_order' => 
EOF
IFS= read -r -d '' NEW <<'EOF' || true
    'eta_changed' => "⏱ New arrival time for order <b>:number</b>: :time.",
    'view_order' => 
EOF
swap lang/en/notify.php "'eta_changed'"

IFS= read -r -d '' OLD <<'EOF' || true
use App\Filament\Resources\Orders\Actions\CourierAssignActions;
EOF
IFS= read -r -d '' NEW <<'EOF' || true
use App\Filament\Resources\Orders\Actions\CourierAssignActions;
use App\Filament\Resources\Orders\Actions\EtaActions;
EOF
swap app/Filament/Resources/Orders/Pages/EditOrder.php "use App\\Filament\\Resources\\Orders\\Actions\\EtaActions;"

IFS= read -r -d '' OLD <<'EOF' || true
            CourierAssignActions::unassign()->after($refresh),
EOF
IFS= read -r -d '' NEW <<'EOF' || true
            CourierAssignActions::unassign()->after($refresh),
            EtaActions::change(),
EOF
swap app/Filament/Resources/Orders/Pages/EditOrder.php "EtaActions::change()"

prepare tests/Feature/CourierEtaTest.php
cat > tests/Feature/CourierEtaTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\User;
use App\Services\EtaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CourierEtaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 05:00 UTC = Toshkentda 10:00.
        $this->travelTo(Carbon::parse('2026-12-02 05:00:00', 'UTC'));
    }

    private function order(string $method = 'express'): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => OrderStatus::Ready,
            'total_price' => '25.00',
            'delivery_method' => $method,
        ]);
    }

    private function local(Order $order): ?string
    {
        return $order->fresh()->eta_at?->setTimezone('Asia/Tashkent')->format('d.m H:i');
    }

    public function test_eta_follows_the_courier_steps(): void
    {
        $order = $this->order();

        $order->update(['status' => OrderStatus::Assigned]);
        $this->assertSame('02.12 10:45', $this->local($order));
        $this->assertNotNull($order->fresh()->assigned_at);

        $this->travel(10)->minutes();
        $order->update(['status' => OrderStatus::OnTheWay]);
        $this->assertSame('02.12 10:35', $this->local($order));

        $this->travel(5)->minutes();
        $order->update(['status' => OrderStatus::Arrived]);
        $this->assertSame('02.12 10:15', $this->local($order));
    }

    public function test_slot_deliveries_are_not_promised_before_the_slot(): void
    {
        $evening = $this->order('evening');
        $evening->update(['status' => OrderStatus::Assigned]);
        $this->assertSame('02.12 20:00', $this->local($evening));

        $morning = $this->order('morning');
        $morning->update(['status' => OrderStatus::Assigned]);
        $this->assertSame('03.12 09:00', $this->local($morning));
    }

    public function test_eta_is_cleared_when_the_order_goes_back_to_ready(): void
    {
        $order = $this->order();
        $order->update(['status' => OrderStatus::Assigned]);

        $order->update(['status' => OrderStatus::Ready]);

        $this->assertNull($this->local($order));
    }

    public function test_changing_the_delivery_method_recalculates(): void
    {
        $order = $this->order();
        $order->update(['status' => OrderStatus::Assigned]);

        $order->update(['delivery_method' => 'evening']);

        $this->assertSame('02.12 20:00', $this->local($order));
    }

    public function test_staff_sets_the_time_with_a_reason(): void
    {
        $operator = User::factory()->operator()->create();
        $order = $this->order();
        $order->update(['status' => OrderStatus::Assigned]);

        try {
            app(EtaService::class)->set($order, 90, $operator, '');
            $this->fail('Sababsiz o\'tmasligi kerak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }

        app(EtaService::class)->set($order, 90, $operator, 'Traffic');

        $this->assertSame('02.12 11:30', $this->local($order));
        $this->assertSame(1, AuditLog::query()->where('action', 'order.eta_changed')->count());
    }
}
EOF

cat <<'EOF'

T5.3 tayyor. Tekshirish:
  ./vendor/bin/sail pint
  ./vendor/bin/sail artisan config:clear
  ./vendor/bin/sail artisan test --filter=CourierEta
  ./vendor/bin/sail artisan test
Keyingi: bash kuryer-f5-t4-lokatsiya.sh
EOF
