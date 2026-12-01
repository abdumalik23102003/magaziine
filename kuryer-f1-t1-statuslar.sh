#!/usr/bin/env bash
# kuryer-f1-t1-statuslar.sh  |  FAZA 1, T1.1: buyurtma statuslarini kengaytirish
# Loyiha ildizida:  bash kuryer-f1-t1-statuslar.sh
# Nima qiladi: OrderStatus 11 holatga kengayadi (eski Processing/Shipped nomlari alias bo'lib qoladi),
# eski qiymatlarni o'tkazuvchi migratsiya, bot/xabar matnlari (uz/ru/en), Mini App timeline va ranglar.
set -euo pipefail

[ -f artisan ] || { echo "Xato: loyiha ildizida (artisan turgan papkada) ishga tushiring." >&2; exit 1; }
command -v python3 >/dev/null || { echo "Xato: python3 topilmadi." >&2; exit 1; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="storage/app/script-backups/$TS-f1t1"
bk() { if [ -f "$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$1" "$BK/$1"; fi; return 0; }

echo ">> 1/5 OrderStatus enum"
bk app/Enums/OrderStatus.php
cat > app/Enums/OrderStatus.php <<'EOF'
<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * pending -> confirmed -> preparing -> ready -> assigned -> on_the_way -> arrived -> delivered -> completed
 * Yo'ldan oldin istalgan bosqichdan cancelled, yo'lda failed (yetkazilmadi).
 * delivered = kuryer topshirdi, completed = pul kassada tasdiqlandi.
 */
enum OrderStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Assigned = 'assigned';
    case OnTheWay = 'on_the_way';
    case Arrived = 'arrived';
    case Delivered = 'delivered';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Failed = 'failed';

    /** Eski nomlar: mavjud kod va testlar buzilmasin. */
    public const Processing = self::Preparing;
    public const Shipped = self::OnTheWay;

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Confirmed => 'Confirmed',
            self::Preparing => 'Preparing',
            self::Ready => 'Ready',
            self::Assigned => 'Courier assigned',
            self::OnTheWay => 'On the way',
            self::Arrived => 'Arrived',
            self::Delivered => 'Delivered',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
            self::Failed => 'Not delivered',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending, self::Arrived => 'warning',
            self::Confirmed, self::Preparing => 'info',
            self::Ready, self::Assigned, self::OnTheWay => 'primary',
            self::Delivered, self::Completed => 'success',
            self::Cancelled, self::Failed => 'danger',
        };
    }

    /** Storefront (Tailwind) uchun nishon ranglari. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => 'bg-amber-400/10 text-amber-300 border-amber-300/30',
            self::Confirmed => 'bg-sky-400/10 text-sky-300 border-sky-300/30',
            self::Preparing => 'bg-cyan-400/10 text-cyan-300 border-cyan-300/30',
            self::Ready => 'bg-teal-400/10 text-teal-300 border-teal-300/30',
            self::Assigned => 'bg-indigo-400/10 text-indigo-300 border-indigo-300/30',
            self::OnTheWay => 'bg-violet-400/10 text-violet-300 border-violet-300/30',
            self::Arrived => 'bg-orange-400/10 text-orange-300 border-orange-300/30',
            self::Delivered, self::Completed => 'bg-primary/10 text-primary border-primary/30',
            self::Cancelled => 'bg-red-500/10 text-red-300 border-red-400/30',
            self::Failed => 'bg-rose-500/10 text-rose-300 border-rose-400/30',
        };
    }

    /** Yakuniy holat: undan keyin hech narsa o'zgarmaydi. */
    public function isFinal(): bool
    {
        return in_array($this, [self::Completed, self::Cancelled], true);
    }

    /** Mijoz buyurtmani kuryer olguncha o'zgartira va bekor qila oladi. */
    public function isCustomerEditable(): bool
    {
        return in_array($this, [self::Pending, self::Confirmed, self::Preparing, self::Ready, self::Assigned], true);
    }

    /** Mijozga ko'rinadigan 4 bosqich: 0 qabul, 1 tayyorlanmoqda, 2 yo'lda, 3 yetkazildi. Bekor/failed uchun null. */
    public function step(): ?int
    {
        return match ($this) {
            self::Pending, self::Confirmed => 0,
            self::Preparing, self::Ready, self::Assigned => 1,
            self::OnTheWay, self::Arrived => 2,
            self::Delivered, self::Completed => 3,
            self::Cancelled, self::Failed => null,
        };
    }
}
EOF
echo "  yozildi: app/Enums/OrderStatus.php"

echo ">> 2/5 Migratsiya (processing -> preparing, shipped -> on_the_way)"
cat > database/migrations/2026_12_06_100000_rename_order_statuses.php <<'EOF'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('orders')->where('status', 'processing')->update(['status' => 'preparing']);
        DB::table('orders')->where('status', 'shipped')->update(['status' => 'on_the_way']);
    }

    /** Yangi holatlar eng yaqin eskisiga qaytariladi. */
    public function down(): void
    {
        $back = [
            'preparing' => 'processing', 'ready' => 'processing', 'assigned' => 'processing',
            'on_the_way' => 'shipped', 'arrived' => 'shipped',
            'confirmed' => 'pending', 'delivered' => 'completed', 'failed' => 'cancelled',
        ];

        foreach ($back as $new => $old) {
            DB::table('orders')->where('status', $new)->update(['status' => $old]);
        }
    }
};
EOF
echo "  yozildi: database/migrations/2026_12_06_100000_rename_order_statuses.php"

echo ">> 3/5 Xabar matnlari (lang uz/ru/en) va TelegramNotifier"
for l in uz ru en; do bk "lang/$l/notify.php"; bk "lang/$l/bot.php"; done
bk app/Services/Telegram/TelegramNotifier.php
python3 - <<'PY'
import re, sys, pathlib

def php(s):
    return "'" + s.replace("\\", "\\\\").replace("'", "\\'") + "'"

NEW = {
    'notify': {
        'uz': {
            'confirmed': '✅ Buyurtma <b>:number</b> tasdiqlandi.',
            'assigned': '🛵 Buyurtma <b>:number</b> uchun kuryer tayinlandi.',
            'arrived': '📍 Kuryer buyurtma <b>:number</b> bilan manzilingizga yetib keldi.',
            'failed': "⚠️ Buyurtma <b>:number</b> yetkazilmadi. Operator siz bilan bog'lanadi.",
        },
        'ru': {
            'confirmed': '✅ Заказ <b>:number</b> подтверждён.',
            'assigned': '🛵 Для заказа <b>:number</b> назначен курьер.',
            'arrived': '📍 Курьер прибыл с заказом <b>:number</b>.',
            'failed': '⚠️ Заказ <b>:number</b> не удалось доставить. Оператор свяжется с вами.',
        },
        'en': {
            'confirmed': '✅ Order <b>:number</b> is confirmed.',
            'assigned': '🛵 A courier was assigned to order <b>:number</b>.',
            'arrived': '📍 Your courier has arrived with order <b>:number</b>.',
            'failed': '⚠️ Order <b>:number</b> could not be delivered. Our operator will contact you.',
        },
    },
    'bot': {
        'uz': {'confirmed': '✅ Tasdiqlandi', 'ready': '📦 Tayyor', 'assigned': '🛵 Kuryer tayinlandi', 'arrived': '📍 Kuryer yetib keldi', 'failed': '⚠️ Yetkazilmadi'},
        'ru': {'confirmed': '✅ Подтверждён', 'ready': '📦 Готов', 'assigned': '🛵 Курьер назначен', 'arrived': '📍 Курьер прибыл', 'failed': '⚠️ Не доставлен'},
        'en': {'confirmed': '✅ Confirmed', 'ready': '📦 Ready', 'assigned': '🛵 Courier assigned', 'arrived': '📍 Courier arrived', 'failed': '⚠️ Not delivered'},
    },
}
ORDER = {
    # notify: mijozga faqat shu holatlarda xabar boradi (ready va completed da yo'q)
    'notify': ['pending', 'confirmed', 'preparing', 'assigned', 'on_the_way', 'arrived', 'delivered', 'failed', 'cancelled'],
    'bot': ['pending', 'confirmed', 'preparing', 'ready', 'assigned', 'on_the_way', 'arrived', 'delivered', 'completed', 'failed', 'cancelled'],
}
RENAME = {'processing': 'preparing', 'shipped': 'on_the_way', 'completed': 'delivered'}

def rewrite(kind, loc):
    path = pathlib.Path(f'lang/{loc}/{kind}.php')
    s = path.read_text(encoding='utf-8')
    if "'on_the_way'" in s:
        print(f"  o'tkazildi (bor): {path}")
        return
    found = None
    for m in re.finditer(r"^( *)'status' => \[\n(.*?)\n\1\],\n", s, re.S | re.M):
        if "'processing'" in m.group(2):
            found = m
            break
    if not found:
        print(f"  XATO: {path} da status bloki topilmadi", file=sys.stderr)
        sys.exit(1)
    indent = found.group(1)
    entries = {}
    for line in found.group(2).split("\n"):
        mk = re.match(r"^\s*'([a-z_]+)' => (.*),\s*$", line)
        if not mk:
            print(f"  XATO: {path} da kutilmagan qator: {line}", file=sys.stderr)
            sys.exit(1)
        entries[mk.group(1)] = mk.group(2)
    out = {RENAME.get(k, k): v for k, v in entries.items()}
    if kind == 'bot':
        out['completed'] = entries['completed']
    for k, v in NEW[kind][loc].items():
        out[k] = php(v)
    lines = [f"{indent}    '{k}' => {out[k]}," for k in ORDER[kind] if k in out]
    block = f"{indent}'status' => [\n" + "\n".join(lines) + f"\n{indent}],\n"
    path.write_text(s[:found.start()] + block + s[found.end():], encoding='utf-8')
    print(f"  o'zgartirildi: {path}")

for kind in ('notify', 'bot'):
    for loc in ('uz', 'ru', 'en'):
        rewrite(kind, loc)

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

N = 'app/Services/Telegram/TelegramNotifier.php'
patch(N, "use App\\Models\\User;\n", "use App\\Models\\User;\nuse Illuminate\\Support\\Facades\\Lang;\n", "import", "use Illuminate\\Support\\Facades\\Lang;")
patch(
    N,
    "        $locale = $this->locale($user);\n\n        $this->send($user, __('notify.status.'.$order->status->value, [",
    "        $locale = $this->locale($user);\n\n        // Matni yo'q holatlar (ready, completed) mijozga xabar yubormaydi.\n        if (! Lang::has('notify.status.'.$order->status->value, $locale)) {\n            return;\n        }\n\n        $this->send($user, __('notify.status.'.$order->status->value, [",
    "matni yo'q holat o'tkaziladi",
    "Lang::has('notify.status.'",
)
PY

echo ">> 4/5 Mini App: buyurtma timeline"
bk resources/views/tma/order.blade.php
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

V = 'resources/views/tma/order.blade.php'
patch(V, "@if ($order->status->value !== 'cancelled')", "@if ($order->status->step() !== null)", "timeline sharti", "$order->status->step() !== null")
patch(
    V,
    "$steps = ['pending' => ['Received', 'bi-receipt'], 'processing' => ['Preparing', 'bi-basket'], 'shipped' => ['On the way', 'bi-truck'], 'completed' => ['Delivered', 'bi-check-lg']];\n        $reached = array_search($order->status->value, array_keys($steps), true);",
    "$steps = [['Received', 'bi-receipt'], ['Preparing', 'bi-basket'], ['On the way', 'bi-truck'], ['Delivered', 'bi-check-lg']];\n        $reached = $order->status->step();",
    "bosqichlar",
    "$reached = $order->status->step();",
)
PY

echo ">> 5/5 Mini App ranglari (public/css/tma.css)"
bk public/css/tma.css
python3 - <<'PY'
import sys, pathlib
p = pathlib.Path('public/css/tma.css')
s = p.read_text(encoding='utf-8')
if '.status-on_the_way' in s:
    print("  o'tkazildi (bor): public/css/tma.css")
    sys.exit(0)
pairs = [
    (".status-processing, .status-shipped { color: #3b9eff; }",
     ".status-confirmed, .status-preparing, .status-ready { color: #3b9eff; }\n.status-assigned, .status-on_the_way { color: #6c7bff; }\n.status-arrived { color: #e07b00; }"),
    (".status-completed { color: #2fb36b; }", ".status-delivered, .status-completed { color: #2fb36b; }"),
    (".status-cancelled { color: var(--danger); }", ".status-failed, .status-cancelled { color: var(--danger); }"),
]
for old, new in pairs:
    if old not in s:
        print(f"  XATO: public/css/tma.css da topilmadi: {old}", file=sys.stderr)
        sys.exit(1)
    s = s.replace(old, new, 1)
p.write_text(s, encoding='utf-8')
print("  o'zgartirildi: public/css/tma.css")
PY

cat <<'DONE'

==================== T1.1 TAYYOR ====================
Zaxira: storage/app/script-backups/<vaqt>-f1t1
Keyingi buyruqlar:
  ./vendor/bin/sail artisan migrate
  ./vendor/bin/sail artisan test
Xato chiqsa, shu qismini chatga yuboring. Yaxshi bo'lsa: T1.2 (status logi) keladi.
=====================================================
DONE
