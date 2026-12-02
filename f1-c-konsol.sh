#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
if [ ! -f "$ROOT/app/Filament/Pages/QaCenter.php" ]; then echo "Avval f1-a-asos.sh va f1-b-markaz.sh ni yurgizing"; exit 1; fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BK"

# Qayta yurgizilsa mavjud fayllar zaxiraga olinadi
for f in app/Filament/Pages/QaOrderConsole.php resources/views/filament/pages/qa-order-console.blade.php tests/Feature/QaOrderConsoleTest.php; do
  if [ -f "$ROOT/$f" ]; then
    mkdir -p "$BK/$(dirname "$f")"
    cp "$ROOT/$f" "$BK/$f"
  fi
done

cat > "$ROOT/app/Filament/Pages/QaOrderConsole.php" <<'EOF'
<?php

namespace App\Filament\Pages;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Services\CashierService;
use App\Services\CourierOrderService;
use App\Services\CourierShiftService;
use App\Services\OrderAssignmentService;
use App\Services\OrderStateMachine;
use App\Support\Qa;
use App\Support\Staff;
use Closure;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;

/**
 * QA buyurtma konsoli: har tugma haqiqiy servisni chaqiradi (OrderStateMachine, CourierOrderService,
 * OrderAssignmentService, CashierService, CourierShiftService), shuning uchun jurnal, ledger va xabarlar ham ishlaydi.
 */
class QaOrderConsole extends Page
{
    /** Xodim to'g'ridan-to'g'ri o'tkaza oladigan holatlar (qolganlari kuryer/kassa tugmalari orqali). */
    private const STAFF_TARGETS = ['confirmed', 'preparing', 'ready', 'cancelled'];

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-play-circle';

    protected static ?string $navigationLabel = 'QA buyurtma konsoli';

    protected static ?string $title = 'QA buyurtma konsoli';

    protected static ?int $navigationSort = 91;

    protected static ?string $slug = 'qa-orders';

    protected string $view = 'filament.pages.qa-order-console';

    public string $search = '';

    public ?int $orderId = null;

    public ?int $courierId = null;

    public string $failReason = 'no_answer';

    public string $forceTo = '';

    public static function canAccess(): bool
    {
        return Qa::enabled() && Staff::isAdmin(auth()->user()) && (bool) auth()->user()?->is_active;
    }

    /** @return Collection<int, Order> */
    #[Computed]
    public function orders(): Collection
    {
        $query = Order::query()->with('courier.user:id,name')->latest('id');

        $term = trim($this->search);
        if ($term !== '') {
            $digits = preg_replace('/\D+/', '', $term) ?? '';
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(function ($inner) use ($digits, $like): void {
                $inner->where('customer_name', 'like', $like);
                if ($digits !== '') {
                    $inner->orWhere('id', (int) $digits);
                }
            });
        }

        return $query->limit(30)->get();
    }

    #[Computed]
    public function order(): ?Order
    {
        return $this->orderId === null
            ? null
            : Order::query()->with(['courier.user:id,name', 'user:id,name'])->find($this->orderId);
    }

    /** @return Collection<int, Courier> */
    #[Computed]
    public function couriers(): Collection
    {
        return Courier::query()->with('user:id,name')->get()
            ->sortBy(fn (Courier $courier): string => (string) $courier->user?->name)
            ->values();
    }

    /** Xodim tugma sifatida o'tkaza oladigan keyingi holatlar (faqat OrderStateMachine ruxsat bergani). @return list<OrderStatus> */
    #[Computed]
    public function staffTargets(): array
    {
        $order = $this->order;
        if ($order === null) {
            return [];
        }

        $machine = app(OrderStateMachine::class);

        return array_values(array_filter(
            $machine->allowed($order->status),
            fn (OrderStatus $to): bool => in_array($to->value, self::STAFF_TARGETS, true) && $machine->can($order->status, $to),
        ));
    }

    /** "O'tkazib yuborish" uchun: ketma-ketlikdan tashqari, lekin mashina force bilan ruxsat bergan holatlar. @return list<OrderStatus> */
    #[Computed]
    public function forceTargets(): array
    {
        $order = $this->order;
        if ($order === null) {
            return [];
        }

        $machine = app(OrderStateMachine::class);

        return array_values(array_filter(
            OrderStatus::cases(),
            fn (OrderStatus $to): bool => $machine->can($order->status, $to, true),
        ));
    }

    /** @return list<string> */
    public function failReasons(): array
    {
        return array_values((array) config('courier.failed_reasons', []));
    }

    public function selectOrder(int $id): void
    {
        $this->guard();

        $order = Order::query()->find($id);
        $this->orderId = $order?->id;
        $this->forceTo = '';

        if ($order !== null && $order->courier_id !== null) {
            $this->courierId = (int) $order->courier_id;
        }

        unset($this->order, $this->staffTargets, $this->forceTargets);
    }

    /** Xodim nomidan holat: confirmed / preparing / ready / cancelled. */
    public function moveTo(string $to): void
    {
        $target = OrderStatus::tryFrom($to);

        $this->run(function () use ($target): void {
            if ($target === null || ! in_array($target->value, self::STAFF_TARGETS, true)) {
                throw new \DomainException("Bu holatga to'g'ridan-to'g'ri o'tib bo'lmaydi.");
            }

            app(OrderStateMachine::class)->transition($this->currentOrder(), $target, auth()->user(), 'staff', 'QA konsol');
        }, 'Holat o\'zgardi');
    }

    /** Ketma-ketlikni o'tkazib yuborish (faqat xodim; yakuniy holatdan chiqib bo'lmaydi). */
    public function forceMove(): void
    {
        $target = OrderStatus::tryFrom($this->forceTo);

        $this->run(function () use ($target): void {
            if ($target === null) {
                throw new \DomainException('Holatni tanlang.');
            }

            app(OrderStateMachine::class)->transition(
                $this->currentOrder(), $target, auth()->user(), 'staff', "QA konsol (o'tkazib yuborildi)", true,
            );
        }, "Holat majburan o'zgartirildi");
    }

    public function startShift(): void
    {
        $this->run(function (): void {
            app(CourierShiftService::class)->start($this->pickCourier());
        }, "Kuryer smenaga qo'yildi");
    }

    public function endShift(): void
    {
        $this->run(function (): void {
            app(CourierShiftService::class)->end($this->pickCourier());
        }, 'Kuryer smenasi tugatildi');
    }

    /** Tanlangan kuryer buyurtmani o'zi oladi (Ready bo'lishi kerak). */
    public function takeOrder(): void
    {
        $this->run(function (): void {
            $order = $this->currentOrder();
            app(CourierOrderService::class)->take($this->pickCourier(), $order->id);
        }, 'Kuryer buyurtmani oldi');
    }

    /** Kuryer qadami: Assigned -> OnTheWay -> Arrived. */
    public function advanceOrder(): void
    {
        $this->run(function (): void {
            $order = $this->currentOrder();
            app(CourierOrderService::class)->advance($this->orderCourier($order), $order->id);
        }, 'Kuryer qadami bajarildi');
    }

    /** "Pul olindi": Arrived -> Delivered (yetkazish kodi bo'lsa avtomatik kiritiladi). */
    public function collectCash(): void
    {
        $this->run(function (): void {
            $order = $this->currentOrder();
            $code = $order->getAttribute('delivery_code');

            app(CourierOrderService::class)->collect(
                $this->orderCourier($order), $order->id, null, $code === null ? null : (string) $code,
            );
        }, 'Pul olindi, buyurtma topshirildi');
    }

    public function failOrder(): void
    {
        $this->run(function (): void {
            $order = $this->currentOrder();
            app(CourierOrderService::class)->fail($this->orderCourier($order), $order->id, $this->failReason, 'QA konsol');
        }, '"Yetkazilmadi" deb belgilandi');
    }

    /** Xodim kuryerni biriktiradi. */
    public function assignCourier(): void
    {
        $this->run(function (): void {
            app(OrderAssignmentService::class)->assign($this->currentOrder(), $this->pickCourier(), auth()->user(), 'QA konsol');
        }, 'Kuryer biriktirildi');
    }

    public function unassignCourier(): void
    {
        $this->run(function (): void {
            app(OrderAssignmentService::class)->unassign($this->currentOrder(), auth()->user(), 'QA konsol');
        }, 'Kuryer olib tashlandi');
    }

    /** Kassa: pulni tasdiqlash (Delivered -> Completed). */
    public function confirmPayment(): void
    {
        $this->run(function (): void {
            app(CashierService::class)->confirm($this->currentOrder(), auth()->user());
        }, 'Summa tasdiqlandi, buyurtma yakunlandi');
    }

    private function guard(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    private function currentOrder(): Order
    {
        if ($this->orderId === null) {
            throw new \DomainException('Avval buyurtmani tanlang.');
        }

        return Order::query()->with('courier')->findOrFail($this->orderId);
    }

    /** Tanlangan kuryer (yoki buyurtmadagi kuryer). */
    private function pickCourier(): Courier
    {
        $id = $this->courierId ?? $this->order?->courier_id;
        if ($id === null) {
            throw new \DomainException('Kuryerni tanlang.');
        }

        return Courier::query()->findOrFail((int) $id);
    }

    /** Buyurtmaga biriktirilgan kuryer. */
    private function orderCourier(Order $order): Courier
    {
        if ($order->courier === null) {
            throw new \DomainException("Buyurtmada kuryer yo'q.");
        }

        return $order->courier;
    }

    /** Amalni bajaradi: servis xatolari xabar bo'lib chiqadi, muvaffaqiyatda ro'yxatlar yangilanadi. */
    private function run(Closure $work, string $success): void
    {
        $this->guard();

        try {
            $work();
        } catch (ValidationException $e) {
            $this->fail((string) collect($e->errors())->flatten()->first());

            return;
        } catch (AuthorizationException|\DomainException $e) {
            $this->fail($e->getMessage());

            return;
        } catch (ModelNotFoundException) {
            $this->fail('Topilmadi yoki bu amal hozir mumkin emas.');

            return;
        }

        unset($this->orders, $this->order, $this->couriers, $this->staffTargets, $this->forceTargets);

        Notification::make()->success()->title($success)->send();
    }

    private function fail(string $message): void
    {
        Notification::make()->danger()->title($message !== '' ? $message : 'Xatolik')->send();
    }
}
EOF

mkdir -p "$ROOT/resources/views/filament/pages"
cat > "$ROOT/resources/views/filament/pages/qa-order-console.blade.php" <<'EOF'
<x-filament-panels::page>
    @include('filament.partials.pos-styles')

    @php($order = $this->order)

    <div class="pos">
        <section class="pos-panel">
            <div class="pos-panel-head">
                <div>
                    <h2 class="pos-h2">Buyurtma tanlang</h2>
                    <p class="pos-muted">Har tugma haqiqiy servisni chaqiradi: jurnal, kassa kitobi va Telegram xabarlari (QA jurnalida) ishlaydi.</p>
                </div>
                <input type="search" class="pos-search" placeholder="Raqam yoki mijoz ismi" wire:model.live.debounce.400ms="search">
            </div>

            @forelse ($this->orders as $row)
                <div class="pos-courier" wire:key="qo-{{ $row->id }}">
                    <div class="pos-courier-info">
                        <b>{{ $row->number }}</b> · {{ $row->customer_name }}
                        <span class="pos-muted">
                            {{ $row->status->label() }}
                            @if ($row->courier) · {{ $row->courier->user?->name }} @endif
                        </span>
                    </div>
                    <button type="button" class="pos-btn {{ $orderId === $row->id ? 'pos-btn-blue' : 'pos-btn-ghost' }}" wire:click="selectOrder({{ $row->id }})">
                        {{ $orderId === $row->id ? 'Tanlangan' : 'Tanlash' }}
                    </button>
                </div>
            @empty
                <p class="pos-muted">Buyurtma topilmadi.</p>
            @endforelse
        </section>

        @if ($order)
            <section class="pos-panel" wire:key="qo-detail-{{ $order->id }}">
                <div class="pos-panel-head">
                    <div>
                        <h2 class="pos-h2">{{ $order->number }} · {{ $order->customer_name }}</h2>
                        <p class="pos-muted">
                            Holat: <b>{{ $order->status->label() }}</b>
                            · Jami: {{ $order->total_price }}
                            · Olinadigan: {{ $order->cash_due }}
                            @if ($order->collected_amount !== null) · Olingan: {{ $order->collected_amount }} @endif
                            · To'lov: {{ $order->payment_status?->value ?? '-' }}
                            @if ($order->getAttribute('delivery_code')) · Kod: {{ $order->getAttribute('delivery_code') }} @endif
                        </p>
                        <p class="pos-muted">Kuryer: {{ $order->courier?->user?->name ?? 'biriktirilmagan' }}</p>
                    </div>
                </div>

                {{-- Xodim: ruxsat etilgan keyingi holatlar --}}
                <h3 class="pos-h2" style="font-size:1rem">Xodim nomidan</h3>
                <div style="display:flex;flex-wrap:wrap;gap:.4rem;margin-bottom:1rem">
                    @forelse ($this->staffTargets as $to)
                        <button type="button" class="pos-btn {{ $to->value === 'cancelled' ? 'pos-btn-ghost' : 'pos-btn-blue' }}"
                            wire:click="moveTo('{{ $to->value }}')"
                            @if ($to->value === 'cancelled') wire:confirm="Buyurtma bekor qilinadi, tovar omborga qaytadi. Davom etamizmi?" @endif>
                            {{ $to->label() }}
                        </button>
                    @empty
                        <span class="pos-muted">Xodim tugmalari yo'q (kuryer yoki kassa qadami kerak).</span>
                    @endforelse
                </div>

                {{-- Kuryer --}}
                <h3 class="pos-h2" style="font-size:1rem">Kuryer</h3>
                <div style="display:flex;flex-wrap:wrap;gap:.4rem;align-items:center;margin-bottom:.6rem">
                    <select class="pos-search" wire:model.live="courierId" style="min-width:14rem">
                        <option value="">Kuryerni tanlang</option>
                        @foreach ($this->couriers as $courier)
                            <option value="{{ $courier->id }}">
                                {{ $courier->user?->name ?? '#'.$courier->id }}
                                ({{ $courier->on_shift ? ($courier->on_pause ? 'pauzada' : 'smenada') : 'smenada emas' }})
                            </option>
                        @endforeach
                    </select>
                    <button type="button" class="pos-btn pos-btn-green" wire:click="startShift">Smenaga qo'yish</button>
                    <button type="button" class="pos-btn pos-btn-ghost" wire:click="endShift" wire:confirm="Kuryer smenasi tugatiladi. Davom etamizmi?">Smenani tugatish</button>
                </div>

                <div style="display:flex;flex-wrap:wrap;gap:.4rem;margin-bottom:1rem">
                    @if ($order->status === \App\Enums\OrderStatus::Ready && $order->courier_id === null)
                        <button type="button" class="pos-btn pos-btn-green" wire:click="takeOrder">Kuryer oladi</button>
                    @endif

                    @if (app(\App\Services\OrderAssignmentService::class)->canAssign($order))
                        <button type="button" class="pos-btn pos-btn-blue" wire:click="assignCourier">Kuryer biriktirish</button>
                    @endif

                    @if (app(\App\Services\OrderAssignmentService::class)->canUnassign($order))
                        <button type="button" class="pos-btn pos-btn-ghost" wire:click="unassignCourier" wire:confirm="Kuryer olib tashlanadi. Davom etamizmi?">Kuryerni olib tashlash</button>
                    @endif

                    @if ($order->courier_id !== null && $order->status === \App\Enums\OrderStatus::Assigned)
                        <button type="button" class="pos-btn pos-btn-green" wire:click="advanceOrder">Yo'lga chiqdi</button>
                    @endif

                    @if ($order->courier_id !== null && $order->status === \App\Enums\OrderStatus::OnTheWay)
                        <button type="button" class="pos-btn pos-btn-green" wire:click="advanceOrder">Yetib keldi</button>
                    @endif

                    @if ($order->courier_id !== null && $order->status === \App\Enums\OrderStatus::Arrived)
                        <button type="button" class="pos-btn pos-btn-green" wire:click="collectCash">Pul olindi (topshirdi)</button>
                    @endif
                </div>

                @if ($order->courier_id !== null && in_array($order->status, [\App\Enums\OrderStatus::OnTheWay, \App\Enums\OrderStatus::Arrived], true))
                    <div style="display:flex;flex-wrap:wrap;gap:.4rem;align-items:center;margin-bottom:1rem">
                        <select class="pos-search" wire:model="failReason" style="min-width:12rem">
                            @foreach ($this->failReasons() as $reason)
                                <option value="{{ $reason }}">{{ __('courier.failed.'.$reason) }}</option>
                            @endforeach
                        </select>
                        <button type="button" class="pos-btn pos-btn-ghost" wire:click="failOrder" wire:confirm="Buyurtma 'Yetkazilmadi' deb belgilanadi. Davom etamizmi?">Yetkazilmadi</button>
                    </div>
                @endif

                {{-- Kassa --}}
                @if (app(\App\Services\CashierService::class)->canConfirm($order))
                    <h3 class="pos-h2" style="font-size:1rem">Kassa</h3>
                    <div style="margin-bottom:1rem">
                        <button type="button" class="pos-btn pos-btn-green" wire:click="confirmPayment" wire:confirm="Pul olinganini tasdiqlaysizmi? Buyurtma yakunlanadi.">Summani tasdiqlash</button>
                    </div>
                @endif

                {{-- O'tkazib yuborish --}}
                @if (count($this->forceTargets) > 0)
                    <h3 class="pos-h2" style="font-size:1rem">Ketma-ketlikni o'tkazib yuborish</h3>
                    <div style="display:flex;flex-wrap:wrap;gap:.4rem;align-items:center">
                        <select class="pos-search" wire:model="forceTo" style="min-width:12rem">
                            <option value="">Holatni tanlang</option>
                            @foreach ($this->forceTargets as $to)
                                <option value="{{ $to->value }}">{{ $to->label() }}</option>
                            @endforeach
                        </select>
                        <button type="button" class="pos-btn pos-btn-ghost" wire:click="forceMove" wire:confirm="Ketma-ketlik o'tkazib yuboriladi. Davom etamizmi?">Majburan o'tkazish</button>
                    </div>
                    <p class="pos-muted">Faqat test uchun: yakuniy holatdan chiqib bo'lmaydi, topshirilganni bekor qilib bo'lmaydi.</p>
                @endif
            </section>
        @endif
    </div>
</x-filament-panels::page>
EOF

# Menyuga qo'shish (idempotent)
PL="$(mktemp)"
cat > "$PL" <<'EOF'
use strict;
use warnings;
use File::Path qw(make_path);
use File::Copy qw(copy);
use File::Basename qw(dirname);

my $root = $ENV{ROOT};
my $bk = $ENV{BK};

my @edits = (
  ['app/Filament/AdminNavigation.php',
   qq~use App\\Filament\\Pages\\QaCenter;~,
   qq~use App\\Filament\\Pages\\QaCenter;\nuse App\\Filament\\Pages\\QaOrderConsole;~],
  ['app/Filament/AdminNavigation.php',
   qq~                QaCenter::class,\n~,
   qq~                QaCenter::class,\n                QaOrderConsole::class,\n~],
);

my %done;
for my $e (@edits) {
  my ($file, $old, $new) = @$e;
  my $path = "$root/$file";
  die "Fayl yo'q: $file\n" unless -f $path;
  open(my $in, '<:raw', $path) or die "O'qib bo'lmadi: $file\n";
  my $txt = do { local $/; <$in> };
  close $in;
  next if index($txt, $new) >= 0;
  die "Anchor topilmadi: $file => $old\n" if index($txt, $old) < 0;
  unless ($done{$file}++) {
    make_path("$bk/" . dirname($file));
    copy($path, "$bk/$file");
  }
  my $pos = index($txt, $old);
  substr($txt, $pos, length($old), $new);
  open(my $out, '>:raw', $path) or die "Yozib bo'lmadi: $file\n";
  print $out $txt;
  close $out;
}
print "Menyuga QA buyurtma konsoli qo'shildi.\n";
EOF
ROOT="$ROOT" BK="$BK" perl "$PL"
rm -f "$PL"

cat > "$ROOT/tests/Feature/QaOrderConsoleTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Pages\QaOrderConsole;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class QaOrderConsoleTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['qa.enabled' => true]);
    }

    private function order(OrderStatus $status, array $extra = []): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '12.00',
            'cash_due' => '12.00',
        ] + $extra);
    }

    private function courierOf(User $user): Courier
    {
        return Courier::query()->where('user_id', $user->id)->firstOrFail();
    }

    public function test_admin_opens_the_console_and_sees_orders(): void
    {
        $this->order(OrderStatus::Pending);

        $this->actingAs(User::factory()->admin()->create())->get('/admin/qa-orders')
            ->assertOk()
            ->assertSee('Ali');
    }

    public function test_console_is_closed_for_non_admins_and_when_disabled(): void
    {
        $operator = User::factory()->create();
        $operator->forceFill(['role' => 'operator'])->save();

        $this->actingAs($operator)->get('/admin/qa-orders')->assertForbidden();

        config(['qa.enabled' => false]);
        $this->actingAs(User::factory()->admin()->create())->get('/admin/qa-orders')->assertForbidden();
    }

    public function test_staff_buttons_follow_the_state_machine(): void
    {
        $order = $this->order(OrderStatus::Pending);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $order->id)
            ->call('moveTo', 'confirmed');

        $this->assertSame(OrderStatus::Confirmed, $order->refresh()->status);

        // Ruxsat etilmagan o'tish: holat o'zgarmaydi
        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $order->id)
            ->call('moveTo', 'delivered');

        $this->assertSame(OrderStatus::Confirmed, $order->refresh()->status);
    }

    public function test_force_move_skips_the_sequence_but_not_final_states(): void
    {
        $order = $this->order(OrderStatus::Pending);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $order->id)
            ->set('forceTo', 'ready')
            ->call('forceMove');

        $this->assertSame(OrderStatus::Ready, $order->refresh()->status);

        $done = $this->order(OrderStatus::Completed);

        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $done->id)
            ->set('forceTo', 'ready')
            ->call('forceMove');

        $this->assertSame(OrderStatus::Completed, $done->refresh()->status);
    }

    public function test_full_journey_from_ready_to_completed(): void
    {
        $courierUser = $this->makeCourier(onShift: true);
        $courier = $this->courierOf($courierUser);
        $order = $this->order(OrderStatus::Ready);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $order->id)
            ->set('courierId', $courier->id)
            ->call('takeOrder')
            ->call('advanceOrder')
            ->call('advanceOrder')
            ->call('collectCash')
            ->call('confirmPayment');

        $order->refresh();
        $this->assertSame(OrderStatus::Completed, $order->status);
        $this->assertSame($courier->id, (int) $order->courier_id);
        $this->assertSame(PaymentStatus::Confirmed, $order->payment_status);
    }

    public function test_assign_and_unassign_through_the_console(): void
    {
        $courierUser = $this->makeCourier(onShift: true);
        $courier = $this->courierOf($courierUser);
        $order = $this->order(OrderStatus::Ready);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $order->id)
            ->set('courierId', $courier->id)
            ->call('assignCourier');

        $this->assertSame($courier->id, (int) $order->refresh()->courier_id);

        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $order->id)
            ->call('unassignCourier');

        $this->assertNull($order->refresh()->courier_id);
    }

    public function test_courier_cannot_take_without_an_open_shift(): void
    {
        $courierUser = $this->makeCourier();
        $courier = $this->courierOf($courierUser);
        $order = $this->order(OrderStatus::Ready);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $order->id)
            ->set('courierId', $courier->id)
            ->call('takeOrder');

        $this->assertSame(OrderStatus::Ready, $order->refresh()->status);

        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $order->id)
            ->set('courierId', $courier->id)
            ->call('startShift')
            ->call('takeOrder');

        $this->assertSame(OrderStatus::Assigned, $order->refresh()->status);
    }

    public function test_fail_marks_the_order_as_not_delivered(): void
    {
        $courierUser = $this->makeCourier(onShift: true);
        $courier = $this->courierOf($courierUser);
        $order = $this->order(OrderStatus::OnTheWay, ['courier_id' => $courier->id]);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(QaOrderConsole::class)
            ->call('selectOrder', $order->id)
            ->set('failReason', 'no_answer')
            ->call('failOrder');

        $this->assertSame(OrderStatus::Failed, $order->refresh()->status);
    }
}
EOF

echo
echo "FAZA 1, sessiya C tayyor. Yurgizing:"
echo "  ./vendor/bin/sail artisan view:clear"
echo "  ./vendor/bin/sail artisan test --filter=QaOrderConsoleTest"
echo "  ./vendor/bin/sail artisan test --filter=AdminPanel"
echo "Qo'lda: .env da QA_MODE=true, admin panel -> Sozlamalar -> QA buyurtma konsoli (/admin/qa-orders)."
