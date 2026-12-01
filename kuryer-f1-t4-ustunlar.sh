#!/usr/bin/env bash
# kuryer-f1-t4-ustunlar.sh  |  FAZA 1, T1.4: buyurtmaga kuryer va kassa maydonlari
# Loyiha ildizida:  bash kuryer-f1-t4-ustunlar.sh   (avval T1.1 - T1.3)
# Nima qiladi: orders ga courier_id, assigned_at, eta_at, cash_due, payment_status, collected_*, confirmed_*,
# delivery_code, failed_reason, courier_note; order_items ga is_unavailable. Yangi buyurtmada cash_due avtomatik yoziladi.
set -euo pipefail

[ -f artisan ] || { echo "Xato: loyiha ildizida (artisan turgan papkada) ishga tushiring." >&2; exit 1; }
command -v python3 >/dev/null || { echo "Xato: python3 topilmadi." >&2; exit 1; }
[ -f app/Services/OrderStateMachine.php ] || { echo "Xato: avval T1.1 - T1.3 skriptlarini ishga tushiring." >&2; exit 1; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="storage/app/script-backups/$TS-f1t4"
bk() { if [ -f "$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$1" "$BK/$1"; fi; return 0; }

echo ">> 1/4 Migratsiya"
cat > database/migrations/2026_12_06_100200_add_courier_fields_to_orders_table.php <<'EOF'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Tashqi kalit 2-fazada couriers jadvali bilan birga qo'shiladi.
            $table->unsignedBigInteger('courier_id')->nullable()->index();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('eta_at')->nullable();
            // Mijozdan kuryer olishi kerak bo'lgan summa (online to'lovda 0).
            $table->decimal('cash_due', 12, 2)->default(0);
            // unpaid | collected (kuryer oldi) | confirmed (kassir tasdiqladi)
            $table->string('payment_status', 16)->default('unpaid')->index();
            $table->decimal('collected_amount', 12, 2)->nullable();
            $table->timestamp('collected_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->string('delivery_code', 8)->nullable();
            $table->string('failed_reason', 120)->nullable();
            $table->text('courier_note')->nullable();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->boolean('is_unavailable')->default(false);
            $table->string('unavailable_reason', 120)->nullable();
        });

        // Eski buyurtmalar: olinadigan summa = jami; bekor qilinganlarda 0; yakunlanganlar tasdiqlangan.
        DB::table('orders')->update(['cash_due' => DB::raw('total_price')]);
        DB::table('orders')->where('status', 'cancelled')->update(['cash_due' => 0]);
        DB::table('orders')->where('status', 'completed')->update(['payment_status' => 'confirmed']);
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['is_unavailable', 'unavailable_reason']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropColumn([
                'courier_id', 'assigned_at', 'eta_at', 'cash_due', 'payment_status', 'collected_amount',
                'collected_at', 'confirmed_at', 'delivery_code', 'failed_reason', 'courier_note',
            ]);
        });
    }
};
EOF
echo "  yozildi: database/migrations/2026_12_06_100200_add_courier_fields_to_orders_table.php"

echo ">> 2/4 PaymentStatus enum"
cat > app/Enums/PaymentStatus.php <<'EOF'
<?php

namespace App\Enums;

/** Pul holati yetkazish holatidan alohida: kuryer oldi, kassir tasdiqladi. */
enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    case Collected = 'collected';
    case Confirmed = 'confirmed';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Unpaid',
            self::Collected => 'Collected by courier',
            self::Confirmed => 'Confirmed at the cashier',
        };
    }
}
EOF
echo "  yozildi: app/Enums/PaymentStatus.php"

echo ">> 3/4 Order, OrderItem modellari"
bk app/Models/Order.php
bk app/Models/OrderItem.php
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

O = 'app/Models/Order.php'
patch(O, "use App\\Enums\\OrderStatus;\n", "use App\\Enums\\OrderStatus;\nuse App\\Enums\\PaymentStatus;\n", "import", "use App\\Enums\\PaymentStatus;")
patch(
    O,
    "        'note',\n        ...self::DELIVERY_FIELDS,\n    ];",
    "        'note',\n        'courier_id',\n        'assigned_at',\n        'eta_at',\n        'cash_due',\n        'payment_status',\n        'collected_amount',\n        'collected_at',\n        'confirmed_by',\n        'confirmed_at',\n        'delivery_code',\n        'failed_reason',\n        'courier_note',\n        ...self::DELIVERY_FIELDS,\n    ];",
    "fillable",
    "'courier_note',\n        ...self::DELIVERY_FIELDS",
)
patch(
    O,
    "            'delivery_lng' => 'decimal:7',\n        ];",
    "            'delivery_lng' => 'decimal:7',\n            'cash_due' => 'decimal:2',\n            'collected_amount' => 'decimal:2',\n            'payment_status' => PaymentStatus::class,\n            'assigned_at' => 'datetime',\n            'eta_at' => 'datetime',\n            'collected_at' => 'datetime',\n            'confirmed_at' => 'datetime',\n        ];",
    "casts",
    "'payment_status' => PaymentStatus::class",
)
patch(
    O,
    "    public function items(): HasMany\n",
    "    /** Kassada summani tasdiqlagan xodim. */\n    public function confirmedBy(): BelongsTo\n    {\n        return $this->belongsTo(User::class, 'confirmed_by');\n    }\n\n    public function items(): HasMany\n",
    "confirmedBy()",
    "function confirmedBy",
)
I = 'app/Models/OrderItem.php'
patch(I, "        'quantity',\n    ];", "        'quantity',\n        'is_unavailable',\n        'unavailable_reason',\n    ];", "fillable", "'unavailable_reason',\n    ];")
patch(I, "            'quantity' => 'decimal:3',\n", "            'quantity' => 'decimal:3',\n            'is_unavailable' => 'boolean',\n", "casts", "'is_unavailable' => 'boolean'")
PY

echo ">> 4/4 OrderService: yangi buyurtmada cash_due va payment_status"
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
patch(S, "use App\\Enums\\OrderStatus;\n", "use App\\Enums\\OrderStatus;\nuse App\\Enums\\PaymentStatus;\n", "import", "use App\\Enums\\PaymentStatus;")
patch(
    S,
    "'total_price' => Money::format($subtotal + $tax + $fee),\n",
    "'total_price' => Money::format($subtotal + $tax + $fee),\n                // Hozircha ikkala to'lov usulida pulni kuryer yig'adi; online to'lov qo'shilganda bu 0 bo'ladi.\n                'cash_due' => Money::format($subtotal + $tax + $fee),\n                'payment_status' => PaymentStatus::Unpaid,\n",
    "cash_due",
    "'cash_due' =>",
)
PY

cat <<'DONE'

==================== T1.4 TAYYOR ====================
Zaxira: storage/app/script-backups/<vaqt>-f1t4
Keyingi buyruqlar:
  ./vendor/bin/sail artisan migrate
  ./vendor/bin/sail artisan test
Xato chiqsa, shu qismini chatga yuboring. Yaxshi bo'lsa: T1.5 (testlar) keladi.
=====================================================
DONE
