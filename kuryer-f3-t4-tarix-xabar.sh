#!/usr/bin/env bash
# kuryer-f3-t4-tarix-xabar.sh  |  FAZA 3, T3.4: tahrir tarixi va kuryerga "buyurtma o'zgardi" xabari
# Loyiha ildizida:  bash kuryer-f3-t4-tarix-xabar.sh   (avval kuryer-f3-t3-mijoz-ui.sh ishga tushirilgan bo'lishi kerak)
# Nima qiladi:
#   - OrderEditHistory: order_edit_logs (T3.2) dan mijozga ko'rinadigan "O'zgarishlar" ro'yxati (sayt va Mini App).
#     Sabab (reason) mijozga ko'rsatilmaydi: u xodimlar uchun ichki izoh bo'lishi mumkin.
#   - OrderEditedObserver: tahrir jurnaliga yozuv tushsa, buyurtma kuryerga biriktirilgan bo'lsa kuryerga bot xabari
#     (assigned/on_the_way/arrived; 5 soniyada bir marta: bitta tahrir bir nechta qator yozsa, xabar bitta ketadi)
#   - Observer faqat jurnal modeli mavjud bo'lsa ulanadi (App\Models\OrderEditLog yoki App\Models\OrderEdit)
set -euo pipefail

[ -f artisan ] || { echo "Xato: loyiha ildizida (artisan turgan papkada) ishga tushiring." >&2; exit 1; }
command -v python3 >/dev/null || { echo "Xato: python3 topilmadi." >&2; exit 1; }
[ -f app/Services/OrderItemChanges.php ] || { echo "Xato: avval kuryer-f3-t3-mijoz-ui.sh ni ishga tushiring." >&2; exit 1; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="storage/app/script-backups/$TS-f3t4"
bk() { if [ -f "$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$1" "$BK/$1"; fi; return 0; }

echo ">> 1/6 OrderEditHistory"
bk app/Services/OrderEditHistory.php
cat > app/Services/OrderEditHistory.php <<'EOF'
<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mijozga ko'rinadigan o'zgarishlar tarixi (order_edit_logs jadvalidan).
 * Jadval ustunlari tekshiriladi: mavjud ustundan matn yig'iladi, `reason` mijozga ko'rsatilmaydi.
 */
class OrderEditHistory
{
    /** Matn shu ustunlardan birinchi to'ldirilganidan olinadi. */
    private const TEXT_COLUMNS = ['summary', 'description', 'message', 'action', 'type'];

    /** @return Collection<int, array{at: Carbon, text: string}> */
    public function for(Order $order): Collection
    {
        if (! Schema::hasTable('order_edit_logs') || ! Schema::hasColumn('order_edit_logs', 'order_id')) {
            return collect();
        }

        return DB::table('order_edit_logs')
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->get()
            ->map(function (object $row): array {
                $data = (array) $row;

                return [
                    'at' => isset($data['created_at']) ? Carbon::parse($data['created_at']) : Carbon::now(),
                    'text' => $this->text($data),
                ];
            })
            ->values();
    }

    /** @param  array<string, mixed>  $row */
    private function text(array $row): string
    {
        foreach (self::TEXT_COLUMNS as $column) {
            if (is_string($row[$column] ?? null) && trim($row[$column]) !== '') {
                $text = trim($row[$column]);

                return isset($row['field']) && is_string($row['field']) && $row['field'] !== ''
                    ? $text.' ('.$row['field'].')'
                    : $text;
            }
        }

        return is_string($row['field'] ?? null) && $row['field'] !== '' ? 'Changed: '.$row['field'] : 'Order changed';
    }
}
EOF
echo "  yozildi: OrderEditHistory"

echo ">> 2/6 Kuryerga xabar: CourierOrderNotifier va observer"
bk app/Services/Telegram/CourierOrderNotifier.php
cat > app/Services/Telegram/CourierOrderNotifier.php <<'EOF'
<?php

namespace App\Services\Telegram;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Support\Facades\Cache;

/** Kuryerga botdan xabar: biriktirilgan buyurtma o'zgardi. (Kuryer Mini App si 4-fazada, hozircha oddiy matn.) */
class CourierOrderNotifier
{
    /** Kuryer qo'lida bo'lgan holatlar. */
    private const ACTIVE = [OrderStatus::Assigned, OrderStatus::OnTheWay, OrderStatus::Arrived];

    public function __construct(private BotApi $api, private TelegramNotifier $notifier) {}

    public function orderChanged(Order $order): void
    {
        if ($order->courier_id === null || ! in_array($order->status, self::ACTIVE, true)) {
            return;
        }

        $user = $order->courier()->with('user')->first()?->user;

        // Operatsion xabar: mijozning "xabarnomalar" sozlamasiga bog'liq emas.
        if ($user === null || $user->telegram_id === null) {
            return;
        }

        // Bitta tahrir bir nechta jurnal qatori yozishi mumkin: xabar bitta ketsin.
        if (! Cache::add('courier-order-changed:'.$order->id, true, now()->addSeconds(5))) {
            return;
        }

        $order->refresh();

        $this->api->sendMessage((int) $user->telegram_id, (string) __('notify.courier_order_changed', [
            'number' => $order->number,
            'total' => $order->cash_due,
        ], $this->notifier->locale($user)));
    }
}
EOF

bk app/Observers/OrderEditedObserver.php
cat > app/Observers/OrderEditedObserver.php <<'EOF'
<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\Telegram\CourierOrderNotifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Tahrir jurnaliga yozuv tushganda kuryerga xabar. Xabar xatosi tahrirni to'xtatmaydi. */
class OrderEditedObserver
{
    public function __construct(private CourierOrderNotifier $notifier) {}

    public function created(Model $log): void
    {
        try {
            $order = Order::query()->find($log->getAttribute('order_id'));

            if ($order !== null) {
                $this->notifier->orderChanged($order);
            }
        } catch (Throwable $e) {
            Log::warning('Courier order-changed notice failed: '.$e->getMessage());
        }
    }
}
EOF

bk app/Providers/AppServiceProvider.php
python3 - <<'PY'
import pathlib

def must_replace(src, old, new):
    assert old in src, "Topilmadi: " + old[:90]
    return src.replace(old, new, 1)

p = pathlib.Path("app/Providers/AppServiceProvider.php")
s = p.read_text()
if "OrderEditedObserver" in s:
    print("  o'zgarishsiz:", p)
else:
    s = must_replace(s, "use App\\Observers\\OrderStatusLogObserver;\n",
                     "use App\\Observers\\OrderEditedObserver;\nuse App\\Observers\\OrderStatusLogObserver;\n")
    s = must_replace(s, "        Order::observe(TelegramOrderObserver::class);\n",
        "        Order::observe(TelegramOrderObserver::class);\n\n"
        "        // Tahrir jurnali (T3.2) bo'lsa, biriktirilgan kuryerga \"buyurtma o'zgardi\" xabari ketadi.\n"
        "        foreach (['App\\\\Models\\\\OrderEditLog', 'App\\\\Models\\\\OrderEdit'] as $editLog) {\n"
        "            if (class_exists($editLog)) {\n"
        "                $editLog::observe(OrderEditedObserver::class);\n"
        "            }\n"
        "        }\n\n")
    p.write_text(s)
    print("  yangilandi:", p)
PY

echo ">> 3/6 Blade: \"O'zgarishlar\" bloki (sayt va Mini App)"
cat > resources/views/partials/order-history.blade.php <<'EOF'
@php($history = app(\App\Services\OrderEditHistory::class)->for($order))
@if ($history->isNotEmpty())
    <div class="border-t border-border-glass pt-4">
        <p class="text-[10px] font-mono font-bold uppercase tracking-widest text-primary">Changes</p>
        <ul class="mt-1 space-y-1 text-xs text-text-muted">
            @foreach ($history as $entry)
                <li><span class="font-mono">{{ $entry['at']->format('d M, H:i') }}</span> · {{ $entry['text'] }}</li>
            @endforeach
        </ul>
    </div>
@endif
EOF

cat > resources/views/tma/order-history.blade.php <<'EOF'
@php($history = app(\App\Services\OrderEditHistory::class)->for($order))
@if ($history->isNotEmpty())
    <div class="panel">
        <h2 style="margin-top: 0">Changes</h2>
        @foreach ($history as $entry)
            <p class="muted small" style="margin:.2rem 0">{{ $entry['at']->format('d M, H:i') }} · {{ $entry['text'] }}</p>
        @endforeach
    </div>
@endif
EOF

bk resources/views/pages/order.blade.php
bk resources/views/tma/order.blade.php
python3 - <<'PY'
import pathlib

def must_replace(src, old, new):
    assert old in src, "Topilmadi: " + old[:90]
    return src.replace(old, new, 1)

p = pathlib.Path("resources/views/pages/order.blade.php")
s = p.read_text()
if "order-history" in s:
    print("  o'zgarishsiz:", p)
else:
    s = must_replace(s, "        @if ($order->isCancellableByCustomer())\n            <details class=\"border-t",
                     "        @include('partials.order-history', ['order' => $order])\n\n        @if ($order->isCancellableByCustomer())\n            <details class=\"border-t")
    p.write_text(s)
    print("  yangilandi:", p)

p = pathlib.Path("resources/views/tma/order.blade.php")
s = p.read_text()
if "order-history" in s:
    print("  o'zgarishsiz:", p)
else:
    s = must_replace(s, "<form method=\"POST\" action=\"{{ route('tma.orders.reorder', $order) }}\" data-once>",
                     "@include('tma.order-history', ['order' => $order])\n\n<form method=\"POST\" action=\"{{ route('tma.orders.reorder', $order) }}\" data-once>")
    p.write_text(s)
    print("  yangilandi:", p)
PY

echo ">> 4/6 Tarjimalar (notify: uz, ru, en)"
for L in uz ru en; do bk "lang/$L/notify.php"; done
python3 - <<'PY'
import pathlib

BLOCKS = {
"uz": '''    'courier_order_changed' => "✏️ <b>:number</b> buyurtmasi o'zgardi. Mijozdan olinadigan summa: :total. Buyurtma tarkibini qayta tekshiring.",
''',
"ru": '''    'courier_order_changed' => "✏️ Заказ <b>:number</b> изменён. Сумма к получению от клиента: :total. Перепроверьте состав заказа.",
''',
"en": '''    'courier_order_changed' => "✏️ Order <b>:number</b> was changed. Amount to collect from the customer: :total. Please re-check the items.",
''',
}
for locale, block in BLOCKS.items():
    path = pathlib.Path(f"lang/{locale}/notify.php")
    src = path.read_text()
    if "'courier_order_changed'" in src:
        print("  o'zgarishsiz:", path)
        continue
    end = src.rstrip().rfind("];")
    assert end != -1, f"{path}: oxirgi ]; topilmadi"
    path.write_text(src[:end] + block + src[end:])
    print("  yangilandi:", path)
PY

echo ">> 5/6 Test"
cat > tests/Feature/CourierOrderChangedTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderEditHistory;
use App\Services\Telegram\CourierOrderNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CourierOrderChangedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST']);

        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    private function courier(?int $telegramId = 777): Courier
    {
        $user = User::factory()->create();
        $user->forceFill(['telegram_id' => $telegramId, 'locale' => 'en'])->save();

        return Courier::factory()->for($user)->create();
    }

    private function order(OrderStatus $status, ?Courier $courier): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'total_price' => '25.00',
            'cash_due' => '25.00',
            'courier_id' => $courier?->id,
        ]);
    }

    public function test_the_assigned_courier_is_told_the_order_changed(): void
    {
        $order = $this->order(OrderStatus::Assigned, $this->courier());

        app(CourierOrderNotifier::class)->orderChanged($order);

        Http::assertSent(fn (Request $r) => (int) ($r->data()['chat_id'] ?? 0) === 777
            && str_contains((string) ($r->data()['text'] ?? ''), $order->number)
            && str_contains((string) ($r->data()['text'] ?? ''), 'was changed'));
    }

    public function test_one_edit_sends_one_message_even_with_several_log_rows(): void
    {
        $order = $this->order(OrderStatus::OnTheWay, $this->courier());

        app(CourierOrderNotifier::class)->orderChanged($order);
        app(CourierOrderNotifier::class)->orderChanged($order);

        Http::assertSentCount(1);
    }

    public function test_nobody_is_notified_without_a_courier_or_telegram_or_after_delivery(): void
    {
        $notifier = app(CourierOrderNotifier::class);

        $notifier->orderChanged($this->order(OrderStatus::Pending, null));
        $notifier->orderChanged($this->order(OrderStatus::Assigned, $this->courier(null)));
        $notifier->orderChanged($this->order(OrderStatus::Delivered, $this->courier(778)));

        Http::assertNothingSent();
    }

    public function test_history_is_empty_for_an_untouched_order(): void
    {
        $order = $this->order(OrderStatus::Pending, null);

        $this->assertTrue(app(OrderEditHistory::class)->for($order)->isEmpty());
    }
}
EOF
echo "  yozildi: tests/Feature/CourierOrderChangedTest.php"

echo ">> 6/6 Tayyor"
cat <<'DONE'

==================== T3.4 TAYYOR ====================
Buyurtma sahifalarida (sayt, Mini App) "Changes" bloki; kuryerga biriktirilgan buyurtma o'zgarsa bot xabari.
Buyruqlar:
  ./vendor/bin/sail artisan test --filter='CourierOrderChanged|CourierOrderItemsUi'
  ./vendor/bin/sail artisan test
  ./vendor/bin/sail bin pint
Hammasi yashil bo'lsa, 3-faza tugadi: commit qiling:
  git add -A && git commit -m "Courier phase 3: customer order editing UI, edit history, courier notice" && git push
Keyingi: 4-faza (kuryer Mini App).
=====================================================
DONE
