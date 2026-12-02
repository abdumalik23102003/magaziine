#!/usr/bin/env bash
set -euo pipefail

[ -f artisan ] || { echo "XATO: loyiha ildizida (artisan turgan papkada) ishga tushiring."; exit 1; }
[ -f "app/Services/OrderAssignmentService.php" ] || { echo "XATO: avval kuryer-f5-t1-biriktirish.sh ni ishga tushiring."; exit 1; }

BK="storage/app/script-backups/$(date +%Y%m%d-%H%M%S)-f5t2"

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

prepare app/Support/OrderTimeline.php
cat > app/Support/OrderTimeline.php <<'EOF'
<?php

namespace App\Support;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Mijozga ko'rinadigan buyurtma yo'li: bosqichlar vaqtlari bilan, ETA, kuryer (sayt, Mini App va bot bir joydan).
 * Kuryer ismi va telefoni faqat kuryer qo'lidagi holatlarda (assigned, on_the_way, arrived) ko'rsatiladi.
 */
final class OrderTimeline
{
    /** bosqich => [holatlar, ikonka] */
    private const STEPS = [
        'received' => [['pending', 'confirmed'], 'bi-receipt'],
        'preparing' => [['preparing', 'ready'], 'bi-basket'],
        'assigned' => [['assigned'], 'bi-person-check'],
        'on_the_way' => [['on_the_way'], 'bi-truck'],
        'arrived' => [['arrived'], 'bi-geo-alt'],
        'delivered' => [['delivered', 'completed'], 'bi-check-lg'],
    ];

    /**
     * @return array{
     *     steps: list<array{key: string, label: string, icon: string, done: bool, current: bool, at: ?string}>,
     *     closed: ?array{label: string, at: ?string},
     *     eta: ?string,
     *     courier: ?array{name: string, phone: string, tel: string},
     *     location_url: ?string
     * }
     */
    public static function for(Order $order, ?string $locale = null): array
    {
        $logs = $order->statusLogs()->get();
        $closed = in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Failed], true);
        $reached = $closed ? self::furthest($logs) : self::index($order->status->value);
        $steps = [];
        $position = 0;

        foreach (self::STEPS as $key => [$statuses, $icon]) {
            $done = $position <= $reached;
            $entered = $done
                ? $logs->last(fn ($log): bool => in_array($log->to_status, $statuses, true) && ! in_array($log->from_status, $statuses, true))
                : null;

            $steps[] = [
                'key' => $key,
                'label' => (string) __('timeline.'.$key, [], $locale),
                'icon' => $icon,
                'done' => $done,
                'current' => ! $closed && $position === $reached,
                'at' => self::time($entered?->created_at),
            ];
            $position++;
        }

        $courier = self::courier($order);

        return [
            'steps' => $steps,
            'closed' => $closed ? [
                'label' => (string) __('timeline.'.$order->status->value, [], $locale),
                'at' => self::time($logs->last(fn ($log): bool => $log->to_status === $order->status->value)?->created_at),
            ] : null,
            'eta' => ! $closed && $reached < self::index('arrived') ? self::time($order->eta_at) : null,
            'courier' => $courier,
            'location_url' => $courier !== null && class_exists(\App\Services\CourierLocationService::class)
                ? app(\App\Services\CourierLocationService::class)->urlFor($order)
                : null,
        ];
    }

    /** Bot uchun qisqa matn qatorlari (HTML). Joriy ilova tili ishlatiladi. @return list<string> */
    public static function botLines(Order $order): array
    {
        $data = self::for($order);
        $lines = [];

        foreach ($data['steps'] as $step) {
            if (! $step['done'] || ($step['at'] === null && ! $step['current'])) {
                continue;
            }

            $lines[] = ($step['current'] ? '▶️ ' : '✅ ').e($step['label']).($step['at'] ? ' — '.$step['at'] : '');
        }

        if ($data['closed']) {
            $lines[] = '⛔ '.e($data['closed']['label']).($data['closed']['at'] ? ' — '.$data['closed']['at'] : '');
        }

        if ($data['eta']) {
            $lines[] = '⏱ '.e((string) __('timeline.eta', ['time' => $data['eta']]));
        }

        if ($data['courier']) {
            $lines[] = '🛵 '.e((string) __('timeline.courier')).': '.e($data['courier']['name']).', '.e($data['courier']['phone']);
        }

        if ($data['location_url']) {
            $lines[] = '📍 <a href="'.e($data['location_url']).'">'.e((string) __('timeline.where')).'</a>';
        }

        $lines[] = '';

        return $lines;
    }

    /** Mahalliy vaqt: bugun bo'lsa "14:05", boshqa kun bo'lsa "03.12 14:05". */
    public static function time(?Carbon $at): ?string
    {
        if ($at === null) {
            return null;
        }

        $zone = (string) config('support.hours.timezone', 'Asia/Tashkent');
        $local = $at->copy()->setTimezone($zone);

        return $local->format($local->isSameDay(now($zone)) ? 'H:i' : 'd.m H:i');
    }

    /** @return array{name: string, phone: string, tel: string}|null */
    private static function courier(Order $order): ?array
    {
        if ($order->courier_id === null || ! in_array($order->status, CourierState::activeOrderStatuses(), true)) {
            return null;
        }

        $courier = Courier::withTrashed()->with('user:id,name')->find($order->courier_id);

        if ($courier === null) {
            return null;
        }

        return [
            'name' => (string) $courier->user?->name,
            'phone' => (string) $courier->phone,
            'tel' => (string) preg_replace('/[^0-9+]/', '', (string) $courier->phone),
        ];
    }

    private static function index(string $status): int
    {
        $position = 0;

        foreach (self::STEPS as [$statuses]) {
            if (in_array($status, $statuses, true)) {
                return $position;
            }
            $position++;
        }

        return 0;
    }

    /** Bekor qilingan yoki yetkazilmagan buyurtma qaysi bosqichgacha borgani. */
    private static function furthest(Collection $logs): int
    {
        return (int) $logs->map(fn ($log): int => self::index((string) $log->to_status))->max();
    }
}
EOF

prepare lang/uz/timeline.php
cat > lang/uz/timeline.php <<'EOF'
<?php

return [
    'received' => 'Qabul qilindi',
    'preparing' => 'Tayyorlanmoqda',
    'assigned' => 'Kuryer tayinlandi',
    'on_the_way' => "Yo'lda",
    'arrived' => 'Yetib keldi',
    'delivered' => 'Yetkazildi',
    'cancelled' => 'Bekor qilindi',
    'failed' => 'Yetkazilmadi',
    'eta' => 'Taxminan :time da yetib boradi',
    'courier' => 'Kuryer',
    'where' => 'Kuryer qayerda',
];
EOF

prepare lang/ru/timeline.php
cat > lang/ru/timeline.php <<'EOF'
<?php

return [
    'received' => 'Принят',
    'preparing' => 'Готовится',
    'assigned' => 'Курьер назначен',
    'on_the_way' => 'В пути',
    'arrived' => 'Курьер на месте',
    'delivered' => 'Доставлен',
    'cancelled' => 'Отменён',
    'failed' => 'Не доставлен',
    'eta' => 'Ориентировочное прибытие: :time',
    'courier' => 'Курьер',
    'where' => 'Где курьер',
];
EOF

prepare lang/en/timeline.php
cat > lang/en/timeline.php <<'EOF'
<?php

return [
    'received' => 'Received',
    'preparing' => 'Preparing',
    'assigned' => 'Courier assigned',
    'on_the_way' => 'On the way',
    'arrived' => 'Arrived',
    'delivered' => 'Delivered',
    'cancelled' => 'Cancelled',
    'failed' => 'Not delivered',
    'eta' => 'Estimated arrival: :time',
    'courier' => 'Courier',
    'where' => 'Where is the courier',
];
EOF

prepare resources/views/partials/order-timeline.blade.php
cat > resources/views/partials/order-timeline.blade.php <<'EOF'
{{-- Buyurtma yo'li (sayt). --}}
@php($timeline = \App\Support\OrderTimeline::for($order))
<section class="dark-glass-card rounded-3xl p-6 mb-8">
    @if ($timeline['closed'])
        <p class="mb-4 font-display font-bold text-red-300">{{ $timeline['closed']['label'] }} <span class="font-mono text-xs text-text-muted">{{ $timeline['closed']['at'] }}</span></p>
    @endif

    <ol class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        @foreach ($timeline['steps'] as $step)
            <li class="rounded-2xl border p-3 {{ $step['done'] ? 'border-primary/40 bg-primary/10 text-text-crisp' : 'border-border-glass text-text-muted' }}" @if ($step['current']) aria-current="step" @endif>
                <i class="bi {{ $step['icon'] }} text-lg {{ $step['done'] ? 'text-primary' : '' }}" aria-hidden="true"></i>
                <p class="text-xs font-bold">{{ $step['label'] }}</p>
                <p class="text-[11px] font-mono text-text-muted">{{ $step['at'] ?? '—' }}</p>
            </li>
        @endforeach
    </ol>

    @if ($timeline['eta'] || $timeline['courier'])
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-border-glass pt-4 text-sm">
            @if ($timeline['courier'])
                <p class="text-text-crisp"><span class="text-text-muted">{{ __('timeline.courier') }}:</span> <b>{{ $timeline['courier']['name'] }}</b>
                    <a href="tel:{{ $timeline['courier']['tel'] }}" class="ml-2 font-mono text-primary hover:underline">{{ $timeline['courier']['phone'] }}</a></p>
            @endif
            @if ($timeline['eta'])
                <p class="font-mono text-primary">{{ __('timeline.eta', ['time' => $timeline['eta']]) }}</p>
            @endif
            @if ($timeline['location_url'])
                <a href="{{ $timeline['location_url'] }}" target="_blank" rel="noopener" class="rounded-full bg-primary px-5 py-2 font-display text-xs font-bold uppercase tracking-wider text-black">{{ __('timeline.where') }}</a>
            @endif
        </div>
    @endif
</section>
EOF

prepare resources/views/tma/order-timeline.blade.php
cat > resources/views/tma/order-timeline.blade.php <<'EOF'
{{-- Buyurtma yo'li (Mini App), foydalanuvchi tilida. --}}
@php($locale = in_array(auth()->user()?->locale, (array) config('telegram.locales'), true) ? auth()->user()->locale : null)
@php($timeline = \App\Support\OrderTimeline::for($order, $locale))
<div class="panel">
    @if ($timeline['closed'])
        <p><b>{{ $timeline['closed']['label'] }}</b> <span class="muted small">{{ $timeline['closed']['at'] }}</span></p>
    @endif

    <ol class="timeline">
        @foreach ($timeline['steps'] as $step)
            <li @class(['done' => $step['done']])><i class="bi {{ $step['icon'] }}" aria-hidden="true"></i>{{ $step['label'] }}@if ($step['at'])<br><span class="muted small">{{ $step['at'] }}</span>@endif</li>
        @endforeach
    </ol>

    @if ($timeline['eta'])
        <p>⏱ {{ __('timeline.eta', ['time' => $timeline['eta']], $locale) }}</p>
    @endif

    @if ($timeline['courier'])
        <p>{{ __('timeline.courier', [], $locale) }}: <b>{{ $timeline['courier']['name'] }}</b></p>
        <a href="tel:{{ $timeline['courier']['tel'] }}" class="btn btn-block"><i class="bi bi-telephone" aria-hidden="true"></i> {{ $timeline['courier']['phone'] }}</a>
    @endif

    @if ($timeline['location_url'])
        <a href="{{ $timeline['location_url'] }}" target="_blank" rel="noopener" class="btn btn-soft btn-block"><i class="bi bi-geo-alt" aria-hidden="true"></i> {{ __('timeline.where', [], $locale) }}</a>
    @endif
</div>
EOF

IFS= read -r -d '' OLD <<'EOF' || true
<div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
EOF
IFS= read -r -d '' NEW <<'EOF' || true
@include('partials.order-timeline', ['order' => $order])

<div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
EOF
swap resources/views/pages/order.blade.php "partials.order-timeline"

IFS= read -r -d '' OLD <<'EOF' || true
@if ($order->status->step() !== null)
    @php
        $steps = [['Received', 'bi-receipt'], ['Preparing', 'bi-basket'], ['On the way', 'bi-truck'], ['Delivered', 'bi-check-lg']];
        $reached = $order->status->step();
    @endphp
    <div class="panel">
        <ol class="timeline">
            @foreach (array_values($steps) as $index => [$label, $icon])
                <li @class(['done' => $index <= $reached])><i class="bi {{ $icon }}" aria-hidden="true"></i>{{ $label }}</li>
            @endforeach
        </ol>
    </div>
@endif
EOF
IFS= read -r -d '' NEW <<'EOF' || true
@include('tma.order-timeline', ['order' => $order])
EOF
swap resources/views/tma/order.blade.php "tma.order-timeline"

IFS= read -r -d '' OLD <<'EOF' || true
            $order->created_at->setTimezone((string) config('support.hours.timezone', 'Asia/Tashkent'))->format('d.m.Y H:i'),
            '',
        ];
EOF
IFS= read -r -d '' NEW <<'EOF' || true
            $order->created_at->setTimezone((string) config('support.hours.timezone', 'Asia/Tashkent'))->format('d.m.Y H:i'),
            '',
        ];
        array_push($lines, ...OrderTimeline::botLines($order));
EOF
swap app/Services/Telegram/Bot/OrderScreen.php "OrderTimeline::botLines"

IFS= read -r -d '' OLD <<'EOF' || true
use App\Services\OrderService;
EOF
IFS= read -r -d '' NEW <<'EOF' || true
use App\Services\OrderService;
use App\Support\OrderTimeline;
EOF
swap app/Services/Telegram/Bot/OrderScreen.php "use App\\Support\\OrderTimeline;"

prepare tests/Feature/CourierTimelineTest.php
cat > tests/Feature/CourierTimelineTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Support\OrderTimeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CourierTimelineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 05:00 UTC = Toshkentda 10:00.
        $this->travelTo(Carbon::parse('2026-12-02 05:00:00', 'UTC'));
    }

    private function courier(): Courier
    {
        $user = User::factory()->create(['name' => 'Bekzod Kuryer']);

        return Courier::factory()->for($user)->create(['phone' => '+998 90 000-00-02']);
    }

    private function order(?User $owner = null): Order
    {
        return Order::create([
            'user_id' => ($owner ?? User::factory()->create())->id,
            'customer_name' => 'Ali',
            'status' => OrderStatus::Pending,
            'total_price' => '25.00',
        ]);
    }

    private function move(Order $order, OrderStatus $to, array $extra = []): void
    {
        $this->travel(5)->minutes();
        $order->update(['status' => $to] + $extra);
    }

    public function test_steps_show_when_each_stage_started(): void
    {
        $order = $this->order();
        $this->move($order, OrderStatus::Preparing);
        $this->move($order, OrderStatus::Ready);
        $this->move($order, OrderStatus::Assigned, ['courier_id' => $this->courier()->id]);

        $data = OrderTimeline::for($order->fresh(), 'en');

        $this->assertSame([true, true, true, false, false, false], array_column($data['steps'], 'done'));
        $this->assertSame(['10:00', '10:05', '10:15', null, null, null], array_column($data['steps'], 'at'));
        $this->assertSame('Bekzod Kuryer', $data['courier']['name']);
        $this->assertSame('+998900000002', $data['courier']['tel']);
    }

    public function test_the_courier_is_hidden_before_assignment_and_after_delivery(): void
    {
        $order = $this->order();
        $courier = $this->courier();
        $order->update(['courier_id' => $courier->id]);
        $this->assertNull(OrderTimeline::for($order->fresh())['courier']);

        $this->move($order, OrderStatus::Delivered);

        $data = OrderTimeline::for($order->fresh());
        $this->assertNull($data['courier']);
        $this->assertNull($data['eta']);
        $this->assertTrue($data['steps'][5]['done']);
    }

    public function test_a_cancelled_order_keeps_the_stages_it_reached(): void
    {
        $order = $this->order();
        $this->move($order, OrderStatus::Preparing);
        $this->move($order, OrderStatus::Cancelled);

        $data = OrderTimeline::for($order->fresh(), 'uz');

        $this->assertSame('Bekor qilindi', $data['closed']['label']);
        $this->assertSame([true, true, false, false, false, false], array_column($data['steps'], 'done'));
    }

    public function test_the_site_and_the_mini_app_show_the_courier_phone(): void
    {
        $owner = User::factory()->create();
        $owner->forceFill(['telegram_id' => 555001, 'locale' => 'uz'])->save();
        $order = $this->order($owner);
        $this->move($order, OrderStatus::OnTheWay, ['courier_id' => $this->courier()->id]);

        $this->actingAs($owner)->get(route('orders.show', $order))->assertOk()->assertSee('+998 90 000-00-02');
        $this->actingAs($owner)->get(route('tma.orders.show', $order))->assertOk()->assertSee('+998 90 000-00-02')->assertSee('Kuryer');
    }

    public function test_bot_lines_include_the_courier(): void
    {
        $order = $this->order();
        $this->move($order, OrderStatus::Assigned, ['courier_id' => $this->courier()->id]);

        $text = implode("\n", OrderTimeline::botLines($order->fresh()));

        $this->assertStringContainsString('Bekzod Kuryer', $text);
        $this->assertStringContainsString('10:05', $text);
    }
}
EOF

cat <<'EOF'

T5.2 tayyor. Tekshirish:
  ./vendor/bin/sail pint
  ./vendor/bin/sail artisan view:clear
  ./vendor/bin/sail artisan test --filter=CourierTimeline
  ./vendor/bin/sail artisan test
Keyingi: bash kuryer-f5-t3-eta.sh
EOF
