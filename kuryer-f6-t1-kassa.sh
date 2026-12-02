#!/usr/bin/env bash
set -euo pipefail

[ -f artisan ] || { echo "XATO: loyiha ildizida (artisan turgan papkada) ishga tushiring."; exit 1; }
[ -f "app/Services/OrderAssignmentService.php" ] || { echo "XATO: avval 5-faza skriptlarini ishga tushiring."; exit 1; }

BK="storage/app/script-backups/$(date +%Y%m%d-%H%M%S)-f6t1"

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

stub_needed() {
    if [ -f "$1" ]; then
        echo "mavjud, o'zgartirilmadi: $1"
        return 1
    fi

    prepare "$1"
}

prepare app/Filament/Pages/Cashier.php
cat > app/Filament/Pages/Cashier.php <<'EOF'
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
EOF

if stub_needed app/Filament/Pages/Concerns/HandlesCashierActions.php; then
cat > app/Filament/Pages/Concerns/HandlesCashierActions.php <<'EOF'
<?php

namespace App\Filament\Pages\Concerns;

/** Karta tugmalari (T6.2 da to'ldiriladi). */
trait HandlesCashierActions {}
EOF
fi

if stub_needed app/Filament/Pages/Concerns/ConfirmsCashierPayment.php; then
cat > app/Filament/Pages/Concerns/ConfirmsCashierPayment.php <<'EOF'
<?php

namespace App\Filament\Pages\Concerns;

/** Summani tasdiqlash amali (T6.3 da to'ldiriladi). */
trait ConfirmsCashierPayment {}
EOF
fi

if stub_needed app/Filament/Pages/Concerns/FiltersCashierOrders.php; then
cat > app/Filament/Pages/Concerns/FiltersCashierOrders.php <<'EOF'
<?php

namespace App\Filament\Pages\Concerns;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Builder;

/** Ro'yxat saralashi (filtr va qidiruv T6.4 da qo'shiladi). */
trait FiltersCashierOrders
{
    protected function applyFilters(Builder $query): void
    {
        $query->whereNotIn('status', [OrderStatus::Completed->value, OrderStatus::Cancelled->value])->latest('id');
    }
}
EOF
fi

prepare resources/views/filament/pages/cashier.blade.php
cat > resources/views/filament/pages/cashier.blade.php <<'EOF'
<x-filament-panels::page>
    <style>
        .cs-bar { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin-bottom: .75rem; }
        .cs-grid { display: grid; grid-template-columns: minmax(0, 1fr) 18rem; gap: 1rem; align-items: start; }
        .cs-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(19rem, 1fr)); gap: .75rem; align-content: start; }
        .cs-side { display: flex; flex-direction: column; gap: .25rem; padding: .75rem; }
        .cs-side a { display: flex; justify-content: space-between; gap: .5rem; padding: .35rem 0; border-bottom: 1px solid rgba(128, 128, 128, .2); font-size: .85rem; }
        .cs-empty { padding: 2rem; text-align: center; opacity: .6; }
        @media (max-width: 1024px) { .cs-grid { grid-template-columns: minmax(0, 1fr); } }
    </style>

    <div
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
        <div class="cs-bar">
            <x-filament::badge color="warning">Yangi: {{ $this->counts['pending'] }}</x-filament::badge>
            <x-filament::badge color="danger">Tasdiq kutmoqda: {{ $this->counts['waiting'] }}</x-filament::badge>
            <x-filament::badge color="gray">Faol: {{ $this->counts['active'] }}</x-filament::badge>
            <x-filament::button size="sm" color="gray" icon="heroicon-o-bell" x-show="! sound" x-on:click="enable()">
                Tovushni yoqish
            </x-filament::button>
            <span x-show="sound" style="display: none">🔔 Tovush yoqilgan</span>
        </div>

        @includeIf('filament.cashier.filters')

        <div class="cs-grid">
            <div class="cs-list">
                @forelse ($this->orders as $order)
                    @include('filament.cashier.card', ['order' => $order, 'fresh' => in_array($order->id, $freshIds, true)])
                @empty
                    <div class="fi-section cs-empty">Buyurtma yo'q.</div>
                @endforelse
            </div>

            <aside class="fi-section cs-side">
                <strong>Oxirgi buyurtmalar</strong>
                @foreach ($this->recent as $order)
                    <a href="{{ $this->orderUrl($order) }}" wire:key="recent-{{ $order->id }}">
                        <span>{{ $order->number }} · {{ $order->status->getLabel() }}</span>
                        <span>{{ \App\Support\CourierText::money($order->total_price) }}</span>
                    </a>
                @endforeach
            </aside>
        </div>
    </div>
</x-filament-panels::page>
EOF

if stub_needed resources/views/filament/cashier/card.blade.php; then
cat > resources/views/filament/cashier/card.blade.php <<'EOF'
<div class="fi-section" style="padding: .75rem" wire:key="order-{{ $order->id }}">
    <a href="{{ $this->orderUrl($order) }}"><strong>{{ $order->number }}</strong></a>
    @if ($fresh) <x-filament::badge color="danger">Yangi</x-filament::badge> @endif
    <x-filament::badge :color="$order->status->getColor()">{{ $order->status->getLabel() }}</x-filament::badge>
    <div>{{ $order->customer_name }} · {{ \App\Support\CourierText::money($order->total_price) }}</div>
</div>
EOF
fi

IFS= read -r -d '' OLD <<'EOF' || true
    public function viewAny(User $user): bool
    {
        return $user->hasRole(UserRole::Operator);
    }

    public function view(User $user, Order $order): bool
    {
        return $user->hasRole(UserRole::Operator);
    }

    public function update(User $user, Order $order): bool
    {
        return $user->hasRole(UserRole::Operator);
    }
EOF
IFS= read -r -d '' NEW <<'EOF' || true
    public function viewAny(User $user): bool
    {
        return $user->hasRole(UserRole::Moderator, UserRole::Operator);
    }

    public function view(User $user, Order $order): bool
    {
        return $user->hasRole(UserRole::Moderator, UserRole::Operator);
    }

    public function update(User $user, Order $order): bool
    {
        return $user->hasRole(UserRole::Moderator, UserRole::Operator);
    }

    /** Kassada summani tasdiqlash: faqat admin va moderator (operator pulni tasdiqlamaydi). */
    public function confirmPayment(User $user, ?Order $order = null): bool
    {
        return $user->hasRole(UserRole::Moderator);
    }
EOF
swap app/Policies/OrderPolicy.php "function confirmPayment("

IFS= read -r -d '' OLD <<'EOF' || true
/** Buyurtmalar: admin va operator (ko'rish + status o'zgartirish). */
EOF
IFS= read -r -d '' NEW <<'EOF' || true
/** Buyurtmalar: admin, moderator, operator (ko'rish va tahrir). Pulni tasdiqlash faqat admin va moderator. */
EOF
swap app/Policies/OrderPolicy.php "Pulni tasdiqlash faqat admin va moderator."

IFS= read -r -d '' OLD <<'EOF' || true
        $this->assertFalse($moderator->can('viewAny', Order::class));
EOF
IFS= read -r -d '' NEW <<'EOF' || true
        $this->assertTrue($moderator->can('viewAny', Order::class));
EOF
swap tests/Feature/RolesTest.php "\$this->assertTrue(\$moderator->can('viewAny', Order::class));"

prepare tests/Feature/CourierCashierPageTest.php
cat > tests/Feature/CourierCashierPageTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Pages\Cashier;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CourierCashierPageTest extends TestCase
{
    use RefreshDatabase;

    private function order(OrderStatus $status = OrderStatus::Pending): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali Valiyev',
            'status' => $status,
            'total_price' => '25.00',
        ]);
    }

    public function test_only_admin_and_moderator_can_open_the_cashier(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(Cashier::getUrl())->assertOk();
        $this->actingAs(User::factory()->moderator()->create())->get(Cashier::getUrl())->assertOk();
        $this->actingAs(User::factory()->operator()->create())->get(Cashier::getUrl())->assertForbidden();
    }

    public function test_active_orders_are_listed_newest_first(): void
    {
        $first = $this->order();
        $this->order(OrderStatus::Completed);
        $this->order(OrderStatus::Cancelled);
        $second = $this->order(OrderStatus::Preparing);

        $page = Livewire::actingAs(User::factory()->moderator()->create())->test(Cashier::class)
            ->assertOk()
            ->assertSee($first->number);

        $this->assertSame([$second->id, $first->id], $page->instance()->orders->pluck('id')->all());
        $this->assertSame(1, $page->instance()->counts['pending']);
    }

    public function test_polling_marks_new_orders_and_signals_once(): void
    {
        $this->order();
        $page = Livewire::actingAs(User::factory()->moderator()->create())->test(Cashier::class);

        $page->call('refreshOrders')->assertNotDispatched('cashier-new-orders');

        $new = $this->order();

        $page->call('refreshOrders')
            ->assertDispatched('cashier-new-orders')
            ->assertSet('freshIds', [$new->id]);

        $page->call('refreshOrders')->assertNotDispatched('cashier-new-orders');
        $page->call('markSeen', $new->id)->assertSet('freshIds', []);
    }
}
EOF

cat <<'EOF'

T6.1 tayyor. Tekshirish:
  ./vendor/bin/sail pint
  ./vendor/bin/sail artisan test --filter=CourierCashierPage
  ./vendor/bin/sail artisan test --filter=Roles
  ./vendor/bin/sail artisan test
Panel: /admin/cashier (admin yoki moderator).
Keyingi: bash kuryer-f6-t2-karta.sh
EOF
