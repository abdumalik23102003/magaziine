#!/usr/bin/env bash
# kuryer-f1-t2-status-log.sh  |  FAZA 1, T1.2: buyurtma holatlari tarixi (order_status_logs)
# Loyiha ildizida:  bash kuryer-f1-t2-status-log.sh   (avval T1.1 ishga tushirilgan bo'lishi kerak)
# Nima qiladi: har holat o'zgarishi (kim, qachon, qaysi holatdan qaysisiga, izoh) jadvalga yoziladi.
# Mijoz timeline, ETA va kassa hisoboti shu jadvaldan olinadi. Eski buyurtmalar uchun boshlang'ich yozuv qo'shiladi.
set -euo pipefail

[ -f artisan ] || { echo "Xato: loyiha ildizida (artisan turgan papkada) ishga tushiring." >&2; exit 1; }
command -v python3 >/dev/null || { echo "Xato: python3 topilmadi." >&2; exit 1; }
grep -q "case OnTheWay" app/Enums/OrderStatus.php || { echo "Xato: avval kuryer-f1-t1-statuslar.sh ni ishga tushiring." >&2; exit 1; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="storage/app/script-backups/$TS-f1t2"
bk() { if [ -f "$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$1" "$BK/$1"; fi; return 0; }

echo ">> 1/5 Migratsiya"
cat > database/migrations/2026_12_06_100100_create_order_status_logs_table.php <<'EOF'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            // customer | courier | staff | system
            $table->string('actor_type', 16)->default('system');
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['order_id', 'created_at']);
        });

        // Eski buyurtmalar: hozirgi holati bilan bitta boshlang'ich yozuv.
        DB::table('orders')->orderBy('id')->chunkById(500, function ($orders): void {
            DB::table('order_status_logs')->insert($orders->map(fn ($order): array => [
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => $order->status,
                'actor_id' => null,
                'actor_type' => 'system',
                'note' => 'backfill',
                'created_at' => $order->created_at,
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_logs');
    }
};
EOF
echo "  yozildi: database/migrations/2026_12_06_100100_create_order_status_logs_table.php"

echo ">> 2/5 Model va kontekst"
cat > app/Models/OrderStatusLog.php <<'EOF'
<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Buyurtma holatining har bir o'zgarishi. Faqat yoziladi, tahrirlanmaydi. */
class OrderStatusLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['order_id', 'from_status', 'to_status', 'actor_id', 'actor_type', 'note'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function fromStatus(): ?OrderStatus
    {
        return $this->from_status === null ? null : OrderStatus::tryFrom($this->from_status);
    }

    public function toStatus(): ?OrderStatus
    {
        return OrderStatus::tryFrom($this->to_status);
    }
}
EOF
echo "  yozildi: app/Models/OrderStatusLog.php"
cat > app/Support/OrderStatusContext.php <<'EOF'
<?php

namespace App\Support;

use App\Models\User;

/**
 * Holatni kim va nega o'zgartirayotganini log yozuvchi observerga yetkazadi.
 * OrderStateMachine update dan oldin kontekstni o'rnatadi; to'g'ridan-to'g'ri update bo'lsa observer taxmin qiladi.
 */
final class OrderStatusContext
{
    /** @var array{actor: ?User, type: string, note: ?string}|null */
    private static ?array $current = null;

    public static function run(?User $actor, string $type, ?string $note, callable $callback): mixed
    {
        $previous = self::$current;
        self::$current = ['actor' => $actor, 'type' => $type, 'note' => $note];

        try {
            return $callback();
        } finally {
            self::$current = $previous;
        }
    }

    /** @return array{actor: ?User, type: string, note: ?string}|null */
    public static function current(): ?array
    {
        return self::$current;
    }
}
EOF
echo "  yozildi: app/Support/OrderStatusContext.php"

echo ">> 3/5 Observer"
cat > app/Observers/OrderStatusLogObserver.php <<'EOF'
<?php

namespace App\Observers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Models\User;
use App\Support\OrderStatusContext;
use BackedEnum;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Holat o'zgarishi qayerdan kelmasin (sayt, bot, Mini App, panel, kuryer) tarixga yoziladi. Log xatosi buyurtmani to'xtatmaydi. */
class OrderStatusLogObserver
{
    public function created(Order $order): void
    {
        $this->write($order, null, $this->value($order->status) ?? ($order->getRawOriginal('status') ?: OrderStatus::Pending->value));
    }

    public function updated(Order $order): void
    {
        if ($order->wasChanged('status')) {
            $this->write($order, $this->value($order->getOriginal('status')), $this->value($order->status));
        }
    }

    private function write(Order $order, ?string $from, ?string $to): void
    {
        if ($to === null) {
            return;
        }

        try {
            $context = OrderStatusContext::current();
            $actor = $context['actor'] ?? auth()->user();

            OrderStatusLog::query()->create([
                'order_id' => $order->getKey(),
                'from_status' => $from,
                'to_status' => $to,
                'actor_id' => $actor?->getKey(),
                'actor_type' => $context['type'] ?? $this->guessType($actor),
                'note' => $context['note'] ?? null,
            ]);
        } catch (Throwable $e) {
            Log::warning('Order status log failed: '.$e->getMessage(), ['order' => $order->getKey()]);
        }
    }

    private function guessType(?User $actor): string
    {
        return match (true) {
            $actor === null => 'system',
            $actor->isStaff() => 'staff',
            default => 'customer',
        };
    }

    private function value(mixed $status): ?string
    {
        return $status instanceof BackedEnum ? (string) $status->value : ($status === null ? null : (string) $status);
    }
}
EOF
echo "  yozildi: app/Observers/OrderStatusLogObserver.php"

echo ">> 4/5 AppServiceProvider va Order::statusLogs()"
bk app/Providers/AppServiceProvider.php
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

A = 'app/Providers/AppServiceProvider.php'
patch(A, "use App\\Observers\\PartnerChangeObserver;\n", "use App\\Observers\\OrderStatusLogObserver;\nuse App\\Observers\\PartnerChangeObserver;\n", "import", "use App\\Observers\\OrderStatusLogObserver;")
patch(A, "        Order::observe(TelegramOrderObserver::class);\n", "        // Holatlar tarixi (xabardan oldin yoziladi).\n        Order::observe(OrderStatusLogObserver::class);\n        Order::observe(TelegramOrderObserver::class);\n", "observer", "Order::observe(OrderStatusLogObserver::class);")
O = 'app/Models/Order.php'
patch(O, '    /** "FM-00042" */\n', "    /** Holatlar tarixi, eskisidan yangisiga. */\n    public function statusLogs(): HasMany\n    {\n        return $this->hasMany(OrderStatusLog::class)->orderBy('created_at')->orderBy('id');\n    }\n\n    /** \"FM-00042\" */\n", "statusLogs()", "function statusLogs")
PY

echo ">> 5/5 Tekshiruv"
for f in app/Models/OrderStatusLog.php app/Support/OrderStatusContext.php app/Observers/OrderStatusLogObserver.php; do
  [ -f "$f" ] && echo "  bor: $f"
done

cat <<'DONE'

==================== T1.2 TAYYOR ====================
Zaxira: storage/app/script-backups/<vaqt>-f1t2
Keyingi buyruqlar:
  ./vendor/bin/sail artisan migrate
  ./vendor/bin/sail artisan test
Tekshirish (ixtiyoriy): biror buyurtma holatini o'zgartiring va
  ./vendor/bin/sail artisan tinker --execute="dump(App\Models\OrderStatusLog::latest('id')->take(3)->get()->toArray());"
Xato chiqsa, shu qismini chatga yuboring. Yaxshi bo'lsa: T1.3 (holat mashinasi) keladi.
=====================================================
DONE
