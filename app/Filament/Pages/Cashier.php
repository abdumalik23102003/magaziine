<?php

namespace App\Filament\Pages;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Pages\Concerns\BuildsCashierQueue;
use App\Filament\Pages\Concerns\ConfirmsCashierPayment;
use App\Filament\Pages\Concerns\FiltersCashierOrders;
use App\Filament\Pages\Concerns\HandlesCashierActions;
use App\Filament\Pages\Concerns\ManagesCourierMoney;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Courier;
use App\Models\Order;
use App\Services\Couriers\CourierBalances;
use App\Services\Couriers\CourierLedger;
use App\Services\Couriers\ShiftSettlement;
use App\Support\Staff;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Livewire\Attributes\Computed;

/** Kassa terminali: ko'rsatkichlar, kuryerlar stoykasi, buyurtmalar va jonli lenta. Admin va moderator. */
class Cashier extends Page
{
    use BuildsCashierQueue;
    use ConfirmsCashierPayment;
    use FiltersCashierOrders;
    use HandlesCashierActions;
    use ManagesCourierMoney;
    use TranslatesPageLabels;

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
        unset($this->orders, $this->recent, $this->counts, $this->stats, $this->standRows, $this->queue);
    }
}
