#!/usr/bin/env bash
set -euo pipefail

[ -f artisan ] || { echo "XATO: loyiha ildizida (artisan turgan papkada) ishga tushiring."; exit 1; }
[ -f "app/Services/EtaService.php" ] || { echo "XATO: avval kuryer-f5-t3-eta.sh ni ishga tushiring."; exit 1; }

BK="storage/app/script-backups/$(date +%Y%m%d-%H%M%S)-f5t4"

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

prepare database/migrations/2026_12_09_100000_add_location_to_couriers_table.php
cat > database/migrations/2026_12_09_100000_add_location_to_couriers_table.php <<'EOF'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('couriers', function (Blueprint $table) {
            $table->decimal('last_lat', 10, 7)->nullable();
            $table->decimal('last_lng', 10, 7)->nullable();
            $table->timestamp('location_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('couriers', function (Blueprint $table) {
            $table->dropColumn(['last_lat', 'last_lng', 'location_at']);
        });
    }
};
EOF

prepare app/Services/CourierLocationService.php
cat > app/Services/CourierLocationService.php <<'EOF'
<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\Telegram\TelegramNotifier;
use App\Support\CourierState;
use Illuminate\Support\Facades\Cache;

/**
 * Kuryerning Telegramdan ulashgan lokatsiyasi. Faqat oxirgi nuqta saqlanadi.
 * Mijoz uni buyurtmasi yo'lda (on_the_way, arrived) bo'lganda va nuqta yangi bo'lsagina ko'radi.
 */
class CourierLocationService
{
    private const VISIBLE = [OrderStatus::OnTheWay, OrderStatus::Arrived];

    public function __construct(private TelegramNotifier $notifier) {}

    /**
     * @param  array<string, mixed>  $location  Telegram "location" obyekti
     * @param  bool  $edited  jonli lokatsiya yangilanishi (edited_message)
     * @return bool xabar smenadagi faol kuryerniki bo'lsa true
     */
    public function receive(int $telegramId, array $location, bool $edited = false): bool
    {
        $courier = $this->courierFor($telegramId);

        if ($courier === null) {
            return false;
        }

        $live = (int) ($location['live_period'] ?? 0) > 0;

        // Jonli ulashish to'xtatildi: oxirgi nuqta o'chiriladi.
        if ($edited && ! $live) {
            $courier->forceFill(['last_lat' => null, 'last_lng' => null, 'location_at' => null])->save();

            return true;
        }

        $lat = $location['latitude'] ?? null;
        $lng = $location['longitude'] ?? null;

        if (! is_numeric($lat) || ! is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            return false;
        }

        $courier->forceFill([
            'last_lat' => round((float) $lat, 7),
            'last_lng' => round((float) $lng, 7),
            'location_at' => now(),
        ])->save();

        if ($live) {
            $this->tellCustomers($courier);
        }

        return true;
    }

    /** Mijozga ko'rsatiladigan xarita havolasi; ko'rsatib bo'lmasa null. */
    public function urlFor(Order $order): ?string
    {
        if ($order->courier_id === null || ! in_array($order->status, self::VISIBLE, true)) {
            return null;
        }

        $courier = Courier::query()->find($order->courier_id);
        $fresh = now()->subMinutes(max(1, (int) config('courier.location_fresh_minutes', 15)));

        if ($courier === null || ! $courier->on_shift || $courier->last_lat === null || $courier->last_lng === null
            || $courier->location_at === null || $courier->location_at->lt($fresh)) {
            return null;
        }

        return sprintf('https://www.openstreetmap.org/?mlat=%1$s&mlon=%2$s#map=16/%1$s/%2$s', $courier->last_lat, $courier->last_lng);
    }

    private function courierFor(int $telegramId): ?Courier
    {
        $user = User::query()->where('telegram_id', $telegramId)->where('is_active', true)->first();
        $courier = $user?->courier()->first();

        return $courier !== null && CourierState::isActive($courier) && $courier->on_shift ? $courier : null;
    }

    /** Har buyurtma uchun mijozga bir marta: "kuryer joylashuvini ulashmoqda". */
    private function tellCustomers(Courier $courier): void
    {
        $orders = Order::query()
            ->with('user')
            ->where('courier_id', $courier->id)
            ->whereIn('status', array_map(fn (OrderStatus $status): string => $status->value, self::VISIBLE))
            ->get();

        foreach ($orders as $order) {
            $user = $order->user;
            $url = $this->urlFor($order);

            if (! $user || ! $user->telegram_notifications || $url === null
                || ! Cache::add('courier-location-told:'.$order->id, true, now()->addDay())) {
                continue;
            }

            $locale = $this->notifier->locale($user);

            $this->notifier->send($user, (string) __('notify.courier_location', ['number' => $order->number], $locale), [
                'inline_keyboard' => [[['text' => (string) __('timeline.where', [], $locale), 'url' => $url]]],
            ]);
        }
    }
}
EOF

IFS= read -r -d '' OLD <<'EOF' || true
            'delivery_rate' => 'decimal:2',
EOF
IFS= read -r -d '' NEW <<'EOF' || true
            'delivery_rate' => 'decimal:2',
            'last_lat' => 'decimal:7',
            'last_lng' => 'decimal:7',
            'location_at' => 'datetime',
EOF
swap app/Models/Courier.php "'location_at' => 'datetime'"

IFS= read -r -d '' OLD <<'EOF' || true
use App\Services\CourierInviteService;
EOF
IFS= read -r -d '' NEW <<'EOF' || true
use App\Services\CourierInviteService;
use App\Services\CourierLocationService;
EOF
swap app/Services/Telegram/Bot/BotKernel.php "use App\\Services\\CourierLocationService;"

IFS= read -r -d '' OLD <<'EOF' || true
        private StaffTelegramService $staffLinks,
EOF
IFS= read -r -d '' NEW <<'EOF' || true
        private StaffTelegramService $staffLinks,
        private CourierLocationService $locations,
EOF
swap app/Services/Telegram/Bot/BotKernel.php "private CourierLocationService \$locations,"

IFS= read -r -d '' OLD <<'EOF' || true
    public function handle(array $update): void
    {
EOF
IFS= read -r -d '' NEW <<'EOF' || true
    public function handle(array $update): void
    {
        if (isset($update['edited_message'])) {
            $this->liveLocation($update['edited_message']);

            return;
        }

EOF
swap app/Services/Telegram/Bot/BotKernel.php "\$this->liveLocation(\$update['edited_message']);"

IFS= read -r -d '' OLD <<'EOF' || true
    /** O'chirilgan yoki xodim hisobi
EOF
IFS= read -r -d '' NEW <<'EOF' || true
    /** Jonli lokatsiya yangilanishi (edited_message): faqat kuryer uchun, javobsiz. */
    private function liveLocation(mixed $message): void
    {
        if (! is_array($message) || ($message['chat']['type'] ?? '') !== 'private'
            || ! is_array($message['location'] ?? null) || ! is_int($message['from']['id'] ?? null)) {
            return;
        }

        try {
            $this->locations->receive($message['from']['id'], $message['location'], true);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** O'chirilgan yoki xodim hisobi
EOF
swap app/Services/Telegram/Bot/BotKernel.php "private function liveLocation("

IFS= read -r -d '' OLD <<'EOF' || true
        if (isset($message['location'])) {
EOF
IFS= read -r -d '' NEW <<'EOF' || true
        if (isset($message['location'])) {
            // Smenadagi kuryer: jonli lokatsiya har doim, oddiy lokatsiya esa buyurtma rasmiylashtirmayotganda.
            if (($flow !== 'checkout' || isset($message['location']['live_period']))
                && $this->locations->receive((int) $c->user->telegram_id, $message['location'])) {
                $c->send($c->t('courier_location'));

                return;
            }

EOF
swap app/Services/Telegram/Bot/BotKernel.php "\$this->locations->receive((int) \$c->user->telegram_id"

IFS= read -r -d '' OLD <<'EOF' || true
            'allowed_updates' => ['message', 'callback_query'],
            'drop_pending_updates'
EOF
IFS= read -r -d '' NEW <<'EOF' || true
            'allowed_updates' => ['message', 'edited_message', 'callback_query'],
            'drop_pending_updates'
EOF
swap app/Console/Commands/TelegramBotCommand.php $'\'edited_message\', \'callback_query\'],\n            \'drop_pending_updates\''

IFS= read -r -d '' OLD <<'EOF' || true
                'allowed_updates' => ['message', 'callback_query'],
            ], 35);
EOF
IFS= read -r -d '' NEW <<'EOF' || true
                'allowed_updates' => ['message', 'edited_message', 'callback_query'],
            ], 35);
EOF
swap app/Console/Commands/TelegramBotCommand.php $'\'edited_message\', \'callback_query\'],\n            ], 35);'

IFS= read -r -d '' OLD <<'EOF' || true
return [
EOF
IFS= read -r -d '' NEW <<'EOF' || true
return [
    'courier_location' => "📍 Lokatsiya qabul qilindi. Mijoz sizni xaritada ko'rishi uchun: 📎 → Joylashuv → «Jonli joylashuvni ulashish».",
EOF
swap lang/uz/bot.php "'courier_location'"

IFS= read -r -d '' OLD <<'EOF' || true
return [
EOF
IFS= read -r -d '' NEW <<'EOF' || true
return [
    'courier_location' => '📍 Местоположение получено. Чтобы клиент видел вас на карте: 📎 → Геопозиция → «Транслировать геопозицию».',
EOF
swap lang/ru/bot.php "'courier_location'"

IFS= read -r -d '' OLD <<'EOF' || true
return [
EOF
IFS= read -r -d '' NEW <<'EOF' || true
return [
    'courier_location' => '📍 Location received. To let the customer see you on the map: 📎 → Location → "Share My Live Location".',
EOF
swap lang/en/bot.php "'courier_location'"

IFS= read -r -d '' OLD <<'EOF' || true
    'view_order' => 
EOF
IFS= read -r -d '' NEW <<'EOF' || true
    'courier_location' => "📍 Kuryer <b>:number</b> buyurtmangiz bo'yicha jonli joylashuvini ulashmoqda.",
    'view_order' => 
EOF
swap lang/uz/notify.php "'courier_location'"

IFS= read -r -d '' OLD <<'EOF' || true
    'view_order' => 
EOF
IFS= read -r -d '' NEW <<'EOF' || true
    'courier_location' => '📍 Курьер транслирует геопозицию по заказу <b>:number</b>.',
    'view_order' => 
EOF
swap lang/ru/notify.php "'courier_location'"

IFS= read -r -d '' OLD <<'EOF' || true
    'view_order' => 
EOF
IFS= read -r -d '' NEW <<'EOF' || true
    'courier_location' => '📍 The courier is sharing their live location for order <b>:number</b>.',
    'view_order' => 
EOF
swap lang/en/notify.php "'courier_location'"

prepare tests/Feature/CourierLocationTest.php
cat > tests/Feature/CourierLocationTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\CourierLocationService;
use App\Services\Telegram\Bot\BotKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CourierLocationTest extends TestCase
{
    use RefreshDatabase;

    private const COURIER = 880001;

    private const CUSTOMER = 880002;

    private int $updateId = 100;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST']);

        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    private function user(int $telegramId): User
    {
        $user = User::factory()->create();
        $user->forceFill(['telegram_id' => $telegramId, 'locale' => 'en', 'telegram_notifications' => true])->save();

        return $user;
    }

    private function courier(): Courier
    {
        return Courier::factory()->for($this->user(self::COURIER))->onShift()->create();
    }

    private function order(Courier $courier, OrderStatus $status = OrderStatus::OnTheWay): Order
    {
        return Order::create([
            'user_id' => $this->user(self::CUSTOMER)->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '25.00',
            'courier_id' => $courier->id,
        ]);
    }

    private function send(string $type, float $lat, ?int $livePeriod = 3600, int $from = self::COURIER): void
    {
        app(BotKernel::class)->handle([
            'update_id' => ++$this->updateId,
            $type => [
                'message_id' => 5,
                'date' => now()->timestamp,
                'chat' => ['id' => $from, 'type' => 'private'],
                'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'K', 'language_code' => 'en'],
                'location' => array_filter(['latitude' => $lat, 'longitude' => 69.27, 'live_period' => $livePeriod]),
            ],
        ]);
    }

    public function test_live_location_is_stored_and_the_customer_is_told_once(): void
    {
        $courier = $this->courier();
        $order = $this->order($courier);

        $this->send('message', 41.31);
        $this->send('edited_message', 41.32);

        $this->assertSame('41.3200000', $courier->fresh()->last_lat);
        $this->assertStringContainsString('mlat=41.3200000', (string) app(CourierLocationService::class)->urlFor($order->fresh()));

        $told = Http::recorded(fn (Request $r) => (int) ($r->data()['chat_id'] ?? 0) === self::CUSTOMER
            && str_contains((string) ($r->data()['text'] ?? ''), 'live location'));
        $this->assertCount(1, $told);
    }

    public function test_stopping_the_live_location_hides_it(): void
    {
        $courier = $this->courier();
        $order = $this->order($courier);
        $this->send('message', 41.31);

        $this->send('edited_message', 41.31, null);

        $this->assertNull($courier->fresh()->last_lat);
        $this->assertNull(app(CourierLocationService::class)->urlFor($order->fresh()));
    }

    public function test_old_points_and_orders_not_on_the_way_are_hidden(): void
    {
        $courier = $this->courier();
        $assigned = $this->order($courier, OrderStatus::Assigned);
        $this->send('message', 41.31);
        $this->assertNull(app(CourierLocationService::class)->urlFor($assigned));

        $assigned->update(['status' => OrderStatus::OnTheWay]);
        $this->assertNotNull(app(CourierLocationService::class)->urlFor($assigned));

        $this->travel(20)->minutes();
        $this->assertNull(app(CourierLocationService::class)->urlFor($assigned));
    }

    public function test_locations_from_other_people_are_ignored(): void
    {
        $this->user(880003);

        $this->assertFalse(app(CourierLocationService::class)->receive(880003, ['latitude' => 41.3, 'longitude' => 69.2]));
    }
}
EOF

cat <<'EOF'

T5.4 tayyor. Tekshirish:
  ./vendor/bin/sail artisan migrate
  ./vendor/bin/sail pint
  ./vendor/bin/sail artisan test --filter=CourierLocation
  ./vendor/bin/sail artisan test
Webhookni qayta o'rnating (jonli lokatsiya uchun edited_message kerak):
  ./vendor/bin/sail artisan telegram:bot set
Keyingi: bash kuryer-f5-t5-xabarlar.sh
EOF
