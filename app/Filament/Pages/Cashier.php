<?php

namespace App\Filament\Pages;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Pages\Concerns\ConfirmsCashierPayment;
use App\Filament\Pages\Concerns\FiltersCashierOrders;
use App\Filament\Pages\Concerns\HandlesCashierActions;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Support\Staff;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;

/** Kassa oynasi: faol buyurtmalar (10 soniyada yangilanadi) va oxirgi buyurtmalar. Admin va moderator. */
class Cashier extends Page
{
    use ConfirmsCashierPayment;
    use FiltersCashierOrders;
    use HandlesCashierActions;

    private const LIMIT = 60;

    private const RECENT_LIMIT = 15;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Kassa';

    protected static ?string $title = 'Kassa';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'cashier';

    protected string $view = 'filament.pages.cashier';

    /** Oxirgi ko'rilgan eng katta buyurtma ID: undan kattasi paydo bo'lsa belgi va tovush chiqadi. */
    public int $lastSeenId = 0;

    /** @var list<int> */
    public array $freshIds = [];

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

    #[Computed]
    public function orders(): Collection
    {
        $query = Order::query()->with(['courier.user:id,name', 'items']);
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

    /** Order 360 sahifasi bo'lsa o'sha, bo'lmasa oddiy tahrirlash sahifasi. */
    public function orderUrl(Order $order): string
    {
        $page = array_key_exists('360', OrderResource::getPages()) ? '360' : 'edit';

        return OrderResource::getUrl($page, ['record' => $order]);
    }

    protected function forgetOrders(): void
    {
        unset($this->orders, $this->recent, $this->counts);
    }
}
