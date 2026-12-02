#!/usr/bin/env bash
set -euo pipefail

[ -f artisan ] || { echo "XATO: loyiha ildizida (artisan turgan papkada) ishga tushiring."; exit 1; }
[ -f "app/Services/CourierLocationService.php" ] || { echo "XATO: avval kuryer-f5-t4-lokatsiya.sh ni ishga tushiring."; exit 1; }

BK="storage/app/script-backups/$(date +%Y%m%d-%H%M%S)-f5t5"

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

IFS= read -r -d '' OLD <<'EOF' || true
        $this->send($user, __('notify.status.'.$order->status->value, [
            'number' => $order->number,
            'total' => $order->total_price,
        ], $locale), $this->orderButtons($order, $locale));
    }
EOF
IFS= read -r -d '' NEW <<'EOF' || true
        $timeline = OrderTimeline::for($order, $locale);
        $markup = $this->orderButtons($order, $locale);

        if ($timeline['location_url']) {
            $markup['inline_keyboard'][] = [['text' => __('timeline.where', [], $locale), 'url' => $timeline['location_url']]];
        }

        $this->send($user, __('notify.status.'.$order->status->value, [
            'number' => $order->number,
            'total' => $order->total_price,
        ], $locale).$this->statusDetails($timeline, $locale), $markup);
    }

    /**
     * Holat xabari ostidagi tafsilot: o'zgarish vaqti, kuryer va taxminiy yetib borish vaqti.
     *
     * @param  array{eta: ?string, courier: ?array{name: string, phone: string, tel: string}}  $timeline
     */
    private function statusDetails(array $timeline, string $locale): string
    {
        $lines = ['🕒 '.OrderTimeline::time(now())];

        if ($timeline['courier']) {
            $lines[] = '🛵 '.e((string) __('timeline.courier', [], $locale)).': '
                .e($timeline['courier']['name']).', '.e($timeline['courier']['phone']);
        }

        if ($timeline['eta']) {
            $lines[] = '⏱ '.e((string) __('timeline.eta', ['time' => $timeline['eta']], $locale));
        }

        return "\n\n".implode("\n", $lines);
    }
EOF
swap app/Services/Telegram/TelegramNotifier.php "private function statusDetails("

prepare tests/Feature/CourierStatusMessageTest.php
cat > tests/Feature/CourierStatusMessageTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderStateMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CourierStatusMessageTest extends TestCase
{
    use RefreshDatabase;

    private const CUSTOMER = 881001;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST']);

        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    /** @param  array<string, mixed>  $extra */
    private function order(OrderStatus $status, array $extra = []): Order
    {
        $user = User::factory()->create();
        $user->forceFill(['telegram_id' => self::CUSTOMER, 'locale' => 'en', 'telegram_notifications' => true])->save();

        return Order::create(array_merge([
            'user_id' => $user->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '25.00',
        ], $extra));
    }

    private function lastMessage(): array
    {
        return Http::recorded(fn (Request $r) => (int) ($r->data()['chat_id'] ?? 0) === self::CUSTOMER)->last()[0]->data();
    }

    public function test_on_the_way_message_has_courier_time_eta_and_location_button(): void
    {
        $courier = Courier::factory()->onShift()->create(['phone' => '+998901112233']);
        $courier->forceFill(['last_lat' => 41.31, 'last_lng' => 69.27, 'location_at' => now()])->save();
        $order = $this->order(OrderStatus::Assigned, ['courier_id' => $courier->id, 'eta_at' => now()->addMinutes(30)]);

        app(OrderStateMachine::class)->transition($order, OrderStatus::OnTheWay, null, 'system');

        $message = $this->lastMessage();
        $this->assertStringContainsString('+998901112233', $message['text']);
        $this->assertStringContainsString('Estimated arrival', $message['text']);
        $this->assertStringContainsString('🕒', $message['text']);
        $this->assertStringContainsString('openstreetmap.org', json_encode($message['reply_markup'], JSON_UNESCAPED_SLASHES));
    }

    public function test_delivered_message_hides_courier_details(): void
    {
        $courier = Courier::factory()->onShift()->create(['phone' => '+998901112233']);
        $order = $this->order(OrderStatus::Arrived, ['courier_id' => $courier->id]);

        app(OrderStateMachine::class)->transition($order, OrderStatus::Delivered, null, 'system');

        $this->assertStringNotContainsString('+998901112233', $this->lastMessage()['text']);
    }

    public function test_ready_status_stays_silent(): void
    {
        $order = $this->order(OrderStatus::Preparing);
        $before = Http::recorded()->count();

        app(OrderStateMachine::class)->transition($order, OrderStatus::Ready, null, 'system');

        $this->assertSame($before, Http::recorded()->count());
    }
}
EOF

cat <<'EOF'

T5.5 tayyor. Tekshirish:
  ./vendor/bin/sail pint
  ./vendor/bin/sail artisan test --filter=CourierStatusMessage
  ./vendor/bin/sail artisan test
5-faza tugadi. Keyingi: bash kuryer-f6-t1-kassa.sh
EOF
