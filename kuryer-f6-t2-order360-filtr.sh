#!/usr/bin/env bash
# =====================================================================
# FAZA 6 (kassa oynasi va Order 360): yetishmayotgan qismlarni to'ldirish
#
#   T6.0  LocalDay: kassa, hisobot va balans ishlatadigan, lekin repoda YO'Q klass
#   T6.2  Buyurtma kartasi  (tekshiruv: tayyor, o'zgartirilmaydi)
#   T6.3  Summani tasdiqlash (tekshiruv: tayyor, o'zgartirilmaydi)
#   T6.4  Kassa filtrlari: holat, kuryer, sana (+ mavjud qidiruv)
#   T6.5  Order 360 sahifasi (/admin/orders/{id}/360): hamma bo'lim bir ekranda
#   T6.6  Order 360 amallari: holat, ma'lumot, manzil + pin, mahsulot CRUD,
#         kuryer almashtirish, ETA, birlashgan tarix (timeline)
#
# Skript idempotent: qayta ishga tushirsa mavjud o'zgarishlarni o'tkazib yuboradi.
# Zaxira: storage/app/script-backups/<vaqt>-f6t2
# =====================================================================
set -euo pipefail

[ -f artisan ] || { echo "XATO: loyiha ildizida (artisan turgan papkada) ishga tushiring."; exit 1; }
[ -f app/Filament/Pages/Cashier.php ] || { echo "XATO: avval kuryer-f6-t1-kassa.sh ishga tushirilishi kerak."; exit 1; }
[ -f app/Services/OrderEditor.php ] || { echo "XATO: avval 3-faza (OrderEditor) kerak."; exit 1; }
[ -f app/Services/CashierService.php ] || { echo "XATO: avval F7 skriptlari (CashierService) kerak."; exit 1; }

BK="storage/app/script-backups/$(date +%Y%m%d-%H%M%S)-f6t2"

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

# swap <fayl> <marker>: OLD ni NEW ga almashtiradi; marker bor bo'lsa o'tkazib yuboradi.
swap() {
    local file="$1" marker="$2"
    export OLD="${OLD%$'\n'}" NEW="${NEW%$'\n'}"
    [ -f "$file" ] || { echo "XATO: fayl topilmadi: $file"; exit 1; }
    if has "$file" "$marker"; then
        echo "  allaqachon bor: $file"
        return 0
    fi
    has "$file" "$OLD" || { echo "XATO: anchor topilmadi: $file"; printf '%s\n' "$OLD"; exit 1; }
    bk "$file"
    perl -0pi -e 's/\Q$ENV{OLD}\E/$ENV{NEW}/' "$file"
    echo "  yangilandi: $file"
}

# Fayl yo'q bo'lsagina yoziladi (mavjudini bosmaydi).
stub_needed() {
    if [ -f "$1" ]; then
        echo "  mavjud, o'zgartirilmadi: $1"
        return 1
    fi
    prepare "$1"
}

check() {
    if has "$1" "$2"; then
        echo "  OK: $3"
    else
        echo "  OGOHLANTIRISH: $3 topilmadi ($1)"
    fi
}

# =====================================================================
echo
echo "== T6.0 LocalDay (yo'qolgan klass) =="
# Cashier, CourierBalances, CourierReports va kassa kartasi App\Support\LocalDay ni
# chaqiradi, lekin repoda bu fayl yo'q edi: kassa sahifasi ochilganda "Class not found" beradi.
# =====================================================================
if stub_needed app/Support/LocalDay.php; then
cat > app/Support/LocalDay.php <<'EOF'
<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * "Bugun", "hafta" va sana oralig'i: do'kon vaqt mintaqasida (Toshkent) hisoblanadi,
 * lekin bazaga so'rov uchun ilova vaqt mintaqasiga (config app.timezone, odatda UTC) o'giriladi.
 */
final class LocalDay
{
    /** Do'kon vaqt mintaqasi: config courier.timezone, bo'lmasa support.hours.timezone, bo'lmasa Toshkent. */
    public static function timezone(): string
    {
        return (string) config('courier.timezone', config('support.hours.timezone', 'Asia/Tashkent'));
    }

    /**
     * Berilgan kunning (bo'sh bo'lsa bugungi) boshi va oxiri.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function range(?CarbonInterface $day = null): array
    {
        $local = ($day === null ? Carbon::now() : Carbon::instance($day))->copy()->timezone(self::timezone());

        return self::bounds($local->copy()->startOfDay(), $local->copy()->endOfDay());
    }

    /**
     * Kun tegishli bo'lgan hafta: dushanbadan yakshanbagacha.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function week(CarbonInterface $day): array
    {
        $local = Carbon::instance($day)->copy()->timezone(self::timezone());

        return self::bounds($local->copy()->startOfWeek(), $local->copy()->endOfWeek());
    }

    /**
     * "YYYY-MM-DD" dan "YYYY-MM-DD" gacha (ikkalasi ham kiradi).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function between(string $from, string $to): array
    {
        $tz = self::timezone();

        return self::bounds(Carbon::parse($from, $tz)->startOfDay(), Carbon::parse($to, $tz)->endOfDay());
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private static function bounds(Carbon $from, Carbon $to): array
    {
        $app = (string) config('app.timezone', 'UTC');

        return [$from->copy()->timezone($app), $to->copy()->timezone($app)];
    }
}
EOF
fi

if stub_needed tests/Feature/LocalDayTest.php; then
cat > tests/Feature/LocalDayTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Support\LocalDay;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LocalDayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'UTC', 'support.hours.timezone' => 'Asia/Tashkent']);
    }

    public function test_the_day_follows_the_shop_timezone_not_utc(): void
    {
        // 22:00 UTC = ertasi kuni 03:00 Toshkent (UTC+5): "kun" 3-dekabrda boshlanadi.
        [$from, $to] = LocalDay::range(Carbon::parse('2026-12-02 22:00:00', 'UTC'));

        $this->assertSame('2026-12-02 19:00:00', $from->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-03 18:59:59', $to->format('Y-m-d H:i:s'));
    }

    public function test_the_week_runs_from_monday_to_sunday(): void
    {
        [$from, $to] = LocalDay::week(Carbon::parse('2026-12-02', 'Asia/Tashkent'));

        $this->assertSame('2026-11-29 19:00:00', $from->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-06 18:59:59', $to->format('Y-m-d H:i:s'));
    }

    public function test_between_includes_both_ends(): void
    {
        [$from, $to] = LocalDay::between('2020-01-01', '2020-01-07');

        $this->assertSame('2019-12-31 19:00:00', $from->format('Y-m-d H:i:s'));
        $this->assertSame('2020-01-07 18:59:59', $to->format('Y-m-d H:i:s'));
    }
}
EOF
fi

# =====================================================================
echo
echo "== T6.2 / T6.3 tekshiruv (tayyor qismlar) =="
# =====================================================================
check resources/views/filament/cashier/card.blade.php 'pos-order-ids' "T6.2 karta: mahsulot ID lari"
check resources/views/filament/cashier/card.blade.php 'getColor()' "T6.2 karta: holat indikatori"
check app/Filament/Pages/Concerns/ConfirmsCashierPayment.php 'CashierService' "T6.3 summani tasdiqlash amali"
check app/Services/CashierService.php 'CourierTransactionType::Collect' "T6.3 kitobga yozuv (collect)"

# =====================================================================
echo
echo "== T6.4 Kassa filtrlari: holat, kuryer, sana =="
# =====================================================================
prepare app/Filament/Pages/Concerns/FiltersCashierOrders.php
cat > app/Filament/Pages/Concerns/FiltersCashierOrders.php <<'EOF'
<?php

namespace App\Filament\Pages\Concerns;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Courier;
use App\Support\LocalDay;
use Illuminate\Database\Eloquent\Builder;

/**
 * Kassa ro'yxati: tab (faol / tasdiq kutmoqda / yangi), qidiruv (raqam, ism, telefon)
 * va filtrlar: holat, kuryer, sana oralig'i (do'kon vaqti bilan). Holat filtri tabning holat shartini almashtiradi.
 */
trait FiltersCashierOrders
{
    public string $tab = 'active';

    public string $search = '';

    /** Bo'sh = hammasi, aks holda OrderStatus qiymati. */
    public string $statusFilter = '';

    /** Bo'sh = hammasi, "none" = kuryersiz, aks holda kuryer ID. */
    public string $courierFilter = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['active', 'awaiting', 'new'], true) ? $tab : 'active';
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->statusFilter = '';
        $this->courierFilter = '';
        $this->dateFrom = '';
        $this->dateTo = '';
    }

    public function hasFilters(): bool
    {
        return trim($this->search) !== '' || $this->statusFilter !== '' || $this->courierFilter !== ''
            || $this->dateFrom !== '' || $this->dateTo !== '';
    }

    /** @return array<string, string> */
    public function statusOptions(): array
    {
        $options = [];

        foreach (OrderStatus::cases() as $status) {
            $options[$status->value] = $status->getLabel();
        }

        return $options;
    }

    /** @return array<int, string> */
    public function filterCouriers(): array
    {
        return Courier::query()->with('user:id,name')->get()
            ->mapWithKeys(fn (Courier $courier): array => [$courier->id => $courier->user?->name ?? '#'.$courier->id])
            ->sort()
            ->all();
    }

    protected function applyFilters(Builder $query): void
    {
        $status = OrderStatus::tryFrom($this->statusFilter);

        if ($status !== null) {
            $query->where('status', $status->value);
        } else {
            match ($this->tab) {
                'awaiting' => $query
                    ->where('status', OrderStatus::Delivered->value)
                    ->where('payment_status', PaymentStatus::Collected->value),
                'new' => $query->where('status', OrderStatus::Pending->value),
                default => $query->whereNotIn('status', [OrderStatus::Completed->value, OrderStatus::Cancelled->value]),
            };
        }

        if ($this->courierFilter === 'none') {
            $query->whereNull('courier_id');
        } elseif (ctype_digit($this->courierFilter)) {
            $query->where('courier_id', (int) $this->courierFilter);
        }

        $from = $this->validDay($this->dateFrom);
        $to = $this->validDay($this->dateTo);

        if ($from !== null) {
            $query->where('created_at', '>=', LocalDay::between($from, $from)[0]);
        }

        if ($to !== null) {
            $query->where('created_at', '<=', LocalDay::between($to, $to)[1]);
        }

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

    /** "YYYY-MM-DD" bo'lsa va haqiqiy sana bo'lsa o'zi, aks holda null. */
    private function validDay(string $value): ?string
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }
}
EOF

IFS= read -r -d '' OLD <<'EOF' || true
    .pos-orders { display: grid;
EOF
IFS= read -r -d '' NEW <<'EOF' || true
    .pos-filters { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-bottom: .9rem; }
    .pos-filters .pos-search { min-width: 9rem; }
    .pos-orders { display: grid;
EOF
swap resources/views/filament/partials/pos-styles.blade.php 'pos-filters'

IFS= read -r -d '' OLD <<'EOF' || true
<div class="pos-orders">
EOF
IFS= read -r -d '' NEW <<'EOF' || true
<div class="pos-filters">
                        <select class="pos-search" wire:model.live="statusFilter">
                            <option value="">Barcha holatlar</option>
                            @foreach ($this->statusOptions() as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <select class="pos-search" wire:model.live="courierFilter">
                            <option value="">Barcha kuryerlar</option>
                            <option value="none">Kuryer yo'q</option>
                            @foreach ($this->filterCouriers() as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                        <input type="date" class="pos-search" wire:model.live="dateFrom" title="Sanadan">
                        <input type="date" class="pos-search" wire:model.live="dateTo" title="Sanagacha">
                        @if ($this->hasFilters())
                            <button type="button" class="pos-btn pos-btn-ghost" wire:click="clearFilters">Tozalash</button>
                        @endif
                    </div>

                    <div class="pos-orders">
EOF
swap resources/views/filament/pages/cashier.blade.php 'pos-filters'

if stub_needed tests/Feature/CourierCashierFiltersTest.php; then
cat > tests/Feature/CourierCashierFiltersTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Pages\Cashier;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Support\LocalDay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class CourierCashierFiltersTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function order(OrderStatus $status = OrderStatus::Pending, ?Courier $courier = null): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali Valiyev',
            'status' => $status,
            'total_price' => '25.00',
            'courier_id' => $courier?->id,
        ]);
    }

    private function courier(): Courier
    {
        $user = $this->makeCourier(onShift: true);

        return Courier::query()->where('user_id', $user->id)->firstOrFail();
    }

    private function page()
    {
        return Livewire::actingAs(User::factory()->moderator()->create())->test(Cashier::class);
    }

    public function test_the_status_filter_replaces_the_tab_condition(): void
    {
        $this->order(OrderStatus::Pending);
        $done = $this->order(OrderStatus::Completed);

        $page = $this->page();
        $this->assertNotContains($done->id, $page->instance()->orders->pluck('id')->all());

        $page->set('statusFilter', 'completed');
        $this->assertSame([$done->id], $page->instance()->orders->pluck('id')->all());
    }

    public function test_the_courier_filter_picks_one_courier_or_nobody(): void
    {
        $courier = $this->courier();
        $mine = $this->order(OrderStatus::Assigned, $courier);
        $free = $this->order(OrderStatus::Ready);

        $page = $this->page();

        $page->set('courierFilter', (string) $courier->id);
        $this->assertSame([$mine->id], $page->instance()->orders->pluck('id')->all());

        $page->set('courierFilter', 'none');
        $this->assertSame([$free->id], $page->instance()->orders->pluck('id')->all());
    }

    public function test_the_date_filter_uses_the_shop_day(): void
    {
        $old = $this->order();
        $old->forceFill(['created_at' => now()->subDays(10)])->save();
        $new = $this->order();

        $today = now()->timezone(LocalDay::timezone())->format('Y-m-d');
        $page = $this->page();

        $page->set('dateFrom', $today);
        $this->assertSame([$new->id], $page->instance()->orders->pluck('id')->all());

        $page->set('dateFrom', '')->set('dateTo', now()->timezone(LocalDay::timezone())->subDays(5)->format('Y-m-d'));
        $this->assertSame([$old->id], $page->instance()->orders->pluck('id')->all());
    }

    public function test_a_broken_date_is_ignored_and_filters_can_be_cleared(): void
    {
        $order = $this->order();
        $page = $this->page();

        $page->set('dateFrom', '2026-13-45')->set('statusFilter', 'cancelled');
        $this->assertSame([], $page->instance()->orders->pluck('id')->all());

        $page->call('clearFilters')->assertSet('statusFilter', '')->assertSet('dateFrom', '');
        $this->assertSame([$order->id], $page->instance()->orders->pluck('id')->all());
    }
}
EOF
fi

# =====================================================================
echo
echo "== T6.5 Order 360: tarix servisi, sahifa, ko'rinish =="
# =====================================================================
prepare app/Services/OrderHistory.php
cat > app/Services/OrderHistory.php <<'EOF'
<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderEditLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Order 360 uchun yagona tarix: holat o'zgarishlari (order_status_logs), tarkib va ma'lumot
 * o'zgarishlari (order_edit_logs) va pul voqealari (olindi, tasdiqlandi) vaqt bo'yicha.
 */
class OrderHistory
{
    private const EDIT_TITLES = [
        'item_added' => "Mahsulot qo'shildi",
        'item_removed' => "Mahsulot o'chirildi",
        'item_quantity' => "Mahsulot soni o'zgardi",
        'details' => "Ma'lumot o'zgardi",
        'items_changed' => "Tarkib o'zgardi",
    ];

    private const FIELDS = [
        'customer_name' => 'Qabul qiluvchi',
        'phone' => 'Telefon',
        'note' => 'Izoh',
        'delivery_method' => 'Yetkazish usuli',
        'payment_method' => "To'lov usuli",
        'address' => 'Manzil',
        'delivery_city' => 'Shahar',
        'delivery_street' => "Ko'cha",
        'delivery_house_number' => 'Uy',
        'delivery_apartment' => 'Kvartira',
        'delivery_entrance' => 'Kirish',
        'delivery_floor' => 'Qavat',
        'delivery_district' => 'Tuman',
        'delivery_region' => 'Viloyat',
        'delivery_postcode' => 'Indeks',
        'delivery_lat' => 'Kenglik (pin)',
        'delivery_lng' => 'Uzunlik (pin)',
        'delivery_fee' => 'Yetkazish haqi',
    ];

    private const ACTORS = [
        'customer' => 'Mijoz',
        'courier' => 'Kuryer',
        'staff' => 'Xodim',
        'system' => 'Tizim',
    ];

    /** @return Collection<int, array{at: Carbon, kind: string, title: string, lines: list<string>, actor: ?string, reason: ?string}> */
    public function for(Order $order): Collection
    {
        $entries = collect();

        foreach ($order->statusLogs()->with('actor:id,name')->get() as $log) {
            $from = $log->fromStatus()?->getLabel();
            $to = $log->toStatus()?->getLabel() ?? (string) $log->to_status;

            $entries->push([
                'at' => Carbon::instance($log->created_at),
                'kind' => 'status',
                'title' => $from !== null ? $from.' → '.$to : $to,
                'lines' => filled($log->note) ? [(string) $log->note] : [],
                'actor' => $this->actor($log->actor?->name, $log->actor_type),
                'reason' => null,
            ]);
        }

        foreach ($order->editLogs()->with('actor:id,name')->get() as $log) {
            $entries->push([
                'at' => Carbon::instance($log->created_at),
                'kind' => 'edit',
                'title' => self::EDIT_TITLES[$log->action] ?? 'Buyurtma o\'zgardi',
                'lines' => $this->lines($log),
                'actor' => $this->actor($log->actor?->name, $log->actor_type),
                'reason' => filled($log->reason) ? (string) $log->reason : null,
            ]);
        }

        if ($order->collected_at !== null) {
            $entries->push([
                'at' => Carbon::instance($order->collected_at),
                'kind' => 'money',
                'title' => 'Kuryer pul oldi',
                'lines' => [(string) $order->collected_amount],
                'actor' => null,
                'reason' => null,
            ]);
        }

        if ($order->confirmed_at !== null) {
            $entries->push([
                'at' => Carbon::instance($order->confirmed_at),
                'kind' => 'money',
                'title' => 'Kassir summani tasdiqladi',
                'lines' => [],
                'actor' => $order->confirmedBy?->name,
                'reason' => null,
            ]);
        }

        // PHP 8 saralashi barqaror: bir soniyadagi voqealar qo'shilish tartibida qoladi.
        return $entries->sortBy(fn (array $entry): int => $entry['at']->getTimestamp())->values();
    }

    /** @return list<string> */
    private function lines(OrderEditLog $log): array
    {
        $changes = (array) ($log->changes ?? []);
        $lines = [];

        foreach ((array) ($changes['ops'] ?? []) as $op) {
            $op = (array) $op;
            $name = trim((string) ($op['name'] ?? '').' / '.(string) ($op['variant'] ?? ''), ' /');

            $lines = [...$lines, ...match ($op['type'] ?? '') {
                'item_added' => [$name.' ×'.$this->text($op['quantity'] ?? '')],
                'item_removed' => [$name.' (−'.$this->text($op['quantity'] ?? '').')'],
                'item_quantity' => [$name.': '.$this->text($op['from'] ?? '').' → '.$this->text($op['to'] ?? '')],
                'details' => $this->fieldLines((array) ($op['fields'] ?? [])),
                default => [],
            }];
        }

        $from = (string) data_get($changes, 'totals.from.total_price', '');
        $to = (string) data_get($changes, 'totals.to.total_price', '');

        if ($from !== '' && $to !== '' && $from !== $to) {
            $lines[] = 'Jami: '.$from.' → '.$to;
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return list<string>
     */
    private function fieldLines(array $fields): array
    {
        $lines = [];

        foreach ($fields as $column => $change) {
            $change = (array) $change;
            $lines[] = (self::FIELDS[$column] ?? (string) $column).': '.$this->text($change['from'] ?? null).' → '.$this->text($change['to'] ?? null);
        }

        return $lines;
    }

    private function text(mixed $value): string
    {
        return $value === null || $value === '' ? '—' : (string) $value;
    }

    private function actor(?string $name, ?string $type): ?string
    {
        $label = self::ACTORS[(string) $type] ?? null;

        return match (true) {
            $name !== null && $label !== null => $name.' ('.$label.')',
            $name !== null => $name,
            default => $label,
        };
    }
}
EOF

prepare app/Filament/Resources/Orders/Pages/Concerns/EditsOrder360.php
cat > app/Filament/Resources/Orders/Pages/Concerns/EditsOrder360.php <<'EOF'
<?php

namespace App\Filament\Resources\Orders\Pages\Concerns;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Services\OrderEditor;
use App\Services\OrderStateMachine;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Order 360 amallari: holat, mijoz ma'lumoti, manzil + pin, mahsulot qo'shish/soni/o'chirish.
 * Hammasi OrderEditor va OrderStateMachine orqali (ombor, jami, tarix, audit bir joyda). Sabab har amalda majburiy.
 */
trait EditsOrder360
{
    /** Xodim tahrirlay oladimi: yakunlanmagan buyurtma va OrderPolicy::update. */
    public function canEditOrder(): bool
    {
        $order = $this->getRecord();

        return auth()->user()?->can('update', $order) === true && ! $order->status->isFinal();
    }

    /**
     * Qo'lda o'tkazish mumkin bo'lgan holatlar. Delivered va Completed kuryer va kassa orqali o'tadi:
     * pul yozuvi (kassa kitobi) shu oqimsiz yaratilmaydi.
     *
     * @return array<string, string>
     */
    public function statusChoices(): array
    {
        $order = $this->getRecord();
        $machine = app(OrderStateMachine::class);
        $choices = [];

        foreach (OrderStatus::cases() as $status) {
            if (in_array($status, [OrderStatus::Delivered, OrderStatus::Completed], true)) {
                continue;
            }

            if ($machine->can($order->status, $status, true)) {
                $choices[$status->value] = $status->getLabel();
            }
        }

        return $choices;
    }

    public function statusAction(): Action
    {
        return Action::make('status')
            ->label("Holatni o'zgartirish")
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->modalHeading(fn (): string => 'Holat: '.$this->getRecord()->number)
            ->modalDescription("Bekor qilinsa mahsulotlar omborga qaytadi. «Topshirildi» va «Yakunlandi» kuryer va kassa orqali o'tadi.")
            ->visible(fn (): bool => $this->canEditOrder())
            ->schema([
                Select::make('status')->label('Yangi holat')->options(fn (): array => $this->statusChoices())->required(),
                $this->reasonField(),
            ])
            ->action(function (array $data): void {
                $this->guardEdit();

                $to = OrderStatus::tryFrom((string) ($data['status'] ?? ''));
                abort_unless($to !== null && array_key_exists($to->value, $this->statusChoices()), 422);

                $this->runEdit(
                    fn () => app(OrderStateMachine::class)->transition($this->getRecord(), $to, auth()->user(), 'staff', (string) $data['reason'], force: true),
                    "Holat o'zgartirildi",
                );
            });
    }

    public function detailsAction(): Action
    {
        return Action::make('details')
            ->label("Ma'lumotni tahrirlash")
            ->icon('heroicon-o-pencil-square')
            ->color('gray')
            ->modalHeading("Mijoz va to'lov ma'lumoti")
            ->visible(fn (): bool => $this->canEditOrder())
            ->fillForm(fn (): array => [
                'name' => $this->getRecord()->customer_name,
                'phone' => $this->getRecord()->phone,
                'delivery_method' => $this->getRecord()->delivery_method,
                'payment_method' => $this->getRecord()->payment_method,
                'note' => $this->getRecord()->note,
            ])
            ->schema([
                TextInput::make('name')->label('Qabul qiluvchi')->required()->maxLength(120),
                TextInput::make('phone')->label('Telefon')->required()->maxLength(32),
                Select::make('delivery_method')->label('Yetkazish usuli')->options(fn (): array => $this->methodOptions('shop.delivery_methods')),
                Select::make('payment_method')->label("To'lov usuli")->options(fn (): array => $this->methodOptions('shop.payment_methods')),
                TextInput::make('fee')->label("Yetkazish haqi (bo'sh qoldirsangiz qoida bo'yicha)")->numeric()->minValue(0)->maxValue(9999),
                Textarea::make('note')->label('Izoh')->maxLength(1000),
                $this->reasonField(),
            ])
            ->action(function (array $data): void {
                $this->guardEdit();

                $input = ['name' => $data['name'], 'phone' => $data['phone'], 'note' => $data['note'] ?? null];

                foreach (['delivery_method', 'payment_method'] as $key) {
                    if (filled($data[$key] ?? null)) {
                        $input[$key] = $data[$key];
                    }
                }

                if (filled($data['fee'] ?? null)) {
                    $input['delivery_fee'] = $data['fee'];
                }

                $this->runEdit(
                    fn () => app(OrderEditor::class)->updateDetails($this->getRecord(), $input, auth()->user(), OrderEditor::STAFF, (string) $data['reason']),
                    "Ma'lumot saqlandi",
                );
            });
    }

    public function addressAction(): Action
    {
        return Action::make('address')
            ->label('Manzil va pin')
            ->icon('heroicon-o-map-pin')
            ->color('gray')
            ->modalHeading('Manzil va xaritadagi pin')
            ->modalDescription("Pin (kenglik va uzunlik) ikkalasi birga kiritiladi. Kuryer xaritasi shu nuqtaga olib boradi.")
            ->visible(fn (): bool => $this->canEditOrder())
            ->fillForm(function (): array {
                $order = $this->getRecord();

                return [
                    'city' => $order->delivery_city,
                    'address' => $order->delivery_street,
                    'house_number' => $order->delivery_house_number,
                    'apartment' => $order->delivery_apartment,
                    'entrance' => $order->delivery_entrance,
                    'floor' => $order->delivery_floor,
                    'district' => $order->delivery_district,
                    'delivery_lat' => $order->delivery_lat,
                    'delivery_lng' => $order->delivery_lng,
                ];
            })
            ->schema([
                TextInput::make('city')->label('Shahar')->maxLength(50),
                TextInput::make('address')->label("Ko'cha")->maxLength(150),
                TextInput::make('house_number')->label('Uy')->maxLength(20),
                TextInput::make('apartment')->label('Kvartira')->maxLength(50),
                TextInput::make('entrance')->label('Kirish')->maxLength(20),
                TextInput::make('floor')->label('Qavat')->maxLength(10),
                TextInput::make('district')->label('Tuman')->maxLength(80),
                TextInput::make('delivery_lat')->label('Kenglik (lat)')->numeric(),
                TextInput::make('delivery_lng')->label('Uzunlik (lng)')->numeric(),
                $this->reasonField(),
            ])
            ->action(function (array $data): void {
                $this->guardEdit();

                $input = [];
                foreach (['city', 'address', 'house_number', 'apartment', 'entrance', 'floor', 'district', 'delivery_lat', 'delivery_lng'] as $key) {
                    $value = $data[$key] ?? null;
                    $input[$key] = $value === '' ? null : $value;
                }

                $this->runEdit(
                    fn () => app(OrderEditor::class)->updateDetails($this->getRecord(), $input, auth()->user(), OrderEditor::STAFF, (string) $data['reason']),
                    'Manzil saqlandi',
                );
            });
    }

    public function addItemAction(): Action
    {
        return Action::make('addItem')
            ->label("Mahsulot qo'shish")
            ->icon('heroicon-o-plus')
            ->color('primary')
            ->modalHeading("Mahsulot qo'shish")
            ->modalDescription("Omborda bor va sotuvdagi mahsulotlar. Shu mahsulot buyurtmada bo'lsa uning soni oshadi.")
            ->visible(fn (): bool => $this->canEditOrder())
            ->schema([
                Select::make('variant_id')
                    ->label('Mahsulot (ID, nomi)')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => $this->variantOptions($search))
                    ->getOptionLabelUsing(fn ($value): ?string => $this->variantLabel((int) $value))
                    ->required(),
                TextInput::make('quantity')->label('Soni')->numeric()->integer()->minValue(1)->default(1)->required(),
                $this->reasonField(),
            ])
            ->action(function (array $data): void {
                $this->guardEdit();

                $this->runEdit(
                    fn () => app(OrderEditor::class)->addItem($this->getRecord(), (int) $data['variant_id'], (int) $data['quantity'], auth()->user(), OrderEditor::STAFF, (string) $data['reason']),
                    "Mahsulot qo'shildi",
                );
            });
    }

    public function qtyAction(): Action
    {
        return Action::make('qty')
            ->label("Sonini o'zgartirish")
            ->icon('heroicon-o-pencil')
            ->modalHeading("Mahsulot sonini o'zgartirish")
            ->modalDescription("O'chirish uchun alohida «O'chirish» tugmasidan foydalaning.")
            ->visible(fn (): bool => $this->canEditOrder())
            ->fillForm(fn (array $arguments): array => [
                'quantity' => (int) $this->getRecord()->items()->whereKey((int) ($arguments['item'] ?? 0))->value('quantity'),
            ])
            ->schema([
                TextInput::make('quantity')->label('Yangi soni')->numeric()->integer()->minValue(1)->required(),
                $this->reasonField(),
            ])
            ->action(function (array $arguments, array $data): void {
                $this->guardEdit();

                $this->runEdit(
                    fn () => app(OrderEditor::class)->setQuantity($this->getRecord(), (int) ($arguments['item'] ?? 0), (int) $data['quantity'], auth()->user(), OrderEditor::STAFF, (string) $data['reason']),
                    "Soni o'zgardi",
                );
            });
    }

    public function removeItemAction(): Action
    {
        return Action::make('removeItem')
            ->label("O'chirish")
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading("Mahsulotni buyurtmadan o'chirasizmi?")
            ->modalDescription("Mahsulot omborga qaytadi va jami summa qayta hisoblanadi. Oxirgi mahsulotni o'chirib bo'lmaydi: buyurtmani bekor qiling.")
            ->visible(fn (): bool => $this->canEditOrder())
            ->schema([$this->reasonField()])
            ->action(function (array $arguments, array $data): void {
                $this->guardEdit();

                $this->runEdit(
                    fn () => app(OrderEditor::class)->removeItem($this->getRecord(), (int) ($arguments['item'] ?? 0), auth()->user(), OrderEditor::STAFF, (string) $data['reason']),
                    "Mahsulot o'chirildi",
                );
            });
    }

    protected function reasonField(): TextInput
    {
        return TextInput::make('reason')->label('Sabab (majburiy)')->required()->maxLength(200);
    }

    protected function guardEdit(): void
    {
        abort_unless($this->canEditOrder(), 403);
    }

    /** @return array<string, string> */
    protected function methodOptions(string $configKey): array
    {
        return collect((array) config($configKey))->map(fn ($method, $key): string => (string) ($method['name'] ?? $key))->all();
    }

    /** @return array<int, string> */
    protected function variantOptions(string $search): array
    {
        $term = trim($search);
        $like = '%'.addcslashes($term, '%_\\').'%';

        return ProductVariant::query()
            ->with('product:id,name')
            ->where('is_active', true)
            ->where('stock', '>', 0)
            ->whereHas('product', fn ($product) => $product->active())
            ->when($term !== '', function ($query) use ($like, $term): void {
                $query->where(function ($inner) use ($like, $term): void {
                    $inner->where('name', 'like', $like)
                        ->orWhereHas('product', fn ($product) => $product->where('name', 'like', $like));

                    if (ctype_digit($term)) {
                        $inner->orWhere('id', (int) $term)->orWhere('product_id', (int) $term);
                    }
                });
            })
            ->orderBy('product_id')
            ->limit(30)
            ->get()
            ->mapWithKeys(fn (ProductVariant $variant): array => [$variant->id => $this->variantText($variant)])
            ->all();
    }

    protected function variantLabel(int $id): ?string
    {
        $variant = ProductVariant::query()->with('product:id,name')->find($id);

        return $variant ? $this->variantText($variant) : null;
    }

    private function variantText(ProductVariant $variant): string
    {
        return 'P'.$variant->product_id.'·V'.$variant->id.' · '.($variant->product?->name ?? '?').' / '.$variant->name
            .' (qoldiq '.rtrim(rtrim((string) $variant->stock, '0'), '.').')';
    }

    /** Servis xatosi bildirishnoma bo'lib chiqadi, muvaffaqiyatda yozuv yangilanadi. */
    protected function runEdit(callable $callback, string $success): void
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            Notification::make()->title((string) collect($e->errors())->flatten()->first())->danger()->send();

            return;
        } catch (AuthorizationException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        $this->refreshRecord();
        Notification::make()->title($success)->success()->send();
    }

    public function refreshRecord(): void
    {
        /** @var Order $order */
        $order = $this->getRecord();
        $order->refresh();

        unset($this->lines, $this->history);
    }
}
EOF

prepare app/Filament/Resources/Orders/Pages/Order360.php
cat > app/Filament/Resources/Orders/Pages/Order360.php <<'EOF'
<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\Actions\CourierAssignActions;
use App\Filament\Resources\Orders\Actions\EtaActions;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\Concerns\EditsOrder360;
use App\Services\OrderHistory;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * Order 360: buyurtma, mijoz, kuryer, manzil (pin), mahsulotlar, narxlar, to'lov va tarix bir ekranda.
 * Support xodimi mijoz telefon qilganda shu yerdan hamma narsani o'zgartiradi (sabab bilan, OrderEditor orqali).
 */
class Order360 extends ViewRecord
{
    use EditsOrder360;

    protected static string $resource = OrderResource::class;

    protected string $view = 'filament.resources.orders.order-360';

    /** ViewRecord shakl to'ldirishini o'tkazib yuboramiz: sahifa o'z ko'rinishini chizadi. */
    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        $this->authorizeAccess();
    }

    public function getTitle(): string|Htmlable
    {
        return 'Order 360 · '.$this->getRecord()->number;
    }

    protected function getHeaderActions(): array
    {
        $refresh = fn ($livewire) => $livewire->refreshRecord();

        return [
            CourierAssignActions::assign()->after($refresh),
            CourierAssignActions::unassign()->after($refresh),
            EtaActions::change()->after($refresh),
        ];
    }

    /** Buyurtma qatorlari (har safar bazadan: o'zgargandan keyin eskirgan bo'lmasin). */
    #[Computed]
    public function lines(): Collection
    {
        return $this->getRecord()->items()->with('variant:id,product_id')->orderBy('id')->get();
    }

    /** Holat, tarkib va pul voqealari birlashgan tarix. */
    #[Computed]
    public function history(): Collection
    {
        return app(OrderHistory::class)->for($this->getRecord());
    }
}
EOF

mkdir -p resources/views/filament/resources/orders
prepare resources/views/filament/resources/orders/order-360.blade.php
cat > resources/views/filament/resources/orders/order-360.blade.php <<'EOF'
<x-filament-panels::page>
    @include('filament.partials.pos-styles')

    @php
        $order = $this->getRecord();
        $money = fn ($value) => \App\Support\CourierText::money($value);
        $tz = \App\Support\LocalDay::timezone();
        $at = fn ($value) => $value?->copy()->timezone($tz)->format('d.m.Y H:i') ?? '—';
        $canEdit = $this->canEditOrder();
        $courier = $order->courier()->with('user:id,name')->first();
        $qty = fn ($value) => rtrim(rtrim((string) $value, '0'), '.');
    @endphp

    <style>
        .o360 { display: flex; flex-direction: column; gap: 1rem; }
        .o360-top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; }
        .o360-top h2 { margin: 0; font-size: 1.6rem; font-weight: 800; }
        .o360-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(19rem, 1fr)); gap: 1rem; }
        .o360-row { display: flex; justify-content: space-between; gap: 1rem; padding: .35rem 0; border-bottom: 1px dashed var(--pos-line); }
        .o360-row span:first-child { opacity: .62; }
        .o360-row span:last-child { text-align: right; word-break: break-word; }
        .o360-actions { display: flex; flex-wrap: wrap; gap: .4rem; margin-top: .85rem; }
        .o360-table { width: 100%; border-collapse: collapse; }
        .o360-table th { text-align: left; font-size: .7rem; letter-spacing: .08em; text-transform: uppercase; opacity: .6; padding: .4rem .5rem; }
        .o360-table td { padding: .55rem .5rem; border-top: 1px solid var(--pos-line); vertical-align: middle; }
        .o360-table .num { text-align: right; white-space: nowrap; }
        .o360-total td { font-weight: 700; }
        .o360-line { opacity: .62; text-decoration: line-through; }
        .o360-history { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: .6rem; }
        .o360-history li { padding: .65rem .85rem; border-radius: .8rem; border: 1px solid var(--pos-line); border-left-width: 4px; }
        .o360-history li.k-status { border-left-color: var(--pos-blue); }
        .o360-history li.k-edit { border-left-color: var(--pos-amber); }
        .o360-history li.k-money { border-left-color: var(--pos-green); }
        .o360-history small { display: block; opacity: .62; }
        .o360-history ul { margin: .3rem 0 0; padding-left: 1.1rem; font-size: .85rem; }
    </style>

    <div class="pos o360">
        <div class="o360-top">
            <h2>{{ $order->number }}</h2>
            <span class="pos-order-badges">
                <x-filament::badge :color="$order->status->getColor()">{{ $order->status->getLabel() }}</x-filament::badge>
                @if ($order->payment_status)
                    <x-filament::badge color="gray">{{ $order->payment_status->label() }}</x-filament::badge>
                @endif
            </span>
            <span class="pos-muted">Yaratildi: {{ $at($order->created_at) }}</span>
            @if ($canEdit)
                <button type="button" class="pos-btn pos-btn-blue" wire:click="mountAction('status')">Holatni o'zgartirish</button>
            @endif
        </div>

        <div class="o360-grid">
            <section class="pos-panel">
                <h2 class="pos-h2">Mijoz</h2>
                <div class="o360-row"><span>Qabul qiluvchi</span><span>{{ $order->customer_name ?: '—' }}</span></div>
                <div class="o360-row"><span>Telefon</span><span>@if ($order->phone)<a href="tel:{{ $order->phone }}">{{ $order->phone }}</a>@else — @endif</span></div>
                <div class="o360-row"><span>Hisob</span><span>{{ $order->user?->email ?? $order->user?->name ?? '—' }}</span></div>
                <div class="o360-row"><span>Yetkazish usuli</span><span>{{ $order->delivery_method ?: '—' }}</span></div>
                <div class="o360-row"><span>To'lov usuli</span><span>{{ $order->payment_method ?: '—' }}</span></div>
                <div class="o360-row"><span>Izoh</span><span>{{ $order->note ?: '—' }}</span></div>
                @if ($canEdit)
                    <div class="o360-actions"><button type="button" class="pos-btn pos-btn-ghost" wire:click="mountAction('details')">Ma'lumotni tahrirlash</button></div>
                @endif
            </section>

            <section class="pos-panel">
                <h2 class="pos-h2">Manzil</h2>
                <div class="o360-row"><span>Manzil</span><span>{{ $order->address ?: '—' }}</span></div>
                <div class="o360-row"><span>Kvartira / kirish / qavat</span><span>{{ collect([$order->delivery_apartment, $order->delivery_entrance, $order->delivery_floor])->map(fn ($v) => $v ?: '—')->implode(' / ') }}</span></div>
                <div class="o360-row">
                    <span>Pin</span>
                    <span>
                        @if ($order->hasLocation())
                            {{ $order->delivery_lat }}, {{ $order->delivery_lng }}
                            · <a href="{{ $order->map_url }}" target="_blank" rel="noopener">xarita</a>
                        @else
                            yo'q
                        @endif
                    </span>
                </div>
                @if ($canEdit)
                    <div class="o360-actions"><button type="button" class="pos-btn pos-btn-ghost" wire:click="mountAction('address')">Manzil va pin</button></div>
                @endif
            </section>

            <section class="pos-panel">
                <h2 class="pos-h2">Kuryer va pul</h2>
                <div class="o360-row"><span>Kuryer</span><span>{{ $courier?->user?->name ?? "biriktirilmagan" }}</span></div>
                <div class="o360-row"><span>Kuryer telefoni</span><span>@if ($courier?->phone)<a href="tel:{{ $courier->phone }}">{{ $courier->phone }}</a>@else — @endif</span></div>
                <div class="o360-row"><span>Biriktirilgan</span><span>{{ $at($order->assigned_at) }}</span></div>
                <div class="o360-row"><span>ETA</span><span>{{ $at($order->eta_at) }}</span></div>
                <div class="o360-row"><span>Olinadigan summa</span><span>{{ $money($order->cash_due) }}</span></div>
                <div class="o360-row"><span>Kuryer olgan</span><span>{{ $order->collected_amount !== null ? $money($order->collected_amount) : '—' }}</span></div>
                <div class="o360-row"><span>Tasdiqlagan</span><span>{{ $order->confirmedBy?->name ?? '—' }} · {{ $at($order->confirmed_at) }}</span></div>
                <p class="pos-muted" style="margin: .6rem 0 0">Kuryer biriktirish, almashtirish va ETA sahifa tepasidagi tugmalarda.</p>
            </section>
        </div>

        <section class="pos-panel">
            <div class="pos-panel-head">
                <h2 class="pos-h2">Mahsulotlar</h2>
                @if ($canEdit)
                    <button type="button" class="pos-btn pos-btn-green" wire:click="mountAction('addItem')">+ Mahsulot qo'shish</button>
                @endif
            </div>
            <div style="overflow-x: auto">
                <table class="o360-table">
                    <thead>
                        <tr><th>ID</th><th>Mahsulot</th><th class="num">Narx</th><th class="num">Soni</th><th class="num">Summa</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($this->lines as $item)
                            <tr wire:key="line-{{ $item->id }}" class="{{ $item->is_unavailable ? 'o360-line' : '' }}">
                                <td><span class="pos-id">P{{ $item->variant?->product_id ?? '?' }}·V{{ $item->product_variant_id ?? '?' }}</span></td>
                                <td>
                                    {{ $item->product_name }} / {{ $item->variant_name }}
                                    @if ($item->is_unavailable) <x-filament::badge color="danger" size="sm">Yo'q{{ $item->unavailable_reason ? ': '.$item->unavailable_reason : '' }}</x-filament::badge> @endif
                                </td>
                                <td class="num">{{ $money($item->price) }}</td>
                                <td class="num">× {{ $qty($item->quantity) }}</td>
                                <td class="num">{{ $money((float) $item->price * (float) $item->quantity) }}</td>
                                <td class="num">
                                    @if ($canEdit)
                                        <button type="button" class="pos-btn pos-btn-ghost" wire:click="mountAction('qty', { item: {{ $item->id }} })">✎</button>
                                        <button type="button" class="pos-btn pos-btn-ghost" wire:click="mountAction('removeItem', { item: {{ $item->id }} })">✕</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="o360-total"><td colspan="4" class="num">Mahsulotlar</td><td class="num">{{ $money($order->subtotal) }}</td><td></td></tr>
                        <tr class="o360-total"><td colspan="4" class="num">Soliq</td><td class="num">{{ $money($order->tax) }}</td><td></td></tr>
                        <tr class="o360-total"><td colspan="4" class="num">Yetkazish haqi</td><td class="num">{{ $money($order->delivery_fee) }}</td><td></td></tr>
                        <tr class="o360-total"><td colspan="4" class="num">Jami</td><td class="num">{{ $money($order->total_price) }}</td><td></td></tr>
                    </tfoot>
                </table>
            </div>
            @if (! $canEdit)
                <p class="pos-muted" style="margin: .75rem 0 0">Yakunlangan yoki bekor qilingan buyurtma tahrirlanmaydi.</p>
            @endif
        </section>

        <section class="pos-panel">
            <h2 class="pos-h2" style="margin-bottom: .85rem">Tarix</h2>
            <ul class="o360-history">
                @forelse ($this->history->reverse() as $entry)
                    <li class="k-{{ $entry['kind'] }}">
                        <b>{{ $entry['title'] }}</b>
                        <small>{{ $at($entry['at']) }}@if ($entry['actor']) · {{ $entry['actor'] }}@endif</small>
                        @if ($entry['lines'] !== [])
                            <ul>@foreach ($entry['lines'] as $line)<li style="border: 0; padding: 0">{{ $line }}</li>@endforeach</ul>
                        @endif
                        @if ($entry['reason']) <small>Sabab: {{ $entry['reason'] }}</small> @endif
                    </li>
                @empty
                    <li class="pos-muted">Tarix hali yo'q.</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-filament-panels::page>
EOF

# Resource: yangi sahifa marshruti
IFS= read -r -d '' OLD <<'EOF' || true
            'edit' => EditOrder::route('/{record}/edit'),
EOF
IFS= read -r -d '' NEW <<'EOF' || true
            'edit' => EditOrder::route('/{record}/edit'),
            '360' => Order360::route('/{record}/360'),
EOF
swap app/Filament/Resources/Orders/OrderResource.php "Order360::route"

IFS= read -r -d '' OLD <<'EOF' || true
use App\Filament\Resources\Orders\Pages\ListOrders;
EOF
IFS= read -r -d '' NEW <<'EOF' || true
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\Order360;
EOF
swap app/Filament/Resources/Orders/OrderResource.php "Pages\\Order360;"

# Ro'yxat jadvali va tahrir sahifasidan Order 360 ga o'tish
IFS= read -r -d '' OLD <<'EOF' || true
                EditAction::make(),
EOF
IFS= read -r -d '' NEW <<'EOF' || true
                EditAction::make(),
                \Filament\Actions\Action::make('order360')
                    ->label('Order 360')
                    ->icon('heroicon-o-eye')
                    ->url(fn (\App\Models\Order $record): string => \App\Filament\Resources\Orders\OrderResource::getUrl('360', ['record' => $record])),
EOF
swap app/Filament/Resources/Orders/Tables/OrdersTable.php "order360"

IFS= read -r -d '' OLD <<'EOF' || true
            EtaActions::change(),
EOF
IFS= read -r -d '' NEW <<'EOF' || true
            EtaActions::change(),
            \Filament\Actions\Action::make('open360')
                ->label('Order 360')
                ->icon('heroicon-o-eye')
                ->color('gray')
                ->url(fn (): string => OrderResource::getUrl('360', ['record' => $this->getRecord()])),
EOF
swap app/Filament/Resources/Orders/Pages/EditOrder.php "open360"

# =====================================================================
echo
echo "== T6.6 Order 360 testlari =="
# =====================================================================
if stub_needed tests/Feature/CourierOrder360Test.php; then
cat > tests/Feature/CourierOrder360Test.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\Order360;
use App\Models\Order;
use App\Models\OrderEditLog;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\OrderEditor;
use App\Services\OrderHistory;
use App\Services\OrderStateMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CourierOrder360Test extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->variant = $this->variant('Green apple', '1 kg', 20);
    }

    private function variant(string $product, string $name, int $stock): ProductVariant
    {
        $model = Product::factory()->create(['name' => $product]);
        $model->forceFill(['approval_status' => 'approved'])->save();

        return ProductVariant::factory()->for($model)->create([
            'name' => $name, 'price' => '10.00', 'discount_percentage' => null, 'stock' => $stock, 'is_active' => true,
        ]);
    }

    private function order(OrderStatus $status = OrderStatus::Preparing): Order
    {
        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'subtotal' => '20.00',
            'total_price' => '20.00',
            'cash_due' => '20.00',
            'phone' => '+998901234567',
            'address' => 'Amir Temur 1, Tashkent',
        ]);
        $order->items()->create([
            'product_variant_id' => $this->variant->id,
            'product_name' => 'Green apple',
            'variant_name' => '1 kg',
            'price' => '10.00',
            'quantity' => 2,
        ]);
        $this->variant->decrement('stock', 2);

        return $order;
    }

    private function page(Order $order, ?User $user = null)
    {
        return Livewire::actingAs($user ?? User::factory()->admin()->create())
            ->test(Order360::class, ['record' => $order->getRouteKey()]);
    }

    public function test_staff_open_the_360_page_and_customers_do_not(): void
    {
        $order = $this->order();
        $url = OrderResource::getUrl('360', ['record' => $order]);

        foreach ([User::factory()->admin(), User::factory()->moderator(), User::factory()->operator()] as $staff) {
            $this->actingAs($staff->create())->get($url)
                ->assertOk()
                ->assertSee($order->number)
                ->assertSee('P'.$this->variant->product_id.'·V'.$this->variant->id);
        }

        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    }

    public function test_a_quantity_change_goes_through_the_editor_with_a_reason(): void
    {
        $order = $this->order();
        $item = $order->items()->firstOrFail();
        $admin = User::factory()->admin()->create();

        $this->page($order, $admin)
            ->callAction('qty', data: ['quantity' => 5, 'reason' => 'Mijoz telefon qildi'], arguments: ['item' => $item->id])
            ->assertHasNoActionErrors();

        $this->assertEquals(5, $item->fresh()->quantity);
        $this->assertSame('50.00', (string) $order->fresh()->subtotal);
        $this->assertEquals(15, $this->variant->fresh()->stock);

        $log = OrderEditLog::query()->where('order_id', $order->id)->latest('id')->firstOrFail();
        $this->assertSame('staff', $log->actor_type);
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame('Mijoz telefon qildi', $log->reason);
    }

    public function test_the_reason_is_required_for_every_edit(): void
    {
        $order = $this->order();
        $item = $order->items()->firstOrFail();

        $this->page($order)
            ->callAction('qty', data: ['quantity' => 5, 'reason' => ''], arguments: ['item' => $item->id])
            ->assertHasActionErrors(['reason' => 'required']);

        $this->assertEquals(2, $item->fresh()->quantity);
    }

    public function test_an_operator_can_edit_too(): void
    {
        $order = $this->order();
        $item = $order->items()->firstOrFail();

        $this->page($order, User::factory()->operator()->create())
            ->callAction('qty', data: ['quantity' => 3, 'reason' => 'Mijoz so\'radi'], arguments: ['item' => $item->id]);

        $this->assertEquals(3, $item->fresh()->quantity);
    }

    public function test_a_product_can_be_added_and_removed(): void
    {
        $order = $this->order();
        $second = $this->variant('Red pear', '500 g', 10);

        $page = $this->page($order);
        $page->callAction('addItem', data: ['variant_id' => $second->id, 'quantity' => 2, 'reason' => "Qo'shimcha so'radi"])
            ->assertHasNoActionErrors();

        $this->assertSame(2, $order->items()->count());
        $this->assertEquals(8, $second->fresh()->stock);

        $added = $order->items()->where('product_variant_id', $second->id)->firstOrFail();
        $page->callAction('removeItem', data: ['reason' => 'Fikridan qaytdi'], arguments: ['item' => $added->id]);

        $this->assertSame(1, $order->items()->count());
        $this->assertEquals(10, $second->fresh()->stock);
    }

    public function test_the_address_and_pin_are_saved(): void
    {
        $order = $this->order();

        $this->page($order)
            ->callAction('address', data: [
                'city' => 'Tashkent', 'address' => 'Amir Temur', 'house_number' => '1',
                'delivery_lat' => '41.2995', 'delivery_lng' => '69.2401', 'reason' => 'Mijoz aniqlashtirdi',
            ])
            ->assertHasNoActionErrors();

        $fresh = $order->fresh();
        $this->assertEquals(41.2995, (float) $fresh->delivery_lat);
        $this->assertEquals(69.2401, (float) $fresh->delivery_lng);
        $this->assertTrue($fresh->hasLocation());
    }

    public function test_the_status_goes_through_the_state_machine_and_never_to_completed(): void
    {
        $order = $this->order(OrderStatus::Preparing);
        $page = $this->page($order);

        $choices = $page->instance()->statusChoices();
        $this->assertArrayHasKey('ready', $choices);
        $this->assertArrayNotHasKey('completed', $choices);
        $this->assertArrayNotHasKey('delivered', $choices);

        $page->callAction('status', data: ['status' => 'ready', 'reason' => 'Tayyor bo\'ldi']);

        $this->assertSame(OrderStatus::Ready, $order->fresh()->status);
        $log = $order->statusLogs()->get()->last();
        $this->assertSame('staff', $log->actor_type);
        $this->assertSame('Tayyor bo\'ldi', $log->note);
    }

    public function test_a_closed_order_cannot_be_edited(): void
    {
        $order = $this->order(OrderStatus::Completed);

        $this->assertFalse($this->page($order)->instance()->canEditOrder());
    }

    public function test_the_history_merges_status_and_edit_entries(): void
    {
        $order = $this->order(OrderStatus::Pending);
        $admin = User::factory()->admin()->create();
        $item = $order->items()->firstOrFail();

        app(OrderStateMachine::class)->transition($order, OrderStatus::Confirmed, $admin, 'staff', 'Qabul');
        app(OrderEditor::class)->setQuantity($order, $item->id, 4, $admin, OrderEditor::STAFF, 'Mijoz oshirdi');

        $history = app(OrderHistory::class)->for($order->fresh());

        $this->assertContains('status', $history->pluck('kind')->all());
        $edit = $history->firstWhere('kind', 'edit');
        $this->assertNotNull($edit);
        $this->assertSame('Mijoz oshirdi', $edit['reason']);
        $this->assertStringContainsString('Green apple', implode(' ', $edit['lines']));
    }
}
EOF
fi

cat <<'EOF'

T6.0, T6.4, T6.5, T6.6 tayyor (T6.2 va T6.3 allaqachon bor edi, tekshirildi).

Tekshirish:
  ./vendor/bin/sail pint
  ./vendor/bin/sail artisan test --filter=LocalDay
  ./vendor/bin/sail artisan test --filter=CourierCashierFilters
  ./vendor/bin/sail artisan test --filter=CourierOrder360
  ./vendor/bin/sail artisan test --filter=CourierCashierPage
  ./vendor/bin/sail artisan test --filter=OrderStateMachine
  ./vendor/bin/sail artisan test --filter=AdminShop
  ./vendor/bin/sail artisan test

Panel:
  /admin/cashier             kassa: yangi filtr qatori (holat, kuryer, sana)
  /admin/orders/{id}/360     Order 360 (kassa kartasidagi raqam va «Ko'rish» shu sahifaga olib boradi)

Eslatma: Filament 5 test yordamchilari (callAction nomli argumentlari) loyihadagi mavjud testlar uslubida yozilgan.
Agar biror test Filament versiyasi tufayli yiqilsa, xato matnini yuboring: moslashtiramiz.
Keyingi: F7 skriptlari (kuryer-f7-t1 ... t6) allaqachon ishga tushirilgan bo'lsa, qayta ishga tushirish shart emas.
EOF
