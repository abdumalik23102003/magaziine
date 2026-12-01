#!/usr/bin/env bash
# kuryer-f4-t2-smena.sh  |  FAZA 4, T4.2: kuryer smenasi (boshlash / pauza / davom etish / tugatish)
# Loyiha ildizida:  bash kuryer-f4-t2-smena.sh   (avval kuryer-f4-t1-poydevor.sh ishga tushirilgan bo'lishi kerak)
# Nima qiladi:
#   - CourierShiftService: tranzaksiya + lockForUpdate + audit; tugatishda smena hisobi (nechta buyurtma, yig'ilgan, topshirilishi kerak summa)
#   - Qo'lidagi (assigned/on_the_way/arrived) buyurtma bor kuryer smenani tugata olmaydi
#   - Yuqoridagi smena paneli (hamma kuryer sahifasida) va tugatgandan keyin hisob kartasi
#   - Topshirish (handover) va qarz 7-fazada: bu yerda cash_handed va difference 0 qoladi
set -euo pipefail

[ -f artisan ] || { echo "Xato: loyiha ildizida (artisan turgan papkada) ishga tushiring." >&2; exit 1; }
command -v python3 >/dev/null || { echo "Xato: python3 topilmadi." >&2; exit 1; }
[ -f app/Http/Middleware/EnsureCourier.php ] || { echo "Xato: avval kuryer-f4-t1-poydevor.sh ni ishga tushiring." >&2; exit 1; }
[ -f app/Models/CourierShift.php ] || { echo "Xato: CourierShift modeli topilmadi (2-faza T2.1)." >&2; exit 1; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="storage/app/script-backups/$TS-f4t2"
bk() { if [ -f "$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$1" "$BK/$1"; fi; return 0; }

echo ">> 1/6 CourierState yordamchisi"
bk app/Support/CourierState.php
cat > app/Support/CourierState.php <<'EOF'
<?php

namespace App\Support;

use App\Enums\OrderStatus;

/** Kuryer va uning buyurtmalari uchun umumiy qoidalar (bitta joyda). */
final class CourierState
{
    /** Kuryer qo'lidagi faol buyurtma holatlari. @return list<OrderStatus> */
    public static function activeOrderStatuses(): array
    {
        return [OrderStatus::Assigned, OrderStatus::OnTheWay, OrderStatus::Arrived];
    }

    /** @return list<string> */
    public static function activeOrderValues(): array
    {
        return array_map(fn (OrderStatus $status): string => $status->value, self::activeOrderStatuses());
    }

    /** Kuryer profili faolmi (bloklanmagan). Enum yoki oddiy satr bo'lishi mumkin. */
    public static function isActive(object $courier): bool
    {
        $status = $courier->status;
        $status = $status instanceof \BackedEnum ? $status->value : (string) $status;

        return $status === 'active';
    }
}
EOF

echo ">> 2/6 CourierShiftService"
bk app/Services/CourierShiftService.php
cat > app/Services/CourierShiftService.php <<'EOF'
<?php

namespace App\Services;

use App\Models\Courier;
use App\Models\CourierShift;
use App\Models\Order;
use App\Models\User;
use App\Support\CourierState;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Kuryer smenasi. Hamma o'zgarish tranzaksiyada, kuryer qatoriga qulf va audit bilan. */
class CourierShiftService
{
    public function __construct(private AuditLogger $audit) {}

    public function start(Courier $courier): Courier
    {
        return DB::transaction(function () use ($courier): Courier {
            $locked = $this->lock($courier);

            if (! CourierState::isActive($locked)) {
                $this->fail('blocked');
            }

            if ($locked->on_shift) {
                $this->fail('shift_on');
            }

            // Qolib ketgan ochiq smena bo'lsa yopiladi (ikkita ochiq smena bo'lmasin).
            CourierShift::query()->where('courier_id', $locked->id)->whereNull('ended_at')->update(['ended_at' => now()]);

            $shift = new CourierShift;
            $shift->forceFill([
                'courier_id' => $locked->id,
                'started_at' => now(),
                'orders_count' => 0,
                'cash_collected' => 0,
                'cash_handed' => 0,
                'difference' => 0,
            ])->save();

            $locked->forceFill(['on_shift' => true, 'on_pause' => false, 'shift_started_at' => $shift->started_at])->save();
            $this->audit->record('courier.shift_started', $locked, null, ['shift_id' => $shift->id], $this->actor($locked));

            return $locked;
        });
    }

    public function pause(Courier $courier): Courier
    {
        return DB::transaction(function () use ($courier): Courier {
            $locked = $this->lock($courier);

            if (! $locked->on_shift) {
                $this->fail('not_on_shift');
            }

            if (! $locked->on_pause) {
                $locked->forceFill(['on_pause' => true])->save();
                $this->audit->record('courier.shift_paused', $locked, null, null, $this->actor($locked));
            }

            return $locked;
        });
    }

    public function resume(Courier $courier): Courier
    {
        return DB::transaction(function () use ($courier): Courier {
            $locked = $this->lock($courier);

            if (! $locked->on_shift) {
                $this->fail('not_on_shift');
            }

            if ($locked->on_pause) {
                $locked->forceFill(['on_pause' => false])->save();
                $this->audit->record('courier.shift_resumed', $locked, null, null, $this->actor($locked));
            }

            return $locked;
        });
    }

    /**
     * Smenani tugatadi va smena hisobini qaytaradi.
     *
     * @return array{orders: int, collected: string, to_hand_over: string, started_at: string, ended_at: string}
     */
    public function end(Courier $courier): array
    {
        return DB::transaction(function () use ($courier): array {
            $locked = $this->lock($courier);

            if (! $locked->on_shift) {
                $this->fail('not_on_shift');
            }

            $inHand = Order::query()
                ->where('courier_id', $locked->id)
                ->whereIn('status', CourierState::activeOrderValues())
                ->count();

            if ($inHand > 0) {
                $this->fail('orders_in_hand', ['count' => $inHand]);
            }

            $shift = CourierShift::query()
                ->where('courier_id', $locked->id)
                ->whereNull('ended_at')
                ->latest('started_at')
                ->lockForUpdate()
                ->first();

            $startedAt = $shift?->started_at ?? $locked->shift_started_at ?? now();
            $endedAt = now();

            // Smena davomida topshirilgan buyurtmalar (holat jurnalidan) va yig'ilgan pul.
            $orders = (int) DB::table('order_status_logs as l')
                ->join('orders as o', 'o.id', '=', 'l.order_id')
                ->where('o.courier_id', $locked->id)
                ->where('l.to_status', 'delivered')
                ->where('l.created_at', '>=', $startedAt)
                ->distinct()
                ->count('l.order_id');

            $collected = Money::cents(
                Order::query()->where('courier_id', $locked->id)->where('collected_at', '>=', $startedAt)->sum('collected_amount'),
            );

            // Kassaga topshirish va qarz 7-fazada hisoblanadi: bu yerda topshirilgani 0.
            if ($shift) {
                $shift->forceFill([
                    'ended_at' => $endedAt,
                    'orders_count' => $orders,
                    'cash_collected' => Money::format($collected),
                    'difference' => 0,
                ])->save();
            }

            $locked->forceFill(['on_shift' => false, 'on_pause' => false, 'shift_started_at' => null])->save();

            $this->audit->record('courier.shift_ended', $locked, null, [
                'orders' => $orders,
                'collected' => Money::format($collected),
            ], $this->actor($locked));

            return [
                'orders' => $orders,
                'collected' => Money::format($collected),
                'to_hand_over' => Money::format($collected),
                'started_at' => $startedAt->copy()->timezone((string) config('support.hours.timezone', 'Asia/Tashkent'))->format('H:i'),
                'ended_at' => $endedAt->copy()->timezone((string) config('support.hours.timezone', 'Asia/Tashkent'))->format('H:i'),
            ];
        });
    }

    private function lock(Courier $courier): Courier
    {
        return Courier::query()->whereKey($courier->getKey())->lockForUpdate()->firstOrFail();
    }

    private function actor(Courier $courier): ?User
    {
        return User::query()->find($courier->user_id);
    }

    /** @param  array<string, mixed>  $params */
    private function fail(string $key, array $params = []): never
    {
        throw ValidationException::withMessages(['shift' => (string) __('courier.error.'.$key, $params)]);
    }
}
EOF
echo "  yozildi: CourierState, CourierShiftService"

echo ">> 3/6 Controller, marshrutlar, smena paneli"
mkdir -p app/Http/Controllers/Courier
bk app/Http/Controllers/Courier/ShiftController.php
cat > app/Http/Controllers/Courier/ShiftController.php <<'EOF'
<?php

namespace App\Http\Controllers\Courier;

use App\Http\Controllers\Controller;
use App\Services\CourierShiftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ShiftController extends Controller
{
    public function start(Request $request, CourierShiftService $shifts): RedirectResponse
    {
        $shifts->start($request->attributes->get('courier'));

        return back()->with('status', __('courier.shift.started'));
    }

    public function pause(Request $request, CourierShiftService $shifts): RedirectResponse
    {
        $shifts->pause($request->attributes->get('courier'));

        return back()->with('status', __('courier.shift.paused'));
    }

    public function resume(Request $request, CourierShiftService $shifts): RedirectResponse
    {
        $shifts->resume($request->attributes->get('courier'));

        return back()->with('status', __('courier.shift.resumed'));
    }

    public function end(Request $request, CourierShiftService $shifts): RedirectResponse
    {
        $summary = $shifts->end($request->attributes->get('courier'));

        return back()->with('shift_summary', $summary);
    }
}
EOF

bk routes/courier.php
python3 - <<'PY'
import pathlib
p = pathlib.Path("routes/courier.php")
s = p.read_text()
if "ShiftController" in s:
    print("  o'zgarishsiz:", p)
else:
    s = s.replace("use App\\Http\\Middleware\\EnsureCourier;\n",
                  "use App\\Http\\Controllers\\Courier\\ShiftController;\nuse App\\Http\\Middleware\\EnsureCourier;\n", 1)
    marker = "    // [courier-routes]"
    assert marker in s
    routes = (
        "    Route::post('shift/start', [ShiftController::class, 'start'])->name('shift.start');\n"
        "    Route::post('shift/pause', [ShiftController::class, 'pause'])->name('shift.pause');\n"
        "    Route::post('shift/resume', [ShiftController::class, 'resume'])->name('shift.resume');\n"
        "    Route::post('shift/end', [ShiftController::class, 'end'])->name('shift.end');\n\n"
    )
    p.write_text(s.replace(marker, routes + marker, 1))
    print("  yangilandi:", p)
PY

cat > resources/views/courier/shift-bar.blade.php <<'EOF'
@php($courier = request()->attributes->get('courier'))
@if ($courier)
    @php($tz = (string) config('support.hours.timezone', 'Asia/Tashkent'))
    @if (session('shift_summary'))
        @php($summary = session('shift_summary'))
        <div class="panel cr-summary">
            <h2 style="margin-top: 0">{{ __('courier.shift.summary_title') }}</h2>
            <div class="row"><span class="muted">{{ __('courier.shift.summary_time') }}</span><span>{{ $summary['started_at'] }} – {{ $summary['ended_at'] }}</span></div>
            <div class="row"><span class="muted">{{ __('courier.shift.summary_orders') }}</span><b>{{ $summary['orders'] }}</b></div>
            <div class="row"><span class="muted">{{ __('courier.shift.summary_collected') }}</span><b>{{ \App\Support\CourierText::money($summary['collected']) }}</b></div>
            <div class="row total"><span>{{ __('courier.shift.summary_hand_over') }}</span><span>{{ \App\Support\CourierText::money($summary['to_hand_over']) }}</span></div>
        </div>
    @endif

    <div class="panel cr-bar">
        <div>
            @if (! $courier->on_shift)
                <span class="cr-state off">{{ __('courier.shift.off') }}</span>
            @elseif ($courier->on_pause)
                <span class="cr-state pause">{{ __('courier.shift.paused_label') }}</span>
            @else
                <span class="cr-state on">{{ __('courier.shift.on') }}</span>
            @endif
            @if ($courier->on_shift && $courier->shift_started_at)
                <span class="muted small">{{ __('courier.shift.since', ['time' => \Illuminate\Support\Carbon::parse($courier->shift_started_at)->timezone($tz)->format('H:i')]) }}</span>
            @endif
        </div>

        <div class="cr-actions">
            @if (! $courier->on_shift)
                <form method="POST" action="{{ route('courier.shift.start') }}" data-once>
                    @csrf
                    <button type="submit" class="btn">{{ __('courier.shift.start') }}</button>
                </form>
            @else
                @if ($courier->on_pause)
                    <form method="POST" action="{{ route('courier.shift.resume') }}" data-once>
                        @csrf
                        <button type="submit" class="btn btn-soft">{{ __('courier.shift.resume') }}</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('courier.shift.pause') }}" data-once>
                        @csrf
                        <button type="submit" class="btn btn-soft">{{ __('courier.shift.pause') }}</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('courier.shift.end') }}" data-confirm="{{ __('courier.shift.end_confirm') }}">
                    @csrf
                    <button type="submit" class="btn btn-danger">{{ __('courier.shift.end') }}</button>
                </form>
            @endif
        </div>
    </div>
@endif
EOF
echo "  yozildi: ShiftController, marshrutlar, shift-bar"

echo ">> 4/6 Tarjimalar"
python3 - <<'PY'
import pathlib

BLOCKS = {
"uz": '''    'shift' => [
        'off' => 'Smena yopiq',
        'on' => 'Smenadasiz',
        'paused_label' => 'Pauzada',
        'since' => ':time dan beri',
        'start' => 'Smenani boshlash',
        'pause' => 'Pauza',
        'resume' => 'Davom etish',
        'end' => 'Tugatish',
        'end_confirm' => 'Smenani tugatamizmi?',
        'started' => 'Smena boshlandi.',
        'paused' => 'Pauzadasiz: yangi buyurtma ola olmaysiz.',
        'resumed' => 'Smena davom etmoqda.',
        'summary_title' => 'Smena hisobi',
        'summary_time' => 'Vaqti',
        'summary_orders' => 'Topshirilgan buyurtmalar',
        'summary_collected' => "Yig'ilgan pul",
        'summary_hand_over' => 'Kassaga topshirishingiz kerak',
    ],
    'error' => [
        'blocked' => "Kuryerlik profilingiz bloklangan.",
        'shift_on' => 'Smena allaqachon boshlangan.',
        'not_on_shift' => 'Avval smenani boshlang.',
        'orders_in_hand' => "Qo'lingizda :count ta tugatilmagan buyurtma bor. Avval ularni topshiring yoki qaytaring.",
    ],
''',
"ru": '''    'shift' => [
        'off' => 'Смена закрыта',
        'on' => 'Вы на смене',
        'paused_label' => 'На паузе',
        'since' => 'с :time',
        'start' => 'Начать смену',
        'pause' => 'Пауза',
        'resume' => 'Продолжить',
        'end' => 'Завершить',
        'end_confirm' => 'Завершить смену?',
        'started' => 'Смена начата.',
        'paused' => 'Вы на паузе: новые заказы брать нельзя.',
        'resumed' => 'Смена продолжается.',
        'summary_title' => 'Итоги смены',
        'summary_time' => 'Время',
        'summary_orders' => 'Доставлено заказов',
        'summary_collected' => 'Собрано денег',
        'summary_hand_over' => 'К сдаче в кассу',
    ],
    'error' => [
        'blocked' => 'Ваш профиль курьера заблокирован.',
        'shift_on' => 'Смена уже начата.',
        'not_on_shift' => 'Сначала начните смену.',
        'orders_in_hand' => 'У вас :count незавершённых заказов. Сначала доставьте их или верните.',
    ],
''',
"en": '''    'shift' => [
        'off' => 'Shift closed',
        'on' => 'On shift',
        'paused_label' => 'Paused',
        'since' => 'since :time',
        'start' => 'Start shift',
        'pause' => 'Pause',
        'resume' => 'Resume',
        'end' => 'End',
        'end_confirm' => 'End your shift?',
        'started' => 'Shift started.',
        'paused' => 'You are paused: you cannot take new orders.',
        'resumed' => 'Shift resumed.',
        'summary_title' => 'Shift summary',
        'summary_time' => 'Time',
        'summary_orders' => 'Orders delivered',
        'summary_collected' => 'Cash collected',
        'summary_hand_over' => 'To hand over at the cashier',
    ],
    'error' => [
        'blocked' => 'Your courier profile is blocked.',
        'shift_on' => 'The shift has already started.',
        'not_on_shift' => 'Start your shift first.',
        'orders_in_hand' => 'You have :count unfinished orders. Deliver or return them first.',
    ],
''',
}
for locale, block in BLOCKS.items():
    path = pathlib.Path(f"lang/{locale}/courier.php")
    src = path.read_text()
    if "    'shift' => [" in src:
        print("  o'zgarishsiz:", path)
        continue
    end = src.rstrip().rfind("];")
    assert end != -1
    path.write_text(src[:end] + block + src[end:])
    print("  yangilandi:", path)
PY

echo ">> 5/6 Test"
cat > tests/Feature/CourierShiftTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\CourierShift;
use App\Models\Order;
use App\Models\User;
use App\Services\CourierShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CourierShiftTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function courierOf(User $user): Courier
    {
        return Courier::query()->where('user_id', $user->id)->firstOrFail();
    }

    private function order(int $courierId, OrderStatus $status, array $extra = []): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '10.00',
            'cash_due' => '10.00',
            'courier_id' => $courierId,
        ] + $extra);
    }

    public function test_start_pause_resume_end_cycle(): void
    {
        $user = $this->makeCourier();
        $service = app(CourierShiftService::class);

        $service->start($this->courierOf($user));
        $courier = $this->courierOf($user);
        $this->assertTrue((bool) $courier->on_shift);
        $this->assertFalse((bool) $courier->on_pause);
        $this->assertNotNull($courier->shift_started_at);
        $this->assertSame(1, CourierShift::query()->where('courier_id', $courier->id)->whereNull('ended_at')->count());

        $service->pause($courier);
        $this->assertTrue((bool) $this->courierOf($user)->on_pause);

        $service->resume($courier);
        $this->assertFalse((bool) $this->courierOf($user)->on_pause);

        $summary = $service->end($courier);
        $courier = $this->courierOf($user);
        $this->assertFalse((bool) $courier->on_shift);
        $this->assertNull($courier->shift_started_at);
        $this->assertSame(0, CourierShift::query()->where('courier_id', $courier->id)->whereNull('ended_at')->count());
        $this->assertSame(0, $summary['orders']);
        $this->assertSame('0.00', $summary['collected']);
    }

    public function test_a_shift_cannot_start_twice_or_for_a_blocked_courier(): void
    {
        $service = app(CourierShiftService::class);
        $user = $this->makeCourier(onShift: true);

        try {
            $service->start($this->courierOf($user));
            $this->fail('Ikkinchi smena boshlanmasligi kerak edi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('shift', $e->errors());
        }

        $blocked = $this->makeCourier('blocked');
        $this->expectException(ValidationException::class);
        $service->start($this->courierOf($blocked));
    }

    public function test_pause_and_end_need_an_open_shift(): void
    {
        $service = app(CourierShiftService::class);
        $courier = $this->courierOf($this->makeCourier());

        foreach (['pause', 'resume', 'end'] as $method) {
            try {
                $service->{$method}($courier);
                $this->fail("{$method} smenasiz ishlamasligi kerak edi.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('shift', $e->errors());
            }
        }
    }

    public function test_a_courier_with_orders_in_hand_cannot_end_the_shift(): void
    {
        $user = $this->makeCourier(onShift: true);
        $courier = $this->courierOf($user);
        $this->order($courier->id, OrderStatus::OnTheWay);

        try {
            app(CourierShiftService::class)->end($courier);
            $this->fail('Qo\'lida buyurtma bor kuryer smenani tugata olmasligi kerak edi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('shift', $e->errors());
        }

        $this->assertTrue((bool) $this->courierOf($user)->on_shift);
    }

    public function test_the_summary_counts_delivered_orders_and_collected_cash_of_this_shift(): void
    {
        $user = $this->makeCourier(onShift: true);
        $courier = $this->courierOf($user);

        $delivered = $this->order($courier->id, OrderStatus::Arrived, [
            'collected_amount' => '25.50', 'collected_at' => now(), 'payment_status' => 'collected',
        ]);
        // Holat jurnaliga "delivered" yoziladi (state machine shuni qiladi).
        $delivered->update(['status' => OrderStatus::Delivered]);

        // Eski smenadagi pul hisobga kirmaydi.
        $this->order($courier->id, OrderStatus::Completed, [
            'collected_amount' => '99.00', 'collected_at' => now()->subDays(2), 'payment_status' => 'confirmed',
        ]);

        $summary = app(CourierShiftService::class)->end($courier);

        $this->assertSame('25.50', $summary['collected']);
        $this->assertSame('25.50', $summary['to_hand_over']);
        $this->assertSame(1, $summary['orders']);
        $this->assertSame('25.50', (string) DB::table('courier_shifts')->where('courier_id', $courier->id)->value('cash_collected'));
    }

    public function test_the_panel_buttons_work_over_http(): void
    {
        $user = $this->makeCourier();

        $this->actingAs($user)->post(route('courier.shift.start'))->assertSessionHasNoErrors();
        $this->assertTrue((bool) $this->courierOf($user)->on_shift);

        $this->actingAs($user)->post(route('courier.shift.pause'))->assertSessionHasNoErrors();
        $this->actingAs($user)->get('/courier')->assertOk()->assertSee('Paused');

        $this->actingAs($user)->post(route('courier.shift.resume'));
        $this->actingAs($user)->post(route('courier.shift.end'))->assertSessionHas('shift_summary');
        $this->assertFalse((bool) $this->courierOf($user)->on_shift);
    }

    public function test_only_couriers_can_touch_shifts(): void
    {
        $customer = User::factory()->create();
        $customer->forceFill(['telegram_id' => 424242])->save();

        $this->actingAs($customer)->post(route('courier.shift.start'))->assertForbidden();
    }
}
EOF
echo "  yozildi: tests/Feature/CourierShiftTest.php"

echo ">> 6/6 Tayyor"
cat <<'DONE'

==================== T4.2 TAYYOR ====================
Har kuryer sahifasi tepasida smena paneli: Boshlash / Pauza / Davom etish / Tugatish (+ smena hisobi).
Buyruqlar:
  ./vendor/bin/sail artisan test --filter='CourierShift|CourierAppAccess'
  ./vendor/bin/sail artisan test
Zaxira: storage/app/script-backups/<vaqt>-f4t2
Keyingi: kuryer-f4-t3-royxatlar.sh
=====================================================
DONE
