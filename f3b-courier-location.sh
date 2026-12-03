#!/usr/bin/env bash
# Kuryer tomoni: mijoz lokatsiyasini botga yuborish (Telegram "location" xabari) — ilovada tugma + bot xabarlarida tugma.
set -euo pipefail
cd "$(dirname "$0")"
[ -f artisan ] || { echo "artisan topilmadi: skriptni loyiha ildizida ishga tushiring"; exit 1; }

B="storage/app/script-backups/$(date +%Y%m%d-%H%M%S)-f3b"
mkdir -p "$B"
backup() { [ -f "$1" ] && { mkdir -p "$B/$(dirname "$1")"; cp "$1" "$B/$1"; } || true; }
need() { grep -q "$2" "$1" || { echo "XATO: $1 da '$2' topilmadi (o'zgartirish qo'llanmadi)"; exit 1; }; }

# 1) Yuboruvchi servis
mkdir -p app/Services/Telegram tests/Feature
cat > app/Services/Telegram/CourierLocationSender.php <<'EOF'
<?php

namespace App\Services\Telegram;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;

/** Kuryerga mijoz lokatsiyasini Telegram "location" xabari sifatida yuboradi (botda bosib xaritada ochiladi). */
class CourierLocationSender
{
    public function __construct(private BotApi $api) {}

    /** Faqat kuryerning o'z faol buyurtmasi, lokatsiyasi bor va kuryer Telegramga ulangan bo'lsa true. */
    public function send(Order $order, Courier $courier): bool
    {
        if ((int) $order->courier_id !== (int) $courier->id || ! $order->hasLocation()) {
            return false;
        }

        if (! in_array($order->status, [OrderStatus::Assigned, OrderStatus::OnTheWay, OrderStatus::Arrived], true)) {
            return false;
        }

        $chatId = $courier->user()->first()?->telegram_id;
        if ($chatId === null) {
            return false;
        }

        $result = $this->api->call('sendLocation', [
            'chat_id' => (int) $chatId,
            'latitude' => (float) $order->delivery_lat,
            'longitude' => (float) $order->delivery_lng,
        ]);

        return (bool) ($result['ok'] ?? false);
    }
}
EOF
echo "  yozildi: app/Services/Telegram/CourierLocationSender.php"

# 2) Notifier: xabarlarga "📍 Lokatsiya" (callback cl:ID) tugmasi
f=app/Services/Telegram/CourierOrderNotifier.php
if ! grep -q "'callback_data' => 'cl:'" "$f"; then
  backup "$f"
  need "$f" "private function appButton"
  perl -0pi -e 's/\$this->appButton\(\$path, \$locale\)/\$this->appButton(\$path, \$locale, \$order)/g; s/\$this->appButton\(\x27orders\/\x27\.\$order->id, \$locale\)/\$this->appButton(\x27orders\/\x27.\$order->id, \$locale, \$order)/g' "$f"
  perl -0pi -e 's/    \/\*\*\n     \* Kuryer ilovasining sahifasini ochadigan tugma\..*\z//s' "$f"
  cat >> "$f" <<'EOF'
    /**
     * Xabar tugmalari: kuryer ilovasi (HTTPS bo'lsa) va mijoz lokatsiyasi (buyurtmada pin bo'lsa).
     *
     * @return array<string, mixed>
     */
    private function appButton(?string $path, string $locale, ?Order $order = null): array
    {
        $rows = [];

        if ($path !== null) {
            $url = $this->urls->courierApp($path);

            if ($this->urls->isPublic($url)) {
                $rows[] = [[
                    'text' => (string) __('bot.menu.courier_app', [], $locale),
                    'web_app' => ['url' => $url],
                ]];
            }
        }

        if ($order !== null && $order->hasLocation()) {
            $rows[] = [[
                'text' => (string) __('notify.courier_location_btn', [], $locale),
                'callback_data' => 'cl:'.$order->id,
            ]];
        }

        return $rows === [] ? [] : ['inline_keyboard' => $rows];
    }
}
EOF
  grep -q "private function appButton(?string \$path, string \$locale, ?Order" "$f" || { echo "XATO: appButton almashtirilmadi"; exit 1; }
  php -l "$f" >/dev/null 2>&1 || true
fi

# 3) Bot callback "cl"
k=app/Services/Telegram/Bot/BotKernel.php
if ! grep -q "'cl' =>" "$k"; then
  backup "$k"
  need "$k" "'cs' => \$this->courierScreen->shiftAction"
  perl -0pi -e 's/(\n(\s*)\x27cs\x27 => \$this->courierScreen->shiftAction\(\$c, \$arg\),)/$1\n$2\x27cl\x27 => \$this->courierScreen->sendLocation(\$c, \$id),/' "$k"
  need "$k" "'cl' =>"
fi

s=app/Services/Telegram/Bot/CourierScreen.php
if ! grep -q "function sendLocation" "$s"; then
  backup "$s"
  need "$s" "private function courier(BotContext"
  perl -0pi -e 's/(    private function courier\(BotContext)/    \/** Callback "cl:ID": buyurtma lokatsiyasini kuryerning o\x27ziga yuboradi (faqat o\x27z buyurtmasi). *\/\n    public function sendLocation(BotContext \$c, int \$orderId): void\n    {\n        \$courier = \$this->courier(\$c);\n        \$order = \$courier ? \\App\\Models\\Order::query()->where("courier_id", \$courier->id)->whereKey(\$orderId)->first() : null;\n\n        if (\$courier === null || \$order === null || ! \$order->hasLocation()) {\n            \$c->toast(\$c->t("courier.location_none"), true);\n\n            return;\n        }\n\n        app(\\App\\Services\\Telegram\\CourierLocationSender::class)->send(\$order, \$courier)\n            ? \$c->toast(\$c->t("courier.location_sent"))\n            : \$c->toast(\$c->t("courier.location_none"), true);\n    }\n\n$1/' "$s"
  need "$s" "function sendLocation"
fi

# 4) Veb/Mini App: marshrut + kontroller + tugma
r=routes/courier.php
if ! grep -q "orders.location" "$r"; then
  backup "$r"
  need "$r" "\[courier-routes\]"
  perl -0pi -e 's/(    \/\/ \[courier-routes\])/    Route::post(\x27orders\/{order}\/location\x27, [OrderController::class, \x27sendLocation\x27])->whereNumber(\x27order\x27)->name(\x27orders.location\x27);\n\n$1/' "$r"
fi

c=app/Http/Controllers/Courier/OrderController.php
if ! grep -q "function sendLocation" "$c"; then
  backup "$c"
  need "$c" "public function advance(Request"
  perl -0pi -e 's/(    public function advance\(Request)/    \/** Mijoz lokatsiyasini kuryerning Telegram botiga yuboradi. *\/\n    public function sendLocation(Request \$request, int \$order): RedirectResponse\n    {\n        \$courier = \$request->attributes->get("courier");\n        \$found = \$this->orders->findForCourier(\$courier, \$order);\n\n        \$ok = app(\\App\\Services\\Telegram\\CourierLocationSender::class)->send(\$found, \$courier);\n\n        return back()->with("status", \$ok ? __("ux_courier.location_sent") : __("ux_courier.location_failed"));\n    }\n\n$1/' "$c"
  need "$c" "function sendLocation"
fi

for v in resources/views/courier/order.blade.php resources/views/courier/_now.blade.php; do
  if ! grep -q "courier.orders.location" "$v"; then
    backup "$v"
    need "$v" "{{ __('ux_courier.map') }}</a>"
    perl -0pi -e 's/(\{\{ __\(\x27ux_courier\.map\x27\) \}\}<\/a>\n)/$1        \@if (\$order->hasLocation() \&\& in_array(\$order->status, [\\App\\Enums\\OrderStatus::Assigned, \\App\\Enums\\OrderStatus::OnTheWay, \\App\\Enums\\OrderStatus::Arrived], true))\n            <form method="POST" action="{{ route(\x27courier.orders.location\x27, \$order->id) }}" class="cr-inline">\n                \@csrf\n                <button type="submit" class="btn btn-soft"><i class="bi bi-send" aria-hidden="true"><\/i> {{ __(\x27ux_courier.send_location\x27) }}<\/button>\n            <\/form>\n        \@endif\n/' "$v"
    need "$v" "courier.orders.location"
  fi
done

# 5) Tarjimalar (uz/ru/en)
add() { # add <fayl> <qatorlar>
  if ! grep -q "$3" "$1"; then backup "$1"; ADD="$2" perl -0pi -e 'BEGIN{$a=$ENV{ADD}} s/\];\s*\z/$a\n];\n/' "$1"; fi
}
add lang/uz/ux_courier.php "    'send_location' => \"Lokatsiyani botga yuborish\",
    'location_sent' => \"Lokatsiya botga yuborildi\",
    'location_failed' => \"Lokatsiya yuborilmadi (pin yo'q yoki bot ulanmagan)\"," send_location
add lang/ru/ux_courier.php "    'send_location' => 'Отправить локацию в бот',
    'location_sent' => 'Локация отправлена в бот',
    'location_failed' => 'Не удалось отправить локацию (нет точки или бот не подключён)'," send_location
add lang/en/ux_courier.php "    'send_location' => 'Send location to bot',
    'location_sent' => 'Location sent to the bot',
    'location_failed' => 'Could not send the location (no pin or bot not linked)'," send_location
add lang/uz/notify.php "    'courier_location_btn' => '📍 Mijoz lokatsiyasi'," courier_location_btn
add lang/ru/notify.php "    'courier_location_btn' => '📍 Локация клиента'," courier_location_btn
add lang/en/notify.php "    'courier_location_btn' => '📍 Customer location'," courier_location_btn
grep -n "'courier' =>" lang/uz/bot.php | head -1 >/dev/null || true
echo "  tarjimalar qo'shildi (bot.courier.* kalitlari pastda)"

# bot.php: courier massiviga kalitlar (BotContext::t() 'courier.xxx' kalitini bot.php dan oladi)
for l in uz ru en; do
  f=lang/$l/bot.php
  if ! grep -q "location_sent" "$f"; then
    backup "$f"
    case $l in
      uz) A1="Lokatsiya botga yuborildi"; A2="Lokatsiya mavjud emas yoki bu sizning buyurtmangiz emas";;
      ru) A1="Локация отправлена"; A2="Локации нет или это не ваш заказ";;
      en) A1="Location sent"; A2="No location, or not your order";;
    esac
    A1="$A1" A2="$A2" perl -0pi -e "s/(\x27courier\x27 => \[\n)/\$1        \x27location_sent\x27 => \x27\$ENV{A1}\x27,\n        \x27location_none\x27 => \x27\$ENV{A2}\x27,\n/" "$f"
    grep -q "location_sent" "$f" || echo "OGOHLANTIRISH: $f da 'courier' => [ massivi topilmadi: location_sent/location_none kalitlarini qo'lda qo'shing"
  fi
done

# 6) Test
cat > tests/Feature/CourierLocationTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\Telegram\CourierLocationSender;
use App\Services\Telegram\CourierOrderNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CourierLocationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST']);
        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    private function courier(): Courier
    {
        $user = User::factory()->create();
        $user->forceFill(['telegram_id' => 888, 'locale' => 'en'])->save();

        return Courier::factory()->for($user)->create();
    }

    private function order(Courier $courier, bool $pin = true, OrderStatus $status = OrderStatus::Assigned): Order
    {
        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '25.00',
            'cash_due' => '25.00',
            'courier_id' => $courier->id,
        ]);

        return $pin ? tap($order)->forceFill(['delivery_lat' => 41.3111, 'delivery_lng' => 69.2797])->saveQuietly() : $order;
    }

    public function test_location_is_sent_to_the_courier_chat(): void
    {
        $courier = $this->courier();

        $this->assertTrue(app(CourierLocationSender::class)->send($this->order($courier), $courier));

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/sendLocation')
            && (int) $r->data()['chat_id'] === 888
            && abs((float) $r->data()['latitude'] - 41.3111) < 0.0001);
    }

    public function test_nothing_is_sent_without_pin_or_for_other_courier_or_finished_order(): void
    {
        $courier = $this->courier();
        $sender = app(CourierLocationSender::class);

        $this->assertFalse($sender->send($this->order($courier, pin: false), $courier));
        $this->assertFalse($sender->send($this->order($courier, status: OrderStatus::Delivered), $courier));
        $this->assertFalse($sender->send($this->order($this->courier()), $courier));

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/sendLocation'));
    }

    public function test_assignment_message_carries_the_location_button_only_with_a_pin(): void
    {
        $courier = $this->courier();

        app(CourierOrderNotifier::class)->assigned($this->order($courier), $courier);
        app(CourierOrderNotifier::class)->assigned($this->order($courier, pin: false), $courier);

        $withButton = Http::recorded(fn (Request $r) => str_contains($r->url(), '/sendMessage')
            && str_contains(json_encode($r->data()), 'cl:'));

        $this->assertCount(1, $withButton);
    }

    public function test_courier_app_button_posts_the_location(): void
    {
        $courier = $this->courier();
        $order = $this->order($courier);

        $this->actingAs($courier->user)->post(route('courier.orders.location', $order->id))
            ->assertRedirect();

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/sendLocation'));
    }
}
EOF
echo "  yozildi: tests/Feature/CourierLocationTest.php"

echo
echo "Tayyor. Tekshirish:"
echo "  ./vendor/bin/sail artisan test --filter=CourierLocationTest"
echo "  ./vendor/bin/sail artisan test --filter=CourierOrderChangedTest"
echo "Zaxira: $B"
