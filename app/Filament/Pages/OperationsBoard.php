<?php

namespace App\Filament\Pages;

use App\Enums\OrderStatus;
use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Courier;
use App\Models\Order;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/** Operatsiya taxtasi (kanban): faol buyurtmalar ustunlarda, kuryerlar ro'yxati smena, buyurtma va oxirgi joy bilan. */
class OperationsBoard extends Page
{
    use TranslatesPageLabels;

    /** Taxta ustunlari, chapdan o'ngga. @var list<OrderStatus> */
    public const COLUMNS = [
        OrderStatus::Pending,
        OrderStatus::Preparing,
        OrderStatus::Ready,
        OrderStatus::Assigned,
        OrderStatus::OnTheWay,
        OrderStatus::Arrived,
    ];

    /** Har ustunda ko'rsatiladigan eng ko'p karta. */
    private const COLUMN_LIMIT = 30;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-view-columns';

    protected static ?string $navigationLabel = 'Operatsiya taxtasi';

    protected static ?string $title = 'Operatsiya taxtasi';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'operations-board';

    protected string $view = 'filament.pages.operations-board';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->is_active && $user->isStaff());
    }

    /**
     * Ustun qiymati => kartalar. Kechikkan: ETA o'tib ketgan va hali topshirilmagan.
     *
     * @return array<string, array{label: string, total: int, cards: list<array<string, mixed>>}>
     */
    #[Computed]
    public function columns(): array
    {
        $columns = [];

        foreach (self::COLUMNS as $status) {
            $query = Order::query()->where('status', $status->value);
            $total = (clone $query)->count();
            $orders = $query->with('courier.user:id,name')->oldest()->limit(self::COLUMN_LIMIT)->get();

            $columns[$status->value] = [
                'label' => $status->label(),
                'total' => $total,
                'cards' => $orders->map(fn (Order $order): array => $this->card($order))->all(),
            ];
        }

        return $columns;
    }

    /**
     * Smenadagi va faol kuryerlar: kim qaysi buyurtmada, oxirgi joy yoshi.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function couriers(): Collection
    {
        $active = [OrderStatus::Assigned->value, OrderStatus::OnTheWay->value, OrderStatus::Arrived->value];

        return Courier::query()->active()->where('on_shift', true)->with('user:id,name')->get()
            ->map(function (Courier $courier) use ($active): array {
                $order = Order::query()->where('courier_id', $courier->id)->whereIn('status', $active)->oldest()->first();

                return [
                    'id' => $courier->id,
                    'name' => (string) $courier->user?->name,
                    'on_pause' => (bool) $courier->on_pause,
                    'order_id' => $order?->id,
                    'order_number' => $order?->number,
                    'order_url' => $order ? OrderResource::getUrl('360', ['record' => $order]) : null,
                    'location_age' => $courier->location_at?->diffForHumans(),
                    'map_url' => $courier->last_lat !== null && $courier->last_lng !== null
                        ? 'https://www.openstreetmap.org/?mlat='.$courier->last_lat.'&mlon='.$courier->last_lng.'#map=16/'.$courier->last_lat.'/'.$courier->last_lng
                        : null,
                ];
            })
            ->sortBy('name')->values();
    }

    public function refreshBoard(): void
    {
        unset($this->columns, $this->couriers);
    }

    /**
     * @return array<string, mixed>
     */
    private function card(Order $order): array
    {
        $late = $order->eta_at !== null && $order->eta_at->isPast();

        return [
            'id' => $order->id,
            'number' => $order->number,
            'customer' => (string) $order->customer_name,
            'courier' => $order->courier?->user?->name,
            'age' => $order->created_at?->diffForHumans(short: true),
            'late' => $late,
            'url' => OrderResource::getUrl('360', ['record' => $order]),
        ];
    }
}
