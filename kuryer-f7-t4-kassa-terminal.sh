#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
if [ ! -f "$ROOT/app/Services/ShiftSettlement.php" ]; then echo "Avval T7.1 va T7.2 skriptlarini ishga tushiring"; exit 1; fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
bk() { mkdir -p "$ROOT/$(dirname "$1")"; if [ -f "$ROOT/$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$ROOT/$1" "$BK/$1"; fi; }

bk app/Services/CourierBalances.php
cat > "$ROOT/app/Services/CourierBalances.php" <<'EOF'
<?php

namespace App\Services;

use App\Enums\CourierTransactionType as Type;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Support\LocalDay;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** Kassa oynasi va hisob sahifalari uchun jamlangan raqamlar (so'rovlar soni kuryerlar soniga bog'liq emas). */
class CourierBalances
{
    public function __construct(private CourierLedger $ledger, private ShiftSettlement $settlement) {}

    /**
     * @param  iterable<int, Courier|int>  $couriers
     * @return array<int, array{debt: string, balance: string, today: string}>
     */
    public function forCouriers(iterable $couriers): array
    {
        $ids = collect($couriers)->map(fn ($courier): int => $courier instanceof Courier ? (int) $courier->getKey() : (int) $courier)->unique()->values()->all();

        if ($ids === []) {
            return [];
        }

        $debt = array_fill_keys($ids, 0);
        $balance = array_fill_keys($ids, 0);
        $today = array_fill_keys($ids, 0);

        foreach ($this->grouped($ids) as $row) {
            $cents = Money::cents($row->total);
            if (in_array($row->type, Type::cashValues(), true)) {
                $debt[$row->courier_id] += $cents;
            } else {
                $balance[$row->courier_id] += $cents;
            }
        }

        [$from, $to] = LocalDay::range();
        foreach ($this->grouped($ids, [Type::Earning->value, Type::Bonus->value, Type::Penalty->value], $from, $to) as $row) {
            $today[$row->courier_id] += Money::cents($row->total);
        }

        $out = [];
        foreach ($ids as $id) {
            $out[$id] = [
                'debt' => Money::format($debt[$id]),
                'balance' => Money::format($balance[$id]),
                'today' => Money::format($today[$id]),
            ];
        }

        return $out;
    }

    /**
     * Kassa terminali tepasidagi kartalar.
     *
     * @return array{cash_today: string, awaiting_count: int, awaiting_sum: string, earned_today: string, debt: string, on_shift: int, couriers: int, to_settle: int}
     */
    public function cashierStats(): array
    {
        [$from, $to] = LocalDay::range();

        $handedToday = Money::cents(
            DB::table('courier_transactions')->where('type', Type::Handover->value)->whereBetween('created_at', [$from, $to])->sum('amount'),
        );
        $earnedToday = Money::cents(
            DB::table('courier_transactions')
                ->whereIn('type', [Type::Earning->value, Type::Bonus->value, Type::Penalty->value])
                ->whereBetween('created_at', [$from, $to])
                ->sum('amount'),
        );

        $awaiting = Order::query()
            ->where('status', OrderStatus::Delivered->value)
            ->where('payment_status', PaymentStatus::Collected->value);

        return [
            'cash_today' => Money::format(abs($handedToday)),
            'awaiting_count' => (clone $awaiting)->count(),
            'awaiting_sum' => Money::format(Money::cents((clone $awaiting)->sum('collected_amount'))),
            'earned_today' => Money::format($earnedToday),
            'debt' => $this->ledger->totalDebt(),
            'on_shift' => Courier::query()->active()->where('on_shift', true)->count(),
            'couriers' => Courier::query()->active()->count(),
            'to_settle' => $this->settlement->pending()->count(),
        ];
    }

    /**
     * @param  list<int>  $ids
     * @param  list<string>|null  $types
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function grouped(array $ids, ?array $types = null, $from = null, $to = null)
    {
        $query = DB::table('courier_transactions')
            ->select('courier_id', 'type', DB::raw('SUM(amount) as total'))
            ->whereIn('courier_id', $ids)
            ->groupBy('courier_id', 'type');

        if ($types !== null) {
            $query->whereIn('type', $types);
        }

        if ($from !== null && $to !== null) {
            $query->whereBetween('created_at', [$from, $to]);
        }

        return $query->get();
    }
}
EOF

bk app/Filament/Pages/Concerns/ManagesCourierMoney.php
cat > "$ROOT/app/Filament/Pages/Concerns/ManagesCourierMoney.php" <<'EOF'
<?php

namespace App\Filament\Pages\Concerns;

use App\Enums\CourierTransactionType as Type;
use App\Models\Courier;
use App\Models\CourierShift;
use App\Services\CourierLedger;
use App\Services\ShiftSettlement;
use App\Support\Staff;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Pul amallari (modal oynalar): kassaga topshirish va smena qabuli (admin, moderator);
 * bonus, jarima, to'lov va tuzatish (faqat admin; sabab majburiy). Kassa terminali va Kuryer hisobi sahifalari uchun umumiy.
 */
trait ManagesCourierMoney
{
    public function handoverAction(): Action
    {
        return Action::make('handover')
            ->label('Kassaga topshirdi')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('success')
            ->modalHeading(fn (array $arguments): string => 'Naqd topshirildi: '.$this->courierName($arguments))
            ->modalDescription("Kuryer kassaga topshirgan summani kiriting. Qarz shu summaga kamayadi.")
            ->fillForm(function (array $arguments): array {
                $debt = app(CourierLedger::class)->cashDebt($this->courierFrom($arguments));

                return ['amount' => (float) $debt > 0 ? $debt : null];
            })
            ->schema([
                TextInput::make('amount')->label('Topshirilgan summa')->numeric()->minValue(0.01)->required(),
                TextInput::make('note')->label('Izoh')->maxLength(200),
            ])
            ->action(function (array $arguments, array $data): void {
                abort_unless($this->canHandle(), 403);

                $this->runMoney(
                    fn () => app(CourierLedger::class)->record($this->courierFrom($arguments), Type::Handover, (string) $data['amount'], $data['note'] ?? null, auth()->user()),
                    'Kassaga topshirish yozildi',
                );
            });
    }

    public function settleAction(): Action
    {
        return Action::make('settle')
            ->label('Smenani qabul qilish')
            ->icon('heroicon-o-clipboard-document-check')
            ->color('primary')
            ->modalHeading('Smenani qabul qilish')
            ->modalDescription("Kuryer topshirgan naqdni kiriting. Yig'ilgandan kam bo'lsa farq sababini yozing: farq kuryer qarzida qoladi.")
            ->fillForm(fn (array $arguments): array => [
                'amount' => (string) CourierShift::query()->whereKey((int) ($arguments['shift'] ?? 0))->value('cash_collected'),
            ])
            ->schema([
                TextInput::make('amount')->label('Topshirilgan summa')->numeric()->minValue(0)->required(),
                TextInput::make('note')->label('Farq sababi / izoh')->maxLength(200),
            ])
            ->action(function (array $arguments, array $data): void {
                abort_unless($this->canHandle(), 403);

                $shift = CourierShift::query()->findOrFail((int) ($arguments['shift'] ?? 0));
                $this->runMoney(
                    fn () => app(ShiftSettlement::class)->settle($shift, (string) $data['amount'], auth()->user(), $data['note'] ?? null),
                    'Smena qabul qilindi',
                );
            });
    }

    public function bonusAction(): Action
    {
        return $this->adminAction('bonus', 'Bonus', 'heroicon-o-gift', 'success', Type::Bonus);
    }

    public function penaltyAction(): Action
    {
        return $this->adminAction('penalty', 'Jarima', 'heroicon-o-exclamation-triangle', 'danger', Type::Penalty);
    }

    public function payoutAction(): Action
    {
        return $this->adminAction('payout', "Ish haqi to'lovi", 'heroicon-o-banknotes', 'warning', Type::Payout);
    }

    public function adjustmentAction(): Action
    {
        return $this->adminAction('adjustment', 'Qarzni tuzatish', 'heroicon-o-adjustments-horizontal', 'gray', Type::Adjustment);
    }

    private function adminAction(string $name, string $label, string $icon, string $color, Type $type): Action
    {
        $signed = $type === Type::Adjustment;

        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color($color)
            ->modalHeading(fn (array $arguments): string => $label.': '.$this->courierName($arguments))
            ->modalDescription($signed ? "Musbat summa qarzni oshiradi, manfiy kamaytiradi." : null)
            ->fillForm(function (array $arguments) use ($type): array {
                if ($type !== Type::Payout) {
                    return [];
                }

                $balance = app(CourierLedger::class)->earningsBalance($this->courierFrom($arguments));

                return ['amount' => (float) $balance > 0 ? $balance : null];
            })
            ->schema([
                $signed
                    ? TextInput::make('amount')->label('Summa (+/-)')->numeric()->required()
                    : TextInput::make('amount')->label('Summa')->numeric()->minValue(0.01)->required(),
                TextInput::make('note')->label('Sabab')->required()->maxLength(200),
            ])
            ->action(function (array $arguments, array $data) use ($type, $label): void {
                abort_unless(Staff::isAdmin(auth()->user()) && auth()->user()->is_active, 403);

                $this->runMoney(
                    fn () => app(CourierLedger::class)->record($this->courierFrom($arguments), $type, (string) $data['amount'], $data['note'] ?? null, auth()->user()),
                    $label.' yozildi',
                );
            });
    }

    protected function canHandle(): bool
    {
        $user = auth()->user();

        return Staff::isModerator($user) && (bool) $user?->is_active;
    }

    /** @param  array<string, mixed>  $arguments */
    protected function courierFrom(array $arguments): Courier
    {
        return Courier::withTrashed()->findOrFail((int) ($arguments['courier'] ?? 0));
    }

    /** @param  array<string, mixed>  $arguments */
    protected function courierName(array $arguments): string
    {
        $courier = Courier::withTrashed()->with('user:id,name')->find((int) ($arguments['courier'] ?? 0));

        return $courier?->user?->name ?? ('#'.($arguments['courier'] ?? '?'));
    }

    protected function runMoney(callable $callback, string $success): void
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            Notification::make()->title((string) collect($e->errors())->flatten()->first())->danger()->send();

            return;
        }

        if (method_exists($this, 'afterMoney')) {
            $this->afterMoney();
        }

        Notification::make()->title($success)->success()->send();
    }
}
EOF

bk app/Filament/Pages/Concerns/ConfirmsCashierPayment.php
cat > "$ROOT/app/Filament/Pages/Concerns/ConfirmsCashierPayment.php" <<'EOF'
<?php

namespace App\Filament\Pages\Concerns;

use App\Models\Order;
use App\Services\CashierService;
use Filament\Actions\Action;

/** "Summani tasdiqlash": kuryer "pul olindi" bosgandan keyin kassir tasdiqlaydi. */
trait ConfirmsCashierPayment
{
    public function confirmAction(): Action
    {
        return Action::make('confirm')
            ->label('Tasdiqlash')
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading('Pul olinganini tasdiqlaysizmi?')
            ->modalDescription("Buyurtma yakunlanadi, summa kuryer qarziga, yetkazish haqi kuryer hisobiga yoziladi.")
            ->action(function (array $arguments): void {
                abort_unless($this->canHandle(), 403);

                $order = Order::query()->findOrFail((int) ($arguments['order'] ?? 0));
                $this->runMoney(fn () => app(CashierService::class)->confirm($order, auth()->user()), 'Tasdiqlandi');
            });
    }
}
EOF

bk app/Filament/Pages/Concerns/HandlesCashierActions.php
cat > "$ROOT/app/Filament/Pages/Concerns/HandlesCashierActions.php" <<'EOF'
<?php

namespace App\Filament\Pages\Concerns;

use App\Filament\Resources\Orders\Actions\CourierAssignActions;
use App\Models\Courier;
use App\Models\Order;
use App\Services\OrderAssignmentService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

/** Karta tugmalari: kuryer biriktirish (smenadagi kuryerlar orasidan). */
trait HandlesCashierActions
{
    public function assignAction(): Action
    {
        return Action::make('assign')
            ->label('Kuryer biriktirish')
            ->icon('heroicon-o-truck')
            ->color('primary')
            ->modalHeading(fn (array $arguments): string => 'Kuryer: '.($this->orderNumber($arguments)))
            ->schema([
                Select::make('courier_id')
                    ->label('Smenadagi kuryer')
                    ->options(fn (): array => CourierAssignActions::courierOptions())
                    ->required(),
                TextInput::make('reason')->label('Sabab (almashtirishda majburiy)')->maxLength(200),
            ])
            ->action(function (array $arguments, array $data): void {
                abort_unless(auth()->user()?->can('assignCourier', Order::class), 403);

                $order = Order::query()->findOrFail((int) ($arguments['order'] ?? 0));
                $courier = Courier::query()->findOrFail((int) $data['courier_id']);

                $this->runMoney(
                    fn () => app(OrderAssignmentService::class)->assign($order, $courier, auth()->user(), $data['reason'] ?? null),
                    'Kuryer biriktirildi',
                );
            });
    }

    /** @param  array<string, mixed>  $arguments */
    protected function orderNumber(array $arguments): string
    {
        $order = Order::query()->find((int) ($arguments['order'] ?? 0));

        return $order?->number ?? '';
    }
}
EOF

bk app/Filament/Pages/Concerns/FiltersCashierOrders.php
cat > "$ROOT/app/Filament/Pages/Concerns/FiltersCashierOrders.php" <<'EOF'
<?php

namespace App\Filament\Pages\Concerns;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Builder;

/** Kassa ro'yxati: tab (faol / tasdiq kutmoqda / yangi) va qidiruv (raqam, ism, telefon). */
trait FiltersCashierOrders
{
    public string $tab = 'active';

    public string $search = '';

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['active', 'awaiting', 'new'], true) ? $tab : 'active';
    }

    protected function applyFilters(Builder $query): void
    {
        match ($this->tab) {
            'awaiting' => $query
                ->where('status', OrderStatus::Delivered->value)
                ->where('payment_status', PaymentStatus::Collected->value),
            'new' => $query->where('status', OrderStatus::Pending->value),
            default => $query->whereNotIn('status', [OrderStatus::Completed->value, OrderStatus::Cancelled->value]),
        };

        $term = trim($this->search);
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $digits = preg_replace('/\D+/', '', $term) ?? '';

            $query->where(function (Builder $inner) use ($like, $digits): void {
                $inner->where('customer_name', 'like', $like)->orWhere('phone', 'like', $like);

                if ($digits !== '') {
                    $inner->orWhere('phone', 'like', '%'.$digits.'%');

                    if (strlen($digits) <= 9) {
                        $inner->orWhere('id', (int) $digits);
                    }
                }
            });
        }

        $query->latest('id');
    }
}
EOF

bk app/Filament/Pages/Cashier.php
cat > "$ROOT/app/Filament/Pages/Cashier.php" <<'EOF'
<?php

namespace App\Filament\Pages;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Pages\Concerns\ConfirmsCashierPayment;
use App\Filament\Pages\Concerns\FiltersCashierOrders;
use App\Filament\Pages\Concerns\HandlesCashierActions;
use App\Filament\Pages\Concerns\ManagesCourierMoney;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Courier;
use App\Models\Order;
use App\Services\CourierBalances;
use App\Services\CourierLedger;
use App\Services\ShiftSettlement;
use App\Support\Staff;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Livewire\Attributes\Computed;

/** Kassa terminali: ko'rsatkichlar, kuryerlar stoykasi, buyurtmalar va jonli lenta. Admin va moderator. */
class Cashier extends Page
{
    use ConfirmsCashierPayment;
    use FiltersCashierOrders;
    use HandlesCashierActions;
    use ManagesCourierMoney;

    private const LIMIT = 60;

    private const RECENT_LIMIT = 15;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Kassa terminali';

    protected static ?string $title = 'Kassa terminali';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'cashier';

    protected string $view = 'filament.pages.cashier';

    /** Oxirgi ko'rilgan eng katta buyurtma ID: undan kattasi paydo bo'lsa belgi va tovush chiqadi. */
    public int $lastSeenId = 0;

    /** @var list<int> */
    public array $freshIds = [];

    /** Kuryerlar stoykasi tabi: shift (smenada) | debt (qarzdorlar) | settle (smena qabuli). */
    public string $stand = 'shift';

    public static function canAccess(): bool
    {
        return Staff::isModerator(auth()->user()) && (bool) auth()->user()?->is_active;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Order::query()->where('status', OrderStatus::Pending->value)->count();

        return $count > 0 ? (string) $count : null;
    }

    public function mount(): void
    {
        $this->lastSeenId = (int) Order::query()->max('id');
    }

    /** wire:poll chaqiradi. */
    public function refreshOrders(): void
    {
        $ids = Order::query()->where('id', '>', $this->lastSeenId)->orderBy('id')->limit(50)->pluck('id')
            ->map(fn ($id): int => (int) $id)->all();

        if ($ids !== []) {
            $this->lastSeenId = max($ids);
            $this->freshIds = array_slice(array_merge($this->freshIds, $ids), -50);
            $this->dispatch('cashier-new-orders', count: count($ids));
        }

        $this->forgetOrders();
    }

    public function markSeen(int $id): void
    {
        $this->freshIds = array_values(array_filter($this->freshIds, fn ($fresh): bool => (int) $fresh !== $id));
    }

    public function setStand(string $stand): void
    {
        $this->stand = in_array($stand, ['shift', 'debt', 'settle'], true) ? $stand : 'shift';
    }

    #[Computed]
    public function orders(): Collection
    {
        $query = Order::query()->with(['courier.user:id,name', 'items.variant:id,product_id']);
        $this->applyFilters($query);

        return $query->limit(self::LIMIT)->get();
    }

    #[Computed]
    public function recent(): Collection
    {
        return Order::query()->latest('id')->limit(self::RECENT_LIMIT)->get();
    }

    /** @return array{pending: int, waiting: int, active: int} */
    #[Computed]
    public function counts(): array
    {
        $final = [OrderStatus::Completed->value, OrderStatus::Cancelled->value];

        return [
            'pending' => Order::query()->where('status', OrderStatus::Pending->value)->count(),
            'waiting' => Order::query()
                ->whereNotIn('status', $final)
                ->where('payment_status', PaymentStatus::Collected->value)
                ->count(),
            'active' => Order::query()->whereNotIn('status', $final)->count(),
        ];
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function stats(): array
    {
        return app(CourierBalances::class)->cashierStats();
    }

    /** Stoyka qatorlari: har qatorda courier, debt va (settle tabida) shift. @return SupportCollection<int, array<string, mixed>> */
    #[Computed]
    public function standRows(): SupportCollection
    {
        if ($this->stand === 'debt') {
            return app(CourierLedger::class)->debtors()->map(fn (array $row): array => $row + ['shift' => null]);
        }

        if ($this->stand === 'settle') {
            $shifts = app(ShiftSettlement::class)->pending();
            $balances = app(CourierBalances::class)->forCouriers($shifts->pluck('courier_id'));

            return $shifts->filter(fn ($shift): bool => $shift->courier !== null)->values()->map(fn ($shift): array => [
                'courier' => $shift->courier,
                'debt' => $balances[$shift->courier_id]['debt'] ?? '0.00',
                'shift' => $shift,
            ]);
        }

        $couriers = Courier::query()->active()->where('on_shift', true)->with('user:id,name')->get();
        $balances = app(CourierBalances::class)->forCouriers($couriers);

        return $couriers->map(fn (Courier $courier): array => [
            'courier' => $courier,
            'debt' => $balances[$courier->id]['debt'] ?? '0.00',
            'shift' => null,
        ]);
    }

    /** Order 360 sahifasi bo'lsa o'sha, bo'lmasa oddiy tahrirlash sahifasi. */
    public function orderUrl(Order $order): string
    {
        $page = array_key_exists('360', OrderResource::getPages()) ? '360' : 'edit';

        return OrderResource::getUrl($page, ['record' => $order]);
    }

    protected function afterMoney(): void
    {
        $this->forgetOrders();
    }

    protected function forgetOrders(): void
    {
        unset($this->orders, $this->recent, $this->counts, $this->stats, $this->standRows);
    }
}
EOF

bk resources/views/filament/cashier/card.blade.php
cat > "$ROOT/resources/views/filament/cashier/card.blade.php" <<'EOF'
@php
    $canConfirm = app(\App\Services\CashierService::class)->canConfirm($order);
    $canAssign = auth()->user()?->can('assignCourier', \App\Models\Order::class) && app(\App\Services\OrderAssignmentService::class)->canAssign($order);
    $color = $order->status->getColor();
@endphp
<div class="pos-order pos-tone-{{ $color }} {{ $fresh ? 'is-fresh' : '' }}" wire:key="order-{{ $order->id }}" @if ($fresh) wire:mouseenter="markSeen({{ $order->id }})" @endif>
    <div class="pos-order-head">
        <a href="{{ $this->orderUrl($order) }}" class="pos-order-no">{{ $order->number }}</a>
        <span class="pos-order-badges">
            @if ($fresh) <x-filament::badge color="danger" size="sm">Yangi</x-filament::badge> @endif
            <x-filament::badge :color="$color" size="sm">{{ $order->status->getLabel() }}</x-filament::badge>
        </span>
    </div>

    <div class="pos-order-line">
        <span>{{ $order->customer_name }}</span>
        @if ($order->phone) <a href="tel:{{ $order->phone }}" class="pos-muted">{{ $order->phone }}</a> @endif
    </div>

    <div class="pos-order-line pos-muted">
        <span>{{ $order->courier?->user?->name ?? "Kuryer yo'q" }}</span>
        <span>{{ $order->created_at?->copy()->timezone(\App\Support\LocalDay::timezone())->format('H:i') }}</span>
    </div>

    <div class="pos-order-ids">
        @foreach ($order->items as $item)
            <span class="pos-id" title="{{ $item->product_name }} / {{ $item->variant_name }}">
                P{{ $item->variant?->product_id ?? '?' }}·V{{ $item->product_variant_id ?? '?' }} ×{{ rtrim(rtrim((string) $item->quantity, '0'), '.') }}
            </span>
        @endforeach
    </div>

    <div class="pos-order-sum">
        <strong>{{ \App\Support\CourierText::money($order->total_price) }}</strong>
        @if ($order->payment_status === \App\Enums\PaymentStatus::Collected)
            <x-filament::badge color="warning" size="sm">Kuryerda: {{ \App\Support\CourierText::money($order->collected_amount) }}</x-filament::badge>
        @elseif ($order->payment_status === \App\Enums\PaymentStatus::Confirmed)
            <x-filament::badge color="success" size="sm">Tasdiqlangan</x-filament::badge>
        @endif
    </div>

    <div class="pos-order-actions">
        @if ($canConfirm)
            <button type="button" class="pos-btn pos-btn-green" wire:click="mountAction('confirm', { order: {{ $order->id }} })">✓ Tasdiqlash</button>
        @endif
        @if ($canAssign)
            <button type="button" class="pos-btn pos-btn-blue" wire:click="mountAction('assign', { order: {{ $order->id }} })">
                {{ $order->courier_id ? 'Kuryerni almashtirish' : 'Kuryer biriktirish' }}
            </button>
        @endif
        <a href="{{ $this->orderUrl($order) }}" class="pos-btn pos-btn-ghost">Ko'rish</a>
    </div>
</div>
EOF

bk resources/views/filament/pages/cashier.blade.php
cat > "$ROOT/resources/views/filament/pages/cashier.blade.php" <<'EOF'
<x-filament-panels::page>
    @include('filament.partials.pos-styles')

    @php
        $stats = $this->stats;
        $money = fn ($value) => \App\Support\CourierText::money($value);
        $suffix = (string) config('courier.currency_suffix');
    @endphp

    <div
        class="pos"
        x-data="{
            sound: false,
            audio: null,
            enable() {
                this.audio = new (window.AudioContext || window.webkitAudioContext)();
                this.sound = true;
                this.beep();
            },
            beep() {
                if (! this.sound || ! this.audio) return;
                const tone = this.audio.createOscillator();
                const volume = this.audio.createGain();
                tone.frequency.value = 880;
                volume.gain.value = 0.15;
                tone.connect(volume);
                volume.connect(this.audio.destination);
                tone.start();
                tone.stop(this.audio.currentTime + 0.35);
            },
        }"
        x-on:cashier-new-orders.window="beep()"
        wire:poll.10s="refreshOrders"
    >
        <div class="pos-stats">
            <div class="pos-stat" style="--tone: #34d399">
                <span class="ico"><x-filament::icon icon="heroicon-o-banknotes" class="h-6 w-6" /></span>
                <div><small>Kassadagi naqd (bugun)</small><b>{{ $money($stats['cash_today']) }}</b></div>
            </div>
            <div class="pos-stat" style="--tone: #6366f1">
                <span class="ico"><x-filament::icon icon="heroicon-o-check-badge" class="h-6 w-6" /></span>
                <div><small>Tasdiq kutmoqda ({{ $stats['awaiting_count'] }})</small><b>{{ $money($stats['awaiting_sum']) }}</b></div>
            </div>
            <div class="pos-stat" style="--tone: #2dd4bf">
                <span class="ico"><x-filament::icon icon="heroicon-o-truck" class="h-6 w-6" /></span>
                <div><small>Kuryer haqi (bugun)</small><b>{{ $money($stats['earned_today']) }}</b></div>
            </div>
            <div class="pos-stat" style="--tone: #fb7185">
                <span class="ico"><x-filament::icon icon="heroicon-o-clock" class="h-6 w-6" /></span>
                <div><small style="color: #fb7185">Kuryerlar qarzi</small><b style="color: #fb7185">{{ $money($stats['debt']) }}</b></div>
            </div>
            <div class="pos-stat pos-stat-status">
                <div class="pos-status-row">
                    <span class="pos-muted">Smenadagi kuryerlar</span>
                    <span class="pos-chip {{ $stats['on_shift'] > 0 ? 'pos-chip-green' : 'pos-chip-amber' }}">
                        {{ $stats['on_shift'] }} / {{ $stats['couriers'] }}
                    </span>
                </div>
                <button type="button" class="pos-btn pos-btn-green pos-btn-wide" wire:click="setStand('settle')">
                    Smena qabuli{{ $stats['to_settle'] > 0 ? ' ('.$stats['to_settle'].')' : '' }}
                </button>
            </div>
        </div>

        <div class="pos-layout">
            <div class="pos-main">
                <section class="pos-panel">
                    <div class="pos-panel-head">
                        <div>
                            <h2 class="pos-h2">Kuryerlar stoykasi</h2>
                            <p class="pos-muted">
                                <b class="pos-red">«Kassaga topshirdi»</b> kuryer naqd pulni olib kelganda,
                                <b class="pos-green">«Smena qabuli»</b> kuryer smenani yopganda bosiladi.
                            </p>
                        </div>
                        <div class="pos-tools">
                            <button type="button" class="pos-btn pos-btn-ghost" x-show="! sound" x-on:click="enable()">🔔 Tovushni yoqish</button>
                            <span x-show="sound" style="display: none" class="pos-chip pos-chip-green">🔔 Tovush yoqilgan</span>
                        </div>
                    </div>

                    <div class="pos-tabs">
                        <button type="button" wire:click="setStand('shift')" class="pos-tab {{ $stand === 'shift' ? 'on' : '' }}">
                            <i></i> Smenada <em>{{ $stats['on_shift'] }}</em>
                        </button>
                        <button type="button" wire:click="setStand('debt')" class="pos-tab {{ $stand === 'debt' ? 'on' : '' }}">
                            <i></i> Qarzdorlar
                        </button>
                        <button type="button" wire:click="setStand('settle')" class="pos-tab {{ $stand === 'settle' ? 'on' : '' }}">
                            <i></i> Smena qabuli <em>{{ $stats['to_settle'] }}</em>
                        </button>
                    </div>

                    @forelse ($this->standRows as $row)
                        @php($courier = $row['courier'])
                        <div class="pos-courier" wire:key="stand-{{ $stand }}-{{ $courier->id }}-{{ $row['shift']?->id }}">
                            <span class="pos-avatar">{{ mb_strtoupper(mb_substr($courier->user?->name ?? '?', 0, 1)) }}</span>
                            <div class="pos-courier-info">
                                <b>{{ $courier->user?->name ?? '#'.$courier->id }}</b>
                                <span class="pos-muted">
                                    {{ $courier->phone }}
                                    @if ($row['shift']) · yig'ilgan {{ $money($row['shift']->cash_collected) }} @endif
                                </span>
                            </div>
                            <div class="pos-courier-debt {{ (float) $row['debt'] > 0 ? 'pos-red' : 'pos-muted' }}">
                                <small>Qarz</small>
                                <b>{{ $money($row['debt']) }}</b>
                            </div>
                            <div class="pos-courier-actions">
                                @if ($row['shift'])
                                    <button type="button" class="pos-btn pos-btn-green" wire:click="mountAction('settle', { shift: {{ $row['shift']->id }}, courier: {{ $courier->id }} })">✓ Qabul qilish</button>
                                @else
                                    <button type="button" class="pos-btn pos-btn-green" wire:click="mountAction('handover', { courier: {{ $courier->id }} })">+ Kassaga</button>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="pos-empty">
                            @if ($stand === 'debt') Qarzdor kuryer yo'q.
                            @elseif ($stand === 'settle') Qabul kutayotgan smena yo'q.
                            @else Hozir smenada kuryer yo'q.
                            @endif
                        </div>
                    @endforelse
                </section>

                <section class="pos-panel">
                    <div class="pos-panel-head">
                        <h2 class="pos-h2">Buyurtmalar</h2>
                        <input type="search" class="pos-search" placeholder="Raqam, ism yoki telefon" wire:model.live.debounce.400ms="search">
                    </div>

                    <div class="pos-tabs">
                        <button type="button" wire:click="setTab('active')" class="pos-tab {{ $tab === 'active' ? 'on' : '' }}"><i></i> Faol <em>{{ $this->counts['active'] }}</em></button>
                        <button type="button" wire:click="setTab('awaiting')" class="pos-tab {{ $tab === 'awaiting' ? 'on' : '' }}"><i></i> Tasdiq kutmoqda <em>{{ $this->counts['waiting'] }}</em></button>
                        <button type="button" wire:click="setTab('new')" class="pos-tab {{ $tab === 'new' ? 'on' : '' }}"><i></i> Yangi <em>{{ $this->counts['pending'] }}</em></button>
                    </div>

                    <div class="pos-orders">
                        @forelse ($this->orders as $order)
                            @include('filament.cashier.card', ['order' => $order, 'fresh' => in_array($order->id, $freshIds, true)])
                        @empty
                            <div class="pos-empty">Buyurtma yo'q.</div>
                        @endforelse
                    </div>
                </section>
            </div>

            <aside class="pos-panel pos-feed">
                <div class="pos-panel-head">
                    <h2 class="pos-h2">Buyurtmalar lentasi <span class="pos-live"></span></h2>
                    <span class="pos-muted">Oxirgi: {{ $this->recent->count() }}</span>
                </div>
                @forelse ($this->recent as $order)
                    <a href="{{ $this->orderUrl($order) }}" class="pos-feed-row" wire:key="recent-{{ $order->id }}">
                        <span>
                            <b>{{ $order->number }}</b>
                            <x-filament::badge :color="$order->status->getColor()" size="sm">{{ $order->status->getLabel() }}</x-filament::badge>
                        </span>
                        <span>{{ $money($order->total_price) }}</span>
                    </a>
                @empty
                    <div class="pos-empty">Bugun buyurtma hali yo'q</div>
                @endforelse
            </aside>
        </div>
    </div>
</x-filament-panels::page>
EOF

bk resources/views/filament/partials/pos-styles.blade.php
cat > "$ROOT/resources/views/filament/partials/pos-styles.blade.php" <<'EOF'
<style>
    .pos { --pos-card: rgba(255, 255, 255, .03); --pos-line: rgba(255, 255, 255, .09); --pos-green: #34d399; --pos-red: #fb7185; --pos-blue: #6366f1; --pos-amber: #fbbf24; }
    html:not(.dark) .pos { --pos-card: rgba(0, 0, 0, .025); --pos-line: rgba(0, 0, 0, .1); }
    .pos-muted { opacity: .62; font-size: .85rem; }
    .pos-red { color: var(--pos-red); }
    .pos-green { color: var(--pos-green); }
    .pos-h2 { margin: 0; font-size: 1.25rem; font-weight: 800; }

    .pos-stats { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: .75rem; margin-bottom: 1rem; }
    .pos-stat { display: flex; align-items: center; gap: .85rem; padding: 1rem; border-radius: 1rem; border: 1px solid color-mix(in srgb, var(--tone, #888) 55%, transparent); background: color-mix(in srgb, var(--tone, #888) 7%, transparent); min-width: 0; }
    .pos-stat .ico { display: grid; place-items: center; flex: none; width: 2.9rem; height: 2.9rem; border-radius: .85rem; background: color-mix(in srgb, var(--tone, #888) 18%, transparent); color: var(--tone); }
    .pos-stat small { display: block; font-size: .68rem; letter-spacing: .08em; text-transform: uppercase; opacity: .7; }
    .pos-stat b { display: block; font-size: 1.45rem; line-height: 1.25; font-weight: 800; }
    .pos-stat-status { flex-direction: column; align-items: stretch; justify-content: center; gap: .6rem; border-color: var(--pos-line); background: var(--pos-card); }
    .pos-status-row { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }

    .pos-chip { padding: .2rem .65rem; border-radius: 999px; font-size: .8rem; font-weight: 700; }
    .pos-chip-green { background: rgba(52, 211, 153, .15); color: var(--pos-green); }
    .pos-chip-amber { background: rgba(251, 191, 36, .15); color: var(--pos-amber); }

    .pos-layout { display: grid; grid-template-columns: minmax(0, 1fr) 22rem; gap: 1rem; align-items: start; }
    .pos-main { display: flex; flex-direction: column; gap: 1rem; min-width: 0; }
    .pos-panel { padding: 1.25rem; border-radius: 1.1rem; border: 1px solid var(--pos-line); background: var(--pos-card); }
    .pos-panel-head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: .75rem; margin-bottom: 1rem; }
    .pos-panel-head p { margin: .35rem 0 0; }
    .pos-live { display: inline-block; width: .55rem; height: .55rem; margin-left: .35rem; border-radius: 50%; background: var(--pos-green); box-shadow: 0 0 .6rem var(--pos-green); }

    .pos-tabs { display: flex; flex-wrap: wrap; gap: .5rem; padding-top: .9rem; margin-bottom: .9rem; border-top: 1px solid var(--pos-line); }
    .pos-tab { display: inline-flex; align-items: center; gap: .5rem; padding: .55rem 1rem; border-radius: .8rem; border: 0; background: var(--pos-card); font-weight: 700; cursor: pointer; color: inherit; }
    .pos-tab i { width: .55rem; height: .55rem; border-radius: 50%; background: currentColor; opacity: .45; }
    .pos-tab em { padding: .05rem .45rem; border-radius: .5rem; background: rgba(128, 128, 128, .2); font-style: normal; font-size: .75rem; }
    .pos-tab.on { background: var(--pos-green); color: #04231a; }
    .pos-tab.on i { opacity: 1; }
    .pos-tab.on em { background: rgba(0, 0, 0, .18); }

    .pos-btn { display: inline-flex; align-items: center; justify-content: center; gap: .4rem; padding: .55rem 1rem; border-radius: .75rem; border: 0; font-weight: 700; font-size: .85rem; cursor: pointer; text-decoration: none; color: #fff; }
    .pos-btn-green { background: #2f9e6e; }
    .pos-btn-blue { background: #3b5bdb; }
    .pos-btn-ghost { background: rgba(128, 128, 128, .18); color: inherit; }
    .pos-btn-wide { width: 100%; padding: .7rem 1rem; }
    .pos-btn:hover { filter: brightness(1.1); }

    .pos-search { min-width: 15rem; padding: .5rem .85rem; border-radius: .75rem; border: 1px solid var(--pos-line); background: transparent; color: inherit; }

    .pos-courier { display: flex; align-items: center; gap: .85rem; padding: .75rem 0; border-top: 1px solid var(--pos-line); }
    .pos-courier:first-of-type { border-top: 0; }
    .pos-avatar { display: grid; place-items: center; flex: none; width: 2.5rem; height: 2.5rem; border-radius: 50%; background: rgba(99, 102, 241, .2); font-weight: 800; }
    .pos-courier-info { flex: 1; min-width: 0; display: flex; flex-direction: column; }
    .pos-courier-debt { text-align: right; }
    .pos-courier-debt small { display: block; font-size: .65rem; letter-spacing: .08em; text-transform: uppercase; opacity: .7; }

    .pos-orders { display: grid; grid-template-columns: repeat(auto-fill, minmax(19rem, 1fr)); gap: .75rem; }
    .pos-order { display: flex; flex-direction: column; gap: .45rem; padding: .9rem; border-radius: 1rem; border: 1px solid var(--pos-line); background: var(--pos-card); }
    .pos-order.is-fresh { border-color: var(--pos-red); box-shadow: 0 0 0 1px var(--pos-red); }
    .pos-tone-warning { border-left: 4px solid var(--pos-amber); }
    .pos-tone-success { border-left: 4px solid var(--pos-green); }
    .pos-tone-danger { border-left: 4px solid var(--pos-red); }
    .pos-tone-info, .pos-tone-primary { border-left: 4px solid var(--pos-blue); }
    .pos-order-head, .pos-order-line, .pos-order-sum { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
    .pos-order-no { font-weight: 800; }
    .pos-order-badges { display: inline-flex; gap: .3rem; }
    .pos-order-ids { display: flex; flex-wrap: wrap; gap: .3rem; }
    .pos-id { padding: .1rem .45rem; border-radius: .4rem; background: rgba(128, 128, 128, .18); font-size: .72rem; font-family: ui-monospace, monospace; }
    .pos-order-actions { display: flex; flex-wrap: wrap; gap: .4rem; margin-top: .25rem; }

    .pos-feed { position: sticky; top: 5rem; }
    .pos-feed-row { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: .55rem 0; border-top: 1px solid var(--pos-line); font-size: .85rem; text-decoration: none; color: inherit; }
    .pos-empty { padding: 1.5rem; text-align: center; opacity: .6; }

    @media (max-width: 1280px) { .pos-stats { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (max-width: 1024px) { .pos-layout { grid-template-columns: minmax(0, 1fr); } .pos-feed { position: static; } }
    @media (max-width: 640px) { .pos-stats { grid-template-columns: minmax(0, 1fr); } .pos-search { min-width: 0; width: 100%; } .pos-courier { flex-wrap: wrap; } }
</style>
EOF

bk app/Filament/Pages/CourierAccounts.php
cat > "$ROOT/app/Filament/Pages/CourierAccounts.php" <<'EOF'
<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\ManagesCourierMoney;
use App\Models\Courier;
use App\Services\CourierBalances;
use App\Services\CourierLedger;
use App\Support\Staff;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/** Kuryer hisobi: qarz, ish haqi qoldig'i, bugungi daromad; qo'lda bonus/jarima/to'lov/tuzatish (admin). */
class CourierAccounts extends Page
{
    use ManagesCourierMoney;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-wallet';

    protected static ?string $navigationLabel = 'Kuryer hisobi';

    protected static ?string $title = 'Kuryer hisobi';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'courier-accounts';

    protected string $view = 'filament.pages.courier-accounts';

    public string $search = '';

    public ?int $openId = null;

    public static function canAccess(): bool
    {
        return Staff::isModerator(auth()->user()) && (bool) auth()->user()?->is_active;
    }

    public function toggleHistory(int $id): void
    {
        $this->openId = $this->openId === $id ? null : $id;
    }

    /** Qatorlar: courier + debt/balance/today. @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function rows(): Collection
    {
        $query = Courier::query()->with('user:id,name');

        $term = trim($this->search);
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn ($inner) => $inner->where('phone', 'like', $like)->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)));
        }

        $couriers = $query->orderByDesc('on_shift')->orderBy('id')->limit(200)->get();
        $balances = app(CourierBalances::class)->forCouriers($couriers);

        return $couriers->map(fn (Courier $courier): array => ['courier' => $courier] + ($balances[$courier->id] ?? ['debt' => '0.00', 'balance' => '0.00', 'today' => '0.00']));
    }

    #[Computed]
    public function history(): Collection
    {
        if ($this->openId === null) {
            return collect();
        }

        $courier = Courier::withTrashed()->find($this->openId);

        return $courier ? app(CourierLedger::class)->history($courier, 15) : collect();
    }

    public function isAdmin(): bool
    {
        return Staff::isAdmin(auth()->user());
    }

    protected function afterMoney(): void
    {
        unset($this->rows, $this->history);
    }
}
EOF

bk resources/views/filament/pages/courier-accounts.blade.php
cat > "$ROOT/resources/views/filament/pages/courier-accounts.blade.php" <<'EOF'
<x-filament-panels::page>
    @include('filament.partials.pos-styles')

    @php($money = fn ($value) => \App\Support\CourierText::money($value))
    @php($tz = \App\Support\LocalDay::timezone())

    <div class="pos">
        <section class="pos-panel">
            <div class="pos-panel-head">
                <h2 class="pos-h2">Kuryerlar hisobi</h2>
                <input type="search" class="pos-search" placeholder="Ism yoki telefon" wire:model.live.debounce.400ms="search">
            </div>

            @forelse ($this->rows as $row)
                @php($courier = $row['courier'])
                <div class="pos-courier" wire:key="acc-{{ $courier->id }}">
                    <span class="pos-avatar">{{ mb_strtoupper(mb_substr($courier->user?->name ?? '?', 0, 1)) }}</span>
                    <div class="pos-courier-info">
                        <b>{{ $courier->user?->name ?? '#'.$courier->id }}</b>
                        <span class="pos-muted">
                            {{ $courier->phone }}
                            @if ($courier->on_shift) · <span class="pos-green">smenada</span> @endif
                            @if ($courier->status->value === 'blocked') · <span class="pos-red">bloklangan</span> @endif
                        </span>
                    </div>
                    <div class="pos-courier-debt {{ (float) $row['debt'] > 0 ? 'pos-red' : 'pos-muted' }}">
                        <small>Kassaga qarz</small><b>{{ $money($row['debt']) }}</b>
                    </div>
                    <div class="pos-courier-debt">
                        <small>Ish haqi qoldig'i</small><b>{{ $money($row['balance']) }}</b>
                    </div>
                    <div class="pos-courier-debt">
                        <small>Bugun</small><b>{{ $money($row['today']) }}</b>
                    </div>
                    <div class="pos-courier-actions" style="display: flex; flex-wrap: wrap; gap: .35rem; justify-content: flex-end">
                        <button type="button" class="pos-btn pos-btn-green" wire:click="mountAction('handover', { courier: {{ $courier->id }} })">+ Kassaga</button>
                        @if ($this->isAdmin())
                            <button type="button" class="pos-btn pos-btn-blue" wire:click="mountAction('bonus', { courier: {{ $courier->id }} })">Bonus</button>
                            <button type="button" class="pos-btn pos-btn-ghost" wire:click="mountAction('penalty', { courier: {{ $courier->id }} })">Jarima</button>
                            <button type="button" class="pos-btn pos-btn-ghost" wire:click="mountAction('payout', { courier: {{ $courier->id }} })">To'lov</button>
                            <button type="button" class="pos-btn pos-btn-ghost" wire:click="mountAction('adjustment', { courier: {{ $courier->id }} })">Tuzatish</button>
                        @endif
                        <button type="button" class="pos-btn pos-btn-ghost" wire:click="toggleHistory({{ $courier->id }})">{{ $openId === $courier->id ? 'Yopish' : 'Tarix' }}</button>
                    </div>
                </div>

                @if ($openId === $courier->id)
                    <div class="pos-panel" style="margin: .25rem 0 .75rem" wire:key="hist-{{ $courier->id }}">
                        @forelse ($this->history as $tx)
                            <div class="pos-feed-row">
                                <span>
                                    <b>{{ $tx->type->label() }}</b>
                                    <span class="pos-muted">{{ $tx->created_at->copy()->timezone($tz)->format('d.m H:i') }}{{ $tx->note ? ' · '.$tx->note : '' }}</span>
                                </span>
                                <b class="{{ (float) $tx->amount >= 0 ? 'pos-green' : 'pos-red' }}">{{ (float) $tx->amount >= 0 ? '+' : '−' }}{{ $money(abs((float) $tx->amount)) }}</b>
                            </div>
                        @empty
                            <div class="pos-empty">Yozuv yo'q.</div>
                        @endforelse
                    </div>
                @endif
            @empty
                <div class="pos-empty">Kuryer topilmadi.</div>
            @endforelse
        </section>
    </div>
</x-filament-panels::page>
EOF

bk tests/Feature/CourierMoneyPagesTest.php
cat > "$ROOT/tests/Feature/CourierMoneyPagesTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\CourierTransactionType as Type;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Pages\Cashier;
use App\Filament\Pages\CourierAccounts;
use App\Models\Courier;
use App\Models\CourierShift;
use App\Models\CourierTransaction;
use App\Models\Order;
use App\Models\User;
use App\Services\CourierBalances;
use App\Services\CourierLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CourierMoneyPagesTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function courier(bool $onShift = true): Courier
    {
        $user = $this->makeCourier(onShift: $onShift);

        return Courier::query()->where('user_id', $user->id)->firstOrFail();
    }

    private function delivered(Courier $courier, string $amount = '60.00'): Order
    {
        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali Valiyev',
            'phone' => '+998901234567',
            'status' => OrderStatus::Delivered,
            'total_price' => $amount,
            'cash_due' => $amount,
            'courier_id' => $courier->id,
        ]);
        $order->forceFill(['payment_status' => PaymentStatus::Collected->value, 'collected_amount' => $amount, 'collected_at' => now()])->save();

        return $order;
    }

    public function test_balances_are_grouped_per_courier(): void
    {
        $a = $this->courier();
        $b = $this->courier();
        $ledger = app(CourierLedger::class);
        $ledger->record($a, Type::Collect, '100.00');
        $ledger->record($a, Type::Handover, '40.00');
        $ledger->record($a, Type::Earning, '10.00');
        $ledger->record($b, Type::Bonus, '5.00', 'Reja');

        $balances = app(CourierBalances::class)->forCouriers([$a, $b]);

        $this->assertSame(['debt' => '60.00', 'balance' => '10.00', 'today' => '10.00'], $balances[$a->id]);
        $this->assertSame(['debt' => '0.00', 'balance' => '5.00', 'today' => '5.00'], $balances[$b->id]);
    }

    public function test_the_cashier_terminal_shows_the_stats_and_debtors(): void
    {
        $courier = $this->courier();
        app(CourierLedger::class)->record($courier, Type::Collect, '75.00');
        $this->delivered($courier, '60.00');

        Livewire::actingAs(User::factory()->moderator()->create())->test(Cashier::class)
            ->assertOk()
            ->assertSee('Kuryerlar qarzi')
            ->assertSee('Tasdiq kutmoqda')
            ->assertSee('Kuryerlar stoykasi');

        $stats = app(CourierBalances::class)->cashierStats();
        $this->assertSame('75.00', $stats['debt']);
        $this->assertSame(1, $stats['awaiting_count']);
        $this->assertSame('60.00', $stats['awaiting_sum']);
        $this->assertSame(1, $stats['on_shift']);
    }

    public function test_the_awaiting_tab_and_search_filter_the_orders(): void
    {
        $courier = $this->courier();
        $awaiting = $this->delivered($courier);
        $other = Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Boshqa Odam',
            'phone' => '+998933334455',
            'status' => OrderStatus::Pending,
            'total_price' => '10.00',
        ]);

        $page = Livewire::actingAs(User::factory()->admin()->create())->test(Cashier::class)
            ->call('setTab', 'awaiting');
        $this->assertSame([$awaiting->id], $page->instance()->orders->pluck('id')->all());

        $page->call('setTab', 'active')->set('search', 'Boshqa');
        $this->assertSame([$other->id], $page->instance()->orders->pluck('id')->all());

        $page->set('search', (string) $awaiting->id);
        $this->assertSame([$awaiting->id], $page->instance()->orders->pluck('id')->all());
    }

    public function test_confirm_action_completes_the_order(): void
    {
        $courier = $this->courier();
        $order = $this->delivered($courier);
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(Cashier::class)
            ->callAction('confirm', arguments: ['order' => $order->id]);

        $this->assertSame(OrderStatus::Completed, $order->fresh()->status);
        $this->assertSame('60.00', app(CourierLedger::class)->cashDebt($courier));
    }

    public function test_handover_action_reduces_the_debt(): void
    {
        $courier = $this->courier();
        app(CourierLedger::class)->record($courier, Type::Collect, '90.00');

        Livewire::actingAs(User::factory()->moderator()->create())->test(Cashier::class)
            ->callAction('handover', data: ['amount' => '50.00', 'note' => null], arguments: ['courier' => $courier->id]);

        $this->assertSame('40.00', app(CourierLedger::class)->cashDebt($courier));
    }

    public function test_settle_action_closes_the_shift(): void
    {
        $courier = $this->courier();
        $shift = CourierShift::query()->where('courier_id', $courier->id)->firstOrFail();
        $shift->forceFill(['ended_at' => now(), 'cash_collected' => '30.00'])->save();

        Livewire::actingAs(User::factory()->moderator()->create())->test(Cashier::class)
            ->callAction('settle', data: ['amount' => '30.00', 'note' => null], arguments: ['shift' => $shift->id, 'courier' => $courier->id]);

        $this->assertNotNull($shift->fresh()->closed_by);
    }

    public function test_admin_can_add_a_bonus_but_a_moderator_cannot(): void
    {
        $courier = $this->courier();

        Livewire::actingAs(User::factory()->admin()->create())->test(CourierAccounts::class)
            ->assertOk()
            ->callAction('bonus', data: ['amount' => '12.00', 'note' => 'Reja'], arguments: ['courier' => $courier->id]);

        $this->assertSame(1, CourierTransaction::query()->where('type', 'bonus')->count());

        try {
            Livewire::actingAs(User::factory()->moderator()->create())->test(CourierAccounts::class)
                ->callAction('penalty', data: ['amount' => '3.00', 'note' => 'Kechikdi'], arguments: ['courier' => $courier->id]);
        } catch (\Throwable) {
        }

        $this->assertSame(0, CourierTransaction::query()->where('type', 'penalty')->count());
    }

    public function test_only_admin_and_moderator_open_the_accounts_page(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(CourierAccounts::getUrl())->assertOk();
        $this->actingAs(User::factory()->moderator()->create())->get(CourierAccounts::getUrl())->assertOk();
        $this->actingAs(User::factory()->operator()->create())->get(CourierAccounts::getUrl())->assertForbidden();
    }
}
EOF

echo
echo "T7.4 tayyor. Ishga tushiring:"
echo "./vendor/bin/sail artisan view:clear"
echo "./vendor/bin/sail bin pint --dirty"
echo "./vendor/bin/sail artisan test --filter=CourierMoneyPagesTest"
echo "./vendor/bin/sail artisan test --filter=CourierCashierPageTest"
