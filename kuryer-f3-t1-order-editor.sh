#!/usr/bin/env bash
# kuryer-f3-t1-order-editor.sh  |  FAZA 3, T3.1: OrderEditor (mahsulotlar) + tahrir tarixi
# Loyiha ildizida:  bash kuryer-f3-t1-order-editor.sh   (1 va 2-fazalar qo'llangan bo'lishi kerak)
# Nima qiladi: buyurtmadagi mahsulotlarni o'zgartirishning yagona joyi: son o'zgartirish, o'chirish, qo'shish,
# savatdagilarni buyurtmaga qo'shish. Ombor qoldig'i, jami summa, yetkazish haqi, cash_due qayta hisoblanadi;
# har o'zgarish order_edit_logs va audit jurnaliga yoziladi. Hali hech qaysi sahifaga ulanmaydi (T3.3/T3.4 da ulanadi).
set -euo pipefail

[ -f artisan ] || { echo "Xato: loyiha ildizida (artisan turgan papkada) ishga tushiring." >&2; exit 1; }
command -v python3 >/dev/null || { echo "Xato: python3 topilmadi." >&2; exit 1; }
[ -f app/Services/OrderStateMachine.php ] && [ -f app/Models/Courier.php ] || { echo "Xato: avval 1 va 2-faza kerak (OrderStateMachine, Courier topilmadi)." >&2; exit 1; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="storage/app/script-backups/$TS-f3t1"
bk() { if [ -f "$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$1" "$BK/$1"; fi; return 0; }

echo ">> 1/6 Migratsiya (order_edit_logs)"
cat > database/migrations/2026_12_08_100000_create_order_edit_logs_table.php <<'EOF'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_edit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            // customer | staff
            $table->string('actor_type', 16);
            // item_added | item_removed | item_quantity | items_changed | details
            $table->string('action', 32);
            // {"ops": [...], "totals": {"from": {...}, "to": {...}}}
            $table->json('changes')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['order_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_edit_logs');
    }
};
EOF
echo "  yozildi: database/migrations/2026_12_08_100000_create_order_edit_logs_table.php"

echo ">> 2/6 Model, hodisa va narx hisoblagich"
cat > app/Models/OrderEditLog.php <<'EOF'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Buyurtma tarkibi yoki ma'lumoti o'zgarishi: kim, nima, eski/yangi qiymat. Faqat yoziladi. */
class OrderEditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['order_id', 'actor_id', 'actor_type', 'action', 'changes', 'reason'];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
EOF
echo "  yozildi: app/Models/OrderEditLog.php"
mkdir -p app/Events
cat > app/Events/OrderEdited.php <<'EOF'
<?php

namespace App\Events;

use App\Models\Order;
use App\Models\User;

/** Buyurtma tarkibi yoki ma'lumoti o'zgardi (tranzaksiya tugagandan keyin yuboriladi). */
class OrderEdited
{
    /**
     * @param  list<array<string, mixed>>  $ops  o'zgarishlar ro'yxati (type: item_added, item_removed, item_quantity, details)
     * @param  string  $by  customer | staff
     */
    public function __construct(
        public Order $order,
        public array $ops,
        public string $by,
        public ?User $actor = null,
    ) {}
}
EOF
echo "  yozildi: app/Events/OrderEdited.php"
cat > app/Support/OrderTotals.php <<'EOF'
<?php

namespace App\Support;

/**
 * Buyurtma jami summasi (sentlarda): soliq, yetkazish haqi. Buyurtma berish va tahrirlash bir xil qoidadan foydalanadi:
 * bepul yetkazish chegarasi (shop.free_delivery_from) va usul narxi (shop.delivery_methods).
 */
final class OrderTotals
{
    /**
     * @param  int|null  $fallbackFeeCents  usul noma'lum bo'lsa shu haq saqlanadi
     * @param  int|null  $feeOverrideCents  xodim qo'lda belgilagan haq (qoida o'rniga)
     * @return array{subtotal:int, tax:int, fee:int, total:int}
     */
    public static function for(int $subtotalCents, ?string $deliveryMethod, ?int $fallbackFeeCents = null, ?int $feeOverrideCents = null): array
    {
        $tax = (int) round($subtotalCents * (float) config('shop.tax_rate'));
        $method = $deliveryMethod !== null ? (config('shop.delivery_methods')[$deliveryMethod] ?? null) : null;

        $fee = match (true) {
            $feeOverrideCents !== null => max(0, $feeOverrideCents),
            $method === null => max(0, $fallbackFeeCents ?? 0),
            $subtotalCents >= Money::cents(config('shop.free_delivery_from')) => 0,
            default => Money::cents($method['fee']),
        };

        return ['subtotal' => $subtotalCents, 'tax' => $tax, 'fee' => $fee, 'total' => $subtotalCents + $tax + $fee];
    }
}
EOF
echo "  yozildi: app/Support/OrderTotals.php"

echo ">> 3/6 OrderEditor servisi"
cat > app/Services/OrderEditor.php <<'EOF'
<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Events\OrderEdited;
use App\Models\Order;
use App\Models\OrderEditLog;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\Money;
use App\Support\OrderTotals;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Buyurtmani o'zgartirishning yagona joyi (sayt, Mini App, bot va admin panel shu orqali).
 * Hammasi bitta tranzaksiyada: buyurtma qatoriga qulf, ombor qoldig'i, jami summa, tahrir tarixi.
 *
 * Mijoz faqat o'z buyurtmasini va faqat kuryer olguncha (OrderStatus::isCustomerEditable) o'zgartiradi.
 * Xodim (admin, moderator, operator) yakunlanmagan istalgan buyurtmani o'zgartiradi.
 * Eslatma: jami summa har safar qoida bo'yicha qayta hisoblanadi; xodim qo'lda qo'ygan yetkazish haqi
 * keyingi mahsulot o'zgarishida qoidaga qaytadi.
 */
class OrderEditor
{
    public const CUSTOMER = 'customer';

    public const STAFF = 'staff';

    public function __construct(private CartService $cart, private AuditLogger $audit) {}

    /** $quantity = 0 bo'lsa qator o'chiriladi (oxirgi qatorni o'chirib bo'lmaydi: buyurtmani bekor qiling). */
    public function setQuantity(Order $order, int $itemId, int $quantity, ?User $actor = null, string $by = self::CUSTOMER, ?string $reason = null): Order
    {
        return $this->mutate($order, $actor, $by, $reason, function (Order $locked) use ($itemId, $quantity): array {
            $item = $locked->items()->whereKey($itemId)->lockForUpdate()->first();

            if (! $item) {
                throw ValidationException::withMessages(['item' => 'This item is not in the order.']);
            }

            return [$this->changeQuantity($locked, $item, max(0, min(CartService::MAX_QTY, $quantity)))];
        });
    }

    public function removeItem(Order $order, int $itemId, ?User $actor = null, string $by = self::CUSTOMER, ?string $reason = null): Order
    {
        return $this->setQuantity($order, $itemId, 0, $actor, $by, $reason);
    }

    /** Shu variant buyurtmada bo'lsa soni oshadi (eski narx saqlanadi), bo'lmasa yangi qator joriy narxda qo'shiladi. */
    public function addItem(Order $order, int $variantId, int $quantity = 1, ?User $actor = null, string $by = self::CUSTOMER, ?string $reason = null): Order
    {
        return $this->mutate($order, $actor, $by, $reason, fn (Order $locked): array => [$this->addLine($locked, $variantId, $quantity)]);
    }

    /** Mijozning savatidagi hamma mahsulot shu buyurtmaga qo'shiladi va savat tozalanadi. */
    public function addCartItems(Order $order, User $user): Order
    {
        if (auth()->id() !== $user->id) {
            throw new AuthorizationException('The cart belongs to another user.');
        }

        return $this->mutate($order, $user, self::CUSTOMER, null, function (Order $locked): array {
            $lines = $this->cart->summary()['items'];

            if ($lines === []) {
                throw ValidationException::withMessages(['cart' => 'Your cart is empty.']);
            }

            $ops = [];
            foreach ($lines as $line) {
                $ops[] = $this->addLine($locked, (int) $line['id'], (int) $line['qty']);
            }

            $this->cart->clear();

            return $ops;
        });
    }

    // --- T3.2: ma'lumotlarni (qabul qiluvchi, manzil, usullar) o'zgartiruvchi metodlar shu chiziq ostiga qo'shiladi ---

    /**
     * @param  callable(Order): list<array<string, mixed>|null>  $change  bajarilgan o'zgarishlar ro'yxatini qaytaradi
     */
    private function mutate(Order $order, ?User $actor, string $by, ?string $reason, callable $change): Order
    {
        $ops = DB::transaction(function () use ($order, $actor, $by, $reason, $change): array {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $this->guard($locked, $actor, $by);

            $before = $this->totalsOf($locked);
            $ops = array_values(array_filter($change($locked)));

            if ($ops === []) {
                return [];
            }

            $this->recalculate($locked);
            $after = $this->totalsOf($locked);

            OrderEditLog::query()->create([
                'order_id' => $locked->getKey(),
                'actor_id' => $actor?->getKey(),
                'actor_type' => $by,
                'action' => count($ops) === 1 ? (string) $ops[0]['type'] : 'items_changed',
                'changes' => ['ops' => $ops, 'totals' => ['from' => $before, 'to' => $after]],
                'reason' => $reason,
            ]);

            $this->audit->record('order.edited', $locked, $before, $after + ['by' => $by, 'reason' => $reason], $actor);

            return $ops;
        });

        $order->refresh();

        if ($ops !== []) {
            event(new OrderEdited($order, $ops, $by, $actor));
        }

        return $order;
    }

    private function guard(Order $order, ?User $actor, string $by): void
    {
        if ($by === self::STAFF) {
            if (! $actor?->isStaff()) {
                throw new AuthorizationException('Only staff can edit as staff.');
            }

            if ($order->status->isFinal()) {
                throw ValidationException::withMessages(['order' => 'This order is closed and cannot be edited.']);
            }

            return;
        }

        if (! $actor || $order->user_id !== $actor->getKey()) {
            throw new AuthorizationException('This order belongs to another customer.');
        }

        if (! $order->status->isCustomerEditable()) {
            throw ValidationException::withMessages(['order' => 'This order can no longer be changed.']);
        }
    }

    /** @return array<string, mixed>|null o'zgarish bo'lmasa null */
    private function changeQuantity(Order $locked, OrderItem $item, int $new): ?array
    {
        $old = (float) $item->quantity;

        if ($new === 0) {
            if ($locked->items()->count() <= 1) {
                throw ValidationException::withMessages(['item' => 'An order needs at least one item. Cancel the order instead.']);
            }

            $this->releaseStock($item->product_variant_id, $old);
            $op = $this->itemOp('item_removed', $item, ['quantity' => $this->n($old)]);
            $item->delete();

            return $op;
        }

        $delta = $new - $old;

        if (abs($delta) < 0.0005) {
            return null;
        }

        if ($delta > 0) {
            $this->takeStock($item->product_variant_id, $delta, $old);
        } else {
            $this->releaseStock($item->product_variant_id, -$delta);
        }

        $item->update(['quantity' => $new]);

        return $this->itemOp('item_quantity', $item, ['from' => $this->n($old), 'to' => $new]);
    }

    /** @return array<string, mixed> */
    private function addLine(Order $locked, int $variantId, int $quantity): array
    {
        $quantity = max(1, min(CartService::MAX_QTY, $quantity));

        $existing = $locked->items()->where('product_variant_id', $variantId)->lockForUpdate()->first();

        if ($existing) {
            $new = (int) min(CartService::MAX_QTY, (float) $existing->quantity + $quantity);

            return $this->changeQuantity($locked, $existing, $new) ?? $this->itemOp('item_quantity', $existing, ['from' => $this->n((float) $existing->quantity), 'to' => $new]);
        }

        $variant = $this->takeStock($variantId, $quantity);

        $item = $locked->items()->create([
            'product_variant_id' => $variant->id,
            'product_name' => $variant->product->name,
            'variant_name' => $variant->name,
            'price' => Money::format(Money::cents($variant->final_price)),
            'quantity' => $quantity,
        ]);

        return $this->itemOp('item_added', $item, ['quantity' => $quantity]);
    }

    /** Ombordan olish: faqat sotuvdagi variant va yetarli qoldiq bo'lsa. $already shu buyurtmada allaqachon band qilingan miqdor. */
    private function takeStock(?int $variantId, float $quantity, float $already = 0.0): ProductVariant
    {
        $variant = $variantId ? $this->availableVariant($variantId) : null;

        if (! $variant) {
            throw ValidationException::withMessages(['variant_id' => 'This product is no longer available.']);
        }

        $updated = ProductVariant::query()
            ->whereKey($variant->id)
            ->where('stock', '>=', $quantity)
            ->decrement('stock', $quantity);

        if ($updated === 0) {
            $max = (int) floor($already + (float) $variant->stock);

            throw ValidationException::withMessages([
                'quantity' => $max > 0 ? "Only {$max} in stock." : 'Sorry, this item is out of stock.',
            ]);
        }

        return $variant;
    }

    private function releaseStock(?int $variantId, float $quantity): void
    {
        if ($variantId && $quantity > 0) {
            ProductVariant::query()->whereKey($variantId)->increment('stock', $quantity);
        }
    }

    private function availableVariant(int $variantId): ?ProductVariant
    {
        return ProductVariant::query()
            ->with('product')
            ->whereKey($variantId)
            ->where('is_active', true)
            ->whereHas('product', fn ($query) => $query->active())
            ->first();
    }

    /** Jami summa: mavjud bo'lmagan (kuryer belgilagan) qatorlar hisobga olinmaydi. */
    private function recalculate(Order $locked, ?int $feeOverrideCents = null): void
    {
        $subtotal = 0;

        foreach ($locked->items()->get() as $item) {
            if (! $item->is_unavailable) {
                $subtotal += (int) round(Money::cents($item->price) * (float) $item->quantity);
            }
        }

        $totals = OrderTotals::for($subtotal, $locked->delivery_method, Money::cents($locked->delivery_fee), $feeOverrideCents);

        $update = [
            'subtotal' => Money::format($totals['subtotal']),
            'tax' => Money::format($totals['tax']),
            'delivery_fee' => Money::format($totals['fee']),
            'total_price' => Money::format($totals['total']),
        ];

        // Pul hali olinmagan bo'lsa, kuryer olishi kerak summa ham yangilanadi.
        if ($locked->payment_status === PaymentStatus::Unpaid) {
            $update['cash_due'] = Money::format($totals['total']);
        }

        $locked->update($update);
    }

    /** @return array{subtotal: string, delivery_fee: string, total_price: string} */
    private function totalsOf(Order $order): array
    {
        return [
            'subtotal' => (string) $order->subtotal,
            'delivery_fee' => (string) $order->delivery_fee,
            'total_price' => (string) $order->total_price,
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function itemOp(string $type, OrderItem $item, array $extra): array
    {
        return [
            'type' => $type,
            'item_id' => $item->id,
            'name' => $item->product_name,
            'variant' => $item->variant_name,
            'price' => (string) $item->price,
        ] + $extra;
    }

    /** 2.000 -> 2, 1.5 -> 1.5 */
    private function n(float $value): int|float
    {
        return floor($value) === $value ? (int) $value : round($value, 3);
    }
}
EOF
echo "  yozildi: app/Services/OrderEditor.php"

echo ">> 4/6 Order::editLogs()"
bk app/Models/Order.php
python3 - <<'PY'
import sys, pathlib

def patch(path, old, new, label, marker):
    p = pathlib.Path(path)
    s = p.read_text(encoding='utf-8')
    if marker in s:
        print(f"  o'tkazildi (bor): {path} ({label})")
        return
    if old not in s:
        print(f"  XATO: {path} ({label}) joyi topilmadi", file=sys.stderr)
        sys.exit(1)
    p.write_text(s.replace(old, new, 1), encoding='utf-8')
    print(f"  o'zgartirildi: {path} ({label})")

patch(
    'app/Models/Order.php',
    '    /** "FM-00042" */\n',
    "    /** Tarkib va ma'lumot o'zgarishlari tarixi, eskisidan yangisiga. */\n    public function editLogs(): HasMany\n    {\n        return $this->hasMany(OrderEditLog::class)->orderBy('created_at')->orderBy('id');\n    }\n\n    /** \"FM-00042\" */\n",
    "editLogs()",
    "function editLogs",
)
PY

echo ">> 5/6 OrderService::place() ham OrderTotals dan foydalansin (qoida bitta joyda)"
bk app/Services/OrderService.php
python3 - <<'PY'
import sys, pathlib

def patch(path, old, new, label, marker):
    p = pathlib.Path(path)
    s = p.read_text(encoding='utf-8')
    if marker in s:
        print(f"  o'tkazildi (bor): {path} ({label})")
        return
    if old not in s:
        print(f"  XATO: {path} ({label}) joyi topilmadi", file=sys.stderr)
        sys.exit(1)
    p.write_text(s.replace(old, new, 1), encoding='utf-8')
    print(f"  o'zgartirildi: {path} ({label})")

S = 'app/Services/OrderService.php'
patch(S, "use App\\Support\\Money;\n", "use App\\Support\\Money;\nuse App\\Support\\OrderTotals;\n", "import", "use App\\Support\\OrderTotals;")
patch(
    S,
    "            $subtotal = $summary['subtotal_cents'];\n            $tax = (int) round($subtotal * (float) config('shop.tax_rate'));\n            $freeFrom = Money::cents(config('shop.free_delivery_from'));\n            $fee = $subtotal >= $freeFrom\n                ? 0\n                : Money::cents(config('shop.delivery_methods')[$data['delivery_method']]['fee']);\n",
    "            $subtotal = $summary['subtotal_cents'];\n            ['tax' => $tax, 'fee' => $fee] = OrderTotals::for($subtotal, $data['delivery_method']);\n",
    "place() hisob-kitobi",
    "OrderTotals::for($subtotal, $data['delivery_method'])",
)
PY

echo ">> 6/6 Tekshiruv"
for f in app/Services/OrderEditor.php app/Models/OrderEditLog.php app/Events/OrderEdited.php app/Support/OrderTotals.php; do
  [ -f "$f" ] && echo "  bor: $f"
done

cat <<'DONE'

==================== T3.1 TAYYOR ====================
Zaxira: storage/app/script-backups/<vaqt>-f3t1
Keyingi buyruqlar:
  ./vendor/bin/sail artisan migrate
  ./vendor/bin/sail artisan test
(Hali hech qaysi sahifada ko'rinmaydi: bu servis. Mavjud testlar o'zgarmasdan o'tishi kerak.)
Xato chiqsa, shu qismini chatga yuboring. Yaxshi bo'lsa: T3.2 (ma'lumotlar va manzil) keladi.
=====================================================
DONE
